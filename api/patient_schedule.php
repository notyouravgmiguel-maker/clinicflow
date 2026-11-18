<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$patientId = (int)($_POST['patient_id'] ?? 0);
$appointmentDateRaw = trim((string)($_POST['appointment_date'] ?? ''));
$clinicalNotes = (string)($_POST['clinical_notes'] ?? '');

if ($patientId <= 0 || $appointmentDateRaw === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // Accept both "YYYY-MM-DD HH:MM" and ISO-ish formats.
    $dt = new DateTime($appointmentDateRaw);
    $appointmentDate = $dt->format('Y-m-d H:i:s');
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid appointment_date']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare('INSERT INTO appointments (patient_id, doctor_id, appointment_date, clinical_notes) VALUES (?, ?, ?, ?)');
    $stmt->execute([$patientId, $doctorId, $appointmentDate, $clinicalNotes]);

    require_once __DIR__ . '/../src/NotificationService.php';
    $stmtPat = $conn->prepare("SELECT phone, email FROM patients WHERE id = ?");
    $stmtPat->execute([$patientId]);
    $pat = $stmtPat->fetch(PDO::FETCH_ASSOC);
    if ($pat) {
        $dateFormatted = date('M j, Y \a\t g:i A', strtotime($appointmentDate));
        $msg = "A new appointment has been scheduled for you on {$dateFormatted}.";
        if (!empty($pat['phone'])) {
            \App\NotificationService::sendSMS($pat['phone'], $msg, $patientId, $conn);
        }
        if (!empty($pat['email'])) {
            $html = \App\NotificationService::buildEmailBody("Patient", "Appointment Scheduled", "<p>{$msg}</p>");
            \App\NotificationService::sendEmail($pat['email'], "Patient", "Appointment Scheduled", $html, $patientId, $conn);
        }
    }

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
