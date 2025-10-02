-- ==================================================
-- ملف: sql/additional_tables.sql
-- الوصف: جداول إضافية لنظام لامايا نصيف المتطور
-- الإصدار: 2.1 - محسّن ومبسّط
-- التاريخ: 2025-10-01
-- المطور: 21ST Systems
-- ==================================================

-- تعيين charset و collation
SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- ==================================================
-- 1. جدول إعدادات حماية المصادر
-- ==================================================
CREATE TABLE IF NOT EXISTS `source_protection_config` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `source_name` VARCHAR(100) NOT NULL UNIQUE COMMENT 'اسم المصدر',
    `base_url` VARCHAR(255) NOT NULL COMMENT 'الرابط الأساسي',
    `max_requests_per_minute` INT UNSIGNED DEFAULT 60 COMMENT 'الحد الأقصى للطلبات في الدقيقة',
    `max_requests_per_hour` INT UNSIGNED DEFAULT 1000 COMMENT 'الحد الأقصى للطلبات في الساعة',
    `max_requests_per_day` INT UNSIGNED DEFAULT 10000 COMMENT 'الحد الأقصى للطلبات في اليوم',
    `delay_between_requests` INT UNSIGNED DEFAULT 1000 COMMENT 'التأخير بين الطلبات (مللي ثانية)',
    `user_agents` JSON COMMENT 'قائمة User Agents المسموحة',
    `proxy_settings` JSON COMMENT 'إعدادات البروكسي',
    `headers` JSON COMMENT 'رؤوس HTTP المطلوبة',
    `rate_limit_strategy` ENUM('linear', 'exponential', 'random') DEFAULT 'linear' COMMENT 'استراتيجية التحكم بالمعدل',
    `respect_robots_txt` BOOLEAN DEFAULT TRUE COMMENT 'احترام ملف robots.txt',
    `follow_redirects` BOOLEAN DEFAULT TRUE COMMENT 'تتبع إعادة التوجيه',
    `timeout` INT UNSIGNED DEFAULT 30 COMMENT 'مهلة الاتصال (ثواني)',
    `retry_attempts` TINYINT UNSIGNED DEFAULT 3 COMMENT 'عدد محاولات الإعادة',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'هل المصدر نشط',
    `last_error` TEXT COMMENT 'آخر خطأ واجهه المصدر',
    `error_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد الأخطاء',
    `success_rate` DECIMAL(5,2) DEFAULT 100.00 COMMENT 'معدل النجاح',
    `avg_response_time` INT UNSIGNED DEFAULT 0 COMMENT 'متوسط وقت الاستجابة (مللي ثانية)',
    `last_successful_scrape` TIMESTAMP NULL COMMENT 'آخر استخراج ناجح',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_source_name` (`source_name`),
    INDEX `idx_is_active` (`is_active`),
    INDEX `idx_success_rate` (`success_rate`),
    INDEX `idx_last_successful_scrape` (`last_successful_scrape`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='إعدادات حماية وإدارة المصادر';

-- ==================================================
-- 2. جدول سجلات المهام المجدولة (Cron)
-- ==================================================
CREATE TABLE IF NOT EXISTS `cron_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_name` VARCHAR(100) NOT NULL COMMENT 'اسم المهمة',
    `job_type` ENUM('scraping', 'analysis', 'cleanup', 'backup', 'notification', 'maintenance') NOT NULL,
    `status` ENUM('running', 'completed', 'failed', 'cancelled', 'pending') NOT NULL DEFAULT 'pending',
    `start_time` TIMESTAMP NULL COMMENT 'وقت بداية التنفيذ',
    `end_time` TIMESTAMP NULL COMMENT 'وقت انتهاء التنفيذ',
    `duration` INT UNSIGNED DEFAULT 0 COMMENT 'مدة التنفيذ (ثواني)',
    `memory_usage` BIGINT UNSIGNED DEFAULT 0 COMMENT 'استخدام الذاكرة (بايت)',
    `cpu_usage` DECIMAL(5,2) DEFAULT 0 COMMENT 'استخدام المعالج (%)',
    `processed_items` INT UNSIGNED DEFAULT 0 COMMENT 'العناصر المعالجة',
    `success_count` INT UNSIGNED DEFAULT 0 COMMENT 'العناصر الناجحة',
    `error_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد الأخطاء',
    `warning_count` INT UNSIGNED DEFAULT 0 COMMENT 'عدد التحذيرات',
    `output` TEXT COMMENT 'مخرجات المهمة (مختصرة)',
    `error_message` TEXT COMMENT 'رسالة الخطأ',
    `parameters` JSON COMMENT 'معاملات تشغيل المهمة',
    `results` JSON COMMENT 'نتائج المهمة',
    `server_info` JSON COMMENT 'معلومات الخادم',
    `next_scheduled_run` TIMESTAMP NULL COMMENT 'الجدولة التالية',
    `pid` INT UNSIGNED DEFAULT NULL COMMENT 'معرف العملية',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_job_name` (`job_name`),
    INDEX `idx_job_type` (`job_type`),
    INDEX `idx_status` (`status`),
    INDEX `idx_start_time` (`start_time`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_next_scheduled_run` (`next_scheduled_run`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='سجلات تنفيذ المهام المجدولة';

-- ==================================================
-- 3. جدول سجل الإشعارات
-- ==================================================
CREATE TABLE IF NOT EXISTS `notification_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `notification_type` ENUM('email', 'sms', 'whatsapp', 'telegram', 'slack', 'push', 'webhook') NOT NULL,
    `recipient` VARCHAR(255) NOT NULL COMMENT 'المستقبل',
    `subject` VARCHAR(500) COMMENT 'عنوان الإشعار',
    `message` TEXT NOT NULL COMMENT 'محتوى الإشعار',
    `template_used` VARCHAR(100) COMMENT 'القالب المستخدم',
    `priority` ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
    `status` ENUM('pending', 'sent', 'delivered', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
    `sent_at` TIMESTAMP NULL COMMENT 'وقت الإرسال',
    `delivered_at` TIMESTAMP NULL COMMENT 'وقت التسليم',
    `read_at` TIMESTAMP NULL COMMENT 'وقت القراءة',
    `attempts` TINYINT UNSIGNED DEFAULT 0 COMMENT 'عدد المحاولات',
    `max_attempts` TINYINT UNSIGNED DEFAULT 3 COMMENT 'الحد الأقصى للمحاولات',
    `error_message` TEXT COMMENT 'رسالة الخطأ',
    `response_data` JSON COMMENT 'بيانات الاستجابة من مقدم الخدمة',
    `metadata` JSON COMMENT 'بيانات إضافية',
    `related_entity_type` VARCHAR(50) COMMENT 'نوع الكيان المرتبط',
    `related_entity_id` BIGINT UNSIGNED COMMENT 'معرف الكيان المرتبط',
    `provider` VARCHAR(50) COMMENT 'مقدم خدمة الإشعار',
    `scheduled_at` TIMESTAMP NULL COMMENT 'وقت الجدولة',
    `expires_at` TIMESTAMP NULL COMMENT 'وقت انتهاء الصلاحية',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX `idx_notification_type` (`notification_type`),
    INDEX `idx_recipient` (`recipient`),
    INDEX `idx_status` (`status`),
    INDEX `idx_priority` (`priority`),
    INDEX `idx_sent_at` (`sent_at`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_related_entity` (`related_entity_type`, `related_entity_id`),
    INDEX `idx_scheduled_at` (`scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='سجل إرسال الإشعارات';

-- ==================================================
-- 4. جدول إعدادات النظام العامة
-- ==================================================
CREATE TABLE IF NOT EXISTS `system_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_group` VARCHAR(50) NOT NULL COMMENT 'مجموعة الإعداد',
    `setting_key` VARCHAR(100) NOT NULL COMMENT 'مفتاح الإعداد',
    `setting_value` TEXT NOT NULL COMMENT 'قيمة الإعداد',
    `setting_type` ENUM('string', 'integer', 'float', 'boolean', 'json', 'array') DEFAULT 'string',
    `description` VARCHAR(255) COMMENT 'وصف الإعداد',
    `is_public` BOOLEAN DEFAULT FALSE COMMENT 'هل يمكن عرضه للعامة',
    `is_encrypted` BOOLEAN DEFAULT FALSE COMMENT 'هل القيمة مشفرة',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_setting` (`setting_group`, `setting_key`),
    INDEX `idx_setting_group` (`setting_group`),
    INDEX `idx_is_public` (`is_public`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='إعدادات النظام العامة';

-- ==================================================
-- 5. جدول إحصائيات شهرية مبسطة
-- ==================================================
CREATE TABLE IF NOT EXISTS `monthly_statistics` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `source` VARCHAR(50) NOT NULL COMMENT 'المصدر',
    `year` SMALLINT UNSIGNED NOT NULL COMMENT 'السنة',
    `month` TINYINT UNSIGNED NOT NULL COMMENT 'الشهر',
    `total_records` INT UNSIGNED DEFAULT 0 COMMENT 'إجمالي السجلات',
    `new_records` INT UNSIGNED DEFAULT 0 COMMENT 'السجلات الجديدة',
    `updated_records` INT UNSIGNED DEFAULT 0 COMMENT 'السجلات المحدثة',
    `deleted_records` INT UNSIGNED DEFAULT 0 COMMENT 'السجلات المحذوفة',
    `avg_price` DECIMAL(15,2) DEFAULT 0 COMMENT 'متوسط السعر',
    `min_price` DECIMAL(15,2) DEFAULT 0 COMMENT 'أقل سعر',
    `max_price` DECIMAL(15,2) DEFAULT 0 COMMENT 'أعلى سعر',
    `total_views` INT UNSIGNED DEFAULT 0 COMMENT 'مجموع المشاهدات',
    `total_inquiries` INT UNSIGNED DEFAULT 0 COMMENT 'مجموع الاستفسارات',
    `statistics_data` JSON COMMENT 'بيانات إحصائية إضافية',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY `uk_monthly_stats` (`source`, `year`, `month`),
    INDEX `idx_year_month` (`year`, `month`),
    INDEX `idx_source` (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='إحصائيات شهرية مبسطة';

-- ==================================================
-- 6. جدول تاريخ الأسعار للعقارات
-- ==================================================
CREATE TABLE IF NOT EXISTS `property_history` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `property_id` BIGINT UNSIGNED NOT NULL COMMENT 'معرف العقار',
    `price` DECIMAL(15,2) NOT NULL COMMENT 'السعر',
    `price_change` DECIMAL(10,2) DEFAULT 0 COMMENT 'التغير في السعر',
    `price_change_percent` DECIMAL(5,2) DEFAULT 0 COMMENT 'نسبة التغير',
    `status` VARCHAR(50) COMMENT 'الحالة',
    `description_changes` TEXT COMMENT 'تغييرات في الوصف',
    `other_changes` JSON COMMENT 'تغييرات أخرى',
    `recorded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'وقت التسجيل',
    
    INDEX `idx_property_id` (`property_id`),
    INDEX `idx_recorded_at` (`recorded_at`),
    INDEX `idx_property_date` (`property_id`, `recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
COMMENT='تاريخ تغييرات أسعار العقارات';

-- ==================================================
-- إدراج البيانات الأساسية
-- ==================================================

-- إدراج إعدادات حماية المصادر الأساسية
INSERT IGNORE INTO `source_protection_config` (
    `source_name`, `base_url`, `max_requests_per_minute`, `max_requests_per_hour`, 
    `max_requests_per_day`, `delay_between_requests`, `user_agents`, `headers`
) VALUES 
('jiran', 'https://www.jiran.com', 30, 500, 5000, 2000,
 '["Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36", "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36"]',
 '{"Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8", "Accept-Language": "ar,en;q=0.5"}'),

('nawy', 'https://www.nawy.com', 40, 600, 6000, 1500,
 '["Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36", "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36"]',
 '{"Accept": "application/json,text/html,*/*", "Accept-Language": "ar,en;q=0.9"}'),

('aqarmap', 'https://aqarmap.com.eg', 50, 800, 8000, 1000,
 '["Mozilla/5.0 (iPhone; CPU iPhone OS 14_7_1 like Mac OS X) AppleWebKit/605.1.15", "Mozilla/5.0 (Android 11; Mobile; rv:92.0) Gecko/92.0"]',
 '{"Accept": "text/html,application/xhtml+xml,*/*", "Accept-Language": "ar-EG,ar;q=0.9,en;q=0.8"}');

-- إدراج إعدادات النظام الأساسية
INSERT IGNORE INTO `system_settings` (
    `setting_group`, `setting_key`, `setting_value`, `setting_type`, `description`
) VALUES 
('chatbot', 'default_language', 'ar', 'string', 'اللغة الافتراضية للشات بوت'),
('chatbot', 'max_conversation_length', '50', 'integer', 'الحد الأقصى لطول المحادثة'),
('chatbot', 'response_timeout', '30', 'integer', 'مهلة الاستجابة بالثواني'),
('chatbot', 'enable_analytics', 'true', 'boolean', 'تفعيل تحليلات المحادثات'),

('scraping', 'global_delay', '1000', 'integer', 'التأخير العام بين الطلبات (مللي ثانية)'),
('scraping', 'max_concurrent_jobs', '5', 'integer', 'الحد الأقصى للمهام المتزامنة'),
('scraping', 'enable_proxy_rotation', 'false', 'boolean', 'تفعيل تدوير البروكسي'),

('notifications', 'email_enabled', 'true', 'boolean', 'تفعيل إشعارات البريد الإلكتروني'),
('notifications', 'whatsapp_enabled', 'false', 'boolean', 'تفعيل إشعارات الواتساب'),
('notifications', 'daily_report_time', '09:00', 'string', 'وقت إرسال التقرير اليومي'),

('performance', 'enable_caching', 'true', 'boolean', 'تفعيل نظام التخزين المؤقت'),
('performance', 'cache_duration', '3600', 'integer', 'مدة التخزين المؤقت بالثواني'),
('performance', 'enable_compression', 'true', 'boolean', 'تفعيل ضغط البيانات');

-- ==================================================
-- إنشاء فهارس إضافية لتحسين الأداء
-- ==================================================

-- فهارس مركبة على جدول cron_logs
CREATE INDEX `idx_cron_logs_job_status` ON `cron_logs` (`job_name`, `status`);
CREATE INDEX `idx_cron_logs_type_date` ON `cron_logs` (`job_type`, `created_at`);

-- فهارس على جدول notification_log
CREATE INDEX `idx_notification_type_status` ON `notification_log` (`notification_type`, `status`);

-- ==================================================
-- إنشاء Views لتسهيل الاستعلامات الشائعة
-- ==================================================

-- View لإحصائيات المصادر اليومية
CREATE OR REPLACE VIEW `source_daily_stats` AS
SELECT 
    spc.source_name,
    DATE(cl.created_at) as date,
    COUNT(cl.id) as total_jobs,
    SUM(CASE WHEN cl.status = 'completed' THEN 1 ELSE 0 END) as successful_jobs,
    SUM(CASE WHEN cl.status = 'failed' THEN 1 ELSE 0 END) as failed_jobs,
    AVG(cl.duration) as avg_duration,
    SUM(cl.processed_items) as total_items_processed
FROM source_protection_config spc
LEFT JOIN cron_logs cl ON cl.job_name LIKE CONCAT('%', spc.source_name, '%')
    AND cl.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
WHERE spc.is_active = TRUE
GROUP BY spc.source_name, DATE(cl.created_at)
ORDER BY date DESC, spc.source_name;

-- View لأداء الإشعارات
CREATE OR REPLACE VIEW `notification_performance` AS
SELECT 
    notification_type,
    DATE(created_at) as date,
    COUNT(*) as total_notifications,
    SUM(CASE WHEN status = 'sent' OR status = 'delivered' THEN 1 ELSE 0 END) as successful,
    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
    AVG(TIMESTAMPDIFF(SECOND, created_at, sent_at)) as avg_send_time
FROM notification_log
WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY notification_type, DATE(created_at)
ORDER BY date DESC, notification_type;

-- ==================================================
-- إجراءات مخزنة مفيدة
-- ==================================================

DELIMITER $$

-- إجراء تنظيف السجلات القديمة
CREATE PROCEDURE IF NOT EXISTS `cleanup_old_logs`(
    IN days_to_keep INT
)
BEGIN
    DECLARE rows_affected INT DEFAULT 0;
    
    -- تنظيف سجلات المهام المجدولة
    DELETE FROM cron_logs 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL days_to_keep DAY)
    AND status IN ('completed', 'failed', 'cancelled');
    
    SET rows_affected = ROW_COUNT();
    
    -- تنظيف سجلات الإشعارات
    DELETE FROM notification_log 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL days_to_keep DAY)
    AND status IN ('sent', 'delivered', 'failed');
    
    SET rows_affected = rows_affected + ROW_COUNT();
    
    SELECT rows_affected as total_cleaned, NOW() as cleaned_at;
END$$

-- إجراء الحصول على إحصائيات المصدر
CREATE PROCEDURE IF NOT EXISTS `get_source_statistics`(
    IN source_name_param VARCHAR(100),
    IN days_back INT
)
BEGIN
    SELECT 
        spc.source_name,
        spc.success_rate,
        spc.avg_response_time,
        spc.last_successful_scrape,
        COUNT(cl.id) as total_jobs,
        SUM(CASE WHEN cl.status = 'completed' THEN 1 ELSE 0 END) as successful_jobs,
        SUM(CASE WHEN cl.status = 'failed' THEN 1 ELSE 0 END) as failed_jobs,
        AVG(cl.duration) as avg_duration,
        SUM(cl.processed_items) as total_items
    FROM source_protection_config spc
    LEFT JOIN cron_logs cl ON cl.job_name LIKE CONCAT('%', spc.source_name, '%')
        AND cl.created_at >= DATE_SUB(NOW(), INTERVAL days_back DAY)
    WHERE spc.source_name = source_name_param
    GROUP BY spc.source_name, spc.success_rate, spc.avg_response_time, spc.last_successful_scrape;
END$$

DELIMITER ;

-- ==================================================
-- Events للتنظيف التلقائي (اختياري)
-- ==================================================

-- تنظيف السجلات القديمة تلقائياً كل يوم
-- يتم تفعيله يدوياً إذا لزم الأمر
/*
CREATE EVENT IF NOT EXISTS `auto_cleanup_logs`
ON SCHEDULE EVERY 1 DAY
STARTS TIMESTAMP(CURRENT_DATE + INTERVAL 1 DAY, '03:00:00')
DO CALL cleanup_old_logs(90);
*/

-- ==================================================
-- نهاية ملف sql/additional_tables.sql
-- تم تحديثه وتبسيطه بواسطة 21ST Systems في 2025-10-01
-- ==================================================