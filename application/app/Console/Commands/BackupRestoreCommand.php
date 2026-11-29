<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackupRestoreCommand extends Command
{
    protected $signature = 'app:backup-restore
        {backup : Backup ID, manifest, or archive filename}
        {--target-db= : Target database connection name to restore SQL into}
        {--target-dir= : Target directory path to restore files into}
        {--overwrite-existing : Explicitly allow restoring into a database that already contains tables}
        {--force : Explicit non-interactive confirmation when targeting production, default DB, or live app directory}';

    protected $description = 'Verify and restore a backup archive into an isolated or explicitly confirmed target.';

    public function handle(BackupService $backups): int
    {
        $targetDb = $this->option('target-db') ? (string) $this->option('target-db') : null;
        $targetDir = $this->option('target-dir') ? (string) $this->option('target-dir') : null;
        $force = (bool) $this->option('force');
        $overwriteExisting = (bool) $this->option('overwrite-existing');

        if ($targetDb === null && $targetDir === null) {
            $this->error('Specify at least one of --target-db or --target-dir.');

            return self::FAILURE;
        }

        // Validate archive integrity BEFORE any destructive checks or prompts.
        try {
            $backups->verify((string) $this->argument('backup'));
        } catch (\Throwable $e) {
            $this->error("Archive verification failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        if ($targetDb !== null && ! is_array(config("database.connections.{$targetDb}"))) {
            $this->error("Target database connection [{$targetDb}] is not configured.");

            return self::FAILURE;
        }

        $isDefaultDbTarget = $targetDb !== null && $targetDb === (string) config('database.default');
        $isLiveDirTarget = $targetDir !== null && $this->isLiveApplicationDirectory($targetDir);
        $requiresExplicitConfirmation = app()->environment('production') || $isDefaultDbTarget || $isLiveDirTarget;

        if ($requiresExplicitConfirmation && ! $force) {
            $reasons = array_filter([
                app()->environment('production') ? 'environment is production' : null,
                $isDefaultDbTarget ? "target-db [{$targetDb}] is the configured default database" : null,
                $isLiveDirTarget ? "target-dir [{$targetDir}] targets the live application directory" : null,
            ]);

            if (! $this->input->isInteractive() || ! $this->confirm('Dangerous restore target ('.implode('; ', $reasons).'). Continue?')) {
                $this->error('Restore aborted: '.implode('; ', $reasons).'. Pass --force (or confirm interactively) to proceed.');

                return self::FAILURE;
            }
        }

        if ($targetDb !== null) {
            $existingTables = $this->countExistingTables($targetDb);
            if ($existingTables > 0 && ! $overwriteExisting) {
                $this->error("Target database connection [{$targetDb}] already contains {$existingTables} tables. Pass --overwrite-existing to allow destructive replacement.");

                return self::FAILURE;
            }
        }

        try {
            $result = $backups->restore(
                manifestOrArchivePath: (string) $this->argument('backup'),
                targetConnection: $targetDb,
                targetDirectory: $targetDir,
            );

            $this->info("Restored {$result['backup_id']}: {$result['restored_statements']} SQL statements, {$result['restored_files']} files.");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Restore failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }

    private function isLiveApplicationDirectory(string $targetDir): bool
    {
        $normalizedTarget = $this->normalizePath($targetDir);
        $normalizedBase = $this->normalizePath(base_path());

        return $normalizedTarget === $normalizedBase
            || str_starts_with($normalizedTarget.'/', $normalizedBase.'/')
            || str_starts_with($normalizedBase.'/', $normalizedTarget.'/');
    }

    private function normalizePath(string $path): string
    {
        $resolved = realpath($path);
        $raw = $resolved !== false ? $resolved : $path;

        return rtrim(str_replace('\\', '/', strtolower($raw)), '/');
    }

    private function countExistingTables(string $connectionName): int
    {
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return count($connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        }

        if ($driver === 'sqlite') {
            return count($connection->select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"));
        }

        return 0;
    }
}
