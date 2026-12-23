<?php
require_once 'config.php';
checkSystemLock($pdo);
$pharmacy = getPharmacySettings($pdo);

if (!empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$stmt = $pdo->query("SELECT COUNT(*) FROM users");
if ($stmt->fetchColumn() == 0) {
    $defaultPassword = getenv('ZA_ADMIN_PASSWORD') ?: '';
    if ($defaultPassword !== '') {
        $hash = password_hash($defaultPassword, PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)")
            ->execute(['Administrator', 'admin', $hash, 'Admin']);
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['accept_legal'])) {
        $error = 'Please accept the Terms & Conditions before signing in.';
    } else {
        $userInput = trim($_POST['username'] ?? '');
        $passInput = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$userInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($passInput, $user['password']) && in_array($user['role'], ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['show_stock_alert'] = true;
            header("Location: welcome.php");
            exit;
        } else {
            $error = $user && password_verify($passInput, $user['password'])
                ? "This account has no valid access role. Contact an administrator."
                : "Invalid username or password!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sign In | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css" />
  <script src="assets/js/theme.js"></script>
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime(__DIR__ . '/assets/css/theme.css') ?>" />
  <style>
    :root { --login-primary: #4f46e5; --login-outline: #cbd5e1; }
    body { position: relative; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 40px 24px; font-family: 'Geist', 'Segoe UI Variable', 'Segoe UI', system-ui, sans-serif; background: radial-gradient(ellipse at 8% 8%, rgba(79,70,229,.12), transparent 38%), radial-gradient(ellipse at 94% 92%, rgba(14,116,144,.12), transparent 36%), #f8fafc; color: #0f172a; }
    body::before { position: fixed; inset: 0; z-index: -1; background-image: radial-gradient(rgba(79,70,229,.12) .7px, transparent .7px); background-size: 22px 22px; content: ""; mask-image: linear-gradient(135deg, #000 0%, transparent 62%); pointer-events: none; }
    @keyframes loginEnter { from { opacity: 0; transform: translateY(14px) scale(.99); } to { opacity: 1; transform: translateY(0) scale(1); } }
    @keyframes developerEnter { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes loginContentEnter { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    .login-shell { width: min(1160px, 100%); min-height: min(720px, calc(100vh - 80px)); display: grid; grid-template-columns: 1.04fr .96fr; overflow: hidden; border: 1px solid #cbd5e1; border-radius: 24px; background: #fff; box-shadow: 0 24px 64px rgba(30, 27, 75, .12), 0 4px 12px rgba(15,23,42,.04); animation: loginEnter 280ms cubic-bezier(.2,0,0,1) both; }
    .login-about { position: relative; display: flex; flex-direction: column; justify-content: space-between; gap: 42px; overflow: hidden; padding: clamp(34px, 5vw, 64px); color: #fff; background: radial-gradient(circle at 88% 12%, rgba(124,58,237,.35), transparent 32%), radial-gradient(circle at 12% 95%, rgba(14,116,144,.32), transparent 36%), linear-gradient(145deg, #1e1b4b 0%, #3730a3 52%, #4f46e5 100%); }
    .login-about::before, .login-about::after { position: absolute; content: ""; border: 1px solid rgba(255,255,255,.12); border-radius: 50%; pointer-events: none; }
    .login-about::before { width: 360px; height: 360px; right: -170px; top: -160px; }
    .login-about::after { width: 280px; height: 280px; left: -150px; bottom: -155px; }
    .about-brand, .about-copy, .feature-list, .developer-card { position: relative; z-index: 1; }
    .about-brand { display: flex; align-items: center; gap: 14px; }
    .about-brand img, .brand-mark { width: 52px; height: 52px; flex: 0 0 auto; border-radius: 14px; object-fit: cover; }
    .brand-mark { display: grid; place-items: center; border: 1px solid rgba(224,231,255,.28); color: #fff; background: rgba(79,70,229,.45); font-size: 23px; }
    .about-brand-name { font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 700; letter-spacing: -.2px; }
    .about-brand-tagline { margin-top: 3px; color: #c7d2fe; font-size: 11px; }
    .about-copy { max-width: 500px; }
    .about-eyebrow { display: inline-flex; align-items: center; gap: 8px; padding: 7px 13px; border: 1px solid rgba(199,210,254,.3); border-radius: 9999px; background: rgba(255,255,255,.1); color: #e0e7ff; font-size: 11px; font-weight: 600; }
    .about-copy h1 { margin: 20px 0 14px; color: #fff; font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif; font-size: clamp(34px, 4.2vw, 48px); font-weight: 700; line-height: 1.06; letter-spacing: -0.5px; }
    .about-copy p { max-width: 440px; color: #e0e7ff; font-size: 14px; line-height: 1.7; }
    .feature-list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .feature-item { min-height: 84px; padding: 14px; border: 1px solid rgba(199,210,254,.2); border-radius: 16px; background: rgba(30,27,75,.38); transition: transform 120ms ease-out, border-color 120ms ease-out, background-color 120ms ease-out; }
    .feature-item:hover { transform: translateY(-2px); border-color: rgba(199,210,254,.45); background: rgba(46,41,107,.65); }
    .feature-item i { display: block; margin-bottom: 10px; font-size: 16px; }
    .feature-item:nth-child(1) i { color: #67e8f9; }
    .feature-item:nth-child(2) i { color: #a5b4fc; }
    .feature-item:nth-child(3) i { color: #fcd34d; }
    .feature-item span { color: #f8fafc; font-size: 12px; font-weight: 600; }
    .developer-card { display: flex; align-items: center; gap: 14px; padding: 16px; border: 1px solid rgba(199,210,254,.22); border-radius: 16px; background: rgba(15, 23, 42, .35); animation: developerEnter 240ms 80ms ease-out both; }
    .developer-mark { display: grid; width: 42px; height: 42px; flex: 0 0 auto; place-items: center; border-radius: 12px; background: rgba(79,70,229,.4); color: #e0e7ff; }
    .developer-label { color: #c7d2fe; font-size: 10px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
    .developer-name { margin-top: 2px; color: #fff; font-size: 13px; font-weight: 700; }
    .developer-copy { margin-top: 2px; color: #c7d2fe; font-size: 11px; }
    .login-panel { display: flex; flex-direction: column; justify-content: center; padding: clamp(34px, 5vw, 68px); background: #ffffff; }
    .login-heading { max-width: 420px; margin-bottom: 30px; animation: loginContentEnter 220ms 60ms both; }
    .login-heading .eyebrow { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border-radius: 9999px; background: #eef2ff; color: #3730a3; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    .login-heading .eyebrow::before { width: 7px; height: 7px; border-radius: 50%; background: #4f46e5; content: ""; }
    .login-heading h2 { margin-top: 16px; color: #0f172a; font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif; font-size: clamp(30px, 3.2vw, 36px); font-weight: 700; letter-spacing: -0.5px; line-height: 1.1; }
    .login-heading p { margin-top: 8px; color: #475569; font-size: 14px; line-height: 1.6; }
    .login-form { display: grid; gap: 18px; animation: loginContentEnter 220ms 100ms both; }
    .login-label { display: block; margin-bottom: 8px; color: #0f172a; font-size: 13px; font-weight: 600; }
    .login-field { position: relative; }
    .login-field > i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #64748b; transition: color 120ms ease-out; }
    .login-field:focus-within > i { color: #4f46e5; }
    .login-input { width: 100%; min-height: 50px; padding: 12px 46px; border: 1px solid #cbd5e1; border-radius: 12px; background: #f1f5f9; color: #0f172a; font-size: 14px; outline: none; transition: border-color 120ms ease-out, box-shadow 120ms ease-out, background-color 120ms ease-out; }
    .login-input::placeholder { color: #64748b; }
    .login-input:focus { border-color: #4f46e5; background: #fff; box-shadow: 0 0 0 3px rgba(79, 70, 229, .14); }
    .password-toggle { position: absolute; right: 10px; top: 50%; display: grid; width: 34px; height: 34px; place-items: center; transform: translateY(-50%); border-radius: 10px; color: #4f46e5; transition: background-color 120ms ease-out; }
    .password-toggle:hover { background: #eef2ff; }
    .legal-consent { display: flex; align-items: flex-start; gap: 10px; color: #475569; font-size: 12px; line-height: 1.65; cursor: pointer; }
    .legal-checkbox { width: 17px; height: 17px; flex: 0 0 auto; margin: 2px 0 0; accent-color: #4f46e5; cursor: pointer; }
    .legal-consent a { color: #4f46e5; font-weight: 600; text-decoration: underline; text-decoration-color: #a5b4fc; text-underline-offset: 3px; }
    .legal-consent a:hover { color: #3730a3; }
    .login-error { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border: 1px solid #fecdd3; border-radius: 12px; background: #ffe4e6; color: #9f1239; font-size: 13px; }
    .login-submit { display: flex; min-height: 50px; align-items: center; justify-content: center; gap: 10px; border: 0; border-radius: 9999px; background: #4f46e5; color: #fff; font-size: 14px; font-weight: 600; cursor: pointer; transition: background-color 120ms ease-out, transform 120ms ease-out; }
    .login-submit:hover { background: #3730a3; transform: translateY(-1px); }
    .login-submit:active { transform: scale(.98); }
    .login-assurance { display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 18px; color: #475569; font-size: 12px; font-weight: 500; animation: loginContentEnter 220ms 140ms both; }
    .login-assurance i { color: #059669; }
    .theme-toggle-floating { border-radius: 9999px; background: #ffffff; }
    html.dark-theme body { background: #0f172a; color: #f1f5f9; }
    html.dark-theme .login-shell { border-color: #334155; background: #1e293b; box-shadow: 0 24px 64px rgba(0,0,0,.36); }
    html.dark-theme .login-panel { background: #1e293b; }
    html.dark-theme .login-heading h2,
    html.dark-theme .login-label { color: #f1f5f9; }
    html.dark-theme .login-heading p,
    html.dark-theme .legal-consent,
    html.dark-theme .login-assurance { color: #cbd5e1; }
    html.dark-theme .login-heading .eyebrow { background: #1e1b4b; color: #a5b4fc; }
    html.dark-theme .login-heading .eyebrow::before { background: #a5b4fc; }
    html.dark-theme .legal-consent a { color: #a5b4fc; }
    html.dark-theme .login-input { border-color: #334155; background: #020617; color: #f1f5f9; }
    html.dark-theme .login-input::placeholder { color: #94a3b8; }
    html.dark-theme .login-input:focus { border-color: #a5b4fc; background: #020617; box-shadow: 0 0 0 3px rgba(165,180,252,.2); }
    html.dark-theme .login-field > i,
    html.dark-theme .password-toggle { color: #a5b4fc; }
    html.dark-theme .password-toggle:hover { background: #334155; }
    html.dark-theme .login-error { border-color: #9f1239; background: rgba(225,29,72,.2); color: #fda4af; }
    html.dark-theme .theme-toggle-floating { border-color: #334155; background: #1e293b; }
    @media (max-width: 760px) {
      body { align-items: flex-start; padding: 68px 14px 24px; }
      .login-shell { max-width: 540px; min-height: auto; grid-template-columns: 1fr; border-radius: 16px; }
      .login-about { order: 2; gap: 28px; padding: 26px; }
      .login-panel { order: 1; padding: 30px 24px; }
      .about-copy h1 { font-size: 28px; }
      .feature-item { min-height: 70px; padding: 12px; }
    }
    @media (max-width: 420px) {
      .feature-list { gap: 6px; }
      .feature-item { padding: 10px 8px; }
      .feature-item span { font-size: 10px; }
      .login-panel { padding: 26px 18px; }
      .login-about { padding: 22px 18px; }
    }
    body { min-height: 100vh; display: block; padding: 0; overflow-x: hidden; background: #f8fafc; }
    body::before { display: none; }
    .login-shell { width: 100%; max-width: none; min-height: 100vh; min-height: 100svh; grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); overflow: hidden; border: 0; border-radius: 0; box-shadow: none; }
    .login-about { min-width: 0; gap: 24px; padding: clamp(24px, 3vw, 48px); background: #1e1b4b; }
    .login-about::before, .login-about::after { display: none; }
    .showcase-topbar, .showcase-illustration-wrap, .showcase-brand { position: relative; z-index: 1; }
    .showcase-topbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .showcase-counter, .showcase-online { display: inline-flex; min-height: 30px; align-items: center; gap: 8px; border-radius: 9999px; padding: 6px 14px; font-size: 11px; font-weight: 700; }
    .showcase-counter { border: 1px solid rgba(165,180,252,.2); background: rgba(67,56,202,.4); color: #e0e7ff; }
    .showcase-counter i { color: #c7d2fe; }
    .showcase-online { background: #d1fae5; color: #065f46; }
    .showcase-online span { width: 8px; height: 8px; border-radius: 50%; background: #059669; }
    .showcase-illustration-wrap { display: flex; min-height: 0; flex: 1; align-items: center; justify-content: center; padding: 18px 0; }
    .showcase-illustration { display: block; width: min(100%, 520px); max-height: min(56vw, 560px); aspect-ratio: 1; border-radius: 24px; object-fit: cover; box-shadow: 0 20px 60px rgba(2,6,23,.28); animation: loginContentEnter 520ms 80ms both; transition: transform 220ms cubic-bezier(.2,0,0,1), box-shadow 220ms ease-out; }
    .showcase-illustration:hover { transform: scale(1.015); box-shadow: 0 26px 68px rgba(2,6,23,.38); }
    .showcase-brand { display: inline-flex; width: fit-content; max-width: 100%; align-items: center; gap: 12px; padding: 9px 15px; border: 1px solid rgba(165,180,252,.22); border-radius: 16px; background: rgba(67,56,202,.38); animation: developerEnter 320ms 120ms both; }
    .showcase-brand-logo { display: grid; width: 40px; height: 40px; flex: 0 0 auto; place-items: center; overflow: hidden; border-radius: 11px; background: #fff; color: #4f46e5; }
    .showcase-brand-logo img { width: 100%; height: 100%; object-fit: contain; }
    .showcase-brand-logo i { font-size: 19px; }
    .showcase-brand-name { overflow: hidden; color: #fff; font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif; font-size: 14px; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
    .showcase-brand-tagline { margin-top: 2px; color: #c7d2fe; font-size: 10px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; }
    .login-panel { min-width: 0; min-height: 100vh; min-height: 100svh; align-items: center; padding: clamp(28px, 4vw, 60px); background: #fff; }
    .login-panel-inner { width: min(100%, 384px); margin: auto; animation: loginContentEnter 360ms 60ms both; }
    .login-identity { display: flex; flex-direction: column; align-items: center; gap: 10px; margin-bottom: 28px; text-align: center; }
    .login-emblem { display: grid; width: 64px; height: 64px; place-items: center; border: 1px solid #cbd5e1; border-radius: 50%; background: #fff; color: #4f46e5; box-shadow: 0 3px 8px rgba(15,23,42,.12); transition: transform 180ms ease-out, box-shadow 180ms ease-out; }
    .login-identity:hover .login-emblem { transform: translateY(-2px); box-shadow: 0 7px 16px rgba(79,70,229,.18); }
    .login-emblem img { width: 100%; height: 100%; border-radius: 50%; object-fit: contain; padding: 10px; }
    .login-emblem i { font-size: 26px; }
    .login-identity h1 { max-width: 100%; overflow-wrap: anywhere; color: #0f172a; font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif; font-size: 18px; font-weight: 700; line-height: 1.25; text-transform: uppercase; }
    .login-identity p { color: #475569; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    .login-identity-rule { width: 40px; height: 4px; margin-top: 2px; border-radius: 9999px; background: #4f46e5; }
    .login-heading { max-width: none; margin-bottom: 24px; text-align: center; }
    .login-heading .eyebrow { padding: 0; background: transparent; color: #4f46e5; font-size: 11px; letter-spacing: .1em; }
    .login-heading .eyebrow::before { display: none; }
    .login-heading h2 { margin-top: 8px; font-size: clamp(28px, 3vw, 34px); }
    .login-heading p { margin-top: 6px; }
    .login-form { gap: 16px; }
    .login-label { margin-bottom: 7px; font-size: 11px; letter-spacing: .07em; text-transform: uppercase; }
    .login-input { min-height: 48px; background: #eef2ff; }
    .login-input:focus { background: #fff; }
    .password-toggle { cursor: pointer; }
    .legal-consent { font-size: 11px; }
    .login-submit { min-height: 52px; border-radius: 12px; background: #1e1b4b; font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .login-submit:hover { background: #4f46e5; transform: translateY(-2px); box-shadow: 0 8px 18px rgba(79,70,229,.2); }
    .login-assurance { margin-top: 16px; }
    .login-build-footer { margin-top: 28px; color: #475569; text-align: center; }
    .login-build-footer p:first-child { font-family: 'Geist Mono', 'Consolas', monospace; font-size: 10px; font-weight: 700; }
    .login-build-footer p:last-child { margin-top: 3px; color: #4f46e5; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    html.dark-theme body { background: #0f172a; }
    html.dark-theme .login-panel { background: #1e293b; }
    html.dark-theme .login-emblem { border-color: #475569; background: #1e293b; color: #a5b4fc; }
    html.dark-theme .login-identity h1 { color: #f1f5f9; }
    html.dark-theme .login-identity p,
    html.dark-theme .login-build-footer { color: #cbd5e1; }
    html.dark-theme .login-identity-rule { background: #a5b4fc; }
    html.dark-theme .login-heading .eyebrow,
    html.dark-theme .login-build-footer p:last-child { color: #a5b4fc; }
    html.dark-theme .login-input { background: #0f172a; }
    html.dark-theme .login-input:focus { background: #020617; }
    html.dark-theme .login-submit { background: #4338ca; }
    html.dark-theme .login-submit:hover { background: #4f46e5; }
    @media (max-width: 760px) {
      body { padding: 0; }
      .login-shell { max-width: none; grid-template-columns: 1fr; }
      .login-about { order: 1; min-height: 360px; gap: 16px; padding: 24px; }
      .login-panel { order: 2; min-height: auto; padding: 32px 24px 36px; }
      .showcase-illustration-wrap { padding: 8px 0; }
      .showcase-illustration { width: min(100%, 260px); max-height: 260px; border-radius: 18px; }
      .showcase-brand { align-self: flex-start; }
    }
    @media (max-width: 420px) {
      .login-about { min-height: 320px; padding: 18px; }
      .login-panel { padding: 28px 18px 30px; }
      .showcase-topbar { padding-right: 44px; }
      .showcase-counter, .showcase-online { gap: 6px; padding: 6px 9px; font-size: 10px; }
      .showcase-illustration { width: min(100%, 220px); max-height: 220px; }
      .login-identity { margin-bottom: 22px; }
      .login-build-footer { margin-top: 22px; }
    }
    @media (prefers-reduced-motion: reduce) {
      .login-shell, .login-panel-inner, .showcase-illustration, .showcase-brand { animation: none; }
      .showcase-illustration, .showcase-brand, .login-emblem { transition: none; }
    }
  </style>
</head>
<body>
  <button type="button" class="theme-toggle theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
    <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
    <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
  </button>
  <main class="login-shell">
    <section class="login-about" aria-labelledby="aboutTitle">
      <div class="showcase-topbar">
        <span class="showcase-counter"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Counter #1 &bull; Smart POS</span>
        <span class="showcase-online" role="status"><span aria-hidden="true"></span> Online</span>
      </div>

      <div class="showcase-illustration-wrap">
        <img src="assets/images/login-pharmacy-illustration.png" alt="Illustration of a pharmacy storefront with a medical cross and capsule" class="showcase-illustration">
      </div>

      <div class="showcase-brand">
        <div class="showcase-brand-logo">
          <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
            <img src="<?= e($pharmacy['logo_path']) ?>" alt="">
          <?php else: ?>
            <i class="fa-solid fa-prescription-bottle-medical" aria-hidden="true"></i>
          <?php endif; ?>
        </div>
        <div class="showcase-brand-copy">
          <div class="showcase-brand-name"><?= e($pharmacy['pharmacy_name']) ?></div>
          <div class="showcase-brand-tagline"><?= e($pharmacy['tagline'] ?: 'Pharmacy Management System') ?></div>
        </div>
      </div>
    </section>

    <section class="login-panel" aria-labelledby="loginTitle">
      <div class="login-panel-inner">
        <div class="login-identity">
          <div class="login-emblem" aria-hidden="true">
            <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
              <img src="<?= e($pharmacy['logo_path']) ?>" alt="">
            <?php else: ?>
              <i class="fa-solid fa-prescription-bottle-medical"></i>
            <?php endif; ?>
          </div>
          <div>
            <h1><?= e($pharmacy['pharmacy_name']) ?></h1>
            <p>Pharmacy Suite</p>
          </div>
          <span class="login-identity-rule" aria-hidden="true"></span>
        </div>

        <div class="login-heading">
          <div class="eyebrow">Secure access</div>
          <h2 id="loginTitle">Secure Login</h2>
          <p>Authorized personnel only. Please verify your identity.</p>
        </div>

        <?php if ($error): ?>
          <div class="login-error mb-5" role="alert">
            <i class="fa-solid fa-circle-exclamation mt-0.5"></i><span><?= e($error) ?></span>
          </div>
        <?php endif; ?>

        <form method="POST" onsubmit="document.getElementById('loginBtn').innerHTML='<i class=\'fa-solid fa-circle-notch fa-spin\'></i> Signing in...';" class="login-form">
          <div>
            <label for="loginUsername" class="login-label">Access Username</label>
            <div class="login-field">
              <i class="fa-solid fa-user" aria-hidden="true"></i>
              <input id="loginUsername" type="text" name="username" required autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Enter your username" class="login-input">
            </div>
          </div>

          <div>
            <label for="loginPass" class="login-label">Security Token</label>
            <div class="login-field">
              <i class="fa-solid fa-lock" aria-hidden="true"></i>
              <input type="password" name="password" id="loginPass" required autocomplete="current-password" placeholder="Enter your password" class="login-input">
              <button type="button" onclick="toggleLoginPass()" class="password-toggle" aria-label="Show password">
                <i class="fa-solid fa-eye" id="eyeIcon" aria-hidden="true"></i>
              </button>
            </div>
          </div>

          <label for="acceptLegal" class="legal-consent">
            <input id="acceptLegal" type="checkbox" name="accept_legal" value="1" required checked class="legal-checkbox">
            <span>
              I accept the
              <a href="terms.php" target="_blank" rel="noopener noreferrer">Terms &amp; Conditions</a>.
            </span>
          </label>

          <button type="submit" id="loginBtn" class="login-submit">
            <span>Authorize Access</span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
          </button>
        </form>

        <div class="login-assurance"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span>Secure sign-in for your pharmacy team</span></div>
        <footer class="login-build-footer">
          <p>&copy; <?= date('Y') ?> <?= e(strtoupper($pharmacy['pharmacy_name'])) ?> &bull; PHARMACY</p>
          <p>Multi-Terminal POS &amp; Inventory Suite</p>
        </footer>
      </div>
    </section>
  </main>

  <script>
    function toggleLoginPass() {
      const inp = document.getElementById('loginPass');
      const icon = document.getElementById('eyeIcon');
      inp.type = inp.type === 'password' ? 'text' : 'password';
      icon.classList.toggle('fa-eye');
      icon.classList.toggle('fa-eye-slash');
      document.querySelector('.password-toggle').setAttribute('aria-label', inp.type === 'password' ? 'Show password' : 'Hide password');
    }
  </script>
</body>
</html>
