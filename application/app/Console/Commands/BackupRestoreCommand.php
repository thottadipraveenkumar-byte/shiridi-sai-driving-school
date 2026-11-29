<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupRestoreCommand extends Command
{
    protected $signature = 'app:backup-restore
        {backup : Backup ID, manifest, or archive filename}
        {--target-db= : Target database connection name to restore SQL into}
        {--target-dir= : Target directory path to restore files into}
        {--force : Required when restoring into production or default app paths}';

    protected $description = 'Verify and restore a backup archive into an isolated or explicitly authorized target.';

    public function handle(BackupService $backups): int
    {
        $targetDb = $this->option('target-db');
        $targetDir = $this->option('target-dir');

        if ($targetDb === null && $targetDir === null) {
            $this->error('Specify at least one of --target-db or --target-dir.');

            return self::FAILURE;
        }

        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to restore in production without --force.');

            return self::FAILURE;
        }

        try {
            $result = $backups->restore(
                manifestOrArchivePath: (string) $this->argument('backup'),
                targetConnection: $targetDb ? (string) $targetDb : null,
                targetDirectory: $targetDir ? (string) $targetDir : null,
            );

            $this->info("Restored {$result['backup_id']}: {$result['restored_statements']} SQL statements, {$result['restored_files']} files.");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Restore failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
