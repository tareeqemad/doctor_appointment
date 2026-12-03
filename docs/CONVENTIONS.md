# Code Conventions

The rules every module in this project follows. When in doubt, copy how an existing module does it.

## 0. How to change code (from gfc's rules)

- **Change what was asked.** Say first which files change and why; an improvement on the side is its own change. Before launch, cleanup the user asks for is allowed in place (see §3a-db).
- **Messages to patients only through the texting and email services** (`App\Services\Sms`, `App\Services\Mail`); try them on your own number. Staging keeps `SMS_DRIVER=log`.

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
| URLs | kebab-case plurals; the people the clinic sees are under its own word (`{people}`: `/clients/…` or `/patients/…`, `UseClinicPeopleWord`), made by `route('patients.…')` or `peoplePath('/…')` (useWords), never written out | `/clients/{patient}/insurance-policies` |
| Inertia pages | `resources/js/pages/{module}/{Action}.vue` | `pages/patients/Index.vue`, `Inertia::render('patients/Index')` |
| Vue components | PascalCase, by purpose | `Card.vue`, `StatusBadge.vue`, `index/IndexTable.vue` |
| Composables | `use{Thing}.js` | `useIndexFilters.js` |
| Helpers | snake_case global functions | `badge()`, `enum_options()`, `phone_format()` |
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
  Support/                 grouped reusable logic as static classes (BlindIndex, Tenancy/…)
  helpers.php              general helper functions (autoloaded by Composer)
config/navigation.php      sidebar menu (single source of truth)
resources/views/
  app.blade.php            Inertia root: the Blade shell (header, sidebar, footer) + @inertia
  components/layouts/app/  shell partials (head, header, sidebar, footer…); ShellComposer feeds header + sidebar
resources/js/
  app.js                   creates the Inertia + Vue app
  shell.js                 shell behaviour: light/dark, sidebar collapse / phone menu, back to top, "/" search
  pages/{module}/          one Vue component per screen: Index.vue, Show.vue, Create.vue
  components/              reusable Vue UI (AppPage, Card, StatusBadge, index/…)
  composables/             reusable Vue logic (useIndexFilters)
public/theme/              vendor files — never edit. Holds only what is loaded: libs/choices.js
docs/                      architecture & conventions
```

## 3. Where code goes

- **Controller**: validate (always a Form Request, never `$request->validate()` inline) → query or call an Action → `Inertia::render()` / redirect. Simple CRUD (`Model::create($request->validated())`) stays here. Pages get `ulid`s, never internal ids.
- **Action**: only when a use case has several steps in a transaction, or the AI agent and staff share it (`BookAppointment`, `CancelAppointment`). One `handle()` method.
- **Model**: relationships, `casts()`, query scopes. No HTTP, no side effects.
  - Tenant-owned → `use BelongsToOrganization` (queries see only the current organization, new rows get it automatically). Public id → `use HasPublicUlid`.
  - `protected $guarded = ['id'];` (we only ever pass `$request->validated()`).
  - Every model uses `RecordsAuthors` (the `createdBy` / `updatedBy` relations). The database fills the authors and the times (`Stamps::on`), so code never passes them; a just-saved model shows them after `refresh()`. Never add a column that repeats the row's author or creation time.
  - Patient-file and appointment models also use `RecordsAuditTrail` (create / change / delete go to the HIPAA audit trail). Any other access to patient data that matters (a search, an export, a view of one chart) calls `RecordAuditEvent` in the controller.
  - A pivot table with data or authors gets a Pivot model, used through `->using()`.
  - Every column with a fixed set of values is cast to its enum (`AppointmentStatus`, `Actor`, `MoveDirection`, …); encrypted columns use `encrypted` / `encrypted:array`.
  - Every relationship has a return type and `@return Relation<Model, $this>`; `ModelRelationsTest` runs all of them against the real schema.
  - New models go in the morph map (`AppServiceProvider`): polymorphic columns store `'appointment'`, never a class name.
  - Strict mode is on outside production: lazy loading in a loop, unknown attributes and dropped attributes throw. Eager load with `with()`.
- **Enum**: labels, colours and allowed transitions of a status live in the enum, not in Vue.
- **Resource**: the exact fields a page or the API needs. Props are sent to the browser as JSON, so never pass a whole model.
- **Vue page**: displays props and sends forms. No business rules; formatting is done on the server (dates as `m/d/Y`, money, phone).

## 3a-db. The database: packages, one name per thing

The rules behind docs/DATABASE.md §2–3, for every new table, column, function and query. `DatabaseDesignRulesTest` (the schema) and `BackendConventionsTest` (the PHP) fail when one is broken.

- **One migration per table**, named after it. A change to a table goes in that table's own migration while we are before launch (no patch migrations); `migrate:fresh` rebuilds.
- **Names**: the person receiving care is a `patient`, the tenant an `organization`, in tables, columns, models and code (the screens may say "client" and "clinic"). A column ending in `_id` is a foreign key; an id from another system starts with `external_` (or `stripe_`).
- **Every tenant table**: `$table->tenant()`, children through `$table->tenantForeignId()` (composite key), `RowLevelSecurity::enable()`, `Stamps::on()`, and `$table->auditColumns()` when people edit it.
- **Database functions live in a package**, a schema named `{area}_pkg` (`core_pkg` for what every area uses), created in the migration of the table they belong to, called by their full name, `SET search_path = public` on every PL/pgSQL or `SECURITY DEFINER` one.
- **PHP calls a package only through its wrapper class** in `App\Support\Database` (`CorePkg::lookupName()`): one class per package, one static method per function. A new callable function gets its method there.
- **The session says who and where, never a parameter**: `CorePkg::enterOrganization()` (the clinic) and `CorePkg::actAs()` (the user) are the only code that set them; functions, triggers and policies read `core_pkg.current_organization_id()` / `core_pkg.current_user_id()`.
- **The database stamps rows**: `created_at`, `updated_at`, `created_by_user_id`, `updated_by_user_id` are never written by PHP. Who did a specific thing (`signed_by_user_id`, `approved_by_user_id`) is part of that event's data and is set by its Action.
- **Eloquent for CRUD, a package for what must hold whoever writes**: guards, work that must happen in the same statement, lookups before the clinic is known, and heavy reports (`reports_pkg`, through a wrapper).
- **Function names say what they do** (as gfc's `TABLE_GET_NAME`): a trigger function is `{table}_{what it guarantees}` with the table's own (plural) name (`appointments_type_fits`); a value function says what it returns (`attendance_for`, `blocked_range`, `lookup_name`, `tenant_for_api_token`). Parameters are `p_{name}`.
- **The database explains itself** (gfc's catalog, inside Postgres): every table has `$table->comment()`, every column that needs a word has `->comment()` (not a `//`), every package function has `COMMENT ON FUNCTION`. A buyer opening the database in any tool reads what each part is for.
- **A refusal from the database has an `ERRCODE`** and a sentence a person understands: `23514` a rule (check), `23503` a wrong reference, `23P01` an overlap. `DatabaseRefusal` turns it into an error toast (screens) or a 409 (API) with that sentence, never a 500.
- **One product for every clinic.** What a clinic gets is data: ask `clinic_has(Feature::X)` (or route middleware `feature:x`), never a clinic id, name or specialty. A specialty is a row; a new clinical table carries `specialty_id` and `RowLevelSecurity::clinical()` (docs/DATABASE.md, Specialties and features).
- **Parameters are named `p_{what}`** (`p_list`, `p_code`), so a parameter never reads like a column.
- **The app works as its runtime login**, where RLS applies; only migrations and seeds run as the owner (docs/DATABASE.md §2). A query that must see every clinic goes through a `SECURITY DEFINER` package function or the platform connection, never through the owner login.

## 3a. Nothing hardcoded

No list of values, label or clinic setting is written into PHP, Vue or Blade. Each has one home:

| What | Where | Read with | Example |
|---|---|---|---|
| A list clinics pick from (reasons, relationships, languages, specialties, phone types …) | `constants` / `constant_details` | `constants('list')`, `constant_codes()`, `constant_name()` | cancellation reasons |
| A value the **code branches on** | PHP enum (label + colour in the enum) | `enum_options(Enum::class)`, `badge($enum)` | `AppointmentStatus`, `Actor`, `BlockType` |
| A clinic setting (a number or a switch) | `organizations.settings` (later a settings screen) | the organization model | hold minutes, reminder hours |
| An app-wide setting | `config/*.php` + `.env` | `config('ui.index.per_page')` | page size |
| Something the clinic creates | its own table | Eloquent | appointment types, visit reasons, providers |

Why enums are not in `constants`: a clinic could rename or delete "confirmed" and booking would break. Everything the code does not depend on goes in `constants`, so a clinic can change it without a release.

Vue pages never hold option lists: the controller sends them as props (`'reasons' => constants('cancellation_reasons')`).

## 3a-bis. Built for volume from day one

Every screen and query is designed for a busy clinic (thousands of patients, hundreds of items a day, dozens of providers), not for the demo data. Before a screen ships, ask "what does this look like with 100× the rows?":

- **Never load a whole table.** Lists are paginated (`Inertia::scroll` + `simplePaginate`, or `->limit()` for look-ups); `->get()` only on a set the query itself bounds (one day, one patient, one visit).
- **Dense rows, details beside them.** A list that people work through (inbox, queues) is one line per item with a detail pane, not cards; counts per tab tell the size of the work at a glance.
- **Find, don't scroll:** every list has search and filters (POSTed, kept in the session); long option lists are `<SearchSelect>`, not checkbox walls.
- **Urgent things never get buried** by volume: pinned above any tab or filter.
- **Several people at once:** work items can be claimed, so two people never do the same one; repeated actions can be done in bulk.
- **Background work in chunks** (`chunkById`, bounded batches); no query per row in a loop (eager load, or one query grouped in PHP).
- **Indexes for every filter and sort** a list offers (a composite index starting with `organization_id`).

## 3b. Keep it simple

Write the plainest code that does the job today. Add a layer only for a real need you have now, not one that might come later.

| Don't | Do |
|---|---|
| `json_encode($x, JSON_PRETTY_PRINT \| …)` or a wrapper around it | `json_encode($x)`, `response()->json($x)` |
| Repository + interface + service per model | `Patient::query()->…` |
| A DTO per request | `$request->validated()` |
| An interface with one implementation | A class. Add the interface when a second one exists |
| `try/catch` around everything | Catch only what you handle (e.g. `23P01` double booking → 409) |
| Checks for cases the database already forbids | Trust the constraints |
| Comments that repeat the code | Comment only a non-obvious *why* |
| Config keys for values that never change | A constant in the code |
| TypeScript, Pinia, a router, extra Vue libraries | Plain `<script setup>` JS, props, `useForm` |

**General helpers** go in `app/helpers.php` (snake_case functions), and only once two or more places need them. Check Laravel first: `str()`, `Str::`, `Arr::`, `data_get()`, `now()`, `collect()`, `Number::currency()`. Related helpers that belong together go in a static class in `app/Support/`. Current helpers: `badge($enum)`, `enum_options(Enum::class)`, `phone_format($e164)`, and the lookup lists (gfc's `get_list()`):

```php
'reasons' => constants('cancellation_reasons'),                        // [{value, label}] for a <select>
'reason' => ['required', Rule::in(constant_codes('cancellation_reasons'))],
constant_name('languages', $patient->preferred_language);              // "Spanish"
```

A value is an **enum** when the code branches on it, and a **constant list** when it is only shown and picked (see docs/DATABASE.md §5.8).

**Front-end helpers** live in `resources/js/helpers.js` (`import { get_data, success_msg } from '@/helpers'`). They are the Vue version of the gfc project's `ajax.js`:

| gfc (jQuery) | Here | Notes |
|---|---|---|
| `get_data(url, data, cb, type)` | `await get_data(url, data)` | POST + JSON by default, returns a Promise. Shows the error and re-throws; `error.errors` holds Laravel 422 errors |
| `get_dataWithOutLoading` | `get_data(url, data, { loading: false })` | |
| `showLoading` / `HideLoading` | Inertia progress bar (automatic) | |
| `Unauthorized(status)` | built into `get_data` (401/403/419/422/500) | |
| `success_msg` / `danger_msg` / `warning_msg` / `info_msg` | same names, `(message, title?, { duration, sound })` | Toasts with a short sound (`resources/js/toast.js`); hover pauses; pass `{ sound: false }` for a silent one. Server flashes (`->with('success', …)`) show the same way |
| `num_format(n)` | `num_format(n, decimals = 2)` | plus `money(cents)` |
| `ajax_insert_update(form)`, `ajax_delete`, `clearForm` | Inertia `useForm()` (`form.post`, `form.delete`, `form.reset()`) | Pages and forms use Inertia, not `get_data` |
| `ajax_pager`, `ajax_pager_data` | `<IndexTable>` (Inertia infinite scroll) | |

Use `get_data` for small JSON calls inside a page (a look-up, options for a select, a status check), never for page navigation or full forms.

## 4. Front-end (Inertia + Vue 3)

- **Pages are Vue, the shell is Blade.** `resources/views/app.blade.php` renders the sidebar, header and footer (server-rendered, so the menu and the user are right on first paint), and each page is a Vue component rendered inside it. Controllers return `Inertia::render('patients/Index', [...])`.
- Sidebar links are normal links (full page load, so the active item is always right). Inside a module, use Inertia `<Link>` and `useForm`.
- Every screen has one layout: `<AppPage title breadcrumbs>` (browser title, the breadcrumb bar, flash messages), then `<Card title>` with its buttons on the right of the card header (`#actions`), then the card body. The page has no header or buttons of its own: a button belongs to the card it acts on, and context goes in the body (`<p class="card-intro">` in a flush card, `<p class="form-note">` otherwise). Settings pages get theirs from `<SettingsLayout>`. `FrontendConventionsTest` checks it.
- Shared props (every page): `errors`, `flash`. Keep the list short; it ships with every response. (`settingsNav` is sent on Settings routes only.)
- **Settings** (`/settings`): a home (setup checklist, how each page is set), its own menu and search (`App\Support\Settings\SettingsMap`), one page per subject in `<SettingsLayout>` with `<SettingsSection>`s, a `<SaveBar>` that shows only on a change, and `<SettingsHistory>`. To add a setting: a typed column on `organization_settings` (default and CHECK in the migration), its field in the page's `SettingsPageRequest` (`FIELDS` + rules) and page, its words in `SettingsMap` so search finds it, and an `effect` line saying when a change applies. Read it with `OrganizationSettings::current()` (or `::for($organizationId)` where the clinic is explicit). Pages save through `SaveSettings`: only their own fields, refused if someone saved the same page meanwhile, with a value history. Anything that weakens protection asks for a confirmation; a phone that must work (crisis alerts) is saved only after a test text reached it.
- Styles: Bootstrap (grid, utilities, dropdowns, form controls), built by Vite from `resources/css/bootstrap.scss` with only the parts and utility groups we use (a class from a part not imported there does not exist: import the part or add the utility group there first), plus our own `resources/css/app.css`, which is the whole look. It holds only `@import`s, in cascade order: `base/` (tokens, light/dark, type, tones), `shell/` (the frame), `components/` (one file per component or family), `pages/` (one per page or area); the build makes one stylesheet of them. Put a rule in the file of the component or page it styles, add a new file at its place in the list, and delete rules a change leaves unused (`UnusedCssTest` fails on a class used nowhere). No admin-theme stylesheet. Theme Bootstrap components through their CSS variables (`--bs-btn-*`), not `!important`; `!important` is only for third-party widgets (flatpickr) and Bootstrap utilities that use it themselves.
- Imports use the `@` alias for `resources/js` (`import Card from '@/components/Card.vue'`).
- Icons: Tabler (`ti ti-*`) in pages, from `@tabler/icons` (pinned version). The `tabler-icons` plugin in `vite.config.js` builds CSS for only the names the code uses (Vue, Blade, PHP); an unknown name fails the build, so pick names from `node_modules/@tabler/icons/icons`. The shell (header) uses the line icons of `<x-icon name="…">` (one stroke weight, crisp at any size); add a new one there.
- Colours: use Bootstrap contextual classes (`primary`, `success`, …) or `tone-*` so they follow the design tokens.
- Focus: every page and form puts `v-autofocus` on the field people use first (the search on index pages, the first field of a form). Never the HTML `autofocus` attribute: it only works on a full page load. Skipped on touch screens. After a failed submit, move focus to the first field with an error.
- Modals: always `<Modal v-model title subtitle icon size>` (`sm` | `md` | `lg` | `xl`; full screen on phones). Slots: `#toolbar` (search / tabs that stay visible), body, `#footer`, `#actions`. Esc, × and a click outside close it; `v-autofocus` picks the field that gets focus (else the first field).
- Modals never show stale data: on `@opened` reload the data it shows (`router.reload({ only: [...] })`), on `@closed` clear anything typed and not saved.
- Parent → child screens: the parents are an index page (filters, figures, `<IndexTable clickable @row-click>`), the children open in an xl modal and are edited in place. Reference: Settings → Lookup lists.
- Every list screen has filters (search + the fields that matter), even short ones.
- Cards: always `<Card>` (Noor np-card pattern: tinted header, icon chip, title, subtitle, actions). Never hand-write `.card` markup.
- Font: Plus Jakarta Sans, self-hosted via `@fontsource-variable/plus-jakarta-sans` (no external font requests: HIPAA).
- Required fields: `<FilterField required>` puts a red * after the label (read out as "required"); match the request's `required` rules. Leave "(optional)" off a field in a form that marks its required ones.
- Dates: always `<DateInput v-model="form.date_of_birth" max-date="today" />` (flatpickr), never `<input type="date">`. Staff see `MM/DD/YYYY`, the model holds `YYYY-MM-DD`. `FrontendConventionsTest` fails on a native date field.
- Status pills: the server sends `badge($enum)` for any enum implementing `App\Contracts\HasBadge`, the page renders `<StatusBadge :status="row.status" />`.
- Avatars (shell): `<x-avatar :user="$user" />`.
- Branding: `<x-brand-logo />` in Blade and `<BrandLogo>` in Vue, both inlined from `resources/images/brand/` (mark.svg: the head of Pulse, the mascot; wordmark.svg: the drawn "vistora"). The mark, `Mascot.vue` and the wordmark's dot share one palette: sky #5aa9e6 / #2f7fc1 (cap, headset; `--brand-accent` in CSS), screen #12185a, eyes #9fd3ff, shell #f4f6ff, mic #ff6b81. The primary blue is #1e3a8a (`--primary-rgb`). Never retype the name in a font or swap in an icon. Fixed-colour exports for email and documents are in `public/brand/`; favicons are `public/favicon.svg`, `favicon.ico` and `apple-touch-icon.png`.

## 4b. Index pages (same pattern as Noor's list pages)

Every list screen is built from the same pieces. Reference implementation: Patients
(`PatientController@index`, `App\Filters\PatientFilter`, `PatientResource`, `resources/js/pages/patients/Index.vue`).

```
<AppPage title>                          breadcrumb bar: home › … › this page
  <Card class="index-card" title subtitle flush>
    <template #actions> New … / Export </template>   the card header: title on one side, buttons on the other
    <IndexFilters :filters>              compact panel: labelled fields, Search and Clear, then a rule (useIndexFilters)
      <FilterField label for :error> …   one labelled field each; nothing applies until Search / Enter
    <IndexFigures :items>                optional strip of key numbers ("Total 200 · Active 133")
    <IndexTable data="patients" :rows :total noun :columns :filtered @clear>
      <template #row="{ row }"> <td>…</td> </template>
                                         infinite scroll, empty state, "Showing 200 of 1,234 …"
```

Design rules (see the header of `resources/css/app.css`):

- Neutral greys carry the interface; the accent marks actions, focus and selection. Colour means something (status, deltas, data), never decoration.
- Tables are the main way to read data: number columns are `{ label, numeric: true }` and their cells `class="num"` (right-aligned, tabular figures); the row's name is `cell-main`, a second line `cell-sub`. Status is `<StatusBadge>` (dot + label).
- Headline numbers: `<div class="kpi-row">` of `<KpiTile label value delta trend hint>` (a delta always names its period). One `hero-figure` at most per page.
- Buttons: always `<ActionButton action="…">` (search, save, restore, enable, confirm, check-in, complete, add, clear, cancel, close, edit, open, copy, download, renew, move-up, move-down, previous, next, today, delete, suspend, disable, no-show, cancel-visit). The action fixes the colour and icon: blue = do/confirm, green = add, grey = secondary, red = remove/switch off. Need a new action? Add it to `ACTIONS` in `components/ActionButton.vue`, never a hand-made `.btn` in a page.
- Breadcrumbs: pass the page's parents to `<AppPage :breadcrumbs>` (`{ label, url }`, or `{ label }` for a section such as Settings); `<Breadcrumbs>` draws home › parents › this page, on every page inside the app (a top page shows home › this page). A parent is a page or a menu dropdown (:Visits, :People), never a menu category (Main, Administration). The sidebar menu comes from `config/navigation.php` through `App\Support\Navigation` (only built and permitted entries).
- Card and modal headers: the title (and actions) only, no description; put context in the body (`<p class="form-note">`).
- Dropdowns: a list that comes from the database and grows (plans, providers, payers, clinics) or has more than ~7 options is a `<SearchSelect>` (searchable, the select2 role; Choices.js from `public/theme/libs`). Short fixed lists (statuses, time zones) stay a plain `<select class="form-select">`.
- Charts: `components/charts` (`ColumnChart`, `BarList`, `Meter`, `Sparkline`). Each chart has a title, a legend from two series up, a tooltip on hover/focus and a table view; series colours are `--series-1` / `--series-2` only. Two measures with different units get two charts, never two axes.

Backend rules:

- **Filters**: one `App\Filters\{Model}Filter` per resource extending `QueryFilter`: `rules()` + one camelCase method per field. Model uses the `Filterable` trait: `Model::query()->filter($filters)`.
- **No browser cache**: every web response is sent with `Cache-Control: no-store, private`, so the back button or a shared computer never shows patient data from memory.
- **Filters are POSTed and kept in the session** (`{resource}.filter` route → `Filter::remember()` → redirect to index). Never use GET query strings for filters: search terms are often PHI.
- **Batch size**: `config('ui.index.per_page')` (200 by default, env `UI_INDEX_PER_PAGE`). Use `simplePaginate()` with a stable order ending in `id`.
- **Infinite scroll**: `Inertia::scroll(fn () => XResource::collection($query->simplePaginate(...)))->matchOn('data.ulid')`. Only that prop is reloaded on scroll; make the other heavy props closures (`'total' => fn () => …`) so they aren't recomputed. Use page numbers, not `cursorPaginate()`: a cursor encodes sort values (e.g. last names) into the URL.
- Every row has a `ulid`, the row key, so the scroll never shows a row twice.

## 5. Data & security (HIPAA)

- Sign-in security: failed sign-ins are limited per account + device, per device and per account (`LoginRequest::LIMITS`); every attempt is audited. Passwords follow one policy, `Password::defaults()` (AppServiceProvider: 12+ characters, mixed case, a number, not in a known breach); never write another rule. Sessions are encrypted and HTTPS-only in production. After 30 idle minutes the screen locks (`session.lock_after`, `ScreenLock` + `EnsureScreenUnlocked`, the overlay `components/auth/ScreenLock.vue`): only the password opens it, 5 wrong ones sign out, and "Keep me signed in" (12 hours, `auth.guards.web.remember`) waits while it is locked. After 60 idle minutes the session ends (`session.lifetime`). Signing out goes through `Actions\Auth\SignOut`, and every tab follows (`resources/js/session.js`). `SecurityHeaders` sends the CSP: an inline `<script>` needs `nonce="{{ Vite::cspNonce() }}"`, and inline event handlers (`onclick=`) are not allowed.
- Two-step verification (optional for everyone, Account → Sign-in security): a 6-digit code from an authenticator app after the password (`App\Services\TwoFactorService`, TOTP). The key is stored encrypted, each code works once, wrong codes pause after 5 and are audited; recovery codes are kept as hashes and work once; "Trust this device" is a signed cookie for 30 days that ends when the key changes. Turning it off or making new recovery codes asks for the password again. Every sign-in ends in `App\Actions\Auth\CompleteSignIn`.
- Access: clinic routes run inside `['auth', 'tenant']` (the clinic comes from the signed-in user's memberships). Each page or action needs a permission from `App\Enums\Permission`: route middleware `can:patients.view`, `@can` in Blade, `'can'` on a menu item in `config/navigation.php`. Built-in roles live in `App\Actions\Access\InstallSystemRoles`.
- Public pages (no account): the booking page `/book/{clinic}` (middleware `booking`) and the private link in a visit text `/v/{token}` (middleware `patient-link`). Each finds its clinic through a `SECURITY DEFINER` database function, so RLS still holds; nothing about the patient goes in their URLs.
- Texts to patients go through `App\Actions\Messages\TextPatient` (only to a number they allowed texts on; the message is kept encrypted). `SMS_DRIVER=log` sends nothing and logs no PHI. Scheduled work for every clinic is a `ClinicChore` (reminders, queued texts, holds, overdue and escalated requests, key pruning): its command queues one `RunClinicChore` job per clinic, so clinics run side by side and one clinic's failure never holds up another. A new chore is a case on the enum, never another loop over clinics. Needs the scheduler (`php artisan schedule:work` or cron) and a queue worker.
- What the SMS provider posts comes to `/api/sms/inbound` (patients' texts: `ReceiveText`) and `/api/sms/status` (delivery reports: `RecordDeliveryReport`). Provider details stay behind `App\Services\Sms\SmsWebhooks` (signature, field names); a provider that posts its own way (Twilio, signed with each clinic's own token) is one class bound in `AppServiceProvider` as `sms-webhooks.{name}`, with its routes under `/api/sms/{name}/*` (`sms-webhook:inbound,{name}`). The clinic is found by a database function (`tenant_for_inbound_number`, `tenant_for_sent_text`), never by a query across clinics. STOP / START / HELP are only ever whole-text keywords; set `SMS_PROVIDER_ANSWERS_KEYWORDS=true` when the provider confirms them itself.
- Every email to a client goes through `App\Services\Mail\ClinicMailbox::send(organizationId, to, mailable)`: from the clinic's own mailbox once it is on (Settings → Email), from Vistora while none is, never from Vistora in place of a paused one. How a mailbox is reached (`MailboxTransports`: its SMTP server with a password, or signed in with Google / Microsoft through an `OAuthMailbox`: `GmailApi`, `MicrosoftMailApi`) and what its errors mean (`MailboxError`: the account, later, this message) stay behind those classes; providers it recognises are in `config/mailboxes.php`. Emails to staff (alerts, invitations) still go from Vistora.
- Pulse inside Vistora (texts) calls the model through `App\Services\Pulse\PulseModel` only (the official `anthropic-ai/sdk`; the account needs a BAA). When the clinic turns it on (Settings → Patient texts) and a clinician approved the crisis rules, `TextWithPulse` converses with patients who text, using the same tools as on a call (`RunAgentTool`, logged the same way); anything that goes wrong hands the patient to a person. Otherwise texts go to the inbox and are still read for a crisis (`ReadTextForCrisis` → `TriageText`). A crisis text follows the crisis-call path (an `sms` conversation handed off with a red flag, the clinician alerted), so every place that looks for a recent crisis sees it. Model calls run in queued jobs (`app/Jobs`) that carry ids only: production needs a queue worker (`php artisan queue:work`).
- A patient's texts live in `patient_messages` (linked to their task or their conversation with Pulse), never copied into task comments; comments are notes. A person texts back from the inbox (`ReplyByText`): Pulse then steps aside for that number while the task is open. STOP / START / HELP are `TextKeyword`; consent by text is `ChangeTextConsent`.
- Client lists come in through Settings → Import clients: `ReadImportFile` (rows kept encrypted, the file not stored) → `CheckPatientImport` (column matching remembered per source system; every row ready, failed or skipped with why) → `ImportPatients` in a queued job (batches, one transaction each). The old system's id is a patient identifier (never an external_reference: a patient's ids are encrypted and blind-indexed). Texts only where the list says the client agreed. Chart numbers come from `Support\Patients\Mrn`.
- The team is managed in Settings → Staff & roles (`InviteStaff`, `ChangeStaffAccess`): invitations use the `invites` password broker (7 days); a member is turned off, never deleted; the clinic always keeps someone with staff.manage.
- A client's stage (Clients → Journey: new inquiry, first visit booked, in care, due a follow-up, ended care) is `ClientStage`, read from their visits every time and never stored. "Due a follow-up" is `Patient::dueFollowUp` (the clinic's `follow_up_after_days`); the chart and the journey use that one rule. How a client found the clinic is `patients.referral_source` (the clinic's `referral_sources` list), set on the chart, asked when booking online, or read from an imported list (unknown words become "Other" with a note).
- Reaching a client is an inbox task (`follow_up_outreach`, in Call back): `ReachOutToClient` from Patients → Journey, or `QueueClientFollowUps` each morning (Settings → Booking: `follow_up_to_inbox`). One open follow-up per client; a text from them joins it (`TextToInbox::openTaskOf`); booking a visit any way closes it (`BookAppointment::booked`). Care ends with a reason (`EndCare`: the clinic's `ended_care_reasons`; visits still ahead are refused unless the person ticks to cancel them too, as the client's cancellations; the chart turns inactive; ended from an inbox item, that item closes with the reason) and resumes with `ResumeCare`. People who reached out but have no chart are counted on Journey's inquiries (`notOnFile`) and worked in the inbox. Journey's reports (funnel, where clients come from, why they leave) are read straight from patients and visits.
- A report over many clients counts their visits with a subquery built on the model (`Appointment::query()->whereColumn('appointments.patient_id', 'patients.id')`), never raw SQL: the clinic's scope in it is what lets Postgres use the `(organization_id, patient_id, …)` index (raw subqueries read every visit for every client: 37 s at 30,000 clients). Lazy props (`fn () =>`) for anything an infinite-scroll reload doesn't need.
- "Book visit" from a chart or the inbox opens the calendar with `?book={patient ulid}`: the booking starts with the client, their provider and their usual visit type. Times offered never start in the past, for staff too.
- Progress notes (`progress_notes`, one per visit, content encrypted) are for whoever has `notes.write` (providers, admins; never the front desk); only the visit's provider writes and signs (`NoteAuthor`), or anyone with notes.write when that provider has no sign-in. A draft is saved as it's typed (`SaveNote`); `SignNote` needs every section of its `NoteFormat`, completes a visit still marked confirmed, and makes the note final: a database trigger refuses any later change or delete, and what comes after is an addendum (`progress_note_addenda`, append-only). "Notes to write" is `Appointment::needsNote` (held visits from the clinic's `notes_from`, no signed note). The editor saves to the visit it was opened for, never another (a sign moves to the next note with a full page load). An AI draft (`DraftNote`, off until the clinic turns on `ai_note_drafts`) sends only the provider's own lines, with the client's names taken out, through `PulseModel::decide` (structured output, one field per section); it rewrites and adds nothing; the note keeps `ai_drafted`, and the send is in the audit trail (export).
- A late cancellation is stamped when it happens (`appointments.is_late_cancellation`, set by `ChangeAppointmentStatus` from the clinic's window at that moment); counts and reports read the stamp, never today's setting. A move to another time is not a cancellation (`isMove`).
- The calendar has a day view (a column per provider) and a provider's week (a column per day, a weekend day only when worked or booked); on a phone both are a list. Privacy mode (initials) is a per-device choice in local storage.
- "Due within n hours" for something a person answers is working time: `BusinessClock::dueWithin()` (a text at night is due the next morning).
- Times texted instead of a callback (`TextOpenTimes`, picked from `TimesToOffer`): the front desk previews and sends the exact times; each is checked again under a lock per clinic and never offered while another patient's open link holds it. One open link per task: a new offer, or the task closing any other way, ends the old one (`Task::closeOpenOffers`). The patient's pick is re-checked and booked as `patient_link` under the clinic's rules. A caller is never linked to a chart automatically (`CallerMatcher` only suggests; a person confirms).
- Who a caller is: name and date of birth only *identify* (they can be bought from a breach; caller ID can be spoofed). Before Pulse shows or changes visits, `KnowsTheCaller::confirmedPatient` applies the clinic's `identity_check` (`IdentityCheck`) to the `RiskSignal`s `CallerRisk` saw: a code texted to the phone **on the chart** (`SendVerificationCode` / `CheckVerificationCode`; never to a number the caller gives; hash only; the file keeps the text without the code). Details that match an existing chart book for it but never unlock it. The front desk gets the same signals and the same code on a callback.
- Visit approval: a visit type's `ApprovalPolicy` says which bookings by Pulse or online wait for the clinic; `DecideApproval` is the one place that decides (at booking and at `confirm_hold`). "New patients only" approves at once only when every `ApprovalCheck` passes (confirmed caller, active chart, seen within the clinic's months by the same provider, no crisis lately, under the upcoming limit; the numbers are the clinic's, Settings → Booking); the checks are kept on the visit (`approval_checks`) and the reason (`auto_approved_because`, never a user). Nothing is approved without `AvailabilityService::whyNotOpen` (that exact time, the visit not counted as busy); a time that can't be kept is answered with other times (`OfferOtherTimes`). Online bookings always wait: details that match a chart prove nothing. A request is a `booking_approval` task on its visit (`VisitRequestTask`: open while it waits, its `due_at` the deadline; done with what happened, including approvals by the rules), so the inbox handles it like any task; `appointments.hold_expires_at` is only Pulse's short hold. One no one answers in time is answered by `appointments:answer-overdue-requests` as the clinic chose (`UnansweredRequest`). Moving a visit goes through `MoveAppointment`: it keeps its approval with the same provider and type, and a move that needs approval leaves the old visit confirmed until it's answered.
- Texts to patients go through `TextPatient`: `politely` for what the clinic sends on its own (reminders, answers by its rules: held until its texting hours, `messages:send-queued`), `mustReach` for answers that change what the patient expects (a decline, a cancellation: when a text can't reach them, `CallInstead` opens a call task with the words). A text a person or Pulse causes during a conversation goes at once. Times computed in the clinic's zone are stored in UTC.
- A visit leaving "requested" any way closes its request task (`ChangeAppointmentStatus`); an answer with its own wording closes the task first. Requests within the hour of their deadline are raised once (`EscalateRequests`, `tasks.escalated_at`) and the clinic's `request_alert_phone` gets a count, never patient details.
- Online booking confirms the number before booking (`SendBookingCode` / `CheckBookingCode`, codes on `verification_codes.phone_hash`; the proof lives in the session for `BookOnlineRequest::PROOF_MINUTES`); a number has at most `online_request_limit` requests waiting. A chart only matches online when its phone is the confirmed number, so a returning patient booking online passes `ApprovalCheck::ConfirmedCaller` like a confirmed caller.
- Duplicate charts are merged only by a person (Patients → Possible duplicates, `MergePatients`): what's in use moves to the chart kept, history (messages, consents, audit) stays on the merged chart, which is linked (`merged_into_patient_id`) and soft-deleted. A new table with `patient_id` must be added to `MergePatients::MOVES` or `::STAYS` (`MergePatientsTest` fails otherwise); a foreign key that ties a row to its visit's patient is deferrable so a merge can move both.
- Rate limits: name each purpose in `AppServiceProvider::RATE_LIMITS` and use `throttle:{name}`; never `throttle:N,1` (Laravel counts those per IP across all routes, so one purpose uses up another's allowance).
- Working time: `BusinessClock` counts hours in a location's office hours (`location_hours`, edited on the location; a new one starts Mon–Fri 9–5), skipping its closures; use it for anything "within N hours" the front desk must act on (request deadlines). Time off (Administration → Time off) is the clinic's own closures (picked from `UsHolidays` or added) and providers' time off; it never cancels a visit: `VisitsInTimeOff` lists the visits booked on it and hands them to the inbox to move.
- Pulse (the AI receptionist, a separate service) calls `/api/v1/agent/*` with a clinic's bearer token (`php artisan pulse:token {clinic}`; middleware `api-client:agent`). Rules every endpoint follows:
  - **One tool, one class** in `App\Services\Pulse\Tools` (named by `AgentTool`). A tool declares its arguments once with `Param`, which gives both the validation rules and the JSON Schema Pulse's model gets from `GET /api/v1/agent/tools`; never write a tool's rules by hand. Tools enforce every rule (identity before any patient data, `can_agent_book`, licenses, own visits only) and turn a domain refusal into `ToolDenied('code', 'message')`. Domain work that is more than the tool (handoffs) lives in an Action.
  - **Shapes**: success is `{"data": …}` (Resources in `Http/Resources/Agent`); every error is `{"error": {"code", "message", "details"?, "request_id"}}` (`App\Http\Responses\ApiError`, registered for `api/*`). Branch on `code`, never on `message`. Raise HTTP errors with `ApiProblem(status, 'code', 'message')`. Nothing internal leaves on a 500.
  - **Writes need an `Idempotency-Key`** (middleware `idempotent`): reserved before the work, replayed on a retry, 409 while the first is still running, freed on a 5xx; kept 24 hours (`api:prune-idempotency-keys`).
  - **Rate limit per token** (`throttle:pulse`), never per IP: all clinics share Pulse's servers.
  - Every request has an `X-Request-Id` (in the response, the error body and the logs). Every tool call is logged in `agent_tool_calls` (ok / denied / error).
  - Held times expire after 5 minutes (`appointments:expire-holds`, every minute). Pulse takes no live calls until a clinician approved every crisis rule (Settings → Pulse safety; `clinic_info.safety_ready`); a crisis handoff texts the clinic's urgent-alert phone.
- Platform console routes (`/platform`, middleware `platform`) are for platform staff only, use the platform database connection and never read patient tables.

- Every tenant-owned table has `organization_id`, the `BelongsToOrganization` trait, and a Postgres RLS policy.
- Clinical records use `SoftDeletes`; signed notes are immutable (addenda only).
- Sensitive fields use the `encrypted` cast.
- Never log PHI. Never put PHI in URLs, query strings or third-party metadata.

## 6. Quality gates

- Format: `vendor/bin/pint`
- Tests: PHPUnit (`php artisan test --parallel --processes=2`). Every Action and every API endpoint has a feature test, including a cross-tenant isolation test.
- Rule tests that must stay green: `DatabaseDesignRulesTest` (schema), `BackendConventionsTest` (PHP and the packages), `FrontendConventionsTest` (Vue), `ModelRelationsTest` (models against the schema).
- Commits: small, one concern each, imperative message (`Add appointment booking action`).
