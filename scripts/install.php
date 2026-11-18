<?php
// php scripts/install.php  — create/upgrade the platform registry database.
require __DIR__ . '/_bootstrap.php';
App\TenantProvisioner::platformInstall();
echo "Platform database '" . CF_PLATFORM_DB . "' is ready.\n";
