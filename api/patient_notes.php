<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$patientId = (int)($_GET['patient_id'] ?? 0);
if ($patientId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing patient_id']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

try {
    $stmt = $conn->prepare(
        "SELECT v.visit_date, v.clinical_notes, u.name AS doctor_name
         FROM visits v
         JOIN users u ON v.doctor_id = u.id
         WHERE v.patient_id = ?
         ORDER BY v.visit_date DESC
         LIMIT 10"
    );
    $stmt->execute([$patientId]);
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'notes' => $notes]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
