<?php
// auth/login.php
// Security: password_verify, session_regenerate_id, status check (PENDING/BLOCKED cannot log in)
require_once __DIR__ . '/../includes/auth.php';

$u = current_user();
if ($u) { redirect(dashboard_path($u['role'])); }

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT user_id, name, password_hash, role, account_status FROM Users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        // same message for wrong email and wrong password (does not reveal which emails exist)
        $error = 'Invalid email or password.';
    } elseif ($user['account_status'] === 'PENDING') {
        $error = 'Your account is still waiting for admin approval.';
    } elseif ($user['account_status'] === 'BLOCKED') {
        $error = 'Your account is blocked or was rejected. Please contact the administrator.';
    } else {
        session_regenerate_id(true);          // prevents session fixation
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['role']    = $user['role'];
        flash('success', 'Welcome, ' . $user['name'] . '!');
        redirect(dashboard_path($user['role']));
    }
}

$pageTitle = 'Login';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center auth-wrap align-items-center">
 <div class="col-xl-9 col-lg-10">
  <div class="card auth-card overflow-hidden"><div class="row g-0">
    <div class="col-md-5 auth-side d-none d-md-flex flex-column justify-content-between">
      <div>
        <h3 class="mb-2">Welcome back</h3>
        <p style="color:#d1fae5">Sign in to manage food rescue, deliveries and distributions.</p>
      </div>
      <ul class="p-0 mb-0">
        <li><i class="bi bi-shield-check"></i> Safe, verified partners</li>
        <li><i class="bi bi-truck"></i> Real-time delivery tracking</li>
        <li><i class="bi bi-graph-up-arrow"></i> Clear reports and dashboards</li>
      </ul>
    </div>
    <div class="col-md-7"><div class="card-body p-4 p-lg-5">
      <h3 class="mb-1">Login</h3>
      <p class="text-muted mb-4">Enter your email and password.</p>
      <?php if ($error): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Email</label>
          <div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus></div></div>
        <div class="mb-4"><label class="form-label">Password</label>
          <div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" name="password" class="form-control" required></div></div>
        <button class="btn btn-success w-100 btn-lg">Login</button>
      </form>
      <p class="text-center text-muted mt-3 mb-3">New here? <a href="<?= BASE_URL ?>/auth/register.php" class="fw-semibold">Create an account</a></p>
      <details class="small text-muted">
        <summary>Demo accounts</summary>
        <div class="mt-2">Password for all: <code>Test@1234</code><br>
          admin@foodrescue.test &middot; bakery@foodrescue.test &middot; restaurant@foodrescue.test<br>
          org1@foodrescue.test &middot; org2@foodrescue.test &middot; vol1@foodrescue.test</div>
      </details>
    </div></div>
  </div></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
