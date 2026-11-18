<?php
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}
?>
<style>
.custom-scrollbar::-webkit-scrollbar { width: 4px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>
<nav id="adminSidebar" class="flex flex-col py-6 px-4 gap-2 bg-surface-container-low border-r border-surface-variant fixed left-0 top-0 h-screen w-[280px] z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300">
    <div class="flex items-center gap-4 mb-8 px-2">
        <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-on-primary">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">local_hospital</span>
        </div>
        <div>
            <h1 class="font-headline-md font-bold text-on-surface"><?php echo htmlspecialchars($GLOBALS['CLINIC']['name'] ?? 'ClinicFlow'); ?></h1>
            <p class="text-xs text-on-surface-variant">Admin Portal</p>
        </div>
    </div>
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
function navClass($page, $current) {
    return $page === $current 
        ? "flex items-center gap-4 px-4 py-2 text-primary bg-secondary-container/30 rounded-lg font-bold text-sm transition-all"
        : "flex items-center gap-4 px-4 py-2 text-on-surface-variant hover:bg-surface-container-highest rounded-lg text-sm transition-all";
}
?>
    <div class="flex-1 flex flex-col gap-2 overflow-y-auto pr-2 custom-scrollbar">
        <a class="<?= navClass('dashboard.php', $currentPage) ?>" href="dashboard.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'dashboard.php' ? '1' : '0' ?>;">queue</span>
            <span>Live Queue</span>
        </a>
        <a class="<?= navClass('queue.php', $currentPage) ?>" href="queue.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'queue.php' ? '1' : '0' ?>;">tune</span>
            <span>Queue Admin</span>
        </a>
        <a class="<?= navClass('patients.php', $currentPage) ?>" href="patients.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'patients.php' ? '1' : '0' ?>;">folder_shared</span>
            <span>Patient PRM</span>
        </a>
        <a class="<?= navClass('analytics.php', $currentPage) ?>" href="analytics.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'analytics.php' ? '1' : '0' ?>;">analytics</span>
            <span>Analytics</span>
        </a>
        <a class="<?= navClass('users.php', $currentPage) ?>" href="users.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'users.php' ? '1' : '0' ?>;">medical_information</span>
            <span>Users</span>
        </a>
        <a class="<?= navClass('appointments.php', $currentPage) ?>" href="appointments.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'appointments.php' ? '1' : '0' ?>;">event</span>
            <span>Appointments</span>
        </a>
        <a class="<?= navClass('announcements.php', $currentPage) ?>" href="announcements.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'announcements.php' ? '1' : '0' ?>;">campaign</span>
            <span>Announcements</span>
        </a>
        <a class="<?= navClass('monitoring.php', $currentPage) ?>" href="monitoring.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'monitoring.php' ? '1' : '0' ?>;">monitoring</span>
            <span>Monitoring</span>
        </a>

        <a class="<?= navClass('send_message.php', $currentPage) ?>" href="send_message.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'send_message.php' ? '1' : '0' ?>;">message</span>
            <span>Direct Message</span>
        </a>
        <a class="<?= navClass('audit_logs.php', $currentPage) ?>" href="audit_logs.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'audit_logs.php' ? '1' : '0' ?>;">policy</span>
            <span>Audit Logs</span>
        </a>

        <a class="<?= navClass('birthdays.php', $currentPage) ?>" href="birthdays.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'birthdays.php' ? '1' : '0' ?>;">cake</span>
            <span>Birthdays</span>
        </a>

        <a class="<?= navClass('settings.php', $currentPage) ?>" href="settings.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'settings.php' ? '1' : '0' ?>;">settings</span>
            <span>Settings</span>
        </a>

        <a class="<?= navClass('specialties.php', $currentPage) ?>" href="specialties.php">
            <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' <?= $currentPage === 'specialties.php' ? '1' : '0' ?>;">medical_services</span>
            <span>Specialties &amp; Modules</span>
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

<!-- Mobile Overlay -->
<div id="mobileOverlay" class="fixed inset-0 bg-black/50 z-40 hidden md:hidden" onclick="toggleMobileMenu()"></div>

<script>
function toggleMobileMenu() {
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('mobileOverlay');
    if (sidebar.classList.contains('-translate-x-full')) {
        sidebar.classList.remove('-translate-x-full');
        overlay.classList.remove('hidden');
    } else {
        sidebar.classList.add('-translate-x-full');
        overlay.classList.add('hidden');
    }
}
</script>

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

    function updateOnlineStatus() {
        if (navigator.onLine) {
            banner.classList.remove('translate-y-0');
            banner.classList.add('-translate-y-full');
            setTimeout(() => banner.classList.add('hidden'), 300);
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
