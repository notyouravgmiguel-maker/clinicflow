<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['doctor', 'staff', 'admin'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db      = new Database();
$conn    = $db->getConnection();
$userId  = (int)$_SESSION['user_id'];

header('Content-Type: application/json');

// ── GET: list attachments ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $patientId = (int)($_GET['patient_id'] ?? 0);
    if (!$patientId) { echo json_encode(['success' => false, 'message' => 'Missing patient_id']); exit; }

    $stmt = $conn->prepare("
        SELECT a.id, a.file_name, a.file_type, a.file_size, a.created_at,
               u.name AS uploaded_by_name
        FROM patient_attachments a
        JOIN users u ON u.id = a.uploaded_by
        WHERE a.patient_id = ?
        ORDER BY a.created_at DESC
    ");
    $stmt->execute([$patientId]);
    $files = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'files' => $files]);
    exit;
}

// ── POST: upload ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $fileType  = $_POST['file_type'] ?? 'other';

    if (!$patientId || empty($_FILES['attachment'])) {
        echo json_encode(['success' => false, 'message' => 'Missing fields']); exit;
    }

    $allowed     = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif'];
    $maxSize     = 10 * 1024 * 1024; // 10 MB
    $file        = $_FILES['attachment'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Upload error']); exit;
    }
    if ($file['size'] > $maxSize) {
        echo json_encode(['success' => false, 'message' => 'File too large (max 10 MB)']); exit;
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Only PDF, JPEG, PNG allowed']); exit;
    }

    $dir = UPLOAD_BASE . "/patients/{$patientId}/";
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $ext      = match($mime) { 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', default => 'bin' };
    $safeName = preg_replace('/[^a-z0-9_\-]/i', '_', pathinfo($file['name'], PATHINFO_FILENAME));
    $fileName = uniqid("{$safeName}_") . ".{$ext}";
    $filePath = $dir . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $filePath)) {
        echo json_encode(['success' => false, 'message' => 'Failed to save file']); exit;
    }

    $validTypes = ['xray', 'lab_result', 'referral', 'prescription', 'other'];
    if (!in_array($fileType, $validTypes)) $fileType = 'other';

    $relPath = UPLOAD_REL . "/patients/{$patientId}/{$fileName}";
    $stmt = $conn->prepare(
        "INSERT INTO patient_attachments (patient_id, uploaded_by, file_name, file_path, file_type, file_size) VALUES (?,?,?,?,?,?)"
    );
    $stmt->execute([$patientId, $userId, $file['name'], $relPath, $fileType, $file['size']]);
    $attachId = (int)$conn->lastInsertId();

    auditLog($conn, $userId, 'upload_attachment', 'patient', $patientId, [
        'file_name' => $file['name'],
        'file_type' => $fileType
    ]);
    echo json_encode(['success' => true, 'attachment_id' => $attachId, 'file_name' => $file['name']]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request']);
