<?php
require_once __DIR__ . '/includes/install_guard.php';
date_default_timezone_set('America/Sao_Paulo');
// Produção: erros vão para log protegido, nunca para a tela
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
require_once __DIR__ . '/includes/security.php';
ini_set('error_log', fp_log_path('php_errors'));
fp_send_security_headers();
// 1. INICIA A SESSÃO SE AINDA NÃO ESTIVER ATIVA (CORREÇÃO ADICIONADA)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/database.php';
require_once 'includes/api.php'; 

if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me'])) {
    attempt_cookie_login($conn);
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Se a sessão existe, o script continua e carrega os dados do usuário para a página
$stmt = $conn->prepare("SELECT id, username, google_auth_secret FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$usuario = $result->fetch_assoc();
$stmt->close();

// Se o ID da sessão for inválido por algum motivo, desloga
if (!$usuario) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit();
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financeiro Pro - Portal Financeiro Inteligente</title>
    <script>
    // Sessão expirada: qualquer resposta 401 da API leva de volta ao login (uma única vez)
    (function () {
        const nativeFetch = window.fetch.bind(window);
        let redirecting = false;
        window.fetch = async function (input, init) {
            const res = await nativeFetch(input, init);
            const url = typeof input === 'string' ? input : (input && input.url) || '';
            if (res.status === 401 && url.indexOf('api.php') !== -1 && !redirecting) {
                redirecting = true;
                window.location.href = 'login.php?expired=1';
            }
            return res;
        };
    })();
    </script>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="manifest" href="/manifest.json">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.2/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
    <style>
        /* Variáveis de Tema */
        :root {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-tertiary: #334155;
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --accent-primary: #6366f1;
            --accent-secondary: #8b5cf6;
        }

        /* Modo Light */
        html:not(.dark) {
            --bg-primary: #f1f5f9;
            --bg-secondary: #ffffff;
            --bg-tertiary: #e2e8f0;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --accent-primary: #4f46e5;
            --accent-secondary: #7c3aed;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-primary);
            color: var(--text-primary);
            transition: all 0.3s ease;
        }

        /* Animações */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes pulse-glow {
            0%, 100% { box-shadow: 0 0 5px rgba(99, 102, 241, 0.5); }
            50% { box-shadow: 0 0 20px rgba(99, 102, 241, 0.8); }
        }

        @keyframes shimmer {
            0% { background-position: -1000px 0; }
            100% { background-position: 1000px 0; }
        }

        @keyframes slide-up {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slide-in-right {
            from {
                opacity: 0;
                transform: translateX(20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes scale-in {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        /* Classes de Animação */
        .animate-slide-up {
            animation: slide-up 0.5s ease-out forwards;
        }

        .animate-slide-in-right {
            animation: slide-in-right 0.5s ease-out forwards;
        }

        .animate-scale-in {
            animation: scale-in 0.3s ease-out forwards;
        }

        .animate-delay-1 { animation-delay: 0.1s; }
        .animate-delay-2 { animation-delay: 0.2s; }
        .animate-delay-3 { animation-delay: 0.3s; }
        .animate-delay-4 { animation-delay: 0.4s; }

        .animate-fade-in {
            animation: fadeIn 0.5s ease-out forwards;
        }

        .animate-slide-in {
            animation: slideIn 0.3s ease-out forwards;
        }

        .animate-pulse-glow {
            animation: pulse-glow 2s infinite;
        }

        .animate-shimmer {
            background: linear-gradient(1000px 1000px, var(--bg-secondary), var(--bg-tertiary), var(--bg-secondary));
            background-size: 1000px 1000px;
            animation: shimmer 3s infinite;
        }

        /* Efeitos de Hover */
        .hover-lift {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .hover-lift:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
        }

        /* Glassmorphism */
        .glass-effect {
            background: rgba(30, 41, 59, 0.8);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        html:not(.dark) .glass-effect {
            background: rgba(255, 255, 255, 0.9);
            border: 1px solid rgba(0, 0, 0, 0.1);
        }

        /* Loading Spinner */
        .loader {
            border: 3px solid var(--bg-tertiary);
            border-top: 3px solid var(--accent-primary);
            border-radius: 50%;
            width: 24px;
            height: 24px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Progress Bar Animation */
        .progress-animated {
            transition: width 1s ease-in-out;
        }

        /* Gradient Text */
        .gradient-text {
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Card Hover Effects */
        .card-hover {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }

        html:not(.dark) .card-hover:hover {
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        /* Button Styles */
        .btn-primary {
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(99, 102, 241, 0.3);
        }
        .sidebar-icon { width: 24px; height: 24px; }
        .drag-area { border: 2px dashed #4A5568; transition: border-color 0.3s, background-color 0.3s; }
        .drag-area.active { border-color: #4F46E5; background-color: rgba(79, 70, 229, 0.05); }
        .progress-bar-container { background-color: #374151; border-radius: 9999px; overflow: hidden; height: 8px; }
        .progress-bar { background-color: #4F46E5; transition: width 0.5s ease-in-out; }
        .status-select { 
            border: 1px solid #4B5563; 
            color: #D1D5DB; 
            -webkit-appearance: none; 
            -moz-appearance: none; 
            appearance: none; 
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2' stroke='%239CA3AF' class='w-6 h-6'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19.5 8.25l-7.5 7.5-7.5-7.5' /%3E%3C/svg%3E"); 
            background-repeat: no-repeat; 
            background-position: right 0.5rem center; 
            background-size: 1.25em; 
            padding: 4px 2rem 4px 10px; /* Ajusta padding para caber o ícone */
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        min-width: 110px; 
            text-align: center;
            text-align-last: center; 
        }
        /* Força a linha divisória em todas as linhas da tabela, exceto a última */
#invoice-table-body tr:not(:last-child) {
    border-bottom: 1px solid rgba(55, 65, 81, 0.5); /* Cor equivalente ao border-gray-750/50 */
}
        /* Estilos dinâmicos para o SELECT (opções dentro) */
        .status-select-pago, .status-select-recebido, .status-select-ativo { background-color: #15803d; color: #dcfce7; }
        .status-select-pendente, .status-select-a-receber { background-color: #a16207; color: #fef9c3; }
        .status-select-vencido, .status-select-nao-pago, .status-select-atrasado { background-color: #b91c1c; color: #fee2e2; }
        .status-select-a-vencer { background-color: #1d4ed8; color: #dbeafe; }

        /* Remove o fundo para a aparência de badge */
        .select-wrapper { display: inline-block; position: relative; } 
        .select-wrapper .status-select { 
            background-image: none; /* Remove seta */
            padding-left: 8px; /* Equilibra o padding na esquerda */
            padding-right: 8px; /* Remove padding extra da seta na direita */
            border: none;
            cursor: pointer;
        }
        
        .editable-field span, .editable-field input { cursor: pointer; display: inline-block; width: 100%; padding: 4px 8px; border-radius: 4px; transition: background-color 0.2s; }
        .editable-field span:hover { background-color: #374151; }
        .editable-field input, .editable-field-account input, .editable-field-card input, .editable-field-revenue input, .editable-field-expense input, .editable-field-loan input { 
            background-color: #4B5563; 
            border: 1px solid #6B7280; 
            outline: none; 
            width: 100%;
            padding: 4px 8px;
            border-radius: 4px;
        }
        .editable-field input:focus, .editable-field-account input:focus, .editable-field-card input:focus, .editable-field-revenue input:focus, .editable-field-expense input:focus, .editable-field-loan input:focus { border-color: #4F46E5; }
        .editable-placeholder { color: #9CA3AF; font-style: italic; }
        
        .sort-icon { color: #9CA3AF; margin-left: 8px; font-size: 0.9em; }

        /* Estilos para o menu responsivo */
        #mobile-menu-overlay, #sidebar { transition: all 0.3s ease-in-out; }
        
        .month-button {
            transition: all 0.2s ease-in-out;
            border-radius: 6px; padding: 6px 12px; color: white; border: 1px solid transparent; 
        }
        .month-button:hover { filter: brightness(1.2); }
        .month-button.active {
            border-color: rgba(255, 255, 255, 0.8); 
            box-shadow: 0 0 10px rgba(255, 255, 255, 0.4); 
            transform: scale(1.05);
            filter: brightness(1.1); 
        }

        /* Cores de fundo para cada mês */
        .month-color-1 { background-color: #0284c7; } /* Janeiro */
        .month-color-2 { background-color: #4f46e5; } /* Fevereiro */
        .month-color-3 { background-color: #16a34a; } /* Março */
        .month-color-4 { background-color: #c026d3; } /* Abril */
        .month-color-5 { background-color: #db2777; } /* Maio */
        .month-color-6 { background-color: #ea580c; } /* Junho */
        .month-color-7 { background-color: #d97706; } /* Julho */
        .month-color-8 { background-color: #65a30d; } /* Agosto */
        .month-color-9 { background-color: #0d9488; } /* Setembro */
        .month-color-10 { background-color: #6d28d9; } /* Outubro */
        .month-color-11 { background-color: #1d4ed8; } /* Novembro */
        .month-color-12 { background-color: #be185d; } /* Dezembro */

        /* Estilos para Reminders */
        .reminder-card { transition: all 0.2s ease-in-out; border: 1px solid transparent; }
        .reminder-card.added { background-color: #ca8a04; border-color: #facc15; transform: scale(1.05); }
        .reminder-card.added i, .reminder-card.added span { color: #fefce8; }
        .reminder-card.added:hover { filter: brightness(1.2); }
        .reminder-card.paid { background-color: #15803d; border-color: #16a34a; transform: scale(1.05); box-shadow: 0 0 15px rgba(22, 163, 74, 0.5); }
        .reminder-card.paid i { color: #f0fdf4; } .reminder-card.paid span { color: #dcfce7; }
        .reminder-card.paid:hover { filter: brightness(1.2); }
        
        /* Estilos para a tela de Debug */
        tr.comparison-match { background-color: rgba(22, 163, 74, 0.4); }
        tr.comparison-match td { color: white; }
        tr.comparison-mismatch { background-color: rgba(220, 38, 38, 0.4); }
        tr.comparison-mismatch td { color: white; }
        tr.comparison-missing { background-color: rgba(234, 179, 8, 0.3); }
        tr.comparison-missing td { color: #f87171; }
        .comparison-separator { background-color: #4b5563; width: 4px; }

        /* ======================= NOVOS ESTILOS DE TABELA E GERAIS ======================= */
        .status-badge {
            padding: 4px 10px;
            border-radius: 9999px;
            font-weight: 500;
            font-size: 0.75rem;
            display: inline-block;
            text-align: center;
            min-width: 90px;
        }
        .status-pago, .status-recebido, .status-ativo { background-color: rgba(34, 197, 94, 0.2); color: #4ade80; }
        .status-pendente, .status-a-receber { background-color: rgba(234, 179, 8, 0.2); color: #facc15; }
        .status-vencido, .status-nao-pago, .status-atrasado { background-color: rgba(239, 68, 68, 0.2); color: #f87171; }
        .status-a-vencer { background-color: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        
        .debtor-tag { padding: 3px 8px; border-radius: 6px; font-weight: 500; font-size: 0.75rem; text-align: center; cursor: pointer; }
        .debtor-israel { background-color: #15803d; color: #dcfce7; }
        .debtor-denise { background-color: #be185d; color: #ffe4e6; }
        .debtor-familia { background-color: #1d4ed8; color: #dbeafe; }
        .debtor-ignorar { background-color: #4b5563; color: #9ca3af; font-style: italic;}


        @media (min-width: 768px) {
            .desktop-table-fixed {
                table-layout: fixed;
            }
        }

        @media (max-width: 767px) {
            .responsive-table, .responsive-table tbody, .responsive-table tfoot { display: block; width: 100%; }
            .responsive-table thead { display: none; }
            .responsive-table tfoot tr, .responsive-table tbody tr {
                display: flex; flex-direction: column; width: 100%; box-sizing: border-box;
                padding: 1rem; background-color: #1f2937; border: 1px solid #374151;
                border-radius: 0.75rem; margin-bottom: 1rem;
                box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            }
            .responsive-table tfoot tr { background-color: transparent; border: none; box-shadow: none; padding: 0.75rem 0; }
            .responsive-table td {
                display: flex; justify-content: space-between; align-items: center; padding: 0.75rem 0;
                border-bottom: 1px solid #374151;
            }
            .responsive-table td:last-child { border-bottom: none; }
            .responsive-table td::before { content: attr(data-label); font-weight: 600; color: #9CA3AF; margin-right: 1rem; flex-shrink: 0; }
            .responsive-table .main-info { font-weight: 600; color: #F9FAFB; text-align: right; }
            .responsive-table .actions-cell { padding-top: 0.75rem; }
            .responsive-table .actions-cell::before { display: none; }
            .responsive-table .actions-cell > div { width: 100%; justify-content: flex-end; }
            .responsive-table tfoot td::before { display: none; }
            .responsive-table tfoot td { justify-content: flex-end; border-bottom: none; padding: 0.25rem 0; }
            .responsive-table tfoot .total-label { flex-grow: 1; text-align: left; }
        }
/* ========================================================================== */
        /* SCROLLBAR CUSTOMIZADA (FINA, ESCURA E VISÍVEL APENAS NO HOVER)             */
        /* ========================================================================== */
        
        /* Chrome, Edge e Safari */
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px; /* Bem mais fina */
        }
        
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent; /* Fundo invisível */
        }
        
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background-color: transparent; /* Invisível por padrão */
            border-radius: 10px; /* Bordas arredondadas */
        }
        
        /* Quando passa o mouse no container, a barra aparece */
        .custom-scrollbar:hover::-webkit-scrollbar-thumb {
            background-color: #4B5563; /* Cor Tailwind gray-600 */
        }
        
        /* Quando passa o mouse DIRETAMENTE em cima da barra, ela escurece um pouco mais */
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background-color: #374151; /* Cor Tailwind gray-700 */
        }

        /* Firefox (Fallback) */
        .custom-scrollbar {
            scrollbar-width: thin;
            scrollbar-color: transparent transparent;
            transition: scrollbar-color 0.3s;
        }
        
        .custom-scrollbar:hover {
            scrollbar-color: #4B5563 transparent;
        }
        .menu-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 14px;
    border-radius: 10px;
    color: #9CA3AF;
    transition: all 0.2s ease;
    cursor: pointer;
    animation: fadeIn 0.3s ease-out;
}

.menu-item:hover {
    background: rgba(79, 70, 229, 0.15);
    color: white;
    transform: translateX(4px);
}

.menu-item.active {
    background: linear-gradient(90deg, rgba(79,70,229,0.3), transparent);
    color: white;
    border-left: 3px solid #6366F1;
    box-shadow: 0 0 10px rgba(99, 102, 241, 0.2);
}
@media (max-width: 768px) {
    /* Esconde o cabeçalho real da tabela */
    .responsive-table thead {
        display: none;
    }

    /* Transforma cada linha em um "card" com espaçamento */
    .responsive-table tr {
        display: block;
        margin-bottom: 1.5rem;
        background: #1f2937; /* bg-gray-800 */
        border: 1px solid #374151; /* border-gray-700 */
        border-radius: 0.75rem;
        padding: 0.5rem;
    }

    /* Faz cada célula ocupar a linha toda e alinhar o conteúdo */
    .responsive-table td {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.75rem 1rem !important;
        border-bottom: 1px solid #374151;
        text-align: right !important;
        width: 100% !important;
    }

    /* Remove a borda da última célula do card */
    .responsive-table td:last-child {
        border-bottom: none;
        justify-content: center; /* Centraliza botões de ação */
    }

    /* Insere o nome da coluna antes do valor (usando o data-label) */
    .responsive-table td::before {
        content: attr(data-label);
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.7rem;
        color: #9ca3af; /* text-gray-400 */
        text-align: left;
    }
}
    </style>

    <!-- Design System Multi-Tema (Branco / Azul / Dark), Exportação Executiva e Melhorias Profissionais -->
    <link rel="stylesheet" href="css/theme-pro.css?v=9">
    <script src="js/theme-pro.js?v=9"></script>
    <script src="js/export-charts.js?v=10" defer></script>
    <script src="js/export-pro.js?v=10" defer></script>
    <script src="js/module-exports.js?v=10" defer></script>
    <script src="js/pro-enhancements.js?v=9" defer></script>
</head>
<body class="bg-gray-900 text-gray-200 flex min-h-screen transition-colors duration-300">

    <div id="mobile-menu-overlay" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-30 hidden md:hidden transition-opacity"></div>

    <aside id="sidebar" class="bg-gray-800 text-white w-64 h-screen overflow-y-auto overscroll-contain pb-24 md:pb-0 flex flex-col flex-shrink-0 transition-all duration-300 fixed md:sticky md:top-0 z-40 transform -translate-x-full md:translate-x-0 custom-scrollbar">
        <!-- TOPO -->
<div class="fp-sidebar-header flex items-center justify-between px-5 py-4 border-b border-gray-700">
    <div class="flex items-center gap-3 min-w-0">
        <!-- Logo Profissional com Gradiente -->
        <div class="relative group flex-shrink-0">
            <div class="absolute inset-0 bg-gradient-to-r from-indigo-500 to-purple-600 rounded-xl blur opacity-40 group-hover:opacity-60 transition-opacity"></div>
            <div class="relative bg-gradient-to-br from-indigo-600 to-purple-700 p-2 rounded-xl shadow-lg fp-keep-white">
                <i class="fa-solid fa-chart-line text-white text-lg"></i>
            </div>
        </div>
        <div class="fp-brand-text truncate">
            <h1 class="text-base font-bold tracking-wide text-white leading-tight">Financeiro Pro</h1>
            <p class="text-[11px] text-gray-400">Gestão Inteligente</p>
        </div>
    </div>

    <button id="sidebar-collapse-btn" onclick="FinanceiroTheme.toggleSidebar()" class="hidden md:inline-flex items-center justify-center w-7 h-7 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-all flex-shrink-0" title="Recolher/Expandir menu (Alt+S)">
        <i class="fa-solid fa-angles-left text-xs transition-transform duration-300"></i>
    </button>

    <button id="close-menu-btn" class="md:hidden text-gray-400 hover:text-white text-2xl transition-colors">
        <i class="fa-solid fa-times"></i>
    </button>
</div>

<!-- MENU -->
<nav class="flex flex-col gap-1 p-3 text-sm">

    <div class="fp-nav-group-label">Principal</div>
    <a data-view="upload" class="menu-item group" title="Portal de Upload">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-upload w-5 text-center text-gray-400 group-hover:text-indigo-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Upload</span>
        </div>
    </a>

    <div class="fp-nav-group-label">Gestão Financeira</div>
    <a data-view="invoices" class="menu-item group" title="Faturas">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-file-invoice w-5 text-center text-gray-400 group-hover:text-indigo-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Faturas</span>
        </div>
    </a>

    <a data-view="account" class="menu-item group" title="Conta Corrente">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-wallet w-5 text-center text-gray-400 group-hover:text-indigo-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Conta</span>
        </div>
    </a>

    <a data-view="revenues" class="menu-item group" title="Receitas">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-arrow-trend-up w-5 text-center text-gray-400 group-hover:text-green-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Receitas</span>
        </div>
    </a>

    <a data-view="expenses" class="menu-item group" title="Despesas">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-arrow-trend-down w-5 text-center text-gray-400 group-hover:text-orange-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Despesas</span>
        </div>
    </a>

    <a data-view="loans" class="menu-item group" title="Empréstimos">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-handshake w-5 text-center text-gray-400 group-hover:text-cyan-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Empréstimos</span>
        </div>
    </a>

    <a data-view="cards" class="menu-item group" title="Cartões de Crédito">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-credit-card w-5 text-center text-gray-400 group-hover:text-pink-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Cartões</span>
        </div>
    </a>

    <div class="fp-nav-group-label">Inteligência</div>
    <a data-view="analytics" class="menu-item group" title="Análise Financeira">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-chart-pie w-5 text-center text-gray-400 group-hover:text-purple-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Análise</span>
        </div>
    </a>

    <!-- ITENS AVANÇADOS -->
    <a data-view="previsao" class="menu-item group" title="Previsão Inteligente IA">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-wand-magic-sparkles w-5 text-center text-gray-400 group-hover:text-yellow-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Previsão</span>
        </div>
    </a>

    <a data-view="simulacao" class="menu-item group" title="Simulação de Fatura">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-calculator w-5 text-center text-gray-400 group-hover:text-teal-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Simulação</span>
        </div>
    </a>

    <div class="fp-nav-group-label">Sistema</div>
    <a data-view="attachments" class="menu-item group" title="Central de Anexos">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-folder-open w-5 text-center text-gray-400 group-hover:text-blue-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Anexos</span>
        </div>
    </a>

    <a data-view="debug" class="menu-item group" title="Comparar Faturas">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-code-compare w-5 text-center text-gray-400 group-hover:text-red-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Comparar</span>
        </div>
    </a>

    <a data-view="backup" class="menu-item group" title="Backup e Restauração">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-database w-5 text-center text-gray-400 group-hover:text-emerald-400 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Backup</span>
        </div>
    </a>

    <a data-view="settings" class="menu-item group" title="Ajustes">
        <div class="flex items-center gap-3 transition-all">
            <i class="fa-solid fa-gear w-5 text-center text-gray-400 group-hover:text-gray-200 transition-colors"></i>
            <span class="text-gray-400 group-hover:text-white transition-colors">Ajustes</span>
        </div>
    </a>

</nav>

<!-- RODAPÉ -->
<div class="mt-auto p-3 border-t border-gray-700">
    <a id="logout-btn" class="menu-item group text-red-400 hover:bg-red-500/10 hover:text-red-300" title="Sair do Sistema">
        <div class="flex items-center gap-3">
            <i class="fa-solid fa-right-from-bracket w-5 text-center"></i>
            <span>Sair</span>
        </div>
    </a>
</div>
        
    </aside>

    <div class="flex-1 flex flex-col min-w-0 relative">
        
        <!-- TOPBAR UNIFICADA PROFISSIONAL (DESKTOP + MOBILE) -->
        <header class="fp-topbar sticky top-0 z-30 flex items-center justify-between gap-2 px-4 sm:px-6 lg:px-8 h-16">
            <!-- Esquerda: Menu Mobile + Breadcrumbs -->
            <div class="flex items-center gap-3 min-w-0">
                <button id="open-menu-btn" class="md:hidden fp-icon-btn w-9 px-0" aria-label="Abrir menu">
                    <i class="fa-solid fa-bars text-base"></i>
                </button>

                <h2 id="mobile-header-title" class="md:hidden text-base font-bold text-white truncate">Financeiro Pro</h2>

                <nav id="breadcrumbs" class="hidden md:flex items-center gap-2 text-sm text-gray-400 truncate">
                    <button type="button" onclick="document.querySelector('#sidebar a[data-view=analytics]')?.click()" class="hover:text-indigo-400 transition-colors flex items-center gap-1.5">
                        <i class="fa-solid fa-house text-xs"></i>
                        <span>Início</span>
                    </button>
                    <i class="fa-solid fa-chevron-right text-[10px] opacity-60"></i>
                    <span id="breadcrumb-group" class="text-gray-400 text-xs">Portal</span>
                    <i class="fa-solid fa-chevron-right text-[10px] opacity-60"></i>
                    <span id="breadcrumb-current" class="text-white font-semibold truncate">Portal de Upload</span>
                </nav>
            </div>

            <!-- Direita: Busca Rápida + Privacidade + 3 Temas + Alertas + Admin + 2FA + Usuário -->
            <div class="flex items-center gap-1.5 sm:gap-2 flex-shrink-0">
                <!-- Busca Rápida / Command Palette -->
                <button type="button" onclick="fpOpenCommandPalette()" class="fp-icon-btn" title="Busca Rápida e Comandos (Ctrl+K)">
                    <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    <span class="hidden xl:inline text-xs font-medium opacity-75">Buscar...</span>
                    <span class="fp-kbd hidden lg:inline-flex">Ctrl K</span>
                </button>

                <!-- Modo Privacidade (Ocultar Valores) -->
                <button type="button" id="fp-privacy-toggle" onclick="FinanceiroTheme.togglePrivacy()" class="fp-icon-btn w-9 px-0" title="Ocultar valores (Alt+P)">
                    <i class="fa-solid fa-eye"></i>
                </button>

                <!-- Seletor de 3 Temas: Branco | Azul | Dark -->
                <div class="fp-theme-switcher" role="group" aria-label="Selecionar tema">
                    <button type="button" class="fp-theme-btn" data-theme-choice="light" onclick="FinanceiroTheme.set('light')" title="Tema Branco (Claro)">
                        <i class="fa-solid fa-sun text-xs"></i>
                        <span class="hidden sm:inline">Branco</span>
                    </button>
                    <button type="button" class="fp-theme-btn" data-theme-choice="default" onclick="FinanceiroTheme.set('default')" title="Tema Azul (Slate)">
                        <i class="fa-solid fa-circle-half-stroke text-xs"></i>
                        <span class="hidden sm:inline">Azul</span>
                    </button>
                    <button type="button" class="fp-theme-btn" data-theme-choice="dark" onclick="FinanceiroTheme.set('dark')" title="Tema Dark (Preto Profundo)">
                        <i class="fa-solid fa-moon text-xs"></i>
                        <span class="hidden sm:inline">Dark</span>
                    </button>
                </div>

                <!-- Botão de Alertas Push -->
                <button id="btn-enable-push" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold h-[34px] px-2.5 sm:px-3 rounded-lg flex items-center gap-1.5 whitespace-nowrap transition-all shadow-sm">
                    <i class="fa-solid fa-bell"></i>
                    <span class="hidden lg:inline">Alertas</span>
                </button>

<?php
// Verificação de Administrador
if (isset($_SESSION['user_nivel']) && $_SESSION['user_nivel'] === 'administrador') {
    echo '<a href="admin/index.php" class="h-[34px] px-2.5 sm:px-3 bg-yellow-600 text-white text-xs font-semibold rounded-lg hover:bg-yellow-700 transition-all shadow-sm flex items-center gap-1.5 whitespace-nowrap" title="Painel de Administração">';
    echo '<i class="fa-solid fa-user-shield"></i>';
    echo '<span class="hidden lg:inline">Admin</span>';
    echo '</a>';
}

// Verificação de 2FA
if (empty($usuario['google_auth_secret'])) {
    echo '<a href="configurar_2fa.php" class="btn-ativar-2fa h-[34px] px-2.5 bg-red-600 text-white text-xs font-semibold rounded-lg hover:bg-red-700 transition-all shadow-sm flex items-center gap-1.5 whitespace-nowrap" title="Ativar Autenticação em Dois Fatores">';
    echo '<i class="fas fa-shield-alt"></i>';
    echo '<span class="hidden xl:inline">Ativar 2FA</span>';
    echo '</a>';
} else {
    echo '<span class="hidden sm:inline-flex items-center justify-center w-8 h-8 rounded-lg text-green-500" title="Autenticação de Dois Fatores Ativa"><i class="fas fa-shield-halved text-base"></i></span>';
}

$displayName = $_SESSION['user_name'] ?? $usuario['username'] ?? 'Usuário';
$initials = strtoupper(mb_substr(trim($displayName), 0, 2));
echo '<div class="hidden xl:flex items-center gap-2 pl-2 ml-1 border-l border-gray-700" title="Conectado como ' . htmlspecialchars($displayName) . '">';
echo '<div class="w-8 h-8 rounded-full bg-gradient-to-br from-indigo-600 to-purple-600 flex items-center justify-center text-xs font-bold text-white fp-keep-white shadow-sm">' . htmlspecialchars($initials) . '</div>';
echo '<span class="text-xs font-semibold text-white max-w-[100px] truncate">' . htmlspecialchars($displayName) . '</span>';
echo '</div>';
?>
            </div>
        </header>


     <main data-view-content="invoices" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">
        <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
            <i class="fa-solid fa-file-invoice text-indigo-400"></i>
            Faturas
        </h2>
        <p class="text-gray-400 mt-2 text-sm md:text-base">Pesquise, filtre e gerencie suas faturas (Não defina Fatura de Cartão de Crédito como Devedor).</p>

        <div class="mt-8">
            <div class="bg-gradient-to-br from-blue-900 via-gray-900 to-gray-900 border border-blue-700/50 rounded-xl p-6 shadow-lg">
                <h3 class="text-lg font-semibold text-blue-300 mb-4">Lembrete de Contas Padrões</h3>
                <div id="reminder-cards-container" class="grid grid-cols-3 sm:grid-cols-5 md:grid-cols-6 lg:grid-cols-12 gap-3 text-center">
    <!-- Renderizado via Javascript -->
</div>
              
            </div>
        </div>
        
        <div class="mt-8 bg-gray-800 rounded-xl p-4 border border-gray-700">
            <div id="months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <!-- Resumo Executivo em Tempo Real das Faturas do Mês -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Pagas</span>
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
                <p id="inv-kpi-paid" class="text-xl font-bold text-green-400 mt-1.5">R$ 0,00</p>
                <p id="inv-kpi-paid-count" class="text-[11px] text-gray-400 mt-0.5">0 faturas</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Pendentes / Vencendo</span>
                    <i class="fa-solid fa-clock text-yellow-500"></i>
                </div>
                <p id="inv-kpi-pending" class="text-xl font-bold text-yellow-400 mt-1.5">R$ 0,00</p>
                <p id="inv-kpi-pending-count" class="text-[11px] text-gray-400 mt-0.5">0 faturas</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Vencidas</span>
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
                <p id="inv-kpi-overdue" class="text-xl font-bold text-red-400 mt-1.5">R$ 0,00</p>
                <p id="inv-kpi-overdue-count" class="text-[11px] text-gray-400 mt-0.5">0 faturas</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Progresso Quitado</span>
                    <i class="fa-solid fa-chart-simple text-indigo-400"></i>
                </div>
                <p id="inv-kpi-progress" class="text-xl font-bold text-white mt-1.5">0%</p>
                <div class="w-full h-1.5 bg-gray-700 rounded-full mt-2 overflow-hidden">
                    <div id="inv-kpi-progress-bar" class="h-full bg-indigo-500 rounded-full transition-all duration-500" style="width: 0%"></div>
                </div>
            </div>
        </div>

        <!-- Filtros Rápidos por Status e Devedor -->
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <div id="invoice-status-pills" class="flex flex-wrap items-center gap-2">
                <button type="button" class="fp-filter-pill is-active" data-inv-status="all">Todas <span class="fp-pill-count" id="pill-count-all">0</span></button>
                <button type="button" class="fp-filter-pill" data-inv-status="pago">Pagas <span class="fp-pill-count" id="pill-count-pago">0</span></button>
                <button type="button" class="fp-filter-pill" data-inv-status="pendente">Pendentes <span class="fp-pill-count" id="pill-count-pendente">0</span></button>
                <button type="button" class="fp-filter-pill" data-inv-status="a-vencer">Vencendo <span class="fp-pill-count" id="pill-count-a-vencer">0</span></button>
                <button type="button" class="fp-filter-pill" data-inv-status="vencido">Vencidas <span class="fp-pill-count" id="pill-count-vencido">0</span></button>
            </div>
            <div class="flex items-center gap-2">
                <select id="invoice-debtor-filter" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-1.5 text-xs font-medium text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Todos os Devedores</option>
                    <option value="Israel">Israel</option>
                    <option value="Denise">Denise</option>
                    <option value="Familia">Família</option>
                    <option value="Ignorar">Ignorar</option>
                    <option value="__none__">Sem devedor</option>
                </select>
                <button type="button" id="invoice-clear-filters-btn" class="hidden fp-icon-btn text-xs h-[32px]" title="Limpar filtros">
                    <i class="fa-solid fa-filter-circle-xmark text-red-400"></i> Limpar
                </button>
            </div>
        </div>

        <div class="flex flex-col md:flex-row justify-between items-center mt-5 gap-4 fp-no-export">
    
    <div class="flex flex-wrap items-center gap-3 w-full md:w-auto">
        <div class="relative flex-1 md:w-64 lg:w-80 min-w-[200px]">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
            <input type="text" id="search-input" placeholder="Pesquisar por fornecedor..." 
                   class="w-full bg-gray-800 border border-gray-700 rounded-lg pl-9 pr-4 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>
        
        <div class="fp-export-group" role="group" aria-label="Exportar Faturas">
            <button type="button" id="export-faturas-img-btn" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD (PNG)">
                <i class="fa-solid fa-image"></i><span>Imagem</span>
            </button>
            <button type="button" id="export-faturas-pdf-btn" class="fp-export-btn fp-exp-pdf" title="Exportar Relatório PDF Executivo">
                <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
            </button>
            <button type="button" id="export-faturas-xls-btn" class="fp-export-btn fp-exp-xls" title="Exportar Planilha Excel Premium">
                <i class="fa-solid fa-file-excel"></i><span>Excel</span>
            </button>
        </div>
    </div>
    
    <div class="flex items-center gap-3 w-full md:w-auto justify-end">
        <label for="year-select" class="text-gray-400 text-sm font-semibold whitespace-nowrap">Ano:</label>
        <select id="year-select" class="w-full md:w-auto bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
    </div>
</div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl overflow-hidden shadow-lg">
            <div class="overflow-x-auto">
                <table class="w-full text-left responsive-table desktop-table-fixed">
                    <colgroup>
                        <col class="w-4/12"> <col class="w-1/12"> <col class="w-1/12"> <col class="w-1/12"> <col class="w-2/12"> <col class="w-2/12"> <col class="w-20">
                    </colgroup>
                    <thead id="invoices-table-head" class="bg-gray-900/50 text-gray-400 uppercase text-xs tracking-wider border-b border-gray-700">
                        <tr>
                            <th class="px-6 py-4 font-semibold cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="vendor">
                                FORNECEDOR <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="devedor">
                                DEVEDOR <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="invoice_date">
                                VENCIMENTO <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="payment_date">
                                PAGAMENTO <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold text-center cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="status">
                                STATUS <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold text-right cursor-pointer sortable-header-invoice hover:text-white transition-colors" data-sort="amount">
                                VALOR <span class="sort-icon-invoice fa-solid fa-sort ml-1"></span>
                            </th>
                            <th class="px-6 py-4 font-semibold text-center">
                                <div class="flex items-center justify-center gap-x-4">
                                    <span>AÇÕES</span>
                                    <button id="delete-all-btn" class="p-2 text-gray-400 hover:text-red-500" title="Apagar todas">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="invoice-table-body" class="divide-y divide-gray-700/50"></tbody>
                </table>
            </div>
        </div> <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total Geral</span>
                <span id="total-amount-footer" class="text-white font-bold text-2xl tracking-tight">R$ 0,00</span>
            </div>
        </div>
    </div>
</main>   

<main data-view-content="revenues" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                    <i class="fa-solid fa-arrow-trend-up text-green-500"></i>
                    Receitas
                </h2>
                <p class="text-gray-400 mt-1.5 text-sm">Controle executivo de salários, rendimentos extras e previsões de entrada.</p>
            </div>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="receitas-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <!-- KPIs Executivos de Receitas -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Recebido</span>
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
                <p id="rev-kpi-received" class="text-xl font-bold text-green-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Confirmado em conta</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>A Receber</span>
                    <i class="fa-solid fa-clock text-yellow-500"></i>
                </div>
                <p id="rev-kpi-pending" class="text-xl font-bold text-yellow-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Aguardando entrada</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Salários</span>
                    <i class="fa-solid fa-briefcase text-indigo-400"></i>
                </div>
                <p id="rev-kpi-salary" class="text-xl font-bold text-indigo-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Renda principal</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Receitas Extras</span>
                    <i class="fa-solid fa-coins text-emerald-400"></i>
                </div>
                <p id="rev-kpi-extra" class="text-xl font-bold text-white mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Outras fontes</p>
            </div>
        </div>

        <!-- Filtros Rápidos e Barra de Ações de Receitas -->
        <div class="mt-6 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2">
                <button id="receita-show-add-btn" class="bg-green-600 hover:bg-green-700 text-white text-sm font-semibold py-2 px-4 rounded-lg flex items-center gap-2 shadow-md transition">
                    <i class="fa-solid fa-plus"></i> Nova Receita
                </button>

                <div id="revenue-status-pills" class="flex items-center gap-1.5 ml-1">
                    <button type="button" class="fp-filter-pill is-active" data-rev-status="all">Todas</button>
                    <button type="button" class="fp-filter-pill" data-rev-status="recebido">Recebidas</button>
                    <button type="button" class="fp-filter-pill" data-rev-status="a receber">A Receber</button>
                </div>

                <div class="fp-export-group ml-auto lg:ml-2" role="group" aria-label="Exportar Receitas">
                    <button type="button" onclick="FPExport.receitas('img')" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="FPExport.receitas('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="FPExport.receitas('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                <div class="relative flex-1 sm:w-56">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                    <input type="text" id="receitas-search-input" placeholder="Pesquisar receitas..."
                        class="w-full bg-gray-800 border border-gray-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="receitas-debtor-filter" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                <select id="receitas-year-select" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl overflow-hidden shadow-lg">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm responsive-table">
                    <thead class="bg-gray-900/50 text-gray-400 uppercase text-xs tracking-wider border-b border-gray-700">
                        <tr>
                            <th class="px-6 py-4 font-semibold">Data</th>
                            <th class="px-6 py-4 font-semibold">Descrição</th>
                            <th class="px-6 py-4 font-semibold">Recebedor</th>
                            <th class="px-6 py-4 text-center font-semibold">Status</th>
                            <th class="px-6 py-4 text-right font-semibold">Valor</th>
                            <th class="px-6 py-4 text-center font-semibold fp-col-actions">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="revenues-table-body" class="divide-y divide-gray-700/50"></tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total de Receitas</span>
                <span id="revenues-total-footer" class="text-green-400 font-bold text-2xl">R$ 0,00</span>
            </div>
        </div>

    </div>
</main>

<main data-view-content="expenses" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                    <i class="fa-solid fa-file-invoice-dollar text-orange-500"></i>
                    Despesas
                </h2>
                <p class="text-gray-400 mt-1.5 text-sm">Controle detalhado de despesas gerais, categorização e divisão familiar.</p>
            </div>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="despesas-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <div id="expenses-summary-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card border-l-4 !border-l-green-500">
                <div class="flex items-center justify-between text-xs font-semibold text-green-400 uppercase tracking-wider">
                    <span>Israel</span>
                    <i class="fa-solid fa-user"></i>
                </div>
                <p id="expenses-total-israel" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-[#c026d3]">
                <div class="flex items-center justify-between text-xs font-semibold text-[#c026d3] uppercase tracking-wider">
                    <span>Denise</span>
                    <i class="fa-solid fa-user"></i>
                </div>
                <p id="expenses-total-denise" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-blue-500">
                <div class="flex items-center justify-between text-xs font-semibold text-blue-400 uppercase tracking-wider">
                    <span>Família</span>
                    <i class="fa-solid fa-people-roof"></i>
                </div>
                <p id="expenses-total-familia" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-red-500">
                <div class="flex items-center justify-between text-xs font-semibold text-red-400 uppercase tracking-wider">
                    <span>Total Geral</span>
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <p id="expenses-total-geral" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
        </div>

        <!-- Barra de Ações, Filtros Rápidos e Exportação -->
        <div class="mt-6 flex flex-col xl:flex-row justify-between items-stretch xl:items-center gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2">
                <button onclick="toggleAddExpenseRow(true)"
                    class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2 px-4 rounded-lg flex items-center gap-2 shadow-md transition">
                    <i class="fa-solid fa-plus"></i> Nova Despesa
                </button>
                <button id="toggle-split-expense"
                    class="text-xs font-semibold text-gray-300 hover:text-white flex items-center gap-2 transition bg-gray-800 hover:bg-gray-700 px-3.5 py-2 rounded-lg border border-gray-700 shadow-sm">
                    <i class="fa-solid fa-people-arrows text-blue-500"></i> Família
                </button>
                <button onclick="window.openExpensesTrash()"
                    class="text-xs font-semibold text-gray-300 hover:text-white flex items-center gap-2 transition bg-gray-800 hover:bg-gray-700 px-3.5 py-2 rounded-lg border border-gray-700 shadow-sm">
                    <i class="fa-solid fa-trash-arrow-up text-red-500"></i> Apagados
                </button>

                <div id="expense-status-pills" class="flex items-center gap-1.5">
                    <button type="button" class="fp-filter-pill is-active" data-exp-status="all">Todas</button>
                    <button type="button" class="fp-filter-pill" data-exp-status="pago">Pagas</button>
                    <button type="button" class="fp-filter-pill" data-exp-status="pendente">Pendentes</button>
                    <button type="button" class="fp-filter-pill" data-exp-status="vencido">Vencidas</button>
                </div>

                <div class="fp-export-group" role="group" aria-label="Exportar Despesas">
                    <button type="button" onclick="FPExport.despesas('img')" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="FPExport.despesas('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="FPExport.despesas('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                <div class="relative flex-1 sm:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                    <input type="text" id="despesas-search-input" placeholder="Pesquisar despesas..."
                        class="w-full bg-gray-800 border border-gray-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="despesas-debtor-filter" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                <select id="despesas-year-select" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl overflow-hidden shadow-lg">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm responsive-table">
                    <thead class="bg-gray-900/50 text-gray-400 uppercase text-xs tracking-wider border-b border-gray-700">
                        <tr>
                            <th class="px-6 py-4 font-semibold">Data</th>
                            <th class="px-6 py-4 font-semibold">Devedor</th>
                            <th class="px-6 py-4 font-semibold">Categoria</th>
                            <th class="px-6 py-4 font-semibold">Descrição</th>
                            <th class="px-6 py-4 text-right font-semibold">Valor</th>
                            <th class="px-6 py-4 text-center font-semibold">Status</th>
                            <th class="px-6 py-4 text-center font-semibold fp-col-actions">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="expenses-table-body" class="divide-y divide-gray-700/50"></tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total de Despesas</span>
                <span id="expenses-total-footer" class="text-red-400 font-bold text-2xl">R$ 0,00</span>
            </div>
        </div>

    </div>
</main>

<main data-view-content="loans" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                <i class="fa-solid fa-handshake text-cyan-400"></i>
                Empréstimos (Controle Pessoal)
            </h2>
            <p class="text-gray-400 mt-1.5 text-sm">Gerencie valores emprestados ou tomados com prazos e comprovantes (isolados da Análise mensal).</p>
        </div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="loans-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <!-- KPIs Executivos de Empréstimos -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Em Aberto (Ativos)</span>
                    <i class="fa-solid fa-hourglass-half text-blue-400"></i>
                </div>
                <p id="loan-kpi-active" class="text-xl font-bold text-blue-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Contratos vigentes</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Quitados (Pagos)</span>
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
                <p id="loan-kpi-paid" class="text-xl font-bold text-green-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Liquidados</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Em Atraso</span>
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
                <p id="loan-kpi-overdue" class="text-xl font-bold text-red-400 mt-1.5">R$ 0,00</p>
                <p class="text-[11px] text-gray-400 mt-0.5">Vencimento expirado</p>
            </div>
            <div class="fp-kpi-card">
                <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                    <span>Volume Total</span>
                    <i class="fa-solid fa-scale-balanced text-indigo-400"></i>
                </div>
                <p id="loan-kpi-total" class="text-xl font-bold text-white mt-1.5">R$ 0,00</p>
                <p id="loan-kpi-count" class="text-[11px] text-gray-400 mt-0.5">0 registros</p>
            </div>
        </div>

        <div class="mt-6 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2">
                <button id="loan-show-add-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2 px-4 rounded-lg flex items-center gap-2 shadow-md transition">
                    <i class="fa-solid fa-plus"></i> Novo Empréstimo
                </button>

                <div id="loan-status-pills" class="flex items-center gap-1.5">
                    <button type="button" class="fp-filter-pill is-active" data-loan-status="all">Todos</button>
                    <button type="button" class="fp-filter-pill" data-loan-status="ativo">Ativos</button>
                    <button type="button" class="fp-filter-pill" data-loan-status="pago">Pagos</button>
                    <button type="button" class="fp-filter-pill" data-loan-status="atrasado">Atrasados</button>
                </div>

                <div class="fp-export-group" role="group" aria-label="Exportar Empréstimos">
                    <button type="button" onclick="FPExport.emprestimos('img')" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="FPExport.emprestimos('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="FPExport.emprestimos('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative flex-1 sm:w-60">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                    <input type="text" id="loans-search-input" placeholder="Pesquisar descrição..." class="w-full bg-gray-800 border border-gray-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="loans-year-select" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl overflow-hidden shadow-lg">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm responsive-table">
                    <thead class="bg-gray-900/50 text-gray-400 uppercase text-xs tracking-wider border-b border-gray-700">
                       <tr>
                            <th class="px-6 py-4 font-semibold">Data</th>
                            <th class="px-6 py-4 font-semibold">Descrição</th>
                            <th class="px-6 py-4 font-semibold">Emprestou</th>
                            <th class="px-6 py-4 font-semibold">Pegou Emp.</th>
                            <th class="px-6 py-4 font-semibold">Vencimento</th>
                            <th class="px-6 py-4 font-semibold text-right">Valor</th>
                            <th class="px-6 py-4 font-semibold text-center">Status</th>
                            <th class="px-6 py-4 font-semibold text-center fp-col-actions">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="loans-table-body" class="divide-y divide-gray-700/50"></tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total Filtrado</span>
                <span id="loans-total-footer" class="text-white font-bold text-2xl">R$ 0,00</span>
            </div>
        </div>
    </div>
</main>

<main data-view-content="cards" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                    <i class="fa-solid fa-credit-card text-pink-400"></i>
                    Fatura do Cartão
                </h2>
                <p class="text-gray-400 mt-1.5 text-sm md:text-base">Visualize, categorize e exporte os gastos detalhados dos seus cartões de crédito.</p>
            </div>
        </div>
        
        <div id="summary-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card border-l-4 !border-l-green-500">
                <div class="flex items-center justify-between text-xs font-semibold text-green-400 uppercase tracking-wider">
                    <span>Israel</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="total-israel" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-[#c026d3]">
                <div class="flex items-center justify-between text-xs font-semibold text-[#c026d3] uppercase tracking-wider">
                    <span>Denise</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="total-denise" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-blue-500">
                <div class="flex items-center justify-between text-xs font-semibold text-blue-400 uppercase tracking-wider">
                    <span>Família</span><i class="fa-solid fa-people-roof"></i>
                </div>
                <p id="total-familia" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-pink-500">
                <div class="flex items-center justify-between text-xs font-semibold text-pink-400 uppercase tracking-wider">
                    <span>Total Fatura</span><i class="fa-solid fa-credit-card"></i>
                </div>
                <p id="total-geral" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-2 md:grid-cols-6 gap-3 fp-no-export">
            <div>
                <label for="card-selector" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Cartão</label>
                <select id="card-selector" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
            <div>
                <label for="debtor-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Devedor</label>
                <select id="debtor-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
            <div>
                <label for="category-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Categoria</label>
                <select id="category-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Todas Categorias</option>
                </select>
            </div>
            <div>
                <label for="info-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Descrição</label>
                <select id="info-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Todas</option>
                </select>
            </div>
            <div>
                <label for="installment-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Transações</label>
                <select id="installment-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="todas">Todas</option>
                    <option value="parceladas">Parceladas</option>
                    <option value="nao-parceladas">Não Parceladas</option>
                </select>
            </div>
            <div>
                <label for="cards-search-input" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Pesquisar</label>
                <input type="text" id="cards-search-input" placeholder="Estabelecimento..." class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
        </div>

        <div class="mt-4 bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="cards-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <div class="flex flex-col xl:flex-row justify-between items-stretch xl:items-center mt-4 gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2">
                <button id="upload-statement-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2 px-4 rounded-lg flex items-center justify-center gap-2 shadow-md">
                    <i class="fa-solid fa-upload"></i>
                    <span>Enviar Fatura</span>
                </button>
                <input type="file" id="statement-file-input" accept=".pdf,.csv" hidden>
                <button id="show-add-transaction-btn" class="bg-gray-700 hover:bg-gray-600 text-white text-sm font-semibold py-2 px-3.5 rounded-lg flex items-center gap-2 justify-center shadow-sm">
                    <i class="fa-solid fa-plus"></i> <span class="hidden md:inline">Nova Compra</span>
                </button>
                <button id="show-trash-btn" class="bg-gray-700 hover:bg-gray-600 text-white text-xs font-semibold py-2 px-3.5 rounded-lg flex items-center gap-2 justify-center shadow-sm">
                    <i class="fa-solid fa-trash-arrow-up text-red-500"></i> <span class="hidden md:inline">Apagados</span>
                </button>
                <button id="toggle-split-card" class="text-xs font-semibold text-gray-300 hover:text-white flex items-center gap-2 transition bg-gray-800 hover:bg-gray-700 px-3.5 py-2 rounded-lg border border-gray-700 shadow-sm">
                    <i class="fa-solid fa-people-arrows text-blue-500"></i> Família
                </button>

                <div class="fp-export-group" role="group" aria-label="Exportar Cartão">
                    <button type="button" id="export-image-btn" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" id="export-pdf-btn" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="window.exportCartoesExcel()" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-3 justify-end">
                <div class="flex items-center gap-2">
                    <label for="cards-specific-date" class="text-gray-400 font-semibold text-xs uppercase">Dia:</label>
                    <input type="date" id="cards-specific-date" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-1.5 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 text-sm">
                </div>
                <div class="flex items-center gap-2">
                    <label for="cards-year-select" class="text-gray-400 font-semibold text-xs uppercase">Ano:</label>
                    <select id="cards-year-select" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-1.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                </div>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 rounded-xl md:p-2 border border-gray-700 shadow-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left responsive-table" style="table-layout: fixed;">
                    <thead id="transactions-table-head" class="whitespace-nowrap bg-gray-900/50 text-xs tracking-wider border-b border-gray-700">
                        <tr>
                            <th style="width: 10%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="transaction_date">
                                DATA <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 22%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="establishment">
                                ESTABELECIMENTO <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 13%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="category_name">
                                CATEGORIA <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 15%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="description">
                                DESCRIÇÃO <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 11%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="devedor">
                                DEVEDOR <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 10%;" class="px-4 py-4 font-semibold text-gray-400 cursor-pointer sortable-header hover:text-white transition-colors" data-sort="details">
                                PARCELA <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 12%;" class="px-4 py-4 font-semibold text-gray-400 text-right cursor-pointer sortable-header hover:text-white transition-colors" data-sort="amount">
                                VALOR <span class="sort-icon fa-solid fa-sort"></span>
                            </th>
                            <th style="width: 7%;" class="px-2 py-4 font-semibold text-gray-400 text-center">
                                <button id="delete-all-transactions-btn" class="p-2 rounded-md hover:text-red-500 transition-colors" title="Apagar Faturas Filtradas"><i class="fa-solid fa-trash-can"></i></button>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="transactions-table-body" class="divide-y divide-gray-700/50">
                        <tr id="add-transaction-row" class="hidden"></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total do Cartão</span>
                <span id="transactions-total-footer" class="text-white font-bold text-2xl tracking-tight">R$ 0,00</span>
            </div>
        </div>
        
    </div>
</main>


<main data-view-content="account" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto animate-slide-up">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                <i class="fa-solid fa-wallet text-indigo-400"></i>
                Conta Corrente
            </h2>
            <p class="text-gray-400 mt-1.5 text-sm md:text-base">Movimentações e débitos em conta corrente editáveis com um clique.</p>
        </div>
        
        <div id="account-summary-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card border-l-4 !border-l-green-500">
                <div class="flex items-center justify-between text-xs font-semibold text-green-400 uppercase tracking-wider">
                    <span>Israel</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="account-total-israel" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-[#c026d3]">
                <div class="flex items-center justify-between text-xs font-semibold text-[#c026d3] uppercase tracking-wider">
                    <span>Denise</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="account-total-denise" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-blue-500">
                <div class="flex items-center justify-between text-xs font-semibold text-blue-400 uppercase tracking-wider">
                    <span>Família</span><i class="fa-solid fa-people-roof"></i>
                </div>
                <p id="account-total-familia" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-indigo-500">
                <div class="flex items-center justify-between text-xs font-semibold text-indigo-400 uppercase tracking-wider">
                    <span>Total Conta</span><i class="fa-solid fa-building-columns"></i>
                </div>
                <p id="account-total-geral" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="account-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <div class="mt-6 flex flex-col xl:flex-row justify-between items-stretch xl:items-center gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2">
                <button onclick="toggleAddAccountRow()" id="account-show-add-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2 px-4 rounded-lg flex items-center gap-2 transition-colors shadow-md">
                    <i class="fa-solid fa-plus"></i> <span>Novo Lançamento</span>
                </button>
                <button onclick="toggleAccountTrashView()" id="toggle-account-trash-btn" class="bg-gray-700 hover:bg-gray-600 text-white text-xs font-semibold py-2 px-3.5 rounded-lg flex items-center gap-2 transition-colors shadow-sm">
                    <i class="fa-solid fa-trash-arrow-up text-red-400"></i> <span class="hidden sm:inline">Apagados</span>
                </button>
                <button id="toggle-split-account" class="text-xs font-semibold text-gray-300 hover:text-white flex items-center gap-2 transition bg-gray-800 hover:bg-gray-700 px-3.5 py-2 rounded-lg border border-gray-700 shadow-sm">
                    <i class="fa-solid fa-people-arrows text-blue-500"></i> Família
                </button>

                <div id="account-status-pills" class="flex items-center gap-1.5">
                    <button type="button" class="fp-filter-pill is-active" data-acc-status="all">Todos</button>
                    <button type="button" class="fp-filter-pill" data-acc-status="pago">Pagos</button>
                    <button type="button" class="fp-filter-pill" data-acc-status="pendente">Pendentes</button>
                </div>

                <div class="fp-export-group" role="group" aria-label="Exportar Conta Corrente">
                    <button type="button" onclick="FPExport.conta('img')" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="FPExport.conta('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="FPExport.conta('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                <div class="relative flex-1 sm:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                    <input type="text" id="account-search-input" placeholder="Pesquisar..." class="w-full bg-gray-800 border border-gray-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="account-debtor-filter" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                <select id="account-year-select" class="bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 rounded-xl border border-gray-700 shadow-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left responsive-table md:whitespace-nowrap">
                    <thead class="bg-gray-900/80 text-gray-400 text-xs uppercase tracking-wider border-b border-gray-700">
                        <tr>
                            <th class="px-2 py-4 w-10 text-center"><input type="checkbox" id="select-all-account" class="w-4 h-4 text-indigo-600 bg-gray-700 border-gray-600 rounded"></th>
                            <th class="px-2 py-4 w-[130px] font-semibold">Data</th>
                            <th class="px-2 py-4 min-w-[200px] font-semibold">Estabelecimento</th>
                            <th class="px-2 py-4 w-32 font-semibold">Categoria</th>
                            <th class="px-2 py-4 w-32 font-semibold">Devedor</th>
                            <th class="px-2 py-4 w-28 text-center font-semibold">Status</th>
                            <th class="px-2 py-4 w-36 text-right font-semibold">Valor</th>
                            <th class="px-2 py-4 w-16 text-center">
                                <button id="account-delete-all-btn" class="p-2 text-gray-400 hover:text-red-500 transition-colors" title="Apagar Selecionados"><i class="fa-solid fa-trash-can"></i></button>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="account-transactions-table-body" class="divide-y divide-gray-700/50">
                        <tr id="add-account-row" class="hidden bg-gray-800/90 border-b border-gray-700 shadow-inner">
                            <td class="px-2 py-2 text-center"><input type="hidden" id="new-account-id"></td>
                            <td class="px-2 py-2"><input type="date" id="new-account-date" class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 outline-none"></td>
                            <td class="px-2 py-2"><input type="text" id="new-account-establishment" onblur="autoGuessCategory(this.value)" placeholder="Ex: Mercado..." class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 outline-none"></td>
                            <td class="px-2 py-2 text-center" id="new-account-category-cell">
                                <div class="text-[10px] text-gray-500 bg-gray-900 rounded py-1.5 border border-dashed border-gray-600">Automática</div>
                                <input type="hidden" id="new-account-category-id" value="">
                            </td>
                            <td class="px-2 py-2"><input type="text" id="new-account-devedor" placeholder="Devedor..." class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 outline-none"></td>
                            <td class="px-2 py-2 text-center"><span class="text-[10px] text-gray-500 bg-gray-900 px-2 py-1 rounded border border-gray-700">Pendente</span></td>
                            <td class="px-2 py-2"><input type="text" id="new-account-amount" placeholder="R$ 0,00" class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm text-right focus:border-indigo-500 outline-none" dir="rtl"></td>
                            <td class="px-2 py-2 text-center whitespace-nowrap">
                                <button onclick="saveNewAccountTransaction()" class="text-green-500 hover:text-green-400 p-1.5 rounded bg-gray-700 transition-colors"><i class="fa-solid fa-check"></i></button>
                                <button onclick="toggleAddAccountRow()" class="text-red-500 hover:text-red-400 p-1.5 rounded bg-gray-700 transition-colors"><i class="fa-solid fa-xmark"></i></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="mt-6 flex justify-end">
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-6 py-4 flex items-center gap-4 shadow-lg">
                <span class="text-gray-400 text-xs uppercase tracking-widest font-semibold">Total</span>
                <span id="account-transactions-total-footer" class="text-blue-400 font-bold text-2xl tracking-tight">R$ 0,00</span>
            </div>
        </div>

    </div>
</main>


        <main data-view-content="upload" class="p-4 sm:p-6 lg:p-10 hidden">
             <div class="max-w-5xl mx-auto animate-slide-up">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-indigo-600/20 border border-indigo-500/30 flex items-center justify-center text-indigo-400">
                        <i class="fa-solid fa-cloud-arrow-up text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl md:text-3xl font-bold text-white">Portal de Upload Inteligente</h2>
                        <p class="text-gray-400 text-sm">Envie faturas em PDF para leitura e extração automatizada de valores e vencimentos.</p>
                    </div>
                </div>

                <div id="drag-area" class="drag-area mt-8 p-12 bg-gray-800 rounded-2xl text-center shadow-lg cursor-pointer group">
                    <input type="file" id="file-input-invoice" multiple hidden accept=".pdf">
                     <div class="flex flex-col items-center justify-center gap-3">
                        <div class="w-20 h-20 bg-indigo-600/15 border border-indigo-500/30 rounded-2xl flex items-center justify-center group-hover:scale-110 transition-transform">
                            <i class="fa-solid fa-file-pdf text-4xl text-indigo-400"></i>
                        </div>
                        <p class="text-xl font-bold text-white mt-2">Arraste e solte suas faturas PDF aqui</p>
                        <p class="text-sm text-gray-400">Suporte a envio múltiplo em lote com processamento automático</p>
                        <button type="button" id="browse-btn-invoice" class="mt-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold px-6 py-2.5 rounded-xl shadow-md transition-all">
                            <i class="fa-solid fa-folder-open mr-2"></i>Selecionar Arquivos PDF
                        </button>
                    </div>
                </div>

                <div id="uploads-section" class="mt-8 hidden bg-gray-800 border border-gray-700 rounded-2xl p-6 shadow-lg">
                    <h3 class="text-base font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-bolt text-yellow-400"></i> Fila de Processamento
                    </h3>
                    <div id="uploads-list" class="mt-4 space-y-3"></div>
                </div>

                <div class="mt-6 p-4 bg-blue-900/50 border border-blue-700 rounded-xl text-sm text-blue-200 flex items-start gap-3">
                    <i class="fa-solid fa-circle-info text-blue-400 mt-0.5"></i>
                    <div>
                        <strong>Dica rápida:</strong> Para anexar comprovantes de pagamento ou boletos avulsos, acesse <strong>Faturas</strong> e utilize o menu de ações (<i class="fa-solid fa-ellipsis-vertical mx-1"></i>) da conta desejada. Para extratos detalhados de cartão (.PDF/.CSV), utilize o botão <strong>Enviar Fatura</strong> na aba <strong>Cartões</strong>.
                    </div>
                </div>

                <!-- Atalhos Executivos do Portal -->
                <div class="mt-8">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-3">Acesso Rápido aos Módulos</h3>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <button type="button" onclick="document.querySelector('#sidebar a[data-view=invoices]')?.click()" class="fp-kpi-card text-left group cursor-pointer">
                            <i class="fa-solid fa-file-invoice text-indigo-400 text-xl mb-2 group-hover:scale-110 transition-transform"></i>
                            <p class="font-bold text-white text-sm">Gerenciar Faturas</p>
                            <p class="text-xs text-gray-400 mt-0.5">Boletos e vencimentos</p>
                        </button>
                        <button type="button" onclick="document.querySelector('#sidebar a[data-view=cards]')?.click()" class="fp-kpi-card text-left group cursor-pointer">
                            <i class="fa-solid fa-credit-card text-pink-400 text-xl mb-2 group-hover:scale-110 transition-transform"></i>
                            <p class="font-bold text-white text-sm">Faturas de Cartão</p>
                            <p class="text-xs text-gray-400 mt-0.5">Importar PDF / CSV</p>
                        </button>
                        <button type="button" onclick="document.querySelector('#sidebar a[data-view=analytics]')?.click()" class="fp-kpi-card text-left group cursor-pointer">
                            <i class="fa-solid fa-chart-pie text-purple-400 text-xl mb-2 group-hover:scale-110 transition-transform"></i>
                            <p class="font-bold text-white text-sm">Análise do Mês</p>
                            <p class="text-xs text-gray-400 mt-0.5">Gráficos, metas e saldos</p>
                        </button>
                        <button type="button" onclick="document.querySelector('#sidebar a[data-view=attachments]')?.click()" class="fp-kpi-card text-left group cursor-pointer">
                            <i class="fa-solid fa-folder-open text-blue-400 text-xl mb-2 group-hover:scale-110 transition-transform"></i>
                            <p class="font-bold text-white text-sm">Central de Anexos</p>
                            <p class="text-xs text-gray-400 mt-0.5">Comprovantes e ZIP</p>
                        </button>
                    </div>
                </div>
            </div>
        </main>


<main data-view-content="analytics" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto">
        
        <div class="mb-8">
            <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                <i class="fa-solid fa-chart-pie text-indigo-400"></i>
                Análise Financeira
            </h2>
            <p class="text-gray-400 mt-2 text-sm md:text-base">Resumo consolidado do status das suas faturas por mês.</p>
        </div>

        <!-- KPIs Principais -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6 mb-8">
            <!-- Total Consolidado do Mês -->
            <div class="card-hover bg-gradient-to-br from-indigo-600 to-indigo-700 p-6 rounded-xl shadow-xl border border-indigo-500/30">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-indigo-200 text-sm font-medium">Total do Mês</span>
                    <i class="fa-solid fa-file-invoice text-2xl text-indigo-300"></i>
                </div>
                <p id="kpi-total-invoices" class="text-2xl md:text-3xl font-bold text-white">R$ 0,00</p>
                <p id="kpi-paid-percent" class="text-xs text-indigo-200 mt-1">0% quitado no mês</p>
            </div>

            <!-- Total Pago -->
            <div class="card-hover bg-gradient-to-br from-green-600 to-green-700 p-6 rounded-xl shadow-xl border border-green-500/30">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-green-200 text-sm font-medium">Total Pago</span>
                    <i class="fa-solid fa-check-circle text-2xl text-green-300"></i>
                </div>
                <p id="kpi-total-paid" class="text-2xl md:text-3xl font-bold text-white">R$ 0,00</p>
                <p class="text-xs text-green-200 mt-1">Pagamentos confirmados</p>
            </div>

            <!-- Total Pendente -->
            <div class="card-hover bg-gradient-to-br from-yellow-600 to-yellow-700 p-6 rounded-xl shadow-xl border border-yellow-500/30">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-yellow-200 text-sm font-medium">Total Pendente</span>
                    <i class="fa-solid fa-clock text-2xl text-yellow-300"></i>
                </div>
                <p id="kpi-total-pending" class="text-2xl md:text-3xl font-bold text-white">R$ 0,00</p>
                <p class="text-xs text-yellow-200 mt-1">Aguardando pagamento</p>
            </div>

            <!-- Total Vencido -->
            <div class="card-hover bg-gradient-to-br from-red-600 to-red-700 p-6 rounded-xl shadow-xl border border-red-500/30">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-red-200 text-sm font-medium">Total Vencido</span>
                    <i class="fa-solid fa-exclamation-circle text-2xl text-red-300"></i>
                </div>
                <p id="kpi-total-overdue" class="text-2xl md:text-3xl font-bold text-white">R$ 0,00</p>
                <p class="text-xs text-red-200 mt-1">Em atraso</p>
            </div>
        </div>

        <div class="mt-8 bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
            <div id="analytics-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
        </div>

        <div class="flex flex-col md:flex-row justify-between items-center mt-6 gap-4 fp-no-export">
            
            <div class="flex flex-wrap items-center gap-2.5 w-full md:w-auto">
                <button id="toggle-split-analytics" class="text-xs font-semibold text-gray-300 hover:text-white flex items-center gap-2 transition bg-gray-800 hover:bg-gray-700 px-3.5 py-2 rounded-lg border border-gray-700 shadow-sm">
                    <i class="fa-solid fa-people-arrows text-blue-500"></i> Família
                </button>

                <button type="button" onclick="openFullReportModal()" class="text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 flex items-center gap-2 px-3.5 py-2 rounded-lg shadow-sm transition">
                    <i class="fa-solid fa-file-lines"></i> Relatório Anual
                </button>

                <div class="fp-export-group" role="group" aria-label="Exportar Análise">
                    <button type="button" id="export-analise-img-btn" class="fp-export-btn fp-exp-img" title="Exportar Painel em Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" id="export-analise-pdf-btn" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo com Gráficos">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" id="export-analise-xls-btn" class="fp-export-btn fp-exp-xls" title="Exportar Planilha Excel Executiva">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>
            
            <div class="flex items-center gap-3 w-full md:w-auto justify-end">
                <label for="analytics-year-select" class="text-gray-400 text-sm font-semibold">Ano:</label>
                <select id="analytics-year-select" class="w-full md:w-auto bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div class="mt-10">
            <h3 class="text-xl font-bold text-gray-300 mb-4 border-b border-gray-700 pb-2">Resumo de Gastos (Faturas e Contas)</h3>
            
            <div id="debtor-summary-cards" class="grid grid-cols-1 md:grid-cols-3 gap-6"></div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                
                <div class="bg-gray-800 rounded-xl p-6 shadow-lg border border-gray-700">
                    <h3 class="text-xl font-bold text-white mb-4 text-center"><i class="fa-solid fa-chart-pie text-indigo-400"></i> Gastos por Categoria</h3>
                    <div class="relative min-h-[350px] md:min-h-[256px] w-full flex justify-center">
                    <canvas id="categoryPieChart"></canvas>
                    </div>
                </div>

                <div class="bg-gray-800 rounded-xl p-6 shadow-lg border border-gray-700 flex flex-col">
                    <div class="flex justify-between items-center mb-6 border-b border-gray-700 pb-2">
                        <h3 class="text-xl font-bold text-white"><i class="fa-solid fa-bullseye text-indigo-400"></i> Metas do Mês</h3>
                        <button onclick="openBudgetModal()" class="text-sm bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg transition-colors shadow-lg"><i class="fa-solid fa-sliders"></i> Definir Metas</button>
                    </div>
                    <div id="budgets-list" class="space-y-5 overflow-y-auto flex-1 pr-2 custom-scrollbar">
                        <p class="text-gray-400 text-center mt-4">Carregando metas...</p>
                    </div>
                </div>

            </div>
        </div>


<div class="mt-8 bg-gray-800 rounded-xl p-6 border border-gray-700 shadow-lg">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h3 class="text-xl font-bold text-white">Tendência de Gastos</h3>
            <p class="text-sm text-gray-400">Evolução por categoria nos últimos 6 meses</p>
        </div>
        <i class="fa-solid fa-chart-line text-indigo-500 text-2xl"></i>
    </div>
    
    <div class="relative h-[350px]">
        <canvas id="categoryTrendChart"></canvas>
    </div>
</div>

        <div class="mt-10">
    <h3 class="text-xl font-bold text-gray-300 mb-4 border-b border-gray-700 pb-2">
        <i class="fa-regular fa-calendar-days text-indigo-400 mr-2"></i> Calendário de Vencimentos
    </h3>
    <div class="bg-gray-800 rounded-xl p-3 sm:p-4 md:p-6 shadow-lg border border-gray-700 overflow-x-hidden">

        <!-- VIEW MOBILE: lista vertical (oculta no md+) -->
        <div id="calendar-list" class="block md:hidden space-y-2"></div>

        <!-- VIEW DESKTOP: grid 7 colunas (oculto no mobile) -->
        <div class="hidden md:block">
            <div class="grid grid-cols-7 gap-2 text-center font-bold text-gray-400 mb-2 text-sm">
                <div>Dom</div><div>Seg</div><div>Ter</div><div>Qua</div><div>Qui</div><div>Sex</div><div>Sáb</div>
            </div>
            <div id="calendar-grid" class="grid grid-cols-7 gap-2 min-w-0"></div>
        </div>

        <div class="mt-3 md:mt-4 flex gap-4 text-xs text-gray-400 justify-end border-t border-gray-700 pt-3">
            <span class="flex items-center gap-1"><i class="fa-solid fa-circle-check text-green-500"></i> Pago</span>
            <span class="flex items-center gap-1"><i class="fa-solid fa-circle-exclamation text-red-500"></i> Pendente</span>
        </div>
    </div>
</div>

        <div class="mt-10">
            <h3 class="text-xl font-bold text-gray-300 mb-4 border-b border-gray-700 pb-2">
                <i class="fa-solid fa-chart-line text-indigo-400 mr-2"></i> Evolução de Gastos (Ano a Ano)
            </h3>
            <div class="bg-gray-800 rounded-xl p-3 sm:p-4 md:p-6 shadow-lg border border-gray-700 overflow-x-hidden">
                <canvas id="yearlyComparisonChart"></canvas>
            </div>
        </div>
        
        <hr class="my-10 border-gray-700">

        <div>
            <h3 class="text-xl font-bold text-gray-300 mb-4 border-b border-gray-700 pb-2">Status e Total Estimado</h3>
            <div id="analytics-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6"></div>
        </div>

        <hr class="my-10 border-gray-700">

        <div>
            <h3 class="text-xl font-bold text-gray-300 mb-4 border-b border-gray-700 pb-2">Previsão de Saldo Final</h3>
            <p class="saldo-final-message text-gray-500 mt-2 hidden">Para ver o saldo final, adicione uma receita marcada como salário na tela de Receitas.</p>
            <div id="balance-summary-cards" class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4"></div>
        </div>

        <div id="analytics-report" class="mt-10 bg-gray-800 rounded-xl p-6 hidden"></div>
        
    </div>
</main>
        
        <main data-view-content="attachments" class="p-4 sm:p-6 lg:p-10 hidden">
            <div class="max-w-7xl mx-auto animate-slide-up">
                
                <div class="mb-6">
                    <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                        <i class="fa-solid fa-folder-open text-blue-400"></i>
                        Central de Anexos
                    </h2>
                    <p class="text-gray-400 mt-1.5 text-sm md:text-base">Busque, filtre e baixe em lote todos os boletos, faturas e comprovantes armazenados.</p>
                </div>

                <!-- KPIs da Central de Anexos -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
                    <div class="fp-kpi-card">
                        <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            <span>Arquivos Filtrados</span><i class="fa-solid fa-copy text-indigo-400"></i>
                        </div>
                        <p id="att-kpi-total" class="text-xl font-bold text-white mt-1.5">0</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Documentos disponíveis</p>
                    </div>
                    <div class="fp-kpi-card">
                        <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            <span>Faturas & Boletos</span><i class="fa-solid fa-file-pdf text-red-400"></i>
                        </div>
                        <p id="att-kpi-bills" class="text-xl font-bold text-blue-400 mt-1.5">0</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Cobranças salvas</p>
                    </div>
                    <div class="fp-kpi-card">
                        <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            <span>Comprovantes</span><i class="fa-solid fa-receipt text-green-500"></i>
                        </div>
                        <p id="att-kpi-receipts" class="text-xl font-bold text-green-400 mt-1.5">0</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Pagamentos comprovados</p>
                    </div>
                    <div class="fp-kpi-card">
                        <div class="flex items-center justify-between text-xs font-semibold text-gray-400 uppercase tracking-wider">
                            <span>Valor Documentado</span><i class="fa-solid fa-sack-dollar text-emerald-400"></i>
                        </div>
                        <p id="att-kpi-amount" class="text-xl font-bold text-white mt-1.5">R$ 0,00</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Soma dos documentos</p>
                    </div>
                </div>

                <div class="mb-8 bg-gray-800 rounded-xl p-4 flex flex-col md:flex-row gap-4 items-center border border-gray-700 shadow-lg">
                    
                    <div class="relative flex-1 w-full">
                        <i class="fa-solid fa-search absolute left-4 top-3.5 text-gray-500"></i>
                        <input type="text" id="attachments-search" placeholder="Buscar por nome ou fornecedor..." class="w-full bg-gray-700 border border-gray-600 rounded-lg pl-12 pr-4 py-2.5 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all">
                    </div>
                    
                    <div class="w-full md:w-48">
                        <select id="attachments-type-filter" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                            <option value="">Todos os Tipos</option>
                            <option value="Fatura">Faturas</option>
                            <option value="Boleto">Boletos</option>
                            <option value="Comprovante">Compr. de Fatura</option>
                            <option value="Despesa">Compr. de Despesa</option>
                        </select>
                    </div>

                    <div class="w-full md:w-48">
                        <input type="month" id="attachments-date-filter" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-4 py-2.5 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer" title="Filtrar por Mês/Ano">
                    </div>

                    <div class="flex bg-gray-900 rounded-lg p-1 border border-gray-600 w-full md:w-auto justify-center">
                        <button id="view-mode-grid" class="px-4 py-1.5 rounded-md bg-gray-600 text-white shadow transition-all" title="Modo Grade"><i class="fa-solid fa-grip"></i></button>
                        <button id="view-mode-list" class="px-4 py-1.5 rounded-md text-gray-400 hover:text-white hover:bg-gray-700 transition-all" title="Modo Lista"><i class="fa-solid fa-list"></i></button>
                    </div>
                    
                    <!-- Novo Botão de Download em Lote -->
                    <button id="download-all-filtered-attachments" class="w-full md:w-auto bg-green-600 hover:bg-green-700 text-white font-bold px-4 py-2.5 rounded-lg flex items-center justify-center gap-2 transition-all shadow-lg shadow-green-900/40" title="Baixar todos os anexos filtrados em formato ZIP">
                        <i class="fa-solid fa-file-zipper"></i>
                        <span>Baixar todos anexos</span>
                    </button>

                </div>

                <div id="attachments-grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                    </div>

            </div>
        </main>
        
        <main data-view-content="debug" class="p-4 sm:p-6 lg:p-10 hidden">
            <div class="max-w-screen-xl mx-auto animate-slide-up">
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div>
                        <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                            <i class="fa-solid fa-code-compare text-indigo-400"></i>
                            Comparar e Conciliar Faturas
                        </h2>
                        <p class="text-gray-400 mt-1.5 text-sm md:text-base">Auditoria lado a lado entre dois cartões/extratos para identificar divergências rapidamente.</p>
                    </div>
                    <div class="fp-export-group fp-no-export" role="group" aria-label="Exportar Comparativo">
                        <button type="button" onclick="FPExport.comparar('img')" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                            <i class="fa-solid fa-image"></i><span>Imagem</span>
                        </button>
                        <button type="button" onclick="FPExport.comparar('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                            <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                        </button>
                        <button type="button" onclick="FPExport.comparar('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                            <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                        </button>
                    </div>
                </div>

                <!-- KPIs de Conciliação -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
                    <div class="fp-kpi-card">
                        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Combinações Exatas</span>
                        <p id="cmp-kpi-matched" class="text-xl font-bold text-green-400 mt-1.5">0 itens</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Valores idênticos</p>
                    </div>
                    <div class="fp-kpi-card">
                        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Só no Cartão 1</span>
                        <p id="cmp-kpi-only1" class="text-xl font-bold text-yellow-400 mt-1.5">0 itens</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Ausentes no Cartão 2</p>
                    </div>
                    <div class="fp-kpi-card">
                        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Só no Cartão 2</span>
                        <p id="cmp-kpi-only2" class="text-xl font-bold text-orange-400 mt-1.5">0 itens</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Ausentes no Cartão 1</p>
                    </div>
                    <div class="fp-kpi-card">
                        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Diferença Líquida</span>
                        <p id="cmp-kpi-diff" class="text-xl font-bold text-white mt-1.5">R$ 0,00</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Cartão 1 − Cartão 2</p>
                    </div>
                </div>

                <div class="mt-6 flex flex-col md:flex-row gap-4 items-center fp-no-export">
                    <div class="flex-1 w-full">
                        <label for="card-selector-1" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Cartão 1</label>
                        <select id="card-selector-1" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                    </div>
                    
                    <div class="flex-1 w-full">
                        <label for="card-selector-2" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Cartão 2</label>
                        <select id="card-selector-2" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                    </div>

                    <div class="w-full md:w-40">
                        <label for="debug-year-select" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Ano</label>
                        <select id="debug-year-select" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
                    </div>
                </div>
                
                <div class="mt-4 bg-gray-800 border border-gray-700 rounded-xl p-4 fp-no-export">
                    <div id="debug-months-bar" class="flex items-center justify-center gap-2 flex-wrap"></div>
                </div>

                <div class="mt-6 bg-gray-800 rounded-xl md:p-2 overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left">
                        <thead>
                            <tr class="border-b border-gray-700">
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm w-[10%]">DATA</th>
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm w-[30%]">ESTABELECIMENTO</th>
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm text-right w-[10%]">VALOR</th>
                                <th class="comparison-separator"></th>
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm w-[10%]">DATA</th>
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm w-[30%]">ESTABELECIMENTO</th>
                                <th class="px-4 py-4 font-semibold text-gray-400 text-sm text-right w-[10%]">VALOR</th>
                            </tr>
                        </thead>
                        <tbody id="comparison-table-body">
                           </tbody>
                        <tfoot>
                           <tr class="border-t-2 border-gray-600">
                                <td colspan="2" class="px-4 py-4 text-left font-bold text-gray-300">TOTAL CARTÃO 1</td>
                                <td id="total-card-1" class="px-4 py-4 text-right font-bold text-white text-lg">R$ 0,00</td>
                                <td class="comparison-separator"></td>
                                <td colspan="2" class="px-4 py-4 text-left font-bold text-gray-300">TOTAL CARTÃO 2</td>
                                <td id="total-card-2" class="px-4 py-4 text-right font-bold text-white text-lg">R$ 0,00</td>
                           </tr>
                        </tfoot>
                    </table>
                </div>

            </div>
        </main>
        <main data-view-content="settings" class="p-4 sm:p-6 lg:p-10 hidden">
            <div class="max-w-4xl mx-auto">
                <h2 class="text-2xl md:text-3xl font-bold text-white">Ajustes</h2>
                <p class="text-gray-400 mt-2 text-sm md:text-base">Configure as opções do sistema e gerencie seus cartões.</p>
                
                <div id="settings-list" class="mt-8 bg-gray-800 rounded-xl divide-y divide-gray-700"></div>

                <div class="mt-10">
                    <h3 class="text-2xl font-bold text-white">Gerenciar Cartões</h3>
                    <div class="mt-6 bg-gray-800 rounded-xl">
                        <div id="cards-list" class="divide-y divide-gray-700">
                            </div>
                        <div class="p-6 border-t border-gray-700">
                            <h4 class="font-semibold text-white">Adicionar Novo Cartão</h4>
                            <form id="add-card-form" class="mt-4 flex flex-col md:flex-row gap-4">
                                <input type="text" id="bank-name-input" placeholder="Nome do Banco (ex: Nubank)" class="flex-1 bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500" required>
                                <input type="text" id="card-brand-input" placeholder="Bandeira (ex: Mastercard)" class="flex-1 bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500" required>
                                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg">Adicionar</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        
<main data-view-content="backup" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-4xl mx-auto">
        <h2 class="text-2xl md:text-3xl font-bold text-white">Backup e Restauração</h2>
        <p class="text-gray-400 mt-2 text-sm md:text-base">Crie backups completos ou restaure o sistema a partir de um ponto anterior.</p>
        
        <div class="mt-8 bg-gray-800 rounded-xl p-6 border border-gray-700">
            <h3 class="text-lg font-semibold text-gray-200">Backups do Servidor (Local)</h3>
            <p class="text-gray-400 mt-2 text-sm">Gerencie os backups armazenados localmente no seu servidor.</p>
            
            <div class="mt-4 flex flex-wrap gap-4 items-center">
                <button id="create-backup-btn" class="bg-purple-600 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded-lg flex items-center gap-2 transition-colors">
                    <i class="fa-solid fa-circle-down"></i>
                    <span>Criar Backup Agora</span>
                </button>
                
                <button id="download-backup-btn" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg flex items-center gap-2 transition-colors disabled:opacity-50">
                    <i class="fa-solid fa-download"></i>
                    <span>Download do Último Backup</span>
                </button>
            </div>
            <!-- Cartão de status do último backup (borda em gradiente animada + selo de situação) -->
            <div id="backup-status-card" class="fp-backup-card mt-5" data-state="loading" role="status" aria-live="polite">
                <div class="fp-backup-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                    <span class="fp-backup-pulse"></span>
                </div>
                <div class="fp-backup-body">
                    <div class="fp-backup-top">
                        <span class="fp-backup-label">Último backup local</span>
                        <span id="backup-status-badge" class="fp-backup-badge"><i class="fa-solid fa-circle-notch fa-spin"></i> Verificando</span>
                    </div>
                    <div id="backup-status-file" class="fp-backup-file" title="">Consultando o servidor...</div>
                    <div class="fp-backup-meta">
                        <span class="fp-backup-chip" title="Tamanho do arquivo"><i class="fa-solid fa-hard-drive"></i><b id="backup-status-size">—</b></span>
                        <span class="fp-backup-chip" title="Data e hora da criação"><i class="fa-regular fa-calendar"></i><b id="backup-status-date">—</b></span>
                        <span class="fp-backup-chip" title="Tempo decorrido"><i class="fa-regular fa-clock"></i><b id="backup-status-ago">—</b></span>
                    </div>
                </div>
                <button type="button" id="backup-copy-name-btn" class="fp-backup-copy" title="Copiar nome do arquivo" aria-label="Copiar nome do arquivo">
                    <i class="fa-regular fa-copy"></i>
                </button>
            </div>
        </div>

        <div class="mt-6 p-6 bg-blue-900/20 border border-blue-800/50 rounded-xl">
            <h3 class="text-lg font-semibold text-blue-400 flex items-center gap-2">
                <i class="fa-brands fa-google-drive"></i> Backups no Google Drive
            </h3>
            <p class="text-sm text-gray-400 mt-2 mb-4">Envie cópias de segurança diretamente para a nuvem com histórico de versões.</p>
            
            <div class="flex flex-wrap gap-4">
                <button id="cloud-backup-btn" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-bold flex items-center gap-2 transition-all shadow-lg shadow-blue-900/40">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                    <span>Criar Backup no Google Drive</span>
                </button>
                
                <button id="cloud-backup-dev-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg font-bold flex items-center gap-2 transition-all border border-indigo-500/30">
                    <i class="fa-solid fa-code"></i>
                    <span>Criar Cópia de Segurança DEV</span>
                </button>
            </div>
            <p id="cloud-status-message" class="text-sm font-medium mt-2 h-4"></p>
            
            <?php
                $devLogFile = __DIR__ . '/temp/last_dev_backup.txt';
                $lastDevDate = file_exists($devLogFile) ? file_get_contents($devLogFile) : 'Nenhuma cópia registrada.';
            ?>
            <div class="fp-backup-card fp-backup-card--compact mt-4" data-state="info">
                <div class="fp-backup-icon"><i class="fa-solid fa-code-branch"></i></div>
                <div class="fp-backup-body">
                    <p id="last-dev-backup-info" class="fp-backup-file !text-[13px]">Última Cópia DEV: <?php echo htmlspecialchars($lastDevDate); ?></p>
                </div>
            </div>
        </div>

        <div class="mt-8 bg-gray-800 rounded-xl p-6 border border-red-900/50 bg-red-900/5">
            <h3 class="text-lg font-semibold text-red-300">Restaurar Sistema</h3>
            <p class="text-gray-400 mt-2 text-sm">Atenção: Restaurar um backup substituirá permanentemente todos os dados e arquivos atuais.</p>
            
            <div class="mt-4 flex flex-wrap gap-4 items-center">
                <button id="restore-backup-btn" class="bg-red-700 hover:bg-red-800 text-white font-bold py-2 px-4 rounded-lg flex items-center gap-2 transition-colors disabled:opacity-50">
                    <i class="fa-solid fa-upload"></i>
                    <span>Restaurar do Servidor</span>
                </button>
                
                <input type="file" id="upload-backup-input" accept=".tar.gz" class="hidden">
                
                <button id="upload-backup-btn" class="bg-yellow-600 hover:bg-yellow-700 text-gray-900 font-bold py-2 px-4 rounded-lg flex items-center gap-2 transition-colors">
                    <i class="fa-solid fa-desktop"></i>
                    <span>Restaurar do Computador</span>
                </button>
            </div>
            <p id="restore-status-message" class="text-sm text-yellow-300 mt-3 h-4"></p>
        </div>
    </div>
</main>        


<main data-view-content="previsao" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <div class="bg-gray-800 rounded-xl p-8 shadow-2xl border border-indigo-500/20 relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-indigo-600/10 rounded-full blur-3xl -mr-20 -mt-20 pointer-events-none"></div>

            <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-8 gap-6 relative z-10">
                
                <div class="flex-1 w-full pr-4">
                    <h2 class="text-2xl font-bold text-white flex items-center gap-3">
                        <i class="fa-solid fa-crystal-ball text-indigo-400 text-3xl"></i> Previsão Inteligente
                    </h2>
                    <p class="text-sm text-gray-400 mt-2 max-w-2xl">O Ollama IA vai analisar seus padrões de consumo do mês anterior e cruzar com as parcelas fixas para adivinhar seus gastos futuros.</p>
                </div>
                
                <div class="flex flex-col sm:flex-row items-center gap-3 relative z-10 w-full lg:w-auto flex-shrink-0 mt-4 lg:mt-0">
                    <div id="ai-model-select-wrapper" class="relative w-full sm:w-72 flex-shrink-0 group">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fa-solid fa-microchip text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
                        </div>
                        <select id="ai-model-select" onchange="window.toggleCustomModelInput()" class="w-full bg-gray-800/90 backdrop-blur-sm border border-gray-700 text-indigo-300 font-semibold text-sm rounded-xl focus:ring-2 focus:ring-indigo-500/50 focus:border-indigo-500 block pl-10 pr-10 py-3 outline-none cursor-pointer shadow-lg appearance-none hover:border-indigo-500/50 transition-all">
                            <option value="llama3.2:1b">Llama 3.2 1B (local)</option>
                            <option value="qwen3.5:0.8b">Qwen 3.5 0.8B (local)</option>
                            <option value="deepseek-v3.2:cloud">DeepSeek V3.2 (cloud)</option>
                            <option value="gpt-oss:120b-cloud">GPT-OSS 120B (cloud)</option>
                            <option value="custom">Digitar modelo...</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <i class="fa-solid fa-chevron-down text-gray-500 text-xs group-hover:text-indigo-400 transition-colors"></i>
                        </div>
                    </div>

                    <div id="ai-model-custom-wrapper" class="hidden relative w-full sm:w-56 flex-shrink-0">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fa-solid fa-terminal text-indigo-400"></i>
                        </div>
                        <input type="text" id="ai-model-custom" placeholder="Ex: mistral:7b" class="w-full bg-gray-900 border border-indigo-500 text-white font-mono text-sm rounded-xl focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 block pl-10 pr-10 py-3 outline-none shadow-[0_0_10px_rgba(79,70,229,0.2)] transition-all">
                        <button onclick="window.cancelCustomModel()" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-red-400 transition-colors" title="Voltar para a lista">
                            <i class="fa-solid fa-circle-xmark"></i>
                        </button>
                    </div>
                    
                    <button onclick="generateAIForecast()" class="w-full sm:w-auto px-6 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white font-bold rounded-xl transition-all duration-300 shadow-[0_0_20px_rgba(79,70,229,0.3)] hover:shadow-[0_0_25px_rgba(147,51,234,0.5)] flex items-center justify-center gap-2 transform hover:-translate-y-0.5 group whitespace-nowrap">
                        <i class="fa-solid fa-wand-magic-sparkles group-hover:rotate-12 transition-transform"></i> 
                        Consultar IA
                    </button>
                </div>
            </div>

            <div id="forecast-container" class="min-h-[250px] border border-gray-700/50 rounded-xl bg-gray-900/50 p-6 relative z-10">
                <div class="flex flex-col items-center justify-center py-16 text-gray-500">
                    <i class="fa-solid fa-wand-magic-sparkles text-5xl mb-4 opacity-30"></i>
                    <p class="text-lg">Selecione o mês na barra abaixo e clique no botão acima para despertar a IA.</p>
                </div>
            </div>
        </div>

        <div class="mt-4 bg-gray-800 rounded-xl p-4 flex flex-col md:flex-row justify-between items-center gap-4">
            <div id="previsao-months-bar" class="flex items-center justify-center gap-2 flex-wrap flex-1"></div>
            
            <div class="flex items-center gap-2 w-full md:w-auto">
                <label for="previsao-year-select" class="text-gray-400 font-semibold">Ano:</label>
                <select id="previsao-year-select" class="bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

    </div>
</main>

<main data-view-content="simulacao" class="p-4 sm:p-6 lg:p-10 hidden">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <h2 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
                    <i class="fa-solid fa-calculator text-indigo-500"></i> Simulação de Fatura
                </h2>
                <p class="text-gray-400 mt-2 text-sm md:text-base">Simule gastos futuros com base em parcelamentos e contas do mês atual.</p>
            </div>
        </div>

        <div class="bg-gray-800 rounded-xl p-4 flex flex-col md:flex-row justify-between items-center gap-4 border border-gray-700 shadow-lg">
            <div id="simulacao-months-bar" class="flex items-center justify-center gap-2 flex-wrap flex-1"></div>
            
            <div class="flex items-center gap-2 w-full md:w-auto">
                <label for="simulacao-year-select" class="text-gray-400 font-semibold">Ano:</label>
                <select id="simulacao-year-select" onchange="yearChanged(this.value)" class="bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
        </div>

        <div id="simulacao-summary-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <div class="fp-kpi-card border-l-4 !border-l-green-500">
                <div class="flex items-center justify-between text-xs font-semibold text-green-400 uppercase tracking-wider">
                    <span>Israel</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="simulacao-total-israel" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-[#c026d3]">
                <div class="flex items-center justify-between text-xs font-semibold text-[#c026d3] uppercase tracking-wider">
                    <span>Denise</span><i class="fa-solid fa-user"></i>
                </div>
                <p id="simulacao-total-denise" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-blue-500">
                <div class="flex items-center justify-between text-xs font-semibold text-blue-400 uppercase tracking-wider">
                    <span>Família</span><i class="fa-solid fa-people-roof"></i>
                </div>
                <p id="simulacao-total-familia" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
            <div class="fp-kpi-card border-l-4 !border-l-indigo-500">
                <div class="flex items-center justify-between text-xs font-semibold text-indigo-400 uppercase tracking-wider">
                    <span>Total Consolidado</span><i class="fa-solid fa-layer-group"></i>
                </div>
                <p id="simulacao-total-geral" class="text-xl md:text-2xl font-bold text-white mt-1.5">R$ 0,00</p>
            </div>
        </div>

        <div class="mt-6 flex flex-col md:flex-row gap-4 items-center fp-no-export">
             <div class="flex-1 w-full">
                <label for="simulacao-card-selector" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Cartão</label>
                <select id="simulacao-card-selector" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
            
            <div class="flex-1 w-full">
                <label for="simulacao-debtor-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Devedor</label>
                <select id="simulacao-debtor-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></select>
            </div>
            
            <div class="flex-1 w-full">
                <label for="simulacao-installment-filter" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Transações</label>
                <select id="simulacao-installment-filter" class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="todas">Todas</option>
                    <option value="parceladas">Somente Parceladas</option>
                    <option value="nao-parceladas">Somente Não Parceladas</option>
                </select>
            </div>

            <div class="flex-1 w-full">
                <label for="simulacao-search-input" class="text-gray-400 text-xs font-semibold uppercase tracking-wider">Pesquisar</label>
                <input type="text" id="simulacao-search-input" placeholder="Buscar estabelecimento..." class="w-full mt-1 bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
        </div>

        <div class="flex flex-col md:flex-row justify-between items-center mt-5 gap-4 fp-no-export">
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="fp-export-group" role="group" aria-label="Exportar Simulação">
                    <button type="button" onclick="window.exportSimulacaoToImage()" id="simulacao-export-image-btn" class="fp-export-btn fp-exp-img" title="Exportar Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="window.exportSimulacaoPDF()" id="simulacao-export-pdf-btn" class="fp-export-btn fp-exp-pdf" title="Exportar PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="window.exportSimulacaoExcel()" id="simulacao-export-excel-btn" class="fp-export-btn fp-exp-xls" title="Exportar Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>

                <button type="button" onclick="window.fpToggleAllSimulacaoSections()" class="fp-icon-btn text-xs" title="Expandir ou recolher todas as seções">
                    <i class="fa-solid fa-arrows-up-down text-indigo-400"></i>
                    <span>Expandir / Recolher Tudo</span>
                </button>
            </div>

            <div class="flex items-center bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 shadow-sm">
                <input id="simulacao-split-familia-checkbox" type="checkbox" class="w-4 h-4 text-indigo-600 bg-gray-700 border-gray-600 rounded focus:ring-indigo-500 cursor-pointer">
                <label for="simulacao-split-familia-checkbox" class="ml-2 text-xs font-bold text-gray-300 cursor-pointer uppercase tracking-wider">Dividir gastos "Família"</label>
            </div>
        </div>

        <div class="mt-6 bg-gray-800 rounded-xl overflow-hidden border border-gray-700 shadow-2xl">
    <div class="overflow-x-auto">
        <table class="w-full text-left responsive-table desktop-table-fixed">
            <thead id="simulacao-transactions-table-head" class="whitespace-nowrap bg-gray-900 border-b border-gray-700">
                <tr>
                    <th class="px-6 py-4 font-bold text-gray-400 text-[10px] uppercase tracking-wider cursor-pointer sortable-header w-[15%]" data-sort="transaction_date">DATA <span class="sort-icon"></span></th>
                    <th class="px-6 py-4 font-bold text-gray-400 text-[10px] uppercase tracking-wider cursor-pointer sortable-header w-2/5" data-sort="establishment">ESTABELECIMENTO <span class="sort-icon"></span></th>
                    <th class="px-6 py-4 font-bold text-gray-400 text-[10px] uppercase tracking-wider cursor-pointer sortable-header w-1/6" data-sort="devedor">DEVEDOR <span class="sort-icon"></span></th>
                    <th class="px-6 py-4 font-bold text-gray-400 text-[10px] uppercase tracking-wider cursor-pointer sortable-header w-1/6" data-sort="details">PARCELA <span class="sort-icon"></span></th>
                    <th class="px-6 py-4 font-bold text-gray-400 text-[10px] uppercase tracking-wider text-right cursor-pointer sortable-header w-1/6" data-sort="amount">VALOR <span class="sort-icon"></span></th>
                </tr>
            </thead>
            
            <tbody class="bg-gray-800/80 border-b border-gray-700">
                <tr onclick="window.toggleSimulationSection('cards')" class="cursor-pointer hover:bg-indigo-900/20 transition-colors group">
                    <th colspan="5" class="px-6 py-3 bg-indigo-900/10">
                        <div class="flex justify-between items-center w-full">
                            <span class="text-xs font-bold text-indigo-400 uppercase tracking-widest flex items-center gap-2">
                                <i id="icon-cards" class="fa-solid fa-chevron-right transition-transform duration-300"></i>
                                <i class="fa-solid fa-credit-card"></i> Previsão de Cartões
                            </span>
                            <span id="simulacao-header-total-cards" class="text-white font-mono text-sm">R$ 0,00</span>
                        </div>
                    </th>
                </tr>
            </tbody>
            <tbody id="simulacao-cards-body" class="divide-y divide-gray-700/50 hidden"></tbody>

            <tbody class="bg-gray-800/80 border-t-4 border-b border-gray-700">
                <tr onclick="window.toggleSimulationSection('invoices')" class="cursor-pointer hover:bg-emerald-900/20 transition-colors group">
                    <th colspan="5" class="px-6 py-3 bg-emerald-900/10">
                        <div class="flex justify-between items-center w-full">
                            <span class="text-xs font-bold text-emerald-400 uppercase tracking-widest flex items-center gap-2">
                                <i id="icon-invoices" class="fa-solid fa-chevron-right transition-transform duration-300"></i>
                                <i class="fa-solid fa-file-invoice-dollar"></i> Faturas (Boletos)
                            </span>
                            <span id="simulacao-header-total-invoices" class="text-white font-mono text-sm">R$ 0,00</span>
                        </div>
                    </th>
                </tr>
            </tbody>
            <tbody id="simulacao-invoices-body" class="divide-y divide-gray-700/50 hidden"></tbody>

            <tbody class="bg-gray-800/80 border-t-4 border-b border-gray-700">
                <tr onclick="window.toggleSimulationSection('debits')" class="cursor-pointer hover:bg-amber-900/20 transition-colors group">
                    <th colspan="5" class="px-6 py-3 bg-amber-900/10">
                        <div class="flex justify-between items-center w-full">
                            <span class="text-xs font-bold text-amber-400 uppercase tracking-widest flex items-center gap-2">
                                <i id="icon-debits" class="fa-solid fa-chevron-right transition-transform duration-300"></i>
                                <i class="fa-solid fa-wallet"></i> Débito em Conta
                            </span>
                            <span id="simulacao-header-total-debits" class="text-white font-mono text-sm">R$ 0,00</span>
                        </div>
                    </th>
                </tr>
            </tbody>
            <tbody id="simulacao-debits-body" class="divide-y divide-gray-700/50 hidden"></tbody>
            
            <tfoot class="bg-gray-900/80 font-semibold text-sm border-t-2 border-gray-700">
    <tr class="hidden">
        <td id="simulacao-total-footer-cards">R$ 0,00</td>
        <td id="simulacao-total-footer-invoices">R$ 0,00</td>
        <td id="simulacao-total-footer-debits">R$ 0,00</td>
    </tr>
    <tr class="border-t-4 border-indigo-500/50 bg-indigo-900/20">
        <td colspan="4" class="px-6 py-5 text-right text-lg text-indigo-300 font-bold uppercase tracking-widest">Total Consolidado</td>
        <td id="simulacao-total-footer-consolidado" class="px-6 py-5 text-right text-xl text-white font-mono font-bold">R$ 0,00</td>
    </tr>
</tfoot>
        </table>
    </div>
</div>
    </div>
</main>
    </div>

    <div id="receipt-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50 p-4">
        <div id="receipt-modal-box" class="bg-gray-800 border border-gray-700 rounded-xl p-6 sm:p-8 max-w-md w-full transition-all duration-200 max-h-[90vh] flex flex-col">
            <h3 id="receipt-modal-title" class="text-xl font-bold text-white mb-2">Anexar Comprovante</h3>
            <p id="receipt-modal-desc" class="text-gray-400 mb-6 text-sm">Selecione o arquivo do comprovante.</p>
            
            <input type="file" id="receipt-file-input" class="w-full text-sm text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer" accept=".pdf,.jpg,.jpeg,.png">

            <!-- Área de Pré-Visualização -->
            <div id="receipt-preview-container" class="hidden mt-5 bg-gray-900 border border-gray-700 rounded-lg p-3 flex-1 overflow-auto">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Pré-Visualização</span>
                    <a id="receipt-preview-newtab" href="#" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 flex items-center gap-1">
                        <i class="fa-solid fa-up-right-from-square"></i> Abrir em nova aba
                    </a>
                </div>
                <div id="receipt-preview-content" class="flex items-center justify-center min-h-[260px]"></div>
            </div>

            <div class="flex flex-wrap justify-end gap-3 mt-6 pt-2">
                <button type="button" id="modal-preview-btn" disabled class="px-4 py-2 bg-sky-600 hover:bg-sky-700 disabled:bg-gray-700 disabled:text-gray-500 disabled:cursor-not-allowed rounded-lg text-white text-sm font-medium flex items-center gap-2 transition-colors mr-auto">
                    <i class="fa-solid fa-eye"></i> Pré-Visualizar
                </button>
                <button type="button" data-action="close-modal" class="px-4 py-2 bg-gray-600 hover:bg-gray-700 rounded-lg text-white text-sm font-medium">Cancelar</button>
                <button type="button" id="modal-upload-btn" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 rounded-lg text-white text-sm font-medium">Enviar</button>
            </div>
        </div>
    </div>

    <div id="budget-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-[60]">
        <div class="bg-gray-800 rounded-xl p-6 max-w-md w-full shadow-2xl max-h-[90vh] flex flex-col">
            <h3 class="text-xl font-bold text-white mb-4"><i class="fa-solid fa-sliders text-indigo-400"></i> Definir Orçamentos</h3>
            <p class="text-sm text-gray-400 mb-4">Deixe zerado (0) as categorias que não possuem limite mensal.</p>
            <div id="budget-inputs-container" class="space-y-3 overflow-y-auto flex-1 pr-2 custom-scrollbar">
            </div>
            <div class="flex justify-end gap-4 mt-6 pt-4 border-t border-gray-700">
                <button onclick="closeBudgetModal()" class="px-4 py-2 bg-gray-700 text-white rounded-lg hover:bg-gray-600">Cancelar</button>
                <button onclick="saveAllBudgets()" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-bold">Salvar Metas</button>
            </div>
        </div>
    </div> 
    <div id="confirm-delete-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
        <div class="bg-gray-800 rounded-xl p-8 max-w-md w-full">
            <h3 class="text-xl font-bold text-white mb-4">Confirmar Exclusão</h3>
            <p class="text-gray-400 mb-6">Você tem certeza que deseja apagar esta fatura? Esta ação não pode ser desfeita.</p>
            <div class="flex justify-end gap-4 mt-8">
                <button data-action="close-modal" class="px-4 py-2 bg-gray-600 hover:bg-gray-700 rounded-lg text-white">Cancelar</button>
                <button id="modal-delete-btn" class="px-4 py-2 bg-red-600 hover:bg-red-700 rounded-lg text-white">Apagar</button>
            </div>
        </div>
    </div>
    
    <!-- Sistema de Notificações Profissional -->
    <!-- Sistema de Notificações Profissional -->
    <div id="toast-container" class="fixed bottom-5 right-5 z-50 flex flex-col gap-3">
        <div id="toast" class="bg-gray-800 border border-gray-700 text-white px-6 py-3 rounded-lg shadow-xl transform translate-y-20 opacity-0 transition-all duration-300 ease-out flex items-center gap-3 min-w-[300px]">
            <i id="toast-icon" class="fa-solid fa-check-circle text-green-500"></i>
            <p id="toast-message" class="flex-1"></p>
            <button onclick="hideToast()" class="text-gray-400 hover:text-white transition-colors">
                <i class="fa-solid fa-times"></i>
            </button>
        </div>

        <!-- Notificações de Erro -->
        <div id="toast-error" class="bg-gray-800 border border-red-500/50 text-white px-6 py-3 rounded-lg shadow-xl transform translate-y-20 opacity-0 transition-all duration-300 ease-out flex items-center gap-3 min-w-[300px]">
            <i id="toast-error-icon" class="fa-solid fa-exclamation-circle text-red-500"></i>
            <p id="toast-error-message" class="flex-1"></p>
            <button onclick="hideToastError()" class="text-gray-400 hover:text-white transition-colors">
                <i class="fa-solid fa-times"></i>
            </button>
        </div>

        <!-- Notificações de Sucesso -->
        <div id="toast-success" class="bg-gray-800 border border-green-500/50 text-white px-6 py-3 rounded-lg shadow-xl transform translate-y-20 opacity-0 transition-all duration-300 ease-out flex items-center gap-3 min-w-[300px]">
            <i id="toast-success-icon" class="fa-solid fa-check-circle text-green-500"></i>
            <p id="toast-success-message" class="flex-1"></p>
            <button onclick="hideToastSuccess()" class="text-gray-400 hover:text-white transition-colors">
                <i class="fa-solid fa-times"></i>
            </button>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div id="loading-overlay" class="fixed inset-0 bg-black/80 backdrop-blur-sm z-50 flex items-center justify-center hidden">
        <div class="bg-gray-800 rounded-2xl p-8 shadow-2xl text-center">
            <div class="loader mx-auto mb-4"></div>
            <p id="loading-text" class="text-white font-medium">Carregando...</p>
        </div>
    </div>
<div id="full-report-modal" class="fixed inset-0 bg-black bg-opacity-80 flex items-center justify-center hidden z-50 p-4 transition-opacity duration-300">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-xl p-6 md:p-8 max-w-4xl w-full max-h-[90vh] overflow-y-auto relative text-gray-300">
        
        <div class="flex justify-between items-center mb-6 border-b border-gray-700 pb-4">
            <h2 class="text-2xl md:text-3xl font-bold text-white">Relatório Financeiro Completo</h2>
            <button id="close-report-modal-btn" class="text-gray-400 hover:text-white text-3xl font-bold leading-none">&times;</button>
        </div>
        
        <div id="full-report-content" class="space-y-8">
            </div>
    </div>
</div>
<script>
        // Sistema de Loading
        const loadingOverlay = document.getElementById('loading-overlay');
        const loadingText = document.getElementById('loading-text');

        function showLoading(message = 'Carregando...') {
            loadingText.textContent = message;
            loadingOverlay.classList.remove('hidden');
            loadingOverlay.classList.add('animate-fade-in');
        }

        function hideLoading() {
            loadingOverlay.classList.add('hidden');
            loadingOverlay.classList.remove('animate-fade-in');
        }

        // Sistema de Notificações
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            const toastMessage = document.getElementById('toast-message');
            const toastIcon = document.getElementById('toast-icon');

            toastMessage.textContent = message;

            // Limpar classes anteriores
            toast.classList.remove('translate-y-20', 'opacity-0');

            // Configurar ícone e cor
            if (type === 'error') {
                toast.classList.add('border-red-500');
                toastIcon.className = 'fa-solid fa-exclamation-circle text-red-500';
            } else if (type === 'success') {
                toast.classList.add('border-green-500');
                toastIcon.className = 'fa-solid fa-check-circle text-green-500';
            } else {
                toast.classList.add('border-gray-500');
                toastIcon.className = 'fa-solid fa-info-circle text-blue-500';
            }

            // Ocultar após 4 segundos
            setTimeout(() => {
                hideToast();
            }, 4000);
        }

        function hideToast() {
            const toast = document.getElementById('toast');
            toast.classList.add('translate-y-20', 'opacity-0');
        }

        function showToastError(message) {
            const toast = document.getElementById('toast-error');
            const toastMessage = document.getElementById('toast-error-message');
            const toastIcon = document.getElementById('toast-error-icon');

            toastMessage.textContent = message;
            toast.classList.remove('translate-y-20', 'opacity-0');
            toast.classList.add('border-red-500');

            setTimeout(() => {
                hideToastError();
            }, 4000);
        }

        function hideToastError() {
            const toast = document.getElementById('toast-error');
            toast.classList.add('translate-y-20', 'opacity-0');
        }

        function showToastSuccess(message) {
            const toast = document.getElementById('toast-success');
            const toastMessage = document.getElementById('toast-success-message');
            const toastIcon = document.getElementById('toast-success-icon');

            toastMessage.textContent = message;
            toast.classList.remove('translate-y-20', 'opacity-0');
            toast.classList.add('border-green-500');

            setTimeout(() => {
                hideToastSuccess();
            }, 4000);
        }

        function hideToastSuccess() {
            const toast = document.getElementById('toast-success');
            toast.classList.add('translate-y-20', 'opacity-0');
        }

    window.simulacaoTransactionsData = { cards: [], invoices: [], debits: [] };
    window.currentYear = new Date().getFullYear();
    window.currentMonth = new Date().getMonth() + 1;
    document.addEventListener('DOMContentLoaded', () => {
        // State
        let invoicesData = [];
        let visibleInvoiceIds = [];
        let currentInvoiceId = null;
        let currentYear = new Date().getFullYear();
        let currentMonth = new Date().getMonth() + 1;
        let cardSortColumn = 'transaction_date';
        let cardSortDirection = 'asc';
        let cardsData = [];
        let transactionsData = [];
        let accountTransactionsData = [];
        let revenuesData = [];
        let expensesData = [];
        let loansData = [];
        let categoriesData = [];
        let isCardSplitEnabled = false;
        let isAccountSplitEnabled = false;
        let isAnalyticsSplitEnabled = false;
        let invoiceStatusFilter = 'all';
        let invoiceDebtorFilterVal = '';
        let revenueStatusFilter = 'all';
        let expenseStatusFilter = 'all';
        let loanStatusFilter = 'all';
        let accountStatusFilter = 'all';

        // Estado reativo global para o motor de exportação executiva (FPExport)
        window.FPState = {
            get year() { return currentYear; },
            get month() { return currentMonth; },
            get invoices() { return getFilteredInvoicesData(); },
            get allInvoices() { return invoicesData; },
            get cards() { return cardsData; },
            get cardTransactions() { return getFilteredCardData(); },
            get accountTransactions() { return window.getFilteredAccountData ? window.getFilteredAccountData() : (window.accountTransactionsData || []); },
            get revenues() { return window.getFilteredRevenuesData ? window.getFilteredRevenuesData() : revenuesData; },
            get expenses() { return window.getFilteredExpensesData ? window.getFilteredExpensesData() : expensesData; },
            get loans() { return window.getFilteredLoansData ? window.getFilteredLoansData() : loansData; },
            get analytics() { return currentAnalyticsData; },
        };
 
        // --- DOM Elements ---
        const views = document.querySelectorAll('[data-view-content]');
        const navLinks = document.querySelectorAll('#sidebar nav a[data-view]');
        const invoiceTableBody = document.getElementById('invoice-table-body');
        const invoiceDebtorFilter = document.getElementById('invoice-debtor-filter');
        const invoiceClearFiltersBtn = document.getElementById('invoice-clear-filters-btn');
        const yearSelect = document.getElementById('year-select');
        const searchInput = document.getElementById('search-input');
        const monthsBar = document.getElementById('months-bar');
        const toast = document.getElementById('toast');
        const toastMessage = document.getElementById('toast-message');
        const receiptModal = document.getElementById('receipt-modal');
        const confirmDeleteModal = document.getElementById('confirm-delete-modal');
        const debtorModal = document.getElementById('debtor-modal');
        const actionsMenu = document.getElementById('actions-menu');
        const actionsMenuContent = document.getElementById('actions-menu-content');
        const analyticsMonthsBar = document.getElementById('analytics-months-bar');
        const analyticsYearSelect = document.getElementById('analytics-year-select');
        const analyticsReport = document.getElementById('analytics-report');
        const cardSelector = document.getElementById('card-selector');
        const cardsSearchInput = document.getElementById('cards-search-input');
        const cardsMonthsBar = document.getElementById('cards-months-bar');
        const cardsYearSelect = document.getElementById('cards-year-select');
        const transactionsTableBody = document.getElementById('transactions-table-body');
        const transactionsTableHead = document.getElementById('transactions-table-head');
        const showAddTransactionBtn = document.getElementById('show-add-transaction-btn');
        const debtorFilter = document.getElementById('debtor-filter');
        const infoFilter = document.getElementById('info-filter');
        const splitFamilia = typeof isCardSplitEnabled !== 'undefined' ? isCardSplitEnabled : false;
        const debtorOptionsContainer = document.getElementById('debtor-options-container');

        // --- Elementos da tela de Debug ---
        const cardSelector1 = document.getElementById('card-selector-1');
        const cardSelector2 = document.getElementById('card-selector-2');
        const debugMonthsBar = document.getElementById('debug-months-bar');
        const debugYearSelect = document.getElementById('debug-year-select');
        const comparisonTableBody = document.getElementById('comparison-table-body');
        const totalCard1 = document.getElementById('total-card-1');
        const totalCard2 = document.getElementById('total-card-2');


        // --- Elementos do Menu Responsivo ---
        const sidebar = document.getElementById('sidebar');
        const openMenuBtn = document.getElementById('open-menu-btn');
        const closeMenuBtn = document.getElementById('close-menu-btn');
        const mobileMenuOverlay = document.getElementById('mobile-menu-overlay');
        const mobileHeaderTitle = document.getElementById('mobile-header-title');

        // --- Lógica do Menu Responsivo ---
        const openMenu = () => {
            sidebar.classList.remove('-translate-x-full');
            mobileMenuOverlay.classList.remove('hidden');
        };

        const closeMenu = () => {
            sidebar.classList.add('-translate-x-full');
            mobileMenuOverlay.classList.add('hidden');
        };

        openMenuBtn.addEventListener('click', openMenu);
        closeMenuBtn.addEventListener('click', closeMenu);
        mobileMenuOverlay.addEventListener('click', closeMenu);
        
        window.addEventListener('keydown', (event) => {
            if (!confirmDeleteModal.classList.contains('hidden') && event.key === 'Enter') {
                event.preventDefault();
                document.getElementById('modal-delete-btn').click();
            }
        });

function setActiveMenu(view) {
    document.querySelectorAll('.menu-item').forEach(item => {
        item.classList.remove('active');
    });

    const activeItem = document.querySelector(`.menu-item[data-view="${view}"]`);
    if (activeItem) {
        activeItem.classList.add('active');
    }
}

// ADICIONE ESTA NOVA FUNÇÃO
function populateInfoFilter() {
    if (!infoFilter) return;
    const savedValue = infoFilter.value;
    infoFilter.innerHTML = '<option value="">Todas as Descrições</option>';

    // Extrai descrições únicas e não vazias das transações atuais
    const descriptions = [...new Set(transactionsData.map(t => t.description).filter(d => d && d.trim() !== ''))];
    descriptions.sort();

    descriptions.forEach(desc => {
        const option = document.createElement('option');
        option.value = desc;
        option.textContent = desc;
        infoFilter.appendChild(option);
    });

    // Restaura a seleção anterior, se ainda existir na lista
    infoFilter.value = savedValue;
}
   
// Substitua o código JavaScript anterior da função openActionsMenu(button)
function openActionsMenu(button) {
    const id = button.dataset.id;
    const invoice = invoicesData.find(inv => inv.id == id);
    if (!invoice) return;

    // Preenche o conteúdo do menu
    let content = `<a href="#" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem" data-action="attach-receipt" data-id="${invoice.id}">Anexar Comprovante</a>`;
    
    // NOVO: Adiciona a opção de Anexar Boleto
    content += `<a href="#" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem" data-action="attach-boleto" data-id="${invoice.id}">Anexar Boleto</a>`;

    // NOVO: Adiciona a opção de Anexar Fatura
    content += `<a href="#" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem" data-action="attach-fatura" data-id="${invoice.id}">Anexar Fatura</a>`;
    
    if (invoice.file_path) {
        content += `<a href="${invoice.file_path.replace('../', '')}" target="_blank" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem">Baixar Fatura</a>`;
    }
    if (invoice.receipt_path) {
        content += `<a href="${invoice.receipt_path.replace('../', '')}" target="_blank" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem">Baixar Comprovante</a>`;
    }
    // NOVO: Adiciona a opção de Baixar Boleto
    if (invoice.boleto_path) {
        content += `<a href="${invoice.boleto_path.replace('../', '')}" target="_blank" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-600" role="menuitem">Baixar Boleto</a>`;
    }
    
    content += `<div class="border-t border-gray-600 my-1"></div>`;
    content += `<a href="#" class="block px-4 py-2 text-sm text-red-400 hover:bg-gray-600 hover:text-red-300" role="menuitem" data-action="delete-invoice" data-id="${invoice.id}">Apagar Fatura</a>`;
    
    actionsMenuContent.innerHTML = content;
    actionsMenu.classList.remove('hidden'); // Torna o menu visível para que sua altura possa ser medida

    // Pega as dimensões e posições necessárias
    const rect = button.getBoundingClientRect();
    const menuHeight = actionsMenu.offsetHeight;
    const windowHeight = window.innerHeight;

    // Lógica de posicionamento corrigida para 'position: fixed'
    // As posições são relativas à janela visível, então NÃO se deve somar a rolagem (window.scrollY)
    if (rect.bottom + menuHeight > windowHeight) {
        // Se não há espaço abaixo, posiciona o menu ACIMA do botão
        actionsMenu.style.top = `${rect.top - menuHeight}px`;
    } else {
        // Se há espaço, posiciona o menu ABAIXO do botão
        actionsMenu.style.top = `${rect.bottom}px`;
    }

    // A lógica para a posição horizontal permanece a mesma
    actionsMenu.style.left = `${rect.right - actionsMenu.offsetWidth}px`;
}

        function closeActionsMenu() {
            if (!actionsMenu.classList.contains('hidden')) {
                actionsMenu.classList.add('hidden');
            }
        }
        
        async function apiCall(action, options = {}) {
            const { method = 'GET', body = null, params = {} } = options;
            let finalBody = body;
            const url = new URL(window.location.origin + '/includes/api.php');
            
            if (method === 'POST' && body && !(body instanceof FormData)) {
                finalBody = new FormData();
                for(const key in body) { finalBody.append(key, body[key]); }
            }
             if (finalBody instanceof FormData) { finalBody.append('action', action); } 
             else { url.searchParams.append('action', action); }

            for (const key in params) { url.searchParams.append(key, params[key]); }

            try {
                const response = await fetch(url, { method, body: finalBody });
                if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                const contentType = response.headers.get("content-type");
                if (contentType?.includes("application/json")) {
                    return response.json();
                } else {
                    const text = await response.text();
                    console.error("Server Error Response:", text);
                    throw new Error('Erro no servidor. A resposta não é um JSON válido.');
                }
            } catch (error) {
                console.error('API Call failed:', error);
                showToast(error.message, 'error');
                return { success: false, message: error.message };
            }
        }
        
        let toastTimeout;
        function showToast(message, type = 'success') {
            clearTimeout(toastTimeout);
            toastMessage.textContent = message;
            const toastIcon = document.getElementById('toast-icon');
            toast.classList.remove('border-green-500', 'border-red-500', 'border-blue-500', 'border-gray-500');
            if (type === 'error') {
                toast.classList.add('border-red-500');
                if (toastIcon) toastIcon.className = 'fa-solid fa-exclamation-circle text-red-500';
            } else if (type === 'info') {
                toast.classList.add('border-blue-500');
                if (toastIcon) toastIcon.className = 'fa-solid fa-info-circle text-blue-500';
            } else {
                toast.classList.add('border-green-500');
                if (toastIcon) toastIcon.className = 'fa-solid fa-check-circle text-green-500';
            }
            toast.classList.remove('translate-y-20', 'opacity-0');
            toastTimeout = setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 4000);
        }

        let currentAnalyticsData = {}; // Variável para armazenar os dados da análise

        function switchView(viewName) {
            if (!viewName) return;
            views.forEach(view => view.classList.toggle('hidden', view.dataset.viewContent !== viewName));
            navLinks.forEach(link => {
                const isActive = link.dataset.view === viewName;
                link.classList.toggle('active', isActive);
                link.classList.toggle('bg-indigo-600', isActive);
                link.classList.toggle('text-white', isActive);
                link.classList.toggle('text-gray-400', !isActive);
            });
            setActiveMenu(viewName);
            if (typeof window.fpSyncViewChrome === 'function') {
                window.fpSyncViewChrome(viewName);
            }

            closeMenu();

if (viewName === 'invoices') {
                populateInvoiceFilters();
                fetchInvoices();
            } else if (viewName === 'analytics') {
                populateAnalyticsFilters();
                fetchAnalyticsData();
            } else if (viewName === 'settings') {
                fetchSettings();
                fetchCards();
            } else if (viewName === 'cards') {
                // --- INICIO CORREÇÃO DATA ---
                const now = new Date();
                currentYear = now.getFullYear();
                currentMonth = now.getMonth() + 1;
                // --- FIM CORREÇÃO DATA ---

                fetchCards().then(() => {
                    populateCardSelector(cardSelector, true);
                    populateCardFilters(); 
                    fetchCardTransactions(); 
                    populateDebtorFilter(); 
                });
            } else if (viewName === 'account') {
                populateAccountFilters();
                fetchAccountTransactions();
                populateDebtorFilter('account-debtor-filter');
            } else if (viewName === 'revenues') { 
                populateRevenueFilters();
                fetchRevenues();
                populateDebtorFilter('receitas-debtor-filter');
            } else if (viewName === 'expenses') { 
                populateExpenseFilters();
                fetchExpenses();
                populateDebtorFilter('despesas-debtor-filter');
            } else if (viewName === 'loans') {
                populateLoanFilters();
                fetchLoans();
            } else if (viewName === 'debug') {
                fetchCards().then(() => {
                    populateCardSelector(cardSelector1);
                    populateCardSelector(cardSelector2);
                    populateDebugFilters();
                    fetchComparisonData();
                });
            } else if (viewName === 'attachments') {
                fetchAttachments();
            } else if (viewName === 'backup') {
                checkLastBackup();
            } else if (viewName === 'previsao') {
                populatePrevisaoFilters();
            } else if (viewName === 'simulacao') {
                window.simulacaoToggleState = { cards: false, invoices: false, debits: false };
                const sMonthsBar = document.getElementById('simulacao-months-bar');
                const sYearSelect = document.getElementById('simulacao-year-select');
                
                // Função que roda ao clicar em um mês da Simulação
                const sMonthCallback = (m) => {
                    window.currentMonth = m; // Atualiza a variável global
                    populateMonthsBar(sMonthsBar, window.currentMonth, sMonthCallback);
                    // Chama a busca garantindo que ela use o novo mês
                    window.fetchSimulacaoTransactions();
                };

                // Função que roda ao trocar o ano da Simulação
                const sYearCallback = () => {
                    window.currentYear = parseInt(sYearSelect.value);
                    window.fetchSimulacaoTransactions();
                };

                if (sMonthsBar) populateMonthsBar(sMonthsBar, window.currentMonth, sMonthCallback);
                if (sYearSelect) populateYearSelect(sYearSelect, window.currentYear, sYearCallback);
                
                if (typeof populateDebtorFilter === 'function') populateDebtorFilter('simulacao-debtor-filter');
                
                // Busca os cartões e depois os dados da simulação
                if (typeof fetchCards === 'function') {
                    fetchCards().then(() => {
                        if (typeof populateCardSelector === 'function') {
                            populateCardSelector(document.getElementById('simulacao-card-selector'), true);
                        }
                        window.fetchSimulacaoTransactions();
                    });
                }
            }
 }
    async function checkLastBackup() {
        const downloadBtn = document.getElementById('download-backup-btn');
        const restoreBtn = document.getElementById('restore-backup-btn');

        window.fpRenderBackupStatus({ state: 'loading' });
        const result = await apiCall('get_last_backup');
        if (result.success && result.exists) {
            downloadBtn.disabled = false;
            restoreBtn.disabled = false;
            downloadBtn.dataset.path = result.file_path;
            window.fpRenderBackupStatus({
                state: 'ok',
                fileName: result.file_name,
                size: result.file_size,
                createdAt: result.created_at || null
            });
        } else {
            downloadBtn.disabled = true;
            restoreBtn.disabled = true;
            window.fpRenderBackupStatus({ state: 'none' });
        }
    }

function formatDate(dateString) {
            if (!dateString || dateString.startsWith('0000')) return 'N/A';
            const date = new Date(dateString + 'T00:00:00');
            return date.toLocaleDateString('pt-BR');
        }
        function formatCurrency(value) {
            return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);
        }

        function populateYearSelect(selectElement, yearToSelect, callback, includeAllOption = false) {
            const startYear = new Date().getFullYear() - 5;
            const endYear = new Date().getFullYear() + 1;
            selectElement.innerHTML = '';

            if (includeAllOption) {
                const allOption = document.createElement('option');
                allOption.value = 'all';
                allOption.textContent = 'Todos';
                selectElement.appendChild(allOption);
            }

            for (let year = endYear; year >= startYear; year--) {
                const option = document.createElement('option');
                option.value = year;
                option.textContent = year;
                selectElement.appendChild(option);
            }
            selectElement.value = yearToSelect;
            selectElement.removeEventListener('change', callback);
            selectElement.addEventListener('change', callback);
        }
        
        function populateMonthsBar(barElement, monthToSelect, callback) {
            const months = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
            barElement.innerHTML = '';
            months.forEach((month, index) => {
                const monthIndex = index + 1;
                const button = document.createElement('button');
                button.textContent = month;
                // Aplica a classe base, a classe de cor específica do mês, e a classe 'active' se for o mês selecionado
                button.className = `month-button month-color-${monthIndex} text-sm font-medium ${monthIndex === monthToSelect ? 'active' : ''}`;
                button.addEventListener('click', () => callback(monthIndex));
                barElement.appendChild(button);
            });
        }
        
// NOVO: Funções para a tela de Empréstimos (Loans)

function populateLoanFilters() {
    const yearSelect = document.getElementById('loans-year-select');
    const monthsBar = document.getElementById('loans-months-bar');

    populateYearSelect(yearSelect, currentYear, () => { 
        currentYear = yearSelect.value; 
        fetchLoans(); 
    });
    populateMonthsBar(monthsBar, currentMonth, (month) => { 
        currentMonth = month; 
        populateLoanFilters(); 
        fetchLoans(); 
    });
    document.getElementById('loans-search-input').addEventListener('input', renderLoans);
}

async function fetchLoans() {
    toggleAddLoanRow(false); 
    const result = await apiCall('get_loans', { params: { year: currentYear, month: currentMonth } });
    if (result.success) {
        loansData = result.loans;
        renderLoans();
    }
}

        function populateInvoiceFilters() {
            populateYearSelect(yearSelect, currentYear, () => {
                currentYear = parseInt(yearSelect.value);
                fetchInvoices();
            });
            populateMonthsBar(monthsBar, currentMonth, (monthIndex) => {
                currentMonth = monthIndex;
                populateInvoiceFilters();
                fetchInvoices();
            });
        }

        function populateAnalyticsFilters() {
            const yearChanged = () => {
                const selectedValue = analyticsYearSelect.value;
                if (selectedValue === 'all') {
                    openFullReportModal();
                } else {
                    currentYear = parseInt(selectedValue);
                    fetchAnalyticsData();
                }
            };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                if (analyticsYearSelect.value === 'all') {
                    analyticsYearSelect.value = currentYear;
                }
                populateAnalyticsFilters();
                fetchAnalyticsData();
            };
            populateYearSelect(analyticsYearSelect, analyticsYearSelect.value || currentYear, yearChanged, true); 
            populateMonthsBar(analyticsMonthsBar, currentMonth, monthChanged);
        }
        
        // ======================= ORDENAÇÃO DE FATURAS =======================
        let invoiceSortColumn = 'invoice_date';
        let invoiceSortDirection = 'asc';

        function sortInvoices() {
            invoicesData.sort((a, b) => {
                const valA = a[invoiceSortColumn];
                const valB = b[invoiceSortColumn];
                let comparison = 0;

                if (invoiceSortColumn === 'amount') {
                    comparison = parseFloat(valA || 0) - parseFloat(valB || 0);
                } else if (invoiceSortColumn === 'invoice_date' || invoiceSortColumn === 'payment_date') {
                    const dateA = valA ? new Date(valA) : new Date('1970-01-01');
                    const dateB = valB ? new Date(valB) : new Date('1970-01-01');
                    comparison = dateA - dateB;
                } else {
                    comparison = (valA || '').localeCompare(valB || '', 'pt-BR', { sensitivity: 'base' });
                }
                return invoiceSortDirection === 'asc' ? comparison : -comparison;
            });
        }

        function updateInvoiceSortIcons() {
            document.querySelectorAll('#invoices-table-head .sortable-header-invoice').forEach(header => {
                const icon = header.querySelector('.sort-icon-invoice');
                if (!icon) return;
                if (header.dataset.sort === invoiceSortColumn) {
                    icon.className = `sort-icon-invoice fas ml-1 ${invoiceSortDirection === 'asc' ? 'fa-sort-up text-white' : 'fa-sort-down text-white'}`;
                } else {
                    icon.className = 'sort-icon-invoice fa-solid fa-sort ml-1 text-gray-600'; 
                }
            });
        }

        // Ouve os cliques nos títulos das colunas de Faturas
        document.addEventListener('click', (e) => {
            const header = e.target.closest('#invoices-table-head .sortable-header-invoice');
            if (!header) return;
            
            const newSortColumn = header.dataset.sort;
            if (invoiceSortColumn === newSortColumn) {
                invoiceSortDirection = invoiceSortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                invoiceSortColumn = newSortColumn;
                invoiceSortDirection = 'asc';
            }
            
            sortInvoices();
            renderInvoices();
            updateInvoiceSortIcons();
        });


async function fetchDefaultReminders() {
            const result = await apiCall('get_default_reminders');
            if(result.success) {
                const container = document.getElementById('reminder-cards-container');
                container.innerHTML = '';
                result.reminders.forEach(r => {
                    container.insertAdjacentHTML('beforeend', `
                        <div class="reminder-card bg-gray-800/50 rounded-lg p-2 flex flex-col items-center justify-center aspect-square transition-transform hover:scale-105 cursor-pointer" data-name="${r.name}">
                            <i class="${r.icon} text-blue-400 text-xl mb-1.5"></i>
                            <span class="text-gray-300 text-[11px] font-medium leading-tight line-clamp-2">${r.name}</span>
                        </div>
                    `);
                });
            }
        }
        
        // Função original de carregamento (agora com a ordenação acoplada)
        async function fetchInvoices() {
            // 1. Primeiro cria os cards dinâmicos na tela
            await fetchDefaultReminders(); 
            
            // 2. Busca as faturas
            const data = await apiCall('get_invoices', { params: { year: currentYear, month: currentMonth } });
            if (data?.success) {
                invoicesData = data.invoices;
                sortInvoices();
                renderInvoices();
                updateInvoiceSortIcons();
                // 3. Aplica a cor verde/amarela nos cards recém-criados
                fetchAndApplyReminderStatus(); 
            }
        }
        
// NOVO: Função para renderizar a tabela de Empréstimos
window.getFilteredLoansData = function() {
    const searchTerm = (document.getElementById('loans-search-input')?.value || '').toLowerCase();
    return loansData.filter(l => {
        const matchSearch = !searchTerm || (l.description && l.description.toLowerCase().includes(searchTerm));
        const matchStatus = loanStatusFilter === 'all' || (l.status || '').toLowerCase() === loanStatusFilter;
        return matchSearch && matchStatus;
    });
};

function renderLoans() {
    const tableBody = document.getElementById('loans-table-body');
    const searchTerm = (document.getElementById('loans-search-input')?.value || '').toLowerCase();

    // KPIs em tempo real
    const baseLoans = loansData.filter(l => !searchTerm || (l.description && l.description.toLowerCase().includes(searchTerm)));
    let sumActive = 0, sumPaid = 0, sumOverdue = 0, sumTotal = 0;
    baseLoans.forEach(l => {
        const v = parseFloat(l.amount || 0);
        const st = (l.status || '').toLowerCase();
        sumTotal += v;
        if (st === 'pago') sumPaid += v;
        else if (st === 'atrasado') sumOverdue += v;
        else sumActive += v;
    });
    const setLoanKpi = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
    setLoanKpi('loan-kpi-active', formatCurrency(sumActive));
    setLoanKpi('loan-kpi-paid', formatCurrency(sumPaid));
    setLoanKpi('loan-kpi-overdue', formatCurrency(sumOverdue));
    setLoanKpi('loan-kpi-total', formatCurrency(sumTotal));
    setLoanKpi('loan-kpi-count', `${baseLoans.length} ${baseLoans.length === 1 ? 'registro' : 'registros'}`);

    let filteredData = window.getFilteredLoansData();
    const filteredSum = filteredData.reduce((s, l) => s + parseFloat(l.amount || 0), 0);
    setLoanKpi('loans-total-footer', formatCurrency(filteredSum));

    const isAddRowVisible = tableBody.querySelector('#add-loan-row') && !tableBody.querySelector('#add-loan-row').classList.contains('hidden');
    tableBody.innerHTML = '';
    if (isAddRowVisible) {
        tableBody.innerHTML = '<tr id="add-loan-row"></tr>';
        toggleAddLoanRow(true);
    } else {
        tableBody.innerHTML = '<tr id="add-loan-row" class="hidden"></tr>';
    }

    if (filteredData.length === 0 && !isAddRowVisible) {
        tableBody.innerHTML += `<tr><td colspan="8" class="text-center py-16 text-gray-500">Nenhum empréstimo encontrado.</td></tr>`;
        return;
    }

    filteredData.forEach(l => {
        const row = document.createElement('tr');
        row.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-800 last:border-b-0';
        
        const statusClass = `status-${l.status.replace(' ', '-').toLowerCase()}`;

        row.innerHTML = `
            <td data-label="Data" class="px-6 py-5 whitespace-nowrap editable-field-loan cursor-pointer" data-id="${l.id}" data-field="loan_date"><span>${formatDate(l.loan_date)}</span></td>
            <td data-label="Descrição" class="px-6 py-5 editable-field-loan cursor-pointer" data-id="${l.id}" data-field="description"><span class="main-info font-medium text-white">${l.description}</span></td>
            <td data-label="Emprestou" class="px-6 py-5 whitespace-nowrap editable-field-loan cursor-pointer" data-id="${l.id}" data-field="lender"><span>${l.lender || 'N/A'}</span></td>
            <td data-label="Pegou Emp." class="px-6 py-5 whitespace-nowrap editable-field-loan cursor-pointer" data-id="${l.id}" data-field="borrower"><span>${l.borrower || 'N/A'}</span></td>
            <td data-label="Vencimento" class="px-6 py-5 whitespace-nowrap text-gray-400 editable-field-loan cursor-pointer" data-id="${l.id}" data-field="due_date"><span>${formatDate(l.due_date)}</span></td>
            <td data-label="Valor" class="px-6 py-5 whitespace-nowrap text-right editable-field-loan cursor-pointer" data-id="${l.id}" data-field="amount"><span class="main-info text-white font-semibold">${formatCurrency(l.amount)}</span></td>
            <td data-label="Status" class="px-6 py-5 whitespace-nowrap text-center">
                <div class="select-wrapper">
                    <select class="status-select status-select-${l.status.replace(' ', '-').toLowerCase()} loan-status-select" data-id="${l.id}">
                        <option value="ativo" ${l.status === 'ativo' ? 'selected' : ''} class="status-select-ativo">Ativo</option>
                        <option value="pago" ${l.status === 'pago' ? 'selected' : ''} class="status-select-pago">Pago</option>
                        <option value="atrasado" ${l.status === 'atrasado' ? 'selected' : ''} class="status-select-atrasado">Atrasado</option>
                    </select>
                </div>
            </td>
            <td class="actions-cell px-6 py-5 text-center">
                <div class="flex items-center justify-center gap-2">
                    ${l.receipt_path 
                        ? `<a href="${l.receipt_path.replace('../', '')}" target="_blank" class="p-2 rounded-md text-gray-500 hover:text-blue-400" title="Baixar Comprovante"><i class="fa-solid fa-download"></i></a>`
                        : `<button class="p-2 rounded-md text-gray-500 hover:text-green-400" data-action="upload-loan-receipt" data-id="${l.id}" title="Anexar Comprovante"><i class="fa-solid fa-paperclip"></i></button>`
                    }
                    <button class="p-2 rounded-md text-gray-500 hover:text-red-500" data-action="delete-loan" data-id="${l.id}" title="Apagar"><i class="fa-solid fa-trash-can"></i></button>
                </div>
            </td>
        `;
        tableBody.appendChild(row);
    });
}

function renderInvoices() {
            const searchTerm = searchInput.value.toLowerCase();

            // Contadores por status (baseados no mês atual + busca + devedor)
            const baseList = invoicesData.filter(inv => {
                const matchSearch = !searchTerm || (inv.vendor && inv.vendor.toLowerCase().includes(searchTerm));
                let matchDebtor = true;
                if (invoiceDebtorFilterVal === '__none__') {
                    matchDebtor = !inv.devedor || inv.devedor.trim() === '';
                } else if (invoiceDebtorFilterVal) {
                    matchDebtor = (inv.devedor || '') === invoiceDebtorFilterVal;
                }
                return matchSearch && matchDebtor;
            });

            // Atualiza contadores das pílulas e KPIs em tempo real
            const counts = { all: baseList.length, pago: 0, pendente: 0, 'a-vencer': 0, vencido: 0 };
            let sumPaid = 0, sumPending = 0, sumOverdue = 0, sumAll = 0;
            let cntPaid = 0, cntPending = 0, cntOverdue = 0;

            baseList.forEach(inv => {
                const st = (inv.status || '').toLowerCase();
                const amt = inv.devedor !== 'Ignorar' ? parseFloat(inv.amount || 0) : 0;
                if (counts[st] !== undefined) counts[st]++;
                sumAll += amt;
                if (st === 'pago') { sumPaid += amt; cntPaid++; }
                else if (st === 'vencido') { sumOverdue += amt; cntOverdue++; }
                else { sumPending += amt; cntPending++; }
            });

            const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
            setTxt('pill-count-all', counts.all);
            setTxt('pill-count-pago', counts.pago);
            setTxt('pill-count-pendente', counts.pendente);
            setTxt('pill-count-a-vencer', counts['a-vencer']);
            setTxt('pill-count-vencido', counts.vencido);

            setTxt('inv-kpi-paid', formatCurrency(sumPaid));
            setTxt('inv-kpi-paid-count', `${cntPaid} ${cntPaid === 1 ? 'fatura' : 'faturas'}`);
            setTxt('inv-kpi-pending', formatCurrency(sumPending));
            setTxt('inv-kpi-pending-count', `${cntPending} ${cntPending === 1 ? 'fatura' : 'faturas'}`);
            setTxt('inv-kpi-overdue', formatCurrency(sumOverdue));
            setTxt('inv-kpi-overdue-count', `${cntOverdue} ${cntOverdue === 1 ? 'fatura' : 'faturas'}`);

            const pctPaid = sumAll > 0 ? Math.min(100, Math.round((sumPaid / sumAll) * 100)) : 0;
            setTxt('inv-kpi-progress', `${pctPaid}%`);
            const progBar = document.getElementById('inv-kpi-progress-bar');
            if (progBar) progBar.style.width = `${pctPaid}%`;

            // Mostra ou oculta botão "Limpar filtros"
            if (invoiceClearFiltersBtn) {
                const hasFilter = invoiceStatusFilter !== 'all' || invoiceDebtorFilterVal !== '' || searchTerm !== '';
                invoiceClearFiltersBtn.classList.toggle('hidden', !hasFilter);
            }

            const filteredInvoices = baseList.filter(inv => {
                if (invoiceStatusFilter === 'all') return true;
                return (inv.status || '').toLowerCase() === invoiceStatusFilter;
            });
            visibleInvoiceIds = filteredInvoices.map(inv => inv.id);

            const totalAmount = filteredInvoices.reduce((sum, inv) => inv.devedor !== 'Ignorar' ? sum + parseFloat(inv.amount) : sum, 0);
            document.getElementById('total-amount-footer').textContent = formatCurrency(totalAmount);

            invoiceTableBody.innerHTML = '';
            if (filteredInvoices.length === 0) {
                invoiceTableBody.innerHTML = `<tr><td colspan="7" class="text-center py-16 text-gray-500">Nenhuma fatura encontrada.</td></tr>`;
                return;
            }

            filteredInvoices.forEach(invoice => {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-700/50';
                
                const debtorText = invoice.devedor || 'Definir';
                const debtorClass = invoice.devedor ? `debtor-${invoice.devedor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
                const devedorTag = `<span class="debtor-tag ${debtorClass}">${debtorText}</span>`;

                const statusClass = `status-${invoice.status.replace(' ', '-').toLowerCase()}`;
                const statusText = invoice.status.replace('-', ' ').replace(/\b\w/g, c => c.toUpperCase());

                let attachBadges = '';
                if (invoice.file_path) attachBadges += `<a href="${invoice.file_path.replace('../', '')}" target="_blank" onclick="event.stopPropagation()" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-indigo-500/15 text-indigo-400 border border-indigo-500/30 hover:bg-indigo-600 hover:text-white transition" title="Fatura PDF anexada"><i class="fa-solid fa-file-pdf mr-1"></i>Fatura</a>`;
                if (invoice.boleto_path) attachBadges += `<a href="${invoice.boleto_path.replace('../', '')}" target="_blank" onclick="event.stopPropagation()" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-500/15 text-amber-400 border border-amber-500/30 hover:bg-amber-600 hover:text-white transition" title="Boleto anexado"><i class="fa-solid fa-barcode mr-1"></i>Boleto</a>`;
                if (invoice.receipt_path) attachBadges += `<a href="${invoice.receipt_path.replace('../', '')}" target="_blank" onclick="event.stopPropagation()" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 hover:bg-emerald-600 hover:text-white transition" title="Comprovante anexado"><i class="fa-solid fa-circle-check mr-1"></i>Compr.</a>`;

                tr.innerHTML = `
                    <td data-label="Fornecedor" class="px-6 py-5 editable-field" data-id="${invoice.id}" data-field="vendor" data-type="text">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="main-info font-medium text-white">${invoice.vendor}</span>
                            ${attachBadges ? `<span class="inline-flex items-center gap-1 fp-no-export">${attachBadges}</span>` : ''}
                        </div>
                    </td>
                    <td data-label="Devedor" class="px-6 py-5 whitespace-nowrap editable-field-invoice-debtor cursor-pointer" data-id="${invoice.id}">
                        ${devedorTag}
                    </td>
                    <td data-label="Vencimento" class="px-6 py-5 whitespace-nowrap text-gray-400 editable-field" data-id="${invoice.id}" data-field="invoice_date" data-type="date">
                        <span>${formatDate(invoice.invoice_date)}</span>
                    </td>
                    <td data-label="Pagamento" class="px-6 py-5 whitespace-nowrap text-gray-400 editable-field" data-id="${invoice.id}" data-field="payment_date" data-type="date">
                        <span>${invoice.payment_date ? formatDate(invoice.payment_date) : 'N/A'}</span>
                    </td>
                    <td data-label="Status" class="px-6 py-5 whitespace-nowrap text-center">
                        <div class="select-wrapper">
                            <select class="status-select status-select-${invoice.status.replace('-', '-').toLowerCase()}" data-id="${invoice.id}">
                                <option value="pago" ${invoice.status === 'pago' ? 'selected' : ''} class="status-select-pago">Pago</option>
                                <option value="pendente" ${invoice.status === 'pendente' ? 'selected' : ''} class="status-select-pendente">Pendente</option>
                                <option value="vencido" ${invoice.status === 'vencido' ? 'selected' : ''} class="status-select-vencido">Vencido</option>
                                <option value="a-vencer" ${invoice.status === 'a-vencer' ? 'selected' : ''} class="status-select-a-vencer">Vencendo</option>
                            </select>
                        </div>
                    </td>
                    <td data-label="Valor" class="px-6 py-5 whitespace-nowrap text-right editable-field" data-id="${invoice.id}" data-field="amount" data-type="number">
                        <span class="main-info text-white font-semibold">${formatCurrency(invoice.amount)}</span>
                    </td>
                    <td class="actions-cell px-6 py-5 whitespace-nowrap text-center">
                        <div class="flex items-center justify-center">
                            <button class="p-2 rounded-md text-gray-500 hover:text-white hover:bg-gray-700" data-action="open-actions-menu" data-id="${invoice.id}">
                                <i class="fa-solid fa-ellipsis-vertical"></i>
                            </button>
                        </div>
                    </td>
                `;
                invoiceTableBody.appendChild(tr);
            });
        }


        async function updateInvoiceField(id, field, value) {
            const result = await apiCall('update_invoice_field', { method: 'POST', body: {id, field, value} });
            if (result.success) {
                showToast(`${field.replace('_', ' ')} atualizado!`);
                const invoice = invoicesData.find(inv => inv.id == id);
                if (invoice) invoice[field] = value;
                return true;
            } else {
                showToast(result.message || 'Falha ao atualizar.', 'error');
                return false;
            }
        }
        
       
function getEditableInput(type, value) {
            const input = document.createElement('input');
            input.className = 'w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white outline-none focus:ring-2 focus:ring-indigo-500 editable-input';
            
            if (type === 'date') {
                input.type = 'date';
                input.value = value || '';
            } else if (type === 'number') {
                input.type = 'text'; 
                input.setAttribute('dir', 'ltr'); 
                
                // BLINDAGEM MÁXIMA: Remove letras, cifrões, espaços invisíveis. Deixa SÓ números, ponto e vírgula.
                let safeString = String(value).replace(/[^\d.,-]/g, '');
                
                // Se o valor tiver ponto de milhar e vírgula (ex: 1.250,00), remove o ponto
                if (safeString.includes(',') && safeString.includes('.')) {
                    safeString = safeString.replace(/\./g, '');
                }
                // Troca a vírgula decimal por ponto para o JavaScript calcular
                safeString = safeString.replace(',', '.');
                
                // Formata perfeitamente para a tela (exibindo: 15,90)
                input.value = parseFloat(safeString || 0).toFixed(2).replace('.', ',');
                input.classList.add('text-right');
            } else { 
                input.type = 'text';
                input.value = value || '';
            }
            return input;
        }
        
        function makeFieldEditable(cell) {
            const id = cell.dataset.id, field = cell.dataset.field, type = cell.dataset.type;
            const invoice = invoicesData.find(inv => inv.id == id);
            if (!invoice) return;
            const originalValue = invoice[field];
            
            const input = getEditableInput(type, originalValue);
            const originalHTML = cell.innerHTML;
            
            cell.innerHTML = ''; cell.appendChild(input); input.focus();
            
            const saveChanges = async () => {
                 let newValue = input.value;
                 let cleanOriginal = String(originalValue);
                 
                 if (type === 'number') {
                     // Limpa absolutamente tudo o que o usuário digitar de errado
                     newValue = newValue.replace(/[^\d.,-]/g, '');
                     if (newValue.includes(',') && newValue.includes('.')) newValue = newValue.replace(/\./g, '');
                     newValue = newValue.replace(',', '.');
                     newValue = parseFloat(newValue || 0).toFixed(2);
                     
                     // Limpa o valor original da mesma forma para a comparação funcionar
                     cleanOriginal = cleanOriginal.replace(/[^\d.,-]/g, '');
                     if (cleanOriginal.includes(',') && cleanOriginal.includes('.')) cleanOriginal = cleanOriginal.replace(/\./g, '');
                     cleanOriginal = cleanOriginal.replace(',', '.');
                     cleanOriginal = parseFloat(cleanOriginal || 0).toFixed(2);
                 }
                 
                 if (newValue !== cleanOriginal) {
                    const success = await updateInvoiceField(id, field, newValue);
                    if (!success) {
                         renderInvoices();
                    }
                 }
                 renderInvoices(); 
            };

            input.addEventListener('blur', saveChanges);
            input.addEventListener('keydown', e => { 
                if (e.key === 'Enter') input.blur();
                else if (e.key === 'Escape') {
                     cell.innerHTML = originalHTML; 
                }
            });
        }
       
        invoiceTableBody.addEventListener('change', e => {
            if (e.target.classList.contains('status-select')) {
                const id = e.target.dataset.id, status = e.target.value;
                apiCall('update_invoice_status', { method: 'POST', body: {id, status} })
                    .then(res => { if(res.success) { showToast('Status atualizado!'); fetchInvoices(); }});
            }
        });
        invoiceTableBody.addEventListener('click', e => {
            const debtorCell = e.target.closest('.editable-field-invoice-debtor');
            if (debtorCell) {
                const id = debtorCell.dataset.id;
                openInvoiceDebtorModal(id);
            }
        });


        async function openInvoiceDebtorModal(id) {
            if (!id) return;
            currentInvoiceId = id; 
            debtorModal.dataset.transactionId = id; 
            debtorOptionsContainer.innerHTML = '<i class="fas fa-spinner fa-spin text-2xl text-indigo-400"></i>';
            debtorModal.classList.remove('hidden');

            const settingsResult = await apiCall('get_settings');
            if (settingsResult.success) {
                const debtorSetting = settingsResult.settings.find(s => s.key === 'debtor_names');
                let debtorNames = [];
                if (debtorSetting && debtorSetting.value) {
                    debtorNames = debtorSetting.value.split(',').map(name => name.trim()).filter(Boolean);
                }
                
                debtorNames.push('Ignorar');
                debtorNames.push('Nenhum');
                
                debtorOptionsContainer.innerHTML = ''; // Limpa o spinner

                debtorNames.forEach(name => {
                    const button = document.createElement('button');
                    button.className = 'px-4 py-2 bg-indigo-600 hover:bg-indigo-700 rounded-lg text-white font-semibold';
                    button.textContent = name;
                    button.onclick = () => {
                        updateInvoiceDebtor(currentInvoiceId, name);
                    };
                    debtorOptionsContainer.appendChild(button);
                });
            } else {
                 debtorOptionsContainer.innerHTML = '<p class="text-red-400">Erro ao carregar devedores.</p>';
            }
        }

        async function updateInvoiceDebtor(id, debtorName) {
            const value = debtorName === 'Nenhum' ? '' : debtorName;

            const result = await apiCall('update_invoice_field', {
                method: 'POST',
                body: { id: id, field: 'devedor', value: value }
            });

            if (result.success) {
                const invoice = invoicesData.find(t => t.id == id);
                if (invoice) {
                    invoice.devedor = value === '' ? null : value;
                }
                showToast('Devedor da fatura atualizado!');
                renderInvoices();
            } else {
                showToast(result.message || 'Erro ao atualizar.', 'error');
            }
            closeModal();
        }
        showAddTransactionBtn.addEventListener('click', () => {
            const card_id = cardSelector.value;
            if (!card_id) {
                showToast('Selecione um cartão antes de adicionar uma transação.', 'error');
                return;
            }
            const addRow = document.getElementById('add-transaction-row');
            toggleAddTransactionRow(addRow.classList.contains('hidden'));
        });
        
        async function updateDebtor(id, debtorName, type = 'card') {
            const value = debtorName === 'Nenhum' ? '' : debtorName;
            const action = type === 'card' ? 'update_card_transaction_field' : 'update_account_transaction_field';
            const dataArray = type === 'card' ? transactionsData : accountTransactionsData;
            const renderFunction = type === 'card' ? renderCardTransactions : renderAccountTransactions;

            const result = await apiCall(action, {
                method: 'POST',
                body: { id: id, field: 'devedor', value: value }
            });

            if (result.success) {
                const transaction = dataArray.find(t => t.id == id);
                if (transaction) {
                    transaction.devedor = value === '' ? null : value;
                }
                showToast('Devedor atualizado com sucesso!');
                renderFunction();
            } else {
                showToast(result.message || 'Erro ao atualizar.', 'error');
            }
            closeModal();
        }

        function openDebtorModal(cell, type = 'card') {
            const id = cell.dataset.id;
            if (!id) return;

            debtorModal.dataset.transactionId = id;
            debtorModal.dataset.transactionType = type;
            debtorOptionsContainer.innerHTML = '';

            const debtorSelectId = (type === 'card') ? '#debtor-filter' : (type === 'account' ? '#account-debtor-filter' : (type === 'revenue' ? '#receitas-debtor-filter' : '#despesas-debtor-filter'));
            const debtorNames = Array.from(document.querySelectorAll(debtorSelectId + ' option'))
                .map(opt => opt.value)
                .filter(val => val && val !== 'Outros' && val !== 'Todos Devedores' && val !== 'Ignorar');
            
            debtorNames.push('Ignorar');
            debtorNames.push('Nenhum');

            debtorNames.forEach(name => {
                const button = document.createElement('button');
                button.className = 'px-4 py-2 bg-indigo-600 hover:bg-indigo-700 rounded-lg text-white font-semibold';
                button.textContent = name;
                button.onclick = () => {
                    const transactionId = debtorModal.dataset.transactionId;
                    const transactionType = debtorModal.dataset.transactionType;
                    
                    if (transactionType === 'revenue') {
                        updateRevenueDebtor(transactionId, name);
                    } else if (transactionType === 'expense') {
                         updateExpenseDebtor(transactionId, name);
                    } else {
                        updateDebtor(transactionId, name, transactionType);
                    }
                };
                debtorOptionsContainer.appendChild(button);
            });

            debtorModal.classList.remove('hidden');
        }

        function makeCardFieldEditable(cell) {
            const id = cell.dataset.id;
            const field = cell.dataset.field;
            const transaction = transactionsData.find(t => t.id == id);
            if (!transaction || field === 'devedor') return;

            const originalHTML = cell.innerHTML;
            const saveChange = async (newValue) => {
                if (newValue !== (transaction[field] || '')) {
                    const result = await apiCall('update_card_transaction_field', { method: 'POST', body: { id, field, value: newValue } });
                    if (result.success) {
                        transaction[field] = newValue;
                        showToast('Campo atualizado.');
                    } else {
                        showToast(result.message || 'Erro ao atualizar.', 'error');
                    }
                }
                renderCardTransactions();
            };

            const input = document.createElement('input');
            input.type = 'text';
            input.value = transaction[field] || '';
            input.className = 'w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 outline-none focus:ring-2 focus:ring-indigo-500';

            cell.innerHTML = '';
            cell.appendChild(input);
            input.focus();

            input.addEventListener('blur', () => saveChange(input.value));
            input.addEventListener('keydown', e => {
                if (e.key === 'Enter') input.blur();
                if (e.key === 'Escape') cell.innerHTML = originalHTML;
            });
        }
        
        transactionsTableBody.addEventListener('click', e => {
            const target = e.target;
            const actionTarget = target.closest('[data-action]');
            const editableCell = target.closest('.editable-field-card');

            if (actionTarget) {
                e.preventDefault();
                const action = actionTarget.dataset.action;
                
                switch(action) {
                    case 'delete-transaction':
                        const id = actionTarget.dataset.id;
                        if (confirm('Tem certeza que deseja apagar esta transação?')) {
                            apiCall('delete_card_transaction', { method: 'POST', body: { id } }).then(result => {
                                if (result.success) {
                                    showToast('Transação apagada.');
                                    fetchCardTransactions();
                                }
                            });
                        }
                        break;
                    case 'cancel-add-transaction':
                        toggleAddTransactionRow(false);
                        break;
                    case 'save-transaction':
                        // Captura o ID que a IA escondeu na célula, ou o ID manual
                        const iaCategoryId = document.getElementById('new-card-category-id')?.value;
                        const finalCategoryId = iaCategoryId ? iaCategoryId : window.tempAddTransactionCategoryId;

                        const data = {
                            card_id: cardSelector.value,
                            transaction_date: document.getElementById('add-trans-date').value,
                            establishment: document.getElementById('add-trans-establishment').value,
                            description: document.getElementById('add-trans-description').value,
                            devedor: document.getElementById('add-trans-devedor').value,
                            details: document.getElementById('add-trans-details').value,
                            amount: document.getElementById('add-trans-amount').value,
                            category_id: finalCategoryId
                        };
                        
                        apiCall('add_card_transaction', { method: 'POST', body: data }).then(result => {
                            if (result.success) {
                                showToast(result.message);
                                toggleAddTransactionRow(false);
                                fetchCardTransactions();
                            } else {
                                showToast(result.message || 'Erro ao salvar.', 'error');
                            }
                        });
                        break;
                }
                return;
            }

            if (editableCell && !editableCell.querySelector('input')) {
                const field = editableCell.dataset.field;
                if (field === 'devedor') {
                    openDebtorModal(editableCell, 'card');
                } else {
                    makeCardCellEditable(editableCell);
                }
                return;
            }
        });

        document.getElementById('delete-all-transactions-btn').addEventListener('click', async () => {
            const searchTerm = cardsSearchInput.value.toLowerCase();
            const filteredTransactions = transactionsData.filter(t => {
                const establishmentMatch = t.establishment.toLowerCase().includes(searchTerm);
                const amountMatch = String(t.amount).includes(searchTerm) || String(t.amount).replace('.', ',').includes(searchTerm);
                const detailsMatch = t.details && t.details.toLowerCase().includes(searchTerm);
                return establishmentMatch || amountMatch || detailsMatch;
            });
            const idsToDelete = filteredTransactions.map(t => t.id);

            if (idsToDelete.length === 0) {
                showToast('Nenhuma transação para apagar.', 'error');
                return;
            }
            if (confirm(`Tem certeza que deseja apagar TODAS as ${idsToDelete.length} transações visíveis?`)) {
                const result = await apiCall('delete_all_card_transactions', { method: 'POST', body: { ids: idsToDelete } });
                if (result.success) {
                    showToast(result.message);
                    fetchCardTransactions();
                } else {
                    showToast(result.message || 'Ocorreu um erro ao apagar as transações.', 'error');
                }
            }
        });
        
        document.getElementById('add-card-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const bankName = document.getElementById('bank-name-input').value;
            const cardBrand = document.getElementById('card-brand-input').value;
            const result = await apiCall('add_card', { method: 'POST', body: { bank_name: bankName, card_brand: cardBrand } });
            if (result.success) {
                showToast(result.message);
                fetchCards();
                document.getElementById('add-card-form').reset();
            }
        });

        transactionsTableHead.addEventListener('click', (e) => {
            const header = e.target.closest('.sortable-header');
            if (!header) return;

            const newSortColumn = header.dataset.sort;
            
            if (cardSortColumn === newSortColumn) {
                cardSortDirection = cardSortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                cardSortColumn = newSortColumn;
                cardSortDirection = 'asc';
            }
            
            sortTransactions();
            renderCardTransactions();
            updateSortIcons();
        });
        
        document.getElementById('cards-list').addEventListener('click', async (e) => {
            const deleteButton = e.target.closest('[data-action="delete-card"]');
            if (deleteButton) {
                const id = deleteButton.dataset.id;
                if (confirm('Tem certeza que deseja apagar este cartão e todas as suas transações?')) {
                    const result = await apiCall('delete_card', { method: 'POST', body: { id } });
                    if (result.success) {
                        showToast(result.message);
                        fetchCards();
                    }
                }
            }
        });
        
        cardSelector.addEventListener('change', fetchCardTransactions);
        cardsSearchInput.addEventListener('input', renderCardTransactions);
        // ADICIONA LISTENER PARA O NOVO FILTRO
        document.getElementById('installment-filter').addEventListener('change', renderCardTransactions);
        document.getElementById('cards-specific-date').addEventListener('change', fetchCardTransactions);

        document.getElementById('upload-statement-btn').addEventListener('click', () => {
            const card_id = cardSelector.value;
            if (!card_id) {
                showToast('Por favor, selecione um cartão primeiro.', 'error');
                return;
            }
            document.getElementById('statement-file-input').click();
        });
        
        
        document.getElementById('statement-file-input').addEventListener('change', async (event) => {
    const fileInput = event.target;
    const card_id = cardSelector.value;

    if (fileInput.files.length > 0) {
        if (!card_id) {
            showToast('Ocorreu um erro: nenhum cartão selecionado.', 'error');
            fileInput.value = '';
            return;
        }

        const formData = new FormData();
        formData.append('card_id', card_id);
        formData.append('statementFile', fileInput.files[0]);

        // Mostra toast de loading
        showToast('Enviando arquivo...', 'success');

        try {
            const result = await apiCall('upload_card_statement', { method: 'POST', body: formData });
            
            // CORREÇÃO: Sempre mostra o resultado
            if (result && result.success) {
                showToast(result.message || 'Arquivo importado com sucesso!');
                
                // Atualiza ano e mês se fornecidos
                if (result.due_year && result.due_month) {
                    currentYear = result.due_year;
                    currentMonth = result.due_month;
                    populateCardFilters();
                }
                
                // CORREÇÃO: Força o reload das transações
                await fetchCardTransactions();
            } else {
                // CORREÇÃO: Mostra erro mesmo quando result.success é false
                showToast(result?.message || 'Erro ao importar arquivo.', 'error');
            }
        } catch (error) {
            // CORREÇÃO: Captura qualquer erro não tratado
            console.error('Erro ao fazer upload:', error);
            showToast('Erro ao processar o arquivo. Verifique o console.', 'error');
        } finally {
            // CORREÇÃO: Sempre reseta o input
            fileInput.value = '';
        }
    }
});
       
        document.addEventListener('click', e => {
            const target = e.target;
            const actionTarget = target.closest('[data-action]');
            
            if (!target.closest('#actions-menu') && !target.closest('[data-action="open-actions-menu"]')) {
                closeActionsMenu();
            }

            // Edição na tela de Faturas (Invoices)
            const editableInvoiceCell = target.closest('.editable-field');
            if (editableInvoiceCell && !editableInvoiceCell.querySelector('input')) {
                makeFieldEditable(editableInvoiceCell);
                return;
            }
            
            // Edição de Status na tela de Faturas
            if (target.classList.contains('status-select') && target.closest('#invoice-table-body')) {
                const id = target.dataset.id;
                const status = target.value;
                apiCall('update_invoice_status', { method: 'POST', body: {id, status} })
                    .then(res => { if(res.success) { showToast('Status atualizado!'); fetchInvoices(); }});
                return;
            }


            if (!actionTarget) return;

            e.preventDefault();
            const action = actionTarget.dataset.action;
            const id = actionTarget.dataset.id;

            switch(action) {
                case 'open-actions-menu':
                    openActionsMenu(actionTarget);
                    break;
                case 'attach-receipt':
                    openReceiptModal(id, 'invoice');
                    closeActionsMenu();
                    break;
                case 'attach-boleto':
                    openReceiptModal(id, 'boleto');
                    closeActionsMenu();
                    break;
                case 'attach-fatura':
                    openReceiptModal(id, 'fatura');
                    closeActionsMenu();
                    break;
                case 'delete-invoice':
                    openDeleteModal(id);
                    closeActionsMenu();
                    break;
            }
        });
        
        yearSelect.addEventListener('change', () => { currentYear = parseInt(yearSelect.value); fetchInvoices(); });
        searchInput.addEventListener('input', renderInvoices);

        // Listeners dos filtros rápidos de Faturas (Status, Devedor e Limpar)
        document.querySelectorAll('#invoice-status-pills [data-inv-status]').forEach(btn => {
            btn.addEventListener('click', () => {
                invoiceStatusFilter = btn.dataset.invStatus;
                document.querySelectorAll('#invoice-status-pills [data-inv-status]').forEach(b => {
                    b.classList.toggle('is-active', b === btn);
                });
                renderInvoices();
            });
        });

        if (invoiceDebtorFilter) {
            invoiceDebtorFilter.addEventListener('change', () => {
                invoiceDebtorFilterVal = invoiceDebtorFilter.value;
                renderInvoices();
            });
        }

        if (invoiceClearFiltersBtn) {
            invoiceClearFiltersBtn.addEventListener('click', () => {
                invoiceStatusFilter = 'all';
                invoiceDebtorFilterVal = '';
                searchInput.value = '';
                if (invoiceDebtorFilter) invoiceDebtorFilter.value = '';
                document.querySelectorAll('#invoice-status-pills [data-inv-status]').forEach(b => {
                    b.classList.toggle('is-active', b.dataset.invStatus === 'all');
                });
                renderInvoices();
            });
        }

        // Listeners das pílulas rápidas de Receitas, Despesas, Empréstimos e Conta Corrente
        document.querySelectorAll('#revenue-status-pills [data-rev-status]').forEach(btn => {
            btn.addEventListener('click', () => {
                revenueStatusFilter = btn.dataset.revStatus;
                document.querySelectorAll('#revenue-status-pills [data-rev-status]').forEach(b => b.classList.toggle('is-active', b === btn));
                renderRevenues();
            });
        });

        document.querySelectorAll('#expense-status-pills [data-exp-status]').forEach(btn => {
            btn.addEventListener('click', () => {
                expenseStatusFilter = btn.dataset.expStatus;
                document.querySelectorAll('#expense-status-pills [data-exp-status]').forEach(b => b.classList.toggle('is-active', b === btn));
                window.renderExpenses();
            });
        });

        document.querySelectorAll('#loan-status-pills [data-loan-status]').forEach(btn => {
            btn.addEventListener('click', () => {
                loanStatusFilter = btn.dataset.loanStatus;
                document.querySelectorAll('#loan-status-pills [data-loan-status]').forEach(b => b.classList.toggle('is-active', b === btn));
                renderLoans();
            });
        });

        document.querySelectorAll('#account-status-pills [data-acc-status]').forEach(btn => {
            btn.addEventListener('click', () => {
                accountStatusFilter = btn.dataset.accStatus;
                document.querySelectorAll('#account-status-pills [data-acc-status]').forEach(b => b.classList.toggle('is-active', b === btn));
                window.renderAccountTransactions();
            });
        });

        document.getElementById('delete-all-btn').addEventListener('click', async () => {
            if (visibleInvoiceIds.length === 0) {
                showToast('Nenhuma fatura para apagar.', 'error');
                return;
            }

            const confirmation = confirm(`Você tem certeza que deseja apagar TODAS as ${visibleInvoiceIds.length} faturas visíveis? Esta ação não pode ser desfeita.`);
            if (!confirmation) {
                return;
            }

            const result = await apiCall('delete_invoices_bulk', { method: 'POST', body: { ids: visibleInvoiceIds }});
            if (result.success) {
                showToast(result.message);
            }
            fetchInvoices();
        });



// ======================= LÓGICA DA LIXEIRA (APAGADOS) =======================
        const trashModal = document.getElementById('trash-modal');
        const showTrashBtn = document.getElementById('show-trash-btn');
        const closeTrashModal = document.getElementById('close-trash-modal');
        const trashTableBody = document.getElementById('trash-table-body');

        showTrashBtn.addEventListener('click', () => {
            trashModal.classList.remove('hidden');
            fetchTrashedTransactions();
        });

        closeTrashModal.addEventListener('click', () => {
            trashModal.classList.add('hidden');
        });



 window.fetchTrashedTransactions = async function() {
    const year = cardsYearSelect.value;
    const month = currentMonth;
    
    const res = await apiCall('get_trashed_card_transactions', { params: { year, month } });
    const tbody = document.getElementById('trash-table-body');
    tbody.innerHTML = '';
    
    if (res && res.success && res.transactions && res.transactions.length > 0) {
        res.transactions.forEach(t => {
            
            // Monta a pílula visual da categoria
            let catHtml = `<span class="text-xs text-gray-500 italic">Sem Categoria</span>`;
            if (t.category_id) {
                catHtml = `<span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs border border-gray-700 bg-gray-900">
                    <span class="w-2 h-2 rounded-full" style="background-color: ${t.category_color || '#999'}"></span>
                    <span class="text-gray-300">${t.category_name || 'Desconhecida'}</span>
                </span>`;
            }

            // Injeta as 8 colunas na ordem exata do cabeçalho
            tbody.innerHTML += `
                <tr class="border-b border-gray-800 hover:bg-gray-800/30 text-gray-300">
                    <td class="px-4 py-3">${formatDate(t.transaction_date)}</td>
                    <td class="px-4 py-3 text-white font-medium">${t.establishment}</td>
                    <td class="px-4 py-3">${catHtml}</td>
                    <td class="px-4 py-3 text-gray-400 text-xs">${t.description || '-'}</td>
                    <td class="px-4 py-3 text-white">${t.devedor || '-'}</td>
                    <td class="px-4 py-3 text-gray-400 text-center text-xs">${t.details || '-'}</td>
                    <td class="px-4 py-3 text-right text-red-400 line-through">${formatCurrency(t.amount)}</td>
                    <td class="px-4 py-3 text-center whitespace-nowrap">
                        <button onclick="window.restoreCardTransaction(${t.id})" class="text-green-500 mr-2 hover:scale-110 transition-transform" title="Restaurar"><i class="fa-solid fa-rotate-left"></i></button>
                        <button onclick="window.permanentDeleteCardTransaction(${t.id})" class="text-red-500 hover:scale-110 transition-transform" title="Excluir Permanentemente"><i class="fa-solid fa-trash-can"></i></button>
                    </td>
                </tr>`;
        });
    } else if (res && !res.success) {
        showToast(res.message, 'error');
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-red-500">Erro ao carregar lixeira de cartões.</td></tr>';
    } else {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-gray-500">Lixeira vazia.</td></tr>';
    }
};

window.restoreCardTransaction = async function(id) {
    const fd = new FormData();
    fd.append('id', id);
    const res = await apiCall('restore_card_transaction', { method: 'POST', body: fd });
    if (res && res.success) {
        showToast(res.message || 'Restaurado com sucesso!', 'success');
        window.fetchTrashedTransactions(); 
        fetchCardTransactions(); 
    } else {
        showToast(res.message || 'Erro ao restaurar.', 'error');
    }
};

window.permanentDeleteCardTransaction = async function(id) {
    if(!confirm('Tem certeza? Esta ação NÃO pode ser desfeita.')) return;
    const fd = new FormData();
    fd.append('id', id);
    const res = await apiCall('hard_delete_card_transaction', { method: 'POST', body: fd });
    if (res && res.success) {
        showToast(res.message || 'Excluído definitivamente!', 'success');
        window.fetchTrashedTransactions(); 
    } else {
        showToast(res.message || 'Erro ao excluir.', 'error');
    }
};



let currentPreviewObjectUrl = null;

        function resetReceiptPreview(clearInput = false) {
            const modalBox = document.getElementById('receipt-modal-box');
            const previewContainer = document.getElementById('receipt-preview-container');
            const previewContent = document.getElementById('receipt-preview-content');
            const previewBtn = document.getElementById('modal-preview-btn');
            const fileInput = document.getElementById('receipt-file-input');

            if (currentPreviewObjectUrl) {
                URL.revokeObjectURL(currentPreviewObjectUrl);
                currentPreviewObjectUrl = null;
            }

            if (previewContent) previewContent.innerHTML = '';
            if (previewContainer) previewContainer.classList.add('hidden');
            if (modalBox) {
                modalBox.classList.remove('max-w-3xl');
                modalBox.classList.add('max-w-md');
            }
            if (previewBtn) {
                previewBtn.innerHTML = '<i class="fa-solid fa-eye"></i> Pré-Visualizar';
                if (clearInput) previewBtn.disabled = true;
            }
            if (clearInput && fileInput) {
                fileInput.value = '';
            }
        }

        // Habilita/desabilita o botão Pré-Visualizar quando o usuário troca o arquivo
        document.getElementById('receipt-file-input').addEventListener('change', (e) => {
            resetReceiptPreview(false);
            const previewBtn = document.getElementById('modal-preview-btn');
            previewBtn.disabled = !(e.target.files && e.target.files.length > 0);
        });

        // Ação do botão Pré-Visualizar
        document.getElementById('modal-preview-btn').addEventListener('click', () => {
            const fileInput = document.getElementById('receipt-file-input');
            const previewContainer = document.getElementById('receipt-preview-container');
            const previewContent = document.getElementById('receipt-preview-content');
            const previewNewTab = document.getElementById('receipt-preview-newtab');
            const modalBox = document.getElementById('receipt-modal-box');
            const previewBtn = document.getElementById('modal-preview-btn');

            if (!fileInput.files || fileInput.files.length === 0) {
                showToast('Selecione um arquivo primeiro.', 'error');
                return;
            }

            // Se a prévia já estiver aberta, recolhe
            if (!previewContainer.classList.contains('hidden')) {
                resetReceiptPreview(false);
                return;
            }

            const file = fileInput.files[0];
            if (currentPreviewObjectUrl) URL.revokeObjectURL(currentPreviewObjectUrl);
            currentPreviewObjectUrl = URL.createObjectURL(file);

            previewNewTab.href = currentPreviewObjectUrl;
            previewContent.innerHTML = '';

            if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                const iframe = document.createElement('iframe');
                iframe.src = currentPreviewObjectUrl;
                iframe.className = 'w-full h-[55vh] rounded bg-white border-0';
                previewContent.appendChild(iframe);
            } else if (file.type.startsWith('image/')) {
                const img = document.createElement('img');
                img.src = currentPreviewObjectUrl;
                img.alt = 'Pré-visualização do arquivo';
                img.className = 'max-h-[55vh] w-auto object-contain rounded';
                previewContent.appendChild(img);
            } else {
                previewContent.innerHTML = '<p class="text-sm text-gray-400">Pré-visualização não suportada para este formato. Use "Abrir em nova aba".</p>';
            }

            modalBox.classList.remove('max-w-md');
            modalBox.classList.add('max-w-3xl');
            previewContainer.classList.remove('hidden');
            previewBtn.innerHTML = '<i class="fa-solid fa-eye-slash"></i> Ocultar Prévia';
        });

        function openReceiptModal(id, type = 'invoice') {
            currentInvoiceId = id;
            receiptModal.dataset.uploadType = type;
            resetReceiptPreview(true);

            const titleEl = document.getElementById('receipt-modal-title');
            const descEl = document.getElementById('receipt-modal-desc');

            // Busca o nome do fornecedor/descrição conforme a origem
            let targetName = '';
            if (type === 'invoice' || type === 'boleto' || type === 'fatura') {
                const inv = invoicesData.find(item => item.id == id);
                targetName = inv ? inv.vendor : '';
            } else if (type === 'revenue') {
                const rev = revenuesData.find(item => item.id == id);
                targetName = rev ? rev.establishment : '';
            } else if (type === 'expense') {
                const exp = expensesData.find(item => item.id == id);
                targetName = exp ? exp.establishment : '';
            } else if (type === 'loan') {
                const loan = loansData.find(item => item.id == id);
                targetName = loan ? loan.description : '';
            }

            // Define título e texto personalizado
            let titleText = 'Anexar Comprovante';
            let docLabel = 'do comprovante';

            if (type === 'boleto') {
                titleText = 'Anexar Boleto';
                docLabel = 'do boleto';
            } else if (type === 'fatura') {
                titleText = 'Anexar Fatura';
                docLabel = 'da fatura';
            }

            titleEl.textContent = titleText;
            descEl.textContent = '';

            if (targetName) {
                const prefixo = (type === 'invoice' || type === 'boleto' || type === 'fatura')
                    ? `Selecione o arquivo ${docLabel} do fornecedor `
                    : `Selecione o arquivo ${docLabel} de `;

                descEl.appendChild(document.createTextNode(prefixo));
                const strong = document.createElement('strong');
                strong.className = 'text-white';
                strong.textContent = targetName;
                descEl.appendChild(strong);
                descEl.appendChild(document.createTextNode('.'));
            } else {
                descEl.textContent = `Selecione o arquivo ${docLabel}.`;
            }

            receiptModal.classList.remove('hidden');
        }

        function openDeleteModal(id) { currentInvoiceId = id; confirmDeleteModal.classList.remove('hidden'); }
        
        function closeModal() {
            receiptModal.classList.add('hidden');
            confirmDeleteModal.classList.add('hidden');
            debtorModal.classList.add('hidden');
            resetReceiptPreview(true);
        }

        document.querySelectorAll('[data-action="close-modal"]').forEach(btn => btn.addEventListener('click', closeModal));

        document.getElementById('modal-upload-btn').addEventListener('click', async () => {
            const fileInput = document.getElementById('receipt-file-input');
            const uploadType = receiptModal.dataset.uploadType || 'invoice'; 

            if (fileInput.files.length === 0) { 
                showToast('Selecione um arquivo.', 'error'); 
                return; 
            }

            const formData = new FormData();
            const idKey = (uploadType === 'invoice' || uploadType === 'boleto' || uploadType === 'fatura') ? 'invoice_id' : 'id'; 
            formData.append(idKey, currentInvoiceId); 
            
            let fileKey = 'receiptFile';
            if (uploadType === 'boleto') fileKey = 'boletoFile';
            else if (uploadType === 'fatura') fileKey = 'faturaFile';
            formData.append(fileKey, fileInput.files[0]);

            let apiAction = 'upload_receipt';
            if (uploadType === 'revenue') {
                apiAction = 'upload_revenue_receipt';
            } else if (uploadType === 'expense') {
                apiAction = 'upload_expense_receipt';
            } else if (uploadType === 'loan') {
                apiAction = 'upload_loan_receipt';
            } else if (uploadType === 'boleto') {
                apiAction = 'upload_boleto';
            } else if (uploadType === 'fatura') {
                apiAction = 'upload_fatura_file';
            }

            const result = await apiCall(apiAction, { method: 'POST', body: formData });

            if (result.success) {
                showToast(result.message);

                if (uploadType === 'revenue') {
                    fetchRevenues();
                } else if (uploadType === 'expense') {
                    fetchExpenses();
                } else if (uploadType === 'loan') {
                    fetchLoans();
                } else {
                    fetchInvoices();
                }

                closeModal();
            } else {
                showToast(result.message || 'Erro ao enviar.', 'error');
            }
        });

        document.getElementById('modal-delete-btn').addEventListener('click', async () => {
            const result = await apiCall('delete_invoice', { method: 'POST', body: { id: currentInvoiceId } });
            if (result.success) {
                showToast('Fatura apagada com sucesso!');
                invoicesData = invoicesData.filter(inv => inv.id != currentInvoiceId);
                renderInvoices();
                closeModal();
            }
        });

        const dragArea = document.getElementById('drag-area');
        const fileInputInvoice = document.getElementById('file-input-invoice');
        const browseBtnInvoice = document.getElementById('browse-btn-invoice');
        const uploadsSection = document.getElementById('uploads-section');
        const uploadsList = document.getElementById('uploads-list');

        browseBtnInvoice.addEventListener('click', () => fileInputInvoice.click());
        fileInputInvoice.addEventListener('change', (e) => handleUploadFiles(e.target.files));
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => dragArea.addEventListener(evt, e => { e.preventDefault(); e.stopPropagation(); }));
        ['dragenter', 'dragover'].forEach(evt => dragArea.addEventListener(evt, () => dragArea.classList.add('active')));
        ['dragleave', 'drop'].forEach(evt => dragArea.addEventListener(evt, () => dragArea.classList.remove('active')));
        dragArea.addEventListener('drop', e => handleUploadFiles(e.dataTransfer.files));

        function handleUploadFiles(files) {
            if (files.length === 0) return;
            uploadsSection.classList.remove('hidden');
            [...files].forEach(uploadFile);
        }

        async function uploadFile(file) {
            const uploadId = `upload-${Date.now()}-${Math.random().toString().replace('.', '')}`;
            uploadsList.insertAdjacentHTML('beforeend', `
                <div id="${uploadId}" class="bg-gray-700 p-4 rounded-lg flex items-center gap-4">
                    <i class="fa-solid fa-file-pdf text-xl text-red-400"></i>
                    <div class="flex-1">
                        <div class="flex justify-between items-center"><span class="text-sm font-medium text-white">${file.name}</span><span class="text-xs text-gray-400 status-text">Enviando...</span></div>
                        <div class="progress-bar-container mt-2"><div class="progress-bar w-0"></div></div>
                    </div>
                </div>`);

            const progressBar = document.querySelector(`#${uploadId} .progress-bar`);
            const statusText = document.querySelector(`#${uploadId} .status-text`);
            
            let width = 0; const interval = setInterval(() => { if (width < 90) { width += 10; progressBar.style.width = `${width}%`; }}, 100);

            const formData = new FormData();
            formData.append('invoiceFile', file);
            
            const result = await apiCall('upload_invoice', { method: 'POST', body: formData });

            clearInterval(interval); progressBar.style.width = '100%';
            
            if(result.success) {
                statusText.textContent = 'Sucesso!';
                statusText.classList.remove('text-red-400');
                statusText.classList.add('text-green-400');
                showToast('Fatura enviada e processada!');
                const uploadDate = new Date();
                if(uploadDate.getFullYear() === currentYear && (uploadDate.getMonth() + 1) === currentMonth) fetchInvoices();
            } else {
                statusText.textContent = result.message;
                statusText.classList.add('text-red-400');
            }
        }
        
        let tempAddTransactionCategoryId = null; // Variável global para guardar a categoria temporariamente

        function toggleAddTransactionRow(show = false) {
            const addRow = document.getElementById('add-transaction-row');
            if (!addRow) return;
            addRow.style.cssText = ''; 

            if (show) {
                addRow.classList.remove('hidden');
                window.tempAddTransactionCategoryId = null;
                
                addRow.innerHTML = `
                    <td class="px-4 py-2"><input type="date" id="add-trans-date" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-sm"></td>
                    
                    <td class="px-4 py-2">
                        <input type="text" id="add-trans-establishment" onblur="autoGuessCategory(this.value, 'card')" placeholder="Estabelecimento" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-sm">
                    </td>
                    
                    <td class="px-4 py-2 text-center" id="new-card-category-cell">
                        <div class="text-xs text-gray-500 bg-gray-800 rounded py-1 border border-dashed border-gray-600 transition-all cursor-pointer" onclick="openCategoryModal('NEW', 'card')">Automática</div>
                        <input type="hidden" id="new-card-category-id" value="">
                    </td>
                    
                    <td class="px-4 py-2"><input type="text" id="add-trans-description" placeholder="Descrição" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-sm"></td>
                    <td class="px-4 py-2"><input type="text" id="add-trans-devedor" placeholder="Devedor" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-sm"></td>
                    <td class="px-4 py-2"><input type="text" id="add-trans-details" placeholder="Ex: 1/12" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-sm"></td>
                    <td class="px-4 py-2"><input type="number" step="0.01" id="add-trans-amount" placeholder="0,00" class="w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white text-right text-sm"></td>
                    <td class="px-4 py-2 text-center">
                        <div class="flex items-center justify-center gap-2">
                            <button data-action="save-transaction" class="text-green-400 hover:text-green-300"><i class="fa-solid fa-check"></i></button>
                            <button data-action="cancel-add-transaction" class="text-red-400 hover:text-red-300"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </td>
                `;
                document.getElementById('add-trans-date').valueAsDate = new Date();
                
                // Foca automaticamente no campo do estabelecimento para digitar rápido
                setTimeout(() => document.getElementById('add-trans-establishment').focus(), 100);

            } else {
                addRow.classList.add('hidden');
                addRow.innerHTML = '';
            }
        }

// Variável global para rastrear qual transação está sendo categorizada
        let currentCategoryContext = { id: null, type: null };

        // 1. FUNÇÃO PARA ABRIR O MODAL E DEFINIR O CONTEXTO
        window.openCategoryModal = function(transactionId, type) {
            // type pode ser 'account' (Conta Corrente) ou 'card' (Cartão)
            currentCategoryContext = { id: transactionId, type: type };
            const modal = document.getElementById('category-modal');
            if (modal) {
                modal.classList.remove('hidden');
                loadCategories();
            }
        };



window.closeCategoryModal = function() {
    document.getElementById('category-modal').classList.add('hidden');
};

async function loadCategories() {
    const list = document.getElementById('category-list');
    if (!list) return; // Evita o erro de innerHTML se o elemento não existir

    const res = await fetch('includes/api.php?action=get_categories').then(r => r.json());
    list.innerHTML = '';

    if (res.success) {
        res.categories.forEach(cat => {
            list.innerHTML += `
                <div class="flex items-center justify-between bg-gray-900/50 p-3 rounded-lg border border-gray-700 group hover:border-indigo-500/50">
                    <div onclick="applyCategoryToTransaction(${cat.id})" class="flex items-center gap-3 cursor-pointer flex-1">
                        <span class="w-4 h-4 rounded-full" style="background-color: ${cat.color}"></span>
                        <span class="text-gray-200 font-medium">${cat.name}</span>
                    </div>
                    <button onclick="deleteCategory(${cat.id})" class="text-gray-600 hover:text-red-500 p-1">
                        <i class="fa-solid fa-trash-can text-sm"></i>
                    </button>
                </div>
            `;
        });
    }
}

window.applyCategoryToTransaction = async function(categoryId) {
            if (!currentCategoryContext.id) return;

            const fd = new FormData();
            const isAccount = currentCategoryContext.type === 'account' || currentCategoryContext.type === 'account_transactions';
            const action = isAccount ? 'inline_update_account' : 'update_card_category';
            
            fd.append('action', action);
            fd.append('id', currentCategoryContext.id);
            fd.append('field', 'category_id'); 
            fd.append('value', categoryId);

            const res = await fetch('includes/api.php', { method: 'POST', body: fd }).then(r => r.json());
            
            if (res.success) {
                // --- MÁGICA: ATUALIZA A MEMÓRIA LOCAL ANTES DE RECARREGAR ---
                // Isso garante que a mudança seja visível NA HORA
                if (isAccount && window.accountTransactionsData) {
                    const index = window.accountTransactionsData.findIndex(t => t.id == currentCategoryContext.id);
                    if (index !== -1) {
                        // Buscamos os dados da categoria recém-selecionada para atualizar o objeto na memória
                        const catRes = await fetch('includes/api.php?action=get_categories').then(r => r.json());
                        const selectedCat = catRes.categories.find(c => c.id == categoryId);
                        
                        if (selectedCat) {
                            window.accountTransactionsData[index].category_id = categoryId;
                            window.accountTransactionsData[index].category_name = selectedCat.name;
                            window.accountTransactionsData[index].category_color = selectedCat.color;
                        }
                    }
                }

                closeCategoryModal();
                
                // Recarrega os dados oficiais do servidor
                if (isAccount) {
                    window.renderAccountTransactions(); // Redesenha com a memória atualizada
                    if (typeof window.fetchAccountTransactions === 'function') window.fetchAccountTransactions();
                } else {
                    if (typeof window.fetchCardTransactions === 'function') window.fetchCardTransactions();
                }
                
                showToast("Categoria aplicada com sucesso!");
            }
        };

        // 2. SALVA UMA NOVA CATEGORIA
        window.saveNewCategory = async function() {
            const nameInput = document.getElementById('new-category-name');
            const colorInput = document.getElementById('new-category-color');
            
            if (!nameInput || !nameInput.value.trim()) {
                showToast("Digite um nome para a categoria", "error");
                return;
            }

            const fd = new FormData();
            fd.append('action', 'add_category');
            fd.append('name', nameInput.value.trim());
            fd.append('color', colorInput.value);

            const res = await fetch('includes/api.php', { method: 'POST', body: fd }).then(r => r.json());
            
            if (res.success) {
                nameInput.value = '';
                showToast("Categoria criada!");
                closeAddCategoryModal(); // Fecha o modal de criação
                loadCategories(); // Recarrega a lista no modal principal
            } else {
                showToast(res.message, "error");
            }
        };

        // 3. EXCLUI CATEGORIA COM TRAVA DE SEGURANÇA
        window.deleteCategory = async function(id) {
            if (!confirm("Tem certeza que deseja excluir esta categoria?")) return;
            
            const fd = new FormData();
            fd.append('action', 'delete_category');
            fd.append('id', id);

            const res = await fetch('includes/api.php', { method: 'POST', body: fd }).then(r => r.json());
            
            if (res.success) {
                showToast(res.message);
                loadCategories();
            } else {
                // Aqui exibe o alerta detalhado (quem está usando e a data) que vem da API
                alert(res.message);
            }
        };


        async function fetchAnalyticsData() {
    const analyticsYearSelect = document.getElementById('analytics-year-select');
    const selectedYear = analyticsYearSelect ? analyticsYearSelect.value : currentYear;
    
    // Puxa o status do botão
    const splitEnabled = window.isAnalyticsSplitEnabled === true;
    
    const params = { 
        year: selectedYear,
        month: currentMonth,
        // Envia 1 ou 0 para evitar que o PHP confunda 'false' (texto) com verdadeiro
        split: splitEnabled ? 1 : 0 
    };

    const result = await apiCall('get_analytics_data', { params });
    if (result.success) {
        currentAnalyticsData = result.data; 
        const data = result.data;

        // 0. ATUALIZA KPIs PRINCIPAIS DO TOPO DA ANÁLISE
        const kpiTotal = document.getElementById('kpi-total-invoices');
        const kpiPaid = document.getElementById('kpi-total-paid');
        const kpiPending = document.getElementById('kpi-total-pending');
        const kpiOverdue = document.getElementById('kpi-total-overdue');
        const kpiPaidPct = document.getElementById('kpi-paid-percent');
        const grandTotalNum = parseFloat(data.grand_total || 0);
        const totalPaidNum = parseFloat(data.total_paid || 0);
        const totalPendingNum = parseFloat(data.total_pending || 0) + parseFloat(data.total_upcoming || 0);
        const totalOverdueNum = parseFloat(data.total_overdue || 0);
        const paidPct = grandTotalNum > 0 ? Math.min(100, Math.round((totalPaidNum / grandTotalNum) * 100)) : 0;

        if (kpiTotal) kpiTotal.textContent = formatCurrency(grandTotalNum);
        if (kpiPaidPct) kpiPaidPct.textContent = `${paidPct}% quitado no mês`;
        if (kpiPaid) kpiPaid.textContent = formatCurrency(totalPaidNum);
        if (kpiPending) kpiPending.textContent = formatCurrency(totalPendingNum);
        if (kpiOverdue) kpiOverdue.textContent = formatCurrency(totalOverdueNum);
        
        // =======================================================
        // CÁLCULO MÁGICO DO FRONTEND (Garante a divisão na tela)
        // =======================================================
        let valIsrael = parseFloat(data.total_israel || 0);
        let valDenise = parseFloat(data.total_denise || 0);
        let valFamilia = parseFloat(data.total_familia || 0);

        if (splitEnabled) {
            const metadinha = valFamilia / 2;
            valIsrael += metadinha;
            valDenise += metadinha;
            valFamilia = 0; // Zera a família pois foi dividida
        }
        // =======================================================

        // 1. CARDS DE DEVEDORES (Agora usando os valores calculados)
        const debtorCardsContainer = document.getElementById('debtor-summary-cards');
        if (debtorCardsContainer) {
            debtorCardsContainer.innerHTML = `
                <div class="p-6 rounded-xl border-2 border-green-600 bg-gray-800">
                    <p class="text-sm font-semibold text-green-400">Gastos (Israel)</p>
                    <p class="text-2xl font-bold text-white mt-2">${formatCurrency(valIsrael)}</p>
                </div>
                <div class="p-4 md:p-6 rounded-xl border-2 border-[#c026d3] bg-gray-800">
                    <p class="text-sm font-semibold text-[#c026d3]">Gastos (Denise)</p>
                    <p class="text-2xl font-bold text-white mt-2">${formatCurrency(valDenise)}</p>
                </div>
                <div class="p-6 rounded-xl border-2 border-blue-500 bg-gray-800">
                    <p class="text-sm font-semibold text-blue-400">Gastos (Família)</p>
                    <p class="text-2xl font-bold text-white mt-2">${formatCurrency(valFamilia)}</p>
                </div>
            `;
        }
        
        // 2. CARDS DE STATUS E TOTAL GERAL
        const analyticsCards = document.getElementById('analytics-cards');
        if (analyticsCards) {
            analyticsCards.innerHTML = `
                <div class="bg-gray-800 p-4 md:p-6 rounded-xl border border-green-700">
                    <p class="text-sm text-green-400">Total Pago</p>
                    <p class="text-xl md:text-2xl font-bold text-white mt-2">${formatCurrency(data.total_paid || 0)}</p>
                </div>
                <div class="bg-gray-800 p-4 md:p-6 rounded-xl border border-yellow-700">
                    <p class="text-sm text-yellow-400">Total Pendente</p>
                    <p class="text-xl md:text-2xl font-bold text-white mt-2">${formatCurrency(data.total_pending || 0)}</p>
                </div>
                <div class="bg-gray-800 p-4 md:p-6 rounded-xl border border-blue-700">
                    <p class="text-sm text-blue-400">Vencendo</p>
                    <p class="text-xl md:text-2xl font-bold text-white mt-2">${formatCurrency(data.total_upcoming || 0)}</p>
                </div>
                <div class="bg-gray-800 p-4 md:p-6 rounded-xl border border-red-700">
                    <p class="text-sm text-red-400">Vencidos</p>
                    <p class="text-xl md:text-2xl font-bold text-white mt-2">${formatCurrency(data.total_overdue || 0)}</p>
                </div>
                
                <div class="col-span-2 lg:col-span-4 w-full bg-gradient-to-r from-gray-800 to-gray-900 rounded-xl p-6 shadow-lg border border-gray-700 mb-8 mt-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Geral (Estimado do Mês)</p>
                            <h3 class="text-4xl font-extrabold text-white mt-2" id="analytics-grand-total">${formatCurrency(data.grand_total || 0)}</h3>
                        </div>
                        <div class="p-4 bg-indigo-500 bg-opacity-20 rounded-full text-indigo-400">
                            <i class="fas fa-coins fa-2x"></i>
                        </div>
                    </div>
                    <div class="mt-2 text-xs text-gray-500">
                        Soma de Pago + Pendente + Vencendo + Vencidos (Faturas e Contas)
                    </div>
                </div>
            `;
        }

        // 3. CARDS DE PREVISÃO DE SALDO
        const balanceContainer = document.getElementById('balance-summary-cards');
        if (balanceContainer) {
            balanceContainer.innerHTML = '';
            
            const analyticsMain = document.querySelector('[data-view-content="analytics"]');
            if (analyticsMain) {
                let messageParagraph = analyticsMain.querySelector('.saldo-final-message');
                if (messageParagraph) messageParagraph.remove();
            }
            
            // Calculamos a metade da família SEMPRE, independente do botão toggle
            const valFamiliaTotal = parseFloat(data.total_familia || 0);
            const halfFamily = valFamiliaTotal / 2;

            if (data.new_balance_cards && Object.keys(data.new_balance_cards).length > 0) {
                for (const debtor in data.new_balance_cards) {
                    
                    // No Saldo Final, não mostramos o card "Família" separado, 
                    // pois ele já será diluído entre Israel e Denise
                    if (debtor === 'Família' || debtor === 'Familia') continue;

                    const details = data.new_balance_cards[debtor];
                    
                    let salary = parseFloat(details.salary || 0);
                    let revenue = parseFloat(details.revenue || 0);
                    let expense = parseFloat(details.expense || 0);
                    let invExp = parseFloat(details.invoice_and_card_expense || 0);
                    let finalBalance = parseFloat(details.final_balance || 0);

                    // APLICAÇÃO OBRIGATÓRIA: Sempre soma a metade da família para Israel e Denise
                    if (debtor === 'Israel' || debtor === 'Denise') {
                        invExp += halfFamily;       
                        finalBalance -= halfFamily; 
                    }

                    const cardHTML = `
                        <div class="p-6 rounded-xl bg-gray-800 border-2 border-purple-600 transition-all duration-300">
                            <p class="text-sm font-semibold text-purple-400">Saldo Final de ${debtor}</p>
                            <p class="text-2xl font-bold ${finalBalance < 0 ? 'text-red-400' : 'text-white'} mt-2">${formatCurrency(finalBalance)}</p>
                            <div class="mt-4 text-xs space-y-1 text-gray-400">
                                <p><span class="text-green-400 font-medium">+ Salário:</span> ${formatCurrency(salary)}</p>
                                <p><span class="text-green-400 font-medium">+ Outras Receitas:</span> ${formatCurrency(revenue)}</p>
                                <p><span class="text-red-400 font-medium">- Despesas Gerais:</span> ${formatCurrency(expense)}</p>
                                <p><span class="text-red-400 font-medium">- Suas Faturas + 50% Família:</span> ${formatCurrency(invExp)}</p>
                            </div>
                        </div>
                    `;
                    balanceContainer.innerHTML += cardHTML;
                }
            }
        }

        // 4. ATUALIZAÇÃO DE GRÁFICOS
        if (typeof renderCategoryChart === 'function' && data.categories_chart) {
            renderCategoryChart(data.categories_chart);
            if (typeof renderBudgetsPanel === 'function') renderBudgetsPanel(data.categories_chart);
            if (typeof renderFinancialCalendar === 'function') renderFinancialCalendar();
            if (typeof renderYearlyComparisonChart === 'function') renderYearlyComparisonChart();
            if (typeof updateTrendChart === 'function') updateTrendChart(currentMonth, selectedYear);
        }
    }
}
        
        async function fetchCards() {
            const result = await apiCall('get_cards');
            if (result.success) {
                cardsData = result.cards;
                renderCardsList();
                populateCardSelector();
                populateCardSelector(cardSelector1); // Popula o primeiro seletor de debug
                populateCardSelector(cardSelector2); // Popula o segundo seletor de debug
            }
        }

        function renderCardsList() {
            const cardsList = document.getElementById('cards-list');
            if (!cardsList) return;
            cardsList.innerHTML = '';
            if (cardsData.length === 0) {
                cardsList.innerHTML = `<p class="p-6 text-gray-500">Nenhum cartão cadastrado.</p>`;
                return;
            }
            cardsData.forEach(card => {
                cardsList.insertAdjacentHTML('beforeend', `
                    <div class="p-6 flex items-center justify-between">
                        <div>
                            <p class="font-semibold text-white">${card.bank_name}</p>
                            <p class="text-sm text-gray-400">${card.card_brand}</p>
                        </div>
                        <button class="p-2 rounded-md text-gray-400 hover:text-red-500" data-action="delete-card" data-id="${card.id}">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                `);
            });
        }
        
        function populateCardSelector(selectorElement = cardSelector, includeAllCardsOption = false) {
            if (!selectorElement) return;
            const selectedCard = selectorElement.value;
            
            // 1. Sempre adiciona a opção padrão "Selecione..."
            selectorElement.innerHTML = '<option value="">Selecione um cartão</option>'; 
            
            // 2. Adiciona "Todos cartões" se solicitado
            if (includeAllCardsOption) {
                selectorElement.innerHTML += '<option value="0">Todos cartões</option>'; 
            }
            
            // 3. Adiciona os cartões individuais
            cardsData.forEach(card => {
                const option = document.createElement('option');
                option.value = card.id;
                
                // [CORREÇÃO AQUI]
                // Alterado de card.brand para card.card_brand
                option.textContent = `${card.bank_name} - ${card.card_brand}`; 
                
                selectorElement.appendChild(option);
            });
            
            // Restaura a seleção anterior, se houver
            selectorElement.value = selectedCard;
        }

        function populateCardFilters() {
            const yearChanged = () => { currentYear = cardsYearSelect.value; fetchCardTransactions(); };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                populateCardFilters();
                fetchCardTransactions();
            };
            populateYearSelect(cardsYearSelect, currentYear, yearChanged);
            populateMonthsBar(cardsMonthsBar, currentMonth, monthChanged);
        }
        
        async function populateDebtorFilter(elementId = 'debtor-filter') {
            const debtorSelect = document.getElementById(elementId);
            if (!debtorSelect) return;

            const settingsResult = await apiCall('get_settings');
            if (settingsResult.success) {
                const debtorSetting = settingsResult.settings.find(s => s.key === 'debtor_names');
                const savedValue = debtorSelect.value;
                debtorSelect.innerHTML = '<option value="">Todos Devedores</option>';
                
                if (debtorSetting && debtorSetting.value) {
                    const debtors = debtorSetting.value.split(',').map(name => name.trim()).filter(Boolean);
                    debtors.sort(); 
                    debtors.forEach(name => {
                        const option = document.createElement('option');
                        option.value = name;
                        option.textContent = name;
                        debtorSelect.appendChild(option);
                    });
                }
                
                debtorSelect.innerHTML += '<option value="Ignorar">Ignorar</option>';
                debtorSelect.innerHTML += '<option value="Outros">Outros</option>';
                debtorSelect.value = savedValue;
            }
        }

        async function fetchCardTransactions() {
            const card_id = cardSelector.value; 
            toggleAddTransactionRow(false);
        
            if (card_id === "") { 
                transactionsData = [];
                renderCardTransactions();
                updateSortIcons();
                return;
            }
        
            const year = cardsYearSelect.value;
            // PEGA A DATA ESPECÍFICA DO INPUT
            const specificDate = document.getElementById('cards-specific-date').value;
            
            // PREPARA OS PARÂMETROS
            const params = { card_id, year, month: currentMonth };
            
            // SE TIVER DATA, ADICIONA AO ENVIO
            if (specificDate) {
                params.specific_date = specificDate;
            }
            
            const result = await apiCall('get_card_transactions', { params: params });
            
            if (result.success) {
                transactionsData = result.transactions;
                sortTransactions();
                populateInfoFilter();
                renderCardTransactions();
                updateSortIcons();
            }
        }
        
        // ======================= INÍCIO DO BLOCO CORRIGIDO =======================
function renderCardTransactions() {
    // 1. Criamos a variável no topo para que toda a função enxergue!
    const splitChecked = typeof isCardSplitEnabled !== 'undefined' ? isCardSplitEnabled : false;

    const searchTerm = cardsSearchInput.value.toLowerCase();
    const selectedDebtor = debtorFilter.value;
    const installmentFilter = document.getElementById('installment-filter').value;
    const specificDate = document.getElementById('cards-specific-date').value;
    const selectedInfo = infoFilter ? infoFilter.value : ''; 
    
    // Pega o valor selecionado no filtro de categoria
    const catFilterElem = document.getElementById('category-filter');
    const selectedCategory = catFilterElem ? catFilterElem.value : '';

    let filteredTransactions = transactionsData.filter(t => {
        const searchMatch = (
            !searchTerm ||
            (t.establishment && t.establishment.toLowerCase().includes(searchTerm)) ||
            String(t.amount).replace('.', ',').includes(searchTerm) ||
            (t.details && t.details.toLowerCase().includes(searchTerm))
        );

        let debtorMatch = true;
        if (selectedDebtor) {
            debtorMatch = (selectedDebtor === 'Outros') ? !t.devedor : t.devedor === selectedDebtor;
        }
        
        let installmentMatch = true;
        if (installmentFilter === 'parceladas') installmentMatch = !!t.details;
        else if (installmentFilter === 'nao-parceladas') installmentMatch = !t.details;
        
        let dateMatch = !specificDate || t.transaction_date === specificDate;
        let infoMatch = !selectedInfo || t.description === selectedInfo;
        
        // LÓGICA DE FILTRO DE CATEGORIA (Modificado para aceitar "Sem Categoria")
        let categoryMatch = true;
        if (selectedCategory === 'none') {
            categoryMatch = !t.category_id; 
        } else if (selectedCategory) {
            categoryMatch = t.category_id == selectedCategory;
        }

        return searchMatch && debtorMatch && installmentMatch && dateMatch && infoMatch && categoryMatch; 
    });
    
    let totalIsrael = 0, totalDenise = 0, totalFamilia = 0, totalOutros = 0;
    filteredTransactions.forEach(t => {
        if (t.devedor === 'Ignorar') return;
        const amount = parseFloat(t.amount);
        switch (t.devedor) {
            case 'Israel': totalIsrael += amount; break;
            case 'Denise': totalDenise += amount; break;
            case 'Familia': totalFamilia += amount; break;
            default: if (!t.devedor) { totalOutros += amount; } break;
        }
    });

    if (splitChecked) {
        const halfFamilia = totalFamilia / 2;
        totalIsrael += halfFamilia;
        totalDenise += halfFamilia;
        totalFamilia = 0;
    }

    document.getElementById('total-israel').textContent = formatCurrency(totalIsrael);
    document.getElementById('total-denise').textContent = formatCurrency(totalDenise);
    document.getElementById('total-familia').textContent = formatCurrency(totalFamilia);
    document.getElementById('total-geral').textContent = formatCurrency(totalIsrael + totalDenise + totalFamilia + totalOutros);
    
    const existingAddRow = document.getElementById('add-transaction-row');
    const isAddRowVisible = existingAddRow && !existingAddRow.classList.contains('hidden');
    transactionsTableBody.innerHTML = ''; 
    
    if(isAddRowVisible) {
        transactionsTableBody.innerHTML = `<tr id="add-transaction-row"></tr>`;
        toggleAddTransactionRow(true);
    } else {
        transactionsTableBody.innerHTML = `<tr id="add-transaction-row" class="hidden"></tr>`;
    }

    if (filteredTransactions.length === 0 && !isAddRowVisible) {
        transactionsTableBody.innerHTML += `<tr><td colspan="8" class="text-center py-10 text-gray-500 block">Nenhuma transação encontrada.</td></tr>`;
        document.getElementById('transactions-total-footer').textContent = formatCurrency(0);
        return;
    } 
    
    filteredTransactions.forEach(t => {
        const debtorText = t.devedor || 'Definir';
        const debtorClass = t.devedor ? `debtor-${t.devedor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
        const devedorTag = `<span class="debtor-tag ${debtorClass}">${debtorText}</span>`;

        const categoryTag = t.category_name 
            ? `<span class="px-2 py-1 rounded text-xs font-bold" style="background-color: ${t.category_color}22; color: ${t.category_color}">${t.category_name}</span>`
            : '<span class="text-gray-600 text-xs italic">Sem categoria</span>';

        const newRow = document.createElement('tr');
        newRow.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-800 last:border-b-0 group';
        
        let nomeDoCartao = 'Desconhecido';
        
        if (t.card_id && typeof cardsData !== 'undefined') {
            const cardInfo = cardsData.find(c => c.id == t.card_id);
            if (cardInfo) {
                nomeDoCartao = `${cardInfo.bank_name} - ${cardInfo.card_brand}`;
            }
        }
        
        if (nomeDoCartao === 'Desconhecido') {
            const selector = document.getElementById('card-selector');
            if (selector && selector.selectedIndex >= 0 && selector.value !== "0" && selector.value !== "") {
                nomeDoCartao = selector.options[selector.selectedIndex].text;
            } else {
                nomeDoCartao = 'Diversos Cartões';
            }
        }
        
        newRow.setAttribute('data-cartao', nomeDoCartao);
        
        // ==============================================================
        // A MÁGICA ESTÁ AQUI: TODOS OS 'data-label' FORAM ADICIONADOS
        // ==============================================================
        newRow.innerHTML = `
            <td data-label="DATA" class="px-4 py-5 whitespace-nowrap text-gray-400 editable-field-card" data-id="${t.id}" data-field="transaction_date"><span>${formatDate(t.transaction_date)}</span></td>
            <td data-label="ESTABELECIMENTO" class="px-4 py-5 editable-field-card" data-id="${t.id}" data-field="establishment"><span class="main-info font-medium text-white">${t.establishment}</span></td>
            <td data-label="CATEGORIA" class="px-4 py-5 editable-field-category cursor-pointer" data-id="${t.id}">${categoryTag}</td>
            <td data-label="DESCRIÇÃO" class="px-4 py-5 editable-field-card text-gray-300 italic" data-id="${t.id}" data-field="description"><span>${t.description || '-'}</span></td>
            <td data-label="DEVEDOR" class="px-4 py-5 whitespace-nowrap editable-field-card cursor-pointer" data-id="${t.id}" data-field="devedor">${devedorTag}</td>
            <td data-label="PARCELA" class="px-4 py-5 whitespace-nowrap text-gray-400 editable-field-card" data-id="${t.id}" data-field="details"><span>${t.details || 'N/A'}</span></td>
            <td data-label="VALOR" class="px-4 py-5 whitespace-nowrap text-right editable-field-card" data-id="${t.id}" data-field="amount"><span class="main-info text-white font-semibold">${formatCurrency(t.amount)}</span></td>
            <td data-label="AÇÕES" class="actions-cell px-2 py-5 text-center">
                <button class="p-2 rounded-md text-gray-500 hover:text-red-500 hover:bg-gray-700" data-action="delete-transaction" data-id="${t.id}" title="Apagar">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </td>
        `;
        transactionsTableBody.appendChild(newRow);
    });

    const totalAmountFooter = filteredTransactions.reduce((sum, t) => {
        if (t.devedor === 'Ignorar') return sum;
        const amount = parseFloat(t.amount);
        if (splitChecked && t.devedor === 'Familia') return sum + (amount / 2);
        return sum + amount;
    }, 0);

    document.getElementById('transactions-total-footer').textContent = formatCurrency(totalAmountFooter);
}


debtorFilter?.addEventListener('change', renderCardTransactions);
document.getElementById('cards-search-input')?.addEventListener('input', renderCardTransactions);

// AQUI ENTRA A LÓGICA DO NOVO BOTÃO FAMÍLIA (Onde antes ficava o checkbox antigo)
const btnSplitCard = document.getElementById('toggle-split-card');
if (btnSplitCard) {
    btnSplitCard.addEventListener('click', function() {
        isCardSplitEnabled = !isCardSplitEnabled; 

        if (isCardSplitEnabled) {
            this.classList.remove('bg-gray-800', 'hover:bg-gray-700', 'text-gray-300', 'border-gray-700');
            this.classList.add('bg-green-600', 'hover:bg-green-500', 'text-white', 'border-green-600');
            this.querySelector('i').classList.remove('text-blue-500');
            this.querySelector('i').classList.add('text-white');
        } else {
            this.classList.add('bg-gray-800', 'hover:bg-gray-700', 'text-gray-300', 'border-gray-700');
            this.classList.remove('bg-green-600', 'hover:bg-green-500', 'text-white', 'border-green-600');
            this.querySelector('i').classList.add('text-blue-500');
            this.querySelector('i').classList.remove('text-white');
        }

        renderCardTransactions(); 
    });
}

const btnSplitAccount = document.getElementById('toggle-split-account');
if (btnSplitAccount) {
    btnSplitAccount.addEventListener('click', function() {
        isAccountSplitEnabled = !isAccountSplitEnabled; 

        if (isAccountSplitEnabled) {
            this.classList.remove('bg-gray-800', 'text-gray-300', 'border-gray-700');
            this.classList.add('bg-green-600', 'text-white', 'border-green-600');
            this.querySelector('i').classList.replace('text-blue-500', 'text-white');
        } else {
            this.classList.add('bg-gray-800', 'text-gray-300', 'border-gray-700');
            this.classList.remove('bg-green-600', 'text-white', 'border-green-600');
            this.querySelector('i').classList.replace('text-white', 'text-blue-500');
        }

        // Recarrega a tabela para aplicar a divisão
        if (typeof renderAccountTransactions === 'function') {
            renderAccountTransactions();
        }
    });
}

const btnSplitAnalytics = document.getElementById('toggle-split-analytics');
if (btnSplitAnalytics) {
    btnSplitAnalytics.addEventListener('click', function() {
        // Inverte o estado
        window.isAnalyticsSplitEnabled = !window.isAnalyticsSplitEnabled; 

        // CHAMADA DA FUNÇÃO DE ATUALIZAÇÃO VISUAL
        updateSplitButtonVisual(this, window.isAnalyticsSplitEnabled);

        // Recarrega os dados
        if (typeof fetchAnalyticsData === 'function') {
            fetchAnalyticsData();
        }
    });
}

// Função auxiliar para evitar repetição de código
function updateSplitButtonVisual(btn, isEnabled) {
    const icon = btn.querySelector('i');
    if (isEnabled) {
        // ESTADO ATIVO (VERDE)
        btn.classList.remove('bg-gray-800', 'text-gray-300', 'border-gray-700');
        btn.classList.add('bg-green-600', 'text-white', 'border-green-600');
        if (icon) icon.classList.replace('text-blue-500', 'text-white');
    } else {
        // ESTADO DESATIVADO (NORMAL)
        btn.classList.remove('bg-green-600', 'text-white', 'border-green-600');
        btn.classList.add('bg-gray-800', 'text-gray-300', 'border-gray-700');
        if (icon) icon.classList.replace('text-white', 'text-blue-500');
    }
}
// ======================= LÓGICA DE CATEGORIAS (VERSÃO GESTÃO COMPLETA) =======================


        // 3. Alternar Modo Exclusão (-)
        function toggleCategoryDeleteMode() {
            isCategoryDeleteMode = !isCategoryDeleteMode;
            const btn = document.getElementById('toggle-delete-mode');
            if (btn) {
                btn.classList.toggle('ring-4', isCategoryDeleteMode);
                btn.classList.toggle('ring-white', isCategoryDeleteMode);
            }
            openCategoryModal(); 
        }


        
        // 5. Adicionar Nova Categoria (+)
        async function promptAddCategory() {
            const name = prompt("Nome da nova categoria:");
            if (!name) return;
            const color = prompt("Cor Hexadecimal (ex: #ff0000):", "#4F46E5");

            const formData = new FormData();
            formData.append('action', 'add_category');
            formData.append('name', name);
            formData.append('color', color || '#4F46E5');

            const res = await fetch('includes/api.php', { method: 'POST', body: formData }).then(r => r.json());
            if (res.success) {
                showToast(res.message);
                await fetchCategories();
                openCategoryModal();
            } else { showToast(res.message, 'error'); }
        }




        // Listeners e Inicialização
        document.getElementById('transactions-table-body').addEventListener('click', function(e) {
            const cell = e.target.closest('.editable-field-category');
            if (cell) {
                currentCatEditingId = cell.dataset.id;
                isCategoryDeleteMode = false; // Reseta o modo delete ao abrir para atribuir
                openCategoryModal();
            }
        });

        // --- Listeners da Previsão e Inicialização Final ---



        
if (infoFilter) {
    infoFilter.addEventListener('change', renderCardTransactions);
}

function makeCardCellEditable(cell) {
            const id = cell.dataset.id;
            const field = cell.dataset.field;
            const transaction = transactionsData.find(t => t.id == id);
            if (!transaction || field === 'devedor') return;

            const originalValue = transaction[field];
            const input = document.createElement('input');
            input.className = 'w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white outline-none focus:ring-2 focus:ring-indigo-500';

            if (field === 'amount') {
                input.type = 'text';
            input.setAttribute('dir', 'ltr');
            input.classList.add('text-right', 'pl-7'); // pl-7 dá o espaço para o prefixo

            // Criamos o envelope visual
            const wrapper = document.createElement('div');
            wrapper.className = 'relative flex items-center w-full';
            
            const prefix = document.createElement('span');
            prefix.className = 'absolute left-2 text-gray-500 text-xs pointer-events-none select-none';
            prefix.innerText = 'R$';

            // Montagem
            wrapper.appendChild(prefix);
            wrapper.appendChild(input);
            
            cell.innerHTML = '';
            cell.appendChild(wrapper);
            input.focus();
                let safeString = String(originalValue).replace(/[^\d.,-]/g, '').replace(',', '.');
                input.value = parseFloat(safeString || 0).toFixed(2).replace('.', ',');
                input.classList.add('text-right');
            } else {
                input.type = field === 'transaction_date' ? 'date' : 'text';
                input.value = originalValue || '';
            }
            
            cell.innerHTML = ''; cell.appendChild(input); input.focus();

            const saveChange = async () => {
                let newValue = input.value;
                let cleanOriginal = String(originalValue);
                if (field === 'amount') {
                    newValue = newValue.replace(/[^\d.,-]/g, '').replace(',', '.');
                    newValue = parseFloat(newValue || 0).toFixed(2);
                    cleanOriginal = cleanOriginal.replace(/[^\d.,-]/g, '').replace(',', '.');
                    cleanOriginal = parseFloat(cleanOriginal || 0).toFixed(2);
                }
                if (newValue !== cleanOriginal) {
                    const result = await apiCall('update_card_transaction_field', { method: 'POST', body: { id, field, value: newValue } });
                    if (result.success) {
                        transaction[field] = newValue;
                        showToast('Valor atualizado!');
                    }
                }
                renderCardTransactions();
            };

            input.addEventListener('blur', saveChange);
            input.addEventListener('keydown', e => { if (e.key === 'Enter') input.blur(); });
        }

        function sortTransactions() {
            transactionsData.sort((a, b) => {
                const valA = a[cardSortColumn];
                const valB = b[cardSortColumn];
                let comparison = 0;

                if (cardSortColumn === 'amount') {
                    comparison = parseFloat(valA) - parseFloat(valB);
                } else if (cardSortColumn === 'transaction_date') {
                    comparison = new Date(valA) - new Date(valB);
                } else {
                    comparison = (valA || '').localeCompare(valB || '', 'pt-BR', { sensitivity: 'base' });
                }
                
                return cardSortDirection === 'asc' ? comparison : -comparison;
            });
        }

        function updateSortIcons() {
            document.querySelectorAll('.sortable-header').forEach(header => {
                const icon = header.querySelector('.sort-icon');
                if (!icon) return;
                if (header.dataset.sort === cardSortColumn) {
                    icon.className = `sort-icon fas ${cardSortDirection === 'asc' ? 'fa-sort-up text-white' : 'fa-sort-down text-white'}`;
                } else {
                    icon.className = 'sort-icon fa-solid fa-sort'; 
                }
            });
        }

        function populateAccountFilters() {
            const yearSelect = document.getElementById('account-year-select');
            const monthsBar = document.getElementById('account-months-bar');
            
            const yearChanged = () => { currentYear = yearSelect.value; fetchAccountTransactions(); };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                populateAccountFilters();
                fetchAccountTransactions();
            };
            populateYearSelect(yearSelect, currentYear, yearChanged);
            populateMonthsBar(monthsBar, currentMonth, monthChanged);
        }

 

 // 1. FUNÇÃO QUE APENAS BUSCA NO BANCO DE DADOS
window.fetchAccountTransactions = async function() {
            // Agora ela busca direto as transações normais, sem fazer perguntas!
            const data = await apiCall('get_account_transactions', { params: { year: currentYear, month: currentMonth } });
            
            if (data && data.success) {
                // Salva na memória e manda desenhar
                window.accountTransactionsData = data.transactions; 
                window.renderAccountTransactions(); 
            }
        };

window.getFilteredAccountData = function() {
    if (!window.accountTransactionsData) return [];
    const debtorFilter = document.getElementById('account-debtor-filter')?.value || '';
    const searchFilter = (document.getElementById('account-search-input')?.value || '').toLowerCase();
    return window.accountTransactionsData.filter(t => {
        const matchDebtor = debtorFilter === '' || t.devedor === debtorFilter;
        const matchSearch = searchFilter === '' || (t.establishment && t.establishment.toLowerCase().includes(searchFilter));
        const matchStatus = accountStatusFilter === 'all' || (t.status || '').toLowerCase() === accountStatusFilter;
        return matchDebtor && matchSearch && matchStatus;
    });
};

window.renderAccountTransactions = function() {
    const tbody = document.getElementById('account-transactions-table-body');
    if (!tbody || !window.accountTransactionsData) return;
    
    // Limpa apenas as linhas dinâmicas para não remover o formulário de adição
    Array.from(tbody.querySelectorAll('.dynamic-row')).forEach(row => row.remove());

    let totalIsrael = 0, totalDenise = 0, totalFamilia = 0, totalOutros = 0, totalAmount = 0;

    const filteredData = window.getFilteredAccountData();

    // Tratamento para lista vazia
    if (filteredData.length === 0) {
        tbody.insertAdjacentHTML('beforeend', `<tr class="dynamic-row"><td colspan="8" class="px-6 py-8 text-center text-gray-500">Nenhum lançamento encontrado.</td></tr>`);
        
        // Zera o footer elegante se não houver dados
        const accountFooter = document.getElementById('account-transactions-total-footer');
        if (accountFooter) {
            accountFooter.textContent = formatCurrency(0);
            accountFooter.classList.remove('text-red-400');
            accountFooter.classList.add('text-blue-400');
        }
        return;
    }

    let htmlRows = '';
    const baseInputClass = "bg-transparent border border-transparent hover:border-gray-600 focus:border-indigo-500 focus:bg-gray-800 rounded px-2 py-1 outline-none transition-all w-full";

    filteredData.forEach(t => {
        const amt = parseFloat(t.amount || 0);
        totalAmount += amt;
        
        if (t.devedor !== 'Ignorar') {
            if (t.devedor === 'Israel') totalIsrael += amt;
            else if (t.devedor === 'Denise') totalDenise += amt;
            else if (t.devedor === 'Familia') totalFamilia += amt;
            else totalOutros += amt;
        }

        const inputVal = amt.toFixed(2).replace('.', ',');
        const categoryColor = t.category_color || '#9CA3AF';
        const categoryTag = `<div onclick="openCategoryModal(${t.id}, 'account_transactions')" class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md text-xs font-medium bg-gray-800 border border-gray-600 truncate max-w-[120px]" style="color: ${categoryColor};"><span class="w-2 h-2 rounded-full" style="background-color: ${categoryColor};"></span>${t.category_name || 'Sem Categoria'}</div>`;

        htmlRows += `
            <tr class="dynamic-row hover:bg-gray-750/50 transition-colors border-b border-gray-700/50 group">
                <td class="hidden md:table-cell px-2 py-2 w-10 text-center"><input type="checkbox" class="account-transaction-checkbox w-4 h-4 text-indigo-600 bg-gray-700 border-gray-600 rounded" value="${t.id}"></td>
                <td data-label="DATA" class="px-2 py-2 w-full md:w-[130px]"><input type="date" value="${t.transaction_date}" onchange="inlineUpdateAccount(${t.id}, 'transaction_date', this.value)" class="${baseInputClass} text-gray-300 text-sm"></td>
                <td data-label="ESTABELECIMENTO" class="px-2 py-2 min-w-[200px]"><input type="text" value="${t.establishment}" onchange="inlineUpdateAccount(${t.id}, 'establishment', this.value)" class="${baseInputClass} text-white font-medium"></td>
                <td data-label="CATEGORIA" class="px-2 py-2 w-full md:w-32 whitespace-nowrap">${categoryTag}</td>
                <td data-label="DEVEDOR" class="px-2 py-2 w-full md:w-32"><input type="text" value="${t.devedor || ''}" onchange="inlineUpdateAccount(${t.id}, 'devedor', this.value)" class="${baseInputClass} text-gray-400"></td>
                <td data-label="STATUS" class="px-2 py-2 w-full md:w-28 text-center">
                    <select onchange="inlineUpdateAccount(${t.id}, 'status', this.value)" class="status-select w-full md:w-auto text-xs ${t.status === 'pago' ? 'text-green-400' : 'text-yellow-400'} bg-transparent border-none">
                        <option value="pago" ${t.status === 'pago' ? 'selected' : ''}>Pago</option>
                        <option value="pendente" ${t.status === 'pendente' ? 'selected' : ''}>Pendente</option>
                    </select>
                </td>
                <td data-label="VALOR" class="px-2 py-2 w-full md:w-36 text-right">
                    <input type="text" value="${inputVal}" onchange="inlineUpdateAccount(${t.id}, 'amount', this.value)" class="${baseInputClass} text-white font-bold text-right">
                </td>
                <td data-label="AÇÕES" class="px-2 py-2 w-full md:w-20 text-center actions-cell">
                    <button onclick="deleteAccountTransaction(${t.id})" class="text-red-500 hover:text-red-400 p-2"><i class="fa-solid fa-trash"></i></button>
                </td>
            </tr>`;
    });

    // Lógica de Divisão de Família (Split) para a Conta Corrente
    const splitChecked = typeof isAccountSplitEnabled !== 'undefined' ? isAccountSplitEnabled : false;
    if (splitChecked) {
        const half = totalFamilia / 2;
        totalIsrael += half; 
        totalDenise += half; 
        totalFamilia = 0;
    }

    // 1. Insere as linhas na tabela
    tbody.insertAdjacentHTML('beforeend', htmlRows);

    // 2. Atualiza o NOVO CARD DE TOTAL (O span elegante)
    const accountFooter = document.getElementById('account-transactions-total-footer');
    if (accountFooter) {
        accountFooter.textContent = formatCurrency(totalAmount);
        
        // Aplica cores dinâmicas: Azul para positivo, Vermelho para negativo
        if (totalAmount < 0) {
            accountFooter.classList.remove('text-blue-400');
            accountFooter.classList.add('text-red-400');
        } else {
            accountFooter.classList.remove('text-red-400');
            accountFooter.classList.add('text-blue-400');
        }
    }

    // 3. Atualiza os cards de resumo de devedores
    document.getElementById('account-total-israel').textContent = formatCurrency(totalIsrael);
    document.getElementById('account-total-denise').textContent = formatCurrency(totalDenise);
    document.getElementById('account-total-familia').textContent = formatCurrency(totalFamilia);
    document.getElementById('account-total-geral').textContent = formatCurrency(totalIsrael + totalDenise + totalFamilia + totalOutros);
};


        

// ==========================================================================
// FUNÇÕES GLOBAIS DE CONTA CORRENTE E CATEGORIAS (VERSÃO UNIFICADA)
// ==========================================================================

// Variável para guardar a categoria antes de salvar
window.tempAddAccountCategoryId = null;

// 1. ABRIR/FECHAR LINHA DE LANÇAMENTO
window.toggleAddAccountRow = function(show = null) {
    const addRow = document.getElementById('add-account-row');
    if (!addRow) return;

    const shouldShow = (show !== null) ? show : addRow.classList.contains('hidden');

    if (shouldShow) {
        addRow.classList.remove('hidden');
        // REMOVIDO: addRow.style.display = 'table-row'; (O CSS agora decide se é row ou flex)
        window.tempAddAccountCategoryId = null;
        
        addRow.innerHTML = `
            <td class="hidden md:table-cell px-2 py-2 text-center"><input type="hidden" id="new-account-id"></td>
            <td data-label="DATA" class="px-2 py-2">
                <input type="date" id="new-account-date" class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 focus:outline-none">
            </td>
            <td data-label="ESTABELECIMENTO" class="px-2 py-2">
                <input type="text" id="new-account-establishment" placeholder="Ex: Mercado..." class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 focus:outline-none">
            </td>
            <td data-label="CATEGORIA" class="px-2 py-2 text-center">
                <button id="add-account-cat-btn" onclick="openCategoryModal('NEW', 'account')" class="w-full md:w-auto text-xs bg-gray-600 hover:bg-gray-500 text-gray-300 px-2 py-1 rounded transition-all">Selecionar</button>
            </td>
            <td data-label="DEVEDOR" class="px-2 py-2">
                <input type="text" id="new-account-devedor" placeholder="Devedor..." class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm focus:border-indigo-500 focus:outline-none">
            </td>
            <td data-label="STATUS" class="px-2 py-2 text-center">
                <select id="new-account-status" class="bg-gray-900 border border-gray-600 rounded px-2 py-1 text-white text-xs focus:border-indigo-500 w-full md:w-auto cursor-pointer">
                    <option value="pendente">Pendente</option>
                    <option value="pago">Pago</option>
                </select>
            </td>
            <td data-label="VALOR" class="px-2 py-2">
                <input type="text" id="new-account-amount" placeholder="R$ 0,00" class="bg-gray-900 border border-gray-600 rounded px-2 py-1.5 w-full text-white text-sm text-right focus:border-indigo-500" dir="rtl">
            </td>
            <td data-label="AÇÕES" class="px-2 py-2 text-center whitespace-nowrap actions-cell">
                <div class="flex justify-center gap-2">
                    <button onclick="saveNewAccountTransaction()" class="flex-1 md:flex-none text-green-500 hover:text-green-400 p-2 rounded bg-gray-700 transition-colors">
                        <i class="fa-solid fa-check"></i> <span class="md:hidden ml-1">Salvar</span>
                    </button>
                    <button onclick="toggleAddAccountRow(false)" class="flex-1 md:flex-none text-red-500 hover:text-red-400 p-2 rounded bg-gray-700 transition-colors">
                        <i class="fa-solid fa-xmark"></i> <span class="md:hidden ml-1">Cancelar</span>
                    </button>
                </div>
            </td>
        `;
        
        // Foco na data
        const dateInput = document.getElementById('new-account-date');
        if (dateInput) {
            const now = new Date();
            dateInput.valueAsDate = (currentYear == now.getFullYear() && currentMonth == (now.getMonth() + 1)) ? now : new Date(currentYear, currentMonth - 1, 1);
            setTimeout(() => dateInput.focus(), 100);
        }
    } else {
        addRow.classList.add('hidden');
        addRow.innerHTML = ''; 
    }
};

// 2. SALVAR NOVO LANÇAMENTO
window.saveNewAccountTransaction = async function() {
    const date = document.getElementById('new-account-date');
    const est = document.getElementById('new-account-establishment');
    const amount = document.getElementById('new-account-amount');
    const devedor = document.getElementById('new-account-devedor');
    const status = document.getElementById('new-account-status'); // Agora é um select!

    if (!date || !est || !amount) { showToast("Erro interno: Campos não encontrados.", "error"); return; }
    if (!date.value || !est.value || !amount.value) { showToast("Preencha Data, Estabelecimento e Valor!", "error"); return; }

    let rawAmount = amount.value.replace('R$', '').trim().replace(',', '.');

    const fd = new FormData();
    fd.append('action', 'add_account_transaction');
    fd.append('transaction_date', date.value);
    fd.append('establishment', est.value);
    fd.append('amount', rawAmount);
    fd.append('devedor', devedor && devedor.value ? devedor.value : ''); 
    fd.append('status', status ? status.value : 'pendente');
    
    // Anexa a categoria escolhida no modal
    if (window.tempAddAccountCategoryId) {
        fd.append('category_id', window.tempAddAccountCategoryId);
    }

    // Pega a categoria que a IA ou a Regra preencheu invisivelmente (se houver)
    const catId = document.getElementById('new-account-category-id')?.value;
    if (catId) fd.append('category_id', catId);

    try {
        const res = await apiCall('add_account_transaction', { method: 'POST', body: fd });
        if (res && res.success) {
            showToast("Lançamento adicionado!");
            window.toggleAddAccountRow(false); 
            if (typeof window.fetchAccountTransactions === 'function') {
                fetchAccountTransactions();
            }
        } else {
            showToast(res?.message || "Erro ao salvar.", "error");
        }
    } catch (error) { showToast("Erro de comunicação com o servidor.", "error"); }
};
// FUNÇÃO DE ATUALIZAÇÃO INLINE (Com atualização visual imediata)
window.inlineUpdateAccount = async function(id, field, value) {
            const fd = new FormData();
            fd.append('action', 'inline_update_account');
            fd.append('id', id);
            fd.append('field', field);
            
            let processedValue = value;
            if (field === 'amount') {
                // TRATOR DE LIMPEZA: Remove símbolos e garante o ponto decimal para o banco
                let clean = String(value).replace(/[^\d.,-]/g, '');
                if (clean.includes(',') && clean.includes('.')) clean = clean.replace(/\./g, '');
                clean = clean.replace(',', '.');
                processedValue = parseFloat(clean || 0).toFixed(2);
            }
            
            fd.append('value', processedValue);

            const data = await apiCall('inline_update_account', { method: 'POST', body: fd });
            
            if (data && data.success) {
                if (window.accountTransactionsData) {
                    const index = window.accountTransactionsData.findIndex(t => t.id == id);
                    if (index !== -1) {
                        // Atualiza com o valor limpo na memória local
                        window.accountTransactionsData[index][field] = processedValue;
                    }
                }
                window.renderAccountTransactions(); // Redesenha a tabela imediatamente
            } else {
                showToast("Erro ao salvar", "error");
                window.fetchAccountTransactions(); 
            }
        };
      window.deleteAccountTransaction = async function(id, isPermanent = false) {
            const confirmMessage = isPermanent 
                ? "Tem certeza que deseja excluir DEFINITIVAMENTE esta transação? Essa ação não pode ser desfeita." 
                : "Deseja mover esta transação para a lixeira?";

            if (!confirm(confirmMessage)) return;

            const actionName = isPermanent ? 'permanent_delete_account_transaction' : 'delete_account_transaction';

            const fd = new FormData();
            fd.append('action', actionName);
            fd.append('id', id);

            const result = await apiCall(actionName, { method: 'POST', body: fd });
            
            if (result && result.success) {
                showToast(isPermanent ? 'Transação excluída permanentemente!' : 'Transação movida para a lixeira!');
                
                // Atualiza a tabela principal
                if (typeof fetchAccountTransactions === 'function') fetchAccountTransactions();
                
                // MÁGICA VISUAL: Se você estiver apagando permanentemente, recarrega a Lixeira para o item sumir da sua frente!
                if (isPermanent) {
                    // Procure qual destas funções você usa para abrir/recarregar sua lixeira e deixe apenas ela:
                    if (typeof openTrashModal === 'function') openTrashModal();
                    if (typeof fetchTrashTransactions === 'function') fetchTrashTransactions();
                }
            } else {
                showToast(result.message || 'Erro ao excluir.', 'error');
            }
        };

        document.addEventListener('click', e => {
            const actionTarget = e.target.closest('[data-action]');
            if (!actionTarget) return;
            const action = actionTarget.dataset.action;
            const id = actionTarget.dataset.id;

            switch(action) {
                case 'delete-account-transaction':
                    if (confirm('Tem certeza que deseja apagar esta transação?')) {
                        apiCall('delete_account_transaction', { method: 'POST', body: { id } }).then(r => {
                            if (r.success) { showToast('Transação apagada.'); fetchAccountTransactions(); }
                        });
                    }
                    break;
                    apiCall('add_account_transaction', { method: 'POST', body: data }).then(r => {
                        if (r.success) {
                            showToast(r.message);
                            fetchAccountTransactions();
                        } else {
                            showToast(r.message || 'Erro ao salvar.', 'error');
                        }
                    });
                    break;
                case 'cancel-add-account':
                    toggleAddAccountRow(false);
                    break;
            }
        });
 
 function makeAccountCellEditable(cell) {
    const id = cell.dataset.id;
    const field = cell.dataset.field;
    const transaction = accountTransactionsData.find(t => t.id == id);
    
    if (!transaction || field === 'devedor' || field === 'status') return;

    const originalValue = transaction[field];
    
    // Criamos o input básico
    const input = document.createElement('input');
    // Note que removi o 'w-full' daqui para podermos controlar o tamanho no caso do valor
    input.className = 'bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white outline-none focus:ring-2 focus:ring-indigo-500';

    // Div que vai envolver o input
    const wrapper = document.createElement('div');
    wrapper.className = 'flex items-center w-full';

    switch (field) {
        case 'transaction_date':
            input.type = 'date';
            input.value = originalValue;
            input.classList.add('w-full');
            wrapper.appendChild(input);
            break;

        case 'amount':
            input.type = 'text';
            input.setAttribute('dir', 'ltr'); 
            
            let safeString = String(originalValue).replace(/[^\d.,-]/g, '');
            if (safeString.includes(',') && safeString.includes('.')) safeString = safeString.replace(/\./g, '');
            safeString = safeString.replace(',', '.');
            const finalValue = parseFloat(safeString || 0).toFixed(2).replace('.', ',');
            input.value = finalValue;
            
            // Adicionado o min-w-0 aqui também!
            input.className = 'col-start-1 row-start-1 bg-transparent text-white font-bold text-right outline-none w-full min-w-0';
            
            const gridDiv = document.createElement('div');
            gridDiv.className = 'grid items-center';
            
            const hiddenSpan = document.createElement('span');
            hiddenSpan.className = 'col-start-1 row-start-1 invisible whitespace-pre font-bold text-right pointer-events-none';
            hiddenSpan.textContent = finalValue;
            
            input.addEventListener('input', function() {
                hiddenSpan.textContent = this.value || '0';
            });
            
            gridDiv.appendChild(hiddenSpan);
            gridDiv.appendChild(input);
            
            const visualWrapper = document.createElement('div');
            visualWrapper.className = 'flex items-center bg-gray-700 border border-gray-600 focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500 rounded px-1';
            
            const prefix = document.createElement('span');
            prefix.className = 'text-white font-bold mr-1 select-none';
            prefix.innerText = 'R$';
            
            visualWrapper.appendChild(prefix);
            visualWrapper.appendChild(gridDiv);
            
            wrapper.className = 'flex justify-end items-center w-full';
            wrapper.appendChild(visualWrapper);
            break;

        default:
            input.type = 'text';
            input.value = originalValue || '';
            input.classList.add('w-full');
            wrapper.appendChild(input);
            break;
    }
    
    cell.innerHTML = '';
    cell.appendChild(wrapper);
    input.focus();

    const saveChange = async () => {
        let newValue = input.value;
        let cleanOriginal = String(originalValue);

        if (field === 'amount') {
            newValue = newValue.replace(/[^\d.,-]/g, '');
            if (newValue.includes(',') && newValue.includes('.')) newValue = newValue.replace(/\./g, '');
            newValue = newValue.replace(',', '.');
            newValue = parseFloat(newValue || 0).toFixed(2);
            
            cleanOriginal = cleanOriginal.replace(/[^\d.,-]/g, '');
            if (cleanOriginal.includes(',') && cleanOriginal.includes('.')) cleanOriginal = cleanOriginal.replace(/\./g, '');
            cleanOriginal = cleanOriginal.replace(',', '.');
            cleanOriginal = parseFloat(cleanOriginal || 0).toFixed(2);
        }
        
        if (newValue !== cleanOriginal) {
            const result = await apiCall('update_account_transaction_field', { method: 'POST', body: { id, field, value: newValue } });
            if (result.success) {
                transaction[field] = newValue;
                showToast('Campo atualizado com sucesso.');
            } else {
                showToast(result.message || 'Erro ao atualizar.', 'error');
            }
        }
        renderAccountTransactions();
    };

    input.addEventListener('blur', saveChange);
    input.addEventListener('keydown', e => {
        if (e.key === 'Enter') input.blur();
        if (e.key === 'Escape') renderAccountTransactions();
    });
}

        document.getElementById('account-transactions-table-body').addEventListener('click', e => {
            const editableCell = e.target.closest('.editable-field-account');
            if (editableCell && !editableCell.querySelector('input')) {
                const field = editableCell.dataset.field;
                if (field === 'devedor') {
                    openDebtorModal(editableCell, 'account');
                } else {
                    makeAccountCellEditable(editableCell);
                }
            }
        });

        document.getElementById('account-transactions-table-body').addEventListener('change', e => {
            if (e.target.classList.contains('account-status-select')) {
                const id = e.target.dataset.id;
                const status = e.target.value;
                 apiCall('update_account_transaction_field', { method: 'POST', body: {id: id, field: 'status', value: status} })
                    .then(res => { 
                        if(res.success) { 
                            showToast('Status atualizado!'); 
                            const transaction = accountTransactionsData.find(t=> t.id == id);
                            if(transaction) transaction.status = status;
                            renderAccountTransactions(); 
                        }
                    });
            }
        });


        document.getElementById('account-show-add-btn').addEventListener('click', () => toggleAddAccountRow(true));
        document.getElementById('account-search-input').addEventListener('input', renderAccountTransactions);
        document.getElementById('account-debtor-filter').addEventListener('change', renderAccountTransactions);
        document.getElementById('account-delete-all-btn').addEventListener('click', async () => {
            const visibleIds = accountTransactionsData
                .filter(t => {
                    const searchMatch = !document.getElementById('account-search-input').value || t.establishment.toLowerCase().includes(document.getElementById('account-search-input').value.toLowerCase());
                    const debtorFilterVal = document.getElementById('account-debtor-filter').value;
                    let debtorMatch = true;
                    if(debtorFilterVal) {
                        debtorMatch = debtorFilterVal === 'Outros' ? !t.devedor : t.devedor === debtorFilterVal;
                    }
                    return searchMatch && debtorMatch;
                })
                .map(t => t.id);

            if (visibleIds.length === 0) {
                showToast('Nenhuma transação visível para apagar.', 'error');
                return;
            }
            if (confirm(`Tem certeza que deseja apagar as ${visibleIds.length} transações visíveis?`)) {
                const result = await apiCall('delete_all_account_transactions', { method: 'POST', body: { ids: visibleIds } });
                if (result.success) {
                    showToast(result.message);
                    fetchAccountTransactions();
                }
            }
        });
      
        async function fetchSettings() {
             const result = await apiCall('get_settings');
             if(result.success) {
                const settingsList = document.getElementById('settings-list');
                settingsList.innerHTML = '';
                result.settings.forEach(setting => {
                    let settingHTML = '';
                    if (setting.type === 'toggle') {
                        settingHTML = `
                        <div class="p-6 flex items-center justify-between">
                            <div><p class="font-semibold text-white">${setting.label}</p><p class="text-sm text-gray-400">${setting.description}</p></div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" ${setting.value ? 'checked' : ''} class="sr-only peer" data-key="${setting.key}">
                                <div class="w-11 h-6 bg-gray-600 rounded-full peer peer-focus:ring-4 peer-focus:ring-indigo-800 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                            </label>
                        </div>`;
                    } else if (setting.type === 'text') {
                        settingHTML = `
                        <div class="p-6">
                            <div>
                                <p class="font-semibold text-white">${setting.label}</p>
                                <p class="text-sm text-gray-400 mb-3">${setting.description}</p>
                            </div>
                            <input type="text" value="${setting.value}" data-key="${setting.key}" placeholder="Digite os nomes aqui..." class="w-full bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 setting-input-text">
                        </div>`;
                    }
                    settingsList.insertAdjacentHTML('beforeend', settingHTML);
                });
            }
        }
        
        document.getElementById('settings-list').addEventListener('change', async e => {
            if(e.target.type === 'checkbox') {
                const key = e.target.dataset.key, value = e.target.checked;
                const result = await apiCall('update_setting', {method: 'POST', body: {key, value}});
                if (result.success) showToast(result.message);
            }
        });

        document.getElementById('settings-list').addEventListener('blur', async e => {
            const target = e.target;
            if (target.classList.contains('setting-input-text')) {
                const key = target.dataset.key;
                const value = target.value;
                const result = await apiCall('update_setting', {method: 'POST', body: {key, value}});
                if (result.success) {
                    showToast(result.message);
                    populateDebtorFilter(); 
                }
            }
        }, true);

        function openFullReportModal() {
            const modal = document.getElementById('full-report-modal');
            const content = document.getElementById('full-report-content');
            
            modal.classList.remove('hidden');
            setTimeout(() => modal.style.opacity = 1, 10); 
            
            content.innerHTML = `
                <div class="text-center py-10">
                    <i class="fas fa-spinner fa-spin text-4xl text-indigo-400"></i>
                    <p class="mt-4 text-gray-400">Gerando relatório completo, por favor aguarde...</p>
                </div>`;

            apiCall('get_full_report').then(result => {
                if (result.success) {
                    renderFullReport(result.data);
                } else {
                    content.innerHTML = `<p class="text-center text-red-400">Erro ao carregar o relatório: ${result.message}</p>`;
                }
            });
        }

        function renderFullReport(data) {
            const content = document.getElementById('full-report-content');

            const renderInvoiceList = (invoices) => {
                if (!invoices || invoices.length === 0) {
                    return '<p class="text-sm text-gray-500 italic mt-2">Nenhuma fatura encontrada nesta categoria.</p>';
                }
                return `<ul class="space-y-2 mt-3 list-disc list-inside text-gray-300">
                    ${invoices.map(inv => `
                        <li class="border-b border-gray-700/50 pb-1">
                            <span class="font-semibold text-white">${inv.vendor}</span>: 
                            <span class="text-indigo-300 font-medium">${formatCurrency(inv.amount)}</span> 
                            <span class="text-xs text-gray-400">(${inv.month_name}/${inv.year})</span>
                        </li>
                    `).join('')}
                </ul>`;
            };

            content.innerHTML = `
                <div class="bg-gray-900/50 p-5 rounded-xl border border-green-700/50">
                    <h3 class="text-xl font-semibold text-green-400">Total Pago</h3>
                    <p class="mt-2 text-gray-300">Desde o início, você já pagou um total de <strong class="text-2xl text-white">${formatCurrency(data.paid_summary.overall_total)}</strong>.</p>
                    
                    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 mt-4 text-sm">
                        <div>
                            <h4 class="font-semibold text-gray-200 mb-2">Detalhado por Ano:</h4>
                            <ul class="space-y-1">${data.paid_summary.by_year.map(item => `<li><span class="font-bold">${item.year}:</span> ${formatCurrency(item.total)}</li>`).join('')}</ul>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-200 mb-2">Consolidado por Mês:</h4>
                            <ul class="space-y-1">${data.paid_summary.by_month.map(item => `<li><span class="font-bold">${item.month_name}:</span> ${formatCurrency(item.total)}</li>`).join('')}</ul>
                        </div>
                    </div>
                </div>

                <div class="grid md:grid-cols-3 gap-6">
                    <div class="bg-gray-900/50 p-5 rounded-xl border border-yellow-700/50">
                        <h3 class="text-xl font-semibold text-yellow-400">Total Pendente</h3>
                        ${renderInvoiceList(data.pending_invoices)}
                    </div>

                    <div class="bg-gray-900/50 p-5 rounded-xl border border-blue-700/50">
                        <h3 class="text-xl font-semibold text-blue-400">Vencendo</h3>
                        ${renderInvoiceList(data.upcoming_invoices)}
                    </div>

                    <div class="bg-gray-900/50 p-5 rounded-xl border border-red-700/50">
                        <h3 class="text-xl font-semibold text-red-400">Vencidos</h3>
                        ${renderInvoiceList(data.overdue_invoices)}
                    </div>
                </div>
            `;
        }

        function closeFullReportModal() {
            const modal = document.getElementById('full-report-modal');
            modal.style.opacity = 0;
            setTimeout(() => modal.classList.add('hidden'), 300);
            if (analyticsYearSelect.value === 'all') {
                analyticsYearSelect.value = currentYear;
            }
        }

        document.getElementById('close-report-modal-btn').addEventListener('click', closeFullReportModal);
        document.getElementById('full-report-modal').addEventListener('click', (e) => {
            if (e.target.id === 'full-report-modal') {
                closeFullReportModal();
            }
        });
        
// ======================= NOVO CÓDIGO JAVASCRIPT PARA LEMBRETES =======================
async function fetchAndApplyReminderStatus() {
            const data = await apiCall('get_reminders_status', { params: { year: currentYear, month: currentMonth } });
            
            document.querySelectorAll('.reminder-card').forEach(card => {
                card.classList.remove('paid', 'added');
            });

            if (data?.success && data.statuses) {
                data.statuses.forEach(item => {
                    const card = document.querySelector(`.reminder-card[data-name="${item.reminder_name}"]`);
                    if (card) {
                        if (item.status == 1) {
                            card.classList.add('added');
                        } else if (item.status == 2) {
                            card.classList.add('paid');
                        }
                    }
                });
            }
        }
        
document.getElementById('reminder-cards-container').addEventListener('click', async (e) => {
            const card = e.target.closest('.reminder-card');
            if (!card) return;

            const name = card.dataset.name;
            let newStatus = 0; // 0: Padrão, 1: Adicionada (Amarelo), 2: Paga (Verde)

            // Determina o próximo estado baseado no estado atual
            if (card.classList.contains('paid')) { // Se está Verde (paga), volta para o Padrão
                newStatus = 0;
            } else if (card.classList.contains('added')) { // Se está Amarelo (adicionada), vai para Verde (paga)
                newStatus = 2;
            } else { // Se está no Padrão, vai para Amarelo (adicionada)
                newStatus = 1;
            }

            const result = await apiCall('toggle_reminder_status', {
                method: 'POST',
                body: {
                    name: name,
                    year: currentYear,
                    month: currentMonth,
                    status: newStatus
                }
            });

            if (result.success) {
                // Atualiza a interface
                card.classList.remove('added', 'paid');
                if (newStatus === 1) {
                    card.classList.add('added');
                } else if (newStatus === 2) {
                    card.classList.add('paid');
                }
            } else {
                showToast('Erro ao atualizar o status do lembrete.', 'error');
            }
        });
        // ===================================================================================

        
        
        // --- FUNÇÕES PARA A TELA DE DEBUG ---
        function populateDebugFilters() {
            const filtersChanged = () => {
                currentYear = parseInt(debugYearSelect.value);
                fetchComparisonData();
            };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                populateDebugFilters(); // Repopulate to update active button
                fetchComparisonData();
            };
            populateYearSelect(debugYearSelect, currentYear, filtersChanged);
            populateMonthsBar(debugMonthsBar, currentMonth, monthChanged);
        }

        async function fetchComparisonData() {
            const id1 = cardSelector1.value;
            const id2 = cardSelector2.value;

            if (!id1 && !id2) {
                renderComparison([], []);
                return;
            }

            const result = await apiCall('get_comparison_data', {
                params: {
                    card_id_1: id1,
                    card_id_2: id2,
                    year: currentYear,
                    month: currentMonth
                }
            });

            if (result.success) {
                renderComparison(result.data.transactions1, result.data.transactions2);
            }
        }
        
function renderComparison(transactions1, transactions2) {
            comparisonTableBody.innerHTML = '';
            
            const total1 = transactions1.reduce((sum, t) => sum + parseFloat(t.amount), 0);
            const total2 = transactions2.reduce((sum, t) => sum + parseFloat(t.amount), 0);
            totalCard1.textContent = formatCurrency(total1);
            totalCard2.textContent = formatCurrency(total2);

            if (transactions1.length === 0 && transactions2.length === 0) {
                const setCmp = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
                setCmp('cmp-kpi-matched', '0 itens');
                setCmp('cmp-kpi-only1', '0 itens');
                setCmp('cmp-kpi-only2', '0 itens');
                setCmp('cmp-kpi-diff', 'R$ 0,00');
                comparisonTableBody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-gray-500">Selecione ao menos um cartão para ver as transações.</td></tr>`;
                return;
            }

            const matchedPairs = [];
            const unmatched1 = [];
            
            const transactions2Map = new Map();
            for (const t2 of transactions2) {
                const amountKey = parseFloat(t2.amount).toFixed(2);
                if (!transactions2Map.has(amountKey)) {
                    transactions2Map.set(amountKey, []);
                }
                transactions2Map.get(amountKey).push(t2);
            }

            for (const t1 of transactions1) {
                const amountKey = parseFloat(t1.amount).toFixed(2);
                const potentialMatches = transactions2Map.get(amountKey);

                if (potentialMatches && potentialMatches.length > 0) {
                    const t2 = potentialMatches.shift();
                    matchedPairs.push({ t1, t2 });
                } else {
                    unmatched1.push(t1);
                }
            }
            
            const unmatched2 = Array.from(transactions2Map.values()).flat();

            const sortFn = (item) => parseFloat(item.amount);
            const pairSortFn = (a, b) => parseFloat(a.t1.amount) - parseFloat(b.t1.amount);
            
            unmatched1.sort((a, b) => sortFn(a) - sortFn(b));
            unmatched2.sort((a, b) => sortFn(a) - sortFn(b));
            matchedPairs.sort(pairSortFn);

            // Atualiza KPIs de Conciliação
            const setCmp = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setCmp('cmp-kpi-matched', `${matchedPairs.length} ${matchedPairs.length === 1 ? 'item' : 'itens'}`);
            setCmp('cmp-kpi-only1', `${unmatched1.length} ${unmatched1.length === 1 ? 'item' : 'itens'}`);
            setCmp('cmp-kpi-only2', `${unmatched2.length} ${unmatched2.length === 1 ? 'item' : 'itens'}`);
            const diffCmp = total1 - total2;
            const diffEl = document.getElementById('cmp-kpi-diff');
            if (diffEl) {
                diffEl.textContent = formatCurrency(diffCmp);
                diffEl.className = `text-xl font-bold mt-1.5 ${Math.abs(diffCmp) < 0.01 ? 'text-green-400' : 'text-red-400'}`;
            }
            
            const emptyContent = `<td class="px-4 py-2 text-sm">-</td><td class="px-4 py-2 text-sm">-</td><td class="px-4 py-2 text-sm text-right">-</td>`;

            for (const t1 of unmatched1) {
                const row = document.createElement('tr');
                row.className = "border-b border-gray-700/50 comparison-missing";
                const content1 = `<td class="px-4 py-2 text-sm whitespace-nowrap">${formatDate(t1.transaction_date)}</td><td class="px-4 py-2 text-sm">${t1.establishment}</td><td class="px-4 py-2 text-sm text-right font-medium">${formatCurrency(t1.amount)}</td>`;
                row.innerHTML = `${content1}<td class="comparison-separator"></td>${emptyContent}`;
                comparisonTableBody.appendChild(row);
            }

            for (const t2 of unmatched2) {
                const row = document.createElement('tr');
                row.className = "border-b border-gray-700/50 comparison-missing";
                const content2 = `<td class="px-4 py-2 text-sm whitespace-nowrap">${formatDate(t2.transaction_date)}</td><td class="px-4 py-2 text-sm">${t2.establishment}</td><td class="px-4 py-2 text-sm text-right font-medium">${formatCurrency(t2.amount)}</td>`;
                row.innerHTML = `${emptyContent}<td class="comparison-separator"></td>${content2}`;
                comparisonTableBody.appendChild(row);
            }

            for (const pair of matchedPairs) {
                const { t1, t2 } = pair;
                const row = document.createElement('tr');
                row.className = "border-b border-gray-700/50";
                
                // CORREÇÃO FINAL:
                // Como este grupo já foi combinado pelo valor, aplicamos 'comparison-match' (verde) diretamente.
                row.classList.add('comparison-match');

                const content1 = `<td class="px-4 py-2 text-sm whitespace-nowrap">${formatDate(t1.transaction_date)}</td><td class="px-4 py-2 text-sm">${t1.establishment}</td><td class="px-4 py-2 text-sm text-right font-medium">${formatCurrency(t1.amount)}</td>`;
                const content2 = `<td class="px-4 py-2 text-sm whitespace-nowrap">${formatDate(t2.transaction_date)}</td><td class="px-4 py-2 text-sm">${t2.establishment}</td><td class="px-4 py-2 text-sm text-right font-medium">${formatCurrency(t2.amount)}</td>`;
                
                row.innerHTML = `${content1}<td class="comparison-separator"></td>${content2}`;
                comparisonTableBody.appendChild(row);
            }
        }
        
        cardSelector1.addEventListener('change', fetchComparisonData);
        cardSelector2.addEventListener('change', fetchComparisonData);


async function initialize() {
            // 1. Carrega as categorias do banco de dados
            await fetchCategories(); 

            // 2. Carrega a data de referência (mês/ano) do servidor
            const result = await apiCall('get_latest_card_invoice_month');
            if (result && result.success) {
                currentMonth = result.month;
                currentYear = result.year;
            }

            // 3. Configura os links de navegação da barra lateral
            navLinks.forEach(link => {
                link.addEventListener('click', e => {
                    e.preventDefault();
                    switchView(link.dataset.view);
                });
            });
            
            // 4. Carrega as definições gerais
            const settingsResult = await apiCall('get_settings');
            if (settingsResult.success) {
                // Dentro do seu bloco de carregamento de configurações:
const splitSetting = settingsResult.settings.find(s => s.key === 'split_familia_analytics');
if (splitSetting) {
    window.isAnalyticsSplitEnabled = (splitSetting.value === true || splitSetting.value === "1");
    
    const btnSplitAnalytics = document.getElementById('toggle-split-analytics');
    if (btnSplitAnalytics) {
        // Usa a mesma função para definir a cor inicial correta
        updateSplitButtonVisual(btnSplitAnalytics, window.isAnalyticsSplitEnabled);
    }
 }
}

            // 5. Restaura a tela da URL (#view) ou a última tela acessada (padrão: upload)
            const validViews = Array.from(views).map(v => v.dataset.viewContent);
            const hashView = window.location.hash ? window.location.hash.replace('#', '') : '';
            let savedView = '';
            try { savedView = localStorage.getItem('financeiro_last_view') || ''; } catch (e) {}
            const initialView = validViews.includes(hashView) ? hashView : (validViews.includes(savedView) ? savedView : 'upload');
            switchView(initialView);

            window.addEventListener('hashchange', () => {
                const h = window.location.hash.replace('#', '');
                if (validViews.includes(h)) switchView(h);
            });
        }
// ======================= FUNÇÕES PARA RECEITAS =======================

        function populateRevenueFilters() {
            const yearSelect = document.getElementById('receitas-year-select');
            const monthsBar = document.getElementById('receitas-months-bar');
            const debtorFilter = document.getElementById('receitas-debtor-filter');

            populateYearSelect(yearSelect, currentYear, () => { currentYear = yearSelect.value; fetchRevenues(); });
            populateMonthsBar(monthsBar, currentMonth, (month) => { 
                currentMonth = month; 
                populateRevenueFilters(); 
                fetchRevenues(); 
            });
            debtorFilter.addEventListener('change', renderRevenues);
            document.getElementById('receitas-search-input').addEventListener('input', renderRevenues);
        }

        async function fetchRevenues() {
            toggleAddRevenueRow(false); 
            const result = await apiCall('get_revenues', { params: { year: currentYear, month: currentMonth } });
            if (result.success) {
                revenuesData = result.revenues;
                renderRevenues();
            }
        }

        window.getFilteredRevenuesData = function() {
            const searchTerm = (document.getElementById('receitas-search-input')?.value || '').toLowerCase();
            const selectedDebtor = document.getElementById('receitas-debtor-filter')?.value || '';
            return revenuesData.filter(r => {
                const searchMatch = !searchTerm || (r.establishment && r.establishment.toLowerCase().includes(searchTerm));
                const debtorMatch = !selectedDebtor || r.debtor === selectedDebtor;
                const statusMatch = revenueStatusFilter === 'all' || (r.status || '').toLowerCase() === revenueStatusFilter;
                return searchMatch && debtorMatch && statusMatch;
            });
        };

        function renderRevenues() {
    const tableBody = document.getElementById('revenues-table-body');
    const searchTerm = (document.getElementById('receitas-search-input')?.value || '').toLowerCase();
    const selectedDebtor = document.getElementById('receitas-debtor-filter')?.value || '';

    // KPIs de Receitas
    const baseRev = revenuesData.filter(r => {
        const searchMatch = !searchTerm || (r.establishment && r.establishment.toLowerCase().includes(searchTerm));
        const debtorMatch = !selectedDebtor || r.debtor === selectedDebtor;
        return searchMatch && debtorMatch;
    });
    let kRec = 0, kPend = 0, kSal = 0, kExt = 0;
    baseRev.forEach(r => {
        const v = parseFloat(r.amount || 0);
        if ((r.status || '').toLowerCase() === 'recebido') kRec += v; else kPend += v;
        if (r.is_salary == 1) kSal += v; else kExt += v;
    });
    const setRevKpi = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = formatCurrency(v); };
    setRevKpi('rev-kpi-received', kRec);
    setRevKpi('rev-kpi-pending', kPend);
    setRevKpi('rev-kpi-salary', kSal);
    setRevKpi('rev-kpi-extra', kExt);

    let filteredData = window.getFilteredRevenuesData();

    const isAddRowVisible = tableBody.querySelector('#add-revenue-row') && !tableBody.querySelector('#add-revenue-row').classList.contains('hidden');
    tableBody.innerHTML = '';
    if (isAddRowVisible) {
        tableBody.innerHTML = '<tr id="add-revenue-row"></tr>';
        toggleAddRevenueRow(true);
    } else {
        tableBody.innerHTML = '<tr id="add-revenue-row" class="hidden"></tr>';
    }

    // --- INÍCIO DA MUDANÇA: Cria a variável para guardar a soma ---
    let somaReceitas = 0;

    if (filteredData.length === 0 && !isAddRowVisible) {
        tableBody.innerHTML += `<tr><td colspan="6" class="text-center py-16 text-gray-500">Nenhuma receita encontrada.</td></tr>`;
        
        // Zera o rodapé se não houver dados
        const totalFooter = document.getElementById('revenues-total-footer');
        if (totalFooter) {
            totalFooter.innerText = 'R$ 0,00';
        }
        return;
    }

    filteredData.forEach(r => {
        // --- INÍCIO DA MUDANÇA: Soma o valor desta linha ao total ---
        somaReceitas += parseFloat(r.amount) || 0;

        const row = document.createElement('tr');
        row.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-800 last:border-b-0';
        
        const debtorText = r.debtor || 'Definir';
        const debtorClass = r.debtor ? `debtor-${r.debtor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
        const devedorTag = `<span class="debtor-tag ${debtorClass}">${debtorText}</span>`;
        const statusClass = `status-${r.status.replace(' ', '-')}`;
        
        row.innerHTML = `
            <td data-label="Data" class="px-6 py-5 whitespace-nowrap editable-field-revenue cursor-pointer" data-id="${r.id}" data-field="transaction_date"><span>${formatDate(r.transaction_date)}</span></td>
            <td data-label="Descrição" class="px-6 py-5 editable-field-revenue cursor-pointer" data-id="${r.id}" data-field="establishment">
                <span class="main-info font-medium text-white">${r.establishment}</span>
                ${r.is_salary == 1 ? '<span class="text-xs bg-green-700 text-green-200 px-2 py-1 rounded-full ml-2">Salário</span>' : ''}
            </td>
            <td data-label="Devedor" class="px-6 py-5 whitespace-nowrap editable-field-revenue cursor-pointer" data-id="${r.id}" data-field="debtor">
                <span class="open-debtor-modal-revenue">${devedorTag}</span>
            </td>
            <td data-label="Status" class="px-6 py-5 whitespace-nowrap text-center">
                <div class="select-wrapper">
                    <select class="status-select status-select-${r.status.replace(' ', '-').toLowerCase()} revenue-status-select" data-id="${r.id}">
                        <option value="a receber" ${r.status === 'a receber' ? 'selected' : ''} class="status-select-a-receber">A Receber</option>
                        <option value="recebido" ${r.status === 'recebido' ? 'selected' : ''} class="status-select-recebido">Recebido</option>
                    </select>
                </div>
            </td>
            <td data-label="Valor" class="px-6 py-5 whitespace-nowrap text-right editable-field-revenue cursor-pointer" data-id="${r.id}" data-field="amount"><span class="main-info text-white font-semibold">${formatCurrency(r.amount)}</span></td>
            <td class="actions-cell px-6 py-5 text-center">
                <div class="flex items-center justify-center gap-2">
                    ${r.receipt_path 
                        ? `<a href="${r.receipt_path.replace('../', '')}" target="_blank" class="p-2 rounded-md text-gray-500 hover:text-blue-400" title="Baixar"><i class="fa-solid fa-download"></i></a>`
                        : `<button class="p-2 rounded-md text-gray-500 hover:text-green-400" data-action="upload-revenue-receipt" data-id="${r.id}" title="Anexar"><i class="fa-solid fa-paperclip"></i></button>`
                    }
                    <button class="p-2 rounded-md text-gray-500 hover:text-red-500" data-action="delete-revenue" data-id="${r.id}" title="Apagar"><i class="fa-solid fa-trash-can"></i></button>
                </div>
            </td>
        `;
        tableBody.appendChild(row);
    });

    // --- INÍCIO DA MUDANÇA: Exibe o total formatado no rodapé ---
    const totalFooter = document.getElementById('revenues-total-footer');
    if (totalFooter) {
        totalFooter.innerText = formatCurrency(somaReceitas);
    }
}

        function toggleAddRevenueRow(show = false) {
    const addRow = document.getElementById('add-revenue-row');
    if (!addRow) return;

    if (show) {
        addRow.classList.remove('hidden');
        addRow.innerHTML = `
            <td data-label="Data"><input type="date" id="add-revenue-date" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Descrição"><input type="text" id="add-revenue-establishment" placeholder="Ex: Salário, Venda..." class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Devedor"><select id="add-revenue-debtor" class="w-full bg-gray-700 rounded p-1"></select></td>
            <td data-label="Status" class="text-center">
                <label class="flex items-center justify-center text-xs"><input type="checkbox" id="add-revenue-is-salary" class="mr-2 h-4 w-4"> É Salário?</label>
            </td>
            <td data-label="Valor"><input type="number" step="0.01" id="add-revenue-amount" placeholder="0.00" class="w-full bg-gray-700 rounded p-1 text-right"></td>
            <td class="actions-cell text-center">
                <div class="flex items-center justify-center gap-2">
                    <button data-action="save-revenue" class="p-2 text-green-400"><i class="fa-solid fa-check"></i></button>
                    <button data-action="cancel-add-revenue" class="p-2 text-red-400"><i class="fa-solid fa-times"></i></button>
                </div>
            </td>
        `;

        // --- INÍCIO DA MUDANÇA: Lógica da Data Inteligente ---
        const hoje = new Date();
        let defaultDate = '';

        // Verifica se o ano e mês selecionados na tela são iguais ao mês/ano atual real
        if (parseInt(currentYear) === hoje.getFullYear() && parseInt(currentMonth) === (hoje.getMonth() + 1)) {
            // Se for o mês atual, preenche com o dia de hoje
            const mes = String(hoje.getMonth() + 1).padStart(2, '0');
            const dia = String(hoje.getDate()).padStart(2, '0');
            defaultDate = `${hoje.getFullYear()}-${mes}-${dia}`;
        } else {
            // Se for um mês diferente (passado ou futuro), preenche com o dia 01 do mês selecionado
            const mes = String(currentMonth).padStart(2, '0');
            defaultDate = `${currentYear}-${mes}-01`;
        }
        
        // Aplica a data calculada no campo
        document.getElementById('add-revenue-date').value = defaultDate;
        // --- FIM DA MUDANÇA ---

        const debtorSelect = document.getElementById('add-revenue-debtor');
        const sourceSelect = document.getElementById('receitas-debtor-filter');
        debtorSelect.innerHTML = sourceSelect.innerHTML.replace('Todos Devedores', 'Selecione');
    } else {
        addRow.classList.add('hidden');
        addRow.innerHTML = '';
    }
}

        // Usamos a interrogação para evitar quebrar caso a aba de receitas esteja oculta/ausente
document.getElementById('receita-show-add-btn')?.addEventListener('click', function() {
    // Se no seu código a função realmente se chama toggleAddRevenueRow:
    toggleAddRevenueRow(true);
    
    // (Se no seu código original a lógica estava escrita inteira aqui dentro, 
    // basta manter a lógica original do sistema).
});

        // ======================= FUNÇÕES PARA DESPESAS =======================
let isExpenseSplitEnabled = false;
        function populateExpenseFilters() {
            const yearSelect = document.getElementById('despesas-year-select');
            const monthsBar = document.getElementById('despesas-months-bar');
            const debtorFilter = document.getElementById('despesas-debtor-filter');

            populateYearSelect(yearSelect, currentYear, fetchExpenses);
            populateMonthsBar(monthsBar, currentMonth, (month) => { 
                currentMonth = month; 
                populateExpenseFilters(); 
                fetchExpenses(); 
            });
            debtorFilter.addEventListener('change', renderExpenses);
            document.getElementById('despesas-search-input').addEventListener('input', renderExpenses);
        }

        async function fetchExpenses() {
    toggleAddExpenseRow(false);
    // Adicionamos o split aqui
    const result = await apiCall('get_expenses', { 
        params: { 
            year: currentYear, 
            month: currentMonth, 
            split: isExpenseSplitEnabled 
        } 
    });
    if (result.success) {
        expensesData = result.expenses;
        renderExpenses();
    }
}

window.getFilteredExpensesData = function() {
    const searchTerm = (document.getElementById('despesas-search-input')?.value || '').toLowerCase();
    const selectedDebtor = document.getElementById('despesas-debtor-filter')?.value || '';
    return expensesData.filter(e => {
        const searchMatch = !searchTerm || (e.establishment && e.establishment.toLowerCase().includes(searchTerm));
        const debtorMatch = !selectedDebtor || e.debtor === selectedDebtor;
        const statusMatch = expenseStatusFilter === 'all' || (e.status || '').toLowerCase() === expenseStatusFilter;
        return searchMatch && debtorMatch && statusMatch;
    });
};

window.renderExpenses = function() {
    const tableBody = document.getElementById('expenses-table-body');
    let filteredData = window.getFilteredExpensesData();

    // Lógica de Soma por Devedor
    let tIsrael = 0, tDenise = 0, tFamilia = 0, tGeral = 0;
    filteredData.forEach(e => {
        const amount = parseFloat(e.amount || 0);
        tGeral += amount;
        if (e.debtor === 'Israel') tIsrael += amount;
        else if (e.debtor === 'Denise') tDenise += amount;
        else if (e.debtor === 'Família' || e.debtor === 'Familia') tFamilia += amount;
    });

    // Aplica o Split (Divisão de Família) se estiver ativado
    const isSplit = typeof isExpenseSplitEnabled !== 'undefined' ? isExpenseSplitEnabled : false;
    if (isSplit) {
        const half = tFamilia / 2;
        tIsrael += half;
        tDenise += half;
        tFamilia = 0;
    }

    // Atualiza os novos Cards de Resumo
    document.getElementById('expenses-total-israel').textContent = formatCurrency(tIsrael);
    document.getElementById('expenses-total-denise').textContent = formatCurrency(tDenise);
    document.getElementById('expenses-total-familia').textContent = formatCurrency(tFamilia);
    document.getElementById('expenses-total-geral').textContent = formatCurrency(tGeral);

    // Renderização da Tabela
    const isAddRowVisible = tableBody.querySelector('#add-expense-row') && !tableBody.querySelector('#add-expense-row').classList.contains('hidden');
    tableBody.innerHTML = '';
    
    if (isAddRowVisible) {
        tableBody.innerHTML = '<tr id="add-expense-row"></tr>';
        window.toggleAddExpenseRow(true);
    } else {
        tableBody.innerHTML = '<tr id="add-expense-row" class="hidden"></tr>';
    }

    if (filteredData.length === 0 && !isAddRowVisible) {
        tableBody.innerHTML += `<tr><td colspan="7" class="text-center py-16 text-gray-500 block">Nenhuma despesa encontrada.</td></tr>`;
        const totalFooter = document.getElementById('expenses-total-footer');
        if (totalFooter) totalFooter.textContent = 'R$ 0,00';
        return;
    }

    filteredData.forEach(e => {
        const row = document.createElement('tr');
        row.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-800 last:border-b-0 group';
        
        let catHtml = `<button onclick="openCategoryModal(${e.id}, 'expense')" class="text-xs text-gray-500 italic hover:text-gray-300">Sem Categoria</button>`;
        if (e.category_id) {
            catHtml = `<button onclick="openCategoryModal(${e.id}, 'expense')" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs border border-gray-700 bg-gray-900">
                <span class="w-2 h-2 rounded-full" style="background-color: ${e.category_color}"></span>
                <span class="text-gray-300">${e.category_name}</span>
            </button>`;
        }

        const debtorText = e.debtor || 'Definir';
        const debtorClass = e.debtor ? `debtor-${e.debtor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
        const devedorTag = `<span class="debtor-tag ${debtorClass}">${debtorText}</span>`;
        
        const statusBadge = `
            <div class="select-wrapper w-full md:w-auto flex justify-end md:justify-center">
                <select class="status-select status-select-${e.status.replace(' ', '-').toLowerCase()} expense-status-select cursor-pointer" data-id="${e.id}">
                    <option value="pendente" ${e.status === 'pendente' ? 'selected' : ''}>Pendente</option>
                    <option value="pago" ${e.status === 'pago' ? 'selected' : ''}>Pago</option>
                    <option value="vencido" ${e.status === 'vencido' ? 'selected' : ''}>Vencido</option>
                </select>
            </div>
        `;

        // ==============================================================
        // A MÁGICA ESTÁ AQUI: TODOS OS 'data-label' FORAM ADICIONADOS
        // ==============================================================
        row.innerHTML = `
            <td data-label="Data" class="px-6 py-4 text-gray-400 text-sm editable-field-expense" data-id="${e.id}" data-field="transaction_date">${formatDate(e.transaction_date)}</td>
            <td data-label="Devedor" class="px-6 py-4 text-sm editable-field-expense" data-id="${e.id}" data-field="debtor">${devedorTag}</td>
            <td data-label="Categoria" class="px-6 py-4">${catHtml}</td>
            <td data-label="Descrição" class="px-6 py-4 text-white text-sm editable-field-expense" data-id="${e.id}" data-field="establishment">${e.establishment}</td>
            <td data-label="Valor" class="px-6 py-4 text-right text-white font-semibold editable-field-expense" data-id="${e.id}" data-field="amount">${formatCurrency(e.amount)}</td>
            <td data-label="Status" class="px-6 py-4 text-center">${statusBadge}</td>
            <td data-label="Ações" class="px-6 py-4 text-center">
                <div class="w-full flex justify-end md:justify-center">
                    <button onclick="window.deleteExpense(${e.id})" class="text-gray-500 hover:text-red-500 transition-opacity md:opacity-0 group-hover:opacity-100">
                        <i class="fa-solid fa-trash-can"></i>
                    </button>
                </div>
            </td>
        `;
        tableBody.appendChild(row);
    });

    const totalFooter = document.getElementById('expenses-total-footer');
    if (totalFooter) totalFooter.textContent = formatCurrency(tGeral);
};


window.toggleAddExpenseRow = function(show = false) {
    const addRow = document.getElementById('add-expense-row');
    if (!addRow) return;

    if (show) {
        addRow.classList.remove('hidden');
        window.tempAddTransactionCategoryId = null; 
        
        addRow.innerHTML = `
            <td class="px-4 py-2"><input type="date" id="add-expense-date" class="w-full bg-gray-700 rounded p-1 text-xs outline-none focus:ring-2 focus:ring-indigo-500"></td>
            <td class="px-4 py-2"><select id="add-expense-debtor" class="w-full bg-gray-700 rounded p-1 text-xs outline-none focus:ring-2 focus:ring-indigo-500"></select></td>
            <td class="px-4 py-2">
                <button id="add-expense-cat-btn" onclick="openCategoryModal('NEW', 'expense')" class="w-full text-left px-2 py-1 bg-gray-700 border border-gray-600 rounded text-gray-300 text-[10px] flex items-center justify-between outline-none focus:ring-2 focus:ring-indigo-500">
                    <span>Selecione...</span><i class="fa-solid fa-chevron-down"></i>
                </button>
            </td>
            <td class="px-4 py-2"><input type="text" id="add-expense-establishment" placeholder="Descrição" class="w-full bg-gray-700 rounded p-1 text-xs outline-none focus:ring-2 focus:ring-indigo-500"></td>
            <td class="px-4 py-2"><input type="number" step="0.01" id="add-expense-amount" placeholder="0.00" class="w-full bg-gray-700 rounded p-1 text-right text-xs outline-none focus:ring-2 focus:ring-indigo-500"></td>
            <td class="px-4 py-2 text-center text-[10px] text-gray-500">Pendente</td>
            <td class="px-4 py-2 text-center">
                <div class="flex items-center justify-center gap-1">
                    <button onclick="window.saveExpense()" class="text-green-400 text-xs hover:scale-125 transition-transform p-1"><i class="fa-solid fa-check"></i></button>
                    <button onclick="window.toggleAddExpenseRow(false)" class="text-red-400 text-xs hover:scale-125 transition-transform p-1"><i class="fa-solid fa-times"></i></button>
                </div>
            </td>
        `;
        
        // =======================================================
        // A MÁGICA DA DATA INTELIGENTE
        // =======================================================
        const dateInput = document.getElementById('add-expense-date');
        const now = new Date();
        
        if (currentYear == now.getFullYear() && currentMonth == (now.getMonth() + 1)) {
            // Se estiver no mês/ano atual (Ex: Março de 2026), preenche com o dia de hoje
            dateInput.valueAsDate = now;
        } else {
            // Se navegou para o futuro ou passado (Ex: Abril), preenche com o dia 1º do mês selecionado
            // O JS usa meses de 0 a 11, por isso subtraímos 1 do currentMonth
            dateInput.valueAsDate = new Date(currentYear, currentMonth - 1, 1);
        }
        
        // Copia a lista de devedores do filtro principal
        const debtorSelect = document.getElementById('add-expense-debtor');
        const sourceSelect = document.getElementById('despesas-debtor-filter');
        debtorSelect.innerHTML = sourceSelect.innerHTML.replace('Todos Devedores', 'Devedor');
        
        // Coloca o cursor já piscando no campo de descrição para você digitar mais rápido
        setTimeout(() => document.getElementById('add-expense-establishment').focus(), 100);

    } else {
        addRow.classList.add('hidden');
        addRow.innerHTML = '';
    }
};

window.saveExpense = async function() {
    const date = document.getElementById('add-expense-date').value;
    const establishment = document.getElementById('add-expense-establishment').value;
    const debtor = document.getElementById('add-expense-debtor').value;
    const amount = document.getElementById('add-expense-amount').value;
    
    // Validação básica
    if (!date || !establishment || !amount) {
        showToast('Preencha os campos obrigatórios.', 'warning');
        return;
    }

    const fd = new FormData();
    fd.append('date', date);
    fd.append('debtor', debtor);
    fd.append('establishment', establishment);
    fd.append('amount', amount);
    if (window.tempAddTransactionCategoryId !== null) {
        fd.append('category_id', window.tempAddTransactionCategoryId);
    }

    try {
        // CORREÇÃO: Usando a sua função apiCall que aponta para o caminho correto!
        const res = await apiCall('add_expense', { method: 'POST', body: fd });
        if (res && res.success) {
            showToast('Despesa salva com sucesso!', 'success');
            window.toggleAddExpenseRow(false);
            fetchExpenses();
        } else {
            showToast(res.message || 'Erro ao salvar despesa.', 'error');
        }
    } catch (e) {
        showToast('Erro de comunicação com o servidor.', 'error');
    }
};

window.openExpensesTrash = function() {
    document.getElementById('expenses-trash-modal').classList.remove('hidden');
    window.loadDeletedExpenses();
};



window.openExpensesTrash = function() {
    document.getElementById('expenses-trash-modal').classList.remove('hidden');
    window.loadDeletedExpenses();
};

window.deleteExpense = async function(id) {
    if (!confirm('Deseja mover esta despesa para a lixeira?')) return;
    
    // Voltamos ao FormData, que o seu apiCall e o PHP adoram!
    const fd = new FormData();
    fd.append('id', id);
    
    const res = await apiCall('delete_expense', { method: 'POST', body: fd });
    if (res && res.success) {
        showToast('Despesa movida para a lixeira!', 'success');
        fetchExpenses();
    } else {
        showToast(res.message || 'Erro ao excluir.', 'error');
    }
};

window.restoreExpense = async function(id) {
    const fd = new FormData();
    fd.append('id', id);
    
    const res = await apiCall('restore_expense', { method: 'POST', body: fd });
    if (res && res.success) {
        window.loadDeletedExpenses(); 
        fetchExpenses(); 
        showToast('Restaurado!', 'success');
    } else {
        showToast(res.message || 'Erro ao restaurar.', 'error');
    }
};

window.permanentDeleteExpense = async function(id) {
    if(!confirm('Excluir para sempre? Esta ação não pode ser desfeita.')) return;
    
    const fd = new FormData();
    fd.append('id', id);
    
    const res = await apiCall('permanent_delete_expense', { method: 'POST', body: fd });
    if (res && res.success) {
        window.loadDeletedExpenses(); 
        showToast('Excluído!', 'success');
    } else {
        showToast(res.message || 'Erro ao excluir permanentemente.', 'error');
    }
};


// Não esqueça de conferir se a janela está buscando usando a rota certa:
window.loadDeletedExpenses = async function() {
    const res = await apiCall('get_deleted_expenses');
    const tbody = document.getElementById('expenses-trash-body');
    tbody.innerHTML = '';
    
    if (res && res.success && res.data && res.data.length > 0) {
        res.data.forEach(exp => {
            
            // Monta a pílula visual da categoria
            let catHtml = `<span class="text-xs text-gray-500 italic">Sem Categoria</span>`;
            if (exp.category_id) {
                catHtml = `<span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs border border-gray-700 bg-gray-900">
                    <span class="w-2 h-2 rounded-full" style="background-color: ${exp.category_color || '#999'}"></span>
                    <span class="text-gray-300">${exp.category_name || 'Desconhecida'}</span>
                </span>`;
            }

            // Define a cor do status para manter o padrão visual na lixeira
            let statusColor = 'text-gray-400';
            if (exp.status === 'pago') statusColor = 'text-green-500';
            if (exp.status === 'pendente') statusColor = 'text-yellow-500';
            if (exp.status === 'vencido') statusColor = 'text-red-500';
            if (exp.status === 'a-vencer') statusColor = 'text-blue-500';

            // Adicionamos a nova <td> do Status na penúltima posição
            tbody.innerHTML += `
                <tr class="border-b border-gray-800 hover:bg-gray-800/30">
                    <td class="px-4 py-3 text-gray-400">${formatDate(exp.transaction_date)}</td>
                    <td class="px-4 py-3">${catHtml}</td>
                    <td class="px-4 py-3 text-white">${exp.establishment}</td>
                    <td class="px-4 py-3 text-right text-red-400 line-through">${formatCurrency(exp.amount)}</td>
                    <td class="px-4 py-3 text-center capitalize font-medium ${statusColor}">${exp.status}</td> <td class="px-4 py-3 text-center">
                        <button onclick="window.restoreExpense(${exp.id})" class="text-green-500 mr-2 hover:scale-110 transition-transform" title="Restaurar"><i class="fa-solid fa-rotate-left"></i></button>
                        <button onclick="window.permanentDeleteExpense(${exp.id})" class="text-red-500 hover:scale-110 transition-transform" title="Excluir Permanentemente"><i class="fa-solid fa-trash-can"></i></button>
                    </td>
                </tr>`;
        });
    } else if (res && !res.success) {
        showToast(res.message, 'error');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-red-500">Erro ao carregar lixeira.</td></tr>'; // Colspan ajustado para 6
    } else {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-gray-500">Lixeira vazia.</td></tr>'; // Colspan ajustado para 6
    }
};
//


// NOVO: Função para exibir/ocultar a linha de adição de Empréstimo
function toggleAddLoanRow(show = false) {
    const addRow = document.getElementById('add-loan-row');
    if (!addRow) return;

    if (show) {
        addRow.classList.remove('hidden');
        addRow.innerHTML = `
            <td data-label="Data"><input type="date" id="add-loan-date" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Descrição"><input type="text" id="add-loan-description" placeholder="Ex: Empréstimo para João" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Emprestou"><input type="text" id="add-loan-lender" placeholder="Se você emprestou" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Pegou Emp."><input type="text" id="add-loan-borrower" placeholder="Se você pegou" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Vencimento"><input type="date" id="add-loan-due-date" class="w-full bg-gray-700 rounded p-1"></td>
            <td data-label="Valor"><input type="number" step="0.01" id="add-loan-amount" placeholder="0.00" class="w-full bg-gray-700 rounded p-1 text-right"></td>
            <td data-label="Status" class="text-center text-xs text-gray-400">Ativo</td>
            <td class="actions-cell text-center">
                <div class="flex items-center justify-center gap-2">
                    <button data-action="save-loan" class="p-2 text-green-400"><i class="fa-solid fa-check"></i></button>
                    <button data-action="cancel-add-loan" class="p-2 text-red-400"><i class="fa-solid fa-times"></i></button>
                </div>
            </td>
        `;
        document.getElementById('add-loan-date').valueAsDate = new Date();
    } else {
        addRow.classList.add('hidden');
        addRow.innerHTML = '';
    }
}
// ======================= LÓGICA DE EDIÇÃO PARA RECEITAS E DESPESAS =======================


// NOVO: Função para edição de campo de Empréstimo
function makeLoanCellEditable(cell) {
    const id = cell.dataset.id;
    const field = cell.dataset.field;
    const transaction = loansData.find(t => t.id == id);
    
    if (!transaction || field === 'status') return;

    const originalValue = transaction[field];
    const originalHTML = cell.innerHTML;
    
    const input = document.createElement('input');
    input.className = 'w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white outline-none focus:ring-2 focus:ring-indigo-500 editable-input';

    if (field === 'loan_date' || field === 'due_date') {
        input.type = 'date';
        input.value = originalValue || '';
    } else if (field === 'amount') {
        input.type = 'number';
        input.step = '0.01';
        input.value = parseFloat(originalValue).toFixed(2);
        input.classList.add('text-right');
    } else { 
        input.type = 'text';
        input.value = originalValue || '';
    }
    
    cell.innerHTML = '';
    cell.appendChild(input);
    input.focus();

    const saveChanges = async () => {
    let newValue = input.value;
    let cleanOriginal = String(originalValue);
    
    if (type === 'number') {
        // Limpeza completa para faturas
        newValue = newValue.replace(/[^\d.,-]/g, '').replace(',', '.');
        newValue = parseFloat(newValue || 0).toFixed(2);
        cleanOriginal = cleanOriginal.replace(/[^\d.,-]/g, '').replace(',', '.');
        cleanOriginal = parseFloat(cleanOriginal || 0).toFixed(2);
    }
    
    if (newValue !== cleanOriginal) {
        const success = await updateInvoiceField(id, field, newValue);
        if (!success) renderInvoices();
    }
    renderInvoices(); 
};

    input.addEventListener('blur', saveChanges);
    input.addEventListener('keydown', e => { 
        if (e.key === 'Enter') input.blur();
        else if (e.key === 'Escape') {
             cell.innerHTML = originalHTML; 
             input.remove(); // Remove o input se o usuário cancelar
        }
    });
}

        // Função genérica para tornar uma célula editável
        function makeGenericCellEditable(cell, type) {
            
            const id = cell.dataset.id;
            const field = cell.dataset.field;
            
            let dataArray, apiAction, renderFunction;
            
            if (type === 'revenue') {
                dataArray = revenuesData;
                apiAction = 'update_revenue_field';
                renderFunction = renderRevenues;
            } else if (type === 'expense') {
                dataArray = expensesData;
                apiAction = 'update_expense_field';
                renderFunction = renderExpenses;
            } else {
                return; // Tipo desconhecido.
            }
            
            const transaction = dataArray.find(t => t.id == id);
            
            if (!transaction || field === 'devedor' || field === 'status') return;

            const originalValue = transaction[field];
            const originalHTML = cell.innerHTML;

            const input = document.createElement('input');
            input.className = 'w-full bg-gray-700 border border-gray-600 rounded px-2 py-1 text-white outline-none focus:ring-2 focus:ring-indigo-500';

            if (field === 'transaction_date') {
                input.type = 'date';
                input.value = originalValue;
            } else if (field === 'amount') {
                input.type = 'number';
                input.step = '0.01';
                input.value = parseFloat(originalValue).toFixed(2);
                input.classList.add('text-right');
            } else { // establishment
                input.type = 'text';
                input.value = originalValue || '';
            }
            
            cell.innerHTML = '';
            cell.appendChild(input);
            input.focus();

            const saveChange = async () => {
                const newValue = input.value;
                if (newValue != originalValue) {
                    const result = await apiCall(apiAction, { method: 'POST', body: { id, field, value: newValue } });
                    if (result.success) {
                        transaction[field] = newValue;
                        showToast('Campo atualizado.');
                    } else {
                        showToast(result.message || 'Erro ao atualizar.', 'error');
                    }
                }
                renderFunction();
            };

            input.addEventListener('blur', saveChange);
            input.addEventListener('keydown', e => {
                if (e.key === 'Enter') input.blur();
                if (e.key === 'Escape') renderFunction();
            });
        }

        async function updateRevenueDebtor(id, debtorName) {
            const value = debtorName === 'Nenhum' ? '' : debtorName;
            const result = await apiCall('update_revenue_field', {
                method: 'POST', body: { id: id, field: 'debtor', value: value }
            });
            if (result.success) {
                showToast('Devedor atualizado!');
                fetchRevenues();
            } else {
                showToast(result.message || 'Erro ao atualizar.', 'error');
            }
            closeModal();
        }

        async function updateExpenseDebtor(id, debtorName) {
            const value = debtorName === 'Nenhum' ? '' : debtorName;
            const result = await apiCall('update_expense_field', {
                method: 'POST', body: { id: id, field: 'debtor', value: value }
            });
            if (result.success) {
                showToast('Devedor atualizado!');
                fetchExpenses();
            } else {
                showToast(result.message || 'Erro ao atualizar.', 'error');
            }
            closeModal();
        }


        // Listener para edição de campos e abertura do modal de Devedor para Receitas
        document.getElementById('revenues-table-body').addEventListener('click', e => {
            const editableCell = e.target.closest('.editable-field-revenue');
            const debtorTrigger = e.target.closest('.open-debtor-modal-revenue');

            if (debtorTrigger) {
                 // Se clicou na tag/placeholder do devedor, pega o ID da TD pai
                const id = debtorTrigger.closest('td').dataset.id;
                const cell = debtorTrigger.closest('td');
                if (id) openDebtorModal(cell, 'revenue');
            } else if (editableCell && !editableCell.querySelector('input')) {
                // Se clicou em outro campo editável (Data, Descrição, Valor)
                makeGenericCellEditable(editableCell, 'revenue');
            }
        });

// NOVO: Listeners para a tela de Empréstimos
document.getElementById('loan-show-add-btn').addEventListener('click', () => toggleAddLoanRow(true));

document.getElementById('loans-table-body').addEventListener('click', async (e) => {
    const actionTarget = e.target.closest('[data-action]');
    const editableCell = e.target.closest('.editable-field-loan');

    if (actionTarget) {
        e.preventDefault();
        const action = actionTarget.dataset.action;
        const id = actionTarget.dataset.id;

        switch (action) {
            case 'save-loan':
                const data = {
                    loan_date: document.getElementById('add-loan-date').value,
                    description: document.getElementById('add-loan-description').value,
                    lender: document.getElementById('add-loan-lender').value,
                    borrower: document.getElementById('add-loan-borrower').value,
                    due_date: document.getElementById('add-loan-due-date').value,
                    amount: document.getElementById('add-loan-amount').value,
                };
                
                const result = await apiCall('add_loan', { method: 'POST', body: data });
                if (result.success) {
                    showToast('Empréstimo adicionado com sucesso!');
                    fetchLoans();
                } else {
                    showToast(result.message || 'Erro ao salvar o empréstimo.', 'error');
                }
                break;

            case 'cancel-add-loan':
                toggleAddLoanRow(false);
                break;

            case 'delete-loan':
                if (confirm('Tem certeza que deseja apagar este empréstimo?')) {
                    const deleteResult = await apiCall('delete_loan', { method: 'POST', body: { id } });
                    if (deleteResult.success) {
                        showToast('Empréstimo apagado.');
                        fetchLoans();
                    } else {
                        showToast(deleteResult.message || 'Erro ao apagar.', 'error');
                    }
                }
                break;
            
            case 'upload-loan-receipt':
                openReceiptModal(id, 'loan'); // Abre o modal para upload do comprovante de empréstimo
                break;
        }
    } else if (editableCell && !editableCell.querySelector('input')) {
        // Se clicou em um campo editável
        makeLoanCellEditable(editableCell);
    }
});

document.getElementById('loans-table-body').addEventListener('change', async e => {
    if (e.target.classList.contains('loan-status-select')) {
        const id = e.target.dataset.id;
        const status = e.target.value;
        const result = await apiCall('update_loan_field', { method: 'POST', body: { id, field: 'status', value: status } });
        if (result.success) {
            showToast('Status atualizado!');
            fetchLoans();
        }
    }
});

        // Listener para edição de campos e abertura do modal de Devedor para Despesas
        document.getElementById('expenses-table-body').addEventListener('click', e => {
            const editableCell = e.target.closest('.editable-field-expense');
            const debtorTrigger = e.target.closest('.open-debtor-modal-expense');

            if (debtorTrigger) {
                // Se clicou na tag/placeholder do devedor, pega o ID da TD pai
                const id = debtorTrigger.closest('td').dataset.id;
                const cell = debtorTrigger.closest('td');
                if (id) openDebtorModal(cell, 'expense');
            } else if (editableCell && !editableCell.querySelector('input')) {
                // Se clicou em outro campo editável (Data, Descrição, Valor)
                makeGenericCellEditable(editableCell, 'expense');
            }
        });
        
        // Listeners para os selects de Status
        document.getElementById('revenues-table-body').addEventListener('change', async e => {
            if (e.target.classList.contains('revenue-status-select')) {
                const id = e.target.dataset.id;
                const status = e.target.value;
                const result = await apiCall('update_revenue_field', { method: 'POST', body: { id, field: 'status', value: status } });
                if (result.success) {
                    showToast('Status atualizado!');
                    fetchRevenues();
                }
            }
        });

        document.getElementById('expenses-table-body').addEventListener('change', async e => {
            if (e.target.classList.contains('expense-status-select')) {
                const id = e.target.dataset.id;
                const status = e.target.value;
                const result = await apiCall('update_expense_field', { method: 'POST', body: { id, field: 'status', value: status } });
                if (result.success) {
                    showToast('Status atualizado!');
                    fetchExpenses();
                }
            }
        }); 
 
 // ======================= EVENTOS DA TABELA DE RECEITAS =======================
document.getElementById('revenues-table-body').addEventListener('click', async (e) => {
    const actionTarget = e.target.closest('[data-action]');
    if (!actionTarget) return;

    e.preventDefault();
    const action = actionTarget.dataset.action;
    const id = actionTarget.dataset.id;
    const row = actionTarget.closest('tr');

    switch (action) {
        case 'save-revenue':
            const data = {
                date: document.getElementById('add-revenue-date').value,
                establishment: document.getElementById('add-revenue-establishment').value,
                debtor: document.getElementById('add-revenue-debtor').value,
                amount: document.getElementById('add-revenue-amount').value,
                is_salary: document.getElementById('add-revenue-is-salary').checked,
            };
            
            const result = await apiCall('add_revenue', { method: 'POST', body: data });
            if (result.success) {
                showToast('Receita adicionada com sucesso!');
                fetchRevenues(); // Esta função já recarrega os dados e esconde o formulário
            } else {
                showToast(result.message || 'Erro ao salvar a receita.', 'error');
            }
            break;

        case 'cancel-add-revenue':
            toggleAddRevenueRow(false);
            break;

        case 'delete-revenue':
            if (confirm('Tem certeza que deseja apagar esta receita?')) {
                const deleteResult = await apiCall('delete_revenue', { method: 'POST', body: { id } });
                if (deleteResult.success) {
                    showToast('Receita apagada.');
                    fetchRevenues();
                } else {
                    showToast(deleteResult.message || 'Erro ao apagar.', 'error');
                }
            }
            break;
        
        case 'upload-revenue-receipt':
            openReceiptModal(id, 'revenue'); // Abre o modal para upload
            break;
    }
});

// ======================= EVENTOS DA TABELA DE DESPESAS =======================
document.getElementById('expenses-table-body').addEventListener('click', async (e) => {
    const actionTarget = e.target.closest('[data-action]');
    if (!actionTarget) return;

    e.preventDefault();
    const action = actionTarget.dataset.action;
    const id = actionTarget.dataset.id;
    const row = actionTarget.closest('tr');

    switch (action) {
        case 'save-expense':
            const data = {
                date: document.getElementById('add-expense-date').value,
                establishment: document.getElementById('add-expense-establishment').value,
                debtor: document.getElementById('add-expense-debtor').value,
                amount: document.getElementById('add-expense-amount').value,
            };
            
            const result = await apiCall('add_expense', { method: 'POST', body: data });
            if (result.success) {
                showToast('Despesa adicionada com sucesso!');
                fetchExpenses();
            } else {
                showToast(result.message || 'Erro ao salvar a despesa.', 'error');
            }
            break;

        case 'cancel-add-expense':
            toggleAddExpenseRow(false);
            break;

        case 'delete-expense':
            if (confirm('Tem certeza que deseja apagar esta despesa?')) {
                const deleteResult = await apiCall('delete_expense', { method: 'POST', body: { id } });
                if (deleteResult.success) {
                    showToast('Despesa apagada.');
                    fetchExpenses();
                } else {
                    showToast(deleteResult.message || 'Erro ao apagar.', 'error');
                }
            }
            break;
        
        case 'upload-expense-receipt':
            openReceiptModal(id, 'expense'); // Abre o modal para upload
            break;
    }
});       
        
        
       const btnDespesa = document.getElementById('despesa-show-add-btn');
if (btnDespesa) btnDespesa.addEventListener('click', () => toggleAddExpenseRow(true));
        // --- LÓGICA DE LOGOUT ---
        document.getElementById('logout-btn').addEventListener('click', async (e) => {
            e.preventDefault();
            
            // Chama a ação 'logout' da API
            const result = await apiCall('logout', { method: 'POST' });

            if (result.success) {
                showToast('Logout realizado com sucesso!');
                // Redireciona para a página de login
                setTimeout(() => {
                    window.location.href = 'login.php';
                }, 500);
            } else {
                showToast(result.message || 'Erro ao tentar sair.', 'error');
            }
        });

        // ======================= FUNÇÕES DE EXPORTAÇÃO =======================

        // Função auxiliar para obter os dados filtrados
// SUBSTITUA A FUNÇÃO INTEIRA getFilteredCardData()
function getFilteredCardData() {
    const searchTerm = cardsSearchInput.value.toLowerCase();
    const selectedDebtor = debtorFilter.value;
    const installmentFilter = document.getElementById('installment-filter').value;
    const selectedInfo = infoFilter ? infoFilter.value : ''; // <-- LINHA ADICIONADA

    return transactionsData.filter(t => {
        const searchMatch = (
            !searchTerm ||
            (t.establishment && t.establishment.toLowerCase().includes(searchTerm)) ||
            String(t.amount).replace('.', ',').includes(searchTerm) ||
            (t.details && t.details.toLowerCase().includes(searchTerm))
        );

        let debtorMatch = true;
        if (selectedDebtor) {
            if (selectedDebtor === 'Outros') debtorMatch = !t.devedor;
            else debtorMatch = t.devedor === selectedDebtor;
        }
        
        let installmentMatch = true;
        if (installmentFilter === 'parceladas') installmentMatch = !!t.details;
        else if (installmentFilter === 'nao-parceladas') installmentMatch = !t.details;

        // LÓGICA DO NOVO FILTRO DE DESCRIÇÃO
        let infoMatch = true;
        if (selectedInfo) {
            infoMatch = t.description === selectedInfo;
        }

        // ADICIONADO infoMatch NO RETURN
        return searchMatch && debtorMatch && installmentMatch && infoMatch && t.devedor !== 'Ignorar';
    });
}

// =========================================================================
// EXPORTAÇÃO PARA EXCEL PROFISSIONAL (MENU CARTÕES) - INICIO
// =========================================================================

// =========================================================================
// EXPORTAÇÃO EXCEL PREMIUM (MENU CARTÕES) - v2.0
// =========================================================================

const _legacyExportCartoesExcel = async function () {
    if (typeof ExcelJS === 'undefined') {
        alert('Biblioteca ExcelJS não encontrada. Verifique se adicionou o script no <head>.');
        return;
    }

    const tbody = document.getElementById('transactions-table-body');
    if (!tbody) {
        alert("Não foi possível encontrar a tabela de cartões na tela.");
        return;
    }

    // ── PALETA DE CORES ──────────────────────────────────────────────────────
    const COR = {
        // Cabeçalho principal
        headerBg:      'FF1E293B', // Slate 900 – azul escuro premium
        headerFg:      'FFFFFFFF',
        // Subheader / seção
        subBg:         'FF334155', // Slate 700
        subFg:         'FFFFFFFF',
        // Linha de totais
        totalBg:       'FF0F172A', // Slate 950
        totalFg:       'FFFFFFFF',
        // Zebra
        zebraLight:    'FFFAFAFA',
        zebradark:     'FFF1F5F9', // Slate 100
        // Devedores (tag colorida)
        israelBg:      'FFDBEAFE', israelFg: 'FF1E40AF', // Azul
        deniseBg:      'FFFCE7F3', deniseFg: 'FF9D174D', // Rosa
        familiaBg:     'FFD1FAE5', familiaFg: 'FF065F46', // Verde
        outroBg:       'FFF3F4F6', outroFg:  'FF374151', // Cinza
        // Valor negativo
        negFg:         'FFDC2626',
        // Borda interna
        borda:         'FFE2E8F0',
        // Resumo destaque
        resumoBg:      'FF0EA5E9', // Sky 500
        resumoFg:      'FFFFFFFF',
    };

    // ── HELPERS ──────────────────────────────────────────────────────────────
    const fill = (argb) => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });
    const font = (opts) => ({ name: 'Calibri', ...opts });
    const border = (style = 'thin', color = COR.borda) => ({
        top:    { style, color: { argb: color } },
        bottom: { style, color: { argb: color } },
        left:   { style, color: { argb: color } },
        right:  { style, color: { argb: color } },
    });
    const borderBottom = (style = 'medium', color = COR.borda) => ({
        bottom: { style, color: { argb: color } }
    });

    const fmtBRL = (n) =>
        new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);

    // Parseador de valor do HTML → número
    const parseValor = (td) => {
        const raw = td.textContent.trim();
        const neg  = raw.includes('-');
        const num  = parseFloat(raw.replace(/[^0-9,]/g, '').replace(',', '.')) || 0;
        return neg ? -num : num;
    };

    // Cor do devedor
    const corDevedor = (dev) => {
        const d = (dev || '').toLowerCase();
        if (d.includes('israel'))  return { bg: COR.israelBg,  fg: COR.israelFg };
        if (d.includes('denise'))  return { bg: COR.deniseBg,  fg: COR.deniseFg };
        if (d.includes('famil'))   return { bg: COR.familiaBg, fg: COR.familiaFg };
        return                            { bg: COR.outroBg,   fg: COR.outroFg };
    };

    // ── COLETA DE DADOS DA TABELA ─────────────────────────────────────────────
    const cardSelector = document.getElementById('card-selector');
    let filtroCartaoText = cardSelector?.options[cardSelector.selectedIndex]?.text ?? 'Vários Cartões';
    if (filtroCartaoText.toLowerCase().includes('todos')) filtroCartaoText = 'Vários Cartões';

    const getTxt = (id) => document.getElementById(id)?.textContent.trim() ?? 'R$ 0,00';
    const mesRef = `${window.currentMonth}/${window.currentYear}`;

    const linhas = [];
    document.querySelectorAll('#transactions-table-body tr').forEach(tr => {
        if (tr.id === 'add-transaction-row') return;
        const tds = tr.querySelectorAll('td');
        if (tds.length < 7) return;

        const cartao = tr.getAttribute('data-cartao') || filtroCartaoText;
        const data   = tds[0].textContent.trim();
        const estab  = tds[1].textContent.trim();
        const cat    = tds[2].textContent.trim();
        const desc   = tds[3].textContent.trim();
        const dev    = tds[4].textContent.trim();
        const parc   = tds[5].textContent.trim();
        const valor  = parseValor(tds[6]);

        linhas.push({ cartao, data, estab, cat, desc, dev, parc, valor });
    });

    // ── AGRUPAMENTOS PARA RESUMO ──────────────────────────────────────────────
    const porCartao  = {};
    const porDevedor = {};
    const porCat     = {};
    let totalGeral   = 0;

    linhas.forEach(({ cartao, dev, cat, valor }) => {
        porCartao[cartao]  = (porCartao[cartao]  || 0) + valor;
        porDevedor[dev]    = (porDevedor[dev]    || 0) + valor;
        porCat[cat]        = (porCat[cat]        || 0) + valor;
        totalGeral         += valor;
    });

    // ── WORKBOOK ──────────────────────────────────────────────────────────────
    const wb = new ExcelJS.Workbook();
    wb.creator   = 'Sistema Financeiro';
    wb.created   = new Date();
    wb.modified  = new Date();

    // ══════════════════════════════════════════════════════════════════════════
    // ABA 1 – TRANSAÇÕES
    // ══════════════════════════════════════════════════════════════════════════
    const ws = wb.addWorksheet('📋 Transações', {
        views: [{ showGridLines: false, state: 'frozen', ySplit: 7 }],
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true }
    });

    // Larguras das colunas
    ws.columns = [
        { width: 3  }, // A – espaçador
        { width: 28 }, // B – Cartão
        { width: 13 }, // C – Data
        { width: 60 }, // D – Estabelecimento
        { width: 24 }, // E – Categoria
        { width: 32 }, // F – Descrição
        { width: 18 }, // G – Devedor
        { width: 11 }, // H – Parcela
        { width: 18 }, // I – Valor
        { width: 3  }, // J – espaçador
    ];

    // ── LINHA 1: BARRA DECORATIVA ─────────────────────────────────────────────
    ws.getRow(1).height = 6;
    ['B','C','D','E','F','G','H','I'].forEach(col => {
        const c = ws.getCell(`${col}1`);
        c.fill = fill(COR.headerBg);
    });

    // ── LINHA 2: TÍTULO ───────────────────────────────────────────────────────
    ws.mergeCells('B2:I2');
    ws.getRow(2).height = 40;
    const cTitulo = ws.getCell('B2');
    cTitulo.value     = '  RELATÓRIO DE TRANSAÇÕES DO CARTÃO';
    cTitulo.font      = font({ bold: true, size: 20, color: { argb: COR.headerFg } });
    cTitulo.fill      = fill(COR.headerBg);
    cTitulo.alignment = { vertical: 'middle', horizontal: 'left' };

    // ── LINHA 3: SUBTÍTULO ────────────────────────────────────────────────────
    ws.mergeCells('B3:I3');
    ws.getRow(3).height = 20;
    const cSub = ws.getCell('B3');
    cSub.value     = `  Referência: ${mesRef}   •   Gerado em: ${new Date().toLocaleDateString('pt-BR', { day:'2-digit', month:'long', year:'numeric' })}`;
    cSub.font      = font({ size: 10, italic: true, color: { argb: 'FFCBD5E1' } });
    cSub.fill      = fill(COR.subBg);
    cSub.alignment = { vertical: 'middle', horizontal: 'left' };

    // ── LINHA 4: ESPAÇO ───────────────────────────────────────────────────────
    ws.getRow(4).height = 8;
    ['B','C','D','E','F','G','H','I'].forEach(col => {
        ws.getCell(`${col}4`).fill = fill('FFF8FAFC');
    });

    // ── LINHA 5: CARDS DE RESUMO ─────────────────────────────────────────────
    ws.mergeCells('B5:C5');
    ws.mergeCells('D5:E5');
    ws.mergeCells('F5:G5');
    ws.mergeCells('H5:I5');
    ws.getRow(5).height = 32;

    const resumoItems = [
        { cell: 'B5', label: '🏦 ISRAEL',  id: 'total-israel',  bg: COR.israelBg,  fg: COR.israelFg  },
        { cell: 'D5', label: '💳 DENISE',  id: 'total-denise',  bg: COR.deniseBg,  fg: COR.deniseFg  },
        { cell: 'F5', label: '👨‍👩‍👦 FAMÍLIA',  id: 'total-familia', bg: COR.familiaBg, fg: COR.familiaFg },
        { cell: 'H5', label: '💰 TOTAL',   id: 'total-geral',   bg: COR.resumoBg,  fg: COR.resumoFg  },
    ];

    resumoItems.forEach(({ cell, label, id, bg, fg }) => {
        const c    = ws.getCell(cell);
        const val  = getTxt(id);
        c.value    = `${label}  |  ${val}`;
        c.font     = font({ bold: true, size: 11, color: { argb: fg } });
        c.fill     = fill(bg);
        c.alignment = { vertical: 'middle', horizontal: 'center' };
        c.border   = { ...border('thin', 'FFFFFFFF') };
    });

    // ── LINHA 6: ESPAÇO ───────────────────────────────────────────────────────
    ws.getRow(6).height = 8;

    // ── LINHA 7: CABEÇALHO DA TABELA ─────────────────────────────────────────
    ws.getRow(7).height = 30;
    const COLS_HDR = ['B','C','D','E','F','G','H','I'];
    const LABELS   = ['CARTÃO','DATA','ESTABELECIMENTO','CATEGORIA','DESCRIÇÃO','DEVEDOR','PARCELA','VALOR'];

    LABELS.forEach((label, i) => {
        const c = ws.getCell(`${COLS_HDR[i]}7`);
        c.value     = label;
        c.font      = font({ bold: true, size: 11, color: { argb: COR.headerFg } });
        c.fill      = fill(COR.headerBg);
        c.alignment = { horizontal: 'center', vertical: 'middle' };
        c.border    = {
            bottom: { style: 'medium', color: { argb: 'FF0EA5E9' } }, // linha azul sky embaixo
            right:  i < 7 ? { style: 'thin', color: { argb: 'FF334155' } } : undefined,
        };
    });

    // ── LINHA 8+: DADOS ───────────────────────────────────────────────────────
    let excelRow = 8;
    linhas.forEach(({ cartao, data, estab, cat, desc, dev, parc, valor }, idx) => {
        const row    = ws.getRow(excelRow);
        row.height   = 22;
        const isZebra = idx % 2 === 1;
        const rowBg   = isZebra ? COR.zebradark : COR.zebraLight;
        const dvCor   = corDevedor(dev);

        // Espaçadores
        ws.getCell(`A${excelRow}`).fill = fill('FFFFFFFF');
        ws.getCell(`J${excelRow}`).fill = fill('FFFFFFFF');

        // Coluna B – Cartão
        const cCartao = ws.getCell(`B${excelRow}`);
        cCartao.value     = cartao;
        cCartao.font      = font({ size: 10, bold: false, color: { argb: 'FF1E293B' } });
        cCartao.fill      = fill(rowBg);
        cCartao.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cCartao.border    = border('hair');

        // Coluna C – Data
        const cData = ws.getCell(`C${excelRow}`);
        cData.value     = data;
        cData.font      = font({ size: 10, color: { argb: 'FF475569' } });
        cData.fill      = fill(rowBg);
        cData.alignment = { horizontal: 'center', vertical: 'middle' };
        cData.border    = border('hair');

        // Coluna D – Estabelecimento
        const cEstab = ws.getCell(`D${excelRow}`);
        cEstab.value     = estab;
        cEstab.font      = font({ size: 10, bold: true, color: { argb: 'FF0F172A' } });
        cEstab.fill      = fill(rowBg);
        cEstab.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cEstab.border    = border('hair');

        // Coluna E – Categoria
        const cCat = ws.getCell(`E${excelRow}`);
        cCat.value     = cat;
        cCat.font      = font({ size: 10, color: { argb: 'FF475569' } });
        cCat.fill      = fill(rowBg);
        cCat.alignment = { horizontal: 'center', vertical: 'middle' };
        cCat.border    = border('hair');

        // Coluna F – Descrição
        const cDesc = ws.getCell(`F${excelRow}`);
        cDesc.value     = desc;
        cDesc.font      = font({ size: 10, color: { argb: 'FF64748B' } });
        cDesc.fill      = fill(rowBg);
        cDesc.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cDesc.border    = border('hair');

        // Coluna G – Devedor (com tag colorida)
        const cDev = ws.getCell(`G${excelRow}`);
        cDev.value     = dev;
        cDev.font      = font({ size: 10, bold: true, color: { argb: dvCor.fg } });
        cDev.fill      = fill(dvCor.bg);
        cDev.alignment = { horizontal: 'center', vertical: 'middle' };
        cDev.border    = border('hair');

        // Coluna H – Parcela
        const cParc = ws.getCell(`H${excelRow}`);
        cParc.value     = parc;
        cParc.font      = font({ size: 10, color: { argb: 'FF64748B' } });
        cParc.fill      = fill(rowBg);
        cParc.alignment = { horizontal: 'center', vertical: 'middle' };
        cParc.border    = border('hair');

        // Coluna I – Valor
        const cVal = ws.getCell(`I${excelRow}`);
        cVal.value     = valor;
        cVal.numFmt    = '"R$"#,##0.00;[Red]"R$"-#,##0.00';
        cVal.font      = font({
            size: 10, bold: true,
            color: { argb: valor < 0 ? COR.negFg : 'FF0F172A' }
        });
        cVal.fill      = fill(rowBg);
        cVal.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
        cVal.border    = border('hair');

        excelRow++;
    });

    // ── LINHA TOTAL ───────────────────────────────────────────────────────────
    ws.getRow(excelRow).height = 28;

    ['B','C','D','E','F','G','H'].forEach(col => {
        const c = ws.getCell(`${col}${excelRow}`);
        if (col === 'H') {
            c.value     = 'TOTAL DA FATURA';
            c.font      = font({ bold: true, size: 12, color: { argb: COR.totalFg } });
            c.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
        }
        c.fill   = fill(COR.totalBg);
        c.border = border('thin', 'FF334155');
    });

    const cTotal = ws.getCell(`I${excelRow}`);
    cTotal.value     = totalGeral;
    cTotal.numFmt    = '"R$"#,##0.00';
    cTotal.font      = font({ bold: true, size: 13, color: { argb: 'FF38BDF8' } }); // Sky 400
    cTotal.fill      = fill(COR.totalBg);
    cTotal.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
    cTotal.border    = border('thin', 'FF334155');

    // ── LINHA RODAPÉ ─────────────────────────────────────────────────────────
    excelRow++;
    ws.mergeCells(`B${excelRow}:I${excelRow}`);
    ws.getRow(excelRow).height = 18;
    const cRodape = ws.getCell(`B${excelRow}`);
    cRodape.value     = `  Documento gerado automaticamente — ${linhas.length} transações registradas`;
    cRodape.font      = font({ size: 9, italic: true, color: { argb: 'FF94A3B8' } });
    cRodape.fill      = fill('FFF8FAFC');
    cRodape.alignment = { vertical: 'middle' };

    // ══════════════════════════════════════════════════════════════════════════
    // ABA 2 – RESUMO EXECUTIVO
    // ══════════════════════════════════════════════════════════════════════════
    const ws2 = wb.addWorksheet('📊 Resumo', {
        views: [{ showGridLines: false }]
    });

    ws2.columns = [
        { width: 4  }, // A espaçador
        { width: 40 }, // B
        { width: 22 }, // C
        { width: 4  }, // D espaçador
        { width: 40 }, // E
        { width: 22 }, // F
        { width: 4  }, // G espaçador
    ];

    // Cabeçalho da aba Resumo
    ws2.getRow(1).height = 8;
    ['B','C','E','F'].forEach(col => { ws2.getCell(`${col}1`).fill = fill(COR.headerBg); });

    ws2.mergeCells('B2:F2');
    ws2.getRow(2).height = 38;
    const cR2 = ws2.getCell('B2');
    cR2.value     = '  RESUMO EXECUTIVO';
    cR2.font      = font({ bold: true, size: 18, color: { argb: COR.headerFg } });
    cR2.fill      = fill(COR.headerBg);
    cR2.alignment = { vertical: 'middle', horizontal: 'left' };

    ws2.mergeCells('B3:F3');
    ws2.getRow(3).height = 18;
    const cR3 = ws2.getCell('B3');
    cR3.value     = `  Fatura de ${mesRef}   •   Total: ${fmtBRL(totalGeral)}`;
    cR3.font      = font({ size: 11, color: { argb: 'FFCBD5E1' } });
    cR3.fill      = fill(COR.subBg);
    cR3.alignment = { vertical: 'middle', horizontal: 'left' };

    ws2.getRow(4).height = 12;

    // Helper para bloco de tabela resumo
    const renderTabelaResumo = (startRow, startCol, titulo, dados, corBg) => {
        const hdrCol  = startCol;
        const valCol  = String.fromCharCode(startCol.charCodeAt(0) + 1);
        let row = startRow;

        // Título do bloco
        ws2.mergeCells(`${hdrCol}${row}:${valCol}${row}`);
        ws2.getRow(row).height = 26;
        const cTit = ws2.getCell(`${hdrCol}${row}`);
        cTit.value     = titulo;
        cTit.font      = font({ bold: true, size: 12, color: { argb: COR.headerFg } });
        cTit.fill      = fill(corBg);
        cTit.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cTit.border    = border('thin', '00000000');
        ws2.getCell(`${valCol}${row}`).fill = fill(corBg);
        row++;

        // Sub-header
        ws2.getRow(row).height = 20;
        const cHdr1 = ws2.getCell(`${hdrCol}${row}`);
        cHdr1.value     = 'DESCRIÇÃO';
        cHdr1.font      = font({ bold: true, size: 10, color: { argb: COR.subFg } });
        cHdr1.fill      = fill(COR.subBg);
        cHdr1.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cHdr1.border    = border('thin', 'FF1E293B');

        const cHdr2 = ws2.getCell(`${valCol}${row}`);
        cHdr2.value     = 'TOTAL';
        cHdr2.font      = font({ bold: true, size: 10, color: { argb: COR.subFg } });
        cHdr2.fill      = fill(COR.subBg);
        cHdr2.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
        cHdr2.border    = border('thin', 'FF1E293B');
        row++;

        // Linhas de dados
        const sorted = Object.entries(dados).sort((a, b) => b[1] - a[1]);
        sorted.forEach(([key, val], i) => {
            ws2.getRow(row).height = 20;
            const bg = i % 2 === 0 ? COR.zebraLight : COR.zebradark;

            const c1 = ws2.getCell(`${hdrCol}${row}`);
            c1.value     = key || '(sem informação)';
            c1.font      = font({ size: 10, color: { argb: 'FF1E293B' } });
            c1.fill      = fill(bg);
            c1.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
            c1.border    = border('hair');

            const c2 = ws2.getCell(`${valCol}${row}`);
            c2.value     = val;
            c2.numFmt    = '"R$"#,##0.00';
            c2.font      = font({ size: 10, bold: true, color: { argb: val < 0 ? COR.negFg : 'FF0F172A' } });
            c2.fill      = fill(bg);
            c2.alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
            c2.border    = border('hair');
            row++;
        });

        // Total do bloco
        ws2.getRow(row).height = 24;
        const cT1 = ws2.getCell(`${hdrCol}${row}`);
        cT1.value     = 'TOTAL';
        cT1.font      = font({ bold: true, size: 11, color: { argb: COR.totalFg } });
        cT1.fill      = fill(COR.totalBg);
        cT1.alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        cT1.border    = border('thin', 'FF334155');

        const sumVal   = Object.values(dados).reduce((a, b) => a + b, 0);
        const cT2      = ws2.getCell(`${valCol}${row}`);
        cT2.value      = sumVal;
        cT2.numFmt     = '"R$"#,##0.00';
        cT2.font       = font({ bold: true, size: 11, color: { argb: '  FF38BDF8' } });
        cT2.fill       = fill(COR.totalBg);
        cT2.alignment  = { horizontal: 'right', vertical: 'middle', indent: 1 };
        cT2.border     = border('thin', 'FF334155');

        return row + 2; // retorna próxima linha disponível (com espaço)
    };

    // Renderiza os três blocos (Cartão / Devedor / Categoria)
    let r2 = 5;
    r2 = renderTabelaResumo(r2, 'B', '🏦  POR CARTÃO',    porCartao,  'FF3730A3');
    r2 = renderTabelaResumo(r2, 'B', '👤  POR DEVEDOR',   porDevedor, 'FF0369A1');
    r2 = renderTabelaResumo(r2, 'B', '🏷️  POR CATEGORIA', porCat,     'FF047857');

    // ── DOWNLOAD ─────────────────────────────────────────────────────────────
    const buffer = await wb.xlsx.writeBuffer();
    const blob   = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    });
    const link      = document.createElement('a');
    link.href       = URL.createObjectURL(blob);
    link.download   = `Fatura_Cartoes_${window.currentMonth}_${window.currentYear}.xlsx`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
};

// =========================================================================
// EXPORTAÇÃO EXCEL PREMIUM (MENU CARTÕES) - FIM
// =========================================================================

// =========================================================================
// EXPORTAÇÃO PARA EXCEL PROFISSIONAL (MENU CARTÕES) - FIM
// =========================================================================

// Função para exportar como Excel para outros menus (exceto Cartões e Simulacões)
        async function exportToExcel() {
            const filteredData = getFilteredCardData();
            if (filteredData.length === 0) {
                showToast('Nenhum dado para exportar.', 'error');
                return;
            }

            // Mapeia os dados para o formato da folha de cálculo
            const dataToExport = filteredData.map(t => ({
                'Data': formatDate(t.transaction_date),
                'Estabelecimento': t.establishment,
                'Descrição': t.description || '-', // ADICIONADO: Nova coluna
                'Devedor': t.devedor || 'N/A',
                'Parcela': t.details || 'N/A',
                'Valor': parseFloat(t.amount) // Exporta como número
            }));

            // Adiciona a linha de total
            const total = filteredData.reduce((sum, t) => sum + parseFloat(t.amount), 0);
            dataToExport.push({}); // Linha em branco
            dataToExport.push({
                'Estabelecimento': 'TOTAL',
                'Valor': total
            });

            const worksheet = XLSX.utils.json_to_sheet(dataToExport);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Transacoes');

            // Ajusta a largura das colunas
            worksheet['!cols'] = [
                { wch: 12 }, // Data
                { wch: 40 }, // Estabelecimento
                { wch: 30 }, // Descrição (Nova largura)
                { wch: 15 }, // Devedor
                { wch: 15 }, // Parcela
                { wch: 15 }  // Valor
            ];
            
            // Formata a coluna de Valor como moeda (Agora é a coluna F)
            dataToExport.forEach((row, index) => {
                const cellRef = 'F' + (index + 2); // 'F' porque a coluna Valor andou uma casa para a direita
                if (worksheet[cellRef] && row['Valor'] !== undefined) {
                    worksheet[cellRef].t = 'n'; // tipo número
                    worksheet[cellRef].z = 'R$ #,##0.00'; // formato
                }
            });
            const totalCellRef = 'F' + (dataToExport.length + 1); // Passou de 'E' para 'F'
            if (worksheet[totalCellRef]) {
                 worksheet[totalCellRef].t = 'n';
                 worksheet[totalCellRef].z = 'R$ #,##0.00';
            }

            XLSX.writeFile(workbook, `fatura_cartao_${currentYear}_${currentMonth}.xlsx`);
        }
     
     
// EXPORTAÇÃO PARA PDF PROFISSIONAL (MENU CARTÕES)
async function exportToPDF() {
    const { jsPDF } = window.jspdf;
    
    const filteredData = getFilteredCardData();
    if (filteredData.length === 0) {
        if (typeof showToast === 'function') showToast('Nenhum dado para exportar.', 'error');
        else alert('Nenhum dado para exportar.');
        return;
    }

    // Modo Paisagem (Landscape) é essencial para 8 colunas
    const doc = new jsPDF('l', 'mm', 'a4'); 

    // --- CONFIGURAÇÃO DE CORES E DADOS ---
    const corPrincipal = [55, 48, 163]; // Indigo
    const corCinzaEscuro = [31, 41, 55];
    
    const totalIsrael = document.getElementById('total-israel')?.textContent || 'R$ 0,00';
    const totalDenise = document.getElementById('total-denise')?.textContent || 'R$ 0,00';
    const totalFamilia = document.getElementById('total-familia')?.textContent || 'R$ 0,00';
    const totalGeral = document.getElementById('total-geral')?.textContent || 'R$ 0,00';
    
    const cardSelector = document.getElementById('card-selector');
    const cardNameHeader = cardSelector && cardSelector.selectedIndex >= 0 ? cardSelector.options[cardSelector.selectedIndex].text : 'Diversos';
    const monthName = document.querySelector('#months-bar .active')?.textContent || window.currentMonth;
    const year = document.getElementById('cards-year-select')?.value || window.currentYear;

    // --- CABEÇALHO ---
    doc.setFont("helvetica", "bold");
    doc.setFontSize(18);
    doc.setTextColor(...corCinzaEscuro);
    doc.text(`RELATÓRIO DE FATURA: ${cardNameHeader.toUpperCase()}`, 14, 18);

    doc.setFontSize(11);
    doc.setTextColor(100, 116, 139);
    doc.text(`Competência: ${monthName} / ${year}`, 14, 25);

    // Barra de Resumo
    doc.setFillColor(243, 244, 246);
    doc.rect(14, 29, 269, 10, 'F');
    doc.setFontSize(9);
    doc.setTextColor(...corCinzaEscuro);
    doc.text(`RESUMO:   Israel: ${totalIsrael}   |   Denise: ${totalDenise}   |   Família: ${totalFamilia}   |   TOTAL: ${totalGeral}`, 18, 35.5);

    // --- PREPARAÇÃO DA TABELA (8 COLUNAS) ---
    const head = [['CARTÃO', 'DATA', 'ESTABELECIMENTO', 'CATEGORIA', 'DESCRIÇÃO', 'DEVEDOR', 'PARCELA', 'VALOR']];
    
    const body = filteredData.map(t => {
        // Lógica para obter o nome do cartão individualmente
        let nomeCartao = '-';
        if (t.card_id && typeof cardsData !== 'undefined') {
            const cInfo = cardsData.find(c => c.id == t.card_id);
            if (cInfo) nomeCartao = `${cInfo.bank_name} - ${cInfo.card_brand}`;
        } else {
            nomeCartao = cardNameHeader.includes('Todos') ? 'Diversos' : cardNameHeader;
        }

        return [
            nomeCartao,
            (typeof formatDate === 'function') ? formatDate(t.transaction_date) : t.transaction_date,
            t.establishment || '-',
            t.category_name || t.categoria || '-',
            t.description || '-', 
            t.devedor || 'Definir',
            t.details || '-',
            (typeof formatCurrency === 'function') ? formatCurrency(t.amount) : t.amount
        ];
    });

    // --- DESENHO DA TABELA ---
    doc.autoTable({
        startY: 43,
        head: head,
        body: body,
        theme: 'grid',
        styles: { fontSize: 8, cellPadding: 2.5, valign: 'middle' },
        headStyles: { fillColor: corPrincipal, textColor: 255, fontStyle: 'bold', halign: 'center' },
        columnStyles: {
            0: { cellWidth: 35 }, // CARTÃO (Nova coluna)
            1: { halign: 'center', cellWidth: 20 }, // DATA
            2: { cellWidth: 45 }, // ESTABELECIMENTO
            3: { cellWidth: 30 }, // CATEGORIA (Reduzido)
            4: { cellWidth: 40 }, // DESCRIÇÃO (Reduzido para dar espaço)
            5: { halign: 'center', cellWidth: 22 }, // DEVEDOR
            6: { halign: 'center', cellWidth: 18 }, // PARCELA
            7: { halign: 'right', cellWidth: 28, fontStyle: 'bold' } // VALOR
        },
        alternateRowStyles: { fillColor: [250, 250, 250] },
        didParseCell: function(data) {
            if (data.section === 'body' && data.column.index === 7) { 
                if (String(data.cell.raw).includes('-')) {
                    data.cell.styles.textColor = [220, 38, 38]; // Negativos em vermelho
                }
            }
        }
    });

    // Rodapé de Total
    const totalFooter = document.getElementById('transactions-total-footer')?.textContent || 'R$ 0,00';
    doc.autoTable({
        body: [['', '', '', '', '', '', 'TOTAL DA FATURA', totalFooter]],
        startY: doc.lastAutoTable.finalY,
        theme: 'grid',
        styles: { fontSize: 9, fontStyle: 'bold' },
        columnStyles: {
            6: { halign: 'right' },
            7: { halign: 'right', textColor: corPrincipal }
        }
    });

    // Paginação
    const pageCount = doc.internal.getNumberOfPages();
    for (let i = 1; i <= pageCount; i++) {
        doc.setPage(i);
        doc.setFontSize(8);
        doc.setTextColor(150);
        doc.text(`Página ${i} de ${pageCount} | Gerado em: ${new Date().toLocaleString()}`, 14, 200);
    }

    doc.save(`Fatura_${cardNameHeader.replace(/\s+/g, '_')}_${window.currentMonth}.pdf`);
}


        // Função para exportar como Imagem
        async function exportToImage() {
            // Seleciona o container principal da tela de cartões
            const elementToCapture = document.querySelector('[data-view-content="cards"] .max-w-7xl');
            if (!elementToCapture) {
                showToast('Erro ao encontrar elemento para captura.', 'error');
                return;
            }
            
            showToast('Gerando imagem... aguarde.', 'success');

            try {
                const canvas = await html2canvas(elementToCapture, {
                    backgroundColor: '#111827', // bg-gray-900 (cor de fundo do body)
                    useCORS: true,
                    scale: 2 // Aumenta a resolução
                });
                
                const link = document.createElement('a');
                link.download = `fatura_cartao_${currentYear}_${currentMonth}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();

            } catch (err) {
                console.error('Erro ao gerar imagem:', err);
                showToast('Erro ao gerar imagem. Verifique o console.', 'error');
            }
        }

        // Conecta botões de CARTÕES ao motor unificado FPExport
        document.getElementById('export-pdf-btn').addEventListener('click', () => window.FPExport ? window.FPExport.cartoes('pdf') : exportToPDF());
        document.getElementById('export-image-btn').addEventListener('click', () => window.FPExport ? window.FPExport.cartoes('img') : exportToImage());

        // ======================= NOVAS FUNÇÕES DE EXPORTAÇÃO (FATURAS) =======================

        // Helper para Faturas
        function getFilteredInvoicesData() {
            // Usa o array 'visibleInvoiceIds' que já é mantido pela função renderInvoices()
            return invoicesData.filter(inv => visibleInvoiceIds.includes(inv.id));
        }

        async function exportInvoicesToExcel() {
            const filteredData = getFilteredInvoicesData();
            if (filteredData.length === 0) {
                showToast('Nenhuma fatura para exportar.', 'error');
                return;
            }

            const dataToExport = filteredData.map(inv => ({
                'Vencimento': formatDate(inv.invoice_date),
                'Fornecedor': inv.vendor,
                'Devedor': inv.devedor || 'N/A',
                'Status': inv.status,
                'Data Pagamento': inv.payment_date ? formatDate(inv.payment_date) : 'N/A',
                'Valor': parseFloat(inv.amount)
            }));

            const total = filteredData.reduce((sum, inv) => inv.devedor !== 'Ignorar' ? sum + parseFloat(inv.amount) : sum, 0);
            dataToExport.push({}); // Linha em branco
            dataToExport.push({ 'Fornecedor': 'TOTAL', 'Valor': total });

            const worksheet = XLSX.utils.json_to_sheet(dataToExport);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Faturas');

            worksheet['!cols'] = [ { wch: 12 }, { wch: 40 }, { wch: 15 }, { wch: 15 }, { wch: 15 }, { wch: 15 } ];
            
            // Formata a coluna de Valor
            dataToExport.forEach((row, index) => {
                const cellRef = 'F' + (index + 2);
                if (worksheet[cellRef] && row['Valor'] !== undefined) {
                    worksheet[cellRef].t = 'n';
                    worksheet[cellRef].z = 'R$ #,##0.00';
                }
            });
            const totalCellRef = 'F' + (dataToExport.length + 1);
             if (worksheet[totalCellRef]) {
                 worksheet[totalCellRef].t = 'n';
                 worksheet[totalCellRef].z = 'R$ #,##0.00';
            }

            XLSX.writeFile(workbook, `faturas_${currentYear}_${currentMonth}.xlsx`);
        }

        async function exportInvoicesToPDF() {
            const { jsPDF } = window.jspdf;
            const filteredData = getFilteredInvoicesData();
            if (filteredData.length === 0) {
                showToast('Nenhuma fatura para exportar.', 'error');
                return;
            }

            const doc = new jsPDF();
            const monthName = monthsBar.querySelector('.active')?.textContent || '';
            const year = yearSelect.value;

            doc.setFontSize(18);
            doc.text(`Faturas - ${monthName} / ${year}`, 14, 20);

            const head = [['Vencimento', 'Fornecedor', 'Devedor', 'Status', 'Valor']];
            const body = filteredData.map(inv => [
                formatDate(inv.invoice_date),
                inv.vendor,
                inv.devedor || 'N/A',
                inv.status,
                formatCurrency(inv.amount)
            ]);

            doc.autoTable({
                head: head,
                body: body,
                startY: 28,
                headStyles: { fillColor: [41, 128, 185] },
                styles: { fontSize: 8 },
                columnStyles: {
                    0: { cellWidth: 20 },
                    1: { cellWidth: 75 },
                    2: { cellWidth: 20 },
                    3: { cellWidth: 20 },
                    4: { cellWidth: 25, halign: 'right' }
                }
            });

            // Adiciona total
            const total = filteredData.reduce((sum, inv) => inv.devedor !== 'Ignorar' ? sum + parseFloat(inv.amount) : sum, 0);
            doc.autoTable({
                body: [['', '', '', 'TOTAL', formatCurrency(total)]],
                startY: doc.lastAutoTable.finalY,
                theme: 'grid',
                styles: { fontSize: 9, fontStyle: 'bold' },
                columnStyles: { 4: { halign: 'right' } }
            });

            doc.save(`faturas_${currentYear}_${currentMonth}.pdf`);
        }

        async function exportInvoicesToImage() {
            const elementToCapture = document.querySelector('[data-view-content="invoices"] .max-w-7xl');
            if (!elementToCapture) return;
            showToast('Gerando imagem... aguarde.', 'success');

            try {
                const canvas = await html2canvas(elementToCapture, { backgroundColor: '#111827', useCORS: true, scale: 2 });
                const link = document.createElement('a');
                link.download = `faturas_${currentYear}_${currentMonth}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            } catch (err) {
                console.error('Erro ao gerar imagem:', err);
                showToast('Erro ao gerar imagem.', 'error');
            }
        }

        // ======================= NOVAS FUNÇÕES DE EXPORTAÇÃO (ANÁLISE) =======================

        async function exportAnalyticsToExcel() {
            const data = currentAnalyticsData;
            if (!data || Object.keys(data).length === 0) {
                showToast('Nenhum dado de análise para exportar.', 'error');
                return;
            }

            const dataToExport = [];
            
            // Adiciona Saldos
            if (data.new_balance_cards) {
                for (const debtor in data.new_balance_cards) {
                    const details = data.new_balance_cards[debtor];
                    dataToExport.push({ 'Categoria': `Saldo Final ${debtor}`, 'Valor': details.final_balance });
                    dataToExport.push({ 'Categoria': `  + Salário ${debtor}`, 'Valor': details.salary });
                    dataToExport.push({ 'Categoria': `  + Outras Receitas ${debtor}`, 'Valor': details.revenue });
                    dataToExport.push({ 'Categoria': `  - Despesas Gerais ${debtor}`, 'Valor': details.expense });
                    dataToExport.push({ 'Categoria': `  - Faturas/Cartões ${debtor}`, 'Valor': details.invoice_and_card_expense });
                }
                dataToExport.push({}); // Linha em branco
            }
            
            // Adiciona Gastos
            dataToExport.push({ 'Categoria': 'Gastos (Israel)', 'Valor': data.total_israel || 0 });
            dataToExport.push({ 'Categoria': 'Gastos (Denise)', 'Valor': data.total_denise || 0 });
            dataToExport.push({ 'Categoria': 'Gastos (Família)', 'Valor': data.total_familia || 0 });
            dataToExport.push({}); // Linha em branco

            // Adiciona Status Faturas
            dataToExport.push({ 'Categoria': 'Total Pago', 'Valor': data.total_paid || 0 });
            dataToExport.push({ 'Categoria': 'Total Pendente', 'Valor': data.total_pending || 0 });
            dataToExport.push({ 'Categoria': 'Vencendo', 'Valor': data.total_upcoming || 0 });
            dataToExport.push({ 'Categoria': 'Vencidos', 'Valor': data.total_overdue || 0 });
            
            // --- NOVO: TOTAL GERAL ---
            dataToExport.push({}); // Linha em branco
            dataToExport.push({ 'Categoria': 'TOTAL GERAL (ESTIMADO)', 'Valor': data.grand_total || 0 });
            // -------------------------

            const worksheet = XLSX.utils.json_to_sheet(dataToExport);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Analise');

            worksheet['!cols'] = [ { wch: 30 }, { wch: 20 } ];

            // Formata a coluna de Valor
            dataToExport.forEach((row, index) => {
                const cellRef = 'B' + (index + 2);
                if (worksheet[cellRef] && row['Valor'] !== undefined) {
                    worksheet[cellRef].t = 'n';
                    worksheet[cellRef].z = 'R$ #,##0.00';
                }
            });

            XLSX.writeFile(workbook, `analise_${currentYear}_${currentMonth}.xlsx`);
        }

        async function exportAnalyticsToPDF() {
    const { jsPDF } = window.jspdf;
    const data = currentAnalyticsData;
    if (!data || Object.keys(data).length === 0) {
        showToast('Nenhum dado de análise para exportar.', 'error');
        return;
    }
    
    const doc = new jsPDF();
    const monthName = analyticsMonthsBar.querySelector('.active')?.textContent || '';
    const year = analyticsYearSelect.value;
    let startY = 28;
    const pageHeight = doc.internal.pageSize.height || 297; // Altura padrão A4

    doc.setFontSize(18);
    doc.text(`Análise Financeira - ${monthName} / ${year}`, 14, 20);
    
    // --- 1. SEÇÃO DE SALDOS (Com Saldo Final Conjunto) ---
    if (data.new_balance_cards && Object.keys(data.new_balance_cards).length > 0) {
        doc.setFontSize(14);
        doc.text('Resumo de Saldos', 14, startY);
        startY += 6;
        
        const balanceBody = [];
        let saldoConjunto = 0; // Acumulador para o Saldo Conjunto
        
        for (const debtor in data.new_balance_cards) {
            const details = data.new_balance_cards[debtor];
            saldoConjunto += parseFloat(details.final_balance || 0);
            
            balanceBody.push([{ content: `Saldo Final ${debtor}`, styles: { fontStyle: 'bold' } }, { content: formatCurrency(details.final_balance), styles: { fontStyle: 'bold' } }]);
            balanceBody.push([`  + Salário ${debtor}`, formatCurrency(details.salary)]);
            balanceBody.push([`  + Outras Receitas ${debtor}`, formatCurrency(details.revenue)]);
            balanceBody.push([`  - Despesas Gerais ${debtor}`, formatCurrency(details.expense)]);
            balanceBody.push([`  - Faturas/Cartões ${debtor}`, formatCurrency(details.invoice_and_card_expense)]);
        }
        
        // Adiciona a linha de Saldo Final Conjunto em destaque no final do bloco
        balanceBody.push([{ content: 'SALDO FINAL CONJUNTO', styles: { fontStyle: 'bold', fillColor: [220, 220, 220] } }, { content: formatCurrency(saldoConjunto), styles: { fontStyle: 'bold', fillColor: [220, 220, 220] } }]);

        doc.autoTable({
            head: [['Categoria', 'Valor']],
            body: balanceBody,
            startY: startY,
            headStyles: { fillColor: [41, 128, 185] },
            styles: { fontSize: 9 },
            columnStyles: { 1: { halign: 'right' } }
        });
        startY = doc.lastAutoTable.finalY + 10;
    }

    // --- 2. SEÇÃO DE GASTOS (Israel, Denise, Família) ---
    if (startY > pageHeight - 40) { doc.addPage(); startY = 20; } // Quebra de página segura
    doc.setFontSize(14);
    doc.text('Resumo de Gastos (Faturas e Contas)', 14, startY);
    startY += 6;
    doc.autoTable({
        head: [['Categoria', 'Valor']],
        body: [
            ['Gastos (Israel)', formatCurrency(data.total_israel || 0)],
            ['Gastos (Denise)', formatCurrency(data.total_denise || 0)],
            ['Gastos (Família)', formatCurrency(data.total_familia || 0)],
        ],
        startY: startY,
        headStyles: { fillColor: [41, 128, 185] },
        styles: { fontSize: 9 },
        columnStyles: { 1: { halign: 'right' } }
    });
    startY = doc.lastAutoTable.finalY + 10;
    
    // --- 3. SEÇÃO GASTOS POR CATEGORIA (Novo) ---
    if (data.categories_chart && data.categories_chart.length > 0) {
        if (startY > pageHeight - 50) { doc.addPage(); startY = 20; }
        doc.setFontSize(14);
        doc.text('Gastos por Categoria', 14, startY);
        startY += 6;
        
        // Ordena as categorias da mais cara para a mais barata
        const sortedCategories = [...data.categories_chart].sort((a, b) => parseFloat(b.total) - parseFloat(a.total));
        
        const catBody = sortedCategories.map(cat => [
            cat.name, 
            formatCurrency(cat.total)
        ]);
        
        doc.autoTable({
            head: [['Categoria', 'Total Gasto']],
            body: catBody,
            startY: startY,
            headStyles: { fillColor: [41, 128, 185] },
            styles: { fontSize: 9 },
            columnStyles: { 1: { halign: 'right' } }
        });
        startY = doc.lastAutoTable.finalY + 10;
    }

    // --- 4. SEÇÃO TOP 5 MAIORES GASTOS (Novo) ---
    // Faz uma varredura flexível caso o seu backend retorne 'top_expenses', 'top_5_expenses' ou 'top5'
    const topExpenses = data.top_expenses || data.top_5_expenses || data.top5;
    if (topExpenses && topExpenses.length > 0) {
        if (startY > pageHeight - 50) { doc.addPage(); startY = 20; }
        doc.setFontSize(14);
        doc.text('Top Maiores Gastos', 14, startY);
        startY += 6;
        
        const topBody = topExpenses.map((exp, index) => [
            `${index + 1}º`,
            exp.establishment || exp.name || '-',
            formatCurrency(exp.amount || exp.total || exp.value || 0)
        ]);
        
        doc.autoTable({
            head: [['#', 'Estabelecimento', 'Valor']],
            body: topBody,
            startY: startY,
            headStyles: { fillColor: [41, 128, 185] },
            styles: { fontSize: 9 },
            columnStyles: { 
                0: { cellWidth: 15 },
                2: { halign: 'right' } 
            }
        });
        startY = doc.lastAutoTable.finalY + 10;
    }

    // --- 5. SEÇÃO STATUS FATURAS E TOTAL GERAL ---
    if (startY > pageHeight - 50) { doc.addPage(); startY = 20; }
    doc.setFontSize(14);
    doc.text('Status Faturas e Total Geral', 14, startY);
    startY += 6;
    doc.autoTable({
        head: [['Status', 'Valor']],
        body: [
            ['Total Pago', formatCurrency(data.total_paid || 0)],
            ['Total Pendente', formatCurrency(data.total_pending || 0)],
            ['Vencendo', formatCurrency(data.total_upcoming || 0)],
            ['Vencidos', formatCurrency(data.total_overdue || 0)],
            ['TOTAL GERAL (ESTIMADO)', formatCurrency(data.grand_total || 0)],
        ],
        startY: startY,
        headStyles: { fillColor: [41, 128, 185] },
        styles: { fontSize: 9 },
        columnStyles: { 1: { halign: 'right' } },
        didParseCell: function (data) {
            if (data.row.index === 4) { // Pinta e coloca em negrito a linha do Total Geral Estimado
                data.cell.styles.fontStyle = 'bold';
                data.cell.styles.fillColor = [220, 220, 220];
            }
        }
    });
    
    doc.save(`analise_${currentYear}_${currentMonth}.pdf`);
}

        async function exportAnalyticsToImage() {
            const elementToCapture = document.querySelector('[data-view-content="analytics"] .max-w-7xl');
            if (!elementToCapture) return;
            showToast('Gerando imagem... aguarde.', 'success');

            try {
                const canvas = await html2canvas(elementToCapture, { backgroundColor: '#111827', useCORS: true, scale: 2 });
                const link = document.createElement('a');
                link.download = `analise_${currentYear}_${currentMonth}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            } catch (err) {
                console.error('Erro ao gerar imagem:', err);
                showToast('Erro ao gerar imagem.', 'error');
            }
        }
        
        // Conecta botões de FATURAS e ANÁLISE ao motor unificado FPExport
        document.getElementById('export-faturas-xls-btn').addEventListener('click', () => window.FPExport ? window.FPExport.faturas('excel') : exportInvoicesToExcel());
        document.getElementById('export-faturas-pdf-btn').addEventListener('click', () => window.FPExport ? window.FPExport.faturas('pdf') : exportInvoicesToPDF());
        document.getElementById('export-faturas-img-btn').addEventListener('click', () => window.FPExport ? window.FPExport.faturas('img') : exportInvoicesToImage());
        
        document.getElementById('export-analise-xls-btn').addEventListener('click', () => window.FPExport ? window.FPExport.analise('excel') : exportAnalyticsToExcel());
        document.getElementById('export-analise-pdf-btn').addEventListener('click', () => window.FPExport ? window.FPExport.analise('pdf') : exportAnalyticsToPDF());
        document.getElementById('export-analise-img-btn').addEventListener('click', () => window.FPExport ? window.FPExport.analise('img') : exportAnalyticsToImage());

        // ======================= FIM DAS NOVAS FUNÇÕES DE EXPORTAÇÃO =======================


// ======================= FUNÇÕES DE BACKUP =======================
        
        // Botão Criar Backup
        const btnBackup = document.getElementById('create-backup-btn');
if (btnBackup) {
    btnBackup.addEventListener('click', async function() {
        // Elementos da UI
        const progressContainer = document.getElementById('backup-progress-container');
        const percentageText = document.getElementById('backup-percentage');
        
        // Procura a barra colorida que vai preencher (a div dentro da barra cinzenta)
        // Se a sua barra não tiver id, ele pega a primeira div dentro da bg-gray-700
        const progressBar = progressContainer.querySelector('.bg-gray-700 > div') || progressContainer.querySelector('.bg-blue-600');

        if (!confirm('Deseja criar um novo backup agora?')) return;

        // 1. Prepara a UI (Bloqueia o botão e mostra a janela de progresso)
        const originalText = this.innerHTML;
        this.disabled = true;
        this.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i>Processando...';
        
        progressContainer.classList.remove('hidden');
        
        // Zera a barra
        let progress = 0;
        percentageText.innerText = '0%';
        if (progressBar) progressBar.style.width = '0%';

        // 2. Animação Inteligente (Vai até 90% enquanto espera o servidor)
        const interval = setInterval(() => {
            if (progress < 90) {
                // Aumenta um valor aleatório entre 1 e 5 para parecer natural
                progress += Math.floor(Math.random() * 5) + 1;
                if (progress > 90) progress = 90; // Trava no 90%
                
                percentageText.innerText = progress + '%';
                if (progressBar) progressBar.style.width = progress + '%';
            }
        }, 400); // Atualiza a cada 400ms

        try {
            // 3. Faz a chamada real ao servidor 
            // ATENÇÃO: Verifique se a URL da sua API de backup é esta mesma!
            const response = await fetch('includes/api.php?action=create_backup', { method: 'POST' });
            const result = await response.json();

            clearInterval(interval); // Para a animação simulada

            if (result.success) {
    // 1. Completa a barra de progresso
    progress = 100;
    percentageText.innerText = '100%';
    if (progressBar) progressBar.style.width = '100%';

    setTimeout(() => {
        progressContainer.classList.add('hidden');
        
        // 2. ATUALIZA A TELA COM OS DADOS NOVOS QUE VIERAM DA API
        const downloadBtn = document.getElementById('download-backup-btn');

        if (result.filename) {
            // Atualiza o cartão de status com o backup recém-criado
            window.fpRenderBackupStatus({
                state: 'ok',
                fileName: result.filename,
                size: result.size,
                createdAt: new Date().toISOString(),
                justCreated: true
            });
        }

        if (downloadBtn && result.path) {
            // Atualiza o "caminho" secreto do botão de download
            downloadBtn.dataset.path = result.path;
        }

        alert('✅ Backup criado com sucesso!');

        // 3. Restaura o botão de criar
        btnBackup.disabled = false;
        btnBackup.innerHTML = originalText;
    }, 800);
} else {
    throw new Error(result.message || result.error || 'Erro desconhecido ao gerar backup.');
}

        } catch (error) {
            // Em caso de erro
            clearInterval(interval);
            progressContainer.classList.add('hidden');
            alert('❌ Erro: ' + error.message);
            
            // Volta o botão ao normal
            this.disabled = false;
            this.innerHTML = originalText;
        }
    });
}

        // Botão Download
        document.getElementById('download-backup-btn').addEventListener('click', () => {
            const path = document.getElementById('download-backup-btn').dataset.path;
            if (path) {
                window.location.href = 'includes/api.php?action=download_backup'; // Download autenticado
            } else {
                showToast('Nenhum caminho de backup encontrado.', 'error');
            }
        });

        // Resultado da restauração (com aviso + comando copiável quando algo ficou pendente)
        function handleRestoreResult(result, statusMsg, okText) {
            if (result.success && result.warning) {
                statusMsg.innerHTML = '';
                const box = document.createElement('div');
                box.className = 'mt-2 p-3 rounded-lg border border-amber-500/50 bg-amber-500/10 text-left';
                const p = document.createElement('p');
                p.className = 'text-sm text-amber-300 font-semibold';
                p.textContent = result.message;
                box.appendChild(p);
                if (result.command) {
                    const row = document.createElement('div');
                    row.className = 'mt-2 flex items-stretch rounded-lg overflow-hidden border border-slate-700 bg-slate-950';
                    const code = document.createElement('code');
                    code.className = 'flex-1 px-3 py-2 text-xs text-emerald-300 font-mono break-all whitespace-pre-wrap';
                    code.textContent = result.command;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'shrink-0 px-3 bg-slate-800 hover:bg-indigo-600 text-white text-xs font-semibold';
                    btn.innerHTML = '<i class="fa-regular fa-copy mr-1"></i>Copiar';
                    btn.addEventListener('click', async () => {
                        let ok = false;
                        try { await navigator.clipboard.writeText(result.command); ok = true; } catch (_) {
                            const ta = document.createElement('textarea'); ta.value = result.command; document.body.appendChild(ta);
                            ta.select(); try { ok = document.execCommand('copy'); } catch (_) {} ta.remove();
                        }
                        btn.innerHTML = ok ? '<i class="fa-solid fa-check mr-1"></i>Copiado' : 'Selecione e copie';
                        setTimeout(() => { btn.innerHTML = '<i class="fa-regular fa-copy mr-1"></i>Copiar'; }, 1800);
                    });
                    row.append(code, btn);
                    box.appendChild(row);
                }
                statusMsg.appendChild(box);
                showToast('Restauração concluída com uma pendência — veja o aviso.', 'warning');
            } else if (result.success) {
                statusMsg.textContent = okText;
                showToast('Restauração concluída! A página será recarregada.');
                setTimeout(() => window.location.reload(), 2000);
            } else {
                showToast(result.message || 'Falha ao restaurar.', 'error');
                statusMsg.textContent = 'Erro ao restaurar backup: ' + (result.message || '');
            }
        }

        // Botão Restaurar do Servidor
        document.getElementById('restore-backup-btn').addEventListener('click', async () => {
            const statusMsg = document.getElementById('restore-status-message');
            if (!confirm('TEM CERTEZA?\n\nEsta ação irá SOBRESCREVER todos os dados e arquivos atuais pelo último backup salvo no servidor. Esta ação não pode ser desfeita.')) return;

            statusMsg.textContent = 'Restaurando... O sistema pode ficar indisponível. Aguarde...';
            const result = await apiCall('restore_backup', { method: 'POST' });
            handleRestoreResult(result, statusMsg, 'Restauração concluída com sucesso! Recarregando...');
        });

        // Botão para acionar o input file
        document.getElementById('upload-backup-btn').addEventListener('click', () => {
            document.getElementById('upload-backup-input').click();
        });

        // Input file (ao selecionar um arquivo)
        document.getElementById('upload-backup-input').addEventListener('change', async (event) => {
            const fileInput = event.target;
            if (fileInput.files.length === 0) return;

            const file = fileInput.files[0];
            if (!file.name.endsWith('.tar.gz')) {
                showToast('Arquivo inválido. Envie apenas arquivos .tar.gz', 'error');
                fileInput.value = ''; // Limpa o input
                return;
            }

            const statusMsg = document.getElementById('restore-status-message');
            if (!confirm(`TEM CERTEZA?\n\nEsta ação irá SOBRESCREVER todos os dados e arquivos atuais pelo backup "${file.name}". Esta ação não pode ser desfeita.`)) {
                fileInput.value = ''; // Limpa o input
                return;
            }

            statusMsg.textContent = 'Enviando arquivo e restaurando... Aguarde...';
            
            const formData = new FormData();
            formData.append('backupFile', file);

            const result = await apiCall('upload_restore', { method: 'POST', body: formData });
            handleRestoreResult(result, statusMsg, 'Restauração do upload concluída! Recarregando...');
            fileInput.value = ''; // Limpa o input
        });

// Backup no Google Drive - INICIO
// ==========================================
// MOTOR DE BACKUPS (LOCAL E NUVEM)
// ==========================================

// 1. Botão: Criar Backup no Google Drive (Antigo "Nuvem")
// ==========================================
// MOTOR DE BACKUPS (NUVEM COMPLETO E DEV)
// ==========================================

// 1. BOTÃO PRINCIPAL: Criar Backup no Google Drive (Completo)
document.getElementById('cloud-backup-btn')?.addEventListener('click', async (e) => {
    e.preventDefault(); // Impede o envio de formulários fantasmas
    const btn = document.getElementById('cloud-backup-btn');
    if (!btn) return;
    
    const originalText = btn.innerHTML;
    const container = document.getElementById('backup-progress-container');
    const bar = document.getElementById('backup-progress-bar');
    const pct = document.getElementById('backup-percentage');
    const status = document.getElementById('backup-status-text');

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processando...';
    container?.classList.remove('hidden');
    
    const updateProgress = (percentage, text) => {
        if (bar) bar.style.width = percentage + '%';
        if (pct) pct.innerText = percentage + '%';
        if (status) status.innerText = text;
    };

    try {
        updateProgress(10, 'Gerando banco de dados (SQL)...');
        let res1 = await apiCall('cloud_backup_sql');
        if(!res1.success) throw new Error(res1.message);
        
        updateProgress(40, 'Compactando arquivos do site...');
        let res2 = await apiCall('cloud_backup_zip');
        if(!res2.success) throw new Error(res2.message);

        updateProgress(75, 'Enviando para o Google Drive...');
        let res3 = await apiCall('cloud_backup_upload');
        if(!res3.success) throw new Error(res3.message);

        updateProgress(100, 'Concluído!');
        
        // Notificação visual de Sucesso
        const statusEl = document.getElementById('cloud-status-message');
        if (statusEl) {
            statusEl.innerText = 'Backup Completo salvo no Drive com sucesso!';
            statusEl.className = 'text-sm font-medium mt-4 h-4 text-green-400';
            setTimeout(() => { statusEl.innerText = ''; }, 5000);
        }
        setTimeout(() => container?.classList.add('hidden'), 4000);

    } catch (error) {
        console.error('Erro no backup principal:', error);
        updateProgress(0, 'Erro no processo.');
        
        // Notificação visual de Erro
        const statusEl = document.getElementById('cloud-status-message');
        if (statusEl) {
            statusEl.innerText = 'ERRO: ' + error.message;
            statusEl.className = 'text-sm font-medium mt-4 h-4 text-red-400';
            setTimeout(() => { statusEl.innerText = ''; }, 7000);
        }
        setTimeout(() => container?.classList.add('hidden'), 5000);
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
});

// 2. BOTÃO SECUNDÁRIO: Criar Cópia de Segurança DEV (Apenas API e Index)
document.getElementById('cloud-backup-dev-btn')?.addEventListener('click', async (e) => {
    e.preventDefault(); 
    const btn = document.getElementById('cloud-backup-dev-btn');
    if (!btn) return;
    
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i> Criando Cópia DEV...';
    
    try {
        const formData = new FormData();
        formData.append('action', 'cloud_backup_dev');

        const response = await fetch('includes/api.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) throw new Error('Erro de Rede: ' + response.status);
        
        const res = await response.json();
        if(!res.success) throw new Error(res.message);
        
        // Notificação visual de Sucesso
        const statusEl = document.getElementById('cloud-status-message');
        if (statusEl) {
            statusEl.innerText = res.message;
            statusEl.className = 'text-sm font-medium mt-4 h-4 text-green-400';
            setTimeout(() => { statusEl.innerText = ''; }, 5000);
        }

        // Atualiza a linha estática de histórico
        const lastDevEl = document.getElementById('last-dev-backup-info');
        if (lastDevEl && res.timestamp) {
            lastDevEl.innerText = 'Última Cópia DEV: ' + res.timestamp;
        }
        
    } catch (error) {
        console.error('Erro no backup DEV:', error);
        // Notificação visual de Erro
        const statusEl = document.getElementById('cloud-status-message');
        if (statusEl) {
            statusEl.innerText = 'ERRO: ' + error.message;
            statusEl.className = 'text-sm font-medium mt-4 h-4 text-red-400';
            setTimeout(() => { statusEl.innerText = ''; }, 7000);
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
});


// 2. Botão: Criar Backup Agora (Local)
document.getElementById('local-backup-btn')?.addEventListener('click', function() {
    // Coloque aqui a sua função antiga de backup local
    showToast('Iniciando backup no servidor...', 'info');
});

// 3. Botão: Download do Último Backup
document.getElementById('download-backup-btn').addEventListener('click', () => {
    const path = document.getElementById('download-backup-btn').dataset.path;
    if (path) {
        window.location.href = path; // Inicia o download direto do arquivo
    } else {
        showToast('Nenhum caminho de backup encontrado.', 'error');
    }
});

// Backup no Google Drive - FIM

        // ======================= FIM DAS FUNÇÕES DE BACKUP =======================

// ======================= NOVAS FUNÇÕES DE SIMULAÇÃO (CÓPIA DA PREVISÃO) =======================
        

        function populateSimulacaoFilters() {
            const simulacaoYearSelect = document.getElementById('simulacao-year-select');
            const simulacaoMonthsBar = document.getElementById('simulacao-months-bar');
            
            const yearChanged = () => { 
                currentYear = parseInt(simulacaoYearSelect.value); 
                fetchSimulacaoData(); 
            };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                // Atualiza a barra de meses para o novo mês ativo
                populateMonthsBar(simulacaoMonthsBar, currentMonth, monthChanged);
                fetchSimulacaoData();
            };
            
            populateYearSelect(simulacaoYearSelect, currentYear, yearChanged);
            populateMonthsBar(simulacaoMonthsBar, currentMonth, monthChanged);

            populateCardSelector(document.getElementById('simulacao-card-selector'), true);
        }

    async function fetchSimulacaoData() { // Renomeado de fetchPrevisaoTransactions
        const card_id = document.getElementById('simulacao-card-selector').value;
        const year = document.getElementById('simulacao-year-select').value;

        // *** MUDANÇA PRINCIPAL: CHAMA A NOVA API ***
        const result = await apiCall('get_simulation_data', { 
            params: { 
                card_id: card_id || 0,
                year: year, 
                month: currentMonth 
            } 
        });
        // *******************************************

        if (result.success) {
            simulacaoTransactionsData = { // Renomeado
                cards: result.cards || [],
                invoices: result.invoices || [],
                debits: result.debits || []
            };
        } else {
            simulacaoTransactionsData = { cards: [], invoices: [], debits: [] }; // Renomeado
            showToast(result.message || 'Erro ao buscar simulação.', 'error');
        }

        sortSimulacaoTransactions(); // Renomeado
        renderSimulacaoTransactions(); // Renomeado
        updateSimulacaoSortIcons(); // Renomeado
    }

// Memória de estado das seções (true = visível, false = colapsado)
window.simulacaoToggleState = {
    cards: false,
    invoices: false,
    debits: false
};

// Função para alternar as seções (Accordion)
window.toggleSimulationSection = function(section) {
    window.simulacaoToggleState[section] = !window.simulacaoToggleState[section];
    const body = document.getElementById(`simulacao-${section}-body`);
    const icon = document.getElementById(`icon-${section}`);
    
    if (window.simulacaoToggleState[section]) {
        body.classList.remove('hidden');
        if (icon) icon.classList.add('rotate-90');
    } else {
        body.classList.add('hidden');
        if (icon) icon.classList.remove('rotate-90');
    }
};

function renderSimulacaoTransactions() {
    const cardsBody = document.getElementById('simulacao-cards-body');
    const invoicesBody = document.getElementById('simulacao-invoices-body');
    const debitsBody = document.getElementById('simulacao-debits-body');

    if (!cardsBody || !invoicesBody || !debitsBody) return;

    cardsBody.innerHTML = '';
    invoicesBody.innerHTML = '';
    debitsBody.innerHTML = '';

    const card_id = document.getElementById('simulacao-card-selector')?.value;
    const searchTerm = (document.getElementById('simulacao-search-input')?.value || '').toLowerCase();
    const selectedDebtor = document.getElementById('simulacao-debtor-filter')?.value || '';
    const installmentFilter = document.getElementById('simulacao-installment-filter')?.value || 'todas';
    const splitCheckbox = document.getElementById('simulacao-split-familia-checkbox')?.checked || false;

    // Filtro básico de pesquisa e parcelas
    const preFilter = (t, type) => {
        const searchMatch = (!searchTerm || (t.establishment && t.establishment.toLowerCase().includes(searchTerm)));
        let installmentMatch = true;
        if (type === 'cards') {
            const isParcelada = t.details && t.details.includes('/');
            if (installmentFilter === 'parceladas') installmentMatch = isParcelada;
            else if (installmentFilter === 'nao-parceladas') installmentMatch = !isParcelada;
        }
        return searchMatch && installmentMatch;
    };

    const preFilteredCards = (simulacaoTransactionsData.cards || []).filter(t => preFilter(t, 'cards'));
    const preFilteredInvoices = (simulacaoTransactionsData.invoices || []).filter(t => preFilter(t, 'invoices'));
    const preFilteredDebits = (simulacaoTransactionsData.debits || []).filter(t => preFilter(t, 'debits'));

    // Cálculo dos totais para os Cards Superiores
    let totalIsrael = 0, totalDenise = 0, totalFamilia = 0, totalOutros = 0;
    
    [...preFilteredCards, ...preFilteredInvoices, ...preFilteredDebits].forEach(t => {
        if (t.devedor === 'Ignorar') return;
        const amount = parseFloat(t.amount || 0);
        switch (t.devedor) {
            case 'Israel': totalIsrael += amount; break;
            case 'Denise': totalDenise += amount; break;
            case 'Familia': totalFamilia += amount; break;
            default: if (!t.devedor) { totalOutros += amount; } break;
        }
    });

    if (splitCheckbox) {
        const halfFamilia = totalFamilia / 2;
        totalIsrael += halfFamilia;
        totalDenise += halfFamilia;
        totalFamilia = 0;
    }

    // Atualiza os Cards coloridos no topo
    if(document.getElementById('simulacao-total-israel')) document.getElementById('simulacao-total-israel').textContent = formatCurrency(totalIsrael);
    if(document.getElementById('simulacao-total-denise')) document.getElementById('simulacao-total-denise').textContent = formatCurrency(totalDenise);
    if(document.getElementById('simulacao-total-familia')) document.getElementById('simulacao-total-familia').textContent = formatCurrency(totalFamilia);
    if(document.getElementById('simulacao-total-geral')) document.getElementById('simulacao-total-geral').textContent = formatCurrency(totalIsrael + totalDenise + totalFamilia + totalOutros);

// Função para renderizar as linhas de cada grupo (COM O CARIMBO INVISÍVEL EXATO)
    const renderGroup = (list, targetBody, type) => {
        let filteredList = list.filter(t => !selectedDebtor || (selectedDebtor === 'Outros' ? !t.devedor : t.devedor === selectedDebtor));
        
        if (filteredList.length === 0) {
            const msg = (type === 'cards' && !card_id) ? "Selecione um cartão." : "Nenhum lançamento.";
            targetBody.innerHTML = `<tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 italic">${msg}</td></tr>`;
            return 0;
        }
        
        let subtotal = 0;
        filteredList.forEach(t => {
            subtotal += parseFloat(t.amount || 0);
            const debtorClass = t.devedor ? `debtor-${t.devedor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
            
            // --- O CARIMBO DE CARTÃO (Cópia exata do que deu certo) ---
            let nomeDoCartao = '-';
            if (type === 'cards') {
                nomeDoCartao = 'Vários Cartões';
                if (t.card_id && typeof cardsData !== 'undefined') {
                    const cInfo = cardsData.find(c => c.id == t.card_id);
                    if (cInfo) nomeDoCartao = `${cInfo.bank_name} - ${cInfo.card_brand}`;
                }
            }
            // -----------------------------------------------------------

            targetBody.innerHTML += `
                <tr data-cartao="${nomeDoCartao}" class="hover:bg-gray-800 border-b border-gray-800">
                    <td class="px-6 py-5 text-gray-400">${formatDate(t.transaction_date)}</td>
                    <td class="px-6 py-5 text-white font-medium">${t.establishment}</td>
                    <td class="px-6 py-5"><span class="debtor-tag ${debtorClass}">${t.devedor || 'Definir'}</span></td>
                    <td class="px-6 py-5 text-gray-400">${t.details || '-'}</td>
                    <td class="px-6 py-5 text-right text-white font-semibold">${formatCurrency(t.amount)}</td>
                </tr>`;
        });
        return subtotal;
    };

    const sCards = renderGroup(preFilteredCards, cardsBody, 'cards');
    const sInvs = renderGroup(preFilteredInvoices, invoicesBody, 'invoices');
    const sDebs = renderGroup(preFilteredDebits, debitsBody, 'debits');
    
    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = formatCurrency(val);
    };

    setVal('simulacao-total-footer-cards', sCards);
    setVal('simulacao-total-footer-invoices', sInvs);
    setVal('simulacao-total-footer-debits', sDebs);
    setVal('simulacao-total-footer-consolidado', sCards + sInvs + sDebs);

    setVal('simulacao-header-total-cards', sCards);
    setVal('simulacao-header-total-invoices', sInvs);
    setVal('simulacao-header-total-debits', sDebs);

    ['cards', 'invoices', 'debits'].forEach(section => {
        const body = document.getElementById(`simulacao-${section}-body`);
        const icon = document.getElementById(`icon-${section}`);
        if (body) {
            if (window.simulacaoToggleState[section]) {
                body.classList.remove('hidden');
                if (icon) icon.classList.add('rotate-90');
            } else {
                body.classList.add('hidden');
                if (icon) icon.classList.remove('rotate-90');
            }
        }
    });
}

function sortSimulacaoTransactions() { // Renomeado
    const sortFn = (a, b) => {
        const col = simulacaoSortColumn; // Renomeado
        const dir = simulacaoSortDirection === 'asc' ? 1 : -1; // Renomeado
        const valA = a[col];
        const valB = b[col];
        let comparison = 0;
        if (col === 'amount') {
            comparison = parseFloat(valA) - parseFloat(valB);
        } else if (col === 'transaction_date') {
            comparison = new Date(valA) - new Date(valB);
        } else {
            comparison = (valA || '').localeCompare(valB || '', 'pt-BR', { sensitivity: 'base' });
        }
        return comparison * dir;
    };
    if (simulacaoTransactionsData.cards) { // Renomeado
        simulacaoTransactionsData.cards.sort(sortFn); // Renomeado
    }
    const dateSortFn = (a, b) => {
        const dir = simulacaoSortDirection === 'asc' ? 1 : -1; // Renomeado
        return (new Date(a.transaction_date) - new Date(b.transaction_date)) * dir;
    };
    if (simulacaoTransactionsData.invoices) { // Renomeado
        simulacaoTransactionsData.invoices.sort(simulacaoSortColumn === 'transaction_date' ? dateSortFn : sortFn); // Renomeado
    }
    if (simulacaoTransactionsData.debits) { // Renomeado
        simulacaoTransactionsData.debits.sort(simulacaoSortColumn === 'transaction_date' ? dateSortFn : sortFn); // Renomeado
    }
}

function updateSimulacaoSortIcons() { // Renomeado
    document.querySelectorAll('#simulacao-transactions-table-head .sortable-header').forEach(header => { // Renomeado
        const icon = header.querySelector('.sort-icon');
        if (!icon) return;
        if (header.dataset.sort === simulacaoSortColumn) { // Renomeado
            icon.className = `sort-icon fas ${simulacaoSortDirection === 'asc' ? 'fa-sort-up text-white' : 'fa-sort-down text-white'}`; // Renomeado
        } else {
            icon.className = 'sort-icon fa-solid fa-sort'; 
        }
    });
}

function getFilteredSimulacaoData() { // Renomeado
    const searchTerm = document.getElementById('simulacao-search-input').value.toLowerCase();
    const selectedDebtor = document.getElementById('simulacao-debtor-filter').value;
    const installmentFilter = document.getElementById('simulacao-installment-filter').value;
    const filterFn = (list, type) => {
        return list.filter(t => {
            const searchMatch = (!searchTerm || (t.establishment && t.establishment.toLowerCase().includes(searchTerm)) || (t.details && t.details.toLowerCase().includes(searchTerm)));
            let debtorMatch = true;
            if (selectedDebtor) {
                if (selectedDebtor === 'Outros') debtorMatch = !t.devedor;
                else debtorMatch = t.devedor === selectedDebtor;
            }
            let installmentMatch = true;
            if (type === 'cards') {
                if (installmentFilter === 'parceladas') installmentMatch = t.details;
                else if (installmentFilter === 'nao-parceladas') installmentMatch = !t.details;
            }
            return searchMatch && debtorMatch && installmentMatch && t.devedor !== 'Ignorar';
        });
    };
    return {
        cards: filterFn(simulacaoTransactionsData.cards || [], 'cards'), // Renomeado
        invoices: filterFn(simulacaoTransactionsData.invoices || [], 'invoices'), // Renomeado
        debits: filterFn(simulacaoTransactionsData.debits || [], 'debits') // Renomeado
    };
}

async function exportSimulacaoToExcel() { // Renomeado
    const filteredData = getFilteredSimulacaoData(); // Renomeado
    const allLists = [...filteredData.cards, ...filteredData.invoices, ...filteredData.debits];
    if (allLists.length === 0) { showToast('Nenhum dado para exportar.', 'error'); return; }
    let dataToExport = [];
    let totalCards = 0, totalInvoices = 0, totalDebits = 0;
    dataToExport.push({ 'Data': 'PREVISÃO DE CARTÕES' });
    filteredData.cards.forEach(t => {
        totalCards += parseFloat(t.amount);
        dataToExport.push({ 'Data': formatDate(t.transaction_date), 'Estabelecimento': t.establishment, 'Devedor': t.devedor || 'N/A', 'Parcela': t.details || 'N/A', 'Valor': parseFloat(t.amount) });
    });
    dataToExport.push({ 'Parcela': 'Total Cartões', 'Valor': totalCards });
    dataToExport.push({});
    dataToExport.push({ 'Data': 'FATURAS (BOLETOS) - SIMULAÇÃO' });
    filteredData.invoices.forEach(t => {
        totalInvoices += parseFloat(t.amount);
        dataToExport.push({ 'Data': formatDate(t.transaction_date), 'Estabelecimento': t.establishment, 'Devedor': t.devedor || 'N/A', 'Parcela': t.details || 'N/A', 'Valor': parseFloat(t.amount) });
    });
    dataToExport.push({ 'Parcela': 'Total Faturas', 'Valor': totalInvoices });
    dataToExport.push({});
    dataToExport.push({ 'Data': 'DÉBITO EM CONTA - SIMULAÇÃO' });
    filteredData.debits.forEach(t => {
        totalDebits += parseFloat(t.amount);
        dataToExport.push({ 'Data': formatDate(t.transaction_date), 'Estabelecimento': t.establishment, 'Devedor': t.devedor || 'N/A', 'Parcela': t.details || 'N/A', 'Valor': parseFloat(t.amount) });
    });
    dataToExport.push({ 'Parcela': 'Total Débitos', 'Valor': totalDebits });
    dataToExport.push({});
    dataToExport.push({ 'Parcela': 'TOTAL CONSOLIDADO', 'Valor': totalCards + totalInvoices + totalDebits });
    const worksheet = XLSX.utils.json_to_sheet(dataToExport, { skipHeader: true });
    XLSX.utils.sheet_add_aoa(worksheet, [['Data', 'Estabelecimento', 'Devedor', 'Parcela', 'Valor']], { origin: 'A1' });
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, 'Simulacao');
    worksheet['!cols'] = [ { wch: 20 }, { wch: 40 }, { wch: 15 }, { wch: 20 }, { wch: 15 } ];
    dataToExport.forEach((row, index) => {
        const cellRef = 'E' + (index + 2);
        if (worksheet[cellRef] && row['Valor'] !== undefined) {
            worksheet[cellRef].t = 'n'; worksheet[cellRef].z = 'R$ #,##0.00';
        }
    });
    XLSX.writeFile(workbook, `simulacao_consolidada_${currentYear}_${currentMonth}.xlsx`);
}

async function exportSimulacaoToPDF() { // Renomeado
    const { jsPDF } = window.jspdf;
    const filteredData = getFilteredSimulacaoData(); // Renomeado
    const allLists = [...filteredData.cards, ...filteredData.invoices, ...filteredData.debits];
    if (allLists.length === 0) { showToast('Nenhum dado para exportar.', 'error'); return; }
    const doc = new jsPDF();
    const head = [['Data', 'Estabelecimento', 'Devedor', 'Parcela', 'Valor']];
    const columnStyles = { 0: { cellWidth: 20 }, 1: { cellWidth: 75 }, 2: { cellWidth: 20 }, 3: { cellWidth: 20 }, 4: { cellWidth: 25, halign: 'right' } };
    const headStyles = { fillColor: [41, 128, 185] };
    const subheadStyles = { fillColor: [22, 163, 74], textColor: [255, 255, 255], fontStyle: 'bold' };
    const monthName = document.getElementById('simulacao-months-bar').querySelector('.active')?.textContent || '';
    const year = document.getElementById('simulacao-year-select').value;
    let startY = 28;
    doc.setFontSize(18);
    doc.text(`Simulação Consolidada`, 14, 20);
    doc.setFontSize(12);
    doc.text(`Mês de Vencimento: ${monthName} / ${year}`, 140, 20);
    doc.setFontSize(10);
    doc.text(`Israel: ${document.getElementById('simulacao-total-israel').textContent}`, 14, startY);
    doc.text(`Denise: ${document.getElementById('simulacao-total-denise').textContent}`, 60, startY);
    doc.text(`Família: ${document.getElementById('simulacao-total-familia').textContent}`, 100, startY);
    doc.text(`Total: ${document.getElementById('simulacao-total-geral').textContent}`, 140, startY);
    startY += 8;
    const renderGroup = (title, data) => {
        doc.autoTable({
            head: [[{ content: title, colSpan: 5, styles: { halign: 'left', ...subheadStyles} }]],
            startY: startY
        });
        if (data.length > 0) {
            const body = data.map(t => [ formatDate(t.transaction_date), t.establishment, t.devedor || 'N/A', t.details || 'N/A', formatCurrency(t.amount) ]);
            doc.autoTable({ head: head, body: body, startY: doc.lastAutoTable.finalY, headStyles: headStyles, styles: { fontSize: 8 }, columnStyles: columnStyles });
            startY = doc.lastAutoTable.finalY;
        } else {
            doc.autoTable({ body: [['Nenhum lançamento encontrado.']], startY: doc.lastAutoTable.finalY, styles: { fontSize: 8, fontStyle: 'italic'} });
            startY = doc.lastAutoTable.finalY;
        }
    };
    renderGroup('Previsão de Cartões', filteredData.cards);
    startY += 2;
    renderGroup('Faturas (Boletos) - Simulação', filteredData.invoices);
    startY += 2;
    renderGroup('Débito em Conta - Simulação', filteredData.debits);
    doc.autoTable({
        body: [
            ['Total Previsão Cartões', document.getElementById('simulacao-total-footer-cards').textContent],
            ['Total Faturas (Boletos)', document.getElementById('simulacao-total-footer-invoices').textContent],
            ['Total Débito em Conta', document.getElementById('simulacao-total-footer-debits').textContent],
            ['TOTAL CONSOLIDADO', document.getElementById('simulacao-total-footer-consolidado').textContent],
        ],
        startY: doc.lastAutoTable.finalY + 5,
        theme: 'grid',
        styles: { fontSize: 9, fontStyle: 'bold' },
        columnStyles: { 0: { halign: 'right' }, 1: { halign: 'right' } }
    });
    doc.save(`simulacao_consolidada_${currentYear}_${currentMonth}.pdf`);
}
        
async function exportSimulacaoToImage() { // Renomeado
    const elementToCapture = document.querySelector('[data-view-content="simulacao"] .max-w-7xl'); // Renomeado
    if (!elementToCapture) return;
    showToast('Gerando imagem... aguarde.', 'success');
    try {
        const canvas = await html2canvas(elementToCapture, { backgroundColor: '#111827', useCORS: true, scale: 2 });
        const link = document.createElement('a');
        link.download = `simulacao_fatura_${currentYear}_${currentMonth}.png`; // Renomeado
        link.href = canvas.toDataURL('image/png');
        link.click();
    } catch (err) { console.error('Erro ao gerar imagem:', err); showToast('Erro ao gerar imagem.', 'error'); }
}

// --- Listeners da Simulação ---
document.getElementById('simulacao-card-selector').addEventListener('change', fetchSimulacaoData);
document.getElementById('simulacao-debtor-filter').addEventListener('change', renderSimulacaoTransactions);
document.getElementById('simulacao-installment-filter').addEventListener('change', renderSimulacaoTransactions);
document.getElementById('simulacao-search-input').addEventListener('input', renderSimulacaoTransactions);
document.getElementById('simulacao-split-familia-checkbox').addEventListener('change', renderSimulacaoTransactions);

document.getElementById('simulacao-transactions-table-head').addEventListener('click', (e) => {
    const header = e.target.closest('.sortable-header');
    if (!header) return;
    const newSortColumn = header.dataset.sort;
    if (simulacaoSortColumn === newSortColumn) {
        simulacaoSortDirection = simulacaoSortDirection === 'asc' ? 'desc' : 'asc';
    } else {
        simulacaoSortColumn = newSortColumn;
        simulacaoSortDirection = 'asc';
    }
    sortSimulacaoTransactions();
    renderSimulacaoTransactions();
    updateSimulacaoSortIcons();
});


// ======================= FIM FUNÇÕES DE SIMULAÇÃO =======================

// ======================= NOVAS FUNÇÕES DE PREVISÃO (CLONE DE CARTÕES) =======================
        
        let previsaoTransactionsData = [];
        let previsaoSortColumn = 'transaction_date';
        let previsaoSortDirection = 'asc';

        function populatePrevisaoFilters() {
            const previsaoYearSelect = document.getElementById('previsao-year-select');
            const previsaoMonthsBar = document.getElementById('previsao-months-bar');
            
            const yearChanged = () => { 
                currentYear = parseInt(previsaoYearSelect.value); 
                fetchPrevisaoTransactions(); 
            };
            const monthChanged = (monthIndex) => {
                currentMonth = monthIndex;
                // Atualiza a barra de meses para o novo mês ativo
                populateMonthsBar(previsaoMonthsBar, currentMonth, monthChanged);
                fetchPrevisaoTransactions();
            };
            
            populateYearSelect(previsaoYearSelect, currentYear, yearChanged);
            populateMonthsBar(previsaoMonthsBar, currentMonth, monthChanged);

            // Popula o seletor de cartões da previsão
            // [MODIFICAÇÃO AQUI]
            // Passa 'true' para incluir a opção "Todos cartões" (value="0")
            populateCardSelector(document.getElementById('previsao-card-selector'), true);
        }



function renderPrevisaoTransactions() {
            const cardsBody = document.getElementById('previsao-cards-body');
            const invoicesBody = document.getElementById('previsao-invoices-body');
            const debitsBody = document.getElementById('previsao-debits-body');

            // Limpa os 3 corpos de tabela
            cardsBody.innerHTML = '';
            invoicesBody.innerHTML = '';
            debitsBody.innerHTML = '';

            // 1. Pega todos os filtros
            const card_id = document.getElementById('previsao-card-selector').value;
            const searchTerm = document.getElementById('previsao-search-input').value.toLowerCase();
            const selectedDebtor = document.getElementById('previsao-debtor-filter').value;
            const installmentFilter = document.getElementById('previsao-installment-filter').value;
            const splitCheckbox = document.getElementById('previsao-split-familia-checkbox').checked;

            // 2. Cria uma função de filtro *parcial* (SEM devedor)
            const preFilter = (t, type) => {
                const searchMatch = (!searchTerm || (t.establishment && t.establishment.toLowerCase().includes(searchTerm)) || (t.details && t.details.toLowerCase().includes(searchTerm)));
                let installmentMatch = true;
                if (type === 'cards') {
                    const isParcelada = t.details && t.details.includes('/');
                    if (installmentFilter === 'parceladas') installmentMatch = isParcelada;
                    else if (installmentFilter === 'nao-parceladas') installmentMatch = !isParcelada;
                }
                return searchMatch && installmentMatch;
            };

            // 3. Aplica o filtro parcial para os totais do cabeçalho
            const preFilteredCards = (card_id ? previsaoTransactionsData.cards : []).filter(t => preFilter(t, 'cards'));
            const preFilteredInvoices = (previsaoTransactionsData.invoices || []).filter(t => preFilter(t, 'invoices'));
            const preFilteredDebits = (previsaoTransactionsData.debits || []).filter(t => preFilter(t, 'debits'));

            const allPreFilteredData = [ ...preFilteredCards, ...preFilteredInvoices, ...preFilteredDebits ];

            // 4. Calcula Totais dos Cards de Resumo (Cabeçalho)
            let totalIsrael = 0, totalDenise = 0, totalFamilia = 0, totalOutros = 0;
            let financiamentoAmount = 0; // <-- Variável dedicada para o financiamento
            
            allPreFilteredData.forEach(t => {
                if (t.devedor === 'Ignorar') return;
                const amount = parseFloat(t.amount);
                
                // Soma para os cards individuais
                switch (t.devedor) {
                    case 'Israel': totalIsrael += amount; break;
                    case 'Denise': totalDenise += amount; break;
                    case 'Familia': totalFamilia += amount; break;
                    default: if (!t.devedor) { totalOutros += amount; } break;
                }
                
                // Captura o valor do financiamento (independente do devedor)
                if (t.establishment === 'Financiamento Habitacional') {
                    financiamentoAmount = amount;
                }
            });

            // 5. Aplica "Split Familia"
            if (splitCheckbox) {
                const halfFamilia = totalFamilia / 2;
                totalIsrael += halfFamilia;
                totalDenise += halfFamilia;
                totalFamilia = 0; // Card "Familia" é zerado
            }

            // 6. Calcula o "Total" (totalGeralHeader) com a lógica correta
            // Soma todos os devedores (que já podem incluir o financiamento via split)
            const sumOfAllDebtors = totalIsrael + totalDenise + totalFamilia + totalOutros;
            // O card "Total" é a soma de tudo, MENOS o financiamento
            const totalGeralHeader = sumOfAllDebtors - financiamentoAmount; 

            // 7. Atualiza os cards do cabeçalho
            document.getElementById('previsao-total-israel').textContent = formatCurrency(totalIsrael);
            document.getElementById('previsao-total-denise').textContent = formatCurrency(totalDenise);
            document.getElementById('previsao-total-familia').textContent = formatCurrency(totalFamilia);
            document.getElementById('previsao-total-geral').textContent = formatCurrency(totalGeralHeader); // <-- Usa o total corrigido

            // -------- 8. FUNÇÃO INTERNA DE RENDERIZAÇÃO DA LISTA --------
            const renderGroup = (list, targetBody) => {
                // Aplica o filtro final (devedor)
                let filteredList = list.filter(t => {
                    if (!selectedDebtor) return true; // Mostra todos
                    if (selectedDebtor === 'Outros') return !t.devedor;
                    return t.devedor === selectedDebtor;
                });

                let subtotal = 0;
                
                if (filteredList.length === 0) {
                    if (targetBody.id === 'previsao-cards-body' && !card_id) { 
                        targetBody.innerHTML = `<tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 italic">Selecione um cartão para ver as transações.</td></tr>`;
                    } else { 
                        targetBody.innerHTML = `<tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 italic">Nenhum lançamento encontrado.</td></tr>`;
                    }
                }

                filteredList.forEach(t => {
                    subtotal += parseFloat(t.amount);
                    const debtorText = t.devedor || 'N/A';
                    const debtorClass = t.devedor ? `debtor-${t.devedor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
                    const devedorTag = `<span class="debtor-tag ${debtorClass}">${debtorText}</span>`;

                    const newRow = document.createElement('tr');
                    newRow.className = 'hover:bg-gray-800 transition-colors duration-200 border-b border-gray-800 last:border-b-0';
                    newRow.innerHTML = `
                        <td data-label="Data" class="px-6 py-5 whitespace-nowrap text-gray-400"><span>${formatDate(t.transaction_date)}</span></td>
                        <td data-label="Estab." class="px-6 py-5"><span class="main-info font-medium text-white">${t.establishment}</span></td>
                        <td data-label="Devedor" class="px-6 py-5 whitespace-nowrap">${devedorTag}</td>
                        <td data-label="Parcela" class="px-6 py-5 whitespace-nowrap text-gray-400"><span>${t.details || 'N/A'}</span></td>
                        <td data-label="Valor" class="px-6 py-5 whitespace-nowrap text-right"><span class="main-info text-white font-semibold">${formatCurrency(t.amount)}</span></td>
                    `;
                    targetBody.appendChild(newRow);
                });

                return subtotal;
            };
            // -------- FIM DA FUNÇÃO INTERNA --------

            // 9. Renderiza as listas (usando os dados PRÉ-FILTRADOS)
            const subtotalCards = renderGroup(preFilteredCards, cardsBody);
            const subtotalInvoices = renderGroup(preFilteredInvoices, invoicesBody);
            const subtotalDebits = renderGroup(preFilteredDebits, debitsBody);
            
            // 10. Calcula Totais do Rodapé (tfoot)
            const totalConsolidado = subtotalCards + subtotalInvoices + subtotalDebits;

            document.getElementById('previsao-total-footer-cards').textContent = formatCurrency(subtotalCards);
            document.getElementById('previsao-total-footer-invoices').textContent = formatCurrency(subtotalInvoices);
            document.getElementById('previsao-total-footer-debits').textContent = formatCurrency(subtotalDebits);
            document.getElementById('previsao-total-footer-consolidado').textContent = formatCurrency(totalConsolidado);
        }

        // --- Funções de Ordenação da Previsão ---
        function sortPrevisaoTransactions() {
        // Função de comparação genérica
        const sortFn = (a, b) => {
            const col = previsaoSortColumn;
            const dir = previsaoSortDirection === 'asc' ? 1 : -1;

            const valA = a[col];
            const valB = b[col];
            let comparison = 0;

            if (col === 'amount') {
                comparison = parseFloat(valA) - parseFloat(valB);
            } else if (col === 'transaction_date') {
                comparison = new Date(valA) - new Date(valB);
            } else {
                comparison = (valA || '').localeCompare(valB || '', 'pt-BR', { sensitivity: 'base' });
            }
            return comparison * dir;
        };

        if (previsaoTransactionsData.cards) {
            previsaoTransactionsData.cards.sort(sortFn);
        }
        // Faturas e Débitos usam 'transaction_date' para data
        const dateSortFn = (a, b) => {
            const dir = previsaoSortDirection === 'asc' ? 1 : -1;
            return (new Date(a.transaction_date) - new Date(b.transaction_date)) * dir;
        };

        if (previsaoTransactionsData.invoices) {
            previsaoTransactionsData.invoices.sort(previsaoSortColumn === 'transaction_date' ? dateSortFn : sortFn);
        }
        if (previsaoTransactionsData.debits) {
            previsaoTransactionsData.debits.sort(previsaoSortColumn === 'transaction_date' ? dateSortFn : sortFn);
        }
    }

        function updatePrevisaoSortIcons() {
            document.querySelectorAll('#previsao-transactions-table-head .sortable-header').forEach(header => {
                const icon = header.querySelector('.sort-icon');
                if (!icon) return;
                if (header.dataset.sort === previsaoSortColumn) {
                    icon.className = `sort-icon fas ${previsaoSortDirection === 'asc' ? 'fa-sort-up text-white' : 'fa-sort-down text-white'}`;
                } else {
                    icon.className = 'sort-icon fa-solid fa-sort'; 
                }
            });
        }

        // --- Funções de Exportação da Previsão ---
        function getFilteredPrevisaoData() {
        // Reutiliza a lógica de filtragem da renderização
        const searchTerm = document.getElementById('previsao-search-input').value.toLowerCase();
        const selectedDebtor = document.getElementById('previsao-debtor-filter').value;
        const installmentFilter = document.getElementById('previsao-installment-filter').value;

        const filterFn = (list, type) => {
            return list.filter(t => {
                const searchMatch = (!searchTerm || (t.establishment && t.establishment.toLowerCase().includes(searchTerm)) || (t.details && t.details.toLowerCase().includes(searchTerm)));
                let debtorMatch = true;
                if (selectedDebtor) {
                    if (selectedDebtor === 'Outros') debtorMatch = !t.devedor;
                    else debtorMatch = t.devedor === selectedDebtor;
                }
                let installmentMatch = true;
                if (type === 'cards') {
                    if (installmentFilter === 'parceladas') installmentMatch = t.details;
                    else if (installmentFilter === 'nao-parceladas') installmentMatch = !t.details;
                }
                return searchMatch && debtorMatch && installmentMatch && t.devedor !== 'Ignorar';
            });
        };

        return {
            cards: filterFn(previsaoTransactionsData.cards || [], 'cards'),
            invoices: filterFn(previsaoTransactionsData.invoices || [], 'invoices'),
            debits: filterFn(previsaoTransactionsData.debits || [], 'debits')
        };
    }

        async function exportPrevisaoToExcel() {
        const filteredData = getFilteredPrevisaoData();
        const allLists = [...filteredData.cards, ...filteredData.invoices, ...filteredData.debits];
        if (allLists.length === 0) { showToast('Nenhum dado para exportar.', 'error'); return; }

        let dataToExport = [];
        let totalCards = 0, totalInvoices = 0, totalDebits = 0;

        // Grupo Cartões
        dataToExport.push({ 'Data': 'PREVISÃO DE CARTÕES' });
        filteredData.cards.forEach(t => {
            totalCards += parseFloat(t.amount);
            dataToExport.push({
                'Data': formatDate(t.transaction_date),
                'Estabelecimento': t.establishment,
                'Devedor': t.devedor || 'N/A',
                'Parcela': t.details || 'N/A',
                'Valor': parseFloat(t.amount)
            });
        });
        dataToExport.push({ 'Parcela': 'Total Cartões', 'Valor': totalCards });
        dataToExport.push({}); // Linha em branco

        // Grupo Faturas
        dataToExport.push({ 'Data': 'FATURAS (BOLETOS)' });
        filteredData.invoices.forEach(t => {
            totalInvoices += parseFloat(t.amount);
            dataToExport.push({
                'Data': formatDate(t.transaction_date),
                'Estabelecimento': t.establishment,
                'Devedor': t.devedor || 'N/A',
                'Parcela': t.details || 'N/A',
                'Valor': parseFloat(t.amount)
            });
        });
        dataToExport.push({ 'Parcela': 'Total Faturas', 'Valor': totalInvoices });
        dataToExport.push({}); // Linha em branco

        // Grupo Débitos
        dataToExport.push({ 'Data': 'DÉBITO EM CONTA' });
        filteredData.debits.forEach(t => {
            totalDebits += parseFloat(t.amount);
            dataToExport.push({
                'Data': formatDate(t.transaction_date),
                'Estabelecimento': t.establishment,
                'Devedor': t.devedor || 'N/A',
                'Parcela': t.details || 'N/A',
                'Valor': parseFloat(t.amount)
            });
        });
        dataToExport.push({ 'Parcela': 'Total Débitos', 'Valor': totalDebits });
        dataToExport.push({}); // Linha em branco

        // Total Consolidado
        dataToExport.push({ 'Parcela': 'TOTAL CONSOLIDADO', 'Valor': totalCards + totalInvoices + totalDebits });

        const worksheet = XLSX.utils.json_to_sheet(dataToExport, { skipHeader: true }); // Pula o header padrão
        XLSX.utils.sheet_add_aoa(worksheet, [['Data', 'Estabelecimento', 'Devedor', 'Parcela', 'Valor']], { origin: 'A1' }); // Adiciona nosso header

        const workbook = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(workbook, worksheet, 'Previsao');
        worksheet['!cols'] = [ { wch: 20 }, { wch: 40 }, { wch: 15 }, { wch: 20 }, { wch: 15 } ];

        // Formata a coluna de Valor
        dataToExport.forEach((row, index) => {
            const cellRef = 'E' + (index + 2); // +2 por causa do header
            if (worksheet[cellRef] && row['Valor'] !== undefined) {
                worksheet[cellRef].t = 'n'; worksheet[cellRef].z = 'R$ #,##0.00';
            }
        });

        XLSX.writeFile(workbook, `previsao_consolidada_${currentYear}_${currentMonth}.xlsx`);
    }

        async function exportPrevisaoToPDF() {
        const { jsPDF } = window.jspdf;
        const filteredData = getFilteredPrevisaoData();
        const allLists = [...filteredData.cards, ...filteredData.invoices, ...filteredData.debits];
        if (allLists.length === 0) { showToast('Nenhum dado para exportar.', 'error'); return; }

        const doc = new jsPDF();
        const head = [['Data', 'Estabelecimento', 'Devedor', 'Parcela', 'Valor']];
        const columnStyles = { 0: { cellWidth: 20 }, 1: { cellWidth: 75 }, 2: { cellWidth: 20 }, 3: { cellWidth: 20 }, 4: { cellWidth: 25, halign: 'right' } };
        const headStyles = { fillColor: [41, 128, 185] };
        const subheadStyles = { fillColor: [22, 163, 74], textColor: [255, 255, 255], fontStyle: 'bold' };

        const monthName = document.getElementById('previsao-months-bar').querySelector('.active')?.textContent || '';
        const year = document.getElementById('previsao-year-select').value;
        let startY = 28;

        doc.setFontSize(18);
        doc.text(`Previsão Consolidada`, 14, 20);
        doc.setFontSize(12);
        doc.text(`Mês de Vencimento: ${monthName} / ${year}`, 140, 20);

        // Resumo de Cabeçalho
        doc.setFontSize(10);
        doc.text(`Israel: ${document.getElementById('previsao-total-israel').textContent}`, 14, startY);
        doc.text(`Denise: ${document.getElementById('previsao-total-denise').textContent}`, 60, startY);
        doc.text(`Família: ${document.getElementById('previsao-total-familia').textContent}`, 100, startY);
        doc.text(`Total: ${document.getElementById('previsao-total-geral').textContent}`, 140, startY);
        startY += 8;

        const renderGroup = (title, data) => {
            doc.autoTable({
                head: [[{ content: title, colSpan: 5, styles: { halign: 'left', ...subheadStyles} }]],
                startY: startY
            });
            if (data.length > 0) {
                const body = data.map(t => [
                    formatDate(t.transaction_date), t.establishment, t.devedor || 'N/A', t.details || 'N/A', formatCurrency(t.amount)
                ]);
                doc.autoTable({ head: head, body: body, startY: doc.lastAutoTable.finalY, headStyles: headStyles, styles: { fontSize: 8 }, columnStyles: columnStyles });
                startY = doc.lastAutoTable.finalY;
            } else {
                doc.autoTable({ body: [['Nenhum lançamento encontrado.']], startY: doc.lastAutoTable.finalY, styles: { fontSize: 8, fontStyle: 'italic'} });
                startY = doc.lastAutoTable.finalY;
            }
        };

        // Renderiza os grupos
        renderGroup('Previsão de Cartões', filteredData.cards);
        startY += 2; // Espaço
        renderGroup('Faturas (Boletos)', filteredData.invoices);
        startY += 2; // Espaço
        renderGroup('Débito em Conta', filteredData.debits);

        // Adiciona Totais
        doc.autoTable({
            body: [
                ['Total Previsão Cartões', document.getElementById('previsao-total-footer-cards').textContent],
                ['Total Faturas (Boletos)', document.getElementById('previsao-total-footer-invoices').textContent],
                ['Total Débito em Conta', document.getElementById('previsao-total-footer-debits').textContent],
                ['TOTAL CONSOLIDADO', document.getElementById('previsao-total-footer-consolidado').textContent],
            ],
            startY: doc.lastAutoTable.finalY + 5,
            theme: 'grid',
            styles: { fontSize: 9, fontStyle: 'bold' },
            columnStyles: { 0: { halign: 'right' }, 1: { halign: 'right' } }
        });

        doc.save(`previsao_consolidada_${currentYear}_${currentMonth}.pdf`);
    }
        
        async function exportPrevisaoToImage() {
            const elementToCapture = document.querySelector('[data-view-content="previsao"] .max-w-7xl');
            if (!elementToCapture) return;
            showToast('Gerando imagem... aguarde.', 'success');
            try {
                const canvas = await html2canvas(elementToCapture, { backgroundColor: '#111827', useCORS: true, scale: 2 });
                const link = document.createElement('a');
                link.download = `previsao_fatura_${currentYear}_${currentMonth}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            } catch (err) { console.error('Erro ao gerar imagem:', err); showToast('Erro ao gerar imagem.', 'error'); }
        }





 // ======================= LÓGICA DE CATEGORIAS (VERSÃO DEFINITIVA) =======================
        const catSelect = document.getElementById('category-filter');
        if (catSelect) catSelect.addEventListener('change', renderCardTransactions);
        
        const categoryModal = document.getElementById('category-modal');
        const categoryOptionsContainer = document.getElementById('category-options-container');

        async function fetchCategories() {
            try {
                const response = await fetch('includes/api.php?action=get_categories');
                const result = await response.json();
                if (result.success) {
                    categoriesData = result.categories;
                    populateCategoryFilter();
                }
            } catch (e) { console.error("Erro categorias:", e); }
        }

        function populateCategoryFilter() {
            const filterElement = document.getElementById('category-filter');
            if (!filterElement) return;
            const currentVal = filterElement.value;
            
            // Adicionado a opção "Sem Categoria" com o valor "none"
            filterElement.innerHTML = `
                <option value="">Todas Categorias</option>
                <option value="none">Sem Categoria</option>
            `;
            
            if (categoriesData && categoriesData.length > 0) {
                categoriesData.forEach(cat => {
                    const opt = document.createElement('option');
                    opt.value = cat.id;
                    opt.textContent = cat.name;
                    filterElement.appendChild(opt);
                });
            }
            filterElement.value = currentVal;
        }

        let isCategoryDeleteMode = false;
        let currentCatEditingId = null;

        window.toggleCategoryDeleteMode = function() {
            isCategoryDeleteMode = !isCategoryDeleteMode;
            const btn = document.getElementById('toggle-delete-mode');
            if (btn) {
                btn.classList.toggle('ring-4', isCategoryDeleteMode);
                btn.classList.toggle('ring-white', isCategoryDeleteMode);
            }
            openCategoryModal();
        };

window.openCategoryModal = function(editingId = undefined, editingType = undefined) {
    // 1. Salva o contexto (se é NEW, se é account ou card)
    if (editingId !== undefined) window.currentCatEditingId = editingId;
    if (editingType !== undefined) window.currentCatEditingType = editingType;

    // 2. Busca a div correta baseada no seu HTML atual
    const container = document.getElementById('category-list');
    if (!container) return;

    container.innerHTML = '';

    // 3. Renderiza a opção "Sem Categoria"
    if (!isCategoryDeleteMode) {
        const clearBtn = document.createElement('button');
        clearBtn.className = 'w-full flex items-center gap-2 bg-gray-900 hover:bg-gray-700 p-2.5 rounded-lg border border-gray-700 border-dashed transition-all text-left';
        clearBtn.innerHTML = '<span class="text-gray-400 text-xs font-medium ml-5 truncate">Sem Categoria</span>';
        clearBtn.onclick = () => updateTransactionCategory(null);
        container.appendChild(clearBtn);
    }

    // 4. Renderiza as categorias dinamicamente
    categoriesData.forEach(cat => {
        const btn = document.createElement('button');
        btn.className = `w-full flex items-center gap-2 bg-gray-900 hover:bg-gray-700 p-2.5 rounded-lg border border-gray-700 transition-all text-left relative ${isCategoryDeleteMode ? 'ring-2 ring-red-500 hover:scale-95' : 'hover:scale-105'}`;
        
        btn.innerHTML = `
            <span class="w-3 h-3 rounded-full shrink-0" style="background-color: ${cat.color}"></span>
            <span class="text-gray-200 text-xs font-medium truncate">${cat.name}</span>
            ${isCategoryDeleteMode ? `<div class="absolute -top-2 -right-2 w-5 h-5 bg-red-600 text-white rounded-full flex items-center justify-center shadow-lg"><i class="fa-solid fa-xmark text-[10px]"></i></div>` : ''}
        `;

        // Atrela a exclusão ou a atualização da categoria que você criou
        if (isCategoryDeleteMode) {
            btn.onclick = () => deleteCategory(cat.id);
        } else {
            btn.onclick = () => updateTransactionCategory(cat.id);
        }
        container.appendChild(btn);
    });

    // 5. Abre o Modal
    const modal = document.getElementById('category-modal');
    if (modal) modal.classList.remove('hidden');
};

        window.promptAddCategory = function() {
            document.getElementById('new-category-name').value = '';
            document.getElementById('new-category-color').value = '#4F46E5';
            document.getElementById('new-category-color-text').value = '#4F46E5';
            document.getElementById('add-category-modal').classList.remove('hidden');
        };

        window.closeAddCategoryModal = function() {
            document.getElementById('add-category-modal').classList.add('hidden');
        };

        window.saveNewCategory = async function() {
            const name = document.getElementById('new-category-name').value.trim();
            const color = document.getElementById('new-category-color').value;

            if (!name) {
                showToast("Por favor, digite um nome para a categoria.", "error");
                return;
            }

            const formData = new FormData();
            formData.append('action', 'add_category');
            formData.append('name', name);
            formData.append('color', color);

            const res = await fetch('includes/api.php', { method: 'POST', body: formData }).then(r => r.json());
            if (res.success) {
                showToast(res.message);
                await fetchCategories(); 
                window.closeAddCategoryModal();
                openCategoryModal(); 
            } else {
                showToast(res.message, 'error');
            }
        };

        const colorPicker = document.getElementById('new-category-color');
        const colorText = document.getElementById('new-category-color-text');
        
        if (colorPicker && colorText) {
            colorPicker.addEventListener('input', (e) => { colorText.value = e.target.value.toUpperCase(); });
            colorText.addEventListener('input', (e) => { 
                let val = e.target.value;
                if(val.match(/^#[0-9A-Fa-f]{6}$/i)) colorPicker.value = val;
            });
        }

        document.querySelectorAll('.quick-color').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const col = e.target.dataset.color;
                if (colorPicker && colorText) {
                    colorPicker.value = col;
                    colorText.value = col;
                }
            });
        });

        async function deleteCategory(id) {
            if (!confirm("Tem certeza que deseja excluir esta categoria?")) return;
            const formData = new FormData();
            formData.append('action', 'delete_category');
            formData.append('id', id);

            const res = await fetch('includes/api.php', { method: 'POST', body: formData }).then(r => r.json());
            if (res.success) {
                showToast(res.message);
                await fetchCategories();
                openCategoryModal();
            } else { alert(res.message); }
        }

window.updateTransactionCategory = async function(categoryId) {
    // -- LÓGICA A: Para um NOVO lançamento --
    if (window.currentCatEditingId === 'NEW') {
        const catData = window.categoriesData || categoriesData || [];
        const cat = catData.find(c => c.id == categoryId);
        
        if (!cat) return; // Segurança extra

        // 1. SE FOR NA CONTA CORRENTE
        if (window.currentCatEditingType === 'account' || window.currentCatEditingType === 'account_transactions') {
            window.tempAddAccountCategoryId = categoryId;
            
            const btn = document.getElementById('add-account-cat-btn');
            if (btn) { btn.textContent = cat.name; btn.style.color = cat.color; }
            
            // Atualiza a célula caso esteja usando o formato da IA
            const cell = document.getElementById('new-account-category-cell');
            if (cell) {
                cell.innerHTML = `
                    <div onclick="openCategoryModal('NEW', 'account')" class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium bg-gray-800 border border-gray-600 truncate max-w-[120px]" style="color: ${cat.color};">
                        <span class="w-2 h-2 rounded-full" style="background-color: ${cat.color};"></span>${cat.name}
                    </div>
                    <input type="hidden" id="new-account-category-id" value="${cat.id}">
                `;
            }
        } 
        // 2. SE FOR NAS DESPESAS
        else if (window.currentCatEditingType === 'expense') {
            window.tempAddTransactionCategoryId = categoryId; 
            const btn = document.getElementById('add-expense-cat-btn');
            if (btn) { btn.innerHTML = `<span style="color: ${cat.color}; font-weight: bold;">${cat.name}</span><i class="fa-solid fa-chevron-down"></i>`; }
        } 
        // 3. SE FOR NOS CARTÕES (Onde estava dando o problema)
        else {
            window.tempAddTransactionCategoryId = categoryId;
            
            const btn = document.getElementById('add-trans-cat-btn');
            if (btn) { btn.textContent = cat.name; btn.style.color = cat.color; }
            
            // Atualiza a célula inteligente da IA com a sua escolha manual
            const cell = document.getElementById('new-card-category-cell');
            if (cell) {
                cell.innerHTML = `
                    <div onclick="openCategoryModal('NEW', 'card')" class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium bg-gray-800 border border-gray-600 truncate max-w-[120px]" style="color: ${cat.color};">
                        <span class="w-2 h-2 rounded-full" style="background-color: ${cat.color};"></span>${cat.name}
                    </div>
                    <input type="hidden" id="new-card-category-id" value="${cat.id}">
                `;
            }
        }
        
        if (typeof categoryModal !== 'undefined' && categoryModal) categoryModal.classList.add('hidden');
        return;
    }

    // -- LÓGICA B: Para ATUALIZAR um lançamento JÁ EXISTENTE --
    if (!window.currentCatEditingId) return; 

    let action = '';
    let isAccount = false;
    let isExpense = false;

    // Define de qual tela veio o clique
    if (window.currentCatEditingType === 'account' || window.currentCatEditingType === 'account_transactions') {
        action = 'inline_update_account';
        isAccount = true;
    } else if (window.currentCatEditingType === 'expense') {
        action = 'update_expense_field';
        isExpense = true;
    } else {
        action = 'update_card_transaction_field';
    }

    const fd = new FormData();
    fd.append('action', action);
    fd.append('id', window.currentCatEditingId);
    fd.append('field', 'category_id');
    fd.append('value', categoryId !== null ? categoryId : ''); 

    try {
        const res = await apiCall(action, { method: 'POST', body: fd });
        if (res && res.success) {
            showToast('Categoria atualizada!');
            
            // Recarrega a tela correta
            if (isAccount) {
                if (typeof fetchAccountTransactions === 'function') fetchAccountTransactions();
            } else if (isExpense) {
                if (typeof fetchExpenses === 'function') fetchExpenses();
            } else {
                if (typeof fetchCardTransactions === 'function') fetchCardTransactions();
            }
        } else {
            showToast(res.message || 'Erro ao atualizar categoria.', 'error');
        }
    } catch(e) {
        showToast('Erro de comunicação com o servidor.', 'error');
    }
    
    if (typeof categoryModal !== 'undefined' && categoryModal) categoryModal.classList.add('hidden');
};

        const transTableBody = document.getElementById('transactions-table-body');
if (transTableBody) {
    transTableBody.addEventListener('click', function(e) {
        const cell = e.target.closest('.editable-field-category');
        if (cell) {
            // Usa sua função passando o ID e o tipo 'card'
            isCategoryDeleteMode = false; 
            const btn = document.getElementById('toggle-delete-mode');
            if (btn) btn.classList.remove('ring-4', 'ring-white');
            
            openCategoryModal(cell.dataset.id, 'card');
        }
    });
}

        const closeCatBtn = document.getElementById('close-category-modal');
        if (closeCatBtn) {
            closeCatBtn.onclick = () => {
                if (categoryModal) categoryModal.classList.add('hidden');
                isCategoryDeleteMode = false;
                const btn = document.getElementById('toggle-delete-mode');
                if (btn) btn.classList.remove('ring-4', 'ring-white');
            };
        }

        // --- Listeners da Previsão ---
        const pCardSel = document.getElementById('previsao-card-selector');
        if(pCardSel) pCardSel.addEventListener('change', fetchPrevisaoTransactions);
        const pDebtFil = document.getElementById('previsao-debtor-filter');
        if(pDebtFil) pDebtFil.addEventListener('change', renderPrevisaoTransactions);
        const pInstFil = document.getElementById('previsao-installment-filter');
        if(pInstFil) pInstFil.addEventListener('change', renderPrevisaoTransactions);
        const pSearch = document.getElementById('previsao-search-input');
        if(pSearch) pSearch.addEventListener('input', renderPrevisaoTransactions);
        const pSplit = document.getElementById('previsao-split-familia-checkbox');
        if(pSplit) pSplit.addEventListener('change', renderPrevisaoTransactions);

        const pTableHead = document.getElementById('previsao-transactions-table-head');
        if(pTableHead) {
            pTableHead.addEventListener('click', (e) => {
                const header = e.target.closest('.sortable-header');
                if (!header) return;
                const newSortColumn = header.dataset.sort;
                if (previsaoSortColumn === newSortColumn) {
                    previsaoSortDirection = previsaoSortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    previsaoSortColumn = newSortColumn;
                    previsaoSortDirection = 'asc';
                }
                sortPrevisaoTransactions();
                renderPrevisaoTransactions();
                updatePrevisaoSortIcons();
            });
        }
        
        const pExpExcel = document.getElementById('previsao-export-excel-btn');
        if(pExpExcel) pExpExcel.addEventListener('click', exportPrevisaoToExcel);
        const pExpPdf = document.getElementById('previsao-export-pdf-btn');
        if(pExpPdf) pExpPdf.addEventListener('click', exportPrevisaoToPDF);
        const pExpImg = document.getElementById('previsao-export-image-btn');
        if(pExpImg) pExpImg.addEventListener('click', exportPrevisaoToImage);





let categoryChartInstance = null; // Variável global para não duplicar o gráfico

        function renderCategoryChart(categoriesData) {
    const ctx = document.getElementById('categoryPieChart');
    if (!ctx || !categoriesData || categoriesData.length === 0) {
        if (categoryChartInstance) categoryChartInstance.destroy();
        return; 
    }

    const labels = categoriesData.map(c => c.name);
    const data = categoriesData.map(c => parseFloat(c.total));
    const colors = categoriesData.map(c => c.color);
    const totalGeral = data.reduce((a, b) => a + b, 0);

    if (categoryChartInstance) categoryChartInstance.destroy();

    const chartPal = window.FinanceiroTheme ? window.FinanceiroTheme.getChartPalette() : {
        text: '#E5E7EB', muted: '#9CA3AF', border: '#111827', tooltipBg: '#1F2937', tooltipText: '#F9FAFB', tooltipBorder: '#374151'
    };

    // Configuração avançada do Gráfico Premium
    categoryChartInstance = new Chart(ctx, {
        type: 'doughnut', // Estilo Rosquinha (permite texto no centro)
        data: {
            labels: labels,
            datasets: [{
                data: data,
                backgroundColor: colors,
                borderColor: chartPal.border, // Cor de fundo do card adaptável ao tema
                borderWidth: 2,
                hoverOffset: 15, // Destaque maior ao passar o mouse
                hoverBorderWidth: 0,
            }]
        },
        // ATIVAÇÃO DO PLUGIN DE RÓTULOS NAS FATIAS E NO CENTRO
        plugins: [ChartDataLabels, {
            // PLUGIN CUSTOMIZADO PARA TEXTO NO CENTRO
            id: 'centerText',
            afterDraw: function(chart) {
                if (chart.config.options.plugins.centerText.display) {
                    var ctx = chart.ctx;
                    var pal = window.FinanceiroTheme ? window.FinanceiroTheme.getChartPalette() : { text: '#FFFFFF', muted: '#9CA3AF' };
                    ctx.save();
                    
                    // Texto "Total Gastos"
                    var fontSize = 15;
                    var fontStyle = 'normal';
                    var fontFamily = "'Inter', sans-serif";
                    ctx.font = Chart.helpers.fontString(fontSize, fontStyle, fontFamily);
                    ctx.fillStyle = pal.muted;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    var centerX = (chart.chartArea.left + chart.chartArea.right) / 2;
                    var centerY = (chart.chartArea.top + chart.chartArea.bottom) / 2;
                    ctx.fillText('Total Gastos', centerX, centerY - 15);

                    // O valor Total (R$)
                    var fontSizeValue = 22;
                    var fontStyleValue = 'bold';
                    ctx.font = Chart.helpers.fontString(fontSizeValue, fontStyleValue, fontFamily);
                    ctx.fillStyle = pal.text;
                    ctx.fillText(formatCurrency(totalGeral), centerX, centerY + 15);
                    ctx.restore();
                }
            }
        }],
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '70%', // Espaço vazio no centro (maior para caber o texto)
            
            // CONFIGURAÇÕES VISUAIS GERAIS
            plugins: {
                // 1. Configuração da Legenda (Responsiva: Direita no PC, Baixo no Mobile)
                legend: { 
                    position: window.innerWidth < 768 ? 'bottom' : 'right', 
                    align: window.innerWidth < 768 ? 'start' : 'center', // Melhora o alinhamento no mobile
                    labels: { 
                        color: chartPal.text,
                        font: { size: 13, family: "'Inter', sans-serif" },
                        padding: 20,
                        usePointStyle: true, // Bolinha ao invés de quadrado
                        pointStyle: 'circle'
                    } 
                },
                
                // 2. Configuração dos Rótulos NAS FATIAS (Plugin datalabels)
                datalabels: {
                    color: '#FFFFFF', // Cor branca para o texto
                    backgroundColor: 'rgba(0, 0, 0, 0.4)', // Fundo semi-transparente para dar contraste
                    borderRadius: 4,
                    font: { weight: 'bold', size: 12 },
                    padding: 6,
                    formatter: (value, ctx) => {
                        // Mostra a Categoria e o %
                        let percentage = (value * 100 / totalGeral).toFixed(1) + "%";
                        return ctx.chart.data.labels[ctx.dataIndex] + '\n' + percentage;
                    },
                    // Só mostra nas fatias maiores que 5% para não poluir
                    display: (ctx) => {
                        var dataset = ctx.chart.data.datasets[0];
                        var percent = dataset.data[ctx.dataIndex] * 100 / totalGeral;
                        return percent > 5; 
                    },
                    align: 'center',
                    anchor: 'center',
                },
                
                // 3. Tooltip (Pop-up ao passar o mouse)
                tooltip: {
                    backgroundColor: '#1F2937', // gray-800
                    titleColor: '#F9FAFB', // gray-50
                    bodyColor: '#D1D5DB', // gray-300
                    borderColor: '#374151', // gray-700
                    borderWidth: 1,
                    padding: 12,
                    displayColors: true,
                    callbacks: {
                        label: function(context) {
                            let value = context.parsed;
                            let percentage = (value * 100 / totalGeral).toFixed(1) + "%";
                            return ' ' + context.label + ': ' + formatCurrency(value) + ' (' + percentage + ')';
                        }
                    }
                },

                // Ativa o texto no centro (custom plugin)
                centerText: { display: true }
            },
            
            // Animação suave
            animation: { animateScale: true, animateRotate: true }
        }
    });
}


// ======================= SISTEMA DE METAS E ORÇAMENTOS =======================
        let currentBudgets = [];

        async function renderBudgetsPanel(chartData) {
            try {
                const budgRes = await fetch('includes/api.php?action=get_budgets').then(r => r.json());
                currentBudgets = budgRes.budgets || [];
                const budgetsList = document.getElementById('budgets-list');
                budgetsList.innerHTML = '';
                
                const activeBudgets = currentBudgets.filter(b => b.amount > 0);
                
                if (activeBudgets.length === 0) {
                    budgetsList.innerHTML = '<div class="flex flex-col items-center justify-center h-full text-gray-500 mt-8"><i class="fa-solid fa-bullseye text-4xl mb-3 opacity-50"></i><p>Nenhuma meta definida para este mês.</p></div>';
                } else {
                    activeBudgets.forEach(budget => {
                        const catInfo = categoriesData.find(c => c.id == budget.category_id);
                        if (!catInfo) return;
                        
                        const spentData = chartData.find(c => c.name === catInfo.name);
                        const spent = spentData ? parseFloat(spentData.total) : 0;
                        const limit = parseFloat(budget.amount);
                        const percent = Math.min((spent / limit) * 100, 100);
                        
                        // Lógica do Semáforo
                        let colorClass = 'bg-green-500';
                        let iconClass = 'fa-circle-check text-green-500';
                        if (percent >= 100) { colorClass = 'bg-red-600'; iconClass = 'fa-circle-exclamation text-red-500'; }
                        else if (percent >= 90) { colorClass = 'bg-red-500'; iconClass = 'fa-triangle-exclamation text-red-500'; }
                        else if (percent >= 75) { colorClass = 'bg-yellow-500'; iconClass = 'fa-circle-exclamation text-yellow-500'; }
                        
                        budgetsList.innerHTML += `
                            <div>
                                <div class="flex justify-between text-sm mb-1 items-end">
                                    <span class="text-white font-bold flex items-center gap-2"><i class="fa-solid ${iconClass}"></i> ${catInfo.name}</span>
                                    <span class="text-gray-400 text-xs">${formatCurrency(spent)} / <span class="text-gray-300">${formatCurrency(limit)}</span></span>
                                </div>
                                <div class="w-full bg-gray-700 rounded-full h-2.5 shadow-inner">
                                    <div class="${colorClass} h-2.5 rounded-full transition-all duration-1000" style="width: ${percent}%"></div>
                                </div>
                                <p class="text-[10px] text-right mt-1 ${percent >= 100 ? 'text-red-400 font-bold' : 'text-gray-500'} uppercase tracking-wider">
                                    ${percent >= 100 ? 'Limite Excedido!' : (100 - percent).toFixed(1) + '% disponível'}
                                </p>
                            </div>
                        `;
                    });
                }
            } catch (e) { console.error("Erro ao carregar metas", e); }
        }

 



// 1. Expõe a função de ABRIR o modal para o botão "Definir Metas"
        window.openBudgetModal = async function() {
            // Garante que temos as categorias atualizadas
            await fetchCategories();
            const container = document.getElementById('budget-inputs-container');
            container.innerHTML = '';
            
            categoriesData.forEach(cat => {
                const existing = currentBudgets.find(b => b.category_id == cat.id);
                const val = existing && existing.amount > 0 ? existing.amount : '';
                
                container.innerHTML += `
                    <div class="flex justify-between items-center gap-4 bg-gray-900 p-2 rounded-lg">
                        <label class="text-gray-300 w-1/2 truncate font-semibold" style="color: ${cat.color}">${cat.name}</label>
                        <input type="number" step="0.01" data-cat-id="${cat.id}" value="${val}" placeholder="0,00" class="budget-input w-1/2 bg-gray-700 border border-gray-600 rounded px-3 py-1.5 text-white text-right focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                `;
            });
            document.getElementById('budget-modal').classList.remove('hidden');
        };

        // 2. Expõe a função de FECHAR o modal para o botão "Cancelar"
        window.closeBudgetModal = function() { 
            document.getElementById('budget-modal').classList.add('hidden'); 
        };

        // 3. Expõe a função de SALVAR para o botão "Salvar Metas"
        window.saveAllBudgets = async function() {
            const inputs = document.querySelectorAll('.budget-input');
            const promises = [];
            
            for (let input of inputs) {
                const catId = input.dataset.catId;
                const val = input.value === '' ? 0 : parseFloat(input.value);
                
                const fd = new FormData();
                fd.append('action', 'save_budget');
                fd.append('category_id', catId);
                fd.append('amount', val);
                promises.push(fetch('includes/api.php', { method: 'POST', body: fd }));
            }
            
            await Promise.all(promises);
            showToast('Metas atualizadas com sucesso!');
            closeBudgetModal();
            fetchAnalyticsData(); // Recarrega a tela para atualizar as barras de progresso
        };



// ======================= CALENDÁRIO FINANCEIRO =======================
        async function renderFinancialCalendar() {
    const year = currentYear;
    const month = currentMonth;

    const grid = document.getElementById('calendar-grid');
    const list = document.getElementById('calendar-list');
    if (!grid && !list) return;

    const loadingHtml = '<div class="col-span-7 text-center text-gray-500 py-8"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><br>Montando calendário...</div>';
    if (grid) grid.innerHTML = loadingHtml;
    if (list) list.innerHTML = '<div class="text-center text-gray-500 py-8"><i class="fa-solid fa-spinner fa-spin text-2xl"></i></div>';

    try {
        const response = await fetch(`includes/api.php?action=get_calendar_events&year=${year}&month=${month}`);
        const rawText = await response.text();

        let res;
        try {
            res = JSON.parse(rawText);
        } catch (e) {
            console.error("🚨 ERRO DO PHP ENCONTRADO:", rawText);
            const errHtml = '<div class="col-span-7 text-center text-red-500 py-8"><i class="fa-solid fa-triangle-exclamation text-2xl mb-2"></i><br>Erro no banco de dados. Olhe o console (F12).</div>';
            if (grid) grid.innerHTML = errHtml;
            if (list) list.innerHTML = errHtml;
            return;
        }

        if (!res.success) return;

        const events = res.events;
        const firstDay = new Date(year, month - 1, 1).getDay();
        const daysInMonth = new Date(year, month, 0).getDate();
        const todayStr = new Date().toISOString().split('T')[0];

        const dayNames = ['Domingo','Segunda','Terça','Quarta','Quinta','Sexta','Sábado'];

        // ── GRID (desktop) ──────────────────────────────────────────
        if (grid) {
            grid.innerHTML = '';

            for (let i = 0; i < firstDay; i++) {
                grid.innerHTML += `<div class="bg-gray-900/50 rounded-lg border border-gray-800 min-h-[100px] min-w-0 overflow-hidden"></div>`;
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                const dayEvents = events.filter(e => e.date === dateStr);

                let eventsHtml = '';
                dayEvents.forEach(e => {
                    const isPaid = (e.status === 'pago');
                    const colorClass = isPaid ? 'bg-green-900/40 text-green-400 border-green-700/50' : 'bg-red-900/40 text-red-400 border-red-700/50';
                    const icon = isPaid ? 'fa-circle-check' : 'fa-circle-exclamation';
                    eventsHtml += `
                        <div class="text-[11px] border ${colorClass} rounded px-1.5 py-1 flex items-center gap-1 min-w-0 overflow-hidden cursor-default hover:opacity-80 transition-opacity" title="${e.type}: ${e.title}\nValor: ${formatCurrency(e.amount)}">
                            <i class="fa-solid ${icon} flex-shrink-0"></i>
                            <span class="truncate font-medium min-w-0">${e.title}</span>
                        </div>`;
                });

                const isToday = (dateStr === todayStr);
                const dayClass = isToday ? 'bg-indigo-900/20 border-indigo-500/50' : 'bg-gray-700/30 border-gray-600/50 hover:bg-gray-700/50';
                const numberClass = isToday ? 'bg-indigo-600 text-white rounded-full w-6 h-6 flex items-center justify-center font-bold shadow-lg shadow-indigo-500/50' : 'text-gray-400 font-bold';

                grid.innerHTML += `
                    <div class="rounded-lg p-2 border min-h-[100px] min-w-0 overflow-hidden flex flex-col transition-colors ${dayClass}">
                        <div class="flex justify-end mb-1"><span class="${numberClass} text-sm">${day}</span></div>
                        <div class="flex-1 overflow-y-auto overflow-x-hidden custom-scrollbar space-y-1">
                            ${eventsHtml}
                        </div>
                    </div>`;
            }
        }

        // ── LISTA (mobile) ───────────────────────────────────────────
        if (list) {
            list.innerHTML = '';

            // Monta índice de dias com eventos
            const daysWithEvents = [];
            for (let day = 1; day <= daysInMonth; day++) {
                const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                const dayEvents = events.filter(e => e.date === dateStr);
                if (dayEvents.length > 0) {
                    daysWithEvents.push({ day, dateStr, dayEvents });
                }
            }

            if (daysWithEvents.length === 0) {
                list.innerHTML = '<p class="text-center text-gray-500 py-8">Nenhum vencimento neste mês.</p>';
                return;
            }

            daysWithEvents.forEach(({ day, dateStr, dayEvents }) => {
                const isToday = (dateStr === todayStr);
                const weekDay = new Date(dateStr + 'T12:00:00').getDay();
                const weekDayName = dayNames[weekDay];

                const dayBadgeClass = isToday
                    ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/50'
                    : 'bg-gray-700 text-gray-200';
                const cardBorderClass = isToday ? 'border-indigo-500/50' : 'border-gray-700';

                let eventsHtml = '';
                dayEvents.forEach(e => {
                    const isPaid = (e.status === 'pago');
                    const colorClass = isPaid
                        ? 'bg-green-900/40 text-green-300 border-green-700/50'
                        : 'bg-red-900/40 text-red-300 border-red-700/50';
                    const icon = isPaid ? 'fa-circle-check' : 'fa-circle-exclamation';
                    eventsHtml += `
                        <div class="flex items-center justify-between gap-2 border ${colorClass} rounded-lg px-3 py-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <i class="fa-solid ${icon} flex-shrink-0 text-sm"></i>
                                <div class="min-w-0 overflow-hidden">
                                    <p class="text-sm font-semibold break-words">${e.title}</p>
                                    <p class="text-xs text-gray-400 capitalize">${e.type}</p>
                                </div>
                            </div>
                            <span class="text-sm font-bold flex-shrink-0">${formatCurrency(e.amount)}</span>
                        </div>`;
                });

                list.innerHTML += `
                    <div class="rounded-xl border ${cardBorderClass} bg-gray-700/30 overflow-hidden">
                        <div class="flex items-center gap-3 px-4 py-2 border-b ${cardBorderClass} bg-gray-800/50">
                            <span class="text-lg font-bold w-9 h-9 flex items-center justify-center rounded-full flex-shrink-0 ${dayBadgeClass}">${day}</span>
                            <span class="text-sm font-medium text-gray-400">${weekDayName}</span>
                            <span class="ml-auto text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-700 text-gray-300">${dayEvents.length} item${dayEvents.length > 1 ? 's' : ''}</span>
                        </div>
                        <div class="p-3 space-y-2">${eventsHtml}</div>
                    </div>`;
            });
        }

    } catch(e) { console.error("Erro ao carregar calendário:", e); }
}
        
 // ======================= COMPARATIVO INTERANUAL =======================
        let yearlyComparisonChartInstance = null;

        async function renderYearlyComparisonChart() {
            const year = currentYear; // Usa a variável global do ano selecionado
            
            try {
                const res = await fetch(`includes/api.php?action=get_yearly_comparison&year=${year}`).then(r => r.json());
                if (!res.success) return;
                
                const ctx = document.getElementById('yearlyComparisonChart');
                if (!ctx) return;

                if (yearlyComparisonChartInstance) yearlyComparisonChartInstance.destroy();

                const yPal = window.FinanceiroTheme ? window.FinanceiroTheme.getChartPalette() : {
                    text: '#E5E7EB', muted: '#9CA3AF', grid: '#374151', tooltipBg: '#1F2937', tooltipText: '#F9FAFB', tooltipBorder: '#374151'
                };

                yearlyComparisonChartInstance = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: res.data.labels,
                        datasets: [
                            {
                                label: `Gastos em ${res.current_year}`,
                                data: res.data.current_year_data,
                                borderColor: '#6366F1', // Indigo brilhante
                                backgroundColor: 'rgba(99, 102, 241, 0.1)',
                                borderWidth: 3,
                                pointBackgroundColor: '#6366F1',
                                pointBorderColor: '#fff',
                                pointHoverBackgroundColor: '#fff',
                                pointHoverBorderColor: '#6366F1',
                                pointRadius: 4,
                                fill: true, // Preenche a parte de baixo da linha
                                tension: 0.4 // Linha curva suave
                            },
                            {
                                label: `Gastos em ${res.prev_year}`,
                                data: res.data.prev_year_data,
                                borderColor: '#9CA3AF', // Cinza neutro
                                borderDash: [5, 5], // Linha tracejada (efeito "fantasma" do passado)
                                backgroundColor: 'transparent',
                                borderWidth: 2,
                                pointBackgroundColor: '#9CA3AF',
                                pointRadius: 3,
                                fill: false,
                                tension: 0.4
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index', // Ao passar o mouse, mostra os dois anos ao mesmo tempo
                            intersect: false,
                        },
                        plugins: {
                            legend: {
                                labels: { color: yPal.text, font: { family: "'Inter', sans-serif" } }
                            },
                            tooltip: {
                                backgroundColor: yPal.tooltipBg,
                                titleColor: yPal.tooltipText,
                                bodyColor: yPal.tooltipText,
                                borderColor: yPal.tooltipBorder,
                                borderWidth: 1,
                                padding: 10,
                                callbacks: {
                                    label: function(context) {
                                        return ' ' + context.dataset.label + ': ' + formatCurrency(context.raw);
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { color: yPal.grid, drawBorder: false },
                                ticks: { color: yPal.muted }
                            },
                            y: {
                                grid: { color: yPal.grid, drawBorder: false },
                                ticks: { 
                                    color: yPal.muted,
                                    callback: function(value) {
                                        // Abrevia o valor (Ex: R$ 5k ao invés de R$ 5.000,00)
                                        return 'R$ ' + (value / 1000).toFixed(1) + 'k'; 
                                    }
                                },
                                beginAtZero: true
                            }
                        }
                    }
                });
            } catch (e) {
                console.error("Erro ao carregar comparativo interanual:", e);
            }
        }       
        
        
// ======================= CENTRAL DE ANEXOS =======================
        let allAttachmentsData = [];
        let currentAttachmentViewMode = 'grid'; // Define o padrão como grade

        async function fetchAttachments() {
            const container = document.getElementById('attachments-grid');
            if (!container) return;
            
            container.innerHTML = '<div class="col-span-full text-center text-gray-500 py-10"><i class="fa-solid fa-spinner fa-spin text-3xl mb-3"></i><br>Buscando documentos em todas as pastas...</div>';

            try {
                const res = await fetch('includes/api.php?action=get_all_attachments').then(r => r.json());
                if (res.success) {
                    allAttachmentsData = res.attachments;
                    applyAttachmentFilters(); // Aplica os filtros logo no início
                }
            } catch (e) {
                console.error("Erro ao carregar anexos:", e);
                container.innerHTML = '<div class="col-span-full text-center text-red-500 py-10"><i class="fa-solid fa-triangle-exclamation text-3xl mb-3"></i><br>Erro ao carregar documentos.</div>';
            }
        }

        // Nova função central que cruza todos os filtros
        function applyAttachmentFilters() {
            const searchTerm = (document.getElementById('attachments-search')?.value || '').toLowerCase();
            const typeTerm = document.getElementById('attachments-type-filter')?.value || '';
            const dateTerm = document.getElementById('attachments-date-filter')?.value || ''; // Formato: YYYY-MM

            const filtered = allAttachmentsData.filter(item => {
                // 1. Filtro de Texto
                const matchesSearch = (item.title && item.title.toLowerCase().includes(searchTerm)) || 
                                      (item.source && item.source.toLowerCase().includes(searchTerm));
                
                // 2. Filtro de Tipo (Fatura, Boleto, etc)
                const matchesType = typeTerm === '' || item.source === typeTerm;

                // 3. Filtro de Mês/Ano
                let matchesDate = true;
                if (dateTerm && item.date) {
                    // O item.date é YYYY-MM-DD, o dateTerm é YYYY-MM. Basta verificar se começa igual.
                    matchesDate = item.date.startsWith(dateTerm);
                } else if (dateTerm && !item.date) {
                    matchesDate = false; // Se buscou por data e o arquivo não tem data, esconde
                }

                return matchesSearch && matchesType && matchesDate;
            });

            renderAttachments(filtered);
        }

        function renderAttachments(data) {
            const container = document.getElementById('attachments-grid');
            container.innerHTML = '';

            // Atualiza KPIs da Central de Anexos
            let cntBills = 0, cntReceipts = 0, sumAtt = 0;
            data.forEach(item => {
                const src = String(item.source || '').toLowerCase();
                if (src.includes('fatura') || src.includes('boleto')) cntBills++;
                else cntReceipts++;
                sumAtt += parseFloat(item.amount || 0);
            });
            const setAtt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setAtt('att-kpi-total', String(data.length));
            setAtt('att-kpi-bills', String(cntBills));
            setAtt('att-kpi-receipts', String(cntReceipts));
            setAtt('att-kpi-amount', formatCurrency(sumAtt));

            // Se não encontrou nada
            if (data.length === 0) {
                container.className = 'grid grid-cols-1'; 
                container.innerHTML = '<div class="col-span-full text-center text-gray-500 py-10"><i class="fa-solid fa-folder-open text-5xl mb-4 opacity-30"></i><br>Nenhum documento encontrado com os filtros atuais.</div>';
                return;
            }

            // ================== MODO GRADE (ÍCONES) ==================
            if (currentAttachmentViewMode === 'grid') {
                container.className = 'grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6';
                
                data.forEach(item => {
                    const isPdf = item.file_path.toLowerCase().endsWith('.pdf');
                    const icon = isPdf ? 'fa-file-pdf text-red-400' : 'fa-image text-blue-400';
                    const dateParts = item.date ? item.date.split('-') : null;
                    const formattedDate = dateParts ? `${dateParts[2]}/${dateParts[1]}/${dateParts[0]}` : 'Sem data';
                    
                    container.innerHTML += `
                        <div class="bg-gray-800 rounded-xl p-5 border border-gray-700 shadow-lg hover:border-indigo-500 hover:-translate-y-1 transition-all duration-300 flex flex-col group">
                            <div class="flex items-start justify-between mb-4">
                                <i class="fa-solid ${icon} text-3xl group-hover:scale-110 transition-transform"></i>
                                <span class="text-[10px] font-bold uppercase tracking-wider bg-gray-700 text-gray-300 px-2 py-1 rounded-md border border-gray-600">${item.source}</span>
                            </div>
                            <h4 class="text-white font-bold text-lg truncate mb-2" title="${item.title}">${item.title}</h4>
                            <div class="text-sm text-gray-400 mb-5 space-y-1">
                                <p><i class="fa-regular fa-calendar w-5 text-center"></i> ${formattedDate}</p>
                                <p><i class="fa-solid fa-money-bill-wave w-5 text-center"></i> <span class="text-gray-300 font-medium">${formatCurrency(item.amount)}</span></p>
                            </div>
                            
                            <div class="mt-auto pt-4 border-t border-gray-700 flex gap-2">
                                <a href="uploads/${item.file_path}" target="_blank" class="flex-1 bg-indigo-600/20 hover:bg-indigo-600 text-indigo-300 hover:text-white border border-indigo-500/30 hover:border-indigo-500 px-3 py-2 rounded-lg text-sm font-bold transition-colors text-center flex items-center justify-center gap-1.5" title="Abrir em nova aba">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir
                                </a>
                                <a href="uploads/${item.file_path}" download class="flex-1 bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 hover:border-emerald-500 px-3 py-2 rounded-lg text-sm font-bold transition-colors text-center flex items-center justify-center gap-1.5" title="Baixar arquivo">
                                    <i class="fa-solid fa-download"></i> Baixar
                                </a>
                            </div>
                        </div>
                    `;
                });
            } 
            // ================== MODO LISTA (DETALHES) - AJUSTADO PARA MOBILE ==================
            else {
                // A div externa ganha overflow apenas no desktop; no mobile a tabela se transforma em cards
                container.className = 'bg-gray-800 rounded-xl border border-gray-700 shadow-lg md:overflow-x-auto w-full';
                
                let tableHTML = `
                    <table class="w-full text-left text-sm responsive-table md:whitespace-nowrap">
                        <thead class="bg-gray-900 text-gray-400 border-b border-gray-700">
                            <tr>
                                <th class="px-6 py-4 font-semibold">TIPO</th>
                                <th class="px-6 py-4 font-semibold">NOME</th>
                                <th class="px-6 py-4 font-semibold text-right">VALOR</th>
                                <th class="px-6 py-4 font-semibold text-center">AÇÕES</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700">
                `;

                data.forEach(item => {
                    const isPdf = item.file_path.toLowerCase().endsWith('.pdf');
                    const icon = isPdf ? 'fa-file-pdf text-red-400' : 'fa-image text-blue-400';
                    
                    tableHTML += `
                        <tr class="hover:bg-gray-750 transition-colors">
                            <td data-label="TIPO" class="px-6 py-4">
                                <span class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-gray-700 text-gray-300 border border-gray-600">
                                    <i class="fa-solid ${icon}"></i> ${item.source}
                                </span>
                            </td>
                            <td data-label="NOME" class="px-6 py-4 text-white font-medium text-base">${item.title}</td>
                            <td data-label="VALOR" class="px-6 py-4 text-gray-300 font-medium md:text-right">${formatCurrency(item.amount)}</td>
                            <td data-label="AÇÕES" class="px-6 py-4 text-center actions-cell">
                                <div class="flex items-center justify-center md:justify-center gap-2">
                                    <a href="uploads/${item.file_path}" target="_blank" class="flex-1 md:flex-none text-indigo-400 hover:text-white bg-indigo-900/30 hover:bg-indigo-600 border border-indigo-500/30 px-3 py-1.5 rounded-lg transition-colors inline-flex items-center justify-center gap-2 font-bold text-xs">
                                        <i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir
                                    </a>
                                    <a href="uploads/${item.file_path}" download class="flex-1 md:flex-none text-emerald-400 hover:text-white bg-emerald-900/30 hover:bg-emerald-600 border border-emerald-500/30 px-3 py-1.5 rounded-lg transition-colors inline-flex items-center justify-center gap-2 font-bold text-xs">
                                        <i class="fa-solid fa-download"></i> Baixar
                                    </a>
                                </div>
                            </td>
                        </tr>
                    `;
                });
                tableHTML += `</tbody></table>`;
                container.innerHTML = tableHTML;
            }
        }

        // Aciona a filtragem sempre que você digitar ou alterar as opções
        document.getElementById('attachments-search')?.addEventListener('input', applyAttachmentFilters);
        document.getElementById('attachments-type-filter')?.addEventListener('change', applyAttachmentFilters);
        document.getElementById('attachments-date-filter')?.addEventListener('change', applyAttachmentFilters);

        // Controla a troca de abas (Grade vs Lista)
        document.getElementById('view-mode-grid')?.addEventListener('click', function() {
            currentAttachmentViewMode = 'grid';
            this.classList.replace('text-gray-400', 'text-white');
            this.classList.replace('hover:bg-gray-700', 'bg-gray-600');
            this.classList.add('shadow');
            
            const listBtn = document.getElementById('view-mode-list');
            listBtn.classList.replace('text-white', 'text-gray-400');
            listBtn.classList.replace('bg-gray-600', 'hover:bg-gray-700');
            listBtn.classList.remove('shadow');
            
            applyAttachmentFilters();
        });

        document.getElementById('view-mode-list')?.addEventListener('click', function() {
            currentAttachmentViewMode = 'list';
            this.classList.replace('text-gray-400', 'text-white');
            this.classList.replace('hover:bg-gray-700', 'bg-gray-600');
            this.classList.add('shadow');
            
            const gridBtn = document.getElementById('view-mode-grid');
            gridBtn.classList.replace('text-white', 'text-gray-400');
            gridBtn.classList.replace('bg-gray-600', 'hover:bg-gray-700');
            gridBtn.classList.remove('shadow');
            
            applyAttachmentFilters();
        });
        

// ================= LÓGICA DE LIXEIRA DA CONTA CORRENTE (NOVA E INDEPENDENTE) =================
        const accountTrashModal = document.getElementById('account-trash-modal');
        const closeAccountTrashModal = document.getElementById('close-account-trash-modal');
        const accountTrashTableBody = document.getElementById('account-trash-table-body');

        // Botão "Apagados" na tela principal da Conta
        window.toggleAccountTrashView = function() {
            accountTrashModal.classList.remove('hidden');
            fetchAccountTrashedTransactions();
        };

        // Fechar Modal
        if (closeAccountTrashModal) {
            closeAccountTrashModal.addEventListener('click', () => {
                accountTrashModal.classList.add('hidden');
            });
        }


function fetchAccountTrashedTransactions() {
            // Atualizado para colspan="7"
            accountTrashTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-gray-500">Carregando...</td></tr>';
            const year = document.getElementById('account-year-select').value;
            const month = currentMonth; 

            fetch(`includes/api.php?action=get_trashed_account_transactions&year=${year}&month=${month}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        renderAccountTrashedTransactions(data.transactions);
                    } else {
                        // Atualizado para colspan="7"
                        accountTrashTableBody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-red-500">${data.message}</td></tr>`;
                    }
                });
        }

        function renderAccountTrashedTransactions(transactions) {
            accountTrashTableBody.innerHTML = '';
            if (transactions.length === 0) {
                // Atualizado para colspan="7"
                accountTrashTableBody.innerHTML = '<tr><td colspan="7" class="text-center py-8 text-gray-500">Nenhuma transação apagada neste mês.</td></tr>';
                return;
            }

            transactions.forEach(t => {
                // 1. Monta a pílula visual da Categoria
                let catHtml = `<span class="text-xs text-gray-500 italic">Sem Categoria</span>`;
                if (t.category_id) {
                    catHtml = `<span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs border border-gray-700 bg-gray-900">
                        <span class="w-2 h-2 rounded-full" style="background-color: ${t.category_color || '#999'}"></span>
                        <span class="text-gray-300">${t.category_name || 'Desconhecida'}</span>
                    </span>`;
                }

                // 2. Define a cor do Status
                let statusColor = 'text-gray-400';
                if (t.status === 'pago') statusColor = 'text-green-500';
                if (t.status === 'pendente') statusColor = 'text-yellow-500';
                if (t.status === 'vencido') statusColor = 'text-red-500';

                // 3. Monta a linha com as 7 colunas
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-gray-800 text-gray-300 border-b border-gray-800/50';
                tr.innerHTML = `
                    <td class="px-4 py-3">${formatDate(t.transaction_date)}</td>
                    <td class="px-4 py-3">${catHtml}</td> <td class="px-4 py-3">${t.establishment} <br><span class="text-xs text-gray-500">${t.description || ''}</span></td>
                    <td class="px-4 py-3">${t.devedor || '-'}</td>
                    <td class="px-4 py-3 text-right font-medium">${formatCurrency(t.amount)}</td>
                    <td class="px-4 py-3 text-center capitalize font-medium ${statusColor}">${t.status || 'pendente'}</td> <td class="px-4 py-3 text-center whitespace-nowrap">
                        <button class="account-restore-btn text-green-400 hover:text-green-300 mr-3" data-id="${t.id}" title="Restaurar">
                            <i class="fa-solid fa-arrow-rotate-left"></i>
                        </button>
                        <button class="account-hard-delete-btn text-red-500 hover:text-red-400" data-id="${t.id}" title="Excluir Definitivamente">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </td>
                `;
                accountTrashTableBody.appendChild(tr);
            });

            // O código dos EventListeners que você já tinha continua aqui embaixo...
            document.querySelectorAll('.account-restore-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const formData = new FormData();
                    formData.append('action', 'restore_account_transaction');
                    formData.append('id', id);
                    fetch('includes/api.php', { method: 'POST', body: formData })
                        .then(r => r.json()).then(data => {
                            showToast(data.message, data.success ? 'success' : 'error');
                            if(data.success) { 
                                fetchAccountTrashedTransactions(); 
                                fetchAccountTransactions(); 
                            }
                        });
                });
            });

            document.querySelectorAll('.account-hard-delete-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if(!confirm('Tem certeza? Esta ação NÃO pode ser desfeita.')) return;
                    const id = this.dataset.id;
                    const formData = new FormData();
                    formData.append('action', 'hard_delete_account_transaction'); 
                    formData.append('id', id);
                    fetch('includes/api.php', { method: 'POST', body: formData })
                        .then(r => r.json()).then(data => {
                            showToast(data.message, data.success ? 'success' : 'error');
                            if(data.success) fetchAccountTrashedTransactions();
                        });
                });
            });
        }
  

        // 2. Expõe a função de restaurar
        window.restoreAccountTransaction = async function(id) {
            if (!confirm('Deseja restaurar esta transação para a conta corrente?')) return;
            const fd = new FormData();
            fd.append('action', 'restore_account_transaction');
            fd.append('id', id);
            const data = await apiCall('restore_account_transaction', { method: 'POST', body: fd });
            if (data && data.success) {
                showToast(data.message);
                if (typeof fetchDashboardData === 'function') fetchDashboardData();
                if (typeof fetchAccountTransactions === 'function') fetchAccountTransactions();
            }
        };

        // 3. Expõe a função de apagar definitivamente
        window.hardDeleteAccountTransaction = async function(id) {
            if (!confirm('ATENÇÃO: Isso excluirá a transação PERMANENTEMENTE. Tem certeza?')) return;
            const fd = new FormData();
            fd.append('action', 'hard_delete_account_transaction');
            fd.append('id', id);
            const data = await apiCall('hard_delete_account_transaction', { method: 'POST', body: fd });
            if (data && data.success) {
                showToast(data.message);
                if (typeof fetchDashboardData === 'function') fetchDashboardData();
                if (typeof fetchAccountTransactions === 'function') fetchAccountTransactions();
            }
        };
        
        // 3. TRUQUE NINJA: Clona os inputs de filtro para destruir os eventListeners antigos escondidos no seu código!
        setTimeout(() => {
            const searchInput = document.getElementById('account-search-input');
            if (searchInput) {
                const newSearch = searchInput.cloneNode(true);
                searchInput.parentNode.replaceChild(newSearch, searchInput);
                newSearch.addEventListener('input', window.renderAccountTransactions);
            }

            const debtorSelect = document.getElementById('account-debtor-filter');
            if (debtorSelect) {
                const newDebtor = debtorSelect.cloneNode(true);
                debtorSelect.parentNode.replaceChild(newDebtor, debtorSelect);
                newDebtor.addEventListener('change', window.renderAccountTransactions);
            }
        }, 1000); // Roda 1 segundo após a página carregar para garantir a limpeza

let isDeleteMode = false;

        // Abre o modal de criação
        window.promptAddCategory = function() {
            document.getElementById('add-category-modal').classList.remove('hidden');
            document.getElementById('new-category-name').focus();
        };

        // Fecha o modal de criação
        window.closeAddCategoryModal = function() {
            document.getElementById('add-category-modal').classList.add('hidden');
        };

        // Define a cor rapidamente
        window.setQuickColor = function(color) {
            document.getElementById('new-category-color').value = color;
            document.getElementById('new-category-color-text').value = color.toUpperCase();
        };

        // Alterna o modo de exclusão (mostra/esconde o X vermelho)
        window.toggleCategoryDeleteMode = function() {
            isDeleteMode = !isDeleteMode;
            const btn = document.getElementById('toggle-delete-mode');
            btn.classList.toggle('ring-4');
            btn.classList.toggle('ring-red-500/50');
            loadCategories(); // Recarrega para mostrar ou esconder os botões de apagar
        };

        // Atualização da loadCategories para suportar o modo de exclusão
        async function loadCategories() {
            const list = document.getElementById('category-list');
            if (!list) return;

            const res = await fetch('includes/api.php?action=get_categories').then(r => r.json());
            list.innerHTML = '';

            if (res.success) {
                res.categories.forEach(cat => {
                    // Se estiver no modo de exclusão, mostra o botão X, se não, mostra apenas a categoria
                    list.innerHTML += `
                        <div class="relative group">
                            <button onclick="applyCategoryToTransaction(${cat.id})" class="w-full flex items-center gap-2 bg-gray-900 hover:bg-gray-700 p-2.5 rounded-lg border border-gray-700 transition-all text-left">
                                <span class="w-3 h-3 rounded-full shrink-0" style="background-color: ${cat.color}"></span>
                                <span class="text-gray-200 text-xs font-medium truncate">${cat.name}</span>
                            </button>
                            ${isDeleteMode ? `
                                <button onclick="deleteCategory(${cat.id})" class="absolute -top-1 -right-1 w-5 h-5 bg-red-600 text-white rounded-full flex items-center justify-center shadow-lg hover:bg-red-700 transition-colors">
                                    <i class="fa-solid fa-xmark text-[10px]"></i>
                                </button>
                            ` : ''}
                        </div>
                    `;
                });
            }
        }
        
        

// Adicione este bloco dentro do seu window.onload ou no final do arquivo
document.getElementById('toggle-split-expense')?.addEventListener('click', function() {
    const icon = this.querySelector('i');
    isExpenseSplitEnabled = !isExpenseSplitEnabled;
    if (isExpenseSplitEnabled) {
        icon.classList.replace('text-blue-500', 'text-green-500');
        this.classList.add('text-green-400');
    } else {
        icon.classList.replace('text-green-500', 'text-blue-500');
        this.classList.remove('text-green-400');
    }
    fetchExpenses(); // Recarrega os dados com a divisão ativa
});


// =========================================================================
        // BLOCO EXCLUSIVO DA TELA DE SIMULAÇÃO (RESTAURADO PARA O DESIGN ORIGINAL)
        // =========================================================================
// 1. Variáveis globais de controle (fora da função)
window.simulacaoTransactionsData = { cards: [], invoices: [], debits: [] };
let simulacaoSortColumn = 'transaction_date';
let simulacaoSortDirection = 'asc';

// 2. A Função de busca ajustada
window.fetchSimulacaoTransactions = async function() {
    const cardSelector = document.getElementById('simulacao-card-selector');
    const yearSelect = document.getElementById('simulacao-year-select');
    
    const card_id = cardSelector ? cardSelector.value : "0";
    const year = yearSelect ? yearSelect.value : window.currentYear;
    const month = window.currentMonth;

    const loadingHtml = '<tr><td colspan="6" class="px-6 py-4 text-center text-sm text-indigo-400"><i class="fa-solid fa-circle-notch fa-spin text-2xl"></i></td></tr>';
    ['cards', 'invoices', 'debits'].forEach(id => {
        const el = document.getElementById(`simulacao-${id}-body`);
        if (el) el.innerHTML = loadingHtml;
    });

    try {
        const result = await apiCall('get_simulation_data', { 
            params: {
                card_id: card_id, 
                year: year, 
                month: month 
            }
        });

        // =========================================================================
        // A PONTE MÁGICA DE DADOS (Resolve a falha do PHP no mês atual)
        // =========================================================================
        let finalCards = result.cards || [];
        
        try {
            // Busca a base de dados real do menu "Cartões" onde o card_id nunca falha
            const realCardsResult = await apiCall('get_card_transactions', {
                params: { card_id: "0", year: year, month: month }
            });

            if (realCardsResult && realCardsResult.success && realCardsResult.transactions) {
                let mapById = {};
                let mapBySignature = {};
                
                realCardsResult.transactions.forEach(rt => {
                    mapById[rt.id] = rt.card_id; // Mapa por ID
                    // Cria uma assinatura única (Data + Estabelecimento + Valor) caso o ID não bata
                    let sig = `${rt.transaction_date}_${rt.establishment}_${parseFloat(rt.amount).toFixed(2)}`;
                    mapBySignature[sig] = rt.card_id;
                });

                // Cruza os dados: Injeta o card_id roubado na nossa Simulação que veio "cega"
                finalCards = finalCards.map(simCard => {
                    if (!simCard.card_id && !simCard.id_cartao && !simCard.cartao_id) {
                        if (mapById[simCard.id]) {
                            simCard.card_id = mapById[simCard.id];
                        } else {
                            let sig = `${simCard.transaction_date}_${simCard.establishment}_${parseFloat(simCard.amount).toFixed(2)}`;
                            if (mapBySignature[sig]) {
                                simCard.card_id = mapBySignature[sig];
                            }
                        }
                    }
                    return simCard;
                });
            }
        } catch(e) {
            console.log("Aviso: Falha ao cruzar dados da Ponte de Cartões.", e);
        }
        // =========================================================================

        if (result && result.success) {
            window.simulacaoTransactionsData = { 
                cards: finalCards, 
                invoices: result.invoices || [], 
                debits: result.debits || [] 
            };
        } else {
            window.simulacaoTransactionsData = { cards: [], invoices: [], debits: [] };
        }

        if (typeof window.sortSimulacaoTransactions === 'function') window.sortSimulacaoTransactions();
        if (typeof window.renderSimulacaoTransactions === 'function') window.renderSimulacaoTransactions();
        if (typeof window.updateSimulacaoSortIcons === 'function') window.updateSimulacaoSortIcons();

    } catch (error) {
        console.error("Erro na busca da simulação:", error);
        window.simulacaoTransactionsData = { cards: [], invoices: [], debits: [] };
        if (typeof window.renderSimulacaoTransactions === 'function') window.renderSimulacaoTransactions();
    }
};

// GARANTE QUE AO MUDAR O FILTRO, A TELA ATUALIZA NA HORA:
document.getElementById('simulacao-card-selector')?.addEventListener('change', window.fetchSimulacaoTransactions);

window.renderSimulacaoTransactions = function() {
    const cardsBody = document.getElementById('simulacao-cards-body');
    const invoicesBody = document.getElementById('simulacao-invoices-body');
    const debitsBody = document.getElementById('simulacao-debits-body');

    if (!cardsBody || !invoicesBody || !debitsBody) return;

    cardsBody.innerHTML = '';
    invoicesBody.innerHTML = '';
    debitsBody.innerHTML = '';

    const card_id = document.getElementById('simulacao-card-selector')?.value;
    const searchTerm = (document.getElementById('simulacao-search-input')?.value || '').toLowerCase();
    const selectedDebtor = document.getElementById('simulacao-debtor-filter')?.value || '';
    const installmentFilter = document.getElementById('simulacao-installment-filter')?.value || 'todas';
    const splitCheckbox = document.getElementById('simulacao-split-familia-checkbox')?.checked || false;

    const preFilter = (t, type) => {
        const searchMatch = (!searchTerm || (t.establishment && t.establishment.toLowerCase().includes(searchTerm)));
        let installmentMatch = true;
        if (type === 'cards') {
            const isParcelada = t.details && t.details.includes('/');
            if (installmentFilter === 'parceladas') installmentMatch = isParcelada;
            else if (installmentFilter === 'nao-parceladas') installmentMatch = !isParcelada;
        }
        return searchMatch && installmentMatch;
    };

    const preFilteredCards = (simulacaoTransactionsData.cards || []).filter(t => preFilter(t, 'cards'));
    const preFilteredInvoices = (simulacaoTransactionsData.invoices || []).filter(t => preFilter(t, 'invoices'));
    const preFilteredDebits = (simulacaoTransactionsData.debits || []).filter(t => preFilter(t, 'debits'));

    let totalIsrael = 0, totalDenise = 0, totalFamilia = 0, totalOutros = 0;
    
    [...preFilteredCards, ...preFilteredInvoices, ...preFilteredDebits].forEach(t => {
        if (t.devedor === 'Ignorar') return;
        const amount = parseFloat(t.amount || 0);
        switch (t.devedor) {
            case 'Israel': totalIsrael += amount; break;
            case 'Denise': totalDenise += amount; break;
            case 'Familia': totalFamilia += amount; break;
            default: if (!t.devedor) { totalOutros += amount; } break;
        }
    });

    if (splitCheckbox) {
        const halfFamilia = totalFamilia / 2;
        totalIsrael += halfFamilia;
        totalDenise += halfFamilia;
        totalFamilia = 0;
    }

    if(document.getElementById('simulacao-total-israel')) document.getElementById('simulacao-total-israel').textContent = formatCurrency(totalIsrael);
    if(document.getElementById('simulacao-total-denise')) document.getElementById('simulacao-total-denise').textContent = formatCurrency(totalDenise);
    if(document.getElementById('simulacao-total-familia')) document.getElementById('simulacao-total-familia').textContent = formatCurrency(totalFamilia);
    if(document.getElementById('simulacao-total-geral')) document.getElementById('simulacao-total-geral').textContent = formatCurrency(totalIsrael + totalDenise + totalFamilia + totalOutros);

    const renderGroup = (list, targetBody, type) => {
        let filteredList = list.filter(t => !selectedDebtor || (selectedDebtor === 'Outros' ? !t.devedor : t.devedor === selectedDebtor));
        
        if (filteredList.length === 0) {
            const msg = (type === 'cards' && !card_id) ? "Selecione um cartão." : "Nenhum lançamento.";
            targetBody.innerHTML = `<tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 italic">${msg}</td></tr>`;
            return 0;
        }
        
        let subtotal = 0;
        let htmlContent = '';
        
        // MÁGICA: Capturamos o nome do cartão caso esteja selecionado
        const selector = document.getElementById('simulacao-card-selector');
        const nomeFiltroTela = (selector && selector.selectedIndex > 0) ? selector.options[selector.selectedIndex].text : 'Vários Cartões';

        filteredList.forEach(t => {
            subtotal += parseFloat(t.amount || 0);
            const debtorClass = t.devedor ? `debtor-${t.devedor.toLowerCase().replace(' ', '-')}` : 'editable-placeholder';
            
            // --- CARIMBO DO NOME DO CARTÃO PARA O EXCEL (BLINDAGEM TOTAL) ---
            let nomeDoCartao = '-';
            if (type === 'cards') {
                let idCartaoPHP = t.card_id || t.id_cartao || t.cartao_id;
                let cInfo = null;

                // 1. Tenta achar na memória (suportando window.cardsData ou só cardsData)
                if (idCartaoPHP) {
                    if (typeof window.cardsData !== 'undefined') cInfo = window.cardsData.find(c => c.id == idCartaoPHP);
                    if (!cInfo && typeof cardsData !== 'undefined') cInfo = cardsData.find(c => c.id == idCartaoPHP);
                }

                if (cInfo) {
                    nomeDoCartao = `${cInfo.bank_name} - ${cInfo.card_brand}`;
                } 
                // 2. Se a memória falhar, tenta ver se o PHP já enviou o nome pronto na transação
                else if (t.bank_name && t.card_brand) {
                    nomeDoCartao = `${t.bank_name} - ${t.card_brand}`;
                } else if (t.nome_cartao) {
                    nomeDoCartao = t.nome_cartao;
                } else if (t.card_name) {
                    nomeDoCartao = t.card_name;
                } 
                // 3. Se tudo falhar, usa o nome que está na caixinha de filtro
                else {
                    nomeDoCartao = nomeFiltroTela;
                }
            }

            htmlContent += `
                <tr data-cartao="${nomeDoCartao}" class="hover:bg-gray-800 border-b border-gray-800">
                    <td class="px-6 py-5 text-gray-400">${formatDate(t.transaction_date)}</td>
                    <td class="px-6 py-5 text-white font-medium">${t.establishment}</td>
                    <td class="px-6 py-5"><span class="debtor-tag ${debtorClass}">${t.devedor || 'Definir'}</span></td>
                    <td class="px-6 py-5 text-gray-400">${t.details || '-'}</td>
                    <td class="px-6 py-5 text-right text-white font-semibold">${formatCurrency(t.amount)}</td>
                </tr>`;
        });
        
        targetBody.innerHTML = htmlContent;
        return subtotal;
    };

    const sCards = renderGroup(preFilteredCards, cardsBody, 'cards');
    const sInvs = renderGroup(preFilteredInvoices, invoicesBody, 'invoices');
    const sDebs = renderGroup(preFilteredDebits, debitsBody, 'debits');
    
    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = formatCurrency(val);
    };

    setVal('simulacao-total-footer-cards', sCards);
    setVal('simulacao-total-footer-invoices', sInvs);
    setVal('simulacao-total-footer-debits', sDebs);
    setVal('simulacao-total-footer-consolidado', sCards + sInvs + sDebs);

    setVal('simulacao-header-total-cards', sCards);
    setVal('simulacao-header-total-invoices', sInvs);
    setVal('simulacao-header-total-debits', sDebs);

    ['cards', 'invoices', 'debits'].forEach(section => {
        const body = document.getElementById(`simulacao-${section}-body`);
        const icon = document.getElementById(`icon-${section}`);
        if (body) {
            if (window.simulacaoToggleState[section]) {
                body.classList.remove('hidden');
                if (icon) icon.classList.add('rotate-90');
            } else {
                body.classList.add('hidden');
                if (icon) icon.classList.remove('rotate-90');
            }
        }
    });
};

        window.sortSimulacaoTransactions = function() {
            const sortFn = (a, b) => {
                const col = simulacaoSortColumn;
                const dir = simulacaoSortDirection === 'asc' ? 1 : -1;
                const valA = a[col];
                const valB = b[col];
                let comparison = 0;
                if (col === 'amount') {
                    comparison = parseFloat(valA) - parseFloat(valB);
                } else if (col === 'transaction_date') {
                    comparison = new Date(valA) - new Date(valB);
                } else {
                    comparison = (valA || '').localeCompare(valB || '', 'pt-BR', { sensitivity: 'base' });
                }
                return comparison * dir;
            };
            const dateSortFn = (a, b) => {
                const dir = simulacaoSortDirection === 'asc' ? 1 : -1;
                return (new Date(a.transaction_date) - new Date(b.transaction_date)) * dir;
            };

            if (simulacaoTransactionsData.cards) simulacaoTransactionsData.cards.sort(sortFn);
            if (simulacaoTransactionsData.invoices) simulacaoTransactionsData.invoices.sort(simulacaoSortColumn === 'transaction_date' ? dateSortFn : sortFn);
            if (simulacaoTransactionsData.debits) simulacaoTransactionsData.debits.sort(simulacaoSortColumn === 'transaction_date' ? dateSortFn : sortFn);
        };

        window.updateSimulacaoSortIcons = function() {
            document.querySelectorAll('#simulacao-transactions-table-head .sortable-header').forEach(header => {
                const icon = header.querySelector('.sort-icon');
                if (!icon) return;
                if (header.dataset.sort === simulacaoSortColumn) {
                    icon.className = `sort-icon fas ${simulacaoSortDirection === 'asc' ? 'fa-sort-up text-white' : 'fa-sort-down text-white'}`;
                } else {
                    icon.className = 'sort-icon fa-solid fa-sort'; 
                }
            });
        };

        // --- Listeners de Eventos (Pesquisa, Filtros e Ordenação) ---
        document.getElementById('simulacao-card-selector')?.addEventListener('change', window.fetchSimulacaoTransactions);
        document.getElementById('simulacao-debtor-filter')?.addEventListener('change', window.renderSimulacaoTransactions);
        document.getElementById('simulacao-installment-filter')?.addEventListener('change', window.renderSimulacaoTransactions);
        document.getElementById('simulacao-search-input')?.addEventListener('input', window.renderSimulacaoTransactions);
        document.getElementById('simulacao-split-familia-checkbox')?.addEventListener('change', window.renderSimulacaoTransactions);

        document.getElementById('simulacao-transactions-table-head')?.addEventListener('click', (e) => {
            const header = e.target.closest('.sortable-header');
            if (!header) return;
            const newSortColumn = header.dataset.sort;
            if (simulacaoSortColumn === newSortColumn) {
                simulacaoSortDirection = simulacaoSortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                simulacaoSortColumn = newSortColumn;
                simulacaoSortDirection = 'asc';
            }
            window.sortSimulacaoTransactions();
            window.renderSimulacaoTransactions();
            window.updateSimulacaoSortIcons();
        });

        // Chamada Inicial do sistema
        initialize();
    });
    
// FUNÇÃO IA UNIVERSAL (Corrigida e com Ícones Dinâmicos)
        window.autoGuessCategory = async function(est, context = 'account') {
            if(!est || est.trim() === '') return;
            
            const cellId = context === 'account' ? 'new-account-category-cell' : 'new-card-category-cell';
            const inputCatId = context === 'account' ? 'new-account-category-id' : 'new-card-category-id';
            
            const cell = document.getElementById(cellId);
            if(!cell) return;

            if (typeof showToast === 'function') showToast("🤖 Consultando IA...", "info");

            cell.innerHTML = `
                <div class="text-xs text-white bg-indigo-600 rounded py-1.5 px-2 border border-indigo-400 flex justify-center items-center gap-2 animate-pulse">
                    <i class="fa-solid fa-robot fa-bounce"></i> IA...
                </div>
                <input type="hidden" id="${inputCatId}" value="">
            `;

            const fd = new FormData();
            fd.append('action', 'guess_category');
            fd.append('establishment', est);

            try {
                const res = await fetch('includes/api.php', { method: 'POST', body: fd }).then(r => r.json());
                
                const clickCommand = `onclick="openCategoryModal('NEW', '${context}')"`;
                
                if (res.success && res.category) {
                    const c = res.category;
                    
                    // --- AQUI ESTÁ A LÓGICA DOS ÍCONES QUE VOCÊ PEDIU ---
                    let icon = '';
                    if (res.source === 'IA') {
                        icon = '<i class="fa-solid fa-sparkles text-[10px] text-yellow-400" title="Categorizado pela IA (Ollama)"></i>';
                    } else if (res.source === 'Regra') {
                        icon = '<i class="fa-solid fa-filter text-[10px] text-gray-400" title="Categorizado pelas Regras do Banco"></i>';
                    } else if (res.source === 'Nome Exato') {
                        icon = '<i class="fa-solid fa-bolt text-[10px] text-blue-400" title="Categorizado por Correspondência de Nome"></i>';
                    }
                    // ---------------------------------------------------
                    
                    cell.innerHTML = `
                        <div ${clickCommand} class="cursor-pointer hover:scale-105 transition-transform inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium bg-gray-800 border border-gray-600 truncate max-w-[120px]" style="color: ${c.color};" title="Clique para alterar">
                            <span class="w-2 h-2 rounded-full" style="background-color: ${c.color};"></span>
                            ${c.name}
                            ${icon}
                        </div>
                        <input type="hidden" id="${inputCatId}" value="${c.id}">
                    `;
                } else {
                    cell.innerHTML = `
                        <div ${clickCommand} class="cursor-pointer hover:border-gray-400 transition-colors text-xs text-gray-500 bg-gray-800 rounded py-1.5 border border-dashed border-gray-600" title="Clique para definir a categoria">Sem Categoria</div>
                        <input type="hidden" id="${inputCatId}" value="">
                    `;
                }
            } catch (error) {
                const clickCommand = `onclick="openCategoryModal('NEW', '${context}')"`;
                cell.innerHTML = `
                    <div ${clickCommand} class="cursor-pointer hover:border-red-400 text-xs text-red-400 bg-gray-800 rounded py-1.5 border border-dashed border-red-900/50" title="Clique para definir manualmente">Erro IA</div>
                    <input type="hidden" id="${inputCatId}" value="">
                `;
            }
        };

// =========================================================================
// CONTROLE DE ESTADO DA PREVISÃO INTELIGENTE (SOLUÇÃO BUGS 1 E 2)
// =========================================================================

// Variáveis locais para garantir que a IA saiba qual mês foi selecionado na barra
let forecastActiveMonth = null;
let forecastActiveYear = null;


// Função global para formatar data (YYYY-MM-DD -> DD/MM/YYYY)
window.formatDate = function(dateStr) {
    if (!dateStr || dateStr === '0000-00-00') return 'N/A';
    
    // Divide a string da data
    const partes = dateStr.split('-');
    if (partes.length !== 3) return dateStr; // Retorna original se não for data ISO
    
    const [ano, mes, dia] = partes;
    return `${dia}/${mes}/${ano}`;
};

/**
 * REATIVAÇÃO DA TROCA DE MESES (Bug 1)
 * Esta função é chamada pela barra de meses global do sistema.
 */
window.fetchPrevisaoTransactions = function() {
    // Sincroniza o "foco" da previsão com o mês clicado na barra superior
    forecastActiveMonth = window.currentMonth;
    forecastActiveYear = window.currentYear;
    
    const container = document.getElementById('forecast-container');
    if (!container) return;

    // Interface amigável avisando que o sistema está pronto para o mês escolhido
    container.innerHTML = `
        <div class="flex flex-col items-center justify-center py-16 text-gray-500">
            <div class="relative mb-6">
                <i class="fa-solid fa-robot text-6xl opacity-10"></i>
                <i class="fa-solid fa-check text-green-500 absolute bottom-0 right-0 text-xl"></i>
            </div>
            <p class="text-lg text-gray-300">IA pronta para analisar como base mês <b>${String(currentMonth).padStart(2, '0')}/${currentYear}</b></p>
            <p class="text-sm text-gray-500 mb-6">Clique no botão abaixo para cruzar Faturas, Cartões e Variáveis.</p>
            
            <button onclick="generateAIForecast()" class="px-8 py-3 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl transition-all shadow-lg flex items-center gap-3 group">
                <i class="fa-solid fa-wand-magic-sparkles group-hover:rotate-12 transition-transform"></i>
                Consultar Inteligência Artificial
            </button>
        </div>
    `;
};

/**
 * EXECUÇÃO DA CONSULTA AO OLLAMA (Bug 3 e 4)
 * Envia o contexto isolado e trata a resposta do servidor.
 */
window.generateAIForecast = async function() {
    const targetM = forecastActiveMonth || window.currentMonth;
    const targetY = forecastActiveYear || window.currentYear;

    // --- NOVA LÓGICA: CAPTURAR O MODELO ---
    const select = document.getElementById('ai-model-select');
    const customInput = document.getElementById('ai-model-custom');
    let selectedModel = 'llama3.2:1b'; // Modelo padrão de segurança
    
    if (select) {
        selectedModel = select.value === 'custom' ? customInput.value.trim() : select.value;
    }
    if (!selectedModel) selectedModel = 'llama3.2:1b'; // Trava contra campo vazio
    // --------------------------------------

    const container = document.getElementById('forecast-container');
    if (!container) return;

    // Loading com aviso visual (mantido)
    container.innerHTML = `
        <div class="flex flex-col items-center justify-center p-16 text-center">
            <div class="relative w-20 h-20 mb-6">
                <i class="fa-solid fa-microchip fa-spin text-5xl text-indigo-500 absolute inset-0 flex items-center justify-center"></i>
            </div>
            <h3 class="text-xl font-bold text-white mb-2">Consultando a IA <span class="text-indigo-400">${selectedModel}</span></h3>
            <p class="text-gray-400 text-sm animate-pulse">A inteligência artificial está trabalhando usando seus dados...</p>
        </div>
    `;

    const fd = new FormData();
    fd.append('action', 'generate_ai_forecast');
    fd.append('month', targetM);
    fd.append('year', targetY);
    fd.append('ai_model', selectedModel); // <-- ENVIANDO O MODELO PARA O PHP

    try {
        const response = await fetch('includes/api.php', { method: 'POST', body: fd });
        
        // Captura o texto puro para depuração em caso de erro fatal do PHP
        const textResponse = await response.text();
        let res;
        
        try {
            res = JSON.parse(textResponse);
        } catch (jsonErr) {
            console.error("Resposta do PHP não é um JSON válido:", textResponse);
            throw new Error("O servidor retornou um erro inesperado. Verifique o Console (F12).");
        }
        
        if (res.success) {
            // Renderiza a tabela profissional com os cards e a barra de progresso
            renderForecastTable(res.forecast);
            
            if (typeof showToast === 'function') {
                showToast(`Previsão para ${targetM}/${targetY} concluída!`, "success");
            }
        } else {
            container.innerHTML = `
                <div class="p-8 text-center border border-red-900/50 bg-red-900/10 rounded-xl">
                    <i class="fa-solid fa-triangle-exclamation text-red-500 text-3xl mb-3"></i>
                    <p class="text-red-400 font-bold">Falha na IA Local</p>
                    <p class="text-red-300/70 text-sm mt-1">${res.message || 'Erro ao processar dados no banco.'}</p>
                    <button onclick="generateAIForecast()" class="mt-4 text-xs text-red-400 underline">Tentar novamente</button>
                </div>
            `;
        }
    } catch (e) {
        console.error("Erro na requisição:", e);
        container.innerHTML = `
            <div class="p-8 text-center border border-orange-900/50 bg-orange-900/10 rounded-xl">
                <i class="fa-solid fa-plug-circle-xmark text-orange-500 text-3xl mb-3"></i>
                <p class="text-orange-400 font-bold">Tempo Esgotado ou Erro de Conexão</p>
                <p class="text-orange-300/70 text-sm mt-1">O Ollama local demorou muito para responder ou o PHP encontrou um erro fatal.</p>
                <button onclick="generateAIForecast()" class="mt-4 text-xs text-orange-400 underline uppercase tracking-widest font-bold">Reconectar</button>
            </div>
        `;
    }
};

window.renderForecastTable = function(data) {
    window.lastForecastData = data;
    const container = document.getElementById('forecast-container');
    let tFixed = 0, tVar = 0, income = data.totalIncome || 0;
    
    data.fixed.forEach(i => tFixed += i.amount);
    data.variable.forEach(i => tVar += i.amount);
    
    const total = tFixed + tVar;
    const balance = income - total;
    const perc = income > 0 ? (total / income) * 100 : 0;

    let html = `
        <div class="mb-8">
            <div class="flex flex-wrap justify-between items-end gap-4 mb-2">
                <div>
                    <span class="text-[10px] font-bold text-gray-500 uppercase">Comprometimento de Renda Estimada</span>
                    <h4 class="text-2xl font-mono ${perc > 80 ? 'text-red-400' : 'text-indigo-400'}">${perc.toFixed(1)}%</h4>
                </div>
                <div class="fp-export-group fp-no-export" role="group" aria-label="Exportar Previsão IA">
                    <button type="button" onclick="FPExport.previsao('img')" class="fp-export-btn fp-exp-img" title="Exportar Previsão em Imagem HD">
                        <i class="fa-solid fa-image"></i><span>Imagem</span>
                    </button>
                    <button type="button" onclick="FPExport.previsao('pdf')" class="fp-export-btn fp-exp-pdf" title="Exportar Previsão em PDF Executivo">
                        <i class="fa-solid fa-file-pdf"></i><span>PDF</span>
                    </button>
                    <button type="button" onclick="FPExport.previsao('excel')" class="fp-export-btn fp-exp-xls" title="Exportar Previsão em Excel Premium">
                        <i class="fa-solid fa-file-excel"></i><span>Excel</span>
                    </button>
                </div>
            </div>
            <div class="w-full bg-gray-700/50 h-3 rounded-full border border-gray-600 p-[2px]">
                <div class="h-full rounded-full transition-all duration-1000 ${perc > 85 ? 'bg-red-500' : 'bg-indigo-500'}" style="width: ${Math.min(perc, 100)}%"></div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-10">
            <div class="bg-gray-800/40 border border-emerald-500/20 p-5 rounded-2xl shadow-lg">
                <p class="text-[10px] text-emerald-400 font-bold uppercase mb-1">Receita Mensal Alvo</p>
                <p class="text-xl font-mono text-white">${income.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})}</p>
            </div>
            <div class="bg-gray-800/40 border border-blue-500/20 p-5 rounded-2xl shadow-lg">
                <p class="text-[10px] text-blue-400 font-bold uppercase mb-1">Fixo (Faturas/Parcelas)</p>
                <p class="text-xl font-mono text-white">${tFixed.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})}</p>
            </div>
            <div class="bg-gray-800/40 border border-yellow-500/20 p-5 rounded-2xl shadow-lg">
                <p class="text-[10px] text-yellow-400 font-bold uppercase mb-1">Variável (Previsão IA)</p>
                <p class="text-xl font-mono text-white">${tVar.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})}</p>
            </div>
            <div class="${balance >= 0 ? 'bg-indigo-600/20 border-indigo-500/40' : 'bg-red-600/20 border-red-500/40'} border p-5 rounded-2xl shadow-xl">
                <p class="text-[10px] ${balance >= 0 ? 'text-indigo-300' : 'text-red-300'} font-bold uppercase mb-1">Saldo Projetado</p>
                <p class="text-xl font-mono ${balance >= 0 ? 'text-white' : 'text-red-400'} font-bold">${balance.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})}</p>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-gray-700 bg-gray-900/20">
            <table class="w-full text-left text-sm whitespace-nowrap md:whitespace-normal">
                <thead class="bg-gray-800/80 text-gray-400 text-[10px] uppercase">
                    <tr>
                        <th class="px-4 py-4">TIPO / ORIGEM</th>
                        <th class="px-4 py-4">CATEGORIA</th>
                        <th class="px-4 py-4">ESTABELECIMENTO</th>
                        <th class="px-4 py-4 text-center">DEVEDOR</th>
                        <th class="px-4 py-4 text-right">VALOR PROJETADO</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
    `;

    [...data.fixed, ...data.variable].forEach(item => {
        const isIA = item.type === 'IA';
        const sourceColor = isIA ? 'text-yellow-400 bg-yellow-500/10 border-yellow-500/30' : 'text-blue-400 bg-blue-500/10 border-blue-500/30';
        const sourceLabel = isIA ? `IA: ${item.source}` : item.source;

        // Trata o devedor com as cores do sistema
        let debtorClass = 'text-gray-500';
        if(item.devedor === 'Israel') debtorClass = 'text-green-400';
        else if(item.devedor === 'Denise') debtorClass = 'text-pink-500';
        else if(item.devedor === 'Familia') debtorClass = 'text-blue-400';

        html += `
            <tr class="hover:bg-gray-700/20 transition-colors">
                <td class="px-4 py-4">
                    <span class="text-[9px] font-bold px-2 py-1 rounded border ${sourceColor}">
                        ${sourceLabel}
                    </span>
                </td>
                <td class="px-4 py-4 text-gray-400 text-xs font-medium">${item.category || 'Geral'}</td>
                <td class="px-4 py-4 text-gray-200 font-semibold">${item.establishment}</td>
                <td class="px-4 py-4 text-center text-xs font-bold ${debtorClass}">${item.devedor || '-'}</td>
                <td class="px-4 py-4 text-right font-mono ${isIA ? 'text-orange-400' : 'text-red-400'} font-bold">
                    ${item.amount.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})}
                </td>
            </tr>
        `;
    });

    html += `</tbody></table></div>`;
    container.innerHTML = html;
};

// Função principal de carga de dados
window.loadSimulationData = async function() {
    const tableBody = document.getElementById('simulacao-table-body');
    const statusFilter = document.getElementById('simulacao-status-filter')?.value || 'ALL';
    const debtorFilter = document.getElementById('simulacao-debtor-filter')?.value || 'ALL';
    
    // Animação de carregamento na tabela
    if (tableBody) {
        tableBody.innerHTML = `<tr><td colspan="6" class="text-center py-8 text-indigo-400"><i class="fa-solid fa-circle-notch fa-spin text-3xl"></i><p class="mt-2">Simulando cenário...</p></td></tr>`;
    }

    const fd = new FormData();
    fd.append('action', 'get_simulation_data');
    fd.append('month', window.currentMonth);
    fd.append('year', window.currentYear);
    fd.append('status', statusFilter);
    fd.append('debtor', debtorFilter);
    fd.append('page', simulationCurrentPage);

    try {
        const response = await fetch('includes/api.php', { method: 'POST', body: fd });
        const res = await response.json();

        if (res.success) {
            renderSimulationDashboard(res.metrics);
            renderSimulationTable(res.data);
            renderSimulationPagination(res.current_page, res.total_pages);
        } else {
            console.error("Erro na simulação:", res.message);
        }
    } catch (error) {
        console.error("Erro fatal ao carregar simulação:", error);
    }
};

// Atualiza os Cards Superiores
window.renderSimulationDashboard = function(metrics) {
    const formatCurrency = (val) => 'R$ ' + parseFloat(val).toLocaleString('pt-BR', {minimumFractionDigits: 2});
    
    document.getElementById('simulacao-receitas').innerText = formatCurrency(metrics.receitas);
    document.getElementById('simulacao-despesas').innerText = formatCurrency(metrics.despesas);
    document.getElementById('simulacao-cartoes').innerText = formatCurrency(metrics.cartoes);
    
    const saldoEl = document.getElementById('simulacao-saldo');
    saldoEl.innerText = formatCurrency(metrics.saldo);
    
    // Troca a cor do saldo se for negativo
    if (metrics.saldo < 0) {
        saldoEl.classList.remove('text-indigo-100');
        saldoEl.classList.add('text-red-400');
    } else {
        saldoEl.classList.remove('text-red-400');
        saldoEl.classList.add('text-indigo-100');
    }
};

// Monta a Tabela
window.renderSimulationTable = function(data) {
    const tbody = document.getElementById('simulacao-table-body');
    if (!tbody) return;

    if (data.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-8 text-gray-500">Nenhuma transação projetada para este filtro.</td></tr>`;
        return;
    }

    let html = '';
    data.forEach(item => {
        // Formatação visual da origem
        let typeBadge = '';
        if (item.type === 'Receita') typeBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-green-500/10 border border-green-500/30 text-green-400">RECEITA</span>';
        else if (item.type === 'Fatura') typeBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-500/10 border border-blue-500/30 text-blue-400">FATURA</span>';
        else typeBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-500/10 border border-purple-500/30 text-purple-400">CARTÃO</span>';

        // Formatação da Data (AAAA-MM-DD -> DD/MM)
        const dateParts = item.date.split('-');
        const dateStr = dateParts.length === 3 ? `${dateParts[2]}/${dateParts[1]}` : item.date;

        html += `
            <tr class="hover:bg-gray-700/30 transition-colors border-b border-gray-800">
                <td class="px-4 py-3 text-xs text-gray-400">${dateStr}</td>
                <td class="px-4 py-3">${typeBadge}</td>
                <td class="px-4 py-3 text-xs text-gray-500">${item.category || 'Geral'}</td>
                <td class="px-4 py-3 text-sm text-gray-200">${item.description}</td>
                <td class="px-4 py-3 text-right font-mono text-sm ${item.type === 'Receita' ? 'text-green-400' : 'text-red-400'}">
                    R$ ${item.amount.toFixed(2)}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
};

// Paginação
window.renderSimulationPagination = function(current, total) {
    const controls = document.getElementById('simulacao-pagination-controls');
    if (!controls) return;

    controls.innerHTML = `
        <button onclick="changeSimulationPage(-1)" ${current <= 1 ? 'disabled' : ''} class="px-3 py-1 bg-gray-700 rounded disabled:opacity-50"><i class="fa-solid fa-chevron-left"></i></button>
        <span class="text-sm text-gray-400">Página ${current} de ${total}</span>
        <button onclick="changeSimulationPage(1)" ${current >= total ? 'disabled' : ''} class="px-3 py-1 bg-gray-700 rounded disabled:opacity-50"><i class="fa-solid fa-chevron-right"></i></button>
    `;
};

window.changeSimulationPage = function(direction) {
    simulationCurrentPage += direction;
    loadSimulationData();
};


// =========================================================================
// CONTROLE GLOBAL DE TEMPO (MESES E ANOS) - SINCRONIZADO COM SIMULAÇÃO E IA
// =========================================================================
window.monthChanged = function(m) {
    window.currentMonth = parseInt(m);
    
    // Descobre qual aba (View) está aberta no momento
    const activeView = document.querySelector('main:not(.hidden)')?.getAttribute('data-view-content');
    
    console.log(`Alterando mês para: ${m} na visão: ${activeView}`);

    // Atualiza a interface e os dados da aba correta
    if (activeView === 'account') {
        if (typeof renderMonthsBar === 'function') renderMonthsBar('account-months-bar');
        fetchAccountTransactions();
    } else if (activeView === 'cards') {
        if (typeof renderMonthsBar === 'function') renderMonthsBar('cards-months-bar');
        fetchCardTransactions();
    } else if (activeView === 'expenses') {
        if (typeof renderMonthsBar === 'function') renderMonthsBar('expenses-months-bar');
        fetchExpenses();
    } else if (activeView === 'previsao') {
        // A previsão apenas prepara o terreno para a IA
        if (typeof window.fetchPrevisaoTransactions === 'function') {
            window.fetchPrevisaoTransactions();
        }
    } else if (activeView === 'simulacao') {
        // Atualiza a cor azul na barra da Simulação e chama o novo motor
        if (typeof renderMonthsBar === 'function') renderMonthsBar('simulacao-months-bar');
        if (typeof window.fetchSimulacaoTransactions === 'function') {
            window.fetchSimulacaoTransactions(); 
        }
    }
};

window.yearChanged = function(y) {
    window.currentYear = parseInt(y);
    const activeView = document.querySelector('main:not(.hidden)')?.getAttribute('data-view-content');
    
    console.log(`Alterando ano para: ${y} na visão: ${activeView}`);

    if (activeView === 'account') {
        populateYearSelect(document.getElementById('account-year-select'), window.currentYear);
        fetchAccountTransactions();
    } else if (activeView === 'cards') {
        populateYearSelect(document.getElementById('cards-year-select'), window.currentYear);
        fetchCardTransactions();
    } else if (activeView === 'expenses') {
        populateYearSelect(document.getElementById('expenses-year-select'), window.currentYear);
        fetchExpenses();
    } else if (activeView === 'previsao') {
        populateYearSelect(document.getElementById('previsao-year-select'), window.currentYear);
        if (typeof window.fetchPrevisaoTransactions === 'function') {
            window.fetchPrevisaoTransactions();
        }
    } else if (activeView === 'simulacao') {
        populateYearSelect(document.getElementById('simulacao-year-select'), window.currentYear);
        if (typeof window.fetchSimulacaoTransactions === 'function') {
            window.fetchSimulacaoTransactions();
        }
    }
};

// =========================================================================
// EXPORTAÇÃO PARA PDF (RELATÓRIO PROFISSIONAL COM SUBTOTAIS) - DO SIMULAÇÕES
// =========================================================================
// Redireciona exportações legadas da Simulação para o motor unificado FPExport
window.fpToggleAllSimulacaoSections = function() {
    const sections = ['cards', 'invoices', 'debits'];
    const anyHidden = sections.some(s => document.getElementById(`simulacao-${s}-body`)?.classList.contains('hidden'));
    sections.forEach(s => {
        const tbody = document.getElementById(`simulacao-${s}-body`);
        const icon = document.getElementById(`icon-${s}`);
        if (tbody) tbody.classList.toggle('hidden', !anyHidden);
        if (icon) icon.classList.toggle('rotate-90', anyHidden);
        if (window.simulacaoToggleState) window.simulacaoToggleState[s] = anyHidden;
    });
};

const _legacyExportSimulacaoPDF = function() {
    if (!window.jspdf || !window.jspdf.jsPDF) {
        alert("Biblioteca jsPDF não encontrada.");
        return;
    }

    const { jsPDF } = window.jspdf;
    // Usamos 'l' (Landscape) para as 6 colunas ficarem bem distribuídas
    const doc = new jsPDF('l', 'mm', 'a4'); 

    const corPrincipal = [31, 41, 55]; // Gray 800 (Combina com o tema da simulação)
    const corResumo = [243, 244, 246];

    const getTxt = (id) => document.getElementById(id) ? document.getElementById(id).textContent.trim() : 'R$ 0,00';

    // --- CABEÇALHO ---
    doc.setFont("helvetica", "bold");
    doc.setFontSize(18);
    doc.text("RELATÓRIO DE SIMULAÇÃO FINANCEIRA", 14, 15);

    doc.setFontSize(11);
    doc.setFont("helvetica", "normal");
    doc.setTextColor(100);
    doc.text(`Referência: ${window.currentMonth} / ${window.currentYear}`, 14, 22);

    // --- BARRA DE RESUMO ---
    doc.setFillColor(...corResumo);
    doc.rect(14, 26, 269, 10, 'F');
    doc.setFontSize(9);
    doc.setTextColor(31, 41, 55);
    const resumo = `RESUMO GERAL | Israel: ${getTxt('simulacao-total-israel')} | Denise: ${getTxt('simulacao-total-denise')} | Família: ${getTxt('simulacao-total-familia')} | TOTAL: ${getTxt('simulacao-total-geral')}`;
    doc.text(resumo, 18, 32.5);

    // --- FUNÇÃO PARA PROCESSAR CADA SEÇÃO DA TELA ---
    const processarSecao = (tbodyId, titulo, bgColor, subtotalId, isCard) => {
        const tbody = document.getElementById(tbodyId);
        if (!tbody || tbody.rows.length === 0) return [];

        const rows = [];
        // Tenta pegar o nome do filtro para caso o carimbo falhe
        const sel = document.getElementById('simulacao-card-selector');
        const nomeFiltro = (sel && sel.selectedIndex > 0) ? sel.options[sel.selectedIndex].text : 'Diversos';

        Array.from(tbody.rows).forEach(tr => {
            const tds = tr.cells;
            if (tds.length < 5 || tr.textContent.includes('Nenhum')) return;

            // Lógica do nome do Cartão (Leitura de Tela)
            let nomeCartao = '-';
            if (isCard) {
                const carimbo = tr.getAttribute('data-cartao');
                nomeCartao = (carimbo && carimbo !== '-' && carimbo !== 'Vários Cartões') ? carimbo : nomeFiltro;
            }

            rows.push([
                nomeCartao,
                tds[0].textContent.trim(), // Data
                tds[1].textContent.trim(), // Estabelecimento
                tds[2].textContent.trim(), // Devedor
                tds[3].textContent.trim(), // Parcela
                tds[4].textContent.trim()  // Valor
            ]);
        });

        if (rows.length > 0) {
            // Linha de Título da Seção
            doc.autoTable({
                body: [[titulo, '', '', '', '', getTxt(subtotalId)]],
                startY: doc.lastAutoTable ? doc.lastAutoTable.finalY + 5 : 40,
                theme: 'grid',
                styles: { fontSize: 9, fontStyle: 'bold', fillColor: bgColor },
                columnStyles: { 5: { halign: 'right' } }
            });

            // Dados da Seção
            doc.autoTable({
                head: [['CARTÃO', 'DATA', 'ESTABELECIMENTO', 'DEVEDOR', 'PARCELA', 'VALOR']],
                body: rows,
                startY: doc.lastAutoTable.finalY,
                theme: 'striped',
                styles: { fontSize: 8 },
                headStyles: { fillColor: [51, 65, 85] },
                columnStyles: {
                    0: { cellWidth: 35 }, // CARTÃO
                    1: { halign: 'center', cellWidth: 20 },
                    2: { cellWidth: 'auto' }, // ESTABELECIMENTO (Flexível)
                    3: { halign: 'center', cellWidth: 25 },
                    4: { halign: 'center', cellWidth: 20 },
                    5: { halign: 'right', cellWidth: 30, fontStyle: 'bold' }
                },
                didParseCell: function(data) {
                    if (data.section === 'body' && data.column.index === 5) {
                        if (data.cell.raw.includes('-')) data.cell.styles.textColor = [220, 38, 38];
                    }
                }
            });
        }
    };

    // --- GERAR AS 3 SEÇÕES ---
    processarSecao('simulacao-cards-body', 'PREVISÃO DE CARTÕES', [224, 231, 255], 'simulacao-header-total-cards', true);
    processarSecao('simulacao-invoices-body', 'FATURAS (BOLETOS)', [209, 250, 229], 'simulacao-header-total-invoices', false);
    processarSecao('simulacao-debits-body', 'DÉBITO EM CONTA', [254, 243, 199], 'simulacao-header-total-debits', false);

    // --- RODAPÉ FINAL ---
    doc.autoTable({
        body: [['', '', '', '', 'TOTAL CONSOLIDADO', getTxt('simulacao-total-footer-consolidado')]],
        startY: doc.lastAutoTable.finalY + 5,
        theme: 'grid',
        styles: { fontSize: 10, fontStyle: 'bold', fillColor: [31, 41, 55], textColor: [255, 255, 255] },
        columnStyles: { 5: { halign: 'right' } }
    });

    doc.save(`Simulacao_Financeira_${window.currentMonth}_${window.currentYear}.pdf`);
};
// =========================================================================
// EXPORTAÇÃO PARA IMAGEM 
// =========================================================================
const _legacyExportSimulacaoToImage = function() {
    const element = document.querySelector('[data-view-content="simulacao"]');
    if (!element) return;

    // Abre as abas para a foto sair completa
    const originalStates = { ...window.simulacaoToggleState };
    ['cards', 'invoices', 'debits'].forEach(s => {
        document.getElementById(`simulacao-${s}-body`)?.classList.remove('hidden');
    });

    html2canvas(element, {
        backgroundColor: '#111827',
        scale: 2,
        useCORS: true
    }).then(canvas => {
        const link = document.createElement('a');
        link.download = `Simulacao_${window.currentMonth}_${window.currentYear}.png`;
        link.href = canvas.toDataURL('image/png');
        link.click();

        // Restaura o estado das abas
        ['cards', 'invoices', 'debits'].forEach(s => {
            if (!originalStates[s]) document.getElementById(`simulacao-${s}-body`)?.classList.add('hidden');
        });
    });
};

// =========================================================================
// EXPORTAÇÃO PARA EXCEL PROFISSIONAL (COM CORES E SUBTOTAIS) - SIMULAÇÃO
// =========================================================================

const _legacyExportSimulacaoExcel = async function() {
    if (typeof ExcelJS === 'undefined') {
        alert('Biblioteca ExcelJS não encontrada.');
        return;
    }

    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Simulação');
    ws.views = [{ showGridLines: false }];

    ws.columns = [
        { width: 30 }, // CARTÃO
        { width: 15 }, // DATA
        { width: 55 }, // ESTABELECIMENTO
        { width: 20 }, // DEVEDOR
        { width: 15 }, // PARCELA
        { width: 20 }  // VALOR
    ];

    const getTxt = (id) => document.getElementById(id) ? document.getElementById(id).textContent.trim() : 'R$ 0,00';
    
    ws.mergeCells('A1:F1');
    const title = ws.getCell('A1');
    title.value = 'RELATÓRIO DE SIMULAÇÃO FINANCEIRA';
    title.font = { bold: true, size: 16 };
    title.alignment = { horizontal: 'center' };

    ws.mergeCells('A4:F4');
    const resumo = ws.getCell('A4');
    resumo.value = `RESUMO GERAL   |   Israel: ${getTxt('simulacao-total-israel')}   |   Denise: ${getTxt('simulacao-total-denise')}   |   Família: ${getTxt('simulacao-total-familia')}   |   TOTAL: ${getTxt('simulacao-total-geral')}`;
    resumo.font = { bold: true };
    resumo.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF3F4F6' } };
    resumo.alignment = { horizontal: 'center', vertical: 'middle' };
    ws.getRow(4).height = 25;

    ws.addRow([]); 

    const headerRow = ws.addRow(['CARTÃO', 'DATA', 'ESTABELECIMENTO', 'DEVEDOR', 'PARCELA', 'VALOR']);
    headerRow.eachCell(c => {
        c.font = { bold: true, color: { argb: 'FFFFFFFF' } };
        c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1F2937' } };
        c.alignment = { horizontal: 'center' };
    });

    // Pega o nome no filtro para usar como segurança máxima
    const selector = document.getElementById('simulacao-card-selector');
    const nomeFiltroTela = (selector && selector.selectedIndex > 0) ? selector.options[selector.selectedIndex].text : 'Vários Cartões';

    // A MÁGICA: Escaneia as tags <tr> e <td> da tela, tal como no menu Cartões
    const processarTabela = (tbodyId, sectionTitle, bgColor, fontColor, subtotalId, isCard) => {
        const tbody = document.getElementById(tbodyId);
        if (!tbody) return;

        const trs = tbody.querySelectorAll('tr');
        if (trs.length === 0 || (trs.length === 1 && trs[0].textContent.includes('Nenhum'))) return; // Ignora tabelas vazias

        const secRow = ws.addRow([sectionTitle, '', '', '', '', getTxt(subtotalId)]);
        ws.mergeCells(`A${secRow.number}:E${secRow.number}`);
        secRow.eachCell((cell, col) => {
            cell.font = { bold: true, color: { argb: fontColor } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: bgColor } };
            cell.alignment = { horizontal: col === 6 ? 'right' : 'left' };
        });

        trs.forEach(tr => {
            const tds = tr.querySelectorAll('td');
            if (tds.length >= 5) { 
                
                // LÓGICA DE IDENTIFICAÇÃO DO CARTÃO
                let nomeCartao = '-';
                if (isCard) {
                    const carimbo = tr.getAttribute('data-cartao');
                    nomeCartao = (carimbo && carimbo !== 'Vários Cartões' && carimbo !== '-') ? carimbo : nomeFiltroTela;
                }

                // Captura exatamente o que você vê na tela
                const data = tds[0].textContent.trim();
                const estab = tds[1].textContent.trim();
                const dev = tds[2].textContent.trim();
                const parc = tds[3].textContent.trim();
                
                // Trata o R$ para número do Excel
                let valorRaw = tds[4].textContent.trim();
                let isNegative = valorRaw.includes('-');
                let valorTexto = valorRaw.replace(/[^0-9,]/g, '').replace(',', '.');
                let valorNum = parseFloat(valorTexto) || 0;
                if (isNegative) valorNum = valorNum * -1;

                const row = ws.addRow([nomeCartao, data, estab, dev, parc, valorNum]);
                
                row.eachCell((cell, col) => {
                    cell.border = { bottom: { style: 'dotted', color: { argb: 'FFD1D5DB' } } };
                    if (col === 2 || col === 5) cell.alignment = { horizontal: 'center' };
                    else if (col === 6) {
                        cell.numFmt = '"R$" #,##0.00';
                        if (valorNum < 0) cell.font = { color: { argb: 'FFDC2626' } };
                        cell.alignment = { horizontal: 'right' };
                    }
                });
            }
        });
    };

    processarTabela('simulacao-cards-body', 'PREVISÃO DE CARTÕES', 'FFE0E7FF', 'FF3730A3', 'simulacao-header-total-cards', true);
    processarTabela('simulacao-invoices-body', 'FATURAS (BOLETOS)', 'FFD1FAE5', 'FF065F46', 'simulacao-header-total-invoices', false);
    processarTabela('simulacao-debits-body', 'DÉBITO EM CONTA', 'FFFEF3C7', 'FF92400E', 'simulacao-header-total-debits', false);

    const buffer = await wb.xlsx.writeBuffer();
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([buffer]));
    link.download = `Simulacao_Financeira_${window.currentMonth}_${window.currentYear}.xlsx`;
    link.click();
};

// Função auxiliar para download caso não tenha a biblioteca FileSaver
function saveAs(blob, fileName) {
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = fileName;
    link.click();
}



// Listener para o botão de baixar anexos filtrados em lote
document.getElementById('download-all-filtered-attachments')?.addEventListener('click', function() {
    // Captura os valores atuais dos filtros ativos na tela
    const search = document.getElementById('attachments-search')?.value || '';
    const type = document.getElementById('attachments-type-filter')?.value || '';
    const date = document.getElementById('attachments-date-filter')?.value || '';

    // Monta a URL da API passando os parâmetros de busca por GET
    const url = `includes/api.php?action=download_filtered_attachments_zip&search=${encodeURIComponent(search)}&type=${encodeURIComponent(type)}&date=${encodeURIComponent(date)}`;
    
    // Altera o local da janela para iniciar o fluxo de download do ZIP nativamente
    window.location.href = url;
});


// --- FUNÇÕES AUXILIARES (Cole no topo do seu <script>) ---

/**
 * Função padrão para chamadas na api.php
 */
async function apiCall(action, data = {}) {
    const formData = new FormData();
    formData.append('action', action);
    for (let key in data) { formData.append(key, data[key]); }

    // A BARRA INICIAL AQUI É A CHAVE (/includes/api.php)
    const response = await fetch('/includes/api.php', {
        method: 'POST',
        body: formData
    });

    if (!response.ok) throw new Error('Erro na comunicação com o servidor: ' + response.status);
    return await response.json();
}

/**
 * Função para mostrar alertas elegantes (Toasts)
 */
function showToast(message, type = 'info') {
    // Usa as notificações flutuantes reais do sistema (antes esta função sobrescrevia
    // o texto do "Último backup" e pintava a linha de verde).
    try {
        if (type === 'error' && typeof showToastError === 'function') { showToastError(message); return; }
        if (type === 'success' && typeof showToastSuccess === 'function') { showToastSuccess(message); return; }

        const toast = document.getElementById('toast');
        const toastMessage = document.getElementById('toast-message');
        const toastIcon = document.getElementById('toast-icon');
        if (toast && toastMessage && toastIcon) {
            toast.classList.remove('border-red-500', 'border-green-500', 'border-gray-500', 'border-yellow-500');
            toastMessage.textContent = message;
            if (type === 'warning') {
                toast.classList.add('border-yellow-500');
                toastIcon.className = 'fa-solid fa-triangle-exclamation text-yellow-500';
            } else {
                toast.classList.add('border-gray-500');
                toastIcon.className = 'fa-solid fa-info-circle text-blue-500';
            }
            toast.classList.remove('translate-y-20', 'opacity-0');
            clearTimeout(window.__fpToastTimer);
            window.__fpToastTimer = setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 4000);
            return;
        }
    } catch (e) { /* cai no console */ }
    console.log(`[${String(type).toUpperCase()}] ${message}`);
}

// ==========================================
// CONTROLE VISUAL DO MODELO DE IA
// ==========================================
window.toggleCustomModelInput = function() {
    const selectWrapper = document.getElementById('ai-model-select-wrapper');
    const select = document.getElementById('ai-model-select');
    const customWrapper = document.getElementById('ai-model-custom-wrapper');
    const customInput = document.getElementById('ai-model-custom');
    
    if (select.value === 'custom') {
        // Esconde o seletor e mostra o input
        selectWrapper.classList.add('hidden');
        customWrapper.classList.remove('hidden');
        customWrapper.classList.add('flex'); // Mantém o flexbox para os ícones
        customInput.focus();
    }
};

window.cancelCustomModel = function() {
    const selectWrapper = document.getElementById('ai-model-select-wrapper');
    const select = document.getElementById('ai-model-select');
    const customWrapper = document.getElementById('ai-model-custom-wrapper');
    const customInput = document.getElementById('ai-model-custom');
    
    // Esconde o input e volta o seletor
    customWrapper.classList.add('hidden');
    customWrapper.classList.remove('flex');
    selectWrapper.classList.remove('hidden');
    
    // Reseta os valores
    select.value = 'llama3.2:1b'; 
    customInput.value = '';
};

// A sua chave pública gerada
const publicVapidKey = <?php echo json_encode((string)fp_config('vapid.public_key', '')); ?>;

if ('serviceWorker' in navigator && 'PushManager' in window) {
    navigator.serviceWorker.register('/sw.js')
        .then(function(reg) {
            console.log('Service Worker Registrado!');
        }).catch(function(err) {
            console.error('Erro no Service Worker:', err);
        });
}

const btnPush = document.getElementById('btn-enable-push');
if (btnPush) {
    btnPush.addEventListener('click', async () => {
        try { 
            const iconOriginal = btnPush.innerHTML;
            btnPush.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processando...';
            
            const reg = await navigator.serviceWorker.ready;
            
            // --- INÍCIO DO CAÇADOR DE ZUMBIS ---
            const existingSub = await reg.pushManager.getSubscription();
            if (existingSub) {
                console.log('Token zumbi encontrado. Destruindo...');
                await existingSub.unsubscribe(); // Mata o token velho!
            }
            // --- FIM DO CAÇADOR DE ZUMBIS ---
            
            // Agora sim, pede um token 100% novo e fresco
            const subscription = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicVapidKey)
            });

            // Envia para o PHP
            const response = await fetch('/save_subscription.php', {
                method: 'POST',
                body: JSON.stringify(subscription),
                headers: {
                    'Content-Type': 'application/json'
                }
            });

            // Lê a resposta primeiro como texto
            const rawText = await response.text();
            let result;
            
            try {
                result = JSON.parse(rawText);
            } catch (e) {
                alert('❌ O Servidor devolveu um erro fatal:\n\n' + rawText.substring(0, 150) + '...');
                btnPush.innerHTML = '<i class="fa-solid fa-bell"></i> Tentar Novamente';
                return;
            }

            if (result.success) {
                alert('✅ Notificações ativadas com sucesso e salvas no banco!');
                btnPush.style.display = 'none'; 
            } else {
                alert('❌ Erro no Servidor: ' + result.error + '\n\nLogs do PHP: ' + (result.php_log || 'Nenhum'));
                btnPush.innerHTML = '<i class="fa-solid fa-bell"></i> Tentar Novamente';
            }
            
        } catch (error) { 
            console.error('Erro Catch:', error);
            alert('❌ Falha na comunicação: ' + error.message);
            btnPush.innerHTML = '<i class="fa-solid fa-bell"></i> Tentar Novamente';
        }
    });
}

// Função auxiliar para converter a chave pública
function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

async function updateTrendChart(forcedMonth, forcedYear) {
    const canvas = document.getElementById('categoryTrendChart');
    if (!canvas) return;

    const m = forcedMonth || window.currentMonth || (new Date().getMonth() + 1);
    const y = forcedYear || document.getElementById('analytics-year-select')?.value || window.currentYear || new Date().getFullYear();

    try {
        const response = await fetch(`includes/api.php?action=get_category_trends&month=${m}&year=${y}&t=${new Date().getTime()}`);
        const result = await response.json();

        if (!result.success) return;

        if (window.trendChartInstance) window.trendChartInstance.destroy();

        const tPal = window.FinanceiroTheme ? window.FinanceiroTheme.getChartPalette() : {
            text: '#9CA3AF', muted: '#9CA3AF', grid: '#374151', tooltipBg: '#1F2937', tooltipText: '#F9FAFB', tooltipBorder: '#374151'
        };

        window.trendChartInstance = new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: result.labels,
                datasets: result.datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: tPal.text, usePointStyle: true, font: { size: 11 } } },
                    tooltip: {
                        backgroundColor: tPal.tooltipBg,
                        titleColor: tPal.tooltipText,
                        bodyColor: tPal.tooltipText,
                        borderColor: tPal.tooltipBorder,
                        borderWidth: 1
                    }
                },
                scales: {
                    y: { 
                        grid: { color: tPal.grid }, 
                        ticks: { color: tPal.muted, callback: v => 'R$ ' + v.toLocaleString('pt-BR') } 
                    },
                    x: {
                        grid: { color: tPal.grid },
                        ticks: { color: tPal.muted }
                    }
                }
            }
        });
    } catch (e) {
        console.error("Erro ao carregar tendência:", e);
    }
}

// Chame a função quando a página carregar ou quando trocar para a aba de análise
document.addEventListener('DOMContentLoaded', () => updateTrendChart());
</script>

    <div id="actions-menu" class="fixed hidden w-48 rounded-md shadow-lg bg-gray-700 ring-1 ring-black ring-opacity-5 z-20">
        <div id="actions-menu-content" class="py-1" role="menu"></div>
    </div>

    <div id="debtor-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
        <div class="bg-gray-800 rounded-xl p-8 max-w-sm w-full">
            <h3 class="text-xl font-bold text-white mb-6">Atribuir Devedor</h3>
            <div id="debtor-options-container" class="flex flex-wrap gap-4 justify-center"></div>
            <div class="flex justify-end gap-4 mt-8">
                <button data-action="close-modal" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg transition-colors">Cancelar</button>
            </div>
        </div>
    </div>

    <div id="category-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50 backdrop-blur-sm">
        <div class="bg-gray-800 rounded-xl p-8 max-w-md w-full border border-gray-700 shadow-2xl">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-tags text-indigo-400"></i> Categorias
                </h3>
                <div class="flex gap-2">
                    <button onclick="promptAddCategory()" class="w-8 h-8 flex items-center justify-center bg-green-600 hover:bg-green-700 text-white rounded-full shadow-lg transition-transform hover:scale-110" title="Nova Categoria">
                        <i class="fa-solid fa-plus text-xs"></i>
                    </button>
                    <button id="toggle-delete-mode" onclick="toggleCategoryDeleteMode()" class="w-8 h-8 flex items-center justify-center bg-red-600 hover:bg-red-700 text-white rounded-full shadow-lg transition-transform hover:scale-110" title="Excluir Categoria">
                        <i class="fa-solid fa-minus text-xs"></i>
                    </button>
                </div>
            </div>

            <div id="category-list" class="grid grid-cols-2 gap-3 justify-center max-h-60 overflow-y-auto pr-2 custom-scrollbar"></div>

            <div class="flex justify-end gap-4 mt-8">
                <button onclick="closeCategoryModal()" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg transition-colors">Fechar</button>
            </div>
        </div>
    </div>

    <div id="add-category-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-[60] backdrop-blur-md">
        <div class="bg-gray-800 rounded-xl p-8 max-w-sm w-full shadow-2xl border border-gray-600">
            <h3 class="text-xl font-bold text-white mb-6">Nova Categoria</h3>
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-400 text-sm font-semibold mb-1">Nome da Categoria:</label>
                    <input type="text" id="new-category-name" placeholder="Ex: Mercado, Uber..." class="w-full bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                
                <div>
                    <label class="block text-gray-400 text-sm font-semibold mb-1">Selecione a Cor:</label>
                    <div class="flex items-center gap-3">
                        <input type="color" id="new-category-color" value="#4F46E5" oninput="document.getElementById('new-category-color-text').value = this.value.toUpperCase()" class="h-10 w-12 rounded cursor-pointer bg-gray-700 border border-gray-600">
                        <input type="text" id="new-category-color-text" value="#4F46E5" class="w-full bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-white font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500 uppercase">
                    </div>
                    
                    <div class="flex gap-2 mt-4 justify-between">
                        <button onclick="setQuickColor('#4F46E5')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #4F46E5;"></button>
                        <button onclick="setQuickColor('#10B981')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #10B981;"></button>
                        <button onclick="setQuickColor('#EF4444')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #EF4444;"></button>
                        <button onclick="setQuickColor('#F59E0B')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #F59E0B;"></button>
                        <button onclick="setQuickColor('#3B82F6')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #3B82F6;"></button>
                        <button onclick="setQuickColor('#8B5CF6')" class="w-8 h-8 rounded-full border-2 border-transparent hover:border-white transition-all" style="background-color: #8B5CF6;"></button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-4 mt-8">
                <button onclick="closeAddCategoryModal()" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg transition-colors">Cancelar</button>
                <button onclick="saveNewCategory()" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-lg transition-colors">Salvar Categoria</button>
            </div>
        </div>
    </div>

    <div id="trash-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
        <div class="bg-gray-800 rounded-xl p-6 max-w-4xl w-full max-h-[90vh] flex flex-col">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-white flex items-center gap-2"><i class="fa-solid fa-trash-arrow-up text-yellow-500"></i> Transações Apagadas</h3>
                <button id="close-trash-modal" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-xl"></i></button>
            </div>
            <div class="overflow-y-auto flex-1 bg-gray-900 rounded-lg">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-800 text-gray-400 sticky top-0">
                        <tr>
<th class="px-4 py-3 font-medium">Data</th>
        <th class="px-4 py-3 font-medium">Estabelecimento</th>
        <th class="px-4 py-3 font-medium">Categoria</th> <th class="px-4 py-3 font-medium">Descrição</th> <th class="px-4 py-3 font-medium">Devedor</th>
        <th class="px-4 py-3 font-medium text-center">Parcela</th> <th class="px-4 py-3 font-medium text-right">Valor</th>
        <th class="px-4 py-3 font-medium text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="trash-table-body" class="divide-y divide-gray-800"></tbody>
                </table>
            </div>
        </div>
    </div>
<div id="account-trash-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
        <div class="bg-gray-800 rounded-xl p-6 max-w-4xl w-full max-h-[90vh] flex flex-col">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-white flex items-center gap-2"><i class="fa-solid fa-trash-arrow-up text-yellow-500"></i> Conta - Transações Apagadas</h3>
                <button id="close-account-trash-modal" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-xl"></i></button>
            </div>
            <div class="overflow-y-auto flex-1 bg-gray-900 rounded-lg">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-800 text-gray-400 sticky top-0 uppercase text-xs tracking-wider">
    <tr>
        <th class="px-4 py-3 font-medium">Data</th>
        <th class="px-4 py-3 font-medium">Categoria</th> <th class="px-4 py-3 font-medium">Estabelecimento</th>
        <th class="px-4 py-3 font-medium">Devedor</th>
        <th class="px-4 py-3 font-medium text-right">Valor</th>
        <th class="px-4 py-3 font-medium text-center">Status</th> <th class="px-4 py-3 font-medium text-center">Ações</th>
    </tr>
</thead>
                    <tbody id="account-trash-table-body" class="divide-y divide-gray-800"></tbody>
                </table>
            </div>
        </div>
    </div>
<div id="expenses-trash-modal" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center hidden z-50">
    <div class="bg-gray-800 rounded-xl p-6 max-w-4xl w-full max-h-[90vh] flex flex-col shadow-2xl border border-gray-700">
        
        <div class="flex justify-between items-center mb-6">
            <h3 class="text-xl font-bold text-white flex items-center gap-2">
                <i class="fa-solid fa-trash-arrow-up text-red-500"></i> Despesas - Lançamentos Apagados
            </h3>
            <button onclick="document.getElementById('expenses-trash-modal').classList.add('hidden')" class="text-gray-400 hover:text-red-500 transition-colors">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>
        
<div class="overflow-y-auto flex-1 bg-gray-900 rounded-lg border border-gray-700">
    <table class="w-full text-left text-sm">
        <thead class="bg-gray-800 text-gray-400 sticky top-0 uppercase text-xs tracking-wider">
            <tr>
                <th class="px-4 py-3 font-medium">Data</th>
                <th class="px-4 py-3 font-medium">Categoria</th>
                <th class="px-4 py-3 font-medium">Descrição</th>
                <th class="px-4 py-3 font-medium text-right">Valor</th>
                <th class="px-4 py-3 font-medium text-center">Status</th> <th class="px-4 py-3 font-medium text-center">Ações</th>
            </tr>
        </thead>
        <tbody id="expenses-trash-body" class="divide-y divide-gray-800/50">
            </tbody>
    </table>
</div>
    </div>
</div>

<div id="backup-progress-container" class="fixed bottom-10 right-10 bg-gray-900 border border-gray-700 rounded-xl shadow-2xl p-5 w-80 hidden z-[100] transform transition-all duration-300">
    <div class="flex items-center justify-between mb-2">
        <span class="text-white font-bold text-sm"><i class="fa-solid fa-cloud-arrow-up text-blue-500 mr-2"></i>Backup em andamento...</span>
        <span id="backup-percentage" class="text-blue-400 font-bold text-sm">0%</span>
    </div>
    <div class="w-full bg-gray-700 rounded-full h-2.5 mb-2 overflow-hidden">
        <div id="backup-progress-bar" class="bg-blue-600 h-2.5 rounded-full transition-all duration-500 ease-out" style="width: 0%"></div>
    </div>
    <div id="backup-status-text" class="text-xs text-gray-400 mt-1 truncate">Iniciando...</div>
</div>

<!-- Command Palette (Ctrl+K) -->
<div id="fp-command-palette" class="fixed inset-0 z-[90] hidden flex items-start justify-center pt-[12vh] px-4">
    <div class="fp-cmd-box w-full max-w-xl rounded-2xl overflow-hidden animate-scale-in">
        <div class="flex items-center gap-3 px-4 py-3.5 border-b border-gray-700">
            <i class="fa-solid fa-magnifying-glass text-indigo-400"></i>
            <input id="fp-cmd-input" type="text" placeholder="Ir para tela, ação rápida ou mudar tema (Branco / Azul / Dark)..." class="fp-cmd-input flex-1 text-sm outline-none border-none !bg-transparent !shadow-none" autocomplete="off">
            <span class="fp-kbd">ESC</span>
        </div>
        <div id="fp-cmd-list" class="max-h-[55vh] overflow-y-auto p-2 custom-scrollbar"></div>
        <div class="px-4 py-2.5 border-t border-gray-700 flex items-center justify-between text-[11px] text-gray-400">
            <div class="flex items-center gap-3">
                <span><span class="fp-kbd">↑↓</span> navegar</span>
                <span><span class="fp-kbd">Enter</span> abrir</span>
                <span><span class="fp-kbd">Alt+P</span> privacidade</span>
                <span><span class="fp-kbd">Alt+T</span> tema</span>
            </div>
            <span class="font-semibold text-indigo-400">Financeiro Pro</span>
        </div>
    </div>
</div>

<!-- Botão Voltar ao Topo -->
<button id="fp-scroll-top-btn" type="button" class="fixed bottom-6 left-6 z-40 w-10 h-10 rounded-full flex items-center justify-center opacity-0 pointer-events-none transition-all duration-300" title="Voltar ao topo">
    <i class="fa-solid fa-arrow-up text-sm"></i>
</button>

</body>
</html>
