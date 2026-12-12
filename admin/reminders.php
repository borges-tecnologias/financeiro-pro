<?php
require_once 'includes/auth.php';

// Ordena primariamente pelo display_order e secundariamente pelo nome
$result = $conn->query("SELECT * FROM default_reminders ORDER BY display_order ASC, name ASC");
$reminders = $result->fetch_all(MYSQLI_ASSOC);

require_once 'includes/header.php';
?>

<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
            <i class="fa-solid fa-bell text-blue-400"></i>
            Gestão de Lembretes Padrões
        </h1>
        <p class="text-sm text-gray-400 mt-1">Configure e reordene os lembretes mensais exibidos no painel de Faturas.</p>
    </div>
    <span id="save-order-feedback" class="text-sm text-green-400 font-medium opacity-0 transition-opacity duration-300">
        <i class="fa-solid fa-check-circle mr-1"></i> Ordem salva com sucesso!
    </span>
</div>

<?php if(isset($_SESSION['message'])): ?>
    <div class="bg-indigo-900/50 border border-indigo-700 text-indigo-300 px-4 py-3 rounded-lg relative mb-6">
        <span><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></span>
    </div>
<?php endif; ?>

<div class="mb-6">
    <a href="reminder_edit.php" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg inline-flex items-center gap-2">
        <i class="fa-solid fa-plus"></i> Novo Lembrete
    </a>
    <span class="ml-4 text-xs text-gray-400 italic"><i class="fa-solid fa-info-circle mr-1"></i> Dica: Arraste os cards com o mouse para reordenar a posição.</span>
</div>

<!-- Adicionado ID "sortable-reminders" e classe "cursor-grab active:cursor-grabbing" -->
<div id="sortable-reminders" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
    <?php foreach($reminders as $rem): ?>
    <div data-id="<?php echo $rem['id']; ?>" class="reminder-card-item bg-gray-800 rounded-lg shadow-lg border <?php echo $rem['status'] == 'inativo' ? 'border-red-700/50 opacity-75' : 'border-gray-700'; ?> flex flex-col p-6 cursor-grab active:cursor-grabbing select-none transition-shadow hover:border-indigo-500/50">
        <div class="flex items-center gap-4 mb-4 pointer-events-none">
            <i class="<?php echo htmlspecialchars($rem['icon']); ?> text-3xl text-blue-400"></i>
            <div>
                <h3 class="text-xl font-bold text-white"><?php echo htmlspecialchars($rem['name']); ?></h3>
                <span class="text-xs <?php echo $rem['status'] == 'ativo' ? 'text-green-400' : 'text-red-400'; ?> uppercase tracking-wider font-bold"><?php echo $rem['status']; ?></span>
            </div>
        </div>
        <div class="mt-auto pt-4 border-t border-gray-700 flex justify-end gap-3">
             <a href="reminder_edit.php?id=<?php echo $rem['id']; ?>" class="text-indigo-400 hover:text-indigo-300 font-semibold text-sm">Editar</a>
             <a href="reminder_action.php?action=delete_reminder&id=<?php echo $rem['id']; ?>" class="text-red-500 hover:text-red-400 font-semibold text-sm" onclick="return confirm('Tem certeza? Se houver histórico, o lembrete será apenas ocultado.');">Excluir</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Importando o SortableJS via CDN -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const el = document.getElementById('sortable-reminders');
        const feedback = document.getElementById('save-order-feedback');

        Sortable.create(el, {
            animation: 150,
            ghostClass: 'bg-indigo-900/20', // Efeito visual transparente ao arrastar
            onEnd: async function () {
                // Pega a nova ordem dos IDs mapeados no DOM
                const itemIds = Array.from(el.querySelectorAll('.reminder-card-item')).map(item => item.dataset.id);

                // Envia via fetch para o backend atualizar o banco de dados
                try {
                    const formData = new FormData();
                    formData.append('action', 'update_order');
                    formData.append('order', JSON.stringify(itemIds));

                    const response = await fetch('reminder_action.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();

                    if (result.success) {
                        feedback.classList.remove('opacity-0');
                        setTimeout(() => {
                            feedback.classList.add('opacity-0');
                        }, 2000);
                    }
                } catch (err) {
                    console.error('Erro ao salvar ordem:', err);
                }
            }
        });
    });
</script>

<?php require_once 'includes/footer.php'; ?>
