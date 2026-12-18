<?php

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$action = $argv[1] ?? 'verify';
$backupPath = $argv[2] ?? null;
$password = getenv('BACKUP_ENCRYPTION_PASSWORD') ?: '';
if (strlen($password) < 16) {
    fwrite(STDERR, "Set BACKUP_ENCRYPTION_PASSWORD to a strong secret of at least 16 characters.\n");
    exit(2);
}

$backupDir = storage_path('app/private-backups');
File::ensureDirectoryExists($backupDir);
$magic = 'CHGWBACKUP1';
$aad = 'companies-house-gateway-backup-v1';
$deriveKey = static fn (string $secret, string $salt): string => hash_pbkdf2('sha256', $secret, $salt, 310000, 32, true);
$decrypt = static function (string $path) use ($magic, $aad, $password, $deriveKey): string {
    $blob = file_get_contents($path);
    $headerLength = strlen($magic) + 16 + 12 + 16;
    if ($blob === false || strlen($blob) <= $headerLength || substr($blob, 0, strlen($magic)) !== $magic) {
        throw new RuntimeException('Backup format is invalid or incomplete.');
    }
    $offset = strlen($magic);
    $salt = substr($blob, $offset, 16);
    $offset += 16;
    $nonce = substr($blob, $offset, 12);
    $offset += 12;
    $tag = substr($blob, $offset, 16);
    $offset += 16;
    $plain = openssl_decrypt(substr($blob, $offset), 'aes-256-gcm', $deriveKey($password, $salt), OPENSSL_RAW_DATA, $nonce, $tag, $aad);
    if ($plain === false) {
        throw new RuntimeException('Backup authentication failed. Password or file integrity is incorrect.');
    }

    return $plain;
};

try {
    if ($action === 'backup') {
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? '') !== 'mysql') {
            throw new RuntimeException('This backup script currently supports MySQL only.');
        }
        $dumpBinary = env('DB_BACKUP_BINARY', 'C:/xampp/mysql/bin/mysqldump.exe');
        if (! is_file($dumpBinary)) {
            throw new RuntimeException('mysqldump binary not found. Set DB_BACKUP_BINARY.');
        }
        $dump = new Process([$dumpBinary, '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--single-transaction', '--routines', '--triggers', '--events', '--hex-blob', '--default-character-set=utf8mb4', $db['database']], base_path(), ['MYSQL_PWD' => $db['password'] ?? '']);
        $dump->setTimeout(300);
        $dump->run();
        if (! $dump->isSuccessful()) {
            throw new RuntimeException('Database export failed: '.$dump->getErrorOutput());
        }
        $sql = $dump->getOutput();
        if (! str_contains($sql, 'CREATE TABLE')) {
            throw new RuntimeException('Database export appears empty; refusing to create a backup.');
        }

        $tempBase = tempnam(sys_get_temp_dir(), 'chgw-');
        @unlink($tempBase);
        $tempZip = $tempBase.'.zip';
        $zip = new ZipArchive;
        if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create temporary backup archive.');
        }
        $zip->addFromString('database.sql', $sql);
        $storageRoot = storage_path('app');
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storageRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || str_starts_with($file->getPathname(), $backupDir)) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($storageRoot) + 1));
            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                throw new RuntimeException('Could not read storage file: '.$relative);
            }
            $zip->addFromString('storage/'.$relative, $contents);
            $files['storage/'.$relative] = hash('sha256', $contents);
        }
        $manifest = ['format' => 1, 'created_at' => now()->toIso8601String(), 'database' => $db['database'], 'database_sha256' => hash('sha256', $sql), 'storage_files' => $files];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $zip->close();
        $archive = file_get_contents($tempZip);
        @unlink($tempZip);
        $salt = random_bytes(16);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($archive, 'aes-256-gcm', $deriveKey($password, $salt), OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($cipher === false) {
            throw new RuntimeException('Could not encrypt backup archive.');
        }
        $target = $backupDir.'/gateway-'.now()->format('Ymd-His').'.chgw.enc';
        if (file_put_contents($target, $magic.$salt.$nonce.$tag.$cipher, LOCK_EX) === false) {
            throw new RuntimeException('Could not write encrypted backup.');
        }
        @chmod($target, 0600);
        echo "Encrypted backup created: {$target}\n";
        echo 'Database SHA-256: '.hash('sha256', $sql)."\n";
        exit(0);
    }

    if (! in_array($action, ['verify', 'restore'], true) || ! $backupPath || ! is_file($backupPath)) {
        throw new RuntimeException('Usage: php scripts/gateway-backup.php backup | verify <backup-file> | restore <backup-file> <chgw_restore_database>');
    }
    $plain = $decrypt($backupPath);
    $tempBase = tempnam(sys_get_temp_dir(), 'chgw-');
    @unlink($tempBase);
    $tempZip = $tempBase.'.zip';
    file_put_contents($tempZip, $plain, LOCK_EX);
    $zip = new ZipArchive;
    if ($zip->open($tempZip) !== true) {
        throw new RuntimeException('Decrypted backup is not a valid ZIP archive.');
    }
    $manifestText = $zip->getFromName('manifest.json');
    $sql = $zip->getFromName('database.sql');
    if ($manifestText === false || $sql === false) {
        throw new RuntimeException('Backup is missing its manifest or database export.');
    }
    $manifest = json_decode($manifestText, true, 512, JSON_THROW_ON_ERROR);
    if (($manifest['format'] ?? null) !== 1 || ! hash_equals((string) ($manifest['database_sha256'] ?? ''), hash('sha256', $sql))) {
        throw new RuntimeException('Backup manifest or database checksum is invalid.');
    }
    foreach (($manifest['storage_files'] ?? []) as $entry => $expectedHash) {
        if (! str_starts_with($entry, 'storage/') || str_contains($entry, '..')) {
            throw new RuntimeException('Backup contains an unsafe storage path.');
        }
        $contents = $zip->getFromName($entry);
        if ($contents === false || ! hash_equals($expectedHash, hash('sha256', $contents))) {
            throw new RuntimeException('Backup storage checksum failed: '.$entry);
        }
    }
    echo 'Backup verified: database checksum and '.count($manifest['storage_files'] ?? [])." storage files passed.\n";

    if ($action === 'restore') {
        $targetDb = $argv[3] ?? '';
        $currentDb = (string) config('database.connections.'.config('database.default').'.database');
        if (! preg_match('/^chgw_restore_[a-z0-9_]{3,40}$/', $targetDb) || $targetDb === $currentDb) {
            throw new RuntimeException('Restore target must be a disposable database named chgw_restore_... and must not be the configured application database.');
        }
        $db = config('database.connections.'.config('database.default'));
        $mysqlBinary = env('DB_CLIENT_BINARY', 'C:/xampp/mysql/bin/mysql.exe');
        if (! is_file($mysqlBinary)) {
            throw new RuntimeException('mysql client binary not found. Set DB_CLIENT_BINARY.');
        }
        $create = new Process([$mysqlBinary, '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--execute=CREATE DATABASE `'.$targetDb.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], base_path(), ['MYSQL_PWD' => $db['password'] ?? '']);
        $create->setTimeout(60);
        $create->mustRun();
        $restore = new Process([$mysqlBinary, '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], $targetDb], base_path(), ['MYSQL_PWD' => $db['password'] ?? '']);
        $restore->setInput($sql);
        $restore->setTimeout(300);
        $restore->mustRun();
        $pdo = new PDO(
            'mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$targetDb.';charset=utf8mb4',
            $db['username'],
            $db['password'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $restoredTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if (count($restoredTables) < 1) {
            throw new RuntimeException('Restored database contains no readable tables.');
        }
        echo 'Restored database tables verified: '.count($restoredTables).".\n";
        $stage = storage_path('app/restore-staging/'.now()->format('Ymd-His'));
        File::ensureDirectoryExists($stage);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! str_starts_with($name, 'storage/')) {
                continue;
            }
            $relative = substr($name, 8);
            if ($relative === '' || str_contains($relative, '..')) {
                continue;
            }
            $destination = $stage.'/'.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            File::ensureDirectoryExists(dirname($destination));
            file_put_contents($destination, $zip->getFromIndex($i));
        }
        echo "Restore drill completed to disposable database {$targetDb}. Storage files staged at {$stage}. The live database and live storage were not overwritten.\n";
    }
    $zip->close();
    @unlink($tempZip);
} catch (Throwable $exception) {
    if (isset($zip) && $zip instanceof ZipArchive) {
        @$zip->close();
    }
    if (isset($tempZip) && is_file($tempZip)) {
        @unlink($tempZip);
    }
    fwrite(STDERR, 'Backup operation failed: '.$exception->getMessage()."\n");
    exit(1);
}
