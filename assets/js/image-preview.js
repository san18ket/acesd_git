/**
 * ACESD Centralized Reusable Image Preview & Validation Utility
 * Zero dependencies. Supports single-image and multi-image uploads,
 * Bootstrap display-utility conflict resolution, object URL lifecycle
 * management, race-condition guards, drag-and-drop, cancel preservation,
 * and safe DOM text rendering.
 */
(function (window, document) {
  'use strict';

  const DEFAULT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
  const DEFAULT_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  const DEFAULT_MAX_BYTES = 5 * 1024 * 1024;

  const instanceMap = new WeakMap();
  const activeUrls = new Set();

  function resolveEl(ref, root) {
    if (!ref) return null;
    if (typeof ref === 'string') return (root || document).querySelector(ref);
    return ref instanceof Element ? ref : null;
  }

  function formatFileSize(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) {
      const kb = n / 1024;
      return (kb >= 100 ? Math.round(kb) : kb.toFixed(1)) + ' KB';
    }
    return (n / (1024 * 1024)).toFixed(2) + ' MB';
  }

  function formatMaxLimit(bytes) {
    const n = Number(bytes) || DEFAULT_MAX_BYTES;
    if (n >= 1024 * 1024) {
      const mb = n / (1024 * 1024);
      return (Number.isInteger(mb) ? mb : mb.toFixed(1)) + ' MB';
    }
    return Math.round(n / 1024) + ' KB';
  }

  function getFileExtension(name) {
    const str = String(name || '');
    const dot = str.lastIndexOf('.');
    if (dot <= 0 || dot === str.length - 1) return '';
    return str.slice(dot + 1).toLowerCase();
  }

  function normalizeMime(mime) {
    const m = String(mime || '').trim().toLowerCase();
    if (m === 'image/jpg' || m === 'image/pjpeg') return 'image/jpeg';
    return m;
  }

  /**
   * Show or hide an element while neutralizing Bootstrap display utilities
   * such as .d-flex / .d-none (!important conflicts).
   */
  function setVisible(el, visible, displayMode) {
    if (!el) return;
    if (visible) {
      el.classList.remove('d-none', 'hidden');
      el.style.removeProperty('display');
      if (displayMode && displayMode !== 'auto') {
        el.style.display = displayMode;
      } else if (
        !el.classList.contains('d-flex') &&
        !el.classList.contains('d-inline-flex') &&
        !el.classList.contains('d-block') &&
        !el.classList.contains('d-inline-block') &&
        !el.classList.contains('d-grid')
      ) {
        const computed = window.getComputedStyle(el).display;
        if (computed === 'none') {
          el.style.display = 'block';
        }
      }
    } else {
      el.classList.add('d-none');
      el.style.setProperty('display', 'none', 'important');
    }
  }

  function syncInputFiles(inputEl, files) {
    if (!inputEl) return;
    if (!files || files.length === 0) {
      inputEl.value = '';
      return;
    }
    try {
      const dt = new DataTransfer();
      files.forEach(function (f) { dt.items.add(f); });
      inputEl.files = dt.files;
    } catch (_) {
      // Older browsers without writable DataTransfer fallback
    }
  }

  function trackObjectUrl(file) {
    const url = URL.createObjectURL(file);
    activeUrls.add(url);
    return url;
  }

  function revokeUrl(url) {
    if (!url || typeof url !== 'string') return;
    if (url.indexOf('blob:') === 0) {
      try { URL.revokeObjectURL(url); } catch (_) {}
      activeUrls.delete(url);
    }
  }

  window.addEventListener('pagehide', function () {
    activeUrls.forEach(function (url) {
      try { URL.revokeObjectURL(url); } catch (_) {}
    });
    activeUrls.clear();
  });

  function validateFileMeta(file, cfg) {
    if (!file) {
      return 'No file was selected.';
    }
    const name = String(file.name || 'file');
    const size = Number(file.size || 0);
    if (size <= 0) {
      return 'The selected file "' + name + '" is empty (0 bytes). Please select a valid image.';
    }
    if (size > cfg.maxBytes) {
      return '"' + name + '" (' + formatFileSize(size) + ') exceeds the maximum allowed size of ' + formatMaxLimit(cfg.maxBytes) + '.';
    }
    const ext = getFileExtension(name);
    if (!ext || cfg.allowedExtensions.indexOf(ext) === -1) {
      return 'Unsupported file format for "' + name + '". Allowed formats: ' + cfg.formatLabel + '.';
    }
    const mime = normalizeMime(file.type);
    if (mime !== '' && cfg.allowedMimeTypes.indexOf(mime) === -1) {
      return 'Invalid image type (' + file.type + ') for "' + name + '". Allowed formats: ' + cfg.formatLabel + '.';
    }
    return '';
  }

  function probeAndLoadImage(file) {
    return new Promise(function (resolve) {
      const url = trackObjectUrl(file);
      const probe = new Image();
      let settled = false;

      const finish = function (result) {
        if (settled) return;
        settled = true;
        probe.onload = null;
        probe.onerror = null;
        resolve(result);
      };

      probe.onload = function () {
        if (probe.naturalWidth > 0 && probe.naturalHeight > 0) {
          finish({
            ok: true,
            url: url,
            width: probe.naturalWidth,
            height: probe.naturalHeight
          });
        } else {
          revokeUrl(url);
          finish({
            ok: false,
            error: 'Unable to decode "' + file.name + '". The file appears to be empty or corrupted.'
          });
        }
      };

      probe.onerror = function () {
        revokeUrl(url);
        finish({
          ok: false,
          error: 'Unable to read "' + file.name + '". The file may be corrupted or not a valid image.'
        });
      };

      probe.src = url;
    });
  }

  function buildConfig(options) {
    const exts = Array.isArray(options.allowedExtensions) && options.allowedExtensions.length
      ? options.allowedExtensions.map(function (e) { return String(e).toLowerCase().replace(/^\./, ''); })
      : DEFAULT_EXTENSIONS.slice();
    const mimes = Array.isArray(options.allowedMimeTypes) && options.allowedMimeTypes.length
      ? options.allowedMimeTypes.map(normalizeMime)
      : DEFAULT_MIME_TYPES.slice();
    const maxBytes = typeof options.maxBytes === 'number' && options.maxBytes > 0
      ? options.maxBytes
      : DEFAULT_MAX_BYTES;
    const formatLabel = options.formatLabel || exts
      .filter(function (e) { return e !== 'jpeg'; })
      .map(function (e) { return e.toUpperCase(); })
      .join(', ');

    return {
      allowedExtensions: exts,
      allowedMimeTypes: mimes,
      maxBytes: maxBytes,
      formatLabel: formatLabel
    };
  }

  /**
   * Initialize a reusable single-image preview controller.
   */
  function initSingle(options) {
    const inputEl = resolveEl(options && options.input);
    if (!inputEl) return null;

    if (instanceMap.has(inputEl)) {
      const existingCtrl = instanceMap.get(inputEl);
      if (options && typeof options.existingImageUrl === 'string') {
        existingCtrl.setExistingImage(options.existingImageUrl);
      }
      return existingCtrl;
    }

    const cfg = buildConfig(options || {});
    const previewImg = resolveEl(options.previewImg);
    const previewContainer = resolveEl(options.previewContainer);
    const placeholder = resolveEl(options.placeholder);
    const trigger = resolveEl(options.trigger);
    const dropZone = resolveEl(options.dropZone) || trigger;
    const changeBtn = resolveEl(options.changeBtn);
    const removeBtn = resolveEl(options.removeBtn);
    const actionsEl = resolveEl(options.actionsEl);
    const fileNameEl = resolveEl(options.fileNameEl);
    const fileSizeEl = resolveEl(options.fileSizeEl);
    const fileMetaEl = resolveEl(options.fileMetaEl);
    const statusEl = resolveEl(options.statusEl);
    const errorEl = resolveEl(options.errorEl);

    const previewDisplay = options.previewDisplay || 'block';
    const placeholderDisplay = options.placeholderDisplay || 'auto';
    const dragOverClass = options.dragOverClass || 'drag-over';

    let existingImageUrl = typeof options.existingImageUrl === 'string'
      ? options.existingImageUrl.trim()
      : (inputEl.dataset.existingSrc || (previewImg && previewImg.dataset.existingSrc) || '').trim();

    let pendingFile = null;
    let activeBlobUrl = '';
    let loadToken = 0;

    function showError(msg) {
      if (errorEl) {
        errorEl.textContent = msg;
        setVisible(errorEl, true, 'block');
      }
      if (typeof options.onError === 'function') {
        options.onError(msg);
      }
    }

    function clearError() {
      if (errorEl) {
        errorEl.textContent = '';
        setVisible(errorEl, false);
      }
    }

    function setMetaText(name, size) {
      if (fileNameEl) fileNameEl.textContent = name || '';
      if (fileSizeEl) fileSizeEl.textContent = size || '';
      if (fileMetaEl) {
        if (name && size) fileMetaEl.textContent = name + ' (' + size + ')';
        else fileMetaEl.textContent = name || size || '';
        setVisible(fileMetaEl, Boolean(name || size), 'block');
      }
    }

    function renderSavedOrEmpty() {
      if (activeBlobUrl) {
        revokeUrl(activeBlobUrl);
        activeBlobUrl = '';
      }
      pendingFile = null;
      setMetaText('', '');

      if (existingImageUrl) {
        if (previewImg) {
          previewImg.dataset.fallbackApplied = '';
          previewImg.src = existingImageUrl;
          setVisible(previewImg, true, previewDisplay);
        }
        if (previewContainer) setVisible(previewContainer, true, options.previewContainerDisplay || 'auto');
        if (placeholder) setVisible(placeholder, false);
        if (statusEl) {
          statusEl.textContent = options.savedStatusText || 'Saved Image';
          setVisible(statusEl, true, options.statusDisplay || 'auto');
        }
        if (removeBtn) setVisible(removeBtn, false);
        if (actionsEl) setVisible(actionsEl, Boolean(options.keepActionsVisibleOnSaved), options.actionsDisplay || 'auto');
      } else {
        if (previewImg) {
          previewImg.removeAttribute('src');
          setVisible(previewImg, false);
        }
        if (previewContainer) setVisible(previewContainer, false);
        if (placeholder) setVisible(placeholder, true, placeholderDisplay);
        if (statusEl) {
          if (options.emptyStatusText !== undefined) {
            statusEl.textContent = options.emptyStatusText;
            setVisible(statusEl, options.emptyStatusText !== '', options.statusDisplay || 'auto');
          } else {
            setVisible(statusEl, false);
          }
        }
        if (removeBtn) setVisible(removeBtn, false);
        if (actionsEl) setVisible(actionsEl, false);
      }
    }

    function renderSelected(file, blobUrl) {
      if (activeBlobUrl && activeBlobUrl !== blobUrl) {
        revokeUrl(activeBlobUrl);
      }
      activeBlobUrl = blobUrl;
      pendingFile = file;

      if (previewImg) {
        previewImg.dataset.fallbackApplied = '';
        previewImg.src = blobUrl;
        setVisible(previewImg, true, previewDisplay);
      }
      if (previewContainer) setVisible(previewContainer, true, options.previewContainerDisplay || 'auto');
      if (placeholder) setVisible(placeholder, false);
      setMetaText(file.name, formatFileSize(file.size));
      if (statusEl) {
        statusEl.textContent = options.selectedStatusText || 'Image selected & ready';
        setVisible(statusEl, true, options.statusDisplay || 'auto');
      }
      if (removeBtn) setVisible(removeBtn, true, options.removeBtnDisplay || 'inline-flex');
      if (actionsEl) setVisible(actionsEl, true, options.actionsDisplay || 'flex');
    }

    async function handleFileSelection(file) {
      clearError();

      const metaErr = validateFileMeta(file, cfg);
      if (metaErr) {
        syncInputFiles(inputEl, pendingFile ? [pendingFile] : []);
        showError(metaErr);
        return;
      }

      const token = ++loadToken;
      if (typeof options.onBeforeLoad === 'function') {
        options.onBeforeLoad(file);
      }

      const res = await probeAndLoadImage(file);
      if (token !== loadToken) {
        if (res.ok && res.url) revokeUrl(res.url);
        return;
      }

      if (!res.ok) {
        syncInputFiles(inputEl, pendingFile ? [pendingFile] : []);
        showError(res.error);
        return;
      }

      syncInputFiles(inputEl, [file]);
      renderSelected(file, res.url);

      if (typeof options.onSelect === 'function') {
        options.onSelect({
          file: file,
          url: res.url,
          width: res.width,
          height: res.height,
          sizeFormatted: formatFileSize(file.size)
        });
      }
    }

    function openPicker() {
      inputEl.click();
    }

    function clearSelection() {
      loadToken++;
      clearError();
      syncInputFiles(inputEl, []);
      renderSavedOrEmpty();
      if (typeof options.onRemove === 'function') {
        options.onRemove({
          hasExisting: Boolean(existingImageUrl),
          existingImageUrl: existingImageUrl
        });
      }
    }

    function reset() {
      loadToken++;
      clearError();
      syncInputFiles(inputEl, []);
      renderSavedOrEmpty();
      if (typeof options.onReset === 'function') {
        options.onReset({
          hasExisting: Boolean(existingImageUrl),
          existingImageUrl: existingImageUrl
        });
      }
    }

    function setExistingImage(url) {
      loadToken++;
      existingImageUrl = String(url || '').trim();
      clearError();
      syncInputFiles(inputEl, []);
      renderSavedOrEmpty();
    }

    if (previewImg) {
      previewImg.addEventListener('error', function () {
        if (previewImg.dataset.fallbackApplied === '1') return;
        const curSrc = previewImg.getAttribute('src') || '';
        if (!curSrc) return;
        previewImg.dataset.fallbackApplied = '1';
        if (pendingFile) {
          syncInputFiles(inputEl, []);
          renderSavedOrEmpty();
          showError('Unable to display the selected image. Please choose a valid image file.');
        } else {
          // Existing server image failed to load
          existingImageUrl = '';
          renderSavedOrEmpty();
        }
      });
    }

    inputEl.addEventListener('change', function () {
      const files = inputEl.files;
      if (!files || files.length === 0) {
        // User cancelled file selection dialog -> restore previous valid selection
        if (pendingFile) {
          syncInputFiles(inputEl, [pendingFile]);
        }
        return;
      }
      handleFileSelection(files[0]);
    });

    if (trigger) {
      trigger.addEventListener('click', function (e) {
        if (e.target === inputEl) return;
        if (e.target.closest('[data-preview-ignore], button, a, input')) return;
        openPicker();
      });
    }

    if (changeBtn) {
      changeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openPicker();
      });
    }

    if (removeBtn) {
      removeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        clearSelection();
      });
    }

    if (dropZone) {
      dropZone.addEventListener('dragover', function (e) {
        e.preventDefault();
        dropZone.classList.add(dragOverClass);
      });
      dropZone.addEventListener('dragleave', function (e) {
        if (!dropZone.contains(e.relatedTarget)) {
          dropZone.classList.remove(dragOverClass);
        }
      });
      dropZone.addEventListener('drop', function (e) {
        e.preventDefault();
        dropZone.classList.remove(dragOverClass);
        const dtFiles = e.dataTransfer && e.dataTransfer.files;
        if (dtFiles && dtFiles.length > 0) {
          handleFileSelection(dtFiles[0]);
        }
      });
    }

    const parentForm = inputEl.form || inputEl.closest('form');
    if (parentForm) {
      parentForm.addEventListener('reset', function () {
        setTimeout(reset, 0);
      });
    }

    // Initial render
    renderSavedOrEmpty();

    const controller = {
      openPicker: openPicker,
      clearSelection: clearSelection,
      reset: reset,
      setExistingImage: setExistingImage,
      showError: showError,
      clearError: clearError,
      getPendingFile: function () { return pendingFile; },
      getPreviewUrl: function () { return activeBlobUrl || existingImageUrl || ''; },
      hasPendingSelection: function () { return Boolean(pendingFile); }
    };

    instanceMap.set(inputEl, controller);
    return controller;
  }

  /**
   * Initialize a reusable multi-image preview controller (e.g. Gallery).
   */
  function initMulti(options) {
    const inputEl = resolveEl(options && options.input);
    if (!inputEl) return null;
    if (instanceMap.has(inputEl)) return instanceMap.get(inputEl);

    const cfg = buildConfig(options || {});
    const dropZone = resolveEl(options.dropZone);
    const placeholder = resolveEl(options.placeholder);
    const previewContainer = resolveEl(options.previewContainer);
    const gridEl = resolveEl(options.gridEl);
    const summaryEl = resolveEl(options.summaryEl);
    const changeBtn = resolveEl(options.changeBtn);
    const removeAllBtn = resolveEl(options.removeAllBtn);
    const errorEl = resolveEl(options.errorEl);
    const dragOverClass = options.dragOverClass || 'drag-over';

    let pendingFiles = [];
    const urlMap = new Map();
    let loadToken = 0;

    function showError(msg) {
      if (errorEl) {
        errorEl.textContent = msg;
        setVisible(errorEl, true, 'block');
      }
      if (typeof options.onError === 'function') {
        options.onError(msg);
      }
    }

    function clearError() {
      if (errorEl) {
        errorEl.textContent = '';
        setVisible(errorEl, false);
      }
    }

    function revokeUnusedUrls(keepFiles) {
      const keepSet = new Set(keepFiles);
      Array.from(urlMap.keys()).forEach(function (file) {
        if (!keepSet.has(file)) {
          revokeUrl(urlMap.get(file));
          urlMap.delete(file);
        }
      });
    }

    function renderGrid() {
      if (gridEl) gridEl.innerHTML = '';

      if (pendingFiles.length === 0) {
        if (previewContainer) setVisible(previewContainer, false);
        if (gridEl) setVisible(gridEl, false);
        if (placeholder) setVisible(placeholder, true, options.placeholderDisplay || 'auto');
        if (dropZone) setVisible(dropZone, true, options.dropZoneDisplay || 'block');
        if (summaryEl) summaryEl.textContent = '';
        return;
      }

      if (placeholder) setVisible(placeholder, false);
      if (dropZone && options.hideDropZoneOnSelect) setVisible(dropZone, false);
      if (previewContainer) setVisible(previewContainer, true, 'block');
      if (gridEl) setVisible(gridEl, true, options.gridDisplay || 'grid');

      let totalBytes = 0;
      pendingFiles.forEach(function (f) { totalBytes += (f.size || 0); });

      if (summaryEl) {
        summaryEl.textContent = pendingFiles.length === 1
          ? '1 image selected (' + formatFileSize(totalBytes) + ') — Ready to upload'
          : pendingFiles.length + ' images selected (' + formatFileSize(totalBytes) + ' total) — Ready to upload';
      }

      if (!gridEl) return;

      pendingFiles.forEach(function (file, index) {
        const url = urlMap.get(file);
        const card = document.createElement('div');
        card.className = 'acesd-multi-card';

        const thumbWrap = document.createElement('div');
        thumbWrap.className = 'acesd-multi-thumb';

        const img = document.createElement('img');
        img.src = url || '';
        img.alt = file.name;

        const rmBtn = document.createElement('button');
        rmBtn.type = 'button';
        rmBtn.className = 'acesd-multi-remove';
        rmBtn.setAttribute('aria-label', 'Remove ' + file.name);
        rmBtn.title = 'Remove image';
        rmBtn.innerHTML = '<i class="fas fa-times"></i>';
        rmBtn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          removeAt(index);
        });

        thumbWrap.appendChild(img);
        thumbWrap.appendChild(rmBtn);

        const meta = document.createElement('div');
        meta.className = 'acesd-multi-meta';

        const nameDiv = document.createElement('div');
        nameDiv.className = 'acesd-multi-name';
        nameDiv.textContent = file.name;
        nameDiv.title = file.name;

        const sizeDiv = document.createElement('div');
        sizeDiv.className = 'acesd-multi-size';
        sizeDiv.textContent = formatFileSize(file.size);

        meta.appendChild(nameDiv);
        meta.appendChild(sizeDiv);
        card.appendChild(thumbWrap);
        card.appendChild(meta);
        gridEl.appendChild(card);
      });
    }

    async function handleFileList(fileList) {
      clearError();
      const incoming = Array.from(fileList || []);
      if (incoming.length === 0) {
        syncInputFiles(inputEl, pendingFiles);
        return;
      }

      const token = ++loadToken;
      const results = await Promise.all(incoming.map(async function (file) {
        const metaErr = validateFileMeta(file, cfg);
        if (metaErr) return { ok: false, file: file, error: metaErr };
        const probe = await probeAndLoadImage(file);
        if (!probe.ok) return { ok: false, file: file, error: probe.error };
        return { ok: true, file: file, url: probe.url };
      }));

      if (token !== loadToken) {
        results.forEach(function (r) {
          if (r.ok && r.url) revokeUrl(r.url);
        });
        return;
      }

      const validResults = results.filter(function (r) { return r.ok; });
      const errors = results.filter(function (r) { return !r.ok; }).map(function (r) { return r.error; });

      if (validResults.length === 0) {
        syncInputFiles(inputEl, pendingFiles);
        showError(errors.join(' '));
        return;
      }

      const nextFiles = validResults.map(function (r) { return r.file; });
      revokeUnusedUrls(nextFiles);
      validResults.forEach(function (r) { urlMap.set(r.file, r.url); });
      pendingFiles = nextFiles;
      syncInputFiles(inputEl, pendingFiles);
      renderGrid();

      if (errors.length > 0) {
        showError('Skipped invalid file(s): ' + errors.join(' '));
      }

      if (typeof options.onChange === 'function') {
        options.onChange(pendingFiles.slice());
      }
    }

    function removeAt(index) {
      if (index < 0 || index >= pendingFiles.length) return;
      const removed = pendingFiles.splice(index, 1)[0];
      if (removed && urlMap.has(removed)) {
        revokeUrl(urlMap.get(removed));
        urlMap.delete(removed);
      }
      syncInputFiles(inputEl, pendingFiles);
      clearError();
      renderGrid();
      if (typeof options.onChange === 'function') {
        options.onChange(pendingFiles.slice());
      }
    }

    function clearSelection() {
      loadToken++;
      revokeUnusedUrls([]);
      pendingFiles = [];
      syncInputFiles(inputEl, []);
      clearError();
      renderGrid();
      if (typeof options.onChange === 'function') {
        options.onChange([]);
      }
    }

    function openPicker() {
      inputEl.click();
    }

    inputEl.addEventListener('change', function () {
      const files = inputEl.files;
      if (!files || files.length === 0) {
        // Cancelled OS file picker -> restore previous pending files
        syncInputFiles(inputEl, pendingFiles);
        return;
      }
      handleFileList(files);
    });

    if (dropZone) {
      dropZone.addEventListener('click', function (e) {
        if (e.target === inputEl) return;
        if (e.target.closest('[data-preview-ignore], button, a, input')) return;
        openPicker();
      });
      dropZone.addEventListener('dragover', function (e) {
        e.preventDefault();
        dropZone.classList.add(dragOverClass);
      });
      dropZone.addEventListener('dragleave', function (e) {
        if (!dropZone.contains(e.relatedTarget)) {
          dropZone.classList.remove(dragOverClass);
        }
      });
      dropZone.addEventListener('drop', function (e) {
        e.preventDefault();
        dropZone.classList.remove(dragOverClass);
        const dtFiles = e.dataTransfer && e.dataTransfer.files;
        if (dtFiles && dtFiles.length > 0) {
          handleFileList(dtFiles);
        }
      });
    }

    if (changeBtn) {
      changeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openPicker();
      });
    }

    if (removeAllBtn) {
      removeAllBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        clearSelection();
      });
    }

    const parentForm = inputEl.form || inputEl.closest('form');
    if (parentForm) {
      parentForm.addEventListener('reset', function () {
        setTimeout(clearSelection, 0);
      });
    }

    renderGrid();

    const controller = {
      openPicker: openPicker,
      clearSelection: clearSelection,
      reset: clearSelection,
      removeAt: removeAt,
      showError: showError,
      clearError: clearError,
      getPendingFiles: function () { return pendingFiles.slice(); }
    };

    instanceMap.set(inputEl, controller);
    return controller;
  }

  window.AcesdImagePreview = {
    initSingle: initSingle,
    initMulti: initMulti,
    formatFileSize: formatFileSize,
    setVisible: setVisible
  };
})(window, document);
