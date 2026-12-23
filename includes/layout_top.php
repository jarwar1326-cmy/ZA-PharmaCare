<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$pharmacy = getPharmacySettings($pdo);
$isAjaxRequest = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
$ajaxLayoutBufferLevel = null;
if ($isAjaxRequest) {
    ob_start();
    $ajaxLayoutBufferLevel = ob_get_level();
}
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
    ['title' => 'Low / New Stock Alerts', 'url' => 'low_stock.php', 'icon' => 'fa-bell', 'keywords' => 'low stock expiry near expiry new medicine order discard supplier', 'allow' => (isAdmin() || isInventoryManager())],
    ['title' => 'Customers & Udhar Khata', 'url' => 'customers.php', 'icon' => 'fa-users', 'keywords' => 'customers patients udhar khata credit vasooli payment refill', 'allow' => isAdmin()],
    ['title' => 'Manufacturer Management', 'url' => 'manufacturers.php', 'icon' => 'fa-industry', 'keywords' => 'manufacturer company contact products license pharmaceutical', 'allow' => canManageInventory()],
    ['title' => 'Suppliers & Purchase PO', 'url' => 'purchases.php', 'icon' => 'fa-truck-ramp-box', 'keywords' => 'suppliers distributors purchase grn return expiry', 'allow' => isAdmin()],
    ['title' => 'Reports, Profit & Closing', 'url' => 'reports.php', 'icon' => 'fa-chart-line', 'keywords' => 'reports profit cogs closing register export', 'allow' => isAdmin()],
    ['title' => 'Backup & Excel Data', 'url' => 'backup.php', 'icon' => 'fa-database', 'keywords' => 'backup restore zip csv excel logs', 'allow' => isAdmin()],
    ['title' => 'User & Access Settings', 'url' => 'settings.php?tab=users', 'icon' => 'fa-gear', 'keywords' => 'settings profile password users roles', 'allow' => true],
    ['title' => 'Privacy Policy', 'url' => 'privacy.php', 'icon' => 'fa-user-shield', 'keywords' => 'privacy policy data security protection', 'allow' => true],
    ['title' => 'Developer Profile', 'url' => 'developer.php', 'icon' => 'fa-code', 'keywords' => 'developer profile about ZA Software Solutions Zohaib Aslam', 'allow' => true],
    ['title' => 'Pharmacy Branding & Footer', 'url' => 'settings.php?tab=branding', 'icon' => 'fa-store', 'keywords' => 'branding logo pharmacy license tax footer', 'allow' => isAdmin()],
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
  <script>window.Swal = window.Swal.mixin({ showCloseButton: true, allowEscapeKey: true });</script>
  <script src="assets/js/chart.umd.min.js"></script>
  <script src="assets/js/theme.js"></script>
  <style>
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-thumb { background: #94a3b8; border-radius: 999px; }
    ::-webkit-scrollbar-thumb:hover { background: #4f46e5; }

    @keyframes fadeUp { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes scaleIn { from { opacity: 0; transform: scale(0.96); } to { opacity: 1; transform: scale(1); } }
    .animate-fade-up { opacity: 0; animation: fadeUp 220ms cubic-bezier(0.2, 0, 0, 1) forwards; }
    .animate-scale-in { opacity: 0; animation: scaleIn 220ms cubic-bezier(0.2, 0, 0, 1) forwards; }
    .delay-1 { animation-delay: 0.04s; } .delay-2 { animation-delay: 0.08s; }
    .delay-3 { animation-delay: 0.12s; } .delay-4 { animation-delay: 0.16s; }

    /* Deep Midnight Indigo Sidebar (#1E1B4B) */
    #sidebar {
      width: 260px;
      background: #1e1b4b;
      color: #f8fafc;
      border-right: 1px solid #3730a3;
      transition: width 220ms cubic-bezier(0.2, 0, 0, 1), transform 220ms cubic-bezier(0.2, 0, 0, 1);
    }
    #workspaceContent {
      transition: margin-left 220ms cubic-bezier(0.2, 0, 0, 1);
    }
    body.sidebar-collapsed #sidebar { transform: translateX(-100%); }
    body.sidebar-open #sidebar { transform: translateX(0); }
    body.sidebar-collapsed #workspaceContent { margin-left: 0; }
    .sidebar-toggle {
      position: fixed; top: 15px; left: 214px; z-index: 50;
      display: inline-flex; align-items: center; justify-content: center;
      width: 34px; height: 34px;
      border: 1px solid rgba(165, 180, 252, 0.3);
      border-radius: 9999px;
      color: #e0e7ff;
      background: rgba(79, 70, 229, 0.25);
      transition: left 220ms cubic-bezier(0.2, 0, 0, 1), background-color 120ms ease-out, border-color 120ms ease-out;
    }
    .sidebar-toggle:hover {
      background: #4f46e5;
      border-color: #a5b4fc;
      color: #ffffff;
    }
    .sidebar-toggle:active { transform: scale(0.96); }
    body.sidebar-collapsed .sidebar-toggle { left: 20px; }
    @media (min-width: 768px) {
      body.sidebar-collapsed #sidebar { width: 76px; transform: translateX(0); }
      body.sidebar-collapsed #workspaceContent { margin-left: 76px; }
      body.sidebar-collapsed #sidebar .sidebar-brand-logo,
      body.sidebar-collapsed #sidebar .sidebar-brand-copy { display: none; }
      body.sidebar-collapsed #sidebar .sidebar-brand-header { min-height: 75px; justify-content: center; padding: 14px 0; }
      body.sidebar-collapsed #sidebar nav > a,
      body.sidebar-collapsed #sidebar nav > div > a {
        justify-content: center; gap: 0; margin-left: 0; padding: 10px 0; font-size: 0;
      }
      body.sidebar-collapsed #sidebar nav > a > i,
      body.sidebar-collapsed #sidebar nav > div > a > i { font-size: 16px; }
      body.sidebar-collapsed #sidebar nav > a > i + i,
      body.sidebar-collapsed #sidebar nav > a > span,
      body.sidebar-collapsed #sidebar nav > div > a > span { display: none; }
    }

    #sidebar nav { min-height: 0; overflow-y: auto; overscroll-behavior: contain; scrollbar-gutter: stable; }
    #sidebar nav > a,
    #sidebar nav > div > a {
      min-height: 42px;
      padding-top: 10px;
      padding-bottom: 10px;
      font-size: 14px;
      font-weight: 600;
      letter-spacing: 0.01em;
    }
    #sidebar nav > div > a {
      min-height: 38px;
      padding-top: 8px;
      padding-bottom: 8px;
      font-size: 13px;
    }

    /* Sticky 64px Top Command Bar */
    header.no-print {
      min-height: 64px;
      padding: 8px 24px;
      background: #ffffff;
      border-bottom: 1px solid #cbd5e1;
    }
    header h2 {
      font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif;
      color: #0f172a;
    }
    .account-name { display: inline; max-width: 52px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11px; }

    .quick-search-wrap { position: relative; flex: 0 1 280px; width: 100%; max-width: 280px; }
    #quickPageSearch {
      width: 100%;
      background: #f1f5f9;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      padding: 8px 62px 8px 34px;
      font-size: 13px;
      font-weight: 500;
      color: #0f172a;
    }
    #quickPageSearch:focus {
      outline: none;
      background: #ffffff;
      border-color: #4f46e5;
      box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.14);
    }
    #quickPageResults {
      position: absolute; top: calc(100% + 6px); left: 0; right: 0; z-index: 60;
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 14px;
      box-shadow: 0 12px 28px -6px rgba(15, 23, 42, 0.16);
      max-height: 320px; overflow-y: auto; padding: 6px;
    }
    .quick-result-item {
      display: flex; align-items: center; gap: 10px; padding: 9px 11px; border-radius: 10px;
      font-size: 12.5px; font-weight: 600; color: #0f172a; cursor: pointer;
      border: 1px solid transparent;
    }
    .quick-result-item:hover, .quick-result-item.is-active {
      background: #eef2ff; color: #3730a3; border-color: #c7d2fe;
    }

    main .counter, main td:last-child { font-variant-numeric: tabular-nums; }
    main[class] { padding-bottom: 32px; }

    /* Pill buttons across primary/secondary actions */
    main button[class*="bg-"]:not([class*="w-6"]):not([class*="w-7"]):not([class*="w-8"]),
    main a[class*="bg-"]:not(.dashboard-stat-card):not([class*="rounded-lg"]),
    main button[type="submit"],
    header button.rounded-full {
      border-radius: 9999px;
    }

    .app-footer {
      background: #ffffff;
      color: #475569;
      border-top: 1px solid #cbd5e1;
    }
    .app-footer a:hover, .app-footer button:hover { color: #4f46e5; }

    .mobile-navigation { display: none; }
    .mobile-navigation a { color: #475569; }
    .mobile-navigation a.is-current { color: #2563eb; background: #eff6ff; border: 1px solid #bfdbfe; }
    .mobile-navigation .mobile-more-button { color: #475569; }
    .mobile-navigation .mobile-more-button.is-current { color: #2563eb; background: #eff6ff; border: 1px solid #bfdbfe; }
    .mobile-more-wrap { position: relative; height: 100%; }
    .mobile-more-menu {
      position: absolute; right: 0; bottom: calc(100% + 12px); z-index: 40;
      width: min(280px, calc(100vw - 24px)); max-height: min(65vh, 480px);
      overflow-y: auto; padding: 8px; border: 1px solid #cbd5e1;
      border-radius: 16px; background: #ffffff;
      box-shadow: 0 14px 32px rgba(15, 23, 42, 0.16);
      transform-origin: bottom right;
    }
    .mobile-more-menu.is-open { animation: moreMenuRise 220ms cubic-bezier(0.2, 0, 0, 1); }
    .mobile-more-menu a { display: flex; align-items: center; gap: 12px; padding: 11px 12px; border-radius: 12px; color: #0f172a; font-size: 13px; font-weight: 600; }
    .mobile-more-menu a:hover, .mobile-more-menu a.is-current { background: #eef2ff; color: #3730a3; }
    @keyframes moreMenuRise { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: translateY(0) scale(1); } }

    @media (max-width: 767px) {
      #sidebar,
      .sidebar-toggle { display: none; }
      header.no-print {
        display: grid; grid-template-columns: minmax(0, 1fr) 36px auto;
        align-items: center; gap: 8px; min-height: 56px; padding: 8px 16px;
      }
      header.no-print > div:first-child { display: contents; }
      header.no-print #pageTitleLabel { grid-column: 1; grid-row: 1; }
      header.no-print .quick-search-wrap {
        grid-column: 2; grid-row: 1; flex: none; width: 36px; max-width: none; height: 36px;
      }
      header.no-print .quick-search-wrap:focus-within {
        position: absolute; grid-column: 1 / -1; grid-row: 1;
        top: 8px; right: 12px; left: 12px; z-index: 50; width: auto;
      }
      header.no-print #quickPageSearch {
        height: 36px; padding: 7px 4px 7px 32px; color: transparent; caret-color: transparent;
      }
      header.no-print #quickPageSearch::placeholder { color: transparent; }
      header.no-print .quick-search-wrap:focus-within #quickPageSearch {
        padding: 7px 62px 7px 34px; color: #0f172a; caret-color: auto;
      }
      header.no-print > div:last-of-type {
        grid-column: 3; grid-row: 1; min-width: 0; gap: 6px;
      }
      header.no-print > div:last-of-type > span:not(#liveClock) { display: none; }
      header.no-print #userMenuButton { gap: 4px; padding: 4px; }
      main[class] { padding: 16px 16px calc(104px + env(safe-area-inset-bottom)); }
      .app-footer { padding-bottom: 92px; }
      .mobile-navigation {
        position: fixed; inset: auto 0 0; z-index: 35; display: grid;
        align-items: center; height: 68px;
        padding: 6px 8px max(6px, env(safe-area-inset-bottom));
        background: #ffffff; border-top: 1px solid #cbd5e1;
      }
      .mobile-navigation a:not(.mobile-center-fab),
      .mobile-navigation .mobile-more-button {
        width: 100%; height: 100%; display: flex; flex-direction: column;
        align-items: center; justify-content: center; gap: 4px;
        min-width: 0; border-radius: 12px; font-size: 10px; font-weight: 600;
      }
      .mobile-navigation .mobile-center-slot {
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        position: relative; height: 100%;
      }
      .mobile-navigation .mobile-center-fab {
        position: relative; top: -14px;
        width: 54px; height: 54px; border-radius: 9999px;
        background: #7c3aed; color: #ffffff !important;
        border: 4px solid #f8fafc;
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 10px 24px rgba(124, 58, 237, 0.36);
        transition: transform 120ms ease-out;
      }
      .mobile-navigation .mobile-center-fab.is-current,
      .mobile-navigation .mobile-center-fab:active {
        background: #2563eb; box-shadow: 0 10px 24px rgba(37, 99, 235, 0.38);
      }
      .mobile-navigation .mobile-center-fab i { font-size: 19px; color: #ffffff !important; }
      .mobile-navigation .mobile-center-label {
        position: absolute; bottom: 3px; font-size: 10px; font-weight: 700; color: #7c3aed;
      }
      html.dark-theme .mobile-navigation .mobile-center-label { color: #c4b5fd; }
      .mobile-navigation a:not(.mobile-center-fab) i,
      .mobile-navigation .mobile-more-button i { font-size: 16px; }
      main [class~="p-6"], main [class~="md:p-6"] { padding: 16px; }
      main [class~="gap-6"], main [class~="gap-5"] { gap: 16px; }
      main [class*="rounded-3xl"] { border-radius: 16px; }
      header.no-print .quick-search-wrap:focus-within #quickPageResults { max-height: 50vh; }
    }
    @media (max-width: 479px) {
      header #liveClock,
      header .account-name { display: none; }
    }
    @media (min-width: 640px) { .account-name { max-width: 96px; font-size: 12px; } }
    @media print { .no-print { display: none !important; } body { background: white !important; } }
  </style>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/../assets/css/theme.css') ?>" />
</head>
<body class="bg-[#F8FAFC] text-[#0F172A] antialiased">

<div class="flex min-h-screen">
  <button type="button" id="sidebarToggle" class="sidebar-toggle no-print" aria-controls="sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
    <i class="fa-solid fa-bars" aria-hidden="true"></i>
  </button>
  <aside id="sidebar" class="no-print fixed inset-y-0 left-0 z-40 text-white transform -translate-x-full md:translate-x-0 transition-transform duration-200 flex flex-col">
    <div class="flex flex-col flex-1 min-h-0">
      <div class="sidebar-brand-header p-5 flex items-center gap-3 border-b border-indigo-400/20 shrink-0">
        <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
          <img src="<?= e($pharmacy['logo_path']) ?>" alt="Logo" class="sidebar-brand-logo w-11 h-11 rounded-xl object-cover bg-white p-0.5 shrink-0 border border-indigo-300/30">
        <?php else: ?>
          <div class="sidebar-brand-logo w-11 h-11 bg-[#4F46E5] rounded-xl flex items-center justify-center text-white shrink-0 border border-indigo-300/30">
            <i class="fa-solid fa-kit-medical text-xl"></i>
          </div>
        <?php endif; ?>
        <div class="sidebar-brand-copy overflow-hidden min-w-0 flex-1 pr-6">
          <h1 class="font-bold text-base tracking-tight truncate leading-tight text-[#F8FAFC]"><?= e($pharmacy['pharmacy_name']) ?></h1>
          <span class="text-[10px] text-[#C7D2FE] uppercase tracking-widest font-semibold block truncate mt-0.5"><?= e($_SESSION['role'] ?? '') ?></span>
        </div>
      </div>

      <nav class="p-3.5 space-y-1 flex-1">
        <a href="index.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'index.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-chart-pie w-5 text-center"></i> <span>Dashboard</span>
        </a>
        <?php if (isAdmin() || isPosManager()): ?>
        <a href="pos.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'pos.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-cash-register w-5 text-center"></i> <span>POS / Billing</span>
        </a>
        <?php endif; ?>

        <?php if (isAdmin() || isInventoryManager()): ?>
        <div class="space-y-1">
          <a href="inventory.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'inventory.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
            <i class="fa-solid fa-pills w-5 text-center"></i> <span>Inventory</span>
          </a>
          <a href="restock.php" class="ml-5 flex items-center gap-2 px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all <?= $currentPage === 'restock.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
            <i class="fa-solid fa-boxes-stacked w-4 text-center"></i> <span>Restock Inventory</span>
          </a>
        </div>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
        <a href="sales.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'sales.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-file-invoice-dollar w-5 text-center"></i> <span>Sales History</span>
        </a>
        <?php endif; ?>

        <?php if (isAdmin() || isInventoryManager()): ?>
        <a href="low_stock.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'low_stock.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-bell w-5 text-center"></i> <span>Low / New Stock</span>
        </a>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
        <a href="customers.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'customers.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-users w-5 text-center"></i> <span>Customers &amp; Udhar</span>
          <span id="udharCustomerBadge" class="ml-auto text-[10px] bg-[#FEF3C7] text-[#92400E] px-2 py-0.5 rounded-full font-bold <?= $udharCustomerBadge > 0 ? '' : 'hidden' ?>"><?= $udharCustomerBadge ?></span>
        </a>
        <?php endif; ?>

        <?php if (canManageInventory()): ?>
        <a href="manufacturers.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'manufacturers.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-industry w-5 text-center"></i> <span>Manufacturers</span>
        </a>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
        <a href="purchases.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'purchases.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-truck-ramp-box w-5 text-center"></i> <span>Suppliers &amp; PO</span>
        </a>
        <a href="reports.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'reports.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-chart-line w-5 text-center"></i> <span>Reports &amp; Profit</span>
        </a>
        <a href="backup.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'backup.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-database w-5 text-center"></i> <span>Backup &amp; Excel</span>
        </a>
        <?php endif; ?>

        <a href="privacy.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'privacy.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-user-shield w-5 text-center"></i> <span>Privacy Policy</span>
        </a>
        <a href="developer.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'developer.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-code w-5 text-center"></i> <span>Developer Profile</span>
        </a>

        <?php if (isAdmin()): ?>
        <a href="settings.php" class="flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all <?= $currentPage === 'settings.php' ? 'sidebar-link-active text-white font-bold' : 'text-indigo-200' ?>">
          <i class="fa-solid fa-gear w-5 text-center"></i> <span>Settings</span>
        </a>
        <?php endif; ?>

        <a href="logout.php" data-no-ajax class="sidebar-logout-link flex items-center gap-2.5 px-3.5 py-2 text-sm rounded-xl transition-all text-rose-200 font-semibold">
          <i class="fa-solid fa-right-from-bracket w-5 text-center"></i> <span>Logout</span>
        </a>
      </nav>
    </div>
  </aside>

  <div id="workspaceContent" class="flex-1 md:ml-[260px] flex flex-col min-w-0 min-h-screen">
    <header class="no-print sticky top-0 z-30 flex flex-wrap justify-between items-center gap-3">
      <div class="flex flex-wrap items-center gap-3 min-w-0 flex-1">
        <h2 id="pageTitleLabel" class="min-w-0 truncate text-base sm:text-lg font-bold tracking-tight"><?= e($pageTitle ?? 'Dashboard') ?></h2>
        <div class="quick-search-wrap" role="search">
          <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs pointer-events-none"></i>
          <input type="text" id="quickPageSearch" autocomplete="off" placeholder="Quick jump to page (POS, Udhar, Stock...)" aria-label="Search and navigate to page">
          <span class="hidden sm:inline-block absolute right-2.5 top-2 text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-600 pointer-events-none">Ctrl+K</span>
          <div id="quickPageResults" class="hidden" role="listbox"></div>
        </div>
      </div>
      <div class="flex items-center gap-2 sm:gap-2.5 text-xs font-semibold shrink-0">
        <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
          <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
          <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
        </button>
        <span class="hidden sm:inline-flex items-center gap-2 bg-[#D1FAE5] text-[#065F46] border border-[#A7F3D0] px-3 py-1.5 rounded-full"><span class="w-2 h-2 bg-[#059669] rounded-full animate-ping"></span> Online</span>
        <span id="liveClock" class="bg-[#F1F5F9] text-[#475569] border border-[#CBD5E1] px-3 py-1.5 rounded-full font-mono tabular-nums"></span>
        <div class="relative">
          <button type="button" id="userMenuButton" aria-controls="userMenu" aria-expanded="false" aria-label="Account options for <?= e($_SESSION['user_name'] ?? 'User') ?>" class="flex items-center gap-2 rounded-full border border-[#CBD5E1] bg-white px-2.5 py-1 hover:bg-[#EEF2FF] transition">
            <?php if ($userProfileImageExists): ?>
              <img src="<?= e($userProfileImage) ?>" alt="" class="w-8 h-8 rounded-full object-cover">
            <?php else: ?>
              <span class="w-8 h-8 rounded-full bg-[#EEF2FF] text-[#3730A3] flex items-center justify-center font-bold">
                <?= e(strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1))) ?>
              </span>
            <?php endif; ?>
            <span class="account-name font-semibold text-slate-700"><?= e($_SESSION['user_name'] ?? 'User') ?></span>
            <i class="fa-solid fa-chevron-down text-[10px] text-slate-500 transition-transform" id="userMenuIcon" aria-hidden="true"></i>
          </button>
          <div id="userMenu" class="hidden absolute top-full right-0 z-50 mt-2 w-52 rounded-2xl border border-[#CBD5E1] bg-white p-2 text-slate-700 shadow-lg">
            <a href="settings.php?tab=users" class="flex items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[#EEF2FF] hover:text-[#3730A3] transition">
              <i class="fa-solid fa-user w-4 text-center"></i> User Profile
            </a>
            <a href="logout.php" class="flex items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-[#9F1239] hover:bg-[#FFE4E6] transition">
              <i class="fa-solid fa-right-from-bracket w-4 text-center"></i> Logout
            </a>
          </div>
        </div>
      </div>
    </header>
    <script>window.ZA_QUICK_PAGES = <?= json_encode($quickNavPages, JSON_UNESCAPED_SLASHES) ?>;</script>
    <?php if ($isAjaxRequest && ob_get_level() === $ajaxLayoutBufferLevel) ob_end_clean(); ?>
    <main id="pageContent" class="w-full max-w-7xl mx-auto p-4 md:p-6 flex-1"
      data-page-title="<?= e($pageTitle ?? 'Dashboard') ?>"
      data-current-page="<?= e($currentPage) ?>"
      data-pharmacy-name="<?= e($pharmacy['pharmacy_name']) ?>"
      data-udhar-customer-badge="<?= (int)$udharCustomerBadge ?>">
