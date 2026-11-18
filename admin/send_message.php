<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->query("SELECT id, first_name, last_name, phone, email FROM patients ORDER BY first_name ASC");
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Send Message - Admin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex antialiased">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-3xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold">Send Direct Message</h1>
                <p class="text-sm text-gray-600">Send custom SMS or Email to a patient</p>
            </div>

            <?php if(isset($_GET['success'])): ?>
                <div class="bg-green-100 text-green-800 p-4 rounded-lg flex items-center gap-2 font-semibold">
                    <span class="material-symbols-outlined">check_circle</span> Message sent successfully!
                </div>
            <?php endif; ?>
            <?php if(isset($_GET['error'])): ?>
                <div class="bg-red-100 text-red-800 p-4 rounded-lg flex items-center gap-2 font-semibold">
                    <span class="material-symbols-outlined">error</span> Error sending message. Ensure the patient has a valid email or phone on file.
                </div>
            <?php endif; ?>

            <div class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
                <form action="../api/admin_send_message.php" method="POST" class="space-y-4">
                    <div>
                        <label class="block text-sm font-semibold mb-1">Select Patient</label>
                        <select name="patient_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg outline-none focus:border-[#006c49]">
                            <option value="">Choose a patient...</option>
                            <?php foreach($patients as $p): ?>
                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name'] . ' (' . $p['phone'] . ' | ' . $p['email'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1">Message Channel</label>
                        <div class="flex gap-4"><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="send_sms" value="1" checked class="text-[#006c49] focus:ring-[#006c49] rounded w-4 h-4"> SMS</label><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="send_email" value="1" checked class="text-[#006c49] focus:ring-[#006c49] rounded w-4 h-4"> Email</label></div>
                    </div>
                    <div><label class="block text-sm font-semibold mb-1">Subject <span class="text-xs text-gray-500 font-normal">(Email only)</span></label><input type="text" name="subject" placeholder="Important Clinic Update" class="w-full px-3 py-2 border border-gray-300 rounded-lg outline-none focus:border-[#006c49]"></div>
                    <div><label class="block text-sm font-semibold mb-1">Message Body</label><textarea name="message" rows="5" required placeholder="Type your message here..." class="w-full px-3 py-2 border border-gray-300 rounded-lg outline-none focus:border-[#006c49]"></textarea><p class="text-xs text-gray-500 mt-1">For SMS, keep it concise.</p></div>
                    <div class="flex justify-end pt-2">
                        <button type="submit" class="bg-[#006c49] text-white px-6 py-2 rounded-lg font-semibold hover:bg-[#005a3c] transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-[20px]">send</span> Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</body>
</html>