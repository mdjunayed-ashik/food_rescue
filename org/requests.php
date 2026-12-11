<?php
// org/requests.php - my requests, cancel, go to payment
// Cancelling an APPROVED request RELEASES the reserved stock (RELEASE row in Inventory_Transactions).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];
$uid = (int)$org['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rid = (int)($_POST['request_id'] ?? 0);

    $own = $pdo->prepare('SELECT listing_id FROM Food_Requests WHERE request_id = ? AND organization_id = ?');
    $own->execute([$rid, $oid]);
    $listingId = $own->fetchColumn();
    if (!$listingId || ($_POST['action'] ?? '') !== 'cancel') {
        flash('danger', 'Request not found.');
        redirect('/org/requests.php');
    }

    try {
        $pdo->beginTransaction();
        // same lock order as the business approval: listing first, then request
        $ls = $pdo->prepare('SELECT listing_id, batch_id, business_id FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
        $ls->execute([(int)$listingId]);
        $L = $ls->fetch();
        $rs = $pdo->prepare('SELECT request_id, requested_quantity, request_status FROM Food_Requests WHERE request_id = ? AND organization_id = ? FOR UPDATE');
        $rs->execute([$rid, $oid]);
        $R = $rs->fetch();

        if (!$R || !in_array($R['request_status'], ['PENDING', 'APPROVED'], true)) {
            $pdo->rollBack(); flash('warning', 'This request can no longer be cancelled.');
        } else {
            $moving = $pdo->prepare("SELECT COUNT(*) FROM Deliveries WHERE request_id = ? AND delivery_status IN ('PICKED_UP','DELIVERED')");
            $moving->execute([$rid]);
            if ($moving->fetchColumn() > 0) {
                $pdo->rollBack(); flash('danger', 'The food is already on its way, the request cannot be cancelled.');
            } else {
                if ($R['request_status'] === 'PENDING') {
                    $pdo->prepare("UPDATE Food_Requests SET request_status = 'CANCELLED' WHERE request_id = ?")->execute([$rid]);
                } else {
                    release_approved_request($pdo, $rid, (int)$L['listing_id'], (float)$R['requested_quantity'], $L['batch_id'] !== null ? (int)$L['batch_id'] : null, $uid, 'CANCELLED');
                    $pdo->prepare("UPDATE Transactions SET payment_status = 'REFUNDED' WHERE request_id = ? AND payment_status = 'PAID'")->execute([$rid]);
                    $pdo->prepare("UPDATE Transactions SET payment_status = 'FAILED' WHERE request_id = ? AND payment_status = 'PENDING'")->execute([$rid]);
                }
                $b = $pdo->prepare('SELECT user_id FROM Businesses WHERE business_id = ?');
                $b->execute([(int)$L['business_id']]);
                notify($pdo, (int)$b->fetchColumn(), $org['organization_name'] . ' cancelled request #' . $rid . '.', 'REQUEST_CANCELLED');
                $pdo->commit();
                flash('success', 'Request cancelled.');
            }
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Could not cancel the request.');
    }
    redirect('/org/requests.php');
}

expire_listings($pdo);

$st = $pdo->prepare("SELECT fr.request_id, fr.requested_quantity, fr.request_date, fr.request_status,
        fl.listing_type, fl.discounted_price, fl.listing_status, fl.safe_until,
        p.product_name, p.unit, b.business_name, t.payment_status, t.transaction_reference
    FROM Food_Requests fr
    JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
    JOIN Food_Products p ON p.product_id = fl.product_id
    JOIN Businesses b ON b.business_id = fl.business_id
    LEFT JOIN Transactions t ON t.request_id = fr.request_id
    WHERE fr.organization_id = ? ORDER BY fr.request_date DESC, fr.request_id DESC");
$st->execute([$oid]);
$rows = $st->fetchAll();

$pageTitle = 'My Requests';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">My requests</h4>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>#</th><th>Food</th><th>Business</th><th>Type</th><th>Quantity</th><th>Amount (BDT)</th><th>Payment</th><th>Status</th><th>Action</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $isSale = $r['listing_type'] === 'DISCOUNTED_SALE';
      $amount = (float)$r['requested_quantity'] * (float)$r['discounted_price']; ?>
    <tr>
      <td><?= (int)$r['request_id'] ?></td><td><?= e($r['product_name']) ?></td><td><?= e($r['business_name']) ?></td><td><?= any_badge($r['listing_type']) ?></td>
      <td><?= e($r['requested_quantity']) ?> <?= e($r['unit']) ?></td>
      <td><?= $isSale ? e(number_format($amount, 2)) : '-' ?></td>
      <td><?= !$isSale ? 'free' : ($r['payment_status'] ? any_badge($r['payment_status']) : '<span class="text-muted">not paid</span>') ?></td>
      <td><?= any_badge($r['request_status']) ?></td>
      <td class="d-flex gap-1">
        <?php if ($r['request_status'] === 'APPROVED' && $isSale && $r['payment_status'] !== 'PAID'): ?>
          <a class="btn btn-sm btn-primary" href="<?= BASE_URL ?>/org/pay.php?request_id=<?= (int)$r['request_id'] ?>">Pay</a>
        <?php endif; ?>
        <?php if (in_array($r['request_status'], ['PENDING', 'APPROVED'], true)): ?>
          <form method="post" onsubmit="return confirm('Cancel this request?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Cancel</button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-muted">You have not sent any requests yet.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
