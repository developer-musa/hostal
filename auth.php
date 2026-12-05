<?php
/**
 * Hostel Management System - Authentication Guard
 * Protects administrative pages against unauthorized access
 */

if (!defined('BASE_URL')) {
    require_once __DIR__ . '/config.php';
}

// Redirect to login page if admin is not authenticated
if (!isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}
