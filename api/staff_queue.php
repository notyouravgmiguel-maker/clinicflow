<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['staff', 'admin'], true)) {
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

$queueId = (int)($_POST['queue_id'] ?? 0);
if ($queueId <= 0) {
    die('Missing queue_id');
}

if ($action === 'set_priority') {
    $priority = $_POST['priority'] ?? 'routine';
    if (!in_array($priority, ['routine','urgent','emergency'], true)) {
        die('Invalid priority');
    }
    try {
        $stmt = $conn->prepare("UPDATE queues SET priority = ? WHERE id = ? AND status IN ('waiting','in-consultation')");
        $stmt->execute([$priority, $queueId]);
    } catch (\PDOException $e) {
        // If the column doesn't exist yet, don't hard-fail the dashboard flow.
    }
    redirect_back('../staff/dashboard.php');
}

if ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM queues WHERE id = ?");
    $stmt->execute([$queueId]);
    redirect_back('../staff/dashboard.php');
}

if ($action === 'force_complete') {
    $stmt = $conn->prepare("UPDATE queues SET status = 'done' WHERE id = ?");
    $stmt->execute([$queueId]);
    redirect_back('../staff/dashboard.php');
}

die('Unknown action');
