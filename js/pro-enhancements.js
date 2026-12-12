/* ============================================================================
   FINANCEIRO PRO — MELHORIAS FUNCIONAIS (Command Palette, Privacidade, Atalhos)
   ============================================================================ */

(function () {
    const VIEW_META = {
        upload:      { title: 'Portal de Upload',       group: 'Principal',        icon: 'fa-solid fa-upload' },
        invoices:    { title: 'Faturas',                group: 'Gestão Financeira', icon: 'fa-solid fa-file-invoice' },
        account:     { title: 'Conta Corrente',         group: 'Gestão Financeira', icon: 'fa-solid fa-wallet' },
        revenues:    { title: 'Receitas',               group: 'Gestão Financeira', icon: 'fa-solid fa-arrow-trend-up' },
        expenses:    { title: 'Despesas',               group: 'Gestão Financeira', icon: 'fa-solid fa-arrow-trend-down' },
        loans:       { title: 'Empréstimos',            group: 'Gestão Financeira', icon: 'fa-solid fa-handshake' },
        cards:       { title: 'Cartões de Crédito',     group: 'Gestão Financeira', icon: 'fa-solid fa-credit-card' },
        analytics:   { title: 'Análise Financeira',     group: 'Inteligência',     icon: 'fa-solid fa-chart-pie' },
        previsao:    { title: 'Previsão Inteligente',   group: 'Inteligência',     icon: 'fa-solid fa-wand-magic-sparkles' },
        simulacao:   { title: 'Simulação de Fatura',    group: 'Inteligência',     icon: 'fa-solid fa-calculator' },
        attachments: { title: 'Central de Anexos',      group: 'Sistema',          icon: 'fa-solid fa-folder-open' },
        debug:       { title: 'Comparar Faturas',       group: 'Sistema',          icon: 'fa-solid fa-code-compare' },
        backup:      { title: 'Backup e Restauração',   group: 'Sistema',          icon: 'fa-solid fa-database' },
        settings:    { title: 'Ajustes',                group: 'Sistema',          icon: 'fa-solid fa-gear' },
    };

    window.FINANCEIRO_VIEW_META = VIEW_META;

    // Atualiza breadcrumbs, título mobile e título da aba ao trocar de view
    window.fpSyncViewChrome = function (viewName) {
        const meta = VIEW_META[viewName] || { title: viewName, group: 'Portal', icon: 'fa-solid fa-layer-group' };
        const bcCurrent = document.getElementById('breadcrumb-current');
        const bcGroup = document.getElementById('breadcrumb-group');
        const mobileTitle = document.getElementById('mobile-header-title');

        if (bcGroup) bcGroup.textContent = meta.group;
        if (bcCurrent) bcCurrent.textContent = meta.title;
        if (mobileTitle) mobileTitle.textContent = meta.title;
        document.title = `${meta.title} · Financeiro Pro`;

        // Persiste última view e sincroniza hash da URL
        try {
            localStorage.setItem('financeiro_last_view', viewName);
        } catch (e) {}
        if (window.location.hash !== '#' + viewName) {
            try {
                history.replaceState(null, '', '#' + viewName);
            } catch (e) {}
        }

        // Re-escaneia valores monetários para modo privacidade
        setTimeout(markMoneyElements, 150);
    };

    // ---------- MODO PRIVACIDADE: MARCAÇÃO AUTOMÁTICA DE VALORES R$ ----------
    const MONEY_REGEX = /R\$\s*-?[\d.,]+/;

    function markMoneyElements(root = document.body) {
        if (!root) return;
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        let node;
        while ((node = walker.nextNode())) {
            if (!node.nodeValue || !MONEY_REGEX.test(node.nodeValue)) continue;
            const parent = node.parentElement;
            if (!parent) continue;
            const tag = parent.tagName;
            if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'OPTION') continue;
            parent.classList.add('fp-money-value');
        }
    }

    let moneyObserverTimer = null;
    function initMoneyObserver() {
        markMoneyElements();
        const observer = new MutationObserver(() => {
            clearTimeout(moneyObserverTimer);
            moneyObserverTimer = setTimeout(() => markMoneyElements(), 120);
        });
        observer.observe(document.body, { childList: true, subtree: true, characterData: true });
    }

    // ---------- COMMAND PALETTE (CTRL+K) ----------
    let cmdSelectedIdx = 0;
    let cmdFilteredItems = [];

    function getCommandItems() {
        const items = [];
        const navTrigger = (view) => {
            const link = document.querySelector(`#sidebar a[data-view="${view}"]`);
            if (link) link.click();
        };

        // Navegação
        Object.entries(VIEW_META).forEach(([key, meta]) => {
            items.push({
                section: 'Navegação',
                label: meta.title,
                hint: meta.group,
                icon: meta.icon,
                keywords: `${key} ${meta.title} ${meta.group}`,
                run: () => navTrigger(key),
            });
        });

        // Ações Rápidas
        items.push(
            {
                section: 'Ações Rápidas',
                label: 'Nova Receita',
                hint: 'Receitas',
                icon: 'fa-solid fa-plus-circle text-green-500',
                keywords: 'nova receita salario entrada adicionar',
                run: () => {
                    navTrigger('revenues');
                    setTimeout(() => document.getElementById('receita-show-add-btn')?.click(), 220);
                },
            },
            {
                section: 'Ações Rápidas',
                label: 'Nova Despesa',
                hint: 'Despesas',
                icon: 'fa-solid fa-plus-circle text-orange-500',
                keywords: 'nova despesa gasto adicionar',
                run: () => {
                    navTrigger('expenses');
                    setTimeout(() => {
                        if (typeof window.toggleAddExpenseRow === 'function') window.toggleAddExpenseRow(true);
                    }, 220);
                },
            },
            {
                section: 'Ações Rápidas',
                label: 'Novo Lançamento na Conta',
                hint: 'Conta Corrente',
                icon: 'fa-solid fa-wallet text-blue-500',
                keywords: 'novo lancamento conta corrente debito',
                run: () => {
                    navTrigger('account');
                    setTimeout(() => document.getElementById('account-show-add-btn')?.click(), 220);
                },
            },
            {
                section: 'Ações Rápidas',
                label: 'Nova Transação no Cartão',
                hint: 'Cartões',
                icon: 'fa-solid fa-credit-card text-pink-500',
                keywords: 'nova transacao cartao fatura compra',
                run: () => {
                    navTrigger('cards');
                    setTimeout(() => document.getElementById('show-add-transaction-btn')?.click(), 260);
                },
            },
            {
                section: 'Ações Rápidas',
                label: 'Definir Metas e Orçamentos',
                hint: 'Análise',
                icon: 'fa-solid fa-bullseye text-indigo-500',
                keywords: 'metas orcamentos limites categorias',
                run: () => {
                    navTrigger('analytics');
                    setTimeout(() => {
                        if (typeof window.openBudgetModal === 'function') window.openBudgetModal();
                    }, 260);
                },
            }
        );

        // Exportação Rápida da Tela Atual
        const exportMap = {
            invoices: 'faturas', cards: 'cartoes', account: 'conta', revenues: 'receitas',
            expenses: 'despesas', loans: 'emprestimos', analytics: 'analise',
            previsao: 'previsao', simulacao: 'simulacao', debug: 'comparar'
        };
        const activeViewKey = document.querySelector('main[data-view-content]:not(.hidden)')?.getAttribute('data-view-content');
        const activeExportFn = activeViewKey && exportMap[activeViewKey];
        if (activeExportFn) {
            items.push(
                {
                    section: 'Exportar Tela Atual',
                    label: 'Exportar Relatório PDF Executivo',
                    hint: 'PDF A4',
                    icon: 'fa-solid fa-file-pdf text-red-500',
                    keywords: 'exportar pdf relatorio imprimir baixar',
                    run: () => window.FPExport && window.FPExport[activeExportFn]('pdf'),
                },
                {
                    section: 'Exportar Tela Atual',
                    label: 'Exportar Planilha Excel Premium (.xlsx)',
                    hint: 'Multi-abas',
                    icon: 'fa-solid fa-file-excel text-green-500',
                    keywords: 'exportar excel planilha xlsx baixar',
                    run: () => window.FPExport && window.FPExport[activeExportFn]('excel'),
                },
                {
                    section: 'Exportar Tela Atual',
                    label: 'Exportar Imagem em Alta Definição (PNG)',
                    hint: 'Retina HD',
                    icon: 'fa-solid fa-image text-sky-400',
                    keywords: 'exportar imagem png foto print baixar',
                    run: () => window.FPExport && window.FPExport[activeExportFn]('img'),
                }
            );
        }

        // Aparência & Preferências
        items.push(
            {
                section: 'Aparência e Controles',
                label: 'Tema Branco (Claro Executivo)',
                hint: 'Visual',
                icon: 'fa-solid fa-sun text-amber-500',
                keywords: 'tema branco light claro cor',
                run: () => window.FinanceiroTheme && window.FinanceiroTheme.set('light'),
            },
            {
                section: 'Aparência e Controles',
                label: 'Tema Azul (Slate)',
                hint: 'Visual',
                icon: 'fa-solid fa-circle-half-stroke text-indigo-400',
                keywords: 'tema azul atual padrao slate cor',
                run: () => window.FinanceiroTheme && window.FinanceiroTheme.set('default'),
            },
            {
                section: 'Aparência e Controles',
                label: 'Tema Dark (Preto Profundo)',
                hint: 'Visual',
                icon: 'fa-solid fa-moon text-purple-400',
                keywords: 'tema dark escuro preto oled cor',
                run: () => window.FinanceiroTheme && window.FinanceiroTheme.set('dark'),
            },
            {
                section: 'Aparência e Controles',
                label: 'Alternar Modo Privacidade (Ocultar Valores)',
                hint: 'Alt + P',
                icon: 'fa-solid fa-eye-slash text-cyan-500',
                keywords: 'privacidade ocultar esconder valores saldo olho',
                run: () => window.FinanceiroTheme && window.FinanceiroTheme.togglePrivacy(),
            },
            {
                section: 'Aparência e Controles',
                label: 'Expandir / Recolher Menu Lateral',
                hint: 'Alt + S',
                icon: 'fa-solid fa-bars-staggered text-gray-400',
                keywords: 'sidebar menu lateral recolher expandir compacto',
                run: () => window.FinanceiroTheme && window.FinanceiroTheme.toggleSidebar(),
            }
        );

        const adminLink = document.querySelector('a[href="admin/index.php"]');
        if (adminLink) {
            items.push({
                section: 'Administração',
                label: 'Abrir Painel de Administração',
                hint: 'Admin',
                icon: 'fa-solid fa-user-shield text-yellow-500',
                keywords: 'admin administracao usuarios cartoes lembretes',
                run: () => { window.location.href = 'admin/index.php'; },
            });
        }

        return items;
    }

    function openCommandPalette() {
        const modal = document.getElementById('fp-command-palette');
        const input = document.getElementById('fp-cmd-input');
        if (!modal || !input) return;
        modal.classList.remove('hidden');
        input.value = '';
        cmdSelectedIdx = 0;
        renderCommandList('');
        setTimeout(() => input.focus(), 20);
    }

    function closeCommandPalette() {
        const modal = document.getElementById('fp-command-palette');
        if (modal) modal.classList.add('hidden');
    }

    function renderCommandList(query) {
        const listEl = document.getElementById('fp-cmd-list');
        if (!listEl) return;
        const q = (query || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        const allItems = getCommandItems();

        cmdFilteredItems = allItems.filter((item) => {
            if (!q) return true;
            const hay = `${item.label} ${item.hint} ${item.section} ${item.keywords}`.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            return hay.includes(q);
        });

        if (cmdSelectedIdx >= cmdFilteredItems.length) cmdSelectedIdx = 0;

        if (cmdFilteredItems.length === 0) {
            listEl.innerHTML = `<div class="py-10 text-center text-sm text-gray-400"><i class="fa-solid fa-magnifying-glass mb-2 text-lg block opacity-50"></i>Nenhum comando encontrado para "${query}"</div>`;
            return;
        }

        let html = '';
        let lastSection = '';
        cmdFilteredItems.forEach((item, idx) => {
            if (item.section !== lastSection) {
                lastSection = item.section;
                html += `<div class="px-3 pt-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-gray-400">${item.section}</div>`;
            }
            const selClass = idx === cmdSelectedIdx ? 'is-selected' : '';
            html += `
                <button type="button" class="fp-cmd-item ${selClass}" data-cmd-idx="${idx}">
                    <span class="flex items-center gap-3">
                        <i class="${item.icon} w-4 text-center opacity-80"></i>
                        <span class="font-medium">${item.label}</span>
                    </span>
                    <span class="text-xs opacity-60">${item.hint}</span>
                </button>`;
        });

        listEl.innerHTML = html;

        listEl.querySelectorAll('[data-cmd-idx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const i = parseInt(btn.getAttribute('data-cmd-idx'), 10);
                executeCommand(i);
            });
            btn.addEventListener('mouseenter', () => {
                cmdSelectedIdx = parseInt(btn.getAttribute('data-cmd-idx'), 10);
                listEl.querySelectorAll('[data-cmd-idx]').forEach((el, j) => {
                    el.classList.toggle('is-selected', j === cmdSelectedIdx);
                });
            });
        });
    }

    function executeCommand(index) {
        const item = cmdFilteredItems[index];
        closeCommandPalette();
        if (item && typeof item.run === 'function') {
            item.run();
        }
    }

    window.fpOpenCommandPalette = openCommandPalette;
    window.fpCloseCommandPalette = closeCommandPalette;

    // ---------- ATALHOS DE TECLADO GLOBAIS ----------
    function closeAllModalsOnEsc() {
        const palette = document.getElementById('fp-command-palette');
        if (palette && !palette.classList.contains('hidden')) {
            closeCommandPalette();
            return;
        }
        const modalIds = [
            'receipt-modal',
            'budget-modal',
            'confirm-delete-modal',
            'full-report-modal',
            'debtor-modal',
            'category-modal',
            'add-category-modal',
            'trash-modal',
            'account-trash-modal',
            'expenses-trash-modal',
        ];
        modalIds.forEach((id) => {
            const el = document.getElementById(id);
            if (el && !el.classList.contains('hidden')) {
                el.classList.add('hidden');
            }
        });
    }

    document.addEventListener('keydown', (e) => {
        const target = e.target;
        const isTyping = target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable);

        // Ctrl+K / Cmd+K — Command Palette
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            const modal = document.getElementById('fp-command-palette');
            if (modal && !modal.classList.contains('hidden')) {
                closeCommandPalette();
            } else {
                openCommandPalette();
            }
            return;
        }

        // Navegação dentro do Command Palette
        const palette = document.getElementById('fp-command-palette');
        if (palette && !palette.classList.contains('hidden')) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                cmdSelectedIdx = (cmdSelectedIdx + 1) % Math.max(cmdFilteredItems.length, 1);
                renderCommandList(document.getElementById('fp-cmd-input')?.value || '');
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                cmdSelectedIdx = (cmdSelectedIdx - 1 + Math.max(cmdFilteredItems.length, 1)) % Math.max(cmdFilteredItems.length, 1);
                renderCommandList(document.getElementById('fp-cmd-input')?.value || '');
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                executeCommand(cmdSelectedIdx);
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                closeCommandPalette();
                return;
            }
            return;
        }

        if (e.key === 'Escape') {
            closeAllModalsOnEsc();
            return;
        }

        if (isTyping) return;

        // Alt+P — Privacidade
        if (e.altKey && e.key.toLowerCase() === 'p') {
            e.preventDefault();
            window.FinanceiroTheme && window.FinanceiroTheme.togglePrivacy();
        }
        // Alt+T — Alternar Tema
        if (e.altKey && e.key.toLowerCase() === 't') {
            e.preventDefault();
            window.FinanceiroTheme && window.FinanceiroTheme.cycle();
        }
        // Alt+S — Sidebar compacta
        if (e.altKey && e.key.toLowerCase() === 's') {
            e.preventDefault();
            window.FinanceiroTheme && window.FinanceiroTheme.toggleSidebar();
        }
    });

    // ---------- INICIALIZAÇÃO ----------
    document.addEventListener('DOMContentLoaded', () => {
        initMoneyObserver();

        // Listeners do Command Palette
        const cmdInput = document.getElementById('fp-cmd-input');
        const cmdOverlay = document.getElementById('fp-command-palette');
        if (cmdInput) {
            cmdInput.addEventListener('input', (e) => {
                cmdSelectedIdx = 0;
                renderCommandList(e.target.value);
            });
        }
        if (cmdOverlay) {
            cmdOverlay.addEventListener('click', (e) => {
                if (e.target === cmdOverlay) closeCommandPalette();
            });
        }

        // Scroll-to-Top button
        const scrollBtn = document.getElementById('fp-scroll-top-btn');
        if (scrollBtn) {
            window.addEventListener('scroll', () => {
                const show = window.scrollY > 320;
                scrollBtn.classList.toggle('opacity-0', !show);
                scrollBtn.classList.toggle('pointer-events-none', !show);
            }, { passive: true });
            scrollBtn.addEventListener('click', () => {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }
    });
})();

// ============================================================================
// CARTÃO DE STATUS DO ÚLTIMO BACKUP
// ============================================================================
(function () {
    function parseFromFileName(name) {
        // backup-financeiro-10-12-2026-15_57.tar.gz
        const m = /(\d{2})-(\d{2})-(\d{4})-(\d{2})_(\d{2})/.exec(name || '');
        if (!m) return null;
        return new Date(+m[3], +m[2] - 1, +m[1], +m[4], +m[5]);
    }

    function relativeTime(date) {
        const diff = Math.max(0, Date.now() - date.getTime());
        const min = Math.floor(diff / 60000);
        if (min < 1) return 'agora mesmo';
        if (min < 60) return `há ${min} min`;
        const h = Math.floor(min / 60);
        if (h < 24) return `há ${h} ${h === 1 ? 'hora' : 'horas'}`;
        const d = Math.floor(h / 24);
        if (d < 30) return `há ${d} ${d === 1 ? 'dia' : 'dias'}`;
        const mo = Math.floor(d / 30);
        return `há ${mo} ${mo === 1 ? 'mês' : 'meses'}`;
    }

    function setText(id, v) { const el = document.getElementById(id); if (el) el.textContent = v; }

    window.fpRenderBackupStatus = function (info) {
        const card = document.getElementById('backup-status-card');
        if (!card) return;
        const badge = document.getElementById('backup-status-badge');
        const state = info.state || 'loading';

        if (state === 'loading') {
            card.dataset.state = 'loading';
            badge.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Verificando';
            return;
        }

        if (state === 'none') {
            card.dataset.state = 'none';
            badge.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Sem backup';
            setText('backup-status-file', 'Nenhum backup encontrado no servidor.');
            setText('backup-status-size', '—');
            setText('backup-status-date', '—');
            setText('backup-status-ago', '—');
            card.dataset.fileName = '';
            return;
        }

        let date = info.createdAt ? new Date(String(info.createdAt).replace(' ', 'T')) : null;
        if (!date || isNaN(date)) date = parseFromFileName(info.fileName);

        // Backup com mais de 7 dias fica em alerta (âmbar)
        const ageDays = date ? (Date.now() - date.getTime()) / 86400000 : 0;
        const stale = date && ageDays > 7;

        card.dataset.state = stale ? 'stale' : 'ok';
        badge.innerHTML = stale
            ? '<i class="fa-solid fa-hourglass-half"></i> Desatualizado'
            : '<i class="fa-solid fa-circle-check"></i> Protegido';

        const fileEl = document.getElementById('backup-status-file');
        if (fileEl) { fileEl.textContent = info.fileName || '—'; fileEl.title = info.fileName || ''; }
        setText('backup-status-size', info.size || '—');
        setText('backup-status-date', date
            ? date.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
            : '—');
        setText('backup-status-ago', date ? relativeTime(date) : '—');
        card.dataset.fileName = info.fileName || '';

        if (info.justCreated) {
            card.classList.remove('is-flash');
            void card.offsetWidth; // reinicia a animação
            card.classList.add('is-flash');
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('backup-copy-name-btn')?.addEventListener('click', async () => {
            const name = document.getElementById('backup-status-card')?.dataset.fileName;
            if (!name) return;
            try { await navigator.clipboard.writeText(name); } catch (e) { return; }
            const icon = document.querySelector('#backup-copy-name-btn i');
            if (icon) {
                icon.className = 'fa-solid fa-check';
                setTimeout(() => { icon.className = 'fa-regular fa-copy'; }, 1500);
            }
        });
        // Atualiza o "há X" a cada minuto sem nova requisição
        setInterval(() => {
            const card = document.getElementById('backup-status-card');
            if (!card || !['ok', 'stale'].includes(card.dataset.state)) return;
            const d = parseFromFileName(card.dataset.fileName);
            const dateTxt = document.getElementById('backup-status-date')?.textContent || '';
            const m = /(\d{2})\/(\d{2})\/(\d{4}),? (\d{2}):(\d{2})/.exec(dateTxt);
            const date = m ? new Date(+m[3], +m[2] - 1, +m[1], +m[4], +m[5]) : d;
            if (date) setText('backup-status-ago', relativeTime(date));
        }, 60000);
    });
})();
