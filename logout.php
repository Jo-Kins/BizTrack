
<?php
require_once __DIR__ . '/config/auth.php';

// Clear all session data
$_SESSION = [];

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit;
