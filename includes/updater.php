<?php

const UPDATE_REPOSITORY = 'jarwar1326-cmy/ZA-PharmaCare';
const UPDATE_CACHE_TTL = 21600;

function currentAppVersion() {
    $versionPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'VERSION.txt';
    $version = is_file($versionPath) ? trim((string)file_get_contents($versionPath)) : '';
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        throw new RuntimeException('The local application version file is missing or invalid.');
    }
    return $version;
}

function updateCsrfToken() {
    if (empty($_SESSION['update_csrf_token'])) {
        $_SESSION['update_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['update_csrf_token'];
}

function verifyUpdateCsrfToken($token) {
    return is_string($token)
        && isset($_SESSION['update_csrf_token'])
        && hash_equals($_SESSION['update_csrf_token'], $token);
}

function updaterValidateUrl($url) {
    $parts = parse_url((string)$url);
    $allowedHosts = ['github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com'];
    if (!is_array($parts)
        || ($parts['scheme'] ?? '') !== 'https'
        || !in_array(strtolower($parts['host'] ?? ''), $allowedHosts, true)
        || (isset($parts['port']) && (int)$parts['port'] !== 443)
        || isset($parts['user'])
        || isset($parts['pass'])) {
        throw new RuntimeException('GitHub supplied an invalid update download URL.');
    }
    return $url;
}

function updaterFetchLatestRelease() {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required to check for software updates.');
    }

    $url = 'https://api.github.com/repos/' . UPDATE_REPOSITORY . '/releases/latest';
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
        CURLOPT_USERAGENT => 'ZA-PharmaCare-Updater',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_error($handle);
    curl_close($handle);

    if ($response === false || $status !== 200) {
        throw new RuntimeException($curlError !== '' ? 'GitHub update check failed: ' . $curlError : 'GitHub update check failed with HTTP ' . $status . '.');
    }

    $release = json_decode($response, true);
    if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
        throw new RuntimeException('GitHub did not return a published stable release.');
    }
    $tag = (string)($release['tag_name'] ?? '');
    if (!preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $matches)) {
        throw new RuntimeException('The latest GitHub release must use a stable semantic version tag such as v1.2.3.');
    }

    $assets = [];
    foreach (($release['assets'] ?? []) as $asset) {
        if (isset($asset['name'], $asset['browser_download_url'])) {
            $assets[$asset['name']] = updaterValidateUrl($asset['browser_download_url']);
        }
    }
    if (!isset($assets['za-pharmacare-update.zip'], $assets['za-pharmacare-update.zip.sha256'])) {
        throw new RuntimeException('The latest release is missing its update ZIP or SHA-256 checksum.');
    }

    $version = $matches[1];
    return [
        'ok' => true,
        'current_version' => currentAppVersion(),
        'latest_version' => $version,
        'available' => version_compare($version, currentAppVersion(), '>'),
        'release_name' => substr((string)($release['name'] ?? ('Version ' . $version)), 0, 160),
        'release_url' => updaterValidateUrl($release['html_url'] ?? ''),
        'published_at' => (string)($release['published_at'] ?? ''),
        'assets' => [
            'package' => $assets['za-pharmacare-update.zip'],
            'checksum' => $assets['za-pharmacare-update.zip.sha256'],
        ],
        'checked_at' => time(),
    ];
}

function getLatestRelease($forceRefresh = false) {
    $cachePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '.update-cache.json';
    if (!$forceRefresh && is_file($cachePath)) {
        $cached = json_decode((string)file_get_contents($cachePath), true);
        $cacheTtl = is_array($cached) && !empty($cached['ok']) ? UPDATE_CACHE_TTL : 300;
        if (is_array($cached) && isset($cached['checked_at'])
            && time() >= (int)$cached['checked_at']
            && time() - (int)$cached['checked_at'] < $cacheTtl) {
            return $cached;
        }
    }

    try {
        $release = updaterFetchLatestRelease();
        $encoded = json_encode($release, JSON_UNESCAPED_SLASHES);
        if ($encoded !== false && file_put_contents($cachePath, $encoded, LOCK_EX) === false) {
            $release['cache_warning'] = 'The update check succeeded, but its local cache could not be saved.';
        }
        return $release;
    } catch (RuntimeException $error) {
        $failure = ['ok' => false, 'error' => $error->getMessage(), 'current_version' => currentAppVersion(), 'checked_at' => time()];
        $encoded = json_encode($failure, JSON_UNESCAPED_SLASHES);
        if ($encoded !== false && file_put_contents($cachePath, $encoded, LOCK_EX) === false) {
            $failure['cache_warning'] = 'The failed update check could not be cached.';
        }
        return $failure;
    }
}

function updaterDownload($url, $destination, $maxBytes) {
    $url = updaterValidateUrl($url);
    for ($redirect = 0; $redirect <= 4; $redirect++) {
        $output = fopen($destination, 'wb');
        if ($output === false) {
            throw new RuntimeException('Could not create a temporary update download.');
        }
        $downloaded = 0;
        $location = '';
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_USERAGENT => 'ZA-PharmaCare-Updater',
            CURLOPT_HTTPHEADER => ['Accept: application/octet-stream'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, $header) use (&$location) {
                if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, $data) use ($output, &$downloaded, $maxBytes) {
                $length = strlen($data);
                if ($downloaded + $length > $maxBytes) {
                    return 0;
                }
                $written = fwrite($output, $data);
                if ($written === false || $written !== $length) {
                    return 0;
                }
                $downloaded += $written;
                return $written;
            },
        ]);
        $success = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);
        fclose($output);

        if ($success === false) {
            throw new RuntimeException($downloaded >= $maxBytes ? 'The update download exceeded its allowed size.' : 'The update download failed: ' . $curlError);
        }
        if ($status >= 300 && $status < 400 && $location !== '') {
            if ($redirect === 4) {
                throw new RuntimeException('The update download exceeded the redirect limit.');
            }
            if (strpos($location, '/') === 0) {
                $parts = parse_url($url);
                $location = $parts['scheme'] . '://' . $parts['host'] . $location;
            }
            $url = updaterValidateUrl($location);
            continue;
        }
        if ($status !== 200 || $downloaded === 0) {
            throw new RuntimeException('The update download failed with HTTP ' . $status . '.');
        }
        return;
    }
    throw new RuntimeException('The update download could not be completed.');
}

function updaterPackagePathIsAllowed($path) {
    if ($path === '' || strpos($path, '\\') !== false || $path[0] === '/' || preg_match('/[\x00-\x1f]/', $path)) {
        return false;
    }
    foreach (explode('/', $path) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }
    return preg_match('/^[A-Za-z0-9_.-]+\.php$/', $path) === 1
        || $path === 'VERSION.txt'
        || strpos($path, 'assets/') === 0
        || strpos($path, 'includes/') === 0;
}

function updaterReadPackage($archivePath, $extractPath) {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PHP ZIP support is required to install software updates.');
    }
    $zip = new ZipArchive();
    if ($zip->open($archivePath) !== true) {
        throw new RuntimeException('The downloaded update package is not a valid ZIP file.');
    }
    if ($zip->numFiles < 1 || $zip->numFiles > 1000) {
        $zip->close();
        throw new RuntimeException('The update package contains an invalid number of files.');
    }

    $files = [];
    $totalSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = $stat['name'] ?? '';
        if (substr($name, -1) === '/') {
            $zip->close();
            throw new RuntimeException('The update package contains an unsupported directory entry.');
        }
        if (!updaterPackagePathIsAllowed($name) || isset($files[$name])) {
            $zip->close();
            throw new RuntimeException('The update package contains an unsafe or duplicate file path.');
        }
        $size = (int)($stat['size'] ?? 0);
        $totalSize += $size;
        if ($size > 20000000 || $totalSize > 150000000) {
            $zip->close();
            throw new RuntimeException('The update package exceeds the allowed expanded size.');
        }
        $opsys = 0;
        $attributes = 0;
        if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)
            && $opsys === ZipArchive::OPSYS_UNIX
            && (($attributes >> 16) & 0170000) === 0120000) {
            $zip->close();
            throw new RuntimeException('The update package contains an unsupported symbolic link.');
        }
        $files[$name] = $size;
    }
    if (!isset($files['VERSION.txt'])) {
        $zip->close();
        throw new RuntimeException('The update package is missing its version file.');
    }
    if (!is_dir($extractPath) && !mkdir($extractPath, 0700, true) && !is_dir($extractPath)) {
        $zip->close();
        throw new RuntimeException('Could not create a protected update staging folder.');
    }
    if (!$zip->extractTo($extractPath)) {
        $zip->close();
        throw new RuntimeException('Could not unpack the verified update package.');
    }
    $zip->close();
    $version = trim((string)file_get_contents($extractPath . DIRECTORY_SEPARATOR . 'VERSION.txt'));
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        throw new RuntimeException('The update package version file is invalid.');
    }
    return ['files' => $files, 'version' => $version];
}

function updaterCreateBackup(array $files, $backupPath) {
    $zip = new ZipArchive();
    if ($zip->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create a protected pre-update backup.');
    }
    $root = dirname(__DIR__);
    foreach ($files as $relativePath => $size) {
        $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (is_link($target)) {
            $zip->close();
            throw new RuntimeException('A symbolic link was found in the application files; update cancelled.');
        }
        if (is_file($target) && !$zip->addFile($target, $relativePath)) {
            $zip->close();
            throw new RuntimeException('Could not add an application file to the pre-update backup.');
        }
    }
    if (!$zip->close()) {
        throw new RuntimeException('Could not finish the pre-update backup.');
    }
}

function updaterEnsureSafeTarget($root, $relativePath) {
    $segments = explode('/', $relativePath);
    array_pop($segments);
    $directory = $root;
    foreach ($segments as $segment) {
        $directory .= DIRECTORY_SEPARATOR . $segment;
        if (is_link($directory)) {
            throw new RuntimeException('A symbolic link blocks a safe update path.');
        }
        if (!is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory)) {
            throw new RuntimeException('Could not create an application update folder.');
        }
    }
    $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_link($target)) {
        throw new RuntimeException('A symbolic link blocks a safe update file.');
    }
    return $target;
}

function updaterRestoreBackup($backupPath, array $packageFiles) {
    $zip = new ZipArchive();
    if ($zip->open($backupPath) !== true) {
        throw new RuntimeException('The pre-update backup could not be opened for rollback.');
    }
    $root = dirname(__DIR__);
    $restored = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $relativePath = $zip->getNameIndex($i);
        if (!updaterPackagePathIsAllowed($relativePath)) {
            $zip->close();
            throw new RuntimeException('The pre-update backup contains an invalid path.');
        }
        $target = updaterEnsureSafeTarget($root, $relativePath);
        $stream = $zip->getStream($relativePath);
        if ($stream === false) {
            $zip->close();
            throw new RuntimeException('A pre-update file could not be read during rollback.');
        }
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false || file_put_contents($target, $contents, LOCK_EX) === false) {
            $zip->close();
            throw new RuntimeException('A pre-update file could not be restored during rollback.');
        }
        $restored[$relativePath] = true;
    }
    $zip->close();
    foreach ($packageFiles as $relativePath => $size) {
        if (!isset($restored[$relativePath])) {
            $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_file($target) && !unlink($target)) {
                throw new RuntimeException('A newly installed file could not be removed during rollback.');
            }
        }
    }
}

function updaterRemoveTree($directory) {
    if (!is_dir($directory) || is_link($directory)) {
        return;
    }
    foreach (scandir($directory) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($path) && !is_link($path)) {
            updaterRemoveTree($path);
        } elseif (!unlink($path)) {
            throw new RuntimeException('A temporary update file could not be removed.');
        }
    }
    if (!rmdir($directory)) {
        throw new RuntimeException('A temporary update folder could not be removed.');
    }
}

function installLatestRelease() {
    $release = getLatestRelease(true);
    if (empty($release['ok'])) {
        throw new RuntimeException($release['error'] ?? 'Could not verify the latest GitHub release.');
    }
    if (empty($release['available'])) {
        throw new RuntimeException('This installation is already up to date.');
    }

    $databasePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
    $updatesPath = $databasePath . DIRECTORY_SEPARATOR . '.updates';
    $backupPath = $databasePath . DIRECTORY_SEPARATOR . 'update-backups';
    foreach ([$updatesPath, $backupPath] as $directory) {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create protected update storage inside database/.');
        }
    }
    $stagePath = $updatesPath . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12));
    if (!mkdir($stagePath, 0700)) {
        throw new RuntimeException('Could not create a protected update staging folder.');
    }
    $archivePath = $stagePath . DIRECTORY_SEPARATOR . 'update.zip';
    $checksumPath = $stagePath . DIRECTORY_SEPARATOR . 'update.sha256';
    $extractPath = $stagePath . DIRECTORY_SEPARATOR . 'files';
    $backupFile = $backupPath . DIRECTORY_SEPARATOR . 'update-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
    $backupCreated = false;

    try {
        updaterDownload($release['assets']['package'], $archivePath, 50000000);
        updaterDownload($release['assets']['checksum'], $checksumPath, 4096);
        $checksumText = (string)file_get_contents($checksumPath);
        if (!preg_match('/\b([a-f0-9]{64})\b/i', $checksumText, $matches)) {
            throw new RuntimeException('The release checksum file is invalid.');
        }
        $actualChecksum = hash_file('sha256', $archivePath);
        if ($actualChecksum === false || !hash_equals(strtolower($matches[1]), strtolower($actualChecksum))) {
            throw new RuntimeException('The downloaded update package failed its SHA-256 integrity check.');
        }

        $package = updaterReadPackage($archivePath, $extractPath);
        if ($package['version'] !== $release['latest_version'] || version_compare($package['version'], currentAppVersion(), '<=')) {
            throw new RuntimeException('The update package version does not match the verified release.');
        }
        updaterCreateBackup($package['files'], $backupFile);
        $backupCreated = true;

        $root = dirname(__DIR__);
        try {
            foreach ($package['files'] as $relativePath => $size) {
                $source = $extractPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                $target = updaterEnsureSafeTarget($root, $relativePath);
                if (!is_file($source) || !copy($source, $target)) {
                    throw new RuntimeException('Could not install application file: ' . $relativePath);
                }
                if (function_exists('opcache_invalidate')) {
                    opcache_invalidate($target, true);
                }
            }
        } catch (RuntimeException $error) {
            updaterRestoreBackup($backupFile, $package['files']);
            throw new RuntimeException($error->getMessage() . ' The previous application files were restored.');
        }
        return ['version' => $package['version'], 'backup' => basename($backupFile)];
    } finally {
        if (is_dir($stagePath)) {
            updaterRemoveTree($stagePath);
        }
        if (!$backupCreated && is_file($backupFile) && !unlink($backupFile)) {
            throw new RuntimeException('An incomplete update backup could not be removed.');
        }
    }
}
