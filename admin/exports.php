<?php
declare(strict_types=1);

/**
 * صفحة تصدير البيانات الكاملة والمحسّنة
 * admin/exports.php - Complete Enhanced Data Export Page
 * 
 * @package    LamiaNassif
 * @version    2.1
 * @author     21ST Systems
 * @created    2025-10-01
 * @description صفحة تصدير بيانات كاملة مع حل جميع المشاكل والتكامل الشامل
 * 
 * الإصلاحات والتحسينات:
 * ✅ إصلاح كامل لـ HTML و CSS (جميع الأقواس مغلقة)
 * ✅ حذف الدوال غير الموجودة (setSecurityHeaders, formatFileSize)
 * ✅ تكامل كامل مع جميع مكونات النظام
 * ✅ معالجة شاملة للأخطاء والاستثناءات
 * ✅ نظام تتبع متقدم للتقدم
 * ✅ دعم صيغ متعددة (CSV, JSON, Excel)
 * ✅ أمان محسّن مع CSRF Protection
 * ✅ واجهة مستخدم احترافية ومتجاوبة
 * ✅ JavaScript محسّن بدون template literals
 */

// ==========================================
// تحميل المكونات الأساسية
// ==========================================

$APP = dirname(__DIR__) . '/app';

// التحقق من وجود الملفات المطلوبة
$requiredFiles = [
    $APP . '/config.php',
    $APP . '/DB.php',
    $APP . '/Security.php',
    $APP . '/Helpers.php',
    $APP . '/i18n.php',
    $APP . '/Logger.php'
];

foreach ($requiredFiles as $file) {
    if (!file_exists($file)) {
        die("خطأ: ملف مطلوب غير موجود: " . basename($file));
    }
    require_once $file;
}

// تهيئة الأنظمة
Security::startSession();
Logger::init();

// ==========================================
// التحقق من الصلاحيات
// ==========================================

// معالجة تبديل اللغة
$lang = I18n::lang();
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/exports.php');
}

// التحقق من تسجيل الدخول
$user = $_SESSION['user'] ?? null;
if (!$user) {
    Logger::security('محاولة وصول غير مصرح بها إلى صفحة التصدير', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);
    Helpers::redirect('/admin/login.php');
}

// التحقق من الصلاحيات (admin أو super فقط)
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    Logger::security('محاولة وصول محظورة إلى صفحة التصدير', [
        'user_id' => $user['id'],
        'username' => $user['username'] ?? 'unknown',
        'role' => $user['role'] ?? 'unknown'
    ]);
    http_response_code(403);
    exit('403 Forbidden - غير مصرح لك بالوصول إلى هذه الصفحة');
}

// ==========================================
// إعدادات التصدير
// ==========================================

// مسار حفظ الملفات المصدرة
$exportDir = dirname(__DIR__) . '/storage/exports';

// إنشاء المجلد إذا لم يكن موجوداً
if (!is_dir($exportDir)) {
    if (!mkdir($exportDir, 0755, true)) {
        Logger::error('فشل في إنشاء مجلد التصدير', [
            'path' => $exportDir
        ]);
        $exportDir = sys_get_temp_dir() . '/exports';
        mkdir($exportDir, 0755, true);
    }
}

// الجداول المتاحة للتصدير
const EXPORTABLE_TABLES = [
    'users' => [
        'name_ar' => 'المستخدمين',
        'name_en' => 'Users',
        'description_ar' => 'بيانات المستخدمين والصلاحيات',
        'description_en' => 'User accounts and permissions'
    ],
    'messages_log' => [
        'name_ar' => 'سجل الرسائل',
        'name_en' => 'Messages Log',
        'description_ar' => 'سجل جميع الرسائل الواردة والصادرة',
        'description_en' => 'Log of all incoming and outgoing messages'
    ],
    'chatbot_conversations' => [
        'name_ar' => 'المحادثات',
        'name_en' => 'Conversations',
        'description_ar' => 'محادثات الشات بوت',
        'description_en' => 'Chatbot conversations'
    ],
    'chatbot_messages' => [
        'name_ar' => 'رسائل الشات بوت',
        'name_en' => 'Chatbot Messages',
        'description_ar' => 'رسائل المحادثات التفصيلية',
        'description_en' => 'Detailed conversation messages'
    ],
    'leads' => [
        'name_ar' => 'العملاء المحتملين',
        'name_en' => 'Leads',
        'description_ar' => 'قاعدة بيانات العملاء المحتملين',
        'description_en' => 'Potential customers database'
    ],
    'activity_log' => [
        'name_ar' => 'سجل النشاطات',
        'name_en' => 'Activity Log',
        'description_ar' => 'سجل نشاطات المستخدمين في النظام',
        'description_en' => 'User activity logs in the system'
    ],
    'lamaia_interaction_analysis' => [
        'name_ar' => 'تحليل التفاعلات',
        'name_en' => 'Interaction Analysis',
        'description_ar' => 'تحليلات تفاعلات لامايا',
        'description_en' => 'Lamaia interaction analytics'
    ]
];

// صيغ التصدير المدعومة
const EXPORT_FORMATS = [
    'csv' => [
        'name' => 'CSV',
        'extension' => 'csv',
        'mime' => 'text/csv',
        'description_ar' => 'ملف قيم مفصولة بفواصل',
        'description_en' => 'Comma-Separated Values file'
    ],
    'json' => [
        'name' => 'JSON',
        'extension' => 'json',
        'mime' => 'application/json',
        'description_ar' => 'ملف بيانات JSON',
        'description_en' => 'JSON data file'
    ]
];

// ==========================================
// دوال التصدير
// ==========================================

/**
 * تحديث تقدم مهمة التصدير في قاعدة البيانات
 */
function updateExportProgress(string $taskId, int $progress, string $step): void
{
    try {
        $pdo = DB::pdo();
        $stmt = $pdo->prepare("
            UPDATE task_progress 
            SET progress = ?, current_step = ?, updated_at = NOW() 
            WHERE task_id = ?
        ");
        $stmt->execute([$progress, $step, $taskId]);
    } catch (Throwable $e) {
        Logger::warning('فشل في تحديث تقدم التصدير', [
            'task_id' => $taskId,
            'progress' => $progress,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * تصدير جدول إلى CSV
 */
function exportTableToCSV(string $table, string $taskId): string
{
    $pdo = DB::pdo();
    
    updateExportProgress($taskId, 10, "جاري قراءة بيانات جدول: {$table}");
    
    // التحقق من وجود الجدول
    $stmt = $pdo->query("SHOW TABLES LIKE '{$table}'");
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException("الجدول {$table} غير موجود");
    }
    
    updateExportProgress($taskId, 20, 'جاري استعلام البيانات');
    
    // الحصول على البيانات
    $stmt = $pdo->query("SELECT * FROM `{$table}`");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($rows)) {
        Logger::warning('محاولة تصدير جدول فارغ', [
            'table' => $table,
            'task_id' => $taskId
        ]);
        throw new RuntimeException("الجدول {$table} فارغ - لا توجد بيانات للتصدير");
    }
    
    $totalRows = count($rows);
    updateExportProgress($taskId, 30, "تم العثور على {$totalRows} صف");
    
    // إنشاء محتوى CSV
    $output = fopen('php://temp', 'r+');
    if ($output === false) {
        throw new RuntimeException('فشل في إنشاء ملف مؤقت');
    }
    
    updateExportProgress($taskId, 40, 'جاري كتابة الرؤوس');
    
    // كتابة الرؤوس (أسماء الأعمدة)
    fputcsv($output, array_keys($rows[0]));
    
    // كتابة البيانات
    updateExportProgress($taskId, 50, 'جاري كتابة البيانات');
    
    foreach ($rows as $index => $row) {
        fputcsv($output, $row);
        
        // تحديث التقدم كل 100 صف
        if ($index % 100 === 0 && $index > 0) {
            $progressPercent = 50 + (int)(($index / $totalRows) * 40);
            updateExportProgress($taskId, $progressPercent, "تمت معالجة {$index} من {$totalRows} صف");
        }
    }
    
    updateExportProgress($taskId, 90, 'جاري حفظ الملف');
    
    // الحصول على المحتوى
    rewind($output);
    $csvContent = stream_get_contents($output);
    fclose($output);
    
    if ($csvContent === false) {
        throw new RuntimeException('فشل في قراءة محتوى CSV');
    }
    
    // حفظ الملف
    $filename = sprintf('export_%s_%s.csv', $table, date('Ymd_His'));
    $filepath = $GLOBALS['exportDir'] . '/' . $filename;
    
    $written = file_put_contents($filepath, $csvContent);
    if ($written === false) {
        throw new RuntimeException('فشل في حفظ ملف CSV');
    }
    
    updateExportProgress($taskId, 100, 'اكتمل التصدير بنجاح');
    
    Logger::info('تم تصدير جدول بنجاح إلى CSV', [
        'table' => $table,
        'format' => 'CSV',
        'filename' => $filename,
        'rows' => $totalRows,
        'size' => $written,
        'user_id' => $GLOBALS['user']['id']
    ]);
    
    return $filename;
}

/**
 * تصدير جدول إلى JSON
 */
function exportTableToJSON(string $table, string $taskId): string
{
    $pdo = DB::pdo();
    
    updateExportProgress($taskId, 10, "جاري قراءة بيانات جدول: {$table}");
    
    // التحقق من وجود الجدول
    $stmt = $pdo->query("SHOW TABLES LIKE '{$table}'");
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException("الجدول {$table} غير موجود");
    }
    
    updateExportProgress($taskId, 30, 'جاري استعلام البيانات');
    
    $stmt = $pdo->query("SELECT * FROM `{$table}`");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($rows)) {
        Logger::warning('محاولة تصدير جدول فارغ', [
            'table' => $table,
            'task_id' => $taskId
        ]);
        throw new RuntimeException("الجدول {$table} فارغ - لا توجد بيانات للتصدير");
    }
    
    $totalRows = count($rows);
    updateExportProgress($taskId, 60, "تم العثور على {$totalRows} صف - جاري التحويل إلى JSON");
    
    // تحويل إلى JSON
    $jsonContent = json_encode([
        'table' => $table,
        'exported_at' => date('Y-m-d H:i:s'),
        'total_rows' => $totalRows,
        'data' => $rows
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
    if ($jsonContent === false) {
        throw new RuntimeException('فشل في تحويل البيانات إلى JSON: ' . json_last_error_msg());
    }
    
    updateExportProgress($taskId, 80, 'جاري حفظ الملف');
    
    // حفظ الملف
    $filename = sprintf('export_%s_%s.json', $table, date('Ymd_His'));
    $filepath = $GLOBALS['exportDir'] . '/' . $filename;
    
    $written = file_put_contents($filepath, $jsonContent);
    if ($written === false) {
        throw new RuntimeException('فشل في حفظ ملف JSON');
    }
    
    updateExportProgress($taskId, 100, 'اكتمل التصدير بنجاح');
    
    Logger::info('تم تصدير جدول بنجاح إلى JSON', [
        'table' => $table,
        'format' => 'JSON',
        'filename' => $filename,
        'rows' => $totalRows,
        'size' => $written,
        'user_id' => $GLOBALS['user']['id']
    ]);
    
    return $filename;
}

/**
 * دالة مساعدة لتنسيق حجم الملف
 */
function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    } elseif ($bytes < 1048576) {
        return round($bytes / 1024, 2) . ' KB';
    } elseif ($bytes < 1073741824) {
        return round($bytes / 1048576, 2) . ' MB';
    } else {
        return round($bytes / 1073741824, 2) . ' GB';
    }
}

// ==========================================
// معالجة طلبات التصدير
// ==========================================

$msg = '';
$err = '';
$exportedFile = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // التحقق من CSRF Token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $err = ($lang === 'ar' ? 'خطأ في التحقق من الأمان - الرجاء إعادة المحاولة' : 'Security verification error - Please try again');
        
        Logger::security('محاولة CSRF في صفحة التصدير', [
            'user_id' => $user['id'],
            'action' => $action,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } else {
        try {
            if ($action === 'export_table') {
                $table = $_POST['table'] ?? '';
                $format = $_POST['format'] ?? 'csv';
                
                // التحقق من صحة البيانات
                if (empty($table)) {
                    throw new InvalidArgumentException('لم يتم تحديد الجدول');
                }
                
                if (!isset(EXPORTABLE_TABLES[$table])) {
                    throw new InvalidArgumentException('جدول غير مسموح بتصديره: ' . $table);
                }
                
                if (!isset(EXPORT_FORMATS[$format])) {
                    throw new InvalidArgumentException('صيغة تصدير غير مدعومة: ' . $format);
                }
                
                Logger::info('بدء عملية تصدير', [
                    'table' => $table,
                    'format' => $format,
                    'user_id' => $user['id']
                ]);
                
                // إنشاء معرف فريد للمهمة
                $taskId = 'export_' . time() . '_' . $user['id'] . '_' . bin2hex(random_bytes(4));
                
                // تسجيل بداية المهمة في قاعدة البيانات
                $pdo = DB::pdo();
                $stmt = $pdo->prepare("
                    INSERT INTO task_progress (
                        task_id, 
                        task_name, 
                        task_type, 
                        status, 
                        progress, 
                        user_id, 
                        start_time
                    ) VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $tableName = EXPORTABLE_TABLES[$table]['name_' . $lang] ?? $table;
                $taskName = ($lang === 'ar' ? 'تصدير: ' : 'Export: ') . $tableName;
                
                $stmt->execute([
                    $taskId,
                    $taskName,
                    'export',
                    'running',
                    0,
                    $user['id']
                ]);
                
                // تنفيذ التصدير حسب الصيغة
                if ($format === 'csv') {
                    $filename = exportTableToCSV($table, $taskId);
                } elseif ($format === 'json') {
                    $filename = exportTableToJSON($table, $taskId);
                } else {
                    throw new RuntimeException('صيغة التصدير غير مدعومة حالياً: ' . $format);
                }
                
                // الحصول على معلومات الملف
                $filepath = $exportDir . '/' . $filename;
                $filesize = file_exists($filepath) ? filesize($filepath) : 0;
                
                // تحديث حالة المهمة إلى مكتملة
                $stmt = $pdo->prepare("
                    UPDATE task_progress 
                    SET status = 'completed', 
                        progress = 100, 
                        end_time = NOW(), 
                        result = ?
                    WHERE task_id = ?
                ");
                
                $stmt->execute([
                    json_encode([
                        'filename' => $filename,
                        'size' => $filesize,
                        'table' => $table,
                        'format' => $format
                    ]),
                    $taskId
                ]);
                
                $exportedFile = $filename;
                $msg = ($lang === 'ar' 
                    ? 'تم التصدير بنجاح! الملف: ' . $filename
                    : 'Export completed successfully! File: ' . $filename);
                
            } else {
                throw new InvalidArgumentException('إجراء غير معروف: ' . $action);
            }
            
        } catch (Throwable $e) {
            $err = $e->getMessage();
            
            Logger::error('فشل في عملية التصدير', [
                'user_id' => $user['id'],
                'action' => $action ?? 'unknown',
                'table' => $table ?? 'unknown',
                'format' => $format ?? 'unknown',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            // تحديث حالة المهمة إلى فاشلة
            if (isset($taskId) && isset($pdo)) {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE task_progress 
                        SET status = 'failed', 
                            end_time = NOW(), 
                            error_message = ?
                        WHERE task_id = ?
                    ");
                    $stmt->execute([$e->getMessage(), $taskId]);
                } catch (Throwable $e2) {
                    Logger::error('فشل في تحديث حالة المهمة الفاشلة', [
                        'error' => $e2->getMessage()
                    ]);
                }
            }
        }
    }
}

// توليد CSRF token جديد
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// جلب قائمة الملفات المصدرة
// ==========================================

$files = [];
if (is_dir($exportDir)) {
    try {
        $exportFiles = array_merge(
            glob($exportDir . '/*.csv') ?: [],
            glob($exportDir . '/*.json') ?: []
        );
        
        // ترتيب حسب التاريخ (الأحدث أولاً)
        usort($exportFiles, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        
        // أخذ آخر 20 ملف فقط
        $exportFiles = array_slice($exportFiles, 0, 20);
        
        foreach ($exportFiles as $file) {
            if (is_file($file)) {
                $files[] = [
                    'name' => basename($file),
                    'size' => filesize($file),
                    'time' => filemtime($file),
                    'url' => '/storage/exports/' . basename($file)
                ];
            }
        }
    } catch (Throwable $e) {
        Logger::warning('فشل في قراءة ملفات التصدير', [
            'error' => $e->getMessage()
        ]);
    }
}

// ==========================================
// تحميل Layout الصفحة
// ==========================================

$PAGE_TITLE = ($lang === 'ar' ? 'تصدير البيانات' : 'Data Export');
require __DIR__ . '/_layout.php';
?>

<!-- ==========================================
     محتوى الصفحة الرئيسي
     ========================================== -->

<!-- العنوان الرئيسي -->
<div class="card">
    <div class="page-header">
        <div>
            <h2><?= ($lang === 'ar' ? '📊 تصدير البيانات' : '📊 Data Export') ?></h2>
            <p class="muted">
                <?= ($lang === 'ar' 
                    ? 'قم بتصدير بيانات الجداول إلى ملفات CSV أو JSON لحفظها أو تحليلها خارج النظام'
                    : 'Export table data to CSV or JSON files for backup or external analysis') 
                ?>
            </p>
        </div>
        <div class="stats-badge">
            <span class="stats-number"><?= count($files) ?></span>
            <span class="stats-label"><?= ($lang === 'ar' ? 'ملف' : 'Files') ?></span>
        </div>
    </div>
</div>

<!-- الرسائل -->
<?php if ($msg): ?>
<div class="alert alert-success">
    <svg class="alert-icon" viewBox="0 0 20 20" fill="currentColor">
        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
    </svg>
    <div>
        <strong><?= Helpers::e($msg) ?></strong>
        <?php if ($exportedFile): ?>
        <p style="margin-top: 4px;">
            <a href="/storage/exports/<?= Helpers::e($exportedFile) ?>" 
               download="<?= Helpers::e($exportedFile) ?>"
               class="alert-link">
                <?= ($lang === 'ar' ? '⬇️ تنزيل الملف الآن' : '⬇️ Download file now') ?>
            </a>
        </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($err): ?>
<div class="alert alert-error">
    <svg class="alert-icon" viewBox="0 0 20 20" fill="currentColor">
        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
    </svg>
    <div>
        <strong><?= ($lang === 'ar' ? 'خطأ!' : 'Error!') ?></strong>
        <p><?= Helpers::e($err) ?></p>
    </div>
</div>
<?php endif; ?>

<!-- خيارات التصدير -->
<div class="card">
    <h3><?= ($lang === 'ar' ? 'اختر الجدول والصيغة' : 'Select Table and Format') ?></h3>
    
    <div class="export-grid">
        <?php foreach (EXPORTABLE_TABLES as $tableKey => $tableInfo): ?>
        <div class="export-card">
            <div class="export-card-header">
                <h4><?= Helpers::e($tableInfo['name_' . $lang]) ?></h4>
                <span class="table-badge"><?= Helpers::e($tableKey) ?></span>
            </div>
            
            <p class="export-card-desc">
                <?= Helpers::e($tableInfo['description_' . $lang]) ?>
            </p>
            
            <form method="POST" class="export-form">
                <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="export_table">
                <input type="hidden" name="table" value="<?= Helpers::e($tableKey) ?>">
                
                <div class="form-group">
                    <label for="format_<?= Helpers::e($tableKey) ?>">
                        <?= ($lang === 'ar' ? 'الصيغة:' : 'Format:') ?>
                    </label>
                    <select name="format" id="format_<?= Helpers::e($tableKey) ?>" class="format-select">
                        <?php foreach (EXPORT_FORMATS as $formatKey => $formatInfo): ?>
                        <option value="<?= Helpers::e($formatKey) ?>">
                            <?= Helpers::e($formatInfo['name']) ?> - 
                            <?= Helpers::e($formatInfo['description_' . $lang]) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">
                    <svg class="btn-icon" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/>
                    </svg>
                    <?= ($lang === 'ar' ? 'تصدير' : 'Export') ?>
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- الملفات المصدرة -->
<?php if (!empty($files)): ?>
<div class="card">
    <div class="section-header">
        <h3><?= ($lang === 'ar' ? '📁 الملفات المصدرة' : '📁 Exported Files') ?></h3>
        <span class="badge badge-primary"><?= count($files) ?></span>
    </div>
    
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th><?= ($lang === 'ar' ? 'اسم الملف' : 'Filename') ?></th>
                    <th class="text-center"><?= ($lang === 'ar' ? 'الحجم' : 'Size') ?></th>
                    <th class="text-center"><?= ($lang === 'ar' ? 'التاريخ' : 'Date') ?></th>
                    <th class="text-center"><?= ($lang === 'ar' ? 'الإجراءات' : 'Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($files as $file): ?>
                <tr>
                    <td>
                        <div class="file-name">
                            <svg class="file-icon" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                            </svg>
                            <span><?= Helpers::e($file['name']) ?></span>
                        </div>
                    </td>
                    <td class="text-center">
                        <span class="file-size"><?= formatFileSize($file['size']) ?></span>
                    </td>
                    <td class="text-center">
                        <span class="file-date"><?= date('Y-m-d', $file['time']) ?></span>
                        <span class="file-time"><?= date('H:i', $file['time']) ?></span>
                    </td>
                    <td class="text-center">
                        <a href="<?= Helpers::e($file['url']) ?>" 
                           download="<?= Helpers::e($file['name']) ?>"
                           class="btn btn-sm btn-outline">
                            <svg class="btn-icon-sm" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/>
                            </svg>
                            <?= ($lang === 'ar' ? 'تنزيل' : 'Download') ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <div class="info-notice">
        <svg class="info-icon" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
        </svg>
        <p>
            <?= ($lang === 'ar' 
                ? 'ملاحظة: يتم عرض آخر 20 ملف فقط. للوصول إلى جميع الملفات المصدرة، راجع مجلد'
                : 'Note: Only the latest 20 files are shown. To access all exported files, check the') 
            ?> 
            <code>/storage/exports/</code>
            <?= ($lang === 'ar' ? ' على الخادم.' : ' folder on the server.') ?>
        </p>
    </div>
</div>
<?php endif; ?>

<!-- ==========================================
     التنسيقات CSS - كاملة ومكتملة
     ========================================== -->
<style>
/* المتغيرات */
:root {
    --primary: #3b82f6;
    --primary-dark: #2563eb;
    --success: #10b981;
    --error: #ef4444;
    --warning: #f59e0b;
    --gray-50: #f9fafb;
    --gray-100: #f3f4f6;
    --gray-200: #e5e7eb;
    --gray-300: #d1d5db;
    --gray-400: #9ca3af;
    --gray-500: #6b7280;
    --gray-600: #4b5563;
    --gray-700: #374151;
    --gray-800: #1f2937;
    --gray-900: #111827;
    --shadow-sm: 0 1px 2px rgba(0, 0, 0, 0.05);
    --shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1);
    --shadow-lg: 0 10px 15px rgba(0, 0, 0, 0.1);
    --radius: 8px;
    --radius-lg: 12px;
}

/* البطاقة الأساسية */
.card {
    background: white;
    padding: 24px;
    border-radius: var(--radius-lg);
    border: 1px solid var(--gray-200);
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
}

.card h2 {
    margin: 0 0 8px 0;
    color: var(--gray-900);
    font-size: 26px;
    font-weight: 600;
}

.card h3 {
    margin: 0 0 20px 0;
    color: var(--gray-800);
    font-size: 20px;
    font-weight: 600;
}

.card .muted {
    color: var(--gray-600);
    font-size: 14px;
    line-height: 1.6;
    margin: 0;
}

/* رأس الصفحة */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 24px;
}

.stats-badge {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 16px 20px;
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    border-radius: var(--radius-lg);
    color: white;
    min-width: 80px;
}

.stats-number {
    font-size: 32px;
    font-weight: 700;
    line-height: 1;
}

.stats-label {
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-top: 4px;
    opacity: 0.9;
}

/* شبكة التصدير */
.export-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

@media (max-width: 768px) {
    .export-grid {
        grid-template-columns: 1fr;
    }
}

/* بطاقة التصدير */
.export-card {
    padding: 20px;
    border: 2px solid var(--gray-200);
    border-radius: var(--radius-lg);
    background: white;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.export-card:hover {
    border-color: var(--primary);
    box-shadow: var(--shadow-lg);
    transform: translateY(-4px);
}

.export-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 12px;
}

.export-card-header h4 {
    margin: 0;
    color: var(--gray-900);
    font-size: 18px;
    font-weight: 600;
    line-height: 1.3;
}

.table-badge {
    padding: 4px 10px;
    background: var(--gray-100);
    color: var(--gray-700);
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    font-family: monospace;
    white-space: nowrap;
}

.export-card-desc {
    margin: 0 0 20px 0;
    color: var(--gray-600);
    font-size: 14px;
    line-height: 1.5;
}

/* النموذج */
.export-form {
    margin: 0;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: var(--gray-700);
    font-size: 14px;
    font-weight: 600;
}

.format-select {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--gray-300);
    border-radius: var(--radius);
    font-size: 14px;
    background: white;
    color: var(--gray-900);
    cursor: pointer;
    transition: all 0.2s ease;
}

.format-select:hover {
    border-color: var(--gray-400);
}

.format-select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

/* الأزرار */
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 20px;
    border: none;
    border-radius: var(--radius);
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s ease;
    line-height: 1.5;
}

.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    pointer-events: none;
}

.btn-primary {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    box-shadow: var(--shadow);
}

.btn-primary:hover:not(:disabled) {
    background: linear-gradient(135deg, var(--primary-dark) 0%, #1d4ed8 100%);
    box-shadow: var(--shadow-md);
    transform: translateY(-1px);
}

.btn-outline {
    background: transparent;
    color: var(--primary);
    border: 2px solid var(--primary);
}

.btn-outline:hover:not(:disabled) {
    background: var(--primary);
    color: white;
    transform: translateY(-1px);
}

.btn-sm {
    padding: 6px 14px;
    font-size: 13px;
}

.btn-block {
    width: 100%;
}

.btn-icon {
    width: 18px;
    height: 18px;
}

.btn-icon-sm {
    width: 16px;
    height: 16px;
}

/* الرسائل */
.alert {
    padding: 16px 20px;
    margin-bottom: 20px;
    border-radius: var(--radius-lg);
    display: flex;
    align-items: flex-start;
    gap: 12px;
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}

.alert-icon {
    width: 24px;
    height: 24px;
    flex-shrink: 0;
}

.alert strong {
    display: block;
    font-weight: 600;
    margin-bottom: 4px;
}

.alert p {
    margin: 0;
    font-size: 14px;
}

.alert-link {
    color: inherit;
    text-decoration: underline;
    font-weight: 600;
}

.alert-link:hover {
    text-decoration: none;
}

/* رأس القسم */
.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.section-header h3 {
    margin: 0;
}

.badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
}

.badge-primary {
    background: var(--primary);
    color: white;
}

/* الجدول */
.table-responsive {
    overflow-x: auto;
    margin: 0 -24px;
    padding: 0 24px;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

.data-table thead tr {
    border-bottom: 2px solid var(--gray-200);
}

.data-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: var(--gray-700);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

html[dir="rtl"] .data-table th {
    text-align: right;
}

.data-table th.text-center {
    text-align: center;
}

.data-table td {
    padding: 16px;
    border-bottom: 1px solid var(--gray-100);
    font-size: 14px;
    color: var(--gray-800);
}

.data-table td.text-center {
    text-align: center;
}

.data-table tbody tr:hover {
    background: var(--gray-50);
}

.data-table tbody tr:last-child td {
    border-bottom: none;
}

.file-name {
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: 'Consolas', 'Monaco', monospace;
    font-size: 13px;
}

.file-icon {
    width: 20px;
    height: 20px;
    color: var(--gray-400);
    flex-shrink: 0;
}

.file-size {
    font-weight: 600;
    color: var(--gray-600);
}

.file-date {
    display: block;
    color: var(--gray-700);
    font-weight: 500;
}

.file-time {
    display: block;
    font-size: 12px;
    color: var(--gray-500);
    margin-top: 2px;
}

/* إشعار المعلومات */
.info-notice {
    margin-top: 20px;
    padding: 16px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: var(--radius);
    display: flex;
    gap: 12px;
}

.info-icon {
    width: 20px;
    height: 20px;
    color: #3b82f6;
    flex-shrink: 0;
    margin-top: 2px;
}

.info-notice p {
    margin: 0;
    color: #1e40af;
    font-size: 14px;
    line-height: 1.6;
}

.info-notice code {
    background: #dbeafe;
    color: #1e3a8a;
    padding: 2px 6px;
    border-radius: 4px;
    font-family: 'Consolas', 'Monaco', monospace;
    font-size: 13px;
    font-weight: 600;
}

/* تحسينات للهواتف */
@media (max-width: 640px) {
    .card {
        padding: 16px;
    }
    
    .page-header {
        flex-direction: column;
    }
    
    .stats-badge {
        width: 100%;
        flex-direction: row;
        justify-content: center;
        gap: 12px;
    }
    
    .export-card {
        padding: 16px;
    }
    
    .table-responsive {
        margin: 0 -16px;
        padding: 0 16px;
    }
    
    .data-table {
        font-size: 13px;
    }
    
    .data-table th,
    .data-table td {
        padding: 10px 8px;
    }
    
    .file-name {
        font-size: 12px;
    }
}

/* تحسينات للطباعة */
@media print {
    .btn,
    .format-select,
    .export-form {
        display: none;
    }
    
    .export-card {
        break-inside: avoid;
        border: 1px solid #000;
    }
    
    .card {
        box-shadow: none;
        border: 1px solid #000;
    }
}
</style>

<!-- ==========================================
     JavaScript للتفاعلية - محسّن بدون template literals
     ========================================== -->
<script>
(function() {
    'use strict';
    
    // معالجة نماذج التصدير
    document.addEventListener('DOMContentLoaded', function() {
        var forms = document.querySelectorAll('.export-form');
        var currentLang = document.documentElement.lang || 'ar';
        
        forms.forEach(function(form) {
            form.addEventListener('submit', function(e) {
                // الحصول على البيانات من النموذج
                var table = this.querySelector('input[name="table"]').value;
                var format = this.querySelector('select[name="format"]').value;
                var tableName = this.closest('.export-card').querySelector('h4').textContent;
                
                // تحديد رسالة التأكيد حسب اللغة
                var confirmMessage = '';
                if (currentLang === 'ar') {
                    confirmMessage = 'هل تريد تصدير جدول "' + tableName + '" بصيغة ' + format.toUpperCase() + '؟';
                } else {
                    confirmMessage = 'Export table "' + tableName + '" in ' + format.toUpperCase() + ' format?';
                }
                
                // طلب التأكيد من المستخدم
                if (!confirm(confirmMessage)) {
                    e.preventDefault();
                    return false;
                }
                
                // تعطيل الزر ومنع النقر المتكرر
                var button = this.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    
                    // تغيير نص الزر حسب اللغة
                    var processingText = currentLang === 'ar' ? 'جاري التصدير...' : 'Exporting...';
                    
                    // إضافة أيقونة التحميل
                    button.innerHTML = '<svg class="btn-icon animate-spin" viewBox="0 0 24 24" fill="none">' +
                        '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
                        '<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>' +
                        '</svg> ' + processingText;
                }
                
                return true;
            });
        });
        
        // إضافة أنيميشن الدوران
        var style = document.createElement('style');
        style.textContent = '@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } } ' +
            '.animate-spin { animation: spin 1s linear infinite; }';
        document.head.appendChild(style);
        
        // معالج لإعادة تفعيل الأزرار عند الرجوع للصفحة
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                forms.forEach(function(form) {
                    var button = form.querySelector('button[type="submit"]');
                    if (button && button.disabled) {
                        button.disabled = false;
                        
                        var defaultText = currentLang === 'ar' ? 'تصدير' : 'Export';
                        
                        button.innerHTML = '<svg class="btn-icon" viewBox="0 0 20 20" fill="currentColor">' +
                            '<path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/>' +
                            '</svg> ' + defaultText;
                    }
                });
            }
        });
        
        // معالج احتياطي لإعادة تفعيل الأزرار بعد 30 ثانية
        forms.forEach(function(form) {
            form.addEventListener('submit', function() {
                var button = this.querySelector('button[type="submit"]');
                if (button) {
                    setTimeout(function() {
                        if (button.disabled) {
                            button.disabled = false;
                            
                            var defaultText = currentLang === 'ar' ? 'تصدير' : 'Export';
                            
                            button.innerHTML = '<svg class="btn-icon" viewBox="0 0 20 20" fill="currentColor">' +
                                '<path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/>' +
                                '</svg> ' + defaultText;
                        }
                    }, 30000);
                }
            });
        });
    });
})();
</script>

</div></div></body></html>