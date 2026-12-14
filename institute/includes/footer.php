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
<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
<script>
(function() {
  const path = window.location.pathname.replace(/\\/g, '/').toLowerCase();
  const params = new URLSearchParams(window.location.search);
  const toggles = ['instStuToggle', 'instCourseToggle', 'instCertToggle', 'instPayToggle'];
  const submenus = ['instStuSubmenu', 'instCourseSubmenu', 'instCertSubmenu', 'instPaySubmenu'];

  function setupSub(tid, sid) {
    const t = document.getElementById(tid);
    const s = document.getElementById(sid);
    t?.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = t.classList.contains('open');
      toggles.forEach(id => document.getElementById(id)?.classList.remove('open'));
      submenus.forEach(id => document.getElementById(id)?.classList.remove('open'));
      if (!open) { t.classList.add('open'); s?.classList.add('open'); }
    });
  }
  toggles.forEach((tid, idx) => setupSub(tid, submenus[idx]));

  let grp = null, navId = null;
  if (path.includes('/institute/students/inquiries.php')) { grp = 'instStu'; navId = 'instNavInquiries'; }
  else if (path.includes('/institute/students/rejected.php')) { grp = 'instStu'; navId = 'instNavStuRejected'; }
  else if (path.includes('/institute/students/register.php')) { grp = 'instStu'; navId = 'instNavReg'; }
  else if (path.includes('/institute/students/bulk-register.php')) { grp = 'instStu'; navId = 'instNavBulk'; }
  else if (path.includes('/institute/students/')) {
    const st = params.get('status') || '';
    grp = 'instStu';
    navId = st === 'active' ? 'instNavStuActive' : (st === 'completed' ? 'instNavStuComp' : 'instNavStuAll');
  }
  else if (path.includes('/institute/courses/enrollments.php')) { grp = 'instCourse'; navId = 'instNavEnrollments'; }
  else if (path.includes('/institute/courses/completion.php')) { grp = 'instCourse'; navId = 'instNavCompletion'; }
  else if (path.includes('/institute/courses/')) { grp = 'instCourse'; navId = 'instNavCourses'; }
  else if (path.includes('/institute/certificates/request.php')) { grp = 'instCert'; navId = 'instNavCertReq'; }
  else if (path.includes('/institute/certificates/requests.php')) {
    const st = params.get('status') || '';
    grp = 'instCert';
    navId = st === 'approved' ? 'instNavCertAppr' : (st === 'issued' ? 'instNavCertIss' : (st === 'rejected_or_returned' ? 'instNavCertRej' : 'instNavCertReqs'));
  }
  else if (path.includes('/institute/payments/submit.php')) { grp = 'instPay'; navId = 'instNavPaySub'; }
  else if (path.includes('/institute/payments/')) {
    const vw = params.get('view') || '';
    grp = 'instPay';
    navId = vw === 'history' ? 'instNavPayHist' : (vw === 'outstanding' ? 'instNavPayOut' : (vw === 'receipts' ? 'instNavPayRec' : 'instNavPayOver'));
  }
  else if (path.includes('/institute/reports/')) { navId = 'instNavReports'; }
  else if (path.includes('/institute/profile/authorization-certificate.php')) { navId = 'instNavAuthCert'; }
  else if (path.includes('/institute/profile/')) { navId = 'instNavProfile'; }
  else if (path.includes('/institute/notifications.php')) { navId = 'instNavNotifications'; }
  else if (path.includes('/institute/change-password.php')) { navId = 'instNavPwd'; }
  else { navId = 'instNavDashboard'; }

  if (grp) {
    document.getElementById(grp + 'Toggle')?.classList.add('open');
    document.getElementById(grp + 'Submenu')?.classList.add('open');
  }
  if (navId) {
    document.getElementById(navId)?.classList.add('active');
  }
})();
</script>
