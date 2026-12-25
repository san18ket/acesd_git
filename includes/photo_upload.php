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
     * Strict mutually-exclusive visual state via data-photo-state="empty|preview|saved":
     *  - empty:   shows placeholder, Take Photo, Choose Photo; HIDES preview image, Remove Photo, filename/size/badge
     *  - preview: shows selected/captured photo, Take Photo, Change Photo, Remove Photo, filename/size/badge; HIDES placeholder
     *  - saved:   shows existing DB photo, Take Photo, Change Photo, Remove Photo, saved badge; HIDES placeholder
     *
     * Take Photo ALWAYS opens the live MediaDevices camera modal (never silently triggers the OS file picker).
     */
    function renderPhotoUploadComponent(array $opts): string
    {
        $inputName    = (string)($opts['input_name'] ?? 'profile_photo');
        $removeName   = (string)($opts['remove_name'] ?? ('remove_' . $inputName));
        $idPrefix     = (string)($opts['id_prefix'] ?? ('photo_' . preg_replace('/[^a-z0-9_]/i', '_', $inputName)));
        $label        = (string)($opts['label'] ?? 'Photograph');
        $subLabel     = (string)($opts['sub_label'] ?? 'Clear front-facing passport-size photograph (JPG, PNG, or WEBP, max 2 MB).');
        $existingUrl  = trim((string)($opts['existing_url'] ?? ''));
        $required     = !empty($opts['required']);
        $error        = trim((string)($opts['error'] ?? ''));
        $hasExisting  = $existingUrl !== '';
        $hadPostFail  = !empty($opts['reselect_notice']);
        $initialState = $hasExisting ? 'saved' : 'empty';

        $inputId     = $idPrefix . '_input';
        $zoneId      = $idPrefix . '_zone';
        $emptyId     = $idPrefix . '_empty';
        $previewId   = $idPrefix . '_preview';
        $imgId       = $idPrefix . '_img';
        $metaId      = $idPrefix . '_meta';
        $nameId      = $idPrefix . '_name';
        $sizeId      = $idPrefix . '_size';
        $removeHidId = $idPrefix . '_remove_flag';
        $errId       = $idPrefix . '_err';

        ob_start();
        ?>
        <div
            class="acesd-photo-uploader<?= $error !== '' ? ' is-invalid' : '' ?><?= $hasExisting ? ' has-file' : '' ?>"
            data-photo-widget="<?= e($idPrefix) ?>"
            data-photo-state="<?= e($initialState) ?>"
            data-max-bytes="2097152"
            data-required="<?= $required ? '1' : '0' ?>"
            data-field-label="<?= e($label) ?>"
        >
            <input
                type="file"
                id="<?= e($inputId) ?>"
                name="<?= e($inputName) ?>"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                class="sr-only js-photo-input"
                tabindex="-1"
                data-has-existing="<?= $hasExisting ? '1' : '0' ?>"
                data-existing-url="<?= e($existingUrl) ?>"
                data-progress-photo="<?= $required ? 'required' : 'optional' ?>"
                <?= $required && !$hasExisting ? 'aria-required="true"' : '' ?>
            />
            <input type="hidden" id="<?= e($removeHidId) ?>" name="<?= e($removeName) ?>" value="0" />

            <div
                id="<?= e($zoneId) ?>"
                class="acesd-photo-card acesd-photo-box<?= $hasExisting ? ' has-file' : '' ?><?= $error !== '' ? ' is-invalid' : '' ?>"
            >
                <!-- Left: Circular Portrait Preview (strictly placeholder OR image — never both) -->
                <div class="acesd-photo-avatar-wrap">
                    <div id="<?= e($emptyId) ?>" class="acesd-photo-placeholder" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="acesd-photo-placeholder__icon" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="8" r="4"></circle>
                            <path d="M5 20a7 7 0 0 1 14 0"></path>
                        </svg>
                    </div>
                    <div id="<?= e($previewId) ?>" class="acesd-photo-preview">
                        <img
                            id="<?= e($imgId) ?>"
                            src="<?= $hasExisting ? e($existingUrl) : '' ?>"
                            alt="<?= e($label) ?> preview"
                            class="acesd-photo-preview__img"
                        />
                    </div>
                </div>

                <!-- Right: Label, Info & Action Controls -->
                <div class="acesd-photo-body">
                    <div class="acesd-photo-heading">
                        <span class="acesd-photo-title">
                            <?= e($label) ?>
                            <?php if ($required): ?>
                                <span class="acesd-req-star" aria-hidden="true">*</span>
                            <?php else: ?>
                                <span class="acesd-opt-tag">(Optional)</span>
                            <?php endif; ?>
                        </span>
                        <span id="<?= e($metaId) ?>" class="acesd-dz-badge acesd-photo-badge<?= $hasExisting ? ' acesd-dz-badge--saved' : '' ?>">
                            <?= $hasExisting ? 'Saved on file' : 'Photo selected' ?>
                        </span>
                    </div>

                    <p class="acesd-photo-hint"><?= e($subLabel) ?></p>
                    <p id="<?= e($nameId) ?>" class="acesd-photo-meta-line">
                        <?= $hasExisting ? 'Current saved photograph will be kept unless changed or removed.' : '' ?>
                    </p>
                    <p id="<?= e($sizeId) ?>" class="acesd-dz-fileinfo acesd-photo-fileinfo"></p>

                    <div class="acesd-photo-actions">
                        <button
                            type="button"
                            class="js-photo-camera acesd-photo-btn acesd-photo-btn--camera"
                            aria-label="<?= e('Take ' . strtolower($label) . ' using live camera') ?>"
                        >
                            <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"></path>
                                <circle cx="12" cy="13" r="3"></circle>
                            </svg>
                            <span>Take Photo</span>
                        </button>

                        <button
                            type="button"
                            class="js-photo-trigger acesd-photo-btn acesd-photo-btn--choose"
                            aria-label="<?= e(($hasExisting ? 'Change ' : 'Choose ') . strtolower($label) . ' from device') ?>"
                        >
                            <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="17 8 12 3 7 8"></polyline>
                                <line x1="12" y1="3" x2="12" y2="15"></line>
                            </svg>
                            <span class="js-photo-trigger-label"><?= $hasExisting ? 'Change Photo' : 'Choose Photo' ?></span>
                        </button>

                        <button
                            type="button"
                            class="js-photo-remove acesd-photo-btn acesd-photo-btn--remove"
                            aria-label="<?= e('Remove ' . strtolower($label)) ?>"
                        >
                            <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="3 6 5 6 21 6"></polyline>
                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                <path d="M10 11v6"></path>
                                <path d="M14 11v6"></path>
                            </svg>
                            <span>Remove Photo</span>
                        </button>
                    </div>

                    <div class="acesd-dz-chips acesd-photo-chips">
                        <span class="acesd-dz-chip acesd-dz-chip--rec">JPG</span>
                        <span class="acesd-dz-chip">PNG</span>
                        <span class="acesd-dz-chip">WEBP</span>
                        <span class="acesd-dz-chip">Max 2 MB</span>
                        <span class="acesd-dz-chip acesd-photo-drag-tip">or drag &amp; drop here</span>
                    </div>

                    <?php if ($hadPostFail): ?>
                        <p class="acesd-photo-reselect" role="status">
                            For your security, please select or capture your newly chosen photo again before resubmitting.
                        </p>
                    <?php endif; ?>

                    <p id="<?= e($errId) ?>" class="acesd-field-error<?= $error !== '' ? '' : ' is-empty-err' ?>" role="alert"><?= e($error) ?></p>
                </div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
