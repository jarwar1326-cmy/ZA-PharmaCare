<?php
require_once 'config.php';
requireLogin();

$tab = ($_GET['tab'] ?? 'users') === 'branding' && isAdmin() ? 'branding' : 'users';
$pageTitle = $tab === 'branding' ? 'Pharmacy Branding & Logo' : (isAdmin() ? 'User & Access Settings' : 'My Profile Settings');

$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$currentUser = $stmt->fetch();
$pharmacy = getPharmacySettings($pdo);

function storeUserProfilePhoto(array $upload, int $userId) {
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Select a JPG, PNG, or WEBP photo to upload.');
    }
    if (($upload['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Photo size must be 2 MB or less.');
    }
    if (!is_uploaded_file($upload['tmp_name'] ?? '')) {
        throw new RuntimeException('The uploaded photo could not be verified.');
    }

    $imageInfo = getimagesize($upload['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = $imageInfo['mime'] ?? '';
    if (!$imageInfo || !isset($extensions[$mime])) {
        throw new RuntimeException('Invalid image. Use JPG, PNG, or WEBP.');
    }

    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'user_profiles';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the user photo upload folder.');
    }

    $filename = 'user_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($upload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Could not save the uploaded user photo.');
    }

    return 'uploads/user_profiles/' . $filename;
}

function deleteUserProfilePhoto($relativePath) {
    $prefix = 'uploads/user_profiles/';
    if (!$relativePath || strpos($relativePath, $prefix) !== 0) {
        return true;
    }

    $directory = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'user_profiles');
    $filePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
    if ($directory === false || $filePath === false) {
        return true;
    }
    if (strpos($filePath, $directory . DIRECTORY_SEPARATOR) !== 0) {
        return false;
    }
    return unlink($filePath);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // TAB 1: Profile / Password Update
    if ($action === 'update_profile') {
        $newName = trim($_POST['name'] ?? '');
        $newUsername = trim($_POST['username'] ?? '');
        $currentPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if ($newName === '' || $newUsername === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Name and Username are required!'];
            syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $chk->execute([$newUsername, $userId]);
        if ($chk->fetch()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username is already taken!'];
            syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
        }

        $usernameChanged = ($newUsername !== $currentUser['username']);
        $passwordChanged = ($newPass !== '');

        if ($passwordChanged) {
            if (!password_verify($currentPass, $currentUser['password'])) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Current password is incorrect!'];
                syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
            }
            if ($newPass !== $confirmPass || strlen($newPass) < 4) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Passwords must match and be at least 4 chars!'];
                syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
            }
            $pdo->prepare("UPDATE users SET name = ?, username = ?, password = ? WHERE id = ?")
                ->execute([$newName, $newUsername, password_hash($newPass, PASSWORD_DEFAULT), $userId]);
        } else {
            $pdo->prepare("UPDATE users SET name = ?, username = ? WHERE id = ?")
                ->execute([$newName, $newUsername, $userId]);
        }

        $_SESSION['user_name'] = $newName;
        $_SESSION['username'] = $newUsername;

        // SECURITY LOCK: Agar Admin ka username ya password change hua toh alert bhejo aur website lock karo!
        if (isAdmin() && ($passwordChanged || $usernameChanged)) {
            triggerSecurityLock($pdo, "Admin credentials modified by " . $newName . " (User ID #$userId)");
            header("Location: locked.php"); exit;
        }

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Profile updated successfully!'];
        syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
    }

    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Unauthorized action!'];
        syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
    }

    // TAB 2: Update Pharmacy Name, DRAP/FBR, Delivery & Logo
    if ($action === 'update_branding') {
        $pName = trim($_POST['pharmacy_name'] ?? 'ZA-PharmaCare');
        $pTag = trim($_POST['tagline'] ?? '');
        $pPhone = trim($_POST['phone'] ?? '');
        $pAddr = trim($_POST['address'] ?? '');
        $licenseNo = trim($_POST['license_no'] ?? 'DRAP-LHR-001');
        $fbrPosId = trim($_POST['fbr_pos_id'] ?? '');
        $taxRate = max(0, (float)($_POST['tax_rate'] ?? 0));
        $deliveryFee = max(0, (float)($_POST['delivery_fee'] ?? 150));
        $freeMin = max(0, (float)($_POST['free_delivery_min'] ?? 2500));
        $waPhone = trim($_POST['pharmacist_whatsapp'] ?? $pPhone);
        $footerEmail = trim($_POST['footer_email'] ?? '');
        $footerCredit = trim($_POST['footer_credit'] ?? '');
        $storeEnabled = !empty($_POST['store_enabled']) ? 1 : 0;
        $logoPath = $pharmacy['logo_path'];

        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']) && @getimagesize($_FILES['logo']['tmp_name'])) {
                if (!is_dir('uploads')) mkdir('uploads', 0755, true);
                $newFile = 'uploads/logo_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $newFile)) {
                    if ($logoPath && file_exists($logoPath)) @unlink($logoPath);
                    $logoPath = $newFile;
                }
            } else {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid image file! Use PNG, JPG, or WEBP.'];
                header("Location: settings.php?tab=branding"); exit;
            }
        }

        $pdo->prepare("UPDATE pharmacy_settings SET pharmacy_name=?, tagline=?, phone=?, address=?, license_no=?, fbr_pos_id=?, tax_rate=?, delivery_fee=?, free_delivery_min=?, pharmacist_whatsapp=?, footer_email=?, footer_credit=?, store_enabled=?, logo_path=? WHERE id=1")
            ->execute([$pName, $pTag, $pPhone, $pAddr, $licenseNo, $fbrPosId, $taxRate, $deliveryFee, $freeMin, $waPhone, $footerEmail, $footerCredit, $storeEnabled, $logoPath]);
        syncSettingsExcel($pdo);

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy branding, DRAP & delivery settings updated!'];
        header("Location: settings.php?tab=branding"); exit;
    }

    // Admin User Management
    if ($action === 'update_user_photo') {
        $targetId = (int)($_POST['target_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT profile_image FROM users WHERE id = ?");
        $stmt->execute([$targetId]);
        $oldPhoto = $stmt->fetchColumn();
        if ($oldPhoto === false) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'User not found.'];
        } else {
            try {
                $newPhoto = storeUserProfilePhoto($_FILES['profile_image'] ?? [], $targetId);
            } catch (RuntimeException $error) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => $error->getMessage()];
            }
            if (isset($newPhoto)) {
                $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?")->execute([$newPhoto, $targetId]);
                if ($targetId === $userId) {
                    $_SESSION['profile_image'] = $newPhoto;
                }
                $removedOldPhoto = deleteUserProfilePhoto($oldPhoto);
                $_SESSION['flash'] = $removedOldPhoto
                    ? ['type' => 'success', 'msg' => 'User photo updated successfully!']
                    : ['type' => 'warning', 'msg' => 'Photo updated, but the previous photo could not be removed.'];
            }
        }
    } elseif ($action === 'add_user') {
        $name = trim($_POST['name'] ?? '');
        $uname = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? '';

        if (!in_array($role, ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a valid user role.'];
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $chk->execute([$uname]);
            if ($chk->fetch()) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username already exists!'];
            } else {
                $pdo->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)")
                    ->execute([$name, $uname, password_hash($pass, PASSWORD_DEFAULT), $role]);
                if ($role === 'Admin') {
                    triggerSecurityLock($pdo, "New Admin user '$uname' created by " . $_SESSION['user_name']);
                    header("Location: locked.php"); exit;
                }
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "New $role user created!"];
            }
        }
    } elseif ($action === 'update_role') {
        $targetId = (int)$_POST['target_id'];
        $newRole = $_POST['new_role'] ?? '';
        if (!in_array($newRole, ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a valid user role.'];
        } elseif ($targetId === $userId) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Cannot change your own role!'];
        } else {
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$newRole, $targetId]);
            if ($newRole === 'Admin') {
                triggerSecurityLock($pdo, "User ID #$targetId assigned Admin role");
                header("Location: locked.php"); exit;
            }
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "User access updated to $newRole!"];
        }
    } elseif ($action === 'delete_user') {
        $targetId = (int)$_POST['target_id'];
        if ($targetId !== $userId) {
            $stmt = $pdo->prepare("SELECT profile_image FROM users WHERE id = ?");
            $stmt->execute([$targetId]);
            $oldPhoto = $stmt->fetchColumn();
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
            $photoRemoved = $oldPhoto === false || deleteUserProfilePhoto($oldPhoto);
            $_SESSION['flash'] = $photoRemoved
                ? ['type' => 'success', 'msg' => 'User removed!']
                : ['type' => 'warning', 'msg' => 'User removed, but the profile photo could not be deleted.'];
        }
    }

    syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
}

$allUsers = isAdmin() ? $pdo->query("SELECT id, name, username, role, profile_image FROM users ORDER BY id ASC")->fetchAll() : [];
include 'includes/layout_top.php';
?>

<!-- Subpages Navigation Tabs -->
<div class="animate-fade-up flex flex-wrap gap-3 mb-6">
  <a href="settings.php?tab=users" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all flex items-center gap-2 <?= $tab === 'users' ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/25' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
    <i class="fa-solid fa-users-gear"></i> User &amp; Password Settings
  </a>
  <?php if (isAdmin()): ?>
  <a href="settings.php?tab=branding" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all flex items-center gap-2 <?= $tab === 'branding' ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-600/25' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
    <i class="fa-solid fa-store"></i> Pharmacy Name &amp; Logo
  </a>
  <?php endif; ?>
</div>

<?php if ($tab === 'branding' && isAdmin()): ?>
<!-- SUBPAGE 2: PHARMACY BRANDING & LOGO -->
<div class="animate-fade-up max-w-2xl bg-white p-6 md:p-8 rounded-2xl shadow-sm border border-slate-100">
  <div class="flex items-center gap-4 pb-5 mb-6 border-b border-slate-100">
    <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
      <img src="<?= e($pharmacy['logo_path']) ?>" class="w-16 h-16 rounded-2xl object-cover border p-1 bg-slate-50">
    <?php else: ?>
      <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl"><i class="fa-solid fa-store"></i></div>
    <?php endif; ?>
    <div>
      <h3 class="font-extrabold text-lg text-slate-800">Customize Pharmacy Identity</h3>
      <p class="text-xs text-slate-400">Changes will appear on Login, Sidebar &amp; Printed Invoices</p>
    </div>
  </div>

  <form method="POST" enctype="multipart/form-data" class="space-y-4 text-sm">
    <input type="hidden" name="action" value="update_branding">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Pharmacy Name *</label><input type="text" name="pharmacy_name" value="<?= e($pharmacy['pharmacy_name']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Tagline / Subtitle</label><input type="text" name="tagline" value="<?= e($pharmacy['tagline']) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Contact Phone (for Receipts)</label><input type="text" name="phone" value="<?= e($pharmacy['phone']) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Shop Address (for Receipts)</label><input type="text" name="address" value="<?= e($pharmacy['address']) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">DRAP Pharmacy License #</label><input type="text" name="license_no" value="<?= e($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">FBR POS ID (Optional)</label><input type="text" name="fbr_pos_id" value="<?= e($pharmacy['fbr_pos_id'] ?? '') ?>" placeholder="e.g. FBR-10023" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Sales Tax / GST (%)</label><input type="number" step="0.01" min="0" name="tax_rate" value="<?= (float)($pharmacy['tax_rate'] ?? 0) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Pharmacist WhatsApp #</label><input type="text" name="pharmacist_whatsapp" value="<?= e($pharmacy['pharmacist_whatsapp'] ?? $pharmacy['phone']) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Online Delivery Fee (PKR)</label><input type="number" step="1" min="0" name="delivery_fee" value="<?= (float)($pharmacy['delivery_fee'] ?? 150) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Free Delivery Threshold (PKR)</label><input type="number" step="1" min="0" name="free_delivery_min" value="<?= (float)($pharmacy['free_delivery_min'] ?? 2500) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Footer Contact Email</label><input type="email" name="footer_email" value="<?= e($pharmacy['footer_email'] ?? '') ?>" placeholder="<?= e(DEV_EMAIL) ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Footer Developer / Owner Line</label><input type="text" name="footer_credit" value="<?= e($pharmacy['footer_credit'] ?? '') ?>" placeholder="Built by Your Name / Store" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5"></div>
    </div>

    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 pt-1">
      <input type="checkbox" name="store_enabled" value="1" <?= (int)($pharmacy['store_enabled'] ?? 1) === 1 ? 'checked' : '' ?>> Enable Public Online Medicine Storefront (`store.php`)
    </label>

    <div>
      <label class="block text-xs font-bold text-slate-500 mb-1">Upload Pharmacy Logo (PNG, JPG, WEBP)</label>
      <input type="file" name="logo" accept="image/*" class="w-full bg-slate-50 border border-dashed border-slate-300 rounded-xl p-3 text-xs">
    </div>

    <button type="submit" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-bold px-6 py-3 rounded-xl shadow-lg transition">
      <i class="fa-solid fa-check mr-1"></i> Save Branding Settings
    </button>
  </form>
</div>

<?php else: ?>
<!-- SUBPAGE 1: USER & PASSWORD SETTINGS -->
<div class="grid grid-cols-1 <?= isAdmin() ? 'lg:grid-cols-3' : 'max-w-2xl mx-auto' ?> gap-6">
  <div class="animate-fade-up bg-white p-6 rounded-2xl shadow-sm border border-slate-100 h-fit">
    <div class="flex items-center gap-3 pb-4 mb-5 border-b border-slate-100">
      <div class="w-12 h-12 rounded-2xl bg-emerald-500 text-white flex items-center justify-center text-lg shadow-md"><i class="fa-solid fa-user-shield"></i></div>
      <div><h3 class="font-extrabold text-slate-800 text-lg">My Login Settings</h3><p class="text-xs text-slate-400">Update username &amp; password</p></div>
    </div>

    <?php if (isAdmin()): ?>
      <div class="bg-amber-50 border border-amber-200 text-amber-800 p-3 rounded-xl text-xs mb-4">
        <i class="fa-solid fa-shield-halved mr-1"></i> <b>Security Notice:</b> Changing Admin username or password will trigger Developer Verification Lock.
      </div>
    <?php endif; ?>

    <form method="POST" class="space-y-4 text-sm">
      <input type="hidden" name="action" value="update_profile">
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Full Name</label><input type="text" name="name" value="<?= e($currentUser['name']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Login Username</label><input type="text" name="username" value="<?= e($currentUser['username']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>

      <div class="pt-3 border-t border-slate-100 space-y-3">
        <p class="text-xs font-extrabold text-slate-500 uppercase tracking-wider">Change Password (Optional)</p>
        <div class="relative"><label class="block text-xs text-slate-500 mb-1">Current Password</label><input type="password" name="current_password" id="cp" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-3.5 pr-10 py-2.5"><button type="button" onclick="togglePass('cp')" class="absolute right-3 top-8 text-slate-400"><i class="fa-solid fa-eye text-xs"></i></button></div>
        <div class="relative"><label class="block text-xs text-slate-500 mb-1">New Password</label><input type="password" name="new_password" id="np" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-3.5 pr-10 py-2.5"><button type="button" onclick="togglePass('np')" class="absolute right-3 top-8 text-slate-400"><i class="fa-solid fa-eye text-xs"></i></button></div>
        <div class="relative"><label class="block text-xs text-slate-500 mb-1">Confirm New Password</label><input type="password" name="confirm_password" id="cfp" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-3.5 pr-10 py-2.5"><button type="button" onclick="togglePass('cfp')" class="absolute right-3 top-8 text-slate-400"><i class="fa-solid fa-eye text-xs"></i></button></div>
      </div>

      <button type="submit" class="w-full bg-gradient-to-r from-emerald-600 to-teal-500 text-white font-bold py-3 rounded-xl shadow-lg transition">
        <i class="fa-solid fa-floppy-disk mr-1"></i> Save Changes
      </button>
    </form>
  </div>

  <?php if (isAdmin()): ?>
  <div class="animate-fade-up delay-1 lg:col-span-2 space-y-6">
    <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
      <h3 class="font-extrabold text-slate-800 text-lg mb-4"><i class="fa-solid fa-user-plus text-emerald-600 mr-2"></i>Add New User</h3>
      <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
        <input type="hidden" name="action" value="add_user">
        <input type="text" name="name" placeholder="Full Name" required class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <input type="text" name="username" placeholder="Username" required class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <input type="password" name="password" placeholder="Password" required minlength="4" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <div class="flex gap-2">
          <select name="role" class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-2.5 w-full">
            <option value="POS Manager">POS Manager (Dashboard + POS)</option>
            <option value="Inventory Manager">Inventory Manager (Dashboard + Inventory)</option>
            <option value="Admin">Admin (Full Access)</option>
          </select>
          <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 rounded-xl font-bold shrink-0">Add</button>
        </div>
      </form>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
      <div class="p-5 border-b border-slate-100"><h3 class="font-extrabold text-slate-800">Registered Users (<?= count($allUsers) ?>)</h3></div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-500 uppercase text-xs">
            <tr><th class="p-4">Photo</th><th class="p-4">Name</th><th class="p-4">Username</th><th class="p-4">Access Level</th><th class="p-4 text-center">Actions</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($allUsers as $u):
              $isSelf = ((int)$u['id'] === $userId);
              $photoPath = $u['profile_image'] ?? '';
              $photoFile = $photoPath ? __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $photoPath) : '';
            ?>
              <tr class="hover:bg-slate-50 transition">
                <td class="p-4">
                  <?php if ($photoFile && is_file($photoFile)): ?>
                    <img src="<?= e($photoPath) ?>" alt="<?= e($u['name']) ?>" class="w-10 h-10 rounded-full object-cover border border-slate-200">
                  <?php else: ?>
                    <div class="w-10 h-10 rounded-full bg-purple-100 text-purple-700 flex items-center justify-center font-bold"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></div>
                  <?php endif; ?>
                  <form method="POST" enctype="multipart/form-data" class="mt-2 space-y-1">
                    <input type="hidden" name="action" value="update_user_photo">
                    <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                    <input type="file" name="profile_image" accept="image/png,image/jpeg,image/webp" required class="block w-44 text-[10px] text-slate-500">
                    <button type="submit" class="text-[11px] bg-slate-100 hover:bg-purple-100 text-slate-700 px-2.5 py-1 rounded-lg font-bold transition">Save Photo</button>
                  </form>
                </td>
                <td class="p-4 font-bold text-slate-800"><?= e($u['name']) ?> <?= $isSelf ? '<span class="text-[10px] bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1">You</span>' : '' ?></td>
                <td class="p-4 font-mono text-xs text-slate-500"><?= e($u['username']) ?></td>
                <td class="p-4"><span class="px-3 py-1 rounded-full text-xs font-bold <?= $u['role'] === 'Admin' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>"><?= e($u['role']) ?><?= $u['role'] === 'Admin' ? ' (Full Access)' : ($u['role'] === 'POS Manager' ? ' (Dashboard + POS)' : ' (Dashboard + Inventory)') ?></span></td>
                <td class="p-4 text-center">
                  <?php if (!$isSelf): ?>
                    <div class="inline-flex items-center gap-2">
                      <form method="POST" class="inline">
                        <input type="hidden" name="action" value="update_role">
                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                        <select name="new_role" class="text-xs bg-slate-50 border border-slate-200 rounded-xl px-2 py-1.5 font-bold">
                          <option value="Admin" <?= $u['role'] === 'Admin' ? 'selected' : '' ?>>Admin</option>
                          <option value="POS Manager" <?= $u['role'] === 'POS Manager' ? 'selected' : '' ?>>POS Manager</option>
                          <option value="Inventory Manager" <?= $u['role'] === 'Inventory Manager' ? 'selected' : '' ?>>Inventory Manager</option>
                        </select>
                        <button type="submit" class="text-xs bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 px-3 py-1.5 rounded-xl font-bold transition">
                          <i class="fa-solid fa-floppy-disk mr-1"></i> Save Role
                        </button>
                      </form>
                      <button onclick='confirmDeleteUser(<?= (int)$u["id"] ?>, <?= json_encode($u["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-rose-600 hover:bg-rose-50 p-2 rounded-xl transition"><i class="fa-solid fa-trash"></i></button>
                    </div>
                  <?php else: ?><span class="text-xs text-slate-400 italic">Active</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <form id="deleteUserForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="target_id" id="deleteUserId"></form>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
function togglePass(id) {
  const inp = document.getElementById(id);
  inp.type = inp.type === 'password' ? 'text' : 'password';
}
function confirmDeleteUser(id, name) {
  Swal.fire({ title: 'Remove ' + name + '?', text: "This user will no longer be able to login!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, remove' })
  .then(res => { if (res.isConfirmed) { document.getElementById('deleteUserId').value = id; document.getElementById('deleteUserForm').submit(); } });
}
</script>

<?php include 'includes/layout_bottom.php'; ?>