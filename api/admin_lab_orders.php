<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('lab');

use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die('Unauthorized');
}

$db = new Database();
$conn = $db->getConnection();
$action = $_POST['action'] ?? '';

function redirect_back() {
    $to = $_SERVER['HTTP_REFERER'] ?? '../admin/lab_orders.php';
    header('Location: ' . $to);
    exit;
}

if ($action === 'create') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId = (int)($_POST['doctor_id'] ?? 0);
    $testName = trim((string)($_POST['test_name'] ?? ''));
    
    if ($patientId > 0 && $doctorId > 0 && $testName !== '') {
        $stmt = $conn->prepare("INSERT INTO lab_orders (patient_id, doctor_id, test_name, status) VALUES (?, ?, ?, 'pending')");
        $stmt->execute([$patientId, $doctorId, $testName]);
    }
    redirect_back();
}

if ($action === 'toggle_status') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        // Toggles between 'pending' and 'resulted'
        $stmt = $conn->prepare("UPDATE lab_orders SET status = IF(IFNULL(status, 'pending') = 'pending', 'resulted', 'pending') WHERE id = ?");
        $stmt->execute([$id]);
    }
    redirect_back();
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM lab_orders WHERE id = ?");
        $stmt->execute([$id]);
    }
    redirect_back();
}

die('Unknown action');
