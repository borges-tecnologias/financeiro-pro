# Changelog

Todas as mudanças relevantes do Financeiro Pro. Formato baseado em
[Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/); versões seguem [SemVer](https://semver.org/lang/pt-BR/).

## [2.0.0] — 2026-12-12

Primeira versão pública.

### Adicionado
- **Atualizador no Painel Admin** (Admin → Atualizar): verifica novas versões no GitHub (release ou branch),
  aceita pacote `.zip` enviado manualmente, oferece **backup completo antes** (pode ser desmarcado), mostra o
  progresso por etapas e preserva os arquivos privados da instalação.
- **Migrações versionadas do banco** (`migrations/`, tabela `fp_migrations`, `php migrations/run.php`).
- **API do aplicativo Android** (`api/mobile.php`): login com token e 2FA, sincronização incremental
  bidirecional (pull/push com resolução de conflitos), exclusões propagadas, download e envio de anexos.
- Estrutura de sincronização no banco: `sync_uuid`, `updated_at_sync`, gatilhos, `sync_tombstones`,
  `api_tokens`, `api_login_attempts` (migração `001_sync`).
- Exportação executiva em **PDF e Excel** em todos os módulos, com KPIs, gráficos de impressão
  (ranking, situação, linha do tempo), tabelas coloridas por situação/responsável e aba "Resumo Executivo".
- Temas Branco, Azul e Dark no portal e no Painel Admin.
- **Instalador web** (`install.php`) em 4 etapas, para **MariaDB ou MySQL**: verifica requisitos (PHP, extensões,
  Composer, utilitários de backup) e permissões das pastas, mostrando o comando `sudo` de correção com botão
  **Copiar**; testa a conexão (e cria o banco, se quiser); cria o administrador com usuário e senha escolhidos;
  gera `includes/db.php`/`includes/config.php`, aplica as migrações e se autoexclui. Fica bloqueado após a instalação
  e o atualizador nunca o envia para uma instalação existente.
- Sistema ainda não instalado (sem `includes/db.php`): as páginas (`index.php`, `login.php`, Painel Admin…)
  **redirecionam automaticamente para o `install.php`**; as APIs respondem `503` em JSON e os scripts de linha de
  comando (cron, migrações) mostram um aviso claro em vez de erro fatal.
- Instalação pela linha de comando: `install/schema.sql` (estrutura sem dados, compatível com MySQL 5.7+/8.x e
  MariaDB 10.3+) e `install/create_admin.php`.
- Documentação: `README.md`, `docs/API.md` e este changelog.

### Alterado
- Senhas e chaves saíram do código para `includes/config.php` (privado; modelo em `includes/config.example.php`):
  SMTP dos e-mails de alerta, chaves VAPID das notificações push e IDs do backup no Google Drive.
- Credenciais do banco ficam somente em `includes/db.php` (`includes/database.php` apenas o inclui).
- Rotina de backup centralizada em `includes/backup.php` (usada pelo módulo Backup e pelo atualizador).

### Corrigido
- **Restaurar backup** (do servidor ou do computador) falhava com `ERROR 1419 … SUPER privilege and binary logging
  is enabled` em servidores com binlog ativo. Os gatilhos e o `DEFINER` do dump agora são ignorados na importação e
  recriados em seguida com o usuário da instalação. Se o servidor ainda bloquear, os dados são restaurados e a tela
  mostra o comando pronto (com botão **Copiar**) para concluir: `php migrations/run.php --sync`.

### Segurança
- Rotas da API interna exigem sessão autenticada; cabeçalhos de segurança em todas as respostas.
- Backups com nome imprevisível e download somente autenticado.
- Scripts de `cron/` só executam pela linha de comando (acesso pelo navegador retorna 403).
- Logs gravados em arquivos protegidos (`includes/logs/*.log.php`).
- Pacote de atualização validado (caminhos inseguros, estrutura e versão) antes de aplicar.
