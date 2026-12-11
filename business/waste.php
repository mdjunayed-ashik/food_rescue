<?php
// business/waste.php - record spoiled / expired / unsafe food
// DBMS concepts: CHECK constraint (exactly ONE source: batch OR production), TRANSACTION + row lock,
// ledger entry (Inventory_Transactions WASTE) for batch waste, LEFT JOINs to list waste from both sources.
require_once __DIR__ . '/../includes/inventory.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

mark_expired_batches($pdo);

$reasons = ['EXPIRED', 'SPOILED', 'UNSAFE', 'DAMAGED', 'OTHER'];
$errors  = [];
$v = ['source_type' => 'BATCH', 'batch_id' => '', 'production_id' => '', 'wasted_quantity' => '',
      'waste_reason' => 'EXPIRED', 'waste_date' => date('Y-m-d\TH:i'), 'remarks' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
    $qty   = parse_decimal($v['wasted_quantity']);
    $wDate = parse_datetime($v['waste_date']);

    if (!in_array($v['source_type'], ['BATCH', 'PRODUCTION'], true)) $errors[] = 'Choose a source.';
    if ($qty === null)                                               $errors[] = 'Wasted quantity must be greater than 0.';
    if ($wDate === null)                                             $errors[] = 'Waste date/time is not valid.';
    if (!in_array($v['waste_reason'], $reasons, true))               $errors[] = 'Choose a reason.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            if ($v['source_type'] === 'BATCH') {
                // lock the batch row + ownership check
                $lock = $pdo->prepare('SELECT ib.batch_id, ib.batch_status FROM Inventory_Batches ib
                                       JOIN Food_Products p ON p.product_id = ib.product_id
                                       WHERE ib.batch_id = ? AND p.business_id = ? FOR UPDATE');
                $lock->execute([(int)$v['batch_id'], $bid]);
                $b = $lock->fetch();
                if (!$b) {
                    $errors[] = 'Batch not found.'; $pdo->rollBack();
                } else {
                    $stock = batch_stock($pdo, (int)$b['batch_id']);
                    if (round($qty, 2) > $stock['available']) {
                        $errors[] = 'Not enough stock in this batch. Available: ' . $stock['available']; $pdo->rollBack();
                    } else {
                        $pdo->prepare('INSERT INTO Waste_Records (batch_id, production_id, wasted_quantity, waste_reason, waste_date, remarks) VALUES (?,NULL,?,?,?,?)')
                            ->execute([(int)$b['batch_id'], $qty, $v['waste_reason'], $wDate, $v['remarks'] ?: null]);
                        $wasteId = (int)$pdo->lastInsertId();
                        // every stock change is written to the ledger
                        $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES (?, 'WASTE', ?, ?)")
                            ->execute([(int)$b['batch_id'], $qty, $wasteId]);
                        // nothing left and nothing reserved -> DEPLETED
                        $after = batch_stock($pdo, (int)$b['batch_id']);
                        if ($b['batch_status'] === 'AVAILABLE' && $after['available'] <= 0 && $after['reserved'] <= 0) {
                            $pdo->prepare("UPDATE Inventory_Batches SET batch_status = 'DEPLETED' WHERE batch_id = ?")->execute([(int)$b['batch_id']]);
                        }
                        $pdo->commit();
                        flash('success', 'Waste recorded.');
                        redirect('/business/waste.php');
                    }
                }
            } else {
                $lock = $pdo->prepare('SELECT pr.production_id FROM Production_Records pr
                                       JOIN Food_Products p ON p.product_id = pr.product_id
                                       WHERE pr.production_id = ? AND p.business_id = ? FOR UPDATE');
                $lock->execute([(int)$v['production_id'], $bid]);
                $prId = $lock->fetchColumn();
                if (!$prId) {
                    $errors[] = 'Production record not found.'; $pdo->rollBack();
                } else {
                    $stock = production_stock($pdo, (int)$prId);
                    if (round($qty, 2) > $stock['available']) {
                        $errors[] = 'Not enough stock in this production record. Available: ' . $stock['available']; $pdo->rollBack();
                    } else {
                        // The schema's Inventory_Transactions needs a batch_id, so production waste is stored in Waste_Records only.
                        $pdo->prepare('INSERT INTO Waste_Records (batch_id, production_id, wasted_quantity, waste_reason, waste_date, remarks) VALUES (NULL,?,?,?,?,?)')
                            ->execute([(int)$prId, $qty, $v['waste_reason'], $wDate, $v['remarks'] ?: null]);
                        $pdo->commit();
                        flash('success', 'Waste recorded.');
                        redirect('/business/waste.php');
                    }
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = 'Could not save the waste record. Please try again.';
        }
    }
}

$batchOptions = batches_with_stock($pdo, $bid);
$prodOptions  = productions_with_stock($pdo, $bid, false);

// LEFT JOINs: a waste row has EITHER a batch OR a production record
$st = $pdo->prepare("SELECT w.waste_id, w.wasted_quantity, w.waste_reason, w.waste_date, w.remarks,
        COALESCE(p1.product_name, p2.product_name) AS product_name,
        CASE WHEN w.batch_id IS NOT NULL THEN CONCAT('Batch ', ib.batch_number) ELSE CONCAT('Production #', w.production_id) END AS source
    FROM Waste_Records w
    LEFT JOIN Inventory_Batches ib   ON ib.batch_id = w.batch_id
    LEFT JOIN Food_Products p1       ON p1.product_id = ib.product_id
    LEFT JOIN Production_Records pr  ON pr.production_id = w.production_id
    LEFT JOIN Food_Products p2       ON p2.product_id = pr.product_id
    WHERE p1.business_id = ? OR p2.business_id = ?
    ORDER BY w.waste_date DESC LIMIT 50");
$st->execute([$bid, $bid]);
$wasteRows = $st->fetchAll();

$pageTitle = 'Waste';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm"><div class="card-body">
    <h5>Record waste</h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="mb-2"><label class="form-label d-block">Source</label>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="source_type" value="BATCH" id="sB" <?= $v['source_type'] === 'BATCH' ? 'checked' : '' ?>><label class="form-check-label" for="sB">Batch</label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="source_type" value="PRODUCTION" id="sP" <?= $v['source_type'] === 'PRODUCTION' ? 'checked' : '' ?>><label class="form-check-label" for="sP">Production</label></div>
      </div>
      <div class="mb-2" id="batchBox"><label class="form-label">Batch</label>
        <select name="batch_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($batchOptions as $o): ?>
            <option value="<?= (int)$o['batch_id'] ?>" <?= (string)$v['batch_id'] === (string)$o['batch_id'] ? 'selected' : '' ?>>
              <?= e($o['product_name']) ?> / <?= e($o['batch_number']) ?> (<?= e($o['available']) ?> <?= e($o['unit']) ?>, <?= e($o['batch_status']) ?>)
            </option>
          <?php endforeach; ?>
        </select></div>
      <div class="mb-2" id="prodBox"><label class="form-label">Production record</label>
        <select name="production_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($prodOptions as $o): ?>
            <option value="<?= (int)$o['production_id'] ?>" <?= (string)$v['production_id'] === (string)$o['production_id'] ? 'selected' : '' ?>>
              #<?= (int)$o['production_id'] ?> <?= e($o['product_name']) ?> (<?= e($o['available']) ?> <?= e($o['unit']) ?> left)
            </option>
          <?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Wasted quantity</label><input type="number" step="0.01" min="0.01" name="wasted_quantity" class="form-control" value="<?= e($v['wasted_quantity']) ?>"></div>
      <div class="mb-2"><label class="form-label">Reason</label>
        <select name="waste_reason" class="form-select"><?php foreach ($reasons as $r): ?><option <?= $v['waste_reason'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
      <div class="mb-2"><label class="form-label">Time</label><input type="datetime-local" name="waste_date" class="form-control" value="<?= e($v['waste_date']) ?>"></div>
      <div class="mb-3"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control" rows="2"><?= e($v['remarks']) ?></textarea></div>
      <button class="btn btn-danger">Save waste</button>
    </form>
  </div></div>
 </div>
 <div class="col-lg-8">
  <h5>Waste history</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white">
    <thead class="table-light"><tr><th>Date</th><th>Product</th><th>Source</th><th>Qty</th><th>Reason</th><th>Remarks</th></tr></thead>
    <tbody>
    <?php foreach ($wasteRows as $w): ?>
      <tr><td><?= e($w['waste_date']) ?></td><td><?= e($w['product_name']) ?></td><td><?= e($w['source']) ?></td>
          <td><?= e($w['wasted_quantity']) ?></td><td><?= e($w['waste_reason']) ?></td><td><?= e($w['remarks']) ?></td></tr>
    <?php endforeach; if (!$wasteRows): ?><tr><td colspan="6" class="text-muted">No waste recorded.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<script>
// Convenience only: show the select that matches the chosen source. The server checks again.
function showSource() {
  var batch = document.getElementById('sB').checked;
  document.getElementById('batchBox').style.display = batch ? 'block' : 'none';
  document.getElementById('prodBox').style.display  = batch ? 'none' : 'block';
}
document.getElementById('sB').addEventListener('change', showSource);
document.getElementById('sP').addEventListener('change', showSource);
showSource();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
