<?php
// Run a cron job for every active clinic:  php cron/run_all.php wellness   (or birthdays)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/local.php';
require_once __DIR__ . '/../src/Platform.php';
$job = basename($argv[1] ?? '');
$script = __DIR__ . "/{$job}.php";
if (!$job || !is_file($script)) { fwrite(STDERR, "Usage: php cron/run_all.php <wellness|birthdays>\n"); exit(1); }
foreach (App\Platform::db()->query("SELECT slug FROM tenants WHERE status = 'active'") as $t) {
    echo "== {$t['slug']} ==\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' --tenant=' . escapeshellarg($t['slug']));
}
