<?php
require_once 'includes/auth.php'; // Segurança em primeiro lugar!

$search = $_GET['search'] ?? '';
$sql = "SELECT id, username, name, nivel, status, google_auth_secret FROM usuarios";
$params = [];
$types = '';

if (!empty($search)) {
    $sql .= " WHERE username LIKE ? OR name LIKE ?";
    $search_param = "%{$search}%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types = 'ss';
}
$sql .= " ORDER BY name ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$usuarios = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

require_once 'includes/header.php';
?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
            <i class="fa-solid fa-users-gear text-indigo-400"></i>
            Gestão de Usuários
        </h1>
        <p class="text-sm text-gray-400 mt-1">Controle de contas, permissões de acesso e status de autenticação 2FA.</p>
    </div>
    <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-indigo-500/15 text-indigo-400 border border-indigo-500/30">
        <?php echo count($usuarios); ?> <?php echo count($usuarios) === 1 ? 'usuário' : 'usuários'; ?>
    </span>
</div>

<?php if(isset($_SESSION['message'])): ?>
    <div class="bg-green-900/50 border border-green-700 text-green-300 px-4 py-3 rounded-lg relative mb-6" role="alert">
        <span><?php echo $_SESSION['message']; ?></span>
    </div>
    <?php unset($_SESSION['message']); ?>
<?php endif; ?>

<div class="flex flex-col md:flex-row justify-start items-center mb-6 gap-4">
    <a href="user_edit.php" class="w-full md:w-auto bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg flex items-center justify-center gap-2">
        <i class="fa-solid fa-plus"></i> Novo Usuário
    </a>
    <form method="GET" class="w-full md:w-1/3">
        <input type="text" name="search" placeholder="Pesquisar..." value="<?php echo htmlspecialchars($search); ?>" class="w-full px-4 py-2 bg-gray-800 border border-gray-700 rounded-lg text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
    </form>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach($usuarios as $user): ?>
    <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 flex flex-col">
        <div class="p-6">
            <div class="flex justify-between items-start">
                <div>
                    <h3 class="text-xl font-bold text-white"><?php echo htmlspecialchars($user['name']); ?></h3>
                    <p class="text-sm text-gray-400">@<?php echo htmlspecialchars($user['username']); ?></p>
                </div>
                <?php if($user['status'] == 'ativo'): ?>
                    <span class="px-3 py-1 text-xs font-semibold text-green-200 bg-green-900/50 border border-green-700 rounded-full">Ativo</span>
                <?php else: ?>
                    <span class="px-3 py-1 text-xs font-semibold text-red-200 bg-red-900/50 border border-red-700 rounded-full">Inativo</span>
                <?php endif; ?>
            </div>
            
            <div class="mt-4 pt-4 border-t border-gray-700 space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-gray-400">Nível:</span> <span class="font-semibold text-white"><?php echo ucfirst($user['nivel']); ?></span></div>
                <div class="flex justify-between"><span class="text-gray-400">2FA:</span> 
                    <span class="font-semibold <?php echo !empty($user['google_auth_secret']) ? 'text-green-400' : 'text-red-400'; ?>">
                        <?php echo !empty($user['google_auth_secret']) ? 'Ativo' : 'Inativo'; ?>
                    </span>
                </div>
            </div>
        </div>
        
        <div class="bg-gray-700/50 mt-auto p-4 flex justify-end items-center gap-3 rounded-b-lg">
             <a href="user_edit.php?id=<?php echo $user['id']; ?>" class="text-indigo-400 hover:text-indigo-300 font-semibold text-sm">Editar</a>
            <?php if (!empty($user['google_auth_secret'])): ?>
                <a href="user_action.php?action=disable_2fa&id=<?php echo $user['id']; ?>" class="text-yellow-400 hover:text-yellow-300 font-semibold text-sm" onclick="return confirm('Tem a certeza que quer desativar o 2FA para este usuário?');">Desativar 2FA</a>
            <?php endif; ?>
            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                <a href="user_action.php?action=delete_user&id=<?php echo $user['id']; ?>" class="text-red-500 hover:text-red-400 font-semibold text-sm" onclick="return confirm('EXCLUIR este usuário? A ação é irreversível.');">Excluir</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php require_once 'includes/footer.php'; ?>
