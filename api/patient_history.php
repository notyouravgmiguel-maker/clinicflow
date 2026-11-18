<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['doctor', 'admin'], true)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $patientId = (int)($_GET['patient_id'] ?? 0);
    if ($patientId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing patient_id']);
        exit;
    }

    $history = [
        'allergies' => '',
        'conditions' => '',
        'medications' => '',
        'surgeries' => '',
        'family_history' => '',
        'social_history' => ''
    ];

    try {
        $stmt = $conn->prepare('SELECT allergies, conditions, medications, surgeries, family_history, social_history FROM patient_medical_history WHERE patient_id = ?');
        $stmt->execute([$patientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $history = array_merge($history, $row);
        }
    } catch (PDOException $e) {
        // table may not exist yet
    }

    echo json_encode(['success' => true, 'history' => $history]);
    exit;
}

if ($method === 'POST') {
    if (($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    $patientId = (int)($_POST['patient_id'] ?? 0);
    if ($patientId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing patient_id']);
        exit;
    }

    $allergies = (string)($_POST['allergies'] ?? '');
    $conditions = (string)($_POST['conditions'] ?? '');
    $medications = (string)($_POST['medications'] ?? '');
    $surgeries = (string)($_POST['surgeries'] ?? '');
    $family = (string)($_POST['family_history'] ?? '');
    $social = (string)($_POST['social_history'] ?? '');

    try {
        $stmt = $conn->prepare("INSERT INTO patient_medical_history (patient_id, allergies, conditions, medications, surgeries, family_history, social_history)
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE allergies=VALUES(allergies), conditions=VALUES(conditions), medications=VALUES(medications), surgeries=VALUES(surgeries), family_history=VALUES(family_history), social_history=VALUES(social_history)");
        $stmt->execute([$patientId, $allergies, $conditions, $medications, $surgeries, $family, $social]);
        echo json_encode(['success' => true]);
        exit;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed']);
