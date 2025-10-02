<?php
/**
 * API فحص الكود - Code Scanning API
 * 
 * واجهة برمجية لفحص جميع ملفات PHP في المشروع والتحقق من صحة الصياغة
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
$allowedDirs = [
    realpath($projectRoot . '/app'),
    realpath($projectRoot . '/admin'),
    realpath($projectRoot . '/adapters'),
    realpath($projectRoot . '/scraper'),
    realpath($projectRoot . '/personality'),
    realpath($projectRoot . '/integrations')
];

// إزالة القيم الفارغة
$allowedDirs = array_filter($allowedDirs);

// ==========================================
// جمع جميع ملفات PHP من المسارات المسموح بها
// ==========================================
$phpFiles = [];
$totalSize = 0;
$scanStartTime = microtime(true);

foreach ($allowedDirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            
            $path = $file->getPathname();
            
            // فقط ملفات PHP
            if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            
            $realPath = realpath($path);
            if (!$realPath) {
                continue;
            }
            
            // التحقق من أن المسار ضمن المسارات المسموح بها
            $isAllowed = false;
            foreach ($allowedDirs as $allowedDir) {
                if (strpos($realPath, $allowedDir) === 0) {
                    $isAllowed = true;
                    break;
                }
            }
            
            if (!$isAllowed) {
                continue;
            }
            
            $phpFiles[] = $realPath;
            $totalSize += $file->getSize();
        }
    } catch (Exception $e) {
        // تجاهل أخطاء القراءة واستمر
        continue;
    }
}

// ==========================================
// فحص كل ملف PHP
// ==========================================
$results = [];
$hasShell = function_exists('shell_exec');
$totalFiles = count($phpFiles);
$filesWithErrors = 0;
$filesOk = 0;

foreach ($phpFiles as $filePath) {
    $relativePath = str_replace($projectRoot . '/', '', $filePath);
    
    $fileResult = [
        'path' => $filePath,
        'rel' => $relativePath,
        'ok' => true,
        'err' => null
    ];
    
    // ✅ استخدام FileHelper للحصول على معلومات الملف
    $fileInfo = FileHelper::getFileInfo($filePath);
    $fileResult['size'] = $fileInfo['size_formatted'] ?? 'N/A';
    $fileResult['modified'] = $fileInfo['modified_date'] ?? 'N/A';
    
    // فحص صياغة PHP إذا كان shell_exec متاحاً
    if ($hasShell) {
        $lintCommand = 'php -l ' . escapeshellarg($filePath) . ' 2>&1';
        $lintResult = shell_exec($lintCommand);
        
        if (!is_string($lintResult)) {
            $lintResult = '';
        }
        
        if (stripos($lintResult, 'No syntax errors detected') === false) {
            $fileResult['ok'] = false;
            $fileResult['err'] = trim($lintResult);
            $filesWithErrors++;
        } else {
            $filesOk++;
        }
    } else {
        // إذا لم يكن shell_exec متاحاً، نحاول include للفحص
        try {
            $content = file_get_contents($filePath);
            if ($content === false) {
                $fileResult['ok'] = false;
                $fileResult['err'] = 'فشل في قراءة الملف';
                $filesWithErrors++;
            } else {
                // فحص بسيط للأخطاء الشائعة
                if (preg_match('/\b(syntax\s+error|parse\s+error|fatal\s+error)\b/i', $content)) {
                    $fileResult['ok'] = false;
                    $fileResult['err'] = 'يحتوي على أخطاء محتملة';
                    $filesWithErrors++;
                } else {
                    $filesOk++;
                }
            }
        } catch (Exception $e) {
            $fileResult['ok'] = false;
            $fileResult['err'] = $e->getMessage();
            $filesWithErrors++;
        }
    }
    
    $results[] = $fileResult;
}

// ==========================================
// قراءة سجل الأخطاء
// ==========================================
$errorLog = '';
$errorLogPath = $projectRoot . '/error_log';

if (is_file($errorLogPath) && is_readable($errorLogPath)) {
    $logLines = @file($errorLogPath);
    if ($logLines !== false) {
        // آخر 200 سطر
        $tailLines = array_slice($logLines, -200);
        $errorLog = implode('', $tailLines);
    }
}

// ==========================================
// حساب وقت الفحص
// ==========================================
$scanDuration = round(microtime(true) - $scanStartTime, 2);

// ==========================================
// تسجيل النشاط
// ==========================================
try {
    $pdo = DB::pdo();
    $stmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, 'code_scan', ?, NOW())
    ");
    $stmt->execute([
        $_SESSION['uid'],
        json_encode([
            'total_files' => $totalFiles,
            'files_ok' => $filesOk,
            'files_with_errors' => $filesWithErrors,
            'scan_duration' => $scanDuration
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
    'files' => $results,
    'error_log' => $errorLog,
    'summary' => [
        'total_files' => $totalFiles,
        'files_ok' => $filesOk,
        'files_with_errors' => $filesWithErrors,
        'total_size' => FileHelper::formatFileSize($totalSize),
        'scan_duration' => $scanDuration . ' seconds',
        'shell_exec_available' => $hasShell
    ],
    'scanned_directories' => array_map(function($dir) use ($projectRoot) {
        return str_replace($projectRoot . '/', '', $dir);
    }, $allowedDirs),
    'timestamp' => date('Y-m-d H:i:s')
], JSON_UNESCAPED_UNICODE);