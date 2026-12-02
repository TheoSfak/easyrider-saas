<?php
/**
 * Import Helper Functions
 * CSV import utilities for members — all fields
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

/**
 * Parse CSV file with UTF-8 BOM support.
 * Returns associative rows keyed by header names.
 */
function parseCsvFile($filePath) {
    $rows = [];
    $handle = fopen($filePath, 'r');

    if ($handle === false) {
        return ['success' => false, 'error' => _t('Unable to read file.', 'Αδυναμία ανάγνωσης αρχείου.')];
    }

    // Strip UTF-8 BOM
    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    // Auto-detect delimiter: read first line, count tabs vs commas
    $firstLine = fgets($handle);
    if ($firstLine === false) {
        fclose($handle);
        return ['success' => false, 'error' => _t('The file does not contain headers.', 'Το αρχείο δεν περιέχει headers.')];
    }
    $delimiter = substr_count($firstLine, "\t") >= substr_count($firstLine, ',') ? "\t" : ',';
    // Rewind to re-parse headers properly through fgetcsv
    $pos = ftell($handle) - strlen($firstLine);
    // Seek back to start of first line (after BOM)
    fseek($handle, $pos);

    $headers = fgetcsv($handle, 0, $delimiter);
    if ($headers === false) {
        fclose($handle);
        return ['success' => false, 'error' => _t('The file does not contain headers.', 'Το αρχείο δεν περιέχει headers.')];
    }

    // Strip stray quotes and whitespace from header names
    $headers = array_map(fn($h) => trim(trim($h), '"'), $headers);

    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (count($row) === count($headers)) {
            $rows[] = array_combine($headers, $row);
        }
    }

    fclose($handle);
    return ['success' => true, 'headers' => $headers, 'rows' => $rows];
}

/** Convert Ναι/Όχι / 1/0 / yes/no → int */
function _csvBool($v): int {
    $v = mb_strtolower(trim((string)$v));
    return in_array($v, ['ναι', 'yes', '1', 'true']) ? 1 : 0;
}

/** Get optional column value from import row (supports single key or alias list), returns trimmed string or null */
function _col(array $row, string|array $keys): ?string {
    foreach ((array)$keys as $key) {
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') {
            return trim((string)$row[$key]);
        }
    }
    return null;
}

/** Get boolean column value from import row using alias list */
function _colBool(array $row, array $keys, int $default = 0): int {
    foreach ($keys as $key) {
        if (isset($row[$key])) {
            return _csvBool($row[$key]);
        }
    }
    return $default;
}

/** Get preview field from CSV row regardless of English or Greek headers */
function importPreviewField(array $row, string $field): string {
    $map = [
        'name'          => ['Name', 'Όνομα'],
        'email'         => ['Email'],
        'phone'         => ['Phone', 'Τηλέφωνο'],
        'department_id' => ['Department ID', 'Chapter ID', 'Τμήμα ID'],
        'role'          => ['Role', 'Ρόλος'],
        'member_type'   => ['Member Type', 'Τύπος Μέλους', 'Τύπος Εθελοντή'],
        'id_card'       => ['ID Card', 'Ταυτότητα'],
        'city'          => ['City', 'Πόλη'],
    ];
    return _col($row, $map[$field] ?? [$field]) ?? '';
}

/**
 * Validate one CSV row.
 * Required columns: Name/Όνομα, Email, Department ID/Τμήμα ID, Role/Ρόλος
 */
function validateMemberData(array $row, int $rowNumber): array {
    $errors = [];
    $validRoles = [ROLE_MEMBER, ROLE_SYSTEM_ADMIN];
    $validTypes = ['VOLUNTEER', 'TRAINEE_RESCUER', 'RESCUER'];

    $name = _col($row, ['Name', 'Όνομα']);
    if (empty($name)) {
        $errors[] = _t("Row $rowNumber: Name is required.", "Γραμμή $rowNumber: Το όνομα είναι υποχρεωτικό.");
    }

    $email = _col($row, ['Email']) ?? '';
    if (empty($email)) {
        $errors[] = _t("Row $rowNumber: Email is required.", "Γραμμή $rowNumber: Το email είναι υποχρεωτικό.");
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = _t("Row $rowNumber: Invalid email ($email).", "Γραμμή $rowNumber: Μη έγκυρο email ($email).");
    }

    $phone = _col($row, ['Phone', 'Τηλέφωνο']);
    if ($phone !== null) {
        $phoneClean = preg_replace('/[\s\-\.]+/', '', $phone);
        if (!preg_match('/^\d{10}$/', $phoneClean)) {
            $errors[] = _t(
                "Row $rowNumber: Field 'Phone' — invalid value '$phone' (must be 10 digits, with or without spaces).",
                "Γραμμή $rowNumber: Πεδίο 'Τηλέφωνο' — μη έγκυρη τιμή '$phone' (πρέπει να είναι 10 ψηφία, με ή χωρίς κενά)."
            );
        }
    }

    $deptId = _col($row, ['Department ID', 'Chapter ID', 'Τμήμα ID']) ?? '';
    if (empty($deptId) || !is_numeric($deptId)) {
        $errors[] = _t(
            "Row $rowNumber: Field 'Department ID' — numeric department ID required (value: '$deptId').",
            "Γραμμή $rowNumber: Πεδίο 'Τμήμα ID' — απαιτείται αριθμητικό ID τμήματος (τιμή: '$deptId')."
        );
    } else {
        $dept = dbFetchOne("SELECT id FROM departments WHERE id = ?", [(int)$deptId]);
        if (!$dept) {
            $errors[] = _t(
                "Row $rowNumber: Field 'Department ID' — department with ID $deptId not found.",
                "Γραμμή $rowNumber: Πεδίο 'Τμήμα ID' — δεν βρέθηκε τμήμα με ID $deptId."
            );
        }
    }

    $role = _col($row, ['Role', 'Ρόλος']) ?? '';
    // CSVs expose the current product label, while existing databases retain
    // the legacy enum value behind ROLE_MEMBER for compatibility.
    if ($role === 'MEMBER') {
        $role = ROLE_MEMBER;
    }
    if (empty($role)) {
        $errors[] = _t("Row $rowNumber: Field 'Role' — required.", "Γραμμή $rowNumber: Πεδίο 'Ρόλος' — υποχρεωτικό.");
    } elseif (!in_array($role, $validRoles)) {
        $errors[] = _t(
            "Row $rowNumber: Field 'Role' — invalid value '$role'. Allowed: " . implode(', ', $validRoles),
            "Γραμμή $rowNumber: Πεδίο 'Ρόλος' — μη έγκυρη τιμή '$role'. Επιτρεπτοί: " . implode(', ', $validRoles)
        );
    }

    $vtype = _col($row, ['Member Type', 'Τύπος Μέλους', 'Τύπος Εθελοντή']);
    if ($vtype === 'MEMBER') {
        $vtype = ROLE_MEMBER;
    }
    if ($vtype !== null && $vtype !== '0' && !in_array($vtype, $validTypes)) {
        $errors[] = _t(
            "Row $rowNumber: Field 'Member Type' — invalid value '$vtype'. Allowed: " . implode(', ', $validTypes),
            "Γραμμή $rowNumber: Πεδίο 'Τύπος Μέλους' — μη έγκυρη τιμή '$vtype'. Επιτρεπτοί: " . implode(', ', $validTypes)
        );
    }

    return $errors;
}

/**
 * Import members from CSV rows.
 * Inserts into users + member_profiles.
 */
function importMembersFromCsv(array $rows, bool $dryRun = false): array {
    $results = ['success' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => [], 'passwords' => []];

    foreach ($rows as $index => $row) {
        $rowNumber = $index + 2;

        $errors = validateMemberData($row, $rowNumber);
        if (!empty($errors)) {
            $results['failed']++;
            $results['errors'] = array_merge($results['errors'], $errors);
            continue;
        }

        if ($dryRun) {
            $results['success']++;
            continue;
        }

        // Skip silently if email already exists
        $email = _col($row, ['Email']) ?? '';
        $existing = dbFetchOne("SELECT id FROM users WHERE email = ?", [$email]);
        if ($existing) {
            $results['skipped']++;
            continue;
        }

        $password       = substr(md5(uniqid(rand(), true)), 0, 10);
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // ── users row ──
        $name             = _col($row, ['Name', 'Όνομα']) ?? '';
        $phone            = _col($row, ['Phone', 'Τηλέφωνο']);
        if ($phone !== null) $phone = preg_replace('/[\s\-\.]+/', '', $phone);
        $deptId           = (int) (_col($row, ['Department ID', 'Chapter ID', 'Τμήμα ID']) ?? 0);
        $role             = _col($row, ['Role', 'Ρόλος']) ?? '';
        if ($role === 'MEMBER') $role = ROLE_MEMBER;
        $rawType          = _col($row, ['Member Type', 'Τύπος Μέλους', 'Τύπος Εθελοντή']);
        if ($rawType === 'MEMBER') $rawType = ROLE_MEMBER;
        $memberType    = ($rawType && $rawType !== '0') ? $rawType : 'VOLUNTEER';
        $idCard           = _col($row, ['ID Card', 'Ταυτότητα']);
        $afm              = _col($row, ['Tax ID', 'AFM', 'ΑΦΜ']);
        $amka             = _col($row, ['AMKA', 'ΑΜΚΑ']);
        $drivingLicense   = _col($row, ['Driving License', 'Δίπλωμα Οδήγησης']);
        $vehiclePlate     = _col($row, ['Vehicle Plate', 'Πινακίδα Οχήματος']);
        $clubRegistryNumber = _col($row, ['Club Registry No.', 'Αρ. Μητρώου Λέσχης']);

        // ── member_profiles row ──
        $address              = _col($row, ['Address', 'Διεύθυνση']);
        $city                 = _col($row, ['City', 'Πόλη']);
        $postalCode           = _col($row, ['Postal Code', 'ZIP', 'ΤΚ']);
        $emergencyName        = _col($row, ['Emergency Contact', 'Επαφή Έκτακτης Ανάγκης']);
        $emergencyPhone       = _col($row, ['Emergency Phone', 'Τηλ. Επαφής Έκτακτης']);
        $bloodType            = _col($row, ['Blood Type', 'Ομάδα Αίματος']);
        $bio                  = _col($row, ['Bio', 'Βιογραφικό']);
        $medicalNotes         = _col($row, ['Medical Notes', 'Ιατρικές Σημειώσεις']);
        $availWeekdays        = _colBool($row, ['Avail. Weekdays', 'Διαθ. Καθημερινές'], 1);
        $availWeekends        = _colBool($row, ['Avail. Weekends', 'Διαθ. Σαββ/κα'], 1);
        $availNights          = _colBool($row, ['Avail. Nights', 'Διαθ. Βράδια'], 0);
        $hasDrivingLicense    = _colBool($row, ['Has Driving License', 'Έχει Δίπλωμα Οδήγησης'], 0);
        $hasFirstAid          = _colBool($row, ['Has First Aid', 'Έχει Πρώτες Βοήθειες'], 0);

        try {
            $userId = dbInsert(
                "INSERT INTO users
                    (name, email, phone, password, role, member_type, department_id,
                     id_card, afm, amka, driving_license, vehicle_plate,
                     club_registry_number,
                     is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())",
                [$name, $email, $phone, $hashedPassword, $role, $memberType, $deptId,
                 $idCard, $afm, $amka, $drivingLicense, $vehiclePlate,
                 $clubRegistryNumber]
            );

            if ($userId) {
                // Create member_profiles record only if any profile field present
                $hasProfile = ($address || $city || $postalCode || $emergencyName ||
                               $emergencyPhone || $bloodType || $bio || $medicalNotes);
                if ($hasProfile) {
                    dbInsert(
                        "INSERT INTO member_profiles
                            (user_id, address, city, postal_code,
                             emergency_contact_name, emergency_contact_phone,
                             blood_type, bio, medical_notes,
                             available_weekdays, available_weekends, available_nights,
                             has_driving_license, has_first_aid,
                             created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                        [$userId, $address, $city, $postalCode,
                         $emergencyName, $emergencyPhone,
                         $bloodType, $bio, $medicalNotes,
                         $availWeekdays, $availWeekends, $availNights,
                         $hasDrivingLicense, $hasFirstAid]
                    );
                }

                $results['success']++;
                $results['passwords'][] = ['email' => $email, 'password' => $password];
            } else {
                $results['failed']++;
                $results['errors'][] = _t("Row $rowNumber: Import failed.", "Γραμμή $rowNumber: Αποτυχία εισαγωγής.");
            }
        } catch (Exception $e) {
            $results['failed']++;
            $results['errors'][] = _t("Row $rowNumber: ", "Γραμμή $rowNumber: ") . $e->getMessage();
        }
    }

    return $results;
}
