<?php
declare(strict_types=1);

/**
 * =====================================================
 * 21ST Systems - Task Management API
 * =====================================================
 * API لإدارة المهام والعمليات في الخلفية
 * يدعم تتبع التقدم والإلغاء والاستمرارية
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
Security::setSecurityHeaders();

// التحقق من المصادقة
if (empty($_SESSION['uid'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user']['id'];
$userRole = $_SESSION['user']['role'] ?? 'user';

/**
 * فئة إدارة المهام
 */
class TaskManager {
    private PDO $pdo;
    private int $userId;
    private string $userRole;
    private array $activeTasks;
    
    public function __construct(PDO $pdo, int $userId, string $userRole) {
        $this->pdo = $pdo;
        $this->userId = $userId;
        $this->userRole = $userRole;
        $this->loadActiveTasks();
    }
    
    /**
     * تحميل المهام النشطة من قاعدة البيانات
     */
    private function loadActiveTasks(): void {
        $stmt = $this->pdo->prepare("
            SELECT * FROM task_progress 
            WHERE user_id = :user_id 
            AND status IN ('pending', 'running', 'paused')
            AND expires_at > NOW()
            ORDER BY created_at DESC
        ");
        $stmt->execute([':user_id' => $this->userId]);
        $this->activeTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * بدء مهمة جديدة
     */
    public function startTask(array $data): array {
        $taskId = $data['id'] ?? $this->generateTaskId();
        $taskType = $data['type'] ?? 'general';
        $title = $data['title'] ?? 'مهمة جديدة';
        $cancellable = $data['cancellable'] ?? true;
        
        // التحقق من الصلاحيات
        if (!$this->canStartTask($taskType)) {
            return ['ok' => false, 'error' => 'insufficient_permissions'];
        }
        
        // إنشاء سجل المهمة
        $stmt = $this->pdo->prepare("
            INSERT INTO task_progress (
                task_id, user_id, task_type, title, status, 
                progress, cancellable, created_at, updated_at, expires_at
            ) VALUES (
                :task_id, :user_id, :task_type, :title, 'pending',
                0, :cancellable, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR)
            )
            ON DUPLICATE KEY UPDATE
                status = 'running',
                updated_at = NOW(),
                expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR)
        ");
        
        $stmt->execute([
            ':task_id' => $taskId,
            ':user_id' => $this->userId,
            ':task_type' => $taskType,
            ':title' => $title,
            ':cancellable' => $cancellable ? 1 : 0
        ]);
        
        // تسجيل بداية المهمة
        Logger::info('Task started', [
            'task_id' => $taskId,
            'user_id' => $this->userId,
            'task_type' => $taskType,
            'title' => $title
        ]);
        
        return [
            'ok' => true,
            'task_id' => $taskId,
            'status' => 'started'
        ];
    }
    
    /**
     * تحديث تقدم المهمة
     */
    public function updateTask(array $data): array {
        $taskId = $data['taskId'] ?? '';
        $progress = max(0, min(100, (int)($data['progress'] ?? 0)));
        $details = $data['details'] ?? '';
        $status = $data['status'] ?? 'running';
        
        if (empty($taskId)) {
            return ['ok' => false, 'error' => 'missing_task_id'];
        }
        
        // التحقق من ملكية المهمة
        if (!$this->canUpdateTask($taskId)) {
            return ['ok' => false, 'error' => 'access_denied'];
        }
        
        $stmt = $this->pdo->prepare("
            UPDATE task_progress 
            SET progress = :progress, 
                details = :details, 
                status = :status,
                updated_at = NOW()
            WHERE task_id = :task_id 
            AND user_id = :user_id
        ");
        
        $stmt->execute([
            ':progress' => $progress,
            ':details' => $details,
            ':status' => $status,
            ':task_id' => $taskId,
            ':user_id' => $this->userId
        ]);
        
        // إذا اكتملت المهمة
        if ($progress >= 100 || $status === 'completed') {
            $this->completeTask($taskId, 'success');
        }
        
        return [
            'ok' => true,
            'progress' => $progress,
            'status' => $status
        ];
    }
    
    /**
     * إكمال المهمة
     */
    public function completeTask(string $taskId, string $status = 'success', string $message = ''): array {
        if (!$this->canUpdateTask($taskId)) {
            return ['ok' => false, 'error' => 'access_denied'];
        }
        
        $finalProgress = $status === 'success' ? 100 : null;
        
        $stmt = $this->pdo->prepare("
            UPDATE task_progress 
            SET status = :status,
                progress = COALESCE(:progress, progress),
                completed_at = NOW(),
                updated_at = NOW(),
                result_message = :message
            WHERE task_id = :task_id 
            AND user_id = :user_id
        ");
        
        $stmt->execute([
            ':status' => $status === 'success' ? 'completed' : 'failed',
            ':progress' => $finalProgress,
            ':message' => $message,
            ':task_id' => $taskId,
            ':user_id' => $this->userId
        ]);
        
        Logger::info('Task completed', [
            'task_id' => $taskId,
            'user_id' => $this->userId,
            'status' => $status,
            'message' => $message
        ]);
        
        return [
            'ok' => true,
            'task_id' => $taskId,
            'status' => $status
        ];
    }
    
    /**
     * إلغاء المهمة
     */
    public function cancelTask(string $taskId): array {
        if (!$this->canCancelTask($taskId)) {
            return ['ok' => false, 'error' => 'cannot_cancel'];
        }
        
        // إشارة الإلغاء للعملية
        $stmt = $this->pdo->prepare("
            UPDATE task_progress 
            SET status = 'cancelled',
                cancelled_at = NOW(),
                updated_at = NOW(),
                result_message = 'تم الإلغاء بواسطة المستخدم'
            WHERE task_id = :task_id 
            AND user_id = :user_id
            AND cancellable = 1
        ");
        
        $stmt->execute([
            ':task_id' => $taskId,
            ':user_id' => $this->userId
        ]);
        
        if ($stmt->rowCount() > 0) {
            Logger::info('Task cancelled', [
                'task_id' => $taskId,
                'user_id' => $this->userId
            ]);
            
            return [
                'ok' => true,
                'task_id' => $taskId,
                'status' => 'cancelled'
            ];
        }
        
        return ['ok' => false, 'error' => 'cancel_failed'];
    }
    
    /**
     * الحصول على حالة المهام
     */
    public function getTaskStatus(string $taskId = null): array {
        if ($taskId) {
            // مهمة واحدة
            $stmt = $this->pdo->prepare("
                SELECT * FROM task_progress 
                WHERE task_id = :task_id 
                AND user_id = :user_id
            ");
            $stmt->execute([
                ':task_id' => $taskId,
                ':user_id' => $this->userId
            ]);
            
            $task = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$task) {
                return ['ok' => false, 'error' => 'task_not_found'];
            }
            
            return [
                'ok' => true,
                'task' => $this->formatTask($task)
            ];
        } else {
            // جميع المهام النشطة
            $stmt = $this->pdo->prepare("
                SELECT * FROM task_progress 
                WHERE user_id = :user_id 
                AND status IN ('running', 'paused', 'pending')
                AND expires_at > NOW()
                ORDER BY updated_at DESC
            ");
            $stmt->execute([':user_id' => $this->userId]);
            
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return [
                'ok' => true,
                'tasks' => array_map([$this, 'formatTask'], $tasks)
            ];
        }
    }
    
    /**
     * تنظيف المهام المنتهية
     */
    public function cleanupTasks(): array {
        $stmt = $this->pdo->prepare("
            DELETE FROM task_progress 
            WHERE (
                (status IN ('completed', 'failed', 'cancelled') AND completed_at < DATE_SUB(NOW(), INTERVAL 1 HOUR))
                OR expires_at < NOW()
            )
            AND user_id = :user_id
        ");
        
        $stmt->execute([':user_id' => $this->userId]);
        $cleaned = $stmt->rowCount();
        
        Logger::info('Tasks cleaned up', [
            'user_id' => $this->userId,
            'count' => $cleaned
        ]);
        
        return [
            'ok' => true,
            'cleaned_count' => $cleaned
        ];
    }
    
    /**
     * تنسيق بيانات المهمة للإرسال
     */
    private function formatTask(array $task): array {
        return [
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
    
    /**
     * التحقق من إمكانية بدء المهمة
     */
    private function canStartTask(string $taskType): bool {
        // صلاحيات حسب نوع المهمة
        $restrictedTypes = ['backup', 'system_maintenance', 'user_management'];
        
        if (in_array($taskType, $restrictedTypes)) {
            return in_array($this->userRole, ['admin', 'super']);
        }
        
        return true;
    }
    
    /**
     * التحقق من إمكانية تحديث المهمة
     */
    private function canUpdateTask(string $taskId): bool {
        $stmt = $this->pdo->prepare("
            SELECT user_id FROM task_progress 
            WHERE task_id = :task_id
        ");
        $stmt->execute([':task_id' => $taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $task && ((int)$task['user_id'] === $this->userId || $this->userRole === 'super');
    }
    
    /**
     * التحقق من إمكانية إلغاء المهمة
     */
    private function canCancelTask(string $taskId): bool {
        $stmt = $this->pdo->prepare("
            SELECT user_id, cancellable FROM task_progress 
            WHERE task_id = :task_id
            AND status IN ('running', 'pending', 'paused')
        ");
        $stmt->execute([':task_id' => $taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $task && (bool)$task['cancellable'] && 
               ((int)$task['user_id'] === $this->userId || $this->userRole === 'super');
    }
    
    /**
     * توليد معرف مهمة فريد
     */
    private function generateTaskId(): string {
        return 'task_' . $this->userId . '_' . time() . '_' . bin2hex(random_bytes(4));
    }
}

// معالجة الطلبات
try {
    $taskManager = new TaskManager(DB::pdo(), $userId, $userRole);
    
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? $_GET['action'] ?? '';
    
    switch ($action) {
        case 'start_task':
            $result = $taskManager->startTask($input);
            break;
            
        case 'update_task':
            $result = $taskManager->updateTask($input);
            break;
            
        case 'complete_task':
            $taskId = $input['taskId'] ?? '';
            $status = $input['status'] ?? 'success';
            $message = $input['message'] ?? '';
            $result = $taskManager->completeTask($taskId, $status, $message);
            break;
            
        case 'cancel_task':
            $taskId = $input['taskId'] ?? '';
            $result = $taskManager->cancelTask($taskId);
            break;
            
        case 'get_status':
            $taskId = $input['taskId'] ?? null;
            $result = $taskManager->getTaskStatus($taskId);
            break;
            
        case 'cleanup':
            $result = $taskManager->cleanupTasks();
            break;
            
        default:
            $result = ['ok' => false, 'error' => 'invalid_action'];
            break;
    }
    
} catch (Throwable $e) {
    Logger::error('Task management error', [
        'user_id' => $userId,
        'action' => $action ?? 'unknown',
        'error' => $e->getMessage()
    ]);
    
    $result = [
        'ok' => false,
        'error' => 'internal_error',
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'حدث خطأ داخلي'
    ];
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);