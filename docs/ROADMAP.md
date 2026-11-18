# ClinicFlow Roadmap & Progress

Status key: ✅ done · 🟡 partial · ⬜ not started

## Phase 1: Platform foundation
- ✅ Multi-tenant architecture (database per clinic, platform registry, tenant resolution, CLI provisioning)
- ✅ Clinic signup and onboarding (`onboarding.php`): mode of operation, specialties, modules, admin account
- ✅ Specialty selection and module settings (Admin → Specialties & Modules), with server-side module guards
- ✅ Specialty packs: Ophthalmology (original eye workflow kept), Dental (tooth chart and exam), General Practice
- ✅ Configurable clinical forms (`clinical_form_templates` / `clinical_form_submissions`, rendered from pack JSON)
- ✅ Per-clinic uploads served through an authorised `file.php`
- ✅ Adopt an existing eye-clinic DB (`scripts/register_existing.php`)
- 🟡 Show specialty form data in the visit summary UI: the API returns `specialty` from `api/visit_summary.php`, but `staff/dashboard.php` and `admin/patient_view.php` do not render it yet
- ⬜ Platform super-admin console (list, suspend and archive tenants; usage)
- ⬜ Configurable appointment types, durations, staff roles (nurse, pharmacist, lab, accountant, receptionist)
- ⬜ Advanced scheduling: resources (rooms, chairs, equipment), buffers, waitlist, conflict detection
- ⬜ Patient portal (separate patient auth)
- ⬜ Online payments (Paystack/Flutterwave), receipts, per-tooth billing from dental chart procedures
- ⬜ Branding per clinic (logo and colours in portal, receipts and emails)

## Phase 2: Clinical depth
- ⬜ Dental treatment-plan builder (multi-visit, cost estimate, consent) and dental recall
- ⬜ Optical dispensing workflow (glasses/contact-lens order → collected)
- ⬜ Allergy-aware e-prescribing (structured allergies table, interaction checks)
- ⬜ Lab workflow states (collected → received → validated → released), critical-result alerts
- ⬜ Inventory and procurement module
- ⬜ Telemedicine (consent-based, recording off by default)
- ⬜ More packs: pediatrics (growth charts, immunisation), dermatology (body map), physiotherapy (session packages)
- ⬜ Form builder UI for clinic-defined custom forms (`source = 'custom'`)

## Phase 3: Scale and interoperability
- ⬜ REST API with OAuth2/JWT, then FHIR mappings (Patient, Appointment, Encounter, Observation, MedicationRequest)
- ⬜ Multi-location support per tenant
- ⬜ Specialty dashboards and BI
- ⬜ Automation engine (reminders, recalls, follow-ups)
- ⬜ Mobile apps

## Security and compliance backlog
- ⬜ CSRF tokens on all legacy POST endpoints (only onboarding and specialties have them now)
- ⬜ Rate limiting on login and onboarding
- ⬜ Consent records (treatment, telemedicine, data sharing, marketing)
- ⬜ Soft-delete usage in the UI (`deleted_at` columns exist; legacy deletes still hard-delete)
- ⬜ Encryption at rest for uploads and backups, retention policies, immutable audit trail
- ⬜ Automated tenant-isolation tests
- ⬜ Convert legacy MyISAM tables to InnoDB (transactions and FKs)
- ⬜ `reset-password.php` flow review (currently reached by email address alone)
