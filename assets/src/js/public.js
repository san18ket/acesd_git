import { createIcons } from './icons.js';
import './shared-forms.js';
import './toast.js';
import '../css/toast.css';

document.addEventListener('DOMContentLoaded', () => {
  createIcons();

  // ───── Theme Toggle (Light / Luxury Dark) ─────
  const themeToggleBtns = document.querySelectorAll('#theme-toggle-btn, [data-theme-toggle]');
  const rootHtml = document.documentElement;
  const THEME_KEY = 'acesd_theme';
  let themeTransitionTimer = null;

  const persistTheme = (theme) => {
    try {
      localStorage.setItem(THEME_KEY, theme);
    } catch {
      // Ignore storage errors in private browsing
    }
    try {
      document.cookie = `${THEME_KEY}=${theme}; path=/; max-age=31536000; SameSite=Lax`;
    } catch {
      // Ignore cookie errors
    }
  };

  const syncThemeToggleUi = (isDark) => {
    const label = isDark ? 'Switch to light mode' : 'Switch to dark mode';
    themeToggleBtns.forEach((btn) => {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('aria-label', label);
      btn.setAttribute('title', label);
      const txt = btn.querySelector('.theme-toggle-label');
      if (txt) txt.textContent = isDark ? 'Light mode' : 'Dark mode';
    });
  };

  const applyTheme = (theme, animate = false) => {
    const isDark = theme === 'dark';
    if (animate) {
      rootHtml.classList.add('theme-transitioning');
      if (themeTransitionTimer) clearTimeout(themeTransitionTimer);
      themeTransitionTimer = setTimeout(() => {
        rootHtml.classList.remove('theme-transitioning');
      }, 340);
    }
    if (isDark) {
      rootHtml.setAttribute('data-theme', 'dark');
    } else {
      rootHtml.removeAttribute('data-theme');
    }
    syncThemeToggleUi(isDark);
  };

  let initialTheme = rootHtml.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  try {
    const savedTheme = localStorage.getItem(THEME_KEY);
    if (savedTheme === 'dark' || savedTheme === 'light') {
      initialTheme = savedTheme;
    }
  } catch {
    // Keep SSR state
  }
  applyTheme(initialTheme, false);
  persistTheme(initialTheme);

  themeToggleBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const nextTheme = rootHtml.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(nextTheme, true);
      persistTheme(nextTheme);
    });
  });

  const configEl = document.getElementById('acesd-public-config');
  let appConfig = {
    apiUrl: './api/lms.php',
    verifyUrl: './verify_certificate.php',
    syllabusBaseUrl: './download_syllabus.php',
    csrfToken: '',
    isAuthenticated: false,
    studentMe: null,
  };
  if (configEl) {
    try {
      const parsed = JSON.parse(configEl.textContent || '{}');
      if (parsed && typeof parsed === 'object') {
        appConfig = { ...appConfig, ...parsed };
      }
    } catch {
      // Keep defaults
    }
  }

  let csrfToken = String(appConfig.csrfToken || '');

  const apiPost = async (action, payload = {}) => {
    const res = await fetch(`${appConfig.apiUrl}?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify({ ...payload, csrf_token: csrfToken }),
    });
    const json = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
    return { ok: res.ok, status: res.status, body: json };
  };

  const apiGet = async (action, params = {}) => {
    const qs = new URLSearchParams({ action, ...params });
    const res = await fetch(`${appConfig.apiUrl}?${qs.toString()}`, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });
    const json = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
    return { ok: res.ok, status: res.status, body: json };
  };

  // ───── Navbar Scroll & Mobile Drawer ─────
  const navBar = document.getElementById('acesd-navbar-bar');
  const headerEl = document.getElementById('acesd-header');
  const rootEl = document.querySelector('.n3-root');
  const mobileToggle = document.getElementById('mobile-menu-toggle');
  const mobileMenu = document.getElementById('n3-mobile-menu');

  const updateNavScroll = () => {
    if (!navBar) return;
    const isMenuOpen = mobileMenu && mobileMenu.dataset.open === 'true';
    navBar.classList.toggle('n3-nav-bar-scrolled', window.scrollY > 12 || isMenuOpen);
  };

  window.addEventListener('scroll', updateNavScroll, { passive: true });
  updateNavScroll();

  if (headerEl && rootEl) {
    const primaryNavBar = headerEl.querySelector('nav');
    const syncNavHeight = () => {
      const target = primaryNavBar || headerEl;
      rootEl.style.setProperty('--n3-nav-space', `${target.getBoundingClientRect().height}px`);
    };
    syncNavHeight();
    new ResizeObserver(syncNavHeight).observe(primaryNavBar || headerEl);
  }

  if (mobileToggle && mobileMenu) {
    const mobileBackdrop = document.getElementById('n3-mobile-backdrop');
    const DESKTOP_NAV_BREAKPOINT = 1280;

    const setMobileMenuOpen = (open) => {
      mobileMenu.dataset.open = open ? 'true' : 'false';
      mobileMenu.setAttribute('aria-hidden', open ? 'false' : 'true');
      mobileToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      mobileToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
      if (mobileBackdrop) {
        mobileBackdrop.dataset.open = open ? 'true' : 'false';
      }
      rootHtml.classList.toggle('n3-menu-open', open);
      updateNavScroll();
    };

    const closeMobileMenu = (restoreFocus = false) => {
      if (mobileMenu.dataset.open !== 'true') return;
      setMobileMenuOpen(false);
      if (restoreFocus) {
        mobileToggle.focus({ preventScroll: true });
      }
    };

    mobileToggle.addEventListener('click', (e) => {
      e.stopPropagation();
      const opening = mobileMenu.dataset.open !== 'true';
      setMobileMenuOpen(opening);
    });
    if (mobileBackdrop) {
      mobileBackdrop.addEventListener('click', () => closeMobileMenu(true));
    }
    mobileMenu.querySelectorAll('.mobile-nav-link').forEach((link) => {
      link.addEventListener('click', () => closeMobileMenu(false));
    });
    document.addEventListener('click', (e) => {
      if (mobileMenu.dataset.open !== 'true') return;
      const target = e.target;
      if (target instanceof Node && (mobileMenu.contains(target) || mobileToggle.contains(target))) {
        return;
      }
      closeMobileMenu(false);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && mobileMenu.dataset.open === 'true') {
        closeMobileMenu(true);
      }
    });
    window.addEventListener('resize', () => {
      if (window.innerWidth >= DESKTOP_NAV_BREAKPOINT && mobileMenu.dataset.open === 'true') {
        closeMobileMenu(false);
      }
    });
  }

  // ───── Page Floor Spotlight ─────
  const floor = document.getElementById('hero-floor');
  const floorSpot = document.getElementById('hero-floor-spot');
  const floorLit = document.getElementById('hero-floor-lit');
  const floorHost = floor?.parentElement;

  if (floor && floorSpot && floorLit && floorHost) {
    const SPOT = 340;
    const TILE_W = 84;
    const TILE_H = 48;
    let frame = 0;
    let active = false;
    let lastX = 0;
    let lastY = 0;

    const renderSpot = () => {
      frame = 0;
      if (!active) return;
      const box = floorHost.getBoundingClientRect();
      if (lastX < box.left || lastX > box.right || lastY < box.top || lastY > box.bottom) {
        floor.dataset.spot = 'off';
        return;
      }
      const x = lastX - box.left - SPOT / 2;
      const y = lastY - box.top - SPOT / 2;
      const ox = ((x % TILE_W) + TILE_W) % TILE_W;
      const oy = ((y % TILE_H) + TILE_H) % TILE_H;
      floorSpot.style.transform = `translate3d(${x}px, ${y}px, 0)`;
      floorLit.style.transform = `translate3d(${-ox}px, ${-oy}px, 0)`;
      floor.dataset.spot = 'on';
    };

    const scheduleSpot = () => {
      if (!frame) {
        frame = requestAnimationFrame(renderSpot);
      }
    };

    floorHost.addEventListener('pointermove', (e) => {
      if (e.pointerType !== 'mouse') return;
      lastX = e.clientX;
      lastY = e.clientY;
      active = true;
      scheduleSpot();
    });

    floorHost.addEventListener('pointerleave', () => {
      active = false;
      if (frame) {
        cancelAnimationFrame(frame);
        frame = 0;
      }
      floor.dataset.spot = 'off';
    });

    window.addEventListener(
      'scroll',
      () => {
        if (active) scheduleSpot();
      },
      { passive: true },
    );
  }

  // ───── Interactive Isometric Core (Pointer-Aware Desktop Hover + Touch Tap) ─────
  const coreVisual = document.getElementById('core-visual');
  const coreTrigger = document.getElementById('core-trigger');
  const coreTilt = document.getElementById('core-tilt-inner');
  const restSvg = document.getElementById('core-rest-svg');
  const explodedSvg = document.getElementById('core-exploded-svg');
  const stageCards = document.getElementById('stage-cards');
  const coreHint = document.getElementById('core-hint');
  const coreHintText = document.getElementById('core-hint-text');
  const plates = document.querySelectorAll('.core-plate');
  const stageItems = document.querySelectorAll('#stage-cards [data-stage]');
  const hoverCapable = window.matchMedia('(hover: hover) and (pointer: fine)');
  let pinnedOpen = false;

  const syncHintCopy = (open) => {
    if (!coreHintText) return;
    if (!hoverCapable.matches) {
      coreHintText.textContent = open
        ? 'Tap stack again to collapse'
        : 'Tap stack to explore 5-step CSE pathway';
    } else {
      coreHintText.textContent = 'Hover or tap stack to explore ACESD 5-step CSE pathway';
    }
  };

  const setCoreOpen = (open) => {
    if (!coreVisual) return;
    coreVisual.dataset.open = String(open);
    if (coreTrigger) coreTrigger.setAttribute('aria-expanded', String(open));
    if (restSvg) restSvg.classList.toggle('opacity-0', open);
    if (explodedSvg) explodedSvg.classList.toggle('opacity-0', !open);
    if (stageCards) stageCards.classList.toggle('opacity-0', !open);
    if (coreHint) coreHint.classList.toggle('opacity-0', open);
    if (!open) stageItems.forEach((c) => c.classList.remove('is-active'));
    syncHintCopy(open);

    plates.forEach((plate) => {
      if (open) {
        const dy = plate.getAttribute('data-dy') || '0';
        const sc = plate.getAttribute('data-scale') || '1';
        plate.style.transform = `translateY(${dy}px) scale(${sc})`;
      } else {
        plate.style.transform = 'translateY(0px) scale(1)';
      }
    });
  };

  // Mobile Tap-to-Explore 5-Step CSE Pathway Tabs
  const mpTabs = document.querySelectorAll('#mobile-pathway-tabs [data-mp-step]');
  const mpNum = document.getElementById('mp-detail-num');
  const mpTitle = document.getElementById('mp-detail-title');
  const mpBadge = document.getElementById('mp-detail-badge');
  const mpDesc = document.getElementById('mp-detail-desc');
  const mpSteps = [
    { num: '01', title: 'CSE Core Foundation', badge: '', desc: 'C / C++ · Data Structures · OOP & DBMS' },
    { num: '02', title: 'Live & Recorded Tuition', badge: '', desc: 'Daily Doubt Labs · Notes · University Prep' },
    { num: '03', title: 'Practical Coding Lab', badge: 'Core Lab', desc: 'DSA Sheets · Full-Stack Apps · AI Workflows' },
    { num: '04', title: 'Exams & Evaluation', badge: '', desc: 'Proctored Tests · Capstone Viva · A+/A Grades' },
    { num: '05', title: 'ACESD Certificate', badge: '', desc: 'Reg. E-3864 · Director Signed · Verified ID' },
  ];
  let mpIndex = 0;

  const selectMobileStep = (idx, focusTab = false) => {
    const safeIdx = ((idx % mpSteps.length) + mpSteps.length) % mpSteps.length;
    mpIndex = safeIdx;
    const step = mpSteps[safeIdx];
    mpTabs.forEach((t) => {
      const active = Number(t.getAttribute('data-mp-step')) === safeIdx;
      t.classList.toggle('is-active', active);
      t.setAttribute('aria-selected', active ? 'true' : 'false');
      if (active && focusTab) t.focus();
      if (active) t.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
    });
    if (mpNum) mpNum.textContent = step.num;
    if (mpTitle) mpTitle.textContent = step.title;
    if (mpDesc) mpDesc.textContent = step.desc;
    if (mpBadge) {
      mpBadge.textContent = step.badge;
      mpBadge.classList.toggle('hidden', !step.badge);
    }
  };

  if (mpTabs.length > 0) {
    mpTabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const idx = Number(tab.getAttribute('data-mp-step') || 0);
        selectMobileStep(idx, false);
        if (coreVisual && window.innerWidth < 640) setCoreOpen(true);
      });
      tab.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight') {
          e.preventDefault();
          selectMobileStep(mpIndex + 1, true);
        } else if (e.key === 'ArrowLeft') {
          e.preventDefault();
          selectMobileStep(mpIndex - 1, true);
        } else if (e.key === 'Home') {
          e.preventDefault();
          selectMobileStep(0, true);
        } else if (e.key === 'End') {
          e.preventDefault();
          selectMobileStep(mpSteps.length - 1, true);
        }
      });
    });
  }

  // Footer Collapsible Nav Groups (< 768px collapsed, >= 768px open)
  const footerAccs = document.querySelectorAll('details[data-footer-acc]');
  if (footerAccs.length > 0) {
    let lastIsDesktopFooter = null;
    const syncFooterAccordions = () => {
      const isDesktop = window.innerWidth >= 768;
      if (isDesktop === lastIsDesktopFooter) return;
      lastIsDesktopFooter = isDesktop;
      footerAccs.forEach((d) => {
        d.open = isDesktop;
      });
    };
    syncFooterAccordions();
    window.addEventListener('resize', syncFooterAccordions);
  }

  if (coreVisual && coreTrigger) {
    let pointerType = 'mouse';
    syncHintCopy(false);
    hoverCapable.addEventListener?.('change', () => syncHintCopy(coreVisual.dataset.open === 'true'));

    coreVisual.addEventListener('pointermove', (e) => {
      if (e.pointerType !== 'mouse' || !hoverCapable.matches || !coreTilt) return;
      const box = coreVisual.getBoundingClientRect();
      const nx = ((e.clientX - box.left) / box.width - 0.5) * 2;
      const ny = ((e.clientY - box.top) / box.height - 0.5) * 2;
      coreTilt.style.transform = `translate3d(${(nx * 6).toFixed(1)}px, ${(ny * 6).toFixed(1)}px, 0)`;
    });
    coreVisual.addEventListener('pointerleave', (e) => {
      if (coreTilt) coreTilt.style.transform = 'translate3d(0px, 0px, 0)';
      if (e.pointerType === 'mouse' && hoverCapable.matches && !pinnedOpen) {
        setCoreOpen(false);
      }
    });
    coreTrigger.addEventListener('pointerdown', (e) => {
      pointerType = e.pointerType || 'touch';
    });
    coreTrigger.addEventListener('pointerenter', (e) => {
      if (e.pointerType === 'mouse' && hoverCapable.matches) setCoreOpen(true);
    });
    coreTrigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const nextOpen = coreVisual.dataset.open !== 'true';
      pinnedOpen = pointerType !== 'mouse' || !hoverCapable.matches ? nextOpen : false;
      setCoreOpen(nextOpen);
    });

    // Tapping a floating stage card highlights that stage and pins the stack open
    stageItems.forEach((card) => {
      const activateStage = (e) => {
        e.stopPropagation();
        const isAlreadyActive = card.classList.contains('is-active');
        stageItems.forEach((c) => c.classList.remove('is-active'));
        if (isAlreadyActive) {
          pinnedOpen = false;
          setCoreOpen(false);
        } else {
          card.classList.add('is-active');
          pinnedOpen = true;
          setCoreOpen(true);
        }
      };
      card.addEventListener('click', activateStage);
    });

    // Outside tap or Escape collapses touch-pinned state cleanly
    document.addEventListener('click', (e) => {
      if (
        pinnedOpen &&
        !coreVisual.contains(e.target) &&
        !e.target.closest('#stage-cards [data-stage]')
      ) {
        pinnedOpen = false;
        stageItems.forEach((c) => c.classList.remove('is-active'));
        setCoreOpen(false);
      }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && coreVisual.dataset.open === 'true') {
        pinnedOpen = false;
        stageItems.forEach((c) => c.classList.remove('is-active'));
        setCoreOpen(false);
      }
    });
  }

  // ───── Courses Centered Grid, Progressive Row Loading & Filters ─────
  const coursesSection = document.getElementById('courses');
  const coursesGrid = document.getElementById('courses-grid');
  const searchInput = document.getElementById('course-search');
  const catButtons = document.querySelectorAll('.course-cat-btn');
  const courseCards = document.querySelectorAll('[data-course-card]');
  const emptyBox = document.getElementById('courses-empty');
  const emptyMsgEl = document.getElementById('courses-empty-msg');
  const resetBtn = document.getElementById('courses-reset');
  const countLabel = document.getElementById('course-count-label');
  const moreWrap = document.getElementById('courses-more-wrap');
  const toggleBtn = document.getElementById('courses-toggle-btn');
  const toggleLabel = document.getElementById('courses-toggle-label');
  const toggleBadge = document.getElementById('courses-toggle-badge');
  const toggleIcon = document.getElementById('courses-toggle-icon');
  const showingMeta = document.getElementById('courses-showing-meta');

  const getCoursesPerRow = () => {
    const w = window.innerWidth;
    if (w >= 1024) return 4;
    if (w >= 640) return 3;
    return 2;
  };

  const getInitialRows = () => (window.innerWidth < 640 ? 2 : 1);

  const showAllCourses = coursesGrid?.dataset.showAll === 'true';
  let activeCategory = coursesGrid?.dataset.initialCategory || 'All Courses';
  let lastLimit = getCoursesPerRow() * getInitialRows();
  const baseCoursesHref = toggleBtn?.getAttribute('href') || './courses.php';

  const renderCourses = () => {
    const q = (searchInput?.value || '').trim().toLowerCase();
    const matchedCards = [];

    courseCards.forEach((card) => {
      const cat = card.getAttribute('data-category') || '';
      const text = card.getAttribute('data-search') || '';
      const matchCat = activeCategory === 'All Courses' || (cat !== '' && cat === activeCategory);
      const matchQuery = !q || text.includes(q);
      if (matchCat && matchQuery) {
        matchedCards.push(card);
      } else {
        card.classList.add('hidden');
      }
    });

    const limit = getCoursesPerRow() * getInitialRows();
    lastLimit = limit;
    const totalMatched = matchedCards.length;
    const maxVisible = showAllCourses ? totalMatched : limit;
    const shownCount = Math.min(totalMatched, maxVisible);
    const remaining = Math.max(0, totalMatched - shownCount);

    matchedCards.forEach((card, idx) => {
      card.classList.toggle('hidden', idx >= maxVisible);
    });

    if (emptyMsgEl) {
      if (courseCards.length === 0) {
        emptyMsgEl.textContent = 'No published courses are currently available.';
      } else if (activeCategory !== 'All Courses' && q === '') {
        emptyMsgEl.textContent = 'No courses are currently published in this category.';
      } else {
        emptyMsgEl.textContent = 'No courses matched your search.';
      }
    }
    if (resetBtn) {
      resetBtn.classList.toggle('hidden', courseCards.length === 0);
    }

    if (emptyBox) emptyBox.classList.toggle('hidden', totalMatched > 0);
    if (coursesGrid) coursesGrid.classList.toggle('hidden', totalMatched === 0);
    if (countLabel) {
      countLabel.textContent = `${totalMatched} ${totalMatched === 1 ? 'course' : 'courses'}`;
    }

    if (moreWrap && toggleBtn) {
      const needsLink = !showAllCourses && remaining > 0;
      moreWrap.classList.toggle('hidden', !needsLink);
      moreWrap.classList.toggle('flex', needsLink);

      if (needsLink) {
        const targetHref = activeCategory !== 'All Courses'
          ? `${baseCoursesHref}${baseCoursesHref.includes('?') ? '&' : '?'}category=${encodeURIComponent(activeCategory)}`
          : baseCoursesHref;
        toggleBtn.setAttribute('href', targetHref);
        if (toggleLabel) toggleLabel.textContent = 'Show More Courses';
        if (toggleBadge) {
          toggleBadge.textContent = `+${remaining}`;
          toggleBadge.classList.remove('hidden');
        }
        if (showingMeta) showingMeta.textContent = `Showing ${shownCount} of ${totalMatched} courses`;
      }
    }
  };

  const filterCourses = () => {
    renderCourses();
  };

  catButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeCategory = btn.getAttribute('data-category') || 'All Courses';
      catButtons.forEach((b) => {
        const active = b === btn;
        b.classList.toggle('border-[#1C5973]', active);
        b.classList.toggle('bg-[#1C5973]', active);
        b.classList.toggle('text-white', active);
        b.classList.toggle('border-[#d9d6d0]', !active);
        b.classList.toggle('bg-white/80', !active);
        b.classList.toggle('text-[#171717]', !active);
      });
      filterCourses();
    });
  });

  if (searchInput) searchInput.addEventListener('input', filterCourses);
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      catButtons[0]?.click();
    });
  }
  if (coursesGrid) {
    renderCourses();
    window.addEventListener('resize', () => {
      const currentLimit = getCoursesPerRow() * getInitialRows();
      if (currentLimit !== lastLimit) {
        renderCourses();
      }
    });
  }

  // ───── Certificate Tabs & Live Preview ─────
  const certTabs = document.querySelectorAll('[data-cert-tab]');
  const panelSpecimen = document.getElementById('cert-panel-specimen');
  const panelInteractive = document.getElementById('cert-panel-interactive');
  const nameInput = document.getElementById('cert-name-input');
  const courseSelect = document.getElementById('cert-course-select');
  const gradeSelect = document.getElementById('cert-grade-select');
  const previewName = document.getElementById('cert-preview-name');
  const previewCourse = document.getElementById('cert-preview-course');
  const previewGrade = document.getElementById('cert-preview-grade');

  const switchCertTab = (mode) => {
    if (panelSpecimen) panelSpecimen.classList.toggle('hidden', mode !== 'specimen');
    if (panelInteractive) panelInteractive.classList.toggle('hidden', mode !== 'interactive');
    document.querySelectorAll('.cert-tab-btn').forEach((btn) => {
      const active = btn.getAttribute('data-cert-tab') === mode;
      btn.classList.toggle('bg-[#1C5973]', active);
      btn.classList.toggle('text-white', active);
      btn.classList.toggle('text-[#171717]', !active);
    });
  };

  certTabs.forEach((btn) => {
    btn.addEventListener('click', () => switchCertTab(btn.getAttribute('data-cert-tab') || 'specimen'));
  });

  if (nameInput && previewName) {
    nameInput.addEventListener('input', () => {
      previewName.textContent = (nameInput.value.trim() || 'YOUR NAME').toUpperCase();
    });
  }
  if (courseSelect && previewCourse) {
    courseSelect.addEventListener('change', () => {
      previewCourse.textContent = courseSelect.value;
    });
  }
  if (gradeSelect && previewGrade) {
    gradeSelect.addEventListener('change', () => {
      previewGrade.textContent = `${gradeSelect.value} Grade`;
    });
  }

  const escapeText = (val) => String(val ?? '');

  const formatIssueDate = (raw) => {
    if (!raw) return 'Issued';
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return String(raw);
    return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  };

  const queryCertificateRegistry = async (rawQuery) => {
    const query = String(rawQuery || '').trim();
    if (!query) {
      return {
        state: 'invalid',
        query,
        certs: [],
        message: 'Please enter a Certificate ID, Student ID, Enrollment Number, or Registration Number.',
      };
    }
    if (query.length > 100 || !/^[A-Za-z0-9/\-\s._]+$/.test(query)) {
      return {
        state: 'invalid',
        query,
        certs: [],
        message: 'Invalid verification reference format. Use letters, numbers, hyphens, or slashes only.',
      };
    }

    try {
      const qs = new URLSearchParams({ format: 'json', query });
      const res = await fetch(`${appConfig.verifyUrl}?${qs.toString()}`, {
        method: 'GET',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const payload = await res.json().catch(() => null);

      if (res.status >= 500 || res.status === 429 || !payload) {
        return {
          state: 'error',
          query,
          certs: [],
          message: payload?.message || 'Unable to reach the verification service right now. Please try again shortly.',
        };
      }

      if (res.ok && payload.valid) {
        const list = Array.isArray(payload.certificates) && payload.certificates.length > 0
          ? payload.certificates
          : [payload];
        return { state: 'valid', query, certs: list, message: '' };
      }

      if (payload.revoked) {
        const ref = payload.certificate_id ? ` (${payload.certificate_id})` : '';
        return {
          state: 'revoked',
          query,
          certs: [],
          message: `Certificate${ref} has been revoked by administration and is no longer valid.`,
        };
      }

      return {
        state: 'invalid',
        query,
        certs: [],
        message: payload.message || `No issued certificate found matching "${query}".`,
      };
    } catch {
      return {
        state: 'error',
        query,
        certs: [],
        message: 'Network error while contacting the verification service. Please check your connection and try again.',
      };
    }
  };

  // ───── Hero Fast-Track Credential Verification (Direct POST to verify-certificate.php) ─────
  const heroVerifyForm = document.getElementById('hero-verify-form');
  if (heroVerifyForm) {
    const heroInput = document.getElementById('hero-verify-input');
    const heroSubmit = document.getElementById('hero-verify-submit');
    const heroLabel = document.getElementById('hero-verify-submit-label');
    const heroResult = document.getElementById('hero-verify-result');
    let heroSubmitting = false;

    const resetHeroBtn = () => {
      heroSubmitting = false;
      if (heroSubmit) heroSubmit.disabled = false;
      if (heroLabel) heroLabel.textContent = 'Verify Credential';
    };

    const showHeroError = (message) => {
      if (!heroResult) return;
      heroResult.textContent = '';
      heroResult.classList.remove('hidden');
      const box = document.createElement('div');
      box.className = 'rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700';
      box.textContent = message;
      heroResult.appendChild(box);
    };

    heroInput?.addEventListener('input', () => {
      heroResult?.classList.add('hidden');
    });

    heroInput?.addEventListener('paste', () => {
      setTimeout(() => {
        if (heroInput) heroInput.value = heroInput.value.trim();
        heroResult?.classList.add('hidden');
      }, 0);
    });

    heroVerifyForm.addEventListener('submit', (e) => {
      if (heroSubmitting) {
        e.preventDefault();
        return;
      }

      const query = String(heroInput?.value || '').trim();
      if (heroInput) heroInput.value = query;

      if (!query) {
        e.preventDefault();
        showHeroError('Please enter your enrollment number to verify.');
        heroInput?.focus();
        return;
      }
      if (query.length > 100 || !/^[A-Za-z0-9/\-\s._]+$/.test(query)) {
        e.preventDefault();
        showHeroError('Please enter a valid enrollment number using letters, numbers, hyphens, or slashes.');
        heroInput?.focus();
        return;
      }

      heroResult?.classList.add('hidden');
      heroSubmitting = true;
      if (heroSubmit) heroSubmit.disabled = true;
      if (heroLabel) heroLabel.textContent = 'Verifying...';
    });

    window.addEventListener('pageshow', resetHeroBtn);
  }

  // ───── Dedicated Verify Certificate Page ─────
  const verifyCertForm = document.getElementById('verify-cert-form');
  if (verifyCertForm) {
    const verifyCertInput = document.getElementById('verify-cert-input');
    const verifyCertSubmit = document.getElementById('verify-cert-submit');
    const verifyCertSubmitLabel = document.getElementById('verify-cert-submit-label');
    const loadingBox = document.getElementById('verify-cert-loading');
    const validBox = document.getElementById('verify-cert-valid');
    const validHeading = document.getElementById('verify-valid-heading');
    const cardsWrap = document.getElementById('verify-cert-cards');
    const revokedBox = document.getElementById('verify-cert-revoked');
    const revokedMsg = document.getElementById('verify-revoked-msg');
    const invalidBox = document.getElementById('verify-cert-invalid');
    const invalidMsg = document.getElementById('verify-invalid-msg');
    const errorBox = document.getElementById('verify-cert-error');
    const errorMsg = document.getElementById('verify-error-msg');

    const hideAllVerifyStates = () => {
      loadingBox?.classList.add('hidden');
      loadingBox?.classList.remove('flex');
      validBox?.classList.add('hidden');
      revokedBox?.classList.add('hidden');
      invalidBox?.classList.add('hidden');
      errorBox?.classList.add('hidden');
    };

    const buildInfoCell = (label, value, mono = false) => {
      const box = document.createElement('div');
      box.className = 'rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]';
      const dt = document.createElement('dt');
      dt.className = 'text-[#74716c]';
      dt.textContent = label;
      const dd = document.createElement('dd');
      dd.className = `mt-0.5 font-semibold text-[#171717]${mono ? ' font-mono' : ''}`;
      dd.textContent = value;
      box.append(dt, dd);
      return box;
    };

    const renderCertificateCards = (certs) => {
      if (!cardsWrap) return;
      cardsWrap.textContent = '';
      if (validHeading) {
        validHeading.textContent = certs.length > 1
          ? `${certs.length} Verified Certificates Found`
          : 'Verified Authentic Certificate';
      }

      certs.forEach((vc) => {
        const article = document.createElement('article');
        article.className = 'rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-5';

        const header = document.createElement('div');
        header.className = 'flex flex-wrap items-start justify-between gap-3 border-b border-[#d9d6d0] pb-3.5';

        const left = document.createElement('div');
        const ey = document.createElement('p');
        ey.className = 'text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase';
        ey.textContent = 'Certificate Holder';
        const h2 = document.createElement('h2');
        h2.className = 'mt-0.5 text-lg font-semibold text-[#171717]';
        h2.textContent = escapeText(vc.student_name || '');
        const courseEl = document.createElement('p');
        courseEl.className = 'text-sm font-medium text-[#1C5973]';
        courseEl.textContent = escapeText(vc.course || 'Certified Programme');
        left.append(ey, h2, courseEl);

        const badge = document.createElement('span');
        badge.className = 'inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#1C5973] border border-[#1C5973]/25';
        badge.textContent = vc.grade ? `Grade: ${vc.grade}` : 'Certified';
        header.append(left, badge);

        const dl = document.createElement('dl');
        dl.className = 'mt-3.5 grid gap-2.5 text-xs sm:grid-cols-2';
        dl.appendChild(buildInfoCell('Certificate ID', escapeText(vc.certificate_id || '—'), true));
        dl.appendChild(buildInfoCell('Student ID', escapeText(vc.student_id || '—'), true));
        if (vc.enrollment_no) {
          dl.appendChild(buildInfoCell('Enrollment No.', escapeText(vc.enrollment_no), true));
        }
        if (vc.registration_no) {
          dl.appendChild(buildInfoCell('Registration No.', escapeText(vc.registration_no), true));
        }
        dl.appendChild(buildInfoCell('Issue Date', formatIssueDate(vc.issue_date), false));
        dl.appendChild(buildInfoCell('Grade', escapeText(vc.grade || 'Certified'), false));
        dl.appendChild(buildInfoCell('Issued By', escapeText(vc.issued_by || 'ACESD'), false));

        const foot = document.createElement('div');
        foot.className = 'mt-3.5 flex flex-wrap items-center justify-between gap-2 text-xs text-[#74716c]';
        const statusWrap = document.createElement('span');
        statusWrap.textContent = 'Current Validity: ';
        const statusStrong = document.createElement('strong');
        statusStrong.className = 'text-emerald-700';
        statusStrong.textContent = escapeText(vc.status || 'Valid');
        statusWrap.appendChild(statusStrong);

        const regBadge = document.createElement('span');
        regBadge.className = 'font-medium text-[#1C5973]';
        regBadge.textContent = 'Official Registry Record';

        foot.append(statusWrap, regBadge);
        article.append(header, dl, foot);
        cardsWrap.appendChild(article);
      });
    };

    let verifying = false;
    verifyCertForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (verifying) return;

      const query = String(verifyCertInput?.value || '').trim();
      hideAllVerifyStates();

      if (!query || query.length > 100 || !/^[A-Za-z0-9/\-\s._]+$/.test(query)) {
        const check = await queryCertificateRegistry(query);
        if (invalidMsg) invalidMsg.textContent = check.message;
        invalidBox?.classList.remove('hidden');
        verifyCertInput?.focus();
        return;
      }

      verifying = true;
      if (verifyCertSubmit) verifyCertSubmit.disabled = true;
      if (verifyCertSubmitLabel) verifyCertSubmitLabel.textContent = 'Verifying...';
      loadingBox?.classList.remove('hidden');
      loadingBox?.classList.add('flex');

      try {
        const outcome = await queryCertificateRegistry(query);
        hideAllVerifyStates();
        if (window.history.replaceState) {
          const pageUrl = new URL(window.location.href);
          pageUrl.searchParams.set('query', query);
          window.history.replaceState(null, '', pageUrl.toString());
        }

        if (outcome.state === 'valid') {
          renderCertificateCards(outcome.certs);
          validBox?.classList.remove('hidden');
        } else if (outcome.state === 'revoked') {
          if (revokedMsg) revokedMsg.textContent = outcome.message;
          revokedBox?.classList.remove('hidden');
        } else if (outcome.state === 'error') {
          if (errorMsg) errorMsg.textContent = outcome.message;
          errorBox?.classList.remove('hidden');
        } else {
          if (invalidMsg) invalidMsg.textContent = outcome.message;
          invalidBox?.classList.remove('hidden');
        }
      } finally {
        verifying = false;
        if (verifyCertSubmit) verifyCertSubmit.disabled = false;
        if (verifyCertSubmitLabel) verifyCertSubmitLabel.textContent = 'Verify Certificate';
      }
    });
  }

  // ───── Syllabus Page Accordions ─────
  const setAccordionState = (btn, open) => {
    const panelId = btn.getAttribute('aria-controls');
    const panel = panelId ? document.getElementById(panelId) : null;
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (panel) panel.dataset.open = open ? 'true' : 'false';
  };

  document.querySelectorAll('[data-accordion-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const isExpanded = btn.getAttribute('aria-expanded') === 'true';
      setAccordionState(btn, !isExpanded);
    });
  });

  document.querySelectorAll('[data-accordion-group]').forEach((group) => {
    const toggles = group.querySelectorAll('[data-accordion-toggle]');
    group.querySelector('[data-accordion-expand-all]')?.addEventListener('click', () => {
      toggles.forEach((btn) => setAccordionState(btn, true));
    });
    group.querySelector('[data-accordion-collapse-all]')?.addEventListener('click', () => {
      toggles.forEach((btn) => setAccordionState(btn, false));
    });
  });

  const normalizeMobileValue = (raw) => {
    let digits = String(raw || '').replace(/[\s\-()]/g, '');
    if (digits.startsWith('+91') && digits.length === 13) digits = digits.slice(3);
    else if (digits.startsWith('91') && digits.length === 12) digits = digits.slice(2);
    else if (digits.startsWith('0') && digits.length === 11) digits = digits.slice(1);
    return digits;
  };

  // ───── Dedicated Enrollment Page Form ─────
  const enrollPageForm = document.getElementById('enroll-page-form');
  if (enrollPageForm) {
    const enrollCoursesEl = document.getElementById('acesd-enroll-courses-data');
    let enrollCourseMap = {};
    if (enrollCoursesEl) {
      try {
        const parsed = JSON.parse(enrollCoursesEl.textContent || '{}');
        if (parsed && typeof parsed === 'object') enrollCourseMap = parsed;
      } catch {
        enrollCourseMap = {};
      }
    }

    const courseInput = document.getElementById('enroll-course-input');
    const fullNameInput = document.getElementById('enroll-full-name');
    const emailInput = document.getElementById('enroll-email');
    const mobileInput = document.getElementById('enroll-mobile');
    const addressInput = document.getElementById('enroll-address');
    const submitBtn = document.getElementById('enroll-page-submit');
    const formErrorEl = document.getElementById('enroll-form-error');
    const formCardEl = document.getElementById('enroll-form-card');
    const successPanelEl = document.getElementById('enroll-success-panel');

    const syncSummaryCard = () => {
      if (!courseInput) return;
      const cid = String(courseInput.value || '');
      const meta = enrollCourseMap[cid];
      if (!meta) return;

      const thumbEl = document.getElementById('summary-thumb');
      if (thumbEl) {
        if (meta.thumbnail_url) {
          thumbEl.src = meta.thumbnail_url;
          thumbEl.alt = meta.title || '';
          thumbEl.classList.remove('hidden');
        } else {
          thumbEl.removeAttribute('src');
          thumbEl.classList.add('hidden');
        }
      }

      const codeEl = document.getElementById('summary-code');
      if (codeEl) {
        codeEl.textContent = meta.course_code || '';
        codeEl.classList.toggle('hidden', !meta.course_code);
      }

      const titleEl = document.getElementById('summary-title');
      if (titleEl) titleEl.textContent = meta.title || '';

      const durRow = document.getElementById('summary-duration-row');
      const durEl = document.getElementById('summary-duration');
      if (durRow && durEl) {
        durEl.textContent = meta.duration || '';
        durRow.classList.toggle('hidden', !meta.duration);
        durRow.classList.toggle('flex', Boolean(meta.duration));
      }

      const eligRow = document.getElementById('summary-elig-row');
      const eligEl = document.getElementById('summary-elig');
      if (eligRow && eligEl) {
        eligEl.textContent = meta.eligibility || '';
        eligRow.classList.toggle('hidden', !meta.eligibility);
        eligRow.classList.toggle('flex', Boolean(meta.eligibility));
      }

      const origRow = document.getElementById('summary-original-row');
      const origEl = document.getElementById('summary-original');
      if (origRow && origEl) {
        origEl.textContent = meta.original_formatted || '';
        origEl.classList.toggle('line-through', Boolean(meta.has_valid_discount));
        origEl.classList.toggle('text-[#74716c]', Boolean(meta.has_valid_discount));
        origEl.classList.toggle('font-medium', !meta.has_valid_discount);
        origEl.classList.toggle('text-[#171717]', !meta.has_valid_discount);
        origRow.classList.toggle('hidden', !meta.original_formatted);
        origRow.classList.toggle('flex', Boolean(meta.original_formatted));
      }

      const discRow = document.getElementById('summary-discount-row');
      const discPct = document.getElementById('summary-discount-pct');
      const discAmt = document.getElementById('summary-discount-amt');
      if (discRow && discPct && discAmt) {
        discPct.textContent = String(meta.discount_percent || 0);
        discAmt.textContent = meta.savings_formatted ? `-${meta.savings_formatted}` : '';
        discRow.classList.toggle('hidden', !meta.has_valid_discount);
        discRow.classList.toggle('flex', Boolean(meta.has_valid_discount));
      }

      const finalFeeEl = document.getElementById('summary-final-fee');
      if (finalFeeEl) finalFeeEl.textContent = meta.payable_formatted || '';

      [
        document.getElementById('summary-syllabus-link'),
        document.getElementById('enroll-view-syllabus-link'),
      ].forEach((linkEl) => {
        if (linkEl && meta.syllabus_url) linkEl.setAttribute('href', meta.syllabus_url);
      });

      const crumbEl = document.getElementById('enroll-breadcrumb-syllabus');
      if (crumbEl && meta.syllabus_url) {
        crumbEl.setAttribute('href', meta.syllabus_url);
        crumbEl.textContent = meta.title || '';
      }

      const h1El = document.querySelector('main h1');
      if (h1El && meta.title) {
        h1El.textContent = `Enroll in ${meta.title}`;
      }
    };

    if (courseInput && courseInput.tagName === 'SELECT') {
      courseInput.addEventListener('change', syncSummaryCard);
      syncSummaryCard();
    }

    const fieldMap = {
      course_id: { input: courseInput, err: document.getElementById('err-course_id') },
      full_name: { input: fullNameInput, err: document.getElementById('err-full_name') },
      email: { input: emailInput, err: document.getElementById('err-email') },
      mobile: { input: mobileInput, err: document.getElementById('err-mobile') },
    };

    const setFieldError = (key, message) => {
      const entry = fieldMap[key];
      if (!entry) return;
      if (entry.err) {
        entry.err.textContent = message || '';
        entry.err.classList.toggle('hidden', !message);
      }
      if (entry.input && entry.input.type !== 'hidden') {
        entry.input.setAttribute('aria-invalid', message ? 'true' : 'false');
      }
    };

    const clearAllFieldErrors = () => {
      Object.keys(fieldMap).forEach((k) => setFieldError(k, ''));
      if (formErrorEl) {
        formErrorEl.textContent = '';
        formErrorEl.classList.add('hidden');
      }
    };

    Object.entries(fieldMap).forEach(([key, entry]) => {
      entry.input?.addEventListener('input', () => setFieldError(key, ''));
      entry.input?.addEventListener('change', () => setFieldError(key, ''));
    });

    let pageInquirySubmitting = false;
    const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';

    enrollPageForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (pageInquirySubmitting) return;

      clearAllFieldErrors();

      const courseId = Number(courseInput?.value || 0);
      const fullName = String(fullNameInput?.value || '').trim();
      const email = String(emailInput?.value || '').trim();
      const rawMobile = String(mobileInput?.value || '').trim();
      const normMobile = normalizeMobileValue(rawMobile);
      const address = String(addressInput?.value || '').trim();

      let firstInvalid = null;

      if (!courseId || courseId <= 0 || !enrollCourseMap[String(courseId)]) {
        setFieldError('course_id', 'Please select a valid published course.');
        firstInvalid = firstInvalid || courseInput;
      }
      if (fullName.length < 2) {
        setFieldError('full_name', 'Please enter your full name (at least 2 characters).');
        firstInvalid = firstInvalid || fullNameInput;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setFieldError('email', 'Please enter a valid email address.');
        firstInvalid = firstInvalid || emailInput;
      }
      if (!/^[6-9]\d{9}$/.test(normMobile)) {
        setFieldError('mobile', 'Enter a valid 10-digit Indian mobile number starting with 6-9.');
        firstInvalid = firstInvalid || mobileInput;
      }

      if (firstInvalid) {
        if (firstInvalid.type !== 'hidden') firstInvalid.focus();
        return;
      }

      pageInquirySubmitting = true;
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting Request...';
      }

      try {
        const idemKey = String(document.getElementById('enroll-idempotency-key')?.value || '');
        const { ok, body } = await apiPost('student_inquiry', {
          full_name: fullName,
          email,
          mobile: normMobile,
          address,
          idempotency_key: idemKey,
          course_ids: [courseId],
        });

        if (!ok || !body?.success || !body?.data?.application_no) {
          if (body?.errors && typeof body.errors === 'object') {
            Object.entries(body.errors).forEach(([k, msg]) => setFieldError(k, String(msg)));
          }
          if (formErrorEl) {
            formErrorEl.textContent = body?.message || 'Unable to submit your enrollment request. Please check your details and try again.';
            formErrorEl.classList.remove('hidden');
          }
          return;
        }

        const appNo = String(body.data.application_no);
        const courseTitle = enrollCourseMap[String(courseId)]?.title || 'Selected ACESD Course';

        const msgEl = document.getElementById('enroll-success-message');
        if (msgEl) {
          msgEl.textContent = '';
          const p1 = document.createTextNode(`Thank you, ${fullName}. Your enrollment inquiry for `);
          const strong = document.createElement('strong');
          strong.textContent = courseTitle;
          const p2 = document.createTextNode(' has been registered for review.');
          msgEl.append(p1, strong, p2);
        }

        const refEl = document.getElementById('enroll-success-ref');
        if (refEl) refEl.textContent = appNo;

        const courseEl = document.getElementById('enroll-success-course');
        if (courseEl) courseEl.textContent = courseTitle;

        enrollPageForm.reset();
        formCardEl?.classList.add('hidden');
        successPanelEl?.classList.remove('hidden');
        successPanelEl?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch {
        if (formErrorEl) {
          formErrorEl.textContent = 'Unable to reach the enrollment server right now. Please try again.';
          formErrorEl.classList.remove('hidden');
        }
      } finally {
        pageInquirySubmitting = false;
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = origBtnHtml;
        }
      }
    });
  }

  // ───── Dedicated Student Login & Dashboard Page ─────
  const loginSection = document.getElementById('student-login-section');
  const dashSection = document.getElementById('student-dashboard-section');
  const studentLoginForm = document.getElementById('student-login-form');

  if (loginSection && dashSection && studentLoginForm) {
    const loginEmailInput = document.getElementById('login-email');
    const loginPassInput = document.getElementById('login-password');
    const loginPassToggle = document.getElementById('login-password-toggle');
    const loginSubmitBtn = document.getElementById('login-submit-btn');
    const loginSubmitLabel = document.getElementById('login-submit-label');
    const loginErrEl = document.getElementById('login-error');
    const logoutBtn = document.getElementById('logout-btn');

    const toggleRecoveryBtn = document.getElementById('toggle-recovery-btn');
    const closeRecoveryBtn = document.getElementById('close-recovery-btn');
    const recoveryPanel = document.getElementById('student-recovery-panel');
    const recoveryReqForm = document.getElementById('recovery-request-form');
    const recoveryCompForm = document.getElementById('recovery-complete-form');

    const showLoginError = (msg) => {
      if (!loginErrEl) return;
      loginErrEl.textContent = msg;
      loginErrEl.classList.toggle('hidden', !msg);
    };

    if (loginPassToggle && loginPassInput) {
      loginPassToggle.addEventListener('click', () => {
        const showPlain = loginPassInput.type === 'password';
        loginPassInput.type = showPlain ? 'text' : 'password';
        loginPassToggle.setAttribute('aria-pressed', showPlain ? 'true' : 'false');
        loginPassToggle.setAttribute('aria-label', showPlain ? 'Hide password' : 'Show password');
        loginPassToggle.querySelector('[data-eye-show]')?.classList.toggle('hidden', showPlain);
        loginPassToggle.querySelector('[data-eye-hide]')?.classList.toggle('hidden', !showPlain);
      });
    }

    const renderStudentDashboard = (me) => {
      const acc = me?.account;
      if (!acc) return;
      const enrollments = Array.isArray(me.enrollments) ? me.enrollments : [];
      const certs = Array.isArray(me.certificates) ? me.certificates : [];

      const nameEl = document.getElementById('dash-student-name');
      const codeEl = document.getElementById('dash-account-code');
      const emailWrap = document.getElementById('dash-account-email-wrap');
      const emailEl = document.getElementById('dash-account-email');
      const enrCountEl = document.getElementById('dash-enrollment-count');
      const enrListEl = document.getElementById('dash-enrollments-list');
      const certCountEl = document.getElementById('dash-cert-count');
      const certListEl = document.getElementById('dash-certs-list');

      if (nameEl) nameEl.textContent = acc.full_name || 'Student';
      if (codeEl) codeEl.textContent = acc.account_code || '';
      if (emailEl && emailWrap) {
        emailEl.textContent = acc.email || '';
        emailWrap.classList.toggle('hidden', !acc.email);
      }
      if (enrCountEl) enrCountEl.textContent = String(enrollments.length);
      if (certCountEl) certCountEl.textContent = String(certs.length);

      if (enrListEl) {
        enrListEl.textContent = '';
        if (enrollments.length === 0) {
          const emptyP = document.createElement('p');
          emptyP.className = 'rounded-xl border border-dashed border-[#d9d6d0] bg-white/70 px-3.5 py-4 text-xs text-[#74716c]';
          emptyP.textContent = 'No active course enrollments linked to this account yet.';
          enrListEl.appendChild(emptyP);
        } else {
          enrollments.forEach((enr) => {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-3 text-xs';
            const left = document.createElement('div');
            left.className = 'min-w-0';
            const title = document.createElement('p');
            title.className = 'truncate font-semibold text-[#171717]';
            title.textContent = enr.course_name || 'Course';
            const prog = document.createElement('p');
            prog.className = 'mt-0.5 text-[11px] text-[#74716c]';
            const pct = enr.progress && typeof enr.progress.progress_percent === 'number'
              ? enr.progress.progress_percent
              : (typeof enr.progress_percent === 'number' ? enr.progress_percent : 0);
            prog.textContent = `Progress: ${pct}%`;
            left.append(title, prog);

            const st = String(enr.sc_status || 'active');
            const badge = document.createElement('span');
            badge.className = 'shrink-0 rounded-full bg-[#1C5973]/10 px-2.5 py-0.5 text-[11px] font-semibold text-[#1C5973]';
            badge.textContent = st.charAt(0).toUpperCase() + st.slice(1);
            row.append(left, badge);
            enrListEl.appendChild(row);
          });
        }
      }

      if (certListEl) {
        certListEl.textContent = '';
        if (certs.length === 0) {
          const emptyP = document.createElement('p');
          emptyP.className = 'rounded-xl border border-dashed border-[#d9d6d0] bg-white/70 px-3.5 py-4 text-xs text-[#74716c]';
          emptyP.textContent = 'No issued certificates on record yet.';
          certListEl.appendChild(emptyP);
        } else {
          certs.forEach((cert) => {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-3 text-xs';
            const left = document.createElement('div');
            left.className = 'min-w-0';
            const title = document.createElement('p');
            title.className = 'truncate font-semibold text-[#171717]';
            title.textContent = cert.course_name || 'Certified Course';
            const meta = document.createElement('p');
            meta.className = 'mt-0.5 font-mono text-[11px] text-[#74716c]';
            meta.textContent = cert.grade
              ? `${cert.certificate_id || ''} · Grade ${cert.grade}`
              : (cert.certificate_id || '');
            left.append(title, meta);

            const link = document.createElement('a');
            link.href = cert.verification_url || `${appConfig.verifyPageUrl || './verify-certificate.php'}?query=${encodeURIComponent(String(cert.certificate_id || ''))}`;
            link.className = 'shrink-0 rounded-full bg-[#1C5973] px-3 py-1 text-[11px] font-semibold text-white hover:bg-[#144257]';
            link.textContent = 'Verify';
            row.append(left, link);
            certListEl.appendChild(row);
          });
        }
      }

      loginSection.classList.add('hidden');
      dashSection.classList.remove('hidden');
    };

    const clearStudentDashboard = () => {
      dashSection.classList.add('hidden');
      loginSection.classList.remove('hidden');
      showLoginError('');
    };

    if (appConfig.isAuthenticated && appConfig.studentMe) {
      renderStudentDashboard(appConfig.studentMe);
    }

    let loginSubmitting = false;
    studentLoginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (loginSubmitting) return;

      showLoginError('');
      const email = String(loginEmailInput?.value || '').trim();
      const password = String(loginPassInput?.value || '');

      if (!email || !password) {
        showLoginError('Please enter your registered email address and password.');
        (!email ? loginEmailInput : loginPassInput)?.focus();
        return;
      }

      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showLoginError('Please enter a valid registered email address.');
        loginEmailInput?.focus();
        return;
      }

      loginSubmitting = true;
      if (loginSubmitBtn) loginSubmitBtn.disabled = true;
      if (loginSubmitLabel) loginSubmitLabel.textContent = 'Signing in...';

      try {
        const { ok, body } = await apiPost('student_login', { email, password });
        if (!ok || !body?.success) {
          showLoginError(body?.message || 'Invalid email or password.');
          return;
        }

        if (body?.data?.csrf_token) {
          csrfToken = String(body.data.csrf_token);
        }

        const meRes = await apiGet('student_me');
        if (meRes.ok && meRes.body?.success && meRes.body?.data?.account) {
          renderStudentDashboard(meRes.body.data);
          studentLoginForm.reset();
        } else {
          showLoginError('Signed in, but unable to load student dashboard. Please refresh.');
        }
      } catch {
        showLoginError('Network error while signing in. Please try again.');
      } finally {
        loginSubmitting = false;
        if (loginSubmitBtn) loginSubmitBtn.disabled = false;
        if (loginSubmitLabel) loginSubmitLabel.textContent = 'Student Login';
      }
    });

    logoutBtn?.addEventListener('click', async () => {
      logoutBtn.disabled = true;
      try {
        await apiPost('student_logout', {});
        const csrfRes = await apiGet('csrf');
        if (csrfRes.ok && csrfRes.body?.data?.csrf_token) {
          csrfToken = String(csrfRes.body.data.csrf_token);
        }
      } finally {
        logoutBtn.disabled = false;
        clearStudentDashboard();
        studentLoginForm.reset();
      }
    });

    // Account recovery toggle & forms (backed by student_request_reset & student_complete_reset)
    toggleRecoveryBtn?.addEventListener('click', () => {
      recoveryPanel?.classList.toggle('hidden');
    });
    closeRecoveryBtn?.addEventListener('click', () => {
      recoveryPanel?.classList.add('hidden');
    });

    recoveryReqForm?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const emailEl = document.getElementById('recovery-email');
      const statusEl = document.getElementById('recovery-request-status');
      const btn = document.getElementById('recovery-request-btn');
      const email = String(emailEl?.value || '').trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        if (statusEl) {
          statusEl.textContent = 'Please enter a valid registered email address.';
          statusEl.className = 'text-xs font-medium text-[#b45309]';
        }
        return;
      }
      if (btn) btn.disabled = true;
      try {
        const { body } = await apiPost('student_request_reset', { email });
        if (statusEl) {
          statusEl.textContent = body?.message || 'If an active account matches that email, reset instructions have been issued.';
          statusEl.className = 'text-xs font-medium text-[#1C5973]';
        }
      } catch {
        if (statusEl) {
          statusEl.textContent = 'Network error while requesting password reset.';
          statusEl.className = 'text-xs font-medium text-[#b45309]';
        }
      } finally {
        if (btn) btn.disabled = false;
      }
    });

    recoveryCompForm?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const tokEl = document.getElementById('recovery-token');
      const pwEl = document.getElementById('recovery-new-password');
      const statusEl = document.getElementById('recovery-complete-status');
      const btn = document.getElementById('recovery-complete-btn');
      const token = String(tokEl?.value || '').trim();
      const password = String(pwEl?.value || '');
      if (!token || password.length < 8) {
        if (statusEl) {
          statusEl.textContent = 'Enter a valid reset token and a new password (minimum 8 characters).';
          statusEl.className = 'text-xs font-medium text-[#b45309]';
        }
        return;
      }
      if (btn) btn.disabled = true;
      try {
        const { ok, body } = await apiPost('student_complete_reset', { token, password });
        if (statusEl) {
          statusEl.textContent = body?.message || (ok ? 'Password updated. You can now sign in.' : 'Password reset failed.');
          statusEl.className = `text-xs font-medium ${ok && body?.success ? 'text-[#1C5973]' : 'text-[#b45309]'}`;
        }
        if (ok && body?.success) {
          recoveryCompForm.reset();
        }
      } catch {
        if (statusEl) {
          statusEl.textContent = 'Network error while updating password.';
          statusEl.className = 'text-xs font-medium text-[#b45309]';
        }
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  }

  // ───── Home Page Contact Inquiry Form ─────
  const contactForm = document.getElementById('contact-inquiry-form');
  if (contactForm) {
    const nameInput = document.getElementById('contact-full-name');
    const mobileInput = document.getElementById('contact-mobile');
    const emailInput = document.getElementById('contact-email');
    const courseSelect = document.getElementById('contact-course-id');
    const messageInput = document.getElementById('contact-message');
    const submitBtn = document.getElementById('contact-submit-btn');
    const submitLabel = document.getElementById('contact-submit-label');
    const statusBox = document.getElementById('contact-form-status');
    const successBox = document.getElementById('contact-success-box');
    const successRef = document.getElementById('contact-success-ref');
    const resetBtn = document.getElementById('contact-reset-btn');

    const makeIdemKey = () => {
      if (window.crypto?.getRandomValues) {
        const bytes = new Uint8Array(12);
        window.crypto.getRandomValues(bytes);
        return `cnt_${Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')}`;
      }
      return `cnt_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 10)}`;
    };

    let idemKey = makeIdemKey();
    let submittingContact = false;

    const showContactStatus = (msg, isError = true) => {
      if (!statusBox) return;
      statusBox.textContent = msg;
      statusBox.classList.toggle('hidden', !msg);
      statusBox.classList.toggle('text-[#b45309]', isError);
      statusBox.classList.toggle('text-[#1C5973]', !isError);
    };

    [nameInput, mobileInput, emailInput, courseSelect, messageInput].forEach((el) => {
      el?.addEventListener('input', () => showContactStatus(''));
      el?.addEventListener('change', () => showContactStatus(''));
    });

    resetBtn?.addEventListener('click', () => {
      idemKey = makeIdemKey();
      contactForm.reset();
      showContactStatus('');
      successBox?.classList.add('hidden');
      contactForm.classList.remove('hidden');
      nameInput?.focus();
    });

    contactForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (submittingContact) return;
      showContactStatus('');

      const fullName = String(nameInput?.value || '').trim();
      const normMobile = normalizeMobileValue(mobileInput?.value || '');
      const email = String(emailInput?.value || '').trim();
      const courseId = Number(courseSelect?.value || 0);
      const address = String(messageInput?.value || '').trim();

      if (fullName.length < 2) {
        showContactStatus('Please enter your full name (at least 2 characters).');
        nameInput?.focus();
        return;
      }
      if (!/^[6-9]\d{9}$/.test(normMobile)) {
        showContactStatus('Enter a valid 10-digit Indian mobile number starting with 6–9.');
        mobileInput?.focus();
        return;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showContactStatus('Please enter a valid email address.');
        emailInput?.focus();
        return;
      }
      if (!courseId || courseId <= 0) {
        showContactStatus('Please select a course or batch you are inquiring about.');
        courseSelect?.focus();
        return;
      }

      submittingContact = true;
      if (submitBtn) submitBtn.disabled = true;
      if (submitLabel) submitLabel.textContent = 'Sending...';

      try {
        const { ok, body } = await apiPost('student_inquiry', {
          full_name: fullName,
          email,
          mobile: normMobile,
          address,
          idempotency_key: idemKey,
          course_ids: [courseId],
        });

        if (!ok || !body?.success || !body?.data?.application_no) {
          showContactStatus(body?.message || 'Unable to submit your inquiry right now. Please try again.');
          return;
        }

        if (successRef) successRef.textContent = String(body.data.application_no);
        contactForm.classList.add('hidden');
        successBox?.classList.remove('hidden');
      } catch {
        showContactStatus('Network error while sending your inquiry. Please try again.');
      } finally {
        submittingContact = false;
        if (submitBtn) submitBtn.disabled = false;
        if (submitLabel) submitLabel.textContent = 'Send Inquiry';
      }
    });
  }

  // ───── Dithered Footer Spotlight, Subscribe & Back to Top ─────
  const dfBand = document.getElementById('df-band');
  const dfField = document.getElementById('df-field');
  if (dfBand && dfField) {
    let dfFrame = 0;
    dfBand.addEventListener('pointermove', (e) => {
      if (e.pointerType !== 'mouse') return;
      const r = dfField.getBoundingClientRect();
      const x = e.clientX - r.left;
      const y = e.clientY - r.top;
      cancelAnimationFrame(dfFrame);
      dfFrame = requestAnimationFrame(() => {
        dfField.style.setProperty('--df-x', `${x}px`);
        dfField.style.setProperty('--df-y', `${y}px`);
        dfField.classList.add('df-lit');
      });
    });
    dfBand.addEventListener('pointerleave', () => {
      cancelAnimationFrame(dfFrame);
      dfField.classList.remove('df-lit');
    });
  }

  document.getElementById('back-to-top-btn')?.addEventListener('click', () => {
    window.scrollTo({
      top: 0,
      behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    });
  });

  const subForm = document.getElementById('footer-subscribe-form');
  const subEmail = document.getElementById('df-email');
  const subConsent = document.getElementById('df-consent');
  const subBtn = document.getElementById('df-subscribe-btn');
  const subStatus = document.getElementById('df-subscribe-status');
  let submittingNewsletter = false;

  subForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!subEmail || !subStatus || submittingNewsletter) return;

    const email = String(subEmail.value || '').trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      subStatus.textContent = 'Please enter a valid email address.';
      subStatus.style.color = '#b45309';
      subEmail.focus();
      return;
    }
    if (subConsent && !subConsent.checked) {
      subStatus.textContent = 'Please tick the consent box to receive batch updates.';
      subStatus.style.color = '#b45309';
      subConsent.focus();
      return;
    }

    submittingNewsletter = true;
    const origLabel = subBtn ? subBtn.textContent : 'Subscribe';
    if (subBtn) {
      subBtn.disabled = true;
      subBtn.textContent = 'Saving...';
    }
    subStatus.textContent = '';

    try {
      const { ok, body } = await apiPost('newsletter_subscribe', {
        email,
        consent: subConsent ? subConsent.checked : true,
      });
      if (!ok || !body?.success) {
        subStatus.textContent = body?.message || 'Unable to subscribe right now. Please try again.';
        subStatus.style.color = '#b45309';
        return;
      }
      subStatus.textContent = body.message || 'Subscribed to ACESD batch updates.';
      subStatus.style.color = '#1C5973';
      subForm.reset();
    } catch {
      subStatus.textContent = 'Network error while saving subscription. Please try again.';
      subStatus.style.color = '#b45309';
    } finally {
      submittingNewsletter = false;
      if (subBtn) {
        subBtn.disabled = false;
        subBtn.textContent = origLabel;
      }
    }
  });

  // ───── Syllabus Course Roadmap Flowchart (Mouse Wheel & Drag Scroll when > 4 stages) ─────
  const roadmapTrack = document.getElementById('roadmap-flow-track');
  if (roadmapTrack && roadmapTrack.getAttribute('data-scrollable') === '1') {
    const rmPrevBtn = document.getElementById('roadmap-scroll-prev');
    const rmNextBtn = document.getElementById('roadmap-scroll-next');

    const syncRoadmapButtons = () => {
      if (!rmPrevBtn || !rmNextBtn) return;
      const maxScroll = Math.max(0, roadmapTrack.scrollWidth - roadmapTrack.clientWidth);
      rmPrevBtn.disabled = roadmapTrack.scrollLeft <= 4;
      rmNextBtn.disabled = maxScroll <= 4 || roadmapTrack.scrollLeft >= maxScroll - 4;
    };

    roadmapTrack.addEventListener('scroll', syncRoadmapButtons, { passive: true });
    window.addEventListener('resize', syncRoadmapButtons);
    requestAnimationFrame(syncRoadmapButtons);

    rmPrevBtn?.addEventListener('click', () => {
      roadmapTrack.scrollBy({ left: -310, behavior: 'smooth' });
    });
    rmNextBtn?.addEventListener('click', () => {
      roadmapTrack.scrollBy({ left: 310, behavior: 'smooth' });
    });

    // Translate vertical mouse-wheel rotation into horizontal flowchart scrolling while overflowing
    roadmapTrack.addEventListener('wheel', (e) => {
      if (roadmapTrack.scrollWidth <= roadmapTrack.clientWidth + 2) return;
      if (Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
      const maxScroll = roadmapTrack.scrollWidth - roadmapTrack.clientWidth;
      const atStart = roadmapTrack.scrollLeft <= 0 && e.deltaY < 0;
      const atEnd = roadmapTrack.scrollLeft >= maxScroll - 1 && e.deltaY > 0;
      if (atStart || atEnd) return;
      e.preventDefault();
      roadmapTrack.scrollLeft += e.deltaY * 1.15;
    }, { passive: false });

    // Click-and-drag horizontal panning with mouse
    let isDragging = false;
    let startX = 0;
    let startScrollLeft = 0;

    roadmapTrack.addEventListener('mousedown', (e) => {
      if (e.button !== 0 || roadmapTrack.scrollWidth <= roadmapTrack.clientWidth + 2) return;
      if (e.target.closest('a, button, input, select, textarea')) return;
      isDragging = true;
      startX = e.pageX;
      startScrollLeft = roadmapTrack.scrollLeft;
      roadmapTrack.classList.add('cursor-grabbing', 'select-none');
      roadmapTrack.classList.remove('cursor-grab');
    });

    window.addEventListener('mousemove', (e) => {
      if (!isDragging) return;
      const dx = e.pageX - startX;
      roadmapTrack.scrollLeft = startScrollLeft - dx;
    });

    const stopDrag = () => {
      if (!isDragging) return;
      isDragging = false;
      roadmapTrack.classList.remove('cursor-grabbing', 'select-none');
      roadmapTrack.classList.add('cursor-grab');
    };
    window.addEventListener('mouseup', stopDrag);
    window.addEventListener('mouseleave', stopDrag);
  }

  // ───── Authorized Training Partner Helpers ─────
  const partnerApiUrl = String(appConfig.partnerApiUrl || './api/partner.php');
  const partnerPost = async (action, payload = {}) => {
    const res = await fetch(`${partnerApiUrl}?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify({ ...payload, csrf_token: csrfToken }),
    });
    const json = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
    return { ok: res.ok, status: res.status, body: json };
  };

  const partnerGet = async (action, params = {}) => {
    const qs = new URLSearchParams({ action, ...params });
    const res = await fetch(`${partnerApiUrl}?${qs.toString()}`, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const json = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
    return { ok: res.ok, status: res.status, body: json };
  };

  // Shared centered success modal controller (partner & enrollment pages)
  const bindCenteredSuccessModal = (modalId, closeAttr, copyBtnId, copyTextId, focusTargetEl) => {
    const modal = document.getElementById(modalId);
    if (!modal) return null;
    const closeModal = () => {
      modal.classList.add('hidden');
      modal.classList.remove('flex');
      document.body.style.overflow = '';
      if (focusTargetEl) {
        focusTargetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    };
    const openModal = () => {
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      document.body.style.overflow = 'hidden';
    };
    if (!modal.classList.contains('hidden')) {
      document.body.style.overflow = 'hidden';
    }
    document.querySelectorAll(`[${closeAttr}]`).forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        closeModal();
      });
    });
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal();
    });
    const copyBtn = document.getElementById(copyBtnId);
    copyBtn?.addEventListener('click', async () => {
      const refText = (document.getElementById(copyTextId)?.textContent || '').trim();
      if (!refText) return;
      let copied = false;
      try {
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(refText);
          copied = true;
        }
      } catch {
        copied = false;
      }
      if (!copied) {
        try {
          const ta = document.createElement('textarea');
          ta.value = refText;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.opacity = '0';
          ta.style.pointerEvents = 'none';
          document.body.appendChild(ta);
          ta.select();
          copied = document.execCommand('copy');
          document.body.removeChild(ta);
        } catch {
          copied = false;
        }
      }
      if (copied) {
        const span = copyBtn.querySelector('span');
        if (span) {
          const old = span.textContent;
          span.textContent = 'Copied!';
          setTimeout(() => { span.textContent = old || 'Copy Ref'; }, 1800);
        }
      }
    });
    return openModal;
  };

  // Always bind shared SSR/PRG success modals regardless of form variant ID
  const openPartnerSuccessModal = bindCenteredSuccessModal(
    'partner-success-modal',
    'data-close-partner-modal',
    'partner-modal-copy-btn',
    'partner-modal-ref',
    document.getElementById('partner-form-card')
  );
  const openEnrollSuccessModalGlobal = bindCenteredSuccessModal(
    'enroll-success-modal',
    'data-close-enroll-modal',
    'enroll-modal-copy-btn',
    'enroll-modal-ref',
    document.getElementById('enroll-form-card')
  );

  // ───── Become a Partner Form & Live Directory ─────
  const partnerForm = document.getElementById('partner-application-form');
  if (partnerForm) {
    const pErrEl = document.getElementById('partner-form-error');
    const pCardEl = document.getElementById('partner-form-card');
    const pSuccEl = document.getElementById('partner-success-panel');
    const pSubBtn = document.getElementById('partner-submit-btn');
    let pBusy = false;

    const clearPartnerErrors = () => {
      if (pErrEl) {
        pErrEl.textContent = '';
        pErrEl.classList.add('hidden');
      }
      partnerForm.querySelectorAll('[id^="err-partner-"]').forEach((el) => {
        el.textContent = '';
        el.classList.add('hidden');
      });
    };

    const setPartnerFieldError = (field, msg) => {
      const errNode = document.getElementById(`err-partner-${field}`);
      if (errNode) {
        errNode.textContent = msg;
        errNode.classList.toggle('hidden', !msg);
      }
    };

    partnerForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (pBusy) return;
      clearPartnerErrors();

      const fd = new FormData(partnerForm);
      const payload = {
        institute_name: String(fd.get('institute_name') || '').trim(),
        institute_type: String(fd.get('institute_type') || '').trim(),
        registration_no: String(fd.get('registration_no') || '').trim(),
        contact_person: String(fd.get('contact_person') || '').trim(),
        mobile: String(fd.get('mobile') || '').trim(),
        email: String(fd.get('email') || '').trim(),
        address: String(fd.get('address') || '').trim(),
        city: String(fd.get('city') || '').trim(),
        state: String(fd.get('state') || '').trim(),
        pincode: String(fd.get('pincode') || '').trim(),
        website: String(fd.get('website') || '').trim(),
        message: String(fd.get('message') || '').trim(),
        website_hp: String(fd.get('website_hp') || ''),
        declaration_consent: Boolean(document.getElementById('partner-consent')?.checked),
      };

      const localErrs = {};
      if (!payload.institute_name) localErrs.institute_name = 'Institute name is required.';
      if (!payload.institute_type) localErrs.institute_type = 'Institute type is required.';
      if (!payload.contact_person) localErrs.contact_person = 'Contact person name is required.';
      if (!payload.mobile || payload.mobile.replace(/\D/g, '').length < 10) localErrs.mobile = 'Enter a valid 10-digit mobile number.';
      if (!payload.email || !payload.email.includes('@')) localErrs.email = 'Enter a valid email address.';
      if (!payload.address) localErrs.address = 'Complete address is required.';
      if (!payload.city) localErrs.city = 'City is required.';
      if (!payload.state) localErrs.state = 'State is required.';
      if (!/^\d{6}$/.test(payload.pincode)) localErrs.pincode = 'Enter a valid 6-digit PIN code.';
      if (!payload.declaration_consent) localErrs.declaration_consent = 'Please confirm the declaration and consent.';

      if (Object.keys(localErrs).length > 0) {
        Object.entries(localErrs).forEach(([k, m]) => setPartnerFieldError(k, m));
        if (pErrEl) {
          pErrEl.textContent = 'Please complete all required fields highlighted below.';
          pErrEl.classList.remove('hidden');
        }
        return;
      }

      pBusy = true;
      const origHtml = pSubBtn ? pSubBtn.innerHTML : '';
      if (pSubBtn) {
        pSubBtn.disabled = true;
        pSubBtn.textContent = 'Submitting Application...';
      }

      try {
        const { ok, body } = await partnerPost('partner_inquiry', payload);
        if (!ok || !body?.success || !body?.data?.inquiry_no) {
          if (body?.errors && typeof body.errors === 'object') {
            Object.entries(body.errors).forEach(([k, m]) => setPartnerFieldError(k, String(m)));
          }
          if (pErrEl) {
            pErrEl.textContent = body?.message || 'Unable to submit partner application.';
            pErrEl.classList.remove('hidden');
          }
          return;
        }
        const refEl = document.getElementById('partner-success-ref');
        const msgEl = document.getElementById('partner-success-message');
        const modalEl = document.getElementById('partner-success-modal');
        const modalRefEl = document.getElementById('partner-modal-ref');
        const modalMsgEl = document.getElementById('partner-modal-message');
        const buildMsg = (target) => {
          if (!target) return;
          target.textContent = '';
          target.append(
            document.createTextNode('Thank you. Your authorization application for '),
            (() => { const s = document.createElement('strong'); s.textContent = payload.institute_name; return s; })(),
            document.createTextNode(' has been received for administrative review. Submitting an application does not automatically authorize an institute.')
          );
        };
        if (refEl) refEl.textContent = String(body.data.inquiry_no);
        if (modalRefEl) modalRefEl.textContent = String(body.data.inquiry_no);
        buildMsg(msgEl);
        buildMsg(modalMsgEl);
        partnerForm.reset();
        pCardEl?.classList.add('hidden');
        pSuccEl?.classList.remove('hidden');
        if (modalEl) {
          modalEl.classList.remove('hidden');
          modalEl.classList.add('flex');
          document.body.style.overflow = 'hidden';
        } else {
          pSuccEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      } catch {
        if (pErrEl) {
          pErrEl.textContent = 'Unable to connect to the server. Please try again.';
          pErrEl.classList.remove('hidden');
        }
      } finally {
        pBusy = false;
        if (pSubBtn) {
          pSubBtn.disabled = false;
          pSubBtn.innerHTML = origHtml;
        }
      }
    });

    // Modal already bound unconditionally above
  }

  const dirForm = document.getElementById('directory-search-form');
  const dirResultsEl = document.getElementById('directory-results');
  if (dirForm && dirResultsEl) {
    const renderDirectory = (list) => {
      dirResultsEl.textContent = '';
      if (!Array.isArray(list) || list.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'col-span-full rounded-2xl border border-dashed border-[#d9d6d0] bg-[#f8f7f3]/60 p-8 text-center';
        const p1 = document.createElement('p');
        p1.className = 'text-sm font-medium text-[#171717]';
        p1.textContent = 'No active authorized training institutes match your filters.';
        empty.appendChild(p1);
        dirResultsEl.appendChild(empty);
        return;
      }
      list.forEach((inst) => {
        const card = document.createElement('article');
        card.className = 'flex flex-col justify-between rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3]/45 p-5 transition-shadow hover:shadow-md';
        const top = document.createElement('div');
        const badges = document.createElement('div');
        badges.className = 'flex items-start justify-between gap-2';
        const codeBadge = document.createElement('span');
        codeBadge.className = 'inline-flex items-center rounded-full border border-[#1C5973]/25 bg-[#1C5973]/10 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-[#1C5973]';
        codeBadge.textContent = String(inst.centre_code || '');
        const actBadge = document.createElement('span');
        actBadge.className = 'inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700';
        actBadge.textContent = 'Active Partner';
        badges.append(codeBadge, actBadge);

        const h3 = document.createElement('h3');
        h3.className = 'mt-3 text-lg font-semibold text-[#171717]';
        h3.textContent = String(inst.centre_name || '');

        const loc = document.createElement('p');
        loc.className = 'mt-1 text-xs text-[#74716c]';
        loc.textContent = [inst.city, inst.state].filter(Boolean).join(', ') || 'India';

        top.append(badges, h3, loc);
        if (Array.isArray(inst.authorized_courses) && inst.authorized_courses.length > 0) {
          const pills = document.createElement('div');
          pills.className = 'mt-3 flex flex-wrap gap-1.5';
          inst.authorized_courses.slice(0, 4).forEach((c) => {
            const sp = document.createElement('span');
            sp.className = 'rounded-lg border border-[#d9d6d0] bg-white px-2 py-0.5 text-[11px] font-medium text-[#45433f]';
            sp.textContent = String(c.title || '');
            pills.appendChild(sp);
          });
          top.appendChild(pills);
        }

        const actions = document.createElement('div');
        actions.className = 'mt-5 flex flex-wrap items-center gap-2 border-t border-[#d9d6d0]/70 pt-4';
        const regLink = document.createElement('a');
        regLink.href = `./enroll.php?centre_id=${encodeURIComponent(String(inst.id || ''))}`;
        regLink.className = 'inline-flex h-9.5 flex-1 items-center justify-center gap-1.5 rounded-full bg-[#1C5973] px-3.5 text-xs font-medium text-white transition hover:bg-[#17485d]';
        regLink.textContent = 'Register at this Institute';
        actions.appendChild(regLink);
        if (inst.centre_code) {
          const verLink = document.createElement('a');
          verLink.href = `./verify-institute.php?code=${encodeURIComponent(String(inst.centre_code))}`;
          verLink.className = 'inline-flex h-9.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-white px-3 text-xs font-medium text-[#171717] hover:border-[#1C5973]';
          verLink.textContent = 'Verify';
          actions.appendChild(verLink);
        }
        card.append(top, actions);
        dirResultsEl.appendChild(card);
      });
    };

    dirForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(dirForm);
      const { ok, body } = await partnerGet('directory', {
        search: String(fd.get('search') || '').trim(),
        city: String(fd.get('city') || '').trim(),
        state: String(fd.get('state') || '').trim(),
        course_id: String(fd.get('course_id') || '0'),
      });
      if (ok && body?.success && body?.data?.institutes) {
        renderDirectory(body.data.institutes);
      }
    });
  }

  // ───── Two-Tab Student Registration (enroll.php) ─────
  const selfRegForm = document.getElementById('enroll-self-form');
  const instRegForm = document.getElementById('enroll-institute-form');
  if (selfRegForm || instRegForm) {
    const tabButtons = document.querySelectorAll('[data-reg-tab]');
    const selfPanel = document.getElementById('tab-panel-self');
    const instPanel = document.getElementById('tab-panel-institute');
    const enrollErrEl = document.getElementById('enroll-form-error');
    const enrollCardEl = document.getElementById('enroll-form-card');
    const enrollSuccEl = document.getElementById('enroll-success-panel');
    const openEnrollSuccessModal = openEnrollSuccessModalGlobal;
    const showEnrollModal = ({ mode, kicker, title, refLabel, refVal, courseTitle, statusText, note, msgNodes }) => {
      const mKicker = document.getElementById('enroll-modal-kicker');
      const mTitle = document.getElementById('enroll-modal-title');
      const mMsg = document.getElementById('enroll-modal-message');
      const mRefLbl = document.getElementById('enroll-modal-ref-label');
      const mRef = document.getElementById('enroll-modal-ref');
      const mCourse = document.getElementById('enroll-modal-course');
      const mBadge = document.getElementById('enroll-modal-status-badge');
      const mNote = document.getElementById('enroll-modal-note');
      if (mKicker) mKicker.textContent = kicker;
      if (mTitle) mTitle.textContent = title;
      if (mRefLbl) mRefLbl.textContent = refLabel;
      if (mRef) mRef.textContent = refVal;
      if (mCourse) mCourse.textContent = courseTitle;
      if (mNote) mNote.textContent = note;
      if (mMsg) {
        mMsg.textContent = '';
        mMsg.append(...msgNodes);
      }
      if (mBadge) {
        const isInst = mode === 'institute';
        mBadge.className = `inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${isInst ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`;
        const dot = mBadge.querySelector('span:first-child');
        const txt = mBadge.querySelector('span:last-child');
        if (dot) dot.className = `size-1.5 rounded-full ${isInst ? 'bg-emerald-600' : 'bg-amber-600'}`;
        if (txt) txt.textContent = statusText;
      }
      if (openEnrollSuccessModal) openEnrollSuccessModal();
    };
    const strongText = (txt) => {
      const el = document.createElement('strong');
      el.textContent = txt;
      return el;
    };
    const enrollCoursesEl = document.getElementById('acesd-enroll-courses-data');
    let courseMetaMap = {};
    if (enrollCoursesEl) {
      try {
        courseMetaMap = JSON.parse(enrollCoursesEl.textContent || '{}') || {};
      } catch {
        courseMetaMap = {};
      }
    }

    const syncRightSummary = (cidStr) => {
      const meta = courseMetaMap[String(cidStr || '')];
      if (!meta) return;
      const titleEl = document.getElementById('summary-title');
      if (titleEl) titleEl.textContent = meta.title || '';
      const codeEl = document.getElementById('summary-code');
      if (codeEl) {
        codeEl.textContent = meta.course_code || '';
        codeEl.classList.toggle('hidden', !meta.course_code);
      }
      const durEl = document.getElementById('summary-duration');
      const durRow = document.getElementById('summary-duration-row');
      if (durEl && durRow) {
        durEl.textContent = meta.duration || '';
        durRow.classList.toggle('hidden', !meta.duration);
        durRow.classList.toggle('flex', Boolean(meta.duration));
      }
      const feeEl = document.getElementById('summary-final-fee');
      if (feeEl) feeEl.textContent = meta.payable_formatted || '';
      const sylEl = document.getElementById('summary-syllabus-link');
      if (sylEl && meta.syllabus_url) sylEl.href = meta.syllabus_url;
    };

    tabButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const mode = btn.getAttribute('data-reg-tab');
        tabButtons.forEach((b) => {
          const active = b.getAttribute('data-reg-tab') === mode;
          b.setAttribute('aria-selected', active ? 'true' : 'false');
          b.className = active
            ? 'flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs font-semibold text-[#1C5973] shadow-xs transition sm:text-sm'
            : 'flex cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-semibold text-[#74716c] transition hover:text-[#171717] sm:text-sm';
        });
        selfPanel?.classList.toggle('hidden', mode !== 'self');
        instPanel?.classList.toggle('hidden', mode !== 'institute');
        if (enrollErrEl) {
          enrollErrEl.textContent = '';
          enrollErrEl.classList.add('hidden');
        }
      });
    });

    if (selfRegForm) {
      const centreSelect = document.getElementById('self-centre-id');
      const centreCodeInput = document.getElementById('self-centre-code');
      const courseSelect = document.getElementById('self-course-id');
      const selfSubBtn = document.getElementById('enroll-self-submit');
      let selfBusy = false;

      courseSelect?.addEventListener('change', () => syncRightSummary(courseSelect.value));

      centreSelect?.addEventListener('change', async () => {
        const selectedOpt = centreSelect.options[centreSelect.selectedIndex];
        const codeVal = selectedOpt?.getAttribute('data-centre-code') || '';
        if (centreCodeInput) centreCodeInput.value = codeVal;

        const cid = Number(centreSelect.value || 0);
        if (!cid || !courseSelect) return;

        courseSelect.disabled = true;
        const origOpts = courseSelect.innerHTML;
        courseSelect.innerHTML = '<option value="">Loading authorized courses...</option>';
        try {
          const { ok, body } = await partnerGet('authorized_courses', { centre_id: String(cid) });
          if (ok && body?.success && body?.data) {
            if (centreCodeInput && body.data.centre_code) {
              centreCodeInput.value = String(body.data.centre_code);
            }
            const list = Array.isArray(body.data.courses) ? body.data.courses : [];
            courseSelect.textContent = '';
            if (list.length === 0) {
              const opt = document.createElement('option');
              opt.value = '';
              opt.textContent = 'No authorized courses assigned to this institute yet';
              courseSelect.appendChild(opt);
            } else {
              list.forEach((c) => {
                const opt = document.createElement('option');
                opt.value = String(c.id);
                opt.textContent = c.course_code ? `${c.title} (${c.course_code})` : String(c.title);
                courseSelect.appendChild(opt);
              });
              syncRightSummary(courseSelect.value);
            }
          } else {
            courseSelect.innerHTML = origOpts;
          }
        } catch {
          courseSelect.innerHTML = origOpts;
        } finally {
          courseSelect.disabled = false;
        }
      });

      selfRegForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (selfBusy) return;
        selfRegForm.querySelectorAll('[id^="err-self-"]').forEach((el) => {
          el.textContent = '';
          el.classList.add('hidden');
        });
        if (enrollErrEl) {
          enrollErrEl.textContent = '';
          enrollErrEl.classList.add('hidden');
        }

        const fd = new FormData(selfRegForm);
        const payload = {
          centre_id: Number(fd.get('centre_id') || 0),
          course_id: Number(fd.get('course_id') || 0),
          full_name: String(fd.get('full_name') || '').trim(),
          email: String(fd.get('email') || '').trim(),
          mobile: String(fd.get('mobile') || '').trim(),
          date_of_birth: String(fd.get('date_of_birth') || '').trim(),
          gender: String(fd.get('gender') || '').trim(),
          address: String(fd.get('address') || '').trim(),
          city: String(fd.get('city') || '').trim(),
          state: String(fd.get('state') || '').trim(),
          pincode: String(fd.get('pincode') || '').trim(),
          idempotency_key: String(fd.get('idempotency_key') || ''),
          website_hp: String(fd.get('website_hp') || ''),
          declaration_consent: Boolean(document.getElementById('self-consent')?.checked),
        };

        selfBusy = true;
        const origHtml = selfSubBtn ? selfSubBtn.innerHTML : '';
        if (selfSubBtn) {
          selfSubBtn.disabled = true;
          selfSubBtn.textContent = 'Submitting Registration...';
        }
        try {
          const { ok, body } = await partnerPost('self_registration', payload);
          if (!ok || !body?.success || !body?.data?.application_no) {
            if (body?.errors && typeof body.errors === 'object') {
              Object.entries(body.errors).forEach(([k, m]) => {
                const errNode = document.getElementById(`err-self-${k}`);
                if (errNode) {
                  errNode.textContent = String(m);
                  errNode.classList.remove('hidden');
                }
              });
            }
            if (enrollErrEl) {
              enrollErrEl.textContent = body?.message || 'Unable to submit registration inquiry.';
              enrollErrEl.classList.remove('hidden');
            }
            return;
          }
          const selCourseText = (courseSelect?.options[courseSelect.selectedIndex]?.textContent || 'Authorized Course').trim();
          const selInstText = (centreSelect?.options[centreSelect.selectedIndex]?.textContent || 'Authorized Institute').trim();
          const msgEl = document.getElementById('enroll-success-message');
          const refLabel = document.getElementById('enroll-success-ref-label');
          const refEl = document.getElementById('enroll-success-ref');
          const cEl = document.getElementById('enroll-success-course');
          if (refLabel) refLabel.textContent = 'Application Reference No.';
          if (refEl) refEl.textContent = String(body.data.application_no);
          if (cEl) cEl.textContent = selCourseText;
          if (msgEl) msgEl.textContent = `Thank you, ${payload.full_name}. Your Self Registration inquiry for ${selCourseText} has been submitted to ${selInstText}.`;
          selfRegForm.reset();
          enrollCardEl?.classList.add('hidden');
          enrollSuccEl?.classList.remove('hidden');
          showEnrollModal({
            mode: 'self',
            kicker: 'Registration Recorded',
            title: 'Registration Request Submitted',
            refLabel: 'Application Reference No.',
            refVal: String(body.data.application_no),
            courseTitle: selCourseText,
            statusText: 'Pending Review',
            note: 'Please save your Application Reference No. Your selected Authorized Training Institute will verify and confirm your enrollment.',
            msgNodes: [
              document.createTextNode('Thank you, '),
              strongText(payload.full_name),
              document.createTextNode('. Your self-registration inquiry for '),
              strongText(selCourseText),
              document.createTextNode(' has been routed to '),
              strongText(selInstText),
              document.createTextNode('.'),
            ],
          });
        } catch {
          if (enrollErrEl) {
            enrollErrEl.textContent = 'Network error while submitting registration.';
            enrollErrEl.classList.remove('hidden');
          }
        } finally {
          selfBusy = false;
          if (selfSubBtn) {
            selfSubBtn.disabled = false;
            selfSubBtn.innerHTML = origHtml;
          }
        }
      });
    }

    if (instRegForm) {
      const instCourseSel = document.getElementById('inst-course-id');
      const instSubBtn = document.getElementById('enroll-inst-submit');
      let instBusy = false;

      instCourseSel?.addEventListener('change', () => syncRightSummary(instCourseSel.value));

      instRegForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (instBusy) return;
        instRegForm.querySelectorAll('[id^="err-inst-"]').forEach((el) => {
          el.textContent = '';
          el.classList.add('hidden');
        });
        if (enrollErrEl) {
          enrollErrEl.textContent = '';
          enrollErrEl.classList.add('hidden');
        }

        const fd = new FormData(instRegForm);
        const payload = {
          course_id: Number(fd.get('course_id') || 0),
          batch_name: String(fd.get('batch_name') || '').trim(),
          full_name: String(fd.get('full_name') || '').trim(),
          email: String(fd.get('email') || '').trim(),
          mobile: String(fd.get('mobile') || '').trim(),
          date_of_birth: String(fd.get('date_of_birth') || '').trim(),
          gender: String(fd.get('gender') || '').trim(),
          address: String(fd.get('address') || '').trim(),
          city: String(fd.get('city') || '').trim(),
          state: String(fd.get('state') || '').trim(),
          pincode: String(fd.get('pincode') || '').trim(),
          declaration_consent: Boolean(document.getElementById('inst-consent')?.checked),
        };

        instBusy = true;
        const origHtml = instSubBtn ? instSubBtn.innerHTML : '';
        if (instSubBtn) {
          instSubBtn.disabled = true;
          instSubBtn.textContent = 'Registering Student...';
        }
        try {
          const { ok, body } = await partnerPost('institute_registration', payload);
          if (!ok || !body?.success || !body?.data?.student_id) {
            if (body?.errors && typeof body.errors === 'object') {
              Object.entries(body.errors).forEach(([k, m]) => {
                const errNode = document.getElementById(`err-inst-${k}`);
                if (errNode) {
                  errNode.textContent = String(m);
                  errNode.classList.remove('hidden');
                }
              });
            }
            if (enrollErrEl) {
              enrollErrEl.textContent = body?.message || 'Unable to register student.';
              enrollErrEl.classList.remove('hidden');
            }
            return;
          }
          const selCourseText = (instCourseSel?.options[instCourseSel.selectedIndex]?.textContent || 'Authorized Course').trim();
          const msgEl = document.getElementById('enroll-success-message');
          const refLabel = document.getElementById('enroll-success-ref-label');
          const refEl = document.getElementById('enroll-success-ref');
          const cEl = document.getElementById('enroll-success-course');
          if (refLabel) refLabel.textContent = 'Student ID / Enrollment No.';
          if (refEl) refEl.textContent = `${body.data.student_id} (${body.data.enrollment_no})`;
          if (cEl) cEl.textContent = selCourseText;
          if (msgEl) msgEl.textContent = `${payload.full_name} has been registered by ${body.data.centre_name} (${body.data.centre_code}) under Institute Registration source.`;
          instRegForm.reset();
          enrollCardEl?.classList.add('hidden');
          enrollSuccEl?.classList.remove('hidden');
          showEnrollModal({
            mode: 'institute',
            kicker: 'Enrollment Completed',
            title: 'Student Registered Successfully',
            refLabel: 'Student ID / Enrollment No.',
            refVal: `${body.data.student_id} (${body.data.enrollment_no})`,
            courseTitle: selCourseText,
            statusText: 'Officially Enrolled',
            note: 'The student record and course enrollment are now active in both your Institute Portal and the central ACESD registry.',
            msgNodes: [
              strongText(payload.full_name),
              document.createTextNode(' has been officially enrolled under '),
              strongText(`${body.data.centre_name} (${body.data.centre_code})`),
              document.createTextNode(' for '),
              strongText(selCourseText),
              document.createTextNode('.'),
            ],
          });
        } catch {
          if (enrollErrEl) {
            enrollErrEl.textContent = 'Network error while registering student.';
            enrollErrEl.classList.remove('hidden');
          }
        } finally {
          instBusy = false;
          if (instSubBtn) {
            instSubBtn.disabled = false;
            instSubBtn.innerHTML = origHtml;
          }
        }
      });
    }
  }
});
