<?php
ini_set('display_errors',1);
error_reporting(E_ALL);
require_once __DIR__.'/../app/config.php';
require_once __DIR__.'/../app/DB.php';
require_once __DIR__.'/../app/Integrations.php';
echo "DB OK\n";
$pdo = DB::pdo();
$st  = $pdo->query("SHOW TABLES"); var_dump($st->fetchAll(PDO::FETCH_COLUMN));
echo "\nUsers cols:\n";
$st  = $pdo->query("DESCRIBE users"); var_dump($st->fetchAll(PDO::FETCH_ASSOC));
