<?php
namespace App;

/**
 * NotificationService
 * ─────────────────────────────────────────────────────────────────────────────
 * Centralised place for all outbound notifications (email, SMS).
 *
 * Email is sent via PHPMailer using the SMTP credentials in config/init.php.
 * Every send attempt – success or failure – is written to `notification_logs`
 * so staff can audit what was delivered and when.
 *
 * SMTP settings are pulled from constants defined in config/init.php:
 *   SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM, SMTP_FROM_NAME
 *
 * SMS is stubbed out (disabled) but logs the intent.
 * ─────────────────────────────────────────────────────────────────────────────
 */

// Load PHPMailer — files live in /includes relative to project root
require_once __DIR__ . '/includes/PHPMailer.php';
require_once __DIR__ . '/includes/SMTP.php';
require_once __DIR__ . '/includes/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailerException;

class NotificationService
{
    public static string $lastError = '';

    // ──────────────────────────────────────────────────────────────────────────
    //  EMAIL
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Send a styled HTML email via PHPMailer / SMTP.
     *
     * @param string   $toEmail   Recipient address
     * @param string   $toName    Recipient display name
     * @param string   $subject   Email subject line
     * @param string   $bodyHtml  Pre-built HTML body (use buildEmailBody() helper)
     * @param int|null $patientId For audit logging (nullable for system emails)
     * @param \PDO|null $conn     DB connection for notification_logs (optional)
     *
     * @return bool  TRUE on success
     */
    public static function sendEmail(
        string $toEmail,
        string $toName,
        string $subject,
        string $bodyHtml,
        ?int   $patientId = null,
        ?\PDO  $conn      = null
    ): bool {
        $status  = 'failed';
        $success = false;
        self::$lastError = '';

        try {
            $mail = new PHPMailer(true); // true = throw exceptions

            $host = defined('SMTP_HOST') ? SMTP_HOST : '';
            $user = defined('SMTP_USER') ? SMTP_USER : '';
            $pass = defined('SMTP_PASS') ? SMTP_PASS : '';
            $port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;
            $fromAddr = defined('SMTP_FROM') ? SMTP_FROM : '';
            $fromName = $GLOBALS['CLINIC']['name'] ?? (defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'MedQueue Clinic');

            if ($conn) {
                $stmt = $conn->query("SELECT setting_key, setting_value FROM clinic_settings");
                $settings = [];
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $settings[$row['setting_key']] = $row['setting_value'];
                }
                if (!empty($settings['email_host'])) $host = $settings['email_host'];
                if (!empty($settings['email_username'])) $user = $settings['email_username'];
                if (!empty($settings['email_password'])) $pass = $settings['email_password'];
                if (!empty($settings['email_port'])) $port = (int)$settings['email_port'];
                if (!empty($settings['email_sender'])) $fromAddr = $settings['email_sender'];
                if (!empty($settings['clinic_name'])) $fromName = $settings['clinic_name'];
                
                if (($settings['email_enabled'] ?? '1') === '0') {
                    self::$lastError = "Email toggle is disabled in Settings.";
                    self::logNotification($conn, $patientId, 'email', $toEmail, $subject, $bodyHtml, 'disabled');
                    return false;
                }
            }

            // ── Server settings ──────────────────────────────────────────────
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $user;
            $mail->Password   = $pass;
            $mail->SMTPSecure = ($port == 465) ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $port;
            $mail->Timeout    = 10;
            
            // Allow sending from local WAMP without SSL cert errors
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true
                ]
            ];

            // ── Sender ───────────────────────────────────────────────────────
            $mail->setFrom($fromAddr, $fromName);
            $mail->addReplyTo($fromAddr, $fromName);

            // ── Recipient ────────────────────────────────────────────────────
            $mail->addAddress($toEmail, $toName);

            // ── Content ──────────────────────────────────────────────────────
            $mail->isHTML(true);
            $mail->CharSet  = 'UTF-8';
            $mail->Subject  = $subject;
            $mail->Body     = $bodyHtml;
            $mail->AltBody  = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml));

            $mail->send();
            $status  = 'sent';
            $success = true;

        } catch (MailerException $e) {
            self::$lastError = $e->getMessage();
            error_log("[NotificationService] PHPMailer error to {$toEmail}: " . $e->getMessage());
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            error_log("[NotificationService] Unexpected error: " . $e->getMessage());
        }

        // ── Audit trail ──────────────────────────────────────────────────────
        self::logNotification($conn, $patientId, 'email', $toEmail, $subject, $bodyHtml, $status);

        return $success;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  EMAIL TEMPLATE BUILDER
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Build a branded HTML email body.
     *
     * @param string $patientName  Patient's full name (used in greeting)
     * @param string $heading      Main heading text
     * @param string $bodyContent  Inner HTML content (paragraphs, lists, etc.)
     *
     * @return string  Complete HTML string ready for PHPMailer::Body
     */
    public static function buildEmailBody(
        string $patientName,
        string $heading,
        string $bodyContent
    ): string {
        $clinicName = $GLOBALS['CLINIC']['name'] ?? (defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'MedQueue Clinic');
        $year       = date('Y');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$heading}</title>
</head>
<body style="margin:0;padding:0;background:#f5f6fa;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;color:#3c4a42;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f6fa;padding:40px 0;">
  <tr><td>

    <!-- Logo / Header -->
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;padding-bottom:20px;">
      <tr>
        <td style="text-align:center;">
          <span style="font-size:26px;font-weight:700;color:#006c49;letter-spacing:-0.5px;">&#9829; {$clinicName}</span>
        </td>
      </tr>
    </table>

    <!-- Card -->
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.06);">

      <!-- Green top bar -->
      <tr><td style="background:linear-gradient(135deg,#006c49 0%,#00a86b 100%);padding:32px 36px;">
        <h1 style="margin:0;font-size:22px;font-weight:700;color:#ffffff;">{$heading}</h1>
      </td></tr>

      <!-- Body -->
      <tr><td style="padding:32px 36px;">
        <p style="margin:0 0 16px;">Hi <strong>{$patientName}</strong>,</p>
        {$bodyContent}
        <p style="margin:24px 0 0;color:#6c7a71;font-size:13px;">If you have any questions, please speak to our front desk staff.</p>
      </td></tr>

      <!-- Footer -->
      <tr><td style="background:#f2f4f6;padding:20px 36px;text-align:center;border-top:1px solid #e0e3e5;">
        <p style="margin:0;font-size:12px;color:#6c7a71;">&copy; {$year} {$clinicName}. All rights reserved.</p>
        <p style="margin:6px 0 0;font-size:11px;color:#bbcabf;">This is an automated message — please do not reply directly to this email.</p>
      </td></tr>

    </table>

  </td></tr>
</table>
</body>
</html>
HTML;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  READY-MADE EMAIL SCENARIOS
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Send a "Queue Registration Confirmation" email (New Patient or walk-in).
     */
    public static function sendQueueConfirmation(
        string $toEmail,
        string $patientName,
        string $doctorName,
        int    $queueLength,
        int    $estimatedTime,
        ?int   $patientId = null,
        ?\PDO  $conn      = null
    ): bool {
        $subject = 'You\'re in the Queue — MedQueue Clinic';
        $bodyContent = "
            <p>You have been successfully registered and added to the queue.</p>
            <table style='width:100%;border-collapse:collapse;margin:16px 0;'>
              <tr style='background:#f2f4f6;'>
                <td style='padding:10px 14px;border-radius:6px 0 0 0;font-weight:600;width:50%;'>Assigned Doctor</td>
                <td style='padding:10px 14px;border-radius:0 6px 0 0;color:#006c49;font-weight:700;'>{$doctorName}</td>
              </tr>
              <tr>
                <td style='padding:10px 14px;font-weight:600;'>People Ahead of You</td>
                <td style='padding:10px 14px;color:#006c49;font-weight:700;'>{$queueLength}</td>
              </tr>
              <tr style='background:#f2f4f6;'>
                <td style='padding:10px 14px;border-radius:0 0 0 6px;font-weight:600;'>Estimated Wait</td>
                <td style='padding:10px 14px;border-radius:0 0 6px 0;color:#006c49;font-weight:700;'>{$estimatedTime} minutes</td>
              </tr>
            </table>
            <p>Please take a seat in the waiting area. We will call your name when it's your turn.</p>";

        $html = self::buildEmailBody($patientName, 'You\'re Checked In!', $bodyContent);
        return self::sendEmail($toEmail, $patientName, $subject, $html, $patientId, $conn);
    }

    /**
     * Send a "Returning Patient Appointment" confirmation email.
     */
    public static function sendCheckinConfirmation(
        string $toEmail,
        string $patientName,
        string $doctorName,
        int    $queueLength,
        int    $estimatedTime,
        bool   $hadAppointment,
        ?int   $patientId = null,
        ?\PDO  $conn      = null
    ): bool {
        $subject  = 'Check-In Confirmed — MedQueue Clinic';
        $scenario = $hadAppointment
            ? '<p>We found your scheduled appointment for today and have checked you in.</p>'
            : '<p>You have been registered as a walk-in and assigned to the next available doctor.</p>';

        $bodyContent = "
            {$scenario}
            <table style='width:100%;border-collapse:collapse;margin:16px 0;'>
              <tr style='background:#f2f4f6;'>
                <td style='padding:10px 14px;border-radius:6px 0 0 0;font-weight:600;width:50%;'>Assigned Doctor</td>
                <td style='padding:10px 14px;border-radius:0 6px 0 0;color:#006c49;font-weight:700;'>{$doctorName}</td>
              </tr>
              <tr>
                <td style='padding:10px 14px;font-weight:600;'>People Ahead of You</td>
                <td style='padding:10px 14px;color:#006c49;font-weight:700;'>{$queueLength}</td>
              </tr>
              <tr style='background:#f2f4f6;'>
                <td style='padding:10px 14px;border-radius:0 0 0 6px;font-weight:600;'>Estimated Wait</td>
                <td style='padding:10px 14px;border-radius:0 0 6px 0;color:#006c49;font-weight:700;'>{$estimatedTime} minutes</td>
              </tr>
            </table>
            <p>Please take a seat in the waiting area. We will call your name when it's your turn.</p>";

        $html = self::buildEmailBody($patientName, 'Welcome Back!', $bodyContent);
        return self::sendEmail($toEmail, $patientName, $subject, $html, $patientId, $conn);
    }

    /**
     * Send a Password Reset 6-digit code.
     */
    public static function sendPasswordResetCode(
        string $toEmail,
        string $userName,
        string $resetCode,
        ?\PDO  $conn = null
    ): bool {
        $subject = 'Password Reset Request — MedQueue Clinic';
        
        $bodyContent = "
            <p>You recently requested to reset your password for your MedQueue Clinic account.</p>
            <p>Your 6-digit password reset code is:</p>
            <div style='text-align: center; margin: 30px 0;'>
                <span style='background-color: #e0e3e5; color: #006c49; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block; font-size: 24px; letter-spacing: 4px;'>{$resetCode}</span>
            </div>
            <p>This code will expire in 15 minutes. If you did not request a password reset, please ignore this email or contact support if you have concerns.</p>";

        $html = self::buildEmailBody($userName, 'Password Reset', $bodyContent);
        return self::sendEmail($toEmail, $userName, $subject, $html, null, $conn);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  SMS  (stubbed — enable when a real SMS gateway is configured)
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Send an SMS notification.
     * Uses the MultiTexter API based on clinic_settings.
     */
    public static function sendSMS(
        string $to,
        string $messageBody,
        ?int   $patientId = null,
        ?\PDO  $conn      = null
    ): bool {
        $status  = 'failed';
        $success = false;
        self::$lastError = '';

        try {
            if (!$conn) {
                throw new \Exception("Database connection required to fetch SMS settings.");
            }

            $settings = [];
            $stmt = $conn->query("SELECT setting_key, setting_value FROM clinic_settings");
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }

            if (($settings['sms_enabled'] ?? '1') === '0') {
                self::$lastError = "SMS toggle is disabled in Settings.";
                self::logNotification($conn, $patientId, 'sms', $to, null, $messageBody, 'disabled');
                return false;
            }

            $email = $settings['sms_email'] ?? '';
            $password = $settings['sms_password'] ?? '';
            $apiKey = $settings['sms_api_key'] ?? '';
            $senderName = substr(trim($settings['sms_sender_name'] ?? 'ClinicFlow'), 0, 11);
            if (empty($senderName)) {
                $senderName = 'ClinicFlow';
            }

            if (empty($apiKey) && (empty($email) || empty($password))) {
                self::$lastError = "SMS API Key or Email/Password missing.";
                error_log("[NotificationService] SMS API Key or Email/Password missing.");
                self::logNotification($conn, $patientId, 'sms', $to, null, $messageBody, 'missing_credentials');
                return false;
            }

            $recipients = preg_replace('/[^0-9]/', '', $to);
            
            // Format 080... to 23480...
            if (strlen($recipients) === 11 && strpos($recipients, '0') === 0) {
                $recipients = '234' . substr($recipients, 1);
            } elseif (strlen($recipients) === 10) {
                // Format 803... to 234803... (if they omitted the leading zero)
                $recipients = '234' . $recipients;
            }

            $data = [
                "message" => $messageBody, 
                "sender_name" => $senderName,
                "recipients" => $recipients,
                "forcednd" => "1"
            ];
            
            if (!empty($email) && !empty($password)) {
                $data["email"] = $email;
                $data["password"] = $password;
            }
            
            $data_string = json_encode($data);
            $endpoint = empty($apiKey) ? 'https://app.multitexter.com/v2/app/sms' : 'https://app.multitexter.com/v2/app/sendsms';
            
            $ch = curl_init($endpoint);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            
            $headers = ['Content-Type: application/json', 'Content-Length: ' . strlen($data_string)];
            if (!empty($apiKey)) {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $result = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            
            if ($result) {
                $res = json_decode($result, true);
                if (isset($res['status']) && $res['status'] == 1) {
                    $status = 'sent';
                    $success = true;
                } else {
                    self::$lastError = "SMS API Response Error: " . $result;
                    error_log("[NotificationService] SMS API Response Error: " . $result);
                }
            } else {
                self::$lastError = "SMS cURL Error: " . ($err ?: 'Unreachable');
                error_log("[NotificationService] SMS cURL Error: " . ($err ?: 'Unreachable'));
            }
        } catch (\Throwable $e) {
            self::$lastError = "SMS Exception: " . $e->getMessage();
            error_log("[NotificationService] SMS Exception: " . $e->getMessage());
        }

        self::logNotification($conn, $patientId, 'sms', $to, null, $messageBody, $status);
        return $success;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  PRIVATE HELPERS
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Write a notification attempt to the notification_logs table.
     * Fails silently — never let logging crash the main flow.
     */
    private static function logNotification(
        ?\PDO  $conn,
        ?int   $patientId,
        string $type,
        string $recipient,
        ?string $subject,
        string $body,
        string $status
    ): void {
        if (!$conn) return;
        try {
            $stmt = $conn->prepare(
                "INSERT INTO notification_logs (patient_id, type, channel, recipient, subject, body, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$patientId, $type, $type === 'sms' ? 'sms' : 'email', $recipient, $subject, substr($body, 0, 5000), $status]);
        } catch (\Throwable $e) {
            error_log("[NotificationService] Failed to write notification_log: " . $e->getMessage());
        }
    }
}
