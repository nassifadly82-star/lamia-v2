<?php
declare(strict_types=1);

namespace Scraper;

use PDO;
require_once __DIR__.'/../app/DB.php';
require_once __DIR__.'/common.php';
require_once __DIR__.'/adapters/Nawy.php';
require_once __DIR__.'/adapters/Jiran.php';
require_once __DIR__.'/adapters/Aqarmap.php';

function run_full_scan(bool $returnSummary=false){
  $pdo = \DB::pdo();
  $sum=[];
  $sum[] = Adapters\Nawy::run($pdo);
  $sum[] = Adapters\Jiran::run($pdo);
  $sum[] = Adapters\Aqarmap::run($pdo);
  return $returnSummary ? $sum : true;
}

// للسطر الأوامر (اختياري)
if (php_sapi_name()==='cli') {
  $res = run_full_scan(true);
  echo "Scan done: ".json_encode($res, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;
}
