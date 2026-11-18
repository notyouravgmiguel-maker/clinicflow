<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$doctors = $conn->query("SELECT id, name FROM users WHERE role='doctor' AND is_active=1 AND is_system=0 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$queue = $conn->query(
    "SELECT q.id, q.status, q.estimated_time, q.created_at,
            p.id as patient_id, p.first_name, p.last_name, p.phone,
            u.id as doctor_id, u.name as doctor_name
     FROM queues q
     JOIN patients p ON q.patient_id = p.id
     JOIN users u ON q.doctor_id = u.id
     WHERE q.status IN ('waiting','in-consultation')
     ORDER BY q.created_at ASC"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Queue Admin - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold">Queue Admin</h1>
                <p class="text-sm text-gray-600">Reassign doctors, change status, force-complete, or remove queue entries</p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-3">Patient</div>
                    <div class="col-span-2">Doctor</div>
                    <div class="col-span-2">Status</div>
                    <div class="col-span-2">Arrived</div>
                    <div class="col-span-3">Actions</div>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach($queue as $q): ?>
                        <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center">
                            <div class="col-span-3">
                                <div class="font-semibold"><?php echo htmlspecialchars($q['first_name'] . ' ' . $q['last_name']); ?></div>
                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($q['phone'] ?? ''); ?></div>
                            </div>
                            <div class="col-span-2 text-sm text-gray-700"><?php echo htmlspecialchars($q['doctor_name']); ?></div>
                            <div class="col-span-2 text-sm text-gray-700"><?php echo htmlspecialchars($q['status']); ?></div>
                            <div class="col-span-2 text-xs text-gray-500"><?php echo htmlspecialchars($q['created_at']); ?></div>
                            <div class="col-span-3 flex flex-wrap gap-2">
                                <form method="POST" action="../api/admin_queue.php" class="flex gap-2 items-center">
                                    <input type="hidden" name="action" value="reassign" />
                                    <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                    <select name="doctor_id" class="px-2 py-1 border border-gray-300 rounded-lg text-sm">
                                        <?php foreach($doctors as $d): ?>
                                            <option value="<?php echo (int)$d['id']; ?>" <?php echo ((int)$d['id'] === (int)$q['doctor_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="px-2 py-1 border border-gray-300 rounded-lg text-sm" type="submit">Assign</button>
                                </form>

                                <form method="POST" action="../api/admin_queue.php">
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                    <input type="hidden" name="status" value="waiting" />
                                    <button class="px-2 py-1 border border-gray-300 rounded-lg text-sm" type="submit">Waiting</button>
                                </form>
                                <form method="POST" action="../api/admin_queue.php">
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                    <input type="hidden" name="status" value="in-consultation" />
                                    <button class="px-2 py-1 border border-gray-300 rounded-lg text-sm" type="submit">In</button>
                                </form>

                                <form method="POST" action="../api/admin_queue.php" onsubmit="return confirm('Force complete this queue item?');">
                                    <input type="hidden" name="action" value="force_complete" />
                                    <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                    <button class="px-2 py-1 border border-emerald-300 text-emerald-700 rounded-lg text-sm" type="submit">Complete</button>
                                </form>

                                <form method="POST" action="../api/admin_queue.php" onsubmit="return confirm('Delete this queue item?');">
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                    <button class="px-2 py-1 border border-red-300 text-red-700 rounded-lg text-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($queue)): ?>
                        <div class="px-6 py-8 text-center text-gray-500">No active queue items.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
<script>let lastInt=Date.now();document.addEventListener('mousemove',()=>lastInt=Date.now());document.addEventListener('keydown',()=>lastInt=Date.now());setInterval(()=>{if(Date.now()-lastInt>30000 && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)){window.location.reload();}}, 60000);</script>
