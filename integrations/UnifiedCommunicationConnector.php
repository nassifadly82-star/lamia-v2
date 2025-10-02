<?php
/**
 * موصل الاتصالات الموحد - لامايا نصيف 2.0
 * Unified Communication Connector
 * 
 * نظام موحد لإدارة الاتصالات عبر منصات متعددة
 * يعمل بتكامل كامل مع نظام لامايا وقاعدة البيانات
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
if (!class_exists('Integrations')) {
    require_once $APP . '/Integrations.php';
}

use PDO;
use Exception;
use Logger;
use Helpers;
use Integrations;

/**
 * فئة موصل الاتصالات الموحد
 * 
 * توفر واجهة موحدة للتواصل مع منصات مختلفة:
 * - WhatsApp (Meta Business API)
 * - Facebook Messenger
 * - Telegram
 * - Web Chat
 * - SMS
 */
class UnifiedCommunicationConnector
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var int معرّف المستخدم */
    private int $userId;
    
    /** @var array إعدادات الموصلات */
    private array $connectorSettings = [];
    
    /** @var array المنصات المفعّلة */
    private array $enabledPlatforms = [];
    
    /**
     * المنصات المدعومة
     */
    public const SUPPORTED_PLATFORMS = [
        'whatsapp_meta' => 'WhatsApp Business (Meta)',
        'facebook' => 'Facebook Messenger',
        'telegram' => 'Telegram',
        'web_chat' => 'Web Chat',
        'sms' => 'SMS',
        'email' => 'Email'
    ];
    
    /**
     * أنواع الرسائل
     */
    public const MESSAGE_TYPES = [
        'text' => 'نص',
        'image' => 'صورة',
        'video' => 'فيديو',
        'audio' => 'صوت',
        'document' => 'مستند',
        'location' => 'موقع',
        'contact' => 'جهة اتصال',
        'sticker' => 'ملصق',
        'interactive' => 'تفاعلي'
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
        
        // تحميل إعدادات الموصلات
        $this->loadConnectorSettings();
        
        // تحديد المنصات المفعّلة
        $this->identifyEnabledPlatforms();
        
        Logger::info('UnifiedCommunicationConnector initialized', [
            'user_id' => $userId,
            'enabled_platforms' => count($this->enabledPlatforms)
        ]);
    }
    
    // ==================================================
    // وظائف إرسال الرسائل
    // ==================================================
    
    /**
     * إرسال رسالة عبر أي منصة
     * 
     * @param string $platform المنصة
     * @param string $recipient المستلم
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array نتيجة الإرسال
     */
    public function sendMessage(
        string $platform,
        string $recipient,
        string $message,
        array $options = []
    ): array {
        try {
            // التحقق من دعم المنصة
            if (!isset(self::SUPPORTED_PLATFORMS[$platform])) {
                throw new Exception("المنصة غير مدعومة: {$platform}");
            }
            
            // التحقق من تفعيل المنصة
            if (!in_array($platform, $this->enabledPlatforms)) {
                throw new Exception("المنصة غير مفعّلة: {$platform}");
            }
            
            // إرسال حسب المنصة
            switch ($platform) {
                case 'whatsapp_meta':
                    $result = $this->sendWhatsAppMessage($recipient, $message, $options);
                    break;
                    
                case 'facebook':
                    $result = $this->sendFacebookMessage($recipient, $message, $options);
                    break;
                    
                case 'telegram':
                    $result = $this->sendTelegramMessage($recipient, $message, $options);
                    break;
                    
                case 'web_chat':
                    $result = $this->sendWebChatMessage($recipient, $message, $options);
                    break;
                    
                case 'sms':
                    $result = $this->sendSMSMessage($recipient, $message, $options);
                    break;
                    
                case 'email':
                    $result = $this->sendEmailMessage($recipient, $message, $options);
                    break;
                    
                default:
                    throw new Exception("لا يوجد معالج للمنصة: {$platform}");
            }
            
            // تسجيل الإرسال
            $this->logMessageSent($platform, $recipient, $message, $result);
            
            Logger::info('Message sent successfully', [
                'platform' => $platform,
                'recipient' => $recipient,
                'success' => $result['success'] ?? false
            ]);
            
            return $result;
            
        } catch (Exception $e) {
            Logger::error('Failed to send message', [
                'error' => $e->getMessage(),
                'platform' => $platform,
                'recipient' => $recipient
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة عبر WhatsApp (Meta Business API)
     * 
     * @param string $recipient رقم المستلم
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendWhatsAppMessage(string $recipient, string $message, array $options): array
    {
        try {
            $config = $this->connectorSettings['whatsapp_meta'] ?? [];
            
            if (empty($config['phone_number_id']) || empty($config['access_token'])) {
                throw new Exception('إعدادات WhatsApp غير مكتملة');
            }
            
            // تنظيف رقم الهاتف
            $recipient = preg_replace('/[^0-9]/', '', $recipient);
            
            // تحضير البيانات
            $apiUrl = "https://graph.facebook.com/v18.0/{$config['phone_number_id']}/messages";
            
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipient,
                'type' => 'text',
                'text' => [
                    'preview_url' => true,
                    'body' => $message
                ]
            ];
            
            // إضافة أزرار إن وجدت
            if (!empty($options['buttons'])) {
                $payload['type'] = 'interactive';
                $payload['interactive'] = [
                    'type' => 'button',
                    'body' => ['text' => $message],
                    'action' => [
                        'buttons' => $options['buttons']
                    ]
                ];
                unset($payload['text']);
            }
            
            // الإرسال
            $response = $this->makeHttpRequest($apiUrl, 'POST', $payload, [
                'Authorization: Bearer ' . $config['access_token'],
                'Content-Type: application/json'
            ]);
            
            if (isset($response['messages']) && !empty($response['messages'])) {
                return [
                    'success' => true,
                    'message_id' => $response['messages'][0]['id'] ?? null,
                    'platform' => 'whatsapp_meta'
                ];
            }
            
            throw new Exception($response['error']['message'] ?? 'فشل الإرسال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة عبر Facebook Messenger
     * 
     * @param string $recipient معرّف المستلم
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendFacebookMessage(string $recipient, string $message, array $options): array
    {
        try {
            $config = $this->connectorSettings['facebook'] ?? [];
            
            if (empty($config['page_id']) || empty($config['page_access_token'])) {
                throw new Exception('إعدادات Facebook غير مكتملة');
            }
            
            $apiUrl = "https://graph.facebook.com/v18.0/me/messages";
            
            $payload = [
                'recipient' => ['id' => $recipient],
                'message' => ['text' => $message],
                'messaging_type' => 'RESPONSE'
            ];
            
            $response = $this->makeHttpRequest($apiUrl, 'POST', $payload, [
                'Authorization: Bearer ' . $config['page_access_token'],
                'Content-Type: application/json'
            ]);
            
            if (isset($response['message_id'])) {
                return [
                    'success' => true,
                    'message_id' => $response['message_id'],
                    'platform' => 'facebook'
                ];
            }
            
            throw new Exception($response['error']['message'] ?? 'فشل الإرسال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة عبر Telegram
     * 
     * @param string $recipient معرّف المستلم
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendTelegramMessage(string $recipient, string $message, array $options): array
    {
        try {
            $config = $this->connectorSettings['telegram'] ?? [];
            
            if (empty($config['bot_token'])) {
                throw new Exception('إعدادات Telegram غير مكتملة');
            }
            
            $apiUrl = "https://api.telegram.org/bot{$config['bot_token']}/sendMessage";
            
            $payload = [
                'chat_id' => $recipient,
                'text' => $message,
                'parse_mode' => 'HTML'
            ];
            
            // إضافة لوحة مفاتيح إن وجدت
            if (!empty($options['keyboard'])) {
                $payload['reply_markup'] = json_encode([
                    'keyboard' => $options['keyboard'],
                    'resize_keyboard' => true,
                    'one_time_keyboard' => true
                ]);
            }
            
            $response = $this->makeHttpRequest($apiUrl, 'POST', $payload);
            
            if ($response['ok'] ?? false) {
                return [
                    'success' => true,
                    'message_id' => $response['result']['message_id'] ?? null,
                    'platform' => 'telegram'
                ];
            }
            
            throw new Exception($response['description'] ?? 'فشل الإرسال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة عبر Web Chat
     * 
     * @param string $recipient معرّف الجلسة
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendWebChatMessage(string $recipient, string $message, array $options): array
    {
        try {
            // حفظ في قاعدة البيانات مباشرة
            $stmt = $this->pdo->prepare("
                INSERT INTO chatbot_messages (
                    conversation_id,
                    message_type,
                    message_content,
                    processed_by,
                    created_at
                ) VALUES (
                    (SELECT id FROM chatbot_conversations WHERE session_id = :session LIMIT 1),
                    'bot',
                    :message,
                    'lamaia',
                    NOW()
                )
            ");
            
            $stmt->execute([
                ':session' => $recipient,
                ':message' => $message
            ]);
            
            return [
                'success' => true,
                'message_id' => $this->pdo->lastInsertId(),
                'platform' => 'web_chat'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة SMS
     * 
     * @param string $recipient رقم الهاتف
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendSMSMessage(string $recipient, string $message, array $options): array
    {
        try {
            $config = $this->connectorSettings['sms'] ?? [];
            
            // يمكن التكامل مع خدمات مثل Twilio, Nexmo, etc.
            // هنا مثال عام
            
            if (empty($config['api_key'])) {
                throw new Exception('إعدادات SMS غير مكتملة');
            }
            
            // مثال: استخدام API عام
            $apiUrl = $config['api_url'] ?? 'https://api.sms-provider.com/send';
            
            $payload = [
                'to' => $recipient,
                'message' => $message,
                'from' => $config['sender_id'] ?? 'LamaiaNassif'
            ];
            
            $response = $this->makeHttpRequest($apiUrl, 'POST', $payload, [
                'Authorization: Bearer ' . $config['api_key'],
                'Content-Type: application/json'
            ]);
            
            return [
                'success' => true,
                'message_id' => $response['message_id'] ?? uniqid(),
                'platform' => 'sms'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال بريد إلكتروني
     * 
     * @param string $recipient البريد الإلكتروني
     * @param string $message الرسالة
     * @param array $options خيارات إضافية
     * @return array النتيجة
     */
    private function sendEmailMessage(string $recipient, string $message, array $options): array
    {
        try {
            $config = $this->connectorSettings['email'] ?? [];
            
            $subject = $options['subject'] ?? 'رسالة من لامايا نصيف';
            $fromName = $config['from_name'] ?? 'لامايا نصيف';
            $fromEmail = $config['from_email'] ?? 'info@lamianassif.com';
            
            // إعداد الرسالة
            $headers = [
                'From: ' . $fromName . ' <' . $fromEmail . '>',
                'Reply-To: ' . $fromEmail,
                'X-Mailer: PHP/' . phpversion(),
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8'
            ];
            
            // تنسيق HTML بسيط
            $htmlMessage = "
                <html>
                <head><title>{$subject}</title></head>
                <body dir='rtl' style='font-family: Arial, sans-serif;'>
                    <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                        " . nl2br(htmlspecialchars($message)) . "
                    </div>
                </body>
                </html>
            ";
            
            $sent = mail($recipient, $subject, $htmlMessage, implode("\r\n", $headers));
            
            if ($sent) {
                return [
                    'success' => true,
                    'message_id' => uniqid('email_'),
                    'platform' => 'email'
                ];
            }
            
            throw new Exception('فشل إرسال البريد الإلكتروني');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // ==================================================
    // وظائف استقبال الرسائل
    // ==================================================
    
    /**
     * معالجة رسالة واردة من أي منصة
     * 
     * @param string $platform المنصة
     * @param array $payload البيانات الواردة
     * @return array نتيجة المعالجة
     */
    public function processIncomingMessage(string $platform, array $payload): array
    {
        try {
            // توحيد صيغة الرسالة
            $normalized = $this->normalizeMessage($platform, $payload);
            
            if (empty($normalized['user_id']) || empty($normalized['content'])) {
                throw new Exception('بيانات الرسالة غير كاملة');
            }
            
            // حفظ الرسالة في قاعدة البيانات
            $messageId = $this->saveIncomingMessage($normalized);
            
            Logger::info('Incoming message processed', [
                'platform' => $platform,
                'message_id' => $messageId,
                'user_id' => $normalized['user_id']
            ]);
            
            return [
                'success' => true,
                'message_id' => $messageId,
                'normalized' => $normalized
            ];
            
        } catch (Exception $e) {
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
     * توحيد صيغة الرسائل من منصات مختلفة
     * 
     * @param string $platform المنصة
     * @param array $data البيانات الأصلية
     * @return array البيانات الموحدة
     */
    private function normalizeMessage(string $platform, array $data): array
    {
        $normalized = [
            'platform' => $platform,
            'user_id' => '',
            'conversation_id' => '',
            'content' => '',
            'message_type' => 'text',
            'media_url' => null,
            'timestamp' => time(),
            'raw_data' => $data
        ];
        
        switch ($platform) {
            case 'whatsapp_meta':
                if (isset($data['entry'][0]['changes'][0]['value']['messages'][0])) {
                    $msg = $data['entry'][0]['changes'][0]['value']['messages'][0];
                    $normalized['user_id'] = $msg['from'] ?? '';
                    $normalized['conversation_id'] = $msg['from'] ?? '';
                    $normalized['content'] = $msg['text']['body'] ?? '';
                    $normalized['message_type'] = $msg['type'] ?? 'text';
                    
                    if (isset($msg['image']['link'])) {
                        $normalized['media_url'] = $msg['image']['link'];
                    }
                }
                break;
                
            case 'telegram':
                if (isset($data['message'])) {
                    $msg = $data['message'];
                    $normalized['user_id'] = (string)($msg['from']['id'] ?? '');
                    $normalized['conversation_id'] = (string)($msg['chat']['id'] ?? '');
                    $normalized['content'] = $msg['text'] ?? '';
                    
                    if (isset($msg['photo'])) {
                        $normalized['message_type'] = 'image';
                    }
                }
                break;
                
            case 'facebook':
                if (isset($data['entry'][0]['messaging'][0])) {
                    $msg = $data['entry'][0]['messaging'][0];
                    $normalized['user_id'] = $msg['sender']['id'] ?? '';
                    $normalized['conversation_id'] = $msg['sender']['id'] ?? '';
                    $normalized['content'] = $msg['message']['text'] ?? '';
                }
                break;
                
            case 'web_chat':
                $normalized['user_id'] = $data['user_id'] ?? '';
                $normalized['conversation_id'] = $data['session_id'] ?? '';
                $normalized['content'] = $data['message'] ?? $data['content'] ?? '';
                break;
        }
        
        return $normalized;
    }
    
    /**
     * حفظ رسالة واردة في قاعدة البيانات
     * 
     * @param array $message الرسالة الموحدة
     * @return int معرّف الرسالة
     */
    private function saveIncomingMessage(array $message): int
    {
        try {
            // البحث عن المحادثة أو إنشاء جديدة
            $conversationId = $this->getOrCreateConversation(
                $message['user_id'],
                $message['conversation_id'],
                $message['platform']
            );
            
            // حفظ الرسالة
            $stmt = $this->pdo->prepare("
                INSERT INTO chatbot_messages (
                    conversation_id,
                    message_type,
                    message_content,
                    platform_message_id,
                    created_at
                ) VALUES (
                    :conv_id,
                    'user',
                    :content,
                    :platform_id,
                    NOW()
                )
            ");
            
            $stmt->execute([
                ':conv_id' => $conversationId,
                ':content' => $message['content'],
                ':platform_id' => $message['raw_data']['message_id'] ?? null
            ]);
            
            return (int) $this->pdo->lastInsertId();
            
        } catch (Exception $e) {
            Logger::error('Failed to save incoming message', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    /**
     * الحصول على محادثة أو إنشاء جديدة
     * 
     * @param string $userId معرّف المستخدم
     * @param string $conversationId معرّف المحادثة
     * @param string $platform المنصة
     * @return int معرّف المحادثة في قاعدة البيانات
     */
    private function getOrCreateConversation(
        string $userId,
        string $conversationId,
        string $platform
    ): int {
        try {
            // البحث عن محادثة موجودة
            $stmt = $this->pdo->prepare("
                SELECT id FROM chatbot_conversations
                WHERE session_id = :session
                    AND platform = :platform
                ORDER BY created_at DESC
                LIMIT 1
            ");
            
            $stmt->execute([
                ':session' => $conversationId,
                ':platform' => $platform
            ]);
            
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing) {
                // تحديث آخر نشاط
                $updateStmt = $this->pdo->prepare("
                    UPDATE chatbot_conversations
                    SET updated_at = NOW()
                    WHERE id = :id
                ");
                $updateStmt->execute([':id' => $existing['id']]);
                
                return (int) $existing['id'];
            }
            
            // إنشاء محادثة جديدة
            $insertStmt = $this->pdo->prepare("
                INSERT INTO chatbot_conversations (
                    user_id,
                    session_id,
                    platform,
                    conversation_status,
                    created_at,
                    updated_at
                ) VALUES (
                    :user_id,
                    :session,
                    :platform,
                    'active',
                    NOW(),
                    NOW()
                )
            ");
            
            $insertStmt->execute([
                ':user_id' => $this->userId,
                ':session' => $conversationId,
                ':platform' => $platform
            ]);
            
            return (int) $this->pdo->lastInsertId();
            
        } catch (Exception $e) {
            Logger::error('Failed to get/create conversation', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    // ==================================================
    // وظائف إدارة الموصلات
    // ==================================================
    
    /**
     * تحميل إعدادات الموصلات من قاعدة البيانات
     */
    private function loadConnectorSettings(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    name,
                    config_json,
                    is_active
                FROM connectors
                WHERE user_id = :user_id
            ");
            
            $stmt->execute([':user_id' => $this->userId]);
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($row['is_active']) {
                    $config = json_decode($row['config_json'] ?? '{}', true);
                    $this->connectorSettings[$row['name']] = is_array($config) ? $config : [];
                }
            }
            
        } catch (Exception $e) {
            Logger::error('Failed to load connector settings', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تحديد المنصات المفعّلة
     */
    private function identifyEnabledPlatforms(): void
    {
        foreach (self::SUPPORTED_PLATFORMS as $platform => $name) {
            if (isset($this->connectorSettings[$platform])) {
                $this->enabledPlatforms[] = $platform;
            }
        }
        
        // Web Chat دائماً مفعّل
        if (!in_array('web_chat', $this->enabledPlatforms)) {
            $this->enabledPlatforms[] = 'web_chat';
        }
    }
    
    /**
     * اختبار اتصال منصة
     * 
     * @param string $platform المنصة
     * @return array نتيجة الاختبار
     */
    public function testPlatformConnection(string $platform): array
    {
        try {
            if (!isset(self::SUPPORTED_PLATFORMS[$platform])) {
                throw new Exception("المنصة غير مدعومة: {$platform}");
            }
            
            $config = $this->connectorSettings[$platform] ?? [];
            
            if (empty($config)) {
                throw new Exception("لا توجد إعدادات للمنصة: {$platform}");
            }
            
            // اختبار حسب المنصة
            switch ($platform) {
                case 'whatsapp_meta':
                    $testResult = $this->testWhatsAppConnection($config);
                    break;
                    
                case 'facebook':
                    $testResult = $this->testFacebookConnection($config);
                    break;
                    
                case 'telegram':
                    $testResult = $this->testTelegramConnection($config);
                    break;
                    
                default:
                    $testResult = [
                        'success' => true,
                        'message' => 'المنصة متاحة'
                    ];
            }
            
            return $testResult;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * اختبار اتصال WhatsApp
     * 
     * @param array $config الإعدادات
     * @return array النتيجة
     */
    private function testWhatsAppConnection(array $config): array
    {
        try {
            $apiUrl = "https://graph.facebook.com/v18.0/{$config['phone_number_id']}";
            
            $response = $this->makeHttpRequest($apiUrl, 'GET', null, [
                'Authorization: Bearer ' . $config['access_token']
            ]);
            
            if (isset($response['id'])) {
                return [
                    'success' => true,
                    'message' => 'الاتصال بـ WhatsApp نجح',
                    'phone_number' => $response['display_phone_number'] ?? 'غير معروف'
                ];
            }
            
            throw new Exception('فشل الاتصال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * اختبار اتصال Facebook
     * 
     * @param array $config الإعدادات
     * @return array النتيجة
     */
    private function testFacebookConnection(array $config): array
    {
        try {
            $apiUrl = "https://graph.facebook.com/v18.0/me?fields=name,id";
            
            $response = $this->makeHttpRequest($apiUrl, 'GET', null, [
                'Authorization: Bearer ' . $config['page_access_token']
            ]);
            
            if (isset($response['id'])) {
                return [
                    'success' => true,
                    'message' => 'الاتصال بـ Facebook نجح',
                    'page_name' => $response['name'] ?? 'غير معروف'
                ];
            }
            
            throw new Exception('فشل الاتصال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * اختبار اتصال Telegram
     * 
     * @param array $config الإعدادات
     * @return array النتيجة
     */
    private function testTelegramConnection(array $config): array
    {
        try {
            $apiUrl = "https://api.telegram.org/bot{$config['bot_token']}/getMe";
            
            $response = $this->makeHttpRequest($apiUrl, 'GET');
            
            if ($response['ok'] ?? false) {
                return [
                    'success' => true,
                    'message' => 'الاتصال بـ Telegram نجح',
                    'bot_name' => $response['result']['first_name'] ?? 'غير معروف'
                ];
            }
            
            throw new Exception('فشل الاتصال');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * إرسال طلب HTTP
     * 
     * @param string $url العنوان
     * @param string $method الطريقة
     * @param array|null $data البيانات
     * @param array $headers الهيدرز
     * @return array الاستجابة
     */
    private function makeHttpRequest(
        string $url,
        string $method = 'GET',
        ?array $data = null,
        array $headers = []
    ): array {
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }
        
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);
        
        if ($error) {
            throw new Exception("خطأ في الاتصال: {$error}");
        }
        
        if ($httpCode >= 400) {
            throw new Exception("خطأ HTTP: {$httpCode}");
        }
        
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : ['raw' => $response];
    }
    
    /**
     * تسجيل إرسال رسالة
     * 
     * @param string $platform المنصة
     * @param string $recipient المستلم
     * @param string $message الرسالة
     * @param array $result النتيجة
     */
    private function logMessageSent(
        string $platform,
        string $recipient,
        string $message,
        array $result
    ): void {
        try {
            // يمكن إضافة جدول لتسجيل الرسائل المرسلة
            Logger::info('Message sent logged', [
                'platform' => $platform,
                'recipient' => $recipient,
                'success' => $result['success'] ?? false
            ]);
            
        } catch (Exception $e) {
            // فشل صامت
        }
    }
    
    /**
     * الحصول على قائمة المنصات المفعّلة
     * 
     * @return array المنصات
     */
    public function getEnabledPlatforms(): array
    {
        $platforms = [];
        
        foreach ($this->enabledPlatforms as $platform) {
            $platforms[] = [
                'key' => $platform,
                'name' => self::SUPPORTED_PLATFORMS[$platform],
                'enabled' => true
            ];
        }
        
        return $platforms;
    }
    
    /**
     * الحصول على إحصائيات الاتصالات
     * 
     * @return array الإحصائيات
     */
    public function getCommunicationStats(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    platform,
                    COUNT(*) as total_conversations,
                    SUM(message_count) as total_messages
                FROM chatbot_conversations
                WHERE user_id = :user_id
                GROUP BY platform
            ");
            
            $stmt->execute([':user_id' => $this->userId]);
            
            $stats = [
                'platforms' => [],
                'total_conversations' => 0,
                'total_messages' => 0
            ];
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['platforms'][$row['platform']] = [
                    'conversations' => (int) $row['total_conversations'],
                    'messages' => (int) $row['total_messages']
                ];
                $stats['total_conversations'] += (int) $row['total_conversations'];
                $stats['total_messages'] += (int) $row['total_messages'];
            }
            
            return $stats;
            
        } catch (Exception $e) {
            Logger::error('Failed to get communication stats', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}