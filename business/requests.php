<?php
// business/requests.php - incoming requests: Approve / Reject
// DBMS concepts (Section 6 "Reservation pattern"): ONE TRANSACTION that
//   1. locks the listing row (SELECT ... FOR UPDATE) 2. locks the request and the source stock row
//   3. checks safe_until, status and quantity 4. sets APPROVED 5. writes a RESERVATION to
//   Inventory_Transactions 6. sets the listing RESERVED when nothing is left 7. writes Listing_Status_History.
// Because the listing row is locked, two organizations cannot both get the last quantity.
require_once __DIR__ . '/../includes/listings.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];
$uid = (int)$biz['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rid    = (int)($_POST['request_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    // ownership: the request must belong to a listing of THIS business
    $own = $pdo->prepare('SELECT fr.listing_id FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                          WHERE fr.request_id = ? AND fl.business_id = ?');
    $own->execute([$rid, $bid]);
    $listingId = $own->fetchColumn();

    if (!$listingId || !in_array($action, ['approve', 'reject'], true)) {
        flash('danger', 'Request not found.');
        redirect('/business/requests.php');
    }

    if ($action === 'reject') {
        try {
            $pdo->beginTransaction();
            $up = $pdo->prepare("UPDATE Food_Requests SET request_status = 'REJECTED' WHERE request_id = ? AND request_status = 'PENDING'");
            $up->execute([$rid]);
            if ($up->rowCount() === 0) {
                $pdo->rollBack(); flash('warning', 'That request was already processed.');
            } else {
                $o = $pdo->prepare('SELECT o.user_id FROM Food_Requests fr JOIN Organizations o ON o.organization_id = fr.organization_id WHERE fr.request_id = ?');
                $o->execute([$rid]);
                notify($pdo, (int)$o->fetchColumn(), 'Your request #' . $rid . ' was rejected by the business.', 'REQUEST_REJECTED');
                $pdo->commit();
                flash('success', 'Request rejected.');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not reject the request.');
        }
        redirect('/business/requests.php');
    }

    // ---------------- APPROVE ----------------
    try {
        $pdo->beginTransaction();
        $expired = false; $problem = null;

        // 1. lock the listing row
        $ls = $pdo->prepare('SELECT * FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
        $ls->execute([(int)$listingId]);
        $L = $ls->fetch();
        // 2. lock the request row
        $rs = $pdo->prepare('SELECT * FROM Food_Requests WHERE request_id = ? FOR UPDATE');
        $rs->execute([$rid]);
        $R = $rs->fetch();
        // lock the stock source row too (a batch may back several listings)
        if ($L['batch_id'] !== null) {
            $pdo->prepare('SELECT batch_id FROM Inventory_Batches WHERE batch_id = ? FOR UPDATE')->execute([(int)$L['batch_id']]);
        } else {
            $pdo->prepare('SELECT production_id FROM Production_Records WHERE production_id = ? FOR UPDATE')->execute([(int)$L['production_id']]);
        }

        // 3. checks
        if ($R['request_status'] !== 'PENDING') {
            $problem = 'That request was already processed.';
        } elseif (strtotime($L['safe_until']) <= time()) {
            $expired = true;
        } elseif ($L['listing_status'] !== 'AVAILABLE') {
            $problem = 'This listing is no longer available.';
        } else {
            $remaining = round((float)$L['quantity'] - listing_reserved_qty($pdo, (int)$L['listing_id']), 2);
            $stock = ($L['batch_id'] !== null) ? batch_stock($pdo, (int)$L['batch_id'])['available']
                                               : production_stock($pdo, (int)$L['production_id'])['available'];
            $want = round((float)$R['requested_quantity'], 2);
            if ($want > $remaining)      $problem = 'Not enough quantity left in this listing (left: ' . $remaining . ').';
            elseif ($want > $stock)      $problem = 'Not enough stock in the source (available: ' . $stock . ').';
        }

        if ($expired) {
            $pdo->rollBack();
            expire_listings($pdo);            // listing -> EXPIRED, open requests cancelled
            flash('danger', 'This listing has passed its safe-until time. It is now EXPIRED and the request cannot be approved.');
        } elseif ($problem !== null) {
            $pdo->rollBack();
            flash('danger', $problem);
        } else {
            // 4. approve
            $pdo->prepare("UPDATE Food_Requests SET request_status = 'APPROVED' WHERE request_id = ?")->execute([$rid]);
            // 5. reserve stock in the ledger (batch source)
            if ($L['batch_id'] !== null) {
                $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES (?, 'RESERVATION', ?, ?)")
                    ->execute([(int)$L['batch_id'], $R['requested_quantity'], $rid]);
            }
            // 6. + 7. fully reserved -> listing RESERVED + history
            if (round($remaining - $want, 2) <= 0) {
                $pdo->prepare("UPDATE Food_Listings SET listing_status = 'RESERVED' WHERE listing_id = ?")->execute([(int)$L['listing_id']]);
                log_listing_status($pdo, (int)$L['listing_id'], 'AVAILABLE', 'RESERVED', $uid);
            }
            $o = $pdo->prepare('SELECT o.user_id FROM Organizations o WHERE o.organization_id = ?');
            $o->execute([(int)$R['organization_id']]);
            $msg = 'Your request #' . $rid . ' was approved.';
            if ($L['listing_type'] === 'DISCOUNTED_SALE') {
                $msg .= ' Please pay BDT ' . number_format($want * (float)$L['discounted_price'], 2) . ' to continue.';
            }
            notify($pdo, (int)$o->fetchColumn(), $msg, 'REQUEST_APPROVED');
            $pdo->commit();
            flash('success', 'Request approved and stock reserved.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Could not approve the request. Please try again.');
    }
    redirect('/business/requests.php');
}

expire_listings($pdo);   // clean up anything that expired while this page was closed

$st = $pdo->prepare("SELECT fr.request_id, fr.requested_quantity, fr.request_date, fr.request_status,
        o.organization_name, fl.listing_id, fl.listing_type, fl.discounted_price, fl.safe_until, fl.listing_status,
        p.product_name, p.unit, t.payment_status
    FROM Food_Requests fr
    JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
    JOIN Food_Products p ON p.product_id = fl.product_id
    JOIN Organizations o ON o.organization_id = fr.organization_id
    LEFT JOIN Transactions t ON t.request_id = fr.request_id
    WHERE fl.business_id = ?
    ORDER BY FIELD(fr.request_status,'PENDING','APPROVED','COMPLETED','REJECTED','CANCELLED'), fr.request_date DESC");
$st->execute([$bid]);
$rows = $st->fetchAll();

$pageTitle = 'Incoming Requests';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Incoming requests</h4>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>#</th><th>Organization</th><th>Product</th><th>Type</th><th>Quantity</th><th>Amount (BDT)</th><th>Payment</th><th>Listing</th><th>Status</th><th>Action</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= (int)$r['request_id'] ?></td><td><?= e($r['organization_name']) ?></td><td><?= e($r['product_name']) ?></td><td><?= any_badge($r['listing_type']) ?></td>
      <td><?= e($r['requested_quantity']) ?> <?= e($r['unit']) ?></td>
      <td><?= $r['listing_type'] === 'DONATION' ? '-' : e(number_format((float)$r['requested_quantity'] * (float)$r['discounted_price'], 2)) ?></td>
      <td><?= $r['listing_type'] === 'DONATION' ? 'none (free)' : ($r['payment_status'] ? any_badge($r['payment_status']) : '<span class="text-muted">not paid</span>') ?></td>
      <td>#<?= (int)$r['listing_id'] ?> <?= any_badge($r['listing_status']) ?></td>
      <td><?= any_badge($r['request_status']) ?></td>
      <td>
        <?php if ($r['request_status'] === 'PENDING'): ?>
        <form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
          <button name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
          <button name="action" value="reject" class="btn btn-sm btn-danger" onclick="return confirm('Reject this request?')">Reject</button>
        </form><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="text-muted">No requests yet.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
