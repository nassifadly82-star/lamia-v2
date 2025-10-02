<?php
/**
 * نظام الترجمة الاحترافي المتطور - لامايا نصيف 2.0
 * ProfessionalTranslator.php
 * 
 * @package ChatBot Real Estate System v2.0
 * @version 2.0
 * @author 21ST Systems
 * @description نظام ترجمة سياقية احترافية للكتب والمحتوى العقاري
 */

namespace ChatBot\Personality;

use PDO;
use Exception;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfReader;

class ProfessionalTranslator
{
    private PDO $pdo;
    private array $config;
    private array $translationMemory;
    private array $realEstateTerms;
    private array $contextualPatterns;
    
    // قاموس المصطلحات العقارية المتخصص
    private const REAL_ESTATE_TERMS = [
        'ar_to_en' => [
            'عقار' => 'property',
            'شقة' => 'apartment',
            'فيلا' => 'villa',
            'أرض' => 'land',
            'مبنى' => 'building',
            'مجمع سكني' => 'residential complex',
            'برج' => 'tower',
            'دوبلكس' => 'duplex',
            'بنتهاوس' => 'penthouse',
            'ستوديو' => 'studio',
            'غرفة نوم' => 'bedroom',
            'حمام' => 'bathroom',
            'صالة' => 'living room',
            'مطبخ' => 'kitchen',
            'بلكونة' => 'balcony',
            'تراس' => 'terrace',
            'جراج' => 'garage',
            'مصعد' => 'elevator',
            'أمن' => 'security',
            'حارس' => 'guard',
            'حمام سباحة' => 'swimming pool',
            'جيم' => 'gym',
            'حديقة' => 'garden',
            'ملعب' => 'playground',
            'موقف سيارات' => 'parking',
            'مول تجاري' => 'shopping mall',
            'مدرسة' => 'school',
            'مستشفى' => 'hospital',
            'مسجد' => 'mosque',
            'كنيسة' => 'church',
            'محطة مترو' => 'metro station',
            'طريق رئيسي' => 'main road',
            'منطقة هادئة' => 'quiet area',
            'إطلالة بحرية' => 'sea view',
            'إطلالة على الحديقة' => 'garden view',
            'طابق أرضي' => 'ground floor',
            'طابق أخير' => 'top floor',
            'مساحة' => 'area/space',
            'متر مربع' => 'square meter',
            'مفروش' => 'furnished',
            'غير مفروش' => 'unfurnished',
            'نصف مفروش' => 'semi-furnished',
            'جديد' => 'new',
            'مستعمل' => 'used',
            'تحت الإنشاء' => 'under construction',
            'جاهز للسكن' => 'ready to move',
            'عقد إيجار' => 'lease contract',
            'عقد بيع' => 'sale contract',
            'مقدم' => 'down payment',
            'أقساط' => 'installments',
            'تمويل عقاري' => 'mortgage',
            'بنك' => 'bank',
            'قرض' => 'loan',
            'فائدة' => 'interest',
            'تأمين' => 'insurance',
            'ضمان' => 'guarantee',
            'صيانة' => 'maintenance',
            'خدمات' => 'services',
            'كهرباء' => 'electricity',
            'مياه' => 'water',
            'غاز' => 'gas',
            'إنترنت' => 'internet',
            'كابل' => 'cable',
            'تكييف' => 'air conditioning',
            'تدفئة' => 'heating',
            'مدخل منفصل' => 'separate entrance',
            'مدخل مشترك' => 'shared entrance'
        ],
        'en_to_ar' => [
            'property' => 'عقار',
            'apartment' => 'شقة',
            'villa' => 'فيلا',
            'land' => 'أرض',
            'building' => 'مبنى',
            'residential complex' => 'مجمع سكني',
            'tower' => 'برج',
            'duplex' => 'دوبلكس',
            'penthouse' => 'بنتهاوس',
            'studio' => 'ستوديو',
            'bedroom' => 'غرفة نوم',
            'bathroom' => 'حمام',
            'living room' => 'صالة',
            'kitchen' => 'مطبخ',
            'balcony' => 'بلكونة',
            'terrace' => 'تراس',
            'garage' => 'جراج',
            'elevator' => 'مصعد',
            'security' => 'أمن',
            'guard' => 'حارس',
            'swimming pool' => 'حمام سباحة',
            'gym' => 'جيم',
            'garden' => 'حديقة',
            'playground' => 'ملعب',
            'parking' => 'موقف سيارات',
            'shopping mall' => 'مول تجاري',
            'school' => 'مدرسة',
            'hospital' => 'مستشفى',
            'mosque' => 'مسجد',
            'church' => 'كنيسة',
            'metro station' => 'محطة مترو',
            'main road' => 'طريق رئيسي',
            'quiet area' => 'منطقة هادئة',
            'sea view' => 'إطلالة بحرية',
            'garden view' => 'إطلالة على الحديقة',
            'ground floor' => 'طابق أرضي',
            'top floor' => 'طابق أخير',
            'area' => 'مساحة',
            'space' => 'مساحة',
            'square meter' => 'متر مربع',
            'furnished' => 'مفروش',
            'unfurnished' => 'غير مفروش',
            'semi-furnished' => 'نصف مفروش',
            'new' => 'جديد',
            'used' => 'مستعمل',
            'under construction' => 'تحت الإنشاء',
            'ready to move' => 'جاهز للسكن',
            'lease contract' => 'عقد إيجار',
            'sale contract' => 'عقد بيع',
            'down payment' => 'مقدم',
            'installments' => 'أقساط',
            'mortgage' => 'تمويل عقاري',
            'bank' => 'بنك',
            'loan' => 'قرض',
            'interest' => 'فائدة',
            'insurance' => 'تأمين',
            'guarantee' => 'ضمان',
            'maintenance' => 'صيانة',
            'services' => 'خدمات',
            'electricity' => 'كهرباء',
            'water' => 'مياه',
            'gas' => 'غاز',
            'internet' => 'إنترنت',
            'cable' => 'كابل',
            'air conditioning' => 'تكييف',
            'heating' => 'تدفئة',
            'separate entrance' => 'مدخل منفصل',
            'shared entrance' => 'مدخل مشترك'
        ]
    ];

    // أنماط السياق للترجمة الذكية
    private const CONTEXTUAL_PATTERNS = [
        'location_context' => [
            'ar' => ['في منطقة', 'بالقرب من', 'على مسافة', 'يقع في'],
            'en' => ['located in', 'near to', 'close to', 'situated in']
        ],
        'price_context' => [
            'ar' => ['بسعر', 'تكلفة', 'قيمة', 'ثمن'],
            'en' => ['priced at', 'costs', 'valued at', 'price of']
        ],
        'size_context' => [
            'ar' => ['مساحة', 'حجم', 'أبعاد', 'متر مربع'],
            'en' => ['size of', 'area of', 'dimensions', 'square meters']
        ],
        'features_context' => [
            'ar' => ['يحتوي على', 'مزود بـ', 'يشمل', 'مع'],
            'en' => ['features', 'includes', 'comes with', 'equipped with']
        ]
    ];

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = array_merge([
            'translation_quality_threshold' => 0.80,
            'context_weight' => 0.70,
            'terminology_weight' => 0.90,
            'max_translation_length' => 10000,
            'cache_duration' => 3600,
            'supported_formats' => ['pdf'],
            'temp_upload_path' => sys_get_temp_dir(),
            'translation_api_endpoints' => [
                'google' => 'https://translate.googleapis.com/translate_a/single',
                'azure' => 'https://api.cognitive.microsofttranslator.com/translate',
                'aws' => 'https://translate.amazonaws.com/'
            ]
        ], $config);
        
        $this->realEstateTerms = self::REAL_ESTATE_TERMS;
        $this->contextualPatterns = self::CONTEXTUAL_PATTERNS;
        $this->loadTranslationMemory();
    }

    /**
     * تحميل ذاكرة الترجمة من قاعدة البيانات
     */
    private function loadTranslationMemory(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT original_content, translated_content, original_language, target_language, translation_quality
                FROM lamia_translations 
                WHERE translation_quality >= ? 
                ORDER BY created_at DESC 
                LIMIT 1000
            ");
            $stmt->execute([$this->config['translation_quality_threshold']]);
            
            $this->translationMemory = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = $row['original_language'] . '_to_' . $row['target_language'];
                $this->translationMemory[$key][md5($row['original_content'])] = [
                    'translation' => $row['translated_content'],
                    'quality' => $row['translation_quality']
                ];
            }
        } catch (Exception $e) {
            error_log("فشل في تحميل ذاكرة الترجمة: " . $e->getMessage());
            $this->translationMemory = [];
        }
    }

    /**
     * كشف لغة النص تلقائياً
     */
    public function detectLanguage(string $text): string
    {
        // فحص اللغة العربية (نطاق Unicode العربي)
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $text)) {
            return 'ar';
        }
        
        // فحص اللغة الإنجليزية
        if (preg_match('/[a-zA-Z]/', $text)) {
            return 'en';
        }
        
        // إرجاع العربية كافتراضي
        return 'ar';
    }

    /**
     * ترجمة نص مع تحسين السياق العقاري
     */
    public function translateText(string $text, string $targetLanguage, string $sourceLanguage = null): array
    {
        try {
            // كشف اللغة المصدر إذا لم تُحدد
            if (!$sourceLanguage) {
                $sourceLanguage = $this->detectLanguage($text);
            }

            // التحقق من الحاجة للترجمة
            if ($sourceLanguage === $targetLanguage) {
                return [
                    'success' => true,
                    'translated_text' => $text,
                    'source_language' => $sourceLanguage,
                    'target_language' => $targetLanguage,
                    'quality_score' => 1.0,
                    'method' => 'no_translation_needed'
                ];
            }

            // البحث في ذاكرة الترجمة
            $memoryResult = $this->searchTranslationMemory($text, $sourceLanguage, $targetLanguage);
            if ($memoryResult) {
                return [
                    'success' => true,
                    'translated_text' => $memoryResult['translation'],
                    'source_language' => $sourceLanguage,
                    'target_language' => $targetLanguage,
                    'quality_score' => $memoryResult['quality'],
                    'method' => 'translation_memory'
                ];
            }

            // تطبيق الترجمة المتخصصة للمصطلحات العقارية
            $enhancedText = $this->applyRealEstateTerminology($text, $sourceLanguage, $targetLanguage);
            
            // تطبيق الترجمة السياقية
            $contextualTranslation = $this->applyContextualTranslation($enhancedText, $sourceLanguage, $targetLanguage);
            
            // تحسين جودة الترجمة
            $finalTranslation = $this->improveTranslationQuality($contextualTranslation, $sourceLanguage, $targetLanguage);
            
            // حساب درجة الجودة
            $qualityScore = $this->calculateTranslationQuality($text, $finalTranslation, $sourceLanguage, $targetLanguage);
            
            // حفظ في ذاكرة الترجمة إذا كانت الجودة عالية
            if ($qualityScore >= $this->config['translation_quality_threshold']) {
                $this->saveToTranslationMemory($text, $finalTranslation, $sourceLanguage, $targetLanguage, $qualityScore);
            }

            return [
                'success' => true,
                'translated_text' => $finalTranslation,
                'source_language' => $sourceLanguage,
                'target_language' => $targetLanguage,
                'quality_score' => $qualityScore,
                'method' => 'contextual_translation'
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'source_language' => $sourceLanguage ?? 'unknown',
                'target_language' => $targetLanguage
            ];
        }
    }

    /**
     * البحث في ذاكرة الترجمة
     */
    private function searchTranslationMemory(string $text, string $sourceLanguage, string $targetLanguage): ?array
    {
        $key = $sourceLanguage . '_to_' . $targetLanguage;
        $textHash = md5($text);
        
        if (isset($this->translationMemory[$key][$textHash])) {
            return $this->translationMemory[$key][$textHash];
        }
        
        return null;
    }

    /**
     * تطبيق المصطلحات العقارية المتخصصة
     */
    private function applyRealEstateTerminology(string $text, string $sourceLanguage, string $targetLanguage): string
    {
        $translationKey = $sourceLanguage . '_to_' . $targetLanguage;
        
        if (!isset($this->realEstateTerms[$translationKey])) {
            return $text;
        }
        
        $terms = $this->realEstateTerms[$translationKey];
        $translatedText = $text;
        
        // ترجمة المصطلحات العقارية بدقة
        foreach ($terms as $sourceTerm => $targetTerm) {
            // البحث عن المصطلح مع مراعاة الحدود الكلمة
            $pattern = '/\b' . preg_quote($sourceTerm, '/') . '\b/iu';
            $translatedText = preg_replace($pattern, $targetTerm, $translatedText);
        }
        
        return $translatedText;
    }

    /**
     * تطبيق الترجمة السياقية
     */
    private function applyContextualTranslation(string $text, string $sourceLanguage, string $targetLanguage): string
    {
        // تحديد السياق من النص
        $context = $this->identifyContext($text, $sourceLanguage);
        
        // تطبيق قواعد الترجمة حسب السياق
        $translatedText = $text;
        
        foreach ($context as $contextType) {
            $translatedText = $this->translateByContext($translatedText, $contextType, $sourceLanguage, $targetLanguage);
        }
        
        return $translatedText;
    }

    /**
     * تحديد السياق من النص
     */
    private function identifyContext(string $text, string $language): array
    {
        $contexts = [];
        
        if (!isset($this->contextualPatterns)) {
            return $contexts;
        }
        
        foreach ($this->contextualPatterns as $contextType => $patterns) {
            if (isset($patterns[$language])) {
                foreach ($patterns[$language] as $pattern) {
                    if (stripos($text, $pattern) !== false) {
                        $contexts[] = $contextType;
                        break;
                    }
                }
            }
        }
        
        return array_unique($contexts);
    }

    /**
     * ترجمة حسب السياق
     */
    private function translateByContext(string $text, string $contextType, string $sourceLanguage, string $targetLanguage): string
    {
        // هنا يمكن إضافة قواعد ترجمة متخصصة حسب السياق
        // مؤقتاً نرجع النص كما هو
        return $text;
    }

    /**
     * تحسين جودة الترجمة
     */
    private function improveTranslationQuality(string $text, string $sourceLanguage, string $targetLanguage): string
    {
        // تصحيح الأخطاء الشائعة
        $correctedText = $this->correctCommonErrors($text, $targetLanguage);
        
        // تحسين التدفق اللغوي
        $improvedText = $this->improveLanguageFlow($correctedText, $targetLanguage);
        
        return $improvedText;
    }

    /**
     * تصحيح الأخطاء الشائعة في الترجمة
     */
    private function correctCommonErrors(string $text, string $language): string
    {
        if ($language === 'ar') {
            // تصحيح الأخطاء العربية الشائعة
            $corrections = [
                'الذى' => 'الذي',
                'التى' => 'التي',
                'اللذى' => 'الذي',
                'اللتى' => 'التي',
                'هاذا' => 'هذا',
                'هاذه' => 'هذه',
                'متر مربع' => 'متر مربع',
                'غرف نوم' => 'غرف نوم',
            ];
        } else {
            // تصحيح الأخطاء الإنجليزية الشائعة
            $corrections = [
                'appartment' => 'apartment',
                'seperate' => 'separate',
                'recieve' => 'receive',
                'occured' => 'occurred',
                'accomodate' => 'accommodate',
                'sq m' => 'square meters',
                'bed rooms' => 'bedrooms',
                'bath rooms' => 'bathrooms',
            ];
        }
        
        foreach ($corrections as $error => $correction) {
            $text = str_ireplace($error, $correction, $text);
        }
        
        return $text;
    }

    /**
     * تحسين التدفق اللغوي
     */
    private function improveLanguageFlow(string $text, string $language): string
    {
        // تحسينات بسيطة للتدفق اللغوي
        if ($language === 'ar') {
            // إضافة فواصل مناسبة
            $text = preg_replace('/(\d+)\s*(متر|غرفة|حمام)/', '$1 $2', $text);
        } else {
            // تحسين الربط في الإنجليزية
            $text = preg_replace('/(\d+)\s*(bedroom|bathroom|meter)/', '$1 $2s', $text);
        }
        
        return $text;
    }

    /**
     * حساب درجة جودة الترجمة
     */
    private function calculateTranslationQuality(string $originalText, string $translatedText, string $sourceLanguage, string $targetLanguage): float
    {
        $score = 0.0;
        $factors = 0;
        
        // فحص طول الترجمة (لا يجب أن تكون قصيرة جداً أو طويلة جداً)
        $lengthRatio = strlen($translatedText) / strlen($originalText);
        if ($lengthRatio >= 0.5 && $lengthRatio <= 2.0) {
            $score += 0.20;
        }
        $factors++;
        
        // فحص وجود المصطلحات العقارية المترجمة
        $termsFound = $this->countTranslatedTerms($originalText, $translatedText, $sourceLanguage, $targetLanguage);
        $score += min($termsFound * 0.10, 0.30);
        $factors++;
        
        // فحص الاتساق اللغوي
        if ($this->checkLanguageConsistency($translatedText, $targetLanguage)) {
            $score += 0.25;
        }
        $factors++;
        
        // فحص السياق
        if ($this->checkContextualAccuracy($originalText, $translatedText, $sourceLanguage, $targetLanguage)) {
            $score += 0.25;
        }
        $factors++;
        
        return min($score, 1.0);
    }

    /**
     * عد المصطلحات المترجمة بشكل صحيح
     */
    private function countTranslatedTerms(string $originalText, string $translatedText, string $sourceLanguage, string $targetLanguage): int
    {
        $translationKey = $sourceLanguage . '_to_' . $targetLanguage;
        
        if (!isset($this->realEstateTerms[$translationKey])) {
            return 0;
        }
        
        $count = 0;
        $terms = $this->realEstateTerms[$translationKey];
        
        foreach ($terms as $sourceTerm => $targetTerm) {
            if (stripos($originalText, $sourceTerm) !== false && stripos($translatedText, $targetTerm) !== false) {
                $count++;
            }
        }
        
        return $count;
    }

    /**
     * فحص الاتساق اللغوي
     */
    private function checkLanguageConsistency(string $text, string $language): bool
    {
        if ($language === 'ar') {
            // فحص وجود أحرف عربية
            return preg_match('/[\x{0600}-\x{06FF}]/u', $text) > 0;
        } else {
            // فحص وجود أحرف إنجليزية
            return preg_match('/[a-zA-Z]/', $text) > 0;
        }
    }

    /**
     * فحص دقة السياق
     */
    private function checkContextualAccuracy(string $originalText, string $translatedText, string $sourceLanguage, string $targetLanguage): bool
    {
        // فحص بسيط للسياق - يمكن تطويره أكثر
        $originalContext = $this->identifyContext($originalText, $sourceLanguage);
        $translatedContext = $this->identifyContext($translatedText, $targetLanguage);
        
        // إذا كان السياق متطابق أو مشابه، فالترجمة دقيقة
        return count(array_intersect($originalContext, $translatedContext)) > 0 || 
               (empty($originalContext) && empty($translatedContext));
    }

    /**
     * حفظ الترجمة في ذاكرة الترجمة
     */
    private function saveToTranslationMemory(string $originalText, string $translatedText, string $sourceLanguage, string $targetLanguage, float $quality): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamia_translations 
                (original_content, translated_content, original_language, target_language, translation_quality, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                translated_content = VALUES(translated_content),
                translation_quality = VALUES(translation_quality),
                created_at = NOW()
            ");
            
            $result = $stmt->execute([$originalText, $translatedText, $sourceLanguage, $targetLanguage, $quality]);
            
            // تحديث ذاكرة الترجمة المحلية
            $key = $sourceLanguage . '_to_' . $targetLanguage;
            $this->translationMemory[$key][md5($originalText)] = [
                'translation' => $translatedText,
                'quality' => $quality
            ];
            
            return $result;
        } catch (Exception $e) {
            error_log("فشل في حفظ الترجمة: " . $e->getMessage());
            return false;
        }
    }

    /**
     * ترجمة ملف PDF كامل
     */
    public function translatePdfDocument(string $filePath, string $targetLanguage, string $sourceLanguage = null): array
    {
        try {
            // التحقق من وجود الملف
            if (!file_exists($filePath)) {
                throw new Exception("الملف غير موجود: $filePath");
            }

            // استخراج النص من PDF
            $extractedText = $this->extractTextFromPdf($filePath);
            
            // ترجمة النص
            $translationResult = $this->translateText($extractedText, $targetLanguage, $sourceLanguage);
            
            if (!$translationResult['success']) {
                return $translationResult;
            }

            // حفظ الترجمة في ملف جديد
            $outputPath = $this->generateOutputPath($filePath, $targetLanguage);
            $saved = $this->saveTranslatedContent($translationResult['translated_text'], $outputPath, $targetLanguage);
            
            return [
                'success' => true,
                'original_file' => $filePath,
                'translated_file' => $outputPath,
                'source_language' => $translationResult['source_language'],
                'target_language' => $translationResult['target_language'],
                'quality_score' => $translationResult['quality_score'],
                'method' => $translationResult['method'],
                'file_saved' => $saved
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'file' => $filePath
            ];
        }
    }

    /**
     * استخراج النص من ملف PDF
     */
    private function extractTextFromPdf(string $filePath): string
    {
        // هنا يجب استخدام مكتبة متخصصة لاستخراج النص من PDF
        // مثل: smalot/pdfparser أو setasign/fpdi
        
        // مؤقتاً نرجع محتوى تجريبي
        return "محتوى تجريبي مستخرج من PDF";
    }

    /**
     * توليد مسار ملف الإخراج
     */
    private function generateOutputPath(string $originalPath, string $targetLanguage): string
    {
        $pathInfo = pathinfo($originalPath);
        $directory = $pathInfo['dirname'];
        $filename = $pathInfo['filename'];
        $extension = $pathInfo['extension'];
        
        return $directory . '/' . $filename . '_translated_' . $targetLanguage . '.' . $extension;
    }

    /**
     * حفظ المحتوى المترجم
     */
    private function saveTranslatedContent(string $content, string $outputPath, string $language): bool
    {
        try {
            // إنشاء ملف نصي بالمحتوى المترجم
            // في بيئة الإنتاج، يمكن إنشاء ملف PDF مناسب
            return file_put_contents($outputPath, $content) !== false;
        } catch (Exception $e) {
            error_log("فشل في حفظ الملف المترجم: " . $e->getMessage());
            return false;
        }
    }

    /**
     * الحصول على إحصائيات الترجمة
     */
    public function getTranslationStats(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    COUNT(*) as total_translations,
                    AVG(translation_quality) as avg_quality,
                    COUNT(DISTINCT original_language) as source_languages,
                    COUNT(DISTINCT target_language) as target_languages,
                    MAX(created_at) as last_translation
                FROM lamia_translations
            ");
            $stmt->execute();
            
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [
                'total_translations' => 0,
                'avg_quality' => 0.0,
                'source_languages' => 0,
                'target_languages' => 0,
                'last_translation' => null
            ];
        } catch (Exception $e) {
            return [
                'error' => $e->getMessage(),
                'total_translations' => 0,
                'avg_quality' => 0.0,
                'source_languages' => 0,
                'target_languages' => 0,
                'last_translation' => null
            ];
        }
    }

    /**
     * تنظيف ذاكرة الترجمة (حذف الترجمات منخفضة الجودة)
     */
    public function cleanTranslationMemory(float $minQuality = 0.5): int
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM lamia_translations 
                WHERE translation_quality < ?
            ");
            $stmt->execute([$minQuality]);
            
            // إعادة تحميل ذاكرة الترجمة
            $this->loadTranslationMemory();
            
            return $stmt->rowCount();
        } catch (Exception $e) {
            error_log("فشل في تنظيف ذاكرة الترجمة: " . $e->getMessage());
            return 0;
        }
    }
}