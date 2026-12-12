<?php
require_once 'includes/auth.php';

$user = ['id' => '', 'username' => '', 'name' => '', 'nivel' => 'operador', 'status' => 'ativo'];
$page_title = 'Criar Novo Usuário';
$is_editing = false;

if (isset($_GET['id'])) {
    $is_editing = true;
    $id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT id, username, name, nivel, status FROM usuarios WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    if (!$user) die("Usuário não encontrado.");
    $page_title = 'Editar Usuário';
}

require_once 'includes/header.php';
?>

<h1 class="text-2xl font-bold text-white mb-5"><?php echo $page_title; ?></h1>

<div class="bg-gray-800 border border-gray-700 shadow-md rounded-lg px-8 pt-6 pb-8 mb-4">
    <form action="user_action.php" method="POST">
        <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
        <input type="hidden" name="action" value="<?php echo $is_editing ? 'update_user' : 'create_user'; ?>">
        
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2" for="username">Usuário</label>
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white leading-tight focus:outline-none focus:ring-2 focus:ring-indigo-500" required>
        </div>
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2" for="name">Nome Completo</label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white leading-tight focus:outline-none focus:ring-2 focus:ring-indigo-500" required>
        </div>
        <div class="mb-6">
            <label class="block text-gray-400 text-sm font-bold mb-2" for="password">Senha</label>
            <input type="password" id="password" name="password" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white leading-tight focus:outline-none focus:ring-2 focus:ring-indigo-500" <?php if(!$is_editing) echo 'required'; ?>>
            <p class="text-gray-500 text-xs italic mt-2"><?php echo $is_editing ? 'Deixe em branco para não alterar a senha.' : 'Senha é obrigatória para novos usuários.'; ?></p>
        </div>
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2" for="nivel">Nível de Acesso</label>
            <select id="nivel" name="nivel" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <option value="operador" <?php echo ($user['nivel'] == 'operador') ? 'selected' : ''; ?>>Operador</option>
                <option value="tecnico" <?php echo ($user['nivel'] == 'tecnico') ? 'selected' : ''; ?>>Técnico</option>
                <option value="administrador" <?php echo ($user['nivel'] == 'administrador') ? 'selected' : ''; ?>>Administrador</option>
            </select>
        </div>
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2" for="status">Status</label>
            <select id="status" name="status" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <option value="ativo" <?php echo ($user['status'] == 'ativo') ? 'selected' : ''; ?>>Ativo</option>
                <option value="inativo" <?php echo ($user['status'] == 'inativo') ? 'selected' : ''; ?>>Inativo</option>
            </select>
        </div>
        
        <div class="flex items-center justify-between mt-8">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                Salvar
            </button>
            <a href="index.php" class="inline-block align-baseline font-bold text-sm text-indigo-400 hover:text-indigo-300">
                Cancelar
            </a>
        </div>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>