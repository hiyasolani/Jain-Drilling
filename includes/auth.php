<?php
if (session_status() === PHP_SESSION_NONE) session_start();

function isLoggedIn() {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        // All admin pages are in the same /admin folder as login.php,
        // so a relative link works whatever the project folder is called.
        header('Location: login.php');
        exit;
    }
}
