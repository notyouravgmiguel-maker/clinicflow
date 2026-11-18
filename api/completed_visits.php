<?php
/**
 * api/completed_visits.php — Returns today's completed consultations for front-desk polling
 * ─────────────────────────────────────────────────────────────────────────────
 * GET (no params) — returns all visits created today with summary counts
 * Used by the staff dashboard to poll for new completed consultations.
 */

require_once __DIR__ . '/../config/init.php';
use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['staff', 'admin'], true)) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

try {
    $stmt = $conn->query("
        SELECT
            v.id              AS visit_id,
            v.clinical_notes,
            DATE_FORMAT(v.visit_date, '%h:%i %p') AS visit_time,
            p.id              AS patient_id,
            p.first_name,
            p.last_name,
            p.phone,
            u.name            AS doctor_name,
            (SELECT COUNT(*) FROM prescriptions WHERE visit_id = v.id)
                              AS rx_count,
            (SELECT COUNT(*)
               FROM lab_orders lo
               JOIN queues q2 ON lo.queue_id = q2.id
              WHERE q2.patient_id = p.id
                AND DATE(lo.ordered_at) = CURDATE())
                              AS lab_count,
            (SELECT id FROM invoices WHERE visit_id = v.id LIMIT 1)
                              AS invoice_id
        FROM visits v
        JOIN patients p ON v.patient_id = p.id
        JOIN users  u ON v.doctor_id = u.id
        WHERE DATE(v.visit_date) = CURDATE()
        ORDER BY v.visit_date DESC
    ");

    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    // Parse the diagnosis snippet from each row
    foreach ($rows as &$row) {
        $notes = $row['clinical_notes'] ?? '';
        $diag  = '';
        if (preg_match('/Diagnosis:\s*(.*?)(?=\nTreatment:|$)/s', $notes, $m)) {
            $diag = trim($m[1]);
        }
        $row['diagnosis']       = $diag;
        $row['diagnosis_short'] = mb_strlen($diag) > 55 ? mb_substr($diag, 0, 55) . '…' : $diag;
        unset($row['clinical_notes']); // don't expose raw notes in list
    }
    unset($row);

    echo json_encode(['success' => true, 'visits' => $rows, 'count' => count($rows)]);

} catch (\Exception $e) {
    error_log('[completed_visits] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
