<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('lab');
use App\Database;

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['staff', 'admin'])) {
    die('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new Database();
    $conn = $db->getConnection();
    
    $labId = (int)($_POST['lab_order_id'] ?? 0);
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $notes = trim($_POST['result_notes'] ?? '');
    $userId = (int)$_SESSION['user_id'];

    if ($labId <= 0 || $patientId <= 0) {
        die('Missing required fields');
    }

    try {
        $conn->beginTransaction();

        // Handle optional file upload
        if (!empty($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['attachment'];
            $allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif'];
            $mime = mime_content_type($file['tmp_name']);
            
            if (in_array($mime, $allowed) && $file['size'] <= 10 * 1024 * 1024) {
                $dir = UPLOAD_BASE . "/patients/{$patientId}/";
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                
                $ext = match($mime) { 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', default => 'bin' };
                $fileName = uniqid("lab_{$labId}_") . ".{$ext}";
                $filePath = $dir . $fileName;

                if (move_uploaded_file($file['tmp_name'], $filePath)) {
                    $relPath = UPLOAD_REL . "/patients/{$patientId}/{$fileName}";
                    $stmt = $conn->prepare("INSERT INTO patient_attachments (patient_id, uploaded_by, file_name, file_path, file_type, file_size) VALUES (?,?,?,?,?,?)");
                    $stmt->execute([$patientId, $userId, "Lab Result: " . $file['name'], $relPath, 'lab_result', $file['size']]);
                }
            }
        }

        // Update lab order status
        $stmt = $conn->prepare("UPDATE lab_orders SET status = 'resulted', result_notes = ? WHERE id = ?");
        $stmt->execute([$notes, $labId]);
        
        auditLog($conn, $userId, 'process_lab_result', 'lab_order', $labId, ['notes' => $notes]);
        $conn->commit();
    } catch (\Exception $e) {
        $conn->rollBack();
        die('Error processing lab result: ' . $e->getMessage());
    }

    header("Location: ../staff/lab_processing.php?success=1");
    exit;
}
