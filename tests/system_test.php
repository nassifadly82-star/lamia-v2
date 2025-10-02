<?php
/**
 * نظام الاختبارات السريعة - لامايا نصيف 2.0
 * Quick System Tests
 * 
 * اختبارات سريعة للتحقق من صحة النظام والمكونات الأساسية
 * يمكن تشغيله من المتصفح أو سطر الأوامر
 * 
 * @package    LamiaNassif
 * @subpackage Tests
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

// تعيين حد الوقت
set_time_limit(300);
ini_set('memory_limit', '256M');

// تحميل الملفات الأساسية
$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';
require_once $APP . '/Logger.php';
require_once $APP . '/Integrations.php';

// تحميل ملفات الشخصية إذا كانت موجودة
$personalityFile = dirname(__DIR__) . '/personality/LamaiaAdvancedSystem.php';
$hasPersonality = file_exists($personalityFile);
if ($hasPersonality) {
    require_once $personalityFile;
}

/**
 * فئة الاختبارات السريعة
 */
class SystemTest
{
    private ?PDO $db = null;
    private array $results = [];
    private int $totalTests = 0;
    private int $passedTests = 0;
    private int $failedTests = 0;
    private float $startTime;
    private bool $isCLI;
    
    public function __construct()
    {
        $this->startTime = microtime(true);
        $this->isCLI = php_sapi_name() === 'cli';
        
        if (!$this->isCLI) {
            header('Content-Type: text/html; charset=utf-8');
        }
    }
    
    /**
     * تشغيل جميع الاختبارات
     */
    public function runAllTests(): void
    {
        $this->printHeader('🚀 بدء الاختبارات السريعة للنظام');
        
        // 1. اختبار PHP والإعدادات
        $this->testPHPConfiguration();
        
        // 2. اختبار قاعدة البيانات
        $this->testDatabaseConnection();
        
        // 3. اختبار الملفات الأساسية
        $this->testCoreFiles();
        
        // 4. اختبار المجلدات والصلاحيات
        $this->testDirectoriesAndPermissions();
        
        // 5. اختبار الوظائف الأساسية
        $this->testCoreFunctions();
        
        // 6. اختبار الجداول
        $this->testDatabaseTables();
        
        // 7. اختبار التكاملات
        $this->testIntegrations();
        
        // 8. اختبار شخصية لامايا
        $this->testLamaiaPersonality();
        
        // 9. اختبار الأمان
        $this->testSecurityFeatures();
        
        // 10. اختبار الأداء
        $this->testPerformance();
        
        // عرض الملخص
        $this->displaySummary();
    }
    
    /**
     * اختبار إعدادات PHP
     */
    private function testPHPConfiguration(): void
    {
        $this->printSection('⚙️ اختبار إعدادات PHP');
        
        // إصدار PHP
        $this->addResult(
            'PHP Version',
            version_compare(PHP_VERSION, '7.4.0', '>='),
            'PHP ' . PHP_VERSION,
            'يجب أن يكون PHP 7.4 أو أحدث'
        );
        
        // الامتدادات المطلوبة
        $requiredExtensions = ['pdo', 'pdo_mysql', 'json', 'mbstring', 'curl', 'openssl'];
        foreach ($requiredExtensions as $ext) {
            $this->addResult(
                "Extension: {$ext}",
                extension_loaded($ext),
                'متوفر',
                "الامتداد {$ext} غير مثبت"
            );
        }
        
        // إعدادات PHP الهامة
        $this->addResult(
            'file_uploads',
            ini_get('file_uploads') == 1,
            'مفعّل',
            'رفع الملفات معطل'
        );
        
        $maxUpload = ini_get('upload_max_filesize');
        $this->addResult(
            'upload_max_filesize',
            true,
            $maxUpload,
            ''
        );
        
        $postMaxSize = ini_get('post_max_size');
        $this->addResult(
            'post_max_size',
            true,
            $postMaxSize,
            ''
        );
        
        $memoryLimit = ini_get('memory_limit');
        $this->addResult(
            'memory_limit',
            true,
            $memoryLimit,
            ''
        );
    }
    
    /**
     * اختبار الاتصال بقاعدة البيانات
     */
    private function testDatabaseConnection(): void
    {
        $this->printSection('🗄️ اختبار قاعدة البيانات');
        
        try {
            $this->db = DB::pdo();
            
            // اختبار الاتصال
            $stmt = $this->db->query("SELECT 1 as test");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $this->addResult(
                'الاتصال بقاعدة البيانات',
                $result['test'] === 1,
                'متصل بنجاح',
                'فشل الاتصال بقاعدة البيانات'
            );
            
            // معلومات قاعدة البيانات
            $stmt = $this->db->query("SELECT DATABASE() as db_name");
            $dbInfo = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $this->addResult(
                'اسم قاعدة البيانات',
                !empty($dbInfo['db_name']),
                $dbInfo['db_name'] ?? 'غير معروف',
                'لم يتم تحديد قاعدة البيانات'
            );
            
            // نسخة MySQL
            $stmt = $this->db->query("SELECT VERSION() as version");
            $versionInfo = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $this->addResult(
                'إصدار MySQL',
                true,
                $versionInfo['version'] ?? 'غير معروف',
                ''
            );
            
            // حجم قاعدة البيانات
            $stmt = $this->db->query("
                SELECT 
                    SUM(data_length + index_length) / 1024 / 1024 AS size_mb 
                FROM information_schema.TABLES 
                WHERE table_schema = DATABASE()
            ");
            $sizeInfo = $stmt->fetch(PDO::FETCH_ASSOC);
            $sizeMB = round($sizeInfo['size_mb'] ?? 0, 2);
            
            $this->addResult(
                'حجم قاعدة البيانات',
                true,
                "{$sizeMB} MB",
                ''
            );
            
            // عدد الجداول
            $stmt = $this->db->query("SHOW TABLES");
            $tableCount = $stmt->rowCount();
            
            $this->addResult(
                'عدد الجداول',
                $tableCount > 0,
                "{$tableCount} جدول",
                'لا توجد جداول في قاعدة البيانات'
            );
            
        } catch (Exception $e) {
            $this->addResult(
                'الاتصال بقاعدة البيانات',
                false,
                'فشل',
                $e->getMessage()
            );
        }
    }
    
    /**
     * اختبار الملفات الأساسية
     */
    private function testCoreFiles(): void
    {
        $this->printSection('📄 اختبار الملفات الأساسية');
        
        $coreFiles = [
            'app/config.php' => 'ملف الإعدادات',
            'app/DB.php' => 'مدير قاعدة البيانات',
            'app/Security.php' => 'وحدة الأمان',
            'app/Helpers.php' => 'الدوال المساعدة',
            'app/Logger.php' => 'نظام السجلات',
            'app/ErrorHandler.php' => 'معالج الأخطاء',
            'app/i18n.php' => 'نظام اللغات',
            'app/Integrations.php' => 'نظام التكاملات',
            'admin/dashboard.php' => 'لوحة التحكم',
            'admin/_layout.php' => 'قالب الإدارة',
            'index.php' => 'الصفحة الرئيسية'
        ];
        
        foreach ($coreFiles as $file => $description) {
            $fullPath = dirname(__DIR__) . '/' . $file;
            $exists = file_exists($fullPath);
            $readable = $exists ? is_readable($fullPath) : false;
            
            $this->addResult(
                $description,
                $exists && $readable,
                $exists ? 'موجود وقابل للقراءة' : 'غير موجود',
                $exists ? ($readable ? '' : 'الملف غير قابل للقراءة') : "الملف {$file} غير موجود"
            );
        }
    }
    
    /**
     * اختبار المجلدات والصلاحيات
     */
    private function testDirectoriesAndPermissions(): void
    {
        $this->printSection('📁 اختبار المجلدات والصلاحيات');
        
        $directories = [
            'storage' => 'مجلد التخزين الرئيسي',
            'storage/logs' => 'مجلد السجلات',
            'storage/backups' => 'مجلد النسخ الاحتياطي',
            'storage/uploads' => 'مجلد الملفات المرفوعة',
            'storage/exports' => 'مجلد التصديرات',
            'storage/training_books' => 'مجلد كتب التدريب',
            'storage/code_backups' => 'نسخ احتياطية للكود',
            'storage/test_reports' => 'تقارير الاختبارات'
        ];
        
        foreach ($directories as $dir => $description) {
            $fullPath = dirname(__DIR__) . '/' . $dir;
            
            // التحقق من وجود المجلد
            $exists = is_dir($fullPath);
            
            // إنشاء المجلد إذا لم يكن موجوداً
            if (!$exists) {
                $exists = @mkdir($fullPath, 0755, true);
            }
            
            // التحقق من صلاحيات الكتابة
            $writable = $exists ? is_writable($fullPath) : false;
            
            $status = $exists ? ($writable ? 'موجود وقابل للكتابة' : 'موجود لكن غير قابل للكتابة') : 'غير موجود';
            
            $this->addResult(
                $description,
                $exists && $writable,
                $status,
                !$exists ? "فشل إنشاء {$dir}" : (!$writable ? "المجلد {$dir} غير قابل للكتابة" : '')
            );
        }
    }
    
    /**
     * اختبار الوظائف الأساسية
     */
    private function testCoreFunctions(): void
    {
        $this->printSection('🔧 اختبار الوظائف الأساسية');
        
        // اختبار Security
        try {
            $testString = "<script>alert('xss')</script>";
            $cleaned = Security::sanitizeInput($testString);
            $xssProtected = strpos($cleaned, '<script>') === false;
            
            $this->addResult(
                'Security::sanitizeInput',
                $xssProtected,
                'يعمل بشكل صحيح',
                'فشل في تنظيف XSS'
            );
        } catch (Exception $e) {
            $this->addResult('Security::sanitizeInput', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار Helpers
        try {
            $email = 'test@example.com';
            $isValid = Helpers::validateEmail($email);
            
            $this->addResult(
                'Helpers::validateEmail',
                $isValid === true,
                'يعمل بشكل صحيح',
                'فشل في التحقق من البريد الإلكتروني'
            );
        } catch (Exception $e) {
            $this->addResult('Helpers::validateEmail', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار Logger
        try {
            Logger::info('System test log entry', ['test' => true]);
            $logDir = dirname(__DIR__) . '/storage/logs';
            $logFile = $logDir . '/' . date('Y-m-d') . '.log';
            $logExists = file_exists($logFile);
            
            $this->addResult(
                'Logger::log',
                $logExists,
                'يعمل بشكل صحيح',
                'فشل في إنشاء ملف السجل'
            );
        } catch (Exception $e) {
            $this->addResult('Logger::log', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار تشفير كلمة المرور
        try {
            $password = 'TestPassword123!';
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $verified = password_verify($password, $hash);
            
            $this->addResult(
                'Password Hashing',
                $verified === true,
                'يعمل بشكل صحيح',
                'فشل في تشفير/التحقق من كلمة المرور'
            );
        } catch (Exception $e) {
            $this->addResult('Password Hashing', false, 'خطأ', $e->getMessage());
        }
    }
    
    /**
     * اختبار جداول قاعدة البيانات
     */
    private function testDatabaseTables(): void
    {
        $this->printSection('🗃️ اختبار جداول قاعدة البيانات');
        
        if (!$this->db) {
            $this->addResult('اختبار الجداول', false, 'تخطي', 'لا يوجد اتصال بقاعدة البيانات');
            return;
        }
        
        $requiredTables = [
            'users' => 'جدول المستخدمين',
            'properties' => 'جدول العقارات',
            'chatbot_conversations' => 'محادثات الشات بوت',
            'chatbot_messages' => 'رسائل الشات بوت',
            'lamaia_personality' => 'شخصية لامايا',
            'lamaia_context_memory' => 'ذاكرة السياق',
            'lamaia_learning_patterns' => 'أنماط التعلم',
            'lamaia_books_knowledge' => 'معرفة الكتب',
            'lamaia_interaction_analysis' => 'تحليل التفاعلات',
            'lamaia_system_settings' => 'إعدادات النظام',
            'connectors' => 'الموصلات',
            'smart_notifications' => 'الإشعارات الذكية',
            'export_logs' => 'سجلات التصدير'
        ];
        
        foreach ($requiredTables as $table => $description) {
            try {
                $stmt = $this->db->prepare("SHOW TABLES LIKE ?");
                $stmt->execute([$table]);
                $exists = $stmt->rowCount() > 0;
                
                // إذا كان الجدول موجوداً، احصل على عدد الصفوف
                $rowCount = 0;
                if ($exists) {
                    $countStmt = $this->db->query("SELECT COUNT(*) as count FROM `{$table}`");
                    $countResult = $countStmt->fetch(PDO::FETCH_ASSOC);
                    $rowCount = $countResult['count'] ?? 0;
                }
                
                $this->addResult(
                    $description,
                    $exists,
                    $exists ? "موجود ({$rowCount} صف)" : 'غير موجود',
                    !$exists ? "الجدول {$table} مفقود" : ''
                );
                
            } catch (Exception $e) {
                $this->addResult($description, false, 'خطأ', $e->getMessage());
            }
        }
    }
    
    /**
     * اختبار التكاملات
     */
    private function testIntegrations(): void
    {
        $this->printSection('🔗 اختبار التكاملات');
        
        if (!$this->db) {
            $this->addResult('اختبار التكاملات', false, 'تخطي', 'لا يوجد اتصال بقاعدة البيانات');
            return;
        }
        
        // اختبار وجود فئة Integrations
        try {
            $exists = class_exists('Integrations');
            $this->addResult(
                'فئة Integrations',
                $exists,
                $exists ? 'موجودة' : 'غير موجودة',
                !$exists ? 'فئة Integrations غير موجودة' : ''
            );
        } catch (Exception $e) {
            $this->addResult('فئة Integrations', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار الموصلات في قاعدة البيانات
        try {
            $stmt = $this->db->query("SELECT COUNT(*) as count FROM connectors");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $connectorCount = $result['count'] ?? 0;
            
            $this->addResult(
                'الموصلات المثبتة',
                true,
                "{$connectorCount} موصل",
                ''
            );
        } catch (Exception $e) {
            $this->addResult('الموصلات المثبتة', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار ملفات التكامل
        $integrationFiles = [
            'integrations/UnifiedCommunicationConnector.php' => 'موصل الاتصالات الموحد',
            'adapters/WhatsAppAdapter.php' => 'محول WhatsApp'
        ];
        
        foreach ($integrationFiles as $file => $description) {
            $fullPath = dirname(__DIR__) . '/' . $file;
            $exists = file_exists($fullPath);
            
            $this->addResult(
                $description,
                $exists,
                $exists ? 'موجود' : 'غير موجود',
                !$exists ? "الملف {$file} غير موجود" : ''
            );
        }
    }
    
    /**
     * اختبار شخصية لامايا
     */
    private function testLamaiaPersonality(): void
    {
        $this->printSection('🤖 اختبار شخصية لامايا');
        
        global $hasPersonality;
        
        if (!$hasPersonality) {
            $this->addResult(
                'ملف LamaiaAdvancedSystem',
                false,
                'غير موجود',
                'ملف personality/LamaiaAdvancedSystem.php غير موجود'
            );
            return;
        }
        
        $this->addResult(
            'ملف LamaiaAdvancedSystem',
            true,
            'موجود',
            ''
        );
        
        if (!$this->db) {
            $this->addResult('اختبار الشخصية', false, 'تخطي', 'لا يوجد اتصال بقاعدة البيانات');
            return;
        }
        
        // اختبار تهيئة النظام
        try {
            $lamaia = new Lamaia\Personality\LamaiaAdvancedSystem($this->db);
            
            $this->addResult(
                'تهيئة LamaiaAdvancedSystem',
                true,
                'نجح',
                ''
            );
            
            // اختبار معالجة رسالة بسيطة
            try {
                $response = $lamaia->processMessage('مرحبا', 1, 'test_session_' . time());
                $hasContent = isset($response['content']) && !empty($response['content']);
                
                $this->addResult(
                    'معالجة رسالة اختبارية',
                    $hasContent,
                    $hasContent ? 'نجح - تم إنشاء رد' : 'فشل',
                    !$hasContent ? 'فشل في إنشاء رد على الرسالة' : ''
                );
                
            } catch (Exception $e) {
                $this->addResult('معالجة رسالة اختبارية', false, 'خطأ', $e->getMessage());
            }
            
        } catch (Exception $e) {
            $this->addResult('تهيئة LamaiaAdvancedSystem', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار بيانات الشخصية في قاعدة البيانات
        try {
            $stmt = $this->db->query("SELECT COUNT(*) as count FROM lamaia_personality WHERE is_active = TRUE");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $count = $result['count'] ?? 0;
            
            $this->addResult(
                'بيانات الشخصية النشطة',
                $count > 0,
                $count > 0 ? "{$count} شخصية نشطة" : 'لا توجد شخصية نشطة',
                $count === 0 ? 'لا توجد شخصية نشطة في قاعدة البيانات' : ''
            );
        } catch (Exception $e) {
            $this->addResult('بيانات الشخصية النشطة', false, 'خطأ', $e->getMessage());
        }
    }
    
    /**
     * اختبار ميزات الأمان
     */
    private function testSecurityFeatures(): void
    {
        $this->printSection('🔒 اختبار ميزات الأمان');
        
        // اختبار حماية XSS
        try {
            $xssAttempt = '<script>alert("XSS")</script>';
            $cleaned = Security::sanitizeInput($xssAttempt);
            $protected = strpos($cleaned, '<script>') === false;
            
            $this->addResult(
                'حماية XSS',
                $protected,
                $protected ? 'فعّال' : 'غير فعّال',
                !$protected ? 'حماية XSS لا تعمل بشكل صحيح' : ''
            );
        } catch (Exception $e) {
            $this->addResult('حماية XSS', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار تنظيف اسم المستخدم
        try {
            $username = "admin<script>";
            $cleaned = Security::sanitizeUsername($username);
            $isClean = preg_match('/^[a-zA-Z0-9_]+$/', $cleaned);
            
            $this->addResult(
                'تنظيف اسم المستخدم',
                $isClean,
                $isClean ? 'يعمل بشكل صحيح' : 'غير صحيح',
                !$isClean ? 'فشل في تنظيف اسم المستخدم' : ''
            );
        } catch (Exception $e) {
            $this->addResult('تنظيف اسم المستخدم', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار توليد Token
        try {
            $token = Security::generateToken(32);
            $validLength = strlen($token) === 64; // hex = 2 chars per byte
            
            $this->addResult(
                'توليد Token',
                $validLength,
                $validLength ? 'يعمل بشكل صحيح' : 'طول غير صحيح',
                !$validLength ? 'طول Token غير صحيح' : ''
            );
        } catch (Exception $e) {
            $this->addResult('توليد Token', false, 'خطأ', $e->getMessage());
        }
        
        // اختبار إعدادات الجلسة
        try {
            $cookieParams = session_get_cookie_params();
            $httponly = $cookieParams['httponly'] ?? false;
            
            $this->addResult(
                'HttpOnly Cookies',
                $httponly === true,
                $httponly ? 'مفعّل' : 'غير مفعّل',
                !$httponly ? 'HttpOnly غير مفعّل للجلسات' : ''
            );
        } catch (Exception $e) {
            $this->addResult('HttpOnly Cookies', false, 'خطأ', $e->getMessage());
        }
    }
    
    /**
     * اختبار الأداء
     */
    private function testPerformance(): void
    {
        $this->printSection('⚡ اختبار الأداء');
        
        // اختبار استخدام الذاكرة
        $memory = memory_get_usage(true);
        $memoryMB = round($memory / 1024 / 1024, 2);
        $memoryOK = $memoryMB < 128;
        
        $this->addResult(
            'استخدام الذاكرة',
            $memoryOK,
            "{$memoryMB} MB",
            !$memoryOK ? "استخدام ذاكرة عالي: {$memoryMB}MB" : ''
        );
        
        // اختبار سرعة قاعدة البيانات
        if ($this->db) {
            try {
                $start = microtime(true);
                for ($i = 0; $i < 50; $i++) {
                    $this->db->query("SELECT 1");
                }
                $time = (microtime(true) - $start) * 1000;
                $timeOK = $time < 500;
                
                $this->addResult(
                    'سرعة قاعدة البيانات',
                    $timeOK,
                    round($time, 2) . "ms لـ 50 استعلام",
                    !$timeOK ? "بطيء: {$time}ms" : ''
                );
            } catch (Exception $e) {
                $this->addResult('سرعة قاعدة البيانات', false, 'خطأ', $e->getMessage());
            }
        }
        
        // اختبار سرعة الملفات
        try {
            $testFile = dirname(__DIR__) . '/storage/test_' . time() . '.tmp';
            $testData = str_repeat('test', 1000);
            
            $start = microtime(true);
            file_put_contents($testFile, $testData);
            $writeTime = (microtime(true) - $start) * 1000;
            
            $start = microtime(true);
            $readData = file_get_contents($testFile);
            $readTime = (microtime(true) - $start) * 1000;
            
            @unlink($testFile);
            
            $totalTime = $writeTime + $readTime;
            $fileOK = $totalTime < 50;
            
            $this->addResult(
                'سرعة عمليات الملفات',
                $fileOK,
                round($totalTime, 2) . "ms (كتابة + قراءة)",
                !$fileOK ? "بطيء: {$totalTime}ms" : ''
            );
        } catch (Exception $e) {
            $this->addResult('سرعة عمليات الملفات', false, 'خطأ', $e->getMessage());
        }
    }
    
    /**
     * إضافة نتيجة اختبار
     */
    private function addResult(string $name, bool $passed, string $value, string $error): void
    {
        $this->totalTests++;
        if ($passed) {
            $this->passedTests++;
        } else {
            $this->failedTests++;
        }
        
        $this->results[] = [
            'name' => $name,
            'passed' => $passed,
            'value' => $value,
            'error' => $error
        ];
        
        $icon = $passed ? '✅' : '❌';
        $status = $passed ? 'نجح' : 'فشل';
        
        if ($this->isCLI) {
            echo "  {$icon} {$name}: {$value}\n";
            if (!$passed && !empty($error)) {
                echo "     ⚠️  {$error}\n";
            }
        }
    }
    
    /**
     * طباعة رأس القسم
     */
    private function printSection(string $title): void
    {
        if ($this->isCLI) {
            echo "\n{$title}\n";
            echo str_repeat("-", 80) . "\n";
        }
    }
    
    /**
     * طباعة رأس الصفحة
     */
    private function printHeader(string $title): void
    {
        if ($this->isCLI) {
            echo "\n" . str_repeat("=", 80) . "\n";
            echo "{$title}\n";
            echo str_repeat("=", 80) . "\n";
        }
    }
    
    /**
     * عرض الملخص النهائي
     */
    private function displaySummary(): void
    {
        $totalTime = round((microtime(true) - $this->startTime) * 1000, 2);
        $successRate = $this->totalTests > 0 
            ? round(($this->passedTests / $this->totalTests) * 100, 2) 
            : 0;
        
        if ($this->isCLI) {
            // ملخص CLI
            echo "\n" . str_repeat("=", 80) . "\n";
            echo "📊 ملخص الاختبارات\n";
            echo str_repeat("=", 80) . "\n\n";
            echo "إجمالي الاختبارات: {$this->totalTests}\n";
            echo "✅ نجح: {$this->passedTests}\n";
            echo "❌ فشل: {$this->failedTests}\n";
            echo "نسبة النجاح: {$successRate}%\n";
            echo "⏱️ الوقت: {$totalTime}ms\n\n";
            
            if ($successRate >= 95) {
                echo "🎉 النظام في حالة ممتازة!\n";
            } elseif ($successRate >= 80) {
                echo "✅ النظام يعمل بشكل جيد\n";
            } elseif ($successRate >= 60) {
                echo "⚠️  النظام يحتاج إلى بعض الإصلاحات\n";
            } else {
                echo "❌ النظام يحتاج إلى صيانة عاجلة\n";
            }
            
            echo str_repeat("=", 80) . "\n";
        } else {
            // ملخص HTML
            $this->displayHTMLResults($totalTime, $successRate);
        }
    }
    
    /**
     * عرض النتائج بتنسيق HTML
     */
    private function displayHTMLResults(float $totalTime, float $successRate): void
    {
        ?>
        <!DOCTYPE html>
        <html lang="ar" dir="rtl">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>نتائج اختبار النظام</title>
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; padding: 20px; }
                .container { max-width: 1200px; margin: 0 auto; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 12px; margin-bottom: 30px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
                .header h1 { font-size: 28px; margin-bottom: 10px; }
                .header p { opacity: 0.9; }
                .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
                .stat-card { background: white; padding: 20px; border-radius: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
                .stat-card .label { font-size: 14px; color: #6b7280; margin-bottom: 8px; }
                .stat-card .value { font-size: 32px; font-weight: bold; color: #1f2937; }
                .stat-card.success .value { color: #10b981; }
                .stat-card.failed .value { color: #ef4444; }
                .stat-card.rate .value { color: #3b82f6; }
                .results { background: white; border-radius: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); overflow: hidden; }
                .results-header { background: #f9fafb; padding: 20px; border-bottom: 1px solid #e5e7eb; }
                .results-header h2 { font-size: 20px; color: #1f2937; }
                .result-item { padding: 15px 20px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; }
                .result-item:last-child { border-bottom: none; }
                .result-item:hover { background: #f9fafb; }
                .result-name { font-weight: 500; color: #374151; }
                .result-value { color: #6b7280; font-size: 14px; }
                .result-status { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
                .result-status.passed { background: #d1fae5; color: #065f46; }
                .result-status.failed { background: #fee2e2; color: #991b1b; }
                .result-error { color: #dc2626; font-size: 12px; margin-top: 4px; }
                .status-badge { display: inline-block; padding: 8px 20px; border-radius: 20px; font-weight: 600; margin-top: 10px; }
                .status-excellent { background: #d1fae5; color: #065f46; }
                .status-good { background: #dbeafe; color: #1e40af; }
                .status-warning { background: #fef3c7; color: #92400e; }
                .status-critical { background: #fee2e2; color: #991b1b; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🚀 نتائج اختبار النظام</h1>
                    <p>نظام لامايا نصيف 2.0 - <?= date('Y-m-d H:i:s') ?></p>
                </div>
                
                <div class="summary">
                    <div class="stat-card">
                        <div class="label">إجمالي الاختبارات</div>
                        <div class="value"><?= $this->totalTests ?></div>
                    </div>
                    <div class="stat-card success">
                        <div class="label">✅ نجح</div>
                        <div class="value"><?= $this->passedTests ?></div>
                    </div>
                    <div class="stat-card failed">
                        <div class="label">❌ فشل</div>
                        <div class="value"><?= $this->failedTests ?></div>
                    </div>
                    <div class="stat-card rate">
                        <div class="label">نسبة النجاح</div>
                        <div class="value"><?= $successRate ?>%</div>
                    </div>
                    <div class="stat-card">
                        <div class="label">⏱️ الوقت</div>
                        <div class="value" style="font-size: 24px;"><?= $totalTime ?>ms</div>
                    </div>
                </div>
                
                <div style="text-align: center; margin-bottom: 30px;">
                    <?php
                    if ($successRate >= 95) {
                        echo '<span class="status-badge status-excellent">🎉 النظام في حالة ممتازة!</span>';
                    } elseif ($successRate >= 80) {
                        echo '<span class="status-badge status-good">✅ النظام يعمل بشكل جيد</span>';
                    } elseif ($successRate >= 60) {
                        echo '<span class="status-badge status-warning">⚠️  النظام يحتاج إلى بعض الإصلاحات</span>';
                    } else {
                        echo '<span class="status-badge status-critical">❌ النظام يحتاج إلى صيانة عاجلة</span>';
                    }
                    ?>
                </div>
                
                <div class="results">
                    <div class="results-header">
                        <h2>📋 تفاصيل الاختبارات</h2>
                    </div>
                    <?php foreach ($this->results as $result): ?>
                    <div class="result-item">
                        <div style="flex: 1;">
                            <div class="result-name"><?= htmlspecialchars($result['name']) ?></div>
                            <?php if (!empty($result['value'])): ?>
                            <div class="result-value"><?= htmlspecialchars($result['value']) ?></div>
                            <?php endif; ?>
                            <?php if (!$result['passed'] && !empty($result['error'])): ?>
                            <div class="result-error">⚠️ <?= htmlspecialchars($result['error']) ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="result-status <?= $result['passed'] ? 'passed' : 'failed' ?>">
                            <?= $result['passed'] ? 'نجح' : 'فشل' ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </body>
        </html>
        <?php
    }
}

// ==========================================
// تشغيل الاختبارات
// ==========================================

$test = new SystemTest();
$test->runAllTests();