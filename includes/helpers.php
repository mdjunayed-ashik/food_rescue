<?php
// includes/helpers.php - small shared functions (session, escaping, CSRF, flash messages)
// Needs BASE_URL, so load config/db.php first (includes/auth.php does that).

if (session_status() === PHP_SESSION_NONE) {
    // safer session cookie: not readable by JavaScript, not sent on cross-site requests
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);   // 'secure' only on HTTPS sites
    session_start();
}

// Escape output (XSS protection) - use e() on every value printed in HTML
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// Flash messages: stored in session, shown once on the next page
function flash(string $type, string $msg): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}
function get_flashes(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// CSRF protection: every POST form carries a secret token that must match the session
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token. Please go back, reload the page and try again.');
    }
}

// Where each role lands after login
function dashboard_path(string $role): string {
    $map = [
        'ADMIN'     => '/admin/dashboard.php',
        'BUSINESS'  => '/business/dashboard.php',
        'ORG'       => '/org/dashboard.php',
        'VOLUNTEER' => '/volunteer/dashboard.php',
    ];
    return $map[$role] ?? '/index.php';
}
