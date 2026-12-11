<?php
// includes/inventory.php - shared helpers for the BUSINESS pages (Phase 3 onwards)
//
// STOCK RULES USED IN THIS PROJECT (explained for the viva)
//  * Inventory_Batches.quantity = quantity RECEIVED (it never changes after creation).
//  * Every change is a row in Inventory_Transactions (the "ledger").
//  * batch available = received - WASTE - (RESERVATION - RELEASE) - RESCUE_that_was_not_reserved
//    A RESCUE row only turns an earlier RESERVATION into a completed donation, so
//    RESCUE does not change the available quantity (Phase 4 follows the same rule).
//  * Production stock = quantity_produced - sold (Sales_Records) - wasted (Waste_Records).
//    Inventory_Transactions.batch_id is NOT NULL in the schema, so movements of a
//    PRODUCTION record cannot be written to the ledger; they are derived from the tables above.

require_once __DIR__ . '/auth.php';

// Returns the business row of the logged-in BUSINESS user; stops if the business is not APPROVED.
function require_approved_business(): array {
    global $pdo;
    $user = require_role('BUSINESS');
    $stmt = $pdo->prepare('SELECT business_id, user_id, business_name, business_type, address, verification_status
                           FROM Businesses WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    $biz = $stmt->fetch();
    if (!$biz || $biz['verification_status'] !== 'APPROVED') {
        flash('danger', 'Your business is not approved yet.');
        redirect('/index.php');
    }
    return $biz;
}

// Food safety rule: a batch whose expiry date has passed becomes EXPIRED and can never be used again.
function mark_expired_batches(PDO $pdo): int {
    $stmt = $pdo->prepare("UPDATE Inventory_Batches SET batch_status = 'EXPIRED'
                           WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()
                             AND batch_status IN ('AVAILABLE','RESERVED')");
    $stmt->execute();
    return $stmt->rowCount();
}

// Stock of one batch, calculated from the ledger (Inventory_Transactions).
function batch_stock(PDO $pdo, int $batchId): array {
    $stmt = $pdo->prepare("SELECT b.quantity AS received,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'WASTE'       THEN t.quantity END), 0) AS wasted,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RESERVATION' THEN t.quantity END), 0) AS res,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RELEASE'     THEN t.quantity END), 0) AS rel,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'RESCUE'      THEN t.quantity END), 0) AS resc
        FROM Inventory_Batches b
        LEFT JOIN Inventory_Transactions t ON t.batch_id = b.batch_id
        WHERE b.batch_id = ?
        GROUP BY b.batch_id, b.quantity");
    $stmt->execute([$batchId]);
    $r = $stmt->fetch();
    if (!$r) { return ['received' => 0, 'wasted' => 0, 'reserved' => 0, 'rescued' => 0, 'available' => 0]; }
    $reservedNow = (float)$r['res'] - (float)$r['rel'] - (float)$r['resc'];   // reserved, not yet delivered
    return [
        'received'  => (float)$r['received'],
        'wasted'    => (float)$r['wasted'],
        'reserved'  => $reservedNow,
        'rescued'   => (float)$r['resc'],
        'available' => round((float)$r['received'] - (float)$r['wasted'] - $reservedNow - (float)$r['resc'], 2),
    ];
}

// Stock of one production record: produced - sold - wasted - reserved/donated through requests.
// (Reservations of production-based listings cannot go to Inventory_Transactions because that table
//  needs a batch_id, so they are derived from Food_Requests with status APPROVED or COMPLETED.)
function production_stock(PDO $pdo, int $productionId): array {
    $stmt = $pdo->prepare("SELECT pr.quantity_produced AS produced,
            (SELECT COALESCE(SUM(s.quantity_sold), 0)    FROM Sales_Records s  WHERE s.production_id = pr.production_id) AS sold,
            (SELECT COALESCE(SUM(w.wasted_quantity), 0)  FROM Waste_Records w  WHERE w.production_id = pr.production_id) AS wasted,
            (SELECT COALESCE(SUM(fr.requested_quantity), 0) FROM Food_Requests fr
               JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
              WHERE fl.production_id = pr.production_id AND fr.request_status IN ('APPROVED','COMPLETED')) AS reserved
        FROM Production_Records pr WHERE pr.production_id = ?");
    $stmt->execute([$productionId]);
    $r = $stmt->fetch();
    if (!$r) { return ['produced' => 0, 'sold' => 0, 'wasted' => 0, 'reserved' => 0, 'available' => 0]; }
    return [
        'produced'  => (float)$r['produced'],
        'sold'      => (float)$r['sold'],
        'wasted'    => (float)$r['wasted'],
        'reserved'  => (float)$r['reserved'],
        'available' => round((float)$r['produced'] - (float)$r['sold'] - (float)$r['wasted'] - (float)$r['reserved'], 2),
    ];
}

// Batches of this business that still have stock (used by the Waste form).
function batches_with_stock(PDO $pdo, int $businessId): array {
    $stmt = $pdo->prepare("SELECT * FROM (
            SELECT ib.batch_id, ib.batch_number, ib.batch_status, ib.expiry_date, p.product_name, p.unit,
                   ib.quantity
                   - COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'WASTE'), 0)
                   - COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'RESERVATION'), 0)
                   + COALESCE((SELECT SUM(t.quantity) FROM Inventory_Transactions t WHERE t.batch_id = ib.batch_id AND t.transaction_type = 'RELEASE'), 0)
                   AS available
            FROM Inventory_Batches ib JOIN Food_Products p ON p.product_id = ib.product_id
            WHERE p.business_id = ?) x
        WHERE available > 0 ORDER BY expiry_date");
    $stmt->execute([$businessId]);
    return $stmt->fetchAll();
}

// Productions of this business that still have stock. $onlyUnexpired = true hides ones past safe_until.
function productions_with_stock(PDO $pdo, int $businessId, bool $onlyUnexpired): array {
    $stmt = $pdo->prepare("SELECT * FROM (
            SELECT pr.production_id, pr.production_date, pr.safe_until, p.product_name, p.unit,
                   pr.quantity_produced
                   - COALESCE((SELECT SUM(s.quantity_sold)   FROM Sales_Records s WHERE s.production_id = pr.production_id), 0)
                   - COALESCE((SELECT SUM(w.wasted_quantity) FROM Waste_Records w WHERE w.production_id = pr.production_id), 0)
                   - COALESCE((SELECT SUM(fr.requested_quantity) FROM Food_Requests fr JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
                               WHERE fl.production_id = pr.production_id AND fr.request_status IN ('APPROVED','COMPLETED')), 0)
                   AS available
            FROM Production_Records pr JOIN Food_Products p ON p.product_id = pr.product_id
            WHERE p.business_id = ?) x
        WHERE available > 0 ORDER BY production_date DESC");
    $stmt->execute([$businessId]);
    $rows = $stmt->fetchAll();
    if ($onlyUnexpired) {
        $now = time();
        $rows = array_values(array_filter($rows, function ($r) use ($now) {
            return $r['safe_until'] === null || strtotime($r['safe_until']) > $now;
        }));
    }
    return $rows;
}

// The "batches expiring within 3 days" query from the brief, limited to ONE business.
function near_expiry_batches(PDO $pdo, int $businessId): array {
    $stmt = $pdo->prepare("SELECT b.batch_id, p.product_name, p.unit, b.batch_number, b.quantity, b.expiry_date,
                                  DATEDIFF(b.expiry_date, CURDATE()) AS days_left
                           FROM Inventory_Batches b JOIN Food_Products p ON p.product_id = b.product_id
                           WHERE p.business_id = ?
                             AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                             AND b.batch_status = 'AVAILABLE'
                           ORDER BY b.expiry_date");
    $stmt->execute([$businessId]);
    return $stmt->fetchAll();
}

// ---------- small validation helpers ----------
function parse_date(string $s): ?string {
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}
// accepts the value of <input type="datetime-local"> ("2026-11-16T14:30")
function parse_datetime(string $s): ?string {
    $s = str_replace('T', ' ', trim($s));
    foreach (['Y-m-d H:i', 'Y-m-d H:i:s'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $s);
        if ($d && $d->format($fmt) === $s) { return $d->format('Y-m-d H:i:s'); }
    }
    return null;
}
function parse_decimal(string $s, bool $allowZero = false): ?float {
    if ($s === '' || !is_numeric($s)) { return null; }
    $n = (float)$s;
    if ($n < 0 || (!$allowZero && $n == 0) || $n > 99999999.99) { return null; }
    return round($n, 2);
}

function status_badge(string $status): string {
    $map = ['AVAILABLE' => 'success', 'RESERVED' => 'warning text-dark', 'EXPIRED' => 'danger', 'DEPLETED' => 'secondary'];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . e($status) . '</span>';
}
