<?php
// org/dashboard.php - cards + charts for the organization
// (this page does NOT use require_approved_org(): that guard redirects here and would loop)
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$user = require_role('ORG');

$st = $pdo->prepare('SELECT organization_id, organization_name, organization_type, verification_status FROM Organizations WHERE user_id = ?');
$st->execute([$user['user_id']]);
$org = $st->fetch();
$approved = $org && $org['verification_status'] === 'APPROVED';

$useCharts = true;
$pageTitle = 'Organization Dashboard';

if ($approved) {
    $oid = (int)$org['organization_id'];
    expire_listings($pdo);

    $received = db_value($pdo, "SELECT COALESCE(SUM(requested_quantity), 0) FROM Food_Requests WHERE organization_id = ? AND request_status = 'COMPLETED'", [$oid]);
    $completed = db_value($pdo, "SELECT COUNT(*) FROM Food_Requests WHERE organization_id = ? AND request_status = 'COMPLETED'", [$oid]);
    $active = db_value($pdo, "SELECT COUNT(*) FROM Food_Requests WHERE organization_id = ? AND request_status IN ('PENDING','APPROVED')", [$oid]);
    $paid = db_value($pdo, "SELECT COALESCE(SUM(t.amount), 0) FROM Transactions t JOIN Food_Requests fr ON fr.request_id = t.request_id
                            WHERE fr.organization_id = ? AND t.payment_status = 'PAID'", [$oid]);
    $benCount = db_value($pdo, 'SELECT COUNT(*) FROM Beneficiaries WHERE organization_id = ?', [$oid]);
    // brief query: beneficiaries served = DISTINCT beneficiaries that received something
    $served = db_value($pdo, "SELECT COUNT(DISTINCT ba.beneficiary_id) FROM Distribution_Records dr
                              JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
                              JOIN Beneficiary_Allocations ba ON ba.distribution_item_id = di.distribution_item_id
                              WHERE dr.organization_id = ?", [$oid]);
    $distCount = db_value($pdo, 'SELECT COUNT(*) FROM Distribution_Records WHERE organization_id = ?', [$oid]);
    $people = db_value($pdo, 'SELECT COALESCE(SUM(total_people), 0) FROM Distribution_Records WHERE organization_id = ?', [$oid]);
    $activeDeliveries = db_value($pdo, "SELECT COUNT(*) FROM Deliveries d JOIN Food_Requests fr ON fr.request_id = d.request_id
                                        WHERE fr.organization_id = ? AND d.delivery_status IN ('ASSIGNED','PICKED_UP')", [$oid]);

    $byStatus = db_rows($pdo, 'SELECT request_status, COUNT(*) AS n FROM Food_Requests WHERE organization_id = ? GROUP BY request_status', [$oid]);
    $byMonth = db_rows($pdo, "SELECT DATE_FORMAT(dr.distribution_date, '%Y-%m') AS m, SUM(di.quantity_distributed) AS q
                              FROM Distribution_Records dr JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
                              WHERE dr.organization_id = ? GROUP BY m ORDER BY m", [$oid]);
}
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3"><?= e($org['organization_name'] ?? '') ?> <small class="text-muted fs-6">(<?= e($org['organization_type'] ?? '') ?>)</small></h4>
<?php if (!$approved): ?>
  <div class="alert alert-warning">Your organization is not verified yet. You can use the system after the admin approves it.</div>
<?php else: ?>
<div class="row g-3 mb-3">
  <?= stat_card('Open requests', $active) ?>
  <?= stat_card('Completed requests', $completed, 'border-success') ?>
  <?= stat_card('Food received (qty)', num($received), 'border-success') ?>
  <?= stat_card('Total paid (BDT)', num($paid)) ?>
  <?= stat_card('Beneficiaries', $benCount) ?>
  <?= stat_card('Beneficiaries served', $served, 'border-primary') ?>
  <?= stat_card('Distributions', $distCount) ?>
  <?= stat_card('People reached', $people, 'border-primary') ?>
</div>
<p class="text-muted">Deliveries in progress: <strong><?= (int)$activeDeliveries ?></strong></p>
<div class="row g-3 mb-3">
  <div class="col-md-6"><?= chart_card('chReq', 'My requests by status', 'doughnut', array_column($byStatus, 'request_status'), array_column($byStatus, 'n'), 'Requests') ?></div>
  <div class="col-md-6"><?= chart_card('chMonth', 'Food distributed per month (qty)', 'bar', array_column($byMonth, 'm'), array_column($byMonth, 'q'), 'Quantity') ?></div>
</div>
<a class="btn btn-success" href="<?= BASE_URL ?>/org/browse.php">Browse food</a>
<a class="btn btn-outline-success" href="<?= BASE_URL ?>/org/requests.php">My requests</a>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
