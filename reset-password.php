<?php
require_once __DIR__ . '/config/init.php';
use App\Database;
use App\NotificationService;

$db = new Database();
$conn = $db->getConnection();

$smsEnabled = true;
try {
    $stmtSms = $conn->query("SELECT setting_value FROM clinic_settings WHERE setting_key = 'sms_enabled'");
    $val = $stmtSms->fetchColumn();
    if ($val === '0') $smsEnabled = false;
} catch (\Exception $e) {}

$email = $_GET['email'] ?? ($_POST['email'] ?? '');
$error = '';
$success = '';
$codeSentMsg = '';

// Check if user exists
$user = null;
if ($email) {
    $stmt = $conn->prepare("SELECT id, name, phone FROM users WHERE email = ? AND is_active = 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(\PDO::FETCH_ASSOC);
    if (!$user) {
        header("Location: forgot-password.php");
        exit;
    }
} else {
    header("Location: forgot-password.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'reset';

    if ($action === 'send_code') {
        $method = $_POST['method'] ?? 'email';
        $code = sprintf("%06d", mt_rand(1, 999999));
        $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        
        $stmt = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$email, $code, $expires]);

        $message = "Your ClinicFlow password reset code is: {$code}. It expires in 15 minutes.";

        $sent = false;
        if ($method === 'sms' && !empty($user['phone'])) {
            $sent = NotificationService::sendSMS($user['phone'], $message, null, $conn);
            if (!$sent) $error = "Failed to send SMS: " . NotificationService::$lastError;
        } else {
            $sent = NotificationService::sendPasswordResetCode($email, $user['name'] ?? 'Staff Member', $code, $conn);
            if (!$sent) $error = "Failed to send Email: " . NotificationService::$lastError;
        }

        if ($sent) {
            $codeSentMsg = "Your 6-digit code has been sent via " . strtoupper($method) . "!";
        }
    } 
    elseif ($action === 'reset') {
        $code = trim($_POST['code'] ?? '');
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($newPassword !== $confirmPassword) {
            $error = "New passwords do not match.";
        } elseif (strlen($newPassword) < 8) {
            $error = "Password must be at least 8 characters.";
        } else {
            // Verify code
            $stmt = $conn->prepare("SELECT id, expires_at FROM password_resets WHERE email = ? AND token = ? ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$email, $code]);
            $reset = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($reset) {
                if (strtotime($reset['expires_at']) > time()) {
                    // Valid code, update password
                    $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
                    $stmt->execute([$hashed, $email]);

                    // Delete used token
                    $stmt = $conn->prepare("DELETE FROM password_resets WHERE id = ?");
                    $stmt->execute([$reset['id']]);

                    $success = "Password successfully updated! You may now login.";
                } else {
                    $error = "This code has expired. Please request a new one.";
                }
            } else {
                $error = "Invalid reset code. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Verify Code - Clinic PRM</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script>
        tailwind.config = { theme: { extend: { colors: { primary: "#006c49", "on-primary": "#ffffff", background: "#f7f9fb", surface: "#ffffff", "surface-variant": "#e0e3e5", "on-surface": "#191c1e", "on-surface-variant": "#3c4a42", error: "#ba1a1a", "error-container": "#ffdad6", success: "#006c49", "success-container": "#6ffbbe" }, fontFamily: { body: ["Inter"], display: ["Manrope"] } } } }
    </script>
</head>
<body class="bg-background text-on-surface font-body h-screen flex items-center justify-center relative overflow-hidden">
    <div class="absolute inset-0 opacity-10 pointer-events-none" style="background-image: radial-gradient(circle at 2px 2px, rgba(0,108,73,0.4) 1px, transparent 0); background-size: 24px 24px;"></div>
    
    <div class="w-full max-w-md bg-surface rounded-xl shadow-2xl p-8 relative z-10 border border-surface-variant">
        <h1 class="text-3xl font-display font-bold text-primary mb-2 text-center">Verify & Reset</h1>
        
        <?php if($error): ?>
            <div class="bg-error-container text-error p-3 rounded-lg mb-4 text-sm text-center font-medium"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if($success): ?>
            <div class="bg-success-container/30 text-success p-4 rounded-lg mb-4 text-sm text-center font-medium"><?php echo htmlspecialchars($success); ?></div>
            <a href="login.php" class="block w-full text-center bg-primary text-on-primary py-3 rounded-lg font-semibold hover:bg-primary/90 transition-colors shadow-md mt-4">Go to Login</a>
        <?php else: ?>
            
            <div class="mb-6 p-4 bg-surface-container-low border border-surface-variant rounded-xl text-center">
                <p class="text-sm font-bold text-on-surface mb-3">Where should we send your reset code?</p>
                <div class="flex gap-2 justify-center">
                    <form method="POST" action="reset-password.php" class="flex-1">
                        <input type="hidden" name="action" value="send_code">
                        <input type="hidden" name="method" value="email">
                        <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
                        <button type="submit" onclick="this.innerHTML='<span class=\'animate-pulse\'>Sending...</span>'" class="w-full py-2 bg-white border border-surface-variant hover:border-primary rounded-lg text-xs font-semibold text-primary transition-colors shadow-sm">
                            Send via Email<br><span class="text-on-surface-variant font-normal"><?php echo htmlspecialchars($email); ?></span>
                        </button>
                    </form>
                    <?php if(!empty($user['phone']) && $smsEnabled): ?>
                    <form method="POST" action="reset-password.php" class="flex-1">
                        <input type="hidden" name="action" value="send_code">
                        <input type="hidden" name="method" value="sms">
                        <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
                        <button type="submit" onclick="this.innerHTML='<span class=\'animate-pulse\'>Sending...</span>'" class="w-full py-2 bg-white border border-surface-variant hover:border-primary rounded-lg text-xs font-semibold text-primary transition-colors shadow-sm">
                            Send via SMS<br><span class="text-on-surface-variant font-normal">******<?php echo substr($user['phone'], -4); ?></span>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if($codeSentMsg): ?>
                <div class="bg-success-container/30 text-success p-3 rounded-lg mb-6 text-sm text-center font-medium flex items-center justify-center gap-2"><span class="material-symbols-outlined text-[18px]">check_circle</span> <?php echo htmlspecialchars($codeSentMsg); ?></div>
            <?php endif; ?>

            <form method="POST" action="reset-password.php" class="flex flex-col gap-4">
                <input type="hidden" name="action" value="reset">
                <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
                
                <div>
                    <label class="block text-sm font-semibold mb-1">Enter 6-Digit Code</label>
                    <input type="text" name="code" required class="w-full px-4 py-2 border border-surface-variant rounded-lg focus:outline-none focus:border-primary text-center tracking-widest text-xl font-mono" placeholder="123456" maxlength="6" value="<?php echo htmlspecialchars($_POST['code'] ?? ''); ?>">
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1">New Password</label>
                    <input type="password" name="new_password" required minlength="8" class="w-full px-4 py-2 border border-surface-variant rounded-lg focus:outline-none focus:border-primary" placeholder="••••••••">
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1">Confirm New Password</label>
                    <input type="password" name="confirm_password" required minlength="8" class="w-full px-4 py-2 border border-surface-variant rounded-lg focus:outline-none focus:border-primary" placeholder="••••••••">
                </div>

                <button type="submit" class="w-full bg-primary text-on-primary py-3 rounded-lg font-semibold hover:bg-primary/90 transition-colors shadow-md mt-2">Verify & Reset Password</button>
            </form>
            
            <div class="mt-8 text-center flex flex-col gap-2">
                <a href="login.php" class="text-sm text-on-surface-variant hover:text-primary transition-colors">Cancel</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
