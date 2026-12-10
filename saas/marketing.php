<?php
/**
 * EasyRide Clubs SaaS — Marketing Suite Engine
 *
 * Manages:
 *   1. Seasonal / Flash Sale Campaigns & Countdown Ribbon (`saas_campaigns`)
 *   2. Promotional Newsletter Leads & Opt-Outs (`saas_leads`)
 *   3. Club-to-Club Referral Program (`saas_referrals`)
 *   4. Segmented Email Broadcasts (`saas_broadcasts`)
 *   5. Automated Abandoned Checkout Recovery (`saas_pending_orders.recovery_sent_at`)
 *
 * Pure PHP & Native MySQL — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/coupons.php';
require_once __DIR__ . '/mailer.php';

/**
 * Ensures all marketing tables and default settings exist idempotently.
 */
function saas_ensure_marketing_tables(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $db = $db ?? get_saas_master_db();
    saas_ensure_coupon_tables($db);

    // 1. Seasonal / Flash Sale Campaigns
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_campaigns` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(64) NOT NULL UNIQUE,
            `title_en` VARCHAR(140) NOT NULL,
            `title_el` VARCHAR(140) NOT NULL,
            `banner_text_en` VARCHAR(255) NOT NULL DEFAULT '',
            `banner_text_el` VARCHAR(255) NOT NULL DEFAULT '',
            `badge_text_en` VARCHAR(64) NOT NULL DEFAULT '',
            `badge_text_el` VARCHAR(64) NOT NULL DEFAULT '',
            `coupon_code` VARCHAR(64) NOT NULL DEFAULT '',
            `auto_apply` TINYINT(1) NOT NULL DEFAULT 0,
            `show_countdown` TINYINT(1) NOT NULL DEFAULT 1,
            `starts_at` DATETIME NULL,
            `ends_at` DATETIME NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_active_dates` (`is_active`, `starts_at`, `ends_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Promotional Leads / Newsletter Subscribers
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_leads` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(160) NOT NULL UNIQUE,
            `club_name` VARCHAR(160) NOT NULL DEFAULT '',
            `lang` VARCHAR(8) NOT NULL DEFAULT 'en',
            `source` VARCHAR(64) NOT NULL DEFAULT 'footer',
            `status` ENUM('subscribed', 'unsubscribed') NOT NULL DEFAULT 'subscribed',
            `unsubscribe_token` VARCHAR(64) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_status_lang` (`status`, `lang`),
            INDEX `idx_unsub_token` (`unsubscribe_token`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 3. Club-to-Club Referrals
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_referrals` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `referrer_tenant_id` INT UNSIGNED NOT NULL,
            `referrer_slug` VARCHAR(64) NOT NULL,
            `referred_tenant_id` INT UNSIGNED NOT NULL UNIQUE,
            `referred_slug` VARCHAR(64) NOT NULL,
            `referral_code` VARCHAR(64) NOT NULL,
            `reward_days` INT UNSIGNED NOT NULL DEFAULT 30,
            `discount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `status` ENUM('pending', 'rewarded') NOT NULL DEFAULT 'rewarded',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_referrer` (`referrer_tenant_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 4. Broadcast History
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_broadcasts` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `audience` VARCHAR(64) NOT NULL,
            `subject_en` VARCHAR(200) NOT NULL,
            `subject_el` VARCHAR(200) NOT NULL DEFAULT '',
            `sent_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_by` VARCHAR(128) NOT NULL DEFAULT '',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Default marketing settings
    try {
        $ins = $db->prepare("INSERT IGNORE INTO `saas_settings` (`setting_key`, `setting_value`) VALUES (?, ?)");
        foreach ([
            'referral_enabled'           => '1',
            'referral_discount_percent'  => '20',
            'referral_reward_days'       => '30',
            'abandoned_recovery_enabled' => '1',
            'abandoned_recovery_hours'   => '24',
            'abandoned_recovery_coupon'  => '',
        ] as $k => $v) {
            $ins->execute([$k, $v]);
        }
    } catch (Throwable $ignore) {
    }

    $ensured = true;
}

/**
 * Fetches all campaigns for Superadmin.
 */
function saas_get_campaigns(?PDO $db = null): array {
    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);
    $rows = $db->query("SELECT * FROM `saas_campaigns` ORDER BY `is_active` DESC, `id` DESC")->fetchAll() ?: [];
    foreach ($rows as &$r) {
        $r['id']             = (int)$r['id'];
        $r['auto_apply']     = ((int)$r['auto_apply']) === 1;
        $r['show_countdown'] = ((int)$r['show_countdown']) === 1;
        $r['is_active']      = ((int)$r['is_active']) === 1;
    }
    unset($r);
    return $rows;
}

/**
 * Returns the currently live seasonal/flash campaign (if active and within start/end window).
 */
function saas_get_active_campaign(?PDO $db = null): ?array {
    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);

    $row = $db->query("
        SELECT * FROM `saas_campaigns`
        WHERE `is_active` = 1
          AND (`starts_at` IS NULL OR `starts_at` <= NOW())
          AND (`ends_at` IS NULL OR `ends_at` >= NOW())
        ORDER BY `id` DESC
        LIMIT 1
    ")->fetch();

    if (!$row) {
        return null;
    }

    $row['id']             = (int)$row['id'];
    $row['auto_apply']     = ((int)$row['auto_apply']) === 1;
    $row['show_countdown'] = ((int)$row['show_countdown']) === 1;
    $row['is_active']      = true;
    $row['ends_at_ts']     = !empty($row['ends_at']) ? (int)strtotime((string)$row['ends_at']) : 0;
    $row['coupon']         = null;
    $row['spots_left']     = null;

    $code = saas_normalize_coupon_code((string)($row['coupon_code'] ?? ''));
    if ($code !== '') {
        $cStmt = $db->prepare("SELECT * FROM `saas_coupons` WHERE `code` = ? AND `is_active` = 1 LIMIT 1");
        $cStmt->execute([$code]);
        $cp = $cStmt->fetch();
        if ($cp) {
            if (!empty($cp['expires_at']) && strtotime((string)$cp['expires_at']) < time()) {
                return null;
            }
            $maxUses = (int)$cp['max_uses'];
            $used    = (int)$cp['used_count'];
            if ($maxUses > 0) {
                $left = max(0, $maxUses - $used);
                if ($left === 0) {
                    return null;
                }
                $row['spots_left'] = $left;
            }
            $row['coupon'] = $cp;
        }
    }

    return $row;
}

/**
 * Computes strikethrough sale preview for a given package card when an active auto-apply campaign or sale coupon targets it.
 */
function saas_get_package_sale_preview(array $pkg, ?array $campaign, ?PDO $db = null): ?array {
    if (!$campaign || empty($campaign['auto_apply']) || empty($campaign['coupon'])) {
        return null;
    }
    $cp = $campaign['coupon'];
    $plansStr = trim((string)($cp['applies_to_plans'] ?? ''));
    if ($plansStr !== '') {
        $allowed = array_filter(array_map('trim', explode(',', strtolower($plansStr))));
        if (!in_array(strtolower((string)$pkg['slug']), $allowed, true)) {
            return null;
        }
    }
    if (($cp['applies_to_cycle'] ?? 'all') === 'annual') {
        return null;
    }

    $monthlyEur = (float)($pkg['monthly_eur'] ?? 0);
    if ($monthlyEur <= 0) {
        return null;
    }

    $origCents = (int)round($monthlyEur * 100);
    $saleCents = $origCents;
    $type = (string)$cp['discount_type'];
    if ($type === 'percent') {
        $pct = max(1, min(100, (int)$cp['discount_percent']));
        $saleCents = max(0, $origCents - (int)round($origCents * $pct / 100));
        $saveLabelEn = "SAVE {$pct}%";
        $saveLabelEl = "-{$pct}%";
    } elseif ($type === 'fixed') {
        $disc = min($origCents, (int)$cp['discount_cents']);
        $saleCents = max(0, $origCents - $disc);
        $discEur = rtrim(rtrim(number_format($disc / 100, 2, '.', ''), '0'), '.');
        $saveLabelEn = "SAVE €{$discEur}";
        $saveLabelEl = "-€{$discEur}";
    } else {
        return null;
    }

    if ($saleCents >= $origCents) {
        return null;
    }

    $saleEur = round($saleCents / 100, 2);
    return [
        'coupon_code'     => (string)$cp['code'],
        'original_eur'    => $monthlyEur,
        'sale_eur'        => $saleEur,
        'original_str'    => rtrim(rtrim(number_format($monthlyEur, 2, '.', ''), '0'), '.'),
        'sale_str'        => rtrim(rtrim(number_format($saleEur, 2, '.', ''), '0'), '.'),
        'sale_annual_eur' => round($saleEur * 10, 2),
        'save_label_en'   => $saveLabelEn,
        'save_label_el'   => $saveLabelEl,
    ];
}

/**
 * Subscribes or updates a promotional newsletter lead.
 */
function saas_subscribe_lead(string $email, string $clubName = '', string $lang = 'en', string $source = 'footer', ?PDO $db = null): array {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException($lang === 'el' ? 'Παρακαλούμε εισάγετε έγκυρο email.' : 'Please enter a valid email address.');
    }

    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);

    $lang = ($lang === 'el') ? 'el' : 'en';
    $clubName = mb_substr(trim($clubName), 0, 160);
    $source   = substr(preg_replace('/[^a-z0-9_-]/i', '', $source) ?: 'footer', 0, 64);
    $token    = bin2hex(random_bytes(24));

    $stmt = $db->prepare("
        INSERT INTO `saas_leads` (`email`, `club_name`, `lang`, `source`, `status`, `unsubscribe_token`)
        VALUES (?, ?, ?, ?, 'subscribed', ?)
        ON DUPLICATE KEY UPDATE
            `club_name` = IF(VALUES(`club_name`) != '', VALUES(`club_name`), `club_name`),
            `lang` = VALUES(`lang`),
            `status` = 'subscribed'
    ");
    $stmt->execute([$email, $clubName, $lang, $source, $token]);

    return [
        'status'  => 'success',
        'email'   => $email,
        'message' => $lang === 'el'
            ? 'Εγγραφήκατε επιτυχώς! Θα λαμβάνετε προσφορές & νέα του EasyRide.'
            : 'Subscribed! You will receive EasyRide club offers & product updates.',
    ];
}

/**
 * Unsubscribes a lead using their one-click token.
 */
function saas_unsubscribe_lead_by_token(string $token, ?PDO $db = null): bool {
    $token = trim($token);
    if (!preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
        return false;
    }
    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);
    $stmt = $db->prepare("UPDATE `saas_leads` SET `status` = 'unsubscribed' WHERE `unsubscribe_token` = ?");
    $stmt->execute([$token]);
    return $stmt->rowCount() > 0;
}

/**
 * Resolves a valid active referring club from a referral code (`REF-SLUG`) or slug.
 */
function saas_resolve_referrer_tenant(string $codeOrSlug, string $excludedSlug = '', ?PDO $db = null): ?array {
    if (get_saas_setting('referral_enabled', '1') !== '1') {
        return null;
    }
    $clean = strtoupper(trim($codeOrSlug));
    if (str_starts_with($clean, 'REF-')) {
        $clean = substr($clean, 4);
    }
    $slug = trim(preg_replace('/[^a-z0-9-]/', '', strtolower($clean)), '-');
    if ($slug === '' || $slug === $excludedSlug) {
        return null;
    }

    $db = $db ?? get_saas_master_db();
    $stmt = $db->prepare("SELECT `id`, `slug`, `club_name`, `admin_email`, `status` FROM `saas_tenants` WHERE `slug` = ? AND `status` IN ('active', 'grace_period') LIMIT 1");
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Idempotently rewards a referring club (+N free days on current_period_end) when a referred club activates.
 */
function saas_process_referral_reward(
    int $referredTenantId,
    string $referredSlug,
    string $referredBySlug,
    int $discountCents = 0,
    ?PDO $db = null
): void {
    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);

    $referrer = saas_resolve_referrer_tenant($referredBySlug, $referredSlug, $db);
    if (!$referrer || (int)$referrer['id'] === $referredTenantId) {
        return;
    }

    $dup = $db->prepare("SELECT `id` FROM `saas_referrals` WHERE `referred_tenant_id` = ? LIMIT 1");
    $dup->execute([$referredTenantId]);
    if ($dup->fetch()) {
        return;
    }

    $rewardDays = max(1, (int)(get_saas_setting('referral_reward_days', '30') ?: 30));
    $refCode = 'REF-' . strtoupper((string)$referrer['slug']);

    $db->prepare("
        INSERT INTO `saas_referrals`
        (`referrer_tenant_id`, `referrer_slug`, `referred_tenant_id`, `referred_slug`, `referral_code`, `reward_days`, `discount_cents`, `status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'rewarded')
    ")->execute([
        (int)$referrer['id'],
        (string)$referrer['slug'],
        $referredTenantId,
        $referredSlug,
        $refCode,
        $rewardDays,
        max(0, $discountCents),
    ]);

    // Extend referrer's active billing period
    $db->prepare("
        UPDATE `saas_tenants`
        SET `current_period_end` = DATE_ADD(COALESCE(GREATEST(`current_period_end`, NOW()), NOW()), INTERVAL ? DAY),
            `status` = IF(`status` = 'grace_period', 'active', `status`),
            `grace_start_at` = IF(`status` = 'active', NULL, `grace_start_at`)
        WHERE `id` = ?
    ")->execute([$rewardDays, (int)$referrer['id']]);

    // Notify referring club president
    try {
        $html = saas_wrap_email_layout(
            "You Earned +{$rewardDays} Free Days!",
            'CLUB REFERRAL REWARD',
            "<p>Great news for <strong>" . htmlspecialchars((string)$referrer['club_name']) . "</strong>!</p>
             <p>A new motorcycle club (<code>" . htmlspecialchars($referredSlug) . "</code>) just activated using your referral code <code>{$refCode}</code>.</p>
             <p>We automatically credited <strong>+{$rewardDays} free days</strong> to your subscription period.</p>"
        );
        saas_send_email((string)$referrer['admin_email'], "Referral Reward: +{$rewardDays} Free Days Added — {$referrer['club_name']}", $html, 'referral_reward', (int)$referrer['id']);
    } catch (Throwable $ignore) {
    }
}

/**
 * Sends one-time abandoned checkout recovery emails for unpaid pending orders older than configured hours.
 */
function saas_send_abandoned_recovery_emails(?PDO $db = null): array {
    $db = $db ?? get_saas_master_db();
    saas_ensure_marketing_tables($db);

    if (get_saas_setting('abandoned_recovery_enabled', '1') !== '1') {
        return ['sent' => 0, 'skipped' => 'disabled'];
    }

    // Ensure recovery_sent_at column exists
    try {
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'recovery_sent_at'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `recovery_sent_at` DATETIME NULL AFTER `approved_at`");
        }
    } catch (Throwable $e) {
        return ['sent' => 0, 'skipped' => 'no_pending_table'];
    }

    $hours = max(1, min(168, (int)(get_saas_setting('abandoned_recovery_hours', '24') ?: 24)));
    $recCoupon = saas_normalize_coupon_code((string)get_saas_setting('abandoned_recovery_coupon', ''));

    $stmt = $db->prepare("
        SELECT p.*
        FROM `saas_pending_orders` p
        LEFT JOIN `saas_tenants` t ON t.slug = p.slug
        WHERE p.status = 'pending'
          AND p.recovery_sent_at IS NULL
          AND p.created_at <= DATE_SUB(NOW(), INTERVAL ? HOUR)
          AND t.id IS NULL
        ORDER BY p.id ASC
        LIMIT 25
    ");
    $stmt->execute([$hours]);
    $orders = $stmt->fetchAll() ?: [];

    $sent = 0;
    $portalUrl = 'https://' . SAAS_ROOT_DOMAIN . '/pricing.php';
    $upd = $db->prepare("UPDATE `saas_pending_orders` SET `recovery_sent_at` = NOW() WHERE `id` = ?");

    foreach ($orders as $ord) {
        $email = trim((string)$ord['admin_email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $upd->execute([(int)$ord['id']]);
            continue;
        }
        $amount = number_format(((int)$ord['amount_cents']) / 100, 2);
        $couponHtml = $recCoupon !== ''
            ? "<p style=\"background:rgba(242,177,52,0.12);border:1px solid rgba(242,177,52,0.35);padding:12px 14px;border-radius:10px;\">Use promo code <strong style=\"color:#f2b134;font-family:monospace;font-size:15px;\">{$recCoupon}</strong> to unlock your special activation discount.</p>"
            : '';

        $html = saas_wrap_email_layout(
            'Your Club Portal Is Waiting',
            'CHECKOUT REMINDER',
            "<p>Hello,</p>
             <p>You started setting up <strong>" . htmlspecialchars((string)$ord['club_name']) . "</strong> (<code>" . htmlspecialchars(saas_club_display_url((string)$ord['slug'])) . "</code>, €{$amount}) with order reference <code>" . htmlspecialchars((string)$ord['order_ref']) . "</code>.</p>
             {$couponHtml}
             <p><a href=\"" . htmlspecialchars($portalUrl) . "\" style=\"display:inline-block;background:#e8792c;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700;\">Complete Club Launch &rarr;</a></p>"
        );

        try {
            $res = saas_send_email($email, "Complete Your EasyRide Club Setup — {$ord['club_name']}", $html, 'abandoned_recovery', null);
            if (in_array($res['status'] ?? '', ['sent', 'logged'], true)) {
                $sent++;
            }
        } catch (Throwable $ignore) {
        }
        $upd->execute([(int)$ord['id']]);
    }

    return ['sent' => $sent, 'evaluated' => count($orders)];
}
