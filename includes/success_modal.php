<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!function_exists('renderRegistrationSuccessModal')) {
    /**
     * Reusable Accessible Registration & Edit Success Modal
     * Zero external libraries (no SweetAlert2). Works across Public, Admin & Institute contexts.
     *
     * Note: JS automatically moves open modals directly under <body> so sticky navbars
     * can never appear above the backdrop overlay.
     *
     * @param array{
     *   id?: string,
     *   open?: bool,
     *   wide?: bool,
     *   kicker?: string,
     *   title?: string,
     *   message?: string,
     *   ref_label?: string,
     *   ref_value?: string,
     *   photo_url?: string,
     *   status_text?: string,
     *   status_tone?: string,
     *   details?: array<int, array{label: string, value: string, mono?: bool, wide?: bool}>,
     *   note?: string,
     *   ack_download_url?: string,
     *   ack_print_url?: string,
     *   ack_filename?: string,
     *   primary_label?: string,
     *   primary_url?: string,
     *   actions?: array<int, array{label: string, url?: string, variant?: string, close?: bool}>
     * } $opts
     */
    function renderRegistrationSuccessModal(array $opts): string
    {
        $modalId      = (string)($opts['id'] ?? 'acesd-success-modal');
        $isOpen       = !empty($opts['open']);
        $isWide       = !empty($opts['wide']) || !empty($opts['ack_download_url']) || !empty($opts['ack_print_url']);
        $kicker       = (string)($opts['kicker'] ?? 'Saved');
        $title        = (string)($opts['title'] ?? 'Registration Successful!');
        $message      = (string)($opts['message'] ?? '');
        $refLabel     = (string)($opts['ref_label'] ?? 'Reference No.');
        $refValue     = trim((string)($opts['ref_value'] ?? ''));
        $photoUrl     = trim((string)($opts['photo_url'] ?? ''));
        $statusText   = trim((string)($opts['status_text'] ?? ''));
        $statusTone   = (string)($opts['status_tone'] ?? 'amber'); // 'green' | 'amber' | 'navy'
        $details      = is_array($opts['details'] ?? null) ? $opts['details'] : [];
        $note         = trim((string)($opts['note'] ?? ''));
        $ackDlUrl     = trim((string)($opts['ack_download_url'] ?? ''));
        $ackPrintUrl  = trim((string)($opts['ack_print_url'] ?? ''));
        $ackFilename  = trim((string)($opts['ack_filename'] ?? 'ACESD-Acknowledgement.pdf'));
        $actions      = is_array($opts['actions'] ?? null) ? $opts['actions'] : [];
        $titleId      = $modalId . '-title';
        $refId        = $modalId . '-ref';
        $copyBtnId    = $modalId . '-copy';

        if (empty($actions)) {
            $actions = [
                ['label' => (string)($opts['primary_label'] ?? 'Done'), 'variant' => 'primary', 'close' => true],
            ];
        }

        $badgeCls = match ($statusTone) {
            'green' => 'acesd-modal-badge is-green',
            'navy'  => 'acesd-modal-badge is-navy',
            default => 'acesd-modal-badge is-amber',
        };

        ob_start();
        ?>
        <div
            id="<?= e($modalId) ?>"
            class="acesd-success-modal<?= $isOpen ? ' is-open' : '' ?><?= $isWide ? ' is-wide' : '' ?>"
            role="dialog"
            aria-modal="true"
            aria-labelledby="<?= e($titleId) ?>"
            aria-hidden="<?= $isOpen ? 'false' : 'true' ?>"
            data-success-modal
            <?= $isOpen ? 'data-open-on-load="1"' : '' ?>
        >
            <div class="acesd-success-modal__backdrop" data-modal-close></div>
            <div class="acesd-success-modal__panel" role="document">
                <button
                    type="button"
                    class="acesd-success-modal__close"
                    aria-label="Close confirmation dialog"
                    data-modal-close
                >
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"></path>
                        <path d="m6 6 12 12"></path>
                    </svg>
                </button>

                <div class="acesd-success-modal__body">
                    <div class="acesd-success-modal__head">
                        <?php if ($photoUrl !== ''): ?>
                            <img src="<?= e($photoUrl) ?>" alt="Applicant photograph" class="acesd-success-modal__photo" />
                        <?php endif; ?>
                        <div class="acesd-success-check" aria-hidden="true">
                            <svg viewBox="0 0 52 52" class="acesd-success-check__svg">
                                <circle class="acesd-success-check__circle" cx="26" cy="26" r="24" fill="none" />
                                <path class="acesd-success-check__mark" fill="none" d="M15 27l7.5 7.5L37.5 18" />
                            </svg>
                        </div>
                        <p class="acesd-success-modal__kicker"><?= e($kicker) ?></p>
                        <h2 id="<?= e($titleId) ?>" class="acesd-success-modal__title"><?= e($title) ?></h2>
                        <?php if ($message !== ''): ?>
                            <p class="acesd-success-modal__message"><?= e($message) ?></p>
                        <?php endif; ?>
                    </div>

                    <?php if ($refValue !== ''): ?>
                        <div class="acesd-success-modal__refbox">
                            <div class="min-w-0 flex-1">
                                <p class="acesd-success-modal__reflabel"><?= e($refLabel) ?></p>
                                <p id="<?= e($refId) ?>" class="acesd-success-modal__refval"><?= e($refValue) ?></p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <?php if ($statusText !== ''): ?>
                                    <span class="<?= e($badgeCls) ?>">
                                        <span class="acesd-modal-badge__dot" aria-hidden="true"></span>
                                        <span><?= e($statusText) ?></span>
                                    </span>
                                <?php endif; ?>
                                <button
                                    type="button"
                                    id="<?= e($copyBtnId) ?>"
                                    class="acesd-success-modal__copy"
                                    data-copy-ref="<?= e($refId) ?>"
                                >
                                    <svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                    </svg>
                                    <span>Copy Reference</span>
                                </button>
                            </div>
                        </div>
                    <?php elseif ($statusText !== ''): ?>
                        <div class="flex justify-center">
                            <span class="<?= e($badgeCls) ?>">
                                <span class="acesd-modal-badge__dot" aria-hidden="true"></span>
                                <span><?= e($statusText) ?></span>
                            </span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($details)): ?>
                        <dl class="acesd-success-modal__details">
                            <?php foreach ($details as $d):
                                $val = trim((string)($d['value'] ?? ''));
                                if ($val === '') {
                                    continue;
                                }
                                $isWideDetail = !empty($d['wide']);
                                $isMono       = !empty($d['mono']);
                            ?>
                                <div class="acesd-success-modal__detail<?= $isWideDetail ? ' is-wide' : '' ?>">
                                    <dt><?= e((string)($d['label'] ?? '')) ?></dt>
                                    <dd class="<?= $isMono ? 'is-mono' : '' ?>"><?= e($val) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>

                    <?php if ($note !== ''): ?>
                        <div class="acesd-success-modal__note">
                            <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                <path d="m9 12 2 2 4-4"></path>
                            </svg>
                            <span><?= e($note) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($ackDlUrl !== '' || $ackPrintUrl !== ''): ?>
                        <div class="acesd-ack-actions">
                            <?php if ($ackDlUrl !== ''): ?>
                                <button
                                    type="button"
                                    class="acesd-modal-btn is-primary acesd-ack-btn"
                                    data-ack-download="<?= e($ackDlUrl) ?>"
                                    data-ack-filename="<?= e($ackFilename) ?>"
                                >
                                    <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                        <polyline points="7 10 12 15 17 10"></polyline>
                                        <line x1="12" y1="15" x2="12" y2="3"></line>
                                    </svg>
                                    <span>Download Acknowledgement</span>
                                </button>
                            <?php endif; ?>
                            <?php if ($ackPrintUrl !== ''): ?>
                                <button
                                    type="button"
                                    class="acesd-modal-btn is-secondary acesd-ack-btn"
                                    data-ack-print="<?= e($ackPrintUrl) ?>"
                                >
                                    <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                        <rect x="6" y="14" width="12" height="8"></rect>
                                    </svg>
                                    <span>Print Acknowledgement</span>
                                </button>
                            <?php endif; ?>
                        </div>
                        <p class="acesd-ack-error hidden" data-ack-error role="alert"></p>
                    <?php endif; ?>
                </div>

                <div class="acesd-success-modal__footer">
                    <?php foreach ($actions as $act):
                        $aLabel   = (string)($act['label'] ?? 'Done');
                        $aUrl     = trim((string)($act['url'] ?? ''));
                        $aPostUrl = trim((string)($act['post_url'] ?? ''));
                        $aHidden  = is_array($act['hidden_fields'] ?? null) ? $act['hidden_fields'] : [];
                        $variant  = (string)($act['variant'] ?? 'secondary');
                        $isClose  = !empty($act['close']);
                        $btnClass = $variant === 'primary'
                            ? 'acesd-modal-btn is-primary'
                            : 'acesd-modal-btn is-secondary';
                    ?>
                        <?php if ($aPostUrl !== '' && !$isClose): ?>
                            <form method="POST" action="<?= e($aPostUrl) ?>" style="display:contents;">
                                <?php foreach ($aHidden as $hk => $hv): ?>
                                    <input type="hidden" name="<?= e((string)$hk) ?>" value="<?= e((string)$hv) ?>" />
                                <?php endforeach; ?>
                                <button type="submit" class="<?= e($btnClass) ?>"><?= e($aLabel) ?></button>
                            </form>
                        <?php elseif ($aUrl !== '' && !$isClose): ?>
                            <a href="<?= e($aUrl) ?>" class="<?= e($btnClass) ?>"><?= e($aLabel) ?></a>
                        <?php else: ?>
                            <button type="button" class="<?= e($btnClass) ?>" data-modal-close><?= e($aLabel) ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
