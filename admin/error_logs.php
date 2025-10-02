<?php
/**
 * لوحة تحكم سجلات الأخطاء - Error Logs Dashboard
 * admin/error_logs.php
 * 
 * @package ChatBot Real Estate System
 * @version 2.0.1
 * @author 21ST Systems
 * @description لوحة تحكم شاملة لمراقبة وإدارة أخطاء النظام
 * @updated Fixed DB integration compatibility
 */

declare(strict_types=1);

$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';
require_once $APP . '/i18n.php';
require_once $APP . '/ErrorHandler.php';

Security::startSession();

// التحقق من تسجيل الدخول والصلاحيات
$user = $_SESSION['user'] ?? null;
if (!$user) {
    Helpers::redirect('/admin/login.php');
}

// مسموح فقط للإدمن والسوبر
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    exit('Forbidden - Access Denied');
}

// تبديل اللغة
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/error_logs.php');
}

$lang = I18n::lang();
$isRTL = $lang === 'ar';

// ==================================================
// Helper: الحصول على PDO connection
// ==================================================
function getPDOConnection(): PDO {
    static $pdo = null;
    
    if ($pdo !== null) {
        return $pdo;
    }
    
    try {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . (defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4');
        $pdo = new PDO(
            $dsn,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        ErrorHandler::critical('Failed to connect to database in error_logs.php', ErrorHandler::TYPE_DATABASE, [
            'error' => $e->getMessage()
        ]);
        throw $e;
    }
}

// الحصول على PDO connection
$pdo = getPDOConnection();

// ==================================================
// معالجة الإجراءات (Actions)
// ==================================================

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $errorId = isset($_POST['error_id']) ? (int)$_POST['error_id'] : 0;
    
    try {
        switch ($action) {
            case 'mark_resolved':
                if ($errorId > 0) {
                    $notes = trim($_POST['resolution_notes'] ?? '');
                    $stmt = $pdo->prepare(
                        "UPDATE error_logs 
                         SET is_resolved = 1, 
                             resolved_by = :user_id,
                             resolved_at = NOW(),
                             resolution_notes = :notes
                         WHERE id = :id"
                    );
                    $stmt->execute([
                        ':id' => $errorId,
                        ':user_id' => $user['id'],
                        ':notes' => $notes
                    ]);
                    $message = $lang === 'ar' ? 'تم وضع علامة "تم الحل" بنجاح' : 'Marked as resolved successfully';
                    $messageType = 'success';
                }
                break;
                
            case 'mark_unresolved':
                if ($errorId > 0) {
                    $stmt = $pdo->prepare(
                        "UPDATE error_logs 
                         SET is_resolved = 0,
                             resolved_by = NULL,
                             resolved_at = NULL
                         WHERE id = :id"
                    );
                    $stmt->execute([':id' => $errorId]);
                    $message = $lang === 'ar' ? 'تم إلغاء الحل' : 'Marked as unresolved';
                    $messageType = 'success';
                }
                break;
                
            case 'delete':
                if ($errorId > 0) {
                    $stmt = $pdo->prepare("DELETE FROM error_logs WHERE id = :id");
                    $stmt->execute([':id' => $errorId]);
                    $message = $lang === 'ar' ? 'تم حذف الخطأ' : 'Error deleted';
                    $messageType = 'success';
                }
                break;
                
            case 'delete_old':
                $days = isset($_POST['days']) ? (int)$_POST['days'] : 30;
                $stmt = $pdo->prepare(
                    "DELETE FROM error_logs 
                     WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)
                     AND is_resolved = 1"
                );
                $stmt->execute([':days' => $days]);
                $deletedCount = $stmt->rowCount();
                $message = $lang === 'ar' 
                    ? "تم حذف {$deletedCount} من الأخطاء القديمة (أكثر من {$days} يوم)" 
                    : "Deleted {$deletedCount} old errors (older than {$days} days)";
                $messageType = 'success';
                break;
                
            case 'assign':
                if ($errorId > 0) {
                    $assignTo = isset($_POST['assign_to']) ? (int)$_POST['assign_to'] : null;
                    $stmt = $pdo->prepare(
                        "UPDATE error_logs SET assigned_to = :assign_to WHERE id = :id"
                    );
                    $stmt->execute([':id' => $errorId, ':assign_to' => $assignTo]);
                    $message = $lang === 'ar' ? 'تم التعيين بنجاح' : 'Assigned successfully';
                    $messageType = 'success';
                }
                break;
        }
    } catch (Exception $e) {
        $message = $lang === 'ar' ? 'حدث خطأ: ' . $e->getMessage() : 'Error: ' . $e->getMessage();
        $messageType = 'error';
        ErrorHandler::error('Error logs action failed', ErrorHandler::TYPE_SYSTEM, [
            'action' => $action,
            'error_id' => $errorId,
            'exception' => $e->getMessage()
        ]);
    }
}

// ==================================================
// الفلاتر والبحث
// ==================================================

$filters = [
    'level' => $_GET['level'] ?? '',
    'type' => $_GET['type'] ?? '',
    'resolved' => $_GET['resolved'] ?? '',
    'search' => $_GET['search'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
];

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// بناء الاستعلام
$sql = "SELECT * FROM error_logs WHERE 1=1";
$params = [];
$countSql = "SELECT COUNT(*) as total FROM error_logs WHERE 1=1";

if (!empty($filters['level'])) {
    $sql .= " AND error_level = :level";
    $countSql .= " AND error_level = :level";
    $params[':level'] = $filters['level'];
}

if (!empty($filters['type'])) {
    $sql .= " AND error_type = :type";
    $countSql .= " AND error_type = :type";
    $params[':type'] = $filters['type'];
}

if ($filters['resolved'] !== '') {
    $sql .= " AND is_resolved = :resolved";
    $countSql .= " AND is_resolved = :resolved";
    $params[':resolved'] = (int)$filters['resolved'];
}

if (!empty($filters['search'])) {
    $sql .= " AND (error_message LIKE :search OR file_path LIKE :search)";
    $countSql .= " AND (error_message LIKE :search OR file_path LIKE :search)";
    $params[':search'] = '%' . $filters['search'] . '%';
}

if (!empty($filters['date_from'])) {
    $sql .= " AND created_at >= :date_from";
    $countSql .= " AND created_at >= :date_from";
    $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
}

if (!empty($filters['date_to'])) {
    $sql .= " AND created_at <= :date_to";
    $countSql .= " AND created_at <= :date_to";
    $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
}

// الترتيب والحد
$sql .= " ORDER BY created_at DESC LIMIT :limit OFFSET :offset";

// الحصول على العدد الإجمالي
$countStmt = $pdo->prepare($countSql);
foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$totalResult = $countStmt->fetch(PDO::FETCH_ASSOC);
$totalErrors = $totalResult ? (int)$totalResult['total'] : 0;
$totalPages = ceil($totalErrors / $perPage);

// الحصول على الأخطاء
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$errors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==================================================
// الإحصائيات
// ==================================================

$statsStmt = $pdo->query("
    SELECT 
        COUNT(*) as total,
        COUNT(CASE WHEN error_level = 'critical' THEN 1 END) as critical,
        COUNT(CASE WHEN error_level = 'error' THEN 1 END) as error,
        COUNT(CASE WHEN error_level = 'warning' THEN 1 END) as warning,
        COUNT(CASE WHEN error_level = 'info' THEN 1 END) as info,
        COUNT(CASE WHEN is_resolved = 0 THEN 1 END) as unresolved,
        COUNT(CASE WHEN is_resolved = 1 THEN 1 END) as resolved,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as last_24h,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as last_7d
    FROM error_logs
");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// قائمة المستخدمين للتعيين
$usersStmt = $pdo->query("SELECT id, username, role FROM users WHERE role IN ('admin', 'super') ORDER BY username");
$users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);

$PAGE_TITLE = $lang === 'ar' ? 'سجلات الأخطاء' : 'Error Logs';
require __DIR__ . '/_layout.php';
?>

<style>
.error-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    text-align: center;
}

.stat-number {
    font-size: 32px;
    font-weight: 700;
    margin-bottom: 8px;
}

.stat-label {
    font-size: 14px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stat-card.critical .stat-number { color: #dc2626; }
.stat-card.error .stat-number { color: #ea580c; }
.stat-card.warning .stat-number { color: #f59e0b; }
.stat-card.info .stat-number { color: #3b82f6; }
.stat-card.unresolved .stat-number { color: #ef4444; }
.stat-card.resolved .stat-number { color: #10b981; }

.filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    margin-bottom: 20px;
    background: white;
    padding: 20px;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
}

.error-table {
    width: 100%;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    border: 1px solid #e5e7eb;
}

.error-table th {
    background: #f9fafb;
    padding: 12px;
    text-align: <?= $isRTL ? 'right' : 'left' ?>;
    font-weight: 600;
    border-bottom: 2px solid #e5e7eb;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #374151;
}

.error-table td {
    padding: 12px;
    border-bottom: 1px solid #f3f4f6;
    vertical-align: top;
}

.error-table tr:hover {
    background: #f9fafb;
}

.level-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.level-critical { background: #fef2f2; color: #991b1b; }
.level-error { background: #fff7ed; color: #9a3412; }
.level-warning { background: #fffbeb; color: #92400e; }
.level-info { background: #eff6ff; color: #1e40af; }
.level-debug { background: #f3f4f6; color: #374151; }

.type-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 11px;
    background: #f3f4f6;
    color: #4b5563;
}

.error-message {
    font-family: 'Courier New', monospace;
    font-size: 13px;
    color: #374151;
    max-width: 400px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.error-file {
    font-family: 'Courier New', monospace;
    font-size: 11px;
    color: #6b7280;
    direction: ltr;
    text-align: left;
}

.resolved-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
}

.resolved-yes {
    background: #d1fae5;
    color: #065f46;
}

.resolved-no {
    background: #fee2e2;
    color: #991b1b;
}

.action-btn {
    padding: 6px 12px;
    font-size: 12px;
    border: 1px solid #d1d5db;
    background: white;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.2s;
}

.action-btn:hover {
    background: #f9fafb;
    border-color: #9ca3af;
}

.action-btn.primary {
    background: #3b82f6;
    color: white;
    border-color: #3b82f6;
}

.action-btn.primary:hover {
    background: #2563eb;
}

.action-btn.danger {
    background: #ef4444;
    color: white;
    border-color: #ef4444;
}

.action-btn.danger:hover {
    background: #dc2626;
}

.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    margin-top: 24px;
}

.pagination a, .pagination span {
    padding: 8px 12px;
    border: 1px solid #d1d5db;
    border-radius: 4px;
    text-decoration: none;
    color: #374151;
    font-size: 14px;
}

.pagination a:hover {
    background: #f9fafb;
}

.pagination .active {
    background: #3b82f6;
    color: white;
    border-color: #3b82f6;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 9999;
    align-items: center;
    justify-content: center;
}

.modal.active {
    display: flex;
}

.modal-content {
    background: white;
    padding: 24px;
    border-radius: 12px;
    max-width: 800px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e5e7eb;
}

.modal-close {
    cursor: pointer;
    font-size: 24px;
    color: #6b7280;
}

.detail-row {
    display: grid;
    grid-template-columns: 150px 1fr;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f3f4f6;
}

.detail-label {
    font-weight: 600;
    color: #374151;
}

.detail-value {
    color: #6b7280;
}

.stack-trace {
    background: #1f2937;
    color: #f3f4f6;
    padding: 16px;
    border-radius: 8px;
    font-family: 'Courier New', monospace;
    font-size: 12px;
    line-height: 1.6;
    overflow-x: auto;
    direction: ltr;
    text-align: left;
}

.alert {
    padding: 12px 16px;
    border-radius: 8px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #6ee7b7;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}

.quick-actions {
    display: flex;
    gap: 12px;
    margin-bottom: 20px;
}
</style>

<!-- الإحصائيات -->
<div class="error-stats">
    <div class="stat-card">
        <div class="stat-number"><?= number_format($stats['total'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'إجمالي الأخطاء' : 'Total Errors' ?></div>
    </div>
    
    <div class="stat-card critical">
        <div class="stat-number"><?= number_format($stats['critical'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'حرج' : 'Critical' ?></div>
    </div>
    
    <div class="stat-card error">
        <div class="stat-number"><?= number_format($stats['error'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'أخطاء' : 'Errors' ?></div>
    </div>
    
    <div class="stat-card warning">
        <div class="stat-number"><?= number_format($stats['warning'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'تحذيرات' : 'Warnings' ?></div>
    </div>
    
    <div class="stat-card unresolved">
        <div class="stat-number"><?= number_format($stats['unresolved'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'غير محلول' : 'Unresolved' ?></div>
    </div>
    
    <div class="stat-card resolved">
        <div class="stat-number"><?= number_format($stats['resolved'] ?? 0) ?></div>
        <div class="stat-label"><?= $lang === 'ar' ? 'محلول' : 'Resolved' ?></div>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?= $messageType ?>">
    <?= Helpers::e($message) ?>
</div>
<?php endif; ?>

<!-- إجراءات سريعة -->
<div class="quick-actions">
    <button class="btn btn-outline" onclick="document.getElementById('cleanupModal').classList.add('active')">
        <?= $lang === 'ar' ? '🗑️ حذف الأخطاء القديمة' : '🗑️ Delete Old Errors' ?>
    </button>
    
    <a href="/admin/error_logs.php?resolved=0" class="btn btn-outline">
        <?= $lang === 'ar' ? '⚠️ عرض غير المحلول فقط' : '⚠️ Show Unresolved Only' ?>
    </a>
    
    <a href="/admin/error_logs.php?level=critical" class="btn btn-outline">
        <?= $lang === 'ar' ? '🔴 الأخطاء الحرجة' : '🔴 Critical Errors' ?>
    </a>
</div>

<!-- الفلاتر -->
<form method="get" class="filters-grid">
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'المستوى' : 'Level' ?>
        </label>
        <select name="level" class="form-control">
            <option value=""><?= $lang === 'ar' ? 'الكل' : 'All' ?></option>
            <option value="critical" <?= $filters['level'] === 'critical' ? 'selected' : '' ?>>Critical</option>
            <option value="error" <?= $filters['level'] === 'error' ? 'selected' : '' ?>>Error</option>
            <option value="warning" <?= $filters['level'] === 'warning' ? 'selected' : '' ?>>Warning</option>
            <option value="info" <?= $filters['level'] === 'info' ? 'selected' : '' ?>>Info</option>
        </select>
    </div>
    
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'النوع' : 'Type' ?>
        </label>
        <select name="type" class="form-control">
            <option value=""><?= $lang === 'ar' ? 'الكل' : 'All' ?></option>
            <option value="database" <?= $filters['type'] === 'database' ? 'selected' : '' ?>>Database</option>
            <option value="system" <?= $filters['type'] === 'system' ? 'selected' : '' ?>>System</option>
            <option value="validation" <?= $filters['type'] === 'validation' ? 'selected' : '' ?>>Validation</option>
            <option value="api" <?= $filters['type'] === 'api' ? 'selected' : '' ?>>API</option>
            <option value="security" <?= $filters['type'] === 'security' ? 'selected' : '' ?>>Security</option>
        </select>
    </div>
    
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'الحالة' : 'Status' ?>
        </label>
        <select name="resolved" class="form-control">
            <option value=""><?= $lang === 'ar' ? 'الكل' : 'All' ?></option>
            <option value="0" <?= $filters['resolved'] === '0' ? 'selected' : '' ?>><?= $lang === 'ar' ? 'غير محلول' : 'Unresolved' ?></option>
            <option value="1" <?= $filters['resolved'] === '1' ? 'selected' : '' ?>><?= $lang === 'ar' ? 'محلول' : 'Resolved' ?></option>
        </select>
    </div>
    
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'من تاريخ' : 'From Date' ?>
        </label>
        <input type="date" name="date_from" value="<?= Helpers::e($filters['date_from']) ?>" class="form-control">
    </div>
    
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'إلى تاريخ' : 'To Date' ?>
        </label>
        <input type="date" name="date_to" value="<?= Helpers::e($filters['date_to']) ?>" class="form-control">
    </div>
    
    <div>
        <label style="display:block; margin-bottom:4px; font-size:13px; color:#6b7280;">
            <?= $lang === 'ar' ? 'بحث' : 'Search' ?>
        </label>
        <input type="text" name="search" value="<?= Helpers::e($filters['search']) ?>" 
               placeholder="<?= $lang === 'ar' ? 'بحث في الرسالة أو الملف' : 'Search message or file' ?>" 
               class="form-control">
    </div>
    
    <div style="display:flex; align-items:flex-end; gap:8px;">
        <button type="submit" class="action-btn primary">
            <?= $lang === 'ar' ? 'بحث' : 'Search' ?>
        </button>
        <a href="/admin/error_logs.php" class="action-btn">
            <?= $lang === 'ar' ? 'إعادة تعيين' : 'Reset' ?>
        </a>
    </div>
</form>

<!-- الجدول -->
<table class="error-table">
    <thead>
        <tr>
            <th style="width:40px;">ID</th>
            <th><?= $lang === 'ar' ? 'المستوى' : 'Level' ?></th>
            <th><?= $lang === 'ar' ? 'النوع' : 'Type' ?></th>
            <th><?= $lang === 'ar' ? 'الرسالة' : 'Message' ?></th>
            <th><?= $lang === 'ar' ? 'الملف' : 'File' ?></th>
            <th><?= $lang === 'ar' ? 'التكرار' : 'Count' ?></th>
            <th><?= $lang === 'ar' ? 'الحالة' : 'Status' ?></th>
            <th><?= $lang === 'ar' ? 'التاريخ' : 'Date' ?></th>
            <th><?= $lang === 'ar' ? 'الإجراءات' : 'Actions' ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($errors)): ?>
        <tr>
            <td colspan="9" style="text-align:center; padding:40px; color:#9ca3af;">
                <?= $lang === 'ar' ? 'لا توجد أخطاء مسجلة' : 'No errors found' ?>
            </td>
        </tr>
        <?php else: ?>
        <?php foreach ($errors as $error): ?>
        <tr>
            <td><?= $error['id'] ?></td>
            <td>
                <span class="level-badge level-<?= $error['error_level'] ?>">
                    <?= strtoupper($error['error_level']) ?>
                </span>
            </td>
            <td>
                <span class="type-badge"><?= Helpers::e($error['error_type']) ?></span>
            </td>
            <td>
                <div class="error-message" title="<?= Helpers::e($error['error_message']) ?>">
                    <?= Helpers::e($error['error_message']) ?>
                </div>
            </td>
            <td>
                <div class="error-file">
                    <?= Helpers::e(basename($error['file_path'])) ?>:<?= $error['line_number'] ?>
                </div>
            </td>
            <td style="text-align:center;">
                <?php if ($error['occurrence_count'] > 1): ?>
                <span style="background:#fef3c7;padding:4px 8px;border-radius:4px;font-weight:600;color:#92400e;">
                    ×<?= $error['occurrence_count'] ?>
                </span>
                <?php else: ?>
                1
                <?php endif; ?>
            </td>
            <td>
                <?php if ($error['is_resolved']): ?>
                <span class="resolved-badge resolved-yes">
                    ✓ <?= $lang === 'ar' ? 'محلول' : 'Resolved' ?>
                </span>
                <?php else: ?>
                <span class="resolved-badge resolved-no">
                    ✗ <?= $lang === 'ar' ? 'غير محلول' : 'Unresolved' ?>
                </span>
                <?php endif; ?>
            </td>
            <td style="font-size:12px;color:#6b7280;">
                <?= date('Y-m-d H:i', strtotime($error['created_at'])) ?>
            </td>
            <td>
                <div style="display:flex;gap:4px;flex-wrap:wrap;">
                    <button class="action-btn" onclick="viewError(<?= $error['id'] ?>)">
                        👁️
                    </button>
                    
                    <?php if (!$error['is_resolved']): ?>
                    <button class="action-btn" onclick="markResolved(<?= $error['id'] ?>)">
                        ✓
                    </button>
                    <?php else: ?>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="mark_unresolved">
                        <input type="hidden" name="error_id" value="<?= $error['id'] ?>">
                        <button type="submit" class="action-btn" onclick="return confirm('<?= $lang === 'ar' ? 'إلغاء الحل؟' : 'Mark as unresolved?' ?>')">
                            ↺
                        </button>
                    </form>
                    <?php endif; ?>
                    
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="error_id" value="<?= $error['id'] ?>">
                        <button type="submit" class="action-btn danger" onclick="return confirm('<?= $lang === 'ar' ? 'حذف الخطأ؟' : 'Delete error?' ?>')">
                            🗑️
                        </button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
    <a href="?page=<?= $page - 1 ?>&<?= http_build_query($filters) ?>">‹ <?= $lang === 'ar' ? 'السابق' : 'Previous' ?></a>
    <?php endif; ?>
    
    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
    <a href="?page=<?= $i ?>&<?= http_build_query($filters) ?>" class="<?= $i === $page ? 'active' : '' ?>">
        <?= $i ?>
    </a>
    <?php endfor; ?>
    
    <?php if ($page < $totalPages): ?>
    <a href="?page=<?= $page + 1 ?>&<?= http_build_query($filters) ?>"><?= $lang === 'ar' ? 'التالي' : 'Next' ?> ›</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Modal: عرض التفاصيل -->
<div id="viewModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang === 'ar' ? 'تفاصيل الخطأ' : 'Error Details' ?></h3>
            <span class="modal-close" onclick="closeModal('viewModal')">×</span>
        </div>
        <div id="errorDetails"></div>
    </div>
</div>

<!-- Modal: وضع علامة "تم الحل" -->
<div id="resolveModal" class="modal">
    <div class="modal-content" style="max-width:500px;">
        <div class="modal-header">
            <h3><?= $lang === 'ar' ? 'وضع علامة "تم الحل"' : 'Mark as Resolved' ?></h3>
            <span class="modal-close" onclick="closeModal('resolveModal')">×</span>
        </div>
        <form method="post">
            <input type="hidden" name="action" value="mark_resolved">
            <input type="hidden" name="error_id" id="resolveErrorId">
            
            <label><?= $lang === 'ar' ? 'ملاحظات الحل (اختياري)' : 'Resolution Notes (Optional)' ?></label>
            <textarea name="resolution_notes" rows="4" class="form-control" style="width:100%;margin-bottom:12px;"></textarea>
            
            <button type="submit" class="action-btn primary">
                <?= $lang === 'ar' ? 'تأكيد' : 'Confirm' ?>
            </button>
        </form>
    </div>
</div>

<!-- Modal: حذف الأخطاء القديمة -->
<div id="cleanupModal" class="modal">
    <div class="modal-content" style="max-width:500px;">
        <div class="modal-header">
            <h3><?= $lang === 'ar' ? 'حذف الأخطاء القديمة' : 'Delete Old Errors' ?></h3>
            <span class="modal-close" onclick="closeModal('cleanupModal')">×</span>
        </div>
        <form method="post">
            <input type="hidden" name="action" value="delete_old">
            
            <label><?= $lang === 'ar' ? 'حذف الأخطاء المحلولة الأقدم من:' : 'Delete resolved errors older than:' ?></label>
            <select name="days" class="form-control" style="width:100%;margin-bottom:12px;">
                <option value="30">30 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                <option value="60">60 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                <option value="90">90 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
                <option value="180">180 <?= $lang === 'ar' ? 'يوم' : 'days' ?></option>
            </select>
            
            <button type="submit" class="action-btn danger" onclick="return confirm('<?= $lang === 'ar' ? 'هل أنت متأكد؟' : 'Are you sure?' ?>')">
                <?= $lang === 'ar' ? 'حذف' : 'Delete' ?>
            </button>
        </form>
    </div>
</div>

<script>
function viewError(id) {
    fetch('/admin/api/error_details.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const error = data.error;
                let html = '<div class="detail-row"><div class="detail-label">ID</div><div class="detail-value">' + error.id + '</div></div>';
                html += '<div class="detail-row"><div class="detail-label"><?= $lang === 'ar' ? 'المستوى' : 'Level' ?></div><div class="detail-value"><span class="level-badge level-' + error.error_level + '">' + error.error_level.toUpperCase() + '</span></div></div>';
                html += '<div class="detail-row"><div class="detail-label"><?= $lang === 'ar' ? 'النوع' : 'Type' ?></div><div class="detail-value">' + error.error_type + '</div></div>';
                html += '<div class="detail-row"><div class="detail-label"><?= $lang === 'ar' ? 'الرسالة' : 'Message' ?></div><div class="detail-value">' + error.error_message + '</div></div>';
                html += '<div class="detail-row"><div class="detail-label"><?= $lang === 'ar' ? 'الملف' : 'File' ?></div><div class="detail-value" style="direction:ltr;text-align:left;">' + error.file_path + ':' + error.line_number + '</div></div>';
                html += '<div class="detail-row"><div class="detail-label"><?= $lang === 'ar' ? 'عدد التكرار' : 'Occurrences' ?></div><div class="detail-value">' + error.occurrence_count + '</div></div>';
                
                if (error.stack_trace) {
                    html += '<div style="margin-top:16px;"><strong><?= $lang === 'ar' ? 'تتبع المكدس' : 'Stack Trace' ?>:</strong><pre class="stack-trace">' + error.stack_trace + '</pre></div>';
                }
                
                if (error.context_data) {
                    html += '<div style="margin-top:16px;"><strong><?= $lang === 'ar' ? 'بيانات إضافية' : 'Context Data' ?>:</strong><pre class="stack-trace">' + JSON.stringify(JSON.parse(error.context_data), null, 2) + '</pre></div>';
                }
                
                document.getElementById('errorDetails').innerHTML = html;
                document.getElementById('viewModal').classList.add('active');
            }
        })
        .catch(err => alert('Error loading details'));
}

function markResolved(id) {
    document.getElementById('resolveErrorId').value = id;
    document.getElementById('resolveModal').classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// إغلاق عند الضغط خارج المودال
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            modal.classList.remove('active');
        }
    });
});
</script>

<?php require __DIR__ . '/_layout_footer.php'; // إذا كان موجود ?>
</main>
</body>
</html>