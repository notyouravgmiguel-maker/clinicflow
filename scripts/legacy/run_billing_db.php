<?php
$sql = file_get_contents(__DIR__ . '/database_upgrades_billing.sql');
try {
    $db = new PDO('mysql:host=127.0.0.1;dbname=clinic_prm', 'root', '');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec($sql);
    echo "Success!";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
