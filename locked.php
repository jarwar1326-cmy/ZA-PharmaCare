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
  <style>
    body { font-family: 'Instrument Sans', 'Segoe UI', system-ui, sans-serif; background: #f2f9f7; color: #173a36; }
    @keyframes pulseRing { 0%, 100% { transform: scale(1); opacity: 1; } 50% { transform: scale(1.08); opacity: 0.85; } }
    .lock-pulse { animation: pulseRing 2s ease-in-out infinite; }
    body.bg-slate-950 { background: #f2f9f7; }
    body > .max-w-md { background: #fff; color: #173a36; border-color: #c9dfda; border-radius: 16px; box-shadow: 0 8px 24px rgba(14, 80, 72, .08); backdrop-filter: none; }
    .max-w-md > h1 { color: #173a36; }
    .max-w-md input { background: #f2f9f7; border-color: #c9dfda; color: #173a36; border-radius: 12px; }
    html:not(.dark-theme) .max-w-md label { color: #526e69; }
    html:not(.dark-theme) .max-w-md input::placeholder { color: #526e69; opacity: 1; }
    html:not(.dark-theme) .max-w-md form { border-color: #c9dfda; }
    html:not(.dark-theme) .max-w-md .text-rose-400 { color: #9f1239; }
    html:not(.dark-theme) .max-w-md [class~="text-rose-200"],
    html:not(.dark-theme) .max-w-md [class~="text-rose-300/80"],
    html:not(.dark-theme) .max-w-md [class~="text-rose-100"] { color: #881337; }
    html:not(.dark-theme) .max-w-md [class~="bg-rose-500/20"],
    html:not(.dark-theme) .max-w-md [class~="bg-rose-500/15"],
    html:not(.dark-theme) .max-w-md [class~="bg-rose-600/30"] { background-color: #fff1f2; }
    .max-w-md a.bg-emerald-600 { background: #09675f; }
    .max-w-md a.bg-emerald-600:hover { background: #075e57; }
    .max-w-md button[type="submit"] { background: #09675f; color: #fff; }
    .max-w-md button[type="submit"]:hover { background: #075e57; }
    html.dark-theme body,
    html.dark-theme body.bg-slate-950 { background: #101b19; color: #e9f5f2; }
    html.dark-theme body > .max-w-md { background: #182522; color: #e9f5f2; border-color: #416d65; }
    html.dark-theme .max-w-md > h1 { color: #e9f5f2; }
    html.dark-theme .max-w-md input { background: #131e1c; border-color: #416d65; color: #e9f5f2; }
  </style>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>" />
</head>
<body class="min-h-screen bg-slate-950 flex items-center justify-center p-4 text-white">
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>

  <div class="max-w-md w-full bg-white/[0.06] backdrop-blur-2xl border border-rose-500/30 rounded-3xl p-8 shadow-2xl text-center">
    <div class="w-20 h-20 mx-auto rounded-full bg-rose-500/20 border-2 border-rose-500 flex items-center justify-center text-rose-400 text-3xl mb-5 lock-pulse">
      <i class="fa-solid fa-shield-halved"></i>
    </div>

    <h1 class="text-2xl font-extrabold text-white">Website Access Restricted</h1>
    <p class="text-xs uppercase tracking-widest text-rose-400 font-bold mt-1"><?= e($pharmacy['pharmacy_name']) ?> Security Lock</p>

    <div class="bg-rose-500/15 border border-rose-400/30 rounded-2xl p-4 text-xs text-rose-200 my-5 text-left space-y-1">
      <p><b>Reason:</b> <?= e($sec['lock_reason'] ?? 'Admin password or role was modified') ?></p>
      <p><b>Locked At:</b> <?= e($sec['locked_at'] ?? date('Y-m-d H:i:s')) ?></p>
      <p class="text-rose-300/80 pt-1">An alert has been triggered to the Software Developer. Website will remain paused until the Developer approves access.</p>
    </div>

    <?php if ($error): ?>
      <div class="bg-rose-600/30 border border-rose-400 text-rose-100 px-4 py-2.5 rounded-xl text-xs mb-4 font-semibold">
        <i class="fa-solid fa-circle-xmark mr-1"></i> <?= e($error) ?>
      </div>
    <?php endif; ?>

    <!-- Notify Developer via WhatsApp -->
    <a href="<?= e($waLink) ?>" target="_blank"
      class="flex items-center justify-center gap-2 w-full bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-3 rounded-xl text-sm mb-5 shadow-lg transition">
      <i class="fa-brands fa-whatsapp text-lg"></i> Notify Developer for Approval
    </a>

    <!-- Developer Master Key / Approval Code Form -->
    <form method="POST" class="space-y-3 text-left border-t border-white/10 pt-5">
      <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider">Developer Approval Code / Master Key</label>
      <input type="password" name="approval_code" required placeholder="Enter code provided by developer"
        class="w-full bg-white/10 border border-white/20 rounded-xl px-4 py-3 text-sm text-white placeholder-white/40 focus:outline-none focus:border-emerald-400">
      <button type="submit" class="w-full bg-white text-slate-950 hover:bg-slate-200 font-extrabold py-3 rounded-xl text-sm transition">
        <i class="fa-solid fa-unlock mr-1"></i> Verify &amp; Unlock Website
      </button>
    </form>
  </div>

</body>
</html>