SET NAMES utf8mb4;
SET time_zone = '+02:00';
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO';

-- جدول المستخدمين مع تحسينات أمنية
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  pass_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin','super') NOT NULL DEFAULT 'user', -- تغيير الافتراضي إلى user
  email VARCHAR(190) NULL,
  active TINYINT(1) NOT NULL DEFAULT 0, -- تغيير الافتراضي إلى غير نشط
  email_verified TINYINT(1) NOT NULL DEFAULT 0,
  failed_login_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  reset_token VARCHAR(64) NULL,
  reset_expires DATETIME NULL,
  email_verify_token VARCHAR(64) NULL,
  email_verify_expires DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  INDEX idx_username (username),
  INDEX idx_email (email),
  INDEX idx_reset_token (reset_token),
  INDEX idx_email_verify_token (email_verify_token),
  INDEX idx_active_role (active, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول الموصلات مع تحسينات
CREATE TABLE IF NOT EXISTS connectors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(64) NOT NULL,
  config_json JSON NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_sync_at DATETIME NULL,
  sync_status ENUM('pending','success','failed') DEFAULT 'pending',
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  UNIQUE KEY uniq_user_name (user_id, name),
  INDEX idx_active (is_active),
  INDEX idx_sync_status (sync_status),
  INDEX idx_last_sync (last_sync_at),
  
  CONSTRAINT fk_conn_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_config_json CHECK (JSON_VALID(config_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول حالة النظام مع تحسينات
CREATE TABLE IF NOT EXISTS system_state (
  k VARCHAR(64) PRIMARY KEY,
  v LONGTEXT NULL,
  category VARCHAR(32) NOT NULL DEFAULT 'general',
  is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  INDEX idx_category (category),
  INDEX idx_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول سجل الرسائل مع تحسينات وpartitioning
CREATE TABLE IF NOT EXISTS messages_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  channel VARCHAR(40) NOT NULL,
  channel_user_id VARCHAR(120) NOT NULL,
  direction ENUM('in','out') NOT NULL,
  message_type ENUM('text','image','video','audio','document','location','contact') NOT NULL DEFAULT 'text',
  text TEXT NULL,
  media_url VARCHAR(500) NULL,
  metadata JSON NULL,
  processed TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  
  INDEX idx_chan_user (channel, channel_user_id),
  INDEX idx_created (created_at),
  INDEX idx_direction (direction),
  INDEX idx_processed (processed),
  INDEX idx_message_type (message_type),
  INDEX idx_channel_created (channel, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
PARTITION BY RANGE (YEAR(created_at)) (
    PARTITION p2024 VALUES LESS THAN (2025),
    PARTITION p2025 VALUES LESS THAN (2026),
    PARTITION p2026 VALUES LESS THAN (2027),
    PARTITION p_future VALUES LESS THAN MAXVALUE
);

-- جدول تعليقات الصفحات مع تحسينات
CREATE TABLE IF NOT EXISTS page_comments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(40) NOT NULL,
  page_id VARCHAR(80) NOT NULL,
  post_id VARCHAR(120) NOT NULL,
  comment_id VARCHAR(120) NOT NULL,
  parent_comment_id VARCHAR(120) NULL, -- للردود
  author_id VARCHAR(120) NULL,
  author_name VARCHAR(190) NULL,
  message TEXT NULL,
  sentiment ENUM('positive','negative','neutral') NULL,
  language_code VARCHAR(5) NULL,
  hidden TINYINT(1) NOT NULL DEFAULT 0,
  flagged TINYINT(1) NOT NULL DEFAULT 0,
  spam_score DECIMAL(3,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  UNIQUE KEY uniq_comment (platform, comment_id),
  INDEX idx_platform_created (platform, created_at),
  INDEX idx_page_post (page_id, post_id),
  INDEX idx_author (author_id),
  INDEX idx_hidden_flagged (hidden, flagged),
  INDEX idx_sentiment (sentiment),
  INDEX idx_spam_score (spam_score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول البيانات الخام مع تحسينات
CREATE TABLE IF NOT EXISTS raw_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  source VARCHAR(40) NOT NULL,
  url VARCHAR(500) NOT NULL,
  item_type VARCHAR(40) NOT NULL,
  title VARCHAR(255) NULL,
  payload JSON NOT NULL,
  hash_signature VARCHAR(64) GENERATED ALWAYS AS (SHA2(CONCAT(source, url), 256)) STORED,
  status ENUM('pending','processed','failed') NOT NULL DEFAULT 'pending',
  process_attempts INT NOT NULL DEFAULT 0,
  last_error TEXT NULL,
  fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  
  UNIQUE KEY uniq_source_url (source, url(255)),
  UNIQUE KEY uniq_hash_signature (hash_signature),
  INDEX idx_source_type (source, item_type),
  INDEX idx_status (status),
  INDEX idx_fetched (fetched_at),
  INDEX idx_processed (processed_at),
  
  CONSTRAINT chk_payload_json CHECK (JSON_VALID(payload))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول العملاء المحتملين (Leads) 
CREATE TABLE IF NOT EXISTS leads (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  source VARCHAR(40) NOT NULL,
  source_id VARCHAR(120) NULL,
  name VARCHAR(190) NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  message TEXT NULL,
  status ENUM('new','contacted','qualified','converted','rejected') NOT NULL DEFAULT 'new',
  priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  assigned_to INT NULL,
  tags JSON NULL,
  custom_fields JSON NULL,
  last_contact_at DATETIME NULL,
  converted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  
  INDEX idx_source (source),
  INDEX idx_status (status),
  INDEX idx_priority (priority),
  INDEX idx_assigned (assigned_to),
  INDEX idx_phone (phone),
  INDEX idx_email (email),
  INDEX idx_created (created_at),
  INDEX idx_last_contact (last_contact_at),
  
  CONSTRAINT fk_leads_assigned FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول سجل النشاطات
CREATE TABLE IF NOT EXISTS activity_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(100) NOT NULL,
  resource_type VARCHAR(50) NULL,
  resource_id VARCHAR(100) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent TEXT NULL,
  details JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  
  INDEX idx_user (user_id),
  INDEX idx_action (action),
  INDEX idx_resource (resource_type, resource_id),
  INDEX idx_created (created_at),
  INDEX idx_ip (ip_address),
  
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
PARTITION BY RANGE (YEAR(created_at)) (
    PARTITION p2024 VALUES LESS THAN (2025),
    PARTITION p2025 VALUES LESS THAN (2026),
    PARTITION p2026 VALUES LESS THAN (2027),
    PARTITION p_future VALUES LESS THAN MAXVALUE
);

-- جدول Rate Limiting
CREATE TABLE IF NOT EXISTS rate_limits (
  id VARCHAR(128) PRIMARY KEY,
  attempts INT NOT NULL DEFAULT 1,
  reset_time TIMESTAMP NOT NULL,
  
  INDEX idx_reset_time (reset_time)
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4;

-- Views مفيدة
CREATE OR REPLACE VIEW active_users AS
SELECT id, username, email, role, last_login_at, created_at
FROM users 
WHERE active = 1;

CREATE OR REPLACE VIEW recent_messages AS
SELECT id, channel, channel_user_id, direction, text, created_at
FROM messages_log 
WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
ORDER BY created_at DESC;

-- Triggers للـ activity logging
DELIMITER $

CREATE TRIGGER users_activity_insert 
AFTER INSERT ON users 
FOR EACH ROW
BEGIN
    INSERT INTO activity_log (user_id, action, resource_type, resource_id, details, created_at)
    VALUES (NEW.id, 'CREATE', 'user', NEW.id, JSON_OBJECT('username', NEW.username, 'role', NEW.role), NOW());
END$

CREATE TRIGGER users_activity_update 
AFTER UPDATE ON users 
FOR EACH ROW
BEGIN
    IF OLD.role != NEW.role OR OLD.active != NEW.active THEN
        INSERT INTO activity_log (user_id, action, resource_type, resource_id, details, created_at)
        VALUES (NEW.id, 'UPDATE', 'user', NEW.id, 
               JSON_OBJECT('old_role', OLD.role, 'new_role', NEW.role, 
                          'old_active', OLD.active, 'new_active', NEW.active), NOW());
    END IF;
END$

DELIMITER ;

-- إجراءات مخزنة مفيدة
DELIMITER $

-- تنظيف البيانات القديمة
CREATE PROCEDURE CleanupOldData()
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- حذف رسائل أقدم من 6 شهور
    DELETE FROM messages_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH);
    
    -- حذف سجل النشاطات أقدم من 3 شهور
    DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 3 MONTH);
    
    -- حذف rate limits منتهية الصلاحية
    DELETE FROM rate_limits WHERE reset_time < NOW();
    
    -- تحديث إحصائيات الجداول
    ANALYZE TABLE messages_log, activity_log, page_comments;
    
    COMMIT;
END$

-- إحصائيات المستخدمين
CREATE PROCEDURE GetUserStats(IN userId INT)
BEGIN
    SELECT 
        (SELECT COUNT(*) FROM messages_log WHERE channel_user_id = userId AND direction = 'in') as messages_received,
        (SELECT COUNT(*) FROM messages_log WHERE channel_user_id = userId AND direction = 'out') as messages_sent,
        (SELECT COUNT(*) FROM leads WHERE assigned_to = userId) as assigned_leads,
        (SELECT COUNT(*) FROM leads WHERE assigned_to = userId AND status = 'converted') as converted_leads,
        (SELECT MAX(created_at) FROM messages_log WHERE channel_user_id = userId) as last_activity;
END$

DELIMITER ;

-- Events للتنظيف التلقائي
CREATE EVENT IF NOT EXISTS cleanup_old_data
ON SCHEDULE EVERY 1 DAY
STARTS TIMESTAMP(CURRENT_DATE + INTERVAL 1 DAY, '02:00:00')
DO CALL CleanupOldData();

-- تحسين الأداء - إضافة composite indexes مهمة
ALTER TABLE messages_log 
ADD INDEX idx_channel_user_created (channel, channel_user_id, created_at),
ADD INDEX idx_direction_created (direction, created_at);

ALTER TABLE leads 
ADD INDEX idx_status_priority (status, priority),
ADD INDEX idx_source_created (source, created_at);

ALTER TABLE connectors
ADD INDEX idx_user_active (user_id, is_active);

-- إعدادات الأداء
SET GLOBAL innodb_buffer_pool_size = 1073741824; -- 1GB إذا كان متاحاً
SET GLOBAL query_cache_size = 67108864; -- 64MB
SET GLOBAL tmp_table_size = 134217728; -- 128MB
SET GLOBAL max_heap_table_size = 134217728; -- 128MB