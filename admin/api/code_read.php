<?php
/**
 * API قراءة الكود - Code Reading API
 * 
 * واجهة برمجية آمنة لقراءة ملفات الكود ضمن المسارات المسموح بها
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
// الحصول على المسار المطلوب
// ==========================================
$requestedPath = (string)($_GET['path'] ?? '');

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
        'error' => 'يمكن قراءة ملفات PHP فقط',
        'error_code' => 'INVALID_EXTENSION',
        'extension' => $extension
    ]);
    exit;
}

// ==========================================
// قراءة محتوى الملف باستخدام FileHelper
// ==========================================
$readResult = FileHelper::readFile($realPath, $allowedPaths);

if (!$readResult['success']) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $readResult['error'],
        'error_code' => $readResult['error_code']
    ]);
    exit;
}

// ==========================================
// الحصول على معلومات الملف
// ==========================================
$fileInfo = FileHelper::getFileInfo($realPath);

// ==========================================
// تسجيل النشاط
// ==========================================
try {
    $pdo = DB::pdo();
    $stmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, 'code_read', ?, NOW())
    ");
    $stmt->execute([
        $_SESSION['uid'],
        json_encode([
            'path' => $realPath,
            'size' => $readResult['size']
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
    'path' => $realPath,
    'content' => $readResult['content'],
    'file_info' => [
        'name' => $fileInfo['name'],
        'size' => $fileInfo['size'],
        'size_formatted' => $fileInfo['size_formatted'],
        'extension' => $fileInfo['extension'],
        'modified_time' => $fileInfo['modified_time'],
        'modified_date' => $fileInfo['modified_date'],
        'is_writable' => $fileInfo['is_writable'],
        'permissions' => $fileInfo['permissions']
    ]
], JSON_UNESCAPED_UNICODE);