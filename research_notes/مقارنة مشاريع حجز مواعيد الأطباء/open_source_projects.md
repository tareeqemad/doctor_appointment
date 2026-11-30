# Open-source doctor-appointment / clinic-management projects: designs, weaknesses, lessons

Scope: OpenEMR, Easy!Appointments, Cal.com (now Cal.diy), Medplum, OpenMRS/Bahmni, HospitalRun, LibreHealth EHR, GNU Health, Laravel/PHP clinic repos, and the most-starred "doctor appointment" GitHub repos. Compared against our draft schema in `docs/DATABASE.md` (multi-tenant Laravel 13 + PostgreSQL RLS, computed availability, GiST exclusion constraint against double booking, idempotency keys for the AI agent).
Research date: 2026-11-30. Star counts come from GitHub page fetches on this date.

## 1. Which projects are most popular and used, and what is their status (2025-2026)?

### Takeaway
By stars, the general-purpose scheduler Cal.com/Cal.diy (~50k) far outranks every healthcare project. Among clinical systems, HospitalRun (6.9k, archived), OpenEMR (5.6k, very active, v8.x in 2026) and Easy!Appointments (4.5k, active, v1.6.1) lead. Medplum (2.8k) and OpenMRS (2k stars, 4.5k forks) are the active, modern, API-first options. LibreHealth is effectively dormant. The top "doctor appointment" repos are small student/demo projects (≤585 stars).

### Cited Findings
**Popularity and maintenance snapshot**

| Project | Stars / forks | License | Stack | Maintenance 2025-2026 |
|---|---|---|---|---|
| Cal.com → **Cal.diy** | 50.5k / 15.8k | MIT (Cal.diy) | Next.js, tRPC, React, Prisma, PostgreSQL ≥13, TypeScript | Cal.com moved its production code to a private repo on 2026-04-15. The public repo is now `calcom/cal.diy` |
| HospitalRun frontend | 6.9k / 2.2k | MIT | React, Redux, PouchDB/CouchDB | **Archived 2023-01-09**, read-only |
| OpenEMR | 5.6k / 3.2k, 949 open issues | GPL-3.0 | PHP + JS (Node 24 to build), Docker | 8.0.0 on 2026-02-13. 8.2.0 on 2026-07-08. 8.3.0 (a security release) was planned for 2026-07-29 |
| Easy!Appointments | 4.5k / 1.6k | GPL-3.0 | PHP 8.2+, CodeIgniter, MySQL | 1.5.1 (2025-01-20), 1.5.2 (2025-08-26), 1.6.0 (May), 1.6.1 (Oct, "Latest") |
| Medplum | 2.8k / 1.0k, 632 open issues | Apache-2.0 | TypeScript, Node/Express, React, PostgreSQL, Redis | Active. Scheduling is in Beta |
| OpenMRS core | ~2.0k / ~4.5k | MPL 2.0 with HD | Java, Maven, Liquibase, Spring | O3 3.5 shipped 2025-09-12. 3.6 and 3.7 are dated 2026 |
| GNU Health HIS | n/a (Codeberg) | GPL | Python, Tryton 7.0 LTS | 5.0 announced 2025-06-30. 5.0.7 on 2026-04-12 |
| LibreHealth EHR | small | MPL 2.0 | PHP (an OpenEMR fork) | Last official release 2.0.0 (2017). Demo shut down 2021 |
| edoc-doctor-appointment-system | 585 / 260 | MIT | Plain PHP/MySQL (XAMPP) | Updated Aug 2026 |
| Ujjalzaman/Doctor-Appointment | 350 | n/a | React, Express | Mar 2026 |
| Avinash905/HealthBooker | 142 / 122 | MIT | MERN | Apr 2024 |

Sources for the table:
- OpenEMR: 5.6k stars, 3.2k forks, 949 open issues, GPL-3.0, and the tagline "the most popular open source electronic health records and medical practice management solution" — [GitHub openemr/openemr](https://github.com/openemr/openemr)
- OpenEMR 8.0.0 released 2026-02-13, and OpenEMR 7 lost ONC certification on 2026-02-27 — [OpenEMR blog](https://www.open-emr.org/blog/openemr-version-8-released/), [Downloads](https://www.open-emr.org/downloads/)
- CapMinds dates 8.0.0 to 2026-02-11, conflicting with the official date — [CapMinds](https://www.capminds.com/blog/from-installation-to-integration-a-complete-guide-to-using-openemr-in-2025/)
- OpenEMR 8.2.0 released 2026-07-08 — [Release notes 8.2.0](https://www.open-emr.org/release-notes/8.2.0/)
- OpenEMR 8.3.0 targeted for 7/29 as "a large security release with breaking changes" — [Weekly meeting 2026-07-28](https://www.open-emr.org/wiki/images/0/06/OpenEMR_Weekly_Meeting_Summary_2026-07-28.pdf)
- Easy!Appointments: 4.5k stars, 1.6k forks, GPL-3.0, PHP 8.2+, CodeIgniter, MySQL — [GitHub](https://github.com/alextselegidis/easyappointments)
- Easy!Appointments release list (1.5.1 through 1.6.1) — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- Cal.diy: 50.5k stars, MIT, "100% MIT-licensed" with no Enterprise Edition, "strictly recommended for personal, non-production use", and "There is no hosted/managed version" — [GitHub calcom/cal.diy](https://github.com/calcom/cal.diy)
- Cal.com went closed source on 2026-04-15. Cal.diy lacks Workflows, Insights and Organizations, and is maintained by former Cal.com interns — [Cal.com blog](https://next.cal.com/blog/cal-diy-open-source-to-closed-source), [HN discussion](https://hn.nuxt.dev/item/47852155)
- Medplum: 2.8k stars, Apache-2.0, TypeScript/Node/React/PostgreSQL/Redis, "hipaa" and "soc2" topics — [GitHub medplum/medplum](https://github.com/medplum/medplum)
- HospitalRun: "archived by the owner on Jan 9, 2023", MIT, React/Redux/PouchDB — [GitHub](https://github.com/HospitalRun/hospitalrun-frontend)
- OpenMRS core: about 2k stars and 4.5k forks, MPL 2.0 with HD, Java — [GitHub](https://github.com/openmrs/openmrs-core)
- O3 3.5 released 2025-09-12, with Appointments and Service Queues as the landing page for registration clerks — [Release Notes 3.5](https://openmrs.atlassian.net/wiki/spaces/docs/pages/479199233/Release+Notes+3.5+2025-09)
- GNU Health HIS 5.0 on Tryton 7.0 LTS (supported until end of 2028), Python 3.13, moved to Poetry — [Savannah news](https://savannah.gnu.org/news?id=10783), [Codeberg releases](https://codeberg.org/gnuhealth/his/releases)
- GNU Health 5.0.7 stable on 12 April 2026 — [Wikipedia](https://en.wikipedia.org/wiki/GNU_Health)
- LibreHealth EHR: last release 2.0.0 in 2017, demo shut down in 2021 — [Medevel opinion piece](https://medevel.com/the-status-of-librehealth-ehr-is-it-dead/)
- LibreHealth EHR: licensed under MPL v2 — [GitHub LibreEHR](https://github.com/LibreHealthIO/LibreEHR)
- LibreHealth EHR: GitLab commits as late as Nov 2022 — [GitLab](https://gitlab.com/librehealth/ehr/lh-ehr/commits/master)
- Top `doctor-appointment-booking` repos by stars: edoc 585, Ujjalzaman 350, Medic.ly (Flutter) 204, HealthBooker 142, Doctors-Portal-Client 75, dj-booking (Django) 71, Flutter + Laravel app 70. The topic has 87 repos in total — [GitHub topic](https://github.com/topics/doctor-appointment-booking?o=desc&s=stars)

### Inferences
- No open-source project combines (a) multi-tenant SaaS, (b) US multi-provider clinic scheduling, and (c) an AI booking agent. The space splits into heavy EHRs (OpenEMR, OpenMRS, GNU Health), generic schedulers (Easy!Appointments, Cal.diy), and dev platforms (Medplum).
- Cal.com's 2026 move to closed source weakens it as an "embed the engine" option. Cal.diy is MIT but officially non-production, and it lacks Organizations, the multi-tenant feature.
- OpenEMR is the main US open-source competitor that clinics actually run, because of ONC certification. Its v8 release cadence shows it is alive, but it is a single-tenant install.

### Gaps
- Deployment counts are not published by any project. OpenEMR's tagline claims "most popular", but I found no verified install numbers.
- I could not confirm whether OpenEMR 8.3.0 shipped. Exact dates for Medplum and Cal.diy releases were not visible on GitHub pages.
- GNU Health stars are not comparable because it is hosted on Codeberg.

## 2. Per-project design: data model, availability computation, booking rules, portal, API/FHIR, multi-tenancy, AI

### Takeaway
There are three availability models:
- **Template + exceptions computed on request.** Easy!Appointments, Medplum `$find`, and our design.
- **Availability as calendar events.** OpenEMR uses "In Office"/"Out of Office" events.
- **Service/specialty-first booking with request/accept.** Bahmni/OpenMRS.

Medplum's FHIR scheduling (Beta) is the closest to our design: it computes free slots, stores only booked or blocked slots, and offers `$hold`/`$confirm` two-step booking. That pattern fits an AI agent well. None of the projects offers row-level multi-tenancy for clinics.

### Cited Findings
**OpenEMR (PHP, GPL)**
- Availability is built from provider "In Office" and "Out of Office" calendar events. "In Office and Out of Office are special categories"; "they do not have a duration time" — [OpenEMR 7 Calendar wiki](https://www.open-emr.org/wiki/index.php/OpenEMR_7_Calendar)
- A global "Calendar Interval" sets the minimum event length, and "longer events may be sized as multiples of this value." Custom categories exist "for different types of treatment sessions" — [OpenEMR 7 Calendar wiki](https://www.open-emr.org/wiki/index.php/OpenEMR_7_Calendar)
- Without that configuration there is no "automatic detection of provider's available appointment slots", and "Patient appointment requests from the Portal will not work" — [OpenEMR 7 Calendar wiki](https://www.open-emr.org/wiki/index.php/OpenEMR_7_Calendar)
- Events live in the `openemr_postcalendar_events` table, and bad rows there can stop the calendar from displaying — [General Troubleshooting](https://www.open-emr.org/wiki/index.php/General_Troubleshooting)
- The `openemr_postcalendar_categories` table holds event categories — [database.sql](https://raw.githubusercontent.com/openemr/openemr/master/sql/database.sql)
- The repo ships a patient `portal` directory, FHIR_README, API_README, swagger, oauth2, and an Inferno certification workflow — [GitHub](https://github.com/openemr/openemr)
- Version 8 supports FHIR R4, SMART on FHIR v2.2.0, US Core 8.0, USCDI v5, and bulk export. This comes from a third-party source — [CapMinds](https://www.capminds.com/blog/from-installation-to-integration-a-complete-guide-to-using-openemr-in-2025/)

**Easy!Appointments (PHP/CodeIgniter, GPL)**
- Features: services, providers, working plans and booking rules, Google Calendar sync, email notifications, multi-language, self-hosted. The repo has an `openapi.yml` REST API — [GitHub](https://github.com/alextselegidis/easyappointments)
- 1.6.0 added Jitsi/Google Meet links, ALTCHA CAPTCHA, GDPR features, and multi-date working-plan exceptions — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- 1.6.1 added CalDAV settings and fixed a bug where two short blocked periods hid all of a day's hours. It now confirms when an unavailability overlaps a booked appointment — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- Webhooks gained secret headers (X-EA-Token) in 1.5.1 and per-action subscriptions in 1.6.0 — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- Capacity model: "attendants number" allows multiple appointments per service-provider combination, but the "1 appointment PER provider" rule holds. Users with several staff behind one service work around this with shared accounts — [Google group](https://groups.google.com/g/easy-appointments/c/xyDMGCKvEf8), [Google group](https://groups.google.com/g/easy-appointments/c/43ioWqxczPw)
- No multi-tenancy is mentioned in the README or releases — [GitHub](https://github.com/alextselegidis/easyappointments)

**Cal.com / Cal.diy (TypeScript, MIT for Cal.diy)**
- Built around event types plus calendar integrations (Google, Office 365). There is an API v2 reference directory — [GitHub cal.diy](https://github.com/calcom/cal.diy)
- Hosted Cal.com sells HIPAA with a BAA, free on Enterprise and on Organizations with 15+ users, otherwise $300/month — [Cal.com HIPAA](https://cal.com/compliance/hipaa), [Cal.com healthcare](https://cal.com/resources/healthcare)
- A Cal.com blog post claims BAAs are available on all plans, which conflicts with the compliance page — [Cal.com blog](https://cal.com/blog/cal-com-the-future-of-flexible-scheduling-tools-now-offers-a-baa-for-hipaa-app)

**Medplum (TypeScript, Apache-2.0, FHIR-native)**
- `Schedule`: one actor per schedule (provider, room or device), and the actor must have a timezone extension — [Medplum scheduling docs](https://www.medplum.com/docs/scheduling)
- `Slot`: stored **only for booked or blocked time**. Free time is not persisted — [Medplum scheduling docs](https://www.medplum.com/docs/scheduling)
- `$find` generates open slots on demand as unsaved draft Slots — [Medplum scheduling docs](https://www.medplum.com/docs/scheduling)
- `HealthcareService` holds SchedulingParameters (duration, buffers, alignment) that several providers can share — [Medplum scheduling docs](https://www.medplum.com/docs/scheduling)
- Booking operations: `$book`, or two-step `$hold` + `$confirm`, plus `$cancel` and `$reschedule`. All are **Beta** — [Medplum scheduling docs](https://www.medplum.com/docs/scheduling)
- Supports OAuth, OpenID and SMART-on-FHIR. The repo ships AGENTS.md, CLAUDE.md and AI-agent skill folders, which are AI aids for developers, not patients — [GitHub](https://github.com/medplum/medplum)

**OpenMRS / Bahmni (Java, MPL)**
- Bahmni flow: speciality → service → provider. Services have colours on the calendar. Only providers with the attribute "Available for appointments" are offered — [Bahmni Appointment Scheduling](https://bahmni.atlassian.net/wiki/spaces/BAH/pages/32604198/Appointment+Scheduling)
- Since 0.93, appointments with providers start as "Requested" and each provider must accept (Provider Response = AWAITING) — [Bahmni Appointment Request](https://bahmni.atlassian.net/wiki/spaces/BAH/pages/927432705/Appointment+Request)
- The O3 appointments app adapts Bahmni Appointments, and its backend module no longer has Bahmni-specific dependencies — [O3 Appointment Management](https://openmrs.atlassian.net/wiki/spaces/projects/pages/26938348/O3+Appointment+Management)
- O3 3.7 shows several service types at once in the Appointments view — [Release Notes 3.7](https://openmrs.atlassian.net/wiki/spaces/docs/pages/743473153/Release+Notes+3.7+Goal+2026)

**HospitalRun**
- Offline-first React/Redux with PouchDB/CouchDB sync. Archived 2023 — [GitHub](https://github.com/HospitalRun/hospitalrun-frontend)

**GNU Health**
- Tryton-based (Python) hospital information system, with a GTK client and a development web client in 5.0 — [Savannah](https://savannah.gnu.org/news?id=10783)

**Student / demo repos**
- edoc: admin adds doctors and "sessions"; patients register and book; doctors view appointments. PHP 7.3/MySQL 5.7 on XAMPP. Demo password is "123". Docs mismatch the SQL file names. No tests are shown — [GitHub edoc](https://github.com/HashenUdara/edoc-doctor-appointment-system)
- HealthBooker (MERN): users, doctors (approved through an application flow) and admins (an `isAdmin` flag set manually in the DB), booking, notifications. No working hours, slot engine or overlap prevention is described, and there is no test folder — [GitHub HealthBooker](https://github.com/Avinash905/HealthBooker)
- Laravel clinic repos on GitHub are small (single-digit to low-double-digit stars). Examples include Klinik Laravel API, LarAppointment, Reliqui, Medimanage, and a Laravel 12 dental clinic app — [ecosyste.ms Klinik](https://awesome.ecosyste.ms/projects/github.com%2Fislamtaleb11%2Fklinik-laravel-api), [LarAppointment](https://github.com/gnoukos/larappointment), [Reliqui](https://github.com/enzotaufan/reliqui), [Dental clinic](https://github.com/tagresorts/clinic)
- The Laravel clinic market is dominated by paid CodeCanyon scripts such as "Doctorly" — [CodeCanyon Doctorly](https://codecanyon.net/item/doctorly-hospital-clinic-management-laravel-system/35099826)

### Inferences
- Our model (computed slots, `provider_working_hours` template plus `provider_time_off`/`location_closures` exceptions) matches Medplum `$find` and Easy!Appointments. It avoids OpenEMR's pitfall of storing availability as events in the same table as appointments.
- Medplum's `$hold` → `$confirm` matches our `pending` + `hold_expires_at` design. This is industry validation for AI-agent two-step booking. Consider exposing `find_slots`, `hold`, `confirm`, `cancel` and `reschedule` as the agent's API tools, and aligning their names and semantics with FHIR so a future FHIR facade is cheap.
- Our "provider override → appointment type default" duration rule, plus `visit_reasons` mapping, is more expressive than every project reviewed. Bahmni's speciality → service → provider chain is the closest.
- The Easy!Appointments "one appointment per provider" model and OpenEMR's single global interval are both too rigid. Our `max_concurrent`, `reserved_for_appointment_type_id` and `repeat_every_weeks` cover cases they cannot.

### Gaps
- I could not retrieve exact column lists for `openemr_postcalendar_events` or the Easy!Appointments migrations: the fetch was truncated and a 404 respectively. From memory (unverified), OpenEMR stores `pc_aid` (provider), `pc_pid` (patient), `pc_catid`, `pc_eventDate`, `pc_startTime`, `pc_duration`, `pc_recurrtype`/`pc_recurrspec` and `pc_apptstatus`, and Easy!Appointments stores each provider's working plan as JSON in a user-settings row. Verify before citing.
- I did not verify Cal.com's internal availability model (Schedules, Availability rows, date overrides). From memory it uses a per-user `Schedule` with weekly `Availability` rows and date overrides, but this is unverified.
- No AI or LLM patient-facing booking features were found in any reviewed open-source project. Absence was not exhaustively verified (GNU Health, OpenEMR module ecosystem).
- Multi-tenancy: none of the clinical projects documents a database-level multi-tenant mode. Medplum's "Projects" isolation was not confirmed on the pages fetched.

## 3. Common weaknesses and complaints (UX, legacy code, scheduling flexibility, performance, security/HIPAA)

### Takeaway
The recurring pain points are:
- Calendar complexity and setup burden (OpenEMR's IN/OUT events, categories, recurrence).
- Calendar performance and data-corruption issues.
- Rigid capacity models (Easy!Appointments).
- Abandonment risk (HospitalRun, LibreHealth).
- Licensing shifts (Cal.com).

Popular demo repos have no availability engine, no double-booking protection and weak security.

### Cited Findings
- **OpenEMR calendar slowness:** the vendor ViSolve acknowledged calendar slowness "posted in this forum on and off" — [Calendar performance thread](https://community.open-emr.org/t/calendar-performance/12390)
- **OpenEMR calendar data integrity:** the calendar can stop displaying because of bad data in `openemr_postcalendar_events`, which needs a manual DB fix — [General Troubleshooting](https://www.open-emr.org/wiki/index.php/General_Troubleshooting)
- **OpenEMR setup burden:** blank or wrong availability traces back to providers' IN/OUT office events not being configured, or showing the wrong provider's schedule — [Blank available appointments 7.0.1.1](https://community.open-emr.org/t/7-0-1-1-blank-available-appointments-calendar/21247), [Wrong provider In Office](https://community.open-emr.org/t/calendar-shows-wrong-provider-in-office-schedule/20499)
- **OpenEMR recurrence controls:** a user on 7.0.2 asked how to disable "Repeats" because untrained staff misuse it. No config restriction exists — [Disable calendar repeats](https://community.open-emr.org/t/disable-calendar-repeats-feature/23334)
- **OpenEMR week view:** shows appointments incorrectly in certain circumstances — [Week view thread](https://community.open-emr.org/t/calendar-week-view-not-showing-appointments-correctly-in-certain-circumstances/22855)
- **OpenEMR UX:** an ophthalmology clinic struggled with category-based scheduling and wanted a simple fixed set of exam types — [Ophthalmology Scheduling](https://community.open-emr.org/t/ophthalmology-scheduling/444)
- **OpenEMR portal (older thread):** the portal did not let patients pick the service they were booking, and its date picker was limited — [CMS Portal booking](https://community.open-emr.org/t/cms-portal-and-development-of-appointment-booking/168)
- **OpenEMR security:** 8.3.0 was framed as "a large security release with breaking changes" — [Weekly meeting 2026-07-28](https://www.open-emr.org/wiki/images/0/06/OpenEMR_Weekly_Meeting_Summary_2026-07-28.pdf)
- **OpenEMR backlog:** 949 open issues and 313 open PRs — [GitHub](https://github.com/openemr/openemr)
- **OpenEMR regulatory churn:** v7 lost ONC certification in Feb 2026, forcing upgrades — [OpenEMR blog](https://www.open-emr.org/blog/openemr-version-8-released/)
- **Easy!Appointments security fixes:** 1.6.1 had "many security fixes", including LDAP filter injection escaping and requiring the current password on change. 1.5.2 fixed permission checks on search — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- **Easy!Appointments availability bugs:** the blocked-period bug hid whole days — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- **Easy!Appointments capacity rigidity:** pooled providers per service are not modelled well — [Google group](https://groups.google.com/g/easy-appointments/c/43ioWqxczPw)
- **Cal.com/Cal.diy:** closed source since April 2026. Cal.diy is for "personal, non-production use", and HN commenters called it "a liability shield" — [Cal.com blog](https://next.cal.com/blog/cal-diy-open-source-to-closed-source), [HN](https://hn.nuxt.dev/item/47852155)
- **Medplum:** scheduling operations are Beta. The seed Bundle "can partially succeed on hosted Medplum" — [Medplum docs](https://www.medplum.com/docs/scheduling)
- **Medplum backlog:** 632 open issues — [GitHub](https://github.com/medplum/medplum)
- **LibreHealth:** an opinion piece calls it "not trustworthy" because of the lack of updates and security flaws — [Medevel](https://medevel.com/the-status-of-librehealth-ehr-is-it-dead/)
- **HospitalRun:** archived and read-only, with open issues and PRs left unresolved — [GitHub](https://github.com/HospitalRun/hospitalrun-frontend)
- **Demo repos:** edoc uses PHP 7.3/MySQL 5.7, demo credentials "123", and has no stated validation, access-control or test approach — [GitHub edoc](https://github.com/HashenUdara/edoc-doctor-appointment-system)
- **Demo repos:** HealthBooker sets the admin flag manually in the DB and describes no slot conflict checks — [GitHub HealthBooker](https://github.com/Avinash905/HealthBooker)

### Inferences
- Many OpenEMR complaints come from storing availability as events and from global, per-install config. Our separate `provider_working_hours` and computed slots avoid both. A setup wizard that refuses to go live without hours, types and durations would address the "blank calendar" class of problems.
- The double-booking problem is solved in none of the reviewed projects at the database level, as far as the docs show. Our GiST exclusion constraint is a real, demonstrable differentiator, especially for concurrent AI and staff bookings.
- The security track records (OpenEMR security releases, Easy!Appointments injection fixes, demo repos' weak auth) support emphasising RLS, encrypted PHI columns, hash-chained audit logs, and scoped API clients in our sales and compliance story.

### Gaps
- Most OpenEMR calendar threads date from 2009-2023. I found no consolidated 2025-2026 complaints list.
- I did not mine GitHub issues for Easy!Appointments or Medplum scheduling in depth, given the tool-call budget.
- No reliable HIPAA audit or penetration-test reports were found for any open-source project.

## 4. Design lessons and gaps our product can exploit

### Takeaway
Differentiate on:
1. True multi-tenant SaaS with DB-enforced isolation and DB-enforced no-double-booking.
2. An agent-native booking API: find → hold → confirm, with idempotency, mirroring the Medplum/FHIR semantics.
3. A visit-reason → type → provider duration model, which is richer than anything open source.
4. Mapping-driven legacy import.
5. Zero-config UX compared with OpenEMR's calendar setup.

Avoid OpenEMR's event-based availability and Easy!Appointments' one-per-provider capacity.

### Cited Findings
- Medplum validates computed availability (store only booked or blocked time) and two-step hold/confirm booking — [Medplum docs](https://www.medplum.com/docs/scheduling)
- Bahmni's request/accept workflow ("Requested", provider AWAITING) shows a need for staff-review bookings — [Bahmni Appointment Request](https://bahmni.atlassian.net/wiki/spaces/BAH/pages/927432705/Appointment+Request)
- US clinics depend on ONC/FHIR certification. OpenEMR 8 supports FHIR R4, SMART v2.2 and US Core 8 — [OpenEMR blog](https://www.open-emr.org/blog/openemr-version-8-released/), [CapMinds](https://www.capminds.com/blog/from-installation-to-integration-a-complete-guide-to-using-openemr-in-2025/)
- Hosted scheduling vendors charge for HIPAA: Cal.com's BAA costs $300/month below the Enterprise / 15+ seat tiers — [Cal.com HIPAA](https://cal.com/compliance/hipaa)
- Easy!Appointments users want calendar sync (Google, CalDAV), video links (Jitsi, Meet), CAPTCHA on public booking, webhooks with secrets, and GDPR tooling. These are table stakes for a booking product — [Releases](https://github.com/alextselegidis/easyappointments/releases)
- The O3 3.5 role-based landing pages put the Appointments dashboard and service queues first for front desk users — [Release Notes 3.5](https://openmrs.atlassian.net/wiki/spaces/docs/pages/479199233/Release+Notes+3.5+2025-09)

### Inferences
**Lessons to apply in DATABASE.md**
1. **Pooled-provider bookings.** Add a "Any provider" option for agent bookings: the agent asks for a type plus a time window and the API picks a provider. Easy!Appointments users needed exactly this. Our `waitlist_entries.provider_id` nullable already hints at it; extend it to the find-slots API.
2. **Review-required bookings.** Our `visit_reasons.needs_staff_review` plus status `pending` maps to Bahmni's request/accept. Make the agent's outcome explicit, e.g. a status like `requested`, or keep `pending` and add a review queue, so the agent can say "the clinic will confirm".
3. **FHIR facade later.** Keep naming close to FHIR concepts: Schedule ≈ provider_working_hours, Slot ≈ computed, Appointment, HealthcareService ≈ appointment_types. Then a read-only FHIR R4/US Core endpoint is cheap, a US market expectation set by OpenEMR 8.
4. **Store blocked time explicitly, not just free time.** Medplum persists only booked and blocked Slots. Our `provider_time_off` and `location_closures` do the same, so keep slots uncomputed and never materialize them. If performance requires it, add a short-TTL slot cache, never a source of truth.
5. **Recurrence guardrails.** OpenEMR staff misuse "Repeats". Make `appointment_series` creation a permissioned action with a max occurrence count.
6. **Calendar integrity.** OpenEMR's calendar breaks on bad rows. Our CHECK constraints (`ends_at > starts_at`), the generated `blocked_range` and the exclusion constraint prevent that class of problem.
7. **Setup completeness check.** Block "go live" or agent booking until every bookable provider has working hours, types and durations. This addresses the most common OpenEMR support thread.
8. **Two-way calendar sync and video links** (Google/Microsoft, telehealth links) are expected. Easy!Appointments ships them. Plan `external_calendar_connections` and `external_event_id`, following our naming rule (never "provider" for a vendor).

**Gaps to exploit (market positioning)**
- No open-source or low-cost product offers a HIPAA-ready, multi-tenant, AI voice/SMS booking agent with consent tracking (`patient_consents.ai_communication`), identity verification and auditable tool calls. This is the clearest white space.
- Laravel/PHP clinic projects on GitHub are toy-scale. CodeCanyon scripts dominate, so a production-grade Laravel clinic SaaS has little open-source competition in its own ecosystem.
- Cal.com's closing of its source and its HIPAA paywall leave a gap for clinic-specific scheduling with a BAA included.

### Gaps
- I found no public data on clinic satisfaction or NPS for these tools, or on how many US multi-provider clinics run OpenEMR versus Easy!Appointments.
- Commercial competitors (e.g. Zocdoc, NexHealth, Weave, and AI receptionist vendors) are out of scope here and should be covered by other researchers.
