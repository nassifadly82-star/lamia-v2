<?php
declare(strict_types=1);

/**
 * مراقب الأداء الشامل - نسخة محسّنة
 * ملف: admin/performance_monitor.php
 * الإصدار: 3.1 - محسّن للأداء
 * التاريخ: 2025-10-01
 * المطور: 21ST Systems
 * 
 * @package ChatBot Real Estate System
 * @description لوحة تحكم شاملة لمراقبة أداء النظام مع cache محسّن
 */

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

Security::startSession();

// تبديل اللغة
if (isset($_GET['lang'])) {
    I18n::setLang($_GET['lang']);
    Helpers::redirect('/admin/performance_monitor.php');
}

$lang = I18n::lang();
$user = $_SESSION['user'] ?? null;

if (!$user || !in_array($user['role'] ?? 'user', ['admin','super'], true)) { 
    Helpers::redirect('/admin/login.php'); 
}

$PAGE_TITLE = ($lang === 'ar' ? 'مراقبة الأداء' : 'Performance Monitor');

// ==================================================
// فئة مراقب الأداء المحسّنة
// ==================================================

class PerformanceMonitor 
{
    private \PDO $pdo;
    private array $metrics = [];
    private array $alerts = [];
    private string $cacheFile;
    private int $cacheLifetime = 300; // 5 دقائق
    
    // عتبات التنبيه
    private const THRESHOLDS = [
        'memory_usage' => 80,
        'cpu_usage' => 70,
        'disk_usage' => 85,
        'database_connections' => 80,
        'error_rate' => 5,
        'response_time' => 3000,
        'failed_scrapes' => 10
    ];
    
    public function __construct()
    {
        $this->pdo = DB::pdo();
        $this->cacheFile = dirname(__DIR__) . '/storage/cache/performance_metrics.json';
        
        // تحميل المقاييس
        $this->loadMetrics();
        $this->checkAlerts();
    }
    
    /**
     * تحميل المقاييس مع cache
     */
    private function loadMetrics(): void
    {
        // محاولة تحميل من cache
        if ($this->isCacheValid()) {
            $cached = $this->loadFromCache();
            if ($cached !== null) {
                $this->metrics = $cached;
                return;
            }
        }
        
        // جمع المقاييس الجديدة
        $this->collectMetrics();
        $this->saveToCache();
    }
    
    /**
     * التحقق من صلاحية cache
     */
    private function isCacheValid(): bool
    {
        if (!file_exists($this->cacheFile)) {
            return false;
        }
        
        return (time() - filemtime($this->cacheFile)) < $this->cacheLifetime;
    }
    
    /**
     * تحميل من cache
     */
    private function loadFromCache(): ?array
    {
        try {
            $content = file_get_contents($this->cacheFile);
            if ($content === false) {
                return null;
            }
            
            $data = json_decode($content, true);
            return is_array($data) ? $data : null;
        } catch (\Exception $e) {
            error_log("Cache load error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * حفظ في cache
     */
    private function saveToCache(): void
    {
        try {
            $cacheDir = dirname($this->cacheFile);
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            
            file_put_contents(
                $this->cacheFile, 
                json_encode($this->metrics, JSON_UNESCAPED_UNICODE)
            );
        } catch (\Exception $e) {
            error_log("Cache save error: " . $e->getMessage());
        }
    }
    
    /**
     * جمع جميع مقاييس الأداء
     */
    private function collectMetrics(): void
    {
        try {
            // استخدام معاملة واحدة لجميع الاستعلامات
            $this->pdo->beginTransaction();
            
            $this->metrics = [
                'system' => $this->getSystemMetrics(),
                'database' => $this->getDatabaseMetrics(),
                'scraping' => $this->getScrapingMetrics(),
                'chatbot' => $this->getChatbotMetrics(),
                'sources' => $this->getSourcesMetrics(),
                'storage' => $this->getStorageMetrics(),
                'network' => $this->getNetworkMetrics(),
                'security' => $this->getSecurityMetrics(),
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            error_log("Performance metrics collection error: " . $e->getMessage());
            $this->metrics['error'] = $e->getMessage();
        }
    }
    
    /**
     * مقاييس النظام الأساسية
     */
    private function getSystemMetrics(): array
    {
        $memoryUsage = memory_get_usage(true);
        $memoryLimit = $this->parseBytes(ini_get('memory_limit'));
        
        return [
            'memory' => [
                'used' => $memoryUsage,
                'limit' => $memoryLimit,
                'percentage' => $memoryLimit > 0 ? round(($memoryUsage / $memoryLimit) * 100, 2) : 0,
                'formatted_used' => $this->formatBytes($memoryUsage),
                'formatted_limit' => $this->formatBytes($memoryLimit),
                'peak' => memory_get_peak_usage(true),
                'formatted_peak' => $this->formatBytes(memory_get_peak_usage(true))
            ],
            'php' => [
                'version' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'max_execution_time' => ini_get('max_execution_time'),
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size' => ini_get('post_max_size')
            ],
            'server' => [
                'os' => PHP_OS,
                'architecture' => php_uname('m'),
                'hostname' => php_uname('n'),
                'load_average' => $this->getLoadAverage(),
                'uptime' => $this->getSystemUptime()
            ],
            'cpu' => [
                'usage_estimate' => $this->estimateCpuUsage(),
                'cores' => $this->getCpuCores()
            ]
        ];
    }
    
    /**
     * مقاييس قاعدة البيانات - محسّنة
     */
    private function getDatabaseMetrics(): array
    {
        $metrics = [
            'connection' => [
                'status' => 'connected',
                'host' => DB_HOST,
                'database' => DB_NAME
            ],
            'tables' => [],
            'performance' => [],
            'connections' => []
        ];
        
        try {
            // استعلام واحد محسّن للجداول المهمة فقط
            $stmt = $this->pdo->query("
                SELECT 
                    table_name,
                    table_rows,
                    data_length,
                    index_length,
                    (data_length + index_length) as total_size
                FROM information_schema.tables 
                WHERE table_schema = DATABASE()
                AND table_name IN (
                    'properties', 'chatbot_conversations', 'chatbot_messages', 
                    'leads', 'users', 'raw_items', 'connectors'
                )
                ORDER BY total_size DESC
            ");
            
            $tables = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $totalSize = 0;
            $totalRows = 0;
            
            foreach ($tables as $table) {
                $size = (int)$table['total_size'];
                $rows = (int)$table['table_rows'];
                
                $metrics['tables'][$table['table_name']] = [
                    'rows' => $rows,
                    'size' => $size,
                    'formatted' => $this->formatBytes($size)
                ];
                
                $totalSize += $size;
                $totalRows += $rows;
            }
            
            $metrics['tables']['_summary'] = [
                'count' => count($tables),
                'total_rows' => $totalRows,
                'total_size' => $totalSize,
                'formatted_size' => $this->formatBytes($totalSize)
            ];
            
            // أداء الاستعلامات - محسّن
            $stmt = $this->pdo->query("
                SELECT 
                    (SELECT CAST(variable_value AS UNSIGNED) FROM information_schema.global_status WHERE variable_name='Slow_queries') as slow_queries,
                    (SELECT CAST(variable_value AS UNSIGNED) FROM information_schema.global_status WHERE variable_name='Questions') as total_queries
            ");
            $perf = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            $slowQueries = (int)($perf['slow_queries'] ?? 0);
            $totalQueries = (int)($perf['total_queries'] ?? 1);
            
            $metrics['performance'] = [
                'slow_queries' => $slowQueries,
                'total_queries' => $totalQueries,
                'slow_query_percentage' => round(($slowQueries / max($totalQueries, 1)) * 100, 2)
            ];
            
            // الاتصالات
            $stmt = $this->pdo->query("
                SELECT 
                    (SELECT CAST(variable_value AS UNSIGNED) FROM information_schema.global_status WHERE variable_name='Threads_connected') as active,
                    (SELECT CAST(variable_value AS UNSIGNED) FROM information_schema.global_variables WHERE variable_name='max_connections') as max_conn
            ");
            $conn = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            $active = (int)($conn['active'] ?? 0);
            $max = (int)($conn['max_conn'] ?? 100);
            
            $metrics['connections'] = [
                'active' => $active,
                'max' => $max,
                'percentage' => round(($active / max($max, 1)) * 100, 2)
            ];
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
            error_log("Database metrics error: " . $e->getMessage());
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس عمليات المسح - محسّنة
     */
    private function getScrapingMetrics(): array
    {
        $metrics = ['sources' => [], 'summary' => [], 'success_rate' => []];
        
        try {
            // استعلام واحد محسّن
            $stmt = $this->pdo->query("
                SELECT 
                    source,
                    COUNT(*) as total_items,
                    COUNT(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as new_today,
                    COUNT(CASE WHEN updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as updated_today,
                    MAX(created_at) as last_scan
                FROM raw_items 
                WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY source
                ORDER BY total_items DESC
                LIMIT 10
            ");
            
            $sources = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $totalItems = 0;
            $totalNew = 0;
            $totalUpdated = 0;
            
            foreach ($sources as $source) {
                $metrics['sources'][] = $source;
                $totalItems += (int)$source['total_items'];
                $totalNew += (int)$source['new_today'];
                $totalUpdated += (int)$source['updated_today'];
            }
            
            $metrics['summary'] = [
                'total_properties' => $totalItems,
                'new_today' => $totalNew,
                'updated_today' => $totalUpdated,
                'active_sources' => count($sources)
            ];
            
            // معدل النجاح من cron_logs
            if ($this->tableExists('cron_logs')) {
                $stmt = $this->pdo->query("
                    SELECT 
                        COUNT(CASE WHEN status = 'completed' THEN 1 END) as successful,
                        COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                        COUNT(*) as total
                    FROM cron_logs 
                    WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                ");
                $cron = $stmt->fetch(\PDO::FETCH_ASSOC);
                
                $successful = (int)($cron['successful'] ?? 0);
                $total = (int)($cron['total'] ?? 0);
                
                $metrics['success_rate'] = [
                    'successful' => $successful,
                    'failed' => (int)($cron['failed'] ?? 0),
                    'total' => $total,
                    'percentage' => $total > 0 ? round(($successful / $total) * 100, 2) : 0
                ];
            }
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس الشات بوت - محسّنة
     */
    private function getChatbotMetrics(): array
    {
        $metrics = ['conversations' => [], 'knowledge_base' => [], 'top_intents' => []];
        
        try {
            // استعلام واحد محسّن للمحادثات
            $stmt = $this->pdo->query("
                SELECT 
                    COUNT(*) as total,
                    COUNT(DISTINCT user_id) as unique_users,
                    COUNT(CASE WHEN DATE(started_at) = CURDATE() THEN 1 END) as today,
                    AVG(CASE WHEN satisfaction_rating IS NOT NULL THEN satisfaction_rating ELSE 0 END) as satisfaction
                FROM chatbot_conversations
                WHERE started_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
            
            $conv = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            $metrics['conversations'] = [
                'total' => (int)($conv['total'] ?? 0),
                'unique_users' => (int)($conv['unique_users'] ?? 0),
                'today' => (int)($conv['today'] ?? 0),
                'satisfaction_rate' => round((float)($conv['satisfaction'] ?? 0) * 20, 1)
            ];
            
            // قاعدة المعرفة
            if ($this->tableExists('chatbot_knowledge')) {
                $stmt = $this->pdo->query("
                    SELECT 
                        COUNT(*) as total_entries,
                        SUM(CASE WHEN usage_count > 0 THEN usage_count ELSE 0 END) as searched_entries
                    FROM chatbot_knowledge
                    WHERE is_active = TRUE
                ");
                
                $kb = $stmt->fetch(\PDO::FETCH_ASSOC);
                
                $metrics['knowledge_base'] = [
                    'total_entries' => (int)($kb['total_entries'] ?? 0),
                    'searched_entries' => (int)($kb['searched_entries'] ?? 0)
                ];
            }
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس المصادر
     */
    private function getSourcesMetrics(): array
    {
        $metrics = ['protection' => [], 'last_scans' => []];
        
        try {
            // حالة المصادر من source_protection_config
            if ($this->tableExists('source_protection_config')) {
                $stmt = $this->pdo->query("
                    SELECT 
                        COUNT(*) as total,
                        COUNT(CASE WHEN is_active = TRUE THEN 1 END) as active,
                        COUNT(CASE WHEN success_rate < 50 THEN 1 END) as warning
                    FROM source_protection_config
                ");
                $protection = $stmt->fetch(\PDO::FETCH_ASSOC);
                
                $metrics['protection'] = [
                    'total_sources' => (int)($protection['total'] ?? 0),
                    'blocked_sources' => 0,
                    'warning_sources' => (int)($protection['warning'] ?? 0),
                    'healthy_sources' => (int)($protection['active'] ?? 0)
                ];
            }
            
            // آخر عمليات المسح
            $stmt = $this->pdo->query("
                SELECT 
                    source,
                    MAX(created_at) as last_scan,
                    COUNT(*) as total_items,
                    TIMESTAMPDIFF(HOUR, MAX(created_at), NOW()) as hours_since
                FROM raw_items 
                GROUP BY source
                ORDER BY last_scan DESC
                LIMIT 10
            ");
            
            $scans = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($scans as &$scan) {
                $scan['status'] = $this->getSourceStatus((int)$scan['hours_since']);
                $scan['last_scan_formatted'] = $this->timeAgo($scan['last_scan']);
            }
            
            $metrics['last_scans'] = $scans;
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس التخزين
     */
    private function getStorageMetrics(): array
    {
        $metrics = ['disk' => [], 'folders' => []];
        
        try {
            $storageDir = dirname(__DIR__) . '/storage';
            
            $totalSpace = @disk_total_space($storageDir) ?: 0;
            $freeSpace = @disk_free_space($storageDir) ?: 0;
            $usedSpace = $totalSpace - $freeSpace;
            
            $metrics['disk'] = [
                'total' => $totalSpace,
                'used' => $usedSpace,
                'free' => $freeSpace,
                'usage_percentage' => $totalSpace > 0 ? round(($usedSpace / $totalSpace) * 100, 2) : 0,
                'formatted_total' => $this->formatBytes($totalSpace),
                'formatted_used' => $this->formatBytes($usedSpace),
                'formatted_free' => $this->formatBytes($freeSpace)
            ];
            
            // أحجام المجلدات
            $folders = ['logs', 'backups', 'exports', 'cache'];
            foreach ($folders as $folder) {
                $path = $storageDir . '/' . $folder;
                $size = $this->getDirectorySize($path);
                $metrics['folders'][$folder] = [
                    'size' => $size,
                    'formatted' => $this->formatBytes($size)
                ];
            }
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس الشبكة
     */
    private function getNetworkMetrics(): array
    {
        $metrics = ['connections' => [], 'avg_response_time' => 0];
        
        try {
            $sources = [
                'jiran.com' => 'https://jiran.com',
                'nawy.com' => 'https://nawy.com',
                'aqarmap.com' => 'https://aqarmap.com'
            ];
            
            $totalTime = 0;
            $count = 0;
            
            foreach ($sources as $name => $url) {
                $start = microtime(true);
                $result = $this->testConnection($url);
                $time = round((microtime(true) - $start) * 1000, 2);
                
                $metrics['connections'][$name] = [
                    'url' => $url,
                    'status' => $result ? 'online' : 'offline',
                    'response_time' => $time,
                    'accessible' => $result
                ];
                
                if ($result) {
                    $totalTime += $time;
                    $count++;
                }
            }
            
            $metrics['avg_response_time'] = $count > 0 ? round($totalTime / $count, 2) : 0;
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * مقاييس الأمان
     */
    private function getSecurityMetrics(): array
    {
        $metrics = ['logins' => [], 'errors' => [], 'protection_status' => []];
        
        try {
            // محاولات تسجيل الدخول
            if ($this->tableExists('activity_log')) {
                $stmt = $this->pdo->query("
                    SELECT 
                        COUNT(CASE WHEN status = 'success' THEN 1 END) as successful,
                        COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                        COUNT(DISTINCT ip_address) as unique_ips
                    FROM activity_log 
                    WHERE action = 'login_attempt' 
                    AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                ");
                $login = $stmt->fetch(\PDO::FETCH_ASSOC);
                
                $successful = (int)($login['successful'] ?? 0);
                $failed = (int)($login['failed'] ?? 0);
                $total = $successful + $failed;
                
                $metrics['logins'] = [
                    'successful' => $successful,
                    'failed' => $failed,
                    'unique_ips' => (int)($login['unique_ips'] ?? 0),
                    'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0
                ];
            }
            
            // حالة الحماية
            $metrics['protection_status'] = [
                'source_protection' => 'active',
                'rate_limiting' => 'active',
                'user_agent_rotation' => 'active',
                'proxy_rotation' => 'inactive'
            ];
            
        } catch (\Exception $e) {
            $metrics['error'] = $e->getMessage();
        }
        
        return $metrics;
    }
    
    /**
     * فحص التنبيهات
     */
    private function checkAlerts(): void
    {
        $this->alerts = [];
        
        // تنبيه استخدام الذاكرة
        if (isset($this->metrics['system']['memory']['percentage']) && 
            $this->metrics['system']['memory']['percentage'] > self::THRESHOLDS['memory_usage']) {
            $this->alerts[] = [
                'type' => 'warning',
                'category' => 'system',
                'message' => 'استخدام الذاكرة عالي: ' . round($this->metrics['system']['memory']['percentage'], 1) . '%',
                'action' => 'تحسين استخدام الذاكرة أو زيادة الحد الأقصى'
            ];
        }
        
        // تنبيه مساحة القرص
        if (isset($this->metrics['storage']['disk']['usage_percentage']) && 
            $this->metrics['storage']['disk']['usage_percentage'] > self::THRESHOLDS['disk_usage']) {
            $this->alerts[] = [
                'type' => 'error',
                'category' => 'storage',
                'message' => 'مساحة القرص منخفضة: ' . round($this->metrics['storage']['disk']['usage_percentage'], 1) . '%',
                'action' => 'حذف الملفات القديمة أو توسيع مساحة التخزين'
            ];
        }
        
        // تنبيه قاعدة البيانات
        if (isset($this->metrics['database']['connections']['percentage']) && 
            $this->metrics['database']['connections']['percentage'] > self::THRESHOLDS['database_connections']) {
            $this->alerts[] = [
                'type' => 'warning',
                'category' => 'database',
                'message' => 'اتصالات قاعدة البيانات عالية: ' . round($this->metrics['database']['connections']['percentage'], 1) . '%',
                'action' => 'تحسين الاستعلامات أو زيادة حد الاتصالات'
            ];
        }
        
        // تنبيه زمن الاستجابة
        if (isset($this->metrics['network']['avg_response_time']) && 
            $this->metrics['network']['avg_response_time'] > self::THRESHOLDS['response_time']) {
            $this->alerts[] = [
                'type' => 'warning',
                'category' => 'network',
                'message' => 'زمن الاستجابة بطيء: ' . $this->metrics['network']['avg_response_time'] . ' مللي ثانية',
                'action' => 'فحص الاتصال بالإنترنت وأداء الخادم'
            ];
        }
    }
    
    /**
     * دوال مساعدة
     */
    
    private function tableExists(string $tableName): bool
    {
        try {
            $stmt = $this->pdo->query("SHOW TABLES LIKE '{$tableName}'");
            return $stmt->rowCount() > 0;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    private function parseBytes(string $size): int
    {
        $unit = preg_replace('/[^bkmgtpezy]/i', '', $size);
        $size = preg_replace('/[^0-9\.]/', '', $size);
        
        if ($unit) {
            return (int)round((float)$size * pow(1024, stripos('bkmgtpezy', $unit[0])));
        }
        
        return (int)round((float)$size);
    }
    
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    private function getLoadAverage(): string
    {
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            return implode(', ', array_map(fn($l) => round($l, 2), $load));
        }
        return 'N/A';
    }
    
    private function getSystemUptime(): string
    {
        if (PHP_OS_FAMILY === 'Linux' && file_exists('/proc/uptime')) {
            $uptime = @file_get_contents('/proc/uptime');
            if ($uptime) {
                $seconds = (float)explode(' ', $uptime)[0];
                $days = floor($seconds / 86400);
                $hours = floor(($seconds % 86400) / 3600);
                $minutes = floor(($seconds % 3600) / 60);
                return "{$days} يوم، {$hours} ساعة، {$minutes} دقيقة";
            }
        }
        return 'غير متاح';
    }
    
    private function estimateCpuUsage(): float
    {
        $load = @sys_getloadavg();
        return $load ? min($load[0] * 100, 100) : 0;
    }
    
    private function getCpuCores(): int
    {
        if (PHP_OS_FAMILY === 'Linux') {
            $cores = @shell_exec('nproc');
            return $cores ? (int)trim($cores) : 1;
        }
        return 1;
    }
    
    private function getDirectorySize(string $directory): int
    {
        if (!is_dir($directory)) {
            return 0;
        }
        
        try {
            $size = 0;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
            
            return $size;
        } catch (\Exception $e) {
            return 0;
        }
    }
    
    private function testConnection(string $url): bool
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Performance Monitor/3.1'
        ]);
        
        $result = @curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return $result !== false && $httpCode > 0 && $httpCode < 400;
    }
    
    private function getSourceStatus(int $hoursSinceLastScan): string
    {
        if ($hoursSinceLastScan <= 2) return 'active';
        if ($hoursSinceLastScan <= 12) return 'warning';
        return 'error';
    }
    
    private function timeAgo(string $datetime): string
    {
        $time = time() - strtotime($datetime);
        
        if ($time < 60) return 'منذ ' . $time . ' ثانية';
        if ($time < 3600) return 'منذ ' . round($time/60) . ' دقيقة';
        if ($time < 86400) return 'منذ ' . round($time/3600) . ' ساعة';
        return 'منذ ' . round($time/86400) . ' يوم';
    }
    
    /**
     * الحصول على جميع المقاييس
     */
    public function getMetrics(): array
    {
        return $this->metrics;
    }
    
    /**
     * الحصول على التنبيهات
     */
    public function getAlerts(): array
    {
        return $this->alerts;
    }
    
    /**
     * الحصول على ملخص الأداء
     */
    public function getPerformanceSummary(): array
    {
        $score = 100;
        
        if (isset($this->metrics['system']['memory']['percentage']) && 
            $this->metrics['system']['memory']['percentage'] > 80) {
            $score -= 15;
        }
        
        if (isset($this->metrics['storage']['disk']['usage_percentage']) && 
            $this->metrics['storage']['disk']['usage_percentage'] > 85) {
            $score -= 20;
        }
        
        if (isset($this->metrics['sources']['protection']['blocked_sources']) && 
            $this->metrics['sources']['protection']['blocked_sources'] > 0) {
            $score -= 25;
        }
        
        if (isset($this->metrics['network']['avg_response_time']) && 
            $this->metrics['network']['avg_response_time'] > 3000) {
            $score -= 10;
        }
        
        $score = max($score, 0);
        
        return [
            'score' => $score,
            'status' => $this->getStatusFromScore($score),
            'total_alerts' => count($this->alerts),
            'critical_alerts' => count(array_filter($this->alerts, fn($a) => $a['type'] === 'error')),
            'last_updated' => $this->metrics['timestamp'] ?? date('Y-m-d H:i:s')
        ];
    }
    
    private function getStatusFromScore(int $score): string
    {
        if ($score >= 90) return 'ممتاز';
        if ($score >= 70) return 'جيد';
        if ($score >= 50) return 'متوسط';
        return 'ضعيف';
    }
    
    /**
     * مسح cache
     */
    public function clearCache(): void
    {
        if (file_exists($this->cacheFile)) {
            @unlink($this->cacheFile);
        }
    }
}

// ==================================================
// معالجة الطلبات
// ==================================================

// إنشاء مراقب الأداء
$monitor = new PerformanceMonitor();

// معالجة طلبات AJAX
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    switch ($_GET['ajax']) {
        case 'metrics':
            echo json_encode($monitor->getMetrics(), JSON_UNESCAPED_UNICODE);
            break;
        case 'alerts':
            echo json_encode($monitor->getAlerts(), JSON_UNESCAPED_UNICODE);
            break;
        case 'summary':
            echo json_encode($monitor->getPerformanceSummary(), JSON_UNESCAPED_UNICODE);
            break;
        case 'clear_cache':
            $monitor->clearCache();
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            break;
        default:
            echo json_encode(['error' => 'Unknown action'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$metrics = $monitor->getMetrics();
$alerts = $monitor->getAlerts();
$summary = $monitor->getPerformanceSummary();

// تضمين الواجهة
require __DIR__.'/_layout.php';
?>

<style>
.performance-dashboard {
    padding: 20px;
    min-height: 100vh;
}

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.performance-score {
    display: flex;
    align-items: center;
    gap: 15px;
}

.score-circle {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: bold;
    color: white;
}

.score-excellent { background: linear-gradient(135deg, #4CAF50, #45a049); }
.score-good { background: linear-gradient(135deg, #2196F3, #1976d2); }
.score-average { background: linear-gradient(135deg, #FF9800, #f57c00); }
.score-poor { background: linear-gradient(135deg, #f44336, #d32f2f); }

.metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.metric-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.metric-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.metric-title {
    font-size: 18px;
    font-weight: bold;
    color: #333;
}

.metric-value {
    font-size: 24px;
    font-weight: bold;
    margin: 10px 0;
}

.metric-description {
    color: #666;
    font-size: 14px;
}

.progress-bar {
    width: 100%;
    height: 20px;
    background: #e0e0e0;
    border-radius: 10px;
    overflow: hidden;
    margin: 10px 0;
}

.progress-fill {
    height: 100%;
    border-radius: 10px;
    transition: width 0.3s ease;
}

.progress-success { background: linear-gradient(90deg, #4CAF50, #45a049); }
.progress-warning { background: linear-gradient(90deg, #FF9800, #f57c00); }
.progress-danger { background: linear-gradient(90deg, #f44336, #d32f2f); }

.alerts-section {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 30px;
}

.alert-item {
    display: flex;
    align-items: center;
    padding: 15px;
    margin: 10px 0;
    border-radius: 8px;
    border-right: 4px solid;
}

.alert-warning {
    background: #fff3cd;
    border-right-color: #FF9800;
}

.alert-error {
    background: #f8d7da;
    border-right-color: #f44336;
}

.real-time-indicator {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #4CAF50;
    color: white;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
}

.pulse {
    width: 8px;
    height: 8px;
    background: white;
    border-radius: 50%;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.3; }
}

.status-online { color: #4CAF50; }
.status-warning { color: #FF9800; }
.status-offline { color: #f44336; }
</style>

<div class="performance-dashboard">
    <!-- Header -->
    <div class="dashboard-header">
        <div>
            <h1>🔍 مراقب الأداء الشامل</h1>
            <p>مراقبة حية لأداء النظام والخوادم</p>
        </div>
        
        <div class="performance-score">
            <div class="score-circle score-<?= strtolower(str_replace(['ممتاز', 'جيد', 'متوسط', 'ضعيف'], ['excellent', 'good', 'average', 'poor'], $summary['status'])) ?>">
                <?= $summary['score'] ?>%
            </div>
            <div>
                <div style="font-size: 18px; font-weight: bold;"><?= Helpers::e($summary['status']) ?></div>
                <div style="color: #666;">حالة النظام العامة</div>
                <div class="real-time-indicator">
                    <div class="pulse"></div>
                    مباشر
                </div>
            </div>
        </div>
        
        <div>
            <button class="btn" onclick="refreshMetrics()">🔄 تحديث</button>
            <div style="font-size: 12px; color: #666; margin-top: 5px;">
                آخر تحديث: <span id="last-update"><?= date('H:i:s') ?></span>
            </div>
        </div>
    </div>

    <!-- Alerts -->
    <?php if (!empty($alerts)): ?>
    <div class="alerts-section">
        <h2>🚨 التنبيهات النشطة (<?= count($alerts) ?>)</h2>
        <?php foreach ($alerts as $alert): ?>
        <div class="alert-item alert-<?= Helpers::e($alert['type']) ?>">
            <div style="margin-left: 15px;">
                <?= $alert['type'] === 'error' ? '❌' : '⚠️' ?>
            </div>
            <div>
                <div style="font-weight: bold;"><?= Helpers::e($alert['message']) ?></div>
                <div style="font-size: 12px; color: #666; margin-top: 5px;">
                    <?= Helpers::e($alert['action']) ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Metrics Grid -->
    <div class="metrics-grid">
        <!-- System -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">💻 النظام</div>
            </div>
            
            <div>
                <div>استخدام الذاكرة</div>
                <div class="progress-bar">
                    <div class="progress-fill progress-<?= $metrics['system']['memory']['percentage'] > 80 ? 'danger' : ($metrics['system']['memory']['percentage'] > 60 ? 'warning' : 'success') ?>" 
                         style="width: <?= $metrics['system']['memory']['percentage'] ?>%"></div>
                </div>
                <div class="metric-description">
                    <?= Helpers::e($metrics['system']['memory']['formatted_used']) ?> / <?= Helpers::e($metrics['system']['memory']['formatted_limit']) ?> 
                    (<?= round($metrics['system']['memory']['percentage'], 1) ?>%)
                </div>
            </div>
            
            <div style="margin-top: 15px;">
                <div>PHP <?= Helpers::e($metrics['system']['php']['version']) ?></div>
                <div class="metric-description"><?= Helpers::e($metrics['system']['server']['os']) ?></div>
            </div>
        </div>

        <!-- Database -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">🗄️ قاعدة البيانات</div>
            </div>
            
            <div class="metric-value status-online">متصلة</div>
            
            <?php if (isset($metrics['database']['tables']['_summary'])): ?>
            <div>
                <div>عدد الجداول: <?= number_format($metrics['database']['tables']['_summary']['count']) ?></div>
                <div>إجمالي السجلات: <?= number_format($metrics['database']['tables']['_summary']['total_rows']) ?></div>
                <div>حجم البيانات: <?= Helpers::e($metrics['database']['tables']['_summary']['formatted_size']) ?></div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Scraping -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">🕷️ عمليات المسح</div>
            </div>
            
            <div class="metric-value"><?= number_format($metrics['scraping']['summary']['total_properties']) ?></div>
            <div class="metric-description">إجمالي العقارات</div>
            
            <div style="margin-top: 15px;">
                <div>اليوم: <?= number_format($metrics['scraping']['summary']['new_today']) ?> جديد</div>
                <div>المصادر النشطة: <?= $metrics['scraping']['summary']['active_sources'] ?></div>
            </div>
        </div>

        <!-- Chatbot -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">🤖 لامايا</div>
            </div>
            
            <div class="metric-value"><?= number_format($metrics['chatbot']['conversations']['total']) ?></div>
            <div class="metric-description">محادثات الأسبوع</div>
            
            <div style="margin-top: 15px;">
                <div>المستخدمين: <?= number_format($metrics['chatbot']['conversations']['unique_users']) ?></div>
                <div>اليوم: <?= number_format($metrics['chatbot']['conversations']['today']) ?></div>
            </div>
        </div>

        <!-- Storage -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">💾 التخزين</div>
            </div>
            
            <div>
                <div>مساحة القرص</div>
                <div class="progress-bar">
                    <div class="progress-fill progress-<?= $metrics['storage']['disk']['usage_percentage'] > 85 ? 'danger' : ($metrics['storage']['disk']['usage_percentage'] > 70 ? 'warning' : 'success') ?>" 
                         style="width: <?= $metrics['storage']['disk']['usage_percentage'] ?>%"></div>
                </div>
                <div class="metric-description">
                    <?= Helpers::e($metrics['storage']['disk']['formatted_used']) ?> / <?= Helpers::e($metrics['storage']['disk']['formatted_total']) ?>
                </div>
            </div>
        </div>

        <!-- Network -->
        <div class="metric-card">
            <div class="metric-header">
                <div class="metric-title">🌐 الشبكة</div>
            </div>
            
            <div class="metric-value"><?= $metrics['network']['avg_response_time'] ?> ms</div>
            <div class="metric-description">متوسط زمن الاستجابة</div>
            
            <div style="margin-top: 15px;">
                <?php foreach ($metrics['network']['connections'] as $name => $conn): ?>
                <div style="display: flex; justify-content: space-between; margin: 5px 0;">
                    <span><?= Helpers::e($name) ?></span>
                    <span class="status-<?= $conn['status'] ?>">
                        <?= $conn['status'] === 'online' ? '✅' : '❌' ?> <?= $conn['response_time'] ?>ms
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
let refreshInterval;

function refreshMetrics() {
    fetch('?ajax=metrics')
        .then(response => response.json())
        .then(data => {
            updateLastRefreshTime();
            location.reload();
        })
        .catch(error => console.error('Error:', error));
}

function updateLastRefreshTime() {
    document.getElementById('last-update').textContent = new Date().toLocaleTimeString('ar-EG');
}

// Auto-refresh every 30 seconds
refreshInterval = setInterval(refreshMetrics, 30000);

// Refresh on focus
window.addEventListener('focus', refreshMetrics);

// Stop refresh when hidden
document.addEventListener('visibilitychange', function() {
    if (document.visibilityState === 'visible') {
        refreshInterval = setInterval(refreshMetrics, 30000);
    } else {
        clearInterval(refreshInterval);
    }
});
</script>