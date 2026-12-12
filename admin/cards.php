<?php
require_once 'includes/auth.php';
$cards = $conn->query("SELECT * FROM credit_cards ORDER BY bank_name ASC")->fetch_all(MYSQLI_ASSOC);
require_once 'includes/header.php';
?>
<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
            <i class="fa-solid fa-credit-card text-pink-400"></i>
            Gestão de Cartões
        </h1>
        <p class="text-sm text-gray-400 mt-1">Cadastre e organize os cartões de crédito disponíveis no portal.</p>
    </div>
    <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-pink-500/15 text-pink-400 border border-pink-500/30">
        <?php echo count($cards); ?> <?php echo count($cards) === 1 ? 'cartão' : 'cartões'; ?>
    </span>
</div>
<?php if(isset($_SESSION['message'])): ?>
    <div class="bg-indigo-900/50 border border-indigo-700 text-indigo-300 px-4 py-3 rounded-lg mb-6">
        <span><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></span>
    </div>
<?php endif; ?>

<div class="mb-6">
    <a href="card_edit.php" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg inline-flex items-center gap-2">
        <i class="fa-solid fa-plus"></i> Novo Cartão
    </a>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
    <?php foreach($cards as $c): ?>
    <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6 flex flex-col">
        <div class="flex items-center gap-3 mb-4">
            <i class="fa-solid fa-credit-card text-2xl text-purple-400"></i>
            <div>
                <h3 class="text-lg font-bold text-white"><?php echo htmlspecialchars($c['bank_name']); ?></h3>
                <p class="text-sm text-gray-400"><?php echo htmlspecialchars($c['card_brand']); ?></p>
            </div>
        </div>
        <div class="mt-auto pt-4 border-t border-gray-700 flex justify-end gap-3">
             <a href="card_edit.php?id=<?php echo $c['id']; ?>" class="text-indigo-400 hover:text-indigo-300 font-semibold text-sm">Editar</a>
             <a href="card_action.php?action=delete_card&id=<?php echo $c['id']; ?>" class="text-red-500 hover:text-red-400 font-semibold text-sm" onclick="return confirm('Excluir este cartão? Se existirem faturas atreladas, a exclusão será bloqueada.');">Excluir</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php require_once 'includes/footer.php'; ?>
