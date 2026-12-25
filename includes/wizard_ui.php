<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!function_exists('renderWizardStepper')) {
    /**
     * Reusable 4-Step Registration Wizard Stepper
     *  - Desktop / Tablet: Horizontal numbered stepper with connecting lines & checkmarks
     *  - Mobile: Compact "Step X of Y — Step Title" indicator
     *
     * @param array<int, array{num: int, title: string, short?: string}> $steps
     */
    function renderWizardStepper(array $steps, string $wizardId, int $activeStep = 1): string
    {
        $total = count($steps);
        if ($total === 0) {
            return '';
        }
        $activeMeta = $steps[0];
        foreach ($steps as $s) {
            if ((int)$s['num'] === $activeStep) {
                $activeMeta = $s;
                break;
            }
        }

        ob_start();
        ?>
        <div class="acesd-stepper" data-wizard-stepper="<?= e($wizardId) ?>" aria-label="Registration steps">
            <!-- Mobile Compact Indicator -->
            <div class="acesd-stepper-mobile" aria-live="polite">
                <div class="acesd-stepper-mobile__top">
                    <span class="acesd-stepper-mobile__count" data-step-mobile-count>Step <?= (int)$activeStep ?> of <?= $total ?></span>
                    <span class="acesd-stepper-mobile__sep" aria-hidden="true">—</span>
                    <span class="acesd-stepper-mobile__title" data-step-mobile-title><?= e((string)$activeMeta['title']) ?></span>
                </div>
                <div class="acesd-stepper-mobile__dots" aria-hidden="true">
                    <?php foreach ($steps as $s):
                        $n = (int)$s['num'];
                        $stCls = $n === $activeStep ? ' is-active' : ($n < $activeStep ? ' is-complete' : '');
                    ?>
                        <span class="acesd-stepper-mobile__dot<?= $stCls ?>" data-step-dot="<?= $n ?>"></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Desktop / Tablet Horizontal Stepper -->
            <ol class="acesd-stepper-list">
                <?php foreach ($steps as $idx => $s):
                    $n = (int)$s['num'];
                    $stCls = $n === $activeStep ? ' is-active' : ($n < $activeStep ? ' is-complete' : '');
                    $shortTitle = (string)($s['short'] ?? $s['title']);
                ?>
                    <li class="acesd-stepper-item<?= $stCls ?>" data-step-indicator="<?= $n ?>">
                        <button
                            type="button"
                            class="acesd-stepper-btn"
                            data-step-jump="<?= $n ?>"
                            aria-current="<?= $n === $activeStep ? 'step' : 'false' ?>"
                        >
                            <span class="acesd-stepper-circle" aria-hidden="true">
                                <span class="acesd-stepper-num"><?= $n ?></span>
                                <svg viewBox="0 0 24 24" class="acesd-stepper-check" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m5 12 5 5L20 7"></path>
                                </svg>
                            </span>
                            <span class="acesd-stepper-label"><?= e($shortTitle) ?></span>
                        </button>
                        <?php if ($idx < $total - 1): ?>
                            <span class="acesd-stepper-line" aria-hidden="true"></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
