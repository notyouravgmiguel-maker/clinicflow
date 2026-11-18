<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
require_once __DIR__ . '/notifications.php';
use App\Notifications;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    die("Unauthorized");
}

$db     = new Database();
$conn   = $db->getConnection();
$action = $_POST['action'] ?? '';
$queueId  = (int)($_POST['queue_id'] ?? 0);
$doctorId = (int)$_SESSION['user_id'];

// ── Start Consultation ────────────────────────────────────────────────────────
if ($action === 'start') {
    $stmt = $conn->prepare("UPDATE queues SET status = 'in-consultation' WHERE id = ? AND doctor_id = ?");
    $stmt->execute([$queueId, $doctorId]);

    // Audit: doctor began consultation
    $stmt2 = $conn->prepare("SELECT patient_id FROM queues WHERE id = ?");
    $stmt2->execute([$queueId]);
    $row = $stmt2->fetch(\PDO::FETCH_ASSOC);
    if ($row) auditLog($conn, $doctorId, 'start_consultation', 'patient', (int)$row['patient_id']);

    header("Location: ../doctor/dashboard.php");
    exit;
}

// ── Complete Consultation ─────────────────────────────────────────────────────
if ($action === 'complete') {
    $subj      = trim($_POST['subjective']   ?? '');
    $assess    = trim($_POST['assessment']   ?? '');
    $plan      = trim($_POST['plan']         ?? '');
    $notes     = "Chief Complaint: {$subj}\nDiagnosis: {$assess}\nTreatment: {$plan}";
    $followUpDate = $_POST['follow_up_date'] ?? '';
    $cadence   = $_POST['cadence']           ?? 'none';
    $prescriptions = $_POST['prescriptions'] ?? [];
    $labOrders    = $_POST['lab_orders']     ?? [];
    $ocularData   = $_POST['ocular_data']    ?? null;

    // Get patient id from queue
    $stmt = $conn->prepare("SELECT patient_id FROM queues WHERE id = ? AND doctor_id = ?");
    $stmt->execute([$queueId, $doctorId]);
    $q = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($q) {
        $patientId = (int)$q['patient_id'];

        $conn->beginTransaction();
        try {
            // 1. Mark queue done
            $stmt = $conn->prepare("UPDATE queues SET status = 'done' WHERE id = ?");
            $stmt->execute([$queueId]);

            // 2. Save visit record
            $stmt = $conn->prepare("INSERT INTO visits (patient_id, doctor_id, visit_date, clinical_notes) VALUES (?, ?, NOW(), ?)");
            $stmt->execute([$patientId, $doctorId, $notes]);
            $visitId = (int)$conn->lastInsertId();

            // 2b. Save Ocular Examination Data if provided
            if (!empty($ocularData) && $ocularData !== '{}') {
                $stmt = $conn->prepare("INSERT INTO ocular_examinations (visit_id, patient_id, exam_data) VALUES (?, ?, ?)");
                $stmt->execute([$visitId, $patientId, $ocularData]);
            }

            // 2c. Specialty packs: configurable form submissions + dental chart
            \App\SpecialtyFormService::saveVisitData(
                $conn, $visitId, $patientId, $doctorId,
                $_POST['specialty_forms'] ?? '', $_POST['dental_chart'] ?? '',
                !empty($ocularData) && $ocularData !== '{}'
            );

            // 3. ✅ FIX: Save every prescription (was previously discarded)
            foreach ($prescriptions as $rx) {
                $parts = explode('|', $rx, 3);
                $drug  = trim($parts[0] ?? '');
                $dose  = trim($parts[1] ?? '');
                $freq  = trim($parts[2] ?? '');
                if (!$drug) continue;
                $stmt = $conn->prepare(
                    "INSERT INTO prescriptions (visit_id, patient_id, doctor_id, drug_name, dosage, frequency)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([$visitId, $patientId, $doctorId, $drug, $dose, $freq]);
            }

            // 4. Save lab orders
            foreach ($labOrders as $test) {
                $test = trim($test);
                if (!$test) continue;
                $stmt = $conn->prepare(
                    "INSERT INTO lab_orders (queue_id, patient_id, doctor_id, test_name)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt->execute([$queueId, $patientId, $doctorId, $test]);
            }

            // 5. Save wellness cadence preference
            if (!in_array($cadence, ['none', '1-week', '30-day'], true)) {
                $cadence = 'none';
            }
            $stmt = $conn->prepare(
                "INSERT INTO patient_notification_prefs (patient_id, wellness_cadence)
                 VALUES (?, ?) ON DUPLICATE KEY UPDATE wellness_cadence = VALUES(wellness_cadence)"
            );
            $stmt->execute([$patientId, $cadence]);

            // 6. Schedule follow-up appointment
            if (!empty($followUpDate)) {
                $stmt = $conn->prepare(
                    "INSERT INTO appointments (patient_id, doctor_id, appointment_date, clinical_notes)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt->execute([$patientId, $doctorId, $followUpDate, $notes]);
            }

            // Notify patient of completion (and follow up if exists)
            $sendNotifications = isset($_POST['send_notifications']);
            $stmt = $conn->prepare("SELECT first_name, last_name, email, phone FROM patients WHERE id = ?");
            $stmt->execute([$patientId]);
            $patient = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($patient && $sendNotifications) {
                require_once __DIR__ . '/../src/NotificationService.php';
                $msg = "Hello {$patient['first_name']}, your consultation is complete. ";
                if (!empty($followUpDate)) {
                    $dateFormatted = date('M j, Y \a\t g:i A', strtotime($followUpDate));
                    $msg .= "Your follow-up appointment is scheduled for {$dateFormatted}.";
                }
                if (!empty($patient['phone'])) {
                    \App\NotificationService::sendSMS($patient['phone'], $msg, $patientId, $conn);
                }
                if (!empty($patient['email'])) {
                    $html = \App\NotificationService::buildEmailBody($patient['first_name'] . ' ' . $patient['last_name'], "Consultation & Follow-up", "<p>{$msg}</p>");
                    \App\NotificationService::sendEmail($patient['email'], $patient['first_name'], "Consultation & Follow-up", $html, $patientId, $conn);
                }
            }

            // 7. Audit log
            auditLog($conn, $doctorId, 'complete_consultation', 'visit', $visitId, [
                'diagnosis' => $assess,
                'prescriptions' => count($prescriptions),
                'labs' => count($labOrders)
            ]);

            $conn->commit();

            // Return JSON for AJAX caller
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'visit_id' => $visitId]);
                exit;
            }

        } catch (\Exception $e) {
            $conn->rollBack();
            die("Error: " . $e->getMessage());
        }
    }

    header("Location: ../doctor/dashboard.php");
    exit;
}

// ── Order Lab Test (AJAX) ─────────────────────────────────────────────────────
if ($action === 'order_lab') {
    header('Content-Type: application/json');
    $testName  = trim($_POST['test_name']  ?? '');
    $patientId = (int)($_POST['patient_id'] ?? 0);

    if (!$testName || !$queueId || !$patientId) {
        echo json_encode(['success' => false, 'message' => 'Missing fields']);
        exit;
    }

    try {
        $stmt = $conn->prepare(
            "INSERT INTO lab_orders (queue_id, patient_id, doctor_id, test_name)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$queueId, $patientId, $doctorId, $testName]);
        $labId = $conn->lastInsertId();
        auditLog($conn, $doctorId, 'order_lab', 'lab_order', (int)$labId, ['test_name' => $testName]);
        echo json_encode(['success' => true, 'lab_id' => $labId]);
    } catch (\Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}
