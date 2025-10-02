<?php
/**
 * نظام معالجة الكتب - لامايا نصيف 2.0
 * Book Processing System
 * 
 * نظام متكامل لمعالجة وتحليل الكتب وتحويلها إلى معرفة قابلة للاستخدام
 * يعمل بتكامل كامل مع LamaiaAdvancedSystem وقاعدة البيانات
 * 
 * @package    LamiaNassif
 * @subpackage Personality
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

namespace Lamaia\Core;

// التأكد من تحميل الملفات الأساسية
$APP = dirname(__DIR__) . '/app';
if (!class_exists('DB')) {
    require_once $APP . '/DB.php';
}
if (!class_exists('Logger')) {
    require_once $APP . '/Logger.php';
}
if (!class_exists('Helpers')) {
    require_once $APP . '/Helpers.php';
}

use PDO;
use Exception;
use Logger;
use Helpers;

/**
 * فئة معالجة الكتب
 * 
 * تدير استيراد ومعالجة وتحليل الكتب لبناء قاعدة معرفة لامايا
 * تعمل مع جدول lamaia_books_knowledge في قاعدة البيانات
 */
class BookProcessor
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var string مسار مجلد الكتب */
    private string $booksDirectory;
    
    /** @var array إحصائيات المعالجة */
    private array $processingStats = [];
    
    /** @var int الحد الأقصى لحجم الملف (50 MB) */
    private const MAX_FILE_SIZE = 52428800;
    
    /** @var array الامتدادات المدعومة */
    private const SUPPORTED_FORMATS = ['pdf', 'txt', 'epub', 'docx'];
    
    /** @var int عدد الكلمات في الجزء الواحد */
    private const CHUNK_SIZE = 500;
    
    /**
     * أنواع المحتوى
     */
    public const CONTENT_TYPES = [
        'real_estate' => 'عقارات',
        'psychology' => 'علم نفس',
        'business' => 'أعمال',
        'communication' => 'تواصل',
        'sales' => 'مبيعات',
        'personal_development' => 'تطوير ذاتي',
        'biography' => 'سيرة ذاتية',
        'general_knowledge' => 'معرفة عامة'
    ];
    
    /**
     * المنشئ
     * 
     * @param PDO $pdo اتصال قاعدة البيانات
     */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->booksDirectory = dirname(__DIR__) . '/storage/training_books';
        
        // التأكد من وجود المجلد
        if (!is_dir($this->booksDirectory)) {
            @mkdir($this->booksDirectory, 0755, true);
        }
        
        Logger::info('BookProcessor initialized', [
            'books_directory' => $this->booksDirectory
        ]);
    }
    
    // ==================================================
    // وظائف رفع ومعالجة الكتب
    // ==================================================
    
    /**
     * رفع ومعالجة كتاب جديد
     * 
     * @param array $file معلومات الملف من $_FILES
     * @param string $title عنوان الكتاب
     * @param string $author المؤلف
     * @param string $language اللغة
     * @param string $category الفئة
     * @param array $tags الوسوم
     * @return array نتيجة المعالجة
     */
    public function uploadAndProcessBook(
        array $file,
        string $title,
        string $author,
        string $language = 'ar',
        string $category = 'general_knowledge',
        array $tags = []
    ): array {
        try {
            // التحقق من صحة الملف
            $validation = $this->validateFile($file);
            if (!$validation['valid']) {
                throw new Exception($validation['error']);
            }
            
            // حفظ الملف
            $savedFile = $this->saveFile($file);
            if (!$savedFile['success']) {
                throw new Exception($savedFile['error']);
            }
            
            $filePath = $savedFile['path'];
            $fileName = $savedFile['filename'];
            
            // حفظ معلومات الكتاب في قاعدة البيانات
            $bookId = $this->saveBookMetadata(
                $title,
                $author,
                $language,
                $category,
                $fileName,
                $filePath,
                $tags
            );
            
            if ($bookId === 0) {
                throw new Exception('فشل في حفظ معلومات الكتاب');
            }
            
            // استخراج النص من الملف
            $extractedText = $this->extractText($filePath, $validation['extension']);
            
            if (empty($extractedText)) {
                throw new Exception('فشل في استخراج النص من الكتاب');
            }
            
            // معالجة وتخزين المحتوى
            $processResult = $this->processBookContent(
                $bookId,
                $extractedText,
                $language
            );
            
            // تحديث حالة الكتاب
            $this->updateBookStatus($bookId, 'processed', $processResult['chunks_count']);
            
            Logger::info('Book processed successfully', [
                'book_id' => $bookId,
                'title' => $title,
                'chunks' => $processResult['chunks_count']
            ]);
            
            return [
                'success' => true,
                'book_id' => $bookId,
                'chunks_count' => $processResult['chunks_count'],
                'keywords_count' => $processResult['keywords_count'],
                'message' => 'تم معالجة الكتاب بنجاح'
            ];
            
        } catch (Exception $e) {
            Logger::error('Failed to process book', [
                'error' => $e->getMessage(),
                'title' => $title
            ]);
            
            // حذف الملف في حالة الفشل
            if (isset($filePath) && file_exists($filePath)) {
                @unlink($filePath);
            }
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * معالجة كتاب موجود بالفعل
     * 
     * @param int $bookId معرّف الكتاب
     * @return array نتيجة المعالجة
     */
    public function reprocessBook(int $bookId): array
    {
        try {
            // جلب معلومات الكتاب
            $stmt = $this->pdo->prepare("
                SELECT 
                    id,
                    book_title,
                    book_language,
                    file_path
                FROM lamaia_books_knowledge
                WHERE id = :id
            ");
            
            $stmt->execute([':id' => $bookId]);
            $book = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$book) {
                throw new Exception('الكتاب غير موجود');
            }
            
            if (!file_exists($book['file_path'])) {
                throw new Exception('ملف الكتاب غير موجود');
            }
            
            // حذف المحتوى القديم
            $this->deleteBookContent($bookId);
            
            // استخراج النص
            $extension = pathinfo($book['file_path'], PATHINFO_EXTENSION);
            $extractedText = $this->extractText($book['file_path'], $extension);
            
            if (empty($extractedText)) {
                throw new Exception('فشل في استخراج النص');
            }
            
            // معالجة المحتوى
            $processResult = $this->processBookContent(
                $bookId,
                $extractedText,
                $book['book_language']
            );
            
            // تحديث الحالة
            $this->updateBookStatus($bookId, 'processed', $processResult['chunks_count']);
            
            return [
                'success' => true,
                'book_id' => $bookId,
                'chunks_count' => $processResult['chunks_count'],
                'message' => 'تمت إعادة معالجة الكتاب بنجاح'
            ];
            
        } catch (Exception $e) {
            Logger::error('Failed to reprocess book', [
                'error' => $e->getMessage(),
                'book_id' => $bookId
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // ==================================================
    // وظائف استخراج ومعالجة النص
    // ==================================================
    
    /**
     * استخراج النص من الملف حسب نوعه
     * 
     * @param string $filePath مسار الملف
     * @param string $extension امتداد الملف
     * @return string النص المستخرج
     */
    private function extractText(string $filePath, string $extension): string
    {
        try {
            switch ($extension) {
                case 'txt':
                    return $this->extractFromTxt($filePath);
                    
                case 'pdf':
                    return $this->extractFromPdf($filePath);
                    
                case 'docx':
                    return $this->extractFromDocx($filePath);
                    
                case 'epub':
                    return $this->extractFromEpub($filePath);
                    
                default:
                    throw new Exception("صيغة غير مدعومة: {$extension}");
            }
            
        } catch (Exception $e) {
            Logger::error('Failed to extract text', [
                'error' => $e->getMessage(),
                'file' => $filePath
            ]);
            return '';
        }
    }
    
    /**
     * استخراج النص من ملف TXT
     * 
     * @param string $filePath مسار الملف
     * @return string النص المستخرج
     */
    private function extractFromTxt(string $filePath): string
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return '';
        }
        
        // تنظيف النص
        $content = $this->cleanText($content);
        
        return $content;
    }
    
    /**
     * استخراج النص من ملف PDF
     * 
     * @param string $filePath مسار الملف
     * @return string النص المستخرج
     */
    private function extractFromPdf(string $filePath): string
    {
        // محاولة استخدام pdftotext إذا كان متوفراً
        if (function_exists('shell_exec')) {
            $output = shell_exec("pdftotext " . escapeshellarg($filePath) . " -");
            if (!empty($output)) {
                return $this->cleanText($output);
            }
        }
        
        // محاولة بديلة: قراءة بسيطة للـ PDF
        $content = file_get_contents($filePath);
        if ($content === false) {
            return '';
        }
        
        // استخراج النص البسيط من PDF (طريقة أساسية)
        $text = '';
        if (preg_match_all('/\((.*?)\)/s', $content, $matches)) {
            $text = implode(' ', $matches[1]);
        }
        
        return $this->cleanText($text);
    }
    
    /**
     * استخراج النص من ملف DOCX
     * 
     * @param string $filePath مسار الملف
     * @return string النص المستخرج
     */
    private function extractFromDocx(string $filePath): string
    {
        $text = '';
        
        try {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                
                if ($xml) {
                    $text = strip_tags($xml);
                }
            }
        } catch (Exception $e) {
            Logger::error('Failed to extract from DOCX', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $this->cleanText($text);
    }
    
    /**
     * استخراج النص من ملف EPUB
     * 
     * @param string $filePath مسار الملف
     * @return string النص المستخرج
     */
    private function extractFromEpub(string $filePath): string
    {
        $text = '';
        
        try {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) === true) {
                // EPUB هو ملف ZIP يحتوي على ملفات HTML/XHTML
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $filename = $zip->getNameIndex($i);
                    if (preg_match('/\.(html|xhtml)$/i', $filename)) {
                        $content = $zip->getFromIndex($i);
                        if ($content) {
                            $text .= strip_tags($content) . "\n";
                        }
                    }
                }
                $zip->close();
            }
        } catch (Exception $e) {
            Logger::error('Failed to extract from EPUB', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $this->cleanText($text);
    }
    
    /**
     * تنظيف النص من الأحرف الخاصة والتنسيقات
     * 
     * @param string $text النص الأصلي
     * @return string النص النظيف
     */
    private function cleanText(string $text): string
    {
        // تحويل الترميز إلى UTF-8
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'auto');
        }
        
        // إزالة أحرف التحكم
        $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text);
        
        // توحيد المسافات
        $text = preg_replace('/\s+/u', ' ', $text);
        
        // إزالة المسافات من البداية والنهاية
        $text = trim($text);
        
        return $text;
    }
    
    /**
     * معالجة محتوى الكتاب وتقسيمه إلى أجزاء
     * 
     * @param int $bookId معرّف الكتاب
     * @param string $text النص الكامل
     * @param string $language اللغة
     * @return array نتيجة المعالجة
     */
    private function processBookContent(int $bookId, string $text, string $language): array
    {
        try {
            // تقسيم النص إلى جمل
            $sentences = $this->splitIntoSentences($text, $language);
            
            // تجميع الجمل في أجزاء
            $chunks = $this->createChunks($sentences, self::CHUNK_SIZE);
            
            $chunksCount = 0;
            $totalKeywords = 0;
            
            // معالجة كل جزء
            foreach ($chunks as $index => $chunk) {
                // استخراج الكلمات المفتاحية
                $keywords = $this->extractKeywords($chunk, $language);
                $totalKeywords += count($keywords);
                
                // حساب الأهمية
                $importance = $this->calculateChunkImportance($chunk, $keywords);
                
                // حفظ الجزء
                $saved = $this->saveChunk(
                    $bookId,
                    $index,
                    $chunk,
                    $keywords,
                    $importance,
                    $language
                );
                
                if ($saved) {
                    $chunksCount++;
                }
            }
            
            return [
                'chunks_count' => $chunksCount,
                'keywords_count' => $totalKeywords
            ];
            
        } catch (Exception $e) {
            Logger::error('Failed to process book content', [
                'error' => $e->getMessage(),
                'book_id' => $bookId
            ]);
            
            return [
                'chunks_count' => 0,
                'keywords_count' => 0
            ];
        }
    }
    
    /**
     * تقسيم النص إلى جمل
     * 
     * @param string $text النص
     * @param string $language اللغة
     * @return array مصفوفة الجمل
     */
    private function splitIntoSentences(string $text, string $language): array
    {
        if ($language === 'ar') {
            // تقسيم حسب علامات الترقيم العربية
            $sentences = preg_split('/[.!?؟،。]+/u', $text);
        } else {
            // تقسيم حسب علامات الترقيم الإنجليزية
            $sentences = preg_split('/[.!?]+/', $text);
        }
        
        // تنظيف وفلترة الجمل
        $sentences = array_map('trim', $sentences);
        $sentences = array_filter($sentences, function($s) {
            return strlen($s) > 20; // جمل أطول من 20 حرف فقط
        });
        
        return array_values($sentences);
    }
    
    /**
     * تجميع الجمل في أجزاء
     * 
     * @param array $sentences الجمل
     * @param int $chunkSize عدد الكلمات في الجزء
     * @return array الأجزاء
     */
    private function createChunks(array $sentences, int $chunkSize): array
    {
        $chunks = [];
        $currentChunk = '';
        $wordCount = 0;
        
        foreach ($sentences as $sentence) {
            $sentenceWords = str_word_count($sentence);
            
            if ($wordCount + $sentenceWords > $chunkSize && !empty($currentChunk)) {
                $chunks[] = trim($currentChunk);
                $currentChunk = '';
                $wordCount = 0;
            }
            
            $currentChunk .= ' ' . $sentence;
            $wordCount += $sentenceWords;
        }
        
        // إضافة الجزء الأخير
        if (!empty($currentChunk)) {
            $chunks[] = trim($currentChunk);
        }
        
        return $chunks;
    }
    
    /**
     * استخراج الكلمات المفتاحية
     * 
     * @param string $text النص
     * @param string $language اللغة
     * @return array الكلمات المفتاحية
     */
    private function extractKeywords(string $text, string $language): array
    {
        // تحويل إلى أحرف صغيرة
        $text = mb_strtolower($text);
        
        // استخراج الكلمات
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);
        $words = $matches[0];
        
        // إزالة الكلمات الشائعة (stop words)
        $stopWords = $this->getStopWords($language);
        $words = array_filter($words, function($word) use ($stopWords) {
            return !in_array($word, $stopWords) && mb_strlen($word) > 2;
        });
        
        // حساب تكرار الكلمات
        $wordCounts = array_count_values($words);
        
        // ترتيب حسب التكرار
        arsort($wordCounts);
        
        // أخذ أفضل 10 كلمات
        $keywords = array_slice(array_keys($wordCounts), 0, 10);
        
        return $keywords;
    }
    
    /**
     * حساب أهمية الجزء
     * 
     * @param string $chunk الجزء
     * @param array $keywords الكلمات المفتاحية
     * @return float الأهمية (0-1)
     */
    private function calculateChunkImportance(string $chunk, array $keywords): float
    {
        $importance = 0.5; // أهمية افتراضية
        
        // زيادة الأهمية بناءً على عدد الكلمات المفتاحية
        $keywordCount = count($keywords);
        $importance += min(0.3, $keywordCount * 0.03);
        
        // زيادة الأهمية إذا كان الجزء يحتوي على أرقام (إحصائيات)
        if (preg_match('/\d+/', $chunk)) {
            $importance += 0.1;
        }
        
        // زيادة الأهمية إذا كان يحتوي على علامات استفهام (أسئلة مهمة)
        if (strpos($chunk, '?') !== false || strpos($chunk, '؟') !== false) {
            $importance += 0.1;
        }
        
        return min(1.0, $importance);
    }
    
    /**
     * الحصول على كلمات التوقف حسب اللغة
     * 
     * @param string $language اللغة
     * @return array كلمات التوقف
     */
    private function getStopWords(string $language): array
    {
        if ($language === 'ar') {
            return [
                'في', 'من', 'إلى', 'على', 'عن', 'هذا', 'هذه', 'ذلك', 'التي', 'الذي',
                'أن', 'إن', 'كان', 'لا', 'ما', 'لم', 'قد', 'هو', 'هي', 'هم', 'هن',
                'أو', 'و', 'ف', 'ب', 'ك', 'ل', 'كل', 'بعض', 'كما', 'أيضا', 'لكن'
            ];
        } else {
            return [
                'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for',
                'of', 'with', 'by', 'from', 'as', 'is', 'was', 'are', 'were', 'been',
                'be', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would',
                'should', 'could', 'may', 'might', 'must', 'can', 'this', 'that',
                'these', 'those', 'i', 'you', 'he', 'she', 'it', 'we', 'they'
            ];
        }
    }
    
    // ==================================================
    // وظائف قاعدة البيانات
    // ==================================================
    
    /**
     * حفظ معلومات الكتاب الأساسية
     * 
     * @param string $title العنوان
     * @param string $author المؤلف
     * @param string $language اللغة
     * @param string $category الفئة
     * @param string $fileName اسم الملف
     * @param string $filePath مسار الملف
     * @param array $tags الوسوم
     * @return int معرّف الكتاب
     */
    private function saveBookMetadata(
        string $title,
        string $author,
        string $language,
        string $category,
        string $fileName,
        string $filePath,
        array $tags
    ): int {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_books_knowledge (
                    book_title,
                    book_author,
                    book_language,
                    book_category,
                    book_tags,
                    file_name,
                    file_path,
                    file_size,
                    processing_status,
                    is_active,
                    created_at
                ) VALUES (
                    :title,
                    :author,
                    :language,
                    :category,
                    :tags,
                    :file_name,
                    :file_path,
                    :file_size,
                    'pending',
                    TRUE,
                    NOW()
                )
            ");
            
            $fileSize = file_exists($filePath) ? filesize($filePath) : 0;
            
            $stmt->execute([
                ':title' => $title,
                ':author' => $author,
                ':language' => $language,
                ':category' => $category,
                ':tags' => json_encode($tags, JSON_UNESCAPED_UNICODE),
                ':file_name' => $fileName,
                ':file_path' => $filePath,
                ':file_size' => $fileSize
            ]);
            
            return (int) $this->pdo->lastInsertId();
            
        } catch (Exception $e) {
            Logger::error('Failed to save book metadata', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    /**
     * حفظ جزء من الكتاب
     * 
     * @param int $bookId معرّف الكتاب
     * @param int $chunkIndex رقم الجزء
     * @param string $content المحتوى
     * @param array $keywords الكلمات المفتاحية
     * @param float $importance الأهمية
     * @param string $language اللغة
     * @return bool نجاح العملية
     */
    private function saveChunk(
        int $bookId,
        int $chunkIndex,
        string $content,
        array $keywords,
        float $importance,
        string $language
    ): bool {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_books_knowledge (
                    book_id,
                    chunk_index,
                    chunk_content,
                    chunk_keywords,
                    chunk_summary,
                    relevance_score,
                    usage_frequency,
                    book_language,
                    is_active,
                    created_at
                ) VALUES (
                    :book_id,
                    :chunk_index,
                    :content,
                    :keywords,
                    :summary,
                    :relevance,
                    0,
                    :language,
                    TRUE,
                    NOW()
                )
            ");
            
            // إنشاء ملخص قصير (أول 200 حرف)
            $summary = mb_substr($content, 0, 200);
            
            $stmt->execute([
                ':book_id' => $bookId,
                ':chunk_index' => $chunkIndex,
                ':content' => $content,
                ':keywords' => json_encode($keywords, JSON_UNESCAPED_UNICODE),
                ':summary' => $summary,
                ':relevance' => $importance,
                ':language' => $language
            ]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to save chunk', [
                'error' => $e->getMessage(),
                'book_id' => $bookId,
                'chunk_index' => $chunkIndex
            ]);
            return false;
        }
    }
    
    /**
     * تحديث حالة معالجة الكتاب
     * 
     * @param int $bookId معرّف الكتاب
     * @param string $status الحالة
     * @param int $chunksCount عدد الأجزاء
     * @return bool نجاح العملية
     */
    private function updateBookStatus(int $bookId, string $status, int $chunksCount): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_books_knowledge
                SET 
                    processing_status = :status,
                    total_chunks = :chunks,
                    processed_at = NOW()
                WHERE id = :id
            ");
            
            $stmt->execute([
                ':status' => $status,
                ':chunks' => $chunksCount,
                ':id' => $bookId
            ]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to update book status', [
                'error' => $e->getMessage(),
                'book_id' => $bookId
            ]);
            return false;
        }
    }
    
    /**
     * حذف محتوى كتاب
     * 
     * @param int $bookId معرّف الكتاب
     * @return bool نجاح العملية
     */
    private function deleteBookContent(int $bookId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM lamaia_books_knowledge
                WHERE book_id = :book_id
            ");
            
            $stmt->execute([':book_id' => $bookId]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to delete book content', [
                'error' => $e->getMessage(),
                'book_id' => $bookId
            ]);
            return false;
        }
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * التحقق من صحة الملف
     * 
     * @param array $file معلومات الملف
     * @return array نتيجة التحقق
     */
    private function validateFile(array $file): array
    {
        // التحقق من وجود أخطاء في الرفع
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [
                'valid' => false,
                'error' => 'حدث خطأ في رفع الملف'
            ];
        }
        
        // التحقق من حجم الملف
        if ($file['size'] > self::MAX_FILE_SIZE) {
            return [
                'valid' => false,
                'error' => 'حجم الملف أكبر من الحد المسموح (50 MB)'
            ];
        }
        
        // التحقق من الامتداد
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, self::SUPPORTED_FORMATS)) {
            return [
                'valid' => false,
                'error' => 'صيغة الملف غير مدعومة. الصيغ المدعومة: ' . implode(', ', self::SUPPORTED_FORMATS)
            ];
        }
        
        return [
            'valid' => true,
            'extension' => $extension
        ];
    }
    
    /**
     * حفظ الملف في المجلد
     * 
     * @param array $file معلومات الملف
     * @return array نتيجة الحفظ
     */
    private function saveFile(array $file): array
    {
        try {
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'book_' . time() . '_' . uniqid() . '.' . $extension;
            $targetPath = $this->booksDirectory . '/' . $filename;
            
            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                throw new Exception('فشل في حفظ الملف');
            }
            
            return [
                'success' => true,
                'filename' => $filename,
                'path' => $targetPath
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * البحث في معرفة الكتب
     * 
     * @param string $query استعلام البحث
     * @param string $language اللغة
     * @param int $limit عدد النتائج
     * @return array النتائج
     */
    public function searchKnowledge(string $query, string $language = 'ar', int $limit = 5): array
    {
        try {
            $keywords = $this->extractKeywords($query, $language);
            
            $results = [];
            
            foreach ($keywords as $keyword) {
                $stmt = $this->pdo->prepare("
                    SELECT 
                        book_id,
                        chunk_content,
                        chunk_keywords,
                        relevance_score
                    FROM lamaia_books_knowledge
                    WHERE book_language = :language
                        AND is_active = TRUE
                        AND (
                            chunk_content LIKE :keyword
                            OR JSON_SEARCH(chunk_keywords, 'one', :keyword) IS NOT NULL
                        )
                    ORDER BY relevance_score DESC, usage_frequency DESC
                    LIMIT :limit
                ");
                
                $stmt->bindValue(':language', $language, PDO::PARAM_STR);
                $stmt->bindValue(':keyword', "%{$keyword}%", PDO::PARAM_STR);
                $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                $stmt->execute();
                
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $results[] = [
                        'content' => $row['chunk_content'],
                        'relevance' => (float) $row['relevance_score']
                    ];
                }
            }
            
            // إزالة التكرار وترتيب حسب الصلة
            $results = array_unique($results, SORT_REGULAR);
            usort($results, function($a, $b) {
                return $b['relevance'] <=> $a['relevance'];
            });
            
            return array_slice($results, 0, $limit);
            
        } catch (Exception $e) {
            Logger::error('Failed to search knowledge', [
                'error' => $e->getMessage(),
                'query' => $query
            ]);
            return [];
        }
    }
    
    /**
     * الحصول على قائمة الكتب
     * 
     * @return array قائمة الكتب
     */
    public function getBooksList(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT 
                    id,
                    book_title,
                    book_author,
                    book_language,
                    book_category,
                    processing_status,
                    total_chunks,
                    is_active,
                    created_at
                FROM lamaia_books_knowledge
                ORDER BY created_at DESC
            ");
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            Logger::error('Failed to get books list', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}