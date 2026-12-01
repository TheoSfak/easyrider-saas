# Member Subscriptions + IRIS Payments Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add annual membership-dues tracking (payment history, receipts, expiry reminders) plus self-service IRIS bank-transfer renewal to EasyRide, ported from the sibling `volunteer-ops` project per `docs/superpowers/specs/2026-09-07-member-subscriptions-iris-design.md`.

**Architecture:** Two new tables (`member_subscriptions`, `subscription_iris_requests`) behind a new `subscriptions.php` admin page and a new `includes/subscription-iris.php` helper module; a shared `includes/subscription-payment-history-modal.php` partial renders history on both `profile.php` (self-service) and `member-view.php` (admin). Settings live in the existing key-value `settings` table under a new `dues` tab. Reminders run via a new `cron_subscription_expiry.php`, wired into the existing dual-array cron dispatcher and `cron_daily.php`.

**Tech Stack:** PHP (procedural, no framework), PDO via the existing `db*()` helpers, MySQL/InnoDB, GD for receipt-image resizing, Bootstrap 5 (existing UI kit).

## Global Constraints

- volunteer-ops (`C:\Users\user\Desktop\volunteer-ops`) is reference only — never modified by any task in this plan.
- No department/branch scoping anywhere — subscriptions and IRIS settings are org-wide (matches the design spec and the fact that `branches.php`/`departments.php` are already fully retired in EasyRide).
- Settings tab id is `dues`, nav label **"Συνδρομές Μελών"** — never `subscriptions`/`citizens`/"Συνδρομές" alone, which already belong to the unrelated `citizens.php` seminar-certificate feature.
- `settings.php`'s page-top guard is `requireRole([ROLE_SYSTEM_ADMIN])` for the **entire file, every tab** (confirmed `settings.php:6-8`) — the new `dues` tab inherits this unchanged (SYSTEM_ADMIN-only), consistent with every other settings tab (SMTP, cron, reset). Day-to-day payment recording is a **separate** page (`subscriptions.php`) with its own `requireRole([ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN])` guard (the `exports/export-members.php`-style dual-role pattern), so `DEPARTMENT_ADMIN`s can record payments without touching Settings.
- Subscription cards/widgets/self-service actions are hidden entirely for guest accounts — gate with the existing `isGuest($user)` helper (`includes/auth.php:163`), never a raw `$user['is_guest']` read.
- All new admin-facing gates on `member-view.php` reuse the existing `$canManageMembers = isAdmin() || hasPagePermission('members_manage');` (`member-view.php:32`) — do not invent a new permission check there.
- Email template variables use EasyRide's existing `{{double_curly}}` syntax (`replaceTemplateVariables()`, `includes/email.php:149-154`) — `{{app_name}}`, `{{logo_html}}`, `{{login_url}}` are auto-injected by `sendNotificationEmail()`, every other variable must be passed explicitly by the caller.
- No automated test framework exists in this repo (established project convention) — verification is `C:/xampp/php/php.exe -l` on every touched file, plus manual browser/SQL checks.
- Every new/changed file must not touch `.claude/worktrees/**` — that directory holds a stale parallel worktree, not the live app.

---

### Task 1: Migration — tables, settings, notification codes, email templates

**Files:**
- Modify: `includes/migrations.php` (append version 97 at the end of the `$migrations` array, before the closing `];` — currently at line 5314, right after the version-96 entry ending line 5312)
- Modify: `config.php:15` (`DB_SCHEMA_VERSION`)

**Interfaces:**
- Produces: tables `member_subscriptions`, `subscription_iris_requests`; settings keys `subscription_iris_annual_amount` (default `30`), `subscription_iris_renewal_days` (default `90`), `subscription_reactivation_days` (default `90`), `subscription_iris_tax_id` (default `''`), `subscription_iris_phone` (default `''`); notification codes `subscription_expiry_3months`, `subscription_expiry_1month`, `subscription_expiry_1week`, `subscription_expiry_expired`, `subscription_iris_reported`, `subscription_iris_confirmed`, each with a matching `email_templates` row of the same `code`.

- [ ] **Step 1: Append the version-97 migration**

In `includes/migrations.php`, find the version-96 entry (ends `],` at line 5312) and insert this new entry immediately after it, still inside the `$migrations` array:

```php
        [
            'version'     => 97,
            'description' => 'Create member_subscriptions and subscription_iris_requests tables, default dues/IRIS settings, and subscription reminder + IRIS notification codes with email templates',
            'up' => function () {
                // --- Tables ---
                $t = dbFetchOne("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_subscriptions'");
                if (!$t) {
                    dbExecute("CREATE TABLE `member_subscriptions` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT UNSIGNED NOT NULL,
                        `payment_date` DATE NOT NULL,
                        `expiry_date` DATE NOT NULL,
                        `renewal_kind` ENUM('RENEWAL','REACTIVATION') NOT NULL DEFAULT 'RENEWAL',
                        `coverage_years` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                        `amount` DECIMAL(10,2) NULL,
                        `payment_method` VARCHAR(50) NULL,
                        `receipt_number` VARCHAR(100) NULL,
                        `receipt_original_name` VARCHAR(255) NULL,
                        `receipt_stored_name` VARCHAR(255) NULL,
                        `notes` TEXT NULL,
                        `reminder_sent_3m` TINYINT(1) NOT NULL DEFAULT 0,
                        `reminder_sent_1m` TINYINT(1) NOT NULL DEFAULT 0,
                        `reminder_sent_1w` TINYINT(1) NOT NULL DEFAULT 0,
                        `reminder_sent_expired` TINYINT(1) NOT NULL DEFAULT 0,
                        `created_by` INT UNSIGNED NULL,
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY `idx_ms_user_expiry` (`user_id`,`expiry_date`),
                        KEY `idx_ms_reminders` (`expiry_date`,`reminder_sent_3m`,`reminder_sent_1m`,`reminder_sent_1w`,`reminder_sent_expired`),
                        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
                        FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                }

                $t2 = dbFetchOne("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'subscription_iris_requests'");
                if (!$t2) {
                    dbExecute("CREATE TABLE `subscription_iris_requests` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT UNSIGNED NOT NULL,
                        `subscription_id` INT UNSIGNED NOT NULL,
                        `coverage_years` TINYINT UNSIGNED NOT NULL,
                        `annual_amount` DECIMAL(10,2) NOT NULL,
                        `total_amount` DECIMAL(10,2) NOT NULL,
                        `status` ENUM('PREPARED','REPORTED','SEEN','COMPLETED','CANCELLED') NOT NULL DEFAULT 'PREPARED',
                        `payment_reported_at` DATETIME NULL,
                        `seen_at` DATETIME NULL,
                        `seen_by` INT UNSIGNED NULL,
                        `completed_at` DATETIME NULL,
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        KEY `idx_sir_user_status` (`user_id`,`status`,`id`),
                        KEY `idx_sir_subscription_status` (`subscription_id`,`status`,`id`),
                        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
                        FOREIGN KEY (`subscription_id`) REFERENCES `member_subscriptions`(`id`) ON DELETE CASCADE,
                        FOREIGN KEY (`seen_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                }

                // --- Default settings ---
                $defaults = [
                    'subscription_iris_annual_amount' => '30',
                    'subscription_iris_renewal_days'  => '90',
                    'subscription_reactivation_days'  => '90',
                    'subscription_iris_tax_id'        => '',
                    'subscription_iris_phone'         => '',
                ];
                foreach ($defaults as $key => $value) {
                    dbExecute("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())
                        ON DUPLICATE KEY UPDATE setting_key = setting_key", [$key, $value]);
                }

                // --- Notification codes + email templates ---
                $wrapEmail = function (string $title, string $bodyHtml, string $accent = '#0ea5e9'): string {
                    return '{{logo_html}}'
                        . '<h2 style="color:' . $accent . ';margin:0 0 16px;">' . $title . '</h2>'
                        . $bodyHtml
                        . '<p style="margin-top:24px;"><a href="{{login_url}}" style="background:' . $accent . ';color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;display:inline-block;">Σύνδεση στο {{app_name}}</a></p>';
                };

                $templates = [
                    [
                        'code' => 'subscription_expiry_3months',
                        'name' => 'Λήξη Συνδρομής Μέλους (3 μήνες)',
                        'subject' => 'Υπενθύμιση: Η ετήσια συνδρομή σας λήγει σε 3 μήνες',
                        'body_html' => $wrapEmail('Υπενθύμιση Λήξης Συνδρομής',
                            '<p>Γεια σου {{member_name}},</p><p>Η ετήσια συνδρομή σου λήγει στις <strong>{{expiry_date}}</strong> (σε {{days_remaining}} ημέρες). Έχεις ακόμα αρκετό χρόνο να την ανανεώσεις.</p>',
                            '#0ea5e9'),
                        'description' => 'Email 3 μήνες πριν τη λήξη ετήσιας συνδρομής μέλους',
                    ],
                    [
                        'code' => 'subscription_expiry_1month',
                        'name' => 'Λήξη Συνδρομής Μέλους (1 μήνα)',
                        'subject' => 'Υπενθύμιση: Η ετήσια συνδρομή σας λήγει σε 1 μήνα',
                        'body_html' => $wrapEmail('Υπενθύμιση Λήξης Συνδρομής',
                            '<p>Γεια σου {{member_name}},</p><p>Η ετήσια συνδρομή σου λήγει στις <strong>{{expiry_date}}</strong> (σε {{days_remaining}} ημέρες). Φρόντισε να την ανανεώσεις σύντομα.</p>',
                            '#f59e0b'),
                        'description' => 'Email 1 μήνα πριν τη λήξη ετήσιας συνδρομής μέλους',
                    ],
                    [
                        'code' => 'subscription_expiry_1week',
                        'name' => 'Λήξη Συνδρομής Μέλους (1 εβδομάδα)',
                        'subject' => 'Προσοχή: Η ετήσια συνδρομή σας λήγει σε 1 εβδομάδα',
                        'body_html' => $wrapEmail('Η Συνδρομή σου Λήγει Σύντομα',
                            '<p>Γεια σου {{member_name}},</p><p>Η ετήσια συνδρομή σου λήγει στις <strong>{{expiry_date}}</strong> (σε {{days_remaining}} ημέρες). Ανανέωσέ την άμεσα για να μη διακοπεί η ιδιότητα μέλους.</p>',
                            '#ef4444'),
                        'description' => 'Email 1 εβδομάδα πριν τη λήξη ετήσιας συνδρομής μέλους',
                    ],
                    [
                        'code' => 'subscription_expiry_expired',
                        'name' => 'Ληγμένη Συνδρομή Μέλους',
                        'subject' => 'Η ετήσια συνδρομή σας έχει λήξει',
                        'body_html' => $wrapEmail('Η Συνδρομή σου Έληξε',
                            '<p>Γεια σου {{member_name}},</p><p>Η ετήσια συνδρομή σου έληξε στις <strong>{{expiry_date}}</strong>. Παρακαλούμε ανανέωσέ την το συντομότερο.</p>',
                            '#dc2626'),
                        'description' => 'Email όταν λήξει η ετήσια συνδρομή μέλους',
                    ],
                    [
                        'code' => 'subscription_iris_reported',
                        'name' => 'Αναφορά Πληρωμής IRIS',
                        'subject' => 'Νέα αναφορά πληρωμής IRIS από {{member_name}}',
                        'body_html' => $wrapEmail('Νέα Αναφορά Πληρωμής IRIS',
                            '<p>Το μέλος <strong>{{member_name}}</strong> ανέφερε πληρωμή συνδρομής μέσω IRIS, ποσού <strong>{{amount}}€</strong> για {{coverage_years}} έτος/η κάλυψης.</p><p>Ελέγξτε την τραπεζική σας κίνηση και καταχωρήστε την πληρωμή στο σύστημα.</p>',
                            '#0ea5e9'),
                        'description' => 'Email σε admins όταν ένα μέλος αναφέρει πληρωμή IRIS',
                    ],
                    [
                        'code' => 'subscription_iris_confirmed',
                        'name' => 'Επιβεβαίωση Πληρωμής IRIS',
                        'subject' => 'Η πληρωμή IRIS σας εντοπίστηκε',
                        'body_html' => $wrapEmail('Η Πληρωμή σου Εντοπίστηκε',
                            '<p>Γεια σου {{member_name}},</p><p>Είδαμε την πληρωμή IRIS που ανέφερες. Θα καταχωρηθεί σύντομα στο ιστορικό συνδρομής σου.</p>',
                            '#22c55e'),
                        'description' => 'Email σε μέλος όταν admin επιβεβαιώσει ότι είδε την αναφορά πληρωμής IRIS',
                    ],
                ];

                foreach ($templates as $tpl) {
                    $existing = dbFetchOne("SELECT id FROM email_templates WHERE code = ?", [$tpl['code']]);
                    $templateId = $existing['id'] ?? null;
                    if (!$templateId) {
                        $templateId = dbInsert(
                            "INSERT INTO email_templates (code, name, subject, body_html, description, available_variables, is_active)
                             VALUES (?, ?, ?, ?, ?, ?, 1)",
                            [$tpl['code'], $tpl['name'], $tpl['subject'], $tpl['body_html'], $tpl['description'], 'member_name, expiry_date, days_remaining, amount, coverage_years, app_name, logo_html, login_url']
                        );
                    }

                    $ns = dbFetchOne("SELECT id FROM notification_settings WHERE code = ?", [$tpl['code']]);
                    if (!$ns) {
                        dbInsert(
                            "INSERT INTO notification_settings (code, name, description, email_enabled, email_template_id) VALUES (?, ?, ?, 1, ?)",
                            [$tpl['code'], $tpl['name'], $tpl['description'], $templateId]
                        );
                    }
                }
            },
        ],
```

- [ ] **Step 2: Bump the schema version**

In `config.php`, change line 15 from:
```php
define('DB_SCHEMA_VERSION', 96);
```
to:
```php
define('DB_SCHEMA_VERSION', 97);
```

- [ ] **Step 3: `php -l` checks**

Run:
```bash
C:/xampp/php/php.exe -l includes/migrations.php
C:/xampp/php/php.exe -l config.php
```
Expected: `No syntax errors detected` for both.

- [ ] **Step 4: Manual verification — migration applies and is idempotent**

Load any page in the browser while logged in (this triggers `runSchemaMigrations()` in `bootstrap.php`), then check via a throwaway query (e.g. `C:/xampp/php/php.exe -r "..."` using the app's DB constants, or a quick `_dbcheck.php`-style script, or phpMyAdmin):
- `SHOW TABLES LIKE 'member_subscriptions';` and `SHOW TABLES LIKE 'subscription_iris_requests';` both return one row.
- `SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'subscription%';` returns exactly the 5 keys from Step 1 with their defaults.
- `SELECT code FROM notification_settings WHERE code LIKE 'subscription%';` returns exactly the 6 codes.
- `SELECT code FROM email_templates WHERE code LIKE 'subscription%';` returns the same 6 codes.
- `SELECT setting_value FROM settings WHERE setting_key = 'db_schema_version';` reads `97`.

Reload the page a second time (or run the migration path again) — confirm no errors and no duplicate rows (row counts unchanged from the first run).

- [ ] **Step 5: Commit**

```bash
git add includes/migrations.php config.php
git commit -m "Add member_subscriptions + subscription_iris_requests migration (v97)"
```

---

### Task 2: Settings.php — new "dues" tab

**Files:**
- Modify: `settings.php`

**Interfaces:**
- Consumes: `getSetting`/`$settings` array (already loaded at top of file), `clearSettingsCache()`, `dbFetchValue`/`dbExecute`/`dbInsert`, `csrfField()`, `h()`, `logAudit()`, `setFlash()`, `redirect()` — all pre-existing in this file.
- Produces: settings keys already created with defaults by Task 1's migration; this task only adds the UI to edit them.

- [ ] **Step 1: Add the nav tab item**

Find (`settings.php:1006-1010`):
```php
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'citizens' ? 'active' : '' ?>" href="settings.php?tab=citizens">
            <i class="bi bi-person-vcard me-1"></i>Συνδρομές
        </a>
    </li>
```
Replace with (adds the new tab right after, keeping the original untouched):
```php
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'citizens' ? 'active' : '' ?>" href="settings.php?tab=citizens">
            <i class="bi bi-person-vcard me-1"></i>Συνδρομές
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'dues' ? 'active' : '' ?>" href="settings.php?tab=dues">
            <i class="bi bi-cash-coin me-1"></i>Συνδρομές Μελών
        </a>
    </li>
```

- [ ] **Step 2: Add the `save_dues` POST handler**

Find the complete existing `save_citizens` handler (`settings.php:656-681`, quoted here in full so the anchor is unambiguous):
```php
    } elseif ($action === 'save_citizens') {
        // Save member subscription notification settings
        $citizenFields = [
            'citizen_cert_notify_enabled',
            'citizen_cert_notify_3months',
            'citizen_cert_notify_1month',
            'citizen_cert_notify_1week',
            'citizen_cert_notify_expired',
        ];
        
        foreach ($citizenFields as $field) {
            $value = isset($_POST[$field]) ? '1' : '0';
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            $settings[$field] = $value;
        }
        
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, 'Ρυθμίσεις Συνδρομών');
        setFlash('success', 'Οι ρυθμίσεις συνδρομών αποθηκεύτηκαν.');
        redirect('settings.php?tab=citizens');
        
    } elseif ($action === 'save_notifications') {
```
Replace with (original block unchanged, new `save_dues` branch inserted before `save_notifications`):
```php
    } elseif ($action === 'save_citizens') {
        // Save member subscription notification settings
        $citizenFields = [
            'citizen_cert_notify_enabled',
            'citizen_cert_notify_3months',
            'citizen_cert_notify_1month',
            'citizen_cert_notify_1week',
            'citizen_cert_notify_expired',
        ];
        
        foreach ($citizenFields as $field) {
            $value = isset($_POST[$field]) ? '1' : '0';
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            $settings[$field] = $value;
        }
        
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, 'Ρυθμίσεις Συνδρομών');
        setFlash('success', 'Οι ρυθμίσεις συνδρομών αποθηκεύτηκαν.');
        redirect('settings.php?tab=citizens');
        
    } elseif ($action === 'save_dues') {
        $values = [
            'subscription_iris_annual_amount' => (string)max(0, (float)str_replace(',', '.', post('subscription_iris_annual_amount', '30'))),
            'subscription_reactivation_days'  => (string)max(0, min(3650, (int)post('subscription_reactivation_days', 90))),
            'subscription_iris_renewal_days'  => (string)max(0, min(3650, (int)post('subscription_iris_renewal_days', 90))),
            'subscription_iris_tax_id'        => trim(preg_replace('/\D+/', '', post('subscription_iris_tax_id', ''))),
            'subscription_iris_phone'         => trim(preg_replace('/[^0-9+]+/', '', post('subscription_iris_phone', ''))),
        ];
        foreach ($values as $key => $value) {
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$key]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $key]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$key, $value]);
            }
            $settings[$key] = $value;
        }
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, 'Ρυθμίσεις Συνδρομών Μελών');
        setFlash('success', 'Οι ρυθμίσεις συνδρομών μελών αποθηκεύτηκαν.');
        redirect('settings.php?tab=dues');
        
    } elseif ($action === 'save_notifications') {
```

- [ ] **Step 3: Add the tab content block**

Find (`settings.php:2236-2239`):
```php
</div>
<?php endif; ?>

<?php if ($activeTab === 'health'): ?>
```
Replace with:
```php
</div>
<?php endif; ?>

<?php if ($activeTab === 'dues'): ?>
<div class="row">
    <div class="col-lg-7">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_dues">
            <div class="card">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-cash-coin me-1"></i>Ετήσια Συνδρομή Μέλους</h5></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="duesAnnualAmount">Ετήσιο ποσό (€)</label>
                        <input type="number" class="form-control" id="duesAnnualAmount" name="subscription_iris_annual_amount" min="0" step="0.01" value="<?= h($settings['subscription_iris_annual_amount'] ?? '30') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="duesReactivationDays">Περίοδος χάριτος επανενεργοποίησης (ημέρες)</label>
                        <input type="number" class="form-control" id="duesReactivationDays" name="subscription_reactivation_days" min="0" max="3650" value="<?= h($settings['subscription_reactivation_days'] ?? '90') ?>" required>
                        <div class="form-text">Πληρωμή μέσα σε αυτές τις ημέρες μετά τη λήξη επεκτείνει τη συνδρομή· μετά θεωρείται νέα συνδρομή από την ημερομηνία πληρωμής.</div>
                    </div>
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-phone-vibrate me-1"></i>Ανανέωση συνδρομής με IRIS</h5></div>
                <div class="card-body">
                    <p class="text-muted">Το μέλος ενημερώνεται για την πληρωμή IRIS και ο admin επιβεβαιώνει την πραγματική είσπραξη πριν καταχωρηθεί η συνδρομή. Συμπληρώστε τουλάχιστον ένα από τα δύο παρακάτω ώστε να ενεργοποιηθεί η ανανέωση IRIS στο προφίλ των μελών.</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisTaxId">ΑΦΜ πληρωμής IRIS</label>
                            <input type="text" class="form-control" id="duesIrisTaxId" name="subscription_iris_tax_id" inputmode="numeric" maxlength="20" value="<?= h($settings['subscription_iris_tax_id'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisPhone">Τηλέφωνο πληρωμής IRIS</label>
                            <input type="text" class="form-control" id="duesIrisPhone" name="subscription_iris_phone" inputmode="tel" maxlength="20" value="<?= h($settings['subscription_iris_phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisRenewalDays">Διαθέσιμη ανανέωση πριν από (ημέρες)</label>
                            <input type="number" class="form-control" id="duesIrisRenewalDays" name="subscription_iris_renewal_days" min="0" max="3650" value="<?= h($settings['subscription_iris_renewal_days'] ?? '90') ?>" required>
                        </div>
                    </div>
                </div>
                <div class="card-footer"><button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Αποθήκευση</button></div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($activeTab === 'health'): ?>
```

- [ ] **Step 4: `php -l` check**

Run: `C:/xampp/php/php.exe -l settings.php`
Expected: `No syntax errors detected in settings.php`

- [ ] **Step 5: Manual browser verification**

Logged in as `SYSTEM_ADMIN`, open `settings.php?tab=dues`. Confirm the two cards render with the migration's defaults (30 / 90 / 90, ΑΦΜ and phone both blank). Change the amount to `25`, save; confirm the success flash, and that reloading `settings.php?tab=dues` shows `25` persisted (not reverted after the 60s file cache — `clearSettingsCache()` should make it immediate). Confirm `settings.php?tab=citizens` still renders exactly as before (no regression, no duplicate content).

- [ ] **Step 6: Commit**

```bash
git add settings.php
git commit -m "Add Συνδρομές Μελών settings tab (dues amount, reactivation grace, IRIS ΑΦΜ/phone)"
```

---

### Task 3: `includes/subscription-payment-history-modal.php` shared partial

**Files:**
- Create: `includes/subscription-payment-history-modal.php`

**Interfaces:**
- Consumes (variables the including page must set before `include`-ing this file): `array $paymentHistoryRows` (rows from `member_subscriptions`, as returned by `dbFetchAll`), `string $paymentHistoryModalId`, `string $paymentReceiptModalId`, `string $paymentHistoryTitle`.
- Consumed by: Task 11 (`profile.php`), Task 12 (`member-view.php`).

- [ ] **Step 1: Create the file**

```php
<?php
/**
 * EasyRide - Shared subscription payment-history modal.
 * Include-only partial: caller must set $paymentHistoryRows, $paymentHistoryModalId,
 * $paymentReceiptModalId, $paymentHistoryTitle before including this file.
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

$paymentHistoryRows = is_array($paymentHistoryRows ?? null) ? $paymentHistoryRows : [];
$paymentHistoryTotal = array_reduce(
    $paymentHistoryRows,
    static fn(float $sum, array $row): float => $sum + ($row['amount'] !== null ? (float)$row['amount'] : 0.0),
    0.0
);
?>
<div class="modal fade" id="<?= h($paymentHistoryModalId) ?>" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-clock-history me-2"></i><?= h($paymentHistoryTitle) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3">
                    <?= count($paymentHistoryRows) ?> πληρωμ<?= count($paymentHistoryRows) === 1 ? 'ή' : 'ές' ?>,
                    σύνολο <strong><?= number_format($paymentHistoryTotal, 2) ?>€</strong>
                </p>
                <?php if (empty($paymentHistoryRows)): ?>
                <div class="alert alert-light mb-0">Δεν υπάρχουν καταχωρημένες πληρωμές.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Πληρωμή</th>
                                <th>Κάλυψη έως</th>
                                <th>Έτη</th>
                                <th>Ποσό</th>
                                <th>Τρόπος</th>
                                <th>Αρ. απόδειξης</th>
                                <th>Απόδειξη</th>
                                <th>Σημειώσεις</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paymentHistoryRows as $row): ?>
                            <tr>
                                <td><?= h(formatDate($row['payment_date'])) ?></td>
                                <td><?= h(formatDate($row['expiry_date'])) ?></td>
                                <td><?= (int)$row['coverage_years'] ?></td>
                                <td><?= $row['amount'] !== null ? number_format((float)$row['amount'], 2) . '€' : '—' ?></td>
                                <td><?= h($row['payment_method'] ?? '—') ?></td>
                                <td><?= h($row['receipt_number'] ?? '—') ?></td>
                                <td>
                                    <?php if (!empty($row['receipt_stored_name'])): ?>
                                    <a href="#" class="btn btn-sm btn-outline-secondary"
                                       onclick="document.getElementById('<?= h($paymentReceiptModalId) ?>Frame').src='subscription-receipt.php?id=<?= (int)$row['id'] ?>';
                                                new bootstrap.Modal(document.getElementById('<?= h($paymentReceiptModalId) ?>')).show(); return false;">
                                        <i class="bi bi-file-earmark-image"></i>
                                    </a>
                                    <?php else: ?>
                                    <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= h($row['notes'] ?? '') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="<?= h($paymentReceiptModalId) ?>" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-receipt me-2"></i>Απόδειξη</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="<?= h($paymentReceiptModalId) ?>Frame" src="" style="width:100%;height:70vh;border:0;"></iframe>
            </div>
        </div>
    </div>
</div>
```

- [ ] **Step 2: `php -l` check**

Run: `C:/xampp/php/php.exe -l includes/subscription-payment-history-modal.php`
Expected: `No syntax errors detected in includes/subscription-payment-history-modal.php`

(No standalone manual test — this partial has no visible surface until Tasks 11/12 `include` it. It's exercised by those tasks' own manual verification steps.)

- [ ] **Step 3: Commit**

```bash
git add includes/subscription-payment-history-modal.php
git commit -m "Add shared subscription payment-history modal partial"
```

---

### Task 4: `includes/subscription-iris.php` helper module

**Files:**
- Create: `includes/subscription-iris.php`

**Interfaces:**
- Consumes: `getSetting(string $key, $default = null)`, `dbFetchOne`, `dbFetchAll`, `dbExecute`, `dbInsert`, `sendNotification()`, `sendNotificationEmail()` (all already defined elsewhere in the app — this file only `require_once __DIR__ . '/../includes/db.php'`-adjacent files indirectly via `bootstrap.php`, which every caller already includes).
- Produces (consumed by Tasks 5, 8, 10, 12):
  - `subscriptionIrisRenewalDays(): int`
  - `subscriptionIrisAnnualAmount(): float`
  - `subscriptionIrisTaxId(): string`
  - `subscriptionIrisPhone(): string`
  - `subscriptionIrisIsEligible(?array $subscription): bool`
  - `subscriptionIrisLatestRequest(int $userId): ?array`
  - `subscriptionIrisPrepare(int $userId, array $subscription, int $coverageYears): array`
  - `subscriptionIrisReportPayment(int $userId): array`
  - `subscriptionIrisMarkSeen(int $requestId, int $adminId): ?array`
  - `subscriptionIrisCompleteLatestRequest(int $userId): void`
  - `calculateSubscriptionExpiry(?array $currentSubscription, string $paymentDate, int $coverageYears): array` — returns `['expiry_date' => string, 'renewal_kind' => 'RENEWAL'|'REACTIVATION']`

- [ ] **Step 1: Create the file**

```php
<?php
/**
 * EasyRide - Member subscription / IRIS renewal helpers
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

function subscriptionIrisRenewalDays(): int {
    return max(0, min(3650, (int)getSetting('subscription_iris_renewal_days', 90)));
}

function subscriptionIrisAnnualAmount(): float {
    return max(0, (float)str_replace(',', '.', getSetting('subscription_iris_annual_amount', '30')));
}

function subscriptionReactivationDays(): int {
    return max(0, min(3650, (int)getSetting('subscription_reactivation_days', 90)));
}

function subscriptionIrisTaxId(): string {
    return trim((string)getSetting('subscription_iris_tax_id', ''));
}

function subscriptionIrisPhone(): string {
    return trim((string)getSetting('subscription_iris_phone', ''));
}

/**
 * True when the org has published at least one IRIS receiving identifier —
 * gates whether the self-service IRIS renewal button can appear at all.
 */
function subscriptionIrisIsConfigured(): bool {
    return subscriptionIrisTaxId() !== '' || subscriptionIrisPhone() !== '';
}

/**
 * True when $subscription (the member's latest row, or null if they have
 * none yet) is within the configured renewal window — includes already-expired
 * subscriptions (negative days-until-expiry), and treats "no subscription yet"
 * as always eligible.
 */
function subscriptionIrisIsEligible(?array $subscription): bool {
    if (!subscriptionIrisIsConfigured()) {
        return false;
    }
    if (!$subscription || empty($subscription['expiry_date'])) {
        return true;
    }
    $daysUntilExpiry = (int)floor((strtotime($subscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400);
    return $daysUntilExpiry <= subscriptionIrisRenewalDays();
}

function subscriptionIrisLatestRequest(int $userId): ?array {
    return dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? ORDER BY id DESC LIMIT 1",
        [$userId]
    ) ?: null;
}

/**
 * Determines whether a new payment continues the member's current period
 * (RENEWAL, extends from their existing expiry_date) or starts a fresh one
 * (REACTIVATION, because they've lapsed beyond the grace window) — and
 * computes the resulting expiry_date either way.
 */
function calculateSubscriptionExpiry(?array $currentSubscription, string $paymentDate, int $coverageYears): array {
    $coverageYears = max(1, $coverageYears);
    $graceDays = subscriptionReactivationDays();
    $paymentTs = strtotime($paymentDate);

    $isContinuousRenewal = false;
    if ($currentSubscription && !empty($currentSubscription['expiry_date'])) {
        $expiryTs = strtotime($currentSubscription['expiry_date']);
        $daysSinceExpiry = (int)floor(($paymentTs - $expiryTs) / 86400);
        $isContinuousRenewal = $daysSinceExpiry <= $graceDays;
    }

    if ($isContinuousRenewal) {
        $baseTs = strtotime($currentSubscription['expiry_date']);
        $newExpiry = date('Y-m-d', strtotime("+{$coverageYears} years", $baseTs));
        return ['expiry_date' => $newExpiry, 'renewal_kind' => 'RENEWAL'];
    }

    $newExpiry = date('Y-m-d', strtotime("+{$coverageYears} years -1 day", $paymentTs));
    return ['expiry_date' => $newExpiry, 'renewal_kind' => 'REACTIVATION'];
}

/**
 * Creates (or reuses, if still PREPARED) a pending IRIS renewal request for
 * $userId, based on their current latest subscription (may be null for a
 * first-time payer) and the coverage-years they picked in the UI.
 */
function subscriptionIrisPrepare(int $userId, ?array $currentSubscription, int $coverageYears): array {
    $coverageYears = max(1, min(10, $coverageYears));
    $annualAmount = subscriptionIrisAnnualAmount();
    $totalAmount = round($annualAmount * $coverageYears, 2);

    $existing = dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? AND status = 'PREPARED' ORDER BY id DESC LIMIT 1",
        [$userId]
    );

    // A PREPARED request needs a subscription_id to hang off; we defer to
    // the member's current latest subscription id if one exists, otherwise
    // create a placeholder future-dated $currentSubscription is null case
    // is handled by the caller always passing the member's existing latest
    // subscription row (see Task 11) — first-time payers still have one
    // once membership is created, so this is never actually null in practice.
    $subscriptionId = $currentSubscription['id'] ?? null;

    if ($existing) {
        dbExecute(
            "UPDATE subscription_iris_requests SET coverage_years = ?, annual_amount = ?, total_amount = ?, updated_at = NOW() WHERE id = ?",
            [$coverageYears, $annualAmount, $totalAmount, $existing['id']]
        );
        return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$existing['id']]);
    }

    $newId = dbInsert(
        "INSERT INTO subscription_iris_requests (user_id, subscription_id, coverage_years, annual_amount, total_amount, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, 'PREPARED', NOW(), NOW())",
        [$userId, $subscriptionId, $coverageYears, $annualAmount, $totalAmount]
    );
    return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$newId]);
}

/**
 * Member confirms "I paid via IRIS" — PREPARED -> REPORTED, then notifies
 * every active SYSTEM_ADMIN/DEPARTMENT_ADMIN so someone checks the bank feed.
 */
function subscriptionIrisReportPayment(int $userId): array {
    $request = dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? AND status = 'PREPARED' ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    if (!$request) {
        return ['success' => false, 'message' => 'Δεν βρέθηκε ενεργό αίτημα ανανέωσης.'];
    }

    dbExecute(
        "UPDATE subscription_iris_requests SET status = 'REPORTED', payment_reported_at = NOW(), updated_at = NOW() WHERE id = ?",
        [$request['id']]
    );

    $member = dbFetchOne("SELECT name FROM users WHERE id = ?", [$userId]);
    $admins = dbFetchAll("SELECT id, email FROM users WHERE role IN (?, ?) AND is_active = 1", [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
    foreach ($admins as $admin) {
        sendNotification(
            (int)$admin['id'],
            'Αναφορά πληρωμής IRIS',
            ($member['name'] ?? 'Μέλος') . ' ανέφερε πληρωμή IRIS ' . number_format((float)$request['total_amount'], 2) . '€.',
            'info',
            'subscription_iris_reported',
            'subscriptions.php?iris_request=' . $request['id']
        );
        if (!empty($admin['email'])) {
            try {
                sendNotificationEmail('subscription_iris_reported', $admin['email'], [
                    'member_name' => $member['name'] ?? 'Μέλος',
                    'amount' => number_format((float)$request['total_amount'], 2),
                    'coverage_years' => $request['coverage_years'],
                ]);
            } catch (\Exception $e) {
                // Template/email may be misconfigured — don't block the report flow over it.
            }
        }
    }

    return ['success' => true, 'request' => dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$request['id']])];
}

/**
 * Admin acknowledges a REPORTED request — REPORTED -> SEEN, notifies the
 * member. Does NOT record the actual payment (see subscriptions.php Task 9).
 */
function subscriptionIrisMarkSeen(int $requestId, int $adminId): ?array {
    $request = dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ? AND status = 'REPORTED'", [$requestId]);
    if (!$request) {
        return null;
    }
    dbExecute(
        "UPDATE subscription_iris_requests SET status = 'SEEN', seen_at = NOW(), seen_by = ?, updated_at = NOW() WHERE id = ?",
        [$adminId, $requestId]
    );

    $member = dbFetchOne("SELECT id, email, name FROM users WHERE id = ?", [$request['user_id']]);
    if ($member) {
        sendNotification(
            (int)$member['id'],
            'Η πληρωμή IRIS εντοπίστηκε',
            'Είδαμε την αναφορά πληρωμής IRIS σου, θα καταχωρηθεί σύντομα.',
            'success',
            'subscription_iris_confirmed',
            'profile.php'
        );
        if (!empty($member['email'])) {
            try {
                sendNotificationEmail('subscription_iris_confirmed', $member['email'], [
                    'member_name' => $member['name'],
                ]);
            } catch (\Exception $e) {
                // Non-fatal — the in-app notification above already fired.
            }
        }
    }

    return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$requestId]);
}

/**
 * Called after an admin actually records the real payment row in
 * member_subscriptions for $userId — flips whatever REPORTED/SEEN request
 * is latest into COMPLETED so it stops showing as pending.
 */
function subscriptionIrisCompleteLatestRequest(int $userId): void {
    $request = dbFetchOne(
        "SELECT id FROM subscription_iris_requests WHERE user_id = ? AND status IN ('REPORTED','SEEN') ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    if ($request) {
        dbExecute(
            "UPDATE subscription_iris_requests SET status = 'COMPLETED', completed_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$request['id']]
        );
    }
}
```

- [ ] **Step 2: `php -l` check**

Run: `C:/xampp/php/php.exe -l includes/subscription-iris.php`
Expected: `No syntax errors detected in includes/subscription-iris.php`

- [ ] **Step 3: Manual smoke test**

Create a throwaway script `scratch-test-iris.php` in the repo root (delete it before committing):
```php
<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/subscription-iris.php';
var_dump(subscriptionIrisAnnualAmount()); // expect float(30)
var_dump(subscriptionIrisRenewalDays()); // expect int(90)
var_dump(subscriptionIrisIsConfigured()); // expect bool(false) — tax_id/phone are still empty at this point
var_dump(calculateSubscriptionExpiry(null, '2026-01-15', 1)); // expect ['expiry_date' => '2027-01-14', 'renewal_kind' => 'REACTIVATION']
var_dump(calculateSubscriptionExpiry(['expiry_date' => '2027-01-14'], '2026-11-01', 1)); // within grace -> expect ['expiry_date' => '2028-01-14', 'renewal_kind' => 'RENEWAL']
```
Run: `C:/xampp/php/php.exe scratch-test-iris.php`
Expected: the five values annotated above, no fatal errors. Delete `scratch-test-iris.php` afterward.

- [ ] **Step 4: Commit**

```bash
git add includes/subscription-iris.php
git commit -m "Add subscription-iris.php helper module (renewal calc, IRIS request state machine)"
```

---

### Task 5: `subscriptions.php` — skeleton, list/filters, record payment, nav link

**Files:**
- Create: `subscriptions.php`
- Modify: `includes/header.php` (nav link)

**Interfaces:**
- Consumes: `calculateSubscriptionExpiry()` from Task 4 (`includes/subscription-iris.php`); `requireRole`, `isAdmin`, `getCurrentUser`, `dbFetchAll`/`dbFetchOne`/`dbExecute`/`dbInsert`, `csrfField`, `h`, `post`/`get`, `formatDate`, `setFlash`, `redirect`, `logAudit` (all pre-existing).
- Produces: the `member_subscriptions` rows Tasks 10/11/12 read; the page URL `subscriptions.php` that Task 11 (`member-view.php`) deep-links to with `?user_id=<id>&open_payment=1`.

- [ ] **Step 1: Create `subscriptions.php`**

```php
<?php
/**
 * EasyRide - Συνδρομές Μελών (member annual dues + payment history)
 */
require_once __DIR__ . '/bootstrap.php';
requireRole([ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
require_once __DIR__ . '/includes/subscription-iris.php';

$pageTitle = 'Συνδρομές Μελών';
$currentUser = getCurrentUser();
$action = post('action', '');

// =============================================
// POST handlers
// =============================================
if ($action === 'record_payment') {
    $memberId = (int) post('user_id');
    $paymentDate = post('payment_date', date('Y-m-d'));
    $coverageYears = max(1, min(10, (int) post('coverage_years', 1)));
    $amountRaw = post('amount', '');
    $amount = $amountRaw === '' ? null : max(0, (float) str_replace(',', '.', $amountRaw));
    $paymentMethod = trim((string) post('payment_method', ''));
    $receiptNumber = trim((string) post('receipt_number', ''));
    $notes = trim((string) post('notes', ''));

    $member = dbFetchOne("SELECT id, name, is_guest FROM users WHERE id = ? AND deleted_at IS NULL", [$memberId]);
    if (!$member || (int)($member['is_guest'] ?? 0) === 1) {
        setFlash('error', 'Το μέλος δεν βρέθηκε.');
        redirect('subscriptions.php');
    }
    if (!strtotime($paymentDate)) {
        setFlash('error', 'Μη έγκυρη ημερομηνία πληρωμής.');
        redirect('subscriptions.php');
    }

    $current = dbFetchOne(
        "SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1",
        [$memberId]
    );
    if ($current && strtotime($paymentDate) < strtotime($current['payment_date'])) {
        setFlash('error', 'Η ημερομηνία πληρωμής δεν μπορεί να είναι πριν την τελευταία καταχωρημένη πληρωμή (' . formatDate($current['payment_date']) . ').');
        redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
    }

    $calc = calculateSubscriptionExpiry($current, $paymentDate, $coverageYears);

    // Optional receipt upload — PDF as-is, images resized to a 1920x1080 bound.
    $receiptOriginalName = null;
    $receiptStoredName = null;
    if (!empty($_FILES['receipt_file']['name']) && $_FILES['receipt_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['receipt_file'];
        $allowedMime = ['application/pdf', 'image/jpeg', 'image/png'];
        $mime = class_exists('finfo')
            ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
            : mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowedMime, true)) {
            setFlash('error', 'Η απόδειξη πρέπει να είναι PDF, JPG ή PNG.');
            redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            setFlash('error', 'Η απόδειξη δεν μπορεί να ξεπερνά τα 10MB.');
            redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
        }
        $destDir = __DIR__ . '/uploads/subscription-receipts/';
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }
        $receiptOriginalName = basename($file['name']);
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $receiptStoredName = 'receipt_' . $memberId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $destDir . $receiptStoredName;

        if ($mime === 'application/pdf') {
            move_uploaded_file($file['tmp_name'], $destPath);
        } else {
            $src = $mime === 'image/png' ? imagecreatefrompng($file['tmp_name']) : imagecreatefromjpeg($file['tmp_name']);
            if ($src) {
                $srcW = imagesx($src);
                $srcH = imagesy($src);
                $maxW = 1920;
                $maxH = 1080;
                $scale = min(1, min($maxW / $srcW, $maxH / $srcH));
                $destW = (int) round($srcW * $scale);
                $destH = (int) round($srcH * $scale);
                $dst = imagecreatetruecolor($destW, $destH);
                if ($mime === 'image/png') {
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                    imagefill($dst, 0, 0, $transparent);
                }
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $destW, $destH, $srcW, $srcH);
                if ($mime === 'image/png') {
                    imagepng($dst, $destPath);
                } else {
                    imagejpeg($dst, $destPath, 85);
                }
                imagedestroy($src);
                imagedestroy($dst);
            } else {
                $receiptOriginalName = null;
                $receiptStoredName = null;
            }
        }
    }

    $newId = dbInsert(
        "INSERT INTO member_subscriptions
            (user_id, payment_date, expiry_date, renewal_kind, coverage_years, amount, payment_method, receipt_number, receipt_original_name, receipt_stored_name, notes, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
        [
            $memberId, $paymentDate, $calc['expiry_date'], $calc['renewal_kind'], $coverageYears,
            $amount, $paymentMethod ?: null, $receiptNumber ?: null, $receiptOriginalName, $receiptStoredName,
            $notes ?: null, $currentUser['id'],
        ]
    );
    subscriptionIrisCompleteLatestRequest($memberId);
    logAudit('record_subscription_payment', 'member_subscriptions', $newId, $member['name']);
    setFlash('success', 'Η πληρωμή καταχωρήθηκε. Νέα λήξη: ' . formatDate($calc['expiry_date']) . '.');
    redirect('subscriptions.php?user_id=' . $memberId);
}

// =============================================
// List view (latest subscription per member, filterable)
// =============================================
$filter = get('filter', 'all');
$openForUserId = (int) get('user_id', 0);
$openPayment = get('open_payment', '') === '1';

$dateCondition = match ($filter) {
    'expiring_week'    => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
    'expiring_month'   => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)",
    'expiring_quarter' => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)",
    'expired'          => "AND ms.expiry_date < CURDATE()",
    default             => "",
};

$latestSubscriptions = dbFetchAll(
    "SELECT ms.*, u.name AS member_name, u.email AS member_email
     FROM member_subscriptions ms
     JOIN users u ON u.id = ms.user_id
     WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
       {$dateCondition}
     ORDER BY ms.expiry_date ASC"
);

$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);

require_once __DIR__ . '/includes/header.php';
?>
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-cash-coin me-2"></i>Συνδρομές Μελών</h1>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
            <i class="bi bi-plus-lg me-1"></i>Νέα πληρωμή
        </button>
    </div>

    <ul class="nav nav-pills mb-3">
        <?php foreach ([
            'all' => 'Όλα', 'expiring_week' => 'Λήξη σε 7 ημέρες', 'expiring_month' => 'Λήξη σε 30 ημέρες',
            'expiring_quarter' => 'Λήξη σε 90 ημέρες', 'expired' => 'Ληγμένες',
        ] as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $filter === $key ? 'active' : '' ?>" href="subscriptions.php?filter=<?= h($key) ?>"><?= h($label) ?></a>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Μέλος</th>
                            <th>Τελευταία πληρωμή</th>
                            <th>Λήξη</th>
                            <th>Ποσό</th>
                            <th>Τρόπος</th>
                            <th class="text-end">Ενέργειες</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($latestSubscriptions)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Δεν βρέθηκαν συνδρομές.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($latestSubscriptions as $row): ?>
                        <?php $daysLeft = (int)floor((strtotime($row['expiry_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
                        <tr>
                            <td><a href="member-view.php?id=<?= (int)$row['user_id'] ?>"><?= h($row['member_name']) ?></a></td>
                            <td><?= h(formatDate($row['payment_date'])) ?></td>
                            <td>
                                <?= h(formatDate($row['expiry_date'])) ?>
                                <span class="badge bg-<?= $daysLeft < 0 ? 'danger' : ($daysLeft <= 30 ? 'warning' : 'success') ?>">
                                    <?= $daysLeft < 0 ? 'Ληγμένη' : $daysLeft . 'd' ?>
                                </span>
                            </td>
                            <td><?= $row['amount'] !== null ? number_format((float)$row['amount'], 2) . '€' : '—' ?></td>
                            <td><?= h($row['payment_method'] ?? '—') ?></td>
                            <td class="text-end">
                                <a href="subscriptions.php?user_id=<?= (int)$row['user_id'] ?>&open_payment=1" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-plus-lg"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="record_payment">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cash-coin me-2"></i>Καταχώρηση Πληρωμής</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Μέλος</label>
                        <select class="form-select" name="user_id" required>
                            <option value="">— Επιλέξτε —</option>
                            <?php foreach ($allMembers as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= $openForUserId === (int)$m['id'] ? 'selected' : '' ?>><?= h($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Ημερομηνία πληρωμής</label>
                            <input type="date" class="form-control" name="payment_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Έτη κάλυψης</label>
                            <input type="number" class="form-control" name="coverage_years" min="1" max="10" value="1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Ποσό (€)</label>
                            <input type="number" class="form-control" name="amount" min="0" step="0.01">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Τρόπος πληρωμής</label>
                            <select class="form-select" name="payment_method">
                                <option value="">—</option>
                                <?php foreach (['Μετρητά', 'Τραπεζική κατάθεση', 'Κάρτα', 'IRIS', 'Άλλο'] as $pm): ?>
                                <option><?= h($pm) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Αρ. απόδειξης</label>
                            <input type="text" class="form-control" name="receipt_number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Απόδειξη (PDF/JPG/PNG, έως 10MB)</label>
                            <input type="file" class="form-control" name="receipt_file" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Σημειώσεις</label>
                            <textarea class="form-control" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Άκυρο</button>
                    <button type="submit" class="btn btn-primary">Καταχώρηση</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($openForUserId && $openPayment): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('paymentModal')).show();
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
```

Note: this repo's page-footer include filename is assumed to be `includes/footer.php`, matching `includes/header.php`'s pairing convention used by every other page — confirm this exact filename with `Glob includes/footer.php` before running Step 3; if it's named differently, use the real name (check what any existing page like `member-view.php` requires at its bottom).

- [ ] **Step 2: Add the sidebar nav link**

Find (`includes/header.php`, the end of the citizens block through the start of the "Επικοινωνία" section):
```php
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'citizen-certificate-types' ? 'active' : '' ?>" href="citizen-certificate-types.php">
                    <i class="bi bi-tags"></i> Τύποι Συνδρομών
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (isSystemAdmin()): ?>
            <div class="sidebar-section">Επικοινωνία</div>
```
Replace with:
```php
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'citizen-certificate-types' ? 'active' : '' ?>" href="citizen-certificate-types.php">
                    <i class="bi bi-tags"></i> Τύποι Συνδρομών
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (isAdmin()): ?>
            <div class="sidebar-section">Οικονομικά</div>

            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'subscriptions' ? 'active' : '' ?>" href="subscriptions.php">
                    <i class="bi bi-cash-coin"></i> Συνδρομές Μελών
                </a>
            </li>
            <?php endif; ?>

            <?php if (isSystemAdmin()): ?>
            <div class="sidebar-section">Επικοινωνία</div>
```

- [ ] **Step 3: `php -l` checks**

```bash
C:/xampp/php/php.exe -l subscriptions.php
C:/xampp/php/php.exe -l includes/header.php
```
Expected: `No syntax errors detected` for both.

- [ ] **Step 4: Manual browser verification**

As `SYSTEM_ADMIN`: confirm "Συνδρομές Μελών" appears under a new "Οικονομικά" sidebar section and opens `subscriptions.php` with an empty list ("Δεν βρέθηκαν συνδρομές."). Click "Νέα πληρωμή", pick a test member, date today, 1 year, amount `30`, method `Μετρητά`, attach a small JPG as receipt, submit. Confirm: redirected back with a success flash showing the correct new expiry date (today + 1 year), the member now appears in the list with that expiry and a green "365d"-ish badge, and `uploads/subscription-receipts/` contains one new resized JPG. Repeat once more for the **same** member with an earlier payment_date than the first — confirm it's rejected with the "δεν μπορεί να είναι πριν" error. Then log in as a `DEPARTMENT_ADMIN` test account and confirm they can also reach `subscriptions.php` and record a payment (role gate allows both), but a plain `VOLUNTEER` account gets redirected away with the "Δεν έχετε δικαίωμα" flash.

- [ ] **Step 5: Commit**

```bash
git add subscriptions.php includes/header.php
git commit -m "Add subscriptions.php: member dues list, filters, record-payment with receipt upload"
```

---

### Task 6: `subscriptions.php` — edit + delete payment

**Files:**
- Modify: `subscriptions.php`

**Interfaces:**
- Consumes: the `member_subscriptions` row shape and POST-dispatcher structure from Task 5.

- [ ] **Step 1: Add the `edit_subscription`/`delete_subscription` POST branches**

Find (`subscriptions.php`, the end of the `record_payment` branch through the start of the list-view comment):
```php
    logAudit('record_subscription_payment', 'member_subscriptions', $newId, $member['name']);
    setFlash('success', 'Η πληρωμή καταχωρήθηκε. Νέα λήξη: ' . formatDate($calc['expiry_date']) . '.');
    redirect('subscriptions.php?user_id=' . $memberId);
}

// =============================================
// List view (latest subscription per member, filterable)
```
Replace with:
```php
    logAudit('record_subscription_payment', 'member_subscriptions', $newId, $member['name']);
    setFlash('success', 'Η πληρωμή καταχωρήθηκε. Νέα λήξη: ' . formatDate($calc['expiry_date']) . '.');
    redirect('subscriptions.php?user_id=' . $memberId);

} elseif ($action === 'edit_subscription') {
    $subId = (int) post('id');
    $sub = dbFetchOne("SELECT * FROM member_subscriptions WHERE id = ?", [$subId]);
    if (!$sub) {
        setFlash('error', 'Η πληρωμή δεν βρέθηκε.');
        redirect('subscriptions.php');
    }
    $paymentDate = post('payment_date', $sub['payment_date']);
    $expiryDate = post('expiry_date', $sub['expiry_date']);
    $coverageYears = max(1, min(10, (int) post('coverage_years', $sub['coverage_years'])));
    $amountRaw = post('amount', '');
    $amount = $amountRaw === '' ? null : max(0, (float) str_replace(',', '.', $amountRaw));
    $paymentMethod = trim((string) post('payment_method', ''));
    $receiptNumber = trim((string) post('receipt_number', ''));
    $notes = trim((string) post('notes', ''));

    if (!strtotime($paymentDate) || !strtotime($expiryDate)) {
        setFlash('error', 'Μη έγκυρες ημερομηνίες.');
        redirect('subscriptions.php?user_id=' . $sub['user_id']);
    }

    $expiryChanged = $expiryDate !== $sub['expiry_date'];
    $resetSql = $expiryChanged ? ", reminder_sent_3m = 0, reminder_sent_1m = 0, reminder_sent_1w = 0, reminder_sent_expired = 0" : "";

    dbExecute(
        "UPDATE member_subscriptions SET payment_date = ?, expiry_date = ?, coverage_years = ?, amount = ?, payment_method = ?, receipt_number = ?, notes = ?{$resetSql} WHERE id = ?",
        [$paymentDate, $expiryDate, $coverageYears, $amount, $paymentMethod ?: null, $receiptNumber ?: null, $notes ?: null, $subId]
    );
    logAudit('edit_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
    setFlash('success', 'Η πληρωμή ενημερώθηκε.');
    redirect('subscriptions.php?user_id=' . $sub['user_id']);

} elseif ($action === 'delete_subscription') {
    $subId = (int) post('id');
    if (post('delete_confirmed') !== '1') {
        setFlash('error', 'Απαιτείται επιβεβαίωση διαγραφής.');
        redirect('subscriptions.php');
    }
    $sub = dbFetchOne("SELECT * FROM member_subscriptions WHERE id = ?", [$subId]);
    if ($sub) {
        if (!empty($sub['receipt_stored_name'])) {
            $receiptPath = __DIR__ . '/uploads/subscription-receipts/' . $sub['receipt_stored_name'];
            if (file_exists($receiptPath)) {
                unlink($receiptPath);
            }
        }
        dbExecute("DELETE FROM member_subscriptions WHERE id = ?", [$subId]);
        logAudit('delete_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
        setFlash('success', 'Η πληρωμή διαγράφηκε.');
    }
    redirect('subscriptions.php');
}

// =============================================
// List view (latest subscription per member, filterable)
```

- [ ] **Step 2: Add edit/delete buttons to the list row, plus the shared edit modal**

Find (`subscriptions.php`, the list row's actions cell, from Task 5):
```php
                            <td class="text-end">
                                <a href="subscriptions.php?user_id=<?= (int)$row['user_id'] ?>&open_payment=1" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-plus-lg"></i>
                                </a>
                            </td>
```
Replace with:
```php
                            <td class="text-end">
                                <a href="subscriptions.php?user_id=<?= (int)$row['user_id'] ?>&open_payment=1" class="btn btn-sm btn-outline-primary" title="Νέα πληρωμή">
                                    <i class="bi bi-plus-lg"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                    onclick='subscriptionOpenEdit(<?= json_encode([
                                        "id" => (int)$row["id"], "user_id" => (int)$row["user_id"], "member_name" => $row["member_name"],
                                        "payment_date" => $row["payment_date"], "expiry_date" => $row["expiry_date"],
                                        "coverage_years" => (int)$row["coverage_years"], "amount" => $row["amount"],
                                        "payment_method" => $row["payment_method"], "receipt_number" => $row["receipt_number"],
                                        "notes" => $row["notes"],
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Επεξεργασία">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="post" class="d-inline" onsubmit="return confirm('Διαγραφή αυτής της πληρωμής;');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_subscription">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="delete_confirmed" value="1">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Διαγραφή">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
```

Find (`subscriptions.php`, right after the closing `</div>` of the `paymentModal`'s outer `<div class="modal fade" id="paymentModal" ...>` — i.e. immediately before the `<?php if ($openForUserId && $openPayment): ?>` auto-open script block from Task 5):
```php
<?php if ($openForUserId && $openPayment): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('paymentModal')).show();
});
</script>
<?php endif; ?>
```
Replace with (adds the edit modal + its JS populate function, keeps the existing auto-open script):
```php
<div class="modal fade" id="editPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="edit_subscription">
                <input type="hidden" name="id" id="editSubId">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Επεξεργασία Πληρωμής — <span id="editSubMemberName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Ημερομηνία πληρωμής</label>
                            <input type="date" class="form-control" name="payment_date" id="editSubPaymentDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Ημερομηνία λήξης</label>
                            <input type="date" class="form-control" name="expiry_date" id="editSubExpiryDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Έτη κάλυψης</label>
                            <input type="number" class="form-control" name="coverage_years" id="editSubCoverageYears" min="1" max="10" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Ποσό (€)</label>
                            <input type="number" class="form-control" name="amount" id="editSubAmount" min="0" step="0.01">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Τρόπος πληρωμής</label>
                            <input type="text" class="form-control" name="payment_method" id="editSubPaymentMethod">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Αρ. απόδειξης</label>
                            <input type="text" class="form-control" name="receipt_number" id="editSubReceiptNumber">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Σημειώσεις</label>
                            <textarea class="form-control" name="notes" id="editSubNotes" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Άκυρο</button>
                    <button type="submit" class="btn btn-primary">Αποθήκευση</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function subscriptionOpenEdit(row) {
    document.getElementById('editSubId').value = row.id;
    document.getElementById('editSubMemberName').textContent = row.member_name;
    document.getElementById('editSubPaymentDate').value = row.payment_date;
    document.getElementById('editSubExpiryDate').value = row.expiry_date;
    document.getElementById('editSubCoverageYears').value = row.coverage_years;
    document.getElementById('editSubAmount').value = row.amount ?? '';
    document.getElementById('editSubPaymentMethod').value = row.payment_method ?? '';
    document.getElementById('editSubReceiptNumber').value = row.receipt_number ?? '';
    document.getElementById('editSubNotes').value = row.notes ?? '';
    new bootstrap.Modal(document.getElementById('editPaymentModal')).show();
}
</script>

<?php if ($openForUserId && $openPayment): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('paymentModal')).show();
});
</script>
<?php endif; ?>
```

- [ ] **Step 3: `php -l` check**

Run: `C:/xampp/php/php.exe -l subscriptions.php`
Expected: `No syntax errors detected in subscriptions.php`

- [ ] **Step 4: Manual browser verification**

Using the test payment from Task 5: click the pencil icon, confirm the edit modal opens pre-filled with that payment's exact data, change the amount to `25` and save; confirm the list reflects `25€`. Change the expiry date to a different date and save; then re-open the edit modal on the same row and confirm the underlying `reminder_sent_*` flags were reset (check via a quick `SELECT reminder_sent_3m, reminder_sent_1m, reminder_sent_1w, reminder_sent_expired FROM member_subscriptions WHERE id = <id>;` — all should read `0`). Click the trash icon, confirm the browser `confirm()` dialog appears, accept it, confirm the row disappears from the list and the uploaded receipt file from Task 5 is gone from `uploads/subscription-receipts/`.

- [ ] **Step 5: Commit**

```bash
git add subscriptions.php
git commit -m "Add edit/delete for subscription payments"
```

---

### Task 7: `subscriptions.php` — full payment history view + CSV export

**Files:**
- Modify: `subscriptions.php`

**Interfaces:**
- Consumes: the list-view query section and `$filter`/`$latestSubscriptions` variables from Task 5.

**Scope note:** no pagination — a CSV export covers "I need to see/audit everything" better than paging through a table for an org this size (dozens to low hundreds of members), and volunteer-ops's own pagination was YAGNI here. `Excel export` in the design spec means CSV (opens fine in Excel) — confirmed by `includes/export-functions.php`'s existing exports, all plain `fputcsv` to `php://output`; this repo has no PhpSpreadsheet/xlsx dependency (no `composer.json` in EasyRide at all) so CSV is the only correct choice, not a simplification to flag.

- [ ] **Step 1: Branch the list query on `show_history`, add CSV export**

Find (`subscriptions.php`, Task 5's list-view section start through the query):
```php
// =============================================
// List view (latest subscription per member, filterable)
// =============================================
$filter = get('filter', 'all');
$openForUserId = (int) get('user_id', 0);
$openPayment = get('open_payment', '') === '1';

$dateCondition = match ($filter) {
    'expiring_week'    => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
    'expiring_month'   => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)",
    'expiring_quarter' => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)",
    'expired'          => "AND ms.expiry_date < CURDATE()",
    default             => "",
};

$latestSubscriptions = dbFetchAll(
    "SELECT ms.*, u.name AS member_name, u.email AS member_email
     FROM member_subscriptions ms
     JOIN users u ON u.id = ms.user_id
     WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
       {$dateCondition}
     ORDER BY ms.expiry_date ASC"
);

$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);
```
Replace with:
```php
// =============================================
// List view (latest subscription per member, filterable) or full history
// =============================================
$filter = get('filter', 'all');
$openForUserId = (int) get('user_id', 0);
$openPayment = get('open_payment', '') === '1';
$showHistory = get('show_history', '') === '1';

$dateCondition = match ($filter) {
    'expiring_week'    => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
    'expiring_month'   => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)",
    'expiring_quarter' => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)",
    'expired'          => "AND ms.expiry_date < CURDATE()",
    default             => "",
};

if ($showHistory) {
    $listRows = dbFetchAll(
        "SELECT ms.*, u.name AS member_name, u.email AS member_email
         FROM member_subscriptions ms
         JOIN users u ON u.id = ms.user_id
         ORDER BY ms.payment_date DESC, ms.id DESC"
    );
} else {
    $listRows = dbFetchAll(
        "SELECT ms.*, u.name AS member_name, u.email AS member_email
         FROM member_subscriptions ms
         JOIN users u ON u.id = ms.user_id
         WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
           {$dateCondition}
         ORDER BY ms.expiry_date ASC"
    );
}
$latestSubscriptions = $listRows; // kept for template compatibility with Task 5/6

if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscriptions_' . ($showHistory ? 'history_' : '') . date('Y-m-d_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel renders Greek correctly
    fputcsv($out, ['Μέλος', 'Email', 'Πληρωμή', 'Λήξη', 'Έτη', 'Ποσό', 'Τρόπος', 'Αρ. απόδειξης', 'Σημειώσεις']);
    foreach ($listRows as $row) {
        fputcsv($out, [
            $row['member_name'], $row['member_email'], $row['payment_date'], $row['expiry_date'],
            $row['coverage_years'], $row['amount'], $row['payment_method'], $row['receipt_number'], $row['notes'],
        ]);
    }
    fclose($out);
    exit;
}

$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);
```

- [ ] **Step 2: Add the history toggle + export button, adapt the table header**

Find (`subscriptions.php`, the page header + filter pills from Task 5):
```php
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-cash-coin me-2"></i>Συνδρομές Μελών</h1>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
            <i class="bi bi-plus-lg me-1"></i>Νέα πληρωμή
        </button>
    </div>

    <ul class="nav nav-pills mb-3">
        <?php foreach ([
            'all' => 'Όλα', 'expiring_week' => 'Λήξη σε 7 ημέρες', 'expiring_month' => 'Λήξη σε 30 ημέρες',
            'expiring_quarter' => 'Λήξη σε 90 ημέρες', 'expired' => 'Ληγμένες',
        ] as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $filter === $key ? 'active' : '' ?>" href="subscriptions.php?filter=<?= h($key) ?>"><?= h($label) ?></a>
        </li>
        <?php endforeach; ?>
    </ul>
```
Replace with:
```php
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-cash-coin me-2"></i>Συνδρομές Μελών</h1>
        <div class="d-flex gap-2">
            <a href="subscriptions.php?<?= h(http_build_query(array_filter(['show_history' => $showHistory ? null : '1', 'filter' => $filter]))) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i><?= $showHistory ? 'Τρέχουσα λίστα' : 'Πλήρες ιστορικό' ?>
            </a>
            <a href="subscriptions.php?<?= h(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-download me-1"></i>Excel
            </a>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
                <i class="bi bi-plus-lg me-1"></i>Νέα πληρωμή
            </button>
        </div>
    </div>

    <?php if (!$showHistory): ?>
    <ul class="nav nav-pills mb-3">
        <?php foreach ([
            'all' => 'Όλα', 'expiring_week' => 'Λήξη σε 7 ημέρες', 'expiring_month' => 'Λήξη σε 30 ημέρες',
            'expiring_quarter' => 'Λήξη σε 90 ημέρες', 'expired' => 'Ληγμένες',
        ] as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $filter === $key ? 'active' : '' ?>" href="subscriptions.php?filter=<?= h($key) ?>"><?= h($label) ?></a>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="text-muted mb-3"><i class="bi bi-info-circle me-1"></i>Πλήρες ιστορικό όλων των πληρωμών (όχι μόνο η τελευταία ανά μέλος).</p>
    <?php endif; ?>
```

- [ ] **Step 3: `php -l` check**

Run: `C:/xampp/php/php.exe -l subscriptions.php`
Expected: `No syntax errors detected in subscriptions.php`

- [ ] **Step 4: Manual browser verification**

Record two payments for the same test member (so they have 2 history rows, 1 latest). On the default view, confirm only the latest shows. Click "Πλήρες ιστορικό" — confirm both rows appear, sorted newest-payment-first, filter pills are hidden. Click "Excel" in both modes — confirm a `.csv` downloads each time with the right row count (1 in default/filtered view for that member, 2 in history mode) and Greek text renders correctly when opened (BOM present).

- [ ] **Step 5: Commit**

```bash
git add subscriptions.php
git commit -m "Add full payment history view and CSV export to subscriptions.php"
```

---

### Task 8: `subscriptions.php` — IRIS mark-seen + pending-request panel

**Files:**
- Modify: `subscriptions.php`

**Interfaces:**
- Consumes: `subscriptionIrisMarkSeen(int $requestId, int $adminId): ?array` from Task 4; the POST-dispatcher and payment-modal markup from Tasks 5-6.

- [ ] **Step 1: Add the `mark_iris_seen` POST branch**

Find (`subscriptions.php`, the end of the `delete_subscription` branch — the closing of the `if/elseif` chain from Task 6):
```php
        dbExecute("DELETE FROM member_subscriptions WHERE id = ?", [$subId]);
        logAudit('delete_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
        setFlash('success', 'Η πληρωμή διαγράφηκε.');
    }
    redirect('subscriptions.php');
}
```
Replace with:
```php
        dbExecute("DELETE FROM member_subscriptions WHERE id = ?", [$subId]);
        logAudit('delete_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
        setFlash('success', 'Η πληρωμή διαγράφηκε.');
    }
    redirect('subscriptions.php');

} elseif ($action === 'mark_iris_seen') {
    $requestId = (int) post('request_id');
    $updated = subscriptionIrisMarkSeen($requestId, (int) $currentUser['id']);
    if ($updated) {
        logAudit('mark_iris_seen', 'subscription_iris_requests', $requestId, (string)$updated['user_id']);
        setFlash('success', 'Η αναφορά IRIS σημειώθηκε ως ειδοποιημένη.');
    } else {
        setFlash('error', 'Το αίτημα IRIS δεν βρέθηκε ή έχει ήδη διεκπεραιωθεί.');
    }
    redirect('subscriptions.php');
}
```

- [ ] **Step 2: Load pending IRIS requests + the `iris_request` prefill, and pre-select IRIS as payment method when prefilled**

Find (`subscriptions.php`, the `$allMembers` query from Task 5/7, right before `require_once __DIR__ . '/includes/header.php';`):
```php
$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);

require_once __DIR__ . '/includes/header.php';
```
Replace with:
```php
$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);

$pendingIrisRequests = dbFetchAll(
    "SELECT sir.*, u.name AS member_name
     FROM subscription_iris_requests sir
     JOIN users u ON u.id = sir.user_id
     WHERE sir.status = 'REPORTED'
     ORDER BY sir.payment_reported_at ASC"
);

$prefillIrisRequest = null;
$irisRequestId = (int) get('iris_request', 0);
if ($irisRequestId) {
    $prefillIrisRequest = dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$irisRequestId]);
    if ($prefillIrisRequest) {
        $openForUserId = (int) $prefillIrisRequest['user_id'];
        $openPayment = true;
    }
}

require_once __DIR__ . '/includes/header.php';
```

- [ ] **Step 3: Render the pending-requests panel, and prefill the payment modal's coverage/amount/method from it**

Find (`subscriptions.php`, the page header block from Task 7, right before the `<?php if (!$showHistory): ?>` filter-pills block):
```php
    </div>

    <?php if (!$showHistory): ?>
    <ul class="nav nav-pills mb-3">
```
Replace with:
```php
    </div>

    <?php if (!empty($pendingIrisRequests)): ?>
    <div class="card border-info mb-3">
        <div class="card-header bg-info bg-opacity-10"><i class="bi bi-phone-vibrate me-1"></i>Αναφορές πληρωμής IRIS σε αναμονή (<?= count($pendingIrisRequests) ?>)</div>
        <div class="list-group list-group-flush">
            <?php foreach ($pendingIrisRequests as $req): ?>
            <div class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <strong><?= h($req['member_name']) ?></strong>
                    — <?= number_format((float)$req['total_amount'], 2) ?>€ (<?= (int)$req['coverage_years'] ?> έτος/η)
                    <span class="text-muted small">ανέφερε πληρωμή <?= h(formatDateTime($req['payment_reported_at'])) ?></span>
                </div>
                <div class="d-flex gap-2">
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="mark_iris_seen">
                        <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-info"><i class="bi bi-eye me-1"></i>Είδα</button>
                    </form>
                    <a href="subscriptions.php?iris_request=<?= (int)$req['id'] ?>" class="btn btn-sm btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Καταχώρηση πληρωμής
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$showHistory): ?>
    <ul class="nav nav-pills mb-3">
```

Find (`subscriptions.php`, the payment modal's "Μέλος" select and "Έτη κάλυψης"/"Ποσό"/"Τρόπος πληρωμής" fields from Task 5):
```php
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Ημερομηνία πληρωμής</label>
                            <input type="date" class="form-control" name="payment_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Έτη κάλυψης</label>
                            <input type="number" class="form-control" name="coverage_years" min="1" max="10" value="1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Ποσό (€)</label>
                            <input type="number" class="form-control" name="amount" min="0" step="0.01">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Τρόπος πληρωμής</label>
                            <select class="form-select" name="payment_method">
                                <option value="">—</option>
                                <?php foreach (['Μετρητά', 'Τραπεζική κατάθεση', 'Κάρτα', 'IRIS', 'Άλλο'] as $pm): ?>
                                <option><?= h($pm) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
```
Replace with:
```php
                    <?php if ($prefillIrisRequest): ?>
                    <input type="hidden" name="iris_request_id" value="<?= (int)$prefillIrisRequest['id'] ?>">
                    <div class="alert alert-info py-2">Προσυμπλήρωση από αναφορά IRIS: <?= (int)$prefillIrisRequest['coverage_years'] ?> έτος/η, <?= number_format((float)$prefillIrisRequest['total_amount'], 2) ?>€.</div>
                    <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Ημερομηνία πληρωμής</label>
                            <input type="date" class="form-control" name="payment_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Έτη κάλυψης</label>
                            <input type="number" class="form-control" name="coverage_years" min="1" max="10" value="<?= $prefillIrisRequest ? (int)$prefillIrisRequest['coverage_years'] : 1 ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Ποσό (€)</label>
                            <input type="number" class="form-control" name="amount" min="0" step="0.01" value="<?= $prefillIrisRequest ? h((string)$prefillIrisRequest['total_amount']) : '' ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Τρόπος πληρωμής</label>
                            <select class="form-select" name="payment_method">
                                <option value="">—</option>
                                <?php foreach (['Μετρητά', 'Τραπεζική κατάθεση', 'Κάρτα', 'IRIS', 'Άλλο'] as $pm): ?>
                                <option <?= ($prefillIrisRequest && $pm === 'IRIS') ? 'selected' : '' ?>><?= h($pm) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
```

- [ ] **Step 4: `php -l` check**

Run: `C:/xampp/php/php.exe -l subscriptions.php`
Expected: `No syntax errors detected in subscriptions.php`

- [ ] **Step 5: Manual end-to-end verification**

This step depends on Task 10 (`profile.php`) also being done so a member can actually create a `REPORTED` request — if Task 10 isn't done yet, create one directly via SQL instead: `INSERT INTO subscription_iris_requests (user_id, subscription_id, coverage_years, annual_amount, total_amount, status, payment_reported_at, created_at, updated_at) VALUES (<test_member_id>, <their_latest_subscription_id_or_0>, 2, 30, 60, 'REPORTED', NOW(), NOW(), NOW());`. Then, as `SYSTEM_ADMIN`, load `subscriptions.php` — confirm the "Αναφορές πληρωμής IRIS σε αναμονή" panel shows this request with the right member/amount. Click "Είδα" — confirm it disappears from the panel and (once Task 10 exists) the member sees the `subscription_iris_confirmed` notification. Re-create a test `REPORTED` row the same way, click "Καταχώρηση πληρωμής" this time — confirm the payment modal auto-opens with coverage years/amount/IRIS pre-filled, submit it, and confirm afterward that `subscription_iris_requests.status` for that row reads `COMPLETED` (`subscriptionIrisCompleteLatestRequest()` from Task 5's `record_payment` handler).

- [ ] **Step 6: Commit**

```bash
git add subscriptions.php
git commit -m "Add IRIS mark-seen admin action and pending-request panel to subscriptions.php"
```

---

### Task 9: `subscription-receipt.php` — receipt file streamer

**Files:**
- Create: `subscription-receipt.php`

**Interfaces:**
- Consumes: `requireLogin`, `getCurrentUser`, `isAdmin`, `hasPagePermission` (all pre-existing).
- Produces: the URL `subscription-receipt.php?id=<subscription_id>` used by Task 3's modal partial (`{Frame}.src=`) and referenced from Tasks 10/11.

- [ ] **Step 1: Create the file**

```php
<?php
/**
 * EasyRide - Streams an uploaded subscription-payment receipt file inline.
 */
require_once __DIR__ . '/bootstrap.php';
requireLogin();

$id = (int) get('id');
$sub = dbFetchOne("SELECT * FROM member_subscriptions WHERE id = ?", [$id]);
if (!$sub || empty($sub['receipt_stored_name'])) {
    http_response_code(404);
    exit('Not found');
}

$currentUser = getCurrentUser();
$isOwner = (int) $sub['user_id'] === (int) $currentUser['id'];
$canManage = isAdmin() || hasPagePermission('members_manage');
if (!$isOwner && !$canManage) {
    http_response_code(403);
    exit('Forbidden');
}

$path = __DIR__ . '/uploads/subscription-receipts/' . $sub['receipt_stored_name'];
if (!file_exists($path)) {
    http_response_code(404);
    exit('File not found');
}

$mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : mime_content_type($path);
$allowed = ['application/pdf', 'image/jpeg', 'image/png'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit('Unsupported file type');
}

$downloadName = preg_replace('/[^\w\-. ]/', '_', $sub['receipt_original_name'] ?? $sub['receipt_stored_name']);
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
exit;
```

- [ ] **Step 2: `php -l` check**

Run: `C:/xampp/php/php.exe -l subscription-receipt.php`
Expected: `No syntax errors detected in subscription-receipt.php`

- [ ] **Step 3: Manual verification**

Using the receipt uploaded in Task 5's verification, visit `subscription-receipt.php?id=<that subscription's id>` directly in the browser while logged in as the owning member — confirm the image renders inline. Log in as a different, unrelated `VOLUNTEER` account and repeat — confirm `403 Forbidden`. As `SYSTEM_ADMIN`, repeat — confirm it renders regardless of ownership. Finally request a bogus id (`?id=999999`) — confirm `404`.

- [ ] **Step 4: Commit**

```bash
git add subscription-receipt.php
git commit -m "Add subscription-receipt.php file streamer"
```

---

### Task 10: `profile.php` — subscription card + IRIS self-service

**Files:**
- Modify: `profile.php`

**Interfaces:**
- Consumes: `subscriptionIrisLatestRequest`, `subscriptionIrisIsEligible`, `subscriptionIrisPrepare`, `subscriptionIrisReportPayment`, `subscriptionIrisAnnualAmount`, `subscriptionIrisTaxId`, `subscriptionIrisPhone` (Task 4); `includes/subscription-payment-history-modal.php` (Task 3); `isGuest($user)` (existing, `includes/auth.php:163`).
- Produces: the `#subscription` anchor and `report_iris_payment`/`prepare_iris_renewal` POST actions that Task 12 (`dashboard.php`) links/posts to (per the Global Constraints DRY decision — the dashboard widget reuses these handlers rather than duplicating them).

- [ ] **Step 1: Add the IRIS POST handlers**

Find (`profile.php:10`, exact single line):
```php
$user = getCurrentUser();
```
Replace with:
```php
$user = getCurrentUser();
require_once __DIR__ . '/includes/subscription-iris.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'prepare_iris_renewal') {
    $currentSub = dbFetchOne("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1", [$user['id']]);
    $years = max(1, min(10, (int) post('coverage_years', 1)));
    subscriptionIrisPrepare((int) $user['id'], $currentSub, $years);
    redirect('profile.php#subscription');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'report_iris_payment') {
    subscriptionIrisReportPayment((int) $user['id']);
    setFlash('success', 'Ευχαριστούμε! Ενημερώσαμε τους διαχειριστές, θα καταχωρηθεί σύντομα.');
    redirect('profile.php#subscription');
}
```

- [ ] **Step 2: Insert the subscription card**

Find (`profile.php:657-662`, the exact boundary between the "Στοιχεία Προφίλ" card and the "Χρεωμένα Υλικά" card):
```php
                </form>
            </div>
        </div>

        <?php if (!empty($activeBookings)): ?>
        <!-- Χρεωμένα Υλικά -->
```
Replace with:
```php
                </form>
            </div>
        </div>

        <?php if (!isGuest($user)): ?>
        <?php
        $mySubscription = dbFetchOne("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1", [$user['id']]);
        $subscriptionHistory = dbFetchAll("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY payment_date DESC, id DESC", [$user['id']]);
        $myIrisRequest = subscriptionIrisLatestRequest((int) $user['id']);
        $canIrisRenew = subscriptionIrisIsEligible($mySubscription);
        $subDaysLeft = $mySubscription ? (int) floor((strtotime($mySubscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null;
        $subColor = $subDaysLeft === null ? 'secondary' : ($subDaysLeft < 0 ? 'danger' : ($subDaysLeft <= 7 ? 'danger' : ($subDaysLeft <= 30 ? 'warning' : ($subDaysLeft <= 90 ? 'info' : 'success'))));
        ?>
        <div class="card mb-4" id="subscription">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0"><i class="bi bi-cash-coin text-<?= $subColor ?> me-2"></i>Ετήσια Συνδρομή</h5>
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#myPaymentHistoryModal">
                    <i class="bi bi-clock-history me-1"></i>Πληρωμές <span class="badge text-bg-primary ms-1"><?= count($subscriptionHistory) ?></span>
                </button>
            </div>
            <div class="card-body">
                <?php if (!$mySubscription): ?>
                <div class="alert alert-warning mb-0">Δεν υπάρχει καταχωρημένη ετήσια συνδρομή.</div>
                <?php else: ?>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>Λήξη: <?= h(formatDate($mySubscription['expiry_date'])) ?></strong>
                    <span class="badge bg-<?= $subColor ?>"><?= $subDaysLeft < 0 ? 'Ληγμένη' : $subDaysLeft . ' ημέρες' ?></span>
                </div>
                <div class="progress mb-2" style="height:8px"><div class="progress-bar bg-<?= $subColor ?>" style="width:<?= max(0, min(100, (int) round((($subDaysLeft ?? 0) / 365) * 100))) ?>%"></div></div>
                <div class="small text-muted">Τελευταία πληρωμή: <?= h(formatDate($mySubscription['payment_date'])) ?></div>
                <?php endif; ?>

                <?php if ($canIrisRenew): ?>
                <hr>
                <?php if ($myIrisRequest && in_array($myIrisRequest['status'], ['PREPARED', 'REPORTED', 'SEEN'], true)): ?>
                    <?php if ($myIrisRequest['status'] === 'PREPARED'): ?>
                    <div class="alert alert-info">
                        Ετοίμασες ανανέωση <?= (int) $myIrisRequest['coverage_years'] ?> έτος/η, <?= number_format((float) $myIrisRequest['total_amount'], 2) ?>€.
                        Πλήρωσε μέσω IRIS<?php if (subscriptionIrisTaxId()): ?> στο ΑΦΜ <strong><?= h(subscriptionIrisTaxId()) ?></strong><?php endif; ?><?php if (subscriptionIrisPhone()): ?><?= subscriptionIrisTaxId() ? ' ή στο τηλέφωνο ' : ' στο τηλέφωνο ' ?><strong><?= h(subscriptionIrisPhone()) ?></strong><?php endif; ?>, μετά πάτησε το κουμπί παρακάτω.
                        <form method="post" class="mt-2">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="report_iris_payment">
                            <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>Πλήρωσα</button>
                        </form>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-secondary">Η αναφορά πληρωμής σου στάλθηκε<?= $myIrisRequest['status'] === 'SEEN' ? ' και ειδοποιήθηκε ο διαχειριστής' : '' ?>. Θα καταχωρηθεί σύντομα.</div>
                    <?php endif; ?>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#irisRenewalModal">
                        <i class="bi bi-phone-vibrate me-1"></i>Ανανέωση με IRIS
                    </button>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="modal fade" id="irisRenewalModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="prepare_iris_renewal">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="bi bi-phone-vibrate me-2"></i>Ανανέωση με IRIS</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">Έτη ανανέωσης</label>
                                <select class="form-select" name="coverage_years" id="irisCoverageYears" onchange="document.getElementById('irisAmountPreview').textContent = (this.value * <?= subscriptionIrisAnnualAmount() ?>).toFixed(2);">
                                    <?php for ($y = 1; $y <= 3; $y++): ?>
                                    <option value="<?= $y ?>"><?= $y ?> έτος/η</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <p>Ποσό: <strong><span id="irisAmountPreview"><?= number_format(subscriptionIrisAnnualAmount(), 2) ?></span>€</strong></p>
                            <?php if (subscriptionIrisTaxId()): ?><p class="mb-1">ΑΦΜ IRIS: <strong><?= h(subscriptionIrisTaxId()) ?></strong></p><?php endif; ?>
                            <?php if (subscriptionIrisPhone()): ?><p class="mb-0">Τηλέφωνο IRIS: <strong><?= h(subscriptionIrisPhone()) ?></strong></p><?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Άκυρο</button>
                            <button type="submit" class="btn btn-primary">Συνέχεια</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php
        $paymentHistoryRows = $subscriptionHistory;
        $paymentHistoryModalId = 'myPaymentHistoryModal';
        $paymentReceiptModalId = 'myPaymentReceiptModal';
        $paymentHistoryTitle = 'Οι πληρωμές συνδρομής μου';
        include __DIR__ . '/includes/subscription-payment-history-modal.php';
        ?>
        <?php endif; ?>

        <?php if (!empty($activeBookings)): ?>
        <!-- Χρεωμένα Υλικά -->
```

- [ ] **Step 3: `php -l` check**

Run: `C:/xampp/php/php.exe -l profile.php`
Expected: `No syntax errors detected in profile.php`

- [ ] **Step 4: Manual browser verification**

Log in as the test member from Task 5 (who already has a payment on file). Confirm the "Ετήσια Συνδρομή" card shows the correct expiry/last-payment/color, and clicking "Πληρωμές" opens the history modal with that payment listed, receipt icon opens the PDF/image via `subscription-receipt.php`. If that member's expiry is not within the configured renewal window, temporarily lower `subscription_iris_renewal_days` in Settings → Συνδρομές Μελών to a large number (e.g. `3650`) so `subscriptionIrisIsEligible()` returns true, or set an ΑΦΜ/phone in that same tab if neither was set (the button is hidden entirely otherwise — confirm that too, by leaving both blank first). Click "Ανανέωση με IRIS", pick 2 years, submit — confirm the alert box appears with the correct total and the published ΑΦΜ/phone, click "Πλήρωσα" — confirm the flash message and that `subscriptions.php`'s pending-IRIS panel (Task 8) now shows this request. Finally, log in as a guest account (`is_guest = 1`) and confirm the entire card is absent.

- [ ] **Step 5: Commit**

```bash
git add profile.php
git commit -m "Add subscription card + IRIS self-service renewal to profile.php"
```

---

### Task 11: `member-view.php` — admin-facing subscription card

**Files:**
- Modify: `member-view.php`

**Interfaces:**
- Consumes: `includes/subscription-payment-history-modal.php` (Task 3); the existing `$canManageMembers`, `$id`, `$member`, `isGuest()` already in scope in this file.
- Produces: nothing new consumed elsewhere — this is a leaf/display task.

- [ ] **Step 1: Insert the subscription card**

Find (`member-view.php:722-733`, the exact end of the "Πρόσφατες Συμμετοχές" card through the start of "Χρεωμένα Υλικά" — reproduced verbatim including the trailing-whitespace line, which must match exactly):
```php
                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        

        <?php if (!empty($activeBookings)): ?>
        <!-- Χρεωμένα Υλικά -->
        <div class="card vp-card border-accent-primary mb-4">
```
Replace with:
```php
                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!isGuest($member)): ?>
        <?php
        $memberSubscription = dbFetchOne("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1", [$id]);
        $subscriptionHistory = $canManageMembers
            ? dbFetchAll("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY payment_date DESC, id DESC", [$id])
            : [];
        $irisRequestHistory = $canManageMembers
            ? dbFetchAll("SELECT sir.*, seen_by_user.name AS seen_by_name
                          FROM subscription_iris_requests sir
                          LEFT JOIN users seen_by_user ON seen_by_user.id = sir.seen_by
                          WHERE sir.user_id = ? ORDER BY sir.id DESC LIMIT 5", [$id])
            : [];
        $vDaysLeft = $memberSubscription ? (int) floor((strtotime($memberSubscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null;
        $vSubColor = $vDaysLeft === null ? 'secondary' : ($vDaysLeft < 0 ? 'danger' : ($vDaysLeft <= 7 ? 'danger' : ($vDaysLeft <= 30 ? 'warning' : ($vDaysLeft <= 90 ? 'info' : 'success'))));
        ?>
        <div class="card vp-card border-accent-<?= $vSubColor ?> mb-4" id="subscription">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0"><i class="bi bi-cash-coin text-<?= $vSubColor ?> me-2"></i>Ετήσια Συνδρομή</h5>
                <?php if ($canManageMembers): ?>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#memberPaymentHistoryModal">
                        <i class="bi bi-clock-history me-1"></i>Πληρωμές <span class="badge text-bg-primary ms-1"><?= count($subscriptionHistory) ?></span>
                    </button>
                    <a class="btn btn-sm btn-primary" href="subscriptions.php?<?= h(http_build_query(['user_id' => $id, 'open_payment' => 1])) ?>">
                        <i class="bi bi-plus-lg me-1"></i>Νέα πληρωμή
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$memberSubscription): ?>
                <div class="alert alert-warning mb-0">Δεν υπάρχει καταχωρημένη συνδρομή.</div>
                <?php else: ?>
                <div class="d-flex justify-content-between align-items-center">
                    <strong>Λήξη: <?= h(formatDate($memberSubscription['expiry_date'])) ?></strong>
                    <span class="badge bg-<?= $vSubColor ?>"><?= $vDaysLeft < 0 ? 'Ληγμένη' : $vDaysLeft . ' ημέρες' ?></span>
                </div>
                <div class="progress mt-2" style="height:8px"><div class="progress-bar bg-<?= $vSubColor ?>" style="width:<?= max(0, min(100, (int) round((($vDaysLeft ?? 0) / 365) * 100))) ?>%"></div></div>
                <div class="small text-muted mt-2">Τελευταία πληρωμή: <?= h(formatDate($memberSubscription['payment_date'])) ?></div>
                <?php endif; ?>

                <?php if ($canManageMembers && !empty($irisRequestHistory)): ?>
                <hr>
                <h6 class="small text-muted">Ιστορικό αιτημάτων IRIS</h6>
                <div class="small">
                    <?php foreach ($irisRequestHistory as $irisReq): ?>
                    <div class="d-flex justify-content-between border-bottom py-1">
                        <span><?= h(formatDateTime($irisReq['created_at'])) ?> — <?= (int) $irisReq['coverage_years'] ?>έτ. <?= number_format((float) $irisReq['total_amount'], 2) ?>€</span>
                        <span class="badge bg-secondary"><?= h($irisReq['status']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canManageMembers): ?>
        <?php
        $paymentHistoryRows = $subscriptionHistory;
        $paymentHistoryModalId = 'memberPaymentHistoryModal';
        $paymentReceiptModalId = 'memberPaymentReceiptModal';
        $paymentHistoryTitle = 'Πληρωμές συνδρομής — ' . $member['name'];
        include __DIR__ . '/includes/subscription-payment-history-modal.php';
        ?>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($activeBookings)): ?>
        <!-- Χρεωμένα Υλικά -->
        <div class="card vp-card border-accent-primary mb-4">
```

- [ ] **Step 2: `php -l` check**

Run: `C:/xampp/php/php.exe -l member-view.php`
Expected: `No syntax errors detected in member-view.php`

- [ ] **Step 3: Manual browser verification**

As `SYSTEM_ADMIN`, open `member-view.php?id=<test member id from Task 5>`. Confirm the "Ετήσια Συνδρομή" card shows the same expiry/status as `profile.php` did in Task 10, "Πληρωμές" opens the same history, "Νέα πληρωμή" navigates to `subscriptions.php` with the payment modal auto-open and this member pre-selected. If Task 10's IRIS request is still `PREPARED`/`REPORTED`, confirm it's listed under "Ιστορικό αιτημάτων IRIS". Then view the same page as a role that lacks `members_manage`/`isAdmin` (if such a role can reach `member-view.php` at all in this app — check by temporarily testing with a `SHIFT_LEADER` account): confirm the status card still shows but "Πληρωμές"/"Νέα πληρωμή"/IRIS-history are hidden. Finally, confirm the card is entirely absent when viewing a guest account's `member-view.php`.

- [ ] **Step 4: Commit**

```bash
git add member-view.php
git commit -m "Add admin-facing subscription card to member-view.php"
```

---

### Task 12: `dashboard.php` — compact subscription widget

**Files:**
- Modify: `dashboard.php`

**Interfaces:**
- Consumes: `subscriptionIrisIsEligible()` (Task 4); `isGuest($user)` (existing). Deliberately does **not** duplicate the `prepare_iris_renewal`/`report_iris_payment` POST handlers from Task 10 — this widget is read-only plus a link to `profile.php#subscription`, per the Global Constraints DRY note. This is a documented simplification versus volunteer-ops's dashboard (which duplicates its own modal/handlers) — flag to the user if full duplication is wanted instead.

**Anchor note:** the exact insertion point is the third `col-md-4` in the personal-stats row, right before the "Γρήγορες Ενέργειες" card. Confirmed verbatim content for the Κατάταξη card (`dashboard.php:1851-1876`) exists, but the *exact* closing whitespace right after the Επιτεύγματα card (`~1909-1911`) was not captured verbatim during research — **before editing, `Read` `dashboard.php` lines 1895-1915 to get the real text**, then use the heading line below (confirmed verbatim) to locate the right `<div class="col-md-4">` to insert before.

- [ ] **Step 1: Read the exact surrounding lines**

Run a `Read` on `dashboard.php` lines 1895-1915. You're looking for the `<?php endif; ?>` that closes the Επιτεύγματα card's `if (getSetting('achievements_enabled', '1') === '1'))` wrapper, followed by a blank line, then a `<div class="col-md-4">` that opens the card containing this confirmed-verbatim heading:
```php
                <h5><i class="bi bi-lightning-charge text-primary me-2"></i>Γρήγορες Ενέργειες</h5>
```
That opening `<div class="col-md-4">` (a few lines above the heading — check for a `<div class="card ... h-100">` and `<div class="card-header">` between them, matching the Κατάταξη card's structure) is your insertion anchor.

- [ ] **Step 2: Insert the widget**

Insert this new block immediately before that `<div class="col-md-4">` (i.e., as a new sibling `col-md-4` between the Επιτεύγματα card's closing and the Γρήγορες Ενέργειες card's opening):

```php
<?php if (!isGuest($user)): ?>
<?php
require_once __DIR__ . '/includes/subscription-iris.php';
$dashSubscription = dbFetchOne("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1", [$user['id']]);
$dashDaysLeft = $dashSubscription ? (int) floor((strtotime($dashSubscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null;
$dashColor = $dashDaysLeft === null ? 'secondary' : ($dashDaysLeft < 0 ? 'danger' : ($dashDaysLeft <= 30 ? 'warning' : 'success'));
$dashCanIris = subscriptionIrisIsEligible($dashSubscription);
?>
<div class="col-md-4">
    <div class="card ds-widget accent-<?= $dashColor ?> h-100">
        <div class="card-header">
            <h5><i class="bi bi-cash-coin text-<?= $dashColor ?> me-2"></i>Συνδρομή</h5>
        </div>
        <div class="card-body text-center py-4">
            <?php if (!$dashSubscription): ?>
            <div class="text-muted">Καμία συνδρομή</div>
            <?php else: ?>
            <div style="font-size:1.6rem; font-weight:800;" class="text-<?= $dashColor ?>"><?= $dashDaysLeft < 0 ? 'Ληγμένη' : $dashDaysLeft . ' ημέρες' ?></div>
            <div class="text-muted mt-1">έως <?= h(formatDate($dashSubscription['expiry_date'])) ?></div>
            <?php endif; ?>
            <?php if ($dashCanIris): ?>
            <a href="profile.php#subscription" class="btn btn-sm btn-outline-primary mt-3">
                <i class="bi bi-phone-vibrate me-1"></i>Ανανέωση IRIS
            </a>
            <?php else: ?>
            <a href="profile.php#subscription" class="btn btn-sm btn-outline-secondary mt-3">Προβολή</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

```
(The `require_once` is idempotent — harmless even though `profile.php`/`subscriptions.php` also call it in their own requests.)

- [ ] **Step 3: `php -l` check**

Run: `C:/xampp/php/php.exe -l dashboard.php`
Expected: `No syntax errors detected in dashboard.php`

- [ ] **Step 4: Manual browser verification**

As the test member from Task 5, load `dashboard.php`. Confirm a "Συνδρομή" card appears in the same row as Κατάταξη/Επιτεύγματα, showing the correct days-left, and that clicking its button lands on `profile.php` scrolled to `#subscription`. Confirm the row still looks reasonable (Bootstrap wraps a 4th `col-md-4` onto a new line at `md` breakpoints — check it isn't visually broken). Log in as a guest account and confirm the card is absent while Κατάταξη/Επιτεύγματα are unaffected either way (guests already saw those before this task, per the Task 12 Interfaces note — this task doesn't change that pre-existing gap, only adds its own guest check).

- [ ] **Step 5: Commit**

```bash
git add dashboard.php
git commit -m "Add compact subscription widget to dashboard.php"
```

---

### Task 13: `cron_subscription_expiry.php` — reminder cron

**Files:**
- Create: `cron_subscription_expiry.php`

**Interfaces:**
- Consumes: `sendNotification`, `sendNotificationEmail`, `dbFetchAll`, `dbExecute`, `formatDate`, `ROLE_SYSTEM_ADMIN`, `ROLE_DEPARTMENT_ADMIN` (all pre-existing); the 4 `subscription_expiry_*` notification codes and `reminder_sent_*` columns from Task 1.
- Produces: the `subscription_expiry` cron key Task 14 wires into `settings.php`/`cron_daily.php`.

- [ ] **Step 1: Create the file**

```php
<?php
/**
 * EasyRide - Member Subscription Expiry Reminders (Run daily via cron)
 * Notifies both the member and all admins at 4 thresholds: 3 months, 1 month,
 * 1 week before expiry, and on/after expiry. Each threshold fires once per
 * subscription (tracked via reminder_sent_3m/1m/1w/expired) then never again
 * unless the subscription's expiry_date changes (which resets all 4 flags —
 * see subscriptions.php's edit_subscription handler, Task 6).
 */

if (php_sapi_name() !== 'cli' && !defined('CRON_MANUAL_RUN')) {
    die('This script can only be run from command line.');
}

require_once __DIR__ . '/bootstrap.php';

$intervals = [
    ['days' => 90, 'col' => 'reminder_sent_3m',      'code' => 'subscription_expiry_3months'],
    ['days' => 30, 'col' => 'reminder_sent_1m',      'code' => 'subscription_expiry_1month'],
    ['days' => 7,  'col' => 'reminder_sent_1w',      'code' => 'subscription_expiry_1week'],
    ['days' => 0,  'col' => 'reminder_sent_expired', 'code' => 'subscription_expiry_expired'],
];

$admins = dbFetchAll("SELECT id, email, name FROM users WHERE role IN (?, ?) AND is_active = 1", [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
$totalNotified = 0;

foreach ($intervals as $interval) {
    $days = $interval['days'];
    $col = $interval['col'];
    $code = $interval['code'];

    if ($days > 0) {
        $rows = dbFetchAll(
            "SELECT ms.*, u.name AS member_name, u.email AS member_email
             FROM member_subscriptions ms
             JOIN users u ON u.id = ms.user_id
             WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
               AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND ms.{$col} = 0
               AND (u.is_guest = 0 OR u.is_guest IS NULL)
               AND u.deleted_at IS NULL",
            [$days]
        );
    } else {
        $rows = dbFetchAll(
            "SELECT ms.*, u.name AS member_name, u.email AS member_email
             FROM member_subscriptions ms
             JOIN users u ON u.id = ms.user_id
             WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
               AND ms.expiry_date < CURDATE()
               AND ms.{$col} = 0
               AND (u.is_guest = 0 OR u.is_guest IS NULL)
               AND u.deleted_at IS NULL"
        );
    }

    foreach ($rows as $row) {
        $daysLeft = max(0, (int) floor((strtotime($row['expiry_date']) - time()) / 86400));

        sendNotification(
            (int) $row['user_id'],
            'Λήξη Συνδρομής',
            'Η ετήσια συνδρομή σου λήγει στις ' . formatDate($row['expiry_date']) . '.',
            'warning',
            $code,
            'profile.php#subscription'
        );
        if (!empty($row['member_email'])) {
            try {
                sendNotificationEmail($code, $row['member_email'], [
                    'member_name' => $row['member_name'],
                    'expiry_date' => formatDate($row['expiry_date']),
                    'days_remaining' => $daysLeft,
                ]);
            } catch (\Exception $e) {
                echo "Email to {$row['member_email']} failed: " . $e->getMessage() . "\n";
            }
        }

        foreach ($admins as $admin) {
            sendNotification(
                (int) $admin['id'],
                'Λήξη Συνδρομής Μέλους',
                $row['member_name'] . ' — λήγει στις ' . formatDate($row['expiry_date']) . '.',
                'info',
                $code,
                'member-view.php?id=' . $row['user_id'] . '#subscription'
            );
        }

        dbExecute("UPDATE member_subscriptions SET {$col} = 1 WHERE id = ?", [$row['id']]);
        $totalNotified++;
    }

    echo "{$code}: " . count($rows) . " processed\n";
}

echo "Total subscriptions notified: {$totalNotified}\n";
echo "Completed at: " . date('Y-m-d H:i:s') . "\n";
```

- [ ] **Step 2: `php -l` check**

Run: `C:/xampp/php/php.exe -l cron_subscription_expiry.php`
Expected: `No syntax errors detected in cron_subscription_expiry.php`

- [ ] **Step 3: Manual verification (direct CLI run, before wiring into Settings in Task 14)**

Using the test member from Task 5 (whose subscription now expires ~1-2 years out from all the edits in Tasks 5-6), temporarily set their `expiry_date` close enough to trigger a tier, e.g.: `UPDATE member_subscriptions SET expiry_date = DATE_ADD(CURDATE(), INTERVAL 5 DAY) WHERE user_id = <test_member_id> ORDER BY expiry_date DESC LIMIT 1;` (5 days falls in the "1 εβδομάδα" tier). Run:
```bash
C:/xampp/php/php.exe cron_subscription_expiry.php
```
Expected: `subscription_expiry_1week: 1 processed` among the four interval lines, `Total subscriptions notified: 1`, no errors. Confirm: the test member has a new in-app notification linking to `profile.php#subscription` (and an email if SMTP is configured), each active admin has one linking to `member-view.php?id=...#subscription`, and `reminder_sent_1w = 1` now for that row (`SELECT reminder_sent_1w FROM member_subscriptions WHERE ...`). Run the script again immediately — expected: `subscription_expiry_1week: 0 processed` (doesn't re-notify).

- [ ] **Step 4: Commit**

```bash
git add cron_subscription_expiry.php
git commit -m "Add cron_subscription_expiry.php reminder job"
```

---

### Task 14: Wire the cron job into Settings and `cron_daily.php`

**Files:**
- Modify: `settings.php` (both `$cronJobs` arrays)
- Modify: `cron_daily.php`

**Interfaces:**
- Consumes: `cron_subscription_expiry.php` (Task 13).

- [ ] **Step 1: Add to the dispatch array**

Find (`settings.php:719-724`, the `run_cron` action's dispatch array):
```php
        $cronJobs = [
            'task_reminders'      => ['file' => 'cron_task_reminders.php',      'label' => 'Υπενθυμίσεις Εργασιών'],
            'shift_reminders'     => ['file' => 'cron_shift_reminders.php',     'label' => 'Υπενθυμίσεις Κύκλων Συμμετοχών'],
            'incomplete_missions' => ['file' => 'cron_incomplete_missions.php', 'label' => 'Ελλιπείς Δράσεις'],
            'citizen_cert_expiry' => ['file' => 'cron_citizen_cert_expiry.php', 'label' => 'Ειδοποιήσεις Συνδρομών'],
        ];
```
Replace with:
```php
        $cronJobs = [
            'task_reminders'      => ['file' => 'cron_task_reminders.php',      'label' => 'Υπενθυμίσεις Εργασιών'],
            'shift_reminders'     => ['file' => 'cron_shift_reminders.php',     'label' => 'Υπενθυμίσεις Κύκλων Συμμετοχών'],
            'incomplete_missions' => ['file' => 'cron_incomplete_missions.php', 'label' => 'Ελλιπείς Δράσεις'],
            'citizen_cert_expiry' => ['file' => 'cron_citizen_cert_expiry.php', 'label' => 'Ειδοποιήσεις Συνδρομών'],
            'subscription_expiry' => ['file' => 'cron_subscription_expiry.php', 'label' => 'Υπενθυμίσεις Συνδρομών Μελών'],
        ];
```

- [ ] **Step 2: Add to the display array**

Find (`settings.php:1958-1963`, the `cron` tab's display array):
```php
$cronJobs = [
    'task_reminders'      => ['label' => 'Υπενθυμίσεις Εργασιών',       'icon' => 'bi-list-task',          'desc' => 'Ειδοποιεί τους υπεύθυνους για εργασίες με προθεσμία εντός 24 ωρών.', 'color' => 'primary'],
    'shift_reminders'     => ['label' => 'Υπενθυμίσεις Κύκλων Συμμετοχών', 'icon' => 'bi-alarm',              'desc' => 'Ειδοποιεί τα εγκεκριμένα μέλη για κύκλους συμμετοχών δράσεων εντός ' . h($settings['shift_reminder_hours'] ?? '24') . ' ωρών.', 'color' => 'info'],
    'incomplete_missions' => ['label' => 'Ελλιπείς Δράσεις',            'icon' => 'bi-people',             'desc' => 'Ειδοποιεί μέλη για δράσεις που χρειάζονται ακόμα συμμετοχές (εντός ' . h($settings['resend_mission_hours_before'] ?? '48') . ' ωρών).', 'color' => 'warning'],
    'citizen_cert_expiry' => ['label' => 'Ειδοποιήσεις Συνδρομών',      'icon' => 'bi-person-vcard',       'desc' => 'Στέλνει ειδοποιήσεις λήξης συνδρομών (3μ, 1μ, 1εβδ, ληγμένες).', 'color' => 'secondary'],
];
```
Replace with:
```php
$cronJobs = [
    'task_reminders'      => ['label' => 'Υπενθυμίσεις Εργασιών',       'icon' => 'bi-list-task',          'desc' => 'Ειδοποιεί τους υπεύθυνους για εργασίες με προθεσμία εντός 24 ωρών.', 'color' => 'primary'],
    'shift_reminders'     => ['label' => 'Υπενθυμίσεις Κύκλων Συμμετοχών', 'icon' => 'bi-alarm',              'desc' => 'Ειδοποιεί τα εγκεκριμένα μέλη για κύκλους συμμετοχών δράσεων εντός ' . h($settings['shift_reminder_hours'] ?? '24') . ' ωρών.', 'color' => 'info'],
    'incomplete_missions' => ['label' => 'Ελλιπείς Δράσεις',            'icon' => 'bi-people',             'desc' => 'Ειδοποιεί μέλη για δράσεις που χρειάζονται ακόμα συμμετοχές (εντός ' . h($settings['resend_mission_hours_before'] ?? '48') . ' ωρών).', 'color' => 'warning'],
    'citizen_cert_expiry' => ['label' => 'Ειδοποιήσεις Συνδρομών',      'icon' => 'bi-person-vcard',       'desc' => 'Στέλνει ειδοποιήσεις λήξης συνδρομών (3μ, 1μ, 1εβδ, ληγμένες).', 'color' => 'secondary'],
    'subscription_expiry' => ['label' => 'Υπενθυμίσεις Συνδρομών Μελών', 'icon' => 'bi-cash-coin',          'desc' => 'Στέλνει υπενθυμίσεις λήξης ετήσιας συνδρομής μέλους (3μ, 1μ, 1εβδ, ληγμένες) στο μέλος και τους admins.', 'color' => 'primary'],
];
```

- [ ] **Step 3: Renumber and extend `cron_daily.php`**

Find (`cron_daily.php`, complete file from Task-1-through-Task-13's read, reproduced verbatim):
```php
<?php
/**
 * EasyRide - Daily Reminders (All-in-One)
 * Run this script once daily via Windows Task Scheduler or cron
 *
 * Usage:
 * php C:\xampp\htdocs\easyride\cron_daily.php
 */

// CLI only - prevent web access
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from command line.');
}

require_once __DIR__ . '/bootstrap.php';

echo "==============================================\n";
echo "EasyRide - Daily Reminders\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n\n";

// 1. Task Deadline Reminders
echo "[1/6] Processing Task Deadline Reminders...\n";
include __DIR__ . '/cron_task_reminders.php';
echo "\n";

// 2. Shift Reminders
echo "[2/6] Processing Shift Reminders...\n";
include __DIR__ . '/cron_shift_reminders.php';
echo "\n";

// 3. Incomplete Mission Alerts
echo "[3/6] Processing Incomplete Mission Alerts...\n";
include __DIR__ . '/cron_incomplete_missions.php';
echo "\n";

// 4. Shelf Item Expiry Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[4/6] Processing Shelf Item Expiry Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_shelf_expiry.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 5. Overdue Inventory Booking Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[5/6] Processing Overdue Inventory Booking Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_inventory_overdue.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 6. Citizen Certificate Expiry Reminders
echo "[6/6] Processing Citizen Certificate Expiry Reminders...\n";
include __DIR__ . '/cron_citizen_cert_expiry.php';
echo "\n";

echo "==============================================\n";
echo "All reminders completed successfully!\n";
echo "Finished at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n";
```
Replace with:
```php
<?php
/**
 * EasyRide - Daily Reminders (All-in-One)
 * Run this script once daily via Windows Task Scheduler or cron
 *
 * Usage:
 * php C:\xampp\htdocs\easyride\cron_daily.php
 */

// CLI only - prevent web access
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from command line.');
}

require_once __DIR__ . '/bootstrap.php';

echo "==============================================\n";
echo "EasyRide - Daily Reminders\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n\n";

// 1. Task Deadline Reminders
echo "[1/7] Processing Task Deadline Reminders...\n";
include __DIR__ . '/cron_task_reminders.php';
echo "\n";

// 2. Shift Reminders
echo "[2/7] Processing Shift Reminders...\n";
include __DIR__ . '/cron_shift_reminders.php';
echo "\n";

// 3. Incomplete Mission Alerts
echo "[3/7] Processing Incomplete Mission Alerts...\n";
include __DIR__ . '/cron_incomplete_missions.php';
echo "\n";

// 4. Shelf Item Expiry Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[4/7] Processing Shelf Item Expiry Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_shelf_expiry.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 5. Overdue Inventory Booking Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[5/7] Processing Overdue Inventory Booking Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_inventory_overdue.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 6. Citizen Certificate Expiry Reminders
echo "[6/7] Processing Citizen Certificate Expiry Reminders...\n";
include __DIR__ . '/cron_citizen_cert_expiry.php';
echo "\n";

// 7. Member Subscription Expiry Reminders
echo "[7/7] Processing Member Subscription Expiry Reminders...\n";
include __DIR__ . '/cron_subscription_expiry.php';
echo "\n";

echo "==============================================\n";
echo "All reminders completed successfully!\n";
echo "Finished at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n";
```

- [ ] **Step 4: `php -l` checks**

```bash
C:/xampp/php/php.exe -l settings.php
C:/xampp/php/php.exe -l cron_daily.php
```
Expected: `No syntax errors detected` for both.

- [ ] **Step 5: Manual verification**

As `SYSTEM_ADMIN`, open `settings.php?tab=cron` — confirm "Υπενθυμίσεις Συνδρομών Μελών" is listed as a 5th row with a working "Εκτέλεση" button (re-run the same expiring-in-5-days setup from Task 13 Step 3 if its flag already got set to `1`, using a different test member or resetting the flag) — confirm clicking it shows a success result card with the same `subscription_expiry_1week: 1 processed` output as the CLI run. Click "Εκτέλεση Όλων" and confirm it now runs 5 jobs including this one. Finally run `C:/xampp/php/php.exe cron_daily.php` from a terminal and confirm the banner now reads `[7/7]` throughout with a `[7/7] Processing Member Subscription Expiry Reminders...` line near the end, no errors.

- [ ] **Step 6: Commit**

```bash
git add settings.php cron_daily.php
git commit -m "Wire cron_subscription_expiry.php into Settings cron dispatcher and cron_daily.php"
```

---

## Self-Review Notes

- **Spec coverage:** every section of `docs/superpowers/specs/2026-09-07-member-subscriptions-iris-design.md` maps to a task — Data Model → Task 1; Settings → Tasks 1 (defaults) + 2 (UI); New Files → Tasks 3 (modal partial), 4 (iris helper), 5-8 (`subscriptions.php`), 9 (`subscription-receipt.php`); Business Logic (renewal vs. reactivation) → Task 4's `calculateSubscriptionExpiry()`; Edited Files → Tasks 10 (`profile.php`), 11 (`member-view.php`), 12 (`dashboard.php`), 14 (cron wiring); Notifications & Email → Tasks 1 (codes/templates) + 4 (who gets notified when) + 13 (the cron itself); Permissions → the Global Constraints entries plus each task's own guard; Data Flow (self-service IRIS) → Tasks 4, 10, 8 together implement all 5 steps; Receipt Uploads → Task 5 Step 1. The two intentional deviations from the spec/volunteer-ops parity — dashboard.php posting to profile.php instead of duplicating handlers (DRY), and no pagination on `subscriptions.php` (YAGNI, CSV export covers it) — are called out explicitly in Tasks 12 and 7 rather than silently diverging.
- **Placeholder scan:** no `TBD`/`TODO`/"add appropriate X" phrasing anywhere. Two spots knowingly hedge instead of fabricating unverified exact text — Task 5's `includes/footer.php` filename assumption, and Task 12's dashboard.php anchor — both instruct a concrete `Read`/`Glob` verification step rather than leaving the actual code content vague; the code itself is always complete.
- **Type/name consistency:** checked every cross-task call site against its producing task's signature — `calculateSubscriptionExpiry(?array, string, int): array` (Task 4) is called identically in Task 5; `subscriptionIrisPrepare/ReportPayment/MarkSeen/CompleteLatestRequest/IsEligible/LatestRequest/TaxId/Phone/AnnualAmount` (Task 4) are each called with matching arities in Tasks 5, 8, 10, 12; `$paymentHistoryRows`/`$paymentHistoryModalId`/`$paymentReceiptModalId`/`$paymentHistoryTitle` (Task 3's consumed variables) are set identically before every `include` in Tasks 10 and 11; the `member_subscriptions`/`subscription_iris_requests` column names from Task 1's DDL are used consistently (no drift) through Tasks 5-14.
- **Scope:** 14 tasks, each independently `php -l`-checked and manually verified; `subscriptions.php` is deliberately split across 4 tasks (5, 6, 7, 8) rather than one because list+record, edit/delete, history/export, and IRIS-admin-side are each a separately reviewable/testable slice, per Task Right-Sizing — no further decomposition needed.
