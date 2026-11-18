<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$action = $_POST['action'] ?? '';

if ($action === 'update_settings') {
    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare("INSERT INTO clinic_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        
        $keys = [
            'clinic_name', 'clinic_address', 'clinic_phone', 'clinic_email', 'clinic_whatsapp',
            'opening_time', 'closing_time', 'total_rooms', 'emergency_contact', 'currency_symbol',
            'sms_enabled', 'sms_sender_name', 'sms_email', 'sms_password', 'sms_api_key',
            'email_enabled', 'email_host', 'email_username', 'email_password', 'email_port', 'email_sender'
        ];
        $changedKeys = [];
        foreach ($keys as $key) {
            if (isset($_POST[$key])) {
                $val = trim($_POST[$key]);
                $stmt->execute([$key, $val, $val]);
                if (str_contains($key, 'password') || str_contains($key, 'api_key')) {
                    $changedKeys[$key] = '***';
                } else {
                    $changedKeys[$key] = $val;
                }
            }
        }
        
        $conn->commit();
        auditLog($conn, $_SESSION['user_id'], 'update_settings', 'system', 0, ['settings' => $changedKeys]);
        header("Location: ../admin/settings.php?success=1");
    } catch (\Exception $e) {
        $conn->rollBack();
        header("Location: ../admin/settings.php?error=1");
    }
    exit;
}

if ($action === 'add_service') {
    $name = trim($_POST['name'] ?? '');
    $cat = $_POST['category'] ?? 'consultation';
    $price = (float)($_POST['price'] ?? 0);
    
    if ($name && $price >= 0) {
        $stmt = $conn->prepare("INSERT INTO services (name, category, price) VALUES (?, ?, ?)");
        $stmt->execute([$name, $cat, $price]);
        $newId = (int)$conn->lastInsertId();
        auditLog($conn, $_SESSION['user_id'], 'add_service', 'service', $newId, ['name' => $name, 'category' => $cat, 'price' => $price]);
    }
    header("Location: ../admin/settings.php?success=service");
    exit;
}

if ($action === 'toggle_service') {
    $id = (int)($_POST['service_id'] ?? 0);
    if ($id) {
        $stmt = $conn->prepare("UPDATE services SET is_active = NOT is_active WHERE id = ?");
        $stmt->execute([$id]);
        auditLog($conn, $_SESSION['user_id'], 'toggle_service', 'service', $id, []);
    }
    header("Location: ../admin/settings.php?success=service");
    exit;
}

if ($action === 'factory_reset') {
    try {
        $conn->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $tables_to_clear = [
            'appointments', 'billing', 'invoice_items', 'invoices', 
            'lab_orders', 'messages', 'ocular_examinations', 
            'patient_attachments', 'patient_medical_history', 
            'patient_notification_prefs', 'patients', 'payments', 
            'prescriptions', 'queue_vitals', 'queues', 'visits',
            'password_resets', 'notification_logs'
        ];
        
        foreach($tables_to_clear as $table) {
            $conn->exec("TRUNCATE TABLE `$table`");
        }
        $conn->exec("SET FOREIGN_KEY_CHECKS = 1;");
        auditLog($conn, $_SESSION['user_id'], 'factory_reset', 'system', 0, ['tables_cleared' => implode(', ', $tables_to_clear)]);
    } catch (\Exception $e) {}
    header("Location: ../admin/settings.php?success=reset");
    exit;
}

header("Location: ../admin/settings.php");
exit;
