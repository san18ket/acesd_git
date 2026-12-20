<?php
declare(strict_types=1);

/**
 * Migration 016 — Publish Final Approved ACESD Certificate Design v2 (certificate (1).html)
 *
 * Strictly additive and idempotent:
 * - Archives previously published v1 template version(s) without deleting or overwriting history.
 * - Preserves any open administrator draft template (never silently discards drafts).
 * - Never modifies existing issued certificate snapshots.
 * - Inserts approved_certificate_html_v2 as the new published default template version
 *   if no approved_certificate_html_v2 version exists yet.
 */
return static function (PDO $pdo): void {
    $hasTbl = $pdo->query("
        SELECT COUNT(*) FROM `information_schema`.`TABLES`
        WHERE `TABLE_SCHEMA` = DATABASE()
          AND `TABLE_NAME` = 'certificate_template_versions'
    ");
    if (!$hasTbl || (int)$hasTbl->fetchColumn() === 0) {
        return;
    }

    // Idempotency guard: if an approved_certificate_html_v2 version already exists, do nothing.
    $chk = $pdo->query("
        SELECT COUNT(*) FROM `certificate_template_versions`
        WHERE `base_design` = 'approved_certificate_html_v2'
    ");
    if ($chk && (int)$chk->fetchColumn() > 0) {
        return;
    }

    if (!function_exists('getDefaultCertificateTemplateSettings')) {
        require_once dirname(__DIR__, 2) . '/functions/certificate_templates.php';
    }
    $defaults = getDefaultCertificateTemplateSettings();
    $json = json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Failed to encode approved v2 certificate template settings.');
    }

    $pdo->beginTransaction();
    try {
        // Archive previously published versions (keep any open 'draft' row intact!)
        $pdo->exec("UPDATE `certificate_template_versions` SET `status` = 'archived' WHERE `status` = 'published'");

        $maxV = (int)$pdo->query("SELECT COALESCE(MAX(`version_number`), 0) FROM `certificate_template_versions` FOR UPDATE")->fetchColumn();
        $nextV = $maxV + 1;

        $stmt = $pdo->prepare("
            INSERT INTO `certificate_template_versions`
            (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `published_at`)
            VALUES
            (:vno, :lbl, 'published', 'approved_certificate_html_v2', :json, :notes, NOW())
        ");
        $stmt->execute([
            ':vno'   => $nextV,
            ':lbl'   => 'Approved ACESD Design v2',
            ':json'  => $json,
            ':notes' => 'Final approved certificate (1).html layout with self-hosted Almendra Bold Italic student name font (SIL OFL 1.1)',
        ]);
        $vid = (int)$pdo->lastInsertId();

        // Point app_settings pointer to newly published v2 template
        $pdo->prepare("
            INSERT INTO `app_settings` (`setting_key`, `setting_value`)
            VALUES ('cert_template_published_id', :val)
            ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
        ")->execute([':val' => (string)$vid]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
};
