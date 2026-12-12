<?php
// MODELO — copie para includes/db.php e preencha (arquivo privado, nunca vai para o GitHub).
$host = 'localhost';
$user = 'usuario_do_banco';
$pass = 'senha_do_banco';
$dbname = 'financeiro';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    error_log("Falha na ligação à base de dados: " . $conn->connect_error);
    die("Ocorreu um erro no servidor. Por favor, tente mais tarde.");
}
$conn->set_charset("utf8mb4");
