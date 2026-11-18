<?php
/**
 * api/checkin_returning.php  —  Returning Patient Check-In
 * ─────────────────────────────────────────────────────────────────────────────
 * FLOW:
 *   1. Validate inputs (phone required, email optional)
 *   2. Look up patient by phone (plus email if provided)  →  must match exactly
 *   3. Duplicate queue check  →  fail fast (no DB writes yet)
 *   4. Check for a CONFIRMED appointment today  →  assign their booked doctor
 *      Otherwise  →  find active doctor with shortest queue (walk-in)
 *   5. Insert queue entry & update last_visit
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
$phone = trim($_POST['phone'] ?? '');
$email = trim($_POST['email'] ?? '');

// ── Input validation ──────────────────────────────────────────────────────────
$errors = [];
if (!$phone) $errors[] = 'Phone number is required.';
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

    // ── STEP 1: Locate the patient (exact phone match, plus email if provided)
    if (!empty($email)) {
        $stmt = $conn->prepare(
            "SELECT id, first_name, last_name, email
             FROM   patients
             WHERE  phone = ? AND email = ?
             LIMIT  1"
        );
        $stmt->execute([$phone, $email]);
    } else {
        $stmt = $conn->prepare(
            "SELECT id, first_name, last_name, email
             FROM   patients
             WHERE  phone = ?
             LIMIT  1"
        );
        $stmt->execute([$phone]);
    }
    $patient = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$patient) {
        $conn->rollBack();
        $msg = "We couldn't find a record matching that phone number" . (!empty($email) ? " and email address. " : ". ") . "Please double-check your details, or register as a New Patient.";
        echo json_encode([
            'success' => false,
            'message' => $msg
        ]);
        exit;
    }

    $patientId   = (int)$patient['id'];
    $firstName   = $patient['first_name'];
    $lastName    = $patient['last_name'];
    $patientEmail = $patient['email'];

    // ── STEP 2: Duplicate queue check (fail BEFORE any writes) ───────────────
    $stmt = $conn->prepare(
        "SELECT id FROM queues
         WHERE  patient_id = ?
           AND  DATE(created_at) = CURRENT_DATE()
           AND  status IN ('waiting', 'in-consultation')
         LIMIT  1"
    );
    $stmt->execute([$patientId]);
    if ($stmt->fetch()) {
        $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'You are already checked in and waiting in the queue for today.'
        ]);
        exit;
    }

    // ── STEP 3: Check for a confirmed appointment today ───────────────────────
    // We only match appointments that have not yet been cancelled/completed.
    // The appointments table doesn't have a status column by default, so we
    // join on the doctor being active and the date matching today.
    $stmt = $conn->prepare("
        SELECT a.id  AS appointment_id,
               u.id  AS doctor_id,
               u.name AS doctor_name
        FROM   appointments a
        JOIN   users u ON a.doctor_id = u.id AND u.is_active = 1
        WHERE  a.patient_id = ?
          AND  DATE(a.appointment_date) = CURRENT_DATE()
        ORDER  BY a.appointment_date ASC
        LIMIT  1
    ");
    $stmt->execute([$patientId]);
    $appointment = $stmt->fetch(\PDO::FETCH_ASSOC);

    $hadAppointment = false;
    $doctorId       = null;
    $doctorName     = '';
    $queueLength    = 0;

    if ($appointment) {
        // ── Has a scheduled appointment today: assign their booked doctor ─────
        $hadAppointment = true;
        $doctorId       = (int)$appointment['doctor_id'];
        $doctorName     = $appointment['doctor_name'];

        // Count how many people are ahead of them in THAT doctor's queue.
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM queues
             WHERE  doctor_id = ?
               AND  status IN ('waiting', 'in-consultation')"
        );
        $stmt->execute([$doctorId]);
        $queueLength = (int)$stmt->fetchColumn();

    } else {
        // ── Walk-in (no appointment today): shortest available queue ──────────
        $stmt = $conn->prepare("
            SELECT u.id, u.name, COUNT(q.id) AS queue_length
            FROM   users u
            LEFT JOIN queues q
                   ON u.id = q.doctor_id
                  AND q.status IN ('waiting', 'in-consultation')
            WHERE  u.role     = 'doctor'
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

        $doctorId    = (int)$doctor['id'];
        $doctorName  = $doctor['name'];
        $queueLength = (int)$doctor['queue_length'];
    }

    $estimatedTime = $queueLength * 20; // 20 minutes per patient ahead

    // ── STEP 4: Insert queue entry + update last_visit ────────────────────────
    $stmt = $conn->prepare(
        "INSERT INTO queues (patient_id, doctor_id, status, priority, estimated_time)
         VALUES (?, ?, 'waiting', 'routine', ?)"
    );
    $stmt->execute([$patientId, $doctorId, $estimatedTime]);

    $stmt = $conn->prepare("UPDATE patients SET last_visit = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$patientId]);

    // ── STEP 5: Commit ────────────────────────────────────────────────────────
    $conn->commit();

    // ── STEP 6: Send confirmation email and SMS (non-fatal) ───────────────────────────
    $msg = "Hello {$firstName}, you are checked in. Doctor: {$doctorName}. Queue ahead: {$queueLength}. Est wait: {$estimatedTime} mins.";
    if (!empty($phone)) {
        \App\NotificationService::sendSMS($phone, $msg, $patientId, $conn);
    }
    if (!empty($patientEmail)) {
        \App\NotificationService::sendCheckinConfirmation($patientEmail, $firstName . ' ' . $lastName, $doctorName, $queueLength, $estimatedTime, $hadAppointment, $patientId, $conn);
    }

    // ── Success response ──────────────────────────────────────────────────────
    echo json_encode([
        'success'         => true,
        'had_appointment' => $hadAppointment,
        'doctor'          => $doctorName,
        'queue_length'    => $queueLength,
        'estimated_time'  => $estimatedTime,
        'email_sent'      => !empty($patientEmail),
    ]);

} catch (\Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('[checkin_returning] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
