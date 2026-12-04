<?php
// eckose_pos/logout.php
session_start();

// 1. Clear the in-memory session array
$_SESSION = [];

// 2. Expire the session cookie in the browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]
    );
}

// 3. Expire the remember-me cookie we set on login
setcookie(
    'eckose_remember',
    '',
    [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]
);

// 4. Destroy the server-side session
session_destroy();

// 5. Optional: also empty a few common per-app keys
//    (only if you stored anything outside $_SESSION, e.g. $_COOKIE['cart'])
// setcookie('cart', '', time() - 3600, '/');

// 6. Redirect — see decision below
header('Location: login.php');
exit();