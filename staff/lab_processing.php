<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('lab');
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Fetch Pending Lab Orders
$stmt = $conn->query("
    SELECT l.*, p.first_name, p.last_name, u.name as doctor_name 
    FROM lab_orders l
    JOIN patients p ON l.patient_id = p.id
    JOIN users u ON l.doctor_id = u.id
    ORDER BY l.status ASC, l.created_at DESC
");
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Lab Processing - Staff Dashboard</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: "#006c49", surface: "#ffffff", "surface-variant": "#e0e3e5", "on-surface": "#191c1e" }
                }
            }
        }
    </script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex font-sans">
    <?php @include __DIR__ . '/../partials/staff_nav.php'; ?>

    <main class="flex-1 p-8 md:ml-[280px]">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-2xl font-bold text-emerald-900">Lab Processing</h1>
                    <p class="text-sm text-slate-600">Upload results and update lab order status</p>
                </div>
                <a href="dashboard.php" class="px-4 py-2 border border-slate-300 rounded-lg text-sm font-semibold hover:bg-slate-100">Back to Dashboard</a>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 text-slate-600 font-semibold border-b border-slate-200">
                        <tr>
                            <th class="px-6 py-3">Date</th>
                            <th class="px-6 py-3">Patient</th>
                            <th class="px-6 py-3">Test Name</th>
                            <th class="px-6 py-3">Doctor</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach($orders as $o): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4"><?php echo date('M j, Y h:i A', strtotime($o['created_at'] ?? 'now')); ?></td>
                            <td class="px-6 py-4 font-semibold"><?php echo htmlspecialchars($o['first_name'] . ' ' . $o['last_name']); ?></td>
                            <td class="px-6 py-4"><?php echo htmlspecialchars($o['test_name']); ?></td>
                            <td class="px-6 py-4 text-slate-600"><?php echo htmlspecialchars($o['doctor_name']); ?></td>
                            <td class="px-6 py-4">
                                <?php if(($o['status'] ?? 'pending') === 'resulted'): ?>
                                    <span class="bg-green-100 text-green-700 px-2 py-1 rounded text-xs font-bold uppercase tracking-wider">Resulted</span>
                                <?php else: ?>
                                    <span class="bg-amber-100 text-amber-700 px-2 py-1 rounded text-xs font-bold uppercase tracking-wider">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <?php if(($o['status'] ?? 'pending') !== 'resulted'): ?>
                                    <button onclick="openProcessModal(<?php echo $o['id']; ?>, <?php echo $o['patient_id']; ?>, '<?php echo htmlspecialchars(addslashes($o['test_name'])); ?>', '<?php echo htmlspecialchars(addslashes($o['first_name'] . ' ' . $o['last_name'])); ?>')" class="px-3 py-1.5 bg-emerald-700 text-white rounded text-xs font-semibold hover:bg-emerald-800 transition-colors shadow-sm">Process Result</button>
                                <?php else: ?>
                                    <span class="text-slate-400 text-xs font-semibold">Completed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($orders)): ?>
                        <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No lab orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <div id="processModal" class="fixed inset-0 bg-slate-900/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-lg w-full overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
                <h2 class="text-lg font-bold">Process Lab Result</h2>
                <button onclick="document.getElementById('processModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600"><span class="material-symbols-outlined">close</span></button>
            </div>
            <form action="../api/staff_lab_processing.php" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                <input type="hidden" name="lab_order_id" id="modal_lab_id">
                <input type="hidden" name="patient_id" id="modal_patient_id">
                <div class="bg-slate-50 p-3 rounded-lg border border-slate-200 mb-4">
                    <p class="text-xs text-slate-500 uppercase font-semibold">Patient</p><p class="font-bold mb-2" id="modal_patient_name"></p>
                    <p class="text-xs text-slate-500 uppercase font-semibold">Test</p><p class="font-bold text-emerald-700" id="modal_test_name"></p>
                </div>
                <div><label class="block text-sm font-semibold mb-1">Result Notes / Summary</label><textarea name="result_notes" rows="3" required class="w-full border border-slate-300 rounded-lg px-3 py-2 outline-none focus:border-emerald-700 text-sm" placeholder="Enter findings or summary..."></textarea></div>
                <div><label class="block text-sm font-semibold mb-1">Upload File (Optional)</label><input type="file" name="attachment" accept="image/*,application/pdf" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100"><p class="text-xs text-slate-500 mt-1">PDF or Images only. Max 10MB.</p></div>
                <div class="pt-4 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('processModal').classList.add('hidden')" class="px-4 py-2 text-slate-600 font-semibold hover:bg-slate-100 rounded-lg transition-colors">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-bold hover:bg-emerald-800 transition-colors shadow-sm">Save Result</button>
                </div>
            </form>
        </div>
    </div>

    <script>function openProcessModal(labId, patientId, testName, patientName) { document.getElementById('modal_lab_id').value = labId; document.getElementById('modal_patient_id').value = patientId; document.getElementById('modal_test_name').textContent = testName; document.getElementById('modal_patient_name').textContent = patientName; document.getElementById('processModal').classList.remove('hidden'); }</script>
</body>
</html>