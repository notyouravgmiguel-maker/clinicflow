<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
use App\NotificationService;

$db = new Database();
$conn = $db->getConnection();

// Find patients whose birthday is today (matching month and day)
$stmt = $conn->query("SELECT id, first_name, last_name, email, phone FROM patients WHERE dob IS NOT NULL AND MONTH(dob) = MONTH(CURRENT_DATE()) AND DAY(dob) = DAY(CURRENT_DATE())");
$patients = $stmt->fetchAll(\PDO::FETCH_ASSOC);

$currentYear = (int)date('Y');

foreach ($patients as $p) {
    try {
        $stmt = $conn->prepare("SELECT birthday_enabled, birthday_last_sent_year, email_enabled, sms_enabled FROM patient_notification_prefs WHERE patient_id = ?");
        $stmt->execute([(int)$p['id']]);
        $prefs = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [
            'birthday_enabled' => 1,
            'birthday_last_sent_year' => null,
            'email_enabled' => 1,
            'sms_enabled' => 1
        ];
    } catch (\PDOException $e) {
        $prefs = [
            'birthday_enabled' => 1,
            'birthday_last_sent_year' => null,
            'email_enabled' => 1,
            'sms_enabled' => 1
        ];
    }

    if (empty($prefs['birthday_enabled'])) {
        continue;
    }
    if (!empty($prefs['birthday_last_sent_year']) && (int)$prefs['birthday_last_sent_year'] === $currentYear) {
        continue;
    }

    $msg = "Happy Birthday, {$p['first_name']}! Wishing you a wonderful day and a healthy year ahead from our Clinic Team.";

    $sentAny = false;
    if (!empty($prefs['sms_enabled']) && !empty($p['phone'])) {
        $ok = NotificationService::sendSMS($p['phone'], $msg);
        $sentAny = $sentAny || $ok;
        try {
            $stmt = $conn->prepare("INSERT INTO notification_logs (patient_id, type, channel, recipient, subject, body, status) VALUES (?, 'birthday', 'sms', ?, NULL, ?, ?)");
            $stmt->execute([(int)$p['id'], $p['phone'], $msg, $ok ? 'sent' : 'failed']);
        } catch (\PDOException $e) {}
    }
    if (!empty($prefs['email_enabled']) && !empty($p['email'])) {
        $subject = 'Happy Birthday!';
        $ok = NotificationService::sendEmail($p['email'], "{$p['first_name']} {$p['last_name']}", $subject, $msg);
        $sentAny = $sentAny || $ok;
        try {
            $stmt = $conn->prepare("INSERT INTO notification_logs (patient_id, type, channel, recipient, subject, body, status) VALUES (?, 'birthday', 'email', ?, ?, ?, ?)");
            $stmt->execute([(int)$p['id'], $p['email'], $subject, $msg, $ok ? 'sent' : 'failed']);
        } catch (\PDOException $e) {}
    }

    if ($sentAny) {
        try {
            $stmt = $conn->prepare("INSERT INTO patient_notification_prefs (patient_id, birthday_last_sent_year) VALUES (?, ?) ON DUPLICATE KEY UPDATE birthday_last_sent_year = VALUES(birthday_last_sent_year)");
            $stmt->execute([(int)$p['id'], $currentYear]);
        } catch (\PDOException $e) {}
    }
}

echo "Birthday cron executed successfully. Processed: " . count($patients) . " patients.\n";
