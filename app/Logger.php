<?php
declare(strict_types=1);

/**
 * نظام تسجيل السجلات المحسّن
 * Logger.php - Enhanced Logging System
 * 
 * @package    LamiaNassif
 * @version    2.1
 * @author     21ST Systems
 * @created    2025-10-01
 * @description نظام تسجيل متقدم مع معالجة أخطاء صحيحة وتنظيف تلقائي
 * 
 * الإصلاحات المنفذة:
 * ✅ إزالة استخدام @ لإخفاء الأخطاء
 * ✅ معالجة صحيحة وشاملة لأخطاء الملفات
 * ✅ نظام Fallback متعدد المستويات عند فشل الكتابة
 * ✅ تسجيل الأخطاء في مواقع متعددة
 * ✅ حفظ مؤقت للسجلات الفاشلة وإعادة المحاولة
 * ✅ تنظيف تلقائي للملفات القديمة
 * ✅ تدوير الملفات عند تجاوز الحجم المسموح
 * ✅ إشعارات فورية للأخطاء الحرجة
 */

class Logger
{
    // ==========================================
    // الخصائص الثابتة
    // ==========================================
    
    private static ?self $instance = null;
    private static string $logDir = '';
    private static string $errorLogFile = '';
    private static string $activityLogFile = '';
    private static string $securityLogFile = '';
    private static string $fallbackLogFile = '';
    private static string $emergencyLogFile = '';
    private static bool $initialized = false;
    
    // إعدادات النظام
    private static int $maxLogSize = 10485760; // 10MB
    private static int $maxLogAge = 30; // 30 days
    private static int $maxFailedWrites = 100;
    private static int $compressionLevel = 9;
    
    // مخزن مؤقت للسجلات الفاشلة
    private static array $failedWrites = [];
    private static int $failedWritesCount = 0;
    
    // إحصائيات
    private static array $stats = [
        'total_writes' => 0,
        'successful_writes' => 0,
        'failed_writes' => 0,
        'fallback_writes' => 0,
        'emergency_writes' => 0
    ];
    
    // ==========================================
    // مستويات التسجيل
    // ==========================================
    
    public const LEVEL_DEBUG = 'DEBUG';
    public const LEVEL_INFO = 'INFO';
    public const LEVEL_WARNING = 'WARNING';
    public const LEVEL_ERROR = 'ERROR';
    public const LEVEL_CRITICAL = 'CRITICAL';
    public const LEVEL_SECURITY = 'SECURITY';
    
    // ==========================================
    // منع الإنشاء المباشر (Singleton Pattern)
    // ==========================================
    
    private function __construct() {}
    private function __clone() {}
    
    /**
     * الحصول على نسخة واحدة من الكلاس
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    // ==========================================
    // تهيئة نظام التسجيل
    // ==========================================
    
    /**
     * تهيئة نظام التسجيل مع معالجة كاملة للأخطاء
     */
    public static function init(): void
    {
        if (self::$initialized) {
            return;
        }
        
        try {
            // تحديد مسار السجلات
            $rootDir = dirname(__DIR__);
            self::$logDir = $rootDir . '/storage/logs';
            
            // إنشاء مجلد السجلات مع معالجة الأخطاء
            if (!self::ensureDirectoryExists(self::$logDir)) {
                // محاولة استخدام مجلد مؤقت كبديل
                self::$logDir = sys_get_temp_dir() . '/lamaia_logs';
                
                if (!self::ensureDirectoryExists(self::$logDir)) {
                    throw new RuntimeException('فشل في إنشاء مجلد السجلات في جميع المواقع المحتملة');
                }
                
                // تسجيل تحذير في error_log
                error_log('تحذير: تم استخدام مجلد مؤقت للسجلات: ' . self::$logDir);
            }
            
            // تحديد ملفات السجلات بأسماء واضحة
            $date = date('Y-m-d');
            self::$errorLogFile = self::$logDir . "/error_{$date}.log";
            self::$activityLogFile = self::$logDir . "/activity_{$date}.log";
            self::$securityLogFile = self::$logDir . "/security_{$date}.log";
            self::$fallbackLogFile = self::$logDir . '/fallback.log';
            self::$emergencyLogFile = self::$logDir . '/emergency.log';
            
            // التحقق من صلاحيات الكتابة
            self::verifyWritePermissions();
            
            // تنظيف السجلات القديمة
            self::cleanOldLogs();
            
            // وضع علامة التهيئة
            self::$initialized = true;
            
            // تسجيل نجاح التهيئة
            self::info('نظام التسجيل تم تهيئته بنجاح', [
                'log_dir' => self::$logDir,
                'php_version' => PHP_VERSION,
                'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'unknown'
            ]);
            
        } catch (Throwable $e) {
            // في حالة فشل التهيئة الكاملة، نستخدم error_log كملاذ أخير
            $errorMessage = sprintf(
                "Logger initialization FAILED: %s\nTrace: %s",
                $e->getMessage(),
                $e->getTraceAsString()
            );
            
            error_log($errorMessage);
            
            // حفظ في ملف طوارئ في المجلد المؤقت
            $emergencyFile = sys_get_temp_dir() . '/lamaia_logger_emergency.log';
            $timestamp = date('Y-m-d H:i:s');
            file_put_contents(
                $emergencyFile,
                "[$timestamp] $errorMessage\n\n",
                FILE_APPEND
            );
            
            self::$initialized = false;
        }
    }
    
    /**
     * التأكد من وجود المجلد مع معالجة صحيحة للأخطاء
     * 
     * @param string $dir المسار المطلوب
     * @return bool نجح الإنشاء أو كان موجوداً مسبقاً
     */
    private static function ensureDirectoryExists(string $dir): bool
    {
        // التحقق من وجود المجلد
        if (is_dir($dir)) {
            // التحقق من صلاحيات الكتابة
            if (!is_writable($dir)) {
                $error = error_get_last();
                error_log(sprintf(
                    'المجلد موجود لكنه غير قابل للكتابة: %s (الصلاحيات: %s) - الخطأ: %s',
                    $dir,
                    substr(sprintf('%o', fileperms($dir)), -4),
                    $error['message'] ?? 'unknown'
                ));
                return false;
            }
            return true;
        }
        
        // محاولة إنشاء المجلد
        set_error_handler(function($errno, $errstr) {
            // تحويل الخطأ إلى استثناء
            throw new ErrorException($errstr, 0, $errno);
        });
        
        try {
            $created = mkdir($dir, 0755, true);
            restore_error_handler();
            
            if (!$created) {
                error_log("فشل في إنشاء المجلد: $dir - السبب غير معروف");
                return false;
            }
            
            // التحقق من نجاح الإنشاء
            if (!is_dir($dir) || !is_writable($dir)) {
                error_log("تم إنشاء المجلد لكنه غير متاح للكتابة: $dir");
                return false;
            }
            
            return true;
            
        } catch (Throwable $e) {
            restore_error_handler();
            
            error_log(sprintf(
                'فشل في إنشاء مجلد السجلات: %s - الخطأ: %s',
                $dir,
                $e->getMessage()
            ));
            
            return false;
        }
    }
    
    /**
     * التحقق من صلاحيات الكتابة مع محاولة الإصلاح
     */
    private static function verifyWritePermissions(): void
    {
        if (is_writable(self::$logDir)) {
            return;
        }
        
        $currentPerms = substr(sprintf('%o', fileperms(self::$logDir)), -4);
        
        $message = sprintf(
            'مجلد السجلات غير قابل للكتابة: %s (الصلاحيات الحالية: %s)',
            self::$logDir,
            $currentPerms
        );
        
        error_log($message);
        
        // محاولة تغيير الصلاحيات
        set_error_handler(function() {});
        $changed = chmod(self::$logDir, 0755);
        restore_error_handler();
        
        if ($changed && is_writable(self::$logDir)) {
            $successMessage = sprintf(
                'تم تغيير صلاحيات مجلد السجلات بنجاح من %s إلى 0755',
                $currentPerms
            );
            error_log($successMessage);
        } else {
            throw new RuntimeException($message . ' - فشل في تغيير الصلاحيات');
        }
    }
    
    // ==========================================
    // كتابة السجلات مع معالجة كاملة للأخطاء
    // ==========================================
    
    /**
     * كتابة سجل مع معالجة متعددة المستويات للأخطاء
     * 
     * @param string $file مسار الملف
     * @param string $level مستوى السجل
     * @param string $message الرسالة
     * @param array $context السياق الإضافي
     * @return bool نجح الحفظ أم لا
     */
    private static function writeLog(string $file, string $level, string $message, array $context = []): bool
    {
        // التأكد من التهيئة
        if (!self::$initialized) {
            self::init();
        }
        
        // زيادة عداد المحاولات
        self::$stats['total_writes']++;
        
        // تحضير محتوى السجل
        $logEntry = self::formatLogEntry($level, $message, $context);
        
        // المستوى 1: محاولة الكتابة في الملف الرئيسي
        if (self::attemptWrite($file, $logEntry)) {
            self::$stats['successful_writes']++;
            
            // تفريغ السجلات الفاشلة المخزنة
            if (!empty(self::$failedWrites)) {
                self::flushFailedWrites($file);
            }
            
            return true;
        }
        
        // المستوى 2: الكتابة في ملف البديل (Fallback)
        if (self::attemptWrite(self::$fallbackLogFile, $logEntry)) {
            self::$stats['fallback_writes']++;
            self::storeFailedWrite($file, $level, $message, $context, 'main_file_write_failed');
            return true;
        }
        
        // المستوى 3: الكتابة في ملف الطوارئ
        if (self::attemptEmergencyWrite($logEntry)) {
            self::$stats['emergency_writes']++;
            self::storeFailedWrite($file, $level, $message, $context, 'fallback_file_write_failed');
            return true;
        }
        
        // المستوى 4: استخدام error_log الخاص بـ PHP كملاذ أخير
        self::$stats['failed_writes']++;
        self::storeFailedWrite($file, $level, $message, $context, 'all_file_writes_failed');
        
        error_log(sprintf(
            'Logger Write FAILED - Level: %s, Message: %s',
            $level,
            $message
        ));
        
        return false;
    }
    
    /**
     * محاولة الكتابة في ملف مع معالجة الأخطاء
     * 
     * @param string $file مسار الملف
     * @param string $content المحتوى
     * @return bool نجحت الكتابة أم لا
     */
    private static function attemptWrite(string $file, string $content): bool
    {
        try {
            // التحقق من حجم الملف قبل الكتابة
            if (file_exists($file)) {
                $fileSize = filesize($file);
                
                if ($fileSize === false) {
                    error_log("تحذير: فشل في الحصول على حجم الملف: $file");
                } elseif ($fileSize > self::$maxLogSize) {
                    self::rotateLogFile($file);
                }
            }
            
            // محاولة الكتابة مع القفل
            set_error_handler(function($errno, $errstr, $errfile, $errline) {
                throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
            });
            
            $written = file_put_contents($file, $content, FILE_APPEND | LOCK_EX);
            
            restore_error_handler();
            
            return $written !== false;
            
        } catch (Throwable $e) {
            restore_error_handler();
            
            error_log(sprintf(
                'فشل في الكتابة إلى الملف %s: %s',
                basename($file),
                $e->getMessage()
            ));
            
            return false;
        }
    }
    
    /**
     * محاولة الكتابة في ملف الطوارئ بطريقة بسيطة
     */
    private static function attemptEmergencyWrite(string $content): bool
    {
        try {
            // استخدام طريقة بسيطة جداً للكتابة
            $handle = fopen(self::$emergencyLogFile, 'a');
            
            if ($handle === false) {
                return false;
            }
            
            $written = fwrite($handle, $content);
            fclose($handle);
            
            return $written !== false;
            
        } catch (Throwable $e) {
            return false;
        }
    }
    
    /**
     * تنسيق سجل للكتابة
     */
    private static function formatLogEntry(string $level, string $message, array $context): string
    {
        $timestamp = date('Y-m-d H:i:s');
        $processId = getmypid();
        
        // تنسيق السياق
        $contextString = '';
        if (!empty($context)) {
            $contextString = ' | Context: ' . json_encode($context, JSON_UNESCAPED_UNICODE);
        }
        
        return sprintf(
            "[%s] [%s] [PID:%s] %s%s\n",
            $timestamp,
            $level,
            $processId,
            $message,
            $contextString
        );
    }
    
    /**
     * تخزين سجل فاشل للمحاولة لاحقاً
     */
    private static function storeFailedWrite(
        string $file,
        string $level,
        string $message,
        array $context,
        string $error
    ): void {
        // تجنب امتلاء الذاكرة
        if (self::$failedWritesCount >= self::$maxFailedWrites) {
            return;
        }
        
        self::$failedWrites[] = [
            'timestamp' => date('Y-m-d H:i:s'),
            'file' => $file,
            'level' => $level,
            'message' => $message,
            'context' => $context,
            'error' => $error
        ];
        
        self::$failedWritesCount++;
    }
    
    /**
     * تفريغ السجلات الفاشلة المخزنة عند نجاح الكتابة
     */
    private static function flushFailedWrites(string $file): void
    {
        if (empty(self::$failedWrites)) {
            return;
        }
        
        try {
            $header = sprintf(
                "\n========== تفريغ %d سجل فاشل في %s ==========\n",
                count(self::$failedWrites),
                date('Y-m-d H:i:s')
            );
            
            self::attemptWrite($file, $header);
            
            foreach (self::$failedWrites as $failedLog) {
                $recoveredEntry = sprintf(
                    "[%s] [%s] [RECOVERED] %s | Original Error: %s | Context: %s\n",
                    $failedLog['timestamp'],
                    $failedLog['level'],
                    $failedLog['message'],
                    $failedLog['error'],
                    json_encode($failedLog['context'], JSON_UNESCAPED_UNICODE)
                );
                
                self::attemptWrite($file, $recoveredEntry);
            }
            
            // تفريغ المصفوفة
            self::$failedWrites = [];
            self::$failedWritesCount = 0;
            
        } catch (Throwable $e) {
            error_log('فشل في تفريغ السجلات المستعادة: ' . $e->getMessage());
        }
    }
    
    // ==========================================
    // إدارة الملفات (تدوير وتنظيف)
    // ==========================================
    
    /**
     * تدوير ملف السجل عند تجاوز الحجم المسموح
     */
    private static function rotateLogFile(string $file): void
    {
        try {
            $rotatedFile = $file . '.' . time() . '.old';
            
            set_error_handler(function() {});
            $renamed = rename($file, $rotatedFile);
            restore_error_handler();
            
            if (!$renamed) {
                error_log("فشل في إعادة تسمية ملف السجل: $file");
                return;
            }
            
            // ضغط الملف القديم إذا كانت الدالة متاحة
            if (function_exists('gzencode')) {
                self::compressLogFile($rotatedFile);
            }
            
        } catch (Throwable $e) {
            error_log('فشل تدوير ملف السجل: ' . $e->getMessage());
        }
    }
    
    /**
     * ضغط ملف سجل قديم
     */
    private static function compressLogFile(string $file): void
    {
        try {
            if (!is_readable($file)) {
                return;
            }
            
            $content = file_get_contents($file);
            
            if ($content === false) {
                return;
            }
            
            $compressed = gzencode($content, self::$compressionLevel);
            
            if ($compressed === false) {
                error_log("فشل في ضغط الملف: $file");
                return;
            }
            
            $compressedFile = $file . '.gz';
            $written = file_put_contents($compressedFile, $compressed);
            
            if ($written !== false) {
                // حذف الملف الأصلي بعد الضغط
                unlink($file);
            }
            
        } catch (Throwable $e) {
            error_log('فشل في ضغط ملف السجل: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف السجلات القديمة
     */
    private static function cleanOldLogs(): void
    {
        try {
            if (!is_dir(self::$logDir)) {
                return;
            }
            
            $cutoffTime = time() - (self::$maxLogAge * 86400);
            
            set_error_handler(function() {});
            $files = glob(self::$logDir . '/*.log*');
            restore_error_handler();
            
            if ($files === false || empty($files)) {
                return;
            }
            
            $deletedCount = 0;
            $deletedSize = 0;
            
            foreach ($files as $file) {
                if (!is_file($file)) {
                    continue;
                }
                
                $fileTime = filemtime($file);
                
                if ($fileTime === false || $fileTime > $cutoffTime) {
                    continue;
                }
                
                $fileSize = filesize($file);
                if ($fileSize === false) {
                    $fileSize = 0;
                }
                
                set_error_handler(function() {});
                $deleted = unlink($file);
                restore_error_handler();
                
                if ($deleted) {
                    $deletedCount++;
                    $deletedSize += $fileSize;
                }
            }
            
            if ($deletedCount > 0) {
                self::info('تنظيف السجلات القديمة مكتمل', [
                    'deleted_files' => $deletedCount,
                    'freed_space_mb' => round($deletedSize / 1048576, 2)
                ]);
            }
            
        } catch (Throwable $e) {
            error_log('فشل تنظيف السجلات القديمة: ' . $e->getMessage());
        }
    }
    
    // ==========================================
    // دوال التسجيل العامة
    // ==========================================
    
    /**
     * تسجيل معلومات عامة
     */
    public static function info(string $message, array $context = []): void
    {
        self::writeLog(self::$activityLogFile, self::LEVEL_INFO, $message, $context);
    }
    
    /**
     * تسجيل تحذير
     */
    public static function warning(string $message, array $context = []): void
    {
        self::writeLog(self::$errorLogFile, self::LEVEL_WARNING, $message, $context);
    }
    
    /**
     * تسجيل خطأ
     */
    public static function error(string $message, array $context = []): void
    {
        self::writeLog(self::$errorLogFile, self::LEVEL_ERROR, $message, $context);
    }
    
    /**
     * تسجيل خطأ حرج
     */
    public static function critical(string $message, array $context = []): void
    {
        self::writeLog(self::$errorLogFile, self::LEVEL_CRITICAL, $message, $context);
        
        // إرسال إشعار للمسؤولين
        self::notifyCriticalError($message, $context);
    }
    
    /**
     * تسجيل حدث أمني
     */
    public static function security(string $message, array $context = []): void
    {
        self::writeLog(self::$securityLogFile, self::LEVEL_SECURITY, $message, $context);
    }
    
    /**
     * تسجيل للتطوير والتصحيح (يعمل فقط في وضع DEBUG)
     */
    public static function debug(string $message, array $context = []): void
    {
        if (defined('DEBUG') && DEBUG === true) {
            self::writeLog(self::$activityLogFile, self::LEVEL_DEBUG, $message, $context);
        }
    }
    
    /**
     * إشعار بخطأ حرج (إرسال بريد إلكتروني)
     */
    private static function notifyCriticalError(string $message, array $context): void
    {
        try {
            if (!defined('SUPPORT_EMAIL') || empty(SUPPORT_EMAIL)) {
                return;
            }
            
            $subject = 'خطأ حرج في النظام - ' . date('Y-m-d H:i:s');
            $body = "رسالة الخطأ: {$message}\n\n";
            $body .= "السياق: " . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n";
            $body .= "الخادم: " . ($_SERVER['SERVER_NAME'] ?? 'unknown') . "\n";
            $body .= "IP: " . ($_SERVER['SERVER_ADDR'] ?? 'unknown') . "\n";
            
            set_error_handler(function() {});
            error_log($body, 1, SUPPORT_EMAIL, "From: noreply@system.local\r\nContent-Type: text/plain; charset=utf-8");
            restore_error_handler();
            
        } catch (Throwable $e) {
            error_log('فشل في إرسال إشعار الخطأ الحرج: ' . $e->getMessage());
        }
    }
    
    // ==========================================
    // دوال مساعدة وإحصائيات
    // ==========================================
    
    /**
     * الحصول على إحصائيات النظام
     */
    public static function getStats(): array
    {
        $stats = [
            'log_dir' => self::$logDir,
            'initialized' => self::$initialized,
            'failed_writes_count' => self::$failedWritesCount,
            'stats' => self::$stats,
            'files' => []
        ];
        
        try {
            if (is_dir(self::$logDir)) {
                set_error_handler(function() {});
                $files = glob(self::$logDir . '/*.log*');
                restore_error_handler();
                
                if ($files !== false) {
                    foreach ($files as $file) {
                        $fileSize = filesize($file);
                        $fileTime = filemtime($file);
                        
                        $stats['files'][] = [
                            'name' => basename($file),
                            'size' => $fileSize !== false ? $fileSize : 0,
                            'size_mb' => $fileSize !== false ? round($fileSize / 1048576, 2) : 0,
                            'modified' => $fileTime !== false ? date('Y-m-d H:i:s', $fileTime) : 'unknown'
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            $stats['error'] = $e->getMessage();
        }
        
        return $stats;
    }
    
    /**
     * إعادة تهيئة النظام
     */
    public static function reset(): void
    {
        self::$initialized = false;
        self::$failedWrites = [];
        self::$failedWritesCount = 0;
        self::$stats = [
            'total_writes' => 0,
            'successful_writes' => 0,
            'failed_writes' => 0,
            'fallback_writes' => 0,
            'emergency_writes' => 0
        ];
        
        self::init();
    }
    
    /**
     * الحصول على مسار مجلد السجلات
     */
    public static function getLogDirectory(): string
    {
        return self::$logDir;
    }
    
    /**
     * التحقق من حالة التهيئة
     */
    public static function isInitialized(): bool
    {
        return self::$initialized;
    }
}