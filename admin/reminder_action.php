<?php
require_once 'includes/auth.php';

$action = $_REQUEST['action'] ?? null;
switch($action) {
    case 'create_reminder':
        $stmt = $conn->prepare("INSERT INTO default_reminders (name, icon, status) VALUES (?, ?, ?)");
        $stmt->bind_param('sss', $_POST['name'], $_POST['icon'], $_POST['status']);
        if ($stmt->execute()) $_SESSION['message'] = 'Lembrete criado com sucesso!';
        break;

    case 'update_reminder':
        // Se mudar o nome, temos que atualizar o histórico no banco de dados para não perder os pagamentos antigos
        $id = (int)$_POST['id'];
        $name = $_POST['name'];
        $old_name_q = $conn->query("SELECT name FROM default_reminders WHERE id = $id");
        $old_name = $old_name_q->fetch_assoc()['name'];
        
        $stmt = $conn->prepare("UPDATE default_reminders SET name = ?, icon = ?, status = ? WHERE id = ?");
        $stmt->bind_param('sssi', $name, $_POST['icon'], $_POST['status'], $id);
        if ($stmt->execute()) {
            if ($old_name !== $name) {
                $upd = $conn->prepare("UPDATE reminders_status SET reminder_name = ? WHERE reminder_name = ?");
                $upd->bind_param('ss', $name, $old_name);
                $upd->execute();
            }
            $_SESSION['message'] = 'Lembrete atualizado!';
        }
        break;

    case 'delete_reminder':
        $id = (int)$_GET['id'];
        $name = $conn->query("SELECT name FROM default_reminders WHERE id = $id")->fetch_assoc()['name'];
        
        // A TRAVA DE SEGURANÇA: Tem histórico de uso?
        $check = $conn->prepare("SELECT reminder_name FROM reminders_status WHERE reminder_name = ? LIMIT 1");
        $check->bind_param('s', $name);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            // Apenas inativa!
            $conn->query("UPDATE default_reminders SET status = 'inativo' WHERE id = $id");
            $_SESSION['message'] = '⚠️ O Lembrete possui histórico de pagamentos. Ele foi apenas OCULTADO (Inativo) com sucesso.';
        } else {
            // Pode deletar tranquilamente
            $conn->query("DELETE FROM default_reminders WHERE id = $id");
            $_SESSION['message'] = 'Lembrete excluído permanentemente.';
        }
        break;
        
        case 'update_order':
        $data = json_decode($_POST['order'] ?? '[]', true);
        if (!empty($data)) {
            $stmt = $conn->prepare("UPDATE default_reminders SET display_order = ? WHERE id = ?");
            foreach ($data as $index => $id) {
                $orderIndex = (int)$index;
                $reminderId = (int)$id;
                $stmt->bind_param('ii', $orderIndex, $reminderId);
                $stmt->execute();
            }
            $stmt->close();
            echo json_encode(['success' => true]);
            exit;
        }
        echo json_encode(['success' => false]);
        exit;
        break;
        
}
header('Location: reminders.php');
exit;
