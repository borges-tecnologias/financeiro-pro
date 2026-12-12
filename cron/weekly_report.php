<?php
/**
 * ============================================================
 * RESUMO SEMANAL FINANCEIRO — weekly_report.php
 * * Como usar:
 * 1. Coloque este arquivo na pasta raiz do seu projeto (junto com api.php)
 * 2. Adicione o e-mail na tabela usuarios:
 * ALTER TABLE usuarios ADD COLUMN email VARCHAR(255) DEFAULT NULL;
 * UPDATE usuarios SET email = 'seu@email.com' WHERE id = 1;
 * 3. Configure o cron para rodar toda segunda-feira às 08h:
 * 0 8 * * 1 /usr/bin/php /caminho/do/projeto/weekly_report.php
 * 4. Opcional: instale PHPMailer via Composer para envio mais confiável:
 * composer require phpmailer/phpmailer
 * ============================================================
 */

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../includes/install_guard.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/config_loader.php';

// Carrega PHPMailer se disponível (procura na raiz ou na própria pasta)
$use_phpmailer = false;
$composer_autoload = __DIR__ . '/../vendor/autoload.php'; // Tenta achar na raiz do site
if (!file_exists($composer_autoload)) {
    $composer_autoload = __DIR__ . '/vendor/autoload.php'; // Tenta na mesma pasta
}

if (file_exists($composer_autoload)) {
    require_once $composer_autoload;
    if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        $use_phpmailer = true;
    }
}

// ============================================================
//  CONFIGURAÇÕES — ajuste aqui
// ============================================================
define('SMTP_HOST',     (string)fp_config('smtp.host', ''));
define('SMTP_PORT',     (int)fp_config('smtp.port', 587));
define('SMTP_USER',     (string)fp_config('smtp.user', ''));
define('SMTP_PASS',     (string)fp_config('smtp.pass', ''));
define('SMTP_FROM_NAME',(string)fp_config('smtp.from_name', 'Portal Financeiro'));
define('APP_URL',       rtrim((string)fp_config('app_url', ''), '/'));
// ============================================================

run_weekly_report($conn);

// ============================================================
//  FUNÇÃO PRINCIPAL
// ============================================================
function run_weekly_report($conn) {

    // Semana: segunda passada até domingo passado
    $today     = new DateTime();
    $weekStart = (clone $today)->modify('last monday');
    $weekEnd   = (clone $weekStart)->modify('+6 days');

    $weekStartStr = $weekStart->format('Y-m-d');
    $weekEndStr   = $weekEnd->format('Y-m-d');
    $weekLabel    = $weekStart->format('d/m') . ' a ' . $weekEnd->format('d/m/Y');

    $month = (int)$weekEnd->format('n');
    $year  = (int)$weekEnd->format('Y');

    // Busca todos os usuários com e-mail cadastrado
    $users = $conn->query("SELECT id, username, email FROM usuarios WHERE email IS NOT NULL AND email != ''")->fetch_all(MYSQLI_ASSOC);

    if (empty($users)) {
        echo "[AVISO] Nenhum usuário com e-mail cadastrado. Adicione e-mails na tabela usuarios.\n";
        return;
    }

    foreach ($users as $user) {
        echo "Processando usuário: {$user['username']} ({$user['email']})...\n";

        $data = collect_weekly_data($conn, $user['id'], $weekStartStr, $weekEndStr, $month, $year);
        $html = build_email_html($user['username'], $weekLabel, $data, $month, $year);

        $subject = build_subject($data, $weekLabel);

        $sent = send_email($user['email'], $user['username'], $subject, $html);

        echo $sent ? "  ✅ E-mail enviado!\n" : "  ❌ Falha no envio.\n";
    }
}

// ============================================================
//  COLETA DE DADOS DA SEMANA
// ============================================================
function collect_weekly_data($conn, $user_id, $weekStart, $weekEnd, $month, $year) {

    $data = [
        'total_week'       => 0,
        'total_invoices'   => 0,
        'total_expenses'   => 0,
        'total_cards'      => 0,
        'invoices'         => [],
        'expenses'         => [],
        'overdue'          => [],
        'upcoming_7days'   => [],
        'by_category'      => [],
        'budgets'          => [],
        'month_total_so_far' => 0,
    ];

    // 1. Faturas vencendo na semana
    $stmt = $conn->prepare("
        SELECT vendor as title, amount, invoice_date as date, status
        FROM invoices
        WHERE invoice_date BETWEEN ? AND ?
        ORDER BY invoice_date ASC
    ");
    $stmt->bind_param("ss", $weekStart, $weekEnd);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $row) {
        $data['invoices'][]     = $row;
        $data['total_invoices'] += (float)$row['amount'];
    }

    // 2. Despesas lançadas na semana
    $stmt = $conn->prepare("
        SELECT e.establishment as title, e.amount, e.transaction_date as date, e.status,
               COALESCE(c.name, 'Sem categoria') as category,
               COALESCE(c.color, '#6B7280') as category_color
        FROM expenses e
        LEFT JOIN categories c ON e.category_id = c.id
        WHERE e.transaction_date BETWEEN ? AND ?
        ORDER BY e.transaction_date ASC
    ");
    $stmt->bind_param("ss", $weekStart, $weekEnd);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $row) {
        $data['expenses'][]     = $row;
        $data['total_expenses'] += (float)$row['amount'];

        // Agrupa por categoria
        $cat = $row['category'];
        if (!isset($data['by_category'][$cat])) {
            $data['by_category'][$cat] = ['total' => 0, 'color' => $row['category_color'], 'count' => 0];
        }
        $data['by_category'][$cat]['total'] += (float)$row['amount'];
        $data['by_category'][$cat]['count']++;
    }

    // 3. Faturas vencidas (em aberto)
    $stmt = $conn->prepare("
        SELECT vendor as title, amount, invoice_date as date, status
        FROM invoices
        WHERE status IN ('vencido', 'pendente')
        AND invoice_date < CURDATE()
        ORDER BY invoice_date ASC
        LIMIT 10
    ");
    $stmt->execute();
    $data['overdue'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // 4. Próximos vencimentos (7 dias)
    $next7 = (new DateTime())->modify('+7 days')->format('Y-m-d');
    $today = (new DateTime())->format('Y-m-d');
    $stmt = $conn->prepare("
        SELECT vendor as title, amount, invoice_date as date, status
        FROM invoices
        WHERE invoice_date BETWEEN ? AND ?
        AND status NOT IN ('pago')
        ORDER BY invoice_date ASC
    ");
    $stmt->bind_param("ss", $today, $next7);
    $stmt->execute();
    $data['upcoming_7days'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // 5. Metas mensais (category_budgets)
    $stmt = $conn->prepare("
        SELECT cb.amount as budget, c.name as category, c.color,
               COALESCE(spent.total, 0) as spent
        FROM category_budgets cb
        JOIN categories c ON cb.category_id = c.id
        LEFT JOIN (
            SELECT category_id, SUM(amount) as total
            FROM expenses
            WHERE transaction_year = ? AND transaction_month = ?
            GROUP BY category_id
        ) spent ON spent.category_id = cb.category_id
        ORDER BY (COALESCE(spent.total, 0) / cb.amount) DESC
    ");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $data['budgets'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // 6. Total gasto no mês até hoje (faturas + despesas)
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) as total FROM invoices
        WHERE YEAR(invoice_date) = ? AND MONTH(invoice_date) = ? AND status = 'pago'
    ");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $inv_total = (float)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) as total FROM expenses
        WHERE transaction_year = ? AND transaction_month = ? AND status = 'pago'
    ");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $exp_total = (float)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $data['month_total_so_far'] = $inv_total + $exp_total;
    $data['total_week']         = $data['total_invoices'] + $data['total_expenses'];

    arsort($data['by_category']);

    return $data;
}

// ============================================================
//  MONTA O ASSUNTO DO E-MAIL
// ============================================================
function build_subject($data, $weekLabel) {
    $total = format_brl($data['total_week']);

    // Verifica se há metas estouradas
    $over_budget = [];
    foreach ($data['budgets'] as $b) {
        if ($b['budget'] > 0 && $b['spent'] > $b['budget']) {
            $pct = round((($b['spent'] - $b['budget']) / $b['budget']) * 100);
            $over_budget[] = $b['category'] . " (+{$pct}%)";
        }
    }

    $alert = count($data['overdue']) > 0 ? ' ⚠️' : '';

    if (!empty($over_budget)) {
        return "💸 Resumo Semanal | {$weekLabel} | Meta estourada: " . implode(', ', array_slice($over_budget, 0, 2)) . $alert;
    }

    return "📊 Resumo Semanal | {$weekLabel} | Gasto: {$total}{$alert}";
}

// ============================================================
//  MONTA O HTML DO E-MAIL
// ============================================================
function build_email_html($username, $weekLabel, $data, $month, $year) {

    $monthNames = ['','Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    $monthName  = $monthNames[$month];

    $total_week_fmt      = format_brl($data['total_week']);
    $month_total_fmt     = format_brl($data['month_total_so_far']);
    $total_invoices_fmt  = format_brl($data['total_invoices']);
    $total_expenses_fmt  = format_brl($data['total_expenses']);

    // Alertas de meta estourada
    $budget_alerts_html = '';
    $has_alert = false;
    foreach ($data['budgets'] as $b) {
        if ($b['budget'] > 0 && $b['spent'] > $b['budget']) {
            $has_alert = true;
            $pct  = round((($b['spent'] - $b['budget']) / $b['budget']) * 100);
            $over = format_brl($b['spent'] - $b['budget']);
            $budget_alerts_html .= "
            <tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;'>
                    <span style='display:inline-block;width:10px;height:10px;border-radius:50%;background:{$b['color']};margin-right:6px;'></span>
                    {$b['category']}
                </td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#fbbf24;'>{$pct}% acima</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f87171;'>+{$over}</td>
            </tr>";
        }
    }

    // Seção de alertas
    $alerts_section = '';
    if ($has_alert) {
        $alerts_section = "
        <div style='background:#7f1d1d;border:1px solid #ef4444;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#fca5a5;'>⚠️ Metas Estouradas este Mês</p>
            <table width='100%' style='border-collapse:collapse;font-size:13px;color:#f3f4f6;'>
                <thead><tr>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;font-weight:600;'>Categoria</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;font-weight:600;'>Excesso</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;font-weight:600;'>Valor</th>
                </tr></thead>
                <tbody>{$budget_alerts_html}</tbody>
            </table>
        </div>";
    }

    // Seção de vencidos
    $overdue_section = '';
    if (!empty($data['overdue'])) {
        $rows = '';
        foreach ($data['overdue'] as $o) {
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>{$o['title']}</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#ef4444;'>" . format_brl($o['amount']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#9ca3af;'>" . format_date_br($o['date']) . "</td>
            </tr>";
        }
        $overdue_section = "
        <div style='background:#1c1917;border:1px solid #f97316;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#fdba74;'>🔴 Faturas Vencidas em Aberto</p>
            <table width='100%' style='border-collapse:collapse;font-size:13px;'>
                <thead><tr>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Fatura</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Valor</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Vencimento</th>
                </tr></thead>
                <tbody>{$rows}</tbody>
            </table>
        </div>";
    }

    // Próximos vencimentos
    $upcoming_section = '';
    if (!empty($data['upcoming_7days'])) {
        $rows = '';
        foreach ($data['upcoming_7days'] as $u) {
            $status_color = $u['status'] === 'a-vencer' ? '#60a5fa' : '#fbbf24';
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>{$u['title']}</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#a78bfa;font-weight:600;'>" . format_brl($u['amount']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:{$status_color};'>" . format_date_br($u['date']) . "</td>
            </tr>";
        }
        $upcoming_section = "
        <div style='background:#1c1917;border:1px solid #6366f1;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#a5b4fc;'>📅 Vencem nos Próximos 7 Dias</p>
            <table width='100%' style='border-collapse:collapse;font-size:13px;'>
                <thead><tr>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Fatura</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Valor</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Vencimento</th>
                </tr></thead>
                <tbody>{$rows}</tbody>
            </table>
        </div>";
    }

    // Gastos por categoria na semana
    $categories_section = '';
    if (!empty($data['by_category'])) {
        $rows = '';
        foreach ($data['by_category'] as $cat => $info) {
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>
                    <span style='display:inline-block;width:10px;height:10px;border-radius:50%;background:{$info['color']};margin-right:8px;'></span>{$cat}
                </td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#34d399;font-weight:600;'>" . format_brl($info['total']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#9ca3af;'>{$info['count']} lançamento(s)</td>
            </tr>";
        }
        $categories_section = "
        <div style='background:#1c1917;border:1px solid #374151;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#e5e7eb;'>📂 Gastos por Categoria na Semana</p>
            <table width='100%' style='border-collapse:collapse;font-size:13px;'>
                <thead><tr>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Categoria</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Total</th>
                    <th style='text-align:left;padding:6px 12px;color:#9ca3af;'>Qtd</th>
                </tr></thead>
                <tbody>{$rows}</tbody>
            </table>
        </div>";
    }

    // Barra de progresso das metas do mês
    $budgets_section = '';
    if (!empty($data['budgets'])) {
        $rows = '';
        foreach ($data['budgets'] as $b) {
            $pct     = $b['budget'] > 0 ? min(100, round(($b['spent'] / $b['budget']) * 100)) : 0;
            $color   = $pct >= 100 ? '#ef4444' : ($pct >= 80 ? '#f59e0b' : '#4f46e5');
            $spent_f = format_brl($b['spent']);
            $budget_f= format_brl($b['budget']);
            $rows .= "
            <tr>
                <td style='padding:10px 12px;border-bottom:1px solid #374151;'>
                    <span style='display:inline-block;width:10px;height:10px;border-radius:50%;background:{$b['color']};margin-right:8px;'></span>
                    <span style='color:#f3f4f6;font-size:13px;'>{$b['category']}</span>
                    <div style='margin-top:6px;background:#374151;border-radius:999px;height:6px;'>
                        <div style='width:{$pct}%;background:{$color};height:6px;border-radius:999px;'></div>
                    </div>
                </td>
                <td style='padding:10px 12px;border-bottom:1px solid #374151;color:{$color};font-size:13px;font-weight:600;white-space:nowrap;'>
                    {$spent_f} / {$budget_f}
                </td>
                <td style='padding:10px 12px;border-bottom:1px solid #374151;color:#9ca3af;font-size:13px;white-space:nowrap;'>
                    {$pct}%
                </td>
            </tr>";
        }
        $budgets_section = "
        <div style='background:#1c1917;border:1px solid #374151;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#e5e7eb;'>🎯 Metas de {$monthName}</p>
            <table width='100%' style='border-collapse:collapse;'>
                <tbody>{$rows}</tbody>
            </table>
        </div>";
    }

    $portal_url = APP_URL;

    return "<!DOCTYPE html>
<html lang='pt-br'>
<head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1.0'><title>Resumo Semanal</title></head>
<body style='margin:0;padding:0;background:#111827;font-family:Inter,Arial,sans-serif;'>

<table width='100%' cellpadding='0' cellspacing='0' style='background:#111827;padding:32px 16px;'>
<tr><td align='center'>
<table width='600' cellpadding='0' cellspacing='0' style='max-width:600px;width:100%;'>

  <tr><td style='background:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:12px 12px 0 0;padding:28px 32px;text-align:center;'>
    <p style='margin:0;font-size:13px;color:#c4b5fd;letter-spacing:2px;text-transform:uppercase;'>Portal Financeiro</p>
    <h1 style='margin:8px 0 4px;font-size:26px;color:#fff;font-weight:700;'>📊 Resumo Semanal</h1>
    <p style='margin:0;font-size:14px;color:#ddd6fe;'>Semana de {$weekLabel}</p>
  </td></tr>

  <tr><td style='background:#1f2937;padding:24px 32px 0;'>
    <table width='100%' cellpadding='0' cellspacing='0'><tr>

      <td width='33%' style='padding:0 6px 0 0;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Gasto na Semana</p>
          <p style='margin:0;font-size:20px;font-weight:700;color:#a78bfa;'>{$total_week_fmt}</p>
        </div>
      </td>

      <td width='33%' style='padding:0 3px;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Faturas na Semana</p>
          <p style='margin:0;font-size:20px;font-weight:700;color:#f87171;'>{$total_invoices_fmt}</p>
        </div>
      </td>

      <td width='33%' style='padding:0 0 0 6px;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Despesas na Semana</p>
          <p style='margin:0;font-size:20px;font-weight:700;color:#34d399;'>{$total_expenses_fmt}</p>
        </div>
      </td>

    </tr></table>

    <div style='background:#111827;border:1px solid #4f46e5;border-radius:10px;padding:14px 20px;text-align:center;margin-top:12px;'>
      <p style='margin:0;font-size:12px;color:#818cf8;'>Total pago em {$monthName} até agora</p>
      <p style='margin:4px 0 0;font-size:22px;font-weight:700;color:#e0e7ff;'>{$month_total_fmt}</p>
    </div>
  </td></tr>

  <tr><td style='background:#1f2937;padding:24px 32px;'>

    {$alerts_section}
    {$overdue_section}
    {$upcoming_section}
    {$categories_section}
    {$budgets_section}

    <div style='text-align:center;margin-top:8px;'>
      <a href='{$portal_url}' style='display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 32px;border-radius:8px;'>
        Abrir Portal Financeiro →
      </a>
    </div>

  </td></tr>

  <tr><td style='background:#111827;border-radius:0 0 12px 12px;padding:20px 32px;text-align:center;border-top:1px solid #374151;'>
    <p style='margin:0;font-size:12px;color:#4b5563;'>Este e-mail é enviado automaticamente todo início de semana.<br>Portal Financeiro — Gerado em " . date('d/m/Y H:i') . "</p>
  </td></tr>

</table>
</td></tr>
</table>
</body>
</html>";
}

// ============================================================
//  ENVIO DE E-MAIL (PHPMailer ou mail() nativo)
// ============================================================
function send_email($to_email, $to_name, $subject, $html_body) {

    if ($GLOBALS['use_phpmailer']) {
        // --- PHPMailer (recomendado para SMTP/Gmail) ---
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
            $mail->addAddress($to_email, $to_name);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body    = $html_body;
            $mail->AltBody = "Abra este e-mail em um cliente que suporte HTML para ver o resumo.";

            return $mail->send();
        } catch (Exception $e) {
            echo "  Erro PHPMailer: {$e->getMessage()}\n";
            return false;
        }
    } else {
        // --- mail() nativo (funciona em hospedagem compartilhada) ---
        
        // CODIFICAÇÃO OBRIGATÓRIA PARA EVITAR O ERRO 'SMTPUTF8' COM EMOJIS/ACENTOS
        $encoded_subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encoded_from_name = '=?UTF-8?B?' . base64_encode(SMTP_FROM_NAME) . '?=';

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . $encoded_from_name . " <" . SMTP_USER . ">\r\n";
        $headers .= "Reply-To: " . SMTP_USER . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();

        return mail($to_email, $encoded_subject, $html_body, $headers);
    }
}

// ============================================================
//  HELPERS
// ============================================================
function format_brl($value) {
    return 'R$ ' . number_format((float)$value, 2, ',', '.');
}

function format_date_br($date_str) {
    if (!$date_str) return '-';
    $d = DateTime::createFromFormat('Y-m-d', $date_str);
    return $d ? $d->format('d/m/Y') : $date_str;
}
