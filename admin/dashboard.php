<?php
/**
 * لوحة التحكم الرئيسية المحدثة - Dashboard
 * 
 * تم التحديث لإضافة قسم لامايا نصيف مع الإحصائيات والمؤشرات
 * تم إصلاح جميع Ternary Operators والأكواد المقطوعة
 * 
 * @package    LamiaNassif
 * @version    2.0
 * @updated    2025-10-01
 * @fixed      Ternary operators and incomplete code blocks
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

Security::startSession();

/* تبديل اللغة من الرابط */
if (isset($_GET['lang'])) {
  I18n::setLang($_GET['lang']);
  Helpers::redirect('/admin/dashboard.php');
}
$lang = I18n::lang();

$user = $_SESSION['user'] ?? null;
if (!$user) { 
  Helpers::redirect('/admin/login.php'); 
}

$PAGE_TITLE = ($lang === 'ar') ? 'لوحة التحكم' : 'Dashboard';
require __DIR__.'/_layout.php';

$pdo = null;
$dbConnected = false;
$stats = [];
$lamaiaStats = [];
$systemState = [];
$recentTasks = [];

try {
  $pdo = DB::pdo();
  $dbConnected = true;

  // ==========================================
  // إحصائيات عامة للنظام
  // ==========================================
  $stats = [
    'users' => 0,
    'connectors' => 0,
    'messages' => 0,
    'leads' => 0,
    'active_tasks' => 0,
    'completed_tasks' => 0
  ];

  // عدد المستخدمين
  try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    $stats['users'] = (int)$stmt->fetchColumn();
  } catch (Throwable $e) { 
    error_log("Dashboard Stats Error (users): " . $e->getMessage());
  }

  // عدد الموصلات
  try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM connectors");
    $stats['connectors'] = (int)$stmt->fetchColumn();
  } catch (Throwable $e) { 
    error_log("Dashboard Stats Error (connectors): " . $e->getMessage());
  }

  // عدد الرسائل (آخر 30 يوم)
  try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM messages_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $stats['messages'] = (int)$stmt->fetchColumn();
  } catch (Throwable $e) { 
    error_log("Dashboard Stats Error (messages): " . $e->getMessage());
  }

  // عدد العملاء المحتملين
  try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $stats['leads'] = (int)$stmt->fetchColumn();
  } catch (Throwable $e) { 
    error_log("Dashboard Stats Error (leads): " . $e->getMessage());
  }

  // إحصائيات المهام
  try {
    $stmt = $pdo->query("
      SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status IN ('pending', 'in_progress') THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
      FROM task_progress
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $taskStats = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($taskStats) {
      $stats['active_tasks'] = (int)($taskStats['active'] ?? 0);
      $stats['completed_tasks'] = (int)($taskStats['completed'] ?? 0);
    }
  } catch (Throwable $e) { 
    error_log("Dashboard Stats Error (tasks): " . $e->getMessage());
  }

  // ==========================================
  // إحصائيات لامايا نصيف
  // ==========================================
  $lamaiaStats = [
    'conversations_today' => 0,
    'active_conversations' => 0,
    'avg_response_time' => 0,
    'customer_satisfaction' => 0
  ];

  try {
    $stmt = $pdo->query("
      SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today,
        SUM(CASE WHEN status = 'active' AND updated_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) THEN 1 ELSE 0 END) as active
      FROM conversations 
      WHERE chatbot_type = 'lamia_nassif'
    ");
    $convStats = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($convStats) {
      $lamaiaStats['conversations_today'] = (int)($convStats['today'] ?? 0);
      $lamaiaStats['active_conversations'] = (int)($convStats['active'] ?? 0);
    }
  } catch (Throwable $e) { 
    error_log("Dashboard Lamaia Stats Error: " . $e->getMessage());
  }

  // متوسط وقت الاستجابة
  try {
    $stmt = $pdo->query("
      SELECT AVG(response_time_seconds) as avg_response
      FROM conversation_metrics 
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $avgResp = $stmt->fetchColumn();
    $lamaiaStats['avg_response_time'] = $avgResp ? round((float)$avgResp, 1) : 0;
  } catch (Throwable $e) { 
    error_log("Dashboard Lamaia Response Time Error: " . $e->getMessage());
  }

  // تقييم رضا العملاء
  try {
    $stmt = $pdo->query("
      SELECT AVG(rating) as avg_rating
      FROM conversation_feedback 
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      AND rating > 0
    ");
    $avgRating = $stmt->fetchColumn();
    $lamaiaStats['customer_satisfaction'] = $avgRating ? round((float)$avgRating, 1) : 0;
  } catch (Throwable $e) { 
    error_log("Dashboard Lamaia Satisfaction Error: " . $e->getMessage());
  }

  // ==========================================
  // حالة النظام
  // ==========================================
  $systemState = [
    'php_version' => PHP_VERSION,
    'server_time' => date('Y-m-d H:i:s'),
    'database_connected' => $dbConnected,
    'storage_used' => 0,
    'memory_usage' => 0
  ];

  // استخدام الذاكرة
  $systemState['memory_usage'] = round(memory_get_usage(true) / 1024 / 1024, 2);

  // حجم التخزين المستخدم
  $storageDir = dirname(__DIR__).'/storage';
  if (is_dir($storageDir)) {
    try {
      $size = 0;
      $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($storageDir, FilesystemIterator::SKIP_DOTS)
      );
      foreach ($iterator as $file) {
        if ($file->isFile()) {
          $size += $file->getSize();
        }
      }
      $systemState['storage_used'] = round($size / 1024 / 1024, 2);
    } catch (Throwable $e) { 
      error_log("Dashboard Storage Calculation Error: " . $e->getMessage());
    }
  }

  // ==========================================
  // المهام الحديثة
  // ==========================================
  try {
    $stmt = $pdo->query("
      SELECT 
        task_id,
        task_name,
        task_type,
        status,
        progress,
        current_step,
        TIMESTAMPDIFF(SECOND, start_time, COALESCE(end_time, NOW())) as duration_seconds,
        created_at
      FROM task_progress
      ORDER BY created_at DESC
      LIMIT 5
    ");
    $recentTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) { 
    error_log("Dashboard Recent Tasks Error: " . $e->getMessage());
    $recentTasks = [];
  }

} catch (Throwable $e) {
  error_log("Dashboard Critical Error: " . $e->getMessage());
  $dbConnected = false;
}

// دالة مساعدة لترجمة حالة المهمة
function getStatusText($status) {
  global $lang;
  $statuses = [
    'pending' => ($lang === 'ar') ? 'قيد الانتظار' : 'Pending',
    'in_progress' => ($lang === 'ar') ? 'قيد التنفيذ' : 'In Progress',
    'completed' => ($lang === 'ar') ? 'مكتملة' : 'Completed',
    'failed' => ($lang === 'ar') ? 'فشلت' : 'Failed',
    'cancelled' => ($lang === 'ar') ? 'ملغاة' : 'Cancelled'
  ];
  return $statuses[$status] ?? $status;
}
?>

<!-- ============================================
     الإحصائيات العامة
============================================= -->
<div class="card">
  <h2><?= ($lang === 'ar') ? '📊 الإحصائيات العامة' : '📊 General Statistics' ?></h2>
  <div class="stats-grid" style="margin-top:16px">
    
    <!-- عدد المستخدمين -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['users']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'المستخدمون' : 'Users' ?></div>
    </div>
    
    <!-- عدد الموصلات -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['connectors']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'الموصلات' : 'Connectors' ?></div>
    </div>
    
    <!-- عدد الرسائل -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['messages']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'الرسائل (30 يوم)' : 'Messages (30d)' ?></div>
    </div>
    
    <!-- عدد العملاء المحتملين -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['leads']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'عملاء محتملون' : 'Leads' ?></div>
    </div>
    
    <!-- المهام النشطة -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['active_tasks']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'مهام نشطة' : 'Active Tasks' ?></div>
    </div>
    
    <!-- المهام المكتملة -->
    <div class="stat-card">
      <div class="stat-number"><?= number_format($stats['completed_tasks']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'مهام مكتملة' : 'Completed Tasks' ?></div>
    </div>
  </div>
</div>

<!-- ============================================
     إحصائيات لامايا نصيف
============================================= -->
<div class="card lamia-section">
  <div class="section-header">
    <h2><?= ($lang === 'ar') ? '🤖 لامايا نصيف - الأداء' : '🤖 Lamia Nassif - Performance' ?></h2>
    <a href="/admin/lamia_nassif_dashboard.php?lang=<?= $lang ?>" class="btn btn-outline btn-sm">
      <?= ($lang === 'ar') ? 'عرض التفاصيل الكاملة' : 'View Full Details' ?>
    </a>
  </div>
  
  <div class="stats-grid" style="margin-top:16px">
    
    <!-- محادثات اليوم -->
    <div class="stat-card lamia-stat active">
      <div class="stat-number"><?= number_format($lamaiaStats['conversations_today']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'محادثات اليوم' : 'Today Conversations' ?></div>
    </div>
    
    <!-- محادثات نشطة -->
    <div class="stat-card lamia-stat active">
      <div class="stat-number"><?= number_format($lamaiaStats['active_conversations']) ?></div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'محادثات نشطة' : 'Active Conversations' ?></div>
    </div>
    
    <!-- متوسط وقت الاستجابة -->
    <div class="stat-card lamia-stat">
      <div class="stat-number"><?= $lamaiaStats['avg_response_time'] ?>s</div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'وقت الاستجابة' : 'Response Time' ?></div>
    </div>
    
    <!-- رضا العملاء -->
    <div class="stat-card lamia-stat">
      <div class="stat-number"><?= $lamaiaStats['customer_satisfaction'] ?>/5</div>
      <div class="stat-label"><?= ($lang === 'ar') ? 'رضا العملاء' : 'Satisfaction' ?></div>
    </div>
  </div>
</div>

<!-- ============================================
     حالة النظام
============================================= -->
<div class="card">
  <h2><?= ($lang === 'ar') ? '⚙️ حالة النظام' : '⚙️ System Status' ?></h2>
  
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-top:16px">
    
    <!-- PHP Version -->
    <div class="system-info">
      <div class="info-label"><?= ($lang === 'ar') ? 'إصدار PHP' : 'PHP Version' ?></div>
      <div class="info-value"><?= Helpers::e($systemState['php_version']) ?></div>
    </div>
    
    <!-- Server Time -->
    <div class="system-info">
      <div class="info-label"><?= ($lang === 'ar') ? 'وقت السيرفر' : 'Server Time' ?></div>
      <div class="info-value"><?= Helpers::e($systemState['server_time']) ?></div>
    </div>
    
    <!-- Memory Usage -->
    <div class="system-info">
      <div class="info-label"><?= ($lang === 'ar') ? 'استخدام الذاكرة' : 'Memory Usage' ?></div>
      <div class="info-value"><?= $systemState['memory_usage'] ?> MB</div>
    </div>
    
    <!-- Storage Used -->
    <div class="system-info">
      <div class="info-label"><?= ($lang === 'ar') ? 'مساحة التخزين' : 'Storage Used' ?></div>
      <div class="info-value"><?= $systemState['storage_used'] ?> MB</div>
    </div>
  </div>
  
  <!-- Database Status -->
  <div class="database-status" style="margin-top:16px;padding:12px;border-radius:8px;background:#f3f4f6">
    <div class="status-indicator" style="background:<?= $dbConnected ? '#10b981' : '#ef4444' ?>"></div>
    <span class="status-text">
      <?= $dbConnected 
        ? (($lang === 'ar') ? 'قاعدة البيانات متصلة' : 'Database Connected')
        : (($lang === 'ar') ? 'قاعدة البيانات غير متصلة' : 'Database Disconnected')
      ?>
    </span>
  </div>
</div>

<!-- ============================================
     المهام الحديثة
============================================= -->
<?php if (!empty($recentTasks)): ?>
<div class="card">
  <h3><?= ($lang === 'ar') ? 'المهام الحديثة' : 'Recent Tasks' ?></h3>
  <div style="display:flex;flex-direction:column;gap:12px;margin-top:12px">
    <?php foreach ($recentTasks as $task): ?>
    <div class="task-card">
      <div style="display:flex;justify-content:space-between;align-items:start">
        <div>
          <div style="font-weight:600;margin-bottom:4px">
            <?= Helpers::e($task['task_name'] ?? 'مهمة') ?>
          </div>
          <div style="font-size:13px;color:#666">
            <?= Helpers::e($task['task_type'] ?? '') ?>
            <?php if (!empty($task['current_step'])): ?>
              — <?= Helpers::e($task['current_step']) ?>
            <?php endif; ?>
          </div>
          <?php if (!empty($task['duration_seconds']) && $task['status'] === 'completed'): ?>
          <div style="font-size:12px;color:#999;margin-top:4px">
            <?= ($lang === 'ar') ? 'المدة:' : 'Duration:' ?> 
            <?= gmdate('H:i:s', (int)$task['duration_seconds']) ?>
          </div>
          <?php endif; ?>
        </div>
        
        <div style="text-align:<?= ($lang === 'ar') ? 'left' : 'right' ?>">
          <div class="task-status status-<?= Helpers::e($task['status']) ?>">
            <?= getStatusText($task['status']) ?>
          </div>
          <div class="task-progress" style="font-size:13px;color:#666;margin-top:4px">
            <?= (int)$task['progress'] ?>%
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  
  <div style="text-align:center;margin-top:16px">
    <a href="/admin/tasks.php?lang=<?= $lang ?>" class="btn btn-outline btn-sm">
      <?= ($lang === 'ar') ? 'عرض جميع المهام' : 'View All Tasks' ?>
    </a>
  </div>
</div>
<?php endif; ?>

<style>
/* الإحصائيات */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
}

.stat-card {
  background: white;
  padding: 20px;
  border-radius: 12px;
  border: 1px solid #e5e7eb;
  text-align: center;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.stat-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.stat-number {
  font-size: 32px;
  font-weight: bold;
  color: #1f2937;
  margin-bottom: 8px;
}

.stat-label {
  font-size: 14px;
  color: #6b7280;
  font-weight: 500;
}

/* قسم لامايا نصيف */
.lamia-section {
  background: linear-gradient(135deg, #f8fafc 0%, #e0f2fe 100%);
  border: 2px solid #0ea5e9;
}

.section-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}

.lamia-stat {
  border: 2px solid #e0f2fe;
  background: white;
}

.lamia-stat.active {
  border-color: #10b981;
  background: linear-gradient(135deg, #ffffff 0%, #d1fae5 100%);
}

/* معلومات النظام */
.system-info {
  padding: 12px;
  background: #f9fafb;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
}

.info-label {
  font-size: 12px;
  color: #6b7280;
  font-weight: 500;
  margin-bottom: 4px;
}

.info-value {
  font-size: 16px;
  font-weight: 600;
  color: #1f2937;
}

/* حالة قاعدة البيانات */
.database-status {
  display: flex;
  align-items: center;
  gap: 12px;
}

.status-indicator {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  flex-shrink: 0;
}

.status-text {
  font-size: 14px;
  font-weight: 500;
  color: #374151;
}

/* بطاقات المهام */
.task-card {
  padding: 16px;
  background: #f9fafb;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
}

.task-status {
  display: inline-block;
  padding: 4px 12px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 600;
  color: white;
}

.status-pending {
  background: #f59e0b;
}

.status-in_progress {
  background: #3b82f6;
}

.status-completed {
  background: #10b981;
}

.status-failed {
  background: #ef4444;
}

.status-cancelled {
  background: #6b7280;
}

.task-progress {
  font-weight: 500;
}
</style>

<?php
// نهاية الملف
?>