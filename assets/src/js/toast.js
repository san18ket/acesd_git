/**
 * ACESD Global Toast Notification System
 * Shared across Admin, Institute, Auth, and Public panels
 */
(function () {
  'use strict';

  // Toast configuration
  const TOAST_CONFIG = {
    defaultDuration: 3000,
    maxToasts: 5,
    gap: 12,
    containerZIndex: 9999,
    animationDuration: 300,
  };

  // Toast type configurations
  const TOAST_TYPES = {
    success: {
      title: 'Success',
      icon: 'fa-solid fa-circle-check',
      iconColor: 'text-emerald-600',
      bgColor: 'bg-emerald-50',
      borderColor: 'border-emerald-200',
      textColor: 'text-emerald-900',
      titleColor: 'text-emerald-800',
      progressColor: 'bg-emerald-500',
    },
    error: {
      title: 'Error',
      icon: 'fa-solid fa-circle-exclamation',
      iconColor: 'text-rose-600',
      bgColor: 'bg-rose-50',
      borderColor: 'border-rose-200',
      textColor: 'text-rose-900',
      titleColor: 'text-rose-800',
      progressColor: 'bg-rose-500',
    },
    warning: {
      title: 'Warning',
      icon: 'fa-solid fa-triangle-exclamation',
      iconColor: 'text-amber-600',
      bgColor: 'bg-amber-50',
      borderColor: 'border-amber-200',
      textColor: 'text-amber-900',
      titleColor: 'text-amber-800',
      progressColor: 'bg-amber-500',
    },
    info: {
      title: 'Information',
      icon: 'fa-solid fa-circle-info',
      iconColor: 'text-sky-600',
      bgColor: 'bg-sky-50',
      borderColor: 'border-sky-200',
      textColor: 'text-sky-900',
      titleColor: 'text-sky-800',
      progressColor: 'bg-sky-500',
    },
  };

  // State
  let toastContainer = null;
  let toastIdCounter = 0;
  let isReducedMotion = false;
  let initialized = false;

  // Initialize the toast system
  function initToastSystem() {
    if (initialized) return;
    initialized = true;

    // Check for reduced motion preference
    const mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    isReducedMotion = mediaQuery.matches;
    mediaQuery.addEventListener('change', (e) => {
      isReducedMotion = e.matches;
    });

    // Create toast container
    toastContainer = document.createElement('div');
    toastContainer.id = 'acesd-toast-container';
    toastContainer.setAttribute('role', 'region');
    toastContainer.setAttribute('aria-label', 'Notifications');
    toastContainer.setAttribute('aria-live', 'polite');
    toastContainer.setAttribute('aria-atomic', 'false');
    document.body.appendChild(toastContainer);

    // Create screen reader announcer
    const announcer = document.createElement('div');
    announcer.id = 'acesd-toast-announcer';
    announcer.setAttribute('role', 'status');
    announcer.setAttribute('aria-live', 'assertive');
    announcer.setAttribute('aria-atomic', 'true');
    announcer.className = 'sr-only';
    document.body.appendChild(announcer);

    // Process any server-side flash messages on page load
    processServerFlashMessages();
  }

  // Process server-side flash messages rendered in the page
  function processServerFlashMessages() {
    // Look for existing inline alert elements that should be converted to toasts
    const alerts = document.querySelectorAll('.alert-success, .alert-danger, .alert-warning, .alert-info');
    alerts.forEach((alert) => {
      // Skip persistent alerts (credentials banners, form validation, etc.)
      if (shouldSkipToast(alert)) return;

      const type = getToastTypeFromAlert(alert);
      const message = alert.textContent.trim();
      const title = alert.querySelector('.alert-title')?.textContent?.trim() || getDefaultTitle(type);

      if (message) {
        showToast(type, title, message);
      }

      // Remove the inline alert since we're showing it as a toast
      alert.remove();
    });

    // Also check for flash messages in data attributes (for AJAX responses)
    const flashElements = document.querySelectorAll('[data-flash-message]');
    flashElements.forEach((el) => {
      const type = el.getAttribute('data-flash-type') || 'info';
      const title = el.getAttribute('data-flash-title') || getDefaultTitle(type);
      const message = el.getAttribute('data-flash-message');
      if (message) {
        showToast(type, title, message);
      }
      el.remove();
    });
  }

  // Determine if an alert should be skipped (not converted to toast)
  function shouldSkipToast(alert) {
    // Skip if it has data-persistent attribute
    if (alert.hasAttribute('data-persistent')) return true;

    // Skip credential banners (contain "Shown Once" or "credentials")
    const text = alert.textContent.toLowerCase();
    if (text.includes('shown once') || text.includes('credentials created') || text.includes('temporary password')) {
      return true;
    }

    // Skip if inside a modal
    if (alert.closest('.modal')) return true;

    // Skip form validation error summaries
    if (alert.classList.contains('validation-summary') || alert.closest('.validation-summary')) return true;

    // Skip if it has a form inside (like delete confirmations)
    if (alert.querySelector('form')) return true;

    return false;
  }

  // Get toast type from alert class
  function getToastTypeFromAlert(alert) {
    if (alert.classList.contains('alert-success')) return 'success';
    if (alert.classList.contains('alert-danger') || alert.classList.contains('alert-error')) return 'error';
    if (alert.classList.contains('alert-warning')) return 'warning';
    if (alert.classList.contains('alert-info')) return 'info';
    return 'info';
  }

  // Get default title for type
  function getDefaultTitle(type) {
    return TOAST_TYPES[type]?.title || 'Notification';
  }

  // Create and show a toast notification
  function showToast(type, title, message, options = {}) {
    initToastSystem();

    const config = { ...TOAST_CONFIG, ...options };
    const typeConfig = TOAST_TYPES[type] || TOAST_TYPES.info;
    const duration = options.duration ?? config.defaultDuration;

    // Prevent duplicate notifications
    if (isDuplicateToast(title, message)) {
      return;
    }

    // Enforce max toasts limit
    const existingToasts = toastContainer.querySelectorAll('.acesd-toast');
    if (existingToasts.length >= config.maxToasts) {
      // Remove oldest toast
      existingToasts[0].remove();
    }

    const toastId = `acesd-toast-${++toastIdCounter}`;
    const toast = createToastElement(toastId, type, typeConfig, title, message, duration);

    toastContainer.appendChild(toast);

    // Trigger animation
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        toast.classList.add('show');
        startProgressBar(toast, duration);
      });
    });

    // Auto-dismiss
    const dismissTimeout = setTimeout(() => {
      dismissToast(toast);
    }, duration);

    // Store timeout for manual dismiss
    toast.dataset.dismissTimeout = dismissTimeout;

    // Announce to screen readers
    announceToScreenReader(message, type);

    return toastId;
  }

  // Create toast DOM element
  function createToastElement(id, type, typeConfig, title, message, duration) {
    const toast = document.createElement('div');
    toast.id = id;
    toast.className = `acesd-toast ${typeConfig.bgColor} ${typeConfig.borderColor} ${typeConfig.textColor} border rounded-xl shadow-lg overflow-hidden`;
    toast.setAttribute('role', 'alert');
    toast.setAttribute('aria-live', 'assertive');
    toast.setAttribute('aria-atomic', 'true');

    // Calculate progress bar animation duration in seconds for CSS
    const progressDuration = (duration / 1000).toFixed(1);

    toast.innerHTML = `
      <div class="toast-content flex items-start gap-3 p-4">
        <div class="toast-icon flex-shrink-0 ${typeConfig.iconColor}" aria-hidden="true">
          <i class="${typeConfig.icon} text-xl"></i>
        </div>
        <div class="toast-body flex-1 min-w-0">
          <div class="toast-title font-bold ${typeConfig.titleColor} text-sm">${escapeHtml(title)}</div>
          <div class="toast-message text-sm mt-0.5">${escapeHtml(message)}</div>
        </div>
        <button type="button" class="toast-close flex-shrink-0 text-slate-400 hover:text-slate-600 transition-colors p-1" aria-label="Dismiss notification">
          <i class="fa-solid fa-xmark text-lg"></i>
        </button>
      </div>
      <div class="toast-progress-bar h-1 w-full origin-left transform scale-x-0" 
           style="--progress-duration: ${progressDuration}s; --progress-color: ${getProgressColor(typeConfig.progressColor)};">
        <div class="toast-progress-inner h-full bg-current rounded-full"></div>
      </div>
    `;

    // Close button handler
    const closeBtn = toast.querySelector('.toast-close');
    closeBtn.addEventListener('click', () => {
      clearTimeout(parseInt(toast.dataset.dismissTimeout, 10));
      dismissToast(toast);
    });

    // Pause on hover
    toast.addEventListener('mouseenter', () => {
      const progressInner = toast.querySelector('.toast-progress-inner');
      if (progressInner) {
        progressInner.style.animationPlayState = 'paused';
      }
    });

    toast.addEventListener('mouseleave', () => {
      const progressInner = toast.querySelector('.toast-progress-inner');
      if (progressInner) {
        progressInner.style.animationPlayState = 'running';
      }
    });

    return toast;
  }

  // Get progress bar color from class
  function getProgressColor(progressClass) {
    const colorMap = {
      'bg-emerald-500': '#10b981',
      'bg-rose-500': '#f43f5e',
      'bg-amber-500': '#f59e0b',
      'bg-sky-500': '#0ea5e9',
    };
    return colorMap[progressClass] || '#10b981';
  }

  // Start progress bar animation
  function startProgressBar(toast, duration) {
    if (isReducedMotion) return;

    const progressInner = toast.querySelector('.toast-progress-inner');
    if (!progressInner) return;

    progressInner.style.animation = `toast-progress ${duration / 1000}s linear forwards`;
    progressInner.style.transformOrigin = 'left center';
  }

  // Dismiss a toast
  function dismissToast(toast) {
    if (!toast || !toast.parentElement) return;

    const dismiss = () => {
      toast.classList.remove('show');
      toast.classList.add('hide');
      setTimeout(() => {
        if (toast.parentElement) {
          toast.remove();
        }
      }, TOAST_CONFIG.animationDuration);
    };

    if (isReducedMotion) {
      dismiss();
    } else {
      toast.style.transition = `opacity ${TOAST_CONFIG.animationDuration}ms ease, transform ${TOAST_CONFIG.animationDuration}ms ease`;
      dismiss();
    }
  }

  // Check for duplicate toast
  function isDuplicateToast(title, message) {
    const existingToasts = toastContainer?.querySelectorAll('.acesd-toast');
    if (!existingToasts) return false;

    for (const toast of existingToasts) {
      const existingTitle = toast.querySelector('.toast-title')?.textContent;
      const existingMessage = toast.querySelector('.toast-message')?.textContent;
      if (existingTitle === title && existingMessage === message) {
        return true;
      }
    }
    return false;
  }

  // Announce to screen readers
  function announceToScreenReader(message, type) {
    const announcer = document.getElementById('acesd-toast-announcer');
    if (announcer) {
      announcer.textContent = `${type}: ${message}`;
    }
  }

  // Escape HTML for safe insertion
  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  // Public API
  window.AcesdToast = {
    init: initToastSystem,
    show: showToast,
    success: (title, message, options) => showToast('success', title, message, options),
    error: (title, message, options) => showToast('error', title, message, options),
    warning: (title, message, options) => showToast('warning', title, message, options),
    info: (title, message, options) => showToast('info', title, message, options),
    dismissAll: () => {
      if (toastContainer) {
        toastContainer.querySelectorAll('.acesd-toast').forEach(dismissToast);
      }
    },
  };

  // Auto-initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initToastSystem);
  } else {
    initToastSystem();
  }
})();