<?php
declare(strict_types=1);

/**
 * Certificate Holder Face Verification — Policy, Eligibility & Settings Service
 *
 * IMPORTANT:
 * Automated biometric processing (sending any student photo to a face-matching or
 * liveness provider) MUST remain disabled until the project owner explicitly approves
 * the selected managed provider, costs, consent flow, and DPDP Act 2023 safeguards.
 *
 * No fake biometric matching, no simulated scores, and no public exposure of student photos.
 */

const FACE_VERIFICATION_SETTING_ENABLED  = 'face_verification_enabled';
const FACE_VERIFICATION_SETTING_PROVIDER = 'face_verification_provider';
const FACE_VERIFICATION_SETTING_APPROVAL = 'face_verification_approval_status';

if (!function_exists('getAppSettingValue')) {
    function getAppSettingValue(string $key, string $default = ''): string
    {
        try {
            $pdo  = getPdo();
            $stmt = $pdo->prepare('SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = :k LIMIT 1');
            $stmt->execute([':k' => $key]);
            $val = $stmt->fetchColumn();
            return $val === false || $val === null ? $default : (string)$val;
        } catch (Throwable) {
            return $default;
        }
    }
}

if (!function_exists('setAppSettingValue')) {
    function setAppSettingValue(string $key, string $value): bool
    {
        try {
            $pdo  = getPdo();
            $stmt = $pdo->prepare('
                INSERT INTO `app_settings` (`setting_key`, `setting_value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ');
            return $stmt->execute([':k' => $key, ':v' => $value]);
        } catch (Throwable $e) {
            if (function_exists('logAppError')) {
                logAppError('setAppSettingValue failed for ' . $key . ': ' . $e->getMessage());
            }
            return false;
        }
    }
}

if (!function_exists('getFaceVerificationSettings')) {
    /**
     * Reads runtime configuration without ever exposing any provider credentials/secrets.
     *
     * @return array{
     *   enabled: bool,
     *   provider: string,
     *   approval_status: string,
     *   provider_configured: bool,
     *   is_operational: bool,
     *   reason_code: string
     * }
     */
    function getFaceVerificationSettings(): array
    {
        $enabled        = getAppSettingValue(FACE_VERIFICATION_SETTING_ENABLED, '0') === '1';
        $provider       = strtolower(trim(getAppSettingValue(FACE_VERIFICATION_SETTING_PROVIDER, 'none')));
        $approvalStatus = strtolower(trim(getAppSettingValue(FACE_VERIFICATION_SETTING_APPROVAL, 'pending_approval')));

        if (!in_array($provider, ['none', 'aws_rekognition', 'azure_face', 'facetec'], true)) {
            $provider = 'none';
        }

        // Check environment credential presence strictly as booleans (never read/return values)
        $providerConfigured = match ($provider) {
            'aws_rekognition' => getenv('AWS_REKOGNITION_REGION') !== false
                && getenv('AWS_ACCESS_KEY_ID') !== false
                && getenv('AWS_SECRET_ACCESS_KEY') !== false,
            'azure_face' => getenv('AZURE_FACE_ENDPOINT') !== false
                && getenv('AZURE_FACE_KEY') !== false,
            'facetec' => getenv('FACETEC_SERVER_URL') !== false
                && getenv('FACETEC_DEVICE_KEY') !== false,
            default => false,
        };

        $isApproved    = ($approvalStatus === 'approved');
        $isOperational = $enabled && $isApproved && $provider !== 'none' && $providerConfigured;

        $reasonCode = 'ok';
        if (!$isApproved) {
            $reasonCode = 'pending_approval';
        } elseif (!$enabled) {
            $reasonCode = 'disabled_by_admin';
        } elseif ($provider === 'none') {
            $reasonCode = 'no_provider';
        } elseif (!$providerConfigured) {
            $reasonCode = 'provider_not_configured';
        }

        return [
            'enabled'             => $enabled,
            'provider'            => $provider,
            'approval_status'     => $approvalStatus,
            'provider_configured' => $providerConfigured,
            'is_operational'      => $isOperational,
            'reason_code'         => $reasonCode,
        ];
    }
}

if (!function_exists('isValidRealStudentPhoto')) {
    /**
     * Strictly verifies that a stored student photograph is a real, intact, non-placeholder image
     * residing safely inside the protected students uploads directory.
     */
    function isValidRealStudentPhoto(?string $storedValue): bool
    {
        $raw = trim((string)$storedValue);
        if ($raw === '' || str_contains($raw, '..') || str_contains($raw, "\0")) {
            return false;
        }

        $base  = basename(str_replace('\\', '/', $raw));
        $lower = strtolower($base);
        if ($base === '' || $lower === '.htaccess' || $lower === 'index.php') {
            return false;
        }

        // Reject common default/placeholder filenames
        $placeholderPatterns = [
            'default', 'placeholder', 'no-photo', 'nophoto', 'no_photo',
            'no-image', 'noimage', 'no_image', 'avatar', 'blank', 'dummy', 'sample', 'anonymous',
        ];
        foreach ($placeholderPatterns as $pat) {
            if (str_contains($lower, $pat)) {
                return false;
            }
        }

        $diskPath = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $base;
        if (!is_file($diskPath) || !is_readable($diskPath)) {
            return false;
        }

        $size = @filesize($diskPath);
        if ($size === false || $size < 1024 || $size > 5 * 1024 * 1024) {
            return false;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string)$finfo->file($diskPath);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return false;
        }

        $imgInfo = @getimagesize($diskPath);
        if (!is_array($imgInfo) || ($imgInfo[0] ?? 0) < 60 || ($imgInfo[1] ?? 0) < 60) {
            return false;
        }

        return true;
    }
}

if (!function_exists('getCertificateFaceVerificationEligibilityByToken')) {
    /**
     * Server-side lookup checking eligibility for a certificate verification token
     * WITHOUT ever exposing the stored student photo path or filename publicly.
     */
    function getCertificateFaceVerificationEligibilityByToken(string $rawToken, string $certState): array
    {
        if ($certState !== 'valid') {
            return ['eligible' => false, 'reason' => 'certificate_not_valid'];
        }
        $settings = getFaceVerificationSettings();
        if (!$settings['is_operational']) {
            return ['eligible' => false, 'reason' => $settings['reason_code']];
        }
        $token = trim($rawToken);
        if (!function_exists('isValidVerificationTokenFormat') || !isValidVerificationTokenFormat($token)) {
            return ['eligible' => false, 'reason' => 'invalid_token'];
        }
        try {
            $pdo  = getPdo();
            $stmt = $pdo->prepare('
                SELECT COALESCE(NULLIF(s.`profile_photo`, ""), s.`pfp`) AS profile_photo
                FROM `certificates` c
                INNER JOIN `students` s ON s.`id` = c.`student_id`
                WHERE c.`verification_token` = :tok
                  AND LOWER(TRIM(c.`status`)) = "valid"
                LIMIT 1
            ');
            $stmt->execute([':tok' => $token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['eligible' => false, 'reason' => 'certificate_not_found'];
            }
            return getCertificateFaceVerificationEligibility($certState, $row);
        } catch (Throwable) {
            return ['eligible' => false, 'reason' => 'unavailable'];
        }
    }
}

if (!function_exists('getCertificateFaceVerificationEligibility')) {
    /**
     * Server-side gate deciding whether the optional "Certificate Holder Verification"
     * section may render on the public digital certificate verification page.
     *
     * Whenever ineligible for ANY reason, the caller MUST render zero UI and load zero camera/biometric scripts.
     */
    function getCertificateFaceVerificationEligibility(string $certState, ?array $studentPhotoMeta = null): array
    {
        // Only valid, issued certificates can ever be considered
        if ($certState !== 'valid') {
            return ['eligible' => false, 'reason' => 'certificate_not_valid'];
        }

        $settings = getFaceVerificationSettings();
        if (!$settings['is_operational']) {
            return ['eligible' => false, 'reason' => $settings['reason_code']];
        }

        $storedPhoto = is_array($studentPhotoMeta) ? (string)($studentPhotoMeta['profile_photo'] ?? '') : '';
        if (!isValidRealStudentPhoto($storedPhoto)) {
            return ['eligible' => false, 'reason' => 'photo_unavailable'];
        }

        // Biometric consent must be explicitly recorded (registration photo upload alone NEVER counts)
        $hasBiometricConsent = is_array($studentPhotoMeta) && !empty($studentPhotoMeta['biometric_consent_at']);
        if (!$hasBiometricConsent) {
            return ['eligible' => false, 'reason' => 'consent_missing'];
        }

        return [
            'eligible' => true,
            'reason'   => 'ok',
            'provider' => $settings['provider'],
        ];
    }
}
