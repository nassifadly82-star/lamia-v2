<?php
declare(strict_types=1);

require_once __DIR__ . '/adapters/JiranAdapter.php';
require_once __DIR__ . '/adapters/NawyAdapter.php';
require_once __DIR__ . '/adapters/AqarmapAdapter.php';
require_once __DIR__ . '/SourceProtection.php';
require_once __DIR__ . '/ComparisonEngine.php';
require_once __DIR__ . '/HybridDatabase.php';

class EnhancedScraperCore {
    private $pdo;
    private $adapters;
    private $sourceProtection;
    private $comparisonEngine;
    private $hybridDatabase;
    private $globalRateLimiter;
    private $config;
    private $taskId;
    
    public function __construct(PDO $pdo, ?string $taskId = null) {
        $this->pdo = $pdo;
        $this->taskId = $taskId ?: $this->generateTaskId();
        
        // تهيئة المحولات
        $this->adapters = [
            'jiran' => new JiranAdapter(),
            'nawy' => new NawyAdapter(),
            'aqarmap' => new AqarmapAdapter()
        ];
        
        // تهيئة الأنظمة المساعدة
        $this->sourceProtection = new SourceProtection('global');
        $this->comparisonEngine = new ComparisonEngine($pdo);
        $this->hybridDatabase = new HybridDatabase($pdo);
        $this->globalRateLimiter = new RateLimiter('global', 20, 300); // 20 طلب كل 5 دقائق
        
        // تحميل الإعدادات
        $this->config = $this->loadConfiguration();
        
        Logger::info('تم تهيئة نظام المسح المحسن', [
            'task_id' => $this->taskId,
            'adapters_count' => count($this->adapters),
            'config_loaded' => !empty($this->config)
        ]);
    }
    
    /**
     * تشغيل المسح الشامل مع الحماية والمقارنة
     */
    public function runComprehensiveScan(array $scanConfig = []): array {
        $startTime = microtime(true);
        $this->logScanStart($scanConfig);
        
        try {
            // التحقق من الصلاحيات
            $this->validateScanPermissions();
            
            // إعداد المسح
            $scanParameters = $this->prepareScanParameters($scanConfig);
            
            // تنفيذ المسح
            $results = $this->executeScan($scanParameters);
            
            // معالجة النتائج
            $processedResults = $this->processResults($results);
            
            // المقارنة والتحديث
            $comparisonResults = $this->performComparison($processedResults);
            
            // حفظ في قاعدة البيانات الهجينة
            $saveResults = $this->saveToHybridDatabase($processedResults, $comparisonResults);
            
            // إنتاج التقرير النهائي
            $finalReport = $this->generateFinalReport($processedResults, $comparisonResults, $saveResults, $startTime);
            
            $this->logScanCompletion($finalReport);
            
            return $finalReport;
            
        } catch (Throwable $e) {
            $this->logScanError($e, microtime(true) - $startTime);
            throw $e;
        }
    }
    
    /**
     * تحميل الإعدادات
     */
    private function loadConfiguration(): array {
        try {
            $stmt = $this->pdo->query("
                SELECT config_key, config_value, config_type 
                FROM system_config 
                WHERE is_active = 1
            ");
            
            $config = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $value = $row['config_value'];
                
                // تحويل القيم حسب النوع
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
                    // 'string' يبقى كما هو
                }
                
                $config[$row['config_key']] = $value;
            }
            
            return $config;
            
        } catch (Throwable $e) {
            Logger::error('فشل في تحميل الإعدادات', ['error' => $e->getMessage()]);
            return $this->getDefaultConfiguration();
        }
    }
    
    /**
     * الإعدادات الافتراضية
     */
    private function getDefaultConfiguration(): array {
        return [
            'max_properties_per_source' => 500,
            'max_scan_duration_minutes' => 30,
            'enable_comparison' => true,
            'enable_deduplication' => true,
            'min_price_threshold' => 100000,
            'max_price_threshold' => 50000000,
            'enable_source_protection' => true,
            'backup_raw_data' => true,
            'enable_hybrid_database' => true,
            'scan_delay_seconds' => 2,
            'max_errors_per_source' => 5,
            'enable_detailed_logging' => true
        ];
    }
    
    /**
     * التحقق من صلاحيات المسح
     */
    private function validateScanPermissions(): void {
        // التحقق من الصلاحيات العامة
        $this->sourceProtection->validateAccess();
        
        // التحقق من حدود النظام
        $this->globalRateLimiter->checkLimit();
        
        // التحقق من مساحة التخزين
        $this->validateStorageSpace();
        
        // التحقق من الذاكرة المتاحة
        $this->validateMemoryAvailable();
        
        Logger::info('تم التحقق من جميع الصلاحيات بنجاح', ['task_id' => $this->taskId]);
    }
    
    /**
     * التحقق من مساحة التخزين
     */
    private function validateStorageSpace(): void {
        $freeSpace = disk_free_space(__DIR__);
        $requiredSpace = 100 * 1024 * 1024; // 100 MB
        
        if ($freeSpace < $requiredSpace) {
            throw new Exception("مساحة التخزين غير كافية. المطلوب: " . ($requiredSpace / 1024 / 1024) . " MB");
        }
    }
    
    /**
     * التحقق من الذاكرة المتاحة
     */
    private function validateMemoryAvailable(): void {
        $memoryLimit = ini_get('memory_limit');
        $memoryUsage = memory_get_usage(true);
        
        // تحويل memory_limit إلى bytes
        $limitBytes = $this->convertToBytes($memoryLimit);
        $availableMemory = $limitBytes - $memoryUsage;
        $requiredMemory = 50 * 1024 * 1024; // 50 MB
        
        if ($availableMemory < $requiredMemory) {
            throw new Exception("الذاكرة المتاحة غير كافية. المطلوب: " . ($requiredMemory / 1024 / 1024) . " MB");
        }
    }
    
    /**
     * تحويل memory_limit إلى bytes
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
    
    /**
     * إعداد معاملات المسح
     */
    private function prepareScanParameters(array $scanConfig): array {
        $defaultParameters = [
            'cities' => ['cairo', 'giza', 'alexandria', 'new_cairo'],
            'property_types' => ['apartment', 'villa', 'duplex'],
            'purposes' => ['sale', 'rent'],
            'max_properties_per_combination' => 100,
            'enable_parallel_processing' => false,
            'sources' => ['jiran', 'nawy', 'aqarmap'],
            'price_ranges' => [
                ['min' => 500000, 'max' => 2000000],
                ['min' => 2000000, 'max' => 5000000],
                ['min' => 5000000, 'max' => null]
            ]
        ];
        
        $parameters = array_merge($defaultParameters, $scanConfig);
        
        // تطبيق حدود الإعدادات
        if (isset($this->config['max_properties_per_source'])) {
            $parameters['max_properties_per_combination'] = min(
                $parameters['max_properties_per_combination'],
                $this->config['max_properties_per_source']
            );
        }
        
        Logger::info('تم إعداد معاملات المسح', [
            'task_id' => $this->taskId,
            'parameters' => $parameters
        ]);
        
        return $parameters;
    }
    
    /**
     * تنفيذ المسح
     */
    private function executeScan(array $parameters): array {
        $allResults = [];
        $scanStats = [
            'total_combinations' => 0,
            'successful_scans' => 0,
            'failed_scans' => 0,
            'total_properties' => 0,
            'errors' => []
        ];
        
        $startTime = time();
        $maxDuration = ($this->config['max_scan_duration_minutes'] ?? 30) * 60;
        
        foreach ($parameters['sources'] as $source) {
            if (!isset($this->adapters[$source])) {
                Logger::warning("المحول غير متوفر: $source");
                continue;
            }
            
            $adapter = $this->adapters[$source];
            $sourceResults = [];
            $sourceErrors = 0;
            $maxSourceErrors = $this->config['max_errors_per_source'] ?? 5;
            
            foreach ($parameters['cities'] as $city) {
                foreach ($parameters['property_types'] as $propertyType) {
                    foreach ($parameters['purposes'] as $purpose) {
                        foreach ($parameters['price_ranges'] as $priceRange) {
                            // التحقق من الوقت المتبقي
                            if (time() - $startTime > $maxDuration) {
                                Logger::warning('تم تجاوز الحد الزمني للمسح');
                                break 4;
                            }
                            
                            // التحقق من حد الأخطاء
                            if ($sourceErrors >= $maxSourceErrors) {
                                Logger::warning("تجاوز حد الأخطاء للمصدر: $source");
                                break 3;
                            }
                            
                            try {
                                $combinationResults = $this->scanSingleCombination(
                                    $adapter,
                                    $source,
                                    $city,
                                    $propertyType,
                                    $purpose,
                                    $priceRange,
                                    $parameters
                                );
                                
                                $sourceResults = array_merge($sourceResults, $combinationResults);
                                $scanStats['successful_scans']++;
                                $scanStats['total_properties'] += count($combinationResults);
                                
                                // تأخير بين المجموعات
                                if ($this->config['scan_delay_seconds'] > 0) {
                                    sleep($this->config['scan_delay_seconds']);
                                }
                                
                            } catch (Throwable $e) {
                                $sourceErrors++;
                                $scanStats['failed_scans']++;
                                $scanStats['errors'][] = [
                                    'source' => $source,
                                    'city' => $city,
                                    'type' => $propertyType,
                                    'purpose' => $purpose,
                                    'error' => $e->getMessage()
                                ];
                                
                                Logger::error("خطأ في مسح المجموعة", [
                                    'source' => $source,
                                    'city' => $city,
                                    'type' => $propertyType,
                                    'purpose' => $purpose,
                                    'error' => $e->getMessage()
                                ]);
                            }
                            
                            $scanStats['total_combinations']++;
                        }
                    }
                }
            }
            
            $allResults[$source] = $sourceResults;
            
            Logger::info("اكتمل مسح المصدر: $source", [
                'properties_found' => count($sourceResults),
                'errors_count' => $sourceErrors
            ]);
        }
        
        Logger::info('اكتمل تنفيذ المسح', $scanStats);
        
        return [
            'results' => $allResults,
            'stats' => $scanStats
        ];
    }
    
    /**
     * مسح مجموعة واحدة
     */
    private function scanSingleCombination(
        $adapter,
        string $source,
        string $city,
        string $propertyType,
        string $purpose,
        array $priceRange,
        array $parameters
    ): array {
        $filters = [
            'city' => $city,
            'property_type' => $propertyType,
            'purpose' => $purpose,
            'min_price' => $priceRange['min'] ?? null,
            'max_price' => $priceRange['max'] ?? null
        ];
        
        Logger::info("بدء مسح المجموعة", [
            'source' => $source,
            'filters' => $filters
        ]);
        
        $results = $adapter->searchProperties($filters);
        
        // تحديد العدد الأقصى للنتائج
        $maxResults = $parameters['max_properties_per_combination'];
        if (count($results) > $maxResults) {
            $results = array_slice($results, 0, $maxResults);
        }
        
        // إضافة معلومات المسح
        foreach ($results as &$result) {
            $result['scan_combination'] = [
                'city' => $city,
                'property_type' => $propertyType,
                'purpose' => $purpose,
                'price_range' => $priceRange
            ];
            $result['task_id'] = $this->taskId;
        }
        
        return $results;
    }
    
    /**
     * معالجة النتائج
     */
    private function processResults(array $scanData): array {
        $allProperties = [];
        $processingStats = [
            'total_raw' => 0,
            'after_validation' => 0,
            'after_deduplication' => 0,
            'after_price_filter' => 0
        ];
        
        // جمع جميع العقارات
        foreach ($scanData['results'] as $source => $properties) {
            foreach ($properties as $property) {
                $property['original_source'] = $source;
                $allProperties[] = $property;
            }
        }
        
        $processingStats['total_raw'] = count($allProperties);
        
        // التحقق من صحة البيانات
        if ($this->config['enable_validation'] ?? true) {
            $allProperties = $this->validateProperties($allProperties);
            $processingStats['after_validation'] = count($allProperties);
        }
        
        // إزالة المكررات
        if ($this->config['enable_deduplication'] ?? true) {
            $allProperties = $this->deduplicateProperties($allProperties);
            $processingStats['after_deduplication'] = count($allProperties);
        }
        
        // تصفية الأسعار
        $allProperties = $this->filterByPrice($allProperties);
        $processingStats['after_price_filter'] = count($allProperties);
        
        // إثراء البيانات
        $allProperties = $this->enrichProperties($allProperties);
        
        Logger::info('تمت معالجة النتائج', $processingStats);
        
        return [
            'properties' => $allProperties,
            'stats' => $processingStats,
            'scan_stats' => $scanData['stats']
        ];
    }
    
    /**
     * التحقق من صحة العقارات
     */
    private function validateProperties(array $properties): array {
        $validProperties = [];
        
        foreach ($properties as $property) {
            if ($this->isValidProperty($property)) {
                $validProperties[] = $property;
            } else {
                Logger::debug('عقار غير صالح تم تجاهله', [
                    'id' => $property['id'] ?? 'unknown',
                    'source' => $property['source'] ?? 'unknown'
                ]);
            }
        }
        
        return $validProperties;
    }
    
    /**
     * التحقق من صحة عقار واحد
     */
    private function isValidProperty(array $property): bool {
        // التحقق من الحقول المطلوبة
        $requiredFields = ['id', 'source', 'url', 'title'];
        foreach ($requiredFields as $field) {
            if (empty($property[$field])) {
                return false;
            }
        }
        
        // التحقق من السعر أو المساحة
        if (($property['price'] ?? 0) <= 0 && ($property['area'] ?? 0) <= 0) {
            return false;
        }
        
        // التحقق من صحة الرابط
        if (!filter_var($property['url'], FILTER_VALIDATE_URL)) {
            return false;
        }
        
        // التحقق من طول العنوان
        if (strlen($property['title']) < 10) {
            return false;
        }
        
        return true;
    }
    
    /**
     * إزالة المكررات
     */
    private function deduplicateProperties(array $properties): array {
        $uniqueProperties = [];
        $seenUrls = [];
        $seenTitles = [];
        
        foreach ($properties as $property) {
            $url = $property['url'];
            $titleHash = md5(strtolower(trim($property['title'])));
            
            // التحقق من الرابط
            if (isset($seenUrls[$url])) {
                continue;
            }
            
            // التحقق من العنوان المشابه
            $titleDuplicate = false;
            foreach ($seenTitles as $existingHash => $existingProperty) {
                if ($this->areTitlesSimilar($property['title'], $existingProperty['title'])) {
                    // الاحتفاظ بالعقار الأفضل
                    if ($this->isBetterProperty($property, $existingProperty)) {
                        unset($uniqueProperties[$existingProperty['index']]);
                        unset($seenTitles[$existingHash]);
                    } else {
                        $titleDuplicate = true;
                        break;
                    }
                }
            }
            
            if (!$titleDuplicate) {
                $property['index'] = count($uniqueProperties);
                $uniqueProperties[] = $property;
                $seenUrls[$url] = true;
                $seenTitles[$titleHash] = $property;
            }
        }
        
        return array_values($uniqueProperties);
    }
    
    /**
     * التحقق من تشابه العناوين
     */
    private function areTitlesSimilar(string $title1, string $title2): bool {
        $title1 = strtolower(trim($title1));
        $title2 = strtolower(trim($title2));
        
        // حساب نسبة التشابه
        similar_text($title1, $title2, $similarity);
        
        return $similarity > 85; // 85% تشابه
    }
    
    /**
     * تحديد العقار الأفضل
     */
    private function isBetterProperty(array $property1, array $property2): bool {
        // أولوية للعقار الذي له سعر
        if ($property1['price'] > 0 && $property2['price'] <= 0) {
            return true;
        }
        
        if ($property2['price'] > 0 && $property1['price'] <= 0) {
            return false;
        }
        
        // أولوية للعقار الذي له صورة
        if (!empty($property1['main_image']) && empty($property2['main_image'])) {
            return true;
        }
        
        if (!empty($property2['main_image']) && empty($property1['main_image'])) {
            return false;
        }
        
        // أولوية للعقار الأحدث
        $time1 = strtotime($property1['scraped_at'] ?? '');
        $time2 = strtotime($property2['scraped_at'] ?? '');
        
        return $time1 > $time2;
    }
    
    /**
     * تصفية حسب السعر
     */
    private function filterByPrice(array $properties): array {
        $minPrice = $this->config['min_price_threshold'] ?? 0;
        $maxPrice = $this->config['max_price_threshold'] ?? PHP_INT_MAX;
        
        return array_filter($properties, function($property) use ($minPrice, $maxPrice) {
            $price = $property['price'] ?? 0;
            
            if ($price <= 0) {
                return true; // الاحتفاظ بالعقارات بدون أسعار
            }
            
            return $price >= $minPrice && $price <= $maxPrice;
        });
    }
    
    /**
     * إثراء البيانات
     */
    private function enrichProperties(array $properties): array {
        foreach ($properties as &$property) {
            // إضافة تصنيف السعر
            $property['price_category'] = $this->categorizePrice($property['price'] ?? 0);
            
            // إضافة تصنيف المساحة
            $property['area_category'] = $this->categorizeArea($property['area'] ?? 0);
            
            // حساب السعر للمتر
            if ($property['price'] > 0 && $property['area'] > 0) {
                $property['price_per_sqm'] = round($property['price'] / $property['area']);
            }
            
            // إضافة تقييم الجودة
            $property['quality_score'] = $this->calculateQualityScore($property);
            
            // تطبيع الموقع
            $property['normalized_location'] = $this->normalizeLocation($property['location'] ?? '');
        }
        
        return $properties;
    }
    
    /**
     * تصنيف السعر
     */
    private function categorizePrice(int $price): string {
        if ($price <= 0) return 'unknown';
        if ($price < 1000000) return 'budget';
        if ($price < 3000000) return 'mid_range';
        if ($price < 7000000) return 'premium';
        return 'luxury';
    }
    
    /**
     * تصنيف المساحة
     */
    private function categorizeArea(int $area): string {
        if ($area <= 0) return 'unknown';
        if ($area < 100) return 'compact';
        if ($area < 200) return 'medium';
        if ($area < 350) return 'spacious';
        return 'large';
    }
    
    /**
     * حساب نقاط الجودة
     */
    private function calculateQualityScore(array $property): int {
        $score = 0;
        
        // نقاط للبيانات الأساسية
        if (!empty($property['title'])) $score += 10;
        if (!empty($property['price']) && $property['price'] > 0) $score += 20;
        if (!empty($property['area']) && $property['area'] > 0) $score += 15;
        if (!empty($property['location'])) $score += 10;
        if (!empty($property['main_image'])) $score += 15;
        
        // نقاط للبيانات المتقدمة
        if (!empty($property['rooms']) && $property['rooms'] > 0) $score += 5;
        if (!empty($property['bathrooms']) && $property['bathrooms'] > 0) $score += 5;
        if (!empty($property['property_type'])) $score += 5;
        
        // نقاط للمواصفات
        if (!empty($property['specifications']) && is_array($property['specifications'])) {
            $score += min(count($property['specifications']) * 2, 10);
        }
        
        // نقاط لجودة العنوان
        if (strlen($property['title'] ?? '') > 30) $score += 5;
        
        return min($score, 100); // الحد الأقصى 100
    }
    
    /**
     * تطبيع الموقع
     */
    private function normalizeLocation(string $location): string {
        $location = trim($location);
        $location = preg_replace('/\s+/', ' ', $location);
        
        // تطبيع أسماء المناطق المشهورة
        $replacements = [
            'القاهرة الجديدة' => 'New Cairo',
            'مدينة نصر' => 'Nasr City',
            'المعادي' => 'Maadi',
            'الزمالك' => 'Zamalek',
            'مصر الجديدة' => 'Heliopolis'
        ];
        
        foreach ($replacements as $arabic => $english) {
            $location = str_ireplace($arabic, $english, $location);
        }
        
        return $location;
    }
    
    /**
     * تنفيذ المقارنة
     */
    private function performComparison(array $processedData): array {
        if (!($this->config['enable_comparison'] ?? true)) {
            return ['enabled' => false];
        }
        
        try {
            return $this->comparisonEngine->compareWithPrevious(
                $processedData['properties'],
                $this->taskId
            );
        } catch (Throwable $e) {
            Logger::error('فشل في تنفيذ المقارنة', ['error' => $e->getMessage()]);
            return ['enabled' => true, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * حفظ في قاعدة البيانات الهجينة
     */
    private function saveToHybridDatabase(array $processedData, array $comparisonResults): array {
        if (!($this->config['enable_hybrid_database'] ?? true)) {
            return ['enabled' => false];
        }
        
        try {
            return $this->hybridDatabase->updateFromProcessedData(
                $processedData['properties'],
                $this->taskId
            );
        } catch (Throwable $e) {
            Logger::error('فشل في حفظ قاعدة البيانات الهجينة', ['error' => $e->getMessage()]);
            return ['enabled' => true, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * إنتاج التقرير النهائي
     */
    private function generateFinalReport(
        array $processedData,
        array $comparisonResults,
        array $saveResults,
        float $startTime
    ): array {
        $executionTime = microtime(true) - $startTime;
        
        $report = [
            'task_id' => $this->taskId,
            'execution_time_seconds' => round($executionTime, 2),
            'timestamp' => date('Y-m-d H:i:s'),
            'processing_stats' => $processedData['stats'],
            'scan_stats' => $processedData['scan_stats'],
            'total_properties_found' => count($processedData['properties']),
            'comparison_results' => $comparisonResults,
            'save_results' => $saveResults,
            'quality_distribution' => $this->analyzeQualityDistribution($processedData['properties']),
            'price_analysis' => $this->analyzePriceDistribution($processedData['properties']),
            'source_analysis' => $this->analyzeSourceDistribution($processedData['properties']),
            'location_analysis' => $this->analyzeLocationDistribution($processedData['properties']),
            'memory_usage' => [
                'peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'current_mb' => round(memory_get_usage(true) / 1024 / 1024, 2)
            ],
            'success' => true
        ];
        
        return $report;
    }
    
    /**
     * تحليل توزيع الجودة
     */
    private function analyzeQualityDistribution(array $properties): array {
        $distribution = ['excellent' => 0, 'good' => 0, 'fair' => 0, 'poor' => 0];
        
        foreach ($properties as $property) {
            $score = $property['quality_score'] ?? 0;
            
            if ($score >= 80) {
                $distribution['excellent']++;
            } elseif ($score >= 60) {
                $distribution['good']++;
            } elseif ($score >= 40) {
                $distribution['fair']++;
            } else {
                $distribution['poor']++;
            }
        }
        
        return $distribution;
    }
    
    /**
     * تحليل توزيع الأسعار
     */
    private function analyzePriceDistribution(array $properties): array {
        $prices = array_filter(array_column($properties, 'price'), fn($p) => $p > 0);
        
        if (empty($prices)) {
            return ['error' => 'no_prices_available'];
        }
        
        sort($prices);
        $count = count($prices);
        
        return [
            'min' => min($prices),
            'max' => max($prices),
            'average' => round(array_sum($prices) / $count),
            'median' => $count % 2 === 0 
                ? round(($prices[$count/2 - 1] + $prices[$count/2]) / 2)
                : $prices[floor($count/2)],
            'total_with_prices' => $count,
            'total_without_prices' => count($properties) - $count
        ];
    }
    
    /**
     * تحليل توزيع المصادر
     */
    private function analyzeSourceDistribution(array $properties): array {
        $distribution = [];
        
        foreach ($properties as $property) {
            $source = $property['source'] ?? 'unknown';
            $distribution[$source] = ($distribution[$source] ?? 0) + 1;
        }
        
        arsort($distribution);
        return $distribution;
    }
    
    /**
     * تحليل توزيع المواقع
     */
    private function analyzeLocationDistribution(array $properties): array {
        $distribution = [];
        
        foreach ($properties as $property) {
            $location = $property['normalized_location'] ?? 'unknown';
            $distribution[$location] = ($distribution[$location] ?? 0) + 1;
        }
        
        arsort($distribution);
        return array_slice($distribution, 0, 20, true); // أول 20 موقع
    }
    
    /**
     * Helper Methods
     */
    
    private function generateTaskId(): string {
        return 'task_' . date('Ymd_His') . '_' . substr(uniqid(), -6);
    }
    
    private function logScanStart(array $config): void {
        Logger::info('بدء المسح الشامل', [
            'task_id' => $this->taskId,
            'config' => $config,
            'adapters' => array_keys($this->adapters),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time')
        ]);
    }
    
    private function logScanCompletion(array $report): void {
        Logger::info('اكتمل المسح الشامل بنجاح', [
            'task_id' => $this->taskId,
            'execution_time' => $report['execution_time_seconds'],
            'total_properties' => $report['total_properties_found'],
            'memory_peak' => $report['memory_usage']['peak_mb'] . ' MB'
        ]);
    }
    
    private function logScanError(Throwable $e, float $executionTime): void {
        Logger::error('فشل المسح الشامل', [
            'task_id' => $this->taskId,
            'execution_time' => round($executionTime, 2),
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'memory_usage' => round(memory_get_usage(true) / 1024 / 1024, 2) . ' MB'
        ]);
    }
}
?>