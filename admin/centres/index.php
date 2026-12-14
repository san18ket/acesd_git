<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$type   = trim((string)($_GET['type'] ?? 'all'));
$status = trim((string)($_GET['status'] ?? 'all'));
$search = trim((string)($_GET['search'] ?? ''));

$filters = [
    'centre_type' => in_array($type, VALID_CENTRE_TYPES, true) ? $type : '',
    'status'      => $status,
    'search'      => $search,
];

$list       = listCentresAdmin($filters, $page, $limit);
$locations  = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$counts     = getCentreCountsByType();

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
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Public)</option>
                    <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive (Hidden)</option>
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;"><i class="fas fa-search mr-1"></i> Search</button>
                <a href="index.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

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
                                <a href="edit.php?id=<?= $lid ?>" class="btn-action btn-edit" title="Edit Location"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="delete.php" class="inline" onsubmit="return confirm('Permanently delete this location?');">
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

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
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
