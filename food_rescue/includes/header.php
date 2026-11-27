<?php
// includes/header.php - green top bar, role menu (second bar), flash messages.
// Set $pageTitle (and $useCharts = true on pages with charts) before including this file.
require_once __DIR__ . '/chat.php';
$navUser = current_user();

// [path, label, Bootstrap-Icons name]
$navLinks = [
    'ADMIN' => [
        ['/admin/dashboard.php', 'Dashboard', 'speedometer2'], ['/admin/verify.php', 'Verify', 'patch-check'],
        ['/admin/users.php', 'Users', 'people'], ['/admin/monitor.php', 'Monitor', 'activity'],
        ['/admin/complaints.php', 'Complaints', 'chat-left-text'],
    ],
    'BUSINESS' => [
        ['/business/dashboard.php', 'Dashboard', 'speedometer2'], ['/business/products.php', 'Products', 'box-seam'],
        ['/business/batches.php', 'Batches', 'boxes'], ['/business/production.php', 'Production', 'fire'],
        ['/business/sales.php', 'Sales', 'cash-coin'], ['/business/waste.php', 'Waste', 'trash3'],
        ['/business/listings.php', 'Listings', 'megaphone'], ['/business/requests.php', 'Requests', 'inbox'],
        ['/business/reports.php', 'Reports', 'file-earmark-bar-graph'],
    ],
    'ORG' => [
        ['/org/dashboard.php', 'Dashboard', 'speedometer2'], ['/org/browse.php', 'Browse Food', 'basket'],
        ['/org/requests.php', 'My Requests', 'inbox'], ['/org/volunteers.php', 'Volunteers', 'people'],
        ['/org/beneficiaries.php', 'Beneficiaries', 'person-hearts'], ['/org/distribution.php', 'Distribution', 'box2-heart'],
        ['/org/reports.php', 'Reports', 'file-earmark-bar-graph'],
    ],
    'VOLUNTEER' => [
        ['/volunteer/dashboard.php', 'Dashboard', 'speedometer2'], ['/volunteer/tasks.php', 'My Tasks', 'list-check'],
    ],
];

$unread = 0;
if ($navUser) {
    $stN = $pdo->prepare('SELECT COUNT(*) FROM Notifications WHERE user_id = ? AND is_read = 0');
    $stN->execute([$navUser['user_id']]);
    $unread = (int)$stN->fetchColumn();
    $msgUnread = chat_unread_total($pdo, (int)$navUser['user_id']);   // unread chat messages
}
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$flashIcons = ['success' => 'check-circle-fill', 'danger' => 'exclamation-triangle-fill', 'warning' => 'exclamation-circle-fill', 'info' => 'info-circle-fill'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script>
    // choose light/dark BEFORE the page is drawn: saved choice, otherwise the computer's setting
    (function () {
      var t = null; try { t = localStorage.getItem('fr-theme'); } catch (e) {}
      if (t !== 'dark' && t !== 'light') { t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light'; }
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>
  <title><?= e($pageTitle ?? 'Food Rescue') ?> | Food Rescue</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
<?php if (!empty($useCharts)): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script>
    window.frChartTheme = function (refresh) {
      var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
      Chart.defaults.color = dark ? '#cbd5e1' : '#475569';
      Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.10)' : 'rgba(0,0,0,.08)';
      Chart.defaults.elements.arc.borderColor = dark ? '#12201b' : '#ffffff';
      if (refresh) { Object.values(Chart.instances).forEach(function (c) { c.update(); }); }
    };
    Chart.defaults.font.family = "Inter, system-ui, sans-serif";
    window.frChartTheme(false);
  </script>
<?php endif; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar app-navbar navbar-dark">
  <div class="container">
    <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">
      <span class="brand-mark"><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M12 2C7 6 4 10 4 14a8 8 0 0 0 16 0c0-4-3-8-8-12z"/><path d="M12 21V11" stroke="#064e3b" stroke-width="1.6" fill="none" stroke-linecap="round"/></svg></span>
      <div>Food<span>Rescue</span></div>
    </a>
    <div class="ms-auto d-flex align-items-center gap-1">
      <button type="button" id="themeToggle" class="top-icon" title="Switch light / dark mode" aria-label="Switch light or dark mode">
        <i class="bi bi-moon-stars-fill theme-icon-light"></i><i class="bi bi-sun-fill theme-icon-dark"></i>
      </button>
      <?php if ($navUser): ?>
        <a class="top-icon" href="<?= BASE_URL ?>/chat.php" title="Messages">
          <i class="bi bi-chat-dots"></i><span class="badge-dot" id="msgBadge" style="<?= $msgUnread > 0 ? '' : 'display:none' ?>"><?= $msgUnread > 99 ? '99+' : (int)$msgUnread ?></span>
        </a>
        <a class="top-icon" href="<?= BASE_URL ?>/notifications.php" title="Notifications">
          <i class="bi bi-bell"></i><?php if ($unread > 0): ?><span class="badge-dot"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
        </a>
        <?php if ($navUser['role'] !== 'ADMIN'): ?>
          <a class="top-icon" href="<?= BASE_URL ?>/complaints.php" title="Complaints"><i class="bi bi-chat-left-text"></i></a>
        <?php endif; ?>
        <div class="dropdown ms-1">
          <button class="user-chip dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="avatar"><?= e(mb_strtoupper(mb_substr($navUser['name'], 0, 1))) ?></span>
            <span class="uname"><?= e($navUser['name']) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li class="px-3 py-2"><div class="fw-semibold"><?= e($navUser['name']) ?></div><div class="small text-muted"><?= e($navUser['role']) ?> &middot; <?= e($navUser['email']) ?></div></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= BASE_URL . e(dashboard_path($navUser['role'])) ?>"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/chat.php"><i class="bi bi-chat-dots me-2"></i>Messages</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/notifications.php"><i class="bi bi-bell me-2"></i>Notifications</a></li>
            <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
          </ul>
        </div>
      <?php else: ?>
        <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>/auth/login.php">Login</a>
        <a class="btn btn-sm btn-light" href="<?= BASE_URL ?>/auth/register.php">Register</a>
      <?php endif; ?>
    </div>
  </div>
</nav>
<?php if ($navUser && !empty($navLinks[$navUser['role']])): ?>
<div class="subnav no-print"><div class="container"><nav class="subnav-scroll">
  <?php foreach ($navLinks[$navUser['role']] as $l): ?>
    <a href="<?= BASE_URL . e($l[0]) ?>" class="<?= $currentPath === BASE_URL . $l[0] ? 'active' : '' ?>"><i class="bi bi-<?= e($l[2]) ?>"></i><?= e($l[1]) ?></a>
  <?php endforeach; ?>
</nav></div></div>
<?php endif; ?>
<main class="container page-main py-4 flex-grow-1">
<?php foreach (get_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show d-flex align-items-start gap-2" role="alert">
    <i class="bi bi-<?= e($flashIcons[$f['type']] ?? 'info-circle-fill') ?> mt-1"></i>
    <div><?= e($f['msg']) ?></div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endforeach; ?>
