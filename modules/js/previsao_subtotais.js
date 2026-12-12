/**
 * previsao_subtotais.js
 * Consolidação com subtotais para a tela "Previsão" (Cartões, Faturas/Boletos, Débito em Conta).
 * Veja README do pacote anterior para detalhes.
 */
(function () {
  const SECTION_HEADERS = {
    CARTOES: /Previs[aã]o\s*de\s*Cart[oõ]es/i,
    FATURAS: /Faturas\s*\((?:Boletos|B[oó]letos)\)/i,
    DEBITO: /D[eé]bito\s*em\s*Conta/i,
  };

  const FOOTERS = {
    CARTOES: /Total\s*Previs[aã]o\s*Cart[oõ]es/i,
    FATURAS: /Total\s*Faturas/i,
    DEBITO: /Total\s*D[eé]bito\s*em\s*Conta/i,
    CONSOLIDADO: /TOTAL\s*CONSOLIDADO/i,
  };

  function parseBRL(str) {
    if (!str) return 0;
    const s = String(str).trim();
    const cleaned = s.replace(/[^\d,\-\,\.]/g, '').replace(/\.(?=\d{3}(?:,|$))/g, '');
    const normalized = cleaned.replace(',', '.');
    const n = parseFloat(normalized);
    return isNaN(n) ? 0 : n;
  }

  function formatBRL(n) {
    try {
      return n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    } catch {
      const fixed = (Math.round(n * 100) / 100).toFixed(2).replace('.', ',');
      return 'R$ ' + fixed;
    }
  }

  function isRowVisible(row) { return !!(row && row.offsetParent !== null); }
  function lastCellValue(row) {
    const tds = row.querySelectorAll('td');
    if (!tds || tds.length === 0) return 0;
    return parseBRL((tds[tds.length - 1].textContent || ''));
  }

  function findPrevisaoTableRoot() {
    const tables = document.querySelectorAll('table, .table, .data-table');
    for (const tbl of tables) {
      const txt = tbl.textContent || '';
      if (SECTION_HEADERS.CARTOES.test(txt) && FOOTERS.CONSOLIDADO.test(txt)) return tbl;
    }
    const containers = document.querySelectorAll('section, main, div');
    for (const c of containers) {
      const txt = c.textContent || '';
      if (SECTION_HEADERS.CARTOES.test(txt) && FOOTERS.CONSOLIDADO.test(txt)) return c;
    }
    return null;
  }

  function recompute() {
    const root = findPrevisaoTableRoot();
    if (!root) return;

    let currentSection = null;
    let subtotal = { CARTOES: 0, FATURAS: 0, DEBITO: 0 };

    const rows = root.querySelectorAll('tr, .row, .table-row');
    for (const row of rows) {
      if (!isRowVisible(row)) continue;
      const text = (row.textContent || '').trim();

      if (SECTION_HEADERS.CARTOES.test(text)) { currentSection = 'CARTOES'; continue; }
      if (SECTION_HEADERS.FATURAS.test(text)) { currentSection = 'FATURAS'; continue; }
      if (SECTION_HEADERS.DEBITO.test(text))  { currentSection = 'DEBITO';  continue; }

      if (FOOTERS.CARTOES.test(text) || FOOTERS.FATURAS.test(text) ||
          FOOTERS.DEBITO.test(text) || FOOTERS.CONSOLIDADO.test(text)) continue;

      if (currentSection) {
        const value = lastCellValue(row);
        if (value !== 0) subtotal[currentSection] += value;
      }
    }

    function updateFooter(regex, value) {
      const candidates = Array.from(root.querySelectorAll('tr, .row, .table-row'))
        .filter(r => regex.test((r.textContent || '')));
      if (candidates.length) {
        const r = candidates[0];
        const tds = r.querySelectorAll('td, .cell, .table-cell');
        if (tds.length) (tds[tds.length - 1]).textContent = formatBRL(value);
        else {
          const span = r.querySelector('.total-value') || document.createElement('span');
          span.className = 'total-value';
          span.textContent = formatBRL(value);
          r.appendChild(span);
        }
      }
    }

    updateFooter(FOOTERS.CARTOES, subtotal.CARTOES);
    updateFooter(FOOTERS.FATURAS, subtotal.FATURAS);
    updateFooter(FOOTERS.DEBITO, subtotal.DEBITO);
    const consolidated = subtotal.CARTOES + subtotal.FATURAS + subtotal.DEBITO;
    updateFooter(FOOTERS.CONSOLIDADO, consolidated);

    const idMap = [
      ['previsao-transactions-total-footer', subtotal.CARTOES],
      ['previsao-invoices-total-footer', subtotal.FATURAS],
      ['previsao-account-total-footer', subtotal.DEBITO],
      ['previsao-consolidated-total-footer', consolidated],
      ['previsao-consolidated', consolidated]
    ];
    idMap.forEach(([id, val]) => {
      const el = document.getElementById(id);
      if (el) el.textContent = formatBRL(val);
    });

    return subtotal;
  }

  function attachObserver() {
    const root = findPrevisaoTableRoot();
    if (!root) return;
    const obs = new MutationObserver(() => {
      clearTimeout(attachObserver._t);
      attachObserver._t = setTimeout(recompute, 50);
    });
    obs.observe(root, { childList: true, subtree: true, attributes: true });
  }

  window.recomputePrevisaoSubtotais = recompute;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      recompute(); attachObserver();
    });
  } else {
    setTimeout(() => { recompute(); attachObserver(); }, 0);
  }
})();