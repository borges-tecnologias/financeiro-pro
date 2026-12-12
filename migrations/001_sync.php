<?php
/**
 * Migração 001 — Infraestrutura de sincronização do app Android.
 * Idempotente: só cria o que falta (colunas, índices, tabelas e gatilhos).
 *
 * Executada automaticamente pelo atualizador (Admin → Atualizar) ou via terminal:
 *   php migrations/run.php
 *
 * Observação: com binlog ativo, criar gatilhos exige SUPER ou
 *   SET GLOBAL log_bin_trust_function_creators = 1;  (só durante a migração)
 */
return function (mysqli $conn): array {
    $log = [];
    $q = function (string $sql) use ($conn, &$log) {
        $log[] = strtok(trim($sql), "\n");
        if (!$conn->query($sql)) throw new RuntimeException($conn->error . ' — em: ' . strtok(trim($sql), "\n"));
    };
    $has_col = fn($t, $c) => $conn->query("SHOW COLUMNS FROM `$t` LIKE '" . $conn->real_escape_string($c) . "'")->num_rows > 0;
    $has_index = fn($t, $i) => $conn->query("SHOW INDEX FROM `$t` WHERE Key_name = '" . $conn->real_escape_string($i) . "'")->num_rows > 0;
    $has_table = fn($t) => $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'")->num_rows > 0;
    $has_trigger = fn($n) => $conn->query("SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = '"
        . $conn->real_escape_string($n) . "'")->num_rows > 0;

    $synced = ['categories', 'credit_cards', 'invoices', 'card_transactions', 'account_transactions',
               'revenues', 'expenses', 'loans', 'salaries', 'category_budgets', 'category_rules', 'settings'];
    $trash  = ['card_transactions_trash', 'account_transactions_trash', 'expenses_trash'];

    $q("CREATE TABLE IF NOT EXISTS sync_tombstones (
        id BIGINT NOT NULL AUTO_INCREMENT,
        table_name VARCHAR(64) NOT NULL,
        sync_uuid CHAR(36) NOT NULL,
        deleted_at DATETIME(3) NOT NULL,
        PRIMARY KEY (id),
        KEY idx_tomb_uuid (sync_uuid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("CREATE TABLE IF NOT EXISTS api_tokens (
        id INT NOT NULL AUTO_INCREMENT,
        user_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        device_name VARCHAR(120) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_used_at DATETIME DEFAULT NULL,
        expires_at DATETIME NOT NULL,
        revoked TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY uq_token_hash (token_hash),
        KEY idx_token_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("CREATE TABLE IF NOT EXISTS api_login_attempts (
        id INT NOT NULL AUTO_INCREMENT,
        ip VARCHAR(64) NOT NULL,
        attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_attempt_ip (ip, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    foreach (array_merge($synced, $trash) as $t) {
        if (!$has_table($t)) continue;
        if (!$has_col($t, 'sync_uuid')) $q("ALTER TABLE `$t` ADD COLUMN sync_uuid CHAR(36) NULL");
        if (!$has_col($t, 'updated_at_sync')) $q("ALTER TABLE `$t` ADD COLUMN updated_at_sync DATETIME(3) NULL");
    }

    foreach ($synced as $t) {
        if (!$has_table($t)) continue;
        $conn->query("UPDATE `$t` SET sync_uuid = UUID() WHERE sync_uuid IS NULL OR sync_uuid = ''");
        $conn->query("UPDATE `$t` SET updated_at_sync = NOW(3) WHERE updated_at_sync IS NULL");
        if (!$has_index($t, "uq_{$t}_sync_uuid")) $q("ALTER TABLE `$t` ADD UNIQUE KEY `uq_{$t}_sync_uuid` (sync_uuid)");
        if (!$has_index($t, "idx_{$t}_sync_upd")) $q("ALTER TABLE `$t` ADD KEY `idx_{$t}_sync_upd` (updated_at_sync)");

        if (!$has_trigger("trg_{$t}_sync_bi")) $q("CREATE TRIGGER `trg_{$t}_sync_bi` BEFORE INSERT ON `$t` FOR EACH ROW BEGIN
            IF NEW.sync_uuid IS NULL OR NEW.sync_uuid = '' THEN SET NEW.sync_uuid = UUID(); END IF;
            SET NEW.updated_at_sync = NOW(3);
        END");
        if (!$has_trigger("trg_{$t}_sync_bu")) $q("CREATE TRIGGER `trg_{$t}_sync_bu` BEFORE UPDATE ON `$t` FOR EACH ROW BEGIN
            IF NEW.sync_uuid IS NULL OR NEW.sync_uuid = '' THEN SET NEW.sync_uuid = OLD.sync_uuid; END IF;
            SET NEW.updated_at_sync = NOW(3);
        END");
        if (!$has_trigger("trg_{$t}_sync_ad")) $q("CREATE TRIGGER `trg_{$t}_sync_ad` AFTER DELETE ON `$t` FOR EACH ROW BEGIN
            IF OLD.sync_uuid IS NOT NULL THEN
                INSERT INTO sync_tombstones (table_name, sync_uuid, deleted_at) VALUES ('$t', OLD.sync_uuid, NOW(3));
            END IF;
        END");
    }
    if (!$log) $log[] = 'Estrutura de sincronização já estava completa.';
    return $log;
};
