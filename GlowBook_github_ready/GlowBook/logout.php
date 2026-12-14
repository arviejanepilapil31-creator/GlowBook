<?php
session_start();
$name = $_SESSION['fullname'] ?? 'User';
$_SESSION = [];
session_destroy();
header("Location: index.php?logout=success&name=" . urlencode($name));
exit();
