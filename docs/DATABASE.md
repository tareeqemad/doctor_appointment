# Database Design

Status: **proposal v2**, under discussion. Not migrated yet except `patients` (pre-tenancy version).
Background research: `reports/` and `research_notes/`.

## 1. Naming rules

These extend [CONVENTIONS.md](CONVENTIONS.md). A name should say what the column holds without reading the code.

| Kind | Rule | Example |
|---|---|---|
| Child table | Prefixed with its parent | `patient_phones`, `appointment_reminders` |
| Pivot | Both singular models, alphabetical | `appointment_type_provider`, `location_provider` |
| Foreign key | `{singular}_id`; a second FK to the same table gets a role prefix | `rescheduled_from_appointment_id` |
| Who did it | `{verb}_by_user_id` | `cancelled_by_user_id`, `signed_by_user_id` |
| Point in time | `{event}_at` (timestamptz, UTC) | `checked_in_at`, `hold_expires_at` |
| Calendar date | `{event}_on` or a domain word | `starts_on`, `ends_on`, `date_of_birth` |
| Time of day | `start_time`, `end_time` (local to the location) | |
| Length of time | `_minutes` | `duration_minutes`, `buffer_after_minutes` |
| Money | `_cents` (integer) | `copay_cents` |
| Boolean | `is_` / `has_` / `can_` | `is_primary`, `can_receive_sms` |
| Limits | `max_` / `min_` | `max_days_ahead`, `min_notice_minutes` |
| Encrypted & searchable | Value is encrypted, `{column}_hash` is the blind index | `number`, `number_hash` |
| Vendor ids | `external_{thing}_id`. **Never** the word "provider" for a vendor: Provider means a clinician | `external_message_id` |
| Enum columns | Named for what they classify, never just `type` when ambiguous | `visit_mode`, `booked_via` |

Every tenant-owned table has `organization_id` + RLS, and every FK to another tenant-owned table
includes `organization_id` (composite FK), so a row can never point at another clinic's data.
Shared columns not repeated below: `id`, `ulid` (on anything that appears in a URL), `organization_id`,
`created_at`, `updated_at`, `deleted_at` (clinical records only).

## 2. Organization & staff

| Table | Columns |
|---|---|
| `organizations` | name, legal_name, npi, tax_id 🔒, timezone, settings (jsonb) |
| `locations` | name, address_line1, address_line2, city, state, postal_code, phone, timezone, is_active |
| `organization_user` | user_id, role (`admin` / `front_desk` / `provider` / `biller`), is_active |
| `providers` | user_id (nullable: some providers never log in), first_name, last_name, credentials (MD, NP…), specialty, npi, color, is_bookable, is_active |
| `location_provider` | where each provider works |

## 3. The patient file

Every legacy system has a patient file, so the patient is the centre of the model and of the import.

| Table | Columns | Why |
|---|---|---|
| `patients` | mrn, first_name, middle_name, last_name, preferred_name, date_of_birth, sex_at_birth, gender_identity, preferred_language, preferred_contact_channel, primary_provider_id, status | `mrn` unique **per organization** |
| `patient_identifiers` | identifier_type (`legacy_chart_number`, `external_system_id`, `drivers_license`…), value 🔒, value_hash, source_system | Old chart numbers from the legacy program stay searchable |
| `patient_phones` | phone_type (`mobile` / `home` / `work`), number 🔒, number_hash, is_primary, can_receive_sms | Agent identifies callers by `number_hash` |
| `patient_emails` | email 🔒, email_hash, is_primary | |
| `patient_addresses` | address_type, address_line1, address_line2, city, state, postal_code, is_primary, starts_on, ends_on | |
| `patient_contacts` | full_name, relationship, phone 🔒, is_emergency_contact, is_guardian, is_guarantor | Other **people** linked to the patient |
| `patient_consents` | consent_type (`sms`, `voice_calls`, `call_recording`, `ai_communication`, `privacy_notice`), granted_at, revoked_at, source, disclosure_version | Append-only; required before the agent calls or texts |
| `patient_documents` | category (`legacy_record`, `insurance_card`, `photo_id`, `lab_result`…), file_path, mime_type, size_bytes, sha256, uploaded_by_user_id | Scanned legacy files land here |
| `patient_merges` | surviving_patient_id, merged_patient_id, reason, merged_by_user_id, merged_at | Duplicates are merged, never deleted |

Removed from the current `patients` table: `phone`, `email` (moved to child tables, encrypted).

## 4. Insurance

| Table | Columns |
|---|---|
| `payers` | name, payer_code (clearinghouse id), is_active |
| `insurance_policies` | patient_id, payer_id, priority (`primary` / `secondary`), member_id 🔒, group_number, plan_name, subscriber_relationship, subscriber_name 🔒, subscriber_date_of_birth 🔒, starts_on, ends_on, card_front_document_id, card_back_document_id |
| `eligibility_checks` | insurance_policy_id, appointment_id, status, copay_cents, deductible_remaining_cents, response (jsonb 🔒), checked_at |

## 5. Scheduling setup

How long a visit takes depends on the patient's problem and on the provider, so the duration is
resolved in this order: provider override → appointment type default.

| Table | Columns | Notes |
|---|---|---|
| `appointment_types` | name, code, default_duration_minutes, buffer_before_minutes, buffer_after_minutes, visit_mode (`in_person` / `telehealth` / `either`), color, is_new_patient_only, min_notice_minutes, max_days_ahead, required_resource_type (nullable), is_bookable_by_agent, is_active | What is booked |
| `appointment_type_provider` | provider_id, appointment_type_id, duration_minutes (nullable override) | Which provider offers which type, and how long **they** take |
| `visit_reasons` | name ("Back pain", "Annual physical"), appointment_type_id, needs_staff_review, intake_questions (jsonb), is_bookable_by_agent | What the **patient** says. The agent maps the patient's words to a reason, the reason picks the type |
| `provider_working_hours` | provider_id, location_id, day_of_week, start_time, end_time, starts_on, ends_on, repeat_every_weeks, reserved_for_appointment_type_id, max_concurrent | Weekly template. A one-off extra day is a row with `starts_on = ends_on` |
| `provider_time_off` | provider_id, starts_at, ends_at, is_all_day, reason | Vacation, meetings |
| `location_closures` | location_id (nullable = every location), name, starts_on, ends_on | Holidays |
| `bookable_resources` | location_id, resource_type (`room` / `equipment`), name, is_active | Optional: only clinics that need rooms or devices use it |

Availability is **computed** from these tables on request; slots are never stored.

## 6. Appointments

| Table | Columns |
|---|---|
| `appointments` | patient_id, provider_id, location_id, appointment_type_id, visit_reason_id, appointment_series_id, rescheduled_from_appointment_id, status, queue_stage_id, visit_mode, starts_at, ends_at, blocked_range (generated, includes buffers), patient_note 🔒, booked_via (`staff` / `agent_voice` / `agent_sms` / `agent_web` / `import`), booked_by_user_id, agent_conversation_id, idempotency_key, hold_expires_at, confirmed_at, checked_in_at, completed_at, cancelled_at, cancelled_by (`patient` / `clinic`), cancelled_by_user_id, cancellation_reason, is_overbooked, lock_version |
| `appointment_resources` | appointment_id, bookable_resource_id, blocked_range |
| `appointment_series` | patient_id, provider_id, appointment_type_id, repeat_every_weeks, occurrence_count, starts_on, ends_on |
| `appointment_status_changes` | appointment_id, from_status, to_status, changed_by_user_id, changed_via, reason, changed_at |
| `appointment_reminders` | appointment_id, channel, scheduled_at, sent_at, status, patient_message_id |
| `queue_stages` | name ("In exam room", "Ready for checkout"), sort_order, color, is_active |
| `waitlist_entries` | patient_id, appointment_type_id, provider_id (nullable = any), earliest_on, latest_on, preferred_days, preferred_start_time, preferred_end_time, priority, status |
| `waitlist_offers` | waitlist_entry_id, provider_id, starts_at, channel, sent_at, expires_at, responded_at, response |

Two separate ideas, two columns:

- `status` is a fixed enum the code relies on (`pending`, `confirmed`, `checked_in`, `completed`, `cancelled`, `no_show`, `expired`).
- `queue_stage_id` is the clinic's own front-desk flow, editable in Settings.

Double booking is blocked by the database:

```sql
ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap
  EXCLUDE USING gist (organization_id WITH =, provider_id WITH =, blocked_range WITH &&)
  WHERE (status IN ('pending', 'confirmed', 'checked_in') AND NOT is_overbooked);
```

The same constraint on `appointment_resources` protects rooms and equipment.
`UNIQUE (organization_id, idempotency_key)` makes agent retries safe.

## 7. Clinical

| Table | Columns |
|---|---|
| `encounters` | appointment_id (nullable for walk-ins), patient_id, provider_id, location_id, status, started_at, ended_at |
| `clinical_notes` | encounter_id, note_type, body 🔒, status (`draft` / `signed`), author_user_id, signed_at, signed_by_user_id, signature_hash, ai_output_id |
| `clinical_note_addenda` | clinical_note_id, body 🔒, author_user_id, signed_at |
| `encounter_diagnoses` | encounter_id, icd10_code, description, rank |
| `encounter_procedures` | encounter_id, cpt_code, modifiers, units, charge_cents |

A trigger rejects any update to a signed note; corrections go in addenda.

## 8. Billing (later phase)

`claims`, `claim_lines`, `remittances`, `payments`, `payment_allocations`, `patient_ledger_entries`
(append-only, `amount_cents` signed). Detailed when billing starts.

## 9. Patient communication & the AI agent

The agent is built in-house (English, Python) and only acts through the API.

| Table | Columns |
|---|---|
| `patient_messages` | patient_id, direction (`inbound` / `outbound`), channel (`sms` / `email` / `voice`), body 🔒, status, external_message_id, sent_at |
| `agent_conversations` | patient_id (nullable until identified), channel, caller_phone_hash, status, outcome (`booked` / `rescheduled` / `cancelled` / `answered` / `handed_off` / `abandoned`), identity_verified_at, summary 🔒, model, prompt_version, started_at, ended_at |
| `agent_messages` | agent_conversation_id, role (`patient` / `agent` / `staff` / `system`), content 🔒, sent_at |
| `agent_tool_calls` | agent_conversation_id, tool_name, arguments (jsonb 🔒), result (jsonb 🔒), status, idempotency_key, appointment_id, duration_ms, called_at |
| `agent_handoffs` | agent_conversation_id, reason, assigned_to_user_id, status, resolved_at |
| `identity_verifications` | patient_id, agent_conversation_id, method (`name_and_dob` / `sms_code`), is_successful, verified_at |
| `agent_conversation_reviews` | agent_conversation_id, reviewed_by_user_id, score, notes |

## 10. AI governance

| Table | Columns |
|---|---|
| `ai_prompts` | prompt_key, version, body, is_active |
| `ai_outputs` | feature (`booking_agent`, `note_draft`, `message_draft`…), model, ai_prompt_id, subject_type, subject_id, output 🔒, review_status (`pending` / `accepted` / `edited` / `rejected`), reviewed_by_user_id, reviewed_at |

## 11. Importing from the legacy program

Every clinic's old program is different, so the import is driven by saved mappings, not code per vendor.

| Table | Columns |
|---|---|
| `data_imports` | source_system_name, entity (`patients` / `appointments` / `insurance_policies`…), file_path, status, total_rows, imported_rows, failed_rows, started_at, finished_at, created_by_user_id |
| `data_import_rows` | data_import_id, row_number, raw_data (jsonb 🔒), status, error_message, record_type, record_id |
| `import_column_mappings` | source_system_name, entity, source_column, target_field, transform |
| `import_value_mappings` | source_system_name, field (`provider`, `appointment_type`, `payer`, `status`), source_value, target_value |
| `external_references` | record_type, record_id, source_system_name, external_id |

Re-running an import updates by `external_references` and never overwrites a row edited after it was imported.

## 12. Security & API

| Table | Columns |
|---|---|
| `audit_logs` | user_id, api_client_id, action (`view` / `search` / `create` / `update` / `delete` / `export`), subject_type, subject_id, patient_id, ip_address, changes (jsonb), occurred_at, previous_hash, hash. Partitioned by month, insert-only, kept ≥ 6 years |
| `api_clients` | name, token_hash, scopes, last_used_at, is_active |
| `api_idempotency_keys` | api_client_id, idempotency_key, request_hash, response_status, response_body, expires_at |

🔒 = `encrypted` cast.
