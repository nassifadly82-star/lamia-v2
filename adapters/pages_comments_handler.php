<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = DB::pdo();

$action = $_POST['action'] ?? '';
$id = (int)($_POST['id'] ?? 0);
if ($id<=0) { echo json_encode(['ok'=>false,'error'=>'bad id']); exit; }

if ($action==='hide') {
  $pdo->prepare("UPDATE page_comments SET hidden=1 WHERE id=:id")->execute([':id'=>$id]);
  echo json_encode(['ok'=>true]); exit;
}
if ($action==='flag') {
  $pdo->prepare("UPDATE page_comments SET flagged=1 WHERE id=:id")->execute([':id'=>$id]);
  echo json_encode(['ok'=>true]); exit;
}
echo json_encode(['ok'=>false,'error'=>'unknown action']);
