<?php
declare(strict_types=1);

/**
 * =====================================================
 * 21ST Systems - Cancel Task API
 * =====================================================
 * API لإلغاء المهام الجارية
 * 
 * @version 2.0.0
 * @author 21ST Systems Team
 * =====================================================
 */

$APP = dirname(__DIR__,2).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Logger.php';

Security::startSessionJSON();

// التحقق من المصادقة
if (empty($_SESSION['uid'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user']['id'];
$userRole = $_SESSION['user']['role'] ?? 'user';

try {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $taskId = $input['taskId'] ?? '';
    
    if (empty($taskId)) {
        echo json_encode(['ok' => false, 'error' => 'missing_task_id']);
        exit;
    }
    
    $pdo = DB::pdo();
    
    // التحقق من وجود المهمة وصلاحية الإلغاء
    $stmt = $pdo->prepare("
        SELECT task_id, user_id, task_type, title, status, cancellable
        FROM task_progress 
        WHERE task_id = :task_id
        AND (user_id = :user_id OR :is_admin = 1)
        AND status IN ('running', 'pending', 'paused')
        AND cancellable = 1
    ");
    
    $stmt->execute([
        ':task_id' => $taskId,
        ':user_id' => $userId,
        ':is_admin' => $userRole === 'super' ? 1 : 0
    ]);
    
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        echo json_encode([
            'ok' => false, 
            'error' => 'task_not_found_or_not_cancellable',
            'message' => 'المهمة غير موجودة أو لا يمكن إلغاؤها'
        ]);
        exit;
    }
    
    // تحديث حالة المهمة إلى ملغية
    $cancelStmt = $pdo->prepare("
        UPDATE task_progress 
        SET status = 'cancelled',
            progress = GREATEST(progress, 0),
            result_message = 'تم الإلغاء بواسطة المستخدم',
            cancelled_at = NOW(),
            updated_at = NOW()
        WHERE task_id = :task_id
    ");
    
    $cancelStmt->execute([':task_id' => $taskId]);
    
    if ($cancelStmt->rowCount() > 0) {
        Logger::info('Task cancelled successfully', [
            'task_id' => $taskId,
            'task_title' => $task['title'],
            'task_type' => $task['task_type'],
            'cancelled_by_user' => $userId,
            'original_user' => $task['user_id']
        ]);
        
        // إنشاء إشارة إلغاء للعمليات الجارية
        $signalFile = sys_get_temp_dir() . '/cancel_' . $taskId;
        file_put_contents($signalFile, json_encode([
            'cancelled_at' => date('Y-m-d H:i:s'),
            'cancelled_by' => $userId,
            'task_id' => $taskId
        ]));
        
        echo json_encode([
            'ok' => true,
            'task_id' => $taskId,
            'status' => 'cancelled',
            'message' => 'تم إلغاء المهمة بنجاح'
        ]);
    } else {
        echo json_encode([
            'ok' => false,
            'error' => 'cancel_failed',
            'message' => 'فشل في إلغاء المهمة'
        ]);
    }
    
} catch (Throwable $e) {
    Logger::error('Error cancelling task', [
        'task_id' => $taskId ?? 'unknown',
        'user_id' => $userId,
        'error' => $e->getMessage()
    ]);
    
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'internal_error',
        'message' => 'حدث خطأ أثناء إلغاء المهمة'
    ]);
}

/**
 * دالة مساعدة للتحقق من إشارات الإلغاء
 * يمكن استخدامها في العمليات طويلة المدى
 */
function checkCancellationSignal(string $taskId): bool {
    $signalFile = sys_get_temp_dir() . '/cancel_' . $taskId;
    if (file_exists($signalFile)) {
        @unlink($signalFile); // حذف الإشارة بعد قراءتها
        return true;
    }
    return false;
}

// تصدير الدالة للاستخدام في ملفات أخرى
if (!function_exists('checkTaskCancellation')) {
    function checkTaskCancellation(string $taskId): bool {
        return checkCancellationSignal($taskId);
    }
}