<?php
/**
 * EasyRide - Auto-Migration Engine
 *
 * Production deploys via Hostinger's native Git auto-deploy (a raw `git
 * pull` on every push to `main`) — confirmed in production, not just
 * assumed. That mechanism copies files but has no idea about the database,
 * so this file's job is narrow: notice that the code's DB_SCHEMA_VERSION
 * moved forward and apply the matching migrations, automatically, on the
 * very next ordinary request after any deploy.
 *
 * Called from bootstrap.php's schema-version-cache check (one cheap file
 * read on the common path — see SCHEMA_VERSION_CACHE_FILE below) and from
 * the CLI runner (scripts/maintenance/migrate.php), serialised against each
 * other via the same named DB lock.
 *
 * This used to also be the shared engine behind an admin "Ενημέρωση Τώρα"
 * button (update.php) and a GitHub release-webhook receiver
 * (deploy-webhook.php) that downloaded and applied release zips directly —
 * both were removed once Hostinger's native Git deploy was confirmed to be
 * what actually ships code to production, making that whole download/
 * backup/extract/apply/restore pipeline redundant. Only the migration-
 * running half survives here; if a from-scratch self-update mechanism is
 * ever needed again, it's recoverable from git history (search for
 * `createBackup`/`downloadUpdate`/`applyUpdate` in this file's past
 * revisions) rather than being re-invented.
 *
 * Pure engine — no session, no HTML, no $_POST handling. All paths are
 * resolved from EASYRIDE_APP_ROOT rather than bare __DIR__, since __DIR__
 * here resolves to includes/, not the application root.
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

if (!defined('EASYRIDE_APP_ROOT')) {
    define('EASYRIDE_APP_ROOT', dirname(__DIR__));
}

// ============================================================
// Configuration
// ============================================================
if (!defined('UPDATE_LOG_FILE')) {
    define('UPDATE_LOG_FILE', EASYRIDE_APP_ROOT . '/update.log');
}
// Records the DB_SCHEMA_VERSION that was last confirmed applied to the
// database. bootstrap.php compares this (one cheap file read) against the
// currently-loaded DB_SCHEMA_VERSION constant on every request; a mismatch
// — which happens exactly once, on the first request after ANY deploy
// mechanism updates the files, whether that's a raw `git pull` such as
// Hostinger's native Git feature, or even a manual FTP upload — triggers
// the real migration check. Lives under logs/ so it inherits that
// directory's deny-all .htaccess.
if (!defined('SCHEMA_VERSION_CACHE_FILE')) {
    define('SCHEMA_VERSION_CACHE_FILE', EASYRIDE_APP_ROOT . '/logs/.schema-version-checked');
}

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
set_time_limit(300); // 5 minutes max; callers may raise this further

// ============================================================
// Helper Functions
// ============================================================

function updateLog($message, $type = 'info') {
    $timestamp = date('Y-m-d H:i:s');
    $logLine = "[{$timestamp}] [{$type}] {$message}\n";
    file_put_contents(UPDATE_LOG_FILE, $logLine, FILE_APPEND);
    return $logLine;
}

function runMigrations() {
    updateLog(function_exists('_t') ? _t('Running database migrations...', 'Εκτέλεση database migrations...') : 'Running database migrations...');

    $migrationsDir = EASYRIDE_APP_ROOT . '/sql/migrations';
    $executed = 0;
    $errors = [];

    if (!is_dir($migrationsDir)) {
        updateLog(function_exists('_t') ? _t('Migrations folder not found', 'Δεν βρέθηκε φάκελος migrations') : 'Migrations folder not found');
        return ['executed' => 0, 'errors' => []];
    }

    // Ensure migrations table exists
    dbExecute("CREATE TABLE IF NOT EXISTS migrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(255) NOT NULL,
        executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY (migration)
    )");

    // Get executed migrations
    $executedMigrations = [];
    $rows = dbFetchAll("SELECT migration FROM migrations");
    foreach ($rows as $row) {
        $executedMigrations[] = $row['migration'];
    }

    // Get migration files
    $files = glob($migrationsDir . '/*.sql');
    sort($files);

    foreach ($files as $file) {
        $migrationName = basename($file);

        if (in_array($migrationName, $executedMigrations)) {
            continue;
        }

        updateLog((function_exists('_t') ? _t('Running migration: ', 'Εκτέλεση migration: ') : 'Running migration: ') . $migrationName);

        try {
            $sql = file_get_contents($file);

            // Parse special directives BEFORE stripping comments
            // -- mkdir: relative/path  → creates directory relative to app root
            foreach (explode("\n", $sql) as $line) {
                if (preg_match('/^--\s*mkdir:\s*(.+)$/i', trim($line), $m)) {
                    $dirPath = EASYRIDE_APP_ROOT . '/' . trim($m[1], '/\\ ');
                    $trimmedDir = trim($m[1]);
                    if (!is_dir($dirPath)) {
                        mkdir($dirPath, 0755, true)
                            ? updateLog((function_exists('_t') ? _t('  Created folder: ', '  Δημιουργήθηκε φάκελος: ') : '  Created folder: ') . $trimmedDir)
                            : updateLog((function_exists('_t') ? _t('  Failed to create folder: ', '  Αποτυχία δημιουργίας φακέλου: ') : '  Failed to create folder: ') . $trimmedDir, 'error');
                    } else {
                        updateLog((function_exists('_t') ? _t('  Folder already exists: ', '  Φάκελος ήδη υπάρχει: ') : '  Folder already exists: ') . $trimmedDir);
                    }
                }
            }

            // Remove SQL comments (lines starting with --)
            $lines = explode("\n", $sql);
            $cleanLines = [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || strpos($trimmed, '--') === 0) {
                    continue;
                }
                $cleanLines[] = $line;
            }
            $cleanSql = implode("\n", $cleanLines);

            // Quote-aware SQL statement splitter
            // Splits on semicolons only when NOT inside quoted strings
            $allStatements = [];
            $current = '';
            $inSingleQuote = false;
            $len = strlen($cleanSql);
            for ($ci = 0; $ci < $len; $ci++) {
                $ch = $cleanSql[$ci];
                if ($ch === "'" && !$inSingleQuote) {
                    $inSingleQuote = true;
                    $current .= $ch;
                } elseif ($ch === "'" && $inSingleQuote) {
                    // Check for escaped quote ''
                    if ($ci + 1 < $len && $cleanSql[$ci + 1] === "'") {
                        $current .= "''";
                        $ci++;
                    } else {
                        $inSingleQuote = false;
                        $current .= $ch;
                    }
                } elseif ($ch === '\\' && $inSingleQuote && $ci + 1 < $len) {
                    // Backslash escape inside string
                    $current .= $ch . $cleanSql[$ci + 1];
                    $ci++;
                } elseif ($ch === ';' && !$inSingleQuote) {
                    $stmt = trim($current);
                    if (!empty($stmt)) {
                        $allStatements[] = $stmt;
                    }
                    $current = '';
                } else {
                    $current .= $ch;
                }
            }
            $stmt = trim($current);
            if (!empty($stmt)) {
                $allStatements[] = $stmt;
            }
            $stmtErrors = 0;

            foreach ($allStatements as $stmt) {
                if (!empty($stmt)) {
                    try {
                        dbExecute($stmt);
                    } catch (Exception $stmtEx) {
                        // Log per-statement error but continue with remaining statements
                        $stmtErrors++;
                        $errMsg = $stmtEx->getMessage();
                        // Ignore "already exists" type errors (column/index/table already present)
                        if (stripos($errMsg, 'Duplicate') !== false ||
                            stripos($errMsg, 'already exists') !== false) {
                            updateLog((function_exists('_t') ? _t('  Skipped (already exists): ', '  Παράλειψη (ήδη υπάρχει): ') : '  Skipped (already exists): ') . substr($stmt, 0, 80));
                        } else {
                            $errors[] = "{$migrationName}: {$errMsg}";
                            updateLog((function_exists('_t') ? _t('  Statement error: ', '  Σφάλμα statement: ') : '  Statement error: ') . $errMsg, 'error');
                        }
                    }
                }
            }

            // Mark as executed even if some statements had "already exists" errors
            dbInsert("INSERT INTO migrations (migration) VALUES (?)", [$migrationName]);
            $executed++;

        } catch (Exception $e) {
            $errors[] = "{$migrationName}: " . $e->getMessage();
            updateLog((function_exists('_t') ? _t("Migration error {$migrationName}: ", "Σφάλμα migration {$migrationName}: ") : "Migration error {$migrationName}: ") . $e->getMessage(), 'error');
        }
    }

    updateLog(function_exists('_t') ? _t("Migrations completed: {$executed} executed", "Migrations ολοκληρώθηκαν: {$executed} εκτελέστηκαν") : "Migrations completed: {$executed} executed");

    return ['executed' => $executed, 'errors' => $errors];
}

/**
 * Record that DB_SCHEMA_VERSION (the code's current target, as loaded by
 * THIS request) has been confirmed applied to the database. bootstrap.php
 * reads this back on every request — a mismatch against the live constant
 * is what triggers the real check, so this cache is what keeps that check
 * to a single cheap file read on the common path.
 */
function markSchemaVersionVerified(): void {
    $dir = dirname(SCHEMA_VERSION_CACHE_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    if (!file_exists($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    @file_put_contents(SCHEMA_VERSION_CACHE_FILE, (string) DB_SCHEMA_VERSION);
}

/**
 * Run all pending migrations (SQL files + PHP schema migrations) if the
 * stored db_schema_version is behind the code's DB_SCHEMA_VERSION.
 *
 * Called from bootstrap.php's schema-version-cache check, triggered by an
 * ordinary visitor's request after ANY deploy mechanism updates the files
 * (a raw `git pull` such as Hostinger's native Git feature, or even a
 * manual FTP upload) — $showFlash = false, since that visitor didn't do
 * anything and shouldn't see a deploy message.
 *
 * Serialised against the CLI runner (scripts/maintenance/migrate.php) via the
 * same named DB lock, and idempotent — a failed run simply retries on the
 * next visit (migrations.php's own 5-minute failure cooldown prevents
 * hammering the DB every request in the meantime).
 */
function runPendingMigrationsIfNeeded(bool $showFlash = true): void {
    $storedVersion = (int) dbFetchValue(
        "SELECT setting_value FROM settings WHERE setting_key = 'db_schema_version'"
    );
    if ($storedVersion >= DB_SCHEMA_VERSION) {
        markSchemaVersionVerified();
        return; // schema is current
    }

    $lockName = 'easyride:deployment:migrations';
    $lockAcquired = ((int) dbFetchValue('SELECT GET_LOCK(?, 0)', [$lockName])) === 1;
    if (!$lockAcquired) {
        if ($showFlash) {
            setFlash('warning', function_exists('_t')
                ? _t('Database migrations are already running in another process. Refresh the page shortly.', 'Τα database migrations εκτελούνται ήδη από άλλη διεργασία. Ανανεώστε τη σελίδα σε λίγο.')
                : 'Database migrations are already running in another process. Refresh the page shortly.');
        }
        return;
    }

    try {
        updateLog(function_exists('_t')
            ? _t('=== AUTO-RUNNING MIGRATIONS (schema ' . $storedVersion . ' → ' . DB_SCHEMA_VERSION . ') ===', '=== ΑΥΤΟΜΑΤΗ ΕΚΤΕΛΕΣΗ MIGRATIONS (schema ' . $storedVersion . ' → ' . DB_SCHEMA_VERSION . ') ===')
            : '=== AUTO-RUNNING MIGRATIONS (schema ' . $storedVersion . ' → ' . DB_SCHEMA_VERSION . ') ===');

        // 1) SQL-file migrations (sql/migrations/*.sql)
        runMigrations();

        // 2) PHP schema migrations — this request already runs the updated codebase
        require_once __DIR__ . '/migrations.php';
        runSchemaMigrations();

        $after = (int) dbFetchValue(
            "SELECT setting_value FROM settings WHERE setting_key = 'db_schema_version'"
        );
        if ($after >= DB_SCHEMA_VERSION) {
            updateLog(function_exists('_t')
                ? _t("Migrations completed automatically: schema version {$after}", "Migrations ολοκληρώθηκαν αυτόματα: schema version {$after}")
                : "Migrations completed automatically: schema version {$after}");
            markSchemaVersionVerified();
            if ($showFlash) {
                setFlash('info', function_exists('_t')
                    ? _t("Database migrations ran automatically (schema v{$after}).", "Τα database migrations εκτελέστηκαν αυτόματα (schema v{$after}).")
                    : "Database migrations ran automatically (schema v{$after}).");
            }
        } else {
            updateLog(function_exists('_t')
                ? _t('Migrations did not reach target: ' . $after . '/' . DB_SCHEMA_VERSION, 'Migrations δεν έφτασαν τον στόχο: ' . $after . '/' . DB_SCHEMA_VERSION)
                : 'Migrations did not reach target: ' . $after . '/' . DB_SCHEMA_VERSION, 'error');
            // Deliberately NOT marking verified — the mismatch stays visible
            // so the next request retries (subject to migrations.php's own
            // 5-minute failure cooldown).
            if ($showFlash) {
                setFlash('warning', function_exists('_t')
                    ? _t('Migrations reached schema v' . $after . ' (target v' . DB_SCHEMA_VERSION . '). Check the update log — they will retry automatically on the next page visit.', 'Τα migrations έφτασαν μέχρι schema v' . $after . ' (στόχος v' . DB_SCHEMA_VERSION . '). Δείτε το update log — θα επαναληφθούν αυτόματα στην επόμενη επίσκεψη της σελίδας.')
                    : 'Migrations reached schema v' . $after . ' (target v' . DB_SCHEMA_VERSION . '). Check the update log — they will retry automatically on the next page visit.');
            }
        }
    } catch (Throwable $e) {
        updateLog((function_exists('_t') ? _t('Auto-migrations failed: ', 'Αυτόματα migrations απέτυχαν: ') : 'Auto-migrations failed: ') . $e->getMessage(), 'error');
        if ($showFlash) {
            setFlash('error', function_exists('_t')
                ? _t('Automatic migration execution failed: ' . $e->getMessage() . ' — it will retry automatically on the next visit.', 'Η αυτόματη εκτέλεση migrations απέτυχε: ' . $e->getMessage() . ' — θα επαναληφθεί αυτόματα στην επόμενη επίσκεψη.')
                : 'Automatic migration execution failed: ' . $e->getMessage() . ' — it will retry automatically on the next visit.');
        }
    } finally {
        dbFetchValue('SELECT RELEASE_LOCK(?)', [$lockName]);
    }
}
