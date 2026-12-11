<?php
// org/beneficiaries.php - Beneficiaries CRUD (people who receive food; they have NO login)
// DBMS concepts: CHECK (family_size > 0), FOREIGN KEY protection (cannot delete someone who already
// received food), ownership filter (organization_id).
require_once __DIR__ . '/../includes/org.php';
$org = require_approved_org();
$oid = (int)$org['organization_id'];

$errors = [];
$v = ['beneficiary_id' => 0, 'name' => '', 'phone' => '', 'address' => '', 'family_size' => '', 'location' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $bid = (int)($_POST['beneficiary_id'] ?? 0);
        try {
            $st = $pdo->prepare('DELETE FROM Beneficiaries WHERE beneficiary_id = ? AND organization_id = ?');
            $st->execute([$bid, $oid]);
            flash($st->rowCount() ? 'success' : 'danger', $st->rowCount() ? 'Beneficiary deleted.' : 'Beneficiary not found.');
        } catch (PDOException $ex) {
            flash('danger', 'Cannot delete: this person already has food allocation records.');
        }
        redirect('/org/beneficiaries.php');
    }

    if ($action === 'save') {
        foreach (array_keys($v) as $k) { $v[$k] = trim($_POST[$k] ?? ''); }
        $id = (int)$v['beneficiary_id'];
        $fam = filter_var($v['family_size'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

        if ($v['name'] === '' || mb_strlen($v['name']) > 100)  $errors[] = 'Name is required (max 100 characters).';
        if ($v['phone'] !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $v['phone'])) $errors[] = 'Phone number is not valid.';
        if ($v['address'] === '')                               $errors[] = 'Address is required.';
        if ($fam === false)                                     $errors[] = 'Family size must be a whole number from 1 to 100.';
        if (mb_strlen($v['location']) > 150)                    $errors[] = 'Location is too long.';

        if (!$errors) {
            if ($id > 0) {
                $own = $pdo->prepare('SELECT 1 FROM Beneficiaries WHERE beneficiary_id = ? AND organization_id = ?');
                $own->execute([$id, $oid]);
                if (!$own->fetchColumn()) {
                    $errors[] = 'Beneficiary not found.';
                } else {
                    $pdo->prepare('UPDATE Beneficiaries SET name = ?, phone = ?, address = ?, family_size = ?, location = ? WHERE beneficiary_id = ? AND organization_id = ?')
                        ->execute([$v['name'], $v['phone'] ?: null, $v['address'], $fam, $v['location'] ?: null, $id, $oid]);
                    flash('success', 'Beneficiary updated.');
                    redirect('/org/beneficiaries.php');
                }
            } else {
                $pdo->prepare('INSERT INTO Beneficiaries (organization_id, name, phone, address, family_size, location) VALUES (?,?,?,?,?,?)')
                    ->execute([$oid, $v['name'], $v['phone'] ?: null, $v['address'], $fam, $v['location'] ?: null]);
                flash('success', 'Beneficiary added.');
                redirect('/org/beneficiaries.php');
            }
        }
    }
} elseif ((int)($_GET['edit'] ?? 0) > 0) {
    $st = $pdo->prepare('SELECT beneficiary_id, name, phone, address, family_size, location FROM Beneficiaries WHERE beneficiary_id = ? AND organization_id = ?');
    $st->execute([(int)$_GET['edit'], $oid]);
    $row = $st->fetch();
    if (!$row) { flash('danger', 'Beneficiary not found.'); redirect('/org/beneficiaries.php'); }
    foreach (array_keys($v) as $k) { $v[$k] = (string)($row[$k] ?? ''); }
}

$st = $pdo->prepare('SELECT beneficiary_id, name, phone, address, family_size, location FROM Beneficiaries WHERE organization_id = ? ORDER BY name');
$st->execute([$oid]);
$rows = $st->fetchAll();

$pageTitle = 'Beneficiaries';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
  <h5><?= (int)$v['beneficiary_id'] ? 'Edit beneficiary' : 'Add beneficiary' ?></h5>
  <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="beneficiary_id" value="<?= (int)$v['beneficiary_id'] ?>">
    <div class="mb-2"><label class="form-label">Name</label><input name="name" class="form-control" value="<?= e($v['name']) ?>"></div>
    <div class="mb-2"><label class="form-label">Phone (optional)</label><input name="phone" class="form-control" value="<?= e($v['phone']) ?>"></div>
    <div class="mb-2"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"><?= e($v['address']) ?></textarea></div>
    <div class="row"><div class="col-6 mb-2"><label class="form-label">Family size</label><input type="number" min="1" name="family_size" class="form-control" value="<?= e($v['family_size']) ?>"></div>
    <div class="col-6 mb-2"><label class="form-label">Area</label><input name="location" class="form-control" value="<?= e($v['location']) ?>"></div></div>
    <button class="btn btn-success"><?= (int)$v['beneficiary_id'] ? 'Update' : 'Add' ?></button>
    <?php if ((int)$v['beneficiary_id']): ?><a class="btn btn-link" href="<?= BASE_URL ?>/org/beneficiaries.php">Cancel</a><?php endif; ?>
  </form></div></div></div>
 <div class="col-lg-8">
  <h5>My beneficiaries (<?= count($rows) ?>)</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>Name</th><th>Phone</th><th>Address</th><th>Family</th><th>Area</th><th style="width:140px"></th></tr></thead><tbody>
    <?php foreach ($rows as $b): ?>
      <tr><td><?= e($b['name']) ?></td><td><?= e($b['phone']) ?></td><td><?= e($b['address']) ?></td><td><?= (int)$b['family_size'] ?></td><td><?= e($b['location']) ?></td>
        <td class="d-flex gap-1"><a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/org/beneficiaries.php?edit=<?= (int)$b['beneficiary_id'] ?>">Edit</a>
          <form method="post" onsubmit="return confirm('Delete this beneficiary?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="beneficiary_id" value="<?= (int)$b['beneficiary_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-muted">No beneficiaries yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
