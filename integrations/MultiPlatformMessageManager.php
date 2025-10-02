<?php
/**
 * مدير الرسائل متعدد المنصات - لامايا نصيف 2.0
 * Multi-Platform Message Manager
 * 
 * نظام متقدم لإدارة الرسائل عبر منصات متعددة بذكاء اصطناعي
 * يعمل بتكامل كامل مع UnifiedCommunicationConnector و LamaiaAdvancedSystem
 * 
 * @package    LamiaNassif
 * @subpackage Integrations
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

namespace Lamaia\Integrations;

// التأكد من تحميل الملفات الأساسية
$APP = dirname(__DIR__) . '/app';
if (!class_exists('DB')) {
    require_once $APP . '/DB.php';
}
if (!class_exists('Logger')) {
    require_once $APP . '/Logger.php';
}
if (!class_exists('Helpers')) {
    require_once $APP . '/Helpers.php';
}

// تحميل الموصل الموحد
if (!class_exists('Lamaia\Integrations\UnifiedCommunicationConnector')) {
    require_once __DIR__ . '/UnifiedCommunicationConnector.php';
}

// تحميل نظام لامايا المتقدم
$lamaiaFile = dirname(__DIR__) . '/personality/LamaiaAdvancedSystem.php';
if (file_exists($lamaiaFile)) {
    require_once $lamaiaFile;
}

use PDO;
use Exception;
use Logger;
use Helpers;
use Lamaia\Integrations\UnifiedCommunicationConnector;

/**
 * فئة مدير الرسائل متعدد المنصات
 * 
 * يدير تدفق الرسائل الذكي عبر منصات متعددة
 * يربط بين المنصات ونظام لامايا للذكاء الاصطناعي
 */
class MultiPlatformMessageManager
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var int معرّف المستخدم */
    private int $userId;
    
    /** @var UnifiedCommunicationConnector الموصل الموحد */
    private UnifiedCommunicationConnector $communicationConnector;
    
    /** @var object|null نظام لامايا */
    private ?object $lamaiaSystem = null;
    
    /** @var array قائمة الانتظار */
    private array $messageQueue = [];
    
    /** @var array إحصائيات الأداء */
    private array $performanceMetrics = [];
    
    /**
     * أولويات الرسائل
     */
    public const MESSAGE_PRIORITIES = [
        'urgent' => 1,
        'high' => 2,
        'normal' => 3,
        'low' => 4
    ];
    
    /**
     * حالات الرسائل
     */
    public const MESSAGE_STATUSES = [
        'queued' => 'في قائمة الانتظار',
        'processing' => 'قيد المعالجة',
        'sent' => 'تم الإرسال',
        'delivered' => 'تم التوصيل',
        'read' => 'تمت القراءة',
        'failed' => 'فشل',
        'cancelled' => 'ملغي'
    ];
    
    /**
     * أنواع الردود التلقائية
     */
    public const AUTO_REPLY_TYPES = [
        'welcome' => 'رسالة ترحيب',
        'away' => 'رسالة غياب',
        'business_hours' => 'خارج أوقات العمل',
        'fallback' => 'رد احتياطي',
        'confirmation' => 'تأكيد استلام'
    ];
    
    /**
     * المنشئ
     * 
     * @param PDO $pdo اتصال قاعدة البيانات
     * @param int $userId معرّف المستخدم
     */
    public function __construct(PDO $pdo, int $userId)
    {
        $this->pdo = $pdo;
        $this->userId = $userId;
        
        // تهيئة الموصل الموحد
        $this->communicationConnector = new UnifiedCommunicationConnector($pdo, $userId);
        
        // تهيئة نظام لامايا إذا كان متوفراً
        $this->initializeLamaiaSystem();
        
        Logger::info('MultiPlatformMessageManager initialized', [
            'user_id' => $userId,
            'lamaia_available' => $this->lamaiaSystem !== null
        ]);
    }
    
    // ==================================================
    // وظائف المعالجة الذكية للرسائل
    // ==================================================
    
    /**
     * معالجة رسالة واردة بذكاء اصطناعي
     * 
     * @param string $platform المنصة
     * @param array $messageData بيانات الرسالة
     * @return array نتيجة المعالجة
     */
    public function processIncomingMessage(string $platform, array $messageData): array
    {
        $startTime = microtime(true);
        
        try {
            // معالجة الرسالة الواردة
            $processed = $this->communicationConnector->processIncomingMessage($platform, $messageData);
            
            if (!$processed['success']) {
                throw new Exception($processed['error'] ?? 'فشلت معالجة الرسالة');
            }
            
            $normalized = $processed['normalized'];
            
            // تحليل الرسالة
            $analysis = $this->analyzeMessage($normalized);
            
            // توليد الرد باستخدام لامايا
            $response = $this->generateIntelligentResponse($normalized, $analysis);
            
            // إرسال الرد
            if (!empty($response['content'])) {
                $sendResult = $this->sendResponse(
                    $platform,
                    $normalized['user_id'],
                    $response['content'],
                    $response['options'] ?? []
                );
                
                $response['send_result'] = $sendResult;
            }
            
            // حساب وقت المعالجة
            $processingTime = round((microtime(true) - $startTime) * 1000, 2);
            
            // تسجيل الإحصائيات
            $this->recordPerformanceMetrics([
                'platform' => $platform,
                'processing_time_ms' => $processingTime,
                'success' => true
            ]);
            
            Logger::info('Message processed successfully', [
                'platform' => $platform,
                'processing_time_ms' => $processingTime,
                'response_sent' => !empty($response['content'])
            ]);
            
            return [
                'success' => true,
                'message_id' => $processed['message_id'],
                'response' => $response,
                'processing_time_ms' => $processingTime
            ];
            
        } catch (Exception $e) {
            $this->recordPerformanceMetrics([
                'platform' => $platform,
                'success' => false,
                'error' => $e->getMessage()
            ]);
            
            Logger::error('Failed to process incoming message', [
                'error' => $e->getMessage(),
                'platform' => $platform
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * توليد رد ذكي باستخدام لامايا
     * 
     * @param array $message الرسالة
     * @param array $analysis التحليل
     * @return array الرد
     */
    private function generateIntelligentResponse(array $message, array $analysis): array
    {
        try {
            // إذا كان نظام لامايا متوفراً
            if ($this->lamaiaSystem !== null) {
                $sessionId = $message['conversation_id'] . '_' . $message['platform'];
                
                $response = $this->lamaiaSystem->processMessage(
                    $message['content'],
                    $this->userId,
                    $sessionId
                );
                
                return [
                    'content' => $response['content'] ?? '',
                    'type' => 'ai_generated',
                    'confidence' => $response['confidence'] ?? 0.8,
                    'suggestions' => $response['suggestions'] ?? [],
                    'options' => $response['quick_replies'] ?? []
                ];
            }
            
            // رد احتياطي بسيط
            return $this->generateFallbackResponse($message, $analysis);
            
        } catch (Exception $e) {
            Logger::error('Failed to generate intelligent response', [
                'error' => $e->getMessage()
            ]);
            
            return $this->generateFallbackResponse($message, $analysis);
        }
    }
    
    /**
     * توليد رد احتياطي
     * 
     * @param array $message الرسالة
     * @param array $analysis التحليل
     * @return array الرد
     */
    private function generateFallbackResponse(array $message, array $analysis): array
    {
        $content = '';
        
        // ردود بناءً على النية
        switch ($analysis['intent'] ?? 'unknown') {
            case 'greeting':
                $content = 'أهلاً وسهلاً! كيف يمكنني مساعدتك اليوم؟';
                break;
                
            case 'inquiry':
                $content = 'شكراً لاستفسارك. سأكون سعيدة بمساعدتك. هل يمكنك إعطائي المزيد من التفاصيل؟';
                break;
                
            case 'farewell':
                $content = 'شكراً لتواصلك معنا! لا تتردد في العودة إلينا في أي وقت.';
                break;
                
            default:
                $content = 'شكراً لرسالتك. تم استلامها وسنرد عليك في أقرب وقت ممكن.';
        }
        
        return [
            'content' => $content,
            'type' => 'fallback',
            'confidence' => 0.5
        ];
    }
    
    /**
     * تحليل الرسالة
     * 
     * @param array $message الرسالة
     * @return array التحليل
     */
    private function analyzeMessage(array $message): array
    {
        $content = mb_strtolower($message['content']);
        
        $analysis = [
            'intent' => 'unknown',
            'sentiment' => 'neutral',
            'language' => 'ar',
            'urgency' => 'normal',
            'keywords' => []
        ];
        
        // تحليل النية
        if (preg_match('/(مرحبا|السلام|أهلا|صباح|مساء)/u', $content)) {
            $analysis['intent'] = 'greeting';
        } elseif (preg_match('/(كم|سعر|أسعار|تكلفة|ثمن)/u', $content)) {
            $analysis['intent'] = 'price_inquiry';
        } elseif (preg_match('/(أريد|أبحث|أبغى|محتاج)/u', $content)) {
            $analysis['intent'] = 'inquiry';
        } elseif (preg_match('/(شكرا|مع السلامة|وداعا)/u', $content)) {
            $analysis['intent'] = 'farewell';
        }
        
        // تحليل المشاعر
        if (preg_match('/(ممتاز|رائع|جيد|شكرا)/u', $content)) {
            $analysis['sentiment'] = 'positive';
        } elseif (preg_match('/(سيء|مشكلة|غاضب|زعلان)/u', $content)) {
            $analysis['sentiment'] = 'negative';
        }
        
        // تحليل اللغة
        if (preg_match('/[a-zA-Z]/', $content)) {
            $analysis['language'] = preg_match('/\p{Arabic}/u', $content) ? 'mixed' : 'en';
        }
        
        // تحليل الاستعجال
        if (preg_match('/(عاجل|ضروري|سريع|فوري)/u', $content)) {
            $analysis['urgency'] = 'high';
        }
        
        // استخراج كلمات مفتاحية
        preg_match_all('/[\p{L}\p{N}]{3,}/u', $content, $matches);
        $analysis['keywords'] = array_slice($matches[0], 0, 5);
        
        return $analysis;
    }
    
    /**
     * إرسال رد
     * 
     * @param string $platform المنصة
     * @param string $recipient المستلم
     * @param string $content المحتوى
     * @param array $options خيارات إضافية
     * @return array نتيجة الإرسال
     */
    private function sendResponse(
        string $platform,
        string $recipient,
        string $content,
        array $options = []
    ): array {
        try {
            // إرسال الرسالة
            $result = $this->communicationConnector->sendMessage(
                $platform,
                $recipient,
                $content,
                $options
            );
            
            return $result;
            
        } catch (Exception $e) {
            Logger::error('Failed to send response', [
                'error' => $e->getMessage(),
                'platform' => $platform
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // ==================================================
    // وظائف إدارة قائمة الانتظار
    // ==================================================
    
    /**
     * إضافة رسالة إلى قائمة الانتظار
     * 
     * @param string $platform المنصة
     * @param string $recipient المستلم
     * @param string $content المحتوى
     * @param string $priority الأولوية
     * @param array $options خيارات
     * @return int معرّف الرسالة في القائمة
     */
    public function queueMessage(
        string $platform,
        string $recipient,
        string $content,
        string $priority = 'normal',
        array $options = []
    ): int {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO message_queue (
                    user_id,
                    platform,
                    recipient,
                    content,
                    priority,
                    options,
                    status,
                    scheduled_at,
                    created_at
                ) VALUES (
                    :user_id,
                    :platform,
                    :recipient,
                    :content,
                    :priority,
                    :options,
                    'queued',
                    :scheduled_at,
                    NOW()
                )
            ");
            
            $scheduledAt = $options['scheduled_at'] ?? date('Y-m-d H:i:s');
            
            $stmt->execute([
                ':user_id' => $this->userId,
                ':platform' => $platform,
                ':recipient' => $recipient,
                ':content' => $content,
                ':priority' => $priority,
                ':options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                ':scheduled_at' => $scheduledAt
            ]);
            
            $queueId = (int) $this->pdo->lastInsertId();
            
            Logger::info('Message queued', [
                'queue_id' => $queueId,
                'platform' => $platform,
                'priority' => $priority
            ]);
            
            return $queueId;
            
        } catch (Exception $e) {
            Logger::error('Failed to queue message', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    /**
     * معالجة قائمة الانتظار
     * 
     * @param int $limit عدد الرسائل المراد معالجتها
     * @return array نتائج المعالجة
     */
    public function processMessageQueue(int $limit = 10): array
    {
        try {
            // جلب الرسائل من القائمة
            $stmt = $this->pdo->prepare("
                SELECT *
                FROM message_queue
                WHERE status = 'queued'
                    AND scheduled_at <= NOW()
                ORDER BY 
                    CASE priority
                        WHEN 'urgent' THEN 1
                        WHEN 'high' THEN 2
                        WHEN 'normal' THEN 3
                        WHEN 'low' THEN 4
                        ELSE 5
                    END,
                    created_at ASC
                LIMIT :limit
            ");
            
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $results = [];
            
            foreach ($messages as $message) {
                // تحديث الحالة إلى "قيد المعالجة"
                $this->updateMessageStatus((int) $message['id'], 'processing');
                
                // إرسال الرسالة
                $options = json_decode($message['options'] ?? '[]', true);
                $sendResult = $this->communicationConnector->sendMessage(
                    $message['platform'],
                    $message['recipient'],
                    $message['content'],
                    is_array($options) ? $options : []
                );
                
                // تحديث الحالة حسب النتيجة
                $finalStatus = $sendResult['success'] ? 'sent' : 'failed';
                $this->updateMessageStatus((int) $message['id'], $finalStatus);
                
                $results[] = [
                    'queue_id' => $message['id'],
                    'success' => $sendResult['success'],
                    'platform' => $message['platform']
                ];
            }
            
            Logger::info('Message queue processed', [
                'processed_count' => count($results),
                'success_count' => count(array_filter($results, fn($r) => $r['success']))
            ]);
            
            return $results;
            
        } catch (Exception $e) {
            Logger::error('Failed to process message queue', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * تحديث حالة رسالة في القائمة
     * 
     * @param int $queueId معرّف الرسالة
     * @param string $status الحالة الجديدة
     */
    private function updateMessageStatus(int $queueId, string $status): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE message_queue
                SET 
                    status = :status,
                    processed_at = NOW()
                WHERE id = :id
            ");
            
            $stmt->execute([
                ':status' => $status,
                ':id' => $queueId
            ]);
            
        } catch (Exception $e) {
            Logger::error('Failed to update message status', [
                'error' => $e->getMessage(),
                'queue_id' => $queueId
            ]);
        }
    }
    
    // ==================================================
    // وظائف الردود التلقائية
    // ==================================================
    
    /**
     * إعداد رد تلقائي
     * 
     * @param string $type نوع الرد
     * @param string $content محتوى الرد
     * @param array $conditions شروط التفعيل
     * @return bool نجاح العملية
     */
    public function setupAutoReply(string $type, string $content, array $conditions = []): bool
    {
        try {
            if (!isset(self::AUTO_REPLY_TYPES[$type])) {
                throw new Exception("نوع الرد التلقائي غير صالح: {$type}");
            }
            
            $stmt = $this->pdo->prepare("
                INSERT INTO auto_replies (
                    user_id,
                    reply_type,
                    reply_content,
                    conditions,
                    is_active,
                    created_at
                ) VALUES (
                    :user_id,
                    :type,
                    :content,
                    :conditions,
                    TRUE,
                    NOW()
                )
                ON DUPLICATE KEY UPDATE
                    reply_content = :content,
                    conditions = :conditions,
                    updated_at = NOW()
            ");
            
            $stmt->execute([
                ':user_id' => $this->userId,
                ':type' => $type,
                ':content' => $content,
                ':conditions' => json_encode($conditions, JSON_UNESCAPED_UNICODE)
            ]);
            
            Logger::info('Auto reply configured', [
                'user_id' => $this->userId,
                'type' => $type
            ]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to setup auto reply', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * التحقق من الحاجة لرد تلقائي
     * 
     * @param array $message الرسالة
     * @return array|null الرد التلقائي إن وُجد
     */
    private function checkAutoReply(array $message): ?array
    {
        try {
            // التحقق من ساعات العمل
            $isBusinessHours = $this->isBusinessHours();
            
            if (!$isBusinessHours) {
                return $this->getAutoReply('business_hours');
            }
            
            // رسالة ترحيب للمحادثات الجديدة
            $isFirstMessage = $this->isFirstUserMessage($message['conversation_id']);
            if ($isFirstMessage) {
                return $this->getAutoReply('welcome');
            }
            
            return null;
            
        } catch (Exception $e) {
            Logger::error('Failed to check auto reply', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * الحصول على رد تلقائي
     * 
     * @param string $type النوع
     * @return array|null الرد
     */
    private function getAutoReply(string $type): ?array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT reply_content, conditions
                FROM auto_replies
                WHERE user_id = :user_id
                    AND reply_type = :type
                    AND is_active = TRUE
                LIMIT 1
            ");
            
            $stmt->execute([
                ':user_id' => $this->userId,
                ':type' => $type
            ]);
            
            $reply = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($reply) {
                return [
                    'content' => $reply['reply_content'],
                    'type' => 'auto_reply',
                    'auto_reply_type' => $type
                ];
            }
            
            return null;
            
        } catch (Exception $e) {
            Logger::error('Failed to get auto reply', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    // ==================================================
    // وظائف البث الجماعي
    // ==================================================
    
    /**
     * إرسال رسالة جماعية
     * 
     * @param array $recipients قائمة المستلمين
     * @param string $content المحتوى
     * @param array $options خيارات
     * @return array نتائج الإرسال
     */
    public function broadcastMessage(array $recipients, string $content, array $options = []): array
    {
        $results = [];
        $successCount = 0;
        $failureCount = 0;
        
        foreach ($recipients as $recipient) {
            $platform = $recipient['platform'] ?? 'web_chat';
            $recipientId = $recipient['id'] ?? '';
            
            if (empty($recipientId)) {
                continue;
            }
            
            // إضافة إلى قائمة الانتظار
            $queueId = $this->queueMessage(
                $platform,
                $recipientId,
                $content,
                $options['priority'] ?? 'normal',
                $options
            );
            
            if ($queueId > 0) {
                $successCount++;
                $results[] = [
                    'recipient' => $recipientId,
                    'platform' => $platform,
                    'queue_id' => $queueId,
                    'success' => true
                ];
            } else {
                $failureCount++;
                $results[] = [
                    'recipient' => $recipientId,
                    'platform' => $platform,
                    'success' => false
                ];
            }
        }
        
        Logger::info('Broadcast message queued', [
            'total_recipients' => count($recipients),
            'success_count' => $successCount,
            'failure_count' => $failureCount
        ]);
        
        return [
            'success' => true,
            'total' => count($recipients),
            'queued' => $successCount,
            'failed' => $failureCount,
            'results' => $results
        ];
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * تهيئة نظام لامايا
     */
    private function initializeLamaiaSystem(): void
    {
        try {
            if (class_exists('Lamaia\Personality\LamaiaAdvancedSystem')) {
                $this->lamaiaSystem = new \Lamaia\Personality\LamaiaAdvancedSystem($this->pdo);
                Logger::info('Lamaia system initialized successfully');
            } else {
                Logger::warning('Lamaia system not available');
            }
        } catch (Exception $e) {
            Logger::error('Failed to initialize Lamaia system', [
                'error' => $e->getMessage()
            ]);
            $this->lamaiaSystem = null;
        }
    }
    
    /**
     * التحقق من ساعات العمل
     * 
     * @return bool داخل ساعات العمل
     */
    private function isBusinessHours(): bool
    {
        // ساعات العمل الافتراضية: 9 صباحاً - 9 مساءً
        $currentHour = (int) date('G');
        return $currentHour >= 9 && $currentHour < 21;
    }
    
    /**
     * التحقق من أول رسالة للمستخدم
     * 
     * @param string $conversationId معرّف المحادثة
     * @return bool هل هي أول رسالة
     */
    private function isFirstUserMessage(string $conversationId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) as count
                FROM chatbot_messages m
                JOIN chatbot_conversations c ON m.conversation_id = c.id
                WHERE c.session_id = :session
                    AND m.message_type = 'user'
            ");
            
            $stmt->execute([':session' => $conversationId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return ($result['count'] ?? 0) <= 1;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * تسجيل مقاييس الأداء
     * 
     * @param array $metrics المقاييس
     */
    private function recordPerformanceMetrics(array $metrics): void
    {
        $this->performanceMetrics[] = array_merge($metrics, [
            'timestamp' => time(),
            'user_id' => $this->userId
        ]);
        
        // الاحتفاظ بآخر 100 قياس فقط
        if (count($this->performanceMetrics) > 100) {
            array_shift($this->performanceMetrics);
        }
    }
    
    /**
     * الحصول على مقاييس الأداء
     * 
     * @return array المقاييس
     */
    public function getPerformanceMetrics(): array
    {
        if (empty($this->performanceMetrics)) {
            return [
                'total_processed' => 0,
                'success_rate' => 0,
                'avg_processing_time_ms' => 0
            ];
        }
        
        $total = count($this->performanceMetrics);
        $successful = count(array_filter($this->performanceMetrics, fn($m) => $m['success'] ?? false));
        
        $processingTimes = array_column(
            array_filter($this->performanceMetrics, fn($m) => isset($m['processing_time_ms'])),
            'processing_time_ms'
        );
        
        $avgTime = !empty($processingTimes) 
            ? array_sum($processingTimes) / count($processingTimes) 
            : 0;
        
        return [
            'total_processed' => $total,
            'success_count' => $successful,
            'failure_count' => $total - $successful,
            'success_rate' => round(($successful / $total) * 100, 2),
            'avg_processing_time_ms' => round($avgTime, 2),
            'metrics' => array_slice($this->performanceMetrics, -20) // آخر 20
        ];
    }
    
    /**
     * الحصول على إحصائيات شاملة
     * 
     * @return array الإحصائيات
     */
    public function getComprehensiveStats(): array
    {
        try {
            $stats = [
                'communication' => $this->communicationConnector->getCommunicationStats(),
                'performance' => $this->getPerformanceMetrics(),
                'queue' => $this->getQueueStats(),
                'platforms' => $this->communicationConnector->getEnabledPlatforms()
            ];
            
            return $stats;
            
        } catch (Exception $e) {
            Logger::error('Failed to get comprehensive stats', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * الحصول على إحصائيات قائمة الانتظار
     * 
     * @return array الإحصائيات
     */
    private function getQueueStats(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    status,
                    COUNT(*) as count
                FROM message_queue
                WHERE user_id = :user_id
                GROUP BY status
            ");
            
            $stmt->execute([':user_id' => $this->userId]);
            
            $stats = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats[$row['status']] = (int) $row['count'];
            }
            
            return [
                'queued' => $stats['queued'] ?? 0,
                'processing' => $stats['processing'] ?? 0,
                'sent' => $stats['sent'] ?? 0,
                'failed' => $stats['failed'] ?? 0,
                'total' => array_sum($stats)
            ];
            
        } catch (Exception $e) {
            Logger::error('Failed to get queue stats', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * تنظيف قائمة الانتظار القديمة
     * 
     * @param int $daysOld عدد الأيام
     * @return int عدد الرسائل المحذوفة
     */
    public function cleanupOldQueue(int $daysOld = 30): int
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM message_queue
                WHERE user_id = :user_id
                    AND status IN ('sent', 'failed', 'cancelled')
                    AND created_at < DATE_SUB(NOW(), INTERVAL :days DAY)
            ");
            
            $stmt->execute([
                ':user_id' => $this->userId,
                ':days' => $daysOld
            ]);
            
            $deleted = $stmt->rowCount();
            
            Logger::info('Old queue messages cleaned up', [
                'user_id' => $this->userId,
                'deleted_count' => $deleted
            ]);
            
            return $deleted;
            
        } catch (Exception $e) {
            Logger::error('Failed to cleanup old queue', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
}