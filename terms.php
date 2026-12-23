<?php
require_once 'config.php';
$pharmacy = getPharmacySettings($pdo);
$backUrl = isAppInstalled($pdo) ? 'login.php' : 'install.php';
$termsSections = [
    [
        'icon' => 'fa-shield-halved',
        'accent' => 'indigo',
        'title' => '1. Authorized Use',
        'text' => $pharmacy['pharmacy_name'] . ' is licensed strictly for authorized pharmacy operations, including medicine inventory, POS billing, sales history, customer credit (Udhar/Khata), supplier management, and business reporting. Access is permitted only to users approved by the pharmacy owner or administrator.'
    ],
    [
        'icon' => 'fa-user-lock',
        'accent' => 'cyan',
        'title' => '2. Account Responsibility',
        'text' => 'Each user is responsible for keeping their login credentials confidential and for all activity performed under their account. Administrators must regularly review assigned roles and immediately remove unused or unauthorized staff accounts.'
    ],
    [
        'icon' => 'fa-prescription-bottle-medical',
        'accent' => 'emerald',
        'title' => '3. Pharmacy & Drug Compliance',
        'text' => 'Licensed pharmacy staff remain fully responsible for prescription verification, controlled medicines, batch and expiry management, DRAP compliance, FBR invoicing, and applicable Pakistani laws. This software is an operational aid and does not replace professional pharmacist judgment.'
    ],
    [
        'icon' => 'fa-database',
        'accent' => 'amber',
        'title' => '4. Data & Backups',
        'text' => 'The administrator is responsible for maintaining regular MySQL database backups and Excel-compatible CSV report exports, storing them securely, testing restorations periodically, and preventing accidental loss or unauthorized access.'
    ],
    [
        'icon' => 'fa-lock',
        'accent' => 'rose',
        'title' => '5. System Security',
        'text' => 'Unauthorized credential changes, role escalation, redistribution, tampering, or attempts to bypass security locks and audit logs are strictly prohibited. Developer security protection automatically locks the application upon sensitive Admin account modifications.'
    ],
    [
        'icon' => 'fa-scale-balanced',
        'accent' => 'violet',
        'title' => '6. Limitation of Liability',
        'text' => 'The software is provided as-is without warranties against misuse, hardware failure, power outages, corrupted backups, or unforeseen data loss. The licensed pharmacy operator remains responsible for standard operating procedures and external regulatory obligations.'
    ],
    [
        'icon' => 'fa-headset',
        'accent' => 'indigo',
        'title' => '7. Support & Licensing',
        'text' => 'For software licensing, security lock approvals, or technical support, please contact ' . DEV_COMPANY . ' (' . DEV_NAME . ') using the official contact details provided inside the application.'
    ],
];
$accentStyles = [
    'indigo' => ['bg' => 'bg-[#EEF2FF]', 'text' => 'text-[#3730A3]', 'border' => 'border-[#C7D2FE]'],
    'cyan' => ['bg' => 'bg-[#CFFAFE]', 'text' => 'text-[#155E75]', 'border' => 'border-[#A5F3FC]'],
    'emerald' => ['bg' => 'bg-[#D1FAE5]', 'text' => 'text-[#065F46]', 'border' => 'border-[#A7F3D0]'],
    'amber' => ['bg' => 'bg-[#FEF3C7]', 'text' => 'text-[#92400E]', 'border' => 'border-[#FDE68A]'],
    'rose' => ['bg' => 'bg-[#FFE4E6]', 'text' => 'text-[#9F1239]', 'border' => 'border-[#FECDD3]'],
    'violet' => ['bg' => 'bg-[#F3E8FF]', 'text' => 'text-[#5B21B6]', 'border' => 'border-[#DDD6FE]'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Terms &amp; Conditions | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
  <script src="assets/js/theme.js"></script>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>">
  <style>
    .terms-hero {
      background: linear-gradient(135deg, #1e1b4b 0%, #3730a3 55%, #4f46e5 100%);
    }
    .terms-card {
      transition: transform 120ms ease-out, border-color 120ms ease-out;
    }
    .terms-card:hover {
      transform: translateY(-2px);
      border-color: #a5b4fc;
    }
  </style>
</head>
<body class="min-h-screen bg-[#F8FAFC] text-[#0F172A] antialiased">
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>

  <main class="max-w-4xl mx-auto px-4 py-8 md:py-12">
    <div class="mb-5 flex items-center justify-between gap-3 pr-12">
      <a href="<?= e($backUrl) ?>" class="inline-flex items-center gap-2 rounded-full border border-[#CBD5E1] bg-white px-4 py-2 text-xs font-bold text-[#3730A3] hover:bg-[#EEF2FF] transition">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to <?= $backUrl === 'login.php' ? 'Sign In' : 'Installer' ?>
      </a>
      <span class="hidden sm:inline-flex items-center gap-1.5 rounded-full bg-[#EEF2FF] border border-[#C7D2FE] px-3 py-1.5 text-[11px] font-bold text-[#3730A3]">
        <i class="fa-regular fa-calendar" aria-hidden="true"></i> Updated <?= date('d M Y') ?>
      </span>
    </div>

    <div class="overflow-hidden rounded-2xl border border-[#CBD5E1] bg-white">
      <header class="terms-hero relative overflow-hidden px-6 py-8 md:px-10 md:py-10 text-white">
        <div class="absolute -right-12 -top-16 h-48 w-48 rounded-full border border-white/10 pointer-events-none"></div>
        <div class="absolute -bottom-20 right-20 h-40 w-40 rounded-full border border-white/10 pointer-events-none"></div>
        <div class="relative flex flex-col sm:flex-row sm:items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-white/15 border border-indigo-200/30 grid place-items-center text-2xl shrink-0">
            <i class="fa-solid fa-file-contract" aria-hidden="true"></i>
          </div>
          <div>
            <span class="inline-flex items-center gap-2 rounded-full bg-white/10 border border-indigo-200/25 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-[#E0E7FF]">
              Legal Agreement
            </span>
            <h1 class="mt-2 text-2xl md:text-3xl font-bold tracking-tight text-white">Terms &amp; Conditions</h1>
            <p class="mt-1 text-sm text-[#C7D2FE]"><?= e($pharmacy['pharmacy_name']) ?> &bull; Authorized Pharmacy Software Usage</p>
          </div>
        </div>
      </header>

      <div class="p-6 md:p-8 space-y-4">
        <div class="rounded-xl border border-[#C7D2FE] bg-[#EEF2FF] px-4 py-3 text-xs font-medium text-[#3730A3] flex items-start gap-2.5">
          <i class="fa-solid fa-circle-info mt-0.5 shrink-0" aria-hidden="true"></i>
          <span>By signing in and using <b><?= e($pharmacy['pharmacy_name']) ?></b>, you agree to comply with all operational, security, and regulatory terms listed below.</span>
        </div>

        <div class="grid gap-4">
          <?php foreach ($termsSections as $section):
            $style = $accentStyles[$section['accent']];
          ?>
            <section class="terms-card rounded-2xl border border-[#CBD5E1] bg-white p-5">
              <div class="flex items-start gap-4">
                <div class="w-10 h-10 rounded-xl <?= $style['bg'] ?> <?= $style['text'] ?> border <?= $style['border'] ?> grid place-items-center shrink-0">
                  <i class="fa-solid <?= e($section['icon']) ?>" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                  <h2 class="text-base font-bold text-slate-900"><?= e($section['title']) ?></h2>
                  <p class="mt-1.5 text-sm leading-6 text-slate-600"><?= e($section['text']) ?></p>
                </div>
              </div>
            </section>
          <?php endforeach; ?>
        </div>

        <div class="mt-6 pt-5 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-500">
          <span>Software by <b class="text-[#4F46E5]"><?= e(DEV_COMPANY) ?></b> &bull; <?= e(DEV_NAME) ?></span>
          <a href="<?= e($backUrl) ?>" class="inline-flex items-center justify-center gap-2 rounded-full bg-[#4F46E5] hover:bg-[#3730A3] px-5 py-2.5 text-xs font-bold text-white transition">
            <i class="fa-solid fa-check" aria-hidden="true"></i> Return to <?= $backUrl === 'login.php' ? 'Sign In' : 'Installer' ?>
          </a>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
