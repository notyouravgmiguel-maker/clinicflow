<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$peerId = (int)($_GET['staff_id'] ?? 0);
if ($peerId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing recipient id']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND role IN ('staff', 'doctor') AND is_active = 1 AND id != ?");
    $stmt->execute([$peerId, $doctorId]);
    if (!$stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid recipient']);
        exit;
    }

    $stmt = $conn->prepare(
        "SELECT m.id, m.sender_id, m.recipient_id, m.body, m.created_at
         FROM messages m
         WHERE (m.sender_id = ? AND m.recipient_id = ?)
            OR (m.sender_id = ? AND m.recipient_id = ?)
         ORDER BY m.created_at DESC
         LIMIT 30"
    );
    $stmt->execute([$doctorId, $peerId, $peerId, $doctorId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $messages = array_reverse($messages);

    echo json_encode(['success' => true, 'messages' => $messages, 'me' => $doctorId]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
