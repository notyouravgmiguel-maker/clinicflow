<?php
/**
 * Admin → Specialties & Modules
 * Lets a clinic add/remove specialty packs and switch modules on/off without
 * migrating to a different product. Changes are written to the platform registry.
 */
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../src/TenantProvisioner.php';
use App\Database;
use App\Platform;
use App\SpecialtyPacks;
use App\Tenant;
use App\TenantProvisioner;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}
if (empty($_SESSION['cf_csrf'])) $_SESSION['cf_csrf'] = bin2hex(random_bytes(16));

$conn  = (new Database())->getConnection();
$packs = SpecialtyPacks::all();
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['cf_csrf'], $_POST['csrf'] ?? '')) {
        $err = 'Session expired — please try again.';
    } else {
        $specs   = array_values(array_intersect((array)($_POST['specialties'] ?? []), array_keys($packs)));
        $primary = in_array($_POST['primary'] ?? '', $specs, true) ? $_POST['primary'] : ($specs[0] ?? null);
        $mods    = array_values(array_intersect((array)($_POST['modules'] ?? []), array_keys(Tenant::MODULES)));
        if (!$specs) {
            $err = 'At least one specialty must stay enabled.';
        } else {
            $before = array_keys(Tenant::specialties());
            TenantProvisioner::saveSpecialtiesAndModules(Tenant::id(), $specs, $primary, $mods);
            TenantProvisioner::seedFormTemplates($conn, $specs);
            // seed price list for newly-added specialties only
            $added = array_diff($specs, $before);
            $ins = $conn->prepare('INSERT INTO services (name, category, price) VALUES (?,?,?)');
            foreach ($added as $code) foreach ($packs[$code]['services'] ?? [] as $s) $ins->execute([$s['name'], $s['category'] ?? 'other', $s['price'] ?? 0]);

            Tenant::refresh();
            auditLog($conn, (int)$_SESSION['user_id'], 'update_specialties_modules', 'tenant', (int)Tenant::id(), ['specialties' => $specs, 'primary' => $primary, 'modules' => $mods]);
            Platform::audit(Tenant::id(), 'tenant:' . Tenant::slug() . ':user:' . (int)$_SESSION['user_id'], 'specialties_modules_updated', ['specialties' => $specs, 'modules' => $mods]);
            $msg = 'Saved. ' . ($added ? 'Added ' . implode(', ', array_map(fn($c) => $packs[$c]['short'] ?? $c, $added)) . ' with its forms and price list.' : '');
        }
    }
}
$enabled = Tenant::specialties();
$primaryCode = Tenant::primarySpecialty();
$mods = Tenant::modules();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Specialties &amp; Modules - Admin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <script>tailwind.config={theme:{extend:{colors:{"primary":"#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb","surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42","secondary-container":"#6df5e1","surface-container-low":"#f2f4f6","surface-container-highest":"#e0e3e5"}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex antialiased" style="font-family: 'Inter', sans-serif;">
<?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>
<main class="flex-1 md:ml-[280px] p-6 md:p-8 max-w-5xl">
    <h1 class="text-2xl font-bold" style="font-family:Manrope">Specialties &amp; Modules</h1>
    <p class="text-gray-600 mt-1 mb-6">Choose what <?php echo $h($GLOBALS['CLINIC']['name']); ?> offers. Turning a specialty on adds its clinical forms and price list; turning it off hides them but keeps every record already captured.</p>

    <?php if ($msg): ?><div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 p-3 text-sm"><?php echo $h($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-800 p-3 text-sm"><?php echo $h($err); ?></div><?php endif; ?>

    <form method="POST" class="space-y-6">
        <input type="hidden" name="csrf" value="<?php echo $h($_SESSION['cf_csrf']); ?>">
        <section class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-bold mb-4">Specialty packs</h2>
            <div class="space-y-3">
            <?php foreach ($packs as $code => $p): $on = isset($enabled[$code]); ?>
                <div class="flex items-start gap-4 rounded-lg border <?php echo $on ? 'border-emerald-300 bg-emerald-50/40' : 'border-gray-200'; ?> p-4">
                    <input type="checkbox" name="specialties[]" value="<?php echo $h($code); ?>" id="sp-<?php echo $h($code); ?>" class="mt-1 rounded text-primary" <?php echo $on ? 'checked' : ''; ?>>
                    <span class="material-symbols-outlined text-primary"><?php echo $h($p['icon'] ?? 'medical_services'); ?></span>
                    <label for="sp-<?php echo $h($code); ?>" class="flex-1 cursor-pointer">
                        <span class="font-semibold"><?php echo $h($p['name']); ?></span>
                        <span class="block text-sm text-gray-600"><?php echo $h($p['description'] ?? ''); ?></span>
                        <span class="block text-xs text-gray-500 mt-1"><?php echo count($p['forms'] ?? []); ?> form(s) · <?php echo count($p['services'] ?? []); ?> default services<?php echo !empty($p['features']) ? ' · ' . $h(implode(', ', $p['features'])) : ''; ?></span>
                    </label>
                    <label class="text-sm flex items-center gap-1 whitespace-nowrap"><input type="radio" name="primary" value="<?php echo $h($code); ?>" class="text-primary" <?php echo $primaryCode === $code ? 'checked' : ''; ?>> Primary</label>
                </div>
            <?php endforeach; ?>
            </div>
        </section>

        <section class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-bold mb-4">Modules</h2>
            <div class="grid sm:grid-cols-2 gap-2">
            <?php foreach (Tenant::MODULES as $code => $label): ?>
                <label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2">
                    <input type="checkbox" name="modules[]" value="<?php echo $code; ?>" class="rounded text-primary" <?php echo !empty($mods[$code]) ? 'checked' : ''; ?>>
                    <span class="text-sm"><?php echo $h($label); ?></span>
                    <?php if (!in_array($code, ['billing', 'pharmacy', 'lab'], true)): ?><span class="ml-auto text-[11px] uppercase tracking-wide text-gray-400">coming soon</span><?php endif; ?>
                </label>
            <?php endforeach; ?>
            </div>
        </section>

        <button class="bg-primary text-white font-semibold px-6 py-2.5 rounded-lg hover:opacity-90">Save changes</button>
        <p class="text-xs text-gray-500">Clinic code: <span class="font-mono"><?php echo $h(Tenant::slug()); ?></span> · Kiosk link: <span class="font-mono"><?php echo $h(CF_BASE_URL . '/index.php?clinic=' . Tenant::slug()); ?></span></p>
    </form>
</main>
</body>
</html>
