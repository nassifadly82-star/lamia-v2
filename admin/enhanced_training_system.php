<?php
/**
 * ===================================================================
 * نظام التدريب التفاعلي المحسّن - Enhanced Training System
 * ===================================================================
 * 
 * نظام آمن ومتقدم لتدريب لامايا نصيف مع:
 * - رفع كتب PDF مع فحص MIME Type الحقيقي
 * - حماية كاملة من رفع ملفات تنفيذية
 * - فحص محتوى الملف وليس الامتداد فقط
 * - ترجمة تلقائية وذكية
 * - محاكاة محادثات متعددة اللغات
 * - نسخ احتياطية تلقائية
 * 
 * @package    21ST Systems
 * @subpackage Admin Training
 * @version    2.0
 * @author     21ST Systems Team
 * @created    2025-09-29
 * 
 * 🔒 الحمايات الأمنية:
 * - فحص MIME Type الحقيقي (Magic Bytes)
 * - منع رفع PHP, EXE, ZIP وجميع الملفات التنفيذية
 * - فحص محتوى PDF فعلياً
 * - حجم محدود ومعقول
 * - مسارات آمنة خارج الويب
 * ===================================================================
 */

declare(strict_types=1);

$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';
require_once $APP . '/i18n.php';

Security::startSession();

// ===================================================================
// تبديل اللغة
// ===================================================================
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/enhanced_training_system.php');
}

$lang = I18n::lang();
$user = $_SESSION['user'] ?? null;

if (!$user) {
    Helpers::redirect('/admin/login.php');
}

// التحقق من الصلاحيات (Admin/Super فقط)
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    exit($lang === 'ar' ? 'غير مصرح' : 'Forbidden');
}

$PAGE_TITLE = ($lang === 'ar' ? 'نظام التدريب التفاعلي' : 'Enhanced Training System');
require __DIR__ . '/_layout.php';

$pdo = DB::pdo();
$msg = $err = '';

// توليد CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ===================================================================
// فئة آمنة لفحص ورفع الملفات - Secure File Upload Handler
// ===================================================================
class SecureFileUploader
{
    // الحد الأقصى لحجم الملف: 50MB
    private const MAX_FILE_SIZE = 50 * 1024 * 1024;
    
    // MIME Types المسموح بها للـ PDF فقط
    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/x-pdf',
    ];
    
    // Magic Bytes للـ PDF (أول 5 بايتات)
    private const PDF_MAGIC_BYTES = '%PDF-';
    
    // الملفات الممنوعة بشكل قاطع (حتى لو تم إعادة تسميتها)
    private const FORBIDDEN_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'phtml', 'phar',
        'exe', 'com', 'bat', 'cmd', 'sh', 'bash',
        'js', 'jar', 'app', 'deb', 'rpm',
        'zip', 'tar', 'gz', 'rar', '7z',
        'sql', 'db', 'sqlite',
        'asp', 'aspx', 'jsp', 'cgi',
        'htaccess', 'htpasswd', 'ini', 'conf'
    ];

    /**
     * التحقق الشامل من صحة وأمان الملف
     */
    public static function validateFile(array $fileInfo): array
    {
        // 1. فحص أخطاء الرفع الأساسية
        if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
            return [
                'valid' => false,
                'error' => self::getUploadErrorMessage($fileInfo['error'])
            ];
        }

        // 2. فحص حجم الملف
        if ($fileInfo['size'] <= 0 || $fileInfo['size'] > self::MAX_FILE_SIZE) {
            return [
                'valid' => false,
                'error' => sprintf(
                    'حجم الملف غير مقبول. الحد الأقصى: %dMB',
                    self::MAX_FILE_SIZE / 1024 / 1024
                )
            ];
        }

        // 3. فحص الامتداد (طبقة أولى)
        $extension = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
        
        if (in_array($extension, self::FORBIDDEN_EXTENSIONS, true)) {
            return [
                'valid' => false,
                'error' => 'نوع الملف ممنوع تماماً لأسباب أمنية'
            ];
        }

        if ($extension !== 'pdf') {
            return [
                'valid' => false,
                'error' => 'يُسمح فقط برفع ملفات PDF'
            ];
        }

        // 4. فحص MIME Type المُعلن
        if (!in_array($fileInfo['type'], self::ALLOWED_MIME_TYPES, true)) {
            return [
                'valid' => false,
                'error' => 'نوع MIME غير مقبول. يجب أن يكون: ' . implode(', ', self::ALLOWED_MIME_TYPES)
            ];
        }

        // 5. فحص MIME Type الحقيقي باستخدام finfo
        $realMimeType = self::detectRealMimeType($fileInfo['tmp_name']);
        
        if (!in_array($realMimeType, self::ALLOWED_MIME_TYPES, true)) {
            return [
                'valid' => false,
                'error' => sprintf(
                    'نوع الملف الحقيقي غير مطابق. تم اكتشاف: %s',
                    $realMimeType
                )
            ];
        }

        // 6. فحص Magic Bytes (التوقيع الثنائي للملف)
        if (!self::verifyPdfMagicBytes($fileInfo['tmp_name'])) {
            return [
                'valid' => false,
                'error' => 'الملف ليس PDF صحيح (فحص التوقيع الثنائي فشل)'
            ];
        }

        // 7. فحص محتوى PDF بشكل أعمق
        $contentCheck = self::deepPdfValidation($fileInfo['tmp_name']);
        if (!$contentCheck['valid']) {
            return $contentCheck;
        }

        // 8. فحص عدم وجود كود PHP مخفي
        if (self::containsPhpCode($fileInfo['tmp_name'])) {
            return [
                'valid' => false,
                'error' => 'تم اكتشاف محتوى مشبوه في الملف'
            ];
        }

        // جميع الفحوصات نجحت
        return [
            'valid' => true,
            'file_size' => $fileInfo['size'],
            'mime_type' => $realMimeType,
            'extension' => $extension
        ];
    }

    /**
     * كشف نوع MIME الحقيقي باستخدام finfo
     */
    private static function detectRealMimeType(string $filePath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            return 'unknown';
        }

        $mimeType = finfo_file($finfo, $filePath);
        finfo_close($finfo);

        return $mimeType ?: 'unknown';
    }

    /**
     * فحص Magic Bytes الخاصة بـ PDF
     */
    private static function verifyPdfMagicBytes(string $filePath): bool
    {
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === self::PDF_MAGIC_BYTES;
    }

    /**
     * فحص عميق لمحتوى PDF
     */
    private static function deepPdfValidation(string $filePath): array
    {
        // قراءة أول 1KB من الملف
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return [
                'valid' => false,
                'error' => 'فشل في قراءة الملف'
            ];
        }

        $content = fread($handle, 1024);
        fclose($handle);

        // التحقق من وجود هيكل PDF أساسي
        if (!preg_match('/%PDF-\d\.\d/', $content)) {
            return [
                'valid' => false,
                'error' => 'بنية PDF غير صحيحة'
            ];
        }

        // التحقق من عدم وجود توقيعات ملفات أخرى
        $forbiddenSignatures = [
            "\x4D\x5A",        // EXE
            "\x50\x4B\x03\x04", // ZIP
            "\x1F\x8B",        // GZIP
            "\x42\x5A\x68",    // BZIP2
            "\x52\x61\x72",    // RAR
            "<?php",           // PHP
            "#!/bin/sh",       // Shell Script
        ];

        foreach ($forbiddenSignatures as $signature) {
            if (strpos($content, $signature) !== false) {
                return [
                    'valid' => false,
                    'error' => 'تم اكتشاف محتوى مشبوه في الملف'
                ];
            }
        }

        return ['valid' => true];
    }

    /**
     * فحص عدم وجود كود PHP مخفي
     */
    private static function containsPhpCode(string $filePath): bool
    {
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return false;
        }

        // قراءة أول 10KB
        $content = fread($handle, 10240);
        fclose($handle);

        // البحث عن علامات PHP
        $phpSignatures = [
            '<?php',
            '<?=',
            '<%',
            '<script language="php">',
            'eval(',
            'exec(',
            'system(',
            'passthru(',
            'shell_exec(',
            'base64_decode(',
        ];

        foreach ($phpSignatures as $signature) {
            if (stripos($content, $signature) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * حفظ الملف بشكل آمن
     */
    public static function saveSecurely(array $fileInfo, string $targetDirectory): array
    {
        // إنشاء اسم ملف آمن وعشوائي
        $secureFileName = self::generateSecureFileName();
        $targetPath = rtrim($targetDirectory, '/') . '/' . $secureFileName;

        // نقل الملف
        if (!move_uploaded_file($fileInfo['tmp_name'], $targetPath)) {
            return [
                'success' => false,
                'error' => 'فشل في حفظ الملف'
            ];
        }

        // تعيين أذونات آمنة
        chmod($targetPath, 0644);

        return [
            'success' => true,
            'file_name' => $secureFileName,
            'file_path' => $targetPath
        ];
    }

    /**
     * توليد اسم ملف آمن وعشوائي
     */
    private static function generateSecureFileName(): string
    {
        return sprintf(
            'book_%s_%s.pdf',
            date('Ymd_His'),
            bin2hex(random_bytes(8))
        );
    }

    /**
     * الحصول على رسالة خطأ الرفع
     */
    private static function getUploadErrorMessage(int $errorCode): string
    {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'الملف كبير جداً (تجاوز حد PHP)',
            UPLOAD_ERR_FORM_SIZE  => 'الملف كبير جداً (تجاوز حد النموذج)',
            UPLOAD_ERR_PARTIAL    => 'تم رفع جزء من الملف فقط',
            UPLOAD_ERR_NO_FILE    => 'لم يتم رفع أي ملف',
            UPLOAD_ERR_NO_TMP_DIR => 'مجلد مؤقت مفقود على السيرفر',
            UPLOAD_ERR_CANT_WRITE => 'فشل في كتابة الملف على القرص',
            UPLOAD_ERR_EXTENSION  => 'امتداد PHP منع الرفع'
        ];

        return $errors[$errorCode] ?? 'خطأ غير معروف في الرفع';
    }
}

// ===================================================================
// معالجة رفع الكتب مع الحماية الكاملة
// ===================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_book') {
    try {
        // التحقق من CSRF Token
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception($lang === 'ar' ? 'رمز الأمان غير صحيح' : 'Invalid security token');
        }

        // التحقق من وجود ملف
        if (!isset($_FILES['book_file']) || $_FILES['book_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception($lang === 'ar' ? 'فشل رفع الملف' : 'File upload failed');
        }

        $file = $_FILES['book_file'];

        // الفحص الأمني الشامل
        $validation = SecureFileUploader::validateFile($file);

        if (!$validation['valid']) {
            throw new Exception($validation['error']);
        }

        // إنشاء مجلد التخزين الآمن (خارج public_html)
        $storageDir = dirname(__DIR__) . '/storage/training_books';
        if (!is_dir($storageDir)) {
            if (!mkdir($storageDir, 0755, true)) {
                throw new Exception($lang === 'ar' ? 'فشل في إنشاء مجلد التخزين' : 'Failed to create storage directory');
            }
        }

        // حفظ الملف بشكل آمن
        $saveResult = SecureFileUploader::saveSecurely($file, $storageDir);

        if (!$saveResult['success']) {
            throw new Exception($saveResult['error']);
        }

        // معالجة بيانات النموذج
        $bookTitle = trim($_POST['book_title'] ?? '');
        if (empty($bookTitle)) {
            $bookTitle = pathinfo($file['name'], PATHINFO_FILENAME);
        }

        $bookLanguage = $_POST['book_language'] ?? 'ar';
        if (!in_array($bookLanguage, ['ar', 'en'], true)) {
            $bookLanguage = 'ar';
        }

        $autoTranslate = isset($_POST['auto_translate']) && $_POST['auto_translate'] === '1';

        // حفظ البيانات في قاعدة البيانات
        $stmt = $pdo->prepare("
            INSERT INTO training_books (
                title,
                original_filename,
                stored_filename,
                file_path,
                file_size,
                mime_type,
                language,
                auto_translate,
                upload_date,
                uploaded_by,
                status
            ) VALUES (
                :title,
                :original_filename,
                :stored_filename,
                :file_path,
                :file_size,
                :mime_type,
                :language,
                :auto_translate,
                NOW(),
                :uploaded_by,
                'pending'
            )
        ");

        $stmt->execute([
            ':title' => $bookTitle,
            ':original_filename' => $file['name'],
            ':stored_filename' => $saveResult['file_name'],
            ':file_path' => $saveResult['file_path'],
            ':file_size' => $validation['file_size'],
            ':mime_type' => $validation['mime_type'],
            ':language' => $bookLanguage,
            ':auto_translate' => $autoTranslate ? 1 : 0,
            ':uploaded_by' => $user['id']
        ]);

        $bookId = $pdo->lastInsertId();

        // جدولة الترجمة التلقائية إذا مفعّلة
        if ($autoTranslate) {
            $targetLang = $bookLanguage === 'ar' ? 'en' : 'ar';
            
            $stmt = $pdo->prepare("
                INSERT INTO translation_queue (
                    book_id,
                    source_language,
                    target_language,
                    status,
                    created_at
                ) VALUES (
                    :book_id,
                    :source_lang,
                    :target_lang,
                    'pending',
                    NOW()
                )
            ");

            $stmt->execute([
                ':book_id' => $bookId,
                ':source_lang' => $bookLanguage,
                ':target_lang' => $targetLang
            ]);
        }

        // تسجيل العملية
        error_log(sprintf(
            '[Training System] Book uploaded successfully | ID: %d | User: %s | File: %s | Size: %d bytes',
            $bookId,
            $user['username'],
            $saveResult['file_name'],
            $validation['file_size']
        ));

        $msg = ($lang === 'ar' ? '✅ تم رفع الكتاب بنجاح' : '✅ Book uploaded successfully');
        
        if ($autoTranslate) {
            $msg .= ($lang === 'ar' ? ' وتم جدولة الترجمة التلقائية' : ' and translation scheduled');
        }

    } catch (Exception $e) {
        $err = $e->getMessage();
        error_log('[Training System] Upload failed: ' . $err);
    }
}

// ===================================================================
// معالجة حذف الكتب
// ===================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_book') {
    try {
        // التحقق من CSRF
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception($lang === 'ar' ? 'رمز الأمان غير صحيح' : 'Invalid security token');
        }

        $bookId = (int)($_POST['book_id'] ?? 0);

        if ($bookId <= 0) {
            throw new Exception($lang === 'ar' ? 'معرّف كتاب غير صحيح' : 'Invalid book ID');
        }

        // جلب بيانات الكتاب
        $stmt = $pdo->prepare("SELECT file_path, stored_filename FROM training_books WHERE id = :id");
        $stmt->execute([':id' => $bookId]);
        $book = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($book) {
            // حذف الملف الفعلي
            if (file_exists($book['file_path'])) {
                unlink($book['file_path']);
            }

            // حذف من قاعدة البيانات
            $stmt = $pdo->prepare("DELETE FROM training_books WHERE id = :id");
            $stmt->execute([':id' => $bookId]);

            $msg = $lang === 'ar' ? '✅ تم حذف الكتاب بنجاح' : '✅ Book deleted successfully';

            error_log(sprintf(
                '[Training System] Book deleted | ID: %d | User: %s | File: %s',
                $bookId,
                $user['username'],
                $book['stored_filename']
            ));
        }
    } catch (Exception $e) {
        $err = $e->getMessage();
        error_log('[Training System] Delete failed: ' . $err);
    }
}

// ===================================================================
// جلب البيانات للعرض
// ===================================================================

// الكتب المرفوعة
$books = [];
try {
    $stmt = $pdo->query("
        SELECT 
            tb.*,
            u.username as uploaded_by_name,
            COUNT(DISTINCT tq.id) as translation_count,
            SUM(CASE WHEN tq.status = 'completed' THEN 1 ELSE 0 END) as completed_translations
        FROM training_books tb
        LEFT JOIN users u ON tb.uploaded_by = u.id
        LEFT JOIN translation_queue tq ON tb.id = tq.book_id
        GROUP BY tb.id
        ORDER BY tb.upload_date DESC
        LIMIT 50
    ");
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[Training System] Failed to fetch books: ' . $e->getMessage());
}

// إحصائيات النظام
$stats = [
    'total_books' => count($books),
    'translated_books' => 0,
    'total_size' => 0
];

foreach ($books as $book) {
    if ($book['completed_translations'] > 0) {
        $stats['translated_books']++;
    }
    $stats['total_size'] += $book['file_size'] ?? 0;
}

?>

<style>
/* تنسيقات الصفحة */
.training-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.header-section {
    background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
    color: white;
    padding: 32px;
    border-radius: 16px;
    margin-bottom: 32px;
}

.header-section h1 {
    margin: 0 0 8px 0;
    font-size: 28px;
}

.header-section p {
    margin: 0;
    opacity: 0.9;
    font-size: 15px;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 32px;
}

.stat-box {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 24px;
    text-align: center;
}

.stat-number {
    font-size: 32px;
    font-weight: bold;
    color: #6366f1;
    margin-bottom: 8px;
}

.stat-label {
    font-size: 13px;
    color: #6b7280;
    font-weight: 500;
}

.upload-section {
    background: white;
    border: 2px dashed #cbd5e1;
    border-radius: 16px;
    padding: 40px;
    margin-bottom: 32px;
}

.upload-section:hover {
    border-color: #6366f1;
    background: #f0f9ff;
}

.upload-icon {
    font-size: 64px;
    margin-bottom: 16px;
    text-align: center;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #374151;
}

.form-control {
    width: 100%;
    padding: 12px 16px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
}

.form-control:focus {
    outline: none;
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
}

.security-info {
    background: #f0fdf4;
    border: 1px solid #86efac;
    border-radius: 8px;
    padding: 12px;
    margin-top: 16px;
    font-size: 13px;
    color: #166534;
}

.security-info strong {
    color: #15803d;
}

.books-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
}

.book-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s;
}

.book-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
}

.book-icon {
    font-size: 48px;
    margin-bottom: 12px;
}

.book-title {
    font-weight: 600;
    font-size: 16px;
    margin-bottom: 12px;
    color: #1f2937;
}

.book-meta {
    font-size: 13px;
    color: #6b7280;
    margin-bottom: 6px;
}

.book-actions {
    display: flex;
    gap: 8px;
    margin-top: 16px;
}

.btn {
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 500;
    font-size: 14px;
    border: none;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    transition: all 0.2s;
}

.btn-primary {
    background: #6366f1;
    color: white;
}

.btn-primary:hover {
    background: #4f46e5;
}

.btn-danger {
    background: #ef4444;
    color: white;
}

.btn-danger:hover {
    background: #dc2626;
}

.btn-sm {
    padding: 6px 12px;
    font-size: 13px;
}

.alert {
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 24px;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}
</style>

<div class="training-container">
    <!-- رأس الصفحة -->
    <div class="header-section">
        <h1>🎓 <?= $lang === 'ar' ? 'نظام التدريب التفاعلي المحمي' : 'Secure Enhanced Training System' ?></h1>
        <p><?= $lang === 'ar' ? 'رفع الكتب مع حماية أمنية متقدمة، ترجمة تلقائية، ومحاكاة السيناريوهات' : 'Upload books with advanced security, auto-translation, and scenario simulation' ?></p>
    </div>

    <?php if ($msg): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($err): ?>
    <div class="alert alert-error"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <!-- الإحصائيات -->
    <div class="stats-row">
        <div class="stat-box">
            <div class="stat-number"><?= $stats['total_books'] ?></div>
            <div class="stat-label"><?= $lang === 'ar' ? 'الكتب المرفوعة' : 'Uploaded Books' ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?= $stats['translated_books'] ?></div>
            <div class="stat-label"><?= $lang === 'ar' ? 'كتب مترجمة' : 'Translated Books' ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?= number_format($stats['total_size'] / 1024 / 1024, 1) ?> MB</div>
            <div class="stat-label"><?= $lang === 'ar' ? 'المساحة المستخدمة' : 'Storage Used' ?></div>
        </div>
    </div>

    <!-- قسم الرفع الآمن -->
    <div class="card">
        <h2>📤 <?= $lang === 'ar' ? 'رفع كتاب جديد (محمي)' : 'Upload New Book (Secure)' ?></h2>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="upload_book">

            <div class="form-group">
                <label><?= $lang === 'ar' ? 'عنوان الكتاب' : 'Book Title' ?></label>
                <input type="text" name="book_title" class="form-control" required 
                       placeholder="<?= $lang === 'ar' ? 'أدخل عنوان الكتاب' : 'Enter book title' ?>">
            </div>

            <div class="form-group">
                <label><?= $lang === 'ar' ? 'لغة الكتاب' : 'Book Language' ?></label>
                <select name="book_language" class="form-control">
                    <option value="ar"><?= $lang === 'ar' ? 'العربية' : 'Arabic' ?></option>
                    <option value="en"><?= $lang === 'ar' ? 'الإنجليزية' : 'English' ?></option>
                </select>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" name="auto_translate" value="1">
                    <?= $lang === 'ar' ? 'ترجمة تلقائية بعد الرفع' : 'Auto-translate after upload' ?>
                </label>
            </div>

            <div class="upload-section">
                <div class="upload-icon">📄</div>
                <input type="file" name="book_file" accept=".pdf" required>
                
                <div class="security-info">
                    <strong>🔒 <?= $lang === 'ar' ? 'حمايات أمنية متقدمة:' : 'Advanced Security Protection:' ?></strong>
                    <ul style="margin: 8px 0 0 0; padding-<?= $lang === 'ar' ? 'right' : 'left' ?>: 20px;">
                        <li><?= $lang === 'ar' ? 'فحص MIME Type الحقيقي (Magic Bytes)' : 'Real MIME Type verification (Magic Bytes)' ?></li>
                        <li><?= $lang === 'ar' ? 'فحص محتوى PDF الفعلي' : 'Actual PDF content verification' ?></li>
                        <li><?= $lang === 'ar' ? 'منع رفع الملفات التنفيذية' : 'Executable files blocked' ?></li>
                        <li><?= $lang === 'ar' ? 'الحد الأقصى: 50MB' : 'Max size: 50MB' ?></li>
                    </ul>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                ⬆️ <?= $lang === 'ar' ? 'رفع الكتاب بأمان' : 'Upload Book Securely' ?>
            </button>
        </form>
    </div>

    <!-- قائمة الكتب -->
    <?php if (!empty($books)): ?>
    <div class="card" style="margin-top: 32px;">
        <h2>📚 <?= $lang === 'ar' ? 'الكتب المرفوعة' : 'Uploaded Books' ?></h2>
        
        <div class="books-grid">
            <?php foreach ($books as $book): ?>
            <div class="book-card">
                <div class="book-icon">📕</div>
                <div class="book-title"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?></div>
                
                <div class="book-meta">
                    <strong><?= $lang === 'ar' ? 'اللغة:' : 'Language:' ?></strong> 
                    <?= strtoupper(htmlspecialchars($book['language'], ENT_QUOTES, 'UTF-8')) ?>
                </div>
                
                <div class="book-meta">
                    <strong><?= $lang === 'ar' ? 'الحجم:' : 'Size:' ?></strong>
                    <?= number_format($book['file_size'] / 1024 / 1024, 2) ?> MB
                </div>
                
                <div class="book-meta">
                    <strong><?= $lang === 'ar' ? 'رفع بواسطة:' : 'Uploaded by:' ?></strong>
                    <?= htmlspecialchars($book['uploaded_by_name'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                
                <div class="book-meta">
                    <strong><?= $lang === 'ar' ? 'التاريخ:' : 'Date:' ?></strong>
                    <?= date('Y-m-d H:i', strtotime($book['upload_date'])) ?>
                </div>

                <div class="book-actions">
                    <form method="post" style="display: inline;" 
                          onsubmit="return confirm('<?= $lang === 'ar' ? 'هل أنت متأكد من الحذف؟' : 'Are you sure you want to delete?' ?>')">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="delete_book">
                        <input type="hidden" name="book_id" value="<?= (int)$book['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">
                            🗑️ <?= $lang === 'ar' ? 'حذف' : 'Delete' ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<p class="muted" style="text-align: center; margin-top: 32px;">
    🔒 <?= $lang === 'ar' ? 'جميع الملفات محمية بفحوصات أمنية متقدمة' : 'All files protected with advanced security checks' ?>
</p>

</main>
</div>
</div>
</body>
</html>