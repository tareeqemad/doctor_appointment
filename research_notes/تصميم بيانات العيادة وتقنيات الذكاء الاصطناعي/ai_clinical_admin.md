# AI for Clinical and Administrative Workflows in US Outpatient Clinics (2025-2026) and What Each Needs From the Database

Scope note: these notes were researched on 2026-11-30. A few items come from search-result summaries of pages I could not open in full; they are marked "(summary only, not verified in full text)". Vendor pricing comes mostly from third-party or competitor pages and is unreliable.

## Ambient clinical documentation / AI scribes

### Takeaway
Ambient scribes are the most widely adopted and best-studied clinical AI. The 2025 randomized trials show **modest** time savings (about 10% less time-in-note for one product, none significant for another) and fairly consistent improvement in burnout and work exhaustion. Large real-world deployments report bigger totals. Cost per clinician runs from free (bundled in athenaOne) to enterprise contracts. The standard workflow is: consent, then audio capture, then transcript, then draft note, then clinician edits, then signature. The database needs to keep the AI draft separate from the signed note, record provenance, and track consent.

### Cited Findings
**Randomized evidence**
- UCLA pragmatic RCT (NEJM AI, Dec 2025; NCT06792890). 238 physicians across 14 specialties were randomized 1:1:1 to Microsoft DAX Copilot (n=79), Nabla (n=79) or usual care (n=80), from Nov 4, 2024 to Jan 3, 2025. Scribes were used in only 33.5% (DAX) and 29.5% (Nabla) of visits, and about 15% of physicians assigned a scribe never used it — [PMC full text](https://pmc.ncbi.nlm.nih.gov/articles/PMC12768499/)
- Primary outcome, time-in-note versus control: Nabla −9.5% (95% CI −17.2% to −1.8%, P=0.02); DAX −1.7% (not significant, P=0.66). In absolute terms that is only about 41 s (Nabla) and 23 s (DAX) per note, against about 18 s for control. Time-in-note does not include time spent editing drafts, so the authors say the savings may be overestimated — [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC12768499/); [UCLA press release](https://www.uclahealth.org/news/release/ucla-study-finds-ai-scribes-may-reduce-documentation-time)
- Secondary outcomes from the same trial (not hypothesis-tested): Mini-Z rose about 2.7 to 2.8 points in both arms, and task load and work exhaustion improved. Odds ratios for single-item burnout were not significant. One mild adverse event was reported: counseling was omitted from the plan. Physicians said clinically significant inaccuracies happened "occasionally" (about 2.7 to 2.8 on a 5-point scale). Error types were omissions, structure problems, and pronoun errors (pronoun errors occurred with DAX only) — [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC12768499/)
- Second NEJM AI pragmatic RCT (stepped-wedge, 24 weeks, 66 practitioners in ambulatory clinics in two states). Ambient AI significantly reduced work exhaustion and interpersonal disengagement but did not significantly improve professional fulfillment. Documentation time fell without harm to diagnosis, billing compliance, or note quality (summary only, not verified in full text) — [NEJM AI abstract](https://ai.nejm.org/doi/abs/10.1056/AIoa2500945)

**Real-world scale**
- The Permanente Medical Group (Kaiser) had 7,260 physicians use the scribe in 2,576,627 encounters between Oct 2023 and Dec 2024. An estimated 15,791 hours of documentation were saved, equal to 1,794 eight-hour days. Heavy users saved more time per note (a dose-response pattern) — [AMA](https://ama-assn.org/practice-management/digital-health/ai-scribes-save-15000-hours-and-restore-human-side-medicine); [Becker's](https://www.beckershospitalreview.com/ai/ai-scribes-save-16k-documentation-hours-at-permanente-medical-group); [KP Division of Research](https://divisionofresearch.kaiserpermanente.org/ai-assisted-notetaking-gains-steady-support-from-kaiser-permanente-physicians/)
- The Peterson Health Technology Institute (Mar 2025) called scribes on track to be among the fastest-adopted technologies in health care history and counted about 60 scribe tools in deployment. Some health systems report up to 40% less burnout, but PHTI found no definitive evidence yet of financial ROI and warned the tools could raise total costs — [Axios](https://www.axios.com/2025/03/27/ai-scribes-reduce-burnout-financial-improvement); [Healthcare Dive](https://healthcaredive.com/news/ai-scribes-provider-burnout-financial-impact-peterson-health-technology-institute/743517); [Fierce Healthcare](https://www.fiercehealthcare.com/ai-and-machine-learning/early-evaluation-ai-scribes-finds-decreased-burnout-limited-financial-roi)

**Vendors and cost**
- athenahealth Ambient Notes is described as a "free, native ambient scribe built into athenaOne, embedded directly in the encounter." It was in limited release in Oct 2024 and planned for all customers in early 2025. Suki's ambient technology became generally available through it in May 2025. New ambient features were announced in Sept 2025 at no additional charge — [athenahealth](https://www.athenahealth.com/solutions/athenaone/enhancements/ambient-notes); [BusinessWire Oct 2024](https://www.businesswire.com/news/home/20241030050913/en/athenahealth-Launches-AI-Powered-Ambient-Notes-a-Unique-Fully-Integrated-Documentation-Solution-Designed-for-Ambulatory-Practices); [Suki](https://www.suki.ai/news/suki-and-athenahealth-expand-partnership-with-general-availability-of-ambient-notes-using-sukis-ambient-technology/); [BusinessWire Sep 2025](https://www.businesswire.com/news/home/20250909029187/en)
- Pricing, all approximate and from secondary or competitor sources:
  - Abridge is enterprise-only, with estimates of about $2,500 per clinician per year, about $299 per month, or about $500 per month — [Sacra](https://sacra.com/research/abridge); [Commure](https://www.commure.com/blog-scribe/scribe-pricing)
  - Freed is self-serve at roughly $39 to $119 per clinician per month by tier — [Freed](https://getfreed.ai/resources/cost-of-ai-scribes)
  - Heidi has a free tier, and its paid Clinician tier is about $110 to $150 per month — [G2](https://www.g2.com/products/heidi-health/pricing); [Commure](https://www.commure.com/blog-scribe/heidi-health-vs-commure-scribe)
- Comparison point: human scribes are cited at $2,500 to $4,500 per month versus about $1,800 for AI scribes (an AAFP figure reported by Healio) — [Healio](https://www.healio.com/news/gastroenterology/20251230/ai-scribes-hold-transformative-potential-for-improving-physician-burden-patient-care)

**Consent, recording, retention**
- In one-party-consent states the participating clinician can consent. All-party states require everyone recorded to agree, which includes family members and interpreters. Published lists of all-party states differ between sources (CA, IL, PA, FL, MA, WA and MD are commonly listed; some sources add MI, MT, NV, NH and OR) — [CTISUS](https://ctisus.com/learning/journalclub/349518); [Gordon Feinblatt](https://www.gfrlaw.com/what-we-do/insights/ambient-scribes)
- HIPAA sets no retention period for audio or interim transcripts. Contracts should specify retention of audio and transcripts, whether data may be used for training, where data is stored, and breach-notice duties. Some vendors delete audio immediately after processing — [Paubox](https://www.paubox.com/blog/what-is-ambient-ai). Check whether transcripts fall within the designated record set — [McDermott](https://www.mcdermottlaw.com/insights/all-about-ai-scribes-faqs-for-health-systems-and-providers/)
- Litigation: an April 2026 suit in the Northern District of California alleges conversations were recorded and transmitted without consent. A separate class action involves Sharp HealthCare — [Becker's](https://www.beckershospitalreview.com/strategy/ambient-ai-lawsuit-highlights-importance-of-patient-consent.html); [Medical Daily](https://www.medicaldaily.com/ai-medical-scribe-recording-patient-consent-2026-privacy-rights-475588)

### Inferences
- Pitch scribes on **burnout and retention**, not on a dramatic time saving. Track adoption per provider, because the trials show low and uneven use.
- Native EHR vendors (athena, Epic) bundle scribes, and Freed and Heidi set a low price floor. A new SaaS probably cannot charge much for a basic scribe. The more defensible approaches are to integrate a third-party scribe API (Abridge, Nabla, Suki partner programs) or offer a white-label scribe, and then build on the structured output: codes, orders, and patient instructions.
- Minimal data model:
  - `recording_consents` with patient, encounter, the state's consent regime, all parties present, method (verbal or written), who captured it, timestamp, and revocation.
  - `encounter_audio` with a storage URI, a retention deadline (`purge_after`) and `purged_at`.
  - `transcripts` with speaker-segmented JSON.
  - `clinical_notes` holding the `status` (draft_ai, in_review, signed, amended), `source` (ai_ambient, manual, template), and `ai_generation_id`, signed_by and signed_at, plus immutable versions in `clinical_note_versions`.
  - Record edit distance between the AI draft and the signed note, both as a quality metric and for audit.
- The adverse event in the UCLA trial (counseling left out of the plan) shows why omission checks and mandatory provider review before signing are needed.

### Gaps
- I did not verify the full text of the second NEJM AI RCT (AIoa2500945) or the KP NEJM Catalyst paper; their figures come from abstracts and secondary coverage.
- I found no published list price for Microsoft Dragon Copilot (DAX), Epic's native ambient (Art), Ambience, or Nabla.
- I found no head-to-head peer-reviewed comparison of Abridge, Ambience, Freed or Heidi.

## Revenue-cycle AI (eligibility, prior authorization, coding, denials, cost estimates)

### Takeaway
Real-time eligibility through API-first clearinghouses is cheap, mature, and quick to build. Prior authorization is being driven by regulation: CMS-0057-F requires payer FHIR Prior Authorization APIs by **Jan 1, 2027**, and its decision timeframes already apply from 2026. AI coding and denial prediction are widely marketed, but I found little peer-reviewed outcome evidence; the main driver is denial rates of about 11 to 12% that keep rising. Good Faith Estimates for uninsured and self-pay patients are mandatory. The Advanced EOB for insured patients is still not implemented.

### Cited Findings
**Eligibility (X12 270/271)**
- Stedi's real-time eligibility API takes JSON, converts it to an X12 270, and returns the 271 as JSON. Raw X12, CAQH CORE SOAP and batch options are also available, plus a free sandbox — [Stedi API ref](https://www.stedi.com/docs/api-reference/post-healthcare-eligibility); [Stedi docs](https://www.stedi.com/docs/healthcare/send-eligibility-checks)
- Stedi pricing is listed at about $0.30 per check for 1 to 250 checks a month and $0.15 for 251 to 3,500, but its two pricing pages disagree on tiers (one shows $0.15, $0.10 and $0.08 tiers plus a free tier) — [Stedi pricing.md](https://www.stedi.com/pricing.md); [Stedi pricing](https://www.stedi.com/pricing)
- Stedi has published guidance on estimating patient responsibility (copay, coinsurance, deductible remaining) from 271 benefit segments — [Stedi blog](https://www.stedi.com/blog/how-to-estimate-patient-responsibility-using-a-271-eligibility-response)

**Prior authorization: CMS-0057-F**
- This rule applies to impacted payers: Medicare Advantage, Medicaid and CHIP, and QHP issuers on the federally facilitated exchanges. Payers must implement FHIR APIs, including the Prior Authorization API, by Jan 1, 2027. From 2026, they must issue decisions within 72 hours for expedited requests and 7 calendar days for standard requests (QHPs on the FFEs are excluded from the timeframe requirement). API dates were moved from 2026 to 2027 — [CMS fact sheet](https://www.cms.gov/newsroom/fact-sheets/cms-interoperability-and-prior-authorization-final-rule-cms-0057-f); [CMS PDF](https://www.cms.gov/files/document/fact-sheet-cms-interoperability-and-prior-authorization-final-rule-cms-0057-f.pdf); [CMS presentation](https://www.cms.gov/files/document/cms-interoperability-and-prior-authorization-final-rule-presentation-3-26-24.pdf)
- A follow-on proposal, CMS-0062-P (released 4/10/2026), would add drug prior authorization timeframes of 24 hours expedited and 72 hours standard by 10/1/2027 — [CMS industry commitments doc](https://www.cms.gov/files/document/electronic-prior-authorization-industry-commitments-finalized-proposed-rulemaking.pdf)
- The rule's APIs are built on the HL7 Da Vinci implementation guides: CRD (Coverage Requirements Discovery), DTR (Documentation Templates and Rules) and PAS (Prior Authorization Support). This is from my background knowledge and consistent with the CMS materials above; I did not open a primary Da Vinci page in this session.

**Coding and denials**
- The initial denial rate for hospitals and physicians was 11.65% in 2025 (through November), up from 11.41% in 2024, according to Kodiak via HFMA. Hospital outpatient denials were reported up 14% — [HFMA](https://www.hfma.org/revenue-cycle/denials-management/battle-of-the-bots-intensifies-over-denials/)
- In Experian's 2025 State of Claims survey (n=250, a vendor survey), 41% of respondents had denial rates of 10% or higher, up from 30% in 2022 and 38% in 2024. Missing or incorrect codes caused 24% of denials. 67% believe AI can help, but only 14% use AI for denials — [Experian](https://experian.com/blogs/healthcare/state-of-claims-2025); [AJMC](https://www.ajmc.com/view/ai-seen-as-key-to-reducing-health-care-claim-denials-survey-finds); [Medical Economics](https://www.medicaleconomics.com/view/2025-state-of-claims-surprising-survey-results)
- HFMA describes a "battle of the bots": payers use AI to deny claims and providers use AI to appeal them, and outpatient CPT downcoding is increasing — [HFMA](https://www.hfma.org/revenue-cycle/denials-management/battle-of-the-bots-intensifies-over-denials/)
- Some scribes now include code suggestions; Freed's Premier tier, for example, adds ICD-10 coding — [Freed](https://getfreed.ai/resources/cost-of-ai-scribes)

**Good Faith Estimate / No Surprises Act**
- Providers must give uninsured or self-pay patients a GFE on request, or when a service is scheduled at least 3 business days ahead — [CMS](https://www.cms.gov/files/document/nsa-key-responsibilities-providers.pdf); [eCFR 45 CFR 149.610](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-B/part-149/subpart-G/section-149.610)
- CMS is using enforcement discretion on including co-provider and co-facility charges, pending further rulemaking — [CAP](https://www.cap.org/advocacy/latest-news-and-practice-data/cms-further-delays-enforcement-of-good-faith-estimate-requirements)
- The Advanced EOB for insured patients is still not implemented. In Oct 2025 Congress pressed CMS to implement it — [HFMA](https://www.hfma.org/fast-finance/cms-plans-gfe-aebo-rules/); [Healthcare Finance News](https://www.healthcarefinancenews.com/news/senators-want-enforcement-upfront-cost-estimates-patients)

### Inferences
- Quick wins, in order: (1) automatic eligibility checks the night before plus at check-in, storing the raw 271 and parsed benefits; (2) cost estimates and GFE documents generated from fee schedules plus 271 benefits; (3) AI code suggestions taken from the signed note; (4) a denial-risk score at claim submission, trained on the clinic's own 835 remittance and CARC/RARC history.
- Prior authorization: build a FHIR client for payer CRD/DTR/PAS endpoints, with a fallback to portals or fax. The 2027 date matters for the payers; clinic-side readiness is still a differentiator.
- Tables needed:
  - `eligibility_checks` (patient, coverage, payer_id, service_type_codes, request and response JSON, raw X12, status, checked_at)
  - `coverage_benefits` (parsed copay, coinsurance, deductible, OOP max)
  - `prior_auth_requests` (status machine; FHIR Claim/ClaimResponse JSON; payer tracking number; due_at based on 72h or 7d; documents)
  - `claims` / `claim_lines` / `remittances` / `remit_adjustments` (CARC/RARC codes are the labels for denial models)
  - `code_suggestions` (encounter, code system, code, confidence, evidence span in the note, accepted/rejected, ai_generation_id)
  - `good_faith_estimates` (versioned, line items, delivered_at, delivery method, patient acknowledgment)

### Gaps
- I found no peer-reviewed outcome studies (denial reduction, accuracy) for autonomous outpatient coding or denial-prediction products; the evidence is vendor surveys.
- Availity, Optum/Change Healthcare and Waystar API pricing was not found. The Feb 2024 Change Healthcare cyberattack, a reason to keep a backup clearinghouse, comes from background knowledge and was not cited this session.
- I did not verify current CMS-0057-F enforcement status or any 2026 amendments in the Federal Register.

## Patient messaging / inbox AI, pre-visit summaries, chart Q&A with RAG

### Takeaway
Studies of AI-drafted portal replies (Epic In-Basket ART) consistently find lower perceived burden and good draft quality, but **no reduction in measured time**, especially after-hours time. Drafts were rated more empathetic but were longer and harder to read. A human-reviewed draft is also the easiest path under California AB 3030, which exempts messages reviewed by a licensed human before sending. Postgres with pgvector is a workable store for RAG embeddings, but filtering by tenant needs care.

### Cited Findings
- Stanford QI study (JAMA Netw Open 2024): notable adoption and usability, and burden and burnout scores improved, but **no time savings** — [PMC10955355](https://pmc.ncbi.nlm.nih.gov/articles/PMC10955355/)
- NYU Langone (JAMA Netw Open 2024): in a blinded comparison, 16 primary-care physicians reviewed 344 messages. AI drafts were rated higher for communication style and empathy, but were longer, more linguistically complex and less readable — [NYU Langone](https://nyulangone.org/news/ai-tool-successfully-responds-patient-questions-electronic-health-record); [PMC11252893](https://pmc.ncbi.nlm.nih.gov/articles/PMC11252893)
- Columbia/CUIMC (Epic In-Basket ART, reported by TechTarget as JAMA Netw Open): replies were faster, but after-hours messaging time did not fall. Reviewing drafts adds cognitive load, and the tool is best suited to low-complexity messages. Publication date and sample size were not confirmed (summary only, not verified in full text) — [TechTarget](https://www.techtarget.com/searchhealthit/news/366653298/AI-drafted-patient-portal-messages-do-little-for-provider-burnout); see also [PubMed 41038966](https://pubmed.ncbi.nlm.nih.gov/41038966/)
- pgvector: the HNSW operator class must match the query operator (`vector_cosine_ops` with `<=>`, where cosine distance = 1 − similarity). HNSW is not tenant-aware, because filtering happens after the nearest-neighbor search. pgvector 0.8.0 added iterative index scans (`hnsw.iterative_scan`). Alternatives are partial indexes per tenant, partitioning by tenant, or raising `hnsw.ef_search` (default 40) — [EnterpriseDB](https://www.enterprisedb.com/docs/pg_extensions/pgvector/using/); [DigitalOcean](https://docs.digitalocean.com/products/vector-databases/postgresql/concepts/vector-search/); [Nile](https://thenile.dev/docs/extensions/vector); [pg_trickle RLS blog](https://pgxn.org/dist/pg_trickle/0.36.0/blog/multi-tenant-vector-search-rls.html)

### Inferences
- Message triage and routing (classify the message, set urgency, assign to a pool) plus reply drafts for low-complexity messages (refills, results already released, logistics) give the best return relative to risk. Pre-visit summaries ("since last visit" from notes, labs and messages) and chart Q&A should always cite their sources: store chunk IDs linked to the original note version.
- Tables needed:
  - `message_threads` / `messages` (with `ai_triage_category`, `urgency`, `routed_to_pool`, `ai_generation_id`, `sent_by_human_reviewer_id`, `ai_disclaimer_shown` for AB 3030)
  - `document_chunks` (tenant_id, patient_id, source_type, source_id, source_version, chunk_text, `embedding vector(N)`, embedding_model, created_at)
  - an HNSW index, with tenant_id and patient_id always in the WHERE clause, and Postgres RLS by tenant
  - Re-embed when the embedding model changes, and keep the model name per row.
- Embeddings derived from PHI are PHI. The embedding and LLM providers need a BAA (general HIPAA principle; not separately cited this session).

### Gaps
- I found no controlled studies on LLM chart Q&A or pre-visit summaries in small outpatient clinics.
- I found no published accuracy data for message triage classifiers in this session.

## Clinical decision support and population health basics for small clinics

### Takeaway
I found little 2025-2026 evidence specific to AI CDS for small clinics in this session. What small clinics use in practice is rules-based care-gap reminders (screenings, immunizations, chronic-disease measures) and patient education material. These are low-risk and fit within FDA's non-device CDS criteria if they are transparent and the clinician can review the basis. Regulation matters here because ONC's transparency requirements for decision support were removed.

### Cited Findings
- HTI-1 (Dec 2023) created the DSI certification criterion §170.315(b)(11). It required 13 source attributes for evidence-based DSIs and 31 for predictive DSIs, with plain-language display — [ONC HTI-1 DSI fact sheet](https://www.healthit.gov/sites/default/files/page/2023-12/HTI-1_DSI_fact%20sheet_508.pdf); [HIMSS copy](https://www.himss.org/sites/hde/files/2024-01/hti-1-final-rule-fact-sheet-decision-support-interventions.pdf)
- HTI-5 (proposed Dec 2025, comments closed Feb 27, 2026) proposed removing the AI "model card" and source-attribute requirements, and removing the expired CDS criterion §170.315(a)(9) — [HealthIT.gov HTI-5](https://healthit.gov/resources/health-data-technology-and-interoperability-astp-onc-deregulatory-actions-to-unleash-prosperity-hti-5-proposed-rule/); [HTI-5 chart](https://healthit.gov/resources/hti-5-proposed-rule-chart/); [Holland & Knight](https://www.hklaw.com/en/insights/publications/2026/01/astp-oncs-year-end-moves-mark-a-strategic-pivot)
- According to Akin Gump, the HTI-5 **final rule** (reported Oct 28, 2026) removes source attribute support (§170.315(b)(11)(iv)) and access and modification (§(b)(11)(v)) for both evidence-based and predictive DSIs. The rule says there was no evidence users relied on these requirements; most commenters opposed removal (summary only; the page returned 403 to me) — [Akin Gump](https://www.akingump.com/en/insights/ai-law-and-regulation-tracker/onc-issues-hti-5-final-rule-removing-model-card-and-risk-management-requirements-for-predictive-decision-support-interventions)

### Inferences
- Even with the requirements removed, storing DSI metadata (intended use, data sources, validation, known limitations, last review) is cheap and helps with sales to larger groups and with state laws. Model a `decision_support_rules` / `ai_models` registry.
- Care gaps: `care_gap_rules` (measure, version, eligibility logic, interval) and `patient_care_gaps` (open/closed/excluded, due_at, evidence links, outreach attempts). AI can generate outreach messages and education text at the right reading level, with the AB 3030 disclaimer if no human reviews them.

### Gaps
- I did not retrieve FDA's final CDS guidance (Sept 2022) or any 2025-2026 update; the non-device CDS criteria are from background knowledge.
- I found no 2025-2026 studies quantifying care-gap closure from AI outreach in small practices.
- I did not confirm the exact HTI-5 final rule publication date and Federal Register citation from a primary source.

## Governance and regulation (state AI laws, HIPAA, human-in-the-loop, audit)

### Takeaway
State law now drives disclosure duties. California requires disclaimers on unreviewed generative AI clinical messages (in force since Jan 2025). Texas requires disclosure when AI is used in diagnosis or treatment (from Jan 1, 2026). Colorado repealed its 2024 AI Act and replaced it with an automated decision-making law (SB 26-189) that generally applies from Jan 1, 2027. Federal ONC transparency rules have been rolled back. A per-output provenance log with human review fields covers most obligations.

### Cited Findings
- **California AB 3030**: in force since Jan 1, 2025. It applies to facilities, clinics, physician offices and group practices that use generative AI for patient communications about **clinical** information. These must carry a disclaimer and instructions on how to reach a human. Messages that a licensed provider reads and reviews before sending are exempt, and administrative messages (scheduling, billing) are not covered. Disclaimer placement depends on the channel: at the start of written messages, throughout chat, at the start and end of audio, and throughout video — [CalMatters Digital Democracy](https://calmatters.digitaldemocracy.org/bills/ca_202320240ab3030); [Fenwick](https://www.fenwick.com/insights/publications/the-new-regulatory-reality-for-ai-in-healthcare-how-certain-states-are-reshaping-compliance)
- **Texas TRAIGA (HB 149)**: signed June 22, 2025 and effective Jan 1, 2026. Providers must disclose AI use in diagnosis or treatment to the patient or their representative. Secondary sources disagree on timing ("before or during the interaction" versus "by the date the service is first provided") — [Fenwick](https://www.fenwick.com/insights/publications/the-new-regulatory-reality-for-ai-in-healthcare-how-certain-states-are-reshaping-compliance); [livecompliance](https://livecompliance.com/learn/ai-healthcare-regulations/)
- **Colorado**: SB 24-205 was delayed to June 30, 2026, then repealed and replaced by SB 26-189, signed May 14, 2026. The new law regulates "covered ADMT" for consequential decisions made on or after Jan 1, 2027, with AG rulemaking due by then. A separate law, HB 26-1139, covers AI in health insurance coverage decisions (effective Jan 1, 2027) — [Ropes & Gray (health care implications)](https://www.ropesgray.com/en/insights/alerts/2026/05/colorado-scales-back-ai-law-with-targeted-implications-for-health-care); [Crowell](https://www.crowell.com/en/insights/client-alerts/colorado-hits-reset-on-ai-regulation-sb-26-189-repeals-and-reenacts-the-colorado-ai-act); [AFS Law](https://www.afslaw.com/perspectives/alerts/colorado-replaces-its-landmark-ai-act-new-framework-what-developers-and); [Arnold & Porter](https://www.arnoldporter.com/en/perspectives/advisories/2026/07/colorado-narrows-its-ai-law-but-the-ftc-says-thats-not-enough)
- Federal: ONC DSI transparency requirements were removed by HTI-5 (see the previous section).
- Scribe consent and retention: see the first section. The note is the legal record, and audio and transcript retention should be set by contract — [Paubox](https://www.paubox.com/blog/what-is-ambient-ai); [CASRAI template](https://casrai.org/guides/freed-ai-consent-form)

### Inferences
- Build a **disclosure engine** keyed on the clinic's state and the patient's state. For each AI-touched artifact it should record whether a human reviewed it, whether a disclaimer was shown and which version, and how to reach a human.
- Use human-in-the-loop by default. Nothing AI-generated goes into the legal record or reaches a patient without an accountable user's sign-off, except low-risk administrative messages.
- HIPAA: sign a BAA with every model or vendor subprocessor (scribe vendor, LLM API, embeddings, clearinghouse), turn off training on customer data, and pin data residency in the US.

### Gaps
- I did not read the statutory texts of TRAIGA or SB 26-189; the details come from law-firm summaries.
- I did not survey other 2025-2026 state healthcare AI laws (e.g., Illinois limits on AI therapy, Utah disclosure, chatbot laws).
- Bias auditing methods and HHS Section 1557 nondiscrimination duties for patient-care decision tools (45 CFR 92.210, from background knowledge) were not researched with citations this session.

## Data model implications (cross-cutting)

### Takeaway
Every AI feature above fits one shared pattern: an **ai_generations** provenance log, linked to each artifact the AI touches and to the human who reviewed it. Add consent and disclosure records, an embeddings table with tenant isolation, and feedback and evaluation tables. This is the core design recommendation, built from the cited requirements above.

### Cited Findings
- The draft and the signed note must be kept as separate states: the scribe workflow drafts a note for clinician review inside the encounter — [athenahealth](https://www.athenahealth.com/solutions/athenaone/enhancements/ambient-notes). Draft quality issues (omissions, pronoun errors) are documented — [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC12768499/)
- A record of human review decides whether an AB 3030 disclaimer is needed — [CalMatters](https://calmatters.digitaldemocracy.org/bills/ca_202320240ab3030)
- Retention and purge of audio and transcripts is a contractual and policy decision — [Paubox](https://www.paubox.com/blog/what-is-ambient-ai); [JD Supra](https://www.jdsupra.com/legalnews/ready-set-press-pause-legal-risks-and-5352318/)
- Embeddings need per-tenant filtering strategies — [Nile](https://thenile.dev/docs/extensions/vector); [EnterpriseDB](https://www.enterprisedb.com/docs/pg_extensions/pgvector/using/)
- Prior authorization timers come from regulation (72h / 7d) — [CMS](https://www.cms.gov/newsroom/fact-sheets/cms-interoperability-and-prior-authorization-final-rule-cms-0057-f)

### Inferences
Proposed core tables. All are tenant-scoped with tenant_id plus Postgres RLS, and use append-only audit where noted.
- `ai_models` (registry): vendor, model name/version, task, intended use, BAA reference, training-on-data flag, validation notes, known limitations, status, last reviewed.
- `ai_prompt_templates`: key, version, text hash, task, created_by, active.
- `ai_generations` (append-only): id, tenant_id, feature (scribe_note, msg_draft, triage, code_suggest, denial_risk, summary, chart_qa, education), model_id, prompt_template_version, input_refs JSONB (e.g., [{type:"transcript", id, version}]), output JSONB/text, output hash, tokens, latency, cost, status (generated / shown / accepted / edited / rejected / discarded), reviewer_user_id, reviewed_at, edit_distance, final_artifact_type/id, disclosure_required, disclosure_shown_version, created_at.
- `ai_feedback`: generation_id, user_id, rating, reason codes (omission, hallucination, wrong patient/pronoun, tone, bias), free text, for offline evaluation sets.
- `ai_output_citations`: generation_id, chunk_id or source ref, span, so that RAG answers can be traced back.
- `recording_consents`, `encounter_audio` (purge_after, purged_at), `transcripts`.
- `clinical_notes` + `clinical_note_versions` (status draft_ai, in_review, signed, amended; source; ai_generation_id; signed_by/at; addenda).
- `document_chunks` with `embedding vector(n)`, embedding_model, source version; an HNSW cosine index with tenant filtering (partitioning or iterative scans).
- Revenue cycle: `eligibility_checks`, `coverage_benefits`, `prior_auth_requests` (+ due_at, FHIR payloads), `claims`/`claim_lines`/`remittances`/`remit_adjustments` (CARC/RARC), `code_suggestions`, `denial_predictions` (score, top factors, generation_id), `good_faith_estimates`.
- Governance: `ai_disclosure_policies` (state, channel, text version), `patient_ai_preferences` (opt-out of recording or AI messaging), and `ai_incidents` (adverse events from AI output).

### Gaps
- I found no published reference schema or standard for AI provenance in EHRs (e.g., the FHIR Provenance resource for AI-generated content, or the HL7 AI transparency IG) in this session; check HL7 FHIR Provenance and any HL7 AI-transparency implementation guide.
- I found no guidance on the optimal embedding dimension or model for clinical text in pgvector.
