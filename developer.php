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

include 'includes/layout_top.php';
?>

<section class="mx-auto w-full max-w-5xl">
  <div class="overflow-hidden rounded-3xl border border-teal-100 bg-white shadow-sm">
    <div class="relative overflow-hidden bg-gradient-to-br from-teal-800 via-teal-700 to-cyan-700 px-6 py-10 text-white md:px-10">
      <div class="absolute -right-10 -top-20 h-64 w-64 rounded-full border border-white/10"></div>
      <div class="absolute -bottom-36 right-28 h-64 w-64 rounded-full border border-white/10"></div>
      <div class="relative flex flex-col items-center gap-6 text-center sm:flex-row sm:text-left">
        <div class="h-36 w-36 shrink-0 overflow-hidden rounded-full border-4 border-white/80 bg-white/15 shadow-2xl ring-4 ring-white/15">
          <img src="assets/images/developer-zohaib-aslam.png" alt="<?= e($developerName) ?>" class="h-full w-full rounded-full object-cover" style="object-position: center 24%;">
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-[0.2em] text-white">Software Developer</p>
          <h1 class="mt-2 text-3xl font-extrabold md:text-4xl"><?= e($developerName) ?></h1>
          <p class="mt-2 text-lg font-semibold text-white"><?= e($developerCompany) ?></p>
          <p class="mt-3 max-w-2xl text-sm leading-6 text-white">Building practical digital tools and pharmacy management solutions for everyday business operations.</p>
          <span class="mt-4 inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white">
            <i class="fa-solid fa-kit-medical text-teal-200" aria-hidden="true"></i>
            Developer of <?= e($pharmacy['pharmacy_name']) ?>
          </span>
        </div>
      </div>
    </div>

    <div class="grid gap-8 p-6 md:grid-cols-[.8fr_1.2fr] md:p-10">
      <section>
        <h2 class="text-lg font-extrabold text-slate-800">Developer Details</h2>
        <div class="mt-4 space-y-3">
          <a href="mailto:<?= e($developerEmail) ?>" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700 hover:border-teal-300 hover:bg-teal-50">
            <span class="grid h-10 w-10 place-items-center rounded-lg bg-teal-50 text-teal-700"><i class="fa-solid fa-envelope"></i></span>
            <span class="min-w-0 break-all font-semibold"><?= e($developerEmail) ?></span>
          </a>
          <a href="https://wa.me/<?= e($whatsAppNumber) ?>" target="_blank" rel="noopener noreferrer" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700 hover:border-emerald-300 hover:bg-emerald-50">
            <span class="grid h-10 w-10 place-items-center rounded-lg bg-emerald-50 text-emerald-700"><i class="fa-brands fa-whatsapp"></i></span>
            <span class="font-semibold"><?= e($developerPhone) ?></span>
          </a>
        </div>
        <a href="https://wa.me/<?= e($whatsAppNumber) ?>" target="_blank" rel="noopener noreferrer" class="mt-5 inline-flex min-h-11 items-center gap-2 rounded-xl bg-teal-700 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-teal-800">
          <i class="fa-brands fa-whatsapp"></i> Contact Developer
        </a>
      </section>

      <section>
        <h2 class="text-lg font-extrabold text-slate-800">Skills &amp; Focus Areas</h2>
        <p class="mt-1 text-sm text-slate-500">Technologies and product areas demonstrated in <?= e($pharmacy['pharmacy_name']) ?>.</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <div class="box-hover rounded-xl border border-slate-200 bg-slate-50 p-4">
            <i class="fa-solid fa-code text-xl text-indigo-700"></i>
            <h3 class="mt-2 font-bold text-slate-800">PHP Development</h3>
            <p class="mt-1 text-xs leading-5 text-slate-600">Server-rendered web applications and backend workflows.</p>
          </div>
          <div class="box-hover rounded-xl border border-slate-200 bg-slate-50 p-4">
            <i class="fa-solid fa-database text-xl text-sky-700"></i>
            <h3 class="mt-2 font-bold text-slate-800">Data Architecture</h3>
            <p class="mt-1 text-xs leading-5 text-slate-600">PDO MySQL, InnoDB transactions, and Excel-compatible CSV reporting.</p>
          </div>
          <div class="box-hover rounded-xl border border-slate-200 bg-slate-50 p-4">
            <i class="fa-solid fa-cash-register text-xl text-emerald-700"></i>
            <h3 class="mt-2 font-bold text-slate-800">Pharmacy POS</h3>
            <p class="mt-1 text-xs leading-5 text-slate-600">Billing, stock, expiry and customer-credit workflows.</p>
          </div>
          <div class="box-hover rounded-xl border border-slate-200 bg-slate-50 p-4">
            <i class="fa-solid fa-shield-halved text-xl text-amber-700"></i>
            <h3 class="mt-2 font-bold text-slate-800">Application Security</h3>
            <p class="mt-1 text-xs leading-5 text-slate-600">Role-based access, secure sessions and audit controls.</p>
          </div>
          <div class="box-hover rounded-xl border border-slate-200 bg-slate-50 p-4 sm:col-span-2">
            <i class="fa-solid fa-mobile-screen-button text-xl text-violet-700"></i>
            <h3 class="mt-2 font-bold text-slate-800">Responsive, Offline-Ready UI</h3>
            <p class="mt-1 text-xs leading-5 text-slate-600">Mobile-friendly interfaces using local assets and practical counter workflows.</p>
          </div>
        </div>
      </section>
    </div>
  </div>
</section>

<?php include 'includes/layout_bottom.php'; ?>
