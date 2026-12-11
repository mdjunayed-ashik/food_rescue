<?php
// volunteer/dashboard.php - availability toggle, counters and a chart
require_once __DIR__ . '/../includes/volunteer.php';
require_once __DIR__ . '/../includes/listings.php';
require_once __DIR__ . '/../includes/stats.php';
$vol = require_volunteer();
$vid = (int)$vol['volunteer_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = $_POST['availability'] ?? '';
    if (!in_array($new, ['AVAILABLE', 'UNAVAILABLE'], true)) {
        flash('danger', 'Invalid choice.');
    } else {
        // a BUSY volunteer (active delivery) cannot change availability
        $st = $pdo->prepare("UPDATE Volunteers SET availability = ? WHERE volunteer_id = ? AND availability <> 'BUSY'");
        $st->execute([$new, $vid]);
        flash($st->rowCount() ? 'success' : 'warning', $st->rowCount() ? 'Availability updated.' : 'No change (you are BUSY with a delivery, or it is already set).');
    }
    redirect('/volunteer/dashboard.php');
}

expire_listings($pdo);

$availability = db_value($pdo, 'SELECT availability FROM Volunteers WHERE volunteer_id = ?', [$vid]);
$active    = db_value($pdo, "SELECT COUNT(*) FROM Deliveries WHERE volunteer_id = ? AND delivery_status IN ('ASSIGNED','PICKED_UP')", [$vid]);
$delivered = db_value($pdo, "SELECT COUNT(*) FROM Deliveries WHERE volunteer_id = ? AND delivery_status = 'DELIVERED'", [$vid]);
$qtyMoved  = db_value($pdo, "SELECT COALESCE(SUM(delivery_quantity), 0) FROM Deliveries WHERE volunteer_id = ? AND delivery_status = 'DELIVERED'", [$vid]);
$byStatus  = db_rows($pdo, 'SELECT delivery_status, COUNT(*) AS n FROM Deliveries WHERE volunteer_id = ? GROUP BY delivery_status', [$vid]);

$useCharts = true;
$pageTitle = 'Volunteer Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Volunteer Dashboard</h4>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="card shadow-sm text-center"><div class="card-body">
    <div class="text-muted small">Availability</div><div class="fs-4 mb-2"><?= any_badge($availability) ?></div>
    <form method="post" class="d-grid gap-1"><?= csrf_field() ?>
      <button name="availability" value="AVAILABLE" class="btn btn-sm btn-success">Set Available</button>
      <button name="availability" value="UNAVAILABLE" class="btn btn-sm btn-outline-secondary">Set Unavailable</button>
    </form></div></div></div>
  <?= stat_card('Active tasks', $active, 'border-warning') ?>
  <?= stat_card('Deliveries completed', $delivered, 'border-success') ?>
  <?= stat_card('Food delivered (qty)', num($qtyMoved)) ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-6"><?= chart_card('chDel', 'My deliveries by status', 'doughnut', array_column($byStatus, 'delivery_status'), array_column($byStatus, 'n'), 'Deliveries') ?></div>
</div>
<a class="btn btn-success" href="<?= BASE_URL ?>/volunteer/tasks.php">Open my tasks</a>
<?php require __DIR__ . '/../includes/footer.php'; ?>
