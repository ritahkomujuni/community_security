<?php
// ═══════════════════════════════════════════════════════
//  SafeKyebando — Layout: render_head() + render_foot()
// ═══════════════════════════════════════════════════════

function render_head(string $title, bool $leaflet = false, bool $chart = false): void {
    $u   = current_user();
    $app = APP_NAME;
    $lang = get_lang();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> — <?= $app ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<?php if ($leaflet): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php endif; ?>
<?php if ($chart): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<?php endif; ?>
</head>
<body class="page-wrap">

<?php
    $flash = get_flash();
    if ($flash): ?>
<div class="flash flash-<?= h($flash['type']) ?>" id="flash-msg" role="alert" aria-live="polite">
    <span><?= h($flash['msg']) ?></span>
    <button onclick="this.parentElement.remove()" aria-label="Dismiss">✕</button>
</div>
<?php endif; ?>

<?php if ($u):
    $db     = get_db();
    $unread = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $unread->execute([$u['id']]);
    $cnt = (int)$unread->fetchColumn();
    $initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', $u['name']), 0, 2)));
?>

<!-- ══════════ TOP NAVBAR ══════════ -->
<nav class="navbar" role="navigation" aria-label="Main navigation">

    <!-- Brand -->
    <a class="nav-brand" href="<?= url('/dashboard.php') ?>" aria-label="SafeKyebando home">
        <span class="brand-shield">🛡</span>
        <span class="brand-text">Safe<span class="brand-glow">Kyebando</span></span>
    </a>

    <!-- Search (desktop) -->
    <form action="<?= url('/incidents.php') ?>" method="GET" class="nav-search" role="search" aria-label="<?= t('nav_search') ?>">
        <span class="search-icon" aria-hidden="true">🔍</span>
        <input type="text" name="q" placeholder="<?= t('nav_search') ?>" aria-label="<?= t('nav_search') ?>" value="<?= h($_GET['q'] ?? '') ?>">
    </form>

    <!-- Desktop links -->
    <div class="nav-links" id="nav-links-menu">

        <a href="<?= url('/dashboard.php') ?>"  class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
            <span class="nav-icon">📡</span><?= t('nav_feed') ?>
        </a>
        <a href="<?= url('/incidents.php') ?>"  class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'incidents.php' ? 'active' : '' ?>">
            <span class="nav-icon">📋</span><?= t('nav_incidents') ?>
        </a>
        <a href="<?= url('/advisories.php') ?>" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'advisories.php' ? 'active' : '' ?>">
            <span class="nav-icon">📢</span><?= t('nav_advisories') ?>
        </a>

        <?php if (is_moderator()): ?>
        <a href="<?= url('/moderator/index.php') ?>" class="nav-link <?= strpos($_SERVER['PHP_SELF'], 'moderator') !== false ? 'active' : '' ?>">
            <span class="nav-icon">🔐</span><?= t('nav_moderate') ?>
        </a>
        <?php endif; ?>

        <?php if (is_admin()): ?>
        <a href="<?= url('/admin/index.php') ?>" class="nav-link <?= strpos($_SERVER['PHP_SELF'], 'admin') !== false ? 'active' : '' ?>">
            <span class="nav-icon">⚙</span><?= t('nav_admin') ?>
        </a>
        <?php endif; ?>

        <!-- Report button -->
        <a href="<?= url('/report.php') ?>" class="btn-report" aria-label="Report incident">
            🚨 <?= t('nav_report') ?>
        </a>

        <!-- Notifications bell -->
        <a href="<?= url('/notifications.php') ?>" class="nav-bell" aria-label="<?= t('nav_notifications') ?> — <?= $cnt ?> unread">
            🔔
            <?php if ($cnt > 0): ?>
            <span class="bell-badge" aria-hidden="true"><?= $cnt > 9 ? '9+' : $cnt ?></span>
            <?php endif; ?>
        </a>

        <!-- Language switcher -->
        <div class="lang-switcher" title="<?= t('set_language') ?>">
            <a href="?lang=en" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>" aria-label="English">EN</a>
            <span class="lang-sep">|</span>
            <a href="?lang=lg" class="lang-btn <?= $lang === 'lg' ? 'active' : '' ?>" aria-label="Luganda">LG</a>
        </div>

        <!-- User menu -->
        <div class="nav-user-wrap" id="user-menu-wrap">
            <button class="nav-user-btn" onclick="toggleUserMenu()" aria-haspopup="true" aria-expanded="false" aria-label="User menu">
                <?php if (!function_exists('render_avatar')) require_once __DIR__ . '/includes/avatar.php'; ?>
                <?= render_avatar($u, 28) ?>
                <span class="user-name-sm"><?= h(explode(' ', $u['name'])[0]) ?></span>
                <span class="user-role-pill role-<?= h($u['role']) ?>"><?= h($u['role']) ?></span>
                <span class="caret">▾</span>
            </button>
            <div class="user-dropdown" id="user-dropdown" role="menu">
                <div class="dropdown-header">
                    <div class="dh-name"><?= h($u['name']) ?></div>
                    <div class="dh-email"><?= h($u['email']) ?></div>
                </div>
                <a href="<?= url('/settings.php') ?>" class="dropdown-item" role="menuitem">⚙ <?= t('nav_settings') ?></a>
                <a href="<?= url('/notifications.php') ?>" class="dropdown-item" role="menuitem">
                    🔔 <?= t('nav_notifications') ?>
                    <?php if ($cnt > 0): ?><span class="di-badge"><?= $cnt ?></span><?php endif; ?>
                </a>
                <div class="dropdown-divider"></div>
                <a href="<?= url('/logout.php') ?>" class="dropdown-item dropdown-danger" role="menuitem">↩ <?= t('nav_logout') ?></a>
            </div>
        </div>

    </div><!-- /nav-links -->

    <!-- Mobile hamburger -->
    <button class="nav-hamburger" id="nav-hamburger"
            onclick="document.getElementById('nav-links-menu').classList.toggle('open');this.setAttribute('aria-expanded', this.getAttribute('aria-expanded')==='true'?'false':'true')"
            aria-label="Toggle navigation" aria-expanded="false" aria-controls="nav-links-menu">
        <span></span><span></span><span></span>
    </button>

</nav>

<!-- ══════════ SIDE DRAWER (mobile) ══════════ -->
<div class="side-drawer" id="side-drawer" aria-hidden="true">
    <div class="drawer-header">
        <span class="brand-shield">🛡</span>
        <span style="font-weight:800;color:var(--text);">SafeKyebando</span>
        <button class="drawer-close" onclick="closeDrawer()" aria-label="Close menu">✕</button>
    </div>
    <div class="drawer-user">
        <a href="<?= url('/settings.php') ?>" style="text-decoration:none;flex-shrink:0;" title="Change profile picture">
            <?= render_avatar($u, 44) ?>
        </a>
        <div>
            <div style="font-weight:700;color:var(--text);font-size:.9rem;"><?= h($u['name']) ?></div>
            <div style="font-size:.75rem;color:var(--text3);"><?= h($u['zone'] ?? 'General') ?> · <span class="user-role-pill role-<?= h($u['role']) ?>"><?= h($u['role']) ?></span></div>
        </div>
    </div>
    <nav class="drawer-nav">
        <a href="<?= url('/dashboard.php') ?>"  class="drawer-link">📡 <?= t('nav_feed') ?></a>
        <a href="<?= url('/incidents.php') ?>"  class="drawer-link">📋 <?= t('nav_incidents') ?></a>
        <a href="<?= url('/advisories.php') ?>" class="drawer-link">📢 <?= t('nav_advisories') ?></a>
        <a href="<?= url('/report.php') ?>"     class="drawer-link drawer-report">🚨 <?= t('nav_report') ?></a>
        <?php if (is_moderator()): ?>
        <a href="<?= url('/moderator/index.php') ?>" class="drawer-link">🔐 <?= t('nav_moderate') ?></a>
        <?php endif; ?>
        <?php if (is_admin()): ?>
        <a href="<?= url('/admin/index.php') ?>" class="drawer-link">⚙ <?= t('nav_admin') ?></a>
        <?php endif; ?>
        <a href="<?= url('/notifications.php') ?>" class="drawer-link">
            🔔 <?= t('nav_notifications') ?>
            <?php if ($cnt > 0): ?><span class="di-badge"><?= $cnt ?></span><?php endif; ?>
        </a>
        <a href="<?= url('/settings.php') ?>"   class="drawer-link">⚙ <?= t('nav_settings') ?></a>
        <div class="drawer-divider"></div>
        <div class="drawer-lang">
            <span style="font-size:.75rem;color:var(--text3);font-weight:600;"><?= t('set_language') ?>:</span>
            <a href="?lang=en" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>">EN</a>
            <a href="?lang=lg" class="lang-btn <?= $lang === 'lg' ? 'active' : '' ?>">LG</a>
        </div>
        <a href="<?= url('/logout.php') ?>" class="drawer-link" style="color:var(--red);">↩ <?= t('nav_logout') ?></a>
    </nav>
    <div class="drawer-emergency">
        <a href="tel:999" class="drawer-sos">📞 999</a>
        <a href="tel:112" class="drawer-sos">🆘 112</a>
    </div>
</div>
<div class="drawer-overlay" id="drawer-overlay" onclick="closeDrawer()"></div>

<?php endif; // end if $u ?>

<main class="main-content" id="main-content" role="main">
<?php
} // end render_head()


function render_foot(): void {
    $u    = current_user();
    $lang = get_lang();
?>
</main>

<!-- ══════════ FOOTER ══════════ -->
<footer class="site-footer" role="contentinfo">
    <div class="footer-inner">

        <div class="footer-brand-col">
            <div class="footer-brand">🛡 SafeKyebando</div>
            <p class="footer-desc"><?= t('footer_desc') ?></p>
            <div class="footer-trust-row">
                <span class="ftrust">🔒 Encrypted</span>
                <span class="ftrust">🛡 Verified</span>
                <span class="ftrust">🕵 Anonymous</span>
            </div>
            <!-- Language toggle in footer -->
            <div class="footer-lang">
                <span style="font-size:.72rem;color:var(--text3);"><?= t('set_language') ?>:</span>
                <a href="?lang=en" class="lang-btn <?= $lang === 'en' ? 'active' : '' ?>">English</a>
                <a href="?lang=lg" class="lang-btn <?= $lang === 'lg' ? 'active' : '' ?>">Oluganda</a>
            </div>
        </div>

        <div class="footer-col">
            <div class="footer-col-title"><?= t('footer_nav') ?></div>
            <?php if ($u): ?>
            <a href="<?= url('/dashboard.php') ?>"  class="footer-link">📡 <?= t('nav_feed') ?></a>
            <a href="<?= url('/incidents.php') ?>"  class="footer-link">📋 <?= t('nav_incidents') ?></a>
            <a href="<?= url('/advisories.php') ?>" class="footer-link">📢 <?= t('nav_advisories') ?></a>
            <a href="<?= url('/report.php') ?>"     class="footer-link">🚨 <?= t('inc_report_new') ?></a>
            <?php else: ?>
            <a href="<?= url('/index.php') ?>"      class="footer-link">🔑 <?= t('sign_in') ?></a>
            <a href="<?= url('/register.php') ?>"   class="footer-link">👤 <?= t('register') ?></a>
            <a href="<?= url('/anonymous.php') ?>"  class="footer-link">🕵 <?= t('anon_report') ?></a>
            <?php endif; ?>
        </div>

        <div class="footer-col">
            <div class="footer-col-title"><?= t('footer_residents') ?></div>
            <a href="<?= url('/anonymous.php') ?>"     class="footer-link">🕵 <?= t('anon_title') ?></a>
            <?php if ($u): ?>
            <a href="<?= url('/notifications.php') ?>" class="footer-link">🔔 <?= t('nav_notifications') ?></a>
            <a href="<?= url('/settings.php') ?>"      class="footer-link">⚙ <?= t('nav_settings') ?></a>
            <?php endif; ?>
            <a href="tel:999" class="footer-link footer-sos">📞 <?= t('emergency_police') ?></a>
            <a href="tel:112" class="footer-link footer-sos">🆘 <?= t('emergency_general') ?></a>
        </div>

        <div class="footer-col">
            <div class="footer-col-title"><?= t('footer_system') ?></div>
            <?php if (is_admin()): ?>
            <a href="<?= url('/admin/index.php') ?>"   class="footer-link">⚙ <?= t('nav_admin') ?></a>
            <a href="<?= url('/admin/audit.php') ?>"   class="footer-link">📋 Audit Log</a>
            <a href="<?= url('/admin/report.php') ?>"  class="footer-link">📊 Reports</a>
            <?php endif; ?>
            <?php if (is_moderator()): ?>
            <a href="<?= url('/moderator/index.php') ?>" class="footer-link">🔐 <?= t('nav_moderate') ?></a>
            <?php endif; ?>
            <a href="<?= url('/check.php') ?>" class="footer-link">✅ <?= t('sys_status') ?></a>
        </div>

    </div>
    <div class="footer-bottom">
        <span>© <?= date('Y') ?> SafeKyebando · <?= t('ward_name') ?> · Mountains of the Moon University · v<?= APP_VERSION ?></span>
    </div>
</footer>

<script src="<?= url('/assets/app.js') ?>"></script>
<script>
// ── User dropdown ──
function toggleUserMenu() {
    const d = document.getElementById('user-dropdown');
    const b = document.querySelector('.nav-user-btn');
    if (!d) return;
    const open = d.classList.toggle('open');
    b && b.setAttribute('aria-expanded', open);
}
document.addEventListener('click', function(e) {
    const wrap = document.getElementById('user-menu-wrap');
    if (wrap && !wrap.contains(e.target)) {
        document.getElementById('user-dropdown')?.classList.remove('open');
        document.querySelector('.nav-user-btn')?.setAttribute('aria-expanded','false');
    }
});

// ── Mobile hamburger — toggles .nav-links.open ──
document.getElementById('nav-hamburger')?.addEventListener('click', function() {
    const menu = document.getElementById('nav-links-menu');
    if (!menu) return;
    const open = menu.classList.toggle('open');
    this.setAttribute('aria-expanded', open ? 'true' : 'false');
    // Animate hamburger bars
    const spans = this.querySelectorAll('span');
    if (open) {
        spans[0] && (spans[0].style.transform = 'rotate(45deg) translate(5px,5px)');
        spans[1] && (spans[1].style.opacity = '0');
        spans[2] && (spans[2].style.transform = 'rotate(-45deg) translate(5px,-5px)');
    } else {
        spans.forEach(s => { s.style.transform = ''; s.style.opacity = ''; });
    }
});
// Close nav when clicking outside
document.addEventListener('click', function(e) {
    const navbar = document.querySelector('.navbar');
    const menu   = document.getElementById('nav-links-menu');
    if (navbar && menu && !navbar.contains(e.target) && menu.classList.contains('open')) {
        menu.classList.remove('open');
        const btn = document.getElementById('nav-hamburger');
        btn && btn.setAttribute('aria-expanded','false');
        btn && btn.querySelectorAll('span').forEach(s => { s.style.transform = ''; s.style.opacity = ''; });
    }
});

// ── closeDrawer (kept for compatibility) ──
function closeDrawer() {
    document.getElementById('side-drawer')?.classList.remove('open');
    document.getElementById('drawer-overlay')?.classList.remove('open');
}
</script>
</body>
</html>
<?php
} // end render_foot()
