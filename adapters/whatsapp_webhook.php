<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';

header('Content-Type: application/json; charset=utf-8');

// Verify
if (($_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '') === 'subscribe') {
  $verify = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '';
  if ($verify === VERIFY_TOKEN) {
    echo $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? 'OK';
    exit;
  }
  http_response_code(403); echo json_encode(['error'=>'verify']); exit;
}

// Receive messages
$raw = file_get_contents('php://input'); $data = json_decode($raw,true);
$pdo = DB::pdo();

if (!empty($data['entry'][0]['changes'][0]['value']['messages'])) {
  foreach($data['entry'][0]['changes'][0]['value']['messages'] as $msg){
    $from = $msg['from'] ?? 'unknown';
    $text = $msg['text']['body'] ?? '';
    if ($text!=='') {
      $pdo->prepare("INSERT INTO messages_log(channel,channel_user_id,direction,text,created_at) VALUES('whatsapp',:u,'in',:t,NOW())")
          ->execute([':u'=>$from, ':t'=>$text]);
    }
  }
}
echo json_encode(['ok'=>true]);
