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

  if (path.includes('/frontend/company_details.php')) return { group: 'frontend', navId: 'navCompany' };
  if (path.includes('/frontend/hero_section.php'))    return { group: 'frontend', navId: 'navHero' };
  if (path.includes('/newsletter/'))                  return { group: 'frontend', navId: 'navNewsletter' };

  if (path.includes('/categories/'))                  return { group: 'course', navId: 'navCategories' };
  if (path.includes('/courses/'))                     return { group: 'course', navId: 'navCourses' };

  if (path.includes('/centres/applications.php') || path.includes('/centres/view_application.php')) {
    return { group: 'centre', navId: 'navCentreApplications' };
  }
  if (path.includes('/centres/'))                     return { group: 'centre', navId: 'navCentresAuth' };

  if (path.includes('/certificates/fees.php'))        return { group: 'finance', navId: 'navCertFees' };
  if (path.includes('/institute-payments/'))          return { group: 'finance', navId: 'navInstPayOverview' };

  if (path.includes('/certificates/number-settings.php')) return { group: 'certMgmt', navId: 'navCertNumberSettings' };
  if (path.includes('/certificates/signature.php'))       return { group: 'certMgmt', navId: 'navCertSignature' };
  if (path.includes('/certificates/template.php'))        return { group: 'certMgmt', navId: 'navCertTemplate' };
  if (path.includes('/certificates/requests.php') || path.includes('/certificates/request_view.php') || path.includes('/certificates/verify_payment.php') || path.includes('/certificates/verify_student.php') || path.includes('/certificates/generate.php'))    return { group: 'certMgmt', navId: 'navCertRequests' };
  if (path.includes('/certificates/'))                return { group: 'certMgmt', navId: 'navCertIssued' };

  if (path.includes('/students/inquiries.php'))       return { group: 'student', navId: 'navInquiries' };
  if (path.includes('/students/'))                    return { group: 'student', navId: 'navStudents' };

  if (path.includes('/reports/'))                     return { group: null, navId: 'navReports' };
  if (path.includes('/notifications/'))               return { group: 'settings', navId: 'navNotifications' };
  if (path.includes('/settings/account-management.php')) return { group: 'settings', navId: 'navAccountMgmt' };
  if (path.includes('/settings/delete-permissions.php')) return { group: 'settings', navId: 'navDeletePerms' };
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

// Submenu toggle helper (Main Admin only)
const allToggles  = ['centreToggle', 'studentToggle', 'courseToggle', 'certMgmtToggle', 'financeToggle', 'frontendToggle', 'settingsToggle'];
const allSubmenus = ['centreSubmenu', 'studentSubmenu', 'courseSubmenu', 'certMgmtSubmenu', 'financeSubmenu', 'frontendSubmenu', 'settingsSubmenu'];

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
  initSubmenu('centreToggle', 'centreSubmenu');
  initSubmenu('studentToggle', 'studentSubmenu');
  initSubmenu('courseToggle', 'courseSubmenu');
  initSubmenu('certMgmtToggle', 'certMgmtSubmenu');
  initSubmenu('financeToggle', 'financeSubmenu');
  initSubmenu('frontendToggle', 'frontendSubmenu');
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

/** Shared AJAX binary status toggle handler for Courses, Categories, Centres, etc.
 *  Updates row label(s), peer desktop/mobile toggle checkboxes, top KPI cards, and mobile filter pills without reloading.
 */
function adminUpdateKpiCounts(kpiCounts, pillCounts) {
  if (kpiCounts && typeof kpiCounts === 'object') {
    Object.keys(kpiCounts).forEach(key => {
      const val = Number(kpiCounts[key]);
      if (!Number.isFinite(val)) return;
      const formatted = val.toLocaleString('en-IN');
      document.querySelectorAll(`[data-kpi="${key}"]`).forEach(el => {
        if (el.textContent.trim() === formatted) return;
        el.textContent = formatted;
        el.style.transition = 'transform 180ms ease, color 180ms ease';
        el.style.transform = 'scale(1.12)';
        setTimeout(() => { el.style.transform = ''; }, 200);
      });
    });
  }
  if (pillCounts && typeof pillCounts === 'object') {
    Object.keys(pillCounts).forEach(filterKey => {
      const map = pillCounts[filterKey];
      if (!map || typeof map !== 'object') return;
      Object.keys(map).forEach(filterVal => {
        const val = Number(map[filterVal]);
        if (!Number.isFinite(val)) return;
        const formatted = val.toLocaleString('en-IN');
        document.querySelectorAll(`.mv-pill[data-filter-key="${filterKey}"][data-filter-val="${filterVal}"] .mv-pill-cnt`).forEach(el => {
          el.textContent = formatted;
        });
      });
    });
  }
}

function adminToggleStatus(cfg) {
  const { url, id, checkbox, labelId, activeText = 'Active', inactiveText = 'Inactive', csrfToken } = cfg;
  const status = checkbox.checked ? 1 : 0;
  const lbl = document.getElementById(labelId);
  const toggleKey = checkbox.getAttribute('data-toggle-key');
  const peerCheckboxes = toggleKey
    ? Array.from(document.querySelectorAll(`input[type="checkbox"][data-toggle-key="${toggleKey}"]`))
    : [checkbox];
  const peerLabels = toggleKey
    ? Array.from(document.querySelectorAll(`[data-toggle-label="${toggleKey}"]`))
    : (lbl ? [lbl] : []);

  peerCheckboxes.forEach(cb => { cb.disabled = true; });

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
    .then(res => {
      if (res && res.success) {
        const isActive = Boolean(status);
        peerCheckboxes.forEach(cb => { cb.checked = isActive; });
        peerLabels.forEach(el => {
          el.textContent = isActive ? activeText : inactiveText;
          el.className = 'text-[11px] font-bold ' + (isActive ? 'text-emerald-600' : 'text-slate-500');
        });
        const payload = (res.data && typeof res.data === 'object') ? res.data : res;
        adminUpdateKpiCounts(payload.kpi_counts || res.kpi_counts, payload.pill_counts || res.pill_counts);
      } else {
        peerCheckboxes.forEach(cb => { cb.checked = !status; });
        adminShowToast('error', (res && res.message) || 'Status update failed.');
      }
    })
    .catch(() => {
      peerCheckboxes.forEach(cb => { cb.checked = !status; });
      adminShowToast('error', 'Network error updating status.');
    })
    .finally(() => {
      peerCheckboxes.forEach(cb => { cb.disabled = false; });
    });
}

/* ============================================================
   SLEEK NON-BLOCKING TOP PAGE LOADING BAR
   Smooth feedback for navigation & AJAX actions; never blocks UI
   ============================================================ */
(function () {
  if (window.AcesdPageLoader) return;
  let wrap = null;
  let bar = null;
  let timer = null;
  let safetyTimer = null;
  let progress = 0;

  function ensureDom() {
    if (wrap && bar) return;
    wrap = document.createElement('div');
    wrap.className = 'acesd-top-loader';
    wrap.setAttribute('aria-hidden', 'true');
    bar = document.createElement('div');
    bar.className = 'acesd-top-loader-bar';
    wrap.appendChild(bar);
    document.body.appendChild(wrap);
  }

  function setProgress(val) {
    ensureDom();
    progress = Math.max(0, Math.min(1, val));
    bar.style.transform = `scaleX(${progress})`;
  }

  function start() {
    ensureDom();
    clearInterval(timer);
    clearTimeout(safetyTimer);
    wrap.classList.add('is-active');
    setProgress(0.14);
    timer = setInterval(() => {
      if (progress < 0.88) {
        setProgress(progress + Math.max(0.02, (0.9 - progress) * 0.14));
      }
    }, 220);
    // Safety auto-finish so loader can never get stuck
    safetyTimer = setTimeout(done, 12000);
  }

  function done() {
    if (!wrap || !bar) return;
    clearInterval(timer);
    clearTimeout(safetyTimer);
    setProgress(1);
    setTimeout(() => {
      wrap.classList.remove('is-active');
      setTimeout(() => setProgress(0), 200);
    }, 180);
  }

  window.AcesdPageLoader = { start, done };

  // Start gracefully on internal full-page navigation clicks
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const link = e.target.closest('a[href]');
    if (!link) return;
    if (link.target && link.target !== '_self') return;
    if (link.hasAttribute('download')) return;
    const raw = (link.getAttribute('href') || '').trim();
    if (!raw || raw === '#' || raw.startsWith('#') || raw.startsWith('javascript:') || raw.startsWith('mailto:') || raw.startsWith('tel:')) return;
    try {
      const dest = new URL(link.href, window.location.href);
      if (dest.origin !== window.location.origin) return;
      if (dest.pathname === window.location.pathname && dest.search === window.location.search) return;
      start();
    } catch {}
  });

  // Always reset cleanly on bfcache restore / page load / AJAX completion
  window.addEventListener('pageshow', done);
  document.addEventListener('acesd:listing-updated', done);
})();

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

