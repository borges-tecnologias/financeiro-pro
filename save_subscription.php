<?php
require_once __DIR__ . '/includes/install_guard.php';
// Desliga a exibição de erros na tela para não quebrar o JSON
ini_set('display_errors', 0);
header('Content-Type: application/json');

// Inicia um "sugador de sujeira" para capturar qualquer Warning do PHP
ob_start();

require_once __DIR__ . '/includes/db.php';

// Só inicia a sessão se ela já não estiver rodando (evita o aviso de 'session already started')
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_id = $_SESSION['user_id'] ?? null;

// Sem sessão, ninguém registra notificações em nome de outro usuário
if (!$user_id) {
    ob_end_clean();
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if ($data && isset($data['endpoint'])) {
    $endpoint = $data['endpoint'];
    $p256dh = $data['keys']['p256dh'];
    $auth = $data['keys']['auth'];

    $stmt = $conn->prepare("
        INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth) 
        VALUES (?, ?, ?, ?) 
        ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth)
    ");
    
    if (!$stmt) {
        $php_errors = ob_get_clean();
        echo json_encode(['success' => false, 'error' => 'Erro SQL: ' . $conn->error, 'php_log' => $php_errors]);
        exit;
    }

    $stmt->bind_param("isss", $user_id, $endpoint, $p256dh, $auth);
    
    if ($stmt->execute()) {
        ob_end_clean(); // Tudo certo, joga a sujeira fora
        echo json_encode(['success' => true]);
    } else {
        $php_errors = ob_get_clean();
        echo json_encode(['success' => false, 'error' => 'Erro ao salvar: ' . $stmt->error, 'php_log' => $php_errors]);
    }
    $stmt->close();
} else {
    ob_end_clean();
    echo json_encode(['success' => false, 'error' => 'Nenhum dado recebido do JavaScript.']);
}
?>
