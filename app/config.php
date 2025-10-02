<?php
/**
 * ===================================================================
 * ملف الإعدادات الرئيسي المحمي - Secure Configuration Manager
 * ===================================================================
 * 
 * نظام إدارة الإعدادات مع:
 * - حماية ضد التوكنز الافتراضية الضعيفة
 * - إيقاف النظام تلقائياً عند اكتشاف إعدادات غير آمنة
 * - تحذيرات واضحة وتعليمات إصلاح مفصلة
 * - التحقق من صحة جميع الإعدادات المطلوبة
 * - دعم متعدد البيئات (تطوير/إنتاج)
 * - دعم كامل لنظام ErrorHandler
 * - متكامل 100% مع DB.php الجديد
 * 
 * @package    21ST Systems
 * @subpackage Configuration
 * @version    2.1.1
 * @author     21ST Systems Team
 * @created    2025-09-29
 * @updated    2025-10-01
 * 
 * ⚠️ تحذير أمني:
 * - لا تضع كلمات مرور أو مفاتيح حقيقية في هذا الملف
 * - استخدم ملف .env خارج مجلد public_html
 * - تأكد من أن ملف .env غير قابل للوصول من الويب
 * ===================================================================
 */

declare(strict_types=1);

// ===================================================================
// منع الوصول المباشر
// ===================================================================
if (!defined('PHP_VERSION_ID') || PHP_VERSION_ID < 80000) {
    die('Error: This system requires PHP 8.0 or higher. Current version: ' . PHP_VERSION);
}

// ===================================================================
// تحميل متغيرات البيئة من ملف .env
// ===================================================================

/**
 * البحث عن ملف .env في عدة مواقع محتملة
 * الأولوية: خارج public_html > في المجلد الحالي > في الجذر
 */
function findEnvFile(): ?string 
{
    $possiblePaths = [
        // خارج مجلد public_html (الأكثر أماناً)
        dirname(__DIR__, 2) . '/meta.env',
        dirname(__DIR__, 2) . '/.env',
        
        // في المجلد الحالي
        __DIR__ . '/../meta.env',
        __DIR__ . '/../.env',
        
        // في جذر المشروع
        dirname(__DIR__) . '/meta.env',
        dirname(__DIR__) . '/.env',
    ];

    foreach ($possiblePaths as $path) {
        if (file_exists($path) && is_readable($path)) {
            return $path;
        }
    }

    return null;
}

/**
 * تحميل وتحليل ملف .env بشكل آمن
 */
function loadEnvFile(): void 
{
    $envFile = findEnvFile();

    if (!$envFile) {
        // ملف .env غير موجود - استخدم المتغيرات من البيئة مباشرة
        error_log('[Config] No .env file found, using system environment variables');
        return;
    }

    // قراءة الملف
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    
    if ($lines === false) {
        error_log('[Config] Failed to read .env file: ' . $envFile);
        return;
    }

    foreach ($lines as $line) {
        // تجاهل التعليقات والأسطر الفارغة
        $line = trim($line);
        if (empty($line) || $line[0] === '#') {
            continue;
        }

        // تحليل السطر (KEY=VALUE)
        if (strpos($line, '=') === false) {
            continue;
        }

        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // إزالة علامات التنصيص إذا وُجدت
        if (preg_match('/^(["\'])(.*)\\1$/', $value, $matches)) {
            $value = $matches[2];
        }

        // تعيين المتغير في البيئة
        if (!empty($key) && !isset($_ENV[$key])) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }

    error_log('[Config] Successfully loaded .env file: ' . $envFile);
}

// تحميل ملف .env
loadEnvFile();

// ===================================================================
// دوال مساعدة للحصول على المتغيرات
// ===================================================================

/**
 * الحصول على متغير بيئة مطلوب (إجباري)
 * يوقف النظام إذا لم يكن موجوداً
 */
function getRequiredEnv(string $key): string 
{
    $value = $_ENV[$key] ?? getenv($key);
    
    if ($value === false || $value === '') {
        $errorMessage = sprintf(
            "⛔ CRITICAL ERROR: Required environment variable '%s' is missing!\n\n" .
            "Fix: Add this variable to your .env file:\n" .
            "%s=your_value_here\n\n" .
            "Environment file should be located at: %s\n\n" .
            "For setup instructions, see: docs/installation.md",
            $key,
            $key,
            dirname(__DIR__, 2) . '/meta.env'
        );
        
        error_log('[Config] CRITICAL: ' . $errorMessage);
        
        // في وضع CLI، اطبع الرسالة مباشرة
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $errorMessage . PHP_EOL);
        }
        
        throw new RuntimeException($errorMessage);
    }
    
    return (string)$value;
}

/**
 * الحصول على متغير بيئة اختياري مع قيمة افتراضية
 */
function getOptionalEnv(string $key, string $default = ''): string 
{
    $value = $_ENV[$key] ?? getenv($key);
    return ($value === false || $value === '') ? $default : (string)$value;
}

// ===================================================================
// القيم الافتراضية الخطرة (يجب تجنبها تماماً)
// ===================================================================
const DANGEROUS_DEFAULTS = [
    'API_KEY' => [
        'default_key',
        'change_me',
        'your_api_key_here',
        'api_key_here',
        '12345',
        'test',
        'demo',
    ],
    'VERIFY_TOKEN' => [
        'default_token',
        'change_me',
        'your_token_here',
        'verify_token_here',
        '12345',
        'test',
        'demo',
    ],
    'DB_PASS' => [
        'password',
        '123456',
        '12345678',
        'admin',
        'root',
        'pass',
        'test',
        '',
    ],
    'APP_SECRET' => [
        'secret',
        'change_me',
        'your_secret_here',
        '12345',
    ],
];

/**
 * التحقق من أن القيمة ليست من القيم الخطرة الافتراضية
 */
function isSecureValue(string $key, string $value): bool 
{
    // تحقق من الطول الأدنى للمفاتيح الأمنية
    $minLengths = [
        'API_KEY' => 32,
        'VERIFY_TOKEN' => 32,
        'DB_PASS' => 8,
        'APP_SECRET' => 32,
    ];

    if (isset($minLengths[$key]) && strlen($value) < $minLengths[$key]) {
        return false;
    }

    // تحقق من القيم الخطرة المعروفة
    if (isset(DANGEROUS_DEFAULTS[$key])) {
        $lowerValue = strtolower(trim($value));
        foreach (DANGEROUS_DEFAULTS[$key] as $dangerous) {
            if ($lowerValue === strtolower($dangerous)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * توليد قيمة آمنة عشوائية (للمساعدة في التوثيق)
 */
function generateSecureValue(int $length = 64): string 
{
    return bin2hex(random_bytes($length / 2));
}

// ===================================================================
// تحديد بيئة التشغيل
// ===================================================================
$environment = strtolower(getOptionalEnv('ENVIRONMENT', 'production'));
$allowedEnvironments = ['development', 'staging', 'production'];

if (!in_array($environment, $allowedEnvironments)) {
    $environment = 'production'; // افتراضي آمن
}

define('ENVIRONMENT', $environment);
define('IS_PRODUCTION', $environment === 'production');
define('IS_DEVELOPMENT', $environment === 'development');
define('IS_STAGING', $environment === 'staging');

// ===================================================================
// إعدادات قاعدة البيانات - إجبارية
// ===================================================================
define('DB_HOST', getRequiredEnv('DB_HOST'));
define('DB_NAME', getRequiredEnv('DB_NAME'));
define('DB_USER', getRequiredEnv('DB_USER'));
define('DB_PASS', getRequiredEnv('DB_PASS'));
define('DB_CHARSET', getOptionalEnv('DB_CHARSET', 'utf8mb4'));

// ===================================================================
// إعدادات الأمان - إجبارية
// ===================================================================
define('API_KEY', getRequiredEnv('API_KEY'));
define('VERIFY_TOKEN', getRequiredEnv('VERIFY_TOKEN'));

// ===================================================================
// إعدادات Meta/Facebook - اختيارية
// ===================================================================
define('GRAPH_VERSION', getOptionalEnv('GRAPH_VERSION', 'v23.0'));
define('APP_SECRET', getOptionalEnv('APP_SECRET'));
define('PAGE_ID', getOptionalEnv('PAGE_ID'));
define('PAGE_TOKEN', getOptionalEnv('PAGE_TOKEN'));

// ===================================================================
// إعدادات البريد الإلكتروني - اختيارية
// ===================================================================
define('SMTP_HOST', getOptionalEnv('SMTP_HOST'));
define('SMTP_PORT', (int)getOptionalEnv('SMTP_PORT', '587'));
define('SMTP_USER', getOptionalEnv('SMTP_USER'));
define('SMTP_PASS', getOptionalEnv('SMTP_PASS'));
define('SMTP_FROM', getOptionalEnv('SMTP_FROM', 'no-reply@21st-systems.com'));
define('SMTP_FROM_NAME', getOptionalEnv('SMTP_FROM_NAME', '21ST Systems Bot'));

// ===================================================================
// إعدادات التنبيهات والإشعارات
// ===================================================================

// البريد الإلكتروني للمسؤول (للتنبيهات الحرجة)
// الأولوية: .env > القيمة المُعرّفة هنا
$adminEmailValue = getOptionalEnv('ADMIN_EMAIL', 'nassif.s.adly@gmail.com');

// التحقق من صحة الإيميل
if (!empty($adminEmailValue) && filter_var($adminEmailValue, FILTER_VALIDATE_EMAIL)) {
    define('ADMIN_EMAIL', $adminEmailValue);
} else {
    // Fallback إلى الإيميل الافتراضي
    define('ADMIN_EMAIL', 'nassif.s.adly@gmail.com');
}

// إعدادات إضافية للتنبيهات
define('ENABLE_ERROR_ALERTS', getOptionalEnv('ENABLE_ERROR_ALERTS', 'false') === 'true');
define('ALERT_ON_CRITICAL_ONLY', getOptionalEnv('ALERT_ON_CRITICAL_ONLY', 'true') === 'true');

// إعدادات Telegram (اختياري)
define('TELEGRAM_BOT_TOKEN', getOptionalEnv('TELEGRAM_BOT_TOKEN'));
define('TELEGRAM_CHAT_ID', getOptionalEnv('TELEGRAM_CHAT_ID'));

// إعدادات Slack (اختياري)
define('SLACK_WEBHOOK_URL', getOptionalEnv('SLACK_WEBHOOK_URL'));

// ===================================================================
// معلومات التطبيق
// ===================================================================
define('SYSTEM_NAME', getOptionalEnv('SYSTEM_NAME', '21ST Systems'));
define('SUPPORT_EMAIL', getOptionalEnv('SUPPORT_EMAIL', 'info@21st-mgmt.com'));
define('SYSTEM_VERSION', '2.1.0');
define('SYSTEM_BUILD', date('Ymd'));

// ===================================================================
// إعدادات التطوير والتصحيح
// ===================================================================
$debugEnabled = getOptionalEnv('DEBUG', 'false') === 'true';
define('DEBUG', $debugEnabled && !IS_PRODUCTION); // لا تصحيح في الإنتاج
define('LOG_LEVEL', getOptionalEnv('LOG_LEVEL', IS_PRODUCTION ? 'error' : 'info'));

// إعدادات عرض الأخطاء
if (DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}

// ===================================================================
// إعدادات الجلسة الآمنة
// ===================================================================
define('SESSION_LIFETIME', (int)getOptionalEnv('SESSION_LIFETIME', '3600')); // ساعة
define('SESSION_NAME', 'LAMIA_SECURE_SESSION');
define('SESSION_COOKIE_SECURE', !IS_DEVELOPMENT); // HTTPS فقط في الإنتاج
define('SESSION_COOKIE_HTTPONLY', true);
define('SESSION_COOKIE_SAMESITE', 'Lax');

// ===================================================================
// إعدادات الأمان المتقدمة
// ===================================================================
define('MAX_LOGIN_ATTEMPTS', (int)getOptionalEnv('MAX_LOGIN_ATTEMPTS', '5'));
define('LOGIN_LOCKOUT_TIME', (int)getOptionalEnv('LOGIN_LOCKOUT_TIME', '900')); // 15 دقيقة
define('PASSWORD_MIN_LENGTH', (int)getOptionalEnv('PASSWORD_MIN_LENGTH', '8'));
define('REQUIRE_STRONG_PASSWORDS', getOptionalEnv('REQUIRE_STRONG_PASSWORDS', 'true') === 'true');

// ===================================================================
// إعدادات الملفات والتحميل
// ===================================================================
define('MAX_UPLOAD_SIZE', (int)getOptionalEnv('MAX_UPLOAD_SIZE', '52428800')); // 50MB
define('ALLOWED_FILE_TYPES', getOptionalEnv('ALLOWED_FILE_TYPES', 'pdf,doc,docx,xls,xlsx,jpg,jpeg,png'));
define('STORAGE_PATH', dirname(__DIR__) . '/storage');

// ===================================================================
// إعدادات الأداء
// ===================================================================
define('ENABLE_CACHE', getOptionalEnv('ENABLE_CACHE', 'true') === 'true');
define('CACHE_LIFETIME', (int)getOptionalEnv('CACHE_LIFETIME', '3600')); // ساعة
define('ENABLE_COMPRESSION', getOptionalEnv('ENABLE_COMPRESSION', 'true') === 'true');

// ===================================================================
// إعدادات ErrorHandler
// ===================================================================
define('ERROR_LOG_TO_DATABASE', getOptionalEnv('ERROR_LOG_TO_DATABASE', 'true') === 'true');
define('ERROR_LOG_TO_FILE', getOptionalEnv('ERROR_LOG_TO_FILE', 'true') === 'true');
define('ERROR_LOG_DIRECTORY', getOptionalEnv('ERROR_LOG_DIRECTORY', STORAGE_PATH . '/logs'));

// ===================================================================
// فحص أمان الإعدادات (CRITICAL SECURITY CHECK)
// ===================================================================

$securityIssues = [];

// فحص API_KEY
if (!isSecureValue('API_KEY', API_KEY)) {
    $securityIssues[] = [
        'key' => 'API_KEY',
        'issue' => 'Using weak or default API_KEY',
        'severity' => 'CRITICAL',
        'fix' => 'Generate a secure key: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"'
    ];
}

// فحص VERIFY_TOKEN
if (!isSecureValue('VERIFY_TOKEN', VERIFY_TOKEN)) {
    $securityIssues[] = [
        'key' => 'VERIFY_TOKEN',
        'issue' => 'Using weak or default VERIFY_TOKEN',
        'severity' => 'CRITICAL',
        'fix' => 'Generate a secure token: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"'
    ];
}

// فحص DB_PASS
if (!isSecureValue('DB_PASS', DB_PASS)) {
    $securityIssues[] = [
        'key' => 'DB_PASS',
        'issue' => 'Using weak database password',
        'severity' => 'CRITICAL',
        'fix' => 'Use a strong password with at least 12 characters (letters, numbers, symbols)'
    ];
}

// فحص APP_SECRET إذا كان مُعرّفاً
if (defined('APP_SECRET') && APP_SECRET !== '' && !isSecureValue('APP_SECRET', APP_SECRET)) {
    $securityIssues[] = [
        'key' => 'APP_SECRET',
        'issue' => 'Using weak APP_SECRET',
        'severity' => 'HIGH',
        'fix' => 'Generate a secure secret: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"'
    ];
}

// تحذير إذا لم يتم تعريف ADMIN_EMAIL (معلوماتي فقط)
if (ENABLE_ERROR_ALERTS && empty(ADMIN_EMAIL)) {
    error_log('[Config] INFO: Error alerts are enabled but ADMIN_EMAIL is not configured');
}

// ===================================================================
// معالجة مشاكل الأمان
// ===================================================================
if (!empty($securityIssues)) {
    $errorOutput = "\n";
    $errorOutput .= "╔═══════════════════════════════════════════════════════════════════╗\n";
    $errorOutput .= "║                  ⛔ CRITICAL SECURITY ERROR ⛔                    ║\n";
    $errorOutput .= "║                                                                   ║\n";
    $errorOutput .= "║  System startup blocked due to insecure configuration detected   ║\n";
    $errorOutput .= "╚═══════════════════════════════════════════════════════════════════╝\n\n";

    foreach ($securityIssues as $issue) {
        $errorOutput .= sprintf(
            "🔴 [%s] %s: %s\n" .
            "   Fix: %s\n\n",
            $issue['severity'],
            $issue['key'],
            $issue['issue'],
            $issue['fix']
        );
    }

    $errorOutput .= "───────────────────────────────────────────────────────────────────\n";
    $errorOutput .= "📋 Quick Setup Guide:\n\n";
    $errorOutput .= "1. Copy meta.env.example to meta.env:\n";
    $errorOutput .= "   cp meta.env.example meta.env\n\n";
    $errorOutput .= "2. Generate secure keys:\n";
    $errorOutput .= "   php -r \"echo 'API_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;\"\n";
    $errorOutput .= "   php -r \"echo 'VERIFY_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;\"\n\n";
    $errorOutput .= "3. Edit meta.env and replace the placeholder values\n\n";
    $errorOutput .= "4. Move meta.env outside public_html for security:\n";
    $errorOutput .= "   mv meta.env ../meta.env\n\n";
    $errorOutput .= "5. Ensure .env files are not accessible via web:\n";
    $errorOutput .= "   - Check .htaccess has deny rules\n";
    $errorOutput .= "   - Never commit .env to version control\n\n";
    $errorOutput .= "───────────────────────────────────────────────────────────────────\n";
    $errorOutput .= "⚠️  In development mode? Set ENVIRONMENT=development in .env\n";
    $errorOutput .= "    (This check is stricter in production for security)\n";
    $errorOutput .= "═══════════════════════════════════════════════════════════════════\n\n";

    // تسجيل في log
    error_log('[Config] SECURITY BLOCK: ' . print_r($securityIssues, true));

    // في الإنتاج، إيقاف النظام فوراً
    if (IS_PRODUCTION) {
        // طباعة الخطأ في CLI
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $errorOutput);
        }
        
        // في الويب، إظهار صفحة خطأ آمنة
        http_response_code(500);
        die(
            '<!DOCTYPE html><html><head><meta charset="utf-8">' .
            '<title>System Configuration Error</title>' .
            '<style>body{font-family:monospace;background:#1a1a1a;color:#ff6b6b;padding:40px;} ' .
            'pre{background:#2d2d2d;padding:20px;border-radius:8px;border-left:4px solid #ff6b6b;}</style>' .
            '</head><body><h1>⛔ System Configuration Error</h1>' .
            '<p>The system cannot start due to critical security configuration issues.</p>' .
            '<p>Please contact the system administrator.</p>' .
            '<pre>' . htmlspecialchars($errorOutput) . '</pre></body></html>'
        );
    }

    // في التطوير، تحذير فقط
    if (IS_DEVELOPMENT) {
        error_log($errorOutput);
        
        // إظهار تحذير بارز في التطوير
        if (PHP_SAPI !== 'cli') {
            echo '<div style="background:#ff6b6b;color:#fff;padding:20px;font-family:monospace;border:4px solid #d63031;">';
            echo '<h2>⚠️ Development Warning: Insecure Configuration</h2>';
            echo '<pre style="background:#2d2d2d;padding:15px;overflow:auto;">' . htmlspecialchars($errorOutput) . '</pre>';
            echo '</div>';
        }
    }
}

// ===================================================================
// التحقق من صحة المتغيرات المطلوبة
// ===================================================================
$requiredConstants = [
    'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS',
    'API_KEY', 'VERIFY_TOKEN'
];

foreach ($requiredConstants as $const) {
    if (!defined($const) || constant($const) === '') {
        $error = "Required configuration constant '{$const}' is not properly defined";
        error_log('[Config] ERROR: ' . $error);
        throw new RuntimeException($error);
    }
}

// ===================================================================
// إنشاء المجلدات المطلوبة
// ===================================================================
$requiredDirectories = [
    STORAGE_PATH,
    STORAGE_PATH . '/cache',
    STORAGE_PATH . '/logs',
    STORAGE_PATH . '/uploads',
    STORAGE_PATH . '/backups',
    STORAGE_PATH . '/temp',
    STORAGE_PATH . '/books',
    STORAGE_PATH . '/exports',
    STORAGE_PATH . '/code_backups', // للنسخ الاحتياطي من محرر الأكواد
];

foreach ($requiredDirectories as $dir) {
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0755, true)) {
            error_log("[Config] Failed to create directory: {$dir}");
        }
    }
}

// ===================================================================
// تسجيل نجاح التحميل
// ===================================================================
error_log(sprintf(
    '[Config] Configuration loaded successfully | Environment: %s | Debug: %s | Version: %s | Admin Email: %s',
    ENVIRONMENT,
    DEBUG ? 'ON' : 'OFF',
    SYSTEM_VERSION,
    !empty(ADMIN_EMAIL) ? 'configured' : 'not configured'
));

// ===================================================================
// تعريف دالة للحصول على معلومات الإعدادات (للتصحيح فقط)
// ===================================================================
if (!function_exists('getConfigInfo')) {
    /**
     * الحصول على معلومات الإعدادات (بدون القيم الحساسة)
     * 
     * @return array معلومات الإعدادات
     */
    function getConfigInfo(): array 
    {
        return [
            'system' => [
                'name' => SYSTEM_NAME,
                'version' => SYSTEM_VERSION,
                'build' => SYSTEM_BUILD,
                'environment' => ENVIRONMENT,
            ],
            'database' => [
                'host' => DB_HOST,
                'name' => DB_NAME,
                'user' => DB_USER,
                'charset' => DB_CHARSET,
                // لا تُظهر كلمة المرور أبداً
            ],
            'security' => [
                'api_key_set' => defined('API_KEY') && API_KEY !== '',
                'api_key_length' => strlen(API_KEY ?? ''),
                'verify_token_set' => defined('VERIFY_TOKEN') && VERIFY_TOKEN !== '',
                'session_secure' => SESSION_COOKIE_SECURE,
                'strong_passwords' => REQUIRE_STRONG_PASSWORDS,
            ],
            'notifications' => [
                'admin_email' => !empty(ADMIN_EMAIL) ? 'configured' : 'not configured',
                'admin_email_valid' => !empty(ADMIN_EMAIL) && filter_var(ADMIN_EMAIL, FILTER_VALIDATE_EMAIL),
                'error_alerts_enabled' => ENABLE_ERROR_ALERTS,
                'telegram_configured' => !empty(TELEGRAM_BOT_TOKEN) && !empty(TELEGRAM_CHAT_ID),
                'slack_configured' => !empty(SLACK_WEBHOOK_URL),
            ],
            'features' => [
                'debug' => DEBUG,
                'cache' => ENABLE_CACHE,
                'compression' => ENABLE_COMPRESSION,
                'error_logging' => [
                    'database' => ERROR_LOG_TO_DATABASE,
                    'file' => ERROR_LOG_TO_FILE,
                ],
            ],
            'paths' => [
                'storage' => STORAGE_PATH,
                'error_logs' => ERROR_LOG_DIRECTORY,
                'env_file' => findEnvFile() ?? 'Not found',
            ],
        ];
    }
}

// ===================================================================
// نهاية ملف config.php
// ===================================================================