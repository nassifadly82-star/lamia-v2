<?php
declare(strict_types=1);

final class Auth {

  public static function login(string $username, string $password): array|false {
    try {
      $username = trim($username);
      if ($username === '' || $password === '') return false;

      $pdo = DB::pdo();
      $st = $pdo->prepare("SELECT id,username,pass_hash,role,email,active FROM users WHERE username=:u LIMIT 1");
      $st->execute([':u'=>$username]);
      $u = $st->fetch(PDO::FETCH_ASSOC);

      if (!$u) return false;
      if ((int)($u['active'] ?? 0) !== 1) return false;

      if (!password_verify($password, (string)$u['pass_hash'])) return false;

      unset($u['pass_hash']);
      return $u;
    } catch (\Throwable $e) {
      error_log('[Auth::login] '.$e->getMessage());
      return false;
    }
  }

  public static function logout(): void {
    Security::startSession();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
      $p = session_get_cookie_params();
      setcookie(session_name(), '', time()-42000, $p["path"], $p["domain"], $p["secure"]??false, $p["httponly"]??true);
    }
    session_destroy();
  }
}
