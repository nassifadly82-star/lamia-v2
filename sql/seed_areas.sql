INSERT INTO raw_items (source,url,item_type,title,payload,fetched_at) VALUES
('seed','area:new-cairo','area','New Cairo', JSON_OBJECT('country','EG','city','New Cairo'), NOW()),
('seed','area:new-capital','area','New Capital', JSON_OBJECT('country','EG','city','New Administrative Capital'), NOW()),
('seed','area:sheikh-zayed','area','Sheikh Zayed', JSON_OBJECT('country','EG','city','6th of October'), NOW())
ON DUPLICATE KEY UPDATE title=VALUES(title), payload=VALUES(payload), fetched_at=VALUES(fetched_at);
