# Core Clinic Schema (Patients, Providers, Encounters, Notes, Billing) and the HIPAA Data Layer: Best Practices for a Multi-tenant Laravel 13 + PostgreSQL SaaS

Research date: 2026-11-30. Verification legend: sources marked **[fetched]** were opened and read during this session. Sources marked **[not re-verified]** are well-known canonical URLs cited from prior knowledge, so the report writer should check them before quoting them verbatim.

## Q1. FHIR R4 / US Core / USCDI: required Patient fields, mapping to relational tables, and FHIR-aligned columns vs JSONB resources

### Takeaway
The current US Core release is **9.0.0 (STU9, FHIR R4)**. It requires only identifier (system+value) and name on Patient. Must Support covers birthDate, address and the race, ethnicity, sex, tribal-affiliation and interpreter-needed extensions, and previous names and addresses are marked with `use=old` or an ended `period`. For a Laravel CRUD product, use **FHIR-aligned relational columns plus child tables** (identifiers, names, addresses, telecoms). Don't store JSONB FHIR resources as the source of truth. Medplum's JSONB-plus-search-columns design is meant for a generic FHIR server, not for a purpose-built clinic app.

### Cited Findings
- The US Core Patient profile page shows **US Core 9.0.0 (STU 9), based on FHIR R4** **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- Mandatory elements: `identifier` 1..* with `system` 1..1 and `value` 1..1, and `name` 1..*, where each name needs family or given or a Data Absent Reason extension **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- Must Support: `birthDate`, and `address` with line, city, state (USPS 2-letter code) and postalCode **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- Race extension (0..1): at least one OMB category plus `text`. If ASKU or UNK is used, no other OMB category may appear. Ethnicity extension (0..1): OMB category plus `text`. Tribal affiliation is 0..* **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- In STU9 a **Sex extension** (0..1 Coding, Federal Administrative Sex value set, extensible binding) replaces the old "birth sex" emphasis on this page. **Interpreter Needed** (Yes/No/Unknown, required binding) may sit on Patient or Encounter **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- USCDI-flagged elements: previous name (`name.use = old` and/or `name.period.end`), previous address (`address.use = old` and/or `period.end`), `communication.language` with `communication.preferred`, `name.suffix`, `deceasedDateTime`. Telecom is a USCDI "additional requirement" **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- US Core says Social Security Numbers **should not** be used as the identifier value **[fetched]** — [US Core Patient](https://hl7.org/fhir/us/core/StructureDefinition-us-core-patient.html)
- Medplum stores **one Postgres table per resource type**. Each has `id` (UUID) and `content` (raw JSON) columns, plus **one column per search parameter** (often arrays such as `text[]`), and queries filter `deleted=false` by default **[fetched]** — [Medplum Search Architecture](https://www.medplum.com/docs/contributing/search-architecture)
- Medplum uses **lookup tables** for complex search types. HumanName has `resourceId, index, content, name, given, family` and `*_tsv` tsvector columns, and tokens are stored as (searchParam, system, code). Search values are extracted with FHIRPath and written **in the same transaction** as the resource **[fetched]** — [Medplum Search Architecture](https://www.medplum.com/docs/contributing/search-architecture)
- Medplum tenancy: each resource has a `compartments uuid[]` column, and non-super-admin queries add `compartments && ARRAY[<project id>]`. AccessPolicies are OR-ed together. Medplum's own docs call this page a "point-in-time snapshot" **[fetched]** — [Medplum Search Architecture](https://www.medplum.com/docs/contributing/search-architecture)

### Inferences
- **Recommended `patients` shape:** keep `legal_family_name`, `legal_given_names` (or a `patient_names` child table), `dob`, `sex_at_birth` (rename or keep), `deceased_at`, `race_codes text[]` (OMB codes), `race_text`, `ethnicity_codes text[]`, `ethnicity_text`, `preferred_language` (BCP-47), `interpreter_needed` (Y/N/UNK), `sex_for_admin` (Federal Administrative Sex), `gender_identity_code` (SNOMED/LOINC), `pronouns_code`, `name_to_use`, `tribal_affiliation` (optional). Store "declined" and "unknown" explicitly (ASKU/UNK), not as NULL.
- **Child tables over flat columns** so history is preserved for USCDI previous name and address: `patient_names (use: official|usual|old|nickname, family, given[], suffix, period_start, period_end)`, `patient_addresses (use, line1, line2, city, state char(2), postal_code, period_*)`, `patient_telecoms (system: phone|email|sms, value, use, rank, verified_at)`, `patient_identifiers` (see Q2). The draft's single `phone` and `email` on `patients` cannot express previous values or multiple numbers.
- Relational mapping: `organizations`→Organization; `locations`→Location; `providers`→Practitioner; add **`provider_roles`** (provider × location × specialty/taxonomy × active period) →PractitionerRole; `encounters`→Encounter (class AMB/VR for telehealth, status, period, `type` CPT/SNOMED, service_provider=org, location, participants); `insurance_policies`→Coverage (subscriber, relationship, member_id, group_number, payer, order/priority, period); `encounter_diagnoses`→Condition (category `encounter-diagnosis`) or Claim.diagnosis; `encounter_procedures`→Procedure/ChargeItem; `claims`/`claim_lines`→Claim/ClaimResponse; `payments`→PaymentReconciliation.
- Treat FHIR as an **API projection**: build FHIR R4 resources on demand, or add a later `fhir_export` JSONB cache, rather than making JSONB the system of record. Medplum's pattern needs a generic indexer (FHIRPath extraction, lookup tables), which duplicates what Eloquent relations already provide.

### Gaps
- I could not fetch the USCDI page (isp.healthit.gov returned 403). I therefore couldn't confirm the exact v4/v5/v6 element lists, which version is the regulatory baseline after HTI-1 (USCDI v3 was the baseline from 2026-01-01 per prior knowledge), or whether HTI-4/HTI-5 changed it. Sexual orientation and gender identity status changed in 2025 executive-branch actions, so the report writer should verify this on https://isp.healthit.gov before mandating SOGI fields.
- Most of the US Core Patient page (offset >100k characters) was not read. Gender identity and pronoun extension details on Patient in STU9 are unverified.

## Q2. How OpenEMR, OpenMRS, Medplum and Bahmni model patients, identifiers, encounters, notes and diagnoses

### Takeaway
Mature open-source EHRs agree: **many identifiers per patient through an identifier-type table**, plus **void (soft-delete with who, when and why) instead of delete for clinical data**. Use `retire` for metadata, a **UUID/public id on every row**, and **audit columns on every table**. Adopt `patient_identifiers` and `identifier_types` (or FHIR `system` URIs) now.

### Cited Findings
- OpenMRS: a Patient Identifier Type "defines the format of a particular kind of patient identifier", and "a patient may have multiple identifiers". The default is the OpenMRS ID **[search snippet]** — [OpenMRS Patients wiki](https://openmrs.atlassian.net/wiki/spaces/Archives/pages/25466168/Patients)
- OpenMRS separates **void** attributes (data tables) from **retire** attributes (metadata tables). Voided data "will not show up in the interface, but it is not immediately deleted from the database". Rows carry `creator, date_created, voided_by, date_voided, void_reason` **[search snippet]** — [OpenMRS Data Model](https://openmrs.atlassian.net/wiki/spaces/docs/pages/25477157/Data+Model); [OpenMRS Information Model](https://openmrs.atlassian.net/wiki/spaces/docs/pages/515899478/OpenMRS+Information+Model)
- OpenMRS gives every data row a 36-character uuid (encounter_uuid, visit_uuid, obs_uuid, person_uuid), and REST clients use it to request resources **[search snippet]** — [OpenMRS UUIDs](https://openmrs.atlassian.net/wiki/spaces/docs/pages/25520673/UUIDs)
- The OpenMRS FHIR profile requires each patient identifier to carry the **location for which the identifier is valid** **[search snippet]** — [OpenMRS FHIR IG – patient identifier](https://build.fhir.org/ig/openmrs/openmrs-contrib-fhir2-ig/StructureDefinition-omrs-patient-identifier.html)
- Medplum keeps identifiers as tokens (system, code) in token lookup tables, so any identifier system can be searched **[fetched]** — [Medplum Search Architecture](https://www.medplum.com/docs/contributing/search-architecture)

### Inferences
- **`patient_identifiers`**: `id, organization_id, patient_id, identifier_type_id` (or `system text` holding a FHIR URI such as `urn:oid:...` or `https://<tenant>/mrn`), `value`, `assigning_location_id NULL`, `is_primary bool`, `period_start/end`, `voided_at/by/reason`. Add a **partial unique index** `(organization_id, system, value) WHERE voided_at IS NULL`. Keep `patients.mrn` as a denormalized primary MRN, or drop it. Use this table for legacy IDs, prior-EHR IDs, payer member IDs and external system (HIE/lab) IDs.
- Add a **merge model** for duplicate patients, which is common in practice: `patients.merged_into_patient_id` plus a `patient_merges` log, mirroring FHIR `Patient.link` (replaced-by/replaces).
- In the draft's soft deletes, add `deleted_by` and `delete_reason` (OpenMRS void triplet), not only Laravel's `deleted_at`.
- The OpenMRS visit→encounter→obs hierarchy suggests keeping `encounters` separate from `appointments` (an appointment *may* produce an encounter). Diagnoses link to an encounter with `rank` (primary/secondary) and `pointer` order for claims.

### Gaps
- I did not fetch the OpenEMR schema (`sql/database.sql`: `patient_data`, `form_encounter`, `forms`, `billing`, `lists`) or Bahmni docs in this session. OpenEMR facts are omitted rather than asserted. Next source: https://github.com/openemr/openemr/blob/master/sql/database.sql
- I did not retrieve column-level OpenMRS DDL (`patient_identifier.preferred`, `location_id`). Next source: https://om.rs/dm

## Q3. Multi-tenancy in Postgres: RLS, session variables, FORCE RLS, pooling, composite FKs, schema-per-tenant

### Takeaway
A shared-table design with `organization_id` on every tenant row is the right fit for this setup. Layer on top of it: RLS policies using `current_setting('app.tenant_id', true)`, `FORCE ROW LEVEL SECURITY`, a non-owner and non-BYPASSRLS app role, and **transaction-scoped** tenant settings (`set_config(..., true)` / `SET LOCAL`), because session settings leak across clients under PgBouncer transaction pooling. Unique constraints and FKs bypass RLS, so make them tenant-composite.

### Cited Findings
- With RLS enabled and no policy, "a default-deny policy is used, meaning that no rows are visible or can be modified". `TRUNCATE` and `REFERENCES` are not subject to RLS **[fetched]** — [PostgreSQL docs 5.10 Row Security Policies](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- "Table owners normally bypass row security… a table owner can choose to be subject to row security with `ALTER TABLE ... FORCE ROW LEVEL SECURITY`." "Superusers and roles with the `BYPASSRLS` attribute always bypass" **[fetched]** — [PostgreSQL docs](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- `USING` filters existing rows and `WITH CHECK` validates new or updated rows. If only USING is given, it is implicitly reused as WITH CHECK. Permissive policies are OR-ed, while restrictive policies are AND-ed **[fetched]** — [PostgreSQL docs](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- "Referential integrity checks, such as unique or primary key constraints and foreign key references, always bypass row security… avoid 'covert channel' leaks" **[fetched]** — [PostgreSQL docs](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- `row_security = off` does not bypass RLS. It errors if results would be filtered, which prevents silently incomplete backups. Policy subqueries can race under READ COMMITTED **[fetched]** — [PostgreSQL docs](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- Under transaction pooling a server connection is handed to another client after COMMIT, so a **session-scoped** tenant setting persists and leaks to the next client. `set_config('app.tenant_id', x, true)` / `SET LOCAL` is cleared at transaction end — [DEV: RLS in PostgreSQL](https://dev.to/software_mvp-factory/row-level-security-in-postgresql-multi-tenant-data-isolation-for-your-saas-without-a-query-change-57bb); [Level Up: One tenant just saw another tenant's documents](https://levelup.gitconnected.com/one-tenant-just-saw-another-tenants-documents-61a35a44f3cb)
- PgBouncer's `server_reset_query` (DISCARD ALL) is **not run in transaction-pooling mode** by default, so it is not a safety net — [ClickHouse: multi-tenant SaaS Postgres architecture](https://clickhouse.com/ko/resources/engineering/multi-tenant-saas-postgres-architecture)
- `SET LOCAL` only works inside a transaction. django-rls-tenants enforces atomic requests when local SET is used — [django-rls-tenants: connection pooling](https://dvoraj75.github.io/django-rls-tenants/guides/connection-pooling)
- Common footguns: tests run as superuser or table owner silently skip RLS, and views run with owner rights unless `security_invoker` is set — [Bytebase: Postgres RLS footguns](https://www.bytebase.com/blog/postgres-row-level-security-footguns/); [backend-engineering-essentials: RLS](https://alivedise.github.io/backend-engineering-essentials/multi-tenancy/database-row-level-security)
- A Laravel RLS package exists (radiergummi/laravel-rls) — [Packagist laravel-rls](https://packagist.org/packages/radiergummi/laravel-rls)

### Inferences
- **Roles:** `app_migrator` (owner, runs migrations), `app_runtime` (NOBYPASSRLS, not owner, DML only), and an optional `app_admin_bypass` used only by the audited cross-tenant support and reporting jobs. Run `ALTER TABLE … ENABLE` **and** `FORCE ROW LEVEL SECURITY` on every tenant table.
- **Policy template:** `CREATE POLICY tenant_isolation ON patients AS RESTRICTIVE USING (organization_id = nullif(current_setting('app.tenant_id', true),'')::bigint) WITH CHECK (same);` plus a permissive `USING (true)` policy, or make the tenant policy the only permissive one. With an unset variable this yields zero rows (fail closed).
- **Laravel wiring:** middleware or a job wrapper opens `DB::transaction()` and runs `select set_config('app.tenant_id', ?, true)` (also `app.user_id` and `app.request_id` for auditing). Avoid long requests that hold transactions open. Queue workers must set the tenant per job. Under Laravel Octane or persistent connections, the transaction scope is what prevents leakage.
- **Composite FKs:** add `UNIQUE (organization_id, id)` on parent tables and FKs such as `FOREIGN KEY (organization_id, patient_id) REFERENCES patients (organization_id, id)`. This makes cross-tenant references impossible even when RLS is bypassed, which matters because FK checks ignore RLS.
- **Indexes:** lead with `organization_id` in most composite indexes (`(organization_id, family_name_bidx)`, `(organization_id, dob)`). Unique constraints must include `organization_id` (MRN unique per org, not globally) to avoid the covert-channel leak through uniqueness errors.
- **Schema-per-tenant** multiplies migrations and catalog bloat across thousands of clinics and complicates pooling. Keep a "silo" option (dedicated DB) for large enterprise tenants only. This is a design opinion, not sourced.

### Gaps
- The AWS "Multi-tenant data isolation with PostgreSQL RLS" blog page body did not load, and Crunchy, Citus and Supabase posts were not fetched. No quantitative RLS performance numbers were found in this session.

## Q4. PHI encryption: Laravel encrypted casts, blind indexes (CipherSweet), pgcrypto, key rotation, KMS, and what to encrypt and search

### Takeaway
HIPAA's encryption-at-rest standard is still "addressable". The Jan-2025 NPRM that would make it mandatory has **not** been finalized, and the final rule is now projected for **July 2027**. Plan as if encryption is mandatory: disk/TDE + TLS everywhere, then **application-level field encryption** for high-sensitivity identifiers. Make encrypted fields searchable through **CipherSweet blind indexes** sized to the coincidence formula. Prefer app-level encryption (keys never reach the DB) over pgcrypto (keys pass through SQL and logs).

### Cited Findings
- 45 CFR 164.312(a)(2)(iv): "Implement a mechanism to encrypt and decrypt electronic protected health information". 164.312(e)(2)(ii): "Implement a mechanism to encrypt electronic protected health information whenever deemed appropriate" **[fetched]** — [45 CFR 164.312 (LII)](https://www.law.cornell.edu/cfr/text/45/164.312)
- The Security Rule NPRM was published 2025-01-06 and its comments closed 2025-03-07. It would remove the addressable flexibility for encryption at rest and in transit and mandate MFA. HHS moved the projected final action date from May 2026 to **July 2027**. The current rule remains in force — [Fierce Healthcare](https://www.fiercehealthcare.com/health-tech/feds-push-back-hipaa-security-rule-overhaul-july-2027); [Clark Hill](https://clarkhill.com/news-events/news/hipaa-security-rule-update-delayed-until-2027/); [HHS regulatory initiatives](https://www.hhs.gov/hipaa/for-professionals/regulatory-initiatives)
- CipherSweet blind index algorithms: FIPSCrypto fast = PBKDF2-SHA384 with 1 iteration, slow = PBKDF2-SHA384 with 50,000 iterations by default. ModernCrypto fast = BLAKE2b, slow = Argon2id (32 MB, opslimit 4). Each index has a configurable **bit length** (truncation) **[fetched]** — [CipherSweet: Blind Index internals](https://ciphersweet.paragonie.com/internals/blind-index)
- Truncated blind indexes act as Bloom filters and produce **coincidences**, which still leak. "The more indexes you create, the more confidence an attacker gains." P(coincidence) = 2^-min(L,K). Aim for **2 ≤ C < √R**, and above √R there is "no marginal benefit of using blind indexes at all" **[fetched]** — [CipherSweet Security](https://ciphersweet.paragonie.com/security)
- Laravel provides `encrypted`, `encrypted:array` and `encrypted:object` Eloquent casts using `APP_KEY` (AES-256-CBC + MAC). `APP_PREVIOUS_KEYS` allows decrypting data made under rotated keys **[not re-verified]** — [Laravel Encryption docs](https://laravel.com/docs/encryption); [Laravel Eloquent mutators/casts](https://laravel.com/docs/eloquent-mutators#encrypted-casting)
- The Spatie `laravel-ciphersweet` package integrates CipherSweet with Eloquent (encrypted fields + blind index tables) **[not re-verified]** — [spatie/laravel-ciphersweet](https://github.com/spatie/laravel-ciphersweet)

### Inferences
- **Encrypt at app level (CipherSweet):** SSN (prefer not storing it at all, or store last-4 only), full DOB *value* if threat model warrants, insurance member ID and group number, driver's license, phone, email, street address line, emergency-contact details, free-text clinical note body, attachments (encrypt object storage with SSE-KMS plus per-tenant prefixes). **Do not field-encrypt** coded clinical data needed for reporting (ICD-10/CPT codes, dates of service, amounts) because it relies on disk encryption + RLS + access control. Encrypting everything breaks sorting, range queries and analytics.
- **Searchable patient lookup:** blind indexes on `last_name` (normalized: lowercase, strip diacritics and punctuation), `first_name`, a **compound index** `(last_name_norm, dob)`, `phone_e164` (last 10 digits), and `email_lower`. Use 16–32 bit lengths checked against C for the expected per-tenant R. **Scope keys per tenant** so identical names in two tenants do not collide or correlate. Prefix and fuzzy search (e.g. "Smi…") is not possible with blind indexes. Options are a phonetic (Double Metaphone/Soundex) blind index or a restricted plaintext `search_name` column with risk acceptance.
- DOB has low entropy (~16 bits over 150 years). Its blind index adds little secrecy, so many teams leave DOB plaintext for range and age queries and encrypt identifiers instead. Document this as a risk decision.
- **Key hierarchy:** KMS (AWS KMS / GCP KMS) CMK → per-tenant data key (wrapped and stored in `tenant_keys`, unwrapped and cached in memory) → CipherSweet field keys derived per table and field. Rotation means re-wrapping data keys (cheap) and, for full rotation, a background re-encryption job via CipherSweet `KeyRotation`. Never encrypt PHI with Laravel's `APP_KEY` alone, because a single leaked env var exposes everything.
- **pgcrypto** (`pgp_sym_encrypt`) sends keys and plaintext in SQL, where they can appear in `pg_stat_statements`, logs and pgaudit output. Avoid it for PHI.

### Gaps
- CipherSweet compound index and key-rotation pages were not fetched. KMS envelope-encryption references (AWS docs) were not fetched.

## Q5. HIPAA audit logging (164.312(b)): what to log, schema, partitioning, retention, tamper evidence, pgaudit vs app-level

### Takeaway
164.312(b) requires mechanisms that "record and examine activity" on ePHI. That means **reads/views, searches, exports and prints**, not just writes. Build an **app-level append-only `audit_events` table**: monthly range partitions, INSERT-only grants, a per-tenant hash chain, at least **6 years** of retention (164.316 documentation retention, also commonly applied to audit logs), and archival of old partitions to WORM object storage. Treat pgaudit as a complementary DB-level control for privileged and DBA activity. It does not replace app logs because it cannot see the end user or the patient context behind a pooled connection.

### Cited Findings
- 164.312(b) Audit controls: "Implement hardware, software, and/or procedural mechanisms that record and examine activity in information systems that contain or use electronic protected health information" **[fetched]** — [45 CFR 164.312 (LII)](https://www.law.cornell.edu/cfr/text/45/164.312)
- 164.312(c)(1): "protect electronic protected health information from improper alteration or destruction". (c)(2): "electronic mechanisms to corroborate that [ePHI] has not been altered or destroyed in an unauthorized manner" **[fetched]** — [45 CFR 164.312 (LII)](https://www.law.cornell.edu/cfr/text/45/164.312)
- 164.312(d): "verify that a person or entity seeking access to [ePHI] is the one claimed" **[fetched]** — [45 CFR 164.312 (LII)](https://www.law.cornell.edu/cfr/text/45/164.312)
- 164.316(b)(2)(i) requires retaining required documentation for 6 years from creation or last effective date. 164.308(a)(1)(ii)(D) requires regular review of information system activity records (audit logs, access reports) **[not re-verified]** — [45 CFR 164.316 (LII)](https://www.law.cornell.edu/cfr/text/45/164.316); [45 CFR 164.308 (LII)](https://www.law.cornell.edu/cfr/text/45/164.308)
- PostgreSQL range partitioning (declarative `PARTITION BY RANGE`) supports detaching old partitions for archival **[not re-verified]** — [PostgreSQL docs: Table Partitioning](https://www.postgresql.org/docs/current/ddl-partitioning.html)
- pgaudit provides session and object audit logging to the Postgres log via `pgaudit.log` classes (READ, WRITE, DDL, ROLE…) **[not re-verified]** — [pgaudit GitHub](https://github.com/pgaudit/pgaudit)

### Inferences
- **Schema** `audit_events` (partitioned by `occurred_at` month): `id bigint identity, occurred_at timestamptz default now(), organization_id bigint NULL, actor_user_id, actor_type (user|system|api_client|support), actor_role, on_behalf_of_user_id (break-glass/impersonation), action (view|search|create|update|delete|sign|addend|export|print|fax|login|login_failed|logout|break_glass|consent_change), resource_type, resource_id, patient_id NULL` (the indexed key for "who accessed this patient" accounting-of-disclosures reports), `request_id, ip inet, user_agent, session_id, outcome (success|denied|error), reason text, changes jsonb` (field names only for PHI, or encrypted diffs; never plaintext PHI values), `prev_hash bytea, hash bytea`.
- **Tamper evidence:** `hash = sha256(prev_hash || canonical_json(row))` per organization chain (serialize with an advisory lock per tenant, or chain per partition and minute batch). Periodically anchor the latest hash to an external WORM store (S3 Object Lock) and keep a verifier job. `REVOKE UPDATE, DELETE, TRUNCATE` from `app_runtime`, and add a trigger raising on UPDATE/DELETE.
- **Writes** run in the same transaction for mutations. View events can go through an async queue with an outbox to avoid latency, but read logging of PHI must not be lossy.
- **Retention:** keep ≥6 years (state law may require longer). Detach partitions older than ~13 months to Parquet in Object-Locked S3. RLS on audit tables lets tenants see their own events only.
- Separate the `audit_events` table (HIPAA access log) from Eloquent model history (`*_versions`, row diffs). Different consumers, volumes and retention.

### Gaps
- The HHS OCR audit-control guidance newsletter returned 403. OCR's specific recommendations (e.g. log reviews, what to capture) were not quoted. Note: HIPAA does not prescribe a specific retention period for audit logs themselves. The 6-year figure comes from 164.316 documentation retention and is a widely used convention. This was not verified against an OCR statement in this session.

## Q6. Clinical note immutability, versioning, e-signature, addenda; consent records; attachments

### Takeaway
Model notes as **draft → signed (locked) → amended through addenda**. Once signed, the note body and its signature hash are immutable, enforced by a DB trigger and RLS, not just application code. Store consent as **versioned, evidence-bearing records** (document version, channel, timestamp, IP or capture method, revocation). Store attachments as metadata rows plus encrypted object storage with content hashes.

### Cited Findings
- 164.312(c)(2) requires electronic mechanisms to corroborate that ePHI has not been altered or destroyed in an unauthorized manner, which supports hash-sealed signed notes **[fetched]** — [45 CFR 164.312 (LII)](https://www.law.cornell.edu/cfr/text/45/164.312)
- OpenMRS never hard-deletes clinical data: it voids with who, when and reason, and voided rows are hidden but retained **[search snippet]** — [OpenMRS Information Model](https://openmrs.atlassian.net/wiki/spaces/docs/pages/515899478/OpenMRS+Information+Model)

### Inferences
- `encounter_notes`: `status (draft|pending_cosign|signed|entered_in_error)`, `note_type (LOINC, e.g. progress note 11506-3)`, `author_provider_id`, `body_encrypted`, `body_format (markdown|html|structured_json)`, `template_id`, `signed_at`, `signed_by_user_id`, `signature_hash = sha256(canonical body + metadata)`, `cosigned_*` for supervised providers (NP/PA/residents), `locked_at`. Use a **`note_revisions`** table for draft autosaves. A trigger forbids UPDATE of body and sign columns when `status='signed'` and only allows the transition to `entered_in_error` (with reason and audit).
- `note_addenda`: `note_id, author, body_encrypted, reason, signed_at, signature_hash`. These are immutable on insert and display in chronological order after the original. "Late entry" and "correction" are addendum types.
- E-signature: record authenticated user, MFA-verified session, timestamp, attestation text version and hash. This matches E-SIGN/UETA intent-to-sign practice (no source fetched).
- `consents`: `patient_id, consent_type (hipaa_npp_ack|treatment|telehealth|sms_tcpa|email|marketing|financial_responsibility|release_of_info)`, `document_version_id`, `status (granted|declined|revoked)`, `captured_via (portal|kiosk|paper_scan|verbal|sms_keyword)`, `captured_at`, `ip`, `user_agent`, `captured_by_user_id`, `signature_attachment_id`, `revoked_at`, `revocation_channel`, `expires_at`. Make it append-only (new row per change). The SMS consent row should store the exact phone number consented and the disclosure text version.
- `attachments`: `organization_id, patient_id, encounter_id NULL, category (lab_result|referral|id_card_front|insurance_card|consent_form|imaging_report|other), storage_key, mime, size, sha256, encrypted_data_key, uploaded_by, source (upload|fax|portal|integration)`, soft delete with reason. Use virus scanning before availability.

### Gaps
- TCPA consent rules (FCC 2024–2025 one-to-one consent and revocation rulings, and the "any reasonable means" revocation effective April 2025) were not researched in this session. Verify at https://www.fcc.gov before finalizing the SMS consent schema. HIPAA NPP acknowledgement (164.520(c)(2)(ii) good-faith acknowledgement) was not fetched. CMS/state e-signature requirements for medical records were not fetched.

## Q7. Billing basics: copay, eligibility, claims (837P), remittance (835)

### Takeaway
Keep billing minimal but X12-shaped. Store eligibility checks (270/271) as request/response snapshots. Model claims as a header plus service lines, with diagnosis pointers and CPT/HCPCS + modifiers + units + charge cents. Keep an append-only claim status history, and record ERA (835) remittances as payment → claim payment → line adjustments with CARC/RARC codes. Patient copays are payments with `payer_type=patient`.

### Cited Findings
- No primary X12 or CMS sources were fetched in this session. The structure below is design inference, so treat it as unverified.

### Inferences
- `payers`: `name, payer_id (clearinghouse/EDI payer ID), type (commercial|medicare|medicaid|self_pay|workers_comp)`. Global reference data has no tenant, or a tenant overlay table.
- `insurance_policies` (Coverage): `patient_id, payer_id, priority (1/2/3), member_id_enc, group_number_enc, plan_name, subscriber_relationship (self|spouse|child|other), subscriber_* (name, dob, when not self), effective_from/to, copay_cents, coinsurance_bp, deductible_cents, card_front/back_attachment_id, status`.
- `eligibility_checks`: `policy_id, encounter_id NULL, requested_at, service_type_codes, status, response_raw (encrypted jsonb), parsed_copay_cents, parsed_deductible_remaining_cents, active bool, clearinghouse_trace_id`.
- `claims`: `encounter_id, policy_id, billing_provider (org NPI/TIN), rendering_provider_id, referring_provider_id NULL, place_of_service (e.g. 11 office, 02/10 telehealth), frequency_code (1 original / 7 replacement / 8 void), original_claim_id, total_charge_cents, status (draft|ready|submitted|accepted|rejected|paid|denied|appealed|closed), submitted_at, clearinghouse_claim_id, payer_claim_control_number`. Add `claim_diagnoses (claim_id, sequence 1–12, icd10)`. `claim_lines`: `line_no, dos_from/to, cpt_hcpcs, modifiers text[4], dx_pointers smallint[4], units, charge_cents, ndc NULL`. Add `claim_status_events` (277CA/manual history, append-only).
- Remittance: `remittances (835 header: payer, check/EFT trace no, paid_at, total_cents, raw_file attachment)` → `remittance_claims (claim_id, status_code, paid_cents, patient_responsibility_cents)` → `remittance_adjustments (line_id NULL, group_code CO/PR/OA/PI, carc, rarc, amount_cents)`.
- `payments`: `source (patient|payer)`, `method (card|cash|check|eft)`, `amount_cents`, `processor_ref`. Add `payment_allocations (payment_id, claim_id/line_id or encounter_id, amount_cents)` so one payment can cover several balances. Use a **ledger** (`patient_ledger_entries`: charge, payment, adjustment, refund, all integer cents, append-only) for the statement balance, rather than mutable balance columns.
- Store no PAN/CVV (PCI). Keep only the processor token and last4.

### Gaps
- I did not verify X12 837P loop details, CARC/RARC code lists (X12 / WPC), 270/271 fields, or place-of-service codes (CMS POS code set) against primary sources. Next sources: https://x12.org, https://www.cms.gov/medicare/coding-billing/place-of-service-codes, https://x12.org/codes/claim-adjustment-reason-codes.
