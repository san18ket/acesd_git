# ACESD Release Package Creator
$sourceDir = "E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project"
$stagingDir = "E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project\STAGING_RELEASE"
$zipPath = "E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project\ACESD-FINAL-RELEASE.zip"

# Remove existing staging and zip
if (Test-Path $stagingDir) { Remove-Item -Recurse -Force -Path $stagingDir }
if (Test-Path $zipPath) { Remove-Item -Force -Path $zipPath }

New-Item -ItemType Directory -Path $stagingDir | Out-Null

# Directories to copy (full recursive copy with exclusions)
$dirsToCopy = @("admin", "api", "assets", "config", "database", "functions", "includes", "institute")

# Files/patterns to exclude (match against full relative path from source root)
# Use backslash for Windows paths
$excludePatterns = @(
    "*.sql",
    "*.bak", 
    "*.log",
    ".init.lock",
    "fix_*.php",
    "ACESD-FINAL-RELEASE.zip",
    "TEMP_EXTRACT*",
    "STAGING_RELEASE*",
    "DATABASE_AUDIT_REPORT.md",
    "FINAL_AUDIT_REPORT.md", 
    "SECURITY_AUDIT_REPORT.md",
    "CHANGELOG.md",
    "README.md",
    "CPANEL_DEPLOYMENT_GUIDE.md",
    "FRONTEND_INTEGRATION.md",
    "package*.json",
    "vite.config.js",
    "node_modules*",
    ".git*",
    "assets\src*",
    "assets\src\*",
    "scripts*",
    "uploads\*",
    "storage\logs\*",
    "storage\private\payment_proofs\*"
)

# Function to check if a file should be excluded
function ShouldExclude($fullSourcePath, $relativePathFromDirRoot, $fileName) {
    # Compute relative path from source root
    $relativeFromRoot = $fullSourcePath.Substring($sourceDir.Length + 1)
    
    foreach ($pattern in $excludePatterns) {
        # Check against relative path from source root
        if ($relativeFromRoot -like $pattern) { return $true }
        # Check against relative path from directory root (for dir-specific patterns)
        if ($relativePathFromDirRoot -like $pattern) { return $true }
        # Check against filename
        if ($fileName -like $pattern) { return $true }
    }
    return $false
}

# Copy directories recursively with exclusions
foreach ($dir in $dirsToCopy) {
    $srcPath = Join-Path $sourceDir $dir
    $destPath = Join-Path $stagingDir $dir
    
    if (-not (Test-Path $srcPath)) { continue }
    
    # Get all files recursively
    $allFiles = Get-ChildItem -Path $srcPath -Recurse -File -Force -ErrorAction SilentlyContinue
    foreach ($file in $allFiles) {
        $relativePath = $file.FullName.Substring($srcPath.Length + 1)
        $destFilePath = Join-Path $destPath $relativePath
        $destFileDir = Split-Path $destFilePath -Parent
        
        # Check exclusions
        if (ShouldExclude $file.FullName $relativePath $file.Name) { continue }
        
        # Create destination directory if needed
        if (-not (Test-Path $destFileDir)) {
            New-Item -ItemType Directory -Path $destFileDir -Force | Out-Null
        }
        
        Copy-Item -Path $file.FullName -Destination $destFilePath -Force
    }
}

# Copy root-level files
$rootFiles = Get-ChildItem -Path $sourceDir -File | Where-Object { 
    $_.Extension -in @(".php", ".md", ".txt", ".htaccess", ".example", ".gitignore", ".xml", ".json", ".js", ".css", ".jpg", ".png", ".ico") -and
    $_.Name -notmatch "fix_|ACESD-FINAL-RELEASE|DATABASE_AUDIT|FINAL_AUDIT|SECURITY_AUDIT|CHANGELOG|README|CPANEL_DEPLOYMENT|FRONTEND_INTEGRATION|package|vite.config"
}
foreach ($file in $rootFiles) {
    if (ShouldExclude $file.FullName $file.Name $file.Name) { continue }
    Copy-Item -Path $file.FullName -Destination (Join-Path $stagingDir $file.Name) -Force
}

# Ensure .htaccess files are copied from all directories
$htaccessFiles = Get-ChildItem -Path $sourceDir -Recurse -Filter ".htaccess" -File -ErrorAction SilentlyContinue
foreach ($htaccess in $htaccessFiles) {
    $relativePath = $htaccess.FullName.Substring($sourceDir.Length + 1)
    if (ShouldExclude $htaccess.FullName $relativePath $htaccess.Name) { continue }
    $destPath = Join-Path $stagingDir $relativePath
    $destDir = Split-Path $destPath -Parent
    if (-not (Test-Path $destDir)) {
        New-Item -ItemType Directory -Path $destDir -Force | Out-Null
    }
    Copy-Item -Path $htaccess.FullName -Destination $destPath -Force
}

# Ensure database/schema.sql is included
if (Test-Path (Join-Path $sourceDir "database/schema.sql")) {
    Copy-Item -Path (Join-Path $sourceDir "database/schema.sql") -Destination (Join-Path $stagingDir "database/schema.sql") -Force
}

# Copy migration 014 if it exists
$mig14Source = Join-Path $sourceDir "database/migrations/014_finalize_lms_schema_cleanup.php"
$mig14Dest = Join-Path $stagingDir "database/migrations/014_finalize_lms_schema_cleanup.php"
if (Test-Path $mig14Source) {
    Copy-Item -Path $mig14Source -Destination $mig14Dest -Force
    Write-Host "Migration 014 copied to staging."
} else {
    Write-Host "WARNING: Migration 014 not found in source!"
}

# Verify key files
$schemaPath = Join-Path $stagingDir "database/schema.sql"
if (Test-Path $schemaPath) { Write-Host "database/schema.sql: FOUND" } else { Write-Host "database/schema.sql: MISSING!" }

$mig14Path = Join-Path $stagingDir "database/migrations/014_finalize_lms_schema_cleanup.php"
if (Test-Path $mig14Path) { Write-Host "Migration 014: FOUND" } else { Write-Host "Migration 014: MISSING!" }

# Create ZIP using .NET compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
[System.IO.Compression.ZipFile]::CreateFromDirectory($stagingDir, $zipPath)

Write-Host "Release package created: $zipPath"

# Verify ZIP contents
$zipSize = (Get-Item $zipPath).Length
Write-Host "ZIP size: $([math]::Round($zipSize / 1MB, 2)) MB"

# List top-level contents of ZIP for verification
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
Write-Host "ZIP entries count: $($zip.Entries.Count)"
$zip.Entries | Where-Object { $_.FullName -match "^[^/]+$" } | Select-Object FullName | Format-Table -AutoSize
$zip.Dispose()

# Cleanup staging
Remove-Item -Recurse -Force -Path $stagingDir
Write-Host "Staging directory cleaned up."