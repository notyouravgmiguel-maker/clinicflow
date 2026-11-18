<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die("Unauthorized");
}

$db = new Database();
$conn = $db->getConnection();
$action = $_POST['action'] ?? '';

function redirect_back(string $fallback): void {
    $to = $_SERVER['HTTP_REFERER'] ?? $fallback;
    header("Location: " . $to);
    exit;
}

if ($action === 'add_doctor') {
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = password_hash($_POST['password'] ?? 'password', PASSWORD_DEFAULT);
    
    $stmt = $conn->prepare("INSERT INTO users (role, name, email, password, is_active) VALUES ('doctor', ?, ?, ?, 1)");
    try {
        $stmt->execute([$name, $email, $password]);
    } catch (\PDOException $e) {
        if ($e->getCode() == 23000) {
            die('Error: An account with this email already exists.');
        }
        throw $e;
    }
    $newId = (int)$conn->lastInsertId();
    auditLog($conn, $_SESSION['user_id'], 'add_user', 'user', $newId, ['role' => 'doctor', 'name' => $name, 'email' => $email]);
    header("Location: ../admin/dashboard.php");
    exit;
}

if ($action === 'toggle_doctor') {
    $doctorId = $_POST['doctor_id'];
    $stmt = $conn->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ? AND role = 'doctor'");
    $stmt->execute([$doctorId]);
    auditLog($conn, $_SESSION['user_id'], 'toggle_user_status', 'user', $doctorId, ['role' => 'doctor']);
    header("Location: ../admin/dashboard.php");
    exit;
}

if ($action === 'add_user') {
    $role = $_POST['role'] ?? 'doctor';
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $passwordRaw = (string)($_POST['password'] ?? 'password');
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if (!in_array($role, ['admin', 'doctor', 'staff'], true)) {
        die('Invalid role');
    }
    if ($name === '' || $email === '') {
        die('Missing required fields');
    }

    $password = password_hash($passwordRaw, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (role, name, email, phone, password, is_active) VALUES (?, ?, ?, ?, ?, ?)");
    try {
        $stmt->execute([$role, $name, $email, $phone, $password, $isActive]);
    } catch (\PDOException $e) {
        if ($e->getCode() == 23000) {
            die('Error: An account with this email already exists.');
        }
        throw $e;
    }
    $newId = (int)$conn->lastInsertId();
    auditLog($conn, $_SESSION['user_id'], 'add_user', 'user', $newId, ['role' => $role, 'name' => $name, 'email' => $email, 'phone' => $phone]);
    redirect_back('../admin/users.php');
}

if ($action === 'toggle_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) {
        die('Missing user_id');
    }
    if ($userId === (int)$_SESSION['user_id']) {
        die('Cannot disable your own account');
    }
    $stmt = $conn->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ?");
    $stmt->execute([$userId]);
    auditLog($conn, $_SESSION['user_id'], 'toggle_user_status', 'user', $userId, []);
    redirect_back('../admin/users.php');
}

if ($action === 'reset_password') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $passwordRaw = (string)($_POST['password'] ?? 'password');
    if ($userId <= 0) {
        die('Missing user_id');
    }
    $password = password_hash($passwordRaw, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->execute([$password, $userId]);
    auditLog($conn, $_SESSION['user_id'], 'reset_user_password', 'user', $userId, []);
    redirect_back('../admin/users.php');
}

if ($action === 'delete_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) die('Missing user_id');
    if ($userId === (int)$_SESSION['user_id']) die('Cannot delete your own account');
    
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    auditLog($conn, $_SESSION['user_id'], 'delete_user', 'user', $userId, []);
    redirect_back('../admin/users.php');
}

if ($action === 'delete_patient') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    if ($patientId <= 0) die('Missing patient_id');
    
    $stmt = $conn->prepare("DELETE FROM patients WHERE id = ?");
    $stmt->execute([$patientId]);
    auditLog($conn, $_SESSION['user_id'], 'delete_patient', 'patient', $patientId, []);
    header('Location: ../admin/patients.php');
    exit;
}

die('Unknown action');
