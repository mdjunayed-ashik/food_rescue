<?php
// includes/org.php - helper for ORG pages
require_once __DIR__ . '/auth.php';

// Returns the organization row of the logged-in ORG user.
// Only organizations with verification_status APPROVED may continue (brief, Section 6).
function require_approved_org(): array {
    global $pdo;
    $user = require_role('ORG');
    $stmt = $pdo->prepare('SELECT organization_id, user_id, organization_name, address, verification_status
                           FROM Organizations WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    $org = $stmt->fetch();
    if (!$org || $org['verification_status'] !== 'APPROVED') {
        flash('danger', 'Only verified (approved) organizations can use this page.');
        redirect('/org/dashboard.php');
    }
    return $org;
}
