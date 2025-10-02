<?php
/**
 * API التصدير والتكامل مع CRM - لامايا نصيف 2.0
 * Export & CRM Integration API
 * 
 * نظام متقدم لتصدير المحادثات والتكامل مع أنظمة CRM المختلفة
 * مع دعم تنسيقات متعددة وتحليل ذكي للبيانات
 * 
 * @package    LamiaNassif
 * @subpackage API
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

// تحميل الأنظمة القديمة للتكامل
$personalityPath = dirname(__DIR__).'/personality';
if (file_exists($personalityPath.'/LamaiaAdvancedSystem.php')) {
    require_once $personalityPath.'/LamaiaAdvancedSystem.php';
}
if (file_exists($personalityPath.'/ProfessionalTranslator.php')) {
    require_once $personalityPath.'/ProfessionalTranslator.php';
}

// تحميل ConversationExporter إذا كان موجوداً
$exporterPath = dirname(__DIR__).'/admin/ConversationExporter.php';
if (file_exists($exporterPath)) {
    require_once $exporterPath;
}

Security::startSessionJSON();
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// التحقق من مفتاح API
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
if (empty($apiKey) || $apiKey !== (API_KEY ?? 'default-key-change-me')) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid API key'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = DB::pdo();
$action = $_POST['action'] ?? $_GET['action'] ?? 'help';

/**
 * دالة إرسال استجابة JSON
 */
function sendResponse(bool $success, $data = null, string $error = ''): void {
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'error' => $error,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * دالة تسجيل عمليات التصدير
 */
function logExport(PDO $pdo, array $data): int {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO export_logs 
            (export_type, format, conversation_ids, user_id, file_path, file_size, status, metadata, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $data['export_type'] ?? 'conversation',
            $data['format'] ?? 'json',
            $data['conversation_ids'] ?? null,
            $data['user_id'] ?? null,
            $data['file_path'] ?? null,
            $data['file_size'] ?? 0,
            $data['status'] ?? 'completed',
            json_encode($data['metadata'] ?? [], JSON_UNESCAPED_UNICODE)
        ]);
        
        return (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        error_log("Export log error: " . $e->getMessage());
        return 0;
    }
}

/**
 * دالة الحصول على بيانات المحادثة الكاملة
 */
function getConversationData(PDO $pdo, int $conversationId): ?array {
    try {
        // جلب بيانات المحادثة الأساسية
        $stmt = $pdo->prepare("
            SELECT 
                c.*,
                u.username as user_name,
                u.email as user_email,
                COUNT(m.id) as message_count,
                MIN(m.created_at) as first_message_time,
                MAX(m.created_at) as last_message_time
            FROM chatbot_conversations c
            LEFT JOIN users u ON c.user_id = u.id
            LEFT JOIN chatbot_messages m ON c.id = m.conversation_id
            WHERE c.id = ?
            GROUP BY c.id
        ");
        $stmt->execute([$conversationId]);
        $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$conversation) return null;
        
        // جلب جميع الرسائل
        $stmt = $pdo->prepare("
            SELECT 
                id, sender_type, message, metadata,
                created_at, read_at
            FROM chatbot_messages
            WHERE conversation_id = ?
            ORDER BY created_at ASC
        ");
        $stmt->execute([$conversationId]);
        $conversation['messages'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // جلب تحليل التفاعل إن وجد
        $stmt = $pdo->prepare("
            SELECT * FROM lamaia_interaction_analysis
            WHERE conversation_id = ?
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt->execute([$conversationId]);
        $conversation['analysis'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        
        return $conversation;
    } catch (Exception $e) {
        error_log("Get conversation data error: " . $e->getMessage());
        return null;
    }
}

/**
 * دالة تصدير إلى JSON
 */
function exportToJSON(array $conversations): string {
    return json_encode([
        'export_info' => [
            'system' => 'Lamia Nassif Real Estate Chatbot',
            'version' => '2.0',
            'export_date' => date('Y-m-d H:i:s'),
            'total_conversations' => count($conversations)
        ],
        'conversations' => $conversations
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

/**
 * دالة تصدير إلى CSV
 */
function exportToCSV(array $conversations): string {
    $csv = "ID,Platform,User ID,Status,Messages Count,Start Time,End Time,Duration (min),Satisfaction,Converted\n";
    
    foreach ($conversations as $conv) {
        $duration = 0;
        if (!empty($conv['first_message_time']) && !empty($conv['last_message_time'])) {
            $start = strtotime($conv['first_message_time']);
            $end = strtotime($conv['last_message_time']);
            $duration = round(($end - $start) / 60, 2);
        }
        
        $csv .= sprintf(
            "%d,\"%s\",%d,\"%s\",%d,\"%s\",\"%s\",%s,%s,%s\n",
            $conv['id'],
            $conv['platform'] ?? 'web',
            $conv['user_id'] ?? 0,
            $conv['status'] ?? 'active',
            $conv['message_count'] ?? 0,
            $conv['first_message_time'] ?? '',
            $conv['last_message_time'] ?? '',
            $duration,
            $conv['satisfaction_rating'] ?? 'N/A',
            $conv['converted'] ?? 0
        );
    }
    
    return $csv;
}

/**
 * دالة تصدير إلى XML
 */
function exportToXML(array $conversations): string {
    $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><export></export>');
    
    $info = $xml->addChild('export_info');
    $info->addChild('system', 'Lamia Nassif Real Estate Chatbot');
    $info->addChild('version', '2.0');
    $info->addChild('export_date', date('Y-m-d H:i:s'));
    $info->addChild('total_conversations', (string)count($conversations));
    
    $conversationsNode = $xml->addChild('conversations');
    
    foreach ($conversations as $conv) {
        $convNode = $conversationsNode->addChild('conversation');
        foreach ($conv as $key => $value) {
            if (is_array($value)) {
                $arrayNode = $convNode->addChild($key);
                foreach ($value as $item) {
                    $itemNode = $arrayNode->addChild('item');
                    if (is_array($item)) {
                        foreach ($item as $k => $v) {
                            $itemNode->addChild($k, htmlspecialchars((string)$v));
                        }
                    } else {
                        $itemNode[0] = htmlspecialchars((string)$item);
                    }
                }
            } else {
                $convNode->addChild($key, htmlspecialchars((string)$value));
            }
        }
    }
    
    return $xml->asXML();
}

/**
 * دالة تحويل البيانات لتنسيق CRM محدد
 */
function formatForCRM(array $conversation, string $crmType): array {
    $baseData = [
        'external_id' => 'LAMIA_' . $conversation['id'],
        'source' => 'Lamia Nassif Chatbot',
        'platform' => $conversation['platform'] ?? 'web',
        'created_date' => $conversation['created_at'] ?? date('Y-m-d H:i:s'),
        'status' => $conversation['status'] ?? 'active',
    ];
    
    // تنسيقات خاصة لكل CRM
    switch ($crmType) {
        case 'salesforce':
            return array_merge($baseData, [
                'Lead__c' => [
                    'LastName' => $conversation['user_name'] ?? 'Unknown',
                    'Email' => $conversation['user_email'] ?? '',
                    'Company' => 'Real Estate Inquiry',
                    'Status' => $conversation['converted'] ? 'Qualified' : 'Open',
                    'LeadSource' => 'Chatbot - ' . ($conversation['platform'] ?? 'Web'),
                    'Description' => 'Conversation ID: ' . $conversation['id'],
                    'Rating' => $conversation['satisfaction_rating'] ?? 'Warm'
                ]
            ]);
            
        case 'hubspot':
            return array_merge($baseData, [
                'properties' => [
                    'email' => $conversation['user_email'] ?? '',
                    'firstname' => explode(' ', $conversation['user_name'] ?? 'Unknown')[0],
                    'lastname' => explode(' ', $conversation['user_name'] ?? 'Unknown')[1] ?? '',
                    'lifecyclestage' => $conversation['converted'] ? 'customer' : 'lead',
                    'hs_lead_status' => $conversation['status'] ?? 'NEW',
                    'chatbot_conversation_id' => $conversation['id']
                ]
            ]);
            
        case 'zoho':
            return array_merge($baseData, [
                'data' => [
                    'Last_Name' => $conversation['user_name'] ?? 'Unknown',
                    'Email' => $conversation['user_email'] ?? '',
                    'Lead_Source' => 'Chatbot',
                    'Lead_Status' => $conversation['converted'] ? 'Qualified' : 'Not Contacted',
                    'Description' => json_encode($conversation['messages'] ?? [], JSON_UNESCAPED_UNICODE),
                    'Rating' => $conversation['satisfaction_rating'] ?? 'Warm'
                ]
            ]);
            
        case 'pipedrive':
            return array_merge($baseData, [
                'person' => [
                    'name' => $conversation['user_name'] ?? 'Unknown',
                    'email' => $conversation['user_email'] ?? ''
                ],
                'deal' => [
                    'title' => 'Real Estate Inquiry - Conv #' . $conversation['id'],
                    'status' => $conversation['converted'] ? 'won' : 'open',
                    'value' => 0,
                    'currency' => 'USD'
                ]
            ]);
            
        case 'monday':
            return array_merge($baseData, [
                'item_name' => 'Conversation #' . $conversation['id'],
                'column_values' => json_encode([
                    'status' => $conversation['status'] ?? 'Active',
                    'person' => $conversation['user_name'] ?? 'Unknown',
                    'email' => $conversation['user_email'] ?? '',
                    'rating' => $conversation['satisfaction_rating'] ?? 3,
                    'converted' => $conversation['converted'] ? 'Yes' : 'No'
                ])
            ]);
            
        case 'freshsales':
            return array_merge($baseData, [
                'lead' => [
                    'last_name' => $conversation['user_name'] ?? 'Unknown',
                    'email' => $conversation['user_email'] ?? '',
                    'lead_source_id' => 'Chatbot',
                    'lead_stage_id' => $conversation['converted'] ? 3 : 1,
                    'custom_field' => [
                        'conversation_id' => $conversation['id'],
                        'platform' => $conversation['platform'] ?? 'web'
                    ]
                ]
            ]);
            
        case 'odoo':
            return array_merge($baseData, [
                'name' => $conversation['user_name'] ?? 'Unknown',
                'email_from' => $conversation['user_email'] ?? '',
                'type' => 'lead',
                'source_id' => 'Chatbot',
                'stage_id' => $conversation['converted'] ? 4 : 1,
                'description' => 'Conversation #' . $conversation['id']
            ]);
            
        case 'suitecrm':
            return array_merge($baseData, [
                'module' => 'Leads',
                'attributes' => [
                    'last_name' => $conversation['user_name'] ?? 'Unknown',
                    'email1' => $conversation['user_email'] ?? '',
                    'lead_source' => 'Chatbot',
                    'status' => $conversation['converted'] ? 'Converted' : 'New',
                    'description' => 'Chatbot Conversation ID: ' . $conversation['id']
                ]
            ]);
            
        default:
            return $baseData;
    }
}

// ==========================================
// معالجة الإجراءات
// ==========================================

try {
    switch ($action) {
        
        // ==========================================
        // 1. تصدير محادثة واحدة
        // ==========================================
        case 'export_conversation':
            $conversationId = (int)($_POST['conversation_id'] ?? $_GET['conversation_id'] ?? 0);
            $format = $_POST['format'] ?? $_GET['format'] ?? 'json';
            
            if ($conversationId <= 0) {
                sendResponse(false, null, 'Invalid conversation ID');
            }
            
            $conversation = getConversationData($pdo, $conversationId);
            if (!$conversation) {
                sendResponse(false, null, 'Conversation not found');
            }
            
            $exportData = null;
            $filename = "conversation_{$conversationId}_" . date('Ymd_His');
            
            switch ($format) {
                case 'json':
                    $exportData = exportToJSON([$conversation]);
                    $filename .= '.json';
                    break;
                    
                case 'csv':
                    $exportData = exportToCSV([$conversation]);
                    $filename .= '.csv';
                    break;
                    
                case 'xml':
                    $exportData = exportToXML([$conversation]);
                    $filename .= '.xml';
                    break;
                    
                default:
                    sendResponse(false, null, 'Unsupported format');
            }
            
            // حفظ الملف
            $exportDir = dirname(__DIR__).'/storage/exports/';
            if (!is_dir($exportDir)) mkdir($exportDir, 0755, true);
            $filePath = $exportDir . $filename;
            file_put_contents($filePath, $exportData);
            
            // تسجيل العملية
            logExport($pdo, [
                'export_type' => 'single_conversation',
                'format' => $format,
                'conversation_ids' => (string)$conversationId,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'status' => 'completed'
            ]);
            
            sendResponse(true, [
                'filename' => $filename,
                'file_size' => filesize($filePath),
                'download_url' => '/storage/exports/' . $filename,
                'conversation_id' => $conversationId
            ]);
            break;
            
        // ==========================================
        // 2. تصدير محادثات متعددة
        // ==========================================
        case 'export_multiple':
            $conversationIds = $_POST['conversation_ids'] ?? $_GET['conversation_ids'] ?? '';
            $format = $_POST['format'] ?? $_GET['format'] ?? 'json';
            
            if (empty($conversationIds)) {
                sendResponse(false, null, 'No conversation IDs provided');
            }
            
            $ids = array_map('intval', explode(',', $conversationIds));
            $conversations = [];
            
            foreach ($ids as $id) {
                if ($id > 0) {
                    $conv = getConversationData($pdo, $id);
                    if ($conv) $conversations[] = $conv;
                }
            }
            
            if (empty($conversations)) {
                sendResponse(false, null, 'No valid conversations found');
            }
            
            $exportData = null;
            $filename = "conversations_bulk_" . date('Ymd_His');
            
            switch ($format) {
                case 'json':
                    $exportData = exportToJSON($conversations);
                    $filename .= '.json';
                    break;
                    
                case 'csv':
                    $exportData = exportToCSV($conversations);
                    $filename .= '.csv';
                    break;
                    
                case 'xml':
                    $exportData = exportToXML($conversations);
                    $filename .= '.xml';
                    break;
                    
                default:
                    sendResponse(false, null, 'Unsupported format');
            }
            
            $exportDir = dirname(__DIR__).'/storage/exports/';
            if (!is_dir($exportDir)) mkdir($exportDir, 0755, true);
            $filePath = $exportDir . $filename;
            file_put_contents($filePath, $exportData);
            
            logExport($pdo, [
                'export_type' => 'multiple_conversations',
                'format' => $format,
                'conversation_ids' => $conversationIds,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'status' => 'completed',
                'metadata' => ['count' => count($conversations)]
            ]);
            
            sendResponse(true, [
                'filename' => $filename,
                'file_size' => filesize($filePath),
                'download_url' => '/storage/exports/' . $filename,
                'conversations_count' => count($conversations)
            ]);
            break;
            
        // ==========================================
        // 3. تصدير حسب فترة زمنية
        // ==========================================
        case 'export_by_date':
            $startDate = $_POST['start_date'] ?? $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
            $endDate = $_POST['end_date'] ?? $_GET['end_date'] ?? date('Y-m-d');
            $format = $_POST['format'] ?? $_GET['format'] ?? 'json';
            
            $stmt = $pdo->prepare("
                SELECT id FROM chatbot_conversations
                WHERE DATE(created_at) BETWEEN ? AND ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$startDate, $endDate]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($ids)) {
                sendResponse(false, null, 'No conversations found in this date range');
            }
            
            $conversations = [];
            foreach ($ids as $id) {
                $conv = getConversationData($pdo, (int)$id);
                if ($conv) $conversations[] = $conv;
            }
            
            $exportData = null;
            $filename = "conversations_{$startDate}_to_{$endDate}_" . date('Ymd_His');
            
            switch ($format) {
                case 'json':
                    $exportData = exportToJSON($conversations);
                    $filename .= '.json';
                    break;
                    
                case 'csv':
                    $exportData = exportToCSV($conversations);
                    $filename .= '.csv';
                    break;
                    
                case 'xml':
                    $exportData = exportToXML($conversations);
                    $filename .= '.xml';
                    break;
                    
                default:
                    sendResponse(false, null, 'Unsupported format');
            }
            
            $exportDir = dirname(__DIR__).'/storage/exports/';
            if (!is_dir($exportDir)) mkdir($exportDir, 0755, true);
            $filePath = $exportDir . $filename;
            file_put_contents($filePath, $exportData);
            
            logExport($pdo, [
                'export_type' => 'date_range',
                'format' => $format,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'status' => 'completed',
                'metadata' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'count' => count($conversations)
                ]
            ]);
            
            sendResponse(true, [
                'filename' => $filename,
                'file_size' => filesize($filePath),
                'download_url' => '/storage/exports/' . $filename,
                'conversations_count' => count($conversations),
                'date_range' => ['from' => $startDate, 'to' => $endDate]
            ]);
            break;
            
        // ==========================================
        // 4. تصدير لـ CRM محدد
        // ==========================================
        case 'export_to_crm':
            $conversationId = (int)($_POST['conversation_id'] ?? 0);
            $crmType = strtolower($_POST['crm_type'] ?? '');
            
            $supportedCRMs = ['salesforce', 'hubspot', 'zoho', 'pipedrive', 'monday', 'freshsales', 'odoo', 'suitecrm'];
            
            if (!in_array($crmType, $supportedCRMs)) {
                sendResponse(false, null, 'Unsupported CRM type. Supported: ' . implode(', ', $supportedCRMs));
            }
            
            if ($conversationId <= 0) {
                sendResponse(false, null, 'Invalid conversation ID');
            }
            
            $conversation = getConversationData($pdo, $conversationId);
            if (!$conversation) {
                sendResponse(false, null, 'Conversation not found');
            }
            
            $crmData = formatForCRM($conversation, $crmType);
            
            // حفظ في مجلد CRM
            $crmDir = dirname(__DIR__).'/storage/crm_exports/';
            if (!is_dir($crmDir)) mkdir($crmDir, 0755, true);
            
            $filename = "{$crmType}_conv_{$conversationId}_" . date('Ymd_His') . '.json';
            $filePath = $crmDir . $filename;
            file_put_contents($filePath, json_encode($crmData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            
            // حفظ في جدول التكامل
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO crm_integrations 
                    (crm_type, conversation_id, export_data, export_status, file_path, created_at)
                    VALUES (?, ?, ?, 'pending', ?, NOW())
                ");
                $stmt->execute([
                    $crmType,
                    $conversationId,
                    json_encode($crmData, JSON_UNESCAPED_UNICODE),
                    $filePath
                ]);
            } catch (Exception $e) {
                error_log("CRM integration save error: " . $e->getMessage());
            }
            
            logExport($pdo, [
                'export_type' => 'crm_export',
                'format' => 'json',
                'conversation_ids' => (string)$conversationId,
                'file_path' => $filePath,
                'file_size' => filesize($filePath),
                'status' => 'completed',
                'metadata' => ['crm_type' => $crmType]
            ]);
            
            sendResponse(true, [
                'crm_type' => $crmType,
                'filename' => $filename,
                'formatted_data' => $crmData,
                'conversation_id' => $conversationId,
                'note' => 'Data formatted and ready to be sent to ' . strtoupper($crmType)
            ]);
            break;
            
        // ==========================================
        // 5. الحصول على قائمة التصديرات السابقة
        // ==========================================
        case 'export_history':
            $limit = (int)($_GET['limit'] ?? 20);
            $offset = (int)($_GET['offset'] ?? 0);
            
            $stmt = $pdo->prepare("
                SELECT 
                    id, export_type, format, conversation_ids,
                    file_path, file_size, status, metadata,
                    created_at
                FROM export_logs
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->execute([$limit, $offset]);
            $exports = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // فك تشفير metadata
            foreach ($exports as &$export) {
                if (!empty($export['metadata'])) {
                    $export['metadata'] = json_decode($export['metadata'], true);
                }
                // جعل حجم الملف قابل للقراءة
                $export['file_size_readable'] = Helpers::formatFileSize((int)$export['file_size']);
            }
            
            sendResponse(true, [
                'exports' => $exports,
                'total' => count($exports),
                'limit' => $limit,
                'offset' => $offset
            ]);
            break;
            
        // ==========================================
        // 6. إحصائيات التصدير
        // ==========================================
        case 'export_stats':
            $stats = [];
            
            // إجمالي التصديرات
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM export_logs");
            $stats['total_exports'] = (int)$stmt->fetchColumn();
            
            // حسب التنسيق
            $stmt = $pdo->query("
                SELECT format, COUNT(*) as count 
                FROM export_logs 
                GROUP BY format
            ");
            $stats['by_format'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // حسب النوع
            $stmt = $pdo->query("
                SELECT export_type, COUNT(*) as count 
                FROM export_logs 
                GROUP BY export_type
            ");
            $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // آخر 7 أيام
            $stmt = $pdo->query("
                SELECT DATE(created_at) as date, COUNT(*) as count
                FROM export_logs
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
            ");
            $stats['last_7_days'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // إجمالي حجم الملفات
            $stmt = $pdo->query("SELECT SUM(file_size) as total_size FROM export_logs");
            $totalSize = (int)$stmt->fetchColumn();
            $stats['total_file_size'] = Helpers::formatFileSize($totalSize);
            
            sendResponse(true, $stats);
            break;
            
        // ==========================================
        // 7. حذف تصدير قديم
        // ==========================================
        case 'delete_export':
            $exportId = (int)($_POST['export_id'] ?? 0);
            
            if ($exportId <= 0) {
                sendResponse(false, null, 'Invalid export ID');
            }
            
            $stmt = $pdo->prepare("SELECT file_path FROM export_logs WHERE id = ?");
            $stmt->execute([$exportId]);
            $filePath = $stmt->fetchColumn();
            
            if ($filePath && file_exists($filePath)) {
                unlink($filePath);
            }
            
            $stmt = $pdo->prepare("DELETE FROM export_logs WHERE id = ?");
            $stmt->execute([$exportId]);
            
            sendResponse(true, ['message' => 'Export deleted successfully', 'export_id' => $exportId]);
            break;
            
        // ==========================================
        // 8. تنظيف التصديرات القديمة
        // ==========================================
        case 'cleanup_old_exports':
            $days = (int)($_POST['days'] ?? 30);
            
            $stmt = $pdo->prepare("
                SELECT file_path FROM export_logs
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$days]);
            $oldFiles = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $deletedCount = 0;
            foreach ($oldFiles as $filePath) {
                if (file_exists($filePath)) {
                    unlink($filePath);
                    $deletedCount++;
                }
            }
            
            $stmt = $pdo->prepare("
                DELETE FROM export_logs
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$days]);
            
            sendResponse(true, [
                'message' => 'Old exports cleaned',
                'files_deleted' => $deletedCount,
                'records_deleted' => $stmt->rowCount(),
                'older_than_days' => $days
            ]);
            break;
            
        // ==========================================
        // 9. الحصول على أنظمة CRM المدعومة
        // ==========================================
        case 'supported_crms':
            $crms = [
                [
                    'id' => 'salesforce',
                    'name' => 'Salesforce',
                    'description' => 'World\'s #1 CRM platform',
                    'features' => ['Leads', 'Contacts', 'Opportunities', 'Reports']
                ],
                [
                    'id' => 'hubspot',
                    'name' => 'HubSpot',
                    'description' => 'Inbound marketing and sales platform',
                    'features' => ['Contacts', 'Deals', 'Tickets', 'Marketing automation']
                ],
                [
                    'id' => 'zoho',
                    'name' => 'Zoho CRM',
                    'description' => 'Cloud-based CRM for businesses',
                    'features' => ['Leads', 'Deals', 'Contacts', 'Analytics']
                ],
                [
                    'id' => 'pipedrive',
                    'name' => 'Pipedrive',
                    'description' => 'Sales-focused CRM tool',
                    'features' => ['Deals', 'Activities', 'Contacts', 'Pipeline management']
                ],
                [
                    'id' => 'monday',
                    'name' => 'Monday.com',
                    'description' => 'Work OS platform',
                    'features' => ['Projects', 'CRM', 'Workflows', 'Automation']
                ],
                [
                    'id' => 'freshsales',
                    'name' => 'Freshsales',
                    'description' => 'Sales CRM by Freshworks',
                    'features' => ['Leads', 'Contacts', 'Deals', 'Email tracking']
                ],
                [
                    'id' => 'odoo',
                    'name' => 'Odoo',
                    'description' => 'Open-source ERP and CRM',
                    'features' => ['CRM', 'Sales', 'Invoicing', 'Inventory']
                ],
                [
                    'id' => 'suitecrm',
                    'name' => 'SuiteCRM',
                    'description' => 'Open-source CRM alternative',
                    'features' => ['Leads', 'Opportunities', 'Contacts', 'Campaigns']
                ]
            ];
            
            sendResponse(true, ['crms' => $crms, 'total' => count($crms)]);
            break;
            
        // ==========================================
        // 10. الحصول على تنسيقات التصدير المدعومة
        // ==========================================
        case 'supported_formats':
            $formats = [
                ['id' => 'json', 'name' => 'JSON', 'extension' => '.json', 'mime' => 'application/json'],
                ['id' => 'csv', 'name' => 'CSV', 'extension' => '.csv', 'mime' => 'text/csv'],
                ['id' => 'xml', 'name' => 'XML', 'extension' => '.xml', 'mime' => 'application/xml'],
                ['id' => 'excel', 'name' => 'Excel', 'extension' => '.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'note' => 'Coming soon'],
                ['id' => 'pdf', 'name' => 'PDF', 'extension' => '.pdf', 'mime' => 'application/pdf', 'note' => 'Coming soon']
            ];
            
            sendResponse(true, ['formats' => $formats, 'total' => count($formats)]);
            break;
            
        // ==========================================
        // Help - عرض الإجراءات المتاحة
        // ==========================================
        case 'help':
        default:
            sendResponse(true, [
                'message' => 'Lamia Nassif Export & CRM Integration API v2.0',
                'endpoints' => [
                    'export_conversation' => 'تصدير محادثة واحدة (conversation_id, format)',
                    'export_multiple' => 'تصدير محادثات متعددة (conversation_ids, format)',
                    'export_by_date' => 'تصدير حسب الفترة الزمنية (start_date, end_date, format)',
                    'export_to_crm' => 'تصدير لنظام CRM (conversation_id, crm_type)',
                    'export_history' => 'سجل التصديرات السابقة (limit, offset)',
                    'export_stats' => 'إحصائيات التصدير',
                    'delete_export' => 'حذف تصدير (export_id)',
                    'cleanup_old_exports' => 'تنظيف التصديرات القديمة (days)',
                    'supported_crms' => 'أنظمة CRM المدعومة',
                    'supported_formats' => 'تنسيقات التصدير المدعومة'
                ],
                'supported_formats' => ['json', 'csv', 'xml', 'excel (soon)', 'pdf (soon)'],
                'supported_crms' => ['salesforce', 'hubspot', 'zoho', 'pipedrive', 'monday', 'freshsales', 'odoo', 'suitecrm'],
                'authentication' => 'X-API-Key header required'
            ]);
            break;
    }
    
} catch (Exception $e) {
    error_log("Export API Error: " . $e->getMessage());
    sendResponse(false, null, 'Internal server error: ' . $e->getMessage());
}