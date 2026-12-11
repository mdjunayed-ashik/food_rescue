<?php
// database/install_chat.php - creates the extra Messages table (safe to run many times).
// Open once in the browser (localhost only), then you may delete this file.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Local access only.');
}
require __DIR__ . '/../config/db.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS Messages (
        message_id   INT AUTO_INCREMENT PRIMARY KEY,
        sender_id    INT NOT NULL,
        receiver_id  INT NOT NULL,
        message_text VARCHAR(1000) NOT NULL,
        is_read      BOOLEAN NOT NULL DEFAULT FALSE,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pair (sender_id, receiver_id, message_id),
        INDEX idx_unread (receiver_id, is_read),
        FOREIGN KEY (sender_id)   REFERENCES Users(user_id),
        FOREIGN KEY (receiver_id) REFERENCES Users(user_id)
    ) ENGINE=InnoDB");
    echo '<h3>Chat is ready ✅</h3><p>The <b>Messages</b> table exists. You can now use the Messages page.</p>';
    echo '<p>You may delete database/install_chat.php now.</p>';
} catch (PDOException $e) {
    echo '<h3>Could not create the table ❌</h3><pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
}
