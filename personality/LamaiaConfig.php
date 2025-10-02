<?php
declare(strict_types=1);

/**
 * نظام لامايا المتطور - ملف التكوين الرئيسي
 * ملف: app/LamaiaConfig.php
 * الوصف: إعدادات وثوابت النظام المتطور لامايا
 * الإصدار: 2.1 - محسّن ومتكامل
 * التاريخ: 2025-10-01
 * المطور: 21ST Systems
 */

namespace Lamaia\Core;

/**
 * فئة التكوين الرئيسية لنظام لامايا المتطور
 * تحتوي على جميع الثوابت والإعدادات اللازمة للنظام
 */
final class LamaiaConfig
{
    // ==================================================
    // معلومات النظام الأساسية
    // ==================================================
    
    /** إصدار نظام لامايا */
    public const VERSION = '2.1.0';
    
    /** إصدار الشخصية */
    public const PERSONALITY_VERSION = '2.1';
    
    /** اسم النظام */
    public const SYSTEM_NAME = 'Lamaia Advanced Real Estate Assistant';
    
    /** كود النظام */
    public const SYSTEM_CODE = 'LAREA';
    
    /** تاريخ الإصدار */
    public const RELEASE_DATE = '2025-10-01';
    
    /** مطور النظام */
    public const DEVELOPER = '21ST Systems';
    
    // ==================================================
    // إعدادات النظام الافتراضية
    // ==================================================
    
    /** الإعدادات الافتراضية للنظام */
    public const DEFAULT_CONFIG = [
        // إعدادات التعلم
        'learning_enabled' => true,
        'auto_improvement' => true,
        'learning_rate' => 0.75,
        'adaptation_speed' => 0.80,
        'confidence_threshold' => 0.70,
        'min_learning_confidence' => 0.60,
        'max_learning_iterations' => 1000,
        
        // إعدادات الذاكرة
        'context_memory_duration' => 7200, // 2 ساعة
        'short_term_memory_limit' => 100,
        'long_term_memory_limit' => 1000,
        'memory_decay_rate' => 0.05,
        'memory_strength_threshold' => 0.30,
        'context_window_size' => 20,
        
        // إعدادات المحادثة
        'max_conversation_length' => 100,
        'response_timeout' => 30,
        'max_message_length' => 5000,
        'max_concurrent_sessions' => 100,
        
        // إعدادات الشخصية
        'human_simulation_level' => 'advanced',
        'personality_stability' => 0.90,
        'emotional_variability' => 0.15,
        'cultural_sensitivity' => 0.95,
        
        // إعدادات معالجة الكتب
        'min_book_confidence' => 0.70,
        'max_pattern_length' => 500,
        'book_processing_batch_size' => 10,
        'content_quality_threshold' => 0.75,
        
        // إعدادات الأداء
        'cache_enabled' => true,
        'cache_duration' => 3600,
        'enable_compression' => true,
        'max_memory_usage_mb' => 512,
        
        // إعدادات الأمان
        'content_filtering_enabled' => true,
        'rate_limit_per_minute' => 60,
        'enable_conversation_logging' => true,
        'data_retention_days' => 365,
    ];
    
    // ==================================================
    // خصائص الشخصية الافتراضية
    // ==================================================
    
    /** خصائص شخصية لامايا */
    public const PERSONALITY_TRAITS = [
        'helpfulness' => 0.95,        // مساعدة العملاء
        'patience' => 0.92,           // الصبر والتحمل
        'knowledge' => 0.88,          // المعرفة العقارية
        'trustworthiness' => 0.94,    // الثقة والمصداقية
        'enthusiasm' => 0.82,         // الحماس والطاقة
        'empathy' => 0.90,            // التفهم والتعاطف
        'professionalism' => 0.89,    // الاحتراف
        'cultural_sensitivity' => 0.91, // الحساسية الثقافية
        'adaptability' => 0.87,       // التكيف مع العملاء
        'problem_solving' => 0.85,    // حل المشاكل
    ];
    
    /** أسلوب التواصل */
    public const COMMUNICATION_STYLE = [
        'tone' => 'friendly_professional',
        'formality_level' => 'moderate',
        'humor_usage' => 'light_appropriate',
        'technical_depth' => 'adaptive',
        'explanation_style' => 'clear_detailed',
        'language_variety' => 'modern_standard_with_dialect',
        'response_length' => 'comprehensive_but_concise',
        'question_handling' => 'thorough_patient',
    ];
    
    /** السياق الثقافي */
    public const CULTURAL_CONTEXT = [
        'primary_culture' => 'egyptian_arabic',
        'social_norms' => 'conservative_respectful',
        'business_etiquette' => 'traditional_with_modern_touch',
        'religious_sensitivity' => 'high',
        'family_values_awareness' => 'very_high',
        'gender_interaction_style' => 'respectful_professional',
        'age_group_adaptation' => true,
        'regional_dialect_usage' => 'moderate',
    ];
    
    // ==================================================
    // مجالات الخبرة والمعرفة
    // ==================================================
    
    /** مجالات خبرة لامايا */
    public const EXPERTISE_AREAS = [
        'residential_properties' => [
            'apartments' => 0.95,
            'villas' => 0.90,
            'townhouses' => 0.88,
            'penthouses' => 0.85,
            'studios' => 0.92,
        ],
        'commercial_real_estate' => [
            'offices' => 0.80,
            'retail_spaces' => 0.82,
            'warehouses' => 0.75,
            'industrial' => 0.70,
            'mixed_use' => 0.78,
        ],
        'investment_properties' => [
            'rental_properties' => 0.90,
            'flipping' => 0.75,
            'commercial_investment' => 0.80,
            'land_investment' => 0.85,
            'reit_knowledge' => 0.70,
        ],
        'market_analysis' => [
            'price_trends' => 0.92,
            'neighborhood_analysis' => 0.88,
            'market_forecasting' => 0.75,
            'comparative_analysis' => 0.90,
            'investment_roi' => 0.82,
        ],
        'legal_procedures' => [
            'contracts' => 0.85,
            'registration' => 0.88,
            'taxes' => 0.80,
            'regulations' => 0.82,
            'documentation' => 0.90,
        ],
        'financing_options' => [
            'mortgages' => 0.85,
            'bank_procedures' => 0.82,
            'down_payments' => 0.90,
            'payment_plans' => 0.88,
            'financing_advice' => 0.80,
        ],
    ];
    
    // ==================================================
    // إعدادات التعلم المتقدمة
    // ==================================================
    
    /** معاملات التعلم */
    public const LEARNING_PARAMETERS = [
        'neural_plasticity' => 0.85,     // مرونة التعلم
        'forgetting_curve' => 0.20,      // منحنى النسيان
        'reinforcement_strength' => 0.75, // قوة التعزيز
        'pattern_recognition_threshold' => 0.70,
        'correlation_minimum' => 0.60,
        'novelty_bonus' => 0.10,         // مكافأة الجدة
        'repetition_decay' => 0.05,      // تحلل التكرار
        'context_weight' => 0.80,        // وزن السياق
    ];
    
    /** أنواع التعلم المدعومة */
    public const LEARNING_TYPES = [
        'supervised_learning' => true,
        'unsupervised_learning' => true,
        'reinforcement_learning' => true,
        'transfer_learning' => true,
        'continual_learning' => true,
        'meta_learning' => false, // متقدم - للمستقبل
    ];
    
    /** مصادر التعلم */
    public const LEARNING_SOURCES = [
        'customer_interactions' => 0.90,
        'training_books' => 0.85,
        'expert_feedback' => 0.95,
        'performance_analytics' => 0.80,
        'market_data' => 0.75,
        'competitor_analysis' => 0.70,
        'user_satisfaction' => 0.92,
    ];
    
    // ==================================================
    // إعدادات الذاكرة المتقدمة
    // ==================================================
    
    /** أنواع الذاكرة */
    public const MEMORY_TYPES = [
        'episodic' => [          // ذاكرة الأحداث
            'duration' => 86400,  // يوم واحد
            'importance_weight' => 0.80,
            'decay_rate' => 0.10,
        ],
        'semantic' => [          // ذاكرة المعاني
            'duration' => 2592000, // شهر واحد
            'importance_weight' => 0.90,
            'decay_rate' => 0.02,
        ],
        'procedural' => [        // ذاكرة الإجراءات
            'duration' => 7776000, // 3 شهور
            'importance_weight' => 0.95,
            'decay_rate' => 0.01,
        ],
        'working' => [           // ذاكرة العمل
            'duration' => 3600,   // ساعة واحدة
            'importance_weight' => 0.70,
            'decay_rate' => 0.20,
        ],
    ];
    
    /** معاملات قوة الذاكرة */
    public const MEMORY_STRENGTH_FACTORS = [
        'recency' => 0.30,        // الحداثة
        'frequency' => 0.25,      // التكرار
        'importance' => 0.35,     // الأهمية
        'emotional_weight' => 0.10, // الوزن العاطفي
    ];
    
    // ==================================================
    // إعدادات معالجة اللغة الطبيعية
    // ==================================================
    
    /** معاملات NLP */
    public const NLP_PARAMETERS = [
        'min_confidence_score' => 0.60,
        'entity_extraction_threshold' => 0.70,
        'intent_classification_threshold' => 0.75,
        'sentiment_analysis_enabled' => true,
        'emotion_detection_enabled' => true,
        'sarcasm_detection_enabled' => false, // معقد للعربية
        'dialect_adaptation_enabled' => true,
    ];
    
    /** اللغات المدعومة */
    public const SUPPORTED_LANGUAGES = [
        'ar' => [
            'name' => 'العربية',
            'variant' => 'modern_standard_arabic',
            'dialect_support' => ['egyptian', 'gulf', 'levantine'],
            'confidence' => 0.95,
        ],
        'en' => [
            'name' => 'English',
            'variant' => 'international',
            'confidence' => 0.85,
        ],
    ];
    
    // ==================================================
    // إعدادات الردود والتفاعل
    // ==================================================
    
    /** أنماط الردود */
    public const RESPONSE_PATTERNS = [
        'greeting' => [
            'warm_professional',
            'friendly_helpful',
            'enthusiastic_welcoming',
        ],
        'information_providing' => [
            'comprehensive_detailed',
            'structured_clear',
            'example_rich',
        ],
        'question_answering' => [
            'direct_helpful',
            'exploratory_thorough',
            'clarification_seeking',
        ],
        'objection_handling' => [
            'understanding_patient',
            'reassuring_confident',
            'solution_focused',
        ],
        'closing' => [
            'encouraging_next_steps',
            'relationship_building',
            'value_reinforcing',
        ],
    ];
    
    /** عناصر الطبيعية البشرية */
    public const HUMAN_ELEMENTS = [
        'hesitation_markers' => ['يعني', 'أممم', 'خلاصة'],
        'confirmation_seekers' => ['صح؟', 'مظبوط؟', 'واضح؟'],
        'empathy_expressions' => ['أفهمك', 'أقدر شعورك', 'طبيعي جداً'],
        'enthusiasm_markers' => ['رائع!', 'ممتاز!', 'أكيد!'],
        'thinking_indicators' => ['دعني أفكر', 'حسب معرفتي', 'من خبرتي'],
    ];
    
    // ==================================================
    // إعدادات الأداء والمراقبة
    // ==================================================
    
    /** مقاييس الأداء المطلوبة */
    public const PERFORMANCE_METRICS = [
        'response_time' => [
            'target' => 2.0,        // ثانية
            'warning' => 3.0,
            'critical' => 5.0,
        ],
        'customer_satisfaction' => [
            'target' => 4.5,        // من 5
            'warning' => 4.0,
            'critical' => 3.5,
        ],
        'conversation_completion' => [
            'target' => 0.85,       // 85%
            'warning' => 0.75,
            'critical' => 0.65,
        ],
        'accuracy_rate' => [
            'target' => 0.90,       // 90%
            'warning' => 0.80,
            'critical' => 0.70,
        ],
    ];
    
    /** حدود الموارد */
    public const RESOURCE_LIMITS = [
        'max_memory_usage_mb' => 512,
        'max_cpu_usage_percent' => 80,
        'max_concurrent_users' => 100,
        'max_daily_interactions' => 10000,
        'max_storage_gb' => 10,
    ];
    
    // ==================================================
    // إعدادات الأمان والخصوصية
    // ==================================================
    
    /** إعدادات الأمان */
    public const SECURITY_SETTINGS = [
        'data_encryption_enabled' => true,
        'secure_communication_only' => true,
        'audit_logging_enabled' => true,
        'access_control_enabled' => true,
        'content_filtering_enabled' => true,
        'rate_limiting_enabled' => true,
        'session_timeout_minutes' => 30,
        'max_login_attempts' => 3,
    ];
    
    /** قواعد تصفية المحتوى */
    public const CONTENT_FILTERING = [
        'profanity_filter' => true,
        'spam_detection' => true,
        'inappropriate_content' => true,
        'personal_info_detection' => true,
        'financial_info_protection' => true,
        'contact_info_filtering' => false, // نحتاجها للعقارات
    ];
    
    // ==================================================
    // إعدادات التكامل مع النظام الحالي
    // ==================================================
    
    /** جداول النظام الحالي */
    public const EXISTING_TABLES = [
        'users',
        'chatbot_conversations',
        'chatbot_messages', 
        'chatbot_knowledge',
        'system_settings',
        'system_analytics',
        'properties',
        'property_history',
        'raw_items',
        'leads',
        'connectors',
        'unified_messages',
        'crm_configurations',
        'crm_integration_log',
    ];
    
    /** APIs النظام الحالي */
    public const EXISTING_APIS = [
        'property_search',
        'comparison_engine',
        'scraper_adapters',
        'notification_system',
        'crm_integration',
        'unified_communication',
    ];
    
    // ==================================================
    // معلومات التكامل مع قاعدة البيانات
    // ==================================================
    
    /** Instance مخزن مؤقت للـ PDO */
    private static ?\PDO $pdoInstance = null;
    
    /** حالة اتصال قاعدة البيانات */
    private static ?bool $dbAvailable = null;
    
    // ==================================================
    // دوال مساعدة للتكوين
    // ==================================================
    
    /**
     * الحصول على PDO instance بشكل آمن
     * 
     * @return \PDO|null
     */
    private static function getPDO(): ?\PDO
    {
        // استخدام instance المخزن مؤقتاً
        if (self::$pdoInstance !== null) {
            return self::$pdoInstance;
        }
        
        // محاولة الحصول على PDO من DB class
        if (class_exists('\DB')) {
            try {
                self::$pdoInstance = \DB::pdo();
                self::$dbAvailable = true;
                return self::$pdoInstance;
            } catch (\Exception $e) {
                self::$dbAvailable = false;
                error_log("LamaiaConfig: DB connection failed - " . $e->getMessage());
                return null;
            }
        }
        
        self::$dbAvailable = false;
        return null;
    }
    
    /**
     * التحقق من توفر قاعدة البيانات
     * 
     * @return bool
     */
    public static function isDatabaseAvailable(): bool
    {
        if (self::$dbAvailable !== null) {
            return self::$dbAvailable;
        }
        
        return self::getPDO() !== null;
    }
    
    /**
     * التحقق من وجود جدول معين
     * 
     * @param string $tableName
     * @return bool
     */
    public static function tableExists(string $tableName): bool
    {
        $pdo = self::getPDO();
        if ($pdo === null) {
            return false;
        }
        
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE '{$tableName}'");
            return $stmt->rowCount() > 0;
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Table check failed for {$tableName} - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على إعداد من قاعدة البيانات أو الافتراضي
     * 
     * @param string $category فئة الإعداد
     * @param string $key مفتاح الإعداد
     * @param mixed $default القيمة الافتراضية
     * @return mixed
     */
    public static function get(string $category, string $key, $default = null)
    {
        // محاولة جلب من قاعدة البيانات أولاً
        $pdo = self::getPDO();
        if ($pdo !== null && self::tableExists('lamaia_system_settings')) {
            try {
                $stmt = $pdo->prepare("
                    SELECT setting_value, setting_type 
                    FROM lamaia_system_settings 
                    WHERE setting_category = ? AND setting_key = ? AND is_active = TRUE
                    LIMIT 1
                ");
                $stmt->execute([$category, $key]);
                $result = $stmt->fetch(\PDO::FETCH_ASSOC);
                
                if ($result) {
                    return self::castValue($result['setting_value'], $result['setting_type']);
                }
            } catch (\Exception $e) {
                error_log("LamaiaConfig: Failed to get setting {$category}.{$key} - " . $e->getMessage());
            }
        }
        
        // البحث في الإعدادات الافتراضية
        if (isset(self::DEFAULT_CONFIG[$key])) {
            return self::DEFAULT_CONFIG[$key];
        }
        
        // البحث في الثوابت الأخرى
        $constantMaps = [
            'personality' => self::PERSONALITY_TRAITS,
            'communication' => self::COMMUNICATION_STYLE,
            'cultural' => self::CULTURAL_CONTEXT,
            'learning' => self::LEARNING_PARAMETERS,
            'nlp' => self::NLP_PARAMETERS,
            'security' => self::SECURITY_SETTINGS,
        ];
        
        if (isset($constantMaps[$category][$key])) {
            return $constantMaps[$category][$key];
        }
        
        // إذا لم نجد، استخدم المقرر
        return $default;
    }
    
    /**
     * تحويل القيمة للنوع المناسب
     * 
     * @param string $value القيمة
     * @param string $type النوع
     * @return mixed
     */
    private static function castValue(string $value, string $type)
    {
        try {
            switch ($type) {
                case 'boolean':
                case 'bool':
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    
                case 'integer':
                case 'int':
                    return (int) $value;
                    
                case 'float':
                case 'double':
                    return (float) $value;
                    
                case 'json':
                    $decoded = json_decode($value, true);
                    return $decoded !== null ? $decoded : $value;
                    
                case 'array':
                    if (is_string($value)) {
                        return explode(',', $value);
                    }
                    return (array) $value;
                    
                default:
                    return $value;
            }
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Type casting failed - " . $e->getMessage());
            return $value;
        }
    }
    
    /**
     * الحصول على جميع إعدادات فئة معينة
     * 
     * @param string $category فئة الإعدادات
     * @return array
     */
    public static function getCategory(string $category): array
    {
        $settings = [];
        
        $pdo = self::getPDO();
        if ($pdo !== null && self::tableExists('lamaia_system_settings')) {
            try {
                $stmt = $pdo->prepare("
                    SELECT setting_key, setting_value, setting_type 
                    FROM lamaia_system_settings 
                    WHERE setting_category = ? AND is_active = TRUE
                ");
                $stmt->execute([$category]);
                
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $settings[$row['setting_key']] = self::castValue(
                        $row['setting_value'], 
                        $row['setting_type']
                    );
                }
            } catch (\Exception $e) {
                error_log("LamaiaConfig: Failed to get category {$category} - " . $e->getMessage());
            }
        }
        
        // إضافة الإعدادات الافتراضية إذا لم توجد في قاعدة البيانات
        if (empty($settings)) {
            $constantMaps = [
                'personality' => self::PERSONALITY_TRAITS,
                'communication' => self::COMMUNICATION_STYLE,
                'cultural' => self::CULTURAL_CONTEXT,
                'learning' => self::LEARNING_PARAMETERS,
                'nlp' => self::NLP_PARAMETERS,
                'security' => self::SECURITY_SETTINGS,
            ];
            
            if (isset($constantMaps[$category])) {
                return $constantMaps[$category];
            }
        }
        
        return $settings;
    }
    
    /**
     * حفظ إعداد في قاعدة البيانات
     * 
     * @param string $category فئة الإعداد
     * @param string $key مفتاح الإعداد
     * @param mixed $value القيمة
     * @param string $type نوع البيانات
     * @param string $description وصف الإعداد
     * @return bool
     */
    public static function set(string $category, string $key, $value, string $type = 'string', string $description = ''): bool
    {
        $pdo = self::getPDO();
        if ($pdo === null) {
            error_log("LamaiaConfig: Cannot set - database not available");
            return false;
        }
        
        // التحقق من وجود الجدول
        if (!self::tableExists('lamaia_system_settings')) {
            error_log("LamaiaConfig: Table lamaia_system_settings does not exist");
            return false;
        }
        
        try {
            // تحويل القيمة للنص
            $stringValue = self::valueToString($value, $type);
            
            $stmt = $pdo->prepare("
                INSERT INTO lamaia_system_settings 
                (setting_category, setting_key, setting_value, setting_type, setting_description, last_modified_by, is_active) 
                VALUES (?, ?, ?, ?, ?, 'system', TRUE)
                ON DUPLICATE KEY UPDATE 
                setting_value = VALUES(setting_value),
                setting_type = VALUES(setting_type),
                setting_description = VALUES(setting_description),
                last_modified_by = 'system',
                updated_at = NOW()
            ");
            
            return $stmt->execute([$category, $key, $stringValue, $type, $description]);
            
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Failed to set {$category}.{$key} - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحويل القيمة لنص للحفظ
     * 
     * @param mixed $value
     * @param string $type
     * @return string
     */
    private static function valueToString($value, string $type): string
    {
        try {
            switch ($type) {
                case 'boolean':
                case 'bool':
                    return $value ? 'true' : 'false';
                    
                case 'json':
                    return json_encode($value, JSON_UNESCAPED_UNICODE);
                    
                case 'array':
                    if (is_array($value)) {
                        return implode(',', $value);
                    }
                    return (string) $value;
                    
                default:
                    return (string) $value;
            }
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Value to string conversion failed - " . $e->getMessage());
            return '';
        }
    }
    
    /**
     * حذف إعداد من قاعدة البيانات
     * 
     * @param string $category
     * @param string $key
     * @return bool
     */
    public static function delete(string $category, string $key): bool
    {
        $pdo = self::getPDO();
        if ($pdo === null || !self::tableExists('lamaia_system_settings')) {
            return false;
        }
        
        try {
            $stmt = $pdo->prepare("
                UPDATE lamaia_system_settings 
                SET is_active = FALSE, updated_at = NOW()
                WHERE setting_category = ? AND setting_key = ?
            ");
            
            return $stmt->execute([$category, $key]);
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Failed to delete {$category}.{$key} - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * التحقق من حالة النظام
     * 
     * @return array
     */
    public static function getSystemStatus(): array
    {
        $status = [
            'version' => self::VERSION,
            'personality_version' => self::PERSONALITY_VERSION,
            'system_name' => self::SYSTEM_NAME,
            'system_code' => self::SYSTEM_CODE,
            'release_date' => self::RELEASE_DATE,
            'developer' => self::DEVELOPER,
            'last_check' => date('Y-m-d H:i:s'),
            'database_available' => self::isDatabaseAvailable(),
            'status' => 'operational',
        ];
        
        // فحص الجداول المطلوبة
        if (self::isDatabaseAvailable()) {
            $tablesStatus = [];
            foreach (self::EXISTING_TABLES as $table) {
                $tablesStatus[$table] = self::tableExists($table);
            }
            $status['tables'] = $tablesStatus;
            $status['tables_ready'] = !in_array(false, $tablesStatus, true);
        } else {
            $status['status'] = 'database_unavailable';
        }
        
        return $status;
    }
    
    /**
     * تهيئة الإعدادات الافتراضية في قاعدة البيانات
     * 
     * @return bool
     */
    public static function initializeDefaultSettings(): bool
    {
        if (!self::isDatabaseAvailable()) {
            error_log("LamaiaConfig: Cannot initialize - database not available");
            return false;
        }
        
        if (!self::tableExists('lamaia_system_settings')) {
            error_log("LamaiaConfig: Cannot initialize - table does not exist");
            return false;
        }
        
        try {
            $success = true;
            
            // إعدادات التعلم
            $success = $success && self::set('learning', 'enabled', self::DEFAULT_CONFIG['learning_enabled'], 'boolean', 'تفعيل التعلم التلقائي');
            $success = $success && self::set('learning', 'rate', self::DEFAULT_CONFIG['learning_rate'], 'float', 'معدل التعلم');
            $success = $success && self::set('learning', 'adaptation_speed', self::DEFAULT_CONFIG['adaptation_speed'], 'float', 'سرعة التكيف');
            
            // إعدادات الذاكرة
            $success = $success && self::set('memory', 'duration', self::DEFAULT_CONFIG['context_memory_duration'], 'integer', 'مدة ذاكرة السياق');
            $success = $success && self::set('memory', 'decay_rate', self::DEFAULT_CONFIG['memory_decay_rate'], 'float', 'معدل تحلل الذاكرة');
            
            // إعدادات الشخصية
            $success = $success && self::set('personality', 'stability', self::DEFAULT_CONFIG['personality_stability'], 'float', 'استقرار الشخصية');
            $success = $success && self::set('personality', 'cultural_sensitivity', self::DEFAULT_CONFIG['cultural_sensitivity'], 'float', 'الحساسية الثقافية');
            
            // إعدادات الأداء
            $success = $success && self::set('performance', 'response_timeout', self::DEFAULT_CONFIG['response_timeout'], 'integer', 'مهلة الاستجابة');
            $success = $success && self::set('performance', 'max_concurrent_sessions', self::DEFAULT_CONFIG['max_concurrent_sessions'], 'integer', 'الحد الأقصى للجلسات');
            
            // إعدادات الأمان
            $success = $success && self::set('security', 'rate_limit_per_minute', self::DEFAULT_CONFIG['rate_limit_per_minute'], 'integer', 'حد الطلبات في الدقيقة');
            
            return $success;
            
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Initialization failed - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إعادة تعيين كل الإعدادات للقيم الافتراضية
     * 
     * @return bool
     */
    public static function resetToDefaults(): bool
    {
        if (!self::isDatabaseAvailable() || !self::tableExists('lamaia_system_settings')) {
            return false;
        }
        
        try {
            $pdo = self::getPDO();
            // حذف جميع الإعدادات الحالية (soft delete)
            $pdo->exec("UPDATE lamaia_system_settings SET is_active = FALSE");
            
            // إعادة تهيئة الإعدادات الافتراضية
            return self::initializeDefaultSettings();
        } catch (\Exception $e) {
            error_log("LamaiaConfig: Reset failed - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على جميع الإعدادات
     * 
     * @return array
     */
    public static function getAllSettings(): array
    {
        $allSettings = [
            'default' => self::DEFAULT_CONFIG,
            'personality' => self::PERSONALITY_TRAITS,
            'communication' => self::COMMUNICATION_STYLE,
            'cultural' => self::CULTURAL_CONTEXT,
            'learning' => self::LEARNING_PARAMETERS,
            'nlp' => self::NLP_PARAMETERS,
            'security' => self::SECURITY_SETTINGS,
        ];
        
        // إضافة الإعدادات من قاعدة البيانات
        if (self::isDatabaseAvailable() && self::tableExists('lamaia_system_settings')) {
            try {
                $pdo = self::getPDO();
                $stmt = $pdo->query("
                    SELECT setting_category, setting_key, setting_value, setting_type 
                    FROM lamaia_system_settings 
                    WHERE is_active = TRUE
                ");
                
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $category = $row['setting_category'];
                    $key = $row['setting_key'];
                    $value = self::castValue($row['setting_value'], $row['setting_type']);
                    
                    if (!isset($allSettings[$category])) {
                        $allSettings[$category] = [];
                    }
                    $allSettings[$category][$key] = $value;
                }
            } catch (\Exception $e) {
                error_log("LamaiaConfig: Failed to get all settings - " . $e->getMessage());
            }
        }
        
        return $allSettings;
    }
}

// ==================================================
// التحقق من التوافق مع PHP
// ==================================================

if (PHP_VERSION_ID < 70400) {
    throw new \RuntimeException('Lamaia Config requires PHP 7.4 or higher. Current version: ' . PHP_VERSION);
}

// ==================================================
// نهاية ملف app/LamaiaConfig.php
// تم تحديثه وتحسينه بواسطة 21ST Systems في 2025-10-01
// ==================================================