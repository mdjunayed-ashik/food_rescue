<?php
// business/listings.php - create DONATION / DISCOUNTED_SALE listings, cancel listings
// DBMS concepts: CHECK constraints (price rules, exactly one source), TRANSACTION + row lock on the
// source row (FOR UPDATE) so stock cannot be listed twice, Listing_Status_History audit trail.
require_once __DIR__ . '/../includes/listings.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];
$uid = (int)$biz['user_id'];

mark_expired_batches($pdo);
expire_listings($pdo);

$errors = [];
$v = ['source_type' => 'BATCH', 'batch_id' => '', 'production_id' => '', 'listing_type' => 'DONATION',
      'quantity' => '', 'original_price' => '', 'discounted_price' => '', 'safe_until' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ---------------- CANCEL ----------------
    if ($action === 'cancel') {
        $lid = (int)($_POST['listing_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT listing_status FROM Food_Listings WHERE listing_id = ? AND business_id = ? FOR UPDATE');
            $lock->execute([$lid, $bid]);
            $status = $lock->fetchColumn();
            if ($status === false) {
                $pdo->rollBack(); flash('danger', 'Listing not found.');
            } elseif ($status !== 'AVAILABLE') {
                $pdo->rollBack(); flash('danger', 'Only AVAILABLE listings can be cancelled.');
            } else {
                $held = $pdo->prepare("SELECT COUNT(*) FROM Food_Requests WHERE listing_id = ? AND request_status IN ('APPROVED','COMPLETED')");
                $held->execute([$lid]);
                if ($held->fetchColumn() > 0) {
                    $pdo->rollBack(); flash('danger', 'This listing already has approved requests and cannot be cancelled.');
                } else {
                    $pend = $pdo->prepare("SELECT fr.request_id, o.user_id AS org_user_id FROM Food_Requests fr
                                           JOIN Organizations o ON o.organization_id = fr.organization_id
                                           WHERE fr.listing_id = ? AND fr.request_status = 'PENDING' FOR UPDATE");
                    $pend->execute([$lid]);
                    foreach ($pend->fetchAll() as $r) {
                        $pdo->prepare("UPDATE Food_Requests SET request_status = 'CANCELLED' WHERE request_id = ?")->execute([(int)$r['request_id']]);
                        notify($pdo, (int)$r['org_user_id'], 'Request #' . $r['request_id'] . ' was cancelled: the listing was withdrawn.', 'LISTING_CANCELLED');
                    }
                    $pdo->prepare("UPDATE Food_Listings SET listing_status = 'CANCELLED' WHERE listing_id = ?")->execute([$lid]);
                    log_listing_status($pdo, $lid, 'AVAILABLE', 'CANCELLED', $uid);
                    $pdo->commit();
                    flash('success', 'Listing cancelled.');
                }
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not cancel the listing.');
        }
        redirect('/business/listings.php');
    }

    // ---------------- CREATE ----------------
    if ($action === 'create') {
        foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
        $qty  = parse_decimal($v['quantity']);
        $orig = parse_decimal($v['original_price']);
        $disc = ($v['discounted_price'] === '') ? 0.0 : parse_decimal($v['discounted_price'], true);
        $safe = parse_datetime($v['safe_until']);

        if (!in_array($v['source_type'], ['BATCH', 'PRODUCTION'], true))        $errors[] = 'Choose a source (batch or production).';
        if (!in_array($v['listing_type'], ['DONATION', 'DISCOUNTED_SALE'], true)) $errors[] = 'Choose a listing type.';
        if ($qty === null)   $errors[] = 'Quantity must be greater than 0.';
        if ($orig === null)  $errors[] = 'Original price must be greater than 0.';
        if ($safe === null)  $errors[] = 'Safe-until date/time is required.';
        if ($disc === null) {
            $errors[] = 'Discounted price is not valid.';
        } elseif ($v['listing_type'] === 'DONATION') {
            if ($disc > 0) $errors[] = 'A DONATION must have discounted price 0.';
        } elseif ($v['listing_type'] === 'DISCOUNTED_SALE') {
            if ($disc <= 0)                          $errors[] = 'A discounted sale needs a price above 0.';
            elseif ($orig !== null && $disc >= $orig) $errors[] = 'Discounted price must be lower than the original price.';
        }
        if ($safe !== null && $safe <= date('Y-m-d H:i:s')) $errors[] = 'Safe-until must be in the future (nothing can be listed after it passes).';

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $problem = null; $limit = ''; $listable = 0.0; $productId = 0; $batchId = null; $prodId = null;

                if ($v['source_type'] === 'BATCH') {
                    // lock the batch row; also proves it belongs to this business
                    $lock = $pdo->prepare('SELECT ib.batch_id, ib.product_id, ib.batch_status, ib.expiry_date FROM Inventory_Batches ib
                                           JOIN Food_Products p ON p.product_id = ib.product_id
                                           WHERE ib.batch_id = ? AND p.business_id = ? FOR UPDATE');
                    $lock->execute([(int)$v['batch_id'], $bid]);
                    $src = $lock->fetch();
                    if (!$src) {
                        $problem = 'Batch not found.';
                    } elseif ($src['batch_status'] !== 'AVAILABLE' || $src['expiry_date'] === null || $src['expiry_date'] < date('Y-m-d')) {
                        $problem = 'Only AVAILABLE, unexpired batches can be listed.';
                    } else {
                        $limit = $src['expiry_date'] . ' 23:59:59';
                        $listable = listable_batch($pdo, (int)$src['batch_id']);
                        $productId = (int)$src['product_id']; $batchId = (int)$src['batch_id'];
                    }
                } else {
                    $lock = $pdo->prepare('SELECT pr.production_id, pr.product_id, pr.safe_until FROM Production_Records pr
                                           JOIN Food_Products p ON p.product_id = pr.product_id
                                           WHERE pr.production_id = ? AND p.business_id = ? FOR UPDATE');
                    $lock->execute([(int)$v['production_id'], $bid]);
                    $src = $lock->fetch();
                    if (!$src) {
                        $problem = 'Production record not found.';
                    } elseif ($src['safe_until'] === null || $src['safe_until'] <= date('Y-m-d H:i:s')) {
                        $problem = 'Only production records that are still safe can be listed.';
                    } else {
                        $limit = $src['safe_until'];
                        $listable = listable_production($pdo, (int)$src['production_id']);
                        $productId = (int)$src['product_id']; $prodId = (int)$src['production_id'];
                    }
                }
                if ($problem === null && $safe > $limit)               $problem = 'Safe-until cannot be later than ' . $limit . ' (batch expiry / production safe time).';
                if ($problem === null && round($qty, 2) > $listable)   $problem = 'Quantity is more than the stock available for listing (' . $listable . ').';

                if ($problem !== null) {
                    $errors[] = $problem;
                    $pdo->rollBack();
                } else {
                    $pdo->prepare('INSERT INTO Food_Listings (business_id, product_id, batch_id, production_id, listing_type, quantity,
                                   original_price, discounted_price, safe_until) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([$bid, $productId, $batchId, $prodId, $v['listing_type'], $qty, $orig, $disc, $safe]);
                    $newId = (int)$pdo->lastInsertId();
                    log_listing_status($pdo, $newId, null, 'AVAILABLE', $uid);
                    $pdo->commit();
                    flash('success', 'Listing created.');
                    redirect('/business/listings.php');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $errors[] = 'Could not create the listing (the database rejected it).';
            }
        }
    }
}

// sources that can be listed (with listable quantity)
$today = date('Y-m-d');
$batchOpts = [];
foreach (batches_with_stock($pdo, $bid) as $b) {
    if ($b['batch_status'] === 'AVAILABLE' && $b['expiry_date'] >= $today) {
        $l = listable_batch($pdo, (int)$b['batch_id']);
        if ($l > 0) { $b['listable'] = $l; $batchOpts[] = $b; }
    }
}
$prodOpts = [];
foreach (productions_with_stock($pdo, $bid, true) as $p) {
    $l = listable_production($pdo, (int)$p['production_id']);
    if ($l > 0) { $p['listable'] = $l; $prodOpts[] = $p; }
}

$st = $pdo->prepare("SELECT fl.listing_id, fl.listing_type, fl.quantity, fl.original_price, fl.discounted_price, fl.safe_until, fl.listing_status,
        p.product_name, p.unit, COALESCE(ib.batch_number, CONCAT('Production #', fl.production_id)) AS source_label,
        fl.quantity - COALESCE((SELECT SUM(fr.requested_quantity) FROM Food_Requests fr
                                WHERE fr.listing_id = fl.listing_id AND fr.request_status IN ('APPROVED','COMPLETED')), 0) AS remaining,
        (SELECT COUNT(*) FROM Food_Requests fr WHERE fr.listing_id = fl.listing_id AND fr.request_status = 'PENDING') AS pending_count
    FROM Food_Listings fl
    JOIN Food_Products p ON p.product_id = fl.product_id
    LEFT JOIN Inventory_Batches ib ON ib.batch_id = fl.batch_id
    WHERE fl.business_id = ? ORDER BY fl.listing_id DESC");
$st->execute([$bid]);
$listings = $st->fetchAll();

$pageTitle = 'Listings';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm"><div class="card-body">
    <h5>Create listing</h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <?php if (!$batchOpts && !$prodOpts): ?><div class="alert alert-info">No listable stock. Add a batch or production record first.</div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="mb-2"><label class="form-label d-block">Source</label>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="source_type" value="BATCH" id="sB" <?= $v['source_type'] === 'BATCH' ? 'checked' : '' ?>><label class="form-check-label" for="sB">Batch</label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="source_type" value="PRODUCTION" id="sP" <?= $v['source_type'] === 'PRODUCTION' ? 'checked' : '' ?>><label class="form-check-label" for="sP">Production</label></div></div>
      <div class="mb-2" id="batchBox"><label class="form-label">Batch</label>
        <select name="batch_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($batchOpts as $b): ?>
            <option value="<?= (int)$b['batch_id'] ?>" <?= (string)$v['batch_id'] === (string)$b['batch_id'] ? 'selected' : '' ?>>
              <?= e($b['product_name']) ?> / <?= e($b['batch_number']) ?> - <?= e($b['listable']) ?> <?= e($b['unit']) ?> listable, expires <?= e($b['expiry_date']) ?></option>
          <?php endforeach; ?></select></div>
      <div class="mb-2" id="prodBox"><label class="form-label">Production record</label>
        <select name="production_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($prodOpts as $p): ?>
            <option value="<?= (int)$p['production_id'] ?>" <?= (string)$v['production_id'] === (string)$p['production_id'] ? 'selected' : '' ?>>
              #<?= (int)$p['production_id'] ?> <?= e($p['product_name']) ?> - <?= e($p['listable']) ?> <?= e($p['unit']) ?> listable, safe until <?= e($p['safe_until']) ?></option>
          <?php endforeach; ?></select></div>
      <div class="mb-2"><label class="form-label d-block">Listing type</label>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="listing_type" value="DONATION" id="tD" <?= $v['listing_type'] === 'DONATION' ? 'checked' : '' ?>><label class="form-check-label" for="tD">Donation (free)</label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="listing_type" value="DISCOUNTED_SALE" id="tS" <?= $v['listing_type'] === 'DISCOUNTED_SALE' ? 'checked' : '' ?>><label class="form-check-label" for="tS">Discounted sale</label></div></div>
      <div class="mb-2"><label class="form-label">Quantity</label><input type="number" step="0.01" min="0.01" name="quantity" class="form-control" value="<?= e($v['quantity']) ?>"></div>
      <div class="row">
        <div class="col-6 mb-2"><label class="form-label">Original price</label><input type="number" step="0.01" min="0.01" name="original_price" class="form-control" value="<?= e($v['original_price']) ?>"></div>
        <div class="col-6 mb-2"><label class="form-label">Discounted price</label><input type="number" step="0.01" min="0" name="discounted_price" id="disc" class="form-control" value="<?= e($v['discounted_price']) ?>"><div class="form-text">Leave 0 for a donation.</div></div>
      </div>
      <div class="mb-3"><label class="form-label">Safe until</label><input type="datetime-local" name="safe_until" class="form-control" value="<?= e($v['safe_until']) ?>"></div>
      <button class="btn btn-success">Create listing</button>
    </form>
  </div></div>
 </div>

 <div class="col-lg-8">
  <h5>My listings</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>#</th><th>Product</th><th>Source</th><th>Type</th><th>Qty / left</th><th>Price</th><th>Safe until</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($listings as $l): ?>
      <tr>
        <td><?= (int)$l['listing_id'] ?></td><td><?= e($l['product_name']) ?></td><td><?= e($l['source_label']) ?></td><td><?= any_badge($l['listing_type']) ?></td>
        <td><?= e($l['quantity']) ?> / <strong><?= e($l['remaining']) ?></strong> <?= e($l['unit']) ?></td>
        <td><?php if ($l['listing_type'] === 'DONATION'): ?>Free<?php else: ?>
              <s class="text-muted"><?= e($l['original_price']) ?></s> <?= e($l['discounted_price']) ?>
              <span class="badge bg-danger"><?= discount_percent((float)$l['original_price'], (float)$l['discounted_price']) ?>% off</span><?php endif; ?></td>
        <td><?= e($l['safe_until']) ?></td>
        <td><?= any_badge($l['listing_status']) ?><?php if ($l['pending_count'] > 0): ?><br><small><?= (int)$l['pending_count'] ?> pending</small><?php endif; ?></td>
        <td><?php if ($l['listing_status'] === 'AVAILABLE'): ?>
          <form method="post" onsubmit="return confirm('Cancel this listing?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="listing_id" value="<?= (int)$l['listing_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; if (!$listings): ?><tr><td colspan="9" class="text-muted">No listings yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<script>
// Convenience only (the server validates everything again)
function sync() {
  var b = document.getElementById('sB').checked;
  document.getElementById('batchBox').style.display = b ? 'block' : 'none';
  document.getElementById('prodBox').style.display  = b ? 'none' : 'block';
}
['sB','sP'].forEach(function (id) { document.getElementById(id).addEventListener('change', sync); });
sync();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
