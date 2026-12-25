<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!function_exists('renderRegistrationProgressBar')) {
    /**
     * Reusable Live Registration / Edit Form Completion Progress Bar
     * Works identically across Public Website, Main Admin Panel, and Institute Portal.
     *
     * @param array{
     *   form_id?: string,
     *   label?: string,
     *   complete_text?: string,
     *   sticky?: bool,
     *   initial_pct?: int,
     *   id?: string
     * } $opts
     */
    function renderRegistrationProgressBar(array $opts = []): string
    {
        $formId       = (string)($opts['form_id'] ?? '');
        $label        = (string)($opts['label'] ?? 'Registration Progress');
        $completeText = (string)($opts['complete_text'] ?? 'All required information completed.');
        $sticky       = !array_key_exists('sticky', $opts) || !empty($opts['sticky']);
        $initialPct   = max(0, min(100, (int)($opts['initial_pct'] ?? 0)));
        $barId        = (string)($opts['id'] ?? ('reg-progress-' . preg_replace('/[^a-z0-9_-]/i', '-', $formId ?: 'form')));
        $isComplete   = $initialPct >= 100;

        ob_start();
        ?>
        <div
            id="<?= e($barId) ?>"
            class="acesd-reg-progress<?= $sticky ? ' is-sticky' : '' ?><?= $isComplete ? ' is-complete' : '' ?>"
            data-reg-progress="<?= e($formId) ?>"
            data-complete-text="<?= e($completeText) ?>"
            data-progress-label="<?= e($label) ?>"
        >
            <div class="acesd-reg-progress__inner">
                <div class="acesd-reg-progress__header">
                    <div class="acesd-reg-progress__title-wrap">
                        <span class="acesd-reg-progress__label" data-progress-title><?= e($label) ?></span>
                        <span class="acesd-reg-progress__dash" aria-hidden="true">—</span>
                        <span class="acesd-reg-progress__pct" data-progress-pct><?= $initialPct ?>%</span>
                    </div>
                    <span class="acesd-reg-progress__status" data-progress-status aria-live="polite">
                        <?php if ($isComplete): ?>
                            <svg viewBox="0 0 24 24" class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"></path></svg>
                            <span><?= e($completeText) ?></span>
                        <?php else: ?>
                            <span data-progress-counts>Complete required fields</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div
                    class="acesd-reg-progress__track"
                    role="progressbar"
                    aria-label="<?= e($label) ?>"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="<?= $initialPct ?>"
                    data-progress-bar
                >
                    <div class="acesd-reg-progress__fill" data-progress-fill style="width: <?= $initialPct ?>%;"></div>
                </div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
