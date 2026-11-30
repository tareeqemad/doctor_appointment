# Staff Roles, Daily Workflows, Work Queues and Human-in-the-Loop for an AI Booking Agent (US multi-provider outpatient clinics)

Scope note: the research ran in about 18 tool calls. Sources are vendor help docs (athenahealth, OpenEMR), AMA STEPS Forward / AMA articles, Epic's own case study, institutional Epic tip sheets, AI vendor pages (Assort, Zocdoc, Hello Patient, Commure) and job postings. The HHS minimum-necessary page and eCFR returned 403 or redirected, so the HIPAA regulatory text was **not fetched** in this session (see Gaps in section 4). Vendor numbers are self-reported unless noted otherwise.

---

## 1. Typical roles and responsibilities across the visit lifecycle

### Takeaway
In team-based outpatient care, MAs and nurses own pre-visit planning, rooming (history, record updates, care gaps) and discharge education. The provider does only the clinical decisions, orders and note sign-off. Front desk, referral/prior-auth and billing staff handle access, insurance and revenue tasks around the visit. Real clinics blur these lines: referral coordinators back up the front desk, and pools are worked by front desk, nurses and MAs together.

### Cited Findings
- **Pre-visit planning (2-3 days before)** is done by "a designated nurse, MA, or other team member". It covers reviewing prior notes, confirming follow-up results are ready, using a registry or visit-prep checklist to flag care gaps, finding missing outside records (ED, discharge or operative notes), sending reminders with the check-in time and a pre-visit questionnaire, and ordering pre-visit labs at the end of the prior visit — [AMA: What a patient visit looks like under a team-based model](https://www.ama-assn.org/practice-management/scope-practice/what-patient-visit-looks-under-team-based-model-health-care)
- **Daily huddle:** at the start of the day the team reviews the schedule together — [AMA team-based visit](https://www.ama-assn.org/practice-management/scope-practice/what-patient-visit-looks-under-team-based-model-health-care)
- **Rooming (nurse/MA):** updates the record, closes care gaps and takes the initial history, ideally from an expanded rooming protocol or checklist. **Provider:** does the clinical portion and decides which chronic meds to refill, change or stop, then reviews and signs notes. **Documentation:** a nurse, MA, documentation specialist or clerical assistant may stay in the room to document. **Discharge:** a nurse or MA reinforces the care plan, educates the patient and schedules the next visit plus pre-visit labs using the visit planner — [AMA team-based visit](https://www.ama-assn.org/practice-management/scope-practice/what-patient-visit-looks-under-team-based-model-health-care)
- The AMA STEPS Forward toolkit "Advanced Rooming and Discharge" gives a 4-step method. Step one is documenting the tasks nurses and MAs already do. Rooming checklists vary by specialty and are refined from team feedback. Rooming staff review allergies and update new concerns. At discharge, staff can print a medication list with the changes highlighted — [AMA: 4-step path to team-based rooming](https://www.ama-assn.org/practice-management/physician-health/4-step-path-team-based-rooming-saves-physicians-time); [AMA: Expanded rooming, discharge protocols](https://www.ama-assn.org/practice-management/scope-practice/expanded-rooming-discharge-protocols-lessen-doctors-burdens)
- **Staffing ratio example:** a Wisconsin clinic model moved from 2 MAs per physician to 3 MAs per 2 physicians so MAs could take on expanded rooming and discharge roles — [AMA: Expanded rooming](https://www.ama-assn.org/practice-management/scope-practice/expanded-rooming-discharge-protocols-lessen-doctors-burdens)
- A 2023 study found Enhanced Rooming and Visit Assistance (expanded MA roles) were sustained for more than a year. MAs and providers were satisfied and patients accepted the expanded roles — [Univ. of Minnesota Experts: Team-based care, expanded MA role](https://experts.umn.edu/en/publications/team-based-care-an-expanded-medical-assistant-roleenhanced-roomin/)
- **Referral / prior-auth coordinator:** verifies eligibility and benefits and determines referral or prior-auth requirements for the plan and service. Handles "all aspects of the prior authorization process", gathers clinical documentation and contacts payers and patients. Acts as first contact for referring offices and new patients. Often **backs up the front desk** with check-in and check-out. EHR, ICD-10 and CPT knowledge are common requirements — [Workable: Referral & Authorization Coordinator, Cardiology](https://jobs.workable.com/jobs/4efd05d8-4d25-41b7-9df6-e81061f22c6a.md); [Eisenhower Health: Referral Coordinator, Neurosurgery](https://careers.eisenhowerhealth.org/jobs/referral-coordinator-neurosurgery-specialist-clinic); [Paylocity: Referral Coordinator/Prior Authorizations](https://recruiting.paylocity.com/Recruiting/Jobs/Details/3868978)
- **Pools worked by role:** Epic In Basket pools are "defined groups of practice staff who receive and process specific messages and tasks". Front desk, nursing and sometimes MAs usually work them. **Practice managers** are responsible for making sure pools are assigned and working — [Mass General Brigham (Partners) eCare tip](https://eristest2-6.partners.org/?p=12000)
- **Phone/administrative work** (phone messages, admin documents, appointment requests from the portal) is its own Clinical Inbox category in athenaOne, separate from clinical result review and orders/Rx/auth — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)

### Inferences
- Lifecycle-to-role map for our data model:
  - **Pre-visit** (scheduler/front desk: booking, reminders, intake forms; referral/auth coordinator: eligibility and auth; MA/nurse: chart prep and care gaps)
  - **Check-in** (front desk: identity, demographics, insurance card, copay, consents)
  - **Rooming** (MA: vitals, med/allergy reconciliation, history)
  - **Visit** (provider, optional scribe)
  - **Checkout** (front desk or MA: follow-up booking, orders, referrals out, collect balance)
  - **Post-visit** (biller/coder: charge capture, claims, denials; nurse: results callbacks, refills; referral coordinator: outgoing referrals)
- The draft `organization_user.role` enum (admin/front_desk/provider/biller) is too coarse. Add at least `scheduler` (call center), `medical_assistant`, `nurse` (triage), `practice_manager`, `referral_coordinator` and `scribe`. Model roles as **many-to-many** (user ↔ role, scoped per location), because staff routinely cover two roles, e.g. referral coordinator plus front-desk backup.
- Consider permission bundles (role = named set of permissions) rather than hard-coded role checks. Clinics will want "front desk + referrals" hybrids.

### Gaps
- I found no MGMA source with standard job descriptions or staffing ratios per FTE provider in this pass. The MGMA search returned only job postings.
- I did not find biller/coder daily workflow detail (charge review, claim scrubbing, denial worklists) from a primary vendor doc. athenahealth has a "Claim Worklists" feature ([link](https://help.athenahealth.com/Ohelp/Content/Features/Claim_Worklists_Feature_A.htm)), but it was not fetched.
- Practice/office manager daily duties were not sourced beyond pool oversight.

---

## 2. Patient flow inside the clinic and flow boards

### Takeaway
Flow boards are a day view of appointments, driven by **appointment status changes**. Each status has a configured color, and the board shows a timestamp per transition so it can compute time-in-status and total time since arrival. These timestamps feed wait-time reports. Status can be changed from the board, the calendar or the chart, and all of these feed the same record.

### Cited Findings
- The OpenEMR Patient Flow Board is a digital dashboard of all appointments for the day, opened from the main "Flow" menu. Filters include visit category, status, facility, provider, date range and patient search. Columns include **total time since arrival** and **check-out time** — [OpenEMR wiki: Patient Flow Board](https://www.open-emr.org/wiki/index.php/Patient_Flow_Board); [OpenEMR wiki: FlowboardV7](https://www.open-emr.org/wiki/index.php/FlowboardV7)
- Status can be changed on the board ("Click on Appt Status"), from the calendar or from the chart. A calendar status change updates the board automatically — [OpenEMR Patient Flow Board](https://www.open-emr.org/wiki/index.php/Patient_Flow_Board)
- Status colors are configured in the appointment-status list ("The 'Color' entry will allow you to select the display color of that status line on the Patient Flow Board screen"). Statuses are a configurable list — [OpenEMR: AppointmentStatuses v7](https://www.open-emr.org/wiki/index.php/AppointmentStatuses-v7); [OpenEMR Patient Flow Board](https://www.open-emr.org/wiki/index.php/Patient_Flow_Board)
- A refresh interval global controls refresh, with 0 meaning manual refresh. **Kiosk mode** shows the board full screen on a wall monitor — [OpenEMR Patient Flow Board](https://www.open-emr.org/wiki/index.php/Patient_Flow_Board)
- Status and time changes are **stored** and can be retrieved in the Patient Flow Board report (Reports > Visits). In that report the status option shows only the final status — [OpenEMR Patient Flow Board](https://www.open-emr.org/wiki/index.php/Patient_Flow_Board)
- athenaOne has a "Patient in Office" inbox category and "Encounters" for checked-in patients. Color bars show handoff state: **orange = "Ready for staff", green = "Ready for provider"** — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)
- Other vendors have equivalents: the NextGen "Patient Tracker" ([NextGen community](https://www.community.nextgen.com/mtknowledge/articles/Knowledge/Patient-Tracker)) and an outpatient whiteboard at Vanderbilt ([Vanderbilt outpatient whiteboard](https://my.vanderbilt.edu/stuartweinberg/outpatient-whiteboard/)). These pages were not fetched.

### Inferences
- Do not rely only on `appointments.status` plus `queue_stage`. Add an **`appointment_status_events`** table (appointment_id, from_status, to_status, changed_by_user_id or agent, changed_at, location_id, room_id nullable). Wait times and cycle times are derived from it. OpenEMR's report showing only the final status is a known limitation to avoid.
- A typical status set: scheduled → confirmed → arrived/checked-in → in-room (roomed) → ready-for-provider → with-provider → ready-for-checkout (ready-for-staff) → checked-out. Exceptions: no-show, cancelled (patient/clinic/agent), left-without-being-seen, rescheduled. Keep statuses **per-organization configurable** with color, a `is_terminal` flag and a `counts_as_wait` flag, which matches the OpenEMR approach.
- Flow-board screen: filter by location/provider/status, columns for time-in-current-status and total time, color by status, a kiosk/TV mode that shows minimum PHI (initials or first name only), and auto-refresh by websocket (Laravel Reverb) rather than polling.
- Add an optional `room` entity (location_id, name) and `appointments.room_id`, because MA rooming is a key flow-board signal.

### Gaps
- I did not fetch Epic Cadence/Prelude or eClinicalWorks tracking-board documentation. Epic's docs sit behind UserWeb and eCW has no public manual. I found no public source on their status color sets.
- I found no benchmark data for target door-to-room or room-to-provider times in this pass.

---

## 3. Task/work-queue models in EHR/PM systems

### Takeaway
All major systems route work as **typed tasks** (results, documents, phone messages, appointment requests, Rx/orders/auths, patient cases). Each task is assigned to an **individual or a role/pool**, sorted by urgency, and moved through statuses until closed. Pools with a "take" or claim action, routing rules by status and type, and urgent flags are the common pattern. Moving patient messages to nurse/MA pools measurably cuts provider load.

### Cited Findings
- **athenaOne Clinical Inbox categories:** Admin/Phone Messages, Appointment Requests (often from the portal), Encounters, Lab/Imaging (abnormal results get a red badge), Need Followup, Orders/Rxs/Auths (including prior auth), Patient Cases, Patient in Office, Urgent Tasks, Unknown Documents, and an Unconfigured User catch-all row — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)
- **athenaOne assignment:** documents are assigned to individual users. Each user's inbox can be configured to **follow** other users or practice roles. Tasks assigned to inactive users or users without inbox access move to the "Unconfigured User" row, so orphaned work stays visible ("moved into the row once an hour, but only moved out once a day") — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm); [athenahealth: Tasks Assigned to Unconfigured User](https://help.athenahealth.com/Ohelp/Content/Features/C_Clinical_Inbox_Unconfigured_Users_A.htm)
- **Practice roles** receive alerts when tasks are assigned to the role. A non-person provider can be tied to a role instead of a username — [athenahealth: Practice Roles](https://help.athenahealth.com/Ohelp/Content/C_Practice_Roles_PH.htm); [athenahealth: Assign Encounters to Practice Roles](https://help.athenahealth.com/Ohelp/Content/Features/C_Assign_Encounters_to_Practice_Roles_A.htm)
- **Routing rules:** processed documents go to the ordering or entered provider in REVIEW status by default. "Task Assignment Overrides" route by document status (REVIEW is most common) and an optional action to a user or role. A task marked CLOSED leaves the work queue — [athenahealth: Default Routing](https://help.athenahealth.com/Ohelp/Content/Features/C_Default_Routing_of_Clinical_Inbox_Document_Tasks_A.htm); [athenahealth: Task Assignment Overrides](https://help.athenahealth.com/Ohelp/Content/C_Task_Assignment_Overrides_PH.htm)
- **Statuses** named in athena docs include NOTIFY, REVIEW, SUBMIT, FOLLOWUP, PERFORM and CLOSED. **Urgency:** "This task is urgent" checkbox or a STAT order; urgent tasks sort to the top with an orange bar; results sort by criticality (critical > abnormal > unknown > other > normal). **Time:** Created, Last Updated and "Time In Inbox" fields, but no explicit due-date field; auto-close rules exist (e.g. orders after 180 days or 1 year) — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)
- **Bulk and quick actions:** reassign, add note, close and schedule; bulk close/delete/reassign (orders excluded). Delegated Orders require a sign-off role — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)
- **athena audit:** a Clinical Inbox Audit report exists — [athenahealth: Clinical Inbox Audit Report](https://help.athenahealth.com/Ohelp/Content/Reports/C_Clinical_Inbox_Audit_Report_A.htm) (not fetched; existence only)
- **Epic In Basket pools:** a message sent to a pool is visible to all members and any member can act on it. It suits "a shared message that needs action from one person in the group" — [Univ. of Iowa Epic support](https://epicsupport.sites.uiowa.edu/node/1801). Staff take ownership with a **"Take"** button — [UVM Health tip sheet](https://www.uvmhealth.org/document/5878). Pool names are often prefixed "P" + department, and users with the right security manage membership — [Partners eCare tip](https://eristest2-6.partners.org/?p=12000)
- **Epic outcome:** UNC Health routed all patient messages to pools of nurses and MAs, which cut message volume to providers by **25%**. The pools also handle replies to providers' follow-up messages — [Epic: Teams Tackle Patient Messages Together](https://epic.com/epic/post/teams-tackle-patient-messages-together-saving-time-for-providers)
- **eClinicalWorks "jellybeans":** counters across the top of the screen that route and label notes, labs, messages, telephone encounters and referrals per user. Users say they make referrals and telephone encounters easy to see. Refill calls require a "telephone encounter" first, and users call this clunky. Referrals carry a "pending" status for outgoing referrals awaiting response — [Capterra eCW reviews](https://www.capterra.com/p/120360/eClinicalWorks/reviews/); [G2 eCW reviews](https://g2.com/products/eclinicalworks/reviews?page=10); [eClinicalWorks: Better Referral Management](https://www.eclinicalworks.com/?p=14599). These are user reviews, not official docs.

### Inferences
- Recommended generic **`tasks`** table (one queue engine for all work, including agent handoffs):
  - `id, organization_id, location_id, type` (enum/config: agent_handoff, callback, appointment_request, approval_booking, refill_request, result_review, referral_in, referral_out, prior_auth, insurance_verification, patient_message, waitlist_offer, billing_question, no_show_followup, records_request)
  - `patient_id` nullable, `appointment_id` nullable, `source_type/source_id` (polymorphic: agent_conversation, patient_message, waitlist_entry…)
  - `assignee_user_id` nullable, `assignee_role` / `queue_id` (pool) — one of these, like Epic pools and athena roles
  - `status` (open, claimed/in_progress, waiting_on_patient, waiting_on_payer, done, cancelled), `priority` (stat/urgent/routine), `due_at`, `sla_policy_id`
  - `claimed_by, claimed_at, completed_by, completed_at, resolution_code`, `created_by_type` (user|agent|system)
  - plus `task_events` (audit trail of assign, reassign, comment, status changes)
- Add an explicit `due_at` field with SLA-driven escalation (e.g. an urgent callback not claimed in 15 minutes notifies the practice manager). athena has no visible due date, only time-in-inbox, which makes SLA management hard.
- Add an "orphaned tasks" view (assignee inactive or lacking permission), copying athena's Unconfigured User row, so work never disappears when staff leave.
- Queues are role/location scoped: "Front Desk – Location A", "Triage Nurse", "Referrals", "Billing", "Provider X personal". Users can follow other users' or providers' queues for coverage, as in athena's follow feature.
- `agent_handoffs` becomes either a specialization of `tasks` or a 1:1 child of it, so handoffs show in the same work-queue UI with the same claim and SLA semantics.

### Gaps
- I found no public eClinicalWorks or Epic documentation describing due-date or SLA escalation semantics.
- I did not verify whether Epic pools support automatic round-robin assignment. Sources describe only shared visibility plus manual "Take".

---

## 4. RBAC in clinics: minimum necessary, break-the-glass, care-team access, delegation

### Takeaway
HIPAA requires that workforce access to PHI be limited by role ("reasonable steps" so that PHI is accessed only when and by whom needed). It does not mandate a specific technical model, and the AMA says universal break-the-glass is not required. Emergency access must exist, be logged and be reviewed. Delegation (MAs pending orders for provider sign-off) is a standard EHR pattern.

### Cited Findings
- AMA: the Privacy Rule "does not specifically require" universal extra restrictions (e.g. break-the-glass) on records of employees or their families. HIPAA *does* require organizations to take "reasonable steps to ensure patient information is only accessed when, and by whom, it is necessary to provide care or services". Break-the-glass can be useful for sensitive information accessed in particular settings, such as an external ED — [AMA: Are "Break-the-Glass" functions required?](https://www.ama-assn.org/practice-management/digital-health/are-break-glass-functions-required-employee-ehr-access); [AMA regulatory myths PDF](https://ama-assn.org/system/files/regulatory-regulatory-myths-break-glass-ehr.pdf)
- Yale's break-glass procedure: break-glass "is intended to specifically cover emergency cases and should not be used as a replacement for a helpdesk"; each use of an emergency account should be reviewed; alerting is "highly desirable" but not required — [Yale HIPAA: Break Glass Procedure](https://hipaa.yale.edu/security/break-glass-procedure-granting-emergency-access-critical-ephi-systems)
- Vendor summary: HIPAA requires covered entities to have emergency ePHI access mechanisms. Each invocation should be logged and available for audit. Immediate review of every instance is often infeasible — [Forcepoint: Break-glass emergency access protocols](https://forcepoint.com/blog/insights/break-glass-emergency-access-protocols) (vendor blog; secondary)
- **Delegation and sign-off:** athenaOne has "Delegated Orders", which require a sign-off role, and an "Order Sign-Off" workflow, so staff can enter orders that a provider signs — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)
- **Care team proxy:** Epic pools let nurses and MAs answer patient messages on the provider's behalf, including replies to the provider's own follow-ups — [Epic: Teams Tackle Patient Messages Together](https://epic.com/epic/post/teams-tackle-patient-messages-together-saving-time-for-providers)
- **Department scoping:** athenaOne supports "Department Login Permissions" that limit which departments a user sees in the inbox grid — [athenahealth: Clinical Inbox](https://help.athenahealth.com/Ohelp/Content/C_Clinical_Inbox_PH.htm)

### Inferences
- **Permission model:** organization → location scoping. Each membership has a role or roles, each role is a set of permissions, and each permission belongs to a category of PHI. Suggested defaults:
  - front_desk/scheduler: demographics, insurance, appointments, messages (non-clinical), agent transcripts for scheduling; **no** clinical notes or results
  - MA: front-desk permissions + vitals/rooming, med/allergy lists, pend orders/refills for sign-off, nurse-pool tasks
  - nurse: MA permissions + triage protocols, results callbacks, clinical messages
  - provider: full clinical access for the organization's patients, plus sign-off authority; optional setting "own patients + care-team patients only"
  - biller: demographics, insurance, encounters/charges, diagnosis/procedure codes; no free-text clinical notes beyond what billing requires
  - referral_coordinator: insurance, referrals, the clinical docs attached to an auth
  - practice_manager/admin: user and role management, reports, queues config; PHI access only as configured; audit-log viewer
  - **ai_agent** (service principal, not a user): book/reschedule/cancel within rules, read the minimal demographics needed to verify identity, write tasks/handoffs; **no** clinical record read
- **Break-the-glass:** if "own patients only" or sensitive-chart flags are enabled, offer a break-glass flow that requires a reason, grants time-limited access, writes an audit log entry and creates a review task for the practice manager or privacy officer.
- **Delegation:** a `signoff_required` / `pended_by` / `signed_by` pattern on orders, refills and outgoing messages. Supervising-provider co-sign for NP/PA or residents should be a per-organization configuration.
- Log **every PHI read** by users and the agent (`access_logs`), because the minimum-necessary posture and break-glass review both depend on it.

### Gaps
- **HHS minimum-necessary guidance and 45 CFR 164.514(d) were not retrievable** (HHS returned 403; eCFR redirected to a bot check). The regulatory specifics are therefore unverified here and must be confirmed against [HHS Minimum Necessary guidance](https://www.hhs.gov/hipaa/for-professionals/privacy/guidance/minimum-necessary-requirement/index.html). From prior knowledge, which was not verified this session: the rule requires covered entities to identify the classes of workforce that need access and the categories of PHI each needs, and it does not apply to disclosures to a provider for treatment.
- I found no source on state-specific NP/PA supervision or co-signature rules. These vary by state and need legal input.
- I found no source on scribe access permissions.

---

## 5. Human-in-the-loop with AI front-desk agents

### Takeaway
Vendors converge on one pattern. The agent completes routine scheduling end-to-end and writes back to the EHR/PM. **Red-flag symptoms, clinical questions, distress or behavioral-health crisis, explicit requests for a human, repeated identity or recognition failure, insurance or payment edge cases and complex non-standard requests** escalate. Urgent calls get a warm transfer with a context summary; on-call routing applies after hours. Everything else becomes a structured task in a prioritized callback queue. Explicit 911 scripting is rarely documented publicly. Independent evidence on containment and safety is thin.

### Cited Findings
- **Assort Health:** claims AI handles about 90% of inbound calls, with "seamless handoffs to human staff for the remaining 10%" (company-reported) — [LiveKit: Assort Health case](https://livekit.com/customers/assort-health)
- **Assort escalation rules:** "Emergencies and crisis situations must route to staff with full context." "Keep red-flag symptoms and acute behavioral health crises out of automation." Red-flag details mentioned mid-conversation must escalate. Example: a knee-pain scheduling call where the caller mentions new chest symptoms is treated as "an escalation trigger rather than a standard scheduling path" — [Assort: Automate Patient Phone Calls](https://www.assorthealth.com/blog/automate-patient-phone-calls)
- **Assort warm-handoff payload:** "patient identity, complaint details, insurance verification status, triage notes, and emotion signals". Assort "queues EHR tasks 24/7". It says routine calls "shouldn't turn into messages that staff rework later". Recommended metrics to track are escalation rate, error rate and containment. Rollout guidance is to expand only after the first workflow holds its baseline numbers — [Assort blog](https://www.assorthealth.com/blog/automate-patient-phone-calls)
- **Assort triage routing:** classifies intent and urgency in real time with per-practice, specialty-specific thresholds. It routes to scheduling, a clinical team, urgent care or a **prioritized callback queue** that keeps context. After hours, urgent calls go to **on-call providers** through on-call integrations. Clinical follow-up creates EHR-native tasks. The page does **not** mention 911 or named triage protocols — [Assort: Intelligent Triage & Routing](https://www.assorthealth.com/patient-triage)
- **Assort CEO:** 30% of patients ask for a human immediately when told the call is AI-handled (executive remark) — [Becker's Hospital Review](https://www.beckershospitalreview.com/strategy/how-agentic-ai-is-ending-hold-music-and-reinventing-patient-access)
- **Zocdoc Zo:** designed to "autonomously handle calls and escalate only the most complex cases that require staff support". It schedules new and existing patients into the EHR/PMS "using your practice's rules". Examples of escalation are a double-charge refund request and a medication-safety question (ibuprofen with a new prescription). I found no public emergency/911 policy — [Zocdoc: Announcing Zo](https://www.zocdoc.com/resources/blog/article/announcing-zo-an-ai-phone-assistant/); [Zocdoc techblog: What Zo taught us](https://www.zocdoc.com/techblog/what-zo-taught-us-about-operationalizing-genai-at-zocdoc/); [Zocdoc: Getting started with Zo](https://www.zocdoc.com/provider-help/en/articles/14808207-getting-started-with-zo)
- **Hello Patient:** its assistant "Mia" works from the practice's approved protocols, knowledge base and **escalation rules**, logs every interaction for review and sends questions that need clinical judgment to the right staff member. The practice decides which calls the AI handles and which go to staff — [Hello Patient FAQ](https://www.hellopatient.com/faq); [Hello Patient: AI medical receptionist](https://www.hellopatient.com/learn/ai-medical-receptionist)
- **Commure (AI answering service):**
  - **Escalation triggers** (set during scoping): clinical questions, urgent symptoms, distress, repeated recognition failure and requests for a person.
  - **What the agent does not do:** it gives no medical advice and does no clinical triage. It warns that "Asking a caller to self-declare urgency moves the triage decision to the caller."
  - **Out-of-scope destinations:** (1) a structured task for the next business morning, (2) a transcribed voicemail to a named queue, (3) a warm transfer to the on-call path, or (4) a warm transfer to the existing live answering service.
  - **Stays human:** clinical questions, urgent symptoms, distress, any request for a person, eligibility and benefits verification, payments, and complex or non-standard scenarios.
  - **Agent behavior:** it discloses up front that the caller is speaking to an automated system and verifies identity where needed.
  - [Commure: AI Medical Answering Service](https://www.commure.com/blog-agents/ai-medical-answering-service)
- **Evidence and trust context**, as cited by Commure. These are secondary citations and were not verified at the primary sources:
  - 65.8% of US adults report low trust in their health system to use AI responsibly (Nong & Platt, JAMA Netw Open 2025).
  - 84–86% want notification or permission for AI use (Univ. of Michigan, 2026).
  - No peer-reviewed study of containment, resolution or satisfaction for administrative voice agents at a US health system was found.
  - ECRI ranked misuse of AI chatbots as the top health technology hazard for 2026.
  - Non-native English speakers had higher speech-recognition word error rates.
  - [Commure](https://www.commure.com/blog-agents/ai-medical-answering-service)
- **General clinic patterns:** an explicit request for a human should mean immediate transfer. Each transfer should carry the reason and context. Clinics can define symptoms, medications, test results and treatment suitability as out of scope. These controls "do not guarantee it will recognize every sensitive question", so testing and oversight are needed — [HelpSquad: AI-to-Human Escalation](https://helpsquad.com/blog/ai-to-human-escalation-designing-handoffs-that-don-t-drop-the-patient/); [respond.io FAQ](https://respond.io/faqs/which-platform-automates-clinic-whatsapp-inquiries-with-ai-limits)
- Amazon Connect Health has documented call-routing configuration for patient engagement — [AWS Connect Health: call routing](https://docs.aws.amazon.com/connecthealth/latest/userguide/pe-call-routing.html) (not fetched).

### Inferences (recommended HITL checkpoints for our agent)
1. **Hard-stop emergency path (no booking):** on red-flag keywords or intents, the agent stops scheduling. On voice it gives a scripted instruction ("If this is a medical emergency, hang up and call 911", plus 988 for behavioral-health crisis). It then offers a warm transfer to the triage nurse or on-call line and creates an `urgent` handoff task with the transcript. Red-flag examples: chest pain, trouble breathing, stroke signs, severe bleeding, suicidal ideation, post-op warning signs. This must also run mid-conversation, as in Assort's knee-to-chest-pain example. The script and red-flag list must be **clinician-approved per organization** and versioned (`agent_protocol_versions`). The 911/988 wording is our inference; no vendor page documented it.
2. **Never-automate list (always route to human):** clinical questions or advice, medication questions, results, distress or anger, payment and refund disputes, eligibility edge cases, explicit "human please", and repeated identity-verification failure (N attempts).
3. **Approval-required bookings (agent proposes, staff approves):** configurable per visit type, provider or patient class. Examples are new patients for providers with closed panels, procedures requiring prior auth or referral, long or complex visit types, double-booking or overbook, bookings outside template rules, and minors without guardian consent. Model this as `appointments.status = pending_approval` plus a `task(type=approval_booking)` with an SLA. The patient is told the booking is "requested" and gets an SMS confirmation after approval. This checkpoint is our recommendation; vendors describe rule-based autonomous booking "using your practice's rules" ([Zocdoc](https://www.zocdoc.com/provider-help/en/articles/14808207-getting-started-with-zo)) and did not document approval steps publicly.
4. **Surfacing modes:** (a) live warm transfer during business hours with the summary pushed to the receiving screen, (b) on-call transfer after hours, (c) a prioritized callback task with a due time, (d) a next-business-day structured task. These match the Commure and Assort destinations. Store `agent_handoffs.mode`, `reason_code`, `urgency`, `summary`, `transcript_ref`, `identity_verified`, `insurance_status`, `sentiment` and `task_id`, mirroring Assort's handoff payload.
5. **Post-hoc QA:** sample-review agent conversations (Hello Patient "logs every interaction for review") with a QA queue for the practice manager. Track escalation rate, error rate and containment (Assort's metrics), and record AI disclosure at call start (Commure).
6. **Waitlist offers:** the agent may auto-offer freed slots to waitlisted patients by SMS. Offers for slots that need approval (per item 3) become approval tasks.

### Gaps
- I found **no public 911/emergency scripts** from any vendor (Assort, Zocdoc, Commure pages are silent). Clinics usually adapt established nurse telephone triage protocols, but I did not source this.
- Not researched for lack of tool budget: Luma Health, Notable, Epic "Emmie" and Hippocratic AI escalation behavior.
- I found no independent, peer-reviewed data on AI scheduling-agent containment, error rates or patient safety. Commure explicitly notes this absence.
- I found no vendor documentation describing staff *approval* of agent-proposed bookings.
