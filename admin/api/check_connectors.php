<?php
declare(strict_types=1);

$APP = dirname(__DIR__,2).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Integrations.php';
require_once $APP.'/Security.php';

Security::startSessionJSON();
if (empty($_SESSION['uid'])) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'unauth']); exit; }

$uid = (int)($_GET['uid'] ?? ($_SESSION['user']['id'] ?? 0));
if ($uid<=0) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'bad uid']); exit; }

$pdo = DB::pdo();

$metaStatus = Integrations::isMetaReady($pdo,$uid) ? 'connected' : (Integrations::metaMissing($pdo,$uid) ? 'missing' : 'error');
$waStatus   = Integrations::isWhatsAppMetaReady($pdo,$uid) ? 'connected' : (Integrations::waMetaMissing($pdo,$uid) ? 'missing' : 'error');

echo json_encode([
  'ok'=>true,
  'connectors'=>[
    ['name'=>'meta','status'=>$metaStatus],
    ['name'=>'whatsapp_meta','status'=>$waStatus],
  ]
], JSON_UNESCAPED_UNICODE);
