<?php
// admin/users.php - list all users, Block / Activate
// DBMS concept: LEFT JOIN (a user has a Businesses row OR an Organizations row OR neither)
require_once __DIR__ . '/../includes/auth.php';
$admin = require_role('ADMIN');

// Constant SQL text (no user input inside it)
$userSql = "SELECT u.user_id, u.name, u.email, u.role, u.account_status, u.created_at,
                   COALESCE(b.verification_status, o.verification_status) AS verification
            FROM Users u
            LEFT JOIN Businesses b ON b.user_id = u.user_id
            LEFT JOIN Organizations o ON o.user_id = u.user_id";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $targetId = (int)($_POST['user_id'] ?? 0);
    $action   = $_POST['action'] ?? '';

    $stmt = $pdo->prepare($userSql . ' WHERE u.user_id = ?');
    $stmt->execute([$targetId]);
    $t = $stmt->fetch();

    if (!$t || !in_array($action, ['block', 'activate'], true)) {
        flash('danger', 'Invalid request.');
    } elseif ($t['role'] === 'ADMIN') {
        flash('danger', 'Admin accounts cannot be blocked here.');
    } elseif ($action === 'block') {
        $pdo->prepare("UPDATE Users SET account_status = 'BLOCKED' WHERE user_id = ?")->execute([$targetId]);
        flash('success', 'User blocked.');
    } else {
        // A business/org must be APPROVED before it can be active: use the Verify page for those.
        if (in_array($t['role'], ['BUSINESS', 'ORG'], true) && $t['verification'] !== 'APPROVED') {
            flash('warning', 'This account is not approved. Use the Verify page.');
        } else {
            $pdo->prepare("UPDATE Users SET account_status = 'ACTIVE' WHERE user_id = ?")->execute([$targetId]);
            flash('success', 'User activated.');
        }
    }
    redirect('/admin/users.php');
}

$users = $pdo->query($userSql . ' ORDER BY u.created_at DESC, u.user_id DESC')->fetchAll();

$pageTitle = 'Users';
require __DIR__ . '/../includes/header.php';
$badge = ['ACTIVE' => 'success', 'PENDING' => 'warning', 'BLOCKED' => 'danger'];
?>
<h4 class="mb-3">All Users</h4>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Verification</th><th>Action</th></tr></thead>
  <tbody>
  <?php foreach ($users as $r): ?>
    <tr>
      <td><?= (int)$r['user_id'] ?></td><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['role']) ?></td>
      <td><span class="badge bg-<?= $badge[$r['account_status']] ?? 'secondary' ?>"><?= e($r['account_status']) ?></span></td>
      <td><?= e($r['verification'] ?? '-') ?></td>
      <td>
        <?php if ($r['role'] !== 'ADMIN'): ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
          <?php if ($r['account_status'] === 'ACTIVE'): ?>
            <button name="action" value="block" class="btn btn-sm btn-danger">Block</button>
          <?php else: ?>
            <button name="action" value="activate" class="btn btn-sm btn-success">Activate</button>
          <?php endif; ?>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
