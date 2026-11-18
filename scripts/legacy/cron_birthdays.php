<?php
/**
 * cron_birthdays.php
 * Run this script daily via Windows Task Scheduler or Cron to send birthday SMS and Emails.
 */

require_once __DIR__ . '/config/init.php';
require_once __DIR__ . '/src/NotificationService.php';

use App\Database;

// For command line execution or HTTP GET
if (php_sapi_name() !== 'cli' && !isset($_GET['token'])) {
    die("Unauthorized access."); // basic protection if accessed via browser without token
}

$db = new Database();
$conn = $db->getConnection();

echo "Starting Birthday Notification Job...\n";

// Find patients whose birthday is today (ignoring the year)
$stmt = $conn->query("
    SELECT id, first_name, last_name, phone, email, dob 
    FROM patients 
    WHERE dob IS NOT NULL 
      AND MONTH(dob) = MONTH(CURRENT_DATE()) 
      AND DAY(dob) = DAY(CURRENT_DATE())
");

$patients = $stmt->fetchAll(\PDO::FETCH_ASSOC);

if (count($patients) === 0) {
    echo "No birthdays today.\n";
    exit;
}

$sentCount = 0;
foreach ($patients as $pat) {
    $clinicName = $GLOBALS['CLINIC']['name'] ?? 'our clinic';
    $msg = "Happy Birthday {$pat['first_name']}! 🎉 Wishing you a wonderful day from all of us at {$clinicName}!";
    
    $success = false;
    if (!empty($pat['phone'])) {
        \App\NotificationService::sendSMS($pat['phone'], $msg, $pat['id'], $conn);
        $success = true;
    }
    
    if (!empty($pat['email'])) {
        $html = \App\NotificationService::buildEmailBody($pat['first_name'], "Happy Birthday!", "<p>{$msg}</p>");
        \App\NotificationService::sendEmail($pat['email'], $pat['first_name'] . ' ' . $pat['last_name'], "Happy Birthday!", $html, $pat['id'], $conn);
        $success = true;
    }
    
    if ($success) {
        $sentCount++;
    }
}

echo "Successfully sent birthday wishes to {$sentCount} patient(s).\n";
