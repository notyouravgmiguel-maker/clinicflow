<?php
require_once 'config/init.php';
$db = new \App\Database();
$conn = $db->getConnection();
$stmt = $conn->query("SELECT action, COUNT(*) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY action");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
