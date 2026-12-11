<?php
// database/run_acceptance_tests.php
// Checks the DATABASE-LEVEL rules of the brief (Section 10): CHECK, UNIQUE and FOREIGN KEY constraints.
// It creates its own temporary data inside ONE transaction and ROLLS BACK at the end,
// so your real data is never changed. Open it in the browser (localhost only).
// DBMS concept: constraints protect data integrity even if the PHP code has a bug.

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Local access only.');
}
require __DIR__ . '/../config/db.php';

$results = [];
function check(string $name, bool $ok, string $note = ''): void {
    global $results;
    $results[] = [$name, $ok, $note];
}
// the database MUST refuse this statement
function must_reject(PDO $pdo, string $name, string $sql, array $params = []): void {
    try {
        $pdo->prepare($sql)->execute($params);
        check($name, false, 'the database ACCEPTED bad data');
    } catch (PDOException $e) {
        check($name, true, 'rejected by the database');
    }
}
// the database MUST accept this statement (proves the test data itself is valid)
function must_accept(PDO $pdo, string $name, string $sql, array $params = []): int {
    try {
        $pdo->prepare($sql)->execute($params);
        check($name, true, 'accepted');
        return (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        check($name, false, 'rejected: ' . $e->getMessage());
        return 0;
    }
}

$pdo->beginTransaction();
try {
    $tag = substr(md5(uniqid('', true)), 0, 8);

    // ---------- temporary fixture ----------
    $u = function (string $role, string $suffix) use ($pdo, $tag): int {
        $pdo->prepare("INSERT INTO Users (name, email, password_hash, role, account_status) VALUES ('T', ?, 'x', ?, 'ACTIVE')")
            ->execute(["t{$suffix}_$tag@t.test", $role]);
        return (int)$pdo->lastInsertId();
    };
    $bu = $u('BUSINESS', 'b'); $ou = $u('ORG', 'o'); $vu = $u('VOLUNTEER', 'v');
    $ins = function (string $sql, array $p = []) use ($pdo): int { $pdo->prepare($sql)->execute($p); return (int)$pdo->lastInsertId(); };

    $biz  = $ins("INSERT INTO Businesses (user_id, business_name, business_type, address, verification_status) VALUES (?, 'T Biz', 'BAKERY', 'addr', 'APPROVED')", [$bu]);
    $org  = $ins("INSERT INTO Organizations (user_id, organization_name, organization_type, address, contact_number, verification_status) VALUES (?, 'T Org', 'NGO', 'addr', '017', 'APPROVED')", [$ou]);
    $vol  = $ins('INSERT INTO Volunteers (user_id) VALUES (?)', [$vu]);
    $cat  = $ins('INSERT INTO Food_Categories (category_name) VALUES (?)', ["T-$tag"]);
    $prod = $ins("INSERT INTO Food_Products (business_id, category_id, product_name, unit) VALUES (?, ?, 'T Bread', 'loaf')", [$biz, $cat]);
    $batch = $ins("INSERT INTO Inventory_Batches (product_id, batch_number, quantity, selling_price, expiry_date) VALUES (?, 'B1', 10, 40, DATE_ADD(CURDATE(), INTERVAL 5 DAY))", [$prod]);
    $pr    = $ins("INSERT INTO Production_Records (product_id, production_date, quantity_produced, safe_until) VALUES (?, NOW(), 10, DATE_ADD(NOW(), INTERVAL 5 HOUR))", [$prod]);

    // ---------- inventory ----------
    must_reject($pdo, 'Same batch number twice for one product (UNIQUE)',
        "INSERT INTO Inventory_Batches (product_id, batch_number, quantity, selling_price) VALUES (?, 'B1', 5, 10)", [$prod]);
    must_reject($pdo, 'Negative batch quantity (CHECK)',
        "INSERT INTO Inventory_Batches (product_id, batch_number, quantity, selling_price) VALUES (?, 'B2', -1, 10)", [$prod]);

    // ---------- listings (Section 10 tests) ----------
    $listSql = "INSERT INTO Food_Listings (business_id, product_id, batch_id, production_id, listing_type, quantity, original_price, discounted_price, safe_until)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))";
    $listing = must_accept($pdo, 'Valid DONATION listing (price 0) is accepted', $listSql, [$biz, $prod, $batch, null, 'DONATION', 5, 40, 0]);
    must_accept($pdo, 'Valid DISCOUNTED_SALE (0 < 20 < 40) is accepted', $listSql, [$biz, $prod, $batch, null, 'DISCOUNTED_SALE', 5, 40, 20]);
    must_reject($pdo, '[S10] DONATION with price above 0',               $listSql, [$biz, $prod, $batch, null, 'DONATION', 5, 40, 10]);
    must_reject($pdo, '[S10] DISCOUNTED_SALE price equal to original',   $listSql, [$biz, $prod, $batch, null, 'DISCOUNTED_SALE', 5, 40, 40]);
    must_reject($pdo, '[S10] DISCOUNTED_SALE price above original',      $listSql, [$biz, $prod, $batch, null, 'DISCOUNTED_SALE', 5, 40, 50]);
    must_reject($pdo, 'DISCOUNTED_SALE with price 0',                    $listSql, [$biz, $prod, $batch, null, 'DISCOUNTED_SALE', 5, 40, 0]);
    must_reject($pdo, 'Listing with BOTH batch and production source',   $listSql, [$biz, $prod, $batch, $pr, 'DONATION', 5, 40, 0]);
    must_reject($pdo, 'Listing with NO source',                          $listSql, [$biz, $prod, null, null, 'DONATION', 5, 40, 0]);
    must_reject($pdo, 'Listing quantity 0',                              $listSql, [$biz, $prod, $batch, null, 'DONATION', 0, 40, 0]);

    // ---------- waste ----------
    $wasteSql = 'INSERT INTO Waste_Records (batch_id, production_id, wasted_quantity, waste_reason, waste_date) VALUES (?, ?, ?, ?, NOW())';
    must_accept($pdo, 'Valid waste from a batch is accepted', $wasteSql, [$batch, null, 1, 'EXPIRED']);
    must_reject($pdo, 'Waste with BOTH batch and production', $wasteSql, [$batch, $pr, 1, 'EXPIRED']);
    must_reject($pdo, 'Waste with NO source',                 $wasteSql, [null, null, 1, 'EXPIRED']);
    must_reject($pdo, 'Waste quantity 0',                     $wasteSql, [$batch, null, 0, 'EXPIRED']);

    // ---------- requests and payments ----------
    must_reject($pdo, 'Request for a listing that does not exist (FOREIGN KEY)',
        'INSERT INTO Food_Requests (listing_id, organization_id, requested_quantity) VALUES (999999999, ?, 1)', [$org]);
    must_reject($pdo, 'Request quantity 0 (CHECK)',
        'INSERT INTO Food_Requests (listing_id, organization_id, requested_quantity) VALUES (?, ?, 0)', [$listing, $org]);
    $req = must_accept($pdo, 'Valid request is accepted',
        'INSERT INTO Food_Requests (listing_id, organization_id, requested_quantity) VALUES (?, ?, 2)', [$listing, $org]);
    must_accept($pdo, 'First Transactions row for a request is accepted',
        "INSERT INTO Transactions (request_id, amount, payment_status) VALUES (?, 80, 'PENDING')", [$req]);
    must_reject($pdo, 'Second Transactions row for the SAME request (UNIQUE)',
        "INSERT INTO Transactions (request_id, amount, payment_status) VALUES (?, 80, 'PENDING')", [$req]);

    // ---------- beneficiaries, delivery, distribution ----------
    must_reject($pdo, 'Beneficiary with family size 0 (CHECK)',
        "INSERT INTO Beneficiaries (organization_id, name, address, family_size) VALUES (?, 'X', 'a', 0)", [$org]);
    $ben = must_accept($pdo, 'Valid beneficiary is accepted',
        "INSERT INTO Beneficiaries (organization_id, name, address, family_size) VALUES (?, 'X', 'a', 3)", [$org]);
    must_reject($pdo, 'Delivery quantity 0 (CHECK)',
        "INSERT INTO Deliveries (request_id, volunteer_id, delivery_quantity, pickup_location, delivery_location) VALUES (?, ?, 0, 'a', 'b')", [$req, $vol]);
    $del = must_accept($pdo, 'Valid delivery is accepted',
        "INSERT INTO Deliveries (request_id, volunteer_id, delivery_quantity, pickup_location, delivery_location, delivery_status) VALUES (?, ?, 2, 'a', 'b', 'DELIVERED')", [$req, $vol]);
    must_reject($pdo, 'Distribution with negative total_people (CHECK)',
        'INSERT INTO Distribution_Records (organization_id, delivery_id, distribution_date, distribution_location, total_people) VALUES (?, ?, NOW(), \'x\', -1)', [$org, $del]);
    $dist = must_accept($pdo, 'Valid distribution record is accepted',
        'INSERT INTO Distribution_Records (organization_id, delivery_id, distribution_date, distribution_location, total_people) VALUES (?, ?, NOW(), \'x\', 3)', [$org, $del]);
    must_reject($pdo, 'Distribution item quantity 0 (CHECK)',
        'INSERT INTO Distribution_Items (distribution_id, product_id, quantity_distributed) VALUES (?, ?, 0)', [$dist, $prod]);
    $item = must_accept($pdo, 'Valid distribution item is accepted',
        'INSERT INTO Distribution_Items (distribution_id, product_id, quantity_distributed) VALUES (?, ?, 2)', [$dist, $prod]);
    must_reject($pdo, 'Allocation quantity 0 (CHECK)',
        'INSERT INTO Beneficiary_Allocations (distribution_item_id, beneficiary_id, quantity_received) VALUES (?, ?, 0)', [$item, $ben]);
    must_accept($pdo, 'Valid allocation is accepted',
        'INSERT INTO Beneficiary_Allocations (distribution_item_id, beneficiary_id, quantity_received) VALUES (?, ?, 2)', [$item, $ben]);

    // ---------- verification documents ----------
    must_reject($pdo, 'Verification document for BOTH an organization and a business (CHECK)',
        "INSERT INTO Organization_Verifications (organization_id, business_id, document_type, document_path) VALUES (?, ?, 'x', 'y')", [$org, $biz]);
} catch (Throwable $t) {
    check('Test setup', false, $t->getMessage());
}
$pdo->rollBack();       // nothing is kept: all temporary rows disappear

$pass = count(array_filter($results, function ($r) { return $r[1]; }));
$total = count($results);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Acceptance tests</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="container py-4">
<h3>Database acceptance tests</h3>
<div class="alert alert-<?= $pass === $total ? 'success' : 'danger' ?>"><strong><?= $pass ?> of <?= $total ?> checks passed.</strong>
  <?= $pass === $total ? 'All database rules work.' : 'Some rules failed. Read the red rows.' ?></div>
<table class="table table-sm table-bordered">
  <thead class="table-light"><tr><th>Check</th><th>Result</th><th>Note</th></tr></thead><tbody>
  <?php foreach ($results as $r): ?>
    <tr class="<?= $r[1] ? '' : 'table-danger' ?>"><td><?= htmlspecialchars($r[0]) ?></td><td><?= $r[1] ? '✅ PASS' : '❌ FAIL' ?></td><td><?= htmlspecialchars($r[2]) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
<p class="text-muted small">The checks marked [S10] are the database part of the Section 10 acceptance tests. Everything was rolled back, so no data was changed.</p>
</body></html>
