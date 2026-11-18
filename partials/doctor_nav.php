<?php
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}
?>
<style>.custom-scrollbar::-webkit-scrollbar { width: 4px; } .custom-scrollbar::-webkit-scrollbar-track { background: transparent; } .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; } .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }</style><nav class="hidden md:flex flex-col py-6 px-4 gap-2 bg-surface-container-low border-r border-surface-variant fixed left-0 top-0 h-screen w-[280px] z-50">
    <div class="flex items-center gap-4 mb-8 px-2">
        <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-on-primary">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">stethoscope</span>
        </div>
        <div>
            <h1 class="text-xl font-display font-bold text-on-surface"><?php echo htmlspecialchars($GLOBALS['CLINIC']['name'] ?? 'ClinicFlow'); ?></h1>
            <p class="text-xs text-on-surface-variant">Doctor Workspace</p>
        </div>
    </div>
    <div class="flex-1 flex flex-col gap-2 overflow-y-auto pr-2 custom-scrollbar">
        <a class="flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg transition-colors font-semibold text-sm" href="dashboard.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">queue</span>
            <span>Active Consultation</span>
        </a>
        <a class="flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg transition-colors font-semibold text-sm" href="patients.php">
            <span class="material-symbols-outlined">folder_shared</span>
            <span>Patient PRM</span>
        </a>
        <a class="flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg transition-colors font-semibold text-sm" href="chat.php">
            <span class="material-symbols-outlined">forum</span>
            <span>Chat</span>
        </a>
    </div>
    <div class="mt-auto flex flex-col gap-2">
        <a href="../change-password.php" class="flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg text-sm transition-all">
            <span class="material-symbols-outlined">key</span>
            <span>Change Password</span>
        </a>
        <a href="../logout.php" class="flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg text-sm transition-all">
            <span class="material-symbols-outlined">logout</span>
            <span>Sign Out</span>
        </a>
    </div>
</nav>

<script src="https://cdn.jsdelivr.net/npm/localforage@1.10.0/dist/localforage.min.js"></script>
<script>
// Inject Manifest
if (!document.querySelector('link[rel="manifest"]')) {
    const manifestLink = document.createElement('link');
    manifestLink.rel = 'manifest';
    manifestLink.href = '<?php echo CF_BASE_URL; ?>/manifest.json';
    document.head.appendChild(manifestLink);
}

// Service Worker Registration
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function() {
        navigator.serviceWorker.register('<?php echo CF_BASE_URL; ?>/sw.js').then(function(registration) {
            console.log('SW registered with scope:', registration.scope);
        }, function(err) {
            console.log('SW registration failed:', err);
        });
    });
}

// Offline Banner UI
document.addEventListener("DOMContentLoaded", () => {
    const banner = document.createElement('div');
    banner.id = 'offline-banner';
    banner.className = 'hidden fixed top-0 left-0 md:left-[280px] right-0 bg-error text-on-error px-4 py-3 z-[9999] shadow-lg flex items-center justify-center gap-3 font-bold text-sm transition-transform duration-300 transform -translate-y-full';
    banner.innerHTML = '<span class="material-symbols-outlined">wifi_off</span> <span>You are currently offline. Work safely; data will sync when you reconnect.</span>';
    document.body.appendChild(banner);

    async function syncOfflineData() {
        if (typeof localforage === 'undefined') return;
        let queue = await localforage.getItem('sync_queue') || [];
        if (queue.length > 0) {
            banner.className = 'fixed top-0 left-0 md:left-[280px] right-0 bg-primary-container text-on-primary-container px-4 py-3 z-[9999] shadow-lg flex items-center justify-center gap-3 font-bold text-sm transition-transform duration-300 transform translate-y-0';
            banner.innerHTML = '<span class="material-symbols-outlined animate-spin">sync</span> <span>Syncing offline data to server...</span>';
            banner.classList.remove('hidden');

            for (let i = 0; i < queue.length; i++) {
                let item = queue[i];
                try {
                    // Convert plain object back to FormData
                    const fd = new FormData();
                    for (const key in item.data) {
                        if (Array.isArray(item.data[key])) {
                            item.data[key].forEach(val => fd.append(key, val));
                        } else {
                            fd.append(key, item.data[key]);
                        }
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
</script>
