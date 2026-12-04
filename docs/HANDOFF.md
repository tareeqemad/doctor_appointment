# Handoff: where we are and what is left

Last updated 2026-12-04. Read this first, then `CLAUDE.md`, `docs/CONVENTIONS.md` and `docs/DATABASE.md`.

## 1. Where the code is

- Branch **`claude/amazing-fermi-pef1l2`** (pushed). `main` is at `676bc94`; this branch adds Phase 1 (`70e1e66`) and this note.
- **Staging** (AWS, Stockholm) runs `676bc94`: Phase 1 is **not** deployed yet (section 4).
- Pilot user: Danielle (LMFT, The Wise Mind Group) has a real account on staging. **Never re-seed or rebuild staging**: deploy code and `migrate --force` only, after a backup.

## 2. Getting it running on another machine

```bash
git fetch origin && git switch claude/amazing-fermi-pef1l2
composer install && npm install && npm run build
php artisan migrate:fresh --seed     # local demo data only: migrations are edited in place before launch
php artisan test --parallel --processes=2
```

- Local logins come from `DemoClinicSeeder` (e.g. `admin@sunrise.test`, password `password`). The Wise Mind seeder prints a random temporary password for `hello@thewisemindgroup.com` once; set `WISE_MIND_PASSWORD` in `.env` before seeding to choose it.
- Postgres needs the database's timezone set to UTC (`ALTER DATABASE … SET timezone TO 'UTC'`), and the app connects as the runtime login (RLS applies); migrations and seeders switch to the `migrator` connection on their own.

## 3. What Phase 1 added (diagnoses, codes and fees)

| Area | What | Where |
|---|---|---|
| Diagnoses | `diagnosis_codes`: the behavioral part of the CMS FY2027 ICD-10-CM release (1,078 codes, loaded from `database/migrations/data/icd10cm_2027_behavioral.csv`), shared and read-only. `patient_diagnoses`: clinical (only the specialty's clinicians read it), one current line per code, at most one primary, resolved lines kept | migrations `000525`, `000527`; `DiagnosisCode`, `PatientDiagnosis`, `DiagnosePatient` |
| Chart | Diagnoses card under Sessions: often-given codes in one click, search by code, words or abbreviation (PTSD, GAD), arrow keys, primary / resolve; 5 shown, then "Show all"; the latest 10 resolved and the count | `ChartDiagnoses.vue`, `PatientChart::diagnoses()` |
| Billing | A session type has a CPT code (the clinic's `procedure_codes` list) and a fee. A new session takes them in the database however it is booked (`scheduling_pkg.appointments_take_the_billing`); a fee set later reaches sessions that have none. The provider changes them beside the note, which shows the diagnoses in effect on the session's day | `VisitTypes.vue`, `notes/Edit.vue`, `UpdateVisitBillingController` |
| Payments | Each session says what it still owes; the chart says the balance (held sessions' fees minus succeeded payments) | `PatientChart::payments()`, `ChartPayments.vue` |
| Performance | Clinical RLS asks `clinical_pkg.visible_specialties()` once per query instead of a function per row (626 ms to 36 ms over 14,000 rows; a 3,500-line chart from 10 s to under 1 s) | `ClinicalPkg::CAN_SEE_ROW_SPECIALTY`, migration `000510` |

Tests: `tests/Feature/DiagnosesAndBillingTest.php`, `VisitTypeSettingsTest`, `CalendarTest`, `MergePatientsTest`. The whole suite passes (541).

## 4. Next step: deploy Phase 1 to staging (needs Tareq's go-ahead)

Migrations `000042`, `000290`, `000430` and `000510` were edited in place and already ran on staging, so their changes must be applied by hand, **before** `php artisan migrate --force` (the new migrations `000525` and `000527` then run normally). In the deploy script, after the `pg_dump` backup:

```sql
BEGIN;
-- session types and sessions: what they are billed as
ALTER TABLE appointment_types ADD COLUMN IF NOT EXISTS procedure_code varchar(10), ADD COLUMN IF NOT EXISTS fee_cents integer;
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS procedure_code varchar(10), ADD COLUMN IF NOT EXISTS fee_cents integer;
COMMENT ON COLUMN appointment_types.procedure_code IS 'billed as by default: a CPT code from the clinic procedure_codes list (90837); each session keeps its own copy';
COMMENT ON COLUMN appointment_types.fee_cents IS 'the full fee for one session, US cents; each session keeps its own copy';
COMMENT ON COLUMN appointments.procedure_code IS 'billed as: copied from the type at booking, the provider may change it (a shorter session)';
COMMENT ON COLUMN appointments.fee_cents IS 'the fee for this session, US cents: copied from the type at booking';
DO $$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_constraint WHERE conname = 'appointment_types_valid_fee') THEN
    ALTER TABLE appointment_types ADD CONSTRAINT appointment_types_valid_fee CHECK (fee_cents IS NULL OR fee_cents >= 0);
  END IF;
  IF NOT EXISTS (SELECT FROM pg_constraint WHERE conname = 'appointments_valid_fee') THEN
    ALTER TABLE appointments ADD CONSTRAINT appointments_valid_fee CHECK (fee_cents IS NULL OR fee_cents >= 0);
  END IF;
END $$;
COMMIT;
```

Then the functions and policies, copied **from the migrations themselves** so they never drift:

1. `scheduling_pkg.appointments_take_the_billing()`, its comment and `CREATE TRIGGER appointments_take_the_billing`, from `2026_12_01_000430_create_appointments_table.php`.
2. `clinical_pkg.visible_specialties()` and its comment, from `2026_12_01_000510_create_progress_notes_table.php`. Then, for `progress_notes` and `progress_note_addenda`: `DROP POLICY IF EXISTS clinical_access ON <table>;` and create it again with `organization_id = core_pkg.current_organization_id() AND specialty_id = ANY ((SELECT clinical_pkg.visible_specialties())::bigint[])` in both `USING` and `WITH CHECK`, `TO app_runtime`. Finally `DROP FUNCTION IF EXISTS clinical_pkg.can_see_specialty(bigint);`.

After `migrate --force`:

```bash
# every clinic gets the new procedure_codes (CPT) list; safe to run twice (firstOrCreate)
php artisan tinker --execute 'App\Models\Organization::all()->each(fn ($clinic) => (new App\Actions\Settings\InstallDefaultConstants)->handle($clinic));'
```

Optional, with Danielle's OK: the CPT codes on her session types, as the seeder sets them (`WiseMindClinicSeeder::BILLING`: INTAKE 90791, THERAPY 90837, COUPLES 90847, CONSULT fee $0). Her fees are hers to enter (Settings, Session types); no fee is invented.

Check after the deploy: `/up`, a client chart (Diagnoses card), Settings, Session types (Billed as column), a session's note (Billing card).

## 5. What is left

### Phases (agreed order; Phase 1 done)

1. ~~Diagnoses, CPT codes and fees~~ (this branch).
2. **Superbill**: a PDF per session or per month for out-of-network clients: practice and provider (NPI, license, tax id), client, date, CPT, fee, paid, diagnoses. It needs **diagnosis pointers**: an `appointment_diagnoses` table (session, patient diagnosis, rank 1–4) filled from the day's diagnoses when the session is billed, so a superbill names the primary of that day even after the chart changes (today "primary" is the current flag).
3. **Treatment plan**: problems (from the diagnoses), goals, objectives, interventions, review date, signed like a note.
4. **Measures**: PHQ-9 and GAD-7 sent as forms, scored, charted over time on the chart.
5. **Video join**: a session's join link for telehealth, for the client and the provider.

### Smaller follow-ups

- A full history view for a chart with more than 10 resolved diagnoses (the chart says "the latest 10" and the count).
- Late-cancellation and no-show fees (sessions not held owe nothing today).
- A patient ledger (`patient_ledger_entries`, planned for P3) when refunds, adjustments and insurance come in; the balance is computed from sessions and payments until then.

### Before real patient data

- Staging holds no real PHI until the move to a US region under a BAA. SMS stays on the `log` driver.
