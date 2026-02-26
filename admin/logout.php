<?php
require_once __DIR__ . '/../config.php';

if (isAdminLoggedIn()) {
    auditLog('admin', $_SESSION['admin_id'], 'logout', 'Admin fez logout');
}

session_unset();
session_destroy();

// Destruir cookie de sessão
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}

header('Location: login.php');
exit;
