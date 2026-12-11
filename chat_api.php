<?php
// chat_api.php - small JSON API used by chat.php (fetch new messages, send, unread summary)
// DBMS concepts: prepared statements, ownership/permission check on every call, simple rate limit.
require_once __DIR__ . '/includes/chat.php';
header('Content-Type: application/json; charset=utf-8');

function out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

$me = current_user();
if (!$me) { out(['error' => 'Please log in again.'], 401); }
$uid = (int)$me['user_id'];
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

try {
    // ---------- new messages of one conversation ----------
    if ($action === 'fetch') {
        $with  = (int)($_GET['with'] ?? 0);
        $after = (int)($_GET['after'] ?? 0);
        if (!chat_can_talk($pdo, $me, $with)) { out(['error' => 'Not allowed.'], 403); }

        $st = $pdo->prepare('SELECT message_id, sender_id, message_text, created_at FROM Messages
                             WHERE message_id > ? AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
                             ORDER BY message_id LIMIT 100');
        $st->execute([$after, $uid, $with, $with, $uid]);
        $rows = $st->fetchAll();
        // the messages I received are now read
        $pdo->prepare('UPDATE Messages SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND is_read = 0')->execute([$uid, $with]);
        out(['messages' => array_map(function ($r) use ($uid) { return chat_msg_json($r, $uid); }, $rows)]);
    }

    // ---------- unread numbers ----------
    if ($action === 'summary') {
        $st = $pdo->prepare('SELECT sender_id, COUNT(*) AS n FROM Messages WHERE receiver_id = ? AND is_read = 0 GROUP BY sender_id');
        $st->execute([$uid]);
        $per = []; $total = 0;
        foreach ($st->fetchAll() as $r) { $per[(string)$r['sender_id']] = (int)$r['n']; $total += (int)$r['n']; }
        out(['per' => $per, 'total' => $total]);
    }

    // ---------- send ----------
    if ($action === 'send') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { out(['error' => 'POST required.'], 405); }
        if (!hash_equals($_SESSION['csrf'] ?? '', is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '')) {
            out(['error' => 'Security token expired. Please reload the page.'], 403);
        }
        $to   = (int)($_POST['to'] ?? 0);
        $text = (isset($_POST['text']) && is_string($_POST['text'])) ? trim(str_replace("\r\n", "\n", $_POST['text'])) : '';
        if ($text === '' || mb_strlen($text) > 1000) { out(['error' => 'A message must be 1 to 1000 characters.'], 422); }
        if (!chat_can_talk($pdo, $me, $to))          { out(['error' => 'You are not allowed to message this user.'], 403); }

        // simple rate limit: at most 30 messages per minute
        $rl = $pdo->prepare('SELECT COUNT(*) FROM Messages WHERE sender_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        $rl->execute([$uid]);
        if ($rl->fetchColumn() >= 30) { out(['error' => 'You are sending too fast. Please wait a moment.'], 429); }

        $pdo->prepare('INSERT INTO Messages (sender_id, receiver_id, message_text) VALUES (?,?,?)')->execute([$uid, $to, $text]);
        $id = (int)$pdo->lastInsertId();
        $st = $pdo->prepare('SELECT message_id, sender_id, message_text, created_at FROM Messages WHERE message_id = ?');
        $st->execute([$id]);
        out(['message' => chat_msg_json($st->fetch(), $uid)]);
    }

    out(['error' => 'Unknown action.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '42S02') { out(['error' => 'Chat is not installed. Open database/install_chat.php once.'], 500); }
    out(['error' => 'Server error. Please try again.'], 500);
}
