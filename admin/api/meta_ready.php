<?php
declare(strict_types=1);
$APP = dirname(__DIR__, 3).'/app';
require_once $APP.'/config.php'; require_once $APP.'/DB.php'; require_once $APP.'/Security.php'; require_once $APP.'/Integrations.php';
Security::startSession(); header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['uid'])) { echo json_encode(['ok'=>false]); exit; }
$pdo=DB::pdo(); $uid=(int)($_SESSION['user']['id']??0);

echo json_encode(['ok'=>true,'ready'=>Integrations::isMetaReady($pdo,$uid)]);
