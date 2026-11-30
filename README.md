# Clinic Desk

Multi-tenant SaaS for US medical clinics: appointment scheduling, patient records and an AI booking agent.

> Status: early development. Implemented so far: admin layout (Nowa theme), dashboard, Patients index
> (filters, infinite scroll). Next: authentication, multi-tenancy, appointments, encounters.

## Stack

| Layer | Choice |
|---|---|
| Backend | Laravel 13, PHP 8.5 |
| Database | PostgreSQL (Row Level Security for tenant isolation). SQLite works for local development |
| Front-end | Blade components, Bootstrap 5 (Nowa admin theme), Vite |
| UI libraries | Plus Jakarta Sans (self-hosted), Tabler icons, flatpickr |
| AI agent | Python service calling this app's API (planned) |

## Getting started

```bash
composer install
npm install
cp .env.example .env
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
