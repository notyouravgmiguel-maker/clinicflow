<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
use App\SpecialtyPacks;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = $_SESSION['user_id'];

// ── Specialty packs: decide which clinical blocks this clinic sees ──────────
$hasOcular      = SpecialtyPacks::featureEnabled('ocular_exam');   // original eye-clinic workflow
$hasDental      = SpecialtyPacks::featureEnabled('dental_chart');
$specialtyForms = SpecialtyPacks::enabledForms();
$specialtyTabs  = [];
if ($hasDental) $specialtyTabs['dental'] = ['label' => 'Dental Chart', 'icon' => 'dentistry'];
foreach ($specialtyForms as $code => $f) $specialtyTabs['sf-' . $code] = ['label' => $f['name'], 'icon' => SpecialtyPacks::get($f['specialty_code'])['icon'] ?? 'assignment'];

// Get active announcements
$stmt = $conn->query("SELECT * FROM announcements WHERE is_active = 1 ORDER BY created_at DESC");
$announcements = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Get active queue
$stmt = $conn->prepare("
    SELECT q.id, q.status, p.id as patient_id, p.first_name, p.last_name, p.dob, DATE_FORMAT(q.created_at, '%h:%i %p') as time_in 
    FROM queues q
    JOIN patients p ON q.patient_id = p.id
    WHERE q.doctor_id = ? AND q.status IN ('waiting', 'in-consultation')
    ORDER BY q.status ASC, q.created_at ASC
");
$stmt->execute([$doctorId]);
$queues = $stmt->fetchAll(\PDO::FETCH_ASSOC);

$patientsWaiting = 0;
$inConsultation = 0;

$activePatient = null;
$waitingPatients = [];

foreach ($queues as $q) {
    if ($q['status'] === 'waiting') {
        $patientsWaiting++;
        $waitingPatients[] = $q;
    }
    if ($q['status'] === 'in-consultation') {
        $inConsultation++;
        if (!$activePatient) {
            $activePatient = $q;
        } else {
            $waitingPatients[] = $q; // push secondary to left
        }
    }
}

$activeVitals = null;
if ($activePatient) {
    try {
        $stmt = $conn->prepare("SELECT blood_pressure, temperature, weight, pulse FROM queue_vitals WHERE queue_id = ? ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([$activePatient['id']]);
        $activeVitals = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    } catch (\PDOException $e) {
        $activeVitals = null;
    }
}

// ── Vitals Red-Flag Detection ────────────────────────────────────────────────
$tempVal   = (float)($activeVitals['temperature'] ?? 0);
$weightVal = (float)($activeVitals['weight'] ?? 0);
$bpParts   = explode('/', $activeVitals['blood_pressure'] ?? '0/0');
$bpSys     = (int)($bpParts[0] ?? 0);
$tempAlert   = $tempVal >= 38.5;
$bpAlert     = $bpSys >= 160;
$weightAlert = $weightVal > 0 && ($weightVal < 20 || $weightVal > 250);

$patientHistory = null;
$patientVisits  = [];
$vitalsTrend    = [];
if ($activePatient && !empty($activePatient['patient_id'])) {
    try {
        $stmt = $conn->prepare("SELECT allergies, conditions, medications FROM patient_medical_history WHERE patient_id = ?");
        $stmt->execute([(int)$activePatient['patient_id']]);
        $patientHistory = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    } catch (\PDOException $e) { $patientHistory = null; }

    try {
        $stmt = $conn->prepare("SELECT v.visit_date, v.clinical_notes, u.name AS doctor_name FROM visits v JOIN users u ON v.doctor_id = u.id WHERE v.patient_id = ? ORDER BY v.visit_date DESC LIMIT 20");
        $stmt->execute([(int)$activePatient['patient_id']]);
        $patientVisits = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\PDOException $e) { $patientVisits = []; }

    // Vitals trend — last 5 recorded sessions for this patient
    try {
        $stmt = $conn->prepare("
            SELECT qv.temperature, qv.blood_pressure, qv.weight,
                   DATE_FORMAT(qv.created_at,'%b %d') as label
            FROM queue_vitals qv
            JOIN queues q ON q.id = qv.queue_id
            WHERE q.patient_id = ?
            ORDER BY qv.created_at DESC LIMIT 5
        ");
        $stmt->execute([(int)$activePatient['patient_id']]);
        $vitalsTrend = array_reverse($stmt->fetchAll(\PDO::FETCH_ASSOC));
    } catch (\PDOException $e) { $vitalsTrend = []; }

    // Audit: doctor viewed this patient record
    auditLog($conn, $doctorId, 'view_patient_consultation', 'patient', (int)$activePatient['patient_id']);
}

// Pending lab results badge
$labBadge = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM lab_orders WHERE doctor_id = ? AND status = 'resulted'");
    $stmt->execute([$doctorId]);
    $labBadge = (int)$stmt->fetchColumn();
} catch (\PDOException $e) { $labBadge = 0; }

// Today's total seen
$stmt = $conn->prepare("SELECT COUNT(*) FROM visits WHERE doctor_id = ? AND DATE(visit_date) = CURRENT_DATE()");
$stmt->execute([$doctorId]);
$seenToday = $stmt->fetchColumn();

// Fetch active lab tests from services table
$labTests = [];
try {
    $stmt = $conn->query("SELECT name FROM services WHERE category = 'lab' AND is_active = 1 ORDER BY name ASC");
    $labTests = $stmt->fetchAll(\PDO::FETCH_COLUMN);
} catch (\Exception $e) {}
if (empty($labTests)) {
    $labTests = ['Full Blood Count (FBC)', 'Malaria RDT', 'Urinalysis', 'Blood Glucose (Fasting)', 'HbA1c', 'Lipid Profile', 'Liver Function Test (LFT)', 'Kidney Function Test (KFT)', 'Chest X-Ray', 'ECG / 12-Lead', 'Thyroid Function (TSH)', 'Pregnancy Test (UPT)'];
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Doctor Workspace - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "primary": "#006c49", "on-primary": "#ffffff", "surface": "#f7f9fb", "background": "#f7f9fb",
                        "surface-variant": "#e0e3e5", "on-surface": "#191c1e", "on-surface-variant": "#3c4a42",
                        "secondary-container": "#6df5e1", "on-secondary-container": "#006f64", "primary-container": "#10b981",
                        "error-container": "#ffdad6", "error": "#ba1a1a", "surface-container-low": "#f2f4f6",
                        "surface-container-high": "#e6e8ea", "surface-bright": "#ffffff",
                        "tertiary-fixed": "#d3e4fe", "tertiary": "#505f76", "tertiary-fixed-dim": "#b7c8e1", "secondary": "#006b5f"
                    },
                    "fontFamily": {
                        "body": ["Inter"], "display": ["Manrope"]
                    }
                }
            }
        }
    </script>
    <style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .shadow-ambient { box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05), 0 2px 4px -2px rgb(0 0 0 / 0.05); }
        .consult-workspace textarea,
        .consult-workspace input[type="text"],
        .consult-workspace input[type="time"],
        .consult-workspace select { font-size: 1rem; line-height: 1.5; }
        .consult-workspace .consult-label { font-size: 0.875rem; font-weight: 600; color: #1a2e24; }
        .consult-workspace .section-heading { font-size: 1rem; letter-spacing: 0.03em; }
        @keyframes pulse-ring { 0%, 100% { box-shadow: 0 0 0 0 rgba(0,108,73,0.4); } 50% { box-shadow: 0 0 0 8px rgba(0,108,73,0); } }
        .add-to-soap-btn { animation: pulse-ring 2s ease-in-out infinite; }
        /* Ocular exam — uniform section system */
        .oc-form { display: flex; flex-direction: column; gap: 1.25rem; }
        .oc-section { background: #f4f7f5; border: 1px solid #d5e0da; border-radius: 0.75rem; padding: 1.25rem; }
        .oc-section-title {
            display: flex; align-items: center; gap: 0.5rem;
            font-size: 0.8125rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase;
            color: #006c49; padding-bottom: 0.75rem; margin-bottom: 1rem;
            border-bottom: 2px solid #c5d9cf;
        }
        .oc-section-title .material-symbols-outlined { font-size: 1.125rem; }
        .oc-label { display: block; font-size: 0.75rem; font-weight: 600; color: #3d5248; margin-bottom: 0.375rem; }
        .oc-input, .oc-textarea {
            width: 100%; padding: 0.625rem 0.75rem; font-size: 0.9375rem; line-height: 1.4;
            background: #fff; border: 1px solid #c5d9cf; border-radius: 0.5rem;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .oc-input:focus, .oc-textarea:focus { outline: none; border-color: #006c49; box-shadow: 0 0 0 2px rgba(0,108,73,0.12); }
        .oc-textarea { resize: vertical; min-height: 4.5rem; }
        .oc-field { display: flex; flex-direction: column; }
        .oc-grid-2 { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        @media (min-width: 768px) { .oc-grid-2 { grid-template-columns: 1fr 1fr; } }
        .oc-grid-4 { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        @media (min-width: 640px) { .oc-grid-4 { grid-template-columns: 1fr 1fr; } }
        @media (min-width: 1280px) { .oc-grid-4 { grid-template-columns: repeat(4, 1fr); } }
        .oc-eye-card { background: #fff; border: 1px solid #d5e0da; border-radius: 0.625rem; padding: 1rem; }
        .oc-eye-card-title { font-size: 0.6875rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #505f76; text-align: center; padding-bottom: 0.5rem; margin-bottom: 0.75rem; border-bottom: 1px solid #e8efeb; }
        .oc-eye-row { display: grid; grid-template-columns: 5.5rem 1fr 1fr; gap: 0.5rem; align-items: center; margin-bottom: 0.5rem; }
        .oc-eye-row:last-child { margin-bottom: 0; }
        .oc-eye-row-head { display: grid; grid-template-columns: 5.5rem 1fr 1fr; gap: 0.5rem; margin-bottom: 0.375rem; font-size: 0.6875rem; font-weight: 700; text-transform: uppercase; color: #6c7a71; text-align: center; }
        .oc-eye-row-head > :first-child { text-align: left; }
        .oc-eye-tag { font-size: 0.75rem; font-weight: 700; color: #3d5248; }
        .oc-eye-input { text-align: center; padding: 0.5rem; font-size: 0.9375rem; }
        .oc-eye-row-time { display: grid; grid-template-columns: 5.5rem 1fr; gap: 0.5rem; align-items: center; margin-top: 0.5rem; }
        .oc-rx-grid { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        @media (min-width: 768px) { .oc-rx-grid { grid-template-columns: repeat(3, 1fr); } }
        .oc-rx-block { background: #fff; border: 1px solid #d5e0da; border-radius: 0.625rem; padding: 1rem; }
        .oc-rx-block-title { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #505f76; text-align: center; background: #e8efeb; padding: 0.375rem 0.5rem; border-radius: 0.375rem; margin-bottom: 0.75rem; }
        .oc-rx-row { display: grid; grid-template-columns: 3rem 1fr 1fr; gap: 0.5rem; align-items: center; margin-bottom: 0.5rem; }
        .oc-rx-row-head { display: grid; grid-template-columns: 3rem 1fr 1fr; gap: 0.5rem; margin-bottom: 0.375rem; font-size: 0.6875rem; font-weight: 700; text-transform: uppercase; color: #6c7a71; text-align: center; }
        .oc-rx-label { font-size: 0.8125rem; font-weight: 700; color: #3d5248; text-align: right; padding-right: 0.25rem; }
        .oc-table-wrap { overflow-x: auto; background: #fff; border: 1px solid #d5e0da; border-radius: 0.625rem; }
        .oc-table { width: 100%; border-collapse: collapse; min-width: 36rem; }
        .oc-table th { font-size: 0.625rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6c7a71; padding: 0.5rem 0.375rem; background: #e8efeb; border-bottom: 1px solid #d5e0da; text-align: center; white-space: nowrap; }
        .oc-table th:first-child { text-align: left; padding-left: 0.75rem; width: 3rem; }
        .oc-table td { padding: 0.375rem; border-bottom: 1px solid #eef3f0; vertical-align: middle; }
        .oc-table tr:last-child td { border-bottom: none; }
        .oc-table .oc-eye-tag { display: block; text-align: center; padding: 0.25rem; }
        .oc-table .oc-input { padding: 0.5rem 0.375rem; font-size: 0.875rem; text-align: center; }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/localforage@1.10.0/dist/localforage.min.js"></script>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex antialiased overflow-hidden">
    <!-- SideNavBar -->
    <?php require_once __DIR__ . '/../partials/doctor_nav.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col md:ml-[280px] h-screen overflow-hidden">
        <header class="flex justify-between items-center h-16 px-8 w-full bg-surface border-b border-surface-variant shrink-0 z-40">
            <div class="flex items-center gap-4">
                <h2 class="text-xl font-display font-bold text-primary">Dr. <?php echo htmlspecialchars($_SESSION['name']); ?></h2>
            </div>
            <div class="flex gap-6 items-center">
                <div class="flex items-center gap-2 text-sm font-semibold text-on-surface-variant">
                    <span class="material-symbols-outlined text-primary text-[18px]">airline_seat_recline_normal</span>
                    Wait: <span id="waitCounter"><?php echo $patientsWaiting; ?></span>
                </div>
                <div class="flex items-center gap-2 text-sm font-semibold text-on-surface-variant">
                    <span class="material-symbols-outlined text-primary text-[18px]">task_alt</span>
                    Seen: <span id="seenCounter"><?php echo $seenToday; ?></span>
                </div>
            </div>
        </header>

        <?php if(!empty($announcements)): ?>
            <div class="px-8 py-3 bg-secondary-container/20 border-b border-surface-variant flex flex-col gap-3 shrink-0 z-30 overflow-y-auto max-h-32">
                <?php foreach($announcements as $ann): ?>
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-secondary text-[20px] shrink-0 mt-0.5">campaign</span>
                        <div>
                            <h4 class="text-sm font-bold text-on-surface"><?php echo htmlspecialchars($ann['title']); ?></h4>
                            <p class="text-xs text-on-surface-variant mt-0.5"><?php echo nl2br(htmlspecialchars($ann['body'])); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Split Workspace Canvas -->
        <main class="flex-1 p-6 overflow-hidden flex flex-col h-full">
            <div class="flex-1 grid grid-cols-1 <?php echo $activePatient ? 'lg:grid-cols-12' : 'lg:grid-cols-3'; ?> gap-4 lg:gap-6 h-full overflow-hidden">
                
                <!-- Left Column: Queue List -->
                <div class="<?php echo $activePatient ? 'lg:col-span-2' : 'lg:col-span-1'; ?> bg-surface rounded-xl border border-surface-variant shadow-ambient flex flex-col overflow-hidden h-full <?php echo $activePatient ? 'max-lg:max-h-48' : ''; ?>">
                    <div class="p-4 border-b border-surface-variant bg-surface-bright shrink-0">
                        <h3 class="font-display font-bold text-lg text-on-surface">Queue &amp; Next Up</h3>
                    </div>
                    
                    <div id="queueList" class="flex-1 overflow-y-auto p-4 space-y-3 bg-surface-container-low/30">
                        <?php if(empty($waitingPatients)): ?>
                            <div class="p-6 text-center">
                                <span class="material-symbols-outlined text-3xl text-surface-variant mb-2">check_circle</span>
                                <p class="text-sm text-on-surface-variant font-medium">No one is waiting. Great job!</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($waitingPatients as $q): ?>
                                <div data-queue-id="<?php echo (int)$q['id']; ?>" class="bg-surface rounded-lg p-4 border border-surface-variant shadow-sm hover:border-primary/30 transition-colors flex flex-col gap-3 relative <?php echo $q['status'] === 'in-consultation' ? 'border-primary/50 ring-1 ring-primary/20' : ''; ?>">
                                    <?php if($q['status'] === 'in-consultation'): ?>
                                        <span class="absolute top-2 right-2 flex w-2 h-2 rounded-full bg-primary animate-pulse"></span>
                                    <?php endif; ?>
                                    
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm shrink-0">
                                            <?php echo substr($q['first_name'], 0, 1) . substr($q['last_name'], 0, 1); ?>
                                        </div>
                                        <div class="overflow-hidden">
                                            <h4 class="text-sm font-bold text-on-surface truncate"><?php echo htmlspecialchars($q['first_name'] . ' ' . $q['last_name']); ?></h4>
                                            <p class="text-xs text-on-surface-variant">Arrived: <?php echo $q['time_in']; ?></p>
                                        </div>
                                    </div>

                                    <a href="patients.php?patient_id=<?php echo (int)$q['patient_id']; ?>" class="w-full py-1.5 bg-surface-variant text-on-surface-variant rounded font-semibold text-xs hover:bg-outline-variant transition-colors flex items-center justify-center gap-1">
                                        <span class="material-symbols-outlined text-[14px]">folder_shared</span>
                                        View Record
                                    </a>
                                    
                                    <?php if($q['status'] === 'waiting' && !$activePatient): ?>
                                        <form method="POST" action="../api/doctor_actions.php" class="mt-1">
                                            <input type="hidden" name="action" value="start">
                                            <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                                            <button type="submit" class="w-full py-1.5 bg-primary text-on-primary rounded font-semibold text-xs hover:bg-primary/90 transition-colors flex items-center justify-center gap-1">
                                                <span class="material-symbols-outlined text-[14px]">play_circle</span>
                                                Call In
                                            </button>
                                        </form>
                                    <?php elseif($q['status'] === 'waiting'): ?>
                                        <button disabled class="w-full py-1.5 bg-surface-variant text-on-surface-variant opacity-50 rounded font-semibold text-xs flex items-center justify-center gap-1 cursor-not-allowed">
                                            Waiting
                                        </button>
                                    <?php elseif($q['status'] === 'in-consultation' && $activePatient['id'] !== $q['id']): ?>
                                        <button disabled class="w-full py-1.5 bg-secondary-container/50 text-on-secondary-container rounded font-semibold text-xs flex items-center justify-center gap-1 cursor-not-allowed">
                                            Active Elsewhere
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column: Active Consultation Workspace -->
                <div class="<?php echo $activePatient ? 'lg:col-span-10' : 'lg:col-span-2'; ?> bg-surface rounded-xl border border-surface-variant shadow-ambient flex flex-col relative overflow-hidden h-full">
                    <?php if(!$activePatient): ?>
                        <div class="flex-1 flex flex-col items-center justify-center p-8 text-center bg-surface-bright">
                            <span class="material-symbols-outlined text-[80px] text-surface-variant mb-4">clinical_notes</span>
                            <h3 class="text-xl font-display font-bold text-on-surface">No Active Consultation</h3>
                            <p class="text-on-surface-variant mt-2 max-w-md">Select a patient from the queue on the left and click "Call In" to begin their session here.</p>
                        </div>
                    <?php else: ?>
                        <!-- Active Patient Header -->
                        <div class="px-6 py-4 border-b border-surface-variant bg-surface-bright flex justify-between items-center shrink-0 z-10 shadow-sm relative">
                            <div class="flex items-center gap-4">
                                <div class="w-14 h-14 rounded-full bg-primary/10 border-2 border-primary/30 flex items-center justify-center text-primary font-display font-bold text-xl">
                                    <?php echo substr($activePatient['first_name'], 0, 1) . substr($activePatient['last_name'], 0, 1); ?>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h2 class="text-2xl font-bold text-on-surface leading-tight"><?php echo htmlspecialchars($activePatient['first_name'] . ' ' . $activePatient['last_name']); ?></h2>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-primary/10 text-primary text-xs font-bold uppercase tracking-wide">
                                            <span class="w-2 h-2 rounded-full bg-primary animate-pulse"></span> In Consultation
                                        </span>
                                    </div>
                                    <?php 
                                        try {
                                            $dob = new DateTime($activePatient['dob']);
                                            $now = new DateTime();
                                            $age = $now->diff($dob)->y;
                                        } catch (Exception $e) {
                                            $age = '?';
                                        }
                                    ?>
                                    <p class="text-sm text-on-surface-variant font-medium mt-1"><?php echo $age; ?> yrs old &nbsp;|&nbsp; DOB: <?php echo htmlspecialchars($activePatient['dob']); ?></p>
                                </div>
                            </div>
                            <button onclick="document.getElementById('historyDrawer').classList.toggle('translate-x-full');" class="px-5 py-2.5 bg-surface-container-low text-on-surface hover:bg-surface-variant rounded-lg font-semibold text-sm transition-colors flex items-center gap-2 border border-surface-variant shadow-sm">
                                <span class="material-symbols-outlined text-[18px]">history</span>
                                View Medical History
                            </button>
                        </div>

                        <!-- Workspace Content -->
                        <div class="flex-1 overflow-y-auto p-5 lg:p-6 space-y-5 bg-background/50 relative consult-workspace">
                            
                            <!-- Patient Vitals Cards (with red-flag detection) -->
                            <?php
                                $bpCardCls  = $bpAlert     ? 'bg-error-container/40 border-error/40' : 'bg-secondary-container/10 border-secondary-container/30';
                                $bpIconCls  = $bpAlert     ? 'bg-error/10 text-error'     : 'bg-secondary-container/20 text-secondary';
                                $tempCardCls = $tempAlert  ? 'bg-error-container/40 border-error/40' : 'bg-primary/5 border-primary/10';
                                $tempIconCls = $tempAlert  ? 'bg-error/10 text-error'     : 'bg-primary/10 text-primary';
                                $wtCardCls  = $weightAlert ? 'bg-error-container/40 border-error/40' : 'bg-tertiary-fixed/30 border-tertiary-fixed-dim/50';
                                $wtIconCls  = $weightAlert ? 'bg-error/10 text-error'     : 'bg-tertiary-fixed-dim/30 text-tertiary';
                            ?>
                            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                                <div class="<?php echo $bpCardCls; ?> border p-3 lg:p-4 rounded-xl flex items-center gap-3 shadow-sm">
                                    <div class="w-10 h-10 rounded-full <?php echo $bpIconCls; ?> flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-[20px]">favorite</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[10px] lg:text-xs text-on-surface-variant uppercase font-bold tracking-wider mb-0.5 flex items-center gap-1">
                                            BP <?php if($bpAlert): ?><span class="text-error">🔴</span><?php endif; ?>
                                        </p>
                                        <p class="text-lg font-display font-bold text-on-surface truncate">
                                            <?php echo htmlspecialchars($activeVitals['blood_pressure'] ?? '--/--'); ?> <span class="text-xs font-normal text-on-surface-variant">mmHg</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="<?php echo $tempCardCls; ?> border p-3 lg:p-4 rounded-xl flex items-center gap-3 shadow-sm">
                                    <div class="w-10 h-10 rounded-full <?php echo $tempIconCls; ?> flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-[20px]">thermometer</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[10px] lg:text-xs text-on-surface-variant uppercase font-bold tracking-wider mb-0.5 flex items-center gap-1">
                                            Temp <?php if($tempAlert): ?><span class="text-error">🔴</span><?php endif; ?>
                                        </p>
                                        <p class="text-lg font-display font-bold text-on-surface">
                                            <?php echo htmlspecialchars($activeVitals['temperature'] ?? '--'); ?> <span class="text-xs font-normal text-on-surface-variant">°C</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="<?php echo $wtCardCls; ?> border p-3 lg:p-4 rounded-xl flex items-center gap-3 shadow-sm">
                                    <div class="w-10 h-10 rounded-full <?php echo $wtIconCls; ?> flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-[20px]">monitor_weight</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[10px] lg:text-xs text-on-surface-variant uppercase font-bold tracking-wider mb-0.5 flex items-center gap-1">
                                            Weight <?php if($weightAlert): ?><span class="text-error">🔴</span><?php endif; ?>
                                        </p>
                                        <p class="text-lg font-display font-bold text-on-surface">
                                            <?php echo htmlspecialchars($activeVitals['weight'] ?? '--'); ?> <span class="text-xs font-normal text-on-surface-variant">kg</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="bg-surface-container-low border border-surface-variant p-3 lg:p-4 rounded-xl flex items-center gap-3 shadow-sm">
                                    <div class="w-10 h-10 rounded-full bg-surface-variant text-on-surface-variant flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-[20px]">pulse_alert</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-[10px] lg:text-xs text-on-surface-variant uppercase font-bold tracking-wider mb-0.5">Pulse</p>
                                        <p class="text-lg font-display font-bold text-on-surface">
                                            <?php echo htmlspecialchars($activeVitals['pulse'] ?? '--'); ?> <span class="text-xs font-normal text-on-surface-variant">bpm</span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <?php if(!empty($vitalsTrend)): ?>
                            <!-- Vitals Trend Chart -->
                            <div class="bg-surface border border-surface-variant rounded-xl p-4 shadow-sm">
                                <h4 class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-primary text-[16px]">show_chart</span>
                                    Vitals Trend (Last <?php echo count($vitalsTrend); ?> Visits)
                                </h4>
                                <canvas id="vitalsTrendChart" height="80"></canvas>
                            </div>
                            <?php endif; ?>

                            <form id="consultationForm" onsubmit="handleConsultationSubmit(event, <?php echo $activePatient['id']; ?>, <?php echo (int)$activePatient['patient_id']; ?>)">

                                <?php if ($hasOcular): ?>
                                <!-- SOAP Templates Dropdown -->
                                <div class="flex items-center gap-3 mb-4">
                                    <span class="material-symbols-outlined text-primary text-[20px]">auto_fix_high</span>
                                    <label class="text-sm font-bold text-on-surface-variant uppercase tracking-wider">Load Template:</label>
                                    <select id="soapTemplate" onchange="loadTemplate(this.value)" class="flex-1 px-4 py-2.5 bg-surface border border-surface-variant rounded-lg text-base focus:outline-none focus:border-primary transition-all">
                                        <option value="">— Select a clinical template —</option>
                                        <option value="conjunctivitis">👁️ Bacterial Conjunctivitis</option>
                                        <option value="glaucoma">🟢 Glaucoma Follow-up</option>
                                        <option value="refractive">👓 Myopia / Astigmatism</option>
                                        <option value="cataract">🌫️ Cataract Evaluation</option>
                                        <option value="dryeye">💧 Dry Eye Syndrome</option>
                                    </select>
                                </div>
                                <?php endif; ?>

                                <!-- Tabs Header -->
                                <div class="flex gap-6 mb-4 border-b-2 border-surface-variant">
                                    <button type="button" onclick="switchTab('soap')" id="tab-btn-soap" class="pb-3 text-base font-bold border-b-[3px] border-primary text-primary transition-colors flex items-center gap-2 -mb-[2px]">
                                        <span class="material-symbols-outlined text-[22px]">edit_document</span> SOAP Notes
                                    </button>
                                    <?php if ($hasOcular): ?>
                                    <button type="button" onclick="switchTab('ocular')" id="tab-btn-ocular" class="pb-3 text-base font-bold border-b-[3px] border-transparent text-on-surface-variant hover:text-primary transition-colors flex items-center gap-2 -mb-[2px]">
                                        <span class="material-symbols-outlined text-[22px]">visibility</span> Ocular Examination
                                    </button>
                                    <?php endif; ?>
                                    <?php foreach ($specialtyTabs as $tabKey => $tab): ?>
                                    <button type="button" onclick="switchTab('<?php echo $tabKey; ?>')" id="tab-btn-<?php echo $tabKey; ?>" class="pb-3 text-base font-bold border-b-[3px] border-transparent text-on-surface-variant hover:text-primary transition-colors flex items-center gap-2 -mb-[2px]">
                                        <span class="material-symbols-outlined text-[22px]"><?php echo htmlspecialchars($tab['icon']); ?></span> <?php echo htmlspecialchars($tab['label']); ?>
                                    </button>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Clinical Notes (SOAP Format) -->
                                <div id="tab-content-soap" class="space-y-5 mb-6 bg-surface p-6 rounded-xl border border-surface-variant shadow-sm block">
                                    <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                                        <span class="material-symbols-outlined text-primary text-[24px]">edit_document</span>
                                        Clinical Notes (SOAP)
                                    </h3>
                                    <div>
                                        <label class="consult-label block mb-2">Subjective (Chief Complaint)</label>
                                        <textarea id="soap-subjective" name="subjective" rows="4" class="w-full px-4 py-3 bg-surface-container-low border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:bg-surface transition-all text-base" placeholder="Reception intake note / Patient reports..."></textarea>
                                    </div>
                                    <div>
                                        <label class="consult-label block mb-2">Objective (Observed Findings)</label>
                                        <textarea id="soap-objective" name="objective" rows="4" class="w-full px-4 py-3 bg-surface-container-low border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:bg-surface transition-all text-base" placeholder="On examination..."></textarea>
                                    </div>
                                    <div>
                                        <label class="consult-label block mb-2">Assessment (Diagnosis)</label>
                                        <textarea id="soap-assessment" name="assessment" rows="3" class="w-full px-4 py-3 bg-surface-container-low border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:bg-surface transition-all text-base" placeholder="Diagnosed with..."></textarea>
                                    </div>
                                    <div>
                                        <label class="consult-label block mb-2">Plan (Treatment Plan)</label>
                                        <textarea id="soap-plan" name="plan" rows="5" class="w-full px-4 py-3 bg-surface-container-low border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:bg-surface transition-all text-base" placeholder="Treatment involves..."></textarea>
                                    </div>
                                </div>

                                <?php if ($hasOcular): ?>
                                <!-- Ocular Examination Content -->
                                <div id="tab-content-ocular" class="hidden mb-6 bg-surface p-6 rounded-xl border border-surface-variant shadow-sm">
                                    <!-- Prominent Add to SOAP callout -->
                                    <div class="bg-primary/5 border-2 border-primary rounded-xl p-5 mb-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                                        <div class="flex items-start gap-3 flex-1">
                                            <span class="material-symbols-outlined text-primary text-[32px] shrink-0">touch_app</span>
                                            <div>
                                                <p class="text-lg font-bold text-on-surface">Fill in the exam, then click Add to SOAP</p>
                                                <p class="text-base text-on-surface-variant mt-1 leading-relaxed">Complete the ocular examination form below. When you are finished, click the green <strong class="text-primary">Add to SOAP</strong> button — it will copy all your findings into the SOAP Notes tab automatically.</p>
                                            </div>
                                        </div>
                                        <button type="button" id="addToSoapBtn" onclick="generateSOAPFromOcular()" class="add-to-soap-btn bg-primary text-on-primary px-8 py-4 rounded-xl text-lg font-bold hover:bg-primary/90 transition-all flex items-center justify-center gap-2 shadow-lg shrink-0 w-full lg:w-auto">
                                            <span class="material-symbols-outlined text-[28px]">auto_awesome</span>
                                            Add to SOAP
                                        </button>
                                    </div>

                                    <div class="flex justify-between items-center mb-4 pb-3 border-b border-surface-variant">
                                        <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                                            <span class="material-symbols-outlined text-primary text-[24px]">visibility</span>
                                            Ocular Examination Form
                                        </h3>
                                    </div>
                                    
                                    <div class="oc-form">
                                        <!-- 1. Case History -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">history_edu</span> Case History</h4>
                                            <div class="oc-grid-2">
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-cc">Chief Complaint</label>
                                                    <textarea id="oc-cc" class="oc-textarea" rows="3"></textarea>
                                                </div>
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-mh">Medical History</label>
                                                    <textarea id="oc-mh" class="oc-textarea" rows="3"></textarea>
                                                </div>
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-foh">Family Ocular History</label>
                                                    <input type="text" id="oc-foh" class="oc-input">
                                                </div>
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-fmh">Family Medical History</label>
                                                    <input type="text" id="oc-fmh" class="oc-input">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 2. Visual Acuity -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">visibility</span> Visual Acuity</h4>
                                            <div class="oc-eye-card max-w-xl">
                                                <div class="oc-eye-row-head"><span>Measure</span><span>OD (Right)</span><span>OS (Left)</span></div>
                                                <div class="oc-eye-row">
                                                    <span class="oc-eye-tag">VA (Aided)</span>
                                                    <input type="text" id="oc-va-aided-od" class="oc-input oc-eye-input">
                                                    <input type="text" id="oc-va-aided-os" class="oc-input oc-eye-input">
                                                </div>
                                                <div class="oc-eye-row">
                                                    <span class="oc-eye-tag">VA (Unaided)</span>
                                                    <input type="text" id="oc-va-un-od" class="oc-input oc-eye-input">
                                                    <input type="text" id="oc-va-un-os" class="oc-input oc-eye-input">
                                                </div>
                                                <div class="oc-eye-row">
                                                    <span class="oc-eye-tag">Pin-Hole</span>
                                                    <input type="text" id="oc-ph-od" class="oc-input oc-eye-input">
                                                    <input type="text" id="oc-ph-os" class="oc-input oc-eye-input">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 3. Clinical Measurements -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">biotech</span> Clinical Measurements</h4>
                                            <div class="oc-grid-4">
                                                <div class="oc-eye-card">
                                                    <div class="oc-eye-card-title">Tonometer (NCT)</div>
                                                    <div class="oc-eye-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-eye-row">
                                                        <span class="oc-eye-tag">IOP</span>
                                                        <input type="text" id="oc-ton-od" class="oc-input oc-eye-input">
                                                        <input type="text" id="oc-ton-os" class="oc-input oc-eye-input">
                                                    </div>
                                                    <div class="oc-eye-row-time">
                                                        <span class="oc-eye-tag">Time</span>
                                                        <input type="time" id="oc-ton-time" class="oc-input">
                                                    </div>
                                                </div>
                                                <div class="oc-eye-card">
                                                    <div class="oc-eye-card-title">Fundoscopy</div>
                                                    <div class="oc-eye-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-eye-row">
                                                        <span class="oc-eye-tag">Findings</span>
                                                        <input type="text" id="oc-fun-od" class="oc-input oc-eye-input">
                                                        <input type="text" id="oc-fun-os" class="oc-input oc-eye-input">
                                                    </div>
                                                </div>
                                                <div class="oc-eye-card">
                                                    <div class="oc-eye-card-title">Central Visual Field</div>
                                                    <div class="oc-eye-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-eye-row">
                                                        <span class="oc-eye-tag">CVF</span>
                                                        <input type="text" id="oc-cvf-od" class="oc-input oc-eye-input">
                                                        <input type="text" id="oc-cvf-os" class="oc-input oc-eye-input">
                                                    </div>
                                                </div>
                                                <div class="oc-eye-card">
                                                    <div class="oc-eye-card-title">Slit Lamp</div>
                                                    <div class="oc-eye-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-eye-row">
                                                        <span class="oc-eye-tag">Findings</span>
                                                        <input type="text" id="oc-slit-od" class="oc-input oc-eye-input">
                                                        <input type="text" id="oc-slit-os" class="oc-input oc-eye-input">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 4. Detailed Examinations -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">search</span> Detailed Examinations</h4>
                                            <div class="oc-grid-2">
                                                <div>
                                                    <p class="oc-label mb-2">External Examination</p>
                                                    <div class="oc-table-wrap">
                                                        <table class="oc-table">
                                                            <thead>
                                                                <tr>
                                                                    <th>Eye</th>
                                                                    <th>Sclera</th>
                                                                    <th>Conjunct</th>
                                                                    <th>Pupil</th>
                                                                    <th>Eyelid</th>
                                                                    <th>Lashes</th>
                                                                    <th>Cornea</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <tr>
                                                                    <td><span class="oc-eye-tag">OD</span></td>
                                                                    <td><input type="text" id="oc-ext-scl-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-conj-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-pup-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-eye-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-lash-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-corn-od" class="oc-input"></td>
                                                                </tr>
                                                                <tr>
                                                                    <td><span class="oc-eye-tag">OS</span></td>
                                                                    <td><input type="text" id="oc-ext-scl-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-conj-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-pup-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-eye-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-lash-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-ext-corn-os" class="oc-input"></td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                                <div>
                                                    <p class="oc-label mb-2">Ophthalmoscope</p>
                                                    <div class="oc-table-wrap">
                                                        <table class="oc-table">
                                                            <thead>
                                                                <tr>
                                                                    <th>Eye</th>
                                                                    <th>Lens</th>
                                                                    <th>Arteries</th>
                                                                    <th>Veins</th>
                                                                    <th>Retina</th>
                                                                    <th>C/D</th>
                                                                    <th>Macular</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <tr>
                                                                    <td><span class="oc-eye-tag">OD</span></td>
                                                                    <td><input type="text" id="oc-oph-lens-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-art-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-vein-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-ret-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-cd-od" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-mac-od" class="oc-input"></td>
                                                                </tr>
                                                                <tr>
                                                                    <td><span class="oc-eye-tag">OS</span></td>
                                                                    <td><input type="text" id="oc-oph-lens-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-art-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-vein-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-ret-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-cd-os" class="oc-input"></td>
                                                                    <td><input type="text" id="oc-oph-mac-os" class="oc-input"></td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 5. Refraction & Prescription -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">eyeglasses</span> Refraction &amp; Prescription</h4>
                                            <div class="oc-rx-grid">
                                                <div class="oc-rx-block">
                                                    <div class="oc-rx-block-title">Old Prescription</div>
                                                    <div class="oc-rx-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Sph</span><input type="text" id="oc-old-sph-od" class="oc-input oc-eye-input"><input type="text" id="oc-old-sph-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Cyl</span><input type="text" id="oc-old-cyl-od" class="oc-input oc-eye-input"><input type="text" id="oc-old-cyl-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Axis</span><input type="text" id="oc-old-axis-od" class="oc-input oc-eye-input"><input type="text" id="oc-old-axis-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Add</span><input type="text" id="oc-old-add-od" class="oc-input oc-eye-input"><input type="text" id="oc-old-add-os" class="oc-input oc-eye-input"></div>
                                                </div>
                                                <div class="oc-rx-block">
                                                    <div class="oc-rx-block-title">Auto-Correction</div>
                                                    <div class="oc-rx-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Sph</span><input type="text" id="oc-auto-sph-od" class="oc-input oc-eye-input"><input type="text" id="oc-auto-sph-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Cyl</span><input type="text" id="oc-auto-cyl-od" class="oc-input oc-eye-input"><input type="text" id="oc-auto-cyl-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Axis</span><input type="text" id="oc-auto-axis-od" class="oc-input oc-eye-input"><input type="text" id="oc-auto-axis-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Add</span><input type="text" id="oc-auto-add-od" class="oc-input oc-eye-input"><input type="text" id="oc-auto-add-os" class="oc-input oc-eye-input"></div>
                                                </div>
                                                <div class="oc-rx-block">
                                                    <div class="oc-rx-block-title">Subjective Refraction</div>
                                                    <div class="oc-rx-row-head"><span></span><span>OD</span><span>OS</span></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Sph</span><input type="text" id="oc-subj-sph-od" class="oc-input oc-eye-input"><input type="text" id="oc-subj-sph-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Cyl</span><input type="text" id="oc-subj-cyl-od" class="oc-input oc-eye-input"><input type="text" id="oc-subj-cyl-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Axis</span><input type="text" id="oc-subj-axis-od" class="oc-input oc-eye-input"><input type="text" id="oc-subj-axis-os" class="oc-input oc-eye-input"></div>
                                                    <div class="oc-rx-row"><span class="oc-rx-label">Add</span><input type="text" id="oc-subj-add-od" class="oc-input oc-eye-input"><input type="text" id="oc-subj-add-os" class="oc-input oc-eye-input"></div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 6. Assessment & Notes -->
                                        <div class="oc-section">
                                            <h4 class="oc-section-title"><span class="material-symbols-outlined">note_alt</span> Assessment &amp; Notes</h4>
                                            <div class="oc-grid-2">
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-meds">Medications (List 1–7)</label>
                                                    <textarea id="oc-meds" class="oc-textarea" rows="4" placeholder="1) …&#10;2) …"></textarea>
                                                </div>
                                                <div class="oc-field">
                                                    <label class="oc-label" for="oc-note">Note / Plan</label>
                                                    <textarea id="oc-note" class="oc-textarea" rows="4" placeholder="Treatment plan and follow-up notes…"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <?php require __DIR__ . '/../partials/specialty_forms.php'; ?>

                                <!-- Prescription Builder -->
                                <div class="space-y-4 mb-8 bg-surface p-5 rounded-xl border border-surface-variant shadow-sm">
                                    <h3 class="text-md font-bold text-on-surface flex items-center gap-2">
                                        <span class="material-symbols-outlined text-primary text-[20px]">prescriptions</span> 
                                        Prescription Builder
                                    </h3>
                                    <div id="prescriptionList" class="space-y-2 mb-3 empty:hidden"></div>
                                    
                                    <div class="flex gap-2 items-end bg-surface-container-low p-3 rounded-lg border border-surface-variant shadow-inner">
                                        <div class="flex-1">
                                            <label class="block text-[10px] font-bold uppercase tracking-wide text-on-surface-variant mb-1">Medication Name</label>
                                            <input type="text" id="medName" class="w-full px-3 py-2 bg-surface border border-surface-variant rounded focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all text-sm" placeholder="e.g. Amoxicillin">
                                        </div>
                                        <div class="w-24 shrink-0">
                                            <label class="block text-[10px] font-bold uppercase tracking-wide text-on-surface-variant mb-1">Dosage</label>
                                            <input type="text" id="medDosage" class="w-full px-3 py-2 bg-surface border border-surface-variant rounded focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all text-sm" placeholder="e.g. 500mg">
                                        </div>
                                        <div class="w-32 shrink-0">
                                            <label class="block text-[10px] font-bold uppercase tracking-wide text-on-surface-variant mb-1">Frequency</label>
                                            <input type="text" id="medFreq" class="w-full px-3 py-2 bg-surface border border-surface-variant rounded focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all text-sm" placeholder="e.g. 2x Daily">
                                        </div>
                                        <button type="button" onclick="addMedication()" class="px-4 py-2 bg-surface-variant text-on-surface rounded font-bold text-sm hover:bg-outline-variant transition-colors h-[38px] flex items-center gap-1 shadow-sm shrink-0">
                                            <span class="material-symbols-outlined text-[16px]">add</span> Add
                                        </button>
                                    </div>
                                </div>

                                <!-- Lab Orders Module -->
                                <div class="space-y-3 mb-6 bg-surface p-5 rounded-xl border border-surface-variant shadow-sm">
                                    <h3 class="text-md font-bold text-on-surface flex items-center gap-2">
                                        <span class="material-symbols-outlined text-primary text-[20px]">biotech</span>
                                        Lab Orders
                                    </h3>
                                    <div id="labOrderList" class="space-y-2"></div>
                                    <div class="flex gap-2">
                                        <select id="labTestSelect" class="flex-1 px-3 py-2 bg-surface-container-low border border-surface-variant rounded-lg text-sm focus:outline-none focus:border-primary transition-all">
                                            <option value="">Select a test to order…</option>
                                            <?php foreach($labTests as $lt): ?>
                                                <option value="<?php echo htmlspecialchars($lt); ?>"><?php echo htmlspecialchars($lt); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" onclick="addLabOrder()" class="px-4 py-2 bg-surface-variant text-on-surface rounded-lg font-bold text-sm hover:bg-outline-variant transition-colors flex items-center gap-1 shrink-0">
                                            <span class="material-symbols-outlined text-[16px]">add</span> Order
                                        </button>
                                    </div>
                                    <p class="text-[10px] text-on-surface-variant">Ordered tests are saved when you click Complete Consultation.</p>
                                </div>

                                <!-- Follow-Up & Automation Section -->
                                <div class="space-y-4 bg-primary/5 p-5 rounded-xl border border-primary/20 mb-8 shadow-sm relative overflow-hidden">
                                    <div class="absolute right-0 top-0 opacity-5 pointer-events-none">
                                        <span class="material-symbols-outlined text-[100px]">event_available</span>
                                    </div>
                                    <h3 class="text-md font-bold text-primary flex items-center gap-2 relative z-10">
                                        <span class="material-symbols-outlined">event_available</span> Follow-Up &amp; Automation
                                    </h3>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 relative z-10 mt-3">
                                        <div>
                                            <label class="block text-xs font-semibold text-on-surface mb-1">Schedule Next Appointment</label>
                                            <input type="datetime-local" name="follow_up_date" class="w-full px-4 py-2 bg-surface border border-surface-variant rounded-lg focus:outline-none focus:border-primary transition-all text-sm shadow-sm">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-on-surface mb-1">Check-in Cadence</label>
                                            <select name="cadence" class="w-full px-4 py-2 bg-surface border border-surface-variant rounded-lg focus:outline-none focus:border-primary transition-all text-sm shadow-sm">
                                                <option value="none">No automated check-in</option>
                                                <option value="1-week">Enroll in 1-Week Follow-up Check-in</option>
                                                <option value="30-day">Enroll in 30-Day General Wellness Check-in</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <label class="flex items-center gap-3 cursor-pointer mt-4 w-max relative z-10 group">
                                        <div class="relative">
                                            <input type="checkbox" name="send_notifications" class="sr-only peer" checked>
                                            <div class="w-10 h-6 bg-surface-variant border border-outline-variant peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[3px] after:left-[3px] after:bg-white after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-primary peer-checked:border-primary shadow-inner"></div>
                                        </div>
                                        <span class="text-sm font-semibold text-on-surface group-hover:text-primary transition-colors">Send automated SMS &amp; Email confirmation on complete</span>
                                    </label>
                                </div>

                                <!-- Submit -->
                                <div class="flex justify-end pt-4 mb-8">
                                    <button type="submit" id="completeBtn" class="px-8 py-3 bg-primary text-on-primary rounded-xl font-bold text-md hover:bg-primary/90 transition-all shadow-md flex items-center gap-2 transform active:scale-95">
                                        <span class="material-symbols-outlined">check_circle</span>
                                        Complete Consultation
                                    </button>
                                </div>
                            </form>

                            <!-- History Sidebar Drawer (inside right column relative container) -->
                            <div id="historyDrawer" class="absolute top-0 right-0 h-full w-[340px] bg-surface-bright border-l border-surface-variant shadow-[0_0_40px_rgba(0,0,0,0.1)] transform translate-x-full transition-transform duration-300 z-30 flex flex-col">
                                <div class="p-5 border-b border-surface-variant flex justify-between items-center bg-surface shrink-0 shadow-sm">
                                    <h3 class="font-display font-bold text-on-surface flex items-center gap-2"><span class="material-symbols-outlined text-primary">history</span> Medical History</h3>
                                    <button onclick="document.getElementById('historyDrawer').classList.add('translate-x-full');" class="text-on-surface-variant hover:text-on-surface transition-colors p-1 rounded-full hover:bg-surface-container-high focus:outline-none">
                                        <span class="material-symbols-outlined text-[20px]">close</span>
                                    </button>
                                </div>
                                <div class="flex-1 overflow-y-auto p-5 space-y-6">
                                    <?php if(!empty($patientHistory)): ?>
                                        <div class="bg-surface-container-low border border-surface-variant rounded-xl p-4">
                                            <?php if(!empty($patientHistory['allergies'])): ?>
                                                <div class="text-xs text-on-surface-variant"><strong class="text-on-surface">Allergies:</strong> <?php echo htmlspecialchars($patientHistory['allergies']); ?></div>
                                            <?php endif; ?>
                                            <?php if(!empty($patientHistory['conditions'])): ?>
                                                <div class="text-xs text-on-surface-variant mt-2"><strong class="text-on-surface">Conditions:</strong> <?php echo htmlspecialchars($patientHistory['conditions']); ?></div>
                                            <?php endif; ?>
                                            <?php if(!empty($patientHistory['medications'])): ?>
                                                <div class="text-xs text-on-surface-variant mt-2"><strong class="text-on-surface">Meds:</strong> <?php echo htmlspecialchars($patientHistory['medications']); ?></div>
                                            <?php endif; ?>
                                            <?php if(empty($patientHistory['allergies']) && empty($patientHistory['conditions']) && empty($patientHistory['medications'])): ?>
                                                <div class="text-xs text-on-surface-variant">No medical history recorded.</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if(empty($patientVisits)): ?>
                                        <div class="text-xs text-on-surface-variant">No visits recorded yet.</div>
                                    <?php else: ?>
                                        <?php foreach($patientVisits as $i => $v): ?>
                                            <div class="relative pl-5 border-l-2 border-surface-variant ml-2">
                                                <div class="absolute w-3.5 h-3.5 <?php echo $i === 0 ? 'bg-primary' : 'bg-surface-variant'; ?> border-2 border-surface-bright rounded-full -left-[8.5px] top-0.5"></div>
                                                <p class="text-xs font-bold <?php echo $i === 0 ? 'text-primary' : 'text-on-surface-variant'; ?> mb-1 tracking-wide uppercase"><?php echo htmlspecialchars($v['visit_date']); ?></p>
                                                <h4 class="text-xs font-bold text-on-surface"><?php echo htmlspecialchars($v['doctor_name']); ?></h4>
                                                <p class="text-xs text-on-surface-variant mt-1.5 leading-relaxed whitespace-pre-line"><?php echo htmlspecialchars($v['clinical_notes']); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>

    <!-- Script for Dynamic Interactions -->
    <script>
        function addMedication() {
            const name = document.getElementById('medName').value;
            const dose = document.getElementById('medDosage').value;
            const freq = document.getElementById('medFreq').value;
            if(!name) return;

            const list = document.getElementById('prescriptionList');
            const item = document.createElement('div');
            item.className = "flex justify-between items-center bg-secondary-container/10 border border-secondary-container/30 px-4 py-2.5 rounded-lg text-sm text-on-surface font-medium shadow-sm animate-[fadeIn_0.2s_ease-out]";
            item.innerHTML = `
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary text-[16px]">medication</span>
                    <span>${name} <span class="text-on-surface-variant font-normal">- ${dose} (${freq})</span></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-on-surface-variant hover:text-error transition-colors material-symbols-outlined text-[18px] focus:outline-none">close</button>
                <input type="hidden" name="prescriptions[]" value="${name}|${dose}|${freq}">
            `;
            list.appendChild(item);
            
            document.getElementById('medName').value = '';
            document.getElementById('medDosage').value = '';
            document.getElementById('medFreq').value = '';
            document.getElementById('medName').focus();
        }


        function switchTab(tab) {
            // Generic: works for SOAP, the eye-clinic ocular tab and any specialty-pack tab
            const tabBase = "pb-3 text-base font-bold border-b-[3px] transition-colors flex items-center gap-2 -mb-[2px]";
            document.querySelectorAll('[id^="tab-btn-"]').forEach(b => {
                b.className = tabBase + " border-transparent text-on-surface-variant hover:text-primary";
            });
            document.querySelectorAll('[id^="tab-content-"]').forEach(c => {
                c.classList.add('hidden'); c.classList.remove('block');
            });
            const btn = document.getElementById('tab-btn-' + tab);
            const content = document.getElementById('tab-content-' + tab);
            if (btn) btn.className = tabBase + " border-primary text-primary";
            if (content) { content.classList.remove('hidden'); content.classList.add('block'); }
        }

        function generateSOAPFromOcular() {
            const v = (id) => document.getElementById(id) ? document.getElementById(id).value.trim() : '';
            
            // Subjective
            let subj = [];
            if(v('oc-cc')) subj.push("Chief Complaint: " + v('oc-cc'));
            if(v('oc-mh')) subj.push("Medical History: " + v('oc-mh'));
            if(v('oc-foh')) subj.push("Family Ocular History: " + v('oc-foh'));
            if(v('oc-fmh')) subj.push("Family Medical History: " + v('oc-fmh'));
            
            // Objective
            let obj = [];
            
            // VA
            let va = [];
            if(v('oc-va-aided-od') || v('oc-va-aided-os')) va.push(`Aided OD ${v('oc-va-aided-od')||'-'} OS ${v('oc-va-aided-os')||'-'}`);
            if(v('oc-va-un-od') || v('oc-va-un-os')) va.push(`Unaided OD ${v('oc-va-un-od')||'-'} OS ${v('oc-va-un-os')||'-'}`);
            if(v('oc-ph-od') || v('oc-ph-os')) va.push(`Pin-Hole OD ${v('oc-ph-od')||'-'} OS ${v('oc-ph-os')||'-'}`);
            if(va.length) obj.push("VA: " + va.join(" | "));

            const getRx = (prefix, eye) => {
                let parts = [];
                let sph = v(`oc-${prefix}-sph-${eye}`); if(sph) parts.push(`Sph: ${sph}`);
                let cyl = v(`oc-${prefix}-cyl-${eye}`); if(cyl) parts.push(`Cyl: ${cyl}`);
                let ax = v(`oc-${prefix}-axis-${eye}`); if(ax) parts.push(`Axis: ${ax}`);
                let add = v(`oc-${prefix}-add-${eye}`); if(add) parts.push(`Add: ${add}`);
                return parts.length ? parts.join(", ") : null;
            };

            // Old Rx
            let oldOd = getRx('old', 'od'), oldOs = getRx('old', 'os');
            if(oldOd || oldOs) {
                let oStr = "Old Rx:\n";
                if(oldOd) oStr += `  OD: ${oldOd}\n`;
                if(oldOs) oStr += `  OS: ${oldOs}`;
                obj.push(oStr.trim());
            }

            // Ext
            const getExt = (eye) => {
                let parts = [];
                let s = v(`oc-ext-scl-${eye}`); if(s) parts.push(`Sclera: ${s}`);
                let c = v(`oc-ext-conj-${eye}`); if(c) parts.push(`Conj: ${c}`);
                let p = v(`oc-ext-pup-${eye}`); if(p) parts.push(`Pupil: ${p}`);
                let e = v(`oc-ext-eye-${eye}`); if(e) parts.push(`Eyelid: ${e}`);
                let l = v(`oc-ext-lash-${eye}`); if(l) parts.push(`Lashes: ${l}`);
                let r = v(`oc-ext-corn-${eye}`); if(r) parts.push(`Cornea: ${r}`);
                return parts.join(", ");
            };
            let extOD = getExt('od'), extOS = getExt('os');
            if(extOD || extOS) {
                let eStr = "External Exam:\n";
                if(extOD) eStr += `  OD: ${extOD}\n`;
                if(extOS) eStr += `  OS: ${extOS}`;
                obj.push(eStr);
            }

            // Oph
            const getOph = (eye) => {
                let parts = [];
                let l = v(`oc-oph-lens-${eye}`); if(l) parts.push(`Lens: ${l}`);
                let a = v(`oc-oph-art-${eye}`); if(a) parts.push(`Art: ${a}`);
                let ve = v(`oc-oph-vein-${eye}`); if(ve) parts.push(`Vein: ${ve}`);
                let r = v(`oc-oph-ret-${eye}`); if(r) parts.push(`Ret: ${r}`);
                let cd = v(`oc-oph-cd-${eye}`); if(cd) parts.push(`C/D: ${cd}`);
                let m = v(`oc-oph-mac-${eye}`); if(m) parts.push(`Mac: ${m}`);
                return parts.join(", ");
            };
            let ophOD = getOph('od'), ophOS = getOph('os');
            if(ophOD || ophOS) {
                let oStr = "Ophthalmoscope:\n";
                if(ophOD) oStr += `  OD: ${ophOD}\n`;
                if(ophOS) oStr += `  OS: ${ophOS}`;
                obj.push(oStr);
            }

            // Measurements
            let autoOd = getRx('auto', 'od'), autoOs = getRx('auto', 'os');
            if(autoOd || autoOs) {
                let aStr = "Auto-Correction:\n";
                if(autoOd) aStr += `  OD: ${autoOd}\n`;
                if(autoOs) aStr += `  OS: ${autoOs}`;
                obj.push(aStr.trim());
            }

            let subjOd = getRx('subj', 'od'), subjOs = getRx('subj', 'os');
            if(subjOd || subjOs) {
                let sStr = "Subjective Refraction:\n";
                if(subjOd) sStr += `  OD: ${subjOd}\n`;
                if(subjOs) sStr += `  OS: ${subjOs}`;
                obj.push(sStr.trim());
            }
            if(v('oc-ton-od') || v('oc-ton-os')) obj.push(`NCT: OD ${v('oc-ton-od')||'-'} OS ${v('oc-ton-os')||'-'} at ${v('oc-ton-time')||'-'}`);
            if(v('oc-fun-od') || v('oc-fun-os')) obj.push(`Fundoscopy: OD ${v('oc-fun-od')||'-'} OS ${v('oc-fun-os')||'-'}`);
            if(v('oc-cvf-od') || v('oc-cvf-os')) obj.push(`CVF: OD ${v('oc-cvf-od')||'-'} OS ${v('oc-cvf-os')||'-'}`);
            if(v('oc-slit-od') || v('oc-slit-os')) obj.push(`Slit Lamp: OD ${v('oc-slit-od')||'-'} OS ${v('oc-slit-os')||'-'}`);

            // Fill SOAP
            document.getElementById('soap-subjective').value = subj.join('\n\n');
            document.getElementById('soap-objective').value = obj.join('\n\n');
            
            // Plan & Meds
            let plan = [];
            let medText = v('oc-meds');
            if(medText) plan.push("Medications prescribed:\n" + medText);
            let noteText = v('oc-note');
            if(noteText) plan.push("Plan/Notes:\n" + noteText);
            
            document.getElementById('soap-plan').value = plan.join('\n\n');
            
            // Automatically switch back to SOAP tab to review
            switchTab('soap');

            const soapBtn = document.getElementById('addToSoapBtn');
            if (soapBtn) {
                const orig = soapBtn.innerHTML;
                soapBtn.innerHTML = '<span class="material-symbols-outlined text-[28px]">check_circle</span> Added to SOAP!';
                soapBtn.classList.remove('add-to-soap-btn');
                soapBtn.classList.add('bg-secondary-container', 'text-on-secondary-container');
                setTimeout(() => {
                    soapBtn.innerHTML = orig;
                    soapBtn.classList.add('add-to-soap-btn');
                    soapBtn.classList.remove('bg-secondary-container', 'text-on-secondary-container');
                }, 2500);
            }
            
            // Add a visual indicator
            document.getElementById('soap-subjective').classList.add('ring-2', 'ring-primary', 'transition-all');
            document.getElementById('soap-objective').classList.add('ring-2', 'ring-primary', 'transition-all');
            document.getElementById('soap-plan').classList.add('ring-2', 'ring-primary', 'transition-all');
            
            setTimeout(() => {
                document.getElementById('soap-subjective').classList.remove('ring-2', 'ring-primary');
                document.getElementById('soap-objective').classList.remove('ring-2', 'ring-primary');
                document.getElementById('soap-plan').classList.remove('ring-2', 'ring-primary');
            }, 1000);
        }

        async function handleConsultationSubmit(e, queueId, patientId) {
            e.preventDefault();
            const btn = document.getElementById('completeBtn') || e.submitter;
            const originalHTML = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="material-symbols-outlined animate-spin text-[20px]">sync</span> Saving...`;

            const formData = new FormData(e.target);
            formData.append('action', 'complete');
            formData.append('queue_id', queueId);
            formData.append('patient_id', patientId);

            // Append lab orders as hidden array
            document.querySelectorAll('input[name="lab_orders[]"]').forEach(i => formData.append('lab_orders[]', i.value));

            // Gather all Ocular Examination fields into a JSON string
            let ocularData = {};
            document.querySelectorAll('[id^="oc-"]').forEach(el => {
                if(el.value.trim() !== '') {
                    ocularData[el.id] = el.value.trim();
                }
            });
            formData.append('ocular_data', JSON.stringify(ocularData));

            // Specialty-pack forms (dental exam, GP consultation, ...) and dental chart
            if (typeof collectSpecialtyData === 'function') {
                const sp = collectSpecialtyData();
                formData.append('specialty_forms', JSON.stringify(sp.forms));
                formData.append('dental_chart', JSON.stringify(sp.dental));
            }

            // Convert FormData to plain object for IndexedDB storage
            const payload = {};
            for (let [key, value] of formData.entries()) {
                if (payload[key]) {
                    if (!Array.isArray(payload[key])) payload[key] = [payload[key]];
                    payload[key].push(value);
                } else {
                    payload[key] = value;
                }
            }

            if (!navigator.onLine) {
                // OFFLINE MODE: Save to localForage
                try {
                    let queue = await localforage.getItem('sync_queue') || [];
                    queue.push({
                        endpoint: '../api/doctor_actions.php',
                        data: payload,
                        timestamp: new Date().toISOString()
                    });
                    await localforage.setItem('sync_queue', queue);
                    
                    const toast = document.createElement('div');
                    toast.className = "fixed bottom-8 right-8 bg-error-container border border-error/30 px-5 py-4 rounded-xl shadow-[0_10px_40px_rgba(186,26,26,0.15)] z-50 flex items-center gap-4 transform translate-y-20 opacity-0 transition-all duration-300";
                    toast.innerHTML = `
                        <div class="w-10 h-10 rounded-full bg-error/10 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-error text-2xl">wifi_off</span>
                        </div>
                        <div>
                            <h4 class="font-bold text-sm text-on-error-container">Saved Offline</h4>
                            <p class="text-xs text-on-error-container/80 mt-0.5">Will sync automatically when internet returns.</p>
                        </div>
                    `;
                    document.body.appendChild(toast);
                    setTimeout(() => toast.classList.remove('translate-y-20', 'opacity-0'), 50);
                    
                    // Remove the patient from the queue UI visually
                    const activeRow = document.querySelector('.border-primary\\\\/50');
                    if (activeRow) activeRow.remove();
                    document.getElementById('consultationForm').reset();
                    document.getElementById('completeBtn').disabled = false;
                    document.getElementById('completeBtn').innerHTML = originalHTML;
                    
                    setTimeout(() => window.location.reload(), 1500);
                } catch (err) {
                    alert("Error saving offline data.");
                    btn.disabled = false;
                    btn.innerHTML = originalHTML;
                }
                return;
            }

            // ONLINE MODE: Normal Fetch
            try {
                const res = await fetch('../api/doctor_actions.php', { method: 'POST', body: formData });
                const data = await res.json().catch(() => ({}));

                const toast = document.createElement('div');
                toast.className = "fixed bottom-8 right-8 bg-surface border border-primary/30 px-5 py-4 rounded-xl shadow-[0_10px_40px_rgba(0,108,73,0.15)] z-50 flex items-center gap-4 transform translate-y-20 opacity-0 transition-all duration-300";
                toast.innerHTML = `
                    <div class="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-primary text-2xl">check_circle</span>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-on-surface">Consultation Saved!</h4>
                        <p class="text-xs text-on-surface-variant mt-0.5">Patient record and exams updated.</p>
                    </div>
                `;
                document.body.appendChild(toast);

                const counter = document.getElementById('seenCounter');
                if (counter) counter.textContent = parseInt(counter.textContent) + 1;

                setTimeout(() => toast.classList.remove('translate-y-20', 'opacity-0'), 50);
                setTimeout(() => window.location.reload(), 1500);

            } catch(err) {
                alert("Error saving consultation. Please try again.");
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            }
        }

        // ── SOAP Templates ───────────────────────────────────────────────────
        const SOAP_TEMPLATES = {
            conjunctivitis: {
                subjective: "Patient presents with red, irritated eyes, foreign body sensation, and purulent discharge for 2 days. Reports morning crusting. No significant vision loss.",
                objective:  "VA: 6/6 OD, 6/6 OS. Conjunctiva: Marked hyperemia and purulent discharge bilaterally. Cornea clear. No RAPD.",
                assessment: "Acute Bacterial Conjunctivitis.",
                plan: "1. Ofloxacin 0.3% eyedrops — 1 drop QID for 7 days\n2. Warm compresses and gentle eyelid hygiene\n3. Patient counselled on hygiene (frequent hand washing, avoid sharing towels)\n4. Review in 1 week if no improvement."
            },
            glaucoma: {
                subjective: "Routine follow-up for Primary Open-Angle Glaucoma (POAG). Patient compliant with Timolol eyedrops. No eye pain, halos around lights, or recent visual field changes noted.",
                objective:  "VA: 6/9 OD, 6/9 OS. IOP (NCT): 15 mmHg OD, 16 mmHg OS at 10:00 AM. C/D Ratio: 0.6 OD, 0.65 OS. RNFL appears stable.",
                assessment: "Primary Open-Angle Glaucoma — stable and well-controlled on current medical therapy.",
                plan: "1. Continue Timolol 0.5% eyedrops — 1 drop BID in both eyes\n2. Order updated Central Visual Field test in 6 months\n3. Next routine follow-up in 3 months."
            },
            refractive: {
                subjective: "Patient reports progressive blurring of distance vision over the past 6 months. Difficulty reading road signs at night. Frequent headaches after extended screen time.",
                objective:  "Unaided VA: 6/18 OD, 6/24 OS. Auto-Refraction: OD -1.50 DS / -0.50 DC x 180, OS -1.75 DS / -0.50 DC x 175. Subjective Refraction confirms AR values. Slit lamp exam unremarkable.",
                assessment: "Simple Myopia with minor Myopic Astigmatism bilaterally. Asthenopia due to uncorrected refractive error.",
                plan: "1. Prescribe updated spectacles for distance/full-time wear\n2. Add Anti-Reflective (AR) coating for night driving and screen use\n3. Counsel on 20-20-20 rule for digital eye strain\n4. Review in 1 year or if symptoms return."
            },
            cataract: {
                subjective: "Patient (age 65) complains of gradual, painless vision loss over 1 year. Reports increased glare from oncoming headlights and dulling of colors.",
                objective:  "Best Corrected VA: 6/18 OD, 6/12 OS. Lens: Grade 2 Nuclear Sclerosis OD, Grade 1 OS. Fundus view slightly hazy OD but retina attached and macula flat.",
                assessment: "Visually significant Age-Related Nuclear Cataract, worse in the right eye.",
                plan: "1. Discussed surgical vs conservative management\n2. Patient opts for Phacoemulsification with IOL implantation for OD\n3. Refer for A-scan biometry and surgical booking\n4. Pre-operative blood tests and medical clearance requested."
            },
            dryeye: {
                subjective: "Patient reports persistent burning, gritty sensation, and tearing in both eyes, worse in the evenings. Works 8+ hours a day on a computer.",
                objective:  "VA: 6/6 OU. Slit Lamp: Reduced tear meniscus height. Mild punctate epithelial erosions (PEE) on lower third of cornea. TBUT < 5 seconds bilaterally.",
                assessment: "Evaporative Dry Eye Syndrome / Meibomian Gland Dysfunction (MGD).",
                plan: "1. Preservative-Free Artificial Tears — 1 drop QID and PRN\n2. Warm eyelid compresses for 10 mins nightly, followed by lid massage\n3. Take regular screen breaks (20-20-20 rule)\n4. Follow-up in 4 weeks to assess response."
            }
        };

        function loadTemplate(key) {
            if (!key || !SOAP_TEMPLATES[key]) return;
            const t = SOAP_TEMPLATES[key];
            document.getElementById('soap-subjective').value  = t.subjective || '';
            document.getElementById('soap-objective').value   = t.objective  || '';
            document.getElementById('soap-assessment').value  = t.assessment || '';
            document.getElementById('soap-plan').value        = t.plan       || '';
            document.getElementById('soapTemplate').value = ''; // reset dropdown
        }

        // ── Lab Orders ───────────────────────────────────────────────────────
        function addLabOrder() {
            const sel  = document.getElementById('labTestSelect');
            const test = sel.value.trim();
            if (!test) return;

            const list = document.getElementById('labOrderList');
            const item = document.createElement('div');
            item.className = "flex justify-between items-center bg-tertiary-fixed/20 border border-tertiary-fixed-dim/40 px-4 py-2.5 rounded-lg text-sm text-on-surface font-medium shadow-sm";
            item.innerHTML = `
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-tertiary text-[16px]">biotech</span>
                    <span>${test}</span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-on-surface-variant hover:text-error material-symbols-outlined text-[18px] focus:outline-none transition-colors">close</button>
                <input type="hidden" name="lab_orders[]" value="${test}">
            `;
            list.appendChild(item);
            sel.value = '';
        }

        // ── Live Queue Polling (no full page reload) ─────────────────────────
        const PAGE_ACTIVE_QUEUE_ID = <?php echo $activePatient ? (int)$activePatient['id'] : 'null'; ?>;
        let knownQueueIds = new Set([...document.querySelectorAll('[data-queue-id]')].map(el => el.dataset.queueId));

        function escapeHtml(str) {
            return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        function buildQueueCard(q, hasActivePatient) {
            const initials = escapeHtml((q.first_name || '')[0] || '') + escapeHtml((q.last_name || '')[0] || '');
            const inConsult = q.status === 'in-consultation';
            const borderCls = inConsult ? 'border-primary/50 ring-1 ring-primary/20' : '';
            const pulseDot  = inConsult ? '<span class="absolute top-2 right-2 flex w-2 h-2 rounded-full bg-primary animate-pulse"></span>' : '';

            let actionBtn = '';
            if (q.status === 'waiting' && !hasActivePatient) {
                actionBtn = `<form method="POST" action="../api/doctor_actions.php" class="mt-1">
                    <input type="hidden" name="action" value="start">
                    <input type="hidden" name="queue_id" value="${q.id}">
                    <button type="submit" class="w-full py-1.5 bg-primary text-on-primary rounded font-semibold text-xs hover:bg-primary/90 transition-colors flex items-center justify-center gap-1">
                        <span class="material-symbols-outlined text-[14px]">play_circle</span> Call In
                    </button>
                </form>`;
            } else if (q.status === 'waiting') {
                actionBtn = `<button disabled class="w-full py-1.5 bg-surface-variant text-on-surface-variant opacity-50 rounded font-semibold text-xs flex items-center justify-center gap-1 cursor-not-allowed">Waiting</button>`;
            } else if (inConsult && PAGE_ACTIVE_QUEUE_ID !== q.id) {
                actionBtn = `<button disabled class="w-full py-1.5 bg-secondary-container/50 text-on-secondary-container rounded font-semibold text-xs flex items-center justify-center gap-1 cursor-not-allowed">Active Elsewhere</button>`;
            }

            return `<div data-queue-id="${q.id}" class="bg-surface rounded-lg p-4 border border-surface-variant shadow-sm hover:border-primary/30 transition-colors flex flex-col gap-3 relative ${borderCls}">
                ${pulseDot}
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm shrink-0">${initials.toUpperCase()}</div>
                    <div class="overflow-hidden">
                        <h4 class="text-sm font-bold text-on-surface truncate">${escapeHtml(q.first_name + ' ' + q.last_name)}</h4>
                        <p class="text-xs text-on-surface-variant">Arrived: ${escapeHtml(q.time_in)}</p>
                    </div>
                </div>
                <a href="patients.php?patient_id=${q.patient_id}" class="w-full py-1.5 bg-surface-variant text-on-surface-variant rounded font-semibold text-xs hover:bg-outline-variant transition-colors flex items-center justify-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">folder_shared</span> View Record
                </a>
                ${actionBtn}
            </div>`;
        }

        function renderQueueList(patients, patientsWaiting) {
            const counter = document.getElementById('waitCounter');
            if (counter) counter.textContent = patientsWaiting;

            // During active consultation, only update the wait counter — never touch the form area
            if (PAGE_ACTIVE_QUEUE_ID !== null) return;

            const list = document.getElementById('queueList');
            if (!list) return;

            const hasActivePatient = PAGE_ACTIVE_QUEUE_ID !== null;

            if (!patients.length) {
                list.innerHTML = `<div class="p-6 text-center">
                    <span class="material-symbols-outlined text-3xl text-surface-variant mb-2">check_circle</span>
                    <p class="text-sm text-on-surface-variant font-medium">No one is waiting. Great job!</p>
                </div>`;
                knownQueueIds = new Set();
                return;
            }

            const newIds = new Set(patients.map(p => String(p.id)));
            let html = '';
            patients.forEach(q => {
                html += buildQueueCard(q, hasActivePatient);
            });
            list.innerHTML = html;

            patients.forEach(q => {
                if (!knownQueueIds.has(String(q.id))) {
                    const card = list.querySelector(`[data-queue-id="${q.id}"]`);
                    if (card) {
                        card.classList.add('ring-2', 'ring-primary/40');
                        setTimeout(() => card.classList.remove('ring-2', 'ring-primary/40'), 2500);
                    }
                }
            });
            knownQueueIds = newIds;
        }

        async function refreshDoctorQueue() {
            try {
                const res  = await fetch('../api/doctor_queue.php');
                const data = await res.json();
                if (!data.success) return;
                renderQueueList(data.patients, data.patients_waiting);
            } catch (e) { /* silent */ }
        }

        refreshDoctorQueue();
        setInterval(refreshDoctorQueue, 5000);

        // ── Vitals Trend Chart (Chart.js) ────────────────────────────────────
        <?php if (!empty($vitalsTrend)): ?>
        (function() {
            const trendData = <?php echo json_encode($vitalsTrend); ?>;
            const labels = trendData.map(r => r.label);
            const temps  = trendData.map(r => parseFloat(r.temperature) || null);
            const bpSys  = trendData.map(r => {
                const parts = (r.blood_pressure || '').split('/');
                return parts[0] ? parseInt(parts[0]) : null;
            });
            const weights = trendData.map(r => parseFloat(r.weight) || null);

            const ctx = document.getElementById('vitalsTrendChart');
            if (ctx && typeof Chart !== 'undefined') {
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [
                            { label: 'Temp (°C)', data: temps,   borderColor: '#ba1a1a', backgroundColor: 'rgba(186,26,26,0.08)', tension: 0.4, pointRadius: 4, yAxisID: 'y' },
                            { label: 'BP Systolic', data: bpSys, borderColor: '#006c49', backgroundColor: 'rgba(0,108,73,0.08)', tension: 0.4, pointRadius: 4, yAxisID: 'y1' },
                            { label: 'Weight (kg)', data: weights, borderColor: '#505f76', backgroundColor: 'rgba(80,95,118,0.06)', tension: 0.4, pointRadius: 4, yAxisID: 'y1', borderDash: [4,2] }
                        ]
                    },
                    options: {
                        responsive: true,
                        interaction: { mode: 'index', intersect: false },
                        plugins: { legend: { labels: { font: { size: 10 }, boxWidth: 12 } } },
                        scales: {
                            y:  { position: 'left',  title: { display: true, text: '°C', font: { size: 10 } }, grid: { color: 'rgba(0,0,0,0.04)' } },
                            y1: { position: 'right', title: { display: true, text: 'mmHg / kg', font: { size: 10 } }, grid: { drawOnChartArea: false } }
                        }
                    }
                });
            }
        })();
        <?php endif; ?>
    </script>
</body>
</html>
