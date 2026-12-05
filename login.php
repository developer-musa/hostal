<?php
/**
 * Hostel Management System - Login
 * Public page for administrator authentication
 */

require_once __DIR__ . '/config.php';

// If already logged in, redirect straight to dashboard
if (isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$error = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $usernameVal = $username;

    if ($username === '' || $password === '') {
        $error = 'Wrong username or password';
    } else {
        $stmt = $pdo->prepare("SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1");
        $stmt->execute([':username' => $username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            // Prevent session fixation
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];

            header('Location: ' . BASE_URL . '/dashboard.php');
            exit;
        } else {
            $error = 'Wrong username or password';
        }
    }
}

$hostelName = get_hostel_name();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= e($hostelName); ?></title>
    <!-- Simple local stylesheet - No CDN / offline safe -->
    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/css/style.css?v=<?= defined('BASE_PATH') && file_exists(BASE_PATH . '/assets/css/style.css') ? filemtime(BASE_PATH . '/assets/css/style.css') : time(); ?>">
</head>
<body class="login-body">
<div class="login-card">
    <div class="login-header">
        <div class="login-badge">H</div>
        <h2><?= e($hostelName); ?></h2>
        <p>Admin Portal Login</p>
    </div>
    <div class="login-form-container">
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= BASE_URL; ?>/login.php" autocomplete="off">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" class="form-control" 
                       value="<?= e($usernameVal); ?>" required autofocus placeholder="Enter admin username">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" 
                       required placeholder="Enter password">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>
    </div>
</div>
</body>
</html>
