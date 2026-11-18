# Continue building ClinicFlow

Paste this prompt into a new Claude Code session opened in `C:\wamp\www\clinicflow`:

---

Continue building ClinicFlow, the multi-specialty, multi-tenant clinic platform in this repo (PHP 8 + MySQL on WAMP, served at http://localhost/clinicflow).

Read `README.md` and `docs/ROADMAP.md` first. Key facts:
- Isolation is **database per clinic**. `config/init.php` resolves the tenant (`src/Tenant.php`) before `App\Database` connects. The registry is in `clinicflow_platform`, and each clinic has its own `cf_<slug>` DB.
- Specialty packs live in `packs/<code>/pack.json`. Forms render in `partials/specialty_forms.php`. Data is saved by `src/SpecialtyFormService.php`, called from `api/doctor_actions.php`.
- The original eye-clinic workflow (ocular exam in `doctor/dashboard.php`, gated by the `ocular_exam` feature) must keep working unchanged.
- Schema changes go in a new numbered file in `database/tenant/` (additive only). Apply them with `php scripts/migrate_all.php` (PHP binary: `C:\wamp\bin\php\php8.1.13\php.exe`).
- Demo clinics come from `php scripts/seed_demo.php`: `demo-eye` and `demo-dental`. Test logins are in that script.
- Never commit `config/local.php`, uploads or DB dumps.

Next tasks, in order (tick them off in docs/ROADMAP.md as you go):
1. Render the `specialty` block from `api/visit_summary.php` (form fields + dental teeth) in `staff/dashboard.php` and `admin/patient_view.php`, and show the patient's dental chart history on the patient page.
2. Per-tooth billing: when a visit has `dental_tooth_records.procedure_code`, offer those procedures as invoice lines in `staff/billing.php`, priced from `services`.
3. Platform super-admin console (`platform/` folder, separate login from `CF_PLATFORM_ADMINS` in config/local.php): list, suspend and archive tenants, and see their specialties and modules.
4. Expand staff roles beyond admin/doctor/staff (nurse, pharmacist, lab_scientist, accountant, receptionist) with least-privilege checks.
5. Add CSRF protection to all legacy POST endpoints, plus login rate limiting.

Verify each change in the browser against both demo clinics, then commit with a clear message.

---
