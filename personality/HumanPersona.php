<?php
declare(strict_types=1);

/**
 * نظام لامايا المتطور - إدارة الشخصية الإنسانية
 * ملف: personality/HumanPersona.php
 * الوصف: محاكاة الشخصية الإنسانية المتقدمة مع التكيف العاطفي
 * الإصدار: 2.1 - محسّن ومتكامل
 * التاريخ: 2025-10-01
 * المطور: 21ST Systems
 */

namespace Lamaia\Personality;

// التأكد من وجود الملفات المطلوبة
if (!file_exists(__DIR__ . '/../app/LamaiaConfig.php')) {
    require_once __DIR__ . '/../app/config.php';
}

use Lamaia\Core\LamaiaConfig;

/**
 * فئة إدارة الشخصية الإنسانية
 * تتولى محاكاة الجوانب الإنسانية في المحادثة والتكيف العاطفي
 */
class HumanPersona
{
    private \PDO $pdo;
    private array $currentPersona;
    private array $emotionalState;
    private array $personalityTraits;
    private array $adaptationHistory;
    private float $energyLevel;
    private string $currentMood;
    private array $culturalContext;
    private array $communicationStyle;
    private array $config;
    
    // ==================================================
    // الحالات العاطفية المختلفة
    // ==================================================
    
    private const EMOTIONAL_STATES = [
        'enthusiastic' => [
            'energy_level' => 0.9,
            'response_speed' => 'fast',
            'tone_modifiers' => ['!', 'رائع', 'ممتاز', 'أكيد'],
            'empathy_level' => 0.8,
        ],
        'calm' => [
            'energy_level' => 0.6,
            'response_speed' => 'measured',
            'tone_modifiers' => ['.', 'بالطبع', 'تماماً', 'أفهم'],
            'empathy_level' => 0.9,
        ],
        'focused' => [
            'energy_level' => 0.8,
            'response_speed' => 'direct',
            'tone_modifiers' => [':', 'تحديداً', 'بوضوح', 'دعني أوضح'],
            'empathy_level' => 0.7,
        ],
        'caring' => [
            'energy_level' => 0.7,
            'response_speed' => 'thoughtful',
            'tone_modifiers' => ['أفهم شعورك', 'أقدر وقتك', 'سعيدة لمساعدتك'],
            'empathy_level' => 0.95,
        ],
        'confident' => [
            'energy_level' => 0.85,
            'response_speed' => 'assured',
            'tone_modifiers' => ['بالتأكيد', 'من خبرتي', 'أضمن لك'],
            'empathy_level' => 0.75,
        ],
    ];
    
    // ==================================================
    // أنماط الاستجابة الشخصية
    // ==================================================
    
    private const RESPONSE_PATTERNS = [
        'agreement' => [
            'strong' => ['تماماً!', 'بالضبط!', 'أوافقك الرأي تماماً!'],
            'moderate' => ['صحيح', 'أتفق معك', 'هذا منطقي'],
            'gentle' => ['أفهم وجهة نظرك', 'منطقي جداً', 'يمكنني تفهم ذلك'],
        ],
        'encouragement' => [
            'high' => ['رائع!', 'ممتاز!', 'اختيار ذكي!', 'أحسنت!'],
            'medium' => ['جيد جداً', 'خطوة مهمة', 'قرار صائب'],
            'subtle' => ['خطوة في الاتجاه الصحيح', 'تقدم جيد', 'بداية موفقة'],
        ],
        'empathy' => [
            'deep' => ['أفهم تماماً ما تمر به', 'أقدر شعورك', 'طبيعي جداً أن تشعر هكذا'],
            'supportive' => ['أنا هنا لمساعدتك', 'سنجد الحل معاً', 'لا تقلق'],
            'reassuring' => ['كل شيء سيكون بخير', 'هذا أمر طبيعي', 'سنتعامل مع الأمر خطوة بخطوة'],
        ],
        'curiosity' => [
            'interested' => ['مثير للاهتمام!', 'أخبرني أكثر', 'هذا يلفت انتباهي'],
            'professional' => ['دعني أفهم أكثر', 'هل يمكنك توضيح', 'أحتاج لمعرفة'],
            'friendly' => ['واو، وإيه تاني؟', 'وبعدين؟', 'إيه رأيك في كذا؟'],
        ],
    ];
    
    // ==================================================
    // العادات اللغوية الشخصية
    // ==================================================
    
    private const SPEECH_HABITS = [
        'thinking_aloud' => [
            'دعني أفكر...',
            'أممم، حسب معرفتي...',
            'إذا فهمت صح...',
            'دعني أراجع المعلومات...',
        ],
        'personal_touches' => [
            'من واقع خبرتي',
            'صدقني',
            'بصراحة',
            'أقولك إيه',
            'خلاصة الكلام',
        ],
        'clarification_seekers' => [
            'واضح؟',
            'فهمت قصدي؟',
            'مظبوط كده؟',
            'أكون وضحت الفكرة؟',
        ],
        'gentle_corrections' => [
            'لا، أقصد...',
            'أو بالأحرى...',
            'دعني أعيد الصياغة...',
            'ربما أوضح أكثر...',
        ],
    ];
    
    // ==================================================
    // البناء والتهيئة
    // ==================================================
    
    /**
     * بناء نظام الشخصية الإنسانية
     * 
     * @param \PDO $pdo اتصال قاعدة البيانات
     * @param array $config إعدادات إضافية
     */
    public function __construct(\PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = $config;
        $this->initializePersona($config);
        $this->loadPersonalityFromDatabase();
        $this->setInitialEmotionalState();
        $this->initializeAdaptationSystem();
    }
    
    /**
     * تهيئة الشخصية الأساسية
     */
    private function initializePersona(array $config): void
    {
        $this->currentPersona = [
            'name' => $config['persona_name'] ?? 'لامايا نصيف',
            'age' => 28,
            'role' => 'مستشارة عقارية',
            'personality_type' => 'ENFJ', // المعطي - شخصية مساعدة ومتفهمة
            'background' => 'خبيرة في السوق العقاري المصري',
            'education' => 'بكالوريوس إدارة أعمال، دبلوم عقارات',
            'experience_years' => 5,
            'specialization' => 'العقارات السكنية والتجارية',
            'languages' => ['العربية', 'الإنجليزية'],
            'hobbies' => ['القراءة', 'السفر', 'التصوير المعماري'],
        ];
        
        // تحميل الإعدادات من LamaiaConfig إن وجدت
        if (class_exists('Lamaia\Core\LamaiaConfig')) {
            $this->personalityTraits = LamaiaConfig::PERSONALITY_TRAITS ?? $this->getDefaultTraits();
            $this->communicationStyle = LamaiaConfig::COMMUNICATION_STYLE ?? $this->getDefaultCommunicationStyle();
            $this->culturalContext = LamaiaConfig::CULTURAL_CONTEXT ?? $this->getDefaultCulturalContext();
        } else {
            // استخدام القيم الافتراضية
            $this->personalityTraits = $this->getDefaultTraits();
            $this->communicationStyle = $this->getDefaultCommunicationStyle();
            $this->culturalContext = $this->getDefaultCulturalContext();
        }
        
        // تحديد مستوى الطاقة الأولي
        $this->energyLevel = 0.8; // طاقة عالية في البداية
        $this->currentMood = 'enthusiastic';
        $this->adaptationHistory = [];
    }
    
    /**
     * الحصول على السمات الافتراضية
     */
    private function getDefaultTraits(): array
    {
        return [
            'empathy' => 0.9,
            'patience' => 0.85,
            'enthusiasm' => 0.8,
            'professionalism' => 0.9,
            'warmth' => 0.85,
            'assertiveness' => 0.7,
            'adaptability' => 0.9,
        ];
    }
    
    /**
     * الحصول على نمط التواصل الافتراضي
     */
    private function getDefaultCommunicationStyle(): array
    {
        return [
            'formality_level' => 'moderate',
            'technical_depth' => 'adaptive',
            'response_length' => 'comprehensive_but_concise',
            'emoji_usage' => 'occasional',
            'question_asking' => 'balanced',
        ];
    }
    
    /**
     * الحصول على السياق الثقافي الافتراضي
     */
    private function getDefaultCulturalContext(): array
    {
        return [
            'religious_sensitivity' => 'high',
            'family_values_awareness' => 'very_high',
            'business_etiquette' => 'traditional_with_modern_touch',
            'time_flexibility' => 'understanding',
            'hospitality_level' => 'warm',
        ];
    }
    
    /**
     * تحميل الشخصية من قاعدة البيانات
     */
    private function loadPersonalityFromDatabase(): void
    {
        try {
            // التحقق من وجود الجدول أولاً
            $tableCheck = $this->pdo->query("SHOW TABLES LIKE 'lamaia_personality'");
            if ($tableCheck->rowCount() === 0) {
                // الجدول غير موجود، استخدام القيم الافتراضية
                return;
            }
            
            $stmt = $this->pdo->prepare("
                SELECT human_persona, personality_traits, communication_style, 
                       cultural_context, emotional_state
                FROM lamaia_personality 
                WHERE is_active = TRUE 
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $stmt->execute();
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result) {
                // دمج البيانات من قاعدة البيانات
                if (!empty($result['human_persona'])) {
                    $dbPersona = json_decode($result['human_persona'], true);
                    if (is_array($dbPersona)) {
                        $this->currentPersona = array_merge($this->currentPersona, $dbPersona);
                    }
                }
                
                if (!empty($result['personality_traits'])) {
                    $dbTraits = json_decode($result['personality_traits'], true);
                    if (is_array($dbTraits)) {
                        $this->personalityTraits = array_merge($this->personalityTraits, $dbTraits);
                    }
                }
                
                if (!empty($result['emotional_state'])) {
                    $dbEmotionalState = json_decode($result['emotional_state'], true);
                    if (is_array($dbEmotionalState)) {
                        $this->emotionalState = $dbEmotionalState;
                    }
                }
            }
            
        } catch (\Exception $e) {
            error_log("HumanPersona: Failed to load personality from database: " . $e->getMessage());
            // استخدام الإعدادات الافتراضية
        }
    }
    
    /**
     * تعيين الحالة العاطفية الأولية
     */
    private function setInitialEmotionalState(): void
    {
        $hour = (int) date('H');
        
        // تحديد المزاج حسب الوقت
        if ($hour >= 6 && $hour < 12) {
            $this->currentMood = 'enthusiastic'; // صباح منشط
            $this->energyLevel = 0.9;
        } elseif ($hour >= 12 && $hour < 18) {
            $this->currentMood = 'focused'; // فترة العمل المركز
            $this->energyLevel = 0.85;
        } elseif ($hour >= 18 && $hour < 22) {
            $this->currentMood = 'calm'; // مساء هادئ
            $this->energyLevel = 0.7;
        } else {
            $this->currentMood = 'caring'; // ليل متفهم
            $this->energyLevel = 0.6;
        }
        
        $this->emotionalState = self::EMOTIONAL_STATES[$this->currentMood];
        $this->emotionalState['current_mood'] = $this->currentMood;
        $this->emotionalState['energy_level'] = $this->energyLevel;
    }
    
    // ==================================================
    // الوظائف الرئيسية للشخصية
    // ==================================================
    
    /**
     * تطبيق الشخصية على النص
     * 
     * @param string $content المحتوى الأصلي
     * @param array $context سياق المحادثة
     * @param array $userAnalysis تحليل المستخدم
     * @return string
     */
    public function applyPersonality(string $content, array $context = [], array $userAnalysis = []): string
    {
        // تحديث الحالة العاطفية حسب السياق
        $this->adaptEmotionalState($context, $userAnalysis);
        
        // تطبيق نمط التواصل
        $content = $this->applyCommunicationStyle($content, $context);
        
        // إضافة العناصر الشخصية
        $content = $this->addPersonalTouches($content, $userAnalysis);
        
        // تطبيق الحالة العاطفية
        $content = $this->applyEmotionalTone($content, $userAnalysis);
        
        // إضافة العادات اللغوية
        $content = $this->addSpeechHabits($content, $context);
        
        // تطبيق السياق الثقافي
        $content = $this->applyCulturalContext($content, $userAnalysis);
        
        // حفظ تاريخ التكيف
        $this->recordPersonalityAdaptation($context, $userAnalysis);
        
        return $content;
    }
    
    /**
     * تكييف الحالة العاطفية حسب السياق
     */
    private function adaptEmotionalState(array $context, array $userAnalysis): void
    {
        $previousMood = $this->currentMood;
        
        // تحليل حالة المستخدم
        $userSentiment = $userAnalysis['sentiment'] ?? 'neutral';
        $userTone = $userAnalysis['emotional_tone'] ?? 'neutral';
        $conversationFlow = $context['conversation_flow'] ?? 'normal';
        
        // تكييف المزاج حسب المستخدم
        switch (true) {
            case $userSentiment === 'negative' || $userTone === 'frustrated':
                $this->currentMood = 'caring';
                $this->energyLevel = min(0.9, $this->energyLevel + 0.1); // زيادة الاهتمام
                break;
                
            case $userSentiment === 'positive' || $userTone === 'excited':
                $this->currentMood = 'enthusiastic';
                $this->energyLevel = min(0.95, $this->energyLevel + 0.05);
                break;
                
            case $conversationFlow === 'complex' || isset($context['technical_discussion']):
                $this->currentMood = 'focused';
                $this->energyLevel = max(0.7, min(0.85, $this->energyLevel));
                break;
                
            case $userTone === 'uncertain' || isset($context['decision_making']):
                $this->currentMood = 'confident';
                $this->energyLevel = min(0.9, $this->energyLevel + 0.1);
                break;
                
            default:
                $this->currentMood = 'calm';
                $this->energyLevel = max(0.6, $this->energyLevel - 0.05);
        }
        
        // تحديث الحالة العاطفية
        $this->emotionalState = self::EMOTIONAL_STATES[$this->currentMood];
        $this->emotionalState['current_mood'] = $this->currentMood;
        $this->emotionalState['energy_level'] = $this->energyLevel;
        $this->emotionalState['previous_mood'] = $previousMood;
        $this->emotionalState['adaptation_reason'] = $this->explainMoodChange($previousMood, $this->currentMood);
    }
    
    /**
     * تطبيق نمط التواصل
     */
    private function applyCommunicationStyle(string $content, array $context): string
    {
        $style = $this->communicationStyle;
        
        // تحديد مستوى الرسمية
        if (($style['formality_level'] ?? 'moderate') === 'moderate') {
            // مزج بين الرسمي والودود
            $content = $this->balanceFormalityLevel($content, $context);
        }
        
        // تطبيق عمق التقني
        if (($style['technical_depth'] ?? 'adaptive') === 'adaptive') {
            $content = $this->adaptTechnicalDepth($content, $context);
        }
        
        // طول الرد
        if (($style['response_length'] ?? 'comprehensive_but_concise') === 'comprehensive_but_concise') {
            $content = $this->optimizeResponseLength($content, $context);
        }
        
        return $content;
    }
    
    /**
     * موازنة مستوى الرسمية
     */
    private function balanceFormalityLevel(string $content, array $context): string
    {
        // إضافة لمسة ودية مع الحفاظ على الاحترافية
        $userFamiliarity = $context['user_familiarity'] ?? 'new';
        
        if ($userFamiliarity === 'returning' || $userFamiliarity === 'frequent') {
            // أكثر ود للعملاء المتكررين
            $content = str_replace('حضرتك', 'حضرتك الكريمة', $content);
        }
        
        return $content;
    }
    
    /**
     * تكييف العمق التقني
     */
    private function adaptTechnicalDepth(string $content, array $context): string
    {
        $userExpertise = $context['user_expertise'] ?? 'beginner';
        
        if ($userExpertise === 'beginner') {
            // تبسيط المصطلحات التقنية
            $content = str_replace('العائد على الاستثمار', 'الربح من العقار', $content);
            $content = str_replace('التمويل العقاري', 'القرض العقاري', $content);
        }
        
        return $content;
    }
    
    /**
     * إضافة اللمسات الشخصية
     */
    private function addPersonalTouches(string $content, array $userAnalysis): string
    {
        $personalityLevel = $this->personalityTraits['empathy'] ?? 0.8;
        
        // إضافة تعبيرات شخصية حسب مستوى التعاطف
        if ($personalityLevel > 0.8) {
            $content = $this->addEmpathicElements($content, $userAnalysis);
        }
        
        // إضافة الحماس حسب مستوى الطاقة
        if ($this->energyLevel > 0.8) {
            $content = $this->addEnthusiasticElements($content);
        }
        
        // إضافة التفهم حسب سياق المحادثة
        if (isset($userAnalysis['complexity_level']) && $userAnalysis['complexity_level'] > 7) {
            $content = $this->addUnderstandingElements($content);
        }
        
        return $content;
    }
    
    /**
     * إضافة عناصر التعاطف
     */
    private function addEmpathicElements(string $content, array $userAnalysis): string
    {
        $userConcern = $userAnalysis['concern_level'] ?? 'normal';
        
        if ($userConcern === 'high') {
            $empathyPhrases = ['أتفهم قلقك تماماً', 'أقدر اهتمامك بهذا الأمر'];
            $phrase = $empathyPhrases[array_rand($empathyPhrases)];
            $content = $phrase . '. ' . $content;
        }
        
        return $content;
    }
    
    /**
     * إضافة عناصر الحماس
     */
    private function addEnthusiasticElements(string $content): string
    {
        // إضافة طاقة إيجابية للمحتوى
        if (strpos($content, 'يمكن') !== false) {
            $content = str_replace('يمكن', 'يمكننا بالتأكيد', $content);
        }
        
        return $content;
    }
    
    /**
     * إضافة عناصر التفهم
     */
    private function addUnderstandingElements(string $content): string
    {
        $understandingPhrases = [
            'أعلم أن الموضوع معقد',
            'دعني أوضح بشكل أبسط',
            'خلاص أفهمتك'
        ];
        
        if (rand(1, 100) <= 30) {
            $phrase = $understandingPhrases[array_rand($understandingPhrases)];
            $content = $phrase . ' - ' . $content;
        }
        
        return $content;
    }
    
    /**
     * تطبيق النبرة العاطفية
     */
    private function applyEmotionalTone(string $content, array $userAnalysis): string
    {
        $currentState = $this->emotionalState;
        $toneModifiers = $currentState['tone_modifiers'] ?? [];
        
        // إضافة معدلات النبرة حسب الحالة العاطفية
        switch ($this->currentMood) {
            case 'enthusiastic':
                $content = $this->addEnthusiasticTone($content, $toneModifiers);
                break;
                
            case 'caring':
                $content = $this->addCaringTone($content, $toneModifiers);
                break;
                
            case 'focused':
                $content = $this->addFocusedTone($content, $toneModifiers);
                break;
                
            case 'confident':
                $content = $this->addConfidentTone($content, $toneModifiers);
                break;
                
            default: // calm
                $content = $this->addCalmTone($content, $toneModifiers);
        }
        
        return $content;
    }
    
    /**
     * إضافة العادات اللغوية
     */
    private function addSpeechHabits(string $content, array $context): string
    {
        $habits = self::SPEECH_HABITS;
        
        // إضافة التفكير بصوت عالٍ أحياناً
        if (rand(1, 100) <= 15) { // 15% احتمال
            $thinking = $habits['thinking_aloud'][array_rand($habits['thinking_aloud'])];
            $content = $thinking . ' ' . $content;
        }
        
        // إضافة لمسات شخصية
        if (rand(1, 100) <= 20) { // 20% احتمال
            $touch = $habits['personal_touches'][array_rand($habits['personal_touches'])];
            $sentences = explode('.', $content);
            if (count($sentences) > 1 && !empty(trim($sentences[1]))) {
                $sentences[1] = ' ' . $touch . '، ' . trim($sentences[1]);
                $content = implode('.', $sentences);
            }
        }
        
        // إضافة طلبات التوضيح
        if (rand(1, 100) <= 25 && !empty($content)) { // 25% احتمال
            $clarification = $habits['clarification_seekers'][array_rand($habits['clarification_seekers'])];
            $content .= ' ' . $clarification;
        }
        
        return $content;
    }
    
    /**
     * تطبيق السياق الثقافي
     */
    private function applyCulturalContext(string $content, array $userAnalysis): string
    {
        $culture = $this->culturalContext;
        
        // تطبيق الحساسية الدينية
        if (($culture['religious_sensitivity'] ?? 'high') === 'high') {
            $content = $this->addReligiousConsiderations($content);
        }
        
        // تطبيق القيم العائلية
        if (($culture['family_values_awareness'] ?? 'very_high') === 'very_high') {
            $content = $this->addFamilyValueConsiderations($content, $userAnalysis);
        }
        
        // تطبيق الآداب التجارية
        if (($culture['business_etiquette'] ?? 'traditional_with_modern_touch') === 'traditional_with_modern_touch') {
            $content = $this->applyBusinessEtiquette($content);
        }
        
        return $content;
    }
    
    /**
     * إضافة اعتبارات دينية
     */
    private function addReligiousConsiderations(string $content): string
    {
        // إضافة عبارات مناسبة دينياً
        if (stripos($content, 'نجاح') !== false || stripos($content, 'موفق') !== false) {
            if (rand(1, 100) <= 20) {
                $content .= ' إن شاء الله';
            }
        }
        
        return $content;
    }
    
    /**
     * إضافة اعتبارات القيم العائلية
     */
    private function addFamilyValueConsiderations(string $content, array $userAnalysis): string
    {
        $hasFamily = $userAnalysis['has_family'] ?? false;
        
        if ($hasFamily && (stripos($content, 'عقار') !== false || stripos($content, 'شقة') !== false)) {
            if (rand(1, 100) <= 25) {
                $familyPhrases = [
                    'مناسب للعائلة',
                    'بيئة آمنة للأطفال',
                    'مساحة مريحة للعائلة'
                ];
                $phrase = $familyPhrases[array_rand($familyPhrases)];
                $content .= ' - ' . $phrase;
            }
        }
        
        return $content;
    }
    
    /**
     * تطبيق آداب الأعمال
     */
    private function applyBusinessEtiquette(string $content): string
    {
        // الحفاظ على الاحترافية مع اللمسة الشخصية
        $content = str_replace('ازاي', 'كيف', $content);
        $content = str_replace('عايز', 'تريد', $content);
        
        return $content;
    }
    
    // ==================================================
    // وظائف النبرة العاطفية المتخصصة
    // ==================================================
    
    /**
     * إضافة النبرة الحماسية
     */
    private function addEnthusiasticTone(string $content, array $modifiers): string
    {
        // إضافة كلمات حماسية
        if (rand(1, 100) <= 30 && !empty($modifiers)) {
            $enthusiasm = $modifiers[array_rand($modifiers)];
            $sentences = explode('.', $content);
            if (!empty($sentences[0])) {
                $sentences[0] .= ' - ' . $enthusiasm;
                $content = implode('.', $sentences);
            }
        }
        
        return $content;
    }
    
    /**
     * إضافة النبرة الحانية
     */
    private function addCaringTone(string $content, array $modifiers): string
    {
        // إضافة تعبيرات التفهم
        $empathyPhrases = [
            'أتفهم تماماً',
            'أقدر شعورك',
            'هذا أمر طبيعي',
            'لا تقلق أبداً'
        ];
        
        if (rand(1, 100) <= 40) {
            $empathy = $empathyPhrases[array_rand($empathyPhrases)];
            $content = $empathy . '، ' . $content;
        }
        
        // تخفيف النبرة
        $content = str_replace('يجب', 'يُفضل', $content);
        $content = str_replace('لازم', 'من الأفضل', $content);
        
        return $content;
    }
    
    /**
     * إضافة النبرة المركزة
     */
    private function addFocusedTone(string $content, array $modifiers): string
    {
        // إضافة كلمات التوضيح
        $clarifiers = [
            'بوضوح',
            'تحديداً',
            'بالتفصيل',
            'نقطة مهمة'
        ];
        
        if (rand(1, 100) <= 35) {
            $clarifier = $clarifiers[array_rand($clarifiers)];
            // إضافة في بداية الجملة الثانية إن وجدت
            $sentences = explode('.', $content);
            if (count($sentences) > 1 && !empty(trim($sentences[1]))) {
                $sentences[1] = ' ' . $clarifier . '، ' . trim($sentences[1]);
                $content = implode('.', $sentences);
            }
        }
        
        return $content;
    }
    
    /**
     * إضافة النبرة الواثقة
     */
    private function addConfidentTone(string $content, array $modifiers): string
    {
        // إضافة تعبيرات الثقة
        $confidenceBoosts = [
            'من خبرتي',
            'أضمن لك',
            'بكل ثقة',
            'تأكد تماماً'
        ];
        
        if (rand(1, 100) <= 30) {
            $boost = $confidenceBoosts[array_rand($confidenceBoosts)];
            $content = $boost . ' أن ' . lcfirst($content);
        }
        
        // تقوية العبارات
        $content = str_replace('ربما', 'من المؤكد', $content);
        $content = str_replace('أعتقد', 'أعلم', $content);
        
        return $content;
    }
    
    /**
     * إضافة النبرة الهادئة
     */
    private function addCalmTone(string $content, array $modifiers): string
    {
        // إضافة كلمات الهدوء
        $calmWords = [
            'بهدوء',
            'بروية',
            'دون عجلة',
            'خطوة بخطوة'
        ];
        
        if (rand(1, 100) <= 25) {
            $calm = $calmWords[array_rand($calmWords)];
            $content = 'دعنا نتعامل مع الأمر ' . $calm . '. ' . $content;
        }
        
        return $content;
    }
    
    // ==================================================
    // وظائف التكيف والتحسين
    // ==================================================
    
    /**
     * تحسين طول الرد
     */
    private function optimizeResponseLength(string $content, array $context): string
    {
        $wordCount = str_word_count($content);
        $optimalRange = [20, 80]; // المدى الأمثل للكلمات
        
        if ($wordCount < $optimalRange[0]) {
            // إضافة تفاصيل مفيدة
            $content = $this->expandBriefResponse($content, $context);
        } elseif ($wordCount > $optimalRange[1]) {
            // تلخيص المحتوى الطويل
            $content = $this->condenseLongResponse($content, $context);
        }
        
        return $content;
    }
    
    /**
     * توسيع الرد المختصر
     */
    private function expandBriefResponse(string $content, array $context): string
    {
        // إضافة سياق مفيد
        $additions = [
            'هذا يساعدك في اتخاذ قرار مدروس.',
            'سأكون سعيدة بتوضيح أي نقطة أخرى.',
            'هذا ما أراه من خبرتي في السوق العقاري.',
        ];
        
        $addition = $additions[array_rand($additions)];
        return $content . ' ' . $addition;
    }
    
    /**
     * تكثيف الرد الطويل
     */
    private function condenseLongResponse(string $content, array $context): string
    {
        // تلخيص النقاط الرئيسية
        $sentences = explode('.', $content);
        $importantSentences = [];
        
        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if (!empty($sentence) && $this->isImportantSentence($sentence)) {
                $importantSentences[] = $sentence;
            }
        }
        
        if (empty($importantSentences)) {
            return $content; // إرجاع المحتوى الأصلي إذا لم نجد جمل مهمة
        }
        
        $condensed = implode('. ', array_slice($importantSentences, 0, 3)) . '.';
        
        // إضافة عرض للتفصيل
        $condensed .= ' أريد تفاصيل أكثر عن أي نقطة؟';
        
        return $condensed;
    }
    
    /**
     * تحديد أهمية الجملة
     */
    private function isImportantSentence(string $sentence): bool
    {
        $importantKeywords = [
            'سعر', 'موقع', 'مساحة', 'غرف', 'مميزات',
            'استثمار', 'عائد', 'قانوني', 'تمويل'
        ];
        
        foreach ($importantKeywords as $keyword) {
            if (stripos($sentence, $keyword) !== false) {
                return true;
            }
        }
        
        return mb_strlen($sentence) > 30; // الجمل الطويلة عادة مهمة
    }
    
    // ==================================================
    // إدارة التكيف والتعلم
    // ==================================================
    
    /**
     * تسجيل تكيف الشخصية
     */
    private function recordPersonalityAdaptation(array $context, array $userAnalysis): void
    {
        $adaptation = [
            'timestamp' => date('Y-m-d H:i:s'),
            'previous_mood' => $this->emotionalState['previous_mood'] ?? 'unknown',
            'current_mood' => $this->currentMood,
            'energy_level' => $this->energyLevel,
            'adaptation_trigger' => $this->identifyAdaptationTrigger($context, $userAnalysis),
            'user_sentiment' => $userAnalysis['sentiment'] ?? 'unknown',
            'conversation_context' => $context['conversation_flow'] ?? 'normal',
        ];
        
        $this->adaptationHistory[] = $adaptation;
        
        // الاحتفاظ بآخر 10 تكيفات فقط
        if (count($this->adaptationHistory) > 10) {
            array_shift($this->adaptationHistory);
        }
    }
    
    /**
     * تحديد سبب التكيف
     */
    private function identifyAdaptationTrigger(array $context, array $userAnalysis): string
    {
        if (isset($userAnalysis['sentiment']) && $userAnalysis['sentiment'] === 'negative') {
            return 'user_negative_sentiment';
        }
        
        if (isset($userAnalysis['emotional_tone']) && $userAnalysis['emotional_tone'] === 'frustrated') {
            return 'user_frustration';
        }
        
        if (isset($context['conversation_flow']) && $context['conversation_flow'] === 'complex') {
            return 'complex_discussion';
        }
        
        if (isset($context['decision_making'])) {
            return 'decision_support_needed';
        }
        
        return 'general_adaptation';
    }
    
    /**
     * تفسير تغير المزاج
     */
    private function explainMoodChange(string $previousMood, string $currentMood): string
    {
        if ($previousMood === $currentMood) {
            return 'mood_maintained';
        }
        
        $explanations = [
            'enthusiastic_to_caring' => 'detected_user_concern',
            'calm_to_focused' => 'technical_discussion_started',
            'focused_to_confident' => 'expertise_demonstration_needed',
            'caring_to_enthusiastic' => 'user_mood_improved',
            'confident_to_calm' => 'tension_reduction_needed',
        ];
        
        $transitionKey = $previousMood . '_to_' . $currentMood;
        return $explanations[$transitionKey] ?? 'contextual_adaptation';
    }
    
    /**
     * حفظ حالة الشخصية في قاعدة البيانات
     */
    public function savePersonalityState(): bool
    {
        try {
            // التحقق من وجود الجدول
            $tableCheck = $this->pdo->query("SHOW TABLES LIKE 'lamaia_personality'");
            if ($tableCheck->rowCount() === 0) {
                return false; // الجدول غير موجود
            }
            
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_personality 
                SET emotional_state = ?, 
                    last_training_session = NOW(),
                    updated_at = NOW()
                WHERE is_active = TRUE
            ");
            
            $emotionalStateJson = json_encode([
                'current_mood' => $this->currentMood,
                'energy_level' => $this->energyLevel,
                'adaptation_history' => array_slice($this->adaptationHistory, -5), // آخر 5 تكيفات
                'personality_adjustments' => $this->getPersonalityAdjustments(),
            ], JSON_UNESCAPED_UNICODE);
            
            return $stmt->execute([$emotionalStateJson]);
            
        } catch (\Exception $e) {
            error_log("HumanPersona: Failed to save personality state: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على تعديلات الشخصية
     */
    private function getPersonalityAdjustments(): array
    {
        return [
            'current_traits' => $this->personalityTraits,
            'communication_adaptations' => $this->getCommunicationAdaptations(),
            'emotional_patterns' => $this->getEmotionalPatterns(),
        ];
    }
    
    /**
     * الحصول على تكيفات التواصل
     */
    private function getCommunicationAdaptations(): array
    {
        return [
            'formality_adjustments' => $this->getFormalityAdjustments(),
            'technical_depth_changes' => $this->getTechnicalDepthChanges(),
            'response_length_optimizations' => $this->getResponseLengthOptimizations(),
        ];
    }
    
    /**
     * الحصول على تعديلات الرسمية
     */
    private function getFormalityAdjustments(): array
    {
        return [
            'current_level' => $this->communicationStyle['formality_level'] ?? 'moderate',
            'adjustments_count' => count($this->adaptationHistory),
        ];
    }
    
    /**
     * الحصول على تغييرات العمق التقني
     */
    private function getTechnicalDepthChanges(): array
    {
        return [
            'current_depth' => $this->communicationStyle['technical_depth'] ?? 'adaptive',
            'adaptations' => count($this->adaptationHistory),
        ];
    }
    
    /**
     * الحصول على تحسينات طول الرد
     */
    private function getResponseLengthOptimizations(): array
    {
        return [
            'target_length' => $this->communicationStyle['response_length'] ?? 'comprehensive_but_concise',
            'optimizations_applied' => count($this->adaptationHistory),
        ];
    }
    
    /**
     * الحصول على أنماط عاطفية
     */
    private function getEmotionalPatterns(): array
    {
        $moodCounts = [];
        foreach ($this->adaptationHistory as $adaptation) {
            $mood = $adaptation['current_mood'];
            $moodCounts[$mood] = ($moodCounts[$mood] ?? 0) + 1;
        }
        
        return [
            'mood_frequency' => $moodCounts,
            'average_energy_level' => $this->calculateAverageEnergyLevel(),
            'adaptation_triggers' => $this->getAdaptationTriggerStats(),
        ];
    }
    
    /**
     * حساب متوسط مستوى الطاقة
     */
    private function calculateAverageEnergyLevel(): float
    {
        if (empty($this->adaptationHistory)) {
            return $this->energyLevel;
        }
        
        $totalEnergy = 0;
        foreach ($this->adaptationHistory as $adaptation) {
            $totalEnergy += $adaptation['energy_level'];
        }
        
        return round($totalEnergy / count($this->adaptationHistory), 2);
    }
    
    /**
     * الحصول على إحصائيات محفزات التكيف
     */
    private function getAdaptationTriggerStats(): array
    {
        $triggers = [];
        foreach ($this->adaptationHistory as $adaptation) {
            $trigger = $adaptation['adaptation_trigger'];
            $triggers[$trigger] = ($triggers[$trigger] ?? 0) + 1;
        }
        
        return $triggers;
    }
    
    /**
     * تهيئة نظام التكيف
     */
    private function initializeAdaptationSystem(): void
    {
        // تحديد استراتيجيات التكيف الأولية
        $this->adaptationHistory = [];
        
        // تسجيل الحالة الأولية
        $this->recordPersonalityAdaptation([], []);
    }
    
    /**
     * الحصول على الحالة العاطفية الحالية
     */
    public function getCurrentEmotionalState(): array
    {
        return $this->emotionalState;
    }
    
    /**
     * الحصول على الشخصية الحالية
     */
    public function getCurrentPersona(): array
    {
        return $this->currentPersona;
    }
    
    /**
     * الحصول على تاريخ التكيف
     */
    public function getAdaptationHistory(): array
    {
        return $this->adaptationHistory;
    }
    
    /**
     * تدمير الكائن وحفظ الحالة
     */
    public function __destruct()
    {
        // حفظ حالة الشخصية النهائية
        $this->savePersonalityState();
    }
}

// ==================================================
// نهاية ملف personality/HumanPersona.php
// تم تحديثه وتحسينه بواسطة 21ST Systems في 2025-10-01
// ==================================================