<?php
/**
 * Serves a patient attachment to signed-in staff of the owning clinic only.
 * Upload folders are blocked from direct web access (src/uploads/.htaccess),
 * so files can never be fetched by guessing a URL or from another clinic.
 */
require_once __DIR__ . '/config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['doctor', 'staff', 'admin'], true)) {
    http_response_code(403); exit('Unauthorized');
}
$id = (int)($_GET['id'] ?? 0);
$conn = (new Database())->getConnection();
$st = $conn->prepare('SELECT patient_id, file_name, file_path FROM patient_attachments WHERE id = ?');
$st->execute([$id]);
$a = $st->fetch(\PDO::FETCH_ASSOC);
if (!$a) { http_response_code(404); exit('Not found'); }

// Resolve and make sure the file sits inside THIS clinic's upload folder.
$base = realpath(UPLOAD_BASE);
$path = realpath(__DIR__ . '/' . $a['file_path']);
if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404); exit('File missing');
}
auditLog($conn, (int)$_SESSION['user_id'], 'view_attachment', 'patient', (int)$a['patient_id'], ['attachment_id' => $id]);

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/gif'], true)) $mime = 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $a['file_name']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
