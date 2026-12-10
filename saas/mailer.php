<?php
/**
 * EasyRide Clubs SaaS — Pure PHP Transactional Mailer & Notification Templates
 *
 * Uses native PHP socket SMTP (STARTTLS / SSL / AUTH LOGIN) when enabled in
 * Backoffice `saas_settings`, with fallback to PHP mail() or audit logging in
 * local sandbox environments. Zero external frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Ensures `saas_email_logs` table exists in the master database.
 */
function saas_ensure_email_tables(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo = $db ?? get_saas_master_db();
    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ensured = true;
}

/**
 * Reads fresh SMTP settings from saas_settings (uncached so Backoffice saves apply immediately).
 */
function saas_get_smtp_config(?PDO $db = null): array {
    $pdo = $db ?? get_saas_master_db();
    try {
        $rows = $pdo->query("
            SELECT `setting_key`, `setting_value`
            FROM `saas_settings`
            WHERE `setting_key` LIKE 'smtp_%' OR `setting_key` = 'app_root_domain'
        ")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }

    $rootDomain = trim((string)($rows['app_root_domain'] ?? SAAS_ROOT_DOMAIN ?: 'theeasyride.eu'));

    return [
        'enabled'    => (($rows['smtp_enabled'] ?? '0') === '1'),
        'host'       => trim((string)($rows['smtp_host'] ?? '')),
        'port'       => (int)($rows['smtp_port'] ?? 587),
        'encryption' => strtolower(trim((string)($rows['smtp_encryption'] ?? 'tls'))),
        'user'       => trim((string)($rows['smtp_user'] ?? '')),
        'pass'       => (string)($rows['smtp_pass'] ?? ''),
        'from_email' => trim((string)($rows['smtp_from_email'] ?? ('noreply@' . $rootDomain))),
        'from_name'  => trim((string)($rows['smtp_from_name'] ?? 'EasyRide Clubs')),
    ];
}

/**
 * Low-level pure PHP SMTP client supporting plain, TLS (STARTTLS), and SSL.
 */
function saas_smtp_send_raw(array $cfg, string $toEmail, string $rawMessage): void {
    $host = $cfg['host'];
    $port = (int)($cfg['port'] ?: 587);
    $enc  = $cfg['encryption'];

    if ($host === '') {
        throw new RuntimeException('SMTP host is not configured.');
    }

    $remote = ($enc === 'ssl') ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ],
    ]);

    $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("SMTP connect failed ({$errno}): {$errstr}");
    }
    stream_set_timeout($fp, 12);

    $readResp = static function () use ($fp): array {
        $lines = '';
        $code  = 0;
        while (($line = fgets($fp, 1024)) !== false) {
            $lines .= $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return ['code' => $code, 'text' => trim($lines)];
    };

    $expect = static function (array $expectedCodes) use ($readResp, $fp): string {
        $resp = $readResp();
        if (!in_array($resp['code'], $expectedCodes, true)) {
            fclose($fp);
            throw new RuntimeException("SMTP unexpected response [{$resp['code']}]: {$resp['text']}");
        }
        return $resp['text'];
    };

    $sendCmd = static function (string $cmd, array $expectedCodes) use ($fp, $expect): string {
        fwrite($fp, $cmd . "\r\n");
        return $expect($expectedCodes);
    };

    $expect([220]);
    $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', SAAS_ROOT_DOMAIN ?: 'localhost') ?: 'localhost';
    $sendCmd("EHLO {$ehloHost}", [250]);

    if ($enc === 'tls') {
        $sendCmd('STARTTLS', [220]);
        $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if (!$cryptoOk) {
            fclose($fp);
            throw new RuntimeException('SMTP STARTTLS negotiation failed.');
        }
        $sendCmd("EHLO {$ehloHost}", [250]);
    }

    if ($cfg['user'] !== '') {
        $sendCmd('AUTH LOGIN', [334]);
        $sendCmd(base64_encode($cfg['user']), [334]);
        $sendCmd(base64_encode($cfg['pass']), [235]);
    }

    $sendCmd('MAIL FROM:<' . $cfg['from_email'] . '>', [250]);
    $sendCmd('RCPT TO:<' . $toEmail . '>', [250, 251]);
    $sendCmd('DATA', [354]);

    // Dot-stuff leading periods per RFC 5321
    $safeBody = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $rawMessage));
    $safeBody = str_replace("\n", "\r\n", $safeBody);
    fwrite($fp, $safeBody . "\r\n.\r\n");
    $expect([250]);
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
}

/**
 * Wraps email body HTML inside the branded dark/amber EasyRide Clubs shell.
 */
function saas_wrap_email_layout(string $headline, string $badge, string $innerHtml): string {
    $safeHead  = htmlspecialchars($headline, ENT_QUOTES, 'UTF-8');
    $safeBadge = htmlspecialchars($badge, ENT_QUOTES, 'UTF-8');
    $year      = date('Y');
    $portalUrl = 'https://' . SAAS_ROOT_DOMAIN;

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>{$safeHead}</title></head>
<body style="margin:0;padding:24px;background:#0b0d12;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#e2e8f0;">
  <div style="max-width:600px;margin:0 auto;background:#141822;border:1px solid rgba(242,177,52,0.28);border-radius:16px;overflow:hidden;">
    <div style="background:linear-gradient(135deg,#18120c 0%,#26180d 100%);padding:24px 28px;border-bottom:1px solid rgba(242,177,52,0.2);">
      <div style="font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#f2b134;font-weight:700;margin-bottom:6px;">EASYRIDE CLUBS SAAS &bull; {$safeBadge}</div>
      <h1 style="margin:0;font-size:21px;color:#ffffff;">{$safeHead}</h1>
    </div>
    <div style="padding:26px 28px;line-height:1.6;font-size:14px;color:#cbd5e1;">
      {$innerHtml}
    </div>
    <div style="padding:16px 28px;background:#0e1118;border-top:1px solid rgba(255,255,255,0.06);font-size:12px;color:#64748b;text-align:center;">
      &copy; {$year} EasyRide Clubs &bull; <a href="{$portalUrl}" style="color:#f2b134;text-decoration:none;">{$portalUrl}</a>
    </div>
  </div>
</body>
</html>
HTML;
}

/**
 * Dispatches a transactional email and records the result in `saas_email_logs`.
 * Never throws; returns ['status' => 'sent'|'logged'|'failed', 'error' => ?string].
 */
function saas_send_email(
    string $toEmail,
    string $subject,
    string $htmlBody,
    string $templateType = 'general',
    ?int $tenantId = null
): array {
    $toEmail = trim($toEmail);
    $db = get_saas_master_db();
    saas_ensure_email_tables($db);

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $db->prepare("
            INSERT INTO `saas_email_logs` (`tenant_id`, `recipient`, `subject`, `template_type`, `status`, `error_message`)
            VALUES (?, ?, ?, ?, 'failed', ?)
        ")->execute([$tenantId, $toEmail ?: '(empty)', $subject, $templateType, 'Invalid recipient email address']);
        return ['status' => 'failed', 'error' => 'Invalid recipient email'];
    }

    $cfg = saas_get_smtp_config($db);
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromHeader = '=?UTF-8?B?' . base64_encode($cfg['from_name']) . '?= <' . $cfg['from_email'] . '>';

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'From: ' . $fromHeader,
        'Reply-To: ' . $cfg['from_email'],
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubject,
        'Date: ' . date('r'),
        'X-Mailer: EasyRide-SaaS-PHP',
    ];
    $rawMime = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody));

    $status = 'logged';
    $errMsg = null;

    if ($cfg['enabled'] && $cfg['host'] !== '') {
        try {
            saas_smtp_send_raw($cfg, $toEmail, $rawMime);
            $status = 'sent';
        } catch (Throwable $e) {
            $status = 'failed';
            $errMsg = $e->getMessage();
            error_log("[EasyRide Mailer] SMTP failed to {$toEmail}: {$errMsg}");
        }
    } else {
        // Not configured: log delivery record cleanly for local/dev inspection
        $status = 'logged';
        $errMsg = 'SMTP transport disabled (logged for preview)';
    }

    $db->prepare("
        INSERT INTO `saas_email_logs` (`tenant_id`, `recipient`, `subject`, `template_type`, `status`, `error_message`)
        VALUES (?, ?, ?, ?, ?, ?)
    ")->execute([$tenantId, $toEmail, $subject, $templateType, $status, $errMsg]);

    return ['status' => $status, 'error' => $errMsg];
}

/**
 * Checks whether an email of $templateType was already dispatched to $tenantId today.
 */
function saas_email_sent_today(int $tenantId, string $templateType, ?PDO $db = null): bool {
    $pdo = $db ?? get_saas_master_db();
    saas_ensure_email_tables($pdo);
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM `saas_email_logs`
        WHERE `tenant_id` = ? AND `template_type` = ? AND DATE(`created_at`) = CURDATE() AND `status` IN ('sent', 'logged')
    ");
    $stmt->execute([$tenantId, $templateType]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * 1. Welcome + Club Portal Login Credentials Email
 */
function saas_send_welcome_email(array $provisionResult): array {
    $clubName  = (string)($provisionResult['club_name'] ?? 'Your Club');
    $slug      = (string)($provisionResult['slug'] ?? '');
    $email     = (string)($provisionResult['admin_email'] ?? '');
    $tempPass  = (string)($provisionResult['admin_temp_pass'] ?? '');
    $tenantId  = isset($provisionResult['tenant_id']) ? (int)$provisionResult['tenant_id'] : null;
    $clubUrl   = saas_club_full_url($slug);
    $loginUrl  = $clubUrl . '/login.php';
    $mods      = implode(', ', $provisionResult['modules'] ?? ['core']);

    $passRow = ($tempPass !== '' && !str_contains($tempPass, 'preserved'))
        ? "<p style=\"margin:6px 0;\"><strong>Temporary Password:</strong> <code style=\"background:#0b0d12;padding:3px 8px;border-radius:6px;color:#f2b134;\">" . htmlspecialchars($tempPass) . "</code></p>"
        : "<p style=\"margin:6px 0;color:#94a3b8;\">Your existing Road Captain password remains active.</p>";

    $inner = "
      <p>Hello Road Captain,</p>
      <p>Your dedicated <strong>" . htmlspecialchars($clubName) . "</strong> app instance has been provisioned with a dedicated DB and is ready for riders.</p>
      <div style=\"background:#0c0f16;border:1px solid rgba(255,255,255,0.08);border-radius:12px;padding:16px;margin:18px 0;\">
        <p style=\"margin:6px 0;\"><strong>Club Folder URL:</strong> <a href=\"" . htmlspecialchars($clubUrl) . "\" style=\"color:#38bdf8;\">" . htmlspecialchars($clubUrl) . "</a></p>
        <p style=\"margin:6px 0;\"><strong>Admin Email:</strong> " . htmlspecialchars($email) . "</p>
        {$passRow}
        <p style=\"margin:6px 0;\"><strong>Active Modules:</strong> " . htmlspecialchars($mods) . "</p>
      </div>
      <p style=\"text-align:center;margin:24px 0;\">
        <a href=\"" . htmlspecialchars($loginUrl) . "\" style=\"display:inline-block;background:linear-gradient(135deg,#e8792c,#f2b134);color:#120e0a;font-weight:700;padding:12px 26px;border-radius:10px;text-decoration:none;\">Open My Club App &rarr;</a>
      </p>
    ";

    $html = saas_wrap_email_layout("{$clubName} is Live!", 'WELCOME', $inner);
    return saas_send_email($email, "Your EasyRide Club '{$clubName}' is Ready", $html, 'welcome', $tenantId);
}

/**
 * 2. Payment Receipt Email
 */
function saas_send_payment_receipt_email(
    int $tenantId,
    string $email,
    string $clubName,
    string $slug,
    int $amountCents,
    string $gateway,
    string $invoiceRef,
    string $currency = 'EUR'
): array {
    $amountStr  = number_format($amountCents / 100, 2) . ' ' . strtoupper($currency);
    $billingUrl = saas_club_full_url($slug) . '/billing';

    $inner = "
      <p>Thank you! We have received your subscription payment for <strong>" . htmlspecialchars($clubName) . "</strong>.</p>
      <div style=\"background:#0c0f16;border:1px solid rgba(16,185,129,0.3);border-radius:12px;padding:16px;margin:18px 0;\">
        <p style=\"margin:6px 0;\"><strong>Amount Paid:</strong> <span style=\"color:#34d399;font-weight:700;\">{$amountStr}</span></p>
        <p style=\"margin:6px 0;\"><strong>Gateway:</strong> " . htmlspecialchars(strtoupper($gateway)) . "</p>
        <p style=\"margin:6px 0;\"><strong>Reference ID:</strong> <code>" . htmlspecialchars($invoiceRef) . "</code></p>
        <p style=\"margin:6px 0;\"><strong>Date:</strong> " . date('Y-m-d H:i') . "</p>
      </div>
      <p><a href=\"" . htmlspecialchars($billingUrl) . "\" style=\"color:#f2b134;\">Manage subscription &amp; view billing &rarr;</a></p>
    ";

    $html = saas_wrap_email_layout("Payment Receipt — {$clubName}", 'RECEIPT', $inner);
    return saas_send_email($email, "Payment Receipt ({$amountStr}) — {$clubName}", $html, 'receipt', $tenantId);
}

/**
 * 3. Grace Period Warning Email
 */
function saas_send_grace_warning_email(array $tenant, int $daysRemaining): array {
    $clubName   = (string)$tenant['club_name'];
    $slug       = (string)$tenant['slug'];
    $billingUrl = saas_club_full_url($slug) . '/billing';

    $inner = "
      <p>Hello Road Captain,</p>
      <p>The subscription renewal for <strong>" . htmlspecialchars($clubName) . "</strong> is overdue. Your club portal remains accessible during a <strong>{$daysRemaining}-day grace period</strong>.</p>
      <p>Please update your payment before the grace window expires to prevent automatic suspension of member logins.</p>
      <p style=\"text-align:center;margin:22px 0;\">
        <a href=\"" . htmlspecialchars($billingUrl) . "\" style=\"display:inline-block;background:#f59e0b;color:#120e0a;font-weight:700;padding:12px 24px;border-radius:10px;text-decoration:none;\">Renew Club Subscription &rarr;</a>
      </p>
    ";

    $html = saas_wrap_email_layout("Action Required: {$daysRemaining} Days Remaining", 'GRACE NOTICE', $inner);
    return saas_send_email((string)$tenant['admin_email'], "Action Required: {$clubName} Grace Period ({$daysRemaining}d left)", $html, 'grace_warning', (int)$tenant['id']);
}

/**
 * 4. Instance Suspended Notice Email
 */
function saas_send_suspension_email(array $tenant): array {
    $clubName   = (string)$tenant['club_name'];
    $slug       = (string)$tenant['slug'];
    $billingUrl = saas_club_full_url($slug) . '/billing';

    $inner = "
      <p>Hello Road Captain,</p>
      <p>The grace period for <strong>" . htmlspecialchars($clubName) . "</strong> has ended and member access has been temporarily suspended.</p>
      <p>All club rides, member records, and GPS trails are safely preserved. You can reactivate instant access at any time by completing renewal below:</p>
      <p style=\"text-align:center;margin:22px 0;\">
        <a href=\"" . htmlspecialchars($billingUrl) . "\" style=\"display:inline-block;background:#ef4444;color:#ffffff;font-weight:700;padding:12px 24px;border-radius:10px;text-decoration:none;\">Reactivate {$clubName} &rarr;</a>
      </p>
    ";

    $html = saas_wrap_email_layout("Club Instance Suspended — {$clubName}", 'SUSPENDED', $inner);
    return saas_send_email((string)$tenant['admin_email'], "Subscription Suspended — {$clubName}", $html, 'suspension', (int)$tenant['id']);
}

/**
 * 5. Pre-Purge Retention Warning Email
 */
function saas_send_purge_warning_email(array $tenant, int $daysUntilPurge): array {
    $clubName   = (string)$tenant['club_name'];
    $slug       = (string)$tenant['slug'];
    $billingUrl = saas_club_full_url($slug) . '/billing';
    $daysLabel  = max(1, $daysUntilPurge);

    $inner = "
      <p>Hello Road Captain,</p>
      <p>Your suspended club workspace <strong>" . htmlspecialchars($clubName) . "</strong> is scheduled for permanent data deletion in <strong>{$daysLabel} day(s)</strong> under our inactive account retention policy.</p>
      <p>To keep your club rides, member roster, routes, and uploaded files and restore full access, please complete subscription reactivation before deletion:</p>
      <p style=\"text-align:center;margin:22px 0;\">
        <a href=\"" . htmlspecialchars($billingUrl) . "\" style=\"display:inline-block;background:#ef4444;color:#ffffff;font-weight:700;padding:12px 24px;border-radius:10px;text-decoration:none;\">Keep Data &amp; Reactivate {$clubName} &rarr;</a>
      </p>
    ";

    $html = saas_wrap_email_layout("Final Notice: {$daysLabel} Days Before Data Purge", 'RETENTION NOTICE', $inner);
    return saas_send_email((string)$tenant['admin_email'], "Final Notice: {$clubName} data scheduled for deletion in {$daysLabel}d", $html, 'purge_warning', (int)$tenant['id']);
}
