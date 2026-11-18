<?php
/**
 * api/admin_export.php — Flexible CSV export for admin monitoring
 * Supports: patient_report, billing_report, queues, vitals, messages
 * Params: type, date_from, date_to, doctor_id, fields[]
 */
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die('Unauthorized');
}

$db   = new Database();
$conn = $db->getConnection();
$type = $_GET['type'] ?? 'patient_report';

// Sanitize date inputs
$dateFrom = !empty($_GET['date_from']) ? $_GET['date_from'] : '2020-01-01';
$dateTo   = !empty($_GET['date_to'])   ? $_GET['date_to']   : date('Y-m-d');
$doctorId = (int)($_GET['doctor_id'] ?? 0);
$fields   = isset($_GET['fields']) ? (array)$_GET['fields'] : [];

function csv_header(string $filename): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
}

function write_csv(array $rows, array $header): void {
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel
    fputcsv($out, $header);
    foreach ($rows as $row) { fputcsv($out, $row); }
    fclose($out);
}

// ── Patient & Visit Report ──────────────────────────────────────────────────
if ($type === 'patient_report') {
    csv_header('patient_report_' . $dateFrom . '_to_' . $dateTo . '.csv');

    // Columns that come directly from SQL (MySQL 5.7 compatible)
    $sqlCols = [
        'patient_name'       => "CONCAT(p.first_name,' ',p.last_name)",
        'phone'              => "p.phone",
        'email'              => "p.email",
        'dob'                => "p.dob",
        'visit_date'         => "DATE_FORMAT(v.visit_date,'%Y-%m-%d %H:%i')",
        'doctor'             => "u.name",
        'prescription_count' => "(SELECT COUNT(*) FROM prescriptions WHERE visit_id=v.id)",
        'lab_count'          => "(SELECT COUNT(*) FROM lab_orders lo JOIN queues q2 ON lo.queue_id=q2.id WHERE q2.patient_id=p.id AND DATE(lo.ordered_at)=DATE(v.visit_date))",
        'billing_status'     => "IF((SELECT id FROM invoices WHERE visit_id=v.id LIMIT 1) IS NOT NULL,'Invoiced','Pending')",
        'invoice_amount'     => "(SELECT COALESCE(SUM(total),0) FROM invoices WHERE visit_id=v.id)",
    ];
    // These are parsed in PHP from clinical_notes
    $phpParsed = ['diagnosis', 'treatment'];

    // Determine which fields are selected
    $wantedFields = !empty($fields) ? $fields : array_merge(array_keys($sqlCols), $phpParsed);

    $neededSqlCols = array_intersect_key($sqlCols, array_flip($wantedFields));
    $needDiagnosis = in_array('diagnosis', $wantedFields);
    $needTreatment = in_array('treatment', $wantedFields);

    // Always fetch clinical_notes if diagnosis or treatment is wanted
    $fetchNotes = $needDiagnosis || $needTreatment;
    $selectParts = array_map(fn($col, $expr) => "$expr AS `$col`", array_keys($neededSqlCols), $neededSqlCols);
    if ($fetchNotes) $selectParts[] = 'v.clinical_notes AS `_notes`';

    $selectClauses = implode(', ', $selectParts);
    $docWhere = $doctorId > 0 ? "AND v.doctor_id = $doctorId" : '';

    $stmt = $conn->prepare("
        SELECT $selectClauses
        FROM visits v
        JOIN patients p ON v.patient_id = p.id
        JOIN users    u ON v.doctor_id  = u.id
        WHERE DATE(v.visit_date) BETWEEN :df AND :dt $docWhere
        ORDER BY v.visit_date DESC
    ");
    $stmt->execute([':df' => $dateFrom, ':dt' => $dateTo]);
    $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Build final rows with PHP-parsed fields inserted in the correct position
    $header = [];
    foreach ($wantedFields as $f) {
        $header[] = ucwords(str_replace('_', ' ', $f));
    }

    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, $header);

    foreach ($rawRows as $row) {
        $notes = $row['_notes'] ?? '';
        $diag = '';
        $treat = '';
        if (preg_match('/Diagnosis:\s*(.*?)(?=\nTreatment:|$)/s', $notes, $m)) $diag  = trim($m[1]);
        if (preg_match('/Treatment:\s*(.*?)$/s',                  $notes, $m)) $treat = trim($m[1]);
        unset($row['_notes']);

        $csvRow = [];
        foreach ($wantedFields as $f) {
            if ($f === 'diagnosis')  { $csvRow[] = $diag;  continue; }
            if ($f === 'treatment')  { $csvRow[] = $treat; continue; }
            $csvRow[] = $row[$f] ?? '';
        }
        fputcsv($out, $csvRow);
    }
    fclose($out);
    exit;
}

// ── Billing / Payment Report ────────────────────────────────────────────────
if ($type === 'billing_report') {
    csv_header('billing_report_' . $dateFrom . '_to_' . $dateTo . '.csv');

    $allCols = [
        'patient_name'   => "CONCAT(p.first_name,' ',p.last_name)",
        'phone'          => "p.phone",
        'visit_date'     => "DATE_FORMAT(v.visit_date,'%Y-%m-%d')",
        'doctor'         => "u.name",
        'invoice_number' => "i.id",
        'amount'         => "i.total",
        'status'         => "i.status",
        'created_at'     => "DATE_FORMAT(i.created_at,'%Y-%m-%d %H:%i')",
    ];

    $selected = !empty($fields) ? array_intersect_key($allCols, array_flip($fields)) : $allCols;
    if (empty($selected)) $selected = $allCols;

    $selectClauses = implode(', ', array_map(fn($col,$expr) => "$expr AS `$col`", array_keys($selected), $selected));
    $docWhere = $doctorId > 0 ? "AND v.doctor_id = $doctorId" : '';

    try {
        $stmt = $conn->prepare("
            SELECT $selectClauses
            FROM invoices i
            JOIN visits v   ON i.visit_id   = v.id
            JOIN patients p ON v.patient_id = p.id
            JOIN users    u ON v.doctor_id  = u.id
            WHERE DATE(i.created_at) BETWEEN :df AND :dt $docWhere
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([':df' => $dateFrom, ':dt' => $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $rows = [];
    }

    $header = array_map(fn($k) => ucwords(str_replace('_', ' ', $k)), array_keys($selected));
    write_csv($rows, $header);
    exit;
}

// ── Outstanding Balances Report ─────────────────────────────────────────────
if ($type === 'outstanding') {
    csv_header('outstanding_balances_' . $dateFrom . '_to_' . $dateTo . '.csv');

    $allCols = [
        'date'           => "DATE_FORMAT(i.created_at,'%Y-%m-%d')",
        'patient_name'   => "CONCAT(p.first_name,' ',p.last_name)",
        'prescription'   => "(SELECT GROUP_CONCAT(description SEPARATOR '; ') FROM invoice_items WHERE invoice_id = i.id)",
        'charged'        => "i.total",
        'advance'        => "COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0)",
        'balance'        => "(i.total - COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0))"
    ];

    $selected = !empty($fields) ? array_intersect_key($allCols, array_flip($fields)) : $allCols;
    if (empty($selected)) $selected = $allCols;

    $selectClauses = implode(', ', array_map(fn($col,$expr) => "$expr AS `$col`", array_keys($selected), $selected));

    try {
        $stmt = $conn->prepare("
            SELECT $selectClauses
            FROM invoices i
            JOIN patients p ON i.patient_id = p.id
            WHERE DATE(i.created_at) BETWEEN :df AND :dt
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([':df' => $dateFrom, ':dt' => $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $rows = [];
    }

    $header = array_map(fn($k) => ucwords(str_replace('_', ' ', $k)), array_keys($selected));
    write_csv($rows, $header);
    exit;
}

// ── Queue Activity ──────────────────────────────────────────────────────────
if ($type === 'queues') {
    $fname = "queue_activity" . ($dateFrom !== '2020-01-01' ? "_{$dateFrom}_to_{$dateTo}" : '') . ".csv";
    csv_header($fname);

    $allCols = [
        'patient_name'   => "CONCAT(p.first_name,' ',p.last_name)",
        'phone'          => "p.phone",
        'doctor'         => "u.name",
        'status'         => "q.status",
        'priority'       => "q.priority",
        'estimated_time' => "q.estimated_time",
        'created_at'     => "DATE_FORMAT(q.created_at,'%Y-%m-%d %H:%i')",
    ];

    $selected = !empty($fields) ? array_intersect_key($allCols, array_flip($fields)) : $allCols;
    if (empty($selected)) $selected = $allCols;

    $selectClauses = implode(', ', array_map(fn($col,$expr) => "$expr AS `$col`", array_keys($selected), $selected));
    $docWhere = $doctorId > 0 ? "AND q.doctor_id = $doctorId" : '';

    $stmt = $conn->prepare("
        SELECT $selectClauses
        FROM queues q
        JOIN patients p ON q.patient_id = p.id
        JOIN users    u ON q.doctor_id  = u.id
        WHERE DATE(q.created_at) BETWEEN :df AND :dt $docWhere
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([':df' => $dateFrom, ':dt' => $dateTo]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $header = array_map(fn($k) => ucwords(str_replace('_', ' ', $k)), array_keys($selected));
    write_csv($rows, $header);
    exit;
}

// ── Vitals Records ──────────────────────────────────────────────────────────
if ($type === 'vitals') {
    csv_header('vitals_' . $dateFrom . '_to_' . $dateTo . '.csv');

    $allCols = [
        'patient_name'   => "CONCAT(p.first_name,' ',p.last_name)",
        'blood_pressure' => "qv.blood_pressure",
        'temperature'    => "qv.temperature",
        'weight'         => "qv.weight",
        'pulse'          => "qv.pulse",
        'created_at'     => "DATE_FORMAT(qv.created_at,'%Y-%m-%d %H:%i')",
    ];

    $selected = !empty($fields) ? array_intersect_key($allCols, array_flip($fields)) : $allCols;
    if (empty($selected)) $selected = $allCols;

    $selectClauses = implode(', ', array_map(fn($col,$expr) => "$expr AS `$col`", array_keys($selected), $selected));

    try {
        $stmt = $conn->prepare("
            SELECT $selectClauses
            FROM queue_vitals qv
            JOIN queues   q ON qv.queue_id  = q.id
            JOIN patients p ON q.patient_id = p.id
            WHERE DATE(qv.created_at) BETWEEN :df AND :dt
            ORDER BY qv.created_at DESC
        ");
        $stmt->execute([':df' => $dateFrom, ':dt' => $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $rows = []; }

    $header = array_map(fn($k) => ucwords(str_replace('_', ' ', $k)), array_keys($selected));
    write_csv($rows, $header);
    exit;
}

// ── Messages (legacy) ───────────────────────────────────────────────────────
if ($type === 'messages') {
    csv_header('messages.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id','sender','recipient','body','created_at']);
    try {
        $stmt = $conn->query("SELECT m.id, s.name, r.name, m.body, m.created_at FROM messages m JOIN users s ON m.sender_id=s.id JOIN users r ON m.recipient_id=r.id ORDER BY m.created_at DESC");
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) { fputcsv($out, $row); }
    } catch (PDOException $e) {}
    fclose($out);
    exit;
}

die('Unknown export type');
