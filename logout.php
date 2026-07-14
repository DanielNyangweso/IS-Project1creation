<?php

session_start();

// Clear all session data in memory.
$_SESSION = [];

// Expire the session cookie so browser no longer sends old session ID.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the session record and redirect with a success message.
session_destroy();

header('Location: login.php?success=You+have+been+logged+out');
exit;
