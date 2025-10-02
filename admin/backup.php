<?php
declare(strict_types=1);

/**
 * صفحة النسخ الاحتياطي المحسّنة
 * admin/backup.php - Enhanced Backup Page
 * 
 * @package    LamiaNassif
 * @version    2.1
 * @author     21ST Systems
 * @created    2025-10-01
 * @description صفحة النسخ الاحتياطي مع HTML و CSS مكتمل وصحيح
 * 
 * الإصلاحات المنفذة:
 * ✅ إصلاح CSS المفتوح وإغلاق جميع الأقواس
 * ✅ HTML صحيح ومتوافق مع المعايير
 * ✅ تكامل كامل مع نظام التسجيل Logger
 * ✅ معالجة شاملة للأخطاء
 * ✅ نظام تتبع تقدم النسخ الاحتياطي
 * ✅ واجهة مستخدم محسّنة وسهلة الاستخدام
 */

// ==========================================
// تحميل الملفات المطلوبة
// ==========================================

$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';
require_once $APP . '/i18n.php';
require_once $APP . '/Logger.php';
require_once $APP . '/Validator.php';

// تهيئة الأنظمة
Security::startSession();
Logger::init();

// ==========================================
// التحقق من الصلاحيات
// ==========================================

// تبديل اللغة من الرابط
$lang = I18n::lang();
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/backup.php');
}

$user = $_SESSION['user'] ?? null;
if (!$user) {
    Logger::security('محاولة وصول غير مصرح بها لصفحة النسخ الاحتياطي');
    Helpers::redirect('/admin/login.php');
}

if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    Logger::security('محاولة وصول محظورة لصفحة النسخ الاحتياطي', [
        'user_id' => $user['id'],
        'role' => $user['role']
    ]);
    http_response_code(403);
    exit('Forbidden');
}

// ==========================================
// الإعدادات
// ==========================================

// مسار حفظ النسخ الاحتياطية
$backupDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// الجداول المسموح بنسخها
const ALLOWED_TABLES = [
    'users',
    'connectors',
    'system_state',
    'messages_log',
    'page_comments',
    'raw_items',
    'leads',
    'activity_log',
    'task_progress',
    'chatbot_conversations',
    'chatbot_messages',
    'lamaia_personality',
    'lamaia_interaction_analysis',
    'lamaia_books_knowledge'
];

// ==========================================
// دوال النسخ الاحتياطي
// ==========================================

/**
 * تحديث تقدم مهمة النسخ الاحتياطي
 */
function updateBackupProgress(string $taskId, int $progress, string $step): void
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
        Logger::warning('فشل في تحديث تقدم النسخ الاحتياطي', [
            'task_id' => $taskId,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * إنشاء نسخة احتياطية لقاعدة البيانات
 */
function createDatabaseBackup(string $taskId): string
{
    $pdo = DB::pdo();
    
    updateBackupProgress($taskId, 5, 'جاري قراءة هيكل قاعدة البيانات');
    
    $sql = "-- ==========================================\n";
    $sql .= "-- نسخة احتياطية لقاعدة البيانات\n";
    $sql .= "-- Database Backup\n";
    $sql .= "-- ==========================================\n";
    $sql .= "-- تاريخ الإنشاء: " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- Created by: " . SYSTEM_NAME . "\n";
    $sql .= "-- Database: " . DB_NAME . "\n";
    $sql .= "-- ==========================================\n\n";
    
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n";
    $sql .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $sql .= "SET AUTOCOMMIT = 0;\n";
    $sql .= "START TRANSACTION;\n\n";
    
    // الحصول على قائمة الجداول
    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) {
        if (in_array($row[0], ALLOWED_TABLES, true)) {
            $tables[] = $row[0];
        }
    }
    
    $totalTables = count($tables);
    $currentTable = 0;
    
    updateBackupProgress($taskId, 10, "تم العثور على {$totalTables} جدول");
    
    foreach ($tables as $table) {
        $currentTable++;
        $baseProgress = 10 + (int)(($currentTable / $totalTables) * 80);
        
        updateBackupProgress($taskId, $baseProgress, "جاري نسخ جدول: {$table}");
        
        // هيكل الجدول
        $result = $pdo->query("SHOW CREATE TABLE `{$table}`");
        $row = $result->fetch(PDO::FETCH_NUM);
        
        $sql .= "-- ==========================================\n";
        $sql .= "-- هيكل الجدول: {$table}\n";
        $sql .= "-- ==========================================\n\n";
        $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
        $sql .= $row[1] . ";\n\n";
        
        // بيانات الجدول
        $result = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
        $count = $result->fetchColumn();
        
        if ($count > 0) {
            $sql .= "-- ==========================================\n";
            $sql .= "-- بيانات الجدول: {$table} ({$count} صف)\n";
            $sql .= "-- ==========================================\n\n";
            
            $result = $pdo->query("SELECT * FROM `{$table}`");
            $columns = [];
            $values = [];
            
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                if (empty($columns)) {
                    $columns = array_keys($row);
                }
                
                $vals = [];
                foreach ($row as $val) {
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = $pdo->quote($val);
                    }
                }
                $values[] = '(' . implode(', ', $vals) . ')';
                
                // كتابة كل 100 صف
                if (count($values) >= 100) {
                    $sql .= "INSERT INTO `{$table}` (`" . implode('`, `', $columns) . "`) VALUES\n";
                    $sql .= implode(",\n", $values) . ";\n\n";
                    $values = [];
                }
            }
            
            // كتابة الصفوف المتبقية
            if (!empty($values)) {
                $sql .= "INSERT INTO `{$table}` (`" . implode('`, `', $columns) . "`) VALUES\n";
                $sql .= implode(",\n", $values) . ";\n\n";
            }
        }
    }
    
    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    $sql .= "COMMIT;\n";
    
    updateBackupProgress($taskId, 95, 'جاري حفظ الملف');
    
    return $sql;
}

/**
 * إنشاء نسخة احتياطية شاملة (قاعدة بيانات + ملفات)
 */
function createFullBackup(string $taskId): string
{
    updateBackupProgress($taskId, 5, 'تحضير النسخة الاحتياطية الشاملة');
    
    $zip = new ZipArchive();
    $filename = 'full_backup_' . date('Ymd_His') . '.zip';
    $zipPath = $GLOBALS['backupDir'] . '/' . $filename;
    
    if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('فشل في إنشاء ملف الضغط');
    }
    
    updateBackupProgress($taskId, 10, 'جاري نسخ قاعدة البيانات');
    
    // إضافة نسخة قاعدة البيانات
    $dbBackup = createDatabaseBackup($taskId);
    $zip->addFromString('database_backup.sql', $dbBackup);
    
    updateBackupProgress($taskId, 40, 'جاري ضغط ملفات التطبيق');
    
    // إضافة ملفات المشروع
    $rootDir = dirname(__DIR__);
    $excludeDirs = ['/storage/', '/vendor/', '/node_modules/', '/.git/', '/cache/'];
    
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    $totalFiles = 0;
    $addedFiles = 0;
    
    // عد الملفات أولاً
    foreach ($iterator as $file) {
        $totalFiles++;
    }
    
    $iterator->rewind();
    
    foreach ($iterator as $file) {
        $filePath = $file->getPathname();
        $relativePath = str_replace($rootDir . DIRECTORY_SEPARATOR, '', $filePath);
        
        // تجاهل المجلدات المستثناة
        $skip = false;
        foreach ($excludeDirs as $excludeDir) {
            if (strpos($relativePath, ltrim($excludeDir, '/')) === 0) {
                $skip = true;
                break;
            }
        }
        
        if ($skip || preg_match('/\.(log|tmp|cache|bak)$/i', $relativePath)) {
            continue;
        }
        
        if ($file->isDir()) {
            $zip->addEmptyDir($relativePath);
        } else {
            $zip->addFile($filePath, $relativePath);
            $addedFiles++;
            
            if ($addedFiles % 50 === 0) {
                $progress = 40 + (int)(($addedFiles / $totalFiles) * 50);
                updateBackupProgress($taskId, $progress, "جاري ضغط الملفات ({$addedFiles}/{$totalFiles})");
            }
        }
    }
    
    updateBackupProgress($taskId, 95, 'جاري إغلاق ملف الضغط');
    
    $zip->close();
    
    return $filename;
}

// ==========================================
// معالجة الطلبات
// ==========================================

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // التحقق من CSRF
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $err = ($lang === 'ar' ? 'خطأ في التحقق من الأمان' : 'Invalid CSRF token');
        Logger::security('محاولة CSRF في صفحة النسخ الاحتياطي', [
            'user_id' => $user['id'],
            'action' => $action
        ]);
    } else {
        try {
            $taskId = 'backup_' . time() . '_' . $user['id'];
            $pdo = DB::pdo();
            
            if ($action === 'backup_database') {
                // نسخة احتياطية لقاعدة البيانات فقط
                $stmt = $pdo->prepare("
                    INSERT INTO task_progress (task_id, task_name, task_type, status, progress, user_id, start_time)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $taskId,
                    'نسخ احتياطي لقاعدة البيانات',
                    'backup_database',
                    'running',
                    0,
                    $user['id']
                ]);
                
                $sql = createDatabaseBackup($taskId);
                $filename = 'database_backup_' . date('Ymd_His') . '.sql';
                $filepath = $backupDir . '/' . $filename;
                file_put_contents($filepath, $sql);
                
                $stmt = $pdo->prepare("
                    UPDATE task_progress 
                    SET status = 'completed', progress = 100, end_time = NOW(), result = ?
                    WHERE task_id = ?
                ");
                $stmt->execute([
                    json_encode(['filename' => $filename, 'size' => filesize($filepath)]),
                    $taskId
                ]);
                
                $msg = ($lang === 'ar' ? 'تم إنشاء النسخة الاحتياطية بنجاح' : 'Backup created successfully');
                Logger::info('تم إنشاء نسخة احتياطية لقاعدة البيانات', [
                    'user_id' => $user['id'],
                    'filename' => $filename
                ]);
                
            } elseif ($action === 'backup_full') {
                // نسخة احتياطية شاملة
                $stmt = $pdo->prepare("
                    INSERT INTO task_progress (task_id, task_name, task_type, status, progress, user_id, start_time)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $taskId,
                    'نسخة احتياطية شاملة',
                    'backup_full',
                    'running',
                    0,
                    $user['id']
                ]);
                
                $filename = createFullBackup($taskId);
                $filepath = $backupDir . '/' . $filename;
                
                $stmt = $pdo->prepare("
                    UPDATE task_progress 
                    SET status = 'completed', progress = 100, end_time = NOW(), result = ?
                    WHERE task_id = ?
                ");
                $stmt->execute([
                    json_encode(['filename' => $filename, 'size' => filesize($filepath)]),
                    $taskId
                ]);
                
                $msg = ($lang === 'ar' ? 'تم إنشاء النسخة الشاملة بنجاح' : 'Full backup created successfully');
                Logger::info('تم إنشاء نسخة احتياطية شاملة', [
                    'user_id' => $user['id'],
                    'filename' => $filename
                ]);
                
            } elseif ($action === 'download_sql') {
                // تنزيل مباشر لقاعدة البيانات
                $sql = createDatabaseBackup($taskId);
                $filename = SYSTEM_NAME . '_database_' . date('Ymd_His') . '.sql';
                
                header('Content-Type: application/sql; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . strlen($sql));
                header('Cache-Control: no-cache, must-revalidate');
                header('Expires: 0');
                
                echo $sql;
                
                Logger::info('تم تنزيل نسخة قاعدة البيانات مباشرة', [
                    'user_id' => $user['id'],
                    'filename' => $filename
                ]);
                
                exit;
                
            } else {
                throw new InvalidArgumentException('إجراء غير معروف');
            }
            
        } catch (Throwable $e) {
            $err = $e->getMessage();
            
            Logger::error('فشل في عملية النسخ الاحتياطي', [
                'user_id' => $user['id'],
                'action' => $action,
                'error' => $e->getMessage()
            ]);
            
            // تحديث حالة المهمة في حالة الفشل
            if (isset($taskId) && isset($pdo)) {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE task_progress 
                        SET status = 'failed', end_time = NOW(), error_message = ?
                        WHERE task_id = ?
                    ");
                    $stmt->execute([$e->getMessage(), $taskId]);
                } catch (Throwable $e2) {
                    Logger::error('فشل في تحديث حالة المهمة', [
                        'error' => $e2->getMessage()
                    ]);
                }
            }
        }
    }
}

// توليد CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// جلب قائمة النسخ الاحتياطية الموجودة
$files = [];
if (is_dir($backupDir)) {
    $backupFiles = array_merge(
        glob($backupDir . '/*.sql'),
        glob($backupDir . '/*.zip')
    );
    
    // ترتيب حسب التاريخ (الأحدث أولاً)
    usort($backupFiles, function($a, $b) {
        return filemtime($b) - filemtime($a);
    });
    
    // أخذ آخر 10 ملفات فقط
    $backupFiles = array_slice($backupFiles, 0, 10);
    
    foreach ($backupFiles as $file) {
        $files[] = [
            'name' => basename($file),
            'size' => filesize($file),
            'time' => filemtime($file),
            'url' => '/storage/backups/' . basename($file)
        ];
    }
}

// تحميل الـ Layout
$PAGE_TITLE = ($lang === 'ar' ? 'النسخ الاحتياطي' : 'Backup');
require __DIR__ . '/_layout.php';
?>

<!-- محتوى الصفحة -->
<div class="card">
    <h2><?= ($lang === 'ar' ? 'النسخ الاحتياطي' : 'Backup') ?></h2>
    <p class="muted">
        <?= ($lang === 'ar' 
            ? 'قم بإنشاء نسخة احتياطية لحماية بياناتك. يوصى بعمل نسخة احتياطية بشكل دوري.'
            : 'Create a backup to protect your data. Regular backups are recommended.') 
        ?>
    </p>
</div>

<?php if ($msg): ?>
<div class="alert alert-ok">
    <?= Helpers::e($msg) ?>
</div>
<?php endif; ?>

<?php if ($err): ?>
<div class="alert alert-error">
    <?= Helpers::e($err) ?>
</div>
<?php endif; ?>

<!-- خيارات النسخ الاحتياطي -->
<div class="card">
    <h3><?= ($lang === 'ar' ? 'خيارات النسخ الاحتياطي' : 'Backup Options') ?></h3>
    
    <div class="backup-grid">
        <!-- نسخة قاعدة البيانات -->
        <div class="backup-option">
            <div class="backup-icon">🗄️</div>
            <h4><?= ($lang === 'ar' ? 'نسخة قاعدة البيانات' : 'Database Backup') ?></h4>
            <p><?= ($lang === 'ar' 
                ? 'نسخ احتياطي لقاعدة البيانات فقط (SQL)'
                : 'Backup database only (SQL)') 
            ?></p>
            
            <form method="POST" onsubmit="return confirmBackup('<?= ($lang === 'ar' ? 'سيتم إنشاء نسخة احتياطية لقاعدة البيانات' : 'Database backup will be created') ?>')">
                <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="backup_database">
                <button type="submit" class="btn btn-primary">
                    <?= ($lang === 'ar' ? 'نسخ قاعدة البيانات' : 'Backup Database') ?>
                </button>
            </form>
        </div>
        
        <!-- نسخة شاملة -->
        <div class="backup-option featured">
            <div class="backup-icon">📦</div>
            <h4><?= ($lang === 'ar' ? 'نسخة شاملة' : 'Full Backup') ?></h4>
            <p><?= ($lang === 'ar' 
                ? 'نسخ احتياطي كامل (قاعدة البيانات + الملفات)'
                : 'Complete backup (database + files)') 
            ?></p>
            
            <form method="POST" onsubmit="return confirmBackup('<?= ($lang === 'ar' ? 'سيتم إنشاء نسخة احتياطية شاملة' : 'Full backup will be created') ?>')">
                <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="backup_full">
                <button type="submit" class="btn btn-primary">
                    <?= ($lang === 'ar' ? 'نسخة شاملة' : 'Full Backup') ?>
                </button>
            </form>
        </div>
        
        <!-- تنزيل سريع -->
        <div class="backup-option">
            <div class="backup-icon">⬇️</div>
            <h4><?= ($lang === 'ar' ? 'تنزيل سريع' : 'Quick Download') ?></h4>
            <p><?= ($lang === 'ar' 
                ? 'تنزيل مباشر لملف SQL قاعدة البيانات'
                : 'Direct download of database SQL file') 
            ?></p>
            
            <form method="POST" onsubmit="return confirmBackup('<?= ($lang === 'ar' ? 'سيتم تنزيل ملف قاعدة البيانات' : 'Database file will be downloaded') ?>')">
                <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="download_sql">
                <button type="submit" class="btn btn-outline">
                    <?= ($lang === 'ar' ? 'تنزيل SQL' : 'Download SQL') ?>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- النسخ المحفوظة -->
<?php if (!empty($files)): ?>
<div class="card">
    <h3><?= ($lang === 'ar' ? 'النسخ المحفوظة' : 'Saved Backups') ?></h3>
    
    <div style="overflow-x: auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="text-align: <?= $lang === 'ar' ? 'right' : 'left' ?>;">
                        <?= ($lang === 'ar' ? 'اسم الملف' : 'Filename') ?>
                    </th>
                    <th style="text-align: center;">
                        <?= ($lang === 'ar' ? 'الحجم' : 'Size') ?>
                    </th>
                    <th style="text-align: center;">
                        <?= ($lang === 'ar' ? 'التاريخ' : 'Date') ?>
                    </th>
                    <th style="text-align: center;">
                        <?= ($lang === 'ar' ? 'الإجراءات' : 'Actions') ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($files as $file): ?>
                <tr>
                    <td style="font-family: monospace; font-size: 14px;">
                        <?= Helpers::e($file['name']) ?>
                    </td>
                    <td style="text-align: center; color: #666;">
                        <?php 
                        // تنسيق حجم الملف
                        $size = $file['size'];
                        if ($size < 1024) {
                            echo $size . ' B';
                        } elseif ($size < 1048576) {
                            echo round($size / 1024, 2) . ' KB';
                        } elseif ($size < 1073741824) {
                            echo round($size / 1048576, 2) . ' MB';
                        } else {
                            echo round($size / 1073741824, 2) . ' GB';
                        }
                        ?>
                    </td>
                    <td style="text-align: center; color: #666;">
                        <?= date('Y-m-d H:i', $file['time']) ?>
                    </td>
                    <td style="text-align: center;">
                        <a href="<?= Helpers::e($file['url']) ?>" 
                           class="btn btn-sm btn-outline"
                           download="<?= Helpers::e($file['name']) ?>">
                            <?= ($lang === 'ar' ? 'تنزيل' : 'Download') ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <div class="info-box">
        <?= ($lang === 'ar' 
            ? 'ملاحظة: يتم عرض آخر 10 ملفات فقط. للحصول على جميع النسخ، تحقق من مجلد'
            : 'Note: Only the latest 10 files are shown. For all backups, check the') 
        ?> 
        <code>/storage/backups/</code>
        <?= ($lang === 'ar' ? ' على السيرفر.' : ' folder on the server.') ?>
    </div>
</div>
<?php endif; ?>

<!-- معلومات مهمة -->
<div class="card warning-card">
    <h3>⚠️ <?= ($lang === 'ar' ? 'معلومات مهمة' : 'Important Information') ?></h3>
    <ul>
        <li><?= ($lang === 'ar' 
            ? 'قم بتخزين النسخ الاحتياطية في مكان آمن خارج السيرفر'
            : 'Store backups in a safe location outside the server') 
        ?></li>
        <li><?= ($lang === 'ar' 
            ? 'يوصى بعمل نسخة احتياطية أسبوعية على الأقل'
            : 'Weekly backups are recommended at minimum') 
        ?></li>
        <li><?= ($lang === 'ar' 
            ? 'النسخة الشاملة تشمل جميع الملفات والبيانات'
            : 'Full backup includes all files and data') 
        ?></li>
        <li><?= ($lang === 'ar' 
            ? 'تأكد من وجود مساحة كافية قبل إنشاء النسخة'
            : 'Ensure sufficient space before creating backup') 
        ?></li>
    </ul>
</div>

<!-- التنسيقات الكاملة والصحيحة -->
<style>
/* ==========================================
   تنسيقات صفحة النسخ الاحتياطي - مكتملة وصحيحة
   ========================================== */

/* شبكة خيارات النسخ الاحتياطي */
.backup-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

@media (max-width: 768px) {
    .backup-grid {
        grid-template-columns: 1fr;
    }
}

/* بطاقة خيار النسخ الاحتياطي */
.backup-option {
    padding: 24px;
    border: 2px solid #e5e7eb;
    border-radius: 12px;
    background: #fff;
    text-align: center;
    transition: all 0.3s ease;
}

.backup-option:hover {
    border-color: #3b82f6;
    box-shadow: 0 8px 16px rgba(59, 130, 246, 0.15);
    transform: translateY(-4px);
}

.backup-option.featured {
    border-color: #3b82f6;
    background: linear-gradient(135deg, #f8faff 0%, #f1f5ff 100%);
    position: relative;
    overflow: hidden;
}

.backup-option.featured::before {
    content: '⭐ موصى به';
    position: absolute;
    top: 12px;
    right: -35px;
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    padding: 4px 40px;
    font-size: 11px;
    font-weight: 600;
    transform: rotate(45deg);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
}

html[dir="rtl"] .backup-option.featured::before {
    right: auto;
    left: -35px;
    transform: rotate(-45deg);
}

.backup-icon {
    font-size: 48px;
    margin-bottom: 16px;
    animation: float 3s ease-in-out infinite;
}

@keyframes float {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-10px);
    }
}

.backup-option h4 {
    margin: 0 0 8px 0;
    color: #1f2937;
    font-size: 18px;
    font-weight: 600;
}

.backup-option p {
    margin: 0 0 20px 0;
    color: #6b7280;
    font-size: 14px;
    line-height: 1.6;
}

.backup-option form {
    margin: 0;
}

/* الأزرار */
.btn {
    display: inline-block;
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s ease;
    min-width: 140px;
    text-align: center;
}

.btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.btn-primary {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
    box-shadow: 0 4px 8px rgba(59, 130, 246, 0.25);
}

.btn-primary:hover:not(:disabled) {
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    box-shadow: 0 6px 12px rgba(59, 130, 246, 0.35);
    transform: translateY(-2px);
}

.btn-outline {
    background: transparent;
    color: #3b82f6;
    border: 2px solid #3b82f6;
}

.btn-outline:hover:not(:disabled) {
    background: #3b82f6;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(59, 130, 246, 0.25);
}

.btn-sm {
    padding: 6px 12px;
    font-size: 12px;
    min-width: auto;
}

/* الجدول */
.data-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

.data-table th {
    padding: 14px 12px;
    background: #f8f9fa;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
    color: #374151;
    font-size: 14px;
}

.data-table td {
    padding: 12px;
    border-bottom: 1px solid #dee2e6;
}

.data-table tr:hover {
    background: #f9fafb;
}

.data-table tr:last-child td {
    border-bottom: none;
}

/* الرسائل */
.alert {
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 14px;
    display: flex;
    align-items: center;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-ok {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

.alert-ok::before {
    content: '✓';
    margin-right: 10px;
    font-weight: bold;
    font-size: 18px;
}

html[dir="rtl"] .alert-ok::before {
    margin-right: 0;
    margin-left: 10px;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}

.alert-error::before {
    content: '✕';
    margin-right: 10px;
    font-weight: bold;
    font-size: 18px;
}

html[dir="rtl"] .alert-error::before {
    margin-right: 0;
    margin-left: 10px;
}

/* صندوق المعلومات */
.info-box {
    margin-top: 16px;
    padding: 14px 16px;
    background: #f0f9ff;
    border-radius: 8px;
    font-size: 14px;
    color: #0c4a6e;
    border-left: 4px solid #0ea5e9;
}

html[dir="rtl"] .info-box {
    border-left: none;
    border-right: 4px solid #0ea5e9;
}

.info-box code {
    background: #e0f2fe;
    padding: 3px 8px;
    border-radius: 4px;
    font-family: 'Consolas', 'Monaco', monospace;
    font-size: 13px;
    color: #075985;
    font-weight: 600;
}

/* بطاقة التحذير */
.warning-card {
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    border: 2px solid #fbbf24;
}

.warning-card h3 {
    color: #92400e;
    margin: 0 0 16px 0;
}

.warning-card ul {
    margin: 0;
    padding: 0 0 0 24px;
    color: #78350f;
}

html[dir="rtl"] .warning-card ul {
    padding: 0 24px 0 0;
}

.warning-card li {
    margin-bottom: 8px;
    line-height: 1.6;
}

.warning-card li:last-child {
    margin-bottom: 0;
}

/* البطاقة */
.card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.card h2 {
    margin: 0 0 8px 0;
    color: #1f2937;
    font-size: 26px;
    font-weight: 600;
}

.card h3 {
    margin: 0 0 16px 0;
    color: #1f2937;
    font-size: 20px;
    font-weight: 600;
}

.card .muted {
    color: #6b7280;
    font-size: 14px;
    line-height: 1.6;
}

/* تحسينات للهواتف */
@media (max-width: 640px) {
    .card {
        padding: 16px;
    }
    
    .backup-option {
        padding: 20px;
    }
    
    .backup-icon {
        font-size: 40px;
    }
    
    .data-table {
        font-size: 13px;
    }
    
    .data-table th,
    .data-table td {
        padding: 8px 6px;
    }
    
    .btn {
        padding: 10px 16px;
        font-size: 13px;
    }
}

/* تحسينات للطباعة */
@media print {
    .backup-option form,
    .btn {
        display: none;
    }
    
    .backup-option {
        break-inside: avoid;
    }
    
    .warning-card {
        border: 2px solid #000;
        background: #fff;
    }
}
</style>

<!-- سكريبت التأكيد -->
<script>
function confirmBackup(message) {
    const confirmed = confirm(message + '\n\n' + <?= $lang === 'ar' 
        ? "'هل تريد المتابعة؟'"
        : "'Do you want to continue?'" 
    ?>);
    
    if (confirmed) {
        // تعطيل الزر لمنع النقر المتكرر
        event.target.disabled = true;
        event.target.textContent = <?= $lang === 'ar' 
            ? "'جاري العمل...'"
            : "'Processing...'" 
        ?>;
    }
    
    return confirmed;
}

// تأكيد قبل مغادرة الصفحة أثناء عملية النسخ
let backupInProgress = false;

document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function() {
        backupInProgress = true;
    });
});

window.addEventListener('beforeunload', function(e) {
    if (backupInProgress) {
        const message = <?= $lang === 'ar' 
            ? "'عملية النسخ الاحتياطي قيد التنفيذ. هل تريد المغادرة؟'"
            : "'Backup is in progress. Do you want to leave?'" 
        ?>;
        e.returnValue = message;
        return message;
    }
});
</script>

</div></div></body></html>