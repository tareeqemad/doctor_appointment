# Vistora

Multi-tenant SaaS for US medical clinics: appointment scheduling, patient records and an AI booking agent.

> Status: early development. Implemented so far: sign-in with roles and multi-clinic choice, the clinic
> dashboard, Patients and Lookup lists, the platform console (clinics, plans, subscriptions) and a demo clinic.
> Next: appointments, the AI agent, encounters.

## Stack

| Layer | Choice |
|---|---|
| Backend | Laravel 13, PHP 8.4+ |
| Database | PostgreSQL 15+ only (Row Level Security, exclusion constraints). Design: [docs/DATABASE.md](docs/DATABASE.md) |
| Front-end | Inertia.js + Vue 3 pages inside a Blade shell, Bootstrap 5 + our own design system (`resources/css/app.css`), Vite |
| UI libraries | Plus Jakarta Sans (self-hosted), Tabler icons, flatpickr, Choices.js |
| AI agent | Python service calling this app's API (planned) |

## Getting started

Create the databases once (PostgreSQL 15+, `btree_gist` ships with Postgres):

```sql
CREATE ROLE app_migrator LOGIN PASSWORD 'secret' CREATEROLE;
CREATE DATABASE clinic_desk OWNER app_migrator;
CREATE DATABASE clinic_desk_testing OWNER app_migrator;   -- used by php artisan test
```

After the first `php artisan migrate` (it creates the `app_runtime` role), create the app's runtime login as `app_migrator`; RLS applies to it (docs/DATABASE.md §2):

```sql
CREATE ROLE vistora_app LOGIN PASSWORD 'another-secret' IN ROLE app_runtime;
```

```bash
composer install
npm install
cp .env.example .env           # set DB_PASSWORD (vistora_app) and DB_MIGRATOR_PASSWORD (app_migrator)
php artisan key:generate
php artisan migrate --seed     # synthetic patients only, never real PHI
npm run build                  # or: npm run dev
php artisan serve
```

Open http://localhost:8000.

## Tests

```bash
php artisan test
vendor/bin/pint                # code style
```

## Project conventions

Read [docs/CONVENTIONS.md](docs/CONVENTIONS.md) before adding code: naming, folder structure,
the index-page pattern (filters, infinite scroll) and HIPAA rules (no PHI in URLs or logs).
