<?php
// Adopt an existing single-clinic database (e.g. the original eye clinic) as a tenant.
// Keeps all data; only additive migrations (new columns/tables) are applied.
// php scripts/register_existing.php --name="Brita Eye View" --slug=brita --db=clinic_prm [--specialties=ophthalmology]
require __DIR__ . '/_bootstrap.php';
$a = cli_args();
foreach (['name', 'slug', 'db'] as $req) if (empty($a[$req])) { fwrite(STDERR, "Missing --{$req}\n"); exit(1); }
$specs = explode(',', $a['specialties'] ?? 'ophthalmology');
$mods = isset($a['modules']) ? explode(',', $a['modules']) : App\Tenant::DEFAULT_MODULES;
$t = App\TenantProvisioner::registerExisting($a['name'], $a['slug'], $a['db'], $specs, $mods);
echo "Registered '{$t['name']}' as clinic code '{$t['slug']}' on database {$t['db_name']}.\n";
