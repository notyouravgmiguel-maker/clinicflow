<?php
require 'config/init.php';
$conn = (new \App\Database())->getConnection();
$hash = password_hash('DummyPass123!', PASSWORD_DEFAULT);
$conn->exec("UPDATE users SET password = '$hash', is_active = 1 WHERE is_system = 1");
echo "Updated dummy passwords.";
