<?php
require_once 'includes/auth.php';
$card = ['id' => '', 'bank_name' => '', 'card_brand' => 'Mastercard'];
$is_editing = false;
if (isset($_GET['id'])) {
    $is_editing = true;
    $stmt = $conn->prepare("SELECT * FROM credit_cards WHERE id = ?");
    $stmt->bind_param('i', $_GET['id']);
    $stmt->execute();
    $card = $stmt->get_result()->fetch_assoc() ?: $card;
}
require_once 'includes/header.php';
?>
<h1 class="text-2xl font-bold text-white mb-5"><?php echo $is_editing ? 'Editar Cartão' : 'Novo Cartão'; ?></h1>
<div class="bg-gray-800 border border-gray-700 shadow-md rounded-lg p-6 max-w-lg">
    <form action="card_action.php" method="POST">
        <input type="hidden" name="id" value="<?php echo $card['id']; ?>">
        <input type="hidden" name="action" value="<?php echo $is_editing ? 'update_card' : 'create_card'; ?>">
        <div class="mb-4">
            <label class="block text-gray-400 text-sm font-bold mb-2">Nome do Banco (Ex: Nubank Família)</label>
            <input type="text" name="bank_name" value="<?php echo htmlspecialchars($card['bank_name']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white" required>
        </div>
        <div class="mb-6">
            <label class="block text-gray-400 text-sm font-bold mb-2">Bandeira (Ex: Mastercard, Visa)</label>
            <input type="text" name="card_brand" value="<?php echo htmlspecialchars($card['card_brand']); ?>" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded text-white" required>
        </div>
        <div class="flex items-center justify-between">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded">Salvar</button>
            <a href="cards.php" class="text-indigo-400 hover:text-indigo-300 text-sm font-bold">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once 'includes/footer.php'; ?>
