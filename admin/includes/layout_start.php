<?php
/**
 * EasyRide Clubs SaaS — Shared Superadmin Layout Header & Categorized Sidebar
 *
 * Expected optional variables from page controller:
 * - string $pageTitle
 * - string $pageSubtitle
 * - string $activeNav ('overview'|'clubs'|'billing'|'catalog'|'marketing'|'gateways'|'settings'|'health')
 * - array  $sectionPills (each item: ['href' => '#...', 'icon' => '...', 'label' => '...'])
 * - string $extraHeadHtml
 */

$pageTitle     = $pageTitle ?? 'Superadmin Control Center';
$pageSubtitle  = $pageSubtitle ?? '';
$activeNav     = $activeNav ?? 'overview';
$sectionPills  = $sectionPills ?? [];
$extraHeadHtml = $extraHeadHtml ?? '';
$counts        = $adminNavCounts ?? [];

$sidebarGroups = [
    'Overview' => [
        [
            'key'   => 'overview',
            'href'  => 'dashboard.php',
            'icon'  => '📊',
            'label' => 'Master Overview',
        ],
    ],
    'Customers & Billing' => [
        [
            'key'   => 'clubs',
            'href'  => 'clubs.php',
            'icon'  => '🏍️',
            'label' => 'Club Customers',
            'badge' => $counts['clubs'] ?? 0,
        ],
        [
            'key'   => 'billing',
            'href'  => 'billing.php',
            'icon'  => '💳',
            'label' => 'Billing & Invoices',
            'badge' => ($counts['pending_orders'] ?? 0) > 0 ? ($counts['pending_orders'] . ' pending') : null,
            'warn'  => ($counts['pending_orders'] ?? 0) > 0,
        ],
    ],
    'Catalog & Marketing' => [
        [
            'key'   => 'catalog',
            'href'  => 'catalog.php',
            'icon'  => '📦',
            'label' => 'Packages & Add-Ons',
            'badge' => $counts['packages'] ?? 0,
        ],
        [
            'key'   => 'marketing',
            'href'  => 'marketing.php',
            'icon'  => '📣',
            'label' => 'Marketing & Coupons',
            'badge' => ($counts['coupons'] ?? 0) + ($counts['campaigns'] ?? 0),
        ],
    ],
    'System & Gateways' => [
        [
            'key'   => 'gateways',
            'href'  => 'gateways.php',
            'icon'  => '🅿️',
            'label' => 'Gateways & Wallets',
        ],
        [
            'key'   => 'settings',
            'href'  => 'settings.php',
            'icon'  => '⚙️',
            'label' => 'Platform, SMTP & Demo',
        ],
        [
            'key'   => 'health',
            'href'  => 'health.php',
            'icon'  => '🩺',
            'label' => 'System Health & DB',
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyRide Admin — <?= htmlspecialchars($pageTitle) ?></title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= @filemtime(__DIR__ . '/../css/admin.css') ?: '1' ?>">
  <?= $extraHeadHtml ?>
  <script>
    (function() {
      const __adminCsrf = <?= json_encode(saas_admin_csrf_token()) ?>;
      window.__adminCsrf = __adminCsrf;
      const __origFetch = window.fetch.bind(window);
      window.fetch = function(input, init) {
        const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
        if (url.indexOf('api.php') !== -1) {
          init = Object.assign({}, init || {});
          const hdrs = new Headers(init.headers || {});
          hdrs.set('X-Admin-CSRF', __adminCsrf);
          init.headers = hdrs;
        }
        return __origFetch(input, init);
      };
    })();
  </script>
</head>
<body>

  <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>

  <!-- Categorized Backoffice Sidebar -->
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
      <span style="color:var(--accent-orange); font-size:1.5rem;">⚡</span>
      <span>EasyRide <span style="background:var(--accent-gradient); -webkit-background-clip:text; -webkit-text-fill-color:transparent;">Clubs</span></span>
    </div>

    <ul class="sidebar-nav">
      <?php foreach ($sidebarGroups as $groupLabel => $items): ?>
        <li class="nav-section-label"><?= htmlspecialchars($groupLabel) ?></li>
        <?php foreach ($items as $item):
          $isActive = ($activeNav === $item['key']);
          $badgeVal = $item['badge'] ?? null;
          $isWarn   = !empty($item['warn']);
        ?>
          <li>
            <a href="<?= htmlspecialchars($item['href']) ?>" class="nav-item <?= $isActive ? 'active' : '' ?>">
              <span class="nav-item-main">
                <span><?= $item['icon'] ?></span>
                <span><?= htmlspecialchars($item['label']) ?></span>
              </span>
              <?php if ($badgeVal !== null && $badgeVal !== ''): ?>
                <span class="nav-badge <?= $isWarn ? 'nav-badge-warn' : '' ?>"><?= htmlspecialchars((string)$badgeVal) ?></span>
              <?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <li class="nav-section-label">Public Storefront</li>
      <li>
        <a href="../index.php" class="nav-item" target="_blank">
          <span class="nav-item-main">
            <span>🌐</span>
            <span>View Public Portal</span>
          </span>
        </a>
      </li>
    </ul>

    <div class="sidebar-footer">
      <div>Engine: High-Availability Vault</div>
      <div style="color:var(--success); margin-top:4px;">● Multi-Club Active</div>
    </div>
  </aside>

  <!-- Main Content Area -->
  <main class="admin-main">
    <header class="admin-topbar">
      <div style="display:flex; align-items:center; gap:12px;">
        <button type="button" class="admin-mobile-toggle" id="adminMobileToggle" aria-label="Toggle Menu">☰</button>
        <div>
          <div class="topbar-title"><?= htmlspecialchars($pageTitle) ?></div>
          <?php if ($pageSubtitle !== ''): ?>
            <div class="topbar-sub"><?= htmlspecialchars($pageSubtitle) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="admin-topbar-actions">
        <button class="btn-admin" id="btnRunDunning" style="background:rgba(245,158,11,0.15); border-color:#f59e0b; color:#fbbf24; font-weight:700; display:inline-flex; align-items:center; gap:6px; white-space:nowrap;">
          <span>⚡</span> Run Dunning Check
        </button>
        <span style="font-size:0.82rem; color:var(--text-muted);">
          <strong style="color:var(--accent-amber);"><?= htmlspecialchars($_SESSION['saas_admin_email'] ?? 'Platform Owner') ?></strong>
        </span>
        <a href="login.php?logout=1" class="btn-admin" style="font-size:0.75rem; padding:5px 10px; white-space:nowrap; text-decoration:none;">Sign Out</a>
      </div>
    </header>

    <?php if (!empty($sectionPills)): ?>
      <nav class="section-pills" aria-label="Section quick jump">
        <?php foreach ($sectionPills as $pill): ?>
          <a href="<?= htmlspecialchars($pill['href']) ?>" class="section-pill">
            <span><?= $pill['icon'] ?? '•' ?></span>
            <span><?= htmlspecialchars($pill['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <div class="admin-container">
