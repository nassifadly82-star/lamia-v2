INSERT INTO users (username, pass_hash, role, email, created_at)
VALUES
('NASSIF', '$2y$10$C235H..PQ5gG9rjS6GPnjeW3VPjWr6QjmBU1y3bq6jKUmfwTYGBNm', 'super', 'Nassif.s.adly@gmail.com', NOW());
-- الهاش أعلاه placeholder، غيّره بهاش لكلمة المرور الفعلية
-- لتوليد الهاش الصحيح: استخدم PHP: password_hash('Simone 2710*', PASSWORD_DEFAULT)
