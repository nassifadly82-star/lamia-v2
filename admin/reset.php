<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';

Security::startSession();
$pdo = DB::pdo();

$token = (string)($_GET['token'] ?? '');
$msg=''; $err='';

if ($token===''){ $err='رابط غير صالح'; }
else {
  $st=$pdo->prepare("SELECT id,reset_expires FROM users WHERE reset_token=:t LIMIT 1");
  $st->execute([':t'=>$token]);
  $u=$st->fetch(PDO::FETCH_ASSOC);
  if (!$u) { $err='رابط غير صالح'; }
  else {
    $now = new DateTime('now', new DateTimeZone('Africa/Cairo'));
    $exp = new DateTime($u['reset_expires'], new DateTimeZone('Africa/Cairo'));
    if ($now > $exp) { $err='انتهت صلاحية الرابط'; }
    elseif (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
      $p1=(string)($_POST['p1']??''); $p2=(string)($_POST['p2']??'');
      if ($p1==='' || $p1!==$p2) { $err='كلمتا المرور غير متطابقتين'; }
      else {
        $hash=password_hash($p1, PASSWORD_DEFAULT);
        $up=$pdo->prepare("UPDATE users SET pass_hash=:p, reset_token=NULL, reset_expires=NULL WHERE id=:id");
        $up->execute([':p'=>$hash, ':id'=>$u['id']]);
        $msg='تم تحديث كلمة المرور—يمكنك تسجيل الدخول الآن.';
      }
    }
  }
}
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>تعيين كلمة مرور جديدة</title>
<link rel="stylesheet" href="/assets/css/theme.css"></head><body>
<div class="login-wrap"><div class="login-card">
  <h2>تعيين كلمة مرور جديدة</h2>
  <?php if($msg): ?><div class="alert alert-ok"><?= Helpers::e($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-error"><?= Helpers::e($err) ?></div><?php endif; ?>
  <?php if(!$err): ?>
  <form method="post">
    <label>كلمة المرور الجديدة</label>
    <input type="password" name="p1" required>
    <label style="margin-top:8px">تأكيد كلمة المرور</label>
    <input type="password" name="p2" required>
    <button class="btn" style="margin-top:10px">تحديث</button>
  </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:12px"><a href="/admin/login.php">العودة لتسجيل الدخول</a></p>
</div></div>
</body>
</html>
