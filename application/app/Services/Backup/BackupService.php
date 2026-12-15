<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class BackupService
{
    private const ENCRYPTION_MAGIC_V1 = 'SSSBK1';

    private const ENCRYPTION_MAGIC_V2 = 'SSSBK2';

    private const STREAM_CHUNK_SIZE = 65536;

    public function run(
        bool $includeDb = true,
        bool $includeFiles = true,
        bool $prune = true,
        bool $allowUnencrypted = false,
    ): array {
        if (! $includeDb && ! $includeFiles) {
            throw new RuntimeException('At least one of database or files must be included in a backup.');
        }

        $encryptionKey = config('backup.encryption_key');
        $encrypted = is_string($encryptionKey) && trim($encryptionKey) !== '';

        if (
            app()->environment('production')
            && config('backup.require_encryption_in_production', true)
            && ! $encrypted
            && ! $allowUnencrypted
        ) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY is required in production. Refusing to create an unencrypted backup.');
        }

        if ($encrypted) {
            $this->validateEncryptionKey((string) $encryptionKey);
        }

        $backupDir = $this->ensureBackupDirectory();
        $now = CarbonImmutable::now('Asia/Kolkata');
        $backupId = sprintf('backup-%s-%s', $now->format('Ymd-His'), Str::lower(Str::random(4)));

        $stagingDir = $backupDir.DIRECTORY_SEPARATOR.'.staging-'.$backupId;
        $tarPath = $backupDir.DIRECTORY_SEPARATOR.$backupId.'.tar';
        $gzPath = $tarPath.'.gz';
        $encPath = $gzPath.'.enc';
        $manifestPath = $backupDir.DIRECTORY_SEPARATOR.$backupId.'.manifest.json';

        if (! @mkdir($stagingDir, 0750, true) && ! is_dir($stagingDir)) {
            throw new RuntimeException("Unable to create backup staging directory: {$stagingDir}");
        }

        try {
            $dbMethod = null;
            $tablesCount = 0;
            $dbDriver = DB::connection()->getDriverName();

            if ($includeDb) {
                $sqlPath = $stagingDir.DIRECTORY_SEPARATOR.'database.sql';
                [$dbMethod, $tablesCount] = $this->dumpDatabase($sqlPath);
            }

            $fileCount = 0;
            if ($includeFiles) {
                $filesRoot = $stagingDir.DIRECTORY_SEPARATOR.'files';
                @mkdir($filesRoot, 0750, true);
                $fileCount = $this->stageApplicationFiles($filesRoot);
            }

            // Build .tar then compress to .tar.gz using built-in PharData (no ext-zip required)
            $phar = new PharData($tarPath);
            $phar->buildFromDirectory($stagingDir);
            $phar->compress(Phar::GZ);
            unset($phar);
            @unlink($tarPath);

            if (! file_exists($gzPath) || filesize($gzPath) === 0) {
                throw new RuntimeException('Compressed backup archive was not created or is empty.');
            }

            $finalPath = $gzPath;

            if ($encrypted) {
                $this->encryptFile($gzPath, $encPath, $encryptionKey);
                @unlink($gzPath);
                $finalPath = $encPath;
            }

            $sizeBytes = (int) filesize($finalPath);
            $sha256 = hash_file('sha256', $finalPath);

            if ($sizeBytes <= 0 || ! is_string($sha256) || strlen($sha256) !== 64) {
                throw new RuntimeException('Backup integrity checksum or file size verification failed.');
            }

            $manifest = [
                'backup_id' => $backupId,
                'created_at' => $now->toIso8601String(),
                'timezone' => 'Asia/Kolkata',
                'db_included' => $includeDb,
                'files_included' => $includeFiles,
                'db_driver' => $includeDb ? $dbDriver : null,
                'db_dump_method' => $dbMethod,
                'tables_count' => $tablesCount,
                'file_count' => $fileCount,
                'encrypted' => $encrypted,
                'encryption_format' => $encrypted ? self::ENCRYPTION_MAGIC_V2 : null,
                'archive_filename' => basename($finalPath),
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'status' => 'verified',
            ];

            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            // Verify archive readability & checksum immediately before reporting success
            $this->verify($manifestPath);

            $prunedIds = $prune ? $this->applyRetention($backupDir, $now) : [];
            $manifest['pruned_backups'] = $prunedIds;

            Log::info('Application backup completed and verified.', [
                'backup_id' => $backupId,
                'archive' => $manifest['archive_filename'],
                'size_bytes' => $sizeBytes,
                'encrypted' => $encrypted,
                'db_dump_method' => $dbMethod,
                'tables_count' => $tablesCount,
                'file_count' => $fileCount,
                'pruned_count' => count($prunedIds),
            ]);

            return $manifest;
        } catch (\Throwable $e) {
            @unlink($tarPath);
            @unlink($gzPath);
            @unlink($encPath);
            @unlink($manifestPath);

            Log::error('Application backup failed.', [
                'backup_id' => $backupId,
                'exception' => $e::class,
                'message' => Str::limit($e->getMessage(), 300),
            ]);

            throw $e;
        } finally {
            $this->deleteDirectory($stagingDir);
        }
    }

    public function verify(?string $manifestOrArchivePath = null): array
    {
        $backupDir = $this->ensureBackupDirectory();
        $manifestPath = $this->resolveManifestPath($backupDir, $manifestOrArchivePath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest) || empty($manifest['archive_filename']) || empty($manifest['sha256'])) {
            throw new RuntimeException("Invalid backup manifest: {$manifestPath}");
        }

        $archivePath = $backupDir.DIRECTORY_SEPARATOR.$manifest['archive_filename'];
        if (! file_exists($archivePath)) {
            throw new RuntimeException("Backup archive missing: {$manifest['archive_filename']}");
        }

        $actualSize = (int) filesize($archivePath);
        if ($actualSize <= 0 || $actualSize !== (int) ($manifest['size_bytes'] ?? -1)) {
            throw new RuntimeException('Backup archive size mismatch.');
        }

        $actualSha = hash_file('sha256', $archivePath);
        if (! hash_equals((string) $manifest['sha256'], (string) $actualSha)) {
            throw new RuntimeException('Backup SHA-256 checksum verification failed.');
        }

        $tempGz = null;
        try {
            $inspectPath = $archivePath;
            if (! empty($manifest['encrypted'])) {
                $key = config('backup.encryption_key');
                if (! is_string($key) || trim($key) === '') {
                    throw new RuntimeException('BACKUP_ENCRYPTION_KEY is required to verify encrypted archive.');
                }
                $tempGz = $backupDir.DIRECTORY_SEPARATOR.'.verify-'.Str::random(8).'.tar.gz';
                $this->decryptFile($archivePath, $tempGz, $key);
                $inspectPath = $tempGz;
            }

            $phar = new PharData($inspectPath);
            if (! empty($manifest['db_included']) && ! isset($phar['database.sql'])) {
                throw new RuntimeException('Backup archive is missing database.sql.');
            }
            unset($phar);
        } finally {
            if ($tempGz !== null) {
                @unlink($tempGz);
            }
        }

        return $manifest;
    }

    public function restore(
        string $manifestOrArchivePath,
        ?string $targetConnection = null,
        ?string $targetDirectory = null,
    ): array {
        $manifest = $this->verify($manifestOrArchivePath);
        $backupDir = $this->ensureBackupDirectory();
        $archivePath = $backupDir.DIRECTORY_SEPARATOR.$manifest['archive_filename'];

        $tempDir = $backupDir.DIRECTORY_SEPARATOR.'.restore-'.Str::random(8);
        $tempGz = null;
        @mkdir($tempDir, 0750, true);

        try {
            $extractSource = $archivePath;
            if (! empty($manifest['encrypted'])) {
                $key = config('backup.encryption_key');
                if (! is_string($key) || trim($key) === '') {
                    throw new RuntimeException('BACKUP_ENCRYPTION_KEY is required to restore an encrypted archive.');
                }
                $tempGz = $tempDir.DIRECTORY_SEPARATOR.'archive.tar.gz';
                $this->decryptFile($archivePath, $tempGz, $key);
                $extractSource = $tempGz;
            }

            $this->extractPharArchive($extractSource, $tempDir);

            $restoredTables = 0;
            $restoredFiles = 0;

            $sqlFile = $tempDir.DIRECTORY_SEPARATOR.'database.sql';
            if ($targetConnection !== null && file_exists($sqlFile)) {
                $restoredTables = $this->importSqlFile($sqlFile, $targetConnection);
            }

            $extractedFiles = $tempDir.DIRECTORY_SEPARATOR.'files';
            if ($targetDirectory !== null && is_dir($extractedFiles)) {
                $restoredFiles = $this->copyDirectory($extractedFiles, $targetDirectory);
            }

            Log::info('Backup restore completed.', [
                'backup_id' => $manifest['backup_id'],
                'target_connection' => $targetConnection,
                'restored_statements' => $restoredTables,
                'restored_files' => $restoredFiles,
            ]);

            return [
                'backup_id' => $manifest['backup_id'],
                'restored_statements' => $restoredTables,
                'restored_files' => $restoredFiles,
            ];
        } finally {
            if ($tempGz !== null) {
                @unlink($tempGz);
            }
            $this->deleteDirectory($tempDir);
        }
    }

    public function applyRetention(string $backupDir, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Kolkata');
        $dailyDays = max(1, (int) config('backup.retention.daily_days', 14));
        $weeklyWeeks = max(0, (int) config('backup.retention.weekly_weeks', 8));
        $monthlyMonths = max(0, (int) config('backup.retention.monthly_months', 12));

        $entries = [];
        foreach (scandir($backupDir) ?: [] as $file) {
            if (! preg_match('/^(backup-(\d{8})-(\d{6})-[a-z0-9]{4})\.manifest\.json$/', $file, $m)) {
                continue;
            }
            $createdAt = CarbonImmutable::createFromFormat('Ymd-His', $m[2].'-'.$m[3], 'Asia/Kolkata');
            if ($createdAt === false) {
                continue;
            }
            $entries[] = [
                'id' => $m[1],
                'manifest' => $backupDir.DIRECTORY_SEPARATOR.$file,
                'created_at' => $createdAt,
            ];
        }

        usort($entries, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);

        $dailyCutoff = $now->subDays($dailyDays);
        $weeklyCutoff = $now->subWeeks($weeklyWeeks);
        $monthlyCutoff = $now->subMonths($monthlyMonths);

        $keptWeeks = [];
        $keptMonths = [];
        $pruned = [];

        foreach ($entries as $index => $entry) {
            /** @var CarbonImmutable $dt */
            $dt = $entry['created_at'];
            $keep = false;

            if ($index === 0 || $dt->greaterThanOrEqualTo($dailyCutoff)) {
                $keep = true;
            }

            if (! $keep && $weeklyWeeks > 0 && $dt->greaterThanOrEqualTo($weeklyCutoff)) {
                $weekKey = $dt->format('o-W');
                if (! isset($keptWeeks[$weekKey])) {
                    $keptWeeks[$weekKey] = true;
                    $keep = true;
                }
            }

            if (! $keep && $monthlyMonths > 0 && $dt->greaterThanOrEqualTo($monthlyCutoff)) {
                $monthKey = $dt->format('Y-m');
                if (! isset($keptMonths[$monthKey])) {
                    $keptMonths[$monthKey] = true;
                    $keep = true;
                }
            }

            if (! $keep) {
                $data = json_decode((string) @file_get_contents($entry['manifest']), true);
                if (is_array($data) && ! empty($data['archive_filename'])) {
                    $archiveFile = $backupDir.DIRECTORY_SEPARATOR.basename((string) $data['archive_filename']);
                    if (is_file($archiveFile)) {
                        @unlink($archiveFile);
                    }
                }
                @unlink($entry['manifest']);
                $pruned[] = $entry['id'];
            }
        }

        return $pruned;
    }

    public function checkConfiguration(): array
    {
        $errors = [];

        $rawKey = config('backup.encryption_key');
        $encryptionConfigured = is_string($rawKey) && trim($rawKey) !== '';
        $encryptionRequired = app()->environment('production')
            && (bool) config('backup.require_encryption_in_production', true);
        $encryptionValid = false;

        if (! $encryptionConfigured) {
            if ($encryptionRequired) {
                $errors[] = 'BACKUP_ENCRYPTION_KEY is required in production.';
            }
        } else {
            try {
                $this->validateEncryptionKey((string) $rawKey);
                $encryptionValid = true;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        $configuredPath = trim((string) config('backup.storage_path', storage_path('app/backups')));
        $canonicalPath = $configuredPath !== '' ? $this->resolveCanonicalPath($configuredPath) : '';
        $storageOutsideWebRoot = false;
        $storageExists = false;
        $storageWritable = false;

        if ($canonicalPath === '') {
            $errors[] = 'BACKUP_STORAGE_PATH is empty.';
        } else {
            $storageOutsideWebRoot = ! $this->isInsideWebRoot($canonicalPath);
            if (! $storageOutsideWebRoot) {
                $errors[] = "Backup storage path must resolve outside public_html and public/: {$canonicalPath}";
            }

            $storageExists = is_dir($canonicalPath);
            if ($storageExists) {
                $storageWritable = is_writable($canonicalPath);
                if (! $storageWritable) {
                    $errors[] = "Backup storage directory is not writable: {$canonicalPath}";
                }
            } else {
                $nearestParent = $this->findNearestExistingParent($canonicalPath);
                $storageWritable = $nearestParent !== null && is_dir($nearestParent) && is_writable($nearestParent);
                if (! $storageWritable) {
                    $errors[] = 'Nearest existing parent directory for backup storage is not writable.';
                }
            }
        }

        return [
            'ready' => $errors === [],
            'encryption_configured' => $encryptionConfigured,
            'encryption_required' => $encryptionRequired,
            'encryption_valid' => $encryptionValid,
            'storage_path' => $canonicalPath,
            'storage_outside_web_root' => $storageOutsideWebRoot,
            'storage_exists' => $storageExists,
            'storage_writable' => $storageWritable,
            'errors' => $errors,
        ];
    }

    private function ensureBackupDirectory(): string
    {
        $configured = trim((string) config('backup.storage_path', storage_path('app/backups')));
        if ($configured === '') {
            throw new RuntimeException('Backup storage path is not configured.');
        }

        $dir = $this->resolveCanonicalPath($configured);
        if ($this->isInsideWebRoot($dir)) {
            throw new RuntimeException("Backup storage path must be outside public_html and public/: {$dir}");
        }

        if (is_dir($dir)) {
            if (! is_writable($dir)) {
                throw new RuntimeException("Backup directory is not writable: {$dir}");
            }
        } else {
            $nearestParent = $this->findNearestExistingParent($dir);
            if ($nearestParent === null || ! is_dir($nearestParent) || ! is_writable($nearestParent)) {
                throw new RuntimeException("Nearest existing parent of backup directory is not writable: {$dir}");
            }

            if (! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
                throw new RuntimeException("Unable to create backup directory: {$dir}");
            }

            if (! is_writable($dir)) {
                throw new RuntimeException("Created backup directory is not writable: {$dir}");
            }
        }

        // Defense-in-depth only; primary protection is storing backups outside public_html / public/.
        $htaccess = $dir.DIRECTORY_SEPARATOR.'.htaccess';
        if (! file_exists($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }

        return $dir;
    }

    private function validateEncryptionKey(string $rawKey): void
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY cannot be empty.');
        }

        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);
            if ($decoded === false || strlen($decoded) < 32) {
                throw new RuntimeException('BACKUP_ENCRYPTION_KEY base64 value must decode to at least 32 cryptographically random bytes.');
            }
        } elseif (strlen($trimmed) < 32) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY must be at least 32 bytes (prefer base64-encoded random bytes).');
        }

        $appKey = trim((string) config('app.key', ''));
        if ($appKey !== '') {
            $derivedApp = $this->deriveEncryptionKey($appKey);
            $derivedBackup = $this->deriveEncryptionKey($trimmed);
            try {
                if (hash_equals($appKey, $trimmed) || hash_equals($derivedApp, $derivedBackup)) {
                    throw new RuntimeException('BACKUP_ENCRYPTION_KEY must not reuse APP_KEY.');
                }
            } finally {
                if (function_exists('sodium_memzero')) {
                    sodium_memzero($derivedApp);
                    sodium_memzero($derivedBackup);
                }
            }
        }
    }

    private function resolveCanonicalPath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return '';
        }

        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $trimmed);

        // Anchor relative paths to the current working directory (matching realpath() semantics)
        $isAbsolute = str_starts_with($normalized, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:'.preg_quote(DIRECTORY_SEPARATOR, '/').'/', $normalized) === 1;
        if (! $isAbsolute) {
            $cwd = getcwd();
            if ($cwd !== false && $cwd !== '') {
                $normalized = rtrim($cwd, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$normalized;
            }
        }

        // Normalize '.' and '..' segments left-to-right before resolving symlinks
        $prefix = '';
        $remainder = $normalized;
        if (preg_match('/^([A-Za-z]:'.preg_quote(DIRECTORY_SEPARATOR, '/').'|'.preg_quote(DIRECTORY_SEPARATOR, '/').'{1,2})(.*)$/', $normalized, $matches) === 1) {
            $prefix = $matches[1];
            $remainder = $matches[2];
        }

        $segments = explode(DIRECTORY_SEPARATOR, $remainder);
        $cleanSegments = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($cleanSegments);
                continue;
            }
            $cleanSegments[] = $segment;
        }

        $cleanPath = $prefix.implode(DIRECTORY_SEPARATOR, $cleanSegments);

        $real = @realpath($cleanPath);
        if ($real !== false) {
            return $real;
        }

        // Walk up to nearest existing ancestor so symlinked parent directories are resolved canonically
        $tail = [];
        $cursor = $cleanPath;

        while (true) {
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }

            $base = basename($cursor);
            if ($base !== '' && $base !== '.') {
                array_unshift($tail, $base);
            }

            $parentReal = @realpath($parent);
            if ($parentReal !== false) {
                return empty($tail)
                    ? $parentReal
                    : rtrim($parentReal, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $tail);
            }

            $cursor = $parent;
        }

        return $cleanPath;
    }

    private function findNearestExistingParent(string $path): ?string
    {
        $cursor = $path;
        while (true) {
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                return @realpath($cursor) ?: null;
            }

            if (file_exists($parent)) {
                return @realpath($parent) ?: $parent;
            }

            $cursor = $parent;
        }
    }

    private function isInsideWebRoot(string $canonicalPath): bool
    {
        $normPath = rtrim(str_replace('\\', '/', $canonicalPath), '/');
        if (PHP_OS_FAMILY === 'Windows') {
            $normPath = strtolower($normPath);
        }

        if (preg_match('#(^|/)public_html(/|$)#i', $normPath) === 1) {
            return true;
        }

        $publicPath = $this->resolveCanonicalPath(public_path());
        if ($publicPath !== '') {
            $normPublic = rtrim(str_replace('\\', '/', $publicPath), '/');
            if (PHP_OS_FAMILY === 'Windows') {
                $normPublic = strtolower($normPublic);
            }

            if ($normPath === $normPublic || str_starts_with($normPath, $normPublic.'/')) {
                return true;
            }
        }

        return false;
    }

    private function dumpDatabase(string $sqlPath): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $mysqldump = $this->resolveMysqldumpBinary();
            if ($mysqldump !== null && function_exists('proc_open')) {
                if ($this->dumpMysqlViaBinary($mysqldump, $connection->getConfig(), $sqlPath)) {
                    $tables = count($connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));

                    return ['mysqldump', $tables];
                }
            }

            $tables = $this->dumpMysqlViaPdo($connection->getPdo(), $sqlPath);

            return ['pdo_mysql', $tables];
        }

        if ($driver === 'sqlite') {
            $tables = $this->dumpSqliteViaPdo($connection->getPdo(), $sqlPath);

            return ['pdo_sqlite', $tables];
        }

        throw new RuntimeException("Unsupported database driver for backup: {$driver}");
    }

    private function resolveMysqldumpBinary(): ?string
    {
        $configured = config('backup.mysqldump_path');
        if (is_string($configured) && trim($configured) !== '' && is_executable($configured)) {
            return $configured;
        }

        return null;
    }

    private function dumpMysqlViaBinary(string $binary, array $config, string $sqlPath): bool
    {
        $defaultsFile = tempnam(sys_get_temp_dir(), 'sssbk_cnf_');
        if ($defaultsFile === false) {
            return false;
        }

        try {
            $cnf = "[client]\n"
                .'host="'.addslashes((string) ($config['host'] ?? '127.0.0.1'))."\"\n"
                .'port='.(int) ($config['port'] ?? 3306)."\n"
                .'user="'.addslashes((string) ($config['username'] ?? ''))."\"\n"
                .'password="'.addslashes((string) ($config['password'] ?? ''))."\"\n";

            file_put_contents($defaultsFile, $cnf);
            @chmod($defaultsFile, 0600);

            $cmd = [
                $binary,
                "--defaults-extra-file={$defaultsFile}",
                '--single-transaction',
                '--routines',
                '--triggers',
                '--hex-blob',
                '--default-character-set=utf8mb4',
                (string) ($config['database'] ?? ''),
            ];

            $outHandle = fopen($sqlPath, 'wb');
            if ($outHandle === false) {
                return false;
            }

            $process = proc_open($cmd, [
                0 => ['pipe', 'r'],
                1 => $outHandle,
                2 => ['pipe', 'w'],
            ], $pipes);

            if (! is_resource($process)) {
                fclose($outHandle);

                return false;
            }

            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            fclose($outHandle);

            if ($exitCode !== 0 || ! file_exists($sqlPath) || filesize($sqlPath) === 0) {
                Log::warning('mysqldump binary failed; falling back to PDO dumper.', [
                    'exit_code' => $exitCode,
                    'stderr' => Str::limit((string) $stderr, 200),
                ]);

                return false;
            }

            return true;
        } finally {
            @unlink($defaultsFile);
        }
    }

    private function dumpMysqlViaPdo(PDO $pdo, string $sqlPath): int
    {
        $handle = fopen($sqlPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open SQL dump file for writing: {$sqlPath}");
        }

        try {
            fwrite($handle, "-- Sri Shiridi Sai Driving School MySQL Logical Dump\n");
            fwrite($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $row) {
                $table = (string) $row[0];
                $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
                fwrite($handle, $createRow[1].";\n\n");

                $stmt = $pdo->query("SELECT * FROM `{$table}`");
                $colCount = $stmt->columnCount();
                $columns = [];
                for ($i = 0; $i < $colCount; $i++) {
                    $meta = $stmt->getColumnMeta($i);
                    $columns[] = '`'.$meta['name'].'`';
                }
                $colList = implode(', ', $columns);

                while ($dataRow = $stmt->fetch(PDO::FETCH_NUM)) {
                    $values = array_map(function ($val) use ($pdo) {
                        if ($val === null) {
                            return 'NULL';
                        }
                        if (is_int($val) || is_float($val)) {
                            return (string) $val;
                        }

                        return $pdo->quote((string) $val);
                    }, $dataRow);

                    fwrite($handle, "INSERT INTO `{$table}` ({$colList}) VALUES (".implode(', ', $values).");\n");
                }
                fwrite($handle, "\n");
            }

            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");

            return count($tables);
        } finally {
            fclose($handle);
        }
    }

    private function dumpSqliteViaPdo(PDO $pdo, string $sqlPath): int
    {
        $handle = fopen($sqlPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open SQL dump file for writing: {$sqlPath}");
        }

        try {
            fwrite($handle, "PRAGMA foreign_keys=OFF;\n");
            $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tables as $tableInfo) {
                $table = (string) $tableInfo['name'];
                fwrite($handle, "DROP TABLE IF EXISTS \"{$table}\";\n");
                fwrite($handle, $tableInfo['sql'].";\n");

                $rows = $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $cols = implode(', ', array_map(fn ($c) => "\"{$c}\"", array_keys($row)));
                    $vals = implode(', ', array_map(function ($v) use ($pdo) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        if (is_int($v) || is_float($v)) {
                            return (string) $v;
                        }

                        return $pdo->quote((string) $v);
                    }, array_values($row)));
                    fwrite($handle, "INSERT INTO \"{$table}\" ({$cols}) VALUES ({$vals});\n");
                }
            }

            fwrite($handle, "PRAGMA foreign_keys=ON;\n");

            return count($tables);
        } finally {
            fclose($handle);
        }
    }

    protected function stageApplicationFiles(string $filesRoot): int
    {
        $count = 0;
        $base = base_path();

        foreach ((array) config('backup.include_paths', []) as $relative) {
            $relativeNorm = trim(str_replace('\\', '/', (string) $relative), '/');
            $source = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeNorm);

            if (! is_dir($source)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                $subPath = str_replace('\\', '/', $iterator->getSubPathname());
                if (basename($subPath) === '.gitignore' || basename($subPath) === '.htaccess') {
                    continue;
                }

                $dest = $filesRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeNorm.'/'.$subPath);
                if ($item->isDir()) {
                    @mkdir($dest, 0750, true);
                } else {
                    @mkdir(dirname($dest), 0750, true);
                    if (@copy($item->getPathname(), $dest)) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    private function encryptFile(string $sourcePath, string $destPath, string $rawKey): void
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('PHP sodium extension is required for streamed backup encryption.');
        }

        $in = fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Unable to open archive for streamed encryption.');
        }

        $out = fopen($destPath, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException('Unable to open encrypted backup destination.');
        }

        $key = $this->deriveEncryptionKey($rawKey);

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            if (fwrite($out, self::ENCRYPTION_MAGIC_V2.$header) === false) {
                throw new RuntimeException('Failed to write encrypted backup stream header.');
            }

            while (! feof($in)) {
                $chunk = fread($in, self::STREAM_CHUNK_SIZE);
                if ($chunk === false) {
                    throw new RuntimeException('Failed reading backup archive during encryption.');
                }

                $isLast = feof($in);
                if ($chunk === '' && ! $isLast) {
                    continue;
                }

                $tag = $isLast
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;

                $cipherChunk = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
                $frame = pack('N', strlen($cipherChunk)).$cipherChunk;

                if (fwrite($out, $frame) === false) {
                    throw new RuntimeException('Failed writing encrypted backup chunk.');
                }
            }
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            @unlink($destPath);
            sodium_memzero($key);
            throw $e;
        }

        fclose($in);
        fclose($out);
        sodium_memzero($key);
    }

    private function decryptFile(string $sourcePath, string $destPath, string $rawKey): void
    {
        $in = fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Unable to open encrypted backup archive.');
        }

        $magic = fread($in, 6);
        fclose($in);

        if ($magic === self::ENCRYPTION_MAGIC_V2) {
            $this->decryptStreamedV2File($sourcePath, $destPath, $rawKey);

            return;
        }

        if ($magic === self::ENCRYPTION_MAGIC_V1) {
            $this->decryptLegacyV1File($sourcePath, $destPath, $rawKey);

            return;
        }

        throw new RuntimeException('Invalid encrypted backup header.');
    }

    private function decryptStreamedV2File(string $sourcePath, string $destPath, string $rawKey): void
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('PHP sodium extension is required to decrypt SSSBK2 backups.');
        }

        $in = fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Unable to open encrypted backup archive.');
        }

        $out = fopen($destPath, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException('Unable to open temporary decryption output.');
        }

        $key = $this->deriveEncryptionKey($rawKey);

        try {
            $magic = fread($in, strlen(self::ENCRYPTION_MAGIC_V2));
            $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (
                $magic !== self::ENCRYPTION_MAGIC_V2
                || ! is_string($header)
                || strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES
            ) {
                throw new RuntimeException('Invalid or truncated SSSBK2 backup header.');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $sawFinalTag = false;

            while (! feof($in)) {
                $lenBytes = fread($in, 4);
                if ($lenBytes === '' || $lenBytes === false) {
                    break;
                }
                if (strlen($lenBytes) !== 4) {
                    throw new RuntimeException('Backup decryption failed: truncated chunk length.');
                }

                $unpacked = unpack('Nlen', $lenBytes);
                $chunkLen = (int) ($unpacked['len'] ?? 0);
                if ($chunkLen <= 0 || $chunkLen > (self::STREAM_CHUNK_SIZE + 1024)) {
                    throw new RuntimeException('Backup decryption failed: invalid chunk size.');
                }

                $cipherChunk = $this->readExactBytes($in, $chunkLen);
                if ($cipherChunk === null) {
                    throw new RuntimeException('Backup decryption failed: truncated encrypted chunk.');
                }

                $pulled = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipherChunk);
                if ($pulled === false) {
                    throw new RuntimeException('Backup decryption or authentication tag verification failed.');
                }

                [$plainChunk, $tag] = $pulled;
                if (fwrite($out, $plainChunk) === false) {
                    throw new RuntimeException('Failed writing decrypted backup chunk.');
                }

                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    $sawFinalTag = true;
                    break;
                }
            }

            if (! $sawFinalTag || ! feof($in) && fread($in, 1) !== '') {
                throw new RuntimeException('Backup decryption failed: stream truncated or trailing data detected.');
            }
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            @unlink($destPath);
            sodium_memzero($key);
            throw $e;
        }

        fclose($in);
        fclose($out);
        sodium_memzero($key);
    }

    private function readExactBytes($handle, int $length): ?string
    {
        $buffer = '';
        while (strlen($buffer) < $length && ! feof($handle)) {
            $chunk = fread($handle, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buffer .= $chunk;
        }

        return strlen($buffer) === $length ? $buffer : null;
    }

    private function decryptLegacyV1File(string $sourcePath, string $destPath, string $rawKey): void
    {
        $blob = file_get_contents($sourcePath);
        $magicLen = strlen(self::ENCRYPTION_MAGIC_V1);

        if ($blob === false || strlen($blob) <= $magicLen + 28 || substr($blob, 0, $magicLen) !== self::ENCRYPTION_MAGIC_V1) {
            throw new RuntimeException('Invalid encrypted backup header.');
        }

        $iv = substr($blob, $magicLen, 12);
        $tag = substr($blob, $magicLen + 12, 16);
        $ciphertext = substr($blob, $magicLen + 28);
        $key = $this->deriveEncryptionKey($rawKey);

        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plaintext === false) {
            throw new RuntimeException('Backup decryption or authentication tag verification failed.');
        }

        file_put_contents($destPath, $plaintext);
    }

    private function deriveEncryptionKey(string $rawKey): string
    {
        $trimmed = trim($rawKey);
        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);
            if ($decoded !== false && strlen($decoded) >= 32) {
                return substr($decoded, 0, 32);
            }
        }

        return hash('sha256', $trimmed, true);
    }

    private function resolveManifestPath(string $backupDir, ?string $input): string
    {
        if ($input === null || trim($input) === '') {
            $manifests = glob($backupDir.DIRECTORY_SEPARATOR.'backup-*.manifest.json') ?: [];
            rsort($manifests);
            if (empty($manifests)) {
                throw new RuntimeException('No backup manifests found.');
            }

            return $manifests[0];
        }

        if (is_file($input) && str_ends_with($input, '.manifest.json')) {
            return $input;
        }

        $candidate = $backupDir.DIRECTORY_SEPARATOR.basename($input);
        if (is_file($candidate) && str_ends_with($candidate, '.manifest.json')) {
            return $candidate;
        }

        $id = preg_replace('/\.(tar\.gz(\.enc)?|manifest\.json)$/', '', basename($input));
        $byId = $backupDir.DIRECTORY_SEPARATOR.$id.'.manifest.json';
        if (is_file($byId)) {
            return $byId;
        }

        throw new RuntimeException("Backup manifest not found for: {$input}");
    }

    private function importSqlFile(string $sqlPath, string $connectionName): int
    {
        $sql = file_get_contents($sqlPath);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Database SQL file is empty.');
        }

        $pdo = DB::connection($connectionName)->getPdo();
        $statements = $this->splitSqlStatements($sql);
        $executed = 0;

        foreach ($statements as $statement) {
            $pdo->exec($statement);
            $executed++;
        }

        return $executed;
    }

    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $inSingle = false;
        $inDouble = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';

            if (! $inSingle && ! $inDouble && $char === '-' && ($sql[$i + 1] ?? '') === '-' && ($buffer === '' || str_ends_with($buffer, "\n"))) {
                $newlinePos = strpos($sql, "\n", $i);
                if ($newlinePos === false) {
                    break;
                }
                $i = $newlinePos;
                continue;
            }

            if ($char === "'" && ! $inDouble && $prev !== '\\') {
                if ($inSingle && ($sql[$i + 1] ?? '') === "'") {
                    $buffer .= "''";
                    $i++;
                    continue;
                }
                $inSingle = ! $inSingle;
            } elseif ($char === '"' && ! $inSingle && $prev !== '\\') {
                $inDouble = ! $inDouble;
            }

            if ($char === ';' && ! $inSingle && ! $inDouble) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    private function extractPharArchive(string $archivePath, string $destDir): void
    {
        $tmpGz = $destDir.DIRECTORY_SEPARATOR.'_extract.tar.gz';
        $tmpTar = $destDir.DIRECTORY_SEPARATOR.'_extract.tar';
        if (! @copy($archivePath, $tmpGz)) {
            throw new RuntimeException('Unable to copy backup archive for extraction.');
        }

        try {
            $gz = new PharData($tmpGz);
            $tar = $gz->decompress();
            unset($gz, $tar);

            $phar = new PharData($tmpTar);
            $iterator = new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::LEAVES_ONLY);

            foreach ($iterator as $item) {
                $relPath = ltrim(str_replace('\\', '/', $iterator->getSubPathName()), '/');
                if ($relPath === '' || str_contains($relPath, '..')) {
                    continue;
                }

                $target = $destDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                @mkdir(dirname($target), 0750, true);
                $contents = file_get_contents($item->getPathname());
                if ($contents === false) {
                    throw new RuntimeException("Unable to read archive entry: {$relPath}");
                }
                file_put_contents($target, $contents);
            }

            unset($phar);
        } finally {
            @unlink($tmpGz);
            @unlink($tmpTar);
        }
    }

    private function copyDirectory(string $source, string $destination): int
    {
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $target = $destination.DIRECTORY_SEPARATOR.$iterator->getSubPathname();
            if ($item->isDir()) {
                @mkdir($target, 0750, true);
            } else {
                @mkdir(dirname($target), 0750, true);
                if (@copy($item->getPathname(), $target)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }
}
