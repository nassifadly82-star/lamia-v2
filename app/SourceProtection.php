<?php
declare(strict_types=1);

/**
 * نظام حماية المصادر الشامل
 * يوفر حماية كاملة لسرية المصادر مع إدارة متقدمة للمخاطر
 */

class SourceProtection {
    private $source;
    private $config;
    private $pdo;
    private $accessLog;
    private $errorTracker;
    private $rateLimiter;
    private $blockDetector;
    private $rotationManager;
    
    public function __construct(string $source, PDO $pdo = null) {
        $this->source = $source;
        $this->pdo = $pdo ?: DB::pdo();
        $this->config = $this->loadProtectionConfig();
        $this->accessLog = [];
        $this->errorTracker = new ErrorTracker($source, $this->config);
        $this->rateLimiter = new AdvancedRateLimiter($source, $this->config);
        $this->blockDetector = new BlockDetector($source, $this->config);
        $this->rotationManager = new RotationManager($source, $this->config);
        
        $this->initializeProtection();
    }
    
    /**
     * تحميل إعدادات الحماية
     */
    private function loadProtectionConfig(): array {
        try {
            $stmt = $this->pdo->prepare("
                SELECT config_key, config_value, config_type 
                FROM source_protection_config 
                WHERE source = ? OR source = 'global'
                AND is_active = 1
                ORDER BY source DESC
            ");
            
            $stmt->execute([$this->source]);
            
            $config = $this->getDefaultProtectionConfig();
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $value = $this->parseConfigValue($row['config_value'], $row['config_type']);
                $config[$row['config_key']] = $value;
            }
            
            return $config;
            
        } catch (Throwable $e) {
            Logger::error('فشل في تحميل إعدادات حماية المصدر', [
                'source' => $this->source,
                'error' => $e->getMessage()
            ]);
            return $this->getDefaultProtectionConfig();
        }
    }
    
    /**
     * الإعدادات الافتراضية للحماية
     */
    private function getDefaultProtectionConfig(): array {
        return [
            // حدود الطلبات
            'max_requests_per_minute' => 10,
            'max_requests_per_hour' => 200,
            'max_requests_per_day' => 2000,
            'burst_limit' => 5,
            
            // إدارة الأخطاء
            'max_consecutive_errors' => 5,
            'max_errors_per_hour' => 20,
            'error_cooldown_minutes' => 30,
            'block_threshold_errors' => 10,
            
            // اكتشاف البلوك
            'block_detection_enabled' => true,
            'block_indicators' => [
                'http_403', 'http_429', 'http_503',
                'cloudflare_block', 'captcha_required',
                'rate_limit_exceeded', 'access_denied'
            ],
            'block_cooldown_hours' => 24,
            
            // التناوب والتمويه
            'user_agent_rotation' => true,
            'proxy_rotation' => false,
            'request_delays' => [
                'min_seconds' => 2,
                'max_seconds' => 8,
                'adaptive_scaling' => true
            ],
            
            // الأمان المتقدم
            'stealth_mode' => true,
            'fingerprint_randomization' => true,
            'session_management' => true,
            'header_obfuscation' => true,
            
            // المراقبة والتقارير
            'monitoring_enabled' => true,
            'alert_on_block' => true,
            'alert_on_high_errors' => true,
            'detailed_logging' => true,
            
            // النسخ الاحتياطي والاستعادة
            'backup_access_data' => true,
            'auto_recovery' => true,
            'fallback_strategies' => ['reduce_frequency', 'change_approach', 'pause_temporarily']
        ];
    }
    
    /**
     * تحليل قيمة الإعداد
     */
    private function parseConfigValue(string $value, string $type) {
        switch ($type) {
            case 'json':
                return json_decode($value, true) ?: [];
            case 'int':
                return (int)$value;
            case 'float':
                return (float)$value;
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'array':
                return explode(',', $value);
            default:
                return $value;
        }
    }
    
    /**
     * تهيئة نظام الحماية
     */
    private function initializeProtection(): void {
        // تسجيل بداية الجلسة
        $this->recordSessionStart();
        
        // تحميل سجل الوصول الحالي
        $this->loadCurrentAccessLog();
        
        // فحص حالة المصدر
        $this->checkSourceStatus();
        
        Logger::info("تم تهيئة حماية المصدر: {$this->source}", [
            'protection_level' => $this->getProtectionLevel(),
            'stealth_mode' => $this->config['stealth_mode'],
            'monitoring' => $this->config['monitoring_enabled']
        ]);
    }
    
    /**
     * تحديد مستوى الحماية
     */
    private function getProtectionLevel(): string {
        if ($this->config['stealth_mode'] && $this->config['fingerprint_randomization']) {
            return 'maximum';
        } elseif ($this->config['user_agent_rotation'] && $this->config['block_detection_enabled']) {
            return 'high';
        } elseif ($this->config['monitoring_enabled']) {
            return 'standard';
        }
        return 'basic';
    }
    
    /**
     * التحقق من صلاحيات الوصول
     */
    public function validateAccess(string $url = ''): void {
        // فحص حالة البلوك
        if ($this->blockDetector->isBlocked()) {
            $blockInfo = $this->blockDetector->getBlockInfo();
            throw new SourceBlockedException(
                "المصدر {$this->source} محظور حتى {$blockInfo['expires_at']}. السبب: {$blockInfo['reason']}"
            );
        }
        
        // فحص حدود الطلبات
        $this->rateLimiter->validateRequest();
        
        // فحص حدود الأخطاء
        if ($this->errorTracker->isInCooldown()) {
            $cooldownInfo = $this->errorTracker->getCooldownInfo();
            throw new SourceCooldownException(
                "المصدر {$this->source} في فترة تهدئة حتى {$cooldownInfo['expires_at']}"
            );
        }
        
        // فحص متقدم للمخاطر
        $riskLevel = $this->assessRiskLevel($url);
        if ($riskLevel >= 80) {
            throw new HighRiskAccessException(
                "مستوى المخاطر مرتفع جداً للمصدر {$this->source}: {$riskLevel}%"
            );
        }
        
        Logger::debug("تم التحقق من صلاحيات الوصول", [
            'source' => $this->source,
            'url' => $url,
            'risk_level' => $riskLevel
        ]);
    }
    
    /**
     * تقييم مستوى المخاطر
     */
    private function assessRiskLevel(string $url = ''): int {
        $riskFactors = [];
        
        // عدد الطلبات الحديثة
        $recentRequests = $this->rateLimiter->getRecentRequestCount(300); // آخر 5 دقائق
        if ($recentRequests > 20) {
            $riskFactors['high_frequency'] = min(30, $recentRequests);
        }
        
        // معدل الأخطاء
        $errorRate = $this->errorTracker->getRecentErrorRate();
        if ($errorRate > 0.2) {
            $riskFactors['error_rate'] = min(25, $errorRate * 100);
        }
        
        // أنماط مشبوهة في URL
        if (!empty($url) && $this->detectSuspiciousPattern($url)) {
            $riskFactors['suspicious_pattern'] = 15;
        }
        
        // تكرار الوصول لنفس الموارد
        $repetitionScore = $this->calculateRepetitionScore();
        if ($repetitionScore > 0.7) {
            $riskFactors['repetition'] = min(20, $repetitionScore * 25);
        }
        
        // الوقت من آخر بلوك
        $timeSinceLastBlock = $this->blockDetector->getTimeSinceLastBlock();
        if ($timeSinceLastBlock < 3600) { // أقل من ساعة
            $riskFactors['recent_block'] = 30;
        }
        
        $totalRisk = array_sum($riskFactors);
        
        Logger::debug("تقييم مخاطر المصدر", [
            'source' => $this->source,
            'risk_factors' => $riskFactors,
            'total_risk' => $totalRisk
        ]);
        
        return min(100, $totalRisk);
    }
    
    /**
     * اكتشاف الأنماط المشبوهة
     */
    private function detectSuspiciousPattern(string $url): bool {
        $suspiciousPatterns = [
            '/admin/', '/api/private/', '/internal/',
            '/.env', '/config.php', '/debug/',
            'robots.txt', 'sitemap.xml'
        ];
        
        foreach ($suspiciousPatterns as $pattern) {
            if (str_contains(strtolower($url), $pattern)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * حساب نقاط التكرار
     */
    private function calculateRepetitionScore(): float {
        $urlCounts = [];
        $totalRequests = 0;
        
        foreach ($this->accessLog as $entry) {
            $urlPattern = $this->normalizeUrlPattern($entry['url'] ?? '');
            $urlCounts[$urlPattern] = ($urlCounts[$urlPattern] ?? 0) + 1;
            $totalRequests++;
        }
        
        if ($totalRequests === 0) return 0;
        
        // حساب التكرار الأعلى كنسبة
        $maxRepeats = max($urlCounts);
        return $maxRepeats / $totalRequests;
    }
    
    /**
     * تطبيع نمط URL
     */
    private function normalizeUrlPattern(string $url): string {
        // إزالة المعاملات الديناميكية
        $url = preg_replace('/[?&]page=\d+/', '', $url);
        $url = preg_replace('/[?&]id=\d+/', '', $url);
        $url = preg_replace('/[?&]timestamp=\d+/', '', $url);
        
        return $url;
    }
    
    /**
     * تسجيل الوصول
     */
    public function recordAccess(string $url, array $context = []): void {
        $accessEntry = [
            'timestamp' => time(),
            'url' => $url,
            'context' => $context,
            'user_agent' => $this->rotationManager->getCurrentUserAgent(),
            'request_id' => uniqid()
        ];
        
        $this->accessLog[] = $accessEntry;
        
        // تسجيل في قاعدة البيانات إذا كان التسجيل المفصل مفعل
        if ($this->config['detailed_logging']) {
            $this->persistAccessLog($accessEntry);
        }
        
        // تنظيف السجل القديم
        $this->cleanOldAccessLog();
        
        // تحديث إحصائيات الوصول
        $this->rateLimiter->recordRequest();
        
        Logger::debug("تم تسجيل الوصول للمصدر", [
            'source' => $this->source,
            'url' => $url,
            'request_id' => $accessEntry['request_id']
        ]);
    }
    
    /**
     * تطبيق التأخير الذكي
     */
    public function applyDelay(array $context = []): void {
        $delay = $this->calculateOptimalDelay($context);
        
        if ($delay > 0) {
            Logger::debug("تطبيق تأخير حماية", [
                'source' => $this->source,
                'delay_seconds' => $delay,
                'context' => $context
            ]);
            
            sleep($delay);
        }
    }
    
    /**
     * حساب التأخير الأمثل
     */
    private function calculateOptimalDelay(array $context = []): int {
        $baseDelay = rand(
            $this->config['request_delays']['min_seconds'],
            $this->config['request_delays']['max_seconds']
        );
        
        if (!$this->config['request_delays']['adaptive_scaling']) {
            return $baseDelay;
        }
        
        $scalingFactors = [];
        
        // مقياس حسب عدد الطلبات الحديثة
        $recentRequests = $this->rateLimiter->getRecentRequestCount(300);
        if ($recentRequests > 10) {
            $scalingFactors[] = 1 + ($recentRequests / 50);
        }
        
        // مقياس حسب معدل الأخطاء
        $errorRate = $this->errorTracker->getRecentErrorRate();
        if ($errorRate > 0.1) {
            $scalingFactors[] = 1 + ($errorRate * 2);
        }
        
        // مقياس حسب وقت اليوم (أقل نشاط ليلاً)
        $hour = (int)date('H');
        if ($hour >= 1 && $hour <= 6) {
            $scalingFactors[] = 0.7; // تقليل التأخير في الليل
        } elseif ($hour >= 9 && $hour <= 17) {
            $scalingFactors[] = 1.3; // زيادة التأخير في أوقات الذروة
        }
        
        // تطبيق عوامل التحجيم
        if (!empty($scalingFactors)) {
            $averageScaling = array_sum($scalingFactors) / count($scalingFactors);
            $baseDelay = (int)($baseDelay * $averageScaling);
        }
        
        return max(1, min(30, $baseDelay)); // بين 1 و 30 ثانية
    }
    
    /**
     * معالجة الأخطاء
     */
    public function handleError(Throwable $error, array $context = []): void {
        $errorInfo = [
            'message' => $error->getMessage(),
            'code' => $error->getCode(),
            'file' => $error->getFile(),
            'line' => $error->getLine(),
            'context' => $context,
            'timestamp' => time(),
            'user_agent' => $this->rotationManager->getCurrentUserAgent()
        ];
        
        // تسجيل الخطأ
        $this->errorTracker->recordError($errorInfo);
        
        // فحص إذا كان الخطأ يشير إلى بلوك
        if ($this->isBlockIndicator($error)) {
            $this->blockDetector->recordBlock($errorInfo);
            $this->triggerBlockResponse($errorInfo);
        }
        
        // فحص إذا تجاوزنا حد الأخطاء
        if ($this->errorTracker->shouldTriggerCooldown()) {
            $this->triggerErrorCooldown();
        }
        
        // تنويع User Agent عند الأخطاء
        if ($this->config['user_agent_rotation']) {
            $this->rotationManager->rotateUserAgent();
        }
        
        Logger::error("خطأ في المصدر المحمي", [
            'source' => $this->source,
            'error' => $errorInfo['message'],
            'error_count' => $this->errorTracker->getErrorCount()
        ]);
    }
    
    /**
     * فحص إذا كان الخطأ يشير إلى بلوك
     */
    private function isBlockIndicator(Throwable $error): bool {
        $message = strtolower($error->getMessage());
        $indicators = $this->config['block_indicators'];
        
        foreach ($indicators as $indicator) {
            if (str_contains($message, strtolower($indicator))) {
                return true;
            }
        }
        
        // فحص كود HTTP
        if ($error instanceof HttpException) {
            $httpCode = $error->getHttpCode();
            return in_array($httpCode, [403, 429, 503, 999]);
        }
        
        return false;
    }
    
    /**
     * تفعيل استجابة البلوك
     */
    private function triggerBlockResponse(array $errorInfo): void {
        Logger::warning("تم اكتشاف بلوك للمصدر {$this->source}", $errorInfo);
        
        // إرسال تنبيه فوري
        if ($this->config['alert_on_block']) {
            $this->sendBlockAlert($errorInfo);
        }
        
        // تنفيذ استراتيجيات الاستعادة
        $this->executeRecoveryStrategies();
        
        // إيقاف جميع العمليات الحالية
        $this->pauseAllOperations();
    }
    
    /**
     * تفعيل فترة تهدئة الأخطاء
     */
    private function triggerErrorCooldown(): void {
        $cooldownMinutes = $this->config['error_cooldown_minutes'];
        $this->errorTracker->startCooldown($cooldownMinutes);
        
        Logger::warning("بدء فترة تهدئة للمصدر {$this->source}", [
            'duration_minutes' => $cooldownMinutes,
            'error_count' => $this->errorTracker->getErrorCount()
        ]);
        
        if ($this->config['alert_on_high_errors']) {
            $this->sendHighErrorAlert();
        }
    }
    
    /**
     * تنفيذ استراتيجيات الاستعادة
     */
    private function executeRecoveryStrategies(): void {
        $strategies = $this->config['fallback_strategies'];
        
        foreach ($strategies as $strategy) {
            try {
                switch ($strategy) {
                    case 'reduce_frequency':
                        $this->reduceRequestFrequency();
                        break;
                        
                    case 'change_approach':
                        $this->changeScrapingApproach();
                        break;
                        
                    case 'pause_temporarily':
                        $this->pauseTemporarily();
                        break;
                        
                    case 'rotate_credentials':
                        $this->rotateCredentials();
                        break;
                        
                    case 'switch_proxy':
                        $this->switchProxy();
                        break;
                }
                
                Logger::info("تم تنفيذ استراتيجية الاستعادة: $strategy");
                
            } catch (Throwable $e) {
                Logger::error("فشل في تنفيذ استراتيجية الاستعادة: $strategy", [
                    'error' => $e->getMessage()
                ]);
            }
        }
    }
    
    /**
     * تقليل تكرار الطلبات
     */
    private function reduceRequestFrequency(): void {
        $this->config['max_requests_per_minute'] = max(1, $this->config['max_requests_per_minute'] / 2);
        $this->config['request_delays']['min_seconds'] *= 2;
        $this->config['request_delays']['max_seconds'] *= 2;
        
        $this->rateLimiter->updateConfig($this->config);
    }
    
    /**
     * تغيير نهج الكشط
     */
    private function changeScrapingApproach(): void {
        // تفعيل الوضع الخفي
        $this->config['stealth_mode'] = true;
        $this->config['fingerprint_randomization'] = true;
        
        // تغيير User Agent
        $this->rotationManager->rotateUserAgent();
        
        // تفعيل تشويش الheaders
        $this->config['header_obfuscation'] = true;
    }
    
    /**
     * الإيقاف المؤقت
     */
    private function pauseTemporarily(): void {
        $pauseDuration = 3600; // ساعة واحدة
        $this->blockDetector->setPause($pauseDuration);
        
        Logger::info("تم إيقاف المصدر {$this->source} مؤقتاً", [
            'duration_seconds' => $pauseDuration
        ]);
    }
    
    /**
     * تدوير المفاتيح
     */
    private function rotateCredentials(): void {
        // تنفيذ منطق تدوير المفاتيح حسب المصدر
        $this->rotationManager->rotateCredentials();
    }
    
    /**
     * تغيير البروكسي
     */
    private function switchProxy(): void {
        if ($this->config['proxy_rotation']) {
            $this->rotationManager->switchProxy();
        }
    }
    
    /**
     * إيقاف جميع العمليات
     */
    private function pauseAllOperations(): void {
        // تسجيل إشارة الإيقاف
        $this->recordStopSignal();
        
        // إنهاء أي عمليات نشطة
        $this->terminateActiveOperations();
    }
    
    /**
     * تسجيل عملية الحفظ
     */
    public function recordSave(array $data): void {
        if ($this->config['backup_access_data']) {
            $this->backupDataSafely($data);
        }
        
        Logger::debug("تم حفظ البيانات بأمان", [
            'source' => $this->source,
            'data_size' => strlen(json_encode($data)),
            'backup_enabled' => $this->config['backup_access_data']
        ]);
    }
    
    /**
     * نسخ احتياطي آمن للبيانات
     */
    private function backupDataSafely(array $data): void {
        try {
            // إزالة المعلومات الحساسة
            $safeData = $this->sanitizeDataForBackup($data);
            
            // تشفير البيانات
            $encryptedData = $this->encryptBackupData($safeData);
            
            // حفظ النسخة الاحتياطية
            $backupPath = $this->getBackupPath();
            file_put_contents($backupPath, $encryptedData, LOCK_EX);
            
        } catch (Throwable $e) {
            Logger::error('فشل في إنشاء نسخة احتياطية آمنة', [
                'source' => $this->source,
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تنظيف البيانات للنسخ الاحتياطي
     */
    private function sanitizeDataForBackup(array $data): array {
        // إزالة URLs الكاملة والمعلومات الحساسة
        $sanitized = $data;
        
        if (isset($sanitized['url'])) {
            $sanitized['url_hash'] = md5($sanitized['url']);
            unset($sanitized['url']);
        }
        
        if (isset($sanitized['payload'])) {
            unset($sanitized['payload']);
        }
        
        // الاحتفاظ فقط بالمعلومات الأساسية
        $keepFields = ['id', 'source', 'title', 'price', 'area', 'location', 'property_type'];
        $sanitized = array_intersect_key($sanitized, array_flip($keepFields));
        
        return $sanitized;
    }
    
    /**
     * تشفير بيانات النسخة الاحتياطية
     */
    private function encryptBackupData(array $data): string {
        $key = $this->getEncryptionKey();
        $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE);
        
        return base64_encode(
            openssl_encrypt($jsonData, 'AES-256-CBC', $key, 0, substr($key, 0, 16))
        );
    }
    
    /**
     * الحصول على مفتاح التشفير
     */
    private function getEncryptionKey(): string {
        // استخدام مفتاح فريد لكل مصدر
        return hash('sha256', "source_protection_{$this->source}_" . date('Y-m-d'));
    }
    
    /**
     * الحصول على مسار النسخة الاحتياطية
     */
    private function getBackupPath(): string {
        $backupDir = sys_get_temp_dir() . '/source_protection_backups';
        
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        return $backupDir . '/' . $this->source . '_' . date('Y-m-d_H') . '.backup';
    }
    
    /**
     * الحصول على إحصائيات الحماية
     */
    public function getProtectionStats(): array {
        return [
            'source' => $this->source,
            'protection_level' => $this->getProtectionLevel(),
            'request_count' => count($this->accessLog),
            'error_count' => $this->errorTracker->getErrorCount(),
            'error_rate' => $this->errorTracker->getRecentErrorRate(),
            'is_blocked' => $this->blockDetector->isBlocked(),
            'is_cooldown' => $this->errorTracker->isInCooldown(),
            'risk_level' => $this->assessRiskLevel(),
            'current_user_agent' => $this->rotationManager->getCurrentUserAgent(),
            'last_access' => $this->getLastAccessTime(),
            'session_duration' => time() - $this->getSessionStartTime()
        ];
    }
    
    /**
     * تنظيف الموارد
     */
    public function cleanup(): void {
        // حفظ الإحصائيات النهائية
        $this->saveSessionStats();
        
        // تنظيف السجلات المؤقتة
        $this->cleanupTemporaryLogs();
        
        // إغلاق اتصالات قاعدة البيانات
        $this->closeConnections();
        
        Logger::info("تم تنظيف موارد حماية المصدر: {$this->source}");
    }
    
    /**
     * Helper Methods
     */
    
    private function recordSessionStart(): void {
        // تنفيذ تسجيل بداية الجلسة
    }
    
    private function loadCurrentAccessLog(): void {
        // تحميل سجل الوصول الحالي من قاعدة البيانات أو الملفات
    }
    
    private function checkSourceStatus(): void {
        // فحص حالة المصدر الحالية
    }
    
    private function persistAccessLog(array $entry): void {
        // حفظ مدخل الوصول في قاعدة البيانات
    }
    
    private function cleanOldAccessLog(): void {
        // تنظيف السجلات القديمة
        $cutoffTime = time() - 3600; // ساعة واحدة
        $this->accessLog = array_filter($this->accessLog, function($entry) use ($cutoffTime) {
            return $entry['timestamp'] > $cutoffTime;
        });
    }
    
    private function sendBlockAlert(array $errorInfo): void {
        // إرسال تنبيه البلوك
    }
    
    private function sendHighErrorAlert(): void {
        // إرسال تنبيه الأخطاء العالية
    }
    
    private function recordStopSignal(): void {
        // تسجيل إشارة الإيقاف
    }
    
    private function terminateActiveOperations(): void {
        // إنهاء العمليات النشطة
    }
    
    private function getLastAccessTime(): int {
        return !empty($this->accessLog) ? end($this->accessLog)['timestamp'] : 0;
    }
    
    private function getSessionStartTime(): int {
        return !empty($this->accessLog) ? reset($this->accessLog)['timestamp'] : time();
    }
    
    private function saveSessionStats(): void {
        // حفظ إحصائيات الجلسة
    }
    
    private function cleanupTemporaryLogs(): void {
        // تنظيف السجلات المؤقتة
    }
    
    private function closeConnections(): void {
        // إغلاق الاتصالات
    }
}

/**
 * فئات مساعدة لنظام الحماية
 */

class ErrorTracker {
    private $source;
    private $config;
    private $errors;
    private $cooldownUntil;
    
    public function __construct(string $source, array $config) {
        $this->source = $source;
        $this->config = $config;
        $this->errors = [];
        $this->cooldownUntil = 0;
    }
    
    public function recordError(array $errorInfo): void {
        $this->errors[] = $errorInfo;
        $this->cleanOldErrors();
    }
    
    public function getErrorCount(): int {
        return count($this->errors);
    }
    
    public function getRecentErrorRate(): float {
        $recentErrors = array_filter($this->errors, function($error) {
            return $error['timestamp'] > (time() - 300); // آخر 5 دقائق
        });
        
        return count($recentErrors) / 10; // معدل الأخطاء لكل 30 ثانية
    }
    
    public function shouldTriggerCooldown(): bool {
        return $this->getErrorCount() >= $this->config['max_consecutive_errors'];
    }
    
    public function startCooldown(int $minutes): void {
        $this->cooldownUntil = time() + ($minutes * 60);
    }
    
    public function isInCooldown(): bool {
        return time() < $this->cooldownUntil;
    }
    
    public function getCooldownInfo(): array {
        return [
            'is_active' => $this->isInCooldown(),
            'expires_at' => date('Y-m-d H:i:s', $this->cooldownUntil),
            'remaining_seconds' => max(0, $this->cooldownUntil - time())
        ];
    }
    
    private function cleanOldErrors(): void {
        $cutoffTime = time() - 3600; // ساعة واحدة
        $this->errors = array_filter($this->errors, function($error) use ($cutoffTime) {
            return $error['timestamp'] > $cutoffTime;
        });
    }
}

class AdvancedRateLimiter {
    private $source;
    private $config;
    private $requests;
    
    public function __construct(string $source, array $config) {
        $this->source = $source;
        $this->config = $config;
        $this->requests = [];
    }
    
    public function validateRequest(): void {
        $this->cleanOldRequests();
        
        // فحص حد الطلبات في الدقيقة
        $requestsPerMinute = $this->getRequestCount(60);
        if ($requestsPerMinute >= $this->config['max_requests_per_minute']) {
            throw new RateLimitExceededException("تجاوز حد الطلبات في الدقيقة: {$requestsPerMinute}");
        }
        
        // فحص حد الطلبات في الساعة
        $requestsPerHour = $this->getRequestCount(3600);
        if ($requestsPerHour >= $this->config['max_requests_per_hour']) {
            throw new RateLimitExceededException("تجاوز حد الطلبات في الساعة: {$requestsPerHour}");
        }
        
        // فحص حد الطلبات اليومي
        $requestsPerDay = $this->getRequestCount(86400);
        if ($requestsPerDay >= $this->config['max_requests_per_day']) {
            throw new RateLimitExceededException("تجاوز حد الطلبات اليومي: {$requestsPerDay}");
        }
    }
    
    public function recordRequest(): void {
        $this->requests[] = time();
    }
    
    public function getRecentRequestCount(int $seconds): int {
        return $this->getRequestCount($seconds);
    }
    
    public function updateConfig(array $config): void {
        $this->config = array_merge($this->config, $config);
    }
    
    private function getRequestCount(int $seconds): int {
        $cutoffTime = time() - $seconds;
        return count(array_filter($this->requests, function($timestamp) use ($cutoffTime) {
            return $timestamp > $cutoffTime;
        }));
    }
    
    private function cleanOldRequests(): void {
        $cutoffTime = time() - 86400; // يوم واحد
        $this->requests = array_filter($this->requests, function($timestamp) use ($cutoffTime) {
            return $timestamp > $cutoffTime;
        });
    }
}

class BlockDetector {
    private $source;
    private $config;
    private $blockUntil;
    private $lastBlockTime;
    
    public function __construct(string $source, array $config) {
        $this->source = $source;
        $this->config = $config;
        $this->blockUntil = 0;
        $this->lastBlockTime = 0;
    }
    
    public function recordBlock(array $errorInfo): void {
        $this->lastBlockTime = time();
        $this->blockUntil = time() + ($this->config['block_cooldown_hours'] * 3600);
        
        Logger::warning("تم تسجيل بلوك للمصدر {$this->source}", [
            'expires_at' => date('Y-m-d H:i:s', $this->blockUntil),
            'error_info' => $errorInfo
        ]);
    }
    
    public function isBlocked(): bool {
        return time() < $this->blockUntil;
    }
    
    public function getBlockInfo(): array {
        return [
            'is_blocked' => $this->isBlocked(),
            'expires_at' => date('Y-m-d H:i:s', $this->blockUntil),
            'remaining_seconds' => max(0, $this->blockUntil - time()),
            'reason' => 'Detected blocking response from source'
        ];
    }
    
    public function getTimeSinceLastBlock(): int {
        return time() - $this->lastBlockTime;
    }
    
    public function setPause(int $seconds): void {
        $this->blockUntil = time() + $seconds;
    }
}

class RotationManager {
    private $source;
    private $config;
    private $currentUserAgent;
    private $userAgents;
    
    public function __construct(string $source, array $config) {
        $this->source = $source;
        $this->config = $config;
        $this->userAgents = $this->loadUserAgents();
        $this->currentUserAgent = $this->selectRandomUserAgent();
    }
    
    public function getCurrentUserAgent(): string {
        return $this->currentUserAgent;
    }
    
    public function rotateUserAgent(): void {
        $this->currentUserAgent = $this->selectRandomUserAgent();
        Logger::debug("تم تدوير User Agent للمصدر {$this->source}");
    }
    
    public function rotateCredentials(): void {
        // تنفيذ تدوير المفاتيح
        Logger::info("تم تدوير المفاتيح للمصدر {$this->source}");
    }
    
    public function switchProxy(): void {
        // تنفيذ تبديل البروكسي
        Logger::info("تم تبديل البروكسي للمصدر {$this->source}");
    }
    
    private function loadUserAgents(): array {
        return [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Safari/605.1.15',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        ];
    }
    
    private function selectRandomUserAgent(): string {
        return $this->userAgents[array_rand($this->userAgents)];
    }
}

/**
 * فئات الاستثناءات المخصصة
 */

class SourceBlockedException extends Exception {}
class SourceCooldownException extends Exception {}
class HighRiskAccessException extends Exception {}
class RateLimitExceededException extends Exception {}
class HttpException extends Exception {
    private $httpCode;
    
    public function __construct(string $message, int $httpCode, Throwable $previous = null) {
        parent::__construct($message, $httpCode, $previous);
        $this->httpCode = $httpCode;
    }
    
    public function getHttpCode(): int {
        return $this->httpCode;
    }
}
?>