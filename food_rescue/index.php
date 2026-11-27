<?php
// index.php - public home page (only public totals, no private data)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stats.php';
$user = current_user();

$bizCount   = db_value($pdo, "SELECT COUNT(*) FROM Businesses WHERE verification_status = 'APPROVED'");
$orgCount   = db_value($pdo, "SELECT COUNT(*) FROM Organizations WHERE verification_status = 'APPROVED'");
$rescuedQty = db_value($pdo, "SELECT COALESCE(SUM(requested_quantity), 0) FROM Food_Requests WHERE request_status = 'COMPLETED'");
$served     = db_value($pdo, 'SELECT COUNT(DISTINCT beneficiary_id) FROM Beneficiary_Allocations');

$pageTitle = 'Home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero-home mb-4">
  <div class="row align-items-center g-4 position-relative" style="z-index:1">
    <div class="col-lg-7">
      <span class="eyebrow"><i class="bi bi-recycle"></i> Zero food waste platform</span>
      <h1 class="mb-3">Rescue surplus food.<br>Feed people in need.</h1>
      <p class="lead mb-4">Restaurants, bakeries and shops list food they cannot sell. Verified NGOs collect it and volunteers deliver it, so good food reaches families instead of the bin.</p>
      <?php if ($user): ?>
        <a class="btn btn-light btn-lg" href="<?= BASE_URL . e(dashboard_path($user['role'])) ?>"><i class="bi bi-speedometer2 me-1"></i> Go to my dashboard</a>
      <?php else: ?>
        <a class="btn btn-light btn-lg me-2 mb-2" href="<?= BASE_URL ?>/auth/register.php"><i class="bi bi-person-plus me-1"></i> Join now</a>
        <a class="btn btn-outline-light btn-lg mb-2" href="<?= BASE_URL ?>/auth/login.php">Login</a>
      <?php endif; ?>
    </div>
    <div class="col-lg-5">
      <div class="glass">
        <div class="impact"><i class="bi bi-shop"></i><div><b><?= (int)$bizCount ?></b><small>Partner businesses</small></div></div>
        <div class="impact"><i class="bi bi-building"></i><div><b><?= (int)$orgCount ?></b><small>Verified organizations</small></div></div>
        <div class="impact"><i class="bi bi-basket2"></i><div><b><?= e(num($rescuedQty)) ?></b><small>Food rescued (completed quantity)</small></div></div>
        <div class="impact"><i class="bi bi-person-hearts"></i><div><b><?= (int)$served ?></b><small>People helped</small></div></div>
      </div>
    </div>
  </div>
</section>

<div class="section-title"><h3>How it works</h3><p>Four simple steps from surplus to a family's table</p></div>
<div class="row g-3">
  <div class="col-md-6 col-lg-3"><div class="card h-100"><div class="card-body">
    <div class="step-circle"><i class="bi bi-megaphone"></i></div><div class="step-no">Step 1</div><h6>Business lists food</h6>
    <p class="small text-muted mb-0">Safe surplus food is listed as a free donation or at a discount, always with a safe-until time.</p></div></div></div>
  <div class="col-md-6 col-lg-3"><div class="card h-100"><div class="card-body">
    <div class="step-circle"><i class="bi bi-inbox"></i></div><div class="step-no">Step 2</div><h6>Organization requests</h6>
    <p class="small text-muted mb-0">A verified NGO sends a request. The business approves it and the stock is reserved. Only the NGO pays for discounted food.</p></div></div></div>
  <div class="col-md-6 col-lg-3"><div class="card h-100"><div class="card-body">
    <div class="step-circle"><i class="bi bi-truck"></i></div><div class="step-no">Step 3</div><h6>Volunteer delivers</h6>
    <p class="small text-muted mb-0">A volunteer picks the food up and delivers it before it becomes unsafe.</p></div></div></div>
  <div class="col-md-6 col-lg-3"><div class="card h-100"><div class="card-body">
    <div class="step-circle"><i class="bi bi-box2-heart"></i></div><div class="step-no">Step 4</div><h6>Families receive it</h6>
    <p class="small text-muted mb-0">The organization records who received how much, so every rescue is tracked from start to finish.</p></div></div></div>
</div>

<div class="section-title"><h3>Built for everyone involved</h3><p>Pick your role and start helping</p></div>
<div class="row g-3">
  <div class="col-md-4"><div class="card h-100 role-card"><div class="card-body p-4">
    <div class="step-circle"><i class="bi bi-shop"></i></div><h5>Food businesses</h5>
    <ul><li>Track batches, expiry and waste</li><li>Turn near-expiry stock into donations or discounts</li><li>See reports on food saved</li></ul>
    <?php if (!$user): ?><a class="btn btn-outline-success btn-sm" href="<?= BASE_URL ?>/auth/register.php">Register a business</a><?php endif; ?></div></div></div>
  <div class="col-md-4"><div class="card h-100 role-card"><div class="card-body p-4">
    <div class="step-circle"><i class="bi bi-building"></i></div><h5>NGOs &amp; organizations</h5>
    <ul><li>Browse free and discounted food</li><li>Manage volunteers and beneficiaries</li><li>Record every distribution</li></ul>
    <?php if (!$user): ?><a class="btn btn-outline-success btn-sm" href="<?= BASE_URL ?>/auth/register.php">Register an organization</a><?php endif; ?></div></div></div>
  <div class="col-md-4"><div class="card h-100 role-card"><div class="card-body p-4">
    <div class="step-circle"><i class="bi bi-bicycle"></i></div><h5>Volunteers</h5>
    <ul><li>Set your availability</li><li>Get delivery tasks from your organization</li><li>Mark pickup and delivery in one tap</li></ul>
    <?php if (!$user): ?><a class="btn btn-outline-success btn-sm" href="<?= BASE_URL ?>/auth/register.php">Become a volunteer</a><?php endif; ?></div></div></div>
</div>

<div class="section-title"><h3>Why you can trust it</h3><p>Safety and transparency are built into the database</p></div>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="d-flex gap-3"><div class="step-circle flex-shrink-0"><i class="bi bi-shield-check"></i></div>
    <div><h6 class="mb-1">Food safety first</h6><p class="small text-muted mb-0">Nothing can be listed, approved, picked up or distributed after its safe-until time.</p></div></div></div>
  <div class="col-md-4"><div class="d-flex gap-3"><div class="step-circle flex-shrink-0"><i class="bi bi-diagram-3"></i></div>
    <div><h6 class="mb-1">Full traceability</h6><p class="small text-muted mb-0">Every stock movement and listing status change is recorded in the database.</p></div></div></div>
  <div class="col-md-4"><div class="d-flex gap-3"><div class="step-circle flex-shrink-0"><i class="bi bi-patch-check"></i></div>
    <div><h6 class="mb-1">Verified partners</h6><p class="small text-muted mb-0">Only businesses and organizations approved by an admin can take part.</p></div></div></div>
</div>

<?php if (!$user): ?>
<div class="cta-band text-center mb-2">
  <h3 class="mb-2">Ready to reduce food waste?</h3>
  <p class="mb-3" style="color:#d1fae5">Create a free account in a minute.</p>
  <a class="btn btn-light btn-lg" href="<?= BASE_URL ?>/auth/register.php">Get started</a>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
