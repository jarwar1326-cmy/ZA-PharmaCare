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
    $userInput = trim($_POST['username'] ?? '');
    $passInput = $_POST['password'] ?? '';
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$userInput]);
    $user = $stmt->fetch();

    if ($user && password_verify($passInput, $user['password']) && in_array($user['role'], ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        header("Location: index.php");
        exit;
    } else {
        $error = $user && password_verify($passInput, $user['password'])
            ? "This account has no valid access role. Contact an administrator."
            : "Invalid username or password!";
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
    :root { --login-primary: #420093; --login-outline: #ccc3d6; }
    body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 32px 20px; font-family: 'Instrument Sans', 'Segoe UI', system-ui, sans-serif; background: #fef7ff; color: #1d1a23; }
    @keyframes loginEnter { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes developerEnter { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    .login-shell { width: min(1120px, 100%); min-height: min(700px, calc(100vh - 64px)); display: grid; grid-template-columns: 1.05fr .95fr; overflow: hidden; border: 1px solid var(--login-outline); border-radius: 28px; background: #fff; box-shadow: 0 24px 70px rgba(55, 25, 83, .12); animation: loginEnter 420ms ease-out both; }
    .login-about { position: relative; display: flex; flex-direction: column; justify-content: space-between; gap: 42px; overflow: hidden; padding: clamp(32px, 5vw, 60px); color: #fff; background: linear-gradient(145deg, #250059 0%, #420093 55%, #713dcc 100%); }
    .login-about::before, .login-about::after { position: absolute; content: ""; border: 1px solid rgba(255,255,255,.12); border-radius: 50%; pointer-events: none; }
    .login-about::before { width: 360px; height: 360px; right: -170px; top: -160px; }
    .login-about::after { width: 280px; height: 280px; left: -150px; bottom: -155px; }
    .about-brand, .about-copy, .feature-list, .developer-card { position: relative; z-index: 1; }
    .about-brand { display: flex; align-items: center; gap: 14px; }
    .about-brand img, .brand-mark { width: 52px; height: 52px; flex: 0 0 auto; border-radius: 16px; object-fit: cover; }
    .brand-mark { display: grid; place-items: center; color: #fff; background: rgba(255,255,255,.14); font-size: 24px; }
    .about-brand-name { font-size: 17px; font-weight: 800; letter-spacing: -.2px; }
    .about-brand-tagline { margin-top: 3px; color: rgba(255,255,255,.72); font-size: 11px; }
    .about-copy { max-width: 500px; }
    .about-eyebrow { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; border: 1px solid rgba(255,255,255,.22); border-radius: 999px; background: rgba(255,255,255,.1); color: #eee5ff; font-size: 11px; font-weight: 700; }
    .about-copy h1 { margin: 20px 0 12px; color: #fff; font-family: 'Wix Madefor Display', 'Segoe UI', sans-serif; font-size: clamp(30px, 4vw, 44px); font-weight: 700; line-height: 1.08; letter-spacing: -.7px; }
    .about-copy p { max-width: 440px; color: rgba(255,255,255,.78); font-size: 15px; line-height: 1.7; }
    .feature-list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .feature-item { min-height: 82px; padding: 14px; border: 1px solid rgba(255,255,255,.16); border-radius: 16px; background: rgba(255,255,255,.08); }
    .feature-item i { display: block; margin-bottom: 10px; color: #e2d3ff; font-size: 16px; }
    .feature-item span { color: rgba(255,255,255,.9); font-size: 11px; font-weight: 700; }
    .developer-card { display: flex; align-items: center; gap: 14px; padding: 16px; border: 1px solid rgba(255,255,255,.17); border-radius: 18px; background: rgba(18, 0, 46, .22); animation: developerEnter 500ms 120ms ease-out both; }
    .developer-mark { display: grid; width: 42px; height: 42px; flex: 0 0 auto; place-items: center; border-radius: 14px; background: rgba(255,255,255,.14); color: #fff; }
    .developer-label { color: rgba(255,255,255,.64); font-size: 10px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
    .developer-name { margin-top: 3px; color: #fff; font-size: 13px; font-weight: 800; }
    .developer-copy { margin-top: 3px; color: rgba(255,255,255,.7); font-size: 11px; }
    .login-panel { display: flex; flex-direction: column; justify-content: center; padding: clamp(28px, 5vw, 64px); background: #fff; }
    .login-heading { margin-bottom: 30px; }
    .login-heading .eyebrow { color: #68548f; font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
    .login-heading h2 { margin-top: 10px; color: #1d1a23; font-family: 'Wix Madefor Display', 'Segoe UI', sans-serif; font-size: 30px; font-weight: 700; letter-spacing: -.4px; }
    .login-heading p { margin-top: 6px; color: #68548f; font-size: 14px; }
    .login-form { display: grid; gap: 18px; }
    .login-label { display: block; margin-bottom: 8px; color: #4a4453; font-size: 12px; font-weight: 700; }
    .login-field { position: relative; }
    .login-field > i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #7b7485; }
    .login-input { width: 100%; min-height: 48px; padding: 12px 44px; border: 1px solid var(--login-outline); border-radius: 12px; background: #f9f1fd; color: #1d1a23; font-size: 14px; outline: none; transition: border-color 120ms ease-out, box-shadow 120ms ease-out, background-color 120ms ease-out; }
    .login-input::placeholder { color: #7b7485; }
    .login-input:focus { border-color: var(--login-primary); background: #fff; box-shadow: 0 0 0 4px rgba(66, 0, 147, .12); }
    .password-toggle { position: absolute; right: 12px; top: 50%; display: grid; width: 32px; height: 32px; place-items: center; transform: translateY(-50%); color: #68548f; }
    .login-error { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border: 1px solid #fecaca; border-radius: 12px; background: #fff1f2; color: #9f1239; font-size: 13px; }
    .login-submit { display: flex; min-height: 50px; align-items: center; justify-content: center; gap: 10px; border: 0; border-radius: 12px; background: linear-gradient(100deg, #420093, #5b21b6); color: #fff; font-size: 14px; font-weight: 800; box-shadow: 0 8px 18px rgba(66,0,147,.2); transition: transform 120ms ease-out, box-shadow 120ms ease-out, background 120ms ease-out; }
    .login-submit:hover { transform: translateY(-1px); background: linear-gradient(100deg, #5b21b6, #713dcc); box-shadow: 0 10px 22px rgba(66,0,147,.25); }
    .store-link { display: flex; justify-content: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #eee8f3; color: #420093; font-size: 12px; font-weight: 700; }
    .store-link:hover { text-decoration: underline; }
    html.dark-theme body { background: #15121a; color: #f1f5f9; }
    html.dark-theme .login-shell { border-color: rgba(255,255,255,.72); background: #211e27; box-shadow: 0 24px 70px rgba(255,255,255,.1), 0 0 0 1px rgba(255,255,255,.18); }
    html.dark-theme .login-panel { background: #211e27; }
    html.dark-theme .login-heading h2,
    html.dark-theme .login-heading p,
    html.dark-theme .login-heading .eyebrow,
    html.dark-theme .login-label { color: #f1f5f9; }
    html.dark-theme .login-input { border-color: rgba(255,255,255,.72); background: #15121a; color: #fff; box-shadow: 0 0 0 1px rgba(255,255,255,.08); }
    html.dark-theme .login-input::placeholder { color: #f1f5f9; }
    html.dark-theme .login-input:focus { border-color: #fff; background: #15121a; box-shadow: 0 0 0 4px rgba(255,255,255,.16); }
    html.dark-theme .login-field > i,
    html.dark-theme .password-toggle { color: #e7e0ec; }
    html.dark-theme .store-link { border-color: rgba(255,255,255,.62); color: #fff; }
    html.dark-theme .login-error { border-color: #7f1d3b; background: #3b1725; color: #fff; }
    @media (max-width: 760px) {
      body { align-items: flex-start; padding: 64px 14px 20px; }
      .login-shell { max-width: 520px; min-height: auto; grid-template-columns: 1fr; border-radius: 22px; }
      .login-about { order: 1; }
      .login-panel { order: 2; }
      .login-about { gap: 28px; padding: 28px; }
      .about-copy h1 { max-width: 440px; font-size: 32px; }
      .feature-item { min-height: 70px; padding: 11px; }
      .login-panel { padding: 30px 28px; }
    }
    @media (max-width: 420px) {
      .feature-list { gap: 6px; }
      .feature-item { padding: 10px 8px; }
      .feature-item span { font-size: 10px; }
      .login-panel { padding: 26px 22px; }
    }
    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; }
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
      <div class="about-brand">
      <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
        <img src="<?= e($pharmacy['logo_path']) ?>" alt="" class="bg-white p-1">
      <?php else: ?>
        <div class="brand-mark"><i class="fa-solid fa-kit-medical"></i></div>
      <?php endif; ?>
        <div>
          <div class="about-brand-name"><?= e($pharmacy['pharmacy_name']) ?></div>
          <div class="about-brand-tagline"><?= e($pharmacy['tagline']) ?></div>
        </div>
      </div>

      <div class="about-copy">
        <span class="about-eyebrow"><i class="fa-solid fa-heart-pulse"></i> Pharmacy management platform</span>
        <h1 id="aboutTitle">Everything your pharmacy needs, in one place.</h1>
        <p>Manage medicine inventory, billing, online orders, and business reports through one secure workspace designed for everyday pharmacy operations.</p>
      </div>

      <div class="feature-list" aria-label="Platform features">
        <div class="feature-item"><i class="fa-solid fa-capsules"></i><span>Inventory</span></div>
        <div class="feature-item"><i class="fa-solid fa-cash-register"></i><span>Point of Sale</span></div>
        <div class="feature-item"><i class="fa-solid fa-chart-line"></i><span>Business Reports</span></div>
      </div>

      <div class="developer-card">
        <div class="developer-mark"><i class="fa-solid fa-code"></i></div>
        <div>
          <div class="developer-label">Developed by</div>
          <div class="developer-name">ZA-PharmaCare Development Team</div>
          <div class="developer-copy">Building practical digital tools for pharmacy teams.</div>
        </div>
      </div>
    </section>

    <section class="login-panel" aria-labelledby="loginTitle">
      <div class="login-heading">
        <div class="eyebrow">Secure workspace</div>
        <h2 id="loginTitle">Welcome back</h2>
        <p>Sign in to continue to your pharmacy workspace.</p>
      </div>

      <?php if ($error): ?>
        <div class="login-error mb-5" role="alert">
          <i class="fa-solid fa-circle-exclamation mt-0.5"></i><span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" onsubmit="document.getElementById('loginBtn').innerHTML='<i class=\'fa-solid fa-circle-notch fa-spin\'></i> Signing in...';" class="login-form">
        <div>
          <label for="loginUsername" class="login-label">Username</label>
          <div class="login-field">
            <i class="fa-solid fa-user"></i>
            <input id="loginUsername" type="text" name="username" required autocomplete="username" placeholder="Enter your username" class="login-input">
          </div>
        </div>

        <div>
          <label for="loginPass" class="login-label">Password</label>
          <div class="login-field">
            <i class="fa-solid fa-lock"></i>
            <input type="password" name="password" id="loginPass" required autocomplete="current-password" placeholder="Enter your password" class="login-input">
            <button type="button" onclick="toggleLoginPass()" class="password-toggle" aria-label="Show password">
              <i class="fa-solid fa-eye" id="eyeIcon" aria-hidden="true"></i>
            </button>
          </div>
        </div>

        <button type="submit" id="loginBtn" class="login-submit">
          <span>Sign In</span><i class="fa-solid fa-arrow-right"></i>
        </button>
      </form>

      <a href="store.php" class="store-link">
        <i class="fa-solid fa-store mr-2"></i> Visit the public online pharmacy store
      </a>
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