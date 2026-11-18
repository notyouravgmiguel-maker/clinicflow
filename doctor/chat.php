<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT id, name, role FROM users WHERE role IN ('staff', 'doctor') AND is_active = 1 AND id != ? ORDER BY role DESC, name ASC");
$stmt->execute([$_SESSION['user_id']]);
$chatUsers = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Doctor Chat - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/doctor_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-3xl mx-auto bg-white border border-gray-200 rounded-xl p-6">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-xl font-bold">Internal Chat</h1>
                <div class="text-sm text-gray-600">Dr. <?php echo htmlspecialchars($_SESSION['name']); ?></div>
            </div>

            <div class="mb-3">
                <label class="block text-xs font-semibold text-gray-700 mb-1">Send To</label>
                <select id="chatStaff" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    <option value="">Select recipient...</option>
                    <?php foreach($chatUsers as $u): ?>
                        <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars($u['name'] . ' (' . ucfirst($u['role']) . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="chatList" class="h-[420px] overflow-y-auto border border-gray-200 rounded-lg p-4 bg-gray-50">
                <div class="text-sm text-gray-500" id="chatStatus">Select recipient to load messages.</div>
            </div>

            <form id="chatForm" class="mt-4 flex gap-2">
                <input id="chatInput" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg" placeholder="Type a message..." />
                <button class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold" type="submit">Send</button>
            </form>
        </div>
    </main>

    <script>
        let currentStaffId = null;

        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function renderChat(messages, meId) {
            const list = document.getElementById('chatList');
            list.innerHTML = '';

            if (!messages || messages.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'text-sm text-gray-500';
                empty.textContent = 'No messages yet.';
                list.appendChild(empty);
                return;
            }

            messages.forEach(m => {
                const mine = String(m.sender_id) === String(meId);
                const row = document.createElement('div');
                row.className = mine ? 'flex justify-end mb-2' : 'flex justify-start mb-2';
                row.innerHTML = `
                    <div class="max-w-[80%] ${mine ? 'bg-emerald-700 text-white' : 'bg-white text-gray-900'} border border-gray-200 rounded-lg px-3 py-2">
                        <div class="text-sm">${escapeHtml(m.body || '')}</div>
                        <div class="text-[10px] opacity-70 mt-1 ${mine ? 'text-right' : ''}">${escapeHtml(m.created_at || '')}</div>
                    </div>
                `;
                list.appendChild(row);
            });

            list.scrollTop = list.scrollHeight;
        }

        async function loadChat(staffId) {
            const status = document.getElementById('chatStatus');
            const list = document.getElementById('chatList');
            if (status) status.textContent = 'Loading...';
            if (list && status) {
                list.innerHTML = '';
                list.appendChild(status);
            }

            try {
                const res = await fetch(`../api/chat_messages_doctor.php?staff_id=${encodeURIComponent(staffId)}`);
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                renderChat(data.messages, data.me);
            } catch (e) {
                if (status) status.textContent = 'Failed to load messages.';
            }
        }

        document.getElementById('chatStaff').addEventListener('change', (e) => {
            currentStaffId = e.target.value || null;
            if (currentStaffId) loadChat(currentStaffId);
        });

        document.getElementById('chatForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!currentStaffId) return;
            const input = document.getElementById('chatInput');
            const body = (input.value || '').trim();
            if (!body) return;

            try {
                const fd = new FormData();
                fd.append('recipient_id', currentStaffId);
                fd.append('body', body);
                const res = await fetch('../api/chat_send_doctor.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                input.value = '';
                await loadChat(currentStaffId);
            } catch (err) {
                alert('Failed to send message.');
            }
        });
    </script>
</body>
</html>
