<?php
// business/reports.php - report for a date range: rescue, waste, sales, stock reconciliation
// DBMS concepts: GROUP BY + SUM, LEFT JOINs (waste from batch OR production), conditional aggregation
// (SUM(CASE WHEN ...)) to rebuild stock from the Inventory_Transactions ledger.
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];
mark_expired_batches($pdo);

$getStr = function (string $k): string { return (isset($_GET[$k]) && is_string($_GET[$k])) ? $_GET[$k] : ''; };
$to   = parse_date($getStr('to'))   ?? date('Y-m-d');
$from = parse_date($getStr('from')) ?? date('Y-m-d', strtotime('-30 day'));
if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }

// 1. food rescued (COMPLETED requests) per product and type
$rescue = db_rows($pdo, "SELECT p.product_name, p.unit, fl.listing_type, COUNT(*) AS requests, SUM(fr.requested_quantity) AS qty,
            SUM(CASE WHEN fl.listing_type = 'DISCOUNTED_SALE' THEN fr.requested_quantity * fl.discounted_price ELSE 0 END) AS amount
        FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id JOIN Food_Products p ON p.product_id = fl.product_id
        WHERE fl.business_id = ? AND fr.request_status = 'COMPLETED' AND fr.request_date >= ? AND fr.request_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY p.product_id, p.product_name, p.unit, fl.listing_type ORDER BY qty DESC", [$bid, $from, $to]);

// 2. waste per product and reason (batch waste OR production waste)
$waste = db_rows($pdo, "SELECT COALESCE(p1.product_name, p2.product_name) AS product_name, w.waste_reason, SUM(w.wasted_quantity) AS q
        FROM Waste_Records w
        LEFT JOIN Inventory_Batches ib  ON ib.batch_id = w.batch_id
        LEFT JOIN Food_Products p1      ON p1.product_id = ib.product_id
        LEFT JOIN Production_Records pr ON pr.production_id = w.production_id
        LEFT JOIN Food_Products p2      ON p2.product_id = pr.product_id
        WHERE (p1.business_id = ? OR p2.business_id = ?) AND w.waste_date >= ? AND w.waste_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY product_name, w.waste_reason ORDER BY q DESC", [$bid, $bid, $from, $to]);

// 3. sales per product
$sales = db_rows($pdo, "SELECT p.product_name, p.unit, SUM(s.quantity_sold) AS qty, SUM(s.total_amount) AS amount
        FROM Sales_Records s JOIN Production_Records pr ON pr.production_id = s.production_id JOIN Food_Products p ON p.product_id = pr.product_id
        WHERE p.business_id = ? AND s.sale_date >= ? AND s.sale_date < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY p.product_id, p.product_name, p.unit ORDER BY amount DESC", [$bid, $from, $to]);

// 4. stock reconciliation from the ledger (current, not date-filtered)
$stock = db_rows($pdo, "SELECT ib.batch_id, p.product_name, p.unit, ib.batch_number, ib.batch_status, ib.expiry_date, ib.quantity AS received,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'WASTE'       THEN t.quantity END), 0) AS wasted,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RESERVATION' THEN t.quantity END), 0) AS res,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RELEASE'     THEN t.quantity END), 0) AS rel,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RESCUE'      THEN t.quantity END), 0) AS resc
        FROM Inventory_Batches ib JOIN Food_Products p ON p.product_id = ib.product_id
        LEFT JOIN Inventory_Transactions t ON t.batch_id = ib.batch_id
        WHERE p.business_id = ?
        GROUP BY ib.batch_id, p.product_name, p.unit, ib.batch_number, ib.batch_status, ib.expiry_date, ib.quantity
        ORDER BY ib.expiry_date", [$bid]);

$rescuedQty = array_sum(array_map('floatval', array_column($rescue, 'qty')));
$rescueAmt  = array_sum(array_map('floatval', array_column($rescue, 'amount')));
$wasteQty   = array_sum(array_map('floatval', array_column($waste, 'q')));
$salesAmt   = array_sum(array_map('floatval', array_column($sales, 'amount')));
$rate = ($rescuedQty + $wasteQty) > 0 ? round($rescuedQty / ($rescuedQty + $wasteQty) * 100, 1) : 0;

$pageTitle = 'Business Report';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h4 class="mb-0">Report: <?= e($biz['business_name']) ?></h4>
  <form method="get" class="d-flex flex-wrap gap-2 align-items-center no-print">
    <label class="small">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm" style="width:150px">
    <label class="small">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm" style="width:150px">
    <button class="btn btn-sm btn-success">Show</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Print</button>
  </form>
</div>
<p class="text-muted">Period: <strong><?= e($from) ?></strong> to <strong><?= e($to) ?></strong></p>

<div class="row g-3 mb-4">
  <?= stat_card('Food rescued (qty)', num($rescuedQty), 'border-success') ?>
  <?= stat_card('Income from rescue (BDT)', num($rescueAmt)) ?>
  <?= stat_card('Food wasted (qty)', num($wasteQty), 'border-danger') ?>
  <?= stat_card('Rescue rate %', num($rate), 'border-primary') ?>
</div>
<p class="small text-muted">Rescue rate = rescued / (rescued + wasted) x 100. Quantities of different units are added together, so use it as a rough indicator.</p>

<h5>Food rescued (completed requests)</h5>
<div class="table-responsive mb-4"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Product</th><th>Type</th><th>Requests</th><th>Quantity</th><th>Amount (BDT)</th></tr></thead><tbody>
  <?php foreach ($rescue as $r): ?><tr><td><?= e($r['product_name']) ?></td><td><?= any_badge($r['listing_type']) ?></td><td><?= (int)$r['requests'] ?></td>
      <td><?= e(num($r['qty'])) ?> <?= e($r['unit']) ?></td><td><?= $r['listing_type'] === 'DONATION' ? '-' : e(num($r['amount'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$rescue): ?><tr><td colspan="5" class="text-muted">No completed rescues in this period.</td></tr><?php endif; ?>
  </tbody></table></div>

<h5>Waste</h5>
<div class="table-responsive mb-4"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Product</th><th>Reason</th><th>Quantity</th></tr></thead><tbody>
  <?php foreach ($waste as $w): ?><tr><td><?= e($w['product_name']) ?></td><td><?= e($w['waste_reason']) ?></td><td><?= e(num($w['q'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$waste): ?><tr><td colspan="3" class="text-muted">No waste recorded in this period.</td></tr><?php endif; ?>
  </tbody></table></div>

<h5>Sales</h5>
<div class="table-responsive mb-4"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Product</th><th>Quantity sold</th><th>Amount (BDT)</th></tr></thead><tbody>
  <?php foreach ($sales as $s): ?><tr><td><?= e($s['product_name']) ?></td><td><?= e(num($s['qty'])) ?> <?= e($s['unit']) ?></td><td><?= e(num($s['amount'])) ?></td></tr><?php endforeach; ?>
  <?php if ($sales): ?><tr class="table-light fw-semibold"><td colspan="2">Total</td><td><?= e(num($salesAmt)) ?></td></tr>
  <?php else: ?><tr><td colspan="3" class="text-muted">No sales in this period.</td></tr><?php endif; ?>
  </tbody></table></div>

<h5>Batch stock reconciliation (from the inventory ledger)</h5>
<div class="table-responsive"><table class="table table-bordered table-sm bg-white">
  <thead class="table-light"><tr><th>Product</th><th>Batch</th><th>Status</th><th>Expiry</th><th>Received</th><th>Wasted</th><th>Rescued</th><th>Reserved</th><th>Available</th></tr></thead><tbody>
  <?php foreach ($stock as $b):
      $reservedNow = (float)$b['res'] - (float)$b['rel'] - (float)$b['resc'];
      $avail = (float)$b['received'] - (float)$b['wasted'] - $reservedNow - (float)$b['resc']; ?>
    <tr><td><?= e($b['product_name']) ?></td><td><?= e($b['batch_number']) ?></td><td><?= status_badge($b['batch_status']) ?></td><td><?= e($b['expiry_date']) ?></td>
        <td><?= e(num($b['received'])) ?></td><td><?= e(num($b['wasted'])) ?></td><td><?= e(num($b['resc'])) ?></td><td><?= e(num($reservedNow)) ?></td><td><strong><?= e(num($avail)) ?></strong></td></tr>
  <?php endforeach; if (!$stock): ?><tr><td colspan="9" class="text-muted">No batches.</td></tr><?php endif; ?>
  </tbody></table></div>
<p class="small text-muted">Received = Wasted + Rescued + Reserved + Available. Every number comes from Inventory_Transactions.</p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
