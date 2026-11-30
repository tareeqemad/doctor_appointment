# Booking Marketplaces & Patient-Engagement Products: Design, Business Models, Weaknesses, and the Gap for an AI-First Clinic Scheduling SaaS

Research date: 2026-11-30. Scope: commercial booking marketplaces and patient-engagement vendors, 2025-2026 state. About 18 search/fetch calls. Two primary pages (Zocdoc press release, Fierce Healthcare) returned HTTP 403, so some Zocdoc facts come from search-result summaries of those pages (Newsweek, Fierce, HIT Consultant, Healthcare Brew), not full-text reads. Vendor and competitor marketing is flagged where used.

## Q1. Product-by-product profiles (target customer, features, booking/availability, AI 2025-2026, integrations, pricing)

### Takeaway
By 2025-2026 every major vendor sells an AI voice/phone agent bolted onto someone else's EHR/PM calendar. Zocdoc's Zo, Phreesia VoiceAI, Relatient Dash Voice AI, Weave (TrueLark) and Luma Navigator all work this way. Pricing splits into three models: per-booking marketplace fees (Zocdoc, Vezeeta), per-location or per-feature subscriptions (Weave, NexHealth, Practo), and per-outcome AI fees (Zo at about $2 per booked appointment, Doctolib's phone assistant at €99/month).

### Cited Findings

**Zocdoc (US marketplace + Zo AI)**
- Business model: a per-new-patient booking fee that varies by specialty and location. It replaced a monthly subscription (New York first, 2019). The 2019 range was $35-$110, with primary care at the low end and dentists at the top. — [Fierce Healthcare](https://www.fiercehealthcare.com/practices/some-new-york-doctors-unhappy-about-zocdoc-s-new-pricing-model-company-says-it-was); [Healthcare Dive](https://www.healthcaredive.com/news/zocdoc-steps-back-on-pricing-change-amid-physician-pushback/529591/); [Zocdoc help: pricing & billing](https://www.zocdoc.com/provider-help/en/articles/10859404-understanding-zocdoc-pricing-and-billing)
- Earlier model (2011): a monthly subscription of about $250/doctor, with software that "integrates with existing appointment software… instantly updating those schedules." — [Fortune 2011](https://fortune.com/2011/10/31/zocdoc-tech-rx-for-overcrowded-waiting-rooms)
- Fee terms (per NexHealth's competitor page citing Zocdoc's help center): the fee applies even if the patient reschedules, cancels or doesn't show. It may be waived if the patient cancels within 24h of booking. If the patient was already a patient of the practice, the practice has 7 days to claim a credit. Zocdoc no longer publishes a fee range. "Practice Solutions" tools carry a separate monthly per-provider fee. — [NexHealth vs Zocdoc (competitor marketing)](https://www.nexhealth.com/compare/zocdoc); Zocdoc's own explainer: [Pay-per-booking fees explained](https://www.zocdoc.com/blog/pay-per-booking-fees-explained/)
- **Zo (AI phone assistant)**: launched May 1, 2025. It answers calls and books directly into the practice's EHR, 24/7, and connects to existing phone systems and EHRs. — [HIT Consultant](https://hitconsultant.net/2025/05/01/zocdoc-launches-ai-phone-assistant-to-automate-appointment-scheduling); [Healthcare Brew](https://www.healthcare-brew.com/stories/2025/05/15/zocdoc-cedar-ai-voice-agents-healthcare); [Zo product page](https://www.zocdoc.com/about/ai-phone-assistant)
- Zo pricing is outcome-based: no upfront fees and about $2 per appointment Zo successfully schedules on its own. — [Newsweek](https://www.newsweek.com/nw-ai/zocdoc-launches-ai-phone-assistant-access-health-2066427)
- Zo performance at launch: the average resolved call takes under 3.5 minutes, and about a third of calls are not resolved and get escalated to a human. Zocdoc's tech blog later reports an average booking time of about 4 minutes. — [Fierce Healthcare (via search summary; page 403)](https://www.fiercehealthcare.com/health-tech/zocdoc-launches-voice-ai-tool-zo-streamline-phone-visit-bookings); [Zocdoc tech blog](https://www.zocdoc.com/techblog/what-zo-taught-us-about-operationalizing-genai-at-zocdoc/)
- Zocdoc says Zo was named the "#1 converting AI phone agent" by Liine. This is a vendor claim. — [Zocdoc AI phone assistant page](https://www.zocdoc.com/business/ai-phone-assistant/)

**Doctolib (Europe leader: design and AI reference)**
- Scale: Doctolib describes rolling out an app navigation revamp to "60 million Doctolib users." The revamp added a floating action button to "book a new appointment" and a divider between upcoming and past appointments. — [Maze case study](https://maze.co/customers/doctolib-mobile-navigation/)
- Design system "Oxygen" is built on Atomic Design and covers interfaces, branding and writing. Figma work files are organized by feature (e.g., "booking funnel," "practitioner's profile"). Designers have broken the system where needed for a better UX, e.g., a pricing-choice flow. — [Doctolib Medium: Figma organisation](https://medium.com/doctolib/figma-files-organizations-tips-from-the-doctolib-team-a8eee7aec170); [Doctolib Medium: design system libraries (70,000 components/week)](https://medium.com/doctolib/how-we-organise-our-design-system-libraries-to-help-doctolib-designers-use-more-than-70-000-c15237c81f6c); [Designing for specialists](https://medium.com/doctolib/how-do-we-design-for-specialists-at-doctolib-22fd5b1a5f23)
- **AI telephone assistant** (France, launched October 2025): €99/month incl. VAT for doctors and €49 for osteopaths/podiatrists. It answers 24/7, categorizes requests, writes bookings directly into the Doctolib agenda, and routes calls with urgent symptoms to the human secretary. — [en-contact](https://en-contact.com/in-france-doctolib-launches-its-ai-telephone-assistant-priced-at-euro99-per-month-including-vat); [Clubic](https://www.clubic.com/actualite-589885-fini-les-appels-sans-reponse-chez-le-medecin-grace-a-l-assistant-intelligent-de-doctolib.html)
- The CEO positions the phone assistant as a complement to medical secretaries, not a replacement. — [Connexion France](https://www.connexionfrance.com/article/Practical/Science-and-Technology/Doctolib-to-launch-AI-medical-assistant-to-free-up-doctors-in-France)
- **Consultation assistant** (ambient scribe, launched Oct 2024): built on Azure OpenAI and Mistral Large. It produces structured notes and is reported to summarise a consultation in about 15 seconds. It also drafts replies to patient messages for the doctor to validate. — [Microsoft customer story](https://www.microsoft.com/en/customers/story/19557-doctolib-azure-open-ai-service); [Maddyness](https://www.maddyness.com/2024/10/15/intelligence-artificielle-doctolib-lance-son-assistant-de-consultation/); [Journal du Net](https://www.journaldunet.com/intelligence-artificielle/1535811-les-dessous-de-l-assistant-ia-de-consultation-de-doctolib/)
- Doctolib launched its own practice-management (EHR/PM) software with AI support in Germany. Doctolib is therefore both the agenda and the front door, the same "system of record + booking" posture this project is considering. — [heise](https://heise.de/-11039664)
- A patient-facing personal AI health assistant is announced for 2027. This is a plan, not shipped. — [Banque Populaire summary](https://www.banquepopulaire.fr/professionnels/conseils/doctolib-assistant-ia-patients/)

**NexHealth (US booking + API "synchronizer" platform)**
- Pitch: no per-patient fee, one flat monthly price. Features include online booking synced to the EHR/PM, one-click recalls, a waitlist that fills cancellations, reminders, two-way messaging, forms that sync to the chart, card on file at booking, payments posted to the ledger, insurance-card photo OCR with texts to patients when an ID is wrong or expired, Reserve with Google, and analytics. — [NexHealth vs Zocdoc (vendor page)](https://www.nexhealth.com/compare/zocdoc)
- Platform: the "Synchronizer and Health Records API," with "15 health record systems in 1 sprint," a free developer signup, and 7-day onboarding. The vendor page gives conflicting practice counts (10,000+ vs 20,000+). 2026 releases are listed as "NexHealth AI," "Copilot" and "Coworker," without details. — [NexHealth vs Zocdoc](https://www.nexhealth.com/compare/zocdoc)
- Pricing: listing sites show "Basic $350/feature/month." Multi-location pricing is not public, and reviewers want more pricing clarity. — [Capterra](https://www.capterra.com/p/182271/NexHealth/); [GetApp](https://www.getapp.com/healthcare-pharmaceuticals-software/a/nexhealth/)

**Phreesia (US intake/registration + scheduling)**
- VoiceAI launched September 2, 2025. It handles scheduling and referrals, prescription refills, clinical questions and medical-records requests. — [Business Wire](https://www.businesswire.com/news/home/20250902172099/en/Phreesia-Launches-VoiceAI-a-Conversational-AI-Solution-to-Transform-Call-Management-in-Healthcare)
- Self-scheduling with a waitlist that Phreesia says fills cancellations "in under 5 minutes" (vendor claim). — [Phreesia products](https://www.phreesia.com/products/); [Phreesia 26.2 release notes](https://www.phreesia.com/release-notes/26-2-release-notes/)

**Luma Health (US patient-access / engagement)**
- The Navigator AI agent was extended with outbound voice and SMS to rebook missed appointments and schedule referrals. The initial scope is limited to scheduling, rescheduling and nonclinical questions. Luma also markets AI that turns an inbound referral fax into a scheduled appointment. — [MobiHealthNews](https://www.mobihealthnews.com/news/luma-health-expands-ai-outreach-fill-schedules-close-care-gaps); [Luma Health](https://www.lumahealth.io/?p=12523)
- "Agent Launchpad" (Nov 5, 2026) targets procedure prep. Referral scheduling under it is described as planned. — [MobiHealthNews](https://www.mobihealthnews.com/news/luma-health-expands-ai-outreach-fill-schedules-close-care-gaps)

**Weave (US SMB phones + messaging, dental/optometry/medical)**
- Pricing is per location: list prices start at $199-$249/location/month. A competitor reports a $750 setup fee and annual contracts with early-exit penalties, and the Elite tier is unpublished. — [Capterra](https://www.capterra.com/compare/141842-203066/Weave-vs-Klara); [G2 compare](https://www.g2.com/compare/klara-vs-weave-weave); [Pabau (competitor)](https://pabau.com/blog/weave-pricing/)
- Weave acquired TrueLark to add conversational AI for scheduling and front-office automation. The source does not give a date. — [PYMNTS](https://www.pymnts.com/?p=2695923)
- A negative Capterra review cites contract cancellation fees. — [Capterra review](https://www.capterra.com/p/141842/a/reviews/6186229/)

**Klara (ModMed; patient messaging)**
- Pricing is not public. G2 product score is 9.4/10 (59 reviews) and Capterra value-for-money is 4.6. Klara integrates with athenaOne, Allscripts, AdvancedMD, Intergy and ModMed. — [G2 compare](https://www.g2.com/compare/klara-vs-weave-weave); [Capterra Klara](https://capterra.com/p/203066/Klara/)

**Relatient (Dash Schedule + Dash Voice AI; Upfront is a separate engagement vendor)**
- Dash Voice AI handles confirmations, reschedules and cancellations in call centers. Relatient reports it answered 62% of inbound calls, of which 72% were handled autonomously or escalated intelligently, plus more than 60% of cancellation calls and up to 50% of appointment-management calls (vendor-reported). — [Relatient press release](https://www.relatient.com/resources/press-release/relatient-voice-ai-deflects-more-than-60-of-routine-appointment-scheduling-calls/); [Relatient Dash Voice AI launch](https://www.relatient.com/relatient-launches-dash-voice-ai-agent/)
- Relatient's 2026 strategy is to expand patient engagement. — [Chief Healthcare Executive, May 2026](https://www.chiefhealthcareexecutive.com/view/relatient-aims-to-expand-patient-engagement)

**Kyruus Health (health-system provider search & scheduling)**
- Target customer: health systems and health plans. In 2022 Kyruus partnered with Upfront to combine provider search and scheduling with ongoing patient messaging. — [HIT Consultant 2022](https://hitconsultant.net/2022/04/25/kyruus-upfront-partnership)
- Reach (Oct 2024) syndicates provider data to Bing, ChatGPT and Perplexity, and Kyruus claims it covers more than 90% of US search traffic (July 2025). Guide, a conversational AI search product for health plans, launched in Sept 2024. — [finanzen.net / press release](https://www.finanzen.net/nachricht/aktien/kyruus-health-expands-reach-to-integrate-with-bing-and-other-ai-experiences-consumers-use-to-find-care-14635495); [HIT Consultant 2024](https://hitconsultant.net/2024/09/20/kyruus-health-launches-ai-powered-search-and-provider-data-solutions)
- RevSpring agreed to acquire Kyruus in Sept 2025, combining it with RevSpring's engagement and payments platform. — [HIT Consultant](https://hitconsultant.net/2025/09/23/revspring-to-acquire-kyruus-health/); [TechTarget](https://www.techtarget.com/patientengagement/news/366631620/RevSpring-acquires-Kyruus-to-fuse-provider-search-functions)

**Solv (US urgent care, same-day)**
- A same-day booking marketplace for urgent care, labs and telehealth. ClearPrice publishes self-pay prices for the 10 most common services across more than 40% of US urgent-care locations, and participating clinics get a badge. Solv says it works with more than 5,000 urgent care facilities on cash-pay prices. — [Solv ClearPrice](https://solvhealth.com/clearprice); [StreetInsider press release](https://www.streetinsider.com/Press+Releases/Solv+Commits+to+Healthcare+Price+Transparency+with+ClearPrice+Launch/19645291.html); [MedCity News](https://medcitynews.com/?p=83311)
- Patients can filter by price and accepted insurance when booking. The Solv Plus membership includes $49 video visits. Clinic software pricing is not public. — [Solv blog](https://www.solvhealth.com/health/why-is-my-copay-higher-for-urgent-care-centers); [Solv Now](https://www.solvhealth.com/solvnow); [G2 Solv pricing](https://www.g2.com/products/solv/pricing)

**Practo (India, design reference)**
- Revenue is mainly B2B subscriptions plus paid listings and ads ("Practo Prime"). The Practo Ray clinic software is reported at about ₹999-1,500 per clinic per month (secondary blog sources, unverified). — [StartupTalky](https://startuptalky.com/practo-business-revenue-model/); [markhub24](https://www.markhub24.com/post/practo-s-digital-healthcare-marketplace-business-model)

**Vezeeta (Egypt/MENA, design reference) and Altibbi**
- Vezeeta: patients book free, and providers pay a per-confirmed-appointment transaction fee that varies by specialty and location. A subscription option for digital solutions was introduced to more than 35,000 doctors (2022). — [The National 2022](https://www.thenationalnews.com/business/start-ups/2022/10/11/egyptian-healthcare-platform-vezeeta-raises-new-funding-to-fuel-expansion); [The National profile](https://www.thenationalnews.com/business/technology/generation-start-up-vezeeta-the-healthcare-app-that-turns-patients-into-consumers-1.969333)
- Altibbi: an Arabic telemedicine platform (audio/chat consults plus a medical content library), not primarily a clinic-booking marketplace. — [CB Insights](https://www.cbinsights.com/compare/altibbicom-vs-dr-bridge)

### Inferences
- The "AI phone agent that writes into your EHR" is now table stakes in 2025-2026 (Zocdoc, Phreesia, Relatient, Weave, Luma, Doctolib). An English voice/SMS/web agent alone is not a differentiator. Differentiation has to come from what the agent can reason over: the clinic's own rules, insurance, provider preferences and real-time slot state.
- Doctolib is the closest analogue to the planned architecture: it owns the agenda, the patient app, the PM software (Germany) and the AI phone assistant. Its AI phone assistant can book directly because Doctolib is the system of record. US vendors mostly cannot.
- Outcome-priced AI (Zo at about $2 per booking) sets a buyer price anchor. Doctolib's flat €99/month is a simpler alternative anchor.

### Gaps
- Healthgrades/WebMD Care: no 2025-2026 booking or pricing sources were found.
- Upfront: no current product, pricing or AI details beyond the 2022 Kyruus partnership.
- Klara: AI features and its 2025-26 roadmap were not found.
- Practo and Vezeeta: AI features and the exact booking-flow steps were not verified. Practo's pricing comes only from secondary blogs.
- Doctolib's per-practitioner subscription price (commonly quoted, but not verified in this pass) and the Doctolib US situation were not checked.
- KLAS ratings for these vendors were not retrieved.

## Q2. What makes them successful: business model, booking-flow steps, insurance, visit reason, new vs returning, waitlist, reminders

### Takeaway
Marketplaces (Zocdoc, Vezeeta, Practo, Solv) win on patient demand plus a simple funnel: specialty, location, insurance or price, visit reason, slot, then confirm. They monetize the provider side. Engagement vendors (NexHealth, Weave, Phreesia, Luma) win by filling and keeping the existing schedule full (waitlists, recalls, reminders, intake) on top of the EHR. Insurance capture, a waitlist and back-fill, and reminders are universal.

### Cited Findings
- Zocdoc is a two-sided platform that charges only the provider side. Free patient access drives demand. — [Harvard D3 analysis](https://d3.harvard.edu/platform-digit/submission/zocdoc-a-two-sided-platform-charging-one-side/index.html)
- Zocdoc's per-booking fee is charged only for new patients, and established patients can be credited within 7 days. The new-vs-returning distinction is therefore a billing primitive, not just a UX step. — [NexHealth vs Zocdoc](https://www.nexhealth.com/compare/zocdoc); [Zocdoc billing explainer](https://www.zocdoc.com/about/understanding-your-bill/)
- Vezeeta uses the same provider-pays model (per confirmed appointment, varying by specialty and location), with patients booking for free. — [The National](https://www.thenationalnews.com/business/technology/generation-start-up-vezeeta-the-healthcare-app-that-turns-patients-into-consumers-1.969333)
- Solv puts price and accepted insurance into the search/filter step and earns trust through price transparency badges (ClearPrice). — [Solv ClearPrice](https://solvhealth.com/clearprice); [Solv blog](https://www.solvhealth.com/health/why-is-my-copay-higher-for-urgent-care-centers)
- NexHealth takes insurance via a card photo with automated texts when the ID is wrong or expired. It takes a card on file at booking and fills cancellations from a waitlist. — [NexHealth vs Zocdoc](https://www.nexhealth.com/compare/zocdoc)
- Phreesia's waitlist auto-fills cancellations (vendor claim: in under 5 minutes). — [Phreesia products](https://www.phreesia.com/products/)
- Luma's AI rebooks no-shows outbound by voice and SMS and converts referrals into appointments. — [MobiHealthNews](https://www.mobihealthnews.com/news/luma-health-expands-ai-outreach-fill-schedules-close-care-gaps)
- Doctolib's patient app is centered on "book a new appointment" plus a split between upcoming and past appointments. It is designed and tested at a scale of 60M users. — [Maze](https://maze.co/customers/doctolib-mobile-navigation/)
- Doctolib's AI phone assistant triages calls and sends urgent-symptom callers to a human. — [en-contact](https://en-contact.com/in-france-doctolib-launches-its-ai-telephone-assistant-priced-at-euro99-per-month-including-vat)
- Kyruus wins in health systems through provider-data accuracy, syndicated to search engines and LLMs ("structured, accurate data feeds AI-driven search and supports online scheduling"). — [Kyruus press release via finanzen.net](https://www.finanzen.net/nachricht/aktien/kyruus-health-expands-reach-to-integrate-with-bing-and-other-ai-experiences-consumers-use-to-find-care-14635495)

### Inferences
- The draft schema should treat these as first-class data: new vs established patient status per provider/specialty (this drives both eligibility rules and any referral-source attribution), insurance plan acceptance per provider/location/appointment type, visit reason mapped to appointment type (Doctolib "motif" style), and waitlist/back-fill.
- Kyruus shows that structured provider/appointment-type data exposed to external AI surfaces (search, Reserve with Google, LLM agents) is a distribution channel. A clinic SaaS could expose a public booking API or feed per tenant.

### Gaps
- Exact current step-by-step booking flows (screen by screen) for Zocdoc, Doctolib, Practo and Vezeeta were not captured from primary sources. The search did not surface Doctolib's "motif de consultation" step design.
- No quantitative conversion or no-show reduction data from independent sources.

## Q3. Complaints from clinics and patients (pricing, sync failures, double booking, no-shows, fake availability)

### Takeaway
The loudest provider complaint is Zocdoc's per-booking fee, charged even for no-shows and cancellations, plus doubts about whether the bookings are real. Bolt-on engagement tools draw complaints about opaque pricing, annual contracts and occasional EHR sync glitches. Independent evidence on "fake availability" and double booking is anecdotal.

### Cited Findings
- New York doctors said per-booking fees are unsustainable because they cannot recoup the cost per new patient. Some also raised a legal question: paying third parties per referral may conflict with anti-kickback rules. Zocdoc stepped back from parts of the change after pushback. — [Fierce Healthcare 2019](https://www.fiercehealthcare.com/practices/some-new-york-doctors-unhappy-about-zocdoc-s-new-pricing-model-company-says-it-was); [Healthcare Dive](https://www.healthcaredive.com/news/zocdoc-steps-back-on-pricing-change-amid-physician-pushback/529591/)
- One practice example: 42 Zocdoc bookings in April, 14 no-shows, a $73 fee, for an effective cost of about $100 per patient who showed. This comes from competitor marketing. — [NexHealth vs Zocdoc](https://www.nexhealth.com/compare/zocdoc)
- A therapist's analysis of whether to use Zocdoc in private practice weighs the fee economics. — [Matthew Ryan LCSW Substack](https://matthewryanlcsw.substack.com/p/should-you-use-zocdoc-for-your-private)
- Provider reviews allege fake or unconfirmable bookings that were still charged, and account locks over "no-shows." Zocdoc replied that locks depend on how providers mark appointment status. These are anecdotal, self-selected reviews. — [Trustpilot Zocdoc](https://www.trustpilot.com/review/www.zocdoc.com); [ComplaintsBoard](https://www.complaintsboard.com/zocdoc-b120204)
- NexHealth: a few users report occasional EHR sync glitches that need manual fixes, and sync delays under load. Other reviewers praise sync speed. Reviewers want pricing clarity, and one summary cites rigid terms. — [G2 discussion](https://www.g2.com/discussions/is-nexhealth-worth-it-for-healthcare-integration); [G2 NexHealth](https://www.g2.com/products/nexhealth); [Software Advice](https://www.softwareadvice.com/dental/nexhealth-profile/reviews/)
- Weave: complaints cover per-location pricing that scales quickly, annual contracts with early-exit penalties and a $750 setup fee (competitor source), and a Capterra review about cancellation fees. — [Pabau](https://pabau.com/blog/weave-pricing/); [Capterra review](https://www.capterra.com/p/141842/a/reviews/6186229/)
- About a third of Zo calls at launch escalated to humans. Even the market leader's AI does not close every call. — [Fierce Healthcare (search summary)](https://www.fiercehealthcare.com/health-tech/zocdoc-launches-voice-ai-tool-zo-streamline-phone-visit-bookings)
- Doctolib: one commentary questioned whether the 2024 medical assistant was as operational as claimed. — [search-result summary of Doctolib AI coverage; see Journal du Net](https://www.journaldunet.com/intelligence-artificielle/1535811-les-dessous-de-l-assistant-ia-de-consultation-de-doctolib/) (weak; verify)

### Inferences
- The fee-on-no-show grievance and the "can't confirm the booking is real" grievance argue for an identity and intent check in the booking flow, for deposits or card-on-file, and for no per-booking fees. A flat or seat-based price removes the conflict of interest.
- Sync complaints are structural for bolt-on tools: two calendars must agree. A product that is the calendar does not have that failure mode.

### Gaps
- Reddit (r/medicine, r/FamilyMedicine, r/physicianassistant) threads were not surfaced by search, so practitioner sentiment there is uncollected.
- No independent data on double-booking rates or "fake availability" (slots shown online but not truly open).
- Current Zocdoc fee levels are not public.

## Q4. Where is the gap for a product that is both the clinic's scheduling system and the AI front door?

### Takeaway
In the US, the AI booking agents are bolt-ons: Zo, Phreesia, Relatient, Weave/TrueLark and Luma all book into another vendor's EHR/PM calendar through integrations. They inherit sync lag, limited rule visibility, and roughly 30% human escalation. Only Doctolib, in Europe, combines agenda, PM, patient app and AI phone agent. A US multi-provider clinic SaaS that is natively the schedule, rules engine, patient record and AI front door, priced flat with no per-booking or per-referral fees, fills a real gap.

### Cited Findings
- Zo books directly into the practice's EHR through integration with existing phone systems and EHRs, so it depends on the EHR's calendar. — [HIT Consultant](https://hitconsultant.net/2025/05/01/zocdoc-launches-ai-phone-assistant-to-automate-appointment-scheduling)
- NexHealth's entire value proposition is a "Synchronizer" and API across 15 PM/EHR systems, which shows how much effort goes into keeping bolt-on calendars in sync. — [NexHealth](https://www.nexhealth.com/compare/zocdoc)
- Sync glitches and delays under load are reported for NexHealth. — [G2 discussion](https://www.g2.com/discussions/is-nexhealth-worth-it-for-healthcare-integration)
- Doctolib books directly into its own agenda and now ships its own practice software with AI. — [en-contact](https://en-contact.com/in-france-doctolib-launches-its-ai-telephone-assistant-priced-at-euro99-per-month-including-vat); [heise](https://heise.de/-11039664)
- Consolidation trend: RevSpring and Kyruus (Sept 2025), Weave and TrueLark, Klara inside ModMed. Engagement point solutions are being folded into larger platforms. — [HIT Consultant](https://hitconsultant.net/2025/09/23/revspring-to-acquire-kyruus-health/); [PYMNTS](https://www.pymnts.com/?p=2695923); [G2 compare (Klara/ModMed)](https://www.g2.com/compare/klara-vs-weave-weave)
- Scope limits of current agents: Luma's agent is limited to scheduling, rescheduling and nonclinical questions. Doctolib routes urgent symptoms to humans. — [MobiHealthNews](https://www.mobihealthnews.com/news/luma-health-expands-ai-outreach-fill-schedules-close-care-gaps); [en-contact](https://en-contact.com/in-france-doctolib-launches-its-ai-telephone-assistant-priced-at-euro99-per-month-including-vat)

### Inferences (differentiation hypotheses for our product)
1. **Native rules engine the agent can reason over.** Configurable appointment types, visit-reason mapping, new vs established patient rules, insurance acceptance per provider and location, min notice, max days ahead, buffers and provider templates all live in the same database the AI queries. This eliminates sync lag and double booking, and should push autonomous resolution above Zo's roughly two-thirds.
2. **Transactional slot holds** (`hold_expires_at` in DATABASE.md) across voice, SMS, web and the front desk. One source of truth prevents the "fake availability" and double-booking failures bolt-ons can't fully prevent.
3. **Pricing without per-booking or referral fees.** Use flat per-provider or per-location pricing, possibly with an outcome-based AI add-on benchmarked against Zo's ~$2/booking and Doctolib's €99/month. This avoids the Zocdoc no-show-fee resentment and the anti-kickback concerns.
4. **No-show economics built in**: card on file or deposits, confirmation workflows, waitlist auto-backfill (parity with Phreesia/NexHealth), and AI outbound rebooking (parity with Luma).
5. **Insurance as a first-class step**: card OCR at booking (NexHealth parity) and acceptance rules checked before a slot is offered (Solv/Zocdoc-style filtering).
6. **Safe escalation design**: urgent-symptom detection routes to a human (Doctolib pattern). The agent gives a transparent handoff to staff with full context in the staff workflow, since all bolt-on vendors still escalate a sizeable share.
7. **Distribution hooks**: a tenant-level public booking page plus a structured feed or API (Reserve with Google, LLM search, as Kyruus does with Reach) instead of a marketplace that owns the patient relationship.
8. **Design reference**: Doctolib's patient app pattern (one prominent "book" action, upcoming vs past split) and its atomic design system as the model for a coherent patient portal and staff UI.

### Gaps
- No independent benchmark compares autonomous booking rates of native-schedule AI against bolt-on AI. The roughly 30% escalation figure is a single Zocdoc launch statistic.
- The competitive threat from EHR vendors adding native AI agents (e.g., athenahealth, Epic, ModMed) was not researched in this pass.
- Buyer willingness to replace an existing EHR/PM scheduler (switching cost) was not quantified.
