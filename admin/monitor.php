<?php
// admin/monitor.php - read-only monitor of ALL listings, requests and payments
// DBMS concept: multi-table JOINs across the whole workflow (listing -> request -> transaction).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$admin = require_role('ADMIN');
expire_listings($pdo);

$tab = $_GET['tab'] ?? 'listings';
if (!in_array($tab, ['listings', 'requests', 'payments'], true)) { $tab = 'listings'; }

$rows = []; $paidTotal = 0;
if ($tab === 'listings') {
    $rows = db_rows($pdo, "SELECT fl.listing_id, b.business_name, p.product_name, p.unit, fl.listing_type, fl.quantity, fl.original_price, fl.discounted_price,
            fl.safe_until, fl.listing_status,
            fl.quantity - COALESCE((SELECT SUM(fr.requested_quantity) FROM Food_Requests fr WHERE fr.listing_id = fl.listing_id
                                    AND fr.request_status IN ('APPROVED','COMPLETED')), 0) AS remaining
        FROM Food_Listings fl JOIN Businesses b ON b.business_id = fl.business_id JOIN Food_Products p ON p.product_id = fl.product_id
        ORDER BY fl.listing_id DESC LIMIT 200");
} elseif ($tab === 'requests') {
    $rows = db_rows($pdo, "SELECT fr.request_id, o.organization_name, b.business_name, p.product_name, p.unit, fr.requested_quantity, fr.request_date,
            fr.request_status, fl.listing_type, t.payment_status
        FROM Food_Requests fr
        JOIN Food_Listings fl ON fl.listing_id = fr.listing_id JOIN Organizations o ON o.organization_id = fr.organization_id
        JOIN Businesses b ON b.business_id = fl.business_id JOIN Food_Products p ON p.product_id = fl.product_id
        LEFT JOIN Transactions t ON t.request_id = fr.request_id
        ORDER BY fr.request_id DESC LIMIT 200");
} else {
    $rows = db_rows($pdo, "SELECT t.transaction_id, t.request_id, o.organization_name, b.business_name, t.amount, t.payment_method,
            t.payment_status, t.transaction_reference, t.payment_date
        FROM Transactions t JOIN Food_Requests fr ON fr.request_id = t.request_id JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
        JOIN Organizations o ON o.organization_id = fr.organization_id JOIN Businesses b ON b.business_id = fl.business_id
        ORDER BY t.transaction_id DESC LIMIT 200");
    $paidTotal = db_value($pdo, "SELECT COALESCE(SUM(amount), 0) FROM Transactions WHERE payment_status = 'PAID'");
}

$pageTitle = 'Monitor';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">System monitor</h4>
<ul class="nav nav-tabs mb-3">
  <?php foreach (['listings' => 'Listings', 'requests' => 'Requests', 'payments' => 'Payments'] as $k => $label): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/monitor.php?tab=<?= $k ?>"><?= $label ?></a></li>
  <?php endforeach; ?>
</ul>

<div class="table-responsive"><table class="table table-bordered table-sm bg-white align-middle">
<?php if ($tab === 'listings'): ?>
  <thead class="table-light"><tr><th>#</th><th>Business</th><th>Food</th><th>Type</th><th>Qty / left</th><th>Price</th><th>Safe until</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= (int)$r['listing_id'] ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['product_name']) ?></td><td><?= any_badge($r['listing_type']) ?></td>
        <td><?= e(num($r['quantity'])) ?> / <?= e(num($r['remaining'])) ?> <?= e($r['unit']) ?></td>
        <td><?= $r['listing_type'] === 'DONATION' ? 'Free' : e($r['original_price']) . ' → ' . e($r['discounted_price']) ?></td>
        <td><?= e($r['safe_until']) ?></td><td><?= any_badge($r['listing_status']) ?></td></tr>
  <?php endforeach; ?>
<?php elseif ($tab === 'requests'): ?>
  <thead class="table-light"><tr><th>#</th><th>Organization</th><th>Business</th><th>Food</th><th>Type</th><th>Qty</th><th>Date</th><th>Payment</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= (int)$r['request_id'] ?></td><td><?= e($r['organization_name']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['product_name']) ?></td>
        <td><?= any_badge($r['listing_type']) ?></td><td><?= e(num($r['requested_quantity'])) ?> <?= e($r['unit']) ?></td><td><?= e($r['request_date']) ?></td>
        <td><?= $r['payment_status'] ? any_badge($r['payment_status']) : '-' ?></td><td><?= any_badge($r['request_status']) ?></td></tr>
  <?php endforeach; ?>
<?php else: ?>
  <thead class="table-light"><tr><th>#</th><th>Request</th><th>Organization</th><th>Business</th><th>Amount (BDT)</th><th>Method</th><th>Status</th><th>Reference</th><th>Paid at</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= (int)$r['transaction_id'] ?></td><td>#<?= (int)$r['request_id'] ?></td><td><?= e($r['organization_name']) ?></td><td><?= e($r['business_name']) ?></td>
        <td><?= e($r['amount']) ?></td><td><?= e($r['payment_method']) ?></td><td><?= any_badge($r['payment_status']) ?></td><td><?= e($r['transaction_reference']) ?></td><td><?= e($r['payment_date']) ?></td></tr>
  <?php endforeach; ?>
<?php endif; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="text-muted">Nothing to show.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php if ($tab === 'payments'): ?><p>Total PAID: <strong>BDT <?= e(num($paidTotal)) ?></strong></p><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
