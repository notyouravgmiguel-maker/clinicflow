<?php
require_once 'config/init.php';
$db = new \App\Database();
$conn = $db->getConnection();
$tables = ['queues', 'prescriptions', 'payments', 'users'];
foreach ($tables as $t) {
    echo "TABLE: $t\n";
    try {
        $stmt = $conn->query("DESCRIBE $t");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            echo "  " . $r['Field'] . " - " . $r['Type'] . "\n";
        }
    } catch (\Exception $e) {}
}
