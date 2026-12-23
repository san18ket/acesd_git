<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!function_exists('renderPhotoUploadComponent')) {
    /**
     * Shared Photograph Upload Component (Student Photo & Institute Owner Photo)
     *
     * Modern drag-and-drop dropzone matching admin/certificates/signature.php:
     * - Click, drag & drop, or Enter/Space browse trigger
     * - Instant inline preview inside the upload box
     * - Change & Remove controls with filename, size, and pixel dimensions
     * - Existing photo preview during editing
     * - JPG, PNG & WEBP support, 2 MB recommended limit
     * - Pure inline SVGs so it renders cleanly with or without Font Awesome
     */
    function renderPhotoUploadComponent(array $opts): string
    {
        $inputName   = (string)($opts['input_name'] ?? 'profile_photo');
        $removeName  = (string)($opts['remove_name'] ?? ('remove_' . $inputName));
        $idPrefix    = (string)($opts['id_prefix'] ?? ('photo_' . preg_replace('/[^a-z0-9_]/i', '_', $inputName)));
        $label       = (string)($opts['label'] ?? 'Photograph');
        $subLabel    = (string)($opts['sub_label'] ?? 'Clear passport-size front-facing photograph');
        $existingUrl = trim((string)($opts['existing_url'] ?? ''));
        $required    = !empty($opts['required']);
        $error       = trim((string)($opts['error'] ?? ''));
        $hasExisting = $existingUrl !== '';

        $inputId     = $idPrefix . '_input';
        $zoneId      = $idPrefix . '_zone';
        $emptyId     = $idPrefix . '_empty';
        $previewId   = $idPrefix . '_preview';
        $titleId     = $idPrefix . '_title';
        $imgId       = $idPrefix . '_img';
        $metaId      = $idPrefix . '_meta';
        $nameId      = $idPrefix . '_name';
        $sizeId      = $idPrefix . '_size';
        $replaceId   = $idPrefix . '_replace';
        $removeId    = $idPrefix . '_remove';
        $removeHidId = $idPrefix . '_remove_flag';
        $errId       = $idPrefix . '_err';

        $dropIdleText = $required
            ? 'Drag & drop photograph here'
            : 'Drag & drop your photograph here';

        ob_start();
        ?>
        <div class="acesd-photo-field" data-photo-widget="<?= e($idPrefix) ?>" data-max-bytes="2097152" data-idle-title="<?= e($dropIdleText) ?>">
            <div class="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2 mb-2">
                <label for="<?= e($inputId) ?>" class="block text-xs font-bold tracking-[0.06em] text-[#002d54] uppercase mb-0">
                    <?= e($label) ?><?= $required ? ' <span class="text-rose-600">*</span>' : ' <span class="text-[11px] font-medium normal-case text-slate-400">(Optional)</span>' ?>
                </label>
                <span class="text-[11px] font-medium text-slate-500"><?= e($subLabel) ?></span>
            </div>

            <input
                type="file"
                id="<?= e($inputId) ?>"
                name="<?= e($inputName) ?>"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                class="sr-only js-photo-input"
                tabindex="-1"
                data-has-existing="<?= $hasExisting ? '1' : '0' ?>"
                data-existing-url="<?= e($existingUrl) ?>"
            />
            <input type="hidden" id="<?= e($removeHidId) ?>" name="<?= e($removeName) ?>" value="0" />

            <div
                id="<?= e($zoneId) ?>"
                class="acesd-dz acesd-photo-box<?= $hasExisting ? ' has-file' : '' ?><?= $error !== '' ? ' is-invalid' : '' ?>"
                role="button"
                tabindex="0"
                aria-label="<?= e('Drag and drop ' . strtolower($label) . ' here or press Enter to browse') ?>"
            >
                <!-- Idle / Drag State -->
                <div id="<?= e($emptyId) ?>" class="<?= $hasExisting ? 'hidden' : '' ?>">
                    <div class="acesd-dz-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" style="width:24px;height:24px;" aria-hidden="true">
                            <path d="M16 16l-4-4-4 4" />
                            <path d="M12 12v9" />
                            <path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3" />
                        </svg>
                    </div>
                    <p id="<?= e($titleId) ?>" class="acesd-dz-title"><?= e($dropIdleText) ?></p>
                    <p class="acesd-dz-sub">
                        or <span class="acesd-dz-browse">browse from your device</span>
                    </p>
                    <div class="acesd-dz-chips">
                        <span class="acesd-dz-chip acesd-dz-chip--rec">JPG</span>
                        <span class="acesd-dz-chip">PNG</span>
                        <span class="acesd-dz-chip">WEBP</span>
                        <span class="acesd-dz-chip">Max 2 MB</span>
                    </div>
                </div>

                <!-- Selected / Existing Image Preview State (Inside Upload Box) -->
                <div id="<?= e($previewId) ?>" class="<?= $hasExisting ? '' : 'hidden' ?>">
                    <div class="acesd-dz-stage">
                        <img
                            id="<?= e($imgId) ?>"
                            src="<?= $hasExisting ? e($existingUrl) : '' ?>"
                            alt="<?= e($label) ?> preview"
                            class="is-cover-photo"
                        />
                    </div>
                    <div class="acesd-dz-meta">
                        <div class="min-w-0 flex-1">
                            <div id="<?= e($nameId) ?>" class="acesd-dz-filename"><?= $hasExisting ? 'Current Photograph' : '' ?></div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                <span id="<?= e($metaId) ?>" class="acesd-dz-badge <?= $hasExisting ? 'acesd-dz-badge--saved' : 'acesd-dz-badge--ready' ?>">
                                    <?= $hasExisting ? 'Saved on file' : 'Ready to upload' ?>
                                </span>
                                <span id="<?= e($sizeId) ?>" class="acesd-dz-fileinfo<?= $hasExisting ? ' hidden' : '' ?>"></span>
                            </div>
                        </div>
                        <div class="acesd-dz-actions">
                            <button
                                type="button"
                                id="<?= e($replaceId) ?>"
                                class="js-photo-trigger acesd-dz-act"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px;" aria-hidden="true">
                                    <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
                                    <path d="M3 3v5h5" />
                                    <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" />
                                    <path d="M16 16h5v5" />
                                </svg>
                                <span>Change</span>
                            </button>
                            <button
                                type="button"
                                id="<?= e($removeId) ?>"
                                class="js-photo-remove acesd-dz-act acesd-dz-act--remove"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px;" aria-hidden="true">
                                    <path d="M18 6L6 18" />
                                    <path d="M6 6l12 12" />
                                </svg>
                                <span>Remove</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p id="<?= e($errId) ?>" class="<?= $error !== '' ? '' : 'hidden ' ?>mt-1.5 text-xs font-medium text-rose-600 mb-0" role="alert"><?= e($error) ?></p>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
