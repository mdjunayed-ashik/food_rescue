<?php
// admin/dashboard.php - system analytics (cards + charts)
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$user = require_role('ADMIN');          // role guard

mark_expired_batches($pdo);
expire_listings($pdo);

$completedSql = "SELECT COALESCE(SUM(fr.requested_quantity), 0) FROM Food_Requests fr
                 JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                 WHERE fl.listing_type = ? AND fr.request_status = 'COMPLETED'";
$donated = db_value($pdo, $completedSql, ['DONATION']);
$rescued = db_value($pdo, $completedSql, ['DISCOUNTED_SALE']);

$totalUsers   = db_value($pdo, 'SELECT COUNT(*) FROM Users');
$pending      = db_value($pdo, "SELECT (SELECT COUNT(*) FROM Businesses WHERE verification_status = 'PENDING')
                                     + (SELECT COUNT(*) FROM Organizations WHERE verification_status = 'PENDING')");
$blocked      = db_value($pdo, "SELECT COUNT(*) FROM Users WHERE account_status = 'BLOCKED'");
$openListings = db_value($pdo, "SELECT COUNT(*) FROM Food_Listings WHERE listing_status = 'AVAILABLE' AND safe_until > NOW()");
$completedReq = db_value($pdo, "SELECT COUNT(*) FROM Food_Requests WHERE request_status = 'COMPLETED'");
$paid         = db_value($pdo, "SELECT COALESCE(SUM(amount), 0) FROM Transactions WHERE payment_status = 'PAID'");
$wasteTotal   = db_value($pdo, 'SELECT COALESCE(SUM(wasted_quantity), 0) FROM Waste_Records');
$served       = db_value($pdo, 'SELECT COUNT(DISTINCT beneficiary_id) FROM Beneficiary_Allocations');
$openComplaints = db_value($pdo, "SELECT COUNT(*) FROM Complaints WHERE complaint_status IN ('PENDING','IN_PROGRESS')");

$usersByRole = db_rows($pdo, 'SELECT role, COUNT(*) AS n FROM Users GROUP BY role');
$reqByStatus = db_rows($pdo, 'SELECT request_status, COUNT(*) AS n FROM Food_Requests GROUP BY request_status');
// business-wise waste (like the brief query, but for both batch and production waste)
$wasteByBiz = db_rows($pdo, "SELECT b.business_name, SUM(w.wasted_quantity) AS total_waste
        FROM Waste_Records w
        LEFT JOIN Inventory_Batches ib  ON ib.batch_id = w.batch_id
        LEFT JOIN Food_Products p1      ON p1.product_id = ib.product_id
        LEFT JOIN Production_Records pr ON pr.production_id = w.production_id
        LEFT JOIN Food_Products p2      ON p2.product_id = pr.product_id
        JOIN Businesses b ON b.business_id = COALESCE(p1.business_id, p2.business_id)
        GROUP BY b.business_id, b.business_name ORDER BY total_waste DESC LIMIT 5");

$useCharts = true;
$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Admin Dashboard</h4>
<div class="row g-3 mb-3">
  <?= stat_card('Total users', $totalUsers) ?>
  <?= stat_card('Pending approvals', $pending, 'border-warning') ?>
  <?= stat_card('Blocked users', $blocked) ?>
  <?= stat_card('Open complaints', $openComplaints, 'border-danger') ?>
  <?= stat_card('Listings available now', $openListings) ?>
  <?= stat_card('Completed requests', $completedReq, 'border-success') ?>
  <?= stat_card('Donated (completed qty)', num($donated), 'border-success') ?>
  <?= stat_card('Rescued by sale (completed qty)', num($rescued), 'border-primary') ?>
  <?= stat_card('Money paid (BDT)', num($paid)) ?>
  <?= stat_card('Total waste (qty)', num($wasteTotal), 'border-danger') ?>
  <?= stat_card('Beneficiaries served', $served, 'border-primary') ?>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-6 col-lg-3"><?= chart_card('chRole', 'Users by role', 'doughnut', array_column($usersByRole, 'role'), array_column($usersByRole, 'n'), 'Users') ?></div>
  <div class="col-md-6 col-lg-3"><?= chart_card('chReqS', 'Requests by status', 'bar', array_column($reqByStatus, 'request_status'), array_column($reqByStatus, 'n'), 'Requests') ?></div>
  <div class="col-md-6 col-lg-3"><?= chart_card('chDR', 'Donated vs rescued (qty)', 'doughnut', ['Donated', 'Rescued by sale'], [$donated, $rescued]) ?></div>
  <div class="col-md-6 col-lg-3"><?= chart_card('chWB', 'Waste by business (top 5)', 'bar', array_column($wasteByBiz, 'business_name'), array_column($wasteByBiz, 'total_waste'), 'Waste') ?></div>
</div>
<a class="btn btn-success" href="<?= BASE_URL ?>/admin/verify.php">Review pending accounts</a>
<a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/users.php">Manage users</a>
<a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/monitor.php">Monitor listings / requests / payments</a>
<a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/complaints.php">Complaints</a>
<?php require __DIR__ . '/../includes/footer.php'; ?>
