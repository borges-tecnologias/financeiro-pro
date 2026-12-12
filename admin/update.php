<?php
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/updater.php';

if (empty($_SESSION['fp_update_csrf'])) $_SESSION['fp_update_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['fp_update_csrf'];
$settings = fp_update_settings();
$localVersion = fp_local_version();

$backups = [];
if ($r = $conn->query("SELECT file_name, file_size, created_at FROM backups ORDER BY created_at DESC, id DESC LIMIT 5")) {
    $backups = $r->fetch_all(MYSQLI_ASSOC);
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

require_once 'includes/header.php';
?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-3">
            <i class="fa-solid fa-cloud-arrow-down text-indigo-400"></i>
            Atualização do Sistema
        </h1>
        <p class="text-sm text-gray-400 mt-1">Atualize o Financeiro Pro a partir do GitHub ou de um pacote .zip, com backup antes.</p>
    </div>
    <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-indigo-500/15 text-indigo-400 border border-indigo-500/30">
        Versão instalada: v<?php echo $h($localVersion); ?>
    </span>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Coluna principal -->
    <div class="lg:col-span-2 space-y-6">
        <!-- GitHub -->
        <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h2 class="text-lg font-bold text-white flex items-center gap-2"><i class="fa-brands fa-github"></i> Atualizar pelo GitHub</h2>
                    <p class="text-sm text-gray-400 mt-1">
                        <?php if ($settings['github_repo']): ?>
                            Repositório <span class="font-mono text-indigo-300"><?php echo $h($settings['github_repo']); ?></span>
                            · branch <span class="font-mono text-indigo-300"><?php echo $h($settings['branch']); ?></span>
                        <?php else: ?>
                            Configure o repositório ao lado para verificar novas versões.
                        <?php endif; ?>
                    </p>
                </div>
                <button id="btn-check" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg inline-flex items-center gap-2 fp-keep-white disabled:opacity-50" <?php echo $settings['github_repo'] ? '' : 'disabled'; ?>>
                    <i class="fa-solid fa-rotate"></i> Verificar atualizações
                </button>
            </div>
            <div id="check-result" class="mt-5 hidden"></div>
        </div>

        <!-- Upload manual -->
        <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6">
            <h2 class="text-lg font-bold text-white flex items-center gap-2"><i class="fa-solid fa-file-zipper text-amber-400"></i> Enviar pacote manualmente</h2>
            <p class="text-sm text-gray-400 mt-1">Use o .zip da versão pública (o mesmo publicado no GitHub).</p>
            <div class="mt-4 flex flex-col sm:flex-row gap-3">
                <input id="pkg-file" type="file" accept=".zip,application/zip" class="flex-1 text-sm text-gray-300 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-gray-700 file:text-white hover:file:bg-gray-600 bg-gray-900 border border-gray-700 rounded-lg p-1.5">
                <button id="btn-upload" class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 px-4 rounded-lg inline-flex items-center justify-center gap-2 fp-keep-white">
                    <i class="fa-solid fa-upload"></i> Atualizar com este pacote
                </button>
            </div>
        </div>

        <!-- Preservados -->
        <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6">
            <h2 class="text-lg font-bold text-white flex items-center gap-2"><i class="fa-solid fa-shield-halved text-green-400"></i> O que a atualização preserva</h2>
            <p class="text-sm text-gray-400 mt-1 mb-3">Estes itens pertencem a esta instalação e nunca são substituídos pelo pacote:</p>
            <div class="flex flex-wrap gap-2">
                <?php foreach (fp_update_protected() as $p): ?>
                    <span class="px-2.5 py-1 rounded-md text-xs font-mono bg-gray-900 border border-gray-700 text-gray-300"><?php echo $h($p); ?></span>
                <?php endforeach; ?>
            </div>
            <p class="text-xs text-gray-500 mt-3">Banco de dados: só recebe as migrações novas do pacote (pasta <span class="font-mono">migrations/</span>), sem apagar dados.</p>
        </div>
    </div>

    <!-- Coluna lateral -->
    <div class="space-y-6">
        <form id="settings-form" class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6 space-y-4">
            <h2 class="text-lg font-bold text-white flex items-center gap-2"><i class="fa-solid fa-gear text-gray-400"></i> Repositório</h2>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">GitHub (usuario/repositorio)</label>
                <input name="repo" value="<?php echo $h($settings['github_repo']); ?>" placeholder="usuario/financeiro-pro" class="w-full px-3 py-2 bg-gray-900 border border-gray-700 rounded-lg text-white font-mono text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Branch</label>
                <input name="branch" value="<?php echo $h($settings['branch']); ?>" class="w-full px-3 py-2 bg-gray-900 border border-gray-700 rounded-lg text-white font-mono text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Token (só para repositório privado)</label>
                <input name="token" type="password" autocomplete="new-password" placeholder="<?php echo $settings['github_token'] ? '•••••••• (salvo — deixe em branco para manter)' : 'opcional'; ?>" class="w-full px-3 py-2 bg-gray-900 border border-gray-700 rounded-lg text-white font-mono text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <?php if ($settings['github_token']): ?>
                    <label class="mt-2 flex items-center gap-2 text-xs text-gray-400"><input type="checkbox" name="clear_token" class="accent-red-500"> Remover token salvo</label>
                <?php endif; ?>
            </div>
            <button class="w-full bg-gray-700 hover:bg-gray-600 text-white font-semibold py-2 px-4 rounded-lg">Salvar</button>
        </form>

        <div class="bg-gray-800 rounded-lg shadow-lg border border-gray-700 p-6">
            <h2 class="text-lg font-bold text-white flex items-center gap-2"><i class="fa-solid fa-box-archive text-purple-400"></i> Últimos backups</h2>
            <?php if (!$backups): ?>
                <p class="text-sm text-gray-400 mt-2">Nenhum backup registrado.</p>
            <?php else: ?>
                <ul class="mt-3 space-y-2 text-sm">
                    <?php foreach ($backups as $b): ?>
                        <li class="flex justify-between gap-3">
                            <span class="text-gray-300"><?php echo $h(date('d/m/Y H:i', strtotime($b['created_at']))); ?></span>
                            <span class="text-gray-500"><?php echo $h(round($b['file_size'] / 1048576, 1)); ?> MB</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="text-xs text-gray-500 mt-3">Para restaurar, use o módulo Backup do portal.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal: confirmação -->
<div id="confirm-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-xl shadow-2xl w-full max-w-lg p-6">
        <h3 class="text-xl font-bold text-white flex items-center gap-2"><i class="fa-solid fa-triangle-exclamation text-amber-400"></i> Atualizar o sistema</h3>
        <p id="confirm-text" class="text-sm text-gray-300 mt-3"></p>
        <label class="mt-5 flex items-start gap-3 p-4 rounded-lg bg-gray-900 border border-gray-700 cursor-pointer">
            <input id="opt-backup" type="checkbox" checked class="mt-1 w-4 h-4 accent-indigo-500">
            <span>
                <span class="block font-semibold text-white">Fazer backup completo antes de atualizar (recomendado)</span>
                <span class="block text-xs text-gray-400 mt-0.5">Banco de dados + arquivos, salvo em backups/. Pode levar alguns minutos.</span>
            </span>
        </label>
        <p id="no-backup-warn" class="hidden text-xs text-amber-400 mt-2"><i class="fa-solid fa-circle-exclamation"></i> Sem backup, não haverá como voltar à versão atual se algo der errado.</p>
        <div class="mt-6 flex justify-end gap-3">
            <button id="btn-cancel" class="px-4 py-2 rounded-lg bg-gray-700 hover:bg-gray-600 text-white font-semibold">Cancelar</button>
            <button id="btn-go" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold fp-keep-white inline-flex items-center gap-2"><i class="fa-solid fa-play"></i> Atualizar agora</button>
        </div>
    </div>
</div>

<!-- Modal: progresso -->
<div id="progress-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-xl shadow-2xl w-full max-w-lg p-6">
        <h3 class="text-xl font-bold text-white">Atualizando…</h3>
        <p class="text-xs text-gray-400 mt-1">Não feche esta página até terminar.</p>
        <ul id="steps" class="mt-5 space-y-3"></ul>
        <div id="progress-result" class="mt-5 hidden"></div>
        <div id="progress-actions" class="mt-6 hidden justify-end gap-3"></div>
    </div>
</div>

<script>
(() => {
    const CSRF = <?php echo json_encode($csrf); ?>;
    const $ = (s) => document.querySelector(s);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let pending = null; // { mode: 'github'|'upload', url?, file? , label }

    async function call(step, data = {}, file = null) {
        const fd = new FormData();
        fd.append('csrf', CSRF); fd.append('step', step);
        Object.entries(data).forEach(([k, v]) => fd.append(k, v));
        if (file) fd.append('package', file);
        let res;
        try { res = await fetch('update_action.php', { method: 'POST', body: fd, credentials: 'same-origin' }); }
        catch (e) { return { success: false, message: 'Falha de rede: ' + e.message }; }
        const txt = await res.text();
        try { return JSON.parse(txt); } catch { return { success: false, message: 'Resposta inesperada do servidor (HTTP ' + res.status + ').' }; }
    }
    const show = (el, on = true) => { el.classList.toggle('hidden', !on); if (el.id.endsWith('modal')) el.classList.toggle('flex', on); };

    // ── Verificar ──
    $('#btn-check')?.addEventListener('click', async () => {
        const btn = $('#btn-check'), box = $('#check-result');
        btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Verificando…';
        const r = await call('check');
        btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Verificar atualizações';
        show(box);
        if (!r.success) {
            box.innerHTML = `<div class="p-4 rounded-lg bg-red-900/40 border border-red-700 text-red-200 text-sm">${esc(r.message)}</div>`;
            return;
        }
        const when = r.published_at ? new Date(r.published_at).toLocaleDateString('pt-BR') : '';
        const notes = r.notes ? `<pre class="mt-3 whitespace-pre-wrap text-xs text-gray-300 bg-gray-900 border border-gray-700 rounded-lg p-3 max-h-60 overflow-auto">${esc(r.notes)}</pre>` : '';
        if (r.update_available) {
            box.innerHTML = `<div class="p-4 rounded-lg bg-indigo-900/30 border border-indigo-600">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div><div class="text-white font-bold">Nova versão disponível: v${esc(r.remote)}</div>
                    <div class="text-xs text-gray-400">${esc(r.name)}${when ? ' · ' + when : ''} · instalada: v${esc(r.local)}</div></div>
                    <button id="btn-update" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg inline-flex items-center gap-2 fp-keep-white"><i class="fa-solid fa-download"></i> Atualizar para v${esc(r.remote)}</button>
                </div>${notes}</div>`;
            $('#btn-update').onclick = () => openConfirm({ mode: 'github', url: r.download, label: 'v' + r.remote });
        } else {
            box.innerHTML = `<div class="p-4 rounded-lg bg-green-900/30 border border-green-700">
                <div class="text-green-200 font-semibold"><i class="fa-solid fa-circle-check"></i> Seu sistema está atualizado (v${esc(r.local)}).</div>
                <div class="text-xs text-gray-400 mt-1">Última no GitHub: v${esc(r.remote)} · ${esc(r.name)}</div>
                <button id="btn-reinstall" class="mt-3 text-xs text-gray-400 hover:text-white underline">Reinstalar v${esc(r.remote)} mesmo assim</button>${notes}</div>`;
            $('#btn-reinstall').onclick = () => openConfirm({ mode: 'github', url: r.download, label: 'v' + r.remote });
        }
    });

    // ── Upload manual ──
    $('#btn-upload').addEventListener('click', () => {
        const f = $('#pkg-file').files[0];
        if (!f) { alert('Escolha o arquivo .zip do pacote.'); return; }
        openConfirm({ mode: 'upload', file: f, label: f.name });
    });

    // ── Configurações ──
    $('#settings-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fm = e.target, token = fm.token.value.trim(), clear = fm.clear_token?.checked;
        const data = { repo: fm.repo.value, branch: fm.branch.value };
        if (clear) data.token = ''; else if (token) data.token = token; else data.keep_token = '1';
        const r = await call('settings', data);
        if (r.success) location.reload(); else alert(r.message);
    });

    // ── Confirmação ──
    function openConfirm(p) {
        pending = p;
        $('#confirm-text').innerHTML = p.mode === 'github'
            ? `O sistema será atualizado para <b>${esc(p.label)}</b> a partir do GitHub.`
            : `O sistema será atualizado com o pacote <b>${esc(p.label)}</b>.`;
        $('#opt-backup').checked = true; show($('#no-backup-warn'), false);
        show($('#confirm-modal'));
    }
    $('#opt-backup').addEventListener('change', (e) => show($('#no-backup-warn'), !e.target.checked));
    $('#btn-cancel').addEventListener('click', () => show($('#confirm-modal'), false));
    $('#btn-go').addEventListener('click', () => { show($('#confirm-modal'), false); run(pending, $('#opt-backup').checked); });

    // ── Execução passo a passo ──
    function addStep(label) {
        const li = document.createElement('li');
        li.className = 'flex items-start gap-3 text-sm';
        li.innerHTML = `<span class="w-5 text-center mt-0.5"><i class="fa-solid fa-spinner fa-spin text-indigo-400"></i></span><span class="flex-1"><span class="text-white">${esc(label)}</span><span class="block text-xs text-gray-400 msg"></span></span>`;
        $('#steps').appendChild(li);
        return (ok, msg) => {
            li.querySelector('span').innerHTML = ok === null ? '<i class="fa-solid fa-minus text-gray-500"></i>'
                : ok ? '<i class="fa-solid fa-circle-check text-green-400"></i>' : '<i class="fa-solid fa-circle-xmark text-red-400"></i>';
            li.querySelector('.msg').textContent = msg || '';
        };
    }
    function finish(ok, html, buttons) {
        const box = $('#progress-result');
        box.innerHTML = `<div class="p-4 rounded-lg text-sm ${ok ? 'bg-green-900/30 border border-green-700 text-green-200' : 'bg-red-900/40 border border-red-700 text-red-200'}">${html}</div>`;
        show(box);
        const act = $('#progress-actions'); act.innerHTML = '';
        buttons.forEach(([label, cls, fn]) => { const b = document.createElement('button'); b.className = cls; b.textContent = label; b.onclick = fn; act.appendChild(b); });
        act.classList.remove('hidden'); act.classList.add('flex');
        window.onbeforeunload = null;
    }
    const BTN = 'px-4 py-2 rounded-lg font-semibold text-white ';
    const closeBtn = ['Fechar', BTN + 'bg-gray-700 hover:bg-gray-600', () => show($('#progress-modal'), false)];

    async function run(p, doBackup) {
        $('#steps').innerHTML = ''; show($('#progress-result'), false);
        $('#progress-actions').classList.add('hidden'); $('#progress-actions').classList.remove('flex');
        show($('#progress-modal'));
        window.onbeforeunload = () => 'Atualização em andamento';

        if (doBackup) {
            const s = addStep('Backup completo (banco + arquivos)');
            const r = await call('backup');
            s(r.success, r.success ? `${r.filename} · ${r.size}` : r.message);
            if (!r.success) return finish(false, 'O backup falhou e a atualização foi interrompida. Nada foi alterado.', [closeBtn]);
        } else {
            addStep('Backup')(null, 'Ignorado por opção do usuário');
        }

        const s2 = addStep(p.mode === 'github' ? 'Baixando pacote do GitHub' : 'Enviando pacote');
        const r2 = p.mode === 'github' ? await call('download', { url: p.url }) : await call('upload', {}, p.file);
        s2(r2.success, r2.message);
        if (!r2.success) return finish(false, esc(r2.message) + '<br>Nada foi alterado.', [closeBtn]);

        const s3 = addStep('Verificando o pacote');
        const r3 = await call('inspect');
        s3(r3.success, r3.message);
        if (!r3.success) { call('cancel'); return finish(false, esc(r3.message) + '<br>Nada foi alterado.', [closeBtn]); }
        if (r3.new + r3.changed === 0) {
            await call('cancel');
            return finish(true, `Nenhum arquivo diferente no pacote v${esc(r3.version)} — o sistema já está igual a ele.`, [closeBtn]);
        }
        if (r3.warnings && r3.warnings.length) {
            const goOn = await new Promise((resolve) => finish(false,
                '<b>Atenção antes de aplicar:</b><ul class="list-disc ml-5 mt-2 space-y-1">' + r3.warnings.map((w) => `<li>${esc(w)}</li>`).join('') + '</ul>',
                [['Cancelar', BTN + 'bg-gray-700 hover:bg-gray-600', () => resolve(false)],
                 ['Aplicar mesmo assim', BTN + 'bg-amber-600 hover:bg-amber-700', () => resolve(true)]]));
            show($('#progress-result'), false); $('#progress-actions').classList.add('hidden'); $('#progress-actions').classList.remove('flex');
            if (!goOn) { await call('cancel'); show($('#progress-modal'), false); return; }
            window.onbeforeunload = () => 'Atualização em andamento';
        }

        const s4 = addStep(`Aplicando v${r3.version} e migrações do banco`);
        const r4 = await call('apply');
        s4(r4.success, r4.message);
        if (!r4.success) {
            return finish(false, esc(r4.message) + (doBackup ? '<br>O backup feito no início permite restaurar a versão anterior.' : ''), [closeBtn]);
        }
        finish(true, `<i class="fa-solid fa-circle-check"></i> ${esc(r4.message)}`,
            [['Recarregar', BTN + 'bg-green-600 hover:bg-green-700', () => location.reload()]]);
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>
