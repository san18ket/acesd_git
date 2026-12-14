<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isHomePage    = ($activePublicPage ?? 'home') === 'home';
$homeBase      = $isHomePage ? '' : appUrl('');
$topHref       = $isHomePage ? '#top' : appUrl('');
$coursesHref   = $homeBase . '#courses';
$certHref      = $homeBase . '#certificate';
$howHref       = $homeBase . '#how-it-works';
$governanceHref = $homeBase . '#governance';
$contactHref   = $homeBase . '#contact';
$verifyHref    = appUrl('verify-certificate.php');
$loginHref     = appUrl('student-login.php');
$footerSite    = (string)($publicShell['siteName'] ?? 'ACESD');
$footerLogo    = (string)($publicShell['logoAssetUrl'] ?? appUrl('assets/images/acesd-logo.jpg'));
$compInfo      = (array)($publicShell['company'] ?? []);
$footerEmail   = trim((string)($compInfo['email'] ?? ''));
$footerMobile  = trim((string)($compInfo['mobile'] ?? ''));
$footerAddress = trim((string)($compInfo['address'] ?? ''));
$footerSites   = is_array($compInfo['websites'] ?? null) ? $compInfo['websites'] : [];
?>
<footer class="overflow-hidden border-t border-border bg-background text-foreground" style="--df-accent: #1C5973;">
  <div class="mx-auto grid max-w-360 grid-cols-2 gap-x-6 gap-y-12 px-5 pt-14 pb-12 sm:gap-x-10 sm:px-8 md:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))] lg:px-14">
    <div class="col-span-2 md:col-span-1">
      <a href="<?= e($topHref) ?>" class="inline-flex items-center gap-2.5 rounded-sm text-base font-semibold tracking-tight">
        <span class="flex size-9 items-center justify-center overflow-hidden rounded-lg border border-[#d9d6d0] bg-white p-0.5">
          <img src="<?= e($footerLogo) ?>" alt="<?= e($footerSite) ?> Official Logo" class="size-full object-contain mix-blend-multiply" />
        </span>
        <span><?= e($footerSite) ?></span>
      </a>
      <p class="mt-3 max-w-sm text-sm leading-relaxed text-muted-foreground">
        Association for Computer Education and Skill Development (संगणक शिक्षा एवं कौशल विकास समिति). Registered under Indian Trust Act 1950 Art. 29 &amp; MCA Govt. of India.
      </p>

      <?php if ($footerEmail !== '' || $footerMobile !== '' || $footerAddress !== '' || !empty($footerSites)): ?>
      <div class="mt-3 space-y-1 text-xs text-muted-foreground">
        <?php if ($footerEmail !== ''): ?>
          <p><a href="mailto:<?= e($footerEmail) ?>" class="hover:text-[#1C5973]"><?= e($footerEmail) ?></a></p>
        <?php endif; ?>
        <?php if ($footerMobile !== ''): ?>
          <p><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $footerMobile)) ?>" class="hover:text-[#1C5973]"><?= e($footerMobile) ?></a></p>
        <?php endif; ?>
        <?php if ($footerAddress !== ''): ?>
          <p><?= e($footerAddress) ?></p>
        <?php endif; ?>
        <?php if (!empty($footerSites)): ?>
          <p class="flex flex-wrap gap-x-3 gap-y-1">
            <?php foreach ($footerSites as $siteUrl): ?>
              <a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener noreferrer" class="underline-offset-2 hover:text-[#1C5973] hover:underline"><?= e(preg_replace('#^https?://#i', '', $siteUrl)) ?></a>
            <?php endforeach; ?>
          </p>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <form id="footer-subscribe-form" class="mt-7 max-w-sm">
        <label for="df-email" class="block text-sm font-medium text-foreground">Get new CSE batch &amp; exam updates</label>
        <div class="mt-2 flex gap-2">
          <input
            id="df-email"
            type="email"
            required
            autocomplete="email"
            placeholder="student@college.edu"
            class="h-10 min-w-0 flex-1 rounded-full border border-input bg-white px-4 text-sm text-foreground transition-colors focus:border-[var(--df-accent)] focus:outline-2 focus:outline-offset-0 focus:outline-[var(--df-accent)]"
          />
          <button
            type="submit"
            id="df-subscribe-btn"
            class="h-10 shrink-0 cursor-pointer rounded-full bg-[#1C5973] px-5 text-sm font-medium text-white transition hover:bg-[#144257] active:scale-[0.97] disabled:opacity-60"
          >
            Subscribe
          </button>
        </div>
        <label for="df-consent" class="mt-2.5 flex cursor-pointer items-start gap-2 text-[11px] leading-snug text-muted-foreground">
          <input id="df-consent" type="checkbox" required class="mt-0.5 size-3.5 shrink-0 accent-[#1C5973]" />
          <span>I agree to receive ACESD batch schedules &amp; exam updates (unsubscribe anytime).</span>
        </label>
        <p id="df-subscribe-status" role="status" class="mt-2 min-h-5 text-xs text-muted-foreground"></p>
      </form>
    </div>

    <nav aria-label="CSE Courses">
      <p class="text-sm font-semibold text-foreground">CSE Courses</p>
      <ul class="mt-4 space-y-2.5">
        <li>
          <a href="<?= e($coursesHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            DSA (C++ / Java)
          </a>
        </li>
        <li>
          <a href="<?= e($coursesHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Full-Stack MERN
          </a>
        </li>
        <li>
          <a href="<?= e($coursesHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            OS, DBMS &amp; CN
          </a>
        </li>
        <li>
          <a href="<?= e($coursesHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Python &amp; AI/ML
          </a>
        </li>
      </ul>
    </nav>
    <nav aria-label="Certification">
      <p class="text-sm font-semibold text-foreground">Certification</p>
      <ul class="mt-4 space-y-2.5">
        <li>
          <a href="<?= e($certHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Sample Certificate
          </a>
        </li>
        <li>
          <a href="<?= e($howHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            4-Step Pathway
          </a>
        </li>
        <li>
          <a href="<?= e($certHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Grading Scale (A+/A)
          </a>
        </li>
        <li>
          <a href="<?= e($verifyHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Verify Certificate
          </a>
        </li>
      </ul>
    </nav>
    <nav aria-label="ACESD Institute">
      <p class="text-sm font-semibold text-foreground">ACESD Partners &amp; Portals</p>
      <ul class="mt-4 space-y-2.5">
        <li>
          <a href="<?= e($loginHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Student Login
          </a>
        </li>
        <li>
          <a href="<?= e(function_exists('instituteUrl') ? instituteUrl('login.php') : appUrl('institute/login.php')) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Institute Login
          </a>
        </li>
        <li>
          <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Become a Partner
          </a>
        </li>
        <li>
          <a href="<?= e(appUrl('verify-institute.php')) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Verify Authorized Institute
          </a>
        </li>
        <li>
          <a href="<?= e(appUrl('enroll.php')) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Register Student
          </a>
        </li>
        <li>
          <a href="<?= e($governanceHref) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Governance &amp; Standards
          </a>
        </li>
        <li>
          <a href="<?= e(appUrl('studentverification.php')) ?>" class="rounded-sm text-sm text-muted-foreground transition-colors hover:text-[#1C5973]">
            Student Verification
          </a>
        </li>
      </ul>
    </nav>
  </div>

  <!-- Centered Dithered ACESD Band -->
  <div id="df-band" aria-hidden="true" class="df-band relative h-52 overflow-hidden sm:h-60">
    <div id="df-field" class="df-field">
      <div class="df-dots"></div>
    </div>
    <p class="df-mark pointer-events-none absolute inset-x-0 -bottom-[0.05em] text-center select-none text-[clamp(5rem,21vw,13rem)] leading-[0.8] font-bold tracking-[-0.06em] text-background">
      <?= e($footerSite) ?>
    </p>
  </div>

  <div class="border-t border-border">
    <div class="mx-auto flex max-w-360 flex-col gap-4 px-5 py-5 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-8 lg:px-14">
      <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
        <p>&copy; <?= date('Y') ?> <?= e($footerSite) ?>. All rights reserved.</p>
        <a href="<?= e($certHref) ?>" class="rounded-sm transition-colors hover:text-foreground">Reg. No. E-3864</a>
        <a href="<?= e($certHref) ?>" class="rounded-sm transition-colors hover:text-foreground">Nagpur, Maharashtra</a>
        <a href="<?= e($coursesHref) ?>" class="inline-flex items-center gap-2 rounded-sm transition-colors hover:text-foreground">
          <span class="h-1.5 w-1.5 rounded-full bg-[#ff7a2f]" aria-hidden="true"></span>
          2026 CSE Batches Open
        </a>
      </div>
      <div class="-mr-2 flex items-center gap-1">
        <a href="<?= e($topHref) ?>" aria-label="Website" class="grid h-9 w-9 place-items-center rounded-md transition-colors hover:bg-foreground/5 hover:text-foreground"><i data-lucide="globe" class="size-4"></i></a>
        <a href="<?= e($coursesHref) ?>" aria-label="CSE Courses" class="grid h-9 w-9 place-items-center rounded-md transition-colors hover:bg-foreground/5 hover:text-foreground"><i data-lucide="code-2" class="size-4"></i></a>
        <a href="<?= e($certHref) ?>" aria-label="Certification" class="grid h-9 w-9 place-items-center rounded-md transition-colors hover:bg-foreground/5 hover:text-foreground"><i data-lucide="graduation-cap" class="size-4"></i></a>
        <a href="<?= e($contactHref) ?>" aria-label="Contact" class="grid h-9 w-9 place-items-center rounded-md transition-colors hover:bg-foreground/5 hover:text-foreground"><i data-lucide="mail" class="size-4"></i></a>
        <span class="mx-2 h-4 w-px bg-border" aria-hidden="true"></span>
        <button type="button" id="back-to-top-btn" class="inline-flex cursor-pointer items-center gap-1.5 rounded-sm px-1 transition-colors hover:text-foreground">
          Back to top
          <i data-lucide="arrow-up" class="size-3.5"></i>
        </button>
      </div>
    </div>
  </div>
</footer>
<script type="application/json" id="acesd-public-config"><?= json_encode($publicShell['publicConfig'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
