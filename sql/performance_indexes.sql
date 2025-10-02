-- ==================================================
-- ملف: sql/performance_indexes.sql
-- الوصف: فهارس محسّنة لتحسين الأداء
-- التاريخ: 2025-10-01
-- ==================================================

SET NAMES utf8mb4;

-- فهارس جدول properties
ALTER TABLE `properties` 
ADD INDEX IF NOT EXISTS `idx_source_created` (`source`, `created_at`),
ADD INDEX IF NOT EXISTS `idx_price_area` (`price`, `area`),
ADD INDEX IF NOT EXISTS `idx_location` (`location`(100)),
ADD INDEX IF NOT EXISTS `idx_property_type` (`property_type`);

-- فهارس جدول chatbot_conversations
ALTER TABLE `chatbot_conversations` 
ADD INDEX IF NOT EXISTS `idx_user_started` (`user_id`, `started_at`),
ADD INDEX IF NOT EXISTS `idx_status_created` (`status`, `created_at`),
ADD INDEX IF NOT EXISTS `idx_lead_qualified` (`lead_qualified`, `converted`);

-- فهارس جدول chatbot_messages
ALTER TABLE `chatbot_messages` 
ADD INDEX IF NOT EXISTS `idx_conv_created` (`conversation_id`, `created_at`),
ADD INDEX IF NOT EXISTS `idx_message_type` (`message_type`, `created_at`);

-- فهارس جدول raw_items
ALTER TABLE `raw_items` 
ADD INDEX IF NOT EXISTS `idx_status_fetched` (`status`, `fetched_at`);

-- فهارس جدول leads
ALTER TABLE `leads` 
ADD INDEX IF NOT EXISTS `idx_status_priority` (`status`, `priority`),
ADD INDEX IF NOT EXISTS `idx_assigned_created` (`assigned_to`, `created_at`);

-- فهارس جدول users
ALTER TABLE `users` 
ADD INDEX IF NOT EXISTS `idx_role_active` (`role`, `active`);

-- فهارس مركبة للاستعلامات المعقدة
ALTER TABLE `properties`
ADD INDEX IF NOT EXISTS `idx_search_composite` (`source`, `property_type`, `price`, `created_at`);

ALTER TABLE `chatbot_conversations`
ADD INDEX IF NOT EXISTS `idx_analytics_composite` (`status`, `lead_qualified`, `started_at`);