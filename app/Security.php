<?php
/**
 * Security - نظام الأمان المتقدم
 * 
 * ✅ تم إصلاح مشكلة DNS البطيء
 * ✅ متوافق بالكامل مع Validator.php وجميع ملفات المشروع
 * ✅ يدعم جميع الوظائف الأمنية المطلوبة
 * 
 * @package    LamiaNassif
 * @version    2.0.1
 * @updated    2025-10-01
 * @author     21ST Systems
 */

declare(strict_types=1);

require_once __DIR__ . '/Logger.php';

final class Security {
  private static array $rateLimits = [];
  private static array $blockedIPs = [];

  // ==========================================
  // إدارة الجلسات
  // ==========================================

  /**
   * بدء جلسة آمنة
   */
  public static function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
      // إعدادات أمان الجلسة
      ini_set('session.cookie_httponly', '1');
      ini_set('session.cookie_samesite', 'Strict');
      ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? '1' : '0');
      ini_set('session.use_strict_mode', '1');
      ini_set('session.gc_maxlifetime', '3600'); // ساعة واحدة
      
      session_start();
      
      // تجديد ID الجلسة دورياً
      if (!isset($_SESSION['last_regeneration'])) {
        $_SESSION['last_regeneration'] = time();
      } elseif (time() - $_SESSION['last_regeneration'] > 300) { // كل 5 دقائق
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
      }
    }
  }

  /**
   * بدء جلسة JSON آمنة
   */
  public static function startSessionJSON(): void {
    self::startSession();
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Content-Type: application/json; charset=utf-8');
  }

  /**
   * تعيين رؤوس الأمان
   */
  public static function setSecurityHeaders(): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
  }

  // ==========================================
  // CSRF Protection
  // ==========================================

  /**
   * توليد CSRF Token
   */
  public static function csrfToken(): string {
    self::startSession();
    if (empty($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
  }

  /**
   * التحقق من CSRF Token
   */
  public static function checkCsrf(string $token): bool {
    self::startSession();
    
    if (empty($_SESSION['csrf_token']) || empty($token)) {
      Logger::security('CSRF token missing', [
        'session_has_token' => !empty($_SESSION['csrf_token'])
      ]);
      return false;
    }
    
    $isValid = hash_equals($_SESSION['csrf_token'], $token);
    
    if (!$isValid) {
      Logger::security('CSRF token mismatch', [
        'expected_length' => strlen($_SESSION['csrf_token']),
        'provided_length' => strlen($token)
      ]);
    }
    
    return $isValid;
  }

  // ==========================================
  // تنظيف المدخلات
  // ==========================================

  /**
   * تنظيف اسم المستخدم
   */
  public static function sanitizeUsername(string $username): string {
    $username = trim($username);
    $username = preg_replace('/\s+/', '', $username);
    $username = preg_replace('/[^a-zA-Z0-9_.-]/', '', $username);
    return substr($username, 0, 80);
  }

  /**
   * تنظيف المدخلات النصية
   */
  public static function sanitizeInput(string $input, int $maxLength = 1000): string {
    $input = trim($input);
    $input = htmlspecialchars($input, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return substr($input, 0, $maxLength);
  }

  /**
   * تنظيف HTML من الأكواد الضارة
   */
  public static function sanitizeHtml(string $html, bool $allowBasicTags = false): string {
    if (!$allowBasicTags) {
      return strip_tags($html);
    }
    
    $allowedTags = '<p><br><strong><em><u><a><ul><ol><li><h1><h2><h3><h4><h5><h6>';
    return strip_tags($html, $allowedTags);
  }

  // ==========================================
  // التحقق من البريد الإلكتروني
  // ==========================================

  /**
   * التحقق من صحة البريد الإلكتروني (سريع - بدون DNS)
   * ✅ الطريقة الموصى بها للاستخدام اليومي
   * 
   * @param string $email البريد الإلكتروني
   * @return bool صحيح إذا كان البريد صحيحاً
   */
  public static function validateEmail(string $email): bool {
    // استخدام Validator للتحقق السريع (بدون DNS)
    // ⚠️ تحميل Validator إذا لم يكن محملاً
    if (!class_exists('Validator')) {
      require_once __DIR__ . '/Validator.php';
    }
    
    $errors = Validator::validate(
      ['email' => $email],
      ['email' => 'required|email']
    );
    
    return empty($errors);
  }

  /**
   * التحقق من البريد مع فحص DNS (بطيء - استخدام حذر)
   * ⚠️ استخدم هذه الدالة فقط عند الضرورة القصوى
   * 
   * @param string $email البريد الإلكتروني
   * @return bool صحيح إذا كان البريد صحيحاً والـ DNS موجود
   */
  public static function validateEmailWithDns(string $email): bool {
    if (!class_exists('Validator')) {
      require_once __DIR__ . '/Validator.php';
    }
    
    // تفعيل فحص DNS مؤقتاً
    Validator::setDnsCheck(true);
    Validator::setDnsTimeout(2);
    
    $errors = Validator::validate(
      ['email' => $email],
      ['email' => 'required|email_dns']
    );
    
    // تعطيل فحص DNS بعد الاستخدام
    Validator::setDnsCheck(false);
    
    return empty($errors);
  }

  // ==========================================
  // كلمات المرور
  // ==========================================

  /**
   * التحقق من قوة كلمة المرور
   */
  public static function validatePassword(string $password): array {
    $errors = [];
    
    if (strlen($password) < 8) {
      $errors[] = 'Password must be at least 8 characters long';
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
      $errors[] = 'Password must contain at least one uppercase letter';
    }
    
    if (!preg_match('/[a-z]/', $password)) {
      $errors[] = 'Password must contain at least one lowercase letter';
    }
    
    if (!preg_match('/[0-9]/', $password)) {
      $errors[] = 'Password must contain at least one number';
    }
    
    if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
      $errors[] = 'Password must contain at least one special character';
    }
    
    // فحص كلمات المرور الشائعة
    $commonPasswords = [
      'password', '123456', '12345678', 'qwerty', 'admin', 
      'letmein', 'welcome', 'monkey', '1234567890', 'password123'
    ];
    
    if (in_array(strtolower($password), $commonPasswords, true)) {
      $errors[] = 'Password is too common';
    }
    
    return $errors;
  }

  // ==========================================
  // Rate Limiting
  // ==========================================

  /**
   * تحديد معدل الطلبات
   */
  public static function rateLimit(string $key, int $maxAttempts = 10, int $timeWindow = 3600): bool {
    $now = time();
    $windowKey = $key . '_' . floor($now / $timeWindow);
    
    if (!isset(self::$rateLimits[$windowKey])) {
      self::$rateLimits[$windowKey] = 0;
    }
    
    self::$rateLimits[$windowKey]++;
    
    if (self::$rateLimits[$windowKey] > $maxAttempts) {
      Logger::security('Rate limit exceeded', [
        'key' => $key,
        'attempts' => self::$rateLimits[$windowKey],
        'max_attempts' => $maxAttempts
      ]);
      return false;
    }
    
    return true;
  }

  // ==========================================
  // IP Management
  // ==========================================

  /**
   * جلب IP الحقيقي للعميل
   */
  public static function getClientIP(): string {
    $ipKeys = [
      'HTTP_CF_CONNECTING_IP',
      'HTTP_X_FORWARDED_FOR',
      'HTTP_X_FORWARDED',
      'HTTP_FORWARDED_FOR',
      'HTTP_FORWARDED',
      'REMOTE_ADDR'
    ];
    
    foreach ($ipKeys as $key) {
      if (array_key_exists($key, $_SERVER) && !empty($_SERVER[$key])) {
        $ip = trim(explode(',', $_SERVER[$key])[0]);
        
        $validatedIp = filter_var(
          $ip, 
          FILTER_VALIDATE_IP, 
          FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
        
        if ($validatedIp !== false) {
          return $validatedIp;
        }
      }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  }

  /**
   * فحص IP للتأكد من عدم حظره
   */
  public static function checkIPBlacklist(): bool {
    $ip = self::getClientIP();
    
    if (in_array($ip, self::$blockedIPs, true)) {
      Logger::security('Blocked IP attempted access', ['ip' => $ip]);
      return false;
    }
    
    if (self::isSuspiciousIP($ip)) {
      Logger::security('Suspicious IP detected', ['ip' => $ip]);
      return false;
    }
    
    return true;
  }

  /**
   * فحص IP المشبوه
   */
  private static function isSuspiciousIP(string $ip): bool {
    // يمكن إضافة منطق فحص IPs مشبوهة هنا
    return false;
  }

  /**
   * إضافة IP للقائمة السوداء
   */
  public static function blockIP(string $ip, int $duration = 3600): void {
    self::$blockedIPs[$ip] = time() + $duration;
    
    Logger::security('IP blocked', [
      'ip' => $ip,
      'duration' => $duration,
      'expires_at' => date('Y-m-d H:i:s', time() + $duration)
    ]);
  }

  /**
   * تنظيف القائمة السوداء
   */
  public static function cleanupBlockedIPs(): void {
    $now = time();
    foreach (self::$blockedIPs as $ip => $expiry) {
      if ($expiry < $now) {
        unset(self::$blockedIPs[$ip]);
      }
    }
  }

  // ==========================================
  // التشفير
  // ==========================================

  /**
   * تشفير بيانات حساسة
   */
  public static function encrypt(string $data, string $key): string {
    $cipher = 'aes-256-gcm';
    $ivLength = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($ivLength);
    $tag = '';
    
    $encrypted = openssl_encrypt(
      $data,
      $cipher,
      $key,
      OPENSSL_RAW_DATA,
      $iv,
      $tag,
      '',
      16
    );
    
    return base64_encode($iv . $tag . $encrypted);
  }

  /**
   * فك تشفير بيانات
   */
  public static function decrypt(string $encrypted, string $key): ?string {
    $cipher = 'aes-256-gcm';
    $ivLength = openssl_cipher_iv_length($cipher);
    
    $data = base64_decode($encrypted);
    if ($data === false || strlen($data) < $ivLength + 16) {
      return null;
    }
    
    $iv = substr($data, 0, $ivLength);
    $tag = substr($data, $ivLength, 16);
    $ciphertext = substr($data, $ivLength + 16);
    
    $decrypted = openssl_decrypt(
      $ciphertext,
      $cipher,
      $key,
      OPENSSL_RAW_DATA,
      $iv,
      $tag
    );
    
    return $decrypted !== false ? $decrypted : null;
  }

  /**
   * توليد مفتاح عشوائي آمن
   */
  public static function generateKey(int $length = 32): string {
    return bin2hex(random_bytes($length));
  }

  // ==========================================
  // Hash وVerification
  // ==========================================

  /**
   * Hash آمن للبيانات
   */
  public static function hash(string $data): string {
    return hash('sha256', $data);
  }

  /**
   * تحقق من Hash
   */
  public static function verifyHash(string $data, string $hash): bool {
    return hash_equals(self::hash($data), $hash);
  }

  // ==========================================
  // SQL Injection Detection
  // ==========================================

  /**
   * فحص SQL Injection
   */
  public static function detectSqlInjection(string $input): bool {
    $sqlPatterns = [
      '/(\bunion\b.*\bselect\b)/i',
      '/(\bselect\b.*\bfrom\b)/i',
      '/(\binsert\b.*\binto\b)/i',
      '/(\bupdate\b.*\bset\b)/i',
      '/(\bdelete\b.*\bfrom\b)/i',
      '/(\bdrop\b.*\btable\b)/i',
      '/(--|\#|\/\*|\*\/)/i',
      '/(\bor\b.*=.*)/i',
      '/(\band\b.*=.*)/i'
    ];
    
    foreach ($sqlPatterns as $pattern) {
      if (preg_match($pattern, $input)) {
        Logger::security('Possible SQL injection detected', [
          'input' => substr($input, 0, 100)
        ]);
        return true;
      }
    }
    
    return false;
  }

  // ==========================================
  // Security Logging
  // ==========================================

  /**
   * تسجيل حدث أمني
   */
  public static function logSecurityIncident(string $type, array $details = []): void {
    Logger::security($type, array_merge($details, [
      'ip' => self::getClientIP(),
      'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
      'timestamp' => date('Y-m-d H:i:s')
    ]));
  }
}

// نهاية الملف - Security.php