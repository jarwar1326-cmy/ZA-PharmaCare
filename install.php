<?php
require_once 'config.php';

if (isAppInstalled($pdo)) {
    header('Location: login.php');
    exit;
}

if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['install_csrf'];
$error = '';
$step = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $error = 'Security validation failed. Refresh the page and try again.';
    } else {
        $pharmacyName = trim((string)($_POST['pharmacy_name'] ?? ''));
        $tagline = trim((string)($_POST['tagline'] ?? '')) ?: 'Smart Pharmacy Suite';
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $licenseNo = trim((string)($_POST['license_no'] ?? ''));
        $adminName = trim((string)($_POST['admin_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
        $acceptedTerms = isset($_POST['accept_terms']);
        $acceptedPrivacy = isset($_POST['accept_privacy']);

        if ($pharmacyName === '' || $address === '' || $adminName === '' || $username === '' || $password === '') {
            $error = 'Please complete all required setup fields.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
            $error = 'Username must be 3-40 characters and contain only letters, numbers, dots, underscores or hyphens.';
        } elseif (strlen($password) < 8) {
            $error = 'Admin password must be at least 8 characters.';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Password and confirmation do not match.';
        } elseif (!$acceptedTerms || !$acceptedPrivacy) {
            $error = 'You must accept both Terms & Conditions and the Privacy Policy.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE pharmacy_settings SET pharmacy_name=?, tagline=?, phone=?, address=?, license_no=? WHERE id=1')
                    ->execute([$pharmacyName, $tagline, $phone ?: null, $address, $licenseNo ?: null]);
                $pdo->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, 'Admin')")
                    ->execute([$adminName, $username, password_hash($password, PASSWORD_DEFAULT)]);
                $pdo->prepare("INSERT INTO security_logs (event_type, details, ip_address) VALUES ('INSTALL_COMPLETED', ?, ?)")
                    ->execute(['Fresh software setup completed; Terms and Privacy accepted.', $_SERVER['REMOTE_ADDR'] ?? 'Unknown']);
                $pdo->commit();

                $marker = [
                    'installed_at' => date('c'),
                    'pharmacy_name' => $pharmacyName,
                    'admin_username' => $username,
                    'terms_accepted' => true,
                    'privacy_accepted' => true
                ];
                if (file_put_contents(APP_INSTALL_MARKER, json_encode($marker, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX) === false) {
                    throw new RuntimeException('Could not create the installation marker.');
                }
                @chmod(APP_INSTALL_MARKER, 0600);
                session_regenerate_id(true);
                header('Location: login.php?installed=1');
                exit;
            } catch (Throwable $setupError) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Installation failed: ' . $setupError->getMessage();
            }
        }
    }
}

$requirements = [
    'PHP 8 or newer' => PHP_VERSION_ID >= 80000,
    'PDO MySQL extension' => extension_loaded('pdo_mysql'),
    'ZIP extension (backup/restore)' => extension_loaded('zip'),
    'Database folder writable' => is_writable(__DIR__ . '/database'),
    'Uploads folder writable' => is_writable(__DIR__ . '/uploads'),
];
$allReady = !in_array(false, $requirements, true);
$pharmacy = getPharmacySettings($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Software Installation | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
  <script src="assets/js/theme.js"></script>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>">
</head>
<body class="min-h-screen bg-[#F8FAFC] p-4 md:p-8">
  <main class="max-w-5xl mx-auto">
    <div class="grid md:grid-cols-[280px_1fr] overflow-hidden rounded-2xl border border-[#CBD5E1] bg-white">
      <aside class="bg-[#1E1B4B] p-6 md:p-8 text-white">
        <div class="w-12 h-12 rounded-xl bg-[#4F46E5] grid place-items-center text-xl"><i class="fa-solid fa-kit-medical"></i></div>
        <h1 class="mt-5 text-2xl font-bold"><?= e($pharmacy['pharmacy_name']) ?></h1>
        <p class="mt-2 text-sm text-[#C7D2FE]">Complete software installation</p>
        <div class="mt-8 space-y-4 text-sm">
          <div class="flex gap-3 items-center"><span class="w-7 h-7 rounded-full bg-white text-[#1E1B4B] grid place-items-center font-bold">1</span><span>System requirements</span></div>
          <div class="flex gap-3 items-center"><span class="w-7 h-7 rounded-full bg-[#2E296B] text-[#C7D2FE] grid place-items-center font-bold">2</span><span>Pharmacy &amp; admin details</span></div>
          <div class="flex gap-3 items-center"><span class="w-7 h-7 rounded-full bg-[#2E296B] text-[#C7D2FE] grid place-items-center font-bold">3</span><span>License acceptance</span></div>
        </div>
      </aside>

      <section class="p-5 md:p-8">
        <div class="flex items-center justify-between gap-4">
          <div>
            <div class="text-xs font-bold uppercase tracking-widest text-[#4F46E5]">Initial Setup</div>
            <h2 class="mt-1 text-xl font-bold text-[#0F172A]">Configure this installation</h2>
          </div>
          <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch theme"><i class="fa-solid fa-moon" data-theme-icon="dark"></i><i class="fa-solid fa-sun hidden" data-theme-icon="light"></i></button>
        </div>

        <?php if ($error): ?>
          <div class="mt-5 rounded-xl border border-rose-200 bg-[#FFE4E6] p-3 text-sm text-[#9F1239]"><i class="fa-solid fa-circle-exclamation mr-2"></i><?= e($error) ?></div>
        <?php endif; ?>

        <div class="mt-6 grid gap-3">
          <?php foreach ($requirements as $name => $ok): ?>
            <div class="flex items-center justify-between rounded-xl border border-[#CBD5E1] px-4 py-3 text-sm">
              <span class="font-semibold text-slate-700"><?= e($name) ?></span>
              <span class="<?= $ok ? 'text-[#059669]' : 'text-[#E11D48]' ?> font-bold">
                <i class="fa-solid <?= $ok ? 'fa-circle-check' : 'fa-circle-xmark' ?> mr-1"></i><?= $ok ? 'Ready' : 'Required' ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>

        <form method="POST" class="mt-7 grid gap-4">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <div class="grid md:grid-cols-2 gap-4">
            <label class="text-sm font-semibold text-slate-700">Pharmacy Name *
              <input name="pharmacy_name" required value="<?= e($_POST['pharmacy_name'] ?? '') ?>" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-[#F1F5F9] px-3 py-2.5 text-sm">
            </label>
            <label class="text-sm font-semibold text-slate-700">Tagline
              <input name="tagline" value="<?= e($_POST['tagline'] ?? 'Smart Pharmacy Suite') ?>" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-[#F1F5F9] px-3 py-2.5 text-sm">
            </label>
            <label class="text-sm font-semibold text-slate-700">Phone
              <input name="phone" value="<?= e($_POST['phone'] ?? '') ?>" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-[#F1F5F9] px-3 py-2.5 text-sm">
            </label>
            <label class="text-sm font-semibold text-slate-700">DRAP License
              <input name="license_no" value="<?= e($_POST['license_no'] ?? '') ?>" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-[#F1F5F9] px-3 py-2.5 text-sm">
            </label>
          </div>
          <label class="text-sm font-semibold text-slate-700">Pharmacy Address *
            <textarea name="address" required rows="2" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-[#F1F5F9] px-3 py-2.5 text-sm"><?= e($_POST['address'] ?? '') ?></textarea>
          </label>

          <div class="rounded-xl border border-[#CBD5E1] bg-[#F8FAFC] p-4">
            <h3 class="font-bold text-[#0F172A]">Administrator Account</h3>
            <div class="mt-4 grid md:grid-cols-2 gap-4">
              <label class="text-sm font-semibold text-slate-700">Full Name *
                <input name="admin_name" required value="<?= e($_POST['admin_name'] ?? '') ?>" autocomplete="name" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2.5 text-sm">
              </label>
              <label class="text-sm font-semibold text-slate-700">Username *
                <input name="username" required value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" autocapitalize="none" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2.5 text-sm">
              </label>
              <label class="text-sm font-semibold text-slate-700">Password * <span class="font-normal text-slate-500">(minimum 8)</span>
                <input type="password" name="password" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2.5 text-sm">
              </label>
              <label class="text-sm font-semibold text-slate-700">Confirm Password *
                <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2.5 text-sm">
              </label>
            </div>
          </div>

          <div class="grid gap-3 text-sm text-slate-700">
            <label class="flex gap-3"><input type="checkbox" name="accept_terms" required class="mt-1 accent-[#4F46E5]"><span>I accept the <a href="terms.php" target="_blank" rel="noopener noreferrer" class="font-bold text-[#4F46E5]">Terms &amp; Conditions</a>.</span></label>
            <label class="flex gap-3"><input type="checkbox" name="accept_privacy" required class="mt-1 accent-[#4F46E5]"><span>I accept the <a href="privacy.php" target="_blank" rel="noopener noreferrer" class="font-bold text-[#4F46E5]">Privacy Policy</a>.</span></label>
          </div>

          <button type="submit" <?= $allReady ? '' : 'disabled' ?> class="mt-2 rounded-full bg-[#4F46E5] hover:bg-[#3730A3] px-6 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 transition">
            <i class="fa-solid fa-download mr-2"></i>Complete Installation
          </button>
        </form>
      </section>
    </div>
  </main>
</body>
</html>
