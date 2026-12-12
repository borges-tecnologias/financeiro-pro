<?php
session_start();
// Define o fuso horário para garantir sincronia
date_default_timezone_set('America/Sao_Paulo');

require 'includes/database.php'; // Assume que define $conn (mysqli)
require 'vendor/autoload.php'; 

use PragmaRX\Google2FA\Google2FA;

// 1. SEGURANÇA
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// 2. INICIALIZAÇÃO
$google2fa = new Google2FA();
$erro = null;
$sucesso = null;
$user_id = $_SESSION['user_id'];

// 3. BUSCA OS DADOS DO USUÁRIO
$stmt = $conn->prepare("SELECT username, google_auth_secret FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$usuario = $result->fetch_assoc();
$stmt->close();

// 4. PROCESSA O FORMULÁRIO
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verifica se há um reset de sessão solicitado (caso o QR code esteja bugado)
    if (isset($_POST['reset_secret'])) {
        unset($_SESSION['pending_2fa_secret']);
        header("Location: configurar_2fa.php");
        exit;
    }

    if (isset($_SESSION['pending_2fa_secret']) && !empty($_POST['code'])) {
        $secret = $_SESSION['pending_2fa_secret'];
        $code = $_POST['code'];
        
        // CORREÇÃO PRINCIPAL AQUI:
        // O terceiro parâmetro '8' permite uma janela de tempo maior (8 * 30seg = 4 minutos)
        // Isso resolve problemas onde o relógio do servidor está levemente dessincronizado.
        $valid = $google2fa->verifyKey($secret, $code, 8);

        if ($valid) {
            $stmt_update = $conn->prepare("UPDATE usuarios SET google_auth_secret = ? WHERE id = ?");
            $stmt_update->bind_param("si", $secret, $user_id);
            $stmt_update->execute();
            $conn->commit();
            
            unset($_SESSION['pending_2fa_secret']);
            
            $sucesso = "Autenticação de dois fatores ativada com sucesso!";
            $usuario['google_auth_secret'] = $secret; 
        } else {
            $erro = "Código inválido. Verifique se o horário do seu celular está no modo automático.";
        }
    } else {
        $erro = "Sessão expirada ou código vazio. Recarregue a página.";
    }
}

// 5. LÓGICA DE EXIBIÇÃO
if (empty($usuario['google_auth_secret'])) {
    if (!isset($_SESSION['pending_2fa_secret'])) {
        $_SESSION['pending_2fa_secret'] = $google2fa->generateSecretKey();
    }
    $secret_para_qr = $_SESSION['pending_2fa_secret'];
} else {
    $secret_para_qr = $usuario['google_auth_secret'];
}

$qrCodeUrl = $google2fa->getQRCodeUrl(
    'Financeiro',
    $usuario['username'],
    $secret_para_qr
);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Configurar 2FA · Financeiro Pro</title>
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

    <div class="fp-auth-card w-full max-w-md p-8 bg-gray-800 rounded-2xl border border-gray-700 text-center space-y-5">
        <div>
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-600 to-purple-700 shadow-lg mb-3 fp-keep-white">
                <i class="fa-solid fa-shield-halved text-white text-xl"></i>
            </div>
            <h2 class="text-2xl font-extrabold text-white">Configurar 2FA</h2>
        </div>

        <?php if ($sucesso): ?>
            <div class="bg-green-900/50 border border-green-700 text-green-300 p-3.5 rounded-xl text-sm"><?php echo $sucesso; ?></div>
            <a href="index.php" class="inline-flex items-center justify-center gap-2 w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition-colors fp-keep-white">
                <i class="fa-solid fa-arrow-left text-xs"></i> Voltar ao Portal
            </a>
        <?php elseif (!empty($usuario['google_auth_secret'])): ?>
            <p class="text-green-400 font-semibold"><i class="fa-solid fa-circle-check mr-1.5"></i> 2FA já está ativo na sua conta.</p>
            <a href="index.php" class="inline-flex items-center justify-center gap-2 w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition-colors fp-keep-white">
                <i class="fa-solid fa-arrow-left text-xs"></i> Voltar ao Portal
            </a>
        <?php else: ?>
            <p class="text-sm text-gray-400">Escaneie o QR Code com o Google Authenticator ou Authy:</p>

            <div class="bg-white p-3 inline-block rounded-xl shadow-md border border-gray-200">
                 <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?php echo urlencode($qrCodeUrl); ?>" alt="QR Code" class="rounded">
            </div>

            <p class="text-xs text-gray-400 font-mono bg-gray-900 border border-gray-700 rounded-lg py-2 px-3 break-all">Chave: <?php echo htmlspecialchars($secret_para_qr); ?></p>

            <form method="POST" class="space-y-3">
                <?php if ($erro): ?>
                    <div class="bg-red-900/50 border border-red-700 text-red-300 p-2.5 rounded-xl text-sm"><?php echo htmlspecialchars($erro); ?></div>
                <?php endif; ?>

                <input type="text" name="code" placeholder="000000" class="w-full p-3 rounded-xl border border-gray-700 bg-gray-900 text-white text-center font-mono text-lg tracking-[0.35em] focus:border-indigo-500 focus:outline-none" required pattern="\d*" maxlength="6" autocomplete="off">

                <button type="submit" class="w-full bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white py-3 rounded-xl font-bold shadow-lg transition-all fp-keep-white">Ativar Proteção 2FA</button>
            </form>

            <form method="POST">
                <input type="hidden" name="reset_secret" value="1">
                <button type="submit" class="text-xs text-gray-400 underline hover:text-indigo-400 transition-colors">Gerar novo QR Code</button>
            </form>

            <a href="index.php" class="block text-sm text-red-400 hover:text-red-300 font-medium">Cancelar e voltar</a>
        <?php endif; ?>
    </div>
</body>
</html>
