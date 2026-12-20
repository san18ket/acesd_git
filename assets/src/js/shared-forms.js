/**
 * Shared Form Widgets (Photo Upload Preview/Replace/Remove & Institute-Course Selector)
 * Externalized into Vite bundles so CSP script-src 'self' executes them safely everywhere.
 */

function initPhotoWidget(root) {
  if (!root || root.dataset.photoInit === '1') return;
  root.dataset.photoInit = '1';

  const input      = root.querySelector('.js-photo-input');
  const zone       = root.querySelector('.acesd-photo-box');
  const triggerBtn = root.querySelector('.js-photo-trigger');
  const removeBtn  = root.querySelector('.js-photo-remove');
  const prefix     = root.getAttribute('data-photo-widget');
  const img        = document.getElementById(prefix + '_img');
  const avatar     = document.getElementById(prefix + '_avatar');
  const meta       = document.getElementById(prefix + '_meta');
  const nameEl     = document.getElementById(prefix + '_name');
  const sizeEl     = document.getElementById(prefix + '_size');
  const removeFlag = document.getElementById(prefix + '_remove_flag');
  const errEl      = document.getElementById(prefix + '_err');
  const maxBytes   = parseInt(root.getAttribute('data-max-bytes') || '2097152', 10) || 2097152;
  let activeObjUrl = null;

  function clearErr() {
    if (errEl) { errEl.textContent = ''; errEl.classList.add('hidden'); }
    if (zone) { zone.classList.remove('border-rose-400', 'bg-rose-50/40'); }
  }
  function showErr(msg) {
    if (errEl) { errEl.textContent = msg; errEl.classList.remove('hidden'); }
    if (zone) { zone.classList.add('border-rose-400', 'bg-rose-50/40'); }
  }
  function setPreview(url, fileName, fileSizeText, isExisting) {
    if (img) {
      img.src = url;
      img.classList.remove('hidden');
    }
    if (avatar) { avatar.classList.add('hidden'); avatar.classList.remove('flex'); }
    const triggerLabel = triggerBtn?.querySelector('span');
    if (triggerLabel) triggerLabel.textContent = 'Replace Photo';
    if (removeBtn) { removeBtn.classList.remove('hidden'); removeBtn.classList.add('inline-flex'); }
    if (meta) {
      meta.innerHTML = isExisting
        ? '<span class="font-semibold text-emerald-700">Current photograph on file</span>'
        : '<span class="font-semibold text-emerald-700">New photograph ready to upload</span>';
    }
    if (nameEl) {
      if (fileName) { nameEl.textContent = fileName; nameEl.classList.remove('hidden'); }
      else { nameEl.textContent = ''; nameEl.classList.add('hidden'); }
    }
    if (sizeEl) {
      if (fileSizeText) { sizeEl.textContent = fileSizeText; sizeEl.classList.remove('hidden'); }
      else { sizeEl.textContent = ''; sizeEl.classList.add('hidden'); }
    }
  }
  function resetToEmpty() {
    if (activeObjUrl) { URL.revokeObjectURL(activeObjUrl); activeObjUrl = null; }
    if (input) input.value = '';
    if (img) { img.removeAttribute('src'); img.classList.add('hidden'); }
    if (avatar) { avatar.classList.remove('hidden'); avatar.classList.add('flex'); }
    const triggerLabel = triggerBtn?.querySelector('span');
    if (triggerLabel) triggerLabel.textContent = 'Upload Photo';
    if (removeBtn) { removeBtn.classList.add('hidden'); removeBtn.classList.remove('inline-flex'); }
    if (meta) meta.textContent = 'Click upload or drag & drop an image file here (recommended max 2 MB).';
    if (nameEl) { nameEl.textContent = ''; nameEl.classList.add('hidden'); }
    if (sizeEl) { sizeEl.textContent = ''; sizeEl.classList.add('hidden'); }
  }
  function handleFile(file) {
    clearErr();
    if (!file) return;
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const extOk = /\.(jpe?g|png|webp)$/i.test(file.name || '');
    if (!allowedTypes.includes(file.type) && !extOk) {
      showErr('Invalid file type. Please choose a JPG, PNG, or WEBP image.');
      resetToEmpty();
      return;
    }
    if (file.size > maxBytes) {
      showErr('File size exceeds 2 MB limit. Please select a smaller image.');
      resetToEmpty();
      return;
    }
    if (removeFlag) removeFlag.value = '0';
    if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
    activeObjUrl = URL.createObjectURL(file);
    const kb = Math.max(1, Math.round(file.size / 1024)) + ' KB';
    setPreview(activeObjUrl, file.name, kb, false);
  }

  triggerBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    input?.click();
  });
  zone?.addEventListener('click', (e) => {
    if (e.target.closest('button')) return;
    input?.click();
  });
  input?.addEventListener('change', () => {
    if (input.files && input.files[0]) handleFile(input.files[0]);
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
      zone.classList.add('border-[#1C5973]', 'bg-sky-50/60');
    });
  });
  ['dragleave', 'drop'].forEach((evName) => {
    zone?.addEventListener(evName, (e) => {
      e.preventDefault();
      zone.classList.remove('border-[#1C5973]', 'bg-sky-50/60');
    });
  });
  zone?.addEventListener('drop', (e) => {
    const dt = e.dataTransfer;
    if (dt && dt.files && dt.files[0] && input) {
      try {
        const transfer = new DataTransfer();
        transfer.items.add(dt.files[0]);
        input.files = transfer.files;
      } catch (_) {}
      handleFile(dt.files[0]);
    }
  });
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
