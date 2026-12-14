<?php
declare(strict_types=1);

/**
 * Centralized Input Validation Helpers
 */

function validateEmail(string $email): bool
{
    return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
}

function validatePhone(string $phone): bool
{
    $digits = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^[6-9]\d{9}$/', (string)$digits) === 1;
}

function validateCentrePhone(string $phone): bool
{
    $clean = trim($phone);
    if ($clean === '' || mb_strlen($clean) > 50) {
        return false;
    }
    $digits = preg_replace('/[^0-9]/', '', $clean);
    return strlen((string)$digits) >= 7 && strlen((string)$digits) <= 15;
}

function validatePincode(string $pincode): bool
{
    $clean = trim($pincode);
    return preg_match('/^[A-Za-z0-9\-\s]{4,20}$/', $clean) === 1;
}

function validateHttpUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500) {
        return false;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

function isValidDate(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/**
 * Shared validator for PDF-compliant alphanumeric-with-hyphens codes (1–$maxLength chars).
 */
function validateAlphanumericHyphenCode(string $code, int $maxLength = 50): bool
{
    $trimmed = trim($code);
    if ($trimmed === '' || mb_strlen($trimmed) > $maxLength) {
        return false;
    }
    return preg_match('/^(?=.*[A-Za-z0-9])[A-Za-z0-9\-]+$/', $trimmed) === 1;
}

function validateCourseCode(string $code): bool
{
    return validateAlphanumericHyphenCode($code, 50);
}

function validateCentreCode(string $code): bool
{
    return validateAlphanumericHyphenCode($code, 50);
}

/**
 * Validate original input length before trimming/normalization.
 * Rejects non-scalars and inputs exceeding $maxLength characters.
 */
function checkInputMaxLength(mixed $raw, int $maxLength): bool
{
    if ($raw === null) {
        return true;
    }
    if (!is_scalar($raw)) {
        return false;
    }
    return mb_strlen((string)$raw) <= $maxLength;
}

/**
 * Parse a strict whole integer (signed 32-bit INT range).
 * Empty/null defaults to $default; rejects decimals, letters, or overflow.
 *
 * @return int|null Parsed integer or null when invalid
 */
function parseStrictInt(mixed $raw, int $default = 0): ?int
{
    if ($raw === null) {
        return $default;
    }
    if (!is_scalar($raw)) {
        return null;
    }
    $str = trim((string)$raw);
    if ($str === '') {
        return $default;
    }
    if (preg_match('/^-?\d+$/', $str) !== 1) {
        return null;
    }
    $val = filter_var($str, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => -2147483648, 'max_range' => 2147483647],
    ]);
    return $val === false ? null : (int)$val;
}

/**
 * Strictly parse binary status flag: accepts only 0 or 1 ('0' or '1').
 *
 * @return int|null 0, 1, or null if invalid
 */
function parseStrictStatus(mixed $raw): ?int
{
    if (!is_int($raw) && !is_string($raw)) {
        return null;
    }
    $str = trim((string)$raw);
    if ($str === '0') {
        return 0;
    }
    if ($str === '1') {
        return 1;
    }
    return null;
}

/**
 * Validate non-negative DECIMAL(10,2) amount (empty defaults to 0.0).
 *
 * @return float|null Validated float or null if malformed/negative/oversized
 */
function parseStrictDecimalAmount(mixed $raw): ?float
{
    if ($raw === null) {
        return 0.0;
    }
    if (!is_scalar($raw)) {
        return null;
    }
    $str = trim((string)$raw);
    if ($str === '') {
        return 0.0;
    }
    if (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $str) !== 1) {
        return null;
    }
    return round((float)$str, 2);
}
