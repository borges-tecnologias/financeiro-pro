/* ============================================================================
   FINANCEIRO PRO — MOTOR UNIFICADO DE EXPORTAÇÃO EXECUTIVA (PDF, EXCEL, IMAGEM HD)
   Suporte completo a todos os módulos: Faturas, Cartões, Conta, Receitas,
   Despesas, Empréstimos, Análise, Previsão IA, Simulação e Comparativo.
   ============================================================================ */

(function () {
    const MONTHS_PT = [
        '', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
    ];

    function notify(msg, type = 'success') {
        if (typeof window.showToast === 'function') window.showToast(msg, type);
    }

    function fmtBRL(val) {
        const n = typeof val === 'number' ? val : parseBRL(val);
        return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n || 0);
    }

    function parseBRL(val) {
        if (typeof val === 'number') return isNaN(val) ? 0 : val;
        if (val === null || val === undefined) return 0;
        const s = String(val).trim();
        if (!s) return 0;
        const neg = s.includes('-');
        // Se já estiver em formato americano puro "1234.56"
        if (/^-?\d+(\.\d+)?$/.test(s)) return parseFloat(s) || 0;
        let clean = s.replace(/[^\d.,]/g, '');
        if (clean.includes(',') && clean.includes('.')) {
            clean = clean.replace(/\./g, '').replace(',', '.');
        } else if (clean.includes(',')) {
            clean = clean.replace(',', '.');
        }
        const num = parseFloat(clean) || 0;
        return neg ? -Math.abs(num) : num;
    }

    function fmtDate(d) {
        if (!d) return '-';
        if (/^\d{2}\/\d{2}\/\d{4}$/.test(d)) return d;
        const parts = String(d).split(' ')[0].split('-');
        if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`;
        return String(d);
    }

    function getMonthLabel(m) {
        const idx = parseInt(m, 10);
        return MONTHS_PT[idx] || String(m || '');
    }

    function getPeriodLabel(month, year) {
        const m = month || window.currentMonth || (new Date().getMonth() + 1);
        const y = year || window.currentYear || new Date().getFullYear();
        return `${getMonthLabel(m)} / ${y}`;
    }

    function getFileStamp(month, year) {
        const m = String(month || window.currentMonth || (new Date().getMonth() + 1)).padStart(2, '0');
        const y = year || window.currentYear || new Date().getFullYear();
        return `${y}_${m}`;
    }

    function nowFormatted() {
        return new Date().toLocaleString('pt-BR', {
            day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
    }

    function normalizeStatus(st) {
        const s = String(st || '').trim().toLowerCase();
        if (!s) return '-';
        const map = {
            'pago': 'Pago',
            'recebido': 'Recebido',
            'ativo': 'Ativo',
            'pendente': 'Pendente',
            'a receber': 'A Receber',
            'a-receber': 'A Receber',
            'a-vencer': 'Vencendo',
            'vencendo': 'Vencendo',
            'vencido': 'Vencido',
            'atrasado': 'Atrasado',
            'combinado': 'Combinado',
            'divergente': 'Divergente'
        };
        return map[s] || (s.charAt(0).toUpperCase() + s.slice(1));
    }

    function getStatusColors(st) {
        const s = String(st || '').toLowerCase();
        if (s.includes('pago') || s.includes('recebid') || s === 'ativo' || s.includes('combinad')) {
            return { pdfBg: [220, 252, 231], pdfFg: [22, 101, 52], xlBg: 'FFDCFCE7', xlFg: 'FF166534' };
        }
        if (s.includes('vencend') || s.includes('a-vencer')) {
            return { pdfBg: [219, 234, 254], pdfFg: [30, 64, 175], xlBg: 'FFDBEAFE', xlFg: 'FF1E40AF' };
        }
        if (s.includes('vencid') || s.includes('atrasad') || s.includes('divergen') || s.includes('falta')) {
            return { pdfBg: [254, 226, 226], pdfFg: [153, 27, 27], xlBg: 'FFFEE2E2', xlFg: 'FF991B1B' };
        }
        if (s.includes('pendent') || s.includes('receber')) {
            return { pdfBg: [254, 243, 199], pdfFg: [146, 64, 14], xlBg: 'FFFEF3C7', xlFg: 'FF92400E' };
        }
        return { pdfBg: [241, 245, 249], pdfFg: [51, 65, 85], xlBg: 'FFF1F5F9', xlFg: 'FF334155' };
    }

    function getDebtorColors(dev) {
        const d = String(dev || '').toLowerCase();
        if (d.includes('israel')) {
            return { pdfBg: [220, 252, 231], pdfFg: [21, 128, 61], xlBg: 'FFDCFCE7', xlFg: 'FF15803D' };
        }
        if (d.includes('denise')) {
            return { pdfBg: [252, 231, 243], pdfFg: [157, 23, 77], xlBg: 'FFFCE7F3', xlFg: 'FF9D174D' };
        }
        if (d.includes('famil')) {
            return { pdfBg: [219, 234, 254], pdfFg: [29, 78, 216], xlBg: 'FFDBEAFE', xlFg: 'FF1D4ED8' };
        }
        if (d.includes('ignorar')) {
            return { pdfBg: [241, 245, 249], pdfFg: [100, 116, 139], xlBg: 'FFF1F5F9', xlFg: 'FF64748B' };
        }
        return null;
    }

    const ACCENT_MAP = {
        indigo:  { rgb: [79, 70, 229],  xlBg: 'FFE0E7FF', xlFg: 'FF3730A3' },
        green:   { rgb: [22, 163, 74],  xlBg: 'FFDCFCE7', xlFg: 'FF166534' },
        emerald: { rgb: [5, 150, 105],  xlBg: 'FFD1FAE5', xlFg: 'FF065F46' },
        amber:   { rgb: [217, 119, 6],  xlBg: 'FFFEF3C7', xlFg: 'FF92400E' },
        red:     { rgb: [220, 38, 38],  xlBg: 'FFFEE2E2', xlFg: 'FF991B1B' },
        blue:    { rgb: [37, 99, 235],  xlBg: 'FFDBEAFE', xlFg: 'FF1E40AF' },
        pink:    { rgb: [190, 24, 93],  xlBg: 'FFFCE7F3', xlFg: 'FF9D174D' },
        purple:  { rgb: [124, 58, 237], xlBg: 'FFEDE9FE', xlFg: 'FF5B21B6' },
        slate:   { rgb: [51, 65, 85],   xlBg: 'FFF1F5F9', xlFg: 'FF1E293B' },
    };

    // =========================================================================
    // 0. INTELIGÊNCIA DE GRÁFICOS — deriva gráficos dos dados de cada módulo
    // =========================================================================
    const GROUP_RULES = [
        { re: /CATEGORIA/i, title: 'Valor por Categoria', prio: 3 },
        { re: /CART[ÃA]O|ORIGEM|GRUPO|NATUREZA|TIPO/i, title: null, prio: 4 },
        { re: /TOMADOR|RECEBEDOR|RESPONS/i, title: null, prio: 2 },
        { re: /FORNECEDOR|ESTABELECIMENTO|DESCRI/i, title: null, prio: 5, top: true },
    ];

    function titleCase(str) {
        return String(str || '').toLowerCase().replace(/\(.*?\)/g, '').trim()
            .replace(/(^|\s|\/)(\S)/g, (m, a, b) => a + b.toUpperCase());
    }

    function parseDateLoose(v) {
        const s = String(v || '').trim();
        let m = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(s);
        if (m) return new Date(+m[3], +m[2] - 1, +m[1]);
        m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s);
        if (m) return new Date(+m[1], +m[2] - 1, +m[3]);
        return null;
    }

    function buildTimeline(pairs) {
        const pts = pairs.map(([d, v]) => [parseDateLoose(d), v]).filter(([d]) => d && !isNaN(d));
        if (pts.length < 3) return null;
        const times = pts.map(([d]) => d.getTime());
        const spanDays = (Math.max(...times) - Math.min(...times)) / 86400000;
        const byMonth = spanDays > 62;
        const map = new Map();
        pts.forEach(([d, v]) => {
            const key = byMonth ? `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
                : `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            map.set(key, (map.get(key) || 0) + v);
        });
        const keys = [...map.keys()].sort();
        if (keys.length < 2) return null;
        return {
            kind: 'timeline',
            title: byMonth ? 'Evolução Mensal dos Valores' : 'Distribuição dos Valores por Data',
            points: keys.map((k) => {
                const p = k.split('-');
                return { label: byMonth ? `${p[1]}/${p[0].slice(2)}` : `${p[2]}/${p[1]}`, value: map.get(k) };
            }),
        };
    }

    /** Agrupa linhas genéricas: rows = [{ cells: {idx: valor}, amount }] */
    function specsFromGrid(headers, rows, opt) {
        const specs = [];
        const used = new Set();
        const tryGroup = (idx, kind, title, top, prio) => {
            if (idx < 0 || used.has(idx)) return;
            const map = new Map();
            rows.forEach((r) => {
                const label = String(r.cells[idx] ?? '').trim();
                if (!label || label === '-') return;
                const cur = map.get(label) || { label, amount: 0, count: 0 };
                cur.amount += r.amount; cur.count += 1;
                map.set(label, cur);
            });
            const items = [...map.values()];
            const minDistinct = kind === 'status' ? 1 : 2;
            if (items.length < minDistinct || (!top && items.length > 30) || items.length >= rows.length && !top && kind !== 'status') return;
            if (top && items.length < 3) return;
            used.add(idx);
            specs.push({ kind, title, items, prio: kind === 'status' ? 0 : (opt.debtorIdx === idx ? 1 : (prio ?? 3)) });
        };
        tryGroup(opt.statusIdx, 'status', 'Situação dos Pagamentos');
        tryGroup(opt.debtorIdx, 'ranking', 'Valor por Responsável');
        headers.forEach((h, idx) => {
            const rule = GROUP_RULES.find((g) => g.re.test(String(h || '')));
            if (!rule) return;
            const nice = titleCase(h);
            tryGroup(idx, 'ranking', rule.title || (rule.top ? `Maiores Valores por ${nice}` : `Valor por ${nice}`), rule.top, rule.prio);
        });
        specs.sort((a, b) => a.prio - b.prio);
        const picked = specs.slice(0, 3);
        if (opt.dateIdx >= 0) {
            const tl = buildTimeline(rows.map((r) => [r.cells[opt.dateIdx], r.amount]));
            if (tl) picked.push(tl);
        }
        return picked;
    }

    function deriveFromPdfTables(tables) {
        const valid = (tables || []).filter((t) => Array.isArray(t.body) && t.body.length >= 2
            && Array.isArray(t.amountCols) && t.amountCols.length && t.autoCharts !== false);
        if (!valid.length) return [];
        const headKey = JSON.stringify(valid[0].head);
        const same = valid.filter((t) => JSON.stringify(t.head) === headKey);
        const t0 = same[0];
        const amtIdx = typeof t0.chartAmountCol === 'number' ? t0.chartAmountCol : t0.amountCols[t0.amountCols.length - 1];
        const debtorIdx = typeof t0.debtorCol === 'number' ? t0.debtorCol : -1;
        const rows = [];
        same.forEach((t) => t.body.forEach((b) => {
            if (debtorIdx >= 0 && /ignorar/i.test(String(b[debtorIdx]))) return;
            rows.push({ cells: b, amount: parseBRL(b[amtIdx]) });
        }));
        const head = t0.head || [];
        const dateIdx = head.findIndex((h) => /DATA|VENC/i.test(h) && !/PAGAMENTO/i.test(h));
        const specs = specsFromGrid(head, rows, {
            statusIdx: typeof t0.statusCol === 'number' ? t0.statusCol : -1,
            debtorIdx, dateIdx,
        });
        // Vários blocos com o mesmo layout (ex.: Simulação): composição por bloco
        if (same.length >= 2) {
            const items = same.map((t) => ({
                label: String(t.sectionTitle || 'Bloco'),
                amount: t.body.reduce((s, b) => s + parseBRL(b[amtIdx]), 0),
                count: t.body.length,
            }));
            specs.unshift({ kind: 'ranking', title: 'Composição por Bloco', items });
        }
        return specs.slice(0, 4);
    }

    function deriveFromExcel(cfg) {
        const cols = cfg.columns || [];
        const amtCol = cols.find((c) => c.type === 'currency');
        if (!amtCol) return [];
        const debtorKey = (cols.find((c) => c.type === 'debtor') || {}).key;
        const data = (cfg.rows || []).filter((r) => r && !r.__section && !(debtorKey && /ignorar/i.test(String(r[debtorKey]))));
        if (data.length < 2) return [];
        const rows = data.map((r) => ({
            cells: cols.map((c) => (c.type === 'status' ? normalizeStatus(r[c.key]) : r[c.key])),
            amount: parseBRL(r[amtCol.key]),
        }));
        return specsFromGrid(cols.map((c) => c.header), rows, {
            statusIdx: cols.findIndex((c) => c.type === 'status'),
            debtorIdx: cols.findIndex((c) => c.type === 'debtor'),
            dateIdx: cols.findIndex((c) => c.type === 'date' && !/pagamento/i.test(c.header || '')),
        });
    }

    /** Decide os gráficos do relatório: explícitos > resumos > derivados; + gráficos da tela. */
    async function resolveCharts(cfg, mode) {
        if (!window.ExportCharts || cfg.autoCharts === false && !cfg.chartSpecs && !cfg.charts) return [];
        let specs = [];
        if (Array.isArray(cfg.chartSpecs)) {
            specs = cfg.chartSpecs.slice();
        } else if (cfg.autoCharts !== false) {
            const derived = mode === 'pdf' ? deriveFromPdfTables(cfg.tables) : deriveFromExcel(cfg);
            if (Array.isArray(cfg.summaryTables) && cfg.summaryTables.length) {
                specs = cfg.summaryTables.filter((st) => st.items && st.items.length).map((st) => ({
                    kind: /status|situa/i.test(st.title || '') ? 'status' : 'ranking',
                    title: st.title, items: st.items,
                }));
                const tl = derived.find((d) => d.kind === 'timeline');
                if (tl) specs.push(tl);
            } else {
                specs = derived;
            }
        }
        specs = specs.slice(0, 4);
        (cfg.charts || []).forEach((c) => specs.push({ kind: 'live', title: c.title, canvasId: c.canvasId }));
        return window.ExportCharts.render(specs);
    }

    function dataUrlToBase64(url) {
        return String(url || '').replace(/^data:image\/\w+;base64,/, '');
    }

    // =========================================================================
    // 1. MOTOR PDF EXECUTIVO (jsPDF + autoTable)
    // =========================================================================
    async function generateExecutivePDF(cfg) {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            notify('Biblioteca PDF (jsPDF) não carregada.', 'error');
            return;
        }
        const { jsPDF } = window.jspdf;
        const orientation = cfg.orientation || 'l';
        const doc = new jsPDF(orientation, 'mm', 'a4');
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        const margin = 14;
        const usableW = pageW - margin * 2;

        // ── BANNER SUPERIOR CORPORATIVO ──────────────────────────────────────
        doc.setFillColor(15, 23, 42); // Slate 900
        doc.rect(0, 0, pageW, 28, 'F');
        doc.setFillColor(79, 70, 229); // Barra de destaque Indigo
        doc.rect(0, 28, pageW, 1.5, 'F');

        // Marca + Título
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8);
        doc.setTextColor(165, 180, 252);
        doc.text('FINANCEIRO PRO  •  PORTAL DE GESTÃO FINANCEIRA', margin, 9);

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(16);
        doc.setTextColor(255, 255, 255);
        doc.text(String(cfg.title || 'Relatório Financeiro').toUpperCase(), margin, 18);

        if (cfg.subtitle) {
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(203, 213, 225);
            doc.text(String(cfg.subtitle), margin, 24);
        }

        // Badge de Competência à direita
        const periodText = cfg.period || getPeriodLabel(cfg.month, cfg.year);
        doc.setFillColor(30, 41, 59);
        const badgeW = 56;
        doc.roundedRect(pageW - margin - badgeW, 6, badgeW, 16, 2, 2, 'F');
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(7);
        doc.setTextColor(148, 163, 184);
        doc.text('COMPETÊNCIA', pageW - margin - badgeW / 2, 11, { align: 'center' });
        doc.setFontSize(10);
        doc.setTextColor(255, 255, 255);
        doc.text(String(periodText).toUpperCase(), pageW - margin - badgeW / 2, 18, { align: 'center' });

        let cursorY = 35;

        // ── FAIXA DE KPIs EXECUTIVOS ─────────────────────────────────────────
        if (Array.isArray(cfg.kpis) && cfg.kpis.length > 0) {
            const count = cfg.kpis.length;
            const gap = 4;
            const cardW = (usableW - gap * (count - 1)) / count;
            const cardH = 19;

            cfg.kpis.forEach((kpi, idx) => {
                const x = margin + idx * (cardW + gap);
                const acc = ACCENT_MAP[kpi.accent || 'indigo'] || ACCENT_MAP.indigo;

                doc.setFillColor(248, 250, 252);
                doc.setDrawColor(226, 232, 240);
                doc.setLineWidth(0.3);
                doc.roundedRect(x, cursorY, cardW, cardH, 2, 2, 'FD');

                // Barra lateral de cor
                doc.setFillColor(...acc.rgb);
                doc.roundedRect(x, cursorY, 1.8, cardH, 1, 1, 'F');

                doc.setFont('helvetica', 'bold');
                doc.setFontSize(7);
                doc.setTextColor(100, 116, 139);
                doc.text(String(kpi.label || '').toUpperCase(), x + 4.5, cursorY + 5.5);

                doc.setFont('helvetica', 'bold');
                doc.setFontSize(11);
                doc.setTextColor(15, 23, 42);
                doc.text(String(kpi.value || 'R$ 0,00'), x + 4.5, cursorY + 12.2);

                if (kpi.sub) {
                    doc.setFont('helvetica', 'normal');
                    doc.setFontSize(6.8);
                    doc.setTextColor(...acc.rgb);
                    doc.text(String(kpi.sub), x + 4.5, cursorY + 16.8);
                }
            });

            cursorY += cardH + 6;
        }

        // ── DESTAQUES INTELIGENTES + PAINEL GRÁFICO ─────────────────────────
        let renderedCharts = [];
        try { renderedCharts = await resolveCharts(cfg, 'pdf'); } catch (e) { console.warn('Gráficos do PDF indisponíveis', e); }

        const insights = renderedCharts.map((c) => c.caption).filter(Boolean).slice(0, 3);
        if (insights.length) {
            const boxH = 6 + insights.length * 4.6;
            doc.setFillColor(238, 242, 255);
            doc.roundedRect(margin, cursorY, usableW, boxH, 1.8, 1.8, 'F');
            doc.setFillColor(79, 70, 229);
            doc.rect(margin, cursorY, 1.6, boxH, 'F');
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(7);
            doc.setTextColor(67, 56, 202);
            doc.text('DESTAQUES DO PERÍODO', margin + 5, cursorY + 4.6);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.2);
            doc.setTextColor(30, 41, 59);
            insights.forEach((t, i) => {
                const line = doc.splitTextToSize(`•  ${t}`, usableW - 60)[0];
                doc.text(line, margin + 48, cursorY + 4.6 + i * 4.6);
            });
            cursorY += boxH + 5;
        }

        const drawChartRow = (row) => {
            const gap = 6;
            const n = row.length;
            const cardW = (usableW - gap * (n - 1)) / n;
            const maxImgH = n === 1 ? 74 : 62;
            const dims = row.map((c) => {
                let iw = cardW - 8;
                let ih = iw * (c.aspect || 0.47);
                if (ih > maxImgH) { ih = maxImgH; iw = ih / (c.aspect || 0.47); }
                return { iw, ih };
            });
            const cardH = Math.max(...dims.map((d) => d.ih)) + 19;
            if (cursorY + cardH > pageH - 16) { doc.addPage(); cursorY = 18; }
            row.forEach((c, i) => {
                const x = margin + i * (cardW + gap);
                const { iw, ih } = dims[i];
                doc.setFillColor(255, 255, 255);
                doc.setDrawColor(226, 232, 240);
                doc.setLineWidth(0.3);
                doc.roundedRect(x, cursorY, cardW, cardH, 2.2, 2.2, 'FD');
                doc.setFillColor(79, 70, 229);
                doc.circle(x + 4.6, cursorY + 5.6, 0.9, 'F');
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(8.8);
                doc.setTextColor(15, 23, 42);
                doc.text(doc.splitTextToSize(String(c.title || '').toUpperCase(), cardW - 12)[0], x + 7.5, cursorY + 6.6);
                try {
                    doc.addImage(c.dataUrl, 'PNG', x + (cardW - iw) / 2, cursorY + 10, iw, ih, undefined, 'FAST');
                } catch (e) { console.warn('Falha ao inserir gráfico', e); }
                if (c.caption) {
                    doc.setFont('helvetica', 'italic');
                    doc.setFontSize(7.4);
                    doc.setTextColor(100, 116, 139);
                    doc.text(doc.splitTextToSize(String(c.caption), cardW - 10)[0], x + 5, cursorY + cardH - 3.6);
                }
            });
            cursorY += cardH + 6;
        };

        const drawChartGrid = (list, heading) => {
            if (!list.length) return;
            if (heading) {
                if (cursorY > pageH - 90) { doc.addPage(); cursorY = 18; }
                doc.setFillColor(241, 245, 249);
                doc.roundedRect(margin, cursorY, usableW, 8, 1.5, 1.5, 'F');
                doc.setFillColor(79, 70, 229);
                doc.rect(margin, cursorY, 2, 8, 'F');
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(9);
                doc.setTextColor(30, 41, 59);
                doc.text(String(heading).toUpperCase(), margin + 5, cursorY + 5.4);
                cursorY += 11;
            }
            for (let i = 0; i < list.length; i += 2) drawChartRow(list.slice(i, i + 2));
        };

        // Primeira linha de gráficos logo após os KPIs (visão executiva na capa)
        drawChartGrid(renderedCharts.slice(0, 2), null);

        // ── TABELAS DE DADOS ─────────────────────────────────────────────────
        const tables = cfg.tables || [];
        tables.forEach((tbl, tIdx) => {
            // título + cabeçalho + ao menos 3 linhas precisam caber juntos
            if (cursorY > pageH - 52) {
                doc.addPage();
                cursorY = 18;
            }

            if (tbl.sectionTitle) {
                const secAcc = ACCENT_MAP[tbl.accent || 'indigo'] || ACCENT_MAP.indigo;
                doc.setFillColor(241, 245, 249);
                doc.roundedRect(margin, cursorY, usableW, 8, 1.5, 1.5, 'F');
                doc.setFillColor(...secAcc.rgb);
                doc.rect(margin, cursorY, 2, 8, 'F');

                doc.setFont('helvetica', 'bold');
                doc.setFontSize(9);
                doc.setTextColor(30, 41, 59);
                doc.text(String(tbl.sectionTitle).toUpperCase(), margin + 5, cursorY + 5.4);

                if (tbl.sectionRight) {
                    doc.setTextColor(...secAcc.rgb);
                    doc.text(String(tbl.sectionRight), pageW - margin - 3, cursorY + 5.4, { align: 'right' });
                }
                cursorY += 10;
            }

            const statusIdx = typeof tbl.statusCol === 'number' ? tbl.statusCol : -1;
            const debtorIdx = typeof tbl.debtorCol === 'number' ? tbl.debtorCol : -1;
            const amountCols = Array.isArray(tbl.amountCols) ? tbl.amountCols : [];

            doc.autoTable({
                startY: cursorY,
                margin: { left: margin, right: margin, bottom: 18 },
                head: [tbl.head],
                body: tbl.body,
                theme: 'grid',
                styles: {
                    font: 'helvetica',
                    fontSize: tbl.fontSize || 8.2,
                    cellPadding: 2.6,
                    valign: 'middle',
                    textColor: [30, 41, 59],
                    lineColor: [226, 232, 240],
                    lineWidth: 0.2,
                },
                headStyles: {
                    fillColor: [30, 41, 59],
                    textColor: [255, 255, 255],
                    fontStyle: 'bold',
                    fontSize: 7.8,
                    cellPadding: 3,
                },
                alternateRowStyles: {
                    fillColor: [248, 250, 252],
                },
                columnStyles: tbl.columnStyles || {},
                didParseCell: function (data) {
                    if (data.section === 'head') {
                        if (amountCols.includes(data.column.index)) {
                            data.cell.styles.halign = 'right';
                        } else if (data.column.index === statusIdx || data.column.index === debtorIdx) {
                            data.cell.styles.halign = 'center';
                        }
                    }
                    if (data.section === 'body') {
                        const rawText = String(data.cell.raw ?? '');
                        if (data.column.index === statusIdx) {
                            const sc = getStatusColors(rawText);
                            data.cell.styles.fillColor = sc.pdfBg;
                            data.cell.styles.textColor = sc.pdfFg;
                            data.cell.styles.fontStyle = 'bold';
                            data.cell.styles.halign = 'center';
                        }
                        if (data.column.index === debtorIdx) {
                            const dc = getDebtorColors(rawText);
                            data.cell.styles.halign = 'center';
                            if (dc) {
                                data.cell.styles.fillColor = dc.pdfBg;
                                data.cell.styles.textColor = dc.pdfFg;
                                data.cell.styles.fontStyle = 'bold';
                            }
                        }
                        if (amountCols.includes(data.column.index)) {
                            data.cell.styles.halign = 'right';
                            data.cell.styles.fontStyle = 'bold';
                            if (rawText.includes('-')) {
                                data.cell.styles.textColor = [220, 38, 38];
                            }
                        }
                    }
                },
            });

            cursorY = doc.lastAutoTable.finalY;

            if (tbl.totalRow && Array.isArray(tbl.totalRow)) {
                doc.autoTable({
                    startY: cursorY,
                    margin: { left: margin, right: margin, bottom: 18 },
                    body: [tbl.totalRow],
                    theme: 'grid',
                    styles: {
                        font: 'helvetica',
                        fontSize: 9,
                        fontStyle: 'bold',
                        cellPadding: 3,
                        fillColor: [15, 23, 42],
                        textColor: [255, 255, 255],
                        lineColor: [15, 23, 42],
                    },
                    columnStyles: tbl.columnStyles || {},
                    didParseCell: function (data) {
                        if (amountCols.includes(data.column.index) || data.column.index === tbl.totalRow.length - 1) {
                            data.cell.styles.halign = 'right';
                        }
                        if (data.column.index === tbl.totalRow.length - 2) {
                            data.cell.styles.halign = 'right';
                            data.cell.styles.textColor = [165, 180, 252];
                        }
                    }
                });
                cursorY = doc.lastAutoTable.finalY;
            }

            cursorY += (tIdx < tables.length - 1) ? 7 : 5;
        });

        // ── PAINEL ANALÍTICO (gráficos restantes) ───────────────────────────
        drawChartGrid(renderedCharts.slice(2), 'Painel Analítico');

        // ── RODAPÉ NUMERADO EM TODAS AS PÁGINAS ──────────────────────────────
        const totalPages = doc.internal.getNumberOfPages();
        const stamp = nowFormatted();
        for (let p = 1; p <= totalPages; p++) {
            doc.setPage(p);
            doc.setDrawColor(226, 232, 240);
            doc.setLineWidth(0.3);
            doc.line(margin, pageH - 11, pageW - margin, pageH - 11);

            doc.setFont('helvetica', 'normal');
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.text(`Financeiro Pro  •  Emitido em ${stamp}`, margin, pageH - 6.5);
            if (cfg.filterSummary) {
                doc.text(String(cfg.filterSummary), pageW / 2, pageH - 6.5, { align: 'center' });
            }
            doc.setFont('helvetica', 'bold');
            doc.text(`Página ${p} de ${totalPages}`, pageW - margin, pageH - 6.5, { align: 'right' });
        }

        doc.save(cfg.fileName || `Relatorio_Financeiro_${getFileStamp(cfg.month, cfg.year)}.pdf`);
        notify('PDF Executivo exportado com sucesso!', 'success');
    }

    // =========================================================================
    // 2. MOTOR EXCEL CORPORATIVO PREMIUM (ExcelJS Multi-Abas)
    // =========================================================================
    async function generateExecutiveExcel(cfg) {
        if (typeof ExcelJS === 'undefined') {
            notify('Biblioteca ExcelJS não carregada.', 'error');
            return;
        }

        const wb = new ExcelJS.Workbook();
        wb.creator = 'Financeiro Pro';
        wb.created = new Date();
        wb.modified = new Date();

        const fill = (argb) => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });
        const font = (opts) => ({ name: 'Calibri', ...opts });
        const thinBorder = (argb = 'FFE2E8F0') => ({
            top: { style: 'thin', color: { argb } },
            bottom: { style: 'thin', color: { argb } },
            left: { style: 'thin', color: { argb } },
            right: { style: 'thin', color: { argb } },
        });

        const cols = cfg.columns || []; // [{ header, key, width, type: 'text'|'date'|'currency'|'status'|'debtor'|'center' }]
        const colCount = cols.length;
        const colLetters = [];
        for (let i = 0; i < colCount; i++) {
            colLetters.push(String.fromCharCode(66 + i)); // B, C, D...
        }
        const firstCol = 'B';
        const lastCol = colLetters[colLetters.length - 1] || 'B';
        const endSpacerCol = String.fromCharCode(66 + colCount);

        const ws = wb.addWorksheet(cfg.sheetName || '📋 Relatório', {
            views: [{ showGridLines: false, state: 'frozen', ySplit: 7 }],
            pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
        });

        ws.columns = [
            { width: 3 },
            ...cols.map((c) => ({ width: c.width || 18 })),
            { width: 3 }
        ];

        // Linha 1: Faixa Indigo
        ws.getRow(1).height = 6;
        colLetters.forEach((L) => { ws.getCell(`${L}1`).fill = fill('FF4F46E5'); });

        // Linha 2: Título Executivo
        ws.mergeCells(`${firstCol}2:${lastCol}2`);
        ws.getRow(2).height = 36;
        const cTitle = ws.getCell(`${firstCol}2`);
        cTitle.value = `  ${String(cfg.title || 'RELATÓRIO FINANCEIRO').toUpperCase()}`;
        cTitle.font = font({ bold: true, size: 17, color: { argb: 'FFFFFFFF' } });
        cTitle.fill = fill('FF0F172A');
        cTitle.alignment = { vertical: 'middle', horizontal: 'left' };

        // Linha 3: Subtítulo & Metadados
        ws.mergeCells(`${firstCol}3:${lastCol}3`);
        ws.getRow(3).height = 22;
        const periodText = cfg.period || getPeriodLabel(cfg.month, cfg.year);
        const cSub = ws.getCell(`${firstCol}3`);
        cSub.value = `  Competência: ${periodText}   •   Emitido em: ${nowFormatted()}${cfg.filterSummary ? '   •   ' + cfg.filterSummary : ''}`;
        cSub.font = font({ size: 10, italic: true, color: { argb: 'FFCBD5E1' } });
        cSub.fill = fill('FF1E293B');
        cSub.alignment = { vertical: 'middle', horizontal: 'left' };

        ws.getRow(4).height = 8;

        // Linha 5: KPIs Executivos
        ws.getRow(5).height = 30;
        if (Array.isArray(cfg.kpis) && cfg.kpis.length > 0 && colCount >= 2) {
            const kpis = cfg.kpis.slice(0, colCount);
            const baseSpan = Math.floor(colCount / kpis.length) || 1;
            let cIdx = 0;
            kpis.forEach((kpi, kIdx) => {
                const startIdx = cIdx;
                const endIdx = (kIdx === kpis.length - 1) ? (colCount - 1) : Math.min(colCount - 1, cIdx + baseSpan - 1);
                cIdx = endIdx + 1;
                if (startIdx >= colCount) return;

                const startL = colLetters[startIdx];
                const endL = colLetters[Math.max(startIdx, endIdx)];
                if (startL !== endL) {
                    try { ws.mergeCells(`${startL}5:${endL}5`); } catch (e) {}
                }
                const acc = ACCENT_MAP[kpi.accent || 'indigo'] || ACCENT_MAP.indigo;
                const cell = ws.getCell(`${startL}5`);
                cell.value = `${String(kpi.label || '').toUpperCase()}:  ${kpi.value}`;
                cell.font = font({ bold: true, size: 10.5, color: { argb: acc.xlFg } });
                cell.fill = fill(acc.xlBg);
                cell.alignment = { vertical: 'middle', horizontal: 'center' };
                cell.border = thinBorder('FFFFFFFF');
            });
        }

        ws.getRow(6).height = 8;

        // Linha 7: Cabeçalho da Tabela
        ws.getRow(7).height = 28;
        cols.forEach((col, i) => {
            const cell = ws.getCell(`${colLetters[i]}7`);
            cell.value = String(col.header || '').toUpperCase();
            cell.font = font({ bold: true, size: 10.5, color: { argb: 'FFFFFFFF' } });
            cell.fill = fill('FF1E293B');
            cell.alignment = {
                vertical: 'middle',
                horizontal: col.type === 'currency' ? 'right' : (col.type === 'date' || col.type === 'status' || col.type === 'debtor' || col.type === 'center' ? 'center' : 'left')
            };
            cell.border = {
                bottom: { style: 'medium', color: { argb: 'FF4F46E5' } },
                right: i < colCount - 1 ? { style: 'thin', color: { argb: 'FF334155' } } : undefined
            };
        });

        let rowCursor = 8;
        const firstDataRow = 8;
        const rows = cfg.rows || [];

        rows.forEach((r, idx) => {
            // Linha especial de Seção (para Simulação / Previsão / Análise)
            if (r && r.__section) {
                const sRow = ws.getRow(rowCursor);
                sRow.height = 25;
                const acc = ACCENT_MAP[r.accent || 'indigo'] || ACCENT_MAP.indigo;
                if (colCount > 1) {
                    ws.mergeCells(`${firstCol}${rowCursor}:${colLetters[colCount - 2]}${rowCursor}`);
                }
                const cSec = ws.getCell(`${firstCol}${rowCursor}`);
                cSec.value = `  ${String(r.title || '').toUpperCase()}`;
                cSec.font = font({ bold: true, size: 10.5, color: { argb: acc.xlFg } });
                cSec.fill = fill(acc.xlBg);
                cSec.alignment = { vertical: 'middle', horizontal: 'left' };

                const cSubTot = ws.getCell(`${lastCol}${rowCursor}`);
                if (typeof r.subtotal === 'number') {
                    cSubTot.value = r.subtotal;
                    cSubTot.numFmt = '"R$" #,##0.00;[Red]-"R$" #,##0.00';
                } else {
                    cSubTot.value = r.subtotal || '';
                }
                cSubTot.font = font({ bold: true, size: 10.5, color: { argb: acc.xlFg } });
                cSubTot.fill = fill(acc.xlBg);
                cSubTot.alignment = { vertical: 'middle', horizontal: 'right' };
                rowCursor++;
                return;
            }

            const xlRow = ws.getRow(rowCursor);
            xlRow.height = 22;
            const rowBg = idx % 2 === 1 ? 'FFF8FAFC' : 'FFFFFFFF';

            cols.forEach((col, cIdx) => {
                const L = colLetters[cIdx];
                const cell = ws.getCell(`${L}${rowCursor}`);
                const rawVal = r[col.key];

                cell.fill = fill(rowBg);
                cell.border = thinBorder('FFE2E8F0');
                cell.font = font({ size: 10, color: { argb: 'FF1E293B' } });

                if (col.type === 'currency') {
                    const num = parseBRL(rawVal);
                    cell.value = num;
                    cell.numFmt = '"R$" #,##0.00;[Red]-"R$" #,##0.00';
                    cell.alignment = { vertical: 'middle', horizontal: 'right' };
                    cell.font = font({ size: 10, bold: true, color: { argb: num < 0 ? 'FFDC2626' : 'FF0F172A' } });
                } else if (col.type === 'status') {
                    const label = normalizeStatus(rawVal);
                    const sc = getStatusColors(label);
                    cell.value = label;
                    cell.fill = fill(sc.xlBg);
                    cell.font = font({ size: 9.5, bold: true, color: { argb: sc.xlFg } });
                    cell.alignment = { vertical: 'middle', horizontal: 'center' };
                } else if (col.type === 'debtor') {
                    const label = rawVal || 'Definir';
                    const dc = getDebtorColors(label);
                    cell.value = label;
                    cell.alignment = { vertical: 'middle', horizontal: 'center' };
                    if (dc) {
                        cell.fill = fill(dc.xlBg);
                        cell.font = font({ size: 9.5, bold: true, color: { argb: dc.xlFg } });
                    }
                } else if (col.type === 'date' || col.type === 'center') {
                    cell.value = col.type === 'date' ? fmtDate(rawVal) : (rawVal ?? '-');
                    cell.alignment = { vertical: 'middle', horizontal: 'center' };
                    cell.font = font({ size: 10, color: { argb: 'FF475569' } });
                } else {
                    cell.value = rawVal ?? '-';
                    cell.alignment = { vertical: 'middle', horizontal: 'left', wrapText: false };
                    if (cIdx === 0 || col.bold) {
                        cell.font = font({ size: 10, bold: true, color: { argb: 'FF0F172A' } });
                    }
                }
            });

            ws.getCell(`A${rowCursor}`).fill = fill('FFFFFFFF');
            ws.getCell(`${endSpacerCol}${rowCursor}`).fill = fill('FFFFFFFF');
            rowCursor++;
        });

        const lastDataRow = rowCursor - 1;

        // AutoFilter nas colunas se não houver linhas mescladas de seção
        const hasSectionRows = rows.some((r) => r && r.__section);
        if (!hasSectionRows && lastDataRow >= firstDataRow) {
            ws.autoFilter = `${firstCol}7:${lastCol}${lastDataRow}`;
        }

        // Linha de Total Geral
        if (cfg.showTotal !== false && lastDataRow >= firstDataRow) {
            const totRow = ws.getRow(rowCursor);
            totRow.height = 28;
            cols.forEach((col, cIdx) => {
                const L = colLetters[cIdx];
                const cell = ws.getCell(`${L}${rowCursor}`);
                cell.fill = fill('FF0F172A');
                cell.font = font({ bold: true, size: 11, color: { argb: 'FFFFFFFF' } });
                cell.border = { top: { style: 'medium', color: { argb: 'FF4F46E5' } } };

                if (col.type === 'currency') {
                    if (typeof cfg.overrideTotal === 'number') {
                        cell.value = cfg.overrideTotal;
                    } else if (!hasSectionRows) {
                        cell.value = { formula: `SUM(${L}${firstDataRow}:${L}${lastDataRow})` };
                    } else {
                        const sum = rows.filter((x) => !x.__section).reduce((acc, x) => acc + parseBRL(x[col.key]), 0);
                        cell.value = sum;
                    }
                    cell.numFmt = '"R$" #,##0.00;[Red]-"R$" #,##0.00';
                    cell.alignment = { vertical: 'middle', horizontal: 'right' };
                } else if (cIdx === Math.max(0, colCount - 2)) {
                    cell.value = cfg.totalLabel || 'TOTAL GERAL';
                    cell.alignment = { vertical: 'middle', horizontal: 'right' };
                    cell.font = font({ bold: true, size: 10.5, color: { argb: 'FFA5B4FC' } });
                } else if (cIdx === 0) {
                    const itemCount = rows.filter((x) => !x.__section).length;
                    cell.value = `  ${itemCount} ${itemCount === 1 ? 'registro' : 'registros'}`;
                    cell.alignment = { vertical: 'middle', horizontal: 'left' };
                    cell.font = font({ italic: true, size: 9.5, color: { argb: 'FF94A3B8' } });
                }
            });
        }

        // ── ABA 2: RESUMO EXECUTIVO (OPCIONAL / AUTOMÁTICA) ──────────────────
        if (Array.isArray(cfg.summaryTables) && cfg.summaryTables.length > 0) {
            const wsSum = wb.addWorksheet('📊 Resumo Executivo', {
                views: [{ showGridLines: false }],
                pageSetup: { paperSize: 9, orientation: 'portrait', fitToPage: true }
            });
            wsSum.columns = [
                { width: 3 },
                { width: 34 },
                { width: 14 },
                { width: 22 },
                { width: 16 },
                { width: 32 },
                { width: 3 }
            ];

            wsSum.getRow(1).height = 6;
            ['B', 'C', 'D', 'E', 'F'].forEach((L) => { wsSum.getCell(`${L}1`).fill = fill('FF4F46E5'); });

            wsSum.mergeCells('B2:F2');
            wsSum.getRow(2).height = 34;
            const stTitle = wsSum.getCell('B2');
            stTitle.value = `  RESUMO EXECUTIVO — ${String(cfg.title || '').toUpperCase()}`;
            stTitle.font = font({ bold: true, size: 14, color: { argb: 'FFFFFFFF' } });
            stTitle.fill = fill('FF0F172A');
            stTitle.alignment = { vertical: 'middle', horizontal: 'left' };

            wsSum.mergeCells('B3:F3');
            wsSum.getRow(3).height = 20;
            const stSub = wsSum.getCell('B3');
            stSub.value = `  Competência: ${periodText}   •   Emitido em: ${nowFormatted()}`;
            stSub.font = font({ size: 9.5, italic: true, color: { argb: 'FFCBD5E1' } });
            stSub.fill = fill('FF1E293B');
            stSub.alignment = { vertical: 'middle', horizontal: 'left' };

            let sRow = 5;
            cfg.summaryTables.forEach((st) => {
                if (!st.items || st.items.length === 0) return;
                wsSum.mergeCells(`B${sRow}:F${sRow}`);
                wsSum.getRow(sRow).height = 24;
                const secHdr = wsSum.getCell(`B${sRow}`);
                secHdr.value = `  ${String(st.title || '').toUpperCase()}`;
                secHdr.font = font({ bold: true, size: 11, color: { argb: 'FF3730A3' } });
                secHdr.fill = fill('FFE0E7FF');
                secHdr.alignment = { vertical: 'middle', horizontal: 'left' };
                sRow++;

                const hdrs = [st.labelHeader || 'Descrição', 'Qtd.', 'Valor (R$)', '% Part.', 'Distribuição'];
                wsSum.getRow(sRow).height = 24;
                ['B', 'C', 'D', 'E', 'F'].forEach((L, idx) => {
                    const c = wsSum.getCell(`${L}${sRow}`);
                    c.value = hdrs[idx];
                    c.font = font({ bold: true, size: 10, color: { argb: 'FFFFFFFF' } });
                    c.fill = fill('FF334155');
                    c.alignment = { vertical: 'middle', horizontal: (idx === 0 || idx === 4) ? 'left' : (idx === 1 ? 'center' : 'right') };
                });
                sRow++;

                const grand = st.items.reduce((a, b) => a + (parseFloat(b.amount) || 0), 0);
                const grandQty = st.items.reduce((a, b) => a + (parseInt(b.count || 0, 10)), 0);

                st.items.forEach((it, idx) => {
                    wsSum.getRow(sRow).height = 21;
                    const bg = idx % 2 === 1 ? 'FFF8FAFC' : 'FFFFFFFF';
                    const amt = parseFloat(it.amount) || 0;
                    const pct = grand > 0 ? amt / grand : 0;

                    const cB = wsSum.getCell(`B${sRow}`);
                    cB.value = it.label;
                    cB.font = font({ bold: true, size: 10, color: { argb: 'FF1E293B' } });
                    cB.fill = fill(bg);
                    cB.border = thinBorder();

                    const cC = wsSum.getCell(`C${sRow}`);
                    cC.value = it.count ?? '-';
                    cC.alignment = { horizontal: 'center', vertical: 'middle' };
                    cC.font = font({ size: 10, color: { argb: 'FF475569' } });
                    cC.fill = fill(bg);
                    cC.border = thinBorder();

                    const cD = wsSum.getCell(`D${sRow}`);
                    cD.value = amt;
                    cD.numFmt = '"R$" #,##0.00;[Red]-"R$" #,##0.00';
                    cD.alignment = { horizontal: 'right', vertical: 'middle' };
                    cD.font = font({ bold: true, size: 10, color: { argb: 'FF0F172A' } });
                    cD.fill = fill(bg);
                    cD.border = thinBorder();

                    const cE = wsSum.getCell(`E${sRow}`);
                    cE.value = pct;
                    cE.numFmt = '0.0%';
                    cE.alignment = { horizontal: 'right', vertical: 'middle' };
                    cE.font = font({ size: 10, color: { argb: 'FF4F46E5' } });
                    cE.fill = fill(bg);
                    cE.border = thinBorder();

                    // Barra visual proporcional (fórmula viva: acompanha edições do % )
                    const cF = wsSum.getCell(`F${sRow}`);
                    cF.value = { formula: `REPT("█",ROUND(E${sRow}*28,0))`, result: '█'.repeat(Math.round(pct * 28)) };
                    cF.font = font({ size: 10, color: { argb: 'FF257DE0' } });
                    cF.alignment = { horizontal: 'left', vertical: 'middle' };
                    cF.fill = fill(bg);
                    cF.border = thinBorder();
                    sRow++;
                });

                // Total do bloco
                wsSum.getRow(sRow).height = 24;
                ['B', 'C', 'D', 'E', 'F'].forEach((L) => {
                    wsSum.getCell(`${L}${sRow}`).fill = fill('FF0F172A');
                    wsSum.getCell(`${L}${sRow}`).font = font({ bold: true, size: 10, color: { argb: 'FFFFFFFF' } });
                });
                wsSum.getCell(`B${sRow}`).value = 'TOTAL';
                wsSum.getCell(`C${sRow}`).value = grandQty || '';
                wsSum.getCell(`C${sRow}`).alignment = { horizontal: 'center', vertical: 'middle' };
                wsSum.getCell(`D${sRow}`).value = grand;
                wsSum.getCell(`D${sRow}`).numFmt = '"R$" #,##0.00';
                wsSum.getCell(`D${sRow}`).alignment = { horizontal: 'right', vertical: 'middle' };
                wsSum.getCell(`E${sRow}`).value = 1;
                wsSum.getCell(`E${sRow}`).numFmt = '0.0%';
                wsSum.getCell(`E${sRow}`).alignment = { horizontal: 'right', vertical: 'middle' };

                sRow += 2;
            });
        }

        // ── ABA 3: PAINEL GRÁFICO (imagens em alta resolução + dados) ────────
        let xlCharts = [];
        try { xlCharts = await resolveCharts(cfg, 'excel'); } catch (e) { console.warn('Gráficos do Excel indisponíveis', e); }
        if (xlCharts.length) {
            const wsG = wb.addWorksheet('📈 Painel Gráfico', {
                views: [{ showGridLines: false }],
                pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
            });
            // 13 colunas de largura 11 → dois gráficos lado a lado (B:G e I:N)
            wsG.columns = [{ width: 3 }, ...Array.from({ length: 13 }, () => ({ width: 11 })), { width: 3 }];
            const gFirst = 'B', gLast = 'N';
            wsG.getRow(1).height = 6;
            for (let c = 2; c <= 14; c++) wsG.getCell(1, c).fill = fill('FF4F46E5');
            wsG.mergeCells(`${gFirst}2:${gLast}2`);
            wsG.getRow(2).height = 34;
            const gt = wsG.getCell('B2');
            gt.value = `  PAINEL GRÁFICO — ${String(cfg.title || '').toUpperCase()}`;
            gt.font = font({ bold: true, size: 15, color: { argb: 'FFFFFFFF' } });
            gt.fill = fill('FF0F172A');
            gt.alignment = { vertical: 'middle', horizontal: 'left' };
            wsG.mergeCells(`${gFirst}3:${gLast}3`);
            wsG.getRow(3).height = 20;
            const gs = wsG.getCell('B3');
            gs.value = `  Competência: ${periodText}   •   Emitido em: ${nowFormatted()}`;
            gs.font = font({ size: 9.5, italic: true, color: { argb: 'FFCBD5E1' } });
            gs.fill = fill('FF1E293B');
            gs.alignment = { vertical: 'middle', horizontal: 'left' };

            // Destaques
            let gRow = 5;
            const gInsights = xlCharts.map((c) => c.caption).filter(Boolean).slice(0, 4);
            gInsights.forEach((t) => {
                wsG.mergeCells(`B${gRow}:N${gRow}`);
                const c = wsG.getCell(`B${gRow}`);
                c.value = `   •  ${t}`;
                c.font = font({ size: 10.5, color: { argb: 'FF312E81' } });
                c.fill = fill('FFEEF2FF');
                c.alignment = { vertical: 'middle', horizontal: 'left' };
                wsG.getRow(gRow).height = 20;
                gRow++;
            });
            if (gInsights.length) gRow++;

            const IMG_W = 540;              // px
            const ROW_PX = 20;              // altura padrão da linha (15pt)
            for (let i = 0; i < xlCharts.length; i += 2) {
                const pair = xlCharts.slice(i, i + 2);
                const titleRow = gRow;
                let maxRows = 0;
                pair.forEach((c, j) => {
                    const startCol = j === 0 ? 2 : 9;     // B ou I
                    const endCol = j === 0 ? 7 : 14;      // G ou N
                    wsG.mergeCells(titleRow, startCol, titleRow, endCol);
                    const tc = wsG.getCell(titleRow, startCol);
                    tc.value = `  ${String(c.title || '').toUpperCase()}`;
                    tc.font = font({ bold: true, size: 10.5, color: { argb: 'FF0F172A' } });
                    tc.fill = fill('FFF1F5F9');
                    tc.border = { left: { style: 'thick', color: { argb: 'FF4F46E5' } } };
                    tc.alignment = { vertical: 'middle', horizontal: 'left' };
                    const ih = Math.round(IMG_W * (c.aspect || 0.47));
                    const imgId = wb.addImage({ base64: dataUrlToBase64(c.dataUrl), extension: 'png' });
                    wsG.addImage(imgId, { tl: { col: startCol - 1 + 0.1, row: titleRow + 0.25 }, ext: { width: IMG_W, height: ih } });
                    const rowsUsed = Math.ceil(ih / ROW_PX) + 1;
                    maxRows = Math.max(maxRows, rowsUsed);
                    if (c.caption) {
                        c.__captionCol = startCol; c.__captionEnd = endCol;
                    }
                });
                wsG.getRow(titleRow).height = 22;
                const capRow = titleRow + maxRows + 1;
                pair.forEach((c) => {
                    if (!c.__captionCol) return;
                    wsG.mergeCells(capRow, c.__captionCol, capRow, c.__captionEnd);
                    const cc = wsG.getCell(capRow, c.__captionCol);
                    cc.value = `  ${c.caption}`;
                    cc.font = font({ size: 9.5, italic: true, color: { argb: 'FF64748B' } });
                });
                gRow = capRow + 2;
            }

            // Dados que alimentam os gráficos (tabela auditável)
            const dataCharts = xlCharts.filter((c) => Array.isArray(c.items) && c.items.length);
            dataCharts.forEach((c) => {
                wsG.mergeCells(`B${gRow}:N${gRow}`);
                const h = wsG.getCell(`B${gRow}`);
                h.value = `  DADOS — ${String(c.title || '').toUpperCase()}`;
                h.font = font({ bold: true, size: 10, color: { argb: 'FF3730A3' } });
                h.fill = fill('FFE0E7FF');
                wsG.getRow(gRow).height = 22;
                gRow++;
                const hdr = [['B', 'D', 'Item'], ['E', 'F', 'Valor (R$)'], ['G', 'G', '% Part.'], ['H', 'N', 'Distribuição']];
                hdr.forEach(([a, b, t]) => {
                    if (a !== b) wsG.mergeCells(`${a}${gRow}:${b}${gRow}`);
                    const x = wsG.getCell(`${a}${gRow}`);
                    x.value = t;
                    x.font = font({ bold: true, size: 9.5, color: { argb: 'FFFFFFFF' } });
                    x.fill = fill('FF334155');
                    x.alignment = { vertical: 'middle', horizontal: t === 'Item' || t === 'Distribuição' ? 'left' : 'right' };
                });
                gRow++;
                const sorted = c.items.map((it) => ({ label: it.label, amount: parseBRL(it.amount) }))
                    .filter((it) => it.amount !== 0).sort((a, b) => b.amount - a.amount);
                const first = gRow;
                const last = gRow + sorted.length - 1;
                sorted.forEach((it, k) => {
                    const bg = k % 2 ? 'FFF8FAFC' : 'FFFFFFFF';
                    wsG.mergeCells(`B${gRow}:D${gRow}`);
                    wsG.mergeCells(`E${gRow}:F${gRow}`);
                    wsG.mergeCells(`H${gRow}:N${gRow}`);
                    const a = wsG.getCell(`B${gRow}`);
                    a.value = it.label; a.font = font({ size: 10, bold: true, color: { argb: 'FF1E293B' } }); a.fill = fill(bg);
                    const v = wsG.getCell(`E${gRow}`);
                    v.value = it.amount; v.numFmt = '"R$" #,##0.00;[Red]-"R$" #,##0.00';
                    v.font = font({ size: 10, bold: true }); v.fill = fill(bg); v.alignment = { horizontal: 'right' };
                    const pc = wsG.getCell(`G${gRow}`);
                    pc.value = { formula: `IFERROR(E${gRow}/SUM($E$${first}:$E$${last}),0)` };
                    pc.numFmt = '0.0%'; pc.font = font({ size: 10, color: { argb: 'FF4F46E5' } }); pc.fill = fill(bg);
                    const br = wsG.getCell(`H${gRow}`);
                    br.value = { formula: `REPT("█",ROUND(G${gRow}*60,0))` };
                    br.font = font({ size: 10, color: { argb: 'FF257DE0' } }); br.fill = fill(bg);
                    gRow++;
                });
                gRow++;
            });
        }

        const buffer = await wb.xlsx.writeBuffer();
        const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = cfg.fileName || `Relatorio_${getFileStamp(cfg.month, cfg.year)}.xlsx`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 5000);
        notify('Planilha Excel Executiva gerada com sucesso!', 'success');
    }

    // =========================================================================
    // 3. MOTOR DE IMAGEM HD EXECUTIVA (ZERO FLICKER — 100% NO CLONE OCULTO)
    // =========================================================================
    async function generateExecutiveImage(cfg) {
        if (typeof html2canvas === 'undefined') {
            notify('Biblioteca html2canvas não carregada.', 'error');
            return;
        }
        const target = typeof cfg.element === 'string' ? document.querySelector(cfg.element) : cfg.element;
        if (!target) {
            notify('Área do relatório não encontrada para captura.', 'error');
            return;
        }

        notify('Gerando imagem executiva em alta definição...', 'info');

        // Marca o elemento alvo com um atributo temporário leve (não altera layout nem pisca a página!)
        const captureToken = 'fp-cap-' + Date.now();
        target.setAttribute('data-fp-capture-id', captureToken);

        const theme = document.documentElement.getAttribute('data-theme') || 'default';
        const bgMap = { light: '#e6ebf2', default: '#111827', dark: '#07080b' };
        const cardMap = { light: '#f8fafc', default: '#1f2937', dark: '#12141b' };
        const textMap = { light: '#1e293b', default: '#f8fafc', dark: '#fafafa' };
        const mutedMap = { light: '#52637a', default: '#94a3b8', dark: '#a1a1aa' };
        const borderMap = { light: '#cbd5e1', default: '#374151', dark: '#232632' };

        const bgColor = bgMap[theme] || '#111827';
        const periodText = cfg.period || getPeriodLabel(cfg.month, cfg.year);
        const liveCanvases = Array.from(target.querySelectorAll('canvas'));

        // Coleta valores vivos de inputs e selects sem alterar visualmente a tela
        const liveInputValues = Array.from(target.querySelectorAll('input')).map((inp) => ({
            value: inp.value,
            checked: inp.checked,
            type: inp.type
        }));
        const liveSelectIndices = Array.from(target.querySelectorAll('select')).map((sel) => ({
            selectedIndex: sel.selectedIndex,
            selectedText: sel.options[sel.selectedIndex]?.text || sel.value || ''
        }));

        try {
            const captureWidth = 1280;
            const pad = 36;
            const estimatedRows = target.querySelectorAll('tbody tr').length;
            const estimatedHeight = Math.max(target.scrollHeight * 0.72, estimatedRows * 38 + 520, 600);

            const MAX_GPU_DIM = 11500;
            const MAX_GPU_AREA = 26000000;
            let safeScale = 2;
            if ((estimatedHeight * safeScale + pad * 2) > MAX_GPU_DIM) {
                safeScale = (MAX_GPU_DIM - pad * 2) / estimatedHeight;
            }
            if ((captureWidth * safeScale) * (estimatedHeight * safeScale) > MAX_GPU_AREA) {
                safeScale = Math.min(safeScale, Math.sqrt(MAX_GPU_AREA / (captureWidth * estimatedHeight)));
            }
            safeScale = Math.max(0.55, Math.min(2, Number(safeScale.toFixed(2))));

            const buildCloneHandler = () => (clonedDoc) => {
                const clonedEl = clonedDoc.querySelector(`[data-fp-capture-id="${captureToken}"]`);
                if (!clonedEl) return;

                // 1. Copia regras CSSOM dinâmicas (ex.: Tailwind CDN) caso algum <style> tenha textContent vazio
                Array.from(document.styleSheets).forEach((sheet) => {
                    try {
                        if (sheet.ownerNode && sheet.ownerNode.tagName === 'STYLE' && !sheet.ownerNode.textContent.trim() && sheet.cssRules) {
                            const cssText = Array.from(sheet.cssRules).map((r) => r.cssText).join('\n');
                            if (cssText) {
                                const st = clonedDoc.createElement('style');
                                st.textContent = cssText;
                                clonedDoc.head.appendChild(st);
                            }
                        }
                    } catch (e) {}
                });

                // 2. CSS dedicado para o clone oculto (corrige baseline FontMetrics, animações, line-clamp e oculta controles interativos)
                const fixStyle = clonedDoc.createElement('style');
                fixStyle.textContent = `
                    img[src^="data:image/gif;base64,R0lGODlhAQAB"] {
                        display: inline !important;
                        vertical-align: baseline !important;
                    }
                    *, *::before, *::after {
                        animation: none !important;
                        animation-delay: 0s !important;
                        animation-duration: 0s !important;
                        transition: none !important;
                        backdrop-filter: none !important;
                        -webkit-backdrop-filter: none !important;
                    }
                    .animate-slide-up, .animate-fade-in, .animate-scale-in,
                    .animate-slide-in, .animate-slide-in-right, .fp-export-capturing {
                        opacity: 1 !important;
                        transform: none !important;
                        visibility: visible !important;
                    }
                    #sidebar, .fp-topbar, #toast-container, #loading-overlay,
                    #fp-command-palette, #fp-scroll-top-btn, #mobile-menu-overlay {
                        display: none !important;
                    }
                    body {
                        display: block !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        overflow: visible !important;
                        height: auto !important;
                    }
                    .reminder-card, .reminder-card.paid, .reminder-card.added {
                        transform: none !important;
                        box-shadow: none !important;
                    }
                    .reminder-card span {
                        display: block !important;
                        -webkit-line-clamp: unset !important;
                        -webkit-box-orient: unset !important;
                        overflow: visible !important;
                        line-height: 1.2 !important;
                        white-space: normal !important;
                    }
                    .fp-export-capturing table th { padding-top: 10px !important; padding-bottom: 10px !important; }
                    .fp-export-capturing table td { padding-top: 8px !important; padding-bottom: 8px !important; vertical-align: middle !important; }
                    .fp-export-capturing .sort-icon,
                    .fp-export-capturing .sort-icon-invoice { display: none !important; }
                `;
                clonedDoc.head.appendChild(fixStyle);

                // 3. Aplica classe de captura SOMENTE no clone (a página real não pisca!)
                clonedEl.classList.add('fp-export-capturing');
                clonedEl.style.setProperty('opacity', '1', 'important');
                clonedEl.style.setProperty('transform', 'none', 'important');
                clonedEl.style.setProperty('animation', 'none', 'important');
                clonedEl.style.setProperty('max-width', 'none', 'important');
                clonedEl.style.setProperty('width', (captureWidth - 64) + 'px', 'important');
                clonedEl.style.setProperty('margin', '0 auto', 'important');

                // Oculta barras de meses e pílulas de filtro interativas no relatório exportado
                [
                    '#months-bar', '#receitas-months-bar', '#despesas-months-bar',
                    '#loans-months-bar', '#cards-months-bar', '#account-months-bar',
                    '#analytics-months-bar', '#simulacao-months-bar', '#debug-months-bar',
                    '#invoice-status-pills', '#revenue-status-pills', '#expense-status-pills',
                    '#loan-status-pills', '#account-status-pills'
                ].forEach((sel) => {
                    const el = clonedEl.querySelector(sel);
                    if (!el) return;
                    // Esconde o container da barra de meses ou linha de pílulas
                    const wrapper = el.id.includes('status-pills') ? el.parentElement : el.parentElement;
                    if (wrapper && wrapper !== clonedEl) wrapper.style.setProperty('display', 'none', 'important');
                    else el.style.setProperty('display', 'none', 'important');
                });

                // Hook customizado no clone (ex.: expandir as 3 seções da Simulação sem mexer na tela real!)
                if (typeof cfg.onCloneCapture === 'function') {
                    cfg.onCloneCapture(clonedDoc, clonedEl);
                }

                // Sincroniza inputs e selects no clone e converte para elementos de texto/pílula perfeitamente alinhados
                const clonedInputs = Array.from(clonedEl.querySelectorAll('input'));
                clonedInputs.forEach((inp, i) => {
                    const state = liveInputValues[i];
                    if (!state) return;
                    inp.value = state.value;
                    if (inp.closest('td') && (state.type === 'text' || state.type === 'date')) {
                        const sp = clonedDoc.createElement('span');
                        sp.className = inp.className;
                        sp.textContent = state.type === 'date' ? fmtDate(state.value) : state.value;
                        sp.style.cssText = 'display:block;border:none;background:transparent;padding:2px 4px;line-height:1.3;';
                        if (inp.classList.contains('text-right')) sp.style.textAlign = 'right';
                        inp.replaceWith(sp);
                    }
                });

                const clonedSelects = Array.from(clonedEl.querySelectorAll('select'));
                clonedSelects.forEach((sel, i) => {
                    const state = liveSelectIndices[i];
                    const txt = state ? state.selectedText : (sel.options[sel.selectedIndex]?.text || sel.value || '');
                    if (sel.classList.contains('status-select')) {
                        const pill = clonedDoc.createElement('span');
                        pill.className = sel.className;
                        pill.textContent = txt;
                        pill.style.cssText = 'display:inline-block;padding:4px 12px;line-height:1.25;border-radius:9999px;font-size:11.5px;font-weight:600;text-align:center;min-width:88px;';
                        sel.replaceWith(pill);
                    }
                });

                // Ajusta tags de devedor para centralização óptica perfeita
                clonedEl.querySelectorAll('.debtor-tag, .status-badge').forEach((tag) => {
                    tag.style.display = 'inline-block';
                    tag.style.lineHeight = '1.25';
                    tag.style.padding = '4px 10px';
                });

                // Insere cabeçalho e rodapé executivos SOMENTE no clone
                const headerEl = clonedDoc.createElement('div');
                headerEl.style.cssText = `
                    display:flex;align-items:center;justify-content:space-between;gap:16px;
                    padding:18px 22px;margin-bottom:20px;border-radius:14px;
                    background:${cardMap[theme]};border:1px solid ${borderMap[theme]};
                    border-left:5px solid #4f46e5;
                `;
                headerEl.innerHTML = `
                    <div>
                        <div style="font-size:11px;font-weight:700;letter-spacing:0.08em;color:#6366f1;text-transform:uppercase;line-height:1.3;">
                            Financeiro Pro • Relatório Oficial
                        </div>
                        <div style="font-size:22px;font-weight:800;color:${textMap[theme]};margin-top:3px;line-height:1.25;">
                            ${cfg.title || 'Relatório Financeiro'}
                        </div>
                        ${cfg.subtitle ? `<div style="font-size:12px;color:${mutedMap[theme]};margin-top:3px;line-height:1.3;">${cfg.subtitle}</div>` : ''}
                    </div>
                    <div style="text-align:right;">
                        <div style="display:inline-block;padding:6px 14px;line-height:1.25;border-radius:8px;background:#4f46e5;color:#ffffff;font-weight:700;font-size:13px;">
                            ${periodText}
                        </div>
                        <div style="font-size:11px;color:${mutedMap[theme]};margin-top:6px;line-height:1.2;">
                            Emitido em ${nowFormatted()}
                        </div>
                    </div>
                `;

                const footerEl = clonedDoc.createElement('div');
                footerEl.style.cssText = `
                    display:flex;align-items:center;justify-content:space-between;
                    padding:12px 18px;margin-top:20px;border-radius:10px;
                    background:${cardMap[theme]};border:1px solid ${borderMap[theme]};
                    font-size:11px;color:${mutedMap[theme]};line-height:1.3;
                `;
                footerEl.innerHTML = `
                    <span><strong>Financeiro Pro</strong> • Gestão Financeira Inteligente</span>
                    <span>Competência: <strong>${periodText}</strong> • Documento gerado automaticamente</span>
                `;

                clonedEl.insertBefore(headerEl, clonedEl.firstChild);
                clonedEl.appendChild(footerEl);

                // Copia os pixels vivos dos gráficos Chart.js
                if (liveCanvases.length > 0) {
                    const clonedCanvases = Array.from(clonedEl.querySelectorAll('canvas'));
                    liveCanvases.forEach((srcCv, i) => {
                        const dstCv = clonedCanvases[i];
                        if (srcCv && dstCv && srcCv.width > 0 && srcCv.height > 0) {
                            dstCv.width = srcCv.width;
                            dstCv.height = srcCv.height;
                            const ctx2d = dstCv.getContext('2d');
                            if (ctx2d) ctx2d.drawImage(srcCv, 0, 0);
                        }
                    });
                }

                if (clonedDoc.defaultView) {
                    clonedDoc.defaultView.scrollTo(0, 0);
                }
            };

            const runCapture = (sc) => html2canvas(target, {
                backgroundColor: bgColor,
                useCORS: true,
                scale: sc,
                logging: false,
                scrollX: 0,
                scrollY: 0,
                windowWidth: captureWidth,
                onclone: buildCloneHandler()
            });

            const isCanvasUniformOrEmpty = (cv) => {
                try {
                    if (!cv || cv.width === 0 || cv.height === 0) return true;
                    const ctx = cv.getContext('2d');
                    if (!ctx) return true;
                    let base = null;
                    for (let sy = 10; sy < cv.height; sy += Math.max(12, Math.floor(cv.height / 25))) {
                        const row = ctx.getImageData(0, sy, Math.min(cv.width, 900), 1).data;
                        for (let x = 0; x < row.length; x += 24) {
                            if (row[x + 3] === 0) continue;
                            const key = `${row[x]},${row[x + 1]},${row[x + 2]}`;
                            if (base === null) base = key;
                            else if (base !== key) return false;
                        }
                    }
                    return true;
                } catch (e) {
                    return false;
                }
            };

            let canvas = await runCapture(safeScale);
            if (isCanvasUniformOrEmpty(canvas)) {
                const fallbackScale = Math.max(0.45, Math.min(1, (7400 - pad * 2) / estimatedHeight));
                canvas = await runCapture(Number(fallbackScale.toFixed(2)));
            }

            const padScaled = Math.round(pad * (canvas.width / Math.max(captureWidth - 64, 1)));
            const marginPx = Math.max(20, Math.min(48, padScaled || 32));
            const framed = document.createElement('canvas');
            framed.width = canvas.width + marginPx * 2;
            framed.height = canvas.height + marginPx * 2;
            const fctx = framed.getContext('2d');
            fctx.fillStyle = bgColor;
            fctx.fillRect(0, 0, framed.width, framed.height);
            fctx.drawImage(canvas, marginPx, marginPx);

            const fileName = cfg.fileName || `Relatorio_${getFileStamp(cfg.month, cfg.year)}.png`;
            await new Promise((resolve) => {
                if (typeof framed.toBlob === 'function') {
                    framed.toBlob((blob) => {
                        if (blob) {
                            const blobUrl = URL.createObjectURL(blob);
                            const link = document.createElement('a');
                            link.download = fileName;
                            link.href = blobUrl;
                            document.body.appendChild(link);
                            link.click();
                            link.remove();
                            setTimeout(() => URL.revokeObjectURL(blobUrl), 8000);
                        } else {
                            const link = document.createElement('a');
                            link.download = fileName;
                            link.href = framed.toDataURL('image/png');
                            link.click();
                        }
                        resolve();
                    }, 'image/png', 1.0);
                } else {
                    const link = document.createElement('a');
                    link.download = fileName;
                    link.href = framed.toDataURL('image/png');
                    link.click();
                    resolve();
                }
            });
            notify('Imagem HD exportada com sucesso!', 'success');
        } catch (err) {
            console.error('Erro ao exportar imagem HD:', err);
            notify('Falha ao gerar imagem HD.', 'error');
        } finally {
            target.removeAttribute('data-fp-capture-id');
        }
    }

    // Helper para montar resumos agrupados automaticamente (Status / Devedor / Categoria)
    function buildGroupSummary(items, keyFn, amountFn) {
        const map = {};
        items.forEach((item) => {
            const label = keyFn(item) || 'Outros';
            const amt = parseBRL(amountFn(item));
            if (!map[label]) map[label] = { label, count: 0, amount: 0 };
            map[label].count += 1;
            map[label].amount += amt;
        });
        return Object.values(map).sort((a, b) => b.amount - a.amount);
    }

    window.ExportPro = {
        pdf: generateExecutivePDF,
        excel: generateExecutiveExcel,
        image: generateExecutiveImage,
        fmtBRL,
        parseBRL,
        fmtDate,
        getPeriodLabel,
        getFileStamp,
        normalizeStatus,
        buildGroupSummary,
    };
})();
