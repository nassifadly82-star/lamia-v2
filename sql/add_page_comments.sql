ALTER TABLE page_comments
  ADD INDEX idx_platform_created (platform, created_at);
