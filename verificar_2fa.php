<?php
require_once __DIR__ . '/includes/install_guard.php';
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Define o fuso horário para garantir sincronia com a geração dos códigos
date_default_timezone_set('America/Sao_Paulo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/db.php'; 
require_once 'vendor/autoload.php';

use PragmaRX\Google2FA\Google2FA;

if (!isset($_SESSION['2fa_user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/includes/security.php';

function get_user_ip() {
    return fp_client_ip(); // não confia em X-Forwarded-For forjado
}

$google2fa = new Google2FA();
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = $_POST['codigo_2fa'] ?? '';
    $user_id = $_SESSION['2fa_user_id'];

    $stmt = $conn->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
    $stmt->close();

    if ($usuario && !empty($usuario['google_auth_secret'])) {
        // CORREÇÃO AQUI: Adicionado o terceiro parâmetro '8' para tolerância de horário
        if ($google2fa->verifyKey($usuario['google_auth_secret'], $code, 8)) {
            
            $token_saved_successfully = true;
            
            $selector = bin2hex(random_bytes(16));
            $validator = bin2hex(random_bytes(32));
            $validator_hash = password_hash($validator, PASSWORD_DEFAULT);
            $expires = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
            
            $expires->add(new DateInterval('P5Y')); 
            
            $expires_str = $expires->format('Y-m-d H:i:s');
            $ip_address = get_user_ip(); 
            $user_id_int = (int)$usuario['id'];

            $stmt_insert = $conn->prepare("INSERT INTO auth_tokens (selector, validator_hash, user_id, ip_address, expires) VALUES (?, ?, ?, ?, ?)");
            $stmt_insert->bind_param('ssiss', $selector, $validator_hash, $user_id_int, $ip_address, $expires_str);
            
            if (!$stmt_insert->execute()) {
                $erro = "Erro crítico: Não foi possível guardar o token de autenticação.";
                error_log("Erro ao inserir em auth_tokens: " . $stmt_insert->error);
                $token_saved_successfully = false;
            }
            $stmt_insert->close();
            
            if ($token_saved_successfully) {
                $cookie_value = $selector . ':' . $validator;
                setcookie('remember_me', $cookie_value, [
                    'expires' => $expires->getTimestamp(), 'path' => '/', 'httponly' => true, 'samesite' => 'Lax'
                ]);
            }
            
            if ($token_saved_successfully) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $usuario['id'];
                $_SESSION['user_name'] = $usuario['name'];
                $_SESSION['user_nivel'] = $usuario['nivel'];

                unset($_SESSION['2fa_user_id']);
                session_write_close();
                header("Location: index.php");
                exit;
            }
        } else {
            $erro = "Código de verificação inválido!";
        }
    } else {
        $erro = "Erro: Utilizador não encontrado ou 2FA não configurado.";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Verificação 2FA · Financeiro Pro</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/theme-pro.css?v=5">
    <script src="js/theme-pro.js?v=5"></script>
</head>
<body class="fp-auth-shell bg-gray-900 flex items-center justify-center min-h-screen px-4 py-10">
    <div class="fixed top-4 right-4 z-30">
        <div class="fp-theme-switcher shadow-md" role="group" aria-label="Selecionar tema">
            <button type="button" class="fp-theme-btn" data-theme-choice="light" onclick="FinanceiroTheme.set('light')"><i class="fa-solid fa-sun text-xs"></i><span class="hidden sm:inline">Branco</span></button>
            <button type="button" class="fp-theme-btn" data-theme-choice="default" onclick="FinanceiroTheme.set('default')"><i class="fa-solid fa-circle-half-stroke text-xs"></i><span class="hidden sm:inline">Azul</span></button>
            <button type="button" class="fp-theme-btn" data-theme-choice="dark" onclick="FinanceiroTheme.set('dark')"><i class="fa-solid fa-moon text-xs"></i><span class="hidden sm:inline">Dark</span></button>
        </div>
    </div>

    <form method="POST" class="fp-auth-card w-full max-w-md p-8 sm:p-10 bg-gray-800 rounded-2xl border border-gray-700 text-center space-y-6">
        <div>
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-gradient-to-br from-indigo-600 to-purple-700 shadow-lg mb-4 fp-keep-white">
                <i class="fa-solid fa-shield-halved text-white text-2xl"></i>
            </div>
            <h2 class="text-2xl font-extrabold text-white">Verificação de Segurança</h2>
            <p class="mt-2 text-sm text-gray-400">Abra seu aplicativo autenticador e digite o código de 6 dígitos.</p>
        </div>

        <?php if (isset($erro)): ?>
            <div class="bg-red-900/50 border border-red-700 text-red-300 px-4 py-3 rounded-xl text-sm">
                <?php echo htmlspecialchars($erro); ?>
            </div>
        <?php endif; ?>

        <input type="text" name="codigo_2fa" placeholder="000000" required pattern="\d{6}" maxlength="6" autocomplete="one-time-code" autofocus class="w-full rounded-xl border border-gray-700 bg-gray-900 px-4 py-3.5 text-center text-2xl font-mono tracking-[0.4em] text-white placeholder-gray-500 focus:border-indigo-500 focus:outline-none">

        <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 py-3 px-4 text-sm font-bold text-white shadow-lg transition-all fp-keep-white">
            Verificar Código
        </button>

        <a href="login.php" class="inline-block text-xs text-gray-400 hover:text-indigo-400 transition-colors">
            <i class="fa-solid fa-arrow-left mr-1"></i> Voltar para o Login
        </a>
    </form>
</body>
</html>
