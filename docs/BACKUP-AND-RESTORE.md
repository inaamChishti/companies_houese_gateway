# Encrypted backup and isolated restore drill

## What is included

`scripts/gateway-backup.php` exports the configured MySQL database with a consistent InnoDB snapshot and packages `storage/app` files. The archive contains a manifest and SHA-256 checksums, then is encrypted with AES-256-GCM. The encryption key is derived from a separate operator-supplied passphrase using PBKDF2-HMAC-SHA-256 (310,000 iterations). The `.env` file and application source are deliberately excluded.

## Prerequisites

- XAMPP MySQL client binaries are available at `C:/xampp/mysql/bin/mysqldump.exe` and `C:/xampp/mysql/bin/mysql.exe`, or set `DB_BACKUP_BINARY` and `DB_CLIENT_BINARY` to their actual locations.
- PHP extensions `openssl` and `zip` are enabled.
- A strong backup passphrase (at least 16 characters) is stored separately in an approved password manager. Do not put it in `.env`, source control, command-line arguments, logs, or this repository.
- Backups must be copied to an access-controlled off-device location. A local backup alone is not disaster recovery.

## Create a backup (PowerShell)

```powershell
$secure = Read-Host 'Backup encryption passphrase' -AsSecureString
$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
    $env:BACKUP_ENCRYPTION_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
    php scripts/gateway-backup.php backup
} finally {
    Remove-Item Env:BACKUP_ENCRYPTION_PASSWORD -ErrorAction SilentlyContinue
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
}
```

## Verify a backup

Set the passphrase using the same PowerShell pattern above, then run:

```powershell
php scripts/gateway-backup.php verify "C:\path\to\gateway-YYYYMMDD-HHMMSS.chgw.enc"
```

Verification decrypts the archive in a temporary directory and checks the archive structure, database checksum, and every stored-file checksum. Temporary plaintext is deleted after the check.

## Isolated restore drill

Only restore into a brand-new disposable MySQL database whose name starts with `chgw_restore_`. The command refuses the configured application database and will fail if the target database already exists.

```powershell
php scripts/gateway-backup.php restore "C:\path\to\gateway-YYYYMMDD-HHMMSS.chgw.enc" chgw_restore_drill_20261218
```

The SQL dump is imported into that disposable database. Storage files are extracted to a timestamped `storage/app/restore-staging/` folder; the live storage directory is not overwritten. Inspect the restored tables and staged files, then remove the disposable database and staging folder after recording the drill result.

## Recovery dependencies and controls

- Keep the Laravel `APP_KEY` in a separate secret manager. Database fields encrypted by Laravel cannot be decrypted without the original key. Never store `APP_KEY` in the backup archive.
- Keep the backup passphrase separate from the backup files. Loss of either makes recovery impossible.
- Define an organisation-approved RPO/RTO, retention period, off-site location, access list, and deletion process before production.
- This script is an initial operational backup/restore drill, not a substitute for managed database backups, immutable off-site retention, monitoring, or a formally tested disaster-recovery plan.
- No backup or restore has been run automatically against production. Run the restore drill only against a disposable local/test database after creating a backup.


## Local encrypted restore drill (18 December 2026)

The local convenience runner `scripts/run-local-backup-restore.ps1` creates a random 256-bit backup secret and protects it with Windows DPAPI for the current Windows user. The protected key is stored under that user's AppData profile, outside the project and outside the encrypted archive. The script then creates an encrypted backup, verifies its GCM authentication tag and checksums, restores into a newly named disposable `chgw_restore_...` MySQL database, checks restored table readability, and stages the storage files without overwriting live storage.

**Recovery limitation:** this DPAPI-protected key is tied to the same Windows user profile. It is suitable for this local drill, not portable disaster recovery. If the Windows profile or machine is lost, the key may be unrecoverable. Before production, use the passphrase workflow above with a passphrase escrowed separately in an approved password manager, and maintain encrypted off-device backup copies. Do not treat the DPAPI key file as an off-site recovery plan.

### Recorded local drill result

- Date: 18 December 2026
- Encrypted backup: `gateway-20261218-160151.chgw.enc`
- Encryption and archive verification: passed
- Database SHA-256 verification: passed
- Storage file checksums: 635 passed
- Isolated restore database: `chgw_restore_drill_20261218_210152`
- Restored MySQL tables verified: 14
- Storage files staged: 635
- Live database and live storage overwritten: no
- Submission to Companies House: none

The disposable database and timestamped storage staging directory are retained for manual inspection and cleanup after review.
