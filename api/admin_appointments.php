<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;
require_once __DIR__ . '/../src/NotificationService.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die('Unauthorized');
}

$db = new Database();
$conn = $db->getConnection();
$action = $_POST['action'] ?? '';

function redirect_back(string $fallback): void {
    $to = $_SERVER['HTTP_REFERER'] ?? $fallback;
    header('Location: ' . $to);
    exit;
}

if ($action === 'create') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $doctorId = (int)($_POST['doctor_id'] ?? 0);
    $dateRaw = trim((string)($_POST['appointment_date'] ?? ''));
    $notes = (string)($_POST['clinical_notes'] ?? '');

    if ($patientId <= 0 || $doctorId <= 0 || $dateRaw === '') {
        die('Missing required fields');
    }

    try {
        $dt = new DateTime($dateRaw);
        $date = $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        die('Invalid appointment date');
    }

    $stmt = $conn->prepare('INSERT INTO appointments (patient_id, doctor_id, appointment_date, clinical_notes) VALUES (?, ?, ?, ?)');
    $stmt->execute([$patientId, $doctorId, $date, $notes]);

    $stmtPat = $conn->prepare("SELECT phone, email, first_name, last_name FROM patients WHERE id = ?");
    $stmtPat->execute([$patientId]);
    $pat = $stmtPat->fetch(PDO::FETCH_ASSOC);
    if ($pat) {
        $dateFormatted = date('M j, Y \a\t g:i A', strtotime($date));
        $msg = "A new appointment has been scheduled for you on {$dateFormatted}.";
        if (!empty($pat['phone'])) {
            \App\NotificationService::sendSMS($pat['phone'], $msg, $patientId, $conn);
        }
        if (!empty($pat['email'])) {
            $html = \App\NotificationService::buildEmailBody($pat['first_name'], "Appointment Scheduled", "<p>{$msg}</p>");
            \App\NotificationService::sendEmail($pat['email'], $pat['first_name'] . ' ' . $pat['last_name'], "Appointment Scheduled", $html, $patientId, $conn);
        }
    }

    redirect_back('../admin/appointments.php');
}

if ($action === 'reschedule') {
    $apptId = (int)($_POST['appointment_id'] ?? 0);
    $dateRaw = trim((string)($_POST['appointment_date'] ?? ''));
    if ($apptId <= 0 || $dateRaw === '') {
        die('Missing required fields');
    }

    try {
        $dt = new DateTime($dateRaw);
        $date = $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        die('Invalid appointment date');
    }

    $stmt = $conn->prepare('UPDATE appointments SET appointment_date = ? WHERE id = ?');
    $stmt->execute([$date, $apptId]);

    $stmtAppt = $conn->prepare("SELECT patient_id FROM appointments WHERE id = ?");
    $stmtAppt->execute([$apptId]);
    $patientId = $stmtAppt->fetchColumn();
    if ($patientId) {
        $stmtPat = $conn->prepare("SELECT phone, email, first_name, last_name FROM patients WHERE id = ?");
        $stmtPat->execute([$patientId]);
        $pat = $stmtPat->fetch(PDO::FETCH_ASSOC);
        if ($pat) {
            $dateFormatted = date('M j, Y \a\t g:i A', strtotime($date));
            $msg = "Your appointment has been rescheduled to {$dateFormatted}.";
            if (!empty($pat['phone'])) {
                \App\NotificationService::sendSMS($pat['phone'], $msg, $patientId, $conn);
            }
            if (!empty($pat['email'])) {
                $html = \App\NotificationService::buildEmailBody($pat['first_name'], "Appointment Rescheduled", "<p>{$msg}</p>");
                \App\NotificationService::sendEmail($pat['email'], $pat['first_name'] . ' ' . $pat['last_name'], "Appointment Rescheduled", $html, $patientId, $conn);
            }
        }
    }

    redirect_back('../admin/appointments.php');
}

if ($action === 'cancel') {
    $apptId = (int)($_POST['appointment_id'] ?? 0);
    if ($apptId <= 0) {
        die('Missing appointment id');
    }
    $stmt = $conn->prepare('DELETE FROM appointments WHERE id = ?');
    $stmt->execute([$apptId]);
    redirect_back('../admin/appointments.php');
}

die('Unknown action');
