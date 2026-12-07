<?php
require_once 'config.php';
$token = trim($_GET['token'] ?? '');
$sec = $pdo->query("SELECT * FROM system_security WHERE id = 1")->fetch();

$unlocked = false;
if ($token !== '' && $sec && strtoupper($token) === strtoupper((string)$sec['unlock_token'])) {
    $pdo->prepare("UPDATE system_security SET is_locked = 0, unlock_token = NULL, lock_reason = NULL WHERE id = 1")->execute();
    $pdo->prepare("INSERT INTO security_logs (event_type, details, ip_address) VALUES ('UNLOCKED_LINK', 'Unlocked via 1-Click Developer Link', ?)")
        ->execute([$_SERVER['REMOTE_ADDR'] ?? 'Unknown']);
    $unlocked = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Developer Approval</title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css" />
  <script src="assets/js/theme.js"></script>
  <style>
    body { font-family: 'Instrument Sans', 'Segoe UI', system-ui, sans-serif; background: #fff8f2; color: #2b1b12; }
    body.bg-slate-950 { background: #fff8f2; }
    body > .max-w-sm { background: #fff; color: #2b1b12; border-color: #ead2c2; border-radius: 16px; box-shadow: 0 8px 24px rgba(90, 45, 16, .08); }
    .max-w-sm h2 { color: #2b1b12; }
    .max-w-sm p { color: #5f4637; }
    .max-w-sm a { background: #b94700; color: #fff; }
    .max-w-sm a:hover { background: #963b00; }
    html.dark-theme body,
    html.dark-theme body.bg-slate-950 { background: #15100d; color: #fff1e5; }
    html.dark-theme body > .max-w-sm { background: #211812; color: #fff1e5; border-color: #79563f; }
    html.dark-theme .max-w-sm h2 { color: #fff1e5; }
    html.dark-theme .max-w-sm p { color: #ddc1ac; }
  </style>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>" />
</head>
<body class="min-h-screen bg-slate-950 text-white flex items-center justify-center p-4">
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>
  <div class="max-w-sm w-full bg-white/10 border border-white/15 rounded-3xl p-8 text-center">
    <?php if ($unlocked): ?>
      <div class="w-16 h-16 mx-auto bg-emerald-500/20 text-emerald-400 rounded-full flex items-center justify-center text-3xl mb-4"><i class="fa-solid fa-circle-check"></i></div>
      <h2 class="text-xl font-bold">Website Approved &amp; Unlocked!</h2>
      <p class="text-xs text-slate-300 mt-2 mb-6">The pharmacy software is now active again.</p>
      <a href="login.php" class="block w-full bg-emerald-500 text-slate-950 font-bold py-3 rounded-xl text-sm">Go to Login</a>
    <?php else: ?>
      <div class="w-16 h-16 mx-auto bg-rose-500/20 text-rose-400 rounded-full flex items-center justify-center text-3xl mb-4"><i class="fa-solid fa-circle-xmark"></i></div>
      <h2 class="text-xl font-bold">Invalid or Expired Token</h2>
      <p class="text-xs text-slate-300 mt-2 mb-6">Use your Master Key on the lock screen.</p>
      <a href="locked.php" class="block w-full bg-white/20 text-white font-bold py-3 rounded-xl text-sm">Back to Lock Screen</a>
    <?php endif; ?>
  </div>
</body>
</html>