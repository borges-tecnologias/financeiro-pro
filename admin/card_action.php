<?php
require_once 'includes/auth.php';

$action = $_REQUEST['action'] ?? null;
switch($action) {
    case 'create_card':
        $stmt = $conn->prepare("INSERT INTO credit_cards (bank_name, card_brand) VALUES (?, ?)");
        $stmt->bind_param('ss', $_POST['bank_name'], $_POST['card_brand']);
        if ($stmt->execute()) $_SESSION['message'] = 'Cartão criado com sucesso!';
        break;

    case 'update_card':
        $stmt = $conn->prepare("UPDATE credit_cards SET bank_name = ?, card_brand = ? WHERE id = ?");
        $stmt->bind_param('ssi', $_POST['bank_name'], $_POST['card_brand'], $_POST['id']);
        if ($stmt->execute()) $_SESSION['message'] = 'Cartão atualizado com sucesso!';
        break;

    case 'delete_card':
        $id = (int)$_GET['id'];
        // A TRAVA DE SEGURANÇA MÁXIMA PARA CARTÕES
        $check = $conn->query("SELECT id FROM card_transactions WHERE card_id = $id LIMIT 1");
        if ($check->num_rows > 0) {
            $_SESSION['message'] = '⚠️ ERRO: Este cartão não pode ser excluído pois possui lançamentos/faturas vinculadas a ele.';
        } else {
            $conn->query("DELETE FROM credit_cards WHERE id = $id");
            $_SESSION['message'] = 'Cartão excluído permanentemente.';
        }
        break;
}
header('Location: cards.php');
exit;
