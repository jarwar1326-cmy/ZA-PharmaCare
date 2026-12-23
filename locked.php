<?php
require_once 'config.php';
$pharmacy = getPharmacySettings($pdo);
$sec = $pdo->query("SELECT * FROM system_security WHERE id = 1")->fetch();

if (!$sec || (int)$sec['is_locked'] === 0) {
    header("Location: login.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['approval_code'] ?? '');
    if ($code !== '' && ($code === DEV_MASTER_KEY || strtoupper($code) === strtoupper((string)$sec['unlock_token']))) {
        $pdo->prepare("UPDATE system_security SET is_locked = 0, unlock_token = NULL, lock_reason = NULL WHERE id = 1")->execute();
        $pdo->prepare("INSERT INTO security_logs (event_type, details, ip_address) VALUES ('UNLOCKED', 'Website approved & unlocked by Developer', ?)")
            ->execute([$_SERVER['REMOTE_ADDR'] ?? 'Unknown']);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Website Approved & Unlocked by Developer!'];
        header("Location: login.php");
        exit;
    } else {
        $error = "Invalid Developer Approval Code or Master Key!";
    }
}

$waText = urlencode("Security Lock Alert on " . $pharmacy['pharmacy_name'] . "!\nReason: " . ($sec['lock_reason'] ?? 'Admin credential changed') . "\nPlease send Approval Code to unlock the website.");
$waLink = "https://wa.me/" . DEV_PHONE . "?text=" . $waText;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Website Restricted | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css" />
  <script src="assets/js/theme.js"></script>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>" />
  <style>
    @keyframes pulseRing { 0%, 100% { transform: scale(1); opacity: 1; } 50% { transform: scale(1.06); opacity: 0.85; } }
    .lock-pulse { animation: pulseRing 2s ease-in-out infinite; }
  </style>
</head>
<body class="min-h-screen bg-[#F8FAFC] flex items-center justify-center p-4 text-[#0F172A]">
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>

  <div class="max-w-md w-full bg-white border border-[#CBD5E1] rounded-2xl p-8 text-center">
    <div class="w-20 h-20 mx-auto rounded-full bg-[#FFE4E6] border-2 border-[#E11D48] flex items-center justify-center text-[#E11D48] text-3xl mb-5 lock-pulse">
      <i class="fa-solid fa-shield-halved"></i>
    </div>

    <h1 class="text-2xl font-bold text-[#0F172A]">Website Access Restricted</h1>
    <p class="text-xs uppercase tracking-widest text-[#E11D48] font-bold mt-1"><?= e($pharmacy['pharmacy_name']) ?> Security Lock</p>

    <div class="bg-[#FFE4E6] border border-rose-200 rounded-xl p-4 text-xs text-[#9F1239] my-5 text-left space-y-1">
      <p><b>Reason:</b> <?= e($sec['lock_reason'] ?? 'Admin password or role was modified') ?></p>
      <p><b>Locked At:</b> <?= e($sec['locked_at'] ?? date('Y-m-d H:i:s')) ?></p>
      <p class="pt-1 opacity-90">An alert has been triggered to the Software Developer. Website will remain paused until the Developer approves access.</p>
    </div>

    <?php if ($error): ?>
      <div class="bg-[#FFE4E6] border border-[#E11D48] text-[#9F1239] px-4 py-2.5 rounded-xl text-xs mb-4 font-semibold">
        <i class="fa-solid fa-circle-xmark mr-1"></i> <?= e($error) ?>
      </div>
    <?php endif; ?>

    <a href="<?= e($waLink) ?>" target="_blank"
      class="flex items-center justify-center gap-2 w-full bg-[#059669] hover:bg-[#065F46] text-white font-bold py-3 rounded-full text-sm mb-5 transition">
      <i class="fa-brands fa-whatsapp text-lg"></i> Notify Developer for Approval
    </a>

    <form method="POST" class="space-y-3 text-left border-t border-[#CBD5E1] pt-5">
      <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Developer Approval Code / Master Key</label>
      <input type="password" name="approval_code" required placeholder="Enter code provided by developer"
        class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-4 py-3 text-sm text-[#0F172A] focus:outline-none focus:border-[#4F46E5]">
      <button type="submit" class="w-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold py-3 rounded-full text-sm transition">
        <i class="fa-solid fa-unlock mr-1"></i> Verify &amp; Unlock Website
      </button>
    </form>
  </div>

</body>
</html>
