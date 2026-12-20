<?php
declare(strict_types=1);

/**
 * Migration 018 — Controlled, Audited & Idempotent Font-Only Update to Cormorant Garamond Bold Italic (700)
 *
 * Updates ONLY the student name typography keys on:
 * - Published certificate template version (archives previous version intact, inserts new v3 version)
 * - Existing certificates' `template_snapshot_json` (ONLY the 9 student_name_* font fields; every other
 *   design coordinate, border, logo, watermark, spacing, QR, signature, footer, and content/status/payment/
 *   sharing/review record remains 100% unchanged).
 *
 * Records provenance in `_font_migration_history` and logs an audit row in `admin_activity_logs`.
 */
return static function (PDO $pdo): void {
    $hasCerts = $pdo->query("
        SELECT COUNT(*) FROM `information_schema`.`TABLES`
        WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'certificates'
    ");
    $hasTpls = $pdo->query("
        SELECT COUNT(*) FROM `information_schema`.`TABLES`
        WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'certificate_template_versions'
    ");
    if (!$hasCerts || (int)$hasCerts->fetchColumn() === 0 || !$hasTpls || (int)$hasTpls->fetchColumn() === 0) {
        return;
    }

    if (!function_exists('getDefaultCertificateTemplateSettings')) {
        require_once dirname(__DIR__, 2) . '/functions/certificate_templates.php';
    }

    $targetFontFamily = "'ACESDCormorantGaramond', 'Cormorant Garamond', Georgia, serif";
    $fontPatch = [
        'student_name_font_family'    => $targetFontFamily,
        'student_name_font_size'      => '13.4',
        'student_name_font_weight'    => '700',
        'student_name_font_style'     => 'italic',
        'student_name_color'          => '#000000',
        'student_name_align'          => 'middle',
        'student_name_y'              => '163.6',
        'student_name_stroke_w'       => '0.24',
        'student_name_letter_spacing' => '0.1',
    ];

    $hasAuditTbl = $pdo->query("
        SELECT COUNT(*) FROM `information_schema`.`TABLES`
        WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'admin_activity_logs'
    ");
    $canLogAudit = ($hasAuditTbl && (int)$hasAuditTbl->fetchColumn() > 0);
    $auditStmt = $canLogAudit ? $pdo->prepare("
        INSERT INTO `admin_activity_logs`
        (`admin_id`, `admin_name`, `action`, `entity_type`, `entity_id`, `summary`, `ip_address`)
        VALUES (NULL, 'System Migration', 'certificate_student_font_updated_cormorant', :etype, :eid, :sum, 'cli')
    ") : null;

    $pdo->beginTransaction();
    try {
        // 1. Ensure published template uses Cormorant Garamond Bold Italic (archive previous version intact!)
        $pubStmt = $pdo->query("
            SELECT `id`, `version_number`, `base_design`, `settings_json`
            FROM `certificate_template_versions`
            WHERE `status` = 'published'
            ORDER BY `published_at` DESC, `id` DESC
            LIMIT 1
        ");
        $pubRow = $pubStmt ? $pubStmt->fetch(PDO::FETCH_ASSOC) : false;

        $v3Id = 0;
        $v3VerNo = 0;
        if ($pubRow) {
            $pubSettings = json_decode((string)$pubRow['settings_json'], true);
            $pubSettings = is_array($pubSettings)
                ? mergeCertificateTemplateSettingsWithBase($pubSettings, (string)($pubRow['base_design'] ?? ''))
                : getDefaultCertificateTemplateSettings();

            $alreadyUpdated = ((string)($pubSettings['student_name_font_family'] ?? '') === $targetFontFamily)
                && ((string)($pubSettings['student_name_color'] ?? '') === '#000000')
                && ((string)($pubSettings['student_name_stroke_w'] ?? '') === '0.24');

            if ($alreadyUpdated) {
                $v3Id = (int)$pubRow['id'];
                $v3VerNo = (int)$pubRow['version_number'];
            } else {
                // Keep all other published settings untouched; patch ONLY student name font keys
                $newTplSettings = array_merge($pubSettings, $fontPatch);
                $newTplSettings['layout_version'] = 2;
                $newTplSettings['base_design'] = 'approved_certificate_html_v2';
                $newTplJson = json_encode($newTplSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $pdo->exec("UPDATE `certificate_template_versions` SET `status` = 'archived' WHERE `status` = 'published'");
                $maxV = (int)$pdo->query("SELECT COALESCE(MAX(`version_number`), 0) FROM `certificate_template_versions` FOR UPDATE")->fetchColumn();
                $v3VerNo = $maxV + 1;

                $ins = $pdo->prepare("
                    INSERT INTO `certificate_template_versions`
                    (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `published_at`)
                    VALUES (:vno, :lbl, 'published', 'approved_certificate_html_v2', :json, :notes, NOW())
                ");
                $ins->execute([
                    ':vno'   => $v3VerNo,
                    ':lbl'   => 'Approved ACESD Design v2 — Cormorant Garamond',
                    ':json'  => $newTplJson,
                    ':notes' => 'Font-only update: self-hosted Cormorant Garamond Bold Italic (700), #000000, subtle 0.24mm stroke (SIL OFL 1.1)',
                ]);
                $v3Id = (int)$pdo->lastInsertId();

                $pdo->prepare("
                    INSERT INTO `app_settings` (`setting_key`, `setting_value`)
                    VALUES ('cert_template_published_id', :val)
                    ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
                ")->execute([':val' => (string)$v3Id]);

                if ($auditStmt) {
                    $auditStmt->execute([
                        ':etype' => 'certificate_template',
                        ':eid'   => $v3Id,
                        ':sum'   => "Published font-only template v{$v3VerNo} (archived v" . (int)$pubRow['version_number'] . "): student name font set to Cormorant Garamond Bold Italic (700), #000000, stroke 0.24.",
                    ]);
                }
            }
        }

        // 2. Font-only patch on existing certificates' template_snapshot_json
        $rows = $pdo->query("
            SELECT `id`, `certificate_id`, `template_version_id`, `template_version_no`, `template_snapshot_json`
            FROM `certificates`
            ORDER BY `id` ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $updStmt = $pdo->prepare("
            UPDATE `certificates`
            SET `template_snapshot_json` = :tsnap
            WHERE `id` = :id
        ");

        foreach ($rows as $row) {
            $certDbId = (int)$row['id'];
            $certCode = (string)$row['certificate_id'];
            $snap = !empty($row['template_snapshot_json'])
                ? json_decode((string)$row['template_snapshot_json'], true)
                : null;

            if (!is_array($snap)) {
                $snap = getDefaultCertificateTemplateSettings();
            }

            if ((string)($snap['student_name_font_family'] ?? '') === $targetFontFamily
                && (string)($snap['student_name_color'] ?? '') === '#000000'
                && (string)($snap['student_name_stroke_w'] ?? '') === '0.24'
                && (string)($snap['student_name_font_size'] ?? '') === '13.4'
                && (string)($snap['student_name_y'] ?? '') === '163.6'
            ) {
                continue;
            }

            $prevFont = (string)($snap['student_name_font_family'] ?? 'unknown');
            $prevColor = (string)($snap['student_name_color'] ?? 'unknown');

            // Patch ONLY the student name typography keys (preserve all other snapshot keys & history verbatim)
            $newSnap = array_merge($snap, $fontPatch);
            $hist = (isset($snap['_font_migration_history']) && is_array($snap['_font_migration_history']))
                ? $snap['_font_migration_history']
                : [];
            $hist[] = [
                'migration'        => '018_student_name_font_cormorant_garamond',
                'from_font_family' => $prevFont,
                'from_color'       => $prevColor,
                'to_font_family'   => $targetFontFamily,
                'to_color'         => '#000000',
                'to_stroke_w'      => '0.24',
                'to_size'          => '13.4',
                'to_y'             => '163.6',
                'migrated_at'      => date('c'),
            ];
            $newSnap['_font_migration_history'] = $hist;

            $newJson = json_encode($newSnap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($newJson === false) {
                throw new RuntimeException("Failed to encode font-updated snapshot for {$certCode}.");
            }

            $updStmt->execute([':tsnap' => $newJson, ':id' => $certDbId]);

            if ($auditStmt) {
                $auditStmt->execute([
                    ':etype' => 'certificate',
                    ':eid'   => $certDbId,
                    ':sum'   => "Font-only snapshot update for {$certCode}: changed student name font from {$prevFont} ({$prevColor}) to Cormorant Garamond Bold Italic (700, #000000, stroke 0.24). All other design & data fields untouched.",
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
};
