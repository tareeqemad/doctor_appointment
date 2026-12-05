# Handoff: where we are and what is left

Last updated 2026-12-05. Read this first, then `CLAUDE.md`, `docs/CONVENTIONS.md` and `docs/DATABASE.md`.

## 1. Where the code is

- Everything is on **`main`**: Phase 1 (PR #1) and the client portal (section 3b).
- **Staging** (AWS, Stockholm, `https://app.vistorahealth.com`) runs **main only**, deployed with `docs/staging/deploy.sh` (section 4). Sections 4a and 4b record how Phase 1 and the client portal reached it.
- Pilot user: Danielle (LMFT, The Wise Mind Group) has a real account on staging. **Never re-seed or rebuild staging**: deploy code and `migrate --force` only, after a backup.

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
| Billing | A session type has a CPT code (the clinic's `procedure_codes` list) and a fee; a fee needs a code (a free consultation has neither). A session is billed as its lines, `appointment_procedures`: the first is copied from its type in the database however it is booked (`scheduling_pkg.appointments_take_the_billing`, after insert); a fee set later reaches sessions that have none. Beside the note the provider changes the main code and adds add-ons (90785), up to 4 lines, each with units and its own fee, starting at the clinic's fee for that code (`BillSession`, `AppointmentType::feesByCode`); an add-on (`Constant::ADD_ON_PROCEDURE_CODES`) is never first. The provider also picks and orders the session's diagnoses, A to D, which every superbill line points at (`OrderSessionDiagnoses`); the Superbill modal shows each session's order; a session on an issued superbill keeps its lines until that superbill is voided. The card shows the diagnoses in effect on the session's day | `VisitTypes.vue`, `notes/Edit.vue`, `UpdateVisitBillingController`, `BillSession` |
| Payments | Each session says what it still owes; the chart says the balance (held sessions' fees minus succeeded payments) | `PatientChart::payments()`, `ChartPayments.vue` |
| Performance | Clinical RLS asks `clinical_pkg.visible_specialties()` once per query instead of a function per row (626 ms to 36 ms over 14,000 rows; a 3,500-line chart from 10 s to under 1 s) | `ClinicalPkg::CAN_SEE_ROW_SPECIALTY`, migration `000510` |

Tests: `tests/Feature/DiagnosesAndBillingTest.php`, `VisitTypeSettingsTest`, `CalendarTest`, `MergePatientsTest`.

## 3b. The client portal

Staff add a client with only a name and an email ("Invite to the client portal", ticked by default in New client) and the client fills in the rest at `/portal`. With the invite ticked, date of birth, sex and phone are optional, so `patients.date_of_birth` is nullable and every reader copes with a missing one.

| Area | What | Where |
|---|---|---|
| Accounts | `patient_accounts` (one per email, across clinics, not tenant-owned), `patient_account_codes` (emailed 6-digit sign-in codes, hash only), `patient_access_grants` (tenant: which chart an account opens; `invited`, `active`, `revoked`). The invitation is a `patient_access_tokens` row with purpose `portal_invite` and its grant | migrations `000135`, `000136`, `000165`; `PatientAccount`, `PatientAccessGrant` |
| Sign-in | Separate `portal` guard. Password, or "Email me a code" (10 minutes, 5 tries), which also replaces forgot-password. Throttled and audited with `audit_logs.patient_account_id`. Clinics an account may open come from `core_pkg.grants_for_patient_account` (`CorePkg::grantsForPatientAccount`); the chosen one is entered through `CorePkg::enterOrganization`, so RLS holds | `app/Actions/Portal`, `app/Http/Controllers/Portal`, `ResolvePortalClinic` |
| Client side | Set up from the invitation (or "Sign in to add {clinic}" for an email that already has an account), Home (to do, upcoming sessions, done), Your details (saved straight to the chart through `SaveClient`, consents with source `portal`, a `portal_intake` task for the front desk), forms, account. No AI mascot in the portal: it is the clinic's space | `resources/js/pages/portal`, `PortalShell.vue`, `resources/css/pages/portal.css` |
| Staff side | The chart's Client portal card: invite, send again, turn off, "Details missing" | `ChartPortal.vue`, `PatientChart::portal()` |

Feature `client_portal` (on for every clinic, not plan-gated). Watch out: on portal routes `auth:portal` makes `portal` the default guard, so staff code reached from there must ask `auth('web')`. Tests: `tests/Feature/PortalTest.php` (including two clinics under the runtime role).

## 3c. Superbills (Phase 2, on main)

What Sessions Health does, with what it lacks: a client's held, coded sessions with one provider, billed as an insurer reads them, issued only when nothing is missing, frozen once issued.

| Area | What | Where |
|---|---|---|
| Tables | `superbills` (snapshot encrypted, numbered per clinic, issued or voided), `superbill_lines` (one per session and code), `superbill_diagnoses` (A to L), `superbill_line_modifiers`, `superbill_line_diagnoses`, `appointment_diagnoses` (clinical: a session's pointers, filled at note signing). Package `billing_pkg` | migrations `000528`, `000925`–`000929`; DATABASE.md §5.8 |
| Issue | Chart, Superbills card, New superbill: provider, period (last month by default), sessions; each line's place of service (11 office; video 10 or 02 from Settings, Billing, plus modifier 95) and paid can be changed; a "Before it can be issued" list (EIN, billing address, NPI, license, supervisor's NPI, date of birth, address, a diagnosis per session) | `SuperbillController`, `SuperbillDraft`, `IssueSuperbill`, `SuperbillModal.vue`, `ChartSuperbills.vue` |
| PDF | dompdf (`barryvdh/laravel-dompdf`, pure PHP), US Letter, drawn from the snapshot; a voided one says so across the page. Each download is audited (Export) | `SuperbillPdf`, `resources/views/superbills/standard.blade.php` |
| Void, share | Void with a reason frees its sessions. Share puts it in the client's portal (Documents) and emails a notice with no health information | `VoidSuperbill`, `ShareSuperbill`, `Portal/DocumentController`, `pages/portal/Documents.vue` |
| Settings | Clinic profile: tax id (EIN). Settings, Billing, Superbills: billing address and email, pay to, footer, signature, video place of service, monthly day and auto-share. Providers: taxonomy, supervisor, whose details superbills show. Chart: "Monthly superbill" switch | `BillingSettingsController`, `settings/Billing.vue`, `ProviderRequest` |
| Monthly | Clinic chore `superbills:issue-monthly`, hourly: from the clinic's day on, last month's sessions for clients marked monthly, one per provider, once a month (a voided one isn't remade); each issued as its provider so behavioral diagnoses are readable; shared after N hours when the clinic asks | `IssueMonthlySuperbills`, `ClinicChore` |

Who may: `billing.charge` (clinic admin, billing role) issues, voids and shares; `billing.view` downloads. A billing-role user who is not the client's clinician can't read behavioral-health diagnoses (clinical RLS), so for those clients the clinician (or the admin who is the provider) issues it. Tests: `tests/Feature/SuperbillTest.php`.

## 3d. The clinic's own accounts, the chart, and clients under 18 (on main)

Each clinic texts, charges and emails from **its own** accounts, so its clients see the clinic, not Vistora, and the clinic's own BAA covers each service. Every provider is called over REST with `Http` (no SDKs), and its keys are stored encrypted on the clinic.

| Area | What | Where |
|---|---|---|
| Texting | The clinic's Twilio: it pastes its Account SID and token, picks a number, and Vistora sets the number's webhooks. A test code proves it. A daily chore checks each account and warns the clinic's admins when one stops working (`ConnectionStatus`, `ConnectionNeedsAttention`). Paused texting pauses must-reach messages into call tasks, never silence | `TwilioClient`, `TwilioWebhooks`, `CheckTexting`, `WatchTexting`, `TextingController`, `settings/Texting.vue`; `ClinicTextingTest` |
| Payments | The clinic's Stripe: saved cards, charge from the chart, history in the chart's Payments card | `StripeClient`, `ChargeClient`, `SyncPaymentCustomers`, `PaymentsController`; `PatientPaymentsTest` |
| Email | `ClinicMailbox::send()` is the only way a client email leaves. Mailbox on: from it. None or off: from Vistora, in the clinic's name. Paused: `EmailUnavailable`, so a must-reach message becomes a call task. Three ways in (Settings, Email): SMTP (any host, provider found from the MX in `config/mailboxes.php`, a free address like gmail.com allowed with a light warning), Google (Gmail API) and Microsoft 365 (Graph `sendMail`), both OAuth with PKCE; tokens refresh under a cache lock (Microsoft rotates the refresh token). Errors are sorted into `MailboxError` (sign in again, account, try later, the message) so the clinic is told what to do. Daily `email:check` | `app/Services/Mail`, `app/Actions/Email`, `EmailController`, `settings/Email.vue`; `ClinicEmailTest` |
| Sending at volume | `messages:send-queued` claims due rows in batches of 25 and hands each batch to a queued `DeliverQueuedMessages` job, so several workers send at once; an email is tried up to 3 times (`patient_messages.send_tries`) | `SendQueuedMessages`, `DeliverQueuedMessages`, `EmailPatient` |
| The chart | `PatientChart` presents it; the page is split into `components/patients/Chart*.vue`. Add or edit a client in one modal (`ClientDetailsModal`, `ClientForm`, `SaveClient`): address, emergency contact, preferred name, pronouns, language, phones. A version fingerprint stops two people's edits overwriting each other; possible duplicates are shown while typing (`PossibleDuplicates`, audited) | `ClientDetailsController`; `ClientDetailsTest`, `PatientChartTest` |
| Under 18 | `Patient::ADULT_AGE`. A minor has one or more guardians (`patient_contacts.is_guardian`, with their phone and email, each blind-indexed, and when they agreed to texts and to emails). Who gets the clinic's messages is the clinic's choice by age (Settings, Client texts: under `teen_from_age` the guardian; from it, both; defaults 12, Guardian, Both), and a chart may override it (`patients.minor_messages`). `MessagePatient` sends to each one it should reach; a guardian's copy starts "For Maya:". A guardian's reply, STOP and START find the client. A minor with no guardian on file still gets their own messages, and the chart says so. A form for a minor asks who signs (`Signer`, `patient_forms.signed_as`). A parent books for their child online or with Pulse: their name and relation (`PatientContact::GUARDIAN_RELATIONSHIPS`), and the phone, email and yes to texts are kept on the guardian, never as the child's. While the client is under 18 a guardian's number opens their chart (`Patient::scopeOnNumber`: Pulse's find_patient, verify_identity with `caller_is_guardian`, the caller's risk, the booking page's limits), and a code to prove who's calling goes to the guardian's phone. The day they turn 18 the front desk gets a "Turned 18" task (`QueueComingOfAge`, chore `clients:coming-of-age`), and the guardian's number stops opening the chart | `MinorMessages`, `ClinicSettings::minorMessagesAt`, `MessagePatient`, `ReceiveText`, `FindOrRegisterPatient`, `SendVerificationCode`; `MinorClientsTest`, `GuardianMessagesTest`, `OnlineBookingTest`, `PulseApiTest` |

A guardian here is a **contact** who receives messages. Portal access for a guardian (`patient_access_grants.relationship = guardian`, §5) is a separate, later slice: when it is built, the grant should point at the guardian's `patient_contacts` row, so there is one guardian, not two.

Server: the Google and Microsoft apps (`GOOGLE_CLIENT_*`, `MICROSOFT_CLIENT_*`, redirect URIs in `config/services.php`) must be created by Tareq. The Google app must be **In production**, because testing tokens expire after 7 days. Run more than one queue worker so batches send in parallel.

## 4. Deploying to staging

Only with Tareq's go-ahead, one deploy at a time, and only `main`:

```bash
aws login                                   # the AWS CLI, signed in (sessions last about 12 h)
bash docs/staging/deploy.sh                 # builds origin/main, sends it, waits, prints the server's output
bash docs/staging/deploy.sh fix.sql         # when a migration that already ran there was edited in place
bash docs/staging/deploy.sh fix.sql after.sql   # and SQL that runs after migrate ("-" for no first file)
```

`docs/staging/deploy.sh` builds main in a temporary worktree (your working copy is not touched), and then runs `docs/staging/server-deploy.sh` on the server. The server script:

- takes a database backup (the only one kept);
- applies the SQL file, if any, as the owner of the tables;
- runs `migrate --force`;
- applies the after file, if any, the same way (data moved into a table migrate just created, then old columns dropped);
- gives every clinic the new default list values (a clinic's own edits are kept);
- switches the release.

The server ends up with **the live release only, one backup, no script**, and S3 keeps only the live release.

It refuses to start when another deploy is running, or when a migration that already ran on the server was edited in place and no SQL file is given. A migration can be edited in place before launch (the repo rule), but the server already ran it, so the same change goes into a guarded SQL file: `ADD COLUMN IF NOT EXISTS`, `DO $$ … IF NOT EXISTS (SELECT FROM pg_constraint …)`, `CREATE OR REPLACE FUNCTION`, `DROP POLICY IF EXISTS` then `CREATE POLICY`. Copy functions and policies from the migration itself, so the two never drift (4a and 4b are worked examples). A step that must run **after** `migrate` (filling a table that migrate creates, dropping the columns it replaces) goes in the after file; `docs/staging/sql/appointment-procedures-before.sql` and `-after.sql` are a worked pair. Each file runs in one transaction, so a failed check stops the deploy before the switch.

Server facts: SMS stays on the `log` driver (the script refuses otherwise); there is no `migrator` login there (the app's login owns the tables); `php artisan tinker` runs as `www-data` with `HOME=/tmp`.

## 4a. Phase 1 on staging (deployed 2026-12-04, `e10e0ec`): how it was done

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

## 4b. The client portal on staging

The portal edited four migrations that already ran there, so after the backup and **before** `migrate --force`, in one transaction as the tables' owner (`SET LOCAL ROLE app_migrator`), each step guarded so it can run twice:

- `patients.date_of_birth` drops NOT NULL (and its comment);
- the CHECKs `patient_consents_source_enum` (+ `portal`), `tasks_task_type_enum` (+ `portal_intake`) and `patient_access_tokens_purpose_enum` (+ `portal_invite`) are dropped and added again with their column comments;
- the `features` row `client_portal` is inserted if missing.

`migrate --force` then creates `patient_accounts`, `patient_account_codes` and `patient_access_grants`. After it, the same way:

- `patient_access_tokens.patient_access_grant_id` (bigint, comment), its tenant FK `patient_access_tokens_organization_id_patient_access_grant_id_f` to `patient_access_grants (organization_id, id)` ON DELETE RESTRICT, its index `..._i`, and the CHECK `patient_access_tokens_invite_names_grant`;
- `core_pkg.grants_for_patient_account(bigint)` copied **from** `2026_12_01_000940_create_core_pkg_tenant_lookups.php` (same text, so the schema matches a fresh build), `REVOKE ALL … FROM PUBLIC`, `GRANT EXECUTE … TO app_runtime`, its comment.

Rehearsed on a copy built from the old migrations: the result matched a fresh build column for column, constraint for constraint and function for function. Staging sends real email (SMTP), so an invitation reaches whoever's address is typed; invitations hold no health information.

## 5. What is left

### Phases (agreed order)

1. ~~Diagnoses, CPT codes and fees~~ (on main and staging).
2. ~~Superbill~~ (§3c, on main and staging).
3. ~~Add-on codes~~ (on main and staging): `appointment_procedures`, a session's lines (§3); a superbill line per session line, paid spread over them main code first. Its server SQL (`docs/staging/sql/appointment-procedures-before.sql`, `-after.sql`) has run on staging: never run it again.
4. ~~Video join~~ (on main and staging): a session is joined from its own link (`appointments.video_url`, set from the calendar) or else its provider's room, only once it is going ahead (`Appointment::videoUrl()`, the one place every page, message and calendar file reads). It opens with the join reminder (`ReminderKind::JOIN_MINUTES` before) and closes 30 minutes after the end (`isVideoOpen`); the portal and the session's link show Join then, by themselves (`useVideoWindow`). Its server SQL (`docs/staging/sql/video-link-before.sql`) has run on staging. The video itself stays the provider's service (Doxy.me, Zoom, under their own BAA); a built-in video room would be a vendor decision.
5. **Measures** (next): standard questionnaires a client fills in, scored and followed over time; PHQ-9 (depression) and GAD-7 (anxiety) first. Both are free to use; check any other instrument's licence before adding it. A sketch to start from, not a decided design:
   - **What it builds on.** Forms already exist: `form_templates`, their published `form_template_versions` (`fields` jsonb, `FormFieldType`), and `patient_forms` (sent, filled in the portal or the session's link, answers encrypted, sealed with `content_hash`). Tasks (`TaskType`, `TaskPriority::Stat`) and the chart components (`Sparkline`, `ColumnChart`, `components/charts`) are there too.
   - **The instrument.** A measure is a form whose options carry points, plus what the score means: total range, score bands (PHQ-9: 0–4 minimal, 5–9 mild, 10–14 moderate, 15–19 moderately severe, 20–27 severe) and its critical items. The wording and scoring are the instrument's, so they come from the platform, the same for every clinic, and a clinic can't edit them. Decide the tables when starting (one migration per table, 3NF): likely a platform list of measures with their bands, and the score kept on the filled form or in a table of its own.
   - **Scoring.** Done by the app when the form is completed, never typed by hand; the score and band are stored with the filled form, so a later change of bands doesn't rewrite the past.
   - **Sending.** By hand from the chart, and on a rule (before each session, or every N sessions) that the clinic turns on. Mirror how Sessions Health does it for Danielle (ask her what she sends and how often).
   - **Critical item.** PHQ-9 item 9 (thoughts of self-harm) answered above 0: at once a `Stat` task for the client's provider and a mark on the chart; never only an email. On submitting, the client sees the crisis line (988) and that the clinic isn't watching in real time.
   - **In the chart.** A Measures card: each measure's latest score and band, a sparkline over time, the date sent and filled; the session note can show the latest score.
   - **Done when** a provider sends a PHQ-9, the client fills it in the portal, the chart shows the score and band and its trend, and a critical answer makes a Stat task; tests cover the scoring, the bands and the alert.
6. **Treatment plan**: problems (from the diagnoses), goals, objectives (one may target a measure), interventions, review date; versioned, signed like a note.

### Smaller follow-ups

- Danielle's session types still have no CPT code and no fee: what she bills and her fees are hers to set (Settings, Session types). A clinic adds a code the default list lacks in Settings, Lookup lists, Procedure codes (CPT): the code is typed and checked (CPT or HCPCS, `Constant::ENTERED_CODES`), and any code can be turned off.
- Superbills: a diagnosis order per line (today every code of a session points at the session's order), and modifiers per code beyond the place-of-service ones.

- A full history view for a chart with more than 10 resolved diagnoses (the chart says "the latest 10" and the count).
- Late-cancellation and no-show fees (sessions not held owe nothing today).
- A patient ledger (`patient_ledger_entries`, planned for P3) when refunds, adjustments and insurance come in; the balance is computed from sessions and payments until then.
- Portal: a warning before the idle timeout, so a client filling in their details doesn't lose what they typed.
- Portal: staff can't remove a client's email address while a portal grant points at it (the FK refuses); the page should say why, or offer to move the grant to another address.
- Portal, later slices: cancel or reschedule, messages, payments, guardian access (`relationship = guardian` is reserved).

### The clinic's own accounts and minors (§3d)

- Tested only against faked HTTP: a first real run on staging with a test Twilio number, Stripe in test mode, a Gmail and a Microsoft 365 mailbox.
- Under 18 on staging: the "Turned 18" task type edited `000550` in place, so run `bash docs/staging/deploy.sh docs/staging/sql/coming-of-age-before.sql` for that deploy (guarded, safe twice).
- The chart's duplicate check runs when adding a client, not when editing one.
- Phone numbers are US only.
- Payments: a card for a new client, and charging automatically after a session.
- The signer choice on the form page (who signs for a minor) has tests but has never been checked on screen.

### How the work was done (so the next person works the same way)

- Plan first for anything large, then phases, each tested and mergeable on its own; fix the cause, never patch a symptom; each fact once per screen.
- Before a commit: `vendor/bin/pint --dirty --format agent`, `npm run build`, the full suite green; look at every changed screen in a browser (Playwright screenshots) before calling it done.
- Never PHI in a URL or a log. Copy for clients is written for therapy clients: discreet by default.

### Before real patient data

- Staging holds no real PHI until the move to a US region under a BAA. SMS stays on the `log` driver.
