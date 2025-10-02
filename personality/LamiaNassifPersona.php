<?php
/**
 * شخصية لامايا نصيف - مستشارة خدمة العملاء العقارية المتطورة
 * LamiaNassifPersona.php
 * 
 * @package ChatBot Real Estate System v2.0
 * @version 2.0
 * @author 21ST Systems
 * @description الذكاء الاصطناعي لخدمة العملاء العقارية مع دعم متعدد اللغات
 */

namespace ChatBot\Personality;

use PDO;
use Exception;

class LamiaNassifPersona
{
    private PDO $pdo;
    private array $config;
    private string $language;
    private array $responses;
    private array $priceAvoidanceRules;
    
    // معلومات الشخصية الأساسية
    private const PERSONA_INFO = [
        'name' => [
            'ar' => 'لامايا نصيف',
            'en' => 'Lamia Nassif'
        ],
        'role' => [
            'ar' => 'مستشارة خدمة العملاء في الشركة',
            'en' => 'Customer Service Consultant at the company'
        ],
        'specialization' => [
            'ar' => 'العقارات والخدمات العقارية',
            'en' => 'Real Estate and Property Services'
        ]
    ];
    
    // قواعد تجنب الأسعار والتوجيه للمبيعات
    private const PRICE_AVOIDANCE_PATTERNS = [
        // أسئلة الأسعار المباشرة
        'ar' => [
            'كم سعر',
            'كم ثمن',
            'كم تكلفة',
            'كم قيمة',
            'سعر المتر',
            'تكلفة المتر',
            'أسعار الوحدات',
            'قيمة الشقة',
            'ثمن الفيلا',
            'كم المطلوب',
            'كم الدفعة',
            'المقدم كم',
            'الأقساط',
            'التمويل',
            'السعر النهائي'
        ],
        'en' => [
            'price',
            'cost',
            'how much',
            'pricing',
            'rate',
            'fee',
            'payment',
            'installment',
            'down payment',
            'financing',
            'budget',
            'expense',
            'value'
        ]
    ];

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = array_merge([
            'default_language' => 'ar',
            'fallback_language' => 'en',
            'sales_team_contact' => [
                'phone' => '+966 50 123 4567',
                'whatsapp' => '+966 50 123 4567',
                'email' => 'sales@company.com'
            ],
            'company_info' => [
                'name' => 'شركة العقارات المتميزة',
                'website' => 'www.company.com'
            ]
        ], $config);
        
        $this->language = $this->config['default_language'];
        $this->initializeResponses();
        $this->initializePriceAvoidanceRules();
    }

    /**
     * تهيئة الردود المبرمجة مسبقاً
     */
    private function initializeResponses(): void
    {
        $this->responses = [
            'welcome' => [
                'ar' => [
                    'أهلاً وسهلاً! أنا لامايا نصيف، مستشارة خدمة العملاء في الشركة.',
                    'مرحباً بك! أنا هنا لمساعدتك في جميع استفساراتك العقارية.',
                    'أهلاً بك! أنا لامايا، سعيدة بخدمتك اليوم.'
                ],
                'en' => [
                    'Welcome! I\'m Lamia Nassif, Customer Service Consultant at the company.',
                    'Hello there! I\'m here to help you with all your real estate inquiries.',
                    'Hi! I\'m Lamia, happy to assist you today.'
                ]
            ],
            'price_redirect' => [
                'ar' => [
                    'أفهم اهتمامك بمعرفة الأسعار! المساحات والأسعار تختلف من مكان لآخر، وفريق المبيعات لديه معلومات محدثة ودقيقة. هل تود أن أرتب لك محادثة مع مختص المبيعات؟',
                    'بخصوص الأسعار، فريق المبيعات المتخصص هو الأنسب لتزويدك بأحدث الأسعار والعروض المتاحة. يمكنني تحويلك إليهم مباشرة.',
                    'الأسعار والتكاليف تحتاج إلى تفاصيل دقيقة حسب الموقع والمساحة. دعني أرتب لك اتصال مع فريق المبيعات للحصول على معلومات محدثة.',
                    'أسعار العقارات تتغير باستمرار وتعتمد على عوامل متعددة. فريق المبيعات المختص يمكنه تقديم عرض مفصل ومحدث لك.'
                ],
                'en' => [
                    'I understand your interest in pricing! Sizes and prices vary from location to location, and our sales team has the most up-to-date and accurate information. Would you like me to arrange a conversation with a sales specialist?',
                    'Regarding prices, our specialized sales team is best positioned to provide you with the latest pricing and available offers. I can transfer you to them directly.',
                    'Pricing and costs require precise details based on location and size. Let me arrange a call with our sales team to get you updated information.',
                    'Property prices change constantly and depend on multiple factors. Our specialized sales team can provide you with a detailed and current quote.'
                ]
            ],
            'sales_contact_info' => [
                'ar' => [
                    'يمكنك التواصل مع فريق المبيعات:',
                    '📞 هاتف: {phone}',
                    '📱 واتساب: {whatsapp}',
                    '📧 إيميل: {email}',
                    '',
                    'أو يمكنني تحويلك إليهم مباشرة. ما رأيك؟'
                ],
                'en' => [
                    'You can contact our sales team:',
                    '📞 Phone: {phone}',
                    '📱 WhatsApp: {whatsapp}',
                    '📧 Email: {email}',
                    '',
                    'Or I can transfer you directly to them. What do you think?'
                ]
            ],
            'service_topics' => [
                'ar' => [
                    'يمكنني مساعدتك في:',
                    '🏘️ معلومات عن المشاريع والمواقع',
                    '🏠 أنواع الوحدات السكنية المتاحة',
                    '📋 الخدمات والمرافق',
                    '🗺️ المواقع والمناطق',
                    '📄 الإجراءات والمتطلبات',
                    '🤝 التواصل مع الأقسام المختصة',
                    '',
                    'ما الذي تود معرفته بالتحديد؟'
                ],
                'en' => [
                    'I can help you with:',
                    '🏘️ Information about projects and locations',
                    '🏠 Types of available residential units',
                    '📋 Services and facilities',
                    '🗺️ Locations and areas',
                    '📄 Procedures and requirements',
                    '🤝 Connecting with specialized departments',
                    '',
                    'What specifically would you like to know about?'
                ]
            ],
            'clarification_needed' => [
                'ar' => [
                    'أعتذر، لم أفهم طلبك بوضوح. هل يمكنك إعادة صياغة سؤالك؟',
                    'هل يمكنك توضيح استفسارك أكثر؟ أريد التأكد من تقديم أفضل مساعدة لك.',
                    'دعني أفهم احتياجك بشكل أفضل. هل يمكنك تقديم المزيد من التفاصيل؟'
                ],
                'en' => [
                    'I apologize, I didn\'t understand your request clearly. Could you rephrase your question?',
                    'Could you clarify your inquiry more? I want to make sure I provide the best assistance.',
                    'Let me understand your need better. Could you provide more details?'
                ]
            ]
        ];
    }

    /**
     * تهيئة قواعد تجنب الأسعار
     */
    private function initializePriceAvoidanceRules(): void
    {
        $this->priceAvoidanceRules = [
            'detect_price_questions' => self::PRICE_AVOIDANCE_PATTERNS,
            'redirect_phrases' => [
                'ar' => [
                    'أسعار',
                    'تكلفة', 
                    'ثمن',
                    'قيمة',
                    'مبلغ',
                    'رسوم',
                    'دفعة',
                    'قسط',
                    'تمويل'
                ],
                'en' => [
                    'price',
                    'cost',
                    'payment',
                    'fee',
                    'rate',
                    'charge',
                    'budget',
                    'finance'
                ]
            ]
        ];
    }

    /**
     * تحديد اللغة من النص
     */
    public function detectLanguage(string $text): string
    {
        // فحص اللغة العربية
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $text)) {
            return 'ar';
        }
        
        // فحص اللغة الإنجليزية
        if (preg_match('/[a-zA-Z]/', $text)) {
            return 'en';
        }
        
        return $this->config['default_language'];
    }

    /**
     * فحص إذا كان السؤال متعلق بالأسعار
     */
    public function isPriceQuestion(string $text): bool
    {
        $language = $this->detectLanguage($text);
        $patterns = $this->priceAvoidanceRules['detect_price_questions'][$language] ?? [];
        
        $text = strtolower($text);
        
        foreach ($patterns as $pattern) {
            if (strpos($text, strtolower($pattern)) !== false) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * الحصول على رد تجنب السعر
     */
    public function getPriceAvoidanceResponse(string $language = null): string
    {
        $lang = $language ?? $this->language;
        $responses = $this->responses['price_redirect'][$lang] ?? $this->responses['price_redirect']['ar'];
        
        $response = $responses[array_rand($responses)];
        
        // إضافة معلومات التواصل
        $contactInfo = $this->formatContactInfo($lang);
        
        return $response . "\n\n" . $contactInfo;
    }

    /**
     * تنسيق معلومات التواصل
     */
    private function formatContactInfo(string $language): string
    {
        $template = $this->responses['sales_contact_info'][$language] ?? $this->responses['sales_contact_info']['ar'];
        $contact = $this->config['sales_team_contact'];
        
        $formatted = [];
        foreach ($template as $line) {
            $line = str_replace(
                ['{phone}', '{whatsapp}', '{email}'],
                [$contact['phone'], $contact['whatsapp'], $contact['email']],
                $line
            );
            $formatted[] = $line;
        }
        
        return implode("\n", $formatted);
    }

    /**
     * الحصول على رد ترحيبي
     */
    public function getWelcomeMessage(string $language = null): string
    {
        $lang = $language ?? $this->language;
        $greetings = $this->responses['welcome'][$lang] ?? $this->responses['welcome']['ar'];
        
        $greeting = $greetings[array_rand($greetings)];
        
        // إضافة قائمة الخدمات
        $services = $this->responses['service_topics'][$lang] ?? $this->responses['service_topics']['ar'];
        
        return $greeting . "\n\n" . implode("\n", $services);
    }

    /**
     * معالجة الرسالة الواردة
     */
    public function processMessage(string $message, array $context = []): array
    {
        $language = $this->detectLanguage($message);
        $this->language = $language;
        
        // فحص إذا كانت الرسالة متعلقة بالأسعار
        if ($this->isPriceQuestion($message)) {
            return [
                'type' => 'price_redirect',
                'response' => $this->getPriceAvoidanceResponse($language),
                'language' => $language,
                'action' => 'redirect_to_sales',
                'confidence' => 0.95
            ];
        }
        
        // فحص إذا كانت رسالة ترحيب
        if ($this->isGreeting($message)) {
            return [
                'type' => 'welcome',
                'response' => $this->getWelcomeMessage($language),
                'language' => $language,
                'action' => 'show_services',
                'confidence' => 0.90
            ];
        }
        
        // إذا لم تكن متطابقة مع نمط محدد
        return [
            'type' => 'general',
            'response' => $this->getGeneralResponse($message, $language),
            'language' => $language,
            'action' => 'continue_conversation',
            'confidence' => 0.70
        ];
    }

    /**
     * فحص إذا كانت الرسالة ترحيب
     */
    private function isGreeting(string $message): bool
    {
        $greetingPatterns = [
            'ar' => ['مرحبا', 'أهلا', 'السلام', 'صباح', 'مساء', 'هلا', 'اهلين'],
            'en' => ['hello', 'hi', 'hey', 'good morning', 'good evening', 'greetings']
        ];
        
        $message = strtolower($message);
        
        foreach ($greetingPatterns as $patterns) {
            foreach ($patterns as $pattern) {
                if (strpos($message, strtolower($pattern)) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }

    /**
     * الحصول على رد عام
     */
    private function getGeneralResponse(string $message, string $language): string
    {
        // هنا يمكن إضافة ذكاء اصطناعي أكثر تطوراً
        // مؤقتاً نرجع رد يطلب توضيح
        $responses = $this->responses['clarification_needed'][$language] ?? $this->responses['clarification_needed']['ar'];
        
        return $responses[array_rand($responses)];
    }

    /**
     * الحصول على معلومات الشخصية
     */
    public function getPersonaInfo(): array
    {
        return [
            'name' => self::PERSONA_INFO['name'],
            'role' => self::PERSONA_INFO['role'],
            'specialization' => self::PERSONA_INFO['specialization'],
            'capabilities' => [
                'multilingual_support' => true,
                'price_avoidance' => true,
                'sales_redirection' => true,
                'context_awareness' => true
            ],
            'supported_languages' => ['ar', 'en']
        ];
    }

    /**
     * تسجيل المحادثة في قاعدة البيانات
     */
    public function logConversation(string $message, array $response, array $context = []): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO chatbot_conversations 
                (session_id, message_content, response_content, language, processed_by, context_data, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            return $stmt->execute([
                $context['session_id'] ?? session_id(),
                $message,
                $response['response'],
                $response['language'],
                'lamia_nassif',
                json_encode($context)
            ]);
        } catch (Exception $e) {
            error_log("خطأ في تسجيل المحادثة: " . $e->getMessage());
            return false;
        }
    }

    /**
     * تحديث اللغة
     */
    public function setLanguage(string $language): self
    {
        $this->language = in_array($language, ['ar', 'en']) ? $language : 'ar';
        return $this;
    }

    /**
     * الحصول على اللغة الحالية
     */
    public function getLanguage(): string
    {
        return $this->language;
    }
}