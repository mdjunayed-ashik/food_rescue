<?php
// includes/volunteer.php - helper for VOLUNTEER pages
require_once __DIR__ . '/auth.php';

// Returns the logged-in volunteer (user data + volunteer_id + availability)
function require_volunteer(): array {
    global $pdo;
    $user = require_role('VOLUNTEER');
    $stmt = $pdo->prepare('SELECT volunteer_id, availability FROM Volunteers WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    $vol = $stmt->fetch();
    if (!$vol) {
        flash('danger', 'Volunteer profile not found.');
        redirect('/index.php');
    }
    return array_merge($user, $vol);
}
