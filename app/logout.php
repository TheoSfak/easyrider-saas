<?php
/**
 * EasyRide - Logout
 */

require_once __DIR__ . '/bootstrap.php';

// Handle inactivity auto-logout (GET request from JS timer)
if (get('reason') === 'inactivity') {
    logout();
    setFlash('warning', _t('You have been automatically logged out due to inactivity. Please log in again.', 'Αποσυνδεθήκατε αυτόματα λόγω αδράνειας. Παρακαλώ συνδεθείτε ξανά.'));
    redirect('login.php');
}

if (isPost()) {
    verifyCsrf();
    logout();
    setFlash('success', _t('You have been logged out successfully.', 'Αποσυνδεθήκατε επιτυχώς.'));
}

redirect('login.php');
