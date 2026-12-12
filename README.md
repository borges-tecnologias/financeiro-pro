# Financeiro Pro

Portal de gestão financeira pessoal/familiar: faturas e boletos, cartões de crédito, conta corrente,
receitas, despesas, empréstimos, análise com gráficos, previsão, exportação executiva em PDF/Excel,
backup, notificações push e API para o aplicativo Android (sincronização offline).

## Requisitos
- PHP 8.1+ com mysqli, zip, curl, mbstring, gd
- MySQL 8 ou MariaDB 10.6+
- Composer (dependências em `vendor/`)

## Instalação

### Pelo navegador (recomendado)
1. Copie os arquivos para a pasta do site e rode `composer install --no-dev`.
2. Abra o site no navegador: enquanto não estiver instalado, qualquer página leva ao `install.php`. O assistente:
   - verifica PHP, extensões, Composer, `mysqldump`/`tar` e as **permissões das pastas**. Quando algo falha,
     mostra o comando `sudo` pronto para corrigir, com o botão **Copiar**;
   - conecta ao **MariaDB ou MySQL** (cria o banco se quiser) e escolhe a collation ideal do servidor;
   - cria o **administrador** com usuário e senha escolhidos, e os responsáveis pelos gastos;
   - gera `includes/db.php` e `includes/config.php`, aplica as migrações e se remove do servidor.
3. Depois de instalado o `install.php` fica bloqueado (se não tiver sido apagado, remova-o).

### Pela linha de comando
1. `composer install --no-dev`
2. Crie o banco e importe a estrutura: `mysql -u USUARIO -p BANCO < install/schema.sql`; depois copie e preencha:
   - `includes/db.example.php` → `includes/db.php` (acesso ao banco)
   - `includes/config.example.php` → `includes/config.php` (URL, SMTP, chaves push, Google Drive)
3. Aplique as migrações: `php migrations/run.php`
   e crie o administrador: `php install/create_admin.php usuario "Seu Nome"`

### Agendamentos
Cron (opcional):
   ```
   0 8 * * *   php /caminho/cron/daily_report.php
   0 8 * * 1   php /caminho/cron/weekly_report.php
   30 8 * * *  php /caminho/cron/push_reminders.php
   ```

## Atualização
No portal: **Admin → Atualizar**.
- Informe o repositório do GitHub (`usuario/repositorio`) e clique em **Verificar atualizações**; ou
- envie manualmente o pacote `.zip` de uma versão.

Antes de aplicar, o sistema oferece um **backup completo** (banco + arquivos), que pode ser desmarcado.
A atualização nunca substitui `includes/db.php`, `includes/config.php`, `includes/credentials/`,
`envios/`, `backups/`, `temp/`, `vendor/` e `.user.ini`, e aplica somente as migrações novas do banco.

### Publicando uma versão
1. Aumente o número em `VERSION` (ex.: `2.0.1`).
2. Envie os arquivos para o GitHub e crie uma *Release* com a tag `v2.0.1`
   (opcional: anexe o `.zip` do pacote à release).
3. Nas instalações: **Admin → Atualizar → Verificar atualizações**.

Sem releases, o atualizador usa o arquivo `VERSION` da branch configurada.

## Documentação
- [docs/API.md](docs/API.md) — API do aplicativo (`api/mobile.php`), API interna do portal e atualizador
- [docs/CHANGELOG.md](docs/CHANGELOG.md) — histórico de versões

## Migrações do banco
Arquivos `migrations/NNN_nome.php` que retornam `function (mysqli $conn): array`. São aplicadas em ordem e
registradas na tabela `fp_migrations` (cada uma roda uma única vez).
