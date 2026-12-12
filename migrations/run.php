<?php
// Aplica as migrações pendentes pelo terminal:  php migrations/run.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../includes/install_guard.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/migrations.php';
$r = fp_run_migrations($conn, dirname(__DIR__));
foreach ($r['log'] as $l) echo "  $l\n";
echo $r['success'] ? ('OK — aplicadas: ' . (implode(', ', $r['applied']) ?: 'nenhuma pendente') . "\n") : ($r['message'] . "\n");
exit($r['success'] ? 0 : 1);
