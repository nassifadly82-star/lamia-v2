<?php
declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';
require_once $APP.'/Auth.php';

Security::startSession();

// تبديل اللغة من رابط الرأس (AR/EN)
if (isset($_GET['lang'])) {
  I18n::setLang($_GET['lang']);
  Helpers::redirect('/admin/login.php');
}
$lang = I18n::lang();
$dir  = I18n::dir($lang);

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $u = Security::sanitizeUsername((string)($_POST['username'] ?? ''));
  $p = (string)($_POST['password'] ?? '');

  try {
    $user = Auth::login($u, $p);
  } catch (\RuntimeException $e) {
    if ($e->getMessage() === 'DB_CONNECT_FAILED') {
      $user = false;
      $error = ($lang==='ar')
        ? 'تعذّر الاتصال بقاعدة البيانات. برجاء مراجعة إعدادات DB_HOST/DB_NAME/DB_USER/DB_PASS في app/config.php'
        : 'Failed to connect to the database. Please verify DB settings in app/config.php.';
    } else {
      error_log('[login.php] '.$e->getMessage());
      $user = false;
    }
  } catch (\Throwable $e) {
    error_log('[login.php] '.$e->getMessage());
    $user = false;
  }

  if ($user) {
    session_regenerate_id(true);
    $_SESSION['uid']  = (int)$user['id'];
    $_SESSION['user'] = $user;
    Helpers::redirect('/admin/dashboard.php');
  } else {
    if ($error === '') {
      $error = ($lang==='ar') ? 'بيانات الدخول غير صحيحة' : 'Invalid username or password';
    }
  }
}
?>
<!doctype html>
<html lang="<?= Helpers::e($lang) ?>" dir="<?= Helpers::e($dir) ?>">
<head>
  <meta charset="utf-8">
  <title><?= Helpers::e(SYSTEM_NAME) ?> — <?= Helpers::e(I18n::t('login.title',$lang)) ?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="/assets/css/theme.css">
  <style>
    .login-wrap{min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px}
    .login-card{max-width:420px; width:100%; background:#fff; border:1px solid #e5e7eb; border-radius:16px; padding:18px}
    .header{display:flex; align-items:center; justify-content:space-between; margin-bottom:8px}
    .lang-switch a{ color:#0B63E5; text-decoration:none; padding:4px 8px; border-radius:8px; border:1px solid #0B63E5}
    .lang-switch a.active{ background:#0B63E5; color:#fff}
  </style>
</head>
<body>
  <div class="login-wrap">
    <div class="login-card">
      <div class="header">
        <div style="display:flex; align-items:center; gap:8px">
          <!-- صورة لوجين مخصصة مع نفس مسار fallback القديم -->
          <picture>
            <source srcset="/assets/img/logo-login.svg?v=<?=time()?>">
            <img src="/assets/img/logo.svg?v=<?=time()?>" alt="Logo" style="height:80px">
          </picture>
        </div>
        <div class="lang-switch">
          <a href="?lang=ar" class="<?= $lang==='ar'?'active':'' ?>">AR</a>
          <a href="?lang=en" class="<?= $lang==='en'?'active':'' ?>">EN</a>
        </div>
      </div>

      <h2 style="margin:8px 0 12px"><?= Helpers::e(I18n::t('login.title',$lang)) ?></h2>

      <?php if ($error): ?>
        <div class="alert alert-error"><?= Helpers::e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="">
        <label><?= Helpers::e(I18n::t('login.username',$lang)) ?></label>
        <input name="username" autocomplete="username" required>

        <label style="margin-top:8px"><?= Helpers::e(I18n::t('login.password',$lang)) ?></label>
        <input type="password" name="password" autocomplete="current-password" required>

        <button class="btn" style="margin-top:12px; width:100%"><?= Helpers::e(I18n::t('btn.login',$lang)) ?></button>
      </form>

      <p class="muted" style="margin-top:10px; text-align:center">
        &copy; <?= date('Y') ?> — <?= Helpers::e(SYSTEM_NAME) ?>
      </p>

      <!-- 🔗 زر عام لصفحة السياسات والخصوصية (بدون تسجيل دخول) -->
      <div class="muted" style="margin-top:6px; text-align:center">
        <a href="/legal.php?lang=<?= Helpers::e($lang) ?>" target="_blank" rel="noopener"
           style="color:#6b7280;text-decoration:none">
          <?= $lang==='ar'?'السياسات والخصوصية':'Legal & Privacy' ?>
        </a>
      </div>
    </div>
  </div>
</body>
</html>
