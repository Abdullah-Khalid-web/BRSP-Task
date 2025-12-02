<?php
session_start();

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Delete the cookies
setcookie('user_id', '', time() - 3600, "/");
setcookie('logged_in', '', time() - 3600, "/");

// Redirect to login page
header("Location: auth/login.php");
exit();
?>