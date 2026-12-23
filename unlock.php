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
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>" />
</head>
<body class="min-h-screen bg-[#F8FAFC] text-[#0F172A] flex items-center justify-center p-4">
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>
  <div class="max-w-sm w-full bg-white border border-[#CBD5E1] rounded-2xl p-8 text-center">
    <?php if ($unlocked): ?>
      <div class="w-16 h-16 mx-auto bg-[#D1FAE5] text-[#059669] rounded-full flex items-center justify-center text-3xl mb-4"><i class="fa-solid fa-circle-check"></i></div>
      <h2 class="text-xl font-bold text-[#0F172A]">Website Approved &amp; Unlocked!</h2>
      <p class="text-xs text-slate-500 mt-2 mb-6">The pharmacy software is now active again.</p>
      <a href="login.php" class="block w-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold py-3 rounded-full text-sm transition">Go to Login</a>
    <?php else: ?>
      <div class="w-16 h-16 mx-auto bg-[#FFE4E6] text-[#E11D48] rounded-full flex items-center justify-center text-3xl mb-4"><i class="fa-solid fa-circle-xmark"></i></div>
      <h2 class="text-xl font-bold text-[#0F172A]">Invalid or Expired Token</h2>
      <p class="text-xs text-slate-500 mt-2 mb-6">Use your Master Key on the lock screen.</p>
      <a href="locked.php" class="block w-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold py-3 rounded-full text-sm transition">Back to Lock Screen</a>
    <?php endif; ?>
  </div>
</body>
</html>
