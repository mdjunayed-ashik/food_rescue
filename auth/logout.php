<?php
// auth/logout.php - end the session
require_once __DIR__ . '/../includes/auth.php';

$_SESSION = [];                 // clear all session data
session_regenerate_id(true);    // new session id
flash('info', 'You have been logged out.');
redirect('/auth/login.php');
