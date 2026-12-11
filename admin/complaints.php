<?php
// admin/complaints.php - list all complaints and update their status
// Complaint status flow: PENDING -> IN_PROGRESS -> RESOLVED / REJECTED
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$admin = require_role('ADMIN');

$statuses = ['PENDING', 'IN_PROGRESS', 'RESOLVED', 'REJECTED'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cid = (int)($_POST['complaint_id'] ?? 0);
    $new = $_POST['status'] ?? '';
    if (!in_array($new, $statuses, true)) {
        flash('danger', 'Invalid status.');
    } else {
        $st = $pdo->prepare('SELECT user_id, subject FROM Complaints WHERE complaint_id = ?');
        $st->execute([$cid]);
        $c = $st->fetch();
        if (!$c) {
            flash('danger', 'Complaint not found.');
        } else {
            $pdo->prepare('UPDATE Complaints SET complaint_status = ? WHERE complaint_id = ?')->execute([$new, $cid]);
            notify($pdo, (int)$c['user_id'], 'Your complaint "' . $c['subject'] . '" is now ' . $new . '.', 'COMPLAINT_UPDATE');
            flash('success', 'Complaint updated.');
        }
    }
    redirect('/admin/complaints.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

$filter = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) { $filter = ''; }

$rows = db_rows($pdo, "SELECT c.complaint_id, c.subject, c.description, c.complaint_status, c.created_at, u.name, u.email, u.role
                       FROM Complaints c JOIN Users u ON u.user_id = c.user_id
                       WHERE (? = '' OR c.complaint_status = ?) ORDER BY c.created_at DESC", [$filter, $filter]);

$pageTitle = 'Complaints';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="mb-0">Complaints</h4>
  <div class="btn-group btn-group-sm">
    <a class="btn btn-outline-secondary <?= $filter === '' ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/complaints.php">All</a>
    <?php foreach ($statuses as $s): ?><a class="btn btn-outline-secondary <?= $filter === $s ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/complaints.php?status=<?= $s ?>"><?= $s ?></a><?php endforeach; ?>
  </div>
</div>
<div class="table-responsive"><table class="table table-bordered bg-white align-middle">
  <thead class="table-light"><tr><th>#</th><th>From</th><th>Subject / details</th><th>Date</th><th>Status</th><th style="width:210px">Update</th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?>
    <tr><td><?= (int)$c['complaint_id'] ?></td>
        <td><?= e($c['name']) ?><br><small class="text-muted"><?= e($c['role']) ?> · <?= e($c['email']) ?></small></td>
        <td><strong><?= e($c['subject']) ?></strong><br><small><?= nl2br(e($c['description'])) ?></small></td>
        <td><?= e($c['created_at']) ?></td><td><?= any_badge($c['complaint_status']) ?></td>
        <td><form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
          <select name="status" class="form-select form-select-sm"><?php foreach ($statuses as $s): ?><option <?= $c['complaint_status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
          <button class="btn btn-sm btn-success">Save</button></form></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-muted">No complaints.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
