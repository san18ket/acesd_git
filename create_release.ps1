# ACESD Release Package Creator
# Uses $PSScriptRoot for path resolution - works from any location

$ErrorActionPreference = 'Stop'

# Resolve project root from script location
$projectRoot = $PSScriptRoot
$stagingDir = Join-Path $projectRoot "STAGING_RELEASE"
$zipPath = Join-Path $projectRoot "ACESD-FINAL-RELEASE.zip"

Write-Host "ACESD Release Package Creator"
Write-Host "Project root: $projectRoot"
Write-Host "Staging dir: $stagingDir"
Write-Host "Output ZIP: $zipPath"
Write-Host ""

# Validate required source files exist
$requiredSourceFiles = @(
    "index.php",
    "login.php",
    ".htaccess",
    "database/schema.sql",
    "database/migrate.php",
    "config/bootstrap.php",
    "functions/pdf_acknowledgement.php",
    "assets/dist/.vite/manifest.json",
    ".env.production.template",
    "PRODUCTION_DEPLOYMENT_GUIDE.md"
)

Write-Host "=== Validating Source Files ==="
foreach ($file in $requiredSourceFiles) {
    $fullPath = Join-Path $projectRoot $file
    if (-not (Test-Path $fullPath)) {
        Write-Error "REQUIRED SOURCE FILE MISSING: $file"
        exit 1
    }
    Write-Host "OK: $file"
}
Write-Host ""

# Clean previous staging and zip
Write-Host "=== Cleaning Previous Build ==="
if (Test-Path $stagingDir) { 
    Write-Host "Removing existing staging directory..."
    Remove-Item -Recurse -Force -Path $stagingDir -ErrorAction Stop
}
if (Test-Path $zipPath) { 
    Write-Host "Removing existing ZIP..."
    Remove-Item -Force -Path $zipPath -ErrorAction Stop
}

New-Item -ItemType Directory -Path $stagingDir | Out-Null
Write-Host "Staging directory created."
Write-Host ""

# Directories to copy (full recursive copy with exclusions)
$dirsToCopy = @("admin", "api", "assets", "config", "database", "functions", "includes", "institute", "verify")

# Files/patterns to EXCLUDE from production release
$excludePatterns = @(
    "*.bak",
    "*.log",
    ".init.lock",
    "fix_*.php",
    "fix_reports.php",
    "fix_reports2.php",
    "test_*.php",
    "lint_*.ps1",
    "create_release.ps1",
    "ACESD-FINAL-RELEASE.zip",
    "TEMP_EXTRACT*",
    "STAGING_RELEASE*",
    "*.zip",
    "DATABASE_AUDIT_REPORT.md",
    "FINAL_AUDIT_REPORT.md",
    "FINAL_TEST_REPORT.md",
    "ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT.md",
    "CERTIFICATE_DESIGN_INTEGRATION_REPORT.md",
    "CERTIFICATE_NUMBERING_AND_SIGNATURE_REPORT.md",
    "DASHBOARD_REDESIGN_REPORT.md",
    "DELETE_PERMISSIONS_COMPLETE_AUDIT.md",
    "DEPENDENCY_AWARE_DELETION_REPORT.md",
    "DIGITAL_CERTIFICATE_VERIFICATION_REPORT.md",
    "REGISTRATION_AND_FACE_VERIFICATION_REPORT.md",
    "REGISTRATION_APPROVAL_TRACKING_REPORT.md",
    "ENROLLMENT_NUMBER_LIFECYCLE_REPORT.md",
    "ACKNOWLEDGEMENT_PDF_FIX_REPORT.md",
    "PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md",
    "APPLICATION_TRACKING_REDESIGN_REPORT.md",
    "APPLICATION_TRACKING_MODAL_REPORT.md",
    "COMPACT_APPLICATION_TRACKING_REPORT.md",
    "PUBLIC_WEBSITE_RESPONSIVE_REDESIGN_REPORT.md",
    "PROJECT_SIZE_OPTIMIZATION_REPORT.md",
    "EMERGENCY_ADMIN_RECOVERY.md",
    "RESPONSIVE_DESIGN_REPORT.md",
    "SECURITY_AUDIT_REPORT.md",
    "CHANGELOG.md",
    "README.md",
    "CPANEL_DEPLOYMENT_GUIDE.md",
    "FRONTEND_INTEGRATION.md",
    "package*.json",
    "vite.config.js",
    "node_modules*",
    ".git*",
    ".env",
    "assets\src*",
    "assets\src\*",
    "assets\js\auth.js",
    "scripts*",
    "uploads\*",
    "storage\logs\*",
    "storage\.schema_verified_*",
    "storage\private\payment_proofs\*",
    "storage\private\certificate_assets\*",
    "storage\private\deletion_backups\*",
    "storage\certificate_templates\original_certificate_v1_archive.html",
    "database\test_*.sql"
)

# Function to check if a file should be excluded
function ShouldExclude($fullSourcePath, $relativePathFromDirRoot, $fileName) {
    $relativeFromRoot = $fullSourcePath.Substring($script:projectRoot.Length + 1)
    foreach ($pattern in $script:excludePatterns) {
        if ($relativeFromRoot -like $pattern) { return $true }
        if ($relativePathFromDirRoot -like $pattern) { return $true }
        if ($fileName -like $pattern) { return $true }
    }
    return $false
}

# Copy directories recursively with exclusions
Write-Host "=== Copying Application Directories ==="
foreach ($dir in $dirsToCopy) {
    $srcPath = Join-Path $projectRoot $dir
    $destPath = Join-Path $stagingDir $dir
    if (-not (Test-Path $srcPath)) { 
        Write-Warning "Directory not found (skipping): $dir"
        continue 
    }
    $allFiles = Get-ChildItem -Path $srcPath -Recurse -File -Force -ErrorAction Stop
    $copiedCount = 0
    foreach ($file in $allFiles) {
        $relativePath = $file.FullName.Substring($srcPath.Length + 1)
        $destFilePath = Join-Path $destPath $relativePath
        $destFileDir = Split-Path $destFilePath -Parent
        if (ShouldExclude $file.FullName $relativePath $file.Name) { continue }
        if (-not (Test-Path $destFileDir)) {
            New-Item -ItemType Directory -Path $destFileDir -Force | Out-Null
        }
        Copy-Item -Path $file.FullName -Destination $destFilePath -Force -ErrorAction Stop
        $copiedCount++
    }
    Write-Host ("  {0}: {1} files copied" -f $dir, $copiedCount)
}
Write-Host ""

# Copy root-level production files
Write-Host "=== Copying Root-Level Files ==="
$rootExtensions = @(".php", ".htaccess", ".example", ".xml", ".jpg", ".png", ".ico", ".txt", ".md", ".template")
$rootFiles = Get-ChildItem -Path $projectRoot -File | Where-Object {
    $_.Extension -in $rootExtensions -and
    $_.Name -notmatch "fix_|ACESD-FINAL-RELEASE|DATABASE_AUDIT|FINAL_AUDIT|FINAL_TEST|ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT|SECURITY_AUDIT|CHANGELOG|README|CPANEL_DEPLOYMENT|FRONTEND_INTEGRATION|package|vite.config"
}
$rootCopied = 0
foreach ($file in $rootFiles) {
    if (ShouldExclude $file.FullName $file.Name $file.Name) { continue }
    Copy-Item -Path $file.FullName -Destination (Join-Path $stagingDir $file.Name) -Force -ErrorAction Stop
    $rootCopied++
    Write-Host "  $($file.Name)"
}
Write-Host "Root files copied: $rootCopied"
Write-Host ""

# Ensure .htaccess files are copied from all directories
Write-Host "=== Copying .htaccess Files ==="
$htaccessFiles = Get-ChildItem -Path $projectRoot -Recurse -Filter ".htaccess" -File -ErrorAction SilentlyContinue
$htaccessCopied = 0
foreach ($htaccess in $htaccessFiles) {
    $relativePath = $htaccess.FullName.Substring($projectRoot.Length + 1)
    if (ShouldExclude $htaccess.FullName $relativePath $htaccess.Name) { continue }
    $destPath = Join-Path $stagingDir $relativePath
    $destDir = Split-Path $destPath -Parent
    if (-not (Test-Path $destDir)) {
        New-Item -ItemType Directory -Path $destDir -Force | Out-Null
    }
    Copy-Item -Path $htaccess.FullName -Destination $destPath -Force -ErrorAction Stop
    $htaccessCopied++
}
Write-Host ".htaccess files copied: $htaccessCopied"
Write-Host ""

# Create required runtime directories with .gitkeep placeholders
Write-Host "=== Creating Runtime Directories ==="
$runtimeDirs = @(
    "storage/logs",
    "storage/logs/ratelimit",
    "storage/certificate_templates",
    "storage/private/payment_proofs",
    "storage/private/certificate_assets",
    "storage/private/deletion_backups",
    "uploads/institute_owners"
)
foreach ($rdir in $runtimeDirs) {
    $rdestPath = Join-Path $stagingDir $rdir
    if (-not (Test-Path $rdestPath)) {
        New-Item -ItemType Directory -Path $rdestPath -Force | Out-Null
    }
    # Copy .htaccess if exists in source
    $rhtaccess = Join-Path $projectRoot ($rdir.Replace("/", "\") + "\.htaccess")
    if (Test-Path $rhtaccess) {
        Copy-Item -Path $rhtaccess -Destination (Join-Path $rdestPath ".htaccess") -Force -ErrorAction Stop
    }
    # Add .gitkeep to preserve empty directory in ZIP
    "" | Out-File -FilePath (Join-Path $rdestPath ".gitkeep") -Encoding ascii
    Write-Host "  $rdir"
}
Write-Host ""

# Copy storage .htaccess and master certificate template artwork (read-only production defaults)
$storageHtaccess = Join-Path $projectRoot "storage\.htaccess"
if (Test-Path $storageHtaccess) {
    $storageDestDir = Join-Path $stagingDir "storage"
    if (-not (Test-Path $storageDestDir)) { New-Item -ItemType Directory -Path $storageDestDir -Force | Out-Null }
    Copy-Item -Path $storageHtaccess -Destination (Join-Path $storageDestDir ".htaccess") -Force -ErrorAction Stop
    Write-Host "storage/.htaccess copied"
}
$uploadsHtaccess = Join-Path $projectRoot "uploads\.htaccess"
if (Test-Path $uploadsHtaccess) {
    $uploadsDestDir = Join-Path $stagingDir "uploads"
    if (-not (Test-Path $uploadsDestDir)) { New-Item -ItemType Directory -Path $uploadsDestDir -Force | Out-Null }
    Copy-Item -Path $uploadsHtaccess -Destination (Join-Path $uploadsDestDir ".htaccess") -Force -ErrorAction Stop
    Write-Host "uploads/.htaccess copied"
}
$tplSrcDir = Join-Path $projectRoot "storage\certificate_templates"
$tplDestDir = Join-Path $stagingDir "storage\certificate_templates"
if (Test-Path $tplSrcDir) {
    Get-ChildItem -Path $tplSrcDir -File -Force | Where-Object {
        $_.Name -notmatch '\.(log|bak|tmp)$' -and
        $_.Name -ne 'original_certificate_v1_archive.html'
    } | ForEach-Object {
        Copy-Item -Path $_.FullName -Destination (Join-Path $tplDestDir $_.Name) -Force -ErrorAction Stop
        Write-Host "  copied storage/certificate_templates/$($_.Name)"
    }
}
Write-Host ""

# Verify key files exist in staging
Write-Host "=== Staging Verification ==="
$requiredFiles = @(
    "index.php",
    "login.php",
    ".htaccess",
    "storage/.htaccess",
    "uploads/.htaccess",
    "database/schema.sql",
    "database/migrate.php",
    "database/migrations/013_remove_unused_lms_schema.php",
    "database/migrations/014_finalize_lms_schema_cleanup.php",
    "database/migrations/015_certificate_management_system.php",
    "database/migrations/016_approved_certificate_design_v2.php",
    "database/migrations/017_migrate_existing_certificate_snapshots_v2.php",
    "database/migrations/018_student_name_font_cormorant_garamond.php",
    "database/migrations/019_numbering_settings_defaults.php",
    "database/migrations/020_account_management_and_delete_permissions.php",
    "database/migrations/021_expand_delete_permissions_defaults.php",
    "database/migrations/022_certificate_verification_tokens.php",
    "database/migrations/023_student_shared_contact_and_face_verification_defaults.php",
    "functions/face_verification.php",
    "includes/registration_progress.php",
    "includes/wizard_ui.php",
    "includes/success_modal.php",
    "track-application.php",
    "application-acknowledgement.php",
    "admin/students/inquiry_view.php",
    "verify/index.php",
    "verify/.htaccess",
    "assets/images/acesd-certificate.webp",
    "assets/images/acesd-logo.jpg",
    "functions/account_management.php",
    "functions/delete_permissions.php",
    "admin/settings/account-management.php",
    "admin/settings/delete-permissions.php",
    "admin/change-password.php",
    "functions/certificate_renderer.php",
    "functions/certificate_templates.php",
    "functions/qrcode.php",
    "admin/certificates/template.php",
    "admin/certificates/print.php",
    "institute/certificates/print.php",
    "assets/fonts/CormorantGaramond-BoldItalic.ttf",
    "assets/fonts/CormorantGaramond-OFL.txt",
    "assets/fonts/Almendra-BoldItalic.ttf",
    "assets/fonts/MedievalSharp.ttf",
    "storage/certificate_templates/original_certificate.html",
    "config/bootstrap.php",
    "functions/pdf_acknowledgement.php",
    "assets/dist/.vite/manifest.json",
    ".env.production.template",
    "PRODUCTION_DEPLOYMENT_GUIDE.md"
)
$allFound = $true
foreach ($req in $requiredFiles) {
    $reqPath = Join-Path $stagingDir $req
    if (Test-Path $reqPath) { 
        Write-Host "  FOUND: $req" 
    } else { 
        Write-Host "  MISSING: $req" 
        $allFound = $false
    }
}
if (-not $allFound) {
    Write-Error "Staging verification FAILED - required files missing"
    exit 1
}
Write-Host "All required files present."
Write-Host ""

# Verify sensitive files are NOT in staging
Write-Host "=== Sensitive File Exclusion Check ==="
$sensitiveFiles = @(".env", "storage/logs/app.log", "fix_reports.php", "fix_reports2.php", "database/test_financial.sql", "database/test_fixtures.sql")
$exclusionFailed = $false
foreach ($sf in $sensitiveFiles) {
    $sfPath = Join-Path $stagingDir $sf
    if (Test-Path $sfPath) { 
        Write-Host "  FAIL - SHOULD BE EXCLUDED: $sf" 
        $exclusionFailed = $true
    } else { 
        Write-Host "  OK - EXCLUDED: $sf" 
    }
}
if ($exclusionFailed) {
    Write-Error "Sensitive file exclusion FAILED"
    exit 1
}
Write-Host "All sensitive files properly excluded."
Write-Host ""

# Create ZIP using .NET ZipArchive with POSIX forward-slash paths (cPanel/Linux compatible)
Write-Host "=== Creating Release ZIP ==="
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
try {
    $zipStream = [System.IO.File]::Open($zipPath, [System.IO.FileMode]::Create, [System.IO.FileAccess]::Write)
    try {
        $archive = New-Object System.IO.Compression.ZipArchive($zipStream, [System.IO.Compression.ZipArchiveMode]::Create, $false)
        try {
            $stagingFiles = Get-ChildItem -LiteralPath $stagingDir -Recurse -File -Force | Sort-Object FullName
            foreach ($sf in $stagingFiles) {
                $entryName = $sf.FullName.Substring($stagingDir.Length + 1).Replace('\', '/')
                $entry = $archive.CreateEntry($entryName, [System.IO.Compression.CompressionLevel]::Optimal)
                $entry.LastWriteTime = $sf.LastWriteTime
                $es = $entry.Open()
                try {
                    $fs = [System.IO.File]::OpenRead($sf.FullName)
                    try {
                        $fs.CopyTo($es)
                    } finally {
                        $fs.Dispose()
                    }
                } finally {
                    $es.Dispose()
                }
            }
        } finally {
            $archive.Dispose()
        }
    } finally {
        $zipStream.Dispose()
    }
} catch {
    Write-Error "ZIP creation failed: $_"
    exit 1
}

$zipSize = (Get-Item $zipPath).Length
Write-Host "Release package created: $zipPath"
Write-Host "ZIP size: $([math]::Round($zipSize / 1MB, 2)) MB"

# Verify ZIP contents
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
Write-Host "ZIP entries count: $($zip.Entries.Count)"

# Check for source files that should have been excluded (not runtime-created files)
$sourceExcludePatterns = @(
    "*.bak",
    "*.log",
    ".init.lock",
    "fix_*.php",
    "fix_reports.php",
    "fix_reports2.php",
    "ACESD-FINAL-RELEASE.zip",
    "TEMP_EXTRACT*",
    "STAGING_RELEASE*",
    "DATABASE_AUDIT_REPORT.md",
    "FINAL_AUDIT_REPORT.md",
    "FINAL_TEST_REPORT.md",
    "ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT.md",
    "RESPONSIVE_DESIGN_REPORT.md",
    "SECURITY_AUDIT_REPORT.md",
    "CHANGELOG.md",
    "README.md",
    "CPANEL_DEPLOYMENT_GUIDE.md",
    "FRONTEND_INTEGRATION.md",
    "package*.json",
    "vite.config.js",
    "node_modules*",
    ".git*",
    ".env",
    "assets\src*",
    "assets\src\*",
    "scripts*",
    "lint_*.ps1",
    "create_release.ps1",
    "storage\.schema_verified_*",
    "database\test_*.sql",
    "storage\certificate_templates\original_certificate_v1_archive.html",
    "assets\js\auth.js",
    "CERTIFICATE_DESIGN_INTEGRATION_REPORT.md",
    "CERTIFICATE_NUMBERING_AND_SIGNATURE_REPORT.md",
    "DASHBOARD_REDESIGN_REPORT.md",
    "DELETE_PERMISSIONS_COMPLETE_AUDIT.md",
    "DEPENDENCY_AWARE_DELETION_REPORT.md",
    "DIGITAL_CERTIFICATE_VERIFICATION_REPORT.md",
    "REGISTRATION_AND_FACE_VERIFICATION_REPORT.md",
    "REGISTRATION_APPROVAL_TRACKING_REPORT.md",
    "ENROLLMENT_NUMBER_LIFECYCLE_REPORT.md",
    "ACKNOWLEDGEMENT_PDF_FIX_REPORT.md",
    "PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md",
    "APPLICATION_TRACKING_REDESIGN_REPORT.md",
    "APPLICATION_TRACKING_MODAL_REPORT.md",
    "COMPACT_APPLICATION_TRACKING_REPORT.md",
    "PUBLIC_WEBSITE_RESPONSIVE_REDESIGN_REPORT.md",
    "PROJECT_SIZE_OPTIMIZATION_REPORT.md",
    "EMERGENCY_ADMIN_RECOVERY.md",
    "test_*.php"
    # Note: uploads\*, storage\logs\*, storage\private\payment_proofs\* are intentionally created as empty dirs in staging
)

$zipLeaked = $false
foreach ($entry in $zip.Entries) {
    $name = $entry.FullName
    foreach ($pattern in $sourceExcludePatterns) {
        # Convert glob to regex for checking (normalize to forward slashes)
        $normName = $name.Replace('\', '/')
        $normPat = $pattern.Replace('\', '/')
        $regex = '^' + [System.Text.RegularExpressions.Regex]::Escape($normPat).Replace('\*', '.*').Replace('\?', '.') + '$'
        if ($normName -match $regex) {
            Write-Host "  LEAKED INTO ZIP: $name (matched $pattern)"
            $zipLeaked = $true
        }
    }
}
$zip.Dispose()

if ($zipLeaked) {
    Write-Error "ZIP validation FAILED - excluded source files leaked into archive"
    exit 1
}
Write-Host "ZIP validation passed - no excluded source files in archive."
Write-Host ""

# Cleanup staging
Write-Host "=== Cleanup ==="
Remove-Item -Recurse -Force -Path $stagingDir -ErrorAction Stop
Write-Host "Staging directory cleaned up."
Write-Host ""

Write-Host "=== RELEASE PACKAGE CREATED SUCCESSFULLY ==="
Write-Host "Output: $zipPath"
Write-Host "Size: $([math]::Round($zipSize / 1MB, 2)) MB"
exit 0