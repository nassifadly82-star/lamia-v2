<?php
declare(strict_types=1);

class AqarmapAdapter {
    private $baseUrl;
    private $apiUrl;
    private $mobileApiUrl;
    private $headers;
    private $rateLimiter;
    private $sourceProtection;
    private $sessionData;
    
    public function __construct() {
        $this->baseUrl = 'https://aqarmap.com';
        $this->apiUrl = 'https://aqarmap.com/api/v1';
        $this->mobileApiUrl = 'https://mobile-api.aqarmap.com/v2';
        $this->headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Language' => 'ar,en-US;q=0.9,en;q=0.8',
            'Accept-Encoding' => 'gzip, deflate, br',
            'Connection' => 'keep-alive',
            'Referer' => 'https://aqarmap.com/',
            'Origin' => 'https://aqarmap.com',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-origin',
            'X-Requested-With' => 'XMLHttpRequest',
            'Cache-Control' => 'no-cache',
            'Pragma' => 'no-cache'
        ];
        
        $this->rateLimiter = new RateLimiter('aqarmap', 6, 60); // 6 طلبات كل 60 ثانية
        $this->sourceProtection = new SourceProtection('aqarmap');
        $this->sessionData = [];
    }
    
    /**
     * البحث في العقارات مع دعم متعدد المصادر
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
            'district' => null,
            'compound' => null,
            'finishing' => null
        ];
        
        $filters = array_merge($defaultFilters, $filters);
        
        // تجربة طرق متعددة بالترتيب
        $methods = ['mobile_api', 'web_api', 'web_scraping'];
        $allResults = [];
        
        foreach ($methods as $method) {
            try {
                Logger::info("جاري المحاولة بطريقة $method في Aqarmap");
                
                $results = match($method) {
                    'mobile_api' => $this->searchViaMobileAPI($filters),
                    'web_api' => $this->searchViaWebAPI($filters),
                    'web_scraping' => $this->searchViaWebScraping($filters),
                    default => []
                };
                
                if (!empty($results)) {
                    $allResults = array_merge($allResults, $results);
                    Logger::info("نجحت طريقة $method", ['count' => count($results)]);
                    
                    // إذا حصلنا على عدد كافٍ من النتائج، توقف
                    if (count($allResults) >= 100) {
                        break;
                    }
                }
                
            } catch (Throwable $e) {
                Logger::warning("فشلت طريقة $method في Aqarmap", [
                    'error' => $e->getMessage()
                ]);
                continue;
            }
        }
        
        Logger::info('تم جمع العقارات من Aqarmap', [
            'total_properties' => count($allResults),
            'filters' => $filters
        ]);
        
        return $this->processResults($allResults);
    }
    
    /**
     * البحث عبر Mobile API
     */
    private function searchViaMobileAPI(array $filters): array {
        $this->initializeMobileSession();
        
        $properties = [];
        $page = 1;
        $maxPages = 20;
        $pageSize = 15;
        
        do {
            $this->rateLimiter->checkLimit();
            
            $apiData = $this->makeMobileAPIRequest($filters, $page, $pageSize);
            
            if (empty($apiData['data']) || empty($apiData['data']['items'])) {
                break;
            }
            
            $pageProperties = $apiData['data']['items'];
            $properties = array_merge($properties, $pageProperties);
            
            $page++;
            $this->sourceProtection->applyDelay();
            
            // التوقف إذا كانت النتائج أقل من حجم الصفحة
            if (count($pageProperties) < $pageSize) {
                break;
            }
            
        } while ($page <= $maxPages);
        
        return $this->convertMobileAPIResultsToStandard($properties);
    }
    
    /**
     * تهيئة جلسة Mobile API
     */
    private function initializeMobileSession(): void {
        try {
            $this->rateLimiter->checkLimit();
            
            $url = $this->mobileApiUrl . '/init';
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $this->buildMobileHeaders(),
                    'timeout' => 30
                ]
            ]);
            
            $response = file_get_contents($url, false, $context);
            
            if ($response) {
                $data = json_decode($response, true);
                if (isset($data['session_token'])) {
                    $this->sessionData['mobile_token'] = $data['session_token'];
                    $this->headers['X-Session-Token'] = $data['session_token'];
                }
            }
            
        } catch (Throwable $e) {
            Logger::warning('فشل في تهيئة جلسة Mobile API', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * بناء headers لـ Mobile API
     */
    private function buildMobileHeaders(): string {
        $mobileHeaders = array_merge($this->headers, [
            'X-Platform' => 'web',
            'X-App-Version' => '2.1.0',
            'X-Device-Type' => 'desktop'
        ]);
        
        $headerStrings = [];
        foreach ($mobileHeaders as $key => $value) {
            $headerStrings[] = "$key: $value";
        }
        return implode("\r\n", $headerStrings);
    }
    
    /**
     * إجراء طلب Mobile API
     */
    private function makeMobileAPIRequest(array $filters, int $page, int $pageSize): array {
        $params = $this->buildMobileAPIParams($filters, $page, $pageSize);
        $url = $this->mobileApiUrl . '/properties/search?' . http_build_query($params);
        
        $this->sourceProtection->recordAccess($url);
        
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $this->buildMobileHeaders(),
                'timeout' => 30
            ]
        ]);
        
        $response = file_get_contents($url, false, $context);
        
        if ($response === false) {
            throw new Exception("فشل في طلب Mobile API: $url");
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("خطأ في تحليل JSON: " . json_last_error_msg());
        }
        
        return $data;
    }
    
    /**
     * بناء معاملات Mobile API
     */
    private function buildMobileAPIParams(array $filters, int $page, int $pageSize): array {
        $params = [
            'page' => $page,
            'per_page' => $pageSize,
            'sort' => 'newest',
            'lang' => 'ar'
        ];
        
        if ($filters['city']) {
            $params['city_id'] = $this->getCityId($filters['city']);
        }
        
        if ($filters['district']) {
            $params['district_id'] = $this->getDistrictId($filters['district']);
        }
        
        if ($filters['property_type']) {
            $params['property_type_id'] = $this->getPropertyTypeId($filters['property_type']);
        }
        
        if ($filters['purpose']) {
            $params['listing_type'] = $filters['purpose'] === 'sale' ? 1 : 2;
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
            $params['rooms'] = $filters['rooms'];
        }
        
        if ($filters['finishing']) {
            $params['finishing_id'] = $this->getFinishingId($filters['finishing']);
        }
        
        return $params;
    }
    
    /**
     * تحويل نتائج Mobile API إلى التنسيق القياسي
     */
    private function convertMobileAPIResultsToStandard(array $properties): array {
        $standardProperties = [];
        
        foreach ($properties as $property) {
            try {
                $standardProperty = $this->convertSingleMobileAPIResult($property);
                if ($standardProperty && $this->validateProperty($standardProperty)) {
                    $standardProperties[] = $standardProperty;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في تحويل عقار من Mobile API', [
                    'property_id' => $property['id'] ?? 'unknown',
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $standardProperties;
    }
    
    /**
     * تحويل عقار واحد من Mobile API
     */
    private function convertSingleMobileAPIResult(array $property): array {
        $propertyUrl = $this->baseUrl . '/ar/for-' . 
                      ($property['listing_type'] == 1 ? 'sale' : 'rent') . 
                      '/property/' . $property['id'];
        
        // استخراج الصورة الرئيسية
        $mainImage = '';
        if (!empty($property['photos']) && is_array($property['photos'])) {
            $mainImage = $property['photos'][0]['url'] ?? '';
        }
        
        // استخراج المواصفات
        $specifications = $this->extractSpecificationsFromMobileAPI($property);
        
        // بناء العنوان
        $title = $property['title_ar'] ?? $property['title'] ?? '';
        if (empty($title)) {
            $title = $this->buildTitleFromMobileAPIData($property);
        }
        
        return [
            'id' => $this->generateUniqueId($propertyUrl),
            'source' => 'aqarmap',
            'url' => $propertyUrl,
            'title' => $this->cleanText($title),
            'price' => (int)($property['price'] ?? 0),
            'area' => (int)($property['area'] ?? 0),
            'location' => $this->extractLocationFromMobileAPI($property),
            'rooms' => (int)($property['rooms'] ?? 0),
            'bathrooms' => (int)($property['bathrooms'] ?? 0),
            'property_type' => $this->normalizePropertyType($property['property_type']['name'] ?? 'apartment'),
            'main_image' => $mainImage,
            'district' => $property['district']['name'] ?? '',
            'city' => $property['city']['name'] ?? '',
            'finishing' => $property['finishing']['name'] ?? '',
            'floor' => $property['floor'] ?? '',
            'view' => $property['view'] ?? '',
            'age' => $property['age'] ?? '',
            'furnished' => !empty($property['furnished']),
            'specifications' => $specifications,
            'scraped_at' => date('Y-m-d H:i:s'),
            'payload' => json_encode([
                'raw_mobile_api_data' => $property,
                'extraction_method' => 'mobile_api',
                'api_version' => 'v2'
            ], JSON_UNESCAPED_UNICODE)
        ];
    }
    
    /**
     * استخراج المواصفات من Mobile API
     */
    private function extractSpecificationsFromMobileAPI(array $property): array {
        $specs = [];
        
        if (!empty($property['amenities'])) {
            foreach ($property['amenities'] as $amenity) {
                $specs[] = $amenity['name'] ?? $amenity;
            }
        }
        
        if (!empty($property['features'])) {
            foreach ($property['features'] as $feature) {
                $specs[] = $feature['name'] ?? $feature;
            }
        }
        
        // إضافة المواصفات الأساسية
        if (!empty($property['parking'])) {
            $specs[] = 'جراج';
        }
        
        if (!empty($property['elevator'])) {
            $specs[] = 'أسانسير';
        }
        
        if (!empty($property['balcony'])) {
            $specs[] = 'بلكونة';
        }
        
        return array_unique($specs);
    }
    
    /**
     * بناء العنوان من بيانات Mobile API
     */
    private function buildTitleFromMobileAPIData(array $property): string {
        $parts = [];
        
        if (!empty($property['property_type']['name'])) {
            $parts[] = $property['property_type']['name'];
        }
        
        if (!empty($property['rooms'])) {
            $parts[] = $property['rooms'] . ' غرف';
        }
        
        if (!empty($property['area'])) {
            $parts[] = $property['area'] . ' متر';
        }
        
        if (!empty($property['district']['name'])) {
            $parts[] = 'في ' . $property['district']['name'];
        }
        
        return implode(' - ', $parts);
    }
    
    /**
     * استخراج الموقع من Mobile API
     */
    private function extractLocationFromMobileAPI(array $property): string {
        $locationParts = [];
        
        if (!empty($property['city']['name'])) {
            $locationParts[] = $property['city']['name'];
        }
        
        if (!empty($property['district']['name'])) {
            $locationParts[] = $property['district']['name'];
        }
        
        if (!empty($property['sub_district']['name'])) {
            $locationParts[] = $property['sub_district']['name'];
        }
        
        return implode(', ', $locationParts);
    }
    
    /**
     * البحث عبر Web API
     */
    private function searchViaWebAPI(array $filters): array {
        $this->initializeWebSession();
        
        $properties = [];
        $page = 1;
        $maxPages = 15;
        $pageSize = 20;
        
        do {
            $this->rateLimiter->checkLimit();
            
            $apiData = $this->makeWebAPIRequest($filters, $page, $pageSize);
            
            if (empty($apiData['data'])) {
                break;
            }
            
            $pageProperties = $apiData['data'];
            $properties = array_merge($properties, $pageProperties);
            
            $page++;
            $this->sourceProtection->applyDelay();
            
            if (count($pageProperties) < $pageSize) {
                break;
            }
            
        } while ($page <= $maxPages);
        
        return $this->convertWebAPIResultsToStandard($properties);
    }
    
    /**
     * تهيئة جلسة Web API
     */
    private function initializeWebSession(): void {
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
                // استخراج CSRF token
                preg_match('/<meta name="csrf-token" content="([^"]+)"/', $response, $matches);
                if (!empty($matches[1])) {
                    $this->headers['X-CSRF-TOKEN'] = $matches[1];
                    $this->sessionData['csrf_token'] = $matches[1];
                }
                
                // استخراج session cookies
                if (isset($http_response_header)) {
                    foreach ($http_response_header as $header) {
                        if (str_starts_with($header, 'Set-Cookie:')) {
                            preg_match('/Set-Cookie: ([^;]+)/', $header, $cookieMatches);
                            if (!empty($cookieMatches[1])) {
                                $this->headers['Cookie'] = ($this->headers['Cookie'] ?? '') . '; ' . $cookieMatches[1];
                            }
                        }
                    }
                }
            }
            
        } catch (Throwable $e) {
            Logger::warning('فشل في تهيئة جلسة Web API', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * إجراء طلب Web API
     */
    private function makeWebAPIRequest(array $filters, int $page, int $pageSize): array {
        $params = $this->buildWebAPIParams($filters, $page, $pageSize);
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
            throw new Exception("فشل في طلب Web API: $url");
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("خطأ في تحليل JSON: " . json_last_error_msg());
        }
        
        return $data;
    }
    
    /**
     * بناء معاملات Web API
     */
    private function buildWebAPIParams(array $filters, int $page, int $pageSize): array {
        $params = [
            'page' => $page,
            'per_page' => $pageSize,
            'sort_by' => 'date_desc'
        ];
        
        if ($filters['city']) {
            $params['l'] = $filters['city']; // location
        }
        
        if ($filters['property_type']) {
            $params['t'] = $this->mapPropertyTypeForWebAPI($filters['property_type']); // type
        }
        
        if ($filters['purpose']) {
            $params['s'] = $filters['purpose'] === 'sale' ? 'sale' : 'rent'; // status
        }
        
        if ($filters['min_price']) {
            $params['pr1'] = $filters['min_price'];
        }
        
        if ($filters['max_price']) {
            $params['pr2'] = $filters['max_price'];
        }
        
        if ($filters['min_area']) {
            $params['ar1'] = $filters['min_area'];
        }
        
        if ($filters['max_area']) {
            $params['ar2'] = $filters['max_area'];
        }
        
        if ($filters['rooms']) {
            $params['rm'] = $filters['rooms'];
        }
        
        return $params;
    }
    
    /**
     * تحويل نوع العقار لـ Web API
     */
    private function mapPropertyTypeForWebAPI(string $type): string {
        $mapping = [
            'apartment' => 'apartment',
            'villa' => 'villa',
            'duplex' => 'duplex',
            'penthouse' => 'penthouse',
            'studio' => 'studio',
            'townhouse' => 'townhouse',
            'chalet' => 'chalet',
            'office' => 'office',
            'shop' => 'shop',
            'warehouse' => 'warehouse',
            'land' => 'land'
        ];
        
        return $mapping[$type] ?? 'apartment';
    }
    
    /**
     * تحويل نتائج Web API إلى التنسيق القياسي
     */
    private function convertWebAPIResultsToStandard(array $properties): array {
        $standardProperties = [];
        
        foreach ($properties as $property) {
            try {
                $standardProperty = $this->convertSingleWebAPIResult($property);
                if ($standardProperty && $this->validateProperty($standardProperty)) {
                    $standardProperties[] = $standardProperty;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في تحويل عقار من Web API', [
                    'property_id' => $property['id'] ?? 'unknown',
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $standardProperties;
    }
    
    /**
     * تحويل عقار واحد من Web API
     */
    private function convertSingleWebAPIResult(array $property): array {
        $propertyUrl = $this->baseUrl . '/property/' . $property['id'];
        
        return [
            'id' => $this->generateUniqueId($propertyUrl),
            'source' => 'aqarmap',
            'url' => $propertyUrl,
            'title' => $this->cleanText($property['title'] ?? ''),
            'price' => (int)($property['price'] ?? 0),
            'area' => (int)($property['area'] ?? 0),
            'location' => $this->cleanText($property['location'] ?? ''),
            'rooms' => (int)($property['rooms'] ?? 0),
            'property_type' => $this->normalizePropertyType($property['type'] ?? 'apartment'),
            'main_image' => $property['image'] ?? '',
            'scraped_at' => date('Y-m-d H:i:s'),
            'payload' => json_encode([
                'raw_web_api_data' => $property,
                'extraction_method' => 'web_api',
                'api_version' => 'v1'
            ], JSON_UNESCAPED_UNICODE)
        ];
    }
    
    /**
     * البحث عبر Web Scraping
     */
    private function searchViaWebScraping(array $filters): array {
        $properties = [];
        $page = 1;
        $maxPages = 8;
        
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
        $baseSearch = $this->baseUrl . '/ar/for-' . ($filters['purpose'] ?? 'sale');
        
        $params = [
            'page' => $page
        ];
        
        if ($filters['city']) {
            $baseSearch .= '/' . $filters['city'];
        }
        
        if ($filters['property_type']) {
            $baseSearch .= '/' . $filters['property_type'];
        }
        
        if ($filters['min_price']) {
            $params['price_from'] = $filters['min_price'];
        }
        
        if ($filters['max_price']) {
            $params['price_to'] = $filters['max_price'];
        }
        
        if ($filters['min_area']) {
            $params['area_from'] = $filters['min_area'];
        }
        
        if ($filters['max_area']) {
            $params['area_to'] = $filters['max_area'];
        }
        
        if ($filters['rooms']) {
            $params['rooms'] = $filters['rooms'];
        }
        
        return $baseSearch . '?' . http_build_query($params);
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
            Logger::error('خطأ في كشط صفحة Aqarmap', [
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
        
        // البحث عن عناصر العقارات في Aqarmap
        $propertyNodes = $xpath->query('//div[contains(@class, "property-card") or contains(@class, "listing-item") or contains(@class, "search-result")]');
        
        foreach ($propertyNodes as $node) {
            try {
                $property = $this->extractWebPropertyData($node, $xpath, $sourceUrl);
                if ($property && $this->validateProperty($property)) {
                    $properties[] = $property;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في استخراج عقار من Aqarmap HTML', [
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
        $titleNode = $xpath->query('.//h3 | .//h4 | .//*[contains(@class, "title")]', $node)->item(0);
        $title = $titleNode ? trim($titleNode->textContent) : '';
        
        // استخراج السعر
        $priceNode = $xpath->query('.//*[contains(@class, "price") or contains(text(), "جنيه") or contains(text(), "EGP")]', $node)->item(0);
        $price = $priceNode ? $this->extractPrice($priceNode->textContent) : 0;
        
        // استخراج المساحة
        $areaNode = $xpath->query('.//*[contains(@class, "area") or contains(text(), "متر") or contains(text(), "م²")]', $node)->item(0);
        $area = $areaNode ? $this->extractArea($areaNode->textContent) : 0;
        
        // استخراج الموقع
        $locationNode = $xpath->query('.//*[contains(@class, "location") or contains(@class, "address")]', $node)->item(0);
        $location = $locationNode ? trim($locationNode->textContent) : '';
        
        // استخراج عدد الغرف
        $roomsNode = $xpath->query('.//*[contains(text(), "غرفة") or contains(text(), "غرف") or contains(text(), "bedroom")]', $node)->item(0);
        $rooms = $roomsNode ? $this->extractRooms($roomsNode->textContent) : 0;
        
        // استخراج الصورة
        $imageNode = $xpath->query('.//img', $node)->item(0);
        $image = $imageNode ? $this->resolveUrl($imageNode->getAttribute('src')) : '';
        
        // استخراج نوع العقار
        $typeNode = $xpath->query('.//*[contains(@class, "type")]', $node)->item(0);
        $propertyType = $typeNode ? $this->normalizePropertyType($typeNode->textContent) : 'apartment';
        
        return [
            'id' => $this->generateUniqueId($fullUrl),
            'source' => 'aqarmap',
            'url' => $fullUrl,
            'title' => $this->cleanText($title),
            'price' => $price,
            'area' => $area,
            'location' => $this->cleanText($location),
            'rooms' => $rooms,
            'property_type' => $propertyType,
            'main_image' => $image,
            'scraped_at' => date('Y-m-d H:i:s'),
            'payload' => json_encode([
                'raw_html' => $node->ownerDocument->saveHTML($node),
                'source_page' => $sourceUrl,
                'extraction_method' => 'xpath_dom_web'
            ], JSON_UNESCAPED_UNICODE)
        ];
    }
    
    /**
     * Helper Methods
     */
    
    private function getCityId(string $city): int {
        $mapping = [
            'cairo' => 1,
            'giza' => 2,
            'alexandria' => 3,
            'new_cairo' => 4,
            'new_administrative_capital' => 5,
            'october' => 6,
            'nasr_city' => 7,
            'heliopolis' => 8,
            'maadi' => 9,
            'zamalek' => 10
        ];
        
        return $mapping[$city] ?? 1;
    }
    
    private function getDistrictId(string $district): int {
        // يجب توسيعها حسب قاعدة البيانات الفعلية
        return 1;
    }
    
    private function getPropertyTypeId(string $type): int {
        $mapping = [
            'apartment' => 1,
            'villa' => 2,
            'duplex' => 3,
            'penthouse' => 4,
            'studio' => 5,
            'townhouse' => 6,
            'chalet' => 7,
            'office' => 8,
            'shop' => 9,
            'warehouse' => 10,
            'land' => 11
        ];
        
        return $mapping[$type] ?? 1;
    }
    
    private function getFinishingId(string $finishing): int {
        $mapping = [
            'core_and_shell' => 1,
            'semi_finished' => 2,
            'fully_finished' => 3,
            'luxury_finished' => 4
        ];
        
        return $mapping[$finishing] ?? 2;
    }
    
    private function buildHeaders(): string {
        $headerStrings = [];
        foreach ($this->headers as $key => $value) {
            $headerStrings[] = "$key: $value";
        }
        return implode("\r\n", $headerStrings);
    }
    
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
    
    private function extractArea(string $text): int {
        preg_match('/(\d+(?:\.\d+)?)\s*(?:متر|م²|sqm|m²)/i', $text, $matches);
        return isset($matches[1]) ? (int)$matches[1] : 0;
    }
    
    private function extractRooms(string $text): int {
        preg_match('/(\d+)\s*(?:غرفة|غرف|bedroom|room)/i', $text, $matches);
        return isset($matches[1]) ? (int)$matches[1] : 0;
    }
    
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
            'أرض' => 'land'
        ];
        
        foreach ($mapping as $arabic => $english) {
            if (str_contains($type, $arabic)) {
                return $english;
            }
        }
        
        return 'apartment';
    }
    
    private function cleanText(string $text): string {
        $text = trim($text);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = str_replace(["\n", "\r", "\t"], ' ', $text);
        return $text;
    }
    
    private function generateUniqueId(string $url): string {
        return 'aqarmap_' . md5($url);
    }
    
    private function validateProperty(array $property): bool {
        if (empty($property['title']) || empty($property['url'])) {
            return false;
        }
        
        if ($property['price'] <= 0 && $property['area'] <= 0) {
            return false;
        }
        
        if (!str_contains($property['url'], 'aqarmap.com')) {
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
        
        // ترتيب حسب الجودة والسعر
        usort($unique, function($a, $b) {
            // أولوية للعقارات التي لها صور
            if (!empty($a['main_image']) && empty($b['main_image'])) return -1;
            if (!empty($b['main_image']) && empty($a['main_image'])) return 1;
            
            // أولوية للعقارات التي لها أسعار
            if ($a['price'] > 0 && $b['price'] <= 0) return -1;
            if ($b['price'] > 0 && $a['price'] <= 0) return 1;
            
            // ترتيب حسب السعر
            return $b['price'] <=> $a['price'];
        });
        
        Logger::info('تمت معالجة نتائج Aqarmap', [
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
            
            // محاولة جلب التفاصيل عبر Mobile API أولاً
            $propertyId = $this->extractPropertyIdFromUrl($url);
            if ($propertyId) {
                $mobileDetails = $this->getPropertyDetailsViaMobileAPI($propertyId);
                if ($mobileDetails) {
                    return $mobileDetails;
                }
            }
            
            // إذا فشل Mobile API، جرب Web API
            if ($propertyId) {
                $webApiDetails = $this->getPropertyDetailsViaWebAPI($propertyId);
                if ($webApiDetails) {
                    return $webApiDetails;
                }
            }
            
            // أخيراً، استخدم Web Scraping
            return $this->getPropertyDetailsViaWeb($url);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في جلب تفاصيل العقار من Aqarmap', [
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
     * جلب تفاصيل العقار عبر Mobile API
     */
    private function getPropertyDetailsViaMobileAPI(string $propertyId): ?array {
        try {
            $url = $this->mobileApiUrl . '/properties/' . $propertyId;
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $this->buildMobileHeaders(),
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
            
            return $this->processPropertyDetailsFromMobileAPI($data['data']);
            
        } catch (Throwable $e) {
            Logger::warning('فشل في جلب تفاصيل العقار عبر Mobile API', [
                'property_id' => $propertyId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * معالجة تفاصيل العقار من Mobile API
     */
    private function processPropertyDetailsFromMobileAPI(array $data): array {
        return [
            'title' => $data['title_ar'] ?? $data['title'] ?? '',
            'description' => $data['description_ar'] ?? $data['description'] ?? '',
            'price' => $data['price'] ?? 0,
            'area' => $data['area'] ?? 0,
            'rooms' => $data['rooms'] ?? 0,
            'bathrooms' => $data['bathrooms'] ?? 0,
            'property_type' => $data['property_type']['name'] ?? '',
            'city' => $data['city']['name'] ?? '',
            'district' => $data['district']['name'] ?? '',
            'finishing' => $data['finishing']['name'] ?? '',
            'floor' => $data['floor'] ?? '',
            'age' => $data['age'] ?? '',
            'view' => $data['view'] ?? '',
            'furnished' => !empty($data['furnished']),
            'features' => $data['amenities'] ?? [],
            'images' => $data['photos'] ?? [],
            'contact' => [
                'phone' => $data['owner']['phone'] ?? '',
                'name' => $data['owner']['name'] ?? ''
            ],
            'coordinates' => [
                'lat' => $data['lat'] ?? '',
                'lng' => $data['lng'] ?? ''
            ],
            'scraped_at' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * جلب تفاصيل العقار عبر Web API
     */
    private function getPropertyDetailsViaWebAPI(string $propertyId): ?array {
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
            
            if (json_last_error() !== JSON_ERROR_NONE || empty($data)) {
                return null;
            }
            
            return $this->processPropertyDetailsFromWebAPI($data);
            
        } catch (Throwable $e) {
            Logger::warning('فشل في جلب تفاصيل العقار عبر Web API', [
                'property_id' => $propertyId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * معالجة تفاصيل العقار من Web API
     */
    private function processPropertyDetailsFromWebAPI(array $data): array {
        return [
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'price' => $data['price'] ?? 0,
            'area' => $data['area'] ?? 0,
            'rooms' => $data['rooms'] ?? 0,
            'property_type' => $data['type'] ?? '',
            'location' => $data['location'] ?? '',
            'images' => $data['images'] ?? [],
            'contact' => $data['contact'] ?? [],
            'url' => $data['url'] ?? '',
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
        
        $imageNodes = $xpath->query('//img[contains(@src, "property") or contains(@class, "gallery")]');
        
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
        
        // البحث عن الإيميل
        $emailNodes = $xpath->query('//*[contains(text(), "@")]');
        foreach ($emailNodes as $node) {
            preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $node->textContent, $matches);
            if (!empty($matches)) {
                $contact['emails'][] = $matches[0];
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
                Logger::error('خطأ في حفظ عقار Aqarmap', [
                    'property_id' => $property['id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $saved;
    }
}
?>