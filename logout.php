<?php
require_once __DIR__ . '/includes/install_guard.php';
require_once 'includes/db.php';
// Garante que a sessão seja iniciada para que possa ser destruída.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// A chamada à função que apagava o token foi removida.
// O cookie 'remember_me' permanecerá no navegador do utilizador.

// 1. Limpa todas as variáveis da sessão.
$_SESSION = array();

// 2. Apaga o cookie da sessão (não o cookie 'remember_me').
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. Finalmente, destrói a sessão.
session_destroy();

// Redireciona para a página de login.
header("Location: login.php");
exit;
?>
