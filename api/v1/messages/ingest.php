<?php
declare(strict_types=1);

// /api/v1/messages/ingest.php
$APP = dirname(__DIR__,3).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== API_KEY) {
  http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Forbidden']); exit;
}
$raw = file_get_contents('php://input'); $j = json_decode($raw,true);
$channel = trim((string)($j['channel'] ?? 'web'));
$uid     = trim((string)($j['channel_user_id'] ?? 'anonymous'));
$text    = trim((string)($j['text'] ?? ''));

if ($text===''){ echo json_encode(['ok'=>false,'error'=>'empty']); exit; }

$pdo = DB::pdo();
$ins = $pdo->prepare("INSERT INTO messages_log(channel,channel_user_id,direction,text,created_at) VALUES(:c,:u,'in',:t,NOW())");
$ins->execute([':c'=>$channel, ':u'=>$uid, ':t'=>$text]);

$reply = 'مفهوم 👍، تم استلام رسالتك.';
$ins2 = $pdo->prepare("INSERT INTO messages_log(channel,channel_user_id,direction,text,created_at) VALUES(:c,:u,'out',:t,NOW())");
$ins2->execute([':c'=>$channel, ':u'=>$uid, ':t'=>$reply]);

echo json_encode(['ok'=>true,'reply'=>$reply], JSON_UNESCAPED_UNICODE);
