<?php
require_once __DIR__ . '/config/init.php';
use App\Database;

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'staff';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'change_password';
    
    if ($action === 'update_phone') {
        $db = new Database();
        $conn = $db->getConnection();
        $phone = trim($_POST['phone'] ?? '');
        $stmt = $conn->prepare("UPDATE users SET phone = ? WHERE id = ?");
        if ($stmt->execute([$phone, $userId])) {
            $message = "Phone number updated successfully.";
        } else {
            $error = "Failed to update phone number.";
        }
    } else {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $error = "All password fields are required.";
        } elseif ($newPassword !== $confirmPassword) {
            $error = "New passwords do not match.";
        } elseif (strlen($newPassword) < 8) {
            $error = "New password must be at least 8 characters long.";
        } else {
            $db = new Database();
            $conn = $db->getConnection();
            
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($user && password_verify($currentPassword, $user['password'])) {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $updateStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                if ($updateStmt->execute([$hashedPassword, $userId])) {
                    $message = "Your password has been changed successfully.";
                } else {
                    $error = "An error occurred while updating your password.";
                }
            } else {
                $error = "The current password you entered is incorrect.";
            }
        }
    }
}

// Fetch current phone
$db = new Database();
$conn = $db->getConnection();
$stmt = $conn->prepare("SELECT phone FROM users WHERE id = ?");
$stmt->execute([$userId]);
$currentUserInfo = $stmt->fetch(\PDO::FETCH_ASSOC);
$currentPhone = $currentUserInfo['phone'] ?? '';

// Determine back link based on role
$backLink = "login.php";
if ($role === 'doctor') {
    $backLink = "doctor/dashboard.php";
} elseif ($role === 'staff') {
    $backLink = "staff/dashboard.php";
} elseif ($role === 'admin') {
    $backLink = "admin/dashboard.php";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Change Password - Clinic PRM</title>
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
                        "error-container": "#ffdad6",
                        "success": "#146c2e",
                        "success-container": "#c4eed0"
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
                <span class="material-symbols-outlined text-primary text-4xl" style="font-variation-settings: 'FILL' 1;">key</span>
            </div>
            <h1 class="text-3xl font-display font-bold text-primary">Security & Profile</h1>
            <p class="text-on-surface-variant mt-2 text-center text-sm">Update your password or recovery phone number.</p>
        </div>

        <?php if(!empty($error)): ?>
            <div class="bg-error-container text-error p-3 rounded-lg mb-6 text-sm text-center font-medium">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if(!empty($message)): ?>
            <div class="bg-success-container text-success p-3 rounded-lg mb-6 text-sm text-center font-medium">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="flex flex-col gap-5 border-b border-surface-variant pb-6 mb-6">
            <input type="hidden" name="action" value="update_phone">
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1 flex items-center justify-between">
                    Recovery Phone (SMS OTP)
                    <span class="text-[10px] bg-secondary-container text-on-secondary-container px-2 py-0.5 rounded font-bold uppercase tracking-wider">New</span>
                </label>
                <div class="flex gap-2">
                    <input type="text" name="phone" value="<?php echo htmlspecialchars($currentPhone); ?>" class="flex-1 px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="0803...">
                    <button type="submit" class="px-4 py-2 bg-surface-variant text-on-surface-variant rounded-lg font-semibold hover:bg-surface-variant/80 transition-colors">Save</button>
                </div>
                <p class="text-xs text-on-surface-variant mt-1">Used for sending password reset codes.</p>
            </div>
        </form>

        <form method="POST" class="flex flex-col gap-5">
            <input type="hidden" name="action" value="change_password">
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1">Current Password</label>
                <input type="password" name="current_password" required class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="••••••••">
            </div>
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1">New Password</label>
                <input type="password" name="new_password" required minlength="8" class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="••••••••">
            </div>
            <div>
                <label class="block text-sm font-semibold text-on-surface mb-1">Confirm New Password</label>
                <input type="password" name="confirm_password" required minlength="8" class="w-full px-4 py-2 bg-background border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all" placeholder="••••••••">
            </div>
            <button type="submit" class="w-full mt-2 bg-primary text-on-primary py-3 rounded-lg font-semibold hover:bg-primary/90 transition-colors shadow-md">
                Update Password
            </button>
        </form>

        <div class="mt-8 text-center">
            <a href="<?php echo htmlspecialchars($backLink); ?>" class="text-sm text-primary hover:underline flex items-center justify-center gap-1">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                Back to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
