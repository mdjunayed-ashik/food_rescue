<?php
// database/check_install.php
// Verifies the install: the 26 tables of the brief (+ the optional chat table), row counts, and CHECK constraints.

require __DIR__ . '/../config/db.php';

$tables = $pdo->query(
    "SELECT table_name FROM information_schema.tables
     WHERE table_schema = 'smart_food_rescue_db' ORDER BY table_name"
)->fetchAll(PDO::FETCH_COLUMN);

$hasChat = in_array('Messages', $tables, true);
$core = count($tables) - ($hasChat ? 1 : 0);

echo "<h3>Core tables found: $core (expected 26) " . ($core == 26 ? '✅' : '❌') . "</h3>";
echo '<p>Chat table (Messages, extra feature): ' . ($hasChat ? '✅ installed' : '⚠️ not installed yet. Open database/install_chat.php') . '</p>';

echo '<table border="1" cellpadding="4"><tr><th>Table</th><th>Rows</th></tr>';
foreach ($tables as $t) {
    $rows = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();   // table names come from the catalog, not from user input
    echo '<tr><td>' . htmlspecialchars($t) . '</td><td>' . $rows . '</td></tr>';
}
echo '</table>';

echo '<h3>Constraint test</h3>';
try {
    $pdo->exec("INSERT INTO Food_Listings
        (business_id, product_id, batch_id, production_id, listing_type, quantity, original_price, discounted_price, safe_until)
        VALUES (1, 1, 1, NULL, 'DONATION', 5, 40, 10, DATE_ADD(NOW(), INTERVAL 1 DAY))");
    echo '❌ Bad DONATION row was accepted (CHECK constraints not working: need MySQL 8.0.16+ / MariaDB 10.2+)';
} catch (PDOException $e) {
    echo '✅ Rejected by CHECK constraint, as expected.';
}
