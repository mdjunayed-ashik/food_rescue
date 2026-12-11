<?php
// org/browse.php - browse AVAILABLE donations / discounted listings and send a request
// DBMS concepts: multi-table JOIN, derived "remaining" quantity (subquery), row lock when requesting.
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();             // only APPROVED organizations pass
$oid = (int)$org['organization_id'];

mark_expired_batches($pdo);
expire_listings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lid = (int)($_POST['listing_id'] ?? 0);
    $qty = parse_decimal(trim($_POST['requested_quantity'] ?? ''));
    if ($qty === null) {
        flash('danger', 'Enter a quantity greater than 0.');
        redirect('/org/browse.php');
    }
    try {
        $pdo->beginTransaction();
        $ls = $pdo->prepare('SELECT * FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
        $ls->execute([$lid]);
        $L = $ls->fetch();
        $problem = null;

        if (!$L) {
            $problem = 'Listing not found.';
        } elseif ($L['listing_status'] !== 'AVAILABLE' || strtotime($L['safe_until']) <= time()) {
            $problem = 'This listing is no longer available.';
        } else {
            $remaining = round((float)$L['quantity'] - listing_reserved_qty($pdo, $lid), 2);
            $dup = $pdo->prepare("SELECT COUNT(*) FROM Food_Requests WHERE listing_id = ? AND organization_id = ? AND request_status IN ('PENDING','APPROVED')");
            $dup->execute([$lid, $oid]);
            if ($dup->fetchColumn() > 0)          $problem = 'You already have an open request for this listing.';
            elseif (round($qty, 2) > $remaining)  $problem = 'Only ' . $remaining . ' is available.';
        }

        if ($problem !== null) {
            $pdo->rollBack();
            flash('danger', $problem);
        } else {
            $pdo->prepare('INSERT INTO Food_Requests (listing_id, organization_id, requested_quantity) VALUES (?,?,?)')->execute([$lid, $oid, $qty]);
            $rid = (int)$pdo->lastInsertId();
            $b = $pdo->prepare('SELECT user_id FROM Businesses WHERE business_id = ?');
            $b->execute([(int)$L['business_id']]);
            notify($pdo, (int)$b->fetchColumn(), $org['organization_name'] . ' sent request #' . $rid . ' for your listing #' . $lid . '.', 'NEW_REQUEST');
            $pdo->commit();
            flash('success', 'Request sent. Wait for the business to approve it.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Could not send the request. Please try again.');
    }
    redirect('/org/browse.php');
}

$type = $_GET['type'] ?? '';
if (!in_array($type, ['DONATION', 'DISCOUNTED_SALE'], true)) { $type = ''; }

$st = $pdo->prepare("SELECT * FROM (
        SELECT fl.listing_id, fl.listing_type, fl.original_price, fl.discounted_price, fl.safe_until,
               p.product_name, p.unit, c.category_name, b.business_name, b.address,
               fl.quantity - COALESCE((SELECT SUM(fr.requested_quantity) FROM Food_Requests fr
                                       WHERE fr.listing_id = fl.listing_id AND fr.request_status IN ('APPROVED','COMPLETED')), 0) AS remaining
        FROM Food_Listings fl
        JOIN Food_Products p   ON p.product_id = fl.product_id
        JOIN Food_Categories c ON c.category_id = p.category_id
        JOIN Businesses b      ON b.business_id = fl.business_id
        WHERE fl.listing_status = 'AVAILABLE' AND fl.safe_until > NOW() AND (? = '' OR fl.listing_type = ?)
      ) x WHERE remaining > 0 ORDER BY safe_until");
$st->execute([$type, $type]);
$listings = $st->fetchAll();

$pageTitle = 'Browse Food';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="mb-0">Available food</h4>
  <div class="btn-group">
    <a class="btn btn-outline-success <?= $type === '' ? 'active' : '' ?>" href="<?= BASE_URL ?>/org/browse.php">All</a>
    <a class="btn btn-outline-success <?= $type === 'DONATION' ? 'active' : '' ?>" href="<?= BASE_URL ?>/org/browse.php?type=DONATION">Donations</a>
    <a class="btn btn-outline-success <?= $type === 'DISCOUNTED_SALE' ? 'active' : '' ?>" href="<?= BASE_URL ?>/org/browse.php?type=DISCOUNTED_SALE">Discounted</a>
  </div>
</div>
<div class="row g-3">
<?php foreach ($listings as $l): ?>
  <div class="col-md-6 col-lg-4"><div class="card h-100 shadow-sm"><div class="card-body">
    <div class="d-flex justify-content-between"><h5 class="card-title"><?= e($l['product_name']) ?></h5><?= any_badge($l['listing_type']) ?></div>
    <p class="mb-1 text-muted"><?= e($l['business_name']) ?> · <?= e($l['category_name']) ?></p>
    <p class="mb-1"><small><?= e($l['address']) ?></small></p>
    <p class="mb-1">Available: <strong><?= e($l['remaining']) ?> <?= e($l['unit']) ?></strong></p>
    <p class="mb-1">Price per <?= e($l['unit']) ?>:
      <?php if ($l['listing_type'] === 'DONATION'): ?><strong>Free</strong>
      <?php else: ?><s class="text-muted"><?= e($l['original_price']) ?></s> <strong>BDT <?= e($l['discounted_price']) ?></strong>
        <span class="badge bg-danger"><?= discount_percent((float)$l['original_price'], (float)$l['discounted_price']) ?>% off</span><?php endif; ?></p>
    <p class="mb-3"><small>Safe until: <?= e($l['safe_until']) ?></small></p>
    <form method="post" class="d-flex gap-2">
      <?= csrf_field() ?><input type="hidden" name="listing_id" value="<?= (int)$l['listing_id'] ?>">
      <input type="number" step="0.01" min="0.01" max="<?= e($l['remaining']) ?>" name="requested_quantity" class="form-control" placeholder="Quantity" required>
      <button class="btn btn-success">Request</button>
    </form>
  </div></div></div>
<?php endforeach; if (!$listings): ?><div class="col-12"><div class="alert alert-info">No food is available right now.</div></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
