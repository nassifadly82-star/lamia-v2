<?php
/**
 * نظام تصدير المحادثات المتقدم - لامايا نصيف 2.0
 * ConversationExporter.php
 * 
 * @package ChatBot Real Estate System v2.0
 * @version 2.0
 * @author 21ST Systems
 * @description نظام تصدير تلقائي للمحادثات مع تكامل CRM وتلخيص ذكي
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

use ChatBot\Personality\LamiaNassifPersona;
use ChatBot\Personality\ProfessionalTranslator;

Security::startSession();

/* تبديل اللغة من الرابط */
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/ConversationExporter.php');
}

$lang = I18n::lang();
$user = $_SESSION['user'] ?? null;
if (!$user) { 
    Helpers::redirect('/admin/login.php'); 
}

if (!in_array($user['role'] ?? 'user', ['admin','super'], true)) {
    http_response_code(403); 
    exit('Forbidden');
}

class ConversationExporter
{
    private PDO $pdo;
    private LamiaNassifPersona $persona;
    private ProfessionalTranslator $translator;
    private array $config;
    private array $exportStats;
    
    // تنسيقات التصدير المدعومة
    private const EXPORT_FORMATS = [
        'excel' => 'Microsoft Excel (.xlsx)',
        'csv' => 'Comma Separated Values (.csv)',
        'json' => 'JavaScript Object Notation (.json)',
        'xml' => 'Extensible Markup Language (.xml)',
        'pdf' => 'Portable Document Format (.pdf)',
        'crm_format' => 'تنسيق CRM مخصص'
    ];
    
    // أنواع التقارير
    private const REPORT_TYPES = [
        'daily' => 'تقرير يومي',
        'weekly' => 'تقرير أسبوعي', 
        'monthly' => 'تقرير شهري',
        'custom_date' => 'فترة مخصصة',
        'conversation_specific' => 'محادثة محددة',
        'customer_profile' => 'ملف شخصي للعميل',
        'performance_analysis' => 'تحليل الأداء'
    ];

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->persona = new LamiaNassifPersona($pdo);
        $this->translator = new ProfessionalTranslator($pdo);
        $this->config = array_merge([
            'auto_export_enabled' => true,
            'export_after_conversation' => true,
            'export_directory' => 'storage/exports/',
            'crm_export_directory' => 'storage/crm_exports/',
            'temp_directory' => 'storage/temp/',
            'max_export_size' => 50 * 1024 * 1024, // 50MB
            'excel_template_path' => 'templates/conversation_export_template.xlsx',
            'pdf_template_path' => 'templates/conversation_report_template.html',
            'supported_crm_formats' => ['salesforce', 'hubspot', 'zoho', 'custom'],
            'auto_cleanup_days' => 30,
            'compression_enabled' => true,
            'encryption_enabled' => false
        ], $config);
        
        $this->exportStats = [];
        $this->initializeDirectories();
    }

    /**
     * تهيئة مجلدات التصدير
     */
    private function initializeDirectories(): void
    {
        $directories = [
            $this->config['export_directory'],
            $this->config['crm_export_directory'],
            $this->config['temp_directory']
        ];
        
        foreach ($directories as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * التصدير التلقائي بعد انتهاء المحادثة - الوظيفة الرئيسية
     */
    public function autoExportAfterConversation(int $conversationId, array $options = []): array
    {
        try {
            if (!$this->config['auto_export_enabled'] || !$this->config['export_after_conversation']) {
                return [
                    'success' => false,
                    'message' => 'التصدير التلقائي معطل',
                    'auto_export' => false
                ];
            }

            // تحليل المحادثة وتلخيصها
            $conversationAnalysis = $this->analyzeConversation($conversationId);
            if (!$conversationAnalysis['success']) {
                return $conversationAnalysis;
            }

            // إنشاء ملف شخصي للعميل
            $customerProfile = $this->generateCustomerProfile($conversationId, $conversationAnalysis);
            
            // تحضير البيانات للتصدير
            $exportData = $this->prepareExportData($conversationId, $conversationAnalysis, $customerProfile);
            
            // تصدير بتنسيقات متعددة
            $exportResults = [];
            $defaultFormats = ['excel', 'json', 'crm_format'];
            
            foreach ($defaultFormats as $format) {
                $result = $this->exportToFormat($exportData, $format, [
                    'auto_export' => true,
                    'conversation_id' => $conversationId
                ]);
                $exportResults[$format] = $result;
            }
            
            // إرسال إلى CRM إذا كان مُفعل
            $crmResult = $this->sendToCRM($exportData, $customerProfile);
            
            // حفظ سجل التصدير
            $this->logExportActivity($conversationId, $exportResults, $crmResult);
            
            return [
                'success' => true,
                'conversation_id' => $conversationId,
                'auto_export' => true,
                'export_results' => $exportResults,
                'crm_result' => $crmResult,
                'customer_profile' => $customerProfile,
                'analysis_summary' => $conversationAnalysis['summary'],
                'exported_at' => date('Y-m-d H:i:s')
            ];

        } catch (Exception $e) {
            error_log("خطأ في التصدير التلقائي: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'conversation_id' => $conversationId,
                'auto_export' => true
            ];
        }
    }

    /**
     * تحليل المحادثة وتلخيصها
     */
    private function analyzeConversation(int $conversationId): array
    {
        try {
            // جلب بيانات المحادثة
            $stmt = $this->pdo->prepare("
                SELECT 
                    c.*,
                    COUNT(m.id) as message_count,
                    MIN(m.created_at) as first_message,
                    MAX(m.created_at) as last_message,
                    AVG(m.confidence_score) as avg_confidence
                FROM chatbot_conversations c
                LEFT JOIN chatbot_messages m ON c.id = m.conversation_id
                WHERE c.id = ?
                GROUP BY c.id
            ");
            $stmt->execute([$conversationId]);
            $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$conversation) {
                return [
                    'success' => false,
                    'error' => 'المحادثة غير موجودة'
                ];
            }

            // جلب رسائل المحادثة
            $stmt = $this->pdo->prepare("
                SELECT 
                    message_type, message_content, message_intent, 
                    entities_extracted, confidence_score, created_at,
                    properties_mentioned, user_satisfaction
                FROM chatbot_messages 
                WHERE conversation_id = ? 
                ORDER BY created_at ASC
            ");
            $stmt->execute([$conversationId]);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // تحليل المحتوى
            $analysis = $this->performConversationAnalysis($conversation, $messages);
            
            return [
                'success' => true,
                'conversation' => $conversation,
                'messages' => $messages,
                'analysis' => $analysis,
                'summary' => $this->generateConversationSummary($conversation, $messages, $analysis)
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * إجراء تحليل متقدم للمحادثة
     */
    private function performConversationAnalysis(array $conversation, array $messages): array
    {
        $analysis = [
            'customer_needs' => [],
            'property_interests' => [],
            'communication_preferences' => [],
            'satisfaction_level' => 0.0,
            'lead_quality' => 'low',
            'follow_up_recommendations' => [],
            'preferred_contact_times' => [],
            'budget_indicators' => [],
            'urgency_level' => 'low'
        ];

        // تحليل الاحتياجات من الرسائل
        foreach ($messages as $message) {
            if ($message['message_type'] === 'user') {
                // استخراج الاحتياجات
                $needs = $this->extractCustomerNeeds($message['message_content']);
                $analysis['customer_needs'] = array_merge($analysis['customer_needs'], $needs);
                
                // استخراج اهتمامات العقارات
                if (!empty($message['properties_mentioned'])) {
                    $properties = json_decode($message['properties_mentioned'], true) ?: [];
                    $analysis['property_interests'] = array_merge($analysis['property_interests'], $properties);
                }
                
                // استخراج مؤشرات الميزانية
                $budgetIndicators = $this->extractBudgetIndicators($message['message_content']);
                $analysis['budget_indicators'] = array_merge($analysis['budget_indicators'], $budgetIndicators);
                
                // تحديد مستوى الاستعجال
                $urgency = $this->detectUrgencyLevel($message['message_content']);
                if ($urgency > $analysis['urgency_level']) {
                    $analysis['urgency_level'] = $urgency;
                }
            }
            
            // حساب مستوى الرضا
            if (!empty($message['user_satisfaction'])) {
                $analysis['satisfaction_level'] = max($analysis['satisfaction_level'], (float)$message['user_satisfaction']);
            }
        }

        // تحليل تفضيلات التواصل
        $analysis['communication_preferences'] = $this->analyzeCommmunicationPreferences($conversation, $messages);
        
        // تحديد جودة العميل المحتمل
        $analysis['lead_quality'] = $this->assessLeadQuality($conversation, $messages, $analysis);
        
        // توصيات المتابعة
        $analysis['follow_up_recommendations'] = $this->generateFollowUpRecommendations($analysis);
        
        // أفضل أوقات التواصل
        $analysis['preferred_contact_times'] = $this->suggestOptimalContactTimes($conversation, $messages);

        return $analysis;
    }

    /**
     * استخراج احتياجات العميل
     */
    private function extractCustomerNeeds(string $messageContent): array
    {
        $needs = [];
        $language = $this->translator->detectLanguage($messageContent);
        
        // أنماط الاحتياجات العربية
        $arabicPatterns = [
            'محتاج' => 'general_need',
            'أريد' => 'specific_want',
            'أبحث عن' => 'searching_for',
            'عايز' => 'colloquial_want',
            'بدور على' => 'looking_for',
            'نفسي في' => 'desire',
            'ممكن' => 'inquiry',
            'هل يوجد' => 'availability_check'
        ];
        
        // أنماط الاحتياجات الإنجليزية
        $englishPatterns = [
            'i need' => 'specific_need',
            'i want' => 'specific_want',
            'looking for' => 'searching_for',
            'searching for' => 'searching_for',
            'interested in' => 'interest',
            'can you help' => 'assistance_request',
            'do you have' => 'availability_check'
        ];

        $patterns = $language === 'ar' ? $arabicPatterns : $englishPatterns;
        $messageContent = strtolower($messageContent);
        
        foreach ($patterns as $pattern => $needType) {
            if (strpos($messageContent, $pattern) !== false) {
                $needs[] = [
                    'type' => $needType,
                    'pattern' => $pattern,
                    'context' => $this->extractContext($messageContent, $pattern, 50),
                    'confidence' => 0.8
                ];
            }
        }

        return $needs;
    }

    /**
     * استخراج مؤشرات الميزانية
     */
    private function extractBudgetIndicators(string $messageContent): array
    {
        $indicators = [];
        
        // أنماط الميزانية
        $budgetPatterns = [
            '/ميزانيت[يه]?\s*([\d,]+)/u' => 'budget_stated',
            '/معايا\s*([\d,]+)/u' => 'available_amount',
            '/قدر\s*أدفع\s*([\d,]+)/u' => 'payment_capacity',
            '/budget.*?(\d+)/i' => 'budget_english',
            '/afford.*?(\d+)/i' => 'affordability',
            '/price.*?range.*?(\d+).*?(\d+)/i' => 'price_range'
        ];
        
        foreach ($budgetPatterns as $pattern => $type) {
            if (preg_match($pattern, $messageContent, $matches)) {
                $indicators[] = [
                    'type' => $type,
                    'amount' => $matches[1] ?? null,
                    'full_match' => $matches[0],
                    'confidence' => 0.75
                ];
            }
        }

        return $indicators;
    }

    /**
     * كشف مستوى الاستعجال
     */
    private function detectUrgencyLevel(string $messageContent): string
    {
        $urgentKeywords = [
            'عاجل', 'سريع', 'بسرعة', 'ضروري', 'مستعجل', 'فوري',
            'urgent', 'asap', 'quickly', 'immediately', 'rush'
        ];
        
        $moderateKeywords = [
            'قريب', 'هذا الأسبوع', 'قريباً', 'بأسرع وقت',
            'soon', 'this week', 'near future'
        ];
        
        $messageContent = strtolower($messageContent);
        
        foreach ($urgentKeywords as $keyword) {
            if (strpos($messageContent, strtolower($keyword)) !== false) {
                return 'high';
            }
        }
        
        foreach ($moderateKeywords as $keyword) {
            if (strpos($messageContent, strtolower($keyword)) !== false) {
                return 'medium';
            }
        }
        
        return 'low';
    }

    /**
     * تحليل تفضيلات التواصل
     */
    private function analyzeCommmunicationPreferences(array $conversation, array $messages): array
    {
        $preferences = [
            'preferred_channel' => $conversation['channel'] ?? 'web',
            'communication_style' => 'formal',
            'response_time_expectation' => 'normal',
            'language_preference' => $conversation['language'] ?? 'ar',
            'detail_level_preference' => 'medium'
        ];
        
        // تحليل أسلوب التواصل من الرسائل
        $informalCount = 0;
        $formalCount = 0;
        
        foreach ($messages as $message) {
            if ($message['message_type'] === 'user') {
                if ($this->isInformalMessage($message['message_content'])) {
                    $informalCount++;
                } else {
                    $formalCount++;
                }
            }
        }
        
        $preferences['communication_style'] = $informalCount > $formalCount ? 'informal' : 'formal';
        
        // تحليل توقعات وقت الاستجابة
        if (count($messages) > 5 && !empty($conversation['ended_at'])) {
            $conversationDuration = strtotime($conversation['ended_at']) - strtotime($conversation['started_at']);
            if ($conversationDuration < 300) { // أقل من 5 دقائق
                $preferences['response_time_expectation'] = 'fast';
            } elseif ($conversationDuration > 1800) { // أكثر من 30 دقيقة
                $preferences['response_time_expectation'] = 'patient';
            }
        }

        return $preferences;
    }

    /**
     * فحص إذا كانت الرسالة غير رسمية
     */
    private function isInformalMessage(string $message): bool
    {
        $informalIndicators = [
            'إيه', 'ازيك', 'ازيك', 'عامل إيه', 'يلا', 'طب', 'ماشي',
            'hey', 'hi', 'what\'s up', 'lol', 'omg', 'btw'
        ];
        
        $message = strtolower($message);
        foreach ($informalIndicators as $indicator) {
            if (strpos($message, strtolower($indicator)) !== false) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * تقييم جودة العميل المحتمل
     */
    private function assessLeadQuality(array $conversation, array $messages, array $analysis): string
    {
        $score = 0;
        $maxScore = 100;
        
        // العوامل المؤثرة على جودة العميل المحتمل
        
        // 1. وجود مؤشرات ميزانية (25 نقطة)
        if (!empty($analysis['budget_indicators'])) {
            $score += 25;
        }
        
        // 2. مستوى التفاعل (20 نقطة)
        $messageCount = count($messages);
        if ($messageCount > 5) {
            $score += 20;
        } elseif ($messageCount > 2) {
            $score += 10;
        }
        
        // 3. اهتمام محدد بعقارات (20 نقطة)
        if (!empty($analysis['property_interests'])) {
            $score += 20;
        }
        
        // 4. مستوى الاستعجال (15 نقطة)
        switch ($analysis['urgency_level']) {
            case 'high':
                $score += 15;
                break;
            case 'medium':
                $score += 10;
                break;
            case 'low':
                $score += 5;
                break;
        }
        
        // 5. مستوى الرضا (10 نقطة)
        if ($analysis['satisfaction_level'] >= 4) {
            $score += 10;
        } elseif ($analysis['satisfaction_level'] >= 3) {
            $score += 5;
        }
        
        // 6. مدة المحادثة (10 نقطة)
        if (!empty($conversation['ended_at'])) {
            $duration = strtotime($conversation['ended_at']) - strtotime($conversation['started_at']);
            if ($duration > 300) { // أكثر من 5 دقائق
                $score += 10;
            } elseif ($duration > 120) { // أكثر من دقيقتين
                $score += 5;
            }
        }
        
        // تحديد تصنيف الجودة
        $percentage = ($score / $maxScore) * 100;
        
        if ($percentage >= 80) {
            return 'high';
        } elseif ($percentage >= 60) {
            return 'medium';
        } elseif ($percentage >= 40) {
            return 'low';
        } else {
            return 'very_low';
        }
    }

    /**
     * توليد توصيات المتابعة
     */
    private function generateFollowUpRecommendations(array $analysis): array
    {
        $recommendations = [];
        
        // توصيات حسب جودة العميل المحتمل
        switch ($analysis['lead_quality']) {
            case 'high':
                $recommendations[] = [
                    'action' => 'immediate_call',
                    'priority' => 'high',
                    'timing' => 'within_2_hours',
                    'message' => 'اتصال فوري - عميل محتمل عالي الجودة'
                ];
                break;
                
            case 'medium':
                $recommendations[] = [
                    'action' => 'scheduled_call',
                    'priority' => 'medium',
                    'timing' => 'within_24_hours',
                    'message' => 'جدولة مكالمة خلال 24 ساعة'
                ];
                break;
                
            case 'low':
                $recommendations[] = [
                    'action' => 'email_follow_up',
                    'priority' => 'low',
                    'timing' => 'within_week',
                    'message' => 'متابعة عبر البريد الإلكتروني'
                ];
                break;
        }
        
        // توصيات حسب مستوى الاستعجال
        if ($analysis['urgency_level'] === 'high') {
            $recommendations[] = [
                'action' => 'priority_assignment',
                'priority' => 'urgent',
                'timing' => 'immediate',
                'message' => 'العميل مستعجل - تعيين فوري لمختص'
            ];
        }
        
        // توصيات حسب الاهتمامات
        if (!empty($analysis['property_interests'])) {
            $recommendations[] = [
                'action' => 'send_property_suggestions',
                'priority' => 'medium',
                'timing' => 'within_4_hours',
                'message' => 'إرسال اقتراحات عقارية مناسبة'
            ];
        }

        return $recommendations;
    }

    /**
     * اقتراح أفضل أوقات التواصل
     */
    private function suggestOptimalContactTimes(array $conversation, array $messages): array
    {
        $suggestions = [];
        
        // تحليل توقيت المحادثة
        $startTime = strtotime($conversation['started_at']);
        $hour = (int)date('H', $startTime);
        $dayOfWeek = date('w', $startTime); // 0 = Sunday
        
        // تحديد أفضل الأوقات حسب وقت المحادثة الأصلية
        if ($hour >= 9 && $hour <= 17) {
            $suggestions[] = [
                'period' => 'business_hours',
                'description' => 'ساعات العمل (9 صباحاً - 5 مساءً)',
                'confidence' => 0.8
            ];
        } elseif ($hour >= 18 && $hour <= 21) {
            $suggestions[] = [
                'period' => 'evening',
                'description' => 'المساء (6 - 9 مساءً)',
                'confidence' => 0.7
            ];
        }
        
        // تحديد أفضل الأيام
        if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
            $suggestions[] = [
                'period' => 'weekdays',
                'description' => 'أيام الأسبوع',
                'confidence' => 0.9
            ];
        } else {
            $suggestions[] = [
                'period' => 'weekends',
                'description' => 'نهاية الأسبوع',
                'confidence' => 0.6
            ];
        }

        return $suggestions;
    }

    /**
     * توليد ملف شخصي للعميل
     */
    private function generateCustomerProfile(int $conversationId, array $conversationAnalysis): array
    {
        $conversation = $conversationAnalysis['conversation'];
        $analysis = $conversationAnalysis['analysis'];
        
        $profile = [
            'customer_id' => $conversation['user_id'] ?? 'anonymous_' . $conversationId,
            'conversation_id' => $conversationId,
            'contact_info' => [
                'preferred_channel' => $conversation['channel'],
                'language' => $conversation['language'],
                'user_agent' => $conversation['user_agent'] ?? '',
                'referral_source' => $conversation['referral_source'] ?? 'direct'
            ],
            'demographics' => [
                'communication_style' => $analysis['communication_preferences']['communication_style'],
                'tech_savviness' => $this->assessTechSavviness($conversation),
                'interaction_time' => date('H:i', strtotime($conversation['started_at']))
            ],
            'needs_analysis' => [
                'primary_needs' => $analysis['customer_needs'],
                'property_interests' => $analysis['property_interests'],
                'budget_indicators' => $analysis['budget_indicators'],
                'urgency_level' => $analysis['urgency_level']
            ],
            'engagement_metrics' => [
                'conversation_duration' => $this->calculateConversationDuration($conversation),
                'message_count' => $conversation['message_count'],
                'satisfaction_level' => $analysis['satisfaction_level'],
                'engagement_quality' => $this->calculateEngagementQuality($analysis)
            ],
            'lead_scoring' => [
                'lead_quality' => $analysis['lead_quality'],
                'conversion_probability' => $this->calculateConversionProbability($analysis),
                'priority_score' => $this->calculatePriorityScore($analysis)
            ],
            'follow_up_plan' => [
                'recommendations' => $analysis['follow_up_recommendations'],
                'optimal_contact_times' => $analysis['preferred_contact_times'],
                'next_action' => $this->determineNextAction($analysis),
                'assigned_agent' => $this->suggestBestAgent($analysis)
            ],
            'created_at' => date('Y-m-d H:i:s'),
            'last_updated' => date('Y-m-d H:i:s')
        ];

        return $profile;
    }

    /**
     * تقييم التقنية
     */
    private function assessTechSavviness(array $conversation): string
    {
        $userAgent = $conversation['user_agent'] ?? '';
        $channel = $conversation['channel'] ?? 'web';
        
        if ($channel === 'mobile' || strpos($userAgent, 'Mobile') !== false) {
            return 'high';
        } elseif ($channel === 'whatsapp' || $channel === 'telegram') {
            return 'medium';
        } else {
            return 'basic';
        }
    }

    /**
     * حساب مدة المحادثة
     */
    private function calculateConversationDuration(array $conversation): int
    {
        if (empty($conversation['ended_at'])) {
            return 0;
        }
        
        return strtotime($conversation['ended_at']) - strtotime($conversation['started_at']);
    }

    /**
     * حساب جودة التفاعل
     */
    private function calculateEngagementQuality(array $analysis): string
    {
        $score = 0;
        
        // عوامل جودة التفاعل
        if (!empty($analysis['customer_needs'])) $score += 25;
        if (!empty($analysis['property_interests'])) $score += 25;
        if ($analysis['satisfaction_level'] >= 3) $score += 25;
        if ($analysis['urgency_level'] !== 'low') $score += 25;
        
        if ($score >= 75) return 'high';
        if ($score >= 50) return 'medium';
        return 'low';
    }

    /**
     * حساب احتمالية التحويل
     */
    private function calculateConversionProbability(array $analysis): float
    {
        $probability = 0.0;
        
        // عوامل احتمالية التحويل
        switch ($analysis['lead_quality']) {
            case 'high': $probability += 0.4; break;
            case 'medium': $probability += 0.25; break;
            case 'low': $probability += 0.1; break;
        }
        
        if (!empty($analysis['budget_indicators'])) $probability += 0.3;
        if ($analysis['urgency_level'] === 'high') $probability += 0.2;
        if ($analysis['satisfaction_level'] >= 4) $probability += 0.1;
        
        return min($probability, 1.0);
    }

    /**
     * حساب درجة الأولوية
     */
    private function calculatePriorityScore(array $analysis): int
    {
        $score = 0;
        
        // حساب الأولوية من 1-10
        switch ($analysis['lead_quality']) {
            case 'high': $score += 4; break;
            case 'medium': $score += 3; break;
            case 'low': $score += 2; break;
            case 'very_low': $score += 1; break;
        }
        
        switch ($analysis['urgency_level']) {
            case 'high': $score += 3; break;
            case 'medium': $score += 2; break;
            case 'low': $score += 1; break;
        }
        
        if (!empty($analysis['budget_indicators'])) $score += 2;
        if ($analysis['satisfaction_level'] >= 4) $score += 1;
        
        return min($score, 10);
    }

    /**
     * تحديد الإجراء التالي
     */
    private function determineNextAction(array $analysis): string
    {
        if ($analysis['lead_quality'] === 'high' && $analysis['urgency_level'] === 'high') {
            return 'immediate_call';
        }
        
        if ($analysis['lead_quality'] === 'high') {
            return 'schedule_call_today';
        }
        
        if (!empty($analysis['property_interests'])) {
            return 'send_property_matches';
        }
        
        if ($analysis['lead_quality'] === 'medium') {
            return 'email_follow_up';
        }
        
        return 'add_to_nurture_campaign';
    }

    /**
     * اقتراح أفضل وكيل
     */
    private function suggestBestAgent(array $analysis): ?string
    {
        // هنا يمكن إضافة منطق لاختيار أفضل وكيل حسب:
        // - نوع العقارات المهتم بها العميل
        // - المنطقة الجغرافية
        // - مستوى العميل المحتمل
        // - أسلوب التواصل المفضل
        
        // مؤقتاً نرجع null
        return null;
    }

    /**
     * إنشاء ملخص المحادثة
     */
    private function generateConversationSummary(array $conversation, array $messages, array $analysis): array
    {
        return [
            'conversation_id' => $conversation['id'],
            'duration_minutes' => round($this->calculateConversationDuration($conversation) / 60, 1),
            'message_count' => count($messages),
            'customer_satisfaction' => $analysis['satisfaction_level'],
            'lead_quality' => $analysis['lead_quality'],
            'urgency_level' => $analysis['urgency_level'],
            'main_interests' => array_slice($analysis['property_interests'], 0, 3),
            'key_needs' => array_slice($analysis['customer_needs'], 0, 3),
            'next_action_required' => $this->determineNextAction($analysis),
            'priority_score' => $this->calculatePriorityScore($analysis),
            'follow_up_deadline' => $this->calculateFollowUpDeadline($analysis),
            'summary_text' => $this->generateTextSummary($conversation, $messages, $analysis)
        ];
    }

    /**
     * حساب موعد المتابعة المطلوب
     */
    private function calculateFollowUpDeadline(array $analysis): string
    {
        $baseTime = time();
        
        switch ($analysis['urgency_level']) {
            case 'high':
                return date('Y-m-d H:i:s', $baseTime + (2 * 3600)); // 2 ساعات
            case 'medium':
                return date('Y-m-d H:i:s', $baseTime + (24 * 3600)); // 24 ساعة
            default:
                return date('Y-m-d H:i:s', $baseTime + (7 * 24 * 3600)); // أسبوع
        }
    }

    /**
     * إنشاء ملخص نصي
     */
    private function generateTextSummary(array $conversation, array $messages, array $analysis): string
    {
        $summary = "عميل تفاعل عبر " . $conversation['channel'] . " ";
        $summary .= "لمدة " . round($this->calculateConversationDuration($conversation) / 60, 1) . " دقيقة، ";
        $summary .= "تبادل " . count($messages) . " رسالة. ";
        
        if (!empty($analysis['customer_needs'])) {
            $summary .= "أظهر اهتماماً بـ " . count($analysis['customer_needs']) . " احتياجات مختلفة. ";
        }
        
        if (!empty($analysis['property_interests'])) {
            $summary .= "مهتم بـ " . count($analysis['property_interests']) . " نوع عقاري. ";
        }
        
        $summary .= "جودة العميل المحتمل: " . $analysis['lead_quality'] . ". ";
        $summary .= "مستوى الاستعجال: " . $analysis['urgency_level'] . ".";
        
        return $summary;
    }

    /**
     * تحضير البيانات للتصدير
     */
    private function prepareExportData(int $conversationId, array $conversationAnalysis, array $customerProfile): array
    {
        return [
            'export_metadata' => [
                'export_id' => uniqid('exp_'),
                'conversation_id' => $conversationId,
                'exported_at' => date('Y-m-d H:i:s'),
                'exported_by' => $_SESSION['user']['username'] ?? 'system',
                'export_version' => '2.0',
                'lamia_version' => '2.0'
            ],
            'conversation_data' => $conversationAnalysis['conversation'],
            'messages' => $conversationAnalysis['messages'],
            'analysis' => $conversationAnalysis['analysis'],
            'summary' => $conversationAnalysis['summary'],
            'customer_profile' => $customerProfile,
            'export_settings' => [
                'include_personal_data' => true,
                'include_analysis' => true,
                'include_recommendations' => true,
                'format_version' => '2.0'
            ]
        ];
    }

    /**
     * التصدير بتنسيق محدد
     */
    public function exportToFormat(array $data, string $format, array $options = []): array
    {
        try {
            $fileName = $this->generateFileName($data, $format, $options);
            $filePath = $this->config['export_directory'] . $fileName;
            
            switch ($format) {
                case 'excel':
                    return $this->exportToExcel($data, $filePath, $options);
                    
                case 'csv':
                    return $this->exportToCSV($data, $filePath, $options);
                    
                case 'json':
                    return $this->exportToJSON($data, $filePath, $options);
                    
                case 'xml':
                    return $this->exportToXML($data, $filePath, $options);
                    
                case 'pdf':
                    return $this->exportToPDF($data, $filePath, $options);
                    
                case 'crm_format':
                    return $this->exportToCRMFormat($data, $filePath, $options);
                    
                default:
                    throw new Exception("تنسيق التصدير غير مدعوم: $format");
            }
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => $format
            ];
        }
    }

    /**
     * توليد اسم الملف
     */
    private function generateFileName(array $data, string $format, array $options = []): string
    {
        $metadata = $data['export_metadata'];
        $conversationId = $metadata['conversation_id'];
        $timestamp = date('Y-m-d_H-i-s');
        
        $prefix = $options['auto_export'] ?? false ? 'auto_' : 'manual_';
        
        $extensions = [
            'excel' => 'xlsx',
            'csv' => 'csv',
            'json' => 'json',
            'xml' => 'xml',
            'pdf' => 'pdf',
            'crm_format' => 'crm'
        ];
        
        $extension = $extensions[$format] ?? 'txt';
        
        return "{$prefix}conversation_{$conversationId}_{$timestamp}.{$extension}";
    }

    /**
     * التصدير إلى Excel
     */
    private function exportToExcel(array $data, string $filePath, array $options = []): array
    {
        try {
            // هنا يجب استخدام مكتبة مثل PhpSpreadsheet
            // مؤقتاً نحفظ كـ JSON مع امتداد xlsx
            $excelData = $this->prepareExcelData($data);
            file_put_contents($filePath, json_encode($excelData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'excel',
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'excel'
            ];
        }
    }

    /**
     * تحضير بيانات Excel
     */
    private function prepareExcelData(array $data): array
    {
        return [
            'summary' => $data['summary'],
            'customer_profile' => $data['customer_profile'],
            'conversation_details' => [
                'id' => $data['conversation_data']['id'],
                'started_at' => $data['conversation_data']['started_at'],
                'ended_at' => $data['conversation_data']['ended_at'],
                'channel' => $data['conversation_data']['channel'],
                'language' => $data['conversation_data']['language']
            ],
            'messages' => array_map(function($msg) {
                return [
                    'type' => $msg['message_type'],
                    'content' => $msg['message_content'],
                    'time' => $msg['created_at'],
                    'confidence' => $msg['confidence_score']
                ];
            }, $data['messages']),
            'analysis_results' => $data['analysis']
        ];
    }

    /**
     * التصدير إلى CSV
     */
    private function exportToCSV(array $data, string $filePath, array $options = []): array
    {
        try {
            $csvData = $this->prepareCSVData($data);
            
            $file = fopen($filePath, 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            
            // كتابة الرأس
            if (!empty($csvData)) {
                fputcsv($file, array_keys($csvData[0]));
                
                // كتابة البيانات
                foreach ($csvData as $row) {
                    fputcsv($file, $row);
                }
            }
            
            fclose($file);
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'csv',
                'rows_exported' => count($csvData),
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'csv'
            ];
        }
    }

    /**
     * تحضير بيانات CSV
     */
    private function prepareCSVData(array $data): array
    {
        $csvData = [];
        
        // سطر ملخص المحادثة
        $csvData[] = [
            'نوع السجل' => 'ملخص المحادثة',
            'معرف المحادثة' => $data['conversation_data']['id'],
            'تاريخ البداية' => $data['conversation_data']['started_at'],
            'تاريخ النهاية' => $data['conversation_data']['ended_at'] ?? '',
            'القناة' => $data['conversation_data']['channel'],
            'اللغة' => $data['conversation_data']['language'],
            'جودة العميل المحتمل' => $data['analysis']['lead_quality'],
            'مستوى الاستعجال' => $data['analysis']['urgency_level'],
            'درجة الرضا' => $data['analysis']['satisfaction_level'],
            'الإجراء التالي' => $data['customer_profile']['follow_up_plan']['next_action']
        ];
        
        // أسطر الرسائل
        foreach ($data['messages'] as $message) {
            $csvData[] = [
                'نوع السجل' => 'رسالة',
                'نوع الرسالة' => $message['message_type'],
                'المحتوى' => $message['message_content'],
                'الوقت' => $message['created_at'],
                'درجة الثقة' => $message['confidence_score'] ?? '',
                'النية' => $message['message_intent'] ?? '',
                'درجة الرضا' => $message['user_satisfaction'] ?? ''
            ];
        }
        
        return $csvData;
    }

    /**
     * التصدير إلى JSON
     */
    private function exportToJSON(array $data, string $filePath, array $options = []): array
    {
        try {
            $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            file_put_contents($filePath, $jsonData);
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'json',
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'json'
            ];
        }
    }

    /**
     * التصدير إلى XML
     */
    private function exportToXML(array $data, string $filePath, array $options = []): array
    {
        try {
            $xml = $this->arrayToXML($data);
            file_put_contents($filePath, $xml);
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'xml',
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'xml'
            ];
        }
    }

    /**
     * تحويل مصفوفة إلى XML
     */
    private function arrayToXML(array $data, string $rootElement = 'conversation_export'): string
    {
        $xml = "<?xml version='1.0' encoding='UTF-8'?>\n";
        $xml .= "<{$rootElement}>\n";
        $xml .= $this->arrayToXMLRecursive($data, 1);
        $xml .= "</{$rootElement}>\n";
        
        return $xml;
    }

    /**
     * تحويل مصفوفة إلى XML (تكراري)
     */
    private function arrayToXMLRecursive(array $data, int $level = 0): string
    {
        $xml = '';
        $indent = str_repeat('  ', $level);
        
        foreach ($data as $key => $value) {
            $key = is_numeric($key) ? 'item' : $key;
            $key = preg_replace('/[^a-zA-Z0-9_]/', '_', $key);
            
            if (is_array($value)) {
                $xml .= "{$indent}<{$key}>\n";
                $xml .= $this->arrayToXMLRecursive($value, $level + 1);
                $xml .= "{$indent}</{$key}>\n";
            } else {
                $value = htmlspecialchars((string)$value, ENT_XML1);
                $xml .= "{$indent}<{$key}>{$value}</{$key}>\n";
            }
        }
        
        return $xml;
    }

    /**
     * التصدير إلى PDF
     */
    private function exportToPDF(array $data, string $filePath, array $options = []): array
    {
        try {
            // هنا يجب استخدام مكتبة مثل TCPDF أو DomPDF
            // مؤقتاً نحفظ كـ HTML
            $htmlContent = $this->generatePDFHTML($data);
            file_put_contents($filePath, $htmlContent);
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'pdf',
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'pdf'
            ];
        }
    }

    /**
     * إنشاء HTML للـ PDF
     */
    private function generatePDFHTML(array $data): string
    {
        $html = '<!DOCTYPE html>
        <html lang="ar" dir="rtl">
        <head>
            <meta charset="UTF-8">
            <title>تقرير المحادثة - ' . $data['conversation_data']['id'] . '</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { background: #f8f9fa; padding: 20px; margin-bottom: 20px; }
                .section { margin-bottom: 30px; }
                .title { color: #343a40; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
                .data-table { width: 100%; border-collapse: collapse; }
                .data-table th, .data-table td { border: 1px solid #ddd; padding: 8px; text-align: right; }
                .data-table th { background-color: #f8f9fa; }
                .message { margin: 10px 0; padding: 10px; border-left: 4px solid #007bff; }
                .user-message { border-left-color: #28a745; }
                .bot-message { border-left-color: #dc3545; }
            </style>
        </head>
        <body>';
        
        // رأس التقرير
        $html .= '<div class="header">';
        $html .= '<h1>تقرير محادثة لامايا نصيف</h1>';
        $html .= '<p>معرف المحادثة: ' . $data['conversation_data']['id'] . '</p>';
        $html .= '<p>تاريخ التصدير: ' . date('Y-m-d H:i:s') . '</p>';
        $html .= '</div>';
        
        // ملخص المحادثة
        $html .= '<div class="section">';
        $html .= '<h2 class="title">ملخص المحادثة</h2>';
        $html .= '<table class="data-table">';
        $html .= '<tr><td>مدة المحادثة</td><td>' . $data['summary']['duration_minutes'] . ' دقيقة</td></tr>';
        $html .= '<tr><td>عدد الرسائل</td><td>' . $data['summary']['message_count'] . '</td></tr>';
        $html .= '<tr><td>جودة العميل المحتمل</td><td>' . $data['summary']['lead_quality'] . '</td></tr>';
        $html .= '<tr><td>مستوى الاستعجال</td><td>' . $data['summary']['urgency_level'] . '</td></tr>';
        $html .= '<tr><td>الإجراء التالي</td><td>' . $data['summary']['next_action_required'] . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        // الرسائل
        $html .= '<div class="section">';
        $html .= '<h2 class="title">سجل المحادثة</h2>';
        foreach ($data['messages'] as $message) {
            $class = $message['message_type'] === 'user' ? 'user-message' : 'bot-message';
            $html .= '<div class="message ' . $class . '">';
            $html .= '<strong>' . ($message['message_type'] === 'user' ? 'العميل' : 'لامايا') . ':</strong> ';
            $html .= htmlspecialchars($message['message_content']);
            $html .= '<br><small>' . $message['created_at'] . '</small>';
            $html .= '</div>';
        }
        $html .= '</div>';
        
        $html .= '</body></html>';
        
        return $html;
    }

    /**
     * التصدير لتنسيق CRM
     */
    private function exportToCRMFormat(array $data, string $filePath, array $options = []): array
    {
        try {
            $crmData = $this->prepareCRMData($data);
            
            // حفظ بتنسيق JSON مع هيكل CRM
            file_put_contents($filePath, json_encode($crmData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            return [
                'success' => true,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'format' => 'crm_format',
                'crm_structure' => 'standard',
                'download_url' => $this->generateDownloadUrl($filePath)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'format' => 'crm_format'
            ];
        }
    }

    /**
     * تحضير بيانات CRM
     */
    private function prepareCRMData(array $data): array
    {
        $profile = $data['customer_profile'];
        $conversation = $data['conversation_data'];
        $analysis = $data['analysis'];
        
        return [
            'lead' => [
                'id' => $profile['customer_id'],
                'source' => $conversation['referral_source'] ?? 'website_chat',
                'created_date' => $conversation['started_at'],
                'last_contact_date' => $conversation['ended_at'] ?? $conversation['started_at'],
                'status' => $this->mapLeadStatus($analysis['lead_quality']),
                'score' => $profile['lead_scoring']['priority_score'],
                'conversion_probability' => $profile['lead_scoring']['conversion_probability']
            ],
            'contact' => [
                'preferred_language' => $conversation['language'],
                'preferred_channel' => $conversation['channel'],
                'communication_style' => $profile['demographics']['communication_style'],
                'best_contact_times' => $profile['follow_up_plan']['optimal_contact_times'],
                'timezone' => date_default_timezone_get()
            ],
            'interests' => [
                'property_types' => $analysis['property_interests'],
                'budget_indicators' => $analysis['budget_indicators'],
                'location_preferences' => $this->extractLocationPreferences($analysis),
                'urgency_level' => $analysis['urgency_level']
            ],
            'interaction' => [
                'conversation_id' => $conversation['id'],
                'duration_seconds' => $profile['engagement_metrics']['conversation_duration'],
                'message_count' => $profile['engagement_metrics']['message_count'],
                'satisfaction_score' => $profile['engagement_metrics']['satisfaction_level'],
                'engagement_quality' => $profile['engagement_metrics']['engagement_quality']
            ],
            'follow_up' => [
                'next_action' => $profile['follow_up_plan']['next_action'],
                'recommendations' => $profile['follow_up_plan']['recommendations'],
                'deadline' => $data['summary']['follow_up_deadline'],
                'priority' => $this->mapPriorityLevel($profile['lead_scoring']['priority_score'])
            ],
            'notes' => [
                'summary' => $data['summary']['summary_text'],
                'key_points' => $this->extractKeyPoints($analysis),
                'agent_notes' => $this->generateAgentNotes($data)
            ],
            'metadata' => [
                'exported_by' => 'lamia_nassif_system',
                'export_version' => '2.0',
                'data_quality' => $this->assessDataQuality($data),
                'last_updated' => date('Y-m-d H:i:s')
            ]
        ];
    }

    /**
     * ربط حالة العميل المحتمل
     */
    private function mapLeadStatus(string $leadQuality): string
    {
        $mapping = [
            'high' => 'hot',
            'medium' => 'warm',
            'low' => 'cold',
            'very_low' => 'unqualified'
        ];
        
        return $mapping[$leadQuality] ?? 'new';
    }

    /**
     * ربط مستوى الأولوية
     */
    private function mapPriorityLevel(int $priorityScore): string
    {
        if ($priorityScore >= 8) return 'high';
        if ($priorityScore >= 5) return 'medium';
        return 'low';
    }

    /**
     * استخراج تفضيلات الموقع
     */
    private function extractLocationPreferences(array $analysis): array
    {
        $locations = [];
        
        foreach ($analysis['customer_needs'] as $need) {
            if (isset($need['context'])) {
                // البحث عن أسماء مناطق في السياق
                $locationPatterns = [
                    'القاهرة', 'الجيزة', 'الإسكندرية', 'العاصمة الإدارية',
                    'الساحل الشمالي', 'العين السخنة', 'الغردقة'
                ];
                
                foreach ($locationPatterns as $location) {
                    if (stripos($need['context'], $location) !== false) {
                        $locations[] = $location;
                    }
                }
            }
        }
        
        return array_unique($locations);
    }

    /**
     * استخراج النقاط الرئيسية
     */
    private function extractKeyPoints(array $analysis): array
    {
        $keyPoints = [];
        
        if (!empty($analysis['customer_needs'])) {
            $keyPoints[] = 'العميل لديه ' . count($analysis['customer_needs']) . ' احتياجات محددة';
        }
        
        if (!empty($analysis['property_interests'])) {
            $keyPoints[] = 'مهتم بـ ' . count($analysis['property_interests']) . ' نوع عقاري';
        }
        
        if (!empty($analysis['budget_indicators'])) {
            $keyPoints[] = 'أظهر مؤشرات ميزانية';
        }
        
        if ($analysis['urgency_level'] === 'high') {
            $keyPoints[] = 'العميل مستعجل - يحتاج متابعة فورية';
        }
        
        return $keyPoints;
    }

    /**
     * إنشاء ملاحظات للوكيل
     */
    private function generateAgentNotes(array $data): string
    {
        $notes = "ملاحظات للوكيل:\n\n";
        
        $profile = $data['customer_profile'];
        $analysis = $data['analysis'];
        
        // نصائح للتواصل
        $notes .= "أسلوب التواصل المفضل: " . $profile['demographics']['communication_style'] . "\n";
        $notes .= "القناة المفضلة: " . $profile['contact_info']['preferred_channel'] . "\n";
        
        // نصائح حول المحتوى
        if (!empty($analysis['property_interests'])) {
            $notes .= "العميل مهتم بـ: " . implode(', ', array_column($analysis['property_interests'], 'term')) . "\n";
        }
        
        if (!empty($analysis['budget_indicators'])) {
            $notes .= "لديه مؤشرات ميزانية - راجع التفاصيل\n";
        }
        
        // تحذيرات
        if ($analysis['urgency_level'] === 'high') {
            $notes .= "⚠️ العميل مستعجل - تواصل معه في أسرع وقت\n";
        }
        
        // توصيات
        $notes .= "\nالإجراء المقترح: " . $profile['follow_up_plan']['next_action'] . "\n";
        
        return $notes;
    }

    /**
     * تقييم جودة البيانات
     */
    private function assessDataQuality(array $data): float
    {
        $score = 0.0;
        $maxScore = 100.0;
        
        // اكتمال البيانات الأساسية (30 نقطة)
        if (!empty($data['conversation_data']['id'])) $score += 10;
        if (!empty($data['conversation_data']['started_at'])) $score += 10;
        if (!empty($data['messages'])) $score += 10;
        
        // جودة التحليل (40 نقطة)
        if (!empty($data['analysis']['customer_needs'])) $score += 10;
        if (!empty($data['analysis']['property_interests'])) $score += 10;
        if ($data['analysis']['satisfaction_level'] > 0) $score += 10;
        if (!empty($data['customer_profile']['follow_up_plan']['recommendations'])) $score += 10;
        
        // اكتمال الملف الشخصي (30 نقطة)
        if (!empty($data['customer_profile']['lead_scoring'])) $score += 10;
        if (!empty($data['customer_profile']['contact_info'])) $score += 10;
        if (!empty($data['summary'])) $score += 10;
        
        return min($score / $maxScore, 1.0);
    }

    /**
     * إرسال البيانات إلى CRM
     */
    private function sendToCRM(array $exportData, array $customerProfile): array
    {
        try {
            // تحضير البيانات لـ CRM
            $crmData = $this->prepareCRMData($exportData);
            
            // حفظ نسخة محلية
            $crmFilePath = $this->config['crm_export_directory'] . 'crm_' . $exportData['export_metadata']['export_id'] . '.json';
            file_put_contents($crmFilePath, json_encode($crmData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            // هنا يمكن إضافة إرسال فعلي لـ CRM APIs
            // مثل Salesforce, HubSpot, Zoho, إلخ
            
            return [
                'success' => true,
                'crm_file' => $crmFilePath,
                'data_quality' => $this->assessDataQuality($exportData),
                'lead_score' => $customerProfile['lead_scoring']['priority_score'],
                'sent_at' => date('Y-m-d H:i:s'),
                'status' => 'queued_for_crm'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'status' => 'crm_export_failed'
            ];
        }
    }

    /**
     * تسجيل نشاط التصدير
     */
    private function logExportActivity(int $conversationId, array $exportResults, array $crmResult): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamia_conversation_exports 
                (conversation_id, export_formats, export_results, crm_result, 
                 exported_by, export_type, export_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            return $stmt->execute([
                $conversationId,
                json_encode(array_keys($exportResults)),
                json_encode($exportResults),
                json_encode($crmResult),
                $_SESSION['user']['username'] ?? 'system',
                'auto_export',
                'completed'
            ]);
            
        } catch (Exception $e) {
            error_log("فشل في تسجيل نشاط التصدير: " . $e->getMessage());
            return false;
        }
    }

    /**
     * إنشاء رابط التحميل
     */
    private function generateDownloadUrl(string $filePath): string
    {
        $filename = basename($filePath);
        return '/admin/download_export.php?file=' . urlencode($filename);
    }

    /**
     * استخراج السياق
     */
    private function extractContext(string $text, string $term, int $contextLength = 50): string
    {
        $position = stripos($text, $term);
        if ($position === false) {
            return '';
        }
        
        $start = max(0, $position - $contextLength);
        $length = min(strlen($text) - $start, $contextLength * 2 + strlen($term));
        
        return substr($text, $start, $length);
    }

    /**
     * تصدير تقرير مخصص
     */
    public function exportCustomReport(array $criteria, string $format, array $options = []): array
    {
        try {
            // بناء استعلام البحث
            $query = $this->buildSearchQuery($criteria);
            
            // جلب المحادثات
            $stmt = $this->pdo->prepare($query['sql']);
            $stmt->execute($query['params']);
            $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($conversations)) {
                return [
                    'success' => false,
                    'error' => 'لا توجد محادثات تطابق المعايير المحددة',
                    'criteria' => $criteria
                ];
            }
            
            // تحضير البيانات للتصدير
            $reportData = $this->prepareCustomReportData($conversations, $criteria);
            
            // التصدير
            $exportResult = $this->exportToFormat($reportData, $format, array_merge($options, [
                'report_type' => 'custom',
                'criteria' => $criteria
            ]));
            
            return $exportResult;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'criteria' => $criteria
            ];
        }
    }

    /**
     * بناء استعلام البحث
     */
    private function buildSearchQuery(array $criteria): array
    {
        $sql = "
            SELECT 
                c.*,
                COUNT(m.id) as message_count,
                MIN(m.created_at) as first_message,
                MAX(m.created_at) as last_message,
                AVG(m.confidence_score) as avg_confidence
            FROM chatbot_conversations c
            LEFT JOIN chatbot_messages m ON c.id = m.conversation_id
            WHERE 1=1
        ";
        
        $params = [];
        
        // فلترة حسب التاريخ
        if (!empty($criteria['date_from'])) {
            $sql .= " AND c.started_at >= ?";
            $params[] = $criteria['date_from'];
        }
        
        if (!empty($criteria['date_to'])) {
            $sql .= " AND c.started_at <= ?";
            $params[] = $criteria['date_to'] . ' 23:59:59';
        }
        
        // فلترة حسب القناة
        if (!empty($criteria['channel'])) {
            $sql .= " AND c.channel = ?";
            $params[] = $criteria['channel'];
        }
        
        // فلترة حسب اللغة
        if (!empty($criteria['language'])) {
            $sql .= " AND c.language = ?";
            $params[] = $criteria['language'];
        }
        
        // فلترة حسب حالة التحويل
        if (isset($criteria['converted'])) {
            $sql .= " AND c.converted = ?";
            $params[] = $criteria['converted'] ? 1 : 0;
        }
        
        // فلترة حسب تقييم الرضا
        if (!empty($criteria['min_satisfaction'])) {
            $sql .= " AND c.satisfaction_rating >= ?";
            $params[] = $criteria['min_satisfaction'];
        }
        
        $sql .= " GROUP BY c.id ORDER BY c.started_at DESC";
        
        // حد أقصى للنتائج
        $limit = $criteria['limit'] ?? 1000;
        $sql .= " LIMIT ?";
        $params[] = $limit;
        
        return [
            'sql' => $sql,
            'params' => $params
        ];
    }

    /**
     * تحضير بيانات التقرير المخصص
     */
    private function prepareCustomReportData(array $conversations, array $criteria): array
    {
        $reportData = [
            'report_metadata' => [
                'report_id' => uniqid('rpt_'),
                'generated_at' => date('Y-m-d H:i:s'),
                'generated_by' => $_SESSION['user']['username'] ?? 'system',
                'criteria' => $criteria,
                'total_conversations' => count($conversations),
                'report_version' => '2.0'
            ],
            'summary_statistics' => $this->calculateReportStatistics($conversations),
            'conversations' => []
        ];
        
        // معالجة كل محادثة
        foreach ($conversations as $conversation) {
            $reportData['conversations'][] = [
                'conversation_id' => $conversation['id'],
                'started_at' => $conversation['started_at'],
                'ended_at' => $conversation['ended_at'],
                'duration_minutes' => $this->calculateConversationDuration($conversation) / 60,
                'channel' => $conversation['channel'],
                'language' => $conversation['language'],
                'message_count' => $conversation['message_count'],
                'satisfaction_rating' => $conversation['satisfaction_rating'],
                'lead_qualified' => $conversation['lead_qualified'],
                'converted' => $conversation['converted'],
                'conversion_value' => $conversation['conversion_value'],
                'avg_confidence' => round($conversation['avg_confidence'], 2)
            ];
        }
        
        return $reportData;
    }

    /**
     * حساب إحصائيات التقرير
     */
    private function calculateReportStatistics(array $conversations): array
    {
        $stats = [
            'total_conversations' => count($conversations),
            'total_messages' => 0,
            'avg_conversation_duration' => 0,
            'satisfaction_distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
            'channel_distribution' => [],
            'language_distribution' => [],
            'conversion_rate' => 0,
            'lead_qualification_rate' => 0,
            'total_conversion_value' => 0,
            'avg_messages_per_conversation' => 0,
            'peak_hours' => []
        ];
        
        $totalDuration = 0;
        $conversionsCount = 0;
        $qualifiedLeadsCount = 0;
        $totalConversionValue = 0;
        $hourDistribution = [];
        
        foreach ($conversations as $conversation) {
            // عدد الرسائل
            $stats['total_messages'] += $conversation['message_count'];
            
            // مدة المحادثة
            $duration = $this->calculateConversationDuration($conversation);
            $totalDuration += $duration;
            
            // توزيع الرضا
            $rating = $conversation['satisfaction_rating'];
            if ($rating >= 1 && $rating <= 5) {
                $stats['satisfaction_distribution'][$rating]++;
            }
            
            // توزيع القنوات
            $channel = $conversation['channel'];
            $stats['channel_distribution'][$channel] = ($stats['channel_distribution'][$channel] ?? 0) + 1;
            
            // توزيع اللغات
            $language = $conversation['language'];
            $stats['language_distribution'][$language] = ($stats['language_distribution'][$language] ?? 0) + 1;
            
            // التحويلات
            if ($conversation['converted']) {
                $conversionsCount++;
                $totalConversionValue += $conversation['conversion_value'];
            }
            
            // العملاء المؤهلين
            if ($conversation['lead_qualified']) {
                $qualifiedLeadsCount++;
            }
            
            // توزيع الساعات
            $hour = (int)date('H', strtotime($conversation['started_at']));
            $hourDistribution[$hour] = ($hourDistribution[$hour] ?? 0) + 1;
        }
        
        // حساب المتوسطات والنسب
        if (count($conversations) > 0) {
            $stats['avg_conversation_duration'] = round($totalDuration / count($conversations) / 60, 2); // بالدقائق
            $stats['conversion_rate'] = round(($conversionsCount / count($conversations)) * 100, 2);
            $stats['lead_qualification_rate'] = round(($qualifiedLeadsCount / count($conversations)) * 100, 2);
            $stats['avg_messages_per_conversation'] = round($stats['total_messages'] / count($conversations), 2);
        }
        
        $stats['total_conversion_value'] = $totalConversionValue;
        
        // أفضل ساعات التفاعل
        arsort($hourDistribution);
        $stats['peak_hours'] = array_slice(array_keys($hourDistribution), 0, 3, true);
        
        return $stats;
    }

    /**
     * الحصول على إحصائيات التصدير
     */
    public function getExportStatistics(array $filters = []): array
    {
        try {
            $sql = "
                SELECT 
                    COUNT(*) as total_exports,
                    COUNT(DISTINCT conversation_id) as unique_conversations,
                    export_type,
                    export_status,
                    COUNT(*) as count
                FROM lamia_conversation_exports 
                WHERE 1=1
            ";
            
            $params = [];
            
            if (!empty($filters['date_from'])) {
                $sql .= " AND created_at >= ?";
                $params[] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $sql .= " AND created_at <= ?";
                $params[] = $filters['date_to'] . ' 23:59:59';
            }
            
            $sql .= " GROUP BY export_type, export_status";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * تنظيف ملفات التصدير القديمة
     */
    public function cleanupOldExports(): array
    {
        try {
            $cleanupDays = $this->config['auto_cleanup_days'];
            $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$cleanupDays} days"));
            
            $directories = [
                $this->config['export_directory'],
                $this->config['crm_export_directory'],
                $this->config['temp_directory']
            ];
            
            $deletedFiles = 0;
            $freedSpace = 0;
            
            foreach ($directories as $dir) {
                if (is_dir($dir)) {
                    $files = glob($dir . '*');
                    foreach ($files as $file) {
                        if (is_file($file) && filemtime($file) < strtotime($cutoffDate)) {
                            $freedSpace += filesize($file);
                            if (unlink($file)) {
                                $deletedFiles++;
                            }
                        }
                    }
                }
            }
            
            return [
                'success' => true,
                'deleted_files' => $deletedFiles,
                'freed_space_mb' => round($freedSpace / 1024 / 1024, 2),
                'cleanup_date' => $cutoffDate
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}

// ==================================================
// معالج الطلبات
// ==================================================

$msg = $err = '';
$exportResults = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // التحقق من CSRF
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $err = ($lang==='ar'?'خطأ في التحقق من الأمان':'Invalid CSRF token');
    } else {
        $exporter = new ConversationExporter(DB::pdo());
        
        try {
            switch ($action) {
                case 'export_conversation':
                    $conversationId = (int)($_POST['conversation_id'] ?? 0);
                    $format = $_POST['format'] ?? 'excel';
                    
                    if ($conversationId > 0) {
                        $result = $exporter->autoExportAfterConversation($conversationId, [
                            'manual_export' => true,
                            'format' => $format
                        ]);
                        
                        if ($result['success']) {
                            $msg = "تم تصدير المحادثة #{$conversationId} بنجاح";
                            $exportResults = $result;
                        } else {
                            $err = $result['error'] ?? 'فشل في التصدير';
                        }
                    } else {
                        $err = 'معرف المحادثة غير صالح';
                    }
                    break;
                    
                case 'export_custom_report':
                    $criteria = [
                        'date_from' => $_POST['date_from'] ?? '',
                        'date_to' => $_POST['date_to'] ?? '',
                        'channel' => $_POST['channel'] ?? '',
                        'language' => $_POST['language'] ?? '',
                        'min_satisfaction' => $_POST['min_satisfaction'] ?? '',
                        'converted' => isset($_POST['converted']) ? ($_POST['converted'] === '1') : null,
                        'limit' => (int)($_POST['limit'] ?? 1000)
                    ];
                    
                    $format = $_POST['format'] ?? 'excel';
                    
                    $result = $exporter->exportCustomReport($criteria, $format);
                    
                    if ($result['success']) {
                        $msg = "تم إنشاء التقرير المخصص بنجاح";
                        $exportResults = $result;
                    } else {
                        $err = $result['error'] ?? 'فشل في إنشاء التقرير';
                    }
                    break;
                    
                case 'cleanup_exports':
                    $result = $exporter->cleanupOldExports();
                    
                    if ($result['success']) {
                        $msg = "تم تنظيف {$result['deleted_files']} ملف وتحرير {$result['freed_space_mb']} ميجابايت";
                    } else {
                        $err = $result['error'] ?? 'فشل في التنظيف';
                    }
                    break;
            }
            
        } catch (Exception $e) {
            $err = $e->getMessage();
        }
    }
}

// إنشاء CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$PAGE_TITLE = ($lang==='ar'?'تصدير المحادثات':'Conversation Exporter');
require __DIR__.'/_layout.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <?= $lang==='ar'?'نظام تصدير المحادثات المتقدم':'Advanced Conversation Export System' ?>
                    </h3>
                    <p class="text-muted">
                        <?= $lang==='ar'?'تصدير تلقائي للمحادثات مع تكامل CRM وتلخيص ذكي':'Auto export with CRM integration and smart analysis' ?>
                    </p>
                </div>
                
                <div class="card-body">
                    <?php if ($msg): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <?= htmlspecialchars($msg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($err): ?>
                        <div class="alert alert-danger alert-dismissible fade show">
                            <?= htmlspecialchars($err) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- نتائج التصدير -->
                    <?php if (!empty($exportResults)): ?>
                        <div class="alert alert-info">
                            <h5><?= $lang==='ar'?'نتائج التصدير':'Export Results' ?></h5>
                            <pre><?= htmlspecialchars(json_encode($exportResults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                        </div>
                    <?php endif; ?>
                    
                    <!-- نماذج التصدير -->
                    <div class="row">
                        <!-- تصدير محادثة واحدة -->
                        <div class="col-md-6">
                            <div class="card border-primary">
                                <div class="card-header bg-primary text-white">
                                    <h5><?= $lang==='ar'?'تصدير محادثة محددة':'Export Specific Conversation' ?></h5>
                                </div>
                                <div class="card-body">
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="action" value="export_conversation">
                                        
                                        <div class="mb-3">
                                            <label class="form-label"><?= $lang==='ar'?'معرف المحادثة':'Conversation ID' ?></label>
                                            <input type="number" name="conversation_id" class="form-control" required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label"><?= $lang==='ar'?'تنسيق التصدير':'Export Format' ?></label>
                                            <select name="format" class="form-select">
                                                <?php foreach (ConversationExporter::EXPORT_FORMATS as $key => $name): ?>
                                                    <option value="<?= $key ?>"><?= $name ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-primary">
                                            <?= $lang==='ar'?'تصدير المحادثة':'Export Conversation' ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <!-- تقرير مخصص -->
                        <div class="col-md-6">
                            <div class="card border-success">
                                <div class="card-header bg-success text-white">
                                    <h5><?= $lang==='ar'?'تقرير مخصص':'Custom Report' ?></h5>
                                </div>
                                <div class="card-body">
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="action" value="export_custom_report">
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'من تاريخ':'From Date' ?></label>
                                                    <input type="date" name="date_from" class="form-control">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'إلى تاريخ':'To Date' ?></label>
                                                    <input type="date" name="date_to" class="form-control">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'القناة':'Channel' ?></label>
                                                    <select name="channel" class="form-select">
                                                        <option value=""><?= $lang==='ar'?'جميع القنوات':'All Channels' ?></option>
                                                        <option value="web">Web</option>
                                                        <option value="mobile">Mobile</option>
                                                        <option value="whatsapp">WhatsApp</option>
                                                        <option value="telegram">Telegram</option>
                                                        <option value="facebook">Facebook</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'اللغة':'Language' ?></label>
                                                    <select name="language" class="form-select">
                                                        <option value=""><?= $lang==='ar'?'جميع اللغات':'All Languages' ?></option>
                                                        <option value="ar"><?= $lang==='ar'?'العربية':'Arabic' ?></option>
                                                        <option value="en"><?= $lang==='ar'?'الإنجليزية':'English' ?></option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'الحد الأقصى للنتائج':'Result Limit' ?></label>
                                                    <input type="number" name="limit" class="form-control" value="1000" min="1" max="10000">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label"><?= $lang==='ar'?'تنسيق التصدير':'Export Format' ?></label>
                                                    <select name="format" class="form-select">
                                                        <?php foreach (ConversationExporter::EXPORT_FORMATS as $key => $name): ?>
                                                            <option value="<?= $key ?>"><?= $name ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-success">
                                            <?= $lang==='ar'?'إنشاء التقرير':'Generate Report' ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- أدوات الصيانة -->
                    <div class="row mt-4">
                        <div class="col-md-12">
                            <div class="card border-warning">
                                <div class="card-header bg-warning text-dark">
                                    <h5><?= $lang==='ar'?'أدوات الصيانة':'Maintenance Tools' ?></h5>
                                </div>
                                <div class="card-body">
                                    <form method="post" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="action" value="cleanup_exports">
                                        <button type="submit" class="btn btn-warning" onclick="return confirm('هل أنت متأكد من حذف الملفات القديمة؟')">
                                            <?= $lang==='ar'?'تنظيف الملفات القديمة':'Cleanup Old Files' ?>
                                        </button>
                                    </form>
                                    
                                    <p class="text-muted mt-2">
                                        <?= $lang==='ar'?'سيتم حذف ملفات التصدير الأقدم من ':'Will delete export files older than ' ?>
                                        <?= ConversationExporter::class ?> <?= $lang==='ar'?'يوم':'days' ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>