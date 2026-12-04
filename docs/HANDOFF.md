# Handoff: where we are and what is left

Last updated 2026-12-04 (afternoon). Read this first, then `CLAUDE.md`, `docs/CONVENTIONS.md` and `docs/DATABASE.md`.

## 1. Where the code is

- **`main`** holds Phase 1 (merged in PR #1, `e10e0ec`). Work on a branch, merge to main by pull request.
- **Staging** (AWS, Stockholm, `https://app.vistorahealth.com`) runs **main only**: today `e10e0ec`, Phase 1 included. The client portal comes next from the other session.
- Pilot user: Danielle (LMFT, The Wise Mind Group) has a real account on staging. **Never re-seed or rebuild staging**: deploy main's code and `migrate --force` only (section 4).

## 2. Getting it running on another machine

```bash
git fetch origin && git switch main && git pull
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

## 4. Deploying to staging

Only with Tareq's go-ahead, one deploy at a time, and only `main`:

```bash
aws login                                   # the AWS CLI, signed in (sessions last about 12 h)
bash docs/staging/deploy.sh                 # builds origin/main, sends it, waits, prints the server's output
bash docs/staging/deploy.sh fix.sql         # when a migration that already ran there was edited in place
```

`docs/staging/deploy.sh` builds main in a temporary worktree (your working copy is not touched), and then runs `docs/staging/server-deploy.sh` on the server. The server script:

- takes a database backup (the only one kept);
- applies the SQL file, if any, as the owner of the tables;
- runs `migrate --force`;
- gives every clinic the new default list values (a clinic's own edits are kept);
- switches the release.

The server ends up with **the live release only, one backup, no script**, and S3 keeps only the live release.

It refuses to start when another deploy is running, or when a migration that already ran on the server was edited in place and no SQL file is given. A migration can be edited in place before launch (the repo rule), but the server already ran it, so the same change goes into a guarded SQL file: `ADD COLUMN IF NOT EXISTS`, `DO $$ … IF NOT EXISTS (SELECT FROM pg_constraint …)`, `CREATE OR REPLACE FUNCTION`, `DROP POLICY IF EXISTS` then `CREATE POLICY`. Copy functions and policies from the migration itself, so the two never drift.

Server facts: SMS stays on the `log` driver (the script refuses otherwise); there is no `migrator` login there (the app's login owns the tables); `php artisan tinker` runs as `www-data` with `HOME=/tmp`.

## 5. What is left

### Phases (agreed order; Phase 1 done)

1. ~~Diagnoses, CPT codes and fees~~ (on main and staging).
2. **Superbill**: a PDF per session or per month for out-of-network clients: practice and provider (NPI, license, tax id), client, date, CPT, fee, paid, diagnoses. It needs **diagnosis pointers**: an `appointment_diagnoses` table (session, patient diagnosis, rank 1–4) filled from the day's diagnoses when the session is billed, so a superbill names the primary of that day even after the chart changes (today "primary" is the current flag).
3. **Treatment plan**: problems (from the diagnoses), goals, objectives, interventions, review date, signed like a note.
4. **Measures**: PHQ-9 and GAD-7 sent as forms, scored, charted over time on the chart.
5. **Video join**: a session's join link for telehealth, for the client and the provider.

### Smaller follow-ups

- Danielle's session types still have no CPT code and no fee: what she bills (INTAKE 90791, THERAPY 90837, COUPLES 90847 in the seeder) and her fees are hers to set, in Settings, Session types. A clinic adds a code the default list lacks in Settings, Lookup lists, Procedure codes (CPT): the code is typed and checked (CPT or HCPCS), and any code can be turned off.
- Add-on codes (90785 interactive complexity, 90840 crisis, each added 30 min) and modifiers (95 for telehealth) bill beside a session's main code: the Superbill's lines carry them (a session has one code today).

- A full history view for a chart with more than 10 resolved diagnoses (the chart says "the latest 10" and the count).
- Late-cancellation and no-show fees (sessions not held owe nothing today).
- A patient ledger (`patient_ledger_entries`, planned for P3) when refunds, adjustments and insurance come in; the balance is computed from sessions and payments until then.

### Before real patient data

- Staging holds no real PHI until the move to a US region under a BAA. SMS stays on the `log` driver.
