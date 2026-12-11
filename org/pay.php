<?php
// org/pay.php - SIMULATED payment for an approved DISCOUNTED_SALE request
// DBMS concepts: TRANSACTION, Transactions.request_id UNIQUE (one payment record per request),
// amount = quantity x discounted_price, FAILED payment => reserved stock is RELEASED.
// Only the ORGANIZATION pays; a DONATION never reaches this page (no Transactions row).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];
$uid = (int)$org['user_id'];

$rid = (int)($_GET['request_id'] ?? $_POST['request_id'] ?? 0);

$own = $pdo->prepare('SELECT listing_id FROM Food_Requests WHERE request_id = ? AND organization_id = ?');
$own->execute([$rid, $oid]);
$listingId = $own->fetchColumn();
if (!$listingId) { flash('danger', 'Request not found.'); redirect('/org/requests.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if (!in_array($action, ['pay', 'fail'], true)) { redirect('/org/requests.php'); }

    try {
        $pdo->beginTransaction();
        $ls = $pdo->prepare('SELECT * FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
        $ls->execute([(int)$listingId]);
        $L = $ls->fetch();
        $rs = $pdo->prepare('SELECT * FROM Food_Requests WHERE request_id = ? AND organization_id = ? FOR UPDATE');
        $rs->execute([$rid, $oid]);
        $R = $rs->fetch();
        $tx = $pdo->prepare('SELECT * FROM Transactions WHERE request_id = ? FOR UPDATE');
        $tx->execute([$rid]);
        $T = $tx->fetch();

        $problem = null; $expired = false;
        if (!$R || $R['request_status'] !== 'APPROVED')           $problem = 'Only approved requests can be paid.';
        elseif ($L['listing_type'] !== 'DISCOUNTED_SALE')         $problem = 'Donations are free. No payment is needed.';
        elseif ($T && $T['payment_status'] === 'PAID')            $problem = 'This request is already paid.';
        elseif (strtotime($L['safe_until']) <= time())            $expired = true;

        if ($expired) {
            $pdo->rollBack();
            expire_listings($pdo);
            flash('danger', 'The food has passed its safe-until time. The request was cancelled.');
            redirect('/org/requests.php');
        }
        if ($problem !== null) {
            $pdo->rollBack();
            flash('danger', $problem);
            redirect('/org/requests.php');
        }

        $amount = round((float)$R['requested_quantity'] * (float)$L['discounted_price'], 2);
        $bu = $pdo->prepare('SELECT user_id FROM Businesses WHERE business_id = ?');
        $bu->execute([(int)$L['business_id']]);
        $businessUserId = (int)$bu->fetchColumn();

        if ($action === 'pay') {
            $ref = 'SIM-' . date('YmdHis') . '-' . random_int(1000, 9999);
            $now = date('Y-m-d H:i:s');
            if ($T) {
                $pdo->prepare("UPDATE Transactions SET amount = ?, payment_method = 'SIMULATED', payment_status = 'PAID', transaction_reference = ?, payment_date = ? WHERE transaction_id = ?")
                    ->execute([$amount, $ref, $now, (int)$T['transaction_id']]);
                $txId = (int)$T['transaction_id'];
            } else {
                $pdo->prepare("INSERT INTO Transactions (request_id, amount, payment_method, payment_status, transaction_reference, payment_date) VALUES (?,?,'SIMULATED','PAID',?,?)")
                    ->execute([$rid, $amount, $ref, $now]);
                $txId = (int)$pdo->lastInsertId();
            }
            $pdo->prepare("INSERT INTO Payments (transaction_id, provider, provider_reference, payment_status, paid_at) VALUES (?, 'SIMULATOR', ?, 'PAID', ?)")
                ->execute([$txId, $ref, $now]);
            notify($pdo, $businessUserId, 'Payment of BDT ' . number_format($amount, 2) . ' received for request #' . $rid . '.', 'PAYMENT_RECEIVED');
            $pdo->commit();
            flash('success', 'Payment successful. Reference: ' . $ref);
        } else {
            // simulated FAILED payment: record it, then RELEASE the reservation
            if ($T) {
                $pdo->prepare("UPDATE Transactions SET amount = ?, payment_method = 'SIMULATED', payment_status = 'FAILED' WHERE transaction_id = ?")
                    ->execute([$amount, (int)$T['transaction_id']]);
                $txId = (int)$T['transaction_id'];
            } else {
                $pdo->prepare("INSERT INTO Transactions (request_id, amount, payment_method, payment_status) VALUES (?,?,'SIMULATED','FAILED')")
                    ->execute([$rid, $amount]);
                $txId = (int)$pdo->lastInsertId();
            }
            $pdo->prepare("INSERT INTO Payments (transaction_id, provider, provider_reference, payment_status, paid_at) VALUES (?, 'SIMULATOR', NULL, 'FAILED', NULL)")
                ->execute([$txId]);
            release_approved_request($pdo, $rid, (int)$L['listing_id'], (float)$R['requested_quantity'], $L['batch_id'] !== null ? (int)$L['batch_id'] : null, $uid, 'CANCELLED');
            notify($pdo, $businessUserId, 'Payment failed for request #' . $rid . '. The stock was released.', 'PAYMENT_FAILED');
            $pdo->commit();
            flash('warning', 'Payment failed. The request was cancelled and the reserved stock was released.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Payment could not be processed. Please try again.');
    }
    redirect('/org/requests.php');
}

$st = $pdo->prepare("SELECT fr.request_id, fr.requested_quantity, fr.request_status, fl.listing_type, fl.discounted_price, fl.safe_until,
        p.product_name, p.unit, b.business_name, t.payment_status
    FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
    JOIN Food_Products p ON p.product_id = fl.product_id JOIN Businesses b ON b.business_id = fl.business_id
    LEFT JOIN Transactions t ON t.request_id = fr.request_id
    WHERE fr.request_id = ? AND fr.organization_id = ?");
$st->execute([$rid, $oid]);
$r = $st->fetch();
$canPay = $r && $r['request_status'] === 'APPROVED' && $r['listing_type'] === 'DISCOUNTED_SALE' && $r['payment_status'] !== 'PAID';
$amount = $r ? (float)$r['requested_quantity'] * (float)$r['discounted_price'] : 0;

$pageTitle = 'Payment';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center"><div class="col-md-6"><div class="card shadow-sm"><div class="card-body">
  <h4>Payment for request #<?= (int)$r['request_id'] ?></h4>
  <table class="table table-sm">
    <tr><th>Food</th><td><?= e($r['product_name']) ?> (<?= e($r['business_name']) ?>)</td></tr>
    <tr><th>Quantity</th><td><?= e($r['requested_quantity']) ?> <?= e($r['unit']) ?></td></tr>
    <tr><th>Price per unit</th><td>BDT <?= e($r['discounted_price']) ?></td></tr>
    <tr><th>Total to pay</th><td><strong>BDT <?= e(number_format($amount, 2)) ?></strong></td></tr>
    <tr><th>Status</th><td><?= any_badge($r['request_status']) ?> <?= $r['payment_status'] ? any_badge($r['payment_status']) : '' ?></td></tr>
  </table>
  <?php if ($canPay): ?>
    <p class="text-muted small">This is a simulated payment (no real money). Use the second button to test a failed payment.</p>
    <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
      <button name="action" value="pay" class="btn btn-success">Pay Now</button>
      <button name="action" value="fail" class="btn btn-outline-danger" onclick="return confirm('Simulate a failed payment? The request will be cancelled.')">Simulate failed payment</button>
      <a class="btn btn-link" href="<?= BASE_URL ?>/org/requests.php">Back</a>
    </form>
  <?php else: ?>
    <div class="alert alert-info mb-2">Nothing to pay for this request.</div>
    <a class="btn btn-link" href="<?= BASE_URL ?>/org/requests.php">Back</a>
  <?php endif; ?>
</div></div></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
