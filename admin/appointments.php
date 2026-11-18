<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->query("SELECT a.id, a.appointment_date, a.clinical_notes, p.first_name, p.last_name, u.name as doctor_name, u.id as doctor_id, p.id as patient_id FROM appointments a JOIN patients p ON a.patient_id = p.id JOIN users u ON a.doctor_id = u.id ORDER BY a.appointment_date DESC LIMIT 200");
$appointments = $stmt->fetchAll(\PDO::FETCH_ASSOC);

$patients = $conn->query("SELECT id, first_name, last_name, phone FROM patients ORDER BY last_name, first_name")->fetchAll(\PDO::FETCH_ASSOC);
$doctors = $conn->query("SELECT id, name FROM users WHERE role='doctor' AND is_active=1 AND is_system=0 ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Admin Appointments - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold">Appointments</h1>
                <p class="text-sm text-gray-600">Create and manage appointments</p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-6">
                <h2 class="font-bold mb-4">Create Appointment</h2>
                <form method="POST" action="../api/admin_appointments.php" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <input type="hidden" name="action" value="create" />
                    <select name="patient_id" class="px-3 py-2 border border-gray-300 rounded-lg" required>
                        <option value="">Select patient...</option>
                        <?php foreach($patients as $p): ?>
                            <option value="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['last_name'] . ', ' . $p['first_name'] . ' (' . ($p['phone'] ?? '') . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="doctor_id" class="px-3 py-2 border border-gray-300 rounded-lg" required>
                        <option value="">Select doctor...</option>
                        <?php foreach($doctors as $d): ?>
                            <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="datetime-local" name="appointment_date" class="px-3 py-2 border border-gray-300 rounded-lg" required />
                    <input name="clinical_notes" class="px-3 py-2 border border-gray-300 rounded-lg" placeholder="Notes (optional)" />
                    <div class="md:col-span-4 flex justify-end">
                        <button class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold" type="submit">Create</button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-3">Patient</div>
                    <div class="col-span-3">Doctor</div>
                    <div class="col-span-3">Date</div>
                    <div class="col-span-3">Actions</div>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach($appointments as $a): ?>
                        <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center">
                            <div class="col-span-3 font-semibold"><?php echo htmlspecialchars($a['first_name'] . ' ' . $a['last_name']); ?></div>
                            <div class="col-span-3 text-sm text-gray-700"><?php echo htmlspecialchars($a['doctor_name']); ?></div>
                            <div class="col-span-3 text-sm text-gray-700"><?php echo htmlspecialchars($a['appointment_date']); ?></div>
                            <div class="col-span-3 flex gap-2">
                                <button type="button" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm" onclick="openReschedule(<?php echo (int)$a['id']; ?>, '<?php echo htmlspecialchars($a['appointment_date'], ENT_QUOTES); ?>')">Reschedule</button>
                                <form method="POST" action="../api/admin_appointments.php" onsubmit="return confirm('Cancel this appointment?');">
                                    <input type="hidden" name="action" value="cancel" />
                                    <input type="hidden" name="appointment_id" value="<?php echo (int)$a['id']; ?>" />
                                    <button type="submit" class="px-3 py-1.5 rounded-lg border border-red-300 text-red-700 text-sm">Cancel</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="resModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-xl shadow-2xl p-6 max-w-sm w-full">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-bold">Reschedule</h3>
                    <button onclick="closeReschedule()" class="text-gray-500 hover:text-gray-900"><span class="material-symbols-outlined">close</span></button>
                </div>
                <form method="POST" action="../api/admin_appointments.php" class="space-y-3">
                    <input type="hidden" name="action" value="reschedule" />
                    <input type="hidden" name="appointment_id" id="resApptId" value="" />
                    <input type="datetime-local" name="appointment_date" id="resDate" class="w-full px-3 py-2 border border-gray-300 rounded-lg" />
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="closeReschedule()" class="px-4 py-2 border border-gray-300 rounded-lg">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openReschedule(id, date) {
                document.getElementById('resApptId').value = id;
                document.getElementById('resDate').value = date;
                const m = document.getElementById('resModal');
                m.classList.remove('hidden');
                m.classList.add('flex');
            }
            function closeReschedule() {
                const m = document.getElementById('resModal');
                m.classList.add('hidden');
                m.classList.remove('flex');
            }
        </script>
    </main>
</body>
</html>
