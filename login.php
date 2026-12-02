<?php
require_once 'config.php';
checkSystemLock($pdo);
$pharmacy = getPharmacySettings($pdo);

if (!empty($_SESSION['user_id'])) {
    header("Location: " . (isAdmin() ? "index.php" : "pos.php"));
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

    if ($user && password_verify($passInput, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        header("Location: " . ($user['role'] === 'Admin' ? "index.php" : "pos.php"));
        exit;
    } else {
        $error = "Invalid username or password!";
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
  <style>
    body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
    @keyframes floatOrb { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(20px, -25px) scale(1.08); } }
    @keyframes slideUp { from { opacity: 0; transform: translateY(35px) scale(0.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
    .orb-1 { animation: floatOrb 8s ease-in-out infinite; }
    .orb-2 { animation: floatOrb 10s ease-in-out infinite reverse; }
    .card-enter { animation: slideUp 0.75s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .bg-grid { background-image: radial-gradient(rgba(255,255,255,0.08) 1px, transparent 1px); background-size: 28px 28px; }
  </style>
</head>
<body class="min-h-screen bg-slate-950 bg-grid flex items-center justify-center p-4 relative overflow-hidden">
  <div class="absolute -top-16 -left-16 w-96 h-96 bg-emerald-500/25 rounded-full blur-3xl orb-1"></div>
  <div class="absolute -bottom-20 -right-20 w-[450px] h-[450px] bg-teal-400/20 rounded-full blur-3xl orb-2"></div>

  <div class="card-enter w-full max-w-md bg-white/[0.07] backdrop-blur-2xl border border-white/15 rounded-3xl p-8 md:p-10 shadow-[0_25px_70px_-15px_rgba(16,185,129,0.25)] text-white relative z-10">
    <div class="text-center mb-8">
      <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
        <img src="<?= e($pharmacy['logo_path']) ?>" alt="Logo" class="w-20 h-20 mx-auto rounded-2xl object-cover shadow-xl mb-4 border-2 border-emerald-400/40 bg-white p-1">
      <?php else: ?>
        <div class="w-16 h-16 mx-auto bg-gradient-to-tr from-emerald-400 via-teal-300 to-cyan-300 rounded-2xl flex items-center justify-center shadow-xl shadow-emerald-500/30 mb-4 transform hover:rotate-12 transition-all">
          <i class="fa-solid fa-kit-medical text-3xl text-slate-950"></i>
        </div>
      <?php endif; ?>
      <h1 class="text-3xl font-extrabold tracking-tight bg-gradient-to-r from-white to-emerald-200 bg-clip-text text-transparent"><?= e($pharmacy['pharmacy_name']) ?></h1>
      <p class="text-emerald-200/70 text-xs uppercase tracking-[0.2em] mt-1.5 font-semibold"><?= e($pharmacy['tagline']) ?></p>
    </div>

    <?php if ($error): ?>
      <div class="bg-rose-500/20 border border-rose-400/40 text-rose-200 px-4 py-3 rounded-2xl text-sm mb-6 flex items-center gap-2.5 animate-pulse">
        <i class="fa-solid fa-circle-exclamation text-rose-400"></i> <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST" onsubmit="document.getElementById('loginBtn').innerHTML='<i class=\'fa-solid fa-circle-notch fa-spin\'></i> Authenticating...';" class="space-y-5">
      <div>
        <label class="block text-xs font-semibold text-emerald-100/80 uppercase tracking-wider mb-2">Username</label>
        <div class="relative group">
          <i class="fa-solid fa-user absolute left-4 top-3.5 text-emerald-300/60 group-focus-within:text-emerald-300 transition"></i>
          <input type="text" name="username" required placeholder="Enter username"
            class="w-full bg-white/[0.08] border border-white/15 rounded-xl pl-11 pr-4 py-3 text-white placeholder-white/35 focus:outline-none focus:border-emerald-400 focus:bg-white/[0.12] focus:ring-4 focus:ring-emerald-400/15 transition-all">
        </div>
      </div>

      <div>
        <label class="block text-xs font-semibold text-emerald-100/80 uppercase tracking-wider mb-2">Password</label>
        <div class="relative group">
          <i class="fa-solid fa-lock absolute left-4 top-3.5 text-emerald-300/60 group-focus-within:text-emerald-300 transition"></i>
          <input type="password" name="password" id="loginPass" required placeholder="••••••••"
            class="w-full bg-white/[0.08] border border-white/15 rounded-xl pl-11 pr-11 py-3 text-white placeholder-white/35 focus:outline-none focus:border-emerald-400 focus:bg-white/[0.12] focus:ring-4 focus:ring-emerald-400/15 transition-all">
          <button type="button" onclick="toggleLoginPass()" class="absolute right-4 top-3.5 text-white/40 hover:text-emerald-300 transition">
            <i class="fa-solid fa-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>

      <button type="submit" id="loginBtn"
        class="w-full bg-gradient-to-r from-emerald-400 to-teal-300 hover:from-emerald-300 hover:to-teal-200 text-slate-950 font-extrabold py-3.5 rounded-xl shadow-lg shadow-emerald-500/25 transform hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2">
        <span>Sign In</span> <i class="fa-solid fa-arrow-right"></i>
      </button>
    </form>
  </div>

  <script>
    function toggleLoginPass() {
      const inp = document.getElementById('loginPass');
      const icon = document.getElementById('eyeIcon');
      inp.type = inp.type === 'password' ? 'text' : 'password';
      icon.classList.toggle('fa-eye');
      icon.classList.toggle('fa-eye-slash');
    }
  </script>
</body>
</html>