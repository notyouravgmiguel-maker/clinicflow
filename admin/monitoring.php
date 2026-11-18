<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

$queueCount  = (int)$conn->query("SELECT COUNT(*) FROM queues WHERE status IN ('waiting','in-consultation')")->fetchColumn();
$visitsToday = (int)$conn->query("SELECT COUNT(*) FROM visits WHERE DATE(visit_date)=CURRENT_DATE()")->fetchColumn();

$messagesCount = 0;
try { $messagesCount = (int)$conn->query("SELECT COUNT(*) FROM messages")->fetchColumn(); } catch (PDOException $e) {}

$vitalsCount = 0;
try { $vitalsCount = (int)$conn->query("SELECT COUNT(*) FROM queue_vitals")->fetchColumn(); } catch (PDOException $e) {}

$recentQueue = $conn->query("
    SELECT q.id, q.status, q.priority, DATE_FORMAT(q.created_at,'%b %d %Y %h:%i %p') as created_at,
           p.first_name, p.last_name, p.phone, u.name as doctor_name
    FROM queues q JOIN patients p ON q.patient_id=p.id JOIN users u ON q.doctor_id=u.id
    ORDER BY q.created_at DESC LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

// Get doctors list for filter
$doctorsList = $conn->query("SELECT id, name FROM users WHERE role='doctor' AND is_system=0 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Admin Monitoring - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script>
        tailwind.config = {
            theme: { extend: {
                colors: {
                    "primary":"#006c49","on-primary":"#ffffff","primary-container":"#10b981",
                    "surface":"#f7f9fb","surface-variant":"#e0e3e5","surface-container":"#eceef0",
                    "surface-container-low":"#f2f4f6","surface-bright":"#f7f9fb",
                    "on-surface":"#191c1e","on-surface-variant":"#3c4a42",
                    "outline-variant":"#bbcabf","secondary-container":"#6df5e1",
                    "on-secondary-container":"#006f64","tertiary":"#505f76",
                    "tertiary-fixed":"#d3e4fe","error":"#ba1a1a","error-container":"#ffdad6"
                },
                fontFamily: { body: ["Inter","sans-serif"], display: ["Manrope","sans-serif"] }
            }}
        }
    </script>
    <style>
        .material-symbols-outlined { font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24; }
        .shadow-ambient { box-shadow: 0 4px 6px -1px rgb(0 0 0/0.05),0 2px 4px -2px rgb(0 0 0/0.05); }
    </style>
</head>
<body class="bg-surface text-on-surface font-body min-h-screen flex antialiased">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-6xl mx-auto space-y-8">

            <div>
                <h1 class="text-3xl font-display font-bold text-on-surface">Monitoring</h1>
                <p class="text-sm text-on-surface-variant mt-1">System activity overview and data export</p>
            </div>

            <!-- Stat Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-surface border border-surface-variant rounded-xl p-5 shadow-ambient">
                    <div class="text-xs text-on-surface-variant uppercase font-semibold tracking-wider">Active Queue</div>
                    <div class="text-3xl font-bold mt-2 text-primary"><?php echo $queueCount; ?></div>
                </div>
                <div class="bg-surface border border-surface-variant rounded-xl p-5 shadow-ambient">
                    <div class="text-xs text-on-surface-variant uppercase font-semibold tracking-wider">Visits Today</div>
                    <div class="text-3xl font-bold mt-2"><?php echo $visitsToday; ?></div>
                </div>
                <div class="bg-surface border border-surface-variant rounded-xl p-5 shadow-ambient">
                    <div class="text-xs text-on-surface-variant uppercase font-semibold tracking-wider">Vitals Records</div>
                    <div class="text-3xl font-bold mt-2"><?php echo $vitalsCount; ?></div>
                </div>
                <div class="bg-surface border border-surface-variant rounded-xl p-5 shadow-ambient">
                    <div class="text-xs text-on-surface-variant uppercase font-semibold tracking-wider">Messages</div>
                    <div class="text-3xl font-bold mt-2"><?php echo $messagesCount; ?></div>
                </div>
            </div>

            <!-- ── Custom Report Export ──────────────────────────────── -->
            <div class="bg-surface border border-surface-variant rounded-xl shadow-ambient overflow-hidden">
                <div class="p-6 border-b border-surface-variant bg-surface-bright flex items-center gap-3">
                    <span class="material-symbols-outlined text-primary">download</span>
                    <div>
                        <h2 class="text-lg font-bold text-on-surface">Export Report</h2>
                        <p class="text-xs text-on-surface-variant">Choose date range, report type, and fields to include</p>
                    </div>
                </div>
                <form id="exportForm" class="p-6 space-y-6">

                    <!-- Date Range -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">Preset Range</label>
                            <select id="presetRange" onchange="applyPreset(this.value)" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface focus:outline-none focus:border-primary">
                                <option value="">Custom</option>
                                <option value="today">Today</option>
                                <option value="week">This Week</option>
                                <option value="last7">Last 7 Days</option>
                                <option value="month">This Month</option>
                                <option value="last30">Last 30 Days</option>
                                <option value="all">All Time</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">From Date</label>
                            <input type="date" id="dateFrom" name="date_from" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface focus:outline-none focus:border-primary"/>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">To Date</label>
                            <input type="date" id="dateTo" name="date_to" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface focus:outline-none focus:border-primary"/>
                        </div>
                    </div>

                    <!-- Report Type -->
                    <div>
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Report Type</label>
                        <div class="flex flex-wrap gap-3">
                            <?php
                            $types = [
                                ['patient_report','Patient & Visit Report','person'],
                                ['billing_report','Billing & Payments','receipt_long'],
                                ['outstanding','Outstanding Balances','account_balance'],
                                ['queues','Queue Activity','queue'],
                                ['vitals','Vitals Records','monitor_heart'],
                            ];
                            foreach ($types as [$val,$label,$icon]):
                            ?>
                            <label class="flex items-center gap-2 px-4 py-2.5 rounded-lg border border-surface-variant cursor-pointer hover:border-primary/40 has-[:checked]:border-primary has-[:checked]:bg-primary/5 transition-all">
                                <input type="radio" name="type" value="<?php echo $val; ?>" class="accent-primary" <?php echo $val==='patient_report'?'checked':''; ?>>
                                <span class="material-symbols-outlined text-[18px] text-primary"><?php echo $icon; ?></span>
                                <span class="text-sm font-semibold text-on-surface"><?php echo $label; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Field Selection -->
                    <div id="fieldSection">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Fields to Include</label>

                        <!-- Patient Report Fields -->
                        <div id="fields_patient_report" class="grid grid-cols-2 md:grid-cols-4 gap-2">
                            <?php
                            $patientFields = [
                                ['patient_name','Patient Name'],['phone','Phone'],['email','Email'],
                                ['dob','Date of Birth'],['visit_date','Visit Date'],['doctor','Doctor'],
                                ['diagnosis','Diagnosis'],['treatment','Treatment'],
                                ['prescription_count','Rx Count'],['lab_count','Lab Orders'],
                                ['billing_status','Billing Status'],['invoice_amount','Invoice Amount'],
                            ];
                            foreach ($patientFields as [$fval,$flabel]):
                            ?>
                            <label class="flex items-center gap-2 text-sm cursor-pointer select-none">
                                <input type="checkbox" name="fields[]" value="<?php echo $fval; ?>" class="accent-primary rounded" checked>
                                <span class="text-on-surface"><?php echo $flabel; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>

                        <!-- Billing Report Fields -->
                        <div id="fields_billing_report" class="grid grid-cols-2 md:grid-cols-4 gap-2 hidden">
                            <?php
                            $billingFields = [
                                ['patient_name','Patient Name'],['phone','Phone'],['visit_date','Visit Date'],
                                ['doctor','Doctor'],['invoice_number','Invoice #'],['amount','Amount'],
                                ['status','Status'],['created_at','Created At'],
                            ];
                            foreach ($billingFields as [$fval,$flabel]):
                            ?>
                            <label class="flex items-center gap-2 text-sm cursor-pointer select-none">
                                <input type="checkbox" name="fields[]" value="<?php echo $fval; ?>" class="accent-primary rounded" checked>
                                <span class="text-on-surface"><?php echo $flabel; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>

                        <!-- Outstanding Balances Fields -->
                        <div id="fields_outstanding" class="grid grid-cols-2 md:grid-cols-4 gap-2 hidden">
                            <?php
                            $outFields = [
                                ['date','Date'],['patient_name','Name'],['prescription','Prescription / Items'],
                                ['charged','Charged (Total)'],['advance','Advance'],['balance','Balance']
                            ];
                            foreach ($outFields as [$fval,$flabel]):
                            ?>
                            <label class="flex items-center gap-2 text-sm cursor-pointer select-none">
                                <input type="checkbox" name="fields[]" value="<?php echo $fval; ?>" class="accent-primary rounded" checked>
                                <span class="text-on-surface"><?php echo $flabel; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>

                        <!-- Queue Fields -->
                        <div id="fields_queues" class="grid grid-cols-2 md:grid-cols-4 gap-2 hidden">
                            <?php
                            $queueFields = [
                                ['patient_name','Patient Name'],['phone','Phone'],['doctor','Doctor'],
                                ['status','Status'],['priority','Priority'],['estimated_time','Est. Time'],['created_at','Created At'],
                            ];
                            foreach ($queueFields as [$fval,$flabel]):
                            ?>
                            <label class="flex items-center gap-2 text-sm cursor-pointer select-none">
                                <input type="checkbox" name="fields[]" value="<?php echo $fval; ?>" class="accent-primary rounded" checked>
                                <span class="text-on-surface"><?php echo $flabel; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>

                        <!-- Vitals Fields -->
                        <div id="fields_vitals" class="grid grid-cols-2 md:grid-cols-4 gap-2 hidden">
                            <?php
                            $vitalsFields = [
                                ['patient_name','Patient Name'],['blood_pressure','Blood Pressure'],
                                ['temperature','Temperature'],['weight','Weight'],['pulse','Pulse'],['created_at','Recorded At'],
                            ];
                            foreach ($vitalsFields as [$fval,$flabel]):
                            ?>
                            <label class="flex items-center gap-2 text-sm cursor-pointer select-none">
                                <input type="checkbox" name="fields[]" value="<?php echo $fval; ?>" class="accent-primary rounded" checked>
                                <span class="text-on-surface"><?php echo $flabel; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Doctor Filter -->
                    <div class="flex flex-wrap gap-4 items-end">
                        <div class="flex-1 min-w-[180px]">
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">Filter by Doctor (optional)</label>
                            <select name="doctor_id" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface focus:outline-none focus:border-primary">
                                <option value="">All Doctors</option>
                                <?php foreach($doctorsList as $d): ?>
                                <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" onclick="downloadExport()" class="px-6 py-2.5 bg-primary text-on-primary rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors flex items-center gap-2">
                            <span class="material-symbols-outlined text-[18px]">download</span>
                            Download CSV
                        </button>
                        <a href="../api/admin_export.php?type=queues" class="px-4 py-2.5 border border-surface-variant text-on-surface-variant rounded-lg text-sm hover:bg-surface-container transition-colors">
                            Quick: All Queues
                        </a>
                        <a href="../api/admin_export.php?type=vitals" class="px-4 py-2.5 border border-surface-variant text-on-surface-variant rounded-lg text-sm hover:bg-surface-container transition-colors">
                            Quick: All Vitals
                        </a>
                    </div>
                </form>
            </div>

            <!-- Recent Queue Activity -->
            <div class="bg-surface border border-surface-variant rounded-xl shadow-ambient overflow-hidden">
                <div class="p-5 border-b border-surface-variant bg-surface-bright">
                    <h2 class="font-bold text-on-surface flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[18px]">queue</span>
                        Recent Queue Activity
                    </h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead><tr class="bg-surface-container-low border-b border-surface-variant">
                            <th class="p-3 text-xs text-on-surface-variant font-semibold">Patient</th>
                            <th class="p-3 text-xs text-on-surface-variant font-semibold">Doctor</th>
                            <th class="p-3 text-xs text-on-surface-variant font-semibold">Status</th>
                            <th class="p-3 text-xs text-on-surface-variant font-semibold">Priority</th>
                            <th class="p-3 text-xs text-on-surface-variant font-semibold">Time</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach($recentQueue as $q):
                            $sc = $q['status']==='waiting'?'bg-secondary-container/40 text-on-secondary-container':($q['status']==='in-consultation'?'bg-primary/10 text-primary':'bg-surface-variant text-on-surface-variant');
                            $pc = $q['priority']==='emergency'?'bg-red-100 text-red-700':($q['priority']==='urgent'?'bg-orange-100 text-orange-700':'bg-surface-variant text-on-surface-variant');
                        ?>
                        <tr class="border-b border-surface-variant hover:bg-secondary-container/10 transition-colors">
                            <td class="p-3 font-semibold"><?php echo htmlspecialchars($q['first_name'].' '.$q['last_name']); ?></td>
                            <td class="p-3 text-on-surface-variant"><?php echo htmlspecialchars($q['doctor_name']); ?></td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase <?php echo $sc; ?>"><?php echo $q['status']; ?></span></td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase <?php echo $pc; ?>"><?php echo $q['priority']; ?></span></td>
                            <td class="p-3 text-on-surface-variant text-xs"><?php echo htmlspecialchars($q['created_at']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    <script>
        // ── Date preset logic ──────────────────────────────────────────
        function applyPreset(preset) {
            const from = document.getElementById('dateFrom');
            const to   = document.getElementById('dateTo');
            const today = new Date();
            const fmt = d => d.toISOString().split('T')[0];

            to.value = fmt(today);
            if (preset === 'today')   { from.value = fmt(today); }
            else if (preset === 'week') {
                const d = new Date(today); d.setDate(d.getDate() - d.getDay());
                from.value = fmt(d);
            }
            else if (preset === 'last7')  { const d = new Date(today); d.setDate(d.getDate()-6); from.value = fmt(d); }
            else if (preset === 'month')  { from.value = fmt(new Date(today.getFullYear(), today.getMonth(), 1)); }
            else if (preset === 'last30') { const d = new Date(today); d.setDate(d.getDate()-29); from.value = fmt(d); }
            else if (preset === 'all')    { from.value = '2020-01-01'; }
            else { from.value = ''; to.value = ''; }
        }

        // ── Show/hide field panels based on report type ────────────────
        const fieldPanels = { patient_report:'fields_patient_report', billing_report:'fields_billing_report', outstanding:'fields_outstanding', queues:'fields_queues', vitals:'fields_vitals' };
        document.querySelectorAll('input[name="type"]').forEach(r => {
            r.addEventListener('change', () => {
                Object.values(fieldPanels).forEach(id => document.getElementById(id).classList.add('hidden'));
                const panel = fieldPanels[r.value];
                if (panel) document.getElementById(panel).classList.remove('hidden');
            });
        });

        // ── Build export URL and trigger download ─────────────────────
        function downloadExport() {
            const form = document.getElementById('exportForm');
            const type = form.querySelector('input[name="type"]:checked')?.value || 'patient_report';
            const dateFrom  = document.getElementById('dateFrom').value;
            const dateTo    = document.getElementById('dateTo').value;
            const doctorId  = form.querySelector('select[name="doctor_id"]').value;

            const panel = document.getElementById(fieldPanels[type]);
            const fields = panel ? [...panel.querySelectorAll('input[name="fields[]"]:checked')].map(c => c.value) : [];

            if (fields.length === 0) { alert('Please select at least one field.'); return; }

            const params = new URLSearchParams({ type, date_from: dateFrom, date_to: dateTo, doctor_id: doctorId });
            fields.forEach(f => params.append('fields[]', f));

            window.location = '../api/admin_export.php?' + params.toString();
        }

        // Set default dates to this week
        applyPreset('week');
    </script>
</body>
</html>
