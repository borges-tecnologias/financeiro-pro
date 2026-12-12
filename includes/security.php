<?php
/**
 * Financeiro Pro — Camada central de segurança.
 *
 * - IP real do cliente sem aceitar cabeçalhos forjados
 * - Logs gravados em arquivos .php que não podem ser baixados pela web
 * - Cabeçalhos HTTP de segurança
 * - Trava de autenticação da API
 */

if (defined('FP_SECURITY_LOADED')) {
    return;
}
define('FP_SECURITY_LOADED', true);

/**
 * Caminho de log protegido. O arquivo começa com um cabeçalho PHP que encerra a
 * execução, então acessá-lo pelo navegador retorna 404 em vez do conteúdo.
 */
function fp_log_path(string $name): string
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $safe = preg_replace('/[^a-z0-9_\-]/i', '_', $name);
    $path = $dir . '/' . $safe . '.log.php';
    if (!file_exists($path)) {
        @file_put_contents($path, "<?php http_response_code(404); exit; ?>\n");
    }
    return $path;
}

/** Grava uma linha num log protegido. */
function fp_log(string $name, string $message): void
{
    @file_put_contents(fp_log_path($name), $message, FILE_APPEND | LOCK_EX);
}

function fp_is_private_ip(string $ip): bool
{
    return filter_var($ip, FILTER_VALIDATE_IP) !== false
        && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * IP real do cliente. Cabeçalhos de proxy (X-Forwarded-For) só são aceitos quando a
 * conexão vem de um proxy da rede local; numa conexão direta eles podem ser forjados
 * por qualquer pessoa e eram usados para pular o 2FA via lista de IPs confiáveis.
 */
function fp_client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($remote !== '' && fp_is_private_ip($remote)) {
        foreach (['HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) {
                $candidate = trim(explode(',', $_SERVER[$h])[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }
    }
    return $remote !== '' ? $remote : 'UNKNOWN';
}

function fp_send_security_headers(): void
{
    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

/** Configura o cookie de sessão com flags seguras (antes do session_start). */
function fp_secure_session_start(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    if (!headers_sent()) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

/**
 * Trava de autenticação: toda chamada web direta à API precisa de sessão válida,
 * exceto login/logout. Tenta o cookie "lembrar de mim" antes de negar.
 */
function fp_require_api_auth(mysqli $conn): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    fp_secure_session_start();

    $public = ['login', 'logout'];
    $action = $_REQUEST['action'] ?? '';
    if (in_array($action, $public, true) || !empty($_SESSION['user_id'])) {
        return;
    }
    if (isset($_COOKIE['remember_me']) && function_exists('attempt_cookie_login')) {
        attempt_cookie_login($conn);
        if (!empty($_SESSION['user_id'])) {
            return;
        }
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'auth'    => false,
        'message' => 'Sessão expirada. Faça login novamente.',
    ]);
    exit;
}
