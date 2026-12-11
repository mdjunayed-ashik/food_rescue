<?php
// includes/chat.php - who may chat with whom + small helpers (extra feature)
//
// ALLOWED CONVERSATIONS (text messages only):
//   ADMIN     <-> BUSINESS, ORG
//   BUSINESS  <-> ADMIN, ORG
//   ORG       <-> ADMIN, BUSINESS, and the VOLUNTEERS of its own organization
//   VOLUNTEER <-> ORG (only the organizations the volunteer belongs to)
// Admin <-> Volunteer and Business <-> Volunteer are NOT allowed.
// The rule is checked on the SERVER for every message (the browser is never trusted).
require_once __DIR__ . '/auth.php';

function chat_contacts(PDO $pdo, array $me): array {
    $uid = (int)$me['user_id'];
    $base = "SELECT u.user_id, u.name, u.role, COALESCE(b.business_name, o.organization_name, u.name) AS label
             FROM Users u
             LEFT JOIN Businesses b    ON b.user_id = u.user_id
             LEFT JOIN Organizations o ON o.user_id = u.user_id
             WHERE u.account_status = 'ACTIVE' AND u.user_id <> ? AND ";
    switch ($me['role']) {
        case 'ADMIN':
            $cond = "u.role IN ('BUSINESS','ORG')";
            $params = [$uid];
            break;
        case 'BUSINESS':
            $cond = "u.role IN ('ADMIN','ORG')";
            $params = [$uid];
            break;
        case 'ORG':
            // admins, businesses, and ONLY the volunteers that belong to my organization
            $cond = "(u.role IN ('ADMIN','BUSINESS') OR u.user_id IN (
                        SELECT m.user_id FROM Organization_Members m JOIN Organizations og ON og.organization_id = m.organization_id
                        WHERE og.user_id = ? AND m.status = 'ACTIVE' AND m.member_role = 'VOLUNTEER'))";
            $params = [$uid, $uid];
            break;
        case 'VOLUNTEER':
            // only organizations I am an active volunteer of
            $cond = "u.role = 'ORG' AND u.user_id IN (
                        SELECT og.user_id FROM Organizations og JOIN Organization_Members m ON m.organization_id = og.organization_id
                        WHERE m.user_id = ? AND m.status = 'ACTIVE' AND m.member_role = 'VOLUNTEER')";
            $params = [$uid, $uid];
            break;
        default:
            return [];
    }
    $st = $pdo->prepare($base . $cond . ' ORDER BY label');
    $st->execute($params);
    return $st->fetchAll();
}

function chat_can_talk(PDO $pdo, array $me, int $otherId): bool {
    if ($otherId <= 0 || $otherId === (int)$me['user_id']) { return false; }
    foreach (chat_contacts($pdo, $me) as $c) {
        if ((int)$c['user_id'] === $otherId) { return true; }
    }
    return false;
}

// unread messages for the header badge (returns 0 if the chat table is not installed yet)
function chat_unread_total(PDO $pdo, int $uid): int {
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM Messages WHERE receiver_id = ? AND is_read = 0');
        $st->execute([$uid]);
        return (int)$st->fetchColumn();
    } catch (PDOException $ex) {
        return 0;
    }
}

function chat_fmt_time(string $dt): string {
    $t = strtotime($dt);
    return date('Y-m-d', $t) === date('Y-m-d') ? date('h:i A', $t) : date('d M, h:i A', $t);
}

function chat_msg_json(array $row, int $meId): array {
    return ['id' => (int)$row['message_id'], 'mine' => ((int)$row['sender_id'] === $meId),
            'text' => $row['message_text'], 'time' => chat_fmt_time($row['created_at'])];
}

function chat_role_name(string $role): string {
    return ['ADMIN' => 'Admin', 'BUSINESS' => 'Business', 'ORG' => 'Organization', 'VOLUNTEER' => 'Volunteer'][$role] ?? $role;
}
