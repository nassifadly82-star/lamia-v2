-- ==================================================
-- جدول سجلات الأخطاء - Error Logs Table
-- ==================================================
-- ملف: sql/error_logs_table.sql
-- الوصف: جدول متطور لتسجيل جميع أخطاء النظام مع إمكانيات بحث وتحليل متقدمة
-- الإصدار: 2.0
-- التاريخ: 2025
-- المطور: 21ST Systems
-- ==================================================

-- حذف الجدول إذا كان موجوداً (للتطوير فقط)
-- DROP TABLE IF EXISTS `error_logs`;

-- ==================================================
-- إنشاء الجدول الرئيسي
-- ==================================================

CREATE TABLE IF NOT EXISTS `error_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'المعرف الفريد للخطأ',
    
    -- ==================================================
    -- معلومات الخطأ الأساسية
    -- ==================================================
    
    `error_level` ENUM('debug', 'info', 'warning', 'error', 'critical') NOT NULL DEFAULT 'error' 
        COMMENT 'مستوى خطورة الخطأ',
    
    `error_type` ENUM('database', 'system', 'validation', 'api', 'security', 'file', 'network', 'integration', 'unknown') NOT NULL DEFAULT 'unknown' 
        COMMENT 'نوع الخطأ',
    
    `error_message` TEXT NOT NULL 
        COMMENT 'رسالة الخطأ',
    
    `error_code` VARCHAR(50) NULL 
        COMMENT 'كود الخطأ إن وجد',
    
    -- ==================================================
    -- معلومات الملف والموقع
    -- ==================================================
    
    `file_path` VARCHAR(500) NOT NULL 
        COMMENT 'مسار الملف الذي حدث فيه الخطأ',
    
    `line_number` INT UNSIGNED NOT NULL DEFAULT 0 
        COMMENT 'رقم السطر في الملف',
    
    `stack_trace` TEXT NULL 
        COMMENT 'تتبع كامل للخطأ (Stack Trace)',
    
    `context_data` JSON NULL 
        COMMENT 'بيانات السياق الإضافية (JSON)',
    
    -- ==================================================
    -- معلومات المستخدم والجلسة
    -- ==================================================
    
    `user_id` INT UNSIGNED NULL 
        COMMENT 'معرف المستخدم المتأثر',
    
    `session_id` VARCHAR(255) NULL 
        COMMENT 'معرف الجلسة',
    
    -- ==================================================
    -- معلومات الطلب (Request)
    -- ==================================================
    
    `request_url` VARCHAR(1000) NULL 
        COMMENT 'رابط الصفحة التي حدث فيها الخطأ',
    
    `request_method` VARCHAR(10) NULL 
        COMMENT 'نوع الطلب (GET, POST, PUT, DELETE, etc)',
    
    `request_data` TEXT NULL 
        COMMENT 'بيانات الطلب (POST/GET parameters)',
    
    -- ==================================================
    -- معلومات العميل
    -- ==================================================
    
    `ip_address` VARCHAR(45) NULL 
        COMMENT 'عنوان IP للعميل (IPv4 أو IPv6)',
    
    `user_agent` VARCHAR(500) NULL 
        COMMENT 'معرف المتصفح/الجهاز',
    
    `referer` VARCHAR(1000) NULL 
        COMMENT 'الصفحة السابقة',
    
    -- ==================================================
    -- معلومات الخادم
    -- ==================================================
    
    `server_name` VARCHAR(255) NULL 
        COMMENT 'اسم الخادم',
    
    `php_version` VARCHAR(20) NULL 
        COMMENT 'إصدار PHP',
    
    `memory_usage` BIGINT UNSIGNED NULL 
        COMMENT 'استهلاك الذاكرة عند حدوث الخطأ (بايت)',
    
    `peak_memory` BIGINT UNSIGNED NULL 
        COMMENT 'أقصى استهلاك للذاكرة (بايت)',
    
    `execution_time` DECIMAL(10, 4) NULL 
        COMMENT 'وقت التنفيذ حتى حدوث الخطأ (ثانية)',
    
    -- ==================================================
    -- إدارة التكرار
    -- ==================================================
    
    `occurrence_count` INT UNSIGNED NOT NULL DEFAULT 1 
        COMMENT 'عدد مرات حدوث هذا الخطأ',
    
    `first_occurred_at` TIMESTAMP NULL 
        COMMENT 'أول مرة حدث فيها الخطأ',
    
    `last_occurred_at` TIMESTAMP NULL 
        COMMENT 'آخر مرة حدث فيها الخطأ',
    
    -- ==================================================
    -- إدارة الحل والمتابعة
    -- ==================================================
    
    `is_resolved` BOOLEAN NOT NULL DEFAULT FALSE 
        COMMENT 'هل تم حل المشكلة',
    
    `resolved_by` INT UNSIGNED NULL 
        COMMENT 'المستخدم الذي قام بوضع علامة "تم الحل"',
    
    `resolved_at` TIMESTAMP NULL 
        COMMENT 'تاريخ ووقت الحل',
    
    `resolution_notes` TEXT NULL 
        COMMENT 'ملاحظات حول الحل',
    
    `priority` ENUM('low', 'medium', 'high', 'urgent') NULL 
        COMMENT 'أولوية معالجة الخطأ',
    
    `assigned_to` INT UNSIGNED NULL 
        COMMENT 'المطور المسؤول عن حل الخطأ',
    
    -- ==================================================
    -- التصنيف والتجميع
    -- ==================================================
    
    `category` VARCHAR(100) NULL 
        COMMENT 'تصنيف إضافي للخطأ',
    
    `tags` JSON NULL 
        COMMENT 'وسوم للبحث والتصنيف',
    
    `error_hash` VARCHAR(64) NULL 
        COMMENT 'Hash فريد للخطأ (لاكتشاف التكرار)',
    
    -- ==================================================
    -- التنبيهات
    -- ==================================================
    
    `notification_sent` BOOLEAN NOT NULL DEFAULT FALSE 
        COMMENT 'هل تم إرسال تنبيه',
    
    `notification_sent_at` TIMESTAMP NULL 
        COMMENT 'تاريخ إرسال التنبيه',
    
    -- ==================================================
    -- البيانات الوصفية
    -- ==================================================
    
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP 
        COMMENT 'تاريخ التسجيل',
    
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP 
        COMMENT 'تاريخ آخر تحديث',
    
    -- ==================================================
    -- الفهارس (Indexes) لتحسين الأداء
    -- ==================================================
    
    INDEX `idx_error_level` (`error_level`),
    INDEX `idx_error_type` (`error_type`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_session_id` (`session_id`),
    INDEX `idx_ip_address` (`ip_address`),
    INDEX `idx_is_resolved` (`is_resolved`),
    INDEX `idx_priority` (`priority`),
    INDEX `idx_assigned_to` (`assigned_to`),
    INDEX `idx_error_hash` (`error_hash`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_last_occurred_at` (`last_occurred_at`),
    
    -- فهارس مركبة للاستعلامات الشائعة
    INDEX `idx_level_type` (`error_level`, `error_type`),
    INDEX `idx_level_created` (`error_level`, `created_at`),
    INDEX `idx_resolved_created` (`is_resolved`, `created_at`),
    INDEX `idx_user_created` (`user_id`, `created_at`),
    
    -- فهرس النص الكامل للبحث
    FULLTEXT INDEX `ft_error_message` (`error_message`),
    FULLTEXT INDEX `ft_file_path` (`file_path`),
    FULLTEXT INDEX `ft_stack_trace` (`stack_trace`),
    
    -- ==================================================
    -- المفاتيح الأجنبية (Foreign Keys)
    -- ==================================================
    
    CONSTRAINT `fk_error_logs_user` 
        FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE SET NULL 
        ON UPDATE CASCADE,
    
    CONSTRAINT `fk_error_logs_resolved_by` 
        FOREIGN KEY (`resolved_by`) 
        REFERENCES `users` (`id`) 
        ON DELETE SET NULL 
        ON UPDATE CASCADE,
    
    CONSTRAINT `fk_error_logs_assigned_to` 
        FOREIGN KEY (`assigned_to`) 
        REFERENCES `users` (`id`) 
        ON DELETE SET NULL 
        ON UPDATE CASCADE

) ENGINE=InnoDB 
  DEFAULT CHARSET=utf8mb4 
  COLLATE=utf8mb4_unicode_ci 
  COMMENT='جدول سجلات الأخطاء الشامل';

-- ==================================================
-- إنشاء Triggers للتحديث التلقائي
-- ==================================================

-- Trigger لحساب error_hash تلقائياً
DELIMITER $$

CREATE TRIGGER `before_error_logs_insert` 
BEFORE INSERT ON `error_logs`
FOR EACH ROW
BEGIN
    -- حساب Hash فريد بناءً على الرسالة والملف والسطر
    IF NEW.error_hash IS NULL THEN
        SET NEW.error_hash = MD5(CONCAT(
            COALESCE(NEW.error_message, ''),
            COALESCE(NEW.file_path, ''),
            COALESCE(NEW.line_number, 0)
        ));
    END IF;
    
    -- تعيين first_occurred_at إذا لم يكن موجوداً
    IF NEW.first_occurred_at IS NULL THEN
        SET NEW.first_occurred_at = NOW();
    END IF;
    
    -- تعيين last_occurred_at
    IF NEW.last_occurred_at IS NULL THEN
        SET NEW.last_occurred_at = NOW();
    END IF;
    
    -- تحديد الأولوية تلقائياً بناءً على المستوى
    IF NEW.priority IS NULL THEN
        CASE NEW.error_level
            WHEN 'critical' THEN SET NEW.priority = 'urgent';
            WHEN 'error' THEN SET NEW.priority = 'high';
            WHEN 'warning' THEN SET NEW.priority = 'medium';
            ELSE SET NEW.priority = 'low';
        END CASE;
    END IF;
END$$

DELIMITER ;

-- ==================================================
-- إنشاء Views للاستعلامات الشائعة
-- ==================================================

-- View للأخطاء غير المحلولة
CREATE OR REPLACE VIEW `unresolved_errors` AS
SELECT 
    id,
    error_level,
    error_type,
    error_message,
    file_path,
    line_number,
    occurrence_count,
    priority,
    assigned_to,
    first_occurred_at,
    last_occurred_at,
    created_at
FROM error_logs
WHERE is_resolved = FALSE
ORDER BY 
    FIELD(priority, 'urgent', 'high', 'medium', 'low'),
    last_occurred_at DESC;

-- View للأخطاء الحرجة
CREATE OR REPLACE VIEW `critical_errors` AS
SELECT 
    id,
    error_level,
    error_type,
    error_message,
    file_path,
    line_number,
    user_id,
    occurrence_count,
    is_resolved,
    last_occurred_at,
    created_at
FROM error_logs
WHERE error_level = 'critical'
ORDER BY last_occurred_at DESC;

-- View لإحصائيات الأخطاء اليومية
CREATE OR REPLACE VIEW `daily_error_stats` AS
SELECT 
    DATE(created_at) as error_date,
    error_level,
    error_type,
    COUNT(*) as error_count,
    SUM(occurrence_count) as total_occurrences,
    COUNT(DISTINCT user_id) as affected_users,
    COUNT(CASE WHEN is_resolved = TRUE THEN 1 END) as resolved_count,
    COUNT(CASE WHEN is_resolved = FALSE THEN 1 END) as unresolved_count
FROM error_logs
WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE(created_at), error_level, error_type
ORDER BY error_date DESC, error_level;

-- View لأكثر الأخطاء تكراراً
CREATE OR REPLACE VIEW `most_frequent_errors` AS
SELECT 
    error_hash,
    error_level,
    error_type,
    error_message,
    file_path,
    line_number,
    SUM(occurrence_count) as total_occurrences,
    COUNT(*) as unique_instances,
    MAX(last_occurred_at) as last_seen,
    MIN(first_occurred_at) as first_seen,
    COUNT(CASE WHEN is_resolved = FALSE THEN 1 END) as unresolved_instances
FROM error_logs
GROUP BY error_hash, error_level, error_type, error_message, file_path, line_number
HAVING total_occurrences > 1
ORDER BY total_occurrences DESC
LIMIT 100;

-- ==================================================
-- Stored Procedures للعمليات الشائعة
-- ==================================================

-- إجراء لوضع علامة "تم الحل"
DELIMITER $$

CREATE PROCEDURE `mark_error_resolved`(
    IN p_error_id BIGINT UNSIGNED,
    IN p_resolved_by INT UNSIGNED,
    IN p_resolution_notes TEXT
)
BEGIN
    UPDATE error_logs
    SET 
        is_resolved = TRUE,
        resolved_by = p_resolved_by,
        resolved_at = NOW(),
        resolution_notes = p_resolution_notes,
        updated_at = NOW()
    WHERE id = p_error_id;
    
    SELECT ROW_COUNT() as affected_rows;
END$$

-- إجراء لحذف الأخطاء القديمة (تنظيف)
CREATE PROCEDURE `cleanup_old_errors`(
    IN p_days_to_keep INT,
    IN p_keep_critical BOOLEAN
)
BEGIN
    DECLARE deleted_count INT DEFAULT 0;
    
    -- حذف الأخطاء القديمة المحلولة
    DELETE FROM error_logs
    WHERE created_at < DATE_SUB(NOW(), INTERVAL p_days_to_keep DAY)
      AND is_resolved = TRUE
      AND (p_keep_critical = FALSE OR error_level != 'critical');
    
    SET deleted_count = ROW_COUNT();
    
    SELECT deleted_count as deleted_errors;
END$$

-- إجراء لتجميع الأخطاء المتشابهة
CREATE PROCEDURE `consolidate_duplicate_errors`()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_hash VARCHAR(64);
    DECLARE v_total_count INT;
    DECLARE v_first_occurred TIMESTAMP;
    DECLARE v_last_occurred TIMESTAMP;
    
    DECLARE cur CURSOR FOR 
        SELECT 
            error_hash,
            SUM(occurrence_count) as total_count,
            MIN(first_occurred_at) as first_occurred,
            MAX(last_occurred_at) as last_occurred
        FROM error_logs
        GROUP BY error_hash
        HAVING COUNT(*) > 1;
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN cur;
    
    read_loop: LOOP
        FETCH cur INTO v_hash, v_total_count, v_first_occurred, v_last_occurred;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- تحديث أول سجل بالمجموع
        UPDATE error_logs
        SET 
            occurrence_count = v_total_count,
            first_occurred_at = v_first_occurred,
            last_occurred_at = v_last_occurred
        WHERE error_hash = v_hash
        ORDER BY id ASC
        LIMIT 1;
        
        -- حذف السجلات المكررة
        DELETE FROM error_logs
        WHERE error_hash = v_hash
        AND id NOT IN (
            SELECT id FROM (
                SELECT id FROM error_logs 
                WHERE error_hash = v_hash 
                ORDER BY id ASC 
                LIMIT 1
            ) as temp
        );
    END LOOP;
    
    CLOSE cur;
    
    SELECT 'Consolidation completed' as status;
END$$

-- إجراء للحصول على إحصائيات شاملة
CREATE PROCEDURE `get_error_statistics`(
    IN p_start_date DATE,
    IN p_end_date DATE
)
BEGIN
    SELECT 
        COUNT(*) as total_errors,
        SUM(occurrence_count) as total_occurrences,
        COUNT(CASE WHEN error_level = 'critical' THEN 1 END) as critical_count,
        COUNT(CASE WHEN error_level = 'error' THEN 1 END) as error_count,
        COUNT(CASE WHEN error_level = 'warning' THEN 1 END) as warning_count,
        COUNT(CASE WHEN error_level = 'info' THEN 1 END) as info_count,
        COUNT(CASE WHEN error_level = 'debug' THEN 1 END) as debug_count,
        COUNT(CASE WHEN is_resolved = TRUE THEN 1 END) as resolved_count,
        COUNT(CASE WHEN is_resolved = FALSE THEN 1 END) as unresolved_count,
        COUNT(DISTINCT user_id) as affected_users,
        COUNT(DISTINCT error_type) as unique_error_types,
        AVG(occurrence_count) as avg_occurrence_count,
        MAX(occurrence_count) as max_occurrence_count
    FROM error_logs
    WHERE created_at BETWEEN p_start_date AND p_end_date;
END$$

DELIMITER ;

-- ==================================================
-- إدخال بيانات تجريبية (للتطوير فقط)
-- ==================================================

-- INSERT INTO error_logs (
--     error_level, error_type, error_message, file_path, line_number,
--     user_id, ip_address, server_name
-- ) VALUES 
-- ('error', 'database', 'Connection timeout', '/app/DB.php', 45, 1, '127.0.0.1', 'localhost'),
-- ('warning', 'validation', 'Invalid email format', '/app/Helpers.php', 120, 2, '192.168.1.1', 'localhost'),
-- ('critical', 'system', 'Out of memory', '/app/index.php', 10, NULL, '10.0.0.1', 'localhost');

-- ==================================================
-- إنشاء Events للتنظيف التلقائي (اختياري)
-- ==================================================

-- تفعيل Event Scheduler أولاً (يجب تشغيله من المسؤول)
-- SET GLOBAL event_scheduler = ON;

-- Event لحذف الأخطاء القديمة كل أسبوع
-- CREATE EVENT IF NOT EXISTS `weekly_error_cleanup`
-- ON SCHEDULE EVERY 1 WEEK
-- STARTS CURRENT_TIMESTAMP
-- DO
--     CALL cleanup_old_errors(90, TRUE);

-- ==================================================
-- منح الصلاحيات (للاستخدام في بيئة الإنتاج)
-- ==================================================

-- GRANT SELECT, INSERT, UPDATE ON error_logs TO 'app_user'@'localhost';
-- GRANT EXECUTE ON PROCEDURE mark_error_resolved TO 'app_user'@'localhost';
-- GRANT EXECUTE ON PROCEDURE get_error_statistics TO 'app_user'@'localhost';

-- ==================================================
-- ملاحظات التثبيت
-- ==================================================

-- 1. تأكد من وجود جدول users قبل تنفيذ هذا الملف
-- 2. قد تحتاج إلى تعديل Foreign Keys حسب بنية قاعدة البيانات لديك
-- 3. يمكن تعطيل الـ Triggers إذا كنت تفضل الحساب يدوياً
-- 4. الـ Views اختيارية ولكن مفيدة جداً للاستعلامات السريعة
-- 5. Event Scheduler يحتاج صلاحيات SUPER في MySQL

-- ==================================================
-- نهاية الملف
-- تم إنشاؤه بواسطة 21ST Systems
-- ==================================================

SELECT 'Error Logs Table Created Successfully! ✅' as status;