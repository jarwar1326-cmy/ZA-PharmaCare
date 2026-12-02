<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$pharmacy = getPharmacySettings($pdo);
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
  <style>
    body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
    ::-webkit-scrollbar-thumb:hover { background: #10b981; }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes scaleIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
    .animate-fade-up { opacity: 0; animation: fadeUp 0.55s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .animate-scale-in { opacity: 0; animation: scaleIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .delay-1 { animation-delay: 0.07s; } .delay-2 { animation-delay: 0.14s; }
    .delay-3 { animation-delay: 0.21s; } .delay-4 { animation-delay: 0.28s; }
    @media print { .no-print { display: none !important; } body { background: white !important; } }
  </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased">

<div class="flex min-h-screen">
  <aside id="sidebar" class="no-print fixed inset-y-0 left-0 z-40 w-64 bg-gradient-to-b from-slate-950 via-emerald-950 to-slate-950 text-white transform -translate-x-full md:translate-x-0 transition-transform duration-300 flex flex-col justify-between shadow-2xl border-r border-white/5">
    <div>
      <div class="p-5 flex items-center gap-3.5 border-b border-white/10">
        <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
          <img src="<?= e($pharmacy['logo_path']) ?>" alt="Logo" class="w-11 h-11 rounded-2xl object-cover bg-white p-0.5 shadow-lg shrink-0">
        <?php else: ?>
          <div class="w-11 h-11 bg-gradient-to-tr from-emerald-400 to-teal-300 rounded-2xl flex items-center justify-center text-slate-950 shadow-lg shrink-0">
            <i class="fa-solid fa-kit-medical text-xl"></i>
          </div>
        <?php endif; ?>
        <div class="overflow-hidden">
          <h1 class="font-extrabold text-base tracking-tight truncate leading-tight"><?= e($pharmacy['pharmacy_name']) ?></h1>
          <span class="text-[10px] text-emerald-300/80 uppercase tracking-widest font-semibold block truncate"><?= isAdmin() ? 'Admin Suite' : 'Staff Terminal' ?></span>
        </div>
      </div>

      <nav class="p-4 space-y-1.5">
        <?php if (isAdmin()): ?>
        <a href="index.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'index.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-chart-pie w-5 text-center"></i> Dashboard
        </a>
        <?php endif; ?>

        <a href="pos.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'pos.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-cash-register w-5 text-center"></i> POS / Billing
        </a>

        <a href="inventory.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'inventory.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-pills w-5 text-center"></i> Inventory
          <?php if (!isAdmin()): ?><span class="ml-auto text-[10px] bg-white/10 px-2 py-0.5 rounded-full">View</span><?php endif; ?>
        </a>

        <a href="sales.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'sales.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-file-invoice-dollar w-5 text-center"></i> Sales History
        </a>

        <?php if (isAdmin()): ?>
        <a href="reports.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'reports.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-chart-line w-5 text-center"></i> Reports &amp; Stock
        </a>
        <a href="backup.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'backup.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-database w-5 text-center"></i> Backup &amp; Excel
        </a>
        <?php endif; ?>

        <a href="settings.php" class="flex items-center gap-3 px-4 py-2.5 rounded-xl transition-all <?= $currentPage === 'settings.php' ? 'bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950 font-bold shadow-lg' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
          <i class="fa-solid fa-gear w-5 text-center"></i> Settings
        </a>
      </nav>
    </div>

    <div class="p-4 border-t border-white/10 bg-black/20">
      <div class="flex items-center gap-3 mb-3 px-1">
        <div class="w-10 h-10 rounded-xl bg-emerald-400/20 border border-emerald-400/40 flex items-center justify-center text-emerald-300 font-extrabold text-sm">
          <?= strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1)) ?>
        </div>
        <div class="overflow-hidden">
          <p class="text-sm font-bold truncate"><?= e($_SESSION['user_name'] ?? 'Admin') ?></p>
          <span class="inline-block text-[10px] px-2 py-0.5 rounded-full font-bold <?= isAdmin() ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' ?>">
            <?= isAdmin() ? 'Admin (Full)' : 'Staff (Half)' ?>
          </span>
        </div>
      </div>
      <a href="logout.php" class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl bg-rose-500/15 hover:bg-rose-500 text-rose-300 hover:text-white text-xs font-bold transition-all">
        <i class="fa-solid fa-right-from-bracket"></i> Sign Out
      </a>
    </div>
  </aside>

  <div class="flex-1 md:ml-64 flex flex-col min-w-0">
    <header class="no-print bg-white/80 backdrop-blur-xl sticky top-0 z-30 border-b border-slate-200/70 px-6 py-4 flex justify-between items-center">
      <div class="flex items-center gap-3">
        <button onclick="document.getElementById('sidebar').classList.toggle('-translate-x-full')" class="md:hidden p-2 rounded-xl bg-slate-100 text-slate-600"><i class="fa-solid fa-bars"></i></button>
        <h2 class="text-xl font-extrabold text-slate-800 tracking-tight"><?= e($pageTitle ?? 'Dashboard') ?></h2>
      </div>
      <div class="flex items-center gap-3 text-xs font-semibold">
        <span class="hidden sm:inline-flex items-center gap-2 bg-emerald-50 text-emerald-700 border border-emerald-200/60 px-3 py-1.5 rounded-full"><span class="w-2 h-2 bg-emerald-500 rounded-full animate-ping"></span> Online</span>
        <span id="liveClock" class="bg-slate-100 text-slate-600 px-3 py-1.5 rounded-full font-mono"></span>
      </div>
    </header>
    <main class="p-4 md:p-6 lg:p-8 flex-1">