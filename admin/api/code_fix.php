<?php
/**
 * API إصلاح الكود - Code Fix API
 * 
 * واجهة برمجية متقدمة لإدارة وإصلاح ملفات الكود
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

Security::startSessionJSON();
header('Content-Type: application/json; charset=utf-8');

// ==========================================
// التحقق من الصلاحيات
// ==========================================
if (!in_array($_SESSION['user']['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'ممنوع - صلاحيات غير كافية',
        'error_code' => 'FORBIDDEN'
    ]);
    exit;
}

// ==========================================
// دالة إرسال خطأ
// ==========================================
function sendError(string $message, string $code = 'ERROR'): void {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $message,
        'error_code' => $code
    ]);
    exit;
}

// ==========================================
// تحديد المسارات المسموح بها
// ==========================================
$projectRoot = realpath(dirname(__DIR__, 2));
$allowedDirs = ['app', 'admin', 'adapters', 'api', 'assets', 'scraper', 'cron', 'personality', 'integrations'];
$allowedPaths = [];

foreach ($allowedDirs as $dir) {
    $path = realpath($projectRoot . '/' . $dir);
    if ($path) {
        $allowedPaths[] = $path;
    }
}

// ==========================================
// تحديد الإجراء المطلوب
// ==========================================
$action = $_POST['action'] ?? 'list';
$relPath = $_POST['file'] ?? '';

// ==========================================
// الإجراء: قائمة الملفات
// ==========================================
if ($action === 'list') {
    $filesList = [];
    
    foreach ($allowedDirs as $dir) {
        $dirPath = $projectRoot . '/' . $dir;
        
        if (!is_dir($dirPath)) {
            continue;
        }
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dirPath, FilesystemIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                
                $extension = strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION));
                
                // فقط PHP, JS, CSS
                if (!in_array($extension, ['php', 'js', 'css'], true)) {
                    continue;
                }
                
                $filePath = $file->getPathname();
                $relativePath = str_replace($projectRoot . '/', '', $filePath);
                
                // ✅ استخدام FileHelper للحصول على معلومات الملف
                $fileInfo = FileHelper::getFileInfo($filePath);
                
                $filesList[] = [
                    'path' => $relativePath,
                    'full_path' => $filePath,
                    'name' => $file->getFilename(),
                    'extension' => $extension,
                    'size' => $fileInfo['size_formatted'],
                    'modified' => $fileInfo['modified_date'],
                    'is_writable' => $fileInfo['is_writable']
                ];
            }
        } catch (Exception $e) {
            // تجاهل أخطاء القراءة
            continue;
        }
    }
    
    // ترتيب حسب المسار
    usort($filesList, function($a, $b) {
        return strcmp($a['path'], $b['path']);
    });
    
    echo json_encode([
        'ok' => true,
        'files' => $filesList,
        'total' => count($filesList)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// الإجراء: قراءة ملف
// ==========================================
if ($action === 'get') {
    if (empty($relPath)) {
        sendError('المسار مطلوب', 'PATH_REQUIRED');
    }
    
    $fullPath = $projectRoot . '/' . $relPath;
    
    // ✅ استخدام FileHelper للتحقق من المسار
    $validation = FileHelper::validateFilePath($fullPath, $allowedPaths);
    
    if (!$validation['valid']) {
        sendError($validation['error'], $validation['error_code']);
    }
    
    $realPath = $validation['real_path'];
    
    // ✅ استخدام FileHelper لقراءة المحتوى
    $readResult = FileHelper::readFile($realPath, $allowedPaths);
    
    if (!$readResult['success']) {
        sendError($readResult['error'], $readResult['error_code']);
    }
    
    // ✅ استخدام FileHelper للحصول على معلومات الملف
    $fileInfo = FileHelper::getFileInfo($realPath);
    
    echo json_encode([
        'ok' => true,
        'code' => $readResult['content'],
        'path' => $realPath,
        'file_info' => [
            'name' => $fileInfo['name'],
            'size' => $fileInfo['size_formatted'],
            'extension' => $fileInfo['extension'],
            'modified' => $fileInfo['modified_date'],
            'is_writable' => $fileInfo['is_writable'],
            'permissions' => $fileInfo['permissions']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// الإجراء: حفظ ملف
// ==========================================
if ($action === 'save') {
    if (empty($relPath)) {
        sendError('المسار مطلوب', 'PATH_REQUIRED');
    }
    
    $fullPath = $projectRoot . '/' . $relPath;
    
    // ✅ استخدام FileHelper للتحقق من المسار
    $validation = FileHelper::validateFilePath($fullPath, $allowedPaths);
    
    if (!$validation['valid']) {
        sendError($validation['error'], $validation['error_code']);
    }
    
    $realPath = $validation['real_path'];
    
    // منع حفظ ملفات محمية
    if (preg_match('~/(?:\.htaccess|\.user\.ini|\.env)$~', $realPath)) {
        sendError('لا يمكن تعديل هذا الملف', 'PROTECTED_FILE');
    }
    
    $newCode = (string)($_POST['code'] ?? '');
    
    if (empty($newCode)) {
        sendError('المحتوى مطلوب', 'CONTENT_REQUIRED');
    }
    
    // فحص صياغة PHP إذا كان الملف PHP
    $extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
    $lintCheck = null;
    
    if ($extension === 'php' && function_exists('shell_exec')) {
        $tempFile = sys_get_temp_dir() . '/php_lint_' . uniqid() . '.php';
        file_put_contents($tempFile, $newCode);
        
        $lintResult = shell_exec('php -l ' . escapeshellarg($tempFile) . ' 2>&1');
        @unlink($tempFile);
        
        if ($lintResult && stripos($lintResult, 'No syntax errors detected') === false) {
            sendError('خطأ في صياغة PHP: ' . trim($lintResult), 'SYNTAX_ERROR');
        }
        
        $lintCheck = 'passed';
    }
    
    // إنشاء نسخة احتياطية
    $backupDir = $projectRoot . '/storage/code_backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    
    $backupFileName = basename($realPath) . '.bak_' . date('Ymd_His');
    $backupPath = $backupDir . '/' . $backupFileName;
    $backupCreated = false;
    
    if (file_exists($realPath)) {
        $backupCreated = @copy($realPath, $backupPath);
    }
    
    // ✅ استخدام FileHelper للكتابة
    $writeResult = FileHelper::writeFile($realPath, $newCode, $allowedPaths, false);
    
    if (!$writeResult['success']) {
        sendError($writeResult['error'], $writeResult['error_code']);
    }
    
    // تسجيل النشاط
    try {
        $pdo = DB::pdo();
        $stmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at) 
            VALUES (?, 'code_fix_save', ?, NOW())
        ");
        $stmt->execute([
            $_SESSION['uid'],
            json_encode([
                'path' => $realPath,
                'size' => strlen($newCode),
                'backup' => $backupFileName,
                'lint_check' => $lintCheck
            ])
        ]);
    } catch (Throwable $e) {
        // تجاهل أخطاء التسجيل
    }
    
    echo json_encode([
        'ok' => true,
        'message' => 'تم حفظ الملف بنجاح',
        'path' => $realPath,
        'backup' => [
            'created' => $backupCreated,
            'filename' => $backupFileName
        ],
        'lint_check' => $lintCheck,
        'size' => FileHelper::formatFileSize(strlen($newCode))
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// الإجراء: مسح ملفات النسخ الاحتياطي القديمة
// ==========================================
if ($action === 'cleanup_backups') {
    $backupDir = $projectRoot . '/storage/code_backups';
    $days = (int)($_POST['days'] ?? 30);
    
    if (!is_dir($backupDir)) {
        echo json_encode([
            'ok' => true,
            'message' => 'لا يوجد مجلد نسخ احتياطية',
            'deleted' => 0
        ]);
        exit;
    }
    
    // ✅ استخدام FileHelper لمسح الملفات القديمة
    $cleanupResult = FileHelper::cleanupOldFiles($backupDir, $days);
    
    echo json_encode([
        'ok' => $cleanupResult['success'],
        'deleted_files' => $cleanupResult['deleted_files'] ?? 0,
        'deleted_size' => $cleanupResult['deleted_size_formatted'] ?? '0 B',
        'message' => 'تم مسح الملفات القديمة بنجاح'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// إجراء غير معروف
// ==========================================
sendError('إجراء غير معروف: ' . $action, 'UNKNOWN_ACTION');