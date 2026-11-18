<?php
session_start();
$clinic = $_SESSION['tenant_slug'] ?? '';
session_unset();
session_destroy();
header('Location: login.php' . ($clinic ? '?clinic=' . urlencode($clinic) : ''));
exit;
