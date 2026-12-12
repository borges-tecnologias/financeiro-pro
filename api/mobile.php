<?php
/**
 * Financeiro Pro — API do aplicativo Android (v1)
 *
 * Autenticação: token Bearer emitido no login (usuário + senha + 2FA quando ativo).
 * Sincronização: pull incremental por (updated_at_sync, id) + tombstones; push com
 * resolução de conflitos "última escrita vence" usando o relógio do servidor.
 *
 *   POST ?op=login     {username, password, otp?, device?}
 *   POST ?op=logout
 *   GET  ?op=me
 *   POST ?op=pull      {cursors:{tabela:"ts|id"}, tomb:int, limit?}
 *   POST ?op=push      {ops:[{table, uuid, op:"upsert"|"delete", data, base, modified_at}]}
 *   GET  ?op=file&path=../envios/...
 *   POST ?op=upload    multipart: table, uuid, kind (receipt|file|boleto), file
 */
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/security.php';
ini_set('error_log', fp_log_path('mobile_api'));
require_once __DIR__ . '/../includes/install_guard.php';
require_once __DIR__ . '/../includes/db.php';
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
fp_send_security_headers();

const API_VERSION = 1;
const TOKEN_DAYS = 365;
const PAGE_LIMIT = 1500;

/* ─────────────────────────── Configuração das tabelas ───────────────────────────
 * Tipos: s=texto, d=data (Y-m-d), f=decimal, i=inteiro, b=booleano(0/1),
 *        r=somente leitura (servidor), ref:<tabela>=referência por uuid
 */
const TABLES = [
    'categories' => [
        'cols' => ['name' => 's', 'color' => 's'],
        'required' => ['name'], 'unique' => ['name'],
    ],
    'credit_cards' => [
        'cols' => ['bank_name' => 's', 'card_brand' => 's'],
        'required' => ['bank_name'],
    ],
    'invoices' => [
        'cols' => ['vendor' => 's', 'invoice_number' => 's', 'invoice_date' => 'd', 'status' => 's',
                   'amount' => 'f', 'devedor' => 's', 'payment_date' => 'd', 'status_manual' => 'b',
                   'file_path' => 'r', 'receipt_path' => 'r', 'boleto_path' => 'r', 'upload_date' => 'r'],
        'required' => ['vendor', 'invoice_date', 'amount'],
        'enums' => ['status' => ['pago', 'pendente', 'vencido', 'a-vencer']],
    ],
    'card_transactions' => [
        'cols' => ['card_id' => 'ref:credit_cards', 'purchase_id' => 'r', 'transaction_date' => 'd',
                   'establishment' => 's', 'description' => 's', 'devedor' => 's', 'details' => 's',
                   'amount' => 'f', 'statement_month' => 'i', 'statement_year' => 'i',
                   'category_id' => 'ref:categories'],
        'required' => ['card_id', 'transaction_date', 'establishment', 'amount'],
        'period' => ['transaction_date', 'statement_month', 'statement_year'],
        'trash' => 'card_transactions_trash',
    ],
    'account_transactions' => [
        'cols' => ['transaction_date' => 'd', 'establishment' => 's', 'devedor' => 's', 'amount' => 'f',
                   'transaction_month' => 'i', 'transaction_year' => 'i', 'status' => 's',
                   'category_id' => 'ref:categories'],
        'required' => ['transaction_date', 'establishment', 'amount'],
        'period' => ['transaction_date', 'transaction_month', 'transaction_year'],
        'enums' => ['status' => ['pago', 'pendente', 'não pago']],
        'trash' => 'account_transactions_trash',
    ],
    'revenues' => [
        'cols' => ['transaction_date' => 'd', 'establishment' => 's', 'debtor' => 's', 'amount' => 'f',
                   'is_salary' => 'b', 'status' => 's', 'receipt_path' => 'r',
                   'transaction_month' => 'i', 'transaction_year' => 'i', 'category_id' => 'ref:categories'],
        'required' => ['transaction_date', 'establishment', 'amount'],
        'period' => ['transaction_date', 'transaction_month', 'transaction_year'],
        'enums' => ['status' => ['recebido', 'a receber']],
    ],
    'expenses' => [
        'cols' => ['transaction_date' => 'd', 'establishment' => 's', 'debtor' => 's', 'amount' => 'f',
                   'status' => 's', 'receipt_path' => 'r', 'transaction_month' => 'i',
                   'transaction_year' => 'i', 'category_id' => 'ref:categories'],
        'required' => ['transaction_date', 'establishment', 'amount'],
        'period' => ['transaction_date', 'transaction_month', 'transaction_year'],
        'enums' => ['status' => ['pago', 'pendente', 'vencido']],
        'trash' => 'expenses_trash',
    ],
    'loans' => [
        'cols' => ['loan_date' => 'd', 'description' => 's', 'lender' => 's', 'borrower' => 's',
                   'amount' => 'f', 'status' => 's', 'due_date' => 'd', 'loan_month' => 'i', 'loan_year' => 'i'],
        'required' => ['loan_date', 'description', 'amount'],
        'period' => ['loan_date', 'loan_month', 'loan_year'],
        'enums' => ['status' => ['ativo', 'pago', 'atrasado']],
    ],
    'salaries' => [
        'cols' => ['debtor_name' => 's', 'salary_amount' => 'f', 'salary_month' => 'i', 'salary_year' => 'i'],
        'required' => ['debtor_name', 'salary_amount', 'salary_month', 'salary_year'],
        'unique' => ['debtor_name', 'salary_month', 'salary_year'],
    ],
    'category_budgets' => [
        'cols' => ['category_id' => 'ref:categories', 'amount' => 'f'],
        'required' => ['category_id', 'amount'], 'unique' => ['category_id'],
    ],
    'category_rules' => [
        'cols' => ['keyword' => 's', 'category_id' => 'ref:categories'],
        'required' => ['keyword', 'category_id'], 'unique' => ['keyword'],
    ],
];
// Ordem de aplicação do push (referenciados primeiro)
const PUSH_ORDER = ['categories', 'credit_cards', 'category_budgets', 'category_rules', 'invoices',
                    'card_transactions', 'account_transactions', 'revenues', 'expenses', 'loans', 'salaries'];

/* ─────────────────────────────── Utilitários ─────────────────────────────── */
function out(array $data, int $code = 200): void
{
    http_response_code($code);
    $data['server_time'] = (int) round(microtime(true) * 1000);
    $data['api_version'] = API_VERSION;
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function fail(string $message, int $code = 400, array $extra = []): void
{
    out(['success' => false, 'message' => $message] + $extra, $code);
}

function body(): array
{
    static $b = null;
    if ($b === null) {
        $raw = file_get_contents('php://input') ?: '';
        $b = json_decode($raw, true);
        if (!is_array($b)) $b = $_POST ?: [];
    }
    return $b;
}

function bearer(): ?string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) $h = $v;
        }
    }
    if (preg_match('/Bearer\s+([A-Za-z0-9_\-]{20,})/', $h, $m)) return $m[1];
    $alt = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    return preg_match('/^[A-Za-z0-9_\-]{20,}$/', $alt) ? $alt : null;
}

function require_user(mysqli $conn): array
{
    $tok = bearer();
    if (!$tok) fail('Não autenticado.', 401, ['auth' => false]);
    $hash = hash('sha256', $tok);
    $st = $conn->prepare("SELECT t.id AS token_id, u.id, u.username, u.name, u.nivel, u.status
        FROM api_tokens t JOIN usuarios u ON u.id = t.user_id
        WHERE t.token_hash = ? AND t.revoked = 0 AND t.expires_at > NOW()");
    $st->bind_param('s', $hash);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u || $u['status'] !== 'ativo') fail('Sessão do aplicativo expirada. Entre novamente.', 401, ['auth' => false]);
    $conn->query("UPDATE api_tokens SET last_used_at = NOW() WHERE id = " . (int) $u['token_id']);
    return $u;
}

function uuid_v4(): string
{
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

function valid_uuid($u): bool
{
    return is_string($u) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $u) === 1;
}

/** Mapas id ↔ uuid para as tabelas referenciadas. */
function ref_maps(mysqli $conn, bool $reload = false): array
{
    static $maps = null;
    if ($maps === null || $reload) {
        $maps = [];
        foreach (['categories', 'credit_cards'] as $t) {
            $maps[$t] = ['id2u' => [], 'u2id' => []];
            foreach ($conn->query("SELECT id, sync_uuid FROM `$t`") as $r) {
                $maps[$t]['id2u'][(int) $r['id']] = $r['sync_uuid'];
                $maps[$t]['u2id'][$r['sync_uuid']] = (int) $r['id'];
            }
        }
    }
    return $maps;
}

function export_row(mysqli $conn, string $table, array $r): array
{
    $maps = ref_maps($conn);
    $o = ['uuid' => $r['sync_uuid'], 'id' => (int) $r['id'], 'updated_at' => $r['updated_at_sync']];
    foreach (TABLES[$table]['cols'] as $c => $type) {
        $v = $r[$c] ?? null;
        if (str_starts_with($type, 'ref:')) {
            $rt = substr($type, 4);
            $o[str_replace('_id', '_uuid', $c)] = $v === null ? null : ($maps[$rt]['id2u'][(int) $v] ?? null);
            continue;
        }
        if ($v === null) { $o[$c] = null; continue; }
        switch ($type) {
            case 'f': $o[$c] = (float) $v; break;
            case 'i': $o[$c] = (int) $v; break;
            case 'b': $o[$c] = ((int) $v) === 1; break;
            default:  $o[$c] = (string) $v;
        }
    }
    return $o;
}

/* ──────────────────────────────── Operações ──────────────────────────────── */
function op_login(mysqli $conn): void
{
    $b = body();
    $username = trim((string) ($b['username'] ?? ''));
    $password = (string) ($b['password'] ?? '');
    $otp = preg_replace('/\D/', '', (string) ($b['otp'] ?? ''));
    $device = mb_substr(trim((string) ($b['device'] ?? 'Android')), 0, 120);
    $ip = fp_client_ip();

    // Limite: 10 falhas por IP em 15 minutos
    $st = $conn->prepare("SELECT COUNT(*) FROM api_login_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE");
    $st->bind_param('s', $ip);
    $st->execute();
    if ((int) $st->get_result()->fetch_row()[0] >= 10) {
        fail('Muitas tentativas. Aguarde 15 minutos e tente novamente.', 429);
    }
    $registerFailure = function () use ($conn, $ip) {
        $s = $conn->prepare("INSERT INTO api_login_attempts (ip) VALUES (?)");
        $s->bind_param('s', $ip);
        $s->execute();
    };

    if ($username === '' || $password === '') fail('Informe usuário e senha.');
    $st = $conn->prepare("SELECT id, username, name, password_hash, google_auth_secret, status FROM usuarios WHERE username = ?");
    $st->bind_param('s', $username);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        $registerFailure();
        usleep(400000);
        fail('Usuário ou senha incorretos.', 401);
    }
    if (($u['status'] ?? 'ativo') !== 'ativo') fail('Conta desativada. Contate o administrador.', 403);

    if (!empty($u['google_auth_secret'])) {
        if ($otp === '') out(['success' => false, 'need_otp' => true, 'message' => 'Informe o código do autenticador.']);
        require_once __DIR__ . '/../vendor/autoload.php';
        $g2fa = new \PragmaRX\Google2FA\Google2FA();
        if (!$g2fa->verifyKey($u['google_auth_secret'], $otp, 1)) {
            $registerFailure();
            fail('Código de verificação inválido.', 401, ['need_otp' => true]);
        }
    }

    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $hash = hash('sha256', $token);
    $st = $conn->prepare("INSERT INTO api_tokens (user_id, token_hash, device_name, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL " . TOKEN_DAYS . " DAY)");
    $st->bind_param('iss', $u['id'], $hash, $device);
    $st->execute();
    $s = $conn->prepare("DELETE FROM api_login_attempts WHERE ip = ?");
    $s->bind_param('s', $ip);
    $s->execute();

    out(['success' => true, 'token' => $token,
         'user' => ['id' => (int) $u['id'], 'username' => $u['username'], 'name' => $u['name'] ?: $u['username']]]);
}

function op_logout(mysqli $conn): void
{
    $tok = bearer();
    if ($tok) {
        $hash = hash('sha256', $tok);
        $st = $conn->prepare("UPDATE api_tokens SET revoked = 1 WHERE token_hash = ?");
        $st->bind_param('s', $hash);
        $st->execute();
    }
    out(['success' => true]);
}

function op_pull(mysqli $conn): void
{
    $b = body();
    $cursors = is_array($b['cursors'] ?? null) ? $b['cursors'] : [];
    $limit = max(50, min(PAGE_LIMIT, (int) ($b['limit'] ?? PAGE_LIMIT)));
    $tables = [];
    $hasMore = false;

    foreach (array_keys(TABLES) as $t) {
        [$ts, $lastId] = array_pad(explode('|', (string) ($cursors[$t] ?? '')), 2, '0');
        $ts = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d+)?$/', $ts) ? $ts : '1970-01-01 00:00:00.000';
        $lastId = (int) $lastId;
        // Registros dos últimos 2s ficam para a próxima rodada (evita perder commits concorrentes)
        $st = $conn->prepare("SELECT * FROM `$t`
            WHERE (updated_at_sync > ? OR (updated_at_sync = ? AND id > ?))
              AND updated_at_sync < NOW(3) - INTERVAL 2 SECOND
            ORDER BY updated_at_sync, id LIMIT ?");
        $st->bind_param('ssii', $ts, $ts, $lastId, $limit);
        $st->execute();
        $rows = [];
        $cursor = $cursors[$t] ?? '';
        foreach ($st->get_result() as $r) {
            $rows[] = export_row($conn, $t, $r);
            $cursor = $r['updated_at_sync'] . '|' . $r['id'];
        }
        $more = count($rows) === $limit;
        $hasMore = $hasMore || $more;
        $tables[$t] = ['rows' => $rows, 'cursor' => $cursor, 'more' => $more];
    }

    // Exclusões (ignora uuids que voltaram a existir, ex.: restaurados da lixeira)
    $tombCursor = (int) ($b['tomb'] ?? 0);
    $st = $conn->prepare("SELECT id, table_name, sync_uuid FROM sync_tombstones WHERE id > ? AND deleted_at < NOW(3) - INTERVAL 2 SECOND ORDER BY id LIMIT 5000");
    $st->bind_param('i', $tombCursor);
    $st->execute();
    $tomb = [];
    foreach ($st->get_result() as $r) {
        $tombCursor = (int) $r['id'];
        $tn = $r['table_name'];
        if (!isset(TABLES[$tn])) continue;
        $chk = $conn->prepare("SELECT 1 FROM `$tn` WHERE sync_uuid = ?");
        $chk->bind_param('s', $r['sync_uuid']);
        $chk->execute();
        if ($chk->get_result()->num_rows === 0) $tomb[] = ['table' => $tn, 'uuid' => $r['sync_uuid']];
    }

    // Configurações: sempre enviadas completas (pequenas)
    $settings = [];
    foreach ($conn->query("SELECT setting_key, setting_value FROM settings") as $r) {
        $settings[$r['setting_key']] = $r['setting_value'];
    }

    out(['success' => true, 'tables' => $tables, 'tombstones' => $tomb, 'tomb_cursor' => $tombCursor,
         'settings' => $settings, 'more' => $hasMore]);
}

/** Normaliza e valida os campos enviados pelo app para uma tabela. */
function sanitize(mysqli $conn, string $t, array $data, bool $isInsert): array
{
    $cfg = TABLES[$t];
    $maps = ref_maps($conn);
    $vals = [];
    foreach ($cfg['cols'] as $c => $type) {
        if ($type === 'r') continue;
        if (str_starts_with($type, 'ref:')) {
            $key = str_replace('_id', '_uuid', $c);
            if (!array_key_exists($key, $data)) continue;
            $u = $data[$key];
            if ($u === null || $u === '') { $vals[$c] = null; continue; }
            $rt = substr($type, 4);
            if (!isset($maps[$rt]['u2id'][$u])) throw new RuntimeException("Referência inexistente em $c.");
            $vals[$c] = $maps[$rt]['u2id'][$u];
            continue;
        }
        if (!array_key_exists($c, $data)) continue;
        $v = $data[$c];
        if ($v === null || $v === '') { $vals[$c] = ($type === 's' && in_array($c, $cfg['required'], true)) ? '' : null; continue; }
        switch ($type) {
            case 'f': if (!is_numeric($v)) throw new RuntimeException("Valor inválido em $c."); $vals[$c] = round((float) $v, 2); break;
            case 'i': $vals[$c] = (int) $v; break;
            case 'b': $vals[$c] = ($v === true || $v === 1 || $v === '1' || $v === 'true') ? 1 : 0; break;
            case 'd':
                $d = DateTime::createFromFormat('Y-m-d', (string) $v);
                if (!$d || $d->format('Y-m-d') !== (string) $v) throw new RuntimeException("Data inválida em $c.");
                $vals[$c] = (string) $v; break;
            default: $vals[$c] = mb_substr(trim((string) $v), 0, 255);
        }
    }
    foreach (($cfg['enums'] ?? []) as $c => $allowed) {
        if (isset($vals[$c]) && !in_array($vals[$c], $allowed, true)) throw new RuntimeException("Situação inválida em $c.");
    }
    // Competência derivada da data quando não informada
    if (isset($cfg['period'])) {
        [$dc, $mc, $yc] = $cfg['period'];
        if (isset($vals[$dc]) && ($isInsert || !isset($vals[$mc]))) {
            $d = new DateTime($vals[$dc]);
            $vals[$mc] = $vals[$mc] ?? (int) $d->format('n');
            $vals[$yc] = $vals[$yc] ?? (int) $d->format('Y');
        }
    }
    if ($isInsert) {
        foreach ($cfg['required'] as $req) {
            if (!array_key_exists($req, $vals) || $vals[$req] === null || $vals[$req] === '') {
                throw new RuntimeException("Campo obrigatório ausente: $req.");
            }
        }
    }
    return $vals;
}

function bind_exec(mysqli $conn, string $sql, array $params): mysqli_stmt
{
    $st = $conn->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    return $st;
}

function find_by_uuid(mysqli $conn, string $t, string $uuid): ?array
{
    $st = bind_exec($conn, "SELECT *, UNIX_TIMESTAMP(updated_at_sync) * 1000 AS upd_ms FROM `$t` WHERE sync_uuid = ?", [$uuid]);
    return $st->get_result()->fetch_assoc() ?: null;
}

function move_to_trash(mysqli $conn, string $t, array $row): void
{
    $trash = TABLES[$t]['trash'] ?? null;
    if (!$trash) return;
    $id = (int) $row['id'];
    if ($t === 'expenses') {
        $conn->query("INSERT INTO expenses_trash SELECT * FROM expenses WHERE id = $id");
        return;
    }
    $ins = ['original_id'];
    $sel = ['id'];
    foreach ($conn->query("SHOW COLUMNS FROM `$t`") as $c) {
        if ($c['Field'] === 'id') continue;
        $ins[] = '`' . $c['Field'] . '`';
        $sel[] = '`' . $c['Field'] . '`';
    }
    $conn->query("INSERT INTO `$trash` (" . implode(',', $ins) . ") SELECT " . implode(',', $sel) . " FROM `$t` WHERE id = $id");
}

function apply_op(mysqli $conn, array $op): array
{
    $t = (string) ($op['table'] ?? '');
    $uuid = (string) ($op['uuid'] ?? '');
    $kind = (string) ($op['op'] ?? 'upsert');
    if (!isset(TABLES[$t]) || !valid_uuid($uuid)) return ['status' => 'error', 'message' => 'Operação inválida.'];
    $modifiedMs = (int) ($op['modified_at'] ?? 0);
    $existing = find_by_uuid($conn, $t, $uuid);

    // Se o servidor alterou o registro depois da edição do app, o servidor vence
    $serverNewer = $existing && $modifiedMs > 0 && (float) $existing['upd_ms'] > $modifiedMs
        && ($op['base'] ?? null) !== $existing['updated_at_sync'];

    if ($kind === 'delete') {
        if (!$existing) return ['status' => 'ok'];
        if ($serverNewer) return ['status' => 'stale'];
        move_to_trash($conn, $t, $existing);
        bind_exec($conn, "DELETE FROM `$t` WHERE id = ?", [(int) $existing['id']]);
        // Igual ao sistema web: faturas e receitas apagam seus anexos (despesas vão para a lixeira com eles)
        if (in_array($t, ['invoices', 'revenues'], true)) {
            foreach (['file_path', 'receipt_path', 'boleto_path'] as $pc) {
                $full = !empty($existing[$pc]) ? safe_attachment_path((string) $existing[$pc]) : null;
                if ($full) @unlink($full);
            }
        }
        return ['status' => 'ok'];
    }

    $data = is_array($op['data'] ?? null) ? $op['data'] : [];
    if ($existing) {
        if ($serverNewer) return ['status' => 'stale'];
        $vals = sanitize($conn, $t, $data, false);
        if ($t === 'invoices' && isset($vals['status']) && $vals['status'] !== $existing['status']) {
            $vals['status_manual'] = 1; // mudança de situação feita pelo usuário
        }
        if ($vals) {
            $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($vals)));
            bind_exec($conn, "UPDATE `$t` SET $set WHERE id = ?", array_merge(array_values($vals), [(int) $existing['id']]));
        }
        after_write($conn, $t, $vals + $existing);
        return ['status' => 'ok'];
    }

    // Excluído no servidor após a edição offline? A exclusão vence.
    $st = bind_exec($conn, "SELECT UNIX_TIMESTAMP(MAX(deleted_at)) * 1000 FROM sync_tombstones WHERE table_name = ? AND sync_uuid = ?", [$t, $uuid]);
    $delMs = $st->get_result()->fetch_row()[0];
    if ($delMs !== null && (float) $delMs > $modifiedMs) return ['status' => 'deleted'];

    $vals = sanitize($conn, $t, $data, true);
    // Chave de negócio já existe (ex.: categoria com mesmo nome): mescla no registro existente
    if (!empty(TABLES[$t]['unique'])) {
        $where = [];
        $params = [];
        foreach (TABLES[$t]['unique'] as $c) { $where[] = "`$c` <=> ?"; $params[] = $vals[$c] ?? null; }
        $dup = bind_exec($conn, "SELECT id, sync_uuid FROM `$t` WHERE " . implode(' AND ', $where), $params)->get_result()->fetch_assoc();
        if ($dup) {
            $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($vals)));
            bind_exec($conn, "UPDATE `$t` SET $set WHERE id = ?", array_merge(array_values($vals), [(int) $dup['id']]));
            return ['status' => 'merged', 'server_uuid' => $dup['sync_uuid']];
        }
    }
    $vals['sync_uuid'] = $uuid;
    $cols = implode(', ', array_map(fn($c) => "`$c`", array_keys($vals)));
    $ph = implode(', ', array_fill(0, count($vals), '?'));
    bind_exec($conn, "INSERT INTO `$t` ($cols) VALUES ($ph)", array_values($vals));
    after_write($conn, $t, $vals);
    return ['status' => 'ok'];
}

/** Efeitos colaterais que o sistema web também aplica. */
function after_write(mysqli $conn, string $t, array $row): void
{
    if (in_array($t, ['categories', 'credit_cards'], true)) {
        ref_maps($conn, true); // novos registros referenciáveis no mesmo push
    }
    if ($t === 'revenues' && !empty($row['is_salary']) && !empty($row['debtor'])) {
        bind_exec($conn, "INSERT INTO salaries (debtor_name, salary_amount, salary_month, salary_year) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE salary_amount = VALUES(salary_amount)",
            [(string) $row['debtor'], (float) $row['amount'], (int) $row['transaction_month'], (int) $row['transaction_year']]);
    }
}

function op_push(mysqli $conn): void
{
    $ops = body()['ops'] ?? [];
    if (!is_array($ops) || count($ops) > 2000) fail('Lote inválido.');
    $rank = array_flip(PUSH_ORDER);
    $indexed = [];
    foreach ($ops as $i => $op) $indexed[] = [$i, $op];
    // referenciados primeiro; exclusões de referenciados por último
    usort($indexed, function ($a, $b) use ($rank) {
        $ka = ($a[1]['op'] ?? '') === 'delete' ? 100 - ($rank[$a[1]['table'] ?? ''] ?? 50) : ($rank[$a[1]['table'] ?? ''] ?? 50);
        $kb = ($b[1]['op'] ?? '') === 'delete' ? 100 - ($rank[$b[1]['table'] ?? ''] ?? 50) : ($rank[$b[1]['table'] ?? ''] ?? 50);
        return $ka <=> $kb ?: $a[0] <=> $b[0];
    });

    $results = [];
    foreach ($indexed as [$i, $op]) {
        $uuid = (string) ($op['uuid'] ?? '');
        try {
            $conn->begin_transaction();
            $res = apply_op($conn, $op);
            $conn->commit();
            // Devolve a versão gravada para o app registrar a base da próxima edição
            if (($res['status'] ?? '') === 'ok' && ($op['op'] ?? '') !== 'delete' && isset(TABLES[$op['table'] ?? ''])) {
                $row = find_by_uuid($conn, $op['table'], $uuid);
                if ($row) $res['updated_at'] = $row['updated_at_sync'];
            }
        } catch (Throwable $e) {
            $conn->rollback();
            error_log("mobile push [{$uuid}]: " . $e->getMessage());
            $res = ['status' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Erro ao gravar no servidor.'];
        }
        $results[] = ['uuid' => $uuid, 'table' => $op['table'] ?? ''] + $res;
    }
    out(['success' => true, 'results' => $results]);
}

/** Detecta o tipo pelo conteúdo (assinatura de bytes), sem depender da extensão fileinfo. */
function sniff_mime(string $file): ?string
{
    $h = (string) @file_get_contents($file, false, null, 0, 16);
    if (str_starts_with($h, '%PDF')) return 'application/pdf';
    if (str_starts_with($h, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($h, "\x89PNG")) return 'image/png';
    if (str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP') return 'image/webp';
    return null;
}

function safe_attachment_path(string $path): ?string
{
    $root = realpath(__DIR__ . '/../envios');
    $rel = preg_replace('#^(\.\./)+#', '', str_replace('\\', '/', $path));
    if (!str_starts_with($rel, 'envios/')) return null;
    $full = realpath(__DIR__ . '/../' . $rel);
    return ($full && $root && str_starts_with($full, $root . '/') && is_file($full)) ? $full : null;
}

function op_file(): void
{
    $full = safe_attachment_path((string) ($_GET['path'] ?? ''));
    if (!$full) fail('Arquivo não encontrado.', 404);
    $mime = sniff_mime($full) ?? 'application/octet-stream';
    header_remove('Content-Type');
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: inline; filename="' . basename($full) . '"');
    readfile($full);
    exit;
}

function op_upload(mysqli $conn): void
{
    $t = (string) ($_POST['table'] ?? '');
    $uuid = (string) ($_POST['uuid'] ?? '');
    $kind = (string) ($_POST['kind'] ?? 'receipt');
    $colMap = [
        'invoices' => ['receipt' => 'receipt_path', 'file' => 'file_path', 'boleto' => 'boleto_path'],
        'revenues' => ['receipt' => 'receipt_path'],
        'expenses' => ['receipt' => 'receipt_path'],
    ];
    $col = $colMap[$t][$kind] ?? null;
    if (!$col || !valid_uuid($uuid)) fail('Destino do anexo inválido.');
    $row = find_by_uuid($conn, $t, $uuid);
    if (!$row) fail('Registro ainda não sincronizado.', 409);
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail('Falha no envio do arquivo.');
    if ($f['size'] > 20 * 1024 * 1024) fail('Arquivo maior que 20 MB.');
    $mime = sniff_mime($f['tmp_name']);
    $extMap = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($mime === null || !isset($extMap[$mime])) fail('Formato não permitido (use PDF, JPG, PNG ou WEBP).');

    $months = ['', 'janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $date = $row['invoice_date'] ?? $row['transaction_date'] ?? date('Y-m-d');
    $d = new DateTime($date);
    $sub = $t === 'invoices' ? '' : ($t === 'revenues' ? 'receitas/' : 'despesas/');
    $dirRel = "envios/{$sub}{$d->format('Y')}/{$months[(int) $d->format('n')]}/";
    $dir = __DIR__ . '/../' . $dirRel;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) fail('Falha ao criar a pasta de anexos.', 500);
    $label = ['receipt' => 'Comprovante', 'file' => 'Fatura', 'boleto' => 'Boleto'][$kind];
    $base = preg_replace('/[^A-Za-z0-9]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', (string) ($row['vendor'] ?? $row['establishment'] ?? 'Anexo'))) ?: 'Anexo';
    $name = "{$base}-{$label}-{$d->format('d-m-Y')}_" . date('H-i-s') . '.' . $extMap[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) fail('Falha ao gravar o arquivo.', 500);
    $stored = '../' . $dirRel . $name; // mesmo padrão do sistema web
    bind_exec($conn, "UPDATE `$t` SET `$col` = ? WHERE id = ?", [$stored, (int) $row['id']]);
    out(['success' => true, 'path' => $stored]);
}

/* ───────────────────────────────── Roteador ───────────────────────────────── */
try {
    $op = $_GET['op'] ?? '';
    if ($op === 'login') { op_login($conn); }
    if ($op === 'ping')  { out(['success' => true]); }
    $user = require_user($conn);
    switch ($op) {
        case 'me':     out(['success' => true, 'user' => ['id' => (int) $user['id'], 'username' => $user['username'], 'name' => $user['name'] ?: $user['username']]]);
        case 'logout': op_logout($conn);
        case 'pull':   op_pull($conn);
        case 'push':   op_push($conn);
        case 'file':   op_file();
        case 'upload': op_upload($conn);
        default:       fail('Operação desconhecida.', 404);
    }
} catch (Throwable $e) {
    error_log('mobile api: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    fail('Erro interno no servidor.', 500);
}
