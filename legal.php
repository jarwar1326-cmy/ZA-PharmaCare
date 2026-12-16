<?php
require_once 'config.php';
$pharmacy = getPharmacySettings($pdo);
$backUrl = isAppInstalled($pdo) ? 'login.php' : 'install.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Terms &amp; Privacy | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>">
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 p-4 md:p-8">
  <main class="max-w-4xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-sm p-6 md:p-10">
    <a href="<?= e($backUrl) ?>" class="text-teal-700 text-sm font-bold"><i class="fa-solid fa-arrow-left mr-2"></i>Back</a>
    <header class="mt-5">
      <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl bg-teal-700 text-white grid place-items-center"><i class="fa-solid fa-file-contract"></i></div>
        <div>
          <h1 class="text-2xl font-extrabold">Terms &amp; Privacy</h1>
          <p class="text-sm text-slate-500"><?= e($pharmacy['pharmacy_name']) ?> &bull; Last updated: <?= date('d M Y') ?></p>
        </div>
      </div>
      <nav aria-label="Legal sections" class="mt-6 flex flex-wrap gap-2">
        <a href="#terms" class="rounded-lg border border-teal-200 px-3 py-2 text-sm font-bold text-teal-800 hover:bg-teal-50">Terms &amp; Conditions</a>
        <a href="#privacy" class="rounded-lg border border-teal-200 px-3 py-2 text-sm font-bold text-teal-800 hover:bg-teal-50">Privacy Policy</a>
      </nav>
    </header>

    <section id="terms" class="mt-8 scroll-mt-6 space-y-6 text-sm leading-7 text-slate-600">
      <div class="border-b border-slate-200 pb-3">
        <p class="text-xs font-bold uppercase tracking-widest text-teal-700">Section 1</p>
        <h2 class="text-xl font-extrabold text-slate-800">Terms &amp; Conditions</h2>
      </div>
      <section><h3 class="text-lg font-bold text-slate-800">1. Authorized Use</h3><p><?= e($pharmacy['pharmacy_name']) ?> is licensed for authorized pharmacy operations, including medicine inventory, POS billing, sales records, customer credit, and reports. Users must have permission from the pharmacy owner or administrator.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">2. Account Responsibility</h3><p>Users are responsible for keeping login credentials confidential and for all actions performed with their accounts. Administrators must review user roles and immediately disable unused or unauthorized accounts.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">3. Pharmacy and Drug Compliance</h3><p>Licensed pharmacy staff remain responsible for professional checks, prescriptions, controlled medicines, expiry control, DRAP requirements, FBR invoicing, and applicable Pakistani law. The software is an operational tool and does not replace professional judgment.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">4. Data and Backups</h3><p>The administrator is responsible for regular database and Excel backups, secure storage, restoration testing, and protection from unauthorized access or loss. This CSV-backed deployment is intended for local/small pharmacy use and should not be treated as a substitute for a managed database unless specifically deployed as one.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">5. Security</h3><p>Unauthorized credential changes, role escalation, redistribution, or attempts to bypass security controls are prohibited. Security locks, audit logs, and approval processes must not be bypassed.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">6. Limitation</h3><p>The software is provided without guarantees against misuse, hardware failure, power loss, corrupt backups, or data loss. The licensed pharmacy operator remains responsible for operational procedures and external compliance obligations.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">7. Contact</h3><p>For software support or licensing questions, contact the developer using the details shown in the application.</p></section>
    </section>

    <section id="privacy" class="mt-12 scroll-mt-6 space-y-6 text-sm leading-7 text-slate-600">
      <div class="border-b border-slate-200 pb-3">
        <p class="text-xs font-bold uppercase tracking-widest text-teal-700">Section 2</p>
        <h2 class="text-xl font-extrabold text-slate-800">Privacy Policy</h2>
      </div>
      <section><h3 class="text-lg font-bold text-slate-800">1. Information Stored</h3><p><?= e($pharmacy['pharmacy_name']) ?> stores pharmacy configuration, staff accounts, medicine records, sales and invoice details, supplier records, customer/contact information, Udhar/Khata ledgers, and security audit events needed to operate the software.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">2. Purpose of Processing</h3><p>Information is used for billing, inventory control, customer service, credit tracking, regulatory reporting, software administration, backup and restore, and security monitoring.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">3. Password and Session Security</h3><p>Passwords are stored as bcrypt hashes. Sign-in sessions are server-side PHP sessions and should be used only on approved devices. Staff should use unique passwords and sign out when a shared workstation is not in use.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">4. Local Storage and Backups</h3><p>Database records are stored locally in CSV files and an SQLite in-memory model for each request. Exported CSV and ZIP backups may contain sensitive personal and financial information and must be encrypted or physically secured when moved.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">5. Access Control</h3><p>Application roles restrict POS, inventory, administrative, customer, reporting, and backup functions. Administrators are responsible for granting the minimum access required and reviewing security logs.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">6. Sharing and Retention</h3><p>Data is not intentionally shared through the application except by exports, print/PDF actions, configured notifications, or user-created reports. The pharmacy defines its own retention period and should delete or archive records according to applicable law and professional obligations.</p></section>
      <section><h3 class="text-lg font-bold text-slate-800">7. User Responsibilities</h3><p>Users must obtain required consent, maintain accurate records, restrict access to screens and printed invoices, and report suspected unauthorized access to the pharmacy administrator or software support contact.</p></section>
    </section>
  </main>
</body>
</html>
