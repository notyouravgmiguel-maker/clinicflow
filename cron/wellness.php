<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
use App\NotificationService;

$db = new Database();
$conn = $db->getConnection();

// Find patients enrolled in wellness cadence and with a last_visit
$stmt = $conn->query("\
    SELECT p.id, p.first_name, p.last_name, p.email, p.phone, p.last_visit,
           pref.wellness_cadence, pref.wellness_last_sent, pref.email_enabled, pref.sms_enabled
    FROM patient_notification_prefs pref
    JOIN patients p ON pref.patient_id = p.id
    WHERE pref.wellness_cadence IN ('1-week','30-day')
      AND p.last_visit IS NOT NULL
");
$patients = $stmt->fetchAll(\PDO::FETCH_ASSOC);

foreach ($patients as $p) {
    $cadenceDays = $p['wellness_cadence'] === '1-week' ? 7 : 30;

    try {
        $lastSent = $p['wellness_last_sent'] ? new DateTime($p['wellness_last_sent']) : null;
    } catch (Exception $e) {
        $lastSent = null;
    }

    // If we already sent within the cadence window, skip
    if ($lastSent) {
        $threshold = (new DateTime())->modify('-' . $cadenceDays . ' days');
        if ($lastSent > $threshold) {
            continue;
        }
    }

    // Only send if last_visit is older than cadence
    try {
        $lastVisit = new DateTime($p['last_visit']);
    } catch (Exception $e) {
        continue;
    }
    $visitThreshold = (new DateTime())->modify('-' . $cadenceDays . ' days');
    if ($lastVisit > $visitThreshold) {
        continue;
    }

    $msg = "Hello {$p['first_name']}, this is a periodic wellness check-in from our Clinic Team. We hope you are doing well! If you need any medical assistance, feel free to drop by or schedule an appointment.";
    $sentAny = false;

    if (!empty($p['sms_enabled']) && !empty($p['phone'])) {
        $ok = NotificationService::sendSMS($p['phone'], $msg, (int)$p['id'], $conn);
        $sentAny = $sentAny || $ok;
        try {
            $stmt = $conn->prepare("INSERT INTO notification_logs (patient_id, type, channel, recipient, subject, body, status) VALUES (?, 'wellness', 'sms', ?, NULL, ?, ?)");
            $stmt->execute([(int)$p['id'], $p['phone'], $msg, $ok ? 'sent' : 'failed']);
        } catch (\PDOException $e) {}
    }

    if (!empty($p['email_enabled']) && !empty($p['email'])) {
        $subject = 'Wellness Check-in';
        $ok = NotificationService::sendEmail($p['email'], "{$p['first_name']} {$p['last_name']}", $subject, $msg);
        $sentAny = $sentAny || $ok;
        try {
            $stmt = $conn->prepare("INSERT INTO notification_logs (patient_id, type, channel, recipient, subject, body, status) VALUES (?, 'wellness', 'email', ?, ?, ?, ?)");
            $stmt->execute([(int)$p['id'], $p['email'], $subject, $msg, $ok ? 'sent' : 'failed']);
        } catch (\PDOException $e) {}
    }

    if ($sentAny) {
        try {
            $stmt = $conn->prepare("UPDATE patient_notification_prefs SET wellness_last_sent = NOW() WHERE patient_id = ?");
            $stmt->execute([(int)$p['id']]);
        } catch (\PDOException $e) {}
    }
}

echo "Wellness cron executed successfully. Processed: " . count($patients) . " patients.\n";
