# EasyRide Clubs SaaS — Hostinger Deployment & Live Git Update Guide (`theeasyride.eu`)

## 1. Initial Deployment via GitHub (`TheoSfak/easyrider-saas`)
1. In **Hostinger hPanel -> Websites -> Manage -> Advanced -> Git**:
   - Connect GitHub repository `https://github.com/TheoSfak/easyrider-saas` on branch `main`.
   - Set the deploy path to the document root (`public_html`) of `theeasyride.eu`.
   - Click **Deploy** to pull the initial codebase.
2. In **Hostinger hPanel -> Databases -> Management**:
   - Create one empty MySQL database for the SaaS platform (e.g. `u123456789_easyride_master`) and a MySQL user with **All Privileges** on that database.

## 2. One-Time Web Installer (`https://theeasyride.eu/install.php`)
1. Open `https://theeasyride.eu/install.php` in your browser.
2. Verify all **Server Preflight Checks** pass (`PHP >= 8.0`, extensions, writable directories).
3. Enter your **Hostinger Master MySQL** credentials and click **Test MySQL Connection**.
4. Enter `theeasyride.eu`, your **Superadmin Email**, and a strong **Superadmin Password** (min 8 chars).
5. Click **Install EasyRide SaaS & Lock Installer**:
   - Creates all master DB tables (`saas_settings`, `saas_tenants`, `saas_invoices`, `saas_pending_orders`, `saas_packages`, `saas_addons`, `saas_email_logs`, `saas_db_pool`) directly inside your hPanel database.
   - Writes `saas/config.local.php` and `saas/install.lock` automatically.
   - Locks `install.php` so it cannot be re-run.

## 3. Ongoing Live Updates via Hostinger Git (`git pull`)
Because `saas/config.local.php`, `saas/install.lock`, `app/uploads/tenants/`, and `app/logs/` are listed in `.gitignore`, you can push new updates to GitHub `main` and pull/auto-deploy in Hostinger **without losing your live database config, SSL/domain, or club uploads**.

## 4. Multi-Tenant Database Provisioning (Shared / Cloud vs. VPS)
- **VPS / Root MySQL User:** `EasyRideProvisioner` creates `easyride_tenant_{slug}` automatically (`AUTO CREATE_DB` in `admin/health.php`).
- **Hostinger Cloud / Shared hPanel (`POOL MODE`):** If hPanel blocks dynamic `CREATE DATABASE`, create empty tenant databases in hPanel MySQL, then open **Superadmin Backoffice -> Multi-Club System Health** (`admin/health.php`) and use the **Hostinger DB Pool Manager** form to test & add each database slot into `saas_db_pool`.

## 5. Folder Routing & SSL
- Root `.htaccess` routes:
  - `https://theeasyride.eu/` -> Public bilingual SaaS portal (`index.php`)
  - `https://theeasyride.eu/admin/` -> Superadmin Backoffice
  - `https://theeasyride.eu/{clubslug}` -> Live EasyRide Club App (`app/`)
  - `https://theeasyride.eu/{clubslug}/billing` -> Club billing portal
- Verify **Force HTTPS** is enabled for `theeasyride.eu` in Hostinger hPanel.

## 6. Post-Install Backoffice & Cron Setup
1. Sign in at `https://theeasyride.eu/admin/login.php` with the Superadmin email/password you set in `install.php`.
2. Review/adjust tiers & add-ons under **Packages & Add-On Plugins Manager**.
3. Enter live **Stripe**, **PayPal**, **Google Pay / Apple Pay**, and **Bank Deposit (IBAN)** credentials:
   - Stripe Webhook URL: `https://theeasyride.eu/saas/webhook_stripe.php`
   - PayPal Webhook URL: `https://theeasyride.eu/saas/webhook_paypal.php`
4. Configure **SMTP Transactional Email** (e.g., `smtp.hostinger.com`, Port `587` TLS or `465` SSL) and run **Send Test Email**.
5. Add a daily PHP cron job in **Hostinger hPanel -> Cron Jobs** (e.g. `03:00` nightly):
   ```bash
   php /home/uXXXXXXXXX/domains/theeasyride.eu/public_html/saas/cron_dunning.php
   ```
