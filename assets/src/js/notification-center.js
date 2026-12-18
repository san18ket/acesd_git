/**
 * ACESD Compact Notification Center - Shared Dropdown Component
 * Works for both Main Admin and Institute Panel
 */
(function () {
  'use strict';

  // Configuration
  const CONFIG = {
    pollInterval: 15000, // 15 seconds
    maxDropdownItems: 20,
    dropdownWidth: 330,
    maxHeight: 460,
    contentMaxHeight: 360,
    apiBase: {
      admin: './notifications/api.php',
      institute: './notifications/api.php',
    },
  };

  // Category grouping configuration
  const ADMIN_CATEGORIES = {
    certificate_requests: {
      label: 'CERTIFICATE REQUESTS',
      icon: 'fa-certificate',
      color: 'text-sky-600',
      types: ['certificate_request', 'certificate_request_correction', 'certificate_request_rejected', 'certificate_request_approved', 'certificate_issued', 'certificate_shared', 'certificate_revoked', 'certificate_fee_waived', 'certificate_delivered'],
    },
    payment_verification: {
      label: 'PAYMENT VERIFICATION',
      icon: 'fa-money-check-dollar',
      color: 'text-amber-600',
      types: ['institute_payment_submitted', 'institute_payment_verified', 'institute_payment_rejected', 'institute_payment_reversed'],
    },
    institute_applications: {
      label: 'INSTITUTE APPLICATIONS',
      icon: 'fa-building',
      color: 'text-purple-600',
      types: ['institute_application_submitted', 'institute_approved', 'institute_suspended', 'institute_reactivated'],
    },
    student_registrations: {
      label: 'STUDENT REGISTRATIONS',
      icon: 'fa-user-graduate',
      color: 'text-emerald-600',
      types: ['student_inquiry_received', 'student_inquiry_accepted'],
    },
    other: {
      label: 'OTHER NOTIFICATIONS',
      icon: 'fa-bell',
      color: 'text-slate-600',
      types: [],
    },
  };

  const INSTITUTE_CATEGORIES = {
    certificate_updates: {
      label: 'CERTIFICATE UPDATES',
      icon: 'fa-certificate',
      color: 'text-sky-600',
      types: ['certificate_request', 'certificate_request_correction', 'certificate_request_rejected', 'certificate_request_approved', 'certificate_issued', 'certificate_shared', 'certificate_revoked', 'certificate_fee_waived', 'certificate_delivered'],
    },
    payment_updates: {
      label: 'PAYMENT UPDATES',
      icon: 'fa-money-check-dollar',
      color: 'text-amber-600',
      types: ['institute_payment_submitted', 'institute_payment_verified', 'institute_payment_rejected', 'institute_payment_reversed'],
    },
    student_registrations: {
      label: 'STUDENT REGISTRATIONS',
      icon: 'fa-user-graduate',
      color: 'text-emerald-600',
      types: ['student_inquiry_received', 'student_inquiry_accepted'],
    },
    institute_updates: {
      label: 'INSTITUTE UPDATES',
      icon: 'fa-building',
      color: 'text-purple-600',
      types: ['institute_application_submitted', 'institute_approved', 'institute_suspended', 'institute_reactivated'],
    },
    other: {
      label: 'OTHER NOTIFICATIONS',
      icon: 'fa-bell',
      color: 'text-slate-600',
      types: [],
    },
  };

  // Category styling for individual notification rows
  const CATEGORY_STYLES = {
    certificate_request: { icon: 'fa-certificate', color: 'text-sky-600', bg: 'bg-sky-50', leftBorder: 'border-l-2 border-sky-500' },
    certificate_request_correction: { icon: 'fa-exclamation-triangle', color: 'text-amber-600', bg: 'bg-amber-50', leftBorder: 'border-l-2 border-amber-500' },
    certificate_request_rejected: { icon: 'fa-times-circle', color: 'text-rose-600', bg: 'bg-rose-50', leftBorder: 'border-l-2 border-rose-500' },
    certificate_request_approved: { icon: 'fa-check-circle', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    certificate_issued: { icon: 'fa-award', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    certificate_fee_waived: { icon: 'fa-tags', color: 'text-purple-600', bg: 'bg-purple-50', leftBorder: 'border-l-2 border-purple-500' },
    certificate_delivered: { icon: 'fa-truck', color: 'text-blue-600', bg: 'bg-blue-50', leftBorder: 'border-l-2 border-blue-500' },
    institute_payment_submitted: { icon: 'fa-paper-plane', color: 'text-sky-600', bg: 'bg-sky-50', leftBorder: 'border-l-2 border-sky-500' },
    institute_payment_verified: { icon: 'fa-check-circle', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    institute_payment_rejected: { icon: 'fa-times-circle', color: 'text-rose-600', bg: 'bg-rose-50', leftBorder: 'border-l-2 border-rose-500' },
    institute_payment_reversed: { icon: 'fa-undo', color: 'text-amber-600', bg: 'bg-amber-50', leftBorder: 'border-l-2 border-amber-500' },
    certificate_delivered: { icon: 'fa-truck', color: 'text-blue-600', bg: 'bg-blue-50', leftBorder: 'border-l-2 border-blue-500' },
    institute_application_submitted: { icon: 'fa-building', color: 'text-purple-600', bg: 'bg-purple-50', leftBorder: 'border-l-2 border-purple-500' },
    institute_approved: { icon: 'fa-check-circle', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    institute_suspended: { icon: 'fa-ban', color: 'text-rose-600', bg: 'bg-rose-50', leftBorder: 'border-l-2 border-rose-500' },
    institute_reactivated: { icon: 'fa-check-circle', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    student_inquiry_received: { icon: 'fa-user-plus', color: 'text-sky-600', bg: 'bg-sky-50', leftBorder: 'border-l-2 border-sky-500' },
    student_inquiry_accepted: { icon: 'fa-user-check', color: 'text-emerald-600', bg: 'bg-emerald-50', leftBorder: 'border-l-2 border-emerald-500' },
    default: { icon: 'fa-bell', color: 'text-slate-600', bg: 'bg-slate-50', leftBorder: 'border-l-2 border-slate-400' },
  };

  // State
  let notificationCenter = null;
  let pollTimer = null;
  let isPolling = false;
  let lastUnreadCount = 0;
  let currentRecipientType = 'admin'; // 'admin' or 'institute'
  let currentRecipientId = 0;
  let isDropdownOpen = false;
  let notificationsCache = [];
  let csrfToken = '';
  let isTabVisible = true;
  let activeBell = null; // The bell that opened the dropdown
  let allBells = []; // All bell buttons
  let resizeHandler = null;
  let scrollHandler = null;

  // Initialize
  function init(config = {}) {
    if (notificationCenter) return;

    Object.assign(CONFIG, config);
    currentRecipientType = config.recipientType || 'admin';
    currentRecipientId = config.recipientId || 0;
    csrfToken = config.csrfToken || '';

    // Create notification center DOM
    createNotificationCenter();

    // Bind events
    bindEvents();

    // Start polling
    startPolling();

    // Initial fetch
    fetchNotifications();

    console.log('[NotificationCenter] Initialized for', currentRecipientType);
  }

  function getCategories() {
    return currentRecipientType === 'admin' ? ADMIN_CATEGORIES : INSTITUTE_CATEGORIES;
  }

  function getCategoryForType(eventType) {
    const categories = getCategories();
    for (const [key, cat] of Object.entries(categories)) {
      if (cat.types.includes(eventType)) {
        return key;
      }
    }
    return 'other';
  }

  function getCategoryConfig(eventType) {
    const categories = getCategories();
    for (const [key, cat] of Object.entries(categories)) {
      if (cat.types.includes(eventType)) {
        return cat;
      }
    }
    return categories.other;
  }

  function createNotificationCenter() {
    // Find ALL bell buttons
    allBells = document.querySelectorAll('[data-notification-bell]');

    if (!allBells.length) {
      console.warn('[NotificationCenter] Notification bell not found');
      return;
    }

    // Create dropdown container
    notificationCenter = document.createElement('div');
    notificationCenter.id = 'notification-center-dropdown';
    notificationCenter.className = 'notification-center-dropdown hidden';
    notificationCenter.setAttribute('role', 'menu');
    notificationCenter.setAttribute('aria-label', 'Notifications');

    notificationCenter.innerHTML = `
      <div class="nc-panel bg-white rounded-xl shadow-lg border border-slate-200 overflow-hidden animate-slide-down">
        <!-- Header -->
        <div class="nc-header flex items-center justify-between px-4 py-3 border-b border-slate-100 bg-white rounded-t-xl sticky top-0 z-10">
          <div class="flex items-center gap-2">
            <i class="fas fa-bell text-sky-600 text-sm"></i>
            <h3 class="font-semibold text-slate-900 text-sm">Notifications</h3>
            <span class="nc-unread-badge inline-flex items-center justify-center rounded-full bg-rose-600 text-white text-[10px] font-bold px-2 h-5 min-w-[18px] hidden">0</span>
          </div>
          <div class="flex items-center gap-1">
            <button type="button" class="nc-mark-all-read px-3 py-1.5 text-[11px] font-medium rounded-lg transition-colors text-sky-600 hover:bg-sky-50" aria-label="Mark all as read">
              <i class="fas fa-check-double mr-1"></i> Mark all read
            </button>
          </div>
        </div>

        <!-- Content List -->
        <div class="nc-list overflow-y-auto max-h-[360px] px-2 pb-2 divide-y divide-slate-100">
          <div class="nc-loading flex items-center justify-center py-6 text-slate-500 text-sm">
            <i class="fas fa-spinner fa-spin mr-2"></i> Loading notifications...
          </div>
          <div class="nc-empty hidden py-8 text-center">
            <i class="fas fa-bell-slash fa-lg mb-2 opacity-40 text-slate-400"></i>
            <p class="text-slate-500 text-sm font-medium">No new notifications</p>
            <p class="text-slate-400 text-xs mt-1">You're all caught up</p>
          </div>
        </div>

        <!-- Footer -->
        <div class="nc-footer px-4 py-2.5 border-t border-slate-100 bg-slate-50/50 rounded-b-xl">
          <a href="#" class="nc-view-all block w-full text-center py-2 text-sm font-medium text-sky-600 hover:bg-sky-50 rounded-lg transition-colors" aria-label="View all notifications">
            View All Notifications <i class="fas fa-arrow-right ml-1 text-xs"></i>
          </a>
        </div>
    `;

    // Append to body to avoid clipping/positioning issues
    document.body.appendChild(notificationCenter);

    // Update ALL bell buttons to toggle dropdown
    allBells.forEach(bellBtn => {
      bellBtn.setAttribute('data-notification-bell', 'true');
      bellBtn.setAttribute('aria-haspopup', 'true');
      bellBtn.setAttribute('aria-expanded', 'false');
      bellBtn.removeAttribute('href');
      bellBtn.style.cursor = 'pointer';
    });

    // Set view all link using data attribute from active bell (or first bell as fallback)
    const viewAllLink = notificationCenter.querySelector('.nc-view-all');
    const firstBellWithHistoryUrl = Array.from(allBells).find(b => b.getAttribute('data-notification-history-url'));
    const historyUrl = firstBellWithHistoryUrl?.getAttribute('data-notification-history-url');
    if (viewAllLink && historyUrl) {
      viewAllLink.href = historyUrl;
    }
  }

  // Calculate and apply dropdown position based on active bell
  function positionDropdown() {
    if (!notificationCenter || !activeBell) return;

    const panel = notificationCenter.querySelector('.nc-panel');
    if (!panel) return;

    const rect = activeBell.getBoundingClientRect();
    const gap = 12;
    const viewportWidth = document.documentElement.clientWidth;
    const viewportHeight = window.innerHeight;

    // Dropdown width: min(330px, viewport - 24px)
    const width = Math.min(CONFIG.dropdownWidth, viewportWidth - 24);

    // Position: extend left from bell's right edge, with viewport clamping
    let left = Math.max(
      12,
      Math.min(
        rect.right - width,
        document.documentElement.clientWidth - width - 12
      )
    );

    // If bell is near right edge, align right edge of dropdown with right edge of bell
    // but ensure left edge doesn't go past 12px
    if (rect.right > viewportWidth - 12) {
      left = Math.max(12, rect.left - (width - rect.width));
    }

    const top = rect.bottom + 8;

    // Calculate available height for content
    const availableHeight = Math.max(0, viewportHeight - top - 12);

    // Apply positioning to the dropdown container (notificationCenter)
    notificationCenter.style.position = 'fixed';
    notificationCenter.style.left = `${left}px`;
    notificationCenter.style.top = `${top}px`;
    notificationCenter.style.width = `${width}px`;
    notificationCenter.style.right = 'auto';
    notificationCenter.style.bottom = 'auto';
    notificationCenter.style.zIndex = '9999';
    notificationCenter.style.boxSizing = 'border-box';

    // Apply panel styles
    const p = notificationCenter.querySelector('.nc-panel');
    if (p) {
      p.style.position = 'relative';
      p.style.inset = 'auto';
      p.style.width = '100%';
      p.style.maxWidth = '100%';
      p.style.margin = '0';
      p.style.display = 'flex';
      p.style.flexDirection = 'column';
      p.style.maxHeight = `min(460px, ${Math.max(0, availableHeight)}px)`;
      p.style.overflow = 'hidden';
    }
  }

  // Bind events
  function bindEvents() {
    if (!notificationCenter) return;

    const markAllReadBtn = notificationCenter.querySelector('.nc-mark-all-read');
    const list = notificationCenter.querySelector('.nc-list');

    // Mark all read button
    markAllReadBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      markAllAsRead();
    });

    // Toggle dropdown on ANY bell click
    allBells.forEach(bellBtn => {
      bellBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        activeBell = bellBtn; // Track which bell was clicked
        toggleDropdown();
      });
    });

    // Notification item click (mark as read + navigate)
    list?.addEventListener('click', async (e) => {
      const item = e.target.closest('.nc-item-row');
      if (!item) return;

      const notificationId = parseInt(item.dataset.id, 10);
      const link = item.dataset.link;
      const markReadBtn = e.target.closest('.nc-mark-read-btn');

      // If mark-as-read button clicked, only mark as read
      if (markReadBtn) {
        e.preventDefault();
        e.stopPropagation();
        await markAsRead(notificationId, item);
        return;
      }

      // Mark as read if unread, then navigate
      if (!item.classList.contains('nc-read')) {
        await markAsRead(notificationId, item);
      }

      // Navigate if link exists
      if (link && link !== '#') {
        closeDropdown();
        window.location.href = link;
      }
    });

    // Click outside to close
    document.addEventListener('click', (e) => {
      if (isDropdownOpen && !notificationCenter.contains(e.target) && !Array.from(allBells).some(b => b.contains(e.target))) {
        closeDropdown();
      }
    });

    // Reposition on window resize
    resizeHandler = () => {
      if (isDropdownOpen) positionDropdown();
    };
    window.addEventListener('resize', resizeHandler);

    // Reposition on scroll (for sticky headers, etc.)
    scrollHandler = () => {
      if (isDropdownOpen) positionDropdown();
    };
    window.addEventListener('scroll', scrollHandler, { passive: true });

    // Visibility change - fetch immediately when tab becomes visible
    document.addEventListener('visibilitychange', () => {
      isTabVisible = !document.hidden;
      if (isTabVisible && isDropdownOpen) {
        fetchNotifications();
      }
      if (isTabVisible) {
        startPolling();
      } else {
        stopPolling();
      }
    });
  }

  function toggleDropdown() {
    if (!notificationCenter) return;

    const panel = notificationCenter.querySelector('.nc-panel');

    isDropdownOpen = !isDropdownOpen;

    if (isDropdownOpen) {
      notificationCenter.classList.remove('hidden');
      // Position before showing to avoid flash
      positionDropdown();
      activeBell?.setAttribute('aria-expanded', 'true');
      activeBell?.classList.add('bg-sky-50');

      // Fetch fresh data when opening
      fetchNotifications();
    } else {
      closeDropdown();
    }
  }

  function closeDropdown() {
    if (!notificationCenter) return;

    isDropdownOpen = false;
    notificationCenter.classList.add('hidden');
    allBells.forEach(b => {
      b.setAttribute('aria-expanded', 'false');
      b.classList.remove('bg-sky-50');
    });
    activeBell = null;
  }

  async function fetchNotifications() {
    if (!notificationCenter) return;

    const list = notificationCenter.querySelector('.nc-list');
    const loading = notificationCenter.querySelector('.nc-loading');
    const empty = notificationCenter.querySelector('.nc-empty');

    try {
      loading.classList.remove('hidden');
      empty.classList.add('hidden');

      const params = new URLSearchParams({
        type: 'all',
        limit: CONFIG.maxDropdownItems,
        _: Date.now(), // Cache bust
      });

      const response = await fetch(`${CONFIG.apiBase[currentRecipientType]}?${params}`, {
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
        },
        credentials: 'same-origin',
      });

      if (!response.ok) throw new Error('Failed to fetch');

      const data = await response.json();
      if (!data.success) throw new Error(data.message || 'Failed to fetch');

      notificationsCache = data.notifications || [];
      lastUnreadCount = data.unread_count || 0;

      renderNotifications();
      updateBadge(lastUnreadCount);

    } catch (error) {
      console.error('[NotificationCenter] Fetch error:', error);
      loading.classList.add('hidden');
      empty.classList.remove('hidden');
      empty.querySelector('p').textContent = 'Failed to load notifications.';
    }
  }

  function renderNotifications() {
    if (!notificationCenter) return;

    const list = notificationCenter.querySelector('.nc-list');
    const loading = notificationCenter.querySelector('.nc-loading');
    const empty = notificationCenter.querySelector('.nc-empty');

    loading.classList.add('hidden');

    if (!notificationsCache.length) {
      list.innerHTML = '';
      empty.classList.remove('hidden');
      return;
    }

    empty.classList.add('hidden');

    // Group notifications by category
    const categories = getCategories();
    const grouped = {};

    for (const n of notificationsCache) {
      const catKey = getCategoryForType(n.event_type);
      if (!grouped[catKey]) {
        grouped[catKey] = { unread: [], read: [] };
      }
      if (n.is_read == 1) {
        grouped[catKey].read.push(n);
      } else {
        grouped[catKey].unread.push(n);
      }
    }

    // Build HTML with category sections
    let html = '';
    let hasAny = false;

    for (const [catKey, catData] of Object.entries(grouped)) {
      const catConfig = categories[catKey];
      if (!catConfig) continue;

      const allNotifications = [...catData.unread, ...catData.read];
      if (!allNotifications.length) continue;

      hasAny = true;

      // Category header
      html += `
        <div class="nc-category-header px-3 py-2 flex items-center gap-2 border-b border-slate-100">
          <i class="fas ${catConfig.icon} ${catConfig.color} text-xs"></i>
          <span class="text-[11px] font-semibold uppercase tracking-wide ${catConfig.color}">${catConfig.label}</span>
        </div>
      `;

      // Notifications in this category (unread first, then read)
      for (const n of allNotifications) {
        html += createNotificationItem(n);
      }
    }

    if (!hasAny) {
      list.innerHTML = '';
      const empty = notificationCenter.querySelector('.nc-empty');
      empty.classList.remove('hidden');
      return;
    }

    list.innerHTML = html;
  }

  function createNotificationItem(n) {
    const style = CATEGORY_STYLES[n.event_type] || CATEGORY_STYLES.default;
    const catConfig = getCategoryConfig(n.event_type);
    const isRead = n.is_read == 1;
    const timeAgo = getRelativeTime(n.created_at);
    const link = n.link_url ? (n.link_url.startsWith('http') ? n.link_url : (currentRecipientType === 'admin' ? './' : '') + n.link_url.replace(/^\.\//, '')) : '#';

    return `
      <div class="nc-item-row ${isRead ? 'nc-read' : 'nc-unread'} group relative px-3 py-2.5 hover:bg-slate-50/50 transition-colors cursor-pointer ${style.leftBorder} ${isRead ? '' : style.bg}"
           data-id="${n.id}"
           data-link="${escapeHtml(link)}"
           role="menuitem"
           tabindex="0"
           aria-label="${escapeHtml(n.title)}">
        <div class="flex items-start gap-2.5">
          <div class="nc-icon flex-shrink-0 w-4 h-4 mt-0.5 ${style.color}">
            <i class="fas ${style.icon} text-xs"></i>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-start justify-between gap-1.5">
              <strong class="text-slate-900 text-[13px] font-semibold pr-2 leading-tight">${escapeHtml(n.title)}</strong>
              <span class="text-[10px] text-slate-400 whitespace-nowrap flex-shrink-0">${escapeHtml(timeAgo)}</span>
            </div>
            <p class="text-slate-600 text-[11px] mt-0.5 leading-snug line-clamp-2">${escapeHtml(n.message)}</p>
          </div>
          <div class="flex items-center gap-1.5 shrink-0">
            ${!isRead ? `
            <button type="button" class="nc-mark-read-btn p-1.5 rounded-lg text-slate-400 hover:text-sky-600 hover:bg-sky-50 transition-colors" aria-label="Mark as read" title="Mark as read">
              <i class="fas fa-check text-[11px]"></i>
            </button>
            ` : ''}
            ${!isRead ? '<span class="w-1.5 h-1.5 rounded-full bg-sky-600 flex-shrink-0" aria-label="Unread"></span>' : ''}
          </div>
        </div>
      </div>
    `;
  }

  function getRelativeTime(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now - date;
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'Just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    if (diffHours < 24) return `${diffHours}h ago`;
    if (diffDays === 1) return 'Yesterday';
    if (diffDays < 7) return `${diffDays}d ago`;
    return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  }

  function updateBadge(count) {
    // Update badge on ALL bell buttons
    allBells.forEach(bellBtn => {
      const badge = bellBtn.querySelector('span.absolute') || bellBtn.querySelector('.absolute');
      if (badge) {
        if (count > 0) {
          const display = count > 99 ? '99+' : count;
          badge.textContent = display;
          badge.classList.remove('hidden');
        } else {
          badge.classList.add('hidden');
        }
      }
    });

    // Also update dropdown badge
    const dropdownBadge = notificationCenter?.querySelector('.nc-unread-badge');
    if (dropdownBadge) {
      if (count > 0) {
        dropdownBadge.textContent = count > 99 ? '99+' : count;
        dropdownBadge.classList.remove('hidden');
      } else {
        dropdownBadge.classList.add('hidden');
      }
    }
    lastUnreadCount = count;
  }

  async function markAsRead(notificationId, itemEl) {
    try {
      const response = await fetch(CONFIG.apiBase[currentRecipientType], {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken,
        },
        body: new URLSearchParams({
          action: 'mark_read',
          notification_id: notificationId,
          csrf_token: csrfToken,
        }),
        credentials: 'same-origin',
      });

      const data = await response.json();
      if (data.success) {
        itemEl.classList.remove('nc-unread');
        itemEl.classList.add('nc-read');
        itemEl.classList.remove('bg-sky-50', 'bg-amber-50', 'bg-rose-50', 'bg-emerald-50', 'bg-purple-50', 'bg-blue-50', 'bg-slate-50');
        itemEl.style.borderLeftColor = '';
        const markReadBtn = itemEl.querySelector('.nc-mark-read-btn');
        markReadBtn?.remove();
        const dot = itemEl.querySelector('.bg-sky-600');
        dot?.remove();
        updateBadge(Math.max(0, lastUnreadCount - 1));
      }
    } catch (error) {
      console.error('[NotificationCenter] Mark read error:', error);
    }
  }

  async function markAllAsRead() {
    const markAllReadBtn = notificationCenter.querySelector('.nc-mark-all-read');
    if (!markAllReadBtn) return;

    markAllReadBtn.disabled = true;
    markAllReadBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Marking...';

    try {
      const response = await fetch(CONFIG.apiBase[currentRecipientType], {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken,
        },
        body: new URLSearchParams({
          action: 'mark_all_read',
          csrf_token: csrfToken,
        }),
        credentials: 'same-origin',
      });

      const data = await response.json();
      if (data.success) {
        notificationsCache.forEach(n => n.is_read = 1);
        renderNotifications();
        updateBadge(0);
      }
    } catch (error) {
      console.error('[NotificationCenter] Mark all read error:', error);
    } finally {
      markAllReadBtn.disabled = false;
      markAllReadBtn.innerHTML = '<i class="fas fa-check-double mr-1"></i> Mark all read';
    }
  }

  function startPolling() {
    if (isPolling) return;
    isPolling = true;

    pollTimer = setInterval(() => {
      if (isTabVisible && !isDropdownOpen) {
        fetchNotifications().catch(() => {}); // Silent fail for polling
      }
    }, CONFIG.pollInterval);

    console.log('[NotificationCenter] Polling started');
  }

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
    isPolling = false;
  }

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  // Cleanup on unload (optional, for good measure)
  window.addEventListener('beforeunload', () => {
    if (resizeHandler) window.removeEventListener('resize', resizeHandler);
    if (scrollHandler) window.removeEventListener('scroll', scrollHandler);
    if (pollTimer) clearInterval(pollTimer);
  });

  // Public API
  window.AcesdNotificationCenter = {
    init,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    updateBadge,
    startPolling,
    stopPolling,
  };

  // Auto-initialize on DOM ready
  function autoInit() {
    const bellBtn = document.querySelector('[data-notification-bell]');
    if (!bellBtn) return;

    const apiUrl = bellBtn.getAttribute('data-notification-api');
    const csrf = bellBtn.getAttribute('data-notification-csrf');
    const isInstitute = apiUrl?.includes('/institute/');

    if (apiUrl && csrf) {
      init({
        recipientType: isInstitute ? 'institute' : 'admin',
        recipientId: 0,
        apiBase: {
          admin: apiUrl,
          institute: apiUrl,
        },
        csrfToken: csrf,
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoInit);
  } else {
    autoInit();
  }
})();