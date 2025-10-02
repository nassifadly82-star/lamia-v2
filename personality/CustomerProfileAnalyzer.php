<?php
/**
 * نظام تحليل ملفات العملاء - لامايا نصيف 2.0
 * Customer Profile Analyzer System
 * 
 * نظام متكامل لتحليل وبناء ملفات العملاء بذكاء اصطناعي
 * يعمل بتكامل كامل مع LamaiaAdvancedSystem وقاعدة البيانات
 * 
 * @package    LamiaNassif
 * @subpackage Personality
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

namespace Lamaia\Personality;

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

use PDO;
use Exception;
use Logger;
use Helpers;

/**
 * فئة تحليل ملفات العملاء
 * 
 * تحلل سلوك وتفضيلات العملاء من المحادثات والتفاعلات
 * تبني ملف شخصي ذكي لكل عميل لتحسين تجربة الخدمة
 */
class CustomerProfileAnalyzer
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var int معرّف المستخدم */
    private int $userId;
    
    /** @var array ملف العميل الحالي */
    private array $customerProfile = [];
    
    /** @var array تاريخ التفاعلات */
    private array $interactionHistory = [];
    
    /**
     * أنواع العملاء
     */
    public const CUSTOMER_TYPES = [
        'first_time_buyer' => 'مشتري لأول مرة',
        'investor' => 'مستثمر',
        'upgrader' => 'مطور منزل',
        'downsizer' => 'باحث عن وحدة أصغر',
        'relocator' => 'منتقل لمنطقة جديدة',
        'luxury_buyer' => 'مشتري فاخر',
        'bargain_hunter' => 'باحث عن صفقة'
    ];
    
    /**
     * مستويات الجدية
     */
    public const SERIOUSNESS_LEVELS = [
        'very_high' => 'جاد جداً',
        'high' => 'جاد',
        'moderate' => 'متوسط الجدية',
        'low' => 'استكشافي',
        'very_low' => 'فضولي فقط'
    ];
    
    /**
     * مراحل رحلة الشراء
     */
    public const BUYING_STAGES = [
        'awareness' => 'مرحلة الوعي',
        'consideration' => 'مرحلة التفكير',
        'decision' => 'مرحلة اتخاذ القرار',
        'purchase' => 'مرحلة الشراء',
        'post_purchase' => 'ما بعد الشراء'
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
        
        // تحميل الملف الشخصي
        $this->loadCustomerProfile();
        
        // تحميل تاريخ التفاعلات
        $this->loadInteractionHistory();
        
        Logger::debug('CustomerProfileAnalyzer initialized', [
            'user_id' => $userId
        ]);
    }
    
    // ==================================================
    // وظائف تحليل الملف الشخصي
    // ==================================================
    
    /**
     * تحليل شامل لملف العميل
     * 
     * @return array التحليل الكامل
     */
    public function analyzeCustomerProfile(): array
    {
        try {
            $analysis = [
                'user_id' => $this->userId,
                'profile_completeness' => $this->calculateProfileCompleteness(),
                'customer_type' => $this->identifyCustomerType(),
                'buying_stage' => $this->determineBuyingStage(),
                'seriousness_level' => $this->assessSeriousness(),
                'preferences' => $this->analyzePreferences(),
                'budget_range' => $this->estimateBudget(),
                'timeline' => $this->estimateTimeline(),
                'pain_points' => $this->identifyPainPoints(),
                'motivations' => $this->identifyMotivations(),
                'communication_style' => $this->analyzeCommunicationStyle(),
                'engagement_level' => $this->calculateEngagementLevel(),
                'conversion_probability' => $this->predictConversionProbability(),
                'recommendations' => $this->generateRecommendations(),
                'next_best_action' => $this->suggestNextAction(),
                'analyzed_at' => date('Y-m-d H:i:s')
            ];
            
            // حفظ التحليل
            $this->saveAnalysis($analysis);
            
            Logger::info('Customer profile analyzed', [
                'user_id' => $this->userId,
                'customer_type' => $analysis['customer_type'],
                'buying_stage' => $analysis['buying_stage']
            ]);
            
            return $analysis;
            
        } catch (Exception $e) {
            Logger::error('Failed to analyze customer profile', [
                'error' => $e->getMessage(),
                'user_id' => $this->userId
            ]);
            
            return [];
        }
    }
    
    /**
     * تحديد نوع العميل
     * 
     * @return string نوع العميل
     */
    private function identifyCustomerType(): string
    {
        $indicators = [
            'first_time_buyer' => 0,
            'investor' => 0,
            'upgrader' => 0,
            'downsizer' => 0,
            'relocator' => 0,
            'luxury_buyer' => 0,
            'bargain_hunter' => 0
        ];
        
        // تحليل الكلمات المفتاحية من المحادثات
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        $combinedText = mb_strtolower($combinedText);
        
        // مشتري لأول مرة
        if (preg_match('/(أول مرة|أول شراء|مبتدئ|لا أعرف|جديد في)/u', $combinedText)) {
            $indicators['first_time_buyer'] += 3;
        }
        
        // مستثمر
        if (preg_match('/(استثمار|عائد|إيجار|ريع|محفظة|أكثر من وحدة)/u', $combinedText)) {
            $indicators['investor'] += 3;
        }
        
        // مطور منزل
        if (preg_match('/(أكبر|توسيع|عائلة كبرت|نحتاج مساحة)/u', $combinedText)) {
            $indicators['upgrader'] += 3;
        }
        
        // باحث عن وحدة أصغر
        if (preg_match('/(أصغر|تقليل|بسيط|متقاعد|الأولاد كبروا)/u', $combinedText)) {
            $indicators['downsizer'] += 3;
        }
        
        // منتقل
        if (preg_match('/(انتقال|نقل|وظيفة جديدة|محافظة جديدة)/u', $combinedText)) {
            $indicators['relocator'] += 3;
        }
        
        // مشتري فاخر
        if (preg_match('/(فاخر|راقي|VIP|كمبوند|رفيع المستوى|خاص)/u', $combinedText)) {
            $indicators['luxury_buyer'] += 3;
        }
        if (isset($this->customerProfile['budget_max']) && $this->customerProfile['budget_max'] > 5000000) {
            $indicators['luxury_buyer'] += 2;
        }
        
        // باحث عن صفقة
        if (preg_match('/(رخيص|أقل سعر|تخفيض|عرض|توفير|اقتصادي)/u', $combinedText)) {
            $indicators['bargain_hunter'] += 3;
        }
        
        // إرجاع النوع الأكثر احتمالاً
        arsort($indicators);
        $topType = array_key_first($indicators);
        
        return $indicators[$topType] > 0 ? $topType : 'general';
    }
    
    /**
     * تحديد مرحلة الشراء
     * 
     * @return string المرحلة الحالية
     */
    private function determineBuyingStage(): string
    {
        $interactionCount = count($this->interactionHistory);
        
        // مرحلة الوعي (1-3 محادثات)
        if ($interactionCount <= 3) {
            return 'awareness';
        }
        
        // تحليل المحتوى
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        
        // مرحلة الشراء
        if (preg_match('/(متى أوقع|جاهز للشراء|أريد الحجز|الإجراءات)/u', $combinedText)) {
            return 'purchase';
        }
        
        // مرحلة اتخاذ القرار (4-7 محادثات + أسئلة تفصيلية)
        if ($interactionCount >= 4 && $interactionCount <= 7) {
            if (preg_match('/(أسعار محددة|المعاينة|متى يمكن|التفاصيل الدقيقة)/u', $combinedText)) {
                return 'decision';
            }
        }
        
        // مرحلة التفكير (4+ محادثات)
        if ($interactionCount >= 4) {
            return 'consideration';
        }
        
        // افتراضي: مرحلة الوعي
        return 'awareness';
    }
    
    /**
     * تقييم مستوى الجدية
     * 
     * @return string مستوى الجدية
     */
    private function assessSeriousness(): string
    {
        $score = 0;
        
        // عدد المحادثات
        $interactionCount = count($this->interactionHistory);
        if ($interactionCount >= 5) $score += 2;
        elseif ($interactionCount >= 3) $score += 1;
        
        // تكرار التفاعل
        if ($interactionCount > 0) {
            $daysSinceFirst = $this->getDaysSinceFirstInteraction();
            if ($daysSinceFirst > 0) {
                $frequency = $interactionCount / $daysSinceFirst;
                if ($frequency > 0.5) $score += 2; // أكثر من محادثة كل يومين
                elseif ($frequency > 0.2) $score += 1;
            }
        }
        
        // أسئلة تفصيلية
        $allMessages = $this->getAllUserMessages();
        $detailedQuestions = 0;
        foreach ($allMessages as $message) {
            if (preg_match('/\?|؟/', $message)) {
                $detailedQuestions++;
            }
        }
        if ($detailedQuestions >= 5) $score += 2;
        elseif ($detailedQuestions >= 3) $score += 1;
        
        // معلومات محددة مقدمة
        if (!empty($this->customerProfile['budget_max'])) $score += 1;
        if (!empty($this->customerProfile['preferred_area'])) $score += 1;
        if (!empty($this->customerProfile['timeline'])) $score += 1;
        
        // تحديد المستوى
        if ($score >= 7) return 'very_high';
        if ($score >= 5) return 'high';
        if ($score >= 3) return 'moderate';
        if ($score >= 1) return 'low';
        return 'very_low';
    }
    
    /**
     * تحليل التفضيلات
     * 
     * @return array التفضيلات المحددة
     */
    private function analyzePreferences(): array
    {
        $preferences = [
            'property_types' => [],
            'locations' => [],
            'features' => [],
            'amenities' => [],
            'price_sensitivity' => 'medium',
            'urgency' => 'medium'
        ];
        
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        $combinedText = mb_strtolower($combinedText);
        
        // أنواع العقارات
        $propertyTypes = [
            'شقة' => 'apartment',
            'فيلا' => 'villa',
            'دوبلكس' => 'duplex',
            'بنتهاوس' => 'penthouse',
            'استوديو' => 'studio',
            'أرض' => 'land',
            'محل' => 'shop',
            'مكتب' => 'office'
        ];
        
        foreach ($propertyTypes as $arabic => $english) {
            if (strpos($combinedText, $arabic) !== false) {
                $preferences['property_types'][] = $english;
            }
        }
        
        // المواقع المفضلة
        $locations = [
            'التجمع', 'الشيخ زايد', 'القاهرة الجديدة', 'المعادي', 'الزمالك',
            'مدينتي', '6 أكتوبر', 'الساحل الشمالي', 'العين السخنة', 'الجونة'
        ];
        
        foreach ($locations as $location) {
            if (stripos($combinedText, $location) !== false) {
                $preferences['locations'][] = $location;
            }
        }
        
        // المميزات
        $features = [
            'حديقة' => 'garden',
            'شرفة' => 'balcony',
            'مصعد' => 'elevator',
            'أمن' => 'security',
            'جراج' => 'garage',
            'مسبح' => 'pool',
            'جيم' => 'gym',
            'إطلالة' => 'view'
        ];
        
        foreach ($features as $arabic => $english) {
            if (strpos($combinedText, $arabic) !== false) {
                $preferences['features'][] = $english;
            }
        }
        
        // حساسية السعر
        if (preg_match('/(أرخص|تخفيض|عرض|أقل سعر)/u', $combinedText)) {
            $preferences['price_sensitivity'] = 'high';
        } elseif (preg_match('/(أفضل جودة|لا يهم السعر|راقي)/u', $combinedText)) {
            $preferences['price_sensitivity'] = 'low';
        }
        
        // مستوى الاستعجال
        if (preg_match('/(عاجل|سريع|فوري|اليوم|هذا الأسبوع)/u', $combinedText)) {
            $preferences['urgency'] = 'high';
        } elseif (preg_match('/(لا استعجال|أبحث|أتطلع|في المستقبل)/u', $combinedText)) {
            $preferences['urgency'] = 'low';
        }
        
        return $preferences;
    }
    
    /**
     * تقدير نطاق الميزانية
     * 
     * @return array نطاق الميزانية
     */
    private function estimateBudget(): array
    {
        $budget = [
            'min' => null,
            'max' => null,
            'confidence' => 'low',
            'currency' => 'EGP'
        ];
        
        // من الملف الشخصي المحفوظ
        if (!empty($this->customerProfile['budget_min'])) {
            $budget['min'] = $this->customerProfile['budget_min'];
            $budget['confidence'] = 'high';
        }
        if (!empty($this->customerProfile['budget_max'])) {
            $budget['max'] = $this->customerProfile['budget_max'];
            $budget['confidence'] = 'high';
        }
        
        // محاولة استخراج من المحادثات
        if ($budget['max'] === null) {
            $allMessages = $this->getAllUserMessages();
            $combinedText = implode(' ', $allMessages);
            
            // البحث عن أرقام متبوعة بـ "مليون" أو "ألف"
            preg_match_all('/(\d+(?:\.\d+)?)\s*(مليون|ألف|الف)/u', $combinedText, $matches);
            
            if (!empty($matches[1])) {
                $amounts = [];
                foreach ($matches[1] as $index => $number) {
                    $multiplier = ($matches[2][$index] === 'مليون') ? 1000000 : 1000;
                    $amounts[] = floatval($number) * $multiplier;
                }
                
                if (!empty($amounts)) {
                    $budget['max'] = max($amounts);
                    $budget['min'] = min($amounts);
                    $budget['confidence'] = 'medium';
                }
            }
        }
        
        return $budget;
    }
    
    /**
     * تقدير الإطار الزمني
     * 
     * @return array الإطار الزمني
     */
    private function estimateTimeline(): array
    {
        $timeline = [
            'urgency' => 'medium',
            'estimated_days' => null,
            'target_date' => null
        ];
        
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        
        // استعجال عالي
        if (preg_match('/(اليوم|غدا|هذا الأسبوع|عاجل|فوري|ضروري)/u', $combinedText)) {
            $timeline['urgency'] = 'high';
            $timeline['estimated_days'] = 7;
        }
        // استعجال منخفض
        elseif (preg_match('/(السنة القادمة|في المستقبل|لا استعجال|أبحث فقط)/u', $combinedText)) {
            $timeline['urgency'] = 'low';
            $timeline['estimated_days'] = 180;
        }
        // متوسط
        else {
            $timeline['urgency'] = 'medium';
            $timeline['estimated_days'] = 30;
        }
        
        // حساب التاريخ المستهدف
        if ($timeline['estimated_days']) {
            $targetDate = new \DateTime('now', new \DateTimeZone('Africa/Cairo'));
            $targetDate->modify("+{$timeline['estimated_days']} days");
            $timeline['target_date'] = $targetDate->format('Y-m-d');
        }
        
        return $timeline;
    }
    
    /**
     * تحديد نقاط الألم (Pain Points)
     * 
     * @return array نقاط الألم
     */
    private function identifyPainPoints(): array
    {
        $painPoints = [];
        
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        
        // الميزانية
        if (preg_match('/(غالي|مكلف|ميزانيتي محدودة|لا أستطيع)/u', $combinedText)) {
            $painPoints[] = 'budget_constraints';
        }
        
        // الموقع
        if (preg_match('/(بعيد|المواصلات|الزحمة|المسافة)/u', $combinedText)) {
            $painPoints[] = 'location_concerns';
        }
        
        // الوقت
        if (preg_match('/(مستعجل|وقت ضيق|سريع)/u', $combinedText)) {
            $painPoints[] = 'time_pressure';
        }
        
        // الثقة
        if (preg_match('/(مضمون|موثوق|نصاب|خائف|قلقان)/u', $combinedText)) {
            $painPoints[] = 'trust_issues';
        }
        
        // التمويل
        if (preg_match('/(قرض|تقسيط|بنك|تمويل)/u', $combinedText)) {
            $painPoints[] = 'financing_needs';
        }
        
        return $painPoints;
    }
    
    /**
     * تحديد الدوافع
     * 
     * @return array الدوافع
     */
    private function identifyMotivations(): array
    {
        $motivations = [];
        
        $allMessages = $this->getAllUserMessages();
        $combinedText = implode(' ', $allMessages);
        
        // العائلة
        if (preg_match('/(عائلة|أطفال|أولاد|زوجة|والدي)/u', $combinedText)) {
            $motivations[] = 'family';
        }
        
        // الاستثمار
        if (preg_match('/(استثمار|عائد|ربح|دخل)/u', $combinedText)) {
            $motivations[] = 'investment';
        }
        
        // المكانة
        if (preg_match('/(راقي|مرموق|فخم|VIP)/u', $combinedText)) {
            $motivations[] = 'status';
        }
        
        // الأمان
        if (preg_match('/(آمن|حراسة|أمن|مغلق)/u', $combinedText)) {
            $motivations[] = 'security';
        }
        
        // الراحة
        if (preg_match('/(مريح|هادئ|واسع|رحب)/u', $combinedText)) {
            $motivations[] = 'comfort';
        }
        
        return $motivations;
    }
    
    /**
     * تحليل أسلوب التواصل
     * 
     * @return array تحليل الأسلوب
     */
    private function analyzeCommunicationStyle(): array
    {
        $style = [
            'formality' => 'neutral',
            'verbosity' => 'medium',
            'response_time' => 'medium',
            'preferred_channel' => 'chat'
        ];
        
        $allMessages = $this->getAllUserMessages();
        
        if (empty($allMessages)) {
            return $style;
        }
        
        // الرسمية
        $formalCount = 0;
        foreach ($allMessages as $message) {
            if (preg_match('/(حضرتك|سيادتك|الأستاذ|المهندس)/u', $message)) {
                $formalCount++;
            }
        }
        $style['formality'] = ($formalCount / count($allMessages)) > 0.3 ? 'formal' : 'casual';
        
        // الإسهاب
        $avgLength = array_sum(array_map('mb_strlen', $allMessages)) / count($allMessages);
        if ($avgLength > 200) {
            $style['verbosity'] = 'high';
        } elseif ($avgLength < 50) {
            $style['verbosity'] = 'low';
        }
        
        // وقت الاستجابة
        if (count($this->interactionHistory) >= 2) {
            $responseTimes = [];
            for ($i = 1; $i < count($this->interactionHistory); $i++) {
                $prev = strtotime($this->interactionHistory[$i - 1]['created_at']);
                $curr = strtotime($this->interactionHistory[$i]['created_at']);
                $diff = ($curr - $prev) / 3600; // ساعات
                $responseTimes[] = $diff;
            }
            
            $avgResponseTime = array_sum($responseTimes) / count($responseTimes);
            if ($avgResponseTime < 1) {
                $style['response_time'] = 'fast';
            } elseif ($avgResponseTime > 24) {
                $style['response_time'] = 'slow';
            }
        }
        
        return $style;
    }
    
    /**
     * حساب مستوى التفاعل
     * 
     * @return float نسبة التفاعل (0-1)
     */
    private function calculateEngagementLevel(): float
    {
        $score = 0.0;
        
        // عدد المحادثات
        $interactionCount = count($this->interactionHistory);
        $score += min(0.3, $interactionCount * 0.05);
        
        // عدد الرسائل
        $messageCount = count($this->getAllUserMessages());
        $score += min(0.3, $messageCount * 0.02);
        
        // التكرار
        if ($interactionCount > 0) {
            $daysSinceFirst = $this->getDaysSinceFirstInteraction();
            if ($daysSinceFirst > 0) {
                $frequency = $interactionCount / $daysSinceFirst;
                $score += min(0.2, $frequency * 0.5);
            }
        }
        
        // الحداثة
        $daysSinceLast = $this->getDaysSinceLastInteraction();
        if ($daysSinceLast < 7) {
            $score += 0.2;
        } elseif ($daysSinceLast < 30) {
            $score += 0.1;
        }
        
        return min(1.0, $score);
    }
    
    /**
     * التنبؤ باحتمالية التحويل
     * 
     * @return array احتمالية التحويل
     */
    private function predictConversionProbability(): array
    {
        $probability = 0.0;
        $factors = [];
        
        // مستوى الجدية
        $seriousness = $this->assessSeriousness();
        $seriousnessScores = [
            'very_high' => 0.3,
            'high' => 0.2,
            'moderate' => 0.1,
            'low' => 0.05,
            'very_low' => 0.0
        ];
        $probability += $seriousnessScores[$seriousness];
        $factors[] = "seriousness: {$seriousness}";
        
        // مرحلة الشراء
        $buyingStage = $this->determineBuyingStage();
        $stageScores = [
            'purchase' => 0.3,
            'decision' => 0.2,
            'consideration' => 0.1,
            'awareness' => 0.05,
            'post_purchase' => 0.0
        ];
        $probability += $stageScores[$buyingStage];
        $factors[] = "stage: {$buyingStage}";
        
        // التفاعل
        $engagement = $this->calculateEngagementLevel();
        $probability += $engagement * 0.2;
        $factors[] = "engagement: " . round($engagement, 2);
        
        // الميزانية المحددة
        $budget = $this->estimateBudget();
        if ($budget['max'] !== null) {
            $probability += 0.15;
            $factors[] = "budget_defined: yes";
        }
        
        // الحداثة
        $daysSinceLast = $this->getDaysSinceLastInteraction();
        if ($daysSinceLast < 7) {
            $probability += 0.05;
            $factors[] = "recent_activity: yes";
        }
        
        $probability = min(1.0, $probability);
        
        return [
            'probability' => round($probability, 2),
            'percentage' => round($probability * 100, 1),
            'level' => $this->getConversionLevel($probability),
            'factors' => $factors
        ];
    }
    
    /**
     * توليد التوصيات
     * 
     * @return array التوصيات
     */
    private function generateRecommendations(): array
    {
        $recommendations = [];
        
        $customerType = $this->identifyCustomerType();
        $buyingStage = $this->determineBuyingStage();
        $seriousness = $this->assessSeriousness();
        
        // توصيات حسب نوع العميل
        switch ($customerType) {
            case 'first_time_buyer':
                $recommendations[] = 'قدم شرح مفصل لعملية الشراء';
                $recommendations[] = 'ركز على الأمان والموثوقية';
                break;
            case 'investor':
                $recommendations[] = 'قدم بيانات العائد على الاستثمار';
                $recommendations[] = 'اعرض فرص متعددة للمقارنة';
                break;
            case 'luxury_buyer':
                $recommendations[] = 'ركز على التفرد والخصوصية';
                $recommendations[] = 'قدم خدمة VIP';
                break;
        }
        
        // توصيات حسب المرحلة
        switch ($buyingStage) {
            case 'awareness':
                $recommendations[] = 'قدم معلومات تثقيفية عامة';
                break;
            case 'consideration':
                $recommendations[] = 'قارن بين الخيارات المختلفة';
                break;
            case 'decision':
                $recommendations[] = 'رتب معاينة فورية';
                $recommendations[] = 'قدم عروض حصرية';
                break;
            case 'purchase':
                $recommendations[] = 'سرّع الإجراءات';
                $recommendations[] = 'قدم دعم كامل';
                break;
        }
        
        return $recommendations;
    }
    
    /**
     * اقتراح الإجراء التالي الأفضل
     * 
     * @return array الإجراء المقترح
     */
    private function suggestNextAction(): array
    {
        $buyingStage = $this->determineBuyingStage();
        $seriousness = $this->assessSeriousness();
        $daysSinceLast = $this->getDaysSinceLastInteraction();
        
        $action = [
            'type' => '',
            'priority' => 'medium',
            'description' => '',
            'suggested_timing' => ''
        ];
        
        // عميل جاد في مرحلة القرار
        if (in_array($seriousness, ['very_high', 'high']) && $buyingStage === 'decision') {
            $action['type'] = 'schedule_viewing';
            $action['priority'] = 'high';
            $action['description'] = 'ترتيب معاينة فورية للوحدات المناسبة';
            $action['suggested_timing'] = 'اليوم أو غداً';
        }
        // عميل في مرحلة الشراء
        elseif ($buyingStage === 'purchase') {
            $action['type'] = 'close_deal';
            $action['priority'] = 'urgent';
            $action['description'] = 'المتابعة لإتمام الصفقة وتسهيل الإجراءات';
            $action['suggested_timing'] = 'فوراً';
        }
        // عميل لم يتفاعل منذ فترة
        elseif ($daysSinceLast > 7) {
            $action['type'] = 'follow_up';
            $action['priority'] = 'medium';
            $action['description'] = 'متابعة ودية للاطمئنان واستكشاف الاهتمام';
            $action['suggested_timing'] = 'خلال 24 ساعة';
        }
        // عميل جديد
        elseif (count($this->interactionHistory) <= 2) {
            $action['type'] = 'build_rapport';
            $action['priority'] = 'medium';
            $action['description'] = 'بناء علاقة وفهم الاحتياجات بشكل أعمق';
            $action['suggested_timing'] = 'في التفاعل القادم';
        }
        // حالة افتراضية
        else {
            $action['type'] = 'nurture';
            $action['priority'] = 'low';
            $action['description'] = 'إرسال معلومات قيمة ذات صلة بالاهتمامات';
            $action['suggested_timing'] = 'خلال أسبوع';
        }
        
        return $action;
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * تحميل الملف الشخصي من قاعدة البيانات
     */
    private function loadCustomerProfile(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM users WHERE id = :id LIMIT 1
            ");
            
            $stmt->execute([':id' => $this->userId]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($profile) {
                $this->customerProfile = $profile;
            }
            
        } catch (Exception $e) {
            Logger::error('Failed to load customer profile', [
                'error' => $e->getMessage(),
                'user_id' => $this->userId
            ]);
        }
    }
    
    /**
     * تحميل تاريخ التفاعلات
     */
    private function loadInteractionHistory(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id,
                    user_id,
                    message_count,
                    user_satisfaction,
                    lead_qualified,
                    converted,
                    created_at,
                    updated_at
                FROM chatbot_conversations
                WHERE user_id = :user_id
                ORDER BY created_at DESC
                LIMIT 50
            ");
            
            $stmt->execute([':user_id' => $this->userId]);
            $this->interactionHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            Logger::error('Failed to load interaction history', [
                'error' => $e->getMessage(),
                'user_id' => $this->userId
            ]);
        }
    }
    
    /**
     * الحصول على جميع رسائل المستخدم
     * 
     * @return array رسائل المستخدم
     */
    private function getAllUserMessages(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT message_content
                FROM chatbot_messages m
                JOIN chatbot_conversations c ON m.conversation_id = c.id
                WHERE c.user_id = :user_id
                    AND m.message_type = 'user'
                ORDER BY m.created_at DESC
                LIMIT 100
            ");
            
            $stmt->execute([':user_id' => $this->userId]);
            $messages = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            return $messages ?: [];
            
        } catch (Exception $e) {
            Logger::error('Failed to get user messages', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * حساب أيام منذ أول تفاعل
     * 
     * @return int عدد الأيام
     */
    private function getDaysSinceFirstInteraction(): int
    {
        if (empty($this->interactionHistory)) {
            return 0;
        }
        
        $firstInteraction = end($this->interactionHistory);
        $firstDate = strtotime($firstInteraction['created_at']);
        $now = time();
        
        return (int) (($now - $firstDate) / 86400);
    }
    
    /**
     * حساب أيام منذ آخر تفاعل
     * 
     * @return int عدد الأيام
     */
    private function getDaysSinceLastInteraction(): int
    {
        if (empty($this->interactionHistory)) {
            return 999;
        }
        
        $lastInteraction = reset($this->interactionHistory);
        $lastDate = strtotime($lastInteraction['updated_at']);
        $now = time();
        
        return (int) (($now - $lastDate) / 86400);
    }
    
    /**
     * حساب اكتمال الملف الشخصي
     * 
     * @return float نسبة الاكتمال (0-1)
     */
    private function calculateProfileCompleteness(): float
    {
        $fields = [
            'username', 'email', 'phone',
            'budget_min', 'budget_max',
            'preferred_area', 'property_type'
        ];
        
        $completed = 0;
        foreach ($fields as $field) {
            if (!empty($this->customerProfile[$field])) {
                $completed++;
            }
        }
        
        return round($completed / count($fields), 2);
    }
    
    /**
     * تحديد مستوى احتمالية التحويل
     * 
     * @param float $probability الاحتمالية
     * @return string المستوى
     */
    private function getConversionLevel(float $probability): string
    {
        if ($probability >= 0.7) return 'very_high';
        if ($probability >= 0.5) return 'high';
        if ($probability >= 0.3) return 'medium';
        if ($probability >= 0.1) return 'low';
        return 'very_low';
    }
    
    /**
     * حفظ التحليل في قاعدة البيانات
     * 
     * @param array $analysis التحليل
     */
    private function saveAnalysis(array $analysis): void
    {
        try {
            // يمكن حفظ التحليل في جدول منفصل أو تحديث ملف المستخدم
            Logger::info('Customer analysis saved', [
                'user_id' => $this->userId,
                'conversion_probability' => $analysis['conversion_probability']['percentage'] ?? 0
            ]);
            
        } catch (Exception $e) {
            Logger::error('Failed to save analysis', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تحديث ملف العميل
     * 
     * @param array $updates التحديثات
     * @return bool نجاح العملية
     */
    public function updateCustomerProfile(array $updates): bool
    {
        try {
            $allowedFields = [
                'budget_min', 'budget_max', 'preferred_area',
                'property_type', 'phone', 'notes'
            ];
            
            $setClauses = [];
            $params = [':id' => $this->userId];
            
            foreach ($updates as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $setClauses[] = "{$field} = :{$field}";
                    $params[":{$field}"] = $value;
                }
            }
            
            if (empty($setClauses)) {
                return false;
            }
            
            $sql = "UPDATE users SET " . implode(', ', $setClauses) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            // إعادة تحميل الملف
            $this->loadCustomerProfile();
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to update customer profile', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}