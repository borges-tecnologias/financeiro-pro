<?php
/**
 * Executor de migrações do banco (pasta migrations/, arquivos NNN_nome.php que retornam
 * function(mysqli $conn): array). As já aplicadas ficam registradas em fp_migrations.
 */
function fp_pending_migrations(mysqli $conn, string $root): array {
    $conn->query("CREATE TABLE IF NOT EXISTS fp_migrations (
        name VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = [];
    $r = $conn->query("SELECT name FROM fp_migrations");
    while ($r && ($row = $r->fetch_row())) $done[$row[0]] = true;
    $files = glob(rtrim($root, '/') . '/migrations/[0-9][0-9][0-9]_*.php') ?: [];
    sort($files, SORT_STRING);
    return array_values(array_filter($files, fn($f) => !isset($done[basename($f, '.php')])));
}

/** @return array{success:bool, applied:string[], log:string[], message?:string} */
function fp_run_migrations(mysqli $conn, string $root): array {
    $applied = []; $log = [];
    foreach (fp_pending_migrations($conn, $root) as $file) {
        $name = basename($file, '.php');
        $fn = require $file;
        if (!is_callable($fn)) { $log[] = "$name: ignorada (formato inválido)"; continue; }
        try {
            foreach ((array)$fn($conn) as $line) $log[] = "$name: $line";
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'SUPER privilege') !== false || stripos($msg, 'log_bin_trust_function_creators') !== false) {
                $msg .= ' — No terminal do servidor rode: mysql -e "SET GLOBAL log_bin_trust_function_creators = 1;" '
                      . 'e clique em Atualizar de novo (depois volte para 0).';
            }
            return ['success' => false, 'applied' => $applied, 'log' => $log, 'message' => "Migração $name falhou: $msg"];
        }
        $st = $conn->prepare("INSERT IGNORE INTO fp_migrations (name) VALUES (?)");
        $st->bind_param('s', $name); $st->execute(); $st->close();
        $applied[] = $name;
    }
    return ['success' => true, 'applied' => $applied, 'log' => $log];
}
