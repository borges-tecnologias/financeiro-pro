<?php
/**
 * Ações do atualizador (chamadas por admin/update.php via fetch). Somente administradores, POST + CSRF.
 */
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/updater.php';
require_once __DIR__ . '/../includes/backup.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $r): void { echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['fp_update_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    out(['success' => false, 'message' => 'Sessão expirada. Recarregue a página.']);
}
session_write_close(); // não bloqueia outras abas durante backup/download

try {
    switch ($_POST['step'] ?? '') {
        case 'check':
            out(fp_update_check());

        case 'settings':
            $token = isset($_POST['keep_token']) ? null : (string)($_POST['token'] ?? '');
            out(fp_update_save_settings((string)($_POST['repo'] ?? ''), (string)($_POST['branch'] ?? 'main'), $token));

        case 'backup':
            if (!fp_update_lock(true)) out(['success' => false, 'message' => 'Já existe uma atualização em andamento.']);
            try { $r = fp_run_full_backup($conn); } finally { fp_update_lock(false); }
            out($r);

        case 'download':
            out(fp_update_download((string)($_POST['url'] ?? '')));

        case 'upload':
            out(fp_update_receive_upload($_FILES['package'] ?? []));

        case 'inspect':
            out(fp_update_inspect());

        case 'apply':
            if (!fp_update_lock(true)) out(['success' => false, 'message' => 'Já existe uma atualização em andamento.']);
            try { $r = fp_update_apply($conn); } finally { fp_update_lock(false); }
            out($r);

        case 'cancel':
            fp_rrmdir(fp_update_work() . '/stage');
            @unlink(fp_update_work() . '/package.zip');
            @unlink(fp_update_work() . '/stage_root.txt');
            out(['success' => true]);
    }
    out(['success' => false, 'message' => 'Ação desconhecida.']);
} catch (Throwable $e) {
    error_log('Atualizador: ' . $e->getMessage());
    out(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
}
