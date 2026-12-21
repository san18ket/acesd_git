<?php
$requiredPermission = 'company_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$uploadDir = uploadDiskDir('company');
$success = isset($_GET['saved']) ? '✅ Website information saved successfully!' : '';
$error     = '';

// Handle form save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_company'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $logoFile = null;
        if (!empty($_FILES['logo']['name']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $logoFile = uploadImage('logo', $uploadDir);
            if (!$logoFile) $error = 'Invalid logo file. Use JPG, PNG, WEBP or GIF (max 5MB).';
        }
        if (!$error) {
            $saved = saveCompanyDetails($_POST, $logoFile);
            if ($saved) {
                header('Location: company_details.php?saved=1');
                exit;
            } else {
                $error = '❌ Failed to save. Please try again.';
            }
        }
    }
}

$company = getCompanyDetails();
?>
<!doctype html>
<html lang="en">

<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Website Information — ACESD Admin Console</title>
    <style>
      /* ===== PAGE HEADER ===== */
      .page-header {
        background: linear-gradient(135deg, rgba(124,58,237,.06) 0%, rgba(236,72,153,.04) 100%);
        border: 1px solid rgba(124,58,237,.12);
        border-radius: 28px;
        padding: 1.5rem 2rem;
        margin-bottom: 1.5rem;
        position: relative;
        overflow: hidden;
      }
      .page-header::before {
        content: "";
        position: absolute;
        top: -40px; right: -40px;
        width: 160px; height: 160px;
        background: radial-gradient(circle, rgba(2,132,199,.12) 0%, transparent 70%);
        border-radius: 50%;
      }
      .page-title {
        font-family: "Outfit", sans-serif;
        font-size: 1.6rem;
        font-weight: 800;
        color: #002d54;
        line-height: 1.2;
      }
      .breadcrumb-item + .breadcrumb-item::before { color: #94a3b8; }
      .breadcrumb-item a { color: #005a9c; text-decoration: none; font-size: .8rem; }
      .breadcrumb-item.active { color: #64748b; font-size: .8rem; }
      .last-saved-badge {
        background: rgba(16,185,129,.1);
        color: #059669;
        border: 1px solid rgba(16,185,129,.2);
        border-radius: 50px;
        padding: 4px 14px;
        font-size: .72rem;
        font-weight: 600;
      }

      /* ===== GLASS CARD ===== */
      .glass-card {
        background: rgba(255,255,255,.97);
        backdrop-filter: blur(8px);
        border-radius: 28px;
        border: 1px solid rgba(0,90,156,.12);
        padding: 1.8rem;
        transition: all .3s;
      }
      .glass-card:hover {
        border-color: rgba(2,132,199,.22);
        box-shadow: 0 16px 36px rgba(0,45,84,.07);
      }
      .card-header-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1.4rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid rgba(0,90,156,.08);
      }
      .card-title {
        font-weight: 700;
        font-size: 1rem;
        color: #002d54;
        display: flex;
        align-items: center;
        gap: 8px;
      }
      .card-title i { color: #0284c7; }

      /* ===== FORM ===== */
      .form-control-premium {
        background: #f8fafc;
        border: 1.5px solid rgba(0,90,156,.18);
        border-radius: 16px;
        padding: 12px 18px;
        font-size: .88rem;
        font-family: inherit;
        transition: all .25s;
        width: 100%;
      }
      .form-control-premium:focus {
        border-color: #0284c7;
        box-shadow: 0 0 0 4px rgba(2,132,199,.12);
        background: #fff;
        outline: none;
      }
      textarea.form-control-premium { resize: vertical; }
      .form-label {
        font-weight: 700;
        font-size: .72rem;
        letter-spacing: .07em;
        text-transform: uppercase;
        color: #002d54;
        margin-bottom: 7px;
        display: block;
      }

      /* ===== LOGO UPLOAD ===== */
      .logo-upload-area {
        background: rgba(2,132,199,.03);
        border: 2px dashed rgba(2,132,199,.25);
        border-radius: 22px;
        padding: 1.6rem;
        text-align: center;
        transition: all .3s;
        cursor: pointer;
      }
      .logo-upload-area:hover {
        border-color: #0284c7;
        background: rgba(2,132,199,.07);
        transform: translateY(-2px);
      }
      .logo-preview-img {
        width: 96px; height: 96px;
        object-fit: contain;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 6px 16px rgba(0,0,0,.07);
        margin: 0 auto 10px;
        display: block;
      }
      .logo-upload-area.drag-over {
        border-color: #0284c7;
        background: rgba(2,132,199,.1);
      }

      /* ===== BUTTONS ===== */
      .btn-primary-grad {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 28px;
        background: linear-gradient(135deg, #002d54, #0284c7);
        color: #fff;
        font-weight: 600;
        font-size: .85rem;
        border-radius: 50px;
        border: none;
        box-shadow: 0 5px 18px rgba(0,45,84,.25);
        transition: all .25s;
        cursor: pointer;
      }
      .btn-primary-grad:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 26px rgba(0,45,84,.35);
        color: #fff;
      }
      .btn-outline-grad {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 28px;
        background: transparent;
        color: #005a9c;
        font-weight: 600;
        font-size: .85rem;
        border-radius: 50px;
        border: 1.5px solid rgba(0,90,156,.3);
        transition: all .25s;
        cursor: pointer;
      }
      .btn-outline-grad:hover {
        background: linear-gradient(135deg, #002d54, #0284c7);
        color: #fff;
        border-color: transparent;
      }
    </style>
</head>

<body>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="overlay" id="overlay"></div>

    <div class="main-content" id="mainContent">
        <?php include __DIR__ . '/../includes/navbar.php'; ?>

        <?= renderListingPageHeader([
            'title'       => 'Website Information',
            'description' => 'Manage institutional branding, public contact channels, and verification footer details.',
            'icon'        => 'fas fa-building',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Website Content'],
                ['label' => 'Website Information'],
            ],
        ]) ?>
        <?= renderListingMobileHeader([
            'title'       => 'Website Info',
            'back_url'    => adminUrl('index.php'),
            'show_search' => false,
        ]) ?>

        <!-- Website Information Form Card -->
        <div class="glass-card">
            <div class="card-header-row">
                <span class="card-title"><i class="fas fa-building"></i> Brand, Contact &amp; Footer Information</span>
                <span class="text-slate-500 text-xs hidden sm:block">Synced directly to the public header, footer, and verification pages</span>
            </div>

            <?php if ($success || $error): ?>
                <div id="toastData"
                    data-type="<?= $success ? 'success' : 'error' ?>"
                    data-msg="<?= htmlspecialchars($success ?: $error) ?>">
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="companyForm">
            <?= csrfField() ?>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
                <!-- Logo Upload -->
                <div class="md:col-span-4 lg:col-span-3">
                    <label class="form-label" for="logoFileInput"><i class="fas fa-image mr-1"></i> Website Logo</label>
                    <?php
                        $logoSrc = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
                    ?>
                    <input type="file" name="logo" id="logoFileInput"
                        class="sr-only" tabindex="-1"
                        accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif"
                        data-existing-src="<?= e($logoSrc) ?>" />
                    <div
                        id="logoUploadTrigger"
                        class="acesd-dz<?= $logoSrc !== '' ? ' has-file' : '' ?>"
                        role="button"
                        tabindex="0"
                        aria-label="Drag and drop website logo here or press Enter to browse"
                    >
                        <!-- Idle / Drag State -->
                        <div id="logoDropEmpty" class="<?= $logoSrc !== '' ? 'hidden' : '' ?>">
                            <div class="acesd-dz-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <p id="logoDropTitle" class="acesd-dz-title">Drag &amp; drop logo here</p>
                            <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse</span></p>
                            <div class="acesd-dz-chips">
                                <span class="acesd-dz-chip acesd-dz-chip--rec">PNG</span>
                                <span class="acesd-dz-chip">JPG</span>
                                <span class="acesd-dz-chip">WEBP</span>
                                <span class="acesd-dz-chip">Max 5 MB</span>
                            </div>
                        </div>

                        <!-- Preview State (Inside Upload Box) -->
                        <div id="logoPreviewWrap" class="<?= $logoSrc !== '' ? '' : 'hidden' ?>">
                            <div class="acesd-dz-stage acesd-dz-stage--checker">
                                <img id="logoPreview" src="<?= e($logoSrc) ?>" alt="Company Logo Preview" />
                            </div>
                            <div class="acesd-dz-meta">
                                <div class="min-w-0 flex-1">
                                    <div id="logoFileName" class="acesd-dz-filename"><?= $logoSrc !== '' ? 'Current Website Logo' : '' ?></div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                        <span id="logoStatusBadge" class="acesd-dz-badge <?= $logoSrc !== '' ? 'acesd-dz-badge--saved' : 'acesd-dz-badge--ready' ?>">
                                            <?= $logoSrc !== '' ? 'Saved Logo' : 'Ready to upload' ?>
                                        </span>
                                        <span id="logoFileSize" class="acesd-dz-fileinfo<?= $logoSrc !== '' ? ' hidden' : '' ?>"></span>
                                    </div>
                                </div>
                                <div class="acesd-dz-actions">
                                    <button type="button" id="logoChangeBtn" class="acesd-dz-act">
                                        <i class="fas fa-sync-alt"></i>
                                        <span>Change</span>
                                    </button>
                                    <button type="button" id="logoRemoveBtn" class="acesd-dz-act acesd-dz-act--remove<?= $logoSrc !== '' ? ' hidden' : '' ?>">
                                        <i class="fas fa-times"></i>
                                        <span>Remove</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p id="logoError" class="hidden mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 mb-0" role="alert"></p>
                </div>

                <!-- Form Fields -->
                <div class="md:col-span-8 lg:col-span-9">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-6">
                            <label class="form-label"><i class="fas fa-id-badge mr-1"></i> Website / Institution Name</label>
                            <input type="text" class="form-control-premium" name="name" placeholder="Enter website or institution name" value="<?= htmlspecialchars($company['name'] ?? '') ?>" />
                        </div>
                        <div class="md:col-span-6">
                            <label class="form-label"><i class="fas fa-phone mr-1"></i> Contact Phone</label>
                            <input type="tel" class="form-control-premium" name="mobile" placeholder="+91 XXXXXXXXXX" value="<?= htmlspecialchars($company['mobile'] ?? '') ?>" />
                        </div>
                        <div class="md:col-span-6">
                            <label class="form-label"><i class="fas fa-envelope mr-1"></i> Contact Email</label>
                            <input type="email" class="form-control-premium" name="email" placeholder="contact@acesd.in" value="<?= htmlspecialchars($company['email'] ?? '') ?>" />
                        </div>
                        <div class="md:col-span-6">
                            <label class="form-label"><i class="fas fa-globe mr-1"></i> Website &amp; Social Links</label>
                            <?php $savedUrls = !empty($company['websites']) ? array_filter($company['websites']) : []; ?>
                            <div style="display:flex;gap:8px;align-items:center;">
                                <input type="text" class="form-control-premium" id="websiteDisplay"
                                    value="<?= htmlspecialchars(implode(', ', $savedUrls)) ?>"
                                    placeholder="No URLs added yet" readonly style="flex:1;cursor:pointer;background:#f0f5fa;"
                                    onclick="openWebsiteModal()" />
                                <button type="button" onclick="openWebsiteModal()"
                                    style="flex-shrink:0;padding:10px 16px;border-radius:50px;border:none;background:linear-gradient(135deg,#002d54,#0284c7);color:#fff;font-size:.8rem;font-weight:600;cursor:pointer;white-space:nowrap;">
                                    <i class="fas fa-plus mr-1"></i> Add More
                                </button>
                            </div>
                            <!-- hidden inputs submitted with form -->
                            <div id="websiteHiddenInputs">
                                <?php foreach ($savedUrls as $u): ?>
                                <input type="hidden" name="websites[]" value="<?= htmlspecialchars($u) ?>" />
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="md:col-span-12">
                            <label class="form-label"><i class="fas fa-location-dot mr-1"></i> Office Address</label>
                            <textarea class="form-control-premium" name="address" rows="2" placeholder="Full address"><?= htmlspecialchars($company['address'] ?? '') ?></textarea>
                        </div>
                        <div class="md:col-span-12 flex justify-end gap-3 mt-1 form-actions-row">
                            <button type="button" onclick="resetForm()" class="btn-outline-grad">
                                <i class="fas fa-rotate-left"></i> Reset
                            </button>
                            <button type="submit" name="save_company" class="btn-primary-grad">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            </form>
        </div>

        <!-- Website Modal -->
        <div id="websiteModal" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);align-items:center;justify-content:center;">
          <div style="background:#fff;border-radius:24px;padding:2rem;width:100%;max-width:480px;margin:1rem;box-shadow:0 24px 60px rgba(0,45,84,.18);">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem;">
              <h6 style="font-weight:800;color:#002d54;margin:0;font-size:1rem;"><i class="fas fa-globe mr-2" style="color:#0284c7"></i>Manage Website URLs</h6>
              <button type="button" onclick="closeWebsiteModal()" style="width:32px;height:32px;border-radius:10px;border:none;background:rgba(2,132,199,.1);color:#0284c7;cursor:pointer;font-size:.85rem;"><i class="fas fa-times"></i></button>
            </div>
            <div id="modalUrlList" style="display:flex;flex-direction:column;gap:10px;margin-bottom:1.2rem;"></div>
            <button type="button" id="addUrlBtn" onclick="addModalRow()"
              style="width:100%;padding:10px;border-radius:14px;border:1.5px dashed rgba(2,132,199,.3);background:rgba(2,132,199,.04);color:#005a9c;font-weight:600;font-size:.85rem;cursor:pointer;">
              <i class="fas fa-plus mr-1"></i> Add Another URL
            </button>
            <div style="display:flex;gap:10px;margin-top:1.2rem;">
              <button type="button" onclick="closeWebsiteModal()"
                style="flex:1;padding:11px;border-radius:50px;border:1.5px solid rgba(0,90,156,.3);background:transparent;color:#005a9c;font-weight:600;font-size:.85rem;cursor:pointer;">Cancel</button>
              <button type="button" id="websiteModalDoneBtn"
                style="flex:1;padding:11px;border-radius:50px;border:none;background:linear-gradient(135deg,#002d54,#0284c7);color:#fff;font-weight:600;font-size:.85rem;cursor:pointer;box-shadow:0 4px 14px rgba(0,45,84,.25);">Done</button>
            </div>
          </div>
        </div>

        <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <div class="toast-container" id="toastContainer"></div>

    <script>
      var _td = document.getElementById('toastData');
      if (_td) {
        adminShowToast(_td.dataset.type, _td.dataset.msg);
        if (window.history.replaceState) {
          window.history.replaceState(null, '', 'company_details.php');
        }
      }

      var logoPreviewController = (function() {
        var input       = document.getElementById('logoFileInput');
        var dropZone    = document.getElementById('logoUploadTrigger');
        var emptyWrap   = document.getElementById('logoDropEmpty');
        var dropTitle   = document.getElementById('logoDropTitle');
        var previewWrap = document.getElementById('logoPreviewWrap');
        var img         = document.getElementById('logoPreview');
        var nameEl      = document.getElementById('logoFileName');
        var sizeEl      = document.getElementById('logoFileSize');
        var statusEl    = document.getElementById('logoStatusBadge');
        var changeBtn   = document.getElementById('logoChangeBtn');
        var removeBtn   = document.getElementById('logoRemoveBtn');
        var errEl       = document.getElementById('logoError');
        if (!input || !dropZone) return null;

        var existingSrc = input.getAttribute('data-existing-src') || '';
        var idleTitle   = 'Drag & drop logo here';
        var objUrl = null;
        var dragDepth = 0;

        function fmtBytes(b) {
          if (b < 1024) return b + ' B';
          if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
          return (b / 1048576).toFixed(2) + ' MB';
        }
        function showErr(msg) {
          if (errEl) { errEl.textContent = msg; errEl.classList.remove('hidden'); }
          dropZone.classList.add('is-invalid');
        }
        function clearErr() {
          if (errEl) { errEl.textContent = ''; errEl.classList.add('hidden'); }
          dropZone.classList.remove('is-invalid');
        }
        function reset() {
          if (objUrl) { URL.revokeObjectURL(objUrl); objUrl = null; }
          input.value = '';
          clearErr();
          if (existingSrc) {
            if (img) { img.onload = null; img.src = existingSrc; }
            if (nameEl) nameEl.textContent = 'Current Website Logo';
            if (statusEl) { statusEl.textContent = 'Saved Logo'; statusEl.className = 'acesd-dz-badge acesd-dz-badge--saved'; }
            if (sizeEl) { sizeEl.textContent = ''; sizeEl.classList.add('hidden'); }
            if (removeBtn) removeBtn.classList.add('hidden');
            if (emptyWrap) emptyWrap.classList.add('hidden');
            if (previewWrap) previewWrap.classList.remove('hidden');
            dropZone.classList.add('has-file');
          } else {
            if (img) { img.onload = null; img.removeAttribute('src'); }
            if (nameEl) nameEl.textContent = '';
            if (sizeEl) { sizeEl.textContent = ''; sizeEl.classList.add('hidden'); }
            if (dropTitle) dropTitle.textContent = idleTitle;
            if (previewWrap) previewWrap.classList.add('hidden');
            if (emptyWrap) emptyWrap.classList.remove('hidden');
            dropZone.classList.remove('has-file');
          }
          dropZone.classList.remove('is-dragover');
        }
        function handleFile(file, assign) {
          clearErr();
          if (!file) { reset(); return; }
          var okTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
          var extOk = /\.(jpe?g|png|webp|gif)$/i.test(file.name || '');
          var t = (file.type || '').toLowerCase();
          if (okTypes.indexOf(t) === -1 && !(t === '' && extOk)) {
            reset();
            showErr('Please upload a valid PNG, JPG, WEBP, or GIF logo image.');
            return;
          }
          if (file.size <= 0 || file.size > 5 * 1024 * 1024) {
            reset();
            showErr('Logo image must be 5 MB or smaller.');
            return;
          }
          if (assign) {
            try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; } catch (err) {}
          }
          if (objUrl) URL.revokeObjectURL(objUrl);
          objUrl = URL.createObjectURL(file);
          if (nameEl) nameEl.textContent = file.name || 'logo.png';
          if (statusEl) { statusEl.textContent = 'Ready to upload'; statusEl.className = 'acesd-dz-badge acesd-dz-badge--ready'; }
          if (sizeEl) { sizeEl.textContent = fmtBytes(file.size); sizeEl.classList.remove('hidden'); }
          if (img) {
            img.onload = function() {
              if (sizeEl && img.naturalWidth && img.naturalHeight) {
                sizeEl.textContent = fmtBytes(file.size) + ' · ' + img.naturalWidth + ' × ' + img.naturalHeight + ' px';
              }
            };
            img.src = objUrl;
          }
          if (removeBtn) removeBtn.classList.remove('hidden');
          if (emptyWrap) emptyWrap.classList.add('hidden');
          if (previewWrap) previewWrap.classList.remove('hidden');
          dropZone.classList.add('has-file');
        }

        input.addEventListener('change', function() { handleFile(input.files && input.files[0], false); });
        dropZone.addEventListener('click', function(e) {
          if (e.target.closest('#logoChangeBtn') || e.target.closest('#logoRemoveBtn')) return;
          if (!dropZone.classList.contains('has-file')) input.click();
        });
        dropZone.addEventListener('keydown', function(e) {
          if ((e.key === 'Enter' || e.key === ' ') && !dropZone.classList.contains('has-file')) {
            e.preventDefault();
            input.click();
          }
        });
        if (changeBtn) changeBtn.addEventListener('click', function(e) { e.stopPropagation(); input.click(); });
        if (removeBtn) removeBtn.addEventListener('click', function(e) { e.stopPropagation(); reset(); });

        ['dragenter', 'dragover'].forEach(function(evt) {
          dropZone.addEventListener(evt, function(e) {
            e.preventDefault(); e.stopPropagation();
            if (evt === 'dragenter') dragDepth++;
            dropZone.classList.add('is-dragover');
            if (dropTitle && !dropZone.classList.contains('has-file')) dropTitle.textContent = 'Drop logo image here';
          });
        });
        ['dragleave', 'dragend'].forEach(function(evt) {
          dropZone.addEventListener(evt, function(e) {
            e.preventDefault(); e.stopPropagation();
            if (evt === 'dragleave') dragDepth = Math.max(0, dragDepth - 1);
            if (dragDepth === 0 || evt === 'dragend') {
              dropZone.classList.remove('is-dragover');
              if (dropTitle && !dropZone.classList.contains('has-file')) dropTitle.textContent = idleTitle;
            }
          });
        });
        dropZone.addEventListener('drop', function(e) {
          e.preventDefault(); e.stopPropagation();
          dragDepth = 0; dropZone.classList.remove('is-dragover');
          if (dropTitle && !dropZone.classList.contains('has-file')) dropTitle.textContent = idleTitle;
          var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
          if (f) handleFile(f, true);
        });
        ['dragover', 'drop'].forEach(function(evt) {
          window.addEventListener(evt, function(e) {
            if (e.target !== dropZone && !dropZone.contains(e.target)) e.preventDefault();
          });
        });
        return { reset: reset };
      })();

      // ---- Website Modal ----
      function openWebsiteModal() {
        var hidden = document.querySelectorAll('#websiteHiddenInputs input');
        var urls = Array.from(hidden).map(function(i) { return i.value; }).filter(function(v) { return v; });
        var list = document.getElementById('modalUrlList');
        list.innerHTML = '';
        (urls.length ? urls : ['']).forEach(function(u) { addModalRow(u); });
        updateAddBtn();
        document.getElementById('websiteModal').style.display = 'flex';
      }
      function closeWebsiteModal() {
        document.getElementById('websiteModal').style.display = 'none';
      }
      var MAX_URLS = 3;
      function updateAddBtn() {
        var count = document.querySelectorAll('#modalUrlList > div').length;
        document.getElementById('addUrlBtn').style.display = count >= MAX_URLS ? 'none' : 'block';
      }
      function addModalRow(val) {
        var list = document.getElementById('modalUrlList');
        if (list.querySelectorAll('div').length >= MAX_URLS) return;
        val = val || '';
        var div = document.createElement('div');
        div.style.cssText = 'display:flex;gap:8px;align-items:center;';
        var inp = document.createElement('input');
        inp.type = 'url';
        inp.placeholder = 'https://';
        inp.value = val;
        inp.style.cssText = 'flex:1;background:#f8fafc;border:1.5px solid rgba(0,90,156,.18);border-radius:12px;padding:10px 14px;font-size:.85rem;outline:none;font-family:inherit;';
        inp.addEventListener('focus', function() { this.style.borderColor = '#0284c7'; });
        inp.addEventListener('blur',  function() { this.style.borderColor = 'rgba(0,90,156,.18)'; });
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.innerHTML = '<i class="fas fa-times"></i>';
        btn.style.cssText = 'flex-shrink:0;width:34px;height:34px;border-radius:50%;border:none;background:rgba(244,63,94,.1);color:#f43f5e;cursor:pointer;font-size:.85rem;';
        btn.addEventListener('click', function() { div.remove(); updateAddBtn(); });
        div.appendChild(inp);
        div.appendChild(btn);
        list.appendChild(div);
        inp.focus();
        updateAddBtn();
      }
      function saveWebsiteModal() {
        var inputs = document.querySelectorAll('#modalUrlList input');
        var urls = Array.from(inputs).map(function(i) { return i.value.trim(); }).filter(function(v) { return v; });
        var container = document.getElementById('websiteHiddenInputs');
        container.innerHTML = '';
        urls.forEach(function(u) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'websites[]';
          inp.value = u;
          container.appendChild(inp);
        });
        document.getElementById('websiteDisplay').value = urls.join(', ');
        closeWebsiteModal();
        // auto-submit the main form to save to DB
        var form = document.querySelector('form[method="POST"]');
        var flag = document.createElement('input');
        flag.type = 'hidden';
        flag.name = 'save_company';
        flag.value = '1';
        form.appendChild(flag);
        form.submit();
      }
      document.getElementById('websiteModalDoneBtn').addEventListener('click', saveWebsiteModal);
      document.getElementById('websiteModal').addEventListener('click', function(e) {
        if (e.target === this) closeWebsiteModal();
      });

      var initialWebsitesHtml = document.getElementById('websiteHiddenInputs') ? document.getElementById('websiteHiddenInputs').innerHTML : '';
      var initialWebsiteDisplay = document.getElementById('websiteDisplay') ? document.getElementById('websiteDisplay').value : '';

      function resetForm() {
        var form = document.getElementById('companyForm');
        if (form) form.reset();
        var disp = document.getElementById('websiteDisplay');
        var hid  = document.getElementById('websiteHiddenInputs');
        if (disp) disp.value = initialWebsiteDisplay;
        if (hid)  hid.innerHTML = initialWebsitesHtml;
        if (logoPreviewController) logoPreviewController.reset();
      }
    </script>
</body>
</html>
