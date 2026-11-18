<?php
// php scripts/seed_demo.php — LOCAL DEMO DATA ONLY. Creates two demo clinics with
// admin/doctor/staff users (password: "password", same as the original database.sql seed).
//   demo-eye     : ophthalmology (original eye-clinic workflow)
//   demo-dental  : dental + general practice (multi-specialty)
require __DIR__ . '/_bootstrap.php';
use App\TenantProvisioner; use App\Tenant;
TenantProvisioner::platformInstall();
$demos = [
    ['Demo Eye Clinic', 'demo-eye', ['ophthalmology'], 'demo-eye.test'],
    ['Demo Smile & Family Clinic', 'demo-dental', ['dental', 'general_practice'], 'demo-dental.test'],
];
foreach ($demos as [$name, $slug, $specs, $domain]) {
    $t = Tenant::findBySlug($slug) ?: TenantProvisioner::createTenant([
        'name' => $name, 'slug' => $slug, 'clinic_type' => $specs[0], 'specialties' => $specs,
        'modules' => Tenant::DEFAULT_MODULES, 'admin_name' => 'Clinic Admin',
        'admin_email' => "admin@{$domain}", 'admin_password' => 'password',
    ]);
    $db = TenantProvisioner::tenantDb($t['db_name']);
    $ins = $db->prepare("INSERT IGNORE INTO users (role, name, email, password, is_active) VALUES (?,?,?,?,1)");
    $ins->execute(['doctor', 'Dr. Demo', "doctor@{$domain}", password_hash('password', PASSWORD_DEFAULT)]);
    $ins->execute(['staff', 'Front Desk', "staff@{$domain}", password_hash('password', PASSWORD_DEFAULT)]);
    echo "{$slug}: admin@{$domain}, doctor@{$domain}, staff@{$domain}\n";
}
