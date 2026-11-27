<?php
// database/set_demo_passwords.php
// Run ONCE in the browser after loading seed.sql, then delete this file.
// DBMS/security concept: passwords are stored as one-way hashes, never plain text.

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403);
    exit('Local access only.');
}

require __DIR__ . '/../config/db.php';

$hash = password_hash('Test@1234', PASSWORD_DEFAULT);

// Prepared statement: the hash is passed as a bound parameter
$stmt = $pdo->prepare("UPDATE Users SET password_hash = ? WHERE password_hash = 'PLACEHOLDER'");
$stmt->execute([$hash]);

echo 'Done. Updated ' . $stmt->rowCount() . ' users. Password for all demo users: Test@1234<br>';
echo 'Now delete database/set_demo_passwords.php.';
