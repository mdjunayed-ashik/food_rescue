<?php
// includes/auth.php - login check + role guard. Include at the TOP of every page.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';

// Returns the logged-in user or null.
// The status is re-read from the DATABASE on every request, so a user who is
// blocked while logged in is kicked out immediately.
function current_user(): ?array {
    global $pdo;
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT user_id, name, email, role, account_status FROM Users WHERE user_id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['account_status'] !== 'ACTIVE') {
        unset($_SESSION['user_id'], $_SESSION['role']);
        return null;
    }
    return $user;
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        flash('danger', 'Please log in to continue.');
        redirect('/auth/login.php');
    }
    return $user;
}

// Role guard: wrong role -> redirected to own dashboard with "access denied"
function require_role(string $role): array {
    $user = require_login();
    if ($user['role'] !== $role) {
        flash('danger', 'Access denied. You do not have permission to open that page.');
        redirect(dashboard_path($user['role']));
    }
    return $user;
}
