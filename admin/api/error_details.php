<?php
/**
 * API لجلب تفاصيل الأخطاء - Error Details API
 * admin/api/error_details.php
 * 
 * @package ChatBot Real Estate System
 * @version 2.0.1
 * @author 21ST Systems
 * @description API endpoint لجلب تفاصيل خطأ محدد
 * @updated Fixed DB integration compatibility
 */

declare(strict_types=1);

$APP = dirname(__DIR__, 2) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/ErrorHandler.php';

// بدء الجلسة والتحقق من الصلاحيات
Security::startSession();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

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
        ErrorHandler::critical('Failed to connect to database in error_details API', ErrorHandler::TYPE_DATABASE, [
            'error' => $e->getMessage()
        ]);
        throw $e;
    }
}

// دالة لإرسال الاستجابة
function sendResponse(bool $success, $data = null, string $error = '', int $code = 200): void
{
    http_response_code($code);
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'error' => $error,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// التحقق من تسجيل الدخول
$user = $_SESSION['user'] ?? null;
if (!$user) {
    sendResponse(false, null, 'Unauthorized - Please login', 401);
}

// التحقق من الصلاحيات
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
    sendResponse(false, null, 'Forbidden - Admin access required', 403);
}

// ==================================================
// معالجة الطلبات
// ==================================================

$action = $_GET['action'] ?? 'get_error';
$errorId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

try {
    switch ($action) {
        case 'get_error':
            handleGetError($errorId, $user);
            break;
            
        case 'get_stats':
            handleGetStats();
            break;
            
        case 'get_recent':
            handleGetRecent();
            break;
            
        case 'get_by_hash':
            handleGetByHash();
            break;
            
        case 'search':
            handleSearch();
            break;
            
        default:
            sendResponse(false, null, 'Invalid action', 400);
    }
    
} catch (Exception $e) {
    ErrorHandler::error(
        'Error details API failed',
        ErrorHandler::TYPE_API,
        [
            'action' => $action,
            'error_id' => $errorId,
            'user_id' => $user['id'],
            'exception' => $e->getMessage()
        ]
    );
    
    sendResponse(false, null, 'Internal server error: ' . $e->getMessage(), 500);
}

// ==================================================
// معالجات الإجراءات
// ==================================================

/**
 * الحصول على تفاصيل خطأ محدد
 */
function handleGetError(int $errorId, array $user): void
{
    if ($errorId <= 0) {
        sendResponse(false, null, 'Invalid error ID', 400);
    }
    
    $pdo = getPDOConnection();
    
    $stmt = $pdo->prepare("SELECT * FROM error_logs WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $errorId]);
    $error = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$error) {
        sendResponse(false, null, 'Error not found', 404);
    }
    
    // إضافة معلومات المستخدم المرتبط
    if ($error['user_id']) {
        $userStmt = $pdo->prepare("SELECT id, username, email FROM users WHERE id = :id LIMIT 1");
        $userStmt->execute([':id' => (int)$error['user_id']]);
        $errorUser = $userStmt->fetch(PDO::FETCH_ASSOC);
        
        $error['user_info'] = $errorUser ? [
            'id' => $errorUser['id'],
            'username' => $errorUser['username'],
            'email' => $errorUser['email'] ?? null,
        ] : null;
    }
    
    // إضافة معلومات من قام بالحل
    if ($error['resolved_by']) {
        $resolverStmt = $pdo->prepare("SELECT id, username FROM users WHERE id = :id LIMIT 1");
        $resolverStmt->execute([':id' => (int)$error['resolved_by']]);
        $resolver = $resolverStmt->fetch(PDO::FETCH_ASSOC);
        
        $error['resolver_info'] = $resolver ? [
            'id' => $resolver['id'],
            'username' => $resolver['username'],
        ] : null;
    }
    
    // إضافة معلومات المُعيّن
    if ($error['assigned_to']) {
        $assignedStmt = $pdo->prepare("SELECT id, username FROM users WHERE id = :id LIMIT 1");
        $assignedStmt->execute([':id' => (int)$error['assigned_to']]);
        $assigned = $assignedStmt->fetch(PDO::FETCH_ASSOC);
        
        $error['assigned_info'] = $assigned ? [
            'id' => $assigned['id'],
            'username' => $assigned['username'],
        ] : null;
    }
    
    // معالجة JSON fields
    if ($error['context_data']) {
        $error['context_data_parsed'] = json_decode($error['context_data'], true);
    }
    
    if (!empty($error['tags'])) {
        $error['tags_parsed'] = json_decode($error['tags'], true);
    }
    
    // إضافة الأخطاء المشابهة
    if (!empty($error['error_hash'])) {
        $similarStmt = $pdo->prepare(
            "SELECT id, error_message, occurrence_count, created_at, is_resolved 
             FROM error_logs 
             WHERE error_hash = :hash AND id != :id 
             ORDER BY created_at DESC 
             LIMIT 5"
        );
        $similarStmt->execute([':hash' => $error['error_hash'], ':id' => $errorId]);
        $error['similar_errors'] = $similarStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // تسجيل الوصول
    ErrorHandler::debug(
        'Error details viewed',
        ErrorHandler::TYPE_SYSTEM,
        [
            'error_id' => $errorId,
            'viewed_by' => $user['id'],
            'error_level' => $error['error_level']
        ]
    );
    
    sendResponse(true, ['error' => $error]);
}

/**
 * الحصول على إحصائيات شاملة
 */
function handleGetStats(): void
{
    $pdo = getPDOConnection();
    
    // إحصائيات عامة
    $generalStmt = $pdo->query("
        SELECT 
            COUNT(*) as total_errors,
            COUNT(DISTINCT error_hash) as unique_errors,
            SUM(occurrence_count) as total_occurrences,
            COUNT(CASE WHEN error_level = 'critical' THEN 1 END) as critical_count,
            COUNT(CASE WHEN error_level = 'error' THEN 1 END) as error_count,
            COUNT(CASE WHEN error_level = 'warning' THEN 1 END) as warning_count,
            COUNT(CASE WHEN error_level = 'info' THEN 1 END) as info_count,
            COUNT(CASE WHEN error_level = 'debug' THEN 1 END) as debug_count,
            COUNT(CASE WHEN is_resolved = 1 THEN 1 END) as resolved_count,
            COUNT(CASE WHEN is_resolved = 0 THEN 1 END) as unresolved_count,
            COUNT(DISTINCT user_id) as affected_users,
            COUNT(DISTINCT session_id) as affected_sessions,
            MIN(created_at) as oldest_error,
            MAX(created_at) as newest_error
        FROM error_logs
    ");
    $generalStats = $generalStmt->fetch(PDO::FETCH_ASSOC);
    
    // إحصائيات حسب النوع
    $typeStmt = $pdo->query("
        SELECT 
            error_type,
            COUNT(*) as count,
            COUNT(CASE WHEN is_resolved = 0 THEN 1 END) as unresolved_count,
            SUM(occurrence_count) as total_occurrences
        FROM error_logs
        GROUP BY error_type
        ORDER BY count DESC
    ");
    $typeStats = $typeStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // إحصائيات حسب اليوم (آخر 30 يوم)
    $dailyStmt = $pdo->query("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as count,
            COUNT(CASE WHEN error_level = 'critical' THEN 1 END) as critical_count,
            COUNT(CASE WHEN error_level = 'error' THEN 1 END) as error_count
        FROM error_logs
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date DESC
    ");
    $dailyStats = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // إحصائيات حسب الساعة (آخر 24 ساعة)
    $hourlyStmt = $pdo->query("
        SELECT 
            HOUR(created_at) as hour,
            COUNT(*) as count
        FROM error_logs
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        GROUP BY HOUR(created_at)
        ORDER BY hour
    ");
    $hourlyStats = $hourlyStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // أكثر الملفات التي تحتوي على أخطاء
    $topFilesStmt = $pdo->query("
        SELECT 
            file_path,
            COUNT(*) as error_count,
            COUNT(CASE WHEN is_resolved = 0 THEN 1 END) as unresolved_count
        FROM error_logs
        GROUP BY file_path
        ORDER BY error_count DESC
        LIMIT 10
    ");
    $topFiles = $topFilesStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // الأخطاء الأكثر تكراراً
    $mostFrequentStmt = $pdo->query("
        SELECT 
            error_hash,
            error_message,
            error_level,
            error_type,
            SUM(occurrence_count) as total_occurrences,
            COUNT(*) as instances,
            MAX(last_occurred_at) as last_seen
        FROM error_logs
        GROUP BY error_hash, error_message, error_level, error_type
        HAVING total_occurrences > 1
        ORDER BY total_occurrences DESC
        LIMIT 10
    ");
    $mostFrequent = $mostFrequentStmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse(true, [
        'general' => $generalStats,
        'by_type' => $typeStats,
        'daily' => $dailyStats,
        'hourly' => $hourlyStats,
        'top_files' => $topFiles,
        'most_frequent' => $mostFrequent
    ]);
}

/**
 * الحصول على أحدث الأخطاء
 */
function handleGetRecent(): void
{
    $limit = isset($_GET['limit']) ? min(50, max(1, (int)$_GET['limit'])) : 10;
    $level = $_GET['level'] ?? '';
    
    $sql = "SELECT 
                id, error_level, error_type, error_message, 
                file_path, line_number, occurrence_count, 
                is_resolved, created_at
            FROM error_logs 
            WHERE 1=1";
    
    $params = [];
    
    if (!empty($level)) {
        $sql .= " AND error_level = :level";
        $params[':level'] = $level;
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT :limit";
    
    $pdo = getPDOConnection();
    $stmt = $pdo->prepare($sql);
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    
    $stmt->execute();
    $errors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse(true, ['errors' => $errors, 'count' => count($errors)]);
}

/**
 * الحصول على أخطاء بنفس الـ Hash
 */
function handleGetByHash(): void
{
    $hash = $_GET['hash'] ?? '';
    
    if (empty($hash)) {
        sendResponse(false, null, 'Hash parameter is required', 400);
    }
    
    $pdo = getPDOConnection();
    
    $stmt = $pdo->prepare(
        "SELECT * FROM error_logs 
         WHERE error_hash = :hash 
         ORDER BY created_at DESC"
    );
    $stmt->execute([':hash' => $hash]);
    $errors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($errors)) {
        sendResponse(false, null, 'No errors found with this hash', 404);
    }
    
    // حساب الإحصائيات
    $totalOccurrences = 0;
    $resolved = 0;
    $unresolved = 0;
    
    foreach ($errors as $error) {
        $totalOccurrences += $error['occurrence_count'];
        if ($error['is_resolved']) {
            $resolved++;
        } else {
            $unresolved++;
        }
    }
    
    sendResponse(true, [
        'errors' => $errors,
        'stats' => [
            'total_instances' => count($errors),
            'total_occurrences' => $totalOccurrences,
            'resolved' => $resolved,
            'unresolved' => $unresolved
        ]
    ]);
}

/**
 * البحث في الأخطاء
 */
function handleSearch(): void
{
    $query = $_GET['q'] ?? '';
    $limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
    
    if (empty($query) || strlen($query) < 2) {
        sendResponse(false, null, 'Search query must be at least 2 characters', 400);
    }
    
    $sql = "SELECT 
                id, error_level, error_type, error_message, 
                file_path, line_number, occurrence_count, 
                is_resolved, created_at
            FROM error_logs 
            WHERE 
                error_message LIKE :query 
                OR file_path LIKE :query 
                OR error_type LIKE :query
            ORDER BY 
                CASE WHEN error_level = 'critical' THEN 1
                     WHEN error_level = 'error' THEN 2
                     WHEN error_level = 'warning' THEN 3
                     ELSE 4 END,
                created_at DESC
            LIMIT :limit";
    
    $pdo = getPDOConnection();
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':query', '%' . $query . '%');
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse(true, [
        'results' => $results,
        'count' => count($results),
        'query' => $query
    ]);
}

/**
 * معالج الأخطاء العام
 */
function handleException(Throwable $e): void
{
    ErrorHandler::error(
        'Unhandled exception in error_details API',
        ErrorHandler::TYPE_API,
        [
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    );
    
    sendResponse(false, null, 'Internal server error', 500);
}

// تسجيل معالج الأخطاء العام
set_exception_handler('handleException');