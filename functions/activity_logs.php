<?php
declare(strict_types=1);

/**
 * Administrator Activity Audit Logging (Phase 06)
 * Records significant administrative & security actions without exposing secrets or raw PII.
 * Retention guideline: retain security/financial logs per institutional policy (purge older non-financial logs >365d via scheduled maintenance if required).
 */

function logAdminActivity(
    string $action,
    string $entityType = 'system',
    ?int $entityId = null,
    string $summary = '',
    ?int $adminId = null,
    ?string $adminName = null
): void {
    try {
        $pdo = getPdo();
        $aid = $adminId ?? (isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null);
        if ($aid !== null && $aid <= 0) {
            $aid = null;
        }
        $aname = $adminName ?? (string)($_SESSION['admin_name'] ?? ($aid ? 'Admin' : 'System'));
        $ip    = PHP_SAPI === 'cli' ? 'cli' : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $safe  = mb_substr(redactSensitiveLogData(trim($summary)), 0, 500);

        $stmt = $pdo->prepare('
            INSERT INTO `admin_activity_logs` (`admin_id`, `admin_name`, `action`, `entity_type`, `entity_id`, `summary`, `ip_address`)
            VALUES (:admin_id, :admin_name, :action, :entity_type, :entity_id, :summary, :ip)
        ');
        $stmt->execute([
            ':admin_id'    => $aid,
            ':admin_name'  => mb_substr($aname, 0, 150),
            ':action'      => mb_substr(trim($action), 0, 80),
            ':entity_type' => mb_substr(trim($entityType), 0, 60),
            ':entity_id'   => $entityId !== null && $entityId > 0 ? $entityId : null,
            ':summary'     => $safe,
            ':ip'          => $ip,
        ]);
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Activity log write skipped: ' . $e->getMessage(), 'warning');
        }
    }
}

function listAdminActivityLogs(array $filters = [], int $page = 1, int $limit = 30): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['action']) && $filters['action'] !== 'all') {
        $where[] = '`action` = :action';
        $params[':action'] = (string)$filters['action'];
    }
    if (!empty($filters['entity_type']) && $filters['entity_type'] !== 'all') {
        $where[] = '`entity_type` = :etype';
        $params[':etype'] = (string)$filters['entity_type'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(`admin_name` LIKE :s1 OR `action` LIKE :s2 OR `summary` LIKE :s3 OR `ip_address` LIKE :s4)';
        $params[':s1'] = $s;
        $params[':s2'] = $s;
        $params[':s3'] = $s;
        $params[':s4'] = $s;
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `admin_activity_logs` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT * FROM `admin_activity_logs` WHERE {$whereSql} ORDER BY `id` DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function getDistinctLogActions(): array
{
    $pdo = getPdo();
    return $pdo->query("SELECT DISTINCT `action` FROM `admin_activity_logs` ORDER BY `action` ASC")->fetchAll(PDO::FETCH_COLUMN) ?: [];
}
