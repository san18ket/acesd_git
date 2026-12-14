<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 15;
$type       = trim((string)($_GET['type'] ?? 'all'));
$status     = trim((string)($_GET['status'] ?? 'all'));
$authStatus = trim((string)($_GET['auth_status'] ?? 'all'));
$search     = trim((string)($_GET['search'] ?? ''));

$isAuthCentresView = ($type === 'authorised_centre');
$counts = getCentreCountsByType();

if ($isAuthCentresView) {
    $list       = listAuthorisedCentresWithStats([
        'search'      => $search,
        'auth_status' => $authStatus,
    ], $page, $limit);
    $locations  = $list['rows'];
    $total      = $list['total'];
    $totalPages = max(1, (int)ceil($total / $limit));
} else {
    $filters = [
        'centre_type' => in_array($type, VALID_CENTRE_TYPES, true) ? $type : '',
        'status'      => $status,
        'search'      => $search,
    ];
    $list       = listCentresAdmin($filters, $page, $limit);
    $locations  = $list['rows'];
    $total      = $list['total'];
    $totalPages = max(1, (int)ceil($total / $limit));
}

$flashSuccess = flashGet('centres_success');
$flashError   = flashGet('centres_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .type-tab { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 50px; font-size: .82rem; font-weight: 700; text-decoration: none; border: 1px solid #cbd5e1; color: #334155; background: #fff; }
        .type-tab.active { background: linear-gradient(135deg, #002d54, #0284c7); color: #fff; border-color: transparent; }
        .badge-office { background: #fef3c7; color: #92400e; font-weight: 700; font-size: .72rem; padding: 4px 10px; border-radius: 50px; }
        .badge-centre { background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: .72rem; padding: 4px 10px; border-radius: 50px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Centres Management</div>
            <h1 class="page-title">Enrollment Offices &amp; Authorised Centres</h1>
        </div>
        <a href="add.php<?= in_array($type, VALID_CENTRE_TYPES, true) ? '?type=' . urlencode($type) : '' ?>" class="btn-primary-grad">
            <i class="fas fa-plus"></i> Add Office / Centre
        </a>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl"><?= e($flashSuccess) ?><button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl"><?= e($flashError) ?><button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button></div>
    <?php endif; ?>

    <!-- Filter Tabs & Search -->
    <div class="glass-card">
        <div class="flex flex-wrap gap-2 mb-4">
            <a href="index.php" class="type-tab <?= $type === 'all' || $type === '' ? 'active' : '' ?>">
                All Locations <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['all'] ?></span>
            </a>
            <a href="index.php?type=enrollment_office" class="type-tab <?= $type === 'enrollment_office' ? 'active' : '' ?>">
                <i class="fas fa-landmark"></i> Official Enrollment Offices <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['enrollment_office'] ?></span>
            </a>
            <a href="index.php?type=authorised_centre" class="type-tab <?= $type === 'authorised_centre' ? 'active' : '' ?>">
                <i class="fas fa-building"></i> Authorised Centres <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['authorised_centre'] ?></span>
            </a>
        </div>

        <form method="GET" class="filter-form grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <input type="hidden" name="type" value="<?= e($type) ?>" />
            <div class="md:col-span-6">
                <input type="text" name="search" class="form-control" placeholder="Search by code, name, contact person, city, state, or pincode..." value="<?= e($search) ?>" />
            </div>
            <div class="md:col-span-3">
                <?php if ($isAuthCentresView): ?>
                <select name="auth_status" class="form-select">
                    <option value="all" <?= $authStatus === 'all' ? 'selected' : '' ?>>All Auth Statuses</option>
                    <option value="active" <?= $authStatus === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="suspended" <?= $authStatus === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                    <option value="inactive" <?= $authStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
                <?php else: ?>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Public)</option>
                    <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive (Hidden)</option>
                </select>
                <?php endif; ?>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;"><i class="fas fa-search mr-1"></i> Search</button>
                <a href="index.php<?= $isAuthCentresView ? '?type=authorised_centre' : '' ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <?php if ($isAuthCentresView): ?>
    <!-- Authorised Centres Partner Monitoring Table & Mobile Cards -->
    <div class="glass-card !p-0 overflow-hidden">
        <?php if (empty($locations)): ?>
            <div class="text-center py-12 text-slate-500">
                <i class="fas fa-building text-2xl mb-2 block opacity-50"></i>
                No Authorised Centres found matching these filters. <a href="applications.php" class="text-[#0284c7] underline">Review Institute Applications</a>.
            </div>
        <?php else: ?>
            <div class="table-responsive hidden lg:block">
                <table class="table table-hover align-middle mb-0 text-xs">
                    <thead>
                        <tr>
                            <th class="!pl-4">Institute &amp; Code</th>
                            <th>Contact &amp; City</th>
                            <th>Auth Status</th>
                            <th class="text-center">Students / Enr</th>
                            <th class="text-center">Self / Inst</th>
                            <th class="text-center">Active / Comp / Cert</th>
                            <th class="text-center">Pending Req</th>
                            <th class="text-end">Verified Pay / Outst</th>
                            <th class="text-end !pr-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($locations as $loc):
                        $lid = (int)$loc['id'];
                        $aSt = (string)($loc['auth_status'] ?? 'active');
                        $aCls = match ($aSt) {
                            'active'    => 'bg-emerald-100 text-emerald-800',
                            'suspended' => 'bg-amber-100 text-amber-800',
                            default     => 'bg-rose-100 text-rose-800',
                        };
                    ?>
                        <tr>
                            <td class="!pl-4">
                                <a href="details.php?id=<?= $lid ?>" class="font-bold text-slate-900 no-underline hover:text-sky-700"><?= e($loc['centre_name']) ?></a>
                                <div class="font-mono text-[11px] font-bold text-sky-700 mt-0.5"><?= e($loc['centre_code'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="font-medium text-slate-800"><?= e($loc['contact_person'] ?: '—') ?></div>
                                <div class="text-slate-500"><?= e($loc['city']) ?>, <?= e($loc['state']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $aCls ?>"><?= e(ucfirst($aSt)) ?></span>
                            </td>
                            <td class="text-center font-semibold">
                                <span title="Unique Students"><?= (int)$loc['unique_students'] ?></span> /
                                <span class="text-sky-700" title="Course Enrollments"><?= (int)$loc['total_enrollments'] ?></span>
                            </td>
                            <td class="text-center">
                                <span class="text-indigo-700 font-semibold" title="Self-Registered"><?= (int)$loc['self_registered'] ?></span> /
                                <span class="text-teal-700 font-semibold" title="Institute-Registered"><?= (int)$loc['institute_registered'] ?></span>
                            </td>
                            <td class="text-center">
                                <span><?= (int)$loc['active_enrollments'] ?></span> /
                                <span><?= (int)$loc['completed_enrollments'] ?></span> /
                                <span class="text-emerald-700 font-bold"><?= (int)$loc['certified_students'] ?></span>
                            </td>
                            <td class="text-center">
                                <?php if ((int)$loc['pending_cert_requests'] > 0): ?>
                                    <span class="badge bg-amber-100 text-amber-800"><?= (int)$loc['pending_cert_requests'] ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-mono">
                                <div class="text-emerald-700 font-bold">&#8377;<?= number_format((float)$loc['verified_payments'], 2) ?></div>
                                <div class="text-amber-700">&#8377;<?= number_format((float)$loc['outstanding_fees'], 2) ?></div>
                            </td>
                            <td class="text-end !pr-4">
                                <div class="inline-flex flex-wrap gap-1 justify-end">
                                    <?php if (userCanAccess('institute_portal_view')): ?>
                                    <form method="POST" action="open_portal.php" target="_blank" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                                        <button type="submit" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;" title="Open Institute Portal in new browser tab">
                                            <i class="fas fa-external-link-alt mr-1"></i> Open Institute Portal
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <a href="details.php?id=<?= $lid ?>" class="btn btn-sm btn-outline-primary" title="Manage Institute Details">Details</a>
                                    <a href="edit.php?id=<?= $lid ?>" class="btn-action btn-edit" title="Edit Centre"><i class="fas fa-pen"></i></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Responsive Cards -->
            <div class="grid gap-3 p-3 lg:hidden">
                <?php foreach ($locations as $loc):
                    $lid = (int)$loc['id'];
                    $aSt = (string)($loc['auth_status'] ?? 'active');
                ?>
                <div class="border border-slate-200 rounded-2xl p-4 bg-white">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs font-bold text-sky-700"><?= e($loc['centre_code'] ?? '') ?></div>
                            <a href="details.php?id=<?= $lid ?>" class="font-bold text-slate-900 no-underline"><?= e($loc['centre_name']) ?></a>
                            <div class="text-xs text-slate-500"><?= e($loc['contact_person'] ?: '') ?> • <?= e($loc['city']) ?></div>
                        </div>
                        <span class="badge bg-slate-100 text-slate-800"><?= e(ucfirst($aSt)) ?></span>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-center bg-slate-50 rounded-xl p-2 mt-3 text-xs">
                        <div><div class="text-slate-500">Students/Enr</div><div class="font-bold"><?= (int)$loc['unique_students'] ?>/<?= (int)$loc['total_enrollments'] ?></div></div>
                        <div><div class="text-slate-500">Certified</div><div class="font-bold text-emerald-700"><?= (int)$loc['certified_students'] ?></div></div>
                        <div><div class="text-slate-500">Outstanding</div><div class="font-bold text-amber-700">&#8377;<?= number_format((float)$loc['outstanding_fees'], 0) ?></div></div>
                    </div>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <?php if (userCanAccess('institute_portal_view')): ?>
                        <form method="POST" action="open_portal.php" target="_blank" class="flex-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                            <button type="submit" class="btn btn-sm btn-primary w-full" style="background:#002d54;border-color:#002d54;">
                                <i class="fas fa-external-link-alt mr-1"></i> Open Institute Portal
                            </button>
                        </form>
                        <?php endif; ?>
                        <a href="details.php?id=<?= $lid ?>" class="btn btn-sm btn-outline-primary">Details</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($totalPages > 1): ?>
        <div class="flex justify-between items-center px-6 py-3 border-t border-slate-200 flex-wrap gap-2">
            <div class="text-xs text-slate-500">Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> centres)</div>
            <div class="flex gap-1">
                <?php $qs = 'type=authorised_centre&auth_status=' . urlencode($authStatus) . '&search=' . urlencode($search); ?>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <a href="index.php?<?= $qs ?>&page=<?= $p ?>" class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <!-- Locations Table -->
    <div class="glass-card !p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="!pl-6">Code</th>
                        <th>Type</th>
                        <th>Name &amp; Address</th>
                        <th>City / State</th>
                        <th>Contact</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th class="!text-right !pr-6">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($locations)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-12 text-slate-500">
                            <i class="fas fa-map-marked-alt text-2xl mb-2 block opacity-50"></i>
                            No offices or centres found. <a href="add.php" class="text-[#0284c7] underline">Add an Office / Centre</a>.
                        </td>
                    </tr>
                <?php else: foreach ($locations as $loc):
                    $lid = (int)$loc['id'];
                    $isOffice = $loc['centre_type'] === 'enrollment_office';
                    $isActive = (int)$loc['status'] === 1;
                ?>
                    <tr>
                        <td class="!pl-6"><code class="font-bold"><?= e($loc['centre_code']) ?></code></td>
                        <td>
                            <?php if ($isOffice): ?>
                                <span class="badge-office"><i class="fas fa-landmark mr-1"></i> Enrollment Office</span>
                            <?php else: ?>
                                <span class="badge-centre"><i class="fas fa-building mr-1"></i> Authorised Centre</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="font-bold text-slate-900"><?= e($loc['centre_name']) ?></div>
                            <div class="text-xs text-slate-500" style="max-width:280px;"><?= e($loc['address_line']) ?></div>
                            <?php if (!empty($loc['contact_person'])): ?>
                                <div class="text-xs text-[#0284c7]"><i class="fas fa-user mr-1"></i><?= e($loc['contact_person']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="font-semibold text-xs"><?= e($loc['city']) ?>, <?= e($loc['state']) ?></div>
                            <div class="text-xs text-slate-500">PIN: <?= e($loc['pincode']) ?></div>
                        </td>
                        <td>
                            <div class="text-xs"><i class="fas fa-phone mr-1 text-slate-400"></i><?= e($loc['phone']) ?></div>
                            <?php if (!empty($loc['email'])): ?>
                                <div class="text-xs text-slate-500"><i class="fas fa-envelope mr-1"></i><?= e($loc['email']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($loc['google_map_url']) && validateHttpUrl((string)$loc['google_map_url'])): ?>
                                <a href="<?= e($loc['google_map_url']) ?>" target="_blank" rel="noopener" class="text-xs text-[#0284c7] hover:underline"><i class="fas fa-map-pin mr-1"></i>Map</a>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-slate-100 text-slate-800 border border-slate-200">#<?= (int)$loc['display_order'] ?></span></td>
                        <td>
                            <div class="flex items-center gap-2">
                                <label class="toggle-switch">
                                    <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCentreStatus(<?= $lid ?>, this)">
                                    <span class="toggle-slider"></span>
                                </label>
                                <span class="text-xs font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="clbl-<?= $lid ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                            </div>
                        </td>
                        <td class="text-right !pr-6">
                            <div class="inline-flex gap-1.5">
                                <?php if (!$isOffice): ?>
                                    <a href="details.php?id=<?= $lid ?>" class="btn-action" title="Institute Details"><i class="fas fa-eye"></i></a>
                                <?php endif; ?>
                                <a href="edit.php?id=<?= $lid ?>" class="btn-action btn-edit" title="Edit Location"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="delete.php" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= $lid ?>" />
                                    <input type="hidden" name="mode" value="delete" />
                                    <button type="submit" class="btn-action btn-del" title="Delete Location"><i class="fas fa-trash-alt"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="flex justify-between items-center px-6 py-3 border-t border-slate-200 flex-wrap gap-2">
            <div class="text-xs text-slate-500">Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> locations)</div>
            <div class="flex gap-1">
                <?php $qs = 'type=' . urlencode($type) . '&status=' . urlencode($status) . '&search=' . urlencode($search); ?>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <a href="index.php?<?= $qs ?>&page=<?= $p ?>" class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    const CSRF_TOKEN = <?= json_encode($csrf) ?>;
    function toggleCentreStatus(id, checkbox) {
        adminToggleStatus({
            url: 'toggle_status.php',
            id: id,
            checkbox: checkbox,
            labelId: 'clbl-' + id,
            activeText: 'Active',
            inactiveText: 'Inactive',
            csrfToken: CSRF_TOKEN
        });
    }
    </script>
</body>
</html>
