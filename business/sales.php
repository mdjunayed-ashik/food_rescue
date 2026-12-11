<?php
// business/sales.php - record sales of produced food
// DBMS concepts: TRANSACTION + row lock (SELECT ... FOR UPDATE) so two sales cannot oversell
// the same production record; total_amount is calculated on the server.
require_once __DIR__ . '/../includes/inventory.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

$errors = [];
$v = ['production_id' => '', 'quantity_sold' => '', 'unit_price' => '', 'sale_date' => date('Y-m-d\TH:i')];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
    $prId  = (int)$v['production_id'];
    $qty   = parse_decimal($v['quantity_sold']);
    $price = parse_decimal($v['unit_price']);
    $sDate = parse_datetime($v['sale_date']);

    if ($prId <= 0)        $errors[] = 'Choose a production record.';
    if ($qty === null)     $errors[] = 'Quantity sold must be greater than 0.';
    if ($price === null)   $errors[] = 'Unit price must be greater than 0.';
    if ($sDate === null)   $errors[] = 'Sale date/time is not valid.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            // Lock the production row (and check it belongs to this business)
            $lock = $pdo->prepare('SELECT pr.production_date, pr.safe_until FROM Production_Records pr
                                   JOIN Food_Products p ON p.product_id = pr.product_id
                                   WHERE pr.production_id = ? AND p.business_id = ? FOR UPDATE');
            $lock->execute([$prId, $bid]);
            $pr = $lock->fetch();

            if (!$pr) {
                $errors[] = 'Production record not found.';
                $pdo->rollBack();
            } elseif ($pr['safe_until'] !== null && strtotime($pr['safe_until']) <= time()) {
                $errors[] = 'This food is past its safe-until time and cannot be sold.';
                $pdo->rollBack();
            } elseif ($sDate < $pr['production_date']) {
                $errors[] = 'Sale time cannot be before the production time.';
                $pdo->rollBack();
            } else {
                $stock = production_stock($pdo, $prId);
                if (round($qty, 2) > $stock['available']) {
                    $errors[] = 'Not enough stock. Available: ' . $stock['available'];
                    $pdo->rollBack();
                } else {
                    $total = round($qty * $price, 2);
                    $pdo->prepare('INSERT INTO Sales_Records (production_id, quantity_sold, unit_price, total_amount, sale_date) VALUES (?,?,?,?,?)')
                        ->execute([$prId, $qty, $price, $total, $sDate]);
                    $pdo->commit();
                    flash('success', 'Sale recorded. Total: BDT ' . number_format($total, 2));
                    redirect('/business/sales.php');
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = 'Could not save the sale. Please try again.';
        }
    }
}

$options = productions_with_stock($pdo, $bid, true);

$st = $pdo->prepare('SELECT s.sale_id, p.product_name, p.unit, s.quantity_sold, s.unit_price, s.total_amount, s.sale_date
                     FROM Sales_Records s
                     JOIN Production_Records pr ON pr.production_id = s.production_id
                     JOIN Food_Products p ON p.product_id = pr.product_id
                     WHERE p.business_id = ? ORDER BY s.sale_date DESC LIMIT 50');
$st->execute([$bid]);
$sales = $st->fetchAll();

$pageTitle = 'Sales';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm"><div class="card-body">
    <h5>Record a sale</h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <?php if (!$options): ?><div class="alert alert-info">No safe production stock available. Add one in the Production page.</div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="mb-2"><label class="form-label">Production record</label>
        <select name="production_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($options as $o): ?>
            <option value="<?= (int)$o['production_id'] ?>" <?= (string)$v['production_id'] === (string)$o['production_id'] ? 'selected' : '' ?>>
              #<?= (int)$o['production_id'] ?> <?= e($o['product_name']) ?> - <?= e($o['available']) ?> <?= e($o['unit']) ?> left
            </option>
          <?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Quantity sold</label><input type="number" step="0.01" min="0.01" name="quantity_sold" class="form-control" value="<?= e($v['quantity_sold']) ?>"></div>
      <div class="mb-2"><label class="form-label">Unit price (BDT)</label><input type="number" step="0.01" min="0.01" name="unit_price" class="form-control" value="<?= e($v['unit_price']) ?>"></div>
      <div class="mb-3"><label class="form-label">Sale time</label><input type="datetime-local" name="sale_date" class="form-control" value="<?= e($v['sale_date']) ?>"></div>
      <button class="btn btn-success">Save sale</button>
    </form>
  </div></div>
 </div>
 <div class="col-lg-8">
  <h5>Recent sales</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white">
    <thead class="table-light"><tr><th>Date</th><th>Product</th><th>Qty</th><th>Unit price</th><th>Total (BDT)</th></tr></thead>
    <tbody>
    <?php foreach ($sales as $s): ?>
      <tr><td><?= e($s['sale_date']) ?></td><td><?= e($s['product_name']) ?></td><td><?= e($s['quantity_sold']) ?> <?= e($s['unit']) ?></td>
          <td><?= e($s['unit_price']) ?></td><td><?= e($s['total_amount']) ?></td></tr>
    <?php endforeach; if (!$sales): ?><tr><td colspan="5" class="text-muted">No sales yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
