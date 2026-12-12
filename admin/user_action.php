<?php
require_once 'includes/auth.php'; // Segurança!

$action = $_REQUEST['action'] ?? null;
$id = $_REQUEST['id'] ?? null;

// Roteador de ações
switch($action) {
    case 'create_user':
        // Lógica para criar usuário
        $username = $_POST['username'];
        $name = $_POST['name'];
        $password = $_POST['password'];
        $nivel = $_POST['nivel'];
        $status = $_POST['status'];

        if (empty($username) || empty($password) || empty($name)) {
            $_SESSION['message'] = 'Erro: Campos obrigatórios em falta.';
            header('Location: index.php'); exit;
        }

        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $conn->prepare("INSERT INTO usuarios (username, name, password_hash, nivel, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('sssss', $username, $name, $password_hash, $nivel, $status);
        if ($stmt->execute()) {
            $_SESSION['message'] = 'Usuário criado com sucesso.';
        } else {
            $_SESSION['message'] = 'Erro ao criar usuário: ' . $stmt->error;
        }
        $stmt->close();
        break;

    case 'update_user':
        // Lógica para atualizar usuário
        $id = (int)$_POST['id'];
        $username = $_POST['username'];
        $name = $_POST['name'];
        $password = $_POST['password'];
        $nivel = $_POST['nivel'];
        $status = $_POST['status'];

        if ($id === (int)$_SESSION['user_id'] && $nivel !== 'administrador') {
             $_SESSION['message'] = 'Erro: Você não pode remover a sua própria permissão de administrador.';
             header('Location: index.php'); exit;
        }
        
        if (!empty($password)) {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE usuarios SET username = ?, name = ?, password_hash = ?, nivel = ?, status = ? WHERE id = ?");
            $stmt->bind_param('sssssi', $username, $name, $password_hash, $nivel, $status, $id);
        } else {
            $stmt = $conn->prepare("UPDATE usuarios SET username = ?, name = ?, nivel = ?, status = ? WHERE id = ?");
            $stmt->bind_param('ssssi', $username, $name, $nivel, $status, $id);
        }

        if ($stmt->execute()) {
            $_SESSION['message'] = 'Usuário atualizado com sucesso.';
        } else {
            $_SESSION['message'] = 'Erro ao atualizar usuário: ' . $stmt->error;
        }
        $stmt->close();
        break;
        
    case 'disable_2fa':
        // Lógica para desativar 2FA
        $id = (int)$_GET['id'];
        $stmt = $conn->prepare("UPDATE usuarios SET google_auth_secret = NULL WHERE id = ?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $_SESSION['message'] = '2FA desativado para o usuário.';
        } else {
            $_SESSION['message'] = 'Erro ao desativar 2FA.';
        }
        $stmt->close();
        break;

    case 'delete_user':
        // Lógica para excluir usuário
        $id = (int)$_GET['id'];
        if ($id === (int)$_SESSION['user_id']) {
            $_SESSION['message'] = 'Erro: Você não pode excluir a sua própria conta.';
            header('Location: index.php'); exit;
        }
        $stmt = $conn->prepare("DELETE FROM usuarios WHERE id = ?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $_SESSION['message'] = 'Usuário excluído com sucesso.';
        } else {
            $_SESSION['message'] = 'Erro ao excluir usuário.';
        }
        $stmt->close();
        break;
        
    default:
        $_SESSION['message'] = 'Ação inválida.';
}

// Redireciona de volta para a lista de usuárioes
header('Location: index.php');
exit;
?>