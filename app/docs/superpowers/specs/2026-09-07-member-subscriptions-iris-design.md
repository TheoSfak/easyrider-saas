# Member Subscriptions + IRIS Payments — Design

## Purpose

Port the annual membership-dues ("συνδρομή") tracking system — payment history, receipts, expiry reminders, and self-service IRIS bank-transfer renewal — from the sibling project `volunteer-ops` (`C:\Users\user\Desktop\volunteer-ops`, a more mature volunteer-management platform for a different org) into EasyRide. volunteer-ops already has this fully built and running; this is a faithful port adapted to EasyRide's existing conventions (table/file naming, role-based permissions instead of volunteer-ops's permission-slug system, its own notification/email plumbing), not a redesign.

**volunteer-ops is reference only.** Nothing in that repository is read again after this design is written, let alone modified — confirmed with the user.

**Explicitly out of scope:**
- Any change to volunteer-ops.
- Department/branch-scoped subscriptions or IRIS identifiers. Both `member_subscriptions` and the IRIS settings are **org-wide** (a single ΑΦΜ/phone for the whole org), matching volunteer-ops's own behavior and the fact that EasyRide's branch-management UI (`branches.php`/`departments.php`) is already fully retired (redirects to dashboard with "Τα παραρτήματα έχουν αφαιρεθεί από το EasyRide").
- A live/API-integrated IRIS payment gateway. IRIS here means: the org publishes a receiving ΑΦΜ and/or phone number, the member pays through their own banking app, reports "I paid," and an admin manually confirms and records the payment — exactly volunteer-ops's model. There is no per-transaction reconciliation API involved.
- Real invoicing/VAT documents — a free-text `receipt_number` plus an optional uploaded receipt image/PDF is the full extent, matching volunteer-ops.
- The Android companion app (`easyride-android`) — this feature is web-only, same as everything else in `settings.php`/`profile.php`.

## Data Model

Two new tables, following EasyRide's `member_*` naming (not volunteer-ops's `volunteer_*`) and its `users(id)` FK convention:

```sql
CREATE TABLE `member_subscriptions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `subscription_iris_requests` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`payment_method` stays free-text (no enum/lookup table), with a `<select>` suggesting **Μετρητά / Τραπεζική κατάθεση / Κάρτα / IRIS / Άλλο** — same UX as volunteer-ops.

## Settings

Five new rows in the existing `settings` key-value table (read via the existing `getSetting()`, invalidated via the existing `clearSettingsCache()` — same mechanism EasyRide already uses for every other setting):

| Key | Default | Meaning |
|---|---|---|
| `subscription_iris_annual_amount` | `30` | € per year; also the default amount shown/pre-filled when recording a payment |
| `subscription_iris_renewal_days` | `90` | How many days before expiry the self-service IRIS renewal unlocks |
| `subscription_reactivation_days` | `90` | Grace window after expiry still counted as continuous `RENEWAL`; beyond it a new payment is a `REACTIVATION` (fresh period from payment date) |
| `subscription_iris_tax_id` | *(empty)* | Org's ΑΦΜ for IRIS transfers — **new vs. volunteer-ops: optional, not required** |
| `subscription_iris_phone` | *(empty)* | Org's phone number for IRIS transfers — **new field, doesn't exist in volunteer-ops** |

Both identifier fields are optional but at least one is required for the self-service IRIS renewal button to appear (validated at render time, not at save time — an admin can save partial settings while still configuring). Where both are set, the member-facing renewal modal shows both as alternative payment instructions ("IRIS στο ΑΦΜ … ή στο τηλέφωνο …").

New `settings.php` tab: id `dues` (not `subscriptions` — `citizens.php` already owns that word for the unrelated seminar-certificate feature), nav label **"Συνδρομές Μελών"**, icon `bi-cash-coin`. Content block follows the existing `if ($activeTab === 'xxx')` pattern; save handler follows the existing `elseif ($action === 'save_xxx')` pattern with the same validation style as other numeric settings (`max(0, min(3650, (int)post(...)))` etc.), ending in `clearSettingsCache()` + flash + redirect.

## New Files

- `subscriptions.php` — admin list of latest-per-member subscriptions (filters: all / expiring in week-month-quarter / expired), a separate full payment-history view, record/edit/delete payment, Excel export, IRIS mark-seen action. Full port of volunteer-ops's page (1,156 lines there) adapted to EasyRide's role check and table names.
- `subscription-receipt.php` — streams the uploaded receipt file inline, MIME-sniffed against `application/pdf, image/jpeg, image/png`, 403 unless the requester owns the subscription or has manager role.
- `includes/subscription-iris.php` — helper module, ported near-verbatim:
  - `subscriptionIrisRenewalDays(): int`
  - `subscriptionIrisAnnualAmount(): float`
  - `subscriptionIrisTaxId(): string`, `subscriptionIrisPhone(): string`
  - `subscriptionIrisIsEligible(?array $subscription): bool`
  - `subscriptionIrisLatestRequest(int $userId): ?array`
  - `subscriptionIrisPrepare(int $userId, array $subscription, int $coverageYears): array`
  - `subscriptionIrisReportPayment(int $userId, array $subscription): array`
  - `subscriptionIrisMarkSeen(int $requestId, int $adminId): ?array`
  - `subscriptionIrisCompleteLatestRequest(int $userId): void`
- `includes/subscription-payment-history-modal.php` — shared partial (variables in: `$paymentHistoryRows`, `$paymentHistoryModalId`, `$paymentReceiptModalId`, `$paymentHistoryTitle`; HTML out), included from both `profile.php` and `member-view.php` exactly like in volunteer-ops.
- `cron_subscription_expiry.php` — daily reminder job, CLI/manual-run only (`php_sapi_name() !== 'cli' && !defined('CRON_MANUAL_RUN')` guard, matching every other `cron_*.php` in EasyRide).

## Receipt Uploads

Recording a payment in `subscriptions.php` optionally accepts one receipt file, validated the same way volunteer-ops does it (≤10MB, JPG/PNG/PDF, MIME-sniffed rather than trusted by extension; images resized/compressed down to a 1920×1080 bound before storage) and stored under `uploads/subscription-receipts/`. Implementation should reuse EasyRide's own existing upload/resize helper if one already covers this shape (e.g. whatever `member-form.php`/`member_documents` uses) rather than introducing a second one — confirmed during planning.

## Business Logic — Renewal vs. Reactivation

Ported unchanged from volunteer-ops's `calculateSubscriptionExpiry()`: if the member's current subscription hasn't lapsed beyond `subscription_reactivation_days` past its expiry, a new payment **extends** from the existing `expiry_date` (`RENEWAL`); otherwise it starts fresh from `payment_date` (`REACTIVATION`), `expiry_date = payment_date + coverage_years years − 1 day`. Overlap with an existing period is detected and blocked (same as volunteer-ops). Editing a subscription's `expiry_date` resets all four `reminder_sent_*` flags so reminders re-fire correctly.

## Edited Files

- **`profile.php`** — new "Ετήσια Συνδρομή" card (status badge/progress bar, payment-history modal, IRIS renewal modal), placed as another card in the existing scrolling-card layout (near "Στοιχεία Προφίλ"). Hidden entirely for guest accounts (`users.is_guest = 1`) — mission guests aren't org members and shouldn't be asked for dues.
- **`member-view.php`** — matching admin-facing card. Full payment history + "Νέα πληρωμή" button only for `SYSTEM_ADMIN`/`DEPARTMENT_ADMIN` (same `hasPagePermission`-equivalent gate as the rest of that page); "Νέα πληρωμή" deep-links to `subscriptions.php?user_id=<id>&open_payment=1`, which pre-selects the member and auto-opens the payment modal (same pattern as volunteer-ops). Also hidden for guest accounts.
- **`dashboard.php`** — compact subscription-status widget (expiry date + color-coded badge + "Ανανέωση με IRIS" when eligible) in the personal-stats area alongside Κατάταξη/Επιτεύγματα, own IRIS modal instance (dashboard.php in volunteer-ops has its own modal rather than reusing profile's, since they're different pages — same here).
- **`settings.php`** — new `dues` tab (above); also add a `subscription_expiry` entry to the existing `$cronJobs` array on the `cron` tab (alongside `task_reminders`/`shift_reminders`/`incomplete_missions`/`citizen_cert_expiry`) so it's manually runnable and shows last-run status like every other cron job.
- **`cron_daily.php`** — include `cron_subscription_expiry.php` in the daily aggregation, same as the other four jobs.
- **`includes/migrations.php`** — one new entry:
  ```php
  [
      'version'     => 97,
      'description' => 'Create member_subscriptions and subscription_iris_requests tables, default dues/IRIS settings, and subscription reminder + IRIS notification codes',
      'up' => function () {
          // CREATE TABLE member_subscriptions (if not exists)
          // CREATE TABLE subscription_iris_requests (if not exists)
          // INSERT default settings rows (5 keys above) — ON DUPLICATE KEY UPDATE setting_key=setting_key, like volunteer-ops's migration v69
          // Register notification_settings rows for the 6 codes below, following the exact pattern of migration v96 (mission_certificate_issued)
      },
  ],
  ```
- **`config.php`** — `DB_SCHEMA_VERSION` 96 → 97.
- Nav/sidebar (wherever `member-view.php`/`subscriptions.php`-equivalent links already live, e.g. `includes/header.php`) — new menu entry "Συνδρομές Μελών" → `subscriptions.php`, visible to `SYSTEM_ADMIN`/`DEPARTMENT_ADMIN`. Exact location confirmed during implementation.

## Notifications & Email

Reusing EasyRide's existing `sendNotification($userId, $title, $message, $type, $notificationCode, $url)`, `sendBulkNotifications($userIds, ...)`, and `sendNotificationEmail($notificationCode, $to, $variables)` — no new plumbing needed, only new codes + templates, registered via the migration the same way `mission_certificate_issued` was in v96. Every notification carries a `$url` into the relevant subscription card (per the existing "every notification needs a working link" convention), e.g. `profile.php#subscription` or `member-view.php?id=<id>#subscription`.

Six new notification codes:

| Code | Trigger | Recipients |
|---|---|---|
| `subscription_expiry_3months` / `_1month` / `_1week` / `_expired` | `cron_subscription_expiry.php`, once per threshold per subscription (flag-guarded so it fires once) | The member **and** all active `SYSTEM_ADMIN`/`DEPARTMENT_ADMIN` — matches volunteer-ops notifying both sides on every tier, not just expired |
| `subscription_iris_reported` | Member clicks "reported paid" (`PREPARED→REPORTED`) | All active `SYSTEM_ADMIN`/`DEPARTMENT_ADMIN`, via `sendBulkNotifications` — new vs. volunteer-ops (inferred to close the loop so admins don't have to poll the list; volunteer-ops relies on admins checking `subscriptions.php`) |
| `subscription_iris_confirmed` | Admin marks a request "seen" (`REPORTED→SEEN`) | The member — matches volunteer-ops |

## Permissions

EasyRide has no permission-slug system (unlike volunteer-ops) — everything is role-gated. Management (record/edit/delete payment, settings tab, full history on `member-view.php`, `subscriptions.php` itself) requires `SYSTEM_ADMIN` or `DEPARTMENT_ADMIN`, matching the existing gate style used elsewhere (e.g. `member-form.php`). A member can always see and act on their **own** subscription via `profile.php`/`dashboard.php` and download their **own** receipts via `subscription-receipt.php`, regardless of role.

## Data Flow — Self-Service IRIS Renewal

1. Member opens `profile.php` (or `dashboard.php`); if `subscriptionIrisIsEligible()` (within the configured renewal window, or already expired), an "Ανανέωση με IRIS" button appears alongside the published ΑΦΜ and/or phone.
2. Member picks coverage years in the modal → `POST prepare_iris_renewal` → `subscriptionIrisPrepare()` creates/updates a `PREPARED` row, computing `total_amount = annual_amount × years`.
3. Member pays externally via their bank's IRIS feature, using the published ΑΦΜ/phone, then clicks "Πλήρωσα" → `POST report_iris_payment` → `subscriptionIrisReportPayment()` sets `REPORTED` + `payment_reported_at`, fires `subscription_iris_reported` to all admins.
4. An admin sees the pending request (in `subscriptions.php`'s list and/or the `member-view.php` IRIS-history block) and clicks "Είδα" → `subscriptionIrisMarkSeen()` sets `SEEN`, fires `subscription_iris_confirmed` to the member.
5. Admin verifies the transfer actually arrived (outside the app, in online banking) and records the real payment via `subscriptions.php`'s payment modal, deep-linked from the pending request (`?iris_request=<id>`), which pre-fills `payment_method = 'IRIS'`. Saving inserts the `member_subscriptions` row and calls `subscriptionIrisCompleteLatestRequest()` to flip the request to `COMPLETED`.

This keeps the same human-verified trust model as cash/bank-transfer — the app never treats "member says they paid" as authoritative.

## Testing / Verification

No automated test framework exists in this repo (established project convention — same note as prior specs). Verification:
1. `php -l` on every new/edited file.
2. Run the new migration against a dev DB copy; confirm `member_subscriptions`, `subscription_iris_requests`, the 5 settings rows, and the 6 `notification_settings` rows are created; confirm `DB_SCHEMA_VERSION` advances to 97 with no errors on a second request (idempotent re-run).
3. Manual, as `SYSTEM_ADMIN`: Settings → Συνδρομές Μελών — save amount/renewal-days/reactivation-days/ΑΦΜ/phone, confirm persisted after a fresh page load (cache-clear working).
4. Manual, as `SYSTEM_ADMIN`: `subscriptions.php` — record a cash payment for a test member, confirm it appears on that member's `profile.php` and on `member-view.php`, receipt upload (image and PDF) previews and downloads correctly via `subscription-receipt.php`.
5. Manual, end-to-end IRIS flow across two sessions/roles: member prepares → reports paid (confirm admins get the notification with a working link); admin marks seen (confirm member gets the notification with a working link); admin records the actual payment; confirm the request lands as `COMPLETED` and the new payment row appears in history.
6. Manual: back-date a test subscription's `expiry_date` into each of the four reminder windows, run `cron_subscription_expiry.php` via Settings → Cron Jobs → "Εκτέλεση", confirm member + admins each get one notification per threshold and the corresponding `reminder_sent_*` flag flips (and doesn't re-fire on a second run).
7. Manual: confirm the subscription card is entirely absent for a guest account (`is_guest = 1`) on both `profile.php` and `member-view.php`.
8. Manual: confirm `settings.php`'s existing "Συνδρομές" (citizens) tab/nav wording is unchanged and the new "Συνδρομές Μελών" tab/nav is visibly distinct — no label collision.
