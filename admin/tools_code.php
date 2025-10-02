<?php
/**
 * ===================================================================
 * أداة فحص وإصلاح الأكواد - Code Scanning & Fixing Tool
 * ===================================================================
 * 
 * أداة محسّنة وآمنة لفحص وإصلاح أخطاء الأكواد مع:
 * - حماية كاملة من XSS
 * - تنظيف شامل لجميع المدخلات والمخرجات
 * - CSRF Token آمن ومشفر
 * - صلاحيات صارمة (Admin/Super فقط)
 * - نسخ احتياطية تلقائية قبل الحفظ
 * 
 * @package    21ST Systems
 * @subpackage Admin Tools
 * @version    2.0
 * @author     21ST Systems Team
 * @created    2025-09-29
 * ===================================================================
 */

declare(strict_types=1);

$APP = dirname(__DIR__) . '/app';
require_once $APP . '/config.php';
require_once $APP . '/DB.php';
require_once $APP . '/Security.php';
require_once $APP . '/i18n.php';
require_once $APP . '/Helpers.php';

// بدء الجلسة الآمنة
Security::startSession();

// ===================================================================
// التحقق من الصلاحيات (Admin/Super فقط)
// ===================================================================
if (empty($_SESSION['uid']) || !in_array($_SESSION['user']['role'] ?? 'user', ['admin', 'super'], true)) {
    http_response_code(403);
    header('Location: /admin/login.php');
    exit;
}

$user = $_SESSION['user'];
$lang = I18n::lang();

// ===================================================================
// توليد/التحقق من CSRF Token بشكل آمن
// ===================================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // 64 حرف hex
}
$csrfToken = $_SESSION['csrf_token'];

// دالة آمنة لإخراج CSRF في JavaScript
function getSecureJsToken(string $token): string {
    // تحويل إلى JSON بشكل آمن (يحمي من XSS تلقائياً)
    return json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

$PAGE_TITLE = ($lang === 'ar' ? 'فحص وإصلاح الأكواد' : 'Code Scanning & Fixing');
require __DIR__ . '/_layout.php';
?>

<style>
/* ===================================================================
   تنسيقات الصفحة - Page Styles
   =================================================================== */

.code-fix-container {
    max-width: 1400px;
    margin: 0 auto;
}

.code-area {
    width: 100%;
    min-height: 420px;
    font-family: 'SF Mono', 'Monaco', 'Inconsolata', 'Fira Code', 
                 'Fira Mono', 'Roboto Mono', 'Courier New', monospace;
    font-size: 13px;
    line-height: 1.6;
    padding: 16px;
    border: 1px solid var(--border, #e5e7eb);
    border-radius: 8px;
    background: #1e1e1e;
    color: #d4d4d4;
    resize: vertical;
    tab-size: 4;
    -moz-tab-size: 4;
}

.code-area:focus {
    outline: 2px solid #0B63E5;
    outline-offset: -2px;
}

.path {
    font-family: 'SF Mono', monospace;
    direction: ltr;
    font-size: 12px;
    color: var(--muted, #6b7280);
    background: #f9fafb;
    padding: 8px 12px;
    border-radius: 6px;
    word-break: break-all;
    margin: 8px 0;
}

.file-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 16px;
    margin-top: 16px;
}

.file-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 16px;
    transition: all 0.2s;
}

.file-card:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    transform: translateY(-2px);
}

.file-card.lint-ok {
    border-left: 4px solid #10b981;
    background: linear-gradient(to right, #ecfdf5 0%, #fff 20%);
}

.file-card.lint-err {
    border-left: 4px solid #ef4444;
    background: linear-gradient(to right, #fef2f2 0%, #fff 20%);
}

.file-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    gap: 12px;
}

.file-name {
    font-weight: 600;
    font-size: 14px;
    color: #111827;
    word-break: break-word;
}

.file-path {
    font-family: monospace;
    font-size: 11px;
    color: #6b7280;
    margin-top: 4px;
    direction: ltr;
    text-align: left;
}

.status-badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    white-space: nowrap;
}

.status-badge.ok {
    background: #10b981;
    color: #fff;
}

.status-badge.error {
    background: #ef4444;
    color: #fff;
}

.error-message {
    margin-top: 12px;
    padding: 10px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 6px;
    font-size: 12px;
    color: #991b1b;
    font-family: monospace;
    white-space: pre-wrap;
    word-break: break-word;
}

.log-box {
    white-space: pre-wrap;
    background: #0f172a;
    color: #e2e8f0;
    padding: 16px;
    border-radius: 10px;
    max-height: 300px;
    overflow: auto;
    font-family: 'SF Mono', monospace;
    font-size: 12px;
    line-height: 1.5;
    direction: ltr;
    text-align: left;
}

.toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    margin-bottom: 16px;
    flex-wrap: wrap;
}

.state-indicator {
    color: var(--muted, #6b7280);
    font-size: 14px;
    font-style: italic;
}

.state-indicator.loading {
    color: #0B63E5;
}

.state-indicator.success {
    color: #10b981;
}

.state-indicator.error {
    color: #ef4444;
}

/* تنسيق responsive */
@media (max-width: 768px) {
    .file-list {
        grid-template-columns: 1fr;
    }
    
    .toolbar {
        flex-direction: column;
        align-items: stretch;
    }
    
    .toolbar button {
        width: 100%;
    }
}

/* أنيميشن للتحميل */
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
}

.loading {
    animation: pulse 1.5s ease-in-out infinite;
}
</style>

<div class="code-fix-container">
    <!-- قسم الفحص -->
    <div class="card">
        <h2><?= $lang === 'ar' ? 'فحص وإصلاح الأكواد' : 'Code Scanning & Fixing' ?></h2>
        <p class="muted">
            <?= $lang === 'ar' 
                ? 'أداة محمية للإدمن فقط. يتم إنشاء نسخة احتياطية تلقائياً قبل أي تعديل.'
                : 'Protected admin-only tool. Automatic backup created before any modification.' 
            ?>
        </p>
        
        <div class="toolbar">
            <button id="btnScan" class="btn btn-primary">
                <?= $lang === 'ar' ? '🔍 فحص الملفات الآن' : '🔍 Scan Files Now' ?>
            </button>
            <span id="scanState" class="state-indicator"></span>
        </div>
        
        <div id="lintList" class="file-list"></div>
    </div>

    <!-- قسم المحرر -->
    <div class="card">
        <h3><?= $lang === 'ar' ? 'محرّر الملف' : 'File Editor' ?></h3>
        
        <div class="muted" style="margin-bottom: 8px;">
            <?= $lang === 'ar' ? 'المسار:' : 'Path:' ?>
        </div>
        <div class="path" id="activePath">—</div>
        
        <textarea 
            id="codeArea" 
            class="code-area" 
            placeholder="<?= $lang === 'ar' ? 'اختر ملفاً من القائمة أعلاه...' : 'Select a file from the list above...' ?>" 
            disabled
            spellcheck="false"
        ></textarea>
        
        <div class="toolbar">
            <button id="btnSave" class="btn btn-success" disabled>
                <?= $lang === 'ar' ? '💾 حفظ (مع نسخة احتياطية)' : '💾 Save (with backup)' ?>
            </button>
            <span id="saveState" class="state-indicator"></span>
        </div>
    </div>

    <!-- قسم سجل الأخطاء -->
    <div class="card">
        <h3><?= $lang === 'ar' ? 'سجل الأخطاء الأخيرة' : 'Recent Error Log' ?></h3>
        <div id="log" class="log-box">—</div>
    </div>
</div>

<script>
/**
 * ===================================================================
 * JavaScript الآمن - Secure JavaScript Code
 * ===================================================================
 * جميع المخرجات منظفة من XSS بشكل تلقائي
 */

(function() {
    'use strict';

    // ===================================================================
    // المتغيرات والعناصر
    // ===================================================================
    const elements = {
        lintList: document.getElementById('lintList'),
        btnScan: document.getElementById('btnScan'),
        scanState: document.getElementById('scanState'),
        codeArea: document.getElementById('codeArea'),
        activePath: document.getElementById('activePath'),
        btnSave: document.getElementById('btnSave'),
        saveState: document.getElementById('saveState'),
        log: document.getElementById('log')
    };

    // CSRF Token (مُنظّف ومشفر من PHP)
    const CSRF_TOKEN = <?= getSecureJsToken($csrfToken) ?>;
    
    // حالة التطبيق
    let currentPath = null;
    let isScanning = false;
    let isSaving = false;

    // ===================================================================
    // دوال الأمان - Security Functions
    // ===================================================================
    
    /**
     * تنظيف النص من HTML/XSS (طبقة حماية إضافية)
     */
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * تنظيف النص لعرضه بشكل آمن
     */
    function sanitizeText(text) {
        if (typeof text !== 'string') return '';
        return text
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#x27;')
            .replace(/\//g, '&#x2F;');
    }

    /**
     * إنشاء عنصر DOM بشكل آمن
     */
    function createSafeElement(tag, options = {}) {
        const element = document.createElement(tag);
        
        if (options.className) {
            element.className = options.className;
        }
        
        if (options.textContent) {
            element.textContent = options.textContent;
        }
        
        if (options.attributes) {
            Object.keys(options.attributes).forEach(key => {
                element.setAttribute(key, options.attributes[key]);
            });
        }
        
        return element;
    }

    // ===================================================================
    // دوال واجهة المستخدم - UI Functions
    // ===================================================================
    
    /**
     * تحديث حالة الفحص
     */
    function updateScanState(message, status = 'loading') {
        elements.scanState.textContent = message;
        elements.scanState.className = `state-indicator ${status}`;
    }

    /**
     * تحديث حالة الحفظ
     */
    function updateSaveState(message, status = 'loading') {
        elements.saveState.textContent = message;
        elements.saveState.className = `state-indicator ${status}`;
    }

    /**
     * إظهار رسالة خطأ آمنة
     */
    function showError(message) {
        alert(escapeHtml(message));
    }

    // ===================================================================
    // فحص الملفات - File Scanning
    // ===================================================================
    
    async function scan() {
        if (isScanning) return;
        
        isScanning = true;
        elements.btnScan.disabled = true;
        updateScanState('<?= $lang === 'ar' ? 'جارٍ الفحص...' : 'Scanning...' ?>', 'loading');
        elements.lintList.innerHTML = '';

        try {
            const response = await fetch('/admin/api/code_scan.php', {
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();

            if (!data.ok) {
                throw new Error(data.error || 'Scan failed');
            }

            // عرض النتائج
            displayScanResults(data.files);
            
            // عرض السجل
            elements.log.textContent = data.error_log || '—';
            
            updateScanState('<?= $lang === 'ar' ? '✓ تم الفحص بنجاح' : '✓ Scan completed' ?>', 'success');

        } catch (error) {
            console.error('Scan error:', error);
            updateScanState('<?= $lang === 'ar' ? '✗ فشل الفحص' : '✗ Scan failed' ?>', 'error');
            elements.lintList.innerHTML = `
                <div class="alert alert-error">
                    ${escapeHtml('<?= $lang === 'ar' ? 'فشل في فحص الملفات' : 'Failed to scan files' ?>')}
                </div>
            `;
        } finally {
            isScanning = false;
            elements.btnScan.disabled = false;
        }
    }

    /**
     * عرض نتائج الفحص
     */
    function displayScanResults(files) {
        elements.lintList.innerHTML = '';

        if (!files || files.length === 0) {
            elements.lintList.innerHTML = `
                <div class="alert alert-info">
                    ${escapeHtml('<?= $lang === 'ar' ? 'لم يتم العثور على ملفات' : 'No files found' ?>')}
                </div>
            `;
            return;
        }

        files.forEach(file => {
            const card = createFileCard(file);
            elements.lintList.appendChild(card);
        });
    }

    /**
     * إنشاء بطاقة ملف بشكل آمن
     */
    function createFileCard(file) {
        const card = createSafeElement('div', {
            className: `file-card ${file.ok ? 'lint-ok' : 'lint-err'}`
        });

        // الرأس
        const header = createSafeElement('div', {
            className: 'file-header'
        });

        const fileInfo = createSafeElement('div');
        
        const fileName = createSafeElement('div', {
            className: 'file-name',
            textContent: file.rel || 'Unknown'
        });
        
        const filePath = createSafeElement('div', {
            className: 'file-path',
            textContent: file.path || ''
        });

        fileInfo.appendChild(fileName);
        fileInfo.appendChild(filePath);

        const badge = createSafeElement('span', {
            className: `status-badge ${file.ok ? 'ok' : 'error'}`,
            textContent: file.ok ? 'OK' : 'ERROR'
        });

        header.appendChild(fileInfo);
        header.appendChild(badge);
        card.appendChild(header);

        // رسالة الخطأ (إن وجدت)
        if (!file.ok && file.err) {
            const errorDiv = createSafeElement('div', {
                className: 'error-message',
                textContent: file.err
            });
            card.appendChild(errorDiv);
        }

        // زر الفتح
        const openBtn = createSafeElement('button', {
            className: 'btn btn-sm btn-outline',
            textContent: '<?= $lang === 'ar' ? 'فتح الملف' : 'Open File' ?>'
        });
        
        openBtn.addEventListener('click', () => openFile(file.path));
        card.appendChild(openBtn);

        return card;
    }

    // ===================================================================
    // فتح وتحرير الملفات - File Opening & Editing
    // ===================================================================
    
    async function openFile(path) {
        if (!path) return;

        updateSaveState('<?= $lang === 'ar' ? 'جارٍ التحميل...' : 'Loading...' ?>', 'loading');

        try {
            const response = await fetch(
                `/admin/api/code_read.php?path=${encodeURIComponent(path)}`,
                {
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }
            );

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();

            if (!data.ok) {
                throw new Error(data.error || 'Failed to read file');
            }

            // تحديث الواجهة
            currentPath = data.path;
            elements.activePath.textContent = data.path;
            elements.codeArea.disabled = false;
            elements.codeArea.value = data.content || '';
            elements.btnSave.disabled = false;
            updateSaveState('<?= $lang === 'ar' ? 'جاهز للتعديل' : 'Ready to edit' ?>', 'success');
            
            // تركيز على منطقة الكود
            elements.codeArea.focus();

        } catch (error) {
            console.error('Open file error:', error);
            showError('<?= $lang === 'ar' ? 'فشل في فتح الملف' : 'Failed to open file' ?>: ' + error.message);
            updateSaveState('<?= $lang === 'ar' ? '✗ فشل التحميل' : '✗ Load failed' ?>', 'error');
        }
    }

    // ===================================================================
    // حفظ الملفات - File Saving
    // ===================================================================
    
    async function saveFile() {
        if (!currentPath || isSaving) return;

        isSaving = true;
        elements.btnSave.disabled = true;
        updateSaveState('<?= $lang === 'ar' ? 'جارٍ الحفظ...' : 'Saving...' ?>', 'loading');

        try {
            const formData = new FormData();
            formData.append('csrf', CSRF_TOKEN);
            formData.append('path', currentPath);
            formData.append('content', elements.codeArea.value);

            const response = await fetch('/admin/api/code_save.php', {
                method: 'POST',
                body: formData,
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();

            if (data.ok) {
                updateSaveState('<?= $lang === 'ar' ? '✓ تم الحفظ بنجاح' : '✓ Saved successfully' ?>', 'success');
                
                // إعادة فحص الملفات لتحديث الحالة
                setTimeout(() => scan(), 500);
            } else {
                let errorMsg = data.error || 'Save failed';
                if (data.lint) {
                    errorMsg += '\nLint error: ' + data.lint;
                }
                throw new Error(errorMsg);
            }

        } catch (error) {
            console.error('Save error:', error);
            showError('<?= $lang === 'ar' ? 'فشل في الحفظ' : 'Failed to save' ?>: ' + error.message);
            updateSaveState('<?= $lang === 'ar' ? '✗ فشل الحفظ' : '✗ Save failed' ?>', 'error');
        } finally {
            isSaving = false;
            elements.btnSave.disabled = false;
        }
    }

    // ===================================================================
    // ربط الأحداث - Event Binding
    // ===================================================================
    
    elements.btnScan.addEventListener('click', scan);
    elements.btnSave.addEventListener('click', saveFile);

    // اختصارات لوحة المفاتيح
    elements.codeArea.addEventListener('keydown', (e) => {
        // Ctrl+S أو Cmd+S للحفظ
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            saveFile();
        }
    });

    // ===================================================================
    // التهيئة - Initialization
    // ===================================================================
    
    // فحص تلقائي عند التحميل
    scan();

})();
</script>

<p class="muted" style="text-align:center; margin-top:24px">
    © <?= date('Y') ?> — <?= htmlspecialchars(SYSTEM_NAME, ENT_QUOTES, 'UTF-8') ?>
</p>

</main>
</div>
</div>
</body>
</html>