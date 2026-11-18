<?php
// php scripts/create_tenant.php --name="Smile Dental" --slug=smile-dental --specialties=dental,general_practice
//        --admin-name="Dr Ada" --admin-email=ada@example.com --admin-password=secret [--modules=billing,pharmacy,lab]
require __DIR__ . '/_bootstrap.php';
$a = cli_args();
foreach (['name', 'slug', 'specialties', 'admin-email', 'admin-password'] as $req) {
    if (empty($a[$req])) { fwrite(STDERR, "Missing --{$req}\n"); exit(1); }
}
$specs = explode(',', $a['specialties']);
$t = App\TenantProvisioner::createTenant([
    'name' => $a['name'], 'slug' => $a['slug'], 'clinic_type' => $specs[0], 'specialties' => $specs,
    'modules' => isset($a['modules']) ? explode(',', $a['modules']) : App\Tenant::DEFAULT_MODULES,
    'admin_name' => $a['admin-name'] ?? 'Clinic Admin', 'admin_email' => $a['admin-email'], 'admin_password' => $a['admin-password'],
]);
echo "Created clinic '{$t['name']}' (code: {$t['slug']}, database: {$t['db_name']}).\n";
