<?php
/**
 * Hostel Management System - Entry Point
 * Redirects authenticated admin to dashboard.php, otherwise to login.php
 */

require_once __DIR__ . '/config.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . '/dashboard.php');
} else {
    header('Location: ' . BASE_URL . '/login.php');
}
exit;
