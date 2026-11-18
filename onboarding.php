<?php
/**
 * Clinic signup & onboarding — creates a new tenant (own database) with its
 * chosen mode of operation, specialty packs and modules.
 */
define('CF_NO_TENANT', true);
require_once __DIR__ . '/config/init.php';
require_once __DIR__ . '/src/TenantProvisioner.php';
use App\SpecialtyPacks;
use App\Tenant;
use App\TenantProvisioner;

if (!defined('CF_ALLOW_SIGNUP') || !CF_ALLOW_SIGNUP) {
    http_response_code(404);
    exit('Clinic signup is disabled on this installation.');
}

if (empty($_SESSION['cf_csrf'])) $_SESSION['cf_csrf'] = bin2hex(random_bytes(16));
$packs  = SpecialtyPacks::all();
$errors = [];
$old    = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['cf_csrf'], $_POST['csrf'] ?? '')) $errors[] = 'Your session expired. Please submit again.';

    $mode = $_POST['clinic_type'] ?? '';
    $specialties = $mode === 'multi_specialty'
        ? array_values(array_intersect((array)($_POST['specialties'] ?? []), array_keys($packs)))
        : (isset($packs[$mode]) ? [$mode] : []);
    $name  = trim($_POST['name'] ?? '');
    $slug  = strtolower(trim($_POST['slug'] ?? ''));
    $email = trim($_POST['admin_email'] ?? '');
    $pass  = $_POST['admin_password'] ?? '';

    if ($name === '' || mb_strlen($name) > 200)       $errors[] = 'Enter the clinic name.';
    if (!Tenant::validSlug($slug))                    $errors[] = 'Clinic code must be 3–50 characters: lowercase letters, numbers and dashes.';
    if (!$specialties)                                $errors[] = $mode === 'multi_specialty' ? 'Pick at least two specialties for a multi-specialty clinic.' : 'Choose your mode of operation.';
    if ($mode === 'multi_specialty' && count($specialties) < 2) $errors[] = 'A multi-specialty clinic needs at least two specialties.';
    if (trim($_POST['admin_name'] ?? '') === '')      $errors[] = 'Enter the administrator name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))   $errors[] = 'Enter a valid administrator email.';
    if (strlen($pass) < 8)                            $errors[] = 'Password must be at least 8 characters.';
    if ($pass !== ($_POST['admin_password_confirm'] ?? '')) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        try {
            $tenant = TenantProvisioner::createTenant([
                'name' => $name, 'slug' => $slug, 'clinic_type' => $mode,
                'specialties' => $specialties,
                'modules' => array_values(array_intersect((array)($_POST['modules'] ?? []), array_keys(Tenant::MODULES))),
                'admin_name' => $_POST['admin_name'], 'admin_email' => $email, 'admin_password' => $pass,
                'contact_phone' => trim($_POST['contact_phone'] ?? ''),
                'currency' => in_array($_POST['currency'] ?? 'NGN', ['NGN', 'GHS', 'KES', 'USD', 'GBP', 'ZAR'], true) ? $_POST['currency'] : 'NGN',
                'currency_symbol' => ['NGN' => '₦', 'GHS' => 'GH₵', 'KES' => 'KSh', 'USD' => '$', 'GBP' => '£', 'ZAR' => 'R'][$_POST['currency'] ?? 'NGN'] ?? '₦',
            ]);
            unset($_SESSION['cf_csrf']);
            header('Location: login.php?clinic=' . urlencode($tenant['slug']) . '&welcome=1');
            exit;
        } catch (\InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        } catch (\Throwable $e) {
            error_log('Onboarding failed: ' . $e->getMessage());
            $errors[] = 'We could not create the clinic right now. Please try again.';
        }
    }
}
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$selMode = $old['clinic_type'] ?? 'ophthalmology';
$selSpecs = (array)($old['specialties'] ?? []);
$selMods = $_SERVER['REQUEST_METHOD'] === 'POST' ? (array)($old['modules'] ?? []) : Tenant::DEFAULT_MODULES;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Set up your clinic · ClinicFlow</title>
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet"/>
<style>
  body{font-family:Inter,sans-serif} h1,h2{font-family:Manrope,sans-serif}
  .mode input:checked + div{border-color:#006c49;background:#ecfdf5;box-shadow:0 0 0 1px #006c49}
  .chip input:checked + span{background:#006c49;color:#fff;border-color:#006c49}
</style>
</head>
<body class="bg-[#f7f9fb] text-slate-900 min-h-screen">
<div class="max-w-4xl mx-auto px-4 py-10">
  <div class="flex items-center gap-3 mb-8">
    <span class="material-symbols-outlined text-[#006c49] text-4xl" style="font-variation-settings:'FILL' 1">local_hospital</span>
    <div>
      <h1 class="text-3xl font-extrabold text-[#006c49]">Set up ClinicFlow</h1>
      <p class="text-slate-600">One platform for eye clinics, dental practices, general practice and multi-specialty centres.</p>
    </div>
  </div>

  <?php if ($errors): ?>
  <div class="mb-6 rounded-lg bg-red-50 border border-red-200 p-4 text-sm text-red-800">
    <p class="font-semibold mb-1">Please fix the following:</p>
    <ul class="list-disc ml-5"><?php foreach ($errors as $e) echo '<li>' . $h($e) . '</li>'; ?></ul>
  </div>
  <?php endif; ?>

  <form method="POST" class="space-y-8" id="onb">
    <input type="hidden" name="csrf" value="<?php echo $h($_SESSION['cf_csrf']); ?>">

    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
      <h2 class="text-lg font-bold mb-4">1. Clinic details</h2>
      <div class="grid sm:grid-cols-2 gap-4">
        <label class="block sm:col-span-2"><span class="text-sm font-semibold">Clinic name</span>
          <input name="name" id="name" required maxlength="200" value="<?php echo $h($old['name'] ?? ''); ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. Brightsmile Dental Centre"></label>
        <label class="block"><span class="text-sm font-semibold">Clinic code</span>
          <input name="slug" id="slug" required pattern="[a-z0-9][a-z0-9-]{1,48}[a-z0-9]" value="<?php echo $h($old['slug'] ?? ''); ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono" placeholder="brightsmile">
          <span class="text-xs text-slate-500">Staff type this to sign in. Lowercase letters, numbers, dashes.</span></label>
        <label class="block"><span class="text-sm font-semibold">Currency</span>
          <select name="currency" class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (['NGN' => 'Nigerian Naira (₦)', 'GHS' => 'Ghanaian Cedi (GH₵)', 'KES' => 'Kenyan Shilling (KSh)', 'ZAR' => 'South African Rand (R)', 'USD' => 'US Dollar ($)', 'GBP' => 'British Pound (£)'] as $c => $l): ?>
              <option value="<?php echo $c; ?>" <?php echo ($old['currency'] ?? 'NGN') === $c ? 'selected' : ''; ?>><?php echo $l; ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="block"><span class="text-sm font-semibold">Clinic phone</span>
          <input name="contact_phone" value="<?php echo $h($old['contact_phone'] ?? ''); ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="+234…"></label>
      </div>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
      <h2 class="text-lg font-bold mb-1">2. Mode of operation</h2>
      <p class="text-sm text-slate-600 mb-4">This switches on the matching specialty pack — clinical forms, price list and workflow. You can add more specialties later.</p>
      <div class="grid sm:grid-cols-2 gap-3">
        <?php foreach ($packs as $code => $p): ?>
        <label class="mode cursor-pointer">
          <input type="radio" name="clinic_type" value="<?php echo $h($code); ?>" class="sr-only" <?php echo $selMode === $code ? 'checked' : ''; ?>>
          <div class="h-full rounded-xl border-2 border-slate-200 p-4 flex gap-3 transition">
            <span class="material-symbols-outlined text-[#006c49] text-3xl"><?php echo $h($p['icon'] ?? 'medical_services'); ?></span>
            <div><p class="font-bold"><?php echo $h($p['name']); ?></p><p class="text-sm text-slate-600"><?php echo $h($p['description'] ?? ''); ?></p></div>
          </div>
        </label>
        <?php endforeach; ?>
        <label class="mode cursor-pointer">
          <input type="radio" name="clinic_type" value="multi_specialty" class="sr-only" <?php echo $selMode === 'multi_specialty' ? 'checked' : ''; ?>>
          <div class="h-full rounded-xl border-2 border-slate-200 p-4 flex gap-3 transition">
            <span class="material-symbols-outlined text-[#006c49] text-3xl">diversity_3</span>
            <div><p class="font-bold">Multi-specialty centre</p><p class="text-sm text-slate-600">Run several specialties under one clinic, sharing patients, queue and billing.</p></div>
          </div>
        </label>
      </div>
      <div id="multiBox" class="mt-4 <?php echo $selMode === 'multi_specialty' ? '' : 'hidden'; ?>">
        <p class="text-sm font-semibold mb-2">Specialties offered</p>
        <div class="flex flex-wrap gap-2">
          <?php foreach ($packs as $code => $p): ?>
          <label class="chip cursor-pointer"><input type="checkbox" name="specialties[]" value="<?php echo $h($code); ?>" class="sr-only" <?php echo in_array($code, $selSpecs, true) ? 'checked' : ''; ?>>
            <span class="inline-block px-3 py-1.5 rounded-full border border-slate-300 text-sm"><?php echo $h($p['short'] ?? $p['name']); ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
      <h2 class="text-lg font-bold mb-1">3. Modules</h2>
      <p class="text-sm text-slate-600 mb-4">Enable what you use today. Everything can be changed later in Settings.</p>
      <div class="grid sm:grid-cols-2 gap-2">
        <?php foreach (Tenant::MODULES as $code => $label): ?>
        <label class="flex items-center gap-3 rounded-lg border border-slate-200 px-3 py-2">
          <input type="checkbox" name="modules[]" value="<?php echo $code; ?>" class="rounded text-[#006c49]" <?php echo in_array($code, $selMods, true) ? 'checked' : ''; ?>>
          <span class="text-sm"><?php echo $h($label); ?></span>
          <?php if (!in_array($code, ['billing', 'pharmacy', 'lab'], true)): ?><span class="ml-auto text-[11px] uppercase tracking-wide text-slate-400">coming soon</span><?php endif; ?>
        </label>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
      <h2 class="text-lg font-bold mb-4">4. Clinic administrator</h2>
      <div class="grid sm:grid-cols-2 gap-4">
        <label class="block"><span class="text-sm font-semibold">Full name</span>
          <input name="admin_name" required value="<?php echo $h($old['admin_name'] ?? ''); ?>" class="mt-1 w-full rounded-lg border-slate-300"></label>
        <label class="block"><span class="text-sm font-semibold">Email</span>
          <input type="email" name="admin_email" required value="<?php echo $h($old['admin_email'] ?? ''); ?>" class="mt-1 w-full rounded-lg border-slate-300"></label>
        <label class="block"><span class="text-sm font-semibold">Password</span>
          <input type="password" name="admin_password" required minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300"></label>
        <label class="block"><span class="text-sm font-semibold">Confirm password</span>
          <input type="password" name="admin_password_confirm" required minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300"></label>
      </div>
      <p class="text-xs text-slate-500 mt-4">Patient data is stored in a database dedicated to your clinic. You are responsible for obtaining patient consent under the Nigeria Data Protection Act 2023 (or your local law).</p>
    </section>

    <div class="flex items-center justify-between">
      <a href="login.php" class="text-sm text-slate-600 hover:text-[#006c49]">Already set up? Sign in</a>
      <button class="bg-[#006c49] hover:bg-[#00573a] text-white font-semibold px-6 py-3 rounded-lg shadow">Create my clinic</button>
    </div>
  </form>
</div>
<script>
  const slug = document.getElementById('slug'), name = document.getElementById('name');
  let slugEdited = slug.value !== '';
  slug.addEventListener('input', () => slugEdited = true);
  name.addEventListener('input', () => {
    if (slugEdited) return;
    slug.value = name.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 50);
  });
  document.querySelectorAll('input[name=clinic_type]').forEach(r => r.addEventListener('change', () => {
    document.getElementById('multiBox').classList.toggle('hidden', r.value !== 'multi_specialty' || !r.checked);
  }));
</script>
</body>
</html>
