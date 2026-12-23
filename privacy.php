<?php
require_once 'config.php';
requireLogin();
$pageTitle = 'Privacy Policy';
$pharmacy = getPharmacySettings($pdo);

$privacySections = [
    [
        'icon' => 'fa-database',
        'accent' => 'indigo',
        'title' => '1. Information Stored',
        'text' => $pharmacy['pharmacy_name'] . ' stores pharmacy configuration, staff accounts, medicine inventory, sales invoices, supplier purchase records, customer contact profiles, Udhar/Khata ledgers, and security audit logs required to operate the pharmacy.'
    ],
    [
        'icon' => 'fa-gears',
        'accent' => 'cyan',
        'title' => '2. Purpose of Processing',
        'text' => 'Stored information is used strictly for counter billing, stock and batch/expiry control, customer care, credit recovery tracking, financial reporting, system administration, backup/restore operations, and security monitoring.'
    ],
    [
        'icon' => 'fa-key',
        'accent' => 'emerald',
        'title' => '3. Password & Session Security',
        'text' => 'All user passwords are stored using secure one-way bcrypt hashing. Login sessions run server-side via PHP sessions and should only be used on authorized devices. Staff must keep passwords unique and log out when stepping away from shared counters.'
    ],
    [
        'icon' => 'fa-hard-drive',
        'accent' => 'amber',
        'title' => '4. Local Storage & Backups',
        'text' => 'Operational data is stored in the configured MySQL database. Generated Excel-compatible CSV reports and full backup ZIP exports may contain sensitive customer and financial details and must be stored or transferred securely.'
    ],
    [
        'icon' => 'fa-user-shield',
        'accent' => 'violet',
        'title' => '5. Role-Based Access Control',
        'text' => 'Access permissions separate Admin, POS Manager, and Inventory Manager roles so staff only view the modules required for their work. Administrators should follow least-privilege access and periodically review security logs.'
    ],
    [
        'icon' => 'fa-share-nodes',
        'accent' => 'rose',
        'title' => '6. Sharing & Data Retention',
        'text' => 'The application does not intentionally share pharmacy data with external services except through user-initiated exports, printed/PDF invoices, WhatsApp links, or configured developer security alerts. Data retention follows pharmacy owner policy and applicable law.'
    ],
    [
        'icon' => 'fa-clipboard-check',
        'accent' => 'indigo',
        'title' => '7. User Responsibilities',
        'text' => 'Authorized users must record accurate customer and prescription data, protect on-screen and printed invoices from unauthorized viewing, and immediately report suspected unauthorized access to the pharmacy administrator.'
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

include 'includes/layout_top.php';
?>

<section class="mx-auto w-full max-w-5xl animate-fade-up">
  <div class="overflow-hidden rounded-2xl border border-[#CBD5E1] bg-white">
    <div class="relative overflow-hidden px-6 py-8 md:px-10 text-white" style="background: linear-gradient(135deg, #1e1b4b 0%, #0e7490 100%);">
      <div class="absolute -right-12 -top-16 h-48 w-48 rounded-full border border-white/10 pointer-events-none"></div>
      <div class="absolute -bottom-20 right-24 h-40 w-40 rounded-full border border-white/10 pointer-events-none"></div>
      <div class="relative flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-white/15 border border-white/25 grid place-items-center text-2xl shrink-0">
            <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
          </div>
          <div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 border border-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-[#CFFAFE]">
              Data Protection
            </span>
            <h1 class="mt-2 text-2xl md:text-3xl font-bold tracking-tight text-white">Privacy Policy</h1>
            <p class="mt-1 text-sm text-[#E0E7FF]"><?= e($pharmacy['pharmacy_name']) ?> &bull; How your pharmacy data is protected</p>
          </div>
        </div>
        <span class="inline-flex self-start sm:self-center items-center gap-1.5 rounded-full bg-white/10 border border-white/20 px-3.5 py-1.5 text-xs font-semibold text-white shrink-0">
          <i class="fa-regular fa-calendar" aria-hidden="true"></i> Updated <?= date('d M Y') ?>
        </span>
      </div>
    </div>

    <div class="p-6 md:p-8 space-y-4">
      <div class="rounded-xl border border-[#A5F3FC] bg-[#CFFAFE]/60 px-4 py-3 text-xs font-medium text-[#155E75] flex items-start gap-2.5">
        <i class="fa-solid fa-shield-halved mt-0.5 shrink-0" aria-hidden="true"></i>
        <span>This Privacy Policy explains how <b><?= e($pharmacy['pharmacy_name']) ?></b> stores, secures, and manages operational records, staff credentials, and customer information inside the software.</span>
      </div>

      <div class="grid gap-4 md:grid-cols-2">
        <?php foreach ($privacySections as $index => $section):
          $style = $accentStyles[$section['accent']];
          $isLastOdd = ($index === count($privacySections) - 1) && (count($privacySections) % 2 === 1);
        ?>
          <section class="box-hover rounded-2xl border border-[#CBD5E1] bg-white p-5 <?= $isLastOdd ? 'md:col-span-2' : '' ?>">
            <div class="flex items-start gap-3.5">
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
    </div>
  </div>
</section>

<?php include 'includes/layout_bottom.php'; ?>
