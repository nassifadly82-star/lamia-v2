<?php
declare(strict_types=1);

$APP = dirname(__DIR__,2).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';

Security::startSessionJSON();
if (empty($_SESSION['uid'])) { 
  http_response_code(401); 
  echo json_encode(['ok'=>false,'error'=>'unauth']); 
  exit; 
}

require_once dirname(__DIR__,2).'/scraper/scan.php';

$pdo = DB::pdo();

// إنشاء معرف مهمة فريد
$taskId = 'collect_scan_' . time() . '_' . ($_SESSION['uid'] ?? 0);

try {
  // تسجيل بداية المهمة
  $stmt = $pdo->prepare("
    INSERT INTO task_progress (task_id, task_name, task_type, status, progress, user_id, start_time) 
    VALUES (?, ?, ?, ?, ?, ?, NOW())
  ");
  $stmt->execute([
    $taskId, 
    'مسح وجمع البيانات', 
    'data_collection', 
    'running', 
    0, 
    $_SESSION['uid'] ?? null
  ]);

  // دالة تحديث التقدم
  function update_collect_progress(PDO $pdo, string $taskId, int $progress, string $step): void {
    try {
      $stmt = $pdo->prepare("
        UPDATE task_progress 
        SET progress = ?, current_step = ?, updated_at = NOW() 
        WHERE task_id = ?
      ");
      $stmt->execute([$progress, $step, $taskId]);
    } catch (Throwable $e) {
      // تجاهل أخطاء تحديث التقدم
      error_log("Progress update failed: " . $e->getMessage());
    }
  }

  // بدء عملية المسح مع تتبع التقدم
  update_collect_progress($pdo, $taskId, 5, 'بدء عملية مسح البيانات');
  
  // تشغيل المسح الأساسي
  update_collect_progress($pdo, $taskId, 15, 'تحضير أدوات المسح');
  
  // استدعاء دالة المسح مع تمرير معرف المهمة لتتبع التقدم
  $res = \Scraper\run_full_scan(true, $taskId, $pdo);
  
  // تحديث معلومات النظام
  update_collect_progress($pdo, $taskId, 90, 'تحديث إعدادات النظام');
  
  $noticeUntil = (new DateTime('now', new DateTimeZone('Africa/Cairo')))
    ->modify('+30 seconds')
    ->format('Y-m-d H:i:s');

  $up = $pdo->prepare("INSERT INTO system_state(k,v,updated_at) VALUES(:k,:v,NOW())
                       ON DUPLICATE KEY UPDATE v=VALUES(v), updated_at=NOW()");
  $up->execute([':k'=>'last_scan_notice_until',':v'=>$noticeUntil]);

  // إكمال المهمة
  update_collect_progress($pdo, $taskId, 100, 'تم إكمال عملية المسح بنجاح');
  
  // تحديث حالة المهمة
  $stmt = $pdo->prepare("
    UPDATE task_progress 
    SET status = 'completed', progress = 100, end_time = NOW(), 
        result_data = ? 
    WHERE task_id = ?
  ");
  $stmt->execute([
    json_encode([
      'scan_result' => $res,
      'items_processed' => $res['total_items'] ?? 0,
      'scan_duration' => $res['duration'] ?? 0
    ]), 
    $taskId
  ]);

  // إرجاع النتيجة مع معرف المهمة
  echo json_encode([
    'ok' => true,
    'result' => $res,
    'task_id' => $taskId,
    'message' => 'تم إكمال عملية المسح بنجاح'
  ], JSON_UNESCAPED_UNICODE);

} catch(Throwable $e) {
  // تسجيل الخطأ في قاعدة البيانات
  try {
    $stmt = $pdo->prepare("
      UPDATE task_progress 
      SET status = 'failed', end_time = NOW(), error_message = ? 
      WHERE task_id = ?
    ");
    $stmt->execute([$e->getMessage(), $taskId]);
  } catch (Throwable $e2) {
    // تجاهل أخطاء تحديث قاعدة البيانات
    error_log("Failed to update task status: " . $e2->getMessage());
  }

  // إرجاع رسالة الخطأ
  http_response_code(500);
  echo json_encode([
    'ok' => false,
    'error' => $e->getMessage(),
    'task_id' => $taskId
  ], JSON_UNESCAPED_UNICODE);
}

// دالة محسّنة لمسح البيانات مع تتبع التقدم (للإضافة في ملف scraper/scan.php)
/*
namespace Scraper;

function run_full_scan(bool $verbose = false, string $taskId = null, $pdo = null): array {
  $startTime = microtime(true);
  
  // دالة تحديث التقدم الداخلية
  $updateProgress = function(int $progress, string $step) use ($taskId, $pdo) {
    if ($taskId && $pdo) {
      try {
        $stmt = $pdo->prepare("
          UPDATE task_progress 
          SET progress = ?, current_step = ?, updated_at = NOW() 
          WHERE task_id = ?
        ");
        $stmt->execute([$progress, $step, $taskId]);
      } catch (Throwable $e) {
        // تجاهل أخطاء التحديث
      }
    }
  };

  try {
    $updateProgress(20, 'تحليل الصفحات المستهدفة');
    
    // تحضير قائمة المصادر
    $sources = get_all_sources();
    $totalSources = count($sources);
    $processedSources = 0;
    
    $results = [
      'total_sources' => $totalSources,
      'processed_sources' => 0,
      'total_items' => 0,
      'new_items' => 0,
      'updated_items' => 0,
      'errors' => [],
      'start_time' => date('Y-m-d H:i:s'),
      'duration' => 0
    ];
    
    foreach ($sources as $source) {
      $processedSources++;
      $progress = 20 + (int)(($processedSources / $totalSources) * 60);
      $updateProgress($progress, "معالجة مصدر: {$source['name']} ({$processedSources}/{$totalSources})");
      
      try {
        // معالجة كل مصدر
        $sourceResult = process_source($source);
        
        $results['total_items'] += $sourceResult['items_count'] ?? 0;
        $results['new_items'] += $sourceResult['new_items'] ?? 0;
        $results['updated_items'] += $sourceResult['updated_items'] ?? 0;
        
      } catch (Throwable $e) {
        $results['errors'][] = [
          'source' => $source['name'] ?? 'unknown',
          'error' => $e->getMessage()
        ];
        
        if ($verbose) {
          error_log("Error processing source {$source['name']}: " . $e->getMessage());
        }
      }
    }
    
    $updateProgress(85, 'تنظيف وتحديث البيانات');
    
    // تنظيف البيانات القديمة والمكررة
    cleanup_old_data();
    
    $updateProgress(95, 'إنهاء عملية المسح');
    
    $results['processed_sources'] = $processedSources;
    $results['duration'] = round(microtime(true) - $startTime, 2);
    $results['end_time'] = date('Y-m-d H:i:s');
    
    return $results;
    
  } catch (Throwable $e) {
    $updateProgress(0, 'فشل في عملية المسح: ' . $e->getMessage());
    throw $e;
  }
}

function get_all_sources(): array {
  // إرجاع قائمة بجميع المصادر المطلوب مسحها
  return [
    ['name' => 'المصدر الأول', 'url' => 'https://example1.com'],
    ['name' => 'المصدر الثاني', 'url' => 'https://example2.com'],
    // إضافة المزيد من المصادر حسب الحاجة
  ];
}

function process_source(array $source): array {
  // معالجة مصدر واحد وإرجاع النتائج
  // هذه دالة مثال يجب تخصيصها حسب نوع البيانات المطلوب مسحها
  
  return [
    'items_count' => 10,
    'new_items' => 5,
    'updated_items' => 3
  ];
}

function cleanup_old_data(): void {
  // تنظيف البيانات القديمة والمكررة
  // يمكن إضافة منطق تنظيف مخصص هنا
}
*/