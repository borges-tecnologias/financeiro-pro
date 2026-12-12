<?php
/**
 * MODELO de configuração. Copie para includes/config.php e preencha.
 * O includes/config.php é privado: não vai para o GitHub e o atualizador nunca o sobrescreve.
 */
return [
    'app_url' => 'https://seu-dominio.com.br',

    // E-mails de alerta (cron/daily_report.php e cron/weekly_report.php)
    'smtp' => [
        'host'      => 'smtp.seu-provedor.com',
        'port'      => 587,
        'user'      => 'naoresponda@seu-dominio.com.br',
        'pass'      => '',
        'from_name' => 'Portal Financeiro',
    ],

    // Notificações push (PWA) — gere um par com: vendor/bin/web-push generate:vapid
    'vapid' => [
        'subject'     => 'mailto:naoresponda@seu-dominio.com.br',
        'public_key'  => '',
        'private_key' => '',
    ],

    // Backup em nuvem (Google Drive). Credencial em includes/credentials/google_drive_key.php
    'drive' => [
        'sql_file_id' => '',
        'zip_file_id' => '',
        'dev_file_id' => '',
    ],

    // Atualização pelo Painel Admin (Admin → Atualizar)
    'update' => [
        'github_repo'  => '',      // ex.: 'usuario/financeiro-pro'
        'github_token' => '',      // só para repositório privado
        'branch'       => 'main',
    ],
];
