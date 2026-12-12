<?php
/**
 * Backup completo (banco + arquivos) em backups/*.tar.gz.
 * Usado pelo módulo de Backup do site (includes/api.php) e pelo atualizador (Admin → Atualizar).
 */
if (!function_exists('fp_run_full_backup')) {

function format_bytes($bytes, $precision = 2) { 
    $units = array('B', 'KB', 'MB', 'GB', 'TB'); 
    $bytes = max($bytes, 0); 
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024)); 
    $pow = min($pow, count($units) - 1); 
    $bytes /= (1 << (10 * $pow)); 
    return round($bytes, $precision) . ' ' . $units[$pow]; 
} 

function get_backup_config($conn) {
    // Traz as variáveis $host, $user, $pass, $dbname para este escopo
    include __DIR__ . '/db.php'; 

    $project_root = realpath(__DIR__ . '/..'); // O diretório principal (acima de /includes)
    $backup_dir = $project_root . '/backups/';
    
    // Define o fuso horário para o nome do arquivo
    date_default_timezone_set('America/Sao_Paulo');
    $timestamp = date('d-m-Y-H_i'); // Formato: 11-11-2025-18_04
    
    // Sufixo aleatório: o nome do arquivo não pode ser adivinhado por quem tentar baixá-lo pela URL
    $file_name = "backup-financeiro-{$timestamp}-" . bin2hex(random_bytes(12)) . ".tar.gz";
    $db_file_name = "db-backup-{$timestamp}.sql";

    return [
        'host' => $host,
        'user' => $user,
        'pass' => $pass,
        'dbname' => $dbname,
        'project_root' => $project_root,
        'backup_dir' => $backup_dir,
        'file_name' => $file_name, // Nome do .tar.gz final
        'db_file_name' => $db_file_name // Nome do .sql temporário
    ];
}

function check_server_requirements() {
    if (!function_exists('shell_exec')) {
        return ['success' => false, 'message' => 'Função shell_exec está desabilitada no servidor. Não é possível criar backups.'];
    }
    // [ADMIN] Você pode adicionar mais verificações aqui, como 'which mysqldump', 'which tar'
    return ['success' => true];
}

function build_mysql_conn_args($conn, $config) {
    $host = trim((string)($config['host'] ?? '127.0.0.1'));
    $port = 3306;
    $socket = '';

    // Separa host:porta se vier nesse formato no db.php
    if (strpos($host, ':') !== false && substr_count($host, ':') === 1) {
        list($host_part, $port_part) = explode(':', $host, 2);
        if (is_numeric($port_part)) {
            $host = trim($host_part);
            $port = (int)$port_part;
        }
    }

    // Descobre porta e socket reais direto da conexão ativa do PHP
    $meta_res = @$conn->query("SELECT @@socket AS sock, @@port AS port");
    if ($meta_res && ($meta = $meta_res->fetch_assoc())) {
        if (!empty($meta['sock'])) {
            $socket = trim((string)$meta['sock']);
        }
        if (!empty($meta['port']) && $port === 3306) {
            $port = (int)$meta['port'];
        }
    }

    $via_unix_socket = stripos((string)($conn->host_info ?? ''), 'UNIX socket') !== false;

    if ($via_unix_socket && strtolower($host) === 'localhost' && $socket !== '' && $socket[0] === '/') {
        return sprintf(
            '--user=%s --host=localhost --socket=%s',
            escapeshellarg($config['user']),
            escapeshellarg($socket)
        );
    }

    // Força TCP (troca localhost por 127.0.0.1 para não tentar abrir socket inexistente)
    if ($host === '' || strtolower($host) === 'localhost') {
        $host = '127.0.0.1';
    }

    return sprintf(
        '--user=%s --protocol=TCP --host=%s --port=%d',
        escapeshellarg($config['user']),
        escapeshellarg($host),
        $port
    );
}


/**
 * Gera o backup e registra na tabela `backups`.
 * @return array{success:bool, message:string, filename?:string, size?:string, path?:string}
 */
function fp_run_full_backup($conn): array {
    @set_time_limit(0);
    $reqs = check_server_requirements();
    if (!$reqs['success']) return $reqs;

    $config = get_backup_config($conn);
    $config['backup_dir'] = $config['project_root'] . '/backups/';
    if (!is_dir($config['backup_dir']) && !mkdir($config['backup_dir'], 0777, true)) {
        return ['success' => false, 'message' => 'Falha ao criar diretório em /backups/.'];
    }

    $db_file_path = $config['project_root'] . '/database_backup.sql';
    $final_backup_name = $config['file_name'];
    $final_backup_path = $config['backup_dir'] . $final_backup_name;

    // Dump do banco (MySQL ou MariaDB)
    $dump_bin = trim((string)shell_exec('command -v mariadb-dump || command -v mysqldump'));
    if ($dump_bin === '') $dump_bin = 'mysqldump';
    $conn_args = build_mysql_conn_args($conn, $config);
    $dump_command = sprintf(
        "MYSQL_PWD=%s %s %s --default-character-set=utf8mb4 --single-transaction --no-tablespaces --result-file=%s %s 2>&1; rc=\$?; echo ''; echo EXIT_CODE:\$rc",
        escapeshellarg($config['pass']),
        escapeshellarg($dump_bin),
        $conn_args,
        escapeshellarg($db_file_path),
        escapeshellarg($config['dbname'])
    );
    $dump_output = (string)shell_exec($dump_command);
    $dump_exit = preg_match('/EXIT_CODE:(\d+)/', $dump_output, $m) ? (int)$m[1] : 1;
    if ($dump_exit !== 0 || !file_exists($db_file_path) || filesize($db_file_path) === 0) {
        $err = trim((string)preg_replace('/EXIT_CODE:\d+/', '', $dump_output));
        error_log("Falha no dump do banco (exit {$dump_exit}): " . $err);
        @unlink($db_file_path);
        return ['success' => false, 'message' => 'Falha no dump do banco: ' . ($err !== '' ? substr($err, 0, 220) : "código {$dump_exit}")];
    }

    // Compactação (exclui backups/temporários)
    $tar_command = sprintf(
        "tar -czf %s --exclude='./backups' --exclude='./.backups' --exclude='./db' --exclude='./temp' --exclude='./.user.ini' --exclude='.user.ini' --exclude='*.log' --exclude='*.zip' --exclude='*.tar' --exclude='*.gz' -C %s . 2>&1",
        escapeshellarg($final_backup_path),
        escapeshellarg($config['project_root'])
    );
    shell_exec($tar_command);
    @unlink($db_file_path);

    if (!file_exists($final_backup_path) || filesize($final_backup_path) === 0) {
        return ['success' => false, 'message' => 'Falha ao criar o arquivo .tar.gz final.'];
    }
    $bytes = filesize($final_backup_path);
    $relative_path = 'backups/' . $final_backup_name;
    $stmt = $conn->prepare("INSERT INTO backups (file_name, file_path, file_size) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssi", $final_backup_name, $relative_path, $bytes);
        $stmt->execute();
        $stmt->close();
    }
    return [
        'success' => true,
        'message' => 'Backup criado com sucesso!',
        'filename' => $final_backup_name,
        'size' => round($bytes / (1024 * 1024), 2) . ' MB',
        'path' => $relative_path,
    ];
}

}
