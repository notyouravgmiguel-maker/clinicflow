<?php
require_once __DIR__ . '/../config/init.php';

use App\Database;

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

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        die('Missing id');
    }
    $stmt = $conn->prepare('DELETE FROM messages WHERE id = ?');
    $stmt->execute([$id]);
    redirect_back('../admin/messages.php');
}

die('Unknown action');
