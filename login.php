<?php
require_once __DIR__ . '/includes/install_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/db.php'; 

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// ======================= INÍCIO DAS FUNÇÕES AUXILIARES DE CONFIANÇA =======================

/**
 * Função 1: Verifica se o cookie 'remember_me' é válido.
 */
function is_device_trusted($conn, $user_id) {
    if (!isset($_COOKIE['remember_me'])) return false;
    $cookie_parts = explode(':', $_COOKIE['remember_me'], 2);
    if (count($cookie_parts) !== 2) return false;
    list($selector, $validator) = $cookie_parts;

    $stmt = $conn->prepare("SELECT * FROM auth_tokens WHERE selector = ? AND expires >= NOW()");
    if (!$stmt) return false;
    
    $stmt->bind_param('s', $selector);
    $stmt->execute();
    $result = $stmt->get_result();
    $token_data = $result->fetch_assoc();
    $stmt->close();

    if (!$token_data || (int)$token_data['user_id'] !== (int)$user_id) return false;
    
    return password_verify($validator, $token_data['validator_hash']);
}

/**
 * Função 2: Verifica se o IP está numa lista fixa de IPs confiáveis.
 */
function is_ip_hardcoded_trusted($ip, $trusted_list) {
    $ip_long = ip2long($ip);
    if ($ip_long === false) return false;

    foreach ($trusted_list as $trusted_item) {
        if (strpos($trusted_item, '/') !== false) {
            list($subnet, $mask) = explode('/', $trusted_item);
            if (($ip_long & ((-1 << (32 - (int)$mask)))) == ip2long($subnet)) {
                return true;
            }
        } elseif ($ip === $trusted_item) {
            return true;
        }
    }
    return false;
}

/**
 * Função 3: Verifica se o IP do utilizador já foi guardado como confiável na base de dados.
 */
function is_ip_remembered_in_db($conn, $user_id, $current_ip) {
    $stmt = $conn->prepare("SELECT id FROM auth_tokens WHERE user_id = ? AND ip_address = ? AND expires >= NOW()");
    if (!$stmt) return false;

    $stmt->bind_param("is", $user_id, $current_ip);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    
    return $result->num_rows > 0;
}

/**
 * Função para obter o IP real do utilizador.
 */
require_once __DIR__ . '/includes/security.php';

function get_user_ip() {
    return fp_client_ip(); // não confia em X-Forwarded-For forjado
}

// ======================= FIM DAS FUNÇÕES AUXILIARES DE CONFIANÇA =======================

$erro = null;
$ip_usuario = get_user_ip();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $senha = $_POST['senha'] ?? '';

    // ATUALIZADO: Seleciona também as colunas 'nivel' e 'status'
    $stmt = $conn->prepare("SELECT * FROM usuarios WHERE username = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
    $stmt->close();

    // ATUALIZADO: Adiciona verificação de status
    if ($usuario && $usuario['status'] === 'inativo') {
        $erro = "A sua conta está desativada. Contacte o administrador.";
    } elseif ($usuario && password_verify($senha, $usuario['password_hash'])) {
        $trusted_ips_hardcoded = ['192.168.16.253', '192.168.17.0/24', '189.90.50.41', '::1'];
        $is_hardcoded_ip_trusted = is_ip_hardcoded_trusted($ip_usuario, $trusted_ips_hardcoded);
        $is_dynamic_ip_trusted   = is_ip_remembered_in_db($conn, $usuario['id'], $ip_usuario);
        $is_cookie_trusted       = is_device_trusted($conn, $usuario['id']);
        $is_trusted = $is_hardcoded_ip_trusted || $is_dynamic_ip_trusted || $is_cookie_trusted;
        
        if (empty($usuario['google_auth_secret']) || $is_trusted) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $usuario['id'];
            $_SESSION['user_name'] = $usuario['name'];
            $_SESSION['user_nivel'] = $usuario['nivel']; // <-- Adicionado
            header("Location: index.php");
            exit;
        } else {
            $_SESSION['2fa_user_id'] = $usuario['id'];
            header("Location: verificar_2fa.php");
            exit;
        }
    } else {
        $erro = "Utilizador ou senha inválidos!";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login · Financeiro Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/theme-pro.css?v=5">
    <script src="js/theme-pro.js?v=5"></script>
    <style>
        .password-container { position: relative; }
        .toggle-password { position: absolute; right: 1rem; top: 50%; transform: translateY(-50%); cursor: pointer; color: var(--fp-text-muted); }
        .toggle-password:hover { color: var(--fp-accent); }
    </style>
</head>
<body class="fp-auth-shell bg-gray-900 flex flex-col items-center justify-center min-h-screen px-4 py-10 relative">

    <!-- Seletor de 3 Temas no Topo -->
    <div class="fixed top-4 right-4 z-30">
        <div class="fp-theme-switcher shadow-md" role="group" aria-label="Selecionar tema">
            <button type="button" class="fp-theme-btn" data-theme-choice="light" onclick="FinanceiroTheme.set('light')" title="Tema Branco">
                <i class="fa-solid fa-sun text-xs"></i>
                <span class="hidden sm:inline">Branco</span>
            </button>
            <button type="button" class="fp-theme-btn" data-theme-choice="default" onclick="FinanceiroTheme.set('default')" title="Tema Azul">
                <i class="fa-solid fa-circle-half-stroke text-xs"></i>
                <span class="hidden sm:inline">Azul</span>
            </button>
            <button type="button" class="fp-theme-btn" data-theme-choice="dark" onclick="FinanceiroTheme.set('dark')" title="Tema Dark">
                <i class="fa-solid fa-moon text-xs"></i>
                <span class="hidden sm:inline">Dark</span>
            </button>
        </div>
    </div>

    <div class="fp-auth-card w-full max-w-md p-8 sm:p-10 space-y-7 bg-gray-800 rounded-2xl border border-gray-700">
        <div class="text-center">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-gradient-to-br from-indigo-600 to-purple-700 shadow-lg mb-4 fp-keep-white">
                <i class="fa-solid fa-chart-line text-white text-2xl"></i>
            </div>
            <h2 class="text-2xl font-extrabold tracking-tight text-white">
                Financeiro Pro
            </h2>
            <p class="mt-1.5 text-sm text-gray-400">
                Acesse seu portal de gestão financeira
            </p>
        </div>

        <?php if (isset($erro)): ?>
            <div class="bg-red-900/50 border border-red-700 text-red-300 px-4 py-3 rounded-xl text-sm flex items-center gap-2.5">
                <i class="fa-solid fa-circle-exclamation flex-shrink-0"></i>
                <p><?php echo htmlspecialchars($erro); ?></p>
            </div>
        <?php elseif (isset($_GET['expired'])): ?>
            <div class="bg-amber-900/40 border border-amber-700 text-amber-200 px-4 py-3 rounded-xl text-sm flex items-center gap-2.5">
                <i class="fa-solid fa-clock-rotate-left flex-shrink-0"></i>
                <p>Sua sessão expirou por segurança. Entre novamente para continuar.</p>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-5">
            <div class="space-y-4">
                <div>
                    <label for="username" class="block text-xs font-semibold uppercase tracking-wider text-gray-400 mb-1.5">Usuário</label>
                    <div class="relative">
                        <i class="fa-solid fa-user absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        <input id="username" name="username" type="text" required autocomplete="username" class="block w-full rounded-xl border border-gray-700 bg-gray-900 pl-10 pr-4 py-3 text-white placeholder-gray-500 focus:border-indigo-500 focus:outline-none text-sm transition-all" placeholder="Digite seu usuário">
                    </div>
                </div>
                <div>
                    <label for="senha" class="block text-xs font-semibold uppercase tracking-wider text-gray-400 mb-1.5">Senha</label>
                    <div class="password-container">
                        <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        <input id="senha" name="senha" type="password" required autocomplete="current-password" class="block w-full rounded-xl border border-gray-700 bg-gray-900 pl-10 pr-11 py-3 text-white placeholder-gray-500 focus:border-indigo-500 focus:outline-none text-sm transition-all" placeholder="Digite sua senha">
                        <i class="fas fa-eye toggle-password" id="togglePassword" title="Mostrar/Ocultar senha"></i>
                    </div>
                </div>
            </div>

            <button type="submit" class="w-full flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 py-3 px-4 text-sm font-bold text-white shadow-lg transition-all transform hover:-translate-y-0.5 fp-keep-white">
                <span>Entrar no Portal</span>
                <i class="fa-solid fa-arrow-right text-xs"></i>
            </button>
        </form>

        <div class="pt-4 border-t border-gray-700 flex items-center justify-between text-xs text-gray-500">
            <span class="flex items-center gap-1.5"><i class="fa-solid fa-shield-halved text-indigo-400"></i> Acesso Protegido</span>
            <span>IP: <?php echo htmlspecialchars($ip_usuario); ?></span>
        </div>
    </div>

    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#senha');

        togglePassword.addEventListener('click', function () {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>