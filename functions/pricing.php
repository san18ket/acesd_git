<?php
declare(strict_types=1);

/**
 * Centralized Course Pricing & Publishing Policy Engine (Phase 08)
 * Authoritative financial figures always come from DB DECIMAL values converted to integer minor units (paise).
 */

function resolveCoursePricing(array $course, ?string $currency = null): array
{
    $curr          = $currency ?: (defined('PAYMENT_CURRENCY') ? PAYMENT_CURRENCY : 'INR');
    $origMinor     = moneyToMinorUnits((string)($course['original_price'] ?? '0'));
    $discMinor     = moneyToMinorUnits((string)($course['discount_price'] ?? '0'));
    $statusPublished = (int)($course['status'] ?? 0) === 1;
    $showFees        = !isset($course['show_fees']) || (int)$course['show_fees'] === 1;

    if ($origMinor < 0) {
        $origMinor = 0;
    }
    if ($discMinor < 0) {
        $discMinor = 0;
    }

    $hasValidDiscount = $origMinor > 0 && $discMinor > 0 && $discMinor < $origMinor;
    $payableMinor     = $hasValidDiscount ? $discMinor : ($origMinor > 0 ? $origMinor : $discMinor);
    $savingsMinor     = $hasValidDiscount ? ($origMinor - $discMinor) : 0;
    $discountPct      = ($hasValidDiscount && $origMinor > 0)
        ? (int)round(($savingsMinor / $origMinor) * 100)
        : 0;

    return [
        'currency'              => $curr,
        'original_minor'        => $origMinor,
        'discount_minor'        => $discMinor,
        'payable_minor'         => $payableMinor,
        'savings_minor'         => $savingsMinor,
        'original_decimal'      => minorUnitsToDecimal($origMinor),
        'payable_decimal'       => minorUnitsToDecimal($payableMinor),
        'original_formatted'    => $origMinor > 0 ? formatMoneyMinorUnits($origMinor, $curr) : '',
        'payable_formatted'     => $payableMinor > 0 ? formatMoneyMinorUnits($payableMinor, $curr) : 'Fee on Inquiry',
        'has_valid_discount'    => $hasValidDiscount,
        'discount_percent'      => $discountPct,
        'is_published'          => $statusPublished,
        'show_fees'             => $showFees,
        'is_purchasable'        => $statusPublished && $payableMinor > 0,
    ];
}
