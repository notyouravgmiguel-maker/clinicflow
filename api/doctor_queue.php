<?php
/**
 * api/doctor_queue.php — Returns the active queue for the logged-in doctor
 * Used by the doctor dashboard to poll for new patients without a full page reload.
 */

require_once __DIR__ . '/../config/init.php';
use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db       = new Database();
$conn     = $db->getConnection();
$doctorId = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare("
        SELECT q.id, q.status, p.id AS patient_id, p.first_name, p.last_name,
               DATE_FORMAT(q.created_at, '%h:%i %p') AS time_in
        FROM queues q
        JOIN patients p ON q.patient_id = p.id
        WHERE q.doctor_id = ? AND q.status IN ('waiting', 'in-consultation')
        ORDER BY q.status ASC, q.created_at ASC
    ");
    $stmt->execute([$doctorId]);
    $queues = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $patientsWaiting  = 0;
    $activeQueueId    = null;
    $waitingPatients  = [];

    foreach ($queues as $q) {
        if ($q['status'] === 'waiting') {
            $patientsWaiting++;
            $waitingPatients[] = $q;
        }
        if ($q['status'] === 'in-consultation') {
            if ($activeQueueId === null) {
                $activeQueueId = (int)$q['id'];
            } else {
                $waitingPatients[] = $q;
            }
        }
    }

    echo json_encode([
        'success'          => true,
        'patients_waiting' => $patientsWaiting,
        'active_queue_id'  => $activeQueueId,
        'patients'         => $waitingPatients,
    ]);
} catch (\Exception $e) {
    error_log('[doctor_queue] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
