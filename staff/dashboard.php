<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// ── Metrics ────────────────────────────────────────────────────────────
// Active queue (waiting + in-consultation, no date filter)
$checkedInToday = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM queues WHERE status IN ('waiting','in-consultation')");
    $checkedInToday = (int)$stmt->fetchColumn();
} catch (\PDOException $e) { $checkedInToday = 0; }

// Pending appointments (today and future)
$pendingAppts = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM appointments WHERE appointment_date >= NOW()");
    $pendingAppts = (int)$stmt->fetchColumn();
} catch (\PDOException $e) { $pendingAppts = 0; }

// Average wait time — all currently waiting patients (live, no date restriction)
$avgWaitMins = 0;
$waitingNow = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*), AVG(TIMESTAMPDIFF(MINUTE, created_at, NOW())) FROM queues WHERE status = 'waiting' AND DATE(created_at) = CURDATE()");
    $row = $stmt->fetch(\PDO::FETCH_NUM);
    $waitingNow  = (int)($row[0] ?? 0);
    $avgWaitMins = (int)round((float)($row[1] ?? 0));
} catch (\PDOException $e) { $waitingNow = 0; $avgWaitMins = 0; }

// Rooms occupied = patients currently in consultation
$roomsOccupied = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM queues WHERE status = 'in-consultation'");
    $roomsOccupied = (int)$stmt->fetchColumn();
} catch (\PDOException $e) { $roomsOccupied = 0; }

// Completed today = visits recorded today
$completedTodayCount = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM visits WHERE DATE(visit_date) = CURDATE()");
    $completedTodayCount = (int)$stmt->fetchColumn();
} catch (\PDOException $e) { $completedTodayCount = 0; }

// Upcoming appointments list for modal
$upcomingAppointments = [];
try {
    $stmt = $conn->query("
        SELECT a.id, DATE_FORMAT(a.appointment_date,'%a %b %d, %Y') as appt_date,
               DATE_FORMAT(a.appointment_date,'%h:%i %p') as appt_time,
               a.appointment_date,
               p.first_name, p.last_name, p.phone,
               u.name as doctor_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN users u ON a.doctor_id = u.id
        WHERE a.appointment_date >= NOW()
        ORDER BY a.appointment_date ASC
        LIMIT 30
    ");
    $upcomingAppointments = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) { $upcomingAppointments = []; }

// Get live queue (Upcoming Appointments equivalent)
$liveQueue = [];
try {
    $stmt = $conn->query("
        SELECT q.id, q.status, q.priority, q.estimated_time, DATE_FORMAT(q.created_at, '%h:%i %p') as time_in, p.first_name, p.last_name, u.name as doctor_name,
               (SELECT id FROM queue_vitals WHERE queue_id = q.id ORDER BY created_at DESC LIMIT 1) as vitals_id
        FROM queues q
        JOIN patients p ON q.patient_id = p.id
        JOIN users u ON q.doctor_id = u.id
        WHERE q.status IN ('waiting', 'in-consultation')
        ORDER BY q.created_at ASC
    ");
    $liveQueue = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $stmt = $conn->query("
        SELECT q.id, q.status, q.estimated_time, DATE_FORMAT(q.created_at, '%h:%i %p') as time_in, p.first_name, p.last_name, u.name as doctor_name,
               NULL as vitals_id
        FROM queues q
        JOIN patients p ON q.patient_id = p.id
        JOIN users u ON q.doctor_id = u.id
        WHERE q.status IN ('waiting', 'in-consultation')
        ORDER BY q.created_at ASC
    ");
    $liveQueue = $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

$stmt = $conn->query("SELECT id, name FROM users WHERE role = 'doctor' AND is_active = 1 AND is_system = 0 AND is_system = 0 ORDER BY name ASC");
$doctors = $stmt->fetchAll(\PDO::FETCH_ASSOC);

$announcements = [];
try {
    $stmt = $conn->query("SELECT title, body FROM announcements WHERE is_active = 1 ORDER BY created_at DESC LIMIT 5");
    $announcements = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $announcements = [];
}

// Completed consultations — TODAY only
$completedVisits = [];
try {
    $stmt = $conn->query("
        SELECT v.id as visit_id, v.clinical_notes,
               DATE_FORMAT(v.visit_date, '%h:%i %p') as visit_time,
               p.id as patient_id, p.first_name, p.last_name, p.phone,
               u.name as doctor_name,
               (SELECT COUNT(*) FROM prescriptions WHERE visit_id = v.id) as rx_count,
               (SELECT COUNT(*)
                  FROM lab_orders lo
                  JOIN queues q2 ON lo.queue_id = q2.id
                 WHERE q2.patient_id = p.id
                   AND DATE(lo.ordered_at) = CURDATE()) as lab_count,
               (SELECT id FROM invoices WHERE visit_id = v.id LIMIT 1) as invoice_id
        FROM visits v
        JOIN patients p ON v.patient_id = p.id
        JOIN users  u ON v.doctor_id = u.id
        WHERE DATE(v.visit_date) = CURDATE()
        ORDER BY v.visit_date DESC
    ");
    $completedVisits = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $completedVisits = [];
}
$completedCount = count($completedVisits);

?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>ClinicFlow Staff Dashboard</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "on-primary-container": "#00422b", "on-error": "#ffffff", "tertiary": "#505f76",
                        "secondary-fixed": "#71f8e4", "surface-container": "#eceef0", "error-container": "#ffdad6",
                        "primary-fixed": "#6ffbbe", "surface-container-high": "#e6e8ea", "outline-variant": "#bbcabf",
                        "surface-variant": "#e0e3e5", "error": "#ba1a1a", "outline": "#6c7a71", "inverse-primary": "#4edea3",
                        "tertiary-fixed": "#d3e4fe", "on-secondary": "#ffffff", "on-surface-variant": "#3c4a42",
                        "on-error-container": "#93000a", "inverse-on-surface": "#eff1f3", "primary": "#006c49",
                        "on-surface": "#191c1e", "inverse-surface": "#2d3133", "tertiary-fixed-dim": "#b7c8e1",
                        "primary-fixed-dim": "#4edea3", "on-background": "#191c1e", "surface-dim": "#d8dadc",
                        "on-secondary-container": "#006f64", "on-secondary-fixed-variant": "#005048",
                        "secondary-container": "#6df5e1", "on-tertiary-fixed-variant": "#38485d",
                        "on-secondary-fixed": "#00201c", "on-primary": "#ffffff", "background": "#f7f9fb",
                        "primary-container": "#10b981", "surface-container-highest": "#e0e3e5",
                        "tertiary-container": "#94a4bd", "surface-tint": "#006c49", "secondary": "#006b5f",
                        "on-tertiary": "#ffffff", "surface-container-lowest": "#ffffff", "surface": "#f7f9fb",
                        "on-primary-fixed-variant": "#005236", "surface-container-low": "#f2f4f6",
                        "secondary-fixed-dim": "#4fdbc8", "on-tertiary-fixed": "#0b1c30",
                        "on-primary-fixed": "#002113", "on-tertiary-container": "#2a3a4f", "surface-bright": "#f7f9fb"
                    },
                    "fontFamily": {
                        "label-sm": ["Inter"], "headline-lg": ["Manrope"], "body-lg": ["Inter"],
                        "headline-md": ["Manrope"], "display-xl": ["Manrope"], "body-md": ["Inter"],
                        "label-md": ["Inter"], "body-sm": ["Inter"]
                    }
                }
            }
        }
    </script>
    <style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .shadow-ambient { box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05), 0 2px 4px -2px rgb(0 0 0 / 0.05); }
    </style>
</head>
<body class="bg-background text-on-surface font-body-md min-h-screen flex antialiased">
    <?php require_once __DIR__ . '/../partials/staff_nav.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col md:ml-[280px] min-h-screen">
        <header class="flex justify-between items-center h-16 px-8 w-full bg-surface border-b border-surface-variant sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <h2 class="font-headline-md font-bold text-primary">ClinicFlow Staff</h2>
            </div>
            <div class="flex items-center gap-4">
                <span class="text-sm font-semibold text-on-surface-variant"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
                <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center text-white text-sm font-bold">
                    S
                </div>
            </div>
        </header>

        <!-- Dashboard Canvas -->
        <main class="flex-1 p-8 overflow-y-auto">
            <div class="max-w-[1440px] mx-auto space-y-8">
                
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div>
                        <h2 class="text-3xl font-display-xl text-on-surface font-bold">Dashboard</h2>
                        <p class="text-on-surface-variant mt-1">Today's clinic overview and essential actions.</p>
                    </div>
                </div>

                <!-- Metrics Grid -->
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                    <!-- Patients Checked-in -->
                    <div class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Checked-in</span>
                            <div class="w-7 h-7 rounded-full bg-secondary-container/30 flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined text-[16px]">how_to_reg</span>
                            </div>
                        </div>
                        <span class="text-3xl font-bold text-on-surface"><?php echo $checkedInToday; ?></span>
                    </div>

                    <!-- Currently Waiting -->
                    <div class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Waiting Now</span>
                            <div class="w-7 h-7 rounded-full bg-tertiary-fixed/50 flex items-center justify-center text-tertiary">
                                <span class="material-symbols-outlined text-[16px]">chair</span>
                            </div>
                        </div>
                        <span class="text-3xl font-bold text-on-surface"><?php echo $waitingNow; ?></span>
                    </div>
                    
                    <div id="pendingApptsCard" onclick="openApptsModal()" class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3 cursor-pointer hover:border-primary/40 hover:shadow-md transition-all group">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Pending Appts</span>
                            <div class="w-7 h-7 rounded-full bg-surface-container-high flex items-center justify-center text-tertiary group-hover:bg-primary/10 group-hover:text-primary transition-colors">
                                <span class="material-symbols-outlined text-[16px]">pending_actions</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-bold text-on-surface"><?php echo $pendingAppts; ?></span>
                            <span class="text-xs text-primary font-semibold opacity-0 group-hover:opacity-100 transition-opacity">View &rsaquo;</span>
                        </div>
                    </div>

                    <!-- Avg Wait Time -->
                    <div class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Avg Wait</span>
                            <div class="w-7 h-7 rounded-full bg-error-container/50 flex items-center justify-center text-error">
                                <span class="material-symbols-outlined text-[16px]">timer</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-1">
                            <span class="text-3xl font-bold text-on-surface"><?php echo $avgWaitMins > 0 ? $avgWaitMins : '—'; ?></span>
                            <?php if($avgWaitMins > 0): ?><span class="text-xs text-on-surface-variant">min</span><?php endif; ?>
                        </div>
                        <p class="text-[10px] text-on-surface-variant -mt-1"><?php echo $waitingNow > 0 ? "Based on {$waitingNow} patient(s) today" : 'No patients waiting today'; ?></p>
                    </div>

                    <div class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Rooms Occupied</span>
                            <div class="w-7 h-7 rounded-full bg-tertiary-fixed flex items-center justify-center text-on-tertiary-fixed">
                                <span class="material-symbols-outlined text-[16px]">meeting_room</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-bold text-on-surface"><?php echo $roomsOccupied; ?></span>
                        </div>
                    </div>

                    <!-- Completed Today card -->
                    <div class="bg-surface rounded-xl p-5 border border-surface-variant shadow-ambient flex flex-col gap-3 relative overflow-hidden">
                        <div class="absolute inset-0 bg-primary/3 pointer-events-none"></div>
                        <div class="flex justify-between items-start relative">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Completed Today</span>
                            <div class="w-7 h-7 rounded-full bg-primary/15 flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined text-[16px]">clinical_notes</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2 relative">
                            <span id="completedTodayCount" class="text-4xl font-bold text-primary"><?php echo $completedTodayCount; ?></span>
                            <span class="text-xs text-on-surface-variant">consultations</span>
                        </div>
                    </div>
                </div>

                <!-- Completed Consultations Overview -->
                <div class="bg-surface rounded-xl border border-surface-variant shadow-ambient overflow-hidden">
                    <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright">
                        <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">clinical_notes</span>
                            Completed Consultations Today
                            <span id="cvBadge" class="bg-primary/10 text-primary px-2.5 py-0.5 rounded-full text-xs font-bold"><?php echo $completedCount; ?></span>
                        </h3>
                        <div class="flex items-center gap-2">
                            <p class="text-xs text-on-surface-variant">Review doctor notes and verify for billing</p>
                            <span id="cvRefreshDot" title="Auto-refreshing" class="w-2 h-2 rounded-full bg-primary animate-pulse"></span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-surface-variant">
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Patient</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Time</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Doctor</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Diagnosis</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Rx</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Labs</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Billing</th>
                                    <th class="p-4 text-sm text-on-surface-variant font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="cvTableBody">
                                <?php if(empty($completedVisits)): ?>
                                <tr id="cvEmptyRow"><td colspan="8" class="p-10 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="material-symbols-outlined text-4xl text-on-surface-variant/40">hourglass_empty</span>
                                        <p class="text-sm text-on-surface-variant">No consultations completed yet today.</p>
                                        <p class="text-xs text-on-surface-variant/60">This panel will update automatically as doctors finish.</p>
                                    </div>
                                </td></tr>
                                <?php else: ?>
                                <?php foreach($completedVisits as $cv): ?>
                                <?php
                                    $diagnosis = '';
                                    if (preg_match('/Diagnosis:\s*(.*?)(?=\nTreatment:|$)/s', $cv['clinical_notes'] ?? '', $m)) {
                                        $diagnosis = trim($m[1]);
                                    }
                                    $diagShort = mb_strlen($diagnosis) > 50 ? mb_substr($diagnosis, 0, 50) . '…' : $diagnosis;
                                ?>
                                <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors" data-visit-id="<?php echo (int)$cv['visit_id']; ?>">
                                    <td class="p-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-xs shrink-0">
                                                <?php echo substr($cv['first_name'], 0, 1) . substr($cv['last_name'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <p class="font-bold text-sm text-on-surface"><?php echo htmlspecialchars($cv['first_name'] . ' ' . $cv['last_name']); ?></p>
                                                <p class="text-xs text-on-surface-variant"><?php echo htmlspecialchars($cv['phone'] ?: 'No phone'); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-4 text-sm text-on-surface-variant"><?php echo $cv['visit_time']; ?></td>
                                    <td class="p-4">
                                        <div class="flex items-center gap-2">
                                            <div class="w-6 h-6 rounded-full bg-primary/20 flex items-center justify-center text-[10px] font-bold text-primary">
                                                <?php echo substr($cv['doctor_name'], 0, 1); ?>
                                            </div>
                                            <span class="text-sm"><?php echo htmlspecialchars($cv['doctor_name']); ?></span>
                                        </div>
                                    </td>
                                    <td class="p-4 text-sm text-on-surface-variant max-w-[200px]">
                                        <span title="<?php echo htmlspecialchars($diagnosis); ?>"><?php echo htmlspecialchars($diagShort ?: '—'); ?></span>
                                    </td>
                                    <td class="p-4">
                                        <?php if((int)$cv['rx_count'] > 0): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded text-xs font-bold bg-secondary-container/30 text-on-secondary-container">
                                                <span class="material-symbols-outlined text-[14px]">medication</span>
                                                <?php echo (int)$cv['rx_count']; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-xs text-on-surface-variant">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4">
                                        <?php if((int)$cv['lab_count'] > 0): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded text-xs font-bold bg-tertiary-fixed/40 text-tertiary">
                                                <span class="material-symbols-outlined text-[14px]">biotech</span>
                                                <?php echo (int)$cv['lab_count']; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-xs text-on-surface-variant">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4">
                                        <?php if(!empty($cv['invoice_id'])): ?>
                                            <span class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-secondary-container/50 text-on-secondary-container">Invoiced</span>
                                        <?php else: ?>
                                            <span class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-error/10 text-error">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4">
                                        <div class="flex gap-2">
                                            <button onclick="openVisitSummary(<?php echo (int)$cv['visit_id']; ?>)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 transition-colors flex items-center gap-1" title="View Full Summary">
                                                <span class="material-symbols-outlined text-[14px]">visibility</span>
                                                Review
                                            </button>
                                            <?php if(empty($cv['invoice_id'])): ?>
                                                <a href="billing.php" onclick="sessionStorage.setItem('autoInvoice', JSON.stringify({patientId:<?php echo (int)$cv['patient_id']; ?>,visitId:<?php echo (int)$cv['visit_id']; ?>}))" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-surface-container-high text-on-surface-variant hover:bg-surface-variant transition-colors flex items-center gap-1" title="Generate Invoice">
                                                    <span class="material-symbols-outlined text-[14px]">receipt_long</span>
                                                    Invoice
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Bento Grid Layout for Main Content -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                    <!-- Live Queue Table (Spans 8 cols) -->
                    <div class="lg:col-span-8 bg-surface rounded-xl border border-surface-variant shadow-ambient flex flex-col overflow-hidden">
                        <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright">
                            <h3 class="text-lg font-bold text-on-surface">Upcoming Appointments</h3>
                            <div class="w-64 max-w-full">
                                <input id="queueSearch" class="w-full px-3 py-2 bg-surface border border-surface-variant rounded-lg text-sm focus:outline-none focus:border-primary-container" placeholder="Search patient..." />
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-surface-container-low border-b border-surface-variant">
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Patient</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Time In</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Doctor</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Wait Time</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Triage</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Status</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Vitals</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($liveQueue)): ?>
                                        <tr><td colspan="8" class="p-4 text-center text-on-surface-variant">No active queue.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($liveQueue as $q): ?>
                                        <?php $priority = $q['priority'] ?? 'routine'; ?>
                                        <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors queue-row">
                                            <td class="p-4 font-medium queue-name"><?php echo htmlspecialchars($q['first_name'] . ' ' . $q['last_name']); ?></td>
                                            <td class="p-4 text-on-surface-variant"><?php echo $q['time_in']; ?></td>
                                            <td class="p-4 flex items-center gap-2">
                                                <div class="w-6 h-6 rounded-full bg-primary/20 flex items-center justify-center text-[10px] font-bold text-primary">
                                                    <?php echo substr($q['doctor_name'], 0, 1); ?>
                                                </div>
                                                <?php echo htmlspecialchars($q['doctor_name']); ?>
                                            </td>
                                            <td class="p-4"><?php echo $q['estimated_time']; ?> mins</td>
                                            <td class="p-4">
                                                <span class="px-2 py-1 rounded text-xs font-bold <?php echo $priority === 'emergency' ? 'bg-error-container/60 text-error' : ($priority === 'urgent' ? 'bg-tertiary-fixed/60 text-tertiary' : 'bg-surface-container-high text-on-surface-variant'); ?>">
                                                    <?php echo htmlspecialchars(ucfirst($priority)); ?>
                                                </span>
                                            </td>
                                            <td class="p-4">
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $q['status'] === 'waiting' ? 'bg-secondary-container/40 text-on-secondary-container' : 'bg-primary-container/40 text-primary'; ?>">
                                                    <?php echo ucfirst($q['status']); ?>
                                                </span>
                                            </td>
                                            <td class="p-4">
                                                <?php if(!empty($q['vitals_id'])): ?>
                                                    <span class="px-3 py-1.5 rounded text-xs font-semibold bg-primary-container/40 text-primary">Recorded</span>
                                                <?php else: ?>
                                                    <button type="button" data-queue-id="<?php echo (int)$q['id']; ?>" onclick="openVitalsModal(<?php echo (int)$q['id']; ?>)" class="vitals-record-btn px-3 py-1.5 rounded text-xs font-semibold bg-surface-container-high text-on-surface hover:bg-surface-variant transition-colors">
                                                        Record
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4">
                                                <div class="flex flex-wrap gap-2">
                                                    <form method="POST" action="../api/staff_queue.php" class="flex gap-2 items-center">
                                                        <input type="hidden" name="action" value="set_priority" />
                                                        <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                                        <select name="priority" class="px-2 py-1 border border-surface-variant rounded text-xs bg-surface">
                                                            <option value="routine" <?php echo $priority === 'routine' ? 'selected' : ''; ?>>Routine</option>
                                                            <option value="urgent" <?php echo $priority === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                                            <option value="emergency" <?php echo $priority === 'emergency' ? 'selected' : ''; ?>>Emergency</option>
                                                        </select>
                                                        <button class="px-2 py-1 border border-surface-variant rounded text-xs" type="submit">Set</button>
                                                    </form>
                                                    <form method="POST" action="../api/staff_queue.php" onsubmit="return confirm('Mark completed?');">
                                                        <input type="hidden" name="action" value="force_complete" />
                                                        <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                                        <button class="px-2 py-1 border border-primary-container text-primary rounded text-xs" type="submit">Done</button>
                                                    </form>
                                                    <form method="POST" action="../api/staff_queue.php" onsubmit="return confirm('Remove from queue?');">
                                                        <input type="hidden" name="action" value="delete" />
                                                        <input type="hidden" name="queue_id" value="<?php echo (int)$q['id']; ?>" />
                                                        <button class="px-2 py-1 border border-red-300 text-red-700 rounded text-xs" type="submit">Remove</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Right Column (Spans 4 cols) -->
                    <div class="lg:col-span-4 flex flex-col gap-4">
                        <!-- Staff Announcements -->
                        <div class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex flex-col gap-4">
                            <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary">campaign</span>
                                Announcements
                            </h3>
                            <div class="space-y-3">
                                <?php if(!empty($announcements)): ?>
                                    <?php foreach($announcements as $i => $a): ?>
                                        <div class="p-3 <?php echo $i === 0 ? 'bg-tertiary-fixed/30 border-tertiary-fixed-dim border-l-tertiary' : 'bg-surface-container-low border-surface-variant'; ?> rounded-lg border border-l-4">
                                            <h4 class="text-sm font-bold text-on-surface"><?php echo htmlspecialchars($a['title']); ?></h4>
                                            <p class="text-xs text-on-surface-variant mt-1"><?php echo htmlspecialchars($a['body']); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="p-3 bg-tertiary-fixed/30 rounded-lg border border-tertiary-fixed-dim border-l-4 border-l-tertiary">
                                        <h4 class="text-sm font-bold text-on-surface">New Protocol for Lab Work</h4>
                                        <p class="text-xs text-on-surface-variant mt-1">Starting Monday, all urgent labs must be flagged in the PRM before sample collection.</p>
                                    </div>
                                    <div class="p-3 bg-surface-container-low rounded-lg border border-surface-variant">
                                        <h4 class="text-sm font-bold text-on-surface">Team Lunch</h4>
                                        <p class="text-xs text-on-surface-variant mt-1">Catered lunch in the breakroom today at 1 PM to celebrate Dr. Allen's anniversary.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Internal Messaging Preview -->
                        <div class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex-1 flex flex-col">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                                    <span class="material-symbols-outlined text-primary">forum</span>
                                    Recent Chat
                                </h3>
                                <span class="material-symbols-outlined text-on-surface-variant text-[20px] cursor-pointer hover:text-primary">open_in_new</span>
                            </div>
                            <div class="mb-3">
                                <label class="block text-[10px] font-bold uppercase tracking-wide text-on-surface-variant mb-1">Send To Doctor</label>
                                <select id="chatDoctor" class="w-full px-3 py-2 bg-surface border border-surface-variant rounded-lg text-sm focus:outline-none focus:border-primary-container">
                                    <option value="">Select a doctor...</option>
                                    <?php foreach($doctors as $d): ?>
                                        <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="chatList" class="flex flex-col gap-3 flex-1 overflow-y-auto border border-surface-variant rounded-lg p-3 bg-surface-container-low/20">
                                <div class="text-xs text-on-surface-variant" id="chatStatus">Select a doctor to load messages.</div>
                            </div>

                            <form id="chatForm" class="mt-4 relative" onsubmit="return false;">
                                <input id="chatInput" class="w-full pl-4 pr-10 py-2 bg-surface border border-surface-variant rounded-full text-sm focus:outline-none focus:border-primary-container focus:ring-1 focus:ring-primary-container transition-all" placeholder="Type a message..." type="text"/>
                                <button id="chatSend" type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-primary hover:text-primary-container">
                                    <span class="material-symbols-outlined text-[20px]">send</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <div id="vitalsModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
        <div class="bg-surface rounded-xl shadow-2xl p-6 max-w-md w-full border border-surface-variant">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold text-on-surface">Record Vitals</h3>
                <button type="button" onclick="closeVitalsModal()" class="text-on-surface-variant hover:text-on-surface">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <form id="vitalsForm" class="space-y-3">
                <input type="hidden" name="queue_id" id="vitalsQueueId" value="">
                <div>
                    <label class="block text-xs font-semibold text-on-surface mb-1">Blood Pressure</label>
                    <input name="blood_pressure" placeholder="120/80" class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-on-surface mb-1">Temperature (°C)</label>
                    <input name="temperature" placeholder="36.8" class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-on-surface mb-1">Weight (kg)</label>
                    <input name="weight" placeholder="70" class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-on-surface mb-1">Pulse (bpm)</label>
                    <input name="pulse" placeholder="72" class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary" />
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeVitalsModal()" class="px-4 py-2 rounded border border-outline-variant text-on-surface hover:bg-surface-container-high">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded bg-primary text-on-primary font-semibold">Save</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currentVitalsQueueId = null;
        let currentChatDoctorId = null;

        function openVitalsModal(queueId) {
            currentVitalsQueueId = queueId;
            document.getElementById('vitalsQueueId').value = queueId;
            document.getElementById('vitalsModal').classList.remove('hidden');
            document.getElementById('vitalsModal').classList.add('flex');
        }

        function closeVitalsModal() {
            document.getElementById('vitalsModal').classList.add('hidden');
            document.getElementById('vitalsModal').classList.remove('flex');
            document.getElementById('vitalsForm').reset();
            currentVitalsQueueId = null;
        }

        document.getElementById('vitalsForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            try {
                const res = await fetch('../api/record_vitals.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                if (currentVitalsQueueId) {
                    const btn = document.querySelector(`button.vitals-record-btn[data-queue-id="${currentVitalsQueueId}"]`);
                    if (btn) {
                        const badge = document.createElement('span');
                        badge.className = 'px-3 py-1.5 rounded text-xs font-semibold bg-primary-container/40 text-primary';
                        badge.textContent = 'Recorded';
                        btn.replaceWith(badge);
                    }
                }
                closeVitalsModal();
                alert('Vitals saved.');
            } catch (err) {
                alert('Failed to save vitals.');
            }
        });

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
                empty.className = 'text-xs text-on-surface-variant';
                empty.textContent = 'No messages yet. Say hello.';
                list.appendChild(empty);
                return;
            }

            messages.forEach(m => {
                const mine = String(m.sender_id) === String(meId);
                const row = document.createElement('div');
                row.className = mine ? 'flex gap-2 flex-row-reverse' : 'flex gap-2';
                row.innerHTML = `
                    <div class="w-8 h-8 rounded-full ${mine ? 'bg-primary text-on-primary' : 'bg-surface-variant text-on-surface-variant'} flex-shrink-0 flex items-center justify-center text-xs font-bold">${mine ? 'Me' : 'Dr'}</div>
                    <div class="${mine ? 'bg-secondary-container/20 border-secondary-container' : 'bg-surface-container-low border-surface-variant'} p-3 rounded-lg ${mine ? 'rounded-tr-none' : 'rounded-tl-none'} border">
                        <p class="text-sm text-on-surface">${escapeHtml(m.body || '')}</p>
                        <span class="text-[10px] text-on-surface-variant block mt-1 ${mine ? 'text-right' : ''}">${escapeHtml(m.created_at || '')}</span>
                    </div>
                `;
                list.appendChild(row);
            });

            list.scrollTop = list.scrollHeight;
        }

        async function loadChat(doctorId) {
            const status = document.getElementById('chatStatus');
            const list = document.getElementById('chatList');
            if (status) status.textContent = 'Loading...';
            if (list && status) {
                list.innerHTML = '';
                list.appendChild(status);
            }

            try {
                const res = await fetch(`../api/chat_messages.php?doctor_id=${encodeURIComponent(doctorId)}`);
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                renderChat(data.messages, data.me);
            } catch (e) {
                if (status) status.textContent = 'Failed to load messages.';
            }
        }

        document.getElementById('chatDoctor').addEventListener('change', (e) => {
            const id = e.target.value;
            currentChatDoctorId = id || null;
            if (currentChatDoctorId) {
                loadChat(currentChatDoctorId);
            }
        });

        document.getElementById('chatForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!currentChatDoctorId) return;
            const input = document.getElementById('chatInput');
            const body = (input.value || '').trim();
            if (!body) return;

            try {
                const fd = new FormData();
                fd.append('recipient_id', currentChatDoctorId);
                fd.append('body', body);
                const res = await fetch('../api/chat_send.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                input.value = '';
                await loadChat(currentChatDoctorId);
            } catch (err) {
                alert('Failed to send message.');
            }
        });

        const queueSearch = document.getElementById('queueSearch');
        if (queueSearch) {
            queueSearch.addEventListener('input', (e) => {
                const v = (e.target.value || '').toLowerCase();
                document.querySelectorAll('.queue-row').forEach(r => {
                    const name = (r.querySelector('.queue-name')?.textContent || '').toLowerCase();
                    r.style.display = name.includes(v) ? 'table-row' : 'none';
                });
            });
        }

        // ── Auto-refresh Completed Consultations every 30s ─────────────────
        function buildCvRow(cv) {
            const diagShort = cv.diagnosis_short || '—';
            const diagFull  = cv.diagnosis || '';
            const rxBadge   = parseInt(cv.rx_count) > 0
                ? `<span class="inline-flex items-center gap-1 px-2 py-1 rounded text-xs font-bold bg-secondary-container/30 text-on-secondary-container"><span class="material-symbols-outlined text-[14px]">medication</span>${cv.rx_count}</span>`
                : '<span class="text-xs text-on-surface-variant">—</span>';
            const labBadge  = parseInt(cv.lab_count) > 0
                ? `<span class="inline-flex items-center gap-1 px-2 py-1 rounded text-xs font-bold bg-tertiary-fixed/40 text-tertiary"><span class="material-symbols-outlined text-[14px]">biotech</span>${cv.lab_count}</span>`
                : '<span class="text-xs text-on-surface-variant">—</span>';
            const billingBadge = cv.invoice_id
                ? '<span class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-secondary-container/50 text-on-secondary-container">Invoiced</span>'
                : '<span class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-error/10 text-error">Pending</span>';
            const invoiceBtn = !cv.invoice_id
                ? `<a href="billing.php" onclick="sessionStorage.setItem('autoInvoice', JSON.stringify({patientId:${cv.patient_id},visitId:${cv.visit_id}}))" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-surface-container-high text-on-surface-variant hover:bg-surface-variant transition-colors flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">receipt_long</span>Invoice</a>` : '';
            const initials = (escapeHtml((cv.first_name||'')[0]||'') + escapeHtml((cv.last_name||'')[0]||'')).toUpperCase();
            return `<tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors" data-visit-id="${cv.visit_id}">
                <td class="p-4"><div class="flex items-center gap-3"><div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-xs shrink-0">${initials}</div><div><p class="font-bold text-sm text-on-surface">${escapeHtml(cv.first_name+' '+cv.last_name)}</p><p class="text-xs text-on-surface-variant">${escapeHtml(cv.phone||'No phone')}</p></div></div></td>
                <td class="p-4 text-sm text-on-surface-variant">${escapeHtml(cv.visit_time)}</td>
                <td class="p-4"><div class="flex items-center gap-2"><div class="w-6 h-6 rounded-full bg-primary/20 flex items-center justify-center text-[10px] font-bold text-primary">${escapeHtml((cv.doctor_name||'')[0]||'')}</div><span class="text-sm">${escapeHtml(cv.doctor_name)}</span></div></td>
                <td class="p-4 text-sm text-on-surface-variant max-w-[200px]"><span title="${escapeHtml(diagFull)}">${escapeHtml(diagShort)}</span></td>
                <td class="p-4">${rxBadge}</td>
                <td class="p-4">${labBadge}</td>
                <td class="p-4">${billingBadge}</td>
                <td class="p-4"><div class="flex gap-2"><button onclick="openVisitSummary(${cv.visit_id})" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 transition-colors flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">visibility</span>Review</button>${invoiceBtn}</div></td>
            </tr>`;
        }

        async function refreshCompletedVisits() {
            try {
                const res  = await fetch('../api/completed_visits.php');
                const data = await res.json();
                if (!data.success) return;

                const tbody = document.getElementById('cvTableBody');
                const badge = document.getElementById('cvBadge');
                const counter = document.getElementById('completedTodayCount');
                if (!tbody) return;

                // Update badges
                if (badge)   badge.textContent   = data.count;
                if (counter) counter.textContent = data.count;

                // Find existing visit IDs
                const existing = new Set([...tbody.querySelectorAll('tr[data-visit-id]')].map(r => r.dataset.visitId));

                // Remove empty-state row if visits exist
                if (data.visits.length > 0) {
                    const emptyRow = document.getElementById('cvEmptyRow');
                    if (emptyRow) emptyRow.remove();
                }

                // Prepend new rows (new visits not yet in table)
                data.visits.forEach(cv => {
                    if (!existing.has(String(cv.visit_id))) {
                        tbody.insertAdjacentHTML('afterbegin', buildCvRow(cv));
                        // Flash highlight new row
                        const newRow = tbody.querySelector(`tr[data-visit-id="${cv.visit_id}"]`);
                        if (newRow) {
                            newRow.classList.add('bg-primary/5');
                            setTimeout(() => newRow.classList.remove('bg-primary/5'), 2000);
                        }
                    }
                });
            } catch (e) { /* silent fail */ }
        }

        // Poll every 30 seconds
        setInterval(refreshCompletedVisits, 30000);

        // ── Visit Summary Modal ──────────────────────────────────────────────
        function openVisitSummary(visitId) {
            const modal = document.getElementById('visitSummaryModal');
            const content = document.getElementById('visitSummaryContent');
            const body = document.getElementById('visitSummaryBody');

            body.innerHTML = `<div class="flex flex-col items-center justify-center py-20">
                <span class="material-symbols-outlined animate-spin text-primary text-4xl">sync</span>
                <p class="text-sm text-on-surface-variant mt-4">Loading consultation summary…</p>
            </div>`;

            modal.classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => content.classList.remove('translate-x-full'), 10);

            fetch(`../api/visit_summary.php?visit_id=${visitId}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message);
                    renderVisitSummary(data, visitId);
                })
                .catch(err => {
                    body.innerHTML = `<div class="text-error text-center py-10">${escapeHtml(err.message || 'Failed to load summary')}</div>`;
                });
        }

        function closeVisitSummary() {
            const content = document.getElementById('visitSummaryContent');
            content.classList.add('translate-x-full');
            setTimeout(() => {
                document.getElementById('visitSummaryModal').classList.add('opacity-0', 'pointer-events-none');
            }, 300);
        }

        function renderVisitSummary(data, visitId) {
            const v = data.visit;
            const soap = data.soap;
            const rx = data.prescriptions || [];
            const labs = data.lab_orders || [];
            const vitals = data.vitals;
            const body = document.getElementById('visitSummaryBody');

            let html = '';

            // Patient Header
            html += `
                <div class="bg-primary/5 border border-primary/10 rounded-xl p-5 mb-6">
                    <div class="flex items-center gap-4">
                        <div class="w-14 h-14 rounded-full bg-primary/10 border-2 border-primary/20 flex items-center justify-center text-primary font-bold text-lg shrink-0">
                            ${escapeHtml((v.first_name||'')[0] || '')}${escapeHtml((v.last_name||'')[0] || '')}
                        </div>
                        <div class="flex-1">
                            <h3 class="text-lg font-bold text-on-surface">${escapeHtml(v.first_name + ' ' + v.last_name)}</h3>
                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-on-surface-variant mt-1">
                                ${v.phone ? `<span class="flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">call</span> ${escapeHtml(v.phone)}</span>` : ''}
                                ${v.email ? `<span class="flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">mail</span> ${escapeHtml(v.email)}</span>` : ''}
                                ${v.dob ? `<span class="flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">cake</span> ${escapeHtml(v.dob)}</span>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="flex gap-4 mt-4 pt-3 border-t border-primary/10 text-xs text-on-surface-variant">
                        <span class="flex items-center gap-1"><span class="material-symbols-outlined text-[14px] text-primary">stethoscope</span> <strong class="text-on-surface">${escapeHtml(v.doctor_name)}</strong></span>
                        <span class="flex items-center gap-1"><span class="material-symbols-outlined text-[14px] text-primary">schedule</span> ${escapeHtml(v.visit_time)} — ${escapeHtml(v.visit_date_fmt)}</span>
                    </div>
                </div>`;

            // Vitals
            if (vitals) {
                html += `
                <div class="mb-6">
                    <h4 class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3 flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[16px]">monitor_heart</span> Vitals Recorded
                    </h4>
                    <div class="grid grid-cols-4 gap-3">
                        <div class="bg-surface-container-low border border-surface-variant rounded-lg p-3 text-center">
                            <p class="text-[9px] text-on-surface-variant uppercase font-bold tracking-wider">BP</p>
                            <p class="text-sm font-bold text-on-surface mt-1">${escapeHtml(vitals.blood_pressure || '--')}</p>
                        </div>
                        <div class="bg-surface-container-low border border-surface-variant rounded-lg p-3 text-center">
                            <p class="text-[9px] text-on-surface-variant uppercase font-bold tracking-wider">Temp</p>
                            <p class="text-sm font-bold text-on-surface mt-1">${escapeHtml(vitals.temperature || '--')} °C</p>
                        </div>
                        <div class="bg-surface-container-low border border-surface-variant rounded-lg p-3 text-center">
                            <p class="text-[9px] text-on-surface-variant uppercase font-bold tracking-wider">Weight</p>
                            <p class="text-sm font-bold text-on-surface mt-1">${escapeHtml(vitals.weight || '--')} kg</p>
                        </div>
                        <div class="bg-surface-container-low border border-surface-variant rounded-lg p-3 text-center">
                            <p class="text-[9px] text-on-surface-variant uppercase font-bold tracking-wider">Pulse</p>
                            <p class="text-sm font-bold text-on-surface mt-1">${escapeHtml(vitals.pulse || '--')} bpm</p>
                        </div>
                    </div>
                </div>`;
            }

            // SOAP Notes
            html += `
            <div class="mb-6">
                <h4 class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-[16px]">edit_document</span> Clinical Notes (SOAP)
                </h4>
                <div class="space-y-3">`;

            if (soap.subjective) {
                html += `
                    <div class="bg-surface-container-low border border-surface-variant rounded-lg p-4">
                        <p class="text-[10px] text-on-surface-variant uppercase font-bold tracking-wider mb-1">Subjective (Chief Complaint)</p>
                        <p class="text-sm text-on-surface whitespace-pre-line">${escapeHtml(soap.subjective)}</p>
                    </div>`;
            }
            if (soap.objective) {
                html += `
                    <div class="bg-surface-container-low border border-surface-variant rounded-lg p-4">
                        <p class="text-[10px] text-on-surface-variant uppercase font-bold tracking-wider mb-1">Objective (Findings)</p>
                        <p class="text-sm text-on-surface whitespace-pre-line">${escapeHtml(soap.objective)}</p>
                    </div>`;
            }
            if (soap.assessment) {
                html += `
                    <div class="bg-secondary-container/10 border border-secondary-container/30 rounded-lg p-4">
                        <p class="text-[10px] text-on-secondary-container uppercase font-bold tracking-wider mb-1">Assessment (Diagnosis)</p>
                        <p class="text-sm text-on-surface font-medium whitespace-pre-line">${escapeHtml(soap.assessment)}</p>
                    </div>`;
            }
            if (soap.plan) {
                html += `
                    <div class="bg-primary/5 border border-primary/10 rounded-lg p-4">
                        <p class="text-[10px] text-primary uppercase font-bold tracking-wider mb-1">Plan (Treatment)</p>
                        <p class="text-sm text-on-surface whitespace-pre-line">${escapeHtml(soap.plan)}</p>
                    </div>`;
            }
            if (!soap.subjective && !soap.objective && !soap.assessment && !soap.plan) {
                html += `<p class="text-xs text-on-surface-variant italic">No clinical notes recorded.</p>`;
            }

            html += `</div></div>`;

            // ── Ocular Examination ───────────────────────────────────────────
            const oc = data.ocular_data;
            if (oc && Object.keys(oc).length > 0) {
                const ocVal = (key) => oc[key] ? escapeHtml(oc[key]) : null;
                let ocHtml = '';

                // Helper: build a small badge
                const field = (label, val) => val ? `<div class="bg-surface-container-low border border-surface-variant rounded-lg p-3"><p class="text-[9px] text-on-surface-variant uppercase font-bold tracking-wider mb-0.5">${label}</p><p class="text-sm font-semibold text-on-surface">${val}</p></div>` : '';

                // 1. Case History
                const cc  = ocVal('oc-cc'),  mh  = ocVal('oc-mh');
                const foh = ocVal('oc-foh'), fmh = ocVal('oc-fmh');
                if (cc || mh || foh || fmh) {
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">history_edu</span> Case History</p><div class="grid grid-cols-2 gap-2">${field('Chief Complaint',cc)}${field('Medical History',mh)}${field('Family Ocular History',foh)}${field('Family Medical History',fmh)}</div></div>`;
                }

                // 2. Visual Acuity
                const vaAodV=ocVal('oc-va-aided-od'), vaAosV=ocVal('oc-va-aided-os');
                const vaUodV=ocVal('oc-va-un-od'),   vaUosV=ocVal('oc-va-un-os');
                const phOdV =ocVal('oc-ph-od'),       phOsV =ocVal('oc-ph-os');
                if (vaAodV||vaAosV||vaUodV||vaUosV||phOdV||phOsV) {
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">visibility</span> Visual Acuity</p><table class="w-full text-xs border-collapse"><thead><tr><th class="text-left p-1.5 bg-surface-container-low font-bold text-on-surface-variant">Measure</th><th class="text-center p-1.5 bg-surface-container-low font-bold text-on-surface-variant">OD (Right)</th><th class="text-center p-1.5 bg-surface-container-low font-bold text-on-surface-variant">OS (Left)</th></tr></thead><tbody>${vaAodV||vaAosV?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">VA (Aided)</td><td class="p-1.5 text-center">${vaAodV||'—'}</td><td class="p-1.5 text-center">${vaAosV||'—'}</td></tr>`:''}${vaUodV||vaUosV?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">VA (Unaided)</td><td class="p-1.5 text-center">${vaUodV||'—'}</td><td class="p-1.5 text-center">${vaUosV||'—'}</td></tr>`:''}${phOdV||phOsV?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">Pin-Hole</td><td class="p-1.5 text-center">${phOdV||'—'}</td><td class="p-1.5 text-center">${phOsV||'—'}</td></tr>`:''}</tbody></table></div>`;
                }

                // 3. Clinical Measurements
                const tonOd=ocVal('oc-ton-od'), tonOs=ocVal('oc-ton-os'), tonTime=ocVal('oc-ton-time');
                const funOd=ocVal('oc-fun-od'), funOs=ocVal('oc-fun-os');
                const cvfOd=ocVal('oc-cvf-od'), cvfOs=ocVal('oc-cvf-os');
                const slitOd=ocVal('oc-slit-od'), slitOs=ocVal('oc-slit-os');
                if (tonOd||tonOs||funOd||funOs||cvfOd||cvfOs||slitOd||slitOs) {
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">biotech</span> Clinical Measurements</p><table class="w-full text-xs border-collapse"><thead><tr><th class="text-left p-1.5 bg-surface-container-low font-bold text-on-surface-variant">Test</th><th class="text-center p-1.5 bg-surface-container-low font-bold text-on-surface-variant">OD</th><th class="text-center p-1.5 bg-surface-container-low font-bold text-on-surface-variant">OS</th><th class="text-left p-1.5 bg-surface-container-low font-bold text-on-surface-variant">Note</th></tr></thead><tbody>${tonOd||tonOs?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">Tonometry (NCT)</td><td class="p-1.5 text-center">${tonOd||'—'}</td><td class="p-1.5 text-center">${tonOs||'—'}</td><td class="p-1.5 text-on-surface-variant">${tonTime?'@ '+tonTime:''}</td></tr>`:''}${funOd||funOs?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">Fundoscopy</td><td class="p-1.5 text-center">${funOd||'—'}</td><td class="p-1.5 text-center">${funOs||'—'}</td><td></td></tr>`:''}${cvfOd||cvfOs?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">Central Visual Field</td><td class="p-1.5 text-center">${cvfOd||'—'}</td><td class="p-1.5 text-center">${cvfOs||'—'}</td><td></td></tr>`:''}${slitOd||slitOs?`<tr class="border-t border-surface-variant"><td class="p-1.5 font-semibold">Slit Lamp</td><td class="p-1.5 text-center">${slitOd||'—'}</td><td class="p-1.5 text-center">${slitOs||'—'}</td><td></td></tr>`:''}</tbody></table></div>`;
                }

                // 4. External Examination
                const extFields = ['scl','conj','pup','eye','lash','corn'];
                const extLabels = ['Sclera','Conjunct','Pupil','Eyelid','Lashes','Cornea'];
                const extODrow = extFields.map(f => ocVal('oc-ext-'+f+'-od')||'');
                const extOSrow = extFields.map(f => ocVal('oc-ext-'+f+'-os')||'');
                if (extODrow.some(Boolean) || extOSrow.some(Boolean)) {
                    const heads = extLabels.map(l => `<th class="text-center p-1 bg-surface-container-low font-bold text-on-surface-variant">${l}</th>`).join('');
                    const odCells = extODrow.map(v => `<td class="p-1 text-center">${v||'—'}</td>`).join('');
                    const osCells = extOSrow.map(v => `<td class="p-1 text-center">${v||'—'}</td>`).join('');
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">search</span> External Examination</p><div class="overflow-x-auto"><table class="w-full text-xs border-collapse min-w-[420px]"><thead><tr><th class="text-left p-1 bg-surface-container-low font-bold text-on-surface-variant">Eye</th>${heads}</tr></thead><tbody><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-primary">OD</td>${odCells}</tr><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-secondary">OS</td>${osCells}</tr></tbody></table></div></div>`;
                }

                // 5. Ophthalmoscope
                const ophFields = ['lens','art','vein','ret','cd','mac'];
                const ophLabels = ['Lens','Arteries','Veins','Retina','C/D','Macular'];
                const ophODrow = ophFields.map(f => ocVal('oc-oph-'+f+'-od')||'');
                const ophOSrow = ophFields.map(f => ocVal('oc-oph-'+f+'-os')||'');
                if (ophODrow.some(Boolean) || ophOSrow.some(Boolean)) {
                    const heads = ophLabels.map(l => `<th class="text-center p-1 bg-surface-container-low font-bold text-on-surface-variant">${l}</th>`).join('');
                    const odCells = ophODrow.map(v => `<td class="p-1 text-center">${v||'—'}</td>`).join('');
                    const osCells = ophOSrow.map(v => `<td class="p-1 text-center">${v||'—'}</td>`).join('');
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">ophthalmology</span> Ophthalmoscope</p><div class="overflow-x-auto"><table class="w-full text-xs border-collapse min-w-[420px]"><thead><tr><th class="text-left p-1 bg-surface-container-low font-bold text-on-surface-variant">Eye</th>${heads}</tr></thead><tbody><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-primary">OD</td>${odCells}</tr><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-secondary">OS</td>${osCells}</tr></tbody></table></div></div>`;
                }

                // 6. Refraction
                const rxGroups = [
                    { key:'old',  label:'Old Prescription' },
                    { key:'auto', label:'Auto-Correction' },
                    { key:'subj', label:'Subjective Refraction' }
                ];
                const rxFields = ['sph','cyl','axis','add'];
                let rxHtml = '';
                rxGroups.forEach(g => {
                    const odR = rxFields.map(f => ocVal('oc-'+g.key+'-'+f+'-od')||'');
                    const osR = rxFields.map(f => ocVal('oc-'+g.key+'-'+f+'-os')||'');
                    if (odR.some(Boolean)||osR.some(Boolean)) {
                        rxHtml += `<div><p class="text-[9px] font-bold uppercase tracking-wider text-on-surface-variant mb-1 text-center">${g.label}</p><table class="w-full text-xs border-collapse"><thead><tr><th class="p-1 bg-surface-container-low"></th>${rxFields.map(f=>`<th class="text-center p-1 bg-surface-container-low font-bold text-on-surface-variant uppercase">${f}</th>`).join('')}</tr></thead><tbody><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-primary">OD</td>${odR.map(v=>`<td class="p-1 text-center">${v||'—'}</td>`).join('')}</tr><tr class="border-t border-surface-variant"><td class="p-1 font-bold text-secondary">OS</td>${osR.map(v=>`<td class="p-1 text-center">${v||'—'}</td>`).join('')}</tr></tbody></table></div>`;
                    }
                });
                if (rxHtml) {
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">eyeglasses</span> Refraction &amp; Prescription</p><div class="grid grid-cols-1 gap-3">${rxHtml}</div></div>`;
                }

                // 7. Assessment & Notes from ocular form
                const ocMeds = ocVal('oc-meds'), ocNote = ocVal('oc-note');
                if (ocMeds || ocNote) {
                    ocHtml += `<div class="mb-4"><p class="text-[10px] font-bold uppercase tracking-wider text-primary mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">note_alt</span> Ocular Assessment &amp; Notes</p><div class="space-y-2">${ocMeds?field('Medications',ocMeds):''}${ocNote?field('Plan / Note',ocNote):''}</div></div>`;
                }

                if (ocHtml) {
                    html += `
                    <div class="mb-6 border border-primary/15 rounded-xl overflow-hidden">
                        <div class="bg-primary/5 border-b border-primary/15 px-5 py-3 flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary text-[18px]">visibility</span>
                            <h4 class="text-xs font-bold text-primary uppercase tracking-wider">Ocular Examination Results</h4>
                        </div>
                        <div class="p-4 space-y-1">${ocHtml}</div>
                    </div>`;
                }
            }

            // Prescriptions
            if (rx.length > 0) {
                html += `
                <div class="mb-6">
                    <h4 class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3 flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[16px]">medication</span> Prescriptions (${rx.length})
                    </h4>
                    <div class="space-y-2">`;
                rx.forEach((r, i) => {
                    const statusCls = r.status === 'dispensed' ? 'bg-secondary-container/50 text-on-secondary-container' :
                                      r.status === 'cancelled' ? 'bg-error/10 text-error' :
                                      'bg-surface-container-high text-on-surface-variant';
                    html += `
                        <div class="flex items-center justify-between bg-surface-container-low border border-surface-variant rounded-lg px-4 py-3">
                            <div class="flex items-center gap-3">
                                <span class="w-6 h-6 rounded-full bg-secondary-container/30 flex items-center justify-center text-[10px] font-bold text-on-secondary-container">${i+1}</span>
                                <div>
                                    <p class="text-sm font-bold text-on-surface">${escapeHtml(r.drug_name)}</p>
                                    <p class="text-xs text-on-surface-variant">${escapeHtml(r.dosage || '-')} — ${escapeHtml(r.frequency || '-')}</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase ${statusCls}">${escapeHtml(r.status)}</span>
                        </div>`;
                });
                html += `</div></div>`;
            }

            // Lab Orders
            if (labs.length > 0) {
                html += `
                <div class="mb-6">
                    <h4 class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3 flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[16px]">biotech</span> Lab Orders (${labs.length})
                    </h4>
                    <div class="space-y-2">`;
                labs.forEach(l => {
                    const statusCls = l.status === 'resulted' ? 'bg-secondary-container/50 text-on-secondary-container' :
                                      l.status === 'sample_collected' ? 'bg-tertiary-fixed/40 text-tertiary' :
                                      'bg-surface-container-high text-on-surface-variant';
                    html += `
                        <div class="flex items-center justify-between bg-surface-container-low border border-surface-variant rounded-lg px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-tertiary text-[16px]">science</span>
                                <p class="text-sm font-medium text-on-surface">${escapeHtml(l.test_name)}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase ${statusCls}">${escapeHtml(l.status)}</span>
                        </div>`;
                    if (l.result_notes) {
                        html += `<div class="ml-8 text-xs text-on-surface-variant bg-surface-container-low/50 px-3 py-2 rounded border-l-2 border-tertiary">${escapeHtml(l.result_notes)}</div>`;
                    }
                });
                html += `</div></div>`;
            }

            // Billing status
            html += `
            <div class="border-t border-surface-variant pt-4 mt-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[18px] ${data.has_invoice ? 'text-primary' : 'text-error'}">
                            ${data.has_invoice ? 'check_circle' : 'pending'}
                        </span>
                        <span class="text-sm font-semibold ${data.has_invoice ? 'text-primary' : 'text-error'}">
                            ${data.has_invoice ? 'Invoice Created' : 'No Invoice Yet'}
                        </span>
                    </div>
                    ${!data.has_invoice ? `
                        <a href="billing.php" onclick="sessionStorage.setItem('autoInvoice', JSON.stringify({patientId:${v.patient_id},visitId:${visitId}}))" class="px-4 py-2 bg-primary text-on-primary rounded-lg font-bold text-xs hover:bg-primary/90 transition-colors flex items-center gap-2">
                            <span class="material-symbols-outlined text-[16px]">receipt_long</span>
                            Generate Invoice
                        </a>
                    ` : ''}
                </div>
            </div>`;

            body.innerHTML = html;
        }
    </script>

    <!-- Visit Summary Modal (Slideover) -->
    <div id="visitSummaryModal" class="fixed inset-0 bg-on-surface/20 z-50 flex justify-end transform transition-all duration-300 opacity-0 pointer-events-none" onclick="if(event.target===this)closeVisitSummary()">
        <div class="w-[560px] h-full bg-surface border-l border-surface-variant shadow-2xl flex flex-col transform translate-x-full transition-transform duration-300" id="visitSummaryContent">
            <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright shrink-0">
                <h2 class="text-xl font-display font-bold text-primary flex items-center gap-2">
                    <span class="material-symbols-outlined">clinical_notes</span>
                    Consultation Summary
                </h2>
                <button onclick="closeVisitSummary()" class="text-on-surface-variant hover:bg-surface-container p-1.5 rounded-full transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-6" id="visitSummaryBody">
                <div class="flex justify-center my-10">
                    <span class="material-symbols-outlined animate-spin text-primary text-3xl">sync</span>
                </div>
            </div>
            <div class="p-4 border-t border-surface-variant bg-surface-bright shrink-0 flex gap-3">
                <button onclick="closeVisitSummary()" class="flex-1 px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors">Close</button>
                <button onclick="window.print()" class="px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px]">print</span> Print
                </button>
            </div>
        </div>
    </div>
    <!-- Upcoming Appointments Modal -->
    <div id="apptsModal" class="fixed inset-0 bg-on-surface/30 z-50 flex items-center justify-center p-4 opacity-0 pointer-events-none transition-opacity duration-200" onclick="if(event.target===this)closeApptsModal()">
        <div class="bg-surface rounded-2xl shadow-2xl w-full max-w-2xl max-h-[80vh] flex flex-col border border-surface-variant">
            <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright rounded-t-2xl">
                <h2 class="text-xl font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">pending_actions</span>
                    Upcoming Appointments
                    <span class="bg-primary/10 text-primary px-2.5 py-0.5 rounded-full text-xs font-bold"><?php echo count($upcomingAppointments); ?></span>
                </h2>
                <button onclick="closeApptsModal()" class="text-on-surface-variant hover:bg-surface-container p-1.5 rounded-full transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="overflow-y-auto flex-1">
                <?php if(empty($upcomingAppointments)): ?>
                <div class="flex flex-col items-center justify-center py-16 gap-3">
                    <span class="material-symbols-outlined text-5xl text-on-surface-variant/30">event_busy</span>
                    <p class="text-sm text-on-surface-variant">No upcoming appointments scheduled.</p>
                </div>
                <?php else: ?>
                <table class="w-full text-left border-collapse">
                    <thead class="sticky top-0 bg-surface-container-low">
                        <tr class="border-b border-surface-variant">
                            <th class="p-4 text-xs font-semibold text-on-surface-variant uppercase tracking-wider">Patient</th>
                            <th class="p-4 text-xs font-semibold text-on-surface-variant uppercase tracking-wider">Date &amp; Time</th>
                            <th class="p-4 text-xs font-semibold text-on-surface-variant uppercase tracking-wider">Doctor</th>
                            <th class="p-4 text-xs font-semibold text-on-surface-variant uppercase tracking-wider">Phone</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($upcomingAppointments as $i => $appt): ?>
                        <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors <?php echo $i % 2 === 0 ? '' : 'bg-surface-container-lowest'; ?>">
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-xs shrink-0">
                                        <?php echo strtoupper(substr($appt['first_name'],0,1).substr($appt['last_name'],0,1)); ?>
                                    </div>
                                    <span class="text-sm font-semibold text-on-surface"><?php echo htmlspecialchars($appt['first_name'].' '.$appt['last_name']); ?></span>
                                </div>
                            </td>
                            <td class="p-4">
                                <p class="text-sm font-semibold text-on-surface"><?php echo htmlspecialchars($appt['appt_date']); ?></p>
                                <p class="text-xs text-on-surface-variant"><?php echo htmlspecialchars($appt['appt_time']); ?></p>
                            </td>
                            <td class="p-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($appt['doctor_name']); ?></td>
                            <td class="p-4 text-sm text-on-surface-variant"><?php echo htmlspecialchars($appt['phone'] ?: '—'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
            <div class="p-4 border-t border-surface-variant bg-surface-bright rounded-b-2xl flex justify-end">
                <button onclick="closeApptsModal()" class="px-5 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors">Close</button>
            </div>
        </div>
    </div>

    <script>
        function openApptsModal() {
            const m = document.getElementById('apptsModal');
            m.classList.remove('opacity-0','pointer-events-none');
        }
        function closeApptsModal() {
            const m = document.getElementById('apptsModal');
            m.classList.add('opacity-0','pointer-events-none');
        }
    </script>
</body>
</html>
<script>let lastInt=Date.now();document.addEventListener('mousemove',()=>lastInt=Date.now());document.addEventListener('keydown',()=>lastInt=Date.now());setInterval(()=>{if(Date.now()-lastInt>30000 && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)){window.location.reload();}}, 60000);</script>
