<?php
$requiredPermission = 'hero_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$success = isset($_GET['saved']) ? '✅ Hero section updated successfully!' : '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hero'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $saved = saveHeroSection($_POST, null);
        if ($saved) {
            header('Location: hero_section.php?saved=1');
            exit;
        } else {
            $error = '❌ Failed to save hero section. Please try again.';
        }
    }
}

$hero = getHeroSection();
?>
<!doctype html>
<html lang="en">

<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Hero Section — ACESD Admin Console</title>
    <style>
      /* ===== PAGE HEADER ===== */
      .page-header {
        background: linear-gradient(135deg, rgba(124,58,237,.06) 0%, rgba(236,72,153,.04) 100%);
        border: 1px solid rgba(124,58,237,.12);
        border-radius: 28px;
        padding: 1.5rem 2rem;
        margin-bottom: 1.5rem;
        position: relative;
        overflow: hidden;
      }
      .page-header::before {
        content: "";
        position: absolute;
        top: -40px; right: -40px;
        width: 160px; height: 160px;
        background: radial-gradient(circle, rgba(124,58,237,.1) 0%, transparent 70%);
        border-radius: 50%;
      }
      .page-title {
        font-family: "Outfit", sans-serif;
        font-size: 1.6rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
      }
      .last-saved-badge {
        background: rgba(16,185,129,.1);
        color: #059669;
        border: 1px solid rgba(16,185,129,.2);
        border-radius: 50px;
        padding: 4px 14px;
        font-size: .72rem;
        font-weight: 600;
      }

      /* ===== GLASS CARD ===== */
      .glass-card {
        background: rgba(255,255,255,.97);
        backdrop-filter: blur(8px);
        border-radius: 28px;
        border: 1px solid rgba(124,58,237,.12);
        padding: 1.8rem;
        transition: all .3s;
      }
      .glass-card:hover {
        border-color: rgba(124,58,237,.22);
        box-shadow: 0 16px 36px rgba(124,58,237,.07);
      }
      .card-header-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1.4rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid rgba(124,58,237,.08);
      }
      .card-title {
        font-weight: 700;
        font-size: 1rem;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 8px;
      }
      .card-title i { color: #0284c7; }

      /* ===== FORM ===== */
      .form-control-premium {
        background: #fefcf9;
        border: 1.5px solid rgba(0, 90, 156, .18);
        border-radius: 14px;
        padding: 12px 18px;
        font-size: .88rem;
        font-family: inherit;
        transition: all .25s;
        width: 100%;
      }
      .form-control-premium:focus {
        border-color: #0284c7;
        box-shadow: 0 0 0 4px rgba(2, 132, 199, .12);
        background: #fff;
        outline: none;
      }
      textarea.form-control-premium { resize: vertical; }
      .form-label {
        font-weight: 700;
        font-size: .72rem;
        letter-spacing: .07em;
        text-transform: uppercase;
        color: #002d54;
        margin-bottom: 7px;
        display: block;
      }

      /* ===== BUTTONS ===== */
      .btn-primary-grad {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 11px 28px;
        background: linear-gradient(135deg, #002d54, #0284c7);
        color: #fff; font-weight: 700; font-size: .85rem;
        border-radius: 50px; border: none;
        box-shadow: 0 5px 18px rgba(0, 45, 84, .25);
        transition: all .25s; cursor: pointer;
      }
      .btn-primary-grad:hover { transform: translateY(-2px); box-shadow: 0 10px 26px rgba(2, 132, 199, .35); color: #fff; }
      .btn-outline-grad {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 11px 28px;
        background: transparent; color: #002d54;
        font-weight: 700; font-size: .85rem;
        border-radius: 50px; border: 1.5px solid rgba(0, 45, 84, .4);
        transition: all .25s; cursor: pointer;
      }
      .btn-outline-grad:hover { background: linear-gradient(135deg, #002d54, #0284c7); color: #fff; border-color: transparent; }
    </style>
</head>

<body>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="overlay" id="overlay"></div>

    <div class="main-content" id="mainContent">
        <?php include __DIR__ . '/../includes/navbar.php'; ?>

        <?= renderListingPageHeader([
            'title'       => 'Hero Section',
            'description' => 'Manage the public homepage badge, headline, and subtitle copy.',
            'icon'        => 'fas fa-wand-magic-sparkles',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Website Content'],
                ['label' => 'Hero Section'],
            ],
        ]) ?>
        <?= renderListingMobileHeader([
            'title'       => 'Hero Section',
            'back_url'    => adminUrl('index.php'),
            'show_search' => false,
        ]) ?>

        <!-- Hero Form Card -->
        <div class="glass-card">
            <div class="card-header-row">
                <span class="card-title"><i class="fas fa-wand-magic-sparkles"></i> Homepage Hero Copy</span>
                <span class="text-slate-500 text-xs hidden sm:block">Manage the badge, main headline, and description displayed alongside the 3D hero visual</span>
            </div>

            <?php if ($success || $error): ?>
                <div id="toastData"
                    data-type="<?= $success ? 'success' : 'error' ?>"
                    data-msg="<?= htmlspecialchars($success ?: $error) ?>">
                </div>
            <?php endif; ?>

            <form method="POST" id="heroForm">
                <?= csrfField() ?>
                <div class="grid grid-cols-1 md:grid-cols-12 gap-5">
                    <div class="md:col-span-6">
                        <label class="form-label" for="heroHeadingInput"><i class="fas fa-tag mr-1"></i> Hero Eyebrow / Badge</label>
                        <input type="text" id="heroHeadingInput" class="form-control-premium" name="heading" placeholder="e.g. Reg. No. E-3864 · MCA Govt. of India" value="<?= htmlspecialchars($hero['heading'] ?? '') ?>" />
                        <span class="text-slate-500 text-xs">Displayed as the uppercase badge above the main hero headline.</span>
                    </div>
                    <div class="md:col-span-6">
                        <label class="form-label" for="heroSubheadingInput"><i class="fas fa-heading mr-1"></i> Hero Main Heading</label>
                        <input type="text" id="heroSubheadingInput" class="form-control-premium" name="subheading" placeholder="e.g. Master CSE skills, crack exams &amp; earn accredited Certificates." value="<?= htmlspecialchars($hero['subheading'] ?? '') ?>" />
                        <span class="text-slate-500 text-xs">Primary homepage headline (the final word is highlighted in accent orange).</span>
                    </div>
                    <div class="md:col-span-12">
                        <label class="form-label" for="heroDescInput"><i class="fas fa-align-left mr-1"></i> Hero Description</label>
                        <textarea id="heroDescInput" class="form-control-premium" name="description" rows="3" placeholder="Write the supporting hero summary shown below the headline"><?= htmlspecialchars($hero['description'] ?? '') ?></textarea>
                    </div>

                    <div class="md:col-span-12 flex justify-end gap-3 form-actions-row">
                        <button type="button" class="btn-outline-grad" id="resetBtn"><i class="fas fa-rotate-left"></i> Reset</button>
                        <button type="submit" name="save_hero" class="btn-primary-grad"><i class="fas fa-save"></i> Save Changes</button>
                    </div>
                </div>
            </form>
        </div>

        <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <div class="toast-container" id="toastContainer"></div>

    <script>
        const _td = document.getElementById('toastData');
        if (_td) {
            adminShowToast(_td.dataset.type, _td.dataset.msg);
            if (window.history.replaceState) {
                window.history.replaceState(null, '', 'hero_section.php');
            }
        }

        document.getElementById('resetBtn')?.addEventListener('click', function() {
            const form = document.getElementById('heroForm');
            if (form) form.reset();
        });
    </script>
</body>

</html>
