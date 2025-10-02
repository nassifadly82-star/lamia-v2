<?php
/**
 * نظام لامايا المتطور - النظام الأساسي المتكامل
 * Lamaia Advanced System - Complete Integration
 * 
 * المحرك الأساسي لنظام لامايا المتطور مع التعلم الذكي
 * متكامل بالكامل مع جميع مكونات النظام
 * 
 * @package    LamiaNassif
 * @subpackage Personality
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

namespace Lamaia\Personality;

// تحميل الملفات الأساسية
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
if (!class_exists('LamaiaConfig')) {
    require_once $APP . '/LamaiaConfig.php';
}

use PDO;
use Exception;
use Logger;
use Helpers;
use Lamaia\Core\LamaiaConfig;

/**
 * النظام الأساسي لامايا المتطور
 * 
 * يحتوي على جميع وظائف معالجة المحادثات والتعلم الذكي
 * متكامل مع: ContextMemory, BookProcessor, CustomerProfileAnalyzer
 */
class LamaiaAdvancedSystem
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var array إعدادات النظام */
    private array $config;
    
    /** @var array الشخصية الحالية */
    private array $currentPersonality;
    
    /** @var array سياق المحادثة */
    private array $conversationContext;
    
    /** @var string معرّف الجلسة */
    private string $sessionId;
    
    /** @var int|null معرّف المحادثة */
    private ?int $conversationId = null;
    
    /** @var array ذاكرة مؤقتة */
    private array $memoryCache = [];
    
    /** @var array مقاييس الأداء */
    private array $performanceMetrics = [];
    
    /** @var int وقت البداية */
    private int $startTime;
    
    /** @var object|null مدير ذاكرة السياق */
    private ?object $contextMemory = null;
    
    /** @var object|null محلل ملف العميل */
    private ?object $customerAnalyzer = null;
    
    /** @var object|null معالج الكتب */
    private ?object $bookProcessor = null;
    
    // ==================================================
    // البناء والتهيئة
    // ==================================================
    
    /**
     * بناء النظام
     * 
     * @param PDO $pdo اتصال قاعدة البيانات
     * @param array $config إعدادات إضافية
     */
    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->startTime = time();
        $this->config = array_merge(LamaiaConfig::DEFAULT_CONFIG, $config);
        $this->sessionId = $this->generateSessionId();
        
        // تهيئة النظام
        $this->initializeSystem();
        $this->loadPersonality();
        $this->initializePerformanceTracking();
        $this->loadIntegratedComponents();
        
        // تسجيل بداية الجلسة
        Logger::info('Lamaia system initialized', [
            'version' => LamaiaConfig::VERSION,
            'session_id' => $this->sessionId,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
    
    /**
     * تهيئة النظام الأساسي
     */
    private function initializeSystem(): void
    {
        try {
            // التحقق من وجود الجداول المطلوبة
            $this->verifyDatabaseTables();
            
            // تحميل إعدادات النظام من قاعدة البيانات
            $this->loadSystemSettings();
            
            // تهيئة ذاكرة السياق
            $this->conversationContext = [
                'messages' => [],
                'entities' => [],
                'intent_history' => [],
                'user_preferences' => [],
                'conversation_flow' => 'starting',
                'emotional_state' => 'neutral',
                'last_topics' => [],
                'interaction_count' => 0
            ];
            
        } catch (Exception $e) {
            Logger::error('System initialization failed', [
                'error' => $e->getMessage()
            ]);
            throw new \RuntimeException('فشل في تهيئة نظام لامايا: ' . $e->getMessage());
        }
    }
    
    /**
     * تحميل المكونات المتكاملة
     */
    private function loadIntegratedComponents(): void
    {
        try {
            // تحميل مدير ذاكرة السياق
            if (class_exists('Lamaia\Personality\ContextMemory')) {
                // سيتم تهيئته عند الحاجة في initializeConversation
                Logger::debug('ContextMemory available');
            }
            
            // تحميل محلل ملف العميل
            if (class_exists('Lamaia\Personality\CustomerProfileAnalyzer')) {
                Logger::debug('CustomerProfileAnalyzer available');
            }
            
            // تحميل معالج الكتب
            if (class_exists('Lamaia\Core\BookProcessor')) {
                $this->bookProcessor = new \Lamaia\Core\BookProcessor($this->pdo);
                Logger::debug('BookProcessor initialized');
            }
            
        } catch (Exception $e) {
            Logger::warning('Some integrated components not available', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تحميل الشخصية الحالية
     */
    private function loadPersonality(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM lamaia_personality 
                WHERE is_active = TRUE 
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $stmt->execute();
            $personality = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($personality) {
                $this->currentPersonality = [
                    'id' => $personality['id'],
                    'version' => $personality['personality_version'],
                    'human_persona' => json_decode($personality['human_persona'] ?? '{}', true),
                    'response_patterns' => json_decode($personality['response_patterns'] ?? '{}', true),
                    'personality_traits' => json_decode($personality['personality_traits'] ?? '{}', true) ?: LamaiaConfig::PERSONALITY_TRAITS,
                    'communication_style' => json_decode($personality['communication_style'] ?? '{}', true) ?: LamaiaConfig::COMMUNICATION_STYLE,
                    'cultural_context' => json_decode($personality['cultural_context'] ?? '{}', true) ?: LamaiaConfig::CULTURAL_CONTEXT,
                    'expertise_areas' => json_decode($personality['expertise_areas'] ?? '{}', true) ?: LamaiaConfig::EXPERTISE_AREAS,
                    'confidence_level' => (float) ($personality['confidence_level'] ?? 0.85),
                    'learning_rate' => (float) ($personality['learning_rate'] ?? 0.75),
                ];
            } else {
                // إنشاء شخصية افتراضية
                $this->createDefaultPersonality();
            }
            
        } catch (Exception $e) {
            Logger::error('Personality load failed', [
                'error' => $e->getMessage()
            ]);
            $this->useDefaultPersonality();
        }
    }
    
    /**
     * إنشاء شخصية افتراضية
     */
    private function createDefaultPersonality(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_personality (
                    personality_version,
                    human_persona,
                    response_patterns,
                    personality_traits,
                    communication_style,
                    is_active,
                    created_at
                ) VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    TRUE,
                    NOW()
                )
            ");
            
            $stmt->execute([
                LamaiaConfig::VERSION,
                json_encode(LamaiaConfig::PERSONALITY_TRAITS, JSON_UNESCAPED_UNICODE),
                json_encode(LamaiaConfig::RESPONSE_PATTERNS, JSON_UNESCAPED_UNICODE),
                json_encode(LamaiaConfig::PERSONALITY_TRAITS, JSON_UNESCAPED_UNICODE),
                json_encode(LamaiaConfig::COMMUNICATION_STYLE, JSON_UNESCAPED_UNICODE)
            ]);
            
            // تحميل الشخصية المنشأة
            $this->loadPersonality();
            
        } catch (Exception $e) {
            Logger::error('Failed to create default personality', [
                'error' => $e->getMessage()
            ]);
            $this->useDefaultPersonality();
        }
    }
    
    /**
     * استخدام الشخصية الافتراضية من التكوين
     */
    private function useDefaultPersonality(): void
    {
        $this->currentPersonality = [
            'id' => 0,
            'version' => LamaiaConfig::VERSION,
            'human_persona' => [],
            'response_patterns' => LamaiaConfig::RESPONSE_PATTERNS,
            'personality_traits' => LamaiaConfig::PERSONALITY_TRAITS,
            'communication_style' => LamaiaConfig::COMMUNICATION_STYLE,
            'cultural_context' => LamaiaConfig::CULTURAL_CONTEXT,
            'expertise_areas' => LamaiaConfig::EXPERTISE_AREAS,
            'confidence_level' => 0.85,
            'learning_rate' => 0.75,
        ];
    }
    
    /**
     * تهيئة تتبع الأداء
     */
    private function initializePerformanceTracking(): void
    {
        $this->performanceMetrics = [
            'interactions_count' => 0,
            'total_processing_time' => 0,
            'average_processing_time' => 0,
            'patterns_applied' => 0,
            'memory_accesses' => 0,
            'started_at' => time()
        ];
    }
    
    // ==================================================
    // الوظيفة الرئيسية - معالجة الرسائل
    // ==================================================
    
    /**
     * معالجة رسالة العميل - الوظيفة الرئيسية
     * 
     * @param string $message رسالة العميل
     * @param int $userId معرف المستخدم
     * @param string $sessionId معرّف الجلسة (اختياري)
     * @param array $metadata بيانات إضافية
     * @return array
     */
    public function processMessage(
        string $message, 
        int $userId, 
        string $sessionId = '',
        array $metadata = []
    ): array {
        $processingStart = microtime(true);
        
        try {
            // استخدام معرّف الجلسة المحدد أو الحالي
            if (!empty($sessionId)) {
                $this->sessionId = $sessionId;
            }
            
            // تنظيف وتحضير الرسالة
            $cleanMessage = $this->sanitizeMessage($message);
            
            if (empty($cleanMessage)) {
                throw new Exception('الرسالة فارغة');
            }
            
            // إنشاء أو استرجاع المحادثة
            $this->initializeConversation($userId, $metadata);
            
            // تحميل محلل ملف العميل
            $this->loadCustomerAnalyzer($userId);
            
            // تحليل الرسالة
            $analysis = $this->analyzeMessage($cleanMessage, $userId);
            
            // استرجاع السياق والذاكرة
            $context = $this->retrieveContext($userId, $analysis);
            
            // توليد الرد
            $response = $this->generateResponse($cleanMessage, $analysis, $context);
            
            // تحسين الرد
            $enhancedResponse = $this->enhanceResponse($response, $analysis, $context);
            
            // حفظ التفاعل
            $interactionId = $this->saveInteraction($cleanMessage, $enhancedResponse, $analysis);
            
            // التعلم من التفاعل
            if ($this->config['learning_enabled']) {
                $this->learnFromInteraction($interactionId, $analysis, $enhancedResponse);
            }
            
            // تحديث الذاكرة
            if ($this->contextMemory !== null) {
                $this->updateMemoryContext($cleanMessage, $enhancedResponse, $analysis);
            }
            
            // حساب مقاييس الأداء
            $processingTime = microtime(true) - $processingStart;
            $this->updatePerformanceMetrics($processingTime, $analysis);
            
            Logger::info('Message processed successfully', [
                'user_id' => $userId,
                'conversation_id' => $this->conversationId,
                'intent' => $analysis['intent'],
                'processing_time_ms' => round($processingTime * 1000, 2)
            ]);
            
            return [
                'success' => true,
                'content' => $enhancedResponse['content'],
                'type' => $enhancedResponse['type'] ?? 'text',
                'conversation_id' => $this->conversationId,
                'session_id' => $this->sessionId,
                'quick_replies' => $enhancedResponse['quick_replies'] ?? [],
                'suggestions' => $enhancedResponse['suggestions'] ?? [],
                'confidence' => $enhancedResponse['confidence'] ?? $analysis['confidence_score'],
                'intent' => $analysis['intent'],
                'processing_time' => round($processingTime * 1000, 2),
                'metadata' => [
                    'personality_version' => $this->currentPersonality['version'],
                    'response_type' => $enhancedResponse['type'] ?? 'general',
                    'learning_applied' => $this->wasLearningApplied(),
                    'entities_extracted' => count($analysis['entities'])
                ]
            ];
            
        } catch (Exception $e) {
            Logger::error('Message processing failed', [
                'error' => $e->getMessage(),
                'user_id' => $userId,
                'message_preview' => mb_substr($message, 0, 50)
            ]);
            
            return [
                'success' => false,
                'content' => 'عذراً، حدث خطأ في معالجة رسالتك. يرجى المحاولة مرة أخرى.',
                'error' => $e->getMessage(),
                'conversation_id' => $this->conversationId,
                'session_id' => $this->sessionId,
            ];
        }
    }
    
    /**
     * تهيئة المحادثة
     * 
     * @param int $userId معرّف المستخدم
     * @param array $metadata بيانات إضافية
     */
    private function initializeConversation(int $userId, array $metadata): void
    {
        try {
            // البحث عن محادثة نشطة
            $stmt = $this->pdo->prepare("
                SELECT id FROM chatbot_conversations
                WHERE user_id = :user_id
                    AND session_id = :session_id
                    AND conversation_status = 'active'
                ORDER BY created_at DESC
                LIMIT 1
            ");
            
            $stmt->execute([
                ':user_id' => $userId,
                ':session_id' => $this->sessionId
            ]);
            
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing) {
                $this->conversationId = (int) $existing['id'];
                
                // تحديث آخر نشاط
                $updateStmt = $this->pdo->prepare("
                    UPDATE chatbot_conversations
                    SET updated_at = NOW(),
                        message_count = message_count + 1
                    WHERE id = :id
                ");
                $updateStmt->execute([':id' => $this->conversationId]);
            } else {
                // إنشاء محادثة جديدة
                $insertStmt = $this->pdo->prepare("
                    INSERT INTO chatbot_conversations (
                        user_id,
                        session_id,
                        platform,
                        conversation_status,
                        message_count,
                        created_at,
                        updated_at
                    ) VALUES (
                        :user_id,
                        :session_id,
                        :platform,
                        'active',
                        1,
                        NOW(),
                        NOW()
                    )
                ");
                
                $insertStmt->execute([
                    ':user_id' => $userId,
                    ':session_id' => $this->sessionId,
                    ':platform' => $metadata['platform'] ?? 'web_chat'
                ]);
                
                $this->conversationId = (int) $this->pdo->lastInsertId();
            }
            
            // تهيئة مدير ذاكرة السياق
            if (class_exists('Lamaia\Personality\ContextMemory')) {
                $this->contextMemory = new \Lamaia\Personality\ContextMemory(
                    $this->pdo,
                    $this->conversationId,
                    $this->sessionId
                );
            }
            
        } catch (Exception $e) {
            Logger::error('Failed to initialize conversation', [
                'error' => $e->getMessage(),
                'user_id' => $userId
            ]);
            throw $e;
        }
    }
    
    /**
     * تحميل محلل ملف العميل
     * 
     * @param int $userId معرّف المستخدم
     */
    private function loadCustomerAnalyzer(int $userId): void
    {
        try {
            if (class_exists('Lamaia\Personality\CustomerProfileAnalyzer')) {
                $this->customerAnalyzer = new \Lamaia\Personality\CustomerProfileAnalyzer(
                    $this->pdo,
                    $userId
                );
            }
        } catch (Exception $e) {
            Logger::debug('Customer analyzer not loaded', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    // ==================================================
    // تحليل الرسائل
    // ==================================================
    
    /**
     * تحليل رسالة العميل
     * 
     * @param string $message الرسالة
     * @param int $userId معرف المستخدم
     * @return array
     */
    private function analyzeMessage(string $message, int $userId): array
    {
        $analysis = [
            'original_message' => $message,
            'cleaned_message' => $this->normalizeArabicText($message),
            'message_length' => mb_strlen($message),
            'language' => $this->detectLanguage($message),
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        
        // تحليل النية (Intent)
        $analysis['intent'] = $this->detectIntent($message);
        $analysis['intent_confidence'] = $this->calculateIntentConfidence($message, $analysis['intent']);
        
        // استخراج الكيانات (Entities)
        $analysis['entities'] = $this->extractEntities($message);
        
        // تحليل المشاعر
        $analysis['sentiment'] = $this->analyzeSentiment($message);
        $analysis['emotional_tone'] = $this->detectEmotionalTone($message);
        
        // تحليل السياق
        $analysis['urgency_level'] = $this->assessUrgencyLevel($message);
        $analysis['complexity_level'] = $this->assessComplexityLevel($message);
        
        // درجة الثقة الإجمالية
        $analysis['confidence_score'] = $this->calculateOverallConfidence($analysis);
        
        return $analysis;
    }
    
    /**
     * اكتشاف نية المستخدم
     */
    private function detectIntent(string $message): string
    {
        $message = mb_strtolower($this->normalizeArabicText($message));
        
        // أنماط الترحيب
        if (preg_match('/(?:مرحبا|أهلا|السلام|صباح|مساء|هلو|هاي)/u', $message)) {
            return 'greeting';
        }
        
        // أنماط البحث عن عقار
        if (preg_match('/(?:عايز|أريد|أبحث|محتاج|بدور|عاوز).+(?:شقة|فيلا|عقار|بيت)/u', $message) ||
            preg_match('/(?:شقة|فيلا|عقار|بيت).+(?:للبيع|للإيجار|للشراء)/u', $message)) {
            return 'property_search';
        }
        
        // أنماط الاستفسار عن الأسعار
        if (preg_match('/(?:كام|بكام|سعر|ثمن|تكلفة|فلوس|الأسعار)/u', $message)) {
            return 'price_inquiry';
        }
        
        // أنماط طلب المعلومات
        if (preg_match('/(?:معلومات|تفاصيل|بيانات|عرفني|قولي|اشرح|إيه|ما هو|كيف|ليه|متى|فين)/u', $message)) {
            return 'information_request';
        }
        
        // أنماط الشكوى
        if (preg_match('/(?:مش عاجبني|مش كويس|مش مناسب|غالي|مشكلة|اعتراض|شكوى)/u', $message)) {
            return 'complaint_objection';
        }
        
        // أنماط الوداع
        if (preg_match('/(?:شكرا|مع السلامة|وداعا|باي|سلام)/u', $message)) {
            return 'farewell';
        }
        
        return 'general_inquiry';
    }
    
    /**
     * حساب ثقة النية
     */
    private function calculateIntentConfidence(string $message, string $intent): float
    {
        // حساب بسيط بناءً على طول الرسالة ووضوحها
        $confidence = 0.5;
        
        if (mb_strlen($message) > 20) {
            $confidence += 0.2;
        }
        
        if ($intent !== 'general_inquiry') {
            $confidence += 0.2;
        }
        
        return min(1.0, $confidence);
    }
    
    /**
     * استخراج الكيانات من النص
     */
    private function extractEntities(string $message): array
    {
        $entities = [];
        $message = $this->normalizeArabicText($message);
        
        // المناطق
        $locations = [
            'التجمع الخامس', 'مدينة نصر', 'المعادي', 'الزمالك',
            'مصر الجديدة', 'الشيخ زايد', '6 أكتوبر', 'العاصمة الإدارية'
        ];
        
        foreach ($locations as $location) {
            if (stripos($message, $location) !== false) {
                $entities['locations'][] = $location;
            }
        }
        
        // أنواع العقارات
        $propertyTypes = [
            'شقة' => '/شقة|شقق/u',
            'فيلا' => '/فيلا|فيلل/u',
            'بيت' => '/بيت|منزل/u',
            'استوديو' => '/استوديو/u',
            'دوبلكس' => '/دوبلكس/u'
        ];
        
        foreach ($propertyTypes as $type => $pattern) {
            if (preg_match($pattern, $message)) {
                $entities['property_types'][] = $type;
            }
        }
        
        // المساحات
        if (preg_match('/(\d+)\s*(?:متر|م)/u', $message, $matches)) {
            $entities['area'] = (int) $matches[1];
        }
        
        // الأسعار
        if (preg_match('/(\d+(?:,\d{3})*)\s*(?:جنيه|ألف|مليون)/u', $message, $matches)) {
            $entities['price'] = str_replace(',', '', $matches[1]);
        }
        
        // غرف النوم
        if (preg_match('/(\d+)\s*(?:غرفة|غرف|أوضة)/u', $message, $matches)) {
            $entities['bedrooms'] = (int) $matches[1];
        }
        
        return $entities;
    }
    
    /**
     * تحليل المشاعر
     */
    private function analyzeSentiment(string $message): string
    {
        $message = mb_strtolower($message);
        
        $positive = ['ممتاز', 'رائع', 'جيد', 'شكرا', 'جميل', 'حلو', 'تمام', 'عظيم'];
        $negative = ['سيء', 'مشكلة', 'غاضب', 'زعلان', 'مش كويس', 'وحش'];
        
        $positiveCount = 0;
        $negativeCount = 0;
        
        foreach ($positive as $word) {
            if (strpos($message, $word) !== false) {
                $positiveCount++;
            }
        }
        
        foreach ($negative as $word) {
            if (strpos($message, $word) !== false) {
                $negativeCount++;
            }
        }
        
        if ($positiveCount > $negativeCount) return 'positive';
        if ($negativeCount > $positiveCount) return 'negative';
        return 'neutral';
    }
    
    /**
     * كشف النبرة العاطفية
     */
    private function detectEmotionalTone(string $message): string
    {
        if (preg_match('/!+/', $message) || preg_match('/[؟?]{2,}/', $message)) {
            return 'excited';
        }
        
        if ($this->analyzeSentiment($message) === 'negative') {
            return 'frustrated';
        }
        
        return 'calm';
    }
    
    /**
     * تقييم مستوى الاستعجال
     */
    private function assessUrgencyLevel(string $message): string
    {
        if (preg_match('/(?:عاجل|ضروري|سريع|فوري|اليوم)/u', $message)) {
            return 'high';
        }
        
        if (preg_match('/(?:لا استعجال|في المستقبل|أبحث فقط)/u', $message)) {
            return 'low';
        }
        
        return 'medium';
    }
    
    /**
     * تقييم مستوى التعقيد
     */
    private function assessComplexityLevel(string $message): string
    {
        $length = mb_strlen($message);
        $questionMarks = substr_count($message, '?') + substr_count($message, '؟');
        
        if ($length > 200 || $questionMarks > 3) {
            return 'high';
        }
        
        if ($length < 50) {
            return 'low';
        }
        
        return 'medium';
    }
    
    /**
     * حساب الثقة الإجمالية
     */
    private function calculateOverallConfidence(array $analysis): float
    {
        $confidence = 0.5;
        
        if ($analysis['intent_confidence'] > 0.7) {
            $confidence += 0.2;
        }
        
        if (!empty($analysis['entities'])) {
            $confidence += 0.15;
        }
        
        if ($analysis['message_length'] > 10) {
            $confidence += 0.15;
        }
        
        return min(1.0, $confidence);
    }
    
    /**
     * كشف اللغة
     */
    private function detectLanguage(string $message): string
    {
        if (preg_match('/\p{Arabic}/u', $message)) {
            return preg_match('/[a-zA-Z]/', $message) ? 'mixed' : 'ar';
        }
        return 'en';
    }
    
    /**
     * تطبيع النص العربي
     */
    private function normalizeArabicText(string $text): string
    {
        // توحيد الهمزات
        $text = preg_replace('/[إأآا]/u', 'ا', $text);
        
        // توحيد التاء المربوطة والهاء
        $text = preg_replace('/ة/u', 'ه', $text);
        
        // إزالة التشكيل
        $text = preg_replace('/[\x{064B}-\x{065F}]/u', '', $text);
        
        return trim($text);
    }
    
    // ==================================================
    // استرجاع السياق
    // ==================================================
    
    /**
     * استرجاع السياق من الذاكرة
     */
    private function retrieveContext(int $userId, array $analysis): array
    {
        $context = [
            'user_history' => [],
            'relevant_memories' => [],
            'customer_profile' => null
        ];
        
        try {
            // استرجاع من مدير الذاكرة
            if ($this->contextMemory !== null) {
                $context['relevant_memories'] = $this->contextMemory->getFullContext(10);
                $this->performanceMetrics['memory_accesses']++;
            }
            
            // استرجاع ملف العميل
            if ($this->customerAnalyzer !== null) {
                $context['customer_profile'] = $this->customerAnalyzer->analyzeCustomerProfile();
            }
            
            // استرجاع من معرفة الكتب إذا كان متوفراً
            if ($this->bookProcessor !== null && !empty($analysis['entities'])) {
                $keywords = array_values($analysis['entities'])[0] ?? [];
                if (is_array($keywords)) {
                    $context['knowledge_base'] = $this->bookProcessor->searchKnowledge(
                        implode(' ', $keywords),
                        $analysis['language']
                    );
                }
            }
            
        } catch (Exception $e) {
            Logger::warning('Context retrieval partial failure', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $context;
    }
    
    // ==================================================
    // توليد الردود
    // ==================================================
    
    /**
     * توليد الرد المناسب
     */
    private function generateResponse(string $message, array $analysis, array $context): array
    {
        $intent = $analysis['intent'];
        
        switch ($intent) {
            case 'greeting':
                return $this->generateGreetingResponse($analysis, $context);
                
            case 'property_search':
                return $this->generatePropertySearchResponse($analysis['entities'], $context);
                
            case 'price_inquiry':
                return $this->generatePriceInquiryResponse($analysis['entities'], $context);
                
            case 'information_request':
                return $this->generateInformationResponse($analysis, $context);
                
            case 'complaint_objection':
                return $this->generateObjectionHandlingResponse($analysis, $context);
                
            case 'farewell':
                return $this->generateFarewellResponse($analysis, $context);
                
            default:
                return $this->generateGeneralResponse($analysis, $context);
        }
    }
    
    /**
     * توليد رد الترحيب
     */
    private function generateGreetingResponse(array $analysis, array $context): array
    {
        $greetings = [
            'مرحباً بك! أنا لامايا، مستشارتك العقارية. كيف يمكنني مساعدتك؟',
            'أهلاً وسهلاً! اسمي لامايا وسأكون سعيدة بمساعدتك.',
            'السلام عليكم! أنا لامايا، كيف يمكنني خدمتك اليوم؟'
        ];
        
        $hour = (int) date('H');
        $timeGreeting = $hour < 12 ? 'صباح الخير! ' : 'مساء الخير! ';
        
        return [
            'type' => 'greeting',
            'content' => $timeGreeting . $greetings[array_rand($greetings)],
            'quick_replies' => [
                'أبحث عن شقة',
                'أريد معرفة الأسعار',
                'لدي سؤال عام'
            ],
            'confidence' => 0.95
        ];
    }
    
    /**
     * توليد رد البحث عن عقار
     */
    private function generatePropertySearchResponse(array $entities, array $context): array
    {
        $response = "ممتاز! ";
        
        if (isset($entities['property_types'][0])) {
            $response .= "أفهم أنك تبحث عن {$entities['property_types'][0]}. ";
        }
        
        if (isset($entities['locations'][0])) {
            $response .= "في {$entities['locations'][0]} - اختيار رائع! ";
        }
        
        $response .= "لمساعدتك بشكل أفضل، ";
        
        $questions = [];
        if (!isset($entities['bedrooms'])) $questions[] = "كم غرفة تحتاج؟";
        if (!isset($entities['area'])) $questions[] = "ما المساحة المطلوبة؟";
        if (!isset($entities['price'])) $questions[] = "ما ميزانيتك؟";
        
        $response .= implode(' و', $questions);
        
        return [
            'type' => 'property_search',
            'content' => $response,
            'quick_replies' => [
                'أريد مزيد من التفاصيل',
                'أريد خيارات أخرى',
                'أريد تحديد الموقع'
            ],
            'confidence' => 0.85
        ];
    }
    
    /**
     * توليد رد الاستفسار عن الأسعار
     */
    private function generatePriceInquiryResponse(array $entities, array $context): array
    {
        $response = "بخصوص الأسعار، ";
        
        if (isset($entities['locations'][0])) {
            $location = $entities['locations'][0];
            $response .= "في منطقة {$location} الأسعار تبدأ من حوالي 1.5 مليون جنيه للشقق المتوسطة. ";
            $response .= "هل تريد معلومات أكثر تفصيلاً عن منطقة معينة؟";
        } else {
            $response .= "أحتاج معرفة المنطقة لأعطيك معلومات دقيقة عن الأسعار.";
        }
        
        return [
            'type' => 'price_inquiry',
            'content' => $response,
            'quick_replies' => [
                'نعم، أريد تفاصيل أكثر',
                'أريد مقارنة الأسعار',
                'أريد نصائح للتفاوض'
            ],
            'confidence' => 0.80
        ];
    }
    
    /**
     * توليد رد طلب معلومات
     */
    private function generateInformationResponse(array $analysis, array $context): array
    {
        return [
            'type' => 'information',
            'content' => 'بالتأكيد! سأكون سعيدة بتقديم المعلومات التي تحتاجها. ما هو السؤال تحديداً؟',
            'quick_replies' => [
                'معلومات عن منطقة معينة',
                'عن إجراءات الشراء',
                'عن التمويل العقاري'
            ],
            'confidence' => 0.75
        ];
    }
    
    /**
     * توليد رد معالجة الاعتراض
     */
    private function generateObjectionHandlingResponse(array $analysis, array $context): array
    {
        return [
            'type' => 'objection_handling',
            'content' => 'أفهم تماماً مخاوفك. دعني أساعدك في إيجاد حل مناسب. ما هو الشيء الذي يقلقك تحديداً؟',
            'quick_replies' => [
                'السعر مرتفع',
                'الموقع بعيد',
                'المساحة غير مناسبة'
            ],
            'confidence' => 0.70
        ];
    }
    
    /**
     * توليد رد الوداع
     */
    private function generateFarewellResponse(array $analysis, array $context): array
    {
        return [
            'type' => 'farewell',
            'content' => 'شكراً لتواصلك معنا! إذا احتجت أي مساعدة لاحقاً، أنا هنا دائماً. مع السلامة!',
            'confidence' => 0.95
        ];
    }
    
    /**
     * توليد رد عام
     */
    private function generateGeneralResponse(array $analysis, array $context): array
    {
        return [
            'type' => 'general',
            'content' => 'شكراً لرسالتك. كيف يمكنني مساعدتك بالتحديد؟',
            'quick_replies' => [
                'أبحث عن عقار',
                'أريد معلومات عامة',
                'لدي سؤال محدد'
            ],
            'confidence' => 0.60
        ];
    }
    
    // ==================================================
    // تحسين الردود
    // ==================================================
    
    /**
     * تحسين الرد
     */
    private function enhanceResponse(array $response, array $analysis, array $context): array
    {
        $enhanced = $response;
        
        // إضافة اللمسة الإنسانية
        $enhanced['content'] = $this->addHumanTouch($response['content'], $analysis);
        
        // إضافة اقتراحات ذكية
        if ($this->customerAnalyzer !== null && empty($enhanced['suggestions'])) {
            $enhanced['suggestions'] = $this->generateSmartSuggestions($analysis, $context);
        }
        
        return $enhanced;
    }
    
    /**
     * إضافة اللمسة الإنسانية
     */
    private function addHumanTouch(string $content, array $analysis): string
    {
        // إضافة عناصر التردد أحياناً (15%)
        if (rand(1, 100) <= 15) {
            $hesitations = ['يعني', 'خلاصة', 'طيب'];
            $content = $hesitations[array_rand($hesitations)] . '، ' . $content;
        }
        
        // إضافة تأكيد (20%)
        if (rand(1, 100) <= 20) {
            $confirmations = ['صح؟', 'مظبوط؟', 'واضح؟'];
            $content .= ' ' . $confirmations[array_rand($confirmations)];
        }
        
        // تعاطف مع المشاعر السلبية
        if ($analysis['sentiment'] === 'negative') {
            $empathy = ['أفهمك', 'أقدر شعورك', 'طبيعي جداً'];
            $content = $empathy[array_rand($empathy)] . '، ' . $content;
        }
        
        return $content;
    }
    
    /**
     * توليد اقتراحات ذكية
     */
    private function generateSmartSuggestions(array $analysis, array $context): array
    {
        $suggestions = [];
        
        // بناءً على النية
        if ($analysis['intent'] === 'property_search' && empty($analysis['entities']['locations'])) {
            $suggestions[] = 'حدد المنطقة المفضلة';
        }
        
        if ($analysis['intent'] === 'price_inquiry' && empty($analysis['entities']['price'])) {
            $suggestions[] = 'حدد ميزانيتك';
        }
        
        return $suggestions;
    }
    
    // ==================================================
    // حفظ وتعلم
    // ==================================================
    
    /**
     * حفظ التفاعل
     */
    private function saveInteraction(string $userMessage, array $botResponse, array $analysis): int
    {
        try {
            // حفظ رسالة المستخدم
            $stmt = $this->pdo->prepare("
                INSERT INTO chatbot_messages 
                (conversation_id, message_type, message_content, created_at)
                VALUES (?, 'user', ?, NOW())
            ");
            
            $stmt->execute([
                $this->conversationId,
                $userMessage
            ]);
            
            // حفظ رد لامايا
            $stmt = $this->pdo->prepare("
                INSERT INTO chatbot_messages 
                (conversation_id, message_type, message_content, created_at)
                VALUES (?, 'bot', ?, NOW())
            ");
            
            $stmt->execute([
                $this->conversationId,
                $botResponse['content']
            ]);
            
            return (int) $this->pdo->lastInsertId();
            
        } catch (Exception $e) {
            Logger::error('Failed to save interaction', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    /**
     * التعلم من التفاعل
     */
    private function learnFromInteraction(int $interactionId, array $analysis, array $response): void
    {
        // تنفيذ منطق التعلم هنا
        $this->performanceMetrics['patterns_applied']++;
    }
    
    /**
     * تحديث ذاكرة السياق
     */
    private function updateMemoryContext(string $userMessage, array $botResponse, array $analysis): void
    {
        try {
            if ($this->contextMemory !== null && $analysis['confidence_score'] > 0.6) {
                $this->contextMemory->saveMemory(
                    'conversation_history',
                    [
                        'user_message' => $userMessage,
                        'bot_response' => $botResponse['content'],
                        'intent' => $analysis['intent']
                    ],
                    $analysis['confidence_score'],
                    array_values($analysis['entities'])[0] ?? [],
                    $analysis['entities']
                );
            }
        } catch (Exception $e) {
            Logger::debug('Memory update failed', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * تنظيف الرسالة
     */
    private function sanitizeMessage(string $message): string
    {
        $message = trim($message);
        
        if (mb_strlen($message) > ($this->config['max_message_length'] ?? 1000)) {
            $message = mb_substr($message, 0, ($this->config['max_message_length'] ?? 1000));
        }
        
        $message = strip_tags($message);
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        
        return $message;
    }
    
    /**
     * توليد معرف جلسة
     */
    private function generateSessionId(): string
    {
        return 'lamaia_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    }
    
    /**
     * التحقق من وجود الجداول
     */
    private function verifyDatabaseTables(): void
    {
        $requiredTables = [
            'lamaia_personality',
            'chatbot_conversations',
            'chatbot_messages'
        ];
        
        foreach ($requiredTables as $table) {
            $stmt = $this->pdo->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$table]);
            
            if (!$stmt->fetch()) {
                Logger::warning("Required table missing: {$table}");
            }
        }
    }
    
    /**
     * تحميل إعدادات النظام
     */
    private function loadSystemSettings(): void
    {
        try {
            $stmt = $this->pdo->query("
                SELECT setting_key, setting_value 
                FROM lamaia_system_settings
                WHERE is_active = TRUE
            ");
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $this->config[$row['setting_key']] = $row['setting_value'];
            }
            
        } catch (Exception $e) {
            Logger::debug('Settings load failed, using defaults');
        }
    }
    
    /**
     * تحديث مقاييس الأداء
     */
    private function updatePerformanceMetrics(float $processingTime, array $analysis): void
    {
        $this->performanceMetrics['interactions_count']++;
        $this->performanceMetrics['total_processing_time'] += $processingTime;
        $this->performanceMetrics['average_processing_time'] = 
            $this->performanceMetrics['total_processing_time'] / 
            $this->performanceMetrics['interactions_count'];
        $this->performanceMetrics['processing_time'] = $processingTime;
    }
    
    /**
     * حفظ مقاييس الأداء
     */
    private function savePerformanceMetrics(): void
    {
        // يمكن حفظ المقاييس في قاعدة البيانات هنا
        Logger::info('Performance metrics', $this->performanceMetrics);
    }
    
    /**
     * هل تم تطبيق التعلم
     */
    private function wasLearningApplied(): bool
    {
        return ($this->config['learning_enabled'] ?? false) && 
               ($this->performanceMetrics['patterns_applied'] ?? 0) > 0;
    }
    
    /**
     * تدمير الكائن
     */
    public function __destruct()
    {
        if (!empty($this->performanceMetrics)) {
            $this->savePerformanceMetrics();
        }
        
        Logger::debug('Lamaia session ended', [
            'session_id' => $this->sessionId,
            'duration' => time() - $this->startTime,
            'interactions' => $this->performanceMetrics['interactions_count'] ?? 0
        ]);
    }
}