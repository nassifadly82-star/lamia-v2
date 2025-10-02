<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/Security.php';
Security::startSession();

$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', time()-42000, $p["path"], $p["domain"], $p["secure"]??false, $p["httponly"]??true);
}
session_destroy();
header('Location: /admin/login.php');
exit;
