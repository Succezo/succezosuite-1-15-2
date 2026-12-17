<?php
// Shared admin chrome; each view renders inside main.
require_once __DIR__ . '/../includes/authorization.php';
Branding::useOwner((string)($user['id'] ?? current_user()['id'] ?? 'global'));
$siteName = $siteName ?? get_setting('site_name', 'SuccezoSuite');
$currentView = $currentView ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';
$csrfToken = $csrfToken ?? csrf_token();
$_SESSION['csrf'] = $csrfToken;

// ── Buffer A: captures chrome header + body chrome + view content ──────────────
$GLOBALS['bookme_layout_open'] = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e($csrfToken) ?>">
<link rel="icon" href="/assets/succezo-logo.png">
<script src="/js/request.js"></script>
<title><?= htmlspecialchars($pageTitle) ?> - <?= htmlspecialchars($siteName) ?></title>
<link rel="stylesheet" href="/css/app.css?v=20261019">
<link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">

<style>body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif}::-webkit-scrollbar{width:6px}::-webkit-scrollbar-track{background:#f1f5f9}::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:3px}.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(4px)}</style>
<link rel="stylesheet" href="/css/accessibility.css">
<link rel="stylesheet" href="/css/bookme-3d.css?v=3.0">
<link rel="stylesheet" href="/css/bookme-v4.css?v=4.0">
    <link rel="stylesheet" href="/css/bookme-v5.css?v=5.0">
    <link rel="stylesheet" href="/css/bookme-v6.css?v=6.0">
<link rel="manifest" href="/manifest.webmanifest">
</head>
<body class="bookme-admin bg-gray-50 min-h-screen">
<?php
// ── Buffer B: captures chrome body up to <main> ───────────────────────────────

?>
<div class="bookme-shell flex h-screen overflow-hidden">
  <?php
  $navItems = [
    'dashboard' => ['icon' => 'fa-home', 'label' => 'Dashboard', 'url' => '/admin.php'],
  ];
  $navGroups = [
    'Overview' => [
      ['view'=>'dashboard','icon'=>'fa-table-cells-large','label'=>'Dashboard','url'=>'/admin.php'],
      ['view'=>'business360','icon'=>'fa-chart-pie','label'=>'Business 360','url'=>'/admin.php?view=business360'],
    ],
    'Business' => [
      ['view'=>'bookings','icon'=>'fa-calendar-check','label'=>'Bookings','url'=>'/admin.php?view=bookings'],
      ['view'=>'booking_fields','icon'=>'fa-list-check','label'=>'Booking Questions','url'=>'/admin.php?view=booking_fields'],
      ['view'=>'pos','icon'=>'fa-cash-register','label'=>'POS','url'=>'/pos/index.php'],
      ['view'=>'shop','icon'=>'fa-store','label'=>'Shop','url'=>'/admin.php?view=shop'],
      ['view'=>'customers','icon'=>'fa-users','label'=>'Customers','url'=>'/admin.php?view=customers'],
      ['view'=>'inventory','icon'=>'fa-boxes','label'=>'Inventory','url'=>'/admin.php?view=inventory'],
    ],
    'Operations' => [
      ['view'=>'branches','icon'=>'fa-building','label'=>'Branches & Warehouses','url'=>'/admin.php?view=branches'],
      ['view'=>'accounting','icon'=>'fa-book','label'=>'Accounting','url'=>'/admin.php?view=accounting'],
      ['view'=>'payroll','icon'=>'fa-money-check-dollar','label'=>'Payroll','url'=>'/admin.php?view=payroll'],
      ['view'=>'pipeline','icon'=>'fa-diagram-project','label'=>'Pipeline & Approvals','url'=>'/admin.php?view=pipeline'],
      ['view'=>'subscriptions','icon'=>'fa-repeat','label'=>'Subscriptions & Procurement','url'=>'/admin.php?view=subscriptions'],
    ],
    'Finance' => [
      ['view'=>'finance','icon'=>'fa-coins','label'=>'Finance','url'=>'/admin.php?view=finance'],
      ['view'=>'billing','icon'=>'fa-file-invoice','label'=>'Billing','url'=>'/admin.php?view=billing'],
      ['view'=>'payments','icon'=>'fa-credit-card','label'=>'Payments','url'=>'/admin.php?view=payments'],
      ['view'=>'shipments','icon'=>'fa-truck','label'=>'Shipments','url'=>'/admin.php?view=shipments'],
    ],
    'Team & HR' => [
      ['view'=>'team','icon'=>'fa-users-gear','label'=>'Team','url'=>'/admin.php?view=team'],
      ['view'=>'roles','icon'=>'fa-user-shield','label'=>'Roles','url'=>'/admin.php?view=roles'],
    ],
    'Communication' => [
      ['view'=>'chat_wizard','icon'=>'fa-comments','label'=>'Chat','url'=>'/admin.php?view=chat_wizard'],
      ['view'=>'whatsapp','icon'=>'fa-whatsapp','label'=>'WhatsApp','url'=>'/admin.php?view=whatsapp'],
      ['view'=>'meetings','icon'=>'fa-video','label'=>'Meetings','url'=>'/admin.php?view=meetings'],
    ],
    'Marketing' => [
      ['view'=>'marketing','icon'=>'fa-bullhorn','label'=>'Marketing','url'=>'/admin.php?view=marketing'],
      ['view'=>'growth','icon'=>'fa-rocket','label'=>'Growth Hub','url'=>'/admin.php?view=growth'],
      ['view'=>'landing_builder','icon'=>'fa-palette','label'=>'Landing Pages','url'=>'/admin.php?view=landing_builder','url'=>'/admin.php?view=landing_builder'],
      ['view'=>'industry_templates','icon'=>'fa-swatchbook','label'=>'Themes','url'=>'/admin.php?view=industry_templates'],
      ['view'=>'form_builder','icon'=>'fa-wpforms','label'=>'Forms','url'=>'/admin.php?view=form_builder'],
      ['view'=>'media','icon'=>'fa-image','label'=>'Media','url'=>'/admin.php?view=media'],
      ['view'=>'integrations','icon'=>'fa-plug','label'=>'Integrations','url'=>'/admin.php?view=integrations'],
      ['view'=>'integrations_plus','icon'=>'fa-plug-circle-bolt','label'=>'Integration Hub','url'=>'/admin.php?view=integrations_plus'],
    ],
    'Resources' => [
      ['view'=>'resources','icon'=>'fa-building','label'=>'Resources','url'=>'/admin.php?view=resources'],
      ['view'=>'tools','icon'=>'fa-toolbox','label'=>'Tools','url'=>'/admin.php?view=tools'],
    ],
    'System' => [
      ['view'=>'reports','icon'=>'fa-chart-bar','label'=>'Reports','url'=>'/admin.php?view=reports'],
      ['view'=>'notifications','icon'=>'fa-bell','label'=>'Notifications','url'=>'/admin.php?view=notifications'],
      ['view'=>'industry_templates','icon'=>'fa-puzzle-piece','label'=>'Templates','url'=>'/admin.php?view=industry_templates'],
      ['view'=>'google','icon'=>'fab fa-google','label'=>'Google','url'=>'/admin.php?view=google'],
      ['view'=>'microsoft','icon'=>'fab fa-microsoft','label'=>'MS 365','url'=>'/admin.php?view=microsoft'],
      ['view'=>'settings','icon'=>'fa-cog','label'=>'Settings','url'=>'/admin.php?view=settings'],
      ['view'=>'security','icon'=>'fa-shield-halved','label'=>'Security','url'=>'/admin.php?view=security'],
      ['view'=>'audit','icon'=>'fa-clipboard-list','label'=>'Audit Log','url'=>'/admin.php?view=audit'],
      ['view'=>'backup','icon'=>'fa-database','label'=>'Backup','url'=>'/admin.php?view=backup'],
      ['view'=>'experience','icon'=>'fa-wand-magic-sparkles','label'=>'Experience Studio','url'=>'/admin.php?view=experience'],
    ],
  ];
  $currentNav = $currentView;
  foreach ($navGroups as $navigationGroupKey=>$navigationGroupItems) {
      $navGroups[$navigationGroupKey] = array_values(array_filter($navigationGroupItems,static fn($navigationItem)=>account_can_access($user ?? [],$navigationItem['view'])));
      if (!$navGroups[$navigationGroupKey]) unset($navGroups[$navigationGroupKey]);
  }
  ?>
  <aside id="admin-navigation" aria-label="Workspace navigation" class="workspace-sidebar hidden md:flex w-56 bg-white border-r border-gray-200 flex-shrink-0 flex flex-col">
    <div class="px-4 py-4 border-b border-gray-200">
      <a href="/admin.php" class="flex items-center gap-2">
        <div class="workspace-mark flex items-center justify-center"><i class="fas fa-bolt text-white text-sm" aria-hidden="true"></i></div>
        <?= Branding::logo() ?><div><span class="font-bold text-gray-800 text-sm leading-none"><?= htmlspecialchars($siteName) ?></span><p class="text-xs text-gray-400">Business workspace</p></div>
      </a>
    </div>
    <nav class="flex-1 overflow-y-auto py-1">
      <?php foreach ($navGroups as $navGroup => $navItems): ?>
        <div class="px-3 py-2">
          <div class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-1 px-1"><?= htmlspecialchars($navGroup) ?></div>
          <?php foreach ($navItems as $navItem): ?>
          <a href="<?= $navItem['url'] ?>" <?= $currentNav === $navItem['view'] ? 'aria-current="page"' : '' ?> class="flex items-center gap-3 px-3 py-1.5 text-sm rounded-lg mb-0.5 <?= $currentNav === $navItem['view'] ? 'bg-brand-50 text-brand-700 font-medium' : 'text-gray-600 hover:bg-gray-50' ?>"><i class="fas <?= $navItem['icon'] ?> w-4 text-xs" aria-hidden="true"></i> <?= $navItem['label'] ?></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="p-3 border-t border-gray-200">
      <div class="workspace-user"><span class="workspace-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'] ?? 'A',0,1))) ?></span><div><p class="workspace-user-name"><?= e($user['name'] ?? '') ?></p><p class="workspace-user-role"><?= ($user['role'] ?? '')==='super_admin' ? 'Platform administrator' : 'Business account' ?></p></div></div>
      <form method="post" action="/logout.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button type="submit" class="text-xs text-red-600 hover:text-red-700"><i class="fas fa-sign-out-alt mr-1"></i> Logout</button>
      </form>
    </div>
  </aside>
  <div class="flex-1 overflow-y-auto">
    <header class="workspace-topbar bg-white border-b border-gray-200 px-6 py-3 flex items-center justify-between">
      <button type="button" aria-controls="admin-navigation" aria-expanded="false" aria-label="Open navigation menu" class="bmu-mobile-menu md:hidden border rounded px-3 py-2 min-h-[44px]">☰ Menu</button>
      <button type="button" class="bmu-sidebar-toggle hidden md:inline-block" aria-label="Collapse or expand navigation" title="Collapse sidebar">☰</button>
      <div class="flex-1"><p class="workspace-breadcrumb">Workspace</p><h2 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($pageTitle) ?></h2></div>
      <?= appearance_controls() ?>
      <div class="flex items-center gap-2 text-sm text-gray-500">
        <span id="topbarClock" class="workspace-time"></span>
      </div>
    </header>
    <main class="p-6">

