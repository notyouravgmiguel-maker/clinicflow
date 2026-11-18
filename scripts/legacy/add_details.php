<?php
require_once __DIR__ . '/config/init.php';
use App\Database;

$db = new Database();
$conn = $db->getConnection();

try {
    $conn->exec("ALTER TABLE audit_logs ADD COLUMN details TEXT NULL AFTER target_id;");
    echo "Added details column to audit_logs.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
        echo "Column details already exists in audit_logs.\n";
    } else {
        echo "Error: " . $e->getMessage() . "\n";
    }
}
