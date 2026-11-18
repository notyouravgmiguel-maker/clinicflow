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
$clinicalNotes = trim((string)($_POST['clinical_notes'] ?? ''));

if ($patientId <= 0 || $clinicalNotes === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare('INSERT INTO visits (patient_id, doctor_id, visit_date, clinical_notes) VALUES (?, ?, NOW(), ?)');
    $stmt->execute([$patientId, $doctorId, $clinicalNotes]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
