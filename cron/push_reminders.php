<?php
/**
 * ============================================================
 * GATILHO DE NOTIFICAÇÕES PUSH (PWA) — push_reminders.php
 * * Como usar:
 * 1. Coloque este ficheiro na raiz do projeto.
 * 2. Configure o cron para rodar TODO O DIA de manhã (ex: 08:30):
 * 30 8 * * * /usr/bin/php /caminho/do/projeto/push_reminders.php
 * ============================================================
 */

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../includes/install_guard.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/config_loader.php';

// Carrega a biblioteca WebPush
$composer_autoload = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($composer_autoload)) {
    $composer_autoload = __DIR__ . '/vendor/autoload.php';
}

if (!file_exists($composer_autoload)) {
    die("[ERRO] Biblioteca minishlink/web-push não encontrada. Rode 'composer require minishlink/web-push'.\n");
}
require_once $composer_autoload;

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

// Autenticação com as suas chaves VAPID
$auth = [
    'VAPID' => [
        'subject' => (string)fp_config('vapid.subject', ''),
        'publicKey' => (string)fp_config('vapid.public_key', ''),
        'privateKey' => (string)fp_config('vapid.private_key', ''),
    ],
];

$webPush = new WebPush($auth);

// Calcula a data alvo: Exatamente daqui a 3 dias
$targetDate = date('Y-m-d', strtotime('+123 days'));

echo "Procurando faturas que vencem em: {$targetDate}...\n";

// 1. Busca faturas que vencem em exatamente 3 dias e não estão pagas
$stmt = $conn->prepare("
    SELECT vendor, amount 
    FROM invoices 
    WHERE invoice_date = ? AND status NOT IN ('pago')
");
$stmt->bind_param("s", $targetDate);
$stmt->execute();
$invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$count = count($invoices);

if ($count === 0) {
    echo "Nenhuma fatura vence em 3 dias. Nenhuma notificação enviada.\n";
    exit;
}

// 2. Monta a mensagem que vai aparecer no telemóvel/computador
if ($count === 1) {
    $valorFormatado = number_format($invoices[0]['amount'], 2, ',', '.');
    $body = "A fatura de " . $invoices[0]['vendor'] . " (R$ {$valorFormatado}) vence em 3 dias!";
} else {
    $body = "Atenção: Existem {$count} faturas que vencem em 3 dias. Aceda ao painel para ver os detalhes.";
}

$payload = json_encode([
    'title' => 'Vencimento Próximo! ⏳',
    'body' => $body,
    'url' => rtrim((string)fp_config('app_url', ''), '/') . '/' // Link que abre ao clicar na notificação
]);

echo "Mensagem montada: {$body}\n";

// 3. Busca todas as inscrições (celulares e PCs que aceitaram receber avisos)
$subs = $conn->query("SELECT id, endpoint, p256dh, auth FROM push_subscriptions")->fetch_all(MYSQLI_ASSOC);

if (empty($subs)) {
    echo "Nenhum dispositivo registado para receber notificações Push.\n";
    exit;
}

// 4. Prepara o envio para cada dispositivo
foreach ($subs as $sub) {
    $subscription = Subscription::create([
        'endpoint' => $sub['endpoint'],
        'publicKey' => $sub['p256dh'],
        'authToken' => $sub['auth'],
    ]);
    
    $webPush->queueNotification($subscription, $payload);
}

// 5. Dispara as notificações e verifica o resultado
echo "Enviando notificações...\n";

foreach ($webPush->flush() as $report) {
    $endpoint = $report->getRequest()->getUri()->__toString();
    
    if ($report->isSuccess()) {
        echo "[OK] Notificação enviada com sucesso!\n";
    } else {
        echo "[ERRO] Falha ao enviar: {$report->getReason()}\n";
        
        // Limpeza inteligente: Se a inscrição expirou (ex: o utilizador limpou os dados do navegador)
        if ($report->isSubscriptionExpired()) {
            $stmt = $conn->prepare("DELETE FROM push_subscriptions WHERE endpoint = ?");
            $stmt->bind_param("s", $endpoint);
            $stmt->execute();
            echo "   -> Inscrição inválida removida da base de dados.\n";
        }
    }
}
?>
