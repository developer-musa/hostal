<?php
/**
 * Hostel Management System - Settings & Database Backup / Restore
 * Manages global hostel settings and pure PHP PDO backup/restore
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// Ensure backups directory exists
$backupDir = BASE_PATH . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0777, true);
}

$error = '';
$success = get_flash('success');
$danger = get_flash('danger');
if ($danger && empty($error)) {
    $error = $danger;
}

/**
 * Pure PHP Database Backup Generator using PDO
 */
function export_database_sql($pdo, $dbname = 'hostal2') {
    $sql = "-- ============================================================\n";
    $sql .= "-- Hostel Management System - Pure PHP Database Backup\n";
    $sql .= "-- Database: " . $dbname . "\n";
    $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- ============================================================\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n";
    $sql .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n\n";

    // Required tables in safe dependency order
    $tables = ['admins', 'settings', 'rooms', 'students', 'assignments', 'rent_payments'];

    // Discover any additional tables in hostal2 if present
    $allTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($allTables as $t) {
        if (!in_array($t, $tables)) {
            $tables[] = $t;
        }
    }

    foreach ($tables as $table) {
        if (!in_array($table, $allTables)) {
            continue;
        }

        $sql .= "-- ------------------------------------------------------------\n";
        $sql .= "-- Table structure for `" . $table . "`\n";
        $sql .= "-- ------------------------------------------------------------\n";
        $sql .= "DROP TABLE IF EXISTS `" . $table . "`;\n";

        $createStmt = $pdo->query("SHOW CREATE TABLE `" . $table . "`");
        $createRow = $createStmt->fetch(PDO::FETCH_NUM);
        $sql .= $createRow[1] . ";\n\n";

        // Fetch table data
        $dataStmt = $pdo->query("SELECT * FROM `" . $table . "`");
        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            $sql .= "-- Dumping data for table `" . $table . "`\n";
            $columns = array_keys($rows[0]);
            $colList = implode("`, `", $columns);

            $insertChunks = array_chunk($rows, 50);
            foreach ($insertChunks as $chunk) {
                $valuesList = [];
                foreach ($chunk as $row) {
                    $escapedVals = [];
                    foreach ($row as $val) {
                        if ($val === null) {
                            $escapedVals[] = "NULL";
                        } else {
                            $escapedVals[] = $pdo->quote($val);
                        }
                    }
                    $valuesList[] = "(" . implode(", ", $escapedVals) . ")";
                }
                $sql .= "INSERT INTO `" . $table . "` (`" . $colList . "`) VALUES\n" . implode(",\n", $valuesList) . ";\n";
            }
            $sql .= "\n";
        }
    }

    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $sql;
}

if (!function_exists('format_bytes')) {
    function format_bytes($bytes, $precision = 1) {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB'];
        $pow = floor(log($bytes, 1024));
        return round($bytes / pow(1024, $pow), $precision) . ' ' . ($units[$pow] ?? 'B');
    }
}

// -----------------------------------------------------------------------------
// Action: Download Backup File (GET or POST)
// -----------------------------------------------------------------------------
if ((isset($_GET['action']) && $_GET['action'] === 'download_backup') ||
    (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['form_action'] ?? '') === 'download_backup')) {
    try {
        $dump = export_database_sql($pdo, 'hostal2');
        $filename = 'hostal2-backup-' . date('Y-m-d-Hi') . '.sql';
        $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        // Save local copy in backups/
        file_put_contents($filepath, $dump);

        // Stream download to browser
        header('Content-Description: File Transfer');
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . strlen($dump));
        echo $dump;
        exit;
    } catch (Exception $e) {
        set_flash('danger', 'Backup failed: ' . $e->getMessage());
        header('Location: ' . BASE_URL . '/settings.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// Action: Download Existing Saved Backup File
// -----------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'download_file') {
    $filename = basename($_GET['file'] ?? '');
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;

    if ($filename !== '' && substr($filename, -4) === '.sql' && file_exists($filepath)) {
        header('Content-Description: File Transfer');
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        exit;
    } else {
        set_flash('danger', 'Backup file not found.');
        header('Location: ' . BASE_URL . '/settings.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// Action: Delete Saved Backup File
// -----------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'delete_file') {
    $filename = basename($_GET['file'] ?? '');
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;

    if ($filename !== '' && substr($filename, -4) === '.sql' && file_exists($filepath)) {
        unlink($filepath);
        set_flash('success', 'Backup file deleted.');
    } else {
        set_flash('danger', 'File not found or cannot be deleted.');
    }
    header('Location: ' . BASE_URL . '/settings.php');
    exit;
}

// -----------------------------------------------------------------------------
// Handle POST Actions (Change Password, Hostel Name Settings, Restore)
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    // Form 3: Change Admin Password
    if ($formAction === 'change_password' || isset($_POST['change_password'])) {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'All password fields are required.';
        } else {
            try {
                $adminId = (int)($_SESSION['admin_id'] ?? 0);
                $stmt = $pdo->prepare("SELECT id, password_hash FROM admins WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $adminId]);
                $admin = $stmt->fetch();

                if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) {
                    $error = 'Current password is wrong';
                } elseif (strlen($newPassword) < 8) {
                    $error = 'New password must be at least 8 characters';
                } elseif ($confirmPassword !== $newPassword) {
                    $error = 'New passwords do not match';
                } elseif ($newPassword === $currentPassword) {
                    $error = 'New password must be different from the current password';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare("UPDATE admins SET password_hash = :hash WHERE id = :id");
                    $updateStmt->execute([
                        ':hash' => $newHash,
                        ':id' => $adminId
                    ]);

                    $success = 'Password changed';
                }
            } catch (PDOException $e) {
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }
    // Form 1: Update Hostel Name
    elseif ($formAction === 'update_settings' || (isset($_POST['hostel_name']) && $formAction !== 'restore_backup')) {
        $submittedName = trim($_POST['hostel_name'] ?? '');

        if ($submittedName === '') {
            $error = 'Hostel name cannot be empty.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO settings (id, hostel_name) VALUES (1, :name) ON DUPLICATE KEY UPDATE hostel_name = :name_update");
                $stmt->execute([
                    ':name' => $submittedName,
                    ':name_update' => $submittedName
                ]);
                $success = 'Hostel name updated';
            } catch (PDOException $e) {
                $error = 'Failed to update hostel name: ' . $e->getMessage();
            }
        }
    }
    // Form 2: Restore Backup
    elseif ($formAction === 'restore_backup' || $formAction === 'restore') {
        $confirm = isset($_POST['confirm_restore']);

        if (!$confirm) {
            $error = 'Please confirm restore';
        } elseif (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Please select a valid .sql backup file to upload.';
        } else {
            $uploadedName = $_FILES['backup_file']['name'];
            $uploadedTmp  = $_FILES['backup_file']['tmp_name'];
            $uploadedSize = $_FILES['backup_file']['size'];
            $extension    = strtolower(pathinfo($uploadedName, PATHINFO_EXTENSION));

            // Validation: Only .sql file allowed
            if ($extension !== 'sql') {
                $error = 'Only .sql file allowed';
            }
            // Validation: Max size 10 MB
            elseif ($uploadedSize > (10 * 1024 * 1024)) {
                $error = 'File size exceeds 10 MB limit.';
            } else {
                $sqlContent = file_get_contents($uploadedTmp);

                if (empty(trim($sqlContent))) {
                    $error = 'The uploaded .sql file is empty.';
                } else {
                    try {
                        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                        $pdo->exec($sqlContent);

                        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $sqlContent, $matches);
                        $tableCount = !empty($matches[1]) ? count(array_unique($matches[1])) : 6;

                        set_flash('success', 'Restore completed. ' . $tableCount . ' tables restored.');
                        header('Location: ' . BASE_URL . '/settings.php');
                        exit;
                    } catch (PDOException $e) {
                        $error = 'Restore error: ' . $e->getMessage();
                    } finally {
                        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                    }
                }
            }
        }
    }
}

// Read list of saved backup files in backups/ folder
$backupFiles = [];
$rawFiles = glob($backupDir . DIRECTORY_SEPARATOR . '*.sql');
if ($rawFiles) {
    foreach ($rawFiles as $file) {
        $backupFiles[] = [
            'name' => basename($file),
            'size' => filesize($file),
            'mtime' => filemtime($file)
        ];
    }
    usort($backupFiles, function($a, $b) {
        return $b['mtime'] - $a['mtime'];
    });
}

// Load header after processing POST so header reflects newly updated name immediately
$pageTitle = 'Settings';
$activePage = 'settings';
require_once __DIR__ . '/includes/header.php';

// Get current hostel name for input prefill
$currentHostelName = get_hostel_name();
?>

<div class="page-header">
    <h2>Hostel Settings</h2>
    <p>Configure general information and preferences for your hostel.</p>
</div>

<?php if (!empty($success)): ?>
    <div class="alert alert-success" role="alert">
        <?= e($success); ?>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger" role="alert">
        <?= e($error); ?>
    </div>
<?php endif; ?>

<!-- Card 1: General Settings (Hostel Name) -->
<div class="card settings-card" style="width: 100%; max-width: none; display: block; margin-bottom: 20px; padding: 20px; box-sizing: border-box;">
    <div class="card-header">
        <h3>General Settings</h3>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= BASE_URL; ?>/settings.php" style="width: 100%;">
            <input type="hidden" name="form_action" value="update_settings">
            <div class="form-group">
                <label for="hostel_name">Hostel Name</label>
                <input type="text" id="hostel_name" name="hostel_name" class="form-control" 
                       value="<?= e($currentHostelName); ?>" required maxlength="100" style="width: 100%; box-sizing: border-box;">
                <p class="form-hint">This name appears on the header, sidebar, login page, and documents.</p>
            </div>

            <button type="submit" name="save_settings_btn" class="btn btn-primary">Save Settings</button>
        </form>
    </div>
</div>

<!-- Card 2: Backup & Restore -->
<div class="card settings-card" style="width: 100%; max-width: none; display: block; margin-bottom: 20px; padding: 20px; box-sizing: border-box;">
    <div class="card-header">
        <h3>Backup &amp; Restore</h3>
    </div>
    <div class="card-body">
        <div style="display: flex; flex-direction: column; gap: 20px; margin-bottom: 24px; width: 100%;">
            <!-- Part 1: Download Backup -->
            <div style="background-color: var(--bg-main, #f9fafb); border: 1px solid var(--border-color, #e5e7eb); border-radius: var(--radius-md, 8px); padding: 20px; width: 100%; box-sizing: border-box;">
                <h4 style="margin-top: 0; margin-bottom: 12px; font-size: 1.05rem; color: var(--text-main);">Part 1 &mdash; Download Backup</h4>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 16px; line-height: 1.5;">
                    Generates a complete SQL dump of all tables (<code>admins</code>, <code>settings</code>, <code>rooms</code>, <code>students</code>, <code>assignments</code>, <code>rent_payments</code>) and data in database <code>hostal2</code>.
                </p>
                <form method="POST" action="<?= BASE_URL; ?>/settings.php">
                    <input type="hidden" name="form_action" value="download_backup">
                    <button type="submit" name="download_backup_btn" class="btn btn-primary" style="padding: 10px 20px;">
                        &#128190; Download Database Backup (.sql)
                    </button>
                </form>
                <p class="form-hint" style="margin-top: 12px;">
                    A copy is automatically saved to the <code>backups/</code> folder.
                </p>
            </div>

            <!-- Part 2: Restore Backup -->
            <div style="background-color: #fffaf0; border: 1px solid #fed7aa; border-radius: var(--radius-md, 8px); padding: 20px; width: 100%; box-sizing: border-box;">
                <h4 style="margin-top: 0; margin-bottom: 12px; font-size: 1.05rem; color: #9a3412;">Part 2 &mdash; Restore Backup</h4>
                <form method="POST" action="<?= BASE_URL; ?>/settings.php" enctype="multipart/form-data" style="width: 100%;">
                    <input type="hidden" name="form_action" value="restore_backup">

                    <div class="form-group" style="margin-bottom: 14px;">
                        <label for="backup_file" style="font-weight: 600;">Select Backup File (.sql)</label>
                        <input type="file" id="backup_file" name="backup_file" class="form-control" 
                               accept=".sql" required style="padding: 8px; width: 100%; box-sizing: border-box;">
                        <p class="form-hint">Only <strong>.sql</strong> files allowed (maximum: 10 MB).</p>
                    </div>

                    <div class="form-group" style="background-color: var(--danger-bg); padding: 10px 12px; border-radius: var(--radius-sm); border: 1px solid var(--danger-border); margin-bottom: 16px;">
                        <label style="display: flex; align-items: flex-start; gap: 8px; margin-bottom: 0; cursor: pointer; color: #991b1b; font-size: 0.85rem; font-weight: 600;">
                            <input type="checkbox" name="confirm_restore" value="1" style="margin-top: 3px; accent-color: var(--danger);">
                            <span>I understand restore will delete all current data and replace it with the backup data</span>
                        </label>
                    </div>

                    <button type="submit" name="restore_backup_btn" class="btn btn-danger" onclick="return confirm('Are you sure you want to restore? Current database records will be replaced.');">
                        &#9888; Restore Backup
                    </button>
                </form>
            </div>
        </div>

        <!-- Saved Backups Archive List -->
        <div style="border-top: 1px solid var(--border-color); padding-top: 20px; width: 100%;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <h4 style="margin: 0; font-size: 1rem; color: var(--text-main);">Saved Backups (in <code>backups/</code> folder)</h4>
                <span class="badge" style="background-color: var(--primary-light); color: var(--primary); border: 1px solid var(--primary-border);">
                    <?= count($backupFiles); ?> File<?= count($backupFiles) !== 1 ? 's' : ''; ?>
                </span>
            </div>
            <?php if (empty($backupFiles)): ?>
                <div class="empty-state" style="padding: 20px; text-align: center;">
                    <p style="margin: 0; color: var(--text-muted);">No saved backup files found in <code>backups/</code>.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive" style="width: 100%;">
                    <table class="data-table assignments-table" style="margin: 0; width: 100%;">
                        <thead>
                            <tr>
                                <th>File Name</th>
                                <th>Date Created</th>
                                <th>File Size</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($backupFiles as $f): ?>
                                <tr>
                                    <td>
                                        <strong style="color: var(--text-main); font-family: Consolas, monospace; font-size: 0.88rem;">
                                            <?= e($f['name']); ?>
                                        </strong>
                                    </td>
                                    <td><?= date('M j, Y &bull; g:i A', $f['mtime']); ?></td>
                                    <td><?= format_bytes($f['size']); ?></td>
                                    <td>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <a href="<?= BASE_URL; ?>/settings.php?action=download_file&file=<?= urlencode($f['name']); ?>" 
                                               class="btn btn-secondary btn-sm">
                                                Download
                                            </a>
                                            <a href="<?= BASE_URL; ?>/settings.php?action=delete_file&file=<?= urlencode($f['name']); ?>" 
                                               class="btn btn-danger btn-sm" 
                                               onclick="return confirm('Are you sure you want to delete <?= e($f['name']); ?>?');">
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Card 3: Change Admin Password -->
<div class="card settings-card" style="width: 100%; max-width: none; display: block; margin-bottom: 20px; padding: 20px; box-sizing: border-box;">
    <div class="card-header">
        <h3>Change Admin Password</h3>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= BASE_URL; ?>/settings.php" autocomplete="off" style="width: 100%; max-width: none;">
            <input type="hidden" name="form_action" value="change_password">

            <div class="form-group">
                <label for="current_password">Current Password</label>
                <input type="password" id="current_password" name="current_password" class="form-control" 
                       required placeholder="Enter current password" autocomplete="current-password" style="width: 100%; box-sizing: border-box;">
            </div>

            <div class="form-group">
                <label for="new_password">New Password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" 
                       required minlength="8" placeholder="Enter new password (at least 8 characters)" autocomplete="new-password" style="width: 100%; box-sizing: border-box;">
                <p class="form-hint">New password must be at least 8 characters and different from current password.</p>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                       required minlength="8" placeholder="Confirm new password" autocomplete="new-password" style="width: 100%; box-sizing: border-box;">
            </div>

            <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
