<?php
declare(strict_types=1);

/**
 * معالج Meta Webhook المحسّن والمتكامل
 * meta_webhook.php - Enhanced & Integrated Meta Webhook Handler
 * 
 * @package    LamiaNassif
 * @version    2.2 - Complete Integration
 * @author     21ST Systems
 * @created    2025-10-01
 * @description معالج محسّن لرسائل Meta/Facebook مع تكامل كامل مع النظام
 * 
 * المميزات:
 * ✅ معالجة شاملة للأخطاء مع إعادة المحاولة الذكية
 * ✅ نظام قائمة انتظار للرسائل الفاشلة
 * ✅ إعادة الاتصال التلقائي بقاعدة البيانات
 * ✅ التحقق من التوقيع (Signature Validation)
 * ✅ تسجيل شامل لجميع الأحداث
 * ✅ تكامل كامل مع schema.sql الفعلي
 * ✅ دالة processQueue() لمعالجة الرسائل المؤجلة
 * ✅ حفظ Raw payloads (اختياري)
 * ✅ إحصائيات مفصلة
 */

// ==========================================
// تحميل الملفات المطلوبة
// ==========================================

$APP = dirname(__DIR__) . '/app';

require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Logger.php';
require_once $APP . '/Helpers.php';

// تهيئة نظام التسجيل
Logger::init();

// ==========================================
// فئة معالج Meta Webhook - OOP كامل
// ==========================================

/**
 * فئة معالج رسائل Meta/Facebook Webhook
 */
class MetaWebhookHandler
{
    // ==========================================
    // الخصائص
    // ==========================================
    
    private ?PDO $pdo = null;
    private array $config;
    private string $verifyToken;
    private string $appSecret;
    private string $queueDir;
    
    // إعدادات إعادة المحاولة
    private int $maxRetries = 3;
    private int $retryDelay = 2; // ثواني
    private float $retryBackoff = 1.5;
    
    // إحصائيات
    private array $stats = [
        'messages_received' => 0,
        'messages_processed' => 0,
        'messages_failed' => 0,
        'messages_queued' => 0,
        'comments_processed' => 0,
        'postbacks_processed' => 0,
        'database_reconnections' => 0
    ];
    
    // حالة النظام
    private bool $initialized = false;
    private bool $databaseAvailable = false;
    
    // ==========================================
    // البناء والتهيئة
    // ==========================================
    
    /**
     * بناء المعالج وتهيئة المكونات
     */
    public function __construct()
    {
        try {
            Logger::info('بدء تهيئة Meta Webhook Handler', [
                'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown',
                'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
            
            // الاتصال بقاعدة البيانات
            $this->pdo = $this->initializeDatabase();
            
            // تحميل الإعدادات
            $this->config = $this->loadConfiguration();
            
            // تحميل بيانات الأمان
            $this->verifyToken = defined('VERIFY_TOKEN') ? VERIFY_TOKEN : '';
            $this->appSecret = defined('APP_SECRET') ? APP_SECRET : '';
            
            // إعداد مجلد قائمة الانتظار
            $this->queueDir = dirname(__DIR__) . '/storage/webhook_queue';
            $this->ensureQueueDirectory();
            
            $this->initialized = true;
            
            Logger::info('Meta Webhook Handler تم تهيئته بنجاح', [
                'database_available' => $this->databaseAvailable,
                'queue_dir' => $this->queueDir
            ]);
            
        } catch (Throwable $e) {
            Logger::critical('فشل في تهيئة Meta Webhook Handler', [
                'error' => $e->getMessage()
            ]);
            
            $this->handleInitializationFailure($e);
        }
    }
    
    /**
     * تهيئة الاتصال بقاعدة البيانات مع إعادة المحاولة
     */
    private function initializeDatabase(): PDO
    {
        $attempts = 0;
        $lastError = null;
        $currentDelay = $this->retryDelay;
        
        while ($attempts < $this->maxRetries) {
            try {
                Logger::debug('محاولة الاتصال بقاعدة البيانات', [
                    'attempt' => $attempts + 1
                ]);
                
                $pdo = DB::pdo();
                
                // اختبار الاتصال
                $stmt = $pdo->query('SELECT 1 as test');
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($result['test'] !== 1) {
                    throw new PDOException('فشل اختبار الاتصال');
                }
                
                $this->databaseAvailable = true;
                
                Logger::info('تم الاتصال بقاعدة البيانات بنجاح', [
                    'attempt' => $attempts + 1
                ]);
                
                return $pdo;
                
            } catch (PDOException $e) {
                $attempts++;
                $lastError = $e;
                $this->databaseAvailable = false;
                
                Logger::warning('فشلت محاولة الاتصال بقاعدة البيانات', [
                    'attempt' => $attempts,
                    'error' => $e->getMessage()
                ]);
                
                if ($attempts < $this->maxRetries) {
                    sleep($currentDelay);
                    $currentDelay = (int)($currentDelay * $this->retryBackoff);
                }
            }
        }
        
        Logger::critical('فشل كامل في الاتصال بقاعدة البيانات', [
            'attempts' => $this->maxRetries,
            'last_error' => $lastError ? $lastError->getMessage() : null
        ]);
        
        throw new RuntimeException('فشل الاتصال بقاعدة البيانات بعد ' . $this->maxRetries . ' محاولات');
    }
    
    /**
     * إعادة الاتصال بقاعدة البيانات
     */
    private function reconnectDatabase(): bool
    {
        try {
            Logger::info('محاولة إعادة الاتصال بقاعدة البيانات');
            
            $this->pdo = $this->initializeDatabase();
            $this->stats['database_reconnections']++;
            
            Logger::info('تم إعادة الاتصال بنجاح', [
                'reconnections_count' => $this->stats['database_reconnections']
            ]);
            
            return true;
            
        } catch (Throwable $e) {
            Logger::error('فشل في إعادة الاتصال', [
                'error' => $e->getMessage()
            ]);
            
            return false;
        }
    }
    
    /**
     * تحميل الإعدادات
     */
    private function loadConfiguration(): array
    {
        $defaultConfig = [
            'enabled' => true,
            'log_all_requests' => true,
            'validate_signature' => true,
            'save_raw_payload' => false,
            'process_immediately' => true
        ];
        
        if (!$this->databaseAvailable || !$this->pdo) {
            return $defaultConfig;
        }
        
        try {
            // التحقق من وجود جدول system_state
            $stmt = $this->pdo->query("SHOW TABLES LIKE 'system_state'");
            if ($stmt->rowCount() === 0) {
                return $defaultConfig;
            }
            
            $stmt = $this->pdo->prepare("
                SELECT k, v FROM system_state 
                WHERE k LIKE 'webhook_%'
            ");
            
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            foreach ($settings as $key => $value) {
                $cleanKey = str_replace('webhook_', '', $key);
                $defaultConfig[$cleanKey] = $value === '1' || $value === 'true';
            }
            
            return $defaultConfig;
            
        } catch (PDOException $e) {
            Logger::warning('فشل في تحميل الإعدادات', [
                'error' => $e->getMessage()
            ]);
            
            return $defaultConfig;
        }
    }
    
    /**
     * التأكد من وجود مجلد قائمة الانتظار
     */
    private function ensureQueueDirectory(): void
    {
        try {
            if (!is_dir($this->queueDir)) {
                mkdir($this->queueDir, 0755, true);
                Logger::info('تم إنشاء مجلد قائمة الانتظار');
            }
            
            if (!is_writable($this->queueDir)) {
                chmod($this->queueDir, 0755);
                
                if (!is_writable($this->queueDir)) {
                    throw new RuntimeException('مجلد قائمة الانتظار غير قابل للكتابة');
                }
            }
            
        } catch (Throwable $e) {
            Logger::error('فشل في إعداد مجلد قائمة الانتظار', [
                'error' => $e->getMessage()
            ]);
            
            // استخدام مجلد مؤقت
            $this->queueDir = sys_get_temp_dir() . '/meta_webhook_queue';
            
            try {
                if (!is_dir($this->queueDir)) {
                    mkdir($this->queueDir, 0755, true);
                }
                
                Logger::warning('استخدام مجلد مؤقت', [
                    'path' => $this->queueDir
                ]);
                
            } catch (Throwable $e2) {
                Logger::critical('فشل في إنشاء مجلد مؤقت');
            }
        }
    }
    
    /**
     * معالجة فشل التهيئة
     */
    private function handleInitializationFailure(Throwable $e): void
    {
        $this->initialized = false;
        
        // تسجيل طوارئ
        $emergencyLog = sys_get_temp_dir() . '/meta_webhook_emergency_' . date('Ymd') . '.log';
        $logEntry = sprintf(
            "[%s] INITIALIZATION FAILURE: %s\n",
            date('Y-m-d H:i:s'),
            $e->getMessage()
        );
        
        file_put_contents($emergencyLog, $logEntry, FILE_APPEND);
        
        try {
            $this->pdo = new PDO('sqlite::memory:');
            $this->databaseAvailable = false;
        } catch (Throwable $e2) {
            $this->pdo = null;
            $this->databaseAvailable = false;
        }
    }
    
    // ==========================================
    // معالجة الطلبات
    // ==========================================
    
    /**
     * معالجة طلب Webhook الوارد
     */
    public function handle(): void
    {
        try {
            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            
            Logger::info('تم استلام طلب Webhook', [
                'method' => $method,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
            
            if (!$this->config['enabled']) {
                $this->sendResponse(503, ['error' => 'Service unavailable']);
                return;
            }
            
            if ($method === 'GET') {
                $this->handleVerification();
            } elseif ($method === 'POST') {
                $this->handleMessage();
            } else {
                $this->sendResponse(405, ['error' => 'Method not allowed']);
            }
            
        } catch (Throwable $e) {
            Logger::critical('Webhook handler crashed', [
                'error' => $e->getMessage()
            ]);
            
            $this->sendResponse(500, ['error' => 'Internal server error']);
        }
    }
    
    /**
     * معالجة التحقق
     */
    private function handleVerification(): void
    {
        try {
            $mode = $_GET['hub_mode'] ?? '';
            $token = $_GET['hub_verify_token'] ?? '';
            $challenge = $_GET['hub_challenge'] ?? '';
            
            Logger::info('طلب تحقق', [
                'mode' => $mode
            ]);
            
            if ($mode === 'subscribe' && $token === $this->verifyToken) {
                Logger::info('التحقق نجح');
                
                http_response_code(200);
                echo $challenge;
                exit;
            } else {
                Logger::security('فشل التحقق', [
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ]);
                
                http_response_code(403);
                echo 'Verification failed';
                exit;
            }
            
        } catch (Throwable $e) {
            Logger::error('خطأ في التحقق', [
                'error' => $e->getMessage()
            ]);
            
            http_response_code(500);
            exit;
        }
    }
    
    /**
     * معالجة رسالة واردة
     */
    private function handleMessage(): void
    {
        try {
            $input = file_get_contents('php://input');
            
            if (empty($input)) {
                $this->sendResponse(400, ['error' => 'Empty payload']);
                return;
            }
            
            $data = json_decode($input, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                Logger::error('JSON غير صالح', [
                    'error' => json_last_error_msg()
                ]);
                
                $this->sendResponse(400, ['error' => 'Invalid JSON']);
                return;
            }
            
            // التحقق من التوقيع
            if ($this->config['validate_signature']) {
                if (!$this->validateSignature($input)) {
                    Logger::security('توقيع غير صالح', [
                        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                    ]);
                    
                    $this->sendResponse(403, ['error' => 'Invalid signature']);
                    return;
                }
            }
            
            // حفظ Raw payload إذا كان مفعلاً
            if ($this->config['save_raw_payload']) {
                $this->saveRawPayload($input);
            }
            
            // معالجة البيانات
            $this->stats['messages_received']++;
            $this->processWebhookData($data);
            
            $this->sendResponse(200, [
                'status' => 'success',
                'processed' => true
            ]);
            
        } catch (Throwable $e) {
            Logger::error('فشل في معالجة الرسالة', [
                'error' => $e->getMessage()
            ]);
            
            if (isset($input)) {
                $this->queueFailedMessage($input, $e->getMessage());
            }
            
            $this->sendResponse(200, [
                'status' => 'queued'
            ]);
        }
    }
    
    /**
     * التحقق من التوقيع
     */
    private function validateSignature(string $payload): bool
    {
        try {
            if (empty($this->appSecret)) {
                Logger::warning('APP_SECRET غير معرّف');
                return true;
            }
            
            $signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
            
            if (empty($signature)) {
                return false;
            }
            
            $expectedSignature = 'sha256=' . hash_hmac('sha256', $payload, $this->appSecret);
            
            return hash_equals($expectedSignature, $signature);
            
        } catch (Throwable $e) {
            Logger::error('فشل التحقق من التوقيع', [
                'error' => $e->getMessage()
            ]);
            
            return false;
        }
    }
    
    /**
     * حفظ Raw payload
     */
    private function saveRawPayload(string $payload): void
    {
        try {
            $rawDir = $this->queueDir . '/raw_payloads';
            
            if (!is_dir($rawDir)) {
                mkdir($rawDir, 0755, true);
            }
            
            $filename = sprintf(
                'payload_%s_%s.json',
                date('Ymd_His'),
                substr(md5($payload), 0, 8)
            );
            
            file_put_contents($rawDir . '/' . $filename, $payload);
            
            Logger::debug('تم حفظ Raw payload');
            
        } catch (Throwable $e) {
            Logger::warning('فشل حفظ Raw payload');
        }
    }
    
    // ==========================================
    // معالجة البيانات - متكامل مع schema.sql
    // ==========================================
    
    /**
     * معالجة بيانات الـ Webhook
     */
    private function processWebhookData(array $data): void
    {
        if (!isset($data['entry']) || !is_array($data['entry'])) {
            Logger::warning('بنية Webhook غير صالحة');
            return;
        }
        
        $processedCount = 0;
        $failedCount = 0;
        
        foreach ($data['entry'] as $index => $entry) {
            try {
                $this->processEntry($entry);
                $processedCount++;
            } catch (Throwable $e) {
                $failedCount++;
                
                Logger::error("فشل معالجة إدخال #{$index}", [
                    'error' => $e->getMessage()
                ]);
                
                $this->queueFailedEntry($entry, $e->getMessage());
            }
        }
        
        $this->stats['messages_processed'] += $processedCount;
        $this->stats['messages_failed'] += $failedCount;
        
        Logger::info('اكتملت المعالجة', [
            'processed' => $processedCount,
            'failed' => $failedCount
        ]);
    }
    
    /**
     * معالجة إدخال واحد
     */
    private function processEntry(array $entry): void
    {
        $pageId = $entry['id'] ?? 'unknown';
        $entryTime = $entry['time'] ?? time();
        
        // معالجة الرسائل (Messenger)
        if (!empty($entry['messaging']) && is_array($entry['messaging'])) {
            foreach ($entry['messaging'] as $messaging) {
                try {
                    $this->processMessaging($messaging, $pageId, $entryTime);
                } catch (Throwable $e) {
                    Logger::error('فشل معالجة messaging', [
                        'error' => $e->getMessage()
                    ]);
                    throw $e;
                }
            }
        }
        
        // معالجة التغييرات (Comments)
        if (!empty($entry['changes']) && is_array($entry['changes'])) {
            foreach ($entry['changes'] as $change) {
                try {
                    $this->processChange($change, $pageId);
                } catch (Throwable $e) {
                    Logger::error('فشل معالجة change', [
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }
    }
    
    /**
     * معالجة messaging مع Retry
     */
    private function processMessaging(array $messaging, string $pageId, int $entryTime): void
    {
        $attempts = 0;
        $lastError = null;
        $currentDelay = $this->retryDelay;
        
        while ($attempts < $this->maxRetries) {
            try {
                $this->saveMessagingToDatabase($messaging, $pageId, $entryTime);
                return;
                
            } catch (PDOException $e) {
                $attempts++;
                $lastError = $e;
                
                Logger::warning('فشلت محاولة حفظ messaging', [
                    'attempt' => $attempts,
                    'error' => $e->getMessage()
                ]);
                
                if ($attempts < $this->maxRetries) {
                    if ($this->isDatabaseConnectionError($e)) {
                        if ($this->reconnectDatabase()) {
                            continue;
                        }
                    }
                    
                    sleep($currentDelay);
                    $currentDelay = (int)($currentDelay * $this->retryBackoff);
                }
            }
        }
        
        throw new RuntimeException('فشل حفظ messaging بعد ' . $this->maxRetries . ' محاولات');
    }
    
    /**
     * حفظ messaging في قاعدة البيانات - متوافق مع schema.sql
     */
    private function saveMessagingToDatabase(array $messaging, string $pageId, int $entryTime): void
    {
        if (!$this->databaseAvailable || !$this->pdo) {
            throw new RuntimeException('قاعدة البيانات غير متاحة');
        }
        
        $senderId = $messaging['sender']['id'] ?? '';
        $timestamp = $messaging['timestamp'] ?? ($entryTime * 1000);
        
        if (empty($senderId)) {
            throw new InvalidArgumentException('معرف المرسل مفقود');
        }
        
        $messageText = '';
        $messageType = 'text';
        $metadata = ['page_id' => $pageId];
        
        // استخراج محتوى الرسالة
        if (isset($messaging['message'])) {
            $message = $messaging['message'];
            $messageText = $message['text'] ?? '';
            
            if (isset($message['attachments'])) {
                $messageType = $message['attachments'][0]['type'] ?? 'attachment';
                $metadata['attachments'] = $message['attachments'];
            }
        } elseif (isset($messaging['postback'])) {
            $messageType = 'postback';
            $messageText = $messaging['postback']['title'] ?? $messaging['postback']['payload'] ?? '';
            $metadata['postback'] = $messaging['postback'];
            $this->stats['postbacks_processed']++;
        }
        
        // حفظ في messages_log
        $stmt = $this->pdo->prepare("
            INSERT INTO messages_log (
                channel,
                channel_user_id,
                direction,
                message_type,
                text,
                metadata,
                processed,
                created_at
            ) VALUES (
                'messenger',
                :sender,
                'in',
                :type,
                :text,
                :metadata,
                0,
                FROM_UNIXTIME(:timestamp / 1000)
            )
        ");
        
        $executed = $stmt->execute([
            ':sender' => $senderId,
            ':type' => $messageType,
            ':text' => $messageText,
            ':metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
            ':timestamp' => $timestamp
        ]);
        
        if (!$executed) {
            throw new PDOException('فشل حفظ messaging');
        }
        
        // تحديث المحادثة
        $this->updateConversation('messenger', $senderId, $messageText);
        
        Logger::info('تم حفظ messaging بنجاح', [
            'sender' => $senderId,
            'type' => $messageType
        ]);
    }
    
    /**
     * معالجة change (تعليقات)
     */
    private function processChange(array $change, string $pageId): void
    {
        $field = $change['field'] ?? '';
        $value = $change['value'] ?? [];
        
        // تعليقات Facebook
        if ($field === 'feed' && isset($value['item']) && $value['item'] === 'comment') {
            $this->saveFacebookComment($value, $pageId);
            $this->stats['comments_processed']++;
        }
        
        // تعليقات Instagram
        elseif ($field === 'comments' && !empty($value['text'])) {
            $this->saveInstagramComment($value, $pageId);
            $this->stats['comments_processed']++;
        }
    }
    
    /**
     * حفظ تعليق Facebook - متوافق مع schema.sql
     */
    private function saveFacebookComment(array $value, string $pageId): void
    {
        if (!$this->databaseAvailable || !$this->pdo) {
            return;
        }
        
        try {
            $commentId = $value['comment_id'] ?? '';
            $postId = $value['post_id'] ?? '';
            $parentId = $value['parent_id'] ?? null;
            $authorId = $value['from']['id'] ?? 'unknown';
            $authorName = $value['from']['name'] ?? 'Unknown';
            $message = $value['message'] ?? '';
            $createdTime = $value['created_time'] ?? time();
            
            if (empty($message)) {
                return;
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO page_comments (
                    platform,
                    page_id,
                    post_id,
                    comment_id,
                    parent_comment_id,
                    author_id,
                    author_name,
                    message,
                    created_at
                ) VALUES (
                    'facebook',
                    :page_id,
                    :post_id,
                    :comment_id,
                    :parent_id,
                    :author_id,
                    :author_name,
                    :message,
                    :created
                )
                ON DUPLICATE KEY UPDATE
                message = VALUES(message),
                updated_at = NOW()
            ");
            
            $stmt->execute([
                ':page_id' => $pageId,
                ':post_id' => $postId,
                ':comment_id' => $commentId,
                ':parent_id' => $parentId,
                ':author_id' => $authorId,
                ':author_name' => $authorName,
                ':message' => $message,
                ':created' => date('Y-m-d H:i:s', is_numeric($createdTime) ? $createdTime : strtotime($createdTime))
            ]);
            
            Logger::info('تم حفظ تعليق Facebook', [
                'comment_id' => $commentId
            ]);
            
        } catch (PDOException $e) {
            Logger::error('فشل حفظ تعليق Facebook', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * حفظ تعليق Instagram
     */
    private function saveInstagramComment(array $value, string $pageId): void
    {
        if (!$this->databaseAvailable || !$this->pdo) {
            return;
        }
        
        try {
            $commentId = $value['id'] ?? '';
            $mediaId = $value['media']['id'] ?? '';
            $text = $value['text'] ?? '';
            $userId = $value['from']['id'] ?? 'unknown';
            $username = $value['from']['username'] ?? 'unknown';
            $timestamp = $value['created_time'] ?? time();
            
            if (empty($text)) {
                return;
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO page_comments (
                    platform,
                    page_id,
                    post_id,
                    comment_id,
                    author_id,
                    author_name,
                    message,
                    created_at
                ) VALUES (
                    'instagram',
                    :page_id,
                    :media_id,
                    :comment_id,
                    :user_id,
                    :username,
                    :text,
                    :created
                )
                ON DUPLICATE KEY UPDATE
                message = VALUES(message),
                updated_at = NOW()
            ");
            
            $stmt->execute([
                ':page_id' => $pageId,
                ':media_id' => $mediaId,
                ':comment_id' => $commentId,
                ':user_id' => $userId,
                ':username' => $username,
                ':text' => $text,
                ':created' => date('Y-m-d H:i:s', is_numeric($timestamp) ? $timestamp : strtotime($timestamp))
            ]);
            
            Logger::info('تم حفظ تعليق Instagram');
            
        } catch (PDOException $e) {
            Logger::error('فشل حفظ تعليق Instagram', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تحديث المحادثة
     */
    private function updateConversation(string $platform, string $userId, string $lastMessage): void
    {
        if (!$this->databaseAvailable || !$this->pdo) {
            return;
        }
        
        try {
            // التحقق من وجود جدول conversations
            $stmt = $this->pdo->query("SHOW TABLES LIKE 'conversations'");
            if ($stmt->rowCount() === 0) {
                return;
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO conversations (
                    platform,
                    user_id,
                    last_message,
                    last_message_at,
                    message_count,
                    status,
                    created_at,
                    updated_at
                ) VALUES (
                    :platform,
                    :user_id,
                    :message,
                    NOW(),
                    1,
                    'active',
                    NOW(),
                    NOW()
                )
                ON DUPLICATE KEY UPDATE
                last_message = VALUES(last_message),
                last_message_at = NOW(),
                message_count = message_count + 1,
                updated_at = NOW()
            ");
            
            $stmt->execute([
                ':platform' => $platform,
                ':user_id' => $userId,
                ':message' => substr($lastMessage, 0, 500)
            ]);
            
        } catch (PDOException $e) {
            Logger::debug('فشل تحديث conversation', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * التحقق من خطأ الاتصال
     */
    private function isDatabaseConnectionError(PDOException $e): bool
    {
        $connectionErrors = [2002, 2003, 2006, 2013, 1040, 1053];
        return in_array((int)$e->getCode(), $connectionErrors, true);
    }
    
    // ==========================================
    // قائمة الانتظار
    // ==========================================
    
    /**
     * حفظ رسالة فاشلة في قائمة الانتظار
     */
    private function queueFailedMessage(string $payload, string $error): void
    {
        try {
            $filename = sprintf(
                'failed_message_%s_%s.json',
                date('Ymd_His'),
                substr(md5($payload), 0, 8)
            );
            
            $queueData = [
                'timestamp' => date('Y-m-d H:i:s'),
                'error' => $error,
                'payload' => $payload,
                'retry_count' => 0,
                'next_retry' => date('Y-m-d H:i:s', strtotime('+5 minutes'))
            ];
            
            $filepath = $this->queueDir . '/' . $filename;
            file_put_contents($filepath, json_encode($queueData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            
            $this->stats['messages_queued']++;
            
            Logger::info('تم حفظ رسالة في قائمة الانتظار', [
                'file' => $filename
            ]);
            
        } catch (Throwable $e) {
            Logger::error('فشل حفظ في قائمة الانتظار', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * حفظ إدخال فاشل
     */
    private function queueFailedEntry(array $entry, string $error): void
    {
        try {
            $filename = sprintf(
                'failed_entry_%s_%s.json',
                date('Ymd_His'),
                substr(md5(json_encode($entry)), 0, 8)
            );
            
            $queueData = [
                'timestamp' => date('Y-m-d H:i:s'),
                'error' => $error,
                'entry' => $entry,
                'retry_count' => 0,
                'next_retry' => date('Y-m-d H:i:s', strtotime('+5 minutes'))
            ];
            
            $filepath = $this->queueDir . '/' . $filename;
            file_put_contents($filepath, json_encode($queueData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            
            Logger::info('تم حفظ إدخال في قائمة الانتظار');
            
        } catch (Throwable $e) {
            Logger::error('فشل حفظ إدخال في قائمة الانتظار');
        }
    }
    
    /**
     * معالجة قائمة الانتظار
     */
    public function processQueue(): array
    {
        $results = [
            'processed' => 0,
            'failed' => 0,
            'deleted' => 0,
            'skipped' => 0
        ];
        
        try {
            Logger::info('بدء معالجة قائمة الانتظار');
            
            $files = glob($this->queueDir . '/failed_*.json');
            
            if (empty($files)) {
                Logger::info('قائمة الانتظار فارغة');
                return $results;
            }
            
            foreach ($files as $file) {
                try {
                    $content = file_get_contents($file);
                    $queueData = json_decode($content, true);
                    
                    if (!$queueData) {
                        unlink($file);
                        $results['deleted']++;
                        continue;
                    }
                    
                    // التحقق من وقت المحاولة
                    if (isset($queueData['next_retry'])) {
                        if (strtotime($queueData['next_retry']) > time()) {
                            $results['skipped']++;
                            continue;
                        }
                    }
                    
                    // التحقق من عدد المحاولات
                    $retryCount = $queueData['retry_count'] ?? 0;
                    if ($retryCount >= $this->maxRetries) {
                        unlink($file);
                        $results['deleted']++;
                        continue;
                    }
                    
                    // معالجة
                    if (isset($queueData['payload'])) {
                        $data = json_decode($queueData['payload'], true);
                        if ($data) {
                            $this->processWebhookData($data);
                            unlink($file);
                            $results['processed']++;
                            $results['deleted']++;
                        }
                    } elseif (isset($queueData['entry'])) {
                        $this->processEntry($queueData['entry']);
                        unlink($file);
                        $results['processed']++;
                        $results['deleted']++;
                    }
                    
                } catch (Throwable $e) {
                    $results['failed']++;
                    
                    // تحديث retry count
                    try {
                        $queueData['retry_count'] = ($queueData['retry_count'] ?? 0) + 1;
                        $queueData['last_error'] = $e->getMessage();
                        $queueData['next_retry'] = date('Y-m-d H:i:s', strtotime('+10 minutes'));
                        
                        file_put_contents($file, json_encode($queueData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                    } catch (Throwable $e2) {
                        // تجاهل
                    }
                }
            }
            
            Logger::info('اكتملت معالجة قائمة الانتظار', $results);
            
        } catch (Throwable $e) {
            Logger::error('فشلت معالجة قائمة الانتظار', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $results;
    }
    
    // ==========================================
    // دوال مساعدة
    // ==========================================
    
    /**
     * إرسال استجابة
     */
    private function sendResponse(int $statusCode, array $data): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * الحصول على الإحصائيات
     */
    public function getStats(): array
    {
        return array_merge($this->stats, [
            'initialized' => $this->initialized,
            'database_available' => $this->databaseAvailable
        ]);
    }
}

// ==========================================
// تشغيل المعالج
// ==========================================

try {
    $handler = new MetaWebhookHandler();
    $handler->handle();
    
} catch (Throwable $e) {
    Logger::critical('Webhook handler fatal error', [
        'error' => $e->getMessage()
    ]);
    
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Internal server error'
    ]);
}