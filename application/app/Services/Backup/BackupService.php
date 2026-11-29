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
    private const ENCRYPTION_MAGIC = 'SSSBK1';

    public function run(bool $includeDb = true, bool $includeFiles = true, bool $prune = true): array
    {
        if (! $includeDb && ! $includeFiles) {
            throw new RuntimeException('At least one of database or files must be included in a backup.');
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

            $encryptionKey = config('backup.encryption_key');
            $encrypted = is_string($encryptionKey) && trim($encryptionKey) !== '';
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

    private function ensureBackupDirectory(): string
    {
        $dir = (string) config('backup.storage_path', storage_path('app/backups'));
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException("Unable to create backup directory: {$dir}");
        }

        $htaccess = $dir.DIRECTORY_SEPARATOR.'.htaccess';
        if (! file_exists($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }

        return $dir;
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

    private function stageApplicationFiles(string $filesRoot): int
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
        $plaintext = file_get_contents($sourcePath);
        if ($plaintext === false) {
            throw new RuntimeException('Unable to read archive for encryption.');
        }

        $key = $this->deriveEncryptionKey($rawKey);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('AES-256-GCM encryption failed.');
        }

        file_put_contents($destPath, self::ENCRYPTION_MAGIC.$iv.$tag.$ciphertext);
    }

    private function decryptFile(string $sourcePath, string $destPath, string $rawKey): void
    {
        $blob = file_get_contents($sourcePath);
        $magicLen = strlen(self::ENCRYPTION_MAGIC);

        if ($blob === false || strlen($blob) <= $magicLen + 28 || substr($blob, 0, $magicLen) !== self::ENCRYPTION_MAGIC) {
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
