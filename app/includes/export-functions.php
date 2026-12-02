<?php
/**
 * Export Helper Functions
 * CSV export utilities for missions, members, participations, and statistics
 */

// Prevent direct access
if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

/**
 * Export missions to CSV
 */
function exportMissionsToCsv($filters = []) {
    $where = ['m.deleted_at IS NULL'];
    $params = [];
    
    if (!empty($filters['status'])) {
        $where[] = 'm.status = ?';
        $params[] = $filters['status'];
    }
    
    if (!empty($filters['department_id'])) {
        $where[] = 'm.department_id = ?';
        $params[] = $filters['department_id'];
    }
    
    if (!empty($filters['mission_type'])) {
        $where[] = 'm.mission_type_id = ?';
        $params[] = (int) $filters['mission_type'];
    }
    
    if (!empty($filters['search'])) {
        $where[] = '(m.title LIKE ? OR m.description LIKE ? OR m.location LIKE ?)';
        $term = '%' . dbEscape($filters['search']) . '%';
        $params = array_merge($params, [$term, $term, $term]);
    }
    
    if (!empty($filters['start_date'])) {
        $where[] = 'm.start_datetime >= ?';
        $params[] = $filters['start_date'] . ' 00:00:00';
    }
    
    if (!empty($filters['end_date'])) {
        $where[] = 'm.end_datetime <= ?';
        $params[] = $filters['end_date'] . ' 23:59:59';
    }
    
    $sql = "SELECT 
                m.id,
                m.title,
                m.description,
                mt.name AS type_name,
                d.name AS department,
                m.location,
                m.start_datetime,
                m.end_datetime,
                m.status,
                u.name AS responsible_name,
                m.created_at,
                (SELECT COUNT(*) FROM shifts WHERE mission_id = m.id) AS shift_count,
                (SELECT COUNT(*) FROM shifts s JOIN participation_requests pr ON pr.shift_id = s.id
                 WHERE s.mission_id = m.id AND pr.status = 'APPROVED') AS member_count
            FROM missions m
            LEFT JOIN departments d ON m.department_id = d.id
            LEFT JOIN mission_types mt ON m.mission_type_id = mt.id
            LEFT JOIN users u ON m.responsible_user_id = u.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY m.start_datetime DESC";
    
    $missions = dbFetchAll($sql, $params);
    
    // Clean output buffer before sending CSV
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="missions_' . date('Y-m-d_His') . '.csv"');
    
    // Open output stream
    $output = fopen('php://output', 'w');
    
    // UTF-8 BOM for Greek characters
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // CSV headers
    fputcsv($output, [
        'ID',
        _t('Title', 'Τίτλος'),
        _t('Description', 'Περιγραφή'),
        _t('Type', 'Τύπος'),
        _t('Department', 'Τμήμα'),
        _t('Location', 'Τοποθεσία'),
        _t('Start', 'Έναρξη'),
        _t('End', 'Λήξη'),
        _t('Status', 'Κατάσταση'),
        _t('Responsible', 'Υπεύθυνος'),
        _t('Shifts', 'Κύκλοι Συμμετοχών'),
        _t('Approved Members', 'Εγκεκριμένα Μέλη'),
        _t('Created', 'Δημιουργήθηκε'),
    ]);
    
    // Data rows
    foreach ($missions as $mission) {
        fputcsv($output, [
            $mission['id'],
            $mission['title'],
            $mission['description'],
            $mission['type_name'] ?? '',
            $mission['department'],
            $mission['location'],
            formatDateTime($mission['start_datetime']),
            formatDateTime($mission['end_datetime']),
            $GLOBALS['STATUS_LABELS'][$mission['status']] ?? $mission['status'],
            $mission['responsible_name'] ?? '',
            $mission['shift_count'],
            $mission['member_count'],
            formatDateTime($mission['created_at'])
        ]);
    }
    
    fclose($output);
    exit;
}

/**
 * Export members to CSV (all fields incl. member_profiles)
 */
function exportMembersToCsv($filters = []) {
    $where = ['u.is_active = 1'];
    $params = [];

    if (!empty($filters['role'])) {
        $where[] = 'u.role = ?';
        $params[] = $filters['role'];
    }
    if (!empty($filters['department_id'])) {
        $where[] = 'u.department_id = ?';
        $params[] = $filters['department_id'];
    }

    $sql = "SELECT
                u.id,
                u.name,
                u.email,
                u.phone,
                u.id_card,
                u.afm,
                u.amka,
                u.driving_license,
                u.vehicle_plate,
                u.club_registry_number,
                u.role,
                u.member_type,
                u.is_active,
                u.total_points,
                vp.address,
                vp.city,
                vp.postal_code,
                vp.emergency_contact_name,
                vp.emergency_contact_phone,
                vp.blood_type,
                vp.bio,
                vp.medical_notes,
                vp.available_weekdays,
                vp.available_weekends,
                vp.available_nights,
                vp.has_driving_license,
                vp.has_first_aid
            FROM users u
            LEFT JOIN member_profiles vp ON vp.user_id = u.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY LOWER(TRIM(SUBSTRING_INDEX(TRIM(u.name), ' ', 1))) ASC, LOWER(TRIM(u.name)) ASC, u.id ASC";

    $members = dbFetchAll($sql, $params);

    if (ob_get_level()) ob_end_clean();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="members_' . date('Y-m-d_His') . '.csv"');

    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

    $roleLabels = [
        ROLE_SYSTEM_ADMIN    => 'SYSTEM_ADMIN',
        ROLE_DEPARTMENT_ADMIN => 'DEPARTMENT_ADMIN',
        ROLE_SHIFT_LEADER    => 'SHIFT_LEADER',
        ROLE_MEMBER       => 'VOLUNTEER',
    ];
    $vtypes = ['VOLUNTEER' => 'VOLUNTEER', 'TRAINEE_RESCUER' => 'TRAINEE_RESCUER', 'RESCUER' => 'RESCUER'];

    fputcsv($out, [
        'ID',
        _t('Name', 'Όνομα'),
        'Email',
        _t('Phone', 'Τηλέφωνο'),
        _t('ID Card', 'Ταυτότητα'),
        _t('Tax ID', 'ΑΦΜ'),
        _t('AMKA', 'ΑΜΚΑ'),
        _t('Driving License', 'Δίπλωμα Οδήγησης'),
        _t('Vehicle Plate', 'Πινακίδα Οχήματος'),
        _t('Club Registry No.', 'Αρ. Μητρώου Λέσχης'),
        _t('Role', 'Ρόλος'),
        _t('Member Type', 'Τύπος Μέλους'),
        _t('Active', 'Ενεργός'),
        _t('Points', 'Πόντοι'),
        _t('Address', 'Διεύθυνση'),
        _t('City', 'Πόλη'),
        _t('Postal Code', 'ΤΚ'),
        _t('Emergency Contact', 'Επαφή Έκτακτης Ανάγκης'),
        _t('Emergency Phone', 'Τηλ. Επαφής Έκτακτης'),
        _t('Blood Type', 'Ομάδα Αίματος'),
        _t('Bio', 'Βιογραφικό'),
        _t('Medical Notes', 'Ιατρικές Σημειώσεις'),
        _t('Avail. Weekdays', 'Διαθ. Καθημερινές'),
        _t('Avail. Weekends', 'Διαθ. Σαββ/κα'),
        _t('Avail. Nights', 'Διαθ. Βράδια'),
        _t('Has Driving License', 'Έχει Δίπλωμα Οδήγησης'),
        _t('Has First Aid', 'Έχει Πρώτες Βοήθειες'),
    ]);

    $yn = fn($v) => $v ? _t('Yes', 'Ναι') : _t('No', 'Όχι');

    foreach ($members as $v) {
        fputcsv($out, [
            $v['id'],
            $v['name'],
            $v['email'],
            $v['phone'],
            $v['id_card'],
            $v['afm'],
            $v['amka'],
            $v['driving_license'],
            $v['vehicle_plate'],
            $v['club_registry_number'],
            $roleLabels[$v['role']] ?? $v['role'],
            $v['member_type'] ?? 'VOLUNTEER',
            $yn($v['is_active']),
            $v['total_points'],
            $v['address'],
            $v['city'],
            $v['postal_code'],
            $v['emergency_contact_name'],
            $v['emergency_contact_phone'],
            $v['blood_type'],
            $v['bio'],
            $v['medical_notes'],
            $yn($v['available_weekdays']),
            $yn($v['available_weekends']),
            $yn($v['available_nights']),
            $yn($v['has_driving_license']),
            $yn($v['has_first_aid']),
        ]);
    }

    fclose($out);
    exit;
}


/**
 * Export participations to CSV
 */
function exportParticipationsToCsv($filters = []) {
    $where = ['1=1'];
    $params = [];
    
    if (!empty($filters['status'])) {
        $where[] = 'pr.status = ?';
        $params[] = $filters['status'];
    }
    
    if (!empty($filters['mission_id'])) {
        $where[] = 's.mission_id = ?';
        $params[] = $filters['mission_id'];
    }
    
    if (!empty($filters['member_id'])) {
        $where[] = 'pr.member_id = ?';
        $params[] = $filters['member_id'];
    }
    
    if (!empty($filters['department_id'])) {
        $where[] = 'm.department_id = ?';
        $params[] = $filters['department_id'];
    }
    
    $sql = "SELECT 
                pr.id,
                u.name AS member_name,
                u.email AS member_email,
                m.title AS mission_title,
                s.start_time,
                s.end_time,
                pr.status,
                pr.attended,
                pr.actual_hours,
                pr.notes,
                pr.admin_notes,
                pr.created_at
            FROM participation_requests pr
            INNER JOIN users u ON pr.member_id = u.id
            INNER JOIN shifts s ON pr.shift_id = s.id
            INNER JOIN missions m ON s.mission_id = m.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY pr.created_at DESC";
    
    $participations = dbFetchAll($sql, $params);
    
    // Clean output buffer
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="participations_' . date('Y-m-d_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, [
        'ID',
        _t('Member', 'Μέλος'),
        'Email',
        _t('Ride', 'Αποστολή'),
        _t('Shift Start', 'Έναρξη Κύκλου Συμμετοχών'),
        _t('Shift End', 'Λήξη Κύκλου Συμμετοχών'),
        _t('Status', 'Κατάσταση'),
        _t('Attended', 'Παρουσία'),
        _t('Hours', 'Ώρες'),
        _t('Member Notes', 'Σημειώσεις Μέλους'),
        _t('Admin Notes', 'Σημειώσεις Admin'),
        _t('Applied', 'Αίτηση'),
    ]);
    
    foreach ($participations as $p) {
        fputcsv($output, [
            $p['id'],
            $p['member_name'],
            $p['member_email'],
            $p['mission_title'],
            formatDateTime($p['start_time']),
            formatDateTime($p['end_time']),
            $GLOBALS['PARTICIPATION_LABELS'][$p['status']] ?? $p['status'],
            $p['attended'] ? _t('Yes', 'Ναι') : _t('No', 'Όχι'),
            $p['actual_hours'] ?? '-',
            $p['notes'] ?? '',
            $p['admin_notes'] ?? '',
            formatDateTime($p['created_at'])
        ]);
    }
    
    fclose($output);
    exit;
}

/**
 * Export statistics to CSV
 */
function exportStatisticsToCsv($period = 'monthly', $deptId = null) {
    $deptWhere = '';
    $deptParams = [];
    if ($deptId) {
        $deptWhere = ' AND m.department_id = ?';
        $deptParams = [$deptId];
    }
    if ($period === 'monthly') {
        $sql = "SELECT 
                    DATE_FORMAT(m.start_datetime, '%Y-%m') AS period,
                    DATE_FORMAT(m.start_datetime, '%M %Y') AS period_label,
                    COUNT(DISTINCT m.id) AS total_missions,
                    COUNT(DISTINCT pr.id) AS total_participations,
                    COUNT(DISTINCT CASE WHEN pr.attended = 1 THEN pr.id END) AS attended_count,
                    SUM(pr.actual_hours) AS total_hours,
                    COUNT(DISTINCT pr.member_id) AS unique_members
                FROM missions m
                LEFT JOIN shifts s ON m.id = s.mission_id
                LEFT JOIN participation_requests pr ON s.id = pr.shift_id AND pr.status = '" . PARTICIPATION_APPROVED . "'
                WHERE m.start_datetime >= DATE_SUB(NOW(), INTERVAL 12 MONTH)" . $deptWhere . "
                GROUP BY DATE_FORMAT(m.start_datetime, '%Y-%m')
                ORDER BY period DESC";
    } else {
        $sql = "SELECT 
                    YEAR(m.start_datetime) AS period,
                    YEAR(m.start_datetime) AS period_label,
                    COUNT(DISTINCT m.id) AS total_missions,
                    COUNT(DISTINCT pr.id) AS total_participations,
                    COUNT(DISTINCT CASE WHEN pr.attended = 1 THEN pr.id END) AS attended_count,
                    SUM(pr.actual_hours) AS total_hours,
                    COUNT(DISTINCT pr.member_id) AS unique_members
                FROM missions m
                LEFT JOIN shifts s ON m.id = s.mission_id
                LEFT JOIN participation_requests pr ON s.id = pr.shift_id AND pr.status = '" . PARTICIPATION_APPROVED . "'
                WHERE 1=1" . $deptWhere . "
                GROUP BY YEAR(m.start_datetime)
                ORDER BY period DESC";
    }
    
    $stats = dbFetchAll($sql, $deptParams);
    
    // Clean output buffer
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="statistics_' . date('Y-m-d_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, [
        _t('Period', 'Περίοδος'),
        _t('Rides', 'Αποστολές'),
        _t('Participations', 'Συμμετοχές'),
        _t('Attendances', 'Παρουσίες'),
        _t('Hours', 'Ώρες'),
        _t('Unique Members', 'Μοναδικά Μέλη'),
    ]);
    
    foreach ($stats as $stat) {
        fputcsv($output, [
            $stat['period_label'],
            $stat['total_missions'],
            $stat['total_participations'],
            $stat['attended_count'],
            $stat['total_hours'] ?? 0,
            $stat['unique_members']
        ]);
    }
    
    fclose($output);
    exit;
}
