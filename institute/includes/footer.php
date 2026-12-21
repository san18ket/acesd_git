<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
?>
<div class="text-center mt-10 text-xs text-slate-500/60 admin-footer-copy no-print">
    <i class="fas fa-shield-alt mr-1"></i> ACESD Authorized Training Institute Portal
</div>
</div><!-- /.main-content -->
<?php include __DIR__ . '/bottom-navbar.php'; ?>
<?= renderViteAssets(['assets/src/js/admin.js']) ?>
<?php $__snJs = ADMIN_PATH . '/assets/js/sidebar_navbar.js'; ?>
<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>?v=<?= is_file($__snJs) ? filemtime($__snJs) : '1' ?>"></script>
<script>
(function() {
  const path = window.location.pathname.replace(/\\/g, '/').toLowerCase();
  const params = new URLSearchParams(window.location.search);

  let navId = 'instNavDashboard';
  if (path.includes('/institute/students/inquiries.php') || path.includes('/institute/students/inquiry_view.php')) { navId = 'instNavInquiries'; }
  else if (path.includes('/institute/students/completed.php')) { navId = 'instNavStuCompleted'; }
  else if (path.includes('/institute/students/')) { navId = 'instNavStuActive'; }
  else if (path.includes('/institute/courses/')) { navId = 'instNavCourses'; }
  else if (path.includes('/institute/certificates/')) {
    const st = params.get('status') || '';
    navId = st === 'issued' ? 'instNavCertIss' : 'instNavCertReqs';
  }
  else if (path.includes('/institute/institute-payments/view.php')) { navId = 'instNavPayOver'; }
    else if (path.includes('/institute/payments/')) { navId = 'instNavPayOver'; }
  else if (path.includes('/institute/profile/')) { navId = 'instNavProfile'; }
  else if (path.includes('/institute/notifications.php')) { navId = 'instNavNotifications'; }
  else if (path.includes('/institute/change-password.php')) { navId = 'instNavPwd'; }

  if (navId) {
    document.getElementById(navId)?.classList.add('active');
  }
})();
</script>
