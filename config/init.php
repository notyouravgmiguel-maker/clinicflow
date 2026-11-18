<?php
ini_set('display_errors', '0');
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

// ── Local configuration (secrets live in config/local.php — never committed) ──
$__local = __DIR__ . '/local.php';
if (!file_exists($__local)) {
    http_response_code(500);
    exit('ClinicFlow is not configured. Copy config/local.example.php to config/local.php.');
}
require_once $__local;

require_once __DIR__ . '/../src/Platform.php';
require_once __DIR__ . '/../src/Tenant.php';
require_once __DIR__ . '/../src/SpecialtyPacks.php';
require_once __DIR__ . '/../src/SpecialtyFormService.php';

// ── Tenant resolution (database-per-tenant isolation) ────────────────────────
// Pages that run without a clinic (signup, platform admin) define CF_NO_TENANT
// before including this file. Pages that may run before a clinic is chosen
// (login) define CF_TENANT_OPTIONAL.
$__tenant = null;
if (defined('CF_LOGIN_PAGE') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // a login attempt always re-selects the clinic from the submitted code
    unset($_SESSION['tenant_slug'], $_SESSION['tenant_id'], $_SESSION['user_id'], $_SESSION['role']);
}
if (!defined('CF_NO_TENANT')) {
    $__tenant = App\Tenant::resolve();
    if (!$__tenant && !defined('CF_TENANT_OPTIONAL')) {
        if (PHP_SAPI === 'cli') { fwrite(STDERR, "No tenant. Pass --tenant=<slug>\n"); exit(1); }
        session_unset();
        header('Location: ' . CF_BASE_URL . '/login.php?reason=clinic');
        exit;
    }
}
define('DB_NAME', $__tenant ? $__tenant['db_name'] : CF_PLATFORM_DB);
require_once __DIR__ . '/../src/Database.php';

// ── Session Timeout (15 minutes inactivity; extended during active consultation) ─
define('SESSION_TIMEOUT', 900);
$sessionTimeout = SESSION_TIMEOUT;
if ($__tenant && isset($_SESSION['role'], $_SESSION['user_id']) && $_SESSION['role'] === 'doctor') {
    try {
        $dbSess = new App\Database();
        $connSess = $dbSess->getConnection();
        $stmtSess = $connSess->prepare("SELECT 1 FROM queues WHERE doctor_id = ? AND status = 'in-consultation' LIMIT 1");
        $stmtSess->execute([(int)$_SESSION['user_id']]);
        if ($stmtSess->fetchColumn()) {
            $sessionTimeout = 86400;
        }
    } catch (\Throwable $e) {}
}
if (PHP_SAPI !== 'cli' && isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $sessionTimeout) {
    session_unset();
    session_destroy();
    header('Location: ' . CF_BASE_URL . '/login.php?reason=timeout');
    exit;
}
if (PHP_SAPI !== 'cli') $_SESSION['last_activity'] = time();

// ── Upload directory (one folder per clinic; served only through file.php) ───
$__slug = $__tenant ? $__tenant['slug'] : '_platform';
define('UPLOAD_REL',  'src/uploads/' . $__slug);
define('UPLOAD_BASE', __DIR__ . '/../' . UPLOAD_REL);
if ($__tenant) {
    if (!is_dir(UPLOAD_BASE . '/patients'))  @mkdir(UPLOAD_BASE . '/patients',  0755, true);
    if (!is_dir(UPLOAD_BASE . '/summaries')) @mkdir(UPLOAD_BASE . '/summaries', 0755, true);
}

require_once __DIR__ . '/../src/NotificationService.php';

// ── Load Global Clinic Info ──────────────────────────────────────────────────
$GLOBALS['CLINIC'] = [
    'name' => $__tenant ? $__tenant['name'] : 'ClinicFlow',
    'address' => '',
    'phone' => '',
    'email' => '',
    'whatsapp' => '',
    'currency' => $__tenant ? $__tenant['currency'] : 'NGN'
];
if ($__tenant) try {
    $dbInit = new App\Database();
    $connInit = $dbInit->getConnection();
    $stmtInit = $connInit->query("SELECT setting_key, setting_value FROM clinic_settings");
    while ($row = $stmtInit->fetch(\PDO::FETCH_ASSOC)) {
        if ($row['setting_key'] === 'clinic_name' && $row['setting_value']) $GLOBALS['CLINIC']['name'] = $row['setting_value'];
        if ($row['setting_key'] === 'clinic_address') $GLOBALS['CLINIC']['address'] = $row['setting_value'];
        if ($row['setting_key'] === 'clinic_phone') $GLOBALS['CLINIC']['phone'] = $row['setting_value'];
        if ($row['setting_key'] === 'clinic_email') $GLOBALS['CLINIC']['email'] = $row['setting_value'];
        if ($row['setting_key'] === 'clinic_whatsapp') $GLOBALS['CLINIC']['whatsapp'] = $row['setting_value'];
        if ($row['setting_key'] === 'currency_symbol') $GLOBALS['CLINIC']['currency'] = $row['setting_value'];
    }
} catch (\Throwable $e) {}

// ── Audit Log helper ─────────────────────────────────────────────────────────
function auditLog(PDO $conn, int $userId, string $action, string $targetType, int $targetId, array $details = []): void {
    try {
        $ip   = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $detailsJson = !empty($details) ? json_encode($details) : null;
        $stmt = $conn->prepare(
            "INSERT INTO audit_logs (user_id, action, target_type, target_id, details, ip_address) VALUES (?,?,?,?,?,?)"
        );
        $stmt->execute([$userId, $action, $targetType, $targetId, $detailsJson, $ip]);
    } catch (\Throwable $e) {
        // Non-fatal — never crash for audit logging
    }
}
