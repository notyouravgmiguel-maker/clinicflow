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

$queueId = (int)($_POST['queue_id'] ?? 0);
if ($queueId <= 0) {
    die('Missing queue_id');
}

if ($action === 'reassign') {
    $doctorId = (int)($_POST['doctor_id'] ?? 0);
    if ($doctorId <= 0) {
        die('Missing doctor_id');
    }
    $stmt = $conn->prepare("UPDATE queues SET doctor_id = ? WHERE id = ?");
    $stmt->execute([$doctorId, $queueId]);
    redirect_back('../admin/queue.php');
}

if ($action === 'set_status') {
    $status = $_POST['status'] ?? '';
    if (!in_array($status, ['waiting','in-consultation','done'], true)) {
        die('Invalid status');
    }
    $stmt = $conn->prepare("UPDATE queues SET status = ? WHERE id = ?");
    $stmt->execute([$status, $queueId]);
    redirect_back('../admin/queue.php');
}

if ($action === 'force_complete') {
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare("SELECT patient_id, doctor_id FROM queues WHERE id = ?");
        $stmt->execute([$queueId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception('Queue not found');
        }

        $stmt = $conn->prepare("UPDATE queues SET status = 'done' WHERE id = ?");
        $stmt->execute([$queueId]);

        // store a minimal visit record so metrics stay consistent
        $stmt = $conn->prepare("INSERT INTO visits (patient_id, doctor_id, visit_date, clinical_notes) VALUES (?, ?, NOW(), ?)");
        $stmt->execute([(int)$row['patient_id'], (int)$row['doctor_id'], 'Force completed by admin']);

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollBack();
        die('Error: ' . $e->getMessage());
    }
    redirect_back('../admin/queue.php');
}

if ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM queues WHERE id = ?");
    $stmt->execute([$queueId]);
    redirect_back('../admin/queue.php');
}

die('Unknown action');
