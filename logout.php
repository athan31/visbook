<?php
// Prevent browser back button access after logout
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

session_start();
session_destroy();
header("Location: login.php");
exit();
?>