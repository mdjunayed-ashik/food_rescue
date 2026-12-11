<?php
// org/volunteers.php - members/volunteers of the organization + assign a volunteer to an approved request
// DBMS concepts: many-to-many style link table (Organization_Members), TRANSACTION + row locks
// (listing -> request -> volunteer), NOT EXISTS subquery, creating a Deliveries row (status ASSIGNED).
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];
$uid = (int)$org['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ---------- add a volunteer to my organization ----------
    if ($action === 'add_member') {
        $email = trim($_POST['email'] ?? '');
        $st = $pdo->prepare("SELECT u.user_id FROM Users u JOIN Volunteers v ON v.user_id = u.user_id
                             WHERE u.email = ? AND u.role = 'VOLUNTEER' AND u.account_status = 'ACTIVE'");
        $st->execute([$email]);
        $vuid = $st->fetchColumn();
        if (!$vuid) {
            flash('danger', 'No active volunteer account found with that email.');
        } else {
            $ex = $pdo->prepare('SELECT membership_id, status FROM Organization_Members WHERE organization_id = ? AND user_id = ?');
            $ex->execute([$oid, (int)$vuid]);
            $m = $ex->fetch();
            if ($m && $m['status'] === 'ACTIVE') {
                flash('warning', 'This volunteer is already in your organization.');
            } elseif ($m) {
                $pdo->prepare("UPDATE Organization_Members SET status = 'ACTIVE' WHERE membership_id = ?")->execute([(int)$m['membership_id']]);
                flash('success', 'Volunteer re-activated.');
            } else {
                $pdo->prepare("INSERT INTO Organization_Members (organization_id, user_id, member_role) VALUES (?,?, 'VOLUNTEER')")->execute([$oid, (int)$vuid]);
                notify($pdo, (int)$vuid, $org['organization_name'] . ' added you as a volunteer.', 'MEMBERSHIP');
                flash('success', 'Volunteer added.');
            }
        }
        redirect('/org/volunteers.php');
    }

    // ---------- remove (deactivate) a volunteer ----------
    if ($action === 'remove_member') {
        $mid = (int)($_POST['membership_id'] ?? 0);
        $st = $pdo->prepare("SELECT v.availability FROM Organization_Members m JOIN Volunteers v ON v.user_id = m.user_id
                             WHERE m.membership_id = ? AND m.organization_id = ? AND m.member_role = 'VOLUNTEER'");
        $st->execute([$mid, $oid]);
        $av = $st->fetchColumn();
        if ($av === false)            flash('danger', 'Member not found.');
        elseif ($av === 'BUSY')       flash('danger', 'This volunteer has an active delivery and cannot be removed now.');
        else {
            $pdo->prepare("UPDATE Organization_Members SET status = 'INACTIVE' WHERE membership_id = ? AND organization_id = ?")->execute([$mid, $oid]);
            flash('success', 'Volunteer removed from your organization.');
        }
        redirect('/org/volunteers.php');
    }

    // ---------- assign a volunteer: create a Deliveries row ----------
    if ($action === 'assign') {
        $rid  = (int)($_POST['request_id'] ?? 0);
        $volId = (int)($_POST['volunteer_id'] ?? 0);
        $dloc = trim($_POST['delivery_location'] ?? '');
        if ($dloc === '' || mb_strlen($dloc) > 500 || $volId <= 0) {
            flash('danger', 'Choose a volunteer and enter the delivery location.');
            redirect('/org/volunteers.php');
        }
        $own = $pdo->prepare('SELECT listing_id FROM Food_Requests WHERE request_id = ? AND organization_id = ?');
        $own->execute([$rid, $oid]);
        $listingId = $own->fetchColumn();
        if (!$listingId) { flash('danger', 'Request not found.'); redirect('/org/volunteers.php'); }

        try {
            $pdo->beginTransaction();
            $ls = $pdo->prepare('SELECT * FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
            $ls->execute([(int)$listingId]);
            $L = $ls->fetch();
            $rs = $pdo->prepare('SELECT * FROM Food_Requests WHERE request_id = ? AND organization_id = ? FOR UPDATE');
            $rs->execute([$rid, $oid]);
            $R = $rs->fetch();
            $problem = null; $expired = false;

            if (!$R || $R['request_status'] !== 'APPROVED') {
                $problem = 'Only approved requests can get a volunteer.';
            } elseif (strtotime($L['safe_until']) <= time()) {
                $expired = true;
            } else {
                if ($L['listing_type'] === 'DISCOUNTED_SALE') {          // the organization must pay first
                    $pt = $pdo->prepare('SELECT payment_status FROM Transactions WHERE request_id = ?');
                    $pt->execute([$rid]);
                    if ($pt->fetchColumn() !== 'PAID') $problem = 'Pay for this request first.';
                }
                if ($problem === null) {
                    $ad = $pdo->prepare("SELECT COUNT(*) FROM Deliveries WHERE request_id = ? AND delivery_status IN ('PENDING','ASSIGNED','PICKED_UP','DELIVERED')");
                    $ad->execute([$rid]);
                    if ($ad->fetchColumn() > 0) $problem = 'This request already has a delivery.';
                }
                if ($problem === null) {
                    // volunteer must belong to MY organization, be active and AVAILABLE (locked)
                    $vs = $pdo->prepare("SELECT v.volunteer_id, v.user_id FROM Volunteers v
                                         JOIN Organization_Members m ON m.user_id = v.user_id
                                         JOIN Users u ON u.user_id = v.user_id
                                         WHERE v.volunteer_id = ? AND m.organization_id = ? AND m.status = 'ACTIVE' AND m.member_role = 'VOLUNTEER'
                                           AND u.account_status = 'ACTIVE' AND v.availability = 'AVAILABLE' FOR UPDATE");
                    $vs->execute([$volId, $oid]);
                    $V = $vs->fetch();
                    if (!$V) $problem = 'Choose an AVAILABLE volunteer from your own organization.';
                }
            }

            if ($expired) {
                $pdo->rollBack();
                expire_listings($pdo);
                flash('danger', 'The food has passed its safe-until time. The request was cancelled.');
            } elseif ($problem !== null) {
                $pdo->rollBack();
                flash('danger', $problem);
            } else {
                $ba = $pdo->prepare('SELECT address FROM Businesses WHERE business_id = ?');
                $ba->execute([(int)$L['business_id']]);
                $pdo->prepare("INSERT INTO Deliveries (request_id, volunteer_id, delivery_quantity, pickup_location, delivery_location, assigned_at, delivery_status)
                               VALUES (?,?,?,?,?,?, 'ASSIGNED')")
                    ->execute([$rid, $volId, $R['requested_quantity'], $ba->fetchColumn(), $dloc, date('Y-m-d H:i:s')]);
                $pdo->prepare("UPDATE Volunteers SET availability = 'BUSY' WHERE volunteer_id = ?")->execute([$volId]);
                notify($pdo, (int)$V['user_id'], 'New delivery task for request #' . $rid . '. Open My Tasks.', 'DELIVERY_ASSIGNED');
                $pdo->commit();
                flash('success', 'Volunteer assigned.');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not assign the volunteer. Please try again.');
        }
        redirect('/org/volunteers.php');
    }

    // ---------- cancel a delivery that is not picked up yet ----------
    if ($action === 'cancel_delivery') {
        $did = (int)($_POST['delivery_id'] ?? 0);
        $own = $pdo->prepare('SELECT fr.listing_id FROM Deliveries d JOIN Food_Requests fr ON fr.request_id = d.request_id
                              WHERE d.delivery_id = ? AND fr.organization_id = ?');
        $own->execute([$did, $oid]);
        $listingId = $own->fetchColumn();
        if (!$listingId) { flash('danger', 'Delivery not found.'); redirect('/org/volunteers.php'); }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('SELECT listing_id FROM Food_Listings WHERE listing_id = ? FOR UPDATE')->execute([(int)$listingId]);
            $ds = $pdo->prepare('SELECT volunteer_id, delivery_status FROM Deliveries WHERE delivery_id = ? FOR UPDATE');
            $ds->execute([$did]);
            $D = $ds->fetch();
            if (!$D || $D['delivery_status'] !== 'ASSIGNED') {
                $pdo->rollBack(); flash('danger', 'Only deliveries that are not picked up yet can be cancelled.');
            } else {
                $pdo->prepare("UPDATE Deliveries SET delivery_status = 'CANCELLED' WHERE delivery_id = ?")->execute([$did]);
                $pdo->prepare("UPDATE Volunteers SET availability = 'AVAILABLE' WHERE volunteer_id = ? AND availability = 'BUSY'")->execute([(int)$D['volunteer_id']]);
                $vu = $pdo->prepare('SELECT user_id FROM Volunteers WHERE volunteer_id = ?');
                $vu->execute([(int)$D['volunteer_id']]);
                notify($pdo, (int)$vu->fetchColumn(), 'Delivery task #' . $did . ' was cancelled by the organization.', 'DELIVERY_CANCELLED');
                $pdo->commit();
                flash('success', 'Delivery cancelled.');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            flash('danger', 'Could not cancel the delivery.');
        }
        redirect('/org/volunteers.php');
    }
    redirect('/org/volunteers.php');
}

expire_listings($pdo);

// members
$st = $pdo->prepare("SELECT m.membership_id, m.member_role, m.status, m.joined_at, u.name, u.email, u.phone, v.availability
                     FROM Organization_Members m JOIN Users u ON u.user_id = m.user_id
                     LEFT JOIN Volunteers v ON v.user_id = u.user_id
                     WHERE m.organization_id = ? ORDER BY m.status, u.name");
$st->execute([$oid]);
$members = $st->fetchAll();

// AVAILABLE volunteers of this organization (for the assign form)
$st = $pdo->prepare("SELECT v.volunteer_id, u.name FROM Organization_Members m
                     JOIN Users u ON u.user_id = m.user_id JOIN Volunteers v ON v.user_id = u.user_id
                     WHERE m.organization_id = ? AND m.status = 'ACTIVE' AND m.member_role = 'VOLUNTEER'
                       AND u.account_status = 'ACTIVE' AND v.availability = 'AVAILABLE' ORDER BY u.name");
$st->execute([$oid]);
$freeVols = $st->fetchAll();

// approved requests that still need a volunteer (donation, or sale that is PAID); NOT EXISTS = no active delivery yet
$st = $pdo->prepare("SELECT fr.request_id, fr.requested_quantity, p.product_name, p.unit, b.business_name, b.address AS pickup_address,
                            fl.listing_type, fl.safe_until, t.payment_status
                     FROM Food_Requests fr
                     JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                     JOIN Food_Products p ON p.product_id = fl.product_id
                     JOIN Businesses b ON b.business_id = fl.business_id
                     LEFT JOIN Transactions t ON t.request_id = fr.request_id
                     WHERE fr.organization_id = ? AND fr.request_status = 'APPROVED'
                       AND (fl.listing_type = 'DONATION' OR t.payment_status = 'PAID') AND fl.safe_until > NOW()
                       AND NOT EXISTS (SELECT 1 FROM Deliveries d WHERE d.request_id = fr.request_id
                                       AND d.delivery_status IN ('PENDING','ASSIGNED','PICKED_UP','DELIVERED'))
                     ORDER BY fl.safe_until");
$st->execute([$oid]);
$toAssign = $st->fetchAll();

// deliveries of my organization
$st = $pdo->prepare("SELECT d.delivery_id, d.request_id, d.delivery_quantity, d.delivery_status, d.assigned_at, d.pickup_time, d.delivery_time,
                            p.product_name, p.unit, u.name AS volunteer_name
                     FROM Deliveries d
                     JOIN Food_Requests fr ON fr.request_id = d.request_id
                     JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                     JOIN Food_Products p ON p.product_id = fl.product_id
                     JOIN Volunteers v ON v.volunteer_id = d.volunteer_id
                     JOIN Users u ON u.user_id = v.user_id
                     WHERE fr.organization_id = ? ORDER BY d.delivery_id DESC");
$st->execute([$oid]);
$deliveries = $st->fetchAll();

$pageTitle = 'Volunteers & Deliveries';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-5">
  <div class="card shadow-sm mb-3"><div class="card-body">
    <h5>Add a volunteer</h5>
    <p class="text-muted small mb-2">The volunteer must already have a registered volunteer account.</p>
    <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_member">
      <input type="email" name="email" class="form-control" placeholder="volunteer email" required>
      <button class="btn btn-success">Add</button></form>
  </div></div>

  <h5>Members</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>Name</th><th>Role</th><th>Availability</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($members as $m): ?>
      <tr><td><?= e($m['name']) ?><br><small class="text-muted"><?= e($m['email']) ?></small></td><td><?= e($m['member_role']) ?></td>
          <td><?= $m['availability'] ? any_badge($m['availability']) : '-' ?></td><td><?= any_badge($m['status']) ?></td>
          <td><?php if ($m['member_role'] === 'VOLUNTEER' && $m['status'] === 'ACTIVE'): ?>
            <form method="post" onsubmit="return confirm('Remove this volunteer?')"><?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="membership_id" value="<?= (int)$m['membership_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Remove</button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$members): ?><tr><td colspan="5" class="text-muted">No members.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>

 <div class="col-lg-7">
  <h5>Approved requests waiting for a volunteer</h5>
  <?php if (!$freeVols && $toAssign): ?><div class="alert alert-warning py-2">No AVAILABLE volunteer right now.</div><?php endif; ?>
  <div class="table-responsive mb-4"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>#</th><th>Food</th><th>Pick up from</th><th>Assign</th></tr></thead><tbody>
    <?php foreach ($toAssign as $r): ?>
      <tr>
        <td><?= (int)$r['request_id'] ?></td>
        <td><?= e($r['product_name']) ?><br><small><?= e($r['requested_quantity']) ?> <?= e($r['unit']) ?> · <?= any_badge($r['listing_type']) ?> <?= $r['payment_status'] ? any_badge($r['payment_status']) : '' ?></small>
            <br><small class="text-muted">safe until <?= e($r['safe_until']) ?></small></td>
        <td><?= e($r['business_name']) ?><br><small><?= e($r['pickup_address']) ?></small></td>
        <td>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
            <select name="volunteer_id" class="form-select form-select-sm mb-1" required><option value="">Volunteer...</option>
              <?php foreach ($freeVols as $v): ?><option value="<?= (int)$v['volunteer_id'] ?>"><?= e($v['name']) ?></option><?php endforeach; ?></select>
            <input name="delivery_location" class="form-control form-control-sm mb-1" value="<?= e($org['address']) ?>" required>
            <button class="btn btn-sm btn-success" <?= $freeVols ? '' : 'disabled' ?>>Assign</button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$toAssign): ?><tr><td colspan="4" class="text-muted">Nothing to assign. (Sale requests must be paid first.)</td></tr><?php endif; ?>
    </tbody></table></div>

  <h5>Deliveries</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>#</th><th>Request</th><th>Food</th><th>Volunteer</th><th>Status</th><th>Picked up</th><th>Delivered</th><th></th></tr></thead><tbody>
    <?php foreach ($deliveries as $d): ?>
      <tr><td><?= (int)$d['delivery_id'] ?></td><td>#<?= (int)$d['request_id'] ?></td><td><?= e($d['product_name']) ?> (<?= e($d['delivery_quantity']) ?> <?= e($d['unit']) ?>)</td>
          <td><?= e($d['volunteer_name']) ?></td><td><?= any_badge($d['delivery_status']) ?></td><td><?= e($d['pickup_time']) ?></td><td><?= e($d['delivery_time']) ?></td>
          <td><?php if ($d['delivery_status'] === 'ASSIGNED'): ?>
            <form method="post" onsubmit="return confirm('Cancel this delivery?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_delivery"><input type="hidden" name="delivery_id" value="<?= (int)$d['delivery_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$deliveries): ?><tr><td colspan="8" class="text-muted">No deliveries yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
