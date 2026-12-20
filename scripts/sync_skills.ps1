param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
)

$ErrorActionPreference = "Stop"
$skillsPath = Join-Path $Root "skills.md"
if (-not (Test-Path $skillsPath)) {
    Write-Error "skills.md not found at $skillsPath"
    exit 1
}

$ignoreDirs = @('.git', 'node_modules', 'vendor', 'data', 'database', 'uploads')
$ignoreFiles = @('Thumbs.db', '.DS_Store', '.database.lock')

function Get-TreeLines {
    param([string]$Dir, [string]$Prefix = "")
    $lines = @()
    $entries = Get-ChildItem -LiteralPath $Dir -Force | Where-Object {
        if ($_.PSIsContainer) { $ignoreDirs -notcontains $_.Name }
        else {
            $ignoreFiles -notcontains $_.Name -and $_.Name -notlike '*.tmp' -and $_.Name -notlike '.env*'
        }
    } | Sort-Object @{Expression = { -not $_.PSIsContainer }}, Name

    for ($i = 0; $i -lt $entries.Count; $i++) {
        $entry = $entries[$i]
        $isLast = ($i -eq ($entries.Count - 1))
        $boxV = [char]0x2502
        $boxH = [char]0x2500
        $boxTee = [char]0x251C
        $boxCorner = [char]0x2514
        $connector = if ($isLast) { "$boxCorner$boxH$boxH " } else { "$boxTee$boxH$boxH " }
        $childPrefix = if ($isLast) { "$Prefix    " } else { "$Prefix$boxV   " }
        if ($entry.PSIsContainer) {
            $lines += "$Prefix$connector$($entry.Name)/"
            $lines += Get-TreeLines -Dir $entry.FullName -Prefix $childPrefix
        } else {
            $lines += "$Prefix$connector$($entry.Name)"
        }
    }
    return $lines
}

# 1. Build Directory Tree
$treeLines = @("ZA-PharmaCare/") + (Get-TreeLines -Dir $Root)
$treeBlock = ($treeLines -join "`n")

# 2. Scan PHP Routes & Actions
$phpFiles = Get-ChildItem -LiteralPath $Root -Filter "*.php" -Recurse -File | Where-Object {
    $_.FullName -notmatch '\\\.git\\'
} | Sort-Object FullName

$routeRows = @()
foreach ($f in $phpFiles) {
    $rel = $f.FullName.Substring($Root.Length + 1).Replace('\', '/')
    $content = Get-Content -LiteralPath $f.FullName -Raw -Encoding UTF8

    # Auth guard detection
    $guard = "Public"
    if ($rel -eq 'config.php') { $guard = "Core Bootstrap" }
    elseif ($rel -like 'includes/*') { $guard = "Partial" }
    elseif ($rel -like 'api_*') { $guard = "JSON Session + Lock" }
    elseif ($content -match 'requireAdmin\s*\(') { $guard = "requireAdmin()" }
    elseif ($content -match 'requireRole\s*\(') { $guard = "requireRole()" }
    elseif ($content -match 'requireLogin\s*\(') { $guard = "requireLogin()" }

    # Page titles detection
    if ($content -match '\$pageTitle\s*=\s*\$tab\s*===\s*''branding''\s*\?\s*''([^'']+)''\s*:\s*''([^'']+)''') {
        $titleStr = "$($Matches[1]) / $($Matches[2])"
    } else {
        $titles = [regex]::Matches($content, '\$pageTitle\s*=\s*''([^'']+)''') | ForEach-Object { $_.Groups[1].Value }
        $titleStr = if ($titles.Count -gt 0) { ($titles | Select-Object -Unique) -join ' / ' } else { '-' }
    }

    # POST actions & GET params detection
    $postActions = @(
        [regex]::Matches($content, '(?:\$(?:action|act)|\$_POST\[''action''\](?:\s*\?\?\s*'''')?\s*\))\s*===\s*''([^'']+)''') | ForEach-Object { $_.Groups[1].Value }
    ) | Select-Object -Unique
    if ($postActions.Count -eq 0) {
        $postActions = @([regex]::Matches($content, '\$_POST\[''action''\]\s*\?\?\s*''''\)\s*===\s*''([^'']+)''') | ForEach-Object { $_.Groups[1].Value }) | Select-Object -Unique
    }
    $getParams = @([regex]::Matches($content, '\$_GET\[''([^'']+)''\]') | ForEach-Object { $_.Groups[1].Value }) | Select-Object -Unique

    $actionsParts = @()
    if ($postActions.Count -gt 0) { $actionsParts += ("POST: " + (($postActions | ForEach-Object { "``$_``" }) -join ", ")) }
    if ($getParams.Count -gt 0) { $actionsParts += ("GET: " + (($getParams | ForEach-Object { "``$_``" }) -join ", ")) }
    if ($actionsParts.Count -eq 0) {
        if ($rel -eq 'api_checkout.php') { $actionsParts += 'JSON `POST` (`items`, `customer_name`, `payment_method`, `discount`)' }
        elseif ($content -match "REQUEST_METHOD'\s*\]\s*===\s*'POST'") {
            $postInputs = [regex]::Matches($content, "\`$_POST\['([^']+)'\]") | ForEach-Object { $_.Groups[1].Value } | Select-Object -Unique
            if ($postInputs.Count -gt 0) { $actionsParts += ("POST (" + (($postInputs | ForEach-Object { "``$_``" }) -join ", ") + ")") }
        }
    }
    $actionsStr = if ($actionsParts.Count -gt 0) { $actionsParts -join "; " } else { "-" }

    $routeRows += "| ``$rel`` | ``$guard`` | ``$titleStr`` | $actionsStr |"
}
$routesTable = "| File | Auth Guard | Page Title | POST Actions / GET Params |`n| :--- | :--- | :--- | :--- |`n" + ($routeRows -join "`n")

# 3. Scan config.php helper functions
$configPath = Join-Path $Root "config.php"
$configContent = Get-Content -LiteralPath $configPath -Raw -Encoding UTF8
$funcMatches = [regex]::Matches($configContent, "(?m)^function\s+([a-zA-Z0-9_]+\([^)]*\))")
$funcLines = ($funcMatches | ForEach-Object { "- ``$($_.Groups[1].Value)``" }) -join "`n"

# 4. Scan database tables from the MySQL schema
$tableSources = @{}
foreach ($srcName in @('includes/mysql_database.php')) {
    $srcPath = Join-Path $Root $srcName
    if (Test-Path $srcPath) {
        $srcRaw = Get-Content -LiteralPath $srcPath -Raw -Encoding UTF8
        $tblMatches = [regex]::Matches($srcRaw, "CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([a-zA-Z0-9_]+)")
        foreach ($m in $tblMatches) {
            $tName = $m.Groups[1].Value
            if (-not $tableSources.ContainsKey($tName)) { $tableSources[$tName] = @() }
            if ($tableSources[$tName] -notcontains $srcName) { $tableSources[$tName] += $srcName }
        }
    }
}
$tableLines = ($tableSources.Keys | ForEach-Object {
    $srcs = ($tableSources[$_] | ForEach-Object { "``$_``" }) -join ", "
    "- ``$_`` ($srcs)"
}) -join "`n"

# 5. Replace AUTO-STRUCTURE block in skills.md
$timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
$newBlock = @"
<!-- AUTO-STRUCTURE:START -->
_Last synced automatically by ``scripts/sync_skills.ps1`` on ``$timestamp``._

### Directory Tree
``````text
$treeBlock
``````

### Discovered PHP Routes & Actions
$routesTable

### Discovered ``config.php`` Helper Functions
$funcLines

### Discovered Database Tables
$tableLines
<!-- AUTO-STRUCTURE:END -->
"@

$skillsRaw = Get-Content -LiteralPath $skillsPath -Raw -Encoding UTF8
$pattern = "(?s)<!-- AUTO-STRUCTURE:START -->.*?<!-- AUTO-STRUCTURE:END -->"
if ($skillsRaw -notmatch $pattern) {
    Write-Error "Markers <!-- AUTO-STRUCTURE:START --> and <!-- AUTO-STRUCTURE:END --> not found in skills.md"
    exit 1
}

# Only write if body (ignoring timestamp line) changed, unless forced
$candidateBody = $newBlock -replace "_Last synced automatically[^\r\n]+", ""
$existingMatch = [regex]::Match($skillsRaw, $pattern).Value
$existingBody = $existingMatch -replace "_Last synced automatically[^\r\n]+", ""

if ($candidateBody.Trim() -ne $existingBody.Trim()) {
    $updated = [regex]::Replace($skillsRaw, $pattern, [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $newBlock })
    [System.IO.File]::WriteAllText($skillsPath, $updated, [System.Text.UTF8Encoding]::new($false))
    Write-Output "skills.md updated successfully."
} else {
    Write-Output "skills.md auto-structure is already up to date."
}
