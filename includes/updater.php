<?php
/**
 * Atualizador do Financeiro Pro (Admin → Atualizar).
 *
 * Fluxo: verificar (GitHub) → [backup completo] → baixar/enviar pacote → inspecionar → aplicar → migrações.
 * Arquivos privados da instalação NUNCA são sobrescritos (veja fp_update_protected()).
 */
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/migrations.php';

const FP_UPDATE_REQUIRED = ['VERSION', 'index.php', 'includes/api.php', 'admin/update.php'];

function fp_update_root(): string { return realpath(__DIR__ . '/..'); }
function fp_update_work(): string { return fp_update_root() . '/temp/update'; }

function fp_local_version(): string {
    $f = fp_update_root() . '/VERSION';
    return is_file($f) ? trim((string)file_get_contents($f)) : '0.0.0';
}

/** Caminhos (relativos à raiz) que pertencem à instalação e nunca vêm do pacote. */
function fp_update_protected(): array {
    return [
        'includes/db.php', 'includes/config.php', 'includes/update_settings.php',
        'includes/credentials/', 'includes/logs/',
        'envios/', 'backups/', 'temp/', 'vendor/', 'db/', '.backups/',
        '.user.ini', '.htaccess', '.well-known/', 'install.php', 'database_backup.sql',
    ];
}

function fp_update_is_protected(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    foreach (fp_update_protected() as $p) {
        if (substr($p, -1) === '/' ? strpos($rel . '/', $p) === 0 : $rel === $p) return true;
    }
    return false;
}

// ── Configuração (repositório GitHub) ───────────────────────────────────────
function fp_update_settings(): array {
    $f = __DIR__ . '/update_settings.php';
    $s = is_file($f) ? (require $f) : [];
    return array_merge(['github_repo' => '', 'github_token' => '', 'branch' => 'main'], is_array($s) ? $s : []);
}

function fp_update_save_settings(string $repo, string $branch, ?string $token): array {
    $repo = trim(preg_replace('~^https?://github\.com/~i', '', trim($repo)), "/ \t");
    $repo = preg_replace('~\.git$~', '', $repo);
    if ($repo !== '' && !preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo)) {
        return ['success' => false, 'message' => 'Repositório inválido. Use o formato usuario/repositorio.'];
    }
    $branch = trim($branch) ?: 'main';
    if (!preg_match('~^[A-Za-z0-9_./-]+$~', $branch)) return ['success' => false, 'message' => 'Branch inválida.'];
    $cur = fp_update_settings();
    $data = ['github_repo' => $repo, 'branch' => $branch, 'github_token' => $token === null ? $cur['github_token'] : trim($token)];
    $php = "<?php\n// Configuração do atualizador (privado — não vai para o GitHub).\nreturn " . var_export($data, true) . ";\n";
    $dest = __DIR__ . '/update_settings.php';
    $tmp = $dest . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $php) === false || !@rename($tmp, $dest)) {
        @unlink($tmp);
        return ['success' => false, 'message' => 'Sem permissão para gravar includes/update_settings.php.'];
    }
    @chmod($dest, 0640);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($dest, true);
    return ['success' => true, 'message' => 'Configuração salva.'];
}

// ── GitHub ──────────────────────────────────────────────────────────────────
function fp_github_request(string $url, array $accept = ['application/vnd.github+json'], ?string $saveTo = null): array {
    $s = fp_update_settings();
    $headers = ['Accept: ' . implode(', ', $accept), 'User-Agent: FinanceiroPro-Updater', 'X-GitHub-Api-Version: 2022-11-28'];
    if ($s['github_token'] !== '') $headers[] = 'Authorization: Bearer ' . $s['github_token'];
    $ch = curl_init($url);
    $fh = null;
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $saveTo ? 300 : 30,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    if ($saveTo) { $fh = fopen($saveTo, 'wb'); curl_setopt($ch, CURLOPT_FILE, $fh); }
    else curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) fclose($fh);
    return ['code' => $code, 'body' => $saveTo ? '' : (string)$body, 'error' => $err];
}

/** Consulta a versão mais recente: última release; sem releases, o arquivo VERSION da branch. */
function fp_update_check(): array {
    $s = fp_update_settings();
    $local = fp_local_version();
    if ($s['github_repo'] === '') {
        return ['success' => false, 'local' => $local, 'message' => 'Configure o repositório do GitHub para verificar atualizações (ou envie um pacote .zip).'];
    }
    $api = 'https://api.github.com/repos/' . $s['github_repo'];
    $r = fp_github_request("$api/releases/latest");
    if ($r['code'] === 200) {
        $rel = json_decode($r['body'], true) ?: [];
        $remote = ltrim((string)($rel['tag_name'] ?? ''), 'vV');
        $download = "$api/zipball/" . rawurlencode((string)($rel['tag_name'] ?? $s['branch']));
        foreach ($rel['assets'] ?? [] as $a) {
            if (preg_match('~\.zip$~i', $a['name'] ?? '')) { $download = $a['url']; break; } // pacote anexado à release
        }
        return ['success' => true, 'local' => $local, 'remote' => $remote, 'source' => 'release',
            'name' => $rel['name'] ?: ('v' . $remote), 'notes' => (string)($rel['body'] ?? ''),
            'published_at' => $rel['published_at'] ?? null, 'download' => $download,
            'update_available' => version_compare($remote, $local, '>')];
    }
    if ($r['code'] !== 404) {
        return ['success' => false, 'local' => $local, 'message' => fp_github_error($r)];
    }
    // Sem releases: usa a branch
    $v = fp_github_request("$api/contents/VERSION?ref=" . rawurlencode($s['branch']), ['application/vnd.github.raw']);
    if ($v['code'] !== 200) {
        return ['success' => false, 'local' => $local, 'message' => $v['code'] === 404
            ? 'Repositório, branch ou arquivo VERSION não encontrado (repositório privado precisa de token).'
            : fp_github_error($v)];
    }
    $remote = trim($v['body']);
    return ['success' => true, 'local' => $local, 'remote' => $remote, 'source' => 'branch',
        'name' => "Branch {$s['branch']}", 'notes' => '', 'published_at' => null,
        'download' => "$api/zipball/" . rawurlencode($s['branch']),
        'update_available' => version_compare($remote, $local, '>')];
}

function fp_github_error(array $r): string {
    if ($r['error']) return 'Falha de conexão com o GitHub: ' . $r['error'];
    $msg = json_decode($r['body'], true)['message'] ?? '';
    if ($r['code'] === 401) return 'Token do GitHub inválido.';
    if ($r['code'] === 403) return 'GitHub recusou o acesso (limite de requisições ou permissão). ' . $msg;
    return "GitHub respondeu HTTP {$r['code']}" . ($msg ? ": $msg" : '.');
}

// ── Pacote ──────────────────────────────────────────────────────────────────
function fp_update_prepare_work(): string {
    $w = fp_update_work();
    if (!is_dir($w) && !@mkdir($w, 0775, true)) throw new RuntimeException('Não foi possível criar temp/update.');
    return $w;
}

function fp_update_download(string $url): array {
    $s = fp_update_settings();
    $api = 'https://api.github.com/repos/' . $s['github_repo'] . '/';
    if ($s['github_repo'] === '' || strpos($url, $api) !== 0) {
        return ['success' => false, 'message' => 'Endereço de download não pertence ao repositório configurado.'];
    }
    $zip = fp_update_prepare_work() . '/package.zip';
    @unlink($zip);
    $r = fp_github_request($url, ['application/octet-stream', 'application/vnd.github+json'], $zip);
    if ($r['code'] !== 200 || !is_file($zip) || filesize($zip) < 1000) {
        @unlink($zip);
        return ['success' => false, 'message' => 'Falha ao baixar o pacote: ' . fp_github_error($r)];
    }
    return ['success' => true, 'message' => 'Pacote baixado (' . round(filesize($zip) / 1048576, 2) . ' MB).'];
}

function fp_update_receive_upload(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Falha no envio do arquivo (código ' . ($file['error'] ?? '?') . '). Verifique upload_max_filesize.'];
    }
    if (!preg_match('~\.zip$~i', $file['name'] ?? '')) return ['success' => false, 'message' => 'Envie um arquivo .zip.'];
    $zip = fp_update_prepare_work() . '/package.zip';
    @unlink($zip);
    if (!move_uploaded_file($file['tmp_name'], $zip)) return ['success' => false, 'message' => 'Não foi possível salvar o pacote enviado.'];
    return ['success' => true, 'message' => 'Pacote recebido (' . round(filesize($zip) / 1048576, 2) . ' MB).'];
}

function fp_rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($dir);
}

/** Extrai e valida o pacote; devolve a versão e o que vai mudar. */
function fp_update_inspect(): array {
    $work = fp_update_prepare_work();
    $zipPath = "$work/package.zip";
    if (!is_file($zipPath)) return ['success' => false, 'message' => 'Nenhum pacote para inspecionar.'];
    if (!class_exists('ZipArchive')) return ['success' => false, 'message' => 'Extensão PHP zip não está instalada.'];

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return ['success' => false, 'message' => 'Arquivo .zip inválido ou corrompido.'];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = str_replace('\\', '/', $zip->getNameIndex($i));
        if ($n === '' || $n[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $n) || strpos($n, ':') !== false) {
            $zip->close();
            return ['success' => false, 'message' => "Pacote rejeitado: caminho inseguro ($n)."];
        }
    }
    $stage = "$work/stage";
    fp_rrmdir($stage);
    @mkdir($stage, 0775, true);
    if (!$zip->extractTo($stage)) { $zip->close(); return ['success' => false, 'message' => 'Falha ao extrair o pacote.']; }
    $zip->close();

    // Raiz do sistema dentro do zip (o zip do GitHub tem uma pasta "usuario-repo-hash/")
    $root = null;
    foreach (array_merge([$stage], glob("$stage/*", GLOB_ONLYDIR) ?: [], glob("$stage/*/*", GLOB_ONLYDIR) ?: []) as $cand) {
        if (is_file("$cand/VERSION") && is_file("$cand/index.php")) { $root = $cand; break; }
    }
    if (!$root) return ['success' => false, 'message' => 'Pacote não parece ser do Financeiro Pro (VERSION/index.php não encontrados).'];
    foreach (FP_UPDATE_REQUIRED as $req) {
        if (!is_file("$root/$req")) return ['success' => false, 'message' => "Pacote incompleto: falta $req."];
    }

    $site = fp_update_root();
    $new = 0; $changed = 0; $skipped = 0; $same = 0;
    foreach (fp_update_files($root) as $rel) {
        if (fp_update_is_protected($rel)) { $skipped++; continue; }
        $dest = "$site/$rel";
        if (!is_file($dest)) $new++;
        elseif (sha1_file($dest) !== sha1_file("$root/$rel")) $changed++;
        else $same++;
    }
    $version = trim((string)file_get_contents("$root/VERSION"));
    $warnings = [];
    $lockNew = is_file("$root/composer.lock") ? sha1_file("$root/composer.lock") : null;
    $lockCur = is_file("$site/composer.lock") ? sha1_file("$site/composer.lock") : null;
    if ($lockNew && $lockNew !== $lockCur) {
        $warnings[] = 'As dependências (composer.lock) mudaram: após atualizar, rode "composer install --no-dev" no servidor.';
    }
    if (!is_file("$site/includes/config.php")) {
        $warnings[] = 'includes/config.php não existe nesta instalação: e-mails, push e backup em nuvem ficarão sem configuração '
                    . '(copie includes/config.example.php para includes/config.php e preencha).';
    }
    if (version_compare($version, fp_local_version(), '<')) {
        $warnings[] = "O pacote (v$version) é mais ANTIGO que a versão instalada (v" . fp_local_version() . ').';
    }
    file_put_contents("$work/stage_root.txt", $root);
    return ['success' => true, 'version' => $version, 'new' => $new, 'changed' => $changed, 'same' => $same,
        'protected' => $skipped, 'warnings' => $warnings,
        'message' => "Pacote v$version válido: $new novo(s), $changed alterado(s), $same igual(is)."];
}

function fp_update_files(string $root): array {
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) $out[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
    }
    sort($out, SORT_STRING);
    return $out;
}

/**
 * Aplica o pacote inspecionado. Primeiro grava todos os arquivos novos ao lado dos atuais
 * (*.fp-new); só então troca todos de uma vez (rename) — evita site "meio atualizado".
 */
function fp_update_apply(mysqli $conn): array {
    @set_time_limit(0);
    $work = fp_update_work();
    $root = is_file("$work/stage_root.txt") ? trim(file_get_contents("$work/stage_root.txt")) : '';
    if ($root === '' || strpos(realpath($root) ?: '', realpath($work)) !== 0 || !is_file("$root/VERSION")) {
        return ['success' => false, 'message' => 'Inspecione o pacote antes de aplicar.'];
    }
    $site = fp_update_root();
    $plan = [];
    foreach (fp_update_files($root) as $rel) {
        if (fp_update_is_protected($rel)) continue;
        $src = "$root/$rel"; $dest = "$site/$rel";
        if (is_file($dest) && sha1_file($dest) === sha1_file($src)) continue;
        $plan[$rel] = [$src, $dest];
    }

    // 1) Pré-voo: diretórios graváveis
    $problems = [];
    foreach ($plan as $rel => [$src, $dest]) {
        $d = dirname($dest);
        while (!is_dir($d)) $d = dirname($d);
        if (!is_writable($d)) $problems[$d] = true;
    }
    if ($problems) {
        return ['success' => false, 'message' => 'Sem permissão de escrita em: ' . implode(', ',
            array_map(fn($p) => substr($p, strlen($site)) ?: '/', array_keys($problems))) . '. Nada foi alterado.'];
    }

    // 2) Grava as cópias temporárias
    $staged = [];
    try {
        foreach ($plan as $rel => [$src, $dest]) {
            $dir = dirname($dest);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException("Não foi possível criar $dir");
            $tmp = "$dest.fp-new";
            if (!@copy($src, $tmp)) throw new RuntimeException("Falha ao gravar $rel");
            @chmod($tmp, 0644);
            $staged[$rel] = $tmp;
        }
    } catch (Throwable $e) {
        foreach ($staged as $tmp) @unlink($tmp);
        return ['success' => false, 'message' => $e->getMessage() . '. Nada foi alterado.'];
    }

    // 3) Troca atômica arquivo a arquivo (VERSION por último)
    $order = array_keys($staged);
    usort($order, fn($a, $b) => ($a === 'VERSION') <=> ($b === 'VERSION'));
    $done = 0; $failed = [];
    foreach ($order as $rel) {
        $dest = $plan[$rel][1];
        if (@rename($staged[$rel], $dest)) {
            $done++;
            if (function_exists('opcache_invalidate') && substr($dest, -4) === '.php') @opcache_invalidate($dest, true);
        } else { $failed[] = $rel; @unlink($staged[$rel]); }
    }
    if (function_exists('opcache_reset')) @opcache_reset();

    // 4) Migrações do banco
    $mig = fp_run_migrations($conn, $site);
    $version = fp_local_version();
    fp_log('update', (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('[Y-m-d H:i:s] ') . ($_SESSION['user_name'] ?? 'admin') . " atualizou para v$version: $done arquivo(s)" . ($failed ? '; falhas: ' . implode(', ', $failed) : '')
        . '; migrações: ' . (implode(', ', $mig['applied']) ?: 'nenhuma') . ($mig['success'] ? '' : ' — ' . $mig['message']) . "\n");

    fp_rrmdir("$work/stage");
    @unlink("$work/package.zip");
    @unlink("$work/stage_root.txt");

    if ($failed || !$mig['success']) {
        return ['success' => false, 'version' => $version, 'files' => $done,
            'message' => ($failed ? 'Não foi possível substituir: ' . implode(', ', $failed) . '. ' : '')
                . ($mig['success'] ? '' : $mig['message'])];
    }
    return ['success' => true, 'version' => $version, 'files' => $done, 'migrations' => $mig['applied'],
        'message' => "Sistema atualizado para v$version ($done arquivo(s)"
            . ($mig['applied'] ? ', migrações: ' . implode(', ', $mig['applied']) : '') . ').'];
}

/** Trava simples para impedir duas atualizações simultâneas. */
function fp_update_lock(bool $acquire): bool {
    $f = fp_update_prepare_work() . '/.lock';
    if (!$acquire) { @unlink($f); return true; }
    if (is_file($f) && time() - filemtime($f) < 900) return false;
    return (bool)@file_put_contents($f, (string)time());
}
