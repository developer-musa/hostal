<?php
/**
 * Hostel Management System - Configuration
 * Database connection, session initiation, and core helper functions
 */

// Start session if not started and headers not yet sent
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'hostal2');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Directory path
define('BASE_PATH', __DIR__);

// Dynamically determine BASE_URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = trim(dirname($scriptName), '/');
$firstSegment = explode('/', $scriptDir)[0] ?? '';

if (!empty($firstSegment) && in_array(strtolower($firstSegment), ['hostal2', 'hostel'])) {
    $baseUrl = $protocol . $host . '/' . $firstSegment;
} else {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';
    $appDir = str_replace('\\', '/', realpath(__DIR__) ?: __DIR__);
    if ($docRoot && strpos(strtolower($appDir), strtolower($docRoot)) === 0) {
        $subDir = substr($appDir, strlen($docRoot));
        $baseUrl = $protocol . $host . '/' . ltrim(str_replace('\\', '/', $subDir), '/');
    } else {
        $baseUrl = $protocol . $host . '/hostal2';
    }
}
define('BASE_URL', rtrim($baseUrl, '/'));

// Establish Database Connection with PDO
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}

/**
 * Safe HTML output helper
 */
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Helper to fetch hostel name from settings table (id = 1)
 */
function get_hostel_name($conn = null) {
    global $pdo;
    $db = $conn ?: $pdo;
    try {
        $stmt = $db->prepare("SELECT hostel_name FROM settings WHERE id = 1 LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();
        if ($row && !empty($row['hostel_name'])) {
            return $row['hostel_name'];
        }
    } catch (PDOException $e) {
        // Fallback default if table not yet populated
    }
    return 'My Hostel';
}

/**
 * Flash message helpers
 */
function set_flash($type, $message) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash_' . $type] = $message;
}

function get_flash($type) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['flash_' . $type])) {
        $msg = $_SESSION['flash_' . $type];
        unset($_SESSION['flash_' . $type]);
        return $msg;
    }
    return null;
}
