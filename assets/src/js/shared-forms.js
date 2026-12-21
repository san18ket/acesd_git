/**
 * Shared Form Widgets (Photo Upload Preview/Replace/Remove & Institute-Course Selector)
 * Externalized into Vite bundles so CSP script-src 'self' executes them safely everywhere.
 */

function initPhotoWidget(root) {
  if (!root || root.dataset.photoInit === '1') return;
  root.dataset.photoInit = '1';

  const input       = root.querySelector('.js-photo-input');
  const zone        = root.querySelector('.acesd-photo-box');
  const triggerBtn  = root.querySelector('.js-photo-trigger');
  const removeBtn   = root.querySelector('.js-photo-remove');
  const prefix      = root.getAttribute('data-photo-widget');
  const idleTitle   = root.getAttribute('data-idle-title') || 'Drag & drop your photograph here';
  const emptyWrap   = document.getElementById(prefix + '_empty');
  const previewWrap = document.getElementById(prefix + '_preview');
  const titleEl     = document.getElementById(prefix + '_title');
  const img         = document.getElementById(prefix + '_img');
  const meta        = document.getElementById(prefix + '_meta');
  const nameEl      = document.getElementById(prefix + '_name');
  const sizeEl      = document.getElementById(prefix + '_size');
  const removeFlag  = document.getElementById(prefix + '_remove_flag');
  const errEl       = document.getElementById(prefix + '_err');
  const maxBytes    = parseInt(root.getAttribute('data-max-bytes') || '2097152', 10) || 2097152;
  let activeObjUrl  = null;
  let dragDepth     = 0;

  const formatBytes = (bytes) => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  };

  function clearErr() {
    if (errEl) { errEl.textContent = ''; errEl.classList.add('hidden'); }
    zone?.classList.remove('is-invalid');
  }
  function showErr(msg) {
    if (errEl) { errEl.textContent = msg; errEl.classList.remove('hidden'); }
    zone?.classList.add('is-invalid');
  }
  function setPreview(url, fileName, fileSizeNum, isExisting) {
    if (img) {
      img.onload = () => {
        if (!isExisting && sizeEl && fileSizeNum && img.naturalWidth && img.naturalHeight) {
          sizeEl.textContent = `${formatBytes(fileSizeNum)} · ${img.naturalWidth} × ${img.naturalHeight} px`;
        }
      };
      img.src = url;
    }
    if (nameEl) {
      nameEl.textContent = fileName || (isExisting ? 'Current Photograph' : 'photograph.jpg');
    }
    if (meta) {
      meta.textContent = isExisting ? 'Saved on file' : 'Ready to upload';
      meta.className = 'acesd-dz-badge ' + (isExisting ? 'acesd-dz-badge--saved' : 'acesd-dz-badge--ready');
    }
    if (sizeEl) {
      if (!isExisting && fileSizeNum) {
        sizeEl.textContent = formatBytes(fileSizeNum);
        sizeEl.classList.remove('hidden');
      } else {
        sizeEl.textContent = '';
        sizeEl.classList.add('hidden');
      }
    }
    emptyWrap?.classList.add('hidden');
    previewWrap?.classList.remove('hidden');
    zone?.classList.add('has-file');
  }
  function resetToEmpty() {
    if (activeObjUrl) { URL.revokeObjectURL(activeObjUrl); activeObjUrl = null; }
    if (input) input.value = '';
    if (img) { img.onload = null; img.removeAttribute('src'); }
    if (nameEl) nameEl.textContent = '';
    if (sizeEl) { sizeEl.textContent = ''; sizeEl.classList.add('hidden'); }
    if (titleEl) titleEl.textContent = idleTitle;
    previewWrap?.classList.add('hidden');
    emptyWrap?.classList.remove('hidden');
    zone?.classList.remove('has-file', 'is-dragover');
  }
  function handleFile(file, assignToInput = false) {
    clearErr();
    if (!file) {
      resetToEmpty();
      return;
    }
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const extOk = /\.(jpe?g|png|webp)$/i.test(file.name || '');
    const typeOk = allowedTypes.includes((file.type || '').toLowerCase()) || ((file.type || '') === '' && extOk);
    if (!typeOk) {
      resetToEmpty();
      showErr('Invalid file type. Please choose a JPG, PNG, or WEBP image.');
      return;
    }
    if (file.size <= 0 || file.size > maxBytes) {
      resetToEmpty();
      showErr('File size exceeds 2 MB limit. Please select a smaller image.');
      return;
    }
    if (assignToInput && input) {
      try {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
      } catch (_) {}
    }
    if (removeFlag) removeFlag.value = '0';
    if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
    activeObjUrl = URL.createObjectURL(file);
    setPreview(activeObjUrl, file.name, file.size, false);
  }

  triggerBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    input?.click();
  });
  zone?.addEventListener('click', (e) => {
    if (e.target.closest('.js-photo-trigger') || e.target.closest('.js-photo-remove')) return;
    if (!zone.classList.contains('has-file')) {
      input?.click();
    }
  });
  zone?.addEventListener('keydown', (e) => {
    if ((e.key === 'Enter' || e.key === ' ') && !zone.classList.contains('has-file')) {
      e.preventDefault();
      input?.click();
    }
  });
  input?.addEventListener('change', () => {
    if (input.files && input.files[0]) handleFile(input.files[0], false);
  });
  removeBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    clearErr();
    if (removeFlag) removeFlag.value = '1';
    resetToEmpty();
  });
  ['dragenter', 'dragover'].forEach((evName) => {
    zone?.addEventListener(evName, (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (evName === 'dragenter') dragDepth++;
      zone.classList.add('is-dragover');
      if (titleEl && !zone.classList.contains('has-file')) {
        titleEl.textContent = 'Drop photograph here';
      }
    });
  });
  ['dragleave', 'dragend'].forEach((evName) => {
    zone?.addEventListener(evName, (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (evName === 'dragleave') dragDepth = Math.max(0, dragDepth - 1);
      if (dragDepth === 0 || evName === 'dragend') {
        zone.classList.remove('is-dragover');
        if (titleEl && !zone.classList.contains('has-file')) {
          titleEl.textContent = idleTitle;
        }
      }
    });
  });
  zone?.addEventListener('drop', (e) => {
    e.preventDefault();
    e.stopPropagation();
    dragDepth = 0;
    zone.classList.remove('is-dragover');
    if (titleEl && !zone.classList.contains('has-file')) {
      titleEl.textContent = idleTitle;
    }
    const dt = e.dataTransfer;
    if (dt && dt.files && dt.files[0]) {
      handleFile(dt.files[0], true);
    }
  });
  if (!window.__acesdPhotoDropGuard) {
    window.__acesdPhotoDropGuard = true;
    ['dragover', 'drop'].forEach((evName) => {
      window.addEventListener(evName, (e) => {
        if (!e.target?.closest?.('.acesd-dz')) {
          e.preventDefault();
        }
      });
    });
  }
}

function initStudentInstituteCourseSelect() {
  const dataEl    = document.getElementById('stu-course-map-data');
  const centreSel = document.getElementById('stu_centre_id');
  const courseSel = document.getElementById('stu_course_id');
  if (!dataEl || !centreSel || !courseSel || centreSel.dataset.courseSyncInit === '1') return;
  centreSel.dataset.courseSyncInit = '1';

  let parsed = {};
  try {
    parsed = JSON.parse(dataEl.textContent || '{}');
  } catch {
    return;
  }
  const courseMap = parsed.courseMap || {};
  const preselectedCourseId = String(parsed.preselectedCourseId || '');

  function syncCourses(keepSelected) {
    const cid = String(centreSel.value || '');
    const list = Array.isArray(courseMap[cid]) ? courseMap[cid] : [];
    const targetVal = keepSelected ? (preselectedCourseId || String(courseSel.value || '')) : '';
    courseSel.innerHTML = '';
    if (!cid) {
      const o = document.createElement('option');
      o.value = '';
      o.textContent = '-- Select Institute First --';
      courseSel.appendChild(o);
      return;
    }
    if (list.length === 0) {
      const o = document.createElement('option');
      o.value = '';
      o.textContent = 'No authorized courses available for this institute';
      courseSel.appendChild(o);
      return;
    }
    const def = document.createElement('option');
    def.value = '';
    def.textContent = '-- Select Authorized Course --';
    courseSel.appendChild(def);
    list.forEach((item) => {
      const o = document.createElement('option');
      o.value = String(item.id);
      o.textContent = item.title + (item.course_code ? ' (' + item.course_code + ')' : '');
      if (targetVal && String(item.id) === targetVal) {
        o.selected = true;
      }
      courseSel.appendChild(o);
    });
  }

  centreSel.addEventListener('change', () => syncCourses(false));
  if (centreSel.value && courseSel.options.length <= 1) {
    syncCourses(true);
  }
}

function initCourseMultiselect(root) {
  const trigger = root.querySelector('[data-ms-trigger]');
  const panel = root.querySelector('[data-ms-panel]');
  const chipsWrap = root.querySelector('[data-ms-chips]');
  const placeholder = root.querySelector('[data-ms-placeholder]');
  const countBadge = root.querySelector('[data-ms-count]');
  const chevron = root.querySelector('[data-ms-chevron]');
  const searchInput = root.querySelector('[data-ms-search]');
  const selectAllBtn = root.querySelector('[data-ms-select-all]');
  const clearBtn = root.querySelector('[data-ms-clear]');
  const emptyMsg = root.querySelector('[data-ms-empty]');
  const options = Array.from(root.querySelectorAll('[data-ms-option]'));
  if (!trigger || !panel || !chipsWrap || options.length === 0) return;

  const setOpen = (open) => {
    panel.classList.toggle('hidden', !open);
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (chevron) chevron.style.transform = open ? 'rotate(180deg)' : '';
    if (open && searchInput) {
      setTimeout(() => searchInput.focus(), 20);
    }
  };

  const syncChips = () => {
    chipsWrap.querySelectorAll('[data-ms-chip]').forEach((el) => el.remove());
    let checkedCount = 0;

    options.forEach((opt) => {
      const cb = opt.querySelector('input[type="checkbox"]');
      if (!cb) return;
      opt.classList.toggle('bg-[#1C5973]/8', cb.checked);
      opt.classList.toggle('is-selected', cb.checked);
      if (cb.checked) {
        checkedCount += 1;
        const chip = document.createElement('span');
        chip.setAttribute('data-ms-chip', '');
        chip.className = 'ms-chip inline-flex max-w-full items-center gap-1 rounded-lg bg-[#1C5973]/10 px-2.5 py-1 text-xs font-semibold text-[#1C5973]';
        const txt = document.createElement('span');
        txt.className = 'truncate';
        txt.textContent = opt.getAttribute('data-ms-label') || '';
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.setAttribute('aria-label', `Remove ${txt.textContent}`);
        rm.className = 'ml-0.5 inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#1C5973]/80 transition hover:bg-[#1C5973]/20 hover:text-[#1C5973]';
        rm.textContent = '×';
        rm.addEventListener('click', (e) => {
          e.stopPropagation();
          cb.checked = false;
          syncChips();
        });
        chip.append(txt, rm);
        chipsWrap.appendChild(chip);
      }
    });

    if (placeholder) placeholder.classList.toggle('hidden', checkedCount > 0);
    if (countBadge) {
      countBadge.classList.toggle('hidden', checkedCount === 0);
      countBadge.textContent = `${checkedCount} selected`;
    }
  };

  const applyFilter = () => {
    const q = (searchInput?.value || '').trim().toLowerCase();
    let visible = 0;
    options.forEach((opt) => {
      const hay = opt.getAttribute('data-ms-search-text') || '';
      const show = !q || hay.includes(q);
      opt.classList.toggle('hidden', !show);
      if (show) visible += 1;
    });
    if (emptyMsg) emptyMsg.classList.toggle('hidden', visible > 0);
  };

  trigger.addEventListener('click', () => {
    const isOpen = !panel.classList.contains('hidden');
    setOpen(!isOpen);
  });

  trigger.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      const isOpen = !panel.classList.contains('hidden');
      setOpen(!isOpen);
    } else if (e.key === 'Escape') {
      setOpen(false);
    }
  });

  panel.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      setOpen(false);
      trigger.focus();
    }
  });

  options.forEach((opt) => {
    const cb = opt.querySelector('input[type="checkbox"]');
    if (cb) cb.addEventListener('change', syncChips);
  });

  if (searchInput) {
    searchInput.addEventListener('input', applyFilter);
    searchInput.addEventListener('click', (e) => e.stopPropagation());
  }

  selectAllBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    options.forEach((opt) => {
      if (opt.classList.contains('hidden')) return;
      const cb = opt.querySelector('input[type="checkbox"]');
      if (cb) cb.checked = true;
    });
    syncChips();
  });

  clearBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    options.forEach((opt) => {
      const cb = opt.querySelector('input[type="checkbox"]');
      if (cb) cb.checked = false;
    });
    syncChips();
  });

  document.addEventListener('click', (e) => {
    if (!root.contains(e.target)) {
      setOpen(false);
    }
  });

  syncChips();
}

export function initSharedForms() {
  document.querySelectorAll('[data-photo-widget]').forEach(initPhotoWidget);
  document.querySelectorAll('[data-course-multiselect]').forEach(initCourseMultiselect);
  initStudentInstituteCourseSelect();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initSharedForms);
} else {
  initSharedForms();
}
