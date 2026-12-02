<?php
/**
 * EasyRide - Newsletter Form (Create / Edit Draft)
 */
require_once __DIR__ . '/bootstrap.php';
requireRole([ROLE_SYSTEM_ADMIN]);

$id     = (int)get('id');
$isEdit = $id > 0;
$nl     = null;

if ($isEdit) {
    $nl = dbFetchOne("SELECT * FROM newsletters WHERE id = ? AND status = 'draft'", [$id]);
    if (!$nl) {
        setFlash('error', _t('Draft not found.', 'Το πρόχειρο δεν βρέθηκε.'));
        redirect('newsletters.php');
    }
}
$pageTitle = $isEdit ? _t('Edit Newsletter', 'Επεξεργασία Δελτίου') : _t('New Newsletter', 'Νέο Ενημερωτικό Δελτίο');

// Data
$allRoles     = [
    ROLE_MEMBER          => _t('Members', 'Μέλη'),
    ROLE_SHIFT_LEADER       => 'Road Captains',
    ROLE_SYSTEM_ADMIN       => _t('System Administrators', 'Διαχειριστές Συστήματος'),
];
$nlTemplates = dbFetchAll("SELECT id, name, is_default FROM newsletter_templates ORDER BY is_default DESC, id ASC, name ASC");
$defaultTemplateId = getDefaultNewsletterTemplateId();
$nlPresets = [];
$presetsTableExists = dbFetchOne("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'newsletter_presets'");
if ($presetsTableExists) {
    $nlPresets = dbFetchAll("SELECT id, name, description FROM newsletter_presets ORDER BY name");
}

// AJAX: count recipients
if (get('action') === 'count_recipients') {
    header('Content-Type: application/json');
    $roles  = $_GET['roles'] ?? [];
    $deptId = 0;
    [$cnt] = buildRecipientQuery($roles, $deptId, true);
    echo json_encode(['count' => (int)$cnt]);
    exit;
}

// Handle save
if (isPost()) {
    verifyCsrf();

    $title   = trim(post('title'));
    $subject = trim(post('subject'));
    $body    = post('body_html');
    $roles   = $_POST['filter_roles'] ?? [];
    $deptId  = 0;
    $extraEmails = trim(post('extra_emails'));
    $templateId = (int)post('template_id') ?: null;

    $errors = [];
    if (empty($title))   $errors[] = _t('Title is required.', 'Ο τίτλος είναι υποχρεωτικός.');
    if (empty($subject)) $errors[] = _t('Email subject is required.', 'Το θέμα email είναι υποχρεωτικό.');
    if (empty($body))    $errors[] = _t('Email body is required.', 'Το σώμα του email είναι υποχρεωτικό.');

    if (empty($errors)) {
        $rolesJson = !empty($roles) ? json_encode(array_values($roles)) : null;
        $deptStore = $deptId > 0 ? $deptId : null;
        $extraStore = $extraEmails !== '' ? $extraEmails : null;

        if ($isEdit) {
            dbExecute("UPDATE newsletters SET title=?, subject=?, body_html=?, filter_roles=?, filter_dept_id=?, extra_emails=?, template_id=?, updated_at=NOW() WHERE id=?",
                [$title, $subject, $body, $rolesJson, $deptStore, $extraStore, $templateId, $id]);
            logAudit('newsletter_update', 'newsletters', $id);
            setFlash('success', _t('Draft saved.', 'Το πρόχειρο αποθηκεύτηκε.'));
            redirect("newsletter-view.php?id={$id}");
        } else {
            $newId = dbInsert("INSERT INTO newsletters (title, subject, body_html, filter_roles, filter_dept_id, extra_emails, template_id, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,NOW(),NOW())",
                [$title, $subject, $body, $rolesJson, $deptStore, $extraStore, $templateId, getCurrentUserId()]);
            logAudit('newsletter_create', 'newsletters', $newId);
            setFlash('success', _t('Draft created. Review and send.', 'Το πρόχειρο δημιουργήθηκε. Ελέγξτε και αποστείλετε.'));
            redirect("newsletter-view.php?id={$newId}");
        }
    } else {
        // Re-populate from POST on error
        $nl = [
            'title'          => $title,
            'subject'        => $subject,
            'body_html'      => $body,
            'filter_roles'   => json_encode($roles),
            'filter_dept_id' => $deptId ?: null,
            'extra_emails'   => $extraEmails,
            'template_id'    => $templateId,
        ];
    }
}

// Decode saved roles for checkboxes
$savedRoles = [];
if ($nl && !empty($nl['filter_roles'])) {
    $decoded = json_decode($nl['filter_roles'], true);
    if (is_array($decoded)) $savedRoles = $decoded;
}
if (empty($savedRoles)) {
    $savedRoles = [];
}

include __DIR__ . '/includes/header.php';

// Count helper JS URL
$countUrl = 'newsletter-form.php?action=count_recipients';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-envelope-paper-fill me-2 text-primary"></i><?= h($pageTitle) ?></h1>
    <a href="newsletters.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i><?= _t('Back', 'Πίσω') ?></a>
</div>

<?= displayFlash() ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" id="newsletterForm">
    <?= csrfField() ?>
    <div class="row g-4">

        <!-- Left column: content -->
        <div class="col-lg-8">

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Campaign title', 'Τίτλος εκστρατείας') ?> <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="title" value="<?= h($nl['title'] ?? '') ?>" placeholder="<?= h(_t('e.g. May 2026 Announcement', 'π.χ. Ανακοίνωση Μαΐου 2026')) ?>" required>
                        <small class="text-muted"><?= _t('For internal use only, not visible to recipients.', 'Μόνο για εσωτερική χρήση, δεν φαίνεται στον παραλήπτη.') ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Email subject', 'Θέμα email') ?> <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="subject" id="subjectField" value="<?= h($nl['subject'] ?? '') ?>" placeholder="<?= h(_t('e.g. New rides and events - {month}', 'π.χ. Νέες βόλτες και εκδηλώσεις - {month}')) ?>" required>
                    </div>
                </div>
            </div>

            <!-- Tag helper -->
            <div class="card shadow-sm mb-3 border-info">
                <div class="card-header bg-info bg-opacity-10 py-2">
                    <strong class="small"><i class="bi bi-braces me-1"></i><?= _t('Available tags', 'Διαθέσιμες ετικέτες') ?></strong>
                    <small class="text-muted ms-2"><?= _t('Click to insert into body', 'Κλικ για εισαγωγή στο σώμα') ?></small>
                </div>
                <div class="card-body py-2 d-flex flex-wrap gap-2">
                    <?php
                    $tags = [
                        '{name}'             => _t('Recipient name', 'Όνομα παραλήπτη'),
                        '{email}'            => _t('Recipient email', 'Email παραλήπτη'),
                        '{role}'             => _t('Role', 'Ρόλος'),
                        '{department}'       => _t('Club', 'Λέσχη'),
                        '{points}'           => _t('Total points', 'Σύνολο πόντων'),
                        '{unsubscribe_link}' => _t('Unsubscribe link', 'Σύνδεσμος διαγραφής'),
                    ];
                    foreach ($tags as $tag => $desc): ?>
                    <button type="button" class="btn btn-sm btn-outline-info tag-insert" data-tag="<?= $tag ?>">
                        <code><?= $tag ?></code> <small class="text-muted"><?= $desc ?></small>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Body editor -->
            <div class="card shadow-sm">
                <div class="card-body">
                    <label class="form-label fw-semibold"><?= _t('Email content', 'Περιεχόμενο email') ?> <span class="text-danger">*</span></label>
                    <textarea id="bodyHtml" name="body_html" class="form-control" rows="18"><?= h($nl['body_html'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- Right column: settings -->
        <div class="col-lg-4">

            <!-- Content Preset -->
            <?php if (!empty($nlPresets)): ?>
            <div class="card shadow-sm mb-3 border-success">
                <div class="card-header bg-success bg-opacity-10"><strong><i class="bi bi-file-earmark-text me-1"></i><?= _t('Content Preset', 'Πρότυπο Περιεχομένου') ?></strong></div>
                <div class="card-body">
                    <select class="form-select" id="presetSelect">
                        <option value=""><?= _t('— Select preset —', '— Επιλέξτε πρότυπο —') ?></option>
                        <?php foreach ($nlPresets as $p): ?>
                        <option value="<?= $p['id'] ?>" data-desc="<?= h($p['description'] ?? '') ?>"><?= h($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted"><?= _t('Loads ready-made text into the editor.', 'Φορτώνει έτοιμο κείμενο στον editor.') ?></small>
                    <div class="mt-2"><a href="newsletter-presets.php" class="small"><i class="bi bi-gear me-1"></i><?= _t('Manage presets', 'Διαχείριση προτύπων') ?></a></div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Newsletter Template -->
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong><i class="bi bi-palette me-1"></i><?= _t('Email Template', 'Πρότυπο Email') ?></strong></div>
                <div class="card-body">
                    <select class="form-select" name="template_id" id="templateSelect">
                        <?php
                        $savedTemplateId = $nl['template_id'] ?? null;
                        $selectedTemplateId = $savedTemplateId ?: $defaultTemplateId;
                        foreach ($nlTemplates as $t):
                            $selected = ((int)$selectedTemplateId === (int)$t['id']) ? 'selected' : '';
                        ?>
                        <option value="<?= $t['id'] ?>" <?= $selected ?>><?= h($t['name']) ?><?= $t['is_default'] ? ' ★' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted"><?= _t('Header/footer wrapper around the body.', 'Περιτύλιγμα header/footer γύρω από το σώμα.') ?></small>
                    <div class="mt-2"><a href="newsletter-templates.php" class="small"><i class="bi bi-gear me-1"></i><?= _t('Manage templates', 'Διαχείριση προτύπων') ?></a></div>
                </div>
            </div>

            <!-- Recipient filter -->
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong><i class="bi bi-people me-1"></i><?= _t('Recipients', 'Αποδέκτες') ?></strong></div>
                <div class="card-body">
                    <label class="form-label fw-semibold small text-uppercase text-muted"><?= _t('Roles', 'Ρόλοι') ?></label>
                    <?php foreach ($allRoles as $roleKey => $roleLabel): ?>
                    <div class="form-check mb-1">
                        <input class="form-check-input role-check" type="checkbox" name="filter_roles[]"
                               value="<?= $roleKey ?>" id="role_<?= $roleKey ?>"
                               <?= in_array($roleKey, $savedRoles) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="role_<?= $roleKey ?>"><?= $roleLabel ?></label>
                    </div>
                    <?php endforeach; ?>

                    <hr class="my-3">
                    <!-- Live recipient count -->
                    <div class="alert alert-light border mb-0 text-center">
                        <div class="fs-4 fw-bold text-primary" id="recipientCount">…</div>
                        <small class="text-muted"><?= _t('estimated recipients', 'εκτιμώμενοι αποδέκτες') ?></small>
                        <span id="extraEmailsCount" class="d-none"><br><small class="text-info fw-semibold">+ <span id="extraCount">0</span> <?= _t('manual', 'χειροκίνητα') ?></small></span>
                        <br><small class="text-muted"><?= _t('(unsubscribed excluded)', '(εξαιρούνται unsubscribed)') ?></small>
                    </div>

                    <hr class="my-3">
                    <label class="form-label fw-semibold small text-uppercase text-muted"><?= _t('Additional emails (manual)', 'Επιπλέον email (χειροκίνητα)') ?></label>
                    <textarea class="form-control form-control-sm font-monospace" name="extra_emails" id="extraEmails"
                              rows="4" placeholder="<?= h(_t("One email per line\nexample@mail.com\nanother@mail.com", "Ένα email ανά γραμμή\nexample@mail.com\nanother@mail.com")) ?>"><?= h($nl['extra_emails'] ?? '') ?></textarea>
                    <small class="text-muted"><?= _t('These emails receive the newsletter regardless of role filters.', 'Αυτά τα email λαμβάνουν το δελτίο ανεξάρτητα από τα φίλτρα ρόλων.') ?></small>
                </div>
            </div>

            <!-- Actions -->
            <div class="card shadow-sm">
                <div class="card-body d-grid gap-2">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-floppy me-1"></i>
                        <?= $isEdit ? _t('Save changes', 'Αποθήκευση αλλαγών') : _t('Save as draft', 'Αποθήκευση ως πρόχειρο') ?>
                    </button>
                    <a href="newsletters.php" class="btn btn-outline-secondary"><?= _t('Cancel', 'Ακύρωση') ?></a>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Summernote CSS (can load early, no JS dependency) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-bs5.min.css">

<?php include __DIR__ . '/includes/footer.php'; ?>

<!-- Summernote JS — loaded AFTER footer.php so jQuery is available -->
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-bs5.min.js"></script>
<?php if (app_lang() === 'el'): ?>
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/lang/summernote-el-GR.min.js"></script>
<?php endif; ?>

<script>
$(function() {
    // Summernote init
    $('#bodyHtml').summernote({
        lang: '<?= app_lang() === 'el' ? 'el-GR' : 'en-US' ?>',
        height: 420,
        dialogsInBody: true,
        toolbar: [
            ['style', ['style']],
            ['font', ['bold','italic','underline','clear']],
            ['color', ['color']],
            ['para', ['ul','ol','paragraph']],
            ['table', ['table']],
            ['insert', ['link','picture','hr']],
            ['view', ['fullscreen','codeview']]
        ],
        callbacks: {
            onInit: function() {
                updateRecipientCount();
            }
        }
    });

    // Insert tag into Summernote at cursor position.
    // Use mousedown + preventDefault to prevent focus/cursor loss before click fires.
    $(document).on('mousedown', '.tag-insert', function(e) {
        e.preventDefault(); // keeps Summernote focused so cursor stays in place
        $('#bodyHtml').summernote('insertText', $(this).data('tag'));
    });

    // Force Summernote to sync textarea content before form submit
    $('#newsletterForm').on('submit', function() {
        var html = $('#bodyHtml').summernote('code');
        $('textarea[name="body_html"]').val(html);
    });

    // Live recipient count
    function updateRecipientCount() {
        var roles = [];
        $('.role-check:checked').each(function() { roles.push(this.value); });
        var params = new URLSearchParams();
        $.each(roles, function(i, r) { params.append('roles[]', r); });
        fetch('<?= $countUrl ?>&' + params.toString())
            .then(function(r) { return r.json(); })
            .then(function(data) {
                $('#recipientCount').text(data.count);
            })
            .catch(function() {
                $('#recipientCount').text('—');
            });
    }

    $('.role-check').on('change', updateRecipientCount);

    // Count extra manual emails
    function updateExtraCount() {
        var lines = $('#extraEmails').val().split('\n');
        var count = 0;
        var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        $.each(lines, function(i, line) {
            if (emailRe.test($.trim(line))) count++;
        });
        if (count > 0) {
            $('#extraCount').text(count);
            $('#extraEmailsCount').removeClass('d-none');
        } else {
            $('#extraEmailsCount').addClass('d-none');
        }
    }
    $('#extraEmails').on('input', updateExtraCount);
    updateExtraCount();

    // Load preset content into Summernote
    $('#presetSelect').on('change', function() {
        var presetId = $(this).val();
        if (!presetId) return;

        var currentContent = $('#bodyHtml').summernote('code');
        var isEmpty = !currentContent || currentContent === '<p><br></p>' || currentContent.trim() === '';

        function loadPreset() {
            fetch('newsletter-presets.php?action=get_body&id=' + presetId)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.body_html) {
                        $('#bodyHtml').summernote('code', data.body_html);
                    }
                })
                .catch(function() {
                    alert(<?= json_encode(_t('Error loading preset.', 'Σφάλμα κατά τη φόρτωση του προτύπου.')) ?>);
                });
        }

        if (isEmpty) {
            loadPreset();
        } else {
            if (confirm(<?= json_encode(_t('The editor already has content. Do you want to replace it?', 'Ο editor έχει ήδη περιεχόμενο. Θέλετε να το αντικαταστήσετε;')) ?>)) {
                loadPreset();
            } else {
                $(this).val('');
            }
        }
    });
});
</script>
