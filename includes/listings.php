<?php
// includes/listings.php - shared logic for listings, requests, reservations (Phase 4)
//
// RESERVATION IDEA (viva): when a business approves a request the stock is RESERVED:
//   batch source      -> a RESERVATION row is written to Inventory_Transactions
//   production source -> derived from Food_Requests (APPROVED/COMPLETED), see production_stock()
// Cancelling / failed payment / expiry writes a RELEASE row, so stock comes back.
require_once __DIR__ . '/inventory.php';

function notify(PDO $pdo, int $userId, string $message, string $type): void {
    $pdo->prepare('INSERT INTO Notifications (user_id, message, notification_type) VALUES (?,?,?)')
        ->execute([$userId, $message, $type]);
}

function log_listing_status(PDO $pdo, int $listingId, ?string $old, string $new, int $userId): void {
    $pdo->prepare('INSERT INTO Listing_Status_History (listing_id, old_status, new_status, changed_by) VALUES (?,?,?,?)')
        ->execute([$listingId, $old, $new, $userId]);
}

// discount percentage = (original - discounted) / original x 100
function discount_percent(float $original, float $discounted): int {
    return $original > 0 ? (int)round(($original - $discounted) / $original * 100) : 0;
}

// quantity of a listing already taken by APPROVED / COMPLETED requests
function listing_reserved_qty(PDO $pdo, int $listingId): float {
    $st = $pdo->prepare("SELECT COALESCE(SUM(requested_quantity), 0) FROM Food_Requests
                         WHERE listing_id = ? AND request_status IN ('APPROVED','COMPLETED')");
    $st->execute([$listingId]);
    return (float)$st->fetchColumn();
}

// quantity still offered (not yet reserved) by AVAILABLE listings of one source
function open_listed_qty(PDO $pdo, ?int $batchId, ?int $productionId): float {
    $base = "SELECT COALESCE(SUM(fl.quantity - COALESCE((SELECT SUM(fr.requested_quantity) FROM Food_Requests fr
                    WHERE fr.listing_id = fl.listing_id AND fr.request_status IN ('APPROVED','COMPLETED')), 0)), 0)
             FROM Food_Listings fl WHERE fl.listing_status = 'AVAILABLE' AND ";
    if ($batchId !== null) { $st = $pdo->prepare($base . 'fl.batch_id = ?');      $st->execute([$batchId]); }
    else                   { $st = $pdo->prepare($base . 'fl.production_id = ?'); $st->execute([$productionId]); }
    return (float)$st->fetchColumn();
}

// how much of a source can still be put into NEW listings
function listable_batch(PDO $pdo, int $batchId): float {
    $s = batch_stock($pdo, $batchId);
    return round($s['available'] - open_listed_qty($pdo, $batchId, null), 2);
}
function listable_production(PDO $pdo, int $productionId): float {
    $s = production_stock($pdo, $productionId);
    return round($s['available'] - open_listed_qty($pdo, null, $productionId), 2);
}

// When a request is cancelled / expires, its unfinished deliveries stop too and the volunteer becomes free.
// (ASSIGNED / PENDING -> CANCELLED, PICKED_UP -> FAILED). Must be called inside a transaction.
function cancel_active_deliveries(PDO $pdo, int $requestId): void {
    $st = $pdo->prepare("SELECT delivery_id, volunteer_id, delivery_status FROM Deliveries
                         WHERE request_id = ? AND delivery_status IN ('PENDING','ASSIGNED','PICKED_UP') FOR UPDATE");
    $st->execute([$requestId]);
    foreach ($st->fetchAll() as $d) {
        $new = ($d['delivery_status'] === 'PICKED_UP') ? 'FAILED' : 'CANCELLED';
        $pdo->prepare('UPDATE Deliveries SET delivery_status = ? WHERE delivery_id = ?')->execute([$new, (int)$d['delivery_id']]);
        $pdo->prepare("UPDATE Volunteers SET availability = 'AVAILABLE' WHERE volunteer_id = ? AND availability = 'BUSY'")->execute([(int)$d['volunteer_id']]);
    }
}

// Free the stock of an APPROVED request. MUST be called inside a transaction
// (the caller already locked the listing row).
function release_approved_request(PDO $pdo, int $requestId, int $listingId, float $qty, ?int $batchId, int $actorUserId, string $newStatus = 'CANCELLED'): void {
    $pdo->prepare('UPDATE Food_Requests SET request_status = ? WHERE request_id = ?')->execute([$newStatus, $requestId]);
    cancel_active_deliveries($pdo, $requestId);
    if ($batchId !== null) {
        $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES (?, 'RELEASE', ?, ?)")
            ->execute([$batchId, $qty, $requestId]);
    }
    // a fully reserved listing becomes AVAILABLE again (only if it is still safe)
    $st = $pdo->prepare('SELECT listing_status, safe_until FROM Food_Listings WHERE listing_id = ?');
    $st->execute([$listingId]);
    $l = $st->fetch();
    if ($l && $l['listing_status'] === 'RESERVED' && strtotime($l['safe_until']) > time()) {
        $pdo->prepare("UPDATE Food_Listings SET listing_status = 'AVAILABLE' WHERE listing_id = ?")->execute([$listingId]);
        log_listing_status($pdo, $listingId, 'RESERVED', 'AVAILABLE', $actorUserId);
    }
}

// Food safety: listings past safe_until become EXPIRED; their open requests are cancelled,
// reserved stock is released and paid money is marked REFUNDED. Returns number of listings expired.
function expire_listings(PDO $pdo): int {
    $due = $pdo->query("SELECT fl.listing_id, fl.batch_id, b.user_id AS business_user_id
                        FROM Food_Listings fl JOIN Businesses b ON b.business_id = fl.business_id
                        WHERE fl.listing_status IN ('AVAILABLE','RESERVED') AND fl.safe_until <= NOW()")->fetchAll();
    $count = 0;
    foreach ($due as $d) {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT listing_status FROM Food_Listings
                                   WHERE listing_id = ? AND listing_status IN ('AVAILABLE','RESERVED') AND safe_until <= NOW() FOR UPDATE");
            $lock->execute([(int)$d['listing_id']]);
            $old = $lock->fetchColumn();
            if ($old === false) { $pdo->rollBack(); continue; }

            $reqs = $pdo->prepare("SELECT fr.request_id, fr.requested_quantity, fr.request_status, o.user_id AS org_user_id
                                   FROM Food_Requests fr JOIN Organizations o ON o.organization_id = fr.organization_id
                                   WHERE fr.listing_id = ? AND fr.request_status IN ('PENDING','APPROVED') FOR UPDATE");
            $reqs->execute([(int)$d['listing_id']]);
            foreach ($reqs->fetchAll() as $r) {
                $pdo->prepare("UPDATE Food_Requests SET request_status = 'CANCELLED' WHERE request_id = ?")->execute([(int)$r['request_id']]);
                cancel_active_deliveries($pdo, (int)$r['request_id']);
                if ($r['request_status'] === 'APPROVED') {
                    if ($d['batch_id'] !== null) {
                        $pdo->prepare("INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES (?, 'RELEASE', ?, ?)")
                            ->execute([(int)$d['batch_id'], $r['requested_quantity'], (int)$r['request_id']]);
                    }
                    $pdo->prepare("UPDATE Transactions SET payment_status = 'REFUNDED' WHERE request_id = ? AND payment_status = 'PAID'")->execute([(int)$r['request_id']]);
                    $pdo->prepare("UPDATE Transactions SET payment_status = 'FAILED'   WHERE request_id = ? AND payment_status = 'PENDING'")->execute([(int)$r['request_id']]);
                }
                notify($pdo, (int)$r['org_user_id'], 'Request #' . $r['request_id'] . ' was cancelled because the food listing expired.', 'LISTING_EXPIRED');
            }
            $pdo->prepare("UPDATE Food_Listings SET listing_status = 'EXPIRED' WHERE listing_id = ?")->execute([(int)$d['listing_id']]);
            log_listing_status($pdo, (int)$d['listing_id'], $old, 'EXPIRED', (int)$d['business_user_id']);
            $pdo->commit();
            $count++;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
        }
    }
    return $count;
}

function any_badge(string $status): string {
    $map = ['AVAILABLE' => 'success', 'RESERVED' => 'warning text-dark', 'COMPLETED' => 'primary', 'EXPIRED' => 'danger',
            'CANCELLED' => 'secondary', 'PENDING' => 'warning text-dark', 'APPROVED' => 'info text-dark', 'REJECTED' => 'danger',
            'PAID' => 'success', 'FAILED' => 'danger', 'REFUNDED' => 'secondary',
            'DONATION' => 'success', 'DISCOUNTED_SALE' => 'primary',
            'ASSIGNED' => 'info text-dark', 'PICKED_UP' => 'warning text-dark', 'DELIVERED' => 'success', 'BUSY' => 'warning text-dark', 'UNAVAILABLE' => 'secondary',
            'ACTIVE' => 'success', 'INACTIVE' => 'secondary'];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . e($status) . '</span>';
}
