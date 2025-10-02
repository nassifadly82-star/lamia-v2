<?php
declare(strict_types=1);

/**
 * =====================================================
 * 21ST Systems - Task Status API
 * =====================================================
 * API للتحقق من حالة المهام الجارية
 * 
 * @version 2.0.0
 * @author 21ST Systems Team
 * =====================================================
 */

$APP = dirname(__DIR__,2).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';

Security::startSessionJSON();

// التحقق من المصادقة
if (empty($_SESSION['uid'])) {
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user']['id'];
$pdo = DB::pdo();

try {
    // الحصول على المهام النشطة
    $stmt = $pdo->prepare("
        SELECT task_id, title, task_type, status, progress, 
               details, result_message, cancellable,
               created_at, updated_at, completed_at
        FROM task_progress 
        WHERE user_id = :user_id 
        AND (
            status IN ('running', 'pending', 'paused')
            OR (status IN ('completed', 'failed', 'cancelled') AND completed_at > DATE_SUB(NOW(), INTERVAL 30 SECOND))
        )
        AND expires_at > NOW()
        ORDER BY updated_at DESC
    ");
    
    $stmt->execute([':user_id' => $userId]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // تنسيق البيانات
    $formattedTasks = [];
    foreach ($tasks as $task) {
        $formattedTasks[] = [
            'id' => $task['task_id'],
            'title' => $task['title'],
            'type' => $task['task_type'],
            'status' => $task['status'],
            'progress' => (int)$task['progress'],
            'details' => $task['details'] ?? '',
            'message' => $task['result_message'] ?? '',
            'cancellable' => (bool)$task['cancellable'],
            'created_at' => $task['created_at'],
            'updated_at' => $task['updated_at'],
            'completed_at' => $task['completed_at']
        ];
    }
    
    echo json_encode([
        'ok' => true,
        'tasks' => $formattedTasks,
        'count' => count($formattedTasks),
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'database_error',
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'حدث خطأ في قاعدة البيانات'
    ], JSON_UNESCAPED_UNICODE);
}