/**
 * =====================================================
 * 21ST Systems - Progress Bar & Notification System
 * =====================================================
 * نظام شامل لإدارة مؤشرات التقدم والإشعارات
 * يدعم العمليات المتعددة والإلغاء والمتابعة في الخلفية
 * 
 * @version 2.0.0
 * @author 21ST Systems Team
 * =====================================================
 */

class ProgressSystem {
    constructor() {
        this.tasks = new Map();
        this.activeToasts = new Map();
        this.updateInterval = null;
        this.serverCheckInterval = 1000; // فحص كل ثانية
        this.init();
    }

    init() {
        this.injectCSS();
        this.createContainer();
        this.bindEvents();
        this.checkServerTasks();
        console.log('🚀 Progress System initialized');
    }

    /**
     * إدراج CSS مباشرة في الصفحة
     */
    injectCSS() {
        const css = `
            .progress-toast {
                position: fixed;
                top: 20px;
                right: 20px;
                background: white;
                border-radius: 12px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.15);
                border: 1px solid #e5e7eb;
                min-width: 350px;
                max-width: 420px;
                z-index: 9999;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
                transform: translateX(100%);
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                overflow: hidden;
            }

            .progress-toast.show {
                transform: translateX(0);
            }

            .progress-toast.success {
                border-color: #10b981;
                background: linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%);
            }

            .progress-toast.error {
                border-color: #ef4444;
                background: linear-gradient(135deg, #fef2f2 0%, #fef7f7 100%);
            }

            .progress-header {
                padding: 16px 20px 12px;
                border-bottom: 1px solid rgba(229, 231, 235, 0.6);
                display: flex;
                align-items: center;
                justify-content: space-between;
            }

            .progress-title {
                font-weight: 600;
                color: #111827;
                font-size: 14px;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .progress-close {
                background: none;
                border: none;
                color: #6b7280;
                cursor: pointer;
                font-size: 18px;
                padding: 2px;
                border-radius: 4px;
                transition: all 0.2s;
                width: 24px;
                height: 24px;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .progress-close:hover {
                background: #f3f4f6;
                color: #374151;
            }

            .progress-body {
                padding: 16px 20px 20px;
            }

            .progress-bar-container {
                background: #f3f4f6;
                border-radius: 6px;
                height: 8px;
                overflow: hidden;
                margin: 12px 0 8px;
                position: relative;
            }

            .progress-bar {
                background: linear-gradient(90deg, #3b82f6, #1d4ed8);
                height: 100%;
                border-radius: 6px;
                transition: width 0.3s ease;
                position: relative;
                overflow: hidden;
            }

            .progress-bar::after {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
                animation: progressShimmer 1.5s infinite;
            }

            @keyframes progressShimmer {
                0% { transform: translateX(-100%); }
                100% { transform: translateX(100%); }
            }

            .progress-percentage {
                font-weight: 600;
                color: #1f2937;
                font-size: 14px;
                text-align: center;
            }

            .progress-details {
                font-size: 12px;
                color: #6b7280;
                margin-top: 8px;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }

            .progress-actions {
                margin-top: 12px;
                display: flex;
                gap: 8px;
                justify-content: flex-end;
            }

            .progress-btn {
                padding: 6px 12px;
                border: 1px solid #d1d5db;
                border-radius: 6px;
                background: white;
                color: #374151;
                cursor: pointer;
                font-size: 12px;
                font-weight: 500;
                transition: all 0.2s;
            }

            .progress-btn:hover {
                background: #f9fafb;
                border-color: #9ca3af;
            }

            .progress-btn.cancel {
                color: #dc2626;
                border-color: #fca5a5;
            }

            .progress-btn.cancel:hover {
                background: #fef2f2;
                border-color: #f87171;
            }

            .success-icon {
                color: #10b981;
                font-size: 20px;
                animation: successPulse 0.6s ease;
            }

            .error-icon {
                color: #ef4444;
                font-size: 20px;
                animation: errorShake 0.6s ease;
            }

            @keyframes successPulse {
                0% { transform: scale(0.8); opacity: 0; }
                50% { transform: scale(1.1); opacity: 1; }
                100% { transform: scale(1); opacity: 1; }
            }

            @keyframes errorShake {
                0%, 20%, 40%, 60%, 80% { transform: translateX(-2px); }
                10%, 30%, 50%, 70%, 90% { transform: translateX(2px); }
                100% { transform: translateX(0); }
            }

            .spinner {
                width: 16px;
                height: 16px;
                border: 2px solid #f3f4f6;
                border-top: 2px solid #3b82f6;
                border-radius: 50%;
                animation: spin 1s linear infinite;
            }

            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }

            .task-complete-badge {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                background: #10b981;
                color: white;
                padding: 2px 8px;
                border-radius: 12px;
                font-size: 11px;
                font-weight: 500;
                margin-left: 8px;
                opacity: 0;
                animation: badgeSlideIn 0.5s ease forwards;
            }

            @keyframes badgeSlideIn {
                from { opacity: 0; transform: translateX(10px); }
                to { opacity: 1; transform: translateX(0); }
            }

            /* RTL Support */
            [dir="rtl"] .progress-toast {
                left: 20px;
                right: auto;
                transform: translateX(-100%);
            }

            [dir="rtl"] .progress-toast.show {
                transform: translateX(0);
            }

            [dir="rtl"] .task-complete-badge {
                margin-right: 8px;
                margin-left: 0;
            }
        `;

        const style = document.createElement('style');
        style.textContent = css;
        document.head.appendChild(style);
    }

    /**
     * إنشاء الحاوية الرئيسية
     */
    createContainer() {
        this.container = document.createElement('div');
        this.container.id = 'progress-system-container';
        document.body.appendChild(this.container);
    }

    /**
     * ربط الأحداث
     */
    bindEvents() {
        // فحص العمليات الجارية عند تحميل الصفحة
        window.addEventListener('load', () => {
            this.checkServerTasks();
        });

        // فحص دوري للعمليات
        this.updateInterval = setInterval(() => {
            this.checkServerTasks();
        }, this.serverCheckInterval);

        // تنظيف عند إغلاق الصفحة
        window.addEventListener('beforeunload', () => {
            if (this.updateInterval) {
                clearInterval(this.updateInterval);
            }
        });
    }

    /**
     * بدء مهمة جديدة
     * @param {string} taskId - معرف المهمة
     * @param {string} title - عنوان المهمة
     * @param {Object} options - خيارات إضافية
     */
    startTask(taskId, title, options = {}) {
        const task = {
            id: taskId,
            title: title,
            progress: 0,
            status: 'running',
            startTime: Date.now(),
            cancellable: options.cancellable !== false,
            showDetails: options.showDetails !== false,
            ...options
        };

        this.tasks.set(taskId, task);
        this.createToast(task);

        // إرسال إشارة بدء للسيرفر
        this.sendToServer('start_task', task);

        return task;
    }

    /**
     * تحديث تقدم المهمة
     * @param {string} taskId - معرف المهمة
     * @param {number} progress - نسبة التقدم (0-100)
     * @param {string} details - تفاصيل إضافية
     */
    updateTask(taskId, progress, details = '') {
        const task = this.tasks.get(taskId);
        if (!task) return;

        task.progress = Math.min(100, Math.max(0, progress));
        task.details = details;
        task.lastUpdate = Date.now();

        this.updateToast(task);

        if (progress >= 100) {
            this.completeTask(taskId, 'success');
        }
    }

    /**
     * إكمال المهمة
     * @param {string} taskId - معرف المهمة
     * @param {string} status - حالة الإكمال (success/error)
     * @param {string} message - رسالة الإكمال
     */
    completeTask(taskId, status = 'success', message = '') {
        const task = this.tasks.get(taskId);
        if (!task) return;

        task.status = status;
        task.progress = status === 'success' ? 100 : task.progress;
        task.completedAt = Date.now();
        task.message = message;

        this.updateToast(task);
        this.addCompleteBadgeToButton(taskId, status);

        // إزالة التوست بعد 3 ثوانٍ
        setTimeout(() => {
            this.removeToast(taskId);
        }, 3000);

        // إرسال إشارة إكمال للسيرفر
        this.sendToServer('complete_task', { taskId, status, message });
    }

    /**
     * إلغاء المهمة
     * @param {string} taskId - معرف المهمة
     */
    cancelTask(taskId) {
        const task = this.tasks.get(taskId);
        if (!task || !task.cancellable) return;

        // إرسال طلب إلغاء للسيرفر
        fetch('/admin/api/cancel_task.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ taskId }),
            credentials: 'include'
        }).then(response => response.json())
        .then(data => {
            if (data.ok) {
                this.completeTask(taskId, 'cancelled', 'تم إلغاء العملية');
            }
        }).catch(error => {
            console.error('Error cancelling task:', error);
        });
    }

    /**
     * إنشاء Toast للمهمة
     * @param {Object} task - بيانات المهمة
     */
    createToast(task) {
        const toast = document.createElement('div');
        toast.className = 'progress-toast';
        toast.id = `toast-${task.id}`;
        
        toast.innerHTML = `
            <div class="progress-header">
                <div class="progress-title">
                    <div class="spinner"></div>
                    ${task.title}
                </div>
                <button class="progress-close" onclick="progressSystem.removeToast('${task.id}')" title="إغلاق">×</button>
            </div>
            <div class="progress-body">
                <div class="progress-percentage">0%</div>
                <div class="progress-bar-container">
                    <div class="progress-bar" style="width: 0%"></div>
                </div>
                <div class="progress-details">
                    <span class="progress-status">جاري التحضير...</span>
                    <span class="progress-time">--:--</span>
                </div>
                ${task.cancellable ? `
                    <div class="progress-actions">
                        <button class="progress-btn cancel" onclick="progressSystem.cancelTask('${task.id}')">
                            إلغاء
                        </button>
                    </div>
                ` : ''}
            </div>
        `;

        this.container.appendChild(toast);
        this.activeToasts.set(task.id, toast);

        // تأثير الظهور
        setTimeout(() => {
            toast.classList.add('show');
        }, 100);
    }

    /**
     * تحديث Toast
     * @param {Object} task - بيانات المهمة
     */
    updateToast(task) {
        const toast = this.activeToasts.get(task.id);
        if (!toast) return;

        const percentage = toast.querySelector('.progress-percentage');
        const progressBar = toast.querySelector('.progress-bar');
        const status = toast.querySelector('.progress-status');
        const time = toast.querySelector('.progress-time');
        const spinner = toast.querySelector('.spinner');
        const title = toast.querySelector('.progress-title');

        if (percentage) percentage.textContent = Math.round(task.progress) + '%';
        if (progressBar) progressBar.style.width = task.progress + '%';
        if (status) status.textContent = task.details || this.getStatusText(task.status);
        if (time) time.textContent = this.formatElapsedTime(task.startTime);

        // تحديث الحالة النهائية
        if (task.status === 'success') {
            toast.className = 'progress-toast success show';
            if (spinner) {
                spinner.outerHTML = '<span class="success-icon">✓</span>';
            }
            if (status) status.textContent = task.message || 'تم بنجاح!';
        } else if (task.status === 'error' || task.status === 'cancelled') {
            toast.className = 'progress-toast error show';
            if (spinner) {
                spinner.outerHTML = '<span class="error-icon">✗</span>';
            }
            if (status) status.textContent = task.message || 'فشل في التنفيذ';
        }
    }

    /**
     * إزالة Toast
     * @param {string} taskId - معرف المهمة
     */
    removeToast(taskId) {
        const toast = this.activeToasts.get(taskId);
        if (!toast) return;

        toast.classList.remove('show');
        
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
            this.activeToasts.delete(taskId);
            this.tasks.delete(taskId);
        }, 300);
    }

    /**
     * إضافة علامة الإكمال للزر
     * @param {string} taskId - معرف المهمة
     * @param {string} status - حالة الإكمال
     */
    addCompleteBadgeToButton(taskId, status) {
        // البحث عن الزر المرتبط بالمهمة
        const button = document.querySelector(`[data-task="${taskId}"]`);
        if (!button) return;

        // إزالة أي علامة موجودة
        const existingBadge = button.querySelector('.task-complete-badge');
        if (existingBadge) {
            existingBadge.remove();
        }

        // إنشاء علامة جديدة
        const badge = document.createElement('span');
        badge.className = 'task-complete-badge';
        
        if (status === 'success') {
            badge.innerHTML = '<span>✓</span> مكتملة';
            badge.style.background = '#10b981';
        } else {
            badge.innerHTML = '<span>✗</span> فشل';
            badge.style.background = '#ef4444';
        }

        button.appendChild(badge);

        // إزالة العلامة بعد 10 ثوانٍ أو عند تحديث الصفحة
        setTimeout(() => {
            if (badge.parentNode) {
                badge.remove();
            }
        }, 10000);
    }

    /**
     * فحص المهام على السيرفر
     */
    async checkServerTasks() {
        try {
            const response = await fetch('/admin/api/task_status.php', {
                credentials: 'include'
            });
            
            const data = await response.json();
            
            if (data.ok && data.tasks) {
                data.tasks.forEach(serverTask => {
                    const localTask = this.tasks.get(serverTask.id);
                    
                    if (!localTask && serverTask.status === 'running') {
                        // مهمة جديدة من السيرفر
                        this.startTask(serverTask.id, serverTask.title, {
                            fromServer: true,
                            cancellable: serverTask.cancellable || false
                        });
                    } else if (localTask) {
                        // تحديث مهمة موجودة
                        if (serverTask.progress !== localTask.progress) {
                            this.updateTask(serverTask.id, serverTask.progress, serverTask.details);
                        }
                        
                        if (serverTask.status !== 'running' && localTask.status === 'running') {
                            this.completeTask(serverTask.id, serverTask.status, serverTask.message);
                        }
                    }
                });
            }
        } catch (error) {
            console.warn('Could not check server tasks:', error);
        }
    }

    /**
     * إرسال بيانات للسيرفر
     * @param {string} action - نوع العملية
     * @param {Object} data - البيانات
     */
    async sendToServer(action, data) {
        try {
            await fetch('/admin/api/task_management.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ action, ...data }),
                credentials: 'include'
            });
        } catch (error) {
            console.warn('Could not send to server:', error);
        }
    }

    /**
     * تنسيق الوقت المنقضي
     * @param {number} startTime - وقت البداية
     * @returns {string} الوقت المنسق
     */
    formatElapsedTime(startTime) {
        const elapsed = Math.floor((Date.now() - startTime) / 1000);
        const minutes = Math.floor(elapsed / 60);
        const seconds = elapsed % 60;
        return `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    }

    /**
     * الحصول على نص الحالة
     * @param {string} status - الحالة
     * @returns {string} نص الحالة
     */
    getStatusText(status) {
        const texts = {
            'running': 'جاري التنفيذ...',
            'success': 'تم بنجاح!',
            'error': 'حدث خطأ',
            'cancelled': 'تم الإلغاء'
        };
        return texts[status] || 'معالجة...';
    }

    /**
     * دوال مساعدة للاستخدام السهل
     */

    // بدء نسخة احتياطية
    startBackup(options = {}) {
        const taskId = 'backup_' + Date.now();
        return this.startTask(taskId, 'إنشاء نسخة احتياطية', {
            cancellable: true,
            ...options
        });
    }

    // بدء مسح البيانات
    startDataScan(options = {}) {
        const taskId = 'scan_' + Date.now();
        return this.startTask(taskId, 'مسح البيانات', {
            cancellable: true,
            ...options
        });
    }

    // بدء تصدير
    startExport(type, options = {}) {
        const taskId = 'export_' + Date.now();
        return this.startTask(taskId, `تصدير ${type}`, {
            cancellable: true,
            ...options
        });
    }

    // بدء عملية مخصصة
    startCustomTask(taskId, title, options = {}) {
        return this.startTask(taskId, title, options);
    }
}

// إنشاء المثيل العام
window.progressSystem = new ProgressSystem();

// دوال مساعدة عامة
window.startTask = (taskId, title, options) => progressSystem.startTask(taskId, title, options);
window.updateTask = (taskId, progress, details) => progressSystem.updateTask(taskId, progress, details);
window.completeTask = (taskId, status, message) => progressSystem.completeTask(taskId, status, message);
window.cancelTask = (taskId) => progressSystem.cancelTask(taskId);

// تصدير للاستخدام كـ module
if (typeof module !== 'undefined' && module.exports) {
    module.exports = ProgressSystem;
}