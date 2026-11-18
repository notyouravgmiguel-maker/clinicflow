<?php
require 'config/init.php';
$db = new \App\Database();
$conn = $db->getConnection();
$stmt = $conn->query('SHOW TABLES');
print_r($stmt->fetchAll(\PDO::FETCH_COLUMN));
