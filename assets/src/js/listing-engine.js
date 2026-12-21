/**
 * ACESD Unified Listing Engine & Floating Action Menu Portal
 * Reproduces Tours & Travels interactive table UX, AJAX filtering, KPI/pill sync, and body-portaled dropdowns.
 */
(function () {
  'use strict';

  /* =========================================================================
     1. Floating Action Menu Portal (Desktop Tables + Mobile Inline Actions)
     ========================================================================= */
  const OfficeActionMenu = (function () {
    let currentPortal = null;
    let currentOpenMenu = null;
    let currentOpenWrap = null;
    let isPinnedByClick = false;
    let lastTriggerBtn = null;

    function isInsideMobileCard(el) {
      return Boolean(
        el &&
          el.closest('.cards-grid, .mv-cards-container, .mv-card-actions, .mv-booking-card-wrapper')
      );
    }

    function getMenuFromToggle(toggleBtn) {
      if (!toggleBtn) return null;
      if (currentPortal && currentPortal.toggleBtn === toggleBtn && currentPortal.menu) {
        return currentPortal.menu;
      }
      const wrap = toggleBtn.closest('.action-dropdown-wrap');
      if (wrap) {
        return wrap.querySelector('.action-dropdown-menu');
      }
      if (toggleBtn.nextElementSibling && toggleBtn.nextElementSibling.matches('.action-dropdown-menu')) {
        return toggleBtn.nextElementSibling;
      }
      return null;
    }

    function positionMenu(toggleBtn, menu) {
      if (!toggleBtn || !menu || !toggleBtn.isConnected) return;
      menu.classList.remove('drop-up', 'drop-left');

      const toggleRect = toggleBtn.getBoundingClientRect();
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const padding = 8;
      const gap = 5;

      let bottomNavHeight = 0;
      if (vw < 992) {
        const bNav = document.querySelector('#acesdBottomNav, .notched-bottom-nav');
        if (bNav && bNav.offsetHeight > 0) {
          bottomNavHeight = bNav.offsetHeight;
        }
      }
      const effectiveVh = vh - bottomNavHeight;

      const menuW = menu.offsetWidth || 180;
      const menuH = menu.offsetHeight || 120;

      const spaceBelow = effectiveVh - toggleRect.bottom - gap - padding;
      const spaceAbove = toggleRect.top - gap - padding;

      let top;
      if (spaceBelow >= menuH || spaceBelow >= spaceAbove) {
        top = toggleRect.bottom + gap;
      } else {
        top = toggleRect.top - gap - menuH;
        menu.classList.add('drop-up');
      }

      let left = toggleRect.right - menuW;
      if (left < padding) {
        left = Math.max(padding, toggleRect.left);
        menu.classList.add('drop-left');
      }

      top = Math.max(padding, Math.min(top, effectiveVh - menuH - padding));
      left = Math.max(padding, Math.min(left, vw - menuW - padding));

      menu.style.position = 'fixed';
      menu.style.left = Math.round(left) + 'px';
      menu.style.top = Math.round(top) + 'px';
      menu.style.right = 'auto';
      menu.style.bottom = 'auto';
      menu.style.zIndex = '99999';
      menu.style.margin = '0';
    }

    function closeAllMenus(restoreFocus = false) {
      if (currentPortal) {
        const { menu, placeholder, originalParent, originalStyle } = currentPortal;
        if (placeholder && placeholder.parentNode) {
          placeholder.parentNode.insertBefore(menu, placeholder);
          placeholder.remove();
        } else if (originalParent && originalParent.isConnected) {
          originalParent.appendChild(menu);
        } else if (menu.parentNode === document.body) {
          menu.remove();
        }
        menu.removeAttribute('data-office-portal');
        if (originalStyle === null) {
          menu.removeAttribute('style');
        } else {
          menu.setAttribute('style', originalStyle);
        }
        menu.classList.remove('is-open', 'open', 'drop-up', 'drop-left');
        currentPortal = null;
      }

      document
        .querySelectorAll('.action-dropdown-wrap.is-open, .mv-card-actions.is-open')
        .forEach((w) => w.classList.remove('is-open'));
      document
        .querySelectorAll('.action-dropdown-menu.is-open, .action-dropdown-menu.open')
        .forEach((m) => m.classList.remove('is-open', 'open', 'drop-up', 'drop-left'));
      document
        .querySelectorAll('.action-toggle-btn[aria-expanded="true"]')
        .forEach((b) => b.setAttribute('aria-expanded', 'false'));

      if (restoreFocus && lastTriggerBtn && lastTriggerBtn.isConnected) {
        lastTriggerBtn.focus();
      }
      currentOpenMenu = null;
      currentOpenWrap = null;
      isPinnedByClick = false;
      lastTriggerBtn = null;
    }

    function openMenu(toggleBtn, pinned = true) {
      if (!toggleBtn || !toggleBtn.isConnected) return;
      const menu = getMenuFromToggle(toggleBtn);
      if (!menu) return;
      const wrap = toggleBtn.closest('.action-dropdown-wrap');

      if (currentOpenMenu && currentOpenMenu !== menu) {
        closeAllMenus(false);
      }

      if (!currentPortal || currentPortal.menu !== menu) {
        const placeholder = document.createComment('office-action-portal-placeholder');
        const originalParent = menu.parentNode;
        originalParent.insertBefore(placeholder, menu);
        currentPortal = {
          toggleBtn,
          menu,
          wrap,
          placeholder,
          originalParent,
          originalStyle: menu.getAttribute('style'),
        };
        document.body.appendChild(menu);
      }

      menu.setAttribute('data-office-portal', 'true');
      if (wrap) wrap.classList.add('is-open');
      menu.classList.add('is-open', 'open');
      toggleBtn.setAttribute('aria-expanded', 'true');

      currentOpenMenu = menu;
      currentOpenWrap = wrap;
      lastTriggerBtn = toggleBtn;
      isPinnedByClick = Boolean(pinned);

      positionMenu(toggleBtn, menu);
    }

    function handleToggleClick(btn, e) {
      if (e) {
        e.preventDefault();
        e.stopPropagation();
      }

      const menu = getMenuFromToggle(btn);
      if (!menu) return;
      const isCurrentlyOpen = currentOpenMenu === menu && menu.classList.contains('is-open');
      if (isCurrentlyOpen && isPinnedByClick) {
        closeAllMenus(false);
      } else {
        openMenu(btn, true);
      }
    }

    document.addEventListener(
      'click',
      function (e) {
        const toggleBtn = e.target.closest('.action-toggle-btn');
        if (toggleBtn) {
          handleToggleClick(toggleBtn, e);
          return;
        }

        const menuItem = e.target.closest('.action-dropdown-menu .action-dropdown-item');
        if (menuItem) {
          setTimeout(() => closeAllMenus(false), 80);
          return;
        }

        const insideMenu = currentOpenMenu && (e.target === currentOpenMenu || currentOpenMenu.contains(e.target));
        const insideWrap = currentOpenWrap && (e.target === currentOpenWrap || currentOpenWrap.contains(e.target));
        if (!insideMenu && !insideWrap) {
          closeAllMenus(false);
        }
      },
      true
    );

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && currentOpenMenu) {
        closeAllMenus(true);
      }
    });

    window.addEventListener(
      'scroll',
      function () {
        if (currentOpenMenu && currentPortal && currentPortal.toggleBtn) {
          if (!currentPortal.toggleBtn.isConnected) {
            closeAllMenus(false);
            return;
          }
          positionMenu(currentPortal.toggleBtn, currentOpenMenu);
        }
      },
      { passive: true }
    );

    window.addEventListener(
      'resize',
      function () {
        if (currentOpenMenu) closeAllMenus(false);
      },
      { passive: true }
    );

    const api = {
      open: openMenu,
      closeAll: closeAllMenus,
      toggle: handleToggleClick,
    };
    window.OfficeActionMenu = api;
    window.toggleActions = handleToggleClick;
    window.toggleCardActions = handleToggleClick;
    window.closeAllActionMenus = closeAllMenus;
    return api;
  })();

  /* =========================================================================
     2. Mobile Filter Drawer Toggle
     ========================================================================= */
  window.toggleMobileFilter = function () {
    const panel = document.getElementById('mvFilterPanel');
    const btn = document.getElementById('mvFilterToggleBtn');
    if (!panel) return;
    const isHidden = panel.style.display === 'none' || panel.style.display === '';
    panel.style.display = isHidden ? 'block' : 'none';
    if (btn) {
      btn.classList.toggle('active', isHidden);
      btn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
    }
  };

  /* Global Advanced Filters Drawer initializer (works on both AJAX and GET listing forms) */
  function initAdvancedFilterPanels() {
    const advPanel = document.getElementById('advFilterPanel');
    const advToggle = document.getElementById('advFilterToggleBtn');
    if (!advPanel || !advToggle || advToggle.dataset.advBound === '1') return;
    advToggle.dataset.advBound = '1';

    const syncAdvBadge = () => {
      let activeAdv = 0;
      advPanel.querySelectorAll('select[name], input[name]').forEach((el) => {
        const defAttr = el.getAttribute('data-default');
        const def = defAttr !== null
          ? defAttr
          : el.tagName === 'SELECT'
            ? (el.querySelector('option[value="all"]') ? 'all' : (el.querySelector('option[value="0"]') ? '0' : ''))
            : '';
        if (String(el.value || '') !== String(def) && String(el.value || '') !== '') {
          activeAdv++;
        }
      });
      advToggle.classList.toggle('has-active', activeAdv > 0);
      let badge = advToggle.querySelector('.fbc-adv-badge');
      if (activeAdv > 0) {
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'fbc-adv-badge';
          advToggle.appendChild(badge);
        }
        badge.textContent = String(activeAdv);
      } else if (badge) {
        badge.remove();
      }
      return activeAdv;
    };

    if (syncAdvBadge() > 0) {
      advPanel.classList.add('is-open');
      advToggle.setAttribute('aria-expanded', 'true');
    }
    advToggle.addEventListener('click', () => {
      const isOpen = advPanel.classList.toggle('is-open');
      advToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
    advPanel.querySelectorAll('select[name], input[name]').forEach((el) => {
      el.addEventListener('change', syncAdvBadge);
      el.addEventListener('input', syncAdvBadge);
    });
    document.addEventListener('acesd:filters-reset', syncAdvBadge);
    document.addEventListener('acesd:listing-updated', syncAdvBadge);
  }
  document.addEventListener('DOMContentLoaded', initAdvancedFilterPanels);

  /* =========================================================================
     3. Unified AJAX Listing Engine (Tours & Travels Architecture)
     ========================================================================= */
  function initAcesdListingEngine() {
    const root = document.querySelector('.bookings-page-view[data-listing-ajax="true"]');
    if (!root) return;

    const baseUrl = root.getAttribute('data-base-url') || window.location.pathname;
    const resetUrl = root.getAttribute('data-reset-url') || baseUrl;
    const defaultStatus = root.getAttribute('data-default-status') ?? '';
    const defaultLimit = root.getAttribute('data-default-limit') || '25';
    const filterForm = document.getElementById('listingFilterForm');
    const mvForm = document.getElementById('mvSearchForm');
    const mvPanelForm = document.getElementById('mvFilterPanel');
    let abortCtrl = null;
    let searchTimer = null;

    function buildQueryParams(pageNum = 1) {
      const params = new URLSearchParams();
      if (filterForm) {
        const fd = new FormData(filterForm);
        for (const [key, rawVal] of fd.entries()) {
          const val = String(rawVal).trim();
          if (val !== '') {
            params.set(key, val);
          }
        }
      }
      // Sync mobile search if desktop search is absent or mobile triggered
      const dSearch = filterForm?.querySelector('input[name="search"]');
      const mSearch = document.getElementById('mvSearchInput');
      if (!dSearch && mSearch && mSearch.value.trim() !== '') {
        params.set('search', mSearch.value.trim());
      }
      if (pageNum > 1) {
        params.set('page', String(pageNum));
      } else {
        params.delete('page');
      }
      return params;
    }

    function syncInputsFromForm() {
      if (!filterForm) return;
      const dSearch = filterForm.querySelector('input[name="search"]');
      const mSearch = document.getElementById('mvSearchInput');
      if (dSearch && mSearch && mSearch.value !== dSearch.value) {
        mSearch.value = dSearch.value;
      }

      const dClear = document.getElementById('searchClearBtn');
      const mClear = document.getElementById('mvSearchClearBtn');
      const hasSearch = Boolean(dSearch && dSearch.value.trim() !== '');
      if (dClear) dClear.style.display = hasSearch ? 'inline-flex' : 'none';
      if (mClear) mClear.style.display = hasSearch ? 'inline-flex' : 'none';

      // Sync mobile filter panel selects/inputs with desktop form by [name]
      if (mvPanelForm) {
        mvPanelForm.querySelectorAll('select[name], input[name]').forEach((mEl) => {
          const dEl = filterForm.querySelector(`[name="${CSS.escape(mEl.name)}"]`);
          if (dEl && mEl.value !== dEl.value) {
            mEl.value = dEl.value;
          }
        });
      }
    }

    function clearErrorBanner() {
      const existing = document.getElementById('acesdListingErrorBanner');
      if (existing) existing.remove();
    }

    function showErrorBanner(targetUrl, pageNum) {
      clearErrorBanner();
      const section = document.getElementById('listingSection');
      if (!section) return;
      const div = document.createElement('div');
      div.id = 'acesdListingErrorBanner';
      div.className = 'acesd-ajax-error-banner';
      div.setAttribute('role', 'alert');
      div.innerHTML =
        '<span><i class="fas fa-exclamation-triangle mr-2"></i>Unable to refresh records right now. Please try again.</span>' +
        '<button type="button" class="btn btn-sm btn-outline-danger" id="acesdRetryFetchBtn">Retry</button>';
      section.prepend(div);
      const retryBtn = document.getElementById('acesdRetryFetchBtn');
      if (retryBtn) {
        retryBtn.addEventListener('click', () => loadListing(pageNum, { skipPushState: true, forceUrl: targetUrl }));
      }
    }

    function loadListing(pageNum = 1, options = {}) {
      const params = buildQueryParams(pageNum);
      const qs = params.toString();
      const sep = baseUrl.includes('?') ? '&' : '?';
      const targetUrl = options.forceUrl || (qs ? `${baseUrl}${sep}${qs}` : baseUrl);

      if (abortCtrl) abortCtrl.abort();
      abortCtrl = new AbortController();

      const section = document.getElementById('listingSection');
      const searchIcon = document.getElementById('fbcSearchIcon');
      const mvSearchIcon = document.getElementById('mvSearchIcon');

      clearErrorBanner();
      if (window.AcesdPageLoader) window.AcesdPageLoader.start();
      if (section) section.classList.add('is-filtering');
      if (searchIcon) searchIcon.className = 'fa-solid fa-spinner fa-spin fbc-search-icon';
      if (mvSearchIcon) mvSearchIcon.className = 'fa-solid fa-spinner fa-spin mv-search-ico';
      syncInputsFromForm();

      fetch(targetUrl, {
        method: 'GET',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'text/html,application/xhtml+xml',
        },
        signal: abortCtrl.signal,
      })
        .then((res) => {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
        })
        .then((html) => {
          const doc = new DOMParser().parseFromString(html, 'text/html');

          ['listingSection', 'listingPaginationWrapper', 'listingKpiGrid', 'listingMvStatusScroll', 'fbcClearWrapper', 'mvFilterToggleBtn'].forEach(
            (id) => {
              const next = doc.getElementById(id);
              const curr = document.getElementById(id);
              if (next && curr) {
                curr.innerHTML = next.innerHTML;
                if (id === 'fbcClearWrapper') {
                  curr.style.display = next.style.display || '';
                }
                if (id === 'mvFilterToggleBtn') {
                  curr.className = next.className;
                }
              }
            }
          );

          // Also swap any extra custom containers marked with data-ajax-swap
          doc.querySelectorAll('[data-ajax-swap]').forEach((nextEl) => {
            const key = nextEl.getAttribute('data-ajax-swap');
            const currEl = document.querySelector(`[data-ajax-swap="${CSS.escape(key)}"]`);
            if (currEl) currEl.innerHTML = nextEl.innerHTML;
          });

          if (!options.skipPushState) {
            if (options.isTyping) {
              window.history.replaceState({ acesdListing: true, url: targetUrl, page: pageNum }, '', targetUrl);
            } else {
              window.history.pushState({ acesdListing: true, url: targetUrl, page: pageNum }, '', targetUrl);
            }
          }

          document.dispatchEvent(new CustomEvent('acesd:listing-updated', { detail: { url: targetUrl, page: pageNum } }));
        })
        .catch((err) => {
          if (err && err.name === 'AbortError') return;
          showErrorBanner(targetUrl, pageNum);
        })
        .finally(() => {
          if (window.AcesdPageLoader) window.AcesdPageLoader.done();
          if (section) section.classList.remove('is-filtering');
          if (searchIcon) searchIcon.className = 'fa-solid fa-magnifying-glass fbc-search-icon';
          if (mvSearchIcon) mvSearchIcon.className = 'fa-solid fa-magnifying-glass mv-search-ico';
        });
    }

    function applyFilterValue(filterKey, filterVal) {
      if (!filterForm) return;
      let target = filterForm.querySelector(`[name="${CSS.escape(filterKey)}"]`);
      if (!target) {
        target = document.createElement('input');
        target.type = 'hidden';
        target.name = filterKey;
        filterForm.appendChild(target);
      }
      if (target.tagName === 'SELECT' && (filterVal === '' || filterVal === null)) {
        if (target.querySelector('option[value=""]')) target.value = '';
        else if (target.querySelector('option[value="all"]')) target.value = 'all';
        else if (target.querySelector('option[value="0"]')) target.value = '0';
        else target.selectedIndex = 0;
      } else {
        target.value = filterVal;
      }
    }

    function resetAllFilters() {
      if (!filterForm) {
        window.location.href = resetUrl;
        return;
      }
      filterForm.querySelectorAll('input[type="text"], input[type="date"], input[type="search"]').forEach((el) => {
        el.value = '';
      });
      filterForm.querySelectorAll('select').forEach((sel) => {
        if (sel.name === 'limit' || sel.name === 'per_page') {
          sel.value = defaultLimit;
        } else if (sel.name === 'status') {
          sel.value = defaultStatus;
        } else {
          const defAttr = sel.getAttribute('data-default');
          if (defAttr !== null) {
            sel.value = defAttr;
          } else if (sel.querySelector('option[value="all"]')) {
            sel.value = 'all';
          } else if (sel.querySelector('option[value="0"]')) {
            sel.value = '0';
          } else if (sel.querySelector('option[value=""]')) {
            sel.value = '';
          } else {
            sel.selectedIndex = 0;
          }
        }
      });
      // Reset any secondary hidden filter (e.g. filter=payment_pending on cert requests)
      filterForm.querySelectorAll('input[type="hidden"][data-clearable="1"]').forEach((h) => {
        h.value = '';
      });

      const mSearch = document.getElementById('mvSearchInput');
      if (mSearch) mSearch.value = '';
      if (mvPanelForm) {
        mvPanelForm.querySelectorAll('input[type="date"], input[type="text"]').forEach((el) => (el.value = ''));
      }
      syncInputsFromForm();
      document.dispatchEvent(new CustomEvent('acesd:filters-reset'));
      loadListing(1);
    }

    // Bind desktop form controls
    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadListing(1);
      });

      const dSearch = filterForm.querySelector('input[name="search"]');
      if (dSearch) {
        dSearch.addEventListener('input', () => {
          const mSearch = document.getElementById('mvSearchInput');
          if (mSearch && mSearch.value !== dSearch.value) mSearch.value = dSearch.value;
          syncInputsFromForm();
          clearTimeout(searchTimer);
          searchTimer = setTimeout(() => loadListing(1, { isTyping: true }), 280);
        });
        dSearch.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(searchTimer);
            loadListing(1);
          }
        });
      }

      filterForm.querySelectorAll('select, input[type="date"]').forEach((ctrl) => {
        ctrl.addEventListener('change', () => {
          if (ctrl.name === 'status') {
            // Clear secondary helper filter like filter=payment_pending if user picks status dropdown
            const fHidden = filterForm.querySelector('input[type="hidden"][name="filter"]');
            if (fHidden) fHidden.value = '';
          }
          syncInputsFromForm();
          loadListing(1);
        });
      });

      filterForm.querySelectorAll('input.fbc-text-input').forEach((ctrl) => {
        ctrl.addEventListener('input', () => {
          clearTimeout(searchTimer);
          searchTimer = setTimeout(() => loadListing(1, { isTyping: true }), 320);
        });
      });
    }

    // Bind mobile search & mobile panel controls
    if (mvForm) {
      mvForm.addEventListener('submit', (e) => {
        e.preventDefault();
        loadListing(1);
      });
    }
    const mSearchInput = document.getElementById('mvSearchInput');
    if (mSearchInput) {
      mSearchInput.addEventListener('input', () => {
        const dSearch = filterForm?.querySelector('input[name="search"]');
        if (dSearch && dSearch.value !== mSearchInput.value) dSearch.value = mSearchInput.value;
        syncInputsFromForm();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadListing(1, { isTyping: true }), 280);
      });
      mSearchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          clearTimeout(searchTimer);
          loadListing(1);
        }
      });
    }
    if (mvPanelForm) {
      mvPanelForm.querySelectorAll('select[name], input[name]').forEach((mEl) => {
        mEl.addEventListener('change', () => {
          applyFilterValue(mEl.name, mEl.value);
          loadListing(1);
        });
      });
    }

    // Delegated clicks for KPI cards, mobile pills, refresh, clear, pagination
    root.addEventListener('click', (e) => {
      const kpiCard = e.target.closest('#listingKpiGrid .booking-kpi-card');
      if (kpiCard && (kpiCard.hasAttribute('data-filter-key') || kpiCard.hasAttribute('data-status'))) {
        e.preventDefault();
        const fKey = kpiCard.getAttribute('data-filter-key') || 'status';
        const fVal = kpiCard.getAttribute('data-filter-val') ?? kpiCard.getAttribute('data-status') ?? '';
        const extraReset = kpiCard.getAttribute('data-clear-key');
        if (extraReset && filterForm) {
          applyFilterValue(extraReset, '');
        }
        // Apply optional secondary key/val (e.g. filter=payment_pending on cert requests)
        const secKey = kpiCard.getAttribute('data-secondary-key');
        const secVal = kpiCard.getAttribute('data-secondary-val');
        if (secKey) applyFilterValue(secKey, secVal ?? '');

        applyFilterValue(fKey, fVal);
        document.querySelectorAll('#listingKpiGrid .booking-kpi-card').forEach((c) => c.classList.remove('is-selected'));
        kpiCard.classList.add('is-selected');
        syncInputsFromForm();
        loadListing(1);
        return;
      }

      const pill = e.target.closest('#listingMvStatusScroll .mv-pill');
      if (pill && (pill.hasAttribute('data-filter-key') || pill.hasAttribute('data-status'))) {
        e.preventDefault();
        const fKey = pill.getAttribute('data-filter-key') || 'status';
        const fVal = pill.getAttribute('data-filter-val') ?? pill.getAttribute('data-status') ?? '';
        const extraReset = pill.getAttribute('data-clear-key');
        if (extraReset && filterForm) applyFilterValue(extraReset, '');
        const secKey = pill.getAttribute('data-secondary-key');
        const secVal = pill.getAttribute('data-secondary-val');
        if (secKey) applyFilterValue(secKey, secVal ?? '');

        applyFilterValue(fKey, fVal);
        document.querySelectorAll('#listingMvStatusScroll .mv-pill').forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        syncInputsFromForm();
        loadListing(1);
        return;
      }

      const refreshBtn = e.target.closest('#refreshBtn');
      if (refreshBtn) {
        e.preventDefault();
        const ico = refreshBtn.querySelector('i');
        if (ico) ico.classList.add('fa-spin');
        loadListing(1, { skipPushState: true });
        setTimeout(() => {
          if (ico) ico.classList.remove('fa-spin');
        }, 500);
        return;
      }

      const searchClear = e.target.closest('#searchClearBtn, #mvSearchClearBtn');
      if (searchClear) {
        e.preventDefault();
        const dSearch = filterForm?.querySelector('input[name="search"]');
        const mSearch = document.getElementById('mvSearchInput');
        if (dSearch) dSearch.value = '';
        if (mSearch) mSearch.value = '';
        syncInputsFromForm();
        loadListing(1);
        return;
      }

      const filterClear = e.target.closest('#filterClearBtn, #mvFilterClearBtn');
      if (filterClear) {
        e.preventDefault();
        resetAllFilters();
        return;
      }

      const pageLink = e.target.closest('#listingPaginationWrapper .pagination a');
      if (pageLink && !pageLink.classList.contains('disabled')) {
        e.preventDefault();
        const pgAttr = pageLink.getAttribute('data-page');
        const targetPg = pgAttr ? parseInt(pgAttr, 10) || 1 : 1;
        loadListing(targetPg);
        const sec = document.getElementById('listingSection');
        if (sec && window.scrollY > sec.offsetTop + 80) {
          sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    });

    // Keyboard activation for KPI cards
    root.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        const kpiCard = document.activeElement?.closest('#listingKpiGrid .booking-kpi-card');
        if (kpiCard && kpiCard.tagName !== 'A') {
          e.preventDefault();
          kpiCard.click();
        }
      }
    });

    // Browser Back/Forward support
    window.addEventListener('popstate', () => {
      const urlParams = new URLSearchParams(window.location.search);
      if (filterForm) {
        filterForm.querySelectorAll('input[name], select[name]').forEach((el) => {
          if (el.type === 'hidden' && el.getAttribute('data-preserve') === '1') return;
          if (urlParams.has(el.name)) {
            el.value = urlParams.get(el.name) || '';
          } else if (el.name === 'limit' || el.name === 'per_page') {
            el.value = defaultLimit;
          } else if (el.name === 'status') {
            el.value = defaultStatus;
          } else if (el.tagName === 'SELECT') {
            el.value = el.getAttribute('data-default') ?? (el.querySelector('option[value="all"]') ? 'all' : (el.querySelector('option[value="0"]') ? '0' : ''));
          } else {
            el.value = '';
          }
        });
      }
      syncInputsFromForm();
      const pg = parseInt(urlParams.get('page') || '1', 10) || 1;
      loadListing(pg, { skipPushState: true });
    });

    window.AcesdListing = {
      reload: (pg = 1) => loadListing(pg, { skipPushState: true }),
      reset: resetAllFilters,
    };
  }

  document.addEventListener('DOMContentLoaded', initAcesdListingEngine);
})();
