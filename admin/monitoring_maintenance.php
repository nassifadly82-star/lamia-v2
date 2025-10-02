<?php
/**
 * نظام المراقبة والصيانة - لامايا نصيف 2.0
 * Monitoring & Maintenance System
 * 
 * نظام شامل لمراقبة صحة النظام وأدائه مع صيانة تلقائية
 * وتقارير مفصلة عن استخدام الموارد والأخطاء
 * 
 * @package    LamiaNassif
 * @subpackage Admin
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-09-29
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

Security::startSession();

/* تبديل اللغة */
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/monitoring_maintenance.php');
}

$lang = I18n::lang();
$user = $_SESSION['user'] ?? null;
if (!$user) { 
    Helpers::redirect('/admin/login.php'); 
}

// التحقق من الصلاحيات - للإدمن فقط
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    exit($lang === 'ar' ? 'غير مصرح' : 'Forbidden');
}

$PAGE_TITLE = ($lang === 'ar' ? 'المراقبة والصيانة' : 'Monitoring & Maintenance');
$pdo = DB::pdo();
$msg = $err = '';

/**
 * فحص صحة النظام الشامل
 */
function systemHealthCheck(PDO $pdo): array {
    $health = [
        'overall_status' => 'healthy',
        'timestamp' => date('Y-m-d H:i:s'),
        'checks' => []
    ];
    
    // 1. فحص الاتصال بقاعدة البيانات
    try {
        $pdo->query("SELECT 1");
        $health['checks']['database'] = [
            'status' => 'ok',
            'message' => 'Database connection is active'
        ];
    } catch (Exception $e) {
        $health['checks']['database'] = [
            'status' => 'error',
            'message' => 'Database connection failed: ' . $e->getMessage()
        ];
        $health['overall_status'] = 'critical';
    }
    
    // 2. فحص المساحة التخزينية
    $storageDir = dirname(__DIR__).'/storage';
    $totalSpace = @disk_total_space($storageDir);
    $freeSpace = @disk_free_space($storageDir);
    $usedSpace = $totalSpace - $freeSpace;
    $usagePercent = $totalSpace > 0 ? round(($usedSpace / $totalSpace) * 100, 2) : 0;
    
    $health['checks']['storage'] = [
        'status' => $usagePercent > 90 ? 'warning' : 'ok',
        'total' => Helpers::formatFileSize($totalSpace),
        'used' => Helpers::formatFileSize($usedSpace),
        'free' => Helpers::formatFileSize($freeSpace),
        'usage_percent' => $usagePercent
    ];
    
    if ($usagePercent > 90) {
        $health['overall_status'] = 'warning';
    }
    
    // 3. فحص ملفات الأخطاء
    $errorLog = ini_get('error_log');
    $errorCount = 0;
    if ($errorLog && file_exists($errorLog)) {
        $errors = file($errorLog);
        $recentErrors = array_slice($errors, -100);
        $errorCount = count($recentErrors);
        
        $health['checks']['error_log'] = [
            'status' => $errorCount > 50 ? 'warning' : 'ok',
            'total_errors' => $errorCount,
            'file_size' => Helpers::formatFileSize(filesize($errorLog))
        ];
        
        if ($errorCount > 50) {
            $health['overall_status'] = 'warning';
        }
    } else {
        $health['checks']['error_log'] = [
            'status' => 'ok',
            'message' => 'No error log found or empty'
        ];
    }
    
    // 4. فحص إصدار PHP
    $phpVersion = phpversion();
    $health['checks']['php_version'] = [
        'status' => version_compare($phpVersion, '8.0.0', '>=') ? 'ok' : 'warning',
        'version' => $phpVersion,
        'required' => '8.0.0+'
    ];
    
    // 5. فحص الامتدادات المطلوبة
    $requiredExtensions = ['pdo', 'pdo_mysql', 'json', 'mbstring', 'curl'];
    $missingExtensions = [];
    
    foreach ($requiredExtensions as $ext) {
        if (!extension_loaded($ext)) {
            $missingExtensions[] = $ext;
        }
    }
    
    $health['checks']['php_extensions'] = [
        'status' => empty($missingExtensions) ? 'ok' : 'error',
        'required' => $requiredExtensions,
        'missing' => $missingExtensions
    ];
    
    if (!empty($missingExtensions)) {
        $health['overall_status'] = 'critical';
    }
    
    // 6. فحص الأذونات
    $writableDirs = [
        dirname(__DIR__).'/storage',
        dirname(__DIR__).'/storage/books',
        dirname(__DIR__).'/storage/training_books',
        dirname(__DIR__).'/storage/exports'
    ];
    
    $permissionIssues = [];
    foreach ($writableDirs as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_writable($dir)) {
            $permissionIssues[] = $dir;
        }
    }
    
    $health['checks']['permissions'] = [
        'status' => empty($permissionIssues) ? 'ok' : 'error',
        'writable_dirs' => $writableDirs,
        'issues' => $permissionIssues
    ];
    
    if (!empty($permissionIssues)) {
        $health['overall_status'] = 'error';
    }
    
    return $health;
}

/**
 * إحصائيات قاعدة البيانات
 */
function getDatabaseStats(PDO $pdo): array {
    $stats = [];
    
    // حجم قاعدة البيانات
    try {
        $stmt = $pdo->query("
            SELECT 
                table_schema as 'database_name',
                ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as 'size_mb'
            FROM information_schema.tables 
            WHERE table_schema = DATABASE()
            GROUP BY table_schema
        ");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $stats['database_size_mb'] = $result['size_mb'] ?? 0;
    } catch (Exception $e) {
        $stats['database_size_mb'] = 'N/A';
    }
    
    // عدد الجداول
    try {
        $stmt = $pdo->query("
            SELECT COUNT(*) as table_count
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
        ");
        $stats['total_tables'] = (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        $stats['total_tables'] = 0;
    }
    
    // أحجام الجداول الرئيسية
    $mainTables = [
        'chatbot_conversations',
        'chatbot_messages',
        'lamaia_interaction_analysis',
        'lamaia_books_knowledge',
        'users'
    ];
    
    $stats['table_sizes'] = [];
    foreach ($mainTables as $table) {
        try {
            $stmt = $pdo->prepare("
                SELECT 
                    table_name,
                    ROUND((data_length + index_length) / 1024 / 1024, 2) as size_mb,
                    table_rows
                FROM information_schema.tables
                WHERE table_schema = DATABASE()
                AND table_name = ?
            ");
            $stmt->execute([$table]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($result) {
                $stats['table_sizes'][$table] = $result;
            }
        } catch (Exception $e) {
            continue;
        }
    }
    
    return $stats;
}

/**
 * إحصائيات الأداء
 */
function getPerformanceStats(PDO $pdo): array {
    $stats = [];
    
    // متوسط وقت الاستجابة (آخر 24 ساعة)
    try {
        $stmt = $pdo->query("
            SELECT 
                AVG(response_time_ms) as avg_response_time,
                MIN(response_time_ms) as min_response_time,
                MAX(response_time_ms) as max_response_time
            FROM lamaia_interaction_analysis
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $stats['response_times'] = [
            'average' => round($result['avg_response_time'] ?? 0, 2),
            'minimum' => round($result['min_response_time'] ?? 0, 2),
            'maximum' => round($result['max_response_time'] ?? 0, 2)
        ];
    } catch (Exception $e) {
        $stats['response_times'] = ['average' => 0, 'minimum' => 0, 'maximum' => 0];
    }
    
    // عدد المحادثات النشطة
    try {
        $stmt = $pdo->query("
            SELECT COUNT(*) 
            FROM chatbot_conversations 
            WHERE status = 'active' 
            AND updated_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stats['active_conversations'] = (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        $stats['active_conversations'] = 0;
    }
    
    // عدد الرسائل (آخر 24 ساعة)
    try {
        $stmt = $pdo->query("
            SELECT COUNT(*) 
            FROM chatbot_messages 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stats['messages_24h'] = (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        $stats['messages_24h'] = 0;
    }
    
    // معدل النجاح
    try {
        $stmt = $pdo->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN success_rate >= 0.7 THEN 1 ELSE 0 END) as successful
            FROM lamaia_interaction_analysis
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total = (int)$result['total'];
        $successful = (int)$result['successful'];
        $stats['success_rate'] = $total > 0 ? round(($successful / $total) * 100, 2) : 0;
    } catch (Exception $e) {
        $stats['success_rate'] = 0;
    }
    
    return $stats;
}

/**
 * تنظيف البيانات القديمة
 */
function cleanupOldData(PDO $pdo, int $days = 90): array {
    $result = [
        'success' => true,
        'deleted' => [],
        'errors' => []
    ];
    
    try {
        // حذف الإشعارات القديمة
        $stmt = $pdo->prepare("
            DELETE FROM smart_notifications 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            AND status = 'sent'
        ");
        $stmt->execute([$days]);
        $result['deleted']['notifications'] = $stmt->rowCount();
    } catch (Exception $e) {
        $result['errors'][] = 'Notifications: ' . $e->getMessage();
    }
    
    try {
        // حذف سجلات التصدير القديمة
        $stmt = $pdo->prepare("
            DELETE FROM export_logs 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ");
        $stmt->execute([$days]);
        $result['deleted']['export_logs'] = $stmt->rowCount();
    } catch (Exception $e) {
        $result['errors'][] = 'Export logs: ' . $e->getMessage();
    }
    
    try {
        // حذف محادثات قديمة غير مهمة
        $stmt = $pdo->prepare("
            DELETE FROM chatbot_conversations 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            AND status = 'completed'
            AND converted = 0
            AND satisfaction_rating < 3
        ");
        $stmt->execute([$days * 2]); // 180 يوم
        $result['deleted']['conversations'] = $stmt->rowCount();
    } catch (Exception $e) {
        $result['errors'][] = 'Conversations: ' . $e->getMessage();
    }
    
    if (!empty($result['errors'])) {
        $result['success'] = false;
    }
    
    return $result;
}

/**
 * تحسين الجداول
 */
function optimizeTables(PDO $pdo): array {
    $result = [
        'success' => true,
        'optimized' => [],
        'errors' => []
    ];
    
    $tables = [
        'chatbot_conversations',
        'chatbot_messages',
        'lamaia_interaction_analysis',
        'lamaia_books_knowledge',
        'smart_notifications',
        'export_logs'
    ];
    
    foreach ($tables as $table) {
        try {
            $pdo->exec("OPTIMIZE TABLE `$table`");
            $result['optimized'][] = $table;
        } catch (Exception $e) {
            $result['errors'][] = "$table: " . $e->getMessage();
        }
    }
    
    if (!empty($result['errors'])) {
        $result['success'] = false;
    }
    
    return $result;
}

/**
 * سجل الأخطاء الأخيرة
 */
function getRecentErrors(int $limit = 50): array {
    $errorLog = ini_get('error_log');
    $errors = [];
    
    if ($errorLog && file_exists($errorLog) && is_readable($errorLog)) {
        $lines = file($errorLog);
        $recentLines = array_slice($lines, -$limit);
        
        foreach ($recentLines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                $errors[] = [
                    'message' => $line,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
        }
    }
    
    return array_reverse($errors);
}

// معالجة الإجراءات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'cleanup':
            $days = (int)($_POST['days'] ?? 90);
            $cleanupResult = cleanupOldData($pdo, $days);
            
            if ($cleanupResult['success']) {
                $msg = ($lang === 'ar' ? 'تم التنظيف بنجاح!' : 'Cleanup completed successfully!');
                $msg .= ' - ' . ($lang === 'ar' ? 'المحذوفات: ' : 'Deleted: ');
                $msg .= json_encode($cleanupResult['deleted']);
            } else {
                $err = ($lang === 'ar' ? 'حدثت بعض الأخطاء: ' : 'Some errors occurred: ');
                $err .= implode(', ', $cleanupResult['errors']);
            }
            break;
            
        case 'optimize':
            $optimizeResult = optimizeTables($pdo);
            
            if ($optimizeResult['success']) {
                $msg = ($lang === 'ar' ? 'تم التحسين بنجاح!' : 'Optimization completed!');
                $msg .= ' - ' . ($lang === 'ar' ? 'الجداول المحسّنة: ' : 'Tables optimized: ');
                $msg .= count($optimizeResult['optimized']);
            } else {
                $err = ($lang === 'ar' ? 'حدثت بعض الأخطاء: ' : 'Some errors occurred: ');
                $err .= implode(', ', $optimizeResult['errors']);
            }
            break;
    }
}

// جلب البيانات
$healthCheck = systemHealthCheck($pdo);
$dbStats = getDatabaseStats($pdo);
$perfStats = getPerformanceStats($pdo);
$recentErrors = getRecentErrors(30);

require __DIR__.'/_layout.php';
?>

<style>
.monitoring-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.status-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-healthy, .status-ok {
    background: #d1fae5;
    color: #065f46;
}

.status-warning {
    background: #fef3c7;
    color: #92400e;
}

.status-error, .status-critical {
    background: #fee2e2;
    color: #991b1b;
}

.metric-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
}

.metric-value {
    font-size: 32px;
    font-weight: 700;
    color: #1f2937;
    margin: 10px 0;
}

.metric-label {
    color: #6b7280;
    font-size: 14px;
    font-weight: 500;
}

.progress-bar {
    width: 100%;
    height: 8px;
    background: #e5e7eb;
    border-radius: 4px;
    overflow: hidden;
    margin: 10px 0;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #3b82f6, #2563eb);
    transition: width 0.3s ease;
}

.progress-fill.warning {
    background: linear-gradient(90deg, #f59e0b, #d97706);
}

.progress-fill.danger {
    background: linear-gradient(90deg, #ef4444, #dc2626);
}

.check-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px;
    border-bottom: 1px solid #f3f4f6;
}

.check-item:last-child {
    border-bottom: none;
}

.error-log {
    background: #1e293b;
    color: #e2e8f0;
    padding: 15px;
    border-radius: 8px;
    max-height: 400px;
    overflow-y: auto;
    font-family: 'Courier New', monospace;
    font-size: 12px;
    line-height: 1.6;
}

.error-log-item {
    padding: 5px 0;
    border-bottom: 1px solid #334155;
}

.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.table-stats {
    width: 100%;
    border-collapse: collapse;
}

.table-stats th,
.table-stats td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.table-stats th {
    background: #f9fafb;
    font-weight: 600;
    color: #374151;
}

.table-stats tr:hover {
    background: #f9fafb;
}
</style>

<!-- رسائل النجاح/الخطأ -->
<?php if ($msg): ?>
    <div class="alert alert-ok" style="margin-bottom: 20px;">
        <?= Helpers::e($msg) ?>
    </div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert alert-error" style="margin-bottom: 20px;">
        <?= Helpers::e($err) ?>
    </div>
<?php endif; ?>

<!-- حالة النظام العامة -->
<div class="card">
    <h2 style="margin: 0 0 20px;">
        <?= $lang === 'ar' ? '🏥 حالة النظام' : '🏥 System Health' ?>
    </h2>
    
    <div style="margin-bottom: 20px;">
        <span class="status-badge status-<?= $healthCheck['overall_status'] ?>">
            <?= strtoupper($healthCheck['overall_status']) ?>
        </span>
        <span style="margin-left: 15px; color: #6b7280; font-size: 14px;">
            <?= $lang === 'ar' ? 'آخر فحص:' : 'Last check:' ?> 
            <?= $healthCheck['timestamp'] ?>
        </span>
    </div>
    
    <div class="monitoring-grid">
        <?php foreach ($healthCheck['checks'] as $checkName => $check): ?>
            <div class="metric-card">
                <div class="check-item" style="border: none; padding: 0;">
                    <div>
                        <div class="metric-label">
                            <?= Helpers::e(ucwords(str_replace('_', ' ', $checkName))) ?>
                        </div>
                        <?php if (isset($check['message'])): ?>
                            <div style="font-size: 13px; color: #6b7280; margin-top: 5px;">
                                <?= Helpers::e($check['message']) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($check['usage_percent'])): ?>
                            <div class="progress-bar" style="margin-top: 10px;">
                                <div class="progress-fill <?= $check['usage_percent'] > 90 ? 'danger' : ($check['usage_percent'] > 75 ? 'warning' : '') ?>" 
                                     style="width: <?= $check['usage_percent'] ?>%">
                                </div>
                            </div>
                            <div style="font-size: 12px; color: #6b7280; margin-top: 5px;">
                                <?= $lang === 'ar' ? 'المستخدم:' : 'Used:' ?> 
                                <?= $check['used'] ?? '' ?> / <?= $check['total'] ?? '' ?> 
                                (<?= $check['usage_percent'] ?>%)
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($check['version'])): ?>
                            <div style="font-size: 13px; color: #6b7280; margin-top: 5px;">
                                <?= $lang === 'ar' ? 'الإصدار:' : 'Version:' ?> 
                                <?= $check['version'] ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($check['missing']) && !empty($check['missing'])): ?>
                            <div style="font-size: 13px; color: #dc2626; margin-top: 5px;">
                                <?= $lang === 'ar' ? 'مفقود:' : 'Missing:' ?> 
                                <?= implode(', ', $check['missing']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <span class="status-badge status-<?= $check['status'] ?>">
                        <?= $check['status'] ?>
                    </span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- مقاييس الأداء -->
<div class="card">
    <h2 style="margin: 0 0 20px;">
        <?= $lang === 'ar' ? '📊 مقاييس الأداء' : '📊 Performance Metrics' ?>
    </h2>
    
    <div class="monitoring-grid">
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'متوسط وقت الاستجابة' : 'Avg Response Time' ?>
            </div>
            <div class="metric-value" style="color: #3b82f6;">
                <?= $perfStats['response_times']['average'] ?> ms
            </div>
            <div style="font-size: 12px; color: #6b7280;">
                Min: <?= $perfStats['response_times']['minimum'] ?>ms | 
                Max: <?= $perfStats['response_times']['maximum'] ?>ms
            </div>
        </div>
        
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'المحادثات النشطة' : 'Active Conversations' ?>
            </div>
            <div class="metric-value" style="color: #10b981;">
                <?= $perfStats['active_conversations'] ?>
            </div>
            <div style="font-size: 12px; color: #6b7280;">
                <?= $lang === 'ar' ? 'آخر ساعة' : 'Last hour' ?>
            </div>
        </div>
        
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'الرسائل (24 ساعة)' : 'Messages (24h)' ?>
            </div>
            <div class="metric-value" style="color: #8b5cf6;">
                <?= number_format($perfStats['messages_24h']) ?>
            </div>
        </div>
        
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'معدل النجاح' : 'Success Rate' ?>
            </div>
            <div class="metric-value" style="color: #f59e0b;">
                <?= $perfStats['success_rate'] ?>%
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width: <?= $perfStats['success_rate'] ?>%"></div>
            </div>
        </div>
    </div>
</div>

<!-- إحصائيات قاعدة البيانات -->
<div class="card">
    <h2 style="margin: 0 0 20px;">
        <?= $lang === 'ar' ? '💾 إحصائيات قاعدة البيانات' : '💾 Database Statistics' ?>
    </h2>
    
    <div class="monitoring-grid">
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'حجم قاعدة البيانات' : 'Database Size' ?>
            </div>
            <div class="metric-value" style="color: #ec4899;">
                <?= $dbStats['database_size_mb'] ?> MB
            </div>
        </div>
        
        <div class="metric-card">
            <div class="metric-label">
                <?= $lang === 'ar' ? 'عدد الجداول' : 'Total Tables' ?>
            </div>
            <div class="metric-value" style="color: #06b6d4;">
                <?= $dbStats['total_tables'] ?>
            </div>
        </div>
    </div>
    
    <?php if (!empty($dbStats['table_sizes'])): ?>
        <h3 style="margin: 30px 0 15px; font-size: 18px;">
            <?= $lang === 'ar' ? 'أحجام الجداول الرئيسية' : 'Main Tables Sizes' ?>
        </h3>
        <table class="table-stats">
            <thead>
                <tr>
                    <th><?= $lang === 'ar' ? 'الجدول' : 'Table' ?></th>
                    <th><?= $lang === 'ar' ? 'الحجم (MB)' : 'Size (MB)' ?></th>
                    <th><?= $lang === 'ar' ? 'عدد الصفوف' : 'Rows' ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dbStats['table_sizes'] as $tableName => $tableData): ?>
                    <tr>
                        <td><code><?= Helpers::e($tableName) ?></code></td>
                        <td><?= $tableData['size_mb'] ?> MB</td>
                        <td><?= number_format($tableData['table_rows']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- إجراءات الصيانة -->
<div class="card">
    <h2 style="margin: 0 0 20px;">
        <?= $lang === 'ar' ? '🔧 إجراءات الصيانة' : '🔧 Maintenance Actions' ?>
    </h2>
    
    <div class="action-buttons">
        <form method="post" style="display: inline;" onsubmit="return confirm('<?= $lang === 'ar' ? 'هل أنت متأكد من تنظيف البيانات القديمة؟' : 'Are you sure you want to cleanup old data?' ?>')">
            <input type="hidden" name="action" value="cleanup">
            <label style="margin-right: 10px;">
                <?= $lang === 'ar' ? 'حذف البيانات الأقدم من:' : 'Delete data older than:' ?>
                <select name="days" style="padding: 8px; border: 1px solid #d1d5db; border-radius: 6px; margin: 0 5px;">
                    <option value="30">30 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                    <option value="60">60 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                    <option value="90" selected>90 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                    <option value="180">180 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                </select>
            </label>
            <button type="submit" class="btn">
                <?= $lang === 'ar' ? '🗑️ تنظيف البيانات القديمة' : '🗑️ Cleanup Old Data' ?>
            </button>
        </form>
        
        <form method="post" style="display: inline;" onsubmit="return confirm('<?= $lang === 'ar' ? 'هل أنت متأكد من تحسين الجداول؟ قد يستغرق بعض الوقت.' : 'Are you sure you want to optimize tables? This may take some time.' ?>')">
            <input type="hidden" name="action" value="optimize">
            <button type="submit" class="btn btn-secondary">
                <?= $lang === 'ar' ? '⚡ تحسين الجداول' : '⚡ Optimize Tables' ?>
            </button>
        </form>
        
        <button class="btn btn-outline" onclick="location.reload()">
            <?= $lang === 'ar' ? '🔄 تحديث' : '🔄 Refresh' ?>
        </button>
    </div>
</div>

<!-- سجل الأخطاء الأخيرة -->
<div class="card">
    <h2 style="margin: 0 0 20px;">
        <?= $lang === 'ar' ? '⚠️ آخر الأخطاء المسجلة' : '⚠️ Recent Error Log' ?>
    </h2>
    
    <?php if (empty($recentErrors)): ?>
        <div style="padding: 20px; text-align: center; color: #10b981;">
            <?= $lang === 'ar' ? '✅ لا توجد أخطاء مسجلة' : '✅ No errors logged' ?>
        </div>
    <?php else: ?>
        <div class="error-log">
            <?php foreach ($recentErrors as $error): ?>
                <div class="error-log-item">
                    <?= Helpers::e($error['message']) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<p style="text-align: center; color: #6b7280; margin-top: 30px; font-size: 14px;">
    <?= $lang === 'ar' ? '💡 يتم تحديث البيانات تلقائياً. آخر تحديث:' : '💡 Data updates automatically. Last updated:' ?> 
    <?= date('Y-m-d H:i:s') ?>
</p>

<script>
// تحديث تلقائي كل 5 دقائق
setTimeout(() => {
    location.reload();
}, 300000);
</script>