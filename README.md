# ClinicFlow

A multi-specialty, multi-tenant clinic platform for eye clinics, dental practices, general practice and multi-specialty centres. One codebase, a shared core and configurable **specialty packs**.

ClinicFlow started as a single eye-clinic system (MedQueue PRM). That eye-clinic workflow, including the ocular examination, eye SOAP templates and optical billing, is kept unchanged as the **Ophthalmology pack**.

## How it works

| Layer | What it contains | Where |
|---|---|---|
| Platform | Tenant registry: clinics, their specialties and modules | `clinicflow_platform` DB, `src/Platform.php`, `src/Tenant.php` |
| Core | Patients, kiosk, queue, triage/vitals, consultations, prescriptions, labs, billing, messaging, audit logs | each clinic's own DB (`cf_<slug>`) |
| Specialty packs | Clinical forms, built-in features, default price list | `packs/<code>/pack.json` |
| Tenant settings | Mode of operation, enabled specialties, modules | Admin → **Specialties & Modules** |

### Tenant isolation: one database per clinic
Every clinic gets its own MySQL database. `config/init.php` works out the clinic before any database connection opens, so every `App\Database` query runs against that clinic's data only. Even a query written without a filter cannot read another clinic's rows.

Order the clinic is resolved in: logged-in session → `--tenant=` (CLI) → `?clinic=` (kiosk) → `cf_clinic` cookie → `CF_DEFAULT_TENANT`. A logged-in session can never be switched to another clinic through a request parameter.

### Specialty packs
| Pack | Features |
|---|---|
| `ophthalmology` | Original ocular examination (VA, IOP, slit lamp, fundus, refraction), eye SOAP templates, optical services |
| `dental` | Interactive FDI tooth chart (permanent and primary teeth) with per-tooth conditions and procedures stored relationally in `dental_tooth_records`, plus a Dental Examination form and dental price list |
| `general_practice` | General Consultation form (history, examination, chronic-care programme, referral), plus GP price list |

To add a specialty, add `packs/<code>/pack.json`. Forms render automatically in the doctor's consultation screen, and fields tagged `"soap"` can be copied into the SOAP notes with **Add to SOAP**. Submissions are checked against the form schema and saved in `clinical_form_submissions`.

### Modules
`billing`, `pharmacy` and `lab` are working now. `inventory`, `insurance`, `portal`, `telemedicine` and `marketing` are registered toggles for later work. A disabled module is blocked on the server with `Tenant::requireModule()`, not just hidden from the menu.

## Setup (WAMP / XAMPP / cPanel)
1. Requires PHP 8.0+ and MySQL 5.7+ or MariaDB 10.3+.
2. `cp config/local.example.php config/local.php`, then set the DB credentials, `CF_BASE_URL` and SMTP.
3. Create the platform registry:
   ```bash
   php scripts/install.php
   ```
4. Create a clinic, either through the web at `/onboarding.php` or from the CLI:
   ```bash
   php scripts/create_tenant.php --name="Smile Dental" --slug=smile-dental --specialties=dental,general_practice --admin-email=admin@example.com --admin-password='change-me-now'
   ```
5. Optional local demo data (two clinics with test users; see the script for the logins):
   ```bash
   php scripts/seed_demo.php
   ```
6. To adopt an existing single-clinic database, such as the original `clinic_prm` eye clinic, without losing data (only additive columns and tables are applied):
   ```bash
   php scripts/register_existing.php --name="Brita Eye View" --slug=brita --db=clinic_prm --specialties=ophthalmology
   ```
7. After pulling new migrations, upgrade every clinic:
   ```bash
   php scripts/migrate_all.php
   ```
8. Cron jobs run per clinic:
   ```bash
   php cron/run_all.php wellness
   ```

Staff sign in at `/login.php` with **clinic code + email + password**. Each clinic's patient kiosk is `/index.php?clinic=<code>`.

## Security notes
- Secrets live only in `config/local.php`, which is git-ignored.
- `config/`, `database/`, `scripts/`, `packs/`, `src/`, `includes/` and `cron/` are denied over HTTP with `.htaccess`. Patient uploads are stored per clinic in `src/uploads/<slug>/` and served only through `file.php`, which checks the session and clinic and writes an audit log entry.
- Login regenerates the session ID, and cookies are HttpOnly with SameSite=Lax.
- Patient health data is sensitive personal data under the Nigeria Data Protection Act 2023. See `docs/ROADMAP.md` for the remaining compliance work (consent capture, retention, encryption at rest).

## Repository layout
```
admin/ doctor/ staff/ api/   role portals and JSON endpoints (from the original app)
config/init.php              bootstrap + tenant resolution
src/                         Platform, Tenant, TenantProvisioner, SpecialtyPacks, SpecialtyFormService
packs/<code>/pack.json       specialty packs
partials/specialty_forms.php pack forms + dental chart UI
database/platform/           platform registry schema
database/tenant/             000 base schema (original eye clinic) + numbered migrations
scripts/                     CLI: install, create_tenant, register_existing, migrate_all, seed_demo
scripts/legacy/              old one-off maintenance scripts (not web-accessible)
docs/                        architecture + roadmap
```
