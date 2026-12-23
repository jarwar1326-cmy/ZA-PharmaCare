<?php if ($isAjaxRequest && !empty($_SESSION['flash'])): ?>
  <div data-ajax-flash class="hidden"
    data-icon="<?= e($_SESSION['flash']['type'] ?? 'info') ?>"
    data-message="<?= e($_SESSION['flash']['msg'] ?? '') ?>"></div>
  <?php unset($_SESSION['flash']); ?>
<?php endif; ?>
</main>
<?php if ($isAjaxRequest) return; ?>
    <?php
    $devNameFooter = DEV_NAME;
    $devPhoneDisplay = DEV_PHONE ?: trim((string)($pharmacy['phone'] ?? ''));
    $waFooterDigits = preg_replace('/[^0-9]/', '', (string)$devPhoneDisplay);
    ?>
    <footer class="app-footer no-print mt-auto border-t border-[#CBD5E1] bg-white py-5 px-4 text-center text-xs text-[#475569]">
      <div class="max-w-4xl mx-auto space-y-2">
        <div class="flex flex-wrap items-center justify-center gap-3 font-semibold text-slate-600">
          <a href="developer.php" class="hover:text-[#4F46E5] transition">About Developer</a>
          <span class="text-slate-300">|</span>
          <button type="button" onclick="document.getElementById('licenseModal').classList.remove('hidden')" class="hover:text-[#4F46E5] transition">Software License</button>
        </div>
        <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-slate-500">
          <span>Software by <b class="text-[#4F46E5] font-bold"><?= e(DEV_COMPANY) ?> | <?= e($devNameFooter) ?></b></span>
          <span class="text-slate-300">|</span>
          <a href="https://wa.me/<?= e($waFooterDigits) ?>" target="_blank" class="inline-flex items-center gap-1.5 font-semibold text-slate-700 hover:text-[#059669]">
            <i class="fa-brands fa-whatsapp text-[#059669] text-sm"></i>
            <span><?= e($devPhoneDisplay) ?></span>
          </a>
          <span class="text-slate-300">|</span>
          <span>&copy; <?= date('Y') ?> <b id="pharmacyFooterName" class="text-slate-800 font-bold"><?= e($pharmacy['pharmacy_name']) ?>.</b></span>
        </div>
      </div>
    </footer>

    <!-- Software License Modal -->
    <div id="licenseModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 border border-[#CBD5E1] shadow-xl text-left">
        <div class="flex justify-between items-center border-b border-slate-200 pb-3 mb-4">
          <h3 class="font-bold text-base text-slate-800"><i class="fa-solid fa-shield-halved text-[#4F46E5] mr-1.5"></i> Software License</h3>
          <button type="button" onclick="document.getElementById('licenseModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="space-y-2.5 text-xs text-slate-600">
          <p><b class="text-slate-800">Licensed To:</b> <?= e($pharmacy['pharmacy_name']) ?></p>
          <p><b class="text-slate-800">DRAP License #:</b> <?= e($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?></p>
          <?php if (!empty($pharmacy['fbr_pos_id'])): ?><p><b class="text-slate-800">FBR POS ID:</b> <?= e($pharmacy['fbr_pos_id']) ?></p><?php endif; ?>
          <p><b class="text-slate-800">Branch Address:</b> <?= e($pharmacy['address']) ?></p>
          <p class="pt-1 text-slate-500">Authorized single-pharmacy deployment license. Unauthorized redistribution or credential tampering triggers system security protection.</p>
        </div>
      </div>
    </div>
  </div>
  <?php
  $mobileMoreActivePages = isAdmin()
      ? ['restock.php', 'sales.php', 'low_stock.php', 'manufacturers.php', 'purchases.php', 'reports.php', 'backup.php', 'privacy.php', 'developer.php', 'settings.php']
      : (isInventoryManager()
          ? ['manufacturers.php', 'privacy.php', 'developer.php', 'settings.php']
          : ['privacy.php', 'developer.php', 'settings.php']);
  $mobileMoreIsActive = in_array($currentPage, $mobileMoreActivePages, true);
  $mobileNavColumns = (isAdmin() || isInventoryManager()) ? 5 : 3;
  ?>
  <nav class="mobile-navigation no-print" aria-label="Primary navigation" style="grid-template-columns: repeat(<?= $mobileNavColumns ?>, minmax(0, 1fr));">
    <?php if (isAdmin()): ?>
      <a href="pos.php" class="<?= $currentPage === 'pos.php' ? 'is-current' : '' ?>" <?= $currentPage === 'pos.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-cash-register"></i><span>POS</span>
      </a>
      <a href="inventory.php" class="<?= $currentPage === 'inventory.php' ? 'is-current' : '' ?>" <?= $currentPage === 'inventory.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-pills"></i><span>Inventory</span>
      </a>
      <div class="mobile-center-slot">
        <a href="index.php" class="mobile-center-fab <?= $currentPage === 'index.php' ? 'is-current' : '' ?>" <?= $currentPage === 'index.php' ? 'aria-current="page"' : '' ?> aria-label="Dashboard">
          <i class="fa-solid fa-chart-pie"></i>
        </a>
        <span class="mobile-center-label">Dashboard</span>
      </div>
      <a href="customers.php" class="<?= $currentPage === 'customers.php' ? 'is-current' : '' ?>" <?= $currentPage === 'customers.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-users"></i><span>Khata</span>
      </a>
    <?php elseif (isInventoryManager()): ?>
      <a href="inventory.php" class="<?= $currentPage === 'inventory.php' ? 'is-current' : '' ?>" <?= $currentPage === 'inventory.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-pills"></i><span>Inventory</span>
      </a>
      <a href="restock.php" class="<?= $currentPage === 'restock.php' ? 'is-current' : '' ?>" <?= $currentPage === 'restock.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-boxes-stacked"></i><span>Restock</span>
      </a>
      <div class="mobile-center-slot">
        <a href="index.php" class="mobile-center-fab <?= $currentPage === 'index.php' ? 'is-current' : '' ?>" <?= $currentPage === 'index.php' ? 'aria-current="page"' : '' ?> aria-label="Dashboard">
          <i class="fa-solid fa-chart-pie"></i>
        </a>
        <span class="mobile-center-label">Dashboard</span>
      </div>
      <a href="low_stock.php" class="<?= $currentPage === 'low_stock.php' ? 'is-current' : '' ?>" <?= $currentPage === 'low_stock.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-bell"></i><span>Alerts</span>
      </a>
    <?php else: ?>
      <a href="pos.php" class="<?= $currentPage === 'pos.php' ? 'is-current' : '' ?>" <?= $currentPage === 'pos.php' ? 'aria-current="page"' : '' ?>>
        <i class="fa-solid fa-cash-register"></i><span>POS</span>
      </a>
      <div class="mobile-center-slot">
        <a href="index.php" class="mobile-center-fab <?= $currentPage === 'index.php' ? 'is-current' : '' ?>" <?= $currentPage === 'index.php' ? 'aria-current="page"' : '' ?> aria-label="Dashboard">
          <i class="fa-solid fa-chart-pie"></i>
        </a>
        <span class="mobile-center-label">Dashboard</span>
      </div>
    <?php endif; ?>

    <div class="mobile-more-wrap">
      <button type="button" id="mobileMoreButton" class="mobile-more-button <?= $mobileMoreIsActive ? 'is-current' : '' ?>" aria-controls="mobileMoreMenu" aria-expanded="false">
        <i class="fa-solid fa-ellipsis"></i><span>More</span>
      </button>
      <div id="mobileMoreMenu" class="mobile-more-menu hidden">
        <?php if (isAdmin()): ?>
          <a href="restock.php" class="<?= $currentPage === 'restock.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-boxes-stacked w-4 text-center"></i><span>Restock Inventory</span></a>
          <a href="sales.php" class="<?= $currentPage === 'sales.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-file-invoice-dollar w-4 text-center"></i><span>Sales History</span></a>
          <a href="low_stock.php" class="<?= $currentPage === 'low_stock.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-bell w-4 text-center"></i><span>Low / New Stock</span></a>
          <a href="manufacturers.php" class="<?= $currentPage === 'manufacturers.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-industry w-4 text-center"></i><span>Manufacturers</span></a>
          <a href="purchases.php" class="<?= $currentPage === 'purchases.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-truck-ramp-box w-4 text-center"></i><span>Suppliers &amp; PO</span></a>
          <a href="reports.php" class="<?= $currentPage === 'reports.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-chart-line w-4 text-center"></i><span>Reports &amp; Profit</span></a>
          <a href="backup.php" class="<?= $currentPage === 'backup.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-database w-4 text-center"></i><span>Backup &amp; Excel</span></a>
        <?php elseif (isInventoryManager()): ?>
          <a href="manufacturers.php" class="<?= $currentPage === 'manufacturers.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-industry w-4 text-center"></i><span>Manufacturers</span></a>
        <?php endif; ?>
        <a href="privacy.php" class="<?= $currentPage === 'privacy.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-user-shield w-4 text-center"></i><span>Privacy Policy</span></a>
        <a href="developer.php" class="<?= $currentPage === 'developer.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-code w-4 text-center"></i><span>Developer Profile</span></a>
        <a href="settings.php" class="<?= $currentPage === 'settings.php' ? 'is-current' : '' ?>"><i class="fa-solid fa-gear w-4 text-center"></i><span>Settings</span></a>
      </div>
    </div>
  </nav>
</div>

<script>
const sidebarToggle = document.getElementById('sidebarToggle');
const sidebar = document.getElementById('sidebar');
let sidebarIsDesktop = window.innerWidth >= 768;

function setSidebarExpanded(expanded) {
  document.body.classList.toggle('sidebar-collapsed', !expanded);
  document.body.classList.toggle('sidebar-open', expanded);
  sidebarToggle.setAttribute('aria-expanded', String(expanded));
  sidebarToggle.setAttribute('aria-label', expanded ? 'Collapse sidebar' : 'Expand sidebar');
  sidebarToggle.title = expanded ? 'Collapse sidebar' : 'Expand sidebar';
  const sidebarUnavailable = !expanded && !sidebarIsDesktop;
  sidebar.setAttribute('aria-hidden', String(sidebarUnavailable));
  sidebar.toggleAttribute('inert', sidebarUnavailable);
}

setSidebarExpanded(sidebarIsDesktop);
function toggleSidebar() {
  setSidebarExpanded(sidebarToggle.getAttribute('aria-expanded') !== 'true');
}
sidebarToggle.addEventListener('click', toggleSidebar);
window.addEventListener('resize', () => {
  const isDesktop = window.innerWidth >= 768;
  if (isDesktop !== sidebarIsDesktop) {
    sidebarIsDesktop = isDesktop;
    setSidebarExpanded(isDesktop);
  }
});

const userMenuButton = document.getElementById('userMenuButton');
const userMenu = document.getElementById('userMenu');
const userMenuIcon = document.getElementById('userMenuIcon');
const mobileMoreButton = document.getElementById('mobileMoreButton');
const mobileMoreMenu = document.getElementById('mobileMoreMenu');

function setUserMenuOpen(open) {
  userMenu.classList.toggle('hidden', !open);
  userMenuButton.setAttribute('aria-expanded', String(open));
  userMenuIcon.classList.toggle('rotate-180', open);
}

userMenuButton.addEventListener('click', () => {
  setUserMenuOpen(userMenuButton.getAttribute('aria-expanded') !== 'true');
});
document.addEventListener('click', event => {
  if (!userMenu.contains(event.target) && !userMenuButton.contains(event.target)) {
    setUserMenuOpen(false);
  }
});

function setMobileMoreOpen(open) {
  if (!mobileMoreButton || !mobileMoreMenu) return;
  mobileMoreMenu.classList.toggle('hidden', !open);
  mobileMoreMenu.classList.toggle('is-open', open);
  mobileMoreButton.setAttribute('aria-expanded', String(open));
}

if (mobileMoreButton && mobileMoreMenu) {
  mobileMoreButton.addEventListener('click', () => {
    setMobileMoreOpen(mobileMoreButton.getAttribute('aria-expanded') !== 'true');
  });
  document.addEventListener('click', event => {
    if (!mobileMoreMenu.contains(event.target) && !mobileMoreButton.contains(event.target)) {
      setMobileMoreOpen(false);
    }
  });
}

// Header Quick Page Search Bar (Ctrl+K or direct typing)
(function () {
  const input = document.getElementById('quickPageSearch');
  const box = document.getElementById('quickPageResults');
  const pages = window.ZA_QUICK_PAGES || [];
  if (!input || !box) return;

  let activeIdx = 0;
  let currentList = [];

  function navigateTo(page) {
    if (!page) return;
    if (page.external) window.open(page.url, '_blank');
    else if (typeof window.zaNavigate === 'function') window.zaNavigate(page.url);
    else window.location.href = page.url;
  }

  function renderResults(query) {
    const q = query.trim().toLowerCase();
    currentList = q === ''
      ? pages
      : pages.filter(p => (p.title + ' ' + p.keywords + ' ' + p.url).toLowerCase().includes(q));
    activeIdx = 0;

    if (!currentList.length) {
      box.innerHTML = '<div class="p-3 text-xs text-slate-400 text-center">No matching page found</div>';
    } else {
      box.innerHTML = currentList.map((p, idx) => `
        <div class="quick-result-item ${idx === 0 ? 'is-active' : ''}" data-idx="${idx}" role="option">
          <i class="fa-solid ${p.icon} w-4 text-center text-[#4F46E5]"></i>
          <span class="flex-1 truncate">${p.title}</span>
          <span class="text-[10px] font-mono text-slate-400">${p.url}</span>
        </div>`).join('');
      box.querySelectorAll('.quick-result-item').forEach(el => {
        el.addEventListener('mousedown', e => {
          e.preventDefault();
          navigateTo(currentList[parseInt(el.dataset.idx, 10)]);
        });
      });
    }
    box.classList.remove('hidden');
  }

  input.addEventListener('focus', () => renderResults(input.value));
  input.addEventListener('input', () => renderResults(input.value));
  input.addEventListener('blur', () => setTimeout(() => box.classList.add('hidden'), 150));
  input.addEventListener('keydown', e => {
    const items = box.querySelectorAll('.quick-result-item');
    if (e.key === 'ArrowDown' && items.length) {
      e.preventDefault();
      activeIdx = (activeIdx + 1) % items.length;
    } else if (e.key === 'ArrowUp' && items.length) {
      e.preventDefault();
      activeIdx = (activeIdx - 1 + items.length) % items.length;
    } else if (e.key === 'Enter' && currentList.length) {
      e.preventDefault();
      navigateTo(currentList[activeIdx] || currentList[0]);
      return;
    } else if (e.key === 'Escape') {
      box.classList.add('hidden');
      input.blur();
      return;
    }
    items.forEach((el, i) => el.classList.toggle('is-active', i === activeIdx));
    if (items[activeIdx]) items[activeIdx].scrollIntoView({ block: 'nearest' });
  });

  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      input.focus();
      input.select();
    } else if (e.key === 'Escape') {
      if (!document.querySelector('.swal2-container.swal2-shown')) {
        const openModals = Array.from(document.querySelectorAll('.fixed.inset-0:not(.hidden)'));
        const modal = openModals[openModals.length - 1];
        if (modal) {
          const closeButton = Array.from(modal.querySelectorAll('button')).find(button => button.querySelector('.fa-xmark'));
          if (closeButton) {
            e.preventDefault();
            closeButton.click();
          }
        }
      }
      setUserMenuOpen(false);
      if (mobileMoreButton) setMobileMoreOpen(false);
      box.classList.add('hidden');
    }
  });
})();

function updateClock() {
  const now = new Date();
  const el = document.getElementById('liveClock');
  if (el) {
    el.textContent = now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' }) + ' • ' + now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
  }
}
updateClock();
setInterval(updateClock, 15000);
</script>

<?php
if (!empty($_SESSION['show_stock_alert'])) {
    $lowCount = (int)$pdo->query("SELECT COUNT(*) FROM medicines WHERE quantity < min_stock")->fetchColumn();
    $expiryCount = 0;
    foreach ($pdo->query("SELECT m.id, m.expiry_date FROM medicines m WHERE m.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchAll() as $expiryMedicine) {
        $dismissed = $pdo->prepare("SELECT COUNT(*) FROM stock_alert_dismissals WHERE medicine_id = ? AND expiry_date = ?");
        $dismissed->execute([(int)$expiryMedicine['id'], (string)$expiryMedicine['expiry_date']]);
        if ((int)$dismissed->fetchColumn() === 0) $expiryCount++;
    }
    unset($_SESSION['show_stock_alert']);
}
?>
<?php if (isset($lowCount, $expiryCount) && ($lowCount > 0 || $expiryCount > 0)): ?>
<script>
  Swal.fire({
    title: 'Medicine Stock Alert',
    html: '<div style="text-align:left"><b class="text-amber-700"><?= $lowCount ?> low-stock medicine<?= $lowCount === 1 ? '' : 's' ?></b><br><b class="text-rose-700"><?= $expiryCount ?> expiry / near-expiry medicine<?= $expiryCount === 1 ? '' : 's' ?></b></div>',
    icon: 'warning',
    confirmButtonText: 'Open Alert Page',
    showCancelButton: true,
    cancelButtonText: 'Later',
    confirmButtonColor: '#4f46e5'
  }).then(result => {
    if (result.isConfirmed) {
      if (typeof window.zaNavigate === 'function') window.zaNavigate('low_stock.php');
      else window.location.href = 'low_stock.php';
    }
  });
</script>
<?php endif; ?>

<?php if (!empty($_SESSION['flash'])): ?>
<script>
  Swal.fire({
    toast: true, position: 'top-end',
    icon: '<?= e($_SESSION['flash']['type']) ?>',
    title: '<?= e($_SESSION['flash']['msg']) ?>',
    showConfirmButton: false, timer: 3000, timerProgressBar: true
  });
</script>
<?php unset($_SESSION['flash']); endif; ?>

<script src="assets/js/ajax-navigation.js?v=<?= filemtime(__DIR__ . '/../assets/js/ajax-navigation.js') ?>"></script>

</body>
</html>
