<?php
/**
 * لوحة تحكم لامايا نصيف الشاملة
 * Lamia Nassif Comprehensive Dashboard
 * 
 * لوحة تحكم متكاملة مع إحصائيات شاملة ومراقبة أداء
 * 
 * @package    LamiaNassif
 * @subpackage Admin
 * @version    2.0
 * @author     21ST Systems
 * @created    2025-09-29
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

Security::startSession();

/* تبديل اللغة */
if (isset($_GET['lang'])) {
  I18n::setLang($_GET['lang']);
  Helpers::redirect('/admin/lamia_nassif_dashboard.php');
}
$lang = I18n::lang();

$user = $_SESSION['user'] ?? null;
if (!$user) { Helpers::redirect('/admin/login.php'); }

// التحقق من الصلاحيات
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
  http_response_code(403);
  exit($lang==='ar'?'غير مصرح':'Forbidden');
}

$PAGE_TITLE = ($lang==='ar'?'لوحة تحكم لامايا نصيف':'Lamia Nassif Dashboard');
require __DIR__.'/_layout.php';

$pdo = DB::pdo();

// ==========================================
// جلب البيانات والإحصائيات
// ==========================================

$stats = [
  // المحادثات
  'total_conversations' => 0,
  'today_conversations' => 0,
  'week_conversations' => 0,
  'month_conversations' => 0,
  'active_conversations' => 0,
  'completed_conversations' => 0,
  
  // الأداء
  'avg_response_time' => 0,
  'avg_conversation_duration' => 0,
  'messages_per_conversation' => 0,
  'customer_satisfaction' => 0,
  'satisfaction_count' => 0,
  
  // التوجيه والتحويل
  'price_redirects' => 0,
  'successful_redirects' => 0,
  'redirect_success_rate' => 0,
  'sales_leads_generated' => 0,
  
  // الإشعارات
  'total_notifications' => 0,
  'pending_notifications' => 0,
  'sent_today' => 0,
  'avg_notification_response' => 0,
  
  // المحتوى والمعرفة
  'total_books' => 0,
  'translated_books' => 0,
  'knowledge_items' => 0,
  'translation_quality_avg' => 0,
  
  // المنصات
  'whatsapp_messages' => 0,
  'telegram_messages' => 0,
  'facebook_messages' => 0,
  'web_messages' => 0
];

// المحادثات
try {
  $stmt = $pdo->query("
    SELECT 
      COUNT(*) as total,
      SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today,
      SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as week,
      SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as month,
      SUM(CASE WHEN status = 'active' AND updated_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) THEN 1 ELSE 0 END) as active,
      SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
    FROM conversations 
    WHERE chatbot_type = 'lamia_nassif'
  ");
  $convStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($convStats) {
    $stats['total_conversations'] = (int)$convStats['total'];
    $stats['today_conversations'] = (int)$convStats['today'];
    $stats['week_conversations'] = (int)$convStats['week'];
    $stats['month_conversations'] = (int)$convStats['month'];
    $stats['active_conversations'] = (int)$convStats['active'];
    $stats['completed_conversations'] = (int)$convStats['completed'];
  }
} catch (Throwable $e) { }

// مقاييس الأداء
try {
  $stmt = $pdo->query("
    SELECT 
      AVG(response_time_seconds) as avg_response,
      AVG(duration_seconds) as avg_duration,
      AVG(message_count) as avg_messages
    FROM conversation_metrics 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  ");
  $perfStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($perfStats) {
    $stats['avg_response_time'] = round($perfStats['avg_response'] ?? 0, 1);
    $stats['avg_conversation_duration'] = round($perfStats['avg_duration'] ?? 0, 0);
    $stats['messages_per_conversation'] = round($perfStats['avg_messages'] ?? 0, 1);
  }
} catch (Throwable $e) { }

// رضا العملاء
try {
  $stmt = $pdo->query("
    SELECT 
      AVG(satisfaction_rating) as avg_rating,
      COUNT(*) as rating_count
    FROM conversation_feedback 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  ");
  $feedbackStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($feedbackStats) {
    $stats['customer_satisfaction'] = round($feedbackStats['avg_rating'] ?? 0, 1);
    $stats['satisfaction_count'] = (int)$feedbackStats['rating_count'];
  }
} catch (Throwable $e) { }

// التوجيه والتحويل
try {
  $stmt = $pdo->query("
    SELECT 
      COUNT(*) as total_redirects,
      SUM(CASE WHEN redirect_successful = 1 THEN 1 ELSE 0 END) as successful
    FROM conversation_events 
    WHERE event_type = 'price_redirect'
    AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  ");
  $redirectStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($redirectStats) {
    $stats['price_redirects'] = (int)$redirectStats['total_redirects'];
    $stats['successful_redirects'] = (int)$redirectStats['successful'];
    if ($stats['price_redirects'] > 0) {
      $stats['redirect_success_rate'] = round(($stats['successful_redirects'] / $stats['price_redirects']) * 100, 1);
    }
  }
} catch (Throwable $e) { }

// العملاء المحتملين
try {
  $stmt = $pdo->query("
    SELECT COUNT(*) 
    FROM lamia_conversations_export 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    AND customer_profile IS NOT NULL
  ");
  $stats['sales_leads_generated'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) { }

// الإشعارات
try {
  $stmt = $pdo->query("
    SELECT 
      COUNT(*) as total,
      SUM(CASE WHEN status IN ('pending', 'sent') THEN 1 ELSE 0 END) as pending,
      SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today
    FROM smart_notifications
  ");
  $notifStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($notifStats) {
    $stats['total_notifications'] = (int)$notifStats['total'];
    $stats['pending_notifications'] = (int)$notifStats['pending'];
    $stats['sent_today'] = (int)$notifStats['today'];
  }
} catch (Throwable $e) { }

// الكتب والترجمة
try {
  $stmt = $pdo->query("
    SELECT 
      COUNT(DISTINCT book_id) as total_books,
      COUNT(DISTINCT CASE WHEN translation_quality >= 0.8 THEN book_id END) as translated,
      AVG(translation_quality) as avg_quality
    FROM lamia_translations
  ");
  $bookStats = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($bookStats) {
    $stats['total_books'] = (int)$bookStats['total_books'];
    $stats['translated_books'] = (int)$bookStats['translated'];
    $stats['translation_quality_avg'] = round($bookStats['avg_quality'] ?? 0, 2);
  }
} catch (Throwable $e) { }

// قاعدة المعرفة
try {
  $stmt = $pdo->query("SELECT COUNT(*) FROM book_knowledge_items");
  $stats['knowledge_items'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) { }

// إحصائيات المنصات
try {
  $stmt = $pdo->query("
    SELECT 
      platform,
      COUNT(*) as message_count
    FROM multi_platform_messages 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY platform
  ");
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $platform = strtolower($row['platform']);
    $count = (int)$row['message_count'];
    if ($platform === 'whatsapp') $stats['whatsapp_messages'] = $count;
    elseif ($platform === 'telegram') $stats['telegram_messages'] = $count;
    elseif ($platform === 'facebook') $stats['facebook_messages'] = $count;
    elseif ($platform === 'web') $stats['web_messages'] = $count;
  }
} catch (Throwable $e) { }

// أحدث المحادثات
$recentConversations = [];
try {
  $stmt = $pdo->query("
    SELECT 
      c.id,
      c.customer_name,
      c.status,
      c.language,
      c.created_at,
      c.updated_at,
      cm.message_count,
      cm.response_time_seconds
    FROM conversations c
    LEFT JOIN conversation_metrics cm ON c.id = cm.conversation_id
    WHERE c.chatbot_type = 'lamia_nassif'
    ORDER BY c.updated_at DESC
    LIMIT 10
  ");
  $recentConversations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

// أحدث الإشعارات المعلقة
$pendingNotifications = [];
try {
  $stmt = $pdo->query("
    SELECT 
      id,
      type,
      priority,
      title,
      message,
      created_at,
      status
    FROM smart_notifications
    WHERE status IN ('pending', 'sent')
    ORDER BY priority DESC, created_at DESC
    LIMIT 10
  ");
  $pendingNotifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

// إحصائيات الأداء اليومية (آخر 7 أيام)
$dailyStats = [];
try {
  $stmt = $pdo->query("
    SELECT 
      DATE(created_at) as date,
      COUNT(*) as conversations,
      AVG(response_time_seconds) as avg_response
    FROM conversations c
    LEFT JOIN conversation_metrics cm ON c.id = cm.conversation_id
    WHERE c.chatbot_type = 'lamia_nassif'
    AND c.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date ASC
  ");
  $dailyStats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

function getStatusBadge($status, $lang) {
  $badges = [
    'active' => ['ar' => 'نشط', 'en' => 'Active', 'class' => 'success'],
    'completed' => ['ar' => 'مكتمل', 'en' => 'Completed', 'class' => 'info'],
    'pending' => ['ar' => 'معلق', 'en' => 'Pending', 'class' => 'warning'],
    'failed' => ['ar' => 'فشل', 'en' => 'Failed', 'class' => 'error']
  ];
  
  $badge = $badges[$status] ?? ['ar' => $status, 'en' => $status, 'class' => 'default'];
  $text = $badge[$lang] ?? $badge['en'];
  $class = $badge['class'];
  
  return "<span class='badge badge-{$class}'>{$text}</span>";
}

function getPriorityBadge($priority, $lang) {
  $priorities = [
    1 => ['ar' => 'منخفض', 'en' => 'Low', 'class' => 'info'],
    2 => ['ar' => 'متوسط', 'en' => 'Medium', 'class' => 'warning'],
    3 => ['ar' => 'عالي', 'en' => 'High', 'class' => 'error'],
    4 => ['ar' => 'عاجل', 'en' => 'Urgent', 'class' => 'error'],
    5 => ['ar' => 'حرج', 'en' => 'Critical', 'class' => 'error']
  ];
  
  $badge = $priorities[$priority] ?? ['ar' => (string)$priority, 'en' => (string)$priority, 'class' => 'default'];
  $text = $badge[$lang] ?? $badge['en'];
  $class = $badge['class'];
  
  return "<span class='badge badge-{$class}'>{$text}</span>";
}
?>

<style>
/* تنسيقات عامة */
.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}

.stat-card {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 20px;
  transition: all 0.3s ease;
}

.stat-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 8px 20px rgba(0,0,0,0.1);
}

.stat-card.highlight {
  background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
  border-color: #0ea5e9;
}

.stat-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 12px;
}

.stat-icon {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 24px;
  background: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
  color: white;
}

.stat-content {
  flex: 1;
}

.stat-number {
  font-size: 32px;
  font-weight: bold;
  color: #1f2937;
  line-height: 1;
}

.stat-label {
  font-size: 13px;
  color: #6b7280;
  margin-top: 4px;
  font-weight: 500;
}

.stat-trend {
  font-size: 12px;
  color: #10b981;
  margin-top: 8px;
  font-weight: 600;
}

.stat-trend.down {
  color: #ef4444;
}

/* بطاقات بألوان مختلفة */
.stat-card.green .stat-icon {
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
}

.stat-card.orange .stat-icon {
  background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
}

.stat-card.purple .stat-icon {
  background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
}

.stat-card.red .stat-icon {
  background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
}

.stat-card.indigo .stat-icon {
  background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
}

/* الجداول */
.data-table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 16px;
}

.data-table th,
.data-table td {
  padding: 12px;
  text-align: <?= $lang==='ar'?'right':'left' ?>;
  border-bottom: 1px solid #e5e7eb;
}

.data-table th {
  background: #f9fafb;
  font-weight: 600;
  font-size: 13px;
  color: #374151;
}

.data-table tr:hover {
  background: #f9fafb;
}

/* الشارات */
.badge {
  display: inline-block;
  padding: 4px 10px;
  border-radius: 12px;
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
}

.badge-success {
  background: #d1fae5;
  color: #065f46;
}

.badge-warning {
  background: #fef3c7;
  color: #92400e;
}

.badge-error {
  background: #fee2e2;
  color: #991b1b;
}

.badge-info {
  background: #dbeafe;
  color: #1e40af;
}

.badge-default {
  background: #f3f4f6;
  color: #374151;
}

/* الأزرار */
.btn-group {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 16px;
}

.btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 20px;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 500;
  font-size: 14px;
  transition: all 0.2s ease;
  border: none;
  cursor: pointer;
}

.btn-primary {
  background: #0ea5e9;
  color: white;
}

.btn-primary:hover {
  background: #0284c7;
}

.btn-outline {
  background: white;
  color: #0ea5e9;
  border: 1px solid #0ea5e9;
}

.btn-outline:hover {
  background: #0ea5e9;
  color: white;
}

/* المخططات البيانية البسيطة */
.chart-container {
  margin-top: 20px;
  padding: 20px;
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
}

.bar-chart {
  display: flex;
  align-items: flex-end;
  gap: 8px;
  height: 200px;
  margin-top: 16px;
}

.bar {
  flex: 1;
  background: linear-gradient(to top, #0ea5e9, #06b6d4);
  border-radius: 4px 4px 0 0;
  position: relative;
  min-height: 20px;
  transition: all 0.3s ease;
}

.bar:hover {
  opacity: 0.8;
}

.bar-label {
  position: absolute;
  bottom: -24px;
  left: 0;
  right: 0;
  text-align: center;
  font-size: 11px;
  color: #6b7280;
}

.bar-value {
  position: absolute;
  top: -24px;
  left: 0;
  right: 0;
  text-align: center;
  font-size: 12px;
  font-weight: 600;
  color: #1f2937;
}

/* بطاقة رأس الصفحة */
.page-header {
  background: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
  color: white;
  padding: 32px;
  border-radius: 16px;
  margin-bottom: 24px;
}

.page-header h1 {
  margin: 0 0 8px 0;
  font-size: 28px;
}

.page-header p {
  margin: 0;
  opacity: 0.9;
  font-size: 15px;
}

/* استجابة */
@media (max-width: 768px) {
  .dashboard-grid {
    grid-template-columns: 1fr;
  }
  
  .stat-number {
    font-size: 24px;
  }
  
  .btn-group {
    flex-direction: column;
  }
}
</style>

<!-- رأس الصفحة -->
<div class="page-header">
  <h1><?= ($lang==='ar'?'🤖 لوحة تحكم لامايا نصيف الشاملة':'🤖 Lamia Nassif Comprehensive Dashboard') ?></h1>
  <p><?= ($lang==='ar'?'مراقبة شاملة للأداء والإحصائيات والتحليلات':'Complete performance monitoring, statistics and analytics') ?></p>
</div>

<!-- إحصائيات المحادثات -->
<div class="card">
  <h2><?= ($lang==='ar'?'📊 إحصائيات المحادثات':'📊 Conversation Statistics') ?></h2>
  <div class="dashboard-grid">
    <div class="stat-card highlight">
      <div class="stat-header">
        <div class="stat-icon">💬</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['total_conversations']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'إجمالي المحادثات':'Total Conversations') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card green">
      <div class="stat-header">
        <div class="stat-icon">📅</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['today_conversations']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'محادثات اليوم':'Today\'s Conversations') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card orange">
      <div class="stat-header">
        <div class="stat-icon">⚡</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['active_conversations']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'محادثات نشطة':'Active Conversations') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card purple">
      <div class="stat-header">
        <div class="stat-icon">✅</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['completed_conversations']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'محادثات مكتملة':'Completed') ?></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- مقاييس الأداء -->
<div class="card">
  <h2><?= ($lang==='ar'?'⚡ مقاييس الأداء':'⚡ Performance Metrics') ?></h2>
  <div class="dashboard-grid">
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-icon">⏱️</div>
        <div class="stat-content">
          <div class="stat-number"><?= $stats['avg_response_time'] ?><span style="font-size:16px">s</span></div>
          <div class="stat-label"><?= ($lang==='ar'?'متوسط وقت الاستجابة':'Avg Response Time') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-icon">⏳</div>
        <div class="stat-content">
          <div class="stat-number"><?= gmdate('i:s', (int)$stats['avg_conversation_duration']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'متوسط مدة المحادثة':'Avg Duration') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-icon">💭</div>
        <div class="stat-content">
          <div class="stat-number"><?= $stats['messages_per_conversation'] ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'رسائل لكل محادثة':'Messages/Conversation') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-icon">⭐</div>
        <div class="stat-content">
          <div class="stat-number"><?= $stats['customer_satisfaction'] ?><span style="font-size:16px">/5</span></div>
          <div class="stat-label"><?= ($lang==='ar'?'رضا العملاء':'Customer Satisfaction') ?></div>
          <div class="stat-trend"><?= number_format($stats['satisfaction_count']) ?> <?= ($lang==='ar'?'تقييم':'ratings') ?></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- التوجيه والتحويل -->
<div class="card">
  <h2><?= ($lang==='ar'?'🎯 التوجيه والتحويل':'🎯 Redirects & Conversion') ?></h2>
  <div class="dashboard-grid">
    <div class="stat-card orange">
      <div class="stat-header">
        <div class="stat-icon">📌</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['price_redirects']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'توجيهات للمبيعات':'Sales Redirects') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card green">
      <div class="stat-header">
        <div class="stat-icon">✓</div>
        <div class="stat-content">
          <div class="stat-number"><?= $stats['redirect_success_rate'] ?>%</div>
          <div class="stat-label"><?= ($lang==='ar'?'نسبة النجاح':'Success Rate') ?></div>
          <div class="stat-trend"><?= number_format($stats['successful_redirects']) ?> <?= ($lang==='ar'?'ناجح':'successful') ?></div>
        </div>
      </div>
    </div>
    
    <div class="stat-card indigo">
      <div class="stat-header">
        <div class="stat-icon">👥</div>
        <div class="stat-content">
          <div class="stat-number"><?= number_format($stats['sales_leads_generated']) ?></div>
          <div class="stat-label"><?= ($lang==='ar'?'عملاء محتملون':'Leads Generated') ?></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- الإشعارات والمحتوى -->
<div class="dashboard-grid">
  <div class="card">
    <h3><?= ($lang==='ar'?'🔔 الإشعارات':'🔔 Notifications') ?></h3>
    <div class="stat-number" style="margin:16px 0"><?= number_format($stats['pending_notifications']) ?></div>
    <div class="stat-label"><?= ($lang==='ar'?'إشعارات معلقة':'Pending Notifications') ?></div>
    <div style="margin-top:12px;font-size:13px;color:#6b7280">
      <?= number_format($stats['sent_today']) ?> <?= ($lang==='ar'?'مرسل اليوم':'sent today') ?><br>
      <?= number_format($stats['total_notifications']) ?> <?= ($lang==='ar'?'إجمالي':'total') ?>
    </div>
  </div>
  
  <div class="card">
    <h3><?= ($lang==='ar'?'📚 المحتوى والمعرفة':'📚 Content & Knowledge') ?></h3>
    <div class="stat-number" style="margin:16px 0"><?= number_format($stats['translated_books']) ?></div>
    <div class="stat-label"><?= ($lang==='ar'?'كتب مترجمة':'Translated Books') ?></div>
    <div style="margin-top:12px;font-size:13px;color:#6b7280">
      <?= number_format($stats['knowledge_items']) ?> <?= ($lang==='ar'?'عنصر معرفة':'knowledge items') ?><br>
      <?= ($stats['translation_quality_avg']*100) ?>% <?= ($lang==='ar'?'جودة الترجمة':'quality') ?>
    </div>
  </div>
</div>

<!-- إحصائيات المنصات -->
<div class="card">
  <h2><?= ($lang==='ar'?'📱 الرسائل عبر المنصات (30 يوم)':'📱 Messages by Platform (30d)') ?></h2>
  <div class="dashboard-grid">
    <div class="stat-card green">
      <div class="stat-icon">📱</div>
      <div class="stat-number"><?= number_format($stats['whatsapp_messages']) ?></div>
      <div class="stat-label">WhatsApp</div>
    </div>
    
    <div class="stat-card">
      <div class="stat-icon">✈️</div>
      <div class="stat-number"><?= number_format($stats['telegram_messages']) ?></div>
      <div class="stat-label">Telegram</div>
    </div>
    
    <div class="stat-card">
      <div class="stat-icon">👍</div>
      <div class="stat-number"><?= number_format($stats['facebook_messages']) ?></div>
      <div class="stat-label">Facebook</div>
    </div>
    
    <div class="stat-card">
      <div class="stat-icon">🌐</div>
      <div class="stat-number"><?= number_format($stats['web_messages']) ?></div>
      <div class="stat-label">Web</div>
    </div>
  </div>
</div>

<!-- مخطط الأداء اليومي -->
<?php if (!empty($dailyStats)): ?>
<div class="chart-container">
  <h3><?= ($lang==='ar'?'📈 المحادثات اليومية (آخر 7 أيام)':'📈 Daily Conversations (Last 7 Days)') ?></h3>
  <div class="bar-chart">
    <?php 
    $maxConv = max(array_column($dailyStats, 'conversations'));
    foreach ($dailyStats as $day): 
      $height = $maxConv > 0 ? ($day['conversations'] / $maxConv) * 100 : 0;
      $date = new DateTime($day['date']);
    ?>
    <div class="bar" style="height:<?= $height ?>%">
      <div class="bar-value"><?= $day['conversations'] ?></div>
      <div class="bar-label"><?= $date->format('d/m') ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- أحدث المحادثات -->
<?php if (!empty($recentConversations)): ?>
<div class="card">
  <h2><?= ($lang==='ar'?'💬 أحدث المحادثات':'💬 Recent Conversations') ?></h2>
  <table class="data-table">
    <thead>
      <tr>
        <th><?= ($lang==='ar'?'المعرف':'ID') ?></th>
        <th><?= ($lang==='ar'?'العميل':'Customer') ?></th>
        <th><?= ($lang==='ar'?'الحالة':'Status') ?></th>
        <th><?= ($lang==='ar'?'اللغة':'Language') ?></th>
        <th><?= ($lang==='ar'?'الرسائل':'Messages') ?></th>
        <th><?= ($lang==='ar'?'وقت الرد':'Response Time') ?></th>
        <th><?= ($lang==='ar'?'التاريخ':'Date') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($recentConversations as $conv): ?>
      <tr>
        <td>#<?= $conv['id'] ?></td>
        <td><?= Helpers::e($conv['customer_name'] ?? 'Guest') ?></td>
        <td><?= getStatusBadge($conv['status'], $lang) ?></td>
        <td><?= strtoupper($conv['language'] ?? 'ar') ?></td>
        <td><?= $conv['message_count'] ?? '-' ?></td>
        <td><?= $conv['response_time_seconds'] ? round($conv['response_time_seconds'], 1).'s' : '-' ?></td>
        <td><?= date('Y-m-d H:i', strtotime($conv['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- الإشعارات المعلقة -->
<?php if (!empty($pendingNotifications)): ?>
<div class="card">
  <h2><?= ($lang==='ar'?'🔔 الإشعارات المعلقة':'🔔 Pending Notifications') ?></h2>
  <table class="data-table">
    <thead>
      <tr>
        <th><?= ($lang==='ar'?'المعرف':'ID') ?></th>
        <th><?= ($lang==='ar'?'النوع':'Type') ?></th>
        <th><?= ($lang==='ar'?'الأولوية':'Priority') ?></th>
        <th><?= ($lang==='ar'?'العنوان':'Title') ?></th>
        <th><?= ($lang==='ar'?'الحالة':'Status') ?></th>
        <th><?= ($lang==='ar'?'التاريخ':'Date') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($pendingNotifications as $notif): ?>
      <tr>
        <td>#<?= $notif['id'] ?></td>
        <td><?= Helpers::e($notif['type']) ?></td>
        <td><?= getPriorityBadge((int)$notif['priority'], $lang) ?></td>
        <td><?= Helpers::e($notif['title']) ?></td>
        <td><?= getStatusBadge($notif['status'], $lang) ?></td>
        <td><?= date('Y-m-d H:i', strtotime($notif['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- أزرار الإجراءات السريعة -->
<div class="card">
  <h3><?= ($lang==='ar'?'⚡ إجراءات سريعة':'⚡ Quick Actions') ?></h3>
  <div class="btn-group">
    <a href="/admin/enhanced_training_system.php?lang=<?= $lang ?>" class="btn btn-primary">
      🎓 <?= ($lang==='ar'?'نظام التدريب':'Training System') ?>
    </a>
    <a href="/admin/translation_content_manager.php?lang=<?= $lang ?>" class="btn btn-outline">
      🌐 <?= ($lang==='ar'?'إدارة الترجمة':'Translation Manager') ?>
    </a>
    <a href="/admin/crm_integration.php?lang=<?= $lang ?>" class="btn btn-outline">
      🔗 <?= ($lang==='ar'?'تكامل CRM':'CRM Integration') ?>
    </a>
    <a href="/admin/lamia_reports.php?lang=<?= $lang ?>" class="btn btn-outline">
      📊 <?= ($lang==='ar'?'تقارير مفصلة':'Detailed Reports') ?>
    </a>
    <a href="/admin/lamia_settings.php?lang=<?= $lang ?>" class="btn btn-outline">
      ⚙️ <?= ($lang==='ar'?'الإعدادات':'Settings') ?>
    </a>
  </div>
</div>

</main>
</div>
</div>
</body>
</html>