# Patient-Facing Portal, Apps, Messaging and End-to-End Patient Journey (US outpatient, 2025-2026)

Scope note: About 18 searches and fetches. Many vendor claims come from vendor marketing or from provider (customer) help pages, and are labeled that way. Where I could not verify something, it is listed under Gaps rather than stated.

## 1. Patient journey: what leading portals and apps do at each step

### Takeaway
The market has two layers. (a) **Link-based, no-login tools** (Phreesia, Luma) carry the transactional steps: reminders and confirmation, intake and insurance, consent, check-in, "I'm here" arrival texts. (b) **Account-based portals** (MyChart, Elation Passport) hold the longitudinal record: results, notes, visit summaries, messages, proxies. A new clinic SaaS should offer both. Make magic-link flows the default for each appointment, and keep an optional full account for the record.

### Cited Findings
- **Phreesia pre-visit and check-in:**
  - Patients get a registration or check-in link by text or email, either before the visit or on arrival. — [St. John's Health](https://stjohns.health/patients-visitors/what-to-expect/digital-registration); [Jackson Clinic](https://www.jacksonclinic.com/patient-info/pre-visit-check-in/)
  - A provider FAQ says there is "no app to download or login information to remember." Staff can resend the link, and data already entered is kept. — [Pediatrix Phreesia FAQ](https://www.pediatrix.com/pay-my-bill/patient-tools/phreesia-faqs)
- **Phreesia identity check inside the link flow:** The patient confirms date of birth, address and phone number, then types a one-time code sent by text or voicemail. — [Pediatrix Phreesia FAQ](https://www.pediatrix.com/pay-my-bill/patient-tools/phreesia-faqs)
- **Phreesia vendor statistic:** 84% of patients used mobile devices to check in for appointments over the prior 12 months. This is vendor-sourced. — [Phreesia white paper](https://www.phreesia.com/wp-content/uploads/2022/07/White-Paper-7-Reasons-Going-Mobile-First.pdf)
- **Luma Health (vendor marketing):**
  - Patients text on arrival, get updates from staff, complete forms and can video chat with staff. — [Luma use cases](https://go.lumahealth.io/use-cases/)
  - A check-in link on the patient's phone covers forms, verifying demographics and e-signatures. — [Luma intake PDF](https://www.lumahealth.io/wp-content/uploads/2023/01/Complete-Patient-Intake-with-Luma.pdf)
  - Staff can build a form and send it by SMS. — [Luma EHR forms](https://go.lumahealth.io/ehr-forms-video)
  - Insurance and intake can be submitted before the appointment is confirmed. — [Luma use cases](https://go.lumahealth.io/use-cases/)
- **Elation Patient Passport:**
  - Patients get secure two-way messaging, can view and cancel appointments (cancel depends on practice settings), and see lab results and visit summaries. Visit summaries are shared automatically once the note is signed. — [Elation help: what Passport messaging looks like](https://help.elationhealth.com/articles/what-patient-passport-messaging-looks-like-to-a-patient); [Elation Passport page](https://www.elationhealth.com/solutions/ehr/patient-passport/); [Passport FAQ](https://help.elationhealth.com/articles/patient-passport-faq)
  - Access is by practice invitation only.
  - A redesigned web experience launched in May 2026, with the apps to follow. The App Store listing is "Elation Passport for Patients 12+." — [2026 Passport FAQ](https://www.elationhealth.com/resources/solution-sheets-4/2026-patient-passport-faq); [App Store](https://apps.apple.com/us/app/id1264836684)
- **Common portal uses (national survey):** Among people who accessed a portal, viewing test results was the top use (92% of those encouraged by their provider vs. 78% of those not encouraged). Viewing clinical notes was 82% vs. 57%. — [ASTP Data Brief 77, HINTS 2024](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024)

### Inferences
- Map each journey step to a patient "surface":
  - **Booking:** AI agent, web widget or SMS.
  - **Reminder and confirm:** SMS with C/R/X reply plus a link.
  - **Pre-visit:** a tokenized link to intake, insurance card photo, consents and questionnaires, with DOB plus OTP step-up.
  - **Check-in:** an "I'm here" SMS keyword or a geofenced link, plus a kiosk mode that reuses the same form engine.
  - **After the visit:** a summary posted to the portal on note sign, a follow-up scheduling link, results, a bill and pay link, and threaded messages.
- The AI agent and the patient links should call the same appointment API, so every action has one audit trail.

### Gaps
- I could not fetch primary feature pages for these products:
  - Epic MyChart (e-check-in, Fast Pass waitlist offers, Hello Patient)
  - athenaPatient
  - Healow
  - Klara
  - Zocdoc
  - Healthie
- My searches returned nothing usable on these. Verify on the vendor help centers before citing.

## 2. Access without portal friction: magic links, identity verification, MFA, NIST 800-63, adoption

### Takeaway
Portal reach is high but not universal: 77% offered, 65% accessed in 2024. App-based access is growing, and provider encouragement roughly lifts uptake from 57% to 87%. Account sign-up commonly uses knowledge-based questions, CLEAR selfie and ID checks, or staff-issued activation codes, and it can take days. NIST SP 800-63-4 (final, July 2025) is the framework for choosing IAL and AAL, but it gives no healthcare-specific mapping.

### Cited Findings
- **2024 national figures (HINTS):**
  - 77% were offered online access to records or a portal, and 65% were offered and accessed at least once. This is up from 38% in 2020 and 57% in 2022.
  - 89% of those offered were encouraged by their provider. Encouraged people accessed at 87%, versus 57% of those not encouraged.
  - 57% of people who accessed used an app (38% in 2020).
  - 59% have multiple portals, and only 7% use an aggregator app.
  - — [ASTP Data Brief 77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024); [PDF](https://www.healthit.gov/sites/default/files/2025-06/2024-HINTS-Patient-Access-DB77_508.pdf)
- **Chronic and cancer subgroups:**
  - People with a chronic condition: 81% offered and 69% accessed. The brief's summary text says 67%, which is internally inconsistent.
  - People with a recent cancer diagnosis: 86% offered and 76% accessed.
  - — [ASTP Data Brief 77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024)
- **CLEAR with MyChart:**
  - Several Epic systems let patients verify identity at MyChart sign-up or password reset with a selfie plus government ID. — [TidalHealth, Nov 2025](https://www.tidalhealth.org/news/tidalhealth-adopts-clear-technology-modernize-mychart-verification); [Rush](https://www.rush.edu/news/rush-adopts-clear-easy-use-patient-data-security)
  - Mount Sinai offers alternative verification methods for people who do not want CLEAR. — [Mount Sinai](https://mountsinai.org/about/mymountsinai/clear)
  - The CLEAR integration in Epic Toolbox was "under construction" as of Feb 2025. — [CLEAR press release](https://ir.clearme.com/news-events/press-releases/detail/137/clear-is-under-construction-in-epic-toolbox-to-streamline)
- **Other sign-up patterns:**
  - Third-party knowledge-based questions. — [Piedmont MyChart signup](https://mychart.piedmont.org/PRD/signup)
  - Manual approval taking up to a week, with an activation code sent by email or letter. — [Rush MyChart signup](https://mychart.rush.edu/MyChart/Signup)
- **NIST SP 800-63-4:**
  - Final version released July 2025, superseding 800-63-3. It has four volumes: the base document on risk management and selecting IAL, AAL and FAL; 63A on identity proofing; 63B on authenticators and AAL; and 63C on federation. — [NIST CSRC final](https://csrc.nist.gov/pubs/sp/800/63/4/final); [NIST roadmap](https://www.nist.gov/identity-access-management/roadmap-nist-special-publication-800-63-4-digital-identity-guidelines)
  - Levels are chosen per user group through a risk process and documented in a Digital Identity Acceptance Statement. — [800-63-4 DIRM](https://pages.nist.gov/800-63-4/sp800-63/dirm)
  - A session can be stepped up to a higher AAL when a higher-risk action needs it. — [800-63B-4 AAL](https://pages.nist.gov/800-63-4/sp800-63b/aal)
- **FHIR app identity verification:** Developer guidance exists on identity verification for patient FHIR apps. — [Flexpa identity verification guide](https://www.flexpa.com/docs/guides/patient/identity-verification)

### Inferences
- **Tiered access model:**
  - *Tier 0, single-appointment magic link:* a signed, short-lived token tied to one appointment or form. Scope it to confirm, cancel, reschedule and intake only. Show no clinical data.
  - *Tier 1, step-up within the link flow:* DOB plus SMS OTP, the Phreesia pattern. This permits demographic and insurance edits.
  - *Tier 2, full account:* identity proofed at about IAL1/IAL2 equivalent, by in-person staff verification at check-in, an activation code issued at the visit, or a remote document and selfie vendor. MFA (TOTP, passkey or SMS OTP) at about AAL2 before any results, notes or messages are shown.
- SMS OTP is a weaker authenticator under 800-63B. Prefer passkeys or TOTP for record access, but allow SMS for adoption. Exact restriction language is to be verified in 63B-4.
- Because encouragement strongly drives uptake, staff should invite patients at check-out and the AI agent should send portal invites.

### Gaps
- I did not verify 800-63B-4's exact status for SMS/PSTN OTP ("restricted" authenticator) or the phishing-resistance requirements.
- I found no authoritative healthcare-specific IAL/AAL mapping. The Cures Act and HIPAA do not prescribe one.
- No reliable 2025-2026 statistic on magic-link versus account conversion was found.

## 3. Proxy access: minors, adolescent confidentiality, adult caregivers

### Takeaway
Proxy use is mainstream: 51% of people accessed someone else's record in 2024, up from 24% in 2020. The Epic pattern is full parent proxy until about age 12 (some systems use 13). From 12 to 17 the proxy is limited, the teen gets their own account (often created with the teen present), confidential encounters are hidden, and proxy access ends automatically at 18. All of this varies by state.

### Cited Findings
- 51% of individuals accessed another person's portal or record in 2024, compared with 46% in 2022 and 24% in 2020. — [ASTP Data Brief 77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024)
- **MaineHealth:** Proxies have full access for children 11 and under. For ages 12 to 17 access is limited, and it auto-ends at 18. Mental health and sexual and reproductive health are protected categories. — [MaineHealth MyChart proxy](https://www.mainehealth.org/patients-visitors/make-most-your-care-mychart/mychart-proxy-access)
- **Johns Hopkins:** Parents have full access through age 12, and access is limited from 13 to 17. Items marked confidential are never shown to proxies. Teen-booked visits in adolescent medicine, mental health and Gyn/Ob are not automatically visible to the proxy. — [Hopkins proxy](https://www.hopkinsmedicine.org/patient-care/mychart/proxy-access); [Hopkins teens](https://hopkinsmedicine.org/patient-care/mychart/mychart-teens)
- **Confluence Health:** The access change happens at 13. — [Confluence Health](https://www.confluencehealth.org/patient-information/mychart/mychart-proxy-access)
- **Loma Linda (California):** Teens can revoke a parent's proxy access themselves, and can grant fuller access by signing a form. This rests on California minor-confidentiality law. — [LLUH teens/parents](https://www.lluh.org/patients-visitors/patients/mychart-features/mychart-access-teens-parents); [LLUH adolescent handout 2025](https://lluh.org/sites/lluh.org/files/2025-02/MyChart-Adolescent-Handout.pdf)
- **Teen involvement in setup:**
  - CentraCare (Minnesota statutes): the teen must be present to set up their account, and staff cannot create it at a parent's request. — [CentraCare, Mar 2026](https://www.centracare.com/articles-stories/mychart-proxy-access-for-teens/)
  - Tahoe Forest (California): adolescent proxy access must be started from the teen's own account. — [Tahoe Forest](https://www.tfhd.com/mychart-proxy-access-for-minors/)
- Carilion runs a dedicated teen proxy program. — [Carilion teen proxy](https://carilionclinic.org/MyChart-Teen-Proxy-Access)
- OCR imposed a $200,000 civil money penalty on OHSU (March 2025) for delayed access to records requested by a **personal representative**. Proxy and representative requests therefore fall under right-of-access enforcement. — [HHS press release](https://www.hhs.gov/about/news/2025/03/06/hhs-office-civil-rights-imposes-200000-penalty-against-oregon-health-science-university-failure-provide-timely-access-patient-records.html)

### Inferences
- **Proxy relationship model:** a `proxy_relationships` table with these fields:
  - `grantor_patient_id` and `proxy_account_id`
  - `relationship_type`: parent or guardian, legal guardian, healthcare POA, caregiver (patient-authorized), or court-appointed personal representative
  - `access_scope`: full, limited_adolescent, scheduling_billing_only, or custom set of feature flags
  - `basis`: auto by age, patient consent, legal document, with `document_id`
  - `granted_by`, `verified_by_staff_id`, `starts_at`, `ends_at`, `revoked_at`, `revoked_by`
- **Age-based transitions:** Run a nightly job that flips scope at a tenant-configurable age (12 or 13) and ends access at 18. Tenant config should be per state.
- **Per-item confidentiality:** a sensitivity flag on encounters, notes, results, documents and messages: `sensitive_category` (behavioral health, SUD/42 CFR Part 2, reproductive, STI, adolescent confidential). Proxy views always filter on it.
- The AI agent must apply the same proxy scopes. For example, a parent calling to book should not hear about a teen's confidential appointments.

### Gaps
- I found no authoritative 50-state matrix of minor consent and confidentiality ages. Investigate separate sources (e.g., Guttmacher, CAHL).
- Adult-caregiver proxy workflows (forms, verification) and HIPAA personal-representative rules (45 CFR 164.502(g)) were not fetched from primary HHS pages.

## 4. Legal requirements: information blocking, right of access, FHIR API, TCPA, accessibility, language access

### Takeaway
Under information blocking rules, holding results or notes back so a clinician can review them first is generally prohibited "interference." Patients may view in parallel with the ordering clinician. Narrow exceptions apply, such as preventing harm, a patient's own request to delay, or state law. HIPAA right of access is enforced actively (55 OCR actions by late 2025). TCPA opt-out rules were reworked again in 2026. WCAG 2.1 AA under Section 504 is now due May 11, 2027 (15+ employees) or May 10, 2028 (fewer than 15). Section 1557 language-access duties already apply.

### Cited Findings
- **Information blocking: release timing.**
  - ONC FAQ IB.FAQ24.1.2021JAN (updated Sept 12, 2025) says actors are not required to proactively make EHI available. Once a request is made, they must respond timely, and "delays or other unnecessary impediments could implicate the information blocking provisions." Patients may access test results "in parallel" with the ordering clinician. — [ONC FAQ](https://healthit.gov/faq/are-actors-example-health-care-providers-expected-release-test-results-patients-through-patient/)
  - ONC's 2021 FAQ webinar said deliberately delaying portal release of lab results so clinicians can talk to patients first is likely "interference." — [ONC IB FAQs webinar slides](https://www.healthit.gov/sites/default/files/2021-02/IB%20FAQs%20Webinar_02-02-2021_FINAL.pdf); [DWT analysis](https://www.dwt.com/blogs/privacy--security-law-blog/2021/03/ehi-release-delay-information-blocking-rule)
  - A 2022 ONC FAQ addresses honoring a patient's own request to delay results. — [ONC FAQ index](https://www.healthit.gov/faqs); [CHCANYS compilation PDF](https://www.chcanys.org/sites/default/files/2022-04/ONC%20Information%20Blocking%20FAQ%202022.pdf)
  - ONC has also discussed "meaningful delivery" of results, meaning context alongside immediate access. — [ONC/ASTP blog](https://healthit.gov/blog/ai-ml/from-immediate-access-to-meaningful-delivery-a-patient-centered-approach-to-delivering-test-results/)
- **OpenNotes vs. Cures:**
  - The Cures Act rule covers far more than notes. OpenNotes distinguishes the voluntary "open notes" practice from the regulatory requirement. — [OpenNotes](https://opennotes.org/public-policy/the-difference-between-open-notes-and-the-cures-act-final-rule); [OpenNotes 5-year retrospective](https://www.opennotes.org/news/five-years-after-the-cures-act-opennotes-and-the-evolution-of-information-sharing/)
  - A 2026 JAMA Health Forum cohort study (Mass General Brigham) examines disparities in open-notes engagement. — [JAMA Health Forum research letter](https://media.jamanetwork.com/10.1001/jamahealthforum.2026.2097)
- **HIPAA right of access:**
  - Covered entities have 30 days to respond, with one 30-day extension, and fees must be reasonable and cost-based. — [Clark Hill summary](https://www.clarkhill.com/news-events/news/with-recent-settlements-hhs-ocrs-hipaa-right-of-access-initiative-continues-to-be-a-focus-of-enforcement/)
  - Enforcement actions: Memorial Healthcare was the 52nd (Jan 2025), OHSU's $200K CMP the 53rd, Concentra the 54th (announced Dec 2025), and Azul Vision the 55th. — [Nixon Peabody](https://www.nixonpeabody.com/insights/articles/2025/01/21/ocr-continues-busy-start-to-2025-with-three-more-hipaa-settlements); [HHS OHSU](https://www.hhs.gov/about/news/2025/03/06/hhs-office-civil-rights-imposes-200000-penalty-against-oregon-health-science-university-failure-provide-timely-access-patient-records.html); [HHS Concentra](https://www.hhs.gov/press-room/ocr-settles-with-concentra.html); [HHS Azul Vision](https://www.hhs.gov/press-room/hhs-ocr-settles-hipaa-investigation-with-azul-vision.html)
  - A proposed HIPAA change would shorten the deadline to 15 days. I have not verified its status. — [Clark Hill](https://www.clarkhill.com/news-events/news/with-recent-settlements-hhs-ocrs-hipaa-right-of-access-initiative-continues-to-be-a-focus-of-enforcement/)
- **Patient Access API:**
  - CMS-0057-F expands the payer Patient Access API (MA, Medicaid/CHIP, QHPs on the FFEs). Payers report annual usage metrics starting Jan 1, 2026 (for CY2025). Content standards reference 45 CFR 170.213 (USCDI). — [CMS Patient Access API FAQ](https://www.cms.gov/priorities/key-initiatives/burden-reduction/interoperability/frequently-asked-questions/patient-access-api); [CMS-0057-F fact sheet](https://www.cms.gov/newsroom/fact-sheets/cms-interoperability-and-prior-authorization-final-rule-cms-0057-f)
  - **This rule applies to payers, not clinics.** For providers, the relevant path is the ONC-certified (g)(10) FHIR API in their certified EHR. I did not fetch details on that.
- **TCPA:**
  - Effective April 11, 2025, consumers may revoke consent by any reasonable means. "STOP"-type replies are per se reasonable, and revocations must be honored within 10 business days. Texts from systems that cannot accept replies must say so and offer other opt-outs. — [Kelley Drye](https://www.kelleydrye.com/viewpoints/blogs/ad-law-access/fcc-issues-one-year-limited-waiver-of-new-tcpa-consent-revocation-rule)
  - The "revoke-all" provision (one opt-out applies to all unrelated messages) was waived to April 11, 2026, then extended to Jan 31, 2027 (DA 26-12, Jan 6, 2026). — [FCC DA 26-12](https://docs.fcc.gov/public/attachments/DA-26-12A1.pdf); [CFS Law Monitor](https://www.consumerfinancialserviceslawmonitor.com/2026/01/fcc-further-extends-effective-date-for-tcpa-revoke-all-rule/)
  - A Report and Order adopted Sept 30, 2026 replaced and narrowed revoke-all: a single opt-out should not automatically revoke consent for all informational calls and texts, and callers may designate an exclusive revocation method. These are law-firm summaries; I did not read the primary order. — [Manatt](https://www.manatt.com/insights/newsletters/client-alert/fcc-replaces-revoke-all-rule-and-permits-callers-to-designate-an-exclusive-revocation-method); [FCC fact sheet via Troutman](https://www.troutman.com/wp-content/uploads/2026/09/FCC-Fact-Sheet-September-9-2026334567602.1.pdf)
  - The healthcare exemption is conditional and requires honoring opt-outs immediately. Billing and account messages generally fall outside it. — [Manatt TCPA & healthcare](https://manatt.com/Insights/Newsletters/Health-Update/The-TCPA-and-Healthcare-Consent-Exemptions-and-Ri)
  - The Supreme Court's *McLaughlin* decision (2025) adds uncertainty about how much weight FCC interpretations carry. — [Fenwick](https://www.fenwick.com/insights/publications/supreme-courts-mclaughlin-decision-creates-new-uncertainty-for-healthcare-text-message-compliance)
- **Accessibility (Section 504 rule, May 2024):**
  - HHS funding recipients' web content and mobile apps must meet WCAG 2.1 AA.
  - An interim final rule (May 2026) extended the deadlines to May 11, 2027 (15+ employees) and May 10, 2028 (fewer than 15). The duty to make reasonable modifications still applies now. — [Federal Register / govinfo 2026-09266](https://www.govinfo.gov/content/pkg/FR-2026-05-11/html/2026-09266.htm); [AHA](https://www.aha.org/news/headline/2026-05-07-interim-final-rule-extends-hhs-deadlines-section-504-web-app-nondiscrimination-requirements); [Reed Smith](https://www.reedsmith.com/our-insights/blogs/health-industry-washington-watch/102mvp8/ocr-extends-digital-accessibility-compliance-dates-under-section-504/)
  - HHS also signaled it will reconsider the rule. — [Disability Scoop](https://www.disabilityscoop.com/2026/05/11/feds-to-reconsider-rule-barring-disability-discrimination-in-healthcare/31995/)
- **Section 1557 (final rule Apr 26, 2024, effective Jul 5, 2024):**
  - Language-assistance policies and procedures, plus the notice of availability and taglines, were due by July 5, 2025. — [Morgan Lewis](https://morganlewis.com/blogs/healthlawscan/2025/01/affordable-care-act-section-1557-new-language-accessibility-requirements); [DWT](https://www.dwt.com/insights/2024/07/healthcare-providers-prepare-for-section-1557-rule)

### Inferences
- **Default release policy:** release results and signed notes to the portal immediately (on result finalization or note sign).
  - Allow a per-item **hold only under a documented exception**: `release_hold_reason` = preventing_harm (individualized clinician determination), patient_requested_delay, state_law, or privacy.
  - Each hold needs `hold_by`, `hold_reason_text`, `hold_until` and an audit trail.
  - Let patients set a preference such as "notify me but wait N days" or "release only after clinician review," which is the patient-request pathway.
- **Messaging consent store:** keep per-channel, per-purpose records (appointment, care, billing, marketing), along with consent source and timestamp and revocation records.
  - Process STOP within seconds, not 10 days.
  - Do not block healthcare-exempt reminders solely because of a marketing opt-out, but honor STOP replied to a reminder for that category.
  - Have counsel recheck after the Sept 2026 order.
- Build portal and app UI to WCAG 2.2 AA now (a superset of 2.1). Store `preferred_language` and `needs_interpreter` on the patient, and template all notifications in multiple languages, with Spanish as the minimum.

### Gaps
- I did not read the primary Sept 30, 2026 FCC order text. Exact healthcare-message treatment should be verified.
- ONC HTI-1, HTI-2 and HTI-4 (g)(10) and information-blocking exception updates for 2025-2026 were not retrieved, including any 2025 deregulatory "HTI-5" proposals.
- I did not determine whether the proposed HIPAA privacy rule's 15-day access deadline was finalized.
- The Section 1557 rule's own web-accessibility provisions, and whether a clinic that takes only commercial insurance counts as a "recipient," were not determined.

## 5. Patient seeing their condition: summaries, results, messaging, response expectations, e-visit billing

### Takeaway
Results and notes are what patients use portals for most. Message volume has exploded: patient-authored messages are up about 153%, and a 2026 JAMA paper found they now outpace office visits. Billing qualifying messages as e-visits (CPT 99421-99423) is now common, but it barely reduces volume and was applied to only a tiny fraction of threads.

### Cited Findings
- Viewing results (78-92%) and notes (57-82%) dominate portal use. — [ASTP Data Brief 77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024)
- **UCSF e-visit billing study (Holmgren et al., JAMA 2023):** Before clinician-initiated billing, UCSF billed about 50.6 e-visits per week. That was about 0.26% of the roughly 19,739 patient threads and 59,648 messages it received each week. Billing was not associated with significant changes in scheduled visits or phone calls. — [PMC10408262](https://pmc.ncbi.nlm.nih.gov/articles/PMC10408262)
- The UCSF follow-up (JAMA Netw Open 2024) found no significant overall change in messaging after fees, with a small drop among patients aged 18-49. — [UCSF News](https://www.ucsf.edu/news/2024/08/428221/patient-email-volume-stays-steady-after-e-visit-fees-are-put-place)
- A Mayo Clinic study saw an 8.8% decrease in message threads over 6 months of billing, possibly influenced by a pop-up billing disclaimer. — [Fierce Healthcare](https://www.fiercehealthcare.com/providers/more-health-systems-are-billing-electronic-patient-provider-messages-study-shows)
- National e-visit claims averaged about 103k per month in 2020, 77k in 2021 and 101k in 2022. — [PubMed 36607621](https://www.pubmed.ncbi.nlm.nih.gov/36607621/)
- CPT 99421 covers an online digital E/M for an established patient over up to 7 days, with 5-10 minutes of cumulative time. 99422 and 99423 cover longer times. — [MGMA Stat](https://www.mgma.com/mgma-stat/ensuring-accurate-coding-and-billing-for-patient-portal-messages-as-e-visits)
- A JAMA study (June 2026) found patient portal messages rising faster than office visits, and the editorial says billing does not fix inbox staffing. — [AJMC](https://www.ajmc.com/view/patient-portal-messages-outpace-office-visits); [Paubox summary](https://www.paubox.com/blog/what-the-surge-in-patient-portal-messages-means-for-secure-communication)
- Message volume is unevenly distributed across patients and physicians. — [Health Affairs 2025](https://www.healthaffairs.org/doi/10.1377/hlthaff.2025.01416)
- Elation auto-shares visit summaries once the note is signed. — [Elation Passport FAQ](https://help.elationhealth.com/articles/patient-passport-faq)

### Inferences
- **Patient "My care" view:**
  - upcoming and past appointments (with reschedule and cancel via the same API the AI agent uses)
  - after-visit summary (instructions, medication changes, follow-up orders)
  - care plan and follow-up tasks, each with a status and due date and a "schedule now" deep link
  - results with reference ranges plus a clinician comment
  - current medication list
  - documents (consents signed, letters, forms)
  - statements and payments
- **Messaging:**
  - threads are typed by category: clinical question, scheduling, billing, refill, admin
  - triage routing to pools, not just individual providers
  - an auto-reply stating expected response time (e.g., 2-3 business days) and "call 911 / clinic for urgent"
  - tenant-configurable e-visit flagging (`billable_evisit` with time tracking) plus a patient-facing disclosure before sending
  - the AI agent can deflect scheduling and admin threads

### Gaps
- No authoritative source was found for a standard response-time expectation. It is practice policy, commonly 1-3 business days, unverified.
- 2025-2026 CMS payment policy for 99421-99423 and the remote communication codes (G2012 etc.) was not retrieved.
- I did not find a 2025 national figure for the share of notes patients read.

## 6. Data model implications

### Takeaway
Separate the **login identity** (`patient_accounts`, one per person, can act for many records) from the **clinical record** (`patients`, per tenant). Join them through an explicit access-grant table that covers self and proxy, with scope and sensitivity filters. Make every patient-visible artifact carry release metadata that is auditable under information-blocking rules. Treat channel consent as first-class data.

### Cited Findings
- 51% of patients act as proxies, and teens have separate accounts with limited proxy scope, which supports a many-to-many account-to-record model. — [ASTP DB77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024); [Hopkins](https://www.hopkinsmedicine.org/patient-care/mychart/proxy-access)
- 59% of patients have multiple portals, which suggests one cross-tenant identity is valuable but must not leak data between tenants. — [ASTP DB77](https://www.healthit.gov/data/data-briefs/individuals-access-and-use-patient-portals-and-smartphone-health-apps-2024)
- NIST 800-63-4 step-up authentication supports storing the session's assurance level and requiring a higher one for record access. — [800-63B-4](https://pages.nist.gov/800-63-4/sp800-63b/aal)
- TCPA revocation rules require timely, auditable opt-out handling. — [Kelley Drye](https://www.kelleydrye.com/viewpoints/blogs/ad-law-access/fcc-issues-one-year-limited-waiver-of-new-tcpa-consent-revocation-rule)
- Information-blocking delays must be justified, which requires per-item hold reasons. — [ONC FAQ](https://healthit.gov/faq/are-actors-example-health-care-providers-expected-release-test-results-patients-through-patient/)

### Inferences
These are proposed Laravel/PostgreSQL entities. They are recommendations, not sourced facts.

**Identity and access**
- `patient_accounts`: global login identity
  - id, email, phone_e164, password_hash (nullable for passwordless), mfa_methods, passkeys, preferred_language
  - identity_verified_at, identity_assurance (none, ial1, ial2), verification_method (staff_in_person, activation_code, doc_selfie_vendor, kba)
  - locked_at, last_login_at
- `patients`: tenant-scoped record
  - tenant_id, MRN, demographics, preferred_language, interpreter_needed, date_of_birth, sex, gender_identity, deceased_at
- `patient_account_links`: account to record
  - account_id, patient_id, tenant_id
  - link_type (self or proxy)
  - proxy_relationship (parent, guardian, POA, caregiver, personal_rep)
  - scope (full, limited_adolescent, scheduling_billing, custom JSON of feature flags)
  - basis_document_id, granted_by (patient, staff or legal), verified_by_user_id, starts_at, ends_at (auto-set to 18th birthday for minors), revoked_at, revoked_by, revocation_reason
  - Enforce uniqueness per (account, patient).
- `access_tokens` (magic links / OTP):
  - id, token_hash (store only a SHA-256 hash), purpose (appointment_action, intake, check_in, account_activation, password_reset, proxy_invite)
  - patient_id, appointment_id, account_id
  - scope JSON, expires_at, max_uses, used_count, consumed_at
  - created_via (sms, email, ai_agent, staff), step_up_required (dob or otp), step_up_completed_at, ip and user agent at use
  - Use short TTLs, for example 24-72 hours for appointment links and 15 minutes for OTP.
- `auth_sessions`: account_id, assurance_level (aal1 or aal2), stepped_up_at, acting_for_patient_id

**Consent and notifications**
- `communication_consents`
  - patient_id, channel (sms, voice, email, push), purpose (appointment, clinical, billing, marketing)
  - status, source (form, verbal to AI agent, keyword), evidence (message_id or recording), captured_at, revoked_at, revocation_method
- `notification_preferences`
  - per account and per patient: channel by event type (reminder, result_available, message, bill), quiet hours, language, include_phi_in_sms (default false)
- `notifications` (outbox)
  - template_id, locale, channel, to, status, provider_message_id, sent_at, delivered_at, error, related entity

**Messaging**
- `message_threads`
  - tenant_id, patient_id, subject, category, status (open, awaiting_patient, closed), assigned_pool_id, assigned_user_id
  - sla_due_at, is_billable_evisit, evisit_minutes, created_by_account_id (which may be a proxy), sensitivity
- `messages`
  - thread_id, author_type (patient_account, staff_user, ai_agent, system), author_id, body, attachments, read_receipts, created_at
  - Messages are immutable, and edits are new rows.

**Shared clinical artifacts**
- Apply to shared documents, results, notes and visit summaries.
- `patient_shared_items`: polymorphic, or columns added on each table
  - patient_visible (bool), release_status (released, held, not_applicable), released_at
  - hold_reason (preventing_harm, patient_request, state_law, privacy, other), hold_by, hold_until
  - sensitivity_category (behavioral health, SUD Part 2, reproductive, STI, adolescent confidential, HIV, genetic)
  - proxy_visible (computed from sensitivity and link scope, with an override)
  - patient_viewed_at
- `documents`
  - type (consent, intake, insurance_card_front and back, ID, AVS, letter, statement), storage_key, sha256, signed_at, signer_account_id, source (patient_upload, staff, generated)

**Pre-visit and check-in**
- `form_requests`: one per appointment and form, with status, token_id, completed_at
- `check_ins`: appointment_id, method (sms_keyword, link, kiosk, front_desk), arrived_at, location_verified

**Audit**
- `access_audit_log`: actor (account, user or agent), acting_for_patient_id, action, entity, ip, at
- Supports HIPAA accounting and proxy disputes.

**Design rules**
- The AI agent authenticates as a service principal but records `on_behalf_of` the caller's verified identity (phone match plus DOB plus OTP).
- The AI agent must respect the same link scope and sensitivity filters.
- Never put PHI beyond minimal appointment details in SMS bodies. Send a link instead.

### Gaps
- No primary source was found on how Epic or athena model proxy relationships in their schemas. The model above is inferred from patient-facing behavior.
- Specific requirements of 42 CFR Part 2 (SUD) segmentation and state reproductive-health privacy laws for 2025-2026 were not researched here.
