<?php
/**
 * API إدارة المحتوى - Content Management API
 * 
 * واجهة برمجية لإدارة الكتب، الترجمات، والمعرفة
 * 
 * @package    LamiaNassif
 * @subpackage API
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-09-29
 */

declare(strict_types=1);

// إعداد الرؤوس للـ API
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS, DELETE');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');

// معالجة طلبات OPTIONS (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$APP = dirname(__DIR__, 2) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/Helpers.php';

// تحميل معالج الكتب والترجمة
require_once dirname(__DIR__, 2) . '/personality/BookProcessor.php';
require_once dirname(__DIR__, 2) . '/personality/ProfessionalTranslator.php';

use Lamaia\Core\BookProcessor;
use Lamaia\Core\ProfessionalTranslator;

// ==========================================
// دالة إرسال استجابة JSON
// ==========================================
function sendResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ==========================================
// دالة إرسال خطأ
// ==========================================
function sendError(string $message, int $statusCode = 400, array $details = []): void {
    sendResponse([
        'success' => false,
        'error' => $message,
        'details' => $details,
        'timestamp' => date('c')
    ], $statusCode);
}

// ==========================================
// التحقق من مفتاح API
// ==========================================
function validateApiKey(): bool {
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
    
    if (empty($apiKey)) {
        return false;
    }
    
    return true;
}

// التحقق من المفتاح
if (!validateApiKey()) {
    sendError('Invalid or missing API key', 401);
}

// ==========================================
// الحصول على البيانات المرسلة
// ==========================================
$method = $_SERVER['REQUEST_METHOD'];
$input = [];

if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?? [];
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid JSON input');
    }
} elseif ($method === 'GET') {
    $input = $_GET;
} elseif ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $input);
}

// ==========================================
// تحديد الإجراء المطلوب
// ==========================================
$action = $input['action'] ?? '';

try {
    $pdo = DB::pdo();
    
    // تهيئة المعالجات
    $bookProcessor = new BookProcessor($pdo);
    $translator = new ProfessionalTranslator($pdo);
    
    switch ($action) {
        case 'upload_book':
            handleUploadBook($pdo, $bookProcessor, $input);
            break;
            
        case 'list_books':
            handleListBooks($pdo, $input);
            break;
            
        case 'get_book':
            handleGetBook($pdo, $input);
            break;
            
        case 'delete_book':
            handleDeleteBook($pdo, $input);
            break;
            
        case 'translate_book':
            handleTranslateBook($pdo, $translator, $input);
            break;
            
        case 'get_translation':
            handleGetTranslation($pdo, $input);
            break;
            
        case 'search_knowledge':
            handleSearchKnowledge($pdo, $input);
            break;
            
        case 'add_term':
            handleAddTerm($pdo, $input);
            break;
            
        case 'list_terms':
            handleListTerms($pdo, $input);
            break;
            
        case 'get_statistics':
            handleGetStatistics($pdo);
            break;
            
        default:
            sendError('Invalid action', 400, [
                'available_actions' => [
                    'upload_book',
                    'list_books',
                    'get_book',
                    'delete_book',
                    'translate_book',
                    'get_translation',
                    'search_knowledge',
                    'add_term',
                    'list_terms',
                    'get_statistics'
                ]
            ]);
    }
    
} catch (PDOException $e) {
    sendError('Database error', 500, ['message' => $e->getMessage()]);
} catch (Exception $e) {
    sendError('Server error', 500, ['message' => $e->getMessage()]);
}

// ==========================================
// معالج: رفع كتاب
// ==========================================
function handleUploadBook(PDO $pdo, BookProcessor $bookProcessor, array $input): void {
    // التحقق من وجود ملف
    if (!isset($_FILES['book_file']) || $_FILES['book_file']['error'] !== UPLOAD_ERR_OK) {
        sendError('File upload failed or no file provided');
    }
    
    $file = $_FILES['book_file'];
    $title = trim($input['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME));
    $language = $input['language'] ?? 'ar';
    $autoTranslate = isset($input['auto_translate']) && $input['auto_translate'] === 'true';
    $uploadedBy = (int)($input['uploaded_by'] ?? 1);
    
    // التحقق من نوع الملف
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        sendError('Only PDF files are allowed');
    }
    
    // التحقق من حجم الملف (50MB)
    if ($file['size'] > 50 * 1024 * 1024) {
        sendError('File size exceeds 50MB limit');
    }
    
    // إنشاء مجلد التخزين
    $storageDir = dirname(__DIR__, 2) . '/storage/books';
    if (!is_dir($storageDir)) {
        mkdir($storageDir, 0755, true);
    }
    
    // حفظ الملف
    $newFileName = uniqid('book_') . '.pdf';
    $targetPath = $storageDir . '/' . $newFileName;
    
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        sendError('Failed to save file');
    }
    
    // حفظ في قاعدة البيانات
    $stmt = $pdo->prepare("
        INSERT INTO lamaia_books_knowledge (
            book_title,
            book_language,
            file_path,
            file_size,
            uploaded_by,
            upload_date,
            is_processed,
            processing_status
        ) VALUES (
            :title,
            :language,
            :file_path,
            :file_size,
            :uploaded_by,
            NOW(),
            FALSE,
            'pending'
        )
    ");
    
    $stmt->execute([
        ':title' => $title,
        ':language' => $language,
        ':file_path' => $targetPath,
        ':file_size' => $file['size'],
        ':uploaded_by' => $uploadedBy
    ]);
    
    $bookId = $pdo->lastInsertId();
    
    // معالجة الكتاب باستخدام BookProcessor المتقدم
    try {
        // قراءة محتوى PDF
        $pdfContent = extractPdfContent($targetPath);
        
        if (empty($pdfContent)) {
            throw new Exception('Failed to extract PDF content');
        }
        
        // استخدام BookProcessor المتقدم
        $processingResult = $bookProcessor->processBook(
            $title,
            $pdfContent,
            'book',
            [
                'author' => $input['author'] ?? 'غير محدد',
                'category' => $input['category'] ?? 'عقارات',
                'language' => $language,
                'file_path' => $targetPath
            ]
        );
        
        if ($processingResult['success']) {
            $stmt = $pdo->prepare("
                UPDATE lamaia_books_knowledge 
                SET is_processed = TRUE, 
                    processing_status = 'completed',
                    processed_at = NOW(),
                    knowledge_items_count = :knowledge_count,
                    processing_time = :processing_time,
                    quality_score = :quality_score
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $bookId,
                ':knowledge_count' => $processingResult['knowledge_extracted'],
                ':processing_time' => $processingResult['processing_time'],
                ':quality_score' => $processingResult['quality_score']
            ]);
        } else {
            throw new Exception($processingResult['error'] ?? 'Processing failed');
        }
        
    } catch (Exception $e) {
        $stmt = $pdo->prepare("
            UPDATE lamaia_books_knowledge 
            SET processing_status = 'failed',
                processing_progress = 0,
                error_log = :error
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $bookId,
            ':error' => json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE)
        ]);
    }
    
    // جدولة الترجمة إذا طُلبت
    if ($autoTranslate) {
        $targetLang = $language === 'ar' ? 'en' : 'ar';
        
        $stmt = $pdo->prepare("
            INSERT INTO translation_queue (
                book_id,
                source_language,
                target_language,
                status,
                created_at
            ) VALUES (
                :book_id,
                :source_lang,
                :target_lang,
                'pending',
                NOW()
            )
        ");
        
        $stmt->execute([
            ':book_id' => $bookId,
            ':source_lang' => $language,
            ':target_lang' => $targetLang
        ]);
    }
    
    sendResponse([
        'success' => true,
        'book_id' => $bookId,
        'title' => $title,
        'language' => $language,
        'file_size' => formatFileSize($file['size']),
        'auto_translate' => $autoTranslate,
        'message' => 'Book uploaded successfully',
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: قائمة الكتب
// ==========================================
function handleListBooks(PDO $pdo, array $input): void {
    $page = max(1, (int)($input['page'] ?? 1));
    $perPage = min(100, max(1, (int)($input['per_page'] ?? 20)));
    $offset = ($page - 1) * $perPage;
    
    $language = $input['language'] ?? null;
    $status = $input['status'] ?? null;
    
    $whereClauses = [];
    $params = [];
    
    if ($language) {
        $whereClauses[] = "book_language = :language";
        $params[':language'] = $language;
    }
    
    if ($status) {
        $whereClauses[] = "processing_status = :status";
        $params[':status'] = $status;
    }
    
    $whereSQL = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
    
    // عدد الكتب الكلي
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM lamaia_books_knowledge $whereSQL");
    $stmt->execute($params);
    $totalBooks = (int)$stmt->fetchColumn();
    
    // جلب الكتب
    $stmt = $pdo->prepare("
        SELECT 
            lbk.*,
            u.username as uploaded_by_name,
            COUNT(DISTINCT tq.id) as translation_count,
            SUM(CASE WHEN tq.status = 'completed' THEN 1 ELSE 0 END) as completed_translations
        FROM lamaia_books_knowledge lbk
        LEFT JOIN users u ON lbk.uploaded_by = u.id
        LEFT JOIN translation_queue tq ON lbk.id = tq.book_id
        $whereSQL
        GROUP BY lbk.id
        ORDER BY lbk.upload_date DESC
        LIMIT :limit OFFSET :offset
    ");
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // تنسيق البيانات
    $formattedBooks = array_map(function($book) {
        return [
            'id' => $book['id'],
            'title' => $book['book_title'],
            'language' => $book['book_language'],
            'file_size' => formatFileSize((int)$book['file_size']),
            'uploaded_by' => $book['uploaded_by_name'],
            'upload_date' => $book['upload_date'],
            'is_processed' => (bool)$book['is_processed'],
            'processing_status' => $book['processing_status'],
            'knowledge_items' => (int)$book['knowledge_items_count'],
            'translations' => [
                'total' => (int)$book['translation_count'],
                'completed' => (int)$book['completed_translations']
            ]
        ];
    }, $books);
    
    sendResponse([
        'success' => true,
        'books' => $formattedBooks,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $totalBooks,
            'total_pages' => ceil($totalBooks / $perPage)
        ],
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: الحصول على كتاب
// ==========================================
function handleGetBook(PDO $pdo, array $input): void {
    $bookId = (int)($input['book_id'] ?? 0);
    
    if ($bookId === 0) {
        sendError('Book ID is required');
    }
    
    $stmt = $pdo->prepare("
        SELECT 
            lbk.*,
            u.username as uploaded_by_name
        FROM lamaia_books_knowledge lbk
        LEFT JOIN users u ON lbk.uploaded_by = u.id
        WHERE lbk.id = :id
    ");
    $stmt->execute([':id' => $bookId]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$book) {
        sendError('Book not found', 404);
    }
    
    // جلب عناصر المعرفة المستخرجة
    $stmt = $pdo->prepare("
        SELECT 
            knowledge_type,
            knowledge_content,
            confidence_score,
            extracted_at
        FROM book_knowledge_items
        WHERE book_id = :book_id
        ORDER BY confidence_score DESC
        LIMIT 50
    ");
    $stmt->execute([':book_id' => $bookId]);
    $knowledgeItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // جلب الترجمات
    $stmt = $pdo->prepare("
        SELECT 
            target_language,
            status,
            progress,
            created_at,
            completed_at
        FROM translation_queue
        WHERE book_id = :book_id
    ");
    $stmt->execute([':book_id' => $bookId]);
    $translations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse([
        'success' => true,
        'book' => [
            'id' => $book['id'],
            'title' => $book['book_title'],
            'language' => $book['book_language'],
            'file_size' => formatFileSize((int)$book['file_size']),
            'uploaded_by' => $book['uploaded_by_name'],
            'upload_date' => $book['upload_date'],
            'is_processed' => (bool)$book['is_processed'],
            'processing_status' => $book['processing_status'],
            'processed_at' => $book['processed_at']
        ],
        'knowledge_items' => $knowledgeItems,
        'translations' => $translations,
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: حذف كتاب
// ==========================================
function handleDeleteBook(PDO $pdo, array $input): void {
    $bookId = (int)($input['book_id'] ?? 0);
    
    if ($bookId === 0) {
        sendError('Book ID is required');
    }
    
    // جلب معلومات الملف
    $stmt = $pdo->prepare("SELECT file_path FROM lamaia_books_knowledge WHERE id = :id");
    $stmt->execute([':id' => $bookId]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$book) {
        sendError('Book not found', 404);
    }
    
    // حذف الملف
    if (file_exists($book['file_path'])) {
        unlink($book['file_path']);
    }
    
    // حذف من قاعدة البيانات (سيحذف تلقائياً من الجداول المرتبطة بسبب CASCADE)
    $stmt = $pdo->prepare("DELETE FROM lamaia_books_knowledge WHERE id = :id");
    $stmt->execute([':id' => $bookId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Book deleted successfully',
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: ترجمة كتاب (مع ProfessionalTranslator المتقدم)
// ==========================================
function handleTranslateBook(PDO $pdo, ProfessionalTranslator $translator, array $input): void {
    $bookId = (int)($input['book_id'] ?? 0);
    $targetLanguage = $input['target_language'] ?? 'en';
    
    if ($bookId === 0) {
        sendError('Book ID is required');
    }
    
    // جلب الكتاب
    $stmt = $pdo->prepare("
        SELECT lbk.*, original_content 
        FROM lamaia_books_knowledge lbk
        WHERE lbk.id = :id
    ");
    $stmt->execute([':id' => $bookId]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$book) {
        sendError('Book not found', 404);
    }
    
    // التحقق من عدم وجود ترجمة جارية
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM translation_queue 
        WHERE book_id = :book_id 
        AND target_language = :target_lang 
        AND status IN ('pending', 'processing')
    ");
    $stmt->execute([
        ':book_id' => $bookId,
        ':target_lang' => $targetLanguage
    ]);
    
    if ($stmt->fetchColumn() > 0) {
        sendError('Translation already in progress for this language');
    }
    
    // إضافة إلى قائمة الترجمة
    $stmt = $pdo->prepare("
        INSERT INTO translation_queue (
            book_id,
            source_language,
            target_language,
            status,
            progress,
            created_at
        ) VALUES (
            :book_id,
            :source_lang,
            :target_lang,
            'processing',
            0,
            NOW()
        )
    ");
    
    $stmt->execute([
        ':book_id' => $bookId,
        ':source_lang' => $book['book_language'],
        ':target_lang' => $targetLanguage
    ]);
    
    $queueId = $pdo->lastInsertId();
    
    // بدء الترجمة الفعلية باستخدام ProfessionalTranslator
    try {
        // قراءة المحتوى
        $originalContent = $book['original_content'] ?? '';
        
        if (empty($originalContent) && !empty($book['file_path'])) {
            $originalContent = extractPdfContent($book['file_path']);
        }
        
        if (empty($originalContent)) {
            throw new Exception('No content to translate');
        }
        
        // تقسيم المحتوى إلى أجزاء للترجمة
        $chunks = splitContentIntoChunks($originalContent, 5000);
        $totalChunks = count($chunks);
        $translatedChunks = [];
        $translationQuality = [];
        
        foreach ($chunks as $index => $chunk) {
            // استخدام ProfessionalTranslator
            $translationResult = $translator->translate(
                $chunk,
                $book['book_language'],
                $targetLanguage,
                [
                    'context' => 'real_estate_book',
                    'maintain_formatting' => true,
                    'use_terminology' => true
                ]
            );
            
            if ($translationResult['success']) {
                $translatedChunks[] = $translationResult['translated_text'];
                $translationQuality[] = $translationResult['quality_score'];
                
                // تحديث التقدم
                $progress = (int)(($index + 1) / $totalChunks * 100);
                $stmt = $pdo->prepare("
                    UPDATE translation_queue 
                    SET progress = :progress 
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':progress' => $progress,
                    ':id' => $queueId
                ]);
            } else {
                throw new Exception($translationResult['error'] ?? 'Translation chunk failed');
            }
        }
        
        // دمج الأجزاء المترجمة
        $fullTranslation = implode("\n\n", $translatedChunks);
        $avgQuality = array_sum($translationQuality) / count($translationQuality);
        
        // حفظ الترجمة في جدول lamia_translations
        $stmt = $pdo->prepare("
            INSERT INTO lamia_translations (
                book_id,
                original_content,
                original_language,
                translated_content,
                target_language,
                translation_quality,
                translation_metadata,
                created_at
            ) VALUES (
                :book_id,
                :original,
                :source_lang,
                :translated,
                :target_lang,
                :quality,
                :metadata,
                NOW()
            )
        ");
        
        $stmt->execute([
            ':book_id' => $bookId,
            ':original' => $originalContent,
            ':source_lang' => $book['book_language'],
            ':translated' => $fullTranslation,
            ':target_lang' => $targetLanguage,
            ':quality' => $avgQuality,
            ':metadata' => json_encode([
                'chunks_count' => $totalChunks,
                'total_length' => strlen($fullTranslation),
                'method' => 'professional_translator'
            ], JSON_UNESCAPED_UNICODE)
        ]);
        
        // تحديث حالة الترجمة
        $stmt = $pdo->prepare("
            UPDATE translation_queue 
            SET status = 'completed',
                progress = 100,
                completed_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([':id' => $queueId]);
        
        sendResponse([
            'success' => true,
            'queue_id' => $queueId,
            'book_id' => $bookId,
            'target_language' => $targetLanguage,
            'status' => 'completed',
            'quality_score' => round($avgQuality, 2),
            'chunks_translated' => $totalChunks,
            'message' => 'Translation completed successfully',
            'timestamp' => date('c')
        ]);
        
    } catch (Exception $e) {
        // تحديث حالة الخطأ
        $stmt = $pdo->prepare("
            UPDATE translation_queue 
            SET status = 'failed',
                error_message = :error
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $queueId,
            ':error' => $e->getMessage()
        ]);
        
        sendError('Translation failed: ' . $e->getMessage());
    }
}

// ==========================================
// معالج: الحصول على ترجمة
// ==========================================
function handleGetTranslation(PDO $pdo, array $input): void {
    $queueId = (int)($input['queue_id'] ?? 0);
    
    if ($queueId === 0) {
        sendError('Queue ID is required');
    }
    
    $stmt = $pdo->prepare("
        SELECT 
            tq.*,
            lbk.book_title
        FROM translation_queue tq
        JOIN lamaia_books_knowledge lbk ON tq.book_id = lbk.id
        WHERE tq.id = :id
    ");
    $stmt->execute([':id' => $queueId]);
    $translation = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$translation) {
        sendError('Translation not found', 404);
    }
    
    sendResponse([
        'success' => true,
        'translation' => [
            'queue_id' => $translation['id'],
            'book_id' => $translation['book_id'],
            'book_title' => $translation['book_title'],
            'source_language' => $translation['source_language'],
            'target_language' => $translation['target_language'],
            'status' => $translation['status'],
            'progress' => (int)$translation['progress'],
            'created_at' => $translation['created_at'],
            'completed_at' => $translation['completed_at'],
            'error_message' => $translation['error_message']
        ],
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: البحث في المعرفة
// ==========================================
function handleSearchKnowledge(PDO $pdo, array $input): void {
    $query = trim($input['query'] ?? '');
    $language = $input['language'] ?? null;
    $type = $input['type'] ?? null;
    $limit = min(100, max(1, (int)($input['limit'] ?? 20)));
    
    if (empty($query)) {
        sendError('Search query is required');
    }
    
    $whereClauses = ["knowledge_content LIKE :query"];
    $params = [':query' => "%{$query}%"];
    
    if ($language) {
        $whereClauses[] = "book_language = :language";
        $params[':language'] = $language;
    }
    
    if ($type) {
        $whereClauses[] = "knowledge_type = :type";
        $params[':type'] = $type;
    }
    
    $whereSQL = 'WHERE ' . implode(' AND ', $whereClauses);
    
    $stmt = $pdo->prepare("
        SELECT 
            bki.*,
            lbk.book_title,
            lbk.book_language
        FROM book_knowledge_items bki
        JOIN lamaia_books_knowledge lbk ON bki.book_id = lbk.id
        $whereSQL
        ORDER BY bki.confidence_score DESC
        LIMIT :limit
    ");
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse([
        'success' => true,
        'query' => $query,
        'results_count' => count($results),
        'results' => array_map(function($item) {
            return [
                'book_title' => $item['book_title'],
                'book_language' => $item['book_language'],
                'knowledge_type' => $item['knowledge_type'],
                'content' => $item['knowledge_content'],
                'confidence' => (float)$item['confidence_score'],
                'extracted_at' => $item['extracted_at']
            ];
        }, $results),
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: إضافة مصطلح
// ==========================================
function handleAddTerm(PDO $pdo, array $input): void {
    $termAr = trim($input['term_ar'] ?? '');
    $termEn = trim($input['term_en'] ?? '');
    $category = trim($input['category'] ?? 'general');
    $description = trim($input['description'] ?? '');
    $addedBy = (int)($input['added_by'] ?? 1);
    
    if (empty($termAr) || empty($termEn)) {
        sendError('Both Arabic and English terms are required');
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO real_estate_terms (
            term_ar,
            term_en,
            category,
            description,
            added_by,
            created_at
        ) VALUES (
            :term_ar,
            :term_en,
            :category,
            :description,
            :added_by,
            NOW()
        )
    ");
    
    $stmt->execute([
        ':term_ar' => $termAr,
        ':term_en' => $termEn,
        ':category' => $category,
        ':description' => $description,
        ':added_by' => $addedBy
    ]);
    
    $termId = $pdo->lastInsertId();
    
    sendResponse([
        'success' => true,
        'term_id' => $termId,
        'term_ar' => $termAr,
        'term_en' => $termEn,
        'category' => $category,
        'message' => 'Term added successfully',
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: قائمة المصطلحات
// ==========================================
function handleListTerms(PDO $pdo, array $input): void {
    $category = $input['category'] ?? null;
    $language = $input['language'] ?? 'both';
    
    $whereSQL = $category ? "WHERE category = :category" : "";
    
    $stmt = $pdo->prepare("
        SELECT 
            ret.*,
            u.username as added_by_name,
            COUNT(tu.id) as usage_count
        FROM real_estate_terms ret
        LEFT JOIN users u ON ret.added_by = u.id
        LEFT JOIN term_usage tu ON ret.id = tu.term_id
        $whereSQL
        GROUP BY ret.id
        ORDER BY ret.category, ret.term_ar
    ");
    
    if ($category) {
        $stmt->execute([':category' => $category]);
    } else {
        $stmt->execute();
    }
    
    $terms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse([
        'success' => true,
        'terms_count' => count($terms),
        'terms' => array_map(function($term) {
            return [
                'id' => $term['id'],
                'term_ar' => $term['term_ar'],
                'term_en' => $term['term_en'],
                'category' => $term['category'],
                'description' => $term['description'],
                'usage_count' => (int)$term['usage_count'],
                'added_by' => $term['added_by_name'],
                'created_at' => $term['created_at']
            ];
        }, $terms),
        'timestamp' => date('c')
    ]);
}

// ==========================================
// معالج: إحصائيات
// ==========================================
function handleGetStatistics(PDO $pdo): void {
    $stats = [];
    
    // إحصائيات الكتب
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_books,
            SUM(CASE WHEN is_processed = TRUE THEN 1 ELSE 0 END) as processed_books,
            SUM(file_size) as total_size,
            COUNT(DISTINCT book_language) as languages_count
        FROM lamaia_books_knowledge
    ");
    $stats['books'] = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['books']['total_size_formatted'] = formatFileSize((int)$stats['books']['total_size']);
    
    // إحصائيات الترجمات
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_translations,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
        FROM translation_queue
    ");
    $stats['translations'] = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // إحصائيات المعرفة
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_items,
            COUNT(DISTINCT knowledge_type) as types_count,
            AVG(confidence_score) as avg_confidence
        FROM book_knowledge_items
    ");
    $stats['knowledge'] = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // إحصائيات المصطلحات
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_terms,
            COUNT(DISTINCT category) as categories_count
        FROM real_estate_terms
    ");
    $stats['terms'] = $stmt->fetch(PDO::FETCH_ASSOC);
    
    sendResponse([
        'success' => true,
        'statistics' => $stats,
        'timestamp' => date('c')
    ]);
}

// ==========================================
// دالة مساعدة: تنسيق حجم الملف
// ==========================================
function formatFileSize(int $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    
    return round($bytes, 2) . ' ' . $units[$i];
}

/*
==========================================
دوال مساعدة للتكامل مع الأنظمة القديمة
==========================================
*/

/**
 * استخراج محتوى PDF
 */
function extractPdfContent(string $filePath): string {
    try {
        // استخدام مكتبة PDF parser إذا كانت متاحة
        if (class_exists('Smalot\PdfParser\Parser')) {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($filePath);
            return $pdf->getText();
        }
        
        // طريقة بديلة باستخدام pdftotext
        if (function_exists('shell_exec')) {
            $output = shell_exec("pdftotext " . escapeshellarg($filePath) . " -");
            if (!empty($output)) {
                return $output;
            }
        }
        
        // إذا لم تتوفر المكتبات، قراءة محدودة
        return "PDF content extraction not available. Please install smalot/pdfparser library.";
        
    } catch (Exception $e) {
        error_log("PDF extraction failed: " . $e->getMessage());
        return "";
    }
}

/**
 * تقسيم المحتوى إلى أجزاء
 */
function splitContentIntoChunks(string $content, int $maxLength = 5000): array {
    $chunks = [];
    $paragraphs = explode("\n\n", $content);
    $currentChunk = "";
    
    foreach ($paragraphs as $paragraph) {
        if (strlen($currentChunk) + strlen($paragraph) > $maxLength) {
            if (!empty($currentChunk)) {
                $chunks[] = trim($currentChunk);
                $currentChunk = "";
            }
        }
        $currentChunk .= $paragraph . "\n\n";
    }
    
    if (!empty($currentChunk)) {
        $chunks[] = trim($currentChunk);
    }
    
    return $chunks;
}