<?php
/**
 * مدير الإشعارات الشامل
 * NotificationManager.php
 * 
 * @package ChatBot Real Estate System
 * @version 3.0
 * @author Development Team
 * @description نظام إرسال الإشعارات والتقارير عبر الإيميل والواتساب
 */

namespace ChatBot;

use PDO;
use Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

class NotificationManager
{
    private PDO $pdo;
    private Logger $logger;
    private array $config;
    private array $templates;
    
    // أنواع الإشعارات
    private const NOTIFICATION_TYPES = [
        'system_error' => 'خطأ في النظام',
        'source_blocked' => 'حجب مصدر',
        'monthly_report' => 'تقرير شهري',
        'data_changes' => 'تغييرات البيانات',
        'performance_alert' => 'تنبيه الأداء',
        'backup_status' => 'حالة النسخ الاحتياطي',
        'scan_completed' => 'انتهاء المسح',
        'critical_alert' => 'تنبيه حرج'
    ];
    
    // قنوات الإرسال
    private const CHANNELS = ['email', 'whatsapp', 'telegram', 'slack'];
    
    public function __construct(PDO $pdo, Logger $logger, array $config = [])
    {
        $this->pdo = $pdo;
        $this->logger = $logger;
        $this->config = array_merge([
            // إعدادات الإيميل
            'email_host' => $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com',
            'email_port' => $_ENV['SMTP_PORT'] ?? 587,
            'email_username' => $_ENV['SMTP_USERNAME'] ?? '',
            'email_password' => $_ENV['SMTP_PASSWORD'] ?? '',
            'email_from' => $_ENV['EMAIL_FROM'] ?? 'system@21st-systems.com',
            'email_from_name' => $_ENV['EMAIL_FROM_NAME'] ?? '21ST Systems',
            
            // إعدادات الواتساب
            'whatsapp_api_url' => $_ENV['WHATSAPP_API_URL'] ?? '',
            'whatsapp_token' => $_ENV['WHATSAPP_TOKEN'] ?? '',
            'whatsapp_phone' => $_ENV['WHATSAPP_PHONE'] ?? '',
            
            // إعدادات التليجرام
            'telegram_bot_token' => $_ENV['TELEGRAM_BOT_TOKEN'] ?? '',
            'telegram_chat_id' => $_ENV['TELEGRAM_CHAT_ID'] ?? '',
            
            // إعدادات سلاك
            'slack_webhook' => $_ENV['SLACK_WEBHOOK'] ?? '',
            
            // إعدادات عامة
            'default_recipients' => $_ENV['DEFAULT_RECIPIENTS'] ?? 'admin@21st-systems.com',
            'enable_email' => true,
            'enable_whatsapp' => false,
            'enable_telegram' => false,
            'enable_slack' => false,
            'max_retries' => 3,
            'retry_delay' => 300, // 5 دقائق
            'rate_limit_per_hour' => 50
        ], $config);
        
        $this->loadTemplates();
    }

    /**
     * تحميل قوالب الإشعارات
     */
    private function loadTemplates(): void
    {
        $this->templates = [
            'system_error' => [
                'subject' => '🚨 خطأ في النظام - {error_type}',
                'template' => 'system_error',
                'priority' => 'high'
            ],
            'source_blocked' => [
                'subject' => '⛔ تم حجب مصدر البيانات - {source}',
                'template' => 'source_blocked',
                'priority' => 'high'
            ],
            'monthly_report' => [
                'subject' => '📊 التقرير الشهري للعقارات - {month} {year}',
                'template' => 'monthly_report',
                'priority' => 'normal'
            ],
            'data_changes' => [
                'subject' => '📈 تغييرات مهمة في البيانات - {date}',
                'template' => 'data_changes',
                'priority' => 'normal'
            ],
            'performance_alert' => [
                'subject' => '⚡ تنبيه أداء النظام - {metric}',
                'template' => 'performance_alert',
                'priority' => 'medium'
            ],
            'backup_status' => [
                'subject' => '💾 حالة النسخ الاحتياطي - {status}',
                'template' => 'backup_status',
                'priority' => 'low'
            ],
            'scan_completed' => [
                'subject' => '✅ انتهى مسح البيانات - {source}',
                'template' => 'scan_completed',
                'priority' => 'low'
            ],
            'critical_alert' => [
                'subject' => '🔥 تنبيه حرج - {alert_title}',
                'template' => 'critical_alert',
                'priority' => 'critical'
            ]
        ];
    }

    /**
     * إرسال إشعار
     */
    public function sendNotification(string $type, array $data = [], array $recipients = [], array $channels = ['email']): bool
    {
        $this->logger->info('بدء إرسال إشعار', [
            'type' => $type,
            'recipients_count' => count($recipients),
            'channels' => $channels,
            'timestamp' => date('Y-m-d H:i:s')
        ]);

        try {
            // التحقق من نوع الإشعار
            if (!isset($this->templates[$type])) {
                throw new Exception("نوع إشعار غير معروف: {$type}");
            }

            // التحقق من حدود الإرسال
            if (!$this->checkRateLimit()) {
                $this->logger->warning('تم تجاوز حد الإرسال للساعة الواحدة');
                return false;
            }

            $template = $this->templates[$type];
            
            // إعداد المستقبلين الافتراضيين
            if (empty($recipients)) {
                $recipients = explode(',', $this->config['default_recipients']);
            }

            // إعداد البيانات
            $notificationData = $this->prepareNotificationData($type, $data, $template);
            
            $results = [];
            
            // إرسال عبر القنوات المختلفة
            foreach ($channels as $channel) {
                if (!$this->isChannelEnabled($channel)) {
                    continue;
                }

                try {
                    $channelResult = $this->sendViaChannel($channel, $notificationData, $recipients);
                    $results[$channel] = $channelResult;
                    
                } catch (Exception $e) {
                    $this->logger->error("فشل الإرسال عبر {$channel}", [
                        'error' => $e->getMessage(),
                        'type' => $type
                    ]);
                    $results[$channel] = false;
                }
            }

            // تسجيل الإشعار في قاعدة البيانات
            $this->logNotification($type, $notificationData, $recipients, $results);

            $success = in_array(true, $results);
            
            if ($success) {
                $this->logger->info('تم إرسال الإشعار بنجاح', [
                    'type' => $type,
                    'successful_channels' => array_keys(array_filter($results))
                ]);
            }

            return $success;

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال الإشعار', [
                'type' => $type,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * إرسال التقرير الشهري
     */
    public function sendMonthlyReport(array $reportData): bool
    {
        $this->logger->info('بدء إرسال التقرير الشهري');

        try {
            // إعداد بيانات التقرير
            $month = $reportData['month'] ?? date('m');
            $year = $reportData['year'] ?? date('Y');
            $monthName = $this->getArabicMonthName($month);

            $data = [
                'month' => $monthName,
                'year' => $year,
                'total_properties' => $reportData['total_properties'] ?? 0,
                'new_properties' => $reportData['new_properties'] ?? 0,
                'updated_properties' => $reportData['updated_properties'] ?? 0,
                'price_changes' => $reportData['price_changes'] ?? 0,
                'top_sources' => $reportData['top_sources'] ?? [],
                'performance_metrics' => $reportData['performance_metrics'] ?? [],
                'system_health' => $reportData['system_health'] ?? [],
                'recommendations' => $reportData['recommendations'] ?? []
            ];

            // إنشاء مرفقات التقرير
            $attachments = $this->generateReportAttachments($reportData);

            return $this->sendNotification('monthly_report', $data, [], ['email']);

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال التقرير الشهري', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * إرسال تنبيه خطأ النظام
     */
    public function sendSystemError(string $errorType, string $message, array $context = []): bool
    {
        $data = [
            'error_type' => $errorType,
            'message' => $message,
            'context' => $context,
            'timestamp' => date('Y-m-d H:i:s'),
            'server_info' => [
                'php_version' => PHP_VERSION,
                'memory_usage' => $this->formatBytes(memory_get_usage(true)),
                'server_load' => sys_getloadavg()[0] ?? 'غير متاح'
            ]
        ];

        return $this->sendNotification('system_error', $data, [], ['email', 'telegram']);
    }

    /**
     * إرسال تنبيه حجب المصدر
     */
    public function sendSourceBlocked(string $source, string $reason, array $details = []): bool
    {
        $data = [
            'source' => $source,
            'reason' => $reason,
            'details' => $details,
            'timestamp' => date('Y-m-d H:i:s'),
            'retry_after' => $details['retry_after'] ?? 'غير محدد',
            'blocked_until' => $details['blocked_until'] ?? 'غير محدد'
        ];

        return $this->sendNotification('source_blocked', $data, [], ['email', 'telegram']);
    }

    /**
     * إرسال تنبيه تغييرات البيانات
     */
    public function sendDataChanges(array $changes, string $source): bool
    {
        $data = [
            'date' => date('Y-m-d'),
            'source' => $source,
            'total_changes' => count($changes),
            'price_changes' => array_filter($changes, fn($c) => isset($c['price'])),
            'content_changes' => array_filter($changes, fn($c) => isset($c['content'])),
            'new_properties' => array_filter($changes, fn($c) => $c['status'] === 'new'),
            'summary' => $this->generateChangesSummary($changes)
        ];

        return $this->sendNotification('data_changes', $data);
    }

    /**
     * إرسال عبر الإيميل
     */
    private function sendViaEmail(array $data, array $recipients): bool
    {
        try {
            $mail = new PHPMailer(true);
            
            // إعدادات SMTP
            $mail->isSMTP();
            $mail->Host = $this->config['email_host'];
            $mail->SMTPAuth = true;
            $mail->Username = $this->config['email_username'];
            $mail->Password = $this->config['email_password'];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->config['email_port'];
            $mail->CharSet = 'UTF-8';

            // إعداد المرسل
            $mail->setFrom($this->config['email_from'], $this->config['email_from_name']);

            // إضافة المستقبلين
            foreach ($recipients as $recipient) {
                $mail->addAddress(trim($recipient));
            }

            // إعداد المحتوى
            $mail->isHTML(true);
            $mail->Subject = $data['subject'];
            $mail->Body = $this->renderEmailTemplate($data);
            $mail->AltBody = strip_tags($data['content']);

            // إضافة المرفقات
            if (!empty($data['attachments'])) {
                foreach ($data['attachments'] as $attachment) {
                    $mail->addAttachment($attachment['path'], $attachment['name']);
                }
            }

            $result = $mail->send();
            
            if ($result) {
                $this->logger->info('تم إرسال الإيميل بنجاح', [
                    'recipients' => $recipients,
                    'subject' => $data['subject']
                ]);
            }

            return $result;

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال الإيميل', [
                'error' => $e->getMessage(),
                'recipients' => $recipients
            ]);
            return false;
        }
    }

    /**
     * إرسال عبر الواتساب
     */
    private function sendViaWhatsApp(array $data, array $recipients): bool
    {
        if (empty($this->config['whatsapp_api_url']) || empty($this->config['whatsapp_token'])) {
            return false;
        }

        try {
            $message = $this->formatWhatsAppMessage($data);
            
            foreach ($recipients as $recipient) {
                $phone = $this->formatPhoneNumber($recipient);
                
                $payload = [
                    'phone' => $phone,
                    'message' => $message,
                    'type' => 'text'
                ];

                $response = $this->sendWhatsAppRequest($payload);
                
                if (!$response) {
                    return false;
                }
            }

            $this->logger->info('تم إرسال رسالة واتساب بنجاح', [
                'recipients' => $recipients,
                'message_length' => strlen($message)
            ]);

            return true;

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال واتساب', [
                'error' => $e->getMessage(),
                'recipients' => $recipients
            ]);
            return false;
        }
    }

    /**
     * إرسال عبر التليجرام
     */
    private function sendViaTelegram(array $data, array $recipients): bool
    {
        if (empty($this->config['telegram_bot_token'])) {
            return false;
        }

        try {
            $message = $this->formatTelegramMessage($data);
            $chatId = $this->config['telegram_chat_id'];

            $url = "https://api.telegram.org/bot{$this->config['telegram_bot_token']}/sendMessage";
            
            $payload = [
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => 'HTML'
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $success = $httpCode === 200;

            if ($success) {
                $this->logger->info('تم إرسال رسالة تليجرام بنجاح');
            }

            return $success;

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال تليجرام', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * إرسال عبر سلاك
     */
    private function sendViaSlack(array $data, array $recipients): bool
    {
        if (empty($this->config['slack_webhook'])) {
            return false;
        }

        try {
            $message = $this->formatSlackMessage($data);
            
            $payload = [
                'text' => $data['subject'],
                'attachments' => [$message]
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $this->config['slack_webhook']);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $success = $httpCode === 200;

            if ($success) {
                $this->logger->info('تم إرسال رسالة سلاك بنجاح');
            }

            return $success;

        } catch (Exception $e) {
            $this->logger->error('فشل في إرسال سلاك', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * دوال مساعدة
     */
    
    private function sendViaChannel(string $channel, array $data, array $recipients): bool
    {
        switch ($channel) {
            case 'email':
                return $this->sendViaEmail($data, $recipients);
            case 'whatsapp':
                return $this->sendViaWhatsApp($data, $recipients);
            case 'telegram':
                return $this->sendViaTelegram($data, $recipients);
            case 'slack':
                return $this->sendViaSlack($data, $recipients);
            default:
                return false;
        }
    }

    private function isChannelEnabled(string $channel): bool
    {
        return $this->config["enable_{$channel}"] ?? false;
    }

    private function checkRateLimit(): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as count 
            FROM notification_log 
            WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return ($result['count'] ?? 0) < $this->config['rate_limit_per_hour'];
    }

    private function prepareNotificationData(string $type, array $data, array $template): array
    {
        $subject = $template['subject'];
        
        // استبدال المتغيرات في العنوان
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $subject = str_replace("{{$key}}", $value, $subject);
            }
        }

        return array_merge($data, [
            'type' => $type,
            'subject' => $subject,
            'template' => $template['template'],
            'priority' => $template['priority'],
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    private function renderEmailTemplate(array $data): string
    {
        $template = $data['template'];
        $content = '';

        switch ($template) {
            case 'system_error':
                $content = $this->renderSystemErrorTemplate($data);
                break;
            case 'source_blocked':
                $content = $this->renderSourceBlockedTemplate($data);
                break;
            case 'monthly_report':
                $content = $this->renderMonthlyReportTemplate($data);
                break;
            case 'data_changes':
                $content = $this->renderDataChangesTemplate($data);
                break;
            default:
                $content = $this->renderDefaultTemplate($data);
        }

        return $this->wrapInEmailLayout($content, $data);
    }

    private function renderSystemErrorTemplate(array $data): string
    {
        return "
            <h2>🚨 خطأ في النظام</h2>
            <p><strong>نوع الخطأ:</strong> {$data['error_type']}</p>
            <p><strong>الرسالة:</strong> {$data['message']}</p>
            <p><strong>التوقيت:</strong> {$data['timestamp']}</p>
            
            <h3>معلومات الخادم</h3>
            <ul>
                <li><strong>إصدار PHP:</strong> {$data['server_info']['php_version']}</li>
                <li><strong>استخدام الذاكرة:</strong> {$data['server_info']['memory_usage']}</li>
                <li><strong>حمل الخادم:</strong> {$data['server_info']['server_load']}</li>
            </ul>
            
            " . (!empty($data['context']) ? "<h3>السياق</h3><pre>" . json_encode($data['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>" : "") . "
        ";
    }

    private function renderSourceBlockedTemplate(array $data): string
    {
        return "
            <h2>⛔ تم حجب مصدر البيانات</h2>
            <p><strong>المصدر:</strong> {$data['source']}</p>
            <p><strong>السبب:</strong> {$data['reason']}</p>
            <p><strong>التوقيت:</strong> {$data['timestamp']}</p>
            <p><strong>إعادة المحاولة بعد:</strong> {$data['retry_after']}</p>
            <p><strong>محجوب حتى:</strong> {$data['blocked_until']}</p>
        ";
    }

    private function renderMonthlyReportTemplate(array $data): string
    {
        return "
            <h2>📊 التقرير الشهري للعقارات</h2>
            <p><strong>الشهر:</strong> {$data['month']} {$data['year']}</p>
            
            <h3>الإحصائيات</h3>
            <ul>
                <li><strong>إجمالي العقارات:</strong> " . number_format($data['total_properties']) . "</li>
                <li><strong>عقارات جديدة:</strong> " . number_format($data['new_properties']) . "</li>
                <li><strong>عقارات محدثة:</strong> " . number_format($data['updated_properties']) . "</li>
                <li><strong>تغييرات الأسعار:</strong> " . number_format($data['price_changes']) . "</li>
            </ul>
        ";
    }

    private function renderDataChangesTemplate(array $data): string
    {
        return "
            <h2>📈 تغييرات مهمة في البيانات</h2>
            <p><strong>التاريخ:</strong> {$data['date']}</p>
            <p><strong>المصدر:</strong> {$data['source']}</p>
            <p><strong>إجمالي التغييرات:</strong> {$data['total_changes']}</p>
            
            <h3>ملخص التغييرات</h3>
            <p>{$data['summary']}</p>
        ";
    }

    private function renderDefaultTemplate(array $data): string
    {
        $content = "<h2>{$data['subject']}</h2>";
        
        foreach ($data as $key => $value) {
            if (!in_array($key, ['subject', 'template', 'type', 'priority', 'timestamp'])) {
                if (is_array($value)) {
                    $content .= "<p><strong>{$key}:</strong> " . json_encode($value, JSON_UNESCAPED_UNICODE) . "</p>";
                } else {
                    $content .= "<p><strong>{$key}:</strong> {$value}</p>";
                }
            }
        }
        
        return $content;
    }

    private function wrapInEmailLayout(string $content, array $data): string
    {
        return "
        <!DOCTYPE html>
        <html dir='rtl' lang='ar'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>{$data['subject']}</title>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #007cba; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f9f9f9; }
                .footer { background: #333; color: white; padding: 15px; text-align: center; font-size: 12px; }
                h2 { color: #007cba; }
                .priority-{$data['priority']} { border-right: 5px solid " . $this->getPriorityColor($data['priority']) . "; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>21ST Systems</h1>
                    <p>نظام إدارة العقارات</p>
                </div>
                <div class='content priority-{$data['priority']}'>
                    {$content}
                    <hr>
                    <p><small>تم الإرسال في: {$data['timestamp']}</small></p>
                </div>
                <div class='footer'>
                    <p>&copy; 2025 21ST Systems. جميع الحقوق محفوظة.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }

    private function formatWhatsAppMessage(array $data): string
    {
        return "🏠 *21ST Systems*\n\n" .
               "*{$data['subject']}*\n\n" .
               "{$data['content']}\n\n" .
               "⏰ {$data['timestamp']}";
    }

    private function formatTelegramMessage(array $data): string
    {
        return "<b>🏠 21ST Systems</b>\n\n" .
               "<b>{$data['subject']}</b>\n\n" .
               "{$data['content']}\n\n" .
               "⏰ <i>{$data['timestamp']}</i>";
    }

    private function formatSlackMessage(array $data): array
    {
        return [
            'color' => $this->getPriorityColor($data['priority']),
            'title' => $data['subject'],
            'text' => $data['content'],
            'footer' => '21ST Systems',
            'ts' => time()
        ];
    }

    private function getPriorityColor(string $priority): string
    {
        return match($priority) {
            'critical' => '#ff0000',
            'high' => '#ff6600',
            'medium' => '#ffcc00',
            'normal' => '#0066cc',
            'low' => '#00cc66',
            default => '#666666'
        };
    }

    private function logNotification(string $type, array $data, array $recipients, array $results): void
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO notification_log 
                (type, subject, recipients, channels, success, data, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $type,
                $data['subject'],
                implode(',', $recipients),
                implode(',', array_keys($results)),
                in_array(true, $results) ? 1 : 0,
                json_encode($data, JSON_UNESCAPED_UNICODE)
            ]);
            
        } catch (Exception $e) {
            $this->logger->error('فشل في تسجيل الإشعار', [
                'error' => $e->getMessage()
            ]);
        }
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, 2) . ' ' . $units[$pow];
    }

    private function formatPhoneNumber(string $phone): string
    {
        // تنسيق رقم الهاتف للواتساب
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (substr($phone, 0, 1) === '0') {
            $phone = '2' . $phone; // إضافة كود مصر
        } elseif (substr($phone, 0, 2) !== '20') {
            $phone = '20' . $phone;
        }
        return $phone;
    }

    private function getArabicMonthName(int $month): string
    {
        $months = [
            1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
            5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
            9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'
        ];
        return $months[$month] ?? 'غير معروف';
    }

    private function generateChangesSummary(array $changes): string
    {
        $summary = [];
        
        foreach ($changes as $change) {
            if (isset($change['price'])) {
                $summary[] = 'تغيير سعر';
            }
            if (isset($change['content'])) {
                $summary[] = 'تحديث محتوى';
            }
            if ($change['status'] === 'new') {
                $summary[] = 'عقار جديد';
            }
        }
        
        return implode(', ', array_unique($summary));
    }

    private function sendWhatsAppRequest(array $payload): bool
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->config['whatsapp_api_url']);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->config['whatsapp_token']
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 200;
    }

    /**
     * إحصائيات الإشعارات
     */
    public function getNotificationStatistics(int $days = 30): array
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                type,
                COUNT(*) as total_sent,
                SUM(success) as successful,
                COUNT(*) - SUM(success) as failed,
                DATE(created_at) as date
            FROM notification_log 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY type, DATE(created_at)
            ORDER BY date DESC, total_sent DESC
        ");
        
        $stmt->execute([$days]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}