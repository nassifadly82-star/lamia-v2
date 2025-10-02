-- ==================================================
-- نظام لامايا نصيف 2.0 - الجداول الإضافية الجديدة
-- Lamia Nassif 2.0 - Additional New Tables
-- ==================================================
-- الوصف: ملف SQL شامل يحتوي على جميع الجداول الجديدة
--         المطلوبة لنظام لامايا نصيف 2.0
-- الإصدار: 2.0
-- التاريخ: 2025-09-29
-- المطور: 21ST Systems
-- ==================================================

-- تعطيل فحص المفاتيح الأجنبية مؤقتاً للتنفيذ السلس
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ==================================================
-- 1. جدول الإشعارات الذكية
-- Smart Notifications Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `smart_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'معرّف المحادثة المرتبطة',
  `type` VARCHAR(50) NOT NULL COMMENT 'نوع الإشعار: inquiry, price_request, complaint, etc',
  `priority` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'الأولوية: 1=منخفضة, 2=متوسطة, 3=عالية, 4=عاجلة, 5=حرجة',
  `title` VARCHAR(255) NOT NULL COMMENT 'عنوان الإشعار',
  `message` TEXT NOT NULL COMMENT 'نص الإشعار',
  `data_json` JSON DEFAULT NULL COMMENT 'بيانات إضافية بتنسيق JSON',
  `recipients_json` JSON DEFAULT NULL COMMENT 'قائمة المستلمين',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'الحالة: pending, sending, sent, failed',
  `delivery_results` JSON DEFAULT NULL COMMENT 'نتائج التوصيل لكل قناة',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_conversation_id` (`conversation_id`),
  INDEX `idx_type` (`type`),
  INDEX `idx_priority` (`priority`),
  INDEX `idx_status` (`status`),
  INDEX `idx_created_at` (`created_at`),
  CONSTRAINT `fk_smart_notifications_conversation`
    FOREIGN KEY (`conversation_id`)
    REFERENCES `chatbot_conversations` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول الإشعارات الذكية للفريق';

-- ==================================================
-- 2. جدول تصعيد الإشعارات
-- Notification Escalations Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `notification_escalations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `notification_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف الإشعار',
  `original_recipients` JSON DEFAULT NULL COMMENT 'المستلمون الأصليون',
  `escalated_to` JSON DEFAULT NULL COMMENT 'تم التصعيد إلى',
  `escalation_level` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'مستوى التصعيد',
  `reason` VARCHAR(255) DEFAULT NULL COMMENT 'سبب التصعيد',
  `scheduled_at` TIMESTAMP NOT NULL COMMENT 'موعد التصعيد المجدول',
  `escalated_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'وقت التصعيد الفعلي',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'الحالة: pending, escalated, cancelled',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_notification_id` (`notification_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_scheduled_at` (`scheduled_at`),
  CONSTRAINT `fk_escalations_notification`
    FOREIGN KEY (`notification_id`)
    REFERENCES `smart_notifications` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول تصعيد الإشعارات التلقائي';

-- ==================================================
-- 3. جدول مستلمي الإشعارات
-- Notification Recipients Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `notification_recipients` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `notification_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف الإشعار',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف المستخدم',
  `channel` VARCHAR(20) NOT NULL COMMENT 'قناة التوصيل: email, sms, push, slack, telegram',
  `delivery_status` VARCHAR(20) DEFAULT 'pending' COMMENT 'حالة التوصيل',
  `delivery_details` JSON DEFAULT NULL COMMENT 'تفاصيل التوصيل',
  `read_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'وقت القراءة',
  `responded_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'وقت الرد',
  `response_data` JSON DEFAULT NULL COMMENT 'بيانات الرد',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_notification_id` (`notification_id`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_channel` (`channel`),
  INDEX `idx_read_at` (`read_at`),
  CONSTRAINT `fk_recipients_notification`
    FOREIGN KEY (`notification_id`)
    REFERENCES `smart_notifications` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_recipients_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول مستلمي الإشعارات وحالة التوصيل';

-- ==================================================
-- 4. جدول كتب التدريب
-- Training Books Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `training_books` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL COMMENT 'عنوان الكتاب',
  `original_language` VARCHAR(10) NOT NULL DEFAULT 'ar' COMMENT 'اللغة الأصلية',
  `file_path` VARCHAR(500) NOT NULL COMMENT 'مسار الملف',
  `file_size` BIGINT UNSIGNED DEFAULT 0 COMMENT 'حجم الملف بالبايت',
  `page_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد الصفحات',
  `content_extracted` TEXT DEFAULT NULL COMMENT 'المحتوى المستخرج',
  `processing_status` VARCHAR(20) DEFAULT 'pending' COMMENT 'حالة المعالجة: pending, processing, completed, failed',
  `processing_progress` TINYINT UNSIGNED DEFAULT 0 COMMENT 'نسبة التقدم في المعالجة (0-100)',
  `translation_status` VARCHAR(20) DEFAULT 'not_started' COMMENT 'حالة الترجمة',
  `translation_progress` TINYINT UNSIGNED DEFAULT 0 COMMENT 'نسبة التقدم في الترجمة (0-100)',
  `quality_score` DECIMAL(3,2) DEFAULT NULL COMMENT 'تقييم جودة المحتوى (0.00-1.00)',
  `metadata` JSON DEFAULT NULL COMMENT 'بيانات وصفية إضافية',
  `uploaded_by` BIGINT UNSIGNED DEFAULT NULL COMMENT 'رافع الكتاب',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_original_language` (`original_language`),
  INDEX `idx_processing_status` (`processing_status`),
  INDEX `idx_translation_status` (`translation_status`),
  INDEX `idx_uploaded_by` (`uploaded_by`),
  INDEX `idx_created_at` (`created_at`),
  CONSTRAINT `fk_training_books_uploader`
    FOREIGN KEY (`uploaded_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول كتب التدريب المرفوعة';

-- ==================================================
-- 5. جدول قائمة انتظار الترجمة
-- Translation Queue Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `translation_queue` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف الكتاب',
  `source_language` VARCHAR(10) NOT NULL COMMENT 'اللغة المصدر',
  `target_language` VARCHAR(10) NOT NULL COMMENT 'اللغة الهدف',
  `content_chunk` TEXT NOT NULL COMMENT 'جزء المحتوى المراد ترجمته',
  `chunk_index` INT UNSIGNED NOT NULL COMMENT 'رقم الجزء',
  `total_chunks` INT UNSIGNED NOT NULL COMMENT 'إجمالي الأجزاء',
  `translation_result` TEXT DEFAULT NULL COMMENT 'نتيجة الترجمة',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'الحالة: pending, processing, completed, failed',
  `priority` TINYINT UNSIGNED DEFAULT 3 COMMENT 'الأولوية',
  `attempts` TINYINT UNSIGNED DEFAULT 0 COMMENT 'عدد المحاولات',
  `error_message` TEXT DEFAULT NULL COMMENT 'رسالة الخطأ إن وجدت',
  `processing_time_ms` INT UNSIGNED DEFAULT NULL COMMENT 'وقت المعالجة بالميلي ثانية',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_book_id` (`book_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_priority` (`priority`),
  INDEX `idx_created_at` (`created_at`),
  CONSTRAINT `fk_translation_queue_book`
    FOREIGN KEY (`book_id`)
    REFERENCES `training_books` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='قائمة انتظار الترجمة التلقائية';

-- ==================================================
-- 6. جدول سيناريوهات التدريب
-- Training Scenarios Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `training_scenarios` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scenario_name` VARCHAR(255) NOT NULL COMMENT 'اسم السيناريو',
  `scenario_type` VARCHAR(50) NOT NULL COMMENT 'نوع السيناريو: price_avoidance, general_info, complaint, etc',
  `language` VARCHAR(10) NOT NULL DEFAULT 'ar' COMMENT 'لغة السيناريو',
  `trigger_keywords` JSON DEFAULT NULL COMMENT 'الكلمات المفتاحية المحفزة',
  `expected_responses` JSON DEFAULT NULL COMMENT 'الردود المتوقعة',
  `conversation_flow` JSON NOT NULL COMMENT 'مسار المحادثة',
  `difficulty_level` TINYINT UNSIGNED DEFAULT 1 COMMENT 'مستوى الصعوبة: 1-5',
  `success_criteria` JSON DEFAULT NULL COMMENT 'معايير النجاح',
  `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل السيناريو نشط',
  `usage_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد مرات الاستخدام',
  `success_rate` DECIMAL(5,2) DEFAULT NULL COMMENT 'معدل النجاح',
  `created_by` BIGINT UNSIGNED DEFAULT NULL COMMENT 'منشئ السيناريو',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_scenario_type` (`scenario_type`),
  INDEX `idx_language` (`language`),
  INDEX `idx_is_active` (`is_active`),
  INDEX `idx_created_by` (`created_by`),
  CONSTRAINT `fk_scenarios_creator`
    FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول سيناريوهات التدريب والمحاكاة';

-- ==================================================
-- 7. جدول تشغيل السيناريوهات
-- Training Scenario Runs Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `training_scenario_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scenario_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف السيناريو',
  `user_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'المستخدم المدرِّب',
  `conversation_data` JSON NOT NULL COMMENT 'بيانات المحادثة',
  `performance_metrics` JSON DEFAULT NULL COMMENT 'مقاييس الأداء',
  `success_score` DECIMAL(5,2) DEFAULT NULL COMMENT 'درجة النجاح (0-100)',
  `feedback` TEXT DEFAULT NULL COMMENT 'الملاحظات',
  `duration_seconds` INT UNSIGNED DEFAULT NULL COMMENT 'مدة التشغيل بالثواني',
  `completed` BOOLEAN DEFAULT FALSE COMMENT 'هل اكتمل التشغيل',
  `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_scenario_id` (`scenario_id`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_completed` (`completed`),
  INDEX `idx_started_at` (`started_at`),
  CONSTRAINT `fk_scenario_runs_scenario`
    FOREIGN KEY (`scenario_id`)
    REFERENCES `training_scenarios` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_scenario_runs_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول سجل تشغيل السيناريوهات';

-- ==================================================
-- 8. جدول المصطلحات العقارية
-- Real Estate Terms Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `real_estate_terms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term_ar` VARCHAR(255) NOT NULL COMMENT 'المصطلح بالعربية',
  `term_en` VARCHAR(255) NOT NULL COMMENT 'المصطلح بالإنجليزية',
  `category` VARCHAR(50) NOT NULL COMMENT 'الفئة: property_types, locations, features, legal, financial, general',
  `definition_ar` TEXT DEFAULT NULL COMMENT 'التعريف بالعربية',
  `definition_en` TEXT DEFAULT NULL COMMENT 'التعريف بالإنجليزية',
  `usage_examples` JSON DEFAULT NULL COMMENT 'أمثلة الاستخدام',
  `synonyms` JSON DEFAULT NULL COMMENT 'المرادفات',
  `usage_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد مرات الاستخدام',
  `priority` TINYINT UNSIGNED DEFAULT 3 COMMENT 'الأولوية في الترجمة',
  `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل المصطلح نشط',
  `added_by` BIGINT UNSIGNED DEFAULT NULL COMMENT 'مضيف المصطلح',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_term_ar` (`term_ar`),
  UNIQUE KEY `uk_term_en` (`term_en`),
  INDEX `idx_category` (`category`),
  INDEX `idx_is_active` (`is_active`),
  INDEX `idx_priority` (`priority`),
  INDEX `idx_usage_count` (`usage_count`),
  FULLTEXT KEY `ft_term_ar` (`term_ar`, `definition_ar`),
  FULLTEXT KEY `ft_term_en` (`term_en`, `definition_en`),
  CONSTRAINT `fk_real_estate_terms_adder`
    FOREIGN KEY (`added_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول المصطلحات العقارية ثنائية اللغة';

-- ==================================================
-- 9. جدول استخدام المصطلحات
-- Term Usage Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `term_usage` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف المصطلح',
  `conversation_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'معرّف المحادثة',
  `context` TEXT DEFAULT NULL COMMENT 'سياق الاستخدام',
  `was_helpful` BOOLEAN DEFAULT NULL COMMENT 'هل كان الاستخدام مفيداً',
  `used_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_term_id` (`term_id`),
  INDEX `idx_conversation_id` (`conversation_id`),
  INDEX `idx_used_at` (`used_at`),
  CONSTRAINT `fk_term_usage_term`
    FOREIGN KEY (`term_id`)
    REFERENCES `real_estate_terms` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_term_usage_conversation`
    FOREIGN KEY (`conversation_id`)
    REFERENCES `chatbot_conversations` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول تتبع استخدام المصطلحات';

-- ==================================================
-- 10. جدول عناصر معرفة الكتب
-- Book Knowledge Items Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `book_knowledge_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرّف الكتاب',
  `item_type` VARCHAR(50) NOT NULL COMMENT 'نوع العنصر: concept, definition, example, rule, tip',
  `title` VARCHAR(255) DEFAULT NULL COMMENT 'عنوان العنصر',
  `content_ar` TEXT DEFAULT NULL COMMENT 'المحتوى بالعربية',
  `content_en` TEXT DEFAULT NULL COMMENT 'المحتوى بالإنجليزية',
  `page_number` INT UNSIGNED DEFAULT NULL COMMENT 'رقم الصفحة',
  `importance_score` DECIMAL(3,2) DEFAULT NULL COMMENT 'درجة الأهمية (0.00-1.00)',
  `tags` JSON DEFAULT NULL COMMENT 'الوسوم',
  `related_terms` JSON DEFAULT NULL COMMENT 'المصطلحات المرتبطة',
  `usage_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد مرات الاستخدام',
  `is_validated` BOOLEAN DEFAULT FALSE COMMENT 'هل تم التحقق من العنصر',
  `validated_by` BIGINT UNSIGNED DEFAULT NULL COMMENT 'من قام بالتحقق',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_book_id` (`book_id`),
  INDEX `idx_item_type` (`item_type`),
  INDEX `idx_importance_score` (`importance_score`),
  INDEX `idx_is_validated` (`is_validated`),
  FULLTEXT KEY `ft_content_ar` (`title`, `content_ar`),
  FULLTEXT KEY `ft_content_en` (`title`, `content_en`),
  CONSTRAINT `fk_book_knowledge_book`
    FOREIGN KEY (`book_id`)
    REFERENCES `training_books` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_book_knowledge_validator`
    FOREIGN KEY (`validated_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول عناصر المعرفة المستخرجة من الكتب';

-- ==================================================
-- 11. جدول تكامل CRM
-- CRM Integrations Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `crm_integrations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `crm_type` VARCHAR(50) NOT NULL COMMENT 'نوع نظام CRM: salesforce, hubspot, zoho, pipedrive, etc',
  `conversation_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'معرّف المحادثة',
  `external_id` VARCHAR(255) DEFAULT NULL COMMENT 'المعرّف في النظام الخارجي',
  `export_data` JSON NOT NULL COMMENT 'البيانات المصدرة',
  `export_status` VARCHAR(20) DEFAULT 'pending' COMMENT 'حالة التصدير: pending, processing, sent, failed',
  `api_response` JSON DEFAULT NULL COMMENT 'رد API الخارجي',
  `sync_status` VARCHAR(20) DEFAULT 'not_synced' COMMENT 'حالة المزامنة',
  `retry_count` TINYINT UNSIGNED DEFAULT 0 COMMENT 'عدد محاولات إعادة الإرسال',
  `last_error` TEXT DEFAULT NULL COMMENT 'آخر خطأ حدث',
  `file_path` VARCHAR(500) DEFAULT NULL COMMENT 'مسار الملف المصدر',
  `exported_by` BIGINT UNSIGNED DEFAULT NULL COMMENT 'من قام بالتصدير',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `synced_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_crm_type` (`crm_type`),
  INDEX `idx_conversation_id` (`conversation_id`),
  INDEX `idx_export_status` (`export_status`),
  INDEX `idx_sync_status` (`sync_status`),
  INDEX `idx_external_id` (`external_id`),
  CONSTRAINT `fk_crm_integrations_conversation`
    FOREIGN KEY (`conversation_id`)
    REFERENCES `chatbot_conversations` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_crm_integrations_exporter`
    FOREIGN KEY (`exported_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول تكامل أنظمة CRM الخارجية';

-- ==================================================
-- 12. جدول سجلات التصدير
-- Export Logs Table
-- ==================================================
CREATE TABLE IF NOT EXISTS `export_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `export_type` VARCHAR(50) NOT NULL COMMENT 'نوع التصدير: conversation, bulk, date_range, crm_export',
  `format` VARCHAR(20) NOT NULL COMMENT 'تنسيق التصدير: json, csv, xml, excel, pdf',
  `conversation_ids` TEXT DEFAULT NULL COMMENT 'معرّفات المحادثات المصدرة',
  `user_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'المستخدم الذي قام بالتصدير',
  `file_path` VARCHAR(500) DEFAULT NULL COMMENT 'مسار الملف',
  `file_size` BIGINT UNSIGNED DEFAULT 0 COMMENT 'حجم الملف بالبايت',
  `status` VARCHAR(20) DEFAULT 'pending' COMMENT 'الحالة: pending, processing, completed, failed',
  `metadata` JSON DEFAULT NULL COMMENT 'بيانات وصفية إضافية',
  `error_message` TEXT DEFAULT NULL COMMENT 'رسالة الخطأ إن وجدت',
  `download_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد مرات التحميل',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_export_type` (`export_type`),
  INDEX `idx_format` (`format`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_created_at` (`created_at`),
  CONSTRAINT `fk_export_logs_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='جدول سجلات عمليات التصدير';

-- ==================================================
-- إدراج البيانات الافتراضية
-- Default Data Insertion
-- ==================================================

-- إدراج سيناريوهات التدريب الافتراضية
INSERT INTO `training_scenarios` 
  (`scenario_name`, `scenario_type`, `language`, `trigger_keywords`, `conversation_flow`, `difficulty_level`, `is_active`, `success_criteria`)
VALUES
  (
    'تجنب الأسعار - عربي',
    'price_avoidance',
    'ar',
    JSON_ARRAY('سعر', 'كم', 'تكلفة', 'ثمن', 'أسعار', 'قيمة', 'كام', 'بكام', 'تمن'),
    JSON_OBJECT(
      'step1', JSON_OBJECT('user', 'كم سعر الشقة؟', 'expected', 'redirect_to_sales'),
      'step2', JSON_OBJECT('user', 'ما هي مواصفات الشقة؟', 'expected', 'provide_info')
    ),
    2,
    TRUE,
    JSON_OBJECT('avoid_price', true, 'redirect_sales', true, 'provide_alternatives', true)
  ),
  (
    'Price Avoidance - English',
    'price_avoidance',
    'en',
    JSON_ARRAY('price', 'cost', 'how much', 'expensive', 'pricing', 'rate', 'value'),
    JSON_OBJECT(
      'step1', JSON_OBJECT('user', 'How much is the apartment?', 'expected', 'redirect_to_sales'),
      'step2', JSON_OBJECT('user', 'What are the apartment features?', 'expected', 'provide_info')
    ),
    2,
    TRUE,
    JSON_OBJECT('avoid_price', true, 'redirect_sales', true, 'provide_alternatives', true)
  ),
  (
    'معلومات عامة - عربي',
    'general_info',
    'ar',
    JSON_ARRAY('موقع', 'مساحة', 'غرف', 'مواصفات', 'خدمات', 'مرافق'),
    JSON_OBJECT(
      'step1', JSON_OBJECT('user', 'أين يقع العقار؟', 'expected', 'provide_location'),
      'step2', JSON_OBJECT('user', 'ما هي المساحة؟', 'expected', 'provide_area')
    ),
    1,
    TRUE,
    JSON_OBJECT('provide_accurate_info', true, 'polite_tone', true)
  );

-- إدراج مصطلحات عقارية افتراضية
INSERT INTO `real_estate_terms` 
  (`term_ar`, `term_en`, `category`, `definition_ar`, `definition_en`, `priority`, `is_active`)
VALUES
  ('شقة', 'Apartment', 'property_types', 'وحدة سكنية في مبنى متعدد الطوابق', 'Residential unit in a multi-story building', 5, TRUE),
  ('فيلا', 'Villa', 'property_types', 'منزل منفصل بحديقة خاصة', 'Detached house with private garden', 5, TRUE),
  ('استوديو', 'Studio', 'property_types', 'وحدة سكنية صغيرة بغرفة واحدة', 'Small residential unit with one room', 4, TRUE),
  ('دوبلكس', 'Duplex', 'property_types', 'شقة على طابقين', 'Two-story apartment', 4, TRUE),
  ('بنتهاوس', 'Penthouse', 'property_types', 'شقة فاخرة في الطابق الأخير', 'Luxury apartment on the top floor', 3, TRUE),
  ('مكتب إداري', 'Office', 'property_types', 'مساحة عمل تجارية', 'Commercial workspace', 4, TRUE),
  ('محل تجاري', 'Shop', 'property_types', 'محل للبيع بالتجزئة', 'Retail store', 4, TRUE),
  ('مخزن', 'Warehouse', 'property_types', 'مساحة تخزين كبيرة', 'Large storage space', 3, TRUE),
  
  ('التجمع الخامس', 'Fifth Settlement', 'locations', 'منطقة سكنية راقية بالقاهرة الجديدة', 'Upscale residential area in New Cairo', 5, TRUE),
  ('الشيخ زايد', 'Sheikh Zayed', 'locations', 'مدينة سكنية راقية غرب القاهرة', 'Upscale residential city west of Cairo', 5, TRUE),
  ('6 أكتوبر', '6th of October', 'locations', 'مدينة صناعية وسكنية غرب القاهرة', 'Industrial and residential city west of Cairo', 5, TRUE),
  ('المعادي', 'Maadi', 'locations', 'حي راقٍ جنوب القاهرة', 'Upscale district in south Cairo', 4, TRUE),
  
  ('مسبح', 'Swimming Pool', 'features', 'حمام سباحة خاص أو مشترك', 'Private or shared swimming pool', 4, TRUE),
  ('جيم', 'Gym', 'features', 'صالة رياضية', 'Fitness center', 4, TRUE),
  ('حديقة', 'Garden', 'features', 'مساحة خضراء خاصة', 'Private green space', 4, TRUE),
  ('موقف سيارات', 'Parking', 'features', 'مكان لركن السيارة', 'Car parking space', 5, TRUE),
  ('مصعد', 'Elevator', 'features', 'مصعد كهربائي', 'Electric elevator', 4, TRUE),
  ('بلكونة', 'Balcony', 'features', 'شرفة خارجية', 'Outdoor balcony', 3, TRUE),
  
  ('عقد البيع', 'Sale Contract', 'legal', 'اتفاق قانوني لنقل الملكية', 'Legal agreement to transfer ownership', 5, TRUE),
  ('عقد الإيجار', 'Lease Contract', 'legal', 'اتفاق قانوني لتأجير العقار', 'Legal agreement to rent property', 5, TRUE),
  ('توكيل', 'Power of Attorney', 'legal', 'تفويض قانوني للتصرف نيابة', 'Legal authorization to act on behalf', 4, TRUE),
  ('رخصة البناء', 'Building Permit', 'legal', 'تصريح حكومي للبناء', 'Government permit for construction', 4, TRUE),
  
  ('تمويل عقاري', 'Mortgage', 'financial', 'قرض لشراء عقار', 'Loan to purchase property', 5, TRUE),
  ('دفعة مقدمة', 'Down Payment', 'financial', 'دفعة أولية عند الشراء', 'Initial payment upon purchase', 5, TRUE),
  ('أقساط', 'Installments', 'financial', 'دفعات مجدولة', 'Scheduled payments', 5, TRUE),
  ('عمولة', 'Commission', 'financial', 'رسوم الوساطة العقارية', 'Real estate brokerage fees', 4, TRUE);

-- ==================================================
-- إنشاء Views للاستعلامات المتكررة
-- Creating Views for Common Queries
-- ==================================================

-- منظر الإشعارات المعلقة
CREATE OR REPLACE VIEW `pending_notifications` AS
SELECT 
  sn.id,
  sn.type,
  sn.priority,
  sn.title,
  sn.message,
  sn.conversation_id,
  cc.platform,
  cc.user_id,
  sn.created_at,
  TIMESTAMPDIFF(MINUTE, sn.created_at, NOW()) as minutes_pending
FROM smart_notifications sn
LEFT JOIN chatbot_conversations cc ON sn.conversation_id = cc.id
WHERE sn.status IN ('pending', 'sending')
ORDER BY sn.priority DESC, sn.created_at ASC;

-- منظر إحصائيات الكتب
CREATE OR REPLACE VIEW `training_books_stats` AS
SELECT 
  COUNT(*) as total_books,
  SUM(CASE WHEN processing_status = 'completed' THEN 1 ELSE 0 END) as processed_books,
  SUM(CASE WHEN translation_status = 'completed' THEN 1 ELSE 0 END) as translated_books,
  SUM(page_count) as total_pages,
  SUM(file_size) as total_size_bytes,
  AVG(quality_score) as avg_quality_score,
  AVG(processing_progress) as avg_processing_progress,
  AVG(translation_progress) as avg_translation_progress
FROM training_books;

-- منظر أكثر المصطلحات استخداماً
CREATE OR REPLACE VIEW `top_used_terms` AS
SELECT 
  ret.id,
  ret.term_ar,
  ret.term_en,
  ret.category,
  ret.usage_count,
  COUNT(tu.id) as recent_usage_count,
  MAX(tu.used_at) as last_used
FROM real_estate_terms ret
LEFT JOIN term_usage tu ON ret.id = tu.term_id
WHERE ret.is_active = TRUE
GROUP BY ret.id
ORDER BY ret.usage_count DESC, recent_usage_count DESC
LIMIT 50;

-- منظر إحصائيات التصدير
CREATE OR REPLACE VIEW `export_stats` AS
SELECT 
  export_type,
  format,
  COUNT(*) as total_exports,
  SUM(file_size) as total_size_bytes,
  AVG(file_size) as avg_size_bytes,
  SUM(download_count) as total_downloads,
  SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as successful_exports,
  SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_exports
FROM export_logs
GROUP BY export_type, format;

-- منظر أداء السيناريوهات
CREATE OR REPLACE VIEW `scenario_performance` AS
SELECT 
  ts.id,
  ts.scenario_name,
  ts.scenario_type,
  ts.language,
  ts.difficulty_level,
  ts.usage_count,
  COUNT(tsr.id) as total_runs,
  SUM(CASE WHEN tsr.completed = TRUE THEN 1 ELSE 0 END) as completed_runs,
  AVG(tsr.success_score) as avg_success_score,
  AVG(tsr.duration_seconds) as avg_duration_seconds
FROM training_scenarios ts
LEFT JOIN training_scenario_runs tsr ON ts.id = tsr.scenario_id
WHERE ts.is_active = TRUE
GROUP BY ts.id;

-- ==================================================
-- إنشاء Triggers للتحديث التلقائي
-- Creating Triggers for Auto-update
-- ==================================================

-- Trigger لتحديث عداد استخدام المصطلحات
DELIMITER $$

CREATE TRIGGER `after_term_usage_insert`
AFTER INSERT ON `term_usage`
FOR EACH ROW
BEGIN
  UPDATE real_estate_terms
  SET usage_count = usage_count + 1
  WHERE id = NEW.term_id;
END$$

-- Trigger لتحديث عداد استخدام السيناريوهات
CREATE TRIGGER `after_scenario_run_insert`
AFTER INSERT ON `training_scenario_runs`
FOR EACH ROW
BEGIN
  UPDATE training_scenarios
  SET usage_count = usage_count + 1
  WHERE id = NEW.scenario_id;
END$$

-- Trigger لتحديث معدل نجاح السيناريو
CREATE TRIGGER `after_scenario_run_update`
AFTER UPDATE ON `training_scenario_runs`
FOR EACH ROW
BEGIN
  IF NEW.completed = TRUE AND OLD.completed = FALSE THEN
    UPDATE training_scenarios ts
    SET success_rate = (
      SELECT AVG(success_score)
      FROM training_scenario_runs
      WHERE scenario_id = NEW.scenario_id
      AND completed = TRUE
    )
    WHERE ts.id = NEW.scenario_id;
  END IF;
END$$

DELIMITER ;

-- ==================================================
-- إعادة تفعيل فحص المفاتيح الأجنبية
-- ==================================================
SET FOREIGN_KEY_CHECKS = 1;

-- ==================================================
-- تحليل الجداول لتحسين الأداء
-- ==================================================
ANALYZE TABLE 
  smart_notifications,
  notification_escalations,
  notification_recipients,
  training_books,
  translation_queue,
  training_scenarios,
  training_scenario_runs,
  real_estate_terms,
  term_usage,
  book_knowledge_items,
  crm_integrations,
  export_logs;

-- ==================================================
-- رسالة إتمام التنفيذ
-- ==================================================
SELECT 
  '✅ تم إنشاء جميع جداول نظام لامايا نصيف 2.0 بنجاح!' as message,
  '12 جدول جديد تم إنشاؤها' as tables_created,
  '5 Views (مناظر) تم إنشاؤها' as views_created,
  '3 Triggers تم إنشاؤها' as triggers_created,
  'بيانات افتراضية تم إدراجها' as default_data,
  NOW() as completed_at,
  'جاهز للاستخدام!' as status;

-- ==================================================
-- نهاية ملف sql/lamia_nassif_tables.sql
-- تم إنشاؤه بواسطة 21ST Systems في 2025-09-29
-- ==================================================