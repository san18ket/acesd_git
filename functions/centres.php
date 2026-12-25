<?php
declare(strict_types=1);

/**
 * Module B — Official Enrollment Offices & Authorised Centres Management
 */

const VALID_CENTRE_TYPES = ['enrollment_office', 'authorised_centre'];

function isCentreCodeUnique(string $centreCode, int $excludeId = 0): bool
{
    return isUniqueColumnValue('centres', 'centre_code', $centreCode, $excludeId);
}

function getCentreById(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `centres` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Authoritative PDF public query:
 * Official Enrollment Offices first, followed by Authorised Centres,
 * ordered by display_order ASC, state ASC, city ASC.
 */
function getActiveCentres(array $filters = []): array
{
    $pdo    = getPdo();
    $where  = ['`status` = 1'];
    $params = [];

    if (!empty($filters['centre_type']) && in_array($filters['centre_type'], VALID_CENTRE_TYPES, true)) {
        $where[] = '`centre_type` = :centre_type';
        $params[':centre_type'] = $filters['centre_type'];
    }
    if (!empty($filters['state'])) {
        $where[] = '`state` = :state';
        $params[':state'] = trim((string)$filters['state']);
    }
    if (!empty($filters['city'])) {
        $where[] = '`city` = :city';
        $params[':city'] = trim((string)$filters['city']);
    }
    if (!empty($filters['search'])) {
        $q = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(`centre_name` LIKE :q1 OR `centre_code` LIKE :q2 OR `city` LIKE :q3 OR `state` LIKE :q4 OR `pincode` LIKE :q5 OR `address_line` LIKE :q6)';
        $params[':q1'] = $q;
        $params[':q2'] = $q;
        $params[':q3'] = $q;
        $params[':q4'] = $q;
        $params[':q5'] = $q;
        $params[':q6'] = $q;
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT * FROM `centres`
            WHERE {$whereSql}
            ORDER BY FIELD(`centre_type`, 'enrollment_office', 'authorised_centre'), `display_order` ASC, `state` ASC, `city` ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getActiveCentreStatesAndCities(): array
{
    $pdo       = getPdo();
    $stateStmt = $pdo->prepare("SELECT DISTINCT `state` FROM `centres` WHERE `status` = 1 AND `state` != '' ORDER BY `state` ASC");
    $stateStmt->execute();
    $states = $stateStmt->fetchAll(PDO::FETCH_COLUMN);

    $cityStmt = $pdo->prepare("SELECT DISTINCT `city`, `state` FROM `centres` WHERE `status` = 1 AND `city` != '' ORDER BY `city` ASC");
    $cityStmt->execute();
    $cities = $cityStmt->fetchAll();
    return ['states' => $states ?: [], 'cities' => $cities ?: []];
}

function listCentresAdmin(array $filters = [], int $page = 1, int $limit = 15): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['centre_type']) && in_array($filters['centre_type'], VALID_CENTRE_TYPES, true)) {
        $where[] = '`centre_type` = :centre_type';
        $params[':centre_type'] = $filters['centre_type'];
    }
    if (isset($filters['auth_status']) && $filters['auth_status'] !== '' && $filters['auth_status'] !== 'all') {
        $authSt = trim((string)$filters['auth_status']);
        if (in_array($authSt, ['active', 'suspended', 'inactive'], true)) {
            if ($authSt === 'active') {
                $where[] = "COALESCE(`auth_status`, 'active') = 'active'";
            } else {
                $where[] = '`auth_status` = :auth_status';
                $params[':auth_status'] = $authSt;
            }
        }
    }
    if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
        $where[] = '`status` = :status';
        $params[':status'] = ((string)$filters['status'] === '1' || $filters['status'] === 'active') ? 1 : 0;
    }
    if (!empty($filters['state']) && $filters['state'] !== 'all') {
        $where[] = '`state` = :state';
        $params[':state'] = trim((string)$filters['state']);
    }
    if (!empty($filters['search'])) {
        $q = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(`centre_code` LIKE :q1 OR `centre_name` LIKE :q2 OR `contact_person` LIKE :q3 OR `city` LIKE :q4 OR `state` LIKE :q5 OR `pincode` LIKE :q6 OR `phone` LIKE :q7 OR `email` LIKE :q8 OR COALESCE(`authorization_ref`, \'\') LIKE :q9)';
        $params[':q1'] = $q;
        $params[':q2'] = $q;
        $params[':q3'] = $q;
        $params[':q4'] = $q;
        $params[':q5'] = $q;
        $params[':q6'] = $q;
        $params[':q7'] = $q;
        $params[':q8'] = $q;
        $params[':q9'] = $q;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `centres` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT * FROM `centres`
            WHERE {$whereSql}
            ORDER BY FIELD(`centre_type`, 'enrollment_office', 'authorised_centre'), `display_order` ASC, `state` ASC, `city` ASC, `id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function getCentreCountsByType(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare("SELECT `centre_type`, COUNT(*) AS total, SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS active_count FROM `centres` GROUP BY `centre_type`");
    $stmt->execute();
    $rows = $stmt->fetchAll();
    $stats = [
        'all'               => 0,
        'enrollment_office' => 0,
        'authorised_centre' => 0,
        'active_total'      => 0,
    ];
    foreach ($rows as $r) {
        $type = (string)$r['centre_type'];
        $cnt  = (int)$r['total'];
        $act  = (int)$r['active_count'];
        $stats[$type] = $cnt;
        $stats['all'] += $cnt;
        $stats['active_total'] += $act;
    }
    return $stats;
}

function validateCentrePayload(array $data, int $excludeId = 0): array
{
    $errors = [];

    $rawCentreType    = $data['centre_type'] ?? 'authorised_centre';
    $rawCentreCode    = $data['centre_code'] ?? '';
    $rawCentreName    = $data['centre_name'] ?? '';
    $rawContactPerson = $data['contact_person'] ?? '';
    $rawAddressLine   = $data['address_line'] ?? '';
    $rawCity          = $data['city'] ?? '';
    $rawState         = $data['state'] ?? '';
    $rawPincode       = $data['pincode'] ?? '';
    $rawPhone         = $data['phone'] ?? '';
    $rawEmail         = $data['email'] ?? '';
    $rawGoogleMapUrl  = $data['google_map_url'] ?? '';

    // 1. Validate original input lengths BEFORE trimming/normalization (no silent truncation)
    if (!checkInputMaxLength($rawCentreCode, 50)) {
        $errors[] = 'Centre code must not exceed 50 characters.';
    }
    if (!checkInputMaxLength($rawCentreName, 200)) {
        $errors[] = 'Centre / Office name must not exceed 200 characters.';
    }
    if (!checkInputMaxLength($rawContactPerson, 150)) {
        $errors[] = 'Contact person must not exceed 150 characters.';
    }
    if (!checkInputMaxLength($rawAddressLine, 65535)) {
        $errors[] = 'Address line exceeds maximum allowed length.';
    }
    if (!checkInputMaxLength($rawCity, 100)) {
        $errors[] = 'City must not exceed 100 characters.';
    }
    if (!checkInputMaxLength($rawState, 100)) {
        $errors[] = 'State must not exceed 100 characters.';
    }
    if (!checkInputMaxLength($rawPincode, 20)) {
        $errors[] = 'Pincode must not exceed 20 characters.';
    }
    if (!checkInputMaxLength($rawPhone, 50)) {
        $errors[] = 'Official phone number must not exceed 50 characters.';
    }
    if (!checkInputMaxLength($rawEmail, 150)) {
        $errors[] = 'Email address must not exceed 150 characters.';
    }
    if (!checkInputMaxLength($rawGoogleMapUrl, 500)) {
        $errors[] = 'Google Maps URL must not exceed 500 characters.';
    }

    // 2. Apply normalization only after original length validation
    $centreType    = is_scalar($rawCentreType) ? trim((string)$rawCentreType) : '';
    $centreCode    = is_scalar($rawCentreCode) ? strtoupper(trim((string)$rawCentreCode)) : '';
    $centreName    = is_scalar($rawCentreName) ? trim((string)$rawCentreName) : '';
    $contactPerson = is_scalar($rawContactPerson) ? trim((string)$rawContactPerson) : '';
    $addressLine   = is_scalar($rawAddressLine) ? trim((string)$rawAddressLine) : '';
    $city          = is_scalar($rawCity) ? trim((string)$rawCity) : '';
    $state         = is_scalar($rawState) ? trim((string)$rawState) : '';
    $pincode       = is_scalar($rawPincode) ? trim((string)$rawPincode) : '';
    $phone         = is_scalar($rawPhone) ? trim((string)$rawPhone) : '';
    $email         = is_scalar($rawEmail) ? trim((string)$rawEmail) : '';
    $googleMapUrl  = is_scalar($rawGoogleMapUrl) ? trim((string)$rawGoogleMapUrl) : '';

    // 3. Strictly validate numeric display_order and binary status
    $displayOrder = parseStrictInt($data['display_order'] ?? null, 0);
    if ($displayOrder === null) {
        $errors[] = 'Display order must be a valid whole integer (decimals and non-numeric values are rejected).';
    }

    $status = array_key_exists('status', $data) ? parseStrictStatus($data['status']) : 1;
    if ($status === null) {
        $errors[] = 'Status must be strictly 0 (Inactive) or 1 (Active).';
    }

    // 4. Field format & required checks
    if (!in_array($centreType, VALID_CENTRE_TYPES, true)) {
        $errors[] = 'Invalid centre type selected.';
    }
    if ($centreCode === '' || !validateCentreCode($centreCode)) {
        if (checkInputMaxLength($rawCentreCode, 50)) {
            $errors[] = 'Centre code is required (1–50 alphanumeric characters with permitted hyphens).';
        }
    } elseif (!isCentreCodeUnique($centreCode, $excludeId)) {
        $errors[] = 'Centre code "' . $centreCode . '" already exists.';
    }
    if ($centreName === '') {
        $errors[] = 'Centre / Office name is required.';
    }
    if ($addressLine === '') {
        $errors[] = 'Address line is required.';
    }
    if ($city === '') {
        $errors[] = 'City is required.';
    }
    if ($state === '') {
        $errors[] = 'State is required.';
    }
    if ($pincode === '' || !validatePincode($pincode)) {
        if (checkInputMaxLength($rawPincode, 20)) {
            $errors[] = 'Valid pincode / postal code is required.';
        }
    }
    if ($phone === '' || !validateCentrePhone($phone)) {
        if (checkInputMaxLength($rawPhone, 50)) {
            $errors[] = 'Valid official phone number is required.';
        }
    }
    if ($email !== '' && !validateEmail($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($googleMapUrl !== '' && !validateHttpUrl($googleMapUrl)) {
        $errors[] = 'Google Maps URL must be a valid http:// or https:// URL.';
    }

    return [
        'errors' => $errors,
        'data'   => [
            'centre_type'    => $centreType,
            'centre_code'    => $centreCode,
            'centre_name'    => $centreName,
            'contact_person' => $contactPerson !== '' ? $contactPerson : null,
            'address_line'   => $addressLine,
            'city'           => $city,
            'state'          => $state,
            'pincode'        => $pincode,
            'phone'          => $phone,
            'email'          => $email !== '' ? $email : null,
            'google_map_url' => $googleMapUrl !== '' ? $googleMapUrl : null,
            'display_order'  => $displayOrder ?? 0,
            'status'         => $status ?? 1,
        ],
    ];
}

function addCentre(array $data): array
{
    $validated = validateCentrePayload($data, 0);
    if (!empty($validated['errors'])) {
        return ['success' => false, 'message' => implode(' ', $validated['errors'])];
    }
    $clean = $validated['data'];
    $pdo   = getPdo();
    $stmt  = $pdo->prepare('
        INSERT INTO `centres`
        (`centre_type`, `centre_code`, `centre_name`, `contact_person`, `address_line`, `city`, `state`, `pincode`, `phone`, `email`, `google_map_url`, `display_order`, `status`)
        VALUES
        (:centre_type, :centre_code, :centre_name, :contact_person, :address_line, :city, :state, :pincode, :phone, :email, :google_map_url, :display_order, :status)
    ');
    $stmt->execute([
        ':centre_type'    => $clean['centre_type'],
        ':centre_code'    => $clean['centre_code'],
        ':centre_name'    => $clean['centre_name'],
        ':contact_person' => $clean['contact_person'],
        ':address_line'   => $clean['address_line'],
        ':city'           => $clean['city'],
        ':state'          => $clean['state'],
        ':pincode'        => $clean['pincode'],
        ':phone'          => $clean['phone'],
        ':email'          => $clean['email'],
        ':google_map_url' => $clean['google_map_url'],
        ':display_order'  => $clean['display_order'],
        ':status'         => $clean['status'],
    ]);
    return ['success' => true, 'id' => (int)$pdo->lastInsertId()];
}

function updateCentre(int $id, array $data): array
{
    $existing = getCentreById($id);
    if (!$existing) {
        return ['success' => false, 'message' => 'Centre or office not found.'];
    }
    $validated = validateCentrePayload($data, $id);
    if (!empty($validated['errors'])) {
        return ['success' => false, 'message' => implode(' ', $validated['errors'])];
    }
    $clean = $validated['data'];
    $ownerPhotoSql = '';
    $extraParams   = [];
    if (array_key_exists('owner_photo', $data)) {
        $ownerPhotoSql = ', `owner_photo` = :owner_photo';
        $extraParams[':owner_photo'] = $data['owner_photo'] !== '' ? (string)$data['owner_photo'] : null;
    }

    $pdo   = getPdo();
    $stmt  = $pdo->prepare("
        UPDATE `centres`
        SET `centre_type` = :centre_type,
            `centre_code` = :centre_code,
            `centre_name` = :centre_name,
            `contact_person` = :contact_person,
            `address_line` = :address_line,
            `city` = :city,
            `state` = :state,
            `pincode` = :pincode,
            `phone` = :phone,
            `email` = :email,
            `google_map_url` = :google_map_url,
            `display_order` = :display_order,
            `status` = :status{$ownerPhotoSql}
        WHERE `id` = :id
    ");
    $ok = $stmt->execute(array_merge([
        ':centre_type'    => $clean['centre_type'],
        ':centre_code'    => $clean['centre_code'],
        ':centre_name'    => $clean['centre_name'],
        ':contact_person' => $clean['contact_person'],
        ':address_line'   => $clean['address_line'],
        ':city'           => $clean['city'],
        ':state'          => $clean['state'],
        ':pincode'        => $clean['pincode'],
        ':phone'          => $clean['phone'],
        ':email'          => $clean['email'],
        ':google_map_url' => $clean['google_map_url'],
        ':display_order'  => $clean['display_order'],
        ':status'         => $clean['status'],
        ':id'             => $id,
    ], $extraParams));
    return ['success' => $ok];
}

function toggleCentreStatus(int $id, int $status): bool
{
    return toggleEntityStatus('centres', $id, $status);
}

function deleteOrDeactivateCentre(int $id, bool $permanent = false): array
{
    if ($id <= 0 || !getCentreById($id)) {
        return ['success' => false, 'message' => 'Location not found.'];
    }
    $pdo = getPdo();
    if ($permanent) {
        if (function_exists('checkRecordDeletionEligibility')) {
            $elig = checkRecordDeletionEligibility('institutes', $id);
            if (!$elig['eligible']) {
                return ['success' => false, 'message' => $elig['reason']];
            }
        }
        $stmt = $pdo->prepare('DELETE FROM `centres` WHERE `id` = :id');
        $ok   = $stmt->execute([':id' => $id]);
        return ['success' => $ok, 'message' => $ok ? 'Location deleted.' : 'Delete failed.'];
    }
    $ok = toggleCentreStatus($id, 0);
    return ['success' => $ok, 'message' => $ok ? 'Location deactivated.' : 'Deactivation failed.'];
}

/**
 * Extract centre fields from POST submission while keeping original string lengths intact.
 */
function extractCentreFormInput(array $post): array
{
    return [
        'centre_type'    => trim((string)($post['centre_type'] ?? 'authorised_centre')),
        'centre_code'    => (string)($post['centre_code'] ?? ''),
        'centre_name'    => (string)($post['centre_name'] ?? ''),
        'contact_person' => (string)($post['contact_person'] ?? ''),
        'address_line'   => (string)($post['address_line'] ?? ''),
        'city'           => (string)($post['city'] ?? ''),
        'state'          => (string)($post['state'] ?? ''),
        'pincode'        => (string)($post['pincode'] ?? ''),
        'phone'          => (string)($post['phone'] ?? ''),
        'email'          => (string)($post['email'] ?? ''),
        'google_map_url' => (string)($post['google_map_url'] ?? ''),
        'display_order'  => (string)($post['display_order'] ?? '0'),
        'status'         => array_key_exists('status', $post) ? (string)$post['status'] : '1',
    ];
}

/**
 * Centralized handler for admin/centres/add.php & admin/centres/edit.php.
 *
 * @return array{form: array, error: string}
 */
function handleCentreFormRequest(int $centreId, array $initialForm): array
{
    $form  = $initialForm;
    $error = '';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['save_centre'])) {
        return ['form' => $form, 'error' => $error];
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        return ['form' => $form, 'error' => 'Security token expired. Please refresh and try again.'];
    }

    $form = extractCentreFormInput($_POST);
    if ($centreId > 0) {
        $existing = getCentreById($centreId);
        $currentPhoto = (string)($existing['owner_photo'] ?? '');
        $removeFlag   = ((string)($_POST['remove_owner_photo'] ?? '0')) === '1';
        if (!empty($_FILES['owner_photo']) && (int)($_FILES['owner_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = uploadProtectedPhoto('owner_photo', 'institute_owners', 2097152);
            if (empty($up['success'])) {
                return ['form' => $form, 'error' => (string)($up['error'] ?? 'Invalid owner photograph.')];
            }
            if (!empty($up['filename'])) {
                $form['owner_photo'] = $up['filename'];
                if ($currentPhoto !== '' && $currentPhoto !== $up['filename']) {
                    safeUnlinkUpload('institute_owners', $currentPhoto);
                }
            }
        } elseif ($removeFlag) {
            $form['owner_photo'] = '';
            if ($currentPhoto !== '') {
                safeUnlinkUpload('institute_owners', $currentPhoto);
            }
        }
    }

    $res  = $centreId > 0 ? updateCentre($centreId, $form) : addCentre($form);
    if (!empty($res['success'])) {
        if ($centreId > 0) {
            $_SESSION['admin_centre_edit_flash'] = [
                'centre_name' => (string)($form['centre_name'] ?? ''),
                'centre_code' => strtoupper(trim((string)($form['centre_code'] ?? ''))),
            ];
            redirect('edit.php?id=' . $centreId);
        }
        flashSet('centres_success', 'Office / Centre added successfully.');
        redirect('index.php?type=' . urlencode($form['centre_type']));
    }

    $error = (string)($res['message'] ?? ($centreId > 0 ? 'Unable to update location.' : 'Unable to save location.'));
    return ['form' => $form, 'error' => $error];
}
