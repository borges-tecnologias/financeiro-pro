<?php
// Aplica as migrações pendentes pelo terminal:  php migrations/run.php
// --sync  recria colunas/gatilhos de sincronização do app que faltarem (ex.: após restaurar um backup)
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../includes/install_guard.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/migrations.php';
if (in_array('--sync', $argv, true)) {
    try {
        foreach ((array)(require __DIR__ . '/001_sync.php')($conn) as $l) echo "  $l\n";
        echo "OK — estrutura de sincronização verificada.\n";
    } catch (Throwable $e) {
        echo 'Falhou: ' . $e->getMessage() . "\n";
        exit(1);
    }
}
$r = fp_run_migrations($conn, dirname(__DIR__));
foreach ($r['log'] as $l) echo "  $l\n";
echo $r['success'] ? ('OK — aplicadas: ' . (implode(', ', $r['applied']) ?: 'nenhuma pendente') . "\n") : ($r['message'] . "\n");
exit($r['success'] ? 0 : 1);
