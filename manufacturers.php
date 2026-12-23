<?php
require_once 'config.php';
requireRole(['Admin', 'Inventory Manager']);
$pageTitle = 'Manufacturer Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!canManageInventory()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access denied. Inventory Manager access is required.'];
        header('Location: manufacturers.php'); exit;
    }

    $action = $_POST['action'] ?? '';
    $companyName = trim($_POST['company_name'] ?? '');
    $writeCommitted = false;
    try {
        if ($action === 'add' || $action === 'edit') {
            if ($companyName === '') throw new RuntimeException('Manufacturer name is required.');
            $contact = trim($_POST['contact_person'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $website = trim($_POST['website'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $license = trim($_POST['license_no'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if ($action === 'add') {
                $pdo->prepare('INSERT INTO manufacturers (company_name, contact_person, phone, email, website, address, city, license_no, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$companyName, $contact, $phone, $email, $website, $address, $city, $license, $notes]);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Manufacturer added successfully.'];
            } else {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                if (!$id) throw new RuntimeException('Select a valid manufacturer to update.');
                $existing = $pdo->prepare('SELECT company_name FROM manufacturers WHERE id = ?');
                $existing->execute([$id]);
                $oldName = $existing->fetchColumn();
                if ($oldName === false) throw new RuntimeException('Manufacturer not found.');

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE manufacturers SET company_name = ?, contact_person = ?, phone = ?, email = ?, website = ?, address = ?, city = ?, license_no = ?, notes = ? WHERE id = ?')
                    ->execute([$companyName, $contact, $phone, $email, $website, $address, $city, $license, $notes, $id]);
                $pdo->prepare('UPDATE medicines SET manufacturer = ? WHERE lower(trim(manufacturer)) = lower(trim(?))')
                    ->execute([$companyName, $oldName]);
                $pdo->commit();
                $writeCommitted = true;
                syncInventoryExcel($pdo);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Manufacturer details updated; linked medicines were updated too.'];
            }
        } elseif ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Select a valid manufacturer to delete.');
            $lookup = $pdo->prepare('SELECT company_name FROM manufacturers WHERE id = ?');
            $lookup->execute([$id]);
            $name = $lookup->fetchColumn();
            if ($name === false) throw new RuntimeException('Manufacturer not found.');
            $linked = $pdo->prepare('SELECT COUNT(*) FROM medicines WHERE lower(trim(manufacturer)) = lower(trim(?))');
            $linked->execute([$name]);
            if ((int)$linked->fetchColumn() > 0) {
                throw new RuntimeException('This manufacturer is linked to medicines. Reassign or remove those medicines first.');
            }
            $pdo->prepare('DELETE FROM manufacturers WHERE id = ?')->execute([$id]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Manufacturer deleted.'];
        } else {
            throw new RuntimeException('Unknown manufacturer action.');
        }
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $writeCommitted
            ? 'Manufacturer details were saved, but the inventory CSV could not be refreshed: ' . $error->getMessage()
            : (str_contains(strtolower($error->getMessage()), 'unique')
                ? 'A manufacturer with this name already exists.'
                : 'Could not save manufacturer details: ' . $error->getMessage());
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $message];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $writeCommitted
            ? 'Manufacturer details were saved, but the inventory CSV could not be refreshed: ' . $error->getMessage()
            : $error->getMessage();
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $message];
    }
    header('Location: manufacturers.php'); exit;
}

$manufacturers = $pdo->query('SELECT * FROM manufacturers ORDER BY company_name ASC')->fetchAll();
$productQuery = $pdo->prepare('SELECT id, name, strength, generic_name, category, quantity FROM medicines WHERE lower(trim(manufacturer)) = lower(trim(?)) ORDER BY name ASC, strength ASC');
$productCount = (int)$pdo->query('SELECT COUNT(*) FROM medicines')->fetchColumn();
include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">
  <div class="lg:col-span-1 box-cyan bg-white p-5 rounded-2xl">
    <div class="flex items-start gap-3 mb-4">
      <div class="w-10 h-10 rounded-xl bg-[#CFFAFE] text-[#155E75] flex items-center justify-center"><i class="fa-solid fa-industry"></i></div>
      <div><h2 class="font-bold text-slate-900">Add Manufacturer</h2><p class="text-xs text-slate-500">Contact, licensing and product details</p></div>
    </div>
    <?php if (canManageInventory()): ?>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
      <input type="hidden" name="action" value="add">
      <label class="sm:col-span-2"><span class="block text-xs font-bold text-slate-500 mb-1">Company Name *</span><input name="company_name" required maxlength="160" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">Contact Person</span><input name="contact_person" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">Phone</span><input name="phone" type="tel" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">Email</span><input name="email" type="email" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">Website</span><input name="website" type="url" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">City</span><input name="city" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label><span class="block text-xs font-bold text-slate-500 mb-1">License / Registration</span><input name="license_no" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label class="sm:col-span-2"><span class="block text-xs font-bold text-slate-500 mb-1">Office Address</span><input name="address" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></label>
      <label class="sm:col-span-2"><span class="block text-xs font-bold text-slate-500 mb-1">Notes</span><textarea name="notes" rows="2" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></textarea></label>
      <button class="sm:col-span-2 bg-[#4F46E5] hover:bg-[#3730A3] text-white rounded-full py-2.5 font-bold transition"><i class="fa-solid fa-plus mr-1"></i> Save Manufacturer</button>
    </form>
    <?php else: ?>
      <p class="text-sm text-slate-500">View-only access.</p>
    <?php endif; ?>
  </div>

  <div class="lg:col-span-2 space-y-4">
    <div class="grid grid-cols-2 gap-4">
      <div class="box-indigo bg-white p-5 rounded-2xl"><p class="text-xs font-bold uppercase text-slate-500">Manufacturers</p><p class="text-2xl font-bold text-[#4F46E5] font-mono mt-1"><?= count($manufacturers) ?></p></div>
      <div class="box-emerald bg-white p-5 rounded-2xl"><p class="text-xs font-bold uppercase text-slate-500">Medicine Catalog</p><p class="text-2xl font-bold text-[#059669] font-mono mt-1"><?= $productCount ?></p></div>
    </div>
    <div class="bg-[#EEF2FF] border border-[#C7D2FE] rounded-2xl p-4 text-sm text-[#3730A3]">
      <i class="fa-solid fa-circle-info mr-1"></i> Manufacturers saved here automatically appear in the medicine form and bulk-import template workflow.
    </div>
    <label class="block relative">
      <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400"></i>
      <input id="manufacturerSearch" oninput="filterManufacturers()" placeholder="Search manufacturer, contact, city or product..." class="w-full bg-white border border-[#CBD5E1] rounded-xl pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:border-[#4F46E5]">
    </label>
  </div>
</div>

<div class="space-y-4">
<?php foreach ($manufacturers as $manufacturer):
  $productQuery->execute([$manufacturer['company_name']]);
  $products = $productQuery->fetchAll();
  $productSearch = implode(' ', array_map(static fn($product) => $product['name'] . ' ' . $product['strength'] . ' ' . $product['generic_name'], $products));
  $searchText = strtolower($manufacturer['company_name'] . ' ' . $manufacturer['contact_person'] . ' ' . $manufacturer['phone'] . ' ' . $manufacturer['email'] . ' ' . $manufacturer['city'] . ' ' . $productSearch);
?>
  <article class="manufacturer-card bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden" data-search="<?= e($searchText) ?>">
    <div class="p-5 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
      <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="font-bold text-lg text-slate-900"><?= e($manufacturer['company_name']) ?></h2>
          <span class="px-3 py-1 rounded-full bg-[#CFFAFE] text-[#155E75] text-xs font-bold"><?= count($products) ?> products</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 mt-2 text-sm text-slate-600">
          <?php if ($manufacturer['contact_person']): ?><p><i class="fa-solid fa-user w-5 text-slate-400"></i><?= e($manufacturer['contact_person']) ?></p><?php endif; ?>
          <?php if ($manufacturer['phone']): ?><p><i class="fa-solid fa-phone w-5 text-slate-400"></i><?= e($manufacturer['phone']) ?></p><?php endif; ?>
          <?php if ($manufacturer['email']): ?><p><i class="fa-solid fa-envelope w-5 text-slate-400"></i><?= e($manufacturer['email']) ?></p><?php endif; ?>
          <?php if ($manufacturer['city']): ?><p><i class="fa-solid fa-location-dot w-5 text-slate-400"></i><?= e($manufacturer['city']) ?></p><?php endif; ?>
          <?php if ($manufacturer['website']): ?><p><i class="fa-solid fa-globe w-5 text-slate-400"></i><?= e($manufacturer['website']) ?></p><?php endif; ?>
          <?php if ($manufacturer['license_no']): ?><p><i class="fa-solid fa-id-card w-5 text-slate-400"></i>License: <?= e($manufacturer['license_no']) ?></p><?php endif; ?>
        </div>
        <?php if ($manufacturer['address']): ?><p class="text-xs text-slate-500 mt-2"><?= e($manufacturer['address']) ?></p><?php endif; ?>
        <?php if ($manufacturer['notes']): ?><p class="text-xs text-slate-500 mt-1"><?= e($manufacturer['notes']) ?></p><?php endif; ?>
      </div>
      <?php if (canManageInventory()): ?>
      <details class="w-full lg:w-auto lg:min-w-72">
        <summary class="cursor-pointer text-sm font-bold text-[#4F46E5] hover:text-[#3730A3]">Edit details</summary>
        <form method="POST" class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
          <input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$manufacturer['id'] ?>">
          <input name="company_name" required value="<?= e($manufacturer['company_name']) ?>" placeholder="Company Name" class="sm:col-span-2 border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="contact_person" value="<?= e($manufacturer['contact_person']) ?>" placeholder="Contact Person" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="phone" value="<?= e($manufacturer['phone']) ?>" placeholder="Phone" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="email" type="email" value="<?= e($manufacturer['email']) ?>" placeholder="Email" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="website" type="url" value="<?= e($manufacturer['website']) ?>" placeholder="Website" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="city" value="<?= e($manufacturer['city']) ?>" placeholder="City" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="license_no" value="<?= e($manufacturer['license_no']) ?>" placeholder="License" class="border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <input name="address" value="<?= e($manufacturer['address']) ?>" placeholder="Address" class="sm:col-span-2 border border-[#CBD5E1] rounded-xl px-2.5 py-2">
          <textarea name="notes" rows="2" placeholder="Notes" class="sm:col-span-2 border border-[#CBD5E1] rounded-xl px-2.5 py-2"><?= e($manufacturer['notes']) ?></textarea>
          <button class="sm:col-span-2 bg-[#4F46E5] hover:bg-[#3730A3] text-white rounded-full py-2 font-bold">Update Manufacturer</button>
        </form>
        <form method="POST" onsubmit="return confirm('Delete this manufacturer?');" class="mt-2">
          <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$manufacturer['id'] ?>">
          <button class="text-xs text-[#9F1239] font-bold hover:underline">Delete manufacturer</button>
        </form>
      </details>
      <?php endif; ?>
    </div>
    <div class="border-t border-slate-100 px-5 py-3 bg-[#F8FAFC]">
      <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500 mb-2">Products</h3>
      <?php if ($products): ?>
        <div class="flex flex-wrap gap-2">
          <?php foreach ($products as $product): ?>
          <span class="inline-flex items-center gap-1.5 rounded-xl bg-white border border-[#CBD5E1] px-2.5 py-1.5 text-xs text-slate-700">
            <span class="font-bold"><?= e($product['name']) ?></span><?= $product['strength'] ? '<span class="text-[#0E7490] font-semibold">' . e($product['strength']) . '</span>' : '' ?>
            <span class="text-slate-400 font-mono">Stock <?= (int)$product['quantity'] ?></span>
          </span>
          <?php endforeach; ?>
        </div>
      <?php else: ?><p class="text-xs text-slate-400">No medicines are linked to this manufacturer yet.</p><?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
<?php if (!$manufacturers): ?><div class="bg-white rounded-2xl border border-[#CBD5E1] p-8 text-center text-sm text-slate-500">No manufacturers have been added yet.</div><?php endif; ?>
</div>

<script>
function filterManufacturers() {
  const query = document.getElementById('manufacturerSearch').value.trim().toLowerCase();
  document.querySelectorAll('.manufacturer-card').forEach(card => {
    card.style.display = card.dataset.search.includes(query) ? '' : 'none';
  });
}
</script>
<?php include 'includes/layout_bottom.php'; ?>
