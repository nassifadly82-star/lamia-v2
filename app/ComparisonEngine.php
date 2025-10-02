<?php
/**
 * نظام المقارنة الذكي للعقارات
 * ComparisonEngine.php
 * 
 * @package ChatBot Real Estate System
 * @version 3.0
 * @author Development Team
 * @description نظام مقارنة البيانات الجديدة مع القديمة وكشف التغييرات
 */

namespace ChatBot;

use PDO;
use Exception;

class ComparisonEngine
{
    private PDO $pdo;
    private Logger $logger;
    private array $config;
    
    // معايير الحساسية للتغييرات
    private const PRICE_CHANGE_THRESHOLD = 0.05; // 5% تغيير في السعر
    private const CONTENT_SIMILARITY_THRESHOLD = 0.85; // 85% تشابه في المحتوى
    private const SIGNIFICANT_CHANGES = [
        'price', 'area', 'rooms', 'bathrooms', 'title', 'description'
    ];
    
    public function __construct(PDO $pdo, Logger $logger, array $config = [])
    {
        $this->pdo = $pdo;
        $this->logger = $logger;
        $this->config = array_merge([
            'enable_detailed_comparison' => true,
            'track_price_history' => true,
            'auto_archive_duplicates' => true,
            'similarity_algorithm' => 'levenshtein'
        ], $config);
    }

    /**
     * مقارنة البيانات الجديدة مع الموجودة
     * 
     * @param array $newProperties البيانات الجديدة
     * @param string $source مصدر البيانات
     * @return array نتائج المقارنة
     */
    public function compareProperties(array $newProperties, string $source): array
    {
        $this->logger->info('بدء عملية المقارنة', [
            'source' => $source,
            'new_properties_count' => count($newProperties),
            'timestamp' => date('Y-m-d H:i:s')
        ]);

        $results = [
            'total_processed' => 0,
            'new_properties' => 0,
            'updated_properties' => 0,
            'unchanged_properties' => 0,
            'price_changes' => 0,
            'content_changes' => 0,
            'archived_properties' => 0,
            'processing_errors' => 0,
            'detailed_changes' => [],
            'execution_time' => microtime(true)
        ];

        try {
            // بدء معاملة قاعدة البيانات
            $this->pdo->beginTransaction();
            
            foreach ($newProperties as $newProperty) {
                $results['total_processed']++;
                
                try {
                    $comparisonResult = $this->compareIndividualProperty($newProperty, $source);
                    
                    // تحديث النتائج
                    $this->updateResults($results, $comparisonResult);
                    
                    // معالجة التغييرات المكتشفة
                    $this->processDetectedChanges($newProperty, $comparisonResult, $source);
                    
                } catch (Exception $e) {
                    $results['processing_errors']++;
                    $this->logger->error('خطأ في معالجة عقار', [
                        'property_url' => $newProperty['url'] ?? 'unknown',
                        'error' => $e->getMessage(),
                        'source' => $source
                    ]);
                }
            }
            
            // تأكيد المعاملة
            $this->pdo->commit();
            
            // حساب وقت التنفيذ
            $results['execution_time'] = microtime(true) - $results['execution_time'];
            
            $this->logger->info('انتهت عملية المقارنة بنجاح', $results);
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            $this->logger->error('فشل في عملية المقارنة', [
                'error' => $e->getMessage(),
                'source' => $source
            ]);
            throw $e;
        }

        return $results;
    }

    /**
     * مقارنة عقار واحد مع البيانات الموجودة
     */
    private function compareIndividualProperty(array $newProperty, string $source): array
    {
        $url = $newProperty['url'] ?? '';
        if (empty($url)) {
            throw new Exception('URL مفقود في بيانات العقار');
        }

        // البحث عن العقار في قاعدة البيانات
        $existingProperty = $this->findExistingProperty($url, $source);
        
        if (!$existingProperty) {
            return [
                'status' => 'new',
                'changes' => [],
                'property_id' => null,
                'is_significant' => true
            ];
        }

        // مقارنة مفصلة
        $changes = $this->performDetailedComparison($newProperty, $existingProperty);
        
        return [
            'status' => empty($changes) ? 'unchanged' : 'updated',
            'changes' => $changes,
            'property_id' => $existingProperty['id'],
            'is_significant' => $this->hasSignificantChanges($changes),
            'existing_property' => $existingProperty
        ];
    }

    /**
     * البحث عن العقار الموجود
     */
    private function findExistingProperty(string $url, string $source): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, url, payload, created_at, last_updated 
            FROM raw_items 
            WHERE url = ? AND source = ? 
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        
        $stmt->execute([$url, $source]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $result['payload'] = json_decode($result['payload'], true);
        }
        
        return $result ?: null;
    }

    /**
     * المقارنة المفصلة بين البيانات
     */
    private function performDetailedComparison(array $newProperty, array $existingProperty): array
    {
        $changes = [];
        $existingPayload = $existingProperty['payload'] ?? [];

        // مقارنة السعر
        $priceChanges = $this->comparePrices($newProperty, $existingPayload);
        if (!empty($priceChanges)) {
            $changes['price'] = $priceChanges;
        }

        // مقارنة المحتوى النصي
        $contentChanges = $this->compareContent($newProperty, $existingPayload);
        if (!empty($contentChanges)) {
            $changes['content'] = $contentChanges;
        }

        // مقارنة المواصفات
        $specChanges = $this->compareSpecifications($newProperty, $existingPayload);
        if (!empty($specChanges)) {
            $changes['specifications'] = $specChanges;
        }

        // مقارنة الصور
        $imageChanges = $this->compareImages($newProperty, $existingPayload);
        if (!empty($imageChanges)) {
            $changes['images'] = $imageChanges;
        }

        // مقارنة البيانات الوصفية
        $metadataChanges = $this->compareMetadata($newProperty, $existingPayload);
        if (!empty($metadataChanges)) {
            $changes['metadata'] = $metadataChanges;
        }

        return $changes;
    }

    /**
     * مقارنة الأسعار
     */
    private function comparePrices(array $newProperty, array $existingPayload): array
    {
        $changes = [];
        
        // السعر الأساسي
        $newPrice = $this->extractNumericValue($newProperty['price'] ?? '');
        $oldPrice = $this->extractNumericValue($existingPayload['price'] ?? '');
        
        if ($newPrice && $oldPrice && abs($newPrice - $oldPrice) / $oldPrice > self::PRICE_CHANGE_THRESHOLD) {
            $changes['main_price'] = [
                'old' => $oldPrice,
                'new' => $newPrice,
                'change_percent' => round((($newPrice - $oldPrice) / $oldPrice) * 100, 2),
                'change_amount' => $newPrice - $oldPrice
            ];
        }

        // أسعار أخرى (مثل سعر المتر)
        if (isset($newProperty['price_per_meter']) && isset($existingPayload['price_per_meter'])) {
            $newPricePerMeter = $this->extractNumericValue($newProperty['price_per_meter']);
            $oldPricePerMeter = $this->extractNumericValue($existingPayload['price_per_meter']);
            
            if ($newPricePerMeter && $oldPricePerMeter && 
                abs($newPricePerMeter - $oldPricePerMeter) / $oldPricePerMeter > self::PRICE_CHANGE_THRESHOLD) {
                $changes['price_per_meter'] = [
                    'old' => $oldPricePerMeter,
                    'new' => $newPricePerMeter,
                    'change_percent' => round((($newPricePerMeter - $oldPricePerMeter) / $oldPricePerMeter) * 100, 2)
                ];
            }
        }

        return $changes;
    }

    /**
     * مقارنة المحتوى النصي
     */
    private function compareContent(array $newProperty, array $existingPayload): array
    {
        $changes = [];
        
        $textFields = ['title', 'description', 'location', 'features'];
        
        foreach ($textFields as $field) {
            $newText = trim($newProperty[$field] ?? '');
            $oldText = trim($existingPayload[$field] ?? '');
            
            if (!empty($newText) && !empty($oldText)) {
                $similarity = $this->calculateTextSimilarity($newText, $oldText);
                
                if ($similarity < self::CONTENT_SIMILARITY_THRESHOLD) {
                    $changes[$field] = [
                        'old' => $oldText,
                        'new' => $newText,
                        'similarity' => $similarity,
                        'change_type' => $this->detectChangeType($newText, $oldText)
                    ];
                }
            } elseif ($newText !== $oldText) {
                $changes[$field] = [
                    'old' => $oldText,
                    'new' => $newText,
                    'change_type' => empty($oldText) ? 'added' : 'removed'
                ];
            }
        }

        return $changes;
    }

    /**
     * مقارنة المواصفات
     */
    private function compareSpecifications(array $newProperty, array $existingPayload): array
    {
        $changes = [];
        
        $specFields = ['area', 'rooms', 'bedrooms', 'bathrooms', 'floor', 'parking'];
        
        foreach ($specFields as $field) {
            $newValue = $this->normalizeSpecValue($newProperty[$field] ?? '');
            $oldValue = $this->normalizeSpecValue($existingPayload[$field] ?? '');
            
            if ($newValue !== $oldValue && !empty($newValue) && !empty($oldValue)) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }

        return $changes;
    }

    /**
     * مقارنة الصور
     */
    private function compareImages(array $newProperty, array $existingPayload): array
    {
        $changes = [];
        
        $newImages = $newProperty['images'] ?? [];
        $oldImages = $existingPayload['images'] ?? [];
        
        if (is_array($newImages) && is_array($oldImages)) {
            $addedImages = array_diff($newImages, $oldImages);
            $removedImages = array_diff($oldImages, $newImages);
            
            if (!empty($addedImages) || !empty($removedImages)) {
                $changes = [
                    'added' => array_values($addedImages),
                    'removed' => array_values($removedImages),
                    'total_old' => count($oldImages),
                    'total_new' => count($newImages)
                ];
            }
        }

        return $changes;
    }

    /**
     * مقارنة البيانات الوصفية
     */
    private function compareMetadata(array $newProperty, array $existingPayload): array
    {
        $changes = [];
        
        $metadataFields = ['developer', 'compound', 'delivery_date', 'finishing', 'view'];
        
        foreach ($metadataFields as $field) {
            $newValue = trim($newProperty[$field] ?? '');
            $oldValue = trim($existingPayload[$field] ?? '');
            
            if ($newValue !== $oldValue && (!empty($newValue) || !empty($oldValue))) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }

        return $changes;
    }

    /**
     * معالجة التغييرات المكتشفة
     */
    private function processDetectedChanges(array $newProperty, array $comparisonResult, string $source): void
    {
        if ($comparisonResult['status'] === 'new') {
            $this->insertNewProperty($newProperty, $source);
        } elseif ($comparisonResult['status'] === 'updated') {
            $this->updateExistingProperty($comparisonResult['property_id'], $newProperty, $comparisonResult['changes']);
        }
        
        // حفظ التاريخ إذا كانت التغييرات مهمة
        if ($comparisonResult['is_significant'] && !empty($comparisonResult['changes'])) {
            $this->saveToHistory($comparisonResult['property_id'], $comparisonResult['existing_property'], $comparisonResult['changes']);
        }
    }

    /**
     * إدراج عقار جديد
     */
    private function insertNewProperty(array $property, string $source): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO raw_items (url, source, payload, created_at, last_updated, hash)
            VALUES (?, ?, ?, NOW(), NOW(), ?)
        ");
        
        $payload = json_encode($property, JSON_UNESCAPED_UNICODE);
        $hash = md5($payload);
        
        $stmt->execute([
            $property['url'],
            $source,
            $payload,
            $hash
        ]);
        
        return $this->pdo->lastInsertId();
    }

    /**
     * تحديث عقار موجود
     */
    private function updateExistingProperty(int $propertyId, array $newProperty, array $changes): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE raw_items 
            SET payload = ?, last_updated = NOW(), hash = ?
            WHERE id = ?
        ");
        
        $payload = json_encode($newProperty, JSON_UNESCAPED_UNICODE);
        $hash = md5($payload);
        
        $stmt->execute([$payload, $hash, $propertyId]);
        
        $this->logger->info('تم تحديث عقار', [
            'property_id' => $propertyId,
            'changes_count' => count($changes),
            'changes' => array_keys($changes)
        ]);
    }

    /**
     * حفظ في سجل التاريخ
     */
    private function saveToHistory(int $propertyId, array $oldProperty, array $changes): void
    {
        if (!$propertyId || empty($oldProperty)) return;

        $stmt = $this->pdo->prepare("
            INSERT INTO property_history (original_id, source, url, historical_data, change_type, change_summary, archived_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $changeType = $this->determineChangeType($changes);
        $changeSummary = $this->generateChangeSummary($changes);
        
        $stmt->execute([
            $propertyId,
            $oldProperty['source'] ?? 'unknown',
            $oldProperty['url'] ?? '',
            json_encode($oldProperty['payload'], JSON_UNESCAPED_UNICODE),
            $changeType,
            $changeSummary
        ]);
    }

    /**
     * دوال مساعدة
     */
    
    private function extractNumericValue(string $value): ?float
    {
        $cleaned = preg_replace('/[^\d.,]/', '', $value);
        $cleaned = str_replace(',', '', $cleaned);
        return is_numeric($cleaned) ? (float)$cleaned : null;
    }

    private function calculateTextSimilarity(string $text1, string $text2): float
    {
        if ($this->config['similarity_algorithm'] === 'levenshtein') {
            $maxLen = max(strlen($text1), strlen($text2));
            if ($maxLen === 0) return 1.0;
            return 1 - (levenshtein($text1, $text2) / $maxLen);
        }
        
        // خوارزمية Jaccard للتشابه
        $words1 = array_unique(explode(' ', strtolower($text1)));
        $words2 = array_unique(explode(' ', strtolower($text2)));
        
        $intersection = count(array_intersect($words1, $words2));
        $union = count(array_merge($words1, $words2));
        
        return $union > 0 ? $intersection / $union : 0;
    }

    private function detectChangeType(string $newText, string $oldText): string
    {
        if (strlen($newText) > strlen($oldText) * 1.5) {
            return 'expanded';
        } elseif (strlen($newText) < strlen($oldText) * 0.5) {
            return 'shortened';
        }
        return 'modified';
    }

    private function normalizeSpecValue($value): string
    {
        if (is_numeric($value)) {
            return (string)(int)$value;
        }
        return trim(strtolower((string)$value));
    }

    private function hasSignificantChanges(array $changes): bool
    {
        foreach (self::SIGNIFICANT_CHANGES as $field) {
            if (isset($changes[$field]) || isset($changes['content'][$field]) || isset($changes['specifications'][$field])) {
                return true;
            }
        }
        return !empty($changes['price']);
    }

    private function updateResults(array &$results, array $comparisonResult): void
    {
        switch ($comparisonResult['status']) {
            case 'new':
                $results['new_properties']++;
                break;
            case 'updated':
                $results['updated_properties']++;
                if (isset($comparisonResult['changes']['price'])) {
                    $results['price_changes']++;
                }
                if (isset($comparisonResult['changes']['content'])) {
                    $results['content_changes']++;
                }
                break;
            case 'unchanged':
                $results['unchanged_properties']++;
                break;
        }
        
        if ($comparisonResult['is_significant']) {
            $results['detailed_changes'][] = $comparisonResult;
        }
    }

    private function determineChangeType(array $changes): string
    {
        if (isset($changes['price'])) return 'price_change';
        if (isset($changes['content'])) return 'content_update';
        if (isset($changes['specifications'])) return 'status_change';
        return 'complete_update';
    }

    private function generateChangeSummary(array $changes): string
    {
        $summary = [];
        
        if (isset($changes['price']['main_price'])) {
            $priceChange = $changes['price']['main_price'];
            $summary[] = sprintf(
                'تغيير السعر: %s%% (%s → %s)',
                $priceChange['change_percent'] > 0 ? '+' . $priceChange['change_percent'] : $priceChange['change_percent'],
                number_format($priceChange['old']),
                number_format($priceChange['new'])
            );
        }
        
        if (isset($changes['content'])) {
            $summary[] = 'تحديث المحتوى: ' . implode(', ', array_keys($changes['content']));
        }
        
        if (isset($changes['specifications'])) {
            $summary[] = 'تحديث المواصفات: ' . implode(', ', array_keys($changes['specifications']));
        }
        
        return implode(' | ', $summary);
    }

    /**
     * إحصائيات الاتجاهات
     */
    public function generateTrendAnalysis(string $source, int $days = 30): array
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                DATE(archived_at) as date,
                change_type,
                COUNT(*) as changes_count,
                AVG(CASE 
                    WHEN change_type = 'price_change' AND historical_data->>'$.price' IS NOT NULL 
                    THEN CAST(REGEXP_REPLACE(historical_data->>'$.price', '[^0-9.]', '') AS DECIMAL(15,2))
                    ELSE NULL 
                END) as avg_price
            FROM property_history 
            WHERE source = ? AND archived_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY DATE(archived_at), change_type
            ORDER BY date DESC, change_type
        ");
        
        $stmt->execute([$source, $days]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}