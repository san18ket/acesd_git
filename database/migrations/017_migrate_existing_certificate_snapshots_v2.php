<?php
declare(strict_types=1);

/**
 * Migration 017 — Controlled, Audited & Idempotent Existing Certificate Snapshot Upgrade to Approved v2 Design
 *
 * Updates ONLY design/template snapshot metadata (`template_version_id`, `template_version_no`,
 * `template_snapshot_json`) on existing certificates that are not yet locked to `approved_certificate_html_v2`.
 *
 * Strictly preserves:
 * - Student name, Registration No., Enrollment No., Certificate ID, Course, Grade, Issue Date
 * - content_snapshot_json (100% byte-for-byte untouched)
 * - QR verification identity, Payment data, Validity, Revocation status
 * - Institute ownership, Sharing status, Preview review status, Historical sharing logs
 * - Historical v1 template version row(s) in `certificate_template_versions`
 * - Existing authorized director signature asset (if configured on the certificate's prior snapshot)
 *
 * Records original template provenance inside `_migration_history` of `template_snapshot_json`
 * and logs an audit entry per migrated certificate in `admin_activity_logs`.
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

    // Resolve the canonical approved v2 template version row (never delete or alter v1)
    $v2Stmt = $pdo->query("
        SELECT `id`, `version_number`, `base_design`, `settings_json`
        FROM `certificate_template_versions`
        WHERE `base_design` = 'approved_certificate_html_v2'
        ORDER BY (`status` = 'published') DESC, `id` DESC
        LIMIT 1
    ");
    $v2Row = $v2Stmt ? $v2Stmt->fetch(PDO::FETCH_ASSOC) : false;
    if (!$v2Row) {
        // Fresh/edge case safeguard: ensure approved v2 version exists before migrating snapshots
        $defaults = getDefaultCertificateTemplateSettings();
        $v2Settings = $defaults;
        $v2Json = json_encode($v2Settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $pdo->exec("UPDATE `certificate_template_versions` SET `status` = 'archived' WHERE `status` = 'published'");
        $maxV = (int)$pdo->query("SELECT COALESCE(MAX(`version_number`), 0) FROM `certificate_template_versions`")->fetchColumn();
        $nextV = $maxV + 1;
        $ins = $pdo->prepare("
            INSERT INTO `certificate_template_versions`
            (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `published_at`)
            VALUES (:vno, 'Approved ACESD Design v2', 'published', 'approved_certificate_html_v2', :json, 'Seeded automatically by migration 017', NOW())
        ");
        $ins->execute([':vno' => $nextV, ':json' => $v2Json]);
        $v2Id = (int)$pdo->lastInsertId();
        $v2VerNo = $nextV;
    } else {
        $v2Id = (int)$v2Row['id'];
        $v2VerNo = (int)$v2Row['version_number'];
        $decodedV2 = json_decode((string)$v2Row['settings_json'], true);
        $v2Settings = is_array($decodedV2)
            ? array_merge(getDefaultCertificateTemplateSettings(), $decodedV2)
            : getDefaultCertificateTemplateSettings();
    }

    $hasAuditTbl = $pdo->query("
        SELECT COUNT(*) FROM `information_schema`.`TABLES`
        WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'admin_activity_logs'
    ");
    $canLogAudit = ($hasAuditTbl && (int)$hasAuditTbl->fetchColumn() > 0);

    $rows = $pdo->query("
        SELECT `id`, `certificate_id`, `template_version_id`, `template_version_no`, `template_snapshot_json`
        FROM `certificates`
        ORDER BY `id` ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        return;
    }

    $updStmt = $pdo->prepare("
        UPDATE `certificates`
        SET `template_version_id` = :tvid,
            `template_version_no` = :tvno,
            `template_snapshot_json` = :tsnap
        WHERE `id` = :id
    ");

    $auditStmt = $canLogAudit ? $pdo->prepare("
        INSERT INTO `admin_activity_logs`
        (`admin_id`, `admin_name`, `action`, `entity_type`, `entity_id`, `summary`, `ip_address`)
        VALUES (NULL, 'System Migration', 'certificate_template_snapshot_migrated_v2', 'certificate', :eid, :sum, 'cli')
    ") : null;

    $pdo->beginTransaction();
    try {
        foreach ($rows as $row) {
            $certDbId = (int)$row['id'];
            $certCode = (string)$row['certificate_id'];
            $oldTvId  = $row['template_version_id'] !== null ? (int)$row['template_version_id'] : null;
            $oldTvNo  = $row['template_version_no'] !== null ? (int)$row['template_version_no'] : null;
            $oldSnap  = null;
            if (!empty($row['template_snapshot_json'])) {
                $tmp = json_decode((string)$row['template_snapshot_json'], true);
                if (is_array($tmp)) {
                    $oldSnap = $tmp;
                }
            }

            // Idempotency guard: skip rows already locked to approved v2 layout
            if (is_array($oldSnap)
                && (int)($oldSnap['layout_version'] ?? 0) === 2
                && (string)($oldSnap['base_design'] ?? '') === 'approved_certificate_html_v2'
            ) {
                continue;
            }

            $newSnap = $v2Settings;
            $newSnap['layout_version'] = 2;
            $newSnap['base_design'] = 'approved_certificate_html_v2';

            // Preserve authorized director signature asset if configured on the prior snapshot
            if (is_array($oldSnap) && !empty($oldSnap['signature_asset'])) {
                $newSnap['signature_asset'] = (string)$oldSnap['signature_asset'];
                $newSnap['signature_enabled'] = array_key_exists('signature_enabled', $oldSnap)
                    ? (bool)$oldSnap['signature_enabled']
                    : true;
            }

            // Record immutable provenance metadata (does not affect SVG rendering)
            $history = (is_array($oldSnap) && isset($oldSnap['_migration_history']) && is_array($oldSnap['_migration_history']))
                ? $oldSnap['_migration_history']
                : [];
            $history[] = [
                'migration'           => '017_migrate_existing_certificate_snapshots_v2',
                'from_version_id'     => $oldTvId,
                'from_version_no'     => $oldTvNo,
                'from_base_design'    => is_array($oldSnap) ? (string)($oldSnap['base_design'] ?? 'original_certificate_html_v1') : 'legacy_no_snapshot',
                'to_version_id'       => $v2Id,
                'to_version_no'       => $v2VerNo,
                'to_base_design'      => 'approved_certificate_html_v2',
                'migrated_at'         => date('c'),
            ];
            $newSnap['_migration_history'] = $history;

            $newSnapJson = json_encode($newSnap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($newSnapJson === false) {
                throw new RuntimeException("Failed to encode v2 snapshot for certificate {$certCode}.");
            }

            $updStmt->execute([
                ':tvid'  => $v2Id,
                ':tvno'  => $v2VerNo,
                ':tsnap' => $newSnapJson,
                ':id'    => $certDbId,
            ]);

            if ($auditStmt) {
                $fromLabel = $oldTvNo !== null ? "v{$oldTvNo}" : 'legacy/no-snapshot';
                $auditStmt->execute([
                    ':eid' => $certDbId,
                    ':sum' => "Migrated template snapshot for {$certCode} from {$fromLabel} to locked approved_certificate_html_v2 (v{$v2VerNo}); all student/course/QR/payment/status fields preserved unchanged.",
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
