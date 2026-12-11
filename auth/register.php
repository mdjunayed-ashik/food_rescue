<?php
// auth/register.php - register as BUSINESS, ORG or VOLUNTEER
// DBMS concepts: TRANSACTION (Users + profile row saved together or not at all),
// UNIQUE constraint on email, ENUM validation, one-to-one Users -> profile tables.
require_once __DIR__ . '/../includes/auth.php';

$u = current_user();
if ($u) { redirect(dashboard_path($u['role'])); }

$errors = [];
$fields = ['role','name','email','phone',
           'biz_name','biz_type','biz_address','biz_license',
           'org_name','org_type','org_reg','org_address','org_contact',
           'vol_address','vol_emergency'];
$v = array_fill_keys($fields, '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($fields as $f) { $v[$f] = trim($_POST[$f] ?? ''); }
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $phoneOk  = '/^[0-9+\-\s]{6,20}$/';

    // ---- server-side validation (never trust the browser) ----
    // ADMIN is NOT in this list: nobody can register as admin.
    if (!in_array($v['role'], ['BUSINESS','ORG','VOLUNTEER'], true)) $errors[] = 'Please choose a valid account type.';
    if ($v['name'] === '' || mb_strlen($v['name']) > 100)            $errors[] = 'Name is required (max 100 characters).';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 120) $errors[] = 'Enter a valid email.';
    if ($v['phone'] !== '' && !preg_match($phoneOk, $v['phone']))    $errors[] = 'Phone number is not valid.';
    if (strlen($password) < 8)                                       $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm)                                      $errors[] = 'Passwords do not match.';

    if ($v['role'] === 'BUSINESS') {
        if ($v['biz_name'] === '' || mb_strlen($v['biz_name']) > 150) $errors[] = 'Business name is required.';
        if (!in_array($v['biz_type'], ['RESTAURANT','BAKERY','SUPERSHOP','GROCERY','OTHER'], true)) $errors[] = 'Choose a business type.';
        if ($v['biz_address'] === '')                                 $errors[] = 'Business address is required.';
    } elseif ($v['role'] === 'ORG') {
        if ($v['org_name'] === '' || mb_strlen($v['org_name']) > 150) $errors[] = 'Organization name is required.';
        if (!in_array($v['org_type'], ['NGO','VOLUNTEER_ORG'], true)) $errors[] = 'Choose an organization type.';
        if ($v['org_address'] === '')                                 $errors[] = 'Organization address is required.';
        if (!preg_match($phoneOk, $v['org_contact']))                 $errors[] = 'A valid organization contact number is required.';
    } elseif ($v['role'] === 'VOLUNTEER') {
        if ($v['vol_emergency'] !== '' && !preg_match($phoneOk, $v['vol_emergency'])) $errors[] = 'Emergency contact is not valid.';
    }

    if (!$errors) {
        // BUSINESS and ORG wait for admin approval (PENDING); volunteers are ACTIVE at once.
        $status = ($v['role'] === 'VOLUNTEER') ? 'ACTIVE' : 'PENDING';
        $hash   = password_hash($password, PASSWORD_DEFAULT);   // never store plain text

        try {
            $pdo->beginTransaction();   // all inserts succeed together or none do

            $pdo->prepare('INSERT INTO Users (name, email, password_hash, phone, role, account_status) VALUES (?,?,?,?,?,?)')
                ->execute([$v['name'], $v['email'], $hash, $v['phone'] ?: null, $v['role'], $status]);
            $userId = (int)$pdo->lastInsertId();

            if ($v['role'] === 'BUSINESS') {
                $pdo->prepare('INSERT INTO Businesses (user_id, business_name, business_type, address, license_number) VALUES (?,?,?,?,?)')
                    ->execute([$userId, $v['biz_name'], $v['biz_type'], $v['biz_address'], $v['biz_license'] ?: null]);
            } elseif ($v['role'] === 'ORG') {
                $pdo->prepare('INSERT INTO Organizations (user_id, organization_name, organization_type, registration_number, address, contact_number) VALUES (?,?,?,?,?,?)')
                    ->execute([$userId, $v['org_name'], $v['org_type'], $v['org_reg'] ?: null, $v['org_address'], $v['org_contact']]);
            } else {
                $pdo->prepare('INSERT INTO Volunteers (user_id, address, emergency_contact) VALUES (?,?,?)')
                    ->execute([$userId, $v['vol_address'] ?: null, $v['vol_emergency'] ?: null]);
            }
            $pdo->commit();

            if ($status === 'PENDING') {
                flash('success', 'Registration received. Your account must be approved by the admin before you can log in.');
            } else {
                flash('success', 'Registration successful. You can log in now.');
            }
            redirect('/auth/login.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            // 23000 = integrity constraint violation (UNIQUE email)
            $errors[] = ($ex->getCode() === '23000') ? 'This email is already registered.' : 'Could not save your registration. Please try again.';
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
 <div class="col-lg-8">
  <div class="card auth-card"><div class="auth-head"><h4 class="mb-1">Create your account</h4><p class="mb-0">Join as a food business, an NGO or a volunteer.</p></div><div class="card-body p-4">
   <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>

   <form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="mb-3">
      <label class="form-label">I am registering as</label>
      <select name="role" id="role" class="form-select">
        <option value="">-- choose --</option>
        <?php foreach (['BUSINESS' => 'Food Business (restaurant, bakery, shop)', 'ORG' => 'NGO / Volunteer Organization', 'VOLUNTEER' => 'Volunteer'] as $k => $label): ?>
          <option value="<?= $k ?>" <?= $v['role'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="row">
      <div class="col-md-6 mb-3"><label class="form-label">Your name</label><input name="name" class="form-control" value="<?= e($v['name']) ?>"></div>
      <div class="col-md-6 mb-3"><label class="form-label">Phone (optional)</label><input name="phone" class="form-control" value="<?= e($v['phone']) ?>"></div>
      <div class="col-md-12 mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($v['email']) ?>"></div>
      <div class="col-md-6 mb-3"><label class="form-label">Password (min 8)</label><input type="password" name="password" class="form-control"></div>
      <div class="col-md-6 mb-3"><label class="form-label">Confirm password</label><input type="password" name="confirm" class="form-control"></div>
    </div>

    <!-- BUSINESS fields -->
    <div class="role-section border rounded p-3 mb-3" data-role="BUSINESS">
      <h6>Business details</h6>
      <div class="mb-2"><label class="form-label">Business name</label><input name="biz_name" class="form-control" value="<?= e($v['biz_name']) ?>"></div>
      <div class="mb-2"><label class="form-label">Type</label>
        <select name="biz_type" class="form-select">
          <?php foreach (['RESTAURANT','BAKERY','SUPERSHOP','GROCERY','OTHER'] as $t): ?>
            <option <?= $v['biz_type'] === $t ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Address</label><textarea name="biz_address" class="form-control" rows="2"><?= e($v['biz_address']) ?></textarea></div>
      <div class="mb-2"><label class="form-label">License number (optional)</label><input name="biz_license" class="form-control" value="<?= e($v['biz_license']) ?>"></div>
    </div>

    <!-- ORG fields -->
    <div class="role-section border rounded p-3 mb-3" data-role="ORG">
      <h6>Organization details</h6>
      <div class="mb-2"><label class="form-label">Organization name</label><input name="org_name" class="form-control" value="<?= e($v['org_name']) ?>"></div>
      <div class="mb-2"><label class="form-label">Type</label>
        <select name="org_type" class="form-select">
          <?php foreach (['NGO','VOLUNTEER_ORG'] as $t): ?>
            <option <?= $v['org_type'] === $t ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="mb-2"><label class="form-label">Registration number (optional)</label><input name="org_reg" class="form-control" value="<?= e($v['org_reg']) ?>"></div>
      <div class="mb-2"><label class="form-label">Address</label><textarea name="org_address" class="form-control" rows="2"><?= e($v['org_address']) ?></textarea></div>
      <div class="mb-2"><label class="form-label">Contact number</label><input name="org_contact" class="form-control" value="<?= e($v['org_contact']) ?>"></div>
    </div>

    <!-- VOLUNTEER fields -->
    <div class="role-section border rounded p-3 mb-3" data-role="VOLUNTEER">
      <h6>Volunteer details</h6>
      <div class="mb-2"><label class="form-label">Address (optional)</label><textarea name="vol_address" class="form-control" rows="2"><?= e($v['vol_address']) ?></textarea></div>
      <div class="mb-2"><label class="form-label">Emergency contact (optional)</label><input name="vol_emergency" class="form-control" value="<?= e($v['vol_emergency']) ?>"></div>
    </div>

    <button class="btn btn-success">Register</button>
    <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-link">Already have an account?</a>
   </form>
  </div></div>
 </div>
</div>
<script>
// Only a convenience: show the section for the chosen role. The server validates again.
function showRole() {
  var r = document.getElementById('role').value;
  document.querySelectorAll('.role-section').forEach(function (s) {
    s.style.display = (s.dataset.role === r) ? 'block' : 'none';
  });
}
document.getElementById('role').addEventListener('change', showRole);
showRole();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
