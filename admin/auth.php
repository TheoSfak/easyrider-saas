<?php
/**
 * EasyRide Clubs SaaS — Superadmin Authentication Helper (Pure PHP Sessions)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function saas_is_admin_logged_in(): bool {
    return !empty($_SESSION['saas_superadmin_authenticated']);
}

function saas_require_admin_login(): void {
    if (!saas_is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}
