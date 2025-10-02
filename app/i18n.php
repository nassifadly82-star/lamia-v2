<?php
declare(strict_types=1);

final class I18n {
  private static array $t = [
    'ar' => [
      'login.title' => 'تسجيل الدخول',
      'login.username' => 'اسم المستخدم',
      'login.password' => 'كلمة المرور',
      'btn.login' => 'دخول',
      'btn.save'  => 'حفظ',
      'connect.status' => 'حالة الربط',
      'data.scan' => 'مسح البيانات (Scraping)',
      'btn.collect' => 'تشغيل المسح الآن',
      'btn.run.first' => 'تشغيل أول مسح',
      'toast.updated' => 'تم تحديث قاعدة البيانات',
    ],
    'en' => [
      'login.title' => 'Login',
      'login.username' => 'Username',
      'login.password' => 'Password',
      'btn.login' => 'Login',
      'btn.save'  => 'Save',
      'connect.status' => 'Connection Status',
      'data.scan' => 'Data Scan (Scraping)',
      'btn.collect' => 'Collect Now',
      'btn.run.first' => 'Run Initial Scan',
      'toast.updated' => 'Database has been updated',
    ]
  ];

  public static function t(string $key, string $lang='ar'): string {
    return self::$t[$lang][$key] ?? self::$t['ar'][$key] ?? $key;
  }

  public static function dir(string $lang='ar'): string {
    return $lang === 'ar' ? 'rtl' : 'ltr';
  }

  public static function lang(): string {
    Security::startSession();
    return $_SESSION['lang'] ?? 'ar';
  }

  public static function setLang(string $lang): void {
    Security::startSession();
    $_SESSION['lang'] = in_array($lang, ['ar','en'], true) ? $lang : 'ar';
  }
}
