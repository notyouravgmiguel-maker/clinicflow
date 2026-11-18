<?php
/**
 * api/visit_summary.php  —  Fetch detailed visit summary for front desk review
 * ─────────────────────────────────────────────────────────────────────────────
 * GET: ?visit_id=<int>
 * Returns: JSON with visit details, prescriptions, lab orders, vitals, ocular data
 */

require_once __DIR__ . '/../config/init.php';
use App\Database;

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['staff', 'admin'], true)) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$visitId = (int)($_GET['visit_id'] ?? 0);
if ($visitId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing visit_id']);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

try {
    // 1. Get visit + patient + doctor info
    $stmt = $conn->prepare("
        SELECT v.id, v.patient_id, v.clinical_notes, DATE_FORMAT(v.visit_date, '%h:%i %p') as visit_time,
               DATE_FORMAT(v.visit_date, '%b %d, %Y') as visit_date_fmt,
               p.first_name, p.last_name, p.phone, p.email, p.dob,
               u.name as doctor_name
        FROM visits v
        JOIN patients p ON v.patient_id = p.id
        JOIN users u ON v.doctor_id = u.id
        WHERE v.id = ?
    ");
    $stmt->execute([$visitId]);
    $visit = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$visit) {
        echo json_encode(['success' => false, 'message' => 'Visit not found']);
        exit;
    }

    // 2. Get prescriptions
    $stmt = $conn->prepare("
        SELECT drug_name, dosage, frequency, status
        FROM prescriptions
        WHERE visit_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$visitId]);
    $prescriptions = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    // 3. Get lab orders (linked via queue)
    $labOrders = [];
    try {
        $stmt = $conn->prepare("
            SELECT lo.test_name, lo.status, lo.result_notes
            FROM lab_orders lo
            JOIN queues q ON lo.queue_id = q.id
            WHERE q.patient_id = ? AND DATE(lo.ordered_at) = DATE((SELECT visit_date FROM visits WHERE id = ?))
            ORDER BY lo.id ASC
        ");
        $stmt->execute([$visit['patient_id'], $visitId]);
        $labOrders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
        $labOrders = [];
    }

    // 4. Get vitals (from same-day queue)
    $vitals = null;
    try {
        $stmt = $conn->prepare("
            SELECT qv.blood_pressure, qv.temperature, qv.weight, qv.pulse
            FROM queue_vitals qv
            JOIN queues q ON qv.queue_id = q.id
            WHERE q.patient_id = ? AND DATE(q.created_at) = DATE((SELECT visit_date FROM visits WHERE id = ?))
            ORDER BY qv.created_at DESC LIMIT 1
        ");
        $stmt->execute([$visit['patient_id'], $visitId]);
        $vitals = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    } catch (\PDOException $e) {
        $vitals = null;
    }

    // 5. Get ocular examination data
    $ocularData = null;
    try {
        $stmt = $conn->prepare("SELECT exam_data FROM ocular_examinations WHERE visit_id = ? LIMIT 1");
        $stmt->execute([$visitId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row && !empty($row['exam_data'])) {
            $ocularData = json_decode($row['exam_data'], true);
        }
    } catch (\PDOException $e) {
        $ocularData = null;
    }

    // 6. Check if invoice already exists
    $hasInvoice = false;
    try {
        $stmt = $conn->prepare("SELECT id FROM invoices WHERE visit_id = ? LIMIT 1");
        $stmt->execute([$visitId]);
        $hasInvoice = (bool)$stmt->fetch();
    } catch (\PDOException $e) {
        $hasInvoice = false;
    }

    // Parse SOAP notes from clinical_notes
    // Stored format: "Chief Complaint: {subj}\nDiagnosis: {assess}\nTreatment: {plan}"
    // The objective section is embedded inside the subjective/plan when generated from ocular exam
    $clinicalNotes = $visit['clinical_notes'] ?? '';
    $soap = [
        'subjective' => '',
        'objective'  => '',
        'assessment' => '',
        'plan'       => ''
    ];

    if (preg_match('/Chief Complaint:\s*(.*?)(?=\nDiagnosis:|\nObjective:|\z)/s', $clinicalNotes, $m)) {
        $soap['subjective'] = trim($m[1]);
    }
    if (preg_match('/Objective:\s*(.*?)(?=\nDiagnosis:|\z)/s', $clinicalNotes, $m)) {
        $soap['objective'] = trim($m[1]);
    }
    if (preg_match('/Diagnosis:\s*(.*?)(?=\nTreatment:|\z)/s', $clinicalNotes, $m)) {
        $soap['assessment'] = trim($m[1]);
    }
    if (preg_match('/Treatment:\s*(.*?)$/s', $clinicalNotes, $m)) {
        $soap['plan'] = trim($m[1]);
    }

    // Audit log
    auditLog($conn, (int)$_SESSION['user_id'], 'view_visit_summary', 'visit', $visitId);

    echo json_encode([
        'success'       => true,
        'visit'         => $visit,
        'soap'          => $soap,
        'prescriptions' => $prescriptions,
        'lab_orders'    => $labOrders,
        'vitals'        => $vitals,
        'ocular_data'   => $ocularData,
        'specialty'     => \App\SpecialtyFormService::forVisit($conn, $visitId),
        'has_invoice'   => $hasInvoice
    ]);

} catch (\Exception $e) {
    error_log('[visit_summary] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
