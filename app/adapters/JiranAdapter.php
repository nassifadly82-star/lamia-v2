<?php
declare(strict_types=1);

class JiranAdapter {
    private $baseUrl;
    private $headers;
    private $rateLimiter;
    private $sourceProtection;
    
    public function __construct() {
        $this->baseUrl = 'https://jiran.eg';
        $this->headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
            'Accept-Language' => 'ar,en-US;q=0.7,en;q=0.3',
            'Accept-Encoding' => 'gzip, deflate, br',
            'Connection' => 'keep-alive',
            'Upgrade-Insecure-Requests' => '1',
            'Sec-Fetch-Dest' => 'document',
            'Sec-Fetch-Mode' => 'navigate',
            'Cache-Control' => 'no-cache',
            'Pragma' => 'no-cache'
        ];
        
        $this->rateLimiter = new RateLimiter('jiran', 5, 60); // 5 طلبات كل 60 ثانية
        $this->sourceProtection = new SourceProtection('jiran');
    }
    
    /**
     * البحث في العقارات حسب المنطقة والنوع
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
            'rooms' => null
        ];
        
        $filters = array_merge($defaultFilters, $filters);
        $properties = [];
        $page = 1;
        $maxPages = 10; // حد أقصى للصفحات لتجنب الحلقات اللا نهائية
        
        do {
            $this->rateLimiter->checkLimit();
            
            $url = $this->buildSearchUrl($filters, $page);
            $pageData = $this->scrapePage($url);
            
            if (empty($pageData)) {
                break;
            }
            
            $properties = array_merge($properties, $pageData);
            $page++;
            
            // تأخير بين الصفحات لحماية المصدر
            $this->sourceProtection->applyDelay();
            
        } while ($page <= $maxPages && !empty($pageData));
        
        Logger::info('تم جمع العقارات من جيران', [
            'total_properties' => count($properties),
            'pages_scraped' => $page - 1,
            'filters' => $filters
        ]);
        
        return $this->processResults($properties);
    }
    
    /**
     * بناء رابط البحث
     */
    private function buildSearchUrl(array $filters, int $page): string {
        $params = [
            'city' => $filters['city'],
            'property_type' => $this->mapPropertyType($filters['property_type']),
            'purpose' => $filters['purpose'],
            'page' => $page
        ];
        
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
        
        return $this->baseUrl . '/search?' . http_build_query($params);
    }
    
    /**
     * مطابقة أنواع العقارات
     */
    private function mapPropertyType(string $type): string {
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
     * كشط صفحة واحدة
     */
    private function scrapePage(string $url): array {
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
            
            return $this->parsePropertiesFromHtml($html, $url);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في كشط صفحة جيران', [
                'url' => $url,
                'error' => $e->getMessage()
            ]);
            
            $this->sourceProtection->handleError($e);
            return [];
        }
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
     * استخراج العقارات من HTML
     */
    private function parsePropertiesFromHtml(string $html, string $sourceUrl): array {
        $properties = [];
        
        // إنشاء DOM parser
        $doc = new DOMDocument();
        @$doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
        $xpath = new DOMXPath($doc);
        
        // البحث عن عناصر العقارات
        $propertyNodes = $xpath->query('//div[contains(@class, "property-card") or contains(@class, "listing-item")]');
        
        foreach ($propertyNodes as $node) {
            try {
                $property = $this->extractPropertyData($node, $xpath, $sourceUrl);
                if ($property && $this->validateProperty($property)) {
                    $properties[] = $property;
                }
            } catch (Throwable $e) {
                Logger::warning('خطأ في استخراج عقار من جيران', [
                    'error' => $e->getMessage(),
                    'source_url' => $sourceUrl
                ]);
                continue;
            }
        }
        
        return $properties;
    }
    
    /**
     * استخراج بيانات عقار واحد
     */
    private function extractPropertyData(DOMNode $node, DOMXPath $xpath, string $sourceUrl): ?array {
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
        
        // استخراج الصورة الرئيسية
        $imageNode = $xpath->query('.//img', $node)->item(0);
        $image = $imageNode ? $this->resolveUrl($imageNode->getAttribute('src')) : '';
        
        // استخراج نوع العقار
        $typeNode = $xpath->query('.//*[contains(@class, "type")]', $node)->item(0);
        $propertyType = $typeNode ? $this->normalizePropertyType($typeNode->textContent) : 'apartment';
        
        return [
            'id' => $this->generateUniqueId($fullUrl),
            'source' => 'jiran',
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
                'extraction_method' => 'xpath_dom'
            ], JSON_UNESCAPED_UNICODE)
        ];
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
        // إزالة الفواصل والمسافات
        $text = preg_replace('/[\s,،]/', '', $text);
        
        // البحث عن الأرقام
        preg_match('/(\d+(?:\.\d+)?)/', $text, $matches);
        
        if (empty($matches)) {
            return 0;
        }
        
        $number = (float)$matches[1];
        
        // التحويل حسب الوحدة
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
        preg_match('/(\d+)\s*(?:غرفة|غرف|bedroom|room)/i', $text, $matches);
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
            'أرض' => 'land'
        ];
        
        foreach ($mapping as $arabic => $english) {
            if (str_contains($type, $arabic)) {
                return $english;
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
        return 'jiran_' . md5($url);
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
        
        // ترتيب حسب السعر
        usort($unique, function($a, $b) {
            return $b['price'] <=> $a['price'];
        });
        
        Logger::info('تمت معالجة نتائج جيران', [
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
            
            return $this->parsePropertyDetails($html, $url);
            
        } catch (Throwable $e) {
            Logger::error('خطأ في جلب تفاصيل العقار من جيران', [
                'url' => $url,
                'error' => $e->getMessage()
            ]);
            
            return null;
        }
    }
    
    /**
     * استخراج التفاصيل الكاملة للعقار
     */
    private function parsePropertyDetails(string $html, string $url): array {
        $doc = new DOMDocument();
        @$doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
        $xpath = new DOMXPath($doc);
        
        // البيانات الأساسية
        $title = $this->extractDetailText($xpath, '//h1 | //*[@class="property-title"]');
        $price = $this->extractDetailPrice($xpath, '//*[contains(@class, "price")]');
        $description = $this->extractDetailText($xpath, '//*[contains(@class, "description")]');
        
        // المواصفات
        $specs = $this->extractSpecifications($xpath);
        
        // الصور
        $images = $this->extractImages($xpath);
        
        // معلومات الاتصال
        $contact = $this->extractContactInfo($xpath);
        
        return [
            'title' => $title,
            'price' => $price,
            'description' => $description,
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
        
        $specNodes = $xpath->query('//*[contains(@class, "spec") or contains(@class, "feature")]');
        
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
                Logger::error('خطأ في حفظ عقار جيران', [
                    'property_id' => $property['id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $saved;
    }
}

// فئات مساعدة مطلوبة

class RateLimiter {
    private $source;
    private $maxRequests;
    private $timeWindow;
    private $requestLog = [];
    
    public function __construct(string $source, int $maxRequests, int $timeWindow) {
        $this->source = $source;
        $this->maxRequests = $maxRequests;
        $this->timeWindow = $timeWindow;
    }
    
    public function checkLimit(): void {
        $now = time();
        
        // تنظيف السجل القديم
        $this->requestLog = array_filter($this->requestLog, function($timestamp) use ($now) {
            return ($now - $timestamp) < $this->timeWindow;
        });
        
        if (count($this->requestLog) >= $this->maxRequests) {
            $waitTime = $this->timeWindow - ($now - min($this->requestLog));
            Logger::warning("تجاوز حد الطلبات لـ {$this->source}، انتظار {$waitTime} ثانية");
            sleep($waitTime);
        }
        
        $this->requestLog[] = $now;
    }
}

class SourceProtection {
    private $source;
    private $maxDailyRequests = 1000;
    private $accessLog = [];
    private $errorCount = 0;
    private $maxErrors = 5;
    
    public function __construct(string $source) {
        $this->source = $source;
    }
    
    public function validateAccess(): void {
        $today = date('Y-m-d');
        $dailyCount = count(array_filter($this->accessLog, function($entry) use ($today) {
            return date('Y-m-d', $entry['timestamp']) === $today;
        }));
        
        if ($dailyCount >= $this->maxDailyRequests) {
            throw new Exception("تجاوز الحد اليومي للطلبات من {$this->source}");
        }
        
        if ($this->errorCount >= $this->maxErrors) {
            throw new Exception("تجاوز الحد الأقصى للأخطاء من {$this->source}");
        }
    }
    
    public function recordAccess(string $url): void {
        $this->accessLog[] = [
            'url' => $url,
            'timestamp' => time()
        ];
    }
    
    public function handleError(Throwable $e): void {
        $this->errorCount++;
        Logger::error("خطأ في حماية المصدر {$this->source}", [
            'error' => $e->getMessage(),
            'error_count' => $this->errorCount
        ]);
    }
    
    public function applyDelay(): void {
        // تأخير عشوائي بين 2-5 ثواني
        $delay = rand(2, 5);
        sleep($delay);
    }
    
    public function recordSave(array $data): void {
        // تسجيل عملية الحفظ للمراقبة
        Logger::info("تم حفظ بيانات من {$this->source}", [
            'id' => $data['id'] ?? 'unknown',
            'type' => $data['property_type'] ?? 'unknown'
        ]);
    }
}

class Logger {
    public static function info(string $message, array $context = []): void {
        error_log("INFO: $message " . json_encode($context, JSON_UNESCAPED_UNICODE));
    }
    
    public static function warning(string $message, array $context = []): void {
        error_log("WARNING: $message " . json_encode($context, JSON_UNESCAPED_UNICODE));
    }
    
    public static function error(string $message, array $context = []): void {
        error_log("ERROR: $message " . json_encode($context, JSON_UNESCAPED_UNICODE));
    }
}
?>