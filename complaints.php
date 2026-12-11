<?php
// complaints.php - BUSINESS / ORG / VOLUNTEER users send a complaint and see its status
require_once __DIR__ . '/includes/listings.php';
$user = require_login();
if ($user['role'] === 'ADMIN') {
    redirect('/admin/complaints.php');          // admins handle complaints, they do not send them
}

$errors = [];
$subject = ''; $description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $subject     = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($subject === '' || mb_strlen($subject) > 150)            $errors[] = 'Subject is required (max 150 characters).';
    if ($description === '' || mb_strlen($description) > 2000)   $errors[] = 'Description is required (max 2000 characters).';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO Complaints (user_id, subject, description) VALUES (?,?,?)')->execute([(int)$user['user_id'], $subject, $description]);
            // tell every admin
            $admins = $pdo->query("SELECT user_id FROM Users WHERE role = 'ADMIN' AND account_status = 'ACTIVE'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($admins as $aid) {
                notify($pdo, (int)$aid, 'New complaint from ' . $user['name'] . ': ' . $subject, 'NEW_COMPLAINT');
            }
            $pdo->commit();
            flash('success', 'Your complaint was sent. The admin will review it.');
            redirect('/complaints.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = 'Could not send the complaint. Please try again.';
        }
    }
}

$st = $pdo->prepare('SELECT complaint_id, subject, description, complaint_status, created_at FROM Complaints WHERE user_id = ? ORDER BY created_at DESC');
$st->execute([(int)$user['user_id']]);
$mine = $st->fetchAll();

$pageTitle = 'Complaints';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-5"><div class="card shadow-sm"><div class="card-body">
  <h5>Send a complaint</h5>
  <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post"><?= csrf_field() ?>
    <div class="mb-2"><label class="form-label">Subject</label><input name="subject" class="form-control" value="<?= e($subject) ?>"></div>
    <div class="mb-3"><label class="form-label">Description</label><textarea name="description" rows="5" class="form-control"><?= e($description) ?></textarea></div>
    <button class="btn btn-success">Send</button>
  </form></div></div></div>
 <div class="col-lg-7">
  <h5>My complaints</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
   <thead class="table-light"><tr><th>#</th><th>Subject</th><th>Date</th><th>Status</th></tr></thead><tbody>
   <?php foreach ($mine as $c): ?>
     <tr><td><?= (int)$c['complaint_id'] ?></td><td><strong><?= e($c['subject']) ?></strong><br><small><?= nl2br(e($c['description'])) ?></small></td>
         <td><?= e($c['created_at']) ?></td><td><?= any_badge($c['complaint_status']) ?></td></tr>
   <?php endforeach; if (!$mine): ?><tr><td colspan="4" class="text-muted">You have not sent any complaints.</td></tr><?php endif; ?>
   </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
