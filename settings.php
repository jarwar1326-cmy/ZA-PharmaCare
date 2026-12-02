<?php
require_once 'config.php';
requireLogin();

$tab = ($_GET['tab'] ?? 'users') === 'branding' && isAdmin() ? 'branding' : 'users';
$pageTitle = $tab === 'branding' ? 'Pharmacy Branding & Logo' : 'User & Access Settings';

$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$currentUser = $stmt->fetch();
$pharmacy = getPharmacySettings($pdo);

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
            header("Location: settings.php?tab=users"); exit;
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $chk->execute([$newUsername, $userId]);
        if ($chk->fetch()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username is already taken!'];
            header("Location: settings.php?tab=users"); exit;
        }

        $usernameChanged = ($newUsername !== $currentUser['username']);
        $passwordChanged = ($newPass !== '');

        if ($passwordChanged) {
            if (!password_verify($currentPass, $currentUser['password'])) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Current password is incorrect!'];
                header("Location: settings.php?tab=users"); exit;
            }
            if ($newPass !== $confirmPass || strlen($newPass) < 4) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Passwords must match and be at least 4 chars!'];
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
        header("Location: settings.php?tab=users"); exit;
    }

    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Unauthorized action!'];
        header("Location: settings.php?tab=users"); exit;
    }

    // TAB 2: Update Pharmacy Name & Logo
    if ($action === 'update_branding') {
        $pName = trim($_POST['pharmacy_name'] ?? 'ZA-PharmaCare');
        $pTag = trim($_POST['tagline'] ?? '');
        $pPhone = trim($_POST['phone'] ?? '');
        $pAddr = trim($_POST['address'] ?? '');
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

        $pdo->prepare("UPDATE pharmacy_settings SET pharmacy_name=?, tagline=?, phone=?, address=?, logo_path=? WHERE id=1")
            ->execute([$pName, $pTag, $pPhone, $pAddr, $logoPath]);

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy branding & logo updated!'];
        header("Location: settings.php?tab=branding"); exit;
    }

    // Admin User Management
    if ($action === 'add_user') {
        $name = trim($_POST['name'] ?? '');
        $uname = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? 'Staff') === 'Admin' ? 'Admin' : 'Staff';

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
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'New Staff (Half Access) user created!'];
        }
    } elseif ($action === 'toggle_role') {
        $targetId = (int)$_POST['target_id'];
        if ($targetId === $userId) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Cannot change your own role!'];
        } else {
            $newRole = $_POST['new_role'] === 'Admin' ? 'Admin' : 'Staff';
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$newRole, $targetId]);
            if ($newRole === 'Admin') {
                triggerSecurityLock($pdo, "User ID #$targetId promoted to Admin");
                header("Location: locked.php"); exit;
            }
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "User access updated to $newRole!"];
        }
    } elseif ($action === 'delete_user') {
        $targetId = (int)$_POST['target_id'];
        if ($targetId !== $userId) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'User removed!'];
        }
    }

    header("Location: settings.php?tab=users"); exit;
}

$allUsers = isAdmin() ? $pdo->query("SELECT id, name, username, role FROM users ORDER BY id ASC")->fetchAll() : [];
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
    </div>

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
      <h3 class="font-extrabold text-slate-800 text-lg mb-4"><i class="fa-solid fa-user-plus text-emerald-600 mr-2"></i>Add New User / Staff</h3>
      <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
        <input type="hidden" name="action" value="add_user">
        <input type="text" name="name" placeholder="Full Name" required class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <input type="text" name="username" placeholder="Username" required class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <input type="password" name="password" placeholder="Password" required minlength="4" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5">
        <div class="flex gap-2">
          <select name="role" class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-2.5 w-full">
            <option value="Staff">Staff (Half Access)</option>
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
            <tr><th class="p-4">Name</th><th class="p-4">Username</th><th class="p-4">Access Level</th><th class="p-4 text-center">Actions</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($allUsers as $u): $isSelf = ((int)$u['id'] === $userId); ?>
              <tr class="hover:bg-slate-50 transition">
                <td class="p-4 font-bold text-slate-800"><?= e($u['name']) ?> <?= $isSelf ? '<span class="text-[10px] bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1">You</span>' : '' ?></td>
                <td class="p-4 font-mono text-xs text-slate-500"><?= e($u['username']) ?></td>
                <td class="p-4"><span class="px-3 py-1 rounded-full text-xs font-bold <?= $u['role'] === 'Admin' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>"><?= $u['role'] === 'Admin' ? 'Admin (Full)' : 'Staff (Half)' ?></span></td>
                <td class="p-4 text-center">
                  <?php if (!$isSelf): ?>
                    <div class="inline-flex items-center gap-2">
                      <form method="POST" class="inline">
                        <input type="hidden" name="action" value="toggle_role">
                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                        <input type="hidden" name="new_role" value="<?= $u['role'] === 'Admin' ? 'Staff' : 'Admin' ?>">
                        <button type="submit" class="text-xs bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 px-3 py-1.5 rounded-xl font-bold transition">
                          <i class="fa-solid fa-repeat mr-1"></i> Make <?= $u['role'] === 'Admin' ? 'Staff' : 'Admin' ?>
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
syncSettingsExcel($pdo);

<?php include 'includes/layout_bottom.php'; ?>