<?php
/**
 * ============================================================
 * ALERTA DIÁRIO FINANCEIRO — daily_report.php
 * * Como usar:
 * 1. Coloque este arquivo na pasta raiz do seu projeto.
 * 2. Configure o cron para rodar TODO DIA às 08h da manhã:
 * 0 8 * * * /usr/bin/php /caminho/do/projeto/daily_report.php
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
$composer_autoload = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($composer_autoload)) {
    $composer_autoload = __DIR__ . '/vendor/autoload.php';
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

run_daily_report($conn);

// ============================================================
//  FUNÇÃO PRINCIPAL
// ============================================================
function run_daily_report($conn) {
    $today   = date('Y-m-d');
    $in5Days = date('Y-m-d', strtotime('+5 days'));

    $users = $conn->query("SELECT id, username, email FROM usuarios WHERE email IS NOT NULL AND email != ''")->fetch_all(MYSQLI_ASSOC);

    if (empty($users)) {
        echo "[AVISO] Nenhum usuário com e-mail cadastrado.\n";
        return;
    }

    foreach ($users as $user) {
        echo "Verificando alertas para: {$user['username']} ({$user['email']})...\n";

        $data = collect_daily_data($conn, $today, $in5Days);

        // REGRA DE OURO: Só envia e-mail se tiver algo vencido, vencendo hoje ou em até 5 dias
        if (empty($data['overdue']) && empty($data['due_today']) && empty($data['upcoming'])) {
            echo "  Nenhuma fatura no radar de 5 dias. E-mail ignorado hoje para evitar spam.\n";
            continue;
        }

        $html    = build_daily_email_html($user['username'], $data, $today);
        $subject = build_daily_subject($data);

        $sent = send_email($user['email'], $user['username'], $subject, $html);

        echo $sent ? "  ✅ Alerta diário enviado!\n" : "  ❌ Falha no envio.\n";
    }
}

// ============================================================
//  COLETA DE DADOS DO DIA
// ============================================================
function collect_daily_data($conn, $today, $in5Days) {
    $data = [
        'overdue'        => [],
        'due_today'      => [],
        'upcoming'       => [],
        'total_overdue'  => 0,
        'total_today'    => 0,
        'total_upcoming' => 0,
    ];

    $stmt = $conn->prepare("
        SELECT vendor as title, amount, invoice_date as date, status
        FROM invoices
        WHERE status NOT IN ('pago')
        AND invoice_date <= ?
        ORDER BY invoice_date ASC
    ");
    $stmt->bind_param("s", $in5Days);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $row) {
        $amt = (float)$row['amount'];
        if ($row['date'] < $today) {
            $data['overdue'][] = $row;
            $data['total_overdue'] += $amt;
        } elseif ($row['date'] == $today) {
            $data['due_today'][] = $row;
            $data['total_today'] += $amt;
        } else {
            $data['upcoming'][] = $row;
            $data['total_upcoming'] += $amt;
        }
    }

    return $data;
}

// ============================================================
//  MONTA O ASSUNTO DO E-MAIL
// ============================================================
function build_daily_subject($data) {
    if (count($data['overdue']) > 0) {
        return "🔴 Lembrete Diário | Faturas Vencidas!";
    } elseif (count($data['due_today']) > 0) {
        return "⚠️ Lembrete Diário | Faturas Vencendo Hoje!";
    } else {
        return "📅 Lembrete Diário | Próximos Vencimentos (5 dias)";
    }
}

// ============================================================
//  MONTA O HTML DO E-MAIL
// ============================================================
function build_daily_email_html($username, $data, $today) {

    $total_overdue_fmt  = format_brl($data['total_overdue']);
    $total_today_fmt    = format_brl($data['total_today']);
    $total_upcoming_fmt = format_brl($data['total_upcoming']);
    $hoje_formatado     = date('d/m/Y', strtotime($today));

    // 1. SEÇÃO: VENCIDAS
    $overdue_section = '';
    if (!empty($data['overdue'])) {
        $rows = '';
        foreach ($data['overdue'] as $o) {
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>{$o['title']}</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#ef4444;font-weight:600;'>" . format_brl($o['amount']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#9ca3af;'>" . format_date_br($o['date']) . "</td>
            </tr>";
        }
        $overdue_section = "
        <div style='background:#450a0a;border:1px solid #ef4444;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#fca5a5;'>🔴 Faturas Vencidas</p>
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

    // 2. SEÇÃO: VENCEM HOJE
    $today_section = '';
    if (!empty($data['due_today'])) {
        $rows = '';
        foreach ($data['due_today'] as $t) {
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>{$t['title']}</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f59e0b;font-weight:600;'>" . format_brl($t['amount']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#9ca3af;'>Hoje</td>
            </tr>";
        }
        $today_section = "
        <div style='background:#451a03;border:1px solid #f59e0b;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#fcd34d;'>⚠️ Vencem Hoje</p>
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

    // 3. SEÇÃO: PRÓXIMOS 5 DIAS
    $upcoming_section = '';
    if (!empty($data['upcoming'])) {
        $rows = '';
        foreach ($data['upcoming'] as $u) {
            $rows .= "<tr>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#f3f4f6;'>{$u['title']}</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#a78bfa;font-weight:600;'>" . format_brl($u['amount']) . "</td>
                <td style='padding:8px 12px;border-bottom:1px solid #374151;color:#60a5fa;'>" . format_date_br($u['date']) . "</td>
            </tr>";
        }
        $upcoming_section = "
        <div style='background:#1c1917;border:1px solid #6366f1;border-radius:10px;padding:16px 20px;margin-bottom:24px;'>
            <p style='margin:0 0 12px 0;font-size:15px;font-weight:700;color:#a5b4fc;'>📅 Vencem em até 5 dias</p>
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

    $portal_url = APP_URL;

    return "<!DOCTYPE html>
<html lang='pt-br'>
<head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1.0'><title>Lembrete Diário</title></head>
<body style='margin:0;padding:0;background:#111827;font-family:Inter,Arial,sans-serif;'>

<table width='100%' cellpadding='0' cellspacing='0' style='background:#111827;padding:32px 16px;'>
<tr><td align='center'>
<table width='600' cellpadding='0' cellspacing='0' style='max-width:600px;width:100%;'>

  <tr><td style='background:linear-gradient(135deg,#c026d3,#4f46e5);border-radius:12px 12px 0 0;padding:28px 32px;text-align:center;'>
    <p style='margin:0;font-size:13px;color:#fbcfe8;letter-spacing:2px;text-transform:uppercase;'>Portal Financeiro</p>
    <h1 style='margin:8px 0 4px;font-size:26px;color:#fff;font-weight:700;'>🔔 Lembrete Diário</h1>
    <p style='margin:0;font-size:14px;color:#e2e8f0;'>Status de Hoje: {$hoje_formatado}</p>
  </td></tr>

  <tr><td style='background:#1f2937;padding:24px 32px 0;'>
    <table width='100%' cellpadding='0' cellspacing='0'><tr>

      <td width='33%' style='padding:0 6px 0 0;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Vencidas</p>
          <p style='margin:0;font-size:18px;font-weight:700;color:#f87171;'>{$total_overdue_fmt}</p>
        </div>
      </td>

      <td width='33%' style='padding:0 3px;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Vencem Hoje</p>
          <p style='margin:0;font-size:18px;font-weight:700;color:#fbbf24;'>{$total_today_fmt}</p>
        </div>
      </td>

      <td width='33%' style='padding:0 0 0 6px;'>
        <div style='background:#111827;border:1px solid #374151;border-radius:10px;padding:16px;text-align:center;'>
          <p style='margin:0 0 4px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;'>Em até 5 dias</p>
          <p style='margin:0;font-size:18px;font-weight:700;color:#818cf8;'>{$total_upcoming_fmt}</p>
        </div>
      </td>

    </tr></table>
  </td></tr>

  <tr><td style='background:#1f2937;padding:24px 32px;'>

    {$overdue_section}
    {$today_section}
    {$upcoming_section}

    <div style='text-align:center;margin-top:8px;'>
      <a href='{$portal_url}' style='display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 32px;border-radius:8px;'>
        Pagar Faturas Agora →
      </a>
    </div>

  </td></tr>

  <tr><td style='background:#111827;border-radius:0 0 12px 12px;padding:20px 32px;text-align:center;border-top:1px solid #374151;'>
    <p style='margin:0;font-size:12px;color:#4b5563;'>Este alerta é gerado diariamente para faturas próximas do vencimento.<br>Portal Financeiro — Gerado em " . date('d/m/Y H:i') . "</p>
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
            $mail->AltBody = "Abra este e-mail em um cliente que suporte HTML.";

            return $mail->send();
        } catch (Exception $e) {
            echo "  Erro PHPMailer: {$e->getMessage()}\n";
            return false;
        }
    } else {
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
