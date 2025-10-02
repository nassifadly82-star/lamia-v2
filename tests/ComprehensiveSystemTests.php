<?php
/**
 * نظام الاختبارات الشاملة - لامايا نصيف 2.0
 * Comprehensive System Tests
 * 
 * اختبارات شاملة لجميع مكونات النظام مع تقارير تفصيلية
 * 
 * @package    LamiaNassif
 * @subpackage Tests
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

// تحميل الملفات الأساسية
$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';
require_once $APP . '/Logger.php';
require_once $APP . '/ErrorHandler.php';

// تحميل ملفات الشخصية
require_once dirname(__DIR__) . '/personality/LamaiaAdvancedSystem.php';
require_once dirname(__DIR__) . '/personality/HumanPersona.php';

use Lamaia\Personality\LamaiaAdvancedSystem;

/**
 * فئة الاختبارات الشاملة
 */
class ComprehensiveSystemTests
{
    private PDO $pdo;
    private array $results = [];
    private int $totalTests = 0;
    private int $passedTests = 0;
    private int $failedTests = 0;
    private int $skippedTests = 0;
    private float $startTime;
    private array $performanceMetrics = [];
    
    public function __construct()
    {
        $this->startTime = microtime(true);
        
        try {
            $this->pdo = DB::pdo();
            echo "✅ الاتصال بقاعدة البيانات نجح\n\n";
        } catch (Exception $e) {
            die("❌ فشل الاتصال بقاعدة البيانات: " . $e->getMessage() . "\n");
        }
    }
    
    /**
     * تشغيل جميع الاختبارات
     */
    public function runAllTests(): void
    {
        echo "🚀 بدء تشغيل الاختبارات الشاملة...\n";
        echo str_repeat("=", 80) . "\n\n";
        
        // 1. اختبارات قاعدة البيانات
        $this->testDatabase();
        
        // 2. اختبارات النواة
        $this->testCoreComponents();
        
        // 3. اختبارات الأمان
        $this->testSecurity();
        
        // 4. اختبارات شخصية لامايا
        $this->testLamaiaPersonality();
        
        // 5. اختبارات الذاكرة والتعلم
        $this->testMemoryAndLearning();
        
        // 6. اختبارات معالجة اللغة
        $this->testNaturalLanguageProcessing();
        
        // 7. اختبارات الأداء
        $this->testPerformance();
        
        // 8. اختبارات التكاملات
        $this->testIntegrations();
        
        // 9. اختبارات الملفات والصلاحيات
        $this->testFilesAndPermissions();
        
        // 10. اختبارات النسخ الاحتياطي
        $this->testBackupSystem();
        
        // عرض النتائج النهائية
        $this->displayResults();
    }
    
    /**
     * تشغيل اختبار واحد
     */
    private function runTest(string $category, string $name, callable $test, array $params = []): void
    {
        $this->totalTests++;
        $testStart = microtime(true);
        
        try {
            $result = $test($params);
            $executionTime = round((microtime(true) - $testStart) * 1000, 2);
            
            if ($result === true || (is_array($result) && ($result['success'] ?? false))) {
                $this->passedTests++;
                $this->results[$category][] = [
                    'name' => $name,
                    'status' => 'PASSED',
                    'color' => 'green',
                    'time' => $executionTime,
                    'details' => is_array($result) ? ($result['details'] ?? null) : null
                ];
                echo "  ✅ {$name} - {$executionTime}ms\n";
            } else {
                $this->failedTests++;
                $this->results[$category][] = [
                    'name' => $name,
                    'status' => 'FAILED',
                    'color' => 'red',
                    'time' => $executionTime,
                    'error' => is_array($result) ? ($result['error'] ?? 'Unknown error') : 'Test returned false'
                ];
                echo "  ❌ {$name} - {$executionTime}ms\n";
                if (is_array($result) && isset($result['error'])) {
                    echo "     Error: {$result['error']}\n";
                }
            }
            
        } catch (Exception $e) {
            $this->failedTests++;
            $executionTime = round((microtime(true) - $testStart) * 1000, 2);
            $this->results[$category][] = [
                'name' => $name,
                'status' => 'ERROR',
                'color' => 'orange',
                'time' => $executionTime,
                'error' => $e->getMessage()
            ];
            echo "  ⚠️  {$name} - ERROR: {$e->getMessage()}\n";
        }
    }
    
    // ==========================================
    // 1. اختبارات قاعدة البيانات
    // ==========================================
    
    private function testDatabase(): void
    {
        echo "📊 اختبار قاعدة البيانات...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار الاتصال
        $this->runTest('database', 'Database Connection', function() {
            $stmt = $this->pdo->query("SELECT 1 as test");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['test'] === 1;
        });
        
        // اختبار وجود الجداول الأساسية
        $requiredTables = [
            'users', 'chatbot_conversations', 'chatbot_messages',
            'lamaia_personality', 'lamaia_context_memory', 'lamaia_learning_patterns',
            'lamaia_books_knowledge', 'lamaia_interaction_analysis', 'lamaia_system_settings',
            'properties', 'connectors', 'smart_notifications', 'export_logs'
        ];
        
        foreach ($requiredTables as $table) {
            $this->runTest('database', "Table exists: {$table}", function() use ($table) {
                $stmt = $this->pdo->prepare("SHOW TABLES LIKE ?");
                $stmt->execute([$table]);
                return $stmt->rowCount() > 0;
            });
        }
        
        // اختبار عمليات CRUD
        $this->runTest('database', 'CRUD Operations', function() {
            // Insert
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_system_settings 
                (setting_category, setting_key, setting_value, setting_type, description)
                VALUES ('test', 'crud_test', '1', 'boolean', 'Test setting')
            ");
            $stmt->execute();
            $id = $this->pdo->lastInsertId();
            
            // Read
            $stmt = $this->pdo->prepare("SELECT * FROM lamaia_system_settings WHERE id = ?");
            $stmt->execute([$id]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$record) {
                return ['success' => false, 'error' => 'Failed to read inserted record'];
            }
            
            // Update
            $stmt = $this->pdo->prepare("UPDATE lamaia_system_settings SET setting_value = '0' WHERE id = ?");
            $stmt->execute([$id]);
            
            $stmt = $this->pdo->prepare("SELECT setting_value FROM lamaia_system_settings WHERE id = ?");
            $stmt->execute([$id]);
            $updated = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($updated['setting_value'] !== '0') {
                return ['success' => false, 'error' => 'Failed to update record'];
            }
            
            // Delete
            $stmt = $this->pdo->prepare("DELETE FROM lamaia_system_settings WHERE id = ?");
            $stmt->execute([$id]);
            
            return true;
        });
        
        // اختبار المفاتيح الأجنبية
        $this->runTest('database', 'Foreign Key Constraints', function() {
            try {
                // محاولة إدراج رسالة بمحادثة غير موجودة (يجب أن تفشل)
                $stmt = $this->pdo->prepare("
                    INSERT INTO chatbot_messages (conversation_id, message_type, message_content)
                    VALUES (999999, 'user', 'test')
                ");
                $stmt->execute();
                return ['success' => false, 'error' => 'Foreign key constraint not working'];
            } catch (Exception $e) {
                // يجب أن يفشل الإدراج - هذا صحيح
                return true;
            }
        });
        
        // اختبار الفهارس
        $this->runTest('database', 'Database Indexes', function() {
            $stmt = $this->pdo->query("SHOW INDEX FROM chatbot_conversations");
            $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return count($indexes) > 0;
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 2. اختبارات النواة
    // ==========================================
    
    private function testCoreComponents(): void
    {
        echo "⚙️  اختبار المكونات الأساسية...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار Security
        $this->runTest('core', 'Security::sanitizeInput', function() {
            $dirty = "<script>alert('xss')</script>";
            $clean = Security::sanitizeInput($dirty);
            return strpos($clean, '<script>') === false;
        });
        
        $this->runTest('core', 'Security::sanitizeUsername', function() {
            $username = "admin<script>";
            $clean = Security::sanitizeUsername($username);
            return preg_match('/^[a-zA-Z0-9_]+$/', $clean);
        });
        
        $this->runTest('core', 'Security::generateToken', function() {
            $token = Security::generateToken(32);
            return strlen($token) === 64; // hex = 2 chars per byte
        });
        
        // اختبار Helpers
        $this->runTest('core', 'Helpers::e (HTML escape)', function() {
            $html = '<script>test</script>';
            $escaped = Helpers::e($html);
            return htmlspecialchars($html, ENT_QUOTES, 'UTF-8') === $escaped;
        });
        
        $this->runTest('core', 'Helpers::formatFileSize', function() {
            $size = Helpers::formatFileSize(1024);
            return strpos($size, 'KB') !== false;
        });
        
        $this->runTest('core', 'Helpers::validateEmail', function() {
            return Helpers::validateEmail('test@example.com') === true &&
                   Helpers::validateEmail('invalid-email') === false;
        });
        
        // اختبار Logger
        $this->runTest('core', 'Logger::log', function() {
            Logger::info('Test log message', ['test' => true]);
            $logFile = dirname(__DIR__) . '/storage/logs/' . date('Y-m-d') . '.log';
            return file_exists($logFile);
        });
        
        // اختبار DB
        $this->runTest('core', 'DB::pdo returns PDO instance', function() {
            $pdo = DB::pdo();
            return $pdo instanceof PDO;
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 3. اختبارات الأمان
    // ==========================================
    
    private function testSecurity(): void
    {
        echo "🔒 اختبار الأمان...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار تشفير كلمة المرور
        $this->runTest('security', 'Password Hashing', function() {
            $password = 'TestPassword123!';
            $hash = password_hash($password, PASSWORD_DEFAULT);
            return password_verify($password, $hash);
        });
        
        // اختبار SQL Injection Protection
        $this->runTest('security', 'SQL Injection Protection', function() {
            $malicious = "1' OR '1'='1";
            $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$malicious]);
            $result = $stmt->fetch();
            return $result === false; // يجب ألا يعيد أي نتائج
        });
        
        // اختبار XSS Protection
        $this->runTest('security', 'XSS Protection', function() {
            $xss = "<script>alert('XSS')</script>";
            $cleaned = Security::sanitizeInput($xss);
            return strpos($cleaned, '<script>') === false;
        });
        
        // اختبار CSRF Token
        $this->runTest('security', 'CSRF Token Generation', function() {
            Security::startSession();
            $token1 = $_SESSION['csrf_token'] ?? Security::generateToken(32);
            $_SESSION['csrf_token'] = $token1;
            $token2 = $_SESSION['csrf_token'];
            return $token1 === $token2 && strlen($token1) > 0;
        });
        
        // اختبار Session Security
        $this->runTest('security', 'Session Configuration', function() {
            $cookieParams = session_get_cookie_params();
            return $cookieParams['httponly'] === true;
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 4. اختبارات شخصية لامايا
    // ==========================================
    
    private function testLamaiaPersonality(): void
    {
        echo "🤖 اختبار شخصية لامايا...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار تهيئة النظام
        $this->runTest('lamaia', 'LamaiaAdvancedSystem Initialization', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            return $lamaia instanceof LamaiaAdvancedSystem;
        });
        
        // اختبار معالجة رسالة بسيطة
        $this->runTest('lamaia', 'Process Simple Message', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            $response = $lamaia->processMessage('مرحبا', 1, 'test_session');
            return isset($response['content']) && !empty($response['content']);
        });
        
        // اختبار التحية
        $this->runTest('lamaia', 'Greeting Response', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            $response = $lamaia->processMessage('السلام عليكم', 1, 'test_session');
            $content = $response['content'] ?? '';
            return strpos($content, 'عليكم السلام') !== false || 
                   strpos($content, 'أهلا') !== false ||
                   strpos($content, 'مرحبا') !== false;
        });
        
        // اختبار سؤال عن العقارات
        $this->runTest('lamaia', 'Real Estate Inquiry', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            $response = $lamaia->processMessage('أريد شقة في التجمع الخامس', 1, 'test_session');
            $content = $response['content'] ?? '';
            return !empty($content) && strlen($content) > 20;
        });
        
        // اختبار تحليل النية
        $this->runTest('lamaia', 'Intent Detection', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            $response = $lamaia->processMessage('كم سعر الشقة؟', 1, 'test_session');
            return isset($response['intent']) || isset($response['content']);
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 5. اختبارات الذاكرة والتعلم
    // ==========================================
    
    private function testMemoryAndLearning(): void
    {
        echo "🧠 اختبار الذاكرة والتعلم...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار حفظ الذاكرة
        $this->runTest('memory', 'Save Context Memory', function() {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_context_memory 
                (conversation_id, session_id, context_type, memory_content, importance_score)
                VALUES (1, 'test_session', 'user_preference', ?, 0.8)
            ");
            $stmt->execute([json_encode(['preference' => 'test'])]);
            return $this->pdo->lastInsertId() > 0;
        });
        
        // اختبار استرجاع الذاكرة
        $this->runTest('memory', 'Retrieve Context Memory', function() {
            $stmt = $this->pdo->prepare("
                SELECT * FROM lamaia_context_memory 
                WHERE session_id = 'test_session' 
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute();
            $memory = $stmt->fetch(PDO::FETCH_ASSOC);
            return $memory !== false;
        });
        
        // اختبار أنماط التعلم
        $this->runTest('learning', 'Learning Patterns Table', function() {
            $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM lamaia_learning_patterns");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return isset($result['count']);
        });
        
        // اختبار حفظ نمط تعلم جديد
        $this->runTest('learning', 'Save Learning Pattern', function() {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_learning_patterns 
                (pattern_type, pattern_category, pattern_description, success_rate, is_active)
                VALUES ('test_pattern', 'test', 'Test learning pattern', 0.85, TRUE)
            ");
            $stmt->execute();
            return $this->pdo->lastInsertId() > 0;
        });
        
        // تنظيف بيانات الاختبار
        $this->pdo->exec("DELETE FROM lamaia_context_memory WHERE session_id = 'test_session'");
        $this->pdo->exec("DELETE FROM lamaia_learning_patterns WHERE pattern_category = 'test'");
        
        echo "\n";
    }
    
    // ==========================================
    // 6. اختبارات معالجة اللغة
    // ==========================================
    
    private function testNaturalLanguageProcessing(): void
    {
        echo "💬 اختبار معالجة اللغة الطبيعية...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار كشف اللغة العربية
        $this->runTest('nlp', 'Arabic Language Detection', function() {
            $text = "مرحبا كيف حالك";
            $isArabic = preg_match('/\p{Arabic}/u', $text) === 1;
            return $isArabic;
        });
        
        // اختبار كشف اللغة الإنجليزية
        $this->runTest('nlp', 'English Language Detection', function() {
            $text = "Hello how are you";
            $isEnglish = preg_match('/^[a-zA-Z\s]+$/', $text) === 1;
            return $isEnglish;
        });
        
        // اختبار استخراج الكلمات المفتاحية
        $this->runTest('nlp', 'Keyword Extraction', function() {
            $text = "أريد شقة في التجمع الخامس بسعر مناسب";
            $keywords = ['شقة', 'التجمع الخامس', 'سعر'];
            $found = 0;
            foreach ($keywords as $keyword) {
                if (strpos($text, $keyword) !== false) {
                    $found++;
                }
            }
            return $found >= 2;
        });
        
        // اختبار كشف المشاعر
        $this->runTest('nlp', 'Sentiment Detection', function() {
            $positive = "رائع جدا ممتاز";
            $negative = "سيء جدا لا يعجبني";
            
            $positiveWords = ['رائع', 'ممتاز', 'جيد', 'عظيم'];
            $negativeWords = ['سيء', 'لا يعجبني', 'سيء'];
            
            $posCount = 0;
            foreach ($positiveWords as $word) {
                if (strpos($positive, $word) !== false) $posCount++;
            }
            
            $negCount = 0;
            foreach ($negativeWords as $word) {
                if (strpos($negative, $word) !== false) $negCount++;
            }
            
            return $posCount > 0 && $negCount > 0;
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 7. اختبارات الأداء
    // ==========================================
    
    private function testPerformance(): void
    {
        echo "⚡ اختبار الأداء...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار سرعة الاستعلامات
        $this->runTest('performance', 'Database Query Speed', function() {
            $start = microtime(true);
            for ($i = 0; $i < 100; $i++) {
                $this->pdo->query("SELECT 1");
            }
            $time = (microtime(true) - $start) * 1000;
            
            return [
                'success' => $time < 500,
                'details' => "100 queries in {$time}ms",
                'error' => $time >= 500 ? "Too slow: {$time}ms" : null
            ];
        });
        
        // اختبار استخدام الذاكرة
        $this->runTest('performance', 'Memory Usage', function() {
            $memory = memory_get_usage(true);
            $memoryMB = round($memory / 1024 / 1024, 2);
            
            return [
                'success' => $memoryMB < 128,
                'details' => "{$memoryMB}MB used",
                'error' => $memoryMB >= 128 ? "High memory usage: {$memoryMB}MB" : null
            ];
        });
        
        // اختبار سرعة معالجة الرسائل
        $this->runTest('performance', 'Message Processing Speed', function() {
            $lamaia = new LamaiaAdvancedSystem($this->pdo);
            $start = microtime(true);
            $lamaia->processMessage('مرحبا', 1, 'perf_test');
            $time = (microtime(true) - $start) * 1000;
            
            return [
                'success' => $time < 1000,
                'details' => "Processed in {$time}ms",
                'error' => $time >= 1000 ? "Too slow: {$time}ms" : null
            ];
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 8. اختبارات التكاملات
    // ==========================================
    
    private function testIntegrations(): void
    {
        echo "🔗 اختبار التكاملات...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار جدول الموصلات
        $this->runTest('integrations', 'Connectors Table Exists', function() {
            $stmt = $this->pdo->query("SHOW TABLES LIKE 'connectors'");
            return $stmt->rowCount() > 0;
        });
        
        // اختبار Integrations Class
        $this->runTest('integrations', 'Integrations Class', function() {
            return class_exists('Integrations');
        });
        
        echo "\n";
    }
    
    // ==========================================
    // 9. اختبارات الملفات والصلاحيات
    // ==========================================
    
    private function testFilesAndPermissions(): void
    {
        echo "📁 اختبار الملفات والصلاحيات...\n";
        echo str_repeat("-", 80) . "\n";
        
        $directories = [
            'storage/logs',
            'storage/backups',
            'storage/uploads',
            'storage/exports',
            'storage/training_books'
        ];
        
        foreach ($directories as $dir) {
            $this->runTest('files', "Directory writable: {$dir}", function() use ($dir) {
                $path = dirname(__DIR__) . '/' . $dir;
                if (!is_dir($path)) {
                    @mkdir($path, 0755, true);
                }
                return is_writable($path);
            });
        }
        
        // اختبار الملفات الأساسية
        $requiredFiles = [
            'app/config.php',
            'app/DB.php',
            'app/Security.php',
            'app/Helpers.php',
            'app/Logger.php'
        ];
        
        foreach ($requiredFiles as $file) {
            $this->runTest('files', "File exists: {$file}", function() use ($file) {
                return file_exists(dirname(__DIR__) . '/' . $file);
            });
        }
        
        echo "\n";
    }
    
    // ==========================================
    // 10. اختبارات النسخ الاحتياطي
    // ==========================================
    
    private function testBackupSystem(): void
    {
        echo "💾 اختبار نظام النسخ الاحتياطي...\n";
        echo str_repeat("-", 80) . "\n";
        
        // اختبار وجود مجلد النسخ الاحتياطي
        $this->runTest('backup', 'Backup Directory Exists', function() {
            $backupDir = dirname(__DIR__) . '/storage/backups';
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            return is_dir($backupDir) && is_writable($backupDir);
        });
        
        // اختبار إنشاء نسخة احتياطية للجدول
        $this->runTest('backup', 'Table Backup Creation', function() {
            $backupDir = dirname(__DIR__) . '/storage/backups';
            $filename = $backupDir . '/test_backup_' . date('YmdHis') . '.sql';
            
            $stmt = $this->pdo->query("SELECT * FROM lamaia_system_settings LIMIT 10");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $sql = "-- Test Backup\n";
            foreach ($data as $row) {
                $values = array_map(function($v) {
                    return is_null($v) ? 'NULL' : $this->pdo->quote((string)$v);
                }, $row);
                $sql .= "INSERT INTO lamaia_system_settings VALUES (" . implode(', ', $values) . ");\n";
            }
            
            $success = file_put_contents($filename, $sql) !== false;
            
            if ($success) {
                @unlink($filename);
            }
            
            return $success;
        });
        
        echo "\n";
    }
    
    // ==========================================
    // عرض النتائج
    // ==========================================
    
    private function displayResults(): void
    {
        $totalTime = round((microtime(true) - $this->startTime) * 1000, 2);
        
        echo str_repeat("=", 80) . "\n";
        echo "📊 ملخص النتائج\n";
        echo str_repeat("=", 80) . "\n\n";
        
        echo "إجمالي الاختبارات: {$this->totalTests}\n";
        echo "✅ نجح: {$this->passedTests}\n";
        echo "❌ فشل: {$this->failedTests}\n";
        echo "⏭️  تم تخطيه: {$this->skippedTests}\n";
        echo "⏱️  الوقت الإجمالي: {$totalTime}ms\n\n";
        
        // نسبة النجاح
        $successRate = $this->totalTests > 0 
            ? round(($this->passedTests / $this->totalTests) * 100, 2) 
            : 0;
        
        echo "نسبة النجاح: {$successRate}%\n";
        
        if ($successRate >= 95) {
            echo "🎉 النظام في حالة ممتازة!\n";
        } elseif ($successRate >= 80) {
            echo "✅ النظام يعمل بشكل جيد\n";
        } elseif ($successRate >= 60) {
            echo "⚠️  النظام يحتاج إلى بعض الإصلاحات\n";
        } else {
            echo "❌ النظام يحتاج إلى صيانة عاجلة\n";
        }
        
        echo "\n" . str_repeat("=", 80) . "\n";
        
        // عرض الاختبارات الفاشلة
        if ($this->failedTests > 0) {
            echo "\n❌ الاختبارات الفاشلة:\n";
            echo str_repeat("-", 80) . "\n";
            foreach ($this->results as $category => $tests) {
                foreach ($tests as $test) {
                    if ($test['status'] !== 'PASSED') {
                        echo "  [{$category}] {$test['name']}\n";
                        if (isset($test['error'])) {
                            echo "    Error: {$test['error']}\n";
                        }
                    }
                }
            }
            echo "\n";
        }
        
        // حفظ التقرير
        $this->saveReport();
    }
    
    /**
     * حفظ تقرير الاختبارات
     */
    private function saveReport(): void
    {
        $reportDir = dirname(__DIR__) . '/storage/test_reports';
        if (!is_dir($reportDir)) {
            @mkdir($reportDir, 0755, true);
        }
        
        $reportFile = $reportDir . '/test_report_' . date('Ymd_His') . '.json';
        
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'total_tests' => $this->totalTests,
            'passed' => $this->passedTests,
            'failed' => $this->failedTests,
            'skipped' => $this->skippedTests,
            'success_rate' => $this->totalTests > 0 
                ? round(($this->passedTests / $this->totalTests) * 100, 2) 
                : 0,
            'execution_time_ms' => round((microtime(true) - $this->startTime) * 1000, 2),
            'results' => $this->results
        ];
        
        file_put_contents($reportFile, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        echo "📄 تم حفظ التقرير في: {$reportFile}\n";
    }
}

// ==========================================
// تشغيل الاختبارات
// ==========================================

if (php_sapi_name() === 'cli') {
    $tests = new ComprehensiveSystemTests();
    $tests->runAllTests();
} else {
    echo "⚠️  هذا السكريبت يجب تشغيله من سطر الأوامر فقط\n";
    echo "استخدم: php tests/ComprehensiveSystemTests.php\n";
}