/**
 * ACESD Unified Registration, Wizard, Live Camera & Modal Engine
 * Single reusable CSP-safe module (bundled via Vite, zero external libraries).
 *
 * Modules:
 *  1. Strict Photo Uploader (data-photo-state="empty|preview|saved")
 *  2. Real Live Camera Modal via navigator.mediaDevices.getUserMedia()
 *  3. Reusable 4-Step Registration Wizard + Dynamic Review Summary
 *  4. Live Form Completion Percentage Calculator (independent of step number)
 *  5. Searchable Institute Picker (Direct ACESD + Authorized Institutes)
 *  6. Searchable Course Multi-Select
 *  7. Submit Loading Guard, Unsaved Warning, Reset Confirmation
 *  8. Accessible Success Modal Controller (Focus Trap, Escape, Copy Ref)
 *  9. Public Navbar Account Dropdown
 */

function dispatchProgressUpdate(el) {
  const form = el?.closest?.('form');
  if (form) form.dispatchEvent(new CustomEvent('acesd:progress-refresh', { bubbles: false }));
}

/* ──────────────────────────────────────────────────────────────────────────
 * 1. Live Camera Modal (Singleton, Lazy-Mounted, Real getUserMedia Stream)
 * ────────────────────────────────────────────────────────────────────────── */
const CameraModal = (() => {
  let modalEl = null;
  let videoEl = null;
  let previewImg = null;
  let statusEl = null;
  let errTextEl = null;
  let captureBtn = null;
  let retakeBtn = null;
  let useBtn = null;
  let switchBtn = null;
  let fallbackChooseBtn = null;

  let activeStream = null;
  let facingMode = 'user';
  let capturedBlob = null;
  let capturedUrl = null;
  let onConfirmCb = null;
  let onChooseFallbackCb = null;

  function stopTracks() {
    if (activeStream) {
      activeStream.getTracks().forEach((t) => {
        try { t.stop(); } catch (_) {}
      });
      activeStream = null;
    }
    if (videoEl) {
      videoEl.srcObject = null;
    }
  }

  function revokeCapture() {
    if (capturedUrl) {
      URL.revokeObjectURL(capturedUrl);
      capturedUrl = null;
    }
    capturedBlob = null;
    if (previewImg) previewImg.removeAttribute('src');
  }

  function setMode(mode, msg = '') {
    if (!modalEl) return;
    modalEl.setAttribute('data-cam-mode', mode);
    if (statusEl && msg) statusEl.textContent = msg;
    const isLive = mode === 'live';
    const isCap = mode === 'captured';
    captureBtn?.classList.toggle('hidden', !isLive);
    switchBtn?.classList.toggle('hidden', !isLive);
    retakeBtn?.classList.toggle('hidden', !isCap);
    useBtn?.classList.toggle('hidden', !isCap);
    fallbackChooseBtn?.classList.toggle('hidden', mode !== 'error');
  }

  function close() {
    stopTracks();
    revokeCapture();
    if (modalEl) {
      modalEl.classList.remove('is-open');
      modalEl.setAttribute('aria-hidden', 'true');
    }
    document.body.style.overflow = '';
    onConfirmCb = null;
    onChooseFallbackCb = null;
  }

  function build() {
    if (modalEl) return;
    modalEl = document.createElement('div');
    modalEl.id = 'acesd-camera-modal';
    modalEl.className = 'acesd-cam-modal';
    modalEl.setAttribute('role', 'dialog');
    modalEl.setAttribute('aria-modal', 'true');
    modalEl.setAttribute('aria-labelledby', 'acesd-cam-title');
    modalEl.setAttribute('aria-hidden', 'true');
    modalEl.setAttribute('data-cam-mode', 'loading');

    modalEl.innerHTML = `
      <div class="acesd-cam-modal__backdrop" data-cam-close></div>
      <div class="acesd-cam-modal__panel" role="document">
        <div class="acesd-cam-modal__head">
          <h3 id="acesd-cam-title" class="acesd-cam-modal__title">Take Photograph</h3>
          <button type="button" class="acesd-cam-modal__close" aria-label="Close camera" data-cam-close>
            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
          </button>
        </div>
        <div class="acesd-cam-stage">
          <video class="acesd-cam-video is-mirrored" autoplay playsinline muted></video>
          <img class="acesd-cam-preview" alt="Captured photograph preview" />
          <div class="acesd-cam-guide" aria-hidden="true"><div class="acesd-cam-oval"></div></div>
          <div class="acesd-cam-error-box">
            <svg viewBox="0 0 24 24" class="size-10 text-amber-400" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <p data-cam-error-text>Unable to access camera.</p>
          </div>
        </div>
        <div class="acesd-cam-status" data-cam-status>Center your face inside the oval guide in good lighting.</div>
        <div class="acesd-cam-actions">
          <button type="button" class="acesd-cam-btn" data-cam-switch>Switch Camera</button>
          <button type="button" class="acesd-cam-btn acesd-cam-btn--capture" data-cam-capture>Capture Photo</button>
          <button type="button" class="acesd-cam-btn hidden" data-cam-retake>Retake</button>
          <button type="button" class="acesd-cam-btn acesd-cam-btn--use hidden" data-cam-use>Use Photo</button>
          <button type="button" class="acesd-cam-btn acesd-cam-btn--use hidden" data-cam-choose-fallback>Choose Photo</button>
          <button type="button" class="acesd-cam-btn" data-cam-close>Cancel</button>
        </div>
      </div>
    `;
    document.body.appendChild(modalEl);

    videoEl = modalEl.querySelector('.acesd-cam-video');
    previewImg = modalEl.querySelector('.acesd-cam-preview');
    statusEl = modalEl.querySelector('[data-cam-status]');
    errTextEl = modalEl.querySelector('[data-cam-error-text]');
    captureBtn = modalEl.querySelector('[data-cam-capture]');
    retakeBtn = modalEl.querySelector('[data-cam-retake]');
    useBtn = modalEl.querySelector('[data-cam-use]');
    switchBtn = modalEl.querySelector('[data-cam-switch]');
    fallbackChooseBtn = modalEl.querySelector('[data-cam-choose-fallback]');

    modalEl.querySelectorAll('[data-cam-close]').forEach((b) => b.addEventListener('click', close));

    switchBtn?.addEventListener('click', () => {
      facingMode = facingMode === 'user' ? 'environment' : 'user';
      startStream();
    });

    captureBtn?.addEventListener('click', () => {
      if (!videoEl || !videoEl.videoWidth || !videoEl.videoHeight) return;
      const canvas = document.createElement('canvas');
      const maxDim = 1000;
      let w = videoEl.videoWidth;
      let h = videoEl.videoHeight;
      if (w > maxDim || h > maxDim) {
        const scale = Math.min(maxDim / w, maxDim / h);
        w = Math.round(w * scale);
        h = Math.round(h * scale);
      }
      canvas.width = w;
      canvas.height = h;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;
      if (facingMode === 'user') {
        ctx.translate(w, 0);
        ctx.scale(-1, 1);
      }
      ctx.drawImage(videoEl, 0, 0, w, h);
      canvas.toBlob((blob) => {
        if (!blob) return;
        revokeCapture();
        capturedBlob = blob;
        capturedUrl = URL.createObjectURL(blob);
        if (previewImg) previewImg.src = capturedUrl;
        stopTracks();
        setMode('captured', 'Review your photograph. Click Use Photo to confirm or Retake.');
      }, 'image/jpeg', 0.9);
    });

    retakeBtn?.addEventListener('click', () => {
      revokeCapture();
      startStream();
    });

    useBtn?.addEventListener('click', () => {
      if (capturedBlob && typeof onConfirmCb === 'function') {
        const file = new File([capturedBlob], `camera-photo-${Date.now()}.jpg`, { type: 'image/jpeg' });
        onConfirmCb(file);
      }
      close();
    });

    fallbackChooseBtn?.addEventListener('click', () => {
      const cb = onChooseFallbackCb;
      close();
      if (typeof cb === 'function') cb();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && modalEl?.classList.contains('is-open')) close();
    });
    window.addEventListener('pagehide', stopTracks);
    window.addEventListener('beforeunload', stopTracks);
  }

  async function startStream() {
    stopTracks();
    setMode('loading', 'Requesting camera permission...');

    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
      const needsHttps = !window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1';
      if (errTextEl) {
        errTextEl.textContent = needsHttps
          ? 'Live camera requires a secure HTTPS connection (or localhost). You can use Choose Photo instead.'
          : 'Your browser does not support live camera capture. Please use Choose Photo to upload an image.';
      }
      setMode('error', 'Camera unavailable in this browser context.');
      return;
    }

    try {
      let stream = null;
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: facingMode }, width: { ideal: 960 }, height: { ideal: 720 } },
          audio: false,
        });
      } catch {
        stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }
      if (!modalEl?.classList.contains('is-open')) {
        stream.getTracks().forEach((t) => t.stop());
        return;
      }
      activeStream = stream;
      if (videoEl) {
        videoEl.classList.toggle('is-mirrored', facingMode === 'user');
        videoEl.srcObject = stream;
        await videoEl.play().catch(() => {});
      }
      // Show switch camera button if >1 video input exists
      if (navigator.mediaDevices.enumerateDevices && switchBtn) {
        navigator.mediaDevices.enumerateDevices().then((devs) => {
          const cams = devs.filter((d) => d.kind === 'videoinput');
          switchBtn.classList.toggle('hidden', cams.length < 2);
        }).catch(() => {});
      }
      setMode('live', 'Center your face inside the oval guide in good lighting.');
    } catch (err) {
      let msg = 'Unable to access your camera. Please check camera permissions and try again, or use Choose Photo.';
      if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
        msg = 'Camera permission was denied. Allow camera access in your browser settings to take a photo, or click Choose Photo.';
      } else if (err && (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError')) {
        msg = 'No camera was detected on this device. Please click Choose Photo to upload a picture from your device.';
      } else if (err && (err.name === 'NotReadableError' || err.name === 'TrackStartError')) {
        msg = 'Your camera appears to be in use by another app. Close it and try again, or click Choose Photo.';
      }
      if (errTextEl) errTextEl.textContent = msg;
      setMode('error', 'Camera could not be started.');
    }
  }

  return {
    open(onConfirm, onChooseFallback) {
      build();
      onConfirmCb = onConfirm;
      onChooseFallbackCb = onChooseFallback;
      facingMode = 'user';
      modalEl.classList.add('is-open');
      modalEl.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      startStream();
    },
    close,
  };
})();

/* ──────────────────────────────────────────────────────────────────────────
 * 2. Strict Photo Uploader State Machine (empty | preview | saved)
 * ────────────────────────────────────────────────────────────────────────── */
function initPhotoWidget(root) {
  if (!root || root.dataset.photoInit === '1') return;
  root.dataset.photoInit = '1';

  const input       = root.querySelector('.js-photo-input');
  const zone        = root.querySelector('.acesd-photo-box');
  const camBtns     = root.querySelectorAll('.js-photo-camera');
  const triggerBtns = root.querySelectorAll('.js-photo-trigger');
  const triggerLbl  = root.querySelector('.js-photo-trigger-label');
  const removeBtn   = root.querySelector('.js-photo-remove');
  const prefix      = root.getAttribute('data-photo-widget');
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
    if (errEl) { errEl.textContent = ''; errEl.classList.add('is-empty-err'); }
    zone?.classList.remove('is-invalid');
    root.classList.remove('is-invalid');
  }
  function showErr(msg) {
    if (errEl) { errEl.textContent = msg; errEl.classList.remove('is-empty-err'); }
    zone?.classList.add('is-invalid');
    root.classList.add('is-invalid');
  }

  function applyState(state) {
    root.setAttribute('data-photo-state', state);
    const hasFile = state === 'preview' || state === 'saved';
    root.classList.toggle('has-file', hasFile);
    zone?.classList.toggle('has-file', hasFile);
    if (triggerLbl) triggerLbl.textContent = hasFile ? 'Change Photo' : 'Choose Photo';
    if (input) {
      input.dataset.hasSelected = state === 'preview' ? '1' : '0';
      if (state === 'empty') input.dataset.hasExisting = '0';
    }
    dispatchProgressUpdate(root);
  }

  function resetToEmpty() {
    if (activeObjUrl) { URL.revokeObjectURL(activeObjUrl); activeObjUrl = null; }
    if (input) input.value = '';
    if (img) { img.onload = null; img.onerror = null; img.removeAttribute('src'); }
    if (nameEl) nameEl.textContent = '';
    if (sizeEl) sizeEl.textContent = '';
    zone?.classList.remove('is-dragover');
    applyState('empty');
  }

  function handleFile(file, assignToInput = false) {
    clearErr();
    if (!file) { resetToEmpty(); return; }
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const extOk = /\.(jpe?g|png|webp)$/i.test(file.name || '');
    const typeOk = allowedTypes.includes((file.type || '').toLowerCase()) || ((file.type || '') === '' && extOk);
    if (!typeOk) {
      resetToEmpty();
      showErr('Please choose a valid JPG, PNG, or WEBP photograph.');
      return;
    }
    if (file.size <= 0 || file.size > maxBytes) {
      resetToEmpty();
      showErr('This image is too large. Please select a photo smaller than 2 MB.');
      return;
    }
    if (assignToInput && input) {
      try {
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
      } catch (_) {}
    }
    if (removeFlag) removeFlag.value = '0';
    if (activeObjUrl) URL.revokeObjectURL(activeObjUrl);
    activeObjUrl = URL.createObjectURL(file);

    if (img) {
      img.onerror = () => {
        resetToEmpty();
        showErr('This image file appears corrupted or unreadable. Please choose another photo.');
      };
      img.onload = () => {
        if (sizeEl && img.naturalWidth && img.naturalHeight) {
          sizeEl.textContent = `${formatBytes(file.size)} · ${img.naturalWidth} × ${img.naturalHeight} px`;
        }
      };
      img.src = activeObjUrl;
    }
    if (nameEl) nameEl.textContent = file.name || 'Selected photograph';
    if (sizeEl) sizeEl.textContent = formatBytes(file.size);
    if (meta) {
      meta.textContent = 'Ready to upload';
      meta.className = 'acesd-dz-badge acesd-photo-badge acesd-dz-badge--ready';
    }
    applyState('preview');
  }

  // Real Live Camera Modal trigger (NEVER falls back silently to file manager)
  camBtns.forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      CameraModal.open(
        (capturedFile) => handleFile(capturedFile, true),
        () => { if (input) { input.value = ''; input.click(); } }
      );
    });
  });

  triggerBtns.forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (input) { input.value = ''; input.click(); }
    });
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
    });
  });
  ['dragleave', 'dragend'].forEach((evName) => {
    zone?.addEventListener(evName, (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (evName === 'dragleave') dragDepth = Math.max(0, dragDepth - 1);
      if (dragDepth === 0 || evName === 'dragend') zone.classList.remove('is-dragover');
    });
  });
  zone?.addEventListener('drop', (e) => {
    e.preventDefault();
    e.stopPropagation();
    dragDepth = 0;
    zone.classList.remove('is-dragover');
    if (e.dataTransfer?.files?.[0]) handleFile(e.dataTransfer.files[0], true);
  });

  // Expose helper for Review Summary
  root.__acesdGetPhotoSummary = () => ({
    state: root.getAttribute('data-photo-state') || 'empty',
    src: img?.getAttribute('src') || '',
    name: nameEl?.textContent?.trim() || '',
  });

  // Initialize exact state from DOM (fixes stale cached states cleanly)
  const initState = root.getAttribute('data-photo-state') || 'empty';
  applyState(initState);

  if (!window.__acesdPhotoDropGuard) {
    window.__acesdPhotoDropGuard = true;
    ['dragover', 'drop'].forEach((evName) => {
      window.addEventListener(evName, (e) => {
        if (!e.target?.closest?.('.acesd-dz, .acesd-photo-box')) e.preventDefault();
      });
    });
  }
}

/* ──────────────────────────────────────────────────────────────────────────
 * 3. Shared Validation & Live Completion Progress Calculator
 * ────────────────────────────────────────────────────────────────────────── */
function isElementApplicableForProgress(el) {
  if (!el || el.disabled) return false;
  // Exclude elements hidden by app logic (NOT hidden solely because they're on another wizard step!)
  let node = el;
  while (node && node.tagName !== 'FORM') {
    if (node.hasAttribute('data-wizard-step')) { node = node.parentElement; continue; }
    if (node.classList?.contains('hidden') || node.hasAttribute('hidden') || node.getAttribute('aria-hidden') === 'true') {
      if (el.matches('.js-photo-input') || el.dataset.progressTrackHidden === '1') {
        node = node.parentElement;
        continue;
      }
      return false;
    }
    node = node.parentElement;
  }
  return true;
}

function isFieldValueValid(el) {
  const tag = el.tagName.toLowerCase();
  const type = (el.getAttribute('type') || '').toLowerCase();

  if (type === 'file') {
    const hasNew = el.files && el.files.length > 0 && el.dataset.hasSelected === '1';
    const hasExisting = el.dataset.hasExisting === '1';
    return Boolean(hasNew || hasExisting);
  }
  if (type === 'checkbox') return el.checked;

  const val = String(el.value ?? '').trim();
  if (val === '') return false;

  if (type === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val);
  if (type === 'tel') {
    const digits = val.replace(/\D/g, '');
    return digits.length >= 10 && digits.length <= 13;
  }
  if (type === 'date') {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) return false;
    const maxAttr = el.getAttribute('max');
    if (maxAttr && val > maxAttr) return false;
    return true;
  }
  if (el.hasAttribute('pattern')) {
    try {
      if (!(new RegExp('^(?:' + el.getAttribute('pattern') + ')$')).test(val)) return false;
    } catch (_) {}
  }
  const minLen = parseInt(el.getAttribute('minlength') || '0', 10);
  if (minLen > 0 && val.length < minLen) return false;
  if (tag === 'select') return val !== '';
  return true;
}

function initProgressBar(barEl) {
  if (!barEl || barEl.dataset.progressInit === '1') return;
  barEl.dataset.progressInit = '1';

  const formId = barEl.getAttribute('data-reg-progress') || '';
  const form = formId ? document.getElementById(formId) : barEl.closest('form');
  if (!form) return;

  const pctEl    = barEl.querySelector('[data-progress-pct]');
  const statusEl = barEl.querySelector('[data-progress-status]');
  const trackEl  = barEl.querySelector('[data-progress-bar]');
  const fillEl   = barEl.querySelector('[data-progress-fill]');
  const completeText = barEl.getAttribute('data-complete-text') || 'All required information completed.';

  const calculate = () => {
    let total = 0;
    let completed = 0;
    const seenRadioGroups = new Set();

    Array.from(form.querySelectorAll('input, select, textarea')).forEach((el) => {
      const name = (el.getAttribute('name') || '').trim();
      const type = (el.getAttribute('type') || '').toLowerCase();
      if (['csrf_token', 'idempotency_key', 'website_hp', 'partner_apply_fallback', 'remove_profile_photo', 'remove_owner_photo', 'update_student', 'save_centre'].includes(name)) return;
      if (type === 'hidden' && el.dataset.progressTrackHidden !== '1') return;
      if (type === 'file') {
        if (el.dataset.progressPhoto !== 'required') return;
        total += 1;
        if (isFieldValueValid(el)) completed += 1;
        return;
      }
      if (!el.hasAttribute('required') && el.dataset.progressRequired !== '1') return;
      if (!isElementApplicableForProgress(el)) return;
      if (type === 'radio') {
        if (!name || seenRadioGroups.has(name)) return;
        seenRadioGroups.add(name);
        total += 1;
        if (form.querySelector(`input[type="radio"][name="${CSS.escape(name)}"]:checked`)) completed += 1;
        return;
      }
      total += 1;
      if (isFieldValueValid(el)) completed += 1;
    });

    form.querySelectorAll('[data-course-multiselect][data-required="1"]').forEach((ms) => {
      total += 1;
      if (ms.querySelectorAll('input[type="checkbox"]:checked').length > 0) completed += 1;
    });

    const pct = total === 0 ? 100 : Math.round((completed / total) * 100);
    const isComplete = total > 0 && completed >= total;

    barEl.classList.toggle('is-complete', isComplete);
    if (pctEl) pctEl.textContent = `${pct}%`;
    if (fillEl) fillEl.style.width = `${pct}%`;
    if (trackEl) trackEl.setAttribute('aria-valuenow', String(pct));
    if (statusEl) {
      if (isComplete) {
        statusEl.textContent = '';
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('class', 'size-3.5 shrink-0');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2.5');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        const p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        p.setAttribute('d', 'm5 12 5 5L20 7');
        svg.appendChild(p);
        const sp = document.createElement('span');
        sp.textContent = completeText;
        statusEl.append(svg, sp);
      } else {
        const rem = Math.max(0, total - completed);
        statusEl.textContent = `${completed} of ${total} required (${rem} left)`;
      }
    }
  };

  form.addEventListener('input', calculate);
  form.addEventListener('change', calculate);
  form.addEventListener('acesd:progress-refresh', calculate);
  form.addEventListener('reset', () => setTimeout(calculate, 20));
  setTimeout(calculate, 250);
  setTimeout(calculate, 900);
  calculate();
}

/* ──────────────────────────────────────────────────────────────────────────
 * 4. Shared 4-Step Registration Wizard Engine + Review Summary Builder
 * ────────────────────────────────────────────────────────────────────────── */
function populateReviewSummary(form) {
  const summaryRoot = form.querySelector('[data-review-summary]');
  if (!summaryRoot) return;

  // Populate photo preview if present
  const photoWidget = form.querySelector('[data-photo-widget]');
  const revPhotoImg = summaryRoot.querySelector('[data-rev-photo-img]');
  const revPhotoEmpty = summaryRoot.querySelector('[data-rev-photo-empty]');
  const revPhotoLabel = summaryRoot.querySelector('[data-rev-photo-label]');
  if (photoWidget && typeof photoWidget.__acesdGetPhotoSummary === 'function') {
    const p = photoWidget.__acesdGetPhotoSummary();
    if (p.state !== 'empty' && p.src) {
      if (revPhotoImg) { revPhotoImg.src = p.src; revPhotoImg.classList.remove('hidden'); }
      revPhotoEmpty?.classList.add('hidden');
      if (revPhotoLabel) revPhotoLabel.textContent = p.state === 'saved' ? 'Existing saved photograph' : (p.name || 'New photograph ready to upload');
    } else {
      revPhotoImg?.classList.add('hidden');
      revPhotoEmpty?.classList.remove('hidden');
      if (revPhotoLabel) revPhotoLabel.textContent = 'No photograph added';
    }
  }

  // Populate text/select/textarea fields mapped by [data-rev-field="name"]
  summaryRoot.querySelectorAll('[data-rev-field]').forEach((target) => {
    const fieldName = target.getAttribute('data-rev-field') || '';
    const el = form.querySelector(`[name="${CSS.escape(fieldName)}"]`);
    let display = '—';
    if (el) {
      if (el.tagName === 'SELECT') {
        const opt = el.options[el.selectedIndex];
        display = (opt && opt.value !== '') ? opt.textContent.trim() : '—';
      } else {
        display = String(el.value ?? '').trim() || '—';
      }
    }
    target.textContent = display;
  });

  // Populate searchable institute picker display + Applicant Summary Card + Reg Type + Centre Code
  const heroNameEl = summaryRoot.querySelector('[data-rev-hero-name]');
  if (heroNameEl) {
    const fn = form.querySelector('[name="full_name"]')?.value?.trim() || '';
    heroNameEl.textContent = fn || 'Applicant Name';
  }
  const heroInstEl = summaryRoot.querySelector('[data-rev-hero-inst-name]');
  if (heroInstEl) {
    const iname = form.querySelector('[name="institute_name"]')?.value?.trim() || '';
    heroInstEl.textContent = iname || 'Institute Name';
  }
  const heroOwnerEl = summaryRoot.querySelector('[data-rev-hero-owner-name]');
  if (heroOwnerEl) {
    const oname = form.querySelector('[name="contact_person"]')?.value?.trim() || '';
    heroOwnerEl.textContent = oname || '—';
  }

  const instLabelTarget = summaryRoot.querySelector('[data-rev-institute]');
  const instDetailTarget = summaryRoot.querySelector('[data-rev-institute-detail]');
  const regTypeTarget = summaryRoot.querySelector('[data-rev-reg-type]');
  const centreCodeTarget = summaryRoot.querySelector('[data-rev-centre-code]');
  const hiddenCentreVal = form.querySelector('#stu_centre_id')?.value?.trim() ?? '';
  const triggerLbl = form.querySelector('[data-inst-trigger-label]');
  const codeEl = form.querySelector('[data-inst-trigger-code]');
  const lockedEl = form.querySelector('#stu_centre_locked');

  let displayInst = '—';
  let displayCode = '—';
  let displayRegType = '—';

  if (triggerLbl) {
    const rawCode = (codeEl && !codeEl.classList.contains('hidden')) ? codeEl.textContent.trim() : '';
    const rawName = triggerLbl.textContent.trim();
    if (!rawName.startsWith('--')) {
      displayInst = rawName;
      if (hiddenCentreVal === '0') {
        displayRegType = 'Direct Registration — ACESD';
        displayCode = 'Not Applicable (Direct)';
      } else {
        displayRegType = 'Institute Registration';
        displayCode = rawCode || '—';
      }
    }
  } else if (lockedEl) {
    displayInst = lockedEl.textContent.replace(/\s+/g, ' ').trim();
    displayRegType = 'Institute Registration';
    displayCode = lockedEl.querySelector('.acesd-search-select__code')?.textContent?.trim() || '—';
  }
  if (instLabelTarget) instLabelTarget.textContent = displayInst;
  if (instDetailTarget) instDetailTarget.textContent = displayInst;
  if (regTypeTarget) regTypeTarget.textContent = displayRegType;
  if (centreCodeTarget) centreCodeTarget.textContent = displayCode;

  // Populate course multi-select summary
  const msTarget = summaryRoot.querySelector('[data-rev-courses]');
  if (msTarget) {
    const checked = Array.from(form.querySelectorAll('[data-course-multiselect] input[type="checkbox"]:checked'));
    if (checked.length === 0) {
      msTarget.textContent = '—';
    } else {
      msTarget.textContent = checked.map((cb) => cb.closest('label')?.getAttribute('data-ms-label') || cb.value).join(', ');
    }
  }
}

function initWizardForm(form) {
  if (!form || form.dataset.wizardInit === '1') return;
  const steps = Array.from(form.querySelectorAll('[data-wizard-step]'));
  if (steps.length < 2) return;
  form.dataset.wizardInit = '1';

  const wizardId = form.id;
  const stepper = document.querySelector(`[data-wizard-stepper="${wizardId}"]`);
  const totalSteps = steps.length;
  let currentStep = 1;
  let maxVisited = 1;

  // Determine initial step from server-side validation error (if any)
  const firstErrStep = steps.findIndex((s) => s.querySelector('.is-invalid, [aria-invalid="true"], .acesd-field-error:not(:empty)'));
  if (firstErrStep >= 0) {
    currentStep = firstErrStep + 1;
    maxVisited = totalSteps;
  }

  // On edit forms (already has saved values), allow jumping freely across steps
  if (form.getAttribute('data-wizard-mode') === 'edit') {
    maxVisited = totalSteps;
  }

  form.classList.add('acesd-wizard-ready');

  const getStepTitle = (n) => steps[n - 1]?.getAttribute('data-step-title') || `Step ${n}`;

  const clearStepError = (stepEl) => {
    const box = stepEl?.querySelector('[data-step-error]');
    if (box) box.textContent = '';
  };

  const validateStep = (stepNum) => {
    const stepEl = steps[stepNum - 1];
    if (!stepEl) return true;
    clearStepError(stepEl);

    let firstBad = null;
    const controls = Array.from(stepEl.querySelectorAll('input, select, textarea'));
    for (const el of controls) {
      if (el.disabled) continue;
      const type = (el.getAttribute('type') || '').toLowerCase();
      if (type === 'hidden' && el.dataset.progressTrackHidden !== '1') continue;
      if (!el.hasAttribute('required') && el.dataset.progressRequired !== '1') continue;
      if (type === 'file' && el.dataset.progressPhoto !== 'required') continue;

      if (!isFieldValueValid(el)) {
        el.classList.add('is-invalid');
        el.setAttribute('aria-invalid', 'true');
        if (el.id === 'stu_centre_id') {
          stepEl.querySelector('[data-inst-trigger]')?.classList.add('is-invalid');
        }
        if (!firstBad) firstBad = el;
      }
    }

    // Check required course multi-select on this step
    const reqMs = stepEl.querySelector('[data-course-multiselect][data-required="1"]');
    if (reqMs && reqMs.querySelectorAll('input[type="checkbox"]:checked').length === 0) {
      reqMs.querySelector('[data-ms-trigger]')?.classList.add('is-invalid');
      if (!firstBad) firstBad = reqMs.querySelector('[data-ms-trigger]');
    }

    if (firstBad) {
      const box = stepEl.querySelector('[data-step-error]');
      if (box) box.textContent = 'Please complete all required fields highlighted below before continuing.';
      const scrollTarget = firstBad.type === 'hidden'
        ? (stepEl.querySelector('[data-inst-trigger]') || stepEl)
        : firstBad;
      scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (typeof scrollTarget.focus === 'function' && scrollTarget.type !== 'hidden') {
        setTimeout(() => scrollTarget.focus({ preventScroll: true }), 180);
      }
      return false;
    }
    return true;
  };

  const renderStep = (stepNum, shouldScroll = true) => {
    currentStep = Math.max(1, Math.min(totalSteps, stepNum));
    if (currentStep > maxVisited) maxVisited = currentStep;

    steps.forEach((s, idx) => {
      const n = idx + 1;
      s.classList.toggle('is-current', n === currentStep);
      if (n === currentStep) clearStepError(s);
    });

    if (currentStep === totalSteps) {
      populateReviewSummary(form);
    }

    // Sync Stepper UI
    if (stepper) {
      const mobCount = stepper.querySelector('[data-step-mobile-count]');
      const mobTitle = stepper.querySelector('[data-step-mobile-title]');
      if (mobCount) mobCount.textContent = `Step ${currentStep} of ${totalSteps}`;
      if (mobTitle) mobTitle.textContent = getStepTitle(currentStep);

      stepper.querySelectorAll('[data-step-dot]').forEach((dot) => {
        const dn = parseInt(dot.getAttribute('data-step-dot') || '0', 10);
        dot.classList.toggle('is-active', dn === currentStep);
        dot.classList.toggle('is-complete', dn < currentStep);
      });
      stepper.querySelectorAll('[data-step-indicator]').forEach((li) => {
        const ln = parseInt(li.getAttribute('data-step-indicator') || '0', 10);
        li.classList.toggle('is-active', ln === currentStep);
        li.classList.toggle('is-complete', ln < currentStep);
        const btn = li.querySelector('[data-step-jump]');
        btn?.setAttribute('aria-current', ln === currentStep ? 'step' : 'false');
      });
    }

    if (shouldScroll) {
      const topAnchor = stepper || form;
      const rect = topAnchor.getBoundingClientRect();
      if (rect.top < 0 || rect.top > window.innerHeight * 0.4) {
        topAnchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
  };

  // Next / Prev / Edit / Stepper Jump handlers
  form.addEventListener('click', (e) => {
    const nextBtn = e.target.closest('[data-wizard-next]');
    if (nextBtn) {
      e.preventDefault();
      if (validateStep(currentStep)) renderStep(currentStep + 1, true);
      return;
    }
    const prevBtn = e.target.closest('[data-wizard-prev]');
    if (prevBtn) {
      e.preventDefault();
      renderStep(currentStep - 1, true);
      return;
    }
    const editBtn = e.target.closest('[data-wizard-goto]');
    if (editBtn) {
      e.preventDefault();
      const target = parseInt(editBtn.getAttribute('data-wizard-goto') || '1', 10);
      if (target >= 1 && target <= totalSteps) renderStep(target, true);
    }
  });

  stepper?.addEventListener('click', (e) => {
    const jumpBtn = e.target.closest('[data-step-jump]');
    if (!jumpBtn) return;
    const target = parseInt(jumpBtn.getAttribute('data-step-jump') || '1', 10);
    if (target < currentStep) {
      renderStep(target, true);
    } else if (target <= maxVisited) {
      let ok = true;
      for (let i = currentStep; i < target; i++) {
        if (!validateStep(i)) { renderStep(i, true); ok = false; break; }
      }
      if (ok) renderStep(target, true);
    }
  });

  // Expose validator so submit guard checks all steps before final POST
  form.__acesdValidateAllSteps = () => {
    for (let i = 1; i <= totalSteps; i++) {
      if (!validateStep(i)) {
        renderStep(i, true);
        return false;
      }
    }
    return true;
  };

  renderStep(currentStep, false);
}

/* ──────────────────────────────────────────────────────────────────────────
 * 5. Searchable Institute Dropdown & Dynamic Course/Routing Sync
 * ────────────────────────────────────────────────────────────────────────── */
function initSearchableInstitutePicker() {
  const picker    = document.querySelector('[data-institute-picker]');
  const dataEl    = document.getElementById('stu-course-map-data');
  const hiddenVal = document.getElementById('stu_centre_id');
  const courseSel = document.getElementById('stu_course_id');
  if (!picker || !dataEl || !hiddenVal || !courseSel || picker.dataset.instInit === '1') return;
  picker.dataset.instInit = '1';

  let parsed = {};
  try { parsed = JSON.parse(dataEl.textContent || '{}') || {}; } catch { return; }
  const courseMap = parsed.courseMap || {};
  const institutes = Array.isArray(parsed.institutes) ? parsed.institutes : [];
  const preselectedCourseId = String(parsed.preselectedCourseId || '');

  const trigger     = picker.querySelector('[data-inst-trigger]');
  const triggerText = picker.querySelector('[data-inst-trigger-label]');
  const triggerCode = picker.querySelector('[data-inst-trigger-code]');
  const panel       = picker.querySelector('[data-inst-panel]');
  const searchInput = picker.querySelector('[data-inst-search]');
  const options     = Array.from(picker.querySelectorAll('[data-inst-option]'));
  const emptyMsg    = picker.querySelector('[data-inst-empty]');
  const codeCard    = document.getElementById('stu-centre-code-display');
  const codeValEl   = document.getElementById('stu-centre-code-value');
  const routeBox    = document.getElementById('stu-routing-explanation');
  const routeText   = document.getElementById('stu-routing-text');

  const instLookup = new Map();
  institutes.forEach((inst) => instLookup.set(String(inst.id), inst));

  const setOpen = (open) => {
    panel?.classList.toggle('hidden', !open);
    trigger?.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && searchInput) setTimeout(() => searchInput.focus(), 20);
  };

  const syncCourses = (centreIdStr, keepSelected) => {
    const list = Array.isArray(courseMap[centreIdStr]) ? courseMap[centreIdStr] : [];
    const targetVal = keepSelected ? (preselectedCourseId || String(courseSel.value || '')) : '';
    courseSel.innerHTML = '';

    if (centreIdStr === '') {
      const o = document.createElement('option');
      o.value = '';
      o.textContent = '-- Select Institute or Direct Registration First --';
      courseSel.appendChild(o);
      dispatchProgressUpdate(courseSel);
      return;
    }
    if (list.length === 0) {
      const o = document.createElement('option');
      o.value = '';
      o.textContent = centreIdStr === '0' ? 'No active courses available right now' : 'No authorized courses available for this institute';
      courseSel.appendChild(o);
      dispatchProgressUpdate(courseSel);
      return;
    }
    const def = document.createElement('option');
    def.value = '';
    def.textContent = '-- Select Course --';
    courseSel.appendChild(def);
    list.forEach((item) => {
      const o = document.createElement('option');
      o.value = String(item.id);
      o.textContent = item.title + (item.course_code ? ` (${item.course_code})` : '');
      if (targetVal && String(item.id) === targetVal) o.selected = true;
      courseSel.appendChild(o);
    });
    dispatchProgressUpdate(courseSel);
  };

  const selectValue = (valStr, keepSelectedCourse = false) => {
    hiddenVal.value = valStr;
    options.forEach((opt) => {
      const match = (opt.getAttribute('data-value') || '') === valStr;
      opt.classList.toggle('is-selected', match);
      opt.setAttribute('aria-selected', match ? 'true' : 'false');
    });

    if (valStr === '0') {
      if (triggerText) triggerText.textContent = 'Direct Registration — ACESD';
      if (triggerCode) { triggerCode.textContent = 'DIRECT'; triggerCode.classList.remove('hidden'); triggerCode.classList.add('is-direct'); }
      codeCard?.classList.add('hidden');
      if (codeValEl) codeValEl.textContent = '';
      if (routeBox) { routeBox.classList.remove('hidden'); routeBox.classList.add('is-direct'); }
      if (routeText) routeText.textContent = 'Your application will be submitted directly to the ACESD Main Admin team for review and enrollment.';
    } else if (valStr !== '' && instLookup.has(valStr)) {
      const inst = instLookup.get(valStr);
      if (triggerText) triggerText.textContent = inst.centre_name + (inst.city ? ` — ${inst.city}` : '');
      if (triggerCode) {
        triggerCode.textContent = inst.centre_code || '';
        triggerCode.classList.toggle('hidden', !inst.centre_code);
        triggerCode.classList.remove('is-direct');
      }
      if (codeCard && codeValEl) { codeValEl.textContent = inst.centre_code || '—'; codeCard.classList.remove('hidden'); }
      if (routeBox) routeBox.classList.remove('hidden', 'is-direct');
      if (routeText) routeText.textContent = `Your application will be sent to ${inst.centre_name} (${inst.centre_code}) for review and enrollment confirmation.`;
    } else {
      if (triggerText) triggerText.textContent = '-- Select Direct Registration or an Institute --';
      if (triggerCode) { triggerCode.textContent = ''; triggerCode.classList.add('hidden'); }
      codeCard?.classList.add('hidden');
      routeBox?.classList.add('hidden');
    }

    syncCourses(valStr, keepSelectedCourse);
    trigger?.classList.remove('is-invalid');
    dispatchProgressUpdate(hiddenVal);
  };

  trigger?.addEventListener('click', () => setOpen(panel?.classList.contains('hidden')));
  trigger?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') { e.preventDefault(); setOpen(true); }
    else if (e.key === 'Escape') setOpen(false);
  });
  options.forEach((opt) => {
    opt.addEventListener('click', () => {
      selectValue(opt.getAttribute('data-value') || '', false);
      setOpen(false);
      trigger?.focus();
    });
  });
  searchInput?.addEventListener('input', () => {
    const q = searchInput.value.trim().toLowerCase();
    let visible = 0;
    options.forEach((opt) => {
      const show = !q || (opt.getAttribute('data-search') || '').toLowerCase().includes(q);
      opt.classList.toggle('hidden', !show);
      if (show) visible += 1;
    });
    emptyMsg?.classList.toggle('hidden', visible > 0);
  });
  panel?.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { setOpen(false); trigger?.focus(); }
  });
  document.addEventListener('click', (e) => {
    if (!picker.contains(e.target)) setOpen(false);
  });

  if (String(hiddenVal.value ?? '') !== '') selectValue(String(hiddenVal.value), true);
}

/* ──────────────────────────────────────────────────────────────────────────
 * 6. Searchable Multi-Select Courses (Partner Application)
 * ────────────────────────────────────────────────────────────────────────── */
function initCourseMultiselect(root) {
  if (!root || root.dataset.msInit === '1') return;
  root.dataset.msInit = '1';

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
    if (open && searchInput) setTimeout(() => searchInput.focus(), 20);
  };

  const syncChips = () => {
    chipsWrap.querySelectorAll('[data-ms-chip]').forEach((el) => el.remove());
    let checkedCount = 0;
    options.forEach((opt) => {
      const cb = opt.querySelector('input[type="checkbox"]');
      if (!cb) return;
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
        rm.className = 'ml-0.5 inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#1C5973]/80 hover:bg-[#1C5973]/20';
        rm.textContent = '×';
        rm.addEventListener('click', (e) => { e.stopPropagation(); cb.checked = false; syncChips(); });
        chip.append(txt, rm);
        chipsWrap.appendChild(chip);
      }
    });
    if (placeholder) placeholder.classList.toggle('hidden', checkedCount > 0);
    if (countBadge) { countBadge.classList.toggle('hidden', checkedCount === 0); countBadge.textContent = `${checkedCount} selected`; }
    if (checkedCount > 0) trigger.classList.remove('is-invalid');
    dispatchProgressUpdate(root);
  };

  trigger.addEventListener('click', () => setOpen(panel.classList.contains('hidden')));
  trigger.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setOpen(panel.classList.contains('hidden')); }
    else if (e.key === 'Escape') setOpen(false);
  });
  panel.addEventListener('keydown', (e) => { if (e.key === 'Escape') { setOpen(false); trigger.focus(); } });
  options.forEach((opt) => opt.querySelector('input[type="checkbox"]')?.addEventListener('change', syncChips));
  searchInput?.addEventListener('input', () => {
    const q = searchInput.value.trim().toLowerCase();
    let visible = 0;
    options.forEach((opt) => {
      const show = !q || (opt.getAttribute('data-ms-search-text') || '').includes(q);
      opt.classList.toggle('hidden', !show);
      if (show) visible += 1;
    });
    emptyMsg?.classList.toggle('hidden', visible > 0);
  });
  selectAllBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    options.forEach((opt) => { if (!opt.classList.contains('hidden')) { const cb = opt.querySelector('input[type="checkbox"]'); if (cb) cb.checked = true; } });
    syncChips();
  });
  clearBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    options.forEach((opt) => { const cb = opt.querySelector('input[type="checkbox"]'); if (cb) cb.checked = false; });
    syncChips();
  });
  document.addEventListener('click', (e) => { if (!root.contains(e.target)) setOpen(false); });
  syncChips();
}

/* ──────────────────────────────────────────────────────────────────────────
 * 7. Form Submit Guard, Unsaved Warning & Reset Confirmation
 * ────────────────────────────────────────────────────────────────────────── */
function initEnhancedRegistrationForm(form) {
  if (!form || form.dataset.regFormInit === '1') return;
  form.dataset.regFormInit = '1';

  let isDirty = false;
  let isSubmitting = false;
  const submitBtn = form.querySelector('.js-reg-submit, button[type="submit"]');
  const loadingText = submitBtn?.getAttribute('data-loading-text') || 'Submitting...';
  const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';

  const resetBtnState = () => {
    isSubmitting = false;
    if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = origBtnHtml; }
  };

  form.addEventListener('input', () => { isDirty = true; });
  form.addEventListener('change', () => { isDirty = true; });
  form.addEventListener('reset', (e) => {
    if (isDirty && !window.confirm('Are you sure you want to clear all entered information?')) {
      e.preventDefault();
      return;
    }
    isDirty = false;
  });
  window.addEventListener('beforeunload', (e) => {
    if (isDirty && !isSubmitting) { e.preventDefault(); e.returnValue = ''; }
  });
  window.addEventListener('pageshow', resetBtnState);

  const validateDeclaration = () => {
    const declBox = form.querySelector('[data-declaration-box]');
    const declChk = form.querySelector('input[name="declaration_consent"]');
    const declErr = form.querySelector('[data-declaration-error]');
    const declErrTxt = form.querySelector('[data-declaration-error-text]');
    if (!declChk || !declChk.hasAttribute('required')) return true;

    const ok = declChk.checked;
    declBox?.classList.toggle('is-invalid', !ok);
    declChk.setAttribute('aria-invalid', ok ? 'false' : 'true');
    if (declErr) declErr.classList.toggle('hidden', ok);
    if (!ok && declErrTxt) {
      declErrTxt.textContent = 'Please confirm the declaration before submitting your application.';
    }
    return ok;
  };

  form.querySelector('input[name="declaration_consent"]')?.addEventListener('change', () => {
    validateDeclaration();
    dispatchProgressUpdate(form);
  });

  form.addEventListener('submit', (e) => {
    if (isSubmitting) { e.preventDefault(); return; }

    if (typeof form.__acesdValidateAllSteps === 'function') {
      if (!form.__acesdValidateAllSteps()) {
        // Specifically show custom declaration error card if declaration is unchecked
        const declChk = form.querySelector('input[name="declaration_consent"]');
        if (declChk && !declChk.checked) {
          validateDeclaration();
          form.querySelector('[data-declaration-box]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
          setTimeout(() => declChk.focus({ preventScroll: true }), 180);
        }
        e.preventDefault();
        return;
      }
    } else if (!validateDeclaration()) {
      e.preventDefault();
      const declChk = form.querySelector('input[name="declaration_consent"]');
      form.querySelector('[data-declaration-box]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      setTimeout(() => declChk?.focus({ preventScroll: true }), 180);
      return;
    } else {
      const firstInvalid = Array.from(form.querySelectorAll('input, select, textarea')).find((el) => {
        if (el.disabled || el.type === 'hidden' || el.type === 'file') return false;
        if (!el.hasAttribute('required')) return false;
        return !isFieldValueValid(el);
      });
      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.classList.add('is-invalid');
        firstInvalid.setAttribute('aria-invalid', 'true');
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => firstInvalid.focus({ preventScroll: true }), 180);
        return;
      }
    }

    if (!validateDeclaration()) {
      e.preventDefault();
      const declChk = form.querySelector('input[name="declaration_consent"]');
      form.querySelector('[data-declaration-box]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      setTimeout(() => declChk?.focus({ preventScroll: true }), 180);
      return;
    }

    isSubmitting = true;
    isDirty = false;
    if (submitBtn && !submitBtn.disabled) {
      submitBtn.disabled = true;
      submitBtn.textContent = '';
      const spin = document.createElement('span');
      spin.className = 'acesd-spinner';
      spin.setAttribute('aria-hidden', 'true');
      const lbl = document.createElement('span');
      lbl.textContent = loadingText;
      submitBtn.append(spin, lbl);
    }
  });

  form.addEventListener('input', (e) => {
    const t = e.target;
    if (t && (t.classList?.contains('is-invalid') || t.getAttribute?.('aria-invalid') === 'true')) {
      if (isFieldValueValid(t)) { t.classList.remove('is-invalid'); t.setAttribute('aria-invalid', 'false'); }
    }
  });
}

/* ──────────────────────────────────────────────────────────────────────────
 * 8. Reusable Accessible Success Modal Controller
 * ────────────────────────────────────────────────────────────────────────── */
function initSuccessModal(modal) {
  if (!modal || modal.dataset.modalInit === '1') return;
  modal.dataset.modalInit = '1';

  // Move modal directly under <body> so sticky headers/animations can NEVER sit above the backdrop overlay
  if (modal.parentElement !== document.body) {
    document.body.appendChild(modal);
  }

  let lastFocus = null;
  const closeModal = () => {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    if (lastFocus && typeof lastFocus.focus === 'function') {
      lastFocus.focus({ preventScroll: true });
      lastFocus = null;
    }
  };

  // Focus trap inside open dialog for keyboard accessibility
  modal.addEventListener('keydown', (e) => {
    if (e.key !== 'Tab' || !modal.classList.contains('is-open')) return;
    const focusables = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter((el) => el.offsetParent !== null);
    if (!focusables.length) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  // Direct PDF Acknowledgement Download (no print dialog, no new tab)
  const dlBtn = modal.querySelector('[data-ack-download]');
  const errBox = modal.querySelector('[data-ack-error]');
  if (dlBtn) {
    let downloading = false;
    dlBtn.addEventListener('click', async () => {
      if (downloading) return;
      const url = dlBtn.getAttribute('data-ack-download') || '';
      const filename = dlBtn.getAttribute('data-ack-filename') || 'ACESD-Acknowledgement.pdf';
      if (!url) return;
      downloading = true;
      if (errBox) { errBox.textContent = ''; errBox.classList.add('hidden'); }
      const origHtml = dlBtn.innerHTML;
      dlBtn.disabled = true;
      dlBtn.textContent = '';
      const spin = document.createElement('span');
      spin.className = 'acesd-spinner';
      spin.setAttribute('aria-hidden', 'true');
      const lbl = document.createElement('span');
      lbl.textContent = 'Preparing PDF...';
      dlBtn.append(spin, lbl);

      try {
        const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
        const ct = (res.headers.get('content-type') || '').toLowerCase();
        if (!res.ok || !ct.includes('application/pdf')) {
          throw new Error('Unable to download your acknowledgement. Please try again.');
        }
        const blob = await res.blob();
        if (blob.size < 100) {
          throw new Error('Unable to download your acknowledgement. Please try again.');
        }
        const magicBuf = await blob.slice(0, 5).arrayBuffer();
        const magic = new TextDecoder().decode(magicBuf);
        if (magic !== '%PDF-') {
          throw new Error('Unable to download your acknowledgement. Please try again.');
        }
        const objUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = objUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(objUrl), 5000);
      } catch (err) {
        if (errBox) {
          errBox.textContent = '';
          const msgSpan = document.createElement('span');
          msgSpan.textContent = 'Unable to download your acknowledgement. Please try again. ';
          const retryBtn = document.createElement('button');
          retryBtn.type = 'button';
          retryBtn.textContent = 'Retry';
          retryBtn.style.cssText = 'background:none;border:0;color:inherit;font-weight:700;text-decoration:underline;cursor:pointer;padding:0 2px;';
          retryBtn.addEventListener('click', () => dlBtn.click());
          errBox.append(msgSpan, retryBtn);
          errBox.classList.remove('hidden');
        }
      } finally {
        downloading = false;
        dlBtn.disabled = false;
        dlBtn.innerHTML = origHtml;
      }
    });
  }

  // Separate Print Acknowledgement (hidden same-origin A4 iframe — preserves modal, excludes navbar/footer/buttons)
  const printBtn = modal.querySelector('[data-ack-print]');
  if (printBtn) {
    printBtn.addEventListener('click', () => {
      const url = printBtn.getAttribute('data-ack-print') || '';
      if (!url) return;
      if (errBox) { errBox.textContent = ''; errBox.classList.add('hidden'); }
      const existing = document.getElementById('acesd-ack-print-frame');
      if (existing) existing.remove();
      const iframe = document.createElement('iframe');
      iframe.id = 'acesd-ack-print-frame';
      iframe.style.position = 'fixed';
      iframe.style.right = '0';
      iframe.style.bottom = '0';
      iframe.style.width = '0';
      iframe.style.height = '0';
      iframe.style.border = '0';
      iframe.setAttribute('aria-hidden', 'true');
      iframe.onload = () => {
        try {
          const win = iframe.contentWindow;
          if (!win) return;
          const imgs = Array.from(win.document.images || []);
          const waits = imgs.map((im) => im.complete ? Promise.resolve() : new Promise((r) => { im.onload = r; im.onerror = r; }));
          Promise.all(waits).then(() => {
            setTimeout(() => { win.focus(); win.print(); }, 150);
          });
        } catch (_) {
          if (errBox) {
            errBox.textContent = 'Unable to open print preview in this browser.';
            errBox.classList.remove('hidden');
          }
        }
      };
      iframe.src = url;
      document.body.appendChild(iframe);
    });
  }

  modal.querySelectorAll('[data-modal-close]').forEach((btn) => btn.addEventListener('click', closeModal));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    if (e.key === 'Tab' && modal.classList.contains('is-open')) {
      const f = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'));
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    }
  });

  const copyBtn = modal.querySelector('[data-copy-ref]');
  copyBtn?.addEventListener('click', async () => {
    const refEl = document.getElementById(copyBtn.getAttribute('data-copy-ref') || '');
    const text = (refEl?.textContent || '').trim();
    if (!text) return;
    let ok = false;
    try { if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); ok = true; } } catch (_) {}
    if (!ok) {
      try {
        const ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); ok = document.execCommand('copy'); document.body.removeChild(ta);
      } catch (_) {}
    }
    if (ok) {
      const sp = copyBtn.querySelector('span');
      if (sp) { const prev = sp.textContent; sp.textContent = 'Copied!'; setTimeout(() => { sp.textContent = prev || 'Copy'; }, 1800); }
    }
  });

  if (modal.getAttribute('data-open-on-load') === '1' || modal.classList.contains('is-open')) {
    document.body.style.overflow = 'hidden';
    const focusTarget = modal.querySelector('.acesd-modal-btn.is-primary, .acesd-success-modal__close');
    if (focusTarget) setTimeout(() => focusTarget.focus({ preventScroll: true }), 80);
  }
}

/* ──────────────────────────────────────────────────────────────────────────
 * 9. Public Navbar Account Dropdown
 * ────────────────────────────────────────────────────────────────────────── */
function initNavbarAccountDropdown() {
  const wrap = document.querySelector('[data-nav-account]');
  if (!wrap || wrap.dataset.navAcctInit === '1') return;
  wrap.dataset.navAcctInit = '1';

  const trigger = wrap.querySelector('[data-nav-account-trigger]');
  const panel   = wrap.querySelector('[data-nav-account-panel]');
  if (!trigger || !panel) return;

  const setOpen = (open) => {
    panel.classList.toggle('hidden', !open);
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
  };

  trigger.addEventListener('click', (e) => {
    e.stopPropagation();
    setOpen(panel.classList.contains('hidden'));
  });
  document.addEventListener('click', (e) => {
    if (!wrap.contains(e.target)) setOpen(false);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !panel.classList.contains('hidden')) {
      setOpen(false);
      trigger.focus();
    }
  });
}

export function initSharedForms() {
  document.querySelectorAll('[data-photo-widget]').forEach(initPhotoWidget);
  document.querySelectorAll('[data-course-multiselect]').forEach(initCourseMultiselect);
  initSearchableInstitutePicker();
  document.querySelectorAll('[data-reg-form]').forEach(initWizardForm);
  document.querySelectorAll('[data-reg-form]').forEach(initEnhancedRegistrationForm);
  document.querySelectorAll('[data-reg-progress]').forEach(initProgressBar);
  document.querySelectorAll('[data-success-modal]').forEach(initSuccessModal);
  initNavbarAccountDropdown();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initSharedForms);
} else {
  initSharedForms();
}
