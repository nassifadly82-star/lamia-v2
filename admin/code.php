<?php
/**
 * محرر الكود - Code Editor
 * 
 * واجهة آمنة لتعديل ملفات المشروع المحددة مسبقاً
 * مع نسخ احتياطي تلقائي ومراجعة التغييرات
 * 
 * @package    LamiaNassif
 * @subpackage Admin
 * @version    2.0
 * @author     21ST Systems
 * @updated    2025-10-01
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';
require_once $APP.'/FileHelper.php'; // ✅ استخدام FileHelper المشترك

Security::startSession();

/* تبديل اللغة من الرابط مع الحفاظ على الملف المختار */
if (isset($_GET['lang'])) {
  I18n::setLang($_GET['lang']);
  $fileParam = isset($_GET['file']) ? ('?file='.urlencode((string)$_GET['file'])) : '';
  Helpers::redirect('/admin/code.php'.$fileParam);
}

$lang = I18n::lang();
$user = $_SESSION['user'] ?? null;
if (!$user) { 
  Helpers::redirect('/admin/login.php'); 
}

// مسموح فقط للإدمن/السوبر
if (!in_array($user['role'] ?? 'user', ['admin','super'], true)) {
  http_response_code(403); 
  exit('Forbidden');
}

/* ========================
   ملفات مسموح تعديلها (Whitelist)
   استخدام مصفوفة منظمة أكثر
======================== */
$editableFiles = [
  'admin_pages' => [
    'dashboard.php' => __DIR__.'/dashboard.php',
    'backup.php'    => __DIR__.'/backup.php',
    'exports.php'   => __DIR__.'/exports.php',
    'users.php'     => __DIR__.'/users.php',
    'crm.php'       => __DIR__.'/crm.php',
  ],
  'layouts' => [
    '_layout.php'   => __DIR__.'/_layout.php',
  ],
  'styles' => [
    'admin-local.css' => dirname(__DIR__).'/assets/css/admin-local.css',
  ]
];

// تسطيح المصفوفة للوصول السريع
$flatEditableFiles = [];
foreach ($editableFiles as $category => $files) {
  foreach ($files as $key => $path) {
    $flatEditableFiles[$key] = $path;
  }
}

// الحصول على الملف المطلوب
$current = isset($_GET['file']) ? (string)$_GET['file'] : 'dashboard.php';
if (!isset($flatEditableFiles[$current])) {
  $keys = array_keys($flatEditableFiles);
  $current = $keys[0] ?? 'dashboard.php';
}
$path = $flatEditableFiles[$current];

// قائمة المسارات المسموح بها للتحقق الأمني
$allowedPaths = [
  __DIR__,
  dirname(__DIR__).'/assets'
];

$msg = $err = '';

// ========================
// معالجة حفظ التعديلات
// ========================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $newCode = (string)($_POST['code'] ?? '');
  
  try {
    // ✅ استخدام FileHelper للتحقق من المسار
    $validation = FileHelper::validateFilePath($path, $allowedPaths);
    if (!$validation['valid']) {
      throw new RuntimeException($validation['error']);
    }

    // التحقق من الصلاحيات
    if (!is_readable($path)) {
      throw new RuntimeException("الملف غير قابل للقراءة: $current");
    }
    
    if (!is_writable($path)) {
      throw new RuntimeException("الملف غير قابل للكتابة: $current");
    }

    // ✅ إنشاء نسخة احتياطية باستخدام FileHelper
    $backupDir = dirname(__DIR__).'/storage/code_backups';
    if (!is_dir($backupDir)) {
      @mkdir($backupDir, 0755, true);
    }
    
    $backupFileName = basename($current) . '.bak_' . date('Ymd_His');
    $backupPath = $backupDir . '/' . $backupFileName;
    
    if (file_exists($path)) {
      @copy($path, $backupPath);
    }

    // ✅ كتابة الملف باستخدام FileHelper
    $writeResult = FileHelper::writeFile($path, $newCode, $allowedPaths, false);
    
    if (!$writeResult['success']) {
      throw new RuntimeException($writeResult['error']);
    }

    // تسجيل في سجل النشاط
    try {
      $pdo = DB::pdo();
      $stmt = $pdo->prepare("
        INSERT INTO activity_log (user_id, action, details, created_at) 
        VALUES (?, ?, ?, NOW())
      ");
      $stmt->execute([
        $user['id'],
        'code_edit',
        json_encode([
          'file' => $current,
          'size' => strlen($newCode),
          'backup' => $backupFileName
        ])
      ]);
    } catch (Throwable $e) {
      // تجاهل أخطاء تسجيل النشاط
    }

    $msg = "تم حفظ التعديلات على ($current) بنجاح. النسخة الاحتياطية: $backupFileName";
    
  } catch (Throwable $e) {
    $err = $e->getMessage();
  }
}

// ========================
// قراءة الكود الحالي
// ========================
$code = '';
$fileInfo = [];

try {
  // ✅ استخدام FileHelper للقراءة
  $readResult = FileHelper::readFile($path, $allowedPaths);
  
  if (!$readResult['success']) {
    throw new RuntimeException($readResult['error']);
  }
  
  $code = $readResult['content'];
  
  // الحصول على معلومات الملف
  $fileInfo = FileHelper::getFileInfo($path);
  
} catch (Throwable $e) {
  $err = $err ?: $e->getMessage();
}

$PAGE_TITLE = ($lang==='ar'?'محرر الكود':'Code Editor');
require __DIR__.'/_layout.php';
?>

<style>
/* تنسيقات خاصة بمحرر الكود */
.code-editor-container {
  display: grid;
  gap: 20px;
}

.file-selector {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  padding: 16px;
  background: var(--surface);
  border-radius: 12px;
  margin-bottom: 16px;
}

.file-selector .category-title {
  width: 100%;
  font-weight: 600;
  color: var(--text-muted);
  font-size: 12px;
  text-transform: uppercase;
  margin: 8px 0 4px 0;
}

.file-selector .file-btn {
  padding: 8px 16px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: white;
  cursor: pointer;
  transition: all 0.2s;
  text-decoration: none;
  color: var(--text);
  font-size: 14px;
}

.file-selector .file-btn:hover {
  background: var(--primary-light);
  border-color: var(--primary);
}

.file-selector .file-btn.active {
  background: var(--primary);
  color: white;
  border-color: var(--primary);
}

.code-textarea {
  width: 100%;
  min-height: 500px;
  padding: 16px;
  font-family: 'Consolas', 'Monaco', 'Courier New', monospace;
  font-size: 14px;
  line-height: 1.6;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: #f8f9fa;
  color: #2d3748;
  resize: vertical;
  tab-size: 2;
}

.code-textarea:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.file-info-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 16px;
  background: #f1f5f9;
  border-radius: 8px;
  font-size: 13px;
  color: #64748b;
  margin-bottom: 12px;
}

.file-info-item {
  display: flex;
  align-items: center;
  gap: 6px;
}

.action-buttons {
  display: flex;
  gap: 12px;
  margin-top: 16px;
}

.error-log-container {
  max-height: 400px;
  overflow-y: auto;
  background: #0f172a;
  color: #10b981;
  padding: 16px;
  border-radius: 12px;
  font-family: monospace;
  font-size: 13px;
  line-height: 1.6;
  white-space: pre-wrap;
  word-break: break-all;
}

.backup-info {
  background: #fef3c7;
  border: 1px solid #fbbf24;
  padding: 12px 16px;
  border-radius: 8px;
  margin-bottom: 16px;
  font-size: 14px;
  color: #78350f;
}
</style>

<main class="content">
  <div class="page-header">
    <h1><?= ($lang==='ar'?'محرر الكود':'Code Editor') ?></h1>
    <p class="muted">
      <?= ($lang==='ar'?'تعديل ملفات المشروع بشكل آمن مع نسخ احتياطي تلقائي':'Edit project files safely with automatic backups') ?>
    </p>
  </div>

  <?php if ($msg): ?>
  <div class="alert alert-success">
    ✅ <?= Helpers::e($msg) ?>
  </div>
  <?php endif; ?>
  
  <?php if ($err): ?>
  <div class="alert alert-error">
    ❌ <?= Helpers::e($err) ?>
  </div>
  <?php endif; ?>

  <div class="backup-info">
    <strong>ℹ️ <?= ($lang==='ar'?'تنبيه:':'Notice:') ?></strong>
    <?= ($lang==='ar'?
      'يتم إنشاء نسخة احتياطية تلقائية قبل كل تعديل في مجلد storage/code_backups':
      'An automatic backup is created before each edit in storage/code_backups folder') ?>
  </div>

  <div class="code-editor-container">
    
    <!-- اختيار الملف -->
    <div class="card">
      <h3><?= ($lang==='ar'?'اختر الملف للتعديل':'Select File to Edit') ?></h3>
      
      <div class="file-selector">
        <?php foreach ($editableFiles as $category => $files): ?>
          <div class="category-title">
            <?= Helpers::e($category) ?>
          </div>
          <?php foreach ($files as $key => $filePath): ?>
            <a href="/admin/code.php?file=<?= urlencode($key) ?>&lang=<?= Helpers::e($lang) ?>" 
               class="file-btn <?= $current === $key ? 'active' : '' ?>">
              <?= Helpers::e($key) ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- معلومات الملف -->
    <?php if (!empty($fileInfo) && $fileInfo['exists']): ?>
    <div class="file-info-bar">
      <div class="file-info-item">
        <strong><?= ($lang==='ar'?'الملف:':'File:') ?></strong>
        <?= Helpers::e($fileInfo['name']) ?>
      </div>
      <div class="file-info-item">
        <strong><?= ($lang==='ar'?'الحجم:':'Size:') ?></strong>
        <?= Helpers::e($fileInfo['size_formatted']) ?>
      </div>
      <div class="file-info-item">
        <strong><?= ($lang==='ar'?'آخر تعديل:':'Modified:') ?></strong>
        <?= Helpers::e($fileInfo['modified_date']) ?>
      </div>
      <div class="file-info-item">
        <strong><?= ($lang==='ar'?'الصلاحيات:':'Permissions:') ?></strong>
        <?= Helpers::e($fileInfo['permissions']) ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- محرر الكود -->
    <div class="card">
      <h3><?= ($lang==='ar'?'تعديل الكود':'Edit Code') ?>: <?= Helpers::e($current) ?></h3>
      
      <form method="post" id="codeEditorForm">
        <textarea 
          name="code" 
          id="codeTextarea"
          class="code-textarea" 
          placeholder="<?= ($lang==='ar'?'الكود سيظهر هنا...':'Code will appear here...') ?>"
          spellcheck="false"
          autocomplete="off"
        ><?= Helpers::e($code) ?></textarea>
        
        <div class="action-buttons">
          <button type="submit" class="btn btn-primary">
            💾 <?= ($lang==='ar'?'حفظ التعديلات':'Save Changes') ?>
          </button>
          <a class="btn btn-outline" 
             href="/admin/code.php?file=<?= urlencode($current) ?>&lang=<?= Helpers::e($lang) ?>">
            ↻ <?= ($lang==='ar'?'إلغاء':'Cancel') ?>
          </a>
          <button type="button" class="btn btn-outline" onclick="downloadCode()">
            ⬇️ <?= ($lang==='ar'?'تحميل':'Download') ?>
          </button>
        </div>
      </form>
    </div>

    <!-- سجل الأخطاء -->
    <div class="card">
      <h3><?= ($lang==='ar'?'سجل الأخطاء (آخر 50 سطر)':'Error Log (Last 50 Lines)') ?></h3>
      <div class="error-log-container">
<?php
$log = ini_get('error_log');
if ($log && is_readable($log)) {
  $lines = explode("\n", trim((string)file_get_contents($log)));
  $tail  = array_slice($lines, -50);
  echo Helpers::e(implode("\n", $tail));
} else {
  echo ($lang==='ar'?
    'لا توجد أخطاء مسجلة أو يتعذّر الوصول إلى ملف السجل.':
    'No errors recorded or error_log not readable.');
}
?>
      </div>
    </div>

  </div>

  <p class="muted" style="text-align:center; margin-top:24px">
    🔒 <?= ($lang==='ar'?
      'تعمل هذه الأداة ضمن قائمة آمنة من الملفات فقط. جميع التعديلات يتم نسخها احتياطياً.':
      'This tool operates within a safe whitelist of files only. All edits are automatically backed up.') ?>
  </p>
</main>

<script>
// تحسينات JavaScript لمحرر الكود
(function() {
  const textarea = document.getElementById('codeTextarea');
  const form = document.getElementById('codeEditorForm');
  
  // حفظ تلقائي في localStorage
  if (textarea) {
    const storageKey = 'code_editor_draft_<?= Helpers::e($current) ?>';
    
    // استعادة المسودة
    const draft = localStorage.getItem(storageKey);
    if (draft && !form.submitted) {
      const originalCode = textarea.value;
      if (draft !== originalCode && confirm('<?= ($lang==='ar'?'تم العثور على مسودة محفوظة. هل تريد استعادتها؟':'Found a saved draft. Restore it?') ?>')) {
        textarea.value = draft;
      }
    }
    
    // حفظ المسودة عند الكتابة
    let saveTimeout;
    textarea.addEventListener('input', function() {
      clearTimeout(saveTimeout);
      saveTimeout = setTimeout(function() {
        localStorage.setItem(storageKey, textarea.value);
      }, 1000);
    });
    
    // مسح المسودة عند الحفظ
    form.addEventListener('submit', function() {
      localStorage.removeItem(storageKey);
      form.submitted = true;
    });
  }
  
  // دعم Tab في الـ textarea
  textarea.addEventListener('keydown', function(e) {
    if (e.key === 'Tab') {
      e.preventDefault();
      const start = this.selectionStart;
      const end = this.selectionEnd;
      this.value = this.value.substring(0, start) + '  ' + this.value.substring(end);
      this.selectionStart = this.selectionEnd = start + 2;
    }
  });
  
  // تحذير عند محاولة المغادرة مع تغييرات غير محفوظة
  let originalCode = textarea.value;
  window.addEventListener('beforeunload', function(e) {
    if (textarea.value !== originalCode && !form.submitted) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
})();

// تحميل الكود كملف
function downloadCode() {
  const code = document.getElementById('codeTextarea').value;
  const filename = '<?= Helpers::e($current) ?>';
  const blob = new Blob([code], { type: 'text/plain' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}
</script>

</body>
</html>