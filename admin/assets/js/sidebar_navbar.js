if (!window.__acesdSidebarNavbarInit) {
window.__acesdSidebarNavbarInit = true;

// Profile dropdown toggle (Desktop & Mobile Topbar)
const profileWrap = document.getElementById("profileWrap");
const profileDropdown = document.getElementById("profileDropdown");
const mvProfileDropdown = document.getElementById("mvProfileDropdown");
const mvProfileBtn = document.getElementById("mvProfileBtn");

function closeMvProfile() {
  mvProfileDropdown?.classList.remove("is-open");
  mvProfileBtn?.setAttribute("aria-expanded", "false");
}

profileWrap?.addEventListener("click", (e) => {
  profileDropdown?.classList.toggle("open");
  closeMvProfile();
  e.stopPropagation();
});

mvProfileBtn?.addEventListener("click", (e) => {
  e.stopPropagation();
  const isOpen = mvProfileDropdown?.classList.toggle("is-open");
  mvProfileBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");
  profileDropdown?.classList.remove("open");
});

document.addEventListener("click", (e) => {
  profileDropdown?.classList.remove("open");
  if (mvProfileDropdown && !mvProfileDropdown.contains(e.target)) {
    closeMvProfile();
  }
});

// SIDEBAR TOGGLE (mobile drawer, bottom FAB, close button & collapse)
const sidebar = document.getElementById("sidebar"),
  overlay = document.getElementById("overlay"),
  menuBtn = document.getElementById("menuToggle"),
  bottomNavFab = document.getElementById("bottomNavFab"),
  sidebarCloseBtn = document.getElementById("sidebarCloseBtn");

let lastSidebarTrigger = null;

function closeSidebar(restoreFocus = false) {
  sidebar?.classList.remove("open");
  overlay?.classList.remove("active");
  document.body.classList.remove("mobile-sidebar-open");
  document.body.style.overflow = "";
  bottomNavFab?.classList.remove("is-open");
  bottomNavFab?.setAttribute("aria-expanded", "false");
  menuBtn?.setAttribute("aria-expanded", "false");
  if (restoreFocus && lastSidebarTrigger && typeof lastSidebarTrigger.focus === "function") {
    lastSidebarTrigger.focus();
    lastSidebarTrigger = null;
  }
}

function openSidebar(triggerEl = null) {
  lastSidebarTrigger = triggerEl || document.activeElement;
  closeMvProfile();
  sidebar?.classList.add("open");
  overlay?.classList.add("active");
  document.body.classList.add("mobile-sidebar-open");
  document.body.style.overflow = "hidden";
  bottomNavFab?.classList.add("is-open");
  bottomNavFab?.setAttribute("aria-expanded", "true");
  menuBtn?.setAttribute("aria-expanded", "true");
  if (sidebarCloseBtn && window.innerWidth <= 991.98) {
    setTimeout(() => sidebarCloseBtn.focus({ preventScroll: true }), 80);
  }
}

function toggleMobileSidebar(triggerEl) {
  if (sidebar?.classList.contains("open")) {
    closeSidebar(false);
  } else {
    openSidebar(triggerEl);
  }
}

menuBtn?.addEventListener("click", (e) => {
  e.stopPropagation();
  toggleMobileSidebar(menuBtn);
});

bottomNavFab?.addEventListener("click", (e) => {
  e.stopPropagation();
  toggleMobileSidebar(bottomNavFab);
});

sidebarCloseBtn?.addEventListener("click", () => closeSidebar(true));
overlay?.addEventListener("click", () => closeSidebar(true));

document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") {
    closeMvProfile();
    profileDropdown?.classList.remove("open");
    if (sidebar?.classList.contains("open")) {
      closeSidebar(true);
    }
  }
});

window.addEventListener("resize", () => {
  if (window.innerWidth > 991.98) closeSidebar(false);
});

// Auto-open dropdown and set active nav item based on current module path & query
function resolveActiveNav() {
  const path = window.location.pathname.replace(/\\/g, '/').toLowerCase();
  const params = new URLSearchParams(window.location.search);

  if (path.includes('/frontend/company_details.php')) return { group: 'frontend', navId: 'navCompany' };
  if (path.includes('/frontend/hero_section.php'))    return { group: 'frontend', navId: 'navHero' };
  if (path.includes('/newsletter/'))                  return { group: 'frontend', navId: 'navNewsletter' };

  if (path.includes('/course-content/'))               return { group: 'course', navId: 'navLmsContent' };
  if (path.includes('/categories/'))                   return { group: 'course', navId: 'navCategories' };
  if (path.includes('/courses/add.php'))              return { group: 'course', navId: 'navAddCourse' };
  if (path.includes('/courses/roadmap.php'))          return { group: 'course', navId: 'navCourseRoadmap' };
  if (path.includes('/courses/'))                     return { group: 'course', navId: 'navCourses' };

  if (path.includes('/centres/applications.php'))     return { group: 'centre', navId: 'navCentreApplications' };
  if (path.includes('/centres/accounts.php'))         return { group: 'centre', navId: 'navInstituteAccounts' };
  if (path.includes('/centres/details.php'))          return { group: 'centre', navId: 'navCentresAuth' };
  if (path.includes('/centres/add.php'))              return { group: 'centre', navId: 'navAddCentre' };
  if (path.includes('/centres/edit.php'))             return { group: 'centre', navId: 'navCentresAll' };
  if (path.includes('/centres/form.php'))             return { group: 'centre', navId: params.get('id') ? 'navCentresAll' : 'navAddCentre' };
  if (path.includes('/centres/')) {
    const t = params.get('type') || '';
    if (t === 'enrollment_office') return { group: 'centre', navId: 'navCentresOffices' };
    if (t === 'authorised_centre') return { group: 'centre', navId: 'navCentresAuth' };
    return { group: 'centre', navId: 'navCentresAll' };
  }

  if (path.includes('/certificates/fees.php'))        return { group: 'certMgmt', navId: 'navCertFees' };
  if (path.includes('/certificates/requests.php')) {
    const f = params.get('filter') || '';
    const s = params.get('status') || '';
    if (f === 'payment_pending') return { group: 'certMgmt', navId: 'navCertPaymentPending' };
    if (s === 'under_review') return { group: 'certMgmt', navId: 'navCertUnderReview' };
    if (s === 'approved') return { group: 'certMgmt', navId: 'navCertApproved' };
    if (s === 'rejected') return { group: 'certMgmt', navId: 'navCertRejected' };
    if (s === 'correction_required') return { group: 'certMgmt', navId: 'navCertCorrection' };
    return { group: 'certMgmt', navId: 'navCertRequests' };
  }
  if (path.includes('/certificates/'))                return { group: 'certMgmt', navId: 'navCertIssued' };

  if (path.includes('/institute-payments/')) {
    const st = params.get('status') || '';
    const vw = params.get('view') || '';
    if (st === 'pending') return { group: 'instPay', navId: 'navInstPayPending' };
    if (st === 'verified') return { group: 'instPay', navId: 'navInstPayVerified' };
    if (st === 'rejected') return { group: 'instPay', navId: 'navInstPayRejected' };
    if (vw === 'outstanding') return { group: 'instPay', navId: 'navInstPayOutstanding' };
    if (vw === 'receipts') return { group: 'instPay', navId: 'navInstPayReceipts' };
    if (vw === 'history') return { group: 'instPay', navId: 'navInstPayHistory' };
    return { group: 'instPay', navId: 'navInstPayOverview' };
  }

  if (path.includes('/student-accounts/'))            return { group: 'student', navId: 'navStudentAccounts' };
  if (path.includes('/enrollments/'))                 return { group: 'student', navId: 'navEnrollments' };
  if (path.includes('/progress/'))                    return { group: 'student', navId: 'navProgress' };
  if (path.includes('/students/add.php'))             return { group: 'student', navId: 'navAddStudent' };
  if (path.includes('/students/inquiries.php'))       return { group: 'student', navId: 'navInquiries' };
  if (path.includes('/students/rejected.php'))        return { group: 'student', navId: 'navRejectedStudents' };
  if (path.includes('/students/'))                    return { group: 'student', navId: 'navStudents' };

  if (path.includes('/orders/'))                      return { group: 'commerce', navId: 'navOrders' };
  if (path.includes('/payments/sandbox.php'))         return { group: 'commerce', navId: 'navSandbox' };
  if (path.includes('/payments/'))                    return { group: 'commerce', navId: 'navPayments' };
  if (path.includes('/reports/'))                     return { group: null, navId: 'navReports' };
  if (path.includes('/notifications/'))               return { group: null, navId: 'navNotifications' };
  if (path.includes('/settings/activity_logs.php'))   return { group: 'settings', navId: 'navActivityLogs' };
  if (path.includes('/settings/'))                    return { group: 'settings', navId: 'navSettings' };

  if (path.endsWith('/admin/index.php') || path.endsWith('/admin/')) {
    return { group: null, navId: 'navDashboard' };
  }
  return null;
}

const isInstitutePortal = !!document.getElementById('instNavDashboard') || window.location.pathname.replace(/\\/g, '/').toLowerCase().includes('/institute/');
const activeEntry = isInstitutePortal ? null : resolveActiveNav();
if (activeEntry) {
  if (activeEntry.group) {
    document.getElementById(activeEntry.group + 'Toggle')?.classList.add('open');
    document.getElementById(activeEntry.group + 'Submenu')?.classList.add('open');
  }
  document.getElementById(activeEntry.navId)?.classList.add('active');
}

// Submenu toggle helper (Main Admin only; Institute Portal binds its own 4 submenu toggles)
const allToggles  = ['frontendToggle', 'courseToggle', 'centreToggle', 'certMgmtToggle', 'instPayToggle', 'studentToggle', 'commerceToggle', 'settingsToggle'];
const allSubmenus = ['frontendSubmenu', 'courseSubmenu', 'centreSubmenu', 'certMgmtSubmenu', 'instPaySubmenu', 'studentSubmenu', 'commerceSubmenu', 'settingsSubmenu'];

function getActiveToggleId() {
  return activeEntry?.group ? activeEntry.group + 'Toggle' : null;
}

function initSubmenu(toggleId, submenuId) {
  const toggle = document.getElementById(toggleId);
  const submenu = document.getElementById(submenuId);
  toggle?.addEventListener('click', (e) => {
    e.stopPropagation();
    const isOpen = toggle.classList.contains('open');
    const activeToggleId = getActiveToggleId();
    allToggles.forEach(id => {
      if (id !== activeToggleId) document.getElementById(id)?.classList.remove('open');
    });
    allSubmenus.forEach(id => {
      const matchingToggle = id.replace('Submenu', 'Toggle');
      if (matchingToggle !== activeToggleId) document.getElementById(id)?.classList.remove('open');
    });
    if (!isOpen) {
      toggle.classList.add('open');
      submenu?.classList.add('open');
    } else {
      toggle.classList.remove('open');
      submenu?.classList.remove('open');
    }
  });
}
if (!isInstitutePortal) {
  initSubmenu('frontendToggle', 'frontendSubmenu');
  initSubmenu('courseToggle', 'courseSubmenu');
  initSubmenu('centreToggle', 'centreSubmenu');
  initSubmenu('certMgmtToggle', 'certMgmtSubmenu');
  initSubmenu('instPayToggle', 'instPaySubmenu');
  initSubmenu('studentToggle', 'studentSubmenu');
  initSubmenu('commerceToggle', 'commerceSubmenu');
  initSubmenu('settingsToggle', 'settingsSubmenu');
}

// Desktop sidebar collapse (icon-only)
const collapseBtn = document.getElementById("sidebarCollapseBtn");
const mainContent = document.querySelector(".main-content");
const navbar = document.querySelector(".luxury-navbar");
collapseBtn?.addEventListener("click", () => {
  sidebar?.classList.toggle("collapsed");
  mainContent?.classList.toggle("collapsed-sidebar");
  const isCollapsed = sidebar?.classList.contains("collapsed");
  if (navbar) {
    if (isCollapsed) {
      navbar.style.left = "calc(72px + 1rem)";
      navbar.classList.add("sidebar-collapsed");
    } else {
      navbar.style.left = window.innerWidth <= 1200 ? "calc(260px + 1rem)" : "calc(290px + 1rem)";
      navbar.classList.remove("sidebar-collapsed");
    }
  }
});
window.addEventListener("resize", () => {
  if (!sidebar || !navbar || sidebar.classList.contains("collapsed")) return;
  if (window.innerWidth <= 992) { navbar.style.left = "1rem"; }
  else if (window.innerWidth <= 1200) { navbar.style.left = "calc(260px + 1rem)"; }
  else { navbar.style.left = "calc(290px + 1rem)"; }
});

} // end __acesdSidebarNavbarInit guard

/* ============================================================
   SHARED ADMIN UI UTILITIES
   ============================================================ */

/** Show a floating toast notification (reusable across all Admin pages). */
function adminShowToast(type, msg, durationMs = 3000) {
  let container = document.getElementById('toastContainer');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toastContainer';
    container.className = 'toast-container';
    document.body.appendChild(container);
  }
  const normalizedType = type === 'success' ? 'success' : 'error';
  const isSuccess = normalizedType === 'success';
  const toast = document.createElement('div');
  toast.className = `toast toast-${normalizedType}`;
  toast.innerHTML = `
    <div class="toast-bar"></div>
    <div class="toast-icon"><i class="fas ${isSuccess ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i></div>
    <div class="toast-body">
      <div class="toast-title">${isSuccess ? 'Success' : 'Error'}</div>
      <div class="toast-msg"></div>
    </div>
    <button type="button" class="toast-close"><i class="fas fa-times"></i></button>
    <div class="toast-progress"><div class="toast-progress-inner"></div></div>`;
  toast.querySelector('.toast-msg').textContent = msg;
  toast.querySelector('.toast-close').addEventListener('click', () => adminDismissToast(toast));
  container.appendChild(toast);
  requestAnimationFrame(() => requestAnimationFrame(() => toast.classList.add('show')));
  setTimeout(() => adminDismissToast(toast), durationMs);
}

function adminDismissToast(toast) {
  if (!toast || toast.dataset.dismissed === '1') return;
  toast.dataset.dismissed = '1';
  toast.classList.remove('show');
  toast.classList.add('hide');
  setTimeout(() => toast.remove(), 450);
}

/** Shared AJAX binary status toggle handler for Courses, Centres, etc. */
function adminToggleStatus(cfg) {
  const { url, id, checkbox, labelId, activeText = 'Active', inactiveText = 'Inactive', csrfToken } = cfg;
  const status = checkbox.checked ? 1 : 0;
  const lbl = document.getElementById(labelId);
  checkbox.disabled = true;

  const body = new URLSearchParams({
    id: String(id),
    status: String(status),
    csrf_token: csrfToken || ''
  });

  fetch(url, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Requested-With': 'XMLHttpRequest'
    },
    body: body.toString()
  })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        if (lbl) {
          lbl.textContent = status ? activeText : inactiveText;
          lbl.className = 'text-xs font-bold ' + (status ? 'text-emerald-600' : 'text-slate-500');
        }
      } else {
        checkbox.checked = !checkbox.checked;
        adminShowToast('error', data.message || 'Status update failed.');
      }
    })
    .catch(() => {
      checkbox.checked = !checkbox.checked;
      adminShowToast('error', 'Network error updating status.');
    })
    .finally(() => {
      checkbox.disabled = false;
    });
}

/** Shared floating portal positioning & closing for Students and Certificates tables. */
function adminPositionPortal(portal, trigger) {
  if (!portal || !trigger) return;
  const wasOpen = portal.classList.contains('open');
  if (!wasOpen) {
    portal.style.top = '-9999px';
    portal.style.left = '-9999px';
    portal.style.display = 'block';
  }
  const r  = trigger.getBoundingClientRect();
  const pw = portal.offsetWidth || 240;
  const ph = portal.offsetHeight || 200;
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  let top  = r.bottom + 6;
  let left = r.left;
  if (left + pw > vw - 8) left = vw - pw - 8;
  if (top  + ph > vh - 8) top  = r.top - ph - 6;
  if (left < 8) left = 8;
  portal.style.top  = top  + 'px';
  portal.style.left = left + 'px';
  if (!wasOpen) portal.style.display = '';
}

function adminCloseAllPortals(ids = ['coursePortal', 'actionPortal']) {
  ids.forEach(id => document.getElementById(id)?.classList.remove('open'));
}

/** Live character counter helper. */
function adminInitCharCounter(inputId, counterId, maxLen = 500) {
  const input = document.getElementById(inputId);
  const counter = document.getElementById(counterId);
  if (!input || !counter) return;
  const update = () => {
    const len = input.value.length;
    counter.textContent = `${len} / ${maxLen}`;
    counter.className = len >= Math.max(0, maxLen - 20) ? 'text-xs font-bold text-amber-600' : 'text-xs font-semibold text-slate-500';
  };
  input.addEventListener('input', update);
  update();
}

/** File-select-only image preview with JPG/PNG/WebP & 2MB size guard. */
function adminInitCourseThumbPreview(inputId, wrapId, imgId, errId, maxBytes = 2 * 1024 * 1024, extra = {}) {
  if (window.AcesdImagePreview) {
    return window.AcesdImagePreview.initSingle(Object.assign({
      input: '#' + inputId,
      previewContainer: '#' + wrapId,
      previewImg: '#' + imgId,
      errorEl: '#' + errId,
      allowedExtensions: ['jpg', 'jpeg', 'png', 'webp'],
      allowedMimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
      formatLabel: 'JPG, JPEG, PNG, WebP',
      maxBytes: maxBytes
    }, extra));
  }
  return null;
}

/** Reusable repeater for dynamic input rows (e.g. course includes[]). */
function adminInitDynamicInputList(containerId, addBtnId, removeBtnClass, rowClass, inputName, placeholder = '') {
  const container = document.getElementById(containerId);
  if (!container) return;
  container.addEventListener('click', (e) => {
    if (e.target.closest('#' + addBtnId)) {
      const div = document.createElement('div');
      div.className = 'input-group mb-2 ' + rowClass;
      const inp = document.createElement('input');
      inp.type = 'text';
      inp.name = inputName;
      inp.className = 'form-control';
      inp.placeholder = placeholder;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-outline-danger ' + removeBtnClass;
      btn.innerHTML = '<i class="fas fa-times"></i>';
      div.appendChild(inp);
      div.appendChild(btn);
      container.appendChild(div);
    } else if (e.target.closest('.' + removeBtnClass)) {
      e.target.closest('.' + rowClass)?.remove();
    }
  });
}

