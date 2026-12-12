/* ============================================================================
   FINANCEIRO PRO — MOTOR DE GRÁFICOS PARA EXPORTAÇÃO (PDF + EXCEL)
   ----------------------------------------------------------------------------
   Gera gráficos em alta resolução, com tema próprio de impressão (fundo branco,
   tinta escura), independentes do tema da tela. As mesmas imagens alimentam o
   PDF executivo e a aba "Painel Gráfico" do Excel.

   Formas usadas (leitura precisa, sem pizza/rosca):
   • ranking   — barras horizontais ordenadas, com valor e % de participação
   • status    — barra 100% segmentada + legenda com valor, % e quantidade
   • timeline  — colunas por data/mês, eixo único, grade discreta
   • live      — redesenho de um gráfico Chart.js da tela no tema de impressão
   ============================================================================ */
(function () {
    'use strict';

    const SCALE = 2;              // densidade (2x = nítido no PDF e no Excel)
    const W = 1000;               // largura lógica em px
    const H = 470;                // altura lógica em px (≈ proporção do card no PDF)
    const FONT = "Inter, 'Helvetica Neue', Helvetica, Arial, sans-serif";

    const INK = {
        surface: '#ffffff',
        primary: '#0f172a',
        secondary: '#64748b',
        muted: '#94a3b8',
        grid: '#e7e7e7',
        track: '#f1f5f9',
    };

    // Paleta categórica validada (ordem fixa, nunca ciclada)
    const SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    const PRIMARY = SERIES[0];
    const OTHER = '#9aa4b2';

    // Paleta de status (reservada; sempre acompanhada de rótulo)
    const STATUS = {
        good: '#0aac23',
        warning: '#fbb315',
        serious: '#f18a59',
        critical: '#dc3c3d',
        neutral: '#94a3b8',
    };

    function statusTone(label) {
        const s = String(label || '').toLowerCase();
        if (/pago|recebid|quitad|ativo|combinad|conciliad/.test(s)) return STATUS.good;
        if (/vencid|atrasad|divergen|falta/.test(s)) return STATUS.critical;
        if (/vencend|a-vencer|a vencer/.test(s)) return STATUS.serious;
        if (/pendent|receber|aberto/.test(s)) return STATUS.warning;
        return STATUS.neutral;
    }

    // ── Formatação ──────────────────────────────────────────────────────────
    const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const fmtBRL = (n) => brl.format(Number(n) || 0);
    const fmtPct = (p) => `${(p * 100).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;

    function fmtCompact(n) {
        const v = Math.abs(n);
        const sign = n < 0 ? '-' : '';
        if (v >= 1e6) return `${sign}R$ ${(v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mi`;
        if (v >= 1e3) return `${sign}R$ ${(v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mil`;
        return `${sign}R$ ${v.toLocaleString('pt-BR', { maximumFractionDigits: 0 })}`;
    }

    // ── Canvas helpers ──────────────────────────────────────────────────────
    function makeCanvas(w = W, h = H) {
        const cv = document.createElement('canvas');
        cv.width = Math.round(w * SCALE);
        cv.height = Math.round(h * SCALE);
        const ctx = cv.getContext('2d');
        ctx.scale(SCALE, SCALE);
        ctx.fillStyle = INK.surface;
        ctx.fillRect(0, 0, w, h);
        ctx.textBaseline = 'middle';
        return { cv, ctx, w, h };
    }

    function font(ctx, size, weight = 400) {
        ctx.font = `${weight} ${size}px ${FONT}`;
    }

    function ellipsize(ctx, text, maxW) {
        const t = String(text ?? '');
        if (ctx.measureText(t).width <= maxW) return t;
        let lo = 0, hi = t.length;
        while (lo < hi) {
            const mid = Math.ceil((lo + hi) / 2);
            if (ctx.measureText(t.slice(0, mid) + '…').width <= maxW) lo = mid; else hi = mid - 1;
        }
        return t.slice(0, lo) + '…';
    }

    /** Retângulo com cantos arredondados só onde indicado (dados ancorados na base). */
    function roundRect(ctx, x, y, w, h, r, corners = { tl: 0, tr: r, br: r, bl: 0 }) {
        if (w <= 0 || h <= 0) return;
        const m = Math.min(r, w / 2, h / 2);
        const c = {
            tl: corners.tl ? m : 0, tr: corners.tr ? m : 0,
            br: corners.br ? m : 0, bl: corners.bl ? m : 0,
        };
        ctx.beginPath();
        ctx.moveTo(x + c.tl, y);
        ctx.lineTo(x + w - c.tr, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + c.tr);
        ctx.lineTo(x + w, y + h - c.br);
        ctx.quadraticCurveTo(x + w, y + h, x + w - c.br, y + h);
        ctx.lineTo(x + c.bl, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - c.bl);
        ctx.lineTo(x, y + c.tl);
        ctx.quadraticCurveTo(x, y, x + c.tl, y);
        ctx.closePath();
        ctx.fill();
    }

    function emptyState(ctx, w, h, msg) {
        font(ctx, 15, 500);
        ctx.fillStyle = INK.muted;
        ctx.textAlign = 'center';
        ctx.fillText(msg || 'Sem dados suficientes para o gráfico', w / 2, h / 2);
        ctx.textAlign = 'left';
    }

    /** Agrupa a cauda em "Outros" para manter no máximo `limit` barras. */
    function foldItems(items, limit) {
        const clean = items
            .map((i) => ({ label: String(i.label || 'Outros'), amount: Number(i.amount) || 0, count: Number(i.count) || 0 }))
            .filter((i) => i.amount > 0)
            .sort((a, b) => b.amount - a.amount);
        if (clean.length <= limit) return clean;
        const head = clean.slice(0, limit - 1);
        const tail = clean.slice(limit - 1);
        head.push({
            label: `Outros (${tail.length})`,
            amount: tail.reduce((s, i) => s + i.amount, 0),
            count: tail.reduce((s, i) => s + i.count, 0),
            folded: true,
        });
        return head;
    }

    // ── 1. RANKING (barras horizontais) ─────────────────────────────────────
    function drawRanking(items, opts = {}) {
        const { cv, ctx, w, h } = makeCanvas();
        const all = foldItems(items, opts.limit || 8);
        if (all.length === 0) { emptyState(ctx, w, h); return cv; }

        // "Outros" vira nota de rodapé: não distorce a escala das barras
        const folded = all.find((d) => d.folded);
        const data = all.filter((d) => !d.folded);
        const total = all.reduce((s, i) => s + i.amount, 0);
        const max = Math.max(...data.map((i) => i.amount));
        const padT = 14, padL = 16, padR = 16;
        const padB = folded ? 46 : 14;
        const LABEL = 21, VALUE = 21, PCT = 18;

        font(ctx, LABEL, 600);
        const labelW = Math.min(w * 0.3, Math.max(...data.map((d) => ctx.measureText(d.label).width)) + 6);
        font(ctx, VALUE, 700);
        const amtW = Math.max(...data.map((d) => ctx.measureText(fmtBRL(d.amount)).width));
        font(ctx, PCT, 500);
        const pctW = ctx.measureText('100,0%').width;
        const valueW = amtW + pctW + 34;

        const x0 = padL + labelW + 14;
        const barMaxW = Math.max(40, w - padR - valueW - x0);
        const slots = Math.max(data.length, 3);               // poucas barras não ficam gigantes
        const rowH = (h - padT - padB) / slots;
        const offsetY = (h - padT - padB - rowH * data.length) / 2;
        const barH = Math.max(12, Math.min(40, rowH * 0.56));

        data.forEach((d, i) => {
            const cy = padT + offsetY + rowH * i + rowH / 2;
            ctx.fillStyle = INK.track;
            roundRect(ctx, x0, cy - barH / 2, barMaxW, barH, 4, { tr: 1, br: 1 });
            const bw = Math.max(3, (d.amount / max) * barMaxW);
            ctx.fillStyle = opts.colorFor ? opts.colorFor(d.label, i) : PRIMARY;
            roundRect(ctx, x0, cy - barH / 2, bw, barH, 4, { tr: 1, br: 1 });

            font(ctx, LABEL, 600);
            ctx.fillStyle = INK.primary;
            ctx.textAlign = 'right';
            ctx.fillText(ellipsize(ctx, d.label, labelW), x0 - 14, cy);

            ctx.textAlign = 'left';
            const vx = x0 + bw + 12;
            const vText = fmtBRL(d.amount);
            font(ctx, VALUE, 700);
            ctx.fillStyle = INK.primary;
            ctx.fillText(vText, vx, cy);
            const vWidth = ctx.measureText(vText).width;
            font(ctx, PCT, 500);
            ctx.fillStyle = INK.secondary;
            ctx.fillText(fmtPct(d.amount / total), vx + vWidth + 14, cy);
        });

        if (folded) {
            font(ctx, PCT, 500);
            ctx.fillStyle = INK.secondary;
            ctx.textAlign = 'left';
            ctx.fillText(`+ ${folded.label.replace(/^Outros/, 'outros itens')}: ${fmtBRL(folded.amount)} (${fmtPct(folded.amount / total)} do total)`, x0, h - 22);
        }
        ctx.textAlign = 'left';
        return cv;
    }

    // ── 2. STATUS (barra 100% segmentada + legenda) ─────────────────────────
    function drawStatus(items) {
        const { cv, ctx, w, h } = makeCanvas();
        const data = foldItems(items, 6);
        if (data.length === 0) { emptyState(ctx, w, h); return cv; }
        const total = data.reduce((s, i) => s + i.amount, 0);

        const padX = 20;
        const barY = 24, barH = 92, gap = 2;
        const usable = w - padX * 2 - gap * (data.length - 1);
        let x = padX;
        data.forEach((d, i) => {
            const sw = Math.max(2, (d.amount / total) * usable);
            ctx.fillStyle = d.folded ? OTHER : statusTone(d.label);
            const corners = { tl: i === 0, bl: i === 0, tr: i === data.length - 1, br: i === data.length - 1 };
            roundRect(ctx, x, barY, sw, barH, 6, corners);
            // % dentro do segmento quando houver espaço
            const pctTxt = fmtPct(d.amount / total);
            font(ctx, 22, 700);
            if (ctx.measureText(pctTxt).width + 16 < sw) {
                const tone = statusTone(d.label);
                ctx.fillStyle = (tone === STATUS.warning) ? '#0b0b0b' : '#ffffff';
                ctx.textAlign = 'center';
                ctx.fillText(pctTxt, x + sw / 2, barY + barH / 2);
                ctx.textAlign = 'left';
            }
            x += sw + gap;
        });

        // Legenda em grade (2 colunas): marcador + nome + valor + % + qtd
        const cols = data.length > 3 ? 2 : 1;
        const colW = (w - padX * 2) / cols;
        const rows = Math.ceil(data.length / cols);
        const rowH = Math.min(96, (h - barY - barH - 40) / rows);
        const top = barY + barH + 40 + rowH * 0.25;
        data.forEach((d, i) => {
            const c = i % cols, r = Math.floor(i / cols);
            const lx = padX + c * colW, ly = top + r * rowH;
            ctx.fillStyle = d.folded ? OTHER : statusTone(d.label);
            roundRect(ctx, lx, ly - 12, 24, 24, 5, { tl: 1, tr: 1, br: 1, bl: 1 });
            font(ctx, 23, 700);
            ctx.fillStyle = INK.primary;
            ctx.fillText(ellipsize(ctx, d.label, colW * 0.42), lx + 36, ly);
            ctx.textAlign = 'right';
            ctx.fillText(fmtBRL(d.amount), lx + colW - 26, ly);
            font(ctx, 18, 500);
            ctx.fillStyle = INK.secondary;
            const meta = `${fmtPct(d.amount / total)}${d.count ? ` · ${d.count} ${d.count === 1 ? 'item' : 'itens'}` : ''}`;
            ctx.fillText(meta, lx + colW - 26, ly + 28);
            ctx.textAlign = 'left';
        });
        return cv;
    }

    // ── 3. TIMELINE (colunas por data) ──────────────────────────────────────
    function drawTimeline(points) {
        const { cv, ctx, w, h } = makeCanvas();
        const data = (points || []).filter((p) => Number.isFinite(p.value));
        if (data.length < 2) { emptyState(ctx, w, h); return cv; }

        const padL = 112, padR = 16, padT = 36, padB = 50;
        const plotW = w - padL - padR, plotH = h - padT - padB;
        const maxV = Math.max(...data.map((p) => p.value), 0);
        const minV = Math.min(...data.map((p) => p.value), 0);
        const niceMax = niceCeil(maxV);
        const niceMin = minV < 0 ? -niceCeil(-minV) : 0;
        const span = (niceMax - niceMin) || 1;
        const yOf = (v) => padT + plotH - ((v - niceMin) / span) * plotH;

        // grade horizontal (4 divisões) + rótulos do eixo
        font(ctx, 17, 500);
        for (let i = 0; i <= 4; i++) {
            const v = niceMin + (span * i) / 4;
            const y = yOf(v);
            ctx.strokeStyle = i === 0 && niceMin === 0 ? '#cbd5e1' : INK.grid;
            ctx.lineWidth = 1;
            ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(w - padR, y); ctx.stroke();
            ctx.fillStyle = INK.secondary;
            ctx.textAlign = 'right';
            ctx.fillText(fmtCompact(v), padL - 10, y);
        }
        ctx.textAlign = 'left';

        const slot = plotW / data.length;
        const barW = Math.max(4, Math.min(44, slot - 4));
        const peakIdx = data.reduce((m, p, i, a) => (p.value > a[m].value ? i : m), 0);
        const labelEvery = Math.ceil(data.length / 12);
        const base = yOf(0);

        data.forEach((p, i) => {
            const cx = padL + slot * i + slot / 2;
            const y = yOf(p.value);
            ctx.fillStyle = p.value < 0 ? STATUS.critical : PRIMARY;
            if (p.value >= 0) roundRect(ctx, cx - barW / 2, y, barW, base - y, 4, { tl: 1, tr: 1 });
            else roundRect(ctx, cx - barW / 2, base, barW, y - base, 4, { bl: 1, br: 1 });

            if (i % labelEvery === 0 || i === data.length - 1) {
                font(ctx, 16, 500);
                ctx.fillStyle = INK.secondary;
                ctx.textAlign = 'center';
                ctx.fillText(p.label, cx, h - padB + 26);
            }
            if (i === peakIdx && p.value > 0) {
                font(ctx, 18, 700);
                ctx.fillStyle = INK.primary;
                ctx.textAlign = 'center';
                ctx.fillText(fmtCompact(p.value), cx, y - 16);
            }
        });
        ctx.textAlign = 'left';
        return cv;
    }

    function niceCeil(v) {
        if (v <= 0) return 1;
        const exp = Math.pow(10, Math.floor(Math.log10(v)));
        const f = v / exp;
        const nice = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10;
        return nice * exp;
    }

    // ── 4. LIVE — redesenha um gráfico Chart.js da tela em tema de impressão ──
    async function drawLive(canvasId) {
        const src = document.getElementById(canvasId);
        if (!src) return null;
        const chart = window.Chart && typeof window.Chart.getChart === 'function' ? window.Chart.getChart(src) : null;

        if (chart && chart.data && Array.isArray(chart.data.datasets) && chart.data.datasets.length) {
            const holder = document.createElement('div');
            holder.style.cssText = `position:fixed;left:-99999px;top:0;width:${W}px;height:${H}px;pointer-events:none;`;
            const cv = document.createElement('canvas');
            cv.width = W; cv.height = H;
            holder.appendChild(cv);
            document.body.appendChild(holder);
            try {
                const type = chart.config.type;
                const isRadial = ['pie', 'doughnut', 'polarArea'].includes(type);
                const datasets = chart.data.datasets.map((ds) => {
                    const copy = {};
                    ['label', 'data', 'type', 'backgroundColor', 'borderColor', 'borderWidth', 'fill', 'tension',
                     'stack', 'order', 'borderDash', 'pointRadius', 'pointBackgroundColor', 'hidden'].forEach((k) => {
                        if (ds[k] !== undefined) copy[k] = Array.isArray(ds[k]) ? ds[k].slice() : ds[k];
                    });
                    if (isRadial) { copy.borderColor = '#ffffff'; copy.borderWidth = 2; }
                    if (copy.type === 'line' || (!copy.type && type === 'line')) {
                        copy.borderWidth = 2;
                        copy.pointRadius = copy.pointRadius ?? 3;
                    }
                    return copy;
                });
                const srcScales = (chart.options && chart.options.scales) || {};
                const scales = {};
                if (!isRadial) {
                    Object.keys(srcScales).forEach((k) => {
                        const s = srcScales[k] || {};
                        const isValueAxis = (chart.options?.indexAxis === 'y') ? k === 'x' : (k === 'y' || s.position === 'left');
                        const ticks = { color: INK.secondary, font: { family: FONT, size: 15, weight: '500' } };
                        if (isValueAxis) ticks.callback = (val) => (typeof val === 'number' ? fmtCompact(val) : val);
                        scales[k] = {
                            stacked: s.stacked, beginAtZero: s.beginAtZero !== false,
                            position: s.position, display: s.display !== false,
                            grid: { color: isValueAxis ? INK.grid : 'transparent' },
                            border: { display: false },
                            ticks,
                        };
                    });
                }
                const bg = {
                    id: 'fpPrintBg',
                    beforeDraw(c) {
                        const g = c.ctx; g.save();
                        g.globalCompositeOperation = 'destination-over';
                        g.fillStyle = INK.surface; g.fillRect(0, 0, c.width, c.height); g.restore();
                    },
                };
                const clone = new window.Chart(cv.getContext('2d'), {
                    type,
                    data: { labels: (chart.data.labels || []).slice(), datasets },
                    options: {
                        responsive: false, animation: false, devicePixelRatio: SCALE,
                        indexAxis: chart.options?.indexAxis,
                        layout: { padding: 12 },
                        plugins: {
                            legend: {
                                display: isRadial || datasets.length > 1,
                                position: isRadial ? 'right' : 'top',
                                labels: { color: INK.primary, font: { family: FONT, size: 15, weight: '600' }, boxWidth: 16, boxHeight: 16, padding: 16 },
                            },
                            title: { display: false },
                            tooltip: { enabled: false },
                            datalabels: { display: false },
                        },
                        scales,
                    },
                    plugins: [bg],
                });
                const url = cv.toDataURL('image/png');
                clone.destroy();
                return { dataUrl: url, aspect: H / W };
            } catch (e) {
                console.warn('ExportCharts: redesenho falhou, usando captura direta.', e);
            } finally {
                holder.remove();
            }
        }

        // Fallback: captura o canvas da tela sobre fundo branco
        if (src.width > 0 && src.height > 0) {
            const off = document.createElement('canvas');
            off.width = src.width; off.height = src.height;
            const o = off.getContext('2d');
            o.fillStyle = '#1f2937'; o.fillRect(0, 0, off.width, off.height);
            o.drawImage(src, 0, 0);
            return { dataUrl: off.toDataURL('image/png'), aspect: off.height / off.width };
        }
        return null;
    }

    // ── Insights automáticos (frases curtas para o PDF/Excel) ────────────────
    function insightFor(spec) {
        const items = foldItems(spec.items || [], 50);
        if (spec.kind === 'timeline') {
            const pts = (spec.points || []).filter((p) => p.value > 0);
            if (pts.length < 2) return null;
            const peak = pts.reduce((m, p) => (p.value > m.value ? p : m), pts[0]);
            return `Pico em ${peak.label}: ${fmtBRL(peak.value)}.`;
        }
        if (items.length === 0) return null;
        const total = items.reduce((s, i) => s + i.amount, 0);
        if (spec.kind === 'status') {
            const late = items.filter((i) => statusTone(i.label) === STATUS.critical);
            const good = items.filter((i) => statusTone(i.label) === STATUS.good);
            const lateV = late.reduce((s, i) => s + i.amount, 0);
            const goodV = good.reduce((s, i) => s + i.amount, 0);
            if (lateV > 0) return `Atenção: ${fmtBRL(lateV)} em atraso (${fmtPct(lateV / total)} do total).`;
            if (goodV > 0) return `${fmtPct(goodV / total)} do valor já está quitado.`;
            return `${items.length} situações diferentes no período.`;
        }
        const top = items[0];
        if (items.length === 1) return `${top.label} responde por 100% do valor.`;
        return `${top.label} lidera com ${fmtPct(top.amount / total)} (${fmtBRL(top.amount)}).`;
    }

    // ── API pública ─────────────────────────────────────────────────────────
    /**
     * Renderiza uma lista de especificações em imagens.
     * spec: { kind: 'ranking'|'status'|'timeline'|'live', title, items?, points?, canvasId? }
     * retorna: [{ title, caption, dataUrl, aspect, items? }]
     */
    async function render(specs) {
        try { if (document.fonts && document.fonts.ready) await document.fonts.ready; } catch (e) { /* ignore */ }
        const out = [];
        for (const spec of specs || []) {
            try {
                let res = null;
                if (spec.kind === 'live') {
                    res = await drawLive(spec.canvasId);
                } else {
                    const cv = spec.kind === 'status' ? drawStatus(spec.items || [])
                        : spec.kind === 'timeline' ? drawTimeline(spec.points || [])
                        : drawRanking(spec.items || [], spec);
                    res = { dataUrl: cv.toDataURL('image/png'), aspect: H / W };
                }
                if (res) out.push({ ...spec, ...res, caption: spec.caption || insightFor(spec) });
            } catch (e) {
                console.warn('ExportCharts: falha ao gerar gráfico', spec && spec.title, e);
            }
        }
        return out;
    }

    window.ExportCharts = {
        render,
        insightFor,
        statusTone,
        palette: { SERIES, STATUS, INK },
        size: { W, H },
    };
})();
