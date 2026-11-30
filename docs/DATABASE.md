# Database Design

Status: **v3**. Phase 1 (P1) is migrated (`database/migrations/2026_12_0*`) with its models in `app/Models`. P2 and P3 are still design only.

- **Full schema with every column, type and foreign key:** [`database.dbml`](database.dbml) (93 tables). Paste it into [dbdiagram.io](https://dbdiagram.io) to see the whole diagram.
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
| Who did it | `{verb}_by_user_id` | `cancelled_by_user_id`, `approved_by_user_id` |
| Point in time | `{event}_at` (timestamptz, UTC) | `checked_in_at`, `hold_expires_at` |
| Calendar date | `{event}_on` | `starts_on`, `due_on` |
| Time of day | `start_time`, `end_time` (local to the location) | |
| Length of time | `_minutes`, `_seconds` | `duration_minutes` |
| Money | `_cents` (integer) | `copay_cents` |
| Boolean | `is_` / `has_` / `can_` | `is_primary`, `can_agent_book` |
| Limits | `max_` / `min_` | `max_concurrent`, `min_notice_minutes` |
| Encrypted + searchable | Value encrypted, `{column}_hash` is the blind index | `number`, `number_hash` |
| Vendor ids | `external_{thing}_id`. **Never** the word "provider" for a vendor | `external_call_id` |
| Enum column | Named for what it classifies | `booked_via`, `block_kind` |

## 3. Tenancy: how every relationship is protected

Every tenant-owned table follows the same four rules:

```sql
organization_id bigint NOT NULL REFERENCES organizations(id),
UNIQUE (organization_id, id),                                    -- lets children use composite FKs
FOREIGN KEY (organization_id, patient_id)
    REFERENCES patients (organization_id, id),                   -- a row can't point at another clinic's patient
-- RLS
ALTER TABLE x ENABLE ROW LEVEL SECURITY;
ALTER TABLE x FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant ON x
    USING (organization_id = current_setting('app.organization_id')::bigint);
```

- The app connects as a login granted `app_runtime`, which owns no tables and cannot bypass RLS. Migrations run as `app_migrator`, the table owner, which RLS does not apply to (owners are exempt unless `FORCE ROW LEVEL SECURITY`; we rely on the separate role instead).
- Helpers: `$table->tenant()` and `$table->tenantForeignId('patient_id', 'patients')` (`App\Support\Tenancy\TenantBlueprint`), and `RowLevelSecurity::enable()` (`App\Support\Tenancy\RowLevelSecurity`).
- The tenant is set per transaction with `set_config('app.organization_id', ?, true)`. Never set it per session, because PgBouncer would leak it to the next request.
- Unique constraints always include `organization_id`, e.g. `(organization_id, mrn)`.
- **Not tenant-owned:** `users`, `organizations`, and (P3) `patient_accounts`. A person can be staff or a patient at several clinics. Access into a clinic always goes through a tenant-owned link: `organization_user` or `patient_access_grants`.
- **Polymorphic links** (`tasks.subject_*`, `ai_outputs.subject_*`, `external_references.record_*`) can't have composite FKs. The Action that writes them checks the organization, and a test covers it.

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
  schedule_template_blocks ||--o{ appointment_type_schedule_template_block : "limited to"
  appointment_types ||--o{ appointment_type_schedule_template_block : allowed
  appointment_types ||--o{ appointment_type_provider : "offered by"
  providers ||--o{ appointment_type_provider : offers
  appointment_types ||--o{ visit_reasons : "chosen by"
  providers |o--o{ scheduling_rules : "limited by"
  providers ||--o{ provider_time_off : takes
  locations |o--o{ location_closures : closes
```

How availability is computed for "patient X, reason R, around date D":

1. `visit_reasons` → `appointment_types` → duration (`appointment_type_provider.duration_minutes` if the provider overrides it, otherwise the type default).
2. Candidate providers: `appointment_type_provider`, filtered by `payer_provider` and `providers.is_accepting_new_patients` when the patient is new.
3. Order them for continuity: the patient's own provider, then their care team, then anyone at the location (`continuity_match`).
4. Open time = template blocks of the right `block_kind` / category, where `can_agent_book` or `can_patient_book` matches the channel, minus `provider_time_off`, `location_closures`, external calendar busy time, and appointments already blocking.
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
  appointment_series |o--o{ appointments : "part of (P2)"
  appointments ||--o{ appointment_status_changes : history
  appointments ||--o{ appointment_stage_changes : "flow board"
  queue_stages |o--o{ appointments : "current stage"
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

**Enum or constant?** If the code branches on the value (`appointments.status`, `block_kind`, `booked_via`), it is a PHP enum. If it is only shown, picked and reported on, and clinics may want their own values, it is a constant list.

Defaults live in `App\Actions\Settings\InstallDefaultConstants`. Running it again adds missing values and keeps the clinic's edits.

## 6. Constraints that protect the data

**No double booking**, per provider and per concurrency slot:

```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

-- blocked_range = [starts_at - buffer_before, ends_at + buffer_after), kept by a BEFORE INSERT/UPDATE
-- trigger (a generated column can't use timestamptz arithmetic, which Postgres doesn't treat as immutable).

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

**Fixed values are checked by the database.** Every column with a fixed set of values has a CHECK named `{table}_{column}_enum` that lists exactly the cases of its PHP enum (73 columns). `ModelRelationsTest` fails if a model's enum cast and the CHECK ever differ, so adding an enum case always comes with a migration.

**Shared rows can't leak across clinics.** `roles` and `ai_prompts` have shared rows (`organization_id IS NULL`), so a composite FK can't protect the columns that point at them. A trigger (`guard_shared_reference`) refuses `organization_user_role.role_id`, `work_queues.role_id` and `agent_conversations.ai_prompt_id` when they point at another clinic's row.

**One source of truth per fact.** A follow-up and the visit that fulfils it are linked only by `follow_up_requests.appointment_id` (unique). `appointments.queue_stage_id` is the only deliberate copy (the current stage, also derivable from `appointment_stage_changes`), kept for a fast flow board.

**Unique rules:** one primary phone, email and address per patient; one active policy per priority per patient (`primary`, `secondary`, …); one provider row per user per clinic; unique names for locations, payers, work queues, visit reasons and queue stages within a clinic.

**State rules:** a cancelled appointment has `cancelled_at`; a checked-in one has `checked_in_at`; a claimed task has who and when; a done task has `completed_at`; a scheduled or completed follow-up points at its appointment; every date range ends after it starts.

**Safe retries**: `UNIQUE (organization_id, idempotency_key)` on appointments, plus `api_idempotency_keys`. The agent can retry a timed-out request without booking twice.

**Concurrent edits by staff**: `lock_version` on appointments (optimistic locking).

**Signed notes are immutable**: a `BEFORE UPDATE` trigger on `clinical_notes` rejects changes once `status = 'signed'`. Corrections go in `clinical_note_addenda`.

**Append-only tables** (no UPDATE/DELETE granted to `app_runtime`): `audit_logs`, `appointment_status_changes`, `appointment_stage_changes`, `task_events`, `patient_consents`, `patient_messages`, `agent_messages`, `agent_tool_calls`, `patient_ledger_entries`.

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

**Queue stage** (configurable per clinic, only while checked in): Arrived → Waiting → In room → With provider → Checkout.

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
| **P1: MVP** | Multi-tenant clinic, lookup lists (constants, constant_details), patient file, templates and rules, appointments, waitlist, follow-ups, staff tasks, AI agent, patient links, legacy import, audit | users, organizations, locations, organization_user, roles, organization_user_role, providers, location_provider · patients, patient_identifiers, patient_phones, patient_emails, patient_addresses, patient_contacts, patient_consents, patient_documents · payers, payer_provider, insurance_policies · appointment_types, appointment_type_provider, visit_reasons, schedule_templates, schedule_template_blocks, appointment_type_schedule_template_block, scheduling_rules, provider_time_off, location_closures, queue_stages · appointments, appointment_rule_overrides, appointment_status_changes, appointment_stage_changes, appointment_reminders, waitlist_entries, waitlist_offers, follow_up_requests, follow_up_outreach_attempts · work_queues, user_work_queue, tasks, task_events · agent_conversations, agent_messages, agent_tool_calls, agent_handoffs, agent_escalation_rules, identity_verifications, agent_conversation_reviews, ai_prompts · patient_access_tokens, form_templates, form_requests, patient_messages · data_imports, data_import_rows, import_column_mappings, import_value_mappings, external_references · audit_logs, api_clients, api_idempotency_keys |
| **P2: Clinical & teams** | Encounters, notes, results loop, care teams, coverage, rooms, calendar sync, eligibility, open API | care_teams, care_team_members, patient_care_team_members, provider_coverages, provider_supervisions, break_glass_accesses, patient_merges · bookable_resources, appointment_resources, appointment_series, external_calendar_connections · eligibility_checks · encounters, clinical_notes, clinical_note_addenda, encounter_diagnoses, encounter_procedures, orders, order_results, referrals · ai_outputs · webhook_subscriptions, data_exports |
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

- `TenantContext` middleware: authenticate, pick the organization, `set_config('app.organization_id', …, true)` per transaction, and connect as the `app_runtime` login.
- Models, factories and Actions for the P1 tables (only `Organization`, `Patient` and `PatientPhone` exist so far).
- A scheduled job that expires `pending` holds, and one that creates next month's `audit_logs` partition.
