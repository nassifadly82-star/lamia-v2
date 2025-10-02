<?php
declare(strict_types=1);

namespace Scraper;

use PDO;

function save_raw(PDO $pdo, string $source, string $url, string $type, array $payload): void {
  $st = $pdo->prepare("INSERT INTO raw_items(source,url,item_type,title,payload,fetched_at) VALUES(:s,:u,:t,:title,:p,NOW())
                       ON DUPLICATE KEY UPDATE payload=VALUES(payload), title=VALUES(title), fetched_at=VALUES(fetched_at)");
  $title = $payload['title'] ?? ($payload['name'] ?? '');
  $st->execute([
    ':s'=>$source, ':u'=>$url, ':t'=>$type,
    ':title'=>$title,
    ':p'=>json_encode($payload, JSON_UNESCAPED_UNICODE)
  ]);
}
