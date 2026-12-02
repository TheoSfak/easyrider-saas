<?php
/**
 * EasyRide - Database Connection
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

if (defined('DEMO_TABLE_PREFIX') && DEMO_TABLE_PREFIX !== '' && !class_exists('DemoPrefixedPDO')) {
    require_once dirname(__DIR__, 2) . '/saas/demo_manager.php';

    class DemoPrefixedPDO extends PDO {
        #[\ReturnTypeWillChange]
        public function prepare(string $query, array $options = []) {
            $rewritten = saas_demo_rewrite_sql($query, DEMO_TABLE_PREFIX);
            return parent::prepare($rewritten, $options);
        }

        #[\ReturnTypeWillChange]
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs) {
            $rewritten = saas_demo_rewrite_sql($query, DEMO_TABLE_PREFIX);
            if ($fetchMode === null) {
                return parent::query($rewritten);
            }
            return parent::query($rewritten, $fetchMode, ...$fetchModeArgs);
        }

        #[\ReturnTypeWillChange]
        public function exec(string $statement) {
            $rewritten = saas_demo_rewrite_sql($statement, DEMO_TABLE_PREFIX);
            return parent::exec($rewritten);
        }
    }
}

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
            
            $pdoClass = (defined('DEMO_TABLE_PREFIX') && DEMO_TABLE_PREFIX !== '') ? DemoPrefixedPDO::class : PDO::class;
            $this->pdo = new $pdoClass($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5, // Prevent intermittent 60s hangs on Hostinger connection pools
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . $phpTzOffset . "'"
            ]);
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
