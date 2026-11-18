<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Fetch patients with upcoming birthdays (next 30 days)
$stmt = $conn->query("
    SELECT id, first_name, last_name, phone, email, dob,
           DATE_FORMAT(dob, '%M %d') as dob_fmt,
           DATEDIFF(
               DATE_ADD(dob, INTERVAL YEAR(CURRENT_DATE) - YEAR(dob) + IF(DAYOFYEAR(CURRENT_DATE) > DAYOFYEAR(dob),1,0) YEAR),
               CURRENT_DATE
           ) as days_until
    FROM patients
    WHERE dob IS NOT NULL
    HAVING days_until <= 30
    ORDER BY days_until ASC
");
$upcomingBirthdays = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Birthday Automation - Admin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex antialiased" style="font-family: 'Inter', sans-serif;">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>
    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-3xl font-bold font-['Manrope'] text-[#006c49]">Birthday Automation</h1>
                <p class="text-sm text-gray-600 mt-1">Compile birthdays and send automated custom messages to all patients at once.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Patient List -->
                <div class="lg:col-span-1 bg-white border border-gray-200 rounded-xl p-6 shadow-sm h-[600px] flex flex-col">
                    <h2 class="font-bold text-lg mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-orange-500">cake</span> Upcoming (Next 30 Days)</h2>
                    <div class="flex-1 overflow-y-auto space-y-3 pr-2">
                        <?php if(empty($upcomingBirthdays)): ?>
                            <p class="text-sm text-gray-500 italic">No upcoming birthdays.</p>
                        <?php endif; ?>
                        <?php foreach($upcomingBirthdays as $p): ?>
                            <div class="p-3 border border-gray-100 bg-gray-50 rounded-lg">
                                <div class="font-bold text-sm text-gray-800"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></div>
                                <div class="text-xs text-gray-500 mt-1 flex justify-between items-center">
                                    <span><?php echo $p['dob_fmt']; ?></span>
                                    <span class="font-semibold px-2 py-0.5 rounded text-[10px] uppercase <?php echo $p['days_until'] == 0 ? 'bg-orange-100 text-orange-700' : 'bg-gray-200 text-gray-700'; ?>">
                                        <?php echo $p['days_until'] == 0 ? 'Today!' : $p['days_until'] . ' days'; ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Message Form -->
                <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-8 shadow-sm">
                    <form id="birthdayForm" onsubmit="sendBirthdayMessages(event)" class="space-y-6">
                        <div>
                            <label class="block text-sm font-semibold mb-2">Target Patients</label>
                            <select name="target" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-300 rounded-lg focus:outline-none focus:border-[#006c49] text-sm">
                                <option value="today">Birthdays Today Only</option>
                                <option value="upcoming">All Upcoming (Next 30 Days)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-2">Message Channel</label>
                            <div class="flex gap-6">
                                <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="send_sms" value="1" checked class="text-[#006c49] focus:ring-[#006c49] rounded w-4 h-4"> SMS</label>
                                <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="send_email" value="1" checked class="text-[#006c49] focus:ring-[#006c49] rounded w-4 h-4"> Email</label>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-2 flex justify-between items-end">
                                <span>Custom Message Body</span>
                                <span class="text-xs font-normal text-gray-500 bg-gray-100 px-2 py-1 rounded">Use <code class="font-bold text-[#006c49]">{name}</code> to insert patient name</span>
                            </label>
                            <textarea name="message" rows="6" required class="w-full px-4 py-3 bg-gray-50 border border-gray-300 rounded-lg focus:outline-none focus:border-[#006c49] text-sm">Happy Birthday, {name}! 🎉 Wishing you a fantastic day and a wonderful year ahead from all of us at ClinicFlow!</textarea>
                        </div>
                        <div class="pt-4">
                            <button type="submit" id="submitBtn" class="w-full bg-[#006c49] text-white px-6 py-3.5 rounded-lg font-bold hover:bg-[#005a3c] transition-colors flex justify-center items-center gap-2 shadow-sm">
                                <span class="material-symbols-outlined text-[20px]">send</span> Send to All Now
                            </button>
                        </div>
                    </form>
                    <div id="resultBox" class="mt-4 hidden p-4 rounded-lg text-sm font-semibold"></div>
                </div>
            </div>
        </div>
    </main>
    <script>
        async function sendBirthdayMessages(e) {
            e.preventDefault();
            const btn = document.getElementById('submitBtn');
            const resultBox = document.getElementById('resultBox');
            
            if(!confirm("Are you sure you want to send this message to all selected patients?")) return;

            btn.disabled = true;
            btn.innerHTML = `<span class="material-symbols-outlined animate-spin">sync</span> Sending...`;
            resultBox.classList.add('hidden');

            try {
                const fd = new FormData(e.target);
                const res = await fetch('../api/send_birthdays.php', { method: 'POST', body: fd });
                const data = await res.json();
                
                resultBox.classList.remove('hidden', 'bg-red-100', 'text-red-800');
                if(data.success) {
                    resultBox.classList.add('bg-green-100', 'text-green-800');
                    resultBox.innerHTML = `<span class="material-symbols-outlined align-middle mr-1">check_circle</span> Successfully sent to ${data.sent} patients.`;
                } else {
                    throw new Error(data.message || 'Error occurred');
                }
            } catch (err) {
                resultBox.classList.remove('hidden', 'bg-green-100', 'text-green-800');
                resultBox.classList.add('bg-red-100', 'text-red-800');
                resultBox.innerHTML = `<span class="material-symbols-outlined align-middle mr-1">error</span> ${err.message}`;
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<span class="material-symbols-outlined text-[20px]">send</span> Send to All Now`;
            }
        }
    </script>
</body>
</html>
