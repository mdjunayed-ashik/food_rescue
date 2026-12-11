<?php
// business/products.php - Products CRUD + add a food category
// DBMS concepts: FOREIGN KEYS (product -> business, product -> category), UNIQUE (category name),
// ownership filter (business_id = logged-in business), JOIN to show the category name.
require_once __DIR__ . '/../includes/inventory.php';
$biz = require_approved_business();
$bid = (int)$biz['business_id'];

$cats   = $pdo->query('SELECT category_id, category_name FROM Food_Categories ORDER BY category_name')->fetchAll();
$catIds = array_map('intval', array_column($cats, 'category_id'));

$errors = [];
$v = ['product_id' => 0, 'category_id' => '', 'product_name' => '', 'description' => '', 'unit' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_category') {
        $name = trim($_POST['category_name'] ?? '');
        if ($name === '' || mb_strlen($name) > 100) {
            flash('danger', 'Category name is required (max 100 characters).');
        } else {
            try {
                $pdo->prepare('INSERT INTO Food_Categories (category_name) VALUES (?)')->execute([$name]);
                flash('success', 'Category added.');
            } catch (PDOException $ex) {
                flash('danger', $ex->getCode() === '23000' ? 'That category already exists.' : 'Could not add the category.');
            }
        }
        redirect('/business/products.php');
    }

    if ($action === 'delete') {
        $pid = (int)($_POST['product_id'] ?? 0);
        try {
            // business_id in WHERE = you can only delete YOUR products
            $st = $pdo->prepare('DELETE FROM Food_Products WHERE product_id = ? AND business_id = ?');
            $st->execute([$pid, $bid]);
            flash($st->rowCount() ? 'success' : 'danger', $st->rowCount() ? 'Product deleted.' : 'Product not found.');
        } catch (PDOException $ex) {
            // FOREIGN KEY protects data: a product used by batches / production / listings cannot be deleted
            flash('danger', 'Cannot delete: this product is used by batches, production or listings.');
        }
        redirect('/business/products.php');
    }

    if ($action === 'save') {
        $v['product_id']   = (int)($_POST['product_id'] ?? 0);
        $v['category_id']  = (int)($_POST['category_id'] ?? 0);
        $v['product_name'] = trim($_POST['product_name'] ?? '');
        $v['description']  = trim($_POST['description'] ?? '');
        $v['unit']         = trim($_POST['unit'] ?? '');

        if (!in_array($v['category_id'], $catIds, true))                $errors[] = 'Choose a category.';
        if ($v['product_name'] === '' || mb_strlen($v['product_name']) > 150) $errors[] = 'Product name is required (max 150 characters).';
        if ($v['unit'] === '' || mb_strlen($v['unit']) > 30)            $errors[] = 'Unit is required (for example kg, plate, piece).';

        if (!$errors) {
            if ($v['product_id'] > 0) {
                $st = $pdo->prepare('SELECT 1 FROM Food_Products WHERE product_id = ? AND business_id = ?');
                $st->execute([$v['product_id'], $bid]);
                if (!$st->fetchColumn()) {
                    $errors[] = 'Product not found.';
                } else {
                    $pdo->prepare('UPDATE Food_Products SET category_id = ?, product_name = ?, description = ?, unit = ? WHERE product_id = ? AND business_id = ?')
                        ->execute([$v['category_id'], $v['product_name'], $v['description'] ?: null, $v['unit'], $v['product_id'], $bid]);
                    flash('success', 'Product updated.');
                    redirect('/business/products.php');
                }
            } else {
                $pdo->prepare('INSERT INTO Food_Products (business_id, category_id, product_name, description, unit) VALUES (?,?,?,?,?)')
                    ->execute([$bid, $v['category_id'], $v['product_name'], $v['description'] ?: null, $v['unit']]);
                flash('success', 'Product added.');
                redirect('/business/products.php');
            }
        }
    }
} elseif ((int)($_GET['edit'] ?? 0) > 0) {
    $st = $pdo->prepare('SELECT product_id, category_id, product_name, description, unit FROM Food_Products WHERE product_id = ? AND business_id = ?');
    $st->execute([(int)$_GET['edit'], $bid]);
    $row = $st->fetch();
    if (!$row) { flash('danger', 'Product not found.'); redirect('/business/products.php'); }
    $v = array_merge($v, $row);
}

// JOIN: product + category name, only this business
$st = $pdo->prepare('SELECT p.product_id, p.product_name, p.description, p.unit, c.category_name
                     FROM Food_Products p JOIN Food_Categories c ON c.category_id = p.category_id
                     WHERE p.business_id = ? ORDER BY p.product_name');
$st->execute([$bid]);
$products = $st->fetchAll();

$pageTitle = 'Products';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
 <div class="col-lg-4">
  <div class="card shadow-sm mb-3"><div class="card-body">
    <h5><?= $v['product_id'] ? 'Edit product' : 'Add product' ?></h5>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="product_id" value="<?= (int)$v['product_id'] ?>">
      <div class="mb-2"><label class="form-label">Name</label><input name="product_name" class="form-control" value="<?= e($v['product_name']) ?>"></div>
      <div class="mb-2"><label class="form-label">Category</label>
        <select name="category_id" class="form-select"><option value="">-- choose --</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= (int)$v['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Unit (kg, plate, piece...)</label><input name="unit" class="form-control" value="<?= e($v['unit']) ?>"></div>
      <div class="mb-3"><label class="form-label">Description (optional)</label><textarea name="description" class="form-control" rows="2"><?= e($v['description']) ?></textarea></div>
      <button class="btn btn-success"><?= $v['product_id'] ? 'Update' : 'Add' ?></button>
      <?php if ($v['product_id']): ?><a class="btn btn-link" href="<?= BASE_URL ?>/business/products.php">Cancel</a><?php endif; ?>
    </form>
  </div></div>

  <div class="card shadow-sm"><div class="card-body">
    <h6>Need a new category?</h6>
    <form method="post" class="d-flex gap-2">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_category">
      <input name="category_name" class="form-control" placeholder="Category name">
      <button class="btn btn-outline-success">Add</button>
    </form>
  </div></div>
 </div>

 <div class="col-lg-8">
  <h5>My products</h5>
  <div class="table-responsive"><table class="table table-bordered bg-white align-middle">
    <thead class="table-light"><tr><th>Name</th><th>Category</th><th>Unit</th><th>Description</th><th style="width:140px">Action</th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): ?>
      <tr>
        <td><?= e($p['product_name']) ?></td><td><?= e($p['category_name']) ?></td><td><?= e($p['unit']) ?></td><td><?= e($p['description']) ?></td>
        <td class="d-flex gap-1">
          <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/business/products.php?edit=<?= (int)$p['product_id'] ?>">Edit</a>
          <form method="post" onsubmit="return confirm('Delete this product?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$products): ?><tr><td colspan="5" class="text-muted">No products yet.</td></tr><?php endif; ?>
    </tbody></table></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
