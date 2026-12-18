$phpPath = "E:\xampp\php\php.exe"
$projectRoot = "E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project"

$phpFiles = Get-ChildItem -Path $projectRoot -Recurse -Filter "*.php" -File | 
    Where-Object { $_.FullName -notmatch 'node_modules|vendor|\\.git' }

$errors = @()
$count = 0

foreach ($file in $phpFiles) {
    $result = & $phpPath -l $file.FullName
    if ($LASTEXITCODE -ne 0) {
        $errors += "PHP Syntax Error in $($file.FullName): $result"
    }
    $count++
    if ($count % 50 -eq 0) { Write-Host "Checked $count files..." }
}

Write-Host "Total PHP files checked: $count"
if ($errors.Count -gt 0) {
    Write-Error "Found $($errors.Count) syntax errors:"
    $errors | ForEach-Object { Write-Host $_ }
    exit 1
} else {
    Write-Host "All PHP files passed syntax check!"
    exit 0
}