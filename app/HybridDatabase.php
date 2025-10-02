<?php
/**
 * قاعدة البيانات الهجينة للعقارات
 * HybridDatabase.php
 * 
 * @package ChatBot Real Estate System
 * @version 3.0
 * @author Development Team
 * @description دمج البيانات الخام مع قاعدة المعرفة وإثراء البيانات للشات بوت
 */

namespace ChatBot;

use PDO;
use Exception;

class HybridDatabase
{
    private PDO $pdo;
    private Logger $logger;
    private SourceProtection $sourceProtection;
    private array $config;
    
    // معايير الجودة والتصنيف
    private const QUALITY_THRESHOLDS = [
        'excellent' => 0.9,
        'good' => 0.7,
        'fair' => 0.5,
        'poor' => 0.3
    ];
    
    private const PRICE_RANGES = [
        'budget' => [0, 2000000],           // أقل من 2 مليون
        'mid_range' => [2000000, 5000000],  // 2-5 مليون  
        'luxury' => [5000000, 15000000],    // 5-15 مليون
        'ultra_luxury' => [15000000, PHP_INT_MAX] // أكثر من 15 مليون
    ];
    
    private const AREA_CATEGORIES = [
        'small' => [0, 100],      // أقل من 100 متر
        'medium' => [100, 200],   // 100-200 متر
        'large' => [200, 400],    // 200-400 متر
        'extra_large' => [400, PHP_INT_MAX] // أكثر من 400 متر
    ];

    public function __construct(PDO $pdo, Logger $logger, SourceProtection $sourceProtection, array $config = [])
    {
        $this->pdo = $pdo;
        $this->logger = $logger;
        $this->sourceProtection = $sourceProtection;
        $this->config = array_merge([
            'enable_ai_enrichment' => true,
            'auto_categorization' => true,
            'duplicate_threshold' => 0.85,
            'enable_search_optimization' => true,
            'enable_popularity_tracking' => true,
            'max_similar_properties' => 50
        ], $config);
    }

    /**
     * دمج البيانات الخام مع قاعدة المعرفة
     */
    public function processAndEnrichData(string $source = null): array
    {
        $this->logger->info('بدء عملية دمج وإثراء البيانات', [
            'source' => $source,
            'timestamp' => date('Y-m-d H:i:s')
        ]);

        $results = [
            'total_processed' => 0,
            'enriched_properties' => 0,
            'duplicates_merged' => 0,
            'search_entries_created' => 0,
            'categories_assigned' => 0,
            'quality_scores_calculated' => 0,
            'keywords_generated' => 0,
            'processing_errors' => 0,
            'execution_time' => microtime(true)
        ];

        try {
            $this->pdo->beginTransaction();
            
            // استخراج البيانات الخام غير المعالجة
            $rawProperties = $this->getRawPropertiesForProcessing($source);
            $results['total_processed'] = count($rawProperties);
            
            foreach ($rawProperties as $property) {
                try {
                    // تنظيف وتحسين البيانات
                    $cleanedData = $this->cleanAndNormalizeProperty($property);
                    
                    // البحث عن المكررات
                    $duplicates = $this->findDuplicateProperties($cleanedData);
                    
                    if (!empty($duplicates)) {
                        $this->mergeDuplicateProperties($cleanedData, $duplicates);
                        $results['duplicates_merged']++;
                    }
                    
                    // إثراء البيانات
                    $enrichedData = $this->enrichPropertyData($cleanedData);
                    $results['enriched_properties']++;
                    
                    // إنشاء مدخل قاعدة المعرفة
                    $knowledgeEntry = $this->createKnowledgeEntry($enrichedData);
                    if ($knowledgeEntry) {
                        $results['search_entries_created']++;
                    }
                    
                    // تصنيف وتقييم الجودة
                    $this->categorizeAndScore($enrichedData);
                    $results['categories_assigned']++;
                    $results['quality_scores_calculated']++;
                    
                    // توليد كلمات مفتاحية
                    $keywords = $this->generateSearchKeywords($enrichedData);
                    if (!empty($keywords)) {
                        $results['keywords_generated']++;
                    }
                    
                    // تحديث البيانات في قاعدة البيانات
                    $this->updateProcessedProperty($property['id'], $enrichedData, $knowledgeEntry, $keywords);
                    
                } catch (Exception $e) {
                    $results['processing_errors']++;
                    $this->logger->error('خطأ في معالجة عقار', [
                        'property_id' => $property['id'],
                        'url' => $property['url'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
            
            // تحسين الفهارس والبحث
            if ($this->config['enable_search_optimization']) {
                $this->optimizeSearchIndexes();
            }
            
            $this->pdo->commit();
            
            $results['execution_time'] = microtime(true) - $results['execution_time'];
            
            $this->logger->info('انتهت عملية دمج البيانات بنجاح', $results);
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            $this->logger->error('فشل في عملية دمج البيانات', [
                'error' => $e->getMessage(),
                'source' => $source
            ]);
            throw $e;
        }

        return $results;
    }

    /**
     * استخراج البيانات الخام غير المعالجة
     */
    private function getRawPropertiesForProcessing(string $source = null): array
    {
        $whereClause = '';
        $params = [];
        
        if ($source) {
            $whereClause = 'WHERE r.source = ?';
            $params[] = $source;
        }
        
        $sql = "
            SELECT r.id, r.url, r.source, r.payload, r.created_at, r.last_updated,
                   ck.id as knowledge_id, ck.last_accessed, ck.search_count
            FROM raw_items r
            LEFT JOIN chatbot_knowledge ck ON ck.property_id = r.id
            {$whereClause}
            ORDER BY r.last_updated DESC
        ";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        
        $properties = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $row['payload'] = json_decode($row['payload'], true);
            $properties[] = $row;
        }
        
        return $properties;
    }

    /**
     * تنظيف وتطبيع بيانات العقار
     */
    private function cleanAndNormalizeProperty(array $property): array
    {
        $payload = $property['payload'];
        
        // تنظيف البيانات الأساسية
        $cleaned = [
            'id' => $property['id'],
            'url' => $property['url'],
            'source' => $property['source'],
            'title' => $this->cleanText($payload['title'] ?? ''),
            'description' => $this->cleanText($payload['description'] ?? ''),
            'price' => $this->normalizePrice($payload['price'] ?? ''),
            'area' => $this->normalizeArea($payload['area'] ?? ''),
            'rooms' => $this->normalizeRooms($payload['rooms'] ?? ''),
            'bedrooms' => $this->normalizeRooms($payload['bedrooms'] ?? ''),
            'bathrooms' => $this->normalizeRooms($payload['bathrooms'] ?? ''),
            'location' => $this->cleanText($payload['location'] ?? ''),
            'developer' => $this->cleanText($payload['developer'] ?? ''),
            'compound' => $this->cleanText($payload['compound'] ?? ''),
            'features' => $this->normalizeFeatures($payload['features'] ?? []),
            'images' => $this->normalizeImages($payload['images'] ?? []),
            'created_at' => $property['created_at'],
            'last_updated' => $property['last_updated']
        ];
        
        // إضافة بيانات محسوبة
        $cleaned['price_per_meter'] = $this->calculatePricePerMeter($cleaned['price'], $cleaned['area']);
        $cleaned['property_type'] = $this->detectPropertyType($cleaned);
        $cleaned['location_zone'] = $this->extractLocationZone($cleaned['location']);
        
        return $cleaned;
    }

    /**
     * البحث عن العقارات المكررة
     */
    private function findDuplicateProperties(array $property): array
    {
        // البحث بالـ URL أولاً
        $stmt = $this->pdo->prepare("
            SELECT id, url, payload 
            FROM raw_items 
            WHERE url = ? AND id != ? AND source = ?
        ");
        $stmt->execute([$property['url'], $property['id'], $property['source']]);
        $urlDuplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // البحث بالمحتوى المشابه
        $contentDuplicates = $this->findSimilarPropertiesByContent($property);
        
        // دمج النتائج وإزالة المكررات
        $allDuplicates = array_merge($urlDuplicates, $contentDuplicates);
        $uniqueDuplicates = [];
        
        foreach ($allDuplicates as $duplicate) {
            $uniqueDuplicates[$duplicate['id']] = $duplicate;
        }
        
        unset($uniqueDuplicates[$property['id']]); // إزالة العقار نفسه
        
        return array_values($uniqueDuplicates);
    }

    /**
     * البحث عن العقارات المشابهة بالمحتوى
     */
    private function findSimilarPropertiesByContent(array $property): array
    {
        $similar = [];
        
        // البحث بالسعر والمساحة المتشابهة
        if ($property['price'] && $property['area']) {
            $priceRange = $property['price'] * 0.05; // 5% تساهل في السعر
            $areaRange = $property['area'] * 0.1; // 10% تساهل في المساحة
            
            $stmt = $this->pdo->prepare("
                SELECT r.id, r.url, r.payload
                FROM raw_items r
                WHERE r.id != ? 
                AND r.source = ?
                AND JSON_EXTRACT(r.payload, '$.price') BETWEEN ? AND ?
                AND JSON_EXTRACT(r.payload, '$.area') BETWEEN ? AND ?
                AND JSON_EXTRACT(r.payload, '$.location') = ?
                LIMIT 10
            ");
            
            $stmt->execute([
                $property['id'],
                $property['source'],
                $property['price'] - $priceRange,
                $property['price'] + $priceRange,
                $property['area'] - $areaRange,
                $property['area'] + $areaRange,
                $property['location']
            ]);
            
            $similar = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $similar;
    }

    /**
     * دمج العقارات المكررة
     */
    private function mergeDuplicateProperties(array $mainProperty, array $duplicates): void
    {
        foreach ($duplicates as $duplicate) {
            $duplicatePayload = json_decode($duplicate['payload'], true);
            
            // نقل البيانات المفيدة من المكرر
            $mainProperty = $this->mergeBeneficialData($mainProperty, $duplicatePayload);
            
            // نقل التاريخ إلى جدول التاريخ
            $this->moveToHistory($duplicate['id'], $duplicate);
            
            // حذف المكرر
            $stmt = $this->pdo->prepare("DELETE FROM raw_items WHERE id = ?");
            $stmt->execute([$duplicate['id']]);
            
            $this->logger->info('تم دمج عقار مكرر', [
                'main_property_id' => $mainProperty['id'],
                'duplicate_id' => $duplicate['id'],
                'url' => $duplicate['url']
            ]);
        }
    }

    /**
     * إثراء بيانات العقار
     */
    private function enrichPropertyData(array $property): array
    {
        // إضافة التصنيفات
        $property['price_range'] = $this->categorizePriceRange($property['price']);
        $property['area_category'] = $this->categorizeAreaSize($property['area']);
        
        // حساب نقاط الجودة
        $property['quality_score'] = $this->calculateQualityScore($property);
        
        // إضافة معلومات الموقع المحسنة
        $property['location_analysis'] = $this->analyzeLocation($property['location']);
        
        // إضافة تقييم الاستثمار
        $property['investment_score'] = $this->calculateInvestmentScore($property);
        
        // إضافة المرافق والخدمات القريبة
        $property['nearby_amenities'] = $this->identifyNearbyAmenities($property['location']);
        
        // تحسين الوصف
        $property['enhanced_description'] = $this->enhanceDescription($property);
        
        return $property;
    }

    /**
     * إنشاء مدخل قاعدة المعرفة
     */
    private function createKnowledgeEntry(array $property): ?array
    {
        // إنشاء المحتوى القابل للبحث
        $searchableContent = $this->generateSearchableContent($property);
        
        // توليد الحقائق السريعة
        $quickFacts = $this->generateQuickFacts($property);
        
        // إنشاء الملخص
        $summary = $this->generatePropertySummary($property);
        
        $knowledgeEntry = [
            'property_id' => $property['id'],
            'searchable_content' => $searchableContent,
            'quick_facts' => json_encode($quickFacts, JSON_UNESCAPED_UNICODE),
            'property_summary' => $summary,
            'property_type' => $property['property_type'],
            'price_range' => $property['price_range'],
            'area_category' => $property['area_category'],
            'location_zone' => $property['location_zone'],
            'popularity_score' => 0.00
        ];
        
        // إدراج أو تحديث قاعدة المعرفة
        $stmt = $this->pdo->prepare("
            INSERT INTO chatbot_knowledge 
            (property_id, searchable_content, keywords, quick_facts, property_summary, 
             property_type, price_range, area_category, location_zone, popularity_score)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                searchable_content = VALUES(searchable_content),
                keywords = VALUES(keywords),
                quick_facts = VALUES(quick_facts),
                property_summary = VALUES(property_summary),
                property_type = VALUES(property_type),
                price_range = VALUES(price_range),
                area_category = VALUES(area_category),
                location_zone = VALUES(location_zone),
                updated_at = NOW()
        ");
        
        $keywords = $this->generateSearchKeywords($property);
        
        $stmt->execute([
            $knowledgeEntry['property_id'],
            $knowledgeEntry['searchable_content'],
            implode(', ', $keywords),
            $knowledgeEntry['quick_facts'],
            $knowledgeEntry['property_summary'],
            $knowledgeEntry['property_type'],
            $knowledgeEntry['price_range'],
            $knowledgeEntry['area_category'],
            $knowledgeEntry['location_zone'],
            $knowledgeEntry['popularity_score']
        ]);
        
        return $knowledgeEntry;
    }

    /**
     * البحث الذكي في قاعدة المعرفة
     */
    public function smartSearch(string $query, array $filters = [], int $limit = 20): array
    {
        $this->logger->info('بدء البحث الذكي', [
            'query' => $query,
            'filters' => $filters,
            'limit' => $limit
        ]);

        // تنظيف وتحليل الاستعلام
        $cleanQuery = $this->analyzeSearchQuery($query);
        
        // بناء استعلام البحث
        $searchSql = $this->buildSearchQuery($cleanQuery, $filters);
        
        $stmt = $this->pdo->prepare($searchSql['sql']);
        $stmt->execute($searchSql['params']);
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // تحسين النتائج وترتيبها
        $enhancedResults = $this->enhanceSearchResults($results, $cleanQuery);
        
        // تحديث إحصائيات البحث
        $this->updateSearchStatistics($cleanQuery, count($enhancedResults));
        
        return array_slice($enhancedResults, 0, $limit);
    }

    /**
     * دوال مساعدة للتنظيف والمعالجة
     */
    
    private function cleanText(string $text): string
    {
        $text = trim($text);
        $text = preg_replace('/\s+/', ' ', $text);
        return $this->sourceProtection->cleanResponse($text);
    }

    private function normalizePrice($price): ?float
    {
        if (empty($price)) return null;
        
        $cleaned = preg_replace('/[^\d.,]/', '', (string)$price);
        $cleaned = str_replace(',', '', $cleaned);
        
        return is_numeric($cleaned) ? (float)$cleaned : null;
    }

    private function normalizeArea($area): ?float
    {
        if (empty($area)) return null;
        
        $cleaned = preg_replace('/[^\d.,]/', '', (string)$area);
        $cleaned = str_replace(',', '', $cleaned);
        
        return is_numeric($cleaned) ? (float)$cleaned : null;
    }

    private function normalizeRooms($rooms): ?int
    {
        if (empty($rooms)) return null;
        
        $cleaned = preg_replace('/[^\d]/', '', (string)$rooms);
        
        return is_numeric($cleaned) ? (int)$cleaned : null;
    }

    private function normalizeFeatures($features): array
    {
        if (!is_array($features)) {
            $features = explode(',', (string)$features);
        }
        
        return array_map(function($feature) {
            return $this->cleanText($feature);
        }, array_filter($features));
    }

    private function normalizeImages($images): array
    {
        if (!is_array($images)) {
            return [];
        }
        
        return array_filter($images, function($image) {
            return filter_var($image, FILTER_VALIDATE_URL);
        });
    }

    private function calculatePricePerMeter(?float $price, ?float $area): ?float
    {
        if (!$price || !$area || $area <= 0) return null;
        
        return round($price / $area, 2);
    }

    private function detectPropertyType(array $property): string
    {
        $title = strtolower($property['title']);
        $description = strtolower($property['description']);
        
        $text = $title . ' ' . $description;
        
        if (strpos($text, 'ڤيلا') !== false || strpos($text, 'villa') !== false) {
            return 'villa';
        } elseif (strpos($text, 'دوبلكس') !== false || strpos($text, 'duplex') !== false) {
            return 'duplex';
        } elseif (strpos($text, 'تاون هاوس') !== false || strpos($text, 'townhouse') !== false) {
            return 'townhouse';
        } elseif (strpos($text, 'ستوديو') !== false || strpos($text, 'studio') !== false) {
            return 'studio';
        } elseif (strpos($text, 'كمبوند') !== false || strpos($text, 'compound') !== false) {
            return 'compound';
        }
        
        return 'apartment';
    }

    private function extractLocationZone(string $location): ?string
    {
        $location = strtolower($location);
        
        // مناطق القاهرة الجديدة
        $zones = [
            'new_cairo' => ['القاهرة الجديدة', 'new cairo', 'التجمع', 'المقطم'],
            'october' => ['اكتوبر', 'october', '6 اكتوبر', 'الشيخ زايد'],
            'nasr_city' => ['مدينة نصر', 'nasr city', 'النزهة'],
            'heliopolis' => ['مصر الجديدة', 'heliopolis', 'الكوربة'],
            'zamalek' => ['الزمالك', 'zamalek'],
            'downtown' => ['وسط البلد', 'downtown'],
            'giza' => ['الجيزة', 'giza', 'المهندسين', 'الدقي']
        ];
        
        foreach ($zones as $zone => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($location, $keyword) !== false) {
                    return $zone;
                }
            }
        }
        
        return null;
    }

    private function categorizePriceRange(?float $price): string
    {
        if (!$price) return 'budget';
        
        foreach (self::PRICE_RANGES as $range => $limits) {
            if ($price >= $limits[0] && $price < $limits[1]) {
                return $range;
            }
        }
        
        return 'budget';
    }

    private function categorizeAreaSize(?float $area): string
    {
        if (!$area) return 'small';
        
        foreach (self::AREA_CATEGORIES as $category => $limits) {
            if ($area >= $limits[0] && $area < $limits[1]) {
                return $category;
            }
        }
        
        return 'small';
    }

    private function calculateQualityScore(array $property): float
    {
        $score = 0;
        $maxScore = 0;
        
        // عدد الصور (20%)
        $imageCount = count($property['images']);
        $imageScore = min($imageCount / 10, 1); // حتى 10 صور
        $score += $imageScore * 0.2;
        $maxScore += 0.2;
        
        // جودة الوصف (30%)
        $descLength = strlen($property['description']);
        $descScore = min($descLength / 500, 1); // حتى 500 حرف
        $score += $descScore * 0.3;
        $maxScore += 0.3;
        
        // اكتمال البيانات (25%)
        $completeness = 0;
        $fields = ['price', 'area', 'rooms', 'location', 'developer'];
        foreach ($fields as $field) {
            if (!empty($property[$field])) $completeness++;
        }
        $score += ($completeness / count($fields)) * 0.25;
        $maxScore += 0.25;
        
        // المرافق والخصائص (15%)
        $featuresScore = min(count($property['features']) / 5, 1);
        $score += $featuresScore * 0.15;
        $maxScore += 0.15;
        
        // حداثة البيانات (10%)
        $daysSinceUpdate = (time() - strtotime($property['last_updated'])) / (24 * 3600);
        $freshnessScore = max(0, 1 - ($daysSinceUpdate / 30)); // تقل مع الوقت
        $score += $freshnessScore * 0.1;
        $maxScore += 0.1;
        
        return round($score / $maxScore, 2);
    }

    private function generateSearchableContent(array $property): string
    {
        $content = [];
        
        $content[] = $property['title'];
        $content[] = $property['description'];
        $content[] = $property['location'];
        $content[] = $property['developer'];
        $content[] = $property['compound'];
        
        if ($property['price']) {
            $content[] = 'سعر ' . number_format($property['price']) . ' جنيه';
        }
        
        if ($property['area']) {
            $content[] = 'مساحة ' . $property['area'] . ' متر مربع';
        }
        
        if ($property['rooms']) {
            $content[] = $property['rooms'] . ' غرف';
        }
        
        $content = array_merge($content, $property['features']);
        
        return implode(' ', array_filter($content));
    }

    private function generateQuickFacts(array $property): array
    {
        $facts = [];
        
        if ($property['price']) {
            $facts['price'] = number_format($property['price']) . ' جنيه';
        }
        
        if ($property['area']) {
            $facts['area'] = $property['area'] . ' م²';
        }
        
        if ($property['price_per_meter']) {
            $facts['price_per_meter'] = number_format($property['price_per_meter']) . ' جنيه/م²';
        }
        
        if ($property['rooms']) {
            $facts['rooms'] = $property['rooms'] . ' غرف';
        }
        
        if ($property['bedrooms']) {
            $facts['bedrooms'] = $property['bedrooms'] . ' غرف نوم';
        }
        
        if ($property['bathrooms']) {
            $facts['bathrooms'] = $property['bathrooms'] . ' حمام';
        }
        
        $facts['type'] = $property['property_type'];
        $facts['location'] = $property['location'];
        
        if ($property['developer']) {
            $facts['developer'] = $property['developer'];
        }
        
        return $facts;
    }

    private function generatePropertySummary(array $property): string
    {
        $parts = [];
        
        $parts[] = $property['property_type'];
        
        if ($property['area']) {
            $parts[] = $property['area'] . ' م²';
        }
        
        if ($property['rooms']) {
            $parts[] = $property['rooms'] . ' غرف';
        }
        
        $parts[] = 'في ' . $property['location'];
        
        if ($property['price']) {
            $parts[] = 'بسعر ' . number_format($property['price']) . ' جنيه';
        }
        
        if ($property['developer']) {
            $parts[] = 'من ' . $property['developer'];
        }
        
        return implode(' ', $parts);
    }

    private function generateSearchKeywords(array $property): array
    {
        $keywords = [];
        
        // كلمات من العنوان والوصف
        $text = $property['title'] . ' ' . $property['description'];
        $words = preg_split('/\s+/', $text);
        
        foreach ($words as $word) {
            $word = trim($word, '.,!?؛،');
            if (strlen($word) > 2) {
                $keywords[] = $word;
            }
        }
        
        // كلمات متخصصة
        $keywords[] = $property['property_type'];
        $keywords[] = $property['location'];
        $keywords[] = $property['price_range'];
        $keywords[] = $property['area_category'];
        
        if ($property['developer']) {
            $keywords[] = $property['developer'];
        }
        
        if ($property['compound']) {
            $keywords[] = $property['compound'];
        }
        
        // إزالة المكررات وترتيب
        return array_unique(array_filter($keywords));
    }

    private function updateProcessedProperty(int $propertyId, array $enrichedData, ?array $knowledgeEntry, array $keywords): void
    {
        // تحديث البيانات في raw_items
        $stmt = $this->pdo->prepare("
            UPDATE raw_items 
            SET payload = ?, processed_at = NOW() 
            WHERE id = ?
        ");
        
        $stmt->execute([
            json_encode($enrichedData, JSON_UNESCAPED_UNICODE),
            $propertyId
        ]);
    }

    private function optimizeSearchIndexes(): void
    {
        // إعادة بناء الفهارس النصية
        $this->pdo->exec("OPTIMIZE TABLE chatbot_knowledge");
        $this->pdo->exec("ANALYZE TABLE chatbot_knowledge");
        
        $this->logger->info('تم تحسين فهارس البحث');
    }

    /**
     * إحصائيات قاعدة البيانات الهجينة
     */
    public function getDatabaseStatistics(): array
    {
        $stats = [];
        
        // إحصائيات عامة
        $stmt = $this->pdo->query("
            SELECT 
                COUNT(*) as total_properties,
                COUNT(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as new_today,
                COUNT(CASE WHEN last_updated > DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as updated_week,
                AVG(JSON_LENGTH(payload)) as avg_data_richness
            FROM raw_items
        ");
        $stats['general'] = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // إحصائيات قاعدة المعرفة
        $stmt = $this->pdo->query("
            SELECT 
                COUNT(*) as knowledge_entries,
                AVG(popularity_score) as avg_popularity,
                COUNT(CASE WHEN search_count > 0 THEN 1 END) as searched_properties,
                COUNT(CASE WHEN last_accessed > DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as active_week
            FROM chatbot_knowledge
        ");
        $stats['knowledge'] = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // توزيع الأسعار
        $stmt = $this->pdo->query("
            SELECT 
                price_range,
                COUNT(*) as count,
                ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM chatbot_knowledge), 2) as percentage
            FROM chatbot_knowledge 
            GROUP BY price_range
        ");
        $stats['price_distribution'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    }
}