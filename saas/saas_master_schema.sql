-- ============================================================================
-- EasyRide Clubs SaaS — Master Database Schema
-- Multi-Tenant Registry, Modular Feature Flags, Dunning & Grace Periods
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `easyride_saas_master` 
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `easyride_saas_master`;

-- 1. SaaS Global Configuration Table
CREATE TABLE IF NOT EXISTS `saas_settings` (
    `setting_key` VARCHAR(64) PRIMARY KEY,
    `setting_value` TEXT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default System Settings
INSERT INTO `saas_settings` (`setting_key`, `setting_value`) VALUES
('grace_period_default_days', '14'),
('stripe_mode', 'test'),
('stripe_publishable_key', 'pk_test_...'),
('stripe_secret_key', 'sk_test_...'),
('stripe_webhook_secret', 'whsec_...'),
('iris_merchant_id', ''),
('paypal_enabled', '1'),
('paypal_mode', 'sandbox'),
('paypal_client_id', ''),
('paypal_client_secret', ''),
('paypal_webhook_id', ''),
('paypal_currency', 'EUR'),
('google_pay_enabled', '1'),
('google_pay_merchant_id', ''),
('google_pay_merchant_name', 'EasyRide Clubs'),
('apple_pay_enabled', '1'),
('apple_pay_merchant_id', ''),
('allow_free_solo_tier', '1'),
('app_root_domain', 'theeasyride.eu'),
('stripe_enabled', '1'),
('bank_deposit_enabled', '1'),
('bank_account_holder', 'EasyRide Clubs SaaS'),
('bank_name', 'Eurobank / SEPA Business'),
('bank_iban', 'GR1601401010101002320000123'),
('bank_bic', 'ERBKGRAA'),
('smtp_enabled', '0'),
('smtp_host', ''),
('smtp_port', '587'),
('smtp_encryption', 'tls'),
('smtp_user', ''),
('smtp_pass', ''),
('smtp_from_email', 'noreply@theeasyride.eu'),
('smtp_from_name', 'EasyRide Clubs')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- 2. Tenant Registry (All Club Instances)
CREATE TABLE IF NOT EXISTS `saas_tenants` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(64) NOT NULL UNIQUE COMMENT 'Subdomain slug (e.g. ironriders.easyrider.club)',
    `club_name` VARCHAR(128) NOT NULL,
    `admin_email` VARCHAR(128) NOT NULL,
    `db_name` VARCHAR(64) NOT NULL UNIQUE,
    `db_user` VARCHAR(64) NOT NULL,
    `db_pass` VARCHAR(128) NOT NULL,
    `plan_id` VARCHAR(64) NOT NULL DEFAULT 'rookie',
    `max_members` INT UNSIGNED NOT NULL DEFAULT 25,
    `modules` JSON NOT NULL COMMENT 'Active modular feature flags: ["core", "live_radar", "academy", "treasury", "inventory"]',
    `custom_domain` VARCHAR(128) NULL UNIQUE,
    `status` ENUM('active', 'grace_period', 'suspended', 'archived') NOT NULL DEFAULT 'active',
    `grace_period_days` SMALLINT UNSIGNED NOT NULL DEFAULT 14,
    `grace_start_at` DATETIME NULL COMMENT 'Timestamp when payment renewal failed and grace period began',
    `current_period_end` DATETIME NULL,
    `stripe_customer_id` VARCHAR(128) NULL,
    `stripe_subscription_id` VARCHAR(128) NULL,
    `paypal_order_id` VARCHAR(128) NULL,
    `paypal_subscription_id` VARCHAR(128) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_slug` (`slug`),
    INDEX `idx_status` (`status`),
    INDEX `idx_custom_domain` (`custom_domain`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Billing & Invoices History Table
CREATE TABLE IF NOT EXISTS `saas_invoices` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tenant_id` INT UNSIGNED NOT NULL,
    `amount_cents` INT UNSIGNED NOT NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'EUR',
    `payment_gateway` VARCHAR(32) NOT NULL DEFAULT 'stripe',
    `gateway_invoice_id` VARCHAR(128) NULL,
    `status` ENUM('paid', 'open', 'uncollectible', 'refunded') NOT NULL DEFAULT 'paid',
    `paid_at` DATETIME NULL,
    `pdf_receipt_url` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`tenant_id`) REFERENCES `saas_tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Superadmin Impersonation Magic Tokens
CREATE TABLE IF NOT EXISTS `saas_magic_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `token` VARCHAR(64) NOT NULL UNIQUE,
    `tenant_id` INT UNSIGNED NOT NULL,
    `created_by` VARCHAR(128) NOT NULL,
    `used` TINYINT(1) NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_token` (`token`),
    FOREIGN KEY (`tenant_id`) REFERENCES `saas_tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Dynamic Packages, Add-On Plugins & Pending Bank Orders
CREATE TABLE IF NOT EXISTS `saas_pending_orders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_ref` VARCHAR(64) NOT NULL UNIQUE,
    `slug` VARCHAR(64) NOT NULL,
    `club_name` VARCHAR(128) NOT NULL,
    `admin_email` VARCHAR(128) NOT NULL,
    `plan_id` VARCHAR(64) NOT NULL DEFAULT 'cruiser',
    `modules` JSON NOT NULL,
    `cycle` VARCHAR(16) NOT NULL DEFAULT 'monthly',
    `amount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'EUR',
    `gateway` VARCHAR(32) NOT NULL DEFAULT 'bank_deposit',
    `gateway_session_id` VARCHAR(128) NULL,
    `deposit_note` VARCHAR(255) NULL,
    `status` ENUM('pending', 'approved', 'cancelled', 'expired') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `approved_at` DATETIME NULL,
    INDEX `idx_slug` (`slug`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `saas_packages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(64) NOT NULL UNIQUE,
    `name_en` VARCHAR(100) NOT NULL,
    `name_el` VARCHAR(100) NOT NULL,
    `desc_en` VARCHAR(255) NOT NULL DEFAULT '',
    `desc_el` VARCHAR(255) NOT NULL DEFAULT '',
    `max_members` INT UNSIGNED NOT NULL DEFAULT 25,
    `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
    `annual_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
    `included_modules` JSON NOT NULL,
    `badge_en` VARCHAR(64) NOT NULL DEFAULT '',
    `badge_el` VARCHAR(64) NOT NULL DEFAULT '',
    `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 10,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `saas_addons` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `module_key` VARCHAR(64) NOT NULL UNIQUE,
    `icon` VARCHAR(16) NOT NULL DEFAULT '🔌',
    `name_en` VARCHAR(100) NOT NULL,
    `name_el` VARCHAR(100) NOT NULL,
    `desc_en` VARCHAR(255) NOT NULL DEFAULT '',
    `desc_el` VARCHAR(255) NOT NULL DEFAULT '',
    `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 10,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `saas_email_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tenant_id` INT UNSIGNED NULL,
    `recipient` VARCHAR(160) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `template_type` VARCHAR(48) NOT NULL DEFAULT 'general',
    `status` ENUM('sent', 'logged', 'failed') NOT NULL DEFAULT 'logged',
    `error_message` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_email_tenant` (`tenant_id`),
    INDEX `idx_email_type` (`template_type`),
    INDEX `idx_email_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional pre-created DB pool for Shared/Cloud hosting when CREATE DATABASE is blocked by hPanel
CREATE TABLE IF NOT EXISTS `saas_db_pool` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `db_name` VARCHAR(64) NOT NULL UNIQUE,
    `db_user` VARCHAR(64) NOT NULL,
    `db_pass` VARCHAR(128) NOT NULL DEFAULT '',
    `status` ENUM('available', 'assigned') NOT NULL DEFAULT 'available',
    `assigned_slug` VARCHAR(64) NULL,
    `assigned_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Initial Sample Tenants (For Demo & Verification)
INSERT INTO `saas_tenants` 
(`slug`, `club_name`, `admin_email`, `db_name`, `db_user`, `db_pass`, `plan_id`, `max_members`, `modules`, `status`, `grace_period_days`)
VALUES
('ironriders', 'Athens Iron Riders MC', 'theo@ironriders.club', 'easyride_tenant_ironriders', 'easyride_user', 'sec_pass_123', 'cruiser', 50, '["core", "live_radar", "treasury"]', 'active', 14),
('spartan', 'Spartan Biker Chapter', 'captain@spartan.club', 'easyride_tenant_spartan', 'easyride_user', 'sec_pass_456', 'chapter', 100, '["core", "live_radar", "academy", "treasury", "inventory"]', 'grace_period', 14),
('vtwin', 'V-Twin Explorers', 'admin@vtwin.club', 'easyride_tenant_vtwin', 'easyride_user', 'sec_pass_789', 'rookie', 25, '["core"]', 'active', 14)
ON DUPLICATE KEY UPDATE `club_name` = VALUES(`club_name`);

