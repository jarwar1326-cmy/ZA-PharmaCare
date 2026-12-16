<?php
require_once 'config.php';
requireLogin();
require_once __DIR__ . '/includes/updater.php';

function settingsCsrfToken() {
    if (empty($_SESSION['settings_csrf_token'])) {
        $_SESSION['settings_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['settings_csrf_token'];
}

function verifySettingsCsrfToken($token) {
    return is_string($token)
        && isset($_SESSION['settings_csrf_token'])
        && hash_equals($_SESSION['settings_csrf_token'], $token);
}

$requestedTab = $_GET['tab'] ?? 'security';
$tab = $requestedTab === 'branding' ? 'general' : $requestedTab;
if (!in_array($tab, ['security', 'users', 'updates', 'general'], true)) {
    $tab = 'security';
}
if (!isAdmin() && in_array($tab, ['users', 'general'], true)) {
    $tab = 'security';
}
$pageTitle = [
    'security' => 'Security Settings',
    'users' => 'User Management',
    'updates' => 'System Updates',
    'general' => 'General Settings',
][$tab];

$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$currentUser = $stmt->fetch();
$pharmacy = getPharmacySettings($pdo);
$updateStatus = $tab === 'updates' && isAdmin() ? getLatestRelease(false) : null;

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

    if (in_array($action, ['add_user', 'change_user_password', 'update_own_password'], true)) {
        if ($action !== 'update_own_password') {
            requireAdmin();
        }
        if (!verifySettingsCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The security form expired. Please try again.'];
            header('Location: settings.php?tab=' . ($action === 'update_own_password' ? 'security' : 'users'));
            exit;
        }
    }

    if (in_array($action, ['check_updates', 'install_update'], true)) {
        requireAdmin();
        if (!verifyUpdateCsrfToken($_POST['csrf_token'] ?? null)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The update request expired. Please try again.'];
            header('Location: settings.php?tab=updates');
            exit;
        }

        if ($action === 'check_updates') {
            $updateStatus = getLatestRelease(true);
            if (empty($updateStatus['ok'])) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not check GitHub while offline or unavailable. The application remains available offline.'];
            } elseif (!empty($updateStatus['available'])) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Version ' . $updateStatus['latest_version'] . ' is ready to install.'];
            } else {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'This installation is up to date (version ' . $updateStatus['current_version'] . ').'];
            }
        } else {
            try {
                $installed = installLatestRelease();
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Updated to version ' . $installed['version'] . '. A protected code backup was saved as ' . $installed['backup'] . '.'];
            } catch (RuntimeException $error) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Update was not completed: ' . $error->getMessage()];
            }
        }
        header('Location: settings.php?tab=updates');
        exit;
    }

    if ($action === 'update_own_password') {
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (!password_verify($currentPassword, $currentUser['password'])) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Current password is incorrect.'];
            header('Location: settings.php?tab=security');
            exit;
        }
        if (strlen($newPassword) < 4 || $newPassword !== $confirmPassword) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'New password and confirmation must match and be at least 4 characters.'];
            header('Location: settings.php?tab=security');
            exit;
        }

        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        if (isAdmin()) {
            triggerSecurityLock($pdo, 'Admin password changed by ' . $_SESSION['user_name'] . ' (User ID #' . $userId . ')');
            header('Location: locked.php');
            exit;
        }

        syncSettingsExcel($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Your password was updated successfully.'];
        header('Location: settings.php?tab=security');
        exit;
    }

    // TAB 1: Profile Update
    if ($action === 'update_profile') {
        $newName = trim($_POST['name'] ?? '');
        $newUsername = trim($_POST['username'] ?? '');
        $currentPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if ($newName === '' || $newUsername === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Name and Username are required!'];
            syncSettingsExcel($pdo);
            header("Location: settings.php?tab=security"); exit;
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? COLLATE NOCASE AND id != ?");
        $chk->execute([$newUsername, $userId]);
        if ($chk->fetch()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Username is already taken!'];
            syncSettingsExcel($pdo);
            header("Location: settings.php?tab=security"); exit;
        }

        $usernameChanged = ($newUsername !== $currentUser['username']);
        $passwordChanged = ($newPass !== '');

        if ($passwordChanged) {
            if (!password_verify($currentPass, $currentUser['password'])) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Current password is incorrect!'];
                syncSettingsExcel($pdo);
                header("Location: settings.php?tab=security"); exit;
            }
            if ($newPass !== $confirmPass || strlen($newPass) < 4) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Passwords must match and be at least 4 chars!'];
                syncSettingsExcel($pdo);
                header("Location: settings.php?tab=security"); exit;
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
        header("Location: settings.php?tab=security"); exit;
    }

    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Unauthorized action!'];
        syncSettingsExcel($pdo);
    header("Location: settings.php?tab=users"); exit;
    }

    // TAB 2: Update Pharmacy Name, DRAP/FBR & Logo
    if ($action === 'update_branding') {
        $pName = trim($_POST['pharmacy_name'] ?? $pharmacy['pharmacy_name']);
        $pTag = trim($_POST['tagline'] ?? '');
        $pPhone = trim($_POST['phone'] ?? '');
        $pAddr = trim($_POST['address'] ?? '');
        $licenseNo = trim($_POST['license_no'] ?? 'DRAP-LHR-001');
        $fbrPosId = trim($_POST['fbr_pos_id'] ?? '');
        $taxRate = max(0, (float)($_POST['tax_rate'] ?? 0));
        $footerEmail = trim($_POST['footer_email'] ?? '');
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
                header("Location: settings.php?tab=general"); exit;
            }
        }

        $pdo->prepare("UPDATE pharmacy_settings SET pharmacy_name=?, tagline=?, phone=?, address=?, license_no=?, fbr_pos_id=?, tax_rate=?, footer_email=?, logo_path=? WHERE id=1")
            ->execute([$pName, $pTag, $pPhone, $pAddr, $licenseNo, $fbrPosId, $taxRate, $footerEmail, $logoPath]);
        syncSettingsExcel($pdo);

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy branding, DRAP & delivery settings updated!'];
        header("Location: settings.php?tab=general"); exit;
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
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $uname = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirmPass = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';

        if ($name === '' || $uname === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Full name and username are required.'];
        } elseif (strlen($pass) < 4 || $pass !== $confirmPass) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Password and confirmation must match and be at least 4 characters.'];
        } elseif (!in_array($role, ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a valid user role.'];
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? COLLATE NOCASE");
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
    } elseif ($action === 'change_user_password') {
        $targetId = is_scalar($_POST['target_id'] ?? null) ? (int)$_POST['target_id'] : 0;
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $targetStmt = $pdo->prepare('SELECT name, username, role FROM users WHERE id = ?');
        $targetStmt->execute([$targetId]);
        $targetUser = $targetStmt->fetch();

        if ($targetId === $userId) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Use the Change Your Password form to update your own account.'];
        } elseif (!$targetUser) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The selected user could not be found.'];
        } elseif (strlen($newPassword) < 4 || $newPassword !== $confirmPassword) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'New password and confirmation must match and be at least 4 characters.'];
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $targetId]);
            if ($targetUser['role'] === 'Admin') {
                triggerSecurityLock($pdo, 'Admin password reset for ' . $targetUser['username'] . ' by ' . $_SESSION['user_name']);
                header('Location: locked.php');
                exit;
            }
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Password updated for ' . $targetUser['name'] . '.'];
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

<style>
  .settings-page { max-width: 1440px; margin: 0 auto; }
  .settings-tabs {
    display: flex; overflow-x: auto; gap: 4px; padding: 0 16px;
    border: 1px solid var(--theme-outline); border-bottom: 0;
    border-radius: 16px 16px 0 0; background: var(--theme-surface);
  }
  .settings-tab {
    display: inline-flex; align-items: center; gap: 9px; min-height: 58px;
    padding: 0 18px; border-bottom: 2px solid transparent; white-space: nowrap;
    color: var(--theme-muted); font-size: 14px; font-weight: 700;
    transition: color 180ms ease, background-color 180ms ease, border-color 180ms ease;
  }
  .settings-tab:hover, .settings-tab[aria-current="page"] {
    color: var(--theme-primary-strong); background: var(--theme-primary-soft);
  }
  .settings-tab[aria-current="page"] { border-bottom-color: var(--theme-primary); }
  .settings-panel {
    padding: clamp(20px, 3vw, 36px); border: 1px solid var(--theme-outline);
    border-radius: 0 0 18px 18px; background: var(--theme-surface);
    box-shadow: 0 14px 32px rgba(14, 80, 72, .08);
  }
  .settings-heading {
    display: flex; align-items: center; gap: 14px; margin-bottom: 24px;
  }
  .settings-heading-icon {
    display: grid; width: 44px; height: 44px; flex: 0 0 auto; place-items: center;
    border-radius: 13px; background: var(--theme-primary-soft); color: var(--theme-primary-strong);
  }
  .settings-field-label {
    display: block; margin-bottom: 7px; color: var(--theme-on-surface);
    font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
  }
  .settings-field {
    width: 100%; min-height: 44px; padding: 10px 13px; border: 1px solid var(--theme-outline);
    border-radius: 11px; background: var(--theme-surface-low); color: var(--theme-on-surface);
    transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
  }
  .settings-field:focus { outline: none; border-color: var(--theme-primary); box-shadow: 0 0 0 3px rgba(14, 126, 117, .16); }
  .settings-users-layout { display: block; }
  .settings-users-list { display: block; }
  .settings-update-placeholder { max-width: 620px; margin: 24px auto; text-align: center; }
  .settings-update-icon {
    display: grid; width: 92px; height: 92px; margin: 0 auto 22px; place-items: center;
    border: 1px solid var(--theme-outline); border-radius: 50%;
    background: var(--theme-surface-low); color: var(--theme-muted); font-size: 34px;
  }
  .settings-user-dialog {
    width: min(560px, calc(100vw - 28px));
    max-width: none;
    max-height: calc(100dvh - 24px);
    margin: auto;
    padding: 0;
    overflow-y: auto;
    border: 1px solid var(--theme-outline);
    border-radius: 20px;
    background: var(--theme-surface);
    color: var(--theme-on-surface);
    box-shadow: 0 24px 70px rgba(11, 45, 40, .28);
    opacity: 0;
    transform: translateY(12px) scale(.98);
    transition: opacity 180ms ease, transform 180ms ease, display 180ms allow-discrete, overlay 180ms allow-discrete;
  }
  .settings-user-dialog[open] { opacity: 1; transform: translateY(0) scale(1); }
  .settings-user-dialog::backdrop {
    background: rgba(8, 27, 24, .58);
    opacity: 0;
    transition: opacity 180ms ease;
  }
  .settings-user-dialog[open]::backdrop { opacity: 1; }
  @starting-style {
    .settings-user-dialog[open] { opacity: 0; transform: translateY(12px) scale(.98); }
    .settings-user-dialog[open]::backdrop { opacity: 0; }
  }
  .settings-user-dialog__content { padding: clamp(20px, 4vw, 30px); }
  @media (max-width: 640px) {
    .settings-tabs { padding: 0 8px; }
    .settings-tab { min-height: 52px; padding: 0 12px; font-size: 12px; }
    .settings-panel { padding: 18px 14px; }
  }
</style>

<div class="settings-page animate-fade-up">
  <nav class="settings-tabs" aria-label="Settings sections">
    <a class="settings-tab" href="settings.php?tab=security" <?= $tab === 'security' ? 'aria-current="page"' : '' ?>>
      <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Security
    </a>
    <?php if (isAdmin()): ?>
    <a class="settings-tab" href="settings.php?tab=users" <?= $tab === 'users' ? 'aria-current="page"' : '' ?>>
      <i class="fa-solid fa-users" aria-hidden="true"></i> Users
    </a>
    <?php endif; ?>
    <a class="settings-tab" href="settings.php?tab=updates" <?= $tab === 'updates' ? 'aria-current="page"' : '' ?>>
      <i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i> Updates
    </a>
    <?php if (isAdmin()): ?>
    <a class="settings-tab" href="settings.php?tab=general" <?= $tab === 'general' ? 'aria-current="page"' : '' ?>>
      <i class="fa-solid fa-gears" aria-hidden="true"></i> General
    </a>
    <?php endif; ?>
  </nav>

<?php if ($tab === 'general' && isAdmin()): ?>
<!-- SUBPAGE 2: PHARMACY BRANDING & LOGO -->
<div class="settings-panel">
  <div class="settings-heading pb-5 mb-6 border-b border-slate-100">
    <?php if (!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path'])): ?>
      <img src="<?= e($pharmacy['logo_path']) ?>" class="w-16 h-16 rounded-2xl object-cover border p-1 bg-slate-50">
    <?php else: ?>
      <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl"><i class="fa-solid fa-store"></i></div>
    <?php endif; ?>
    <div>
      <h3 class="font-extrabold text-lg text-slate-800">Business Configuration</h3>
      <p class="text-xs text-slate-400">Pharmacy details used across your dashboard, login screen and printed receipts.</p>
    </div>
  </div>

  <form method="POST" enctype="multipart/form-data" class="space-y-4 text-sm">
    <input type="hidden" name="action" value="update_branding">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div><label class="settings-field-label">Business Name *</label><input type="text" name="pharmacy_name" value="<?= e($pharmacy['pharmacy_name']) ?>" required class="settings-field"></div>
      <div><label class="settings-field-label">Tagline / Subtitle</label><input type="text" name="tagline" value="<?= e($pharmacy['tagline']) ?>" class="settings-field"></div>
      <div><label class="settings-field-label">Business Phone</label><input type="text" name="phone" value="<?= e($pharmacy['phone']) ?>" class="settings-field"></div>
      <div><label class="settings-field-label">Business Address</label><input type="text" name="address" value="<?= e($pharmacy['address']) ?>" class="settings-field"></div>
      <div><label class="settings-field-label">DRAP Pharmacy License #</label><input type="text" name="license_no" value="<?= e($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?>" class="settings-field"></div>
      <div><label class="settings-field-label">FBR POS ID (Optional)</label><input type="text" name="fbr_pos_id" value="<?= e($pharmacy['fbr_pos_id'] ?? '') ?>" placeholder="e.g. FBR-10023" class="settings-field"></div>
      <div><label class="settings-field-label">Sales Tax / GST (%)</label><input type="number" step="0.01" min="0" name="tax_rate" value="<?= (float)($pharmacy['tax_rate'] ?? 0) ?>" class="settings-field"></div>
      <div><label class="settings-field-label">Footer Contact Email</label><input type="email" name="footer_email" value="<?= e($pharmacy['footer_email'] ?? '') ?>" placeholder="<?= e(DEV_EMAIL) ?>" class="settings-field"></div>
    </div>

    <div class="pt-5 border-t border-slate-100">
      <label class="settings-field-label">Pharmacy Logo</label>
      <p class="text-xs text-slate-400 mb-3">This logo appears on the login screen, sidebar and printed invoices.</p>
      <input type="file" name="logo" accept="image/*" class="w-full bg-slate-50 border border-dashed border-slate-300 rounded-xl p-3 text-xs">
    </div>

    <div class="pt-5 border-t border-slate-100">
      <h4 class="font-bold text-slate-800 mb-3"><i class="fa-solid fa-bell text-emerald-600 mr-2"></i>Notification Preferences</h4>
      <p class="text-xs text-slate-500 mb-4">These are the current dashboard reminder windows. They are displayed here but are not configurable yet.</p>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
          <span class="settings-field-label">Expiry Alert Window</span><strong class="text-emerald-700">30 days</strong>
          <p class="text-xs text-slate-500 mt-1">Medicines expiring within this period appear in Critical Alerts.</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
          <span class="settings-field-label">Customer Refill Reminder</span><strong class="text-emerald-700">7 days</strong>
          <p class="text-xs text-slate-500 mt-1">Upcoming refills are shown on the dashboard for the next week.</p>
        </div>
      </div>
    </div>

    <button type="submit" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-bold px-6 py-3 rounded-xl shadow-lg transition">
      <i class="fa-solid fa-check mr-1"></i> Save All Settings
    </button>
  </form>
</div>
<?php elseif ($tab === 'updates'): ?>
<section class="settings-panel">
  <div class="settings-update-placeholder">
    <div class="settings-update-icon" aria-hidden="true"><i class="fa-solid fa-cloud-arrow-down"></i></div>
    <h3 class="text-2xl font-extrabold text-slate-800">System Updates</h3>
    <p class="text-sm text-slate-500 mt-2">Current version: <strong><?= e(currentAppVersion()) ?></strong></p>
    <?php if (!isAdmin()): ?>
      <p class="text-sm text-slate-500 mt-5">Only an Admin can check and install updates.</p>
    <?php else: ?>
      <?php if (empty($updateStatus['ok'])): ?>
        <p class="text-sm text-amber-700 mt-5"><?= e($updateStatus['error'] ?? 'Update status is unavailable.') ?> The application continues to work offline.</p>
      <?php elseif (!empty($updateStatus['available'])): ?>
        <div class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-left">
          <p class="font-bold text-emerald-900"><?= e($updateStatus['release_name']) ?> is available</p>
          <p class="mt-1 text-sm text-emerald-800">Version <?= e($updateStatus['latest_version']) ?> can be installed now. Pharmacy data, reports, uploaded files, and local environment configuration are excluded from the update.</p>
          <a class="mt-2 inline-flex text-sm font-bold text-emerald-800 underline" href="<?= e($updateStatus['release_url']) ?>" target="_blank" rel="noopener noreferrer">View release notes</a>
        </div>
      <?php else: ?>
        <p class="text-sm text-emerald-700 mt-5">You are using the latest published version (<?= e($updateStatus['current_version']) ?>).</p>
      <?php endif; ?>
      <div class="mt-7 flex flex-wrap justify-center gap-3">
        <form method="POST" action="settings.php?tab=updates">
          <input type="hidden" name="csrf_token" value="<?= e(updateCsrfToken()) ?>">
          <input type="hidden" name="action" value="check_updates">
          <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-slate-800 px-6 py-3.5 font-bold text-white transition hover:bg-slate-700">
            <i class="fa-solid fa-rotate" aria-hidden="true"></i> Check for Updates
          </button>
        </form>
        <?php if (!empty($updateStatus['ok']) && !empty($updateStatus['available'])): ?>
        <form method="POST" action="settings.php?tab=updates" onsubmit="return confirm('Install version <?= e($updateStatus['latest_version']) ?> now? A protected code backup will be created first.');">
          <input type="hidden" name="csrf_token" value="<?= e(updateCsrfToken()) ?>">
          <input type="hidden" name="action" value="install_update">
          <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-6 py-3.5 font-bold text-white transition hover:bg-emerald-800">
            <i class="fa-solid fa-download" aria-hidden="true"></i> Install Update
          </button>
        </form>
        <?php endif; ?>
      </div>
      <p class="text-xs text-slate-400 mt-4">Stable GitHub Releases only. Internet is needed to check and download; the pharmacy software remains usable offline.</p>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php elseif ($tab === 'security'): ?>
<section class="settings-panel max-w-4xl">
  <div class="settings-heading pb-5 mb-6 border-b border-slate-100">
    <div class="settings-heading-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></div>
    <div><h3 class="font-extrabold text-slate-800 text-lg">Security &amp; Profile</h3><p class="text-xs text-slate-400">Update your account details and password.</p></div>
  </div>

  <div class="max-w-2xl">
  <?php if (isAdmin()): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-3 rounded-xl text-xs mb-5">
      <i class="fa-solid fa-shield-halved mr-1"></i> <b>Security Notice:</b> Changing Admin username or password will trigger Developer Verification Lock.
    </div>
  <?php endif; ?>

  <form method="POST" class="space-y-5 text-sm">
    <input type="hidden" name="action" value="update_profile">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div><label class="settings-field-label">Full Name</label><input type="text" name="name" value="<?= e($currentUser['name']) ?>" required class="settings-field"></div>
      <div><label class="settings-field-label">Login Username</label><input type="text" name="username" value="<?= e($currentUser['username']) ?>" required class="settings-field"></div>
    </div>
    <button type="submit" class="inline-flex items-center gap-2 bg-gradient-to-r from-emerald-600 to-teal-500 text-white font-bold px-6 py-3 rounded-xl shadow-lg transition">
      <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Profile
    </button>
  </form>
  <div class="mt-6 border-t border-slate-100 pt-5">
    <h4 class="font-bold text-slate-800">Password</h4>
    <p class="text-xs text-slate-400 mt-1 mb-4">Change your sign-in password in a secure dialog.</p>
    <button type="button" data-open-user-dialog="changeOwnPasswordModal" class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-3 font-bold text-emerald-800 transition hover:bg-emerald-100">
      <i class="fa-solid fa-key" aria-hidden="true"></i> Change Password
    </button>
  </div>
  </div>
</section>
<dialog id="changeOwnPasswordModal" class="settings-user-dialog" aria-labelledby="ownPasswordDialogTitle">
  <div class="settings-user-dialog__content">
    <div class="mb-6 flex items-start justify-between gap-4">
      <div>
        <h3 id="ownPasswordDialogTitle" class="text-xl font-extrabold text-slate-800">Change Your Password</h3>
        <p class="mt-1 text-sm text-slate-500">Enter your current password, then choose a new one.</p>
      </div>
      <button type="button" data-close-user-dialog aria-label="Close dialog" class="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <?php if (isAdmin()): ?>
    <p class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">Changing the Admin password will trigger Developer Verification Lock.</p>
    <?php endif; ?>
    <form method="POST" action="settings.php?tab=security" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(settingsCsrfToken()) ?>">
      <input type="hidden" name="action" value="update_own_password">
      <div><label for="ownCurrentPassword" class="settings-field-label">Current Password</label><input id="ownCurrentPassword" type="password" name="current_password" autocomplete="current-password" required autofocus class="settings-field"></div>
      <div><label for="ownNewPassword" class="settings-field-label">New Password</label><input id="ownNewPassword" type="password" name="new_password" autocomplete="new-password" minlength="4" required class="settings-field"></div>
      <div><label for="ownConfirmPassword" class="settings-field-label">Confirm New Password</label><input id="ownConfirmPassword" type="password" name="confirm_password" autocomplete="new-password" minlength="4" required class="settings-field"></div>
      <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 font-bold text-white transition hover:bg-emerald-800">
        <i class="fa-solid fa-key" aria-hidden="true"></i> Update Password
      </button>
    </form>
  </div>
</dialog>
<?php elseif ($tab === 'users' && isAdmin()): ?>
<div class="settings-users-layout">
  <div class="settings-users-list animate-fade-up delay-1">
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 p-5">
        <div>
          <h3 class="font-extrabold text-slate-800">System Users (<?= count($allUsers) ?>)</h3>
          <p class="mt-1 text-xs text-slate-400">Passwords are stored securely and are never displayed here.</p>
        </div>
        <button type="button" data-open-user-dialog="addUserModal" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 font-bold text-white shadow-sm transition hover:bg-emerald-800">
          <i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add New User
        </button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-500 uppercase text-xs">
            <tr><th class="p-4">Photo</th><th class="p-4">Name / Username</th><th class="p-4">Role</th><th class="p-4 text-center">Actions</th></tr>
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
                <td class="p-4">
                  <div class="font-bold text-slate-800"><?= e($u['name']) ?> <?= $isSelf ? '<span class="text-[10px] bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1">You</span>' : '' ?></div>
                  <div class="font-mono text-xs text-slate-500 mt-1"><?= e($u['username']) ?></div>
                </td>
                <td class="p-4"><span class="px-3 py-1 rounded-full text-xs font-bold <?= $u['role'] === 'Admin' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>"><?= e($u['role']) ?><?= $u['role'] === 'Admin' ? ' (Full Access)' : ($u['role'] === 'POS Manager' ? ' (Dashboard + POS)' : ' (Dashboard + Inventory)') ?></span></td>
                <td class="p-4 text-center">
                  <?php if (!$isSelf): ?>
                    <div class="inline-flex flex-wrap items-center justify-center gap-2">
                      <button type="button" data-open-user-dialog="changeUserPasswordModal" data-user-id="<?= (int)$u['id'] ?>" data-user-name="<?= e($u['name']) ?>" data-user-role="<?= e($u['role']) ?>" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 transition hover:bg-emerald-100">
                        <i class="fa-solid fa-key" aria-hidden="true"></i> Change Password
                      </button>
                      <form method="POST" class="inline-flex flex-wrap items-center gap-2">
                        <input type="hidden" name="action" value="update_role">
                        <input type="hidden" name="target_id" value="<?= (int)$u['id'] ?>">
                        <select name="new_role" aria-label="Role for <?= e($u['name']) ?>" class="text-xs bg-slate-50 border border-slate-200 rounded-xl px-2 py-1.5 font-bold">
                          <option value="Admin" <?= $u['role'] === 'Admin' ? 'selected' : '' ?>>Admin</option>
                          <option value="POS Manager" <?= $u['role'] === 'POS Manager' ? 'selected' : '' ?>>POS Manager</option>
                          <option value="Inventory Manager" <?= $u['role'] === 'Inventory Manager' ? 'selected' : '' ?>>Inventory Manager</option>
                        </select>
                        <button type="submit" class="text-xs bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 px-3 py-1.5 rounded-xl font-bold transition">
                          <i class="fa-solid fa-floppy-disk mr-1"></i> Save Role
                        </button>
                      </form>
                      <button type="button" aria-label="Remove <?= e($u['name']) ?>" onclick='confirmDeleteUser(<?= (int)$u["id"] ?>, <?= json_encode($u["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-rose-600 hover:bg-rose-50 p-2 rounded-xl transition"><i class="fa-solid fa-trash"></i></button>
                    </div>
                  <?php else: ?><span class="text-xs text-slate-400 italic">Active</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($allUsers)): ?><tr><td colspan="4" class="p-8 text-center text-sm text-slate-400">No users have been added yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <form id="deleteUserForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="target_id" id="deleteUserId"></form>
</div>
<dialog id="addUserModal" class="settings-user-dialog" aria-labelledby="addUserDialogTitle">
  <div class="settings-user-dialog__content">
    <div class="mb-6 flex items-start justify-between gap-4">
      <div>
        <h3 id="addUserDialogTitle" class="text-xl font-extrabold text-slate-800">Create a User</h3>
        <p class="mt-1 text-sm text-slate-500">Enter account details and choose the right access role.</p>
      </div>
      <button type="button" data-close-user-dialog aria-label="Close dialog" class="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <form method="POST" action="settings.php?tab=users" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(settingsCsrfToken()) ?>">
      <input type="hidden" name="action" value="add_user">
      <div><label for="newUserName" class="settings-field-label">Full Name</label><input id="newUserName" type="text" name="name" autocomplete="name" required autofocus class="settings-field"></div>
      <div><label for="newUsername" class="settings-field-label">Username</label><input id="newUsername" type="text" name="username" autocomplete="username" required class="settings-field"></div>
      <div><label for="newUserPassword" class="settings-field-label">Password</label><input id="newUserPassword" type="password" name="password" autocomplete="new-password" minlength="4" required class="settings-field"></div>
      <div><label for="newUserConfirmPassword" class="settings-field-label">Confirm Password</label><input id="newUserConfirmPassword" type="password" name="confirm_password" autocomplete="new-password" minlength="4" required class="settings-field"></div>
      <div>
        <label for="newUserRole" class="settings-field-label">User Role</label>
        <select id="newUserRole" name="role" required class="settings-field">
          <option value="POS Manager">POS Manager (Dashboard + POS)</option>
          <option value="Inventory Manager">Inventory Manager (Dashboard + Inventory)</option>
          <option value="Admin">Admin (Full Access)</option>
        </select>
      </div>
      <p class="rounded-xl bg-blue-50 p-3 text-xs text-blue-700">Access to pages and actions depends on the selected role. Creating an Admin account triggers Developer Verification Lock.</p>
      <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 font-bold text-white transition hover:bg-emerald-800">
        <i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create User
      </button>
    </form>
  </div>
</dialog>
<dialog id="changeUserPasswordModal" class="settings-user-dialog" aria-labelledby="changeUserPasswordDialogTitle">
  <div class="settings-user-dialog__content">
    <div class="mb-6 flex items-start justify-between gap-4">
      <div>
        <h3 id="changeUserPasswordDialogTitle" class="text-xl font-extrabold text-slate-800">Change Password</h3>
        <p class="mt-1 text-sm text-slate-500">Set a new sign-in password for <strong id="passwordTargetName"></strong>.</p>
      </div>
      <button type="button" data-close-user-dialog aria-label="Close dialog" class="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <p id="adminPasswordResetWarning" hidden class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">Resetting an Admin password triggers Developer Verification Lock.</p>
    <form method="POST" action="settings.php?tab=users" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(settingsCsrfToken()) ?>">
      <input type="hidden" name="action" value="change_user_password">
      <input type="hidden" name="target_id" id="passwordTargetId">
      <div><label for="resetUserPassword" class="settings-field-label">New Password</label><input id="resetUserPassword" type="password" name="new_password" autocomplete="new-password" minlength="4" required autofocus class="settings-field"></div>
      <div><label for="resetUserConfirmPassword" class="settings-field-label">Confirm New Password</label><input id="resetUserConfirmPassword" type="password" name="confirm_password" autocomplete="new-password" minlength="4" required class="settings-field"></div>
      <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 font-bold text-white transition hover:bg-emerald-800">
        <i class="fa-solid fa-key" aria-hidden="true"></i> Save New Password
      </button>
    </form>
  </div>
</dialog>
<?php endif; ?>

<script>
function confirmDeleteUser(id, name) {
  Swal.fire({ title: 'Remove ' + name + '?', text: "This user will no longer be able to login!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, remove' })
  .then(res => { if (res.isConfirmed) { document.getElementById('deleteUserId').value = id; document.getElementById('deleteUserForm').requestSubmit(); } });
}
document.querySelectorAll('[data-open-user-dialog]').forEach(button => {
  button.addEventListener('click', () => {
    const dialog = document.getElementById(button.dataset.openUserDialog);
    if (!dialog || dialog.open) return;
    if (dialog.id === 'changeUserPasswordModal') {
      document.getElementById('passwordTargetId').value = button.dataset.userId;
      document.getElementById('passwordTargetName').textContent = button.dataset.userName;
      document.getElementById('adminPasswordResetWarning').hidden = button.dataset.userRole !== 'Admin';
    }
    dialog.showModal();
  });
});
document.querySelectorAll('.settings-user-dialog').forEach(dialog => {
  dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  });
});
document.querySelectorAll('[data-close-user-dialog]').forEach(button => {
  button.addEventListener('click', () => button.closest('dialog').close());
});
</script>

<?php include 'includes/layout_bottom.php'; ?>