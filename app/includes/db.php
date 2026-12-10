<?php
/**
 * EasyRide - Database Connection
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

function appTenantTablePrefix(): string {
    if (defined('TENANT_TABLE_PREFIX') && TENANT_TABLE_PREFIX !== '') {
        return (string)TENANT_TABLE_PREFIX;
    }
    if (defined('DEMO_TABLE_PREFIX') && DEMO_TABLE_PREFIX !== '') {
        return (string)DEMO_TABLE_PREFIX;
    }
    return '';
}

function appShowTenantTables(PDO $pdo): array {
    $prefix = appTenantTablePrefix();
    if ($prefix === '') {
        return $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    }
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix);
    $rows = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($escaped . '%'))->fetchAll(PDO::FETCH_COLUMN);
    $len = strlen($prefix);
    $out = [];
    foreach ($rows as $tbl) {
        $tbl = (string)$tbl;
        $out[] = str_starts_with($tbl, $prefix) ? substr($tbl, $len) : $tbl;
    }
    return $out;
}

$__activePrefix = appTenantTablePrefix();
if ($__activePrefix !== '') {
    require_once dirname(__DIR__, 2) . '/saas/demo_manager.php';
}
unset($__activePrefix);

class Database {
    private static $instance = null;
    private $pdo;
    
    private function __construct() {
        try {
            $dsn = sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=%s",
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
            );
            
            // Sync MySQL session timezone with PHP timezone
            $phpTzOffset = (new DateTime('now', new DateTimeZone(date_default_timezone_get())))->format('P');
            
            $activePrefix = appTenantTablePrefix();
            $dsnOptions = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5, // Prevent intermittent 60s hangs on Hostinger connection pools
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . $phpTzOffset . "'"
            ];
            if ($activePrefix !== '') {
                $this->pdo = new SaaSPrefixedPDO($dsn, DB_USER, DB_PASS, $dsnOptions, $activePrefix);
            } else {
                $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $dsnOptions);
            }
        } catch (PDOException $e) {
            error_log('[EasyRide] DB connection failed: ' . $e->getMessage());
            if (DEBUG_MODE) {
                die((function_exists('_t') ? _t('Connection error: ', 'Σφάλμα σύνδεσης: ') : 'Connection error: ') . $e->getMessage());
            }
            http_response_code(503);
            die(function_exists('_t') ? _t('Database connection error. Please try again shortly.', 'Σφάλμα σύνδεσης βάσης δεδομένων. Παρακαλώ δοκιμάστε ξανά σε λίγο.') : 'Database connection error. Please try again shortly.');
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->pdo;
    }
}

// Helper functions
function db() {
    return Database::getInstance()->getConnection();
}

function dbFetchAll($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function dbFetchOne($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result === false ? null : $result;
}

function dbFetchValue($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function dbExecute($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function dbInsert($sql, $params = []) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return db()->lastInsertId();
}

function dbEscape($string) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $string);
}
