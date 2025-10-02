<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';

Security::startSession();
$pdo = DB::pdo();

$msg=''; $err='';
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
  $u = Security::sanitizeUsername((string)($_POST['username'] ?? ''));
  if ($u===''){ $err='أدخل اسم المستخدم'; }
  else {
    $st=$pdo->prepare("SELECT id,email FROM users WHERE username=:u LIMIT 1");
    $st->execute([':u'=>$u]);
    $user=$st->fetch(PDO::FETCH_ASSOC);
    if (!$user){ $err='المستخدم غير موجود'; }
    else {
      $token = bin2hex(random_bytes(16));
      $exp   = (new DateTime('+5 minutes', new DateTimeZone('Africa/Cairo')))->format('Y-m-d H:i:s');
      $up=$pdo->prepare("UPDATE users SET reset_token=:t, reset_expires=:e WHERE id=:id");
      $up->execute([':t'=>$token, ':e'=>$exp, ':id'=>$user['id']]);
      // في الإنتاج: أرسل لينك على الإيميل. حاليًا نعرضه كعرض تجريبي:
      $link = (isset($_SERVER['HTTPS'])?'https':'http').'://'.$_SERVER['HTTP_HOST'].'/admin/reset.php?token='.$token;
      $msg = 'تم إنشاء رابط إعادة التعيين (صالح 5 دقائق): '.$link;
    }
  }
}
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>إعادة كلمة المرور</title>
<link rel="stylesheet" href="/assets/css/theme.css"></head><body>
<div class="login-wrap"><div class="login-card">
  <h2>نسيت كلمة المرور</h2>
  <?php if($msg): ?><div class="alert alert-ok"><?= Helpers::e($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-error"><?= Helpers::e($err) ?></div><?php endif; ?>
  <form method="post">
    <label>اسم المستخدم</label>
    <input name="username" required>
    <button class="btn" style="margin-top:10px">إرسال رابط إعادة التعيين</button>
  </form>
  <p class="muted" style="margin-top:12px"><a href="/admin/login.php">رجوع لتسجيل الدخول</a></p>
</div></div>
</body></html>
