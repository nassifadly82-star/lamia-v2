<?php
declare(strict_types=1);

/**
 * نظام لامايا المتطور - واجهة إدارة CRM
 * ملف: admin/crm_integration.php
 * الوصف: إعداد وإدارة تكامل أنظمة CRM المختلفة مع معالجة شاملة للأخطاء
 * الإصدار: 2.1 - Fixed
 * التاريخ: 2025-10-01
 * المطور: 21ST Systems
 */

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';
require_once $APP.'/Logger.php';

Security::startSession();
Logger::init();

/* تبديل اللغة من الرابط */
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/crm_integration.php');
}
$lang = I18n::lang();

$user = $_SESSION['user'] ?? null;
if (!$user) { 
    Logger::security('Unauthorized CRM access attempt');
    Helpers::redirect('/admin/login.php'); 
}

if (!in_array($user['role'] ?? 'user', ['admin','super'], true)) {
    Logger::security('Forbidden CRM access', ['user_id' => $user['id']]);
    http_response_code(403); 
    exit('Forbidden');
}

$PAGE_TITLE = ($lang==='ar'?'تكامل CRM':'CRM Integration');
$pdo = DB::pdo();
$msg = $err = '';

// ==================================================
// أنظمة CRM المدعومة - تعريف كامل ومحدث
// ==================================================
$supportedSystems = [
    'salesforce' => [
        'name' => 'Salesforce',
        'type' => 'cloud_crm',
        'auth_method' => 'oauth2',
        'required_fields' => ['client_id', 'client_secret', 'instance_url', 'username', 'password', 'security_token'],
        'api_version' => 'v58.0',
        'test_endpoint' => '/services/data/v58.0/sobjects',
        'leads_endpoint' => '/services/data/v58.0/sobjects/Lead',
        'data_format' => 'json',
        'rate_limit' => 15000,
        'timeout' => 30,
        'retry_count' => 3,
        'help_text' => 'للحصول على بيانات Salesforce، قم بإنشاء Connected App في إعدادات Salesforce'
    ],
    'hubspot' => [
        'name' => 'HubSpot',
        'type' => 'cloud_crm',
        'auth_method' => 'api_key',
        'required_fields' => ['api_key'],
        'api_version' => 'v3',
        'test_endpoint' => '/crm/v3/objects/contacts',
        'leads_endpoint' => '/crm/v3/objects/contacts',
        'data_format' => 'json',
        'rate_limit' => 10000,
        'timeout' => 20,
        'retry_count' => 3,
        'help_text' => 'يمكن الحصول على API Key من Account Settings > Integrations > API Key'
    ],
    'pipedrive' => [
        'name' => 'Pipedrive',
        'type' => 'cloud_crm',
        'auth_method' => 'api_token',
        'required_fields' => ['api_token', 'company_domain'],
        'api_version' => 'v1',
        'test_endpoint' => '/api/v1/users/me',
        'leads_endpoint' => '/api/v1/leads',
        'data_format' => 'json',
        'rate_limit' => 3000,
        'timeout' => 20,
        'retry_count' => 3,
        'help_text' => 'API Token متاح في Settings > Personal > API'
    ],
    'zoho' => [
        'name' => 'Zoho CRM',
        'type' => 'cloud_crm',
        'auth_method' => 'oauth2',
        'required_fields' => ['client_id', 'client_secret', 'refresh_token', 'domain'],
        'api_version' => 'v2',
        'test_endpoint' => '/crm/v2/settings/modules',
        'leads_endpoint' => '/crm/v2/Leads',
        'data_format' => 'json',
        'rate_limit' => 5000,
        'timeout' => 25,
        'retry_count' => 3,
        'help_text' => 'قم بإنشاء Self Client في Zoho API Console'
    ],
    'microsoft_dynamics' => [
        'name' => 'Microsoft Dynamics 365',
        'type' => 'cloud_crm',
        'auth_method' => 'oauth2',
        'required_fields' => ['client_id', 'client_secret', 'resource_url', 'tenant_id'],
        'api_version' => 'v9.1',
        'test_endpoint' => '/api/data/v9.1/WhoAmI',
        'leads_endpoint' => '/api/data/v9.1/leads',
        'data_format' => 'json',
        'rate_limit' => 6000,
        'timeout' => 30,
        'retry_count' => 3,
        'help_text' => 'قم بتسجيل تطبيق في Azure AD'
    ],
    'custom_webhook' => [
        'name' => 'Custom Webhook',
        'type' => 'webhook',
        'auth_method' => 'custom',
        'required_fields' => ['webhook_url'],
        'optional_fields' => ['auth_header', 'auth_value', 'custom_headers'],
        'api_version' => 'custom',
        'test_endpoint' => '',
        'leads_endpoint' => '',
        'data_format' => 'json',
        'rate_limit' => 1000,
        'timeout' => 15,
        'retry_count' => 2,
        'help_text' => 'أدخل عنوان URL الخاص بالـ Webhook'
    ],
    'csv_export' => [
        'name' => 'CSV Export',
        'type' => 'file',
        'auth_method' => 'none',
        'required_fields' => ['export_path'],
        'optional_fields' => ['delimiter', 'encoding'],
        'data_format' => 'csv',
        'help_text' => 'أدخل المسار الكامل لمجلد التصدير'
    ],
    'excel_export' => [
        'name' => 'Excel Export',
        'type' => 'file',
        'auth_method' => 'none',
        'required_fields' => ['export_path'],
        'optional_fields' => ['sheet_name'],
        'data_format' => 'xlsx',
        'help_text' => 'أدخل المسار الكامل لمجلد التصدير'
    ]
];

// ==================================================
// فئة معالجة استجابات API مع فحوصات شاملة
// ==================================================
class CRMApiHandler {
    private array $config;
    private int $retryCount = 0;
    private array $lastError = [];
    
    public function __construct(array $config) {
        $this->config = $config;
    }
    
    /**
     * إرسال طلب API مع معالجة شاملة للأخطاء
     */
    public function sendRequest(string $url, string $method = 'GET', array $data = [], array $headers = []): array {
        $maxRetries = $this->config['retry_count'] ?? 3;
        $timeout = $this->config['timeout'] ?? 30;
        
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $response = $this->executeRequest($url, $method, $data, $headers, $timeout);
                
                // التحقق من نجاح الطلب
                if ($response['success']) {
                    Logger::info('CRM API request successful', [
                        'url' => $url,
                        'method' => $method,
                        'attempt' => $attempt
                    ]);
                    return $response;
                }
                
                // إذا فشل الطلب، سجل الخطأ وحاول مرة أخرى
                Logger::warning('CRM API request failed', [
                    'url' => $url,
                    'attempt' => $attempt,
                    'error' => $response['error'] ?? 'Unknown error'
                ]);
                
                if ($attempt < $maxRetries) {
                    // انتظار قبل إعادة المحاولة (exponential backoff)
                    sleep(pow(2, $attempt - 1));
                }
                
            } catch (\Exception $e) {
                Logger::error('CRM API request exception', [
                    'url' => $url,
                    'attempt' => $attempt,
                    'exception' => $e->getMessage()
                ]);
                
                if ($attempt >= $maxRetries) {
                    return [
                        'success' => false,
                        'error' => $e->getMessage(),
                        'error_code' => 'EXCEPTION',
                        'attempts' => $attempt
                    ];
                }
                
                sleep(pow(2, $attempt - 1));
            }
        }
        
        return [
            'success' => false,
            'error' => 'Max retry attempts reached',
            'error_code' => 'MAX_RETRIES',
            'attempts' => $maxRetries
        ];
    }
    
    /**
     * تنفيذ الطلب الفعلي
     */
    private function executeRequest(string $url, string $method, array $data, array $headers, int $timeout): array {
        $ch = curl_init();
        
        // إعداد الخيارات الأساسية
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        
        // إعداد الطريقة والبيانات
        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                $headers[] = 'Content-Type: application/json';
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                $headers[] = 'Content-Type: application/json';
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }
        
        // إضافة الهيدرز
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        
        // تنفيذ الطلب
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        
        curl_close($ch);
        
        // التحقق من أخطاء CURL
        if ($curlErrno !== 0) {
            return [
                'success' => false,
                'error' => $curlError,
                'error_code' => 'CURL_ERROR',
                'curl_errno' => $curlErrno
            ];
        }
        
        // التحقق من رمز الحالة HTTP
        if ($httpCode < 200 || $httpCode >= 300) {
            return [
                'success' => false,
                'error' => "HTTP Error: $httpCode",
                'error_code' => 'HTTP_ERROR',
                'http_code' => $httpCode,
                'response_body' => $response
            ];
        }
        
        // محاولة فك تشفير JSON
        $decodedResponse = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            // إذا لم يكن JSON صالحاً
            return [
                'success' => false,
                'error' => 'Invalid JSON response: ' . json_last_error_msg(),
                'error_code' => 'JSON_ERROR',
                'response_body' => $response
            ];
        }
        
        // التحقق من وجود أخطاء في الاستجابة
        if (isset($decodedResponse['error']) || isset($decodedResponse['errors'])) {
            return [
                'success' => false,
                'error' => $decodedResponse['error'] ?? $decodedResponse['errors'] ?? 'API returned error',
                'error_code' => 'API_ERROR',
                'response' => $decodedResponse
            ];
        }
        
        // النجاح!
        return [
            'success' => true,
            'data' => $decodedResponse,
            'http_code' => $httpCode
        ];
    }
    
    /**
     * اختبار الاتصال بنظام CRM
     */
    public function testConnection(array $systemConfig, array $credentials): array {
        try {
            $testUrl = $this->buildTestUrl($systemConfig, $credentials);
            $headers = $this->buildAuthHeaders($systemConfig, $credentials);
            
            $response = $this->sendRequest($testUrl, 'GET', [], $headers);
            
            if ($response['success']) {
                return [
                    'success' => true,
                    'message' => 'Connection successful',
                    'system' => $systemConfig['name']
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown error'),
                'details' => $response
            ];
            
        } catch (\Exception $e) {
            Logger::error('CRM test connection failed', [
                'system' => $systemConfig['name'],
                'exception' => $e->getMessage()
            ]);
            
            return [
                'success' => false,
                'message' => 'Test failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * بناء URL الاختبار
     */
    private function buildTestUrl(array $systemConfig, array $credentials): string {
        $baseUrl = '';
        
        switch ($systemConfig['name']) {
            case 'Salesforce':
                $baseUrl = rtrim($credentials['instance_url'], '/');
                break;
            case 'HubSpot':
                $baseUrl = 'https://api.hubapi.com';
                break;
            case 'Pipedrive':
                $baseUrl = 'https://' . trim($credentials['company_domain'], '/') . '.pipedrive.com';
                break;
            case 'Zoho CRM':
                $baseUrl = 'https://www.zohoapis.' . ($credentials['domain'] ?? 'com');
                break;
            case 'Microsoft Dynamics 365':
                $baseUrl = rtrim($credentials['resource_url'], '/');
                break;
            default:
                throw new \Exception('Unsupported CRM system');
        }
        
        return $baseUrl . $systemConfig['test_endpoint'];
    }
    
    /**
     * بناء هيدرز المصادقة
     */
    private function buildAuthHeaders(array $systemConfig, array $credentials): array {
        $headers = ['Accept: application/json'];
        
        switch ($systemConfig['auth_method']) {
            case 'api_key':
                if (isset($credentials['api_key'])) {
                    $headers[] = 'Authorization: Bearer ' . $credentials['api_key'];
                }
                break;
                
            case 'api_token':
                if (isset($credentials['api_token'])) {
                    $headers[] = 'Authorization: Bearer ' . $credentials['api_token'];
                }
                break;
                
            case 'oauth2':
                if (isset($credentials['access_token'])) {
                    $headers[] = 'Authorization: Bearer ' . $credentials['access_token'];
                }
                break;
                
            case 'custom':
                if (isset($credentials['auth_header']) && isset($credentials['auth_value'])) {
                    $headers[] = $credentials['auth_header'] . ': ' . $credentials['auth_value'];
                }
                break;
        }
        
        return $headers;
    }
}

// ==================================================
// معالجة الطلبات
// ==================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // التحقق من CSRF
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
            throw new \Exception($lang === 'ar' ? 'خطأ في التحقق من الأمان' : 'CSRF validation failed');
        }
        
        $action = $_POST['action'] ?? '';
        
        if ($action === 'save_config') {
            // حفظ تكوين CRM جديد
            $systemType = $_POST['system_type'] ?? '';
            $connectorName = trim($_POST['connector_name'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $isDefault = isset($_POST['is_default']) ? 1 : 0;
            
            if (empty($systemType) || empty($connectorName)) {
                throw new \Exception($lang === 'ar' ? 'يجب ملء جميع الحقول المطلوبة' : 'All required fields must be filled');
            }
            
            if (!isset($supportedSystems[$systemType])) {
                throw new \Exception($lang === 'ar' ? 'نظام CRM غير مدعوم' : 'Unsupported CRM system');
            }
            
            // جمع البيانات
            $config = [
                'system_type' => $systemType,
                'system_name' => $supportedSystems[$systemType]['name'],
                'auth_method' => $supportedSystems[$systemType]['auth_method'],
                'credentials' => []
            ];
            
            // جمع بيانات الاعتماد
            foreach ($supportedSystems[$systemType]['required_fields'] as $field) {
                if (empty($_POST[$field])) {
                    throw new \Exception($lang === 'ar' ? "الحقل $field مطلوب" : "Field $field is required");
                }
                $config['credentials'][$field] = $_POST[$field];
            }
            
            // اختبار الاتصال قبل الحفظ
            $apiHandler = new CRMApiHandler($supportedSystems[$systemType]);
            $testResult = $apiHandler->testConnection($supportedSystems[$systemType], $config['credentials']);
            
            if (!$testResult['success']) {
                throw new \Exception($lang === 'ar' ? 'فشل اختبار الاتصال: ' . $testResult['message'] : 'Connection test failed: ' . $testResult['message']);
            }
            
            // حفظ في قاعدة البيانات
            $stmt = $pdo->prepare("
                INSERT INTO crm_connectors 
                (user_id, name, system_type, config_json, is_active, is_default, last_test_at, test_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), 'success', NOW())
            ");
            
            $stmt->execute([
                $user['id'],
                $connectorName,
                $systemType,
                json_encode($config),
                $isActive,
                $isDefault
            ]);
            
            Logger::info('CRM connector created', [
                'user_id' => $user['id'],
                'connector_name' => $connectorName,
                'system_type' => $systemType
            ]);
            
            $msg = $lang === 'ar' ? 'تم حفظ التكوين بنجاح' : 'Configuration saved successfully';
            
        } elseif ($action === 'test_connection') {
            // اختبار الاتصال فقط
            $connectorId = (int)($_POST['connector_id'] ?? 0);
            
            if ($connectorId === 0) {
                throw new \Exception($lang === 'ar' ? 'معرف الموصل مطلوب' : 'Connector ID required');
            }
            
            $stmt = $pdo->prepare("SELECT * FROM crm_connectors WHERE id = ? AND user_id = ?");
            $stmt->execute([$connectorId, $user['id']]);
            $connector = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$connector) {
                throw new \Exception($lang === 'ar' ? 'الموصل غير موجود' : 'Connector not found');
            }
            
            $config = json_decode($connector['config_json'], true);
            $systemConfig = $supportedSystems[$connector['system_type']] ?? null;
            
            if (!$systemConfig) {
                throw new \Exception($lang === 'ar' ? 'نظام غير مدعوم' : 'Unsupported system');
            }
            
            $apiHandler = new CRMApiHandler($systemConfig);
            $testResult = $apiHandler->testConnection($systemConfig, $config['credentials']);
            
            // تحديث حالة الاختبار
            $stmt = $pdo->prepare("
                UPDATE crm_connectors 
                SET last_test_at = NOW(), test_status = ? 
                WHERE id = ?
            ");
            $stmt->execute([
                $testResult['success'] ? 'success' : 'failed',
                $connectorId
            ]);
            
            if ($testResult['success']) {
                $msg = $lang === 'ar' ? 'اختبار الاتصال نجح' : 'Connection test successful';
            } else {
                throw new \Exception($testResult['message']);
            }
        }
        
    } catch (\Exception $e) {
        $err = $e->getMessage();
        Logger::error('CRM integration error', [
            'error' => $err,
            'user_id' => $user['id']
        ]);
    }
}

// جلب الموصلات الموجودة
$stmt = $pdo->prepare("SELECT * FROM crm_connectors WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
$stmt->execute([$user['id']]);
$connectors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// توليد CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require __DIR__.'/_layout.php';
?>

<style>
.crm-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin: 20px 0; }
.crm-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; }
.crm-card h3 { margin: 0 0 10px 0; color: #1f2937; }
.field-group { margin-bottom: 16px; }
.field-group label { display: block; margin-bottom: 6px; font-weight: 500; color: #374151; }
.field-group input, .field-group select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 8px; }
.system-fields { display: none; }
.system-help { background: #eff6ff; padding: 12px; border-radius: 8px; margin-top: 12px; font-size: 14px; color: #1e40af; }
.connector-item { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; margin-bottom: 12px; }
.connector-status { display: inline-block; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; }
.status-active { background: #d1fae5; color: #065f46; }
.status-inactive { background: #fee2e2; color: #991b1b; }
</style>

<?php if ($msg): ?>
<div class="alert alert-ok"><?= Helpers::e($msg) ?></div>
<?php endif; ?>

<?php if ($err): ?>
<div class="alert alert-error"><?= Helpers::e($err) ?></div>
<?php endif; ?>

<div class="card">
    <h2><?= $lang === 'ar' ? 'إضافة موصل CRM جديد' : 'Add New CRM Connector' ?></h2>
    
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save_config">
        
        <div class="field-group">
            <label><?= $lang === 'ar' ? 'نظام CRM' : 'CRM System' ?> *</label>
            <select name="system_type" id="system_type" required>
                <option value=""><?= $lang === 'ar' ? 'اختر النظام' : 'Select System' ?></option>
                <?php foreach ($supportedSystems as $key => $system): ?>
                <option value="<?= Helpers::e($key) ?>"><?= Helpers::e($system['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="field-group">
            <label><?= $lang === 'ar' ? 'اسم الموصل' : 'Connector Name' ?> *</label>
            <input type="text" name="connector_name" required placeholder="<?= $lang === 'ar' ? 'مثال: Salesforce الرئيسي' : 'Example: Main Salesforce' ?>">
        </div>
        
        <div style="display: flex; gap: 20px; margin: 16px 0;">
            <div class="checkbox-group">
                <input type="checkbox" id="is_active" name="is_active" checked>
                <label for="is_active"><?= $lang === 'ar' ? 'مفعل' : 'Active' ?></label>
            </div>
            <div class="checkbox-group">
                <input type="checkbox" id="is_default" name="is_default">
                <label for="is_default"><?= $lang === 'ar' ? 'افتراضي' : 'Default' ?></label>
            </div>
        </div>
        
        <?php foreach ($supportedSystems as $key => $system): ?>
        <div id="fields_<?= Helpers::e($key) ?>" class="system-fields">
            <h3><?= Helpers::e($system['name']) ?> <?= $lang === 'ar' ? 'إعدادات' : 'Settings' ?></h3>
            
            <?php foreach ($system['required_fields'] as $field): ?>
            <div class="field-group">
                <label><?= Helpers::e(ucfirst(str_replace('_', ' ', $field))) ?> *</label>
                <?php if (strpos($field, 'password') !== false || strpos($field, 'secret') !== false || strpos($field, 'token') !== false): ?>
                <input type="password" name="<?= Helpers::e($field) ?>" placeholder="<?= Helpers::e($field) ?>">
                <?php else: ?>
                <input type="text" name="<?= Helpers::e($field) ?>" placeholder="<?= Helpers::e($field) ?>">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            
            <?php if (isset($system['help_text'])): ?>
            <div class="system-help"><?= Helpers::e($system['help_text']) ?></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        
        <button type="submit" class="btn btn-primary" style="margin-top: 20px;">
            <?= $lang === 'ar' ? 'حفظ التكوين' : 'Save Configuration' ?>
        </button>
    </form>
</div>

<div class="card">
    <h2><?= $lang === 'ar' ? 'الموصلات الحالية' : 'Current Connectors' ?></h2>
    
    <?php if (empty($connectors)): ?>
    <p class="muted"><?= $lang === 'ar' ? 'لا توجد موصلات محفوظة' : 'No saved connectors' ?></p>
    <?php else: ?>
        <?php foreach ($connectors as $connector): ?>
        <div class="connector-item">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <h3 style="margin: 0;"><?= Helpers::e($connector['name']) ?></h3>
                    <p class="muted" style="margin: 4px 0;"><?= Helpers::e($supportedSystems[$connector['system_type']]['name'] ?? $connector['system_type']) ?></p>
                </div>
                <div>
                    <span class="connector-status <?= $connector['is_active'] ? 'status-active' : 'status-inactive' ?>">
                        <?= $connector['is_active'] ? ($lang === 'ar' ? 'نشط' : 'Active') : ($lang === 'ar' ? 'غير نشط' : 'Inactive') ?>
                    </span>
                    <?php if ($connector['is_default']): ?>
                    <span class="connector-status" style="background: #dbeafe; color: #1e40af; margin-<?= $lang === 'ar' ? 'right' : 'left' ?>: 8px;">
                        <?= $lang === 'ar' ? 'افتراضي' : 'Default' ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="margin-top: 12px;">
                <form method="post" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= Helpers::e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="test_connection">
                    <input type="hidden" name="connector_id" value="<?= $connector['id'] ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                        <?= $lang === 'ar' ? 'اختبار الاتصال' : 'Test Connection' ?>
                    </button>
                </form>
            </div>
            
            <?php if ($connector['last_test_at']): ?>
            <p class="muted" style="margin-top: 8px; font-size: 12px;">
                <?= $lang === 'ar' ? 'آخر اختبار:' : 'Last test:' ?> <?= date('Y-m-d H:i', strtotime($connector['last_test_at'])) ?>
                <span style="color: <?= $connector['test_status'] === 'success' ? '#059669' : '#dc2626' ?>">
                    (<?= $connector['test_status'] === 'success' ? ($lang === 'ar' ? 'نجح' : 'Success') : ($lang === 'ar' ? 'فشل' : 'Failed') ?>)
                </span>
            </p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
document.getElementById('system_type').addEventListener('change', function() {
    // إخفاء جميع الحقول
    document.querySelectorAll('.system-fields').forEach(el => el.style.display = 'none');
    
    // إظهار الحقول المختارة
    const selected = this.value;
    if (selected) {
        const fieldsDiv = document.getElementById('fields_' + selected);
        if (fieldsDiv) {
            fieldsDiv.style.display = 'block';
        }
    }
});
</script>

<p class="muted" style="text-align:center; margin-top:20px">© <?= date('Y') ?> — <?= Helpers::e(SYSTEM_NAME) ?></p>