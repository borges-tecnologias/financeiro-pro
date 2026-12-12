# Financeiro Pro — Documentação da API

O sistema expõe duas APIs:

| API | Endereço | Autenticação | Uso |
|---|---|---|---|
| **API do aplicativo** (v1) | `api/mobile.php?op=…` | Token *Bearer* | App Android (sincronização offline) e integrações |
| **API interna do portal** | `includes/api.php?action=…` | Sessão do navegador (cookie) | Telas do próprio portal web |

Todas as respostas são JSON em UTF-8 com o campo `success` (`true`/`false`) e, em caso de erro, `message`.

---

## 1. API do aplicativo (`api/mobile.php`)

### 1.1 Convenções

- **Base:** `https://seu-dominio/api/mobile.php?op=<operação>`
- **Corpo:** JSON (`Content-Type: application/json`), exceto `upload` (multipart).
- **Autenticação:** `Authorization: Bearer <token>` (alternativa: cabeçalho `X-Auth-Token`).
- **Toda resposta** inclui `server_time` (milissegundos, relógio do servidor) e `api_version` (`1`).
- **Datas:** `AAAA-MM-DD`. **Carimbos de sincronização:** `AAAA-MM-DD HH:MM:SS.mmm`.
- **Identificação de registros:** cada registro tem um `uuid` global (coluna `sync_uuid`). Referências entre
  tabelas usam uuid (`card_uuid`, `category_uuid`), nunca o `id` numérico.

| HTTP | Significado |
|---|---|
| 200 | Sucesso (ou falha de negócio com `success:false`) |
| 400 | Requisição inválida |
| 401 | Não autenticado / token expirado (`"auth": false` → o app deve pedir login) |
| 403 | Conta desativada |
| 404 | Operação ou arquivo inexistente |
| 409 | Anexo para registro ainda não sincronizado |
| 429 | Muitas tentativas de login (10 falhas por IP em 15 min) |

### 1.2 Operações

| Método | Operação | Autenticação | Descrição |
|---|---|---|---|
| GET | `ping` | não | Verifica se a API está disponível |
| POST | `login` | não | Gera um token para o aparelho |
| GET | `me` | sim | Dados do usuário do token |
| POST | `logout` | sim | Revoga o token atual |
| POST | `pull` | sim | Baixa alterações desde os cursores |
| POST | `push` | sim | Envia criações, edições e exclusões |
| GET | `file` | sim | Baixa um anexo (PDF/imagem) |
| POST | `upload` | sim | Envia um anexo de um registro |

#### `ping`
```http
GET /api/mobile.php?op=ping
```
```json
{ "success": true, "server_time": 1797067924708, "api_version": 1 }
```

#### `login`
```http
POST /api/mobile.php?op=login
Content-Type: application/json

{ "username": "maria", "password": "••••••", "otp": "123456", "device": "Motorola Edge 50" }
```
- `otp` só é exigido quando o usuário tem 2FA (Google Authenticator) ativo. Sem ele a resposta é
  `{"success": false, "need_otp": true}` — peça o código e repita a chamada.
- O token vale **365 dias**; no banco fica apenas o hash SHA-256 (tabela `api_tokens`).

```json
{ "success": true, "token": "q8Yt…", "user": { "id": 1, "username": "maria", "name": "Maria Silva" } }
```

#### `me` / `logout`
```http
GET  /api/mobile.php?op=me       Authorization: Bearer <token>
POST /api/mobile.php?op=logout   Authorization: Bearer <token>
```

#### `pull` — receber alterações
```http
POST /api/mobile.php?op=pull
Authorization: Bearer <token>

{ "cursors": { "invoices": "2026-12-12 06:17:02.123|845", "categories": "" }, "tomb": 120, "limit": 1500 }
```
- `cursors`: por tabela, a posição `"<updated_at>|<id>"` devolvida na rodada anterior (vazio = desde o início).
- `tomb`: último `tomb_cursor` recebido (exclusões).
- `limit`: 50 a 1500 registros por tabela (padrão 1500).

```json
{
  "success": true,
  "tables": {
    "invoices": {
      "rows": [ { "uuid": "…", "id": 845, "updated_at": "2026-12-12 06:17:02.123",
                  "vendor": "Celesc", "invoice_date": "2026-12-10", "amount": 270.87, "status": "pago", … } ],
      "cursor": "2026-12-12 06:17:02.123|845",
      "more": false
    }
  },
  "tombstones": [ { "table": "expenses", "uuid": "…" } ],
  "tomb_cursor": 131,
  "settings": { "debtor_names": "…", "split_familia_analytics": "1", "…": "…" },
  "more": false
}
```
- Repita o `pull` enquanto `more` for `true`.
- Registros alterados nos últimos 2 segundos ficam para a próxima rodada (evita perder gravações concorrentes).
- `settings` vem sempre completo.

#### `push` — enviar alterações
```http
POST /api/mobile.php?op=push
Authorization: Bearer <token>

{
  "ops": [
    { "table": "expenses", "uuid": "0f1c…", "op": "upsert",
      "data": { "transaction_date": "2026-12-12", "establishment": "Giassi", "amount": 152.30,
                "debtor": "Familia", "status": "pago", "category_uuid": "9a7e…" },
      "base": "2026-12-12 06:10:00.000", "modified_at": 1797067924708 },
    { "table": "invoices", "uuid": "77ab…", "op": "delete", "modified_at": 1797067925000 }
  ]
}
```
- Até **2000** operações por lote. O servidor ordena: tabelas referenciadas primeiro; exclusões delas por último.
- `base`: `updated_at` do registro quando o app o recebeu; `modified_at`: momento da edição no aparelho (ms).
- Criação: envie o registro completo; edição: só os campos alterados.
- Campos `period` (mês/ano) são recalculados pelo servidor a partir da data.

```json
{ "success": true, "results": [
  { "uuid": "0f1c…", "table": "expenses", "status": "ok", "updated_at": "2026-12-12 06:20:11.502" },
  { "uuid": "77ab…", "table": "invoices", "status": "stale" }
] }
```

| `status` | Significado | O que o app faz |
|---|---|---|
| `ok` | Gravado (`updated_at` = nova versão) | Marca como sincronizado |
| `stale` | O servidor tem versão mais nova (última escrita vence) | Descarta a alteração local; o próximo `pull` traz a do servidor |
| `deleted` | O registro foi excluído no servidor depois da edição | Remove localmente |
| `merged` | Já existia registro com a mesma chave única (ex.: categoria de mesmo nome) | Adota `server_uuid` |
| `error` | Validação falhou (`message`) | Mostra o aviso ao usuário |

Regras que o servidor aplica como o portal web:
- Excluir **despesa, lançamento de conta ou compra de cartão** move para a lixeira (`*_trash`).
- Excluir **fatura ou receita** apaga também seus anexos.
- Mudar a situação de uma fatura marca `status_manual = 1` (não é mais recalculada pela data).
- Receita com `is_salary = true` atualiza o salário do responsável no mês.

#### `file` — baixar anexo
```http
GET /api/mobile.php?op=file&path=../envios/2026/dezembro/Celesc-Fatura-10-12-2026.pdf
Authorization: Bearer <token>
```
Só entrega arquivos dentro de `envios/`. O tipo (`Content-Type`) é detectado pelo conteúdo.

#### `upload` — enviar anexo
```http
POST /api/mobile.php?op=upload
Authorization: Bearer <token>
Content-Type: multipart/form-data

table=invoices  uuid=77ab…  kind=receipt  file=@comprovante.jpg
```
| `table` | `kind` permitidos | Coluna |
|---|---|---|
| `invoices` | `file` (fatura), `boleto`, `receipt` (comprovante) | `file_path`, `boleto_path`, `receipt_path` |
| `revenues` | `receipt` | `receipt_path` |
| `expenses` | `receipt` | `receipt_path` |

PDF, JPG, PNG ou WEBP, até 20 MB. Resposta: `{"success": true, "path": "../envios/…"}`.

### 1.3 Tabelas sincronizadas

Tipos: **s** texto · **d** data · **f** decimal · **i** inteiro · **b** booleano · **r** somente leitura ·
**ref** referência por uuid (enviada/recebida como `<campo>_uuid`).

| Tabela | Campos | Obrigatórios | Observações |
|---|---|---|---|
| `categories` | name s, color s | name | nome único |
| `credit_cards` | bank_name s, card_brand s | bank_name | |
| `invoices` | vendor s, invoice_number s, invoice_date d, status s, amount f, devedor s, payment_date d, status_manual b, file_path r, receipt_path r, boleto_path r, upload_date r | vendor, invoice_date, amount | status: `pago` `pendente` `vencido` `a-vencer` |
| `card_transactions` | card ref, purchase_id r, transaction_date d, establishment s, description s, devedor s, details s, amount f, statement_month i, statement_year i, category ref | card, transaction_date, establishment, amount | lixeira |
| `account_transactions` | transaction_date d, establishment s, devedor s, amount f, transaction_month i, transaction_year i, status s, category ref | transaction_date, establishment, amount | status: `pago` `pendente` `não pago`; lixeira |
| `revenues` | transaction_date d, establishment s, debtor s, amount f, is_salary b, status s, receipt_path r, transaction_month i, transaction_year i, category ref | transaction_date, establishment, amount | status: `recebido` `a receber` |
| `expenses` | transaction_date d, establishment s, debtor s, amount f, status s, receipt_path r, transaction_month i, transaction_year i, category ref | transaction_date, establishment, amount | status: `pago` `pendente` `vencido`; lixeira |
| `loans` | loan_date d, description s, lender s, borrower s, amount f, status s, due_date d, loan_month i, loan_year i | loan_date, description, amount | status: `ativo` `pago` `atrasado` |
| `salaries` | debtor_name s, salary_amount f, salary_month i, salary_year i | todos | único por pessoa+mês+ano |
| `category_budgets` | category ref, amount f | category, amount | um por categoria |
| `category_rules` | keyword s, category ref | keyword, category | palavra-chave única |

### 1.4 Exemplo com curl
```bash
BASE=https://seu-dominio/api/mobile.php
TOKEN=$(curl -s -X POST "$BASE?op=login" -H 'Content-Type: application/json' \
  -d '{"username":"maria","password":"SENHA","device":"curl"}' | jq -r .token)
curl -s -X POST "$BASE?op=pull" -H "Authorization: Bearer $TOKEN" -d '{"cursors":{},"tomb":0}' | jq '.tables.invoices.rows | length'
curl -s -X POST "$BASE?op=logout" -H "Authorization: Bearer $TOKEN"
```

### 1.5 Requisitos no servidor
A migração `migrations/001_sync.php` cria as colunas `sync_uuid`/`updated_at_sync`, os gatilhos que as
mantêm e as tabelas `sync_tombstones`, `api_tokens` e `api_login_attempts`. Com *binlog* ativo, criar gatilhos
exige `SET GLOBAL log_bin_trust_function_creators = 1` durante a migração. Erros ficam em
`includes/logs/mobile_api.log.php`.

---

## 2. API interna do portal (`includes/api.php`)

Usada pelas telas do portal; exige sessão autenticada (cookie de login, inclusive "lembrar de mim").
Sem sessão a resposta é **401** `{"success": false, "auth": false}`. Leituras usam **GET**
(`includes/api.php?action=…&month=…&year=…`) e gravações usam **POST** (`FormData` com o campo `action`).

| Módulo | GET (leitura) | POST (gravação) |
|---|---|---|
| Faturas | `get_invoices`, `get_calendar_events`, `get_reminders_status`, `get_default_reminders` | `upload_invoice`, `update_invoice_status`, `update_invoice_field`, `delete_invoice`, `upload_receipt`, `upload_boleto`, `upload_fatura_file`, `toggle_reminder_status` |
| Cartões | `get_cards`, `get_card_transactions`, `get_latest_card_invoice_month`, `get_trashed_card_transactions` | `add_card`, `delete_card`, `upload_card_statement`, `add_card_transaction`, `update_card_transaction_field`, `update_card_category`, `delete_card_transaction`, `delete_all_card_transactions`, `restore_card_transaction`, `hard_delete_card_transaction` |
| Conta corrente | `get_account_transactions`, `get_trashed_account_transactions` | `add_account_transaction`, `update_account_transaction_field`, `inline_update_account`, `delete_account_transaction`, `delete_all_account_transactions`, `restore_account_transaction`, `hard_delete_account_transaction`, `permanent_delete_account_transaction` |
| Receitas | `get_revenues` | `add_revenue`, `update_revenue_field`, `delete_revenue`, `upload_revenue_receipt` |
| Despesas | `get_expenses`, `get_deleted_expenses` | `add_expense`, `update_expense_field`, `delete_expense`, `upload_expense_receipt`, `restore_expense`, `permanent_delete_expense` |
| Empréstimos | `get_loans` | `add_loan`, `update_loan_field`, `delete_loan`, `upload_loan_receipt` |
| Salários | `get_salary` | `save_salary` |
| Categorias e metas | `get_categories`, `get_budgets`, `get_category_trends`, `suggest_category` | `add_category`, `delete_category`, `save_budget`, `update_category_rule`, `guess_category` |
| Análise e relatórios | `get_analytics_data`, `get_full_report`, `get_comparison_data`, `get_yearly_comparison` | — |
| Previsão e simulação | `get_previsao_transactions`, `get_full_forecast`, `get_simulation_data` | `generate_ai_forecast` (requer Ollama local) |
| Anexos | `get_all_attachments`, `download_filtered_attachments_zip` | — |
| Backup | `get_last_backup`, `download_backup`, `cloud_backup_sql`, `cloud_backup_zip`, `cloud_backup_upload` | `create_backup`, `restore_backup`, `upload_restore`, `cloud_backup_dev` |
| Configurações | `get_settings` | `update_setting` |
| Sessão | — | `login`, `logout` |

> A API interna acompanha as telas e pode mudar entre versões. Para integrações externas use a
> **API do aplicativo** (seção 1), que é versionada (`api_version`).

---

## 3. Atualizador (Painel Admin)

`admin/update_action.php` — somente administradores, **POST** com o token CSRF da página `admin/update.php`.

| `step` | Descrição |
|---|---|
| `check` | Consulta a última *release* do GitHub (ou o `VERSION` da branch) e compara com a versão instalada |
| `settings` | Salva repositório, branch e token (`includes/update_settings.php`) |
| `backup` | Backup completo (banco + arquivos) em `backups/` |
| `download` | Baixa o pacote do repositório configurado |
| `upload` | Recebe um pacote `.zip` enviado manualmente (`package`) |
| `inspect` | Extrai, valida e mostra o que vai mudar |
| `apply` | Aplica os arquivos (exceto os protegidos) e as migrações novas |
| `cancel` | Descarta o pacote baixado/enviado |
