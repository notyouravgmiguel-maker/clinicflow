<?php
require_once __DIR__ . '/config/init.php';
use App\Database;

$db = new Database();
$conn = $db->getConnection();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if ($email) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND is_active = 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            header("Location: reset-password.php?email=" . urlencode($email));
            exit;
        } else {
            $error = "No active account found with that email.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Forgot Password - Clinic PRM</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script>
        tailwind.config = { theme: { extend: { colors: { primary: "#006c49", "on-primary": "#ffffff", background: "#f7f9fb", surface: "#ffffff", "surface-variant": "#e0e3e5", "on-surface": "#191c1e", "on-surface-variant": "#3c4a42", error: "#ba1a1a", "error-container": "#ffdad6" }, fontFamily: { body: ["Inter"], display: ["Manrope"] } } } }
    </script>
</head>
<body class="bg-background text-on-surface font-body h-screen flex items-center justify-center relative overflow-hidden">
    <div class="absolute inset-0 opacity-10 pointer-events-none" style="background-image: radial-gradient(circle at 2px 2px, rgba(0,108,73,0.4) 1px, transparent 0); background-size: 24px 24px;"></div>
    
    <div class="w-full max-w-md bg-surface rounded-xl shadow-2xl p-8 relative z-10 border border-surface-variant">
        <h1 class="text-3xl font-display font-bold text-primary mb-2 text-center">Reset Password</h1>
        
        <?php if($error): ?>
            <div class="bg-error-container text-error p-3 rounded-lg mb-4 text-sm text-center font-medium"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <p class="text-sm text-on-surface-variant text-center mb-6">Enter your staff email to begin.</p>
        <form method="POST" class="flex flex-col gap-4">
            <input type="email" name="email" required class="w-full px-4 py-2 border border-surface-variant rounded-lg focus:outline-none focus:border-primary" placeholder="doctor@clinic.com">
            <button type="submit" class="w-full bg-primary text-on-primary py-3 rounded-lg font-semibold hover:bg-primary/90 transition-colors shadow-md">Next</button>
        </form>

        <div class="mt-8 text-center">
            <a href="login.php" class="text-sm text-primary hover:underline">Cancel & Return to Login</a>
        </div>
    </div>
</body>
</html>
