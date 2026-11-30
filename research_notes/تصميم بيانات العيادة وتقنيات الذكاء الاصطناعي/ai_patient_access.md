# AI for Patient Access in US Clinics (2025-2026): Booking Agents, Scheduling Intelligence, Architecture and Data Model

Research date: 2026-11-30. Most vendor figures are self-reported and unaudited. They are labelled "vendor claim" below. Older (pre-2025) evidence is flagged.

## 1. Market: leading AI voice/SMS front-desk and scheduling products, capabilities, results, pricing

### Takeaway
By 2025-2026 the category had split into three groups:
- **Venture-funded voice-first "AI front desk" startups.** These include Assort Health, Hello Patient and Hippocratic AI, which raised large rounds in 2025-2026.
- **Marketplace and engagement incumbents adding agents.** Examples are Zocdoc's Zo and Luma Health.
- **EHR-native agents.** Epic's Emmie is one, inside MyChart and over SMS.

Nearly all of the published outcome data comes from the vendors. Typical claims are 35-70% of calls or scheduling requests resolved without staff. I found no neutral, multi-vendor benchmark such as a KLAS report on AI voice agents.

### Cited Findings
**Assort Health** (voice AI for specialty practices)
- Its agents cover scheduling, intake, referrals, forms, refills and payments. Its voice AI for inbound scheduling launched in 2025. — [Assort blog](https://www.assorthealth.com/blog/ai-voice-agent-in-healthcare); [Assort comparison](https://www.assorthealth.com/blog/top-voice-ai-agents-for-healthcare-specialty-practices)
- Vendor claim: hold times fell from 90 minutes to seconds, and call abandonment fell 75%. — [Assort blog via search](https://www.assorthealth.com/blog/patient-self-scheduling-software-guide)
- A directory states that Assort integrates with more than 84 EHRs, including Epic and Cerner. — [Elion](https://elion.health/categories/patient-facing-ai-phone-calls/products)
- Funding:
  - A $76M Series B led by Lightspeed brought total funding to $102M within four months (Aug 2025). — [Fierce Healthcare](https://www.fiercehealthcare.com/ai-and-machine-learning/assort-health-brings-total-funding-102m-four-months)
  - Other outlets report $50M at a $750M valuation. — [TechBuzz](https://www.techbuzz.ai/articles/assort-health-scores-50m-for-ai-patient-call-automation) (conflicting amount)
  - A reported $120M Series C at a $1.2B valuation (June 2026), led by Menlo, with a claim of 190M patient interactions across 62,000 care protocols. — [Seedtable](https://seedtable.com/companies/assort-health/funding-rounds/series-c-2026-06) (secondary aggregator; verify)

**Hello Patient** (outpatient groups)
- Its AI agent "Mia" handles voice, text, web chat, scheduling, follow-up, insurance questions and billing. — [Hello Patient](https://www.hellopatient.com/learn/best-ai-voice-agents-for-healthcare-2026); [Assort comparison (competitor description)](https://www.assorthealth.com/blog/top-voice-ai-agents-for-healthcare-specialty-practices)
- It raised a $22.5M Series A after a $6.3M seed and reports more than 100,000 phone calls and 300,000 patient conversations. — [Fierce Healthcare](https://www.fiercehealthcare.com/health-tech/hello-patient-secures-225m-investors-bet-ai-voice-agent-growth)

**Hippocratic AI**
- It raised a $126M Series C in Nov 2025 for patient-facing agents doing outreach, chronic care and follow-up. It reports more than 115M clinical patient interactions across 50+ health systems, payers and pharma clients. One source puts the valuation at about $3.5B. — [Telecare Aware](https://telecareaware.com/tag/hippocratic-ai/); [newmarketpitch](https://newmarketpitch.com/blogs/news/healthcare-ai-agents-top-startups-fundraising) (secondary)

**Zocdoc "Zo"** (launched May 1, 2025)
- Zo answers calls 24/7 on the first ring, books appointments within the practice's existing scheduling rules and integrations, and hands off calls that need staff. — [HIT Consultant](https://hitconsultant.net/2025/05/01/zocdoc-launches-ai-phone-assistant-to-automate-appointment-scheduling/); [Fierce Healthcare](https://www.fiercehealthcare.com/health-tech/zocdoc-launches-voice-ai-tool-zo-streamline-phone-visit-bookings)
- Pricing is pay-per-successful-booking, reportedly about $2 per appointment booked autonomously. — [Fierce Healthcare](https://www.fiercehealthcare.com/health-tech/zocdoc-launches-voice-ai-tool-zo-streamline-phone-visit-bookings); [Endpoints](https://endpoints.news/zocdoc-launches-an-ai-voice-assistant/)
- Vendor claim: Zo resolves up to 70% of scheduling calls without staff. — [Yahoo Finance press release](https://finance.yahoo.com/news/zocdoc-launches-zo-zocdoc-ai-120000914.html)
- At launch Zo handled inbound calls only. Outbound calls, multilingual support and text/chat were planned. — [Stork review](https://www.stork.ai/en/zo-by-zocdoc) (third-party)
- Zocdoc published an engineering retrospective on operationalizing GenAI for Zo. — [Zocdoc tech blog](https://www.zocdoc.com/techblog/what-zo-taught-us-about-operationalizing-genai-at-zocdoc/)

**Epic Emmie** (EHR-native)
- Emmie is the patient-facing AI inside MyChart and is now also available over conversational SMS. Its functions include natural-language scheduling and rescheduling by text, billing questions and payments, plain-language explanations of results, and visit reminders.
- At Ochsner, patients rescheduled more than 14,900 appointments with Emmie, saving about 750 staff hours. — [Epic](https://www.epic.com/epic/post/real-results-right-now-how-epic-ai-is-reducing-costs-improving-care-and-helping-patients/); [Fierce Healthcare](https://www.fiercehealthcare.com/ai-and-machine-learning/epic-rolls-out-ai-charting-and-more-built-automation-clinicians-and)
- Critique: every public Epic AI customer result is vendor-published and single-site. — [HealthSystemCIO, Sep 2026](https://healthsystemcio.com/2026/09/03/epic-emmie-published-results/)
- Epic is also letting health systems build their own agents. — [MedCity News, Mar 2026](https://medcitynews.com/2026/03/epic-hospital-ai-agent/)

**Luma Health** (engagement and waitlist)
- Its Smart Waitlist automatically offers slots freed by cancellations to patients on the waitlist. — [Luma](https://go.lumahealth.io/patient-success-platform/patient-waitlist/)
- Customer results (vendor claims):
  - Gastro Health filled 8,960 spots in one year. — [Luma](https://go.lumahealth.io/patient-success-platform/patient-waitlist/)
  - eCW customers filled 1,269 waitlist appointments in 2024. — [Luma eCW](https://go.lumahealth.io/smart-waitlist-for-ecw)
  - Zufall Health Center filled 1,000+ cancelled appointments. — [Zufall case](https://go.lumahealth.io/resources/case-study/zufall-fqhc)
  - 42.41% of waitlist offers were filled. — [Luma case studies](https://www.lumahealth.io/blog/resource_category/case-studies/)
  - Ryan Health reports a 48% average fill rate. — [Luma case studies](https://www.lumahealth.io/blog/resource_category/case-studies/)
  - Cook County Health reports a 32% reduction in no-shows and 2x referral conversion. — via [aihealthcare360](https://aihealthcare360.org/operations/ai-voice-agents-no-show-reduction/)
- Luma pricing is quote-based. — [ustechautomations](https://ustechautomations.com/resources/blog/best-patient-waitlist-fill-software-for-clinics-2027) (low-reliability source)

**Other deployments and claims**
- Catholic Health's conversational AI raised call containment from 54% to 64%. The deployment did not publish a no-show rate. — [aihealthcare360](https://aihealthcare360.org/operations/ai-voice-agents-no-show-reduction/)
- Clearstep (symptom triage and navigation) claims a 35-55% reduction in call-center volume. — [Clearstep](https://www.clearstep.health/) (vendor)

### Inferences
- Pricing models seen in the market:
  - Per successful booking (Zocdoc, about $2)
  - Quote-based or per-seat (Luma)
  - Enterprise contracts (Assort, Hippocratic)
- A SaaS that owns the scheduling database can expose outcome-based metering cheaply, because every booking is a row it already has.
- "Containment" or "resolution" (calls finished without a human) is the industry's headline KPI. No-show reduction is rarely reported in isolation. Instrument containment, booking conversion and handoff rate from day one.

### Gaps
- No usable, current detail on Syllable, Notable, Artera, Infinitus, Phreesia, Klara, Weave, Tebra or athenahealth agentic scheduling. The searches did not return primary sources within the tool budget.
- No KLAS report on AI voice agents was found.
- Per-minute pricing for Assort and Hello Patient is not public.

## 2. Architecture for LLM voice/SMS agents (speech-to-speech, telephony, tools/MCP, guardrails, handoff, ID verification, idempotency, multilingual)

### Takeaway
The 2025-2026 reference stack has three layers:
1. **Telephony.** A carrier or SIP trunk (Twilio, Telnyx) or a voice-agent platform (Retell, Vapi).
2. **The model.** Either a speech-to-speech model connected over SIP or WebSocket (OpenAI gpt-realtime, GA Aug 2025, with native SIP and remote MCP), or a cascaded STT → LLM → TTS pipeline.
3. **Tool calls.** Function or tool calls against the clinic's scheduling API.

Every hop that touches PHI needs a BAA, and coverage is granted per product.

### Cited Findings
- OpenAI released gpt-realtime, its speech-to-speech model, and made the Realtime API generally available on Aug 28, 2025. — [OpenAI](https://openai.com/index/introducing-gpt-realtime/); [InfoQ](https://infoq.com/news/2025/09/openai-gpt-realtime)
  - The launch added SIP support for connecting to the PSTN or a PBX through a SIP trunk such as Twilio, with a webhook for incoming calls. — [OpenAI SIP guide](https://developers.openai.com/api/docs/guides/voice-sip.md)
  - It also added remote MCP servers, which the API calls automatically, and better asynchronous function calling: long-running calls no longer stall the conversation. — [OpenAI developer notes](https://developers.openai.com/blog/realtime-api); [OpenAI community](https://community.openai.com/t/introducing-gpt-realtime-and-realtime-api-updates-for-production-voice-agents/1355039)
  - Launch price: $32 per 1M audio input tokens. — [eWeek](https://www.eweek.com/news/openai-realtime-api-speech-model/)
- Newer docs differ from the launch material. OpenAI's current telephony guide refers to "GPT-Live", requires TLS for SIP signalling, and requires SRTP for call audio. Azure lists a gpt-realtime-2 model (2026-05-07) with SIP support. — [OpenAI SIP guide](https://developers.openai.com/api/docs/guides/voice-sip.md); [Microsoft Learn](https://learn.microsoft.com/en-us/azure/foundry/openai/how-to/realtime-audio-sip) (naming is changing; verify)
- OpenAI's HIPAA-eligible endpoints include `/v1/realtime`, `/v1/live/sessions`, `/v1/audio/transcriptions`, `/v1/audio/speech` and `/v1/responses`. — [OpenAI Help](https://help.openai.com/en/articles/20001069-hipaa-eligible-products-and-functionality)
- Retell says a BAA is self-serve on every plan, including pay-as-you-go. — [Retell](https://www.retellai.com/blog/hipaa-compliant-voice-ai-without-enterprise-contract) (vendor)
- Vapi's BAA terms were not published in the sources found. A third-party guide says you need BAAs with both Vapi and Twilio before any PHI flows. — [DEV Community](https://dev.to/callstacktech/building-a-hipaa-compliant-telehealth-solution-with-vapi-what-i-learned-18n4)
- Twilio signs BAAs only for services it designates HIPAA-eligible. Conversational Intelligence for Voice and Real-Time Transcription were added in Sep 2025. — [Twilio changelog](https://www.twilio.com/en-us/changelog/conversational-intelligence-voice-rtt-video-hipaa-eligible0)
- A BAA alone does not make a deployment compliant. HHS OCR does not certify products. — [Retell learn](https://www.retellai.com/learn/hipaa-compliance-for-ai-phone-agents-what-healthcare-teams-need-to-know)
- Zo books "within the practice's scheduling rules" and escalates to staff. The production pattern is rules-constrained tools plus handoff. — [HIT Consultant](https://hitconsultant.net/2025/05/01/zocdoc-launches-ai-phone-assistant-to-automate-appointment-scheduling/)

### Inferences
These are design recommendations, not sourced facts.

**Tool surface for the Python agent.** Expose a narrow, typed API, ideally also as an MCP server:
- `search_slots(visit_type, provider?, location?, window, language?)`
- `hold_slot(slot_id, ttl)`
- `book(hold_id, patient_id, idempotency_key)`
- `reschedule`, `cancel`
- `verify_identity`, `get_patient_appointments`, `join_waitlist`
- `handoff(reason)`

The agent should never write SQL or choose the duration. The server derives duration and eligibility from the visit-type rules.

**Booking flow.** Use two steps: hold, then confirm.
- Hold: run `SELECT ... FOR UPDATE` on the slot, or rely on an exclusion constraint on `tstzrange` per provider in PostgreSQL, and set a TTL of about 2-5 minutes.
- Read back: the agent reads date, time, provider and location back to the patient.
- Confirm: the patient says yes, then the agent commits with an idempotency key, for example a hash of the conversation, the tool-call ID and the slot.
- Why: this prevents double-booking on retries or dropped calls.

**Identity verification by phone.**
- Match caller ID to the patient's phone, plus name and DOB.
- Step up to an SMS OTP before disclosing appointment details or changing them, and always when caller ID does not match.
- Log every attempt and lock out after N failures.

**Guardrails.**
- No clinical advice beyond the triage protocol.
- Red-flag symptoms (chest pain, stroke signs, suicidal ideation) trigger an immediate 911 or crisis script plus a warm transfer.
- Only the minimum necessary PHI goes into prompts.
- Validate tool arguments on the server.
- Per-tenant prompt and rules isolation.

**Handoff.**
- Warm transfer through the carrier.
- Attach a structured summary: intent, verified patient, slots offered, reason.
- Fall back to a callback task when the queue is closed.

**Multilingual.** Spanish is well supported by speech-to-speech models. For Arabic, test ASR quality on dialects such as Gulf, Levantine and Egyptian. Store the patient's preferred language and route by it.

### Gaps
- No primary benchmark of Realtime-model latency or accuracy in clinical calls was found.
- No published data was found on Arabic ASR or TTS quality in clinical telephony.
- MCP server details specific to scheduling vendors were not found.

## 3. Data model needed (conversations, transcripts, tool-call audit, intents/outcomes, handoffs, consent, slot holds, preferences, QA scoring)

### Takeaway
The sources do not publish vendors' schemas. The tables below are derived from:
- what the products do: multichannel conversations, rules-based booking, handoff, waitlist offers, outcome-based pricing;
- regulatory requirements: TCPA consent and revocation, BAA retention.

Treat them as a design proposal.

### Cited Findings
- **Consent revocation (TCPA, effective Apr 11, 2025).** An opt-out can be made by any reasonable means and must be honored. Under the new rule, a revocation extends to all of a caller's automated messages, including healthcare-exempt ones. — [AJMC](https://www.ajmc.com/view/what-the-updated-telephone-consumer-protection-act-rules-mean-for-health-care-messaging); [mPulse](https://mpulse.com/blog/navigating-the-new-fcc-tcpa-consent-revocation-rules-an-in-depth-guide-for-healthcare-organizations)
  - The "revoke all" element was waived until Apr 11, 2026. — [FCC DA 25-312](https://docs.fcc.gov/public/attachments/DA-25-312A1_Rcd.pdf); [Kelley Drye](https://www.kelleydrye.com/viewpoints/blogs/ad-law-access/fcc-issues-one-year-limited-waiver-of-new-tcpa-consent-revocation-rule)
  - In Sep 2026 the FCC proposed letting callers designate an exclusive means of revocation. — [Troutman/FCC fact sheet](https://www.troutman.com/wp-content/uploads/2026/09/FCC-Fact-Sheet-September-9-2026334567602.1.pdf) (adoption status unverified)
- **Healthcare exemption.**
  - It applies only to messages made by or on behalf of providers.
  - It is limited to listed purposes: appointment and exam confirmations and reminders, wellness checkups, pre-registration, pre-op instructions, lab results and post-discharge follow-up.
  - Opt-outs must be honored immediately.
  — [Manatt](https://manatt.com/Insights/Newsletters/Health-Update/The-TCPA-and-Healthcare-Consent-Exemptions-and-Ri); [NatLawReview](https://natlawreview.com/article/opthamalogy-group-cannot-turn-blind-eye-tcpa-requirements)
- **AI voices are "artificial voice."** Outbound AI-voice calls therefore need the same consent as prerecorded calls. — [FCC](https://www.fcc.gov/document/fcc-makes-ai-generated-voices-robocalls-illegal); [Orrick](https://www.orrick.com/insights/2024/02/Did-the-FCC-Really-Ban-AI-Generated-Voice-Calls-No-But-Restrictions-Apply)
- **Model retention.** Anthropic's covered models require 30-day retention. OpenAI requires "Modified Retention". Both affect where transcripts may legally sit. — see section 6 sources.

### Inferences
The proposed PostgreSQL tables are listed below. Every table has a `tenant_id`, enforced with row-level security. Columns are `timestamptz`. PHI columns are encrypted.

**Channels and conversations**
- `conversations`: id, tenant_id, patient_id (nullable until verified), channel (voice/sms/web_chat), direction (inbound/outbound), external_ref (Twilio CallSid or SMS thread), from_number, to_number, language, started_at, ended_at, status, agent_version (prompt/model/version hash), llm_provider, llm_model, recording_consent (bool + timestamp), outcome (enum), primary_intent, containment (bool), handoff_id, cost_cents, duration_sec.
- `conversation_messages`: id, conversation_id, seq, role (patient/agent/staff/system/tool), content_text (encrypted), audio_uri (encrypted object store), asr_confidence, language, created_at, redacted_text (de-identified copy for analytics).
- `agent_tool_calls`: an append-only audit trail.
  - Columns: id, conversation_id, message_id, tool_name, args_json, result_json, status, error_code, latency_ms, idempotency_key (unique), affected_entity (type + id), created_at.
  - Purpose: it answers "who or what changed this appointment", together with `appointment_events` (actor_type = ai_agent|patient|staff, actor_id, conversation_id).
- `conversation_intents`: conversation_id, intent (book/reschedule/cancel/confirm/refill/billing/clinical_question/other), confidence, resolved (bool).
- `handoffs`: id, conversation_id, reason (enum: red_flag, identity_fail, patient_request, out_of_scope, tool_error, low_confidence), summary, target_queue/user, mode (warm_transfer/callback/task), requested_at, accepted_at, resolved_at.
- `identity_verifications`: conversation_id, method (caller_id_match/dob_name/sms_otp/portal_session), result, attempts, patient_id, created_at. OTP hashes go in a short-TTL table.

**Consent and communications**
- `communication_consents`: patient_id, phone or email, channel (sms/voice/email), purpose (healthcare_exempt/marketing/ai_voice_outbound), status (granted/revoked), method (web_form/verbal/keyword STOP/staff), source_conversation_id, evidence (text or recording ref), captured_at, revoked_at.
- `recording_consents`: per conversation. Some states require all-party consent.
- `outbound_messages`: patient_id, appointment_id, template_id, purpose, channel, scheduled_for, sent_at, delivery_status, response (C/R/STOP), consent_id_checked.
- `quiet_hours` and per-tenant sending windows.

**Scheduling core**
- `visit_types`: id, tenant, code, name, default_duration, modality (in-person/tele), new_vs_established, requires_referral, allowed_provider_roles, self_schedulable (bool), booking_horizon_min/max, prep_instructions, intake_form_id.
- `provider_visit_types`: provider-specific durations and eligibility.
- `scheduling_rules`: a rules engine, stored as JSON decision trees or conditions. Examples:
  - age range
  - insurance accepted
  - "new patients only Tue AM"
  - max per day
  - buffer minutes
  - symptom → visit_type mapping
- `provider_schedules` and `schedule_templates`, with recurrence and slot granularity.
- `schedule_exceptions` for PTO and blocks.
- `slots`: materialized or computed.
- `slot_holds`: id, slot_ref (provider_id + tstzrange), hold_owner (conversation_id), expires_at, status. Use an exclusion constraint with `btree_gist` on (provider_id, time range) WHERE active.
- `appointments`: includes booked_via (agent/web/staff/phone), conversation_id, idempotency_key, confirmation_status, no_show_risk_score, risk_model_version, overbook_flag.
- `appointment_events`: an append-only status history.

**Patient preferences**
- `patient_preferences`: preferred_language, preferred_channel, preferred_days/times (JSON), preferred_provider_id, preferred_location_id, accessibility_needs, interpreter_needed, contact_window, reminder_lead_time_preference.

**Waitlist**
- `waitlist_entries`: patient_id, visit_type, provider (any/specific), location, earliest/latest date, time_windows, priority, status, created_at.
- `waitlist_offers`: entry_id, slot, channel, sent_at, expires_at, response, booked_appointment_id. Fill rate is the core KPI here, per the Luma figures.

**Machine learning and QA**
- `no_show_predictions`: appointment_id, model_version, score, top_features JSON, computed_at, action_taken (extra reminder/call/overbook).
- `conversation_evaluations`: conversation_id, evaluator (human/LLM-judge), rubric_version, scores JSON (accuracy, policy adherence, empathy, identity check done, correct visit type, hallucination flag), notes, reviewed_by.
- `agent_versions`: prompt, model and tool schema version, for A/B tests and rollbacks.

**Intake**
- `intake_forms` / `form_templates` / `form_responses`.
- `insurance_cards`: images, OCR fields (payer, member_id, group, rx_bin/pcn), confidence, verified_by.
- `eligibility_checks`: 270/271 requests and responses.

### Gaps
- No vendor-published schemas exist to validate this design against.
- State-by-state call-recording consent rules (all-party states) were not researched here.

## 4. Scheduling intelligence (no-show prediction, overbooking, waitlist auto-fill, reminder timing, triage-to-visit-type, provider matching, rules engines)

### Takeaway
ML no-show models routinely reach an AUC of about 0.75-0.95. The strongest predictors are:
- the patient's prior no-show history
- lead time
- age and demographics

The best randomized evidence supports using model scores to target extra reminders, especially live or automated calls to high-risk patients. Evidence for predictive overbooking is thin. Waitlist auto-fill shows consistent vendor-reported fill rates of 40-50% of offers.

### Cited Findings
**Prediction models**
- JMIR Med Inform 2024: 1,080,566 New Zealand outpatient visits.
  - XGBoost reached AUC 0.92, sensitivity 0.83 and specificity 0.85.
  - Key predictors were prior no-show history, age, ethnicity and lead time.
  - The authors framed the work around health equity.
  — [JMIR Med Inform 2024;12:e48273](https://medinform.jmir.org/2024/1/e48273/PDF)
- Frontiers in AI 2025 (pediatric imaging): XGBoost reached AUC 0.96 and F1 0.62. — [Frontiers](https://www.frontiersin.org/articles/10.3389/frai.2025.1652397)
- A 2025 review of 52 publications found that the best models reach AUC 0.75-0.95. — [Khalifa Univ. review](https://khazna.ku.ac.ae/en/publications/predicting-patient-no-shows-using-machine-learning-a-comprehensiv/)

**Interventions targeted by predicted risk**
- Phone calls (older evidence, 2016): an RCT at MGH primary care (n=2,247 high-risk patients, >15% risk) found that a coordinator's call 7 days ahead cut no-shows by 22% relative to control. — [JGIM 2016](https://link.springer.com/article/10.1007/s11606-016-3813-0)
- Text messages (2022): a KP Washington pragmatic RCT found that a second text for high-risk visits gave RR 0.89 (11% fewer no-shows). — [Perm J / PubMed](https://pubmed.ncbi.nlm.nih.gov/35609163/)
- Live calls in a safety-net clinic (2023): adding model-driven live reminder calls to automated reminders cut no-shows, from about 36% to 33%, with a larger effect for Black patients. — [JGIM 2023](https://link.springer.com/article/10.1007/s11606-023-08209-0)
- Systematic review:
  - Predictive model-based phone reminders: moderate certainty (3 RCTs, median RR 0.61).
  - Model-targeted text reminders: high certainty.
  - Predictive overbooking: uncertain effect.
  — [Rapid systematic review](https://www.researchgate.net/publication/366213376_Predictive_model-based_interventions_to_reduce_outpatient_no-shows_a_rapid_systematic_review)
- Predictive overbooking at a VA endoscopy clinic was prospectively validated over 17 randomly chosen weeks. It was not an RCT. — [ResearchGate](https://www.researchgate.net/publication/304910792_Preventing_Endoscopy_Clinic_No-Shows_Prospective_Validation_of_a_Predictive_Overbooking_Model) (older)
- Adding an automated call to an SMS reminder reduced no-shows from 11.3% to 9.6% across more than 244,000 high-risk patients. This is NEJM Catalyst 2025 as reported in a secondary summary, so verify against the original. — [aihealthcare360](https://aihealthcare360.org/operations/ai-voice-agents-no-show-reduction/)

**Waitlist auto-fill and triage**
- Waitlist auto-fill: 42-48% of offers filled, and thousands of slots refilled each year (vendor). — [Luma](https://www.lumahealth.io/blog/resource_category/case-studies/)
- Triage and navigation tools such as Clearstep route symptoms to the right care setting. — [Clearstep](https://www.clearstep.health/)

### Inferences
**No-show model features**
- Prior no-shows and cancellations
- Lead time
- Visit type and new-vs-established status
- Day of week and hour
- Weather and season
- Age
- Insurance type
- Distance or travel time
- Confirmation response to the reminder
- Booking channel
- Number of reschedules

**Fairness.** Excluding or auditing race and ethnicity matters. The JMIR study framed its work around equity, and the 2023 study showed differential effects. Use scores to add outreach, not to deny or overbook vulnerable patients.

**Phased build**
1. Rules-based reminders at 72h (confirm) and 24h (SMS), plus a call for high-risk patients.
2. Gradient-boosted risk model per tenant, or pooled with tenant features.
3. Risk-targeted outreach and conservative overbooking caps per provider.
4. Waitlist auto-offer on cancel, using parallel or sequential offers with expiry and first-confirm-wins (the slot-hold table).

**Triage to visit type.** Use a deterministic decision tree stored in `scheduling_rules`: reason for visit, then visit type and duration, then eligible providers. The LLM only classifies the patient's free text into one of the tree's reasons and asks the tree's follow-up questions. This keeps booking auditable.

### Gaps
- No published evidence was found on optimizing reminder timing beyond "1 vs 2 reminders" and "7-day call".
- No MGMA 2025 no-show benchmark was retrieved.

## 5. Patient intake automation (digital forms, insurance card OCR, LLM pre-visit questionnaires)

### Takeaway
Intake is part of the scope of leading agents: Assort lists intake, forms and referrals. However, I did not retrieve primary 2025-2026 sources with measured results for insurance-card OCR or LLM-generated questionnaires.

### Cited Findings
- Assort's agents span intake, referrals and forms in addition to scheduling. — [Assort](https://www.assorthealth.com/blog/ai-voice-agent-in-healthcare)
- Luma markets intake and FHIR-based integration. — [CASRAI guide](https://casrai.org/guides/luma-health)
- Epic Emmie generates visit reminders from documentation and explains results in plain language. — [Epic](https://www.epic.com/epic/post/real-results-right-now-how-epic-ai-is-reducing-costs-improving-care-and-helping-patients/)

### Inferences
- After booking, send an SMS link to the intake form tied to the visit type (`visit_types.intake_form_id`).
- Capture the insurance card photo and extract fields with an LLM vision model under a BAA. OpenAI's images endpoints and Anthropic's Messages API are both listed as covered.
- Store OCR confidence and require staff or patient confirmation.
- Run a real-time eligibility check (X12 270/271) through a clearinghouse.
- LLM pre-visit questionnaires should be drafted from approved templates and reviewed by clinicians, not generated freely for each patient.

### Gaps
- No accuracy figures were found for insurance-card OCR.
- No studies were found on LLM-generated intake questionnaires.
- Phreesia's 2025 AI features were not retrieved.

## 6. HIPAA and regulation (BAAs with LLM providers, zero retention, de-identification, PHI logging, FCC AI-voice ruling)

### Takeaway
OpenAI, Anthropic, Microsoft Foundry/Azure and the telephony vendors all offer BAAs, but coverage is per product. Retention terms differ:
- **OpenAI** API PHI use requires a BAA plus "Modified Retention". Realtime and audio endpoints are covered.
- **Anthropic** covered models require 30-day retention and are not available under ZDR unless Anthropic authorizes it. Batch, Files, Code Execution, Web Fetch and MCP connectors are excluded.

Under the FCC's Feb 2024 ruling, outbound AI-voice calls count as "artificial voice" under the TCPA.

### Cited Findings
**OpenAI**
- API use with PHI requires a BAA. The organization "must also be provisioned with Modified Retention". The covered endpoints include Realtime (`/v1/realtime`, `/v1/live/sessions`), audio, responses, chat, embeddings, files and batches. — [OpenAI Help](https://help.openai.com/en/articles/20001069-hipaa-eligible-products-and-functionality); [OpenAI HIPAA guide](https://cdn.openai.com/osa/hipaa-guide.pdf); [endpoint list](https://cdn.openai.com/osa/hipaa-endpoints.pdf)
- An older 2024 addendum tied PHI to Zero Data Retention. — [OpenAI healthcare addendum](https://cdn.openai.com/osa/healthcare-addendum.pdf) (older; the current wording is "Modified Retention")
- The API BAA is reportedly requested via baa@openai.com. — [Paubox toolkit](https://www.paubox.com/hubfs/gated-assets/ai-healthcare-toolkit/ai-healthcare-hipaa-toolkit.pdf?hsLang=en) (secondary)

**Anthropic**
- The BAA covers the first-party Messages API: prompt caching, structured outputs, memory, web search, tools, plus Token Counting, Models and the Compliance API. It also covers Claude in Microsoft Foundry and Enterprise. It applies only to the organization that accepted it. — [Anthropic Privacy Center](https://privacy.claude.com/en/articles/8114513-will-anthropic-sign-a-business-associate-agreement-baa-and-if-so-for-which-products)
- Covered models "require 30-day data retention and aren't available with ZDR enabled" unless authorized. — [Anthropic Privacy Center](https://privacy.claude.com/en/articles/8114513-will-anthropic-sign-a-business-associate-agreement-baa-and-if-so-for-which-products)
- Excluded: the Batch, Files, Skills, Code Execution and Web Fetch APIs, and MCP connectors and connectors to third parties. — [Anthropic Privacy Center](https://privacy.claude.com/en/articles/8114513-will-anthropic-sign-a-business-associate-agreement-baa-and-if-so-for-which-products)

**Microsoft**
- Microsoft answers BAA questions for Azure/Foundry models through Microsoft's enterprise HIPAA BAA. — [Microsoft Q&A](https://learn.microsoft.com/en-us/answers/questions/5824024/baa-for-azure-foundry-models)

**Twilio and voice platforms**
- Twilio's BAA covers only HIPAA-eligible products. — [Twilio changelog](https://www.twilio.com/en-us/changelog/conversational-intelligence-voice-rtt-video-hipaa-eligible0)
- Retell offers a self-serve BAA. — [Retell](https://www.retellai.com/blog/do-retell-ais-voice-agents-have-hipaa-compliance-and-baas)

**FCC ruling on AI voices**
- The FCC Declaratory Ruling (FCC 24-17) was adopted Feb 2, 2024 and released Feb 8, 2024. It holds that the TCPA's "artificial or prerecorded voice" includes AI-generated voices, so those calls need prior express consent, or prior express written consent for telemarketing. — [FCC 24-17](https://docs.fcc.gov/public/attachments/FCC-24-17A4.pdf); [FCC news](https://www.fcc.gov/document/fcc-makes-ai-generated-voices-robocalls-illegal)
- The ruling did not ban AI voice. It applied the existing consent rules, and how consent can be obtained through AI is left open. — [Orrick](https://www.orrick.com/insights/2024/02/Did-the-FCC-Really-Ban-AI-Generated-Voice-Calls-No-But-Restrictions-Apply); [Mayer Brown](https://www.mayerbrown.com/en/insights/publications/2024/02/fcc-declares-authority-and-intent-to-regulate-ai-generated-calls-under-the-tcpa)

**Effect of the 2025 Supreme Court decision**
- The June 2025 *McLaughlin Chiropractic v. McKesson* decision means district courts are no longer bound to defer to FCC TCPA interpretations. This adds uncertainty for healthcare texting. — [Fenwick](https://www.fenwick.com/insights/publications/supreme-courts-mclaughlin-decision-creates-new-uncertainty-for-healthcare-text-message-compliance)

### Inferences
**Inbound calls** placed by the patient are generally outside the TCPA's restrictions on outbound calls. Outbound AI-voice reminders or waitlist offers need:
- documented consent per number, in `communication_consents`
- purpose limited to the healthcare exemption categories
- an immediate opt-out path
- AI disclosure and identification at the start of the call

**Logging.**
- Keep PHI in encrypted transcript tables and the object store.
- Application logs and observability tools should hold only IDs and redacted text, unless the vendor has a BAA.
- Keep a de-identified copy (`redacted_text`) for analytics and LLM-judge evaluations, unless the evaluator model is BAA-covered.

**Provider choice.**
- With OpenAI, use Realtime under a BAA with Modified Retention.
- With Claude, use the first-party Messages API or Foundry, accepting 30-day retention. Avoid MCP connectors, Batch and Files for PHI.
- Expose the scheduling API as a tool through the agent's own process, not through vendor-hosted connectors. Anthropic excludes MCP connectors from its BAA.

### Gaps
- Current AWS Bedrock and Google Vertex BAA terms for Claude and Gemini models were not retrieved here. Both clouds list Bedrock and Vertex AI as HIPAA-eligible in general, but this was not verified in this session.
- HHS guidance specific to LLMs (de-identification under Safe Harbor vs Expert Determination for transcripts) was not retrieved.
- Whether the FCC extended the Apr 2026 revocation waiver, or adopted the Sep 2026 proposals, is unverified.
