-- =====================================================
-- 21ST Systems - Task Progress Table
-- =====================================================
-- جدول لتتبع المهام والعمليات الجارية
-- يدعم الاستمرارية والإلغاء وتتبع التقدم
-- =====================================================

CREATE TABLE IF NOT EXISTS `task_progress` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `task_id` VARCHAR(120) NOT NULL UNIQUE,
  `user_id` INT NOT NULL,
  `task_type` VARCHAR(60) NOT NULL DEFAULT 'general',
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `status` ENUM('pending', 'running', 'paused', 'completed', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
  `progress` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `details` VARCHAR(500) NULL,
  `result_message` TEXT NULL,
  `cancellable` TINYINT(1) NOT NULL DEFAULT 1,
  `priority` ENUM('low', 'normal', 'high', 'critical') NOT NULL DEFAULT 'normal',
  
  -- معلومات إضافية كـ JSON
  `metadata` JSON NULL,
  
  -- معلومات الأداء
  `estimated_duration` INT NULL COMMENT 'التوقيت المقدر بالثواني',
  `actual_duration` INT NULL COMMENT 'الوقت الفعلي بالثواني',
  
  -- التواريخ
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `started_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `cancelled_at` DATETIME NULL,
  `expires_at` DATETIME NOT NULL DEFAULT (CURRENT_TIMESTAMP + INTERVAL 2 HOUR),
  
  -- فهارس محسنة
  INDEX `idx_user_status` (`user_id`, `status`),
  INDEX `idx_task_type` (`task_type`),
  INDEX `idx_status_updated` (`status`, `updated_at`),
  INDEX `idx_expires_at` (`expires_at`),
  INDEX `idx_created_at` (`created_at`),
  
  -- ربط مع جدول المستخدمين
  CONSTRAINT `fk_task_progress_user` 
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) 
    ON DELETE CASCADE ON UPDATE CASCADE
    
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci 
  COMMENT='جدول تتبع المهام والعمليات الجارية';

-- =====================================================
-- Triggers للحفاظ على البيانات
-- =====================================================

DELIMITER $

-- Trigger لتحديد وقت البداية الفعلي
CREATE TRIGGER `task_progress_start_time` 
BEFORE UPDATE ON `task_progress`
FOR EACH ROW
BEGIN
    -- إذا تغيرت الحالة إلى 'running' لأول مرة
    IF NEW.status = 'running' AND OLD.status != 'running' AND OLD.started_at IS NULL THEN
        SET NEW.started_at = NOW();
    END IF;
    
    -- إذا اكتملت المهمة
    IF NEW.status IN ('completed', 'failed', 'cancelled') AND OLD.status != NEW.status THEN
        SET NEW.completed_at = NOW();
        
        -- حساب المدة الفعلية
        IF NEW.started_at IS NOT NULL THEN
            SET NEW.actual_duration = TIMESTAMPDIFF(SECOND, NEW.started_at, NOW());
        END IF;
        
        -- إذا تم الإلغاء
        IF NEW.status = 'cancelled' THEN
            SET NEW.cancelled_at = NOW();
        END IF;
    END IF;
END$

DELIMITER ;

-- =====================================================
-- Views مفيدة
-- =====================================================

-- عرض المهام النشطة
CREATE OR REPLACE VIEW `active_tasks_view` AS
SELECT 
    tp.task_id,
    tp.title,
    tp.task_type,
    tp.status,
    tp.progress,
    tp.details,
    tp.priority,
    tp.created_at,
    tp.updated_at,
    u.username,
    u.email,
    TIMESTAMPDIFF(SECOND, tp.created_at, NOW()) as elapsed_seconds,
    CASE 
        WHEN tp.estimated_duration IS NOT NULL AND tp.progress > 0 
        THEN ROUND((tp.estimated_duration * (100 - tp.progress)) / tp.progress)
        ELSE NULL
    END as estimated_remaining_seconds
FROM task_progress tp
INNER JOIN users u ON tp.user_id = u.id
WHERE tp.status IN ('pending', 'running', 'paused')
AND tp.expires_at > NOW()
ORDER BY tp.priority DESC, tp.created_at ASC;

-- إحصائيات المهام
CREATE OR REPLACE VIEW `task_statistics_view` AS
SELECT 
    task_type,
    status,
    COUNT(*) as task_count,
    AVG(progress) as avg_progress,
    AVG(actual_duration) as avg_duration,
    MIN(created_at) as first_task,
    MAX(updated_at) as last_update
FROM task_progress
WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
GROUP BY task_type, status
ORDER BY task_type, status;

-- =====================================================
-- إجراءات مخزنة مفيدة
-- =====================================================

DELIMITER $

-- تنظيف المهام القديمة
CREATE PROCEDURE `CleanupOldTasks`(IN max_age_hours INT DEFAULT 24)
BEGIN
    DECLARE cleaned_count INT DEFAULT 0;
    
    -- حذف المهام المنتهية والقديمة
    DELETE FROM task_progress
    WHERE (
        status IN ('completed', 'failed', 'cancelled') 
        AND completed_at < DATE_SUB(NOW(), INTERVAL max_age_hours HOUR)
    )
    OR expires_at < NOW();
    
    SET cleaned_count = ROW_COUNT();
    
    -- إدخال سجل في جدول النشاطات
    INSERT INTO activity_log (action, resource_type, details, created_at)
    VALUES ('cleanup_tasks', 'task_progress', 
            JSON_OBJECT('cleaned_count', cleaned_count, 'max_age_hours', max_age_hours),
            NOW());
    
    SELECT cleaned_count as tasks_cleaned;
END$

-- إحصائيات سريعة للمهام
CREATE PROCEDURE `GetTaskStats`(IN user_id_param INT DEFAULT NULL)
BEGIN
    SELECT 
        COUNT(*) as total_tasks,
        SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running_tasks,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_tasks,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_tasks,
        AVG(CASE WHEN actual_duration IS NOT NULL THEN actual_duration END) as avg_duration,
        MAX(updated_at) as last_activity
    FROM task_progress
    WHERE (user_id_param IS NULL OR user_id = user_id_param)
    AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY);
END$

DELIMITER ;

-- =====================================================
-- Event للتنظيف التلقائي
-- =====================================================

-- تنظيف المهام القديمة كل 6 ساعات
CREATE EVENT IF NOT EXISTS `cleanup_old_tasks_event`
ON SCHEDULE EVERY 6 HOUR
STARTS CURRENT_TIMESTAMP
DO CALL CleanupOldTasks(24);

-- =====================================================
-- إدراج بيانات تجريبية (اختياري)
-- =====================================================

-- INSERT INTO task_progress (task_id, user_id, task_type, title, status, progress) VALUES
-- ('demo_task_1', 1, 'backup', 'نسخة احتياطية تجريبية', 'completed', 100),
-- ('demo_task_2', 1, 'export', 'تصدير تجريبي', 'running', 45);

-- =====================================================
-- تحسينات الأداء
-- =====================================================

-- فهرس مركب للاستعلامات الشائعة
ALTER TABLE task_progress 
ADD INDEX `idx_user_status_updated` (`user_id`, `status`, `updated_at`);

-- فهرس للمهام القابلة للإلغاء
ALTER TABLE task_progress 
ADD INDEX `idx_cancellable_status` (`cancellable`, `status`);

-- =====================================================
-- ملاحظات للمطورين
-- =====================================================

/*
استخدام الجدول:

1. بدء مهمة جديدة:
   INSERT INTO task_progress (task_id, user_id, task_type, title) 
   VALUES ('my_task_123', 1, 'backup', 'إنشاء نسخة احتياطية');

2. تحديث التقدم:
   UPDATE task_progress 
   SET progress = 50, details = 'معالجة الملفات...', status = 'running'
   WHERE task_id = 'my_task_123';

3. إكمال المهمة:
   UPDATE task_progress 
   SET status = 'completed', progress = 100, result_message = 'تم بنجاح'
   WHERE task_id = 'my_task_123';

4. إلغاء المهمة:
   UPDATE task_progress 
   SET status = 'cancelled', result_message = 'تم الإلغاء بواسطة المستخدم'
   WHERE task_id = 'my_task_123' AND cancellable = 1;

5. الحصول على المهام النشطة:
   SELECT * FROM active_tasks_view WHERE username = 'admin';

6. تنظيف المهام القديمة:
   CALL CleanupOldTasks(48); -- حذف المهام الأقدم من 48 ساعة
*/