<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// ── Metrics ──────────────────────────────────────────────────
$checkedInToday = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM queues WHERE status IN ('waiting','in-consultation')");
    $checkedInToday = (int)$stmt->fetchColumn();
} catch (\PDOException $e) {}

$pendingAppts = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM appointments WHERE appointment_date >= NOW()");
    $pendingAppts = (int)$stmt->fetchColumn();
} catch (\PDOException $e) {}

$roomsOccupied = 0;
try {
    $stmt = $conn->query("SELECT COUNT(*) FROM queues WHERE status = 'in-consultation'");
    $roomsOccupied = (int)$stmt->fetchColumn();
} catch (\PDOException $e) {}

// Upcoming appointments for modal
$upcomingAppointments = [];
try {
    $stmt = $conn->query("
        SELECT DATE_FORMAT(a.appointment_date,'%a %b %d, %Y') as appt_date,
               DATE_FORMAT(a.appointment_date,'%h:%i %p') as appt_time,
               a.appointment_date,
               p.first_name, p.last_name, p.phone,
               u.name as doctor_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN users   u ON a.doctor_id   = u.id
        WHERE a.appointment_date >= NOW()
        ORDER BY a.appointment_date ASC
        LIMIT 30
    ");
    $upcomingAppointments = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) { $upcomingAppointments = []; }

// Get live queue
$stmt = $conn->query("
    SELECT q.id, q.status, q.priority, q.estimated_time, DATE_FORMAT(q.created_at, '%h:%i %p') as time_in, p.first_name, p.last_name, u.name as doctor_name 
    FROM queues q
    JOIN patients p ON q.patient_id = p.id
    JOIN users u ON q.doctor_id = u.id
    WHERE q.status IN ('waiting', 'in-consultation')
    ORDER BY FIELD(q.priority, 'emergency', 'urgent', 'routine'), q.created_at ASC
");
$liveQueue = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Get doctors for management
$stmt = $conn->query("SELECT id, name, email, is_active FROM users WHERE role = 'doctor' AND is_system = 0");
$doctors = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>ClinicFlow Admin Dashboard</title>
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
    <!-- SideNavBar -->
    <?php require_once __DIR__.'/../partials/admin_nav.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col md:ml-[280px] min-h-screen">
        <header class="flex justify-between items-center h-16 px-4 md:px-8 w-full bg-surface border-b border-surface-variant sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <button onclick="toggleMobileMenu()" class="md:hidden text-on-surface p-2 -ml-2 rounded-lg hover:bg-surface-variant transition-colors flex items-center justify-center">
                    <span class="material-symbols-outlined">menu</span>
                </button>
                <h2 class="font-headline-md font-bold text-primary">ClinicFlow Admin</h2>
            </div>
            <div class="flex items-center gap-4">
                <span class="text-sm font-semibold text-on-surface-variant"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
                <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center text-white text-sm font-bold">
                    A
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
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex flex-col gap-4">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Active Queue</span>
                            <div class="w-8 h-8 rounded-full bg-secondary-container/30 flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined text-[18px]">how_to_reg</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-bold text-on-surface"><?php echo $checkedInToday; ?></span>
                            <span class="text-xs text-on-surface-variant">waiting + in-consult</span>
                        </div>
                    </div>

                    <div id="adminPendingCard" onclick="openApptsModal()" class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex flex-col gap-4 cursor-pointer hover:border-primary/40 hover:shadow-md transition-all group">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Pending Appts</span>
                            <div class="w-8 h-8 rounded-full bg-surface-container-high flex items-center justify-center text-tertiary group-hover:bg-primary/10 group-hover:text-primary transition-colors">
                                <span class="material-symbols-outlined text-[18px]">pending_actions</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-bold text-on-surface"><?php echo $pendingAppts; ?></span>
                            <span class="text-xs text-primary font-semibold opacity-0 group-hover:opacity-100 transition-opacity">View &rsaquo;</span>
                        </div>
                    </div>

                    <div class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex flex-col gap-4">
                        <div class="flex justify-between items-start">
                            <span class="text-xs text-on-surface-variant uppercase tracking-wider font-semibold">Rooms Occupied</span>
                            <div class="w-8 h-8 rounded-full bg-tertiary-fixed flex items-center justify-center text-on-tertiary-fixed">
                                <span class="material-symbols-outlined text-[18px]">meeting_room</span>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-bold text-on-surface"><?php echo $roomsOccupied; ?></span>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                    <!-- Live Queue Table -->
                    <div class="lg:col-span-8 bg-surface rounded-xl border border-surface-variant shadow-ambient flex flex-col overflow-hidden">
                        <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright">
                            <h3 class="text-lg font-bold text-on-surface">Live Queue Monitor</h3>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-surface-container-low border-b border-surface-variant">
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Patient</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Triage</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Time In</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Doctor</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Wait Time</th>
                                        <th class="p-4 text-sm text-on-surface-variant font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($liveQueue)): ?>
                                        <tr><td colspan="6" class="p-4 text-center text-on-surface-variant">No active queue.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($liveQueue as $q): ?>
                                        <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors">
                                            <td class="p-4 font-medium"><?php echo htmlspecialchars($q['first_name'] . ' ' . $q['last_name']); ?></td>
                                            <td class="p-4">
                                                <?php
                                                    $tColors = [
                                                        'routine' => 'bg-surface-variant text-on-surface-variant',
                                                        'urgent' => 'bg-orange-100 text-orange-800',
                                                        'emergency' => 'bg-error-container text-error'
                                                    ];
                                                    $tColor = $tColors[$q['priority']] ?? $tColors['routine'];
                                                ?>
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase <?php echo $tColor; ?>">
                                                    <?php echo $q['priority']; ?>
                                                </span>
                                            </td>
                                            <td class="p-4 text-on-surface-variant"><?php echo $q['time_in']; ?></td>
                                            <td class="p-4 flex items-center gap-2">
                                                <div class="w-6 h-6 rounded-full bg-primary/20 flex items-center justify-center text-[10px] font-bold text-primary">
                                                    <?php echo substr($q['doctor_name'], 0, 1); ?>
                                                </div>
                                                <?php echo htmlspecialchars($q['doctor_name']); ?>
                                            </td>
                                            <td class="p-4"><?php echo $q['estimated_time']; ?> mins</td>
                                            <td class="p-4">
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $q['status'] === 'waiting' ? 'bg-secondary-container/40 text-on-secondary-container' : 'bg-primary-container/40 text-primary'; ?>">
                                                    <?php echo ucfirst($q['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Manage Doctors Panel -->
                    <div class="lg:col-span-4 flex flex-col gap-4">
                        <div class="bg-surface rounded-xl p-6 border border-surface-variant shadow-ambient flex flex-col gap-4">
                            <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary">medical_information</span>
                                Manage Doctors
                            </h3>
                            
                            <form method="POST" action="../api/admin_actions.php" class="flex flex-col gap-3 bg-surface-container-low p-4 rounded-lg border border-surface-variant">
                                <input type="hidden" name="action" value="add_doctor">
                                <input type="text" name="name" placeholder="Dr. Name" required class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary">
                                <input type="email" name="email" placeholder="Email Address" required class="w-full px-3 py-2 border border-surface-variant rounded focus:outline-none focus:border-primary">
                                <button type="submit" class="w-full bg-primary text-on-primary py-2 rounded font-semibold text-sm hover:bg-primary/90 transition-colors">Add Doctor</button>
                            </form>

                            <div class="space-y-2 mt-2 max-h-64 overflow-y-auto">
                                <?php foreach($doctors as $d): ?>
                                <div class="p-3 bg-surface border border-surface-variant rounded-lg flex justify-between items-center">
                                    <div>
                                        <p class="font-semibold text-sm text-on-surface"><?php echo htmlspecialchars($d['name']); ?></p>
                                        <p class="text-xs text-on-surface-variant"><?php echo $d['is_active'] ? 'Active' : 'Inactive'; ?></p>
                                    </div>
                                    <div class="flex gap-1">
                                        <form method="POST" action="../api/admin_actions.php">
                                            <input type="hidden" name="action" value="toggle_doctor">
                                            <input type="hidden" name="doctor_id" value="<?php echo $d['id']; ?>">
                                            <button type="submit" class="px-3 py-1 rounded text-xs font-semibold <?php echo $d['is_active'] ? 'bg-error-container text-error hover:bg-error/20' : 'bg-primary-container text-primary hover:bg-primary/20'; ?>">
                                                <?php echo $d['is_active'] ? 'Disable' : 'Enable'; ?>
                                            </button>
                                        </form>
                                        <?php if(!$d['is_active']): ?>
                                        <form method="POST" action="../api/admin_actions.php" onsubmit="return confirm('Delete this inactive doctor?');">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?php echo $d['id']; ?>">
                                            <button type="submit" class="px-2 py-1 rounded text-xs font-semibold bg-surface-variant text-error hover:bg-error hover:text-white transition-colors">
                                                <span class="material-symbols-outlined text-[14px]">delete</span>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>
</body>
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
                    <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors">
                        <td class="p-4">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-xs">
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
    function openApptsModal()  { document.getElementById('apptsModal').classList.remove('opacity-0','pointer-events-none'); }
    function closeApptsModal() { document.getElementById('apptsModal').classList.add('opacity-0','pointer-events-none'); }
</script>
</html>
