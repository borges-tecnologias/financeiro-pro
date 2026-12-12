<?php
/**
 * Financeiro Pro — Instalador web (MySQL ou MariaDB).
 *
 * Etapas: 1) requisitos e permissões · 2) banco de dados · 3) administrador · 4) instalação.
 * Depois de instalado (existe includes/db.php) este arquivo fica bloqueado; remova-o do servidor.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('America/Sao_Paulo');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

const FP_MIN_PHP = '8.1.0';
$ROOT = __DIR__;
$installed = is_file("$ROOT/includes/db.php");

session_name('fp_installer');
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$S = &$_SESSION;

// ─────────────────────────────── Utilitários ───────────────────────────────
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Bloco de comando com botão Copiar. */
function cmd(string $command): string {
    return '<div class="cmd group mt-2 flex items-stretch rounded-lg overflow-hidden border border-slate-700 bg-slate-950">'
        . '<code class="flex-1 px-3 py-2 text-xs text-emerald-300 font-mono whitespace-pre-wrap break-all">' . h($command) . '</code>'
        . '<button type="button" class="copy-btn shrink-0 px-3 bg-slate-800 hover:bg-indigo-600 text-slate-200 text-xs font-semibold transition-colors" data-copy="' . h($command) . '">'
        . '<i class="fa-regular fa-copy mr-1"></i>Copiar</button></div>';
}

function php_user(): string {
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $u = @posix_getpwuid(posix_geteuid());
        if (!empty($u['name'])) return $u['name'];
    }
    $w = getenv('USER') ?: getenv('APACHE_RUN_USER');
    return $w ?: 'www-data';
}

function can_shell(): bool {
    if (!function_exists('shell_exec')) return false;
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('shell_exec', $disabled, true);
}

function find_bin(array $names): ?string {
    if (!can_shell()) return null;
    foreach ($names as $n) {
        $p = trim((string)@shell_exec('command -v ' . escapeshellarg($n) . ' 2>/dev/null'));
        if ($p !== '') return $p;
    }
    return null;
}

/** Collation ideal conforme o servidor. */
function best_collation(bool $isMaria, string $version): string {
    if ($isMaria) return version_compare($version, '10.10', '>=') ? 'utf8mb4_uca1400_ai_ci' : 'utf8mb4_unicode_ci';
    return version_compare($version, '8.0', '>=') ? 'utf8mb4_0900_ai_ci' : 'utf8mb4_unicode_ci';
}

function db_connect(array $db, bool $withDb = true): mysqli {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $c = mysqli_init();
    $c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 8);
    $c->real_connect($db['host'], $db['user'], $db['pass'], $withDb ? $db['name'] : null,
        (int)$db['port'], $db['socket'] !== '' ? $db['socket'] : null);
    $c->set_charset('utf8mb4');
    return $c;
}

function server_info(mysqli $c): array {
    $v = (string)$c->query('SELECT VERSION()')->fetch_row()[0];
    $isMaria = stripos($v, 'mariadb') !== false;
    preg_match('/^(\d+\.\d+(\.\d+)?)/', $v, $m);
    return ['raw' => $v, 'maria' => $isMaria, 'version' => $m[1] ?? '0', 'label' => ($isMaria ? 'MariaDB ' : 'MySQL ') . ($m[1] ?? $v)];
}

function csrf_ok(): bool { return hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? '')); }

// ─────────────────────────────── Requisitos ───────────────────────────────
function requirements(string $root): array {
    $user = php_user();
    $items = [];
    $add = function (string $group, string $name, bool $ok, bool $required, string $detail = '', array $fix = []) use (&$items) {
        $items[] = compact('group', 'name', 'ok', 'required', 'detail', 'fix');
    };
    $phpv = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

    $add('PHP', 'PHP ' . FP_MIN_PHP . ' ou superior', version_compare(PHP_VERSION, FP_MIN_PHP, '>='), true, 'Atual: ' . PHP_VERSION,
        ['sudo apt install php8.3-fpm php8.3-cli']);

    $exts = [
        'mysqli' => [true, 'Conexão com MySQL/MariaDB'], 'mbstring' => [true, 'Textos UTF-8'],
        'json' => [true, 'APIs'], 'curl' => [true, 'Atualizador e notificações'], 'zip' => [true, 'Atualizador e anexos em lote'],
        'openssl' => [true, 'Notificações push e 2FA'], 'iconv' => [true, 'Nomes de anexos'],
        'gd' => [false, 'Imagens'], 'fileinfo' => [false, 'Tipo de arquivo'], 'intl' => [false, 'Formatação regional'],
    ];
    foreach ($exts as $e => [$req, $why]) {
        $pkg = $e === 'mysqli' ? 'mysql' : $e;
        $fix = in_array($e, ['json', 'openssl', 'iconv', 'fileinfo'], true) ? [] : ["sudo apt install php$phpv-$pkg && sudo systemctl restart php$phpv-fpm"];
        $add('Extensões PHP', $e, extension_loaded($e), $req, $why, $fix);
    }

    $vendor = is_file("$root/vendor/autoload.php");
    $add('Dependências', 'Bibliotecas do Composer (vendor/)', $vendor, true, $vendor ? 'Instaladas' : 'Necessárias para 2FA, e-mails, push e leitura de PDF',
        ['cd ' . escapeshellarg($root) . ' && sudo -u ' . $user . ' composer install --no-dev --optimize-autoloader',
         'curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer   # se o composer não existir']);

    $shell = can_shell();
    $add('Utilitários do servidor', 'shell_exec habilitado', $shell, false, 'Necessário para o backup completo',
        ['# Remova "shell_exec" de disable_functions no php.ini (ou no painel do servidor) e reinicie o PHP']);
    $dump = find_bin(['mariadb-dump', 'mysqldump']);
    $add('Utilitários do servidor', 'mysqldump / mariadb-dump', (bool)$dump, false, $dump ?: 'Backup do banco',
        ['sudo apt install mariadb-client   # ou: sudo apt install mysql-client']);
    $tar = find_bin(['tar']);
    $add('Utilitários do servidor', 'tar', (bool)$tar, false, $tar ?: 'Compactação do backup', ['sudo apt install tar']);

    $dirs = ['includes' => true, 'includes/logs' => true, 'includes/credentials' => true, 'envios' => true,
             'backups' => true, 'temp' => true, '.' => false];
    foreach ($dirs as $d => $req) {
        $path = $d === '.' ? $root : "$root/$d";
        if (!is_dir($path)) @mkdir($path, 0775, true);
        $ok = is_dir($path) && is_writable($path);
        $q = escapeshellarg($path);
        $add('Permissões de escrita', $d === '.' ? 'Pasta do sistema (atualizações)' : "$d/", $ok, $req,
            $ok ? 'Gravável' : ($d === '.' ? 'Necessário para o Admin → Atualizar' : 'Sem permissão de escrita'),
            $d === '.' ? ["sudo chown -R $user:$user $q && sudo find $q -type d -exec chmod 775 {} + && sudo find $q -type f -exec chmod 664 {} +"]
                       : ["sudo mkdir -p $q && sudo chown -R $user:$user $q && sudo chmod -R 775 $q"]);
    }
    return $items;
}

// ─────────────────────────────── Instalação ───────────────────────────────
function run_install(string $root, array $db, array $admin): array {
    $log = []; $warn = [];
    $step = function (string $msg) use (&$log) { $log[] = $msg; };

    // 1) Banco
    $c = db_connect($db, false);
    $info = server_info($c);
    $coll = best_collation($info['maria'], $info['version']);
    $name = $db['name'];
    if ($db['create']) {
        $c->query("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE $coll");
        $step("Banco `$name` pronto ({$info['label']}, $coll).");
    }
    $c->select_db($name);

    // 2) Estrutura
    $sql = (string)file_get_contents("$root/install/schema.sql");
    $sql = preg_replace('/^--.*$/m', '', $sql);
    $sql = str_replace('DEFAULT CHARSET=utf8mb4;', "DEFAULT CHARSET=utf8mb4 COLLATE=$coll;", $sql);
    $n = 0;
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
        $c->query($stmt);
        if (stripos($stmt, 'CREATE TABLE') === 0) $n++;
    }
    $step("Estrutura criada/verificada: $n tabelas.");

    // 3) Migrações (gatilhos do app)
    require_once "$root/includes/migrations.php";
    $mig = fp_run_migrations($c, $root);
    if ($mig['success']) {
        $step('Migrações aplicadas: ' . (implode(', ', $mig['applied']) ?: 'nenhuma pendente') . '.');
    } else {
        $warn[] = ['msg' => $mig['message'], 'cmds' => [
            'sudo mysql -e "SET GLOBAL log_bin_trust_function_creators = 1;"',
            'cd ' . escapeshellarg($root) . ' && php migrations/run.php',
            'sudo mysql -e "SET GLOBAL log_bin_trust_function_creators = 0;"',
        ], 'note' => 'O portal funciona normalmente; só a sincronização do app Android depende desses gatilhos. Rode os comandos abaixo no servidor:'];
    }

    // 4) Administrador
    $hash = password_hash($admin['pass'], PASSWORD_DEFAULT);
    $email = $admin['email'] !== '' ? $admin['email'] : null;
    $st = $c->prepare("INSERT INTO usuarios (username, name, password_hash, nivel, status, email) VALUES (?, ?, ?, 'administrador', 'ativo', ?)
        ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), nivel = 'administrador', status = 'ativo', email = VALUES(email)");
    $st->bind_param('ssss', $admin['user'], $admin['name'], $hash, $email);
    $st->execute();
    $step("Administrador “{$admin['user']}” criado.");

    if ($admin['debtors'] !== '') {
        $st = $c->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('debtor_names', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $st->bind_param('s', $admin['debtors']);
        $st->execute();
        $step('Responsáveis cadastrados: ' . $admin['debtors'] . '.');
    }

    // 5) Configuração privada
    if (!is_file("$root/includes/config.php") && is_file("$root/includes/config.example.php")) {
        $cfg = (string)file_get_contents("$root/includes/config.example.php");
        $cfg = preg_replace("/'app_url'\s*=>\s*'[^']*'/", "'app_url' => " . var_export($admin['url'], true), $cfg, 1);
        $cfg = preg_replace('~/\*\*.*?\*/\s*~s', "/** Configuração privada desta instalação (gerada pelo instalador). */\n", $cfg, 1);
        file_put_contents("$root/includes/config.php", $cfg);
        @chmod("$root/includes/config.php", 0640);
        $step('includes/config.php criado (SMTP, push e Google Drive podem ser preenchidos depois).');
    }

    // 6) Conexão (por último: a partir daqui o instalador fica bloqueado)
    $php = "<?php\n// Conexão com o banco ({$info['label']}) — gerado pelo instalador em " . date('d/m/Y H:i') . ". Arquivo privado.\n"
        . '$host = ' . var_export($db['host'], true) . ";\n"
        . '$port = ' . (int)$db['port'] . ";\n"
        . '$socket = ' . var_export($db['socket'] !== '' ? $db['socket'] : null, true) . ";\n"
        . '$user = ' . var_export($db['user'], true) . ";\n"
        . '$' . 'pass = ' . var_export($db['pass'], true) . ";\n"
        . '$dbname = ' . var_export($db['name'], true) . ";\n\n"
        . "\$conn = new mysqli(\$host, \$user, \$pass, \$dbname, \$port, \$socket);\n"
        . "if (\$conn->connect_error) {\n    error_log('Falha na ligação à base de dados: ' . \$conn->connect_error);\n"
        . "    die('Ocorreu um erro no servidor. Por favor, tente mais tarde.');\n}\n\$conn->set_charset('utf8mb4');\n";
    if (file_put_contents("$root/includes/db.php", $php) === false) throw new RuntimeException('Não foi possível gravar includes/db.php.');
    @chmod("$root/includes/db.php", 0640);
    $step('includes/db.php criado.');

    return ['log' => $log, 'warn' => $warn, 'server' => $info['label']];
}

// ─────────────────────────────── Controlador ───────────────────────────────
$error = null; $notice = null; $result = null;
$step = max(1, min(4, (int)($_GET['step'] ?? 1)));
$reqs = $installed ? [] : requirements($ROOT);
$reqOk = !array_filter($reqs, fn($r) => $r['required'] && !$r['ok']);
if (!$reqOk && $step > 1) $step = 1;
if ($step >= 3 && empty($S['db'])) $step = 2;
if ($step >= 4 && empty($S['admin'])) $step = 3;

if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Sessão expirada. Recarregue a página.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'db') {
                $db = [
                    'engine' => ($_POST['engine'] ?? 'mariadb') === 'mysql' ? 'mysql' : 'mariadb',
                    'host' => trim((string)($_POST['host'] ?? 'localhost')) ?: 'localhost',
                    'port' => (int)($_POST['port'] ?? 3306) ?: 3306,
                    'socket' => trim((string)($_POST['socket'] ?? '')),
                    'name' => trim((string)($_POST['name'] ?? '')),
                    'user' => trim((string)($_POST['user'] ?? '')),
                    'pass' => (string)($_POST['pass'] ?? ''),
                    'create' => !empty($_POST['create']),
                ];
                $S['db_form'] = array_diff_key($db, ['pass' => 1]);
                if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db['name'])) throw new RuntimeException('Nome do banco inválido (use letras, números e _).');
                if (!preg_match('/^[A-Za-z0-9_.\-:\[\]]+$/', $db['host'])) throw new RuntimeException('Servidor inválido.');
                if ($db['user'] === '') throw new RuntimeException('Informe o usuário do banco.');
                if ($db['socket'] !== '' && !preg_match('~^/[\w./-]+$~', $db['socket'])) throw new RuntimeException('Caminho do socket inválido.');

                $c = db_connect($db, false);
                $info = server_info($c);
                $exists = (bool)$c->query("SHOW DATABASES LIKE '" . $c->real_escape_string($db['name']) . "'")->num_rows;
                if (!$exists && !$db['create']) throw new RuntimeException("O banco “{$db['name']}” não existe. Marque “Criar o banco” ou crie-o no painel do servidor.");
                if ($exists) {
                    $c->select_db($db['name']);
                    $tables = (int)$c->query('SHOW TABLES')->num_rows;
                } else {
                    $c->query("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4");
                    $c->query("DROP DATABASE `{$db['name']}`"); // apenas testa a permissão
                    $tables = 0;
                }
                $min = $info['maria'] ? '10.3' : '5.7';
                if (version_compare($info['version'], $min, '<')) throw new RuntimeException("{$info['label']} é antigo demais (mínimo " . ($info['maria'] ? 'MariaDB' : 'MySQL') . " $min).");
                $S['db'] = $db;
                $S['db_info'] = $info + ['tables' => $tables, 'collation' => best_collation($info['maria'], $info['version'])];
                header('Location: ?step=3'); exit;
            }
            if ($action === 'admin') {
                $a = [
                    'name' => trim((string)($_POST['admin_name'] ?? '')),
                    'user' => trim((string)($_POST['admin_user'] ?? '')),
                    'email' => trim((string)($_POST['admin_email'] ?? '')),
                    'pass' => (string)($_POST['admin_pass'] ?? ''),
                    'pass2' => (string)($_POST['admin_pass2'] ?? ''),
                    'url' => rtrim(trim((string)($_POST['app_url'] ?? '')), '/'),
                    'debtors' => implode(',', array_filter(array_map('trim', explode(',', (string)($_POST['debtors'] ?? ''))))),
                ];
                $S['admin_form'] = array_diff_key($a, ['pass' => 1, 'pass2' => 1]);
                if ($a['name'] === '') throw new RuntimeException('Informe o nome do administrador.');
                if (!preg_match('/^[A-Za-z0-9_.\-]{3,50}$/', $a['user'])) throw new RuntimeException('Usuário inválido: 3 a 50 caracteres (letras, números, ponto, hífen ou _).');
                if ($a['email'] !== '' && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('E-mail inválido.');
                if (strlen($a['pass']) < 8) throw new RuntimeException('A senha precisa ter pelo menos 8 caracteres.');
                if (!preg_match('/[A-Za-z]/', $a['pass']) || !preg_match('/\d/', $a['pass'])) throw new RuntimeException('Use letras e números na senha.');
                if ($a['pass'] !== $a['pass2']) throw new RuntimeException('As senhas não conferem.');
                if ($a['url'] !== '' && !filter_var($a['url'], FILTER_VALIDATE_URL)) throw new RuntimeException('Endereço do sistema inválido.');
                unset($a['pass2']);
                $S['admin'] = $a;
                header('Location: ?step=4'); exit;
            }
            if ($action === 'install' && !empty($S['db']) && !empty($S['admin'])) {
                @set_time_limit(300);
                $result = run_install($ROOT, $S['db'], $S['admin']);
                $result['admin_user'] = $S['admin']['user'];
                $result['url'] = $S['admin']['url'];
                $result['self_removed'] = @unlink(__FILE__);
                $_SESSION = [];
                session_destroy();
                $installed = true;
            }
        } catch (mysqli_sql_exception $e) {
            $code = $e->getCode();
            $error = match (true) {
                $code === 1045 => 'Usuário ou senha do banco incorretos.',
                $code === 2002 || $code === 2005 => 'Não foi possível conectar ao servidor do banco (verifique servidor, porta ou socket).',
                $code === 1044 || $code === 1142 => 'O usuário do banco não tem permissão para esta operação: ' . $e->getMessage(),
                default => 'Erro do banco: ' . $e->getMessage(),
            };
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$dbf = ($S['db_form'] ?? []) + ['engine' => 'mariadb', 'host' => 'localhost', 'port' => 3306, 'socket' => '', 'name' => 'financeiro', 'user' => '', 'create' => true];
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http';
$guessUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$adf = ($S['admin_form'] ?? []) + ['name' => '', 'user' => 'admin', 'email' => '', 'url' => $guessUrl, 'debtors' => 'Familia'];
$labels = [1 => 'Requisitos', 2 => 'Banco de dados', 3 => 'Administrador', 4 => 'Instalar'];
$input = 'w-full px-3 py-2.5 bg-slate-900 border border-slate-700 rounded-lg text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Instalação · Financeiro Pro</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>body{font-family:Inter,system-ui,sans-serif}</style>
</head>
<body class="bg-slate-950 text-slate-300 min-h-screen bg-[radial-gradient(ellipse_at_top,_rgba(79,70,229,.18),_transparent_60%)]">
<div class="max-w-3xl mx-auto px-4 py-10">
    <div class="flex items-center gap-3 mb-8">
        <span class="w-11 h-11 rounded-xl bg-gradient-to-br from-indigo-600 to-purple-700 inline-flex items-center justify-center"><i class="fa-solid fa-chart-line text-white"></i></span>
        <div>
            <h1 class="text-2xl font-extrabold text-white">Financeiro Pro</h1>
            <p class="text-sm text-slate-400">Instalação<?php echo is_file("$ROOT/VERSION") ? ' · v' . h(trim((string)file_get_contents("$ROOT/VERSION"))) : ''; ?></p>
        </div>
    </div>

<?php if ($installed && $result): /* ───── Concluído ───── */ ?>
    <div class="bg-slate-900/80 border border-slate-800 rounded-2xl p-6 sm:p-8 shadow-2xl">
        <div class="flex items-center gap-3"><i class="fa-solid fa-circle-check text-3xl text-emerald-400"></i>
            <div><h2 class="text-xl font-bold text-white">Instalação concluída!</h2><p class="text-sm text-slate-400"><?php echo h($result['server']); ?></p></div></div>
        <ul class="mt-6 space-y-2 text-sm">
            <?php foreach ($result['log'] as $l): ?><li class="flex gap-2"><i class="fa-solid fa-check text-emerald-400 mt-1"></i><span><?php echo h($l); ?></span></li><?php endforeach; ?>
        </ul>
        <?php foreach ($result['warn'] as $w): ?>
            <div class="mt-6 p-4 rounded-xl bg-amber-500/10 border border-amber-500/40 text-sm">
                <p class="font-semibold text-amber-300"><i class="fa-solid fa-triangle-exclamation mr-1"></i><?php echo h($w['msg']); ?></p>
                <p class="text-slate-300 mt-2"><?php echo h($w['note']); ?></p>
                <?php foreach ($w['cmds'] as $cm) echo cmd($cm); ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$result['self_removed']): ?>
            <div class="mt-6 p-4 rounded-xl bg-red-500/10 border border-red-500/40 text-sm">
                <p class="font-semibold text-red-300"><i class="fa-solid fa-shield-halved mr-1"></i>Por segurança, remova o instalador do servidor:</p>
                <?php echo cmd('sudo rm ' . escapeshellarg(__FILE__)); ?>
            </div>
        <?php else: ?>
            <p class="mt-6 text-sm text-slate-400"><i class="fa-solid fa-shield-halved text-emerald-400 mr-1"></i>O instalador foi removido automaticamente.</p>
        <?php endif; ?>
        <div class="mt-6 p-4 rounded-xl bg-slate-800/60 border border-slate-700 text-sm text-slate-300">
            <p class="font-semibold text-white mb-1">Próximos passos</p>
            <ul class="list-disc ml-5 space-y-1">
                <li>Entre como <b><?php echo h($result['admin_user']); ?></b> e ative o 2FA no primeiro acesso.</li>
                <li>Preencha SMTP, chaves de push e Google Drive em <code>includes/config.php</code> (opcional).</li>
                <li>Agende os relatórios e lembretes no cron (veja o README.md).</li>
            </ul>
        </div>
        <a href="<?php echo h(($result['url'] ?: '.') . '/login.php'); ?>" class="mt-6 inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-5 rounded-xl">Ir para o login <i class="fa-solid fa-arrow-right"></i></a>
    </div>

<?php elseif ($installed): /* ───── Bloqueado ───── */ ?>
    <div class="bg-slate-900/80 border border-slate-800 rounded-2xl p-6 sm:p-8 shadow-2xl">
        <h2 class="text-xl font-bold text-white flex items-center gap-2"><i class="fa-solid fa-lock text-indigo-400"></i> O sistema já está instalado</h2>
        <p class="text-sm text-slate-400 mt-2">O arquivo <code>includes/db.php</code> já existe, então o instalador está bloqueado. Para atualizar use <b>Admin → Atualizar</b>.</p>
        <p class="text-sm text-slate-300 mt-5">Recomendado: remova este arquivo do servidor (na pasta do sistema):</p>
        <?php echo cmd('sudo rm install.php'); ?>
        <a href="login.php" class="mt-6 inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-5 rounded-xl">Ir para o login <i class="fa-solid fa-arrow-right"></i></a>
    </div>

<?php else: /* ───── Assistente ───── */ ?>
    <ol class="grid grid-cols-4 gap-2 mb-6">
        <?php foreach ($labels as $n => $l): $cur = $n === $step; $done = $n < $step; ?>
            <li class="flex flex-col items-center gap-1.5 text-center">
                <span class="w-9 h-9 rounded-full inline-flex items-center justify-center text-sm font-bold <?php echo $cur ? 'bg-indigo-600 text-white ring-4 ring-indigo-600/30' : ($done ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-500'); ?>">
                    <?php echo $done ? '<i class="fa-solid fa-check"></i>' : $n; ?></span>
                <span class="text-xs <?php echo $cur ? 'text-white font-semibold' : 'text-slate-500'; ?>"><?php echo $l; ?></span>
            </li>
        <?php endforeach; ?>
    </ol>

    <?php if ($error): ?>
        <div class="mb-5 p-4 rounded-xl bg-red-500/10 border border-red-500/40 text-red-200 text-sm"><i class="fa-solid fa-circle-xmark mr-1"></i><?php echo h($error); ?></div>
    <?php endif; ?>

    <div class="bg-slate-900/80 border border-slate-800 rounded-2xl p-6 sm:p-8 shadow-2xl">
    <?php if ($step === 1): /* ───── 1. Requisitos ───── */ ?>
        <h2 class="text-xl font-bold text-white">Verificação do servidor</h2>
        <p class="text-sm text-slate-400 mt-1">PHP em execução como <b class="text-slate-200"><?php echo h(php_user()); ?></b>. Itens obrigatórios precisam estar OK para continuar.</p>
        <?php $groups = []; foreach ($reqs as $r) $groups[$r['group']][] = $r; ?>
        <?php foreach ($groups as $g => $list): ?>
            <h3 class="mt-6 mb-2 text-xs font-bold uppercase tracking-wider text-slate-500"><?php echo h($g); ?></h3>
            <ul class="divide-y divide-slate-800 border border-slate-800 rounded-xl overflow-hidden">
            <?php foreach ($list as $r): ?>
                <li class="px-4 py-3 bg-slate-900">
                    <div class="flex items-center gap-3">
                        <?php if ($r['ok']): ?><i class="fa-solid fa-circle-check text-emerald-400"></i>
                        <?php elseif ($r['required']): ?><i class="fa-solid fa-circle-xmark text-red-400"></i>
                        <?php else: ?><i class="fa-solid fa-triangle-exclamation text-amber-400"></i><?php endif; ?>
                        <span class="flex-1 text-sm text-white"><?php echo h($r['name']); ?>
                            <?php if (!$r['required']): ?><span class="ml-1 text-[10px] uppercase font-bold text-slate-500">recomendado</span><?php endif; ?></span>
                        <span class="text-xs text-slate-500 text-right"><?php echo h($r['detail']); ?></span>
                    </div>
                    <?php if (!$r['ok'] && $r['fix']): ?>
                        <div class="mt-2 pl-7"><p class="text-xs text-slate-400">Para corrigir, rode no servidor:</p>
                            <?php foreach ($r['fix'] as $f) echo cmd($f); ?></div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
        <div class="mt-8 flex justify-between gap-3">
            <a href="?step=1" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold"><i class="fa-solid fa-rotate mr-1"></i>Verificar novamente</a>
            <?php if ($reqOk): ?>
                <a href="?step=2" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">Continuar <i class="fa-solid fa-arrow-right ml-1"></i></a>
            <?php else: ?>
                <span class="px-5 py-2.5 rounded-xl bg-slate-800 text-slate-500 font-bold cursor-not-allowed">Corrija os itens obrigatórios</span>
            <?php endif; ?>
        </div>

    <?php elseif ($step === 2): /* ───── 2. Banco ───── */ ?>
        <h2 class="text-xl font-bold text-white">Banco de dados</h2>
        <p class="text-sm text-slate-400 mt-1">Escolha o servidor de banco e informe o acesso. A conexão é testada antes de continuar.</p>
        <form method="post" action="?step=2" class="mt-6 space-y-5" autocomplete="off">
            <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>"><input type="hidden" name="action" value="db">
            <div class="grid grid-cols-2 gap-3">
                <?php foreach (['mariadb' => ['MariaDB', 'fa-solid fa-fish', '10.3 ou superior'], 'mysql' => ['MySQL', 'fa-solid fa-database', '5.7 ou 8.x']] as $k => [$lbl, $ic, $ver]): ?>
                    <label class="engine cursor-pointer rounded-xl border-2 p-4 flex items-center gap-3 transition-colors <?php echo $dbf['engine'] === $k ? 'border-indigo-500 bg-indigo-500/10' : 'border-slate-700 hover:border-slate-500'; ?>">
                        <input type="radio" name="engine" value="<?php echo $k; ?>" class="sr-only" <?php echo $dbf['engine'] === $k ? 'checked' : ''; ?>>
                        <i class="<?php echo $ic; ?> text-2xl <?php echo $k === 'mariadb' ? 'text-sky-400' : 'text-orange-400'; ?>"></i>
                        <span><span class="block font-bold text-white"><?php echo $lbl; ?></span><span class="block text-xs text-slate-400"><?php echo $ver; ?></span></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div class="col-span-2"><label class="block text-xs font-semibold text-slate-400 mb-1">Servidor</label><input name="host" value="<?php echo h($dbf['host']); ?>" class="<?php echo $input; ?>"></div>
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Porta</label><input name="port" type="number" value="<?php echo h($dbf['port']); ?>" class="<?php echo $input; ?>"></div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Nome do banco</label><input name="name" value="<?php echo h($dbf['name']); ?>" required class="<?php echo $input; ?>"></div>
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Usuário do banco</label><input name="user" value="<?php echo h($dbf['user']); ?>" required class="<?php echo $input; ?>"></div>
            </div>
            <div><label class="block text-xs font-semibold text-slate-400 mb-1">Senha do banco</label><input name="pass" type="password" autocomplete="new-password" class="<?php echo $input; ?>"></div>
            <details class="text-sm"><summary class="cursor-pointer text-slate-400 hover:text-white">Avançado: socket Unix</summary>
                <input name="socket" value="<?php echo h($dbf['socket']); ?>" placeholder="/var/run/mysqld/mysqld.sock (opcional)" class="mt-2 <?php echo $input; ?>"></details>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="create" value="1" <?php echo $dbf['create'] ? 'checked' : ''; ?> class="w-4 h-4 accent-indigo-500"> Criar o banco se ainda não existir</label>
            <div class="p-3 rounded-lg bg-slate-800/60 border border-slate-700 text-xs text-slate-400">
                Ainda não tem usuário de banco? No servidor (como root):
                <?php echo cmd("sudo mysql -e \"CREATE DATABASE IF NOT EXISTS financeiro CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'financeiro'@'localhost' IDENTIFIED BY 'TroqueEstaSenha'; GRANT ALL PRIVILEGES ON financeiro.* TO 'financeiro'@'localhost'; FLUSH PRIVILEGES;\""); ?>
            </div>
            <div class="flex justify-between gap-3 pt-2">
                <a href="?step=1" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold"><i class="fa-solid fa-arrow-left mr-1"></i>Voltar</a>
                <button class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold"><i class="fa-solid fa-plug mr-1"></i>Testar e continuar</button>
            </div>
        </form>

    <?php elseif ($step === 3): /* ───── 3. Administrador ───── */ $di = $S['db_info']; ?>
        <div class="mb-6 p-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-sm text-emerald-200">
            <i class="fa-solid fa-circle-check mr-1"></i>Conectado: <b><?php echo h($di['label']); ?></b> · banco <b><?php echo h($S['db']['name']); ?></b>
            <?php if (($S['db']['engine'] === 'mysql') === $di['maria']): ?>
                <span class="block text-xs text-amber-300 mt-1">Você escolheu <?php echo $S['db']['engine'] === 'mysql' ? 'MySQL' : 'MariaDB'; ?>, mas o servidor é <?php echo h($di['label']); ?> — a instalação será ajustada automaticamente.</span>
            <?php endif; ?>
            <?php if ($di['tables'] > 0): ?><span class="block text-xs text-amber-300 mt-1">O banco já tem <?php echo (int)$di['tables']; ?> tabela(s): nada será apagado, só o que falta será criado.</span><?php endif; ?>
        </div>
        <h2 class="text-xl font-bold text-white">Administrador</h2>
        <p class="text-sm text-slate-400 mt-1">Conta com acesso total, inclusive ao Painel Admin.</p>
        <form method="post" action="?step=3" class="mt-6 space-y-5" autocomplete="off">
            <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>"><input type="hidden" name="action" value="admin">
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Nome completo</label><input name="admin_name" value="<?php echo h($adf['name']); ?>" required class="<?php echo $input; ?>"></div>
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Usuário de acesso</label><input name="admin_user" value="<?php echo h($adf['user']); ?>" required pattern="[A-Za-z0-9_.\-]{3,50}" class="<?php echo $input; ?>"></div>
            </div>
            <div><label class="block text-xs font-semibold text-slate-400 mb-1">E-mail (alertas de vencimento)</label><input name="admin_email" type="email" value="<?php echo h($adf['email']); ?>" placeholder="opcional" class="<?php echo $input; ?>"></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Senha</label>
                    <div class="relative"><input id="p1" name="admin_pass" type="password" required minlength="8" autocomplete="new-password" class="<?php echo $input; ?> pr-10">
                    <button type="button" class="toggle-pass absolute right-3 top-2.5 text-slate-500 hover:text-white" data-target="p1"><i class="fa-solid fa-eye"></i></button></div>
                    <div class="mt-2 h-1.5 rounded bg-slate-800 overflow-hidden"><div id="strength" class="h-full w-0 transition-all"></div></div>
                    <p id="strength-label" class="text-[11px] text-slate-500 mt-1">Mínimo 8 caracteres, com letras e números.</p></div>
                <div><label class="block text-xs font-semibold text-slate-400 mb-1">Confirmar senha</label><input id="p2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password" class="<?php echo $input; ?>">
                    <p id="match" class="text-[11px] mt-1"></p></div>
            </div>
            <div><label class="block text-xs font-semibold text-slate-400 mb-1">Endereço do sistema</label><input name="app_url" value="<?php echo h($adf['url']); ?>" class="<?php echo $input; ?>"></div>
            <div><label class="block text-xs font-semibold text-slate-400 mb-1">Responsáveis pelos gastos (separados por vírgula)</label><input name="debtors" value="<?php echo h($adf['debtors']); ?>" placeholder="Ex.: Maria,João,Familia" class="<?php echo $input; ?>">
                <p class="text-[11px] text-slate-500 mt-1">Pode ser alterado depois em Configurações.</p></div>
            <div class="flex justify-between gap-3 pt-2">
                <a href="?step=2" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold"><i class="fa-solid fa-arrow-left mr-1"></i>Voltar</a>
                <button class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">Continuar <i class="fa-solid fa-arrow-right ml-1"></i></button>
            </div>
        </form>

    <?php else: /* ───── 4. Revisão e instalação ───── */ $db = $S['db']; $a = $S['admin']; $di = $S['db_info']; ?>
        <h2 class="text-xl font-bold text-white">Pronto para instalar</h2>
        <p class="text-sm text-slate-400 mt-1">Confira os dados abaixo.</p>
        <dl class="mt-6 grid grid-cols-3 gap-x-4 gap-y-3 text-sm">
            <dt class="text-slate-500">Banco</dt><dd class="col-span-2 text-white"><?php echo h($di['label']); ?> · <?php echo h($db['user'] . '@' . $db['host'] . ':' . $db['port']); ?> · <b><?php echo h($db['name']); ?></b></dd>
            <dt class="text-slate-500">Collation</dt><dd class="col-span-2 text-white font-mono text-xs"><?php echo h($di['collation']); ?></dd>
            <dt class="text-slate-500">Administrador</dt><dd class="col-span-2 text-white"><?php echo h($a['name']); ?> (<b><?php echo h($a['user']); ?></b>)<?php echo $a['email'] ? ' · ' . h($a['email']) : ''; ?></dd>
            <dt class="text-slate-500">Endereço</dt><dd class="col-span-2 text-white"><?php echo h($a['url'] ?: '—'); ?></dd>
            <dt class="text-slate-500">Responsáveis</dt><dd class="col-span-2 text-white"><?php echo h($a['debtors'] ?: '—'); ?></dd>
        </dl>
        <div class="mt-6 p-3 rounded-lg bg-slate-800/60 border border-slate-700 text-xs text-slate-400">
            Serão criados: estrutura do banco, gatilhos de sincronização do app, o administrador, <code>includes/config.php</code> e por último <code>includes/db.php</code> (que bloqueia este instalador).
        </div>
        <form method="post" action="?step=4" class="mt-6 flex justify-between gap-3" id="install-form">
            <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf']); ?>"><input type="hidden" name="action" value="install">
            <a href="?step=3" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold"><i class="fa-solid fa-arrow-left mr-1"></i>Voltar</a>
            <button id="install-btn" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold"><i class="fa-solid fa-rocket mr-1"></i>Instalar agora</button>
        </form>
    <?php endif; ?>
    </div>
<?php endif; ?>
    <p class="text-center text-xs text-slate-600 mt-8">Financeiro Pro · instalador</p>
</div>

<script>
// Copiar comandos (funciona também sem HTTPS)
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.copy-btn');
    if (!btn) return;
    const text = btn.dataset.copy;
    let ok = false;
    try { await navigator.clipboard.writeText(text); ok = true; } catch (_) {
        const ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); try { ok = document.execCommand('copy'); } catch (_) {} ta.remove();
    }
    const old = btn.innerHTML;
    btn.innerHTML = ok ? '<i class="fa-solid fa-check mr-1"></i>Copiado' : 'Selecione e copie';
    btn.classList.toggle('bg-emerald-600', ok);
    setTimeout(() => { btn.innerHTML = old; btn.classList.remove('bg-emerald-600'); }, 1800);
});
// Seleção do banco
document.querySelectorAll('.engine input').forEach((r) => r.addEventListener('change', () => {
    document.querySelectorAll('.engine').forEach((l) => {
        const on = l.querySelector('input').checked;
        l.classList.toggle('border-indigo-500', on); l.classList.toggle('bg-indigo-500/10', on); l.classList.toggle('border-slate-700', !on);
    });
}));
// Senha: mostrar, força e confirmação
document.querySelectorAll('.toggle-pass').forEach((b) => b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.target); i.type = i.type === 'password' ? 'text' : 'password';
    b.innerHTML = i.type === 'password' ? '<i class="fa-solid fa-eye"></i>' : '<i class="fa-solid fa-eye-slash"></i>';
}));
const p1 = document.getElementById('p1'), p2 = document.getElementById('p2');
function rate() {
    if (!p1) return;
    const v = p1.value; let s = 0;
    if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
    const lv = [['0%', '', 'Mínimo 8 caracteres, com letras e números.'], ['25%', 'bg-red-500', 'Fraca'], ['45%', 'bg-orange-500', 'Razoável'],
                ['65%', 'bg-yellow-500', 'Boa'], ['85%', 'bg-lime-500', 'Forte'], ['100%', 'bg-emerald-500', 'Muito forte']][v ? Math.max(1, s) : 0];
    const bar = document.getElementById('strength'); bar.style.width = lv[0]; bar.className = 'h-full transition-all ' + lv[1];
    document.getElementById('strength-label').textContent = lv[2];
    const m = document.getElementById('match');
    if (p2.value) { const ok = p1.value === p2.value; m.textContent = ok ? 'As senhas conferem.' : 'As senhas não conferem.'; m.className = 'text-[11px] mt-1 ' + (ok ? 'text-emerald-400' : 'text-red-400'); }
    else m.textContent = '';
}
p1 && p1.addEventListener('input', rate); p2 && p2.addEventListener('input', rate);
// Evita duplo envio
document.getElementById('install-form')?.addEventListener('submit', () => {
    const b = document.getElementById('install-btn'); b.disabled = true; b.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i>Instalando…';
});
</script>
</body>
</html>
