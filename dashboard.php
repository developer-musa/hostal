<?php
/**
 * Hostel Management System - Dashboard
 * Overview for current month: Rent metrics, room occupancy, and vacant rooms
 */

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

require_once __DIR__ . '/includes/header.php';

$currentMonth = date('Y-m');
$currentMonthName = date('F Y');

// 1. Total Rooms count
$totalRooms = 0;
try {
    $totalRooms = (int)$pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
} catch (PDOException $e) {
    // Graceful fallback
}

// 2. Occupied Rooms count
$occupiedCount = 0;
try {
    $occupiedCount = (int)$pdo->query("SELECT COUNT(DISTINCT room_id) FROM assignments WHERE status = 'active'")->fetchColumn();
} catch (PDOException $e) {
    // Graceful fallback
}

// 3. Vacant Rooms count
$vacantCount = max(0, $totalRooms - $occupiedCount);

// 4. Total Rent Due: sum of amount_due from rent_payments for current month
$totalRentDue = 0.0;
try {
    $stmtDue = $pdo->prepare("SELECT COALESCE(SUM(amount_due), 0) FROM rent_payments WHERE month_year = :month");
    $stmtDue->execute([':month' => $currentMonth]);
    $totalRentDue = (float)$stmtDue->fetchColumn();
} catch (PDOException $e) {
    // Graceful fallback
}

// 5. Total Collected: sum of amount_paid from rent_payments for current month
$totalCollected = 0.0;
try {
    $stmtPaid = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM rent_payments WHERE month_year = :month");
    $stmtPaid->execute([':month' => $currentMonth]);
    $totalCollected = (float)$stmtPaid->fetchColumn();
} catch (PDOException $e) {
    // Graceful fallback
}

// 6. Total Remaining: Due - Collected
$totalRemaining = max(0, $totalRentDue - $totalCollected);

// List of vacant rooms (room numbers only)
$vacantRoomsList = [];
try {
    $vacantQuery = "
        SELECT room_number 
        FROM rooms 
        WHERE id NOT IN (SELECT room_id FROM assignments WHERE status = 'active') 
        ORDER BY CAST(room_number AS UNSIGNED) ASC, room_number ASC
    ";
    $vacantRoomsList = $pdo->query($vacantQuery)->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // Graceful fallback
}
?>

<div class="page-header-flex">
    <div class="page-header" style="margin-bottom: 0;">
        <h2><?= e($hostelName); ?> &mdash; <?= e($currentMonthName); ?></h2>
        <p>Monthly rent overview, collections, and occupancy status.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= BASE_URL; ?>/due/index.php" class="btn btn-primary">View Due List</a>
        <a href="<?= BASE_URL; ?>/rent/index.php" class="btn btn-secondary">Manage Rent</a>
        <a href="<?= BASE_URL; ?>/rooms/index.php" class="btn btn-secondary">Rooms Inventory</a>
    </div>
</div>

<!-- 6 Stats Boxes: Total Rooms, Occupied, Vacant, Total Rent Due, Total Collected, Total Remaining -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <!-- Box 1: Total Rooms -->
    <div class="stat-card">
        <span class="stat-title">Total Rooms</span>
        <div class="stat-value"><?= $totalRooms; ?></div>
        <span class="stat-subtext">All hostel rooms</span>
    </div>

    <!-- Box 2: Occupied -->
    <div class="stat-card">
        <span class="stat-title">Occupied</span>
        <div class="stat-value" style="color: var(--primary);"><?= $occupiedCount; ?></div>
        <span class="stat-subtext">Rooms with active student</span>
    </div>

    <!-- Box 3: Vacant -->
    <div class="stat-card">
        <span class="stat-title">Vacant</span>
        <div class="stat-value" style="color: <?= $vacantCount > 0 ? 'var(--success)' : 'var(--text-muted)'; ?>;"><?= $vacantCount; ?></div>
        <span class="stat-subtext">Available for students</span>
    </div>

    <!-- Box 4: Total Rent Due -->
    <div class="stat-card">
        <span class="stat-title">Total Rent Due</span>
        <div class="stat-value">Rs <?= number_format($totalRentDue, 0); ?></div>
        <span class="stat-subtext">Rent for <?= date('M Y'); ?></span>
    </div>

    <!-- Box 5: Total Collected -->
    <div class="stat-card">
        <span class="stat-title">Total Collected</span>
        <div class="stat-value" style="color: var(--success);">Rs <?= number_format($totalCollected, 0); ?></div>
        <span class="stat-subtext">Received this month</span>
    </div>

    <!-- Box 6: Total Remaining -->
    <div class="stat-card">
        <span class="stat-title">Total Remaining</span>
        <div class="stat-value" style="color: <?= $totalRemaining > 0 ? 'var(--danger)' : 'var(--text-main)'; ?>;">
            Rs <?= number_format($totalRemaining, 0); ?>
        </div>
        <span class="stat-subtext">Outstanding dues</span>
    </div>
</div>

<!-- Vacant Rooms List -->
<div class="card" style="max-width: 100%;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 style="margin: 0;">Vacant Rooms</h3>
        <span class="badge" style="background-color: var(--primary-light); color: var(--primary); border: 1px solid var(--primary-border);">
            <?= count($vacantRoomsList); ?> Vacant
        </span>
    </div>
    <div class="card-body">
        <?php if (empty($vacantRoomsList)): ?>
            <div style="padding: 16px; text-align: center; color: var(--text-muted); font-weight: 500;">
                No vacant rooms available. All rooms are occupied.
            </div>
        <?php else: ?>
            <p style="color: var(--text-muted); font-size: 0.88rem; margin-bottom: 16px;">
                The following rooms currently have no active students and are ready for assignment:
            </p>
            <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                <?php foreach ($vacantRoomsList as $vRoom): ?>
                    <span class="badge" style="background-color: var(--success-bg); color: var(--success); border: 1px solid var(--success-border); padding: 8px 16px; font-size: 0.95rem; font-weight: 700;">
                        Room <?= e($vRoom); ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>