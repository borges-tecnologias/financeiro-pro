<?php
date_default_timezone_set('America/Sao_Paulo');
// --- MODO PRODUÇÃO - Erros registrados em arquivo, nunca exibidos ao cliente ---
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
require_once __DIR__ . '/security.php';
ini_set('error_log', fp_log_path('php_errors'));

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/config_loader.php';
require_once __DIR__ . '/backup.php';

$composer_autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composer_autoload)) {
    require_once $composer_autoload;
}


// Função para gerar o conteúdo do banco de dados em SQL
function generate_sql_dump($conn) {
    $tables = array();
    $result = $conn->query("SHOW TABLES");
    while ($row = $result->fetch_row()) {
        $tables[] = $row[0];
    }

    $return = "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $result = $conn->query("SELECT * FROM $table");
        $num_fields = $result->field_count;

        $return .= "DROP TABLE IF EXISTS $table;";
        $row2 = $conn->query("SHOW CREATE TABLE $table")->fetch_row();
        $return .= "\n\n" . $row2[1] . ";\n\n";

        while ($row = $result->fetch_row()) {
            $return .= "INSERT INTO $table VALUES(";
            for ($j = 0; $j < $num_fields; $j++) {
                // CORREÇÃO: Verifica se o valor é nulo antes de tratar a string
                if (is_null($row[$j])) {
                    $return .= "NULL";
                } else {
                    $val = addslashes($row[$j]);
                    $val = str_replace("\n", "\\n", $val);
                    $return .= '"' . $val . '"';
                }

                if ($j < ($num_fields - 1)) {
                    $return .= ',';
                }
            }
            $return .= ");\n";
        }
        $return .= "\n\n\n";
    }
    
    $return .= "SET FOREIGN_KEY_CHECKS=1;";
    return $return;
}
// ======================= FUNÇÃO INTEIRA =======================
function normalize_string($string) {
    if (empty($string)) return $string;
    $transliterator = Transliterator::createFromRules(':: Any-Latin; :: Latin-ASCII; :: NFD; :: [:Nonspacing Mark:] Remove; :: Lower(); :: NFC;', Transliterator::FORWARD);
    return $transliterator->transliterate($string);
}

function attempt_cookie_login($conn) {
    if (!isset($_COOKIE['remember_me'])) return null;
    
    $parts = explode('|', $_COOKIE['remember_me']); // <-- MUDANÇA AQUI
    if (count($parts) !== 2) return null;
    
    list($selector, $validator) = $parts;
    if (empty($selector) || empty($validator)) return null;
    
    $stmt_token = $conn->prepare("SELECT * FROM auth_tokens WHERE selector = ? AND expires >= NOW()");
    $stmt_token->bind_param("s", $selector);
    $stmt_token->execute();
    $result_token = $stmt_token->get_result();
    $token_data = $result_token->fetch_assoc();
    $stmt_token->close();

    if ($token_data && password_verify($validator, $token_data['validator_hash'])) {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        $stmt_user = $conn->prepare("SELECT id, username FROM usuarios WHERE id = ?");
        $stmt_user->bind_param("i", $token_data['user_id']);
        $stmt_user->execute();
        $user = $stmt_user->get_result()->fetch_assoc();
        $stmt_user->close();
        
        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            return $user;
        }
    }
    
    if ($token_data) {
        $stmt_delete = $conn->prepare("DELETE FROM auth_tokens WHERE id = ?");
        $stmt_delete->bind_param("i", $token_data['id']);
        $stmt_delete->execute();
        $stmt_delete->close();
        $conn->commit();
    }
    
    setcookie('remember_me', '', time() - 3600, '/');
    return null;
}

function get_user_ip_api() {
    return fp_client_ip();
}

/**
 * Verifica se o IP do usuário já foi salvo como confiável no banco de dados.
 * @param mysqli $conn A conexão com o banco de dados.
 * @param int $user_id O ID do usuário tentando logar.
 * @param string $current_ip O IP atual do usuário.
 * @return bool
 */
function is_ip_remembered_in_db($conn, $user_id, $current_ip) {
    $stmt = $conn->prepare("SELECT id FROM auth_tokens WHERE user_id = ? AND ip_address = ? AND expires >= NOW()");
    $stmt->bind_param("is", $user_id, $current_ip);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    
    // Se encontrou algum registro (num_rows > 0), o IP é confiável.
    return $result->num_rows > 0;
}


function process_login($conn) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Por favor, preencha o nome de usuário e a senha.']);
        return;
    }
    $stmt = $conn->prepare("SELECT id, username, password_hash, google_auth_secret FROM usuarios WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password_hash'])) {
        
        // --- 1. Definições de confiança e IP ---
        $user_ip = get_user_ip_api();
        $trusted_ips = ['192.168.16.253', '192.168.17.0/24', '189.90.50.41', '::1'];
        $is_2fa_active_for_user = !empty($user['google_auth_secret']);

        // --- 2. Checagem de Confiança (Critérios de Isenção do 2FA) ---
        
        // Critério A: IP fixo (hardcoded)
        $is_hardcoded_ip_trusted = is_ip_trusted_api($user_ip, $trusted_ips);
        
        // Critério B: IP dinâmico já salvo após 2FA bem-sucedido
        $is_dynamic_ip_trusted = is_ip_remembered_in_db($conn, $user['id'], $user_ip);
        
        // Critério C: Cookie de "Lembrar de Mim" válido (selector/validator)
        $is_cookie_trusted = is_device_trusted_api($conn, $user['id']);

        // O dispositivo/IP é confiável se QUALQUER dos critérios for atendido.
        $is_trusted = $is_hardcoded_ip_trusted || $is_dynamic_ip_trusted || $is_cookie_trusted;

        // --- 3. Decisão Final do Login ---
        if ($is_2fa_active_for_user && !$is_trusted) {
            // 2FA necessário: usuário tem segurança ativa e dispositivo não é reconhecido
            $_SESSION['2fa_user_id'] = $user['id'];
            unset($_SESSION['user_id']);
            echo json_encode(['success' => true, 'requires_2fa' => true, 'message' => 'Verificação de segurança necessária.']);
        } else {
            // Login direto (sem 2FA): dispositivo confiável ou 2FA inativo
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            echo json_encode(['success' => true, 'requires_2fa' => false, 'message' => 'Login bem-sucedido.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Nome de usuário ou senha incorretos.']);
    }
}
function process_logout() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Limpa todas as variáveis da sessão.
    $_SESSION = array();

    // Apaga o cookie da sessão (não o cookie 'remember_me').
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Finalmente, destrói a sessão.
    session_destroy();

    // A linha que apagava o cookie 'remember_me' foi removida.
    // O token na base de dados também não é tocado.

    echo json_encode(['success' => true, 'message' => 'Logout realizado.']);
}
// ======================= FIM  =======================




/**
 * Verifica se um IP está na lista de confiáveis (suporta IPs únicos e faixas CIDR).
 * @param string $ip O IP do usuário.
 * @param array $trusted_list A lista de IPs e faixas confiáveis.
 * @return bool
 */
function is_ip_trusted_api($ip, $trusted_list) {
    $ip_long = ip2long($ip);
    if ($ip_long === false) {
        return false;
    }
    foreach ($trusted_list as $trusted_item) {
        if (strpos($trusted_item, '/') !== false) {
            list($subnet, $mask) = explode('/', $trusted_item);
            $subnet_long = ip2long($subnet);
            $mask_long = -1 << (32 - $mask);
            if (($ip_long & $mask_long) == ($subnet_long & $mask_long)) {
                return true;
            }
        } else {
            if ($ip === $trusted_item) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Verifica se o dispositivo do usuário é confiável baseado no cookie 'remember_me'.
 * @param mysqli $conn A conexão com o banco de dados.
 * @param int $user_id_logging_in O ID do usuário tentando logar.
 * @return bool
 */
function is_device_trusted_api($conn, $user_id_logging_in) {
    if (!isset($_COOKIE['remember_me'])) {
        return false;
    }

    $parts = explode('|', $_COOKIE['remember_me'], 2); // <-- MUDANÇA AQUI
    if (count($parts) !== 2) {
        return false;
    }
    
    list($selector, $validator) = $parts;
    if (empty($selector) || empty($validator)) {
        return false;
    }

    $stmt = $conn->prepare("SELECT * FROM auth_tokens WHERE selector = ? AND expires >= NOW()");
    $stmt->bind_param("s", $selector);
    $stmt->execute();
    $result = $stmt->get_result();
    $token_data = $result->fetch_assoc();
    $stmt->close();

    if (!$token_data) {
        setcookie('remember_me', '', time() - 3600, '/');
        return false;
    }
    
    if ($token_data['user_id'] !== $user_id_logging_in) {
        return false;
    }

    if (password_verify($validator, $token_data['validator_hash'])) {
        return true;
    } else {
        $stmt_delete = $conn->prepare("DELETE FROM auth_tokens WHERE id = ?");
        $stmt_delete->bind_param("i", $token_data['id']);
        $stmt_delete->execute();
        $stmt_delete->close();
        $conn->commit();
        setcookie('remember_me', '', time() - 3600, '/');
        return false;
    }
}

// Função movida para fora do bloco switch (evita declaração dentro de estrutura de controle)
function get_categories($conn) {
    $result = $conn->query("SELECT * FROM categories ORDER BY name ASC");
    $categories = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'categories' => $categories]);
}

if (isset($_REQUEST['action'])) {

    // Toda chamada à API exige sessão autenticada (exceto login/logout)
    fp_require_api_auth($conn);
    fp_send_security_headers();

    // Define o cabeçalho de resposta como JSON
    header('Content-Type: application/json');

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_REQUEST['action'] ?? null;

    if ($method === 'GET') {
    switch($action) {
        case 'get_invoices': get_invoices($conn); break;
        case 'get_analytics_data': get_analytics_data($conn); break;
        case 'get_settings': get_settings($conn); break;
        case 'get_cards': get_cards($conn); break;
        case 'get_card_transactions': get_card_transactions($conn); break;
        case 'get_latest_card_invoice_month': get_latest_card_invoice_month($conn); break;
        case 'get_full_report': get_full_report($conn); break;
        case 'get_account_transactions': get_account_transactions($conn); break;
        case 'get_comparison_data': get_comparison_data($conn); break;
        case 'get_reminders_status': get_reminders_status($conn); break;
        case 'get_revenues': get_revenues($conn); break;
        case 'get_expenses': get_expenses($conn); break;
        case 'get_salary': get_salary($conn); break;
        case 'get_loans': get_loans($conn); break;
        case 'get_last_backup': get_last_backup($conn); break;
        case 'download_backup': download_backup($conn); break;
        case 'get_previsao_transactions': get_previsao_transactions($conn); break;
        case 'get_full_forecast': get_full_forecast($conn); break;
        case 'get_simulation_data': get_simulation_data($conn); break;
        case 'get_categories': get_categories($conn); break;
        case 'get_trashed_card_transactions': get_trashed_card_transactions($conn); break;
        case 'suggest_category': get_category_suggestion($conn); break;
        case 'get_budgets': get_budgets($conn); break;
        case 'get_calendar_events': get_calendar_events($conn); break;
        case 'get_yearly_comparison': get_yearly_comparison($conn); break;
        case 'get_all_attachments': get_all_attachments($conn); break;
        case 'download_filtered_attachments_zip': download_filtered_attachments_zip($conn); break;
        case 'get_trashed_account_transactions': get_trashed_account_transactions($conn); break;
        case 'get_deleted_expenses': get_deleted_expenses($conn); break;
        case 'get_default_reminders': get_default_reminders($conn); break;

// --- 1. LISTAGEM DE TRANSAÇÕES DO CARTÃO ---
case 'get_card_transactions':
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    $month = (int)($_GET['month'] ?? date('n'));
    $year = (int)($_GET['year'] ?? date('Y'));
    try {
        $cards_res = $conn->query("SELECT id, name, color FROM credit_cards");
        $cards = [];
        while ($card = $cards_res->fetch_assoc()) {
            $stmt = $conn->prepare("
                SELECT ct.*, c.name as category_name, c.color as category_color 
                FROM card_transactions ct
                LEFT JOIN categories c ON ct.category_id = c.id
                WHERE ct.card_id = ? AND ct.statement_month = ? AND ct.statement_year = ?
                ORDER BY ct.transaction_date DESC
            ");
            $stmt->bind_param("iii", $card['id'], $month, $year);
            $stmt->execute();
            $res = $stmt->get_result();
            $transactions = [];
            $total = 0;
            while ($t = $res->fetch_assoc()) {
                $transactions[] = $t;
                $total += (float)$t['amount'];
            }
            $card['transactions'] = $transactions;
            $card['total_fatura'] = $total;
            $cards[] = $card;
            $stmt->close();
        }
        echo json_encode(['success' => true, 'cards' => $cards]);
    } catch (Exception $e) { echo json_encode(['success' => false, 'error' => $e->getMessage()]); }
    exit;

// --- 2. GRÁFICO DE TENDÊNCIA (SOMA CARTÃO + DÉBITO) ---
case 'get_category_trends':
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        $target_month = (int)($_GET['month'] ?? date('n'));
        $target_year = (int)($_GET['year'] ?? date('Y'));

        $months = [];
        $date_base = new DateTime("$target_year-$target_month-01");

        for ($i = 5; $i >= 0; $i--) {
            $d = clone $date_base;
            if ($i > 0) $d->modify("-$i months");
            $months[] = ['m' => (int)$d->format('n'), 'y' => (int)$d->format('Y'), 'label' => $d->format('M/y')];
        }

        $res_cat = $conn->query("SELECT id, name, color FROM categories ORDER BY name ASC");
        $datasets = [];
        
        while ($cat = $res_cat->fetch_assoc()) {
            $points = []; 
            $has_val = false;
            foreach ($months as $m) {
                
                // --- LÓGICA DE REGIME DE CAIXA (MÊS DO PAGAMENTO) ---
                // Se estamos na coluna de Março (3), queremos a fatura fechada de Fevereiro (2)
                $fatura_m = $m['m'] - 1;
                $fatura_y = $m['y'];
                
                // Se o mês for Janeiro (1), a fatura paga é a de Dezembro (12) do ano anterior
                if ($fatura_m == 0) {
                    $fatura_m = 12;
                    $fatura_y -= 1;
                }

                // CARTÃO: Puxa os dados da fatura do mês anterior ($fatura_m)
                $q1 = "SELECT SUM(amount) as total FROM card_transactions WHERE category_id = {$cat['id']} AND statement_month = {$fatura_m} AND statement_year = {$fatura_y} AND (devedor != 'Ignorar' OR devedor IS NULL)";
                
                // DÉBITO/PIX: Puxa os dados do próprio mês do pagamento ($m['m'])
                $q2 = "SELECT SUM(amount) as total FROM account_transactions WHERE category_id = {$cat['id']} AND transaction_month = {$m['m']} AND transaction_year = {$m['y']} AND (devedor != 'Ignorar' OR devedor IS NULL)";
                
                $v1 = $conn->query($q1)->fetch_assoc()['total'] ?? 0;
                $v2 = $conn->query($q2)->fetch_assoc()['total'] ?? 0;
                
                $total = (float)$v1 + (float)$v2;
                $points[] = $total;
                if ($total > 0) $has_val = true;
            }
            
            if ($has_val) {
                $datasets[] = [
                    'label' => $cat['name'], 'data' => $points, 
                    'borderColor' => $cat['color'] ?: '#4F46E5',
                    'backgroundColor' => ($cat['color'] ?: '#4F46E5') . '22', 
                    'tension' => 0.4, 'fill' => false, 'pointRadius' => 4
                ];
            }
        }
        
        echo json_encode(['success' => true, 'labels' => array_column($months, 'label'), 'datasets' => $datasets]);
    } catch (Exception $e) { 
        echo json_encode(['success' => false, 'error' => $e->getMessage()]); 
    }
    exit;
    
// ==========================================
    // ETAPA 1: BACKUP DO BANCO DE DADOS (SQL)
    // ==========================================
    case 'cloud_backup_sql':
        require_once 'google_drive_helper.php'; 
        $sql_file_id = (string)fp_config('drive.sql_file_id', ''); 
        
        $backup_sql_content = generate_sql_dump($conn); 
        $drive_result_sql = upload_to_google_drive($backup_sql_content, $sql_file_id, 'application/sql');

        if ($drive_result_sql['success']) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => $drive_result_sql['error']]);
        }
        break;

// ==========================================
    // ETAPA 2: ZIPAR ARQUIVOS (VIA SHELL LINUX)
    // ==========================================
    case 'cloud_backup_zip':
        ini_set('display_errors', 0);
        ini_set('max_execution_time', 300);
        
        $rootPath = realpath(__DIR__ . '/../'); 
        
        // 1. Define a pasta temp e cria se não existir
        $tempDir = $rootPath . '/temp';
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        
        $zipFilePath = $tempDir . '/backup_site.zip'; 

        if (file_exists($zipFilePath)) {
            unlink($zipFilePath);
        }

        if (!is_callable('shell_exec') || false !== stripos(ini_get('disable_functions'), 'shell_exec')) {
            echo json_encode(['success' => false, 'message' => 'Erro: A função shell_exec() está bloqueada no php.ini.']);
            break;
        }
        
        $sql_temp_file = $rootPath . '/database_backup.sql';
        $sql_content = generate_sql_dump($conn);
        file_put_contents($sql_temp_file, $sql_content);
        // ---------------------------------------------------------------


        // 2. Comando blindado: exclui toda a pasta temp/* para evitar o loop infinito e a pasta do phpmyadmin
        $comando = "cd " . escapeshellarg($rootPath) . " && zip -r " . escapeshellarg($zipFilePath) . " . -x 'temp/*' '.backups/*' 'backups/*' 'db/*' '.user.ini' '*.user.ini' '*.zip' '*.tar' '*.gz' '*.log' 2>&1";
        $saida_terminal = shell_exec($comando);

        // --- CORREÇÃO: APAGA O SQL LOGO APÓS ELE IR PARA O ZIP ---
        if (file_exists($sql_temp_file)) {
            unlink($sql_temp_file);
        }
        
        if (file_exists($zipFilePath)) {
            echo json_encode(['success' => true]);
        } else {
            $erro_limpo = $saida_terminal ? strip_tags($saida_terminal) : 'O comando não retornou nada.';
            echo json_encode(['success' => false, 'message' => 'Falha no Linux: ' . substr($erro_limpo, 0, 250)]);
        }
        break;

    // ==========================================
    // ETAPA 3: UPLOAD DO ZIP PARA O DRIVE
    // ==========================================
    case 'cloud_backup_upload':
        ini_set('display_errors', 0);
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');
        
        require_once 'google_drive_helper.php';
        $zip_file_id = (string)fp_config('drive.zip_file_id', ''); 
        
        $rootPath = realpath(__DIR__ . '/../'); 
        $zipFilePath = $rootPath . '/temp/backup_site.zip'; 
        
        if (!file_exists($zipFilePath)) {
            echo json_encode(['success' => false, 'message' => 'Arquivo ZIP não encontrado no servidor na pasta temp.']);
            break;
        }

        // Lê o arquivo limpo de ~52MB (muito longe do limite de 512MB)
        $zip_content = file_get_contents($zipFilePath);
        $drive_result_zip = upload_to_google_drive($zip_content, $zip_file_id, 'application/zip');
        
        // Higiene: Apaga o ZIP temporário
        unlink($zipFilePath); 

        if ($drive_result_zip['success']) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erro ao enviar ZIP: ' . $drive_result_zip['error']]);
        }
        break;
        
        default: echo json_encode(['success' => false, 'message' => 'Ação GET inválida.']);
    }
} elseif ($method === 'POST') {
     switch($action) {
        case 'login': process_login($conn); break; // <-- NOVA LINHA
        case 'logout': process_logout(); break; // <-- NOVA LINHA
        case 'update_invoice_status': update_invoice_status($conn); break;
        case 'update_invoice_field': update_invoice_field($conn); break;
        case 'update_setting': update_setting($conn); break;
        case 'upload_invoice': upload_invoice_file($conn); break;
        case 'upload_receipt': upload_receipt_file($conn); break;
        case 'upload_boleto': upload_boleto_file($conn); break; // NOVO: upload_boleto
        case 'upload_fatura_file': upload_fatura_attachment($conn); break; // NOVO: anexar/substituir fatura
        case 'delete_invoice': delete_invoice($conn); break;
        case 'add_card': add_card($conn); break;
        case 'delete_card': delete_card($conn); break;
        case 'upload_card_statement': upload_card_statement($conn); break;
        case 'delete_card_transaction': delete_card_transaction($conn); break;
        case 'delete_all_card_transactions': delete_all_card_transactions($conn); break;
        case 'update_card_transaction_field': update_card_transaction_field($conn); break;
        case 'add_card_transaction': add_card_transaction($conn); break;
        case 'add_account_transaction': add_account_transaction($conn); break;
        case 'delete_account_transaction': delete_account_transaction($conn); break;
        case 'delete_all_account_transactions': delete_all_account_transactions($conn); break;
        case 'update_account_transaction_field': update_account_transaction_field($conn); break;
        case 'toggle_reminder_status': toggle_reminder_status($conn); break;
        case 'add_revenue': add_revenue($conn); break;
        case 'update_revenue_field': update_revenue_field($conn); break;
        case 'delete_revenue': delete_transaction('revenues', $conn); break;
        case 'upload_revenue_receipt': upload_generic_receipt('revenues', 'receitas', $conn); break;
        case 'add_expense': add_expense($conn); break;
        case 'update_expense_field': update_expense_field($conn); break;
        case 'delete_expense': delete_expense($conn); break;
        case 'upload_expense_receipt': upload_generic_receipt('expenses', 'despesas', $conn); break;
        case 'save_salary': save_salary($conn); break;
        case 'add_loan': add_loan($conn); break; // NOVO: add_loan
        case 'update_loan_field': update_loan_field($conn); break; // NOVO: update_loan_field
        case 'delete_loan': delete_transaction('loans', $conn); break; // NOVO: delete_loan
        case 'upload_loan_receipt': upload_generic_receipt('loans', 'emprestimos', $conn); break;
        case 'create_backup': create_backup($conn); break;
        case 'restore_backup': restore_backup($conn); break;
        case 'upload_restore': upload_restore($conn); break;
        case 'restore_card_transaction': restore_card_transaction($conn); break;
        case 'hard_delete_card_transaction': hard_delete_card_transaction($conn); break;
        case 'update_category_rule': update_category_rule($conn); break;
        case 'add_category': add_category($conn); break;
        case 'delete_category': delete_category($conn); break;
        case 'save_budget': save_budget($conn); break;
        case 'restore_account_transaction': restore_account_transaction($conn); break;
        case 'hard_delete_account_transaction': hard_delete_account_transaction($conn); break;
        case 'inline_update_account': inline_update_account($conn); break;
        case 'update_card_category': update_card_category($conn); break;
        case 'restore_expense': restore_expense($conn); break;
        case 'permanent_delete_expense': permanent_delete_expense($conn); break;
        case 'guess_category': guess_category($conn); break;
        case 'generate_ai_forecast': generate_ai_forecast($conn); break;
        


        // --- ADICIONE ESTE BLOCO AQUI, LOGO ACIMA DO DEFAULT ---
case 'permanent_delete_account_transaction':
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            $stmt = $conn->prepare("DELETE FROM account_transactions WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                // Verifica se realmente apagou algo do banco
                if ($stmt->affected_rows > 0) {
                    echo json_encode(['success' => true]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'O item já havia sido excluído ou não foi encontrado.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Erro ao excluir do banco de dados.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'ID inválido.']);
        }
        exit;
    // -------------------------------------------------------
    
    // ==========================================
    // NOVA ETAPA: CÓPIA DE SEGURANÇA DEV
    // ==========================================
    case 'cloud_backup_dev':
        // Desativa erros para não quebrar o JSON
        ini_set('display_errors', 0);
        require_once 'google_drive_helper.php';
        
        // ID do seu backup.zip no Google Drive
        $dev_file_id = (string)fp_config('drive.dev_file_id', ''); 
        
        $rootPath = realpath(__DIR__ . '/../'); 
        $tempDir = $rootPath . '/temp';
        
        // Garante que a pasta temp existe para evitar o erro de Ouroboros
        if (!is_dir($tempDir)) mkdir($tempDir, 0755, true);
        
        $zipFilePath = $tempDir . '/backup_dev.zip'; 
        if (file_exists($zipFilePath)) unlink($zipFilePath);

        $zip = new ZipArchive();
        if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            
            $dataHora = date('d-m-Y-H_i'); 

            // Adiciona os arquivos com a marcação de tempo no nome (histórico de 100 versões)
            if (file_exists(__DIR__ . '/api.php')) {
                $zip->addFile(__DIR__ . '/api.php', "api-{$dataHora}.php");
            }
            if (file_exists(__DIR__ . '/google_drive_helper.php')) {
                $zip->addFile(__DIR__ . '/google_drive_helper.php', "google_drive_helper-{$dataHora}.php");
            }
            if (file_exists(__DIR__ . '/credentials/google_drive_key.json')) {
                $zip->addFile(__DIR__ . '/credentials/google_drive_key.json', "google_drive_key-{$dataHora}.json");
            }
            if (file_exists($rootPath . '/index.php')) {
                $zip->addFile($rootPath . '/index.php', "index-{$dataHora}.php");
            }

            $zip->close();
            
            // Envia para o Drive
            $zip_content = file_get_contents($zipFilePath);
            $drive_result = upload_to_google_drive($zip_content, $dev_file_id, 'application/zip');
            
            // Limpa o temporário
            unlink($zipFilePath); 

            if ($drive_result['success']) {
                // Guarda a data no arquivo de texto
                file_put_contents($tempDir . '/last_dev_backup.txt', $dataHora);
                
                // Envia o timestamp de volta para o JavaScript
                echo json_encode([
                    'success' => true, 
                    'message' => "Cópia DEV ({$dataHora}) salva com sucesso!",
                    'timestamp' => $dataHora
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erro no Google Drive: ' . $drive_result['error']]);
            }
        } else { // <-- Faltava esta chave fechando o if ($zip->open...)
            echo json_encode(['success' => false, 'message' => 'Falha ao criar o ZIP localmente. Verifique permissões na pasta /temp']);
        }
        
        break; // <-- Faltava este break para o PHP não invadir o bloco default!
        
        default: echo json_encode(['success' => false, 'message' => 'Ação POST inválida ou não especificada.']);
        }
    }

    $conn->close();
    exit();
}


// ======================= FUNÇÕES PARA EMPRÉSTIMOS (LOANS) =======================

function get_loans($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);
    $stmt = $conn->prepare("SELECT * FROM loans WHERE loan_year = ? AND loan_month = ? ORDER BY loan_date DESC");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $loans = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'loans' => $loans]);
}

function add_loan($conn) {
    $loan_date = $_POST['loan_date'] ?? '';
    $description = $_POST['description'] ?? '';
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $lender = !empty($_POST['lender']) ? $_POST['lender'] : null;
    $borrower = !empty($_POST['borrower']) ? $_POST['borrower'] : null;
    $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
    
    if (empty($loan_date) || empty($description) || $amount === null) {
        echo json_encode(['success' => false, 'message' => 'Data, descrição e valor são obrigatórios.']);
        return;
    }
    
    $dateObj = new DateTime($loan_date);
    $month = $dateObj->format('n');
    $year = $dateObj->format('Y');
    
    $stmt = $conn->prepare("INSERT INTO loans (loan_date, description, lender, borrower, amount, due_date, loan_month, loan_year, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'ativo')");
    $stmt->bind_param("ssssdsii", $loan_date, $description, $lender, $borrower, $amount, $due_date, $month, $year);

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Empréstimo adicionado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar empréstimo: ' . $stmt->error]);
    }
    $stmt->close();
}

function update_loan_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? null;
    
    $allowed_fields = ['description', 'lender', 'borrower', 'loan_date', 'amount', 'due_date', 'status', 'category_id']; 

    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos ou campo não permitido.']);
        return;
    }

    $param_type = 's'; // Padrão é string
    $param_value = $value;

    if ($field === 'amount') {
        if (!is_numeric($value)) { echo json_encode(['success' => false, 'message' => 'O valor deve ser numérico.']); return; }
        $param_type = 'd';
        $param_value = (float)$value;
    } elseif (in_array($field, ['loan_date', 'due_date'])) {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) { 
            if (empty($value)) { $param_value = null; } // Permite limpar a data
            else { echo json_encode(['success' => false, 'message' => 'Formato de data inválido. Use AAAA-MM-DD.']); return; }
        }
    } elseif ($field === 'status' && !in_array($value, ['ativo', 'pago', 'atrasado'])) {
        echo json_encode(['success' => false, 'message' => 'Status inválido.']); return;
    } elseif (in_array($field, ['lender', 'borrower']) && ($value === '' || $value === 'Nenhum')) {
        $param_value = null;
    }
    
    // Atualiza o mês/ano se a data de empréstimo for alterada
    if ($field === 'loan_date') {
        $dateObj = new DateTime($param_value);
        $month = $dateObj->format('n');
        $year = $dateObj->format('Y');
        
        $stmt = $conn->prepare("UPDATE loans SET `{$field}` = ?, loan_month = ?, loan_year = ? WHERE id = ?");
        $stmt->bind_param("siii", $param_value, $month, $year, $id);
    } else {
        $stmt = $conn->prepare("UPDATE loans SET `{$field}` = ? WHERE id = ?");
        $stmt->bind_param($param_type . "i", $param_value, $id);
    }

    if ($stmt->execute()) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => 'Empréstimo atualizado com sucesso.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar no banco de dados: ' . $stmt->error]);
    }
    $stmt->close();
}


// ======================= FUNÇÕES PARA RECEITAS E SALÁRIOS =======================

function get_revenues($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);
    $stmt = $conn->prepare("SELECT * FROM revenues WHERE transaction_year = ? AND transaction_month = ? ORDER BY transaction_date DESC");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $revenues = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'revenues' => $revenues]);
}

function add_revenue($conn) {
    $date = $_POST['date'] ?? '';
    $establishment = $_POST['establishment'] ?? '';
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $debtor = !empty($_POST['debtor']) ? $_POST['debtor'] : null;
    $is_salary = ($_POST['is_salary'] ?? 'false') === 'true' ? 1 : 0;
    
    if (empty($date) || empty($establishment) || $amount === null) {
        echo json_encode(['success' => false, 'message' => 'Dados incompletos.']);
        return;
    }
    
    $dateObj = new DateTime($date);
    $month = $dateObj->format('n');
    $year = $dateObj->format('Y');

    $stmt = $conn->prepare("INSERT INTO revenues (transaction_date, establishment, debtor, amount, is_salary, transaction_month, transaction_year, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'a receber')");
    $stmt->bind_param("sssdiis", $date, $establishment, $debtor, $amount, $is_salary, $month, $year);

    if ($stmt->execute()) {
        $conn->commit();
        if ($is_salary && $debtor) {
            save_salary_from_revenue($conn, $debtor, $amount, $month, $year);
        }
        echo json_encode(['success' => true, 'message' => 'Receita adicionada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar receita.']);
    }
    $stmt->close();
}

function update_revenue_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? null;
    
    $allowed_fields = ['establishment', 'debtor', 'transaction_date', 'amount', 'status']; 

    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos ou campo não permitido.']);
        return;
    }

    $param_type = 's'; // Padrão é string
    $param_value = $value;

    if ($field === 'amount') {
        if (!is_numeric($value)) { echo json_encode(['success' => false, 'message' => 'O valor deve ser numérico.']); return; }
        $param_type = 'd';
        $param_value = (float)$value;
    } elseif ($field === 'transaction_date') {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) { echo json_encode(['success' => false, 'message' => 'Formato de data inválido. Use AAAA-MM-DD.']); return; }
    } elseif ($field === 'status' && !in_array($value, ['recebido', 'a receber'])) {
        echo json_encode(['success' => false, 'message' => 'Status inválido.']); return;
    } elseif ($field === 'debtor' && ($value === '' || $value === 'Nenhum')) {
        $param_value = null;
    }
    
    $stmt = $conn->prepare("UPDATE revenues SET `{$field}` = ? WHERE id = ?");
    $stmt->bind_param($param_type . "i", $param_value, $id);

    if ($stmt->execute()) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => 'Receita atualizada com sucesso.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar no banco de dados: ' . $stmt->error]);
    }
    $stmt->close();
}

function get_salary($conn) {
    $debtor = $_GET['debtor'] ?? '';
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    if (empty($debtor)) {
        echo json_encode(['success' => false, 'salary_amount' => 0]);
        return;
    }

    $stmt = $conn->prepare("SELECT salary_amount FROM salaries WHERE debtor_name = ? AND salary_year = ? AND salary_month = ?");
    $stmt->bind_param("sii", $debtor, $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $salary = $result->fetch_assoc();
    $stmt->close();

    echo json_encode(['success' => true, 'salary_amount' => $salary ? (float)$salary['salary_amount'] : 0]);
}

function save_salary($conn) {
    $debtor = $_POST['debtor'] ?? '';
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $year = filter_input(INPUT_POST, 'year', FILTER_VALIDATE_INT);
    $month = filter_input(INPUT_POST, 'month', FILTER_VALIDATE_INT);

    if(empty($debtor) || $amount === null || !$year || !$month) {
        echo json_encode(['success' => false, 'message' => 'Dados de salário inválidos.']);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO salaries (debtor_name, salary_amount, salary_month, salary_year) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE salary_amount = ?");
    $stmt->bind_param("sdiid", $debtor, $amount, $month, $year, $amount); // <-- Linha corrigida
    if($stmt->execute()){
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Salário salvo.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar salário.']);
    }
    $stmt->close();
}

function save_salary_from_revenue($conn, $debtor, $amount, $month, $year) {
    if(empty($debtor)) return;
    $stmt = $conn->prepare("INSERT INTO salaries (debtor_name, salary_amount, salary_month, salary_year) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE salary_amount = ?");
    $stmt->bind_param("sdiid", $debtor, $amount, $month, $year, $amount);
    if ($stmt->execute()) {
        $conn->commit(); // <-- LINHA ADICIONADA PARA CONFIRMAR A GRAVAÇÃO
    }
    $stmt->close();
}


// ======================= FUNÇÕES PARA DESPESAS =======================

function get_expenses($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);
    $split = ($_GET['split'] ?? 'false') === 'true'; // Pega o comando de dividir do botão

    // Busca as despesas unindo com a tabela de categorias e ignorando os apagados
    $stmt = $conn->prepare("
        SELECT e.*, c.name as category_name, c.color as category_color 
        FROM expenses e
        LEFT JOIN categories c ON e.category_id = c.id
        WHERE e.transaction_year = ? AND e.transaction_month = ? AND (e.deleted = 0 OR e.deleted IS NULL)
        ORDER BY e.transaction_date DESC
    ");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $expenses = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Lógica visual do botão "Dividir Família"
    if ($split) {
        $final_expenses = [];
        foreach ($expenses as $exp) {
            if ($exp['debtor'] === 'Familia') {
                $half = $exp['amount'] / 2;
                $e1 = $exp; $e1['debtor'] = 'Israel'; $e1['amount'] = $half; $e1['establishment'] .= ' (1/2)';
                $e2 = $exp; $e2['debtor'] = 'Denise'; $e2['amount'] = $half; $e2['establishment'] .= ' (2/2)';
                $final_expenses[] = $e1; $final_expenses[] = $e2;
            } else { $final_expenses[] = $exp; }
        }
        $expenses = $final_expenses;
    }

    echo json_encode(['success' => true, 'expenses' => $expenses]);
}

function add_expense($conn) {
    $date = $_POST['date'] ?? '';
    $establishment = $_POST['establishment'] ?? '';
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $debtor = !empty($_POST['debtor']) ? $_POST['debtor'] : null;
    // Pega a categoria selecionada
    $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== 'null' ? (int)$_POST['category_id'] : null;
    
    if (empty($date) || empty($establishment) || $amount === null) {
        echo json_encode(['success' => false, 'message' => 'Dados incompletos.']); return;
    }
    
    $dateObj = new DateTime($date);
    $month = $dateObj->format('n');
    $year = $dateObj->format('Y');

    // Adicionado category_id no INSERT
    $stmt = $conn->prepare("INSERT INTO expenses (transaction_date, establishment, debtor, amount, transaction_month, transaction_year, status, category_id) VALUES (?, ?, ?, ?, ?, ?, 'pendente', ?)");
    $stmt->bind_param("sssdiis", $date, $establishment, $debtor, $amount, $month, $year, $category_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Despesa adicionada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar.']);
    }
    $stmt->close();
}



// ======================= LIXEIRA DE DESPESAS =======================


// ======================= LIXEIRA DE DESPESAS (PADRÃO _TRASH) =======================

function delete_expense($conn) {
    // Busca o ID de forma mais agressiva
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?? $_POST['id'] ?? null;
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'Erro: ID da despesa não foi recebido pelo servidor.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        // 1. Copia para a lixeira
        $stmt1 = $conn->prepare("INSERT INTO expenses_trash SELECT * FROM expenses WHERE id = ?");
        $stmt1->bind_param("i", $id);
        if (!$stmt1->execute()) throw new Exception("Erro SQL ao copiar: " . $stmt1->error);
        
        // SE NÃO COPIOU NADA, ABORTA!
        if ($stmt1->affected_rows === 0) throw new Exception("Falha: Nenhuma despesa encontrada com esse ID para mover.");
        
        // 2. Apaga da tabela original
        $stmt2 = $conn->prepare("DELETE FROM expenses WHERE id = ?");
        $stmt2->bind_param("i", $id);
        if (!$stmt2->execute()) throw new Exception("Erro SQL ao excluir: " . $stmt2->error);
        
        $conn->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function get_deleted_expenses($conn) {
    // A mágica: junta a lixeira com a tabela de categorias usando o category_id
    $stmt = $conn->prepare("
        SELECT e.*, c.name as category_name, c.color as category_color 
        FROM expenses_trash e 
        LEFT JOIN categories c ON e.category_id = c.id 
        ORDER BY e.transaction_date DESC
    ");
    
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Erro na Query: ' . $conn->error]);
        return;
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    echo json_encode(['success' => true, 'data' => $data]);
}

function restore_expense($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?? $_POST['id'] ?? null;
    $conn->begin_transaction();
    try {
        $stmt1 = $conn->prepare("INSERT INTO expenses SELECT * FROM expenses_trash WHERE id = ?");
        $stmt1->bind_param("i", $id);
        if (!$stmt1->execute() || $stmt1->affected_rows === 0) throw new Exception("Erro ao restaurar a transação.");
        
        $stmt2 = $conn->prepare("DELETE FROM expenses_trash WHERE id = ?");
        $stmt2->bind_param("i", $id);
        $stmt2->execute();
        
        $conn->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function permanent_delete_expense($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?? $_POST['id'] ?? null;
    $stmt = $conn->prepare("DELETE FROM expenses_trash WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao excluir permanentemente.']);
    }
    $stmt->close();
}


// ======================= LIXEIRA DE DESPESAS =======================

function update_expense_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? null;
    
    $allowed_fields = ['establishment', 'debtor', 'transaction_date', 'amount', 'status', 'category_id'];

    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos ou campo não permitido.']);
        return;
    }

    $param_type = 's'; // Padrão é string
    $param_value = $value;

    if ($field === 'amount') {
        if (!is_numeric($value)) { echo json_encode(['success' => false, 'message' => 'O valor deve ser numérico.']); return; }
        $param_type = 'd';
        $param_value = (float)$value;
    } elseif ($field === 'transaction_date') {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) { echo json_encode(['success' => false, 'message' => 'Formato de data inválido. Use AAAA-MM-DD.']); return; }
    } elseif ($field === 'status' && !in_array($value, ['pago', 'pendente', 'vencido'])) {
        echo json_encode(['success' => false, 'message' => 'Status inválido.']); return;
    } elseif ($field === 'debtor' && ($value === '' || $value === 'Nenhum')) {
        $param_value = null;
    }
    
    $stmt = $conn->prepare("UPDATE expenses SET `{$field}` = ? WHERE id = ?");
    $stmt->bind_param($param_type . "i", $param_value, $id);

    if ($stmt->execute()) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => 'Despesa atualizada com sucesso.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar no banco de dados: ' . $stmt->error]);
    }
    $stmt->close();
}


// ======================= FUNÇÕES GENÉRICAS ATUALIZADAS =======================

function delete_transaction($table_name, $conn) {
    // Adicionado 'loans' para segurança
    $allowed_tables = ['revenues', 'expenses', 'card_transactions', 'account_transactions', 'loans']; 
    if (!in_array($table_name, $allowed_tables)) {
        echo json_encode(['success' => false, 'message' => 'Operação não permitida nesta tabela.']);
        return;
    }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }
    
    // Lógica para deletar arquivo de comprovante (e boleto para loans) se existir
    $path_columns = ['receipt_path'];
    if ($table_name === 'loans') {
        $path_columns[] = 'boleto_path';
    }
    $path_cols_select = implode(', ', $path_columns);
    
    $stmt_path = $conn->prepare("SELECT {$path_cols_select} FROM {$table_name} WHERE id = ?");
    $stmt_path->bind_param("i", $id);
    if ($stmt_path->execute()) {
        $path_res = $stmt_path->get_result();
        if ($paths = $path_res->fetch_assoc()) {
            foreach ($paths as $path_key => $file_path) {
                if (!empty($file_path) && file_exists($file_path)) {
                    unlink($file_path);
                }
            }
        }
    }
    $stmt_path->close();

    $stmt = $conn->prepare("DELETE FROM {$table_name} WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Registro apagado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar.']);
    }
    $stmt->close();
}

function upload_generic_receipt($table_name, $folder_name, $conn) {
    // Adicionado 'loans' para permitir upload de comprovante de empréstimo.
    $allowed_tables = ['revenues', 'expenses', 'invoices', 'loans']; 
    if (!in_array($table_name, $allowed_tables)) {
         echo json_encode(['success' => false, 'message' => 'Operação de upload não permitida para esta tabela.']);
        return;
    }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id || !isset($_FILES['receiptFile']) || $_FILES['receiptFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Dados de upload inválidos.']);
        return;
    }

    // Determina a coluna de data para o caminho do arquivo
    $date_column = ($table_name === 'invoices') ? 'invoice_date' : (($table_name === 'loans') ? 'loan_date' : 'transaction_date');
    $stmt_date = $conn->prepare("SELECT {$date_column} FROM {$table_name} WHERE id = ?");
    $stmt_date->bind_param("i", $id);
    $stmt_date->execute();
    $transaction = $stmt_date->get_result()->fetch_assoc();
    $stmt_date->close();
    if (!$transaction) {
        echo json_encode(['success' => false, 'message' => 'Registro não encontrado.']);
        return;
    }

    $targetPath = handle_dynamic_file_upload($_FILES['receiptFile'], $transaction[$date_column], $folder_name);
    if (!$targetPath) return;

    $status_update_clause = '';
    if ($table_name === 'revenues') {
        $status_update_clause = ", status = 'recebido'";
    } elseif ($table_name === 'expenses' || $table_name === 'invoices' || $table_name === 'loans') {
        // Para despesas, faturas e empréstimos, o upload de comprovante é um indicativo de pagamento.
        $status_update_clause = ", status = 'pago'";
    }
    
    $stmt = $conn->prepare("UPDATE {$table_name} SET receipt_path = ? {$status_update_clause} WHERE id = ?");
    $stmt->bind_param("si", $targetPath, $id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Comprovante anexado.', 'receipt_path' => $targetPath, 'status' => 'pago']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao vincular comprovante.']);
    }
    $stmt->close();
}

function handle_dynamic_file_upload($file, $transactionDate, $type) {
    // A função normalize_string foi movida para o início do arquivo.
    $formatter = new IntlDateFormatter('pt_BR', IntlDateFormatter::LONG, IntlDateFormatter::NONE, null, null, 'MMMM');
    $dateObject = new DateTime($transactionDate);
    $year = $dateObject->format('Y');
    $month = strtolower(normalize_string($formatter->format($dateObject))); // Usa normalize para remover acentos
    
    $uploadDir = "../envios/{$type}/{$year}/{$month}/";
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
        echo json_encode(['success' => false, 'message' => 'Falha ao criar diretório de uploads.']); return false;
    }

    // --- Nova lógica de nomenclatura com horário no final ---
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = pathinfo($file['name'], PATHINFO_FILENAME);
    
    // Deixa o nome original limpo e seguro contra caracteres especiais
    $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
    
    // Captura o horário atual no formato: Hora-Minuto-Segundo (ex: 16-22-45)
    $horario = date('H-i-s'); 

    // Une tudo: NomeOriginal_16-22-45.jpeg
    $targetPath = $uploadDir . $safeFilename . '_' . $horario . '.' . $ext;
    // --------------------------------------------------------

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return $targetPath;
    } else {
        echo json_encode(['success' => false, 'message' => 'Falha ao salvar o arquivo.']); return false;
    }
}

// ======================= NOVAS FUNÇÕES PARA LEMBRETES =======================
function get_reminders_status($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    $stmt = $conn->prepare("SELECT reminder_name, status FROM reminders_status WHERE status_year = ? AND status_month = ? AND status > 0");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $statuses = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    echo json_encode(['success' => true, 'statuses' => $statuses]);
}

function toggle_reminder_status($conn) {
    $name = $_POST['name'] ?? '';
    $year = filter_input(INPUT_POST, 'year', FILTER_VALIDATE_INT);
    $month = filter_input(INPUT_POST, 'month', FILTER_VALIDATE_INT);
    // Validar se o status é 0, 1 ou 2
    $status = isset($_POST['status']) ? filter_var($_POST['status'], FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 2]]) : false;

    if (empty($name) || !$year || !$month || $status === false) {
        echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO reminders_status (reminder_name, status_year, status_month, status) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = ?");
    $stmt->bind_param("siiii", $name, $year, $month, $status, $status);
    
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Status do lembrete atualizado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar o banco de dados: ' . $stmt->error]);
    }
    $stmt->close();
}
// ======================= FIM DAS NOVAS FUNÇÕES =======================

// ===== NOVA FUNÇÃO ADICIONADA =====
/**
 * Busca o mês e o ano de vencimento da fatura de cartão mais recente.
 * Identifica faturas de cartão comparando o nome do fornecedor com os nomes dos bancos cadastrados.
 */
function get_latest_card_invoice_month($conn) {
    // 1. Busca os nomes dos bancos cadastrados na tabela de cartões.
    $card_banks_result = $conn->query("SELECT DISTINCT bank_name FROM credit_cards");
    if (!$card_banks_result || $card_banks_result->num_rows === 0) {
        // Se não houver cartões, retorna o mês e ano atuais como padrão.
        echo json_encode(['success' => true, 'month' => date('n'), 'year' => date('Y')]);
        return;
    }

    $bank_names = [];
    while ($row = $card_banks_result->fetch_assoc()) {
        // Extrai apenas a primeira palavra do nome do banco para uma correspondência mais flexível (ex: "Nubank" de "Nubank Familia")
        $parts = explode(' ', $row['bank_name']);
        if (!empty($parts[0])) {
            $bank_names[] = $parts[0];
        }
    }
    $bank_names = array_unique($bank_names);

    if (empty($bank_names)) {
        echo json_encode(['success' => true, 'month' => date('n'), 'year' => date('Y')]);
        return;
    }

    // 2. Constrói uma consulta dinâmica para procurar faturas cujo fornecedor comece com um dos nomes de banco.
    $where_conditions = [];
    $params = [];
    $types = '';
    foreach ($bank_names as $name) {
        $where_conditions[] = "vendor LIKE ?";
        $params[] = $name . '%';
        $types .= 's';
    }
    $where_clause = implode(' OR ', $where_conditions);

    // 3. Executa a consulta para encontrar a fatura mais recente que corresponda e retorna seu mês/ano de vencimento.
    $sql = "SELECT MONTH(invoice_date) as month, YEAR(invoice_date) as year
            FROM invoices
            WHERE {$where_clause}
            ORDER BY invoice_date DESC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        // Se encontrou, retorna o mês/ano da fatura.
        echo json_encode(['success' => true, 'month' => (int)$row['month'], 'year' => (int)$row['year']]);
    } else {
        // Se não encontrou nenhuma fatura correspondente, retorna o mês/ano atuais.
        echo json_encode(['success' => true, 'month' => date('n'), 'year' => date('Y')]);
    }
    $stmt->close();
}

function get_full_report($conn) {
    $report = [
        'paid_summary' => [
            'overall_total' => 0,
            'by_year' => [],
            'by_month' => []
        ],
        'pending_invoices' => [],
        'upcoming_invoices' => [],
        'overdue_invoices' => []
    ];

    // 1. Resumo de Pagamentos
    // IGNORA LOANS
    $paid_total_res = $conn->query("SELECT SUM(amount) as total FROM invoices WHERE status = 'pago'");
    if ($row = $paid_total_res->fetch_assoc()) {
        $report['paid_summary']['overall_total'] = (float)$row['total'];
    }

    // IGNORA LOANS
    $paid_by_year_res = $conn->query("SELECT YEAR(payment_date) as year, SUM(amount) as total FROM invoices WHERE status = 'pago' AND payment_date IS NOT NULL GROUP BY YEAR(payment_date) ORDER BY year DESC");
    $report['paid_summary']['by_year'] = $paid_by_year_res->fetch_all(MYSQLI_ASSOC);

    // IGNORA LOANS
    $paid_by_month_res = $conn->query("SELECT MONTH(payment_date) as month, MONTHNAME(payment_date) as month_name, SUM(amount) as total FROM invoices WHERE status = 'pago' AND payment_date IS NOT NULL GROUP BY MONTH(payment_date), MONTHNAME(payment_date) ORDER BY month ASC");
    $report['paid_summary']['by_month'] = $paid_by_month_res->fetch_all(MYSQLI_ASSOC);


    // 2. Faturas Pendentes, Vencendo e Vencidas
    $statuses = ['pendente', 'a-vencer', 'vencido'];
    $stmt = $conn->prepare("SELECT vendor, amount, MONTHNAME(invoice_date) as month_name, YEAR(invoice_date) as year, status FROM invoices WHERE status IN (?, ?, ?) ORDER BY invoice_date ASC");
    $stmt->bind_param("sss", $statuses[0], $statuses[1], $statuses[2]);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        switch ($row['status']) {
            case 'pendente':
                $report['pending_invoices'][] = $row;
                break;
            case 'a-vencer':
                $report['upcoming_invoices'][] = $row;
                break;
            case 'vencido':
                $report['overdue_invoices'][] = $row;
                break;
        }
    }
    $stmt->close();

    echo json_encode(['success' => true, 'data' => $report]);
}

// --- NOVA FUNÇÃO PARA A TELA DE DEBUG ---
function get_comparison_data($conn) {
    $card_id_1 = filter_input(INPUT_GET, 'card_id_1', FILTER_VALIDATE_INT);
    $card_id_2 = filter_input(INPUT_GET, 'card_id_2', FILTER_VALIDATE_INT);
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    $data = [
        'transactions1' => [],
        'transactions2' => []
    ];

    if (!$card_id_1 && !$card_id_2) {
        echo json_encode(['success' => true, 'data' => $data]);
        return;
    }

    $query_date = new DateTime("$year-$month-01");
    $query_date->modify('-1 month');
    $statement_year = (int)$query_date->format('Y');
    $statement_month = (int)$query_date->format('n');

    $sql = "SELECT * FROM card_transactions WHERE card_id = ? AND statement_year = ? AND statement_month = ? ORDER BY transaction_date ASC, amount ASC";

    // Busca transações para o Cartão 1
    if ($card_id_1) {
        $stmt1 = $conn->prepare($sql);
        $stmt1->bind_param("iii", $card_id_1, $statement_year, $statement_month);
        $stmt1->execute();
        $result1 = $stmt1->get_result();
        $data['transactions1'] = $result1->fetch_all(MYSQLI_ASSOC);
        $stmt1->close();
    }
    
    // Busca transações para o Cartão 2
    if ($card_id_2) {
        $stmt2 = $conn->prepare($sql);
        $stmt2->bind_param("iii", $card_id_2, $statement_year, $statement_month);
        $stmt2->execute();
        $result2 = $stmt2->get_result();
        $data['transactions2'] = $result2->fetch_all(MYSQLI_ASSOC);
        $stmt2->close();
    }
    
    echo json_encode(['success' => true, 'data' => $data]);
}


// --- NOVAS FUNÇÕES PARA CARTÕES ---

function get_cards($conn) {
    $result = $conn->query("SELECT * FROM credit_cards ORDER BY bank_name ASC");
    $cards = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'cards' => $cards]);
}

function add_card($conn) {
    $bank_name = $_POST['bank_name'] ?? '';
    $card_brand = $_POST['card_brand'] ?? '';

    if (empty($bank_name) || empty($card_brand)) {
        echo json_encode(['success' => false, 'message' => 'Nome do banco e bandeira são obrigatórios.']);
        return;
    }
    
    $stmt = $conn->prepare("INSERT INTO credit_cards (bank_name, card_brand) VALUES (?, ?)");
    $stmt->bind_param("ss", $bank_name, $card_brand);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Cartão adicionado com sucesso.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao adicionar cartão: ' . $stmt->error]);
    }
    $stmt->close();
}

function delete_card($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID do cartão inválido.']); return; }

    $stmt = $conn->prepare("DELETE FROM credit_cards WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Cartão apagado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar: ' . $stmt->error]);
    }
    $stmt->close();
}

function get_card_transactions($conn) {
    $card_id = filter_input(INPUT_GET, 'card_id', FILTER_VALIDATE_INT);
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
    $specific_date = filter_input(INPUT_GET, 'specific_date');

    if ($card_id === null) { echo json_encode(['success' => false, 'message' => 'Cartão não selecionado.']); return; }

    // Query atualizada para buscar dados da categoria
    $query = "SELECT ct.*, c.name as category_name, c.color as category_color 
              FROM card_transactions ct 
              LEFT JOIN categories c ON ct.category_id = c.id 
              WHERE 1=1";
    $params = [];
    $types = "";

    if ($card_id > 0) {
        $query .= " AND ct.card_id = ?";
        $params[] = $card_id;
        $types .= "i";
    }

    if ($specific_date) {
        $query .= " AND ct.transaction_date = ?";
        $params[] = $specific_date;
        $types .= "s";
    } else {
        $date = new DateTime("$year-$month-01");
        $date->modify('-1 month');
        $stmt_year = (int)$date->format('Y');
        $stmt_month = (int)$date->format('n');
        $query .= " AND ct.statement_year = ? AND ct.statement_month = ?";
        $params[] = $stmt_year;
        $params[] = $stmt_month;
        $types .= "ii";
    }

    $stmt = $conn->prepare($query);
    if (!empty($params)) { $stmt->bind_param($types, ...$params); }
    $stmt->execute();
    $result = $stmt->get_result();
    $transactions = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    echo json_encode(['success' => true, 'transactions' => $transactions]);
}



function get_previsao_transactions($conn) {
    $card_id = filter_input(INPUT_GET, 'card_id', FILTER_VALIDATE_INT);
    // Este e o mes/ano de VENCIMENTO que estamos prevendo
    $forecast_due_year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $forecast_due_month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    // O numero absoluto de meses para a data de vencimento da previsao
    $forecast_due_abs_month = ($forecast_due_year * 12) + $forecast_due_month;

    $params = [];
    $types = "";
    
    // Pre-filter SQL based on card_id
    $card_filter_sql = "";
    if ($card_id) {
        // Se um card_id foi fornecido (nao e 0), aplica o filtro
        $card_filter_sql = " AND card_id = ? ";
        $params[] = $card_id;
        $types .= "i";
    }

    // 1. InstallmentData:
    //    - Pega todas as parcelas
    // 2. LatestInstallmentRecords:
    //    - Para cada purchase_id (grupo), encontra a parcela mais recente
    // 3. LatestInstallments:
    //    - Filtra para ter apenas o registro dessa parcela mais recente
    // 4. Query Final:
    //    - Projeta essa parcela para o futuro
    
    $sql = "
        WITH InstallmentData AS (
            SELECT 
                id, card_id, transaction_date, establishment, devedor, details, amount,
                statement_month, statement_year, purchase_id,
                
                -- CORRECAO 2.0: Usa NULLIF para evitar erro em strings vazias
                CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(details, '/', 1), ' ', -1), '[^0-9]', ''), ''), 0) AS UNSIGNED) as current_installment,
                
                -- CORRECAO 2.0: Usa NULLIF para evitar erro em strings vazias
                CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(details, '/', -1), '[^0-9]', ''), ''), 0) AS UNSIGNED) as total_installments
            FROM 
                card_transactions
            WHERE 
                purchase_id IS NOT NULL -- Apenas transacoes agrupadas
                AND details IS NOT NULL AND details LIKE '%/%' -- Apenas parcelas
                $card_filter_sql
        ),
        LatestInstallmentRecords AS (
            SELECT 
                *,
                -- Encontra o ID da parcela mais recente (maior current_installment) dentro do grupo purchase_id
                FIRST_VALUE(id) OVER (
                    PARTITION BY purchase_id 
                    ORDER BY current_installment DESC, transaction_date DESC, id DESC
                ) as latest_record_id
            FROM InstallmentData
        ),
        LatestInstallments AS (
            -- Filtra para pegar apenas o registro da parcela mais recente de cada compra
            SELECT * FROM LatestInstallmentRecords WHERE id = latest_record_id
        )
        SELECT 
            -- O 'amount' selecionado aqui agora e o da *parcela mais recente*
            id, card_id, transaction_date, establishment, devedor, details, amount,
            statement_month, statement_year, current_installment, total_installments, purchase_id,
            -- Calcula o 'mes de vencimento absoluto' desta parcela mais recente
            ( (statement_year * 12) + statement_month + 1 ) as latest_due_abs_month
        FROM 
            LatestInstallments
        HAVING
            -- Calcula a diferenca de meses entre o mes da previsao e o mes da ultima parcela
            ( {$forecast_due_abs_month} - latest_due_abs_month ) >= 0
            AND
            -- Verifica se a parcela projetada ainda esta dentro do total de parcelas
            ( current_installment + ( {$forecast_due_abs_month} - latest_due_abs_month ) ) <= total_installments
    ";

    $stmt = $conn->prepare($sql);
    // Apenas binda o parametro se ele existir (se $card_id nao for 0)
    if ($card_id) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        // A logica de projecao mudou
        $month_diff = $forecast_due_abs_month - $row['latest_due_abs_month'];
        $forecast_installment_num = $row['current_installment'] + $month_diff;
        
        // Recria o 'details' para a parcela projetada
        $row['details'] = "Parcela {$forecast_installment_num}/{$row['total_installments']}";
        
        // Recria o 'establishment' para a parcela projetada
        $original_establishment = $row['establishment'];
        $clean_name = $original_establishment;
        
        $parcela_pos = strpos($clean_name, 'Parcela ');
        
        if ($parcela_pos !== false) {
            $clean_name = substr($clean_name, 0, $parcela_pos);
        }
        
        // Tira tambem o formato (XX/YY) do nome do estabelecimento
        $parcela_pos_alt = strpos($clean_name, '(');
         if ($parcela_pos_alt !== false) {
            $clean_name = substr($clean_name, 0, $parcela_pos_alt);
        }
        
        $clean_name = rtrim($clean_name, ' -'); 

        $row['establishment'] = "{$clean_name} - Parcela {$forecast_installment_num}/{$row['total_installments']}";

        // O $row['amount'] ja e o valor correto (da ultima parcela), entao nao precisa ser modificado.
        $transactions[] = $row;
    }
    $stmt->close();
    
    echo json_encode(['success' => true, 'transactions' => $transactions]);
}

   // ======================= FUNÇÃO PARA PREVISÃO CONSOLIDADA (VERSÃO FINAL CORRIGIDA) =======================
    function get_full_forecast($conn) {
        $card_id = filter_input(INPUT_GET, 'card_id', FILTER_VALIDATE_INT);
        $forecast_due_year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
        $forecast_due_month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

        // --- INÍCIO DA CORREÇÃO ---
        // Determina se o mês solicitado é no futuro ou no presente/passado
        date_default_timezone_set('America/Sao_Paulo'); // Garante o fuso horário correto
        $current_year = (int)date('Y');
        $current_month = (int)date('n');
        
        // Converte as datas para um número absoluto de meses para comparação
        $requested_abs_month = ($forecast_due_year * 12) + $forecast_due_month;
        $current_abs_month = ($current_year * 12) + $current_month;
        
        // É considerado "futuro" APENAS se for estritamente maior que o mês atual
        $is_future = $requested_abs_month > $current_abs_month;
        // --- FIM DA CORREÇÃO ---


        // --- 1. LÓGICA DE PREVISÃO DE CARTÕES ---
        $card_forecast = [];

        // Calcula o mês do *extrato* (statement)
        $query_date = new DateTime("$forecast_due_year-$forecast_due_month-01");
        $query_date->modify('-1 month');
        $statement_year = (int)$query_date->format('Y');
        $statement_month = (int)$query_date->format('n');
        
        
        if ($is_future) {
            // ==========================================================
            // MODO FUTURO: Usa a lógica de PROJEÇÃO que você já tinha
            // ==========================================================
            
            // --- PARTE A: TRANSAÇÕES "NÃO PARCELADAS" (À VISTA) ---
            // (Esta parte busca transações à vista do *mês anterior* para projetar)
            
            // NÃO USAMOS ESTA PARTE PARA O FUTURO, POIS SÓ QUEREMOS PARCELAS
            /* $card_filter_sql_A = "";
            $params_A = [$statement_year, $statement_month]; // Mês anterior
            $types_A = "ii";
            if ($card_id) { 
                $card_filter_sql_A = " AND card_id = ? ";
                $params_A[] = $card_id;
                $types_A .= "i";
            }
            $sql_non_installments = 
                "SELECT * FROM card_transactions 
                 WHERE statement_year = ? AND statement_month = ? 
                 $card_filter_sql_A
                 AND (details IS NULL OR details NOT LIKE '%/%')"; 

            $stmt_non_installments = $conn->prepare($sql_non_installments);
            $stmt_non_installments->bind_param($types_A, ...$params_A);
            $stmt_non_installments->execute();
            $result_non_installments = $stmt_non_installments->get_result();
            while ($row = $result_non_installments->fetch_assoc()) {
                $card_forecast[] = $row; 
            }
            $stmt_non_installments->close();
            */
            // NOTA: Decidi comentar a Parte A (acima) pois uma "previsão" futura
            // real só deve conter parcelas conhecidas, e não gastos à vista do mês anterior.
            // Se quiser que a previsão inclua gastos à vista do mês passado, descomente o bloco acima.


            // --- PARTE B: PREVISÃO DE FUTURAS "PARCELADAS" (COM NOVO GROUPING SINTÉTICO) ---
            $forecast_due_abs_month = ($forecast_due_year * 12) + $forecast_due_month;
            
            $card_filter_sql_B = "";
            $params_B = [];
            $types_B = "";
            if ($card_id) { 
                $card_filter_sql_B = " AND card_id = ? ";
                $params_B[] = $card_id;
                $types_B .= "i";
            }

            $sql_installments = "
                WITH InstallmentData AS (
                    SELECT 
                        id, card_id, transaction_date, establishment, devedor, details, amount,
                        statement_month, statement_year,
                        
                        CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(details, '/', 1), ' ', -1), '[^0-9]', ''), ''), 0) AS UNSIGNED) as current_installment,
                        CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(details, '/', -1), '[^0-9]', ''), ''), 0) AS UNSIGNED) as total_installments,
                        
                        TRIM(BOTH ' -' FROM 
                            REGEXP_REPLACE(
                                REGEXP_REPLACE(
                                    REGEXP_REPLACE(establishment, 'Parcela [0-9]+/[0-9]+', ''), 
                                    '\\\\([0-9]+/[0-9]+\\\\)', ''
                                ),
                                'Antecipada - ', '' 
                            )
                        ) AS cleaned_establishment

                    FROM 
                        card_transactions
                    WHERE 
                        1=1 
                        $card_filter_sql_B 
                        AND details IS NOT NULL AND details LIKE '%/%'
                ),
                SyntheticGrouping AS (
                    SELECT 
                        *,
                        CONCAT(card_id, '|', cleaned_establishment, '|', total_installments, '|', ROUND(amount, 0)) as synthetic_purchase_id
                    FROM InstallmentData
                ),
                LatestInstallmentRecords AS (
                    SELECT 
                        *,
                        FIRST_VALUE(id) OVER (
                            PARTITION BY synthetic_purchase_id 
                            ORDER BY current_installment DESC, transaction_date DESC, id DESC
                        ) as latest_record_id
                    FROM SyntheticGrouping
                ),
                LatestInstallments AS (
                    SELECT * FROM LatestInstallmentRecords WHERE id = latest_record_id
                )
                SELECT 
                    id, card_id, transaction_date, establishment, devedor, details, amount,
                    statement_month, statement_year, current_installment, total_installments,
                    ( (statement_year * 12) + statement_month + 1 ) as latest_due_abs_month
                FROM 
                    LatestInstallments
                HAVING
                    ( {$forecast_due_abs_month} - latest_due_abs_month ) >= 0
                    AND
                    ( current_installment + ( {$forecast_due_abs_month} - latest_due_abs_month ) ) <= total_installments
            ";

            $stmt_installments = $conn->prepare($sql_installments);
            if ($card_id) { 
                $stmt_installments->bind_param($types_B, ...$params_B);
            }
            $stmt_installments->execute();
            $result_installments = $stmt_installments->get_result();
            
            while ($row = $result_installments->fetch_assoc()) {
                // Recria o 'details' e 'establishment' para a parcela projetada
                $month_diff = $forecast_due_abs_month - $row['latest_due_abs_month'];
                $forecast_installment_num = $row['current_installment'] + $month_diff;
                $row['details'] = "Parcela {$forecast_installment_num}/{$row['total_installments']}";
                
                $original_establishment = $row['establishment'];
                $clean_name = $original_establishment;
                $parcela_pos = strpos($clean_name, 'Parcela ');
                if ($parcela_pos !== false) { $clean_name = substr($clean_name, 0, $parcela_pos); }
                $parcela_pos_alt = strpos($clean_name, '(');
                if ($parcela_pos_alt !== false) { $clean_name = substr($clean_name, 0, $parcela_pos_alt); }
                $clean_name = rtrim($clean_name, ' -'); 
                $row['establishment'] = "{$clean_name} - Parcela {$forecast_installment_num}/{$row['total_installments']}";
                
                $card_forecast[] = $row; // Adiciona a parcela futura na lista
            }
            $stmt_installments->close();

        } else {
            // =================================================================
            // MODO HISTÓRICO: Usa a lógica simples da tela "Cartões"
            // =================================================================
            
            $sql = "SELECT * FROM card_transactions WHERE statement_year = ? AND statement_month = ?";
            $params = [$statement_year, $statement_month];
            $types = "ii";

            if ($card_id > 0) { // $card_id 0 significa "Todos"
                $sql .= " AND card_id = ?";
                $params[] = $card_id;
                $types .= "i";
            }
            
            $sql .= " ORDER BY transaction_date ASC";

            $stmt_historical = $conn->prepare($sql);
            $stmt_historical->bind_param($types, ...$params);
            $stmt_historical->execute();
            $result_historical = $stmt_historical->get_result();
            while ($row = $result_historical->fetch_assoc()) {
                $card_forecast[] = $row; // Adiciona os dados históricos reais
            }
            $stmt_historical->close();
        }
        
        // --- FIM DO BLOCO DE CARTÕES ---

        // --- 2. LÓGICA DE FATURAS (BOLETOS) ---
        // (Esta parte permanece idêntica)
        $stmt_invoices = $conn->prepare("SELECT id, vendor as establishment, devedor, amount, 'Fatura/Boleto' as details, invoice_date as transaction_date 
                                         FROM invoices 
                                         WHERE YEAR(invoice_date) = ? AND MONTH(invoice_date) = ?
                                         AND devedor IS NOT NULL");
        $stmt_invoices->bind_param("ii", $forecast_due_year, $forecast_due_month);
        $stmt_invoices->execute();
        $invoices = $stmt_invoices->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_invoices->close();

        // --- 3. LÓGICA DE DÉBITO EM CONTA ---
        // (Esta parte permanece idêntica)
        $stmt_debits = $conn->prepare("SELECT id, establishment, devedor, amount, 'Débito em Conta' as details, transaction_date 
                                       FROM account_transactions 
                                       WHERE transaction_year = ? AND transaction_month = ?
                                       AND devedor IS NOT NULL");
        $stmt_debits->bind_param("ii", $forecast_due_year, $forecast_due_month);
        $stmt_debits->execute();
        $debits = $stmt_debits->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_debits->close();

        // --- 4. RETORNO CONSOLIDADO ---
        echo json_encode([
            'success' => true,
            'cards' => $card_forecast, // Esta variável agora está correta
            'invoices' => $invoices,
            'debits' => $debits
        ]);
    }
    // ======================= FIM DA NOVA FUNÇÃO =======================




// --- NOVAS FUNÇÕES PARA A LIXEIRA ---


function delete_card_transaction($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID da transação inválido.']); return; }

    // MÁGICA DINÂMICA: Lê as colunas da tabela original automaticamente
    $cols_result = $conn->query("SHOW COLUMNS FROM card_transactions");
    $insert_cols = ['original_id'];
    $select_cols = ['id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    // 1. Copia para a tabela de lixeira
    $stmt_copy = $conn->prepare("INSERT INTO card_transactions_trash ($insert_str) SELECT $select_str FROM card_transactions WHERE id = ?");
    $stmt_copy->bind_param("i", $id);
    $stmt_copy->execute();
    $stmt_copy->close();

    // 2. Apaga da tabela original
    $stmt = $conn->prepare("DELETE FROM card_transactions WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Transação movida para Apagados.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar transação: ' . $stmt->error]);
    }
    $stmt->close();
}

function delete_all_card_transactions($conn) {
    $ids_input = $_POST['ids'] ?? '';
    if (empty($ids_input)) { echo json_encode(['success' => false, 'message' => 'Nenhum ID de transação fornecido.']); return; }

    $ids = is_array($ids_input) ? $ids_input : explode(',', $ids_input);
    $ids = array_filter($ids, 'is_numeric');
    $ids = array_map('intval', $ids);
    if (empty($ids)) { echo json_encode(['success' => false, 'message' => 'IDs de transação inválidos.']); return; }

    // MÁGICA DINÂMICA
    $cols_result = $conn->query("SHOW COLUMNS FROM card_transactions");
    $insert_cols = ['original_id'];
    $select_cols = ['id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    // 1. Copia para a tabela de lixeira em lote
    $stmt_copy = $conn->prepare("INSERT INTO card_transactions_trash ($insert_str) SELECT $select_str FROM card_transactions WHERE id IN ($placeholders)");
    $stmt_copy->bind_param($types, ...$ids);
    $stmt_copy->execute();
    $stmt_copy->close();

    // 2. Apaga da tabela original
    $stmt = $conn->prepare("DELETE FROM card_transactions WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => count($ids) . ' transações movidas para Apagados.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar transações: ' . $stmt->error]);
    }
    $stmt->close();
}

function restore_card_transaction($conn) {
    $trash_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$trash_id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    // MÁGICA DINÂMICA INVERSA (Traz de volta)
    $cols_result = $conn->query("SHOW COLUMNS FROM card_transactions");
    $insert_cols = ['id'];
    $select_cols = ['original_id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    // Restaura inserindo novamente na tabela original
    $stmt_restore = $conn->prepare("INSERT IGNORE INTO card_transactions ($insert_str) SELECT $select_str FROM card_transactions_trash WHERE id = ?");
    $stmt_restore->bind_param("i", $trash_id);
    
    if ($stmt_restore->execute()) {
        // Apaga da lixeira
        $stmt_del = $conn->prepare("DELETE FROM card_transactions_trash WHERE id = ?");
        $stmt_del->bind_param("i", $trash_id);
        $stmt_del->execute();
        $stmt_del->close();
        
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Transação restaurada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao restaurar: ' . $stmt_restore->error]);
    }
    $stmt_restore->close();
}

function get_trashed_card_transactions($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    // Lógica da tela principal de retroceder 1 mês para bater com a fatura
    $query_date = new DateTime("$year-$month-01");
    $query_date->modify('-1 month');
    $statement_year = (int)$query_date->format('Y');
    $statement_month = (int)$query_date->format('n');

    // A MÁGICA AQUI: Puxamos t.* (tudo do cartão) e juntamos com o nome/cor da categoria
    $stmt = $conn->prepare("
        SELECT t.*, c.name as category_name, c.color as category_color 
        FROM card_transactions_trash t 
        LEFT JOIN categories c ON t.category_id = c.id 
        WHERE t.statement_year = ? AND t.statement_month = ? 
        ORDER BY t.deleted_at DESC
    ");
    $stmt->bind_param("ii", $statement_year, $statement_month);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $transactions = $result->fetch_all(MYSQLI_ASSOC);
        
        // Mantive o nome 'transactions' (em vez de 'data') para respeitar o padrão do seu arquivo!
        echo json_encode(['success' => true, 'transactions' => $transactions]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao buscar lixeira: ' . $stmt->error]);
    }
    
    $stmt->close();
}

function hard_delete_card_transaction($conn) {
    $trash_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$trash_id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    $stmt = $conn->prepare("DELETE FROM card_transactions_trash WHERE id = ?");
    $stmt->bind_param("i", $trash_id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Excluído definitivamente.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao excluir: ' . $stmt->error]);
    }
    $stmt->close();
}

function update_card_transaction_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? null;
    
    // category_id ADICIONADO à whitelist
    $allowed_fields = ['establishment', 'description', 'devedor', 'transaction_date', 'amount', 'category_id', 'details'];

    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos.']);
        return;
    }

    $param_type = 's'; 
    $param_value = $value;

    if ($field === 'amount') {
        if (!is_numeric($value)) { echo json_encode(['success' => false, 'message' => 'O valor deve ser numérico.']); return; }
        $param_type = 'd';
        $param_value = (float)$value;
    } elseif ($field === 'category_id') {
        $param_type = 'i';
        $param_value = !empty($value) ? (int)$value : null;
    } elseif ($field === 'transaction_date') {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            echo json_encode(['success' => false, 'message' => 'Formato de data inválido.']);
            return;
        }
    } elseif ($field === 'devedor' && ($value === '' || $value === 'Nenhum')) {
        $param_value = null;
    }
    
    $stmt = $conn->prepare("UPDATE card_transactions SET `{$field}` = ? WHERE id = ?");
    $stmt->bind_param($param_type . "i", $param_value, $id);

    if ($stmt->execute()) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => 'Campo atualizado com sucesso.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar: ' . $stmt->error]);
    }
    $stmt->close();
}



// --- Funções da API (GET) ---

function get_default_reminders($conn) {
    // Ordena pelo display_order para respeitar o Drag and Drop do Admin
    $result = $conn->query("SELECT * FROM default_reminders WHERE status = 'ativo' ORDER BY display_order ASC, id ASC");
    $reminders = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'reminders' => $reminders]);
}
function get_invoices($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);
    // Atualiza para 'pendente' apenas se não for manual e a data estiver longe ou for antiga (mas não vencida)
    $conn->query("UPDATE invoices SET status = 'pendente' WHERE status_manual = 0 AND status = 'a-vencer' AND (invoice_date > DATE_ADD(CURDATE(), INTERVAL 3 DAY) OR invoice_date < CURDATE())");
    // Atualiza para 'a-vencer' (Vencendo) apenas se não for manual e estiver no prazo de 3 dias
    $conn->query("UPDATE invoices SET status = 'a-vencer' WHERE status_manual = 0 AND status = 'pendente' AND invoice_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)");
    // Atualiza para 'vencido' apenas se não for manual e a data passou
    $conn->query("UPDATE invoices SET status = 'vencido' WHERE status_manual = 0 AND status IN ('pendente', 'a-vencer') AND invoice_date < CURDATE()");
    $conn->commit();
    $stmt = $conn->prepare("SELECT * FROM invoices WHERE YEAR(invoice_date) = ? AND MONTH(invoice_date) = ? ORDER BY invoice_date DESC");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'invoices' => $invoices]);
}


// ======================= INICIO FUNÇÃO DE ANÁLISE INTEIRA (STATUS 100% MAPEADOS) =======================
function get_analytics_data($conn) {
    $year = $_GET['year'] ?? date('Y');
    $due_month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);
    $split_is_enabled = ($_GET['split'] ?? 'false') === 'true';

    $data = [];

    // --- Parte 1: Lógica para Faturas e Contas de Cartão ---
    $ignore_condition = "AND (devedor != 'Ignorar' OR devedor IS NULL)";
    $ignore_condition_expenses = "AND (debtor != 'Ignorar' OR debtor IS NULL)";
    $where_clause_invoices = "WHERE YEAR(invoice_date) = ? AND MONTH(invoice_date) = ?";
    $card_statement_date = (new DateTime("$year-$due_month-01"))->modify('-1 month');
    $card_statement_year = (int)$card_statement_date->format('Y');
    $card_statement_month = (int)$card_statement_date->format('n');
    $where_clause_cards = "WHERE statement_year = ? AND statement_month = ?";
    $where_clause_account = "WHERE transaction_year = ? AND transaction_month = ?";

    // Totais de status das faturas (pago, pendente, etc)
    $stmt_gerais = $conn->prepare("SELECT 
        COALESCE(SUM(CASE WHEN status = 'pago' THEN amount ELSE 0 END), 0) as total_paid,
        COALESCE(SUM(CASE WHEN status = 'pendente' THEN amount ELSE 0 END), 0) as total_pending,
        COALESCE(SUM(CASE WHEN status = 'vencido' THEN amount ELSE 0 END), 0) as total_overdue,
        COALESCE(SUM(CASE WHEN status = 'a-vencer' THEN amount ELSE 0 END), 0) as total_upcoming
        FROM invoices {$where_clause_invoices} {$ignore_condition}");
    $stmt_gerais->bind_param("ii", $year, $due_month);
    $stmt_gerais->execute();
    $data = $stmt_gerais->get_result()->fetch_assoc();
    $stmt_gerais->close();
    
    // Totais da Conta Corrente
    $stmt_acc = $conn->prepare("SELECT 
        COALESCE(SUM(CASE WHEN status = 'pago' THEN amount ELSE 0 END), 0) as acc_paid,
        COALESCE(SUM(CASE WHEN status = 'pendente' THEN amount ELSE 0 END), 0) as acc_pending
        FROM account_transactions {$where_clause_account} {$ignore_condition}");
    $stmt_acc->bind_param("ii", $year, $due_month);
    $stmt_acc->execute();
    $acc_result = $stmt_acc->get_result()->fetch_assoc();
    $stmt_acc->close();

    $data['total_paid'] += (float)$acc_result['acc_paid'];
    $data['total_pending'] += (float)$acc_result['acc_pending'];
    
    // Totais por devedor (faturas + cartões + CONTA CORRENTE)
    $sql_devedores = "
        SELECT devedor, SUM(amount) as total FROM (
            SELECT devedor, amount FROM invoices {$where_clause_invoices} {$ignore_condition}
            UNION ALL
            SELECT devedor, amount FROM card_transactions {$where_clause_cards} {$ignore_condition}
            UNION ALL
            SELECT devedor, amount FROM account_transactions {$where_clause_account} AND status IN ('pago', 'pendente') {$ignore_condition}
        ) as combined_transactions
        WHERE devedor IN ('Israel', 'Denise', 'Familia') GROUP BY devedor;";

    $stmt_devedores = $conn->prepare($sql_devedores);
    $stmt_devedores->bind_param("iiiiii", $year, $due_month, $card_statement_year, $card_statement_month, $year, $due_month);
    $stmt_devedores->execute();
    $rows_devedores = $stmt_devedores->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_devedores->close();
    
    $faturas_israel = 0; $faturas_denise = 0; $faturas_familia = 0;
    foreach ($rows_devedores as $row) {
        if ($row['devedor'] === 'Israel') $faturas_israel = (float)$row['total'];
        if ($row['devedor'] === 'Denise') $faturas_denise = (float)$row['total'];
        if ($row['devedor'] === 'Familia') $faturas_familia = (float)$row['total'];
    }

    // --- Parte 2: Lógica Corrigida para Saldo Final e Despesas Gerais ---
    $data['new_balance_cards'] = [];
    $balance_cards = [];

    // 1. Soma todos os salários e outras receitas
    $revenue_stmt = $conn->prepare("SELECT debtor, 
                SUM(CASE WHEN is_salary = 1 THEN amount ELSE 0 END) as total_salary,
                SUM(CASE WHEN is_salary = 0 THEN amount ELSE 0 END) as total_other_revenue
         FROM revenues 
         WHERE transaction_year = ? AND transaction_month = ? AND debtor IS NOT NULL
         GROUP BY debtor");
    $revenue_stmt->bind_param("ii", $year, $due_month);
    $revenue_stmt->execute();
    $revenues_result = $revenue_stmt->get_result();

    while($row = $revenues_result->fetch_assoc()){
        if (!isset($balance_cards[$row['debtor']])) {
            $balance_cards[$row['debtor']] = ['salary' => 0, 'revenue' => 0, 'expense' => 0, 'invoice_and_card_expense' => 0];
        }
        $balance_cards[$row['debtor']]['salary'] += (float)$row['total_salary'];
        $balance_cards[$row['debtor']]['revenue'] += (float)$row['total_other_revenue'];
    }
    $revenue_stmt->close();
    
    // 2. CORREÇÃO DEFINITIVA: Mapeamento completo dos status das despesas
    $expense_stmt = $conn->prepare("SELECT debtor, status, SUM(amount) as total FROM expenses {$where_clause_account} {$ignore_condition_expenses} GROUP BY debtor, status");
    $expense_stmt->bind_param("ii", $year, $due_month);
    $expense_stmt->execute();
    $expenses_result = $expense_stmt->get_result();
    
    $despesas_israel = 0; $despesas_denise = 0; $despesas_familia = 0;
    $despesas_pagas = 0; $despesas_pendentes = 0; $despesas_vencidas = 0; $despesas_a_vencer = 0;
    
    while($row = $expenses_result->fetch_assoc()){
        if (!isset($balance_cards[$row['debtor']])) {
            $balance_cards[$row['debtor']] = ['salary' => 0, 'revenue' => 0, 'expense' => 0, 'invoice_and_card_expense' => 0];
        }
        
        $valor = (float)$row['total'];
        
        // Atribui as despesas para a pessoa (para abater do Saldo Final)
        if ($row['debtor'] === 'Israel') $despesas_israel += $valor;
        if ($row['debtor'] === 'Denise') $despesas_denise += $valor;
        if ($row['debtor'] === 'Familia') $despesas_familia += $valor;
        
        // Separa as despesas por TODOS os status para o quadro "Status Faturas e Total Geral"
        $status = strtolower(trim($row['status'] ?? 'pago'));
        if ($status === 'pendente') {
            $despesas_pendentes += $valor;
        } elseif ($status === 'vencido') {
            $despesas_vencidas += $valor;
        } elseif ($status === 'a-vencer') {
            $despesas_a_vencer += $valor;
        } else {
            $despesas_pagas += $valor; // Se for pago, vai para pago
        }
    }
    $expense_stmt->close();
    
    // Adiciona as despesas separadas aos totais globais
    $data['total_paid'] += $despesas_pagas;
    $data['total_pending'] += $despesas_pendentes;
    $data['total_overdue'] += $despesas_vencidas;
    $data['total_upcoming'] += $despesas_a_vencer;
    $data['grand_total'] = $data['total_paid'] + $data['total_pending'] + $data['total_overdue'] + $data['total_upcoming'];

    // 3. Aplica os gastos (Faturas/Cartões E Despesas) e divide a família se ativo
    if($split_is_enabled && ($faturas_familia > 0 || $despesas_familia > 0)){
         $faturas_israel += $faturas_familia / 2;
         $faturas_denise += $faturas_familia / 2;
         $despesas_israel += $despesas_familia / 2;
         $despesas_denise += $despesas_familia / 2;
         
         $faturas_familia = 0;
         $despesas_familia = 0;
    }

    if(isset($balance_cards['Israel'])) {
        $balance_cards['Israel']['invoice_and_card_expense'] = $faturas_israel;
        $balance_cards['Israel']['expense'] = $despesas_israel;
    }
    if(isset($balance_cards['Denise'])) {
        $balance_cards['Denise']['invoice_and_card_expense'] = $faturas_denise;
        $balance_cards['Denise']['expense'] = $despesas_denise;
    }

    // Alimenta a UI com o Total Real (Faturas + Despesas)
    $data['total_israel'] = $faturas_israel + $despesas_israel;
    $data['total_denise'] = $faturas_denise + $despesas_denise;
    $data['total_familia'] = $faturas_familia + $despesas_familia;

    foreach($balance_cards as &$details) {
        $details['final_balance'] = ($details['salary'] + $details['revenue']) - ($details['expense'] + $details['invoice_and_card_expense']);
    }
    
    // Filtra apenas os devedores que tiveram um salário cadastrado
    $data['new_balance_cards'] = array_filter($balance_cards, function($card){
        return $card['salary'] > 0;
    });

    // --- Parte 4: Gastos por Categoria (Gráfico de Pizza) ---
    $sql_categories = "
        SELECT c.name, c.color, SUM(combined.amount) as total FROM (
            SELECT category_id, amount FROM card_transactions {$where_clause_cards} {$ignore_condition}
            UNION ALL
            SELECT category_id, amount FROM account_transactions {$where_clause_account} AND status IN ('pago', 'pendente') {$ignore_condition}
            UNION ALL
            SELECT category_id, amount FROM expenses {$where_clause_account} {$ignore_condition_expenses}
        ) as combined
        JOIN categories c ON combined.category_id = c.id
        WHERE combined.category_id IS NOT NULL
        GROUP BY c.id ORDER BY total DESC
    ";
    
    $stmt_cat = $conn->prepare($sql_categories);
    $stmt_cat->bind_param("iiiiii", $card_statement_year, $card_statement_month, $year, $due_month, $year, $due_month);
    $stmt_cat->execute();
    $data['categories_chart'] = $stmt_cat->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_cat->close();

    echo json_encode(['success' => true, 'data' => $data]);
}
// ======================= FIM FUNÇÃO DE ANÁLISE INTEIRA =======================


// --- INÍCIO DAS FUNÇÕES ATUALIZADAS ---

// Função para buscar a lista de devedores dos ajustes
function get_debtor_list($conn) {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'debtor_names'");
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        // Retorna um array de nomes, removendo espaços em branco e itens vazios
        return array_filter(array_map('trim', explode(',', $row['setting_value'])));
    }
    return []; // Retorna array vazio se a configuração não existir
}
	

function upload_card_statement($conn) {
    // Limpa qualquer output buffer anterior e força o cabeçalho JSON
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    
    try {
        $card_id = filter_input(INPUT_POST, 'card_id', FILTER_VALIDATE_INT);
        if (!$card_id) { 
            echo json_encode(['success' => false, 'message' => 'Por favor, selecione um cartão.']); 
            return; 
        }
        if (!isset($_FILES['statementFile']) || $_FILES['statementFile']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado ou erro no upload.']); 
            return;
        }

        $file = $_FILES['statementFile'];
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        $transactions = [];
        $debtors = get_debtor_list($conn);
        $statement_due_year = (int)date('Y');
        $statement_due_month = (int)date('n');

        if ($file_extension === 'csv') {
            // --- INICIO DA NOVA LOGICA DE PROCESSAMENTO DE CSV ---
            if (preg_match('/(\d{4}-\d{2}-\d{2})/', $file['name'], $dateMatch)) {
                $date_parts = explode('-', $dateMatch[1]);
                $statement_due_year = (int)$date_parts[0];
                $statement_due_month = (int)$date_parts[1];
            }

            $file_content = file_get_contents($file['tmp_name']);
            $lines = explode("\n", $file_content);

            // Remove a linha do cabecalho
            array_shift($lines);

            foreach ($lines as $line) {
                // Pula linhas vazias
                if (trim($line) === '') {
                    continue;
                }

                // 1. Detecta o delimitador automático (Nubank = vírgula, Excel = ponto e vírgula)
                $delimiter = strpos($line, ';') !== false ? ';' : ',';
                $data = str_getcsv($line, $delimiter);
                
                // Validação básica da estrutura da linha
                if (count($data) < 3) {
                    continue;
                }

                // 2. Mapeamento Inteligente de Colunas
                // O Nubank exporta 4 colunas nativamente. Se foi salvo no Excel pode ter 3.
                $amountIndex = count($data) - 1;
                $titleIndex = $amountIndex - 1;

                $date_str = trim($data[0]);
                $establishment = trim($data[$titleIndex]);
                $rawAmount = $data[$amountIndex];

                // ==========================================
                // NOVO FILTRO: Bloqueia pagamentos de fatura
                // ==========================================
                $discard_keywords = ['Pagamento recebido', 'Pagamento em', 'Pagamento da fatura', 'Saldo anterior'];
                $should_discard = false;
                foreach ($discard_keywords as $keyword) {
                    if (stripos($establishment, $keyword) !== false) {
                        $should_discard = true;
                        break;
                    }
                }
                if ($should_discard) {
                    continue; // Pula esta linha e vai para a próxima
                }
                // ==========================================

                // 3. Trator de Limpeza de Valor (MÁXIMA SEGURANÇA)
                // Mantém EXATAMENTE números, vírgula, ponto e sinal de negativo. O resto é ignorado.
                $rawAmount = preg_replace('/[^\d.,-]/', '', $rawAmount);
                
                // Resolve conflito de padrão brasileiro (39.999,90) vs americano (39999.90)
                if (strpos($rawAmount, ',') !== false && strpos($rawAmount, '.') !== false) {
                    if (strrpos($rawAmount, ',') > strrpos($rawAmount, '.')) {
                        $rawAmount = str_replace('.', '', $rawAmount); // Remove o ponto de milhar
                        $rawAmount = str_replace(',', '.', $rawAmount); // Vírgula vira ponto decimal
                    } else {
                        $rawAmount = str_replace(',', '', $rawAmount); // Remove a vírgula de milhar (padrão US)
                    }
                } elseif (strpos($rawAmount, ',') !== false) {
                    // Só tem vírgula (ex: -75,23). Troca por ponto.
                    $rawAmount = str_replace(',', '.', $rawAmount);
                }

                // Validação final da linha limpa
                if (!is_numeric($rawAmount)) {
                    continue;
                }

                $amount = floatval($rawAmount);

                // Ignora pagamentos de fatura genéricos muito altos que passaram pelo nome (valores gigantes negativos)
                if ($amount < -50000) {
                    continue; 
                }

                // 4. Tratamento de Data (Garante leitura correta se veio do Excel YYYY -> DD)
                if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date_str, $dateMatches)) {
                    $date_str = "{$dateMatches[3]}-{$dateMatches[2]}-{$dateMatches[1]}";
                }

                $details = null;
                $debtor_found = null;
                
                // Lógica para extrair devedor e parcela
                $normalized_establishment = normalize_string($establishment);
                foreach ($debtors as $debtor_name) {
                    if (strpos($normalized_establishment, normalize_string($debtor_name)) !== false) {
                        $debtor_found = $debtor_name;
                        break;
                    }
                }
                
                if (preg_match('/parcela\s*(\d+\/\d+)/i', $establishment, $installment_match)) {
                    $details = 'Parcela ' . $installment_match[1];
                }

                $transactions[] = [
                    'transaction_date' => $date_str,
                    'establishment'    => $establishment,
                    'devedor'          => $debtor_found,
                    'details'          => $details,
                    'amount'           => $amount
                ];
            }
            // --- FIM DA NOVA LOGICA ---

        } elseif ($file_extension === 'pdf') {
            global $composer_autoload;
            if (!file_exists($composer_autoload)) { 
                echo json_encode(['success' => false, 'message' => 'PDFParser não encontrado. O Composer foi instalado?']); 
                return; 
            }
            $parser = new \Smalot\PdfParser\Parser();
            $pdfText = $parser->parseFile($file['tmp_name'])->getText();
            
            if (preg_match('/vencimento\s*\d{1,2}\/(\d{2})\/(\d{4})/i', $pdfText, $dateMatch)) {
                $statement_due_month = (int)$dateMatch[1];
                $statement_due_year = (int)$dateMatch[2];
            } elseif (preg_match('/(?:vencimento:)\s+\d{1,2}\s+([A-Z]{3})\s+(\d{4})/im', $pdfText, $dateMatch)) {
                $months = [ 'JAN' => 1, 'FEV' => 2, 'MAR' => 3, 'ABR' => 4, 'MAI' => 5, 'JUN' => 6, 'JUL' => 7, 'AGO' => 8, 'SET' => 9, 'OUT' => 10, 'NOV' => 11, 'DEZ' => 12 ];
                if (isset($months[strtoupper($dateMatch[1])])) {
                    $statement_due_month = $months[strtoupper($dateMatch[1])];
                    $statement_due_year = (int)$dateMatch[2];
                }
            }
            
            if (stripos($pdfText, 'bradescard') !== false || stripos($pdfText, 'AMAZON MASTERCARD') !== false) {
                $text_block_to_parse = $pdfText;
                $start_keyword = "Nacionais em Reais";
                $end_keyword = "Limites";
                $startPos = stripos($pdfText, $start_keyword);
                $endPos = stripos($pdfText, $end_keyword, $startPos);

                if ($startPos !== false && $endPos !== false) {
                    $text_block_to_parse = substr($pdfText, $startPos, $endPos - $startPos);
                }

                preg_match_all('/^[\$\s]*(\d{2}\/\d{2})[\$\s]*(.*?)\s+([\d\.,]+)\s*(-?)$/sm', $text_block_to_parse, $matches, PREG_SET_ORDER);
                
                foreach ($matches as $match) {
                    $date_str = $match[1];
                    $description = trim($match[2]);
                    $amount_str = $match[3];
                    $minus_sign = $match[4];
                    
                  
                    $discard_keywords = ['Pagamento recebido', 'Créditos/Pagamentos', 'Compras/Débitos', 'Limite', 'Fatura', 'Saldo', 'Encargos', 'Juros', 'Total', 'ISRAEL A BORGES', 'Compras', 'Saque', 'Reembolso'];
                    $should_discard = false;
                    foreach ($discard_keywords as $keyword) {
                        if (strcasecmp(trim($description), $keyword) == 0 || stripos($description, $keyword) !== false) {
                            $should_discard = true;
                            break;
                        }
                    }
                    if ($should_discard || !preg_match('/[a-zA-Z]/', $description)) continue;

                    $amount = (float)str_replace(',', '.', str_replace('.', '', $amount_str));
                    if ($minus_sign === '-') { $amount *= -1; }

                    $establishment = $description; $details = null; $debtor_found = null;
                    
                    $normalized_establishment = normalize_string($establishment);
                    foreach ($debtors as $debtor_name) {
                        if (strpos($normalized_establishment, normalize_string($debtor_name)) !== false) {
                            $debtor_found = $debtor_name;
                            break;
                        }
                    }
                    
                    // CORRECAO: A regex agora captura os dois formatos
                    if (preg_match('/(Parcela\s*\d+\/\d+|\(\d{2}\/\d{2}\))/i', $establishment, $installment_match)) {
                        $details = $installment_match[1];
                    }
                    
                    $establishment = trim(preg_replace('/(\s*-\s*|\s{2,})/', ' ', $establishment));
                    
                    $transactions[] = [
                        'transaction_date' => parseTransactionDate($date_str, $statement_due_year, 'bradesco'),
                        'establishment'    => $establishment, 'devedor' => $debtor_found,
                        'details'          => $details, 'amount' => $amount
                    ];
                }
           } else {
                // LÓGICA DE VARREDURA GLOBAL (Blindada contra fusão de linhas)
                // 1. (?:^|\n)\s* -> Exige que a Data esteja no início de uma nova linha
                // 2. (?!\n\s*\d{2}\s+[A-Z]{3}) -> Proíbe que a descrição invada a próxima transação
                preg_match_all('/(?:^|\n)\s*(\d{2}\s+[A-Z]{3})\s+((?:(?!R\$)(?!\n\s*\d{2}\s+[A-Z]{3}).)*?)([-−\x{2212}\x{2013}\x{2014}]?\s*R\$[\s\xc2\xa0]*[\d\.,]+)/su', $pdfText, $matches, PREG_SET_ORDER);
                
                foreach ($matches as $match) {
                    $date_str = $match[1];
                    // Remove as quebras de linha malucas no meio da descrição
                    $desc_check = trim(preg_replace('/[\r\n]+/', ' ', $match[2]));
                    $amount_str = $match[3];
                    
                    // FILTROS DE EXCLUSÃO DE LIXO
                    $bad_words = [
                        'Israel Apolinario', 'Total a pagar', 'Pagar o valor', 
                        'vencimento', 'Limite total', 'Saldo anterior', 
                        'Encargos', 'Próxima fatura', 'Pagamento efetuado',
                        'Total de compras', 'fatura'
                    ];
                    
                    $should_skip = false;
                    foreach ($bad_words as $word) {
                        if (stripos($desc_check, $word) !== false) {
                            $should_skip = true;
                            break;
                        }
                    }

                    // Bloqueia a leitura do período da fatura (Ex: captura "a 03 ABR")
                    if (preg_match('/^a\s+\d{2}\s+[A-Z]{3}/i', $desc_check)) {
                        $should_skip = true;
                    }
                    
                    if ($should_skip) continue;

                    // Remonta o array para a função process_transaction_match
                    $clean_match = [
                        0 => $match[0],
                        1 => $date_str,
                        2 => $desc_check,
                        3 => $amount_str
                    ];

                    // Processa a transação usando sua lógica que detecta o estorno
                    $processed = process_transaction_match($clean_match, $debtors, $statement_due_year, 'nubank', false);
                    
                    if ($processed) {
                        // Proteção extra de valor
                        if ($processed['amount'] < -50000 || $processed['amount'] > 50000) continue;
                        $transactions[] = $processed;
                    }
                }
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Formato de arquivo nao suportado. Use .pdf ou .csv.']); 
            return;
        }

        if (empty($transactions)) { 
            echo json_encode(['success' => false, 'message' => 'Nenhuma transacao de despesa valida foi encontrada no arquivo.']); 
            return; 
        }
        
        $dueDateObj = new DateTime("$statement_due_year-$statement_due_month-01");
        $dueDateObj->modify('-1 month');
        $statement_month_to_save = (int)$dueDateObj->format('n');
        $statement_year_to_save = (int)$dueDateObj->format('Y');

        // *** INICIO DA NOVA LOGICA DE PURCHASE_ID ***
        
        // Prepara os selects e updates
        $find_purchase_stmt = $conn->prepare("
            SELECT purchase_id 
            FROM card_transactions 
            WHERE 
                TRIM(CASE 
                     WHEN LOCATE('Parcela ', establishment) > 0 THEN TRIM(BOTH ' -' FROM SUBSTRING(establishment, 1, LOCATE('Parcela ', establishment) - 1))
                     WHEN LOCATE('(', establishment) > 0 THEN TRIM(BOTH ' -' FROM SUBSTRING(establishment, 1, LOCATE('(', establishment) - 1))
                     ELSE establishment 
                END) = ?
                AND CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(details, '/', -1), '[^0-9]', ''), ''), 0) AS UNSIGNED) = ?
                AND ROUND(amount, 0) = ?
                AND purchase_id IS NOT NULL
            LIMIT 1
        ");
        
        $update_self_stmt = $conn->prepare("UPDATE card_transactions SET purchase_id = ? WHERE id = ?");

        $stmt = $conn->prepare("INSERT INTO card_transactions (card_id, purchase_id, category_id, transaction_date, establishment, devedor, details, amount, statement_month, statement_year) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $inserted_count = 0;
        foreach ($transactions as $t) {
        
            $purchase_id = null;
            
            // Se for uma parcela...
            if ($t['details'] && strpos($t['details'], '/') !== false) {
                
                // CORRECAO: Extrai numeros mesmo com parenteses
                preg_match('/[^0-9]*(\d+)\/(\d+)[^0-9]*/', $t['details'], $parcela_match);
                if(count($parcela_match) === 3) {
                    $current_installment = (int)$parcela_match[1];
                    $total_installments = (int)$parcela_match[2];

                    // Limpa o nome do estabelecimento
                    $cleaned_establishment = $t['establishment'];
                    $parcela_pos = strpos($cleaned_establishment, 'Parcela ');
                    if ($parcela_pos !== false) {
                        $cleaned_establishment = rtrim(substr($cleaned_establishment, 0, $parcela_pos), ' -');
                    }
                    $parcela_pos_alt = strpos($cleaned_establishment, '(');
                     if ($parcela_pos_alt !== false) {
                        $cleaned_establishment = rtrim(substr($cleaned_establishment, 0, $parcela_pos_alt), ' -');
                    }
                    
                    $rounded_amount = round((float)$t['amount'], 0);

                    // Tenta encontrar um purchase_id existente
                    $find_purchase_stmt->bind_param("sid", $cleaned_establishment, $total_installments, $rounded_amount);
                    $find_purchase_stmt->execute();
                    $result = $find_purchase_stmt->get_result();
                    if ($found = $result->fetch_assoc()) {
                        $purchase_id = $found['purchase_id'];
                    }
                }
            }
            
            // --- AUTO-CATEGORIZAÇÃO INTELIGENTE ---
            $category_id = suggest_category($conn, $t['establishment']);
            
            $stmt->bind_param("iiissssdii",
                $card_id, $purchase_id, $category_id, $t['transaction_date'], $t['establishment'], 
                $t['devedor'], $t['details'], $t['amount'], 
                $statement_month_to_save, $statement_year_to_save
            );

            if ($stmt->execute()) {
                $inserted_count++;
                $new_id = $stmt->insert_id;
                
                // Se for uma nova compra (nao achou purchase_id), define o purchase_id como o ID da propria transacao
                if ($purchase_id === null) {
                    $update_self_stmt->bind_param("ii", $new_id, $new_id);
                    $update_self_stmt->execute();
                }
            }
        }
        
        $conn->commit();
        $stmt->close();
        $find_purchase_stmt->close();
        $update_self_stmt->close();
        
        echo json_encode([
            'success' => true, 
            'message' => "$inserted_count transacoes importadas com sucesso.",
            'due_month' => $statement_due_month,
            'due_year' => $statement_due_year
        ]);

    } catch (Throwable $e) {
        // --- A MAGIA ACONTECE AQUI ---
        // Qualquer erro fatal (ex: Classe não encontrada, erro de sintaxe) será capturado e exibido na tela do sistema!
        echo json_encode([
            'success' => false, 
            'message' => 'Erro Fatal (500): ' . $e->getMessage() . ' na linha ' . $e->getLine() . ' do arquivo ' . basename($e->getFile())
        ]);
    }
}

// =========================================================================
// PROCESSAMENTO UNIVERSAL DE TRANSAÇÕES (NUBANK E BRADESCO)
// =========================================================================
function process_transaction_match($match, $debtors, $statement_year, $date_format_type, $is_bradesco) {
    $full_description = ''; $amount_str = ''; $is_credit = false; $date_str = '';

    if ($is_bradesco) {
        $date_str = $match[1];
        $full_description = trim(preg_replace('/[\s\xc2\xa0]+/u', ' ', $match[2]));
        $amount_str = $match[3];
        $is_credit = isset($match[4]) && $match[4] === '-';
    } else { 
        $date_str = $match[1];
        // TRATOR 1: Remove espaços duplos e caracteres invisíveis do PDF
        $full_description = trim(preg_replace('/[\s\xc2\xa0]+/u', ' ', $match[2]));
        $amount_str = $match[3];
        // Reconhece QUALQUER tipo de traço/hífen/minus do Unicode
        $is_credit = preg_match('/[\-\x{2212}\x{2013}\x{2014}]/u', $amount_str) === 1;
    }

    // TRAVA DE SEGURANÇA: Se tiver a palavra "Estorno", é SEMPRE negativo!
    if (stripos($full_description, 'estorno') !== false || stripos($full_description, 'cancelamento') !== false) {
        $is_credit = true;
    }

    // FILTRO 1: Palavras-chave exatas
    $discard_keywords = ['Pagamento recebido', 'Pagamento em', 'Pagamento da fatura', 'Limite', 'Fatura', 'Saldo', 'Encargos', 'Juros', 'Reembolso'];
    foreach ($discard_keywords as $keyword) {
        if (stripos($full_description, $keyword) !== false) { return null; }
    }
    
    // TRATOR 2 (BLINDAGEM MÁXIMA CONTRA FALSOS POSITIVOS DA FATURA)
    $desc_no_spaces = strtolower(preg_replace('/[\s\xc2\xa0]+/u', '', $full_description));
    $bad_patterns = [
        'pagamentorecebido', 
        'pagamentofatura', 
        'faturanovalorde', 
        'pagamentototal', 
        'pagamentoefetuado',
        'alternativasdepagamento'
    ];
    foreach ($bad_patterns as $bp) {
        if (strpos($desc_no_spaces, $bp) !== false) return null; // Aborta e não importa!
    }

    if (!preg_match('/[a-zA-Z]/', $full_description)) { return null; }

    preg_match('/([\d\.,]+)/', $amount_str, $amountMatch);
    $amount = (float)str_replace(',', '.', str_replace('.', '', $amountMatch[1] ?? '0'));
    
    // Aplica o sinal negativo se for crédito/estorno
    if ($is_credit) { $amount *= -1; }

    $establishment = $full_description;
    $details = null;
    $debtor_found = null;
    
    $normalized_establishment = normalize_string($establishment);
    foreach ($debtors as $debtor_name) {
        if (strpos($normalized_establishment, normalize_string($debtor_name)) !== false) {
            $debtor_found = $debtor_name; break; 
        }
    }
    
    if (preg_match('/(Parcela\s*\d+\/\d+)/i', $establishment, $installment_match)) {
        $details = $installment_match[1];
        $establishment = trim(str_ireplace($details, '', $establishment));
    }
    $establishment = trim(preg_replace('/(\s*-\s*|\s{2,})/', ' ', $establishment));
    
    return [
        'transaction_date' => parseTransactionDate($date_str, $statement_year, $date_format_type),
        'establishment'    => $full_description,
        'devedor'          => $debtor_found,
        'details'          => $details,
        'amount'           => $amount
    ];
}

function parseTransactionDate($dateStr, $statementYear, $formatType = 'nubank') {
    if ($formatType === 'bradesco') {
        $parts = explode('/', $dateStr);
        if (count($parts) === 2) {
            $day = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
            $month = str_pad($parts[1], 2, '0', STR_PAD_LEFT);
            $currentMonth = date('n'); 
            if ((int)$month > $currentMonth && $currentMonth < 6) {
                return ($statementYear - 1) . "-$month-$day";
            }
            return "$statementYear-$month-$day";
        }
    } 
    else {
        $months = [ 'JAN' => '01', 'FEV' => '02', 'MAR' => '03', 'ABR' => '04', 'MAI' => '05', 'JUN' => '06', 'JUL' => '07', 'AGO' => '08', 'SET' => '09', 'OUT' => '10', 'NOV' => '11', 'DEZ' => '12' ];
        $parts = explode(' ', $dateStr);
        if (count($parts) === 2 && isset($months[strtoupper($parts[1])])) {
            $day = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
            $month = $months[strtoupper($parts[1])];
            return "$statementYear-$month-$day";
        }
    }
    return date('Y-m-d');
}

function add_card_transaction($conn) {
    $card_id = filter_input(INPUT_POST, 'card_id', FILTER_VALIDATE_INT);
    $transaction_date = $_POST['transaction_date'] ?? '';
    $establishment = $_POST['establishment'] ?? '';
    $details = $_POST['details'] ?? '';
    $description = $_POST['description'] ?? '';
    $amount = $_POST['amount'] ?? '0';
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    

    // 1. LÊ O CAMPO DEVEDOR ENVIADO PELO FORMULÁRIO MANUAL
    $manual_devedor = $_POST['devedor'] ?? null;
    if (trim($manual_devedor) === '' || $manual_devedor === 'Nenhum') {
        $manual_devedor = null;
    }

    if (!$card_id || empty($transaction_date) || empty($establishment) || !is_numeric($amount)) {
        echo json_encode(['success' => false, 'message' => 'Todos os campos obrigatórios devem ser preenchidos.']);
        return;
    }
    $dateObj = DateTime::createFromFormat('Y-m-d', $transaction_date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $transaction_date) {
        echo json_encode(['success' => false, 'message' => 'Formato de data inválido.']);
        return;
    }

    // --- LÓGICA DE DEVEDOR E LIMPEZA ---
    $debtors = get_debtor_list($conn);
    
    // Prioriza o devedor que foi digitado manualmente na tela
    $debtor_found = $manual_devedor; 
    
    // Só tenta "adivinhar" pelo nome do estabelecimento se você não tiver digitado nada no campo
    if (!$debtor_found) {
        $normalized_establishment = normalize_string($establishment);
        foreach ($debtors as $debtor_name) {
            if (strpos($normalized_establishment, normalize_string($debtor_name)) !== false) {
                $debtor_found = $debtor_name;
                $establishment = trim(str_ireplace($debtor_name, '', $establishment));
                $establishment = trim($establishment, " \t\n\r\0\x0B-");
                break;
            }
        }
    }
    // --- FIM DA LÓGICA ---
    
    $statement_month = (int)$dateObj->format('n');
    $statement_year = (int)$dateObj->format('Y');
    $amount_float = (float)$amount;

    $stmt = $conn->prepare("INSERT INTO card_transactions (card_id, transaction_date, establishment, description, devedor, details, amount, statement_month, statement_year, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssssdiii", $card_id, $transaction_date, $establishment, $description, $debtor_found, $details, $amount_float, $statement_month, $statement_year, $category_id);
    

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Transação adicionada com sucesso.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao adicionar transação: ' . $stmt->error]);
    }
    $stmt->close();
}

function get_settings($conn) {
    $result = $conn->query("SELECT * FROM settings");
    $settings_raw = $result->fetch_all(MYSQLI_ASSOC);
    $settings_map = [
        'debtor_names' => ['label' => 'Nomes dos Devedores', 'description' => 'Liste os nomes para filtro, separados por vírgula (ex: Israel,Denise,Familia).', 'type' => 'text'],
        // NOVA LINHA ADICIONADA AQUI
        'split_familia_analytics' => ['label' => 'Dividir "Família" na Análise de Faturas', 'description' => 'Soma metade do total de "Família" para "Israel" e "Denise" na tela de Análise.', 'type' => 'toggle'],
        'include-taxes' => ['label' => 'Incluir Impostos na Soma', 'description' => 'Soma impostos automaticamente nos totais.', 'type' => 'toggle'],
        'notify-overdue' => ['label' => 'Notificar Faturas Atrasadas', 'description' => 'Envia um alerta quando uma fatura vence.', 'type' => 'toggle'],
    ];
    
    $settings = [];
    $raw_map = [];
    foreach($settings_raw as $s) {
        $raw_map[$s['setting_key']] = $s['setting_value'];
    }

    foreach($settings_map as $key => $props) {
        $value = $raw_map[$key] ?? '';
        if ($props['type'] === 'toggle') {
            $value = ($value === 'true');
        }
        $settings[] = [
            'key' => $key,
            'value' => $value,
            'label' => $props['label'],
            'description' => $props['description'],
            'type' => $props['type']
        ];
    }
    echo json_encode(['success' => true, 'settings' => $settings]);
}

// --- NOVAS FUNÇÕES PARA CONTA CORRENTE ---

function get_account_transactions($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);

    // O segredo está no LEFT JOIN categorias (ajuste o nome da tabela se for diferente)
    $sql = "SELECT t.*, c.name as category_name, c.color as category_color 
            FROM account_transactions t 
            LEFT JOIN categories c ON t.category_id = c.id 
            WHERE t.transaction_year = ? AND t.transaction_month = ? 
            ORDER BY t.transaction_date DESC, t.id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    
    echo json_encode([
        'success' => true, 
        'transactions' => $result->fetch_all(MYSQLI_ASSOC)
    ]);
}

function add_account_transaction($conn) {
    $date = $_POST['transaction_date'] ?? '';
    $establishment = $_POST['establishment'] ?? '';
    $devedor = !empty($_POST['devedor']) ? $_POST['devedor'] : null;
    $amount = $_POST['amount'] ?? 0;
    $status = $_POST['status'] ?? 'pendente';
    // Nova linha: captura a categoria sugerida
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    $amount = str_replace(['R$', ' ', '.'], '', $amount);
    $amount = str_replace(',', '.', $amount);
    $amount = (float)$amount;

    $dateObj = new DateTime($date);
    $month = $dateObj->format('n');
    $year = $dateObj->format('Y');

    // Inserimos o category_id na query
    $stmt = $conn->prepare("INSERT INTO account_transactions (transaction_date, establishment, devedor, amount, status, transaction_month, transaction_year, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssdssii", $date, $establishment, $devedor, $amount, $status, $month, $year, $category_id);

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Lançamento realizado!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro: ' . $stmt->error]);
    }
    $stmt->close();
}

function update_account_transaction_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? null;
    
// 1. ADICIONADO 'transaction_date' e 'amount' na lista de campos permitidos
    $allowed_fields = ['establishment', 'description', 'devedor', 'transaction_date', 'amount', 'status'];

    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos ou campo não permitido.']);
        return;
    }

    $param_type = 's'; // Padrão é string
    $param_value = $value;

    // Adiciona validação e formatação para os novos tipos de dados
    if ($field === 'amount') {
        if (!is_numeric($value)) {
            echo json_encode(['success' => false, 'message' => 'O valor deve ser numérico.']);
            return;
        }
        $param_type = 'd'; // 'd' para double/decimal
        $param_value = (float)$value;

    } elseif ($field === 'transaction_date') {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            echo json_encode(['success' => false, 'message' => 'Formato de data inválido. Use AAAA-MM-DD.']);
            return;
        }
    } elseif ($field === 'status') {
        $allowed_statuses = ['pago', 'pendente', 'não pago'];
        if (!in_array($value, $allowed_statuses)) {
            echo json_encode(['success' => false, 'message' => 'Status inválido.']);
            return;
        }
    } elseif ($field === 'devedor' && ($value === '' || $value === 'Nenhum')) {
        $param_value = null; // Permite limpar o devedor
    }
    
    $stmt = $conn->prepare("UPDATE account_transactions SET `{$field}` = ? WHERE id = ?");
    $stmt->bind_param($param_type . "i", $param_value, $id);

    if ($stmt->execute()) {
        $conn->commit(); 
        echo json_encode(['success' => true, 'message' => 'Campo atualizado com sucesso.']);
    } else {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar no banco de dados: ' . $stmt->error]);
    }
    $stmt->close();
}

function delete_account_transaction($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    // MÁGICA DINÂMICA: Lê as colunas para copiar exatamente igual (como nos cartões)
    $cols_result = $conn->query("SHOW COLUMNS FROM account_transactions");
    $insert_cols = ['original_id'];
    $select_cols = ['id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    // 1. Copia para a lixeira
    $stmt_copy = $conn->prepare("INSERT INTO account_transactions_trash ($insert_str) SELECT $select_str FROM account_transactions WHERE id = ?");
    $stmt_copy->bind_param("i", $id);
    $stmt_copy->execute();
    $stmt_copy->close();

    // 2. Apaga da original
    $stmt = $conn->prepare("DELETE FROM account_transactions WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Movido para a Lixeira.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar: ' . $stmt->error]);
    }
    $stmt->close();
}

function delete_all_account_transactions($conn) {
    $ids_input = $_POST['ids'] ?? '';
    if (empty($ids_input)) { echo json_encode(['success' => false, 'message' => 'Nenhum ID fornecido.']); return; }
    $ids = is_array($ids_input) ? $ids_input : explode(',', $ids_input);
    $ids = array_filter(array_map('intval', $ids));
    if (empty($ids)) { echo json_encode(['success' => false, 'message' => 'IDs inválidos.']); return; }

    $cols_result = $conn->query("SHOW COLUMNS FROM account_transactions");
    $insert_cols = ['original_id'];
    $select_cols = ['id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    // 1. Copia para a lixeira em lote
    $stmt_copy = $conn->prepare("INSERT INTO account_transactions_trash ($insert_str) SELECT $select_str FROM account_transactions WHERE id IN ($placeholders)");
    $stmt_copy->bind_param($types, ...$ids);
    $stmt_copy->execute();
    $stmt_copy->close();

    // 2. Apaga da original
    $stmt = $conn->prepare("DELETE FROM account_transactions WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => count($ids) . ' transações movidas para a Lixeira.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro: ' . $stmt->error]);
    }
    $stmt->close();
}

// === NOVAS FUNÇÕES DA LIXEIRA DE CONTA ===

function get_trashed_account_transactions($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['default' => date('Y')]]);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, ['options' => ['default' => date('n')]]);

    // A MÁGICA: Juntamos a lixeira da conta com a tabela de categorias
    $stmt = $conn->prepare("
        SELECT t.*, c.name as category_name, c.color as category_color 
        FROM account_transactions_trash t 
        LEFT JOIN categories c ON t.category_id = c.id 
        WHERE t.transaction_year = ? AND t.transaction_month = ? 
        ORDER BY t.transaction_date DESC
    ");
    
    $stmt->bind_param("ii", $year, $month);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $transactions = $result->fetch_all(MYSQLI_ASSOC);
        echo json_encode(['success' => true, 'transactions' => $transactions]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao buscar lixeira: ' . $stmt->error]);
    }
    
    $stmt->close();
}

function restore_account_transaction($conn) {
    $trash_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$trash_id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    $cols_result = $conn->query("SHOW COLUMNS FROM account_transactions");
    $insert_cols = ['id'];
    $select_cols = ['original_id'];
    while ($row = $cols_result->fetch_assoc()) {
        if ($row['Field'] !== 'id') {
            $insert_cols[] = "`" . $row['Field'] . "`";
            $select_cols[] = "`" . $row['Field'] . "`";
        }
    }
    $insert_str = implode(', ', $insert_cols);
    $select_str = implode(', ', $select_cols);

    // Restaura inserindo de volta na tabela original
    $stmt_restore = $conn->prepare("INSERT IGNORE INTO account_transactions ($insert_str) SELECT $select_str FROM account_transactions_trash WHERE id = ?");
    $stmt_restore->bind_param("i", $trash_id);
    
    if ($stmt_restore->execute()) {
        $stmt_del = $conn->prepare("DELETE FROM account_transactions_trash WHERE id = ?");
        $stmt_del->bind_param("i", $trash_id);
        $stmt_del->execute();
        $stmt_del->close();
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Transação restaurada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao restaurar.']);
    }
    $stmt_restore->close();
}

function hard_delete_account_transaction($conn) {
    $trash_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$trash_id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    $stmt = $conn->prepare("DELETE FROM account_transactions_trash WHERE id = ?");
    $stmt->bind_param("i", $trash_id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Excluído definitivamente.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao excluir.']);
    }
    $stmt->close();
}


// --- Funções da API (POST) ---
function upload_invoice_file($conn) {
    global $composer_autoload;
    if (!isset($_FILES['invoiceFile']) || $_FILES['invoiceFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Nenhum arquivo de fatura enviado ou erro no upload.']); return;
    }
    if (!file_exists($composer_autoload)) {
        echo json_encode(['success' => false, 'message' => 'A biblioteca PDFParser não foi encontrada.']); return;
    }

    $file = $_FILES['invoiceFile'];
    $parser = new \Smalot\PdfParser\Parser();
    $pdfText = '';
    try {
        $pdf = $parser->parseFile($file['tmp_name']);
        $pdfText = $pdf->getText();
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Erro ao ler o arquivo PDF: ' . $e->getMessage()]); return;
    }
    if (empty(trim($pdfText))) {
        echo json_encode(['success' => false, 'message' => 'Não foi possível extrair texto do PDF.']); return;
    }
    
    // --- Bloco de Extração de Data de Vencimento ---
    $dueDate = null;
    $pattern_nubank = '/(?:vencimento:?|venc\.:?)\s*(\d{1,2}\s+[A-Z]{3}\s+\d{4})/is';
    if (preg_match($pattern_nubank, $pdfText, $matches)) {
        $parsedDate = parseDateWithMonthName($matches[1]);
        if ($parsedDate) $dueDate = $parsedDate;
    }
    if (!$dueDate) {
        $patterns_dmy = [
            '/\bVencimento\b\t[^\n]*\n[^\t]*\t(\d{2}\/\d{2}\/\d{4})/is',
            '/\b(?:Vencimento|Vence\s*em|Data\s+de\s+Vencimento)\b\s*:?\s*(\d{2}\/\d{2}\/\d{4})/is',
            '/\b(?:Vencimento|Vence\s*em|Data\s+de\s+Vencimento)\b[^\d\/]*?(\d{2}\/\d{2}\/\d{4})/is'
        ];
        foreach($patterns_dmy as $pattern) {
            if (preg_match($pattern, $pdfText, $matches)) {
                $dateObj = DateTime::createFromFormat('d/m/Y', end($matches));
                if ($dateObj) {
                    $dueDate = $dateObj->format('Y-m-d');
                    break;
                }
            }
        }
    }
    if (!$dueDate) {
        $dueDate = date('Y-m-d');
    }
    // --- Fim do Bloco de Extração de Data ---

    // --- Bloco de Extração de Valor ---
    $amount = 0.00;
    
    // Tenta pelo código de barras primeiro
    $boleto_pattern = '/\b(\d{5}[\.\s]\d{5}\s+\d{5}[\.\s]\d{6}\s+\d{5}[\.\s]\d{6}\s+\d\s+\d{14})\b/';
    if (preg_match($boleto_pattern, $pdfText, $barcodeMatches)) {
        $cleanedBarcode = preg_replace('/[^\d]/', '', $barcodeMatches[0]);
        if (strlen($cleanedBarcode) == 47) {
            $amountStr = substr($cleanedBarcode, -10);
            $amount = (float)(ltrim(substr($amountStr, 0, 8), '0') . '.' . substr($amountStr, -2));
        }
    }
    
    // Se não achou pelo código de barras, tenta pelo texto (Aprimorado)
    if ($amount == 0.00) {
        $patterns = [
            // 1. Alta prioridade: Formato comum em contas de Gás/Água (ex: "VALOR A PAGAR (R$)" com o número na linha seguinte)
            '/VALOR\s+A\s+PAGAR\s*\(R\$\)[^\d]*([\d]+\,\d{2})/i',
            
            // 2. Alta prioridade: Formato comum no rodapé "Valor: R$ 112,12"
            '/Valor:\s*R\$\s*([\d\.,]+)/i',
            
            // 3. Padrões com "R$" colado na palavra
            '/\bValor\s+a\s+Pagar\b.*?R\$\s*([\d\.,]{3,})/is',
            '/\b(?:Total\s+a\s+Pagar|Total\s+da\s+fatura|Valor\s+Cobrado|Valor\s+do\s+Documento|TOTAL|Total\s+geral|VALOR)\b\s*R\$\s*([\d\.,]{3,})/is',
            
            // 4. Padrões sem "R$" (arriscado, mantido no final)
            '/\b(?:Total\s+a\s+Pagar|Total\s+da\s+fatura|Valor\s+Cobrado|Valor\s+do\s+Documento|TOTAL)[\s:()R$]*([\d\.,]{3,})/is',
            
            // 5. Padrão genérico de texto longo
            '/Esta\s+é\s+a\s+sua\s+fatura\s+de.*?no\s+valor\s+de\s*R\$\s*([\d\.,]{3,})/is',
            
            // 6. Mais genérico possível "Valor R$" (baixíssima prioridade, para não pegar multa)
            '/\bValor\b\s*R\$\s*([\d\.,]{3,})/i'
        ];
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $pdfText, $matches)) {
                $amountStr = end($matches);
                $temp_amount = (float)str_replace(',', '.', str_replace('.', '', $amountStr));
                if ($temp_amount > 0) {
                    $amount = $temp_amount;
                    break;
                }
            }
        }
    }
    
    // Proteção contra valores absurdamente altos
    if ($amount > 500000) {
        $amount = 0.00;
    }
    // --- Fim do Bloco de Extração de Valor ---
    
    $targetPath = handle_file_upload($file, $dueDate);
    if (!$targetPath) return;
    
    $originalFilename = $file['name'];
    $vendor = pathinfo($originalFilename, PATHINFO_FILENAME);
    $status = 'pendente';
    
    $stmt = $conn->prepare("INSERT INTO invoices (vendor, invoice_number, invoice_date, status, amount, file_path) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssds", $vendor, $originalFilename, $dueDate, $status, $amount, $targetPath);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Fatura criada com sucesso.']);
    } 
    else { echo json_encode(['success' => false, 'message' => 'Falha ao criar registro no banco: ' . $stmt->error]); }
    $stmt->close();
}

// NOVO: Função para upload de Boleto
function upload_boleto_file($conn) {
    $invoice_id = filter_input(INPUT_POST, 'invoice_id', FILTER_VALIDATE_INT);
    if (!$invoice_id) { echo json_encode(['success' => false, 'message' => 'ID da fatura é obrigatório.']); return; }
    if (!isset($_FILES['boletoFile']) || $_FILES['boletoFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Nenhum arquivo de boleto enviado.']); return;
    }

    $stmt_date = $conn->prepare("SELECT invoice_date FROM invoices WHERE id = ?");
    $stmt_date->bind_param("i", $invoice_id);
    $stmt_date->execute();
    $result = $stmt_date->get_result();
    $invoice = $result->fetch_assoc();
    $stmt_date->close();

    if (!$invoice) {
        echo json_encode(['success' => false, 'message' => 'Fatura não encontrada.']);
        return;
    }
    $dueDate = $invoice['invoice_date'];

    $targetPath = handle_file_upload($_FILES['boletoFile'], $dueDate);
    if (!$targetPath) return;

    // Atualiza apenas o caminho do boleto
    $stmt = $conn->prepare("UPDATE invoices SET boleto_path = ? WHERE id = ?");
    $stmt->bind_param("si", $targetPath, $invoice_id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Boleto anexado com sucesso.', 'boleto_path' => $targetPath]);
    } 
    else { echo json_encode(['success' => false, 'message' => 'Erro ao vincular boleto: ' . $stmt->error]); }
    $stmt->close();
}

// NOVO: Função para anexar ou substituir o arquivo da Fatura
function upload_fatura_attachment($conn) {
    $invoice_id = filter_input(INPUT_POST, 'invoice_id', FILTER_VALIDATE_INT);
    if (!$invoice_id) { echo json_encode(['success' => false, 'message' => 'ID da fatura é obrigatório.']); return; }
    if (!isset($_FILES['faturaFile']) || $_FILES['faturaFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Nenhum arquivo de fatura enviado.']); return;
    }

    $stmt_date = $conn->prepare("SELECT invoice_date, file_path FROM invoices WHERE id = ?");
    $stmt_date->bind_param("i", $invoice_id);
    $stmt_date->execute();
    $result = $stmt_date->get_result();
    $invoice = $result->fetch_assoc();
    $stmt_date->close();

    if (!$invoice) {
        echo json_encode(['success' => false, 'message' => 'Fatura não encontrada.']);
        return;
    }

    $targetPath = handle_file_upload($_FILES['faturaFile'], $invoice['invoice_date']);
    if (!$targetPath) return;

    $stmt = $conn->prepare("UPDATE invoices SET file_path = ? WHERE id = ?");
    $stmt->bind_param("si", $targetPath, $invoice_id);
    if ($stmt->execute()) {
        $conn->commit();
        // Remove o arquivo antigo do servidor caso esteja substituindo uma fatura já anexada
        if (!empty($invoice['file_path']) && $invoice['file_path'] !== $targetPath && file_exists($invoice['file_path'])) {
            unlink($invoice['file_path']);
        }
        echo json_encode(['success' => true, 'message' => 'Fatura anexada com sucesso.', 'file_path' => $targetPath]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao vincular fatura: ' . $stmt->error]);
    }
    $stmt->close();
}

function upload_receipt_file($conn) {
    $invoice_id = filter_input(INPUT_POST, 'invoice_id', FILTER_VALIDATE_INT);
    if (!$invoice_id) { echo json_encode(['success' => false, 'message' => 'ID da fatura é obrigatório.']); return; }
    if (!isset($_FILES['receiptFile']) || $_FILES['receiptFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Nenhum arquivo de comprovante enviado.']); return;
    }

    $stmt_date = $conn->prepare("SELECT invoice_date FROM invoices WHERE id = ?");
    $stmt_date->bind_param("i", $invoice_id);
    $stmt_date->execute();
    $result = $stmt_date->get_result();
    $invoice = $result->fetch_assoc();
    $stmt_date->close();

    if (!$invoice) {
        echo json_encode(['success' => false, 'message' => 'Fatura não encontrada.']);
        return;
    }
    $dueDate = $invoice['invoice_date'];

    $targetPath = handle_file_upload($_FILES['receiptFile'], $dueDate);
    if (!$targetPath) return;

    $stmt = $conn->prepare("UPDATE invoices SET receipt_path = ?, payment_date = CURDATE(), status = 'pago', status_manual = 1 WHERE id = ?");
    $stmt->bind_param("si", $targetPath, $invoice_id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Comprovante anexado e fatura marcada como paga.', 'receipt_path' => $targetPath, 'payment_date' => date('Y-m-d'), 'status' => 'pago']);
    } 
    else { echo json_encode(['success' => false, 'message' => 'Erro ao vincular comprovante: ' . $stmt->error]); }
    $stmt->close();
}

function handle_file_upload($file, $invoiceDueDate) {
    // A função normalize_string foi movida para o início do arquivo.
    $formatter = new IntlDateFormatter('pt_BR', IntlDateFormatter::LONG, IntlDateFormatter::NONE, null, null, 'MMMM');
    
    $dateObject = new DateTime($invoiceDueDate);
    $year = $dateObject->format('Y');
    $month = strtolower(normalize_string($formatter->format($dateObject)));
    
    $uploadDir = '../envios/' . $year . '/' . $month . '/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
        echo json_encode(['success' => false, 'message' => 'Falha ao criar diretório de uploads.']); return false;
    }

    // --- Nova lógica de nomenclatura com horário no final ---
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = pathinfo($file['name'], PATHINFO_FILENAME);
    
    // Deixa o nome original limpo e seguro contra caracteres especiais
    $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
    
    // Captura o horário atual no formato: Hora-Minuto-Segundo (ex: 16-22-45)
    $horario = date('H-i-s'); 

    // Une tudo: NomeOriginal_16-22-45.jpeg
    $targetPath = $uploadDir . $safeFilename . '_' . $horario . '.' . $ext;
    // --------------------------------------------------------

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return $targetPath;
    } else {
        echo json_encode(['success' => false, 'message' => 'Falha ao salvar o arquivo no servidor.']); return false;
    }
}

function update_invoice_status($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';
    if (!$id || !in_array($status, ['pago', 'pendente', 'vencido', 'a-vencer'])) {
        echo json_encode(['success' => false, 'message' => 'Dados inválidos.']); return;
    }
    
    // MUDANÇA AQUI: Adicionado status_manual = 1
    $stmt = $conn->prepare("UPDATE invoices SET status = ?, status_manual = 1 WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Status atualizado manualmente.']);
    } else { 
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar.']); 
    }
    $stmt->close();
}

function update_invoice_field($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? '';
    
    $allowed_fields = ['vendor', 'invoice_date', 'amount', 'payment_date', 'devedor'];


    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Dados de entrada inválidos.']);
        return;
    }

    $param_type = 's';
    if ($field === 'amount') {
        if (!is_numeric($value)) { echo json_encode(['success' => false, 'message' => 'O valor deve ser um número.']); return; }
        $param_type = 'd';
    }

    if ($field === 'devedor' && ($value === '' || $value === 'Nenhum')) {
        $value = null;
    }

    if ($field === 'invoice_date' || $field === 'payment_date') {
        if (empty($value)) { 
            $value = null; 
        } else {
            $date = DateTime::createFromFormat('Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) { echo json_encode(['success' => false, 'message' => 'Formato de data inválido.']); return; }
        }
    }
    
    $stmt = $conn->prepare("UPDATE invoices SET `{$field}` = ? WHERE id = ?");
    $stmt->bind_param($param_type . "i", $value, $id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Campo atualizado.']);
    } else { 
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar: ' . $stmt->error]); 
    }
    $stmt->close();
}

function update_setting($conn) {
    $key = filter_input(INPUT_POST, 'key', FILTER_SANITIZE_STRING);
    $raw_value = $_POST['value'] ?? '';

    if (!$key) { 
        echo json_encode(['success' => false, 'message' => 'Chave inválida.']); 
        return; 
    }

    $final_value = '';
    $toggle_keys = ['include-taxes', 'notify-overdue', 'split_familia_analytics'];

    if (in_array($key, $toggle_keys)) {
        $final_value = ($raw_value === 'true' || $raw_value === '1') ? 'true' : 'false';
    } else {
        $final_value = $raw_value;
    }
    
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("sss", $key, $final_value, $final_value);

    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => "Configuração salva."]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar: ' . $stmt->error]);
    }
    $stmt->close();
}

function delete_invoice($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID da fatura inválido.']); return; }

    // Adicionado 'boleto_path' para ser apagado
    $stmt = $conn->prepare("SELECT file_path, receipt_path, boleto_path FROM invoices WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $paths = $result->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM invoices WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $conn->commit();
        if ($paths) {
            if (!empty($paths['file_path']) && file_exists($paths['file_path'])) { unlink($paths['file_path']); }
            if (!empty($paths['receipt_path']) && file_exists($paths['receipt_path'])) { unlink($paths['receipt_path']); }
            if (!empty($paths['boleto_path']) && file_exists($paths['boleto_path'])) { unlink($paths['boleto_path']); } // NOVO: Apaga boleto
        }
        echo json_encode(['success' => true, 'message' => 'Fatura apagada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao apagar: ' . $stmt->error]);
    }
    $stmt->close();
}
function parseDateWithMonthName($dateStr) {
    $months = [
        'JAN' => '01', 'FEV' => '02', 'MAR' => '03', 'ABR' => '04', 'MAI' => '05', 'JUN' => '06',
        'JUL' => '07', 'AGO' => '08', 'SET' => '09', 'OUT' => '10', 'NOV' => '11', 'DEZ' => '12'
    ];
    $parts = preg_split('/\s+/', $dateStr);
    if (count($parts) === 3 && isset($months[strtoupper($parts[1])])) {
        $day = $parts[0];
        $month = $months[strtoupper($parts[1])];
        $year = $parts[2];
        $dateObj = DateTime::createFromFormat('d/m/Y', "$day/$month/$year");
        return $dateObj ? $dateObj->format('Y-m-d') : null;
    }
    return null;
}

// ======================= NOVAS FUNÇÕES DE BACKUP =======================

// Funções de backup: includes/backup.php
function create_backup($conn) {
    echo json_encode(fp_run_full_backup($conn));
    exit;
}

/** Entrega o último backup somente para usuário autenticado (download via API). */
function download_backup($conn) {
    $res = $conn->query("SELECT file_name, file_path FROM backups ORDER BY created_at DESC, id DESC LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    $root = realpath(__DIR__ . '/..');
    $full = $row ? realpath($root . '/' . ltrim($row['file_path'], '/')) : false;
    if (!$full || strpos($full, $root . '/backups/') !== 0 || !is_file($full)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Backup não encontrado.']);
        exit;
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    header_remove('Content-Type');
    header('Content-Type: application/gzip');
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: attachment; filename="' . basename($row['file_name']) . '"');
    header('Cache-Control: no-store');
    readfile($full);
    exit;
}

function get_last_backup($conn) {
    // CORREÇÃO: Busca do banco de dados, não do sistema de arquivos
    $stmt = $conn->prepare("SELECT * FROM backups ORDER BY created_at DESC LIMIT 1");
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($backup = $result->fetch_assoc()) {
        // Formata o tamanho salvo em bytes
        $file_size_formatted = format_bytes($backup['file_size']);
        
        echo json_encode([
            'success' => true, 
            'exists' => true, 
            'file_path' => $backup['file_path'],
            'file_name' => $backup['file_name'],
            'file_size' => $file_size_formatted, // Envia o tamanho formatado
            'created_at' => $backup['created_at'] ?? null
        ]);
    } else {
        echo json_encode(['success' => true, 'exists' => false]);
    }
    $stmt->close();
}

function restore_backup($conn) {
    $reqs = check_server_requirements();
    if (!$reqs['success']) { echo json_encode($reqs); return; }

    $config = get_backup_config($conn);

    // 1. Encontra o backup mais recente
    $files = glob($config['backup_dir'] . 'backup-financeiro-*.tar.gz');
    if (empty($files)) {
        echo json_encode(['success' => false, 'message' => 'Nenhum backup encontrado no servidor.']); return;
    }
    usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
    $backup_file_path = $files[0];

    // 2. Chama a função de restauração
    $result = execute_restore($conn, $backup_file_path, $config);
    echo json_encode($result);
}

function upload_restore($conn) {
    $reqs = check_server_requirements();
    if (!$reqs['success']) { echo json_encode($reqs); return; }
    
    if (!isset($_FILES['backupFile']) || $_FILES['backupFile']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Erro no upload do arquivo.']); return;
    }

    $file = $_FILES['backupFile'];
    if (pathinfo($file['name'], PATHINFO_EXTENSION) !== 'gz' || !str_contains($file['name'], '.tar.gz')) {
        echo json_encode(['success' => false, 'message' => 'Arquivo inválido. Apenas .tar.gz são permitidos.']); return;
    }
    
    $config = get_backup_config($conn);
    $uploaded_file_path = $config['backup_dir'] . 'restore-' . $file['name'];
    
    if (!move_uploaded_file($file['tmp_name'], $uploaded_file_path)) {
        echo json_encode(['success' => false, 'message' => 'Falha ao salvar o arquivo enviado no servidor.']); return;
    }

    // 2. Chama a função de restauração
    $result = execute_restore($conn, $uploaded_file_path, $config);
    
    // 3. Limpa o arquivo enviado
    unlink($uploaded_file_path);
    
    echo json_encode($result);
}

function execute_restore($conn, $backup_file_path, $config) {
    // 1. Extrai o .tar.gz protegendo arquivos específicos do ambiente atual
    $tar_command = sprintf(
        "tar -xzf %s --overwrite --no-same-owner --no-same-permissions --touch --exclude='./.user.ini' --exclude='.user.ini' --exclude='./includes/db.php' --exclude='includes/db.php' --exclude='./includes/database.php' --exclude='includes/database.php' -C %s 2>&1; echo \"\nEXIT_CODE:\$?\"",
        escapeshellarg($backup_file_path),
        escapeshellarg($config['project_root'])
    );
    $tar_output = (string)shell_exec($tar_command);
    if (preg_match('/EXIT_CODE:(\d+)/', $tar_output, $m) && (int)$m[1] !== 0) {
        error_log("Falha no tar ao restaurar: " . trim($tar_output));
        return ['success' => false, 'message' => 'Erro ao extrair o arquivo de backup. Verifique includes/php_errors.log.'];
    }

    // 2. Encontra o arquivo .sql que foi extraído (novo padrão ou antigo)
    $sql_files = array_merge(
        glob($config['project_root'] . '/database_backup.sql') ?: [],
        glob($config['project_root'] . '/db-backup-*.sql') ?: []
    );
    if (empty($sql_files)) {
        return ['success' => false, 'message' => 'Arquivo .sql não encontrado dentro do backup. A restauração de arquivos foi feita, mas o banco de dados falhou.'];
    }
    $sql_file_path = $sql_files[0];

    // 2.1. Normaliza avisos, sandbox e collations entre MySQL e MariaDB
    $sql_content = file_get_contents($sql_file_path);
    if ($sql_content !== false) {
        $sql_cleaned = preg_replace('/\A(?:(?:mysqldump|mariadb-dump|Warning)[^\r\n]*\R)+/i', '', $sql_content);
        $sql_cleaned = preg_replace('/^\/\*M?!999999\\\\- enable the sandbox mode \*\/[ \t]*\R?/m', '', $sql_cleaned);
        $sql_cleaned = str_replace(
            ['utf8mb4_0900_ai_ci', 'utf8mb4_0900_as_ci', 'utf8mb4_uca1400_ai_ci'],
            'utf8mb4_unicode_ci',
            $sql_cleaned
        );
        // Gatilhos não vêm do dump: com binlog ativo criá-los exige SUPER e o DEFINER pode ser de outro
        // usuário/servidor. Os dados entram com os valores de sincronização originais e os gatilhos são
        // recriados logo depois pela migração 001_sync (com o usuário desta instalação).
        $had_triggers = false;
        if ($sql_cleaned !== null) {
            $sql_cleaned = preg_replace_callback('/^DELIMITER ;;\R.*?^DELIMITER ;[ \t]*\R?/ms', function ($m) use (&$had_triggers) {
                if (stripos($m[0], 'TRIGGER') === false) return $m[0];
                $had_triggers = true;
                return '';
            }, $sql_cleaned);
            $sql_cleaned = preg_replace('~/\*!50017 DEFINER=[^*]*\*/ ?~', '', $sql_cleaned);
        }
        if ($sql_cleaned !== null && $sql_cleaned !== $sql_content) {
            file_put_contents($sql_file_path, $sql_cleaned);
        }
    }

    // 3. Restaura o Banco de Dados capturando erro real e código de saída
    $mysql_bin = trim((string)shell_exec('command -v mariadb || command -v mysql'));
    if ($mysql_bin === '') {
        $mysql_bin = 'mysql';
    }

    $conn_args = build_mysql_conn_args($conn, $config);

    $restore_command = sprintf(
        "MYSQL_PWD=%s %s %s --default-character-set=utf8mb4 %s < %s 2>&1; rc=\$?; echo ''; echo EXIT_CODE:\$rc",
        escapeshellarg($config['pass']),
        escapeshellarg($mysql_bin),
        $conn_args,
        escapeshellarg($config['dbname']),
        escapeshellarg($sql_file_path)
    );
    $restore_output = (string)shell_exec($restore_command);

    // 4. Limpa o arquivo .sql extraído
    if (file_exists($sql_file_path)) {
        unlink($sql_file_path);
    }

    $exit_code = 1;
    if (preg_match('/EXIT_CODE:(\d+)/', $restore_output, $m)) {
        $exit_code = (int)$m[1];
    }

    if ($exit_code !== 0) {
        $clean_error = trim(preg_replace('/EXIT_CODE:\d+/', '', $restore_output));
        error_log("Falha na restauração do MySQL (exit {$exit_code}): " . $clean_error);
        return [
            'success' => false,
            'message' => 'Arquivos restaurados, mas o banco falhou: ' . substr($clean_error, 0, 220)
        ];
    }

    // 5. Recria a estrutura de sincronização do app (colunas, tabelas e gatilhos que faltarem)
    $sync_file = $config['project_root'] . '/migrations/001_sync.php';
    if (is_file($sync_file)) {
        try {
            $conn->select_db($config['dbname']);
            $migrate = require $sync_file;
            if (is_callable($migrate)) $migrate($conn);
        } catch (Throwable $e) {
            error_log('Restauração: falha ao recriar gatilhos de sincronização: ' . $e->getMessage());
            $super = stripos($e->getMessage(), 'SUPER') !== false || stripos($e->getMessage(), 'log_bin_trust') !== false;
            $command = 'sudo mysql -e "SET GLOBAL log_bin_trust_function_creators = 1;" && cd ' . escapeshellarg($config['project_root'])
                . ' && php migrations/run.php --sync && sudo mysql -e "SET GLOBAL log_bin_trust_function_creators = 0;"';
            return [
                'success' => true,
                'warning' => true,
                'message' => 'Banco e arquivos restaurados. Só falta recriar os gatilhos de sincronização do app Android'
                    . ($super ? ' (com o binlog ativo o servidor exige permissão SUPER). Rode no terminal do servidor:'
                              : ': ' . substr($e->getMessage(), 0, 200) . ' — depois rode no terminal do servidor:'),
                'command' => $command,
            ];
        }
    }

    return ['success' => true, 'message' => 'Restauração concluída com sucesso!'];
}
// Função para sugerir categoria baseada em regras
function suggest_category($conn, $establishment) {
    $stmt = $conn->prepare("SELECT category_id FROM category_rules WHERE ? LIKE CONCAT('%', keyword, '%') LIMIT 1");
    $stmt->bind_param("s", $establishment);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row ? $row['category_id'] : null;
}


// Atualizar a função get_card_transactions para trazer o nome da categoria
// (Procure a sua função original e substitua a query SELECT)
// ... na query, use: SELECT ct.*, c.name as category_name, c.color as category_color 
// FROM card_transactions ct LEFT JOIN categories c ON ct.category_id = c.id ...
function add_category($conn) {
    $name = $_POST['name'] ?? '';
    $color = $_POST['color'] ?? '#4F46E5';
    if (empty($name)) { echo json_encode(['success' => false, 'message' => 'Nome é obrigatório.']); return; }
    
    $stmt = $conn->prepare("INSERT INTO categories (name, color) VALUES (?, ?)");
    $stmt->bind_param("ss", $name, $color);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Categoria adicionada.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ou categoria já existe.']);
    }
    $stmt->close();
}

function delete_category($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); return; }

    // 1. Verifica se está sendo usada em Cartões
    $stmt1 = $conn->prepare("SELECT establishment, transaction_date FROM card_transactions WHERE category_id = ? LIMIT 1");
    $stmt1->bind_param("i", $id); $stmt1->execute();
    $res1 = $stmt1->get_result()->fetch_assoc();

    // 2. Verifica se está sendo usada em Conta Corrente
    $stmt2 = $conn->prepare("SELECT establishment, transaction_date FROM account_transactions WHERE category_id = ? LIMIT 1");
    $stmt2->bind_param("i", $id); $stmt2->execute();
    $res2 = $stmt2->get_result()->fetch_assoc();

    // Se encontrar uso em qualquer uma, bloqueia e informa o motivo
    $uso = $res1 ?: $res2;
    if ($uso) {
        $data = date('d/m/Y', strtotime($uso['transaction_date']));
        echo json_encode([
            'success' => false, 
            'message' => "Bloqueado: Esta categoria está em uso no lançamento '{$uso['establishment']}' em {$data}."
        ]);
        return;
    }

    // Se estiver limpa, apaga
    $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) echo json_encode(['success' => true, 'message' => 'Categoria excluída.']);
    else echo json_encode(['success' => false, 'message' => 'Erro ao excluir categoria.']);
}
function update_category_rule($conn) {
    $category_id = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $keyword = $_POST['keyword'] ?? '';
    
    if (!$category_id || empty(trim($keyword))) {
        echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO category_rules (category_id, keyword) VALUES (?, ?) ON DUPLICATE KEY UPDATE category_id = ?");
    $stmt->bind_param("isi", $category_id, $keyword, $category_id);
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Regra aprendida com sucesso!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar regra.']);
    }
    $stmt->close();
}
function get_category_suggestion($conn) {
    $establishment = $_GET['establishment'] ?? '';
    if (empty(trim($establishment))) {
        echo json_encode(['success' => true, 'category' => null]);
        return;
    }
    
    $category_id = suggest_category($conn, $establishment); // Usa a função que já existe
    
    if ($category_id) {
        $stmt = $conn->prepare("SELECT id, name, color FROM categories WHERE id = ?");
        $stmt->bind_param("i", $category_id);
        $stmt->execute();
        $cat = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        echo json_encode(['success' => true, 'category' => $cat]);
    } else {
        echo json_encode(['success' => true, 'category' => null]);
    }
}
function get_budgets($conn) {
    $result = $conn->query("SELECT * FROM category_budgets");
    echo json_encode(['success' => true, 'budgets' => $result->fetch_all(MYSQLI_ASSOC)]);
}

function save_budget($conn) {
    $category_id = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    
    if (!$category_id || $amount === false) {
        echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO category_budgets (category_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = ?");
    $stmt->bind_param("idd", $category_id, $amount, $amount);
    
    if ($stmt->execute()) {
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Orçamento salvo.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar.']);
    }
    $stmt->close();
}
function get_calendar_events($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
    $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
    if (!$year || !$month) {
        echo json_encode(['success' => false, 'message' => 'Mês/Ano inválidos.']); return;
    }

    $events = [];

    // 1. Busca Faturas do Mês (Aba Faturas) - Usa 'vendor'
    $stmt1 = $conn->prepare("SELECT vendor as title, invoice_date as date, amount, status, 'Fatura' as type FROM invoices WHERE YEAR(invoice_date) = ? AND MONTH(invoice_date) = ?");
    if ($stmt1) { 
        $stmt1->bind_param("ii", $year, $month);
        $stmt1->execute();
        $res1 = $stmt1->get_result();
        while($row = $res1->fetch_assoc()) { $events[] = $row; }
        $stmt1->close();
    }

    // 2. Busca Despesas do Mês (Aba Despesas) - CORRIGIDO PARA 'establishment'
    $stmt2 = $conn->prepare("SELECT establishment as title, transaction_date as date, amount, status, 'Despesa' as type FROM expenses WHERE YEAR(transaction_date) = ? AND MONTH(transaction_date) = ?");
    if ($stmt2) { 
        $stmt2->bind_param("ii", $year, $month);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        while($row = $res2->fetch_assoc()) { $events[] = $row; }
        $stmt2->close();
    }

    // Devolve para o JavaScript
    echo json_encode(['success' => true, 'events' => $events]);
}
function get_yearly_comparison($conn) {
    $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
    if (!$year) {
        echo json_encode(['success' => false, 'message' => 'Ano inválido.']); return;
    }
    $prev_year = $year - 1;

    // Inicializa os 12 meses com valor 0.00 para os dois anos
    $totals = [
        'current_year' => array_fill(1, 12, 0),
        'prev_year' => array_fill(1, 12, 0)
    ];

    // 1. Soma transações de Cartões
    $stmt1 = $conn->prepare("SELECT statement_year as y, statement_month as m, SUM(amount) as total FROM card_transactions WHERE statement_year IN (?, ?) GROUP BY y, m");
    if ($stmt1) {
        $stmt1->bind_param("ii", $year, $prev_year); $stmt1->execute(); $res1 = $stmt1->get_result();
        while($row = $res1->fetch_assoc()) {
            if ($row['y'] == $year) $totals['current_year'][$row['m']] += $row['total'];
            else if ($row['y'] == $prev_year) $totals['prev_year'][$row['m']] += $row['total'];
        }
        $stmt1->close();
    }

    // 2. Soma Faturas (Invoices)
    $stmt2 = $conn->prepare("SELECT YEAR(invoice_date) as y, MONTH(invoice_date) as m, SUM(amount) as total FROM invoices WHERE YEAR(invoice_date) IN (?, ?) GROUP BY y, m");
    if ($stmt2) {
        $stmt2->bind_param("ii", $year, $prev_year); $stmt2->execute(); $res2 = $stmt2->get_result();
        while($row = $res2->fetch_assoc()) {
            if ($row['y'] == $year) $totals['current_year'][$row['m']] += $row['total'];
            else if ($row['y'] == $prev_year) $totals['prev_year'][$row['m']] += $row['total'];
        }
        $stmt2->close();
    }

    // 3. Soma Despesas Manuais (Expenses)
    $stmt3 = $conn->prepare("SELECT YEAR(transaction_date) as y, MONTH(transaction_date) as m, SUM(amount) as total FROM expenses WHERE YEAR(transaction_date) IN (?, ?) GROUP BY y, m");
    if ($stmt3) {
        $stmt3->bind_param("ii", $year, $prev_year); $stmt3->execute(); $res3 = $stmt3->get_result();
        while($row = $res3->fetch_assoc()) {
            if ($row['y'] == $year) $totals['current_year'][$row['m']] += $row['total'];
            else if ($row['y'] == $prev_year) $totals['prev_year'][$row['m']] += $row['total'];
        }
        $stmt3->close();
    }

    // Prepara os dados mastigados para o Gráfico
    $formatted = [
        'labels' => ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'],
        'current_year_data' => array_values($totals['current_year']),
        'prev_year_data' => array_values($totals['prev_year'])
    ];

    echo json_encode(['success' => true, 'data' => $formatted, 'current_year' => $year, 'prev_year' => $prev_year]);
}
function get_all_attachments($conn) {
    $attachments = [];

    // 1. Busca Faturas Originais (Invoices) - Usa 'file_path'
    $res1 = $conn->query("SELECT id, vendor as title, invoice_date as date, amount, file_path, 'Fatura' as source FROM invoices WHERE file_path IS NOT NULL AND file_path != ''");
    if ($res1) { 
        while($row = $res1->fetch_assoc()) { $attachments[] = $row; } 
    }

    // 2. Busca Boletos Anexados (Invoices) - Usa 'boleto_path'
    $res2 = $conn->query("SELECT id, vendor as title, invoice_date as date, amount, boleto_path as file_path, 'Boleto' as source FROM invoices WHERE boleto_path IS NOT NULL AND boleto_path != ''");
    if ($res2) { 
        while($row = $res2->fetch_assoc()) { $attachments[] = $row; } 
    }

    // 3. Busca Comprovantes de Faturas (Invoices) - Usa 'receipt_path'
    $res3 = $conn->query("SELECT id, vendor as title, payment_date as date, amount, receipt_path as file_path, 'Comprovante' as source FROM invoices WHERE receipt_path IS NOT NULL AND receipt_path != ''");
    if ($res3) { 
        while($row = $res3->fetch_assoc()) { $attachments[] = $row; } 
    }

    // 4. Busca Comprovantes de Despesas (Expenses) - Usa 'receipt_path' e 'establishment'
    $res4 = $conn->query("SELECT id, establishment as title, transaction_date as date, amount, receipt_path as file_path, 'Despesa' as source FROM expenses WHERE receipt_path IS NOT NULL AND receipt_path != ''");
    if ($res4) { 
        while($row = $res4->fetch_assoc()) { $attachments[] = $row; } 
    }

    // Ordena do mais recente para o mais antigo
    usort($attachments, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });

    echo json_encode(['success' => true, 'attachments' => $attachments]);
}
function download_filtered_attachments_zip($conn) {
    // 1. Sanitização e captura dos filtros enviados pelo JavaScript
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $typeFilter = isset($_GET['type']) ? trim($_GET['type']) : '';
    $dateFilter = isset($_GET['date']) ? trim($_GET['date']) : ''; // Formato esperado: YYYY-MM

    $attachments = [];

    // 2. Coleta de todas as fontes de arquivos igual ao método original get_all_attachments()
    // Faturas Originais (Invoices)
    $res1 = $conn->query("SELECT vendor as title, invoice_date as date, file_path, 'Fatura' as source FROM invoices WHERE file_path IS NOT NULL AND file_path != ''");
    if ($res1) { while($row = $res1->fetch_assoc()) { $attachments[] = $row; } }

    // Boletos Anexados (Invoices)
    $res2 = $conn->query("SELECT vendor as title, invoice_date as date, boleto_path as file_path, 'Boleto' as source FROM invoices WHERE boleto_path IS NOT NULL AND boleto_path != ''");
    if ($res2) { while($row = $res2->fetch_assoc()) { $attachments[] = $row; } }

    // Comprovantes de Faturas (Invoices)
    $res3 = $conn->query("SELECT vendor as title, payment_date as date, receipt_path as file_path, 'Comprovante' as source FROM invoices WHERE receipt_path IS NOT NULL AND receipt_path != ''");
    if ($res3) { while($row = $res3->fetch_assoc()) { $attachments[] = $row; } }

    // Comprovantes de Despesas (Expenses)
    $res4 = $conn->query("SELECT establishment as title, transaction_date as date, receipt_path as file_path, 'Despesa' as source FROM expenses WHERE receipt_path IS NOT NULL AND receipt_path != ''");
    if ($res4) { while($row = $res4->fetch_assoc()) { $attachments[] = $row; } }

    // 3. Filtragem dos arquivos em memória de acordo com os filtros ativos na UI
    $filteredFiles = [];
    foreach ($attachments as $item) {
        // Filtro A: Tipo de Anexo
        if ($typeFilter !== '' && $item['source'] !== $typeFilter) {
            continue;
        }

        // Filtro B: Data (Ano e Mês no formato YYYY-MM)
        if ($dateFilter !== '') {
            if (strpos($item['date'], $dateFilter) !== 0) {
                continue;
            }
        }

        // Filtro C: Barra de pesquisa de texto por Fornecedor/Estabelecimento
        if ($search !== '') {
            if (stripos($item['title'], $search) === false) {
                continue;
            }
        }

        // Se passar por todas as regras e o arquivo físico existir no servidor, adiciona à lista
        $filePath = $item['file_path'];
        if (!empty($filePath) && file_exists($filePath) && !is_dir($filePath)) {
            $filteredFiles[] = $filePath;
        }
    }

    // Se a listagem filtrada estiver vazia, retorna um alerta via JS e volta para a tela anterior
    if (empty($filteredFiles)) {
        header('Content-Type: text/html; charset=utf-8');
        echo "<script>alert('Nenhum arquivo físico encontrado para o filtro ativo!'); window.history.back();</script>";
        exit;
    }

    // 4. Criação do arquivo ZIP temporário na pasta /temp/ do servidor
    $zip = new ZipArchive();
    $rootPath = realpath(__DIR__ . '/../');
    $tempDir = $rootPath . '/temp';
    
    if (!is_dir($tempDir)) {
        mkdir($tempDir, 0755, true);
    }
    
    $zipFileName = $tempDir . '/anexos_filtrados_' . time() . '.zip';

    if ($zip->open($zipFileName, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        foreach ($filteredFiles as $file) {
            // Adiciona o arquivo usando apenas o nome base (limpa o caminho das pastas) para não criar subdiretórios no ZIP
            $zip->addFile($file, basename($file));
        }
        $zip->close();
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo "<script>alert('Erro crítico ao criar o arquivo compactado no servidor.'); window.history.back();</script>";
        exit;
    }

    // 5. Força o download do arquivo ZIP no navegador do usuário e faz a limpeza do servidor
    if (file_exists($zipFileName)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="anexos_filtrados_' . date('d-m-Y_H-i') . '.zip"');
        header('Content-Length: ' . filesize($zipFileName));
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Limpa buffer de saída antes de ler o arquivo (evita arquivos corrompidos)
        if (ob_get_level()) ob_end_clean();
        
        readfile($zipFileName);
        
        // Remove o arquivo ZIP temporário do servidor após o download completo
        unlink($zipFileName);
        exit;
    }
}
function inline_update_account($conn) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? '';

    // A MÁGICA ESTÁ AQUI: Adicionamos 'status' e 'category_id' na lista VIP
    $allowed_fields = ['transaction_date', 'establishment', 'devedor', 'amount', 'status', 'category_id'];
    
    if (!$id || !in_array($field, $allowed_fields)) {
        echo json_encode(['success' => false, 'message' => 'Campo inválido.']); return;
    }


    // Se for o valor, faz a limpeza inteligente
    if ($field === 'amount') {
        $value = str_replace(['R$', ' '], '', $value); // Remove cifrão e espaços
        
        // Se houver vírgula, é o formato brasileiro (ex: 1.250,00)
        if (strpos($value, ',') !== false) {
            $value = str_replace('.', '', $value); // Remove ponto de milhar
            $value = str_replace(',', '.', $value); // Troca vírgula por ponto decimal
        }
        // Se NÃO houver vírgula mas houver ponto (ex: 1.00), o PHP não remove o ponto!
        
        $value = (float)$value;
    }

    $stmt = $conn->prepare("UPDATE account_transactions SET `$field` = ? WHERE id = ?");
    $stmt->bind_param("si", $value, $id);
    
    if ($stmt->execute()) echo json_encode(['success' => true]);
    else echo json_encode(['success' => false]);
    $stmt->close();
}


function guess_category($conn) {
    $establishment = trim($_POST['establishment'] ?? '');
    if (empty($establishment)) {
        echo json_encode(['success' => false, 'message' => 'Estabelecimento vazio']); return;
    }

    $est_clean = mb_strtolower($establishment);
    $est_normalized = normalize_string($est_clean);

    // 1. Busca todas as categorias do banco
    $res = $conn->query("SELECT id, name, color FROM categories");
    $categories = [];
    $cat_names = [];
    while ($row = $res->fetch_assoc()) {
        $categories[] = $row;
        $cat_names[] = $row['name'];
    }

    $guessed_category = null;
    $source = '';

    // ==========================================
    // CÉREBRO 1: CORRESPONDÊNCIA DIRETA (O ÓBVIO)
    // ==========================================
    // Se você digitar "Transporte Urbano", ele acha a categoria "Transporte" na hora.
    foreach ($categories as $cat) {
        $cat_norm = normalize_string(mb_strtolower(trim($cat['name'])));
        
        // Verifica se o nome da categoria está dentro do que você digitou, ou vice-versa
        if (strpos($est_normalized, $cat_norm) !== false || strpos($cat_norm, $est_normalized) !== false) {
            $guessed_category = $cat;
            $source = 'Nome Exato'; // Usaremos a engrenagem para indicar essa fonte
            break;
        }
    }

    // ==========================================
    // CÉREBRO 2: REGRAS MANUAIS (category_rules)
    // ==========================================
    if (!$guessed_category) {
        $sql = "SELECT c.id, c.name, c.color 
                FROM category_rules r 
                JOIN categories c ON r.category_id = c.id 
                WHERE LOWER(?) LIKE CONCAT('%', LOWER(r.keyword), '%') 
                   OR LOWER(r.keyword) LIKE CONCAT('%', LOWER(?), '%') 
                LIMIT 1";
                
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $est_clean, $est_clean);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $guessed_category = $row;
            $source = 'Regra';
        }
        $stmt->close();
    }

    // ==========================================
    // CÉREBRO 3: INTELIGÊNCIA ARTIFICIAL (Ollama)
    // ==========================================
    // Só consome CPU da IA se for um nome totalmente desconhecido
    if (!$guessed_category) {
        $ollama_url = 'http://localhost:11434/api/generate';
        $prompt = "Você é um classificador financeiro. A qual destas categorias o gasto '{$establishment}' pertence? Opções: " . implode(", ", $cat_names) . ". Responda apenas com o nome da categoria escolhida.";
        
        $ch = curl_init($ollama_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 35); // Aumentei para 5 segundos para o Ollama carregar
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'model' => 'gpt-oss:120b-cloud', // Verifique se este é exatamente o nome do modelo que você tem baixado
            'prompt' => $prompt,
            'stream' => false
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch); // Captura se deu erro de Timeout ou Conexão
        curl_close($ch);

        // ==========================================
        // SISTEMA DE ESPIONAGEM FORÇADA (ia_debug.txt)
        // ==========================================
        $debug_log = "[" . date('H:i:s') . "] Estab: '{$establishment}' | HTTP: {$http_code} | Erro: {$curl_err}\n";

        if ($http_code == 200 && $response) {
            $data = json_decode($response, true);
            if (isset($data['response'])) {
                $debug_log .= "-> Resposta Ollama: " . trim($data['response']) . "\n";
                
                $ia_answer = normalize_string(mb_strtolower(trim($data['response'])));
                foreach ($categories as $cat) {
                    $cat_normalized = normalize_string(mb_strtolower(trim($cat['name'])));
                    if (strpos($ia_answer, $cat_normalized) !== false) {
                        $guessed_category = $cat;
                        $source = 'IA';
                        $debug_log .= "-> SUCESSO! Categoria associada: " . $cat['name'] . "\n";
                        break;
                    }
                }
            } else {
                $debug_log .= "-> Falha: Resposta veio sem a chave 'response'.\n";
            }
        } else {
            $debug_log .= "-> Resposta Bruta do Servidor: " . $response . "\n";
        }
        $debug_log .= "-----------------------------------------\n";
        
        // Força a gravação em um arquivo txt chamado ia_debug.txt dentro da pasta includes
        fp_log('ia_debug', $debug_log);
        // ==========================================
    }

    // Retorna o resultado final
    if ($guessed_category) {
        echo json_encode(['success' => true, 'category' => $guessed_category, 'source' => $source]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Nenhuma categoria deduzida']);
    }
}

// =========================================================================
// PREVISÃO INTELIGENTE COM OLLAMA (DADOS ESTRUTURADOS E COMPLETOS)
// =========================================================================
// =========================================================================
// PREVISÃO INTELIGENTE COM OLLAMA (VERSÃO ETL OTIMIZADA)
// =========================================================================
function generate_ai_forecast($conn) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');

    // Blindagem de Tempo (Tenta forçar o servidor a esperar 5 minutos)
    ini_set('max_execution_time', 300); 
    set_time_limit(300);

    try {
        $request_data = $_REQUEST;
        $json_data = json_decode(file_get_contents('php://input'), true);
        if (is_array($json_data)) {
            $request_data = array_merge($request_data, $json_data);
        }

        $target_month = isset($request_data['month']) ? (int)$request_data['month'] : (int)date('n');
        $target_year = isset($request_data['year']) ? (int)$request_data['year'] : (int)date('Y');
        
        // --- CAPTURA O MODELO ENVIADO PELO FRONTEND ---
        $ai_model = (isset($request_data['ai_model']) && trim($request_data['ai_model']) !== '') 
                    ? trim($request_data['ai_model']) 
                    : 'llama3.2:1b';

        $bm = $target_month - 1; 
        $by = $target_year;
        if ($bm == 0) { $bm = 12; $by--; }

        $forecast = [
            'fixed' => [], 
            'variable' => [], 
            'totalIncome' => 0
        ];

        $debug_log = "\n\n[" . date('d/m/Y H:i:s') . "] === PREVISÃO IA: ALVO {$target_month}/{$target_year} | BASE {$bm}/{$by} ===\n";

        // ---------------------------------------------------------
        // 1. BUSCA RECEITA MENSAL
        // ---------------------------------------------------------
        $sql_inc = "SELECT SUM(amount) as total FROM revenues WHERE transaction_month = ? AND transaction_year = ? AND status = 'recebido'";
        $stmt_inc = $conn->prepare($sql_inc);
        $stmt_inc->bind_param("ii", $bm, $by);
        $stmt_inc->execute();
        $forecast['totalIncome'] = (float)($stmt_inc->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt_inc->close();

        // ---------------------------------------------------------
        // 2. BUSCA GASTOS FIXOS (Faturas e Parcelas)
        // ---------------------------------------------------------
        $sql_inv = "SELECT vendor as establishment, amount, devedor 
                    FROM invoices 
                    WHERE MONTH(invoice_date) = ? AND YEAR(invoice_date) = ?
                    AND devedor IS NOT NULL AND devedor NOT IN ('', 'Nenhum', 'Ignorar')";
        $stmt_inv = $conn->prepare($sql_inv);
        $stmt_inv->bind_param("ii", $target_month, $target_year);
        $stmt_inv->execute();
        $res_inv = $stmt_inv->get_result();
        while ($row = $res_inv->fetch_assoc()) {
            $forecast['fixed'][] = [
                'type' => 'Fixo', 'source' => 'Fatura', 'category' => 'Contas da Casa',
                'establishment' => $row['establishment'], 'amount' => (float)$row['amount'], 'devedor' => $row['devedor']
            ];
        }
        $stmt_inv->close();

        $sql_card_fixed = "SELECT t.establishment, t.amount, t.details, t.devedor, c.name as cat 
                     FROM card_transactions t LEFT JOIN categories c ON t.category_id = c.id 
                     WHERE t.statement_month = ? AND t.statement_year = ?
                     AND t.details LIKE '%/%' AND t.devedor IS NOT NULL AND t.devedor NOT IN ('', 'Nenhum', 'Ignorar')";
        $stmt_card_f = $conn->prepare($sql_card_fixed);
        $stmt_m = $target_month - 1; $stmt_y = $target_year;
        if($stmt_m == 0) { $stmt_m = 12; $stmt_y--; }
        $stmt_card_f->bind_param("ii", $stmt_m, $stmt_y);
        $stmt_card_f->execute();
        $res_card_f = $stmt_card_f->get_result();
        while ($row = $res_card_f->fetch_assoc()) {
            preg_match('/(\d+)\/(\d+)/', $row['details'], $matches);
            if (count($matches) == 3 && (int)$matches[1] <= (int)$matches[2]) {
                $forecast['fixed'][] = [
                    'type' => 'Fixo', 'source' => 'Cartão', 'category' => $row['cat'] ?? 'Compras Parceladas',
                    'establishment' => $row['establishment'] . " ({$row['details']})", 'amount' => (float)$row['amount'], 'devedor' => $row['devedor']
                ];
            }
        }
        $stmt_card_f->close();

        // ---------------------------------------------------------
        // 3. LEVANTAMENTO E PRÉ-AGRUPAMENTO VARIÁVEL (O TRATOR PHP)
        // ---------------------------------------------------------
        $aggregated_vars = [];
        $total_vars_found = 0;

        $inject_to_context = function($source, $res) use (&$aggregated_vars, &$total_vars_found) {
            while ($row = $res->fetch_assoc()) {
                $cat = $row['cat'] ?? 'Geral';
                $est = trim(str_replace(['|', '-'], ' ', $row['establishment'])); 
                $dev = $row['devedor'] ?? 'Desconhecido';
                $amt = (float)$row['amount'];
                
                $key = "{$source}|{$cat}|{$est}|{$dev}";
                if (!isset($aggregated_vars[$key])) { $aggregated_vars[$key] = 0; }
                $aggregated_vars[$key] += $amt;
                $total_vars_found++;
            }
        };

        // Cartões (Sem parcelas)
        $sql_c_var = "SELECT t.establishment, t.amount, t.devedor, c.name as cat FROM card_transactions t LEFT JOIN categories c ON t.category_id = c.id WHERE t.statement_month = ? AND t.statement_year = ? AND (t.details IS NULL OR t.details NOT LIKE '%/%') AND t.devedor IS NOT NULL AND t.devedor NOT IN ('', 'Ignorar')";
        $stmt_c = $conn->prepare($sql_c_var);
        $base_c_m = $bm - 1; $base_c_y = $by; if($base_c_m == 0){$base_c_m = 12; $base_c_y--;}
        $stmt_c->bind_param("ii", $base_c_m, $base_c_y);
        $stmt_c->execute(); $inject_to_context("CARTAO", $stmt_c->get_result()); $stmt_c->close();

        // Conta Corrente
        $sql_a_var = "SELECT t.establishment, t.amount, t.devedor, c.name as cat FROM account_transactions t LEFT JOIN categories c ON t.category_id = c.id WHERE t.transaction_month = ? AND t.transaction_year = ? AND t.devedor IS NOT NULL AND t.devedor NOT IN ('', 'Ignorar')";
        $stmt_a = $conn->prepare($sql_a_var);
        $stmt_a->bind_param("ii", $bm, $by);
        $stmt_a->execute(); $inject_to_context("CONTA_CORRENTE", $stmt_a->get_result()); $stmt_a->close();

        // Despesas
        $sql_e_var = "SELECT e.establishment, e.amount, e.debtor as devedor, c.name as cat FROM expenses e LEFT JOIN categories c ON e.category_id = c.id WHERE e.transaction_month = ? AND e.transaction_year = ? AND e.debtor IS NOT NULL AND e.debtor NOT IN ('', 'Ignorar')";
        $stmt_e = $conn->prepare($sql_e_var);
        $stmt_e->bind_param("ii", $bm, $by);
        $stmt_e->execute(); $inject_to_context("DESPESA", $stmt_e->get_result()); $stmt_e->close();

        // Monta Texto pra IA
        $var_context = "ORIGEM|CATEGORIA|ESTABELECIMENTO|DEVEDOR|VALOR\n";
        $grouped_count = 0;
        foreach ($aggregated_vars as $key => $total_amount) {
            if ($total_amount > 5) {
                $amt_fmt = number_format($total_amount, 2, '.', '');
                $var_context .= "{$key}|{$amt_fmt}\n";
                $grouped_count++;
            }
        }

        $debug_log .= "-> Transações brutas: $total_vars_found | Agrupadas: $grouped_count\n";

        // ---------------------------------------------------------
        // 4. CHAMADA AO OLLAMA
        // ---------------------------------------------------------
        if ($grouped_count > 0) {
            $prompt = "Você é um robô de ETL. Processe os dados abaixo multiplicando cada Valor por 1.03.\n";
            $prompt .= "É PROIBIDO escrever qualquer texto além dos dados. NÃO use tabelas Markdown.\n\n";
            $prompt .= $var_context;

            $debug_log .= "Iniciando cURL para Ollama...\n";
            
            $ch = curl_init('http://127.0.0.1:11434/api/generate');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 1200); // 20 minutos 
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                'model' => $ai_model,
                'prompt' => $prompt,
                'stream' => false,
                'options' => ['temperature' => 0.1, 'num_ctx' => 8192]
            ]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            
            $resp = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            
            $debug_log .= "HTTP Code: $http_code | Erro cURL: $curl_error\n";
            
            if ($http_code == 200 && $resp) {
                $ia_res = json_decode($resp, true);
                $resposta_ia = trim($ia_res['response'] ?? '');
                $linhas = explode("\n", $resposta_ia);
                $debug_log .= "-> Resposta Bruta IA:\n" . $resposta_ia . "\n\n";
                
                $parse_count = 0;
                foreach ($linhas as $l) {
                    $l = trim($l, " \t\n\r\0\x0B|");
                    if (empty($l) || strpos($l, '---') !== false || stripos($l, 'Origem') !== false) continue;

                    $p = explode('|', $l);
                    if (count($p) >= 5) {
                        $valRaw = preg_replace('/[^\d.,]/', '', $p[4]);
                        if (strpos($valRaw, ',') !== false && strpos($valRaw, '.') !== false) {
                            $valRaw = str_replace('.', '', $valRaw); 
                        }
                        $valRaw = str_replace(',', '.', $valRaw);
                        $valFinal = (float)$valRaw;

                        if ($valFinal > 0 && !empty(trim($p[2]))) {
                            $forecast['variable'][] = [
                                'type' => 'IA', 
                                'source' => trim($p[0]),
                                'category' => trim($p[1]),
                                'establishment' => trim($p[2]), 
                                'devedor' => trim($p[3]),
                                'amount' => $valFinal
                            ];
                            $parse_count++;
                        }
                    }
                }
                $debug_log .= "-> Sucesso. $parse_count projetados.\n";
            } else {
                $debug_log .= "-> FALHA DE OLLAMA. HTTP: $http_code | Erro: $curl_error\n";
                throw new Exception("O servidor de IA local falhou ou excedeu o tempo (CURL Error: $curl_error).");
            }
            curl_close($ch);
        } else {
            $debug_log .= "-> Cancelado: Sem dados variáveis.\n";
        }

        fp_log('ia_forecast_debug', $debug_log);

        echo json_encode(['success' => true, 'forecast' => $forecast, 'target_month' => $target_month, 'target_year' => $target_year]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// =========================================================================
// MOTOR DE SIMULAÇÃO (CARTÃO = DATA ORIGINAL | FATURA/DÉBITO = DATA PROJETADA)
// =========================================================================
function get_simulation_data($conn) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');

    try {
        $target_month = (int)($_GET['month'] ?? date('n'));
        $target_year = (int)($_GET['year'] ?? date('Y'));
        $card_id = (int)($_GET['card_id'] ?? 0);

        $current_month = (int)date('n');
        $current_year = (int)date('Y');

        $requested_abs = ($target_year * 12) + $target_month;
        $now_abs = ($current_year * 12) + $current_month;
        
        $months_diff = $requested_abs - $now_abs;
        $is_future = ($months_diff > 0);
        
        $cards = []; $invoices = []; $debits = [];

        if (!$is_future) {
            // ==========================================================
            // MODO REAL: Março ou anterior (Datas 100% originais do banco)
            // ==========================================================
            $date_ref = new DateTime("$target_year-$target_month-01");
            $date_ref->modify('-1 month');
            $s_m = (int)$date_ref->format('n');
            $s_y = (int)$date_ref->format('Y');

            $card_filter = ($card_id > 0) ? " AND card_id = $card_id" : "";
            $cards = $conn->query("SELECT id, transaction_date, establishment, devedor, details, amount FROM card_transactions WHERE statement_month = $s_m AND statement_year = $s_y $card_filter")->fetch_all(MYSQLI_ASSOC);

            $invoices = $conn->query("SELECT id, invoice_date as transaction_date, vendor as establishment, devedor, '' as details, amount FROM invoices WHERE MONTH(invoice_date) = $target_month AND YEAR(invoice_date) = $target_year AND devedor NOT IN ('', 'Nenhum', 'Ignorar') AND devedor IS NOT NULL")->fetch_all(MYSQLI_ASSOC);

            $debits = $conn->query("SELECT id, transaction_date, establishment, devedor, '' as details, amount FROM account_transactions WHERE transaction_month = $target_month AND transaction_year = $target_year")->fetch_all(MYSQLI_ASSOC);

        } else {
            // ==========================================================
            // MODO PROJEÇÃO: Futuro (Lógica Diferenciada por Tipo)
            // ==========================================================
            
            // 1. CARTÕES (PROJEÇÃO): Mantém a DATA ORIGINAL da compra
            $card_filter_proj = ($card_id > 0) ? " AND card_id = $card_id " : "";
            $sql_cards_proj = "
                WITH InstallmentData AS (
                    SELECT *,
                        CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(details, '/', 1), ' ', -1), '[^0-9]', ''), ''), '0') AS UNSIGNED) as curr,
                        CAST(COALESCE(NULLIF(REGEXP_REPLACE(SUBSTRING_INDEX(details, '/', -1), '[^0-9]', ''), ''), '0') AS UNSIGNED) as total,
                        TRIM(BOTH ' -' FROM REGEXP_REPLACE(REGEXP_REPLACE(establishment, 'Parcela [0-9]+/[0-9]+', ''), '\\\\([0-9]+/[0-9]+\\\\)', '')) AS clean_est
                    FROM card_transactions
                    WHERE details LIKE '%/%' $card_filter_proj
                ),
                LatestRecord AS (
                    SELECT *, FIRST_VALUE(id) OVER (PARTITION BY card_id, clean_est, total, ROUND(amount,0) ORDER BY statement_year DESC, statement_month DESC, curr DESC) as last_id
                    FROM InstallmentData
                )
                SELECT *, ((statement_year * 12) + statement_month + 1) as last_due_abs FROM LatestRecord WHERE id = last_id";

            $res_cards = $conn->query($sql_cards_proj);
            while ($row = $res_cards->fetch_assoc()) {
                $proj_diff = $requested_abs - $row['last_due_abs'];
                $proj_num = $row['curr'] + $proj_diff;
                if ($proj_num > 0 && $proj_num <= $row['total']) {
                    $row['details'] = "{$proj_num}/{$row['total']}";
                    $row['establishment'] = "{$row['clean_est']} ({$proj_num}/{$row['total']})";
                    
                    // CORREÇÃO: transaction_date permanece a original da compra no banco
                    $cards[] = $row;
                }
            }

            // 2. FATURAS Projetadas: Empurra o mês/ano para frente (Data de Vencimento)
            $res_inv = $conn->query("SELECT id, invoice_date as transaction_date, vendor as establishment, devedor, amount FROM invoices WHERE MONTH(invoice_date) = $current_month AND YEAR(invoice_date) = $current_year AND devedor NOT IN ('', 'Nenhum', 'Ignorar') AND devedor IS NOT NULL");
            while ($row = $res_inv->fetch_assoc()) {
                $d = new DateTime($row['transaction_date']);
                $d->modify("+$months_diff months");
                $row['transaction_date'] = $d->format('Y-m-d');
                $row['details'] = "(Projeção)";
                $invoices[] = $row;
            }

            // 3. DÉBITOS Projetados: Empurra o mês/ano para frente (Data do Débito)
            $res_deb = $conn->query("SELECT id, transaction_date, establishment, devedor, amount FROM account_transactions WHERE transaction_month = $current_month AND transaction_year = $current_year AND devedor NOT IN ('', 'Nenhum', 'Ignorar') AND devedor IS NOT NULL");
            while ($row = $res_deb->fetch_assoc()) {
                $d = new DateTime($row['transaction_date']);
                $d->modify("+$months_diff months");
                $row['transaction_date'] = $d->format('Y-m-d');
                $row['details'] = "(Projeção)";
                $debits[] = $row;
            }
        }

        echo json_encode(['success' => true, 'cards' => $cards, 'invoices' => $invoices, 'debits' => $debits]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

?>
