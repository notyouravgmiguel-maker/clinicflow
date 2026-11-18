<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('lab');
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Fetch Lab Orders
$stmt = $conn->query("
    SELECT l.*, p.first_name, p.last_name, u.name as doctor_name 
    FROM lab_orders l
    JOIN patients p ON l.patient_id = p.id
    JOIN users u ON l.doctor_id = u.id
    ORDER BY l.created_at DESC
");
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch patients for 'Add Order' modal
$stmtP = $conn->query("SELECT id, first_name, last_name FROM patients ORDER BY first_name ASC");
$patients = $stmtP->fetchAll(PDO::FETCH_ASSOC);

// Fetch doctors
$stmtD = $conn->query("SELECT id, name FROM users WHERE role='doctor' AND is_active=1 AND is_system=0");
$doctors = $stmtD->fetchAll(PDO::FETCH_ASSOC);

// Fetch Lab Tests from services
$labTests = [];
try {
    $stmtLT = $conn->query("SELECT name FROM services WHERE category = 'lab' AND is_active = 1 ORDER BY name ASC");
    $labTests = $stmtLT->fetchAll(PDO::FETCH_COLUMN);
} catch (\Exception $e) {}
if(empty($labTests)) { $labTests = ['Full Blood Count (FBC)', 'Malaria RDT', 'Urinalysis', 'Blood Glucose (Fasting)', 'Chest X-Ray', 'ECG']; }
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Lab Orders - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex font-sans">
    <main class="flex-1 p-8">
        <div class="max-w-6xl mx-auto">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold text-emerald-900">Lab Orders Management</h1>
                <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="bg-emerald-700 text-white px-4 py-2 rounded-lg font-bold flex items-center gap-2 hover:bg-emerald-800 transition-colors shadow-sm">
                    <span class="material-symbols-outlined">add</span> Add Lab Order
                </button>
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
                            <td class="px-6 py-4 text-right flex justify-end gap-2">
                                <form method="POST" action="../api/admin_lab_orders.php" class="inline">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?php echo $o['id']; ?>">
                                    <button type="submit" class="text-blue-600 hover:text-blue-800 p-1" title="Toggle Status">
                                        <span class="material-symbols-outlined">sync</span>
                                    </button>
                                </form>
                                <form method="POST" action="../api/admin_lab_orders.php" class="inline" onsubmit="return confirm('Are you sure you want to delete this lab order?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $o['id']; ?>">
                                    <button type="submit" class="text-red-600 hover:text-red-800 p-1" title="Delete">
                                        <span class="material-symbols-outlined">delete</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($orders)): ?>
                        <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No lab orders found in the database.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <div id="addModal" class="fixed inset-0 bg-slate-900/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-md w-full overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
                <h2 class="text-lg font-bold">Add Lab Order</h2>
                <button onclick="document.getElementById('addModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <form action="../api/admin_lab_orders.php" method="POST" class="p-6 space-y-4">
                <input type="hidden" name="action" value="create">
                <div>
                    <label class="block text-sm font-semibold mb-1">Patient</label>
                    <select name="patient_id" required class="w-full border border-slate-300 rounded-lg px-3 py-2 outline-none focus:border-emerald-700">
                        <option value="">Select a patient...</option>
                        <?php foreach($patients as $p): ?>
                            <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Requesting Doctor</label>
                    <select name="doctor_id" required class="w-full border border-slate-300 rounded-lg px-3 py-2 outline-none focus:border-emerald-700">
                        <option value="">Select a doctor...</option>
                        <?php foreach($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Test Name</label>
                    <input type="text" name="test_name" list="labTestOptions" required placeholder="e.g. Full Blood Count" class="w-full border border-slate-300 rounded-lg px-3 py-2 outline-none focus:border-emerald-700">
                    <datalist id="labTestOptions">
                        <?php foreach($labTests as $lt): ?>
                            <option value="<?php echo htmlspecialchars($lt); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="pt-4 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('addModal').classList.add('hidden')" class="px-4 py-2 text-slate-600 font-semibold hover:bg-slate-100 rounded-lg transition-colors">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-bold hover:bg-emerald-800 transition-colors shadow-sm">Save Order</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>