# Database Design

Status: **v3**. Phase 1 (P1) is migrated (`database/migrations/2026_12_0*`) with its models in `app/Models`. P2 and P3 are still design only.

- **Full schema with every column, type and foreign key:** [`database.dbml`](database.dbml) (95 tables). Paste it into [dbdiagram.io](https://dbdiagram.io) to see the whole diagram.
- **This file:** the rules, how the domains relate, the constraints that protect the data, and what is built in which phase.
- **Background research:** `reports/` and `research_notes/`.

## 1. Principles

1. **The patient file is the centre.** Every legacy program has one, so imports, the agent and staff screens all start from `patients`.
2. **One calendar, one engine.** The AI agent, staff and patient links all book through the same `AvailabilityService` and the same tables. There is nothing to sync, so the agent and the front desk can never disagree.
3. **The database protects the rules, not just the code.** That covers tenant isolation (RLS and composite FKs), double booking (`EXCLUDE`), signed notes (a trigger) and the audit trail (insert-only).
4. **Every piece of human work is a task.** Handoffs, approvals, callbacks and results all land in `tasks`, each with an owner and a deadline.
5. **Every automated action can be explained.** Agent tool calls, rule versions and AI outputs are all stored.

## 2. Naming rules

These extend [CONVENTIONS.md](CONVENTIONS.md).

| Kind | Rule | Example |
|---|---|---|
| Child table | Prefixed with its parent | `patient_phones`, `appointment_reminders` |
| Pivot | Both singular models, alphabetical | `appointment_type_provider`, `payer_provider` |
| Foreign key | `{singular}_id`; a second FK to the same table gets a role prefix | `rescheduled_from_appointment_id`, `covering_provider_id` |
| Who added / changed the row | Every table: `created_by_user_id`, `created_at`, `updated_by_user_id`, `updated_at` (gfc's ENTRY_USER / ENTRY_DATE / UPDATE_USER / UPDATE_DATE). Times from the database clock | `$table->auditColumns()` + `RecordsAuthors` |
| Who did a business action | `{verb}_by_type` (staff, agent, patient_link, system), and `{verb}_by_user_id` only when it is not the row's creator | `booked_by_type`, `cancelled_by_user_id` |
| How it was done | `{noun}_method` | `check_in_method`, `confirmation_method` |
| Point in time | `{event}_at` (timestamptz, UTC) | `checked_in_at`, `hold_expires_at` |
| Calendar date | `{event}_on` | `starts_on`, `due_on` |
| Time of day | `start_time`, `end_time` (local to the location) | |
| Length of time | `_minutes`, `_seconds` | `duration_minutes` |
| Money | `_cents` (integer) | `copay_cents` |
| Boolean | `is_` / `has_` / `can_` | `is_primary`, `can_agent_book` |
| Limits | `max_` / `min_` | `max_concurrent`, `min_notice_minutes` |
| Encrypted + searchable | Value encrypted, `{column}_hash` is the blind index | `number`, `number_hash` |
| Vendor ids | `external_{thing}_id`. **Never** the word "provider" for a vendor. Billing ids follow Laravel Cashier: `stripe_{thing}_id` | `external_call_id`, `stripe_price_id` |
| Numbers that are not keys | Never end in `_id` (`_id` means a foreign key) | `member_number`, `ein` |
| Allowed to | `can_` for permissions, `is_` for states | `can_agent_book`, `is_active` |
| Enum column | `status` for a lifecycle, `{thing}_type` for a classification (never `_kind`). A `_type` + `_id` pair with the same prefix is only ever a polymorphic link | `block_type`, `task_type`; `subject_type` + `subject_id` |
| Spelling | One spelling per word across tables, enums and code: `cancelled` (as in `cancellation`), `color` | `cancelled_at`, `color` |

## 3. Tenancy: how every relationship is protected

Every tenant-owned table follows the same four rules:

```sql
organization_id bigint NOT NULL REFERENCES organizations(id),
UNIQUE (organization_id, id),                                    -- lets children use composite FKs
FOREIGN KEY (organization_id, patient_id)
    REFERENCES patients (organization_id, id),                   -- a row can't point at another clinic's patient
-- RLS
ALTER TABLE x ENABLE ROW LEVEL SECURITY;
CREATE POLICY tenant ON x
    USING (organization_id = core_pkg.current_organization_id());
```

- **Three logins, three jobs** (`config/database.php`):
  - the app connects as its runtime login (`DB_USERNAME`, locally `vistora_app`), a member of `app_runtime` that owns no tables and cannot bypass RLS. Every request, job and command works as it;
  - migrations and seeds run as `app_migrator` (`DB_MIGRATOR_USERNAME`), the table owner, which RLS does not apply to (owners are exempt unless `FORCE ROW LEVEL SECURITY`; we rely on the separate role instead). `AppServiceProvider` switches `migrate*`, `db:seed`, `db:wipe` and `schema:dump` to that connection, so `php artisan migrate` needs nothing extra;
  - the platform console reads across clinics through `config('database.platform')`: in production a BYPASSRLS login the database admin creates, locally the migrator.
- Tests build and fill their data as the owner (phpunit's `DB_CONNECTION=migrator`); `RuntimeLoginTest` and the RLS tests switch to `app_runtime` to prove sign-in, a clinic screen and isolation work as the runtime login.
- Helpers: `$table->tenant()` and `$table->tenantForeignId('patient_id', 'patients')` (`App\Support\Tenancy\TenantBlueprint`), and `RowLevelSecurity::enable()` (`App\Support\Tenancy\RowLevelSecurity`).
- A web request sets the tenant on its own connection (`ResolveOrganization` through `CorePkg::enterOrganization`) and clears it in `terminate()`, so a reused connection (Octane, persistent connections) never carries it over. Jobs and tests set it per transaction (`set_config(…, true)`). A connection pooler must run in **session** mode: in PgBouncer's transaction mode a request's queries can land on different server connections.
- Unique constraints always include `organization_id`, e.g. `(organization_id, mrn)`.
- **Not tenant-owned:** `users`, `organizations`, and (P3) `patient_accounts`. A person can be staff or a patient at several clinics. Access into a clinic always goes through a tenant-owned link: `organization_user` or `patient_access_grants`.
- **Polymorphic links** (`tasks.subject_*`, `ai_outputs.subject_*`, `external_references.record_*`) can't have composite FKs. The Action that writes them checks the organization, and a test covers it.

### Packages: where the database functions live

Every database function lives in a **package**: a Postgres schema named `{area}_pkg`, the same idea as an Oracle package. Tables stay in `public`; functions never do. A function is always called by its full name (`scheduling_pkg.attendance_for(...)`), never through `search_path`, so a reader always knows where to look. The schemas are created in one place, `2026_12_01_000000_prepare_postgres.php` (`PACKAGES`), each with a `COMMENT ON SCHEMA` saying what it holds; `\dn+` in psql lists them.

The split between PHP and the database (the hybrid rule):

- **Eloquent does the CRUD.** Reading and writing rows stays in models and Actions, where it is tested and readable.
- **A package holds what must be true whoever writes the row**: guards (a signed note is final, a clinic never points at another clinic's row), work that must happen atomically with the write (attendees follow their session, the audit chain), and lookups that must run before the tenant is known.
- **PHP calls a package through one wrapper class per package** (`App\Support\Database\CorePkg` for `core_pkg`): a static method per function, so a model or middleware writes `CorePkg::tenantForApiToken($hash)` and never builds SQL with a function name in it. Trigger functions have no wrapper: the database calls them.
- A new function goes in the package of its area, in the migration of the table it belongs to; a function every area uses goes in `core_pkg`.
- Like Oracle's `USER_PKG.GET_USER_ID` and `*_GET_NAME` functions: who is acting and the clinic come from the session (`current_user_id()`, `current_organization_id()`), never from a parameter, and a stored code is printed through a name function (`lookup_name`), so procedures stay short and PHP passes only what the user chose.

| Package | Function | Kind | What it does |
|---|---|---|---|
| `core_pkg` | `current_organization_id()` | SQL, STABLE | The clinic this connection works for (`app.organization_id`), NULL when none. Every RLS policy reads it. |
| | `current_user_id()` | SQL, STABLE | The user acting on this connection (`app.user_id`, set by `CorePkg::actAs` at sign-in), NULL for the agent, jobs and imports. Procedures and triggers read it, so the code never passes who is acting. |
| | `set_updated_at()` | trigger | `updated_at` always comes from the database clock (`Stamps::on`). |
| | `set_authors()` | trigger | `created_by_user_id` / `updated_by_user_id` come from `current_user_id()` (`Stamps::on`, every table with author columns). Who created a row never changes. |
| | `lookup_name(list, code)` | SQL, STABLE | The name the current clinic's lookup list shows for a stored code. `CorePkg::lookupName` |
| | `guard_same_organization()` | trigger, SECURITY DEFINER | A row may point at a shared row or one of its own clinic's, never another clinic's (`Constraint::sameOrganization`). |
| | `tenant_for_api_token(hash)` | lookup, SECURITY DEFINER | The clinic of an API client token. `CorePkg::tenantForApiToken` |
| | `tenant_for_access_token(hash)` | lookup, SECURITY DEFINER | The clinic of a patient link. `CorePkg::tenantForAccessToken` |
| | `tenant_for_inbound_number(e164)` | lookup, SECURITY DEFINER | The clinic and location of a number a patient called or texted. `CorePkg::tenantForInboundNumber` |
| | `tenant_for_sent_text(provider_id)` | lookup, SECURITY DEFINER | The clinic of a text we sent, for a delivery report. `CorePkg::tenantForSentText` |
| | `tenant_for_booking_page(ulid)` | lookup, SECURITY DEFINER | The clinic of a public booking page. `CorePkg::tenantForBookingPage` |
| | `organizations_for_user(user_id)` | lookup, SECURITY DEFINER | The clinics a staff member can work in. `CorePkg::organizationsForUser` |
| `scheduling_pkg` | `blocked_range(p_starts_at, p_ends_at, p_before_minutes, p_after_minutes)` | SQL, IMMUTABLE | The time a visit blocks, buffers included (`appointments.blocked_range`, the no-double-booking constraint). |
| | `attendance_for(p_status)` | SQL, IMMUTABLE | An attendee's attendance for a session status. |
| | `appointment_attendees_follow_the_session()` | trigger | A session's attendees are added and kept in step with its status. |
| | `appointment_attendees_follow_the_group()` | trigger | A person who joins a group joins its upcoming sessions. |
| | `appointment_attendees_belong()` | constraint trigger | An attendee belongs to the session's group, checked at commit. |
| | `appointments_type_fits()` | trigger | A session type fits its people (one client, a couple, a family, a group). |
| | `appointments_take_the_billing()` | trigger | A new session is billed as its type's code and fee: its first `appointment_procedures` line. |
| | `appointment_procedures_keep_the_main_code()` | constraint trigger | A session's billing lines include its main code (position 1), checked at commit. |
| `clinical_pkg` | `progress_notes_signed_is_final()` | trigger | A signed progress note can't be changed or deleted; corrections are addenda. |
| | `patient_diagnoses_take_the_specialty()` | trigger | A diagnosis takes its provider's specialty (else the clinic's only one), so who reads it follows the clinical policy. |
| | `patient_diagnoses_move(p_from_patient_id, p_to_patient_id)` | SECURITY DEFINER | A merged chart's diagnoses move to the kept chart (codes it has already and a second primary are dropped), unseen by the merging user. |
| | `appointment_diagnoses_take_the_diagnosis()` | trigger, SECURITY DEFINER | A session's diagnosis pointer names a diagnosis of someone the session saw, and takes its specialty (so it reads like the diagnosis). |
| | `patient_measure_scores_take_the_specialty()` | trigger, SECURITY DEFINER | A measure's score takes its measure's specialty (so it reads like the other clinical records); a form that is no measure has none. |
| | `patient_measure_scores_record(p_patient_form_id, p_total_score, p_band_level, p_band, p_has_critical_answer)` | SECURITY DEFINER | Keeps a completed measure's score once, for the client who sent it and may not read clinical records. `ClinicalPkg::recordMeasureScore` |
| `billing_pkg` | `superbills_take_a_number()` | trigger | A superbill is numbered per clinic (SB-0001…), under a lock so two issued at once never share a number. |
| | `superbill_lines_once_per_session()` | trigger | A session is on one issued superbill at most; voiding the superbill frees it. |
| `agent_pkg` | `agent_conversations_number_location()` | trigger | A conversation takes its location from the number called. |
| `audit_pkg` | `audit_logs_chain()` | trigger, SECURITY DEFINER | Hash-chains each audit line to the previous line of its clinic. |
| `platform_pkg` | `plans_lock_prices_in_use()` | trigger, SECURITY DEFINER | A plan's prices are locked once a clinic is on it. |
| | `subscriptions_history()` | trigger | Every subscription change is kept in `subscription_changes`. |

`SECURITY DEFINER` functions run as the table owner so they see rows RLS hides; each pins `search_path = public` and, for lookups, `EXECUTE` is revoked from `PUBLIC` and granted to `app_runtime` only. A lookup returns ids for an exact match and nothing else.

### Specialties and features: one product for every kind of clinic

A clinic offers one or more **specialties** (behavioral health, primary care, eye care, cardiology...). They are rows, not code: a new specialty is a new row in `specialties`, plus the features it brings in `specialty_features`.

- `organization_specialties` lists what a clinic offers. Everything in a clinic that names a specialty points at it through `(organization_id, specialty_id)`: `provider_specialties`, `appointment_types.specialty_id`, and the clinical records. So the database itself keeps a clinic to its own specialties.
- A visit type of a one-specialty clinic takes that specialty on its own (`scheduling_pkg.appointment_types_take_the_specialty`). With several, the type names one.
- **Who reads a clinical record follows its specialty.** A note takes its specialty from its visit's type, and an addendum from its note (`clinical_pkg.clinical_records_take_the_specialty`). The clinical policy (`RowLevelSecurity::clinical`) keeps a row whose specialty is in `clinical_pkg.visible_specialties()`, asked once per query (a sub-select), never once per row: for a sensitive specialty (`specialties.is_sensitive`, behavioral health), only the clinic's active providers who practise it read the record. Jobs, the agent and staff who are not its clinicians don't. A visit with a note keeps a type of the note's specialty (`clinical_pkg.appointments_keep_the_note_specialty`). Notes follow their visit when charts are merged (`ON UPDATE CASCADE`), so a merge needs no right to read them.
- **Features** (`features`, `App\Enums\Feature`). A clinic has one per `core_pkg.feature_enabled`: its own exception in `organization_features` (set by the platform) wins; otherwise its plan must include the feature when plans gate it, and it must offer a specialty that brings it when specialties do. The code asks `clinic_has(Feature::X)` (route middleware `feature:x`), never a clinic id, name or specialty; `BackendConventionsTest` fails otherwise.
- Today `seeing_together` (couples, families, groups) comes with behavioral health. Crisis alerts stay on for every specialty. Plan features are listed but not enforced yet.
- **A clinic's request for something special** goes up this ladder and stops at the first step that answers it: (1) a setting or lookup list it already has; (2) its own data (form, template, later custom fields); (3) a feature for everyone, turned on by plan, specialty or exception; (4) the API (later webhooks); (5) a report everyone gets. Never a per-clinic branch, schema, column or `if`.

### What is encrypted, and why not everything

Disk encryption and RLS protect every column. On top of that, field encryption (`encrypted` cast) is used for values that identify a person outside our system or reveal care, and that we never search by part: phone numbers, emails, addresses, legacy chart numbers, insurance member numbers and subscriber details, contact people, free text written by or about the patient (`patient_note`, messages, transcripts, tool-call arguments and results, form answers, import rows, audit changes) and the clinic's EIN. Exact-match search on encrypted values uses blind indexes (`*_hash`, with a per-clinic key derived from `BLIND_INDEX_KEY`, never `APP_KEY`). Names and date of birth stay plain because staff search them by prefix all day; they are protected by RLS, disk encryption and the audit log.

### Normal form: where we stand

The schema is in **third normal form**: every column depends on its table's key, the whole key and nothing else, and a fact lives in one place. The review removed the copies that used to break this: a follow-up linked from both sides, columns repeating the row's author or time (`booked_by_user_id`, `uploaded_by_user_id`, `reviewed_at`, `attempted_at`, `sent_at` …), `appointment_status_changes` (the audit log and the status times already hold it), the current visit stage on the appointment (it is the latest stage change), `is_new_patient_only`, `is_accepting_new_patients`, `is_contained`, `identity_verified_at`, and the patient's own name copied into their insurance policy. A second pass removed three values that other rows already give: a reminder's `sent_at` (its message holds it), an import's `total_rows` / `imported_rows` / `failed_rows` (counted from `data_import_rows` by status) and a conversation's `duration_seconds` (`ended_at` minus `created_at`).

Where two columns could still contradict each other, a composite foreign key makes them agree: a rescheduled appointment, a follow-up, a waitlist entry, a task, a patient link or a form must name the same patient as the appointment they point at; a visit reason must belong to the booked appointment type. A reminder or an outreach attempt sent as a message has that message's channel, and a sent reminder must name its message. An override that names a scheduling rule is a `max_per_period` override.

Deliberate exceptions, each with a reason and a guard:

| Exception | Why | Guard |
|---|---|---|
| `organization_id` on child tables (it could be read from the parent) | Row Level Security filters each table on its own column | Composite foreign keys: it can never differ from the parent's |
| Snapshots on an appointment: `buffer_*_minutes`, `is_new_patient`, `continuity_match` | They record how things were **at booking**; the type or the patient's history may change later | Written once, by the booking Action |
| `appointments.status` next to its event times | The status is what the code and the overlap constraint use | CHECKs tie each status to its time |
| `tasks.patient_id` / `appointment_id` next to the polymorphic subject | Work queues filter by patient and appointment | Composite FK: appointment and patient agree |
| `jsonb` sets: `roles.permissions`, `api_clients.scopes`, `patient_access_tokens.scopes`, `schedule_template_blocks.appointment_categories`, `waitlist_entries.preferred_days` | Small sets of code-defined values, always read as a whole | CHECK on the allowed values where they drive scheduling |
| `providers.first_name` / `last_name` next to `users.name` | The legal clinician name (claims, NPI) is not the login display name | — |
| Per-clinic copies of the default lookup values | Each clinic edits its own list | — |
| `agent_conversations.location_id` next to `organization_phone_number_id` | A number can serve the whole clinic (no location), and web chats have no number; the location is the one the caller picked | Trigger: a number with a location fills it in and refuses a different one |
| Lookup hashes: `patient_emails.email_hash`, `patient_phones.number_hash`, `patient_identifiers.value_hash`, `agent_conversations.caller_phone_hash` | The value is encrypted, so equality search needs a keyed hash | Written by the model from the value, never by hand |
| `appointments.blocked_range` | The exclusion constraint that stops double booking needs a range column | A generated column: Postgres computes it from `starts_at`, `ends_at` and the buffers, and nothing can write it |
| `subscriptions.status` next to `trial_ends_on` / `cancelled_at`; `trial_ends_on` copied from the plan's `trial_days` | Status also holds states no date shows (`past_due`, `paused`); the trial is fixed at sign-up even if the plan changes | CHECKs: a trial has an end, `cancelled` exactly when `cancelled_at` is set. The price is never copied: a plan's price terms are locked once a clinic subscribes (trigger `plans_lock_prices_in_use`); a new price is a new plan |

### Indexes and foreign keys

- **Every foreign key has an index that starts with its columns**, `(organization_id, x_id)` for tenant tables (`tenantForeignId()` adds it). Pass `index: false` only when a wider index already starts with the same columns (`patient_consents`, `patient_messages`), never two indexes where one is the prefix of the other.
- **Except the links to `users`** (`created_by_user_id`, `approved_by_user_id` …, about 150 columns). A login is never deleted (the app role has no `DELETE` on `users`; someone who leaves loses their `organization_user` link), so nothing ever checks those keys and an index would only slow every insert. A link that screens filter on gets a composite index instead, e.g. `tasks (organization_id, assigned_to_user_id, status)`.
- **Cascade only to rows that mean nothing alone**: pivots, template blocks, reminders, offers, outreach attempts, comments, import rows, plan features. Everything else is `RESTRICT`; records are retired with `is_active`, `deleted_at` or a status.
- **Pivots with data or authors have a Pivot model** (`OrganizationUser`, `OrganizationUserRole`, `LocationProvider`, `PayerProvider`, `AppointmentTypeProvider`, `UserWorkQueue`) used through `->using()`, so `attach()` and `sync()` fill `organization_id` and the authors like any other row.

## 4. Domain map

```mermaid
flowchart LR
  ORG[Organization & staff<br/>organizations · locations · users · roles · providers] --> SETUP
  ORG --> PAT
  PAT[Patient file<br/>patients · phones · identifiers · consents · documents · insurance] --> APPT
  SETUP[Scheduling setup<br/>appointment_types · visit_reasons · schedule_templates · rules] --> APPT
  APPT[Appointments<br/>appointments · waitlist · follow_up_requests · reminders] --> CLIN
  APPT --> WORK
  AGENT[AI agent<br/>conversations · tool_calls · handoffs · escalation_rules] --> APPT
  AGENT --> WORK
  WORK[Staff work<br/>work_queues · tasks · task_events]
  LINKS[Patient links<br/>access_tokens · form_requests · patient_messages] --> APPT
  CLIN[Clinical P2<br/>encounters · notes · orders · referrals]
  IMPORT[Legacy import<br/>data_imports · mappings · external_references] --> PAT
  IMPORT --> APPT
  SEC[Security<br/>audit_logs · api_clients]
```

## 5. Relationships by domain

The diagrams show keys and relationships only. Columns are in `database.dbml`.

### 5.1 Organization, staff and providers

```mermaid
erDiagram
  organizations ||--o{ locations : has
  organizations ||--o{ organization_user : employs
  users ||--o{ organization_user : "works at"
  organization_user ||--o{ organization_user_role : holds
  roles ||--o{ organization_user_role : "granted as"
  locations |o--o{ organization_user_role : "limited to"
  organizations ||--o{ providers : has
  users |o--o| providers : "logs in as"
  providers ||--o{ location_provider : "works at"
  locations ||--o{ location_provider : hosts
  care_teams ||--o{ care_team_members : has
  providers |o--o{ care_team_members : "is in"
  providers ||--o{ provider_coverages : "covered / covering"
  providers ||--o{ provider_supervisions : "supervises / supervised"
```

- A user can be a member of many organizations and hold several roles in each, optionally per location.
- A provider may or may not be a user. Some providers never log in; the front desk books for them.

### 5.2 The patient file

```mermaid
erDiagram
  patients ||--o{ patient_identifiers : "old chart numbers"
  patients ||--o{ patient_phones : has
  patients ||--o{ patient_emails : has
  patients ||--o{ patient_addresses : has
  patients ||--o{ patient_contacts : "emergency / guardian"
  patients ||--o{ patient_consents : gives
  patients ||--o{ patient_documents : has
  patients ||--o{ insurance_policies : has
  payers ||--o{ insurance_policies : covers
  payers ||--o{ payer_provider : "accepted by"
  providers ||--o{ payer_provider : accepts
  patients ||--o{ patient_care_team_members : "cared for by"
  providers |o--o{ patients : "primary provider"
  patients ||--o{ patient_merges : "merged into"
```

- **Phone and email** live in child tables, encrypted, and are searched by `*_hash`. A caller is found by `patient_phones.number_hash`.
- **`patient_consents` is append-only.** The latest row per `consent_type` decides whether the agent may call or text.
- **`payer_provider`** lets the agent check insurance before offering a slot. Offering a slot and then saying "we don't take your insurance" is a top complaint about competitors.

### 5.3 Scheduling setup: how a provider's week is built

```mermaid
erDiagram
  providers ||--o{ schedule_templates : has
  locations ||--o{ schedule_templates : "at"
  schedule_templates ||--o{ schedule_template_blocks : "split into"
  appointment_types ||--o{ appointment_type_provider : "offered by"
  providers ||--o{ appointment_type_provider : offers
  appointment_types ||--o{ visit_reasons : "chosen by"
  providers |o--o{ scheduling_rules : "limited by"
  providers ||--o{ provider_absences : takes
  locations |o--o{ location_closures : closes
```

How availability is computed for "patient X, reason R, around date D":

1. `visit_reasons` → `appointment_types` → duration (`appointment_type_provider.duration_minutes` if the provider overrides it, otherwise the type default).
2. Candidate providers: `appointment_type_provider`, filtered by `payer_provider` and `providers.is_accepting_new_patients` when the patient is new.
3. Order them for continuity: the patient's own provider, then their care team, then anyone at the location (`continuity_match`).
4. Open time = template blocks of the right `block_type` / category, where `can_agent_book` or `can_patient_book` matches the channel, minus `provider_absences`, `location_closures`, external calendar busy time, and appointments already blocking.
5. Apply `scheduling_rules` (e.g. max 3 new patients a day) and `min_notice_minutes` / `max_days_ahead`.

Nothing is stored. The result is computed on request and the rules version is saved with the booking.

### 5.4 Appointments and follow-up

```mermaid
erDiagram
  patients ||--o{ appointments : books
  providers ||--o{ appointments : sees
  locations ||--o{ appointments : at
  appointment_types ||--o{ appointments : "is a"
  visit_reasons |o--o{ appointments : "because of"
  appointments |o--o| appointments : "rescheduled from"
  appointment_series |o--o{ appointments : "part of"
  appointments ||--o{ appointment_procedures : "billed as"
  appointments ||--o{ appointment_status_changes : history
  appointments ||--o{ appointment_stage_changes : "flow board"
  visit_stages |o--o{ appointments : "current stage"
  appointments ||--o{ appointment_reminders : sends
  appointments ||--o{ appointment_rule_overrides : "broke rule"
  appointments ||--o{ appointment_resources : uses
  patients ||--o{ waitlist_entries : waits
  waitlist_entries ||--o{ waitlist_offers : "offered"
  waitlist_offers |o--o| appointments : "became"
  patients ||--o{ follow_up_requests : "due back"
  follow_up_requests |o--o| appointments : "fulfilled by"
  follow_up_requests ||--o{ follow_up_outreach_attempts : "contacted"
  agent_conversations |o--o{ appointments : "booked in"
```

**A video session is joined** from its own link (`appointments.video_url`, https only, set from the calendar) or else its provider's room (`providers.telehealth_url`), only while it is going ahead; `Appointment::videoUrl()` is the one place that decides it.

### 5.5 Staff work and the AI agent

```mermaid
erDiagram
  work_queues ||--o{ tasks : holds
  users |o--o{ tasks : "assigned / claimed"
  users ||--o{ user_work_queue : "member of"
  work_queues ||--o{ user_work_queue : has
  tasks ||--o{ task_events : history
  patients |o--o{ tasks : about
  appointments |o--o{ tasks : about
  agent_conversations ||--o{ agent_messages : transcript
  agent_conversations ||--o{ agent_tool_calls : did
  api_clients ||--o{ agent_tool_calls : "as"
  agent_conversations ||--o{ agent_handoffs : escalated
  agent_handoffs ||--|| tasks : "is a"
  agent_escalation_rules |o--o{ agent_handoffs : triggered
  agent_conversations ||--o{ identity_verifications : verified
  agent_conversations ||--o{ agent_conversation_reviews : "QA"
  ai_prompts |o--o{ agent_conversations : "ran with"
```

### 5.6 Patient links (P1, no account)

```mermaid
erDiagram
  patients ||--o{ patient_access_tokens : "gets link"
  appointments |o--o{ patient_access_tokens : "for"
  follow_up_requests |o--o{ patient_access_tokens : "book follow-up"
  patient_access_tokens ||--o{ identity_verifications : "step-up"
  form_templates ||--o{ form_requests : "sent as"
  patient_access_tokens |o--o{ form_requests : opens
  patients ||--o{ patient_messages : "sms / email"
  patient_messages |o--o{ appointment_reminders : delivers
```

A link opens one appointment or one form. It never shows clinical data. Changing details needs a step-up: date of birth plus an SMS code, recorded in `identity_verifications`. `patient_access_tokens.patient_account_id` is already there for P3, so the full portal can be added without rebuilding the table.

### 5.7 Clinical (P2)

```mermaid
erDiagram
  appointments |o--o| encounters : "becomes"
  encounters ||--o{ clinical_notes : has
  clinical_notes ||--o{ clinical_note_addenda : "corrected by"
  encounters ||--o{ encounter_diagnoses : has
  encounters ||--o{ encounter_procedures : has
  encounters |o--o{ orders : places
  orders ||--o{ order_results : returns
  patients ||--o{ referrals : has
  encounters |o--o{ follow_up_requests : "return in…"
  ai_outputs |o--o{ clinical_notes : drafted
```

### 5.8 Lookup lists (constants)

Same idea as gfc's `CONSTANT_TB` / `CONSTANT_DETAILS_TB`, with names instead of numbers.

```mermaid
erDiagram
  constants ||--o{ constant_details : "values"
  organizations ||--o{ constant_details : "own copy"
```

| Table | Columns | Notes |
|---|---|---|
| `constants` | code (`cancellation_reasons`), name, description | One row per list. Not tenant-owned |
| `constant_details` | organization_id, constant_id, code (`patient_sick`), name, sort_order, is_active | Each clinic edits its own values. `is_active = false` retires a value without breaking old records |

Other tables store the **code**, never the id:

| Column | List |
|---|---|
| `appointments.cancellation_reason` | `cancellation_reasons` |
| `patient_contacts.relationship` | `contact_relationships` |
| `patient_phones.phone_type` | `phone_types` |
| `patient_addresses.address_type` | `address_types` |
| `patients.preferred_language` | `languages` |
| `patients.gender_identity` | `gender_identities` |
| `providers.credentials` | `provider_credentials` |
| `providers.specialty` | `specialties` |
| `appointment_types.procedure_code`, `appointment_procedures.procedure_code` | `procedure_codes` (CPT) |

**Diagnosis codes are not a constant list.** ICD-10-CM is a national code set of thousands of lines that no clinic edits: `diagnosis_codes` holds the behavioral part of the CMS release (F, R45, Z55-Z73 and a few more), shared by every clinic and read-only to the app. A chart's diagnoses are `patient_diagnoses` (clinical, so only its clinicians read them): one current line per code, at most one primary, a resolved line stays as history.

**What a session is billed as** is its lines, `appointment_procedures`: one per code (unique per session), in order, each with units and its own fee, so a session owes their sum. The first line is copied from its type when it is booked (by `scheduling_pkg.appointments_take_the_billing`, after insert, however it is booked); a type's fee needs its code, and neither a type nor a session's first line is an add-on (`Constant::ADD_ON_PROCEDURE_CODES`: 90785, 90833, 90836, 90838, 90840). The provider changes the main code and adds add-ons (90785) beside the note, until the session is on an issued superbill. A code or fee given to a type later reaches the sessions that have none yet.

**Superbills** (Phase 2): what an out-of-network client sends their insurer.

```mermaid
erDiagram
  patients ||--o{ superbills : "issued for"
  providers ||--o{ superbills : "rendering"
  superbills ||--o{ superbill_diagnoses : "lists A to L"
  patient_diagnoses ||--o{ superbill_diagnoses : "as"
  superbills ||--o{ superbill_lines : "bills"
  appointments ||--o{ superbill_lines : "billed on"
  superbill_lines ||--o{ superbill_line_modifiers : "up to 4"
  superbill_lines ||--o{ superbill_line_diagnoses : "points at (up to 4)"
  superbill_diagnoses ||--o{ superbill_line_diagnoses : "pointed at"
  appointments ||--o{ appointment_diagnoses : "addressed (clinical)"
```

- `superbills` is the issued document: period, totals, status (`issued | voided`), who issued it (`staff | system` for the monthly run), when it went to the client's portal (`shared_at`), and `snapshot`, encrypted: everything it prints, as it was. The PDF is drawn from the snapshot (`layout`, `layout_version` name the Blade view), so a later change to the chart or settings never changes an issued superbill, and no file is stored. Only `status`, `shared_at` and the void columns may change (`RowLevelSecurity::appendOnly`).
- Lines are plain rows so reports, statements and later claims read them without the snapshot: one line per session and code billed (an add-on code is its own line), its modifiers and its diagnosis pointers rows of their own, in order. The letters (A, AB) are computed from positions, never stored.
- `appointment_diagnoses` keeps the diagnoses a session addressed, filled when its note is signed (or the superbill issued) from the diagnoses in effect that day, or chosen and ordered (up to four, rank 1 = A) by the session's provider on the note's Billing card, even after signing, until the session is on an issued superbill; every superbill line of the session points at them in that order. It is clinical, like the diagnoses: billing staff who are not the client's clinicians can't read behavioral-health diagnoses, so the monthly run issues each superbill as its provider (`CorePkg::actAs`).
- Settings on `organization_settings` (billing address, pay to, footer, signature, telehealth place of service, monthly day and auto-share), `providers` (taxonomy, supervisor, `superbill_shows`) and `patients.has_monthly_superbill`.

**Enum or constant?** If the code branches on the value (`appointments.status`, `block_type`, `booked_by_type`), it is a PHP enum. If it is only shown, picked and reported on, and clinics may want their own values, it is a constant list.

Defaults live in `App\Actions\Settings\InstallDefaultConstants`. Running it again adds missing values and keeps the clinic's edits.

### 5.9 Platform: plans, subscriptions, usage

The company that runs Vistora, not a clinic. Read and written by the platform console only, through its own database login (`config('database.platform')`, BYPASSRLS in production). The console never reads patient tables.

```mermaid
erDiagram
  users ||--o| platform_staff : "works for the platform"
  plans ||--o{ plan_features : "unlocks"
  plans ||--o{ subscriptions : "sold as"
  organizations ||--o{ subscriptions : "history"
  organizations ||--o{ usage_records : "per month"
```

| Table | Columns | Notes |
|---|---|---|
| `platform_staff` | user_id (unique), role (owner / billing / support), is_active | Clinics can't read this table at all |
| `plans` | code, name, price_per_provider_cents, included_ai_minutes, included_sms_segments, ai_minute_overage_cents, sms_segment_overage_cents, trial_days, sort_order, is_active, stripe_price_id | Amounts in cents. Included amounts are per provider per month. Retired plans stay for old subscriptions |
| `plan_features` | plan_id, feature | `App\Enums\Feature` |
| `subscriptions` | organization_id, plan_id, status, provider_seats, trial_ends_on, current_period_starts_on / _ends_on, cancelled_at, cancellation_reason, stripe_subscription_id | At most one not cancelled per clinic (`subscriptions_one_current`); a cancelled one stays as history. Clinics may read their own, never change it |
| `usage_records` | organization_id, metric, month_starts_on, quantity | One row per clinic, metric and month; `UsageRecord::add()` increments it |

Revenue is never stored: monthly revenue = seats × plan price for `active` and `past_due` subscriptions (`Subscription::monthlyRevenueCents()`).

## 6. Constraints that protect the data

**No double booking**, per provider and per concurrency slot:

```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

-- blocked_range = [starts_at - buffer_before, ends_at + buffer_after): a GENERATED ... STORED column over
-- scheduling_pkg.blocked_range(), an IMMUTABLE wrapper (minute intervals don't depend on the time zone).

ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap
  EXCLUDE USING gist (
    organization_id WITH =, provider_id WITH =, concurrency_slot WITH =, blocked_range WITH &&
  ) WHERE (status IN ('requested', 'pending', 'confirmed', 'checked_in') AND NOT is_overbooked AND deleted_at IS NULL);
```

- Wave scheduling: a block with `max_concurrent = 2` lets two appointments overlap, in `concurrency_slot` 1 and 2. A third one is rejected by the database.
- An overbooking is staff-only (`is_overbooked = true`), capped by `max_overbook`, and logged in `appointment_rule_overrides`.
- `requested` (awaiting staff approval) and `pending` (agent hold) both hold the time.
- The constraint can't use `now()`, so a job flips expired `pending` holds to `expired` every minute. The booking Action also expires stale holds on the same provider inside its transaction.
- SQLSTATE `23P01` → HTTP 409, and the API returns the next free slots.
- `appointment_resources` has the same constraint per `bookable_resource_id`.

**Fixed values are checked by the database.** Every column with a fixed set of values has a CHECK named `{table}_{column}_enum`. The list of values is written out in the migration (so a migration always builds the same schema), and `ModelRelationsTest` fails if it ever differs from the PHP enum the model casts to. Adding an enum case therefore always comes with a migration.

**Shared rows are read-only for clinics.** `roles` and `ai_prompts` have rows shared by everyone (`organization_id IS NULL`). Clinics can read them but only insert, update or delete their own rows (separate RLS policies per command). A trigger (`core_pkg.guard_same_organization`) refuses `organization_user_role.role_id`, `work_queues.role_id` and `agent_conversations.ai_prompt_id` when they point at another clinic's row.

**Finding the clinic before it is known.** RLS hides everything until `app.organization_id` is set, so the `SECURITY DEFINER` lookups in `core_pkg` return only an organization id for an exact match (API token, patient link, number called, text sent, booking page, a user's clinics; see Packages in §3), called from PHP through `CorePkg`.

**History can't be rewritten.** The history tables are insert-only for the app role. Two keep a few updatable columns through column grants: `patient_messages` (`status`, `sent_at`, `external_message_id`) and `agent_tool_calls` (`status`, `result`, `appointment_id`, `duration_ms`). A consent is never edited: refusing or withdrawing is a new row with `is_granted = false`. Audit log partitions are only reachable through the parent (`RowLevelSecurity::protectPartition()` for every new month).

**One source of truth per fact.** A follow-up and its visit are linked only by `follow_up_requests.appointment_id` (unique). A block is restricted only by `appointment_categories`. "New patients welcome?" is only `providers.new_patient_policy`. Whether the agent finished on its own is derived from `agent_conversations.outcome`. `appointments.visit_stage_id` is the one deliberate copy (also derivable from `appointment_stage_changes`), kept for a fast flow board; `tasks.patient_id` / `appointment_id` sit next to the polymorphic subject on purpose, for filtering.

**No overlaps where there must be one at a time:** appointments per provider and slot; insurance policies per patient and coverage order (`daterange` exclusion); payer contracts per provider and location; blocks of one schedule template.

**Unique rules:** one primary phone, email and address per patient; the same phone once per patient; one provider row per user per clinic; one active version per prompt; unique names for locations, payers, work queues, visit reasons and visit stages within a clinic; user emails unique whatever their case.

**State rules:** a cancelled appointment has `cancelled_at`, a checked-in one `checked_in_at`, a completed one `completed_at`; `pending` and `requested` appointments have a deadline (`hold_expires_at`); a staff booking names the user, an agent booking its conversation; approval time and approver come together; a claimed task has who and when, a done task `completed_at`; a scheduled follow-up points at its appointment; an ended conversation has `ended_at`; a deceased patient has `deceased_on`; `concurrency_slot` and `max_concurrent` are at most 10; every date range ends after it starts.

**Safe retries**: `UNIQUE (organization_id, idempotency_key)` on appointments, plus `api_idempotency_keys`. The agent can retry a timed-out request without booking twice.

**Concurrent edits by staff**: `lock_version` on appointments (optimistic locking).

**Signed notes are immutable**: a `BEFORE UPDATE OR DELETE` trigger on `progress_notes` (`clinical_pkg.progress_notes_signed_is_final`) rejects changes once `signed_at` is set. Corrections go in `progress_note_addenda`.

**Append-only tables** (no UPDATE/DELETE granted to `app_runtime`): `audit_logs`, `appointment_status_changes`, `appointment_stage_changes`, `task_events`, `patient_consents`, `patient_messages`, `agent_messages`, `agent_tool_calls`, `patient_ledger_entries`.

**The audit trail writes itself and can't be rewritten.** Every sign-in attempt (`RecordSignIn`: `login`, `login_failed` with the email typed, `lockout`), patient search (`PatientController@filter`) and every create, change or delete in the patient file and appointments (the `RecordsAuditTrail` model trait) goes through `RecordAuditEvent`. A change stores the field names only; `changes` is encrypted. The database sets `occurred_at` and the chain: a `BEFORE INSERT` trigger locks the clinic's chain, stores the previous line's hash in `previous_row_hash` and hashes the line with it into `row_hash`, so an edited or deleted line breaks every hash after it.

**CHECKs worth naming**:

- `ends_at > starts_at`.
- `tasks`: `work_queue_id IS NOT NULL OR assigned_to_user_id IS NOT NULL`.
- `care_team_members` and `patient_care_team_members`: exactly one of `provider_id` / `user_id`.
- `appointments`: `hold_expires_at IS NOT NULL` when `status = 'pending'`.

## 7. Lifecycles

**Appointment status** (fixed enum, the code depends on it):

```
            ┌──────────► expired        (hold never confirmed)
 pending ───┤
            └──► confirmed ──► checked_in ──► completed
requested ──┘        │             │
 (needs approval)    └──► cancelled / no_show
```

**Visit stage** (configurable per clinic, only while checked in): Arrived → Waiting → In room → With provider → Checkout.

**Task**: `open` → `claimed` → (`waiting`) → `done` | `cancelled`. Overdue tasks escalate after `work_queues.escalate_after_minutes`.

**Follow-up request**: `open` → `contacted` → `scheduled` → `completed`. It reopens if the appointment is cancelled or the patient doesn't show, and it can also end as `declined` / `expired` / `cancelled`.

## 8. Where humans step in (and the tables behind it)

| When | What happens | Tables |
|---|---|---|
| Red-flag symptom, even mid-booking | The agent stops, reads the clinician-approved 911/988 script, then warm-transfers | `agent_escalation_rules`, `agent_handoffs`, `tasks` (stat) |
| Never-automate topic (clinical question, payment dispute, ID failed) | Warm transfer, or a callback task with a deadline | `agent_handoffs`, `tasks` |
| Type needs approval (`is_staff_approval_required`) | Appointment `requested`, an approval task, then an SMS confirmation | `appointments`, `tasks` |
| Staff break a scheduling rule | Allowed, but a reason is recorded | `appointment_rule_overrides` |
| Quality | Sample conversations reviewed | `agent_conversation_reviews` |

## 9. Phases

| Phase | What it delivers | Tables |
|---|---|---|
| **P1: MVP** | Multi-tenant clinic, lookup lists (constants, constant_details), patient file, templates and rules, appointments, waitlist, follow-ups, staff tasks, AI agent, patient links, legacy import, audit | users, organizations, locations, organization_user, roles, organization_user_role, providers, location_provider · patients, patient_identifiers, patient_phones, patient_emails, patient_addresses, patient_contacts, patient_consents, patient_documents · payers, payer_provider, insurance_policies · appointment_types, appointment_type_provider, visit_reasons, schedule_templates, schedule_template_blocks, scheduling_rules, provider_absences, location_closures, visit_stages · appointment_series, appointments, appointment_rule_overrides, appointment_status_changes, appointment_stage_changes, appointment_reminders, waitlist_entries, waitlist_offers, follow_up_requests, follow_up_outreach_attempts · work_queues, user_work_queue, tasks, task_events · organization_phone_numbers, agent_conversations, agent_messages, agent_tool_calls, agent_handoffs, agent_escalation_rules, identity_verifications, agent_conversation_reviews, ai_prompts · patient_access_tokens, form_templates, form_requests, patient_messages · data_imports, data_import_rows, import_column_mappings, import_value_mappings, external_references · audit_logs, api_clients, api_idempotency_keys |
| **P2: Clinical & teams** | Encounters, notes, results loop, care teams, coverage, rooms, calendar sync, eligibility, open API | care_teams, care_team_members, patient_care_team_members, provider_coverages, provider_supervisions, break_glass_accesses, patient_merges · bookable_resources, appointment_resources, external_calendar_connections · eligibility_checks · encounters, clinical_notes, clinical_note_addenda, encounter_diagnoses, encounter_procedures, orders, order_results, referrals · ai_outputs · webhook_subscriptions, data_exports |
| **P3: Portal & billing** | Full patient account, proxies, secure messaging, billing | patient_accounts, patient_access_grants, patient_message_threads, notification_preferences · claims, claim_lines, payments, patient_ledger_entries |

In P1, the continuity order uses `patients.primary_provider_id`. Care teams take over in P2.

## 10. Changes to the existing `patients` migration

| Now | Becomes |
|---|---|
| `mrn` unique globally | `UNIQUE (organization_id, mrn)` |
| no `organization_id` | `organization_id` + RLS + `UNIQUE (organization_id, id)` |
| `phone`, `email` columns | moved to `patient_phones` / `patient_emails`, encrypted with a hash index |
| — | add `middle_name`, `gender_identity`, `preferred_language`, `preferred_contact_channel`, `primary_provider_id`, `care_team_id` |
| `PatientFilter` searches phone with `LIKE` | exact match on `number_hash` (full number) |

## 11. Decisions taken

1. **PostgreSQL everywhere**, development and tests included. SQLite is no longer supported: RLS and `EXCLUDE` are Postgres-only.
2. **Roles**: our own `roles.permissions` (jsonb), because roles are scoped per location.
3. **Enums as `varchar` + PHP enum** rather than Postgres enum types, so adding a value needs no migration lock. `appointments.status` also has a CHECK.
4. **Lists are `jsonb` arrays** (`scopes`, `appointment_categories`, `preferred_days`), and encrypted JSON is stored as `text`.

## 12. Still to build on top of P1

- On each server: create the runtime login (member of `app_runtime`) and the platform console's BYPASSRLS login, then point `DB_USERNAME` / `DB_MIGRATOR_USERNAME` / `DB_PLATFORM_CONNECTION` at them. Until then a server's `DB_USERNAME` is the owner and everything keeps working, without RLS.
- Stripe Billing: fill `stripe_*` ids and let its webhooks change `subscriptions.status`.
- Models, factories and Actions for the P1 tables (only `Organization`, `Patient` and `PatientPhone` exist so far).
- A scheduled job that expires `pending` holds, and one that creates next month's `audit_logs` partition.
