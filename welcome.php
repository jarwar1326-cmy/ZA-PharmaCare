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
      background: linear-gradient(135deg, #1e1b4b 0%, #3730a3 55%, #4f46e5 100%);
    }
    .welcome-card {
      animation: welcome-enter 220ms cubic-bezier(0.2, 0, 0, 1) both;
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
    <div class="mx-auto grid h-20 w-20 place-items-center rounded-2xl border border-indigo-300/30 bg-[#4F46E5]/50 text-3xl">
      <i class="fa-solid fa-kit-medical" aria-hidden="true"></i>
    </div>
    <h1 class="mt-6 text-3xl font-bold sm:text-4xl text-white">Welcome to <?= e($pharmacy['pharmacy_name']) ?></h1>
    <p class="mt-2 text-sm text-[#C7D2FE]">Pharmacy Management Software</p>
    <div class="mx-auto mt-6 inline-flex items-center gap-2 rounded-full border border-indigo-300/30 bg-white/10 px-4 py-2 text-sm text-white">
      <i class="fa-solid fa-circle-user text-[#A5B4FC]" aria-hidden="true"></i>
      <span>Welcome, <strong><?= e($_SESSION['user_name'] ?? '') ?></strong></span>
    </div>
    <p class="mt-8 text-xs font-semibold text-[#C7D2FE]">Opening workspace...</p>
    <div class="mx-auto mt-3 h-1.5 w-full max-w-sm overflow-hidden rounded-full bg-white/20" role="progressbar" aria-label="Opening software" aria-valuemin="0" aria-valuemax="100">
      <div class="welcome-progress h-full rounded-full bg-white"></div>
    </div>
  </main>
</body>
</html>
