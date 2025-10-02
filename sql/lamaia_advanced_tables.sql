-- ==================================================
-- ملف: sql/lamaia_advanced_tables.sql
-- الوصف: جداول متقدمة لنظام لامايا نصيف الذكي
-- الإصدار: 2.1 - كامل ومحسّن
-- التاريخ: 2025-10-01
-- المطور: 21ST Systems
-- ==================================================

-- تعيين charset و collation
SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- ==================================================
-- 1. جدول شخصية لامايا المتقدمة
-- ==================================================
CREATE TABLE IF NOT EXISTS `lamaia_personality` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `personality_name` VARCHAR(100) NOT NULL DEFAULT 'لامايا نصيف' COMMENT 'اسم الشخصية',
    `personality_version` VARCHAR(20) NOT NULL DEFAULT '2.1' COMMENT 'إصدار الشخصية',
    `human_persona` JSON COMMENT 'بيانات الشخصية الإنسانية',
    `personality_traits` JSON COMMENT 'سمات الشخصية',
    `communication_style` JSON COMMENT 'أسلوب التواصل',
    `cultural_context` JSON COMMENT 'السياق الثقافي',
    `emotional_state` JSON COMMENT 'الحالة العاطفية',
    `learning_parameters` JSON COMMENT 'معاملات التعلم',
    `memory_configuration` JSON COMMENT 'إعدادات الذاكرة',
    `response_patterns` JSON COMMENT 'أنماط الردود',
    `expertise_areas` JSON COMMENT 'مجالات الخبرة',
    `performance_metrics` JSON COMMENT 'مقاييس الأداء',
    `last_training_session` TIMESTAMP NULL COMMENT 'آخر جلسة تدريب',
    `total_interactions` BIGINT UNSIGNED DEFAULT 0 COMMENT 'إجمالي التفاعلات',
    `success_rate` DECIMAL(5,2) DEFAULT 0.00 COMMENT 'معدل النجاح',
    `customer_satisfaction` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'رضا العملاء',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل الشخصية نشطة',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_is_active` (`is_active`),
    INDEX `idx_success_rate` (`success_rate`),
    INDEX `idx_updated_at` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='شخصية لامايا المتطورة';

-- ==================================================
-- 2. جدول إعدادات نظام لامايا
-- ==================================================
CREATE TABLE IF NOT EXISTS `lamaia_system_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_category` VARCHAR(50) NOT NULL COMMENT 'فئة الإعداد',
    `setting_key` VARCHAR(100) NOT NULL COMMENT 'مفتاح الإعداد',
    `setting_value` TEXT NOT NULL COMMENT 'قيمة الإعداد',
    `setting_type` ENUM('string', 'integer', 'float', 'boolean', 'json', 'array') DEFAULT 'string',
    `setting_description` VARCHAR(255) COMMENT 'وصف الإعداد',
    `default_value` TEXT COMMENT 'القيمة الافتراضية',
    `validation_rules` JSON COMMENT 'قواعد التحقق',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل الإعداد نشط',
    `is_public` BOOLEAN DEFAULT FALSE COMMENT 'هل يمكن عرضه',
    `last_modified_by` VARCHAR(100) DEFAULT 'system' COMMENT 'آخر من عدله',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_setting` (`setting_category`, `setting_key`),
    INDEX `idx_category` (`setting_category`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='إعدادات نظام لامايا';

-- ==================================================
-- 3. جدول معالجة الكتب والمحتوى التعليمي
-- ==================================================
CREATE TABLE IF NOT EXISTS `lamaia_books_knowledge` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `book_title` VARCHAR(255) NOT NULL COMMENT 'عنوان الكتاب',
    `book_author` VARCHAR(255) COMMENT 'مؤلف الكتاب',
    `book_category` VARCHAR(100) NOT NULL COMMENT 'فئة الكتاب',
    `content_type` ENUM('book', 'article', 'manual', 'guide', 'documentation') NOT NULL DEFAULT 'book',
    `original_content` LONGTEXT COMMENT 'المحتوى الأصلي',
    `processed_content` LONGTEXT COMMENT 'المحتوى المعالج',
    `extracted_knowledge` JSON COMMENT 'المعرفة المستخرجة',
    `key_concepts` JSON COMMENT 'المفاهيم الرئيسية',
    `learning_objectives` JSON COMMENT 'أهداف التعلم',
    `practical_applications` JSON COMMENT 'التطبيقات العملية',
    `processing_status` ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `processing_progress` TINYINT UNSIGNED DEFAULT 0 COMMENT 'تقدم المعالجة (0-100)',
    `quality_score` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'درجة جودة المحتوى',
    `relevance_score` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'درجة الصلة بالنظام',
    `complexity_level` TINYINT UNSIGNED DEFAULT 5 COMMENT 'مستوى التعقيد (1-10)',
    `language` VARCHAR(10) DEFAULT 'ar' COMMENT 'لغة المحتوى',
    `word_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد الكلمات',
    `chapter_count` TINYINT UNSIGNED DEFAULT 0 COMMENT 'عدد الفصول',
    `processing_time` INT UNSIGNED DEFAULT 0 COMMENT 'وقت المعالجة (ثانية)',
    `error_log` JSON COMMENT 'سجل الأخطاء',
    `integration_status` ENUM('not_integrated', 'integrating', 'integrated', 'integration_failed') DEFAULT 'not_integrated',
    `uploaded_by` VARCHAR(100) COMMENT 'رافع الكتاب',
    `file_path` VARCHAR(500) COMMENT 'مسار الملف',
    `file_size` BIGINT UNSIGNED DEFAULT 0 COMMENT 'حجم الملف (بايت)',
    `checksum` VARCHAR(64) COMMENT 'المجموع التحققي للملف',
    `is_processed` BOOLEAN DEFAULT FALSE COMMENT 'هل تمت المعالجة',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_book_category` (`book_category`),
    INDEX `idx_content_type` (`content_type`),
    INDEX `idx_processing_status` (`processing_status`),
    INDEX `idx_quality_score` (`quality_score`),
    INDEX `idx_integration_status` (`integration_status`),
    INDEX `idx_is_processed` (`is_processed`),
    FULLTEXT KEY `ft_book_title` (`book_title`),
    FULLTEXT KEY `ft_processed_content` (`processed_content`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='معالجة الكتب والمحتوى التعليمي';

-- ==================================================
-- 4. جدول المصطلحات العقارية ثنائية اللغة
-- ==================================================
CREATE TABLE IF NOT EXISTS `real_estate_terms` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `term_ar` VARCHAR(255) NOT NULL COMMENT 'المصطلح بالعربية',
    `term_en` VARCHAR(255) NOT NULL COMMENT 'المصطلح بالإنجليزية',
    `category` VARCHAR(50) NOT NULL COMMENT 'الفئة',
    `definition_ar` TEXT COMMENT 'التعريف بالعربية',
    `definition_en` TEXT COMMENT 'التعريف بالإنجليزية',
    `usage_examples` JSON COMMENT 'أمثلة الاستخدام',
    `synonyms` JSON COMMENT 'المرادفات',
    `related_terms` JSON COMMENT 'مصطلحات مرتبطة',
    `usage_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد مرات الاستخدام',
    `priority` TINYINT UNSIGNED DEFAULT 3 COMMENT 'الأولوية في الترجمة',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل المصطلح نشط',
    `added_by` VARCHAR(100) COMMENT 'مضيف المصطلح',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_term_ar` (`term_ar`),
    UNIQUE KEY `uk_term_en` (`term_en`),
    INDEX `idx_category` (`category`),
    INDEX `idx_is_active` (`is_active`),
    INDEX `idx_priority` (`priority`),
    INDEX `idx_usage_count` (`usage_count`),
    FULLTEXT KEY `ft_term_ar` (`term_ar`, `definition_ar`),
    FULLTEXT KEY `ft_term_en` (`term_en`, `definition_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول المصطلحات العقارية ثنائية اللغة';

-- ==================================================
-- 5. جدول عناصر المعرفة المستخرجة من الكتب
-- ==================================================
CREATE TABLE IF NOT EXISTS `book_knowledge_items` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `book_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرف الكتاب',
    `knowledge_type` ENUM('concept', 'procedure', 'fact', 'example', 'tip', 'warning') NOT NULL,
    `title` VARCHAR(255) NOT NULL COMMENT 'عنوان المعرفة',
    `content` TEXT NOT NULL COMMENT 'محتوى المعرفة',
    `context` TEXT COMMENT 'السياق',
    `keywords` JSON COMMENT 'الكلمات المفتاحية',
    `related_topics` JSON COMMENT 'المواضيع المرتبطة',
    `confidence_score` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'درجة الثقة',
    `importance_level` TINYINT UNSIGNED DEFAULT 5 COMMENT 'مستوى الأهمية (1-10)',
    `usage_frequency` INT UNSIGNED DEFAULT 0 COMMENT 'تكرار الاستخدام',
    `last_used_at` TIMESTAMP NULL COMMENT 'آخر استخدام',
    `is_verified` BOOLEAN DEFAULT FALSE COMMENT 'هل تم التحقق',
    `verified_by` VARCHAR(100) COMMENT 'من قام بالتحقق',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_book_id` (`book_id`),
    INDEX `idx_knowledge_type` (`knowledge_type`),
    INDEX `idx_confidence_score` (`confidence_score`),
    INDEX `idx_is_verified` (`is_verified`),
    FULLTEXT KEY `ft_content` (`title`, `content`),
    
    CONSTRAINT `fk_book_knowledge_book`
        FOREIGN KEY (`book_id`)
        REFERENCES `lamaia_books_knowledge` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='عناصر المعرفة المستخرجة من الكتب';

-- ==================================================
-- 6. جدول قائمة انتظار الترجمة
-- ==================================================
CREATE TABLE IF NOT EXISTS `translation_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `source_type` ENUM('term', 'content', 'message', 'document') NOT NULL,
    `source_id` BIGINT UNSIGNED COMMENT 'معرف المصدر',
    `source_text` TEXT NOT NULL COMMENT 'النص المصدر',
    `source_language` VARCHAR(10) DEFAULT 'ar' COMMENT 'اللغة المصدر',
    `target_language` VARCHAR(10) DEFAULT 'en' COMMENT 'اللغة المستهدفة',
    `translated_text` TEXT COMMENT 'النص المترجم',
    `translation_method` ENUM('manual', 'automatic', 'hybrid') DEFAULT 'automatic',
    `status` ENUM('pending', 'processing', 'completed', 'failed', 'review') DEFAULT 'pending',
    `priority` TINYINT UNSIGNED DEFAULT 5 COMMENT 'الأولوية (1-10)',
    `quality_score` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'درجة جودة الترجمة',
    `translator_name` VARCHAR(100) COMMENT 'اسم المترجم',
    `review_notes` TEXT COMMENT 'ملاحظات المراجعة',
    `error_message` TEXT COMMENT 'رسالة الخطأ',
    `attempts` TINYINT UNSIGNED DEFAULT 0 COMMENT 'عدد المحاولات',
    `completed_at` TIMESTAMP NULL COMMENT 'وقت الإكمال',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_source_type` (`source_type`),
    INDEX `idx_status` (`status`),
    INDEX `idx_priority` (`priority`),
    INDEX `idx_source_language` (`source_language`),
    INDEX `idx_target_language` (`target_language`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='قائمة انتظار الترجمة';

-- ==================================================
-- 7. جدول تحليل ملفات العملاء
-- ==================================================
CREATE TABLE IF NOT EXISTS `customer_profile_analysis` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_id` VARCHAR(255) NOT NULL COMMENT 'معرف العميل',
    `user_id` BIGINT UNSIGNED COMMENT 'معرف المستخدم في النظام',
    `analysis_data` JSON NOT NULL COMMENT 'بيانات التحليل الكاملة',
    `personality_type` VARCHAR(50) COMMENT 'نوع الشخصية',
    `communication_style` VARCHAR(50) COMMENT 'أسلوب التواصل المفضل',
    `needs_analysis` JSON COMMENT 'تحليل الاحتياجات',
    `preferences` JSON COMMENT 'التفضيلات',
    `budget_range` JSON COMMENT 'نطاق الميزانية',
    `urgency_level` ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    `lead_quality` ENUM('cold', 'warm', 'hot', 'qualified') DEFAULT 'warm',
    `confidence_score` DECIMAL(3,2) DEFAULT 0.00 COMMENT 'درجة الثقة في التحليل',
    `interaction_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد التفاعلات',
    `last_interaction_at` TIMESTAMP NULL COMMENT 'آخر تفاعل',
    `analysis_timestamp` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'وقت التحليل',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_customer_id` (`customer_id`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_personality_type` (`personality_type`),
    INDEX `idx_lead_quality` (`lead_quality`),
    INDEX `idx_confidence_score` (`confidence_score`),
    INDEX `idx_last_interaction` (`last_interaction_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='تحليل ملفات العملاء';

-- ==================================================
-- إدراج البيانات الأساسية
-- ==================================================

-- إدراج شخصية لامايا الافتراضية
INSERT INTO `lamaia_personality` (
    `personality_name`,
    `personality_version`,
    `human_persona`,
    `personality_traits`,
    `communication_style`,
    `cultural_context`,
    `emotional_state`,
    `is_active`
) VALUES (
    'لامايا نصيف',
    '2.1',
    '{"name":"لامايا نصيف","age":28,"role":"مستشارة عقارية","personality_type":"ENFJ","background":"خبيرة في السوق العقاري المصري","education":"بكالوريوس إدارة أعمال، دبلوم عقارات","experience_years":5}',
    '{"helpfulness":0.95,"patience":0.92,"knowledge":0.88,"trustworthiness":0.94,"enthusiasm":0.82,"empathy":0.90,"professionalism":0.89,"cultural_sensitivity":0.91,"adaptability":0.87,"problem_solving":0.85}',
    '{"tone":"friendly_professional","formality_level":"moderate","humor_usage":"light_appropriate","technical_depth":"adaptive","explanation_style":"clear_detailed","language_variety":"modern_standard_with_dialect","response_length":"comprehensive_but_concise"}',
    '{"primary_culture":"egyptian_arabic","social_norms":"conservative_respectful","business_etiquette":"traditional_with_modern_touch","religious_sensitivity":"high","family_values_awareness":"very_high","gender_interaction_style":"respectful_professional"}',
    '{"current_mood":"enthusiastic","energy_level":0.9,"empathy_level":0.9}',
    TRUE
);

-- إدراج المصطلحات العقارية الأساسية
INSERT INTO `real_estate_terms` (
    `term_ar`, `term_en`, `category`, `definition_ar`, `definition_en`, `priority`
) VALUES 
('شقة', 'Apartment', 'property_types', 'وحدة سكنية في مبنى متعدد الطوابق', 'A residential unit in a multi-story building', 10),
('فيلا', 'Villa', 'property_types', 'منزل مستقل بحديقة خاصة', 'An independent house with private garden', 10),
('استوديو', 'Studio', 'property_types', 'وحدة سكنية صغيرة بغرفة واحدة', 'Small residential unit with one room', 8),
('دوبلكس', 'Duplex', 'property_types', 'وحدة سكنية على طابقين', 'A residential unit on two floors', 8),
('بنتهاوس', 'Penthouse', 'property_types', 'شقة فاخرة في الطابق الأخير', 'Luxury apartment on the top floor', 7),

('التجمع الخامس', 'Fifth Settlement', 'locations', 'منطقة سكنية راقية شرق القاهرة', 'Upscale residential area east of Cairo', 10),
('الشيخ زايد', 'Sheikh Zayed', 'locations', 'مدينة جديدة غرب القاهرة', 'New city west of Cairo', 10),
('العاصمة الإدارية', 'New Administrative Capital', 'locations', 'العاصمة الإدارية الجديدة', 'New administrative capital of Egypt', 10),
('مدينة نصر', 'Nasr City', 'locations', 'حي سكني وتجاري شرق القاهرة', 'Residential and commercial district in eastern Cairo', 9),

('عقد بيع', 'Sale Contract', 'legal', 'عقد قانوني لبيع عقار', 'Legal contract for property sale', 10),
('رخصة بناء', 'Building Permit', 'legal', 'تصريح حكومي للبناء', 'Government permit for construction', 9),
('الشهر العقاري', 'Real Estate Registry', 'legal', 'مكتب تسجيل الملكية العقارية', 'Property ownership registration office', 10),
('ضريبة التصرفات', 'Property Transfer Tax', 'legal', 'ضريبة تدفع عند نقل ملكية العقار', 'Tax paid when transferring property ownership', 9),

('تمويل عقاري', 'Mortgage', 'financing', 'قرض لشراء عقار', 'Loan to purchase property', 10),
('مقدم', 'Down Payment', 'financing', 'دفعة أولى عند شراء العقار', 'Initial payment when buying property', 10),
('أقساط', 'Installments', 'financing', 'دفعات متفرقة على فترة زمنية', 'Periodic payments over time', 10),
('فائدة', 'Interest', 'financing', 'تكلفة الاقتراض', 'Cost of borrowing', 9);

-- ==================================================
-- Views مفيدة
-- ==================================================

-- View لإحصائيات معالجة الكتب
CREATE OR REPLACE VIEW `books_processing_stats` AS
SELECT 
    book_category,
    COUNT(*) as total_books,
    SUM(CASE WHEN processing_status = 'completed' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN processing_status = 'processing' THEN 1 ELSE 0 END) as processing,
    SUM(CASE WHEN processing_status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN processing_status = 'failed' THEN 1 ELSE 0 END) as failed,
    AVG(quality_score) as avg_quality,
    AVG(processing_time) as avg_processing_time,
    SUM(word_count) as total_words
FROM lamaia_books_knowledge
GROUP BY book_category;

-- View لأداء الترجمة
CREATE OR REPLACE VIEW `translation_performance` AS
SELECT 
    source_language,
    target_language,
    COUNT(*) as total_translations,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
    AVG(quality_score) as avg_quality,
    AVG(TIMESTAMPDIFF(SECOND, created_at, completed_at)) as avg_time_seconds
FROM translation_queue
WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY source_language, target_language;

-- ==================================================
-- Stored Procedures
-- ==================================================

DELIMITER $$

-- إجراء تحديث إحصائيات الشخصية
CREATE PROCEDURE IF NOT EXISTS `update_personality_stats`()
BEGIN
    DECLARE total_convs BIGINT DEFAULT 0;
    DECLARE avg_satisfaction DECIMAL(3,2) DEFAULT 0.00;
    
    -- حساب إجمالي المحادثات
    SELECT COUNT(*) INTO total_convs
    FROM chatbot_conversations
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    -- حساب متوسط الرضا
    SELECT AVG(satisfaction_rating) INTO avg_satisfaction
    FROM chatbot_conversations
    WHERE satisfaction_rating IS NOT NULL
    AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    -- تحديث جدول الشخصية
    UPDATE lamaia_personality
    SET 
        total_interactions = total_convs,
        customer_satisfaction = COALESCE(avg_satisfaction, 0.00),
        updated_at = NOW()
    WHERE is_active = TRUE;
    
    SELECT total_convs as total_interactions, 
           avg_satisfaction as customer_satisfaction,
           NOW() as updated_at;
END$$

-- إجراء معالجة كتاب
CREATE PROCEDURE IF NOT EXISTS `process_book`(
    IN book_id_param BIGINT
)
BEGIN
    DECLARE book_exists INT DEFAULT 0;
    
    -- التحقق من وجود الكتاب
    SELECT COUNT(*) INTO book_exists
    FROM lamaia_books_knowledge
    WHERE id = book_id_param;
    
    IF book_exists = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Book not found';
    END IF;
    
    -- تحديث حالة المعالجة
    UPDATE lamaia_books_knowledge
    SET 
        processing_status = 'processing',
        processing_progress = 0,
        updated_at = NOW()
    WHERE id = book_id_param;
    
    -- هنا يتم استدعاء منطق المعالجة الفعلي من PHP
    
    SELECT 'Processing started' as status, book_id_param as book_id;
END$$

DELIMITER ;

-- ==================================================
-- Triggers
-- ==================================================

DELIMITER $$

-- Trigger لتحديث عداد استخدام المصطلحات
CREATE TRIGGER IF NOT EXISTS `after_term_usage`
AFTER INSERT ON `chatbot_messages`
FOR EACH ROW
BEGIN
    -- تحديث عداد المصطلحات المستخدمة في الرسالة
    -- هذا مثال بسيط، المنطق الفعلي يكون في PHP
    UPDATE real_estate_terms
    SET usage_count = usage_count + 1,
        updated_at = NOW()
    WHERE term_ar IN (
        SELECT DISTINCT word 
        FROM (
            SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(NEW.message_content, ' ', numbers.n), ' ', -1) word
            FROM (
                SELECT 1 n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5
                UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10
            ) numbers
            WHERE CHAR_LENGTH(NEW.message_content) - CHAR_LENGTH(REPLACE(NEW.message_content, ' ', '')) >= numbers.n - 1
        ) words
    )
    LIMIT 10;
END$$

DELIMITER ;

-- ==================================================
-- نهاية ملف sql/lamaia_advanced_tables.sql
-- تم إكماله وتحسينه بواسطة 21ST Systems في 2025-10-01
-- ==================================================