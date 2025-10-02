<?php
/**
 * نظام إدارة ذاكرة السياق - لامايا نصيف 2.0
 * Context Memory Management System
 * 
 * نظام متكامل لإدارة ذاكرة السياق في المحادثات
 * يعمل بتكامل كامل مع LamaiaAdvancedSystem
 * 
 * @package    LamiaNassif
 * @subpackage Personality
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-10-01
 */

declare(strict_types=1);

namespace Lamaia\Personality;

// التأكد من تحميل الملفات الأساسية
$APP = dirname(__DIR__) . '/app';
if (!class_exists('DB')) {
    require_once $APP . '/DB.php';
}
if (!class_exists('Logger')) {
    require_once $APP . '/Logger.php';
}
if (!class_exists('LamaiaConfig')) {
    require_once __DIR__ . '/../app/LamaiaConfig.php';
}

use PDO;
use Exception;
use Logger;
use Lamaia\Core\LamaiaConfig;

/**
 * فئة إدارة ذاكرة السياق
 * 
 * تدير تخزين واسترجاع وتحليل ذاكرة السياق للمحادثات
 * تعمل مع جدول lamaia_context_memory في قاعدة البيانات
 */
class ContextMemory
{
    /** @var PDO اتصال قاعدة البيانات */
    private PDO $pdo;
    
    /** @var int معرّف المحادثة الحالية */
    private int $conversationId;
    
    /** @var string معرّف الجلسة */
    private string $sessionId;
    
    /** @var array ذاكرة مؤقتة في الذاكرة */
    private array $memoryCache = [];
    
    /** @var int الحد الأقصى لعناصر الذاكرة المؤقتة */
    private const CACHE_LIMIT = 50;
    
    /** @var float الحد الأدنى لأهمية الذاكرة المحفوظة */
    private const MIN_IMPORTANCE = 0.3;
    
    /** @var int مدة صلاحية الذاكرة بالأيام */
    private const MEMORY_RETENTION_DAYS = 90;
    
    /**
     * أنواع الذاكرة المدعومة
     */
    public const MEMORY_TYPES = [
        'user_preference' => 'تفضيلات المستخدم',
        'conversation_history' => 'تاريخ المحادثة',
        'context_information' => 'معلومات السياق',
        'user_profile' => 'ملف المستخدم',
        'interaction_pattern' => 'نمط التفاعل',
        'topic_history' => 'تاريخ المواضيع',
        'entity_mention' => 'ذكر الكيانات',
        'sentiment_history' => 'تاريخ المشاعر'
    ];
    
    /**
     * المنشئ
     * 
     * @param PDO $pdo اتصال قاعدة البيانات
     * @param int $conversationId معرّف المحادثة
     * @param string $sessionId معرّف الجلسة
     */
    public function __construct(PDO $pdo, int $conversationId, string $sessionId)
    {
        $this->pdo = $pdo;
        $this->conversationId = $conversationId;
        $this->sessionId = $sessionId;
        
        // تحميل الذاكرة النشطة إلى Cache
        $this->loadActiveMemory();
        
        Logger::debug('ContextMemory initialized', [
            'conversation_id' => $conversationId,
            'session_id' => $sessionId
        ]);
    }
    
    // ==================================================
    // وظائف حفظ الذاكرة
    // ==================================================
    
    /**
     * حفظ ذاكرة جديدة في السياق
     * 
     * @param string $type نوع الذاكرة
     * @param array $content محتوى الذاكرة
     * @param float $importance درجة الأهمية (0-1)
     * @param array $keywords الكلمات المفتاحية
     * @param array $entities الكيانات المستخرجة
     * @return int معرّف الذاكرة المحفوظة
     */
    public function saveMemory(
        string $type,
        array $content,
        float $importance = 0.5,
        array $keywords = [],
        array $entities = []
    ): int {
        try {
            // التحقق من صحة النوع
            if (!isset(self::MEMORY_TYPES[$type])) {
                throw new Exception("نوع الذاكرة غير صالح: {$type}");
            }
            
            // التحقق من الأهمية
            if ($importance < self::MIN_IMPORTANCE) {
                Logger::debug('Memory importance too low, skipping', [
                    'importance' => $importance,
                    'min_required' => self::MIN_IMPORTANCE
                ]);
                return 0;
            }
            
            // حساب تاريخ انتهاء الصلاحية
            $expiryDate = $this->calculateExpiryDate($type, $importance);
            
            // حساب وزن الاحتفاظ بناءً على الأهمية
            $retentionWeight = $this->calculateRetentionWeight($importance, $type);
            
            // تحضير البيانات للحفظ
            $stmt = $this->pdo->prepare("
                INSERT INTO lamaia_context_memory (
                    conversation_id,
                    session_id,
                    context_type,
                    memory_content,
                    memory_keywords,
                    context_entities,
                    importance_score,
                    relevance_score,
                    retention_weight,
                    memory_strength,
                    access_frequency,
                    last_accessed,
                    expiry_date,
                    is_archived,
                    created_at
                ) VALUES (
                    :conversation_id,
                    :session_id,
                    :context_type,
                    :memory_content,
                    :memory_keywords,
                    :context_entities,
                    :importance_score,
                    :relevance_score,
                    :retention_weight,
                    :memory_strength,
                    0,
                    NOW(),
                    :expiry_date,
                    FALSE,
                    NOW()
                )
            ");
            
            $stmt->execute([
                ':conversation_id' => $this->conversationId,
                ':session_id' => $this->sessionId,
                ':context_type' => $type,
                ':memory_content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                ':memory_keywords' => json_encode($keywords, JSON_UNESCAPED_UNICODE),
                ':context_entities' => json_encode($entities, JSON_UNESCAPED_UNICODE),
                ':importance_score' => $importance,
                ':relevance_score' => 1.0, // جديدة فهي ذات صلة كاملة
                ':retention_weight' => $retentionWeight,
                ':memory_strength' => $importance, // تبدأ بنفس قوة الأهمية
                ':expiry_date' => $expiryDate
            ]);
            
            $memoryId = (int) $this->pdo->lastInsertId();
            
            // إضافة للذاكرة المؤقتة
            $this->addToCache([
                'id' => $memoryId,
                'type' => $type,
                'content' => $content,
                'importance' => $importance,
                'keywords' => $keywords,
                'entities' => $entities
            ]);
            
            Logger::info('Memory saved successfully', [
                'memory_id' => $memoryId,
                'type' => $type,
                'importance' => $importance
            ]);
            
            return $memoryId;
            
        } catch (Exception $e) {
            Logger::error('Failed to save memory', [
                'error' => $e->getMessage(),
                'type' => $type
            ]);
            return 0;
        }
    }
    
    /**
     * تحديث ذاكرة موجودة
     * 
     * @param int $memoryId معرّف الذاكرة
     * @param array $updates التحديثات المطلوبة
     * @return bool نجاح التحديث
     */
    public function updateMemory(int $memoryId, array $updates): bool
    {
        try {
            $allowedFields = [
                'memory_content', 'memory_keywords', 'context_entities',
                'importance_score', 'relevance_score', 'is_archived'
            ];
            
            $setClauses = [];
            $params = [':id' => $memoryId];
            
            foreach ($updates as $field => $value) {
                if (in_array($field, $allowedFields)) {
                    $setClauses[] = "{$field} = :{$field}";
                    
                    // تحويل المصفوفات إلى JSON
                    if (is_array($value)) {
                        $params[":{$field}"] = json_encode($value, JSON_UNESCAPED_UNICODE);
                    } else {
                        $params[":{$field}"] = $value;
                    }
                }
            }
            
            if (empty($setClauses)) {
                return false;
            }
            
            $sql = "UPDATE lamaia_context_memory SET " . implode(', ', $setClauses) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            Logger::info('Memory updated', ['memory_id' => $memoryId]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to update memory', [
                'error' => $e->getMessage(),
                'memory_id' => $memoryId
            ]);
            return false;
        }
    }
    
    // ==================================================
    // وظائف استرجاع الذاكرة
    // ==================================================
    
    /**
     * استرجاع ذاكرة حسب النوع
     * 
     * @param string $type نوع الذاكرة
     * @param int $limit الحد الأقصى للنتائج
     * @return array مصفوفة من الذكريات
     */
    public function getMemoryByType(string $type, int $limit = 10): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id,
                    context_type,
                    memory_content,
                    memory_keywords,
                    context_entities,
                    importance_score,
                    relevance_score,
                    memory_strength,
                    access_frequency,
                    last_accessed,
                    created_at
                FROM lamaia_context_memory
                WHERE conversation_id = :conv_id
                    AND session_id = :session_id
                    AND context_type = :type
                    AND is_archived = FALSE
                    AND (expiry_date IS NULL OR expiry_date > NOW())
                ORDER BY importance_score DESC, last_accessed DESC
                LIMIT :limit
            ");
            
            $stmt->bindValue(':conv_id', $this->conversationId, PDO::PARAM_INT);
            $stmt->bindValue(':session_id', $this->sessionId, PDO::PARAM_STR);
            $stmt->bindValue(':type', $type, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            
            $memories = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $memories[] = $this->parseMemoryRow($row);
                
                // تحديث آخر وصول
                $this->updateLastAccessed((int) $row['id']);
            }
            
            return $memories;
            
        } catch (Exception $e) {
            Logger::error('Failed to retrieve memory by type', [
                'error' => $e->getMessage(),
                'type' => $type
            ]);
            return [];
        }
    }
    
    /**
     * البحث في الذاكرة بالكلمات المفتاحية
     * 
     * @param array $keywords الكلمات المفتاحية للبحث
     * @param int $limit الحد الأقصى للنتائج
     * @return array مصفوفة من الذكريات المطابقة
     */
    public function searchMemoryByKeywords(array $keywords, int $limit = 10): array
    {
        try {
            $memories = [];
            
            foreach ($keywords as $keyword) {
                $stmt = $this->pdo->prepare("
                    SELECT 
                        id,
                        context_type,
                        memory_content,
                        memory_keywords,
                        context_entities,
                        importance_score,
                        relevance_score,
                        memory_strength
                    FROM lamaia_context_memory
                    WHERE conversation_id = :conv_id
                        AND session_id = :session_id
                        AND JSON_SEARCH(memory_keywords, 'one', :keyword) IS NOT NULL
                        AND is_archived = FALSE
                        AND (expiry_date IS NULL OR expiry_date > NOW())
                    ORDER BY importance_score DESC
                    LIMIT :limit
                ");
                
                $stmt->bindValue(':conv_id', $this->conversationId, PDO::PARAM_INT);
                $stmt->bindValue(':session_id', $this->sessionId, PDO::PARAM_STR);
                $stmt->bindValue(':keyword', "%{$keyword}%", PDO::PARAM_STR);
                $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                $stmt->execute();
                
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $memories[$row['id']] = $this->parseMemoryRow($row);
                }
            }
            
            // ترتيب حسب الأهمية
            usort($memories, function($a, $b) {
                return $b['importance_score'] <=> $a['importance_score'];
            });
            
            return array_slice($memories, 0, $limit);
            
        } catch (Exception $e) {
            Logger::error('Failed to search memory by keywords', [
                'error' => $e->getMessage(),
                'keywords' => $keywords
            ]);
            return [];
        }
    }
    
    /**
     * الحصول على السياق الكامل للمحادثة
     * 
     * @param int $limit عدد الذكريات المطلوبة
     * @return array السياق الكامل
     */
    public function getFullContext(int $limit = 20): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id,
                    context_type,
                    memory_content,
                    memory_keywords,
                    context_entities,
                    importance_score,
                    relevance_score,
                    memory_strength,
                    created_at
                FROM lamaia_context_memory
                WHERE conversation_id = :conv_id
                    AND session_id = :session_id
                    AND is_archived = FALSE
                    AND (expiry_date IS NULL OR expiry_date > NOW())
                    AND memory_strength > 0.3
                ORDER BY 
                    importance_score DESC,
                    memory_strength DESC,
                    last_accessed DESC
                LIMIT :limit
            ");
            
            $stmt->bindValue(':conv_id', $this->conversationId, PDO::PARAM_INT);
            $stmt->bindValue(':session_id', $this->sessionId, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            
            $context = [
                'conversation_id' => $this->conversationId,
                'session_id' => $this->sessionId,
                'memories' => [],
                'summary' => []
            ];
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $memory = $this->parseMemoryRow($row);
                $context['memories'][] = $memory;
                
                // بناء الملخص حسب النوع
                $type = $memory['context_type'];
                if (!isset($context['summary'][$type])) {
                    $context['summary'][$type] = [];
                }
                $context['summary'][$type][] = $memory;
            }
            
            return $context;
            
        } catch (Exception $e) {
            Logger::error('Failed to get full context', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    // ==================================================
    // وظائف إدارة الذاكرة
    // ==================================================
    
    /**
     * تقوية ذاكرة معينة (زيادة قوتها)
     * 
     * @param int $memoryId معرّف الذاكرة
     * @param float $strengthIncrease مقدار الزيادة
     * @return bool نجاح العملية
     */
    public function strengthenMemory(int $memoryId, float $strengthIncrease = 0.1): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_context_memory
                SET 
                    memory_strength = LEAST(1.0, memory_strength + :increase),
                    access_frequency = access_frequency + 1,
                    last_accessed = NOW()
                WHERE id = :id
            ");
            
            $stmt->execute([
                ':increase' => $strengthIncrease,
                ':id' => $memoryId
            ]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to strengthen memory', [
                'error' => $e->getMessage(),
                'memory_id' => $memoryId
            ]);
            return false;
        }
    }
    
    /**
     * إضعاف ذاكرة معينة (تقليل قوتها)
     * 
     * @param int $memoryId معرّف الذاكرة
     * @param float $strengthDecrease مقدار النقصان
     * @return bool نجاح العملية
     */
    public function weakenMemory(int $memoryId, float $strengthDecrease = 0.1): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_context_memory
                SET memory_strength = GREATEST(0.0, memory_strength - :decrease)
                WHERE id = :id
            ");
            
            $stmt->execute([
                ':decrease' => $strengthDecrease,
                ':id' => $memoryId
            ]);
            
            return true;
            
        } catch (Exception $e) {
            Logger::error('Failed to weaken memory', [
                'error' => $e->getMessage(),
                'memory_id' => $memoryId
            ]);
            return false;
        }
    }
    
    /**
     * أرشفة ذاكرة قديمة أو غير مهمة
     * 
     * @param int $memoryId معرّف الذاكرة
     * @return bool نجاح العملية
     */
    public function archiveMemory(int $memoryId): bool
    {
        return $this->updateMemory($memoryId, ['is_archived' => true]);
    }
    
    /**
     * تنظيف الذاكرة القديمة والضعيفة تلقائياً
     * 
     * @return int عدد الذكريات المؤرشفة
     */
    public function cleanupOldMemories(): int
    {
        try {
            // أرشفة الذكريات منتهية الصلاحية
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_context_memory
                SET is_archived = TRUE
                WHERE conversation_id = :conv_id
                    AND (
                        expiry_date < NOW()
                        OR memory_strength < 0.2
                    )
                    AND is_archived = FALSE
            ");
            
            $stmt->execute([':conv_id' => $this->conversationId]);
            $archived = $stmt->rowCount();
            
            Logger::info('Old memories cleaned up', [
                'conversation_id' => $this->conversationId,
                'archived_count' => $archived
            ]);
            
            return $archived;
            
        } catch (Exception $e) {
            Logger::error('Failed to cleanup old memories', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }
    
    // ==================================================
    // وظائف مساعدة
    // ==================================================
    
    /**
     * تحميل الذاكرة النشطة إلى Cache
     */
    private function loadActiveMemory(): void
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id,
                    context_type,
                    memory_content,
                    memory_keywords,
                    context_entities,
                    importance_score
                FROM lamaia_context_memory
                WHERE conversation_id = :conv_id
                    AND session_id = :session_id
                    AND is_archived = FALSE
                    AND (expiry_date IS NULL OR expiry_date > NOW())
                ORDER BY importance_score DESC, last_accessed DESC
                LIMIT :limit
            ");
            
            $stmt->bindValue(':conv_id', $this->conversationId, PDO::PARAM_INT);
            $stmt->bindValue(':session_id', $this->sessionId, PDO::PARAM_STR);
            $stmt->bindValue(':limit', self::CACHE_LIMIT, PDO::PARAM_INT);
            $stmt->execute();
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $this->memoryCache[$row['id']] = $this->parseMemoryRow($row);
            }
            
        } catch (Exception $e) {
            Logger::error('Failed to load active memory', [
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * إضافة ذاكرة إلى Cache
     * 
     * @param array $memory بيانات الذاكرة
     */
    private function addToCache(array $memory): void
    {
        $this->memoryCache[$memory['id']] = $memory;
        
        // تحديد حجم Cache
        if (count($this->memoryCache) > self::CACHE_LIMIT) {
            array_shift($this->memoryCache);
        }
    }
    
    /**
     * تحليل صف الذاكرة من قاعدة البيانات
     * 
     * @param array $row صف من قاعدة البيانات
     * @return array الذاكرة المحللة
     */
    private function parseMemoryRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'context_type' => $row['context_type'],
            'content' => json_decode($row['memory_content'] ?? '{}', true),
            'keywords' => json_decode($row['memory_keywords'] ?? '[]', true),
            'entities' => json_decode($row['context_entities'] ?? '[]', true),
            'importance_score' => (float) ($row['importance_score'] ?? 0),
            'relevance_score' => (float) ($row['relevance_score'] ?? 0),
            'memory_strength' => (float) ($row['memory_strength'] ?? 0),
            'access_frequency' => (int) ($row['access_frequency'] ?? 0),
            'created_at' => $row['created_at'] ?? null
        ];
    }
    
    /**
     * حساب تاريخ انتهاء الصلاحية حسب النوع والأهمية
     * 
     * @param string $type نوع الذاكرة
     * @param float $importance الأهمية
     * @return string|null تاريخ الانتهاء
     */
    private function calculateExpiryDate(string $type, float $importance): ?string
    {
        // الذكريات المهمة جداً لا تنتهي صلاحيتها
        if ($importance >= 0.9) {
            return null;
        }
        
        // حساب عدد الأيام حسب الأهمية
        $days = (int) (self::MEMORY_RETENTION_DAYS * $importance);
        $days = max($days, 7); // على الأقل أسبوع
        
        $expiryDate = new \DateTime('now', new \DateTimeZone('Africa/Cairo'));
        $expiryDate->modify("+{$days} days");
        
        return $expiryDate->format('Y-m-d H:i:s');
    }
    
    /**
     * حساب وزن الاحتفاظ بالذاكرة
     * 
     * @param float $importance الأهمية
     * @param string $type النوع
     * @return float وزن الاحتفاظ
     */
    private function calculateRetentionWeight(float $importance, string $type): float
    {
        $baseWeight = $importance;
        
        // أنواع معينة تحصل على وزن إضافي
        $typeWeights = [
            'user_preference' => 0.2,
            'user_profile' => 0.2,
            'context_information' => 0.1,
            'conversation_history' => 0.0,
            'interaction_pattern' => 0.15
        ];
        
        $bonus = $typeWeights[$type] ?? 0;
        
        return min(1.0, $baseWeight + $bonus);
    }
    
    /**
     * تحديث آخر وصول للذاكرة
     * 
     * @param int $memoryId معرّف الذاكرة
     */
    private function updateLastAccessed(int $memoryId): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE lamaia_context_memory
                SET 
                    last_accessed = NOW(),
                    access_frequency = access_frequency + 1
                WHERE id = :id
            ");
            
            $stmt->execute([':id' => $memoryId]);
            
        } catch (Exception $e) {
            // فشل صامت - غير حرج
            Logger::debug('Failed to update last accessed', [
                'memory_id' => $memoryId
            ]);
        }
    }
    
    /**
     * الحصول على إحصائيات الذاكرة
     * 
     * @return array إحصائيات مفصلة
     */
    public function getMemoryStatistics(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    context_type,
                    COUNT(*) as count,
                    AVG(importance_score) as avg_importance,
                    AVG(memory_strength) as avg_strength,
                    SUM(access_frequency) as total_accesses
                FROM lamaia_context_memory
                WHERE conversation_id = :conv_id
                    AND is_archived = FALSE
                GROUP BY context_type
            ");
            
            $stmt->execute([':conv_id' => $this->conversationId]);
            
            $stats = [
                'conversation_id' => $this->conversationId,
                'by_type' => [],
                'total_memories' => 0,
                'cache_size' => count($this->memoryCache)
            ];
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['by_type'][$row['context_type']] = [
                    'count' => (int) $row['count'],
                    'avg_importance' => round((float) $row['avg_importance'], 2),
                    'avg_strength' => round((float) $row['avg_strength'], 2),
                    'total_accesses' => (int) $row['total_accesses']
                ];
                $stats['total_memories'] += (int) $row['count'];
            }
            
            return $stats;
            
        } catch (Exception $e) {
            Logger::error('Failed to get memory statistics', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}