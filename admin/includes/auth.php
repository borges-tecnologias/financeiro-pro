<?php
require_once __DIR__ . '/../../includes/install_guard.php';
// admin/includes/auth.php

// Inicia a sessão se ainda não foi iniciada.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Requer a ligação à base de dados. O caminho ../ sobe um nível de diretório.
require_once __DIR__ . '/../../includes/db.php';

// Se não houver uma sessão de usuario, redireciona para a página de login principal.
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Se o nível do usuario na sessão não for 'administrador', nega o acesso.
if (!isset($_SESSION['user_nivel']) || $_SESSION['user_nivel'] !== 'administrador') {
    die('<h1>Acesso Negado</h1><p>Você não tem permissão para aceder a esta área.</p>');
}
?>