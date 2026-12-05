<?php
require_once 'config.php';
checkSystemLock($pdo);
$pharmacy = getPharmacySettings($pdo);
$storeEnabled = (int)($pharmacy['store_enabled'] ?? 1) === 1;

$medicines = $pdo->query("SELECT * FROM medicines WHERE quantity > 0 AND expiry_date >= CURDATE() ORDER BY name ASC")->fetchAll();
$categories = array_values(array_unique(array_column($medicines, 'category')));
$categoryIcons = [
    'Tablet' => 'fa-tablets',
    'Capsule' => 'fa-capsules',
    'Syrup' => 'fa-prescription-bottle-medical',
    'Antibiotic' => 'fa-shield-virus',
    'Injection' => 'fa-syringe',
    'Drops' => 'fa-eye-dropper',
    'Cream/Gel' => 'fa-pump-medical'
];

// Group medicines by lowercase generic_name for Generic Substitute lookup
$byGeneric = [];
foreach ($medicines as $m) {
    $gen = strtolower(trim((string)($m['generic_name'] ?? '')));
    if ($gen !== '') {
        $byGeneric[$gen][] = [
            'id' => (int)$m['id'],
            'name' => $m['name'],
            'manufacturer' => $m['manufacturer'] ?: 'Standard Pharma',
            'selling_price' => (float)$m['selling_price'],
            'quantity' => (int)$m['quantity'],
            'requires_rx' => (int)$m['requires_rx'],
            'is_cold_chain' => (int)$m['is_cold_chain']
        ];
    }
}

$waDigits = preg_replace('/[^0-9]/', '', (string)($pharmacy['pharmacist_whatsapp'] ?: $pharmacy['phone']));
$waLink = "https://wa.me/" . $waDigits . "?text=" . urlencode("Assalam-o-Alaikum, I would like to consult a licensed pharmacist at " . $pharmacy['pharmacy_name'] . ".");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Online Pharmacy Store | <?= e($pharmacy['pharmacy_name']) ?></title>
  <script src="assets/js/tailwind.min.js"></script>
  <link rel="stylesheet" href="assets/fontawesome/css/all.min.css" />
  <script src="assets/js/sweetalert2.all.min.js"></script>
  <script src="assets/js/theme.js"></script>
  <style>
    :root { --pharmacy-primary: #420093; --pharmacy-primary-container: #5b21b6; --pharmacy-bg: #fef7ff; --pharmacy-outline: #ccc3d6; }
    body { font-family: 'Instrument Sans', 'Segoe UI', system-ui, sans-serif; background: var(--pharmacy-bg); color: #1d1a23; }
    .tabular { font-variant-numeric: tabular-nums; }
    .btn-primary { background: var(--pharmacy-primary); color: #fff; }
    .btn-primary:hover { background: var(--pharmacy-primary-container); }
    .store-hero { position: relative; overflow: hidden; background: linear-gradient(118deg, #210047 0%, #420093 55%, #6d35c5 100%); }
    .store-hero::before, .store-hero::after { position: absolute; content: ""; border: 1px solid rgba(255,255,255,.12); border-radius: 9999px; pointer-events: none; }
    .store-hero::before { width: 420px; height: 420px; top: -240px; right: 12%; }
    .store-hero::after { width: 320px; height: 320px; bottom: -240px; right: -40px; }
    .hero-art { position: relative; min-height: 250px; display: grid; place-items: center; }
    .hero-orbit { position: absolute; width: 245px; height: 245px; border: 1px solid rgba(255,255,255,.24); border-radius: 50%; }
    .hero-orbit::before, .hero-orbit::after { content: ""; position: absolute; inset: 18px; border: 1px dashed rgba(255,255,255,.18); border-radius: 50%; }
    .hero-orbit::after { inset: 42px; border-style: solid; }
    .hero-bottle { position: relative; z-index: 1; width: 112px; height: 160px; border-radius: 24px 24px 18px 18px; background: linear-gradient(145deg, #fff 0%, #f5efff 100%); box-shadow: 0 24px 55px rgba(13,0,35,.35); display: flex; flex-direction: column; align-items: center; justify-content: center; color: #420093; transform: rotate(-7deg); }
    .hero-bottle::before { content: ""; position: absolute; width: 50px; height: 22px; top: -16px; border-radius: 8px 8px 3px 3px; background: #d3bbfe; border: 4px solid #fff; }
    .hero-bottle i { font-size: 39px; margin-bottom: 8px; }
    .hero-bottle span { font-size: 9px; font-weight: 900; letter-spacing: .14em; }
    .hero-pill { position: absolute; z-index: 2; width: 65px; height: 27px; border: 4px solid rgba(255,255,255,.9); border-radius: 999px; background: linear-gradient(90deg, #d3bbfe 50%, #fff 50%); box-shadow: 0 12px 25px rgba(13,0,35,.22); }
    .hero-pill-one { top: 28px; right: 14%; transform: rotate(28deg); }
    .hero-pill-two { bottom: 36px; left: 10%; transform: rotate(-25deg) scale(.8); }
    .hero-assurance { position: absolute; z-index: 3; right: 0; bottom: 12px; padding: 12px 15px; border: 1px solid rgba(255,255,255,.25); border-radius: 16px; background: rgba(31,0,67,.62); box-shadow: 0 12px 30px rgba(13,0,35,.16); backdrop-filter: blur(8px); }
    .store-card { transition: transform 180ms ease, box-shadow 180ms ease, border-color 180ms ease; }
    .store-card:hover { transform: translateY(-4px); border-color: #b69be9; box-shadow: 0 18px 38px rgba(51,22,92,.10); }
    .medicine-visual { --visual-accent: #420093; position: relative; min-height: 158px; overflow: hidden; display: grid; place-items: center; border-radius: 14px; background: radial-gradient(circle at 75% 20%, rgba(255,255,255,.95), transparent 34%), linear-gradient(135deg, #f3ebff, #e5dcff); }
    .medicine-visual[data-category="syrup"] { --visual-accent: #057a55; background: radial-gradient(circle at 75% 20%, #fff, transparent 34%), linear-gradient(135deg, #dff8ef, #c8f2e3); }
    .medicine-visual[data-category="antibiotic"] { --visual-accent: #b45309; background: radial-gradient(circle at 75% 20%, #fff, transparent 34%), linear-gradient(135deg, #fff4d8, #ffe8ad); }
    .medicine-visual[data-category="injection"] { --visual-accent: #2563eb; background: radial-gradient(circle at 75% 20%, #fff, transparent 34%), linear-gradient(135deg, #e6f3ff, #d3e8ff); }
    .medicine-visual[data-category="drops"] { --visual-accent: #0891b2; background: radial-gradient(circle at 75% 20%, #fff, transparent 34%), linear-gradient(135deg, #e0fbff, #c9f3f8); }
    .medicine-visual[data-category="cream/gel"] { --visual-accent: #db2777; background: radial-gradient(circle at 75% 20%, #fff, transparent 34%), linear-gradient(135deg, #fff0f7, #ffdced); }
    .medicine-pack { position: relative; width: 96px; min-height: 118px; padding: 12px 9px 10px 15px; display: flex; flex-direction: column; align-items: flex-start; justify-content: center; border: 1px solid rgba(59,34,91,.12); border-radius: 10px; background: linear-gradient(115deg, #fff 0%, #fff 79%, #f0ebf7 80%, #f0ebf7 100%); box-shadow: 0 14px 28px rgba(39,18,71,.18); transform: rotate(-5deg); }
    .medicine-pack::before { content: ""; position: absolute; top: 0; bottom: 0; left: 0; width: 7px; border-radius: 10px 0 0 10px; background: var(--visual-accent); }
    .medicine-pack i { color: var(--visual-accent); font-size: 22px; margin-bottom: 7px; }
    .medicine-pack strong { max-width: 100%; overflow: hidden; color: #2b2040; font-size: 10px; line-height: 1.15; text-overflow: ellipsis; }
    .medicine-pack small { margin-top: 5px; color: #6a5a7d; font-size: 7px; font-weight: 800; letter-spacing: .08em; }
    .visual-stock { position: absolute; top: 10px; right: 10px; padding: 5px 8px; border-radius: 999px; background: rgba(255,255,255,.88); color: #057a55; font-size: 10px; font-weight: 800; }
    .visual-genuine { position: absolute; bottom: 10px; left: 10px; color: #5c4a70; font-size: 9px; font-weight: 800; }
    .store-filter-chip { transition: color 120ms ease, background-color 120ms ease, border-color 120ms ease; }
    .store-filter-chip.is-active { background: #420093; border-color: #420093; color: #fff; }
    @media (prefers-reduced-motion: reduce) { .store-card, .store-filter-chip { transition: none; } }
  </style>
  <link rel="stylesheet" href="assets/css/theme.css" />
</head>
<body class="min-h-screen flex flex-col">

<header class="sticky top-0 z-30 bg-white border-b border-[#ccc3d6]">
  <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-3">
      <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
        <img src="<?= e($pharmacy['logo_path']) ?>" alt="Logo" class="w-11 h-11 rounded-2xl object-cover border p-0.5 bg-white">
      <?php else: ?>
        <div class="w-11 h-11 rounded-2xl btn-primary flex items-center justify-center text-lg shadow-sm"><i class="fa-solid fa-kit-medical"></i></div>
      <?php endif; ?>
      <div>
        <div class="flex items-center gap-2">
          <h1 class="font-extrabold text-lg text-[#420093] leading-tight"><?= e($pharmacy['pharmacy_name']) ?></h1>
          <span class="hidden sm:inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-[#ebddff] text-[#250059]"><?= e($pharmacy['license_no'] ?? 'DRAP Licensed') ?></span>
        </div>
        <p class="text-[11px] text-[#4a4453]"><?= e($pharmacy['tagline']) ?> &bull; Genuine Medicines &amp; Cold-Chain Delivery</p>
      </div>
    </div>

    <div class="flex items-center gap-2 flex-wrap">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
        <i class="fa-solid fa-moon" data-theme-icon="dark" aria-hidden="true"></i>
        <i class="fa-solid fa-sun hidden" data-theme-icon="light" aria-hidden="true"></i>
      </button>
      <button onclick="openTrackModal()" class="px-3.5 py-2 rounded-xl text-xs font-bold border border-[#ccc3d6] bg-white hover:bg-[#f3ebf8] text-[#420093]">
        <i class="fa-solid fa-truck-fast mr-1"></i> Track Order
      </button>
      <a href="<?= e($waLink) ?>" target="_blank" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-[#d3fae3] text-[#003825] hover:opacity-90">
        <i class="fa-solid fa-comment-dots mr-1"></i> Talk to Pharmacist
      </a>
      <a href="login.php" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-[#f3ebf8] text-[#4a4453] hover:text-[#420093]">
        <i class="fa-solid fa-user-shield mr-1"></i> Staff Portal
      </a>
      <button onclick="openCartModal()" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 shadow-sm">
        <i class="fa-solid fa-bag-shopping"></i> Cart (<span id="storeCartCount">0</span>)
      </button>
    </div>
  </div>
</header>

<?php if (!$storeEnabled): ?>
  <div class="max-w-xl mx-auto my-16 bg-white p-8 rounded-2xl border border-[#ccc3d6] text-center">
    <i class="fa-solid fa-store-slash text-4xl text-[#420093] mb-3"></i>
    <h2 class="text-xl font-extrabold">Online Store Temporarily Closed</h2>
    <p class="text-sm text-[#4a4453] mt-2">Please contact <?= e($pharmacy['phone']) ?> or visit <?= e($pharmacy['address']) ?>.</p>
  </div>
<?php else: ?>

<main class="max-w-7xl mx-auto w-full px-4 py-6 md:py-8 flex-1 space-y-6 md:space-y-8">
  <section class="store-hero rounded-[28px] p-6 md:p-10 text-white grid grid-cols-1 lg:grid-cols-[1.25fr_.75fr] gap-6 items-center shadow-xl shadow-purple-950/10">
    <div class="relative z-10 space-y-4">
      <span class="inline-flex items-center gap-2 text-[10px] md:text-xs font-extrabold uppercase tracking-widest bg-white/10 border border-white/15 px-3 py-2 rounded-full">
        <i class="fa-solid fa-shield-heart text-emerald-200"></i> Genuine medicines, delivered with care
      </span>
      <h2 class="max-w-2xl text-3xl md:text-5xl font-extrabold leading-tight">Your health essentials, <span class="text-purple-200">a little closer.</span></h2>
      <p class="max-w-xl text-sm md:text-base leading-6 text-purple-100">Shop available medicines, compare generic alternatives, and choose delivery or store pickup at checkout.</p>
      <div class="max-w-2xl flex flex-col sm:flex-row gap-2 p-2 rounded-2xl bg-white shadow-lg shadow-black/10">
        <label for="storeSearch" class="sr-only">Search medicines</label>
        <div class="relative flex-1">
          <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-[#7b7485]"></i>
          <input type="search" id="storeSearch" placeholder="Search a medicine, salt, or manufacturer..."
            class="w-full bg-white border-0 rounded-xl pl-11 pr-3 py-3 text-sm text-[#1d1a23] focus:outline-none focus:ring-2 focus:ring-purple-300">
        </div>
        <button type="button" onclick="document.getElementById('storeGrid').scrollIntoView({behavior: 'smooth', block: 'start'})" class="btn-primary px-5 py-3 rounded-xl text-sm font-extrabold whitespace-nowrap">
          Find medicines <i class="fa-solid fa-arrow-right ml-1"></i>
        </button>
      </div>
      <div class="flex flex-wrap gap-x-5 gap-y-2 text-[11px] md:text-xs font-semibold text-purple-100">
        <span><i class="fa-solid fa-truck-fast mr-1.5 text-emerald-200"></i>Express &amp; nationwide delivery</span>
        <span><i class="fa-solid fa-prescription mr-1.5 text-emerald-200"></i>Prescription-friendly checkout</span>
      </div>
    </div>
    <div class="hero-art hidden sm:grid" aria-hidden="true">
      <div class="hero-orbit"></div>
      <div class="hero-pill hero-pill-one"></div>
      <div class="hero-pill hero-pill-two"></div>
      <div class="hero-bottle"><i class="fa-solid fa-kit-medical"></i><span>PHARMACY CARE</span></div>
      <div class="hero-assurance">
        <p class="text-[10px] uppercase tracking-wider text-purple-200 font-bold">Here when you need us</p>
        <p class="text-sm font-extrabold mt-1"><i class="fa-solid fa-headset mr-1 text-emerald-200"></i> Pharmacist support</p>
      </div>
    </div>
    <div class="relative z-10 grid grid-cols-3 gap-2 lg:col-span-2">
      <div class="rounded-xl bg-white/10 border border-white/10 px-3 py-3"><p class="text-xs font-extrabold">Genuine stock</p><p class="text-[10px] text-purple-200 mt-1">Pharmacy supplied</p></div>
      <div class="rounded-xl bg-white/10 border border-white/10 px-3 py-3"><p class="text-xs font-extrabold">Cold-chain care</p><p class="text-[10px] text-purple-200 mt-1">Where required</p></div>
      <div class="rounded-xl bg-white/10 border border-white/10 px-3 py-3"><p class="text-xs font-extrabold">Free pickup</p><p class="text-[10px] text-purple-200 mt-1">Collect in store</p></div>
    </div>
  </section>

  <section class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="bg-white rounded-2xl border border-[#ccc3d6] p-4 flex items-center gap-3"><span class="w-10 h-10 rounded-xl bg-[#f3ebff] text-[#420093] grid place-items-center"><i class="fa-solid fa-shield-heart"></i></span><div><p class="text-xs font-extrabold">Authentic care</p><p class="text-[10px] text-[#68548f] mt-0.5">Quality-first pharmacy</p></div></div>
    <div class="bg-white rounded-2xl border border-[#ccc3d6] p-4 flex items-center gap-3"><span class="w-10 h-10 rounded-xl bg-[#e7f8f0] text-[#057a55] grid place-items-center"><i class="fa-solid fa-truck-fast"></i></span><div><p class="text-xs font-extrabold">Delivery choices</p><p class="text-[10px] text-[#68548f] mt-0.5">Express or nationwide</p></div></div>
    <div class="bg-white rounded-2xl border border-[#ccc3d6] p-4 flex items-center gap-3"><span class="w-10 h-10 rounded-xl bg-[#fff4dc] text-[#9a5b00] grid place-items-center"><i class="fa-solid fa-file-prescription"></i></span><div><p class="text-xs font-extrabold">Rx-ready ordering</p><p class="text-[10px] text-[#68548f] mt-0.5">Upload at checkout</p></div></div>
    <div class="bg-white rounded-2xl border border-[#ccc3d6] p-4 flex items-center gap-3"><span class="w-10 h-10 rounded-xl bg-[#e7f2ff] text-[#2563eb] grid place-items-center"><i class="fa-solid fa-location-dot"></i></span><div><p class="text-xs font-extrabold">Order updates</p><p class="text-[10px] text-[#68548f] mt-0.5">Track with order number</p></div></div>
  </section>

  <section class="bg-white rounded-2xl border border-[#ccc3d6] p-4 md:p-5 space-y-4">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div>
        <p class="text-[10px] uppercase tracking-[.18em] font-extrabold text-[#68548f]">Find what you need</p>
        <h2 class="text-lg md:text-xl font-extrabold mt-1">Shop the medicine collection</h2>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-xs text-[#68548f] mr-1"><b id="storeResultsCount"><?= count($medicines) ?></b> available</span>
        <label for="storeSort" class="sr-only">Sort medicines</label>
        <select id="storeSort" onchange="sortStoreProducts()" class="bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2 text-xs font-semibold">
          <option value="featured">Sort: Recommended</option>
          <option value="name">Name: A to Z</option>
          <option value="price-low">Price: Low to High</option>
          <option value="price-high">Price: High to Low</option>
        </select>
      </div>
    </div>
    <div class="flex flex-col gap-3 border-t border-[#e7e0ec] pt-4">
      <div class="flex flex-wrap gap-2">
        <button type="button" onclick="setFlagFilter('all', this)" class="flag-pill store-filter-chip is-active px-3.5 py-2 rounded-xl text-xs font-bold border border-transparent">All medicines</button>
        <button type="button" onclick="setFlagFilter('otc', this)" class="flag-pill store-filter-chip px-3.5 py-2 rounded-xl text-xs font-bold bg-[#f3ebf8] text-[#4a4453] border border-transparent">OTC</button>
        <button type="button" onclick="setFlagFilter('rx', this)" class="flag-pill store-filter-chip px-3.5 py-2 rounded-xl text-xs font-bold bg-[#f3ebf8] text-[#4a4453] border border-transparent">Prescription required</button>
        <button type="button" onclick="setFlagFilter('cold', this)" class="flag-pill store-filter-chip px-3.5 py-2 rounded-xl text-xs font-bold bg-[#f3ebf8] text-[#4a4453] border border-transparent"><i class="fa-solid fa-snowflake mr-1"></i> Cold-chain</button>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" onclick="setCatFilter('all', this)" class="cat-pill store-filter-chip is-active px-3 py-1.5 rounded-full text-xs font-bold border border-transparent">All categories</button>
        <?php foreach ($categories as $cat): ?>
          <button type="button" onclick="setCatFilter(<?= e(json_encode($cat, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>, this)" class="cat-pill store-filter-chip px-3 py-1.5 rounded-full text-xs font-bold bg-[#f3ebf8] text-[#4a4453] border border-transparent"><?= e($cat) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section id="storeGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 scroll-mt-24">
    <?php foreach ($medicines as $m):
      $genKey = strtolower(trim((string)($m['generic_name'] ?? '')));
      $altCount = ($genKey !== '' && isset($byGeneric[$genKey])) ? max(0, count($byGeneric[$genKey]) - 1) : 0;
      $categoryIcon = $categoryIcons[$m['category']] ?? 'fa-capsules';
      $stockLabel = (int)$m['quantity'] <= 5 ? 'Only ' . (int)$m['quantity'] . ' left' : 'In stock';
    ?>
    <article class="store-card bg-white rounded-2xl border border-[#ccc3d6] p-3.5 flex flex-col gap-3"
      data-cat="<?= e($m['category']) ?>"
      data-rx="<?= (int)$m['requires_rx'] ?>"
      data-cold="<?= (int)$m['is_cold_chain'] ?>"
      data-price="<?= (float)$m['selling_price'] ?>"
      data-name="<?= e(strtolower($m['name'])) ?>"
      data-search="<?= e(strtolower($m['name'] . ' ' . $m['generic_name'] . ' ' . $m['manufacturer'] . ' ' . $m['category'])) ?>">
      <div class="medicine-visual" data-category="<?= e(strtolower($m['category'])) ?>">
        <span class="visual-stock"><i class="fa-solid fa-circle-check mr-1"></i><?= e($stockLabel) ?></span>
        <div class="medicine-pack">
          <i class="fa-solid <?= e($categoryIcon) ?>"></i>
          <strong><?= e($m['name']) ?></strong>
          <small>ZA PHARMACY CARE</small>
        </div>
        <span class="visual-genuine"><i class="fa-solid fa-shield-heart mr-1"></i>Genuine pharmacy stock</span>
      </div>
      <div class="flex flex-wrap items-center gap-1.5">
        <span class="text-[10px] font-bold px-2 py-1 rounded-full bg-[#f3ebf8] text-[#420093]"><?= e($m['category']) ?></span>
        <?php if ((int)$m['requires_rx'] === 1): ?>
          <span class="text-[10px] font-bold px-2 py-1 rounded-full bg-[#ffdad6] text-[#93000a]"><i class="fa-solid fa-file-prescription mr-1"></i>Prescription</span>
        <?php else: ?>
          <span class="text-[10px] font-bold px-2 py-1 rounded-full bg-[#d3fae3] text-[#003825]">OTC</span>
        <?php endif; ?>
        <?php if ((int)$m['is_cold_chain'] === 1): ?>
          <span class="text-[10px] font-bold px-2 py-1 rounded-full bg-[#ebddff] text-[#250059]"><i class="fa-solid fa-snowflake mr-1"></i>2-8°C</span>
        <?php endif; ?>
      </div>
      <div class="min-h-[65px]">
        <h3 class="font-extrabold text-base text-[#1d1a23]"><?= e($m['name']) ?></h3>
        <p class="text-xs text-[#68548f] font-semibold mt-0.5"><?= e($m['generic_name'] ?: 'Standard Formula') ?></p>
        <p class="text-[11px] text-[#4a4453] mt-1">By <b><?= e($m['manufacturer'] ?: 'Certified Pharma') ?></b></p>
      </div>
      <div class="pt-3 border-t border-[#e7e0ec] flex items-center justify-between gap-2 mt-auto">
        <div>
          <p class="text-lg font-extrabold text-[#420093] tabular">Rs. <?= number_format((float)$m['selling_price'], 2) ?></p>
          <p class="text-[10px] text-[#68548f]">Price shown in PKR</p>
        </div>
        <div class="flex items-center gap-1.5">
          <?php if ($altCount > 0): ?>
            <button type="button" onclick='showSubstitutes(<?= (int)$m["id"] ?>, <?= json_encode($genKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($m["name"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
              class="px-2.5 py-2 rounded-xl text-[11px] font-bold border border-[#ccc3d6] text-[#420093] hover:bg-[#f3ebf8]" title="View generic alternatives">
              <i class="fa-solid fa-code-compare"></i> <?= $altCount ?> Alt
            </button>
          <?php endif; ?>
          <button type="button" onclick='addStoreItem(<?= (int)$m["id"] ?>, <?= json_encode($m["name"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (float)$m["selling_price"] ?>, <?= (int)$m["quantity"] ?>, <?= (int)$m["requires_rx"] ?>, <?= (int)$m["is_cold_chain"] ?>)'
            class="btn-primary px-3.5 py-2.5 rounded-xl text-xs font-extrabold shadow-sm">
            <i class="fa-solid fa-plus mr-1"></i> Add
          </button>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </section>
  <div id="storeEmptyState" class="<?= $medicines ? 'hidden' : '' ?> bg-white rounded-2xl border border-dashed border-[#ccc3d6] p-10 text-center">
    <span class="mx-auto w-14 h-14 grid place-items-center rounded-2xl bg-[#f3ebf8] text-[#420093] text-xl"><i class="fa-solid fa-magnifying-glass"></i></span>
    <h3 class="font-extrabold mt-4">No matching medicines</h3>
    <p class="text-sm text-[#68548f] mt-1">Try another search or choose a different category.</p>
    <button type="button" onclick="clearStoreFilters()" class="mt-4 btn-primary px-4 py-2 rounded-xl text-xs font-bold">Show all medicines</button>
  </div>
</main>

<button id="mobileCartButton" type="button" onclick="openCartModal()" style="display:none" class="md:hidden fixed bottom-4 left-4 right-4 z-40 btn-primary px-4 py-3.5 rounded-2xl shadow-2xl shadow-purple-950/25 flex items-center justify-between">
  <span class="flex items-center gap-2 font-extrabold"><i class="fa-solid fa-bag-shopping"></i> View your cart <span id="mobileCartCount" class="bg-white/20 px-2 py-0.5 rounded-full text-xs">0</span></span>
  <span class="font-extrabold tabular"><span id="mobileCartTotal">Rs. 0.00</span><i class="fa-solid fa-arrow-right ml-1"></i></span>
</button>

<footer class="mt-8 border-t border-[#ccc3d6] bg-white">
  <div class="max-w-7xl mx-auto px-4 py-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
    <div class="lg:col-span-2">
      <div class="flex items-center gap-3">
        <span class="w-10 h-10 rounded-xl btn-primary grid place-items-center"><i class="fa-solid fa-kit-medical"></i></span>
        <div><p class="font-extrabold text-[#420093]"><?= e($pharmacy['pharmacy_name']) ?></p><p class="text-[11px] text-[#68548f]"><?= e($pharmacy['tagline']) ?></p></div>
      </div>
      <p class="max-w-md text-xs text-[#68548f] mt-3 leading-5">Your local pharmacy for genuine medicines, convenient ordering, and care from a real pharmacist.</p>
    </div>
    <div>
      <h3 class="text-xs font-extrabold uppercase tracking-wider">Need help?</h3>
      <a href="<?= e($waLink) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 mt-3 text-xs font-bold text-[#057a55]"><i class="fa-solid fa-comment-dots"></i> Talk to a pharmacist</a>
      <p class="text-xs text-[#68548f] mt-2"><?= e($pharmacy['phone']) ?></p>
    </div>
    <div>
      <h3 class="text-xs font-extrabold uppercase tracking-wider">Order with confidence</h3>
      <button type="button" onclick="openTrackModal()" class="block mt-3 text-xs font-bold text-[#420093]">Track an order</button>
      <p class="text-[10px] text-[#68548f] mt-2">Prescription medicines require a valid prescription and pharmacist review.</p>
    </div>
  </div>
  <div class="border-t border-[#e7e0ec] py-3 text-center text-[10px] text-[#68548f]">© <?= date('Y') ?> <?= e($pharmacy['pharmacy_name']) ?> · <?= e($pharmacy['license_no'] ?? 'Licensed Pharmacy') ?> · Use medicines only as directed by your healthcare professional.</div>
</footer>

<!-- Substitutes Modal -->
<div id="subModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 border border-[#ccc3d6]">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <div>
        <h3 class="font-extrabold text-base text-[#1d1a23]">Generic Substitutes</h3>
        <p id="subSubtitle" class="text-xs text-[#68548f]"></p>
      </div>
      <button onclick="document.getElementById('subModal').classList.add('hidden')" class="text-[#7b7485]"><i class="fa-solid fa-xmark text-lg"></i></button>
    </div>
    <div id="subList" class="space-y-2.5 max-h-80 overflow-y-auto"></div>
  </div>
</div>

<!-- Cart & Checkout Modal -->
<div id="cartModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-xl w-full p-6 border border-[#ccc3d6] max-h-[92vh] overflow-y-auto">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 class="font-extrabold text-lg text-[#420093]"><i class="fa-solid fa-bag-shopping mr-1.5"></i> Your Medicine Cart</h3>
      <button onclick="document.getElementById('cartModal').classList.add('hidden')" class="text-[#7b7485]"><i class="fa-solid fa-xmark text-lg"></i></button>
    </div>

    <div id="storeCartList" class="space-y-2 mb-4 max-h-48 overflow-y-auto"></div>

    <div id="rxAlertBox" class="hidden bg-[#ffdad6] text-[#93000a] p-3 rounded-xl text-xs font-semibold mb-4">
      <i class="fa-solid fa-file-medical mr-1"></i> DRAP Compliance: Your cart contains <b>Rx Required</b> medicine(s). Uploading a valid prescription is mandatory.
    </div>

    <form id="orderForm" onsubmit="submitStoreOrder(event)" class="space-y-3 text-sm">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <input type="text" id="ordName" required placeholder="Full Name *" class="bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
        <input type="text" id="ordPhone" required placeholder="Mobile (e.g. 0300-1234567) *" class="bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
        <select id="ordCity" class="bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
          <option>Lahore</option><option>Karachi</option><option>Islamabad</option><option>Rawalpindi</option>
          <option>Faisalabad</option><option>Multan</option><option>Peshawar</option><option>Quetta</option><option>Other</option>
        </select>
        <select id="ordDelivery" onchange="renderStoreCart()" class="bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
          <option value="Express 1-2 Hr">Express Delivery (1-2 Hrs)</option>
          <option value="Standard 24-48 Hr">Standard Nationwide (24-48 Hrs)</option>
          <option value="Store Pickup">Store Pickup (Free)</option>
        </select>
      </div>
      <input type="text" id="ordAddress" required placeholder="Complete Street / House Address *" class="w-full bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-bold text-[#4a4453] mb-1">Payment Method</label>
          <select id="ordPayment" class="w-full bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2">
            <option value="COD">Cash on Delivery (COD)</option>
            <option value="EasyPaisa/JazzCash">EasyPaisa / JazzCash</option>
            <option value="Card">Debit / Credit Card</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-bold text-[#4a4453] mb-1">Doctor Prescription (JPG/PNG/PDF)</label>
          <input type="file" id="ordRxFile" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-xs bg-[#f9f1fd] border border-dashed border-[#ccc3d6] rounded-xl p-2">
        </div>
      </div>

      <div class="bg-[#f9f1fd] p-3 rounded-xl text-xs space-y-1 border border-[#ccc3d6]">
        <div class="flex justify-between"><span>Medicines Subtotal</span><b id="ordSub" class="tabular">Rs. 0.00</b></div>
        <div class="flex justify-between"><span>Delivery Fee</span><b id="ordFee" class="tabular">Rs. 0.00</b></div>
        <div class="flex justify-between text-sm font-extrabold text-[#420093] pt-1 border-t border-[#ccc3d6]"><span>Total Payable</span><span id="ordGrand" class="tabular">Rs. 0.00</span></div>
      </div>

      <button type="submit" id="ordBtn" class="w-full btn-primary font-extrabold py-3 rounded-xl">
        <i class="fa-solid fa-check-circle mr-1"></i> Place Medicine Order
      </button>
    </form>
  </div>
</div>

<!-- Track Order Modal -->
<div id="trackModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 border border-[#ccc3d6]">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 class="font-extrabold text-base text-[#420093]">Track Your Order</h3>
      <button onclick="document.getElementById('trackModal').classList.add('hidden')" class="text-[#7b7485]"><i class="fa-solid fa-xmark text-lg"></i></button>
    </div>
    <div class="flex gap-2 mb-4">
      <input type="text" id="trackInput" placeholder="Enter Order # (ZAO-...) or Phone" class="flex-1 bg-[#f9f1fd] border border-[#ccc3d6] rounded-xl px-3 py-2 text-sm">
      <button onclick="trackOrder()" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold">Track</button>
    </div>
    <div id="trackResults" class="space-y-3 max-h-72 overflow-y-auto text-xs"></div>
  </div>
</div>

<script>
const GENERICS = <?= json_encode($byGeneric, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const DELIVERY_FEE = <?= (float)($pharmacy['delivery_fee'] ?? 150) ?>;
const FREE_MIN = <?= (float)($pharmacy['free_delivery_min'] ?? 2500) ?>;
let cart = [], catFilter = 'all', flagFilter = 'all';

function setCatFilter(cat, btn) {
  catFilter = cat;
  document.querySelectorAll('.cat-pill').forEach(button => button.classList.remove('is-active'));
  btn.classList.add('is-active');
  filterStore();
}
function setFlagFilter(flag, btn) {
  flagFilter = flag;
  document.querySelectorAll('.flag-pill').forEach(button => button.classList.remove('is-active'));
  btn.classList.add('is-active');
  filterStore();
}
function filterStore() {
  const q = document.getElementById('storeSearch').value.toLowerCase();
  let visibleCount = 0;
  document.querySelectorAll('.store-card').forEach(card => {
    const matchText = card.dataset.search.includes(q);
    const matchCat = catFilter === 'all' || card.dataset.cat === catFilter;
    let matchFlag = true;
    if (flagFilter === 'rx') matchFlag = card.dataset.rx === '1';
    if (flagFilter === 'otc') matchFlag = card.dataset.rx === '0';
    if (flagFilter === 'cold') matchFlag = card.dataset.cold === '1';
    const visible = matchText && matchCat && matchFlag;
    card.style.display = visible ? '' : 'none';
    if (visible) visibleCount++;
  });
  document.getElementById('storeResultsCount').textContent = visibleCount;
  document.getElementById('storeEmptyState').classList.toggle('hidden', visibleCount > 0);
}
function sortStoreProducts() {
  const grid = document.getElementById('storeGrid');
  const cards = Array.from(grid.querySelectorAll('.store-card'));
  const sortBy = document.getElementById('storeSort').value;
  if (sortBy === 'name' || sortBy === 'featured') cards.sort((a, b) => a.dataset.name.localeCompare(b.dataset.name));
  if (sortBy === 'price-low') cards.sort((a, b) => Number(a.dataset.price) - Number(b.dataset.price));
  if (sortBy === 'price-high') cards.sort((a, b) => Number(b.dataset.price) - Number(a.dataset.price));
  cards.forEach(card => grid.append(card));
}
function clearStoreFilters() {
  document.getElementById('storeSearch').value = '';
  catFilter = 'all';
  flagFilter = 'all';
  document.querySelectorAll('.cat-pill, .flag-pill').forEach(button => button.classList.remove('is-active'));
  document.querySelector('.cat-pill').classList.add('is-active');
  document.querySelector('.flag-pill').classList.add('is-active');
  filterStore();
}

function addStoreItem(id, name, price, maxStock, rx, cold) {
  const ex = cart.find(i => i.id === id);
  if (ex) {
    if (ex.qty < maxStock) ex.qty++;
    else return Swal.fire({ icon: 'warning', title: 'Maximum stock reached', timer: 1200, showConfirmButton: false });
  } else {
    cart.push({ id, name, price, qty: 1, maxStock, rx, cold });
  }
  updateCartBadge();
  Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: name + ' added', timer: 1000, showConfirmButton: false });
}

function escapeStoreHtml(value) {
  const element = document.createElement('span');
  element.textContent = String(value ?? '');
  return element.innerHTML;
}

function showSubstitutes(currentId, genKey, currentName) {
  const alts = (GENERICS[genKey] || []).filter(a => a.id !== currentId);
  document.getElementById('subSubtitle').textContent = 'Same active salt formula as ' + currentName;
  const list = document.getElementById('subList');
  list.replaceChildren();
  if (!alts.length) {
    const empty = document.createElement('p');
    empty.className = 'text-xs text-[#4a4453]';
    empty.textContent = 'No other substitutes in stock.';
    list.append(empty);
  }
  alts.forEach(alternative => {
    const card = document.createElement('div');
    card.className = 'p-3 rounded-xl border border-[#ccc3d6] bg-[#f9f1fd] flex justify-between items-center gap-2';
    const details = document.createElement('div');
    const name = document.createElement('p');
    name.className = 'font-bold text-sm';
    name.textContent = alternative.name;
    const manufacturer = document.createElement('p');
    manufacturer.className = 'text-[11px] text-[#4a4453]';
    manufacturer.textContent = `${alternative.manufacturer} · Stock: ${alternative.quantity}`;
    details.append(name, manufacturer);
    const action = document.createElement('div');
    action.className = 'text-right';
    const price = document.createElement('p');
    price.className = 'font-extrabold text-sm text-[#420093] tabular';
    price.textContent = `Rs. ${Number(alternative.selling_price).toFixed(2)}`;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'mt-1 px-3 py-1 rounded-lg text-xs font-bold btn-primary';
    button.textContent = 'Add';
    button.addEventListener('click', () => {
      addStoreItem(alternative.id, alternative.name, alternative.selling_price, alternative.quantity, alternative.requires_rx, alternative.is_cold_chain);
      document.getElementById('subModal').classList.add('hidden');
    });
    action.append(price, button);
    card.append(details, action);
    list.append(card);
  });
  document.getElementById('subModal').classList.remove('hidden');
}

function updateCartBadge() {
  const count = cart.reduce((sum, item) => sum + item.qty, 0);
  document.getElementById('storeCartCount').textContent = count;
  const mobileButton = document.getElementById('mobileCartButton');
  mobileButton.style.display = count > 0 ? 'flex' : 'none';
  document.getElementById('mobileCartCount').textContent = count;
  const subtotal = cart.reduce((sum, item) => sum + item.price * item.qty, 0);
  const deliveryType = document.getElementById('ordDelivery').value;
  const delivery = count === 0 || deliveryType === 'Store Pickup' || subtotal >= FREE_MIN ? 0 : DELIVERY_FEE;
  document.getElementById('mobileCartTotal').textContent = 'Rs. ' + (subtotal + delivery).toFixed(2);
}
function openCartModal() {
  renderStoreCart();
  document.getElementById('cartModal').classList.remove('hidden');
}
function changeStoreQty(idx, delta) {
  const next = cart[idx].qty + delta;
  if (next <= 0) cart.splice(idx, 1);
  else if (next <= cart[idx].maxStock) cart[idx].qty = next;
  renderStoreCart();
  updateCartBadge();
}
function renderStoreCart() {
  const list = document.getElementById('storeCartList');
  const hasRx = cart.some(i => i.rx === 1);
  document.getElementById('rxAlertBox').classList.toggle('hidden', !hasRx);

  list.innerHTML = cart.length ? cart.map((i, idx) => `
    <div class="flex justify-between items-center p-2.5 rounded-xl bg-[#f9f1fd] border border-[#ccc3d6] text-xs">
      <div>
        <p class="font-bold">${escapeStoreHtml(i.name)} ${i.rx ? '<span class="text-[#93000a]">(Rx)</span>' : ''}</p>
        <p class="text-[#4a4453]">Rs. ${i.price.toFixed(2)} each</p>
      </div>
      <div class="flex items-center gap-1.5">
        <button type="button" onclick="changeStoreQty(${idx}, -1)" class="w-6 h-6 rounded-lg bg-white border font-bold">-</button>
        <span class="w-5 text-center font-bold">${i.qty}</span>
        <button type="button" onclick="changeStoreQty(${idx}, 1)" class="w-6 h-6 rounded-lg bg-white border font-bold">+</button>
        <span class="w-16 text-right font-extrabold text-[#420093] tabular">Rs. ${(i.price * i.qty).toFixed(0)}</span>
      </div>
    </div>`).join('') : '<p class="text-xs text-center text-[#7b7485] py-4">Your cart is empty.</p>';

  const sub = cart.reduce((s, i) => s + (i.price * i.qty), 0);
  const delivType = document.getElementById('ordDelivery').value;
  const fee = (cart.length === 0 || delivType === 'Store Pickup' || sub >= FREE_MIN) ? 0 : DELIVERY_FEE;
  document.getElementById('ordSub').textContent = 'Rs. ' + sub.toFixed(2);
  document.getElementById('ordFee').textContent = 'Rs. ' + fee.toFixed(2);
  document.getElementById('ordGrand').textContent = 'Rs. ' + (sub + fee).toFixed(2);
}

async function submitStoreOrder(e) {
  e.preventDefault();
  if (!cart.length) return Swal.fire('Empty Cart', 'Please select at least one medicine.', 'info');
  const hasRx = cart.some(i => i.rx === 1);
  const rxFile = document.getElementById('ordRxFile').files[0];
  if (hasRx && !rxFile) {
    return Swal.fire('Prescription Required', 'Please upload a doctor prescription image/PDF for Rx medicines.', 'warning');
  }

  const btn = document.getElementById('ordBtn');
  btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Placing Order...';

  const fd = new FormData();
  fd.append('customer_name', document.getElementById('ordName').value);
  fd.append('customer_phone', document.getElementById('ordPhone').value);
  fd.append('city', document.getElementById('ordCity').value);
  fd.append('delivery_type', document.getElementById('ordDelivery').value);
  fd.append('delivery_address', document.getElementById('ordAddress').value);
  fd.append('payment_method', document.getElementById('ordPayment').value);
  fd.append('items', JSON.stringify(cart.map(c => ({ id: c.id, qty: c.qty }))));
  if (rxFile) fd.append('prescription', rxFile);

  try {
    const res = await fetch('api_order.php', { method: 'POST', body: fd });
    const data = await res.json();
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check-circle mr-1"></i> Place Medicine Order';
    if (!data.success) return Swal.fire('Order Failed', data.message || 'Unable to place order', 'error');

    cart = []; updateCartBadge();
    document.getElementById('cartModal').classList.add('hidden');
    document.getElementById('orderForm').reset();
    Swal.fire({
      icon: 'success',
      title: 'Order Placed: ' + data.order.order_no,
      html: `<p class="text-sm">Status: <b>${data.order.status}</b><br>Total Payable: <b>Rs. ${parseFloat(data.order.total_amount).toFixed(2)}</b><br>Save your Order # to track delivery.</p>`
    });
  } catch (err) {
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check-circle mr-1"></i> Place Medicine Order';
    Swal.fire('Error', 'Network error while placing order.', 'error');
  }
}

function openTrackModal() { document.getElementById('trackModal').classList.remove('hidden'); }
async function trackOrder() {
  const q = document.getElementById('trackInput').value.trim();
  if (!q) return;
  const res = await fetch('api_order.php?track=' + encodeURIComponent(q));
  const data = await res.json();
  const box = document.getElementById('trackResults');
  if (!data.orders || !data.orders.length) {
    box.innerHTML = '<p class="text-center text-[#7b7485] py-4">No matching order found.</p>';
    return;
  }
  box.innerHTML = data.orders.map(o => `
    <div class="p-3 rounded-xl border border-[#ccc3d6] bg-[#f9f1fd] space-y-1">
      <div class="flex justify-between font-extrabold text-[#420093]"><span>${escapeStoreHtml(o.order_no)}</span><span>${escapeStoreHtml(o.status)}</span></div>
      <p>${escapeStoreHtml(o.customer_name)} &bull; ${escapeStoreHtml(o.city)} (${escapeStoreHtml(o.delivery_type)})</p>
      <p class="text-[#4a4453]">${(o.items || []).map(i => `${escapeStoreHtml(i.medicine_name)} x${parseInt(i.quantity)}`).join(', ')}</p>
      <p class="font-bold">Total: Rs. ${parseFloat(o.total_amount).toFixed(2)} (${escapeStoreHtml(o.payment_method)})</p>
      ${o.pharmacist_notes ? `<p class="text-[#057a55]">Note: ${escapeStoreHtml(o.pharmacist_notes)}</p>` : ''}
    </div>`).join('');
}
document.getElementById('storeSearch').addEventListener('input', filterStore);
document.getElementById('ordDelivery').addEventListener('change', updateCartBadge);
updateCartBadge();
</script>
<?php endif; ?>
<?php
$storeDevName = trim((string)($pharmacy['footer_credit'] ?? '')) ?: 'Zohaib Aslam';
$storeDevPhone = DEV_PHONE ?: trim((string)($pharmacy['phone'] ?? ''));
$storeWaDigits = preg_replace('/[^0-9]/', '', (string)$storeDevPhone);
?>
<footer class="mt-10 border-t border-slate-200 bg-white/80 py-5 px-4 text-center text-xs text-slate-500">
  <div class="max-w-4xl mx-auto space-y-2">
    <div class="flex flex-wrap items-center justify-center gap-3 font-semibold text-slate-600">
      <a href="<?= e($waLink) ?>" target="_blank" class="hover:text-teal-700">Talk to Pharmacist</a>
      <span class="text-slate-300">|</span>
      <button type="button" onclick="openTrackModal()" class="hover:text-teal-700">Track Order</button>
      <span class="text-slate-300">|</span>
      <a href="login.php" class="hover:text-teal-700">Staff Portal</a>
    </div>
    <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-slate-500">
      <span>Software by <b class="text-teal-700 font-bold"><?= e($storeDevName) ?></b></span>
      <span class="text-slate-300">|</span>
      <a href="https://wa.me/<?= e($storeWaDigits) ?>" target="_blank" class="inline-flex items-center gap-1.5 font-semibold text-slate-700 hover:text-emerald-700">
        <i class="fa-brands fa-whatsapp text-emerald-600 text-sm"></i>
        <span><?= e($storeDevPhone) ?></span>
      </a>
      <span class="text-slate-300">|</span>
      <span>&copy; <?= date('Y') ?> <b class="text-slate-800 font-bold"><?= e($pharmacy['pharmacy_name']) ?>.</b></span>
    </div>
  </div>
</footer>
</body>
</html>
