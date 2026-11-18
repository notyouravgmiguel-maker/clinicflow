<?php
namespace App;

require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../src/includes/Exception.php';
require_once __DIR__ . '/../src/includes/PHPMailer.php';
require_once __DIR__ . '/../src/includes/SMTP.php';

class Notifications {
    private $db;
    public $lastError = "";

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    public function sendSms($recipients, $message) {
        $this->lastError = "";
        $success = \App\NotificationService::sendSMS($recipients, $message, null, $this->db);
        if (!$success) {
            $this->lastError = \App\NotificationService::$lastError ?: "SMS failed (disabled, missing credentials, or gateway error).";
        }
        return $success;
    }

    public function sendEmail($to, $subject, $body) {
        $this->lastError = "";
        $html = \App\NotificationService::buildEmailBody("User", $subject, "<p>" . nl2br(htmlspecialchars($body)) . "</p>");
        $success = \App\NotificationService::sendEmail($to, "User", $subject, $html, null, $this->db);
        if (!$success) {
            $this->lastError = \App\NotificationService::$lastError ?: "Email failed (disabled, missing credentials, or SMTP error).";
        }
        return $success;
    }
}
