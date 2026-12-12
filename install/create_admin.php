<?php
// Cria (ou redefine a senha de) um administrador:  php install/create_admin.php usuario "Nome Completo"
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../includes/install_guard.php';
require __DIR__ . '/../includes/db.php';
[$_, $username, $name] = $argv + [null, null, null];
if (!$username || !$name) exit("Uso: php install/create_admin.php usuario \"Nome Completo\"\n");
echo "Senha: "; system('stty -echo'); $pass = trim(fgets(STDIN)); system('stty echo'); echo "\n";
if (strlen($pass) < 8) exit("A senha precisa ter pelo menos 8 caracteres.\n");
$hash = password_hash($pass, PASSWORD_DEFAULT);
$st = $conn->prepare("INSERT INTO usuarios (username, name, password_hash, nivel, status) VALUES (?, ?, ?, 'administrador', 'ativo')
                      ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), nivel = 'administrador', status = 'ativo'");
$st->bind_param('sss', $username, $name, $hash);
echo $st->execute() ? "Administrador '$username' pronto. Configure o 2FA no primeiro acesso.\n" : "Erro: {$conn->error}\n";
