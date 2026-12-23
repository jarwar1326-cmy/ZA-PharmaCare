<?php
require_once 'config.php';
requireLogin();

$pageTitle = 'Developer Profile';
$developerName = DEV_NAME;
$developerCompany = DEV_COMPANY;
$developerEmail = DEV_EMAIL;
$developerPhone = DEV_PHONE;
$developerPhoneDigits = preg_replace('/\D+/', '', $developerPhone);
$whatsAppNumber = str_starts_with($developerPhoneDigits, '0')
    ? '92' . substr($developerPhoneDigits, 1)
    : $developerPhoneDigits;

$skills = [
    [
        'icon' => 'fa-code',
        'title' => 'PHP Development',
        'desc' => 'Server-rendered web applications, clean architecture, and reliable backend workflows.',
        'bg' => 'bg-[#EEF2FF]/70',
        'border' => 'border-[#C7D2FE]',
        'iconBg' => 'bg-[#EEF2FF]',
        'iconText' => 'text-[#4F46E5]',
    ],
    [
        'icon' => 'fa-database',
        'title' => 'Data Architecture',
        'desc' => 'PDO MySQL, InnoDB transactions, row-level locking, and Excel-compatible CSV reporting.',
        'bg' => 'bg-[#CFFAFE]/50',
        'border' => 'border-[#A5F3FC]',
        'iconBg' => 'bg-[#CFFAFE]',
        'iconText' => 'text-[#0E7490]',
    ],
    [
        'icon' => 'fa-cash-register',
        'title' => 'Pharmacy POS Systems',
        'desc' => 'Fast billing terminals, batch & expiry tracking, and customer Udhar/Khata workflows.',
        'bg' => 'bg-[#D1FAE5]/50',
        'border' => 'border-[#A7F3D0]',
        'iconBg' => 'bg-[#D1FAE5]',
        'iconText' => 'text-[#059669]',
    ],
    [
        'icon' => 'fa-shield-halved',
        'title' => 'Application Security',
        'desc' => 'Role-based access control, secure session handling, and developer audit locks.',
        'bg' => 'bg-[#FEF3C7]/60',
        'border' => 'border-[#FDE68A]',
        'iconBg' => 'bg-[#FEF3C7]',
        'iconText' => 'text-[#B45309]',
    ],
    [
        'icon' => 'fa-mobile-screen-button',
        'title' => 'Responsive, Offline-Ready UI',
        'desc' => 'Mobile-friendly interfaces powered by local assets built for fast daily counter operations.',
        'bg' => 'bg-[#F3E8FF]/60',
        'border' => 'border-[#DDD6FE]',
        'iconBg' => 'bg-[#F3E8FF]',
        'iconText' => 'text-[#7C3AED]',
        'wide' => true,
    ],
];

include 'includes/layout_top.php';
?>

<style>
  .dev-hero {
    background:
      radial-gradient(circle at 85% 15%, rgba(103, 232, 249, 0.22), transparent 36%),
      radial-gradient(circle at 12% 90%, rgba(124, 58, 237, 0.3), transparent 40%),
      linear-gradient(135deg, #1e1b4b 0%, #3730a3 52%, #4f46e5 100%);
  }
  .dev-avatar-ring {
    box-shadow: 0 0 0 4px rgba(165, 180, 252, 0.3), 0 18px 40px -10px rgba(15, 23, 42, 0.55);
  }
  .dev-skill-card {
    transition: transform 140ms ease-out, border-color 140ms ease-out;
  }
  .dev-skill-card:hover {
    transform: translateY(-3px);
  }
  .dev-contact-card {
    transition: transform 120ms ease-out, border-color 120ms ease-out, background-color 120ms ease-out;
  }
  .dev-contact-card:hover {
    transform: translateX(2px);
  }
</style>

<section class="mx-auto w-full max-w-5xl animate-fade-up">
  <div class="overflow-hidden rounded-2xl border border-[#CBD5E1] bg-white">
    <!-- Hero Header -->
    <div class="dev-hero relative overflow-hidden px-6 py-10 text-white md:px-10 md:py-12">
      <div class="absolute -right-12 -top-20 h-64 w-64 rounded-full border border-white/10 pointer-events-none"></div>
      <div class="absolute -bottom-32 right-28 h-64 w-64 rounded-full border border-white/10 pointer-events-none"></div>
      <div class="absolute left-1/2 -top-12 h-32 w-32 rounded-full bg-white/5 blur-2xl pointer-events-none"></div>

      <div class="relative flex flex-col items-center gap-7 text-center sm:flex-row sm:items-center sm:text-left">
        <div class="relative shrink-0">
          <div class="dev-avatar-ring h-36 w-36 overflow-hidden rounded-full border-4 border-white/90 bg-white/15 md:h-40 md:w-40">
            <img src="assets/images/developer-zohaib-aslam.png" alt="<?= e($developerName) ?>" class="h-full w-full rounded-full object-cover" style="object-position: center 24%;">
          </div>
          <span class="absolute bottom-2 right-2 inline-flex h-6 w-6 items-center justify-center rounded-full border-2 border-[#1E1B4B] bg-[#059669] text-[10px] text-white" title="Verified Developer">
            <i class="fa-solid fa-check" aria-hidden="true"></i>
          </span>
        </div>

        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200/30 bg-white/10 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.18em] text-[#E0E7FF]">
              <i class="fa-solid fa-terminal text-[#67E8F9]" aria-hidden="true"></i> Software Developer
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-300/30 bg-emerald-500/20 px-3 py-1 text-[10px] font-bold text-[#D1FAE5]">
              <span class="h-1.5 w-1.5 rounded-full bg-[#34D399]"></span> <?= e($developerCompany) ?>
            </span>
          </div>

          <h1 class="mt-3 text-3xl font-bold tracking-tight text-white md:text-4xl"><?= e($developerName) ?></h1>
          <p class="mt-2 max-w-2xl text-sm leading-6 text-[#E0E7FF]">
            Building practical, secure, and offline-ready pharmacy management software designed for fast counter billing and everyday business growth.
          </p>

          <div class="mt-5 flex flex-wrap items-center justify-center gap-2.5 sm:justify-start">
            <a href="https://wa.me/<?= e($whatsAppNumber) ?>" target="_blank" rel="noopener noreferrer"
              class="inline-flex min-h-10 items-center gap-2 rounded-full bg-[#059669] px-5 py-2 text-xs font-bold text-white transition hover:bg-[#047857]">
              <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i> WhatsApp Now
            </a>
            <a href="mailto:<?= e($developerEmail) ?>"
              class="inline-flex min-h-10 items-center gap-2 rounded-full border border-white/25 bg-white/15 px-5 py-2 text-xs font-bold text-white transition hover:bg-white/25">
              <i class="fa-solid fa-envelope" aria-hidden="true"></i> Send Email
            </a>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Body -->
    <div class="grid gap-8 p-6 md:grid-cols-[0.82fr_1.18fr] md:p-9">
      <!-- Left Column: Developer Details -->
      <section class="space-y-5">
        <div>
          <h2 class="text-lg font-bold text-slate-900">Contact &amp; Info</h2>
          <p class="mt-0.5 text-xs text-slate-500">Reach out for support, updates, or custom features.</p>
        </div>

        <div class="space-y-3">
          <a href="mailto:<?= e($developerEmail) ?>" class="dev-contact-card flex items-center gap-3.5 rounded-2xl border border-[#CBD5E1] bg-[#F8FAFC] p-3.5 text-sm text-slate-700 hover:border-[#4F46E5] hover:bg-[#EEF2FF]">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#EEF2FF] text-[#4F46E5]"><i class="fa-solid fa-envelope"></i></span>
            <div class="min-w-0">
              <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Email Address</span>
              <span class="block break-all text-xs font-bold text-slate-800"><?= e($developerEmail) ?></span>
            </div>
          </a>

          <a href="https://wa.me/<?= e($whatsAppNumber) ?>" target="_blank" rel="noopener noreferrer" class="dev-contact-card flex items-center gap-3.5 rounded-2xl border border-[#CBD5E1] bg-[#F8FAFC] p-3.5 text-sm text-slate-700 hover:border-[#059669] hover:bg-[#D1FAE5]">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#D1FAE5] text-[#059669]"><i class="fa-brands fa-whatsapp text-lg"></i></span>
            <div class="min-w-0">
              <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">WhatsApp / Phone</span>
              <span class="block font-mono text-sm font-bold text-slate-800"><?= e($developerPhone) ?></span>
            </div>
          </a>

          <div class="flex items-center gap-3.5 rounded-2xl border border-[#C7D2FE] bg-[#EEF2FF]/60 p-3.5">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#4F46E5] text-white"><i class="fa-solid fa-kit-medical"></i></span>
            <div class="min-w-0">
              <span class="block text-[10px] font-bold uppercase tracking-wider text-[#3730A3]">Software Creator</span>
              <span class="block truncate text-sm font-bold text-slate-900"><?= e($pharmacy['pharmacy_name']) ?></span>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3 pt-1">
          <div class="rounded-2xl border border-[#CBD5E1] bg-[#F8FAFC] p-3.5 text-center">
            <p class="font-mono text-xl font-bold text-[#4F46E5]">100%</p>
            <p class="mt-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Offline Ready</p>
          </div>
          <div class="rounded-2xl border border-[#CBD5E1] bg-[#F8FAFC] p-3.5 text-center">
            <p class="font-mono text-xl font-bold text-[#059669]">RBAC</p>
            <p class="mt-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Role Secured</p>
          </div>
        </div>
      </section>

      <!-- Right Column: Skills & Focus Areas -->
      <section>
        <div>
          <h2 class="text-lg font-bold text-slate-900">Skills &amp; Focus Areas</h2>
          <p class="mt-0.5 text-xs text-slate-500">Technologies and capabilities powering <?= e($pharmacy['pharmacy_name']) ?>.</p>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <?php foreach ($skills as $skill): ?>
            <div class="dev-skill-card rounded-2xl border <?= e($skill['border']) ?> <?= e($skill['bg']) ?> p-4 <?= !empty($skill['wide']) ? 'sm:col-span-2' : '' ?>">
              <div class="flex items-start gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl <?= e($skill['iconBg']) ?> <?= e($skill['iconText']) ?> text-lg">
                  <i class="fa-solid <?= e($skill['icon']) ?>" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                  <h3 class="text-sm font-bold text-slate-900"><?= e($skill['title']) ?></h3>
                  <p class="mt-1 text-xs leading-5 text-slate-600"><?= e($skill['desc']) ?></p>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
  </div>
</section>

<?php include 'includes/layout_bottom.php'; ?>
