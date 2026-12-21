<?php
declare(strict_types=1);

$requiredPermission = 'certificate_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$publishedTpl = getPublishedCertificateTemplate();
$draftTpl     = getDraftCertificateTemplate();
$settings     = $draftTpl['settings'] ?? $publishedTpl['settings'];
$versions     = listCertificateTemplateVersions(30);
$placeholders = getSupportedCertificatePlaceholders();
$bodyFonts    = getAllowedCertificateBodyFonts();
$studentFonts = getAllowedCertificateStudentFonts();
$wmFonts      = getAllowedCertificateWatermarkFonts();
$dateFormats  = getAllowedCertificateDateFormats();
$csrf         = ensureCsrfToken();

$hasOpenDraft = (($draftTpl['status'] ?? '') === 'draft');
$pubVerNo     = (int)($publishedTpl['version_number'] ?? 1);
$curVerNo     = (int)($draftTpl['version_number'] ?? $pubVerNo);

$recentSignatures = listRecentCertificateAssetsByType('signature', 12);
$recentHeaders    = listRecentCertificateAssetsByType('header_logo', 12);
$recentWatermarks = listRecentCertificateAssetsByType('watermark_logo', 12);
$recentBorders    = listRecentCertificateAssetsByType('border', 12);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Template Manager — ACESD Admin</title>
    <style>
        .tpl-tab-btn { display:inline-flex; align-items:center; gap:6px; padding:7px 12px; border-radius:10px; font-size:.75rem; font-weight:700; border:1px solid #e2e8f0; background:#fff; color:#475569; cursor:pointer; transition:all .15s; white-space:nowrap; }
        .tpl-tab-btn:hover { background:#f8fafc; border-color:#cbd5e1; color:#0B1F3A; }
        .tpl-tab-btn.active { background:#0B1F3A; color:#fff; border-color:#0B1F3A; box-shadow:0 2px 8px rgba(11,31,58,.18); }
        .tpl-pane { display:none; }
        .tpl-pane.active { display:block; }
        .tpl-field-label { display:block; font-size:.72rem; font-weight:700; color:#334155; margin-bottom:4px; }
        .tpl-input { width:100%; border:1px solid #cbd5e1; border-radius:9px; padding:7px 10px; font-size:.78rem; color:#0f172a; background:#fff; transition:border-color .15s; }
        .tpl-input:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 2px rgba(2,132,199,.15); }
        .tpl-input:disabled, .tpl-input[readonly].is-locked { background:#f1f5f9; color:#64748b; cursor:not-allowed; }
        .tpl-ph-chip { display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; font-family:ui-monospace,monospace; font-size:.68rem; font-weight:600; background:#e0f2fe; color:#0369a1; border:1px solid #bae6fd; cursor:pointer; }
        .tpl-ph-chip:hover { background:#bae6fd; }
        .tpl-preview-shell { background:#e2e8f0; border:1px solid #cbd5e1; border-radius:16px; padding:12px; position:relative; }
        .tpl-preview-frame { width:100%; height:760px; border:0; border-radius:10px; background:#e5e5e5; display:block; }
        @media (max-width: 1279px) { .tpl-preview-frame { height: clamp(420px, 130vw, 720px); } }
        .tpl-compare-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        @media (max-width: 900px) { .tpl-compare-grid { grid-template-columns:1fr; } }
        .tpl-sec-card { border:1px solid #e2e8f0; border-radius:14px; background:#f8fafc; padding:14px; margin-bottom:12px; }
        .tpl-sec-title { font-size:.75rem; font-weight:800; color:#0B1F3A; text-transform:uppercase; letter-spacing:.04em; margin-bottom:10px; display:flex; align-items:center; gap:6px; }
        .tpl-img-thumb { width:56px; height:44px; object-fit:contain; border-radius:8px; border:1px solid #cbd5e1; background:#fff; padding:3px; flex-shrink:0; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Certificate Template',
            'back_url'    => adminUrl('certificates/requests.php'),
            'show_search' => false,
            'action_html' => '<button type="button" id="mobTestPrintBtn" class="mv-add-btn"><i class="fas fa-print"></i><span>Print</span></button>',
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Certificate Template Studio',
            'description' => 'Customize branding, watermarks, dynamic wording placeholders, local student name typography, director signature, and borders while preserving the approved A4 layout.',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Certificates', 'url' => adminUrl('certificates/requests.php')],
                ['label' => 'Certificate Template'],
            ],
            'actions' => '<a href="' . e(adminUrl('certificates/requests.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Certificate Requests</span></a>'
                       . '<button type="button" id="btnTestPrint" class="btn btn-outline"><i class="fas fa-print text-sky-700"></i><span>Test Print A4</span></button>'
                       . '<button type="button" id="btnSaveDraft" class="btn btn-outline"><i class="fas fa-save text-amber-600"></i><span>Save Draft</span></button>'
                       . '<button type="button" id="btnPublishTpl" class="btn btn-primary" style="background:#0B1F3A;border-color:#0B1F3A;"><i class="fas fa-rocket"></i><span>Publish Template</span></button>',
        ]) ?>

        <!-- Status & Draft Notice Banner -->
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 mb-4 flex flex-wrap items-center justify-between gap-3 shadow-xs">
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 text-emerald-800 px-3 py-1 font-bold">
                    <i class="fas fa-check-circle"></i> Live Published: v<span id="lblPubVer"><?= $pubVerNo ?></span>
                    (<?= e((string)($publishedTpl['version_label'] ?? 'Approved ACESD Design v2')) ?>)
                </span>
                <span id="draftStatusBadge" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-bold <?= $hasOpenDraft ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' ?>">
                    <i class="fas fa-pen-ruler"></i>
                    <?= $hasOpenDraft ? 'Working Draft: v' . $curVerNo . ' (Unpublished changes isolated from live certificates)' : 'Synced with Published Template' ?>
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="btnResetDraft" class="btn btn-xs btn-outline-warning" title="Restore approved certificate (1).html v2 settings into draft editor">
                    <i class="fas fa-rotate-left mr-1"></i> Reset Draft to Default
                </button>
                <button type="button" id="btnResetPublish" class="btn btn-xs btn-outline-danger" title="Reset and immediately publish the final approved certificate (1).html v2 design">
                    <i class="fas fa-shield-check mr-1"></i> Reset &amp; Publish Default
                </button>
            </div>
        </div>

        <div id="tplAlertBox" class="hidden rounded-2xl mb-4 p-3 text-xs font-semibold"></div>

        <!-- Two-Column Workspace: Left Controls + Right Live A4 Preview -->
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">

            <!-- LEFT: Template Customization Settings -->
            <div class="xl:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-xs p-4">
                <!-- Category Tabs -->
                <div class="flex flex-wrap gap-1.5 pb-3 mb-3 border-b border-slate-200" role="tablist">
                    <button type="button" class="tpl-tab-btn active" data-pane="paneBranding"><i class="fas fa-landmark"></i> Branding</button>
                    <button type="button" class="tpl-tab-btn" data-pane="paneWatermarks"><i class="fas fa-stamp"></i> Watermarks</button>
                    <button type="button" class="tpl-tab-btn" data-pane="paneContent"><i class="fas fa-align-center"></i> Content</button>
                    <button type="button" class="tpl-tab-btn" data-pane="paneTypography"><i class="fas fa-font"></i> Fonts</button>
                    <button type="button" class="tpl-tab-btn" data-pane="paneSignature"><i class="fas fa-signature"></i> Signature &amp; Layout</button>
                    <button type="button" class="tpl-tab-btn" data-pane="paneHistory"><i class="fas fa-history"></i> History</button>
                </div>

                <form id="tplSettingsForm" class="space-y-3" autocomplete="off">
                    <!-- Hidden asset ref bindings -->
                    <input type="hidden" name="header_logo_asset" id="inp_header_logo_asset" value="<?= e((string)$settings['header_logo_asset']) ?>">
                    <input type="hidden" name="logo_watermark_asset" id="inp_logo_watermark_asset" value="<?= e((string)$settings['logo_watermark_asset']) ?>">
                    <input type="hidden" name="border_asset" id="inp_border_asset" value="<?= e((string)$settings['border_asset']) ?>">
                    <input type="hidden" name="signature_asset" id="inp_signature_asset" value="<?= e((string)$settings['signature_asset']) ?>">

                    <!-- TAB 1: BRANDING & ORGANIZATION -->
                    <div id="paneBranding" class="tpl-pane active">
                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-image text-emerald-600"></i> Header Logo Settings</div>
                            <?php $hdrLogoUrl = str_starts_with((string)$settings['header_logo_asset'], 'asset:') ? adminUrl('certificates/asset.php?uuid=' . urlencode(substr((string)$settings['header_logo_asset'], 6))) : adminUrl('certificates/asset.php?builtin=header_logo'); ?>
                            <div class="mb-3">
                                <input type="file" id="upl_header_logo" accept="image/png,image/jpeg,image/webp" class="sr-only js-asset-upload" tabindex="-1" data-asset-type="header_logo" data-target-input="inp_header_logo_asset" data-thumb="thumbHeaderLogo" data-dz="dzHeaderLogo">
                                <div id="dzHeaderLogo" class="acesd-dz acesd-dz--compact has-file js-asset-dz" role="button" tabindex="0" data-input-id="upl_header_logo" data-idle-label="Header Logo" aria-label="Drag and drop header logo or press Enter to browse">
                                    <div class="js-dz-empty hidden">
                                        <div class="acesd-dz-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                                        <p class="acesd-dz-title">Drag &amp; drop header logo</p>
                                        <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse</span> &middot; PNG, JPG, WEBP</p>
                                    </div>
                                    <div class="js-dz-preview">
                                        <div class="acesd-dz-stage acesd-dz-stage--checker">
                                            <img id="thumbHeaderLogo" src="<?= e($hdrLogoUrl) ?>" alt="Header Logo">
                                        </div>
                                        <div class="acesd-dz-meta">
                                            <div class="min-w-0 flex-1">
                                                <div class="acesd-dz-filename js-dz-name">Header Logo</div>
                                                <span class="acesd-dz-badge acesd-dz-badge--saved js-dz-badge">Active</span>
                                            </div>
                                            <div class="acesd-dz-actions">
                                                <button type="button" class="acesd-dz-act js-dz-browse"><i class="fas fa-sync-alt"></i><span>Change</span></button>
                                                <button type="button" class="acesd-dz-act js-asset-reset" data-val="builtin" data-target-input="inp_header_logo_asset" data-thumb="thumbHeaderLogo" data-dz="dzHeaderLogo" data-builtin-url="<?= e(adminUrl('certificates/asset.php?builtin=header_logo')) ?>">Use Original</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer mt-2.5">
                                    <input type="checkbox" name="header_logo_visible" value="1" <?= !empty($settings['header_logo_visible']) ? 'checked' : '' ?> class="rounded">
                                    <span>Show Header Logo on Certificate</span>
                                </label>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div><label class="tpl-field-label">Width (mm)</label><input type="number" step="0.1" min="10" max="70" name="header_logo_width" value="<?= e((string)$settings['header_logo_width']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Height (mm)</label><input type="number" step="0.1" min="10" max="50" name="header_logo_height" value="<?= e((string)$settings['header_logo_height']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Pos X (mm)</label><input type="number" step="0.1" min="20" max="165" name="header_logo_x" value="<?= e((string)$settings['header_logo_x']) ?>" class="tpl-input js-lockable"></div>
                                <div><label class="tpl-field-label">Pos Y (mm)</label><input type="number" step="0.1" min="18.5" max="36" name="header_logo_y" value="<?= e((string)$settings['header_logo_y']) ?>" class="tpl-input js-lockable"></div>
                            </div>
                        </div>

                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-ribbon text-sky-700"></i> Organization Ribbon &amp; Headings</div>
                            <div class="space-y-2.5">
                                <div>
                                    <label class="tpl-field-label">English Organization Name</label>
                                    <input type="text" name="org_name_english" maxlength="180" value="<?= e((string)$settings['org_name_english']) ?>" class="tpl-input js-ph-target">
                                </div>
                                <div class="grid grid-cols-3 gap-2">
                                    <div><label class="tpl-field-label">Ribbon Color</label><input type="color" name="org_ribbon_bg" value="<?= e((string)$settings['org_ribbon_bg']) ?>" class="tpl-input h-9 p-1"></div>
                                    <div><label class="tpl-field-label">Ribbon Text</label><input type="color" name="org_ribbon_text_color" value="<?= e((string)$settings['org_ribbon_text_color']) ?>" class="tpl-input h-9 p-1"></div>
                                    <div><label class="tpl-field-label">Font Size (mm)</label><input type="number" step="0.05" min="3" max="9" name="org_heading_font_size" value="<?= e((string)$settings['org_heading_font_size']) ?>" class="tpl-input"></div>
                                </div>
                                <div>
                                    <label class="tpl-field-label">Hindi Organization Name (Unicode UTF-8)</label>
                                    <input type="text" name="org_name_hindi" maxlength="180" value="<?= e((string)$settings['org_name_hindi']) ?>" class="tpl-input js-ph-target">
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="tpl-field-label">Hindi Heading Color</label><input type="color" name="org_hindi_color" value="<?= e((string)$settings['org_hindi_color']) ?>" class="tpl-input h-9 p-1"></div>
                                    <div><label class="tpl-field-label">Hindi Font Size (mm)</label><input type="number" step="0.05" min="3" max="9" name="org_hindi_font_size" value="<?= e((string)$settings['org_hindi_font_size']) ?>" class="tpl-input"></div>
                                </div>
                                <div>
                                    <label class="tpl-field-label">Registration Info Line 1</label>
                                    <input type="text" name="org_reg_line_1" maxlength="220" value="<?= e((string)$settings['org_reg_line_1']) ?>" class="tpl-input js-ph-target">
                                </div>
                                <div>
                                    <label class="tpl-field-label">Registration Info Line 2</label>
                                    <input type="text" name="org_reg_line_2" maxlength="220" value="<?= e((string)$settings['org_reg_line_2']) ?>" class="tpl-input js-ph-target">
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="tpl-field-label">Reg. Info Color</label><input type="color" name="org_reg_color" value="<?= e((string)$settings['org_reg_color']) ?>" class="tpl-input h-9 p-1"></div>
                                    <div><label class="tpl-field-label">Reg. Info Size (mm)</label><input type="number" step="0.05" min="2.2" max="6.5" name="org_reg_font_size" value="<?= e((string)$settings['org_reg_font_size']) ?>" class="tpl-input"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: WATERMARKS -->
                    <div id="paneWatermarks" class="tpl-pane">
                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-table-cells text-teal-700"></i> Repeating Text Watermark</div>
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 mb-3 cursor-pointer">
                                <input type="checkbox" name="text_watermark_enabled" value="1" <?= !empty($settings['text_watermark_enabled']) ? 'checked' : '' ?> class="rounded">
                                <span>Enable Repeating Background Text Watermark</span>
                            </label>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div><label class="tpl-field-label">Watermark Text</label><input type="text" name="text_watermark_text" maxlength="30" value="<?= e((string)$settings['text_watermark_text']) ?>" class="tpl-input"></div>
                                <div>
                                    <label class="tpl-field-label">Font Family</label>
                                    <select name="text_watermark_font_family" class="tpl-input">
                                        <?php foreach ($wmFonts as $val => $lbl): ?>
                                            <option value="<?= e($val) ?>" <?= (string)$settings['text_watermark_font_family'] === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div><label class="tpl-field-label">Font Size (mm)</label><input type="number" step="0.05" min="1" max="8" name="text_watermark_font_size" value="<?= e((string)$settings['text_watermark_font_size']) ?>" class="tpl-input"></div>
                                <div>
                                    <label class="tpl-field-label">Font Weight</label>
                                    <select name="text_watermark_font_weight" class="tpl-input">
                                        <?php foreach (['400' => 'Normal (400)', '600' => 'SemiBold (600)', '700' => 'Bold (700)', '800' => 'ExtraBold (800)'] as $w => $wl): ?>
                                            <option value="<?= e($w) ?>" <?= (string)$settings['text_watermark_font_weight'] === $w ? 'selected' : '' ?>><?= e($wl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div><label class="tpl-field-label">Color</label><input type="color" name="text_watermark_color" value="<?= e((string)$settings['text_watermark_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">Opacity (0.02 - 0.35)</label><input type="number" step="0.01" min="0.02" max="0.35" name="text_watermark_opacity" value="<?= e((string)$settings['text_watermark_opacity']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Horizontal Spacing (mm)</label><input type="number" step="0.1" min="4" max="40" name="text_watermark_spacing_x" value="<?= e((string)$settings['text_watermark_spacing_x']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Vertical Spacing (mm)</label><input type="number" step="0.05" min="1.5" max="30" name="text_watermark_spacing_y" value="<?= e((string)$settings['text_watermark_spacing_y']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Start X (mm)</label><input type="number" step="0.5" min="10" max="50" name="text_watermark_pos_x" value="<?= e((string)$settings['text_watermark_pos_x']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Start Y (mm)</label><input type="number" step="0.5" min="10" max="50" name="text_watermark_pos_y" value="<?= e((string)$settings['text_watermark_pos_y']) ?>" class="tpl-input"></div>
                            </div>
                        </div>

                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-circle-dot text-sky-700"></i> Central Logo Watermark</div>
                            <?php $wmLogoUrl = str_starts_with((string)$settings['logo_watermark_asset'], 'asset:') ? adminUrl('certificates/asset.php?uuid=' . urlencode(substr((string)$settings['logo_watermark_asset'], 6))) : adminUrl('certificates/asset.php?builtin=watermark_logo'); ?>
                            <div class="mb-3">
                                <input type="file" id="upl_watermark_logo" accept="image/png,image/jpeg,image/webp" class="sr-only js-asset-upload" tabindex="-1" data-asset-type="watermark_logo" data-target-input="inp_logo_watermark_asset" data-thumb="thumbWatermarkLogo" data-dz="dzWatermarkLogo">
                                <div id="dzWatermarkLogo" class="acesd-dz acesd-dz--compact has-file js-asset-dz" role="button" tabindex="0" data-input-id="upl_watermark_logo" data-idle-label="Central Watermark" aria-label="Drag and drop central watermark logo or press Enter to browse">
                                    <div class="js-dz-empty hidden">
                                        <div class="acesd-dz-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                                        <p class="acesd-dz-title">Drag &amp; drop watermark logo</p>
                                        <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse</span> &middot; PNG, JPG, WEBP</p>
                                    </div>
                                    <div class="js-dz-preview">
                                        <div class="acesd-dz-stage acesd-dz-stage--checker">
                                            <img id="thumbWatermarkLogo" src="<?= e($wmLogoUrl) ?>" alt="Central Watermark">
                                        </div>
                                        <div class="acesd-dz-meta">
                                            <div class="min-w-0 flex-1">
                                                <div class="acesd-dz-filename js-dz-name">Central Watermark</div>
                                                <span class="acesd-dz-badge acesd-dz-badge--saved js-dz-badge">Active</span>
                                            </div>
                                            <div class="acesd-dz-actions">
                                                <button type="button" class="acesd-dz-act js-dz-browse"><i class="fas fa-sync-alt"></i><span>Change</span></button>
                                                <button type="button" class="acesd-dz-act js-asset-reset" data-val="builtin" data-target-input="inp_logo_watermark_asset" data-thumb="thumbWatermarkLogo" data-dz="dzWatermarkLogo" data-builtin-url="<?= e(adminUrl('certificates/asset.php?builtin=watermark_logo')) ?>">Use Original</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-4 text-xs font-semibold text-slate-700 mt-2.5">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="logo_watermark_enabled" value="1" <?= !empty($settings['logo_watermark_enabled']) ? 'checked' : '' ?>> Enable Watermark</label>
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="logo_watermark_grayscale" value="1" <?= !empty($settings['logo_watermark_grayscale']) ? 'checked' : '' ?>> Grayscale Mode</label>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <div><label class="tpl-field-label">Width (mm)</label><input type="number" step="0.5" min="20" max="160" name="logo_watermark_width" value="<?= e((string)$settings['logo_watermark_width']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Height (mm)</label><input type="number" step="0.5" min="20" max="160" name="logo_watermark_height" value="<?= e((string)$settings['logo_watermark_height']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Opacity</label><input type="number" step="0.01" min="0.02" max="0.45" name="logo_watermark_opacity" value="<?= e((string)$settings['logo_watermark_opacity']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Pos X (mm)</label><input type="number" step="0.5" min="15" max="160" name="logo_watermark_pos_x" value="<?= e((string)$settings['logo_watermark_pos_x']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Pos Y (mm)</label><input type="number" step="0.5" min="30" max="220" name="logo_watermark_pos_y" value="<?= e((string)$settings['logo_watermark_pos_y']) ?>" class="tpl-input"></div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: CONTENT & PLACEHOLDERS -->
                    <div id="paneContent" class="tpl-pane">
                        <div class="rounded-xl bg-sky-50 border border-sky-200 p-3 mb-3">
                            <div class="text-[11px] font-bold text-sky-900 mb-1.5"><i class="fas fa-code mr-1"></i> Safe Dynamic Placeholders (Click to insert into last focused field)</div>
                            <div class="flex flex-wrap gap-1.5">
                                <?php foreach ($placeholders as $ph => $desc): ?>
                                    <button type="button" class="tpl-ph-chip js-insert-ph" data-ph="<?= e($ph) ?>" title="<?= e($desc) ?>"><?= e($ph) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="tpl-sec-card space-y-2.5">
                            <div class="tpl-sec-title"><i class="fas fa-list-ul text-indigo-600"></i> Labels, Place &amp; Date Format</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="tpl-field-label">Reg No. Label</label><input type="text" name="label_reg_no" maxlength="40" value="<?= e((string)$settings['label_reg_no']) ?>" class="tpl-input js-ph-target"></div>
                                <div><label class="tpl-field-label">Enroll. No. Label</label><input type="text" name="label_enroll_no" maxlength="40" value="<?= e((string)$settings['label_enroll_no']) ?>" class="tpl-input js-ph-target"></div>
                                <div><label class="tpl-field-label">Date Label</label><input type="text" name="label_date" maxlength="40" value="<?= e((string)$settings['label_date']) ?>" class="tpl-input js-ph-target"></div>
                                <div><label class="tpl-field-label">Place Label</label><input type="text" name="label_place" maxlength="40" value="<?= e((string)$settings['label_place']) ?>" class="tpl-input js-ph-target"></div>
                                <div><label class="tpl-field-label">Default Place</label><input type="text" name="default_place" maxlength="120" value="<?= e((string)$settings['default_place']) ?>" class="tpl-input js-ph-target"></div>
                                <div>
                                    <label class="tpl-field-label">Date Format</label>
                                    <select name="date_format" class="tpl-input">
                                        <?php foreach ($dateFormats as $df => $dlbl): ?>
                                            <option value="<?= e($df) ?>" <?= (string)$settings['date_format'] === $df ? 'selected' : '' ?>><?= e($dlbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="tpl-sec-card space-y-2.5">
                            <div class="tpl-sec-title"><i class="fas fa-paragraph text-emerald-700"></i> Certificate Body &amp; Footer Wording</div>
                            <div><label class="tpl-field-label">ACCREDITATION Heading</label><input type="text" name="accreditation_heading" maxlength="80" value="<?= e((string)$settings['accreditation_heading']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Introductory Sentence</label><input type="text" name="intro_sentence" maxlength="180" value="<?= e((string)$settings['intro_sentence']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Student Name Line</label><input type="text" name="student_name_tpl" maxlength="80" value="<?= e((string)$settings['student_name_tpl']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Course Completion Wording</label><input type="text" name="course_completion_line" maxlength="240" value="<?= e((string)$settings['course_completion_line']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Grade Wording</label><input type="text" name="grade_line" maxlength="120" value="<?= e((string)$settings['grade_line']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Award Wording Line 1</label><input type="text" name="award_wording_line_1" maxlength="220" value="<?= e((string)$settings['award_wording_line_1']) ?>" class="tpl-input js-ph-target"></div>
                            <div><label class="tpl-field-label">Award Wording Line 2</label><input type="text" name="award_wording_line_2" maxlength="220" value="<?= e((string)$settings['award_wording_line_2']) ?>" class="tpl-input js-ph-target"></div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="tpl-field-label">QR Code Label</label><input type="text" name="qr_label" maxlength="80" value="<?= e((string)$settings['qr_label']) ?>" class="tpl-input js-ph-target"></div>
                                <div><label class="tpl-field-label">Director Designation</label><input type="text" name="director_designation" maxlength="100" value="<?= e((string)$settings['director_designation']) ?>" class="tpl-input js-ph-target"></div>
                            </div>
                            <div><label class="tpl-field-label">Complete Grading Footer Description</label><textarea name="grading_footer_text" rows="2" maxlength="300" class="tpl-input js-ph-target"><?= e((string)$settings['grading_footer_text']) ?></textarea></div>
                        </div>
                    </div>

                    <!-- TAB 4: TYPOGRAPHY & STUDENT NAME FONT -->
                    <div id="paneTypography" class="tpl-pane">
                        <div class="tpl-sec-card space-y-2.5">
                            <div class="tpl-sec-title"><i class="fas fa-pen-nib text-purple-700"></i> Dynamic Student Name Typography</div>
                            <div class="rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-[11px] text-amber-900">
                                <strong>Approved Student Name Typography:</strong> ACESD self-hosts <strong>Cormorant Garamond Bold Italic (700)</strong> (SIL OFL 1.1, <code>assets/fonts/CormorantGaramond-BoldItalic.ttf</code>, pure black <code>#000000</code>, subtle <code>0.24</code> boldness stroke) locally with zero external CDNs, automatic sizing for long names, and cross-device consistency across Windows, Android, iOS, Linux &amp; cPanel.
                                <div class="mt-2 bg-white border border-amber-200 rounded-lg p-2 flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold text-slate-500 uppercase">Approved Sample Reference:</span>
                                    <img src="<?= e(adminUrl('certificates/asset.php?builtin=sample_name')) ?>" alt="Original sample Sanket Sidurkar" style="height:24px;width:auto;">
                                </div>
                            </div>
                            <div>
                                <label class="tpl-field-label">Student Name Font (Local Host Only)</label>
                                <select name="student_name_font_family" class="tpl-input">
                                    <?php foreach ($studentFonts as $val => $lbl): ?>
                                        <option value="<?= e($val) ?>" <?= (string)$settings['student_name_font_family'] === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div><label class="tpl-field-label">Size (mm)</label><input type="number" step="0.2" min="7" max="18" name="student_name_font_size" value="<?= e((string)$settings['student_name_font_size']) ?>" class="tpl-input"></div>
                                <div>
                                    <label class="tpl-field-label">Weight</label>
                                    <select name="student_name_font_weight" class="tpl-input">
                                        <?php foreach (['400' => '400', '600' => '600', '700' => '700', '900' => '900'] as $w => $wl): ?>
                                            <option value="<?= e($w) ?>" <?= (string)$settings['student_name_font_weight'] === $w ? 'selected' : '' ?>><?= e($wl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div><label class="tpl-field-label">Color</label><input type="color" name="student_name_color" value="<?= e((string)$settings['student_name_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div>
                                    <label class="tpl-field-label">Alignment</label>
                                    <select name="student_name_align" class="tpl-input">
                                        <option value="middle" <?= (string)$settings['student_name_align'] === 'middle' ? 'selected' : '' ?>>Center</option>
                                        <option value="start" <?= (string)$settings['student_name_align'] === 'start' ? 'selected' : '' ?>>Left</option>
                                        <option value="end" <?= (string)$settings['student_name_align'] === 'end' ? 'selected' : '' ?>>Right</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="tpl-field-label">Baseline Y Position (mm, locked by default)</label>
                                <input type="number" step="0.2" min="132" max="170" name="student_name_y" value="<?= e((string)$settings['student_name_y']) ?>" class="tpl-input js-lockable">
                            </div>
                        </div>

                        <div class="tpl-sec-card space-y-2.5">
                            <div class="tpl-sec-title"><i class="fas fa-text-height text-sky-700"></i> General Certificate Typography</div>
                            <div>
                                <label class="tpl-field-label">Certificate Serif/Sans Font Family</label>
                                <select name="body_font_family" class="tpl-input">
                                    <?php foreach ($bodyFonts as $val => $lbl): ?>
                                        <option value="<?= e($val) ?>" <?= (string)$settings['body_font_family'] === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div><label class="tpl-field-label">Accreditation Size</label><input type="number" step="0.1" min="5" max="13" name="accreditation_font_size" value="<?= e((string)$settings['accreditation_font_size']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Accreditation Color</label><input type="color" name="accreditation_color" value="<?= e((string)$settings['accreditation_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">Intro Size</label><input type="number" step="0.1" min="3.5" max="8.5" name="intro_font_size" value="<?= e((string)$settings['intro_font_size']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Intro Color</label><input type="color" name="intro_color" value="<?= e((string)$settings['intro_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">Course Size</label><input type="number" step="0.1" min="3.5" max="8.5" name="course_font_size" value="<?= e((string)$settings['course_font_size']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Course Color</label><input type="color" name="course_color" value="<?= e((string)$settings['course_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">Meta Size</label><input type="number" step="0.1" min="2.8" max="6.5" name="meta_font_size" value="<?= e((string)$settings['meta_font_size']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Meta Color</label><input type="color" name="meta_color" value="<?= e((string)$settings['meta_color']) ?>" class="tpl-input h-9 p-1"></div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 5: SIGNATURE, BORDER & LAYOUT -->
                    <div id="paneSignature" class="tpl-pane">
                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-signature text-indigo-700"></i> Authorized Director Signature (Private Storage)</div>
                            <?php $sigUuid = str_starts_with((string)$settings['signature_asset'], 'asset:') ? substr((string)$settings['signature_asset'], 6) : ''; ?>
                            <div class="mb-3">
                                <input type="file" id="upl_signature" accept="image/png,image/jpeg,image/webp" class="sr-only js-asset-upload" tabindex="-1" data-asset-type="signature" data-target-input="inp_signature_asset" data-thumb="thumbSignature" data-dz="dzSignature">
                                <div id="dzSignature" class="acesd-dz acesd-dz--compact js-asset-dz<?= $sigUuid !== '' ? ' has-file' : '' ?>" role="button" tabindex="0" data-input-id="upl_signature" data-idle-label="Director Signature" aria-label="Drag and drop director signature or press Enter to browse">
                                    <div class="js-dz-empty<?= $sigUuid !== '' ? ' hidden' : '' ?>">
                                        <div class="acesd-dz-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                                        <p class="acesd-dz-title">Drag &amp; drop signature PNG here</p>
                                        <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse</span> &middot; PNG (rec.), JPG, WEBP</p>
                                    </div>
                                    <div class="js-dz-preview<?= $sigUuid !== '' ? '' : ' hidden' ?>">
                                        <div class="acesd-dz-stage acesd-dz-stage--checker">
                                            <img id="thumbSignature" src="<?= $sigUuid !== '' ? e(adminUrl('certificates/asset.php?uuid=' . urlencode($sigUuid))) : '' ?>" alt="Director Signature">
                                        </div>
                                        <div class="acesd-dz-meta">
                                            <div class="min-w-0 flex-1">
                                                <div class="acesd-dz-filename js-dz-name">Director Signature</div>
                                                <span class="acesd-dz-badge acesd-dz-badge--saved js-dz-badge">Active</span>
                                            </div>
                                            <div class="acesd-dz-actions">
                                                <button type="button" class="acesd-dz-act js-dz-browse"><i class="fas fa-sync-alt"></i><span>Change</span></button>
                                                <button type="button" class="acesd-dz-act acesd-dz-act--remove js-asset-reset" data-val="" data-target-input="inp_signature_asset" data-thumb="thumbSignature" data-dz="dzSignature" data-builtin-url=""><i class="fas fa-times"></i><span>Remove</span></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer mt-2.5">
                                    <input type="checkbox" name="signature_enabled" value="1" <?= !empty($settings['signature_enabled']) ? 'checked' : '' ?>>
                                    <span>Render Signature Image When Uploaded</span>
                                </label>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                                <div><label class="tpl-field-label">Width (mm)</label><input type="number" step="0.5" min="14" max="75" name="signature_width" value="<?= e((string)$settings['signature_width']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Height (mm)</label><input type="number" step="0.5" min="6" max="40" name="signature_height" value="<?= e((string)$settings['signature_height']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Pos X (mm)</label><input type="number" step="0.5" min="110" max="175" name="signature_x" value="<?= e((string)$settings['signature_x']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Pos Y (mm)</label><input type="number" step="0.5" min="215" max="250" name="signature_y" value="<?= e((string)$settings['signature_y']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Line Color</label><input type="color" name="signature_line_color" value="<?= e((string)$settings['signature_line_color']) ?>" class="tpl-input h-9 p-1"></div>
                            </div>
                        </div>

                        <div class="tpl-sec-card space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div class="tpl-sec-title mb-0"><i class="fas fa-border-all text-sky-700"></i> Borders, Footer Divider &amp; Coordinates</div>
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-bold px-2.5 py-1 rounded-full bg-slate-200 text-slate-800 cursor-pointer">
                                    <input type="checkbox" id="chkLayoutLocked" name="layout_locked" value="1" <?= !empty($settings['layout_locked']) ? 'checked' : '' ?>>
                                    <span>Lock Approved Coordinates</span>
                                </label>
                            </div>

                            <?php $borderUrl = str_starts_with((string)$settings['border_asset'], 'asset:') ? adminUrl('certificates/asset.php?uuid=' . urlencode(substr((string)$settings['border_asset'], 6))) : adminUrl('certificates/asset.php?builtin=border'); ?>
                            <div>
                                <input type="file" id="upl_border" accept="image/png,image/jpeg,image/webp" class="sr-only js-asset-upload" tabindex="-1" data-asset-type="border" data-target-input="inp_border_asset" data-thumb="thumbBorder" data-dz="dzBorder">
                                <div id="dzBorder" class="acesd-dz acesd-dz--compact has-file js-asset-dz" role="button" tabindex="0" data-input-id="upl_border" data-idle-label="Certificate Border" aria-label="Drag and drop certificate border image or press Enter to browse">
                                    <div class="js-dz-empty hidden">
                                        <div class="acesd-dz-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                                        <p class="acesd-dz-title">Drag &amp; drop border image</p>
                                        <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse</span> &middot; PNG, JPG, WEBP</p>
                                    </div>
                                    <div class="js-dz-preview">
                                        <div class="acesd-dz-stage acesd-dz-stage--checker">
                                            <img id="thumbBorder" src="<?= e($borderUrl) ?>" alt="Border">
                                        </div>
                                        <div class="acesd-dz-meta">
                                            <div class="min-w-0 flex-1">
                                                <div class="acesd-dz-filename js-dz-name">Certificate Border</div>
                                                <span class="acesd-dz-badge acesd-dz-badge--saved js-dz-badge">Active</span>
                                            </div>
                                            <div class="acesd-dz-actions">
                                                <button type="button" class="acesd-dz-act js-dz-browse"><i class="fas fa-sync-alt"></i><span>Change</span></button>
                                                <button type="button" class="acesd-dz-act js-asset-reset" data-val="builtin" data-target-input="inp_border_asset" data-thumb="thumbBorder" data-dz="dzBorder" data-builtin-url="<?= e(adminUrl('certificates/asset.php?builtin=border')) ?>">Restore Original</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-4 text-xs font-semibold text-slate-700 mt-2.5">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="border_visible" value="1" <?= !empty($settings['border_visible']) ? 'checked' : '' ?>> Outer Border</label>
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="inner_border_visible" value="1" <?= !empty($settings['inner_border_visible']) ? 'checked' : '' ?>> Inner Dotted Border</label>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2">
                                <div><label class="tpl-field-label">Dotted Color</label><input type="color" name="inner_border_color" value="<?= e((string)$settings['inner_border_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">Dotted Width (mm)</label><input type="number" step="0.02" min="0.1" max="2" name="inner_border_width" value="<?= e((string)$settings['inner_border_width']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Dash Array</label><input type="text" name="inner_border_dash" value="<?= e((string)$settings['inner_border_dash']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Footer Line Width</label><input type="number" step="1" min="40" max="170" name="footer_divider_width" value="<?= e((string)$settings['footer_divider_width']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Line Thickness</label><input type="number" step="0.1" min="0.2" max="3" name="footer_divider_thickness" value="<?= e((string)$settings['footer_divider_thickness']) ?>" class="tpl-input"></div>
                                <div><label class="tpl-field-label">Divider Color</label><input type="color" name="footer_divider_color" value="<?= e((string)$settings['footer_divider_color']) ?>" class="tpl-input h-9 p-1"></div>
                                <div><label class="tpl-field-label">QR Pos X (mm)</label><input type="number" step="0.5" min="20" max="165" name="qr_x" value="<?= e((string)$settings['qr_x']) ?>" class="tpl-input js-lockable"></div>
                                <div><label class="tpl-field-label">QR Pos Y (mm)</label><input type="number" step="0.5" min="200" max="245" name="qr_y" value="<?= e((string)$settings['qr_y']) ?>" class="tpl-input js-lockable"></div>
                                <div><label class="tpl-field-label">QR Size (mm)</label><input type="number" step="0.5" min="18" max="46" name="qr_size" value="<?= e((string)$settings['qr_size']) ?>" class="tpl-input js-lockable"></div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 6: VERSION HISTORY -->
                    <div id="paneHistory" class="tpl-pane">
                        <div class="tpl-sec-card">
                            <div class="tpl-sec-title"><i class="fas fa-clock-rotate-left text-sky-700"></i> Template Version History &amp; Rollback</div>
                            <div id="tplVersionHistoryList" class="space-y-2 max-h-[520px] overflow-y-auto pr-1">
                                <?php foreach ($versions as $ver):
                                    $vst = (string)$ver['status'];
                                    $vCls = $vst === 'published' ? 'bg-emerald-100 text-emerald-800' : ($vst === 'draft' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700');
                                ?>
                                <div class="rounded-xl border border-slate-200 bg-white p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="font-mono font-bold text-slate-900">v<?= (int)$ver['version_number'] ?></span>
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase <?= $vCls ?>"><?= e($vst) ?></span>
                                            <span class="font-semibold text-slate-800 truncate"><?= e((string)$ver['version_label']) ?></span>
                                        </div>
                                        <div class="text-[11px] text-slate-500 mt-0.5">
                                            Created: <?= e((string)$ver['created_at']) ?>
                                            <?= !empty($ver['publisher_name']) ? ' &bull; Published by ' . e((string)$ver['publisher_name']) : '' ?>
                                        </div>
                                        <?php if (!empty($ver['notes'])): ?>
                                            <div class="text-[11px] text-slate-600 mt-0.5"><?= e((string)$ver['notes']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="btn btn-xs btn-outline-secondary js-restore-ver" data-vid="<?= (int)$ver['id'] ?>" data-pub="0">Load Draft</button>
                                        <button type="button" class="btn btn-xs btn-outline-primary js-restore-ver" data-vid="<?= (int)$ver['id'] ?>" data-pub="1">Restore &amp; Publish</button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- RIGHT: Live Certificate Preview & Visual Test Controls -->
            <div class="xl:col-span-7 space-y-3 xl:sticky xl:top-4">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-100">
                        <div>
                            <h5 class="text-sm font-bold text-[#0B1F3A] mb-0"><i class="fas fa-eye text-sky-600 mr-1.5"></i>Live Approved Certificate Preview (A4 Portrait)</h5>
                            <div class="text-[11px] text-slate-500">Isolated SVG/A4 renderer • Local font + local QR engine</div>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" id="btnRefreshPreview" class="btn btn-xs btn-outline-primary"><i class="fas fa-sync-alt mr-1"></i> Refresh Preview</button>
                            <button type="button" id="btnToggleCompare" class="btn btn-xs btn-outline-secondary"><i class="fas fa-columns mr-1"></i> Compare Original HTML</button>
                        </div>
                    </div>

                    <!-- Test Sample Inputs (Does not modify DB) -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3 text-xs">
                        <div><label class="tpl-field-label">Preview Student Name</label><input type="text" id="smpStudentName" value="Sanket Sidurkar" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Course</label><input type="text" id="smpCourseName" value="PYTHON" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Grade</label><input type="text" id="smpGrade" value="A" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Date</label><input type="date" id="smpIssueDate" value="2024-11-12" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Reg No.</label><input type="text" id="smpRegNo" value="E-3864" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Enroll No.</label><input type="text" id="smpEnrollNo" value="ACE/2024/PY/07" class="tpl-input"></div>
                        <div><label class="tpl-field-label">Preview Cert ID</label><input type="text" id="smpCertId" value="ACESD-CERT-2026-0001" class="tpl-input"></div>
                        <div class="flex items-end gap-1">
                            <button type="button" class="btn btn-xs btn-outline-secondary flex-1 js-sample-preset" data-name="Aishwarya Chandrasekhar Subramanian Venkatesh" data-course="DIPLOMA IN FULL STACK PYTHON &amp; CLOUD ARCHITECTURE" data-grade="A+" title="Test very long student &amp; course name">Long Test</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary js-sample-preset" data-name="Sanket Sidurkar" data-course="PYTHON" data-grade="A" title="Reset sample text">Reset</button>
                        </div>
                    </div>

                    <div id="previewCompareWrap">
                        <div class="tpl-preview-shell" id="livePreviewShell">
                            <iframe id="tplPreviewFrame" class="tpl-preview-frame" title="Live Certificate Preview"></iframe>
                        </div>
                        <div class="tpl-preview-shell hidden" id="originalCompareShell">
                            <div class="text-[11px] font-bold text-slate-700 mb-1.5 px-1">Approved Unaltered <code>certificate (1).html</code> Master Reference</div>
                            <iframe id="tplOriginalFrame" class="tpl-preview-frame" src="" title="Original Master Certificate"></iframe>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (() => {
        const CSRF_TOKEN = <?= json_encode($csrf) ?>;
        const ACTION_URL = 'template_actions.php';
        const ASSET_URL  = 'asset.php';

        const form = document.getElementById('tplSettingsForm');
        const previewFrame = document.getElementById('tplPreviewFrame');
        const alertBox = document.getElementById('tplAlertBox');
        let lastFocusedField = form?.querySelector('[name="course_completion_line"]') || null;
        let previewTimer = null;

        function showAlert(ok, msg) {
            if (!alertBox) return;
            alertBox.className = 'rounded-2xl mb-4 p-3 text-xs font-semibold border ' + (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900');
            alertBox.innerHTML = `<i class="fas ${ok ? 'fa-check-circle' : 'fa-exclamation-triangle'} mr-1.5"></i> ${String(msg || '').replace(/</g, '&lt;')}`;
            alertBox.classList.remove('hidden');
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        // Tabs
        document.querySelectorAll('.tpl-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.tpl-tab-btn').forEach(b => b.classList.toggle('active', b === btn));
                const target = btn.getAttribute('data-pane');
                document.querySelectorAll('.tpl-pane').forEach(p => p.classList.toggle('active', p.id === target));
            });
        });

        // Coordinate lock enforcement
        const chkLock = document.getElementById('chkLayoutLocked');
        function syncLockState() {
            const locked = !!chkLock?.checked;
            document.querySelectorAll('.js-lockable').forEach(inp => {
                inp.readOnly = locked;
                inp.classList.toggle('is-locked', locked);
            });
        }
        chkLock?.addEventListener('change', () => { syncLockState(); schedulePreview(); });
        syncLockState();

        // Placeholder chip insertion
        document.querySelectorAll('.js-ph-target').forEach(el => {
            el.addEventListener('focus', () => { lastFocusedField = el; });
        });
        document.querySelectorAll('.js-insert-ph').forEach(btn => {
            btn.addEventListener('click', () => {
                if (!lastFocusedField) return;
                const ph = btn.getAttribute('data-ph') || '';
                const start = lastFocusedField.selectionStart ?? lastFocusedField.value.length;
                const end   = lastFocusedField.selectionEnd ?? start;
                const v     = lastFocusedField.value;
                lastFocusedField.value = v.slice(0, start) + ph + v.slice(end);
                lastFocusedField.focus();
                schedulePreview();
            });
        });

        function collectSettingsObj() {
            const obj = {};
            const elements = Array.from(form.elements);
            elements.forEach(el => {
                if (!el.name || el.type === 'file') return;
                if (el.type === 'checkbox') {
                    obj[el.name] = el.checked ? '1' : '0';
                } else {
                    obj[el.name] = el.value;
                }
            });
            return obj;
        }

        function appendSampleFields(fd) {
            fd.append('sample_student_name', document.getElementById('smpStudentName')?.value || 'Sanket Sidurkar');
            fd.append('sample_course_name', document.getElementById('smpCourseName')?.value || 'PYTHON');
            fd.append('sample_grade', document.getElementById('smpGrade')?.value ?? 'A');
            fd.append('sample_issue_date', document.getElementById('smpIssueDate')?.value || '2024-11-12');
            fd.append('sample_reg_no', document.getElementById('smpRegNo')?.value || 'E-3864');
            fd.append('sample_enroll_no', document.getElementById('smpEnrollNo')?.value || 'ACE/2024/PY/07');
            fd.append('sample_certificate_id', document.getElementById('smpCertId')?.value || 'ACESD-CERT-2026-0001');
        }

        async function refreshLivePreview() {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', 'preview_html');
            fd.append('settings_json', JSON.stringify(collectSettingsObj()));
            appendSampleFields(fd);
            try {
                const resp = await fetch(ACTION_URL, { method: 'POST', body: fd });
                const html = await resp.text();
                if (previewFrame) {
                    previewFrame.srcdoc = html;
                }
            } catch (e) {
                showAlert(false, 'Unable to update live preview.');
            }
        }

        function schedulePreview() {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(refreshLivePreview, 240);
        }

        form?.addEventListener('input', schedulePreview);
        form?.addEventListener('change', schedulePreview);
        ['smpStudentName','smpCourseName','smpGrade','smpIssueDate','smpRegNo','smpEnrollNo','smpCertId'].forEach(id => {
            document.getElementById(id)?.addEventListener('input', schedulePreview);
        });
        document.getElementById('btnRefreshPreview')?.addEventListener('click', refreshLivePreview);

        document.querySelectorAll('.js-sample-preset').forEach(b => {
            b.addEventListener('click', () => {
                document.getElementById('smpStudentName').value = b.getAttribute('data-name') || '';
                document.getElementById('smpCourseName').value = b.getAttribute('data-course') || '';
                document.getElementById('smpGrade').value = b.getAttribute('data-grade') || '';
                refreshLivePreview();
            });
        });

        // Side-by-side compare toggle
        document.getElementById('btnToggleCompare')?.addEventListener('click', () => {
            const orig = document.getElementById('originalCompareShell');
            const wrap = document.getElementById('previewCompareWrap');
            const frame = document.getElementById('tplOriginalFrame');
            const isHidden = orig.classList.contains('hidden');
            orig.classList.toggle('hidden', !isHidden);
            wrap.classList.toggle('tpl-compare-grid', isHidden);
            if (isHidden && !frame.getAttribute('src')) {
                frame.src = `${ACTION_URL}?mode=original_html`;
            }
        });

        // Image Uploads (Header Logo, Watermark, Border, Signature) — Drag & Drop + Instant Preview
        async function uploadTemplateAsset(inp, file) {
            if (!file || !inp) return;
            const okTypes = ['image/png', 'image/jpeg', 'image/webp'];
            const extOk = /\.(png|jpe?g|webp)$/i.test(file.name || '');
            const t = (file.type || '').toLowerCase();
            if (!okTypes.includes(t) && !(t === '' && extOk)) {
                showAlert(false, 'Please upload a valid PNG, JPG, or WEBP image.');
                return;
            }
            const dzEl = document.getElementById(inp.getAttribute('data-dz') || '');
            const badgeEl = dzEl?.querySelector('.js-dz-badge');
            const nameEl = dzEl?.querySelector('.js-dz-name');
            const prevBadge = badgeEl?.textContent || '';
            if (badgeEl) {
                badgeEl.textContent = 'Uploading...';
                badgeEl.className = 'acesd-dz-badge acesd-dz-badge--saved js-dz-badge';
            }

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', 'upload_asset');
            fd.append('asset_type', inp.getAttribute('data-asset-type') || '');
            fd.append('asset_file', file);
            try {
                const resp = await fetch(ACTION_URL, { method: 'POST', body: fd });
                const d = await resp.json();
                if (!resp.ok || !d.success) {
                    if (badgeEl) badgeEl.textContent = prevBadge || 'Active';
                    showAlert(false, d.message || 'Image upload failed.');
                    return;
                }
                const hiddenEl = document.getElementById(inp.getAttribute('data-target-input'));
                if (hiddenEl) hiddenEl.value = d.asset_ref;
                const thumbEl = document.getElementById(inp.getAttribute('data-thumb'));
                if (thumbEl) {
                    thumbEl.src = d.preview_url;
                    thumbEl.classList.remove('hidden');
                }
                if (dzEl) {
                    dzEl.classList.add('has-file');
                    dzEl.querySelector('.js-dz-empty')?.classList.add('hidden');
                    dzEl.querySelector('.js-dz-preview')?.classList.remove('hidden');
                }
                if (nameEl) nameEl.textContent = file.name || dzEl?.getAttribute('data-idle-label') || 'Uploaded Image';
                if (badgeEl) {
                    badgeEl.textContent = 'Uploaded';
                    badgeEl.className = 'acesd-dz-badge acesd-dz-badge--ready js-dz-badge';
                }
                showAlert(true, 'Image uploaded cleanly and applied to live preview.');
                refreshLivePreview();
            } catch {
                if (badgeEl) badgeEl.textContent = prevBadge || 'Active';
                showAlert(false, 'Network error while uploading image.');
            } finally {
                inp.value = '';
            }
        }

        document.querySelectorAll('.js-asset-upload').forEach(inp => {
            inp.addEventListener('change', () => {
                const file = inp.files?.[0];
                if (file) uploadTemplateAsset(inp, file);
            });
        });

        document.querySelectorAll('.js-asset-dz').forEach(dz => {
            const inp = document.getElementById(dz.getAttribute('data-input-id') || '');
            let depth = 0;
            dz.addEventListener('click', (e) => {
                if (e.target.closest('.js-dz-browse')) {
                    e.stopPropagation();
                    inp?.click();
                    return;
                }
                if (e.target.closest('.js-asset-reset')) return;
                if (!dz.classList.contains('has-file')) inp?.click();
            });
            dz.addEventListener('keydown', (e) => {
                if ((e.key === 'Enter' || e.key === ' ') && !dz.classList.contains('has-file')) {
                    e.preventDefault();
                    inp?.click();
                }
            });
            ['dragenter', 'dragover'].forEach(evt => dz.addEventListener(evt, (e) => {
                e.preventDefault(); e.stopPropagation();
                if (evt === 'dragenter') depth++;
                dz.classList.add('is-dragover');
            }));
            ['dragleave', 'dragend'].forEach(evt => dz.addEventListener(evt, (e) => {
                e.preventDefault(); e.stopPropagation();
                if (evt === 'dragleave') depth = Math.max(0, depth - 1);
                if (depth === 0 || evt === 'dragend') dz.classList.remove('is-dragover');
            }));
            dz.addEventListener('drop', (e) => {
                e.preventDefault(); e.stopPropagation();
                depth = 0; dz.classList.remove('is-dragover');
                const file = e.dataTransfer?.files?.[0];
                if (file && inp) uploadTemplateAsset(inp, file);
            });
        });

        ['dragover', 'drop'].forEach(evt => window.addEventListener(evt, (e) => {
            if (!e.target.closest || !e.target.closest('.js-asset-dz')) e.preventDefault();
        }));

        document.querySelectorAll('.js-asset-reset').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const val = btn.getAttribute('data-val') ?? '';
                const hiddenEl = document.getElementById(btn.getAttribute('data-target-input'));
                const thumbEl = document.getElementById(btn.getAttribute('data-thumb'));
                const dzEl = document.getElementById(btn.getAttribute('data-dz') || '');
                const url = btn.getAttribute('data-builtin-url') || '';
                if (hiddenEl) hiddenEl.value = val;
                if (url) {
                    if (thumbEl) { thumbEl.src = url; thumbEl.classList.remove('hidden'); }
                    if (dzEl) {
                        dzEl.classList.add('has-file');
                        dzEl.querySelector('.js-dz-empty')?.classList.add('hidden');
                        dzEl.querySelector('.js-dz-preview')?.classList.remove('hidden');
                        const n = dzEl.querySelector('.js-dz-name');
                        if (n) n.textContent = dzEl.getAttribute('data-idle-label') || 'Original Asset';
                        const b = dzEl.querySelector('.js-dz-badge');
                        if (b) { b.textContent = 'Original'; b.className = 'acesd-dz-badge acesd-dz-badge--saved js-dz-badge'; }
                    }
                } else {
                    if (thumbEl) { thumbEl.removeAttribute('src'); }
                    if (dzEl) {
                        dzEl.classList.remove('has-file');
                        dzEl.querySelector('.js-dz-preview')?.classList.add('hidden');
                        dzEl.querySelector('.js-dz-empty')?.classList.remove('hidden');
                    }
                }
                refreshLivePreview();
            });
        });

        async function postTemplateAction(actionName, extra = {}) {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', actionName);
            fd.append('settings_json', JSON.stringify(collectSettingsObj()));
            Object.entries(extra).forEach(([k, v]) => fd.append(k, String(v)));
            const resp = await fetch(ACTION_URL, { method: 'POST', body: fd });
            const d = await resp.json();
            if (!resp.ok || !d.success) {
                showAlert(false, d.message || 'Operation failed.');
                return null;
            }
            showAlert(true, d.message || 'Saved.');
            if (d.settings) {
                applySettingsToForm(d.settings);
            }
            if (d.published?.version_number) {
                const el = document.getElementById('lblPubVer');
                if (el) el.textContent = d.published.version_number;
            }
            refreshLivePreview();
            setTimeout(() => window.location.reload(), 900);
            return d;
        }

        function applySettingsToForm(s) {
            Object.entries(s).forEach(([k, v]) => {
                const el = form?.elements[k];
                if (!el) return;
                if (el.type === 'checkbox') {
                    el.checked = Boolean(v) && v !== '0';
                } else {
                    el.value = v ?? '';
                }
            });
            syncLockState();
        }

        document.getElementById('btnSaveDraft')?.addEventListener('click', () => {
            postTemplateAction('save_draft', { version_label: 'Working Draft' });
        });

        document.getElementById('btnPublishTpl')?.addEventListener('click', () => {
            if (!confirm('Publish these template settings? All NEW official certificates will use this published template. Previously issued certificates will stay completely unchanged.')) return;
            const lbl = prompt('Optional template version label (leave blank for auto):', '') ?? '';
            postTemplateAction('publish', { version_label: lbl });
        });

        document.getElementById('btnResetDraft')?.addEventListener('click', () => {
            if (!confirm('Load all final approved certificate (1).html (v2) settings into your draft editor?')) return;
            postTemplateAction('reset_original', { publish_immediately: '0' });
        });

        document.getElementById('btnResetPublish')?.addEventListener('click', () => {
            if (!confirm('Reset and immediately PUBLISH the final approved certificate (1).html (v2) design?')) return;
            postTemplateAction('reset_original', { publish_immediately: '1' });
        });

        document.querySelectorAll('.js-restore-ver').forEach(btn => {
            btn.addEventListener('click', () => {
                const vid = btn.getAttribute('data-vid');
                const pub = btn.getAttribute('data-pub') === '1';
                const msg = pub
                    ? 'Restore and immediately PUBLISH this previous template version?'
                    : 'Load this previous template version into the draft editor?';
                if (!confirm(msg)) return;
                postTemplateAction('restore_version', { version_id: vid, publish_immediately: pub ? '1' : '0' });
            });
        });

        async function openTestPrint() {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', 'test_print');
            fd.append('settings_json', JSON.stringify(collectSettingsObj()));
            appendSampleFields(fd);
            const win = window.open('', '_blank', 'width=900,height=1050');
            if (!win) {
                showAlert(false, 'Popup blocked. Please allow popups for Test Print.');
                return;
            }
            win.document.write('<p style="font-family:sans-serif;padding:24px;">Preparing A4 Certificate Print Preview...</p>');
            try {
                const resp = await fetch(ACTION_URL, { method: 'POST', body: fd });
                const html = await resp.text();
                win.document.open();
                win.document.write(html);
                win.document.close();
            } catch {
                win.close();
                showAlert(false, 'Unable to open A4 test print window.');
            }
        }
        document.getElementById('btnTestPrint')?.addEventListener('click', openTestPrint);
        document.getElementById('mobTestPrintBtn')?.addEventListener('click', openTestPrint);

        // Initial preview render
        refreshLivePreview();
    })();
    </script>
</body>
</html>
