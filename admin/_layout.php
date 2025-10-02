<?php
/**
 * Layout الرئيسي للوحة الإدارة
 * _layout.php
 * 
 * @package ChatBot Real Estate System
 * @version 2.0 (Updated with Cache Manager)
 * @author 21ST Systems
 */

declare(strict_types=1);

// التأكد من أن المستخدم مسجل دخول
if (!isset($user) || empty($user)) {
  header('Location: /admin/login.php');
  exit;
}

// الحصول على الصفحة النشطة
$active = basename($_SERVER['PHP_SELF']);

// دالة مساعدة لإضافة اللغة في الروابط
function with_lang_layout(string $url, string $lang): string {
  return $url . (strpos($url, '?') !== false ? '&' : '?') . 'lang=' . $lang;
}

// تحديد الاتجاه
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
$isRTL = $lang === 'ar';

// عرض السايدبار
$SBW = 260;
$sidebarPos = $isRTL
  ? "position:fixed;top:0;bottom:0;right:0;left:auto;width:{$SBW}px;z-index:1000;overflow:auto;background:#0F2A4A"
  : "position:fixed;top:0;bottom:0;left:0;right:auto;width:{$SBW}px;z-index:1000;overflow:auto;background:#0F2A4A";
$contentMargin = $isRTL
  ? "margin-right:{$SBW}px;margin-left:0"
  : "margin-left:{$SBW}px;margin-right:0";
?>
<!doctype html>
<html lang="<?= Helpers::e($lang) ?>" dir="<?= Helpers::e($dir) ?>">
<head>
  <meta charset="utf-8">
  <title><?= Helpers::e(SYSTEM_NAME) ?> <?= isset($PAGE_TITLE) ? '— '.Helpers::e($PAGE_TITLE) : '' ?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  
  <!-- الستايل الأساسي للمشروع -->
  <link rel="stylesheet" href="/assets/css/theme.css">
  <!-- سكوب ستايل معزول للوحة الإدارة فقط -->
  <link rel="stylesheet" href="/assets/css/admin-local.css?v=<?=time()?>">

  <!-- أوفررايد بسيط للتأكد إن الاتجاه بينعكس مظبوط -->
  <style>
    html[dir="ltr"] .admin-shell .sidebar{ left:0 !important; right:auto !important; }
    html[dir="rtl"] .admin-shell .sidebar{ right:0 !important; left:auto !important; }
    html[dir="ltr"] .admin-shell .content{ margin-left:<?= $SBW ?>px !important; margin-right:0 !important; }
    html[dir="rtl"] .admin-shell .content{ margin-right:<?= $SBW ?>px !important; margin-left:0 !important; }
    .admin-shell .sidebar .brand{ padding:18px 16px; border-bottom:1px solid #173b63; }
    
    /* تنسيق قسم لامايا نصيف في القائمة */
    .menu-section {
      margin-top: 16px;
      padding-top: 16px;
      border-top: 1px solid #173b63;
    }
    
    .menu-section-title {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 8px 12px;
      font-size: 11px;
      text-transform: uppercase;
      font-weight: 600;
      color: #94a3b8;
      letter-spacing: 0.5px;
    }
    
    .menu-section-title svg {
      width: 16px;
      height: 16px;
      opacity: 0.7;
    }
    
    .menu-subsection {
      margin-top: 8px;
    }
    
    .menu-subsection a {
      padding-<?= $lang==='ar'?'right':'left' ?>: 28px;
      font-size: 14px;
    }
    
    .lamia-badge {
      display: inline-block;
      background: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
      color: white;
      padding: 2px 8px;
      border-radius: 12px;
      font-size: 10px;
      font-weight: 600;
      margin-<?= $lang==='ar'?'right':'left' ?>: 8px;
    }
    
    /* تنسيق badge حالة الكاش */
    .cache-status-badge {
      position: absolute;
      top: 50%;
      transform: translateY(-50%);
      padding: 2px 6px;
      border-radius: 10px;
      font-size: 9px;
      font-weight: bold;
      letter-spacing: 0.5px;
      color: white;
    }
    
    html[dir="rtl"] .cache-status-badge {
      left: 12px;
      right: auto;
    }
    
    html[dir="ltr"] .cache-status-badge {
      right: 12px;
      left: auto;
    }
    
    .badge-redis {
      background: #10b981;
    }
    
    .badge-file {
      background: #f59e0b;
    }
    
    /* تحسين الأيقونات */
    .menu a svg {
      flex-shrink: 0;
    }
    
    /* تحسين hover effect */
    .menu a:hover {
      background: rgba(255, 255, 255, 0.05);
      transform: translateX(<?= $lang==='ar'?'-':'';?>2px);
    }
    
    .menu a.active {
      background: rgba(59, 130, 246, 0.2);
      border-<?= $lang==='ar'?'right':'left' ?>: 3px solid #3b82f6;
    }
  </style>
</head>
<body>
<div class="admin-shell">

  <div class="layout">
    <aside class="sidebar" style="<?= $sidebarPos ?>">
      <!-- اللوجو -->
      <div class="brand">
        <img src="/assets/img/logo.svg?v=<?=time()?>" alt="logo" style="height:100px">
      </div>
      
      <!-- القائمة الرئيسية -->
      <nav class="menu">
        <!-- لوحة التحكم -->
        <a href="<?= with_lang_layout('/admin/dashboard.php', $lang) ?>"
           class="<?= $active==='dashboard.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="3" width="7" height="7"/>
            <rect x="14" y="3" width="7" height="7"/>
            <rect x="14" y="14" width="7" height="7"/>
            <rect x="3" y="14" width="7" height="7"/>
          </svg>
          <?= $lang==='ar'?'لوحة التحكم':'Dashboard' ?>
        </a>

        <!-- المستخدمين -->
        <a href="<?= with_lang_layout('/admin/users.php', $lang) ?>"
           class="<?= $active==='users.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
          <?= $lang==='ar'?'المستخدمين':'Users' ?>
        </a>

        <!-- النسخ الاحتياطي -->
        <a href="<?= with_lang_layout('/admin/backup.php', $lang) ?>"
           class="<?= $active==='backup.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="7 10 12 15 17 10"/>
            <line x1="12" y1="15" x2="12" y2="3"/>
          </svg>
          <?= $lang==='ar'?'النسخ الاحتياطي':'Backup' ?>
        </a>

        <!-- ✨ إدارة التخزين المؤقت - جديد -->
        <a href="<?= with_lang_layout('/admin/cache_manager.php', $lang) ?>"
           class="<?= $active==='cache_manager.php'?'active':'' ?>"
           style="position: relative;">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <polyline points="12 6 12 12 16 14"/>
          </svg>
          <?= $lang==='ar' ? 'التخزين المؤقت' : 'Cache Manager' ?>
          <?php
          // عرض badge بحالة الكاش
          try {
              if (class_exists('DB')) {
                  $cacheDriver = DB::cache()->getDriver();
                  $badgeClass = $cacheDriver === 'redis' ? 'badge-redis' : 'badge-file';
                  $badgeText = strtoupper($cacheDriver);
                  echo '<span class="cache-status-badge ' . $badgeClass . '">' . $badgeText . '</span>';
              }
          } catch (Exception $e) {
              // تجاهل الأخطاء
          }
          ?>
        </a>

        <!-- التصدير -->
        <a href="<?= with_lang_layout('/admin/exports.php', $lang) ?>"
           class="<?= $active==='exports.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="17 8 12 3 7 8"/>
            <line x1="12" y1="3" x2="12" y2="15"/>
          </svg>
          <?= $lang==='ar'?'التصدير':'Exports' ?>
        </a>

        <!-- محرر الكود -->
        <a href="<?= with_lang_layout('/admin/code.php', $lang) ?>"
           class="<?= $active==='code.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="16 18 22 12 16 6"/>
            <polyline points="8 6 2 12 8 18"/>
          </svg>
          <?= $lang==='ar'?'محرر الكود':'Code Editor' ?>
        </a>

        <!-- أدوات الكود -->
        <?php if (in_array($user['role'] ?? '', ['admin','super'], true)): ?>
        <a href="<?= with_lang_layout('/admin/tools_code.php', $lang) ?>"
           class="<?= $active==='tools_code.php'?'active':'' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
          </svg>
          <?= $lang==='ar'?'أدوات الكود':'Code Tools' ?>
        </a>
        <?php endif; ?>

        <!-- قسم لامايا نصيف -->
        <div class="menu-section">
          <div class="menu-section-title">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M12 2L2 7l10 5 10-5-10-5z"/>
              <path d="M2 17l10 5 10-5"/>
              <path d="M2 12l10 5 10-5"/>
            </svg>
            <?= $lang==='ar'?'لامايا نصيف':'Lamia Nassif' ?>
            <span class="lamia-badge">AI</span>
          </div>
          
          <div class="menu-subsection">
            <a href="<?= with_lang_layout('/admin/ConversationExporter.php', $lang) ?>"
               class="<?= $active==='ConversationExporter.php'?'active':'' ?>">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-<?= $lang==='ar'?'left':'right' ?>:8px">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
              </svg>
              <?= $lang==='ar'?'تصدير المحادثات':'Export Conversations' ?>
            </a>
            
            <a href="<?= with_lang_layout('/admin/crm_integration.php', $lang) ?>"
               class="<?= $active==='crm_integration.php'?'active':'' ?>">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-<?= $lang==='ar'?'left':'right' ?>:8px">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="8.5" cy="7" r="4"/>
                <polyline points="17 11 19 13 23 9"/>
              </svg>
              <?= $lang==='ar'?'تكامل CRM':'CRM Integration' ?>
            </a>
          </div>
        </div>

        <!-- تبديل اللغة -->
        <div style="padding:16px 12px; border-top:1px solid #173b63; margin-top:auto">
          <a href="?lang=<?= $lang==='ar'?'en':'ar' ?>" 
             style="display:flex; align-items:center; gap:8px; color:#94a3b8; text-decoration:none; font-size:14px; transition: all 0.2s ease;">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <line x1="2" y1="12" x2="22" y2="12"/>
              <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
            </svg>
            <?= $lang==='ar'?'English':'العربية' ?>
          </a>
          
          <!-- معلومات المستخدم -->
          <div style="margin-top:12px; padding-top:12px; border-top:1px solid #173b63;">
            <div style="display:flex; align-items:center; gap:8px; color:#cbd5e1; font-size:13px;">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
              <div style="flex:1; overflow:hidden;">
                <div style="font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                  <?= Helpers::e($user['username'] ?? 'User') ?>
                </div>
                <div style="font-size:11px; color:#94a3b8; text-transform:capitalize;">
                  <?= Helpers::e($user['role'] ?? 'user') ?>
                </div>
              </div>
            </div>
            <a href="/admin/logout.php" 
               style="display:flex; align-items:center; gap:8px; color:#ef4444; text-decoration:none; font-size:13px; margin-top:8px; padding:6px; border-radius:6px; transition:background 0.2s;"
               onmouseover="this.style.background='rgba(239,68,68,0.1)'"
               onmouseout="this.style.background='transparent'">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
              </svg>
              <?= $lang==='ar'?'تسجيل الخروج':'Logout' ?>
            </a>
          </div>
        </div>
      </nav>
    </aside>

    <!-- المحتوى -->
    <div class="content" style="<?= $contentMargin ?>">
      <main style="padding:24px">