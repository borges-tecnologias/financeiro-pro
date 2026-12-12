/* ============================================================================
   FINANCEIRO PRO — ADAPTADORES EXECUTIVOS DE EXPORTAÇÃO POR MÓDULO
   Conecta os 10 módulos de dados ao motor ExportPro (PDF, ExcelJS, Imagem HD)
   ============================================================================ */

(function () {
    function getTxt(id, fallback = 'R$ 0,00') {
        const el = document.getElementById(id);
        return el ? el.textContent.trim() : fallback;
    }

    function ensureReady() {
        if (!window.ExportPro) {
            if (typeof window.showToast === 'function') window.showToast('Motor de exportação carregando...', 'error');
            return false;
        }
        return true;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. FATURAS
    // ─────────────────────────────────────────────────────────────────────────
    async function exportFaturas(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="invoices"] .max-w-7xl',
                title: 'Relatório Executivo de Faturas',
                subtitle: 'Controle mensal de boletos, contas recorrentes e vencimentos',
                month, year,
                fileName: `Faturas_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.invoices || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhuma fatura filtrada para exportar.', 'error');
            return;
        }

        let totalGeral = 0, totalPago = 0, totalPend = 0, totalVenc = 0;
        list.forEach((inv) => {
            const val = inv.devedor !== 'Ignorar' ? EP.parseBRL(inv.amount) : 0;
            totalGeral += val;
            const st = String(inv.status || '').toLowerCase();
            if (st === 'pago') totalPago += val;
            else if (st === 'vencido') totalVenc += val;
            else totalPend += val;
        });

        const kpis = [
            { label: 'Total Filtrado', value: EP.fmtBRL(totalGeral), sub: `${list.length} faturas`, accent: 'indigo' },
            { label: 'Total Pago', value: EP.fmtBRL(totalPago), sub: 'Quitado', accent: 'green' },
            { label: 'Pendente / Vencendo', value: EP.fmtBRL(totalPend), sub: 'Em aberto', accent: 'amber' },
            { label: 'Total Vencido', value: EP.fmtBRL(totalVenc), sub: 'Em atraso', accent: 'red' },
        ];

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Relatório Executivo de Faturas',
                subtitle: 'Demonstrativo detalhado de contas, vencimentos, responsáveis e situação de pagamento',
                month, year,
                fileName: `Faturas_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Relação de Faturas do Período',
                    sectionRight: `${list.length} lançamentos`,
                    head: ['FORNECEDOR', 'DEVEDOR', 'VENCIMENTO', 'PAGAMENTO', 'STATUS', 'VALOR'],
                    body: list.map((inv) => [
                        inv.vendor || '-',
                        inv.devedor || 'Definir',
                        EP.fmtDate(inv.invoice_date),
                        inv.payment_date ? EP.fmtDate(inv.payment_date) : '-',
                        EP.normalizeStatus(inv.status),
                        EP.fmtBRL(inv.amount)
                    ]),
                    debtorCol: 1,
                    statusCol: 4,
                    amountCols: [5],
                    columnStyles: {
                        0: { cellWidth: 'auto' },
                        1: { cellWidth: 30, halign: 'center' },
                        2: { cellWidth: 28, halign: 'center' },
                        3: { cellWidth: 28, halign: 'center' },
                        4: { cellWidth: 28, halign: 'center' },
                        5: { cellWidth: 36, halign: 'right' }
                    },
                    totalRow: [`${list.length} faturas listadas`, '', '', '', 'TOTAL GERAL (VÁLIDO)', EP.fmtBRL(totalGeral)]
                }]
            });
        }

        if (format === 'excel') {
            const validList = list.filter((i) => i.devedor !== 'Ignorar');
            return EP.excel({
                title: 'Relatório Executivo de Faturas',
                sheetName: '📋 Faturas',
                month, year,
                fileName: `Faturas_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: totalGeral,
                columns: [
                    { header: 'Fornecedor', key: 'vendor', width: 44, bold: true },
                    { header: 'Devedor', key: 'devedor', width: 18, type: 'debtor' },
                    { header: 'Vencimento', key: 'invoice_date', width: 16, type: 'date' },
                    { header: 'Pagamento', key: 'payment_date', width: 16, type: 'date' },
                    { header: 'Status', key: 'status', width: 18, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: list,
                summaryTables: [
                    {
                        title: 'Resumo por Status de Pagamento',
                        labelHeader: 'Status',
                        items: EP.buildGroupSummary(validList, (i) => EP.normalizeStatus(i.status), (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Devedor / Responsável',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(validList, (i) => i.devedor || 'Sem Devedor', (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. CARTÕES DE CRÉDITO
    // ─────────────────────────────────────────────────────────────────────────
    async function exportCartoes(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('cards-year-select')?.value || S.year;
        const month = S.month;
        const cardSel = document.getElementById('card-selector');
        const cardName = (cardSel && cardSel.selectedIndex >= 0) ? cardSel.options[cardSel.selectedIndex].text : 'Todos os Cartões';

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="cards"] .max-w-7xl',
                title: `Fatura de Cartão — ${cardName}`,
                subtitle: 'Demonstrativo analítico de compras, categorias, parcelamentos e divisão por responsável',
                month, year,
                fileName: `Cartoes_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.cardTransactions || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhuma transação de cartão para exportar.', 'error');
            return;
        }

        const cards = S.cards || [];
        const resolveCardName = (t) => {
            if (t.card_id) {
                const c = cards.find((x) => x.id == t.card_id);
                if (c) return `${c.bank_name} (${c.card_brand})`;
            }
            return cardName.toLowerCase().includes('todos') ? 'Diversos' : cardName;
        };

        const totalValid = list.reduce((s, t) => t.devedor !== 'Ignorar' ? s + EP.parseBRL(t.amount) : s, 0);
        const kpis = [
            { label: 'Israel', value: getTxt('total-israel'), accent: 'green' },
            { label: 'Denise', value: getTxt('total-denise'), accent: 'pink' },
            { label: 'Família', value: getTxt('total-familia'), accent: 'blue' },
            { label: 'Total Fatura', value: getTxt('total-geral', EP.fmtBRL(totalValid)), sub: `${list.length} compras`, accent: 'indigo' },
        ];

        const mapped = list.map((t) => ({
            card: resolveCardName(t),
            date: t.transaction_date,
            establishment: t.establishment || '-',
            category: t.category_name || t.categoria || 'Sem Categoria',
            description: t.description || '-',
            devedor: t.devedor || 'Definir',
            details: t.details || 'À vista',
            amount: EP.parseBRL(t.amount)
        }));

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: `Fatura de Cartão — ${cardName}`,
                subtitle: 'Demonstrativo detalhado de transações, categorias, parcelas e responsáveis',
                month, year,
                fileName: `Cartao_${cardName.replace(/[^\w]+/g, '_')}_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Lançamentos da Fatura',
                    sectionRight: `${mapped.length} transações`,
                    head: ['CARTÃO', 'DATA', 'ESTABELECIMENTO', 'CATEGORIA', 'DESCRIÇÃO', 'DEVEDOR', 'PARCELA', 'VALOR'],
                    body: mapped.map((m) => [
                        m.card,
                        EP.fmtDate(m.date),
                        m.establishment,
                        m.category,
                        m.description,
                        m.devedor,
                        m.details,
                        EP.fmtBRL(m.amount)
                    ]),
                    debtorCol: 5,
                    amountCols: [7],
                    fontSize: 7.8,
                    columnStyles: {
                        0: { cellWidth: 34 },
                        1: { cellWidth: 20, halign: 'center' },
                        2: { cellWidth: 'auto' },
                        3: { cellWidth: 28 },
                        4: { cellWidth: 36 },
                        5: { cellWidth: 22, halign: 'center' },
                        6: { cellWidth: 18, halign: 'center' },
                        7: { cellWidth: 28, halign: 'right' }
                    },
                    totalRow: [`${mapped.length} compras`, '', '', '', '', '', 'TOTAL DA FATURA', getTxt('transactions-total-footer', EP.fmtBRL(totalValid))]
                }]
            });
        }

        if (format === 'excel') {
            const validMapped = mapped.filter((m) => m.devedor !== 'Ignorar');
            return EP.excel({
                title: `Relatório de Cartão — ${cardName}`,
                sheetName: '💳 Transações',
                month, year,
                fileName: `Cartao_${cardName.replace(/[^\w]+/g, '_')}_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: totalValid,
                columns: [
                    { header: 'Cartão', key: 'card', width: 26 },
                    { header: 'Data', key: 'date', width: 14, type: 'date' },
                    { header: 'Estabelecimento', key: 'establishment', width: 42, bold: true },
                    { header: 'Categoria', key: 'category', width: 22 },
                    { header: 'Descrição', key: 'description', width: 28 },
                    { header: 'Devedor', key: 'devedor', width: 16, type: 'debtor' },
                    { header: 'Parcela', key: 'details', width: 13, type: 'center' },
                    { header: 'Valor (R$)', key: 'amount', width: 18, type: 'currency' },
                ],
                rows: mapped,
                summaryTables: [
                    {
                        title: 'Resumo por Devedor',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(validMapped, (i) => i.devedor, (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Categoria',
                        labelHeader: 'Categoria',
                        items: EP.buildGroupSummary(validMapped, (i) => i.category, (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Cartão',
                        labelHeader: 'Cartão',
                        items: EP.buildGroupSummary(validMapped, (i) => i.card, (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. CONTA CORRENTE
    // ─────────────────────────────────────────────────────────────────────────
    async function exportConta(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('account-year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="account"] .max-w-7xl',
                title: 'Extrato Executivo — Conta Corrente',
                subtitle: 'Movimentações, débitos em conta, categorias e rateio por responsável',
                month, year,
                fileName: `Conta_Corrente_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.accountTransactions || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhum lançamento de conta para exportar.', 'error');
            return;
        }

        const totalValid = list.reduce((s, t) => t.devedor !== 'Ignorar' ? s + EP.parseBRL(t.amount) : s, 0);
        const kpis = [
            { label: 'Israel', value: getTxt('account-total-israel'), accent: 'green' },
            { label: 'Denise', value: getTxt('account-total-denise'), accent: 'pink' },
            { label: 'Família', value: getTxt('account-total-familia'), accent: 'blue' },
            { label: 'Total Conta', value: getTxt('account-total-geral', EP.fmtBRL(totalValid)), sub: `${list.length} itens`, accent: 'indigo' },
        ];

        const mapped = list.map((t) => ({
            date: t.transaction_date,
            establishment: t.establishment || '-',
            category: t.category_name || 'Sem Categoria',
            devedor: t.devedor || 'Definir',
            status: t.status || 'pendente',
            amount: EP.parseBRL(t.amount)
        }));

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Extrato Executivo — Conta Corrente',
                subtitle: 'Lançamentos de débito em conta, categorização e status de liquidação',
                month, year,
                fileName: `Conta_Corrente_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Movimentações da Conta Corrente',
                    sectionRight: `${mapped.length} lançamentos`,
                    head: ['DATA', 'ESTABELECIMENTO / DESCRIÇÃO', 'CATEGORIA', 'DEVEDOR', 'STATUS', 'VALOR'],
                    body: mapped.map((m) => [
                        EP.fmtDate(m.date),
                        m.establishment,
                        m.category,
                        m.devedor,
                        EP.normalizeStatus(m.status),
                        EP.fmtBRL(m.amount)
                    ]),
                    debtorCol: 3,
                    statusCol: 4,
                    amountCols: [5],
                    columnStyles: {
                        0: { cellWidth: 26, halign: 'center' },
                        1: { cellWidth: 'auto' },
                        2: { cellWidth: 38 },
                        3: { cellWidth: 28, halign: 'center' },
                        4: { cellWidth: 28, halign: 'center' },
                        5: { cellWidth: 34, halign: 'right' }
                    },
                    totalRow: [`${mapped.length} lançamentos`, '', '', '', 'TOTAL CONTA', EP.fmtBRL(totalValid)]
                }]
            });
        }

        if (format === 'excel') {
            const valid = mapped.filter((m) => m.devedor !== 'Ignorar');
            return EP.excel({
                title: 'Extrato Executivo — Conta Corrente',
                sheetName: '🏦 Conta Corrente',
                month, year,
                fileName: `Conta_Corrente_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: totalValid,
                columns: [
                    { header: 'Data', key: 'date', width: 15, type: 'date' },
                    { header: 'Estabelecimento', key: 'establishment', width: 46, bold: true },
                    { header: 'Categoria', key: 'category', width: 24 },
                    { header: 'Devedor', key: 'devedor', width: 18, type: 'debtor' },
                    { header: 'Status', key: 'status', width: 16, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: mapped,
                summaryTables: [
                    {
                        title: 'Resumo por Responsável',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(valid, (i) => i.devedor, (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Categoria',
                        labelHeader: 'Categoria',
                        items: EP.buildGroupSummary(valid, (i) => i.category, (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Status',
                        labelHeader: 'Status',
                        items: EP.buildGroupSummary(valid, (i) => EP.normalizeStatus(i.status), (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. RECEITAS
    // ─────────────────────────────────────────────────────────────────────────
    async function exportReceitas(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('receitas-year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="revenues"] .max-w-7xl',
                title: 'Demonstrativo Executivo de Receitas',
                subtitle: 'Entradas financeiras, salários e recebimentos previstos no período',
                month, year,
                fileName: `Receitas_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.revenues || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhuma receita filtrada para exportar.', 'error');
            return;
        }

        let totRec = 0, totPend = 0, totSal = 0, totGeral = 0;
        list.forEach((r) => {
            const v = EP.parseBRL(r.amount);
            totGeral += v;
            if (String(r.status || '').toLowerCase() === 'recebido') totRec += v;
            else totPend += v;
            if (r.is_salary == 1) totSal += v;
        });

        const kpis = [
            { label: 'Total Recebido', value: EP.fmtBRL(totRec), accent: 'green' },
            { label: 'A Receber', value: EP.fmtBRL(totPend), accent: 'amber' },
            { label: 'Salários', value: EP.fmtBRL(totSal), accent: 'blue' },
            { label: 'Total Geral', value: EP.fmtBRL(totGeral), sub: `${list.length} entradas`, accent: 'emerald' },
        ];

        const mapped = list.map((r) => ({
            date: r.transaction_date,
            establishment: r.establishment || '-',
            type: r.is_salary == 1 ? 'Salário' : 'Receita Extra',
            debtor: r.debtor || 'Definir',
            status: r.status || 'a receber',
            amount: EP.parseBRL(r.amount)
        }));

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Demonstrativo Executivo de Receitas',
                subtitle: 'Relação de salários, rendimentos extras e status de recebimento',
                month, year,
                fileName: `Receitas_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Entradas Financeiras do Mês',
                    sectionRight: `${mapped.length} lançamentos`,
                    head: ['DATA', 'DESCRIÇÃO', 'NATUREZA', 'RECEBEDOR', 'STATUS', 'VALOR'],
                    body: mapped.map((m) => [
                        EP.fmtDate(m.date),
                        m.establishment,
                        m.type,
                        m.debtor,
                        EP.normalizeStatus(m.status),
                        EP.fmtBRL(m.amount)
                    ]),
                    debtorCol: 3,
                    statusCol: 4,
                    amountCols: [5],
                    columnStyles: {
                        0: { cellWidth: 26, halign: 'center' },
                        1: { cellWidth: 'auto' },
                        2: { cellWidth: 32, halign: 'center' },
                        3: { cellWidth: 30, halign: 'center' },
                        4: { cellWidth: 28, halign: 'center' },
                        5: { cellWidth: 36, halign: 'right' }
                    },
                    totalRow: [`${mapped.length} entradas`, '', '', '', 'TOTAL DE RECEITAS', EP.fmtBRL(totGeral)]
                }]
            });
        }

        if (format === 'excel') {
            return EP.excel({
                title: 'Demonstrativo Executivo de Receitas',
                sheetName: '📈 Receitas',
                month, year,
                fileName: `Receitas_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                columns: [
                    { header: 'Data', key: 'date', width: 15, type: 'date' },
                    { header: 'Descrição', key: 'establishment', width: 44, bold: true },
                    { header: 'Natureza', key: 'type', width: 18, type: 'center' },
                    { header: 'Recebedor', key: 'debtor', width: 18, type: 'debtor' },
                    { header: 'Status', key: 'status', width: 16, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: mapped,
                summaryTables: [
                    {
                        title: 'Receitas por Recebedor',
                        labelHeader: 'Recebedor',
                        items: EP.buildGroupSummary(mapped, (i) => i.debtor, (i) => i.amount)
                    },
                    {
                        title: 'Receitas por Natureza',
                        labelHeader: 'Tipo',
                        items: EP.buildGroupSummary(mapped, (i) => i.type, (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. DESPESAS
    // ─────────────────────────────────────────────────────────────────────────
    async function exportDespesas(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('despesas-year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="expenses"] .max-w-7xl',
                title: 'Relatório Executivo de Despesas',
                subtitle: 'Controle analítico de gastos avulsos, categorias e rateio familiar',
                month, year,
                fileName: `Despesas_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.expenses || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhuma despesa filtrada para exportar.', 'error');
            return;
        }

        const totalGeral = list.reduce((s, e) => e.debtor !== 'Ignorar' ? s + EP.parseBRL(e.amount) : s, 0);
        const kpis = [
            { label: 'Israel', value: getTxt('expenses-total-israel'), accent: 'green' },
            { label: 'Denise', value: getTxt('expenses-total-denise'), accent: 'pink' },
            { label: 'Família', value: getTxt('expenses-total-familia'), accent: 'blue' },
            { label: 'Total Despesas', value: getTxt('expenses-total-geral', EP.fmtBRL(totalGeral)), sub: `${list.length} itens`, accent: 'red' },
        ];

        const mapped = list.map((e) => ({
            date: e.transaction_date,
            debtor: e.debtor || 'Definir',
            category: e.category_name || 'Sem Categoria',
            establishment: e.establishment || '-',
            status: e.status || 'pendente',
            amount: EP.parseBRL(e.amount)
        }));

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Relatório Executivo de Despesas',
                subtitle: 'Detalhamento de despesas por categoria, responsável e situação de pagamento',
                month, year,
                fileName: `Despesas_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Despesas Registradas no Período',
                    sectionRight: `${mapped.length} lançamentos`,
                    head: ['DATA', 'DEVEDOR', 'CATEGORIA', 'DESCRIÇÃO', 'STATUS', 'VALOR'],
                    body: mapped.map((m) => [
                        EP.fmtDate(m.date),
                        m.debtor,
                        m.category,
                        m.establishment,
                        EP.normalizeStatus(m.status),
                        EP.fmtBRL(m.amount)
                    ]),
                    debtorCol: 1,
                    statusCol: 4,
                    amountCols: [5],
                    columnStyles: {
                        0: { cellWidth: 25, halign: 'center' },
                        1: { cellWidth: 28, halign: 'center' },
                        2: { cellWidth: 38 },
                        3: { cellWidth: 'auto' },
                        4: { cellWidth: 28, halign: 'center' },
                        5: { cellWidth: 34, halign: 'right' }
                    },
                    totalRow: [`${mapped.length} despesas`, '', '', '', 'TOTAL DE DESPESAS', EP.fmtBRL(totalGeral)]
                }]
            });
        }

        if (format === 'excel') {
            const valid = mapped.filter((m) => m.debtor !== 'Ignorar');
            return EP.excel({
                title: 'Relatório Executivo de Despesas',
                sheetName: '💸 Despesas',
                month, year,
                fileName: `Despesas_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: totalGeral,
                columns: [
                    { header: 'Data', key: 'date', width: 15, type: 'date' },
                    { header: 'Devedor', key: 'debtor', width: 18, type: 'debtor' },
                    { header: 'Categoria', key: 'category', width: 24 },
                    { header: 'Descrição', key: 'establishment', width: 46, bold: true },
                    { header: 'Status', key: 'status', width: 16, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: mapped,
                summaryTables: [
                    {
                        title: 'Despesas por Responsável',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(valid, (i) => i.debtor, (i) => i.amount)
                    },
                    {
                        title: 'Despesas por Categoria',
                        labelHeader: 'Categoria',
                        items: EP.buildGroupSummary(valid, (i) => i.category, (i) => i.amount)
                    },
                    {
                        title: 'Despesas por Status',
                        labelHeader: 'Status',
                        items: EP.buildGroupSummary(valid, (i) => EP.normalizeStatus(i.status), (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. EMPRÉSTIMOS
    // ─────────────────────────────────────────────────────────────────────────
    async function exportEmprestimos(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('loans-year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="loans"] .max-w-7xl',
                title: 'Controle Executivo de Empréstimos',
                subtitle: 'Registro pessoal de valores emprestados, tomados, vencimentos e quitações',
                month, year,
                fileName: `Emprestimos_${EP.getFileStamp(month, year)}.png`
            });
        }

        const list = S.loans || [];
        if (list.length === 0) {
            window.showToast && window.showToast('Nenhum empréstimo filtrado para exportar.', 'error');
            return;
        }

        let totAtivo = 0, totPago = 0, totAtraso = 0, totGeral = 0;
        list.forEach((l) => {
            const v = EP.parseBRL(l.amount);
            totGeral += v;
            const st = String(l.status || '').toLowerCase();
            if (st === 'pago') totPago += v;
            else if (st === 'atrasado') totAtraso += v;
            else totAtivo += v;
        });

        const kpis = [
            { label: 'Em Aberto (Ativos)', value: EP.fmtBRL(totAtivo), accent: 'blue' },
            { label: 'Quitados (Pagos)', value: EP.fmtBRL(totPago), accent: 'green' },
            { label: 'Em Atraso', value: EP.fmtBRL(totAtraso), accent: 'red' },
            { label: 'Volume Total', value: EP.fmtBRL(totGeral), sub: `${list.length} contratos`, accent: 'indigo' },
        ];

        const mapped = list.map((l) => ({
            loan_date: l.loan_date,
            description: l.description || '-',
            lender: l.lender || '-',
            borrower: l.borrower || '-',
            due_date: l.due_date,
            status: l.status || 'ativo',
            amount: EP.parseBRL(l.amount)
        }));

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Controle Executivo de Empréstimos',
                subtitle: 'Relação de valores emprestados (credor), tomados (devedor), prazos e status',
                month, year,
                fileName: `Emprestimos_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Contratos e Empréstimos Pessoais',
                    sectionRight: `${mapped.length} registros`,
                    head: ['DATA', 'DESCRIÇÃO', 'QUEM EMPRESTOU', 'QUEM PEGOU', 'VENCIMENTO', 'STATUS', 'VALOR'],
                    body: mapped.map((m) => [
                        EP.fmtDate(m.loan_date),
                        m.description,
                        m.lender,
                        m.borrower,
                        EP.fmtDate(m.due_date),
                        EP.normalizeStatus(m.status),
                        EP.fmtBRL(m.amount)
                    ]),
                    statusCol: 5,
                    amountCols: [6],
                    columnStyles: {
                        0: { cellWidth: 24, halign: 'center' },
                        1: { cellWidth: 'auto' },
                        2: { cellWidth: 34, halign: 'center' },
                        3: { cellWidth: 34, halign: 'center' },
                        4: { cellWidth: 26, halign: 'center' },
                        5: { cellWidth: 26, halign: 'center' },
                        6: { cellWidth: 34, halign: 'right' }
                    },
                    totalRow: [`${mapped.length} registros`, '', '', '', '', 'TOTAL GERAL', EP.fmtBRL(totGeral)]
                }]
            });
        }

        if (format === 'excel') {
            return EP.excel({
                title: 'Controle Executivo de Empréstimos',
                sheetName: '🤝 Empréstimos',
                month, year,
                fileName: `Emprestimos_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                columns: [
                    { header: 'Data', key: 'loan_date', width: 15, type: 'date' },
                    { header: 'Descrição', key: 'description', width: 42, bold: true },
                    { header: 'Emprestou (Credor)', key: 'lender', width: 22, type: 'center' },
                    { header: 'Pegou Emp. (Tomador)', key: 'borrower', width: 22, type: 'center' },
                    { header: 'Vencimento', key: 'due_date', width: 15, type: 'date' },
                    { header: 'Status', key: 'status', width: 16, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: mapped,
                summaryTables: [
                    {
                        title: 'Resumo por Status',
                        labelHeader: 'Status',
                        items: EP.buildGroupSummary(mapped, (i) => EP.normalizeStatus(i.status), (i) => i.amount)
                    },
                    {
                        title: 'Resumo por Tomador',
                        labelHeader: 'Quem Pegou',
                        items: EP.buildGroupSummary(mapped, (i) => i.borrower, (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 7. ANÁLISE FINANCEIRA (COM GRÁFICOS EMBUTIDOS NO PDF)
    // ─────────────────────────────────────────────────────────────────────────
    async function exportAnalise(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('analytics-year-select')?.value || S.year;
        const month = S.month;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="analytics"] .max-w-7xl',
                title: 'Painel Executivo de Análise Financeira',
                subtitle: 'Visão consolidada de faturas, cartões, metas, tendências e previsão de saldo final',
                month, year,
                fileName: `Analise_Financeira_${EP.getFileStamp(month, year)}.png`
            });
        }

        const data = S.analytics || {};
        if (!data || Object.keys(data).length === 0) {
            window.showToast && window.showToast('Nenhum dado de análise carregado.', 'error');
            return;
        }

        const grandTotal = EP.parseBRL(data.grand_total || 0);
        const totalPaid = EP.parseBRL(data.total_paid || 0);
        const totalPending = EP.parseBRL(data.total_pending || 0) + EP.parseBRL(data.total_upcoming || 0);
        const totalOverdue = EP.parseBRL(data.total_overdue || 0);
        const paidPct = grandTotal > 0 ? Math.round((totalPaid / grandTotal) * 100) : 0;

        const splitEnabled = window.isAnalyticsSplitEnabled === true;
        let valIsrael = EP.parseBRL(data.total_israel || 0);
        let valDenise = EP.parseBRL(data.total_denise || 0);
        let valFamilia = EP.parseBRL(data.total_familia || 0);
        if (splitEnabled) {
            valIsrael += valFamilia / 2;
            valDenise += valFamilia / 2;
            valFamilia = 0;
        }

        const kpis = [
            { label: 'Total Estimado Mês', value: EP.fmtBRL(grandTotal), sub: `${paidPct}% quitado`, accent: 'indigo' },
            { label: 'Total Pago', value: EP.fmtBRL(totalPaid), accent: 'green' },
            { label: 'Pendente / Vencendo', value: EP.fmtBRL(totalPending), accent: 'amber' },
            { label: 'Total Vencido', value: EP.fmtBRL(totalOverdue), accent: 'red' },
        ];

        // Monta linhas de saldo final
        const balanceRows = [];
        let saldoConjunto = 0;
        const halfFamily = EP.parseBRL(data.total_familia || 0) / 2;
        if (data.new_balance_cards) {
            for (const debtor in data.new_balance_cards) {
                if (debtor === 'Família' || debtor === 'Familia') continue;
                const d = data.new_balance_cards[debtor];
                let sal = EP.parseBRL(d.salary);
                let rev = EP.parseBRL(d.revenue);
                let exp = EP.parseBRL(d.expense);
                let inv = EP.parseBRL(d.invoice_and_card_expense);
                let fin = EP.parseBRL(d.final_balance);
                if (debtor === 'Israel' || debtor === 'Denise') {
                    inv += halfFamily;
                    fin -= halfFamily;
                }
                saldoConjunto += fin;
                balanceRows.push([debtor, EP.fmtBRL(sal), EP.fmtBRL(rev), EP.fmtBRL(exp), EP.fmtBRL(inv), EP.fmtBRL(fin)]);
            }
        }

        const sortedCats = [...(data.categories_chart || [])].sort((a, b) => EP.parseBRL(b.total) - EP.parseBRL(a.total));
        const sumCats = sortedCats.reduce((s, c) => s + EP.parseBRL(c.total), 0);

        // Gráficos executivos da análise (mesmos no PDF e no Excel)
        const analiseCharts = [
            {
                kind: 'status', title: 'Situação dos Pagamentos do Mês',
                items: [
                    { label: 'Pago', amount: totalPaid },
                    { label: 'Pendente', amount: EP.parseBRL(data.total_pending) },
                    { label: 'Vencendo', amount: EP.parseBRL(data.total_upcoming) },
                    { label: 'Vencido', amount: totalOverdue },
                ]
            },
            {
                kind: 'ranking', title: 'Gastos por Responsável',
                items: [
                    { label: 'Israel', amount: valIsrael },
                    { label: 'Denise', amount: valDenise },
                    { label: 'Família', amount: valFamilia },
                ]
            },
        ];
        if (sortedCats.length > 0) {
            analiseCharts.push({
                kind: 'ranking', title: 'Ranking de Gastos por Categoria', limit: 10,
                items: sortedCats.map((c) => ({ label: c.name, amount: EP.parseBRL(c.total) }))
            });
        }
        const analiseLive = [
            { title: 'Tendência de Gastos (Últimos 6 Meses)', canvasId: 'categoryTrendChart' },
            { title: 'Evolução Comparativa Ano a Ano', canvasId: 'yearlyComparisonChart' }
        ];

        if (format === 'pdf') {
            const pdfTables = [];

            if (balanceRows.length > 0) {
                pdfTables.push({
                    sectionTitle: 'Previsão de Saldo Final por Pessoa (Com Rateio 50% Família)',
                    sectionRight: `Saldo Conjunto: ${EP.fmtBRL(saldoConjunto)}`,
                    accent: 'purple',
                    head: ['PESSOA', '+ SALÁRIO', '+ OUTRAS RECEITAS', '- DESPESAS GERAIS', '- FATURAS + 50% FAM.', 'SALDO FINAL'],
                    body: balanceRows,
                    debtorCol: 0,
                    amountCols: [1, 2, 3, 4, 5],
                    totalRow: ['', '', '', '', 'SALDO FINAL CONJUNTO', EP.fmtBRL(saldoConjunto)]
                });
            }

            pdfTables.push({
                sectionTitle: 'Distribuição por Responsável e Situação',
                accent: 'indigo',
                head: ['INDICADOR / RESPONSÁVEL', 'TIPO', 'SITUAÇÃO', 'VALOR CONSOLIDADO'],
                body: [
                    ['Gastos — Israel', 'Responsável', splitEnabled ? 'Com 50% Família' : 'Individual', EP.fmtBRL(valIsrael)],
                    ['Gastos — Denise', 'Responsável', splitEnabled ? 'Com 50% Família' : 'Individual', EP.fmtBRL(valDenise)],
                    ['Gastos — Família', 'Responsável', splitEnabled ? 'Rateado' : 'Compartilhado', EP.fmtBRL(valFamilia)],
                    ['Total Pago', 'Liquidação', 'Pago', EP.fmtBRL(totalPaid)],
                    ['Total Pendente', 'Liquidação', 'Pendente', EP.fmtBRL(EP.parseBRL(data.total_pending))],
                    ['Total Vencendo', 'Liquidação', 'Vencendo', EP.fmtBRL(EP.parseBRL(data.total_upcoming))],
                    ['Total Vencido', 'Liquidação', 'Vencido', EP.fmtBRL(totalOverdue)],
                ],
                statusCol: 2,
                amountCols: [3],
                totalRow: ['', '', 'TOTAL ESTIMADO DO MÊS', EP.fmtBRL(grandTotal)]
            });

            if (sortedCats.length > 0) {
                pdfTables.push({
                    sectionTitle: 'Ranking de Gastos por Categoria',
                    sectionRight: `${sortedCats.length} categorias`,
                    accent: 'emerald',
                    head: ['#', 'CATEGORIA', '% PARTICIPAÇÃO', 'TOTAL GASTO'],
                    body: sortedCats.map((c, idx) => {
                        const v = EP.parseBRL(c.total);
                        const pct = sumCats > 0 ? ((v / sumCats) * 100).toFixed(1) + '%' : '0.0%';
                        return [`${idx + 1}º`, c.name, pct, EP.fmtBRL(v)];
                    }),
                    amountCols: [3],
                    columnStyles: {
                        0: { cellWidth: 16, halign: 'center' },
                        1: { cellWidth: 'auto' },
                        2: { cellWidth: 35, halign: 'right' },
                        3: { cellWidth: 42, halign: 'right' }
                    },
                    totalRow: ['', '', 'TOTAL CATEGORIZADO', EP.fmtBRL(sumCats)]
                });
            }

            return EP.pdf({
                orientation: 'l',
                title: 'Relatório Executivo de Análise Financeira',
                subtitle: 'Balanço mensal de receitas, despesas, faturas, categorias e projeção de saldo líquido',
                month, year,
                fileName: `Analise_Financeira_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: pdfTables,
                chartSpecs: analiseCharts,
                charts: analiseLive
            });
        }

        if (format === 'excel') {
            const xlRows = [];
            if (balanceRows.length > 0) {
                xlRows.push({ __section: true, title: 'Previsão de Saldo Líquido Individual', subtotal: saldoConjunto, accent: 'purple' });
                if (data.new_balance_cards) {
                    for (const debtor in data.new_balance_cards) {
                        if (debtor === 'Família' || debtor === 'Familia') continue;
                        const d = data.new_balance_cards[debtor];
                        let inv = EP.parseBRL(d.invoice_and_card_expense);
                        let fin = EP.parseBRL(d.final_balance);
                        if (debtor === 'Israel' || debtor === 'Denise') { inv += halfFamily; fin -= halfFamily; }
                        xlRows.push({ group: `Saldo ${debtor}`, item: `+ Salário (${debtor})`, status: 'Recebido', amount: EP.parseBRL(d.salary) });
                        xlRows.push({ group: `Saldo ${debtor}`, item: `+ Outras Receitas (${debtor})`, status: 'Recebido', amount: EP.parseBRL(d.revenue) });
                        xlRows.push({ group: `Saldo ${debtor}`, item: `- Despesas Gerais (${debtor})`, status: 'Pago', amount: -Math.abs(EP.parseBRL(d.expense)) });
                        xlRows.push({ group: `Saldo ${debtor}`, item: `- Faturas/Cartões + 50% Família (${debtor})`, status: 'Pendente', amount: -Math.abs(inv) });
                        xlRows.push({ group: `Saldo ${debtor}`, item: `= SALDO FINAL LÍQUIDO (${debtor.toUpperCase()})`, status: fin >= 0 ? 'Ativo' : 'Vencido', amount: fin });
                    }
                }
            }

            xlRows.push({ __section: true, title: 'Gastos Consolidados por Responsável', subtotal: valIsrael + valDenise + valFamilia, accent: 'blue' });
            xlRows.push({ group: 'Devedores', item: 'Gastos — Israel', status: 'Ativo', amount: valIsrael });
            xlRows.push({ group: 'Devedores', item: 'Gastos — Denise', status: 'Ativo', amount: valDenise });
            xlRows.push({ group: 'Devedores', item: 'Gastos — Família', status: 'Ativo', amount: valFamilia });

            xlRows.push({ __section: true, title: 'Composição por Status de Pagamento', subtotal: grandTotal, accent: 'indigo' });
            xlRows.push({ group: 'Status', item: 'Total Pago', status: 'Pago', amount: totalPaid });
            xlRows.push({ group: 'Status', item: 'Total Pendente', status: 'Pendente', amount: EP.parseBRL(data.total_pending) });
            xlRows.push({ group: 'Status', item: 'Total Vencendo', status: 'Vencendo', amount: EP.parseBRL(data.total_upcoming) });
            xlRows.push({ group: 'Status', item: 'Total Vencido', status: 'Vencido', amount: totalOverdue });

            return EP.excel({
                title: 'Relatório Executivo de Análise Financeira',
                sheetName: '📊 Visão Geral',
                month, year,
                fileName: `Analise_Financeira_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                chartSpecs: analiseCharts,
                charts: analiseLive,
                overrideTotal: grandTotal,
                totalLabel: 'TOTAL ESTIMADO DO MÊS',
                columns: [
                    { header: 'Bloco', key: 'group', width: 22 },
                    { header: 'Indicador / Descrição', key: 'item', width: 48, bold: true },
                    { header: 'Situação', key: 'status', width: 18, type: 'status' },
                    { header: 'Valor (R$)', key: 'amount', width: 22, type: 'currency' },
                ],
                rows: xlRows,
                summaryTables: sortedCats.length > 0 ? [{
                    title: 'Ranking de Gastos por Categoria',
                    labelHeader: 'Categoria',
                    items: sortedCats.map((c) => ({ label: c.name, count: '-', amount: EP.parseBRL(c.total) }))
                }] : []
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 8. PREVISÃO INTELIGENTE IA (OLLAMA)
    // ─────────────────────────────────────────────────────────────────────────
    async function exportPrevisao(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const data = window.lastForecastData;
        const month = window.forecastActiveMonth || window.currentMonth;
        const year = window.forecastActiveYear || window.currentYear;

        if (!data || (!data.fixed?.length && !data.variable?.length)) {
            window.showToast && window.showToast('Consulte a IA primeiro para gerar a previsão antes de exportar.', 'error');
            return;
        }

        if (format === 'img') {
            return EP.image({
                element: '#forecast-container',
                title: 'Projeção Financeira por Inteligência Artificial',
                subtitle: 'Cruzamento preditivo de parcelas fixas, faturas recorrentes e consumo variável estimado',
                month, year,
                fileName: `Previsao_IA_${EP.getFileStamp(month, year)}.png`
            });
        }

        let tFixed = 0, tVar = 0;
        const income = EP.parseBRL(data.totalIncome || 0);
        (data.fixed || []).forEach((i) => { tFixed += EP.parseBRL(i.amount); });
        (data.variable || []).forEach((i) => { tVar += EP.parseBRL(i.amount); });
        const total = tFixed + tVar;
        const balance = income - total;

        const kpis = [
            { label: 'Receita Mensal Alvo', value: EP.fmtBRL(income), accent: 'emerald' },
            { label: 'Compromissos Fixos', value: EP.fmtBRL(tFixed), accent: 'blue' },
            { label: 'Variável (IA)', value: EP.fmtBRL(tVar), accent: 'amber' },
            { label: 'Saldo Projetado', value: EP.fmtBRL(balance), accent: balance >= 0 ? 'indigo' : 'red' },
        ];

        const allItems = [
            ...(data.fixed || []).map((i) => ({ ...i, nature: 'Fixo', origin: i.source || 'Parcela/Fatura' })),
            ...(data.variable || []).map((i) => ({ ...i, nature: 'Variável IA', origin: `IA: ${i.source || 'Padrão'}` })),
        ];

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Projeção Financeira Inteligente (IA)',
                subtitle: 'Estimativa preditiva baseada no histórico recente e compromissos parcelados futuros',
                month, year,
                fileName: `Previsao_IA_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: 'Itens Projetados (Fixos + Estimativas IA)',
                    sectionRight: `Total Projetado: ${EP.fmtBRL(total)}`,
                    head: ['NATUREZA', 'ORIGEM', 'CATEGORIA', 'ESTABELECIMENTO', 'DEVEDOR', 'VALOR PROJETADO'],
                    body: allItems.map((i) => [
                        i.nature,
                        i.origin,
                        i.category || 'Geral',
                        i.establishment || '-',
                        i.devedor || '-',
                        EP.fmtBRL(i.amount)
                    ]),
                    debtorCol: 4,
                    amountCols: [5],
                    totalRow: [`${allItems.length} projeções`, '', '', '', 'GASTO TOTAL PROJETADO', EP.fmtBRL(total)]
                }]
            });
        }

        if (format === 'excel') {
            const xlRows = [];
            if ((data.fixed || []).length > 0) {
                xlRows.push({ __section: true, title: 'Compromissos Fixos (Parcelas & Contas)', subtotal: tFixed, accent: 'blue' });
                data.fixed.forEach((i) => xlRows.push({
                    origin: i.source || 'Fixo',
                    category: i.category || 'Geral',
                    establishment: i.establishment || '-',
                    devedor: i.devedor || '-',
                    amount: EP.parseBRL(i.amount)
                }));
            }
            if ((data.variable || []).length > 0) {
                xlRows.push({ __section: true, title: 'Gastos Variáveis Estimados pela IA', subtotal: tVar, accent: 'amber' });
                data.variable.forEach((i) => xlRows.push({
                    origin: `IA: ${i.source || 'Padrão'}`,
                    category: i.category || 'Geral',
                    establishment: i.establishment || '-',
                    devedor: i.devedor || '-',
                    amount: EP.parseBRL(i.amount)
                }));
            }

            return EP.excel({
                title: 'Projeção Financeira Inteligente (IA)',
                sheetName: '🔮 Previsão IA',
                month, year,
                fileName: `Previsao_IA_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: total,
                totalLabel: 'GASTO TOTAL PROJETADO',
                columns: [
                    { header: 'Origem', key: 'origin', width: 24 },
                    { header: 'Categoria', key: 'category', width: 24 },
                    { header: 'Estabelecimento', key: 'establishment', width: 44, bold: true },
                    { header: 'Devedor', key: 'devedor', width: 18, type: 'debtor' },
                    { header: 'Valor Projetado (R$)', key: 'amount', width: 22, type: 'currency' },
                ],
                rows: xlRows,
                summaryTables: [
                    {
                        title: 'Projeção por Categoria',
                        labelHeader: 'Categoria',
                        items: EP.buildGroupSummary(allItems, (i) => i.category || 'Geral', (i) => i.amount)
                    },
                    {
                        title: 'Projeção por Responsável',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(allItems, (i) => i.devedor || 'Geral', (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 9. SIMULAÇÃO DE FATURA (CONSOLIDADO 3 SEÇÕES)
    // ─────────────────────────────────────────────────────────────────────────
    async function exportSimulacao(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const month = window.currentMonth;
        const year = document.getElementById('simulacao-year-select')?.value || window.currentYear;

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="simulacao"] .max-w-7xl',
                title: 'Simulação Consolidada de Faturas e Contas',
                subtitle: 'Projeção futura combinando parcelamentos de cartões, boletos recorrentes e débitos em conta',
                month, year,
                fileName: `Simulacao_${EP.getFileStamp(month, year)}.png`,
                onCloneCapture: (_clonedDoc, clonedEl) => {
                    ['cards', 'invoices', 'debits'].forEach((s) => {
                        clonedEl.querySelector(`#simulacao-${s}-body`)?.classList.remove('hidden');
                    });
                }
            });
        }

        const sel = document.getElementById('simulacao-card-selector');
        const cardFilterName = (sel && sel.selectedIndex > 0) ? sel.options[sel.selectedIndex].text : 'Todos os Cartões';

        const readSectionDOM = (tbodyId, isCard) => {
            const tbody = document.getElementById(tbodyId);
            if (!tbody) return [];
            const out = [];
            tbody.querySelectorAll('tr').forEach((tr) => {
                const tds = tr.querySelectorAll('td');
                if (tds.length < 5 || tr.textContent.includes('Nenhum')) return;
                let card = '-';
                if (isCard) {
                    const stamp = tr.getAttribute('data-cartao');
                    card = (stamp && stamp !== '-' && stamp !== 'Vários Cartões') ? stamp : cardFilterName;
                }
                out.push({
                    card,
                    date: tds[0].textContent.trim(),
                    establishment: tds[1].textContent.trim(),
                    devedor: tds[2].textContent.trim(),
                    details: tds[3].textContent.trim(),
                    amount: EP.parseBRL(tds[4].textContent.trim())
                });
            });
            return out;
        };

        const secCards = readSectionDOM('simulacao-cards-body', true);
        const secInvoices = readSectionDOM('simulacao-invoices-body', false);
        const secDebits = readSectionDOM('simulacao-debits-body', false);
        const allItems = [...secCards, ...secInvoices, ...secDebits];

        if (allItems.length === 0) {
            window.showToast && window.showToast('Nenhum lançamento na simulação para exportar.', 'error');
            return;
        }

        const kpis = [
            { label: 'Israel', value: getTxt('simulacao-total-israel'), accent: 'green' },
            { label: 'Denise', value: getTxt('simulacao-total-denise'), accent: 'pink' },
            { label: 'Família', value: getTxt('simulacao-total-familia'), accent: 'blue' },
            { label: 'Total Consolidado', value: getTxt('simulacao-total-geral'), sub: `${allItems.length} itens`, accent: 'indigo' },
        ];

        const grandNum = EP.parseBRL(getTxt('simulacao-total-footer-consolidado'));

        if (format === 'pdf') {
            const pdfTables = [];
            const pushSec = (items, title, subtotalId, accent) => {
                if (items.length === 0) return;
                pdfTables.push({
                    sectionTitle: title,
                    sectionRight: `Subtotal: ${getTxt(subtotalId)}`,
                    accent,
                    head: ['ORIGEM / CARTÃO', 'DATA', 'ESTABELECIMENTO', 'DEVEDOR', 'PARCELA', 'VALOR'],
                    body: items.map((m) => [m.card, m.date, m.establishment, m.devedor, m.details, EP.fmtBRL(m.amount)]),
                    debtorCol: 3,
                    amountCols: [5],
                    columnStyles: {
                        0: { cellWidth: 36 },
                        1: { cellWidth: 22, halign: 'center' },
                        2: { cellWidth: 'auto' },
                        3: { cellWidth: 26, halign: 'center' },
                        4: { cellWidth: 22, halign: 'center' },
                        5: { cellWidth: 32, halign: 'right' }
                    }
                });
            };

            pushSec(secCards, '1. Previsão de Cartões de Crédito', 'simulacao-header-total-cards', 'indigo');
            pushSec(secInvoices, '2. Faturas e Boletos Recorrentes', 'simulacao-header-total-invoices', 'emerald');
            pushSec(secDebits, '3. Débitos em Conta Corrente', 'simulacao-header-total-debits', 'amber');

            if (pdfTables.length > 0) {
                pdfTables[pdfTables.length - 1].totalRow = [
                    `${allItems.length} lançamentos simulados`, '', '', '', 'TOTAL CONSOLIDADO', getTxt('simulacao-total-footer-consolidado')
                ];
            }

            return EP.pdf({
                orientation: 'l',
                title: 'Relatório Executivo de Simulação Financeira',
                subtitle: 'Cenário consolidado de cartões, boletos e débitos em conta para planejamento futuro',
                month, year,
                fileName: `Simulacao_Financeira_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: pdfTables
            });
        }

        if (format === 'excel') {
            const xlRows = [];
            if (secCards.length > 0) {
                xlRows.push({ __section: true, title: 'Previsão de Cartões de Crédito', subtotal: EP.parseBRL(getTxt('simulacao-header-total-cards')), accent: 'indigo' });
                secCards.forEach((r) => xlRows.push(r));
            }
            if (secInvoices.length > 0) {
                xlRows.push({ __section: true, title: 'Faturas (Boletos)', subtotal: EP.parseBRL(getTxt('simulacao-header-total-invoices')), accent: 'emerald' });
                secInvoices.forEach((r) => xlRows.push({ ...r, card: 'Boleto / Fatura' }));
            }
            if (secDebits.length > 0) {
                xlRows.push({ __section: true, title: 'Débito em Conta', subtotal: EP.parseBRL(getTxt('simulacao-header-total-debits')), accent: 'amber' });
                secDebits.forEach((r) => xlRows.push({ ...r, card: 'Conta Corrente' }));
            }

            return EP.excel({
                title: 'Relatório Executivo de Simulação Financeira',
                sheetName: '🧮 Simulação',
                month, year,
                fileName: `Simulacao_Financeira_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                overrideTotal: grandNum,
                totalLabel: 'TOTAL CONSOLIDADO',
                columns: [
                    { header: 'Origem / Cartão', key: 'card', width: 28 },
                    { header: 'Data', key: 'date', width: 15, type: 'center' },
                    { header: 'Estabelecimento', key: 'establishment', width: 48, bold: true },
                    { header: 'Devedor', key: 'devedor', width: 18, type: 'debtor' },
                    { header: 'Parcela', key: 'details', width: 15, type: 'center' },
                    { header: 'Valor (R$)', key: 'amount', width: 20, type: 'currency' },
                ],
                rows: xlRows,
                summaryTables: [
                    {
                        title: 'Resumo por Grupo de Despesa',
                        labelHeader: 'Grupo',
                        items: [
                            { label: 'Previsão de Cartões', count: secCards.length, amount: EP.parseBRL(getTxt('simulacao-header-total-cards')) },
                            { label: 'Faturas (Boletos)', count: secInvoices.length, amount: EP.parseBRL(getTxt('simulacao-header-total-invoices')) },
                            { label: 'Débito em Conta', count: secDebits.length, amount: EP.parseBRL(getTxt('simulacao-header-total-debits')) },
                        ]
                    },
                    {
                        title: 'Resumo por Responsável',
                        labelHeader: 'Devedor',
                        items: EP.buildGroupSummary(allItems.filter((i) => i.devedor !== 'Ignorar'), (i) => i.devedor || 'Outros', (i) => i.amount)
                    }
                ]
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 10. COMPARATIVO DE FATURAS (CONCILIAÇÃO LADO A LADO)
    // ─────────────────────────────────────────────────────────────────────────
    async function exportComparar(format) {
        if (!ensureReady()) return;
        const EP = window.ExportPro;
        const S = window.FPState || {};
        const year = document.getElementById('debug-year-select')?.value || S.year;
        const month = S.month;

        const sel1 = document.getElementById('card-selector-1');
        const sel2 = document.getElementById('card-selector-2');
        const card1Name = sel1?.options[sel1.selectedIndex]?.text || 'Cartão 1';
        const card2Name = sel2?.options[sel2.selectedIndex]?.text || 'Cartão 2';

        if (format === 'img') {
            return EP.image({
                element: '[data-view-content="debug"] .max-w-screen-xl',
                title: 'Auditoria e Conciliação de Faturas',
                subtitle: `${card1Name}  vs.  ${card2Name}`,
                month, year,
                fileName: `Comparativo_Faturas_${EP.getFileStamp(month, year)}.png`
            });
        }

        const tbody = document.getElementById('comparison-table-body');
        const trs = tbody ? Array.from(tbody.querySelectorAll('tr')) : [];
        if (trs.length === 0) {
            window.showToast && window.showToast('Nenhum dado de comparação para exportar.', 'error');
            return;
        }

        const rows = [];
        let matchedCount = 0, missingCount = 0;
        trs.forEach((tr) => {
            const tds = tr.querySelectorAll('td');
            if (tds.length < 7) return;
            const isMatch = tr.classList.contains('comparison-match');
            if (isMatch) matchedCount++; else missingCount++;
            rows.push({
                d1: tds[0].textContent.trim(),
                e1: tds[1].textContent.trim(),
                v1: tds[2].textContent.trim() === '-' ? 0 : EP.parseBRL(tds[2].textContent.trim()),
                status: isMatch ? 'Combinado' : 'Divergente',
                d2: tds[4].textContent.trim(),
                e2: tds[5].textContent.trim(),
                v2: tds[6].textContent.trim() === '-' ? 0 : EP.parseBRL(tds[6].textContent.trim()),
            });
        });

        const tot1 = EP.parseBRL(getTxt('total-card-1'));
        const tot2 = EP.parseBRL(getTxt('total-card-2'));
        const diff = tot1 - tot2;

        const kpis = [
            { label: card1Name, value: EP.fmtBRL(tot1), accent: 'indigo' },
            { label: card2Name, value: EP.fmtBRL(tot2), accent: 'blue' },
            { label: 'Diferença (1 - 2)', value: EP.fmtBRL(diff), accent: Math.abs(diff) < 0.01 ? 'green' : 'red' },
            { label: 'Conciliação', value: `${matchedCount} iguais`, sub: `${missingCount} divergentes`, accent: missingCount === 0 ? 'green' : 'amber' },
        ];

        if (format === 'pdf') {
            return EP.pdf({
                orientation: 'l',
                title: 'Auditoria e Conciliação de Faturas',
                subtitle: `Comparativo lado a lado: ${card1Name}  ×  ${card2Name}`,
                month, year,
                fileName: `Conciliacao_${EP.getFileStamp(month, year)}.pdf`,
                kpis,
                tables: [{
                    sectionTitle: `${card1Name}   ×   ${card2Name}`,
                    sectionRight: `${rows.length} linhas comparadas`,
                    head: ['DATA (1)', `ESTABELECIMENTO (${card1Name})`, 'VALOR (1)', 'CONCILIAÇÃO', 'DATA (2)', `ESTABELECIMENTO (${card2Name})`, 'VALOR (2)'],
                    body: rows.map((r) => [
                        r.d1, r.e1, r.v1 ? EP.fmtBRL(r.v1) : '-',
                        r.status,
                        r.d2, r.e2, r.v2 ? EP.fmtBRL(r.v2) : '-'
                    ]),
                    statusCol: 3,
                    amountCols: [2, 6],
                    chartAmountCol: 2,
                    totalRow: ['TOTAL C1', '', EP.fmtBRL(tot1), `DIF: ${EP.fmtBRL(diff)}`, 'TOTAL C2', '', EP.fmtBRL(tot2)]
                }]
            });
        }

        if (format === 'excel') {
            return EP.excel({
                title: `Conciliação: ${card1Name} × ${card2Name}`,
                sheetName: '⚖️ Comparativo',
                month, year,
                fileName: `Conciliacao_${EP.getFileStamp(month, year)}.xlsx`,
                kpis,
                showTotal: true,
                totalLabel: 'TOTAIS COMPARADOS',
                columns: [
                    { header: 'Data (C1)', key: 'd1', width: 14, type: 'center' },
                    { header: `${card1Name}`, key: 'e1', width: 36, bold: true },
                    { header: 'Valor C1 (R$)', key: 'v1', width: 18, type: 'currency' },
                    { header: 'Status', key: 'status', width: 16, type: 'status' },
                    { header: 'Data (C2)', key: 'd2', width: 14, type: 'center' },
                    { header: `${card2Name}`, key: 'e2', width: 36, bold: true },
                    { header: 'Valor C2 (R$)', key: 'v2', width: 18, type: 'currency' },
                ],
                rows
            });
        }
    }

    window.FPExport = {
        faturas: exportFaturas,
        cartoes: exportCartoes,
        conta: exportConta,
        receitas: exportReceitas,
        despesas: exportDespesas,
        emprestimos: exportEmprestimos,
        analise: exportAnalise,
        previsao: exportPrevisao,
        simulacao: exportSimulacao,
        comparar: exportComparar,
    };

    // Mantém compatibilidade total com funções globais chamadas em onclick existentes
    window.exportCartoesExcel = () => exportCartoes('excel');
    window.exportSimulacaoPDF = () => exportSimulacao('pdf');
    window.exportSimulacaoToImage = () => exportSimulacao('img');
    window.exportSimulacaoExcel = () => exportSimulacao('excel');
})();
