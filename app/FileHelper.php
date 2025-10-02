<?php
/**
 * FileHelper - دوال مشتركة لمعالجة الملفات
 * Shared File Processing Functions
 * 
 * يحتوي على دوال مشتركة للتحقق من الملفات، رفعها، ومعالجتها
 * لتجنب تكرار الكود في أماكن متعددة
 * 
 * @package    LamiaNassif
 * @subpackage Core
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

class FileHelper
{
    /**
     * أنواع الملفات المدعومة
     */
    private const SUPPORTED_FORMATS = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'xls' => ['application/vnd.ms-excel']
    ];

    /**
     * الحد الأقصى لحجم الملف (بالبايت)
     */
    private const MAX_FILE_SIZE = 50 * 1024 * 1024; // 50MB

    /**
     * التحقق من صحة ملف مرفوع
     * 
     * @param array $fileInfo معلومات الملف من $_FILES
     * @param array $options خيارات التحقق الإضافية
     * @return array نتيجة التحقق
     */
    public static function validateUploadedFile(array $fileInfo, array $options = []): array
    {
        // دمج الخيارات الافتراضية
        $options = array_merge([
            'max_size' => self::MAX_FILE_SIZE,
            'allowed_extensions' => array_keys(self::SUPPORTED_FORMATS),
            'require_mime_check' => true
        ], $options);

        // التحقق من وجود الملف
        if (empty($fileInfo) || !isset($fileInfo['error'])) {
            return [
                'valid' => false,
                'error' => 'معلومات الملف غير صحيحة',
                'error_code' => 'INVALID_FILE_INFO'
            ];
        }

        // التحقق من أخطاء الرفع
        if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
            return [
                'valid' => false,
                'error' => self::getUploadErrorMessage($fileInfo['error']),
                'error_code' => 'UPLOAD_ERROR_' . $fileInfo['error']
            ];
        }

        // التحقق من حجم الملف
        if ($fileInfo['size'] > $options['max_size']) {
            $maxSizeMB = round($options['max_size'] / 1024 / 1024, 2);
            return [
                'valid' => false,
                'error' => "حجم الملف كبير جداً. الحد الأقصى: {$maxSizeMB} MB",
                'error_code' => 'FILE_TOO_LARGE',
                'max_size' => $options['max_size'],
                'file_size' => $fileInfo['size']
            ];
        }

        // التحقق من أن الملف ليس فارغاً
        if ($fileInfo['size'] === 0) {
            return [
                'valid' => false,
                'error' => 'الملف فارغ',
                'error_code' => 'EMPTY_FILE'
            ];
        }

        // التحقق من امتداد الملف
        $fileExtension = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
        if (!in_array($fileExtension, $options['allowed_extensions'], true)) {
            return [
                'valid' => false,
                'error' => 'نوع الملف غير مدعوم. الأنواع المدعومة: ' . implode(', ', $options['allowed_extensions']),
                'error_code' => 'UNSUPPORTED_EXTENSION',
                'file_extension' => $fileExtension,
                'allowed' => $options['allowed_extensions']
            ];
        }

        // التحقق من MIME type
        if ($options['require_mime_check']) {
            $allowedMimeTypes = self::SUPPORTED_FORMATS[$fileExtension] ?? [];
            if (!empty($allowedMimeTypes) && !in_array($fileInfo['type'], $allowedMimeTypes, true)) {
                return [
                    'valid' => false,
                    'error' => 'نوع الملف غير صحيح',
                    'error_code' => 'INVALID_MIME_TYPE',
                    'detected_mime' => $fileInfo['type'],
                    'expected_mime' => $allowedMimeTypes
                ];
            }
        }

        // كل شيء على ما يرام
        return [
            'valid' => true,
            'file_info' => [
                'name' => $fileInfo['name'],
                'size' => $fileInfo['size'],
                'extension' => $fileExtension,
                'mime_type' => $fileInfo['type']
            ]
        ];
    }

    /**
     * الحصول على رسالة خطأ الرفع بالعربية
     * 
     * @param int $errorCode كود الخطأ من PHP
     * @return string رسالة الخطأ
     */
    public static function getUploadErrorMessage(int $errorCode): string
    {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'الملف كبير جداً (تجاوز حد upload_max_filesize)',
            UPLOAD_ERR_FORM_SIZE => 'الملف كبير جداً (تجاوز حد MAX_FILE_SIZE)',
            UPLOAD_ERR_PARTIAL => 'تم رفع جزء من الملف فقط',
            UPLOAD_ERR_NO_FILE => 'لم يتم رفع أي ملف',
            UPLOAD_ERR_NO_TMP_DIR => 'مجلد مؤقت مفقود على السيرفر',
            UPLOAD_ERR_CANT_WRITE => 'فشل في كتابة الملف على القرص',
            UPLOAD_ERR_EXTENSION => 'امتداد PHP منع الرفع'
        ];

        return $errors[$errorCode] ?? "خطأ غير معروف (كود: {$errorCode})";
    }

    /**
     * حفظ ملف مرفوع بشكل آمن
     * 
     * @param array $fileInfo معلومات الملف من $_FILES
     * @param string $targetDir المجلد الهدف
     * @param array $options خيارات الحفظ
     * @return array نتيجة الحفظ
     */
    public static function saveUploadedFile(array $fileInfo, string $targetDir, array $options = []): array
    {
        try {
            // التحقق من صحة الملف أولاً
            $validation = self::validateUploadedFile($fileInfo, $options);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'error' => $validation['error'],
                    'error_code' => $validation['error_code'] ?? 'VALIDATION_FAILED'
                ];
            }

            // إنشاء المجلد إذا لم يكن موجوداً
            if (!is_dir($targetDir)) {
                if (!mkdir($targetDir, 0755, true)) {
                    return [
                        'success' => false,
                        'error' => 'فشل في إنشاء مجلد التخزين',
                        'error_code' => 'MKDIR_FAILED'
                    ];
                }
            }

            // التحقق من أن المجلد قابل للكتابة
            if (!is_writable($targetDir)) {
                return [
                    'success' => false,
                    'error' => 'مجلد التخزين غير قابل للكتابة',
                    'error_code' => 'DIR_NOT_WRITABLE'
                ];
            }

            // إنشاء اسم ملف فريد
            $fileExtension = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
            $uniquePrefix = $options['prefix'] ?? 'file';
            $fileName = $uniquePrefix . '_' . uniqid() . '_' . time() . '.' . $fileExtension;
            $targetPath = rtrim($targetDir, '/') . '/' . $fileName;

            // نقل الملف
            if (!move_uploaded_file($fileInfo['tmp_name'], $targetPath)) {
                return [
                    'success' => false,
                    'error' => 'فشل في حفظ الملف',
                    'error_code' => 'MOVE_FAILED'
                ];
            }

            // تعيين الصلاحيات المناسبة
            chmod($targetPath, 0644);

            return [
                'success' => true,
                'file_path' => $targetPath,
                'file_name' => $fileName,
                'original_name' => $fileInfo['name'],
                'file_size' => $fileInfo['size'],
                'extension' => $fileExtension,
                'mime_type' => $fileInfo['type']
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => 'خطأ في حفظ الملف: ' . $e->getMessage(),
                'error_code' => 'EXCEPTION'
            ];
        }
    }

    /**
     * التحقق من صحة المسار وأنه ضمن القائمة المسموح بها
     * 
     * @param string $path المسار المطلوب التحقق منه
     * @param array $allowedPaths قائمة المسارات المسموح بها
     * @return array نتيجة التحقق
     */
    public static function validateFilePath(string $path, array $allowedPaths): array
    {
        // تحويل المسار إلى مسار حقيقي
        $realPath = realpath($path);

        // التحقق من وجود المسار
        if ($realPath === false) {
            return [
                'valid' => false,
                'error' => 'الملف غير موجود',
                'error_code' => 'FILE_NOT_FOUND',
                'path' => $path
            ];
        }

        // التحقق من أن المسار ضمن القائمة المسموح بها
        $isAllowed = false;
        foreach ($allowedPaths as $allowedPath) {
            $allowedRealPath = realpath($allowedPath);
            if ($allowedRealPath && strpos($realPath, $allowedRealPath) === 0) {
                $isAllowed = true;
                break;
            }
        }

        if (!$isAllowed) {
            return [
                'valid' => false,
                'error' => 'الوصول إلى هذا الملف غير مسموح',
                'error_code' => 'PATH_NOT_ALLOWED',
                'path' => $path
            ];
        }

        return [
            'valid' => true,
            'real_path' => $realPath
        ];
    }

    /**
     * قراءة محتوى ملف بشكل آمن
     * 
     * @param string $path مسار الملف
     * @param array $allowedPaths قائمة المسارات المسموح بها
     * @return array نتيجة القراءة
     */
    public static function readFile(string $path, array $allowedPaths): array
    {
        // التحقق من صحة المسار
        $validation = self::validateFilePath($path, $allowedPaths);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => $validation['error'],
                'error_code' => $validation['error_code']
            ];
        }

        $realPath = $validation['real_path'];

        // التحقق من أن الملف قابل للقراءة
        if (!is_readable($realPath)) {
            return [
                'success' => false,
                'error' => 'الملف غير قابل للقراءة',
                'error_code' => 'FILE_NOT_READABLE'
            ];
        }

        // قراءة المحتوى
        $content = @file_get_contents($realPath);
        if ($content === false) {
            return [
                'success' => false,
                'error' => 'فشل في قراءة الملف',
                'error_code' => 'READ_FAILED'
            ];
        }

        return [
            'success' => true,
            'content' => $content,
            'path' => $realPath,
            'size' => filesize($realPath)
        ];
    }

    /**
     * كتابة محتوى إلى ملف بشكل آمن
     * 
     * @param string $path مسار الملف
     * @param string $content المحتوى
     * @param array $allowedPaths قائمة المسارات المسموح بها
     * @param bool $createBackup إنشاء نسخة احتياطية
     * @return array نتيجة الكتابة
     */
    public static function writeFile(
        string $path, 
        string $content, 
        array $allowedPaths, 
        bool $createBackup = true
    ): array {
        // التحقق من صحة المسار
        $validation = self::validateFilePath($path, $allowedPaths);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => $validation['error'],
                'error_code' => $validation['error_code']
            ];
        }

        $realPath = $validation['real_path'];

        // التحقق من أن الملف قابل للكتابة
        if (!is_writable($realPath)) {
            return [
                'success' => false,
                'error' => 'الملف غير قابل للكتابة',
                'error_code' => 'FILE_NOT_WRITABLE'
            ];
        }

        // إنشاء نسخة احتياطية
        if ($createBackup && file_exists($realPath)) {
            $backupDir = dirname($realPath) . '/.backups';
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            $backupPath = $backupDir . '/' . basename($realPath) . '.bak_' . date('Ymd_His');
            @copy($realPath, $backupPath);
        }

        // كتابة المحتوى
        if (@file_put_contents($realPath, $content) === false) {
            return [
                'success' => false,
                'error' => 'فشل في كتابة الملف',
                'error_code' => 'WRITE_FAILED'
            ];
        }

        return [
            'success' => true,
            'path' => $realPath,
            'size' => strlen($content),
            'backup_created' => $createBackup
        ];
    }

    /**
     * الحصول على معلومات تفصيلية عن ملف
     * 
     * @param string $path مسار الملف
     * @return array معلومات الملف
     */
    public static function getFileInfo(string $path): array
    {
        if (!file_exists($path)) {
            return [
                'exists' => false,
                'error' => 'الملف غير موجود'
            ];
        }

        return [
            'exists' => true,
            'name' => basename($path),
            'extension' => pathinfo($path, PATHINFO_EXTENSION),
            'size' => filesize($path),
            'size_formatted' => self::formatFileSize(filesize($path)),
            'mime_type' => mime_content_type($path),
            'is_readable' => is_readable($path),
            'is_writable' => is_writable($path),
            'modified_time' => filemtime($path),
            'modified_date' => date('Y-m-d H:i:s', filemtime($path)),
            'permissions' => substr(sprintf('%o', fileperms($path)), -4)
        ];
    }

    /**
     * تنسيق حجم الملف بشكل قابل للقراءة
     * 
     * @param int $bytes الحجم بالبايت
     * @return string الحجم المنسق
     */
    public static function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }

    /**
     * مسح الملفات القديمة من مجلد
     * 
     * @param string $directory المجلد
     * @param int $olderThanDays عدد الأيام
     * @return array نتيجة المسح
     */
    public static function cleanupOldFiles(string $directory, int $olderThanDays = 30): array
    {
        if (!is_dir($directory)) {
            return [
                'success' => false,
                'error' => 'المجلد غير موجود'
            ];
        }

        $deletedFiles = 0;
        $deletedSize = 0;
        $threshold = time() - ($olderThanDays * 86400);

        $files = glob($directory . '/*');
        foreach ($files as $file) {
            if (is_file($file) && filemtime($file) < $threshold) {
                $fileSize = filesize($file);
                if (@unlink($file)) {
                    $deletedFiles++;
                    $deletedSize += $fileSize;
                }
            }
        }

        return [
            'success' => true,
            'deleted_files' => $deletedFiles,
            'deleted_size' => $deletedSize,
            'deleted_size_formatted' => self::formatFileSize($deletedSize)
        ];
    }
}