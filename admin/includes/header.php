<?php $currentAdminPage = basename($_SERVER['PHP_SELF']); ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administração · Financeiro Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/theme-pro.css?v=5">
    <script src="../js/theme-pro.js?v=5"></script>
</head>
<body class="bg-gray-900 text-gray-300 min-h-screen">
    <nav class="fp-topbar sticky top-0 z-30">
        <div class="container mx-auto px-4 sm:px-6 h-16 flex justify-between items-center gap-3">
            <div class="flex items-center gap-2 sm:gap-5 min-w-0">
                <a href="/index.php" class="inline-flex items-center gap-2 text-sm font-bold text-indigo-400 hover:text-indigo-300 transition-colors mr-1 sm:mr-2" title="Voltar ao Portal">
                    <span class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-600 to-purple-700 inline-flex items-center justify-center fp-keep-white">
                        <i class="fa-solid fa-arrow-left text-white text-xs"></i>
                    </span>
                    <span class="hidden sm:inline">Portal</span>
                </a>

                <div class="flex items-center gap-1 sm:gap-2">
                    <a href="index.php" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-colors <?php echo in_array($currentAdminPage, ['index.php', 'user_edit.php']) ? 'bg-indigo-600 text-white fp-keep-white' : 'text-gray-300 hover:text-white hover:bg-gray-700'; ?>">
                        <i class="fa-solid fa-users mr-1.5 text-xs"></i>Usuários
                    </a>
                    <a href="cards.php" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-colors <?php echo in_array($currentAdminPage, ['cards.php', 'card_edit.php']) ? 'bg-indigo-600 text-white fp-keep-white' : 'text-gray-300 hover:text-white hover:bg-gray-700'; ?>">
                        <i class="fa-solid fa-credit-card mr-1.5 text-xs"></i>Cartões
                    </a>
                    <a href="reminders.php" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-colors <?php echo in_array($currentAdminPage, ['reminders.php', 'reminder_edit.php']) ? 'bg-indigo-600 text-white fp-keep-white' : 'text-gray-300 hover:text-white hover:bg-gray-700'; ?>">
                        <i class="fa-solid fa-bell mr-1.5 text-xs"></i>Lembretes
                    </a>
                    <a href="update.php" class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-colors <?php echo $currentAdminPage === 'update.php' ? 'bg-indigo-600 text-white fp-keep-white' : 'text-gray-300 hover:text-white hover:bg-gray-700'; ?>">
                        <i class="fa-solid fa-cloud-arrow-down mr-1.5 text-xs"></i>Atualizar
                    </a>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <div class="fp-theme-switcher" role="group" aria-label="Selecionar tema">
                    <button type="button" class="fp-theme-btn" data-theme-choice="light" onclick="FinanceiroTheme.set('light')" title="Tema Branco">
                        <i class="fa-solid fa-sun text-xs"></i>
                        <span class="hidden md:inline">Branco</span>
                    </button>
                    <button type="button" class="fp-theme-btn" data-theme-choice="default" onclick="FinanceiroTheme.set('default')" title="Tema Azul">
                        <i class="fa-solid fa-circle-half-stroke text-xs"></i>
                        <span class="hidden md:inline">Azul</span>
                    </button>
                    <button type="button" class="fp-theme-btn" data-theme-choice="dark" onclick="FinanceiroTheme.set('dark')" title="Tema Dark">
                        <i class="fa-solid fa-moon text-xs"></i>
                        <span class="hidden md:inline">Dark</span>
                    </button>
                </div>

                <a href="../logout.php" class="bg-red-600 hover:bg-red-700 text-white text-xs sm:text-sm font-semibold h-[34px] px-3 rounded-lg inline-flex items-center gap-1.5 transition-colors fp-keep-white">
                    <i class="fa-solid fa-right-from-bracket text-xs"></i>
                    <span class="hidden sm:inline">Sair</span>
                </a>
            </div>
        </div>
    </nav>
    <div class="container mx-auto mt-8 px-4 sm:px-6 lg:px-8 pb-12">
