<?php
require_once 'includes/auth.php';

$rem = ['id' => '', 'name' => '', 'icon' => 'fa-solid fa-file-invoice-dollar', 'status' => 'ativo'];
$is_editing = false;

if (isset($_GET['id'])) {
    $is_editing = true;
    $stmt = $conn->prepare("SELECT * FROM default_reminders WHERE id = ?");
    $stmt->bind_param('i', $_GET['id']);
    $stmt->execute();
    $rem = $stmt->get_result()->fetch_assoc() ?: $rem;
}

require_once 'includes/header.php';
?>
<h1 class="text-2xl font-bold text-white mb-5"><?php echo $is_editing ? 'Editar Lembrete' : 'Novo Lembrete'; ?></h1>
<div class="bg-gray-800 border border-gray-700 shadow-md rounded-lg p-6 max-w-lg">
    <form action="reminder_action.php" method="POST">
        <input type="hidden" name="id" value="<?php echo $rem['id']; ?>">
        <input type="hidden" name="action" value="<?php echo $is_editing ? 'update_reminder' : 'create_reminder'; ?>">
        
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2">Nome da Conta (Ex: Netflix)</label>
            <input type="text" name="name" value="<?php echo htmlspecialchars($rem['name']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white" required>
        </div>
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2">Classes do Ícone (FontAwesome)</label>
            <input type="text" name="icon" value="<?php echo htmlspecialchars($rem['icon']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white" required>
            <p class="text-xs text-gray-500 mt-1">Ex: fa-brands fa-netflix, fa-solid fa-bolt</p>
        </div>
        <div class="mb-6">
            <label class="block text-gray-400 text-sm font-bold mb-2">Status (Visibilidade)</label>
            <select name="status" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white">
                <option value="ativo" <?php echo $rem['status'] == 'ativo' ? 'selected' : ''; ?>>Visível no Painel</option>
                <option value="inativo" <?php echo $rem['status'] == 'inativo' ? 'selected' : ''; ?>>Oculto</option>
            </select>
        </div>
        <div class="flex items-center justify-between">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded">Salvar</button>
            <a href="reminders.php" class="text-indigo-400 hover:text-indigo-300 text-sm font-bold">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once 'includes/footer.php'; ?>
