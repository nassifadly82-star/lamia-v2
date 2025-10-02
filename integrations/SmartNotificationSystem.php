<?php
/**
 * نظام الإشعارات الذكي - Smart Notification System
 * 
 * نظام متقدم لإدارة الإشعارات الفورية للفريق مع توزيع ذكي
 * وتصعيد تلقائي للحالات المعقدة
 * 
 * @package    LamiaNassif
 * @subpackage Integrations
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-09-29
 */

declare(strict_types=1);

namespace Lamaia\Integrations;

use PDO;
use DateTime;
use Exception;

class SmartNotificationSystem
{
    private PDO $pdo;
    private array $config;
    private array $teamMembers = [];
    private array $notificationChannels = [];
    
    // أنواع الإشعارات
    const TYPE_NEW_INQUIRY = 'new_inquiry';
    const TYPE_HIGH_PRIORITY = 'high_priority';
    const TYPE_ESCALATION = 'escalation';
    const TYPE_PRICE_REQUEST = 'price_request';
    const TYPE_COMPLAINT = 'complaint';
    const TYPE_FOLLOW_UP = 'follow_up';
    
    // مستويات الأولوية
    const PRIORITY_LOW = 1;
    const PRIORITY_MEDIUM = 2;
    const PRIORITY_HIGH = 3;
    const PRIORITY_URGENT = 4;
    const PRIORITY_CRITICAL = 5;
    
    // حالات الإشعار
    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_DELIVERED = 'delivered';
    const STATUS_READ = 'read';
    const STATUS_FAILED = 'failed';
    
    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = array_merge($this->getDefaultConfig(), $config);
        $this->loadTeamMembers();
        $this->loadNotificationChannels();
    }
    
    /**
     * الإعدادات الافتراضية
     */
    private function getDefaultConfig(): array
    {
        return [
            'auto_escalate' => true,
            'escalation_timeout' => 300, // 5 دقائق
            'max_retries' => 3,
            'notification_batch_size' => 50,
            'enable_email' => true,
            'enable_sms' => false,
            'enable_push' => true,
            'enable_slack' => true,
            'enable_telegram' => true,
            'working_hours_start' => '09:00',
            'working_hours_end' => '18:00',
            'timezone' => 'Africa/Cairo'
        ];
    }
    
    /**
     * تحميل أعضاء الفريق من قاعدة البيانات
     */
    private function loadTeamMembers(): void
    {
        try {
            $stmt = $this->pdo->query("
                SELECT 
                    id,
                    username,
                    email,
                    role,
                    phone,
                    notification_preferences,
                    available_status,
                    specialization
                FROM users 
                WHERE role IN ('admin', 'super', 'sales', 'support')
                AND active = 1
                ORDER BY role DESC, username ASC
            ");
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $prefs = json_decode($row['notification_preferences'] ?? '{}', true);
                $this->teamMembers[$row['id']] = [
                    'id' => $row['id'],
                    'username' => $row['username'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'role' => $row['role'],
                    'specialization' => $row['specialization'] ?? 'general',
                    'available' => ($row['available_status'] ?? 'available') === 'available',
                    'preferences' => $prefs
                ];
            }
        } catch (Exception $e) {
            error_log("خطأ في تحميل أعضاء الفريق: " . $e->getMessage());
        }
    }
    
    /**
     * تحميل قنوات الإشعارات المفعلة
     */
    private function loadNotificationChannels(): void
    {
        $this->notificationChannels = [
            'email' => $this->config['enable_email'],
            'sms' => $this->config['enable_sms'],
            'push' => $this->config['enable_push'],
            'slack' => $this->config['enable_slack'],
            'telegram' => $this->config['enable_telegram']
        ];
    }
    
    /**
     * إرسال إشعار جديد
     */
    public function sendNotification(array $data): array
    {
        try {
            // تحديد الأولوية
            $priority = $this->determinePriority($data);
            
            // تحديد نوع الإشعار
            $type = $this->determineNotificationType($data);
            
            // اختيار المستقبل المناسب
            $recipients = $this->selectRecipients($type, $priority, $data);
            
            if (empty($recipients)) {
                throw new Exception("لا يوجد مستقبلين متاحين للإشعار");
            }
            
            // إنشاء سجل الإشعار
            $notificationId = $this->createNotificationRecord($data, $type, $priority, $recipients);
            
            // إرسال عبر القنوات المختلفة
            $results = $this->dispatchToChannels($notificationId, $recipients, $data);
            
            // جدولة التصعيد التلقائي إذا لزم الأمر
            if ($this->config['auto_escalate'] && $priority >= self::PRIORITY_HIGH) {
                $this->scheduleAutoEscalation($notificationId, $data);
            }
            
            return [
                'success' => true,
                'notification_id' => $notificationId,
                'priority' => $priority,
                'type' => $type,
                'recipients_count' => count($recipients),
                'channels_sent' => $results
            ];
            
        } catch (Exception $e) {
            error_log("خطأ في إرسال الإشعار: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * تحديد أولوية الإشعار تلقائياً
     */
    private function determinePriority(array $data): int
    {
        $message = $data['message'] ?? '';
        $keywords = $data['keywords'] ?? [];
        
        // كلمات مفتاحية للأولوية الحرجة
        $criticalKeywords = ['عاجل', 'urgent', 'شكوى', 'complaint', 'مشكلة كبيرة', 'major issue'];
        
        // كلمات مفتاحية للأولوية العالية
        $highKeywords = ['مهم', 'important', 'سريع', 'fast', 'اليوم', 'today'];
        
        // كلمات مفتاحية للأولوية المتوسطة
        $mediumKeywords = ['استفسار', 'inquiry', 'سؤال', 'question'];
        
        foreach ($criticalKeywords as $keyword) {
            if (stripos($message, $keyword) !== false || in_array($keyword, $keywords)) {
                return self::PRIORITY_CRITICAL;
            }
        }
        
        foreach ($highKeywords as $keyword) {
            if (stripos($message, $keyword) !== false || in_array($keyword, $keywords)) {
                return self::PRIORITY_HIGH;
            }
        }
        
        foreach ($mediumKeywords as $keyword) {
            if (stripos($message, $keyword) !== false || in_array($keyword, $keywords)) {
                return self::PRIORITY_MEDIUM;
            }
        }
        
        // إذا كان طلب سعر
        if (isset($data['is_price_request']) && $data['is_price_request']) {
            return self::PRIORITY_HIGH;
        }
        
        return self::PRIORITY_LOW;
    }
    
    /**
     * تحديد نوع الإشعار
     */
    private function determineNotificationType(array $data): string
    {
        if (isset($data['is_price_request']) && $data['is_price_request']) {
            return self::TYPE_PRICE_REQUEST;
        }
        
        if (isset($data['is_complaint']) && $data['is_complaint']) {
            return self::TYPE_COMPLAINT;
        }
        
        if (isset($data['needs_follow_up']) && $data['needs_follow_up']) {
            return self::TYPE_FOLLOW_UP;
        }
        
        return self::TYPE_NEW_INQUIRY;
    }
    
    /**
     * اختيار المستقبلين المناسبين بذكاء
     */
    private function selectRecipients(string $type, int $priority, array $data): array
    {
        $recipients = [];
        
        // حسب نوع الإشعار والأولوية
        foreach ($this->teamMembers as $member) {
            // تحقق من التوفر
            if (!$member['available']) continue;
            
            // تحقق من التخصص
            $specialization = $member['specialization'];
            
            if ($type === self::TYPE_PRICE_REQUEST && $specialization !== 'sales') {
                continue; // طلبات الأسعار للمبيعات فقط
            }
            
            if ($type === self::TYPE_COMPLAINT && !in_array($specialization, ['support', 'general'])) {
                continue; // الشكاوى للدعم
            }
            
            // تحقق من تفضيلات الإشعارات
            $prefs = $member['preferences'];
            if (isset($prefs['notify_' . $type]) && !$prefs['notify_' . $type]) {
                continue; // هذا العضو لا يريد إشعارات من هذا النوع
            }
            
            // تحقق من الأولوية
            if ($priority >= self::PRIORITY_HIGH || $member['role'] === 'super') {
                $recipients[] = $member;
            } elseif ($priority >= self::PRIORITY_MEDIUM && $member['role'] === 'admin') {
                $recipients[] = $member;
            }
        }
        
        // إذا لم نجد أحداً، أرسل للجميع المتاحين
        if (empty($recipients) && $priority >= self::PRIORITY_HIGH) {
            $recipients = array_filter($this->teamMembers, fn($m) => $m['available']);
        }
        
        return $recipients;
    }
    
    /**
     * إنشاء سجل الإشعار في قاعدة البيانات
     */
    private function createNotificationRecord(array $data, string $type, int $priority, array $recipients): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO smart_notifications (
                conversation_id,
                type,
                priority,
                title,
                message,
                data_json,
                recipients_json,
                status,
                created_at
            ) VALUES (
                :conversation_id,
                :type,
                :priority,
                :title,
                :message,
                :data_json,
                :recipients_json,
                :status,
                NOW()
            )
        ");
        
        $recipientIds = array_column($recipients, 'id');
        
        $stmt->execute([
            ':conversation_id' => $data['conversation_id'] ?? null,
            ':type' => $type,
            ':priority' => $priority,
            ':title' => $data['title'] ?? 'إشعار جديد',
            ':message' => $data['message'] ?? '',
            ':data_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
            ':recipients_json' => json_encode($recipientIds),
            ':status' => self::STATUS_PENDING
        ]);
        
        return (int)$this->pdo->lastInsertId();
    }
    
    /**
     * إرسال الإشعار عبر القنوات المختلفة
     */
    private function dispatchToChannels(int $notificationId, array $recipients, array $data): array
    {
        $results = [];
        
        foreach ($recipients as $recipient) {
            $prefs = $recipient['preferences'];
            
            // البريد الإلكتروني
            if ($this->notificationChannels['email'] && ($prefs['email_notifications'] ?? true)) {
                $results['email'][] = $this->sendEmailNotification($recipient, $data);
            }
            
            // الرسائل النصية
            if ($this->notificationChannels['sms'] && ($prefs['sms_notifications'] ?? false)) {
                $results['sms'][] = $this->sendSMSNotification($recipient, $data);
            }
            
            // الإشعارات الفورية
            if ($this->notificationChannels['push'] && ($prefs['push_notifications'] ?? true)) {
                $results['push'][] = $this->sendPushNotification($recipient, $data);
            }
            
            // Slack
            if ($this->notificationChannels['slack'] && isset($prefs['slack_id'])) {
                $results['slack'][] = $this->sendSlackNotification($recipient, $data);
            }
            
            // Telegram
            if ($this->notificationChannels['telegram'] && isset($prefs['telegram_id'])) {
                $results['telegram'][] = $this->sendTelegramNotification($recipient, $data);
            }
        }
        
        // تحديث حالة الإشعار
        $this->updateNotificationStatus($notificationId, self::STATUS_SENT, $results);
        
        return $results;
    }
    
    /**
     * إرسال إشعار عبر البريد الإلكتروني
     */
    private function sendEmailNotification(array $recipient, array $data): bool
    {
        try {
            $to = $recipient['email'];
            $subject = $data['title'] ?? 'إشعار جديد من لامايا نصيف';
            $message = $this->formatEmailMessage($data);
            
            $headers = [
                'From: Lamia Nassif <noreply@yourcompany.com>',
                'Reply-To: support@yourcompany.com',
                'Content-Type: text/html; charset=UTF-8',
                'X-Priority: ' . $this->getEmailPriority($data['priority'] ?? self::PRIORITY_MEDIUM)
            ];
            
            return mail($to, $subject, $message, implode("\r\n", $headers));
            
        } catch (Exception $e) {
            error_log("خطأ في إرسال البريد: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تنسيق رسالة البريد الإلكتروني
     */
    private function formatEmailMessage(array $data): string
    {
        $message = $data['message'] ?? '';
        $conversationId = $data['conversation_id'] ?? '';
        
        $html = "
        <html dir='rtl'>
        <body style='font-family: Arial, sans-serif; direction: rtl;'>
            <div style='background: #f5f5f5; padding: 20px;'>
                <div style='background: white; padding: 20px; border-radius: 10px;'>
                    <h2 style='color: #333;'>إشعار جديد من لامايا نصيف</h2>
                    <p style='font-size: 16px; line-height: 1.6;'>{$message}</p>
                    " . ($conversationId ? "<p><strong>رقم المحادثة:</strong> {$conversationId}</p>" : "") . "
                    <hr style='margin: 20px 0;'>
                    <p style='color: #666; font-size: 14px;'>
                        يرجى الرد على هذا الإشعار في أقرب وقت ممكن.
                    </p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return $html;
    }
    
    /**
     * تحديد أولوية البريد
     */
    private function getEmailPriority(int $priority): int
    {
        return match($priority) {
            self::PRIORITY_CRITICAL, self::PRIORITY_URGENT => 1, // عالي
            self::PRIORITY_HIGH => 2, // متوسط عالي
            self::PRIORITY_MEDIUM => 3, // عادي
            default => 4 // منخفض
        };
    }
    
    /**
     * إرسال رسالة نصية SMS
     */
    private function sendSMSNotification(array $recipient, array $data): bool
    {
        // TODO: تكامل مع خدمة SMS (Twilio, Nexmo, etc.)
        return true;
    }
    
    /**
     * إرسال إشعار فوري Push
     */
    private function sendPushNotification(array $recipient, array $data): bool
    {
        // TODO: تكامل مع Firebase Cloud Messaging أو OneSignal
        return true;
    }
    
    /**
     * إرسال إشعار عبر Slack
     */
    private function sendSlackNotification(array $recipient, array $data): bool
    {
        // TODO: تكامل مع Slack API
        return true;
    }
    
    /**
     * إرسال إشعار عبر Telegram
     */
    private function sendTelegramNotification(array $recipient, array $data): bool
    {
        // TODO: تكامل مع Telegram Bot API
        return true;
    }
    
    /**
     * جدولة التصعيد التلقائي
     */
    private function scheduleAutoEscalation(int $notificationId, array $data): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO notification_escalations (
                notification_id,
                scheduled_at,
                status
            ) VALUES (
                :notification_id,
                DATE_ADD(NOW(), INTERVAL :timeout SECOND),
                'pending'
            )
        ");
        
        $stmt->execute([
            ':notification_id' => $notificationId,
            ':timeout' => $this->config['escalation_timeout']
        ]);
    }
    
    /**
     * معالجة التصعيدات المعلقة
     */
    public function processEscalations(): void
    {
        try {
            $stmt = $this->pdo->query("
                SELECT 
                    ne.*,
                    sn.data_json,
                    sn.type,
                    sn.priority
                FROM notification_escalations ne
                JOIN smart_notifications sn ON ne.notification_id = sn.id
                WHERE ne.status = 'pending'
                AND ne.scheduled_at <= NOW()
                AND sn.status NOT IN ('read', 'resolved')
            ");
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $this->escalateNotification($row);
            }
            
        } catch (Exception $e) {
            error_log("خطأ في معالجة التصعيدات: " . $e->getMessage());
        }
    }
    
    /**
     * تصعيد إشعار لمستوى أعلى
     */
    private function escalateNotification(array $escalation): void
    {
        // رفع الأولوية
        $newPriority = min((int)$escalation['priority'] + 1, self::PRIORITY_CRITICAL);
        
        // إرسال لمستوى إداري أعلى
        $superAdmins = array_filter($this->teamMembers, fn($m) => $m['role'] === 'super');
        
        if (!empty($superAdmins)) {
            $data = json_decode($escalation['data_json'], true);
            $data['escalated'] = true;
            $data['priority'] = $newPriority;
            
            $this->sendNotification($data);
        }
        
        // تحديث حالة التصعيد
        $stmt = $this->pdo->prepare("
            UPDATE notification_escalations 
            SET status = 'escalated', escalated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([':id' => $escalation['id']]);
    }
    
    /**
     * تحديث حالة الإشعار
     */
    private function updateNotificationStatus(int $notificationId, string $status, array $results = []): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE smart_notifications 
            SET 
                status = :status,
                delivery_results = :results,
                updated_at = NOW()
            WHERE id = :id
        ");
        
        $stmt->execute([
            ':id' => $notificationId,
            ':status' => $status,
            ':results' => json_encode($results, JSON_UNESCAPED_UNICODE)
        ]);
    }
    
    /**
     * الحصول على إحصائيات الإشعارات
     */
    public function getStatistics(string $period = 'today'): array
    {
        $dateCondition = match($period) {
            'today' => "DATE(created_at) = CURDATE()",
            'week' => "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            'month' => "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            default => "1=1"
        };
        
        $stmt = $this->pdo->query("
            SELECT 
                COUNT(*) as total_notifications,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) as read_count,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                AVG(CASE WHEN priority > 0 THEN priority END) as avg_priority,
                COUNT(DISTINCT type) as types_count
            FROM smart_notifications
            WHERE {$dateCondition}
        ");
        
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    /**
     * الحصول على تقرير أداء الفريق
     */
    public function getTeamPerformance(): array
    {
        $stmt = $this->pdo->query("
            SELECT 
                u.id,
                u.username,
                u.role,
                COUNT(nr.id) as notifications_received,
                SUM(CASE WHEN nr.read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count,
                AVG(TIMESTAMPDIFF(MINUTE, nr.created_at, nr.read_at)) as avg_response_time
            FROM users u
            LEFT JOIN notification_recipients nr ON u.id = nr.user_id
            WHERE u.role IN ('admin', 'super', 'sales', 'support')
            AND nr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY u.id
            ORDER BY avg_response_time ASC
        ");
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// جدول قاعدة البيانات المطلوب:
/*
CREATE TABLE IF NOT EXISTS smart_notifications (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT,
    type VARCHAR(50) NOT NULL,
    priority TINYINT DEFAULT 1,
    title VARCHAR(255),
    message TEXT,
    data_json JSON,
    recipients_json JSON,
    status VARCHAR(20) DEFAULT 'pending',
    delivery_results JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_priority (priority),
    INDEX idx_created (created_at)
);

CREATE TABLE IF NOT EXISTS notification_escalations (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT NOT NULL,
    scheduled_at TIMESTAMP NOT NULL,
    escalated_at TIMESTAMP NULL,
    status VARCHAR(20) DEFAULT 'pending',
    FOREIGN KEY (notification_id) REFERENCES smart_notifications(id) ON DELETE CASCADE,
    INDEX idx_scheduled (scheduled_at, status)
);

CREATE TABLE IF NOT EXISTS notification_recipients (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    read_at TIMESTAMP NULL,
    responded_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (notification_id) REFERENCES smart_notifications(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
*/