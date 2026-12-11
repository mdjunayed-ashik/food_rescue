<?php
// org/reports.php - report for a date range: food received, spending, distributions, beneficiaries
// DBMS concepts: multi-table JOINs along the chain Distribution_Records -> Distribution_Items ->
// Beneficiary_Allocations -> Beneficiaries, GROUP BY, COUNT(DISTINCT ...).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
require_once __DIR__ . '/../includes/stats.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];

$getStr = function (string $k): string { return (isset($_GET[$k]) && is_string($_GET[$k])) ? $_GET[$k] : ''; };
$to   = parse_date($getStr('to'))   ?? date('Y-m-d');
$from = parse_date($getStr('from')) ?? date('Y-m-d', strtotime('-30 day'));
if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }

$received = db_rows($pdo, "SELECT p.product_name, p.unit, fl.listing_type, b.business_name, COUNT(*) AS requests, SUM(fr.requested_quantity) AS qty,
            COALESCE(SUM(CASE WHEN t.payment_status = 'PAID' THEN t.amount END), 0) AS paid
        FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id JOIN Food_Products p ON p.product_id = fl.product_id
        JOIN Businesses b ON b.business_id = fl.business_id LEFT JOIN Transactions t ON t.request_id = fr.request_id
        WHERE fr.organization_id = ? AND fr.request_status = 'COMPLETED' AND fr.request_date >= ? AND fr.request_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY p.product_id, p.product_name, p.unit, fl.listing_type, b.business_id, b.business_name ORDER BY qty DESC", [$oid, $from, $to]);

$dist = db_rows($pdo, "SELECT dr.distribution_date, dr.distribution_location, dr.total_people, p.product_name, p.unit, di.quantity_distributed,
            (SELECT COUNT(*) FROM Beneficiary_Allocations ba WHERE ba.distribution_item_id = di.distribution_item_id) AS served
        FROM Distribution_Records dr JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id JOIN Food_Products p ON p.product_id = di.product_id
        WHERE dr.organization_id = ? AND dr.distribution_date >= ? AND dr.distribution_date < DATE_ADD(?, INTERVAL 1 DAY)
        ORDER BY dr.distribution_date DESC", [$oid, $from, $to]);

$byArea = db_rows($pdo, "SELECT COALESCE(be.location, '(no area)') AS area, COUNT(DISTINCT be.beneficiary_id) AS people, SUM(ba.quantity_received) AS qty
        FROM Distribution_Records dr JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
        JOIN Beneficiary_Allocations ba ON ba.distribution_item_id = di.distribution_item_id JOIN Beneficiaries be ON be.beneficiary_id = ba.beneficiary_id
        WHERE dr.organization_id = ? AND dr.distribution_date >= ? AND dr.distribution_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY area ORDER BY qty DESC", [$oid, $from, $to]);

$byPerson = db_rows($pdo, "SELECT be.name, be.location, be.family_size, COUNT(*) AS times, SUM(ba.quantity_received) AS total
        FROM Distribution_Records dr JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
        JOIN Beneficiary_Allocations ba ON ba.distribution_item_id = di.distribution_item_id JOIN Beneficiaries be ON be.beneficiary_id = ba.beneficiary_id
        WHERE dr.organization_id = ? AND dr.distribution_date >= ? AND dr.distribution_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY be.beneficiary_id, be.name, be.location, be.family_size ORDER BY total DESC LIMIT 50", [$oid, $from, $to]);

$recQty  = array_sum(array_map('floatval', array_column($received, 'qty')));
$paidAmt = array_sum(array_map('floatval', array_column($received, 'paid')));
$people  = array_sum(array_map('intval', array_column($dist, 'total_people')));
$distinctServed = (int)db_value($pdo, "SELECT COUNT(DISTINCT ba.beneficiary_id) FROM Distribution_Records dr
        JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id JOIN Beneficiary_Allocations ba ON ba.distribution_item_id = di.distribution_item_id
        WHERE dr.organization_id = ? AND dr.distribution_date >= ? AND dr.distribution_date < DATE_ADD(?, INTERVAL 1 DAY)", [$oid, $from, $to]);

$pageTitle = 'Organization Report';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h4 class="mb-0">Report: <?= e($org['organization_name']) ?></h4>
  <form method="get" class="d-flex flex-wrap gap-2 align-items-center no-print">
    <label class="small">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm" style="width:150px">
    <label class="small">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm" style="width:150px">
    <button class="btn btn-sm btn-success">Show</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Print</button>
  </form>
</div>
<p class="text-muted">Period: <strong><?= e($from) ?></strong> to <strong><?= e($to) ?></strong></p>

<div class="row g-3 mb-4">
  <?= stat_card('Food received (qty)', num($recQty), 'border-success') ?>
  <?= stat_card('Paid (BDT)', num($paidAmt)) ?>
  <?= stat_card('Distributions', count($dist)) ?>
  <?= stat_card('Beneficiaries served', $distinctServed, 'border-primary') ?>
</div>
<p class="small text-muted">People reached (sum of family sizes over all distributions): <strong><?= (int)$people ?></strong></p>

<h5>Food received (completed requests)</h5>
<div class="table-responsive mb-4"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Food</th><th>Type</th><th>From</th><th>Requests</th><th>Quantity</th><th>Paid (BDT)</th></tr></thead><tbody>
  <?php foreach ($received as $r): ?><tr><td><?= e($r['product_name']) ?></td><td><?= any_badge($r['listing_type']) ?></td><td><?= e($r['business_name']) ?></td><td><?= (int)$r['requests'] ?></td>
      <td><?= e(num($r['qty'])) ?> <?= e($r['unit']) ?></td><td><?= $r['listing_type'] === 'DONATION' ? 'free' : e(num($r['paid'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$received): ?><tr><td colspan="6" class="text-muted">Nothing received in this period.</td></tr><?php endif; ?>
  </tbody></table></div>

<h5>Distributions</h5>
<div class="table-responsive mb-4"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Date</th><th>Location</th><th>Food</th><th>Quantity</th><th>People</th><th>Households served</th></tr></thead><tbody>
  <?php foreach ($dist as $d): ?><tr><td><?= e($d['distribution_date']) ?></td><td><?= e($d['distribution_location']) ?></td><td><?= e($d['product_name']) ?></td>
      <td><?= e(num($d['quantity_distributed'])) ?> <?= e($d['unit']) ?></td><td><?= (int)$d['total_people'] ?></td><td><?= (int)$d['served'] ?></td></tr><?php endforeach; ?>
  <?php if (!$dist): ?><tr><td colspan="6" class="text-muted">No distributions in this period.</td></tr><?php endif; ?>
  </tbody></table></div>

<div class="row g-4">
 <div class="col-lg-5">
  <h5>By area</h5>
  <table class="table table-bordered table-sm bg-white"><thead class="table-light"><tr><th>Area</th><th>Households</th><th>Quantity</th></tr></thead><tbody>
  <?php foreach ($byArea as $a): ?><tr><td><?= e($a['area']) ?></td><td><?= (int)$a['people'] ?></td><td><?= e(num($a['qty'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$byArea): ?><tr><td colspan="3" class="text-muted">No data.</td></tr><?php endif; ?>
  </tbody></table>
 </div>
 <div class="col-lg-7">
  <h5>Beneficiaries (who received how much)</h5>
  <table class="table table-bordered table-sm bg-white"><thead class="table-light"><tr><th>Name</th><th>Area</th><th>Family</th><th>Times</th><th>Total received</th></tr></thead><tbody>
  <?php foreach ($byPerson as $p): ?><tr><td><?= e($p['name']) ?></td><td><?= e($p['location']) ?></td><td><?= (int)$p['family_size'] ?></td><td><?= (int)$p['times'] ?></td><td><?= e(num($p['total'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$byPerson): ?><tr><td colspan="5" class="text-muted">No data.</td></tr><?php endif; ?>
  </tbody></table>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
