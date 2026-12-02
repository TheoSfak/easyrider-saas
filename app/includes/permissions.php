<?php
/**
 * EasyRide - Custom Role Permission Map
 * Fine-grained page permissions for custom roles.
 * SYSTEM_ADMIN always has full access regardless of this map.
 * Applies only to MEMBER-base users with a custom_role_id.
 *
 * Implication rules:
 *   missions_manage   → implies missions_view
 *   complaints_manage → implies complaints_view
 *   citizens_manage   → implies citizens_view
 *   members_manage → implies members_view
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

/**
 * Returns the full permission map grouped by section.
 * Each entry: ['slug' => string, 'label' => string, 'icon' => string, 'description' => string]
 */
function getPermissionMap(): array {
    return [
        _t('Operations', 'Επιχειρήσεις') => [
            ['slug' => 'ops_dashboard',      'label' => _t('Live Operations', 'Live Επιχειρησιακό'),                   'icon' => 'bi-broadcast',        'description' => _t('Live view of rides, members, SOS, and incident management', 'Ζωντανή προβολή δράσεων, μελών, SOS και διαχείριση συμβάντων')],
            ['slug' => 'attendance_manage',  'label' => _t('Ride Attendance', 'Παρουσιολόγιο Δράσης'),                'icon' => 'bi-clipboard-check',  'description' => _t('Record member attendance', 'Καταγραφή παρουσιών μελών')],
        ],
        _t('Rides & Events', 'Δράσεις') => [
            ['slug' => 'missions_view',      'label' => _t('View All Rides', 'Προβολή Δράσεων (όλες)'),               'icon' => 'bi-eye',              'description' => _t('View draft, closed & completed rides', 'Βλέπει πρόχειρες, κλειστές & ολοκληρωμένες')],
            ['slug' => 'missions_manage',    'label' => _t('Manage Rides', 'Διαχείριση Δράσεων'),                   'icon' => 'bi-flag',             'description' => _t('Create, edit, change status, and delete rides', 'Δημιουργία, επεξεργασία, αλλαγή κατάστασης, διαγραφή δράσεων')],
            ['slug' => 'shifts_manage',      'label' => _t('Manage Participation Rounds', 'Διαχείριση Κύκλων Συμμετοχών'),           'icon' => 'bi-clock',            'description' => _t('Create participation rounds, approve/reject participations', 'Δημιουργία Κύκλων Συμμετοχών, έγκριση/απόρριψη συμμετοχών')],
            ['slug' => 'tasks_manage',       'label' => _t('Manage Tasks', 'Διαχείριση Εργασιών'),                 'icon' => 'bi-list-task',        'description' => _t('Create & assign tasks', 'Δημιουργία & ανάθεση εργασιών')],
        ],
        _t('Members', 'Μέλη') => [
            ['slug' => 'members_view',    'label' => _t('View Member Profiles', 'Προβολή Προφίλ Μελών'),                'icon' => 'bi-person-badge',     'description' => _t('Read profiles & documents', 'Ανάγνωση προφίλ & εγγράφων')],
            ['slug' => 'members_manage',  'label' => _t('Manage Members', 'Διαχείριση Μελών'),                    'icon' => 'bi-people',           'description' => _t('Full member list, create, and edit members', 'Πλήρης λίστα, δημιουργία, επεξεργασία μελών')],
            ['slug' => 'inactive_members','label' => _t('Inactive Members', 'Ανενεργά Μέλη'),                       'icon' => 'bi-person-x',         'description' => _t('View & reactivate inactive members', 'Προβολή & ενεργοποίηση ανενεργών μελών')],
            ['slug' => 'complaints_view',    'label' => _t('Complaints (View)', 'Παράπονα (Προβολή)'),                  'icon' => 'bi-chat-left-dots',   'description' => _t('View complaints', 'Βλέπει παράπονα')],
            ['slug' => 'complaints_manage',  'label' => _t('Complaints (Manage)', 'Παράπονα (Διαχείριση)'),               'icon' => 'bi-chat-left-text',   'description' => _t('Change status, assign, and reply to complaints', 'Αλλαγή κατάστασης, ανάθεση, απάντηση σε παράπονα')],
            ['slug' => 'certificates_manage','label' => _t('Member Certificates', 'Πιστοποιητικά Μελών'),                'icon' => 'bi-patch-check',      'description' => _t('Manage member certificates', 'Διαχείριση πιστοποιητικών μελών')],
        ],
        _t('Subscriptions', 'Συνδρομές') => [
            ['slug' => 'citizens_view',      'label' => _t('Subscriptions (View)', 'Συνδρομές (Προβολή)'),                 'icon' => 'bi-person-vcard',     'description' => _t('Subscription list', 'Λίστα συνδρομών')],
            ['slug' => 'citizens_manage',    'label' => _t('Subscriptions (Manage)', 'Συνδρομές (Διαχείριση)'),              'icon' => 'bi-file-earmark-medical', 'description' => _t('Subscription expirations & subscription types', 'Λήξεις συνδρομών & τύποι συνδρομών')],
        ],
        _t('Settings', 'Ρυθμίσεις') => [
            ['slug' => 'positions_manage',   'label' => _t('Member Roles', 'Ρόλοι Μελών'),                        'icon' => 'bi-person-badge',     'description' => _t('Manage member roles within the club', 'Διαχείριση ρόλων μελών εντός της λέσχης')],
            ['slug' => 'inventory_manage',   'label' => _t('Inventory', 'Απόθεμα'),                            'icon' => 'bi-box-seam',         'description' => _t('Manage inventory and notes', 'Διαχείριση αποθέματος και σημειώσεων')],
            ['slug' => 'skills_manage',      'label' => _t('Skills', 'Δεξιότητες'),                         'icon' => 'bi-lightning-charge', 'description' => _t('Manage member skills', 'Διαχείριση δεξιοτήτων μελών')],
        ],
        _t('Training', 'Εκπαίδευση') => [
            ['slug' => 'training_view',      'label' => _t('Training (View)', 'Εκπαίδευση (Προβολή)'),               'icon' => 'bi-book',             'description' => _t('View training material and statistics', 'Προβολή εκπαιδευτικού υλικού και στατιστικών')],
            ['slug' => 'training_manage',    'label' => _t('Training (Manage)', 'Εκπαίδευση (Διαχείριση)'),            'icon' => 'bi-mortarboard',      'description' => _t('Create and edit exams and quizzes', 'Δημιουργία και επεξεργασία εξετάσεων και κουίζ')],
            ['slug' => 'questions_manage',   'label' => _t('Question Bank', 'Τράπεζα Ερωτήσεων'),                  'icon' => 'bi-patch-question',   'description' => _t('Manage exam and quiz questions', 'Διαχείριση ερωτήσεων εξετάσεων και κουίζ')],
        ],
    ];
}

/**
 * Returns a flat array of all permission slugs.
 */
function getAllPermissionSlugs(): array {
    $slugs = [];
    foreach (getPermissionMap() as $perms) {
        foreach ($perms as $perm) {
            $slugs[] = $perm['slug'];
        }
    }
    return $slugs;
}

/**
 * Returns slugs that are implied by another slug.
 * Key = implied slug, Value = slug(s) that grant it.
 */
function getImpliedSlugs(): array {
    return [
        'missions_view'   => 'missions_manage',
        'complaints_view' => 'complaints_manage',
        'citizens_view'   => 'citizens_manage',
        'members_view' => 'members_manage',
        'training_view' => 'training_manage',
    ];
}

/**
 * Keep only currently supported permission slugs.
 */
function filterCurrentPermissionSlugs(array $slugs): array {
    $valid = array_flip(getAllPermissionSlugs());
    $filtered = [];

    foreach ($slugs as $slug) {
        $slug = (string) $slug;
        if (isset($valid[$slug]) && !in_array($slug, $filtered, true)) {
            $filtered[] = $slug;
        }
    }

    return $filtered;
}

/**
 * Adds implied view permissions to a direct permission list.
 */
function expandPermissionSlugs(array $directSlugs): array {
    $effective = filterCurrentPermissionSlugs($directSlugs);
    $directSet = array_flip($effective);

    foreach (getImpliedSlugs() as $impliedSlug => $grantingSlugs) {
        foreach ((array) $grantingSlugs as $grantingSlug) {
            if (isset($directSet[$grantingSlug]) && !in_array($impliedSlug, $effective, true)) {
                $effective[] = $impliedSlug;
                break;
            }
        }
    }

    return filterCurrentPermissionSlugs($effective);
}
