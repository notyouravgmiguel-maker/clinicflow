<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
require_once __DIR__ . '/../src/NotificationService.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$target = $_POST['target'] ?? 'today';
$messageTemplate = $_POST['message'] ?? '';
$sendSms = isset($_POST['send_sms']);
$sendEmail = isset($_POST['send_email']);

if (empty($messageTemplate)) {
    echo json_encode(['success' => false, 'message' => 'Message body cannot be empty']);
    exit;
}

if (!$sendSms && !$sendEmail) {
    echo json_encode(['success' => false, 'message' => 'Select at least one channel (SMS or Email)']);
    exit;
}

// Build condition
$condition = "DATEDIFF(DATE_ADD(dob, INTERVAL YEAR(CURRENT_DATE) - YEAR(dob) + IF(DAYOFYEAR(CURRENT_DATE) > DAYOFYEAR(dob),1,0) YEAR), CURRENT_DATE) = 0";
if ($target === 'upcoming') {
    $condition = "DATEDIFF(DATE_ADD(dob, INTERVAL YEAR(CURRENT_DATE) - YEAR(dob) + IF(DAYOFYEAR(CURRENT_DATE) > DAYOFYEAR(dob),1,0) YEAR), CURRENT_DATE) <= 30";
}

$stmt = $conn->query("
    SELECT id, first_name, last_name, phone, email 
    FROM patients 
    WHERE dob IS NOT NULL AND $condition
");
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sentCount = 0;

foreach ($patients as $p) {
    $msg = str_replace('{name}', $p['first_name'], $messageTemplate);
    
    if ($sendSms && !empty($p['phone'])) {
        \App\NotificationService::sendSMS($p['phone'], $msg, $p['id'], $conn);
    }
    
    if ($sendEmail && !empty($p['email'])) {
        $html = \App\NotificationService::buildEmailBody($p['first_name'], "Happy Birthday!", "<p>{$msg}</p>");
        \App\NotificationService::sendEmail($p['email'], $p['first_name'] . ' ' . $p['last_name'], "Happy Birthday!", $html, $p['id'], $conn);
    }
    
    $sentCount++;
}

echo json_encode(['success' => true, 'sent' => $sentCount]);
