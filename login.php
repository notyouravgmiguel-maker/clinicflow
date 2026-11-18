<?php
define('CF_TENANT_OPTIONAL', true);
define('CF_LOGIN_PAGE', true);
require_once __DIR__ . '/config/init.php';
use App\Database;
use App\Tenant;

$tenant = Tenant::current();
$clinicCode = $tenant['slug'] ?? strtolower(trim($_REQUEST['clinic'] ?? ($_COOKIE['cf_clinic'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$tenant) {
    $error = "Unknown or inactive clinic code.";
    $_SERVER['REQUEST_METHOD'] = 'GET'; // skip credential check below
}

$smsEnabled = true;
if ($tenant) try {
    $dbInit = new Database();
    $connInit = $dbInit->getConnection();
    $stmtSms = $connInit->query("SELECT setting_value FROM clinic_settings WHERE setting_key = 'sms_enabled'");
    if ($stmtSms && $stmtSms->fetchColumn() === '0') $smsEnabled = false;
} catch (\Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare("SELECT id, name, role, password, is_active, phone, is_system FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(\PDO::FETCH_ASSOC);
    $alertPref = $_POST['alert_pref'] ?? 'email';

    if ($user && password_verify($password, $user['password'])) {
        if (!$user['is_active']) {
            $error = "Account is inactive.";
        } else {
            Tenant::bindSession($tenant);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['is_system'] = $user['is_system'];

            require_once __DIR__ . '/src/NotificationService.php';
            $msg = "A new login to your ClinicFlow account was detected just now.";
            
            if ($alertPref === 'sms' && !empty($user['phone'])) {
                \App\NotificationService::sendSMS($user['phone'], $msg, null, $conn);
            } else {
                $html = \App\NotificationService::buildEmailBody($user['name'], "New Login Detected", "<p>{$msg}</p>");
                \App\NotificationService::sendEmail($email, $user['name'], "New Login Detected", $html, null, $conn);
            }

            if ($user['role'] === 'doctor') {
                header("Location: doctor/dashboard.php");
            } elseif ($user['role'] === 'staff') {
                header("Location: staff/dashboard.php");
            } else {
                header("Location: admin/dashboard.php");
            }
            exit;
        }
    } else {
        $error = "Invalid credentials";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Staff Login - Clinic PRM</title>
    <link rel="manifest" href="<?php echo CF_BASE_URL; ?>/manifest.json">
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "primary": "#006c49",
                        "on-primary": "#ffffff",
                        "background": "#f7f9fb",
                        "surface": "#ffffff",
                        "surface-variant": "#e0e3e5",
                        "on-surface": "#191c1e",
                        "on-surface-variant": "#3c4a42",
                        "error": "#ba1a1a",
                        "error-container": "#ffdad6"
                    },
                    "fontFamily": {
                        "body": ["Inter"],
                        "display": ["Manrope"]
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-background text-on-surface font-body h-screen flex items-center justify-center relative overflow-hidden">
    <div class="absolute inset-0 opacity-10 pointer-events-none" style="background-image: radial-gradient(circle at 2px 2px, rgba(0,108,73,0.4) 1px, transparent 0); background-size: 24px 24px;"></div>
    
    <div class="w-full max-w-md bg-surface rounded-xl shadow-2xl p-8 relative z-10 border border-surface-variant">
        <div class="flex flex-col items-center mb-8">
            <div class="w-16 h-16 rounded-full bg-primary/10 flex items-center justify-center mb-4">
                <span class="material-symbols-outlined text-primary text-4xl" style="font-variation-settings: 'FILL' 1;">local_hospital</span>
            </div>
            <h1 class="text-3xl font-display font-bold text-primary">ClinicFlow</h1>
            <p class="text-on-surface-variant mt-2">Secure Staff Portal</p>
        </div>

        <?php if(!empty($error)): ?>
            <div class="bg-error-container text-error p-3 rounded-lg mb-6 text-sm text-center font-medium">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($_GET['welcome']) && $tenant): ?>
            <div class="bg-primary/10 text-primary p-3 rounded-lg mb-6 text-sm text-center font-medium">
                <?php echo htmlspecialchars($tenant['name']); ?> is ready. Sign in with the administrator account you just created.
            </div>
        <?php elseif (($_GET['reason'] ?? '') === 'clinic'): ?>
            <div class="bg-surface-variant text-on-surface p-3 rounded-lg mb-6 text-sm text-center">Enter your clinic code to continue.</div>
        <?php endif; ?>

        <form method="POST" class="flex flex-col gap-5">
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1">Clinic Code</label>
                <input type="text" name="clinic" required value="<?php echo htmlspecialchars($clinicCode); ?>" pattern="[a-z0-9-]{3,50}" autocapitalize="none" class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="e.g. smile-dental">
            </div>
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1">Email Address</label>
                <input type="email" name="email" required class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="doctor@clinic.com">
            </div>
            <div>
                <div class="flex justify-between items-center mb-1">
                    <label class="block text-sm font-semibold text-on-surface">Password</label>
                    <a href="forgot-password.php<?php echo $clinicCode ? '?clinic=' . urlencode($clinicCode) : ''; ?>" class="text-xs text-primary hover:underline font-medium">Forgot Password?</a>
                </div>
                <input type="password" name="password" required class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="••••••••">
            </div>
            <button type="submit" class="w-full mt-2 bg-primary text-on-primary py-3 rounded-lg font-semibold hover:bg-primary/90 transition-colors shadow-md">
                Sign In
            </button>
        </form>

        <div class="mt-8 text-center space-y-3">
            <?php if (defined('CF_ALLOW_SIGNUP') && CF_ALLOW_SIGNUP): ?>
            <a href="onboarding.php" class="text-sm text-on-surface-variant hover:text-primary block">New clinic? <span class="text-primary font-semibold">Set up ClinicFlow</span></a>
            <?php endif; ?>
            <a href="index.php<?php echo $clinicCode ? '?clinic=' . urlencode($clinicCode) : ''; ?>" class="text-sm text-primary hover:underline flex items-center justify-center gap-1">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                Back to Patient Kiosk
            </a>
        </div>
    </div>
    
    <script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function() {
            navigator.serviceWorker.register('<?php echo CF_BASE_URL; ?>/sw.js').then(function(registration) {
                console.log('SW registered with scope:', registration.scope);
            });
        });
    }
    </script>
</body>
</html>
