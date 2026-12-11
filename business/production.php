<?php
// business/production.php - record food produced (e.g. cooked meals) with a safe_until time
// DBMS concepts: derived values (sold, wasted, available) from related tables with subqueries.
// Assumption: safe_until is REQUIRED here (the schema allows NULL) because food without a
// safe time can never be listed under the Section 6 safety rules.
require_once __DIR__ . '/../includes/inventory.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

$st = $pdo->prepare('SELECT product_id, product_name, unit FROM Food_Products WHERE business_id = ? ORDER BY product_name');
$st->execute([$bid]);
$products   = $st->fetchAll();
$productIds = array_map('intval', array_column($products, 'product_id'));

$errors = [];
$v = ['product_id' => '', 'production_date' => date('Y-m-d\TH:i'), 'quantity_produced' => '', 'safe_until' => '', 'storage_condition' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $prId = (int)($_POST['production_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $own = $pdo->prepare('SELECT pr.production_id FROM Production_Records pr JOIN Food_Products p ON p.product_id = pr.product_id
                                  WHERE pr.production_id = ? AND p.business_id = ? FOR UPDATE');
            $own->execute([$prId, $bid]);
            if (!$own->fetchColumn()) {
                $pdo->rollBack(); flash('danger', 'Record not found.');
            } else {
                $c1 = $pdo->prepare('SELECT COUNT(*) FROM Sales_Records WHERE production_id = ?');
                $c2 = $pdo->prepare('SELECT COUNT(*) FROM Waste_Records WHERE production_id = ?');
                $c3 = $pdo->prepare('SELECT COUNT(*) FROM Food_Listings WHERE production_id = ?');
                $c1->execute([$prId]); $c2->execute([$prId]); $c3->execute([$prId]);
                if ($c1->fetchColumn() > 0 || $c2->fetchColumn() > 0 || $c3->fetchColumn() > 0) {
                    $pdo->rollBack(); flash('danger', 'Cannot delete: this production record has sales, waste or listings.');
                } else {
                    $pdo->prepare('DELETE FROM Production_Records WHERE production_id = ?')->execute([$prId]);
                    $pdo->commit(); flash('success', 'Production record deleted.');
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not delete the record.');
        }
        redirect('/business/production.php');
    }

    if ($action === 'save') {
        foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
        $qty  = parse_decimal($v['quantity_produced']);
        $pDt  = parse_datetime($v['production_date']);
        $sUn  = parse_datetime($v['safe_until']);

        if (!in_array((int)$v['product_id'], $productIds, true)) $errors[] = 'Choose one of your products.';
        if ($qty === null)                                        $errors[] = 'Quantity produced must be greater than 0.';
        if ($pDt === null)                                        $errors[] = 'Production date/time is not valid.';
        if ($sUn === null)                                        $errors[] = 'Safe-until date/time is required.';
        if ($pDt && $sUn && $sUn <= $pDt)                         $errors[] = 'Safe-until must be after the production time.';
        if ($sUn && $sUn <= date('Y-m-d H:i:s'))                  $errors[] = 'Safe-until is already in the past (unsafe food cannot be recorded as stock).';
        if (mb_strlen($v['storage_condition']) > 150)             $errors[] = 'Storage condition is too long.';

        if (!$errors) {
            $pdo->prepare('INSERT INTO Production_Records (product_id, production_date, quantity_produced, safe_until, storage_condition) VALUES (?,?,?,?,?)')
                ->execute([(int)$v['product_id'], $pDt, $qty, $sUn, $v['storage_condition'] ?: null]);
            flash('success', 'Production recorded.');
            redirect('/business/production.php');
        }
    }
}

$st = $pdo->prepare("SELECT pr.production_id, p.product_name, p.unit, pr.production_date, pr.quantity_produced, pr.safe_until, pr.storage_condition,
        (SELECT COALESCE(SUM(s.quantity_sold), 0)   FROM Sales_Records s WHERE s.production_id = pr.production_id) AS sold,
        (SELECT COALESCE(SUM(w.wasted_quantity), 0) FROM Waste_Records w WHERE w.production_id = pr.production_id) AS wasted,
        (SELECT COALESCE(SUM(fr.requested_quantity), 0) FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
          WHERE fl.production_id = pr.production_id AND fr.request_status IN ('APPROVED','COMPLETED')) AS reserved
    FROM Production_Records pr JOIN Food_Products p ON p.product_id = pr.product_id
    WHERE p.business_id = ? ORDER BY pr.production_date DESC");
$st->execute([$bid]);
$rows = $st->fetchAll();

$pageTitle = 'Production';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm"><div class="card-body">
    <h5>Record production</h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="mb-2"><label class="form-label">Product</label>
        <select name="product_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= (string)$v['product_id'] === (string)$p['product_id'] ? 'selected' : '' ?>><?= e($p['product_name']) ?> (<?= e($p['unit']) ?>)</option><?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Production time</label><input type="datetime-local" name="production_date" class="form-control" value="<?= e($v['production_date']) ?>"></div>
      <div class="mb-2"><label class="form-label">Quantity produced</label><input type="number" step="0.01" min="0.01" name="quantity_produced" class="form-control" value="<?= e($v['quantity_produced']) ?>"></div>
      <div class="mb-2"><label class="form-label">Safe until</label><input type="datetime-local" name="safe_until" class="form-control" value="<?= e($v['safe_until']) ?>"></div>
      <div class="mb-3"><label class="form-label">Storage condition</label><input name="storage_condition" class="form-control" value="<?= e($v['storage_condition']) ?>"></div>
      <button class="btn btn-success">Save</button>
    </form>
  </div></div>
 </div>
 <div class="col-lg-8">
  <h5>Production records</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>#</th><th>Product</th><th>Produced at</th><th>Produced</th><th>Sold</th><th>Wasted</th><th>Reserved</th><th>Available</th><th>Safe until</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $avail = round((float)$r['quantity_produced'] - (float)$r['sold'] - (float)$r['wasted'] - (float)$r['reserved'], 2);
        $expired = $r['safe_until'] !== null && strtotime($r['safe_until']) <= time(); ?>
      <tr>
        <td><?= (int)$r['production_id'] ?></td><td><?= e($r['product_name']) ?></td><td><?= e($r['production_date']) ?></td>
        <td><?= e($r['quantity_produced']) ?> <?= e($r['unit']) ?></td><td><?= e($r['sold']) ?></td><td><?= e($r['wasted']) ?></td><td><?= e($r['reserved']) ?></td><td><strong><?= e($avail) ?></strong></td>
        <td><?= e($r['safe_until']) ?> <?= $expired ? '<span class="badge bg-danger">unsafe</span>' : '' ?></td>
        <td>
          <form method="post" onsubmit="return confirm('Delete this record?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="production_id" value="<?= (int)$r['production_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="text-muted">No production records yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
