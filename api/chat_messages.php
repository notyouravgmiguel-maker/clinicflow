<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && empty($_SESSION['is_system']))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$peerId = (int)($_GET['doctor_id'] ?? 0);
if ($peerId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing peer id']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$staffId = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND is_active = 1 AND id != ?");
    $stmt->execute([$peerId, $staffId]);
    if (!$stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid peer']);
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
    $stmt->execute([$staffId, $peerId, $peerId, $staffId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $messages = array_reverse($messages);

    echo json_encode(['success' => true, 'messages' => $messages, 'me' => $staffId]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
