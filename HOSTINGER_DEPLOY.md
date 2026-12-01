# EasyRide Clubs SaaS — Hostinger Deployment Guide (`theeasyride.eu`)

## 1. GitHub Sync & Hostinger Auto-Deploy
- **Repository:** `https://github.com/TheoSfak/easyrider-saas` (branch `main`, baseline tag `v1.0.0`)
- In **Hostinger hPanel -> Websites -> Manage -> Advanced -> Git**:
  1. Connect GitHub repository `TheoSfak/easyrider-saas` (`main` branch).
  2. Set deploy path to root `public_html` of `theeasyride.eu`.
  3. Trigger initial Deploy (and enable Auto-Deployment webhook if desired).

## 2. Production Local Configuration (`saas/config.local.php`)
Because `saas/config.local.php` is listed in `.gitignore`, Hostinger `git pull` updates never overwrite your server secrets.

1. On Hostinger (File Manager or SSH), copy `saas/config.local.example.php` to `saas/config.local.php`.
2. Fill in your production MySQL master database credentials and set:
   ```php
   define('SAAS_ROOT_DOMAIN', 'theeasyride.eu');
   ```
3. Import `saas/saas_master_schema.sql` once via phpMyAdmin or MySQL CLI into your master database.

## 3. Multi-Tenant Database Provisioning (Important for Cloud / Shared Plans)
- **VPS / Root MySQL User:** `EasyRideProvisioner` creates `easyride_tenant_{slug}` databases automatically. Open **Admin -> Multi-Club System Health** (`admin/health.php`) — it should show `AUTO CREATE_DB`.
- **Hostinger Cloud / Shared hPanel:** If the hPanel MySQL user lacks `CREATE DATABASE` privileges, create empty tenant databases + DB user(s) in hPanel ahead of time and insert them into `saas_db_pool`:
  ```sql
  INSERT INTO `saas_db_pool` (`db_name`, `db_user`, `db_pass`) VALUES
  ('u123456789_club01', 'u123456789_club01', 'StrongPass01!'),
  ('u123456789_club02', 'u123456789_club02', 'StrongPass02!');
  ```
  `EasyRideProvisioner` automatically claims the next `'available'` pool slot during customer checkout or Backoffice provisioning.

## 4. Folder Routing & SSL
- Root `.htaccess` routes:
  - `https://theeasyride.eu/` -> Public bilingual SaaS portal (`index.php`)
  - `https://theeasyride.eu/admin/` -> Superadmin Backoffice
  - `https://theeasyride.eu/{clubslug}` -> Live EasyRide Club App (`app/`)
  - `https://theeasyride.eu/{clubslug}/billing` -> Club billing portal
- Verify `mod_rewrite` is active and SSL (`https://theeasyride.eu`) is forced in hPanel.

## 5. Backoffice Production Checklist (`https://theeasyride.eu/admin/`)
1. **Change Superadmin Password immediately** under *Platform Domain, Grace Period & Superadmin Security* (`app_root_domain = theeasyride.eu`).
2. Review/adjust your member packages & add-on pricing under *Packages & Add-On Plugins Manager*.
3. Enter live **Stripe**, **PayPal**, **Google Pay / Apple Pay**, and **Bank Deposit (IBAN)** credentials.
   - Stripe Webhook URL: `https://theeasyride.eu/saas/webhook_stripe.php`
   - PayPal Webhook URL: `https://theeasyride.eu/saas/webhook_paypal.php`
4. Configure **SMTP Transactional Email** (e.g., `smtp.hostinger.com`, Port `587` TLS or `465` SSL) and run **Send Test Email**.

## 6. Daily Dunning Cron Job (Hostinger hPanel -> Cron Jobs)
Add a daily PHP cron job (e.g. `03:00` every night):
```bash
php /home/uXXXXXXXXX/domains/theeasyride.eu/public_html/saas/cron_dunning.php
```
