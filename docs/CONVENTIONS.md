# Code Conventions

The rules every module in this project follows. When in doubt, copy how an existing module does it.

## 1. Naming

| Thing | Rule | Example |
|---|---|---|
| Model | Singular, PascalCase, a real domain word | `Patient`, `Appointment`, `AppointmentType`, `Encounter` |
| Table | Plural snake_case of the model | `patients`, `appointment_types` |
| Pivot table | Both singular models, alphabetical | `organization_user` |
| Foreign key | `{singular}_id` | `patient_id`, `provider_id` |
| Booleans | `is_` / `has_` prefix | `is_primary`, `has_insurance` |
| Timestamps | `{event}_at` (timestamptz, UTC) | `checked_in_at`, `signed_at` |
| Money | Integer cents, `_cents` suffix | `copay_cents` |
| Enum | Singular PascalCase, string-backed, cases PascalCase | `AppointmentStatus::CheckedIn` = `'checked_in'` |
| Controller | `{Model}Controller`, resourceful methods only | `PatientController@index` |
| Single-action controller | Verb + noun, `__invoke` | `CheckInAppointmentController` |
| Action (business logic) | Verb + noun, one public `handle()` | `BookAppointment`, `CancelAppointment` |
| Form Request | `{Verb}{Model}Request` | `StorePatientRequest`, `UpdatePatientRequest` |
| API Resource | `{Model}Resource` | `AppointmentResource` |
| Policy | `{Model}Policy` | `PatientPolicy` |
| Event | Past tense | `AppointmentBooked`, `AppointmentCancelled` |
| Listener / Job | Imperative | `SendAppointmentReminder` |
| Route names | `{plural}.{action}` | `patients.index`, `appointments.check-in` |
| URLs | kebab-case plurals | `/patients/{patient}/insurance-policies` |
| Views | `{module}/{action}.blade.php` | `patients/index.blade.php`, `patients/show.blade.php` |
| Blade components | kebab-case, by purpose | `<x-card>`, `<x-status-badge>`, `<x-index.filters>` |
| Config keys | snake_case | `config('clinic.booking.min_notice_minutes')` |

Use the **US medical terms** the product is sold with: *Provider* (not Doctor in code), *Encounter* (a clinical visit), *MRN*, *Copay*, *Claim*, *Payer*.

## 2. Folder structure

```
app/
  Actions/{Module}/        business operations (BookAppointment, RegisterPatient)
  Enums/                   AppointmentStatus, VisitMode, ...
  Events/  Listeners/  Jobs/
  Http/
    Controllers/           thin: validate → call Action → return view/resource
    Controllers/Api/V1/    endpoints used by the Python AI agent
    Requests/{Module}/     validation
    Resources/             API output shape
  Models/                  relationships, casts, scopes only
  Policies/
  Services/                integrations / reusable logic (AvailabilityService, Twilio, Clearinghouse)
  Support/Tenancy/         TenantContext, BelongsToOrganization trait
config/navigation.php      sidebar menu (single source of truth)
resources/views/
  components/              reusable UI (card, stat-card, badges)
  components/layouts/app/  layout partials (header, sidebar, footer…)
  {module}/                pages: index, show, create, edit
public/theme/              vendor admin theme — never edit, override in resources/css/app.css
docs/                      architecture & conventions
```

## 3. Where code goes

- **Controller**: no business logic. Max ~10 lines per method.
- **Action**: one use case, one class, `handle()` method, wrapped in a DB transaction when it writes.
- **Model**: relationships, `casts()`, query scopes. No HTTP, no side effects.
- **Enum**: labels, colours and allowed transitions of a status live in the enum, not in views.
- **View**: no queries, no `@php` logic beyond trivial formatting.

## 4. Front-end

- Theme files in `public/theme` are untouched; all overrides go in `resources/css/app.css` via CSS variables.
- Our JavaScript lives in `resources/js` (bundled by Vite). One file per concern (`theme.js`, later `calendar.js`, …).
- Icons: Tabler only (`ti ti-*`). Check the name exists in `public/theme/icon-fonts/tabler-icons/tabler-icons.min.css`.
- Colours: use Bootstrap contextual classes (`primary`, `success`, …) or `tone-*` so they follow the design tokens.
- Cards: always `<x-card>` (Noor np-card pattern: tinted header, icon chip, title, subtitle, actions). Never hand-write `.card` markup.
- Font: Plus Jakarta Sans, self-hosted via `@fontsource-variable/plus-jakarta-sans` (no external font requests: HIPAA).
- Dates: `<input type="text" data-datepicker>` (flatpickr). Staff see `MM/DD/YYYY`, the server receives `YYYY-MM-DD`. Limits: `data-min-date` / `data-max-date`.
- Avatars: `<x-avatar :user="$user" />` (photo, or the default illustration). Status pills: `<x-status-badge :status="$enum" />` for any enum implementing `App\Contracts\HasBadge`.
- Branding: `<x-brand-logo />` and `public/favicon.svg`. The product name comes from `APP_NAME`.

## 4b. Index pages (same pattern as Noor's list pages)

Every list screen is built from the same pieces. Reference implementation: Patients
(`PatientController@index`, `App\Filters\PatientFilter`, `resources/views/patients/index.blade.php`).

```
<x-card title icon>                      one card, main action in the header
  <x-index.filters>                      fields grid + Search / Clear filters
    <x-index.filter-field> …             one labelled field each
  <hr class="index-rule">
  <x-index.figures :items>               optional strip of key numbers
  <x-index.table body-id="xRows">        tinted head, striped rows
    @include('x.partials.rows')          the SAME partial serves page 1 and scroll batches
    <x-index.empty-row>                  "no results" (filters on) vs first-step message
  <x-index.load-more :paginator target>  infinite scroll sentinel
  <x-index.footer :loaded :total>        "Showing 200 of 1,234 …"
```

Backend rules:

- **Filters**: one `App\Filters\{Model}Filter` per resource extending `QueryFilter`: `rules()` + one camelCase method per field. Model uses the `Filterable` trait: `Model::query()->filter($filters)`.
- **Filters are POSTed and kept in the session** (`{resource}.filter` route → `Filter::remember()` → redirect to index). Never use GET query strings for filters: search terms are often PHI.
- **Batch size**: `config('ui.index.per_page')` (200 by default, env `UI_INDEX_PER_PAGE`). Use `simplePaginate()` with a stable order ending in `id`.
- **Infinite scroll**: when `$request->expectsJson()`, return `new IndexRowsResponse($rows, '{module}.partials.rows')`. Use page numbers, not `cursorPaginate()`: a cursor encodes sort values (e.g. last names) into the URL.
- Every row has `data-row-id="{{ $model->ulid }}"` so the scroll never shows a row twice.

## 5. Data & security (HIPAA)

- Every tenant-owned table has `organization_id`, the `BelongsToOrganization` trait, and a Postgres RLS policy.
- Clinical records use `SoftDeletes`; signed notes are immutable (addenda only).
- Sensitive fields use the `encrypted` cast.
- Never log PHI. Never put PHI in URLs, query strings or third-party metadata.

## 6. Quality gates

- Format: `vendor/bin/pint`
- Tests: Pest. Every Action and every API endpoint has a feature test, including a cross-tenant isolation test.
- Commits: small, one concern each, imperative message (`Add appointment booking action`).
