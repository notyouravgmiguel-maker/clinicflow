<?php
require_once 'config/init.php';
$db=new \App\Database();
$conn=$db->getConnection();
$stmt=$conn->query("SHOW TABLES LIKE 'password_resets'");
print_r($stmt->fetchAll());
