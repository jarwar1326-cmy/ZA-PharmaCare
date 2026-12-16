<?php
require_once 'config.php';
requireLogin();
$pharmacy = getPharmacySettings($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="refresh" content="2;url=index.php">
  <title>Welcome | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>">
  <style>
    body.welcome-screen {
      min-height: 100vh;
      overflow: hidden;
      color: #fff;
      background: linear-gradient(135deg, #064e49 0%, #0e7e75 55%, #139188 100%);
    }
    .welcome-card {
      animation: welcome-enter 420ms ease-out both;
    }
    .welcome-progress {
      width: 0;
      animation: welcome-progress 2s linear forwards;
    }
    @keyframes welcome-enter {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes welcome-progress { to { width: 100%; } }
  </style>
  <script>
    window.setTimeout(() => window.location.replace('index.php'), 2000);
  </script>
</head>
<body class="welcome-screen grid min-h-screen place-items-center p-5">
  <main class="welcome-card relative z-10 w-full max-w-xl text-center" aria-live="polite">
    <div class="mx-auto grid h-20 w-20 place-items-center rounded-2xl border border-white/30 bg-white/15 text-3xl shadow-lg">
      <i class="fa-solid fa-kit-medical" aria-hidden="true"></i>
    </div>
    <h1 class="mt-6 text-3xl font-extrabold sm:text-4xl">Welcome to <?= e($pharmacy['pharmacy_name']) ?></h1>
    <p class="mt-2 text-sm text-white/80">Pharmacy Management Software</p>
    <div class="mx-auto mt-6 inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2 text-sm">
      <i class="fa-solid fa-circle-user" aria-hidden="true"></i>
      <span>Welcome, <strong><?= e($_SESSION['user_name'] ?? '') ?></strong></span>
    </div>
    <p class="mt-8 text-xs font-semibold text-white/70">Opening workspace...</p>
    <div class="mx-auto mt-3 h-1.5 w-full max-w-sm overflow-hidden rounded-full bg-white/20" role="progressbar" aria-label="Opening software" aria-valuemin="0" aria-valuemax="100">
      <div class="welcome-progress h-full rounded-full bg-white"></div>
    </div>
  </main>
</body>
</html>
