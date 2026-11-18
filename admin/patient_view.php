<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$patientId = (int)($_GET['id'] ?? 0);
if ($patientId <= 0) {
    die('Missing patient id');
}

$db = new Database();
$conn = $db->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim((string)($_POST['first_name'] ?? ''));
    $lastName = trim((string)($_POST['last_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $dob = trim((string)($_POST['dob'] ?? ''));

    if ($firstName === '' || $lastName === '') {
        die('Missing required fields');
    }

    $stmt = $conn->prepare('UPDATE patients SET first_name = ?, last_name = ?, phone = ?, email = ?, dob = ? WHERE id = ?');
    $stmt->execute([$firstName, $lastName, $phone, $email, $dob ?: null, $patientId]);
    header('Location: patient_view.php?id=' . $patientId);
    exit;
}

$stmt = $conn->prepare('SELECT * FROM patients WHERE id = ?');
$stmt->execute([$patientId]);
$patient = $stmt->fetch(\PDO::FETCH_ASSOC);
if (!$patient) {
    die('Patient not found');
}

$stmt = $conn->prepare("SELECT v.visit_date, v.clinical_notes, u.name as doctor_name FROM visits v JOIN users u ON v.doctor_id = u.id WHERE v.patient_id = ? ORDER BY v.visit_date DESC LIMIT 20");
$stmt->execute([$patientId]);
$visits = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Get outstanding billing balance
$outstandingBalance = 0;
try {
    $stmt = $conn->prepare("SELECT SUM(amount) FROM billing WHERE patient_id = ? AND status IN ('billed', 'overdue')");
    $stmt->execute([$patientId]);
    $outstandingBalance = (float)$stmt->fetchColumn();
} catch (\Exception $e) {}

$vitals = [];
try {
    $stmt = $conn->prepare("SELECT qv.created_at, qv.blood_pressure, qv.temperature, qv.weight FROM queue_vitals qv JOIN queues q ON qv.queue_id = q.id WHERE q.patient_id = ? ORDER BY qv.created_at DESC LIMIT 20");
    $stmt->execute([$patientId]);
    $vitals = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $vitals = [];
}

// Prescriptions
$prescriptions = [];
try {
    $stmt = $conn->prepare("SELECT rx.*, u.name as doctor_name FROM prescriptions rx JOIN users u ON rx.doctor_id = u.id WHERE rx.patient_id = ? ORDER BY rx.created_at DESC");
    $stmt->execute([$patientId]);
    $prescriptions = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

// Lab Orders
$labOrders = [];
try {
    $stmt = $conn->prepare("SELECT lo.*, u.name as doctor_name FROM lab_orders lo JOIN users u ON lo.doctor_id = u.id WHERE lo.patient_id = ? ORDER BY lo.ordered_at DESC");
    $stmt->execute([$patientId]);
    $labOrders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

// Get doctors list for lab orders
$doctorsList = [];
try {
    $stmtD = $conn->query("SELECT id, name FROM users WHERE role='doctor' AND is_active=1 AND is_system=0");
    $doctorsList = $stmtD->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$labTests = [];
try {
    $stmtLT = $conn->query("SELECT name FROM services WHERE category = 'lab' AND is_active = 1 ORDER BY name ASC");
    $labTests = $stmtLT->fetchAll(\PDO::FETCH_COLUMN);
} catch (\Exception $e) {}
if(empty($labTests)) { $labTests = ['Full Blood Count (FBC)', 'Malaria RDT', 'Urinalysis', 'Blood Glucose (Fasting)']; }

// Attachments
$attachments = [];
try {
    $stmt = $conn->prepare("SELECT a.*, u.name as uploaded_by_name FROM patient_attachments a JOIN users u ON a.uploaded_by = u.id WHERE a.patient_id = ? ORDER BY a.created_at DESC");
    $stmt->execute([$patientId]);
    $attachments = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

// Invoices
$invoices = [];
try {
    $stmt = $conn->prepare("SELECT * FROM invoices WHERE patient_id = ? ORDER BY created_at DESC");
    $stmt->execute([$patientId]);
    $invoices = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/><meta content="width=device-width,initial-scale=1.0" name="viewport"/>
    <title><?php echo htmlspecialchars($patient['first_name'].' '.$patient['last_name']); ?> — Patient Profile</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script>tailwind.config={theme:{extend:{colors:{"primary":"#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb","surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42","secondary-container":"#6df5e1","error-container":"#ffdad6","error":"#ba1a1a","surface-container-low":"#f2f4f6","surface-container-high":"#e6e8ea","surface-bright":"#ffffff","tertiary-fixed":"#d3e4fe","tertiary":"#505f76","secondary":"#006b5f"},fontFamily:{body:["Inter"],display:["Manrope"]}}}}</script>
    <style>.material-symbols-outlined{font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24;}</style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex">
    <?php require_once __DIR__.'/../partials/admin_nav.php'; ?>
    <div class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex items-start justify-between">
                <div>
                    <a href="patients.php" class="text-sm font-semibold text-primary hover:underline flex items-center gap-1 mb-2">
                        <span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to Patients
                    </a>
                    <h1 class="text-3xl font-display font-bold flex items-center gap-3">
                        <span class="material-symbols-outlined text-4xl text-primary bg-primary/10 p-2 rounded-xl">person</span>
                        <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
                    </h1>
                </div>
                <div class="bg-surface-bright border border-surface-variant rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full <?php echo $outstandingBalance > 0 ? 'bg-error-container text-error' : 'bg-primary/10 text-primary'; ?> flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined"><?php echo $outstandingBalance > 0 ? 'warning' : 'check_circle'; ?></span>
                    </div>
                    <div>
                        <p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Billing Status</p>
                        <p class="text-lg font-display font-bold <?php echo $outstandingBalance > 0 ? 'text-error' : 'text-primary'; ?>">
                            <?php echo $outstandingBalance > 0 ? 'Owes GHS ' . number_format($outstandingBalance, 2) : 'All Paid'; ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="flex gap-2 overflow-x-auto border-b border-surface-variant pb-px">
                <button onclick="openTab('tab-overview', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-primary text-primary transition-colors">Overview</button>
                <button onclick="openTab('tab-visits', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-transparent text-on-surface-variant hover:text-on-surface transition-colors">Visits (<?php echo count($visits); ?>)</button>
                <button onclick="openTab('tab-rx', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-transparent text-on-surface-variant hover:text-on-surface transition-colors">Prescriptions (<?php echo count($prescriptions); ?>)</button>
                <button onclick="openTab('tab-labs', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-transparent text-on-surface-variant hover:text-on-surface transition-colors">Lab Orders (<?php echo count($labOrders); ?>)</button>
                <button onclick="openTab('tab-files', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-transparent text-on-surface-variant hover:text-on-surface transition-colors">Files (<?php echo count($attachments); ?>)</button>
                <button onclick="openTab('tab-billing', this)" class="tab-btn px-4 py-2 font-semibold text-sm border-b-2 border-transparent text-on-surface-variant hover:text-on-surface transition-colors">Billing</button>
            </div>

            <!-- Tab Contents -->
            <div id="tab-overview" class="tab-content block space-y-6">
                <!-- Demographics & Vitals grid -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
                        <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
                            <span class="material-symbols-outlined text-primary">edit_document</span> Edit Demographics
                        </h2>
                        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="text-sm font-medium">First Name</label>
                                <input name="first_name" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface-bright" value="<?php echo htmlspecialchars($patient['first_name']); ?>" required />
                            </div>
                            <div class="space-y-1">
                                <label class="text-sm font-medium">Last Name</label>
                                <input name="last_name" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface-bright" value="<?php echo htmlspecialchars($patient['last_name']); ?>" required />
                            </div>
                            <div class="space-y-1">
                                <label class="text-sm font-medium">Phone</label>
                                <input name="phone" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface-bright" value="<?php echo htmlspecialchars($patient['phone'] ?? ''); ?>" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-sm font-medium">Email</label>
                                <input name="email" type="email" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface-bright" value="<?php echo htmlspecialchars($patient['email'] ?? ''); ?>" />
                            </div>
                            <div class="space-y-1 md:col-span-2">
                                <label class="text-sm font-medium">Date of Birth</label>
                                <input name="dob" type="date" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface-bright" value="<?php echo htmlspecialchars($patient['dob'] ?? ''); ?>" />
                            </div>
                            <div class="md:col-span-2 flex justify-between mt-2 border-t border-surface-variant pt-4">
                                <button type="button" onclick="if(confirm('Are you sure you want to completely delete this patient and all associated records? This cannot be undone.')) document.getElementById('deletePatientForm').submit();" class="px-6 py-2 bg-error/10 text-error rounded-lg font-semibold hover:bg-error hover:text-on-error transition-colors flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[18px]">delete</span> Delete
                                </button>
                                <button class="px-6 py-2 bg-primary text-on-primary rounded-lg font-semibold hover:bg-secondary transition-colors" type="submit">Save Changes</button>
                            </div>
                        </form>
                        <form id="deletePatientForm" method="POST" action="../api/admin_actions.php" class="hidden">
                            <input type="hidden" name="action" value="delete_patient">
                            <input type="hidden" name="patient_id" value="<?php echo (int)$patientId; ?>">
                        </form>
                    </div>

                    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex flex-col">
                        <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
                            <span class="material-symbols-outlined text-primary">monitor_heart</span> Recent Vitals
                        </h2>
                        <div class="flex-1 overflow-y-auto max-h-[350px] pr-2">
                            <?php if(empty($vitals)): ?>
                                <p class="text-sm text-on-surface-variant text-center mt-10">No vitals found.</p>
                            <?php else: ?>
                                <div class="space-y-3">
                                    <?php foreach($vitals as $v): ?>
                                        <div class="border border-surface-variant rounded-lg p-4 bg-surface-bright flex justify-between items-center">
                                            <div>
                                                <p class="text-xs text-on-surface-variant font-bold mb-1"><?php echo date('M j, Y g:i A', strtotime($v['created_at'])); ?></p>
                                                <div class="flex gap-4 text-sm mt-2">
                                                    <span title="Blood Pressure"><strong class="text-primary">BP:</strong> <?php echo htmlspecialchars($v['blood_pressure'] ?: '-'); ?></span>
                                                    <span title="Temperature"><strong class="text-primary">Temp:</strong> <?php echo htmlspecialchars($v['temperature'] ?: '-'); ?>°C</span>
                                                    <span title="Weight"><strong class="text-primary">Wt:</strong> <?php echo htmlspecialchars($v['weight'] ?: '-'); ?>kg</span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div id="tab-visits" class="tab-content hidden space-y-4">
                <?php if(empty($visits)): ?>
                    <div class="bg-surface border border-surface-variant rounded-xl p-10 text-center text-on-surface-variant">No visits recorded yet.</div>
                <?php else: ?>
                    <?php foreach($visits as $v): ?>
                        <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <h3 class="font-bold text-lg"><?php echo date('F j, Y', strtotime($v['visit_date'])); ?></h3>
                                    <p class="text-sm text-on-surface-variant flex items-center gap-1 mt-1"><span class="material-symbols-outlined text-[16px]">stethoscope</span> <?php echo htmlspecialchars($v['doctor_name']); ?></p>
                                </div>
                            </div>
                            <div class="bg-surface-bright p-4 rounded-lg border border-surface-variant text-sm whitespace-pre-line leading-relaxed"><?php echo htmlspecialchars($v['clinical_notes'] ?: 'No clinical notes provided.'); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div id="tab-rx" class="tab-content hidden space-y-4">
                <?php if(empty($prescriptions)): ?>
                    <div class="bg-surface border border-surface-variant rounded-xl p-10 text-center text-on-surface-variant">No prescriptions recorded yet.</div>
                <?php else: ?>
                    <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm">
                        <table class="w-full text-left">
                            <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
                                <tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Drug</th><th class="px-5 py-3">Dosage & Freq</th><th class="px-5 py-3">Prescriber</th><th class="px-5 py-3">Status</th></tr>
                            </thead>
                            <tbody class="divide-y divide-surface-variant">
                                <?php foreach($prescriptions as $rx): ?>
                                <tr class="bg-surface-bright hover:bg-surface transition-colors">
                                    <td class="px-5 py-4 text-sm"><?php echo date('M j, Y', strtotime($rx['created_at'])); ?></td>
                                    <td class="px-5 py-4 font-bold"><?php echo htmlspecialchars($rx['drug_name']); ?></td>
                                    <td class="px-5 py-4 text-sm"><?php echo htmlspecialchars($rx['dosage'].' - '.$rx['frequency']); ?></td>
                                    <td class="px-5 py-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['doctor_name']); ?></td>
                                    <td class="px-5 py-4 text-sm">
                                        <span class="px-2 py-1 rounded-md text-xs font-bold <?php echo $rx['status'] === 'dispensed' ? 'bg-primary/10 text-primary' : ($rx['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-surface-variant text-on-surface-variant'); ?>">
                                            <?php echo ucfirst($rx['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div id="tab-labs" class="tab-content hidden space-y-4">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-bold text-on-surface">Lab Orders</h3>
                    <button type="button" onclick="document.getElementById('addLabModal').classList.remove('hidden');" class="px-4 py-2 bg-primary text-on-primary rounded-lg text-sm font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">add</span> New Order</button>
                </div>
                <?php if(empty($labOrders)): ?>
                    <div class="bg-surface border border-surface-variant rounded-xl p-10 text-center text-on-surface-variant">No lab orders recorded yet.</div>
                <?php else: ?>
                    <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm">
                        <table class="w-full text-left">
                            <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
                                <tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Test Name</th><th class="px-5 py-3">Ordered By</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Results</th></tr>
                            </thead>
                            <tbody class="divide-y divide-surface-variant">
                                <?php foreach($labOrders as $lo): ?>
                                <tr class="bg-surface-bright hover:bg-surface transition-colors">
                                    <td class="px-5 py-4 text-sm"><?php echo date('M j, Y', strtotime($lo['ordered_at'])); ?></td>
                                    <td class="px-5 py-4 font-bold"><?php echo htmlspecialchars($lo['test_name']); ?></td>
                                    <td class="px-5 py-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($lo['doctor_name']); ?></td>
                                    <td class="px-5 py-4 text-sm">
                                        <span class="px-2 py-1 rounded-md text-xs font-bold <?php echo $lo['status'] === 'resulted' ? 'bg-primary/10 text-primary' : 'bg-yellow-100 text-yellow-800'; ?>">
                                            <?php echo ucfirst($lo['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-sm text-on-surface-variant truncate max-w-xs flex gap-2">
                                        <?php echo htmlspecialchars($lo['result_notes'] ?: '-'); ?>
                                        <form method="POST" action="../api/admin_lab_orders.php" onsubmit="return confirm('Are you sure you want to delete this lab order?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $lo['id']; ?>">
                                            <button type="submit" class="text-error hover:underline text-xs font-bold">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div id="tab-files" class="tab-content hidden space-y-4">
                <?php if(empty($attachments)): ?>
                    <div class="bg-surface border border-surface-variant rounded-xl p-10 text-center text-on-surface-variant">No files attached yet.</div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php foreach($attachments as $a): ?>
                            <div class="bg-surface-bright border border-surface-variant rounded-xl p-4 shadow-sm flex items-start gap-4">
                                <div class="w-12 h-12 rounded-lg bg-tertiary/10 text-tertiary flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined">description</span>
                                </div>
                                <div class="flex-1 overflow-hidden">
                                    <p class="font-bold text-sm truncate" title="<?php echo htmlspecialchars($a['file_name']); ?>"><?php echo htmlspecialchars($a['file_name']); ?></p>
                                    <p class="text-xs text-on-surface-variant mt-1"><?php echo htmlspecialchars($a['file_type']); ?></p>
                                    <div class="flex justify-between items-center mt-3">
                                        <p class="text-xs text-on-surface-variant"><?php echo date('M j, Y', strtotime($a['created_at'])); ?></p>
                                        <a href="../file.php?id=<?php echo (int)$a['id']; ?>" target="_blank" class="text-xs font-bold text-primary hover:underline">View</a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div id="tab-billing" class="tab-content hidden space-y-4">
                <?php if(empty($invoices)): ?>
                    <div class="bg-surface border border-surface-variant rounded-xl p-10 text-center text-on-surface-variant">No billing history yet.</div>
                <?php else: ?>
                    <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm">
                        <table class="w-full text-left">
                            <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
                                <tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Invoice #</th><th class="px-5 py-3 text-right">Amount (GHS)</th><th class="px-5 py-3 text-center">Status</th></tr>
                            </thead>
                            <tbody class="divide-y divide-surface-variant">
                                <?php foreach($invoices as $inv): ?>
                                <tr class="bg-surface-bright hover:bg-surface transition-colors">
                                    <td class="px-5 py-4 text-sm"><?php echo date('M j, Y', strtotime($inv['created_at'])); ?></td>
                                    <td class="px-5 py-4 font-bold"><?php echo htmlspecialchars($inv['invoice_number']); ?></td>
                                    <td class="px-5 py-4 text-right font-display font-bold"><?php echo number_format($inv['total'], 2); ?></td>
                                    <td class="px-5 py-4 text-center">
                                        <?php 
                                            $sColor = 'bg-surface-variant text-on-surface-variant';
                                            if ($inv['status'] === 'paid') $sColor = 'bg-primary/10 text-primary';
                                            elseif ($inv['status'] === 'unpaid') $sColor = 'bg-error/10 text-error';
                                            elseif ($inv['status'] === 'partial') $sColor = 'bg-yellow-100 text-yellow-800';
                                        ?>
                                        <span class="px-2 py-1 rounded-md text-xs font-bold <?php echo $sColor; ?>"><?php echo ucfirst($inv['status']); ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
    
    <!-- Add Lab Modal -->
    <div id="addLabModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-surface-bright rounded-xl shadow-xl max-w-sm w-full p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="font-bold text-lg">Add Lab Order</h3>
                <button type="button" onclick="document.getElementById('addLabModal').classList.add('hidden')" class="text-on-surface-variant hover:text-on-surface"><span class="material-symbols-outlined">close</span></button>
            </div>
            <form action="../api/admin_lab_orders.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="patient_id" value="<?php echo $patientId; ?>">
                <div>
                    <label class="block text-sm font-semibold mb-1">Requesting Doctor</label>
                    <select name="doctor_id" required class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface">
                        <option value="">Select doctor...</option>
                        <?php foreach($doctorsList as $d): ?>
                            <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Test Name</label>
                    <input type="text" name="test_name" list="pvLabTests" required placeholder="e.g. Full Blood Count" class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface">
                    <datalist id="pvLabTests">
                        <?php foreach($labTests as $lt): ?>
                            <option value="<?php echo htmlspecialchars($lt); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('addLabModal').classList.add('hidden')" class="px-4 py-2 border border-surface-variant rounded-lg font-semibold text-sm">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-primary text-on-primary rounded-lg font-semibold text-sm">Save Order</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openTab(id, btn) {
            document.querySelectorAll('.tab-content').forEach(el => {
                el.classList.add('hidden');
                el.classList.remove('block');
            });
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('border-primary', 'text-primary');
                b.classList.add('border-transparent', 'text-on-surface-variant');
            });
            
            document.getElementById(id).classList.remove('hidden');
            document.getElementById(id).classList.add('block');
            
            btn.classList.remove('border-transparent', 'text-on-surface-variant');
            btn.classList.add('border-primary', 'text-primary');
        }
    </script>
</body>
</html>
