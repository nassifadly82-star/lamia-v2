<?php
/**
 * إدارة المستخدمين - Users Management
 * 
 * تم إصلاح جميع الرسائل المقطوعة والـ Ternary Operators
 * صفحة متكاملة لإدارة المستخدمين مع جميع الصلاحيات
 * 
 * @package    LamiaNassif
 * @version    2.0
 * @updated    2025-10-01
 * @fixed      Success messages and complete code structure
 */

declare(strict_types=1);

$APP = dirname(__DIR__).'/app';
require_once $APP.'/config.php';
require_once $APP.'/DB.php';
require_once $APP.'/Security.php';
require_once $APP.'/Helpers.php';
require_once $APP.'/i18n.php';

Security::startSession();

// التحقق من تسجيل الدخول والصلاحيات
if (empty($_SESSION['uid']) || !in_array($_SESSION['user']['role'] ?? 'user', ['admin','super'], true)) {
  Helpers::redirect('/admin/login.php');
}

// تبديل اللغة
$lang = I18n::lang();
if (isset($_GET['lang'])) { 
  I18n::setLang($_GET['lang']); 
  Helpers::redirect('/admin/users.php'); 
}

$pdo  = DB::pdo();
$user = $_SESSION['user'];

// إنشاء CSRF Token
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

$ok = '';
$err = '';

// ==========================================
// معالجة عمليات POST
// ==========================================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  
  // التحقق من CSRF Token
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) { 
    $err = ($lang === 'ar') ? 'خطأ في التحقق من الأمان (CSRF)' : 'CSRF token mismatch'; 
  } else {
    try {
      $action = $_POST['action'] ?? '';
      
      // ==========================================
      // 1. إنشاء مستخدم جديد
      // ==========================================
      if ($action === 'create') {
        $username = Security::sanitizeUsername((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $email = trim((string)($_POST['email'] ?? ''));
        $role = (string)($_POST['role'] ?? 'user');
        
        // التحقق من البيانات
        if ($username === '' || $password === '') {
          throw new Exception(
            ($lang === 'ar') 
              ? 'اسم المستخدم وكلمة المرور مطلوبان' 
              : 'Username and password are required'
          );
        }
        
        // التحقق من صحة الدور
        $allowedRoles = ['user', 'admin'];
        if ($user['role'] === 'super') {
          $allowedRoles[] = 'super';
        }
        
        if (!in_array($role, $allowedRoles, true)) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'دور المستخدم غير صحيح' 
              : 'Invalid user role'
          );
        }
        
        // التحقق من عدم وجود نفس اسم المستخدم
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE username = :username");
        $checkStmt->execute([':username' => $username]);
        if ($checkStmt->fetch()) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'اسم المستخدم موجود بالفعل' 
              : 'Username already exists'
          );
        }
        
        // تشفير كلمة المرور
        $passHash = password_hash($password, PASSWORD_DEFAULT);
        
        // إدراج المستخدم الجديد
        $stmt = $pdo->prepare("
          INSERT INTO users (username, pass_hash, role, email, active, created_at) 
          VALUES (:username, :pass_hash, :role, :email, 1, NOW())
        ");
        $stmt->execute([
          ':username' => $username, 
          ':pass_hash' => $passHash, 
          ':role' => $role, 
          ':email' => $email ?: null
        ]);
        
        $ok = ($lang === 'ar') 
          ? 'تم إنشاء المستخدم بنجاح' 
          : 'User created successfully';
      }
      
      // ==========================================
      // 2. تحديث كلمة المرور
      // ==========================================
      elseif ($action === 'passwd') {
        $id = (int)($_POST['id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        
        if ($id <= 0 || $password === '') {
          throw new Exception(
            ($lang === 'ar') 
              ? 'بيانات غير صحيحة' 
              : 'Invalid data'
          );
        }
        
        // تشفير كلمة المرور الجديدة
        $passHash = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("UPDATE users SET pass_hash = :pass_hash WHERE id = :id");
        $stmt->execute([':pass_hash' => $passHash, ':id' => $id]);
        
        $ok = ($lang === 'ar') 
          ? 'تم تحديث كلمة المرور بنجاح' 
          : 'Password updated successfully';
      }
      
      // ==========================================
      // 3. تفعيل/تعطيل المستخدم
      // ==========================================
      elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $active = (int)($_POST['active'] ?? 0);
        
        if ($id <= 0) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'معرف المستخدم غير صحيح' 
              : 'Invalid user ID'
          );
        }
        
        // منع المستخدم من تعطيل نفسه
        if ($id === $user['id']) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'لا يمكنك تعطيل حسابك الخاص' 
              : 'You cannot deactivate your own account'
          );
        }
        
        $stmt = $pdo->prepare("UPDATE users SET active = :active WHERE id = :id");
        $stmt->execute([':active' => ($active ? 1 : 0), ':id' => $id]);
        
        $ok = ($lang === 'ar') 
          ? 'تم تحديث حالة المستخدم بنجاح' 
          : 'User status updated successfully';
      }
      
      // ==========================================
      // 4. تغيير الدور (Super Admin فقط)
      // ==========================================
      elseif ($action === 'role') {
        // التحقق من صلاحية Super Admin
        if (($user['role'] ?? '') !== 'super') {
          throw new Exception(
            ($lang === 'ar') 
              ? 'هذه العملية مخصصة لـ Super Admin فقط' 
              : 'Only Super Admin can change user roles'
          );
        }
        
        $id = (int)($_POST['id'] ?? 0);
        $newRole = (string)($_POST['role'] ?? 'user');
        
        if ($id <= 0 || !in_array($newRole, ['user', 'admin', 'super'], true)) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'بيانات غير صحيحة' 
              : 'Invalid data'
          );
        }
        
        // منع المستخدم من تغيير دوره الخاص
        if ($id === $user['id']) {
          throw new Exception(
            ($lang === 'ar') 
              ? 'لا يمكنك تغيير دورك الخاص' 
              : 'You cannot change your own role'
          );
        }
        
        $stmt = $pdo->prepare("UPDATE users SET role = :role WHERE id = :id");
        $stmt->execute([':role' => $newRole, ':id' => $id]);
        
        $ok = ($lang === 'ar') 
          ? 'تم تحديث دور المستخدم بنجاح' 
          : 'User role updated successfully';
      }
      
      // عملية غير معروفة
      else {
        throw new Exception(
          ($lang === 'ar') 
            ? 'عملية غير معروفة' 
            : 'Unknown action'
        );
      }
      
    } catch(Throwable $e) { 
      $err = $e->getMessage(); 
    }
  }
}

// ==========================================
// جلب قائمة المستخدمين
// ==========================================
$rows = $pdo->query("
  SELECT id, username, role, email, active, created_at 
  FROM users 
  ORDER BY id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$PAGE_TITLE = ($lang === 'ar') ? 'المستخدمون' : 'Users';
require __DIR__.'/_layout.php';
?>

<!-- رسائل النجاح والخطأ -->
<?php if($ok): ?>
  <div class="alert alert-ok"><?= Helpers::e($ok) ?></div>
<?php endif; ?>

<?php if($err): ?>
  <div class="alert alert-error"><?= Helpers::e($err) ?></div>
<?php endif; ?>

<!-- ============================================
     نموذج إنشاء مستخدم جديد
============================================= -->
<div class="card">
  <h2><?= ($lang === 'ar') ? '➕ إنشاء مستخدم جديد' : '➕ Create New User' ?></h2>
  
  <form method="post" class="user-form">
    <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
    <input type="hidden" name="action" value="create">
    
    <div class="form-grid">
      <!-- اسم المستخدم -->
      <div class="form-group">
        <label><?= ($lang === 'ar') ? 'اسم المستخدم' : 'Username' ?></label>
        <input 
          type="text" 
          name="username" 
          placeholder="<?= ($lang === 'ar') ? 'بدون مسافات' : 'No spaces' ?>" 
          required
          pattern="[a-zA-Z0-9_-]+"
          title="<?= ($lang === 'ar') ? 'حروف وأرقام فقط' : 'Letters and numbers only' ?>"
        >
      </div>
      
      <!-- كلمة المرور -->
      <div class="form-group">
        <label><?= ($lang === 'ar') ? 'كلمة المرور' : 'Password' ?></label>
        <input 
          type="password" 
          name="password" 
          required
          minlength="6"
          placeholder="<?= ($lang === 'ar') ? 'على الأقل 6 أحرف' : 'At least 6 characters' ?>"
        >
      </div>
      
      <!-- البريد الإلكتروني -->
      <div class="form-group">
        <label><?= ($lang === 'ar') ? 'البريد الإلكتروني' : 'Email' ?></label>
        <input 
          type="email" 
          name="email" 
          placeholder="<?= ($lang === 'ar') ? 'اختياري - لاستعادة كلمة المرور' : 'Optional - for password recovery' ?>"
        >
      </div>
      
      <!-- الدور -->
      <div class="form-group">
        <label><?= ($lang === 'ar') ? 'الدور' : 'Role' ?></label>
        <select name="role">
          <option value="user"><?= ($lang === 'ar') ? 'مستخدم عادي' : 'User' ?></option>
          <option value="admin"><?= ($lang === 'ar') ? 'مدير' : 'Admin' ?></option>
          <?php if($user['role'] === 'super'): ?>
            <option value="super"><?= ($lang === 'ar') ? 'مدير متقدم' : 'Super Admin' ?></option>
          <?php endif; ?>
        </select>
      </div>
    </div>
    
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= ($lang === 'ar') ? '✓ إنشاء المستخدم' : '✓ Create User' ?>
      </button>
    </div>
  </form>
</div>

<!-- ============================================
     قائمة المستخدمين
============================================= -->
<div class="card">
  <h2><?= ($lang === 'ar') ? '👥 قائمة المستخدمين' : '👥 Users List' ?></h2>
  <p class="muted" style="margin-top:8px">
    <?= ($lang === 'ar') 
      ? 'إجمالي المستخدمين: ' . count($rows) 
      : 'Total users: ' . count($rows) 
    ?>
  </p>
  
  <div class="users-grid">
    <?php foreach($rows as $r): ?>
      <div class="user-card">
        
        <!-- معلومات المستخدم -->
        <div class="user-header">
          <div class="user-info">
            <div class="user-name">
              <?= Helpers::e($r['username']) ?>
            </div>
            <div class="user-role-badge role-<?= Helpers::e($r['role']) ?>">
              <?= Helpers::e($r['role']) ?>
            </div>
          </div>
          
          <!-- حالة المستخدم -->
          <?php
            $isActive = (bool)$r['active'];
            $badgeText = $isActive 
              ? (($lang === 'ar') ? 'نشط' : 'Active')
              : (($lang === 'ar') ? 'غير نشط' : 'Inactive');
            $badgeColor = $isActive ? '#10b981' : '#ef4444';
          ?>
          <span class="status-badge" style="background:<?= $badgeColor ?>; color:#fff">
            <?= $badgeText ?>
          </span>
        </div>
        
        <!-- البريد الإلكتروني -->
        <div class="user-detail">
          <span class="detail-label">
            <?= ($lang === 'ar') ? '📧 البريد:' : '📧 Email:' ?>
          </span>
          <span class="detail-value">
            <?= Helpers::e($r['email'] ?: '-') ?>
          </span>
        </div>
        
        <!-- تاريخ الإنشاء -->
        <div class="user-detail">
          <span class="detail-label">
            <?= ($lang === 'ar') ? '📅 تاريخ الإنشاء:' : '📅 Created:' ?>
          </span>
          <span class="detail-value">
            <?= Helpers::e($r['created_at']) ?>
          </span>
        </div>
        
        <hr style="margin:12px 0; border:none; border-top:1px solid #e5e7eb">
        
        <!-- ============================================
             نموذج تحديث كلمة المرور
        ============================================= -->
        <form method="post" class="user-action-form">
          <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <input type="hidden" name="action" value="passwd">
          
          <label class="form-label">
            <?= ($lang === 'ar') ? '🔑 كلمة مرور جديدة' : '🔑 New Password' ?>
          </label>
          <div class="input-group">
            <input 
              type="password" 
              name="password" 
              placeholder="<?= ($lang === 'ar') ? 'أدخل كلمة مرور جديدة' : 'Enter new password' ?>"
              minlength="6"
            >
            <button type="submit" class="btn btn-outline btn-sm">
              <?= ($lang === 'ar') ? 'تحديث' : 'Update' ?>
            </button>
          </div>
        </form>
        
        <!-- ============================================
             نموذج تفعيل/تعطيل المستخدم
        ============================================= -->
        <?php if ($r['id'] !== $user['id']): ?>
        <form method="post" class="user-action-form" style="margin-top:12px">
          <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="active" value="<?= $r['active'] ? 0 : 1 ?>">
          
          <button type="submit" class="btn <?= $r['active'] ? 'btn-warning' : 'btn-success' ?> btn-full">
            <?= $r['active'] 
              ? (($lang === 'ar') ? '🚫 تعطيل المستخدم' : '🚫 Deactivate User')
              : (($lang === 'ar') ? '✅ تفعيل المستخدم' : '✅ Activate User')
            ?>
          </button>
        </form>
        <?php endif; ?>
        
        <!-- ============================================
             نموذج تغيير الدور (Super Admin فقط)
        ============================================= -->
        <?php if ($user['role'] === 'super' && $r['id'] !== $user['id']): ?>
        <form method="post" class="user-action-form" style="margin-top:12px">
          <input type="hidden" name="csrf" value="<?= Helpers::e($csrf) ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <input type="hidden" name="action" value="role">
          
          <label class="form-label">
            <?= ($lang === 'ar') ? '👤 تغيير الدور' : '👤 Change Role' ?>
          </label>
          <div class="input-group">
            <select name="role" class="flex-1">
              <option value="user" <?= $r['role'] === 'user' ? 'selected' : '' ?>>
                <?= ($lang === 'ar') ? 'مستخدم عادي' : 'User' ?>
              </option>
              <option value="admin" <?= $r['role'] === 'admin' ? 'selected' : '' ?>>
                <?= ($lang === 'ar') ? 'مدير' : 'Admin' ?>
              </option>
              <option value="super" <?= $r['role'] === 'super' ? 'selected' : '' ?>>
                <?= ($lang === 'ar') ? 'مدير متقدم' : 'Super Admin' ?>
              </option>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">
              <?= ($lang === 'ar') ? 'تحديث' : 'Update' ?>
            </button>
          </div>
        </form>
        <?php endif; ?>
        
      </div>
    <?php endforeach; ?>
  </div>
</div>

<style>
/* نموذج إنشاء المستخدم */
.user-form {
  margin-top: 16px;
}

.form-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.form-group label {
  font-weight: 600;
  font-size: 14px;
  color: #374151;
}

.form-group input,
.form-group select {
  padding: 10px 12px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  font-size: 14px;
  transition: border-color 0.2s;
}

.form-group input:focus,
.form-group select:focus {
  outline: none;
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.form-actions {
  display: flex;
  justify-content: flex-start;
  padding-top: 8px;
}

/* قائمة المستخدمين */
.users-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: 16px;
  margin-top: 16px;
}

.user-card {
  background: white;
  padding: 20px;
  border-radius: 12px;
  border: 1px solid #e5e7eb;
  transition: box-shadow 0.2s ease;
}

.user-card:hover {
  box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}

.user-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;
}

.user-info {
  display: flex;
  align-items: center;
  gap: 12px;
}

.user-name {
  font-size: 18px;
  font-weight: 600;
  color: #1f2937;
}

.user-role-badge {
  display: inline-block;
  padding: 4px 10px;
  border-radius: 12px;
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
}

.role-user {
  background: #e0e7ff;
  color: #3730a3;
}

.role-admin {
  background: #fef3c7;
  color: #92400e;
}

.role-super {
  background: #dcfce7;
  color: #166534;
}

.status-badge {
  display: inline-block;
  padding: 4px 12px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 600;
}

.user-detail {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 6px 0;
  font-size: 14px;
}

.detail-label {
  color: #6b7280;
  font-weight: 500;
}

.detail-value {
  color: #1f2937;
  font-weight: 500;
}

/* نماذج الإجراءات */
.user-action-form {
  margin: 0;
}

.form-label {
  display: block;
  font-weight: 600;
  font-size: 13px;
  color: #374151;
  margin-bottom: 6px;
}

.input-group {
  display: flex;
  gap: 8px;
  align-items: stretch;
}

.input-group input,
.input-group select {
  flex: 1;
  padding: 8px 12px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 14px;
}

.input-group .flex-1 {
  flex: 1;
}

/* أزرار الإجراءات */
.btn-full {
  width: 100%;
  justify-content: center;
}

.btn-warning {
  background: #f59e0b;
  color: white;
}

.btn-warning:hover {
  background: #d97706;
}

.btn-success {
  background: #10b981;
  color: white;
}

.btn-success:hover {
  background: #059669;
}

.btn-sm {
  padding: 8px 14px;
  font-size: 13px;
}

/* استجابة للشاشات الصغيرة */
@media (max-width: 768px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
  
  .users-grid {
    grid-template-columns: 1fr;
  }
  
  .user-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
  }
}
</style>

<?php
// نهاية الملف
?>