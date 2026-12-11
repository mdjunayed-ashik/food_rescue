<?php
// business/batches.php - Inventory batches CRUD + near-expiry alert list
// DBMS concepts: UNIQUE(product_id, batch_number), TRANSACTION (batch + ledger row together),
// subqueries on the Inventory_Transactions ledger, DATEDIFF for "days left".
require_once __DIR__ . '/../includes/inventory.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

mark_expired_batches($pdo);     // expired batches become EXPIRED automatically

$st = $pdo->prepare('SELECT product_id, product_name, unit FROM Food_Products WHERE business_id = ? ORDER BY product_name');
$st->execute([$bid]);
$products   = $st->fetchAll();
$productIds = array_map('intval', array_column($products, 'product_id'));

// Loads a batch only if it belongs to this business
function load_own_batch(PDO $pdo, int $batchId, int $bid) {
    $st = $pdo->prepare('SELECT ib.*, p.product_name FROM Inventory_Batches ib
                         JOIN Food_Products p ON p.product_id = ib.product_id
                         WHERE ib.batch_id = ? AND p.business_id = ?');
    $st->execute([$batchId, $bid]);
    return $st->fetch();
}

$errors = [];
$v = ['batch_id' => 0, 'product_id' => '', 'batch_number' => '', 'quantity' => '', 'purchase_price' => '',
      'selling_price' => '', 'manufactured_at' => '', 'expiry_date' => '', 'date_type' => 'EXPIRY', 'storage_condition' => ''];
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ---------- DELETE ----------
    if ($action === 'delete') {
        $batchId = (int)($_POST['batch_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $own = $pdo->prepare('SELECT ib.batch_id FROM Inventory_Batches ib JOIN Food_Products p ON p.product_id = ib.product_id
                                  WHERE ib.batch_id = ? AND p.business_id = ? FOR UPDATE');
            $own->execute([$batchId, $bid]);
            if (!$own->fetchColumn()) {
                $pdo->rollBack();
                flash('danger', 'Batch not found.');
            } else {
                $c1 = $pdo->prepare("SELECT COUNT(*) FROM Inventory_Transactions WHERE batch_id = ? AND transaction_type <> 'PURCHASE'");
                $c2 = $pdo->prepare('SELECT COUNT(*) FROM Waste_Records WHERE batch_id = ?');
                $c3 = $pdo->prepare('SELECT COUNT(*) FROM Food_Listings WHERE batch_id = ?');
                $c1->execute([$batchId]); $c2->execute([$batchId]); $c3->execute([$batchId]);
                if ($c1->fetchColumn() > 0 || $c2->fetchColumn() > 0 || $c3->fetchColumn() > 0) {
                    $pdo->rollBack();
                    flash('danger', 'Cannot delete: this batch already has waste, reservation or listing records.');
                } else {
                    $pdo->prepare('DELETE FROM Inventory_Transactions WHERE batch_id = ?')->execute([$batchId]);
                    $pdo->prepare('DELETE FROM Inventory_Batches WHERE batch_id = ?')->execute([$batchId]);
                    $pdo->commit();
                    flash('success', 'Batch deleted.');
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not delete the batch.');
        }
        redirect('/business/batches.php');
    }

    // ---------- ADD / EDIT ----------
    if ($action === 'save') {
        foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
        $batchId = (int)$v['batch_id'];
        $isEdit  = $batchId > 0;
        $today   = date('Y-m-d');
        $old     = null;

        if ($isEdit) {
            $old = load_own_batch($pdo, $batchId, $bid);
            if (!$old)                                    { $errors[] = 'Batch not found.'; }
            elseif ($old['batch_status'] === 'EXPIRED')  { $errors[] = 'Expired batches cannot be edited. Record them as waste instead.'; }
            else { $v['product_id'] = $old['product_id']; $v['quantity'] = $old['quantity']; }
        } else {
            if (!in_array((int)$v['product_id'], $productIds, true)) $errors[] = 'Choose one of your products.';
            if (parse_decimal($v['quantity']) === null)               $errors[] = 'Quantity must be a number greater than 0.';
        }

        if ($v['batch_number'] === '' || mb_strlen($v['batch_number']) > 100) $errors[] = 'Batch number is required.';
        $sell = parse_decimal($v['selling_price']);
        if ($sell === null)                                                    $errors[] = 'Selling price must be greater than 0.';
        $buy = null;
        if ($v['purchase_price'] !== '') {
            $buy = parse_decimal($v['purchase_price'], true);
            if ($buy === null)                                                 $errors[] = 'Purchase price is not valid.';
        }
        $mfg = null;
        if ($v['manufactured_at'] !== '') {
            $mfg = parse_date($v['manufactured_at']);
            if ($mfg === null)                                                 $errors[] = 'Manufactured date is not valid.';
        }
        $exp = parse_date($v['expiry_date']);
        if ($exp === null) {
            $errors[] = 'Expiry date is required.';      // we require it: food safety rules depend on it
        } elseif ((!$isEdit || ($old && $exp !== $old['expiry_date'])) && $exp < $today) {
            $errors[] = 'Expiry date cannot be in the past (expired food is not allowed into stock).';
        }
        if ($mfg && $exp && $mfg > $exp)                                       $errors[] = 'Manufactured date cannot be after the expiry date.';
        if (!in_array($v['date_type'], ['EXPIRY', 'BEST_BEFORE', 'SAFE_UNTIL'], true)) $errors[] = 'Choose a date type.';
        if (mb_strlen($v['storage_condition']) > 150)                          $errors[] = 'Storage condition is too long.';

        if (!$errors) {
            try {
                if ($isEdit) {
                    // quantity is NOT changed: the ledger started with a PURCHASE of that quantity.
                    $pdo->prepare('UPDATE Inventory_Batches SET batch_number = ?, purchase_price = ?, selling_price = ?, manufactured_at = ?,
                                   expiry_date = ?, date_type = ?, storage_condition = ? WHERE batch_id = ?')
                        ->execute([$v['batch_number'], $buy, $sell, $mfg, $exp, $v['date_type'], $v['storage_condition'] ?: null, $batchId]);
                    flash('success', 'Batch updated.');
                } else {
                    $qty = parse_decimal($v['quantity']);
                    $pdo->beginTransaction();   // batch + ledger row are saved together or not at all
                    $pdo->prepare('INSERT INTO Inventory_Batches (product_id, batch_number, quantity, purchase_price, selling_price,
                                   manufactured_at, expiry_date, date_type, storage_condition) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([(int)$v['product_id'], $v['batch_number'], $qty, $buy, $sell, $mfg, $exp, $v['date_type'], $v['storage_condition'] ?: null]);
                    $newId = (int)$pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity) VALUES (?, 'PURCHASE', ?)")
                        ->execute([$newId, $qty]);
                    $pdo->commit();
                    flash('success', 'Batch added.');
                }
                redirect('/business/batches.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                // 23000 = UNIQUE(product_id, batch_number) violated
                $errors[] = ($ex->getCode() === '23000') ? 'This batch number already exists for that product.' : 'Could not save the batch.';
            }
        }
    }
} elseif ((int)($_GET['edit'] ?? 0) > 0) {
    $row = load_own_batch($pdo, (int)$_GET['edit'], $bid);
    if (!$row)                                  { flash('danger', 'Batch not found.'); redirect('/business/batches.php'); }
    if ($row['batch_status'] === 'EXPIRED')     { flash('warning', 'Expired batches cannot be edited.'); redirect('/business/batches.php'); }
    foreach (array_keys($v) as $k) { $v[$k] = (string)($row[$k] ?? ''); }
}
if ((int)$v['batch_id'] > 0) { $editing = load_own_batch($pdo, (int)$v['batch_id'], $bid); }

// List with available stock calculated from the ledger (correlated subqueries)
$st = $pdo->prepare("SELECT ib.batch_id, ib.batch_number, ib.quantity, ib.selling_price, ib.expiry_date, ib.date_type, ib.batch_status,
        p.product_name, p.unit, DATEDIFF(ib.expiry_date, CURDATE()) AS days_left,
        ib.quantity
         - COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'WASTE'), 0)
         - COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'RESERVATION'), 0)
         + COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'RELEASE'), 0)
         AS available
    FROM Inventory_Batches ib JOIN Food_Products p ON p.product_id = ib.product_id
    WHERE p.business_id = ? ORDER BY ib.expiry_date, ib.batch_id");
$st->execute([$bid]);
$batches = $st->fetchAll();
$near    = near_expiry_batches($pdo, $bid);

$pageTitle = 'Batches';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($near): ?>
<div class="alert alert-warning">
  <strong>Expiring within 3 days:</strong>
  <ul class="mb-0">
  <?php foreach ($near as $n): ?>
    <li><?= e($n['product_name']) ?> (batch <?= e($n['batch_number']) ?>, <?= e($n['quantity']) ?> <?= e($n['unit']) ?>) expires <?= e($n['expiry_date']) ?>
        <strong>(<?= (int)$n['days_left'] === 0 ? 'today' : (int)$n['days_left'] . ' day(s) left' ?>)</strong></li>
  <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm"><div class="card-body">
    <h5><?= $editing ? 'Edit batch' : 'Add batch' ?></h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <?php if (!$products): ?><div class="alert alert-info">Add a product first (Products menu).</div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="batch_id" value="<?= (int)$v['batch_id'] ?>">
      <div class="mb-2"><label class="form-label">Product</label>
        <?php if ($editing): ?>
          <input class="form-control" value="<?= e($editing['product_name']) ?>" disabled>
        <?php else: ?>
          <select name="product_id" class="form-select"><option value="">-- choose --</option>
            <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= (string)$v['product_id'] === (string)$p['product_id'] ? 'selected' : '' ?>><?= e($p['product_name']) ?> (<?= e($p['unit']) ?>)</option><?php endforeach; ?>
          </select>
        <?php endif; ?></div>
      <div class="mb-2"><label class="form-label">Batch number</label><input name="batch_number" class="form-control" value="<?= e($v['batch_number']) ?>"></div>
      <div class="mb-2"><label class="form-label">Quantity received</label>
        <input name="quantity" type="number" step="0.01" min="0.01" class="form-control" value="<?= e($v['quantity']) ?>" <?= $editing ? 'disabled' : '' ?>>
        <?php if ($editing): ?><div class="form-text">Fixed after creation. Record losses with the Waste page.</div><?php endif; ?></div>
      <div class="row">
        <div class="col-6 mb-2"><label class="form-label">Purchase price</label><input name="purchase_price" type="number" step="0.01" min="0" class="form-control" value="<?= e($v['purchase_price']) ?>"></div>
        <div class="col-6 mb-2"><label class="form-label">Selling price</label><input name="selling_price" type="number" step="0.01" min="0.01" class="form-control" value="<?= e($v['selling_price']) ?>"></div>
        <div class="col-6 mb-2"><label class="form-label">Manufactured</label><input name="manufactured_at" type="date" class="form-control" value="<?= e($v['manufactured_at']) ?>"></div>
        <div class="col-6 mb-2"><label class="form-label">Expiry date</label><input name="expiry_date" type="date" class="form-control" value="<?= e($v['expiry_date']) ?>"></div>
      </div>
      <div class="mb-2"><label class="form-label">Date type</label>
        <select name="date_type" class="form-select">
          <?php foreach (['EXPIRY', 'BEST_BEFORE', 'SAFE_UNTIL'] as $t): ?><option <?= $v['date_type'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
        </select></div>
      <div class="mb-3"><label class="form-label">Storage condition</label><input name="storage_condition" class="form-control" value="<?= e($v['storage_condition']) ?>"></div>
      <button class="btn btn-success"><?= $editing ? 'Update' : 'Add batch' ?></button>
      <?php if ($editing): ?><a class="btn btn-link" href="<?= BASE_URL ?>/business/batches.php">Cancel</a><?php endif; ?>
    </form>
  </div></div>
 </div>

 <div class="col-lg-8">
  <h5>My batches</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>Product</th><th>Batch</th><th>Received</th><th>Available</th><th>Expiry</th><th>Status</th><th>Price</th><th style="width:130px">Action</th></tr></thead>
    <tbody>
    <?php foreach ($batches as $b): ?>
      <tr>
        <td><?= e($b['product_name']) ?></td><td><?= e($b['batch_number']) ?></td>
        <td><?= e($b['quantity']) ?> <?= e($b['unit']) ?></td><td><?= e($b['available']) ?></td>
        <td><?= e($b['expiry_date']) ?><br><small class="text-muted"><?= e($b['date_type']) ?>
            <?php if ($b['days_left'] !== null): ?>· <?= (int)$b['days_left'] < 0 ? 'expired' : (int)$b['days_left'] . ' day(s) left' ?><?php endif; ?></small></td>
        <td><?= status_badge($b['batch_status']) ?></td><td><?= e($b['selling_price']) ?></td>
        <td class="d-flex gap-1">
          <?php if ($b['batch_status'] !== 'EXPIRED'): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/business/batches.php?edit=<?= (int)$b['batch_id'] ?>">Edit</a>
          <?php endif; ?>
          <form method="post" onsubmit="return confirm('Delete this batch?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="batch_id" value="<?= (int)$b['batch_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$batches): ?><tr><td colspan="8" class="text-muted">No batches yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
