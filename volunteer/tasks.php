<?php
// volunteer/tasks.php - my delivery tasks: Mark Picked Up / Mark Delivered
// DBMS concepts: ownership check (d.volunteer_id = my id) so nobody can update someone else's task,
// status flow ASSIGNED -> PICKED_UP -> DELIVERED, TRANSACTION with row locks, safe_until food-safety rule.
require_once __DIR__ . '/../includes/volunteer.php';
require_once __DIR__ . '/../includes/listings.php';
$vol = require_volunteer();
$vid = (int)$vol['volunteer_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $did    = (int)($_POST['delivery_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    // the task must be assigned to ME
    $own = $pdo->prepare('SELECT fr.listing_id, fr.organization_id FROM Deliveries d JOIN Food_Requests fr ON fr.request_id = d.request_id
                          WHERE d.delivery_id = ? AND d.volunteer_id = ?');
    $own->execute([$did, $vid]);
    $info = $own->fetch();
    if (!$info || !in_array($action, ['pickup', 'deliver'], true)) {
        flash('danger', 'Task not found. You can only update tasks assigned to you.');
        redirect('/volunteer/tasks.php');
    }

    try {
        $pdo->beginTransaction();
        $ls = $pdo->prepare('SELECT listing_id, safe_until FROM Food_Listings WHERE listing_id = ? FOR UPDATE');
        $ls->execute([(int)$info['listing_id']]);
        $L = $ls->fetch();
        $ds = $pdo->prepare('SELECT d.delivery_status, d.request_id, fr.request_status FROM Deliveries d JOIN Food_Requests fr ON fr.request_id = d.request_id
                             WHERE d.delivery_id = ? AND d.volunteer_id = ? FOR UPDATE');
        $ds->execute([$did, $vid]);
        $D = $ds->fetch();
        $problem = null; $expired = false;

        if (!$D || $D['request_status'] !== 'APPROVED')            $problem = 'This task is no longer active.';
        elseif (strtotime($L['safe_until']) <= time())             $expired = true;
        elseif ($action === 'pickup' && $D['delivery_status'] !== 'ASSIGNED')   $problem = 'Only ASSIGNED tasks can be marked picked up.';
        elseif ($action === 'deliver' && $D['delivery_status'] !== 'PICKED_UP') $problem = 'Mark the task as picked up first.';

        if ($expired) {
            $pdo->rollBack();
            expire_listings($pdo);   // cancels the request and the delivery, frees the volunteer
            flash('danger', 'This food has passed its safe-until time. The task was cancelled for safety.');
        } elseif ($problem !== null) {
            $pdo->rollBack();
            flash('danger', $problem);
        } else {
            $now = date('Y-m-d H:i:s');
            $ou = $pdo->prepare('SELECT user_id FROM Organizations WHERE organization_id = ?');
            $ou->execute([(int)$info['organization_id']]);
            $orgUser = (int)$ou->fetchColumn();
            if ($action === 'pickup') {
                $pdo->prepare("UPDATE Deliveries SET delivery_status = 'PICKED_UP', pickup_time = ? WHERE delivery_id = ?")->execute([$now, $did]);
                notify($pdo, $orgUser, 'Delivery #' . $did . ' was picked up by the volunteer.', 'DELIVERY_PICKED_UP');
                flash('success', 'Marked as picked up.');
            } else {
                $pdo->prepare("UPDATE Deliveries SET delivery_status = 'DELIVERED', delivery_time = ? WHERE delivery_id = ?")->execute([$now, $did]);
                $pdo->prepare("UPDATE Volunteers SET availability = 'AVAILABLE' WHERE volunteer_id = ? AND availability = 'BUSY'")->execute([$vid]);
                notify($pdo, $orgUser, 'Delivery #' . $did . ' was delivered. You can now record the distribution.', 'DELIVERY_DELIVERED');
                flash('success', 'Marked as delivered. Thank you!');
            }
            $pdo->commit();
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Could not update the task. Please try again.');
    }
    redirect('/volunteer/tasks.php');
}

expire_listings($pdo);

$st = $pdo->prepare("SELECT d.delivery_id, d.delivery_quantity, d.pickup_location, d.delivery_location, d.assigned_at, d.pickup_time, d.delivery_time, d.delivery_status,
        p.product_name, p.unit, o.organization_name, b.business_name, fl.safe_until
    FROM Deliveries d
    JOIN Food_Requests fr ON fr.request_id = d.request_id
    JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
    JOIN Food_Products p ON p.product_id = fl.product_id
    JOIN Organizations o ON o.organization_id = fr.organization_id
    JOIN Businesses b ON b.business_id = fl.business_id
    WHERE d.volunteer_id = ? ORDER BY d.delivery_id DESC");
$st->execute([$vid]);
$tasks = $st->fetchAll();

$pageTitle = 'My Tasks';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">My delivery tasks</h4>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>#</th><th>Food</th><th>Pick up from</th><th>Deliver to</th><th>Safe until</th><th>Status</th><th>Times</th><th>Action</th></tr></thead><tbody>
  <?php foreach ($tasks as $t): ?>
    <tr>
      <td><?= (int)$t['delivery_id'] ?></td>
      <td><?= e($t['product_name']) ?><br><small><?= e($t['delivery_quantity']) ?> <?= e($t['unit']) ?></small></td>
      <td><?= e($t['business_name']) ?><br><small><?= e($t['pickup_location']) ?></small></td>
      <td><?= e($t['organization_name']) ?><br><small><?= e($t['delivery_location']) ?></small></td>
      <td><?= e($t['safe_until']) ?></td><td><?= any_badge($t['delivery_status']) ?></td>
      <td><small>Assigned: <?= e($t['assigned_at']) ?><br>Picked: <?= e($t['pickup_time']) ?><br>Delivered: <?= e($t['delivery_time']) ?></small></td>
      <td>
        <?php if ($t['delivery_status'] === 'ASSIGNED'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="delivery_id" value="<?= (int)$t['delivery_id'] ?>"><button name="action" value="pickup" class="btn btn-sm btn-warning">Mark Picked Up</button></form>
        <?php elseif ($t['delivery_status'] === 'PICKED_UP'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="delivery_id" value="<?= (int)$t['delivery_id'] ?>"><button name="action" value="deliver" class="btn btn-sm btn-success">Mark Delivered</button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$tasks): ?><tr><td colspan="8" class="text-muted">No tasks assigned to you yet.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
