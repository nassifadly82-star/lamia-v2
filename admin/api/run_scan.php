<?php
declare(strict_types=1);

$APP = dirname(__DIR__,2).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';

Security::startSessionJSON();
if (!in_array($_SESSION['user']['role']??'user',['admin','super'])) {
  http_response_code(403); 
  echo json_encode(['ok'=>false,'error'=>'forbidden']); 
  exit;
}

require_once dirname(__DIR__,2).'/scraper/scan.php'; // يحتوي run_full_scan()

$pdo = DB::pdo();

// إنشاء معرف مهمة فريد
$taskId = 'initial_scan_' . time() . '_' . ($_SESSION['user']['id'] ?? 0);

try {
  // تسجيل بداية المهمة
  $stmt = $pdo->prepare("
    INSERT INTO task_progress (task_id, task_name, task_type, status, progress, user_id, start_time) 
    VALUES (?, ?, ?, ?, ?, ?, NOW())
  ");
  $stmt->execute([
    $taskId, 
    'المسح الأولي للنظام', 
    'initial_scan', 
    'running', 
    0, 
    $_SESSION['user']['id'] ?? null
  ]);

  // دالة تحديث التقدم
  function update_scan_progress(PDO $pdo, string $taskId, int $progress, string $step): void {
    try {
      $stmt = $pdo->prepare("
        UPDATE task_progress 
        SET progress = ?, current_step = ?, updated_at = NOW() 
        WHERE task_id = ?
      ");
      $stmt->execute([$progress, $step, $taskId]);
    } catch (Throwable $e) {
      // تجاهل أخطاء تحديث التقدم
      error_log("Scan progress update failed: " . $e->getMessage());
    }
  }

  // بدء عملية المسح الأولي مع تتبع التقدم
  update_scan_progress($pdo, $taskId, 5, 'تحضير المسح الأولي للنظام');
  
  // تحضير البيئة والإعدادات
  update_scan_progress($pdo, $taskId, 10, 'فحص إعدادات النظام');
  
  // التحقق من حالة الاتصال
  update_scan_progress($pdo, $taskId, 15, 'فحص اتصالات قاعدة البيانات');
  
  // تشغيل المسح الكامل مع تمرير معرف المهمة
  update_scan_progress($pdo, $taskId, 20, 'بدء عملية المسح الشامل');
  
  $res = \Scraper\run_full_scan(true, $taskId, $pdo);
  
  // تحديث إعدادات النظام
  update_scan_progress($pdo, $taskId, 85, 'تحديث حالة النظام');
  
  $now = (new DateTime('now', new DateTimeZone('Africa/Cairo')))->format('Y-m-d H:i:s');
  $noticeUntil = (new DateTime('now', new DateTimeZone('Africa/Cairo')))
    ->modify('+30 seconds')
    ->format('Y-m-d H:i:s');

  $up = $pdo->prepare("INSERT INTO system_state(k,v,updated_at) VALUES(:k,:v,NOW())
                       ON DUPLICATE KEY UPDATE v=VALUES(v), updated_at=NOW()");
  
  // تسجيل إكمال أول تشغيل
  update_scan_progress($pdo, $taskId, 90, 'تسجيل إكمال المسح الأولي');
  $up->execute([':k'=>'first_run_completed',':v'=>'1']);
  
  // تسجيل وقت آخر مسح
  update_scan_progress($pdo, $taskId, 95, 'حفظ معلومات المسح');
  $up->execute([':k'=>'last_scan_at',':v'=>$now]);
  $up->execute([':k'=>'last_scan_notice_until',':v'=>$noticeUntil]);

  // إكمال المهمة
  update_scan_progress($pdo, $taskId, 100, 'تم إكمال المسح الأولي بنجاح');
  
  // تحديث حالة المهمة في قاعدة البيانات
  $stmt = $pdo->prepare("
    UPDATE task_progress 
    SET status = 'completed', progress = 100, end_time = NOW(), 
        result_data = ? 
    WHERE task_id = ?
  ");
  $stmt->execute([
    json_encode([
      'scan_result' => $res,
      'first_run_completed' => true,
      'last_scan_time' => $now,
      'total_items' => $res['total_items'] ?? 0,
      'scan_duration' => $res['duration'] ?? 0,
      'sources_processed' => $res['processed_sources'] ?? 0
    ]), 
    $taskId
  ]);

  // تسجيل في سجل النشاط
  if (isset($_SESSION['user']['id'])) {
    try {
      $logStmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, ?, ?, NOW())
      ");
      $logStmt->execute([
        $_SESSION['user']['id'],
        'initial_scan_completed',
        json_encode([
          'task_id' => $taskId,
          'items_found' => $res['total_items'] ?? 0,
          'duration' => $res['duration'] ?? 0
        ])
      ]);
    } catch (Throwable $e) {
      // تجاهل أخطاء تسجيل النشاط
      error_log("Activity log failed: " . $e->getMessage());
    }
  }

  // إرجاع النتيجة مع معرف المهمة
  echo json_encode([
    'ok' => true,
    'result' => $res,
    'task_id' => $taskId,
    'first_run_completed' => true,
    'message' => 'تم إكمال المسح الأولي بنجاح'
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
    
    // تسجيل الخطأ في سجل النشاط
    if (isset($_SESSION['user']['id'])) {
      $logStmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, ?, ?, NOW())
      ");
      $logStmt->execute([
        $_SESSION['user']['id'],
        'initial_scan_failed',
        json_encode([
          'task_id' => $taskId,
          'error' => $e->getMessage(),
          'file' => $e->getFile(),
          'line' => $e->getLine()
        ])
      ]);
    }
  } catch (Throwable $e2) {
    // تجاهل أخطاء تحديث قاعدة البيانات
    error_log("Failed to update task status: " . $e2->getMessage());
  }

  // تسجيل الخطأ في ملف السجل
  error_log("Initial scan failed: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());

  // إرجاع رسالة الخطأ
  http_response_code(500);
  echo json_encode([
    'ok' => false,
    'error' => $e->getMessage(),
    'task_id' => $taskId,
    'details' => [
      'file' => basename($e->getFile()),
      'line' => $e->getLine(),
      'trace' => array_slice($e->getTrace(), 0, 3) // أول 3 مستويات من المكدس
    ]
  ], JSON_UNESCAPED_UNICODE);
}

/* 
تحديثات مقترحة لملف scraper/scan.php لدعم تتبع التقدم:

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
        if ($verbose) {
          error_log("Progress update failed: " . $e->getMessage());
        }
      }
    }
  };

  try {
    $updateProgress(25, 'تحليل الصفحات والمصادر المستهدفة');
    
    // تحضير قائمة المصادر للمسح
    $sources = get_scan_sources();
    $totalSources = count($sources);
    $processedSources = 0;
    
    $results = [
      'total_sources' => $totalSources,
      'processed_sources' => 0,
      'total_items' => 0,
      'new_items' => 0,
      'updated_items' => 0,
      'skipped_items' => 0,
      'errors' => [],
      'warnings' => [],
      'start_time' => date('Y-m-d H:i:s'),
      'duration' => 0,
      'scan_type' => 'full_scan'
    ];
    
    $updateProgress(30, 'بدء معالجة المصادر');
    
    foreach ($sources as $index => $source) {
      $processedSources++;
      $progress = 30 + (int)(($processedSources / $totalSources) * 50);
      $updateProgress($progress, "معالجة: {$source['name']} ({$processedSources}/{$totalSources})");
      
      try {
        // معالجة كل مصدر
        $sourceResult = process_scan_source($source, $verbose);
        
        $results['total_items'] += $sourceResult['items_count'] ?? 0;
        $results['new_items'] += $sourceResult['new_items'] ?? 0;
        $results['updated_items'] += $sourceResult['updated_items'] ?? 0;
        $results['skipped_items'] += $sourceResult['skipped_items'] ?? 0;
        
        // إضافة التحذيرات إن وجدت
        if (!empty($sourceResult['warnings'])) {
          $results['warnings'] = array_merge($results['warnings'], $sourceResult['warnings']);
        }
        
        if ($verbose) {
          echo "✓ تم معالجة {$source['name']}: {$sourceResult['items_count']} عنصر\n";
        }
        
      } catch (Throwable $e) {
        $errorInfo = [
          'source' => $source['name'] ?? 'unknown',
          'url' => $source['url'] ?? '',
          'error' => $e->getMessage(),
          'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $results['errors'][] = $errorInfo;
        
        if ($verbose) {
          error_log("خطأ في معالجة {$source['name']}: " . $e->getMessage());
        }
      }
      
      // استراحة قصيرة لتجنب الحمل الزائد
      if ($processedSources % 5 === 0) {
        usleep(100000); // 0.1 ثانية
      }
    }
    
    $updateProgress(82, 'تنظيف وتحسين البيانات');
    
    // تنظيف البيانات المكررة والقديمة
    $cleanupResult = cleanup_scan_data($verbose);
    $results['cleanup'] = $cleanupResult;
    
    $updateProgress(88, 'تحديث فهارس البحث');
    
    // تحديث فهارس البحث والإحصائيات
    update_search_indexes();
    
    $updateProgress(92, 'حساب الإحصائيات النهائية');
    
    $results['processed_sources'] = $processedSources;
    $results['duration'] = round(microtime(true) - $startTime, 2);
    $results['end_time'] = date('Y-m-d H:i:s');
    $results['success_rate'] = $totalSources > 0 ? round(($processedSources - count($results['errors'])) / $totalSources * 100, 2) : 100;
    
    // إحصائيات إضافية
    $results['memory_peak'] = memory_get_peak_usage(true);
    $results['memory_current'] = memory_get_usage(true);
    
    if ($verbose) {
      echo "\n=== تقرير المسح النهائي ===\n";
      echo "إجمالي المصادر: {$totalSources}\n";
      echo "المعالجة بنجاح: " . ($processedSources - count($results['errors'])) . "\n";
      echo "الأخطاء: " . count($results['errors']) . "\n";
      echo "إجمالي العناصر: {$results['total_items']}\n";
      echo "عناصر جديدة: {$results['new_items']}\n";
      echo "عناصر محدثة: {$results['updated_items']}\n";
      echo "المدة: {$results['duration']} ثانية\n";
      echo "معدل النجاح: {$results['success_rate']}%\n";
    }
    
    return $results;
    
  } catch (Throwable $e) {
    $updateProgress(0, 'فشل في عملية المسح: ' . $e->getMessage());
    
    if ($verbose) {
      error_log("خطأ عام في المسح: " . $e->getMessage());
    }
    
    throw $e;
  }
}

function get_scan_sources(): array {
  // إرجاع قائمة بجميع المصادر المطلوب مسحها
  // يمكن قراءتها من قاعدة البيانات أو ملف إعدادات
  return [
    [
      'name' => 'الصفحة الرئيسية',
      'url' => 'https://example.com',
      'type' => 'homepage',
      'priority' => 1
    ],
    [
      'name' => 'صفحة المنتجات',
      'url' => 'https://example.com/products',
      'type' => 'products',
      'priority' => 2
    ],
    [
      'name' => 'صفحة الأخبار',
      'url' => 'https://example.com/news',
      'type' => 'news',
      'priority' => 3
    ]
  ];
}

function process_scan_source(array $source, bool $verbose = false): array {
  // معالجة مصدر واحد وإرجاع النتائج التفصيلية
  $result = [
    'items_count' => 0,
    'new_items' => 0,
    'updated_items' => 0,
    'skipped_items' => 0,
    'warnings' => []
  ];
  
  // منطق معالجة المصدر حسب نوعه
  switch ($source['type'] ?? 'default') {
    case 'homepage':
      $result = process_homepage($source, $verbose);
      break;
    case 'products':
      $result = process_products_page($source, $verbose);
      break;
    case 'news':
      $result = process_news_page($source, $verbose);
      break;
    default:
      $result = process_generic_page($source, $verbose);
      break;
  }
  
  return $result;
}

function cleanup_scan_data(bool $verbose = false): array {
  // تنظيف البيانات المكررة والقديمة
  $cleanupResult = [
    'duplicates_removed' => 0,
    'old_items_archived' => 0,
    'broken_links_removed' => 0
  ];
  
  // منطق التنظيف...
  
  return $cleanupResult;
}

function update_search_indexes(): void {
  // تحديث فهارس البحث والإحصائيات
  // منطق تحديث الفهارس...
}
*/