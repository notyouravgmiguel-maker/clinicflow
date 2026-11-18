<?php
/**
 * api/register_patient.php  —  New Patient Kiosk Registration
 * ─────────────────────────────────────────────────────────────────────────────
 * FLOW:
 *   1. Validate inputs
 *   2. Check for duplicate queue entry TODAY  →  fail fast (no DB writes yet)
 *   3. Find-or-create the patient record
 *   4. Find active doctor with shortest queue
 *   5. Insert queue entry
 *   6. Commit transaction
 *   7. Send confirmation email (non-fatal if it fails)
 * ─────────────────────────────────────────────────────────────────────────────
 */

require_once __DIR__ . '/../config/init.php';

use App\Database;
require_once __DIR__ . '/../src/NotificationService.php';

header('Content-Type: application/json');

// ── Guard: POST only ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

// ── Input collection & sanitisation ──────────────────────────────────────────
$firstName = trim($_POST['first_name'] ?? '');
$lastName  = trim($_POST['last_name']  ?? '');
$email     = trim($_POST['email']      ?? '');
$phone     = trim($_POST['phone']      ?? '');
$dob       = trim($_POST['dob']        ?? '');

// ── Input validation ──────────────────────────────────────────────────────────
$errors = [];
if (!$firstName)                         $errors[] = 'First name is required.';
if (!$lastName)                          $errors[] = 'Last name is required.';
if (!$phone)                             $errors[] = 'Phone number is required.';
if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is invalid.';

if ($errors) {
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// ── Database ──────────────────────────────────────────────────────────────────
$db   = new Database();
$conn = $db->getConnection();

try {
    $conn->beginTransaction();

    // ── STEP 1: Find-or-create the patient ───────────────────────────────────
    // Check if phone or email already exists
    if (!empty($email)) {
        $stmt = $conn->prepare("SELECT id, phone, email FROM patients WHERE phone = ? OR email = ? LIMIT 1");
        $stmt->execute([$phone, $email]);
    } else {
        $stmt = $conn->prepare("SELECT id, phone, email FROM patients WHERE phone = ? LIMIT 1");
        $stmt->execute([$phone]);
    }
    $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($existing) {
        $conn->rollBack();
        
        if ($existing['phone'] === $phone) {
            echo json_encode(['success' => false, 'message' => 'This phone number is already registered. Please use the "Returning Patient" check-in instead.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'This email address is already registered. Please use the "Returning Patient" check-in instead.']);
        }
        exit;
    } else {
        // ── Brand new patient record ──────────────────────────────────────────
        $stmt = $conn->prepare(
            "INSERT INTO patients (first_name, last_name, email, phone, dob, last_visit)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
        );
        $stmt->execute([$firstName, $lastName, $email, $phone, $dob ?: null]);
        $patientId   = (int)$conn->lastInsertId();
        $isNewRecord = true;

        // Auto-create a notification-prefs row so downstream code never has to
        // worry about a missing row.
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO patient_notification_prefs (patient_id) VALUES (?)"
        );
        $stmt->execute([$patientId]);
    }

    // ── STEP 2: Duplicate queue check (fail BEFORE doctor assignment) ─────────
    // Check if this patient already has an active queue entry for today.
    $stmt = $conn->prepare(
        "SELECT id FROM queues
         WHERE patient_id = ?
           AND DATE(created_at) = CURRENT_DATE()
           AND status IN ('waiting', 'in-consultation')
         LIMIT 1"
    );
    $stmt->execute([$patientId]);
    if ($stmt->fetch()) {
        // Roll back any UPDATE we may have done above before throwing
        $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'You are already checked in and waiting in the queue for today.'
        ]);
        exit;
    }

    // ── STEP 3: Find the active doctor with the shortest queue ────────────────
    // Only counts 'waiting' and 'in-consultation' entries (not 'done').
    $stmt = $conn->prepare("
        SELECT u.id, u.name, COUNT(q.id) AS queue_length
        FROM   users u
        LEFT JOIN queues q
               ON u.id = q.doctor_id
              AND q.status IN ('waiting', 'in-consultation')
        WHERE  u.role = 'doctor'
          AND  u.is_active = 1
          AND  u.is_system = 0
        GROUP  BY u.id, u.name
        ORDER  BY queue_length ASC
        LIMIT  1
    ");
    $stmt->execute();
    $doctor = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$doctor) {
        throw new \Exception('No active doctors are available right now. Please speak to front desk staff.');
    }

    $doctorId     = (int)$doctor['id'];
    $doctorName   = $doctor['name'];
    $queueLength  = (int)$doctor['queue_length'];
    $estimatedTime = $queueLength * 20; // 20 minutes per patient ahead

    // ── STEP 4: Add patient to queue ──────────────────────────────────────────
    $stmt = $conn->prepare(
        "INSERT INTO queues (patient_id, doctor_id, status, priority, estimated_time)
         VALUES (?, ?, 'waiting', 'routine', ?)"
    );
    $stmt->execute([$patientId, $doctorId, $estimatedTime]);
    $queueId = (int)$conn->lastInsertId();

    // ── STEP 5: Commit ────────────────────────────────────────────────────────
    $conn->commit();

    // ── Success response ──────────────────────────────────────────────────────
    $response = [
        'success'        => true,
        'message'        => 'Successfully registered.',
        'is_new_record'  => $isNewRecord,
        'doctor'         => $doctorName,
        'queue_length'   => $queueLength,
        'estimated_time' => $estimatedTime,
        'email_sent'     => !empty($email),
    ];
    
    // Flush response to client to prevent hanging
    if(ob_get_level()) ob_end_clean();
    header("Connection: close");
    ignore_user_abort(true);
    ob_start();
    echo json_encode($response);
    $size = ob_get_length();
    header("Content-Length: $size");
    ob_end_flush();
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    // ── STEP 6: Send confirmation email and SMS (non-fatal) ───────────────────────────
    $msg = "Welcome {$firstName}, you are registered and checked in. Doctor: {$doctorName}. Queue ahead: {$queueLength}. Est wait: {$estimatedTime} mins.";
    if (!empty($phone)) {
        \App\NotificationService::sendSMS($phone, $msg, $patientId, $conn);
    }
    if (!empty($email)) {
        \App\NotificationService::sendQueueConfirmation($email, $firstName . ' ' . $lastName, $doctorName, $queueLength, $estimatedTime, $patientId, $conn);
    }

} catch (\Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('[register_patient] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
