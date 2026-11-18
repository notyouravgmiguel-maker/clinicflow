<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
use App\NotificationService;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die("Unauthorized");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $sendSms = !empty($_POST['send_sms']);
    $sendEmail = !empty($_POST['send_email']);
    $subject = trim($_POST['subject'] ?? 'Clinic Notification');
    $message = trim($_POST['message'] ?? '');

    if ($patientId <= 0 || empty($message) || (!$sendSms && !$sendEmail)) {
        header("Location: ../admin/send_message.php?error=1");
        exit;
    }

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare("SELECT first_name, last_name, phone, email FROM patients WHERE id = ?");
    $stmt->execute([$patientId]);
    $patient = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$patient) {
        header("Location: ../admin/send_message.php?error=1");
        exit;
    }

    $success = false;

    if ($sendSms && !empty($patient['phone'])) {
        if (NotificationService::sendSMS($patient['phone'], $message, $patientId, $conn)) {
            $success = true;
        }
    }

    if ($sendEmail && !empty($patient['email'])) {
        $html = NotificationService::buildEmailBody($patient['first_name'], $subject, "<p>" . nl2br(htmlspecialchars($message)) . "</p>");
        if (NotificationService::sendEmail($patient['email'], $patient['first_name'] . ' ' . $patient['last_name'], $subject, $html, $patientId, $conn)) {
            $success = true;
        }
    }

    header("Location: ../admin/send_message.php?" . ($success ? "success=1" : "error=1"));
    exit;
}
