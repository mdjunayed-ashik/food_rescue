<?php
// cron/expire_check.php - marks expired batches AND expired listings.
// Open in the browser (localhost only):  http://localhost/food_rescue/cron/expire_check.php
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Local access only.');
}
require_once __DIR__ . '/../includes/listings.php';

$b = mark_expired_batches($pdo);
$l = expire_listings($pdo);
echo "Expiry check done. Batches marked EXPIRED: $b. Listings marked EXPIRED: $l.";
