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
                if (! @mkdir($filesRoot, 0750, true) && ! is_dir($filesRoot)) {
                    throw new RuntimeException("Unable to create backup files staging directory: {$filesRoot}");
                }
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

            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($manifestJson === false) {
                throw new RuntimeException('Failed to encode backup manifest JSON.');
            }
            $writtenManifest = @file_put_contents($manifestPath, $manifestJson);
            if ($writtenManifest === false || $writtenManifest !== strlen($manifestJson)) {
                throw new RuntimeException("Failed to write backup manifest file: {$manifestPath}");
            }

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

        $archivePath = $this->resolveArchivePath($backupDir, (string) $manifest['archive_filename']);
        if (! is_file($archivePath)) {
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
            $this->validatePharEntries($phar);

            if (! empty($manifest['db_included'])) {
                if (! isset($phar['database.sql'])) {
                    throw new RuntimeException('Backup archive is missing database.sql.');
                }
                if ((int) $phar['database.sql']->getSize() <= 0) {
                    throw new RuntimeException('Backup archive contains an empty database.sql dump.');
                }
            }

            if (! empty($manifest['files_included']) && (int) ($manifest['file_count'] ?? 0) > 0 && ! isset($phar['files'])) {
                throw new RuntimeException('Backup archive is missing expected files directory.');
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
        $archivePath = $this->resolveArchivePath($backupDir, (string) $manifest['archive_filename']);

        $tempDir = $backupDir.DIRECTORY_SEPARATOR.'.restore-'.Str::random(8);
        $tempGz = null;
        if (! @mkdir($tempDir, 0750, true) && ! is_dir($tempDir)) {
            throw new RuntimeException("Unable to create restore staging directory: {$tempDir}");
        }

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
            if ($targetConnection !== null) {
                if (! empty($manifest['db_included']) && (! is_file($sqlFile) || filesize($sqlFile) === 0)) {
                    throw new RuntimeException('Extracted backup is missing a valid database.sql file.');
                }
                if (is_file($sqlFile)) {
                    $restoredTables = $this->importSqlFile($sqlFile, $targetConnection);
                }
            }

            $extractedFiles = $tempDir.DIRECTORY_SEPARATOR.'files';
            if ($targetDirectory !== null) {
                if (! empty($manifest['files_included']) && (int) ($manifest['file_count'] ?? 0) > 0 && ! is_dir($extractedFiles)) {
                    throw new RuntimeException('Extracted backup is missing expected files directory.');
                }
                if (is_dir($extractedFiles)) {
                    $restoredFiles = $this->copyDirectory($extractedFiles, $targetDirectory);
                }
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

                    if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                        throw new RuntimeException('mysqldump produced an empty SQL dump.');
                    }

                    return ['mysqldump', $tables];
                }
            }

            $tables = $this->dumpMysqlViaPdo($connection->getPdo(), $sqlPath);

            if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                throw new RuntimeException('MySQL PDO dump produced an empty SQL dump.');
            }

            return ['pdo_mysql', $tables];
        }

        if ($driver === 'sqlite') {
            $tables = $this->dumpSqliteViaPdo($connection->getPdo(), $sqlPath);

            if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                throw new RuntimeException('SQLite PDO dump produced an empty SQL dump.');
            }

            return ['pdo_sqlite', $tables];
        }

        throw new RuntimeException("Unsupported database driver for backup: {$driver}");
    }

    private function resolveMysqldumpBinary(): ?string
    {
        $configured = config('backup.mysqldump_path');
        if (is_string($configured) && trim($configured) !== '') {
            $trimmed = trim($configured);
            if (is_executable($trimmed)) {
                return $trimmed;
            }

            Log::warning('Configured BACKUP_MYSQLDUMP_PATH is not executable; falling back to PDO dumper.', [
                'mysqldump_path' => $trimmed,
            ]);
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

            $written = @file_put_contents($defaultsFile, $cnf);
            if ($written === false || $written !== strlen($cnf)) {
                throw new RuntimeException('Unable to write temporary mysqldump configuration file.');
            }
            @chmod($defaultsFile, 0600);

            $cmd = [
                $binary,
                "--defaults-extra-file={$defaultsFile}",
                '--single-transaction',
                '--routines',
                '--triggers',
                '--events',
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

        $inConsistentSnapshot = false;

        try {
            try {
                if ($pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false) {
                    throw new RuntimeException('Failed to set REPEATABLE READ isolation level.');
                }
                if ($pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT') === false) {
                    throw new RuntimeException('START TRANSACTION WITH CONSISTENT SNAPSHOT returned false.');
                }
                $inConsistentSnapshot = true;
            } catch (\Throwable $e) {
                throw new RuntimeException('Unable to establish consistent MySQL snapshot for PDO backup: '.$e->getMessage(), 0, $e);
            }

            $this->writeChecked($handle, "-- Sri Shiridi Sai Driving School MySQL Logical Dump\n");
            $this->writeChecked($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $row) {
                $table = (string) $row[0];
                $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                if (! is_array($createRow) || empty($createRow[1])) {
                    throw new RuntimeException("Unable to read CREATE TABLE definition for `{$table}`.");
                }
                $this->writeChecked($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
                $this->writeChecked($handle, $createRow[1].";\n\n");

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

                    $this->writeChecked($handle, "INSERT INTO `{$table}` ({$colList}) VALUES (".implode(', ', $values).");\n");
                }
                $this->writeChecked($handle, "\n");
            }

            $views = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM);
            foreach ($views as $viewRow) {
                $view = (string) $viewRow[0];
                $createView = $pdo->query("SHOW CREATE VIEW `{$view}`")->fetch(PDO::FETCH_NUM);
                if (is_array($createView) && ! empty($createView[1])) {
                    $this->writeChecked($handle, "DROP VIEW IF EXISTS `{$view}`;\n");
                    $this->writeChecked($handle, $createView[1].";\n\n");
                }
            }

            $this->writeChecked($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
            if ($pdo->exec('COMMIT') === false) {
                throw new RuntimeException('MySQL PDO backup COMMIT returned false.');
            }
            $inConsistentSnapshot = false;

            return count($tables);
        } catch (\Throwable $e) {
            if ($inConsistentSnapshot) {
                try {
                    if ($pdo->exec('ROLLBACK') === false) {
                        throw new RuntimeException('ROLLBACK returned false.');
                    }
                } catch (\Throwable $rollbackException) {
                    Log::error('MySQL PDO backup rollback failed after dump error.', [
                        'original_error' => Str::limit($e->getMessage(), 200),
                        'rollback_error' => Str::limit($rollbackException->getMessage(), 200),
                    ]);
                    throw new RuntimeException(
                        $e->getMessage().' | MySQL ROLLBACK failed: '.$rollbackException->getMessage(),
                        0,
                        $e
                    );
                }
            }
            throw $e;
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
            $this->writeChecked($handle, "PRAGMA foreign_keys=OFF;\n");
            $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tables as $tableInfo) {
                $table = (string) $tableInfo['name'];
                $this->writeChecked($handle, "DROP TABLE IF EXISTS \"{$table}\";\n");
                $this->writeChecked($handle, $tableInfo['sql'].";\n");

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
                    $this->writeChecked($handle, "INSERT INTO \"{$table}\" ({$cols}) VALUES ({$vals});\n");
                }
            }

            $objects = $pdo->query("SELECT type, name, sql FROM sqlite_master WHERE type IN ('index', 'view', 'trigger') AND name NOT LIKE 'sqlite_%' AND sql IS NOT NULL ORDER BY CASE type WHEN 'index' THEN 1 WHEN 'view' THEN 2 ELSE 3 END, rowid")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($objects as $obj) {
                if ($obj['type'] === 'view') {
                    $this->writeChecked($handle, "DROP VIEW IF EXISTS \"{$obj['name']}\";\n");
                } elseif ($obj['type'] === 'trigger') {
                    $this->writeChecked($handle, "DROP TRIGGER IF EXISTS \"{$obj['name']}\";\n");
                }
                $this->writeChecked($handle, $obj['sql'].";\n");
            }

            $this->writeChecked($handle, "PRAGMA foreign_keys=ON;\n");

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

                if ($item->isLink()) {
                    throw new RuntimeException("Refusing to back up symlinked path inside {$relativeNorm}: {$subPath}");
                }

                $dest = $filesRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeNorm.'/'.$subPath);
                if ($item->isDir()) {
                    if (! @mkdir($dest, 0750, true) && ! is_dir($dest)) {
                        throw new RuntimeException("Unable to create backup staging directory: {$dest}");
                    }
                } else {
                    $parent = dirname($dest);
                    if (! @mkdir($parent, 0750, true) && ! is_dir($parent)) {
                        throw new RuntimeException("Unable to create backup staging parent directory: {$parent}");
                    }
                    if (! @copy($item->getPathname(), $dest)) {
                        throw new RuntimeException("Failed copying file into backup staging: {$relativeNorm}/{$subPath}");
                    }
                    $count++;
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

        $written = @file_put_contents($destPath, $plaintext);
        if ($written === false || $written !== strlen($plaintext)) {
            throw new RuntimeException("Failed writing decrypted legacy backup archive: {$destPath}");
        }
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

        $trimmed = trim($input);
        if (str_contains($trimmed, "\0")) {
            throw new RuntimeException('Invalid backup manifest identifier.');
        }

        // Allow passing an explicit manifest path ONLY if it resolves strictly inside $backupDir
        if (str_ends_with($trimmed, '.manifest.json') && (str_contains($trimmed, '/') || str_contains($trimmed, '\\'))) {
            $canonicalInput = $this->resolveCanonicalPath($trimmed);
            if ($this->isPathStrictlyInsideDirectory($canonicalInput, $backupDir) && is_file($canonicalInput) && ! is_link($canonicalInput)) {
                return $canonicalInput;
            }

            throw new RuntimeException("Backup manifest path is outside the backup directory or missing: {$input}");
        }

        $filename = basename($trimmed);
        if ($filename !== $trimmed || str_contains($trimmed, '..')) {
            throw new RuntimeException("Invalid backup manifest identifier: {$input}");
        }

        $candidate = $backupDir.DIRECTORY_SEPARATOR.$filename;
        if (is_file($candidate) && ! is_link($candidate) && str_ends_with($candidate, '.manifest.json')) {
            return $candidate;
        }

        $id = preg_replace('/\.(tar\.gz(\.enc)?|manifest\.json)$/', '', $filename);
        if (! is_string($id) || $id === '' || str_contains($id, '..')) {
            throw new RuntimeException("Invalid backup identifier: {$input}");
        }

        $byId = $backupDir.DIRECTORY_SEPARATOR.$id.'.manifest.json';
        if (is_file($byId) && ! is_link($byId)) {
            return $byId;
        }

        throw new RuntimeException("Backup manifest not found for: {$input}");
    }

    private function resolveArchivePath(string $backupDir, string $archiveFilename): string
    {
        $trimmed = trim($archiveFilename);
        if (
            $trimmed === ''
            || str_contains($trimmed, "\0")
            || str_contains($trimmed, '/')
            || str_contains($trimmed, '\\')
            || str_contains($trimmed, '..')
            || basename($trimmed) !== $trimmed
        ) {
            throw new RuntimeException("Invalid archive filename in manifest: {$archiveFilename}");
        }

        $candidate = $backupDir.DIRECTORY_SEPARATOR.$trimmed;
        if (is_link($candidate)) {
            throw new RuntimeException("Backup archive must not be a symlink: {$trimmed}");
        }

        $canonical = $this->resolveCanonicalPath($candidate);
        if (! $this->isPathStrictlyInsideDirectory($canonical, $backupDir)) {
            throw new RuntimeException("Backup archive resolves outside backup directory: {$trimmed}");
        }

        return $canonical;
    }

    private function isPathStrictlyInsideDirectory(string $canonicalPath, string $canonicalDir): bool
    {
        $normPath = rtrim(str_replace('\\', '/', $canonicalPath), '/');
        $normDir = rtrim(str_replace('\\', '/', $this->resolveCanonicalPath($canonicalDir)), '/');

        if (PHP_OS_FAMILY === 'Windows') {
            $normPath = strtolower($normPath);
            $normDir = strtolower($normDir);
        }

        return $normDir !== '' && str_starts_with($normPath, $normDir.'/');
    }

    private function importSqlFile(string $sqlPath, string $connectionName): int
    {
        $sql = file_get_contents($sqlPath);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Database SQL file is empty.');
        }

        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();
        $statements = $this->splitSqlStatements($sql);
        $executed = 0;

        // SQLite supports transactional DDL, preventing partial restores on statement failure.
        $useTransaction = $driver === 'sqlite';
        if ($useTransaction) {
            $pdo->beginTransaction();
        }

        try {
            foreach ($statements as $statement) {
                if ($useTransaction && preg_match('/^\s*PRAGMA\s+foreign_keys\s*=/i', $statement) === 1) {
                    continue;
                }
                $pdo->exec($statement);
                $executed++;
            }

            if ($useTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($useTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException("SQL restore failed at statement #".($executed + 1).': '.$e->getMessage(), 0, $e);
        }

        return $executed;
    }

    protected function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $delimiter = ';';
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inBlockComment = false;
        $compoundDepth = 0;
        $controlDepth = 0;
        $caseDepth = 0;
        $len = strlen($sql);

        $i = 0;
        while ($i < $len) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            // Handle block comments (preserve MySQL conditional /*! ... */ comments)
            if ($inBlockComment) {
                $buffer .= $char;
                if ($char === '*' && $next === '/') {
                    $buffer .= '/';
                    $inBlockComment = false;
                    $i += 2;
                    continue;
                }
                $i++;
                continue;
            }

            if (! $inSingle && ! $inDouble && ! $inBacktick) {
                // Line-start DELIMITER directive (e.g. DELIMITER ;; or DELIMITER ;)
                $atLineStart = $i === 0 || $sql[$i - 1] === "\n";
                if ($atLineStart && preg_match('/\G[ \t]*DELIMITER[ \t]+(\S+)[ \t]*(?:\r?\n|$)/i', $sql, $m, 0, $i) === 1) {
                    $trimmed = trim($buffer);
                    if ($trimmed !== '') {
                        $statements[] = $trimmed;
                        $buffer = '';
                    }
                    $delimiter = $m[1];
                    $compoundDepth = 0;
                    $controlDepth = 0;
                    $caseDepth = 0;
                    $i += strlen($m[0]);
                    continue;
                }

                // Line comments (-- or #)
                if (($char === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $char === '#') {
                    $newlinePos = strpos($sql, "\n", $i);
                    if ($newlinePos === false) {
                        break;
                    }
                    $i = $newlinePos + 1;
                    continue;
                }

                // Block comment start
                if ($char === '/' && $next === '*') {
                    if (($sql[$i + 2] ?? '') === '!') {
                        $inBlockComment = true;
                        $buffer .= '/*!';
                        $i += 3;
                        continue;
                    }
                    $endComment = strpos($sql, '*/', $i + 2);
                    if ($endComment === false) {
                        break;
                    }
                    $i = $endComment + 2;
                    continue;
                }

                // Match current delimiter
                $delimLen = strlen($delimiter);
                if ($delimLen > 0 && substr($sql, $i, $delimLen) === $delimiter) {
                    if ($delimiter !== ';' || ($compoundDepth === 0 && $controlDepth === 0 && $caseDepth === 0)) {
                        $trimmed = trim($buffer);
                        if ($trimmed !== '') {
                            $statements[] = $trimmed;
                        }
                        $buffer = '';
                        $compoundDepth = 0;
                        $controlDepth = 0;
                        $caseDepth = 0;
                        $i += $delimLen;
                        continue;
                    }
                }

                // Track compound BEGIN/END and nested control blocks (IF/LOOP/WHILE/REPEAT/CASE)
                if ($delimiter === ';' && ctype_alpha($char) && ($i === 0 || (! ctype_alnum($sql[$i - 1]) && $sql[$i - 1] !== '_'))) {
                    if (preg_match('/\GEND\s+(IF|LOOP|WHILE|REPEAT|CASE)\b/i', $sql, $endKw, 0, $i) === 1) {
                        $closing = strtoupper($endKw[1]);
                        if ($closing === 'CASE') {
                            if ($caseDepth > 0) {
                                $caseDepth--;
                            }
                        } elseif ($controlDepth > 0) {
                            $controlDepth--;
                        }
                        $buffer .= $endKw[0];
                        $i += strlen($endKw[0]);
                        continue;
                    }

                    if (preg_match('/\G(CASE|BEGIN|END|IF|LOOP|WHILE|REPEAT)\b/i', $sql, $kw, 0, $i) === 1) {
                        $word = strtoupper($kw[1]);
                        if ($word === 'CASE') {
                            $caseDepth++;
                        } elseif ($word === 'BEGIN') {
                            if ($compoundDepth > 0 || preg_match('/^\s*CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?(?:TEMP\s+|TEMPORARY\s+)?(?:TRIGGER|PROCEDURE|FUNCTION|EVENT)\b/i', $buffer) === 1) {
                                $compoundDepth++;
                            }
                        } elseif ($word === 'END') {
                            if ($caseDepth > 0) {
                                $caseDepth--;
                            } elseif ($compoundDepth > 0) {
                                $compoundDepth--;
                            }
                        } elseif ($compoundDepth > 0) {
                            $controlDepth++;
                        }
                    }
                }
            }

            // Quote handling with proper backslash-escape tracking
            if ($char === "'" && ! $inDouble && ! $inBacktick) {
                if ($inSingle && $next === "'") {
                    $buffer .= "''";
                    $i += 2;
                    continue;
                }
                $inSingle = ! $inSingle;
            } elseif ($char === '"' && ! $inSingle && ! $inBacktick) {
                $inDouble = ! $inDouble;
            } elseif ($char === '`' && ! $inSingle && ! $inDouble) {
                $inBacktick = ! $inBacktick;
            } elseif ($char === '\\' && ($inSingle || $inDouble) && $i + 1 < $len) {
                $buffer .= $char.$next;
                $i += 2;
                continue;
            }

            $buffer .= $char;
            $i++;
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
            $this->decompressGzipFile($tmpGz, $tmpTar);

            if (! is_file($tmpTar) || filesize($tmpTar) === 0) {
                throw new RuntimeException('Decompressed tar archive is missing or empty.');
            }

            $this->validateTarHeaders($tmpTar);

            $phar = new PharData($tmpTar);
            $this->validatePharEntries($phar);

            $iterator = new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::LEAVES_ONLY);

            foreach ($iterator as $item) {
                $rawRelPath = $iterator->getSubPathName();
                $this->validateArchiveEntryPath($rawRelPath);
                $relPath = str_replace('\\', '/', $rawRelPath);

                if ($item->isLink()) {
                    throw new RuntimeException("Unsafe symlink entry in backup archive: {$relPath}");
                }

                $target = $destDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                $parent = dirname($target);
                if (! @mkdir($parent, 0750, true) && ! is_dir($parent)) {
                    throw new RuntimeException("Unable to create restore extraction directory: {$parent}");
                }

                $contents = file_get_contents($item->getPathname());
                if ($contents === false) {
                    throw new RuntimeException("Unable to read archive entry: {$relPath}");
                }

                $written = @file_put_contents($target, $contents);
                if ($written === false || $written !== strlen($contents)) {
                    throw new RuntimeException("Failed writing extracted archive entry: {$relPath}");
                }
            }

            unset($phar);
        } finally {
            @unlink($tmpGz);
            @unlink($tmpTar);
        }
    }

    private function validatePharEntries(PharData $phar): void
    {
        $iterator = new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $rawRelPath = $iterator->getSubPathName();
            $this->validateArchiveEntryPath($rawRelPath);

            if ($item->isLink()) {
                throw new RuntimeException("Unsafe symlink entry in backup archive: {$rawRelPath}");
            }
        }
    }

    private function validateArchiveEntryPath(string $rawPath): void
    {
        if (
            $rawPath === ''
            || str_contains($rawPath, "\0")
            || str_starts_with($rawPath, '/')
            || str_starts_with($rawPath, '\\')
            || preg_match('/^[A-Za-z]:/', $rawPath) === 1
        ) {
            throw new RuntimeException("Unsafe archive entry path: {$rawPath}");
        }

        $normalized = str_replace('\\', '/', $rawPath);
        foreach (explode('/', rtrim($normalized, '/')) as $segment) {
            if ($segment === '..') {
                throw new RuntimeException("Archive path traversal attempt detected: {$rawPath}");
            }
        }
    }

    private function validateTarHeaders(string $tarPath): void
    {
        $handle = fopen($tarPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to inspect tar archive headers: {$tarPath}");
        }

        $fileSize = (int) filesize($tarPath);

        try {
            while (! feof($handle)) {
                $header = $this->readExactBytes($handle, 512);
                if ($header === null) {
                    throw new RuntimeException('Corrupted or truncated tar archive header.');
                }
                if ($header === str_repeat("\0", 512)) {
                    break;
                }

                // Validate POSIX/ustar 512-byte header checksum
                $storedRaw = rtrim(substr($header, 148, 8), "\0 ");
                if ($storedRaw === '' || preg_match('/^[0-7]+$/', $storedRaw) !== 1) {
                    throw new RuntimeException('Corrupted tar archive header checksum.');
                }
                $storedChecksum = (int) octdec($storedRaw);

                $computedChecksum = 0;
                for ($i = 0; $i < 512; $i++) {
                    $computedChecksum += ($i >= 148 && $i < 156) ? 32 : ord($header[$i]);
                }
                if ($computedChecksum !== $storedChecksum) {
                    throw new RuntimeException('Invalid tar archive header checksum.');
                }

                $name = rtrim(substr($header, 0, 100), "\0");
                $sizeOct = trim(rtrim(substr($header, 124, 12), "\0 "));
                $typeFlag = $header[156];
                $prefix = rtrim(substr($header, 345, 155), "\0");
                $fullName = $prefix !== '' ? "{$prefix}/{$name}" : $name;

                if ($typeFlag === '1' || $typeFlag === '2') {
                    throw new RuntimeException("Unsafe link entry detected in backup archive: {$fullName}");
                }

                if (in_array($typeFlag, ['x', 'g', 'L', 'K'], true)) {
                    throw new RuntimeException("Unsupported tar metadata entry type '{$typeFlag}' in backup archive.");
                }

                if (! in_array($typeFlag, ['0', "\0", '5'], true)) {
                    throw new RuntimeException("Unsupported tar entry type '{$typeFlag}' in backup archive: {$fullName}");
                }

                $this->validateArchiveEntryPath($fullName);

                if ($sizeOct !== '' && preg_match('/^[0-7]+$/', $sizeOct) !== 1) {
                    throw new RuntimeException("Invalid tar entry size for: {$fullName}");
                }

                $size = $sizeOct !== '' ? (int) octdec($sizeOct) : 0;
                if ($size > 0) {
                    $paddedBlocks = (int) (ceil($size / 512) * 512);
                    $pos = ftell($handle);
                    if ($pos === false || ($pos + $paddedBlocks) > $fileSize) {
                        throw new RuntimeException('Corrupted or truncated tar archive entry.');
                    }
                    if (fseek($handle, $paddedBlocks, SEEK_CUR) !== 0) {
                        throw new RuntimeException('Corrupted or truncated tar archive entry.');
                    }
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function decompressGzipFile(string $sourceGz, string $destTar): void
    {
        $in = @fopen($sourceGz, 'rb');
        if ($in === false) {
            throw new RuntimeException("Unable to open gzip archive for decompression: {$sourceGz}");
        }

        $out = @fopen($destTar, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException("Unable to open tar destination for decompression: {$destTar}");
        }

        $inflate = @inflate_init(ZLIB_ENCODING_GZIP);
        if ($inflate === false) {
            fclose($in);
            fclose($out);
            throw new RuntimeException('Unable to initialize gzip decompression context.');
        }

        try {
            $streamEnded = false;
            $totalInputBytes = 0;

            while (! feof($in)) {
                $chunk = fread($in, self::STREAM_CHUNK_SIZE);
                if ($chunk === false) {
                    throw new RuntimeException('Failed reading gzip backup stream during decompression.');
                }
                if ($chunk === '') {
                    continue;
                }

                if ($streamEnded) {
                    throw new RuntimeException('Corrupted gzip archive: unexpected trailing data after stream end.');
                }

                $totalInputBytes += strlen($chunk);

                $inflated = @inflate_add($inflate, $chunk, ZLIB_NO_FLUSH);
                if ($inflated === false) {
                    throw new RuntimeException('Corrupted gzip archive: decompression or CRC32 check failed.');
                }
                if ($inflated !== '') {
                    $this->writeChecked($out, $inflated);
                }

                if (inflate_get_status($inflate) === ZLIB_STREAM_END) {
                    $streamEnded = true;
                    if (inflate_get_read_len($inflate) !== $totalInputBytes) {
                        throw new RuntimeException('Corrupted gzip archive: unexpected trailing data after stream end.');
                    }
                }
            }

            if (! $streamEnded) {
                throw new RuntimeException('Truncated or incomplete gzip backup stream.');
            }

            if (inflate_get_read_len($inflate) !== $totalInputBytes) {
                throw new RuntimeException('Corrupted gzip archive: input length mismatch with gzip stream.');
            }
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            @unlink($destTar);
            throw $e;
        }

        fclose($in);
        fclose($out);
    }

    protected function writeChecked($handle, string $data): void
    {
        $total = strlen($data);
        $offset = 0;

        while ($offset < $total) {
            $written = @fwrite($handle, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Failed writing backup data to disk.');
            }
            $offset += $written;
        }
    }

    protected function performFileCopy(string $source, string $destination): bool
    {
        return @copy($source, $destination);
    }

    private function assertNoSymlinksInExistingPath(string $path): void
    {
        $cursor = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rtrim($path, '/\\'));
        while ($cursor !== '') {
            if (is_link($cursor)) {
                throw new RuntimeException("Refusing to restore through symlinked path component: {$cursor}");
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }
    }

    /**
     * Create $dir one segment at a time and record every newly created directory
     * so rollback can remove all created parent directories in reverse order.
     *
     * @param  array<int, string>  $createdDirs
     */
    private function createDirectoryTracked(string $dir, array &$createdDirs): void
    {
        $this->assertNoSymlinksInExistingPath($dir);

        if (is_dir($dir)) {
            return;
        }

        if (file_exists($dir)) {
            throw new RuntimeException("Unable to create restore directory; path exists as a file: {$dir}");
        }

        $toCreate = [];
        $cursor = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rtrim($dir, '/\\'));
        while ($cursor !== '' && ! file_exists($cursor)) {
            array_unshift($toCreate, $cursor);
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }

        if ($cursor !== '' && ! is_dir($cursor)) {
            throw new RuntimeException("Unable to create restore directory; parent is not a directory: {$cursor}");
        }

        foreach ($toCreate as $segment) {
            if (is_link($segment)) {
                throw new RuntimeException("Refusing to restore into symlinked directory: {$segment}");
            }
            if (! @mkdir($segment, 0750, false) && ! is_dir($segment)) {
                throw new RuntimeException("Unable to create restore directory: {$segment}");
            }
            $createdDirs[] = $segment;
        }
    }

    private function copyDirectory(string $source, string $destination): int
    {
        // Validate all source entries before mutating destination
        $precheck = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($precheck as $item) {
            if ($item->isLink()) {
                throw new RuntimeException("Refusing to restore symlinked entry: {$precheck->getSubPathname()}");
            }
            if (! $item->isDir() && ! is_readable($item->getPathname())) {
                throw new RuntimeException("Restore source file is not readable: {$precheck->getSubPathname()}");
            }
        }

        $this->assertNoSymlinksInExistingPath($destination);
        $canonicalDestination = $this->resolveCanonicalPath($destination);
        if ($canonicalDestination === '') {
            throw new RuntimeException('Invalid restore target directory.');
        }

        $rollbackDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sssbk_rollback_'.Str::random(8);
        $createdDirs = [];
        $createdFiles = [];
        $overwrittenBackups = [];
        $count = 0;

        try {
            $this->createDirectoryTracked($destination, $createdDirs);
            $canonicalDestination = $this->resolveCanonicalPath($destination);

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            $entries = [];
            foreach ($iterator as $item) {
                $entries[] = [
                    'subPath' => str_replace('\\', '/', $iterator->getSubPathname()),
                    'item' => $item,
                ];
            }
            usort($entries, static fn (array $a, array $b): int => strcmp($a['subPath'], $b['subPath']));

            foreach ($entries as ['subPath' => $subPath, 'item' => $item]) {
                $target = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subPath);

                $this->assertNoSymlinksInExistingPath($target);
                $canonicalTarget = $this->resolveCanonicalPath($target);
                if (! $this->isPathStrictlyInsideDirectory($canonicalTarget, $canonicalDestination)) {
                    throw new RuntimeException("Restore target resolves outside intended destination: {$subPath}");
                }

                if ($item->isDir()) {
                    $this->createDirectoryTracked($target, $createdDirs);
                } else {
                    $this->createDirectoryTracked(dirname($target), $createdDirs);

                    if (is_link($target)) {
                        throw new RuntimeException("Refusing to overwrite symlinked destination file: {$target}");
                    }

                    $existed = is_file($target);
                    if ($existed) {
                        if (! is_dir($rollbackDir) && ! @mkdir($rollbackDir, 0750, true) && ! is_dir($rollbackDir)) {
                            throw new RuntimeException("Unable to create restore rollback directory: {$rollbackDir}");
                        }
                        $backupCopy = $rollbackDir.DIRECTORY_SEPARATOR.count($overwrittenBackups).'.bak';
                        $origPerms = @fileperms($target);
                        $origMtime = @filemtime($target);
                        if (! $this->performFileCopy($target, $backupCopy)) {
                            throw new RuntimeException("Unable to snapshot pre-existing file before overwrite: {$target}");
                        }
                        $overwrittenBackups[] = [
                            'target' => $target,
                            'backup' => $backupCopy,
                            'perms' => $origPerms,
                            'mtime' => $origMtime,
                        ];
                    }

                    if (! $this->performFileCopy($item->getPathname(), $target)) {
                        throw new RuntimeException("Failed copying restored file to: {$target}");
                    }

                    if (! $existed) {
                        $createdFiles[] = $target;
                    }
                    $count++;
                }
            }

            return $count;
        } catch (\Throwable $e) {
            $rollbackErrors = [];

            foreach (array_reverse($overwrittenBackups) as $entry) {
                if (! $this->performFileCopy($entry['backup'], $entry['target'])) {
                    $rollbackErrors[] = "Failed restoring overwritten file {$entry['target']}";
                    continue;
                }
                if ($entry['perms'] !== false && ! @chmod($entry['target'], $entry['perms'] & 0777)) {
                    $rollbackErrors[] = "Failed restoring permissions on {$entry['target']}";
                }
                if ($entry['mtime'] !== false && ! @touch($entry['target'], $entry['mtime'])) {
                    $rollbackErrors[] = "Failed restoring modification time on {$entry['target']}";
                }
            }

            foreach (array_reverse($createdFiles) as $file) {
                if (file_exists($file) && ! @unlink($file)) {
                    $rollbackErrors[] = "Failed removing newly created file {$file}";
                }
            }

            foreach (array_reverse($createdDirs) as $dir) {
                if (is_dir($dir) && ! @rmdir($dir)) {
                    $rollbackErrors[] = "Failed removing newly created directory {$dir}";
                }
            }

            if ($rollbackErrors !== []) {
                Log::error('Backup restore rollback encountered errors.', [
                    'original_error' => Str::limit($e->getMessage(), 200),
                    'rollback_errors' => $rollbackErrors,
                ]);
                throw new RuntimeException(
                    $e->getMessage().' | Rollback incomplete: '.implode('; ', $rollbackErrors),
                    0,
                    $e
                );
            }

            throw $e;
        } finally {
            $this->deleteDirectory($rollbackDir);
        }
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
