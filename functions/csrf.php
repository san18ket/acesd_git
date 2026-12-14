<?php
declare(strict_types=1);

/**
 * Centralized CSRF Protection Helpers (32-byte random token + hash_equals)
 */

function ensureCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    $token = ensureCsrfToken();
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

function verifyCsrfToken(?string $token): bool
{
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($token)
        && is_string($expected)
        && $expected !== ''
        && hash_equals($expected, $token);
}

function rotateCsrfToken(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
