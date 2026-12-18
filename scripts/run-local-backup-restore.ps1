[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Security
$project = 'C:\xampp\htdocs\companies-house-gateway'
$php = 'C:\xampp\php\php.exe'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$keyDir = Join-Path $env:APPDATA 'CompaniesHouseGateway'
$keyFile = Join-Path $keyDir 'backup-key.dpapi'

if (-not (Test-Path $php)) { throw 'PHP 8.1 CLI was not found.' }
if (-not (Test-Path $mysql)) { throw 'MySQL client was not found.' }
New-Item -ItemType Directory -Force -Path $keyDir | Out-Null

# Generate a random passphrase and protect it with Windows DPAPI for this Windows user.
# The protected key is stored outside the project and is not included in the backup archive.
if (-not (Test-Path $keyFile)) {
    $bytes = New-Object byte[] 32
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $protected = [Security.Cryptography.ProtectedData]::Protect(
        $bytes,
        [Text.Encoding]::UTF8.GetBytes('CompaniesHouseGatewayBackupKeyV1'),
        [Security.Cryptography.DataProtectionScope]::CurrentUser
    )
    [Convert]::ToBase64String($protected) | Set-Content -Path $keyFile -NoNewline
    [Array]::Clear($bytes, 0, $bytes.Length)
}

$protectedBytes = [Convert]::FromBase64String((Get-Content -Raw $keyFile))
$keyBytes = [Security.Cryptography.ProtectedData]::Unprotect(
    $protectedBytes,
    [Text.Encoding]::UTF8.GetBytes('CompaniesHouseGatewayBackupKeyV1'),
    [Security.Cryptography.DataProtectionScope]::CurrentUser
)
$env:BACKUP_ENCRYPTION_PASSWORD = [Convert]::ToBase64String($keyBytes)
[Array]::Clear($keyBytes, 0, $keyBytes.Length)

Push-Location $project
try {
    Write-Output 'Creating encrypted MySQL + storage backup using PHP 8.1...'
    $backupOutput = & $php 'scripts/gateway-backup.php' backup 2>&1
    $backupOutput | ForEach-Object { Write-Output $_ }
    if ($LASTEXITCODE -ne 0) { throw 'Encrypted backup creation failed.' }

    $backup = Get-ChildItem 'storage\app\private-backups\*.chgw.enc' |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $backup) { throw 'Encrypted backup file was not found.' }

    Write-Output 'Verifying encryption, manifest and SHA-256 checksums...'
    & $php 'scripts/gateway-backup.php' verify $backup.FullName
    if ($LASTEXITCODE -ne 0) { throw 'Backup verification failed.' }

    $targetDb = 'chgw_restore_drill_' + (Get-Date -Format 'yyyyMMdd_HHmmss')
    Write-Output "Restoring into disposable database $targetDb (never the configured application database)..."
    $restoreOutput = & $php 'scripts/gateway-backup.php' restore $backup.FullName $targetDb 2>&1
    $restoreOutput | ForEach-Object { Write-Output $_ }
    if ($LASTEXITCODE -ne 0) { throw 'Isolated database restore failed.' }
    $tableLine = $restoreOutput | Where-Object { $_ -match 'Restored database tables verified: (\d+)' } | Select-Object -First 1
    if (-not $tableLine) { throw 'Restore did not report a verified table count.' }
    $tableCount = [int]([regex]::Match([string]$tableLine, '(\d+)').Groups[1].Value)

    $staging = Get-ChildItem 'storage\app\restore-staging' -Directory |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $staging) { throw 'Restored storage staging folder was not created.' }
    $stagedFiles = @(Get-ChildItem $staging.FullName -Recurse -File)
    Write-Output ("Restored storage files staged: " + $stagedFiles.Count)

    Write-Output "BACKUP_RESTORE_DRILL=PASS"
    Write-Output "BACKUP_FILE=$($backup.Name)"
    Write-Output "RESTORE_DATABASE=$targetDb"
    Write-Output "RESTORE_TABLES=$tableCount"
    Write-Output "STAGED_STORAGE_FILES=$($stagedFiles.Count)"
    Write-Output "DPAPI_KEY_FILE=$keyFile"
    Write-Output 'The disposable restore database and staged storage are retained for manual inspection.'
} finally {
    Remove-Item Env:BACKUP_ENCRYPTION_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    Pop-Location
}
