<?php
/**
 * ===================================================================
 * Database Connection Manager - مدير الاتصال بقاعدة البيانات
 * ===================================================================
 * 
 * نظام إدارة قاعدة البيانات مع:
 * - Singleton pattern للاتصال الواحد
 * - Support لكل من Static وInstance methods
 * - Error handling متقدم
 * - Connection pooling
 * - Query logging في وضع التطوير
 * - متوافق مع ErrorHandler
 * 
 * @package    21ST Systems
 * @subpackage Database
 * @version    2.0
 * @author     21ST Systems Team
 * @created    2025-10-01
 * 
 * ===================================================================
 */

declare(strict_types=1);

class DB
{
    // ==================================================
    // الخصائص
    // ==================================================
    
    /** @var PDO|null كائن PDO الوحيد */
    private static ?PDO $instance = null;
    
    /** @var array إحصائيات الاستعلامات */
    private static array $queryStats = [
        'total' => 0,
        'success' => 0,
        'failed' => 0,
        'time' => 0.0
    ];
    
    /** @var array سجل الاستعلامات في وضع التطوير */
    private static array $queryLog = [];
    
    /** @var bool هل تم التهيئة */
    private static bool $initialized = false;
    
    // ==================================================
    // الحصول على الاتصال - Static Method
    // ==================================================
    
    /**
     * الحصول على كائن PDO الوحيد (Singleton)
     * 
     * @return PDO
     * @throws PDOException
     */
    public static function pdo(): PDO
    {
        if (self::$instance === null) {
            self::connect();
        }
        
        return self::$instance;
    }
    
    /**
     * إنشاء الاتصال بقاعدة البيانات
     * 
     * @throws PDOException
     */
    private static function connect(): void
    {
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                DB_HOST,
                DB_NAME,
                DB_CHARSET
            );
            
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false, // لا نستخدم persistent في production
                PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES ' . DB_CHARSET,
                PDO::ATTR_TIMEOUT => 10,
            ];
            
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            self::$initialized = true;
            
            if (defined('DEBUG') && DEBUG) {
                error_log('[DB] Connected successfully to ' . DB_HOST . '/' . DB_NAME);
            }
            
        } catch (PDOException $e) {
            self::$initialized = false;
            
            // تسجيل الخطأ بدون كشف بيانات حساسة
            $safeError = sprintf(
                'Database connection failed: %s (Code: %s)',
                $e->getMessage(),
                $e->getCode()
            );
            
            error_log('[DB] CRITICAL: ' . $safeError);
            
            // إذا كان ErrorHandler موجود، استخدمه
            if (class_exists('ErrorHandler')) {
                ErrorHandler::critical(
                    'Database connection failed',
                    ErrorHandler::TYPE_DATABASE,
                    [
                        'host' => DB_HOST,
                        'database' => DB_NAME,
                        'error_code' => $e->getCode(),
                        'error_message' => $e->getMessage()
                    ]
                );
            }
            
            throw $e;
        }
    }
    
    /**
     * إعادة الاتصال (مفيد في long-running scripts)
     */
    public static function reconnect(): void
    {
        self::disconnect();
        self::connect();
    }
    
    /**
     * قطع الاتصال
     */
    public static function disconnect(): void
    {
        self::$instance = null;
        self::$initialized = false;
    }
    
    /**
     * التحقق من حالة الاتصال
     * 
     * @return bool
     */
    public static function isConnected(): bool
    {
        if (!self::$initialized || self::$instance === null) {
            return false;
        }
        
        try {
            self::$instance->query('SELECT 1');
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
    
    // ==================================================
    // استعلامات مباشرة - Query Helpers
    // ==================================================
    
    /**
     * تنفيذ استعلام وإرجاع جميع النتائج
     * 
     * @param string $sql
     * @param array $params
     * @return array
     */
    public static function query(string $sql, array $params = []): array
    {
        $startTime = microtime(true);
        
        try {
            $pdo = self::pdo();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            self::logQuery($sql, $params, true, microtime(true) - $startTime);
            
            return $result;
            
        } catch (PDOException $e) {
            self::logQuery($sql, $params, false, microtime(true) - $startTime, $e->getMessage());
            
            if (class_exists('ErrorHandler')) {
                ErrorHandler::error(
                    'Database query failed',
                    ErrorHandler::TYPE_DATABASE,
                    [
                        'sql' => $sql,
                        'params' => $params,
                        'error' => $e->getMessage()
                    ]
                );
            }
            
            throw $e;
        }
    }
    
    /**
     * تنفيذ استعلام وإرجاع صف واحد فقط
     * 
     * @param string $sql
     * @param array $params
     * @return array|null
     */
    public static function queryOne(string $sql, array $params = []): ?array
    {
        $startTime = microtime(true);
        
        try {
            $pdo = self::pdo();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            self::logQuery($sql, $params, true, microtime(true) - $startTime);
            
            return $result ?: null;
            
        } catch (PDOException $e) {
            self::logQuery($sql, $params, false, microtime(true) - $startTime, $e->getMessage());
            
            if (class_exists('ErrorHandler')) {
                ErrorHandler::error(
                    'Database query failed',
                    ErrorHandler::TYPE_DATABASE,
                    [
                        'sql' => $sql,
                        'params' => $params,
                        'error' => $e->getMessage()
                    ]
                );
            }
            
            throw $e;
        }
    }
    
    /**
     * تنفيذ استعلام INSERT/UPDATE/DELETE
     * 
     * @param string $sql
     * @param array $params
     * @return int عدد الصفوف المتأثرة
     */
    public static function execute(string $sql, array $params = []): int
    {
        $startTime = microtime(true);
        
        try {
            $pdo = self::pdo();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rowCount = $stmt->rowCount();
            
            self::logQuery($sql, $params, true, microtime(true) - $startTime);
            
            return $rowCount;
            
        } catch (PDOException $e) {
            self::logQuery($sql, $params, false, microtime(true) - $startTime, $e->getMessage());
            
            if (class_exists('ErrorHandler')) {
                ErrorHandler::error(
                    'Database execute failed',
                    ErrorHandler::TYPE_DATABASE,
                    [
                        'sql' => $sql,
                        'params' => $params,
                        'error' => $e->getMessage()
                    ]
                );
            }
            
            throw $e;
        }
    }
    
    /**
     * إدراج صف وإرجاع ID الجديد
     * 
     * @param string $sql
     * @param array $params
     * @return int
     */
    public static function insert(string $sql, array $params = []): int
    {
        self::execute($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }
    
    // ==================================================
    // دوال مساعدة للمستخدمين
    // ==================================================
    
    /**
     * الحصول على مستخدم حسب ID
     * 
     * @param int $userId
     * @return array|null
     */
    public static function getUserById(int $userId): ?array
    {
        return self::queryOne(
            "SELECT * FROM users WHERE id = :id LIMIT 1",
            [':id' => $userId]
        );
    }
    
    /**
     * الحصول على مستخدم حسب اسم المستخدم
     * 
     * @param string $username
     * @return array|null
     */
    public static function getUserByUsername(string $username): ?array
    {
        return self::queryOne(
            "SELECT * FROM users WHERE username = :username LIMIT 1",
            [':username' => $username]
        );
    }
    
    /**
     * الحصول على مستخدم حسب البريد الإلكتروني
     * 
     * @param string $email
     * @return array|null
     */
    public static function getUserByEmail(string $email): ?array
    {
        return self::queryOne(
            "SELECT * FROM users WHERE email = :email LIMIT 1",
            [':email' => $email]
        );
    }
    
    // ==================================================
    // Transactions
    // ==================================================
    
    /**
     * بدء معاملة
     */
    public static function beginTransaction(): bool
    {
        return self::pdo()->beginTransaction();
    }
    
    /**
     * تأكيد المعاملة
     */
    public static function commit(): bool
    {
        return self::pdo()->commit();
    }
    
    /**
     * إلغاء المعاملة
     */
    public static function rollback(): bool
    {
        return self::pdo()->rollBack();
    }
    
    /**
     * التحقق من وجود معاملة نشطة
     */
    public static function inTransaction(): bool
    {
        return self::pdo()->inTransaction();
    }
    
    // ==================================================
    // تسجيل الاستعلامات
    // ==================================================
    
    /**
     * تسجيل استعلام في السجل
     * 
     * @param string $sql
     * @param array $params
     * @param bool $success
     * @param float $time
     * @param string|null $error
     */
    private static function logQuery(
        string $sql, 
        array $params, 
        bool $success, 
        float $time, 
        ?string $error = null
    ): void {
        self::$queryStats['total']++;
        self::$queryStats['time'] += $time;
        
        if ($success) {
            self::$queryStats['success']++;
        } else {
            self::$queryStats['failed']++;
        }
        
        // في وضع التطوير، احتفظ بسجل الاستعلامات
        if (defined('DEBUG') && DEBUG) {
            self::$queryLog[] = [
                'sql' => $sql,
                'params' => $params,
                'success' => $success,
                'time' => round($time * 1000, 2), // بالميلي ثانية
                'error' => $error,
                'timestamp' => date('Y-m-d H:i:s'),
            ];
            
            // تحديد عدد السجلات المحفوظة
            if (count(self::$queryLog) > 100) {
                self::$queryLog = array_slice(self::$queryLog, -50);
            }
        }
    }
    
    /**
     * الحصول على إحصائيات الاستعلامات
     * 
     * @return array
     */
    public static function getQueryStats(): array
    {
        return self::$queryStats;
    }
    
    /**
     * الحصول على سجل الاستعلامات (في وضع التطوير فقط)
     * 
     * @return array
     */
    public static function getQueryLog(): array
    {
        return self::$queryLog;
    }
    
    /**
     * إعادة تعيين الإحصائيات
     */
    public static function resetStats(): void
    {
        self::$queryStats = [
            'total' => 0,
            'success' => 0,
            'failed' => 0,
            'time' => 0.0
        ];
        self::$queryLog = [];
    }
    
    // ==================================================
    // معلومات قاعدة البيانات
    // ==================================================
    
    /**
     * الحصول على معلومات قاعدة البيانات
     * 
     * @return array
     */
    public static function getInfo(): array
    {
        try {
            $pdo = self::pdo();
            
            return [
                'connected' => self::isConnected(),
                'host' => DB_HOST,
                'database' => DB_NAME,
                'charset' => DB_CHARSET,
                'server_version' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
                'driver' => $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
                'stats' => self::$queryStats,
            ];
        } catch (Exception $e) {
            return [
                'connected' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // ==================================================
    // Utility Methods
    // ==================================================
    
    /**
     * تنظيف قيمة للاستخدام الآمن في SQL
     * ملاحظة: استخدم prepared statements بدلاً من هذه الدالة
     * 
     * @param mixed $value
     * @return string
     * @deprecated استخدم prepared statements
     */
    public static function escape($value): string
    {
        return self::pdo()->quote((string)$value);
    }
    
    /**
     * التحقق من وجود جدول
     * 
     * @param string $tableName
     * @return bool
     */
    public static function tableExists(string $tableName): bool
    {
        try {
            $result = self::queryOne(
                "SHOW TABLES LIKE :table",
                [':table' => $tableName]
            );
            return $result !== null;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * الحصول على عدد الصفوف في جدول
     * 
     * @param string $tableName
     * @return int
     */
    public static function tableRowCount(string $tableName): int
    {
        try {
            $result = self::queryOne("SELECT COUNT(*) as count FROM `{$tableName}`");
            return (int)($result['count'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }
}

// ===================================================================
// نهاية ملف DB.php
// ===================================================================