# Migrating a Multi-Doctor US Clinic from Legacy PM/EHR to a Cloud SaaS: Data and Database Implications

Research date: 2026-11-30. Scope: US, Laravel + PostgreSQL multi-tenant HIPAA SaaS (scheduling, patient records, AI booking). Note: many sources are vendor or consultant blogs (Harmony Healthcare IT, Medplum). They give practical advice but are not independent research, and they are flagged as vendor sources where it matters.

## 1. What data is migrated vs archived read-only

### Takeaway
The industry norm is a hybrid. Demographics and a limited recent window of active clinical and operational data go into the new system. Everything older moves to a read-only, vendor-neutral archive, and archive planning starts on day one rather than after go-live. Insurance is often re-collected at check-in instead of migrated, because plan identifiers map poorly between systems.

### Cited Findings
- "Demographics are, of course, a must-migrate." — [Harmony HIT: Six data migration considerations](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- Insurance is a candidate for re-collection rather than migration. Some providers re-collect it at check-in because plan identifiers are hard to map between systems. — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- Medication and allergy lists need reconciliation when the patient may already exist in the target. Medications can appear under brand or generic names, so lists may need manual review. — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- Recommended patient filters:
  - Exclude deceased or inactive patients, but only after confirming that the deceased flag is reliable.
  - If you migrate only recent patients, define the cutoff by last appointment date, encounter date or charge date.
  - Validate data integrity before migrating.
  — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- Crosswalks to build:
  - LOINC, SNOMED and RxNorm codes
  - provider codes and facility codes
  - pay codes and fee schedules
  - insurance providers and insurance plans
  — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- Most providers migrate about 2 years of clinical data into the new system and send the rest to a vendor-neutral archive. (Vendor claim; treat it as a starting point.) — [Harmony HIT: Cerner/Epic legacy strategy](https://www.harmonyhit.com/enterprise-wide-ehr-migrations-between-industry-leaders-cerner-and-epic-require-solid-legacy-health-data-strategy/)
- The common default of 6 months of acute data and 1 year of ambulatory data deserves scrutiny. Migrating too little leaves clinicians without enough history and creates compliance gaps; migrating everything is costly. — [HCI Group via Healthcare IT Today](https://www.healthcareittoday.com/2016/11/02/steps-hospitals-should-consider-when-migrating-emr-data/)
- Data governance teams decide what is migrated and what is archived, because each added element raises cost and complexity. — [Harmony HIT](https://www.harmonyhit.com/?p=5234)
- Unstructured documents (scans, images) are often handled as a separate workstream. — [Harmony HIT best practices](https://www.harmonyhit.com/resources/ehr-migration-best-practices-5-proven-strategies-to-complete-your-project-on-time-and-on-budget/)
- Plan the archive alongside the migration, not after go-live. A late start confuses users about where historical records live and is a commonly cited failure point. — [Harmony HIT: legacy archiving priority](https://www.harmonyhit.com/why-legacy-data-archiving-should-be-a-top-priority-during-your-ehr-migration/); [Triyam via Healthcare IT Today: decommissioning legacy EHRs](https://www.healthcareittoday.com/2018/11/05/decommissioning-legacy-ehrs/)
- Peer-reviewed study: recurring failure causes are poor planning, incomplete legacy data, improper mapping and insufficient testing. — [ACI Open 2020 (Thieme)](https://thieme-connect.de/products/ejournals/html/10.1055/s-0040-1710007)
- Retain legacy systems until retention requirements are met. Retire them only after "sign-off, exception closure, retention review, and credential cleanup." — [Medplum: Adoption strategy](https://www.medplum.com/docs/migration/adoption-strategy)
- Further reading on migrate-vs-archive and full-migration arguments: [Healthcare IT Today: migrate or archive](https://www.healthcareittoday.com/2016/09/21/clinical-system-replacement-decommissioning-migrate-or-archive-tackling-ehr-emr-transition-series/); [Healthcare IT Today: 10 reasons for full migration](https://www.healthcareittoday.com/2016/09/07/10-reasons-for-full-ehr-data-migration-tackling-ehr-emr-transition-series/)

### Inferences
- Practical tiering for a scheduling-first SaaS:
  - **Tier 1, migrate as structured data:**
    - patient demographics
    - legacy IDs
    - providers and locations
    - future appointments
    - recall and reminder lists
    - recent appointment history (about 2 years)
    - allergies, active medications and active problems, if records are in scope
    - outstanding patient balances, as a single opening balance per account
  - **Tier 2, migrate as documents/attachments:**
    - historical notes
    - CCDs per patient
    - scanned PDFs
  - **Tier 3, read-only archive:**
    - full claim and ledger history
    - old encounters
    - audit logs
- Migrating balances as one opening-balance ledger line per account, instead of replaying every legacy transaction, is a common simplification. I found no source citation for this in the time available.
- Plan for re-collecting insurance. Model insurance policies so a migrated policy can be flagged `needs_verification`.

### Gaps
- No MGMA or AAFP primary source with clinic-level statistics on what small practices actually migrate.
- No source found specifically on migrating AR/balances out of Medisoft or Lytec.
- State medical-record retention periods vary and need legal review. Not researched here.

## 2. Export formats from legacy systems (CSV, HL7 v2, C-CDA, FHIR, EHI export)

### Takeaway
A certified EHR must, under 45 CFR 170.315(b)(10) "EHI Export", be able to export all electronic health information (EHI) for a single patient and for the whole patient population. That gives clinics leaving a certified EHR (eCW, NextGen, Practice Fusion, Kareo/Tebra) a regulatory lever to get their data out. However, the rule mandates no format: the export only has to be computable and documented at a public link. Expect vendor-specific CSV, JSON or XML bundles, C-CDAs, or FHIR, and build per-source adapters. Uncertified PM systems (Medisoft, Lytec, Access/Excel) usually offer only CSV/report exports, database dumps, or HL7 v2 feeds.

### Cited Findings
- **Purpose of (b)(10).** The 2020 Cures Act final rule (85 FR 25642) includes a "patient population export to support transitions between health IT systems." — [Federal Register, May 1, 2020](https://www.govinfo.gov/content/pkg/FR-2020-05-01/html/2020-07419.htm)
- **Two use cases.** ONC frames the export around (1) single-patient EHI export and (2) patient EHI export when a provider is switching health IT systems. — [ONC NPRM vs Final Rule comparison](https://www.healthit.gov/sites/default/files/cures/2020-03/NPRMvsFinalRule.pdf)
- **Single-patient export (b)(10)(i).** Users must be able to "timely create an export file(s)" containing all of a patient's EHI that can be stored at certification. They can run it at any time without developer assistance, with access limited to identified users or an admin function. — [ASTP/ONC test method: EHI Export](https://www.healthit.gov/test-method/electronic-health-information-export)
- **Population export (b)(10)(ii).** "Create an export of all the electronic health information that can be stored at the time of certification", in electronic, computable form. — [ASTP/ONC test method](https://www.healthit.gov/test-method/electronic-health-information-export)
- **Format and documentation rules:**
  - The export format need not match the product's internal format.
  - A PDF counts only if it is machine-readable and computable.
  - The export must include "the publicly accessible hyperlink of the export's format", accessible "without any preconditions or additional steps".
  - The format documentation must be kept up to date, for example if the developer moves from C-CDA to FHIR.
  — [ASTP/ONC test method](https://www.healthit.gov/test-method/electronic-health-information-export)
- **No standard required.** ONC says there are "no requirements for specific transport methods, or for data standards." — [ONC (b)(10) EHI Export Fact Sheet](https://www.healthit.gov/sites/default/files/page/2023-02/(b)(10)_EHI_Export_Factsheet_FINAL.pdf)
- **Later amendments.** HTI-1 (final January 2024, effective February 8, 2024) later updated the certification program. — [Federal Register Jan 9, 2024 (HTI-1)](https://www.govinfo.gov/content/pkg/FR-2024-01-09/html/2023-28857.htm)
- **FHIR Bulk Data Access ("Flat FHIR").** The current published version is 3.0.0 (STU 3), based on FHIR R4. A 4.0.0 CI build exists. — [HL7 Bulk Data IG](https://hl7.org/fhir/uv/bulkdata/); [CI build](https://build.fhir.org/ig/HL7/bulk-data/export.html)
- **HL7 v2 SIU (scheduling).**
  - Trigger events: S12 = new booking, S13 = reschedule, S14 = modification, S15 = cancellation.
  - All 14 SIU trigger events share a common message structure.
  - The SCH segment is required for all triggers. It carries SCH-1 Placer Appointment ID and SCH-2 Filler Appointment ID; v2.5.1 defines 27 SCH fields.
  — [Rhapsody: HL7 SIU message](https://rhapsody.health/resources/hl7-siu-message/); [NIST v2+ SCH segment](https://usnistgov.github.io/v2plusDemo/segment-definition/SCH.html); [HL7 Europe SIU^S12 structure](https://hl7.eu/refactored/msgSIU_S12.html); [Interfaceware HL7 SIU guide](https://interfaceware.com/hl7-siu)

### Inferences
- **Certified EHRs.** Request the (b)(10) population export early in the sales cycle. Fetch the vendor's public format documentation link and write one adapter per vendor format. Because the format is unregulated, adapters will differ widely.
- **HL7 v2 (SIU/ADT) and parallel runs.** v2 feeds are useful for keeping data in sync during a parallel run: ADT carries demographic updates and SIU carries appointment changes. Store SCH-1/SCH-2 as external appointment identifiers so S13, S14 and S15 messages can be matched to the right imported appointment.
- **FHIR Bulk Data (background knowledge, not verified in this session).** The protocol has three export levels: system `/$export`, `Group/[id]/$export` and `Patient/$export`. It uses an asynchronous kick-off (`Prefer: respond-async`), then polls a status URL. Output is NDJSON files per resource type. `_type` and `_since` filters allow incremental pulls, and authentication uses SMART Backend Services. An `_since` delta export maps cleanly to a final delta load at cutover.
- **Legacy PM systems (Medisoft/Lytec).** CSV/Excel exports and report dumps are realistic. The import pipeline should accept a generic CSV template with column mapping as the lowest common denominator.

### Gaps
- The Bulk Data export spec pages did not render in fetches, so the protocol details above are unverified background.
- No primary source confirmed exact Medisoft or Lytec export capabilities.
- No source on real-world quality of (b)(10) exports (completeness, usability). Worth a follow-up search for ONC or AMA commentary on EHI export usability.

## 3. Schema patterns to support clean, repeatable import

### Takeaway
Key every imported record by a stable (source system + legacy ID) pair and load with idempotent upserts. Track every batch and every row status in a manifest table so reruns retry only failures. Load in dependency order, using deferred two-pass reference resolution where needed. Keep code crosswalk tables per tenant and source system.

### Cited Findings
- **Stable source identifiers.**
  - "Assign every in-scope source record a stable source identifier", and test identifier uniqueness before loading.
  - Use system + value pairs, for example `identifier=http://your-source-system.com/patientId|P001`.
  — [Medplum: Building migration pipelines](https://www.medplum.com/docs/migration/migration-pipelines)
- **Idempotency via conditional update/upsert.**
  - Zero matches creates the record, one match updates it, and more than one match is an error.
  - "Conditional updates prevent duplicate resources when a migration retries the same source record under a stable identifier."
  — [Medplum](https://www.medplum.com/docs/migration/migration-pipelines)
- **Stale-rerun hazard.** After users or integrations edit the target, "a stale rerun can overwrite newer data." Check versions or route conflicts. — [Medplum](https://www.medplum.com/docs/migration/migration-pipelines)
- **Migration manifest.**
  - Record partitions, bundle or job IDs, and per-record status: successful, rejected, skipped or quarantined.
  - Retry only failed records, and only after correcting the data or mapping.
  - A rerun "must preserve links already resolved."
  — [Medplum](https://www.medplum.com/docs/migration/migration-pipelines)
- **Sequencing.**
  - "Load prerequisites first, record successful writes, and then load their dependents."
  - Do not write dependents whose prerequisites failed.
  - For late-arriving references, store an identifier-only logical reference first, then resolve it later. Track pending, resolved, ambiguous and failed links separately.
  — [Medplum](https://www.medplum.com/docs/migration/migration-pipelines)
- **Batching.** Batches are non-atomic and each entry can succeed or fail on its own. Inspect every result, retry `429`s with backoff and bounded concurrency, and avoid blind re-POSTs. — [Medplum](https://www.medplum.com/docs/migration/migration-pipelines)
- **Hardest problems.** "The hardest problems are usually decisions about meaning, ownership, and cutover rather than converting file formats." Medplum has dedicated guides on mapping governance, sequencing, and validation and reconciliation. — [Medplum migration overview](https://www.medplum.com/docs/migration); [Mapping governance](https://www.medplum.com/docs/migration/mapping-governance); [Sequencing](https://www.medplum.com/docs/migration/migration-sequence)
- **MPI identifier format.** Decide the MPI/medical record number (MRN) format before migrating. Unstandardized IDs can collide with IDs in interfaced systems. — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)

### Inferences (proposed Postgres schema; design suggestions, not sourced facts)
- **`external_identifiers`.** Columns:
  - `tenant_id`
  - `entity_type` (patient, provider, appointment, payer, ...)
  - `entity_id`
  - `system` (a URI or code such as `legacy:medisoft:chart_no`, `hl7:sch-2`, `npi`)
  - `value`
  - `assigner`
  - `period`

  Add `UNIQUE (tenant_id, entity_type, system, value)`. A dedicated `patient_identifiers` table is fine if you want type-specific rules (MRN, SSN last-4, payer member ID).
- **`import_batches`.** Columns: `id`, `tenant_id`, `source_system`, `source_format` (csv / hl7v2 / ccda / fhir_ndjson / ehi_vendor_x), `file_hash`, `mapping_version`, `status`, `started_at`, `finished_at`, `initiated_by`, and counts.
- **`import_rows`.** Columns:
  - `batch_id`
  - `row_number`
  - `source_key`
  - `raw_payload jsonb` (encrypted or kept only for the retention window)
  - `normalized jsonb`
  - `status` (pending / loaded / rejected / skipped / quarantined / needs_review)
  - `error_code`, `error_detail`
  - `target_entity_type`, `target_entity_id`
- **Staging schema (`staging.*`).** One untyped (text) table per source format. Run validation and normalization SQL there, then upsert into core tables with `INSERT ... ON CONFLICT (tenant_id, system, value) DO UPDATE`. Guard updates with `WHERE target.updated_by_import = true` (or a `source_version` comparison) to avoid the stale-rerun overwrite problem.
- **Provenance columns on core tables:** `source_system`, `source_record_id`, `import_batch_id`, `imported_at`, `last_synced_at`. Use a `data_origin` enum (imported / native).
- **Mapping tables per tenant.** `code_mappings(tenant_id, source_system, domain, source_code, source_display, target_code, target_id, status, mapped_by, mapped_at)`. Domains include appointment_type, provider, location, payer, insurance_plan, cancel_reason, gender, race/ethnicity and language. Unmapped codes block their rows (status `needs_mapping`) instead of failing the whole batch.
- **Pending references.** `pending_references(batch_id, from_entity, field, target_system, target_value, status)` implements Medplum's two-pass link resolution.

### Gaps
- No verified source on OpenEMR import tooling or Mirth Connect / NextGen Connect channel patterns (not reached within the tool budget). Mirth is the common open-source engine for HL7 v2 to DB/FHIR transforms, but that is unverified here.

## 4. Patient matching and deduplication

### Takeaway
Clean up duplicates in the source before migrating. Then combine deterministic rules (exact match on normalized name + DOB + additional fields) with a probabilistic Fellegi-Sunter score and manual-review thresholds. ONC deliberately does not mandate an algorithm. Postgres pg_trgm and fuzzystrmatch handle candidate generation (blocking plus similarity). Splink (Fellegi-Sunter, which has a Postgres backend) can do the scoring. Represent merges non-destructively, in the style of FHIR `Patient.link` "replaced-by".

### Cited Findings
- **Pre-migration cleanup and scoring.**
  - Clean up duplicates in the current system first.
  - Match on first name, last name, middle name/initial, DOB and SSN, optionally adding address.
  - Example thresholds: manual review at 3–4 of 5 fields matching; under 2 of 5 is a failure.
  — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- **ONC stance on algorithms.** ONC recommended that certification criteria not be created for patient-matching algorithms and not require a specific type of algorithm. — [ONC blog: Patient matching findings](https://healthit.gov/blog/?p=5667)
- **Method families.**
  - Matching can be deterministic, probabilistic or hybrid.
  - Deterministic matching lines up demographic fields looking for exact matches.
  - Probabilistic methods are more sophisticated and compensate for data-quality issues.
  — [ONC: Master data management](https://healthit.gov/sites/default/files/master_data_management_final.pdf); [ONC Patient Identification & Matching final report](https://www.healthit.gov/sites/default/files/patient_identification_matching_final_report.pdf)
- **ONC evaluation work.** ONC's Patient Matching Algorithm Challenge and the PMAL (Patient Matching Aggregation and Linking) pilot measured algorithm accuracy. — [PMAL Final Report 2019](https://www.healthit.gov/sites/default/files/page/2019-09/PMAL%20Final%20Report-08162019v2.pdf)
- **Demographics as the matching key.** "In the absence of a nationwide, voluntary unique identifier, patient demographic data is the primary key used for matching." — [ONC PDDQ framework](https://playbook.healthit.gov/playbook/pddq-framework/introduction/background); [PMAL PDDQ paper](https://www.healthit.gov/sites/default/files/page/2019-09/PMAL_PDDQ_Paper_08292019.pdf)
- **Standardization helps.** Pew found that standardizing demographic data improves match rates, for example addresses to the USPS standard. — [Pew 2019 issue brief](https://www.pew.org/en/research-and-analysis/issue-briefs/2019/09/standardized-demographic-data-improve-patient-matching-in-electronic-health-records)
- **Sequoia Project framework.** First developed with Intermountain Healthcare in 2016 and revised in 2018 by a multi-stakeholder workgroup. — [Sequoia Project: framework updated](https://sequoiaproject.org/national-patient-matching-framework-updated-2/)
- **Sequoia data-quality findings (secondary commentary):**
  - Name + DOB is unique 95.7% of the time.
  - Address is less reliable because it is unstable over time.
  — [Health Data Management commentary](https://www.healthdatamanagement.com/opinion/why-matching-patient-ids-is-a-critical-challenge)
  - A Sequoia/BCBSA (Blue Cross Blue Shield Association) case study reported 99.5% accuracy. — [Healthcare IT News](https://www.healthcareitnews.com/news/patient-matching-sequoia-project-bcbsa-case-study-shows-995-accuracy)
  - Secondary sources; the framework PDF itself was not read.
- **Postgres fuzzystrmatch.**
  - Provides Levenshtein, Double Metaphone (primary and alternate codes) and Daitch-Mokotoff Soundex.
  - soundex, metaphone and dmetaphone do not work well with multibyte encodings such as UTF-8. The docs suggest daitch_mokotoff or levenshtein instead, which matters for non-English names (e.g., Arabic or Hispanic patients).
  — [PostgreSQL docs: fuzzystrmatch](https://www.postgresql.org/docs/current/fuzzystrmatch.html)
- **pg_trgm and blocking.** pg_trgm compares overlap of 3-character subsequences, which needs pairwise comparison. Block first, because 10k records produce about 50M pairs, and run several blocking strategies together. — [Gist: Postgres dedup](https://gist.github.com/cpursley/dfb69728caf0b1715d03ec99eda0c531); [freeCodeCamp: fuzzy matching in Postgres](https://www.freecodecamp.org/news/fuzzy-string-matching-with-postgresql/)
- **Splink.** Based on the Fellegi-Sunter model, with parameters estimated by Expectation Maximisation. Supports DuckDB, Spark and a PostgreSQL backend (`pip install 'splink[postgres]'`); version 5.0.0 is on PyPI. — [Splink docs](https://moj-analytical-services.github.io/splink); [PyPI splink](https://pypi.org/project/splink); [UK gov: Splink](https://www.gov.uk/government/publications/joined-up-data-in-government-the-future-of-data-linking-methods/splink-mojs-open-source-library-for-probabilistic-record-linkage-at-scale); [Splink latest developments (PMC)](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC10929522/)
- **FHIR R4 `Patient.link`.** Defined as a "link to another patient resource that concerns the same actual patient." When the type is "replaced-by", the referenced patient should be used instead. An inactive linked record should direct "future patient/record updates ... on the other patient." — [FHIR R4 Patient definitions](https://hl7.org/fhir/R4/patient-definitions.html#Patient.link)
- Medplum documents patient deduplication architectures. — [Medplum: patient deduplication](https://www.medplum.com/docs/fhir-datastore/patient-deduplication)

### Inferences
- **Normalization tables.** Add `patient_match_keys` (normalized last/first name, `dmetaphone` or `daitch_mokotoff` codes, DOB, phone E.164, email lowercased, ZIP5, SSN last-4 hashed). Index them with GIN trigram indexes on names, and block on (DOB), (phone), (last-name phonetic + birth year).
- **Match candidates.** `patient_match_candidates(tenant_id, left_id, right_id, score, rule, status [auto_merge|review|rejected], reviewed_by, reviewed_at)`.
- **Merging.** Never hard-delete on merge. Set the losing record to `active=false` with `merged_into_id` (the equivalent of a `replaced-by` link), re-point appointments and other foreign keys, and write a `patient_merge_events` audit row containing a JSON snapshot so the merge can be undone.
- **Thresholds.** Auto-merge only when the deterministic rule is unambiguous (for example exact name + DOB + phone or SSN); send everything else to staff review. In a multi-doctor clinic the same patient often appears under several providers' charts in home-grown systems.

### Gaps
- The Sequoia framework's recommended field list and thresholds were not read from the primary document.
- No 2025–2026 ASTP/ONC patient-matching update was found (for example the USCDI v4/v5 demographic elements). Follow-up recommended.
- No benchmark for small-clinic duplicate rates.

## 5. Cutover strategy, validation and pitfalls

### Takeaway
Use the sequence freeze/drain, then final idempotent delta load, then reconcile, then flip, then keep legacy read-only. Budget 1–2 weeks for the final pull and load in larger projects, and test in a sandbox first. Future appointments are the most time-critical data for a scheduling product: migrate them in the final delta and reconcile them one by one.

### Cited Findings
- **Phasing.** Phase "by domain, site, tenant, or cohort". — [Medplum: Adoption strategy](https://www.medplum.com/docs/migration/adoption-strategy)
- **Freeze.** "Stop authoritative writes in the legacy path, or record the exact change boundary for an incremental final pass." — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Drain.** Wait for in-flight writes and jobs to reach a checkpoint. — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Final delta.** "Import the final delta using idempotent operations." — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Reconcile.** Check "counts, failures, references, and critical workflows against the agreed acceptance criteria." — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy); [Medplum: Validation and reconciliation](https://www.medplum.com/docs/migration/validation-and-reconciliation)
- **Flip and observe.** Flip, then keep the legacy system "read-only during the defined rollback and acceptance window." — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Rollback.** Define rollback triggers before cutover. "A rollback plan that discards post-cutover clinical writes is not safe." — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Event replay.** Subscriptions/webhooks may not replay events missed while disabled, so make any replay an explicit cutover step. — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)
- **Final load timing and options.**
  - The final pull and load is "typically 1-2 weeks".
  - Choose between a differential load and dual entry based on volume.
  - Staff test-environment validation, manual match cleanup and crosswalk building.
  — [Harmony HIT](https://www.harmonyhit.com/six-healthcare-data-migration-considerations-when-replacing-an-ehr/)
- **Process safeguards.** Back up before migrating, test before migrating for real, and validate data integrity. — [Harmony HIT: steps for legacy migration](https://www.harmonyhit.com/steps-for-completing-a-data-migration-from-legacy-systems/)
- **Common pitfalls.** Poor planning, incomplete legacy data, improper mapping and insufficient testing. — [ACI Open 2020](https://thieme-connect.de/products/ejournals/html/10.1055/s-0040-1710007)

### Inferences
- **Cutover playbook for a small or medium clinic:**
  1. Full trial load into a sandbox tenant, followed by clinic sign-off on a reconciliation report.
  2. Production initial load around T-7 days.
  3. Freeze legacy scheduling on Friday evening, then run the delta (new patients and changed or new future appointments since the initial load).
  4. Reconcile future appointments per provider per day (counts plus spot checks).
  5. Go live Monday, keeping legacy read-only.

  Optionally run a short parallel period in which front-desk staff double-book. This is costly but used.
- **Reconciliation report contents:**
  - row counts per entity from source vs loaded vs rejected
  - future-appointment counts per provider/day
  - sum of patient balances
  - a random sample of charts checked side by side
- **Persist the reports.** Store reconciliation snapshots in an `import_reconciliations` table for audit.
- **AI booking.** Keep AI booking and automated reminders disabled for imported appointments until reconciliation passes. Otherwise duplicate or incorrect reminders reach patients.

### Gaps
- No MGMA or clinic-reported timeline data for small practices (e.g., 3–10 providers).
- Medplum's validation page was linked but its detailed contents were not extracted.

## 6. HIPAA considerations during migration

### Takeaway
The SaaS vendor and any migration contractor or ETL tool that touches PHI are business associates, so BAAs must be in place before any data moves. The rest of the controls (encrypted transfer, minimum necessary scope, backup and audit) come from the HIPAA Security Rule and general guidance. Sources were thin in this session.

### Cited Findings
- **Backups.** Back up data before migration; HIPAA governs backups of certain data. — [Harmony HIT: steps for legacy migration](https://www.harmonyhit.com/steps-for-completing-a-data-migration-from-legacy-systems/)
- **Access control on exports.** (b)(10) export access must be limited to identified users or a system-administrator function, so the export file itself is a PHI asset to be controlled. — [ASTP/ONC test method](https://www.healthit.gov/test-method/electronic-health-information-export)
- **Credential cleanup.** Retirement steps include credential cleanup on the legacy system. — [Medplum](https://www.medplum.com/docs/migration/adoption-strategy)

### Inferences
- **Treat import artifacts as PHI.** Raw import files and `import_rows.raw_payload` are PHI. Encrypt them at rest, and set a retention/purge policy for staging data (for example, delete raw payloads N days after sign-off).
- **Audit access.** Log every view of staging and error data.
- **Secure transfer.** Use SFTP or a pre-signed upload over TLS. Never accept exports by email.
- **Minimum necessary.** Do not import fields you don't need, such as full SSNs.
- **Per-tenant isolation.** Use Postgres row-level security or a schema per tenant, which also covers staging tables.
- **Third parties.** Verify that any third-party migration vendor (Harmony, Triyam, MediQuant) signs a BAA.

### Gaps
- The HHS OCR cloud-computing guidance page returned 403, so I could not verify and quote it. It states that a cloud service provider (CSP) handling ePHI is a business associate even if it cannot view encrypted data. Fetch it manually for citation: https://www.hhs.gov/hipaa/for-professionals/special-topics/health-information-technology/cloud-computing/index.html
- No source on whether a legacy vendor may charge fees or delay EHI export. This touches information-blocking rules (45 CFR Part 171) and was not researched.
