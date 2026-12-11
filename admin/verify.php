<?php
// admin/verify.php - approve or reject pending businesses and organizations
// DBMS concepts: TRANSACTION + row lock (SELECT ... FOR UPDATE) so one decision is applied once,
// JOIN between Businesses/Organizations and Users.
require_once __DIR__ . '/../includes/auth.php';
$admin = require_role('ADMIN');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $type   = $_POST['type'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if (!in_array($type, ['business', 'org'], true) || !in_array($action, ['approve', 'reject'], true) || $id <= 0) {
        flash('danger', 'Invalid request.');
        redirect('/admin/verify.php');
    }

    // Two fixed prepared statements per type (no SQL built from user input)
    if ($type === 'business') {
        $find = $pdo->prepare("SELECT user_id FROM Businesses WHERE business_id = ? AND verification_status = 'PENDING' FOR UPDATE");
        $set  = $pdo->prepare("UPDATE Businesses SET verification_status = ? WHERE business_id = ?");
        $label = 'business';
    } else {
        $find = $pdo->prepare("SELECT user_id FROM Organizations WHERE organization_id = ? AND verification_status = 'PENDING' FOR UPDATE");
        $set  = $pdo->prepare("UPDATE Organizations SET verification_status = ? WHERE organization_id = ?");
        $label = 'organization';
    }

    try {
        $pdo->beginTransaction();
        $find->execute([$id]);
        $targetUserId = $find->fetchColumn();      // false if not pending any more

        if ($targetUserId === false) {
            $pdo->rollBack();
            flash('warning', 'That request was already processed.');
        } else {
            $approve = ($action === 'approve');
            $set->execute([$approve ? 'APPROVED' : 'REJECTED', $id]);

            // Approved -> user can log in (ACTIVE). Rejected -> BLOCKED.
            $pdo->prepare('UPDATE Users SET account_status = ? WHERE user_id = ?')
                ->execute([$approve ? 'ACTIVE' : 'BLOCKED', $targetUserId]);

            $pdo->prepare('INSERT INTO Notifications (user_id, message, notification_type) VALUES (?,?,?)')
                ->execute([$targetUserId,
                           $approve ? "Your $label account was approved. You can log in now."
                                    : "Your $label registration was rejected.",
                           'VERIFICATION']);
            $pdo->commit();
            flash('success', ucfirst($label) . ($approve ? ' approved.' : ' rejected.'));
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('danger', 'Could not update. Please try again.');
    }
    redirect('/admin/verify.php');
}

// JOIN: profile table + Users (contact details)
$pendingBiz = $pdo->query("SELECT b.business_id, b.business_name, b.business_type, b.address, b.license_number, b.created_at,
                                  u.name, u.email, u.phone
                           FROM Businesses b JOIN Users u ON u.user_id = b.user_id
                           WHERE b.verification_status = 'PENDING' ORDER BY b.created_at")->fetchAll();

$pendingOrg = $pdo->query("SELECT o.organization_id, o.organization_name, o.organization_type, o.address, o.registration_number,
                                  o.contact_number, o.created_at, u.name, u.email
                           FROM Organizations o JOIN Users u ON u.user_id = o.user_id
                           WHERE o.verification_status = 'PENDING' ORDER BY o.created_at")->fetchAll();

$pageTitle = 'Verify Accounts';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Pending Businesses</h4>
<div class="table-responsive mb-4"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>Business</th><th>Type</th><th>Owner / Contact</th><th>Address</th><th>License</th><th>Applied</th><th>Action</th></tr></thead>
  <tbody>
  <?php foreach ($pendingBiz as $b): ?>
    <tr>
      <td><?= e($b['business_name']) ?></td><td><?= e($b['business_type']) ?></td>
      <td><?= e($b['name']) ?><br><small><?= e($b['email']) ?> <?= e($b['phone']) ?></small></td>
      <td><?= e($b['address']) ?></td><td><?= e($b['license_number']) ?></td><td><?= e($b['created_at']) ?></td>
      <td>
        <form method="post" class="d-flex gap-1">
          <?= csrf_field() ?><input type="hidden" name="type" value="business"><input type="hidden" name="id" value="<?= (int)$b['business_id'] ?>">
          <button name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
          <button name="action" value="reject" class="btn btn-sm btn-danger" onclick="return confirm('Reject this business?')">Reject</button>
        </form>
      </td>
    </tr>
  <?php endforeach; if (!$pendingBiz): ?><tr><td colspan="7" class="text-muted">No pending businesses.</td></tr><?php endif; ?>
  </tbody></table></div>

<h4 class="mb-3">Pending Organizations</h4>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>Organization</th><th>Type</th><th>Contact</th><th>Address</th><th>Reg. no.</th><th>Applied</th><th>Action</th></tr></thead>
  <tbody>
  <?php foreach ($pendingOrg as $o): ?>
    <tr>
      <td><?= e($o['organization_name']) ?></td><td><?= e($o['organization_type']) ?></td>
      <td><?= e($o['name']) ?><br><small><?= e($o['email']) ?> <?= e($o['contact_number']) ?></small></td>
      <td><?= e($o['address']) ?></td><td><?= e($o['registration_number']) ?></td><td><?= e($o['created_at']) ?></td>
      <td>
        <form method="post" class="d-flex gap-1">
          <?= csrf_field() ?><input type="hidden" name="type" value="org"><input type="hidden" name="id" value="<?= (int)$o['organization_id'] ?>">
          <button name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
          <button name="action" value="reject" class="btn btn-sm btn-danger" onclick="return confirm('Reject this organization?')">Reject</button>
        </form>
      </td>
    </tr>
  <?php endforeach; if (!$pendingOrg): ?><tr><td colspan="7" class="text-muted">No pending organizations.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
