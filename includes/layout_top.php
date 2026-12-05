<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$pharmacy = getPharmacySettings($pdo);
$pendingOrderBadge = (int)$pdo->query("SELECT COUNT(*) FROM online_orders WHERE status IN ('Pending', 'Rx Verification', 'Approved')")->fetchColumn();
$udharCustomerBadge = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE udhar_balance > 0")->fetchColumn();
$userProfileImage = $_SESSION['profile_image'] ?? '';
$userProfileImageExists = $userProfileImage !== '' && is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $userProfileImage));

// Role-aware searchable pages for Header Quick-Jump Search Bar
$quickNavPages = [
    ['title' => 'Dashboard', 'url' => 'index.php', 'icon' => 'fa-chart-pie', 'keywords' => 'home dashboard overview kpi analytics udhar', 'allow' => true],
    ['title' => 'POS / Billing Terminal', 'url' => 'pos.php', 'icon' => 'fa-cash-register', 'keywords' => 'pos billing checkout cash udhar bill invoice sale', 'allow' => (isAdmin() || isPosManager())],
    ['title' => 'Medicine Inventory', 'url' => 'inventory.php', 'icon' => 'fa-pills', 'keywords' => 'inventory stock medicine batch expiry rx cold chain', 'allow' => (isAdmin() || isInventoryManager())],
    ['title' => 'Restock Inventory', 'url' => 'restock.php', 'icon' => 'fa-boxes-stacked', 'keywords' => 'restock add stock batch expiry', 'allow' => canManageInventory()],
    ['title' => 'Sales History & Returns', 'url' => 'sales.php', 'icon' => 'fa-file-invoice-dollar', 'keywords' => 'sales invoices history return refund print', 'allow' => isAdmin()],
    ['title' => 'Online Orders & Rx', 'url' => 'orders.php', 'icon' => 'fa-truck-fast', 'keywords' => 'online orders rx prescription delivery dispatch', 'allow' => isAdmin()],
    ['title' => 'Customers & Udhar Khata', 'url' => 'customers.php', 'icon' => 'fa-users', 'keywords' => 'customers patients udhar khata credit vasooli payment refill', 'allow' => isAdmin()],
    ['title' => 'Suppliers & Purchase PO', 'url' => 'purchases.php', 'icon' => 'fa-truck-ramp-box', 'keywords' => 'suppliers distributors purchase grn return expiry', 'allow' => isAdmin()],
    ['title' => 'Reports, Profit & Closing', 'url' => 'reports.php', 'icon' => 'fa-chart-line', 'keywords' => 'reports profit cogs closing register export', 'allow' => isAdmin()],
    ['title' => 'Backup & Excel Data', 'url' => 'backup.php', 'icon' => 'fa-database', 'keywords' => 'backup restore zip csv excel logs', 'allow' => isAdmin()],
    ['title' => 'User & Access Settings', 'url' => 'settings.php?tab=users', 'icon' => 'fa-gear', 'keywords' => 'settings profile password users roles', 'allow' => true],
    ['title' => 'Pharmacy Branding & Footer', 'url' => 'settings.php?tab=branding', 'icon' => 'fa-store', 'keywords' => 'branding logo pharmacy license tax delivery footer', 'allow' => isAdmin()],
    ['title' => 'Online Storefront (Public)', 'url' => 'store.php', 'icon' => 'fa-bag-shopping', 'keywords' => 'store ecommerce public shop', 'allow' => isAdmin(), 'external' => true],
];
$quickNavPages = array_values(array_filter($quickNavPages, static fn($p) => !empty($p['allow'])));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle ?? 'Dashboard') ?> | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css" />
  <script src="assets/js/sweetalert2.all.min.js"></script>
  <script src="assets/js/chart.umd.min.js"></script>
  <script src="assets/js/theme.js"></script>
  <style>
    :root {
      color-scheme: light;
      --pharmacy-primary: #4f46e5;
      --pharmacy-primary-container: #4338ca;
      --pharmacy-accent: #06b6d4;
      --pharmacy-background: #eef2f9;
      --pharmacy-surface: #ffffff;
      --pharmacy-on-surface: #0f172a;
      --pharmacy-outline: #cbd5e1;
    }
    body.bg-slate-50 {
      font-family: 'Instrument Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
      background: radial-gradient(circle at top right, #e0e7ff 0%, #eef2f9 45%, #f0fdfa 100%);
      color: var(--pharmacy-on-surface);
    }
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-thumb { background: #94a3b8; border-radius: 999px; }
    ::-webkit-scrollbar-thumb:hover { background: var(--pharmacy-primary); }

    @keyframes fadeUp { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes scaleIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
    @keyframes softFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-3px); } }
    .animate-fade-up { opacity: 0; animation: fadeUp 0.5s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .animate-scale-in { opacity: 0; animation: scaleIn 0.32s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .delay-1 { animation-delay: 0.06s; } .delay-2 { animation-delay: 0.12s; }
    .delay-3 { animation-delay: 0.18s; } .delay-4 { animation-delay: 0.24s; }

    /* Distinct Dark Indigo-Midnight Sidebar */
    #sidebar {
      background: linear-gradient(180deg, #0f172a 0%, #1e1b4b 58%, #0f172a 100%);
      color: #f8fafc;
      border-right: 1.5px solid rgba(99, 102, 241, 0.35);
      box-shadow: 6px 0 28px rgba(15, 23, 42, 0.24);
      transition: transform 280ms cubic-bezier(0.2, 0, 0, 1);
    }
    #workspaceContent { transition: margin-left 280ms cubic-bezier(0.2, 0, 0, 1); }
    body.sidebar-collapsed #sidebar { transform: translateX(-100%); }
    body.sidebar-open #sidebar { transform: translateX(0); }
    body.sidebar-collapsed #workspaceContent { margin-left: 0; }
    .sidebar-toggle {
      position: fixed; top: 72px; left: 240px; z-index: 50;
      display: inline-flex; align-items: center; justify-content: center;
      width: 38px; height: 38px; border: 1.5px solid rgba(255,255,255,0.4);
      border-radius: 9999px; color: #fff;
      background: linear-gradient(135deg, #06b6d4, #4f46e5);
      box-shadow: 0 6px 18px rgba(6, 182, 212, 0.35);
      transition: left 280ms cubic-bezier(0.2, 0, 0, 1), transform 180ms ease-out, box-shadow 180ms ease-out;
    }
    .sidebar-toggle-brand { position: relative; top: auto; left: auto; width: 34px; height: 34px; flex: 0 0 auto; }
    .sidebar-reopen { display: none; }
    body.sidebar-collapsed .sidebar-reopen { display: inline-flex; top: 68px; left: 10px; }
    .sidebar-toggle:hover { transform: scale(1.1); box-shadow: 0 10px 22px rgba(79, 70, 229, 0.45); }
    .sidebar-toggle:active { transform: scale(0.94); }
    .sidebar-toggle i { transition: transform 280ms cubic-bezier(0.2, 0, 0, 1); }
    body.sidebar-collapsed .sidebar-toggle { left: 10px; }
    body.sidebar-collapsed .sidebar-toggle i { transform: rotate(180deg); }

    #sidebar nav { min-height: 0; overflow-y: auto; overscroll-behavior: contain; scrollbar-gutter: stable; }
    #sidebar .text-white { color: #f8fafc; }
    #sidebar .text-slate-300 { color: #cbd5e1; }
    #sidebar [class*="text-emerald-300"] { color: #67e8f9; }
    #sidebar [class*="from-emerald-400"] { background-image: linear-gradient(135deg, #06b6d4, #6366f1); color: #fff; border: 1.5px solid rgba(255,255,255,0.28); }
    #sidebar nav a {
      border-radius: 12px;
      border: 1px solid transparent;
      transition: transform 180ms ease, background-color 180ms ease, border-color 180ms ease, box-shadow 180ms ease, color 180ms ease;
    }
    #sidebar nav a[class*="from-emerald-"] {
      background: linear-gradient(90deg, #06b6d4 0%, #4f46e5 100%);
      color: #ffffff;
      border-color: rgba(255, 255, 255, 0.35);
      box-shadow: 0 8px 20px -4px rgba(6, 182, 212, 0.45);
    }
    #sidebar nav a[class*="text-slate-300"]:hover,
    #sidebar nav a[class*="text-slate-500"]:hover {
      background: rgba(255, 255, 255, 0.11);
      border-color: rgba(103, 232, 249, 0.35);
      color: #ffffff;
      transform: translateX(4px);
    }

    /* Sticky Top Header + Quick Page Search */
    header.no-print {
      min-height: 62px; padding: 8px 20px;
      background: rgba(255, 255, 255, 0.92);
      border-bottom: 1.5px solid #cbd5e1;
      box-shadow: 0 4px 18px -6px rgba(15, 23, 42, 0.1);
      backdrop-filter: blur(10px);
    }
    header h2 { font-family: 'Wix Madefor Display', 'Segoe UI', sans-serif; color: #1e1b4b; }
    .account-name { display: inline; max-width: 52px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 10px; }

    .quick-search-wrap { position: relative; width: 100%; max-width: 340px; }
    #quickPageSearch {
      width: 100%; background: #f8fafc; border: 1.5px solid #94a3b8; border-radius: 12px;
      padding: 7px 62px 7px 34px; font-size: 12.5px; font-weight: 500; color: #0f172a;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
      transition: border-color 180ms ease, box-shadow 180ms ease, background-color 180ms ease;
    }
    #quickPageSearch:focus {
      outline: none; background: #ffffff; border-color: #4f46e5;
      box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.16), 0 6px 16px rgba(15, 23, 42, 0.1);
    }
    #quickPageResults {
      position: absolute; top: calc(100% + 6px); left: 0; right: 0; z-index: 60;
      background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 14px;
      box-shadow: 0 18px 36px -8px rgba(15, 23, 42, 0.22);
      max-height: 320px; overflow-y: auto; padding: 6px;
    }
    .quick-result-item {
      display: flex; align-items: center; gap: 10px; padding: 9px 11px; border-radius: 10px;
      font-size: 12.5px; font-weight: 600; color: #1e293b; cursor: pointer;
      border: 1px solid transparent; transition: background-color 140ms ease, transform 140ms ease;
    }
    .quick-result-item:hover, .quick-result-item.is-active {
      background: #eef2ff; color: #4338ca; border-color: #a5b4fc; transform: translateX(3px);
    }

    /* Strokes, Shadows, Multi-Color Cards & Smooth Hover Effects */
    main h1, main h2, main h3 { font-family: 'Wix Madefor Display', 'Segoe UI', sans-serif; }
    main .counter, main td:last-child { font-variant-numeric: tabular-nums; }
    main[class] { padding-bottom: 28px; }

    main [class*="rounded-2xl"][class*="bg-white"],
    main [class*="rounded-3xl"][class*="bg-white"] {
      border-radius: 16px;
      border: 1.5px solid #cbd5e1;
      box-shadow: 0 10px 26px -8px rgba(15, 23, 42, 0.11), 0 2px 6px rgba(15, 23, 42, 0.05);
      transition: transform 230ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 230ms ease, border-color 230ms ease;
    }
    main [class*="rounded-2xl"][class*="bg-white"]:hover,
    main [class*="rounded-3xl"][class*="bg-white"]:hover {
      box-shadow: 0 18px 36px -10px rgba(30, 27, 75, 0.16), 0 4px 10px rgba(15, 23, 42, 0.06);
      border-color: #94a3b8;
    }
    main [class*="from-emerald-900"] {
      background: linear-gradient(135deg, #1e1b4b 0%, #4338ca 52%, #0891b2 100%);
      border: 1.5px solid rgba(165, 180, 252, 0.45);
      box-shadow: 0 16px 34px -10px rgba(67, 56, 202, 0.4);
    }

    /* Multi-color tinted boxes with crisp strokes & hover lift */
    .box-blue   { background: linear-gradient(145deg, #ffffff 0%, #eff6ff 100%) !important; border: 1.5px solid #60a5fa !important; box-shadow: 0 10px 24px -8px rgba(37, 99, 235, 0.22) !important; }
    .box-rose   { background: linear-gradient(145deg, #ffffff 0%, #fff1f2 100%) !important; border: 1.5px solid #fb7185 !important; box-shadow: 0 10px 24px -8px rgba(225, 29, 72, 0.22) !important; }
    .box-purple { background: linear-gradient(145deg, #ffffff 0%, #f5f3ff 100%) !important; border: 1.5px solid #a78bfa !important; box-shadow: 0 10px 24px -8px rgba(124, 58, 237, 0.22) !important; }
    .box-amber  { background: linear-gradient(145deg, #ffffff 0%, #fffbeb 100%) !important; border: 1.5px solid #fbbf24 !important; box-shadow: 0 10px 24px -8px rgba(217, 119, 6, 0.22) !important; }
    .box-cyan   { background: linear-gradient(145deg, #ffffff 0%, #ecfeff 100%) !important; border: 1.5px solid #22d3ee !important; box-shadow: 0 10px 24px -8px rgba(8, 145, 178, 0.22) !important; }
    .box-emerald{ background: linear-gradient(145deg, #ffffff 0%, #ecfdf5 100%) !important; border: 1.5px solid #34d399 !important; box-shadow: 0 10px 24px -8px rgba(5, 150, 105, 0.22) !important; }
    .box-indigo { background: linear-gradient(145deg, #ffffff 0%, #eef2ff 100%) !important; border: 1.5px solid #818cf8 !important; box-shadow: 0 10px 24px -8px rgba(79, 70, 229, 0.22) !important; }
    .box-hover:hover { transform: translateY(-4px) !important; box-shadow: 0 18px 34px -8px rgba(15, 23, 42, 0.22) !important; }

    /* Buttons & Inputs with stroke + shadow + hover animation */
    button, input, select, textarea { font: inherit; }
    input, select, textarea {
      border-radius: 12px;
      border-width: 1.5px;
      transition: border-color 160ms ease, box-shadow 160ms ease;
    }
    main button, main a[class*="rounded-xl"], main a[class*="rounded-2xl"], header button {
      border-width: 1.5px;
      box-shadow: 0 4px 12px -3px rgba(15, 23, 42, 0.14);
      transition: transform 170ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 170ms ease, background-color 170ms ease, border-color 170ms ease;
    }
    main button:hover, main a[class*="rounded-xl"]:hover, main a[class*="rounded-2xl"]:hover, header button:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 20px -5px rgba(15, 23, 42, 0.22);
    }
    main button:active, main a[class*="rounded-xl"]:active { transform: scale(0.97); }

    button[class~="bg-emerald-500"], a[class~="bg-emerald-500"],
    button[class~="bg-emerald-600"], a[class~="bg-emerald-600"],
    button[class~="bg-emerald-700"], a[class~="bg-emerald-700"] {
      background: linear-gradient(135deg, #4f46e5, #0891b2);
      border-color: #3730a3;
      color: #fff;
    }
    button[class~="hover:bg-emerald-500"]:hover, a[class~="hover:bg-emerald-500"]:hover,
    button[class~="hover:bg-emerald-600"]:hover, a[class~="hover:bg-emerald-600"]:hover,
    button[class~="hover:bg-emerald-700"]:hover, a[class~="hover:bg-emerald-700"]:hover {
      background: linear-gradient(135deg, #4338ca, #0e7490);
      color: #fff;
    }
    button[class~="from-emerald-600"], a[class~="from-emerald-600"] {
      background-image: linear-gradient(135deg, #4f46e5, #06b6d4);
      border-color: #3730a3;
      color: #fff;
    }
    button[class~="from-emerald-600"]:hover, a[class~="from-emerald-600"]:hover {
      background-image: linear-gradient(135deg, #4338ca, #0891b2);
    }
    tbody tr { transition: background-color 150ms ease, transform 150ms ease; }
    tbody tr:hover { background-color: #f8fafc; }

    /* Clean Minimal Centered Footer (Image 2 style) */
    .app-footer {
      background: rgba(255, 255, 255, 0.9);
      color: #64748b;
      border-top: 1.5px solid #cbd5e1;
    }
    .app-footer a, .app-footer button { transition: color 160ms ease; }
    .app-footer a:hover, .app-footer button:hover { color: #0f766e; }

    .mobile-navigation { display: none; }
    .mobile-navigation a { color: #334155; }
    .mobile-navigation a.is-current { color: #4f46e5; background: #eef2ff; border: 1px solid #c7d2fe; }
    .mobile-navigation a:active { background: #e0e7ff; }
    .mobile-navigation .mobile-more-button { color: #334155; }
    .mobile-navigation .mobile-more-button.is-current { color: #4f46e5; background: #eef2ff; }
    .mobile-more-wrap { position: relative; }
    .mobile-more-menu {
      position: absolute; right: 0; bottom: calc(100% + 10px); z-index: 36;
      width: min(280px, calc(100vw - 24px)); max-height: min(65vh, 480px);
      overflow-y: auto; padding: 8px; border: 1.5px solid #94a3b8;
      border-radius: 16px; background: var(--pharmacy-surface);
      box-shadow: 0 14px 32px rgba(15, 23, 42, 0.22);
      transform-origin: bottom right;
    }
    .mobile-more-menu.is-open { animation: moreMenuRise 180ms cubic-bezier(0.2, 0, 0, 1); }
    .mobile-more-menu a { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 10px; color: var(--pharmacy-on-surface); font-size: 13px; font-weight: 600; }
    .mobile-more-menu a:hover, .mobile-more-menu a.is-current { background: #eef2ff; color: #4338ca; }
    @keyframes moreMenuRise { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: translateY(0) scale(1); } }
    @media (max-width: 767px) {
      .sidebar-reopen { top: 68px; }
      main[class] { padding: 16px 16px 24px; }
      .app-footer { padding-bottom: 88px; }
      .quick-search-wrap { max-width: 100%; }
      .mobile-navigation {
        position: fixed; inset: auto 0 0; z-index: 35; display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr)); height: 68px;
        padding: 6px 8px max(6px, env(safe-area-inset-bottom));
        background: var(--pharmacy-surface); border-top: 1.5px solid #cbd5e1;
      }
      .mobile-navigation a, .mobile-navigation .mobile-more-button {
        width: 100%; height: 100%; display: flex; flex-direction: column;
        align-items: center; justify-content: center; gap: 4px;
        min-width: 0; border-radius: 12px; font-size: 10px; font-weight: 600;
      }
      .mobile-navigation i { font-size: 17px; }
      main [class~="p-6"], main [class~="md:p-6"] { padding: 16px; }
      main [class~="gap-6"] { gap: 12px; }
      main [class~="gap-5"] { gap: 12px; }
      main [class*="rounded-3xl"] { border-radius: 16px; }
      header #liveClock { padding: 6px 9px; font-size: 10px; }
    }
    @media (min-width: 640px) { .account-name { max-width: 96px; font-size: 12px; } }
    @media print { .no-print { display: none !important; } body { background: white !important; } }
  </style>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/../assets/css/theme.css') ?>" />
</head>
<body class="bg-slate-50 text-slate-800 antialiased">

<div class="flex min-h-screen">
  <button type="button" id="sidebarReopen" class="sidebar-toggle sidebar-reopen no-print" aria-controls="sidebar" aria-expanded="false" aria-label="Expand sidebar" title="Expand sidebar">
    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
  </button>
  <aside id="sidebar" class="no-print fixed inset-y-0 left-0 z-40 w-64 text-white transform -translate-x-full md:translate-x-0 transition-transform duration-300 flex flex-col">
    <div class="flex flex-col flex-1 min-h-0">
      <div class="p-5 flex items-center gap-2 border-b border-white/10 shrink-0">
        <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
          <img src="<?= e($pharmacy['logo_path']) ?>" alt="Logo" class="w-11 h-11 rounded-2xl object-cover bg-white p-0.5 shadow-lg shrink-0 border border-white/30">
        <?php else: ?>
          <div class="w-11 h-11 bg-gradient-to-tr from-emerald-400 to-teal-300 rounded-2xl flex items-center justify-center text-white shadow-lg shrink-0">
            <i class="fa-solid fa-kit-medical text-xl"></i>
          </div>
        <?php endif; ?>
        <div class="overflow-hidden min-w-0 flex-1">
          <h1 class="font-extrabold text-base tracking-tight truncate leading-tight"><?= e($pharmacy['pharmacy_name']) ?></h1>
          <span class="text-[10px] text-emerald-300 uppercase tracking-widest font-semibold block truncate"><?= e($_SESSION['role'] ?? '') ?></span>
        </div>
        <button type="button" id="sidebarToggle" class="sidebar-toggle sidebar-toggle-brand no-print" aria-controls="sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
          <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
        </button>
      </div>

      <nav class="p-4 space-y-1.5 flex-1">
        <a href="index.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'index.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-chart-pie w-5 text-center"></i> Dashboard
        </a>

        <?php if (isAdmin() || isPosManager()): ?>
        <a href="pos.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'pos.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-cash-register w-5 text-center"></i> POS / Billing
        </a>
        <?php endif; ?>

        <?php if (isAdmin() || isInventoryManager()): ?>
        <div class="space-y-1">
          <a href="inventory.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'inventory.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
            <i class="fa-solid fa-pills w-5 text-center"></i> Inventory
          </a>
          <a href="restock.php" class="ml-7 flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold transition-all <?= $currentPage === 'restock.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-white font-bold shadow' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
            <i class="fa-solid fa-boxes-stacked w-4 text-center"></i> Restock Inventory
          </a>
        </div>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
        <a href="sales.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'sales.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-file-invoice-dollar w-5 text-center"></i> Sales History
        </a>

        <a href="orders.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'orders.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-truck-fast w-5 text-center"></i> Online Orders
          <?php if ($pendingOrderBadge > 0): ?><span class="ml-auto text-[10px] bg-rose-500 text-white px-2 py-0.5 rounded-full font-bold"><?= $pendingOrderBadge ?></span><?php endif; ?>
        </a>

        <a href="customers.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'customers.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-users w-5 text-center"></i> Customers &amp; Udhar
          <?php if ($udharCustomerBadge > 0): ?><span class="ml-auto text-[10px] bg-amber-400 text-slate-950 px-2 py-0.5 rounded-full font-extrabold"><?= $udharCustomerBadge ?></span><?php endif; ?>
        </a>

        <a href="purchases.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'purchases.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-truck-ramp-box w-5 text-center"></i> Suppliers &amp; PO
        </a>
        <a href="reports.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'reports.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-chart-line w-5 text-center"></i> Reports &amp; Profit
        </a>
        <a href="backup.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'backup.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-database w-5 text-center"></i> Backup &amp; Excel
        </a>
        <a href="settings.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'settings.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-gear w-5 text-center"></i> Settings
        </a>
        <a href="store.php" target="_blank" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all text-slate-300 hover:bg-white/10 hover:text-white">
          <i class="fa-solid fa-store w-5 text-center"></i> Online Store <i class="fa-solid fa-arrow-up-right-from-square text-[10px] ml-auto"></i>
        </a>
        <?php endif; ?>
      </nav>
    </div>
  </aside>

  <div id="workspaceContent" class="flex-1 md:ml-64 flex flex-col min-w-0 min-h-screen">
    <header class="no-print sticky top-0 z-30 flex flex-wrap justify-between items-center gap-3">
      <div class="flex flex-wrap items-center gap-3 min-w-0 flex-1">
        <h2 class="min-w-0 truncate text-lg sm:text-xl font-extrabold tracking-tight"><?= e($pageTitle ?? 'Dashboard') ?></h2>
        <div class="quick-search-wrap" role="search">
          <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs pointer-events-none"></i>
          <input type="text" id="quickPageSearch" autocomplete="off" placeholder="Quick jump to page (POS, Udhar, Stock...)" aria-label="Search and navigate to page">
          <span class="hidden sm:inline-block absolute right-2.5 top-1.5 text-[10px] font-mono font-bold px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-600 pointer-events-none">Ctrl+K</span>
          <div id="quickPageResults" class="hidden" role="listbox"></div>
        </div>
      </div>
      <div class="flex items-center gap-2 sm:gap-3 text-xs font-semibold shrink-0">
        <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
          <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
          <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
        </button>
        <span class="hidden sm:inline-flex items-center gap-2 bg-emerald-50 text-emerald-700 border border-emerald-300 px-3 py-1.5 rounded-full shadow-sm"><span class="w-2 h-2 bg-emerald-500 rounded-full animate-ping"></span> Online</span>
        <span id="liveClock" class="bg-slate-100 text-slate-700 border border-slate-300 px-3 py-1.5 rounded-full font-mono shadow-sm"></span>
        <div class="relative">
          <button type="button" id="userMenuButton" aria-controls="userMenu" aria-expanded="false" aria-label="Account options for <?= e($_SESSION['user_name'] ?? 'User') ?>" class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-2 py-1.5 hover:bg-slate-50 transition">
            <?php if ($userProfileImageExists): ?>
              <img src="<?= e($userProfileImage) ?>" alt="" class="w-8 h-8 rounded-full object-cover">
            <?php else: ?>
              <span class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-extrabold">
                <?= e(strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1))) ?>
              </span>
            <?php endif; ?>
            <span class="account-name font-semibold text-slate-700"><?= e($_SESSION['user_name'] ?? 'User') ?></span>
            <i class="fa-solid fa-chevron-down text-[10px] text-slate-500 transition-transform" id="userMenuIcon" aria-hidden="true"></i>
          </button>
          <div id="userMenu" class="hidden absolute top-full right-0 z-50 mt-2 w-52 rounded-xl border border-slate-300 bg-white p-2 text-slate-700 shadow-xl">
            <a href="settings.php?tab=users" class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold hover:bg-indigo-50 hover:text-indigo-800 transition">
              <i class="fa-solid fa-user w-4 text-center"></i> User Profile
            </a>
            <a href="logout.php" class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50 transition">
              <i class="fa-solid fa-right-from-bracket w-4 text-center"></i> Logout
            </a>
          </div>
        </div>
      </div>
    </header>
    <script>window.ZA_QUICK_PAGES = <?= json_encode($quickNavPages, JSON_UNESCAPED_SLASHES) ?>;</script>
    <main class="p-4 md:p-6 lg:p-8 flex-1">
