<?php // Shown on public pages (kiosk, check-in) when no clinic has been chosen yet. ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Choose your clinic · ClinicFlow</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-4 font-sans">
  <form method="GET" class="w-full max-w-sm bg-white rounded-xl shadow-lg border border-slate-200 p-8 space-y-5">
    <div>
      <h1 class="text-2xl font-bold text-emerald-700">ClinicFlow</h1>
      <p class="text-slate-600 mt-1 text-sm">Enter the clinic code to open this clinic's kiosk.</p>
    </div>
    <?php if (!empty($_GET['clinic'])): ?>
      <p class="text-sm text-red-700 bg-red-50 rounded-lg p-3">No active clinic uses the code “<?php echo htmlspecialchars($_GET['clinic']); ?>”.</p>
    <?php endif; ?>
    <label class="block">
      <span class="text-sm font-semibold text-slate-800">Clinic code</span>
      <input name="clinic" required pattern="[a-z0-9-]{3,50}" autocapitalize="none" class="mt-1 w-full rounded-lg border-slate-300 px-4 py-2 border focus:border-emerald-600 focus:outline-none" placeholder="e.g. smile-dental">
    </label>
    <button class="w-full bg-emerald-700 hover:bg-emerald-800 text-white font-semibold py-2.5 rounded-lg">Continue</button>
    <p class="text-xs text-slate-500 text-center"><a class="hover:text-emerald-700" href="login.php">Staff login</a></p>
  </form>
</body></html>
