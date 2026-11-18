<?php
// php scripts/migrate_all.php — apply pending database/tenant/*.sql to every clinic.
require __DIR__ . '/_bootstrap.php';
App\TenantProvisioner::platformInstall();
foreach (App\Platform::db()->query("SELECT slug, db_name FROM tenants WHERE status <> 'archived'") as $t) {
    $applied = App\TenantProvisioner::migrate(App\TenantProvisioner::tenantDb($t['db_name']));
    echo str_pad($t['slug'], 30) . ($applied ? implode(', ', $applied) : 'up to date') . "\n";
}
