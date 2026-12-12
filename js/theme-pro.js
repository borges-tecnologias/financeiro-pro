/* ============================================================================
   FINANCEIRO PRO — CONTROLADOR MULTI-TEMA (BRANCO / ATUAL / DARK)
   + Sincronização automática de gráficos Chart.js e preferências do usuário
   ============================================================================ */

(function () {
    const THEME_KEY = 'financeiro_theme';
    const PRIVACY_KEY = 'financeiro_privacy_mode';
    const SIDEBAR_KEY = 'financeiro_sidebar_collapsed';
    const VALID_THEMES = ['light', 'default', 'dark'];

    function getSavedTheme() {
        try {
            const saved = localStorage.getItem(THEME_KEY);
            if (saved && VALID_THEMES.includes(saved)) return saved;
            // Migração suave da chave legada 'theme'
            const legacy = localStorage.getItem('theme');
            if (legacy === 'light') return 'light';
            if (legacy === 'dark') return 'default';
        } catch (e) {}
        return 'default';
    }

    function applyTheme(theme, persist = true) {
        const nextTheme = VALID_THEMES.includes(theme) ? theme : 'default';
        const html = document.documentElement;
        html.setAttribute('data-theme', nextTheme);

        // Mantém compatibilidade com classes antigas (.dark)
        if (nextTheme === 'light') {
            html.classList.remove('dark');
        } else {
            html.classList.add('dark');
        }

        if (persist) {
            try {
                localStorage.setItem(THEME_KEY, nextTheme);
                localStorage.setItem('theme', nextTheme === 'light' ? 'light' : 'dark');
            } catch (e) {}
        }

        // Atualiza botões do seletor de tema em toda a página
        document.querySelectorAll('[data-theme-choice]').forEach((btn) => {
            const isActive = btn.getAttribute('data-theme-choice') === nextTheme;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });

        // Atualiza meta theme-color para PWA/mobile
        let metaTheme = document.querySelector('meta[name="theme-color"]');
        if (!metaTheme) {
            metaTheme = document.createElement('meta');
            metaTheme.name = 'theme-color';
            document.head.appendChild(metaTheme);
        }
        const metaColors = { light: '#ffffff', default: '#111827', dark: '#07080b' };
        metaTheme.content = metaColors[nextTheme] || '#111827';

        // Notifica componentes (como gráficos Chart.js)
        window.dispatchEvent(new CustomEvent('fp:themechange', { detail: { theme: nextTheme } }));
        updateChartJsThemes();
    }

    function getChartPalette() {
        const style = getComputedStyle(document.documentElement);
        return {
            text: (style.getPropertyValue('--fp-chart-text') || '#cbd5e1').trim(),
            muted: (style.getPropertyValue('--fp-chart-muted') || '#94a3b8').trim(),
            grid: (style.getPropertyValue('--fp-chart-grid') || 'rgba(71,85,105,0.45)').trim(),
            border: (style.getPropertyValue('--fp-chart-border') || '#1f2937').trim(),
            tooltipBg: (style.getPropertyValue('--fp-chart-tooltip-bg') || '#0f172a').trim(),
            tooltipText: (style.getPropertyValue('--fp-chart-tooltip-text') || '#f8fafc').trim(),
            tooltipBorder: (style.getPropertyValue('--fp-chart-tooltip-border') || '#334155').trim(),
        };
    }

    function updateChartJsThemes() {
        if (typeof Chart === 'undefined') return;
        const p = getChartPalette();

        Chart.defaults.color = p.muted;
        Chart.defaults.borderColor = p.grid;

        const instances = Chart.instances ? Object.values(Chart.instances) : [];
        instances.forEach((chart) => {
            if (!chart || !chart.options) return;
            if (chart.options.plugins) {
                if (chart.options.plugins.legend && chart.options.plugins.legend.labels) {
                    chart.options.plugins.legend.labels.color = p.text;
                }
                if (chart.options.plugins.tooltip) {
                    chart.options.plugins.tooltip.backgroundColor = p.tooltipBg;
                    chart.options.plugins.tooltip.titleColor = p.tooltipText;
                    chart.options.plugins.tooltip.bodyColor = p.tooltipText;
                    chart.options.plugins.tooltip.borderColor = p.tooltipBorder;
                }
            }
            if (chart.options.scales) {
                Object.values(chart.options.scales).forEach((scale) => {
                    if (scale.ticks) scale.ticks.color = p.muted;
                    if (scale.grid) scale.grid.color = p.grid;
                });
            }
            if (chart.config && chart.config.type === 'doughnut' && chart.data && chart.data.datasets) {
                chart.data.datasets.forEach((ds) => {
                    ds.borderColor = p.border;
                });
            }
            try {
                chart.update('none');
            } catch (e) {}
        });
    }

    function setPrivacyMode(enabled, persist = true) {
        const active = !!enabled;
        document.body && document.body.classList.toggle('fp-privacy-mode', active);
        if (persist) {
            try {
                localStorage.setItem(PRIVACY_KEY, active ? '1' : '0');
            } catch (e) {}
        }
        const btn = document.getElementById('fp-privacy-toggle');
        if (btn) {
            btn.classList.toggle('is-active', active);
            btn.title = active ? 'Mostrar valores (Alt+P)' : 'Ocultar valores (Alt+P)';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = active ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
            }
        }
    }

    function togglePrivacyMode() {
        const isCurrentlyActive = document.body && document.body.classList.contains('fp-privacy-mode');
        setPrivacyMode(!isCurrentlyActive, true);
    }

    function setSidebarCollapsed(collapsed, persist = true) {
        const active = !!collapsed;
        document.body && document.body.classList.toggle('fp-sidebar-collapsed', active);
        if (persist) {
            try {
                localStorage.setItem(SIDEBAR_KEY, active ? '1' : '0');
            } catch (e) {}
        }
    }

    function toggleSidebarCollapse() {
        const isCollapsed = document.body && document.body.classList.contains('fp-sidebar-collapsed');
        setSidebarCollapsed(!isCollapsed, true);
    }

    // Aplica o tema imediatamente antes do primeiro paint (evita flash!)
    applyTheme(getSavedTheme(), false);

    // Restaura privacidade e sidebar assim que o DOM estiver pronto
    document.addEventListener('DOMContentLoaded', () => {
        applyTheme(getSavedTheme(), false);
        try {
            if (localStorage.getItem(PRIVACY_KEY) === '1') {
                setPrivacyMode(true, false);
            }
            if (localStorage.getItem(SIDEBAR_KEY) === '1') {
                setSidebarCollapsed(true, false);
            }
        } catch (e) {}
    });

    // API Global
    window.FinanceiroTheme = {
        set: (theme) => applyTheme(theme, true),
        get: () => document.documentElement.getAttribute('data-theme') || getSavedTheme(),
        cycle: () => {
            const cur = window.FinanceiroTheme.get();
            const next = VALID_THEMES[(VALID_THEMES.indexOf(cur) + 1) % VALID_THEMES.length];
            applyTheme(next, true);
            return next;
        },
        getChartPalette,
        updateCharts: updateChartJsThemes,
        togglePrivacy: togglePrivacyMode,
        setPrivacy: setPrivacyMode,
        toggleSidebar: toggleSidebarCollapse,
    };

    // Compatibilidade com chamadas legadas toggleTheme()
    window.toggleTheme = function () {
        return window.FinanceiroTheme.cycle();
    };
})();
