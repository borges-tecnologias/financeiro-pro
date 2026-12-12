-- Financeiro Pro — estrutura do banco (sem dados). Importe uma vez numa instalação nova:
--   mysql -u USUARIO -p BANCO < install/schema.sql   e depois:  php migrations/run.php
SET NAMES utf8mb4;
/*M!999999\- enable the sandbox mode */ 
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
CREATE TABLE IF NOT EXISTS `account_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `devedor` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `transaction_month` int(11) NOT NULL,
  `transaction_year` int(11) NOT NULL,
  `status` enum('pago','pendente','não pago') NOT NULL DEFAULT 'pago',
  `category_id` int(11) DEFAULT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_transactions_sync_uuid` (`sync_uuid`),
  KEY `idx_account_transactions_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `account_transactions_trash` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `original_id` int(11) NOT NULL,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `devedor` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `transaction_month` int(11) NOT NULL,
  `transaction_year` int(11) NOT NULL,
  `status` enum('pago','pendente','não pago') NOT NULL DEFAULT 'pago',
  `category_id` int(11) DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT current_timestamp(),
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `api_login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(64) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_attempt_ip` (`ip`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `device_name` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `revoked` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  KEY `idx_token_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
CREATE TABLE IF NOT EXISTS `auth_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `selector` varchar(255) NOT NULL,
  `validator_hash` varchar(255) NOT NULL,
  `expires` datetime NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `selector` (`selector`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `auth_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `backups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(512) NOT NULL,
  `file_size` bigint(20) DEFAULT NULL COMMENT 'Tamanho em bytes',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `card_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `card_id` int(11) NOT NULL,
  `purchase_id` int(11) DEFAULT NULL,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `devedor` varchar(100) DEFAULT NULL,
  `details` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `statement_month` int(11) NOT NULL,
  `statement_year` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_card_transactions_sync_uuid` (`sync_uuid`),
  KEY `card_id` (`card_id`),
  KEY `idx_purchase_id` (`purchase_id`),
  KEY `idx_card_transactions_sync_upd` (`updated_at_sync`),
  CONSTRAINT `card_transactions_ibfk_1` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `card_transactions_trash` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `original_id` int(11) NOT NULL,
  `card_id` int(11) NOT NULL,
  `purchase_id` int(11) DEFAULT NULL,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `devedor` varchar(50) DEFAULT NULL,
  `details` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `statement_month` int(11) NOT NULL,
  `statement_year` int(11) NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `category_id` int(11) DEFAULT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `color` varchar(7) DEFAULT '#4F46E5',
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `uq_categories_sync_uuid` (`sync_uuid`),
  KEY `idx_categories_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `category_budgets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `category_id` (`category_id`),
  UNIQUE KEY `uq_category_budgets_sync_uuid` (`sync_uuid`),
  KEY `idx_category_budgets_sync_upd` (`updated_at_sync`),
  CONSTRAINT `category_budgets_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `category_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `keyword` varchar(100) NOT NULL,
  `category_id` int(11) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `keyword` (`keyword`),
  UNIQUE KEY `uq_category_rules_sync_uuid` (`sync_uuid`),
  KEY `category_id` (`category_id`),
  KEY `idx_category_rules_sync_upd` (`updated_at_sync`),
  CONSTRAINT `category_rules_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `credit_cards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bank_name` varchar(255) NOT NULL,
  `card_brand` varchar(255) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_credit_cards_sync_uuid` (`sync_uuid`),
  KEY `idx_credit_cards_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `default_reminders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `icon` varchar(100) NOT NULL,
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `display_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `debtor` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pago','pendente','vencido') NOT NULL DEFAULT 'pendente',
  `receipt_path` varchar(512) DEFAULT NULL,
  `transaction_month` int(11) NOT NULL,
  `transaction_year` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_expenses_sync_uuid` (`sync_uuid`),
  KEY `idx_expenses_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `expenses_trash` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `debtor` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pago','pendente','vencido') NOT NULL DEFAULT 'pendente',
  `receipt_path` varchar(512) DEFAULT NULL,
  `transaction_month` int(11) NOT NULL,
  `transaction_year` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `deleted` tinyint(1) DEFAULT 0,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `family_split_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `israel_percentage` decimal(5,2) NOT NULL DEFAULT 50.00,
  `denise_percentage` decimal(5,2) NOT NULL DEFAULT 50.00,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `fp_migrations` (
  `name` varchar(190) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vendor` varchar(255) NOT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `invoice_date` date NOT NULL,
  `status` enum('pago','pendente','vencido','a-vencer') NOT NULL DEFAULT 'pendente',
  `amount` decimal(10,2) NOT NULL,
  `devedor` varchar(255) DEFAULT NULL,
  `file_path` varchar(512) DEFAULT NULL,
  `receipt_path` varchar(512) DEFAULT NULL,
  `boleto_path` varchar(512) DEFAULT NULL,
  `upload_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `payment_date` date DEFAULT NULL,
  `status_manual` tinyint(1) DEFAULT 0,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_sync_uuid` (`sync_uuid`),
  KEY `idx_invoices_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `loans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `loan_date` date NOT NULL,
  `description` varchar(255) NOT NULL,
  `lender` varchar(100) DEFAULT NULL COMMENT 'Quem emprestou o dinheiro',
  `borrower` varchar(100) DEFAULT NULL COMMENT 'Quem pegou o dinheiro emprestado',
  `amount` decimal(10,2) NOT NULL,
  `status` enum('ativo','pago','atrasado') NOT NULL DEFAULT 'ativo',
  `due_date` date DEFAULT NULL,
  `loan_month` int(11) NOT NULL,
  `loan_year` int(11) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loans_sync_uuid` (`sync_uuid`),
  KEY `idx_loans_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `push_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `endpoint` varchar(500) NOT NULL,
  `p256dh` varchar(255) NOT NULL,
  `auth` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `endpoint` (`endpoint`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `push_subscriptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `reminders_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reminder_name` varchar(100) NOT NULL,
  `status_month` int(11) NOT NULL,
  `status_year` int(11) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '0=pendente, 1=adicionada, 2=paga',
  PRIMARY KEY (`id`),
  UNIQUE KEY `reminder_period` (`reminder_name`,`status_month`,`status_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `revenues` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_date` date NOT NULL,
  `establishment` varchar(255) NOT NULL,
  `debtor` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `is_salary` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('recebido','a receber') NOT NULL DEFAULT 'a receber',
  `receipt_path` varchar(512) DEFAULT NULL,
  `transaction_month` int(11) NOT NULL,
  `transaction_year` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_revenues_sync_uuid` (`sync_uuid`),
  KEY `idx_revenues_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `salaries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `debtor_name` varchar(100) NOT NULL,
  `salary_amount` decimal(10,2) NOT NULL,
  `salary_month` int(11) NOT NULL,
  `salary_year` int(11) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `debtor_period` (`debtor_name`,`salary_month`,`salary_year`),
  UNIQUE KEY `uq_salaries_sync_uuid` (`sync_uuid`),
  KEY `idx_salaries_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  `sync_uuid` char(36) DEFAULT NULL,
  `updated_at_sync` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`setting_key`),
  UNIQUE KEY `uq_settings_sync_uuid` (`sync_uuid`),
  KEY `idx_settings_sync_upd` (`updated_at_sync`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE IF NOT EXISTS `sync_tombstones` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `table_name` varchar(64) NOT NULL,
  `sync_uuid` char(36) NOT NULL,
  `deleted_at` datetime(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tomb_uuid` (`sync_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `google_auth_secret` varchar(255) DEFAULT NULL,
  `name` varchar(100) DEFAULT NULL,
  `nivel` enum('administrador','tecnico','operador') NOT NULL DEFAULT 'operador',
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `email` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;
