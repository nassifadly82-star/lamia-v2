<?php
declare(strict_types=1);

/**
 * نظام Cron الشهري المحسن
 * يقوم بمسح شهري تلقائي مع حماية كاملة للمصادر
 */

$APP = dirname(__DIR__);
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/EnhancedScraperCore.php';
require_once $APP . '/SourceProtection.php';
require_once $APP . '/NotificationManager.php';

class MonthlyScrapingSystem {
    private $pdo;
    private $config;
    private $scraperCore;
    private $sourceProtection;
    private $notificationManager;
    private $cronId;
    private $lockFile;
    
    public function __construct() {
        $this->pdo = DB::pdo();
        $this->config = $this->loadSystemConfig();
        $this->scraperCore = new EnhancedScraperCore($this->pdo);
        $this->sourceProtection = new SourceProtection('monthly_cron');
        $this->notificationManager = new NotificationManager($this->pdo);
        $this->cronId = $this->generateCronId();
        $this->lockFile = sys_get_temp_dir() . '/monthly_scraping.lock';
        
        // تسجيل بداية التشغيل
        $this->logCronStart();
    }
    
    /**
     * تشغيل المسح الشهري
     */
    public function runMonthlyScraping(): array {
        try {
            // التحقق من عدم وجود عملية أخرى قيد التشغيل
            $this->acquireLock();
            
            // التحقق من الشروط المسبقة
            $this->validatePrerequisites();
            
            // تحديد ما إذا كان الوقت مناسب للمسح
            if (!$this->isTimeForScraping()) {
                return $this->createSkipReport('ليس وقت المسح المحدد');
            }
            
            // التحقق من حالة المصادر
            $sourceStatus = $this->checkSourcesHealth();
            if (!$sourceStatus['all_healthy']) {
                return $this->createSkipReport('بعض المصادر غير متاحة: ' . implode(', ', $sourceStatus['unhealthy']));
            }
            
            // بدء المسح الفعلي
            $scanResult = $this->performMonthlyScan();
            
            // معالجة النتائج وإرسال التقارير
            $processedResult = $this->processMonthlyScanResults($scanResult);
            
            // تنظيف البيانات القديمة
            $this->performMonthlyCleanup();
            
            // إرسال التنبيهات والتقارير
            $this->sendNotifications($processedResult);
            
            // تحديث الإحصائيات الشهرية
            $this->updateMonthlyStatistics($processedResult);
            
            $this->logCronSuccess($processedResult);
            
            return $processedResult;
            
        } catch (Throwable $e) {
            $this->logCronError($e);
            $this->sendErrorNotification($e);
            throw $e;
            
        } finally {
            $this->releaseLock();
        }
    }
    
    /**
     * تحميل إعدادات النظام
     */
    private function loadSystemConfig(): array {
        try {
            $stmt = $this->pdo->query("
                SELECT config_key, config_value, config_type 
                FROM system_config 
                WHERE config_key LIKE 'monthly_%' OR config_key LIKE 'cron_%'
                AND is_active = 1
            ");
            
            $config = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $value = $row['config_value'];
                
                switch ($row['config_type']) {
                    case 'json':
                        $value = json_decode($value, true);
                        break;
                    case 'int':
                        $value = (int)$value;
                        break;
                    case 'bool':
                        $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                        break;
                    case 'float':
                        $value = (float)$value;
                        break;
                }
                
                $config[$row['config_key']] = $value;
            }
            
            return array_merge($this->getDefaultConfig(), $config);
            
        } catch (Throwable $e) {
            Logger::error('فشل في تحميل إعدادات Cron', ['error' => $e->getMessage()]);
            return $this->getDefaultConfig();
        }
    }
    
    /**
     * الإعدادات الافتراضية
     */
    private function getDefaultConfig(): array {
        return [
            'monthly_enabled' => true,
            'monthly_day_of_month' => 1, // اليوم الأول من كل شهر
            'monthly_hour' => 2, // الساعة 2 صباحاً
            'monthly_max_duration_hours' => 6, // 6 ساعات كحد أقصى
            'monthly_max_properties' => 5000, // 5000 عقار كحد أقصى
            'monthly_backup_enabled' => true,
            'monthly_cleanup_enabled' => true,
            'monthly_cleanup_months' => 6, // حذف البيانات الأقدم من 6 أشهر
            'cron_notification_enabled' => true,
            'cron_email_recipients' => 'admin@example.com',
            'cron_retry_attempts' => 3,
            'cron_retry_delay_minutes' => 30,
            'monthly_priority_sources' => ['jiran', 'nawy', 'aqarmap'],
            'monthly_priority_cities' => ['cairo', 'giza', 'alexandria', 'new_cairo'],
            'monthly_scan_intensity' => 'comprehensive' // basic, standard, comprehensive
        ];
    }
    
    /**
     * الحصول على قفل العملية
     */
    private function acquireLock(): void {
        if (file_exists($this->lockFile)) {
            $lockTime = filemtime($this->lockFile);
            $maxLockAge = 12 * 3600; // 12 ساعة
            
            if (time() - $lockTime > $maxLockAge) {
                // إزالة القفل القديم
                unlink($this->lockFile);
                Logger::warning('تم إزالة قفل قديم من المسح الشهري');
            } else {
                throw new Exception('عملية مسح شهري أخرى قيد التشغيل بالفعل');
            }
        }
        
        if (!file_put_contents($this->lockFile, $this->cronId)) {
            throw new Exception('فشل في إنشاء قفل عملية المسح الشهري');
        }
        
        Logger::info('تم الحصول على قفل المسح الشهري', ['cron_id' => $this->cronId]);
    }
    
    /**
     * تحرير قفل العملية
     */
    private function releaseLock(): void {
        if (file_exists($this->lockFile)) {
            unlink($this->lockFile);
            Logger::info('تم تحرير قفل المسح الشهري', ['cron_id' => $this->cronId]);
        }
    }
    
    /**
     * التحقق من الشروط المسبقة
     */
    private function validatePrerequisites(): void {
        // التحقق من أن المسح الشهري مفعل
        if (!$this->config['monthly_enabled']) {
            throw new Exception('المسح الشهري معطل في الإعدادات');
        }
        
        // التحقق من قاعدة البيانات
        $this->validateDatabaseConnection();
        
        // التحقق من مساحة التخزين
        $this->validateStorageSpace();
        
        // التحقق من الذاكرة المتاحة
        $this->validateMemoryLimit();
        
        // التحقق من صحة الإعدادات
        $this->validateConfiguration();
        
        Logger::info('تم التحقق من جميع الشروط المسبقة', ['cron_id' => $this->cronId]);
    }
    
    /**
     * التحقق من اتصال قاعدة البيانات
     */
    private function validateDatabaseConnection(): void {
        try {
            $this->pdo->query('SELECT 1');
        } catch (Throwable $e) {
            throw new Exception('فشل اتصال قاعدة البيانات: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من مساحة التخزين
     */
    private function validateStorageSpace(): void {
        $freeSpace = disk_free_space(__DIR__);
        $requiredSpace = 500 * 1024 * 1024; // 500 MB
        
        if ($freeSpace < $requiredSpace) {
            throw new Exception('مساحة التخزين غير كافية للمسح الشهري. المطلوب: 500 MB');
        }
    }
    
    /**
     * التحقق من حد الذاكرة
     */
    private function validateMemoryLimit(): void {
        $memoryLimit = ini_get('memory_limit');
        if ($memoryLimit === '-1') return; // بلا حدود
        
        $limitBytes = $this->convertToBytes($memoryLimit);
        $requiredMemory = 256 * 1024 * 1024; // 256 MB
        
        if ($limitBytes < $requiredMemory) {
            throw new Exception('حد الذاكرة منخفض جداً للمسح الشهري. المطلوب: 256 MB');
        }
    }
    
    /**
     * التحقق من صحة الإعدادات
     */
    private function validateConfiguration(): void {
        $requiredConfigs = [
            'monthly_day_of_month',
            'monthly_hour',
            'monthly_max_duration_hours',
            'monthly_priority_sources'
        ];
        
        foreach ($requiredConfigs as $config) {
            if (!isset($this->config[$config])) {
                throw new Exception("إعداد مطلوب مفقود: $config");
            }
        }
    }
    
    /**
     * تحديد ما إذا كان الوقت مناسب للمسح
     */
    private function isTimeForScraping(): bool {
        $now = new DateTime();
        $targetDay = $this->config['monthly_day_of_month'];
        $targetHour = $this->config['monthly_hour'];
        
        // التحقق من اليوم من الشهر
        if ((int)$now->format('j') !== $targetDay) {
            Logger::info('ليس اليوم المحدد للمسح الشهري', [
                'current_day' => $now->format('j'),
                'target_day' => $targetDay
            ]);
            return false;
        }
        
        // التحقق من الساعة (مع هامش ساعة واحدة)
        $currentHour = (int)$now->format('G');
        if (abs($currentHour - $targetHour) > 1) {
            Logger::info('ليس الوقت المحدد للمسح الشهري', [
                'current_hour' => $currentHour,
                'target_hour' => $targetHour
            ]);
            return false;
        }
        
        // التحقق من عدم تم تشغيل المسح هذا الشهر
        if ($this->wasScrapingRunThisMonth()) {
            Logger::info('تم تشغيل المسح الشهري بالفعل هذا الشهر');
            return false;
        }
        
        return true;
    }
    
    /**
     * التحقق من تشغيل المسح هذا الشهر
     */
    private function wasScrapingRunThisMonth(): bool {
        $firstDayOfMonth = date('Y-m-01 00:00:00');
        
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) 
            FROM cron_logs 
            WHERE cron_type = 'monthly_scraping' 
            AND status = 'completed'
            AND created_at >= ?
        ");
        
        $stmt->execute([$firstDayOfMonth]);
        
        return $stmt->fetchColumn() > 0;
    }
    
    /**
     * فحص حالة المصادر
     */
    private function checkSourcesHealth(): array {
        $sources = $this->config['monthly_priority_sources'];
        $healthyCount = 0;
        $unhealthy = [];
        
        foreach ($sources as $source) {
            if ($this->isSourceHealthy($source)) {
                $healthyCount++;
            } else {
                $unhealthy[] = $source;
            }
        }
        
        return [
            'total_sources' => count($sources),
            'healthy_count' => $healthyCount,
            'unhealthy_count' => count($unhealthy),
            'unhealthy' => $unhealthy,
            'all_healthy' => empty($unhealthy),
            'mostly_healthy' => $healthyCount >= ceil(count($sources) * 0.7) // 70% على الأقل
        ];
    }
    
    /**
     * فحص صحة مصدر واحد
     */
    private function isSourceHealthy(string $source): bool {
        try {
            // فحص سريع للوصول إلى المصدر
            $testUrls = [
                'jiran' => 'https://jiran.eg',
                'nawy' => 'https://nawy.com',
                'aqarmap' => 'https://aqarmap.com'
            ];
            
            if (!isset($testUrls[$source])) {
                return false;
            }
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'HEAD',
                    'timeout' => 10,
                    'user_agent' => 'Mozilla/5.0 (compatible; HealthCheck/1.0)'
                ]
            ]);
            
            $headers = @get_headers($testUrls[$source], 1, $context);
            
            if ($headers === false) {
                return false;
            }
            
            $httpCode = 0;
            if (isset($headers[0])) {
                preg_match('/HTTP\/\d\.\d\s+(\d+)/', $headers[0], $matches);
                $httpCode = isset($matches[1]) ? (int)$matches[1] : 0;
            }
            
            // اعتبار 200, 301, 302 كحالات صحية
            return in_array($httpCode, [200, 301, 302]);
            
        } catch (Throwable $e) {
            Logger::warning("فحص صحة المصدر $source فشل", ['error' => $e->getMessage()]);
            return false;
        }
    }
    
    /**
     * تنفيذ المسح الشهري
     */
    private function performMonthlyScan(): array {
        $startTime = microtime(true);
        $maxDuration = $this->config['monthly_max_duration_hours'] * 3600; // تحويل إلى ثواني
        
        Logger::info('بدء المسح الشهري الفعلي', [
            'cron_id' => $this->cronId,
            'max_duration_hours' => $this->config['monthly_max_duration_hours'],
            'intensity' => $this->config['monthly_scan_intensity']
        ]);
        
        // إعداد معاملات المسح حسب الشدة
        $scanConfig = $this->buildScanConfiguration();
        
        // تسجيل بداية المسح في قاعدة البيانات
        $this->recordCronStart();
        
        try {
            // تنفيذ المسح
            $scanResult = $this->scraperCore->runComprehensiveScan($scanConfig);
            
            // التحقق من انتهاء الوقت المحدد
            if (microtime(true) - $startTime > $maxDuration) {
                Logger::warning('تم تجاوز الحد الزمني للمسح الشهري');
                $scanResult['timeout_exceeded'] = true;
            }
            
            $scanResult['actual_duration'] = microtime(true) - $startTime;
            $scanResult['cron_id'] = $this->cronId;
            
            return $scanResult;
            
        } catch (Throwable $e) {
            // تسجيل الخطأ في قاعدة البيانات
            $this->recordCronError($e);
            throw $e;
        }
    }
    
    /**
     * بناء إعدادات المسح
     */
    private function buildScanConfiguration(): array {
        $intensity = $this->config['monthly_scan_intensity'];
        
        $baseConfig = [
            'sources' => $this->config['monthly_priority_sources'],
            'cities' => $this->config['monthly_priority_cities'],
            'enable_parallel_processing' => false
        ];
        
        switch ($intensity) {
            case 'basic':
                return array_merge($baseConfig, [
                    'property_types' => ['apartment'],
                    'purposes' => ['sale'],
                    'max_properties_per_combination' => 50,
                    'price_ranges' => [
                        ['min' => 500000, 'max' => 3000000]
                    ]
                ]);
                
            case 'standard':
                return array_merge($baseConfig, [
                    'property_types' => ['apartment', 'villa'],
                    'purposes' => ['sale', 'rent'],
                    'max_properties_per_combination' => 100,
                    'price_ranges' => [
                        ['min' => 300000, 'max' => 2000000],
                        ['min' => 2000000, 'max' => 5000000]
                    ]
                ]);
                
            case 'comprehensive':
            default:
                return array_merge($baseConfig, [
                    'property_types' => ['apartment', 'villa', 'duplex', 'penthouse', 'studio'],
                    'purposes' => ['sale', 'rent'],
                    'max_properties_per_combination' => 200,
                    'price_ranges' => [
                        ['min' => 200000, 'max' => 1000000],
                        ['min' => 1000000, 'max' => 3000000],
                        ['min' => 3000000, 'max' => 8000000],
                        ['min' => 8000000, 'max' => null]
                    ]
                ]);
        }
    }
    
    /**
     * معالجة نتائج المسح الشهري
     */
    private function processMonthlyScanResults(array $scanResult): array {
        $processed = [
            'cron_id' => $this->cronId,
            'scan_result' => $scanResult,
            'processing_timestamp' => date('Y-m-d H:i:s'),
            'monthly_summary' => $this->generateMonthlySummary($scanResult),
            'comparison_with_previous' => $this->compareWithPreviousMonth($scanResult),
            'data_quality_report' => $this->analyzeDataQuality($scanResult),
            'performance_metrics' => $this->calculatePerformanceMetrics($scanResult),
            'recommendations' => $this->generateRecommendations($scanResult)
        ];
        
        // تسجيل اكتمال المعالجة
        $this->recordCronCompletion($processed);
        
        return $processed;
    }
    
    /**
     * إنتاج ملخص شهري
     */
    private function generateMonthlySummary(array $scanResult): array {
        return [
            'total_properties_found' => $scanResult['total_properties_found'] ?? 0,
            'execution_time_minutes' => round(($scanResult['execution_time_seconds'] ?? 0) / 60, 2),
            'sources_scanned' => count($scanResult['source_analysis'] ?? []),
            'cities_covered' => count($scanResult['location_analysis'] ?? []),
            'quality_distribution' => $scanResult['quality_distribution'] ?? [],
            'price_analysis' => $scanResult['price_analysis'] ?? [],
            'top_locations' => array_slice($scanResult['location_analysis'] ?? [], 0, 10, true),
            'memory_peak_mb' => $scanResult['memory_usage']['peak_mb'] ?? 0,
            'scan_month' => date('Y-m'),
            'scan_date' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * مقارنة مع الشهر السابق
     */
    private function compareWithPreviousMonth(array $currentScanResult): array {
        try {
            $lastMonth = date('Y-m', strtotime('-1 month'));
            
            $stmt = $this->pdo->prepare("
                SELECT monthly_summary, scan_result 
                FROM cron_logs 
                WHERE cron_type = 'monthly_scraping'
                AND status = 'completed'
                AND DATE_FORMAT(created_at, '%Y-%m') = ?
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            
            $stmt->execute([$lastMonth]);
            $previousData = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$previousData) {
                return ['comparison_available' => false, 'reason' => 'لا توجد بيانات للشهر السابق'];
            }
            
            $previousSummary = json_decode($previousData['monthly_summary'], true);
            $currentSummary = $this->generateMonthlySummary($currentScanResult);
            
            return [
                'comparison_available' => true,
                'previous_month' => $lastMonth,
                'current_month' => date('Y-m'),
                'properties_change' => [
                    'previous' => $previousSummary['total_properties_found'] ?? 0,
                    'current' => $currentSummary['total_properties_found'] ?? 0,
                    'difference' => ($currentSummary['total_properties_found'] ?? 0) - ($previousSummary['total_properties_found'] ?? 0),
                    'percentage_change' => $this->calculatePercentageChange(
                        $previousSummary['total_properties_found'] ?? 0,
                        $currentSummary['total_properties_found'] ?? 0
                    )
                ],
                'performance_change' => [
                    'previous_duration' => $previousSummary['execution_time_minutes'] ?? 0,
                    'current_duration' => $currentSummary['execution_time_minutes'] ?? 0,
                    'duration_change' => ($currentSummary['execution_time_minutes'] ?? 0) - ($previousSummary['execution_time_minutes'] ?? 0)
                ],
                'quality_comparison' => $this->compareQualityDistributions(
                    $previousSummary['quality_distribution'] ?? [],
                    $currentSummary['quality_distribution'] ?? []
                )
            ];
            
        } catch (Throwable $e) {
            Logger::error('فشل في مقارنة البيانات مع الشهر السابق', ['error' => $e->getMessage()]);
            return ['comparison_available' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * حساب نسبة التغيير
     */
    private function calculatePercentageChange(float $old, float $new): float {
        if ($old == 0) {
            return $new > 0 ? 100.0 : 0.0;
        }
        
        return round((($new - $old) / $old) * 100, 2);
    }
    
    /**
     * مقارنة توزيع الجودة
     */
    private function compareQualityDistributions(array $previous, array $current): array {
        $comparison = [];
        $qualities = ['excellent', 'good', 'fair', 'poor'];
        
        foreach ($qualities as $quality) {
            $prevCount = $previous[$quality] ?? 0;
            $currCount = $current[$quality] ?? 0;
            
            $comparison[$quality] = [
                'previous' => $prevCount,
                'current' => $currCount,
                'change' => $currCount - $prevCount,
                'percentage_change' => $this->calculatePercentageChange($prevCount, $currCount)
            ];
        }
        
        return $comparison;
    }
    
    /**
     * تحليل جودة البيانات
     */
    private function analyzeDataQuality(array $scanResult): array {
        $qualityMetrics = [
            'completeness_score' => 0,
            'accuracy_score' => 0,
            'freshness_score' => 0,
            'consistency_score' => 0,
            'overall_score' => 0
        ];
        
        // حساب نقاط الاكتمال
        $totalProperties = $scanResult['total_properties_found'] ?? 0;
        if ($totalProperties > 0) {
            $processingStats = $scanResult['processing_stats'] ?? [];
            $afterValidation = $processingStats['after_validation'] ?? 0;
            $qualityMetrics['completeness_score'] = round(($afterValidation / $totalProperties) * 100, 2);
        }
        
        // حساب نقاط الدقة (بناء على نقاط الجودة)
        $qualityDist = $scanResult['quality_distribution'] ?? [];
        $excellentCount = $qualityDist['excellent'] ?? 0;
        $goodCount = $qualityDist['good'] ?? 0;
        if ($totalProperties > 0) {
            $qualityMetrics['accuracy_score'] = round((($excellentCount + $goodCount) / $totalProperties) * 100, 2);
        }
        
        // حساب نقاط الحداثة (جميع البيانات حديثة في المسح الشهري)
        $qualityMetrics['freshness_score'] = 100;
        
        // حساب نقاط الاتساق (بناء على عدد الأخطاء)
        $scanStats = $scanResult['scan_stats'] ?? [];
        $successfulScans = $scanStats['successful_scans'] ?? 0;
        $totalScans = $scanStats['total_combinations'] ?? 1;
        $qualityMetrics['consistency_score'] = round(($successfulScans / $totalScans) * 100, 2);
        
        // حساب النقاط الإجمالية
        $qualityMetrics['overall_score'] = round(array_sum([
            $qualityMetrics['completeness_score'] * 0.3,
            $qualityMetrics['accuracy_score'] * 0.3,
            $qualityMetrics['freshness_score'] * 0.2,
            $qualityMetrics['consistency_score'] * 0.2
        ]), 2);
        
        return $qualityMetrics;
    }
    
    /**
     * حساب مقاييس الأداء
     */
    private function calculatePerformanceMetrics(array $scanResult): array {
        $memoryUsage = $scanResult['memory_usage'] ?? [];
        $executionTime = $scanResult['execution_time_seconds'] ?? 0;
        $totalProperties = $scanResult['total_properties_found'] ?? 0;
        
        return [
            'properties_per_second' => $executionTime > 0 ? round($totalProperties / $executionTime, 2) : 0,
            'properties_per_minute' => $executionTime > 0 ? round($totalProperties / ($executionTime / 60), 2) : 0,
            'memory_efficiency_score' => $this->calculateMemoryEfficiencyScore($memoryUsage, $totalProperties),
            'time_efficiency_score' => $this->calculateTimeEfficiencyScore($executionTime, $totalProperties),
            'overall_performance_score' => 0 // سيتم حسابه أدناه
        ];
    }
    
    /**
     * حساب نقاط كفاءة الذاكرة
     */
    private function calculateMemoryEfficiencyScore(array $memoryUsage, int $totalProperties): int {
        $peakMB = $memoryUsage['peak_mb'] ?? 0;
        
        if ($totalProperties == 0 || $peakMB == 0) {
            return 0;
        }
        
        $memoryPerProperty = $peakMB / $totalProperties;
        
        // كلما قل استهلاك الذاكرة لكل عقار، كانت النقاط أعلى
        if ($memoryPerProperty < 0.1) return 100;
        if ($memoryPerProperty < 0.2) return 80;
        if ($memoryPerProperty < 0.5) return 60;
        if ($memoryPerProperty < 1.0) return 40;
        return 20;
    }
    
    /**
     * حساب نقاط كفاءة الوقت
     */
    private function calculateTimeEfficiencyScore(float $executionTime, int $totalProperties): int {
        if ($totalProperties == 0 || $executionTime == 0) {
            return 0;
        }
        
        $propertiesPerMinute = $totalProperties / ($executionTime / 60);
        
        // كلما زاد عدد العقارات في الدقيقة، كانت النقاط أعلى
        if ($propertiesPerMinute > 50) return 100;
        if ($propertiesPerMinute > 30) return 80;
        if ($propertiesPerMinute > 15) return 60;
        if ($propertiesPerMinute > 5) return 40;
        return 20;
    }
    
    /**
     * إنتاج التوصيات
     */
    private function generateRecommendations(array $scanResult): array {
        $recommendations = [];
        
        // تحليل الأداء
        $executionTime = $scanResult['execution_time_seconds'] ?? 0;
        $maxDuration = $this->config['monthly_max_duration_hours'] * 3600;
        
        if ($executionTime > $maxDuration * 0.8) {
            $recommendations[] = [
                'type' => 'performance',
                'priority' => 'high',
                'title' => 'وقت التنفيذ مرتفع',
                'description' => 'المسح يستغرق وقتاً طويلاً. فكر في تقليل نطاق المسح أو تحسين الأداء.',
                'action' => 'reduce_scan_scope'
            ];
        }
        
        // تحليل جودة البيانات
        $qualityDist = $scanResult['quality_distribution'] ?? [];
        $poorQuality = $qualityDist['poor'] ?? 0;
        $totalProperties = $scanResult['total_properties_found'] ?? 1;
        
        if (($poorQuality / $totalProperties) > 0.2) {
            $recommendations[] = [
                'type' => 'data_quality',
                'priority' => 'medium',
                'title' => 'جودة البيانات منخفضة',
                'description' => 'نسبة عالية من العقارات ذات جودة منخفضة. راجع معايير الاستخراج.',
                'action' => 'improve_extraction'
            ];
        }
        
        // تحليل الأخطاء
        $scanStats = $scanResult['scan_stats'] ?? [];
        $failedScans = $scanStats['failed_scans'] ?? 0;
        $totalScans = $scanStats['total_combinations'] ?? 1;
        
        if (($failedScans / $totalScans) > 0.1) {
            $recommendations[] = [
                'type' => 'reliability',
                'priority' => 'high',
                'title' => 'معدل أخطاء مرتفع',
                'description' => 'نسبة عالية من عمليات المسح فشلت. تحقق من حالة المصادر.',
                'action' => 'check_sources'
            ];
        }
        
        // تحليل التوزيع الجغرافي
        $locationAnalysis = $scanResult['location_analysis'] ?? [];
        if (count($locationAnalysis) < 5) {
            $recommendations[] = [
                'type' => 'coverage',
                'priority' => 'low',
                'title' => 'تغطية جغرافية محدودة',
                'description' => 'عدد قليل من المواقع تم تغطيتها. فكر في توسيع نطاق البحث.',
                'action' => 'expand_coverage'
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * تنظيف البيانات القديمة
     */
    private function performMonthlyCleanup(): array {
        if (!$this->config['monthly_cleanup_enabled']) {
            return ['enabled' => false];
        }
        
        $cleanupMonths = $this->config['monthly_cleanup_months'] ?? 6;
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$cleanupMonths} months"));
        
        $cleanupResults = [
            'cutoff_date' => $cutoffDate,
            'tables_cleaned' => []
        ];
        
        try {
            // تنظيف البيانات الخام القديمة
            $stmt = $this->pdo->prepare("DELETE FROM raw_items WHERE created_at < ?");
            $stmt->execute([$cutoffDate]);
            $cleanupResults['tables_cleaned']['raw_items'] = $stmt->rowCount();
            
            // تنظيف سجلات التغييرات القديمة
            $stmt = $this->pdo->prepare("DELETE FROM property_history WHERE archived_at < ?");
            $stmt->execute([$cutoffDate]);
            $cleanupResults['tables_cleaned']['property_history'] = $stmt->rowCount();
            
            // تنظيف سجلات Cron القديمة (الاحتفاظ بالناجحة لمدة أطول)
            $stmt = $this->pdo->prepare("
                DELETE FROM cron_logs 
                WHERE created_at < ? AND status != 'completed'
            ");
            $stmt->execute([$cutoffDate]);
            $cleanupResults['tables_cleaned']['cron_logs'] = $stmt->rowCount();
            
            // تحسين الجداول
            $this->pdo->exec("OPTIMIZE TABLE raw_items, property_history, cron_logs");
            
            $cleanupResults['success'] = true;
            $cleanupResults['total_deleted'] = array_sum($cleanupResults['tables_cleaned']);
            
            Logger::info('تم تنظيف البيانات القديمة بنجاح', $cleanupResults);
            
        } catch (Throwable $e) {
            $cleanupResults['success'] = false;
            $cleanupResults['error'] = $e->getMessage();
            
            Logger::error('فشل في تنظيف البيانات القديمة', [
                'error' => $e->getMessage(),
                'cutoff_date' => $cutoffDate
            ]);
        }
        
        return $cleanupResults;
    }
    
    /**
     * إرسال التنبيهات والتقارير
     */
    private function sendNotifications(array $processedResult): void {
        if (!$this->config['cron_notification_enabled']) {
            return;
        }
        
        try {
            $this->notificationManager->sendMonthlyScanReport($processedResult);
            Logger::info('تم إرسال تقرير المسح الشهري بنجاح');
            
        } catch (Throwable $e) {
            Logger::error('فشل في إرسال تقرير المسح الشهري', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * تحديث الإحصائيات الشهرية
     */
    private function updateMonthlyStatistics(array $processedResult): void {
        try {
            $currentMonth = date('Y-m');
            $summary = $processedResult['monthly_summary'];
            $dataQuality = $processedResult['data_quality_report'];
            $performance = $processedResult['performance_metrics'];
            
            $stmt = $this->pdo->prepare("
                INSERT INTO monthly_statistics 
                (year_month, total_properties, execution_time_minutes, 
                 quality_score, performance_score, sources_count, cities_count,
                 memory_peak_mb, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                total_properties = VALUES(total_properties),
                execution_time_minutes = VALUES(execution_time_minutes),
                quality_score = VALUES(quality_score),
                performance_score = VALUES(performance_score),
                sources_count = VALUES(sources_count),
                cities_count = VALUES(cities_count),
                memory_peak_mb = VALUES(memory_peak_mb),
                updated_at = NOW()
            ");
            
            $stmt->execute([
                $currentMonth,
                $summary['total_properties_found'],
                $summary['execution_time_minutes'],
                $dataQuality['overall_score'],
                $performance['overall_performance_score'],
                $summary['sources_scanned'],
                $summary['cities_covered'],
                $summary['memory_peak_mb']
            ]);
            
            Logger::info('تم تحديث الإحصائيات الشهرية', [
                'month' => $currentMonth,
                'properties' => $summary['total_properties_found']
            ]);
            
        } catch (Throwable $e) {
            Logger::error('فشل في تحديث الإحصائيات الشهرية', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Helper Methods
     */
    
    private function convertToBytes(string $val): int {
        $val = trim($val);
        $last = strtolower($val[strlen($val)-1]);
        $val = (int)$val;
        
        switch($last) {
            case 'g':
                $val *= 1024;
            case 'm':
                $val *= 1024;
            case 'k':
                $val *= 1024;
        }
        
        return $val;
    }
    
    private function generateCronId(): string {
        return 'monthly_' . date('Ymd_His') . '_' . substr(uniqid(), -6);
    }
    
    private function createSkipReport(string $reason): array {
        return [
            'cron_id' => $this->cronId,
            'status' => 'skipped',
            'reason' => $reason,
            'timestamp' => date('Y-m-d H:i:s'),
            'next_scheduled' => $this->calculateNextScheduledRun()
        ];
    }
    
    private function calculateNextScheduledRun(): string {
        $nextMonth = new DateTime('first day of next month');
        $nextMonth->setTime($this->config['monthly_hour'], 0, 0);
        return $nextMonth->format('Y-m-d H:i:s');
    }
    
    /**
     * Logging Methods
     */
    
    private function recordCronStart(): void {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO cron_logs 
                (cron_id, cron_type, status, started_at, config_snapshot)
                VALUES (?, 'monthly_scraping', 'running', NOW(), ?)
            ");
            
            $stmt->execute([
                $this->cronId,
                json_encode($this->config, JSON_UNESCAPED_UNICODE)
            ]);
            
        } catch (Throwable $e) {
            Logger::error('فشل في تسجيل بداية Cron', ['error' => $e->getMessage()]);
        }
    }
    
    private function recordCronCompletion(array $result): void {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE cron_logs 
                SET status = 'completed',
                    completed_at = NOW(),
                    result_summary = ?,
                    monthly_summary = ?,
                    execution_time_seconds = ?
                WHERE cron_id = ?
            ");
            
            $stmt->execute([
                json_encode($result, JSON_UNESCAPED_UNICODE),
                json_encode($result['monthly_summary'], JSON_UNESCAPED_UNICODE),
                $result['scan_result']['execution_time_seconds'] ?? 0,
                $this->cronId
            ]);
            
        } catch (Throwable $e) {
            Logger::error('فشل في تسجيل اكتمال Cron', ['error' => $e->getMessage()]);
        }
    }
    
    private function recordCronError(Throwable $e): void {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE cron_logs 
                SET status = 'failed',
                    completed_at = NOW(),
                    error_message = ?,
                    error_details = ?
                WHERE cron_id = ?
            ");
            
            $stmt->execute([
                $e->getMessage(),
                json_encode([
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString()
                ], JSON_UNESCAPED_UNICODE),
                $this->cronId
            ]);
            
        } catch (Throwable $e2) {
            Logger::error('فشل في تسجيل خطأ Cron', ['error' => $e2->getMessage()]);
        }
    }
    
    private function logCronStart(): void {
        Logger::info('بدء تشغيل نظام Cron الشهري', [
            'cron_id' => $this->cronId,
            'config_loaded' => !empty($this->config),
            'lock_file' => $this->lockFile
        ]);
    }
    
    private function logCronSuccess(array $result): void {
        Logger::info('اكتمل تشغيل Cron الشهري بنجاح', [
            'cron_id' => $this->cronId,
            'total_properties' => $result['monthly_summary']['total_properties_found'],
            'execution_time' => $result['monthly_summary']['execution_time_minutes'] . ' دقيقة',
            'quality_score' => $result['data_quality_report']['overall_score']
        ]);
    }
    
    private function logCronError(Throwable $e): void {
        Logger::error('فشل تشغيل Cron الشهري', [
            'cron_id' => $this->cronId,
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
    }
    
    private function sendErrorNotification(Throwable $e): void {
        try {
            if ($this->config['cron_notification_enabled']) {
                $this->notificationManager->sendCronErrorAlert($this->cronId, $e);
            }
        } catch (Throwable $notificationError) {
            Logger::error('فشل في إرسال تنبيه الخطأ', [
                'original_error' => $e->getMessage(),
                'notification_error' => $notificationError->getMessage()
            ]);
        }
    }
}

// تشغيل النظام إذا تم استدعاؤه مباشرة
if (basename(__FILE__) === basename($_SERVER['SCRIPT_NAME'])) {
    try {
        $monthlySystem = new MonthlyScrapingSystem();
        $result = $monthlySystem->runMonthlyScraping();
        
        echo "تم تشغيل المسح الشهري بنجاح\n";
        echo "معرف المهمة: " . $result['cron_id'] . "\n";
        echo "إجمالي العقارات: " . ($result['monthly_summary']['total_properties_found'] ?? 0) . "\n";
        echo "وقت التنفيذ: " . ($result['monthly_summary']['execution_time_minutes'] ?? 0) . " دقيقة\n";
        
        exit(0);
        
    } catch (Throwable $e) {
        echo "خطأ في تشغيل المسح الشهري: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>