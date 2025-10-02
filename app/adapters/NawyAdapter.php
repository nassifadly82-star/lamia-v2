<?php
declare(strict_types=1);

class NawyAdapter {
    private $baseUrl;
    private $apiUrl;
    private $headers;
    private $rateLimiter;
    private $sourceProtection;
    private $sessionToken;
    
    public function __construct() {
        $this->baseUrl = 'https://nawy.com';
        $this->apiUrl = 'https://api.nawy.com/api/v1';
        $this->headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Language' => 'ar,en-US;q=0.9,en;q=0.8',
            'Accept-Encoding' => 'gzip, deflate, br',
            'Connection' => 'keep-alive',
            'Referer' => 'https://nawy.com/',
            'Origin' => 'https://nawy.com',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-site',
            'Cache-Control' => 'no-cache',
            'Pragma' => 'no-cache'
        ];
        
        $this->rateLimiter = new RateLimiter('nawy', 8, 60); // 8 طلبات كل 60 ثانية
        $this->sourceProtection = new SourceProtection('nawy');
        $this->sessionToken = null;
    }
    
    /**
     * البحث في العقارات مع دعم API و Web Scraping
     */
    public function searchProperties(array $filters = []): array {
        $this->sourceProtection->validateAccess();
        
        $defaultFilters = [
            'city' => 'cairo',
            'property_type' => 'apartment',
            'purpose' => 'sale',
            'min_price' => null,
            'max_price' => null,
            'min_area' => null,
            'max_area' => null,
            'rooms' => null,
            'compound' => null,
            'developer' => null
        ];
        
        $filters = array_merge($defaultFilters, $filters);
        
        // محاولة استخدام API أولاً
        $apiResults = $this->searchViaAPI($filters);
        
        if (!empty($apiResults)) {
            Logger::info('تم جمع العقارات من Nawy عبر API', [
                'total_properties' => count($apiResults),
                'filters' => $filters
            ]);
            return $this->processResults($apiResults);
        }
        
        // إذا فشل API، استخدم Web Scraping
        Logger::info('فشل API، التحويل إلى Web Scraping للموقع Nawy');
        $webResults = $this->searchViaWebScraping($filters);
        
        Logger::info('تم جمع العقارات من Nawy عبر Web Scraping', [
            'total_properties' => count($webResults),
            'filters' => $filters
        ]);
        
        return $this->processResults($webResults);
    }
    
    /**
     * البحث عبر API
     */
    private function searchViaAPI(array $filters): array {
        try {
            $this->initializeSession();
            
            $properties = [];
            $page = 1;
            $maxPages = 15;
            $pageSize = 20;
            
            do {
                $this->rateLimiter->checkLimit();
                
                $apiData = $this->makeAPIRequest($filters, $page, $pageSize);
                
                if (empty($apiData['data']) || empty($apiData['data']['properties'])) {
                    break;
                }
                
                $pageProperties = $apiData['data']['properties'];
                $properties = array_merge($properties, $pageProperties);
                
                $page++;
                $this->sourceProtection->applyDelay();
                
                // التوقف إذا كانت النتائج أقل من حجم الصفحة
                if (count($pageProperties) < $pageSize) {
                    break;
                }
                
            } while ($page <= $maxPages);
            
            return $this->convertAPIResultsToStandard($properties);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في البحث عبر API في Nawy', [
                'error' => $e->getMessage(),
                'filters' => $filters
            ]);
            return [];
        }
    }
    
    /**
     * تهيئة جلسة العمل
     */
    private function initializeSession(): void {
        try {
            $this->rateLimiter->checkLimit();
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $this->buildHeaders(),
                    'timeout' => 30
                ]
            ]);
            
            $response = file_get_contents($this->baseUrl, false, $context);
            
            if ($response) {
                // استخراج الرموز المطلوبة من الصفحة الرئيسية
                preg_match('/window\.__INITIAL_STATE__\s*=\s*({.*?});/', $response, $matches);
                if (!empty($matches[1])) {
                    $initialState = json_decode($matches[1], true);
                    if (isset($initialState['auth']['token'])) {
                        $this->sessionToken = $initialState['auth']['token'];
                        $this->headers['Authorization'] = 'Bearer ' . $this->sessionToken;
                    }
                }
            }
            
        } catch (Throwable $e) {
            Logger::warning('فشل في تهيئة جلسة Nawy', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * إجراء طلب API
     */
    private function makeAPIRequest(array $filters, int $page, int $pageSize): array {
        $params = $this->buildAPIParams($filters, $page, $pageSize);
        $url = $this->apiUrl . '/properties/search?' . http_build_query($params);
        
        $this->sourceProtection->recordAccess($url);
        
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $this->buildHeaders(),
                'timeout' => 30
            ]
        ]);
        
        $response = file_get_contents($url, false, $context);
        
        if ($response === false) {
            throw new Exception("فشل في طلب API: $url");
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("خطأ في تحليل JSON: " . json_last_error_msg());
        }
        
        return $data;
    }
    
    /**
     * بناء معاملات API
     */
    private function buildAPIParams(array $filters, int $page, int $pageSize): array {
        $params = [
            'page' => $page,
            'limit' => $pageSize,
            'sort_by' => 'created_at',
            'sort_order' => 'desc'
        ];
        
        // تحويل المرشحات إلى معاملات API
        if ($filters['city']) {
            $params['city'] = $this->mapCityToAPI($filters['city']);
        }
        
        if ($filters['property_type']) {
            $params['property_type'] = $this->mapPropertyTypeToAPI($filters['property_type']);
        }
        
        if ($filters['purpose']) {
            $params['listing_type'] = $filters['purpose'] === 'sale' ? 'sell' : 'rent';
        }
        
        if ($filters['min_price']) {
            $params['min_price'] = $filters['min_price'];
        }
        
        if ($filters['max_price']) {
            $params['max_price'] = $filters['max_price'];
        }
        
        if ($filters['min_area']) {
            $params['min_area'] = $filters['min_area'];
        }
        
        if ($filters['max_area']) {
            $params['max_area'] = $filters['max_area'];
        }
        
        if ($filters['rooms']) {
            $params['bedrooms'] = $filters['rooms'];
        }
        
        if ($filters['compound']) {
            $params['compound'] = $filters['compound'];
        }
        
        if ($filters['developer']) {
            $params['developer'] = $filters['developer'];
        }
        
        return $params;
    }
    
    /**
     * تحويل المدينة إلى تنسيق API
     */
    private function mapCityToAPI(string $city): string {
        $mapping = [
            'cairo' => 'cairo',
            'giza' => 'giza',
            'alexandria' => 'alexandria',
            'new_cairo' => 'new-cairo',
            'new_administrative_capital' => 'new-capital',
            'october' => '6th-october',
            'nasr_city' => 'nasr-city',
            'heliopolis' => 'heliopolis',
            'maadi' => 'maadi',
            'zamalek' => 'zamalek'
        ];
        
        return $mapping[$city] ?? $city;
    }
    
    /**
     * تحويل نوع العقار إلى تنسيق API
     */
    private function mapPropertyTypeToAPI(string $type): string {
        $mapping = [
            'apartment' => 'apartment',
            'villa' => 'villa',
            'duplex' => 'duplex',
            'penthouse' => 'penthouse',
            'studio' => 'studio',
            'townhouse' => 'townhouse',
            'chalet' => 'chalet',
            'office' => 'commercial',
            'shop' => 'commercial',
            'warehouse' => 'commercial',
            'land' => 'land'
        ];
        
        return $mapping[$type] ?? 'apartment';
    }
    
    /**
     * تحويل نتائج API إلى التنسيق القياسي
     */
    private function convertAPIResultsToStandard(array $properties): array {
        $standardProperties = [];
        
        foreach ($properties as $property) {
            try {
                $standardProperty = $this->convertSingleAPIResult($property);
                if ($standardProperty && $this->validateProperty($standardProperty)) {
                    $standardProperties[] = $standardProperty;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في تحويل عقار من API Nawy', [
                    'property_id' => $property['id'] ?? 'unknown',
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $standardProperties;
    }
    
    /**
     * تحويل عقار واحد من API
     */
    private function convertSingleAPIResult(array $property): array {
        $propertyUrl = $this->baseUrl . '/property/' . ($property['id'] ?? '');
        
        // استخراج الصورة الرئيسية
        $mainImage = '';
        if (!empty($property['images']) && is_array($property['images'])) {
            $mainImage = $property['images'][0]['url'] ?? '';
        } elseif (!empty($property['image'])) {
            $mainImage = $property['image'];
        }
        
        // استخراج المطور والكمبوند
        $developer = $property['developer']['name'] ?? '';
        $compound = $property['compound']['name'] ?? '';
        
        // بناء العنوان
        $title = $property['title'] ?? '';
        if (empty($title)) {
            $title = $this->buildTitleFromData($property);
        }
        
        // استخراج الموقع
        $location = $this->extractLocationFromAPI($property);
        
        return [
            'id' => $this->generateUniqueId($propertyUrl),
            'source' => 'nawy',
            'url' => $propertyUrl,
            'title' => $this->cleanText($title),
            'price' => (int)($property['price'] ?? 0),
            'area' => (int)($property['area'] ?? 0),
            'location' => $location,
            'rooms' => (int)($property['bedrooms'] ?? 0),
            'property_type' => $this->normalizePropertyType($property['property_type'] ?? 'apartment'),
            'main_image' => $mainImage,
            'developer' => $developer,
            'compound' => $compound,
            'delivery_date' => $property['delivery_date'] ?? '',
            'installment_available' => !empty($property['installment_plans']),
            'scraped_at' => date('Y-m-d H:i:s'),
            'payload' => json_encode([
                'raw_api_data' => $property,
                'extraction_method' => 'api',
                'api_version' => 'v1'
            ], JSON_UNESCAPED_UNICODE)
        ];
    }
    
    /**
     * بناء العنوان من البيانات
     */
    private function buildTitleFromData(array $property): string {
        $parts = [];
        
        if (!empty($property['property_type'])) {
            $parts[] = $this->translatePropertyType($property['property_type']);
        }
        
        if (!empty($property['bedrooms'])) {
            $parts[] = $property['bedrooms'] . ' غرف';
        }
        
        if (!empty($property['area'])) {
            $parts[] = $property['area'] . ' متر';
        }
        
        if (!empty($property['compound']['name'])) {
            $parts[] = 'في ' . $property['compound']['name'];
        }
        
        return implode(' - ', $parts);
    }
    
    /**
     * ترجمة نوع العقار
     */
    private function translatePropertyType(string $type): string {
        $mapping = [
            'apartment' => 'شقة',
            'villa' => 'فيلا',
            'duplex' => 'دوبلكس',
            'penthouse' => 'بنتهاوس',
            'studio' => 'استوديو',
            'townhouse' => 'تاون هاوس',
            'chalet' => 'شاليه',
            'commercial' => 'تجاري',
            'land' => 'أرض'
        ];
        
        return $mapping[$type] ?? $type;
    }
    
    /**
     * استخراج الموقع من بيانات API
     */
    private function extractLocationFromAPI(array $property): string {
        $locationParts = [];
        
        if (!empty($property['city'])) {
            $locationParts[] = $property['city'];
        }
        
        if (!empty($property['district'])) {
            $locationParts[] = $property['district'];
        }
        
        if (!empty($property['compound']['name'])) {
            $locationParts[] = $property['compound']['name'];
        }
        
        return implode(', ', $locationParts);
    }
    
    /**
     * البحث عبر Web Scraping
     */
    private function searchViaWebScraping(array $filters): array {
        $properties = [];
        $page = 1;
        $maxPages = 10;
        
        do {
            $this->rateLimiter->checkLimit();
            
            $url = $this->buildWebSearchUrl($filters, $page);
            $pageData = $this->scrapeWebPage($url);
            
            if (empty($pageData)) {
                break;
            }
            
            $properties = array_merge($properties, $pageData);
            $page++;
            
            $this->sourceProtection->applyDelay();
            
        } while ($page <= $maxPages && !empty($pageData));
        
        return $properties;
    }
    
    /**
     * بناء رابط البحث للموقع
     */
    private function buildWebSearchUrl(array $filters, int $page): string {
        $params = [
            'page' => $page
        ];
        
        if ($filters['city']) {
            $params['city'] = $filters['city'];
        }
        
        if ($filters['property_type']) {
            $params['type'] = $filters['property_type'];
        }
        
        if ($filters['purpose']) {
            $params['purpose'] = $filters['purpose'];
        }
        
        if ($filters['min_price']) {
            $params['min_price'] = $filters['min_price'];
        }
        
        if ($filters['max_price']) {
            $params['max_price'] = $filters['max_price'];
        }
        
        return $this->baseUrl . '/search?' . http_build_query($params);
    }
    
    /**
     * كشط صفحة ويب
     */
    private function scrapeWebPage(string $url): array {
        try {
            $this->sourceProtection->recordAccess($url);
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $this->buildHeaders(),
                    'timeout' => 30,
                    'follow_location' => true,
                    'max_redirects' => 3
                ]
            ]);
            
            $html = file_get_contents($url, false, $context);
            
            if ($html === false) {
                throw new Exception("فشل في جلب الصفحة: $url");
            }
            
            return $this->parsePropertiesFromHTML($html, $url);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في كشط صفحة Nawy', [
                'url' => $url,
                'error' => $e->getMessage()
            ]);
            
            $this->sourceProtection->handleError($e);
            return [];
        }
    }
    
    /**
     * استخراج العقارات من HTML
     */
    private function parsePropertiesFromHTML(string $html, string $sourceUrl): array {
        $properties = [];
        
        $doc = new DOMDocument();
        @$doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
        $xpath = new DOMXPath($doc);
        
        // البحث عن عناصر العقارات في Nawy
        $propertyNodes = $xpath->query('//div[contains(@class, "property-card") or contains(@class, "listing-card") or contains(@class, "unit-card")]');
        
        foreach ($propertyNodes as $node) {
            try {
                $property = $this->extractWebPropertyData($node, $xpath, $sourceUrl);
                if ($property && $this->validateProperty($property)) {
                    $properties[] = $property;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في استخراج عقار من Nawy HTML', [
                    'error' => $e->getMessage(),
                    'source_url' => $sourceUrl
                ]);
                continue;
            }
        }
        
        return $properties;
    }
    
    /**
     * استخراج بيانات عقار من HTML
     */
    private function extractWebPropertyData(DOMNode $node, DOMXPath $xpath, string $sourceUrl): ?array {
        // استخراج الرابط
        $linkNode = $xpath->query('.//a[contains(@href, "/property/")]', $node)->item(0);
        if (!$linkNode) {
            return null;
        }
        
        $relativeUrl = $linkNode->getAttribute('href');
        $fullUrl = $this->resolveUrl($relativeUrl);
        
        // استخراج العنوان
        $titleNode = $xpath->query('.//h3 | .//h4 | .//*[contains(@class, "title") or contains(@class, "name")]', $node)->item(0);
        $title = $titleNode ? trim($titleNode->textContent) : '';
        
        // استخراج السعر
        $priceNode = $xpath->query('.//*[contains(@class, "price") or contains(text(), "EGP") or contains(text(), "جنيه")]', $node)->item(0);
        $price = $priceNode ? $this->extractPrice($priceNode->textContent) : 0;
        
        // استخراج المساحة
        $areaNode = $xpath->query('.//*[contains(@class, "area") or contains(text(), "متر") or contains(text(), "sqm")]', $node)->item(0);
        $area = $areaNode ? $this->extractArea($areaNode->textContent) : 0;
        
        // استخراج الموقع
        $locationNode = $xpath->query('.//*[contains(@class, "location") or contains(@class, "address") or contains(@class, "compound")]', $node)->item(0);
        $location = $locationNode ? trim($locationNode->textContent) : '';
        
        // استخراج عدد الغرف
        $roomsNode = $xpath->query('.//*[contains(text(), "غرفة") or contains(text(), "bedroom") or contains(@class, "bed")]', $node)->item(0);
        $rooms = $roomsNode ? $this->extractRooms($roomsNode->textContent) : 0;
        
        // استخراج الصورة
        $imageNode = $xpath->query('.//img', $node)->item(0);
        $image = $imageNode ? $this->resolveUrl($imageNode->getAttribute('src')) : '';
        
        // استخراج نوع العقار
        $typeNode = $xpath->query('.//*[contains(@class, "type") or contains(@class, "category")]', $node)->item(0);
        $propertyType = $typeNode ? $this->normalizePropertyType($typeNode->textContent) : 'apartment';
        
        // استخراج المطور (إن وجد)
        $developerNode = $xpath->query('.//*[contains(@class, "developer")]', $node)->item(0);
        $developer = $developerNode ? trim($developerNode->textContent) : '';
        
        return [
            'id' => $this->generateUniqueId($fullUrl),
            'source' => 'nawy',
            'url' => $fullUrl,
            'title' => $this->cleanText($title),
            'price' => $price,
            'area' => $area,
            'location' => $this->cleanText($location),
            'rooms' => $rooms,
            'property_type' => $propertyType,
            'main_image' => $image,
            'developer' => $this->cleanText($developer),
            'compound' => '', // سيتم استخراجه من صفحة التفاصيل
            'delivery_date' => '',
            'installment_available' => false,
            'scraped_at' => date('Y-m-d H:i:s'),
            'payload' => json_encode([
                'raw_html' => $node->ownerDocument->saveHTML($node),
                'source_page' => $sourceUrl,
                'extraction_method' => 'xpath_dom_web'
            ], JSON_UNESCAPED_UNICODE)
        ];
    }
    
    /**
     * بناء headers للطلب
     */
    private function buildHeaders(): string {
        $headerStrings = [];
        foreach ($this->headers as $key => $value) {
            $headerStrings[] = "$key: $value";
        }
        return implode("\r\n", $headerStrings);
    }
    
    /**
     * حل الروابط النسبية
     */
    private function resolveUrl(string $url): string {
        if (empty($url)) {
            return '';
        }
        
        if (str_starts_with($url, 'http')) {
            return $url;
        }
        
        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }
        
        if (str_starts_with($url, '/')) {
            return $this->baseUrl . $url;
        }
        
        return $this->baseUrl . '/' . $url;
    }
    
    /**
     * استخراج السعر من النص
     */
    private function extractPrice(string $text): int {
        $text = preg_replace('/[\s,،]/', '', $text);
        preg_match('/(\d+(?:\.\d+)?)/', $text, $matches);
        
        if (empty($matches)) {
            return 0;
        }
        
        $number = (float)$matches[1];
        
        if (str_contains($text, 'مليون') || str_contains($text, 'million')) {
            $number *= 1000000;
        } elseif (str_contains($text, 'ألف') || str_contains($text, 'thousand')) {
            $number *= 1000;
        }
        
        return (int)$number;
    }
    
    /**
     * استخراج المساحة من النص
     */
    private function extractArea(string $text): int {
        preg_match('/(\d+(?:\.\d+)?)\s*(?:متر|م²|sqm|m²)/i', $text, $matches);
        return isset($matches[1]) ? (int)$matches[1] : 0;
    }
    
    /**
     * استخراج عدد الغرف من النص
     */
    private function extractRooms(string $text): int {
        preg_match('/(\d+)\s*(?:غرفة|غرف|bedroom|room|bed)/i', $text, $matches);
        return isset($matches[1]) ? (int)$matches[1] : 0;
    }
    
    /**
     * تطبيع نوع العقار
     */
    private function normalizePropertyType(string $type): string {
        $type = strtolower(trim($type));
        
        $mapping = [
            'شقة' => 'apartment',
            'فيلا' => 'villa',
            'دوبلكس' => 'duplex',
            'بنتهاوس' => 'penthouse',
            'استوديو' => 'studio',
            'تاون هاوس' => 'townhouse',
            'شاليه' => 'chalet',
            'مكتب' => 'office',
            'محل' => 'shop',
            'مخزن' => 'warehouse',
            'أرض' => 'land',
            'villa' => 'villa',
            'apartment' => 'apartment',
            'duplex' => 'duplex',
            'penthouse' => 'penthouse',
            'studio' => 'studio',
            'townhouse' => 'townhouse',
            'chalet' => 'chalet',
            'commercial' => 'office'
        ];
        
        foreach ($mapping as $pattern => $result) {
            if (str_contains($type, $pattern)) {
                return $result;
            }
        }
        
        return 'apartment';
    }
    
    /**
     * تنظيف النص
     */
    private function cleanText(string $text): string {
        $text = trim($text);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = str_replace(["\n", "\r", "\t"], ' ', $text);
        return $text;
    }
    
    /**
     * توليد معرف فريد
     */
    private function generateUniqueId(string $url): string {
        return 'nawy_' . md5($url);
    }
    
    /**
     * التحقق من صحة العقار
     */
    private function validateProperty(array $property): bool {
        if (empty($property['title']) || empty($property['url'])) {
            return false;
        }
        
        if ($property['price'] <= 0 && $property['area'] <= 0) {
            return false;
        }
        
        // التحقق من صحة الرابط
        if (!str_contains($property['url'], 'nawy.com')) {
            return false;
        }
        
        return true;
    }
    
    /**
     * معالجة النتائج النهائية
     */
    private function processResults(array $properties): array {
        // إزالة المكررات
        $unique = [];
        $seen = [];
        
        foreach ($properties as $property) {
            $key = $property['url'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $property;
            }
        }
        
        // ترتيب حسب السعر والتاريخ
        usort($unique, function($a, $b) {
            // أولوية للعقارات التي لها أسعار
            if ($a['price'] > 0 && $b['price'] <= 0) return -1;
            if ($b['price'] > 0 && $a['price'] <= 0) return 1;
            
            // ترتيب حسب السعر
            return $b['price'] <=> $a['price'];
        });
        
        Logger::info('تمت معالجة نتائج Nawy', [
            'original_count' => count($properties),
            'unique_count' => count($unique),
            'duplicates_removed' => count($properties) - count($unique)
        ]);
        
        return $unique;
    }
    
    /**
     * جلب تفاصيل عقار محدد
     */
    public function getPropertyDetails(string $url): ?array {
        try {
            $this->sourceProtection->validateAccess();
            $this->rateLimiter->checkLimit();
            
            // محاولة جلب التفاصيل عبر API أولاً
            $propertyId = $this->extractPropertyIdFromUrl($url);
            if ($propertyId) {
                $apiDetails = $this->getPropertyDetailsViaAPI($propertyId);
                if ($apiDetails) {
                    return $apiDetails;
                }
            }
            
            // إذا فشل API، استخدم Web Scraping
            return $this->getPropertyDetailsViaWeb($url);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في جلب تفاصيل العقار من Nawy', [
                'url' => $url,
                'error' => $e->getMessage()
            ]);
            
            return null;
        }
    }
    
    /**
     * استخراج معرف العقار من الرابط
     */
    private function extractPropertyIdFromUrl(string $url): ?string {
        preg_match('/\/property\/(\d+)/', $url, $matches);
        return $matches[1] ?? null;
    }
    
    /**
     * جلب تفاصيل العقار عبر API
     */
    private function getPropertyDetailsViaAPI(string $propertyId): ?array {
        try {
            $url = $this->apiUrl . '/properties/' . $propertyId;
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $this->buildHeaders(),
                    'timeout' => 30
                ]
            ]);
            
            $response = file_get_contents($url, false, $context);
            
            if ($response === false) {
                return null;
            }
            
            $data = json_decode($response, true);
            
            if (json_last_error() !== JSON_ERROR_NONE || empty($data['data'])) {
                return null;
            }
            
            return $this->processPropertyDetailsFromAPI($data['data']);
            
        } catch (Throwable $e) {
            Logger::warning('فشل في جلب تفاصيل العقار عبر API', [
                'property_id' => $propertyId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * معالجة تفاصيل العقار من API
     */
    private function processPropertyDetailsFromAPI(array $data): array {
        return [
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'price' => $data['price'] ?? 0,
            'area' => $data['area'] ?? 0,
            'rooms' => $data['bedrooms'] ?? 0,
            'bathrooms' => $data['bathrooms'] ?? 0,
            'property_type' => $data['property_type'] ?? '',
            'developer' => $data['developer']['name'] ?? '',
            'compound' => $data['compound']['name'] ?? '',
            'city' => $data['city'] ?? '',
            'district' => $data['district'] ?? '',
            'delivery_date' => $data['delivery_date'] ?? '',
            'finishing' => $data['finishing'] ?? '',
            'floor' => $data['floor'] ?? '',
            'view' => $data['view'] ?? '',
            'features' => $data['features'] ?? [],
            'amenities' => $data['amenities'] ?? [],
            'images' => $data['images'] ?? [],
            'contact' => [
                'phone' => $data['contact']['phone'] ?? '',
                'whatsapp' => $data['contact']['whatsapp'] ?? ''
            ],
            'installment_plans' => $data['installment_plans'] ?? [],
            'coordinates' => [
                'lat' => $data['coordinates']['lat'] ?? '',
                'lng' => $data['coordinates']['lng'] ?? ''
            ],
            'scraped_at' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * جلب تفاصيل العقار عبر Web Scraping
     */
    private function getPropertyDetailsViaWeb(string $url): ?array {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $this->buildHeaders(),
                'timeout' => 30
            ]
        ]);
        
        $html = file_get_contents($url, false, $context);
        
        if ($html === false) {
            return null;
        }
        
        return $this->parsePropertyDetailsFromHTML($html, $url);
    }
    
    /**
     * استخراج التفاصيل من HTML
     */
    private function parsePropertyDetailsFromHTML(string $html, string $url): array {
        $doc = new DOMDocument();
        @$doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
        $xpath = new DOMXPath($doc);
        
        // استخراج البيانات الأساسية
        $title = $this->extractDetailText($xpath, '//h1 | //*[@class="property-title"]');
        $description = $this->extractDetailText($xpath, '//*[contains(@class, "description")]');
        $price = $this->extractDetailPrice($xpath, '//*[contains(@class, "price")]');
        
        // استخراج المواصفات
        $specs = $this->extractSpecifications($xpath);
        
        // استخراج الصور
        $images = $this->extractImages($xpath);
        
        // استخراج معلومات الاتصال
        $contact = $this->extractContactInfo($xpath);
        
        return [
            'title' => $title,
            'description' => $description,
            'price' => $price,
            'specifications' => $specs,
            'images' => $images,
            'contact' => $contact,
            'url' => $url,
            'scraped_at' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * استخراج نص من عنصر محدد
     */
    private function extractDetailText(DOMXPath $xpath, string $query): string {
        $node = $xpath->query($query)->item(0);
        return $node ? $this->cleanText($node->textContent) : '';
    }
    
    /**
     * استخراج السعر من صفحة التفاصيل
     */
    private function extractDetailPrice(DOMXPath $xpath, string $query): int {
        $node = $xpath->query($query)->item(0);
        return $node ? $this->extractPrice($node->textContent) : 0;
    }
    
    /**
     * استخراج المواصفات
     */
    private function extractSpecifications(DOMXPath $xpath): array {
        $specs = [];
        
        $specNodes = $xpath->query('//*[contains(@class, "spec") or contains(@class, "feature") or contains(@class, "amenity")]');
        
        foreach ($specNodes as $node) {
            $text = trim($node->textContent);
            if (!empty($text)) {
                $specs[] = $text;
            }
        }
        
        return $specs;
    }
    
    /**
     * استخراج الصور
     */
    private function extractImages(DOMXPath $xpath): array {
        $images = [];
        
        $imageNodes = $xpath->query('//img[contains(@src, "property") or contains(@class, "gallery") or contains(@class, "photo")]');
        
        foreach ($imageNodes as $node) {
            $src = $node->getAttribute('src');
            if ($src) {
                $images[] = $this->resolveUrl($src);
            }
        }
        
        return array_unique($images);
    }
    
    /**
     * استخراج معلومات الاتصال
     */
    private function extractContactInfo(DOMXPath $xpath): array {
        $contact = [];
        
        // البحث عن أرقام الهاتف
        $phoneNodes = $xpath->query('//*[contains(text(), "01") or contains(text(), "+20")]');
        foreach ($phoneNodes as $node) {
            preg_match('/(\+?20)?[01]\d{9,10}/', $node->textContent, $matches);
            if (!empty($matches)) {
                $contact['phones'][] = $matches[0];
            }
        }
        
        // البحث عن واتساب
        $whatsappNodes = $xpath->query('//*[contains(@href, "whatsapp") or contains(@class, "whatsapp")]');
        foreach ($whatsappNodes as $node) {
            $href = $node->getAttribute('href');
            if ($href && str_contains($href, 'whatsapp')) {
                preg_match('/phone=(\+?20\d{10})/', $href, $matches);
                if (!empty($matches)) {
                    $contact['whatsapp'] = $matches[1];
                }
            }
        }
        
        return $contact;
    }
    
    /**
     * حفظ البيانات في قاعدة البيانات
     */
    public function saveToDatabase(array $properties): int {
        $saved = 0;
        
        foreach ($properties as $property) {
            try {
                $this->sourceProtection->recordSave($property);
                $saved++;
            } catch (Throwable $e) {
                Logger::error('خطأ في حفظ عقار Nawy', [
                    'property_id' => $property['id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $saved;
    }
}
?>