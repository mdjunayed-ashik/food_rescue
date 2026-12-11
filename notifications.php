<?php
// notifications.php - the notification list of the logged-in user (any role)
// Notifications are written by the other pages (approval, payment, delivery, complaints...).
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$uid  = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'mark_all') {
        $pdo->prepare('UPDATE Notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
        flash('success', 'All notifications marked as read.');
    } elseif (($_POST['action'] ?? '') === 'mark_read') {
        // user_id in WHERE: you can only change YOUR notifications
        $pdo->prepare('UPDATE Notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?')->execute([(int)($_POST['notification_id'] ?? 0), $uid]);
    }
    redirect('/notifications.php');
}

$st = $pdo->prepare('SELECT notification_id, message, notification_type, is_read, created_at FROM Notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100');
$st->execute([$uid]);
$rows = $st->fetchAll();
$unread = 0;
foreach ($rows as $r) { if (!$r['is_read']) $unread++; }

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="mb-0">Notifications <?php if ($unread): ?><span class="badge bg-danger"><?= $unread ?> new</span><?php endif; ?></h4>
  <?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_all"><button class="btn btn-sm btn-outline-secondary">Mark all as read</button></form><?php endif; ?>
</div>
<div class="list-group">
<?php foreach ($rows as $n): ?>
  <div class="list-group-item d-flex justify-content-between align-items-start <?= $n['is_read'] ? '' : 'list-group-item-warning' ?>">
    <div><div><?= e($n['message']) ?></div><small class="text-muted"><?= e($n['created_at']) ?> · <?= e($n['notification_type']) ?></small></div>
    <?php if (!$n['is_read']): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_read"><input type="hidden" name="notification_id" value="<?= (int)$n['notification_id'] ?>">
        <button class="btn btn-sm btn-outline-success">Mark read</button></form>
    <?php endif; ?>
  </div>
<?php endforeach; if (!$rows): ?><div class="alert alert-info">No notifications yet.</div><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
