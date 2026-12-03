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

function saas_admin_csrf_token(): string {
    if (empty($_SESSION['saas_admin_csrf'])) {
        $_SESSION['saas_admin_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['saas_admin_csrf'];
}

function saas_verify_admin_csrf(string $token): bool {
    $expected = (string)($_SESSION['saas_admin_csrf'] ?? '');
    return $expected !== '' && $token !== '' && hash_equals($expected, $token);
}

function saas_require_admin_login(): void {
    if (!saas_is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}
