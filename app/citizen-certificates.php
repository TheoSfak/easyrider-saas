<?php
/**
 * EasyRide - Λήξεις Συνδρομών (retired)
 * Superseded by subscriptions.php ("Συνδρομές Μελών"), which covers the
 * same job with real payment amounts/methods/receipts and IRIS renewal.
 * Existing rows tied to a real member account were migrated there by the
 * version-99 migration; this page just redirects onward now.
 */
require_once __DIR__ . '/bootstrap.php';
requirePermission('citizens_manage');
setFlash('info', _t('Member subscriptions have been moved to "Member Subscriptions".', 'Οι συνδρομές μελών μεταφέρθηκαν στις «Συνδρομές Μελών».'));
redirect('subscriptions.php');
