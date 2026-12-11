<?php
// org/distribution.php - record the distribution of delivered food to beneficiaries
// DBMS concepts: ONE TRANSACTION writes Distribution_Records + Distribution_Items + Beneficiary_Allocations,
// completes the request and the listing, and writes the RESCUE movement.
// Rules: sum of allocations <= quantity_distributed <= what the delivery brought; nothing is distributed
// after safe_until; one distribution per delivery (NOT EXISTS).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];

$errors = [];
$v = ['delivery_id' => '', 'quantity_distributed' => '', 'distribution_date' => date('Y-m-d\TH:i'),
      'distribution_location' => $org['address'], 'remarks' => ''];
$alloc = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
    $did     = (int)$v['delivery_id'];
    $qtyDist = parse_decimal($v['quantity_distributed']);
    $dDate   = parse_datetime($v['distribution_date']);

    foreach (($_POST['alloc'] ?? []) as $benId => $val) {
        $val = trim((string)$val);
        if ($val === '') continue;
        $q = parse_decimal($val);
        if ($q === null) { $errors[] = 'Allocation amounts must be numbers greater than 0.'; break; }
        $alloc[(int)$benId] = $q;
    }

    if ($did <= 0)                                   $errors[] = 'Choose a delivery.';
    if ($qtyDist === null)                           $errors[] = 'Quantity distributed must be greater than 0.';
    if ($dDate === null)                             $errors[] = 'Distribution date/time is not valid.';
    if ($v['distribution_location'] === '')          $errors[] = 'Distribution location is required.';
    if (!$alloc && !$errors)                         $errors[] = 'Give food to at least one beneficiary.';
    if ($qtyDist !== null && $alloc && round(array_sum($alloc), 2) > round($qtyDist, 2)) {
        $errors[] = 'The beneficiary allocations (' . round(array_sum($alloc), 2) . ') are more than the quantity distributed (' . round($qtyDist, 2) . ').';
    }

    if (!$errors) {
        $own = $pdo->prepare('SELECT fr.listing_id, fr.request_id FROM Deliveries d JOIN Food_Requests fr ON fr.request_id = d.request_id
                              WHERE d.delivery_id = ? AND fr.organization_id = ?');
        $own->execute([$did, $oid]);
        $info = $own->fetch();
        if (!$info) {
            $errors[] = 'Delivery not found.';
        } else {
            try {
                $pdo->beginTransaction();
                // lock order: listing -> request -> delivery
                $ls = $pdo->prepare('SELECT * FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
                $ls->execute([(int)$info['listing_id']]);
                $L = $ls->fetch();
                $rs = $pdo->prepare('SELECT * FROM Food_Requests WHERE request_id = ? FOR UPDATE');
                $rs->execute([(int)$info['request_id']]);
                $R = $rs->fetch();
                $ds = $pdo->prepare('SELECT * FROM Deliveries WHERE delivery_id = ? FOR UPDATE');
                $ds->execute([$did]);
                $D = $ds->fetch();

                $problem = null; $expired = false; $people = 0;
                $dup = $pdo->prepare('SELECT COUNT(*) FROM Distribution_Records WHERE delivery_id = ?');
                $dup->execute([$did]);

                if ($D['delivery_status'] !== 'DELIVERED')            $problem = 'The volunteer must mark this delivery as DELIVERED first.';
                elseif ($R['request_status'] !== 'APPROVED')          $problem = 'This request is already completed or cancelled.';
                elseif ($dup->fetchColumn() > 0)                      $problem = 'A distribution was already recorded for this delivery.';
                elseif (strtotime($L['safe_until']) <= time())        $expired = true;
                elseif (round($qtyDist, 2) > round((float)$D['delivery_quantity'], 2))
                                                                       $problem = 'You cannot distribute more than the delivery brought (' . $D['delivery_quantity'] . ').';
                elseif ($dDate < $D['delivery_time'])                 $problem = 'Distribution time cannot be before the delivery time.';
                elseif ($dDate > $L['safe_until'])                    $problem = 'Distribution time cannot be after the safe-until time (' . $L['safe_until'] . ').';

                if ($problem === null && !$expired) {
                    // every beneficiary must belong to MY organization
                    $bs = $pdo->prepare('SELECT family_size FROM Beneficiaries WHERE beneficiary_id = ? AND organization_id = ?');
                    foreach ($alloc as $benId => $q) {
                        $bs->execute([$benId, $oid]);
                        $fs = $bs->fetchColumn();
                        if ($fs === false) { $problem = 'One of the selected beneficiaries was not found.'; break; }
                        $people += (int)$fs;
                    }
                }

                if ($expired) {
                    $pdo->rollBack();
                    expire_listings($pdo);
                    flash('danger', 'The food passed its safe-until time before distribution. The request was cancelled.');
                    redirect('/org/distribution.php');
                } elseif ($problem !== null) {
                    $pdo->rollBack();
                    $errors[] = $problem;
                } else {
                    $pdo->prepare('INSERT INTO Distribution_Records (organization_id, delivery_id, distribution_date, distribution_location, total_people, remarks) VALUES (?,?,?,?,?,?)')
                        ->execute([$oid, $did, $dDate, $v['distribution_location'], $people, $v['remarks'] ?: null]);
                    $distId = (int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO Distribution_Items (distribution_id, product_id, quantity_distributed) VALUES (?,?,?)')
                        ->execute([$distId, (int)$L['product_id'], $qtyDist]);
                    $itemId = (int)$pdo->lastInsertId();
                    $ins = $pdo->prepare('INSERT INTO Beneficiary_Allocations (distribution_item_id, beneficiary_id, quantity_received) VALUES (?,?,?)');
                    foreach ($alloc as $benId => $q) { $ins->execute([$itemId, $benId, $q]); }

                    // request COMPLETED
                    $pdo->prepare("UPDATE Food_Requests SET request_status = 'COMPLETED' WHERE request_id = ?")->execute([(int)$R['request_id']]);
                    // listing COMPLETED when everything is taken and delivered
                    $remaining = round((float)$L['quantity'] - listing_reserved_qty($pdo, (int)$L['listing_id']), 2);
                    $open = $pdo->prepare("SELECT COUNT(*) FROM Food_Requests WHERE listing_id = ? AND request_status = 'APPROVED'");
                    $open->execute([(int)$L['listing_id']]);
                    if ($remaining <= 0 && $open->fetchColumn() == 0) {
                        $pdo->prepare("UPDATE Food_Listings SET listing_status = 'COMPLETED' WHERE listing_id = ?")->execute([(int)$L['listing_id']]);
                        log_listing_status($pdo, (int)$L['listing_id'], $L['listing_status'], 'COMPLETED', (int)$org['user_id']);
                    }
                    // RESCUE movement: the reserved stock has now really left the business
                    if ($L['batch_id'] !== null) {
                        $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES (?, 'RESCUE', ?, ?)")
                            ->execute([(int)$L['batch_id'], $R['requested_quantity'], (int)$R['request_id']]);
                        $after = batch_stock($pdo, (int)$L['batch_id']);
                        if ($after['available'] <= 0 && $after['reserved'] <= 0) {
                            $pdo->prepare("UPDATE Inventory_Batches SET batch_status = 'DEPLETED' WHERE batch_id = ? AND batch_status = 'AVAILABLE'")->execute([(int)$L['batch_id']]);
                        }
                    }
                    $bu = $pdo->prepare('SELECT user_id FROM Businesses WHERE business_id = ?');
                    $bu->execute([(int)$L['business_id']]);
                    notify($pdo, (int)$bu->fetchColumn(), 'Your food (request #' . $R['request_id'] . ') was distributed to ' . count($alloc) . ' beneficiaries. Thank you!', 'DISTRIBUTED');
                    $pdo->commit();
                    flash('success', 'Distribution recorded. The request is now COMPLETED.');
                    redirect('/org/distribution.php');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $errors[] = 'Could not save the distribution. Nothing was saved.';
            }
        }
    }
}

// deliveries that arrived but are not distributed yet (NOT EXISTS)
$st = $pdo->prepare("SELECT d.delivery_id, d.delivery_quantity, d.delivery_time, fr.request_id, p.product_name, p.unit, fl.safe_until, b.business_name
    FROM Deliveries d
    JOIN Food_Requests fr ON fr.request_id = d.request_id
    JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
    JOIN Food_Products p ON p.product_id = fl.product_id
    JOIN Businesses b ON b.business_id = fl.business_id
    WHERE fr.organization_id = ? AND d.delivery_status = 'DELIVERED' AND fr.request_status = 'APPROVED' AND fl.safe_until > NOW()
      AND NOT EXISTS (SELECT 1 FROM Distribution_Records dr WHERE dr.delivery_id = d.delivery_id)
    ORDER BY d.delivery_time");
$st->execute([$oid]);
$ready = $st->fetchAll();

$st = $pdo->prepare('SELECT beneficiary_id, name, family_size, location FROM Beneficiaries WHERE organization_id = ? ORDER BY name');
$st->execute([$oid]);
$bens = $st->fetchAll();

// history
$st = $pdo->prepare("SELECT dr.distribution_id, dr.distribution_date, dr.distribution_location, dr.total_people, p.product_name, p.unit, di.quantity_distributed,
        (SELECT COUNT(*) FROM Beneficiary_Allocations ba WHERE ba.distribution_item_id = di.distribution_item_id) AS served
    FROM Distribution_Records dr
    JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
    JOIN Food_Products p ON p.product_id = di.product_id
    WHERE dr.organization_id = ? ORDER BY dr.distribution_date DESC");
$st->execute([$oid]);
$history = $st->fetchAll();

// detail of one distribution
$detail = [];
$viewId = (int)($_GET['view'] ?? 0);
if ($viewId > 0) {
    $st = $pdo->prepare("SELECT be.name, be.location, ba.quantity_received, p.unit
        FROM Distribution_Records dr
        JOIN Distribution_Items di ON di.distribution_id = dr.distribution_id
        JOIN Beneficiary_Allocations ba ON ba.distribution_item_id = di.distribution_item_id
        JOIN Beneficiaries be ON be.beneficiary_id = ba.beneficiary_id
        JOIN Food_Products p ON p.product_id = di.product_id
        WHERE dr.distribution_id = ? AND dr.organization_id = ? ORDER BY be.name");
    $st->execute([$viewId, $oid]);
    $detail = $st->fetchAll();
}

$pageTitle = 'Distribution';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-6">
  <div class="card shadow-sm"><div class="card-body">
   <h5>Record a distribution</h5>
   <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
   <?php if (!$ready): ?><div class="alert alert-info">No delivered food is waiting for distribution. (A volunteer must mark a delivery as DELIVERED first.)</div><?php endif; ?>
   <?php if (!$bens): ?><div class="alert alert-warning">Add beneficiaries first (<a href="<?= BASE_URL ?>/org/beneficiaries.php">Beneficiaries</a>).</div><?php endif; ?>
   <form method="post"><?= csrf_field() ?>
     <div class="mb-2"><label class="form-label">Delivered food</label>
       <select name="delivery_id" id="delivery" class="form-select"><option value="">-- choose --</option>
         <?php foreach ($ready as $r): ?>
           <option value="<?= (int)$r['delivery_id'] ?>" data-qty="<?= e($r['delivery_quantity']) ?>" <?= (string)$v['delivery_id'] === (string)$r['delivery_id'] ? 'selected' : '' ?>>
             Delivery #<?= (int)$r['delivery_id'] ?> - <?= e($r['product_name']) ?> (<?= e($r['delivery_quantity']) ?> <?= e($r['unit']) ?>) from <?= e($r['business_name']) ?>, safe until <?= e($r['safe_until']) ?></option>
         <?php endforeach; ?></select></div>
     <div class="row">
       <div class="col-6 mb-2"><label class="form-label">Quantity distributed</label><input type="number" step="0.01" min="0.01" name="quantity_distributed" id="qty" class="form-control" value="<?= e($v['quantity_distributed']) ?>"></div>
       <div class="col-6 mb-2"><label class="form-label">Date / time</label><input type="datetime-local" name="distribution_date" class="form-control" value="<?= e($v['distribution_date']) ?>"></div>
     </div>
     <div class="mb-2"><label class="form-label">Location</label><input name="distribution_location" class="form-control" value="<?= e($v['distribution_location']) ?>"></div>
     <div class="mb-2"><label class="form-label">Remarks</label><input name="remarks" class="form-control" value="<?= e($v['remarks']) ?>"></div>

     <label class="form-label mt-2">Quantity for each beneficiary (leave blank = none)</label>
     <div class="table-responsive" style="max-height:300px;overflow:auto"><table class="table table-sm table-bordered bg-white align-middle">
       <thead class="table-light"><tr><th>Name</th><th>Family</th><th>Area</th><th style="width:110px">Quantity</th></tr></thead><tbody>
       <?php foreach ($bens as $b): ?>
         <tr><td><?= e($b['name']) ?></td><td><?= (int)$b['family_size'] ?></td><td><?= e($b['location']) ?></td>
             <td><input type="number" step="0.01" min="0" name="alloc[<?= (int)$b['beneficiary_id'] ?>]" class="form-control form-control-sm" value="<?= e($_POST['alloc'][$b['beneficiary_id']] ?? '') ?>"></td></tr>
       <?php endforeach; ?></tbody></table></div>
     <button class="btn btn-success" <?= ($ready && $bens) ? '' : 'disabled' ?>>Save distribution</button>
   </form>
  </div></div>
 </div>

 <div class="col-lg-6">
  <h5>Distribution history</h5>
  <div class="table-responsive mb-3"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>Date</th><th>Food</th><th>Qty</th><th>People</th><th>Served</th><th></th></tr></thead><tbody>
    <?php foreach ($history as $h): ?>
      <tr><td><?= e($h['distribution_date']) ?><br><small class="text-muted"><?= e($h['distribution_location']) ?></small></td><td><?= e($h['product_name']) ?></td>
          <td><?= e($h['quantity_distributed']) ?> <?= e($h['unit']) ?></td><td><?= (int)$h['total_people'] ?></td><td><?= (int)$h['served'] ?></td>
          <td><a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/org/distribution.php?view=<?= (int)$h['distribution_id'] ?>">Details</a></td></tr>
    <?php endforeach; if (!$history): ?><tr><td colspan="6" class="text-muted">No distributions yet.</td></tr><?php endif; ?>
    </tbody></table></div>

  <?php if ($detail): ?>
  <h6>Distribution #<?= (int)$viewId ?> - who received what</h6>
  <table class="table table-sm table-bordered bg-white">
    <thead class="table-light"><tr><th>Beneficiary</th><th>Area</th><th>Received</th></tr></thead><tbody>
    <?php foreach ($detail as $d): ?><tr><td><?= e($d['name']) ?></td><td><?= e($d['location']) ?></td><td><?= e($d['quantity_received']) ?> <?= e($d['unit']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
 </div>
</div>
<script>
// Convenience only: fill the quantity with what the delivery brought. The server checks again.
document.getElementById('delivery').addEventListener('change', function () {
  var o = this.options[this.selectedIndex];
  if (o && o.dataset.qty && !document.getElementById('qty').value) { document.getElementById('qty').value = o.dataset.qty; }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
