<?php
/**
 * API الشات المتقدم - Enhanced Lamia Chat API
 * 
 * واجهة برمجية متقدمة مع التكامل الكامل مع LamaiaAdvancedSystem
 * 
 * @package    LamiaNassif
 * @subpackage API
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-09-29
 */

declare(strict_types=1);

// إعداد الرؤوس للـ API
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');

// معالجة طلبات OPTIONS (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$APP = dirname(__DIR__, 2) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';

// تحميل النظام المتقدم
require_once dirname(__DIR__, 2) . '/personality/LamaiaAdvancedSystem.php';

use Lamaia\Core\LamaiaAdvancedSystem;

// ==========================================
// دالة إرسال استجابة JSON
// ==========================================
function sendResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ==========================================
// دالة إرسال خطأ
// ==========================================
function sendError(string $message, int $statusCode = 400, array $details = []): void {
    sendResponse([
        'success' => false,
        'error' => $message,
        'details' => $details,
        'timestamp' => date('c')
    ], $statusCode);
}

// ==========================================
// التحقق من مفتاح API
// ==========================================
function validateApiKey(): bool {
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
    
    // TODO: التحقق من المفتاح في قاعدة البيانات
    if (empty($apiKey)) {
        return false;
    }
    
    return true;
}

// التحقق من المفتاح
if (!validateApiKey()) {
    sendError('Invalid or missing API key', 401);
}

// ==========================================
// الحصول على البيانات المرسلة
// ==========================================
$method = $_SERVER['REQUEST_METHOD'];
$input = [];

if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?? [];
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid JSON input');
    }
} elseif ($method === 'GET') {
    $input = $_GET;
}

// ==========================================
// تحديد الإجراء المطلوب
// ==========================================
$action = $input['action'] ?? '';

try {
    $pdo = DB::pdo();
    
    // تهيئة النظام المتقدم
    $lamaiaSystem = new LamaiaAdvancedSystem($pdo);
    
    switch ($action) {
        case 'send_message':
            handleSendMessage($pdo, $lamaiaSystem, $input);
            break;
            
        case 'get_conversation':
            handleGetConversation($pdo, $input);
            break;
            
        case 'start_conversation':
            handleStartConversation($pdo, $lamaiaSystem, $input);
            break;
            
        case 'end_conversation':
            handleEndConversation($pdo, $input);
            break;
            
        case 'get_suggestions':
            handleGetSuggestions($lamaiaSystem, $input);
            break;
            
        case 'submit_feedback':
            handleSubmitFeedback($pdo, $input);
            break;
            
        case 'health_check':
            handleHealthCheck($pdo, $lamaiaSystem);
            break;
            
        default:
            sendError('Invalid action', 400, [
                'available_actions' => [
                    'send_message',
                    'get_conversation',
                    'start_conversation',
                    'end_conversation',
                    'get_suggestions',
                    'submit_feedback',
                    'health_check'
                ]
            ]);
    }
    
} catch (PDOException $e) {
    sendError('Database error', 500, ['message' => $e->getMessage()]);
} catch (Exception $e) {
    sendError('Server error', 500, ['message' => $e->getMessage()]);
}

// ==========================================
// معالج: إرسال رسالة (مع النظام المتقدم)
// ==========================================
function handleSendMessage(PDO $pdo, LamaiaAdvancedSystem $lamaiaSystem, array $input): void {
    $conversationId = (int)($input['conversation_id'] ?? 0);
    $message = trim($input['message'] ?? '');
    $language = $input['language'] ?? 'ar';
    $platform = $input['platform'] ?? 'web';
    $userId = $input['user_id'] ?? 'api_user_' . uniqid();
    
    if (empty($message)) {
        sendError('Message is required');
    }
    
    if ($conversationId === 0) {
        sendError('Conversation ID is required');
    }
    
    // جلب معلومات المحادثة
    $stmt = $pdo->prepare("SELECT * FROM chatbot_conversations WHERE id = :id");
    $stmt->execute([':id' => $conversationId]);
    $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$conversation) {
        sendError('Conversation not found', 404);
    }
    
    $sessionId = $conversation['session_id'];
    
    // استخدام النظام المتقدم لمعالجة الرسالة
    $metadata = [
        'conversation_id' => $conversationId,
        'language' => $language,
        'platform' => $platform
    ];
    
    $advancedResponse = $lamaiaSystem->processCustomerMessage(
        $message,
        $userId,
        $platform,
        $metadata
    );
    
    if (!$advancedResponse['success']) {
        sendError($advancedResponse['error'] ?? 'Processing failed');
    }
    
    // استخراج البيانات من الاستجابة المتقدمة
    $lamiaResponse = $advancedResponse['response'];
    $analysis = $advancedResponse['analysis'];
    $responseMessage = $lamiaResponse['content'] ?? $lamiaResponse['message'] ?? '';
    
    // تحديث عدد الرسائل في المحادثة
    $stmt = $pdo->prepare("
        UPDATE chatbot_conversations 
        SET message_count = message_count + 2,
            updated_at = NOW()
        WHERE id = :id
    ");
    $stmt->execute([':id' => $conversationId]);
    
    // تحضير الاستجابة النهائية
    $finalResponse = [
        'success' => true,
        'conversation_id' => $conversationId,
        'session_id' => $sessionId,
        'lamia_response' => [
            'message' => $responseMessage,
            'type' => $lamiaResponse['type'] ?? 'general',
            'confidence' => $lamiaResponse['confidence'] ?? $advancedResponse['confidence_score'] ?? 0.8,
            'is_price_request' => detectPriceRequest($message, $analysis),
            'suggested_actions' => $lamiaResponse['suggested_actions'] ?? [],
            'alternatives' => $lamiaResponse['alternatives'] ?? []
        ],
        'analysis' => [
            'intent' => $analysis['intent'] ?? 'general',
            'intent_confidence' => $analysis['intent_confidence'] ?? 0.0,
            'sentiment' => $analysis['sentiment'] ?? 'neutral',
            'emotional_tone' => $analysis['emotional_tone'] ?? 'neutral',
            'entities' => $analysis['entities'] ?? [],
            'language' => $analysis['language'] ?? $language
        ],
        'performance' => [
            'processing_time' => $advancedResponse['processing_time'] ?? 0,
            'personality_version' => $advancedResponse['metadata']['personality_version'] ?? '2.0',
            'learning_applied' => $advancedResponse['metadata']['learning_applied'] ?? false
        ],
        'timestamp' => date('c')
    ];
    
    // إذا كان طلب سعر، أضف معلومات التوجيه
    if ($finalResponse['lamia_response']['is_price_request']) {
        $finalResponse['lamia_response']['redirect_info'] = [
            'requires_human' => true,
            'department' => 'sales',
            'priority' => 'high',
            'redirect_message' => $language === 'ar' 
                ? 'سيتم توجيهك لفريق المبيعات للحصول على أحدث الأسعار والعروض المخصصة'
                : 'You will be redirected to our sales team for the latest prices and personalized offers'
        ];
        
        // تسجيل حدث التوجيه
        $stmt = $pdo->prepare("
            INSERT INTO chatbot_events (
                conversation_id,
                event_type,
                event_data,
                created_at
            ) VALUES (
                :conv_id,
                'price_redirect',
                :data,
                NOW()
            )
        ");
        
        $stmt->execute([
            ':conv_id' => $conversationId,
            ':data' => json_encode([
                'original_message' => $message,
                'detected_keywords' => $analysis['entities']['price_keywords'] ?? [],
                'redirect_reason' => 'price_inquiry'
            ], JSON_UNESCAPED_UNICODE)
        ]);
    }
    
    sendResponse($finalResponse);
}

// ==========================================
// معالج: بدء محادثة جديدة (مع النظام المتقدم)
// ==========================================
function handleStartConversation(PDO $pdo, LamaiaAdvancedSystem $lamaiaSystem, array $input): void {
    $customerName = trim($input['customer_name'] ?? 'Guest');
    $language = $input['language'] ?? 'ar';
    $platform = $input['platform'] ?? 'web';
    $customerData = $input['customer_data'] ?? [];
    $userId = $input['user_id'] ?? 'api_user_' . uniqid();
    
    // إنشاء session_id جديد
    $sessionId = uniqid('session_', true);
    
    // إنشاء المحادثة في قاعدة البيانات
    $stmt = $pdo->prepare("
        INSERT INTO chatbot_conversations (
            session_id,
            user_identifier,
            platform,
            language,
            status,
            created_at,
            updated_at
        ) VALUES (
            :session_id,
            :user_id,
            :platform,
            :language,
            'active',
            NOW(),
            NOW()
        )
    ");
    
    $stmt->execute([
        ':session_id' => $sessionId,
        ':user_id' => $userId,
        ':platform' => $platform,
        ':language' => $language
    ]);
    
    $conversationId = $pdo->lastInsertId();
    
    // رسالة ترحيبية من النظام المتقدم
    $welcomeMetadata = [
        'conversation_id' => $conversationId,
        'is_first_message' => true,
        'language' => $language,
        'platform' => $platform
    ];
    
    $welcomeResponse = $lamaiaSystem->processCustomerMessage(
        '', // رسالة فارغة للحصول على الترحيب
        $userId,
        $platform,
        $welcomeMetadata
    );
    
    $welcomeMessage = $welcomeResponse['response']['content'] ?? getWelcomeMessage($language);
    
    sendResponse([
        'success' => true,
        'conversation_id' => $conversationId,
        'session_id' => $sessionId,
        'welcome_message' => $welcomeMessage,
        'language' => $language,
        'platform' => $platform,
        'system_info' => [
            'personality_version' => $welcomeResponse['metadata']['personality_version'] ?? '2.0',
            'capabilities' => [
                'multilingual' => true,
                'price_redirect' => true,
                'learning_enabled' => true,
                'context_aware' => true
            ]
        ],
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: الحصول على المحادثة
// ==========================================
function handleGetConversation(PDO $pdo, array $input): void {
    $conversationId = (int)($input['conversation_id'] ?? 0);
    
    if ($conversationId === 0) {
        sendError('Conversation ID is required');
    }
    
    // جلب بيانات المحادثة
    $stmt = $pdo->prepare("
        SELECT * FROM chatbot_conversations WHERE id = :id
    ");
    $stmt->execute([':id' => $conversationId]);
    $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$conversation) {
        sendError('Conversation not found', 404);
    }
    
    // جلب الرسائل
    $stmt = $pdo->prepare("
        SELECT 
            id,
            message_type,
            message_content,
            message_intent,
            confidence_score,
            created_at
        FROM chatbot_messages 
        WHERE conversation_id = :conv_id
        ORDER BY created_at ASC
    ");
    $stmt->execute([':conv_id' => $conversationId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // جلب إحصائيات التحليل
    $stmt = $pdo->prepare("
        SELECT 
            AVG(response_quality) as avg_quality,
            AVG(confidence_score) as avg_confidence,
            user_satisfaction
        FROM lamaia_interaction_analysis 
        WHERE conversation_id = :conv_id
    ");
    $stmt->execute([':conv_id' => $conversationId]);
    $analytics = $stmt->fetch(PDO::FETCH_ASSOC);
    
    sendResponse([
        'success' => true,
        'conversation' => [
            'id' => $conversation['id'],
            'session_id' => $conversation['session_id'],
            'user_identifier' => $conversation['user_identifier'],
            'language' => $conversation['language'],
            'platform' => $conversation['platform'],
            'status' => $conversation['status'],
            'message_count' => $conversation['message_count'],
            'created_at' => $conversation['created_at'],
            'updated_at' => $conversation['updated_at']
        ],
        'messages' => $messages,
        'analytics' => [
            'avg_quality' => round($analytics['avg_quality'] ?? 0, 2),
            'avg_confidence' => round($analytics['avg_confidence'] ?? 0, 2),
            'satisfaction' => $analytics['user_satisfaction'] ?? null
        ],
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: إنهاء المحادثة
// ==========================================
function handleEndConversation(PDO $pdo, array $input): void {
    $conversationId = (int)($input['conversation_id'] ?? 0);
    
    if ($conversationId === 0) {
        sendError('Conversation ID is required');
    }
    
    $stmt = $pdo->prepare("
        UPDATE chatbot_conversations 
        SET status = 'completed', updated_at = NOW()
        WHERE id = :id
    ");
    
    $stmt->execute([':id' => $conversationId]);
    
    sendResponse([
        'success' => true,
        'conversation_id' => $conversationId,
        'status' => 'completed',
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: الحصول على اقتراحات (من النظام المتقدم)
// ==========================================
function handleGetSuggestions(LamaiaAdvancedSystem $lamaiaSystem, array $input): void {
    $language = $input['language'] ?? 'ar';
    $context = $input['context'] ?? [];
    
    // يمكن استخدام النظام المتقدم للحصول على اقتراحات ذكية
    // حالياً نستخدم اقتراحات ثابتة
    $suggestions = getSuggestedQuestions($language);
    
    sendResponse([
        'success' => true,
        'suggestions' => $suggestions,
        'language' => $language,
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: إرسال تقييم
// ==========================================
function handleSubmitFeedback(PDO $pdo, array $input): void {
    $conversationId = (int)($input['conversation_id'] ?? 0);
    $rating = (int)($input['rating'] ?? 0);
    $comment = trim($input['comment'] ?? '');
    
    if ($conversationId === 0) {
        sendError('Conversation ID is required');
    }
    
    if ($rating < 1 || $rating > 5) {
        sendError('Rating must be between 1 and 5');
    }
    
    // تحويل التقييم إلى enum
    $satisfactionMap = [
        1 => 'very_dissatisfied',
        2 => 'dissatisfied',
        3 => 'neutral',
        4 => 'satisfied',
        5 => 'very_satisfied'
    ];
    
    $satisfaction = $satisfactionMap[$rating];
    
    // تحديث المحادثة
    $stmt = $pdo->prepare("
        UPDATE chatbot_conversations 
        SET user_satisfaction = :satisfaction
        WHERE id = :id
    ");
    
    $stmt->execute([
        ':satisfaction' => $satisfaction,
        ':id' => $conversationId
    ]);
    
    // حفظ التعليق إذا وُجد
    if (!empty($comment)) {
        $stmt = $pdo->prepare("
            INSERT INTO chatbot_feedback (
                conversation_id,
                feedback_text,
                rating,
                created_at
            ) VALUES (
                :conv_id,
                :feedback,
                :rating,
                NOW()
            )
        ");
        
        $stmt->execute([
            ':conv_id' => $conversationId,
            ':feedback' => $comment,
            ':rating' => $rating
        ]);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Thank you for your feedback',
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: فحص الصحة
// ==========================================
function handleHealthCheck(PDO $pdo, LamaiaAdvancedSystem $lamaiaSystem): void {
    // فحص الاتصال بقاعدة البيانات
    $stmt = $pdo->query("SELECT 1");
    $dbOk = $stmt !== false;
    
    // إحصائيات سريعة
    $stats = [];
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM chatbot_conversations");
        $stats['total_conversations'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM chatbot_conversations WHERE DATE(created_at) = CURDATE()");
        $stats['today_conversations'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM lamaia_learning_patterns WHERE is_active = TRUE");
        $stats['active_learning_patterns'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT personality_version FROM lamaia_personality WHERE is_active = TRUE LIMIT 1");
        $stats['personality_version'] = $stmt->fetchColumn() ?: '2.0';
        
    } catch (Exception $e) {
        $stats['error'] = $e->getMessage();
    }
    
    sendResponse([
        'success' => true,
        'status' => 'healthy',
        'database' => $dbOk ? 'connected' : 'disconnected',
        'version' => '2.0',
        'api' => 'Lamia Nassif Enhanced Chat API with Advanced System',
        'features' => [
            'advanced_processing' => true,
            'machine_learning' => true,
            'context_awareness' => true,
            'multi_language' => true,
            'price_detection' => true,
            'personality_system' => true
        ],
        'stats' => $stats,
        'timestamp' => date('c')
    ]);
}

// ==========================================
// دالة كشف طلبات الأسعار
// ==========================================
function detectPriceRequest(string $message, array $analysis): bool {
    // فحص من التحليل المتقدم أولاً
    if (isset($analysis['intent']) && $analysis['intent'] === 'price_inquiry') {
        return true;
    }
    
    // كلمات مفتاحية إضافية
    $priceKeywords = [
        'ar' => ['سعر', 'كام', 'تكلفة', 'ثمن', 'أسعار', 'تمن', 'كم سعر', 'بكام', 'بكم'],
        'en' => ['price', 'cost', 'how much', 'expensive', 'pricing', 'rate', 'fee']
    ];
    
    $messageLower = mb_strtolower($message);
    
    foreach ($priceKeywords as $lang => $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($messageLower, $keyword) !== false) {
                return true;
            }
        }
    }
    
    return false;
}

// ==========================================
// الحصول على رسالة ترحيبية
// ==========================================
function getWelcomeMessage(string $language): string {
    $messages = [
        'ar' => 'مرحباً بك! 😊 أنا لامايا نصيف، مستشارة خدمة العملاء. يسعدني مساعدتك في الإجابة عن استفساراتك حول المشاريع العقارية المتاحة. كيف يمكنني مساعدتك اليوم؟',
        'en' => 'Welcome! 😊 I\'m Lamia Nassif, Customer Service Consultant. I\'m happy to help answer your questions about available real estate projects. How can I assist you today?'
    ];
    
    return $messages[$language] ?? $messages['ar'];
}

// ==========================================
// الحصول على أسئلة مقترحة
// ==========================================
function getSuggestedQuestions(string $language): array {
    $suggestions = [
        'ar' => [
            'ما هي المرافق المتاحة في المشاريع؟',
            'أين تقع المشاريع؟',
            'ما هي المساحات المتاحة؟',
            'متى موعد التسليم؟',
            'هل يوجد تقسيط؟'
        ],
        'en' => [
            'What amenities are available in the projects?',
            'Where are the projects located?',
            'What sizes are available?',
            'When is the delivery date?',
            'Is there installment payment?'
        ]
    ];
    
    return $suggestions[$language] ?? $suggestions['ar'];
}

/*
==========================================
ملاحظات التكامل:
==========================================

1. هذا الـ API يستخدم LamaiaAdvancedSystem كطبقة معالجة داخلية
2. جميع الرسائل تُعالج عبر النظام المتقدم أولاً
3. الجداول المستخدمة هي جداول النظام القديم:
   - chatbot_conversations
   - chatbot_messages
   - lamaia_interaction_analysis
   - lamaia_learning_patterns
   - lamaia_personality
   
4. يمكن استخدام هذا API من أي منصة خارجية
5. يدعم جميع ميزات النظام المتقدم (التعلم، الذاكرة، التحليل)
*/