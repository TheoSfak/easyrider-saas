<?php
/**
 * EasyRide Clubs SaaS — Production Local Config Template (Hostinger / Cloud VPS)
 *
 * INSTRUCTIONS:
 * Copy this file on your Hostinger server to `saas/config.local.php` and fill
 * in your production credentials. `saas/config.local.php` is gitignored so your
 * Hostinger Git auto-deployments (`theeasyride.eu`) will never overwrite it.
 */

define('SAAS_DB_HOST', '127.0.0.1');
define('SAAS_DB_PORT', '3306');
define('SAAS_DB_NAME', 'uXXXXXXXXX_easyride_master');
define('SAAS_DB_USER', 'uXXXXXXXXX_admin');
define('SAAS_DB_PASS', 'YOUR_STRONG_MYSQL_PASSWORD');

// Primary platform folder domain (NO protocol, NO trailing slash)
define('SAAS_ROOT_DOMAIN', 'theeasyride.eu');
