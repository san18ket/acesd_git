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
     * Features:
     * - Professional upload box with drag & drop
     * - Instant client-side preview
     * - Replace & Remove options
     * - Existing photo preview during editing
     * - Clean default avatar
     * - JPG, PNG & WEBP support, 2 MB recommended limit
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
        $isOwner     = !empty($opts['is_owner']);
        $hasExisting = $existingUrl !== '';

        $inputId     = $idPrefix . '_input';
        $zoneId      = $idPrefix . '_zone';
        $imgId       = $idPrefix . '_img';
        $avatarId    = $idPrefix . '_avatar';
        $metaId      = $idPrefix . '_meta';
        $nameId      = $idPrefix . '_name';
        $sizeId      = $idPrefix . '_size';
        $replaceId   = $idPrefix . '_replace';
        $removeId    = $idPrefix . '_remove';
        $removeHidId = $idPrefix . '_remove_flag';
        $errId       = $idPrefix . '_err';

        ob_start();
        ?>
        <div class="acesd-photo-field" data-photo-widget="<?= e($idPrefix) ?>" data-max-bytes="2097152">
            <div class="flex items-center justify-between gap-2 mb-2">
                <label for="<?= e($inputId) ?>" class="block text-xs font-bold tracking-[0.06em] text-[#002d54] uppercase mb-0">
                    <?= e($label) ?><?= $required ? ' <span class="text-rose-600">*</span>' : ' <span class="text-[11px] font-medium normal-case text-slate-400">(Optional)</span>' ?>
                </label>
                <span class="text-[11px] font-medium text-slate-500">JPG, PNG, WEBP &middot; Max 2 MB</span>
            </div>

            <div id="<?= e($zoneId) ?>" class="acesd-photo-box relative flex flex-col sm:flex-row items-center gap-4 rounded-2xl border-2 border-dashed <?= $error !== '' ? 'border-rose-400 bg-rose-50/40' : 'border-slate-300 bg-slate-50/70' ?> p-4 transition-all duration-150 hover:border-[#1C5973] hover:bg-sky-50/30">
                <input
                    type="file"
                    id="<?= e($inputId) ?>"
                    name="<?= e($inputName) ?>"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    class="sr-only js-photo-input"
                    data-has-existing="<?= $hasExisting ? '1' : '0' ?>"
                    data-existing-url="<?= e($existingUrl) ?>"
                />
                <input type="hidden" id="<?= e($removeHidId) ?>" name="<?= e($removeName) ?>" value="0" />

                <!-- Avatar / Preview Circle -->
                <div class="relative size-20 shrink-0 overflow-hidden rounded-2xl border-2 border-white bg-white shadow-sm ring-1 ring-slate-200 flex items-center justify-center">
                    <img
                        id="<?= e($imgId) ?>"
                        src="<?= $hasExisting ? e($existingUrl) : '' ?>"
                        alt="<?= e($label) ?> preview"
                        class="size-full object-cover <?= $hasExisting ? '' : 'hidden' ?>"
                    />
                    <div id="<?= e($avatarId) ?>" class="<?= $hasExisting ? 'hidden' : 'flex' ?> size-full flex-col items-center justify-center bg-gradient-to-br from-slate-100 to-sky-50 text-slate-400">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="size-9 text-[#1C5973]/60" aria-hidden="true">
                            <?php if ($isOwner): ?>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                            <?php else: ?>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                            <?php endif; ?>
                        </svg>
                    </div>
                </div>

                <!-- Details & Controls -->
                <div class="min-w-0 flex-1 text-center sm:text-left">
                    <p class="text-xs font-semibold text-slate-800 mb-0.5"><?= e($subLabel) ?></p>
                    <p id="<?= e($metaId) ?>" class="text-[11px] text-slate-500 mb-2">
                        <?php if ($hasExisting): ?>
                            <span class="font-semibold text-emerald-700">Current photograph on file</span>
                        <?php else: ?>
                            Click upload or drag &amp; drop an image file here (recommended max 2 MB).
                        <?php endif; ?>
                    </p>
                    <p id="<?= e($nameId) ?>" class="hidden text-[11px] font-mono font-semibold text-sky-800 truncate mb-0.5"></p>
                    <p id="<?= e($sizeId) ?>" class="hidden text-[10px] text-slate-500 mb-2"></p>

                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                        <button
                            type="button"
                            id="<?= e($replaceId) ?>"
                            class="js-photo-trigger inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-[#1C5973]/30 bg-white px-3 py-1.5 text-xs font-semibold text-[#1C5973] shadow-2xs transition hover:bg-[#1C5973] hover:text-white"
                        >
                            <span><?= $hasExisting ? 'Replace Photo' : 'Upload Photo' ?></span>
                        </button>
                        <button
                            type="button"
                            id="<?= e($removeId) ?>"
                            class="js-photo-remove <?= $hasExisting ? 'inline-flex' : 'hidden' ?> cursor-pointer items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                        >
                            <span>Remove</span>
                        </button>
                    </div>
                </div>
            </div>

            <p id="<?= e($errId) ?>" class="<?= $error !== '' ? '' : 'hidden ' ?>mt-1.5 text-xs font-medium text-rose-600" role="alert"><?= e($error) ?></p>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
