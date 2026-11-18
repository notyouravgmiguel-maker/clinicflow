<?php
require_once __DIR__ . '/config/init.php';

use App\Database;

$db = new Database();
$conn = $db->getConnection();

try {
    $conn->exec("ALTER DATABASE clinic_prm CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci;");
    echo "Database charset updated.\n";

    // Update all tables to utf8mb4
    $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $conn->exec("ALTER TABLE `$table` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
        echo "Table $table converted to utf8mb4.\n";
    }

    // Add details to audit_logs
    try {
        $conn->exec("ALTER TABLE audit_logs ADD COLUMN details TEXT NULL AFTER target_id;");
        echo "Added details column to audit_logs.\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
            echo "Column details already exists in audit_logs.\n";
        } else {
            throw $e;
        }
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
