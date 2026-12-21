<?php
declare(strict_types=1);

$requiredPermission = 'certificate_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('X-Content-Type-Options: nosniff');

$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('sig_err', 'Security token invalid or expired. Please reload the page.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'upload_signature') {
            $file = $_FILES['signature_file'] ?? [];
            $up   = uploadCertificateTemplateAsset('signature', is_array($file) ? $file : [], $adminId);
            if (empty($up['success'])) {
                flashSet('sig_err', (string)($up['message'] ?? 'Please upload a valid signature image.'));
            } else {
                $save = updateDirectorSignatureSettings(
                    (string)$up['asset_ref'],
                    true,
                    $adminId,
                    'Uploaded and activated new director facsimile signature.'
                );
                flashSet(
                    !empty($save['success']) ? 'sig_ok' : 'sig_err',
                    !empty($save['success']) ? 'Director signature uploaded and saved successfully.' : (string)($save['message'] ?? 'Unable to save signature.')
                );
            }
        } elseif ($action === 'save_signature_size') {
            $rawW = trim((string)($_POST['signature_width'] ?? ''));
            $rawH = trim((string)($_POST['signature_height'] ?? ''));
            if ($rawW === '' || !is_numeric($rawW) || $rawH === '' || !is_numeric($rawH)) {
                flashSet('sig_err', 'Please enter valid numeric values for signature width and height.');
            } else {
                $save = saveDirectorSignatureSize((float)$rawW, (float)$rawH, $adminId);
                flashSet(
                    !empty($save['success']) ? 'sig_ok' : 'sig_err',
                    !empty($save['success'])
                        ? sprintf('Signature size saved (%.1f mm × %.1f mm). New certificates will use this size.', (float)$rawW, (float)$rawH)
                        : (string)($save['message'] ?? 'Unable to save signature size.')
                );
            }
        } elseif ($action === 'remove_signature') {
            $save = updateDirectorSignatureSettings('', false, $adminId, 'Removed active director signature.');
            flashSet(
                !empty($save['success']) ? 'sig_ok' : 'sig_err',
                !empty($save['success']) ? 'Active director signature removed. Previously issued certificates keep their original snapshot.' : (string)($save['message'] ?? 'Unable to remove signature.')
            );
        } else {
            flashSet('sig_err', 'Unsupported action.');
        }
    }
    header('Location: signature.php');
    exit;
}

$published   = getPublishedCertificateTemplate();
$tplSettings = is_array($published['settings'] ?? null) ? $published['settings'] : getDefaultCertificateTemplateSettings();
$sigAssetRef = trim((string)($tplSettings['signature_asset'] ?? ''));
$sigEnabled  = !empty($tplSettings['signature_enabled']) && $sigAssetRef !== '';
$sigUuid     = str_starts_with($sigAssetRef, 'asset:') ? substr($sigAssetRef, 6) : $sigAssetRef;
$sigPreviewUrl = $sigEnabled && $sigUuid !== '' ? adminUrl('certificates/asset.php?uuid=' . urlencode($sigUuid)) : '';

$curSigWidth  = (float)($tplSettings['signature_width'] ?? ACESD_SIG_RECOMMENDED_WIDTH);
$curSigHeight = (float)($tplSettings['signature_height'] ?? ACESD_SIG_RECOMMENDED_HEIGHT);
$curPlacement = calculateDirectorSignaturePlacement($curSigWidth, $curSigHeight, $tplSettings);
if (!empty($curPlacement['valid'])) {
    $tplSettings['signature_width']  = (string)$curPlacement['width'];
    $tplSettings['signature_height'] = (string)$curPlacement['height'];
    $tplSettings['signature_x']      = (string)$curPlacement['x'];
    $tplSettings['signature_y']      = (string)$curPlacement['y'];
}
$sigGeo = [
    'lineX1'      => (float)($tplSettings['signature_line_x1'] ?? 139.0),
    'lineX2'      => (float)($tplSettings['signature_line_x2'] ?? 182.0),
    'lineY'       => (float)($tplSettings['signature_line_y'] ?? 253.5),
    'innerX'      => (float)($tplSettings['inner_border_x'] ?? 16.0),
    'innerW'      => (float)($tplSettings['inner_border_w'] ?? 178.0),
    'qrX'         => (float)($tplSettings['qr_x'] ?? 23.5),
    'qrSize'      => (float)($tplSettings['qr_size'] ?? 38.0),
    'awardLine2Y' => (float)($tplSettings['award_line_2_y'] ?? 204.0),
    'recW'        => ACESD_SIG_RECOMMENDED_WIDTH,
    'recH'        => ACESD_SIG_RECOMMENDED_HEIGHT,
    'minW'        => ACESD_SIG_MIN_WIDTH,
    'maxW'        => ACESD_SIG_MAX_WIDTH,
    'minH'        => ACESD_SIG_MIN_HEIGHT,
    'maxH'        => ACESD_SIG_MAX_HEIGHT,
];

// Live placement preview on canonical certificate design
$regPrefix    = getGlobalRegPrefix();
$enrollPrefix = getGlobalEnrollPrefix();
$sampleData   = [
    'certificate_id'  => 'ACESD-CERT-SAMPLE',
    'student_name'    => 'Aarav Sharma',
    'course_name'     => 'PYTHON',
    'course_code'     => 'PY',
    'grade'           => 'A+',
    'registration_no' => formatRegistrationNumber($regPrefix, 16),
    'enrollment_no'   => formatEnrollmentNumber($enrollPrefix, date('Y'), 'PY', 300),
    'issue_date'      => date('Y-m-d'),
    'institute_name'  => 'ACESD',
];
$artworkHtml = renderCertificateArtworkHtml($tplSettings, $sampleData, ['sample_qr' => true, 'include_signature' => $sigEnabled]);
$iframeDoc   = renderIsolatedCertificateDocument($artworkHtml, [
    'title'            => 'Director Signature Placement Preview',
    'auto_print'       => false,
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => false,
]);

$csrf     = ensureCsrfToken();
$flashOk  = flashGet('sig_ok');
$flashErr = flashGet('sig_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Director Signature — ACESD Admin</title>
    <style>
        .sig-preview-box {
            border: 1.5px dashed #cbd5e1;
            border-radius: 16px;
            background: repeating-conic-gradient(#f8fafc 0% 25%, #eef2f6 0% 50%) 50% / 16px 16px;
            min-height: 150px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .sig-preview-box img {
            max-width: 100%;
            max-height: 110px;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .sig-save-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 46px;
            padding: 12px 22px;
            border-radius: 12px;
            border: 0;
            background: #0B1F3A;
            color: #ffffff;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            width: 100%;
            transition: background 0.16s ease;
        }
        .sig-save-btn:hover { background: #14335c; }
        .sig-iframe {
            width: 100%;
            height: 760px;
            border: 0;
            border-radius: 12px;
            background: #e5e5e5;
        }
        @media (max-width: 991.98px) {
            .sig-iframe { height: clamp(420px, 132vw, 720px); }
        }
        .sig-range {
            width: 100%;
            accent-color: #0B1F3A;
            cursor: pointer;
            height: 6px;
        }
        .sig-reset-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 44px;
            padding: 10px 16px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            color: #0B1F3A;
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            width: 100%;
            transition: all 0.16s ease;
        }
        .sig-reset-btn:hover { background: #eef2f6; border-color: #94a3b8; }

        /* Modern Drag-and-Drop Signature Upload Box */
        .sig-dropzone {
            position: relative;
            border: 2px dashed #cbd5e1;
            border-radius: 18px;
            background: #f8fafc;
            padding: 24px 18px;
            text-align: center;
            cursor: pointer;
            transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease, transform 0.16s ease;
            outline: none;
        }
        .sig-dropzone:hover,
        .sig-dropzone:focus-visible {
            border-color: #0B1F3A;
            background: #f1f5f9;
            box-shadow: 0 0 0 4px rgba(11, 31, 58, 0.08);
        }
        .sig-dropzone.is-dragover {
            border-color: #0B1F3A;
            border-style: solid;
            background: #eaf2fa;
            box-shadow: 0 0 0 5px rgba(11, 31, 58, 0.12);
            transform: scale(1.008);
        }
        .sig-dropzone.has-file {
            padding: 12px;
            border-style: solid;
            border-color: #94a3b8;
            background: #ffffff;
            text-align: left;
            cursor: default;
        }
        .sig-dropzone.has-file:hover {
            border-color: #0B1F3A;
        }
        .sig-dropzone-icon {
            width: 52px;
            height: 52px;
            margin: 0 auto 12px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(11, 31, 58, 0.09) 0%, rgba(28, 89, 115, 0.12) 100%);
            color: #0B1F3A;
            font-size: 1.25rem;
            transition: transform 0.22s ease, background 0.22s ease, color 0.22s ease;
        }
        .sig-dropzone.is-dragover .sig-dropzone-icon {
            transform: translateY(-3px) scale(1.08);
            background: #0B1F3A;
            color: #ffffff;
        }
        .sig-dropzone-preview-stage {
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            background: repeating-conic-gradient(#f8fafc 0% 25%, #eef2f6 0% 50%) 50% / 14px 14px;
            min-height: 138px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 14px;
            overflow: hidden;
        }
        .sig-dropzone-preview-stage img {
            max-width: 100%;
            max-height: 112px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
        }
        .sig-dropzone-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
            padding: 8px 10px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .sig-dropzone-act {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 11px;
            border-radius: 8px;
            font-size: 0.74rem;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0B1F3A;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .sig-dropzone-act:hover {
            background: #0B1F3A;
            border-color: #0B1F3A;
            color: #ffffff;
        }
        .sig-dropzone-act.is-remove {
            color: #be123c;
            border-color: #fecdd3;
            background: #fff1f2;
        }
        .sig-dropzone-act.is-remove:hover {
            background: #e11d48;
            border-color: #e11d48;
            color: #ffffff;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Director Signature',
            'back_url'    => adminUrl('certificates/requests.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Director Signature Management',
            'description' => 'Upload the authorized Director facsimile signature once. It is positioned automatically on certificates, and you can choose per print whether to include it.',
            'icon'        => 'fa-solid fa-signature',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Certificates', 'url' => adminUrl('certificates/requests.php')],
                ['label' => 'Director Signature'],
            ],
            'actions'     => '<a href="number-settings.php" class="btn btn-outline"><i class="fas fa-hashtag"></i><span>Number Settings</span></a>'
                           . '<a href="template.php" class="btn btn-outline"><i class="fas fa-palette"></i><span>Certificate Template</span></a>',
        ]) ?>

        <?php if ($flashOk !== ''): ?>
            <div class="alert alert-success flex items-center gap-2 rounded-2xl mb-4" role="alert">
                <i class="fas fa-check-circle"></i>
                <span><?= e($flashOk) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($flashErr !== ''): ?>
            <div class="alert alert-danger flex items-center gap-2 rounded-2xl mb-4" role="alert">
                <i class="fas fa-exclamation-triangle"></i>
                <span><?= e($flashErr) ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
            <!-- Left Controls -->
            <div class="xl:col-span-5 space-y-5">
                <!-- Current Signature Card -->
                <div class="glass-card p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-200 mb-4">
                        <h2 class="text-base font-bold text-[#0B1F3A] m-0">Current Signature</h2>
                        <?php if ($sigEnabled): ?>
                            <span class="badge bg-emerald-100 text-emerald-800"><i class="fas fa-check-circle mr-1"></i> Active</span>
                        <?php else: ?>
                            <span class="badge bg-amber-100 text-amber-800">Not Configured</span>
                        <?php endif; ?>
                    </div>

                    <div class="sig-preview-box">
                        <?php if ($sigPreviewUrl !== ''): ?>
                            <img src="<?= e($sigPreviewUrl) ?>" alt="Active Director Signature Preview" />
                        <?php else: ?>
                            <div class="text-center text-slate-500 text-xs">
                                <i class="fas fa-signature text-2xl opacity-40 mb-2 block"></i>
                                No director signature uploaded yet.<br />Certificates print with a blank signature line until uploaded.
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($sigEnabled): ?>
                        <form method="POST" class="mt-4" onsubmit="return confirm('Remove the active director signature? Previously issued certificates will keep their original signature.');">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                            <input type="hidden" name="action" value="remove_signature" />
                            <button type="submit" class="btn btn-outline-danger w-full" style="min-height:42px;">
                                <i class="fas fa-trash-alt mr-1.5"></i> Remove Signature
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Signature Size Settings Card -->
                <div class="glass-card p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200 mb-4">
                        <div>
                            <h2 class="text-base font-bold text-[#0B1F3A] m-0">Signature Size Settings</h2>
                            <p class="text-xs text-slate-500 mt-0.5 mb-0">
                                Adjust width &amp; height in millimeters. Position stays centered automatically above the signature line.
                            </p>
                        </div>
                        <span class="badge bg-slate-100 text-[#0B1F3A] font-mono">
                            Saved: <?= e(rtrim(rtrim(number_format($curSigWidth, 1, '.', ''), '0'), '.')) ?> &times; <?= e(rtrim(rtrim(number_format($curSigHeight, 1, '.', ''), '0'), '.')) ?> mm
                        </span>
                    </div>

                    <form method="POST" id="sigSizeForm" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                        <input type="hidden" name="action" value="save_signature_size" />

                        <!-- Width Control -->
                        <div>
                            <div class="flex items-center justify-between gap-3 mb-1.5">
                                <label for="sigWidthInput" class="form-label font-bold text-[#0B1F3A] !mb-0">Width (mm)</label>
                                <div class="flex items-center gap-1.5">
                                    <input
                                        type="number"
                                        id="sigWidthInput"
                                        name="signature_width"
                                        min="14"
                                        max="75"
                                        step="0.5"
                                        required
                                        value="<?= e(rtrim(rtrim(number_format($curSigWidth, 2, '.', ''), '0'), '.')) ?>"
                                        class="form-control font-mono font-bold text-center"
                                        style="width:86px;min-height:38px;"
                                    />
                                    <span class="text-xs font-semibold text-slate-500">mm</span>
                                </div>
                            </div>
                            <input
                                type="range"
                                id="sigWidthSlider"
                                min="14"
                                max="75"
                                step="0.5"
                                value="<?= e(rtrim(rtrim(number_format($curSigWidth, 2, '.', ''), '0'), '.')) ?>"
                                class="sig-range"
                                aria-label="Signature width slider in millimeters"
                            />
                            <div class="flex justify-between text-[10.5px] text-slate-400 mt-0.5 font-mono">
                                <span>14 mm</span>
                                <span>Rec: 60 mm</span>
                                <span>75 mm</span>
                            </div>
                        </div>

                        <!-- Height Control -->
                        <div>
                            <div class="flex items-center justify-between gap-3 mb-1.5">
                                <label for="sigHeightInput" class="form-label font-bold text-[#0B1F3A] !mb-0">Height (mm)</label>
                                <div class="flex items-center gap-1.5">
                                    <input
                                        type="number"
                                        id="sigHeightInput"
                                        name="signature_height"
                                        min="6"
                                        max="40"
                                        step="0.5"
                                        required
                                        value="<?= e(rtrim(rtrim(number_format($curSigHeight, 2, '.', ''), '0'), '.')) ?>"
                                        class="form-control font-mono font-bold text-center"
                                        style="width:86px;min-height:38px;"
                                    />
                                    <span class="text-xs font-semibold text-slate-500">mm</span>
                                </div>
                            </div>
                            <input
                                type="range"
                                id="sigHeightSlider"
                                min="6"
                                max="40"
                                step="0.5"
                                value="<?= e(rtrim(rtrim(number_format($curSigHeight, 2, '.', ''), '0'), '.')) ?>"
                                class="sig-range"
                                aria-label="Signature height slider in millimeters"
                            />
                            <div class="flex justify-between text-[10.5px] text-slate-400 mt-0.5 font-mono">
                                <span>6 mm</span>
                                <span>Rec: 22 mm</span>
                                <span>40 mm</span>
                            </div>
                        </div>

                        <p id="sigSizeWarn" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-900 mb-0"></p>
                        <p id="sigSizeErr" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700 mb-0"></p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                            <button type="button" id="sigResetSizeBtn" class="sig-reset-btn">
                                <i class="fas fa-undo"></i>
                                <span>Reset to Recommended Size</span>
                            </button>
                            <button type="submit" id="sigSaveSizeBtn" class="sig-save-btn">
                                <i class="fas fa-save"></i>
                                <span>Save Size Settings</span>
                            </button>
                        </div>
                    </form>

                    <p class="mt-3 text-[11px] text-slate-500 mb-0">
                        <i class="fas fa-shield-alt text-[#0B1F3A] mr-1"></i>
                        Original aspect ratio is always preserved. Saving size settings does not require re-uploading the signature and leaves historical issued certificates unchanged.
                    </p>
                </div>

                <!-- Upload / Replace Form -->
                <div class="glass-card p-5 sm:p-6">
                    <h2 class="text-base font-bold text-[#0B1F3A] m-0">
                        <?= $sigEnabled ? 'Replace Director Signature' : 'Upload Director Signature' ?>
                    </h2>
                    <p class="text-xs text-slate-500 mt-1 mb-4">
                        Recommended: <strong>transparent PNG</strong> on a clean background. Supported formats: PNG, JPG, WEBP (max 2 MB). Aspect ratio and placement are adjusted automatically.
                    </p>

                    <form method="POST" enctype="multipart/form-data" id="sigUploadForm" class="space-y-4" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                        <input type="hidden" name="action" value="upload_signature" />

                        <div>
                            <label for="signatureFileInput" class="form-label font-bold text-[#0B1F3A]">Select Signature Image</label>

                            <input
                                type="file"
                                id="signatureFileInput"
                                name="signature_file"
                                accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                required
                                class="sr-only"
                                tabindex="-1"
                            />

                            <div
                                id="sigDropZone"
                                class="sig-dropzone"
                                role="button"
                                tabindex="0"
                                aria-label="Drag and drop signature image here or press Enter to browse"
                            >
                                <!-- Empty / Drag State -->
                                <div id="sigDropEmpty">
                                    <div class="sig-dropzone-icon">
                                        <i class="fas fa-cloud-upload-alt"></i>
                                    </div>
                                    <p id="sigDropTitle" class="text-sm font-bold text-[#0B1F3A] mb-1">
                                        Drag &amp; drop your signature here
                                    </p>
                                    <p class="text-xs text-slate-500 mb-3">
                                        or <span class="font-bold text-[#0B1F3A] underline underline-offset-2">browse from your device</span>
                                    </p>
                                    <div class="flex flex-wrap items-center justify-center gap-1.5 text-[10.5px] font-semibold">
                                        <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-emerald-700">PNG (Recommended)</span>
                                        <span class="rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-slate-600">JPG</span>
                                        <span class="rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-slate-600">WEBP</span>
                                        <span class="rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-slate-600">Max 2 MB</span>
                                    </div>
                                </div>

                                <!-- Selected Image Preview State (Inside Upload Box) -->
                                <div id="sigSelectedPreviewWrap" class="hidden">
                                    <div class="sig-dropzone-preview-stage">
                                        <img id="sigSelectedPreviewImg" src="" alt="Selected signature preview" />
                                    </div>
                                    <div class="sig-dropzone-meta">
                                        <div class="min-w-0 flex-1">
                                            <div id="sigSelectedFileName" class="text-xs font-bold text-[#0B1F3A] truncate"></div>
                                            <div id="sigSelectedFileInfo" class="text-[11px] text-slate-500 font-mono"></div>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <button type="button" id="sigChangeFileBtn" class="sig-dropzone-act">
                                                <i class="fas fa-sync-alt"></i>
                                                <span>Change</span>
                                            </button>
                                            <button type="button" id="sigClearFileBtn" class="sig-dropzone-act is-remove">
                                                <i class="fas fa-times"></i>
                                                <span>Remove</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <p id="sigClientErr" class="hidden mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 mb-0" role="alert"></p>
                        </div>

                        <button type="submit" id="sigSaveBtn" class="sig-save-btn">
                            <i class="fas fa-save"></i>
                            <span><?= $sigEnabled ? 'Replace &amp; Save Signature' : 'Save Signature' ?></span>
                        </button>
                    </form>

                    <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600">
                        <i class="fas fa-info-circle text-[#0B1F3A] mr-1"></i>
                        This image is an <strong>authorized facsimile signature</strong> stored privately for official certificate printing. It is not a cryptographic digital signature. Replacing it never alters previously issued certificates.
                    </div>
                </div>
            </div>

            <!-- Right: Live Certificate Placement Preview -->
            <div class="xl:col-span-7">
                <div class="glass-card p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200 mb-3">
                        <div>
                            <h2 class="text-base font-bold text-[#0B1F3A] m-0">Certificate Placement Preview</h2>
                            <p class="text-xs text-slate-500 mt-0.5 mb-0">
                                Automatic scaling and placement above the signature line and <strong>Director of ACESD</strong> designation.
                            </p>
                        </div>
                        <span id="sigLiveSizePill" class="badge bg-slate-100 text-[#0B1F3A] font-mono">
                            <?= e(rtrim(rtrim(number_format($curSigWidth, 1, '.', ''), '0'), '.')) ?> &times; <?= e(rtrim(rtrim(number_format($curSigHeight, 1, '.', ''), '0'), '.')) ?> mm &middot; A4 Portrait
                        </span>
                    </div>
                    <iframe
                        id="sigPreviewIframe"
                        title="Certificate Placement Preview"
                        class="sig-iframe"
                        srcdoc="<?= e($iframeDoc) ?>"
                    ></iframe>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const input = document.getElementById('signatureFileInput');
        const dropZone = document.getElementById('sigDropZone');
        const dropEmpty = document.getElementById('sigDropEmpty');
        const dropTitle = document.getElementById('sigDropTitle');
        const errEl = document.getElementById('sigClientErr');
        const wrap = document.getElementById('sigSelectedPreviewWrap');
        const img = document.getElementById('sigSelectedPreviewImg');
        const nameEl = document.getElementById('sigSelectedFileName');
        const infoEl = document.getElementById('sigSelectedFileInfo');
        const changeBtn = document.getElementById('sigChangeFileBtn');
        const clearBtn = document.getElementById('sigClearFileBtn');
        const form = document.getElementById('sigUploadForm');
        const btn = document.getElementById('sigSaveBtn');
        let currentObjectUrl = null;

        const formatBytes = (bytes) => {
            if (bytes < 1024) return `${bytes} B`;
            if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
            return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
        };

        const showError = (msg) => {
            if (!errEl) return;
            errEl.textContent = msg;
            errEl.classList.remove('hidden');
        };

        const clearError = () => {
            if (!errEl) return;
            errEl.textContent = '';
            errEl.classList.add('hidden');
        };

        const resetDropzone = () => {
            if (currentObjectUrl) {
                URL.revokeObjectURL(currentObjectUrl);
                currentObjectUrl = null;
            }
            if (input) input.value = '';
            if (img) {
                img.onload = null;
                img.removeAttribute('src');
            }
            if (nameEl) nameEl.textContent = '';
            if (infoEl) infoEl.textContent = '';
            wrap?.classList.add('hidden');
            dropEmpty?.classList.remove('hidden');
            dropZone?.classList.remove('has-file', 'is-dragover');
            if (dropTitle) dropTitle.textContent = 'Drag & drop your signature here';
        };

        const handleSelectedFile = (file, assignToInput = false) => {
            clearError();
            if (!file) {
                resetDropzone();
                return;
            }
            const okTypes = ['image/png', 'image/jpeg', 'image/webp'];
            const extOk = /\.(png|jpe?g|webp)$/i.test(file.name || '');
            const typeOk = okTypes.includes((file.type || '').toLowerCase()) || ((file.type || '') === '' && extOk);
            if (!typeOk) {
                resetDropzone();
                showError('Please upload a valid PNG, JPG, or WEBP signature image.');
                return;
            }
            if (file.size <= 0 || file.size > 2 * 1024 * 1024) {
                resetDropzone();
                showError('Signature image must be 2 MB or smaller.');
                return;
            }
            if (assignToInput && input) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                } catch {}
            }
            if (currentObjectUrl) {
                URL.revokeObjectURL(currentObjectUrl);
            }
            currentObjectUrl = URL.createObjectURL(file);
            if (nameEl) nameEl.textContent = file.name || 'signature.png';
            if (infoEl) infoEl.textContent = formatBytes(file.size);
            if (img) {
                img.onload = () => {
                    if (infoEl && img.naturalWidth && img.naturalHeight) {
                        infoEl.textContent = `${formatBytes(file.size)} · ${img.naturalWidth} × ${img.naturalHeight} px`;
                    }
                };
                img.src = currentObjectUrl;
            }
            dropEmpty?.classList.add('hidden');
            wrap?.classList.remove('hidden');
            dropZone?.classList.add('has-file');
        };

        input?.addEventListener('change', () => {
            const f = input.files && input.files[0];
            handleSelectedFile(f, false);
        });

        dropZone?.addEventListener('click', (e) => {
            if (e.target.closest('#sigChangeFileBtn') || e.target.closest('#sigClearFileBtn')) return;
            if (!dropZone.classList.contains('has-file')) {
                input?.click();
            }
        });

        dropZone?.addEventListener('keydown', (e) => {
            if ((e.key === 'Enter' || e.key === ' ') && !dropZone.classList.contains('has-file')) {
                e.preventDefault();
                input?.click();
            }
        });

        changeBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            input?.click();
        });

        clearBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            clearError();
            resetDropzone();
        });

        let dragDepth = 0;
        ['dragenter', 'dragover'].forEach((evt) => {
            dropZone?.addEventListener(evt, (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (evt === 'dragenter') dragDepth++;
                dropZone.classList.add('is-dragover');
                if (dropTitle && !dropZone.classList.contains('has-file')) {
                    dropTitle.textContent = 'Drop signature image here';
                }
            });
        });

        ['dragleave', 'dragend'].forEach((evt) => {
            dropZone?.addEventListener(evt, (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (evt === 'dragleave') dragDepth = Math.max(0, dragDepth - 1);
                if (dragDepth === 0 || evt === 'dragend') {
                    dropZone.classList.remove('is-dragover');
                    if (dropTitle && !dropZone.classList.contains('has-file')) {
                        dropTitle.textContent = 'Drag & drop your signature here';
                    }
                }
            });
        });

        dropZone?.addEventListener('drop', (e) => {
            e.preventDefault();
            e.stopPropagation();
            dragDepth = 0;
            dropZone.classList.remove('is-dragover');
            if (dropTitle && !dropZone.classList.contains('has-file')) {
                dropTitle.textContent = 'Drag & drop your signature here';
            }
            const file = e.dataTransfer?.files && e.dataTransfer.files[0];
            if (file) {
                handleSelectedFile(file, true);
            }
        });

        // Prevent accidental tab navigation when dropping outside dropzone
        ['dragover', 'drop'].forEach((evt) => {
            window.addEventListener(evt, (e) => {
                if (e.target !== dropZone && !dropZone?.contains(e.target)) {
                    e.preventDefault();
                }
            });
        });

        form?.addEventListener('submit', (e) => {
            if (!input?.files || input.files.length === 0) {
                e.preventDefault();
                showError('Please select or drop a signature image before saving.');
                dropZone?.focus();
                return;
            }
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Saving Signature...</span>';
            }
        });

        // ─── Live Signature Size Settings & Instant Canonical SVG Preview ───
        const geo = <?= json_encode($sigGeo, JSON_UNESCAPED_SLASHES) ?>;
        const wInput = document.getElementById('sigWidthInput');
        const hInput = document.getElementById('sigHeightInput');
        const wSlider = document.getElementById('sigWidthSlider');
        const hSlider = document.getElementById('sigHeightSlider');
        const resetBtn = document.getElementById('sigResetSizeBtn');
        const sizeForm = document.getElementById('sigSizeForm');
        const sizeBtn = document.getElementById('sigSaveSizeBtn');
        const warnEl = document.getElementById('sigSizeWarn');
        const sizeErrEl = document.getElementById('sigSizeErr');
        const sizePill = document.getElementById('sigLiveSizePill');
        const previewIframe = document.getElementById('sigPreviewIframe');

        const fmtNum = (n) => Number.isInteger(n) ? String(n) : n.toFixed(1).replace(/\.0$/, '');

        const applyLiveSignatureSize = () => {
            if (!wInput || !hInput) return;
            const w = parseFloat(wInput.value);
            const h = parseFloat(hInput.value);
            warnEl?.classList.add('hidden');
            sizeErrEl?.classList.add('hidden');

            if (!Number.isFinite(w) || w < geo.minW || w > geo.maxW || !Number.isFinite(h) || h < geo.minH || h > geo.maxH) {
                if (sizeErrEl) {
                    sizeErrEl.textContent = `Enter width between ${geo.minW}–${geo.maxW} mm and height between ${geo.minH}–${geo.maxH} mm.`;
                    sizeErrEl.classList.remove('hidden');
                }
                return;
            }

            const centerX = (geo.lineX1 + geo.lineX2) / 2;
            const rightLimit = (geo.innerX + geo.innerW) - 1.5;
            const leftLimit = (geo.qrX + geo.qrSize) + 4.0;
            const topLimit = geo.awardLine2Y + 6.0;
            const bottomLimit = geo.lineY - 1.0;

            let x = centerX - (w / 2);
            let clamped = false;
            if (x + w > rightLimit) {
                x = rightLimit - w;
                clamped = true;
            }
            const y = bottomLimit - h;

            if (x < leftLimit) {
                if (sizeErrEl) {
                    sizeErrEl.textContent = 'Signature width is too large and would overlap the QR code or border.';
                    sizeErrEl.classList.remove('hidden');
                }
                return;
            }
            if (y < topLimit) {
                if (sizeErrEl) {
                    sizeErrEl.textContent = 'Signature height is too tall and would overlap certificate text above.';
                    sizeErrEl.classList.remove('hidden');
                }
                return;
            }

            if (clamped && warnEl) {
                warnEl.textContent = 'Note: Slightly shifted left to stay safely inside the inner decorative border.';
                warnEl.classList.remove('hidden');
            }

            if (sizePill) {
                sizePill.textContent = `${fmtNum(w)} × ${fmtNum(h)} mm · A4 Portrait`;
            }

            try {
                const sigImg = previewIframe?.contentDocument?.getElementById('director-signature-img');
                if (sigImg) {
                    sigImg.setAttribute('x', x.toFixed(2));
                    sigImg.setAttribute('y', y.toFixed(2));
                    sigImg.setAttribute('width', w.toFixed(2));
                    sigImg.setAttribute('height', h.toFixed(2));
                }
            } catch {}
        };

        const syncPair = (numEl, rangeEl, fromRange) => {
            if (!numEl || !rangeEl) return;
            if (fromRange) {
                numEl.value = rangeEl.value;
            } else {
                const v = parseFloat(numEl.value);
                if (Number.isFinite(v)) rangeEl.value = String(v);
            }
            applyLiveSignatureSize();
        };

        wSlider?.addEventListener('input', () => syncPair(wInput, wSlider, true));
        wInput?.addEventListener('input', () => syncPair(wInput, wSlider, false));
        hSlider?.addEventListener('input', () => syncPair(hInput, hSlider, true));
        hInput?.addEventListener('input', () => syncPair(hInput, hSlider, false));

        resetBtn?.addEventListener('click', () => {
            if (wInput) wInput.value = String(geo.recW);
            if (wSlider) wSlider.value = String(geo.recW);
            if (hInput) hInput.value = String(geo.recH);
            if (hSlider) hSlider.value = String(geo.recH);
            applyLiveSignatureSize();
            if (warnEl) {
                warnEl.textContent = `Recommended size (${geo.recW} × ${geo.recH} mm) loaded in preview. Click "Save Size Settings" to apply.`;
                warnEl.classList.remove('hidden');
            }
        });

        previewIframe?.addEventListener('load', applyLiveSignatureSize);
        sizeForm?.addEventListener('submit', (e) => {
            applyLiveSignatureSize();
            if (sizeErrEl && !sizeErrEl.classList.contains('hidden')) {
                e.preventDefault();
                return;
            }
            if (sizeBtn) {
                sizeBtn.disabled = true;
                sizeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Saving...</span>';
            }
        });
    })();
    </script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>
</body>
</html>
