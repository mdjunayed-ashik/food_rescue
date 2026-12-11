<?php
// business/dashboard.php - summary cards, charts and expiry alerts
// DBMS concepts: aggregate queries (COUNT, SUM, GROUP BY) over JOINed tables; totals use only COMPLETED requests.
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

mark_expired_batches($pdo);
expire_listings($pdo);

$completedSql = "SELECT COALESCE(SUM(fr.requested_quantity), 0) FROM Food_Requests fr
                 JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                 WHERE fl.business_id = ? AND fl.listing_type = ? AND fr.request_status = 'COMPLETED'";
$donated = db_value($pdo, $completedSql, [$bid, 'DONATION']);
$rescued = db_value($pdo, $completedSql, [$bid, 'DISCOUNTED_SALE']);
$revenue = db_value($pdo, "SELECT COALESCE(SUM(t.amount), 0) FROM Transactions t
        JOIN Food_Requests fr ON fr.request_id = t.request_id JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
        WHERE fl.business_id = ? AND fr.request_status = 'COMPLETED' AND t.payment_status = 'PAID'", [$bid]);

$wasteJoin = "FROM Waste_Records w
        LEFT JOIN Inventory_Batches ib  ON ib.batch_id = w.batch_id
        LEFT JOIN Food_Products p1      ON p1.product_id = ib.product_id
        LEFT JOIN Production_Records pr ON pr.production_id = w.production_id
        LEFT JOIN Food_Products p2      ON p2.product_id = pr.product_id
        WHERE p1.business_id = ? OR p2.business_id = ?";
$wasteTotal = db_value($pdo, "SELECT COALESCE(SUM(w.wasted_quantity), 0) " . $wasteJoin, [$bid, $bid]);
$wasteByReason = db_rows($pdo, "SELECT w.waste_reason AS reason, SUM(w.wasted_quantity) AS q " . $wasteJoin . " GROUP BY w.waste_reason ORDER BY q DESC", [$bid, $bid]);

$productCount  = db_value($pdo, 'SELECT COUNT(*) FROM Food_Products WHERE business_id = ?', [$bid]);
$activeBatches = db_value($pdo, "SELECT COUNT(*) FROM Inventory_Batches ib JOIN Food_Products p ON p.product_id = ib.product_id
                                 WHERE p.business_id = ? AND ib.batch_status = 'AVAILABLE'", [$bid]);
$pendingReq    = db_value($pdo, "SELECT COUNT(*) FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                                 WHERE fl.business_id = ? AND fr.request_status = 'PENDING'", [$bid]);
$near = near_expiry_batches($pdo, $bid);

// sales per day, last 7 days (days without sales = 0)
$salesRows = db_rows($pdo, "SELECT DATE(s.sale_date) AS d, SUM(s.total_amount) AS total FROM Sales_Records s
        JOIN Production_Records pr ON pr.production_id = s.production_id JOIN Food_Products p ON p.product_id = pr.product_id
        WHERE p.business_id = ? AND s.sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(s.sale_date)", [$bid]);
$byDay = [];
foreach ($salesRows as $r) { $byDay[$r['d']] = (float)$r['total']; }
$dayLabels = []; $dayValues = [];
for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $dayLabels[] = date('d M', strtotime($d)); $dayValues[] = $byDay[$d] ?? 0; }

$soon = array_filter(productions_with_stock($pdo, $bid, true), function ($r) {
    return $r['safe_until'] !== null && strtotime($r['safe_until']) <= time() + 86400;
});

$useCharts = true;
$pageTitle = 'Business Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3"><?= e($biz['business_name']) ?> <small class="text-muted fs-6">(<?= e($biz['business_type']) ?>)</small></h4>
<div class="row g-3 mb-3">
  <?= stat_card('Products', $productCount) ?>
  <?= stat_card('Available batches', $activeBatches) ?>
  <?= stat_card('Expiring in 3 days', count($near), 'border-warning') ?>
  <?= stat_card('Pending requests', $pendingReq) ?>
  <?= stat_card('Donated (completed)', num($donated), 'border-success') ?>
  <?= stat_card('Rescued by sale (completed)', num($rescued), 'border-primary') ?>
  <?= stat_card('Revenue from rescue (BDT)', num($revenue)) ?>
  <?= stat_card('Total waste (qty)', num($wasteTotal), 'border-danger') ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4"><?= chart_card('chDonVsRes', 'Donated vs rescued (completed qty)', 'doughnut', ['Donated', 'Rescued by sale'], [$donated, $rescued]) ?></div>
  <div class="col-md-4"><?= chart_card('chWaste', 'Waste by reason (qty)', 'bar', array_column($wasteByReason, 'reason'), array_column($wasteByReason, 'q'), 'Waste') ?></div>
  <div class="col-md-4"><?= chart_card('chSales', 'Sales, last 7 days (BDT)', 'line', $dayLabels, $dayValues, 'Sales') ?></div>
</div>

<h5>Batches expiring within 3 days</h5>
<div class="table-responsive mb-4"><table class="table table-bordered bg-white">
  <thead class="table-light"><tr><th>Product</th><th>Batch</th><th>Quantity</th><th>Expiry</th><th>Days left</th></tr></thead><tbody>
  <?php foreach ($near as $n): ?>
    <tr class="<?= (int)$n['days_left'] <= 1 ? 'table-danger' : 'table-warning' ?>">
      <td><?= e($n['product_name']) ?></td><td><?= e($n['batch_number']) ?></td><td><?= e($n['quantity']) ?> <?= e($n['unit']) ?></td><td><?= e($n['expiry_date']) ?></td><td><?= (int)$n['days_left'] ?></td></tr>
  <?php endforeach; if (!$near): ?><tr><td colspan="5" class="text-muted">Nothing is about to expire.</td></tr><?php endif; ?>
  </tbody></table></div>

<h5>Production stock becoming unsafe within 24 hours</h5>
<div class="table-responsive"><table class="table table-bordered bg-white">
  <thead class="table-light"><tr><th>#</th><th>Product</th><th>Available</th><th>Safe until</th></tr></thead><tbody>
  <?php foreach ($soon as $s): ?>
    <tr class="table-warning"><td><?= (int)$s['production_id'] ?></td><td><?= e($s['product_name']) ?></td><td><?= e($s['available']) ?> <?= e($s['unit']) ?></td><td><?= e($s['safe_until']) ?></td></tr>
  <?php endforeach; if (!$soon): ?><tr><td colspan="4" class="text-muted">None.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
