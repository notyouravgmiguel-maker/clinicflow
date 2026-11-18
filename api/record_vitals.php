<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['staff', 'admin'], true)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$queueId = (int)($_POST['queue_id'] ?? 0);
$bp = trim((string)($_POST['blood_pressure'] ?? ''));
$temp = $_POST['temperature'] ?? null;
$weight = $_POST['weight'] ?? null;
$pulse = $_POST['pulse'] ?? null;

if ($queueId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing queue_id']);
    exit;
}

$tempVal = ($temp === null || $temp === '') ? null : (float)$temp;
$weightVal = ($weight === null || $weight === '') ? null : (float)$weight;
$pulseVal = ($pulse === null || $pulse === '') ? null : (int)$pulse;
$bpVal = ($bp === '') ? null : $bp;

$db = new Database();
$conn = $db->getConnection();
$recordedBy = (int)$_SESSION['user_id'];

try {
    // Ensure queue exists and is not done
    $stmt = $conn->prepare("SELECT id FROM queues WHERE id = ? AND status IN ('waiting','in-consultation') LIMIT 1");
    $stmt->execute([$queueId]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Queue not found or not active']);
        exit;
    }

    $stmt = $conn->prepare('INSERT INTO queue_vitals (queue_id, recorded_by, blood_pressure, temperature, weight, pulse) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$queueId, $recordedBy, $bpVal, $tempVal, $weightVal, $pulseVal]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
