<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('pharmacy');
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db   = new Database();
$conn = $db->getConnection();
$staffId = (int)$_SESSION['user_id'];

// Handle dispense action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dispense_id'])) {
    $rxId = (int)$_POST['dispense_id'];
    $stmtDrug = $conn->prepare("SELECT drug_name FROM prescriptions WHERE id=?");
    $stmtDrug->execute([$rxId]);
    $drug = $stmtDrug->fetchColumn() ?: 'unknown';

    $stmt = $conn->prepare("UPDATE prescriptions SET status='dispensed', dispensed_by=?, dispensed_at=NOW() WHERE id=?");
    $stmt->execute([$staffId, $rxId]);
    auditLog($conn, $staffId, 'dispense_prescription', 'prescription', $rxId, ['drug_name' => $drug]);
    header("Location: pharmacy.php?dispensed=1");
    exit;
}

// Pending prescriptions queue
$stmt = $conn->query("
    SELECT rx.id, rx.drug_name, rx.dosage, rx.frequency, rx.status, rx.created_at,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           u.name AS doctor_name
    FROM prescriptions rx
    JOIN patients p ON p.id = rx.patient_id
    JOIN users u    ON u.id = rx.doctor_id
    WHERE rx.status = 'pending'
    ORDER BY rx.created_at ASC
");
$pending = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Recently dispensed (last 20)
$stmt = $conn->query("
    SELECT rx.id, rx.drug_name, rx.dosage, rx.frequency, rx.dispensed_at,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           u.name AS doctor_name
    FROM prescriptions rx
    JOIN patients p ON p.id = rx.patient_id
    JOIN users u    ON u.id = rx.doctor_id
    WHERE rx.status = 'dispensed'
    ORDER BY rx.dispensed_at DESC LIMIT 20
");
$dispensed = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Pharmacy Queue — ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script>
        tailwind.config = {
            theme: { extend: {
                colors: {
                    "primary": "#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb",
                    "surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42",
                    "secondary-container":"#6df5e1","on-secondary-container":"#006f64","primary-container":"#10b981",
                    "error-container":"#ffdad6","error":"#ba1a1a","surface-container-low":"#f2f4f6",
                    "surface-container-high":"#e6e8ea","surface-bright":"#ffffff",
                    "tertiary-fixed":"#d3e4fe","tertiary":"#505f76","tertiary-fixed-dim":"#b7c8e1","secondary":"#006b5f"
                },
                fontFamily: { body: ["Inter"], display: ["Manrope"] }
            }}
        }
    </script>
    <style>.material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }</style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen">
<?php require_once __DIR__ . '/../partials/staff_nav.php'; ?>

<div class="md:ml-[280px] p-8">
    <div class="max-w-5xl mx-auto space-y-8">
        <div>
            <h1 class="text-3xl font-display font-bold text-on-surface">Pharmacy Queue</h1>
            <p class="text-on-surface-variant mt-1">Pending prescriptions to dispense</p>
        </div>

        <?php if(isset($_GET['dispensed'])): ?>
            <div class="bg-secondary-container/20 border border-secondary-container/50 px-4 py-3 rounded-lg text-sm text-on-secondary-container font-semibold flex items-center gap-2">
                <span class="material-symbols-outlined text-[18px]">check_circle</span>
                Prescription marked as dispensed successfully.
            </div>
        <?php endif; ?>

        <!-- Pending Queue -->
        <div class="bg-surface rounded-xl border border-surface-variant shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-surface-variant bg-surface-bright flex items-center justify-between">
                <h2 class="font-display font-bold text-lg text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-error">pending_actions</span>
                    Pending Dispensing
                    <span class="ml-2 bg-error text-white text-xs font-bold px-2 py-0.5 rounded-full"><?php echo count($pending); ?></span>
                </h2>
            </div>
            <?php if(empty($pending)): ?>
                <div class="p-10 text-center">
                    <span class="material-symbols-outlined text-[48px] text-surface-variant">medication</span>
                    <p class="text-on-surface-variant mt-2 font-medium">No pending prescriptions. All clear!</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-surface-container-low border-b border-surface-variant text-xs text-on-surface-variant uppercase tracking-wider font-bold">
                            <tr>
                                <th class="px-5 py-3">Patient</th>
                                <th class="px-5 py-3">Medication</th>
                                <th class="px-5 py-3">Dosage</th>
                                <th class="px-5 py-3">Frequency</th>
                                <th class="px-5 py-3">Doctor</th>
                                <th class="px-5 py-3">Ordered</th>
                                <th class="px-5 py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-surface-variant">
                            <?php foreach($pending as $rx): ?>
                            <tr class="hover:bg-secondary-container/5 transition-colors">
                                <td class="px-5 py-4 font-semibold text-sm text-on-surface"><?php echo htmlspecialchars($rx['patient_name']); ?></td>
                                <td class="px-5 py-4 text-sm font-bold text-primary flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[16px]">medication</span>
                                    <?php echo htmlspecialchars($rx['drug_name']); ?>
                                </td>
                                <td class="px-5 py-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['dosage'] ?? '—'); ?></td>
                                <td class="px-5 py-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['frequency'] ?? '—'); ?></td>
                                <td class="px-5 py-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['doctor_name']); ?></td>
                                <td class="px-5 py-4 text-xs text-on-surface-variant"><?php echo date('M d, H:i', strtotime($rx['created_at'])); ?></td>
                                <td class="px-5 py-4">
                                    <form method="POST">
                                        <input type="hidden" name="dispense_id" value="<?php echo (int)$rx['id']; ?>">
                                        <button type="submit"
                                            onclick="return confirm('Mark <?php echo htmlspecialchars($rx['drug_name']); ?> as dispensed for <?php echo htmlspecialchars($rx['patient_name']); ?>?')"
                                            class="px-4 py-1.5 bg-primary text-on-primary rounded-lg text-xs font-bold hover:bg-primary/90 transition-colors flex items-center gap-1">
                                            <span class="material-symbols-outlined text-[14px]">check</span> Dispense
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recently Dispensed -->
        <?php if(!empty($dispensed)): ?>
        <div class="bg-surface rounded-xl border border-surface-variant shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-surface-variant bg-surface-bright">
                <h2 class="font-display font-bold text-lg text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">task_alt</span> Recently Dispensed
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-surface-container-low border-b border-surface-variant text-xs text-on-surface-variant uppercase tracking-wider font-bold">
                        <tr>
                            <th class="px-5 py-3">Patient</th>
                            <th class="px-5 py-3">Medication</th>
                            <th class="px-5 py-3">Dosage</th>
                            <th class="px-5 py-3">Frequency</th>
                            <th class="px-5 py-3">Doctor</th>
                            <th class="px-5 py-3">Dispensed At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-variant">
                        <?php foreach($dispensed as $rx): ?>
                        <tr class="hover:bg-surface-container-low/50 transition-colors opacity-75">
                            <td class="px-5 py-3 text-sm font-medium text-on-surface"><?php echo htmlspecialchars($rx['patient_name']); ?></td>
                            <td class="px-5 py-3 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['drug_name']); ?></td>
                            <td class="px-5 py-3 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['dosage'] ?? '—'); ?></td>
                            <td class="px-5 py-3 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['frequency'] ?? '—'); ?></td>
                            <td class="px-5 py-3 text-sm text-on-surface-variant"><?php echo htmlspecialchars($rx['doctor_name']); ?></td>
                            <td class="px-5 py-3 text-xs text-on-surface-variant"><?php echo date('M d, H:i', strtotime($rx['dispensed_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
