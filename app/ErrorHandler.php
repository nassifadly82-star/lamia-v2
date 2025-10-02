<?php
/**
 * نظام معالجة الأخطاء المتكامل
 * ErrorHandler.php
 * 
 * @package ChatBot Real Estate System
 * @version 2.0.1
 * @author 21ST Systems
 * @description نظام شامل لتسجيل ومعالجة جميع أنواع الأخطاء
 * @updated Fixed DB integration compatibility
 */

declare(strict_types=1);

class ErrorHandler
{
    // ==================================================
    // مستويات الخطورة
    // ==================================================
    
    public const LEVEL_DEBUG = 'debug';
    public const LEVEL_INFO = 'info';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_ERROR = 'error';
    public const LEVEL_CRITICAL = 'critical';
    
    // ==================================================
    // أنواع الأخطاء
    // ==================================================
    
    public const TYPE_DATABASE = 'database';
    public const TYPE_SYSTEM = 'system';
    public const TYPE_VALIDATION = 'validation';
    public const TYPE_API = 'api';
    public const TYPE_SECURITY = 'security';
    public const TYPE_FILE = 'file';
    public const TYPE_NETWORK = 'network';
    public const TYPE_INTEGRATION = 'integration';
    public const TYPE_UNKNOWN = 'unknown';
    
    // ==================================================
    // الإعدادات
    // ==================================================
    
    /** @var bool تفعيل التسجيل في قاعدة البيانات */
    private static bool $logToDatabase = true;
    
    /** @var bool تفعيل التسجيل في الملفات */
    private static bool $logToFile = true;
    
    /** @var bool تفعيل التنبيهات للأخطاء الحرجة */
    private static bool $sendAlerts = false;
    
    /** @var bool وضع Debug */
    private static bool $debugMode = false;
    
    /** @var string مسار ملفات Log */
    private static string $logDirectory = '';
    
    /** @var PDO|null Database connection cache */
    private static ?PDO $pdoInstance = null;
    
    /** @var array إحصائيات الأخطاء في الجلسة الحالية */
    private static array $sessionStats = [
        'total' => 0,
        'critical' => 0,
        'error' => 0,
        'warning' => 0,
        'info' => 0,
        'debug' => 0,
    ];
    
    /** @var array ذاكرة مؤقتة للأخطاء المتكررة */
    private static array $errorCache = [];
    
    /** @var int الحد الأقصى لحجم ذاكرة الأخطاء */
    private static int $cacheMaxSize = 100;
    
    // ==================================================
    // التهيئة
    // ==================================================
    
    /**
     * تهيئة نظام معالجة الأخطاء
     * 
     * @param array $config إعدادات إضافية
     */
    public static function initialize(array $config = []): void
    {
        // تحديد مسار ملفات Log
        self::$logDirectory = $config['log_directory'] ?? dirname(__DIR__) . '/storage/logs';
        
        // التأكد من وجود مجلد Logs
        if (!is_dir(self::$logDirectory)) {
            @mkdir(self::$logDirectory, 0755, true);
        }
        
        // تطبيق الإعدادات
        self::$logToDatabase = $config['log_to_database'] ?? true;
        self::$logToFile = $config['log_to_file'] ?? true;
        self::$sendAlerts = $config['send_alerts'] ?? false;
        self::$debugMode = $config['debug_mode'] ?? (defined('DEBUG') && DEBUG);
        
        // تسجيل Error Handler كمعالج افتراضي للأخطاء
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleFatalError']);
    }
    
    // ==================================================
    // معالجات الأخطاء الأساسية
    // ==================================================
    
    /**
     * معالج الأخطاء العادية (Errors)
     * 
     * @param int $errno
     * @param string $errstr
     * @param string $errfile
     * @param int $errline
     * @return bool
     */
    public static function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        // تحويل Error إلى Exception للمعالجة الموحدة
        $exception = new ErrorException($errstr, 0, $errno, $errfile, $errline);
        
        // تحديد مستوى الخطورة حسب نوع الخطأ
        $level = self::getErrorLevel($errno);
        
        self::logException($exception, $level, self::TYPE_SYSTEM);
        
        // عدم إيقاف معالجة PHP الافتراضية
        return false;
    }
    
    /**
     * معالج الاستثناءات (Exceptions)
     * 
     * @param Throwable $exception
     */
    public static function handleException(Throwable $exception): void
    {
        self::logException($exception, self::LEVEL_CRITICAL, self::TYPE_SYSTEM);
        
        // في وضع Production، عرض صفحة خطأ مخصصة
        if (!self::$debugMode) {
            self::displayErrorPage($exception);
        }
    }
    
    /**
     * معالج الأخطاء القاتلة (Fatal Errors)
     */
    public static function handleFatalError(): void
    {
        $error = error_get_last();
        
        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            $exception = new ErrorException(
                $error['message'],
                0,
                $error['type'],
                $error['file'],
                $error['line']
            );
            
            self::logException($exception, self::LEVEL_CRITICAL, self::TYPE_SYSTEM);
        }
    }
    
    // ==================================================
    // دوال التسجيل الرئيسية
    // ==================================================
    
    /**
     * تسجيل استثناء
     * 
     * @param Throwable $exception
     * @param string $level مستوى الخطورة
     * @param string $type نوع الخطأ
     * @param array $context معلومات إضافية
     * @return int|null معرف الخطأ في قاعدة البيانات
     */
    public static function logException(
        Throwable $exception,
        string $level = self::LEVEL_ERROR,
        string $type = self::TYPE_UNKNOWN,
        array $context = []
    ): ?int {
        return self::log(
            $exception->getMessage(),
            $level,
            $type,
            array_merge($context, [
                'exception_class' => get_class($exception),
                'code' => $exception->getCode(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ])
        );
    }
    
    /**
     * تسجيل خطأ عادي
     * 
     * @param string $message رسالة الخطأ
     * @param string $level مستوى الخطورة
     * @param string $type نوع الخطأ
     * @param array $context معلومات إضافية
     * @return int|null معرف الخطأ في قاعدة البيانات
     */
    public static function log(
        string $message,
        string $level = self::LEVEL_ERROR,
        string $type = self::TYPE_UNKNOWN,
        array $context = []
    ): ?int {
        // تحديث الإحصائيات
        self::updateStats($level);
        
        // إنشاء بيانات الخطأ الكاملة
        $errorData = self::buildErrorData($message, $level, $type, $context);
        
        // التحقق من الأخطاء المتكررة
        $errorHash = self::getErrorHash($errorData);
        if (self::isDuplicateError($errorHash)) {
            return self::updateDuplicateError($errorHash);
        }
        
        // حفظ الخطأ في الذاكرة المؤقتة
        self::cacheError($errorHash, $errorData);
        
        // تسجيل في الملف
        if (self::$logToFile) {
            self::writeToFile($errorData);
        }
        
        // تسجيل في قاعدة البيانات
        $errorId = null;
        if (self::$logToDatabase) {
            $errorId = self::writeToDatabase($errorData);
        }
        
        // إرسال تنبيهات للأخطاء الحرجة
        if (self::$sendAlerts && in_array($level, [self::LEVEL_CRITICAL, self::LEVEL_ERROR])) {
            self::sendAlert($errorData);
        }
        
        // في وضع Debug، عرض الخطأ مباشرة
        if (self::$debugMode) {
            self::displayDebugError($errorData);
        }
        
        return $errorId;
    }
    
    // ==================================================
    // دوال مساعدة سريعة
    // ==================================================
    
    /**
     * تسجيل خطأ حرج
     */
    public static function critical(string $message, string $type = self::TYPE_SYSTEM, array $context = []): ?int
    {
        return self::log($message, self::LEVEL_CRITICAL, $type, $context);
    }
    
    /**
     * تسجيل خطأ
     */
    public static function error(string $message, string $type = self::TYPE_SYSTEM, array $context = []): ?int
    {
        return self::log($message, self::LEVEL_ERROR, $type, $context);
    }
    
    /**
     * تسجيل تحذير
     */
    public static function warning(string $message, string $type = self::TYPE_SYSTEM, array $context = []): ?int
    {
        return self::log($message, self::LEVEL_WARNING, $type, $context);
    }
    
    /**
     * تسجيل معلومة
     */
    public static function info(string $message, string $type = self::TYPE_SYSTEM, array $context = []): ?int
    {
        return self::log($message, self::LEVEL_INFO, $type, $context);
    }
    
    /**
     * تسجيل Debug
     */
    public static function debug(string $message, string $type = self::TYPE_SYSTEM, array $context = []): ?int
    {
        if (!self::$debugMode) {
            return null; // لا نسجل Debug في Production
        }
        return self::log($message, self::LEVEL_DEBUG, $type, $context);
    }
    
    // ==================================================
    // DB Connection Helper - FIXED
    // ==================================================
    
    /**
     * الحصول على PDO connection بشكل آمن
     * متوافق 100% مع app/DB.php الموجود في المشروع
     * 
     * @return PDO|null
     */
    private static function getPDO(): ?PDO
    {
        // استخدام cached instance إن وُجدت
        if (self::$pdoInstance !== null) {
            try {
                // اختبار الاتصال
                self::$pdoInstance->query('SELECT 1');
                return self::$pdoInstance;
            } catch (Throwable $e) {
                // الاتصال مقطوع، إعادة الاتصال
                self::$pdoInstance = null;
            }
        }
        
        try {
            // الطريقة 1: استخدام DB class الموجودة في المشروع
            if (!class_exists('DB')) {
                // محاولة تحميل الملف
                $possiblePaths = [
                    dirname(__DIR__) . '/app/DB.php',
                    __DIR__ . '/DB.php',
                    dirname(__DIR__) . '/DB.php',
                ];
                
                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        require_once $path;
                        break;
                    }
                }
            }
            
            // الطريقة 2: إنشاء PDO مباشرة من config
            if (defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER') && defined('DB_PASS')) {
                $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . (defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4');
                
                self::$pdoInstance = new PDO(
                    $dsn,
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
                    ]
                );
                
                return self::$pdoInstance;
            }
            
            return null;
            
        } catch (Throwable $e) {
            // فشل الاتصال - نسجل في error_log فقط لتجنب infinite loop
            error_log("ErrorHandler: Failed to get PDO connection: " . $e->getMessage());
            self::$pdoInstance = null;
            return null;
        }
    }
    
    // ==================================================
    // بناء بيانات الخطأ
    // ==================================================
    
    /**
     * بناء بيانات الخطأ الكاملة
     * 
     * @param string $message
     * @param string $level
     * @param string $type
     * @param array $context
     * @return array
     */
    private static function buildErrorData(string $message, string $level, string $type, array $context): array
    {
        // الحصول على معلومات الملف والسطر من الـ backtrace
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
        $caller = self::findActualCaller($trace);
        
        return [
            'error_level' => $level,
            'error_type' => $type,
            'error_message' => $message,
            'error_code' => $context['code'] ?? null,
            'file_path' => $caller['file'] ?? ($context['file'] ?? 'unknown'),
            'line_number' => $caller['line'] ?? ($context['line'] ?? 0),
            'stack_trace' => $context['trace'] ?? self::getStackTrace($trace),
            'context_data' => json_encode(self::sanitizeContext($context), JSON_UNESCAPED_UNICODE),
            'user_id' => self::getCurrentUserId(),
            'session_id' => session_id() ?: null,
            'request_url' => $_SERVER['REQUEST_URI'] ?? null,
            'request_method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'ip_address' => self::getClientIp(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'server_name' => $_SERVER['SERVER_NAME'] ?? 'unknown',
            'php_version' => PHP_VERSION,
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'timestamp' => date('Y-m-d H:i:s'),
        ];
    }
    
    /**
     * البحث عن المتصل الفعلي (تجاوز ErrorHandler نفسه)
     * 
     * @param array $trace
     * @return array
     */
    private static function findActualCaller(array $trace): array
    {
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            // تجاوز ملف ErrorHandler نفسه
            if (strpos($file, 'ErrorHandler.php') === false) {
                return $frame;
            }
        }
        
        return $trace[0] ?? [];
    }
    
    /**
     * الحصول على Stack Trace مُنسق
     * 
     * @param array $trace
     * @return string
     */
    private static function getStackTrace(array $trace): string
    {
        $output = [];
        $index = 0;
        
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '[internal]';
            $line = $frame['line'] ?? 0;
            $function = $frame['function'] ?? '';
            $class = $frame['class'] ?? '';
            $type = $frame['type'] ?? '';
            
            $output[] = sprintf(
                "#%d %s(%d): %s%s%s()",
                $index++,
                $file,
                $line,
                $class,
                $type,
                $function
            );
        }
        
        return implode("\n", $output);
    }
    
    /**
     * تنظيف Context من البيانات الحساسة
     * 
     * @param array $context
     * @return array
     */
    private static function sanitizeContext(array $context): array
    {
        $sensitive = ['password', 'pass', 'token', 'secret', 'api_key', 'credit_card'];
        
        foreach ($context as $key => $value) {
            $lowerKey = strtolower($key);
            
            foreach ($sensitive as $sensitiveWord) {
                if (strpos($lowerKey, $sensitiveWord) !== false) {
                    $context[$key] = '***REDACTED***';
                    break;
                }
            }
            
            // إزالة الـ trace من Context لأنه موجود في stack_trace
            if ($key === 'trace') {
                unset($context[$key]);
            }
        }
        
        return $context;
    }
    
    // ==================================================
    // التسجيل في الملفات
    // ==================================================
    
    /**
     * كتابة الخطأ في الملف
     * 
     * @param array $errorData
     */
    private static function writeToFile(array $errorData): void
    {
        try {
            $logFile = self::getLogFilePath($errorData['error_level']);
            
            $logEntry = sprintf(
                "[%s] [%s] [%s] %s\nFile: %s:%d\nContext: %s\nTrace:\n%s\n%s\n\n",
                $errorData['timestamp'],
                strtoupper($errorData['error_level']),
                strtoupper($errorData['error_type']),
                $errorData['error_message'],
                $errorData['file_path'],
                $errorData['line_number'],
                $errorData['context_data'],
                $errorData['stack_trace'],
                str_repeat('-', 80)
            );
            
            file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
            
        } catch (Exception $e) {
            // في حالة فشل الكتابة، نسجل في error_log الافتراضي
            error_log("Failed to write to custom log file: " . $e->getMessage());
            error_log($errorData['error_message']);
        }
    }
    
    /**
     * الحصول على مسار ملف Log
     * 
     * @param string $level
     * @return string
     */
    private static function getLogFilePath(string $level): string
    {
        $date = date('Y-m-d');
        $filename = "{$level}_{$date}.log";
        
        return self::$logDirectory . '/' . $filename;
    }
    
    // ==================================================
    // التسجيل في قاعدة البيانات - FIXED
    // ==================================================
    
    /**
     * كتابة الخطأ في قاعدة البيانات
     * 
     * @param array $errorData
     * @return int|null
     */
    private static function writeToDatabase(array $errorData): ?int
    {
        try {
            // استخدام getPDO() الجديدة المحسّنة
            $pdo = self::getPDO();
            
            if ($pdo === null) {
                return null;
            }
            
            $sql = "INSERT INTO error_logs (
                error_level, error_type, error_message, error_code,
                file_path, line_number, stack_trace, context_data,
                user_id, session_id, request_url, request_method,
                ip_address, user_agent, server_name, php_version,
                memory_usage, peak_memory, occurrence_count,
                first_occurred_at, last_occurred_at, created_at
            ) VALUES (
                :error_level, :error_type, :error_message, :error_code,
                :file_path, :line_number, :stack_trace, :context_data,
                :user_id, :session_id, :request_url, :request_method,
                :ip_address, :user_agent, :server_name, :php_version,
                :memory_usage, :peak_memory, 1,
                NOW(), NOW(), NOW()
            )";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':error_level' => $errorData['error_level'],
                ':error_type' => $errorData['error_type'],
                ':error_message' => substr($errorData['error_message'], 0, 1000), // تحديد الطول
                ':error_code' => $errorData['error_code'],
                ':file_path' => $errorData['file_path'],
                ':line_number' => $errorData['line_number'],
                ':stack_trace' => $errorData['stack_trace'],
                ':context_data' => $errorData['context_data'],
                ':user_id' => $errorData['user_id'],
                ':session_id' => $errorData['session_id'],
                ':request_url' => $errorData['request_url'],
                ':request_method' => $errorData['request_method'],
                ':ip_address' => $errorData['ip_address'],
                ':user_agent' => $errorData['user_agent'],
                ':server_name' => $errorData['server_name'],
                ':php_version' => $errorData['php_version'],
                ':memory_usage' => $errorData['memory_usage'],
                ':peak_memory' => $errorData['peak_memory'],
            ]);
            
            return (int)$pdo->lastInsertId();
            
        } catch (Exception $e) {
            // في حالة فشل التسجيل في DB، نسجل في الملف فقط
            error_log("Failed to log error to database: " . $e->getMessage());
            return null;
        }
    }
    
    // ==================================================
    // إدارة الأخطاء المتكررة - FIXED
    // ==================================================
    
    /**
     * الحصول على Hash فريد للخطأ
     * 
     * @param array $errorData
     * @return string
     */
    private static function getErrorHash(array $errorData): string
    {
        return md5(
            $errorData['error_message'] .
            $errorData['file_path'] .
            $errorData['line_number']
        );
    }
    
    /**
     * التحقق إذا كان الخطأ مكرر
     * 
     * @param string $hash
     * @return bool
     */
    private static function isDuplicateError(string $hash): bool
    {
        return isset(self::$errorCache[$hash]);
    }
    
    /**
     * تحديث الخطأ المكرر
     * 
     * @param string $hash
     * @return int|null
     */
    private static function updateDuplicateError(string $hash): ?int
    {
        $cached = self::$errorCache[$hash];
        $errorId = $cached['id'] ?? null;
        
        if ($errorId) {
            try {
                $pdo = self::getPDO();
                
                if ($pdo !== null) {
                    $stmt = $pdo->prepare(
                        "UPDATE error_logs 
                         SET occurrence_count = occurrence_count + 1,
                             last_occurred_at = NOW()
                         WHERE id = :id"
                    );
                    $stmt->execute([':id' => $errorId]);
                }
            } catch (Exception $e) {
                // تجاهل فشل التحديث
                error_log("Failed to update duplicate error: " . $e->getMessage());
            }
        }
        
        return $errorId;
    }
    
    /**
     * حفظ الخطأ في الذاكرة المؤقتة
     * 
     * @param string $hash
     * @param array $errorData
     */
    private static function cacheError(string $hash, array $errorData): void
    {
        // تنظيف الذاكرة إذا وصلت للحد الأقصى
        if (count(self::$errorCache) >= self::$cacheMaxSize) {
            self::$errorCache = array_slice(self::$errorCache, -50, null, true);
        }
        
        self::$errorCache[$hash] = [
            'data' => $errorData,
            'id' => null,
            'timestamp' => time(),
        ];
    }
    
    // ==================================================
    // التنبيهات
    // ==================================================
    
    /**
     * إرسال تنبيه للمطورين
     * 
     * @param array $errorData
     */
    private static function sendAlert(array $errorData): void
    {
        // محاولة الحصول على إيميل الإدمن من مصادر متعددة
        $adminEmail = null;
        
        // المصدر 1: Constant في config.php
        if (defined('ADMIN_EMAIL') && !empty(ADMIN_EMAIL)) {
            $adminEmail = ADMIN_EMAIL;
        }
        
        // المصدر 2: متغيرات البيئة ($_ENV)
        if (empty($adminEmail) && !empty($_ENV['ADMIN_EMAIL'])) {
            $adminEmail = $_ENV['ADMIN_EMAIL'];
        }
        
        // المصدر 3: getenv()
        if (empty($adminEmail)) {
            $envEmail = getenv('ADMIN_EMAIL');
            if ($envEmail !== false && !empty($envEmail)) {
                $adminEmail = $envEmail;
            }
        }
        
        // المصدر 4: SUPPORT_EMAIL من config.php
        if (empty($adminEmail) && defined('SUPPORT_EMAIL')) {
            $adminEmail = SUPPORT_EMAIL;
        }
        
        // المصدر 5: القيمة الافتراضية المُدمجة
        if (empty($adminEmail)) {
            $adminEmail = 'nassif.s.adly@gmail.com';
        }
        
        // التحقق من صحة الإيميل
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            error_log("ErrorHandler Alert: Invalid admin email format: {$adminEmail}");
            // استخدام الإيميل الافتراضي
            $adminEmail = 'nassif.s.adly@gmail.com';
        }
        
        // بناء موضوع الرسالة
        $subject = sprintf(
            '[%s] %s Error: %s',
            $errorData['server_name'],
            strtoupper($errorData['error_level']),
            $errorData['error_type']
        );
        
        // بناء محتوى الرسالة
        $message = "Error Alert from " . $errorData['server_name'] . "\n";
        $message .= str_repeat('=', 70) . "\n\n";
        $message .= "Level: " . strtoupper($errorData['error_level']) . "\n";
        $message .= "Type: " . $errorData['error_type'] . "\n";
        $message .= "Time: " . $errorData['timestamp'] . "\n\n";
        $message .= "Message:\n" . $errorData['error_message'] . "\n\n";
        $message .= "File: " . $errorData['file_path'] . "\n";
        $message .= "Line: " . $errorData['line_number'] . "\n\n";
        
        if (!empty($errorData['request_url'])) {
            $message .= "URL: " . $errorData['request_url'] . "\n";
            $message .= "Method: " . ($errorData['request_method'] ?? 'N/A') . "\n";
        }
        
        if (!empty($errorData['user_id'])) {
            $message .= "User ID: " . $errorData['user_id'] . "\n";
        }
        
        if (!empty($errorData['ip_address'])) {
            $message .= "IP: " . $errorData['ip_address'] . "\n";
        }
        
        $message .= "\n" . str_repeat('-', 70) . "\n";
        $message .= "Stack Trace:\n" . $errorData['stack_trace'] . "\n";
        
        // Headers للإيميل
        $headers = [
            'From: Error Handler <noreply@' . ($errorData['server_name'] ?? 'localhost') . '>',
            'X-Mailer: PHP/' . phpversion(),
            'X-Priority: 1', // High priority
            'Content-Type: text/plain; charset=UTF-8'
        ];
        
        // محاولة إرسال الإيميل
        $result = @mail(
            $adminEmail,
            $subject,
            $message,
            implode("\r\n", $headers)
        );
        
        // تسجيل نتيجة الإرسال
        if (!$result) {
            error_log("ErrorHandler: Failed to send alert email to {$adminEmail}");
        } else {
            error_log("ErrorHandler: Alert email sent to {$adminEmail} for {$errorData['error_level']} error");
        }
    }
    
    // ==================================================
    // دوال مساعدة
    // ==================================================
    
    /**
     * تحديد مستوى الخطورة من Error Number
     * 
     * @param int $errno
     * @return string
     */
    private static function getErrorLevel(int $errno): string
    {
        switch ($errno) {
            case E_ERROR:
            case E_PARSE:
            case E_CORE_ERROR:
            case E_COMPILE_ERROR:
                return self::LEVEL_CRITICAL;
                
            case E_USER_ERROR:
            case E_RECOVERABLE_ERROR:
                return self::LEVEL_ERROR;
                
            case E_WARNING:
            case E_USER_WARNING:
            case E_CORE_WARNING:
            case E_COMPILE_WARNING:
                return self::LEVEL_WARNING;
                
            case E_NOTICE:
            case E_USER_NOTICE:
            case E_STRICT:
            case E_DEPRECATED:
            case E_USER_DEPRECATED:
                return self::LEVEL_INFO;
                
            default:
                return self::LEVEL_ERROR;
        }
    }
    
    /**
     * الحصول على معرف المستخدم الحالي
     * 
     * @return int|null
     */
    private static function getCurrentUserId(): ?int
    {
        if (isset($_SESSION['uid'])) {
            return (int)$_SESSION['uid'];
        }
        
        if (isset($_SESSION['user']['id'])) {
            return (int)$_SESSION['user']['id'];
        }
        
        return null;
    }
    
    /**
     * الحصول على IP الحقيقي للعميل
     * 
     * @return string
     */
    private static function getClientIp(): string
    {
        $headers = [
            'HTTP_CF_CONNECTING_IP', // Cloudflare
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR'
        ];
        
        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // في حالة X-Forwarded-For قد يحتوي على عدة IPs
                if (strpos($ip, ',') !== false) {
                    $ips = explode(',', $ip);
                    $ip = trim($ips[0]);
                }
                return $ip;
            }
        }
        
        return '0.0.0.0';
    }
    
    /**
     * تحديث الإحصائيات
     * 
     * @param string $level
     */
    private static function updateStats(string $level): void
    {
        self::$sessionStats['total']++;
        
        if (isset(self::$sessionStats[$level])) {
            self::$sessionStats[$level]++;
        }
    }
    
    /**
     * الحصول على الإحصائيات
     * 
     * @return array
     */
    public static function getStats(): array
    {
        return self::$sessionStats;
    }
    
    /**
     * إعادة تعيين الإحصائيات
     */
    public static function resetStats(): void
    {
        self::$sessionStats = [
            'total' => 0,
            'critical' => 0,
            'error' => 0,
            'warning' => 0,
            'info' => 0,
            'debug' => 0,
        ];
    }
    
    // ==================================================
    // عرض الأخطاء
    // ==================================================
    
    /**
     * عرض صفحة خطأ للمستخدم (Production)
     * 
     * @param Throwable $exception
     */
    private static function displayErrorPage(Throwable $exception): void
    {
        if (headers_sent()) {
            return;
        }
        
        http_response_code(500);
        
        echo '<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>خطأ في النظام</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 50px; text-align: center; }
        .error-box { background: white; padding: 40px; border-radius: 10px; max-width: 600px; margin: 0 auto; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #e74c3c; margin-bottom: 20px; }
        p { color: #666; line-height: 1.6; }
        .btn { display: inline-block; margin-top: 20px; padding: 12px 30px; background: #3498db; color: white; text-decoration: none; border-radius: 5px; }
    </style>
</head>
<body>
    <div class="error-box">
        <h1>عذراً، حدث خطأ غير متوقع</h1>
        <p>نعتذر عن هذا الإزعاج. تم تسجيل المشكلة وسيتم حلها في أقرب وقت.</p>
        <p>يرجى المحاولة مرة أخرى لاحقاً.</p>
        <a href="/" class="btn">العودة للصفحة الرئيسية</a>
    </div>
</body>
</html>';
        
        exit;
    }
    
    /**
     * عرض الخطأ في وضع Debug
     * 
     * @param array $errorData
     */
    private static function displayDebugError(array $errorData): void
    {
        if (!self::$debugMode || headers_sent()) {
            return;
        }
        
        echo '<div style="background:#fff3cd;border:2px solid #ffc107;padding:15px;margin:10px;border-radius:5px;font-family:monospace;direction:ltr;text-align:left;">';
        echo '<strong style="color:#856404;">⚠️ [' . strtoupper($errorData['error_level']) . '] ' . $errorData['error_type'] . '</strong><br>';
        echo '<div style="margin-top:10px;color:#333;">' . htmlspecialchars($errorData['error_message']) . '</div>';
        echo '<div style="margin-top:10px;color:#666;font-size:12px;">File: ' . htmlspecialchars($errorData['file_path']) . ':' . $errorData['line_number'] . '</div>';
        if (!empty($errorData['stack_trace'])) {
            echo '<details style="margin-top:10px;"><summary style="cursor:pointer;color:#007bff;">Stack Trace</summary>';
            echo '<pre style="background:#f8f9fa;padding:10px;margin-top:5px;border-radius:3px;font-size:11px;overflow:auto;">' . htmlspecialchars($errorData['stack_trace']) . '</pre>';
            echo '</details>';
        }
        echo '</div>';
    }
    
    // ==================================================
    // إدارة الإعدادات
    // ==================================================
    
    /**
     * تفعيل وضع Debug
     */
    public static function enableDebug(bool $enable = true): void
    {
        self::$debugMode = $enable;
    }
    
    /**
     * تفعيل/تعطيل التنبيهات
     */
    public static function enableAlerts(bool $enable = true): void
    {
        self::$sendAlerts = $enable;
    }
    
    /**
     * تفعيل/تعطيل التسجيل في قاعدة البيانات
     */
    public static function enableDatabaseLogging(bool $enable = true): void
    {
        self::$logToDatabase = $enable;
    }
    
    /**
     * تفعيل/تعطيل التسجيل في الملفات
     */
    public static function enableFileLogging(bool $enable = true): void
    {
        self::$logToFile = $enable;
    }
    
    /**
     * إعادة تعيين PDO connection cache
     * مفيدة للتطبيقات طويلة العمر
     */
    public static function resetConnection(): void
    {
        self::$pdoInstance = null;
    }
}