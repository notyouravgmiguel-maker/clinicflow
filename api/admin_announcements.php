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

if ($action === 'create') {
    $title = trim((string)($_POST['title'] ?? ''));
    $body = trim((string)($_POST['body'] ?? ''));
    $active = isset($_POST['is_active']) ? 1 : 0;

    if ($title === '' || $body === '') {
        die('Missing fields');
    }

    $stmt = $conn->prepare('INSERT INTO announcements (title, body, is_active) VALUES (?, ?, ?)');
    $stmt->execute([$title, $body, $active]);
    redirect_back('../admin/announcements.php');
}

if ($action === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        die('Missing id');
    }
    $stmt = $conn->prepare('UPDATE announcements SET is_active = NOT is_active WHERE id = ?');
    $stmt->execute([$id]);
    redirect_back('../admin/announcements.php');
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        die('Missing id');
    }
    $stmt = $conn->prepare('DELETE FROM announcements WHERE id = ?');
    $stmt->execute([$id]);
    redirect_back('../admin/announcements.php');
}

die('Unknown action');
