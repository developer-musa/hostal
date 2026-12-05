<?php
/**
 * Hostel Management System - Logout
 * Clears and destroys active session, redirects to login page
 */

require_once __DIR__ . '/config.php';

// Unset all session variables
$_SESSION = [];

// Destroy session cookie if present
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to login
header('Location: ' . BASE_URL . '/login.php');
exit;
