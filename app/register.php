<?php
/**
 * EasyRide - Registration disabled.
 * New users are added exclusively by an administrator.
 */
require_once __DIR__ . '/bootstrap.php';

// Check if registration is enabled via settings
if (!getSetting('registration_enabled', '1')) {
    setFlash('error', _t('User registration is only available through an Administrator. Please contact the system administrator.', 'Η εγγραφή χρηστών γίνεται μόνο από τον Διαχειριστή. Απευθυνθείτε στον διαχειριστή του συστήματος.'));
    redirect('login.php');
}

// Already logged in?
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$errors = [];
$departments = dbFetchAll("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name");

if (isPost()) {
    verifyCsrf();
    $name = post('name');
    $email = post('email');
    $phone = post('phone');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $department_id = post('department_id');
    
    // Validation
    if (empty($name)) $errors[] = _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.');
    if (empty($email)) $errors[] = _t('Email is required.', 'Το email είναι υποχρεωτικό.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = _t('Email is not valid.', 'Το email δεν είναι έγκυρο.');
    if (empty($password)) $errors[] = _t('Password is required.', 'Ο κωδικός είναι υποχρεωτικός.');
    $pwError = validatePasswordStrength($password);
    if ($pwError) $errors[] = $pwError;
    if ($password !== $password_confirm) $errors[] = _t('Passwords do not match.', 'Οι κωδικοί δεν ταιριάζουν.');
    
    if (empty($errors)) {
        $result = registerUser([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'department_id' => $department_id ?: null
        ]);
        
        if ($result['success']) {
            if (getSetting('require_approval', '0')) {
                setFlash('success', _t('Registration complete! Your account is awaiting administrator approval. You will be notified by email once approved.', 'Η εγγραφή ολοκληρώθηκε! Ο λογαριασμός σας είναι σε αναμονή έγκρισης από τον διαχειριστή. Θα ειδοποιηθείτε μέσω email μόλις εγκριθεί.'));
            } else {
                setFlash('success', _t('Registration complete! We have sent you a verification email. Please check your inbox and follow the link to verify your address.', 'Η εγγραφή ολοκληρώθηκε! Σας έχουμε αποστείλει email επιβεβαίωσης. Ελέγξτε τα εισερχόμενά σας και ακολουθήστε τον σύνδεσμο για να επιβεβαιώσετε τη διεύθυνσή σας.'));
            }
            redirect('login.php');
        } else {
            $errors[] = $result['message'];
        }
    }
}

$appName = getSetting('app_name', 'EasyRide');
$appLogo = getSetting('app_logo', '');
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= _t('Register', 'Εγγραφή') ?> - <?= h($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= rtrim(BASE_URL, '/') ?>/assets/css/theme.css?v=<?= APP_VERSION ?>" rel="stylesheet">
    <style>
        body {
            background: var(--auth-bg-gradient);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        .register-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 450px;
            width: 100%;
        }
        .register-header {
            background: var(--auth-header-gradient);
            color: white;
            padding: 2rem;
            text-align: center;
            border-radius: 1rem 1rem 0 0;
        }
        .register-body {
            padding: 2rem;
        }
        .btn-register {
            background: linear-gradient(135deg, #27ae60 0%, #1e8449 100%);
            border: none;
            padding: 0.75rem;
            font-weight: 500;
        }
        .btn-register:hover {
            background: linear-gradient(135deg, #1e8449 0%, #196f3d 100%);
        }
    </style>
</head>
<body>
    <div class="register-card">
        <div class="register-header">
            <h2><i class="bi bi-person-plus me-2"></i><?= _t('Register', 'Εγγραφή') ?></h2>
            <p class="mb-0 opacity-75"><?= _t('Join the club members team', 'Γίνετε μέλος της ομάδας μελών') ?></p>
        </div>
        <div class="register-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?= h($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <form method="post" action="">
                <?= csrfField() ?>
                <div class="mb-3">
                    <label for="name" class="form-label"><?= _t('Full Name', 'Ονοματεπώνυμο') ?> *</label>
                    <input type="text" class="form-control" id="name" name="name" 
                           value="<?= h(post('name')) ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?= h(post('email')) ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="phone" class="form-label"><?= _t('Phone', 'Τηλέφωνο') ?></label>
                    <input type="tel" class="form-control" id="phone" name="phone" 
                           value="<?= h(post('phone')) ?>">
                </div>
                
                <div class="mb-3">
                    <label for="department_id" class="form-label"><?= _t('Department', 'Τμήμα') ?></label>
                    <select class="form-select" id="department_id" name="department_id">
                        <option value="">-- <?= _t('Select department', 'Επιλέξτε τμήμα') ?> --</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= post('department_id') == $dept['id'] ? 'selected' : '' ?>>
                                <?= h(localizeSeed($dept['name'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label"><?= _t('Password', 'Κωδικός') ?> *</label>
                    <input type="password" class="form-control" id="password" name="password" 
                           minlength="6" required>
                    <div class="form-text"><?= _t('At least 6 characters', 'Τουλάχιστον 6 χαρακτήρες') ?></div>
                </div>
                
                <div class="mb-4">
                    <label for="password_confirm" class="form-label"><?= _t('Confirm Password', 'Επιβεβαίωση Κωδικού') ?> *</label>
                    <input type="password" class="form-control" id="password_confirm" name="password_confirm" required>
                </div>
                
                <button type="submit" class="btn btn-success btn-register w-100">
                    <i class="bi bi-person-plus me-2"></i><?= _t('Register', 'Εγγραφή') ?>
                </button>
            </form>
            
            <hr class="my-4">
            
            <p class="text-center text-muted mb-0">
                <?= _t('Already have an account?', 'Έχετε ήδη λογαριασμό;') ?> <a href="login.php"><?= _t('Log in', 'Συνδεθείτε') ?></a>
            </p>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
