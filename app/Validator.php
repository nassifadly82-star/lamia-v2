<?php
/**
 * Validator - نظام التحقق المتقدم
 * 
 * ✅ تم إصلاح مشكلة فحص DNS البطيء
 * ✅ متوافق بالكامل مع Security.php وجميع ملفات المشروع
 * ✅ يدعم جميع القواعد الموجودة في المشروع
 * 
 * @package    LamiaNassif
 * @version    2.0.1
 * @updated    2025-10-01
 * @author     21ST Systems
 */

declare(strict_types=1);

require_once __DIR__ . '/Logger.php';

final class Validator {
  
  /**
   * قواعد التحقق المخصصة
   */
  private static array $customRules = [];
  
  /**
   * Cache لنتائج فحص DNS (لتحسين الأداء)
   */
  private static array $dnsCache = [];
  
  /**
   * تفعيل/تعطيل فحص DNS (افتراضياً: معطل للسرعة)
   */
  private static bool $enableDnsCheck = false;
  
  /**
   * Timeout لفحص DNS (بالثواني)
   */
  private static int $dnsTimeout = 2;
  
  /**
   * رسائل الأخطاء (متعددة اللغات)
   */
  private static array $errorMessages = [
    'required' => 'This field is required',
    'email' => 'Please enter a valid email address',
    'email_dns' => 'Email domain does not exist',
    'min' => 'This field must be at least :min characters',
    'max' => 'This field must not exceed :max characters',
    'numeric' => 'This field must be a number',
    'alpha' => 'This field must contain only letters',
    'alphanumeric' => 'This field must contain only letters and numbers',
    'url' => 'Please enter a valid URL',
    'in' => 'Please select a valid option',
    'regex' => 'This field format is invalid',
  ];

  // ==========================================
  // إعدادات فحص DNS
  // ==========================================

  /**
   * تفعيل/تعطيل فحص DNS
   */
  public static function setDnsCheck(bool $enable): void {
    self::$enableDnsCheck = $enable;
  }

  /**
   * تحديد timeout لفحص DNS
   */
  public static function setDnsTimeout(int $seconds): void {
    self::$dnsTimeout = max(1, min(5, $seconds));
  }

  /**
   * مسح cache DNS
   */
  public static function clearDnsCache(): void {
    self::$dnsCache = [];
  }

  // ==========================================
  // التحقق من البيانات
  // ==========================================

  /**
   * تحقق من البيانات مقابل القواعد
   */
  public static function validate(array $data, array $rules): array {
    $errors = [];
    
    foreach ($rules as $field => $fieldRules) {
      $value = $data[$field] ?? null;
      $fieldErrors = self::validateField($field, $value, $fieldRules);
      
      if (!empty($fieldErrors)) {
        $errors[$field] = $fieldErrors;
      }
    }
    
    return $errors;
  }

  /**
   * تحقق من حقل واحد
   */
  private static function validateField(string $field, mixed $value, array|string $rules): array {
    if (is_string($rules)) {
      $rules = explode('|', $rules);
    }
    
    $errors = [];
    
    foreach ($rules as $rule) {
      $ruleName = $rule;
      $parameters = [];
      
      if (strpos($rule, ':') !== false) {
        [$ruleName, $params] = explode(':', $rule, 2);
        $parameters = explode(',', $params);
      }
      
      $error = self::applyRule($field, $value, $ruleName, $parameters);
      if ($error !== null) {
        $errors[] = $error;
      }
    }
    
    return $errors;
  }

  /**
   * تطبيق قاعدة محددة
   */
  private static function applyRule(string $field, mixed $value, string $rule, array $parameters): ?string {
    switch ($rule) {
      case 'required':
        return self::validateRequired($value) ? null : self::getErrorMessage($rule);
        
      case 'email':
        // فحص سريع بدون DNS (الافتراضي)
        return ($value === null || self::validateEmail($value)) ? null : self::getErrorMessage($rule);
      
      case 'email_dns':
        // فحص كامل مع DNS (اختياري)
        return ($value === null || self::validateEmailWithDns($value)) ? null : self::getErrorMessage($rule);
        
      case 'min':
        $min = (int)($parameters[0] ?? 0);
        return self::validateMin($value, $min) ? null : self::getErrorMessage($rule, ['min' => $min]);
        
      case 'max':
        $max = (int)($parameters[0] ?? 0);
        return self::validateMax($value, $max) ? null : self::getErrorMessage($rule, ['max' => $max]);
        
      case 'numeric':
        return ($value === null || self::validateNumeric($value)) ? null : self::getErrorMessage($rule);
        
      case 'alpha':
        return ($value === null || self::validateAlpha($value)) ? null : self::getErrorMessage($rule);
        
      case 'alphanumeric':
        return ($value === null || self::validateAlphanumeric($value)) ? null : self::getErrorMessage($rule);
        
      case 'url':
        return ($value === null || self::validateUrl($value)) ? null : self::getErrorMessage($rule);
        
      case 'in':
        return self::validateIn($value, $parameters) ? null : self::getErrorMessage($rule);
        
      case 'regex':
        $pattern = $parameters[0] ?? '';
        return self::validateRegex($value, $pattern) ? null : self::getErrorMessage($rule);
        
      default:
        // تحقق من القواعد المخصصة
        if (isset(self::$customRules[$rule])) {
          return self::$customRules[$rule]($value, $parameters) ? null : self::getErrorMessage($rule);
        }
        
        Logger::warning("Unknown validation rule: {$rule}");
        return null;
    }
  }

  // ==========================================
  // قواعد التحقق الأساسية
  // ==========================================

  private static function validateRequired(mixed $value): bool {
    return $value !== null && $value !== '' && $value !== [];
  }

  /**
   * التحقق من البريد الإلكتروني (بدون DNS - سريع)
   * ✅ هذه الطريقة سريعة ولا تسبب بطء
   */
  private static function validateEmail(mixed $value): bool {
    if (!is_string($value)) {
      return false;
    }
    
    // التحقق من صيغة البريد الإلكتروني
    $email = filter_var($value, FILTER_VALIDATE_EMAIL);
    if (!$email) {
      return false;
    }
    
    // التحقق من وجود @ ونطاق صحيح
    $parts = explode('@', $email);
    if (count($parts) !== 2) {
      return false;
    }
    
    $domain = $parts[1];
    
    // التحقق من صحة النطاق (بدون DNS lookup)
    if (empty($domain) || !preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $domain)) {
      return false;
    }
    
    // التحقق من عدم وجود أحرف غير صحيحة
    if (preg_match('/[^\x00-\x7F]/', $domain)) {
      return false;
    }
    
    return true;
  }

  /**
   * التحقق من البريد مع فحص DNS (اختياري - بطيء)
   * ⚠️ استخدم هذه الدالة فقط عند الضرورة
   */
  private static function validateEmailWithDns(mixed $value): bool {
    // التحقق الأساسي أولاً
    if (!self::validateEmail($value)) {
      return false;
    }
    
    // إذا كان فحص DNS معطلاً، نكتفي بالتحقق الأساسي
    if (!self::$enableDnsCheck) {
      return true;
    }
    
    $email = (string)$value;
    $domain = substr(strrchr($email, '@'), 1);
    
    // التحقق من الـ cache
    $cacheKey = 'dns_' . $domain;
    if (isset(self::$dnsCache[$cacheKey])) {
      return self::$dnsCache[$cacheKey];
    }
    
    // فحص DNS مع timeout
    $result = self::checkDnsWithTimeout($domain);
    
    // حفظ النتيجة في الـ cache
    self::$dnsCache[$cacheKey] = $result;
    
    return $result;
  }

  /**
   * فحص DNS مع timeout لتجنب البطء
   */
  private static function checkDnsWithTimeout(string $domain): bool {
    try {
      // تعيين timeout قصير
      $oldTimeout = ini_get('default_socket_timeout');
      ini_set('default_socket_timeout', (string)self::$dnsTimeout);
      
      $result = self::checkDnsSimple($domain);
      
      // استعادة القيمة الأصلية
      ini_set('default_socket_timeout', $oldTimeout);
      
      return $result;
    } catch (Throwable $e) {
      Logger::warning("DNS check failed for domain: {$domain}", [
        'error' => $e->getMessage()
      ]);
      return false;
    }
  }

  /**
   * فحص DNS البسيط
   */
  private static function checkDnsSimple(string $domain): bool {
    // فحص MX records أولاً (للبريد الإلكتروني)
    if (@checkdnsrr($domain, 'MX')) {
      return true;
    }
    
    // فحص A records كبديل
    if (@checkdnsrr($domain, 'A')) {
      return true;
    }
    
    return false;
  }

  private static function validateMin(mixed $value, int $min): bool {
    if ($value === null) return true;
    
    if (is_string($value)) {
      return mb_strlen($value, 'UTF-8') >= $min;
    }
    
    if (is_numeric($value)) {
      return $value >= $min;
    }
    
    if (is_array($value)) {
      return count($value) >= $min;
    }
    
    return false;
  }

  private static function validateMax(mixed $value, int $max): bool {
    if ($value === null) return true;
    
    if (is_string($value)) {
      return mb_strlen($value, 'UTF-8') <= $max;
    }
    
    if (is_numeric($value)) {
      return $value <= $max;
    }
    
    if (is_array($value)) {
      return count($value) <= $max;
    }
    
    return false;
  }

  private static function validateNumeric(mixed $value): bool {
    return is_numeric($value);
  }

  private static function validateAlpha(mixed $value): bool {
    return is_string($value) && preg_match('/^[\p{L}]+$/u', $value);
  }

  private static function validateAlphanumeric(mixed $value): bool {
    return is_string($value) && preg_match('/^[\p{L}\p{N}]+$/u', $value);
  }

  private static function validateUrl(mixed $value): bool {
    return is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false;
  }

  private static function validateIn(mixed $value, array $options): bool {
    return in_array($value, $options, true);
  }

  private static function validateRegex(mixed $value, string $pattern): bool {
    return is_string($value) && preg_match($pattern, $value);
  }

  // ==========================================
  // إضافة قواعد مخصصة
  // ==========================================

  /**
   * إضافة قاعدة validation مخصصة
   */
  public static function addRule(string $name, callable $callback, string $message = null): void {
    self::$customRules[$name] = $callback;
    
    if ($message !== null) {
      self::$errorMessages[$name] = $message;
    }
  }

  // ==========================================
  // Validation مخصص للمشروع
  // ==========================================

  /**
   * تحقق من تكوين الموصلات (Connectors)
   */
  public static function validateConnectorConfig(array $data, string $connectorType): array {
    $rules = [];
    
    switch ($connectorType) {
      case 'meta':
      case 'facebook':
        $rules = [
          'page_id' => 'required|alphanumeric',
          'page_access_token' => 'required|min:50',
          'verify_token' => 'required|min:8',
          'graph_version' => 'required|regex:/^v\d+\.\d+$/',
        ];
        break;
        
      case 'whatsapp':
      case 'whatsapp_meta':
        $rules = [
          'phone_number_id' => 'required|numeric',
          'access_token' => 'required|min:50',
          'verify_token' => 'required|min:8',
        ];
        break;
        
      case 'crm':
        $rules = [
          'provider' => 'required|in:hubspot,salesforce,zoho,pipedrive,freshsales,dynamics365,generic_webhook',
          'auth_type' => 'required|in:api_key,oauth2,basic,none',
        ];
        
        if (($data['provider'] ?? '') === 'generic_webhook') {
          $rules['webhook_url'] = 'required|url';
          $rules['webhook_method'] = 'required|in:GET,POST,PUT,PATCH,DELETE';
        }
        break;
    }
    
    return self::validate($data, $rules);
  }

  /**
   * تحقق من صحة اسم جدول SQL
   */
  public static function validateTableName(string $tableName): bool {
    $allowedTables = [
      'users', 'connectors', 'system_state', 'messages_log', 
      'page_comments', 'raw_items', 'leads', 'activity_log',
      'task_progress', 'task_steps', 'conversations', 
      'conversation_metrics', 'lamaia_personality', 
      'lamaia_books_knowledge', 'translation_queue',
      'book_knowledge_items', 'real_estate_terms',
      'chatbot_messages', 'chatbot_training'
    ];
    
    return in_array($tableName, $allowedTables, true);
  }

  /**
   * تحقق من صحة JSON
   */
  public static function validateJson(string $json): bool {
    if (empty($json)) {
      return false;
    }
    
    json_decode($json);
    return json_last_error() === JSON_ERROR_NONE;
  }

  /**
   * تحقق من رقم هاتف (تنسيق دولي)
   */
  public static function validatePhone(string $phone): bool {
    $phone = preg_replace('/[^\d+]/', '', $phone);
    return preg_match('/^\+\d{10,15}$/', $phone);
  }

  /**
   * تحقق من تاريخ (Y-m-d)
   */
  public static function validateDate(string $date): bool {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
  }

  // ==========================================
  // رسائل الأخطاء
  // ==========================================

  /**
   * جلب رسالة خطأ
   */
  private static function getErrorMessage(string $rule, array $replacements = []): string {
    $message = self::$errorMessages[$rule] ?? "Validation failed for rule: {$rule}";
    
    foreach ($replacements as $key => $value) {
      $message = str_replace(":{$key}", (string)$value, $message);
    }
    
    return $message;
  }

  /**
   * تحديد رسائل الأخطاء
   */
  public static function setErrorMessages(array $messages): void {
    self::$errorMessages = array_merge(self::$errorMessages, $messages);
  }
}

// نهاية الملف - Validator.php