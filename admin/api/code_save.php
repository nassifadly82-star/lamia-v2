<?php
/**
 * API حفظ الكود - Code Saving API
 * 
 * واجهة برمجية آمنة لحفظ ملفات الكود مع نسخ احتياطي تلقائي
 * 
 * @package    LamiaNassif
 * @subpackage Admin/API
 * @version    2.0
 * @author     21ST Systems
 * @updated    2025-10-01
 */

declare(strict_types=1);

$APP = dirname(__DIR__, 2) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/FileHelper.php'; // ✅ استخدام FileHelper المشترك

Security::startSession();
header('Content-Type: application/json; charset=utf-8');

// ==========================================
// التحقق من الصلاحيات
// ==========================================
if (empty($_SESSION['uid']) || !in_array($_SESSION['user']['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'ممنوع - صلاحيات غير كافية',
        'error_code' => 'FORBIDDEN'
    ]);
    exit;
}

// ==========================================
// التحقق من CSRF Token
// ==========================================
$csrfToken = (string)($_POST['csrf'] ?? '');
if (empty($csrfToken) || $csrfToken !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'رمز CSRF غير صحيح',
        'error_code' => 'INVALID_CSRF'
    ]);
    exit;
}

// ==========================================
// التحقق من طريقة الطلب
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => 'طريقة الطلب غير مسموح بها',
        'error_code' => 'METHOD_NOT_ALLOWED'
    ]);
    exit;
}

// ==========================================
// تحديد المسارات المسموح بها
// ==========================================
$projectRoot = realpath(dirname(__DIR__, 2));
$allowedPaths = [
    realpath($projectRoot . '/app'),
    realpath($projectRoot . '/admin'),
    realpath($projectRoot . '/adapters'),
    realpath($projectRoot . '/scraper'),
    realpath($projectRoot . '/personality'),
    realpath($projectRoot . '/integrations'),
    realpath($projectRoot . '/api')
];

// إزالة القيم الفارغة
$allowedPaths = array_filter($allowedPaths);

// ==========================================
// الحصول على البيانات
// ==========================================
$requestedPath = (string)($_POST['path'] ?? '');
$newContent = (string)($_POST['content'] ?? '');

if (empty($requestedPath)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'المسار مطلوب',
        'error_code' => 'PATH_REQUIRED'
    ]);
    exit;
}

// ==========================================
// التحقق من صحة المسار باستخدام FileHelper
// ==========================================
$validation = FileHelper::validateFilePath($requestedPath, $allowedPaths);

if (!$validation['valid']) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => $validation['error'],
        'error_code' => $validation['error_code'],
        'requested_path' => $requestedPath
    ]);
    exit;
}

$realPath = $validation['real_path'];

// ==========================================
// التحقق من أن الملف PHP فقط
// ==========================================
$extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
if ($extension !== 'php') {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'يمكن حفظ ملفات PHP فقط',
        'error_code' => 'INVALID_EXTENSION',
        'extension' => $extension
    ]);
    exit;
}

// ==========================================
// التحقق من الصلاحيات
// ==========================================
if (!is_writable($realPath)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'الملف غير قابل للكتابة',
        'error_code' => 'FILE_NOT_WRITABLE'
    ]);
    exit;
}

// ==========================================
// التحقق من صحة PHP Syntax
// ==========================================
$lintCheck = null;
if (function_exists('shell_exec')) {
    // حفظ المحتوى في ملف مؤقت للفحص
    $tempFile = sys_get_temp_dir() . '/php_lint_' . uniqid() . '.php';
    file_put_contents($tempFile, $newContent);
    
    $lintResult = shell_exec('php -l ' . escapeshellarg($tempFile) . ' 2>&1');
    @unlink($tempFile);
    
    if ($lintResult && stripos($lintResult, 'No syntax errors detected') === false) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'خطأ في صياغة PHP',
            'error_code' => 'SYNTAX_ERROR',
            'lint' => trim($lintResult)
        ]);
        exit;
    }
    
    $lintCheck = 'passed';
}

// ==========================================
// إنشاء نسخة احتياطية قبل الحفظ
// ==========================================
$backupDir = $projectRoot . '/storage/code_backups';
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0755, true);
}

$backupFileName = basename($realPath) . '.bak_' . date('Ymd_His') . '_user' . $_SESSION['uid'];
$backupPath = $backupDir . '/' . $backupFileName;

$backupCreated = false;
if (file_exists($realPath)) {
    $backupCreated = @copy($realPath, $backupPath);
}

// ==========================================
// كتابة الملف باستخدام FileHelper
// ==========================================
$writeResult = FileHelper::writeFile($realPath, $newContent, $allowedPaths, false);

if (!$writeResult['success']) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $writeResult['error'],
        'error_code' => $writeResult['error_code']
    ]);
    exit;
}

// ==========================================
// الحصول على معلومات الملف الجديدة
// ==========================================
$fileInfo = FileHelper::getFileInfo($realPath);

// ==========================================
// تسجيل النشاط
// ==========================================
try {
    $pdo = DB::pdo();
    $stmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, 'code_save', ?, NOW())
    ");
    $stmt->execute([
        $_SESSION['uid'],
        json_encode([
            'path' => $realPath,
            'size' => strlen($newContent),
            'backup' => $backupFileName,
            'lint_check' => $lintCheck
        ])
    ]);
} catch (Throwable $e) {
    // تجاهل أخطاء تسجيل النشاط
}

// ==========================================
// إرجاع النتيجة
// ==========================================
echo json_encode([
    'ok' => true,
    'message' => 'تم حفظ الملف بنجاح',
    'path' => $realPath,
    'backup' => [
        'created' => $backupCreated,
        'path' => $backupCreated ? $backupPath : null,
        'filename' => $backupFileName
    ],
    'file_info' => [
        'name' => $fileInfo['name'],
        'size' => $fileInfo['size'],
        'size_formatted' => $fileInfo['size_formatted'],
        'modified_date' => $fileInfo['modified_date']
    ],
    'lint_check' => $lintCheck,
    'timestamp' => date('Y-m-d H:i:s')
], JSON_UNESCAPED_UNICODE);