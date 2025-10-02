<?php
/**
 * إدارة الترجمة والمحتوى
 * Translation & Content Manager
 * 
 * نظام شامل لإدارة الترجمات، المصطلحات العقارية، ومراجعة الجودة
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
  Helpers::redirect('/admin/translation_content_manager.php');
}
$lang = I18n::lang();

$user = $_SESSION['user'] ?? null;
if (!$user) { Helpers::redirect('/admin/login.php'); }

// التحقق من الصلاحيات
if (!in_array($user['role'] ?? 'user', ['admin', 'super'], true)) {
  http_response_code(403);
  exit($lang==='ar'?'غير مصرح':'Forbidden');
}

$PAGE_TITLE = ($lang==='ar'?'إدارة الترجمة والمحتوى':'Translation & Content Manager');
require __DIR__.'/_layout.php';

$pdo = DB::pdo();
$msg = $err = '';

// ==========================================
// معالجة إضافة مصطلح عقاري
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_term') {
  try {
    $termAr = trim($_POST['term_ar'] ?? '');
    $termEn = trim($_POST['term_en'] ?? '');
    $category = trim($_POST['category'] ?? 'general');
    $description = trim($_POST['description'] ?? '');
    
    if (empty($termAr) || empty($termEn)) {
      throw new Exception($lang==='ar'?'المصطلح العربي والإنجليزي مطلوبان':'Arabic and English terms are required');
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
      ':added_by' => $user['id']
    ]);
    
    $msg = $lang==='ar'?'تم إضافة المصطلح بنجاح':'Term added successfully';
    
  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

// ==========================================
// معالجة تحديث جودة الترجمة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_quality') {
  try {
    $translationId = (int)($_POST['translation_id'] ?? 0);
    $quality = (float)($_POST['quality_rating'] ?? 0);
    $notes = trim($_POST['review_notes'] ?? '');
    
    $stmt = $pdo->prepare("
      UPDATE lamia_translations 
      SET 
        translation_quality = :quality,
        review_notes = :notes,
        reviewed_by = :reviewed_by,
        reviewed_at = NOW()
      WHERE id = :id
    ");
    
    $stmt->execute([
      ':quality' => $quality,
      ':notes' => $notes,
      ':reviewed_by' => $user['id'],
      ':id' => $translationId
    ]);
    
    $msg = $lang==='ar'?'تم تحديث تقييم الجودة':'Quality rating updated';
    
  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

// ==========================================
// معالجة تحسين الترجمة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'improve_translation') {
  try {
    $translationId = (int)($_POST['translation_id'] ?? 0);
    $improvedText = trim($_POST['improved_text'] ?? '');
    
    if (empty($improvedText)) {
      throw new Exception($lang==='ar'?'النص المحسّن مطلوب':'Improved text is required');
    }
    
    // حفظ النسخة المحسّنة
    $stmt = $pdo->prepare("
      UPDATE lamia_translations 
      SET 
        improved_translation = :improved_text,
        improved_by = :improved_by,
        improved_at = NOW(),
        translation_quality = translation_quality + 0.1
      WHERE id = :id
    ");
    
    $stmt->execute([
      ':improved_text' => $improvedText,
      ':improved_by' => $user['id'],
      ':id' => $translationId
    ]);
    
    $msg = $lang==='ar'?'تم حفظ التحسينات بنجاح':'Improvements saved successfully';
    
  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

// ==========================================
// جلب البيانات
// ==========================================

// الترجمات الأخيرة
$recentTranslations = [];
try {
  $stmt = $pdo->query("
    SELECT 
      lt.*,
      tb.title as book_title,
      u.username as reviewed_by_name
    FROM lamia_translations lt
    LEFT JOIN training_books tb ON lt.book_id = tb.id
    LEFT JOIN users u ON lt.reviewed_by = u.id
    ORDER BY lt.created_at DESC
    LIMIT 20
  ");
  $recentTranslations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

// المصطلحات العقارية
$terms = [];
$termCategories = ['general', 'property_types', 'locations', 'amenities', 'legal', 'financial'];
try {
  $stmt = $pdo->query("
    SELECT 
      ret.*,
      u.username as added_by_name,
      COUNT(tu.id) as usage_count
    FROM real_estate_terms ret
    LEFT JOIN users u ON ret.added_by = u.id
    LEFT JOIN term_usage tu ON ret.id = tu.term_id
    GROUP BY ret.id
    ORDER BY ret.category, ret.term_ar
  ");
  $terms = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

// إحصائيات الترجمة
$stats = [
  'total_translations' => 0,
  'avg_quality' => 0,
  'high_quality_count' => 0,
  'needs_review_count' => 0,
  'improved_count' => 0,
  'total_terms' => 0,
  'terms_by_category' => []
];

try {
  $stmt = $pdo->query("
    SELECT 
      COUNT(*) as total,
      AVG(translation_quality) as avg_quality,
      SUM(CASE WHEN translation_quality >= 0.8 THEN 1 ELSE 0 END) as high_quality,
      SUM(CASE WHEN translation_quality < 0.6 THEN 1 ELSE 0 END) as needs_review,
      SUM(CASE WHEN improved_translation IS NOT NULL THEN 1 ELSE 0 END) as improved
    FROM lamia_translations
  ");
  $result = $stmt->fetch(PDO::FETCH_ASSOC);
  if ($result) {
    $stats['total_translations'] = (int)$result['total'];
    $stats['avg_quality'] = round($result['avg_quality'] ?? 0, 2);
    $stats['high_quality_count'] = (int)$result['high_quality'];
    $stats['needs_review_count'] = (int)$result['needs_review'];
    $stats['improved_count'] = (int)$result['improved'];
  }
} catch (Throwable $e) { }

try {
  $stmt = $pdo->query("SELECT COUNT(*) FROM real_estate_terms");
  $stats['total_terms'] = (int)$stmt->fetchColumn();
  
  // عدد المصطلحات حسب الفئة
  $stmt = $pdo->query("
    SELECT category, COUNT(*) as count 
    FROM real_estate_terms 
    GROUP BY category
  ");
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $stats['terms_by_category'][$row['category']] = (int)$row['count'];
  }
} catch (Throwable $e) { }

// أكثر المصطلحات استخداماً
$topTerms = [];
try {
  $stmt = $pdo->query("
    SELECT 
      ret.term_ar,
      ret.term_en,
      ret.category,
      COUNT(tu.id) as usage_count
    FROM real_estate_terms ret
    LEFT JOIN term_usage tu ON ret.id = tu.term_id
    GROUP BY ret.id
    HAVING usage_count > 0
    ORDER BY usage_count DESC
    LIMIT 10
  ");
  $topTerms = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { }

function getQualityBadge($quality, $lang) {
  $percentage = $quality * 100;
  
  if ($percentage >= 80) {
    $class = 'success';
    $text = $lang==='ar'?'ممتاز':'Excellent';
  } elseif ($percentage >= 60) {
    $class = 'warning';
    $text = $lang==='ar'?'جيد':'Good';
  } else {
    $class = 'danger';
    $text = $lang==='ar'?'يحتاج مراجعة':'Needs Review';
  }
  
  return "<span class='badge badge-{$class}'>{$text} ({$percentage}%)</span>";
}

function getCategoryName($category, $lang) {
  $names = [
    'general' => ['ar' => 'عام', 'en' => 'General'],
    'property_types' => ['ar' => 'أنواع العقارات', 'en' => 'Property Types'],
    'locations' => ['ar' => 'المواقع', 'en' => 'Locations'],
    'amenities' => ['ar' => 'المرافق', 'en' => 'Amenities'],
    'legal' => ['ar' => 'قانوني', 'en' => 'Legal'],
    'financial' => ['ar' => 'مالي', 'en' => 'Financial']
  ];
  
  return $names[$category][$lang] ?? $category;
}
?>

<style>
.manager-container {
  max-width: 1400px;
  margin: 0 auto;
}

.tabs {
  display: flex;
  gap: 8px;
  border-bottom: 2px solid #e5e7eb;
  margin-bottom: 24px;
}

.tab {
  padding: 12px 24px;
  background: transparent;
  border: none;
  border-bottom: 3px solid transparent;
  cursor: pointer;
  font-weight: 500;
  color: #6b7280;
  transition: all 0.2s ease;
}

.tab:hover {
  color: #06b6d4;
}

.tab.active {
  color: #06b6d4;
  border-bottom-color: #06b6d4;
}

.tab-content {
  display: none;
}

.tab-content.active {
  display: block;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}

.stat-box {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 20px;
  text-align: center;
  transition: all 0.3s ease;
}

.stat-box:hover {
  transform: translateY(-4px);
  box-shadow: 0 8px 20px rgba(0,0,0,0.1);
}

.stat-number {
  font-size: 32px;
  font-weight: bold;
  color: #06b6d4;
  margin-bottom: 8px;
}

.stat-label {
  font-size: 13px;
  color: #6b7280;
  font-weight: 500;
}

.translation-card {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 20px;
  margin-bottom: 16px;
  transition: all 0.3s ease;
}

.translation-card:hover {
  box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.translation-header {
  display: flex;
  justify-content: space-between;
  align-items: start;
  margin-bottom: 12px;
  padding-bottom: 12px;
  border-bottom: 1px solid #e5e7eb;
}

.translation-text {
  background: #f9fafb;
  padding: 12px;
  border-radius: 8px;
  margin-bottom: 12px;
  font-size: 14px;
  line-height: 1.6;
}

.translation-original {
  background: #fef3c7;
}

.translation-translated {
  background: #dbeafe;
}

.translation-improved {
  background: #d1fae5;
}

.term-card {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 12px;
}

.term-row {
  display: grid;
  grid-template-columns: 1fr 1fr 150px 100px 120px;
  gap: 16px;
  align-items: center;
}

.term-text {
  font-weight: 500;
  color: #1f2937;
}

.form-group {
  margin-bottom: 16px;
}

.form-group label {
  display: block;
  font-weight: 500;
  margin-bottom: 8px;
  color: #374151;
}

.form-control {
  width: 100%;
  padding: 10px 14px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  font-size: 14px;
}

.form-control:focus {
  outline: none;
  border-color: #06b6d4;
  box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.1);
}

textarea.form-control {
  min-height: 100px;
  resize: vertical;
}

.btn {
  display: inline-block;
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
  background: #06b6d4;
  color: white;
}

.btn-primary:hover {
  background: #0891b2;
}

.btn-success {
  background: #10b981;
  color: white;
}

.btn-success:hover {
  background: #059669;
}

.btn-warning {
  background: #f59e0b;
  color: white;
}

.btn-warning:hover {
  background: #d97706;
}

.btn-outline {
  background: white;
  color: #06b6d4;
  border: 1px solid #06b6d4;
}

.btn-outline:hover {
  background: #06b6d4;
  color: white;
}

.btn-sm {
  padding: 6px 14px;
  font-size: 13px;
}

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

.badge-danger {
  background: #fee2e2;
  color: #991b1b;
}

.badge-info {
  background: #dbeafe;
  color: #1e40af;
}

.badge-secondary {
  background: #f3f4f6;
  color: #374151;
}

.alert {
  padding: 12px 16px;
  border-radius: 8px;
  margin-bottom: 20px;
}

.alert-success {
  background: #d1fae5;
  color: #065f46;
  border: 1px solid #a7f3d0;
}

.alert-error {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fecaca;
}

.search-box {
  margin-bottom: 20px;
}

.search-box input {
  width: 100%;
  max-width: 500px;
  padding: 12px 16px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  font-size: 14px;
}

.category-filter {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 20px;
}

.category-btn {
  padding: 8px 16px;
  background: white;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  cursor: pointer;
  font-size: 13px;
  transition: all 0.2s ease;
}

.category-btn:hover {
  border-color: #06b6d4;
  color: #06b6d4;
}

.category-btn.active {
  background: #06b6d4;
  color: white;
  border-color: #06b6d4;
}

.quality-slider {
  width: 100%;
  margin: 16px 0;
}

.top-terms-list {
  list-style: none;
  padding: 0;
  margin: 0;
}

.top-term-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px;
  border-bottom: 1px solid #e5e7eb;
}

.top-term-item:last-child {
  border-bottom: none;
}

.term-name {
  font-weight: 500;
  color: #1f2937;
}

.term-count {
  background: #06b6d4;
  color: white;
  padding: 4px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 600;
}

@media (max-width: 768px) {
  .term-row {
    grid-template-columns: 1fr;
  }
  
  .stats-grid {
    grid-template-columns: 1fr;
  }
}
</style>

<div class="manager-container">
  <!-- رأس الصفحة -->
  <div style="background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%); color: white; padding: 32px; border-radius: 16px; margin-bottom: 24px;">
    <h1 style="margin: 0 0 8px 0; font-size: 28px;">
      🌐 <?= ($lang==='ar'?'إدارة الترجمة والمحتوى':'Translation & Content Manager') ?>
    </h1>
    <p style="margin: 0; opacity: 0.9; font-size: 15px;">
      <?= ($lang==='ar'?'إدارة الترجمات، المصطلحات العقارية، ومراجعة الجودة':'Manage translations, real estate terms, and quality review') ?>
    </p>
  </div>

  <?php if ($msg): ?>
  <div class="alert alert-success"><?= Helpers::e($msg) ?></div>
  <?php endif; ?>
  
  <?php if ($err): ?>
  <div class="alert alert-error"><?= Helpers::e($err) ?></div>
  <?php endif; ?>

  <!-- الإحصائيات -->
  <div class="stats-grid">
    <div class="stat-box">
      <div class="stat-number"><?= number_format($stats['total_translations']) ?></div>
      <div class="stat-label"><?= ($lang==='ar'?'إجمالي الترجمات':'Total Translations') ?></div>
    </div>
    <div class="stat-box">
      <div class="stat-number"><?= ($stats['avg_quality'] * 100) ?>%</div>
      <div class="stat-label"><?= ($lang==='ar'?'متوسط الجودة':'Avg Quality') ?></div>
    </div>
    <div class="stat-box">
      <div class="stat-number"><?= number_format($stats['high_quality_count']) ?></div>
      <div class="stat-label"><?= ($lang==='ar'?'ترجمات ممتازة':'High Quality') ?></div>
    </div>
    <div class="stat-box">
      <div class="stat-number"><?= number_format($stats['needs_review_count']) ?></div>
      <div class="stat-label"><?= ($lang==='ar'?'تحتاج مراجعة':'Needs Review') ?></div>
    </div>
    <div class="stat-box">
      <div class="stat-number"><?= number_format($stats['total_terms']) ?></div>
      <div class="stat-label"><?= ($lang==='ar'?'المصطلحات العقارية':'Real Estate Terms') ?></div>
    </div>
    <div class="stat-box">
      <div class="stat-number"><?= number_format($stats['improved_count']) ?></div>
      <div class="stat-label"><?= ($lang==='ar'?'ترجمات محسّنة':'Improved') ?></div>
    </div>
  </div>

  <!-- التبويبات -->
  <div class="tabs">
    <button class="tab active" onclick="switchTab('translations')">
      📝 <?= ($lang==='ar'?'مراجعة الترجمات':'Review Translations') ?>
    </button>
    <button class="tab" onclick="switchTab('terms')">
      📚 <?= ($lang==='ar'?'المصطلحات العقارية':'Real Estate Terms') ?>
    </button>
    <button class="tab" onclick="switchTab('statistics')">
      📊 <?= ($lang==='ar'?'الإحصائيات':'Statistics') ?>
    </button>
  </div>

  <!-- تبويب مراجعة الترجمات -->
  <div id="tab-translations" class="tab-content active">
    <div class="card">
      <h2><?= ($lang==='ar'?'الترجمات الأخيرة':'Recent Translations') ?></h2>
      
      <div class="search-box">
        <input type="text" id="translationSearch" placeholder="<?= ($lang==='ar'?'بحث في الترجمات...':'Search translations...') ?>" onkeyup="filterTranslations()">
      </div>
      
      <?php if (empty($recentTranslations)): ?>
        <p style="text-align: center; color: #6b7280; padding: 40px;">
          <?= ($lang==='ar'?'لا توجد ترجمات بعد':'No translations yet') ?>
        </p>
      <?php else: ?>
        <div id="translationsList">
          <?php foreach ($recentTranslations as $trans): ?>
          <div class="translation-card" data-translation-id="<?= $trans['id'] ?>">
            <div class="translation-header">
              <div>
                <strong><?= Helpers::e($trans['book_title'] ?? 'Unknown') ?></strong>
                <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">
                  <?= strtoupper($trans['original_language']) ?> → <?= strtoupper($trans['target_language']) ?>
                </div>
              </div>
              <div>
                <?= getQualityBadge($trans['translation_quality'], $lang) ?>
              </div>
            </div>
            
            <div class="translation-text translation-original">
              <strong><?= ($lang==='ar'?'النص الأصلي:':'Original:') ?></strong><br>
              <?= Helpers::e(mb_substr($trans['original_content'], 0, 200)) ?><?= mb_strlen($trans['original_content']) > 200 ? '...' : '' ?>
            </div>
            
            <div class="translation-text translation-translated">
              <strong><?= ($lang==='ar'?'الترجمة:':'Translation:') ?></strong><br>
              <?= Helpers::e(mb_substr($trans['translated_content'], 0, 200)) ?><?= mb_strlen($trans['translated_content']) > 200 ? '...' : '' ?>
            </div>
            
            <?php if ($trans['improved_translation']): ?>
            <div class="translation-text translation-improved">
              <strong><?= ($lang==='ar'?'النسخة المحسّنة:':'Improved Version:') ?></strong><br>
              <?= Helpers::e(mb_substr($trans['improved_translation'], 0, 200)) ?><?= mb_strlen($trans['improved_translation']) > 200 ? '...' : '' ?>
            </div>
            <?php endif; ?>
            
            <?php if ($trans['review_notes']): ?>
            <div style="margin-top: 12px; padding: 8px; background: #fef3c7; border-radius: 6px; font-size: 13px;">
              <strong><?= ($lang==='ar'?'ملاحظات المراجعة:':'Review Notes:') ?></strong>
              <?= Helpers::e($trans['review_notes']) ?>
            </div>
            <?php endif; ?>
            
            <div style="margin-top: 16px; display: flex; gap: 8px;">
              <button class="btn btn-outline btn-sm" onclick="reviewTranslation(<?= $trans['id'] ?>)">
                ✏️ <?= ($lang==='ar'?'مراجعة':'Review') ?>
              </button>
              <button class="btn btn-success btn-sm" onclick="improveTranslation(<?= $trans['id'] ?>)">
                ⬆️ <?= ($lang==='ar'?'تحسين':'Improve') ?>
              </button>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- تبويب المصطلحات العقارية -->
  <div id="tab-terms" class="tab-content">
    <div class="card">
      <h2><?= ($lang==='ar'?'إضافة مصطلح عقاري جديد':'Add New Real Estate Term') ?></h2>
      
      <form method="post">
        <input type="hidden" name="action" value="add_term">
        
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
          <div class="form-group">
            <label><?= ($lang==='ar'?'المصطلح بالعربية':'Arabic Term') ?></label>
            <input type="text" name="term_ar" class="form-control" required>
          </div>
          
          <div class="form-group">
            <label><?= ($lang==='ar'?'المصطلح بالإنجليزية':'English Term') ?></label>
            <input type="text" name="term_en" class="form-control" required>
          </div>
        </div>
        
        <div class="form-group">
          <label><?= ($lang==='ar'?'الفئة':'Category') ?></label>
          <select name="category" class="form-control">
            <?php foreach ($termCategories as $cat): ?>
            <option value="<?= $cat ?>"><?= getCategoryName($cat, $lang) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label><?= ($lang==='ar'?'الوصف (اختياري)':'Description (optional)') ?></label>
          <textarea name="description" class="form-control"></textarea>
        </div>
        
        <button type="submit" class="btn btn-primary">
          ➕ <?= ($lang==='ar'?'إضافة المصطلح':'Add Term') ?>
        </button>
      </form>
    </div>

    <div class="card" style="margin-top: 24px;">
      <h2><?= ($lang==='ar'?'المصطلحات العقارية':'Real Estate Terms') ?></h2>
      
      <div class="category-filter">
        <button class="category-btn active" onclick="filterTermsByCategory('all')">
          <?= ($lang==='ar'?'الكل':'All') ?> (<?= count($terms) ?>)
        </button>
        <?php foreach ($termCategories as $cat): ?>
        <button class="category-btn" onclick="filterTermsByCategory('<?= $cat ?>')">
          <?= getCategoryName($cat, $lang) ?> (<?= $stats['terms_by_category'][$cat] ?? 0 ?>)
        </button>
        <?php endforeach; ?>
      </div>
      
      <div class="search-box">
        <input type="text" id="termSearch" placeholder="<?= ($lang==='ar'?'بحث في المصطلحات...':'Search terms...') ?>" onkeyup="filterTerms()">
      </div>
      
      <div id="termsList">
        <?php foreach ($terms as $term): ?>
        <div class="term-card" data-category="<?= $term['category'] ?>">
          <div class="term-row">
            <div>
              <div class="term-text"><?= Helpers::e($term['term_ar']) ?></div>
              <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">
                <?= getCategoryName($term['category'], $lang) ?>
              </div>
            </div>
            <div>
              <div class="term-text"><?= Helpers::e($term['term_en']) ?></div>
            </div>
            <div>
              <span class="badge badge-info"><?= ($lang==='ar'?'استخدام:':'Usage:') ?> <?= $term['usage_count'] ?></span>
            </div>
            <div style="text-align: center;">
              <?php if ($term['description']): ?>
              <button class="btn btn-outline btn-sm" onclick="showDescription('<?= Helpers::e($term['description']) ?>')">
                ℹ️
              </button>
              <?php endif; ?>
            </div>
            <div>
              <button class="btn btn-warning btn-sm" onclick="editTerm(<?= $term['id'] ?>)">
                ✏️
              </button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- تبويب الإحصائيات -->
  <div id="tab-statistics" class="tab-content">
    <div class="card">
      <h2><?= ($lang==='ar'?'أكثر المصطلحات استخداماً':'Most Used Terms') ?></h2>
      <?php if (!empty($topTerms)): ?>
      <ul class="top-terms-list">
        <?php foreach ($topTerms as $idx => $term): ?>
        <li class="top-term-item">
          <div>
            <span style="font-weight: bold; color: #6b7280; margin-<?= $lang==='ar'?'left':'right' ?>: 12px;">#<?= $idx + 1 ?></span>
            <span class="term-name"><?= Helpers::e($term['term_ar']) ?></span>
            <span style="margin: 0 8px; color: #d1d5db;">|</span>
            <span class="term-name"><?= Helpers::e($term['term_en']) ?></span>
            <span class="badge badge-secondary" style="margin-<?= $lang==='ar'?'right':'left' ?>: 8px;">
              <?= getCategoryName($term['category'], $lang) ?>
            </span>
          </div>
          <span class="term-count"><?= number_format($term['usage_count']) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
      <p style="text-align: center; color: #6b7280; padding: 40px;">
        <?= ($lang==='ar'?'لا توجد بيانات استخدام بعد':'No usage data yet') ?>
      </p>
      <?php endif; ?>
    </div>

    <div class="stats-grid" style="margin-top: 24px;">
      <?php foreach ($termCategories as $cat): ?>
      <div class="stat-box">
        <div class="stat-number"><?= $stats['terms_by_category'][$cat] ?? 0 ?></div>
        <div class="stat-label"><?= getCategoryName($cat, $lang) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script>
// التبديل بين التبويبات
function switchTab(tabName) {
  document.querySelectorAll('.tab-content').forEach(tab => {
    tab.classList.remove('active');
  });
  document.querySelectorAll('.tab').forEach(tab => {
    tab.classList.remove('active');
  });
  
  document.getElementById('tab-' + tabName).classList.add('active');
  event.target.classList.add('active');
}

// فلترة الترجمات
function filterTranslations() {
  const search = document.getElementById('translationSearch').value.toLowerCase();
  const cards = document.querySelectorAll('.translation-card');
  
  cards.forEach(card => {
    const text = card.textContent.toLowerCase();
    card.style.display = text.includes(search) ? 'block' : 'none';
  });
}

// فلترة المصطلحات
function filterTerms() {
  const search = document.getElementById('termSearch').value.toLowerCase();
  const cards = document.querySelectorAll('.term-card');
  
  cards.forEach(card => {
    const text = card.textContent.toLowerCase();
    card.style.display = text.includes(search) ? 'block' : 'none';
  });
}

// فلترة المصطلحات حسب الفئة
function filterTermsByCategory(category) {
  const cards = document.querySelectorAll('.term-card');
  const buttons = document.querySelectorAll('.category-btn');
  
  buttons.forEach(btn => btn.classList.remove('active'));
  event.target.classList.add('active');
  
  cards.forEach(card => {
    if (category === 'all' || card.dataset.category === category) {
      card.style.display = 'block';
    } else {
      card.style.display = 'none';
    }
  });
}

// مراجعة الترجمة
function reviewTranslation(id) {
  const quality = prompt('<?= ($lang==='ar'?'تقييم الجودة (0-1):':'Quality rating (0-1):') ?>');
  const notes = prompt('<?= ($lang==='ar'?'ملاحظات المراجعة:':'Review notes:') ?>');
  
  if (quality !== null) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
      <input type="hidden" name="action" value="update_quality">
      <input type="hidden" name="translation_id" value="${id}">
      <input type="hidden" name="quality_rating" value="${quality}">
      <input type="hidden" name="review_notes" value="${notes || ''}">
    `;
    document.body.appendChild(form);
    form.submit();
  }
}

// تحسين الترجمة
function improveTranslation(id) {
  const improved = prompt('<?= ($lang==='ar'?'النص المحسّن:':'Improved text:') ?>');
  
  if (improved !== null && improved.trim()) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
      <input type="hidden" name="action" value="improve_translation">
      <input type="hidden" name="translation_id" value="${id}">
      <input type="hidden" name="improved_text" value="${improved}">
    `;
    document.body.appendChild(form);
    form.submit();
  }
}

// عرض الوصف
function showDescription(description) {
  alert(description);
}

// تعديل المصطلح
function editTerm(id) {
  alert('<?= ($lang==='ar'?'قريباً: تعديل المصطلح':'Coming soon: Edit term') ?> #' + id);
}
</script>

</main>
</div>
</div>
</body>
</html>