<?php define('CF_TENANT_OPTIONAL', true); require_once __DIR__ . '/config/init.php'; if (!\App\Tenant::current()) { require __DIR__ . '/partials/clinic_picker.php'; exit; } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Patient Kiosk Intake - <?php echo htmlspecialchars($GLOBALS['CLINIC']['name'] ?? 'ClinicFlow'); ?></title>
<link rel="manifest" href="<?php echo CF_BASE_URL; ?>/manifest.json">
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
<script src="https://cdn.jsdelivr.net/npm/localforage@1.10.0/dist/localforage.min.js"></script>
<script id="tailwind-config">
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                "colors": {
                    "secondary-container": "#6df5e1",
                    "on-tertiary-fixed-variant": "#38485d",
                    "on-secondary-fixed": "#00201c",
                    "on-secondary-fixed-variant": "#005048",
                    "primary-container": "#10b981",
                    "surface-container-highest": "#e0e3e5",
                    "on-primary": "#ffffff",
                    "background": "#f7f9fb",
                    "tertiary-container": "#94a4bd",
                    "surface-tint": "#006c49",
                    "surface-container-lowest": "#ffffff",
                    "secondary": "#006b5f",
                    "on-tertiary": "#ffffff",
                    "surface": "#f7f9fb",
                    "on-primary-fixed-variant": "#005236",
                    "surface-container-low": "#f2f4f6",
                    "secondary-fixed-dim": "#4fdbc8",
                    "on-tertiary-fixed": "#0b1c30",
                    "on-primary-fixed": "#002113",
                    "surface-bright": "#f7f9fb",
                    "on-tertiary-container": "#2a3a4f",
                    "secondary-fixed": "#71f8e4",
                    "surface-container": "#eceef0",
                    "error-container": "#ffdad6",
                    "on-primary-container": "#00422b",
                    "on-error": "#ffffff",
                    "tertiary": "#505f76",
                    "surface-container-high": "#e6e8ea",
                    "primary-fixed": "#6ffbbe",
                    "outline-variant": "#bbcabf",
                    "surface-variant": "#e0e3e5",
                    "outline": "#6c7a71",
                    "inverse-primary": "#4edea3",
                    "error": "#ba1a1a",
                    "on-surface-variant": "#3c4a42",
                    "on-error-container": "#93000a",
                    "inverse-on-surface": "#eff1f3",
                    "tertiary-fixed": "#d3e4fe",
                    "on-secondary": "#ffffff",
                    "on-surface": "#191c1e",
                    "inverse-surface": "#2d3133",
                    "primary": "#006c49",
                    "surface-dim": "#d8dadc",
                    "on-secondary-container": "#006f64",
                    "tertiary-fixed-dim": "#b7c8e1",
                    "primary-fixed-dim": "#4edea3",
                    "on-background": "#191c1e"
                },
                "borderRadius": {
                    "DEFAULT": "0.25rem",
                    "lg": "0.5rem",
                    "xl": "0.75rem",
                    "full": "9999px"
                },
                "fontFamily": {
                    "label-sm": ["Inter"],
                    "headline-lg": ["Manrope"],
                    "body-lg": ["Inter"],
                    "label-md": ["Inter"],
                    "headline-md": ["Manrope"],
                    "display-xl": ["Manrope"],
                    "body-md": ["Inter"],
                    "body-sm": ["Inter"]
                }
            }
        }
    }
</script>
<style>
    .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    .icon-filled { font-variation-settings: 'FILL' 1; }
    #resultModal { display: none; }
</style>
</head>
<body class="bg-background text-on-background font-body-md h-screen overflow-hidden flex flex-col relative">

<header class="bg-surface border-b border-outline-variant shadow-sm w-full z-10 shrink-0">
    <div class="flex justify-between items-center w-full px-4 py-4 max-w-[1440px] mx-auto">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined icon-filled text-primary text-[28px]">local_hospital</span>
            <span class="font-headline-md font-bold text-primary"><?php echo htmlspecialchars($GLOBALS['CLINIC']['name'] ?? 'ClinicFlow'); ?></span>
        </div>
        <div class="flex items-center gap-4">
            <div class="flex items-center bg-surface-container-low rounded-full p-1 border border-outline-variant/50 shadow-sm">
                <a href="login.php" class="px-4 py-2 rounded-full font-label-md text-on-surface-variant hover:bg-surface-variant transition-colors">Clinic Staff</a>
                <a href="returning.php" class="px-4 py-2 rounded-full font-label-md text-on-surface-variant hover:bg-surface-variant transition-colors">Returning Patient</a>
                <button class="px-4 py-2 rounded-full font-label-md bg-secondary-container text-on-secondary-container font-bold shadow-sm transition-all">New Patient</button>
            </div>
        </div>
    </div>
</header>

<main class="flex-1 flex items-center justify-center p-4 lg:p-10 overflow-y-auto relative z-0 bg-[radial-gradient(ellipse_at_top_right,_var(--tw-gradient-stops))] from-surface-container-low/50 via-background to-background">
    <div class="w-full max-w-2xl bg-surface-container-lowest rounded-xl border border-outline-variant/30 shadow-[0_8px_30px_rgb(0,0,0,0.04)] overflow-hidden flex flex-col">
        <div class="h-32 bg-primary/10 relative overflow-hidden flex items-center px-8">
            <div class="absolute inset-0 opacity-20 pointer-events-none" style="background-image: radial-gradient(circle at 2px 2px, rgba(0,108,73,0.4) 1px, transparent 0); background-size: 24px 24px;"></div>
            <div class="relative z-10 flex flex-col">
                <h1 class="font-display-xl text-primary mb-1">Welcome to VitalFlow</h1>
                <p class="font-body-lg text-on-surface-variant">Please register to join the queue.</p>
            </div>
            <div class="absolute right-8 top-1/2 -translate-y-1/2 opacity-10 pointer-events-none">
                <span class="material-symbols-outlined text-[120px]">monitor_heart</span>
            </div>
        </div>

        <form id="intakeForm" class="p-8 flex flex-col gap-6 bg-surface-container-lowest">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1">
                    <label class="font-label-md text-on-surface" for="firstName">First Name</label>
                    <input class="w-full bg-surface-container-lowest border border-outline-variant rounded-lg px-4 py-2 font-body-md focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all" id="firstName" name="first_name" placeholder="Enter your first name" type="text" required/>
                </div>
                <div class="flex flex-col gap-1">
                    <label class="font-label-md text-on-surface" for="lastName">Last Name</label>
                    <input class="w-full bg-surface-container-lowest border border-outline-variant rounded-lg px-4 py-2 font-body-md focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all" id="lastName" name="last_name" placeholder="Enter your last name" type="text" required/>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="flex flex-col gap-1">
                    <label class="font-label-md text-on-surface" for="dob">Date of Birth</label>
                    <input class="w-full bg-surface-container-lowest border border-outline-variant rounded-lg px-4 py-2 font-body-md focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all" id="dob" name="dob" type="date" required/>
                </div>
                <div class="flex flex-col gap-1">
                    <label class="font-label-md text-on-surface" for="phone">Phone Number</label>
                    <input class="w-full bg-surface-container-lowest border border-outline-variant rounded-lg px-4 py-2 font-body-md focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all" id="phone" name="phone" placeholder="(555) 000-0000" type="tel" required/>
                </div>
                <div class="flex flex-col gap-1">
                    <label class="font-label-md text-on-surface" for="email">Email Address</label>
                    <input class="w-full bg-surface-container-lowest border border-outline-variant rounded-lg px-4 py-2 font-body-md focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all" id="email" name="email" placeholder="your@email.com" type="email"/>
                </div>
            </div>

            <div class="mt-4 pt-6 border-t border-outline-variant/30 flex justify-end">
                <button id="submitBtn" class="bg-primary text-on-primary font-label-md px-6 py-3 rounded-lg shadow-sm hover:bg-on-primary-fixed-variant transition-colors flex items-center gap-2" type="submit">
                    <span>Complete Check-In</span>
                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </form>
    </div>
</main>

<!-- Modal -->
<div id="resultModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white rounded-xl shadow-2xl p-8 max-w-md w-full text-center">
        <span class="material-symbols-outlined text-[64px] text-primary mb-4" id="modalIcon">check_circle</span>
        <h2 class="text-2xl font-bold text-on-surface mb-2" id="modalTitle">You're in the queue!</h2>
        <p class="text-on-surface-variant mb-6" id="modalSubtitle">Please take a seat. We'll call you shortly.</p>
        
        <div class="bg-surface-container-low rounded-lg p-4 mb-6 text-left" id="modalDetails">
            <p class="mb-2">Assigned Doctor: <strong class="text-primary" id="resDoctor"></strong></p>
            <p class="mb-2">People Ahead of You: <strong class="text-primary" id="resQueue"></strong></p>
            <p>Estimated Wait: <strong class="text-primary" id="resTime"></strong> minutes</p>
        </div>
        
        <button id="closeBtn" onclick="document.getElementById('resultModal').style.display='none'; location.reload();" class="w-full bg-primary text-on-primary font-label-md px-4 py-3 rounded-lg shadow-sm hover:bg-on-primary-fixed-variant transition-colors">
            Close
        </button>
    </div>
</div>

<script>
    document.getElementById('intakeForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitBtn');
        btn.innerHTML = '<span>Processing...</span><span class="material-symbols-outlined text-[18px]">hourglass_empty</span>';
        btn.disabled = true;

        const formData = new FormData(e.target);
        
        if (!navigator.onLine) {
            // OFFLINE MODE
            try {
                const payload = {};
                for (let [key, value] of formData.entries()) {
                    payload[key] = value;
                }
                
                let queue = await localforage.getItem('sync_queue') || [];
                queue.push({
                    endpoint: 'api/register_patient.php',
                    data: payload,
                    timestamp: new Date().toISOString()
                });
                await localforage.setItem('sync_queue', queue);
                
                document.getElementById('modalIcon').textContent = 'wifi_off';
                document.getElementById('modalTitle').textContent = 'Saved Offline';
                document.getElementById('modalSubtitle').textContent = 'Your check-in is saved and will process automatically when internet returns. Please take a seat.';
                document.getElementById('modalDetails').style.display = 'none';
                document.getElementById('closeBtn').style.display = 'block';
                
                document.getElementById('resultModal').style.display = 'flex';
                e.target.reset();
            } catch (err) {
                alert('Error saving offline data.');
            } finally {
                btn.innerHTML = '<span>Complete Check-In</span><span class="material-symbols-outlined text-[18px]">arrow_forward</span>';
                btn.disabled = false;
            }
            return;
        }

        // ONLINE MODE
        try {
            const res = await fetch('api/register_patient.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            
            if (data.success) {
                // Show "Details Saved" state first
                document.getElementById('modalIcon').textContent = 'save';
                document.getElementById('modalTitle').textContent = 'Details Saved';
                document.getElementById('modalSubtitle').textContent = 'Retrieving your queue ticket...';
                document.getElementById('modalDetails').style.display = 'none';
                document.getElementById('closeBtn').style.display = 'none';
                
                document.getElementById('resultModal').style.display = 'flex';
                e.target.reset();

                // Wait 1.5 seconds, then show appointment details
                setTimeout(() => {
                    document.getElementById('modalIcon').textContent = 'check_circle';
                    document.getElementById('modalTitle').textContent = "You're in the queue!";
                    document.getElementById('modalSubtitle').textContent = "Please take a seat. We'll call you shortly.";
                    
                    document.getElementById('resDoctor').textContent = data.doctor;
                    document.getElementById('resQueue').textContent = data.queue_length;
                    document.getElementById('resTime').textContent = data.estimated_time;
                    
                    document.getElementById('modalDetails').style.display = 'block';
                    document.getElementById('closeBtn').style.display = 'block';
                }, 1500);
            } else {
                alert('Error: ' + data.message);
            }
        } catch (err) {
            alert('Something went wrong. Please try again.');
        } finally {
            btn.innerHTML = '<span>Complete Check-In</span><span class="material-symbols-outlined text-[18px]">arrow_forward</span>';
            btn.disabled = false;
        }
    });

    // Offline Banner UI & Sync Engine
    document.addEventListener("DOMContentLoaded", () => {
        const banner = document.createElement('div');
        banner.id = 'offline-banner';
        banner.className = 'hidden fixed top-0 left-0 right-0 bg-error text-on-error px-4 py-3 z-[9999] shadow-lg flex items-center justify-center gap-3 font-bold text-sm transition-transform duration-300 transform -translate-y-full';
        banner.innerHTML = '<span class="material-symbols-outlined">wifi_off</span> <span>You are currently offline. Check-ins will be saved and synced automatically.</span>';
        document.body.appendChild(banner);

        async function syncOfflineData() {
            if (typeof localforage === 'undefined') return;
            let queue = await localforage.getItem('sync_queue') || [];
            if (queue.length > 0) {
                banner.className = 'fixed top-0 left-0 right-0 bg-primary-container text-on-primary-container px-4 py-3 z-[9999] shadow-lg flex items-center justify-center gap-3 font-bold text-sm transition-transform duration-300 transform translate-y-0';
                banner.innerHTML = '<span class="material-symbols-outlined animate-spin">sync</span> <span>Syncing offline check-ins...</span>';
                banner.classList.remove('hidden');

                for (let i = 0; i < queue.length; i++) {
                    let item = queue[i];
                    try {
                        const fd = new FormData();
                        for (const key in item.data) {
                            fd.append(key, item.data[key]);
                        }
                        await fetch(item.endpoint, { method: 'POST', body: fd });
                    } catch(e) {
                        console.error("Sync failed for item", item);
                    }
                }
                await localforage.setItem('sync_queue', []);
                
                banner.innerHTML = '<span class="material-symbols-outlined">check_circle</span> <span>Sync Complete!</span>';
                setTimeout(() => {
                    banner.classList.add('-translate-y-full');
                    setTimeout(() => banner.classList.add('hidden'), 300);
                }, 2000);
            }
        }

        function updateOnlineStatus() {
            if (navigator.onLine) {
                banner.classList.remove('translate-y-0');
                banner.classList.add('-translate-y-full');
                setTimeout(() => banner.classList.add('hidden'), 300);
                syncOfflineData();
            } else {
                banner.classList.remove('hidden');
                setTimeout(() => {
                    banner.classList.remove('-translate-y-full');
                    banner.classList.add('translate-y-0');
                }, 50);
            }
        }

        window.addEventListener('online', updateOnlineStatus);
        window.addEventListener('offline', updateOnlineStatus);
        updateOnlineStatus();
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function() {
            navigator.serviceWorker.register('<?php echo CF_BASE_URL; ?>/sw.js').then(function(registration) {
                console.log('SW registered with scope:', registration.scope);
            });
        });
    }
</script>
</body>
</html>
