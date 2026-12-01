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
