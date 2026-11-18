<?php
// Bootstrap for CLI scripts (no session, no tenant resolution).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/local.php';
require_once __DIR__ . '/../src/Platform.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/SpecialtyPacks.php';
require_once __DIR__ . '/../src/TenantProvisioner.php';

function cli_args(): array {
    $out = [];
    foreach (array_slice($GLOBALS['argv'], 1) as $a) {
        if (preg_match('/^--([a-z_-]+)=(.*)$/', $a, $m)) $out[$m[1]] = $m[2];
        elseif (strpos($a, '--') === 0) $out[substr($a, 2)] = true;
    }
    return $out;
}
