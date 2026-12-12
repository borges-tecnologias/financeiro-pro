<?php
/**
 * Sistema ainda não instalado (sem includes/db.php)?
 *  - páginas: redireciona para o install.php;
 *  - APIs (JSON): responde 503 com aviso;
 *  - linha de comando: mostra o aviso e encerra.
 * Incluído antes de qualquer acesso ao banco nos pontos de entrada.
 */
if (!function_exists('fp_require_installed')) {
    function fp_require_installed(): void
    {
        if (is_file(__DIR__ . '/db.php')) {
            return;
        }
        $root = dirname(__DIR__);
        $hasInstaller = is_file($root . '/install.php');

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Financeiro Pro ainda não instalado: abra install.php no navegador ou crie includes/db.php.\n");
            exit(1);
        }

        $script = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
        $isApi = str_contains($script, DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR)
            || basename($script) === 'api.php'
            || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

        if ($isApi || !$hasInstaller) {
            http_response_code(503);
            header('Retry-After: 300');
            $msg = $hasInstaller ? 'Sistema ainda não instalado. Acesse install.php para concluir a instalação.'
                                 : 'Sistema ainda não configurado: falta o arquivo includes/db.php.';
            if ($isApi) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'installed' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
            } else {
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><meta charset="utf-8"><title>Financeiro Pro</title>'
                    . '<body style="font-family:system-ui;background:#0f172a;color:#cbd5e1;display:grid;place-items:center;height:100vh;margin:0">'
                    . '<p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p></body>';
            }
            exit;
        }

        // Caminho relativo do script atual até a raiz do sistema (ex.: admin/ → ../install.php)
        $depth = 0;
        $dir = $script !== '' ? dirname($script) : $root;
        while ($dir !== $root && $dir !== dirname($dir) && $depth < 10) {
            $dir = dirname($dir);
            $depth++;
        }
        header('Location: ' . str_repeat('../', $depth) . 'install.php', true, 302);
        exit;
    }
}
fp_require_installed();
