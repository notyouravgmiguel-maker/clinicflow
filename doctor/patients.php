<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = $_SESSION['user_id'];

// Get all patients — fix: filter last_doctor to role='doctor' only to prevent ghost names
$stmt = $conn->prepare("
    SELECT p.*,
           (SELECT status FROM queues WHERE patient_id = p.id ORDER BY created_at DESC LIMIT 1) as latest_status,
           (SELECT created_at FROM queues WHERE patient_id = p.id AND status = 'done' ORDER BY created_at DESC LIMIT 1) as last_visit_done,
           (SELECT u.name FROM users u
            JOIN queues q2 ON q2.doctor_id = u.id
            WHERE q2.patient_id = p.id AND u.role = 'doctor' AND u.is_active = 1
            ORDER BY q2.created_at DESC LIMIT 1) as last_doctor,
           (SELECT appointment_date FROM appointments
            WHERE patient_id = p.id AND appointment_date >= NOW()
            ORDER BY appointment_date ASC LIMIT 1) as next_appointment
    FROM patients p
    ORDER BY p.last_visit DESC
");
$stmt->execute();
$patientsList = $stmt->fetchAll(\PDO::FETCH_ASSOC);

$initialPatientId = (int)($_GET['patient_id'] ?? 0);

?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Patient PRM - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&amp;family=Inter:wght@400;500;600&amp;display=swap" rel="stylesheet"/>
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
                        "tertiary-fixed": "#d3e4fe", "tertiary": "#505f76", "tertiary-fixed-dim": "#b7c8e1", "secondary": "#006b5f",
                        "outline-variant": "#bbcabf"
                    },
                    "fontFamily": {
                        "body": ["Inter"], "display": ["Manrope"], "headline-lg": ["Manrope"], "label-md": ["Inter"]
                    }
                }
            }
        }
    </script>
    <style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex antialiased overflow-hidden">

    <?php require_once __DIR__ . '/../partials/doctor_nav.php'; ?>

    <!-- Main Content Area -->
    <main class="flex-1 flex flex-col md:ml-[280px] h-screen overflow-hidden bg-background relative">
        <!-- Header Actions -->
        <div class="px-8 py-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b border-surface-variant bg-surface shrink-0 z-10 shadow-sm">
            <div>
                <h1 class="font-display text-2xl font-bold text-on-surface">Patient Directory</h1>
                <p class="text-sm text-on-surface-variant mt-1">Manage and review patient records</p>
            </div>
            <div class="flex items-center gap-4 w-full sm:w-auto">
                <div class="relative w-full sm:w-72">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[20px]">search</span>
                    <input id="searchInput" class="w-full pl-10 pr-4 py-2 rounded-lg border border-surface-variant bg-surface focus:border-primary focus:ring-1 focus:ring-primary transition-all text-sm text-on-surface outline-none" placeholder="Search patients or phone..." type="text" onkeyup="filterPatients()"/>
                </div>
                <button class="bg-primary text-on-primary px-4 py-2 rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors flex items-center gap-1 shadow-sm">
                    <span class="material-symbols-outlined text-[18px]">add</span>
                    New Patient
                </button>
            </div>
        </div>

        <!-- Scrollable Content Layout -->
        <div class="flex-1 overflow-hidden flex relative">
            
            <!-- Patient List (Left/Center) -->
            <div class="flex-1 p-8 flex flex-col gap-6 min-w-0 overflow-y-auto">
                <!-- Filters -->
                <div class="flex gap-2 overflow-x-auto pb-1 hide-scrollbar">
                    <button onclick="applyFilter('all', this)" class="filter-btn px-4 py-1.5 rounded-full border border-primary bg-primary/10 text-primary font-bold text-xs whitespace-nowrap">All Patients</button>
                    <button onclick="applyFilter('recent', this)" class="filter-btn px-4 py-1.5 rounded-full border border-surface-variant text-on-surface-variant hover:bg-surface-container font-semibold text-xs whitespace-nowrap transition-colors">Recently Active</button>
                    <button onclick="applyFilter('followup', this)" class="filter-btn px-4 py-1.5 rounded-full border border-surface-variant text-on-surface-variant hover:bg-surface-container font-semibold text-xs whitespace-nowrap transition-colors">Needs Follow-up</button>
                </div>
                
                <!-- List / Table -->
                <div class="bg-surface rounded-xl shadow-sm border border-surface-variant overflow-hidden flex-1 flex flex-col">
                    <div class="grid grid-cols-12 gap-4 px-6 py-3 border-b border-surface-variant bg-surface-container-low font-bold text-xs text-on-surface-variant uppercase tracking-wider">
                        <div class="col-span-4">Patient Name</div>
                        <div class="col-span-3">Status</div>
                        <div class="col-span-2">Last Visit</div>
                        <div class="col-span-3">Assigned Doctor</div>
                    </div>
                    
                    <div class="overflow-y-auto flex-1 divide-y divide-surface-variant" id="patientListContainer">
                        <?php foreach($patientsList as $p): ?>
                            <?php 
                                $statusClass = "bg-surface-container text-on-surface-variant";
                                $statusText = "Inactive";
                                if ($p['latest_status'] === 'waiting' || $p['latest_status'] === 'in-consultation') {
                                    $statusClass = "bg-secondary-container/30 text-on-secondary-container";
                                    $statusText = "Active Treatment";
                                } elseif ($p['last_visit_done']) {
                                    $statusClass = "bg-primary-container/30 text-primary";
                                    $statusText = "Recently Seen";
                                }
                                
                                $initials = substr($p['first_name'], 0, 1) . substr($p['last_name'], 0, 1);
                                $lastVisitDisplay = $p['last_visit'] ? date('M d, Y', strtotime($p['last_visit'])) : 'Never';
                                $doctorDisplay = $p['last_doctor'] ?: 'Unassigned';
                                $nextApptDisplay = !empty($p['next_appointment'])
                                    ? date('M d, Y', strtotime($p['next_appointment']))
                                    : null;
                            ?>
                            <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center hover:bg-secondary-container/5 cursor-pointer transition-colors group patient-row" 
                                 data-id="<?php echo $p['id']; ?>"
                                 data-status="<?php echo htmlspecialchars($statusText); ?>" 
                                 data-next-appt="<?php echo empty($p['next_appointment']) ? 'no' : 'yes'; ?>"
                                 data-last-visit="<?php echo empty($p['last_visit']) ? 'no' : 'yes'; ?>"
                                 onclick="openSlideover(<?php echo htmlspecialchars(json_encode([
                                     'id'           => $p['id'],
                                     'first_name'   => $p['first_name'],
                                     'last_name'    => $p['last_name'],
                                     'initials'     => $initials,
                                     'phone'        => $p['phone'],
                                     'dob'          => $p['dob'],
                                     'last_visit'   => $lastVisitDisplay,
                                     'next_appt'    => $nextApptDisplay,
                                 ])); ?>)">
                                
                                <div class="col-span-4 flex items-center gap-4 min-w-0">
                                    <div class="w-10 h-10 rounded-full bg-primary/10 text-primary flex items-center justify-center font-display font-bold shrink-0">
                                        <?php echo $initials; ?>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-sm text-on-surface truncate group-hover:text-primary transition-colors search-name"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></p>
                                        <p class="text-xs text-on-surface-variant truncate search-phone">Phone: <?php echo htmlspecialchars($p['phone']); ?></p>
                                    </div>
                                </div>
                                <div class="col-span-3">
                                    <span class="inline-flex items-center px-2 py-1 rounded <?php echo $statusClass; ?> font-bold text-[10px] uppercase tracking-wide">
                                        <?php echo $statusText; ?>
                                    </span>
                                </div>
                                <div class="col-span-2 text-sm text-on-surface-variant">
                                    <?php echo $lastVisitDisplay; ?>
                                </div>
                                <!-- Next Appt with empty-state Schedule Now -->
                                <!-- (Rendered inside slideover; col count stays at 12) -->
                                <div class="col-span-3 flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-full bg-surface-variant text-on-surface-variant flex items-center justify-center font-bold text-[10px] uppercase">
                                        <?php echo substr(str_replace('Dr. ', '', $doctorDisplay), 0, 2) ?: 'NA'; ?>
                                    </div>
                                    <span class="text-sm font-medium text-on-surface truncate"><?php echo htmlspecialchars($doctorDisplay); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if(empty($patientsList)): ?>
                            <div class="p-8 text-center text-on-surface-variant">No patients found.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Detailed Slide-over View (Right Panel) -->
            <div id="slideover" class="absolute top-0 right-0 h-full w-[400px] border-l border-surface-variant bg-surface flex flex-col shrink-0 transform translate-x-full transition-transform duration-300 z-20 shadow-2xl">
                <!-- Header -->
                <div class="p-6 border-b border-surface-variant bg-surface-bright shrink-0">
                    <div class="flex justify-between items-start mb-4">
                        <div id="so-initials" class="w-14 h-14 rounded-full bg-secondary-container/30 text-on-secondary-container flex items-center justify-center font-display font-bold text-xl">
                            PT
                        </div>
                        <button onclick="closeSlideover()" class="text-on-surface-variant hover:bg-surface-container p-1 rounded-full transition-colors focus:outline-none">
                            <span class="material-symbols-outlined">close</span>
                        </button>
                    </div>
                    <h2 id="so-name" class="font-display font-bold text-2xl text-on-surface mb-2">Patient Name</h2>
                    <div class="flex items-center gap-3 text-on-surface-variant text-xs font-semibold mb-4">
                        <span class="flex items-center gap-1"><span class="material-symbols-outlined text-[16px]">calendar_today</span> <span id="so-age">0 yrs</span></span>
                        <span class="flex items-center gap-1"><span class="material-symbols-outlined text-[16px]">phone</span> <span id="so-phone">0000</span></span>
                    </div>
                    <div class="flex gap-2">
                        <button onclick="handleAddNote()" class="flex-1 bg-primary text-on-primary py-2 rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors flex justify-center items-center gap-1 shadow-sm">
                            <span class="material-symbols-outlined text-[18px]">edit_document</span>
                            Add Note
                        </button>
                        <button onclick="handleSchedule()" class="flex-1 border border-outline-variant text-on-surface py-2 rounded-lg font-bold text-sm hover:bg-surface-container transition-colors flex justify-center items-center gap-1 shadow-sm">
                            <span class="material-symbols-outlined text-[18px]">event</span>
                            Schedule
                        </button>
                    </div>
                </div>
                
                <!-- Scrollable Content -->
                <div class="flex-1 overflow-y-auto p-6 space-y-8 bg-background/50">
                        <div class="grid grid-cols-2 gap-4">
                        <div class="bg-surface p-4 rounded-xl border border-surface-variant shadow-sm">
                            <p class="text-xs text-on-surface-variant font-bold uppercase tracking-wider mb-1">Last Visit</p>
                            <p id="so-lastvisit" class="font-display font-bold text-md text-on-surface">—</p>
                            <p class="text-[10px] text-primary mt-1 font-semibold">Most Recent</p>
                        </div>
                        <div class="bg-surface p-4 rounded-xl border border-surface-variant shadow-sm">
                            <p class="text-xs text-on-surface-variant font-bold uppercase tracking-wider mb-1">Next Appt</p>
                            <p id="so-nextappt" class="font-display font-bold text-md text-on-surface">—</p>
                            <div id="so-schedule-cta" class="hidden mt-1">
                                <button onclick="handleSchedule()" class="text-[10px] text-primary font-bold flex items-center gap-1 hover:underline">
                                    <span class="material-symbols-outlined text-[12px]">add_circle</span> Schedule Now
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Conditions (Mock) -->
                    <div class="bg-surface p-4 rounded-xl border border-surface-variant shadow-sm">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="font-bold text-on-surface">Medical History</h3>
                            <button id="so-history-save" type="button" onclick="saveMedicalHistory()" class="px-3 py-1.5 rounded-lg bg-primary text-on-primary text-xs font-bold">Save</button>
                        </div>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-on-surface mb-1">Allergies</label>
                                <textarea id="so-history-allergies" class="w-full px-3 py-2 border border-surface-variant rounded bg-surface text-sm" rows="2" placeholder="e.g. Penicillin"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-on-surface mb-1">Conditions</label>
                                <textarea id="so-history-conditions" class="w-full px-3 py-2 border border-surface-variant rounded bg-surface text-sm" rows="2" placeholder="e.g. Hypertension, Asthma"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-on-surface mb-1">Medications</label>
                                <textarea id="so-history-meds" class="w-full px-3 py-2 border border-surface-variant rounded bg-surface text-sm" rows="2" placeholder="e.g. Amlodipine 5mg daily"></textarea>
                            </div>
                        </div>
                        <div class="mt-3 text-[11px] text-on-surface-variant" id="so-history-status">Select a patient to load medical history.</div>
                    </div>
                    
                    <div>
                        <h3 class="font-bold text-on-surface mb-4">Recent Notes</h3>
                        <div id="so-notes" class="space-y-4 relative before:absolute before:inset-y-0 before:left-[11px] before:w-[2px] before:bg-surface-variant">
                            <div class="text-xs text-on-surface-variant" id="so-notes-status">Select a patient to load notes.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const initialPatientId = <?php echo (int)$initialPatientId; ?>;

        let currentFilter = 'all';

        function applyFilter(filterType, btnEl) {
            currentFilter = filterType;
            
            // Update button styles
            document.querySelectorAll('.filter-btn').forEach(btn => {
                btn.className = "filter-btn px-4 py-1.5 rounded-full border border-surface-variant text-on-surface-variant hover:bg-surface-container font-semibold text-xs whitespace-nowrap transition-colors";
            });
            btnEl.className = "filter-btn active px-4 py-1.5 rounded-full border border-primary bg-primary/10 text-primary font-bold text-xs whitespace-nowrap";

            runFilters();
        }

        function filterPatients() {
            runFilters();
        }

        function runFilters() {
            const val = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('.patient-row');
            
            rows.forEach(row => {
                const name = row.querySelector('.search-name').textContent.toLowerCase();
                const phone = row.querySelector('.search-phone').textContent.toLowerCase();
                const matchesSearch = name.includes(val) || phone.includes(val);
                
                let matchesTab = true;
                if (currentFilter === 'recent') {
                    const status = row.getAttribute('data-status');
                    matchesTab = (status === 'Active Treatment' || status === 'Recently Seen');
                } else if (currentFilter === 'followup') {
                    const nextAppt = row.getAttribute('data-next-appt');
                    const status = row.getAttribute('data-status');
                    // Needs follow up if they have no upcoming appointment and are currently inactive/recently seen
                    matchesTab = (nextAppt === 'no' && status !== 'Active Treatment');
                }

                if (matchesSearch && matchesTab) {
                    row.style.display = 'grid';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function calculateAge(dobStr) {
            if(!dobStr) return '?';
            const dob = new Date(dobStr);
            const diff_ms = Date.now() - dob.getTime();
            const age_dt = new Date(diff_ms); 
            return Math.abs(age_dt.getUTCFullYear() - 1970);
        }

        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function renderNotes(notes) {
            const container = document.getElementById('so-notes');
            container.innerHTML = '';

            if (!notes || notes.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'text-xs text-on-surface-variant';
                empty.textContent = 'No notes found for this patient yet.';
                container.appendChild(empty);
                return;
            }

            notes.forEach(n => {
                const item = document.createElement('div');
                item.className = 'relative pl-8';
                const dt = n.visit_date ? new Date(n.visit_date) : null;
                const dateLabel = dt && !isNaN(dt) ? dt.toLocaleString() : (n.visit_date || '');

                item.innerHTML = `
                    <div class="absolute left-0 top-1 w-6 h-6 rounded-full bg-surface border-2 border-primary flex items-center justify-center z-10 shadow-sm">
                        <div class="w-2 h-2 rounded-full bg-primary"></div>
                    </div>
                    <div class="bg-surface p-4 rounded-xl border border-surface-variant shadow-sm relative">
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <p class="font-bold text-sm text-on-surface">Consultation Note</p>
                                <p class="text-[10px] font-semibold text-on-surface-variant mt-0.5">${escapeHtml(dateLabel)} • Dr. ${escapeHtml(n.doctor_name || '')}</p>
                            </div>
                        </div>
                        <p class="text-xs text-on-surface-variant leading-relaxed">${escapeHtml(n.clinical_notes || '')}</p>
                    </div>
                `;
                container.appendChild(item);
            });
        }

        async function loadPatientNotes(patientId) {
            const status = document.getElementById('so-notes-status');
            const container = document.getElementById('so-notes');

            if (status) status.textContent = 'Loading notes...';
            if (container && status) {
                container.innerHTML = '';
                container.appendChild(status);
            }

            try {
                const res = await fetch(`../api/patient_notes.php?patient_id=${encodeURIComponent(patientId)}`);
                const data = await res.json();
                if (!data.success) {
                    throw new Error(data.message || 'Failed to load notes');
                }
                renderNotes(data.notes);
            } catch (e) {
                if (status) status.textContent = 'Failed to load notes.';
            }
        }

        async function handleAddNote() {
            if (!window.__currentPatient || !window.__currentPatient.id) return;
            const text = prompt('Enter note');
            if (!text) return;

            try {
                const fd = new FormData();
                fd.append('patient_id', window.__currentPatient.id);
                fd.append('clinical_notes', text);
                const res = await fetch('../api/patient_add_note.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                await loadPatientNotes(window.__currentPatient.id);
            } catch (e) {
                alert('Failed to save note.');
            }
        }

        async function handleSchedule() {
            if (!window.__currentPatient || !window.__currentPatient.id) return;
            const dt = prompt('Appointment date/time (YYYY-MM-DD HH:MM)');
            if (!dt) return;
            const note = prompt('Appointment note (optional)') || '';

            try {
                const fd = new FormData();
                fd.append('patient_id', window.__currentPatient.id);
                fd.append('appointment_date', dt);
                fd.append('clinical_notes', note);
                const res = await fetch('../api/patient_schedule.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                alert('Scheduled.');
            } catch (e) {
                alert('Failed to schedule.');
            }
        }

        function openSlideover(patient) {
            window.__currentPatient = patient;
            document.getElementById('so-initials').textContent = patient.initials;
            document.getElementById('so-name').textContent = patient.first_name + ' ' + patient.last_name;
            document.getElementById('so-phone').textContent = patient.phone;
            document.getElementById('so-lastvisit').textContent = patient.last_visit || '—';
            document.getElementById('so-age').textContent = calculateAge(patient.dob) + ' yrs';

            // Next appointment — show Schedule Now CTA if none
            const nextApptEl  = document.getElementById('so-nextappt');
            const scheduleCta = document.getElementById('so-schedule-cta');
            if (patient.next_appt) {
                nextApptEl.textContent = patient.next_appt;
                scheduleCta.classList.add('hidden');
            } else {
                nextApptEl.textContent = 'None Scheduled';
                scheduleCta.classList.remove('hidden');
            }

            if (patient.id) {
                loadPatientNotes(patient.id);
                loadMedicalHistory(patient.id);
            }
            
            document.getElementById('slideover').classList.remove('translate-x-full');
        }

        async function loadMedicalHistory(patientId) {
            const status = document.getElementById('so-history-status');
            if (status) status.textContent = 'Loading medical history...';

            try {
                const res = await fetch(`../api/patient_history.php?patient_id=${encodeURIComponent(patientId)}`);
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                const h = data.history || {};
                document.getElementById('so-history-allergies').value = h.allergies || '';
                document.getElementById('so-history-conditions').value = h.conditions || '';
                document.getElementById('so-history-meds').value = h.medications || '';
                if (status) status.textContent = 'Loaded.';
            } catch (e) {
                if (status) status.textContent = 'Failed to load medical history.';
            }
        }

        async function saveMedicalHistory() {
            if (!window.__currentPatient || !window.__currentPatient.id) return;
            const btn = document.getElementById('so-history-save');
            const status = document.getElementById('so-history-status');
            const original = btn ? btn.textContent : '';
            if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
            if (status) status.textContent = 'Saving...';

            try {
                const fd = new FormData();
                fd.append('patient_id', window.__currentPatient.id);
                fd.append('allergies', document.getElementById('so-history-allergies').value || '');
                fd.append('conditions', document.getElementById('so-history-conditions').value || '');
                fd.append('medications', document.getElementById('so-history-meds').value || '');
                const res = await fetch('../api/patient_history.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed');
                if (status) status.textContent = 'Saved.';
            } catch (e) {
                if (status) status.textContent = 'Failed to save medical history.';
                alert('Failed to save medical history.');
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = original; }
            }
        }

        function closeSlideover() {
            document.getElementById('slideover').classList.add('translate-x-full');
        }

        window.addEventListener('load', () => {
            if (!initialPatientId) return;
            const rows = document.querySelectorAll('.patient-row');
            for (const row of rows) {
                if (parseInt(row.getAttribute('data-id')) === initialPatientId) {
                    row.click();
                    break;
                }
            }
        });
    </script>
</body>
</html>
