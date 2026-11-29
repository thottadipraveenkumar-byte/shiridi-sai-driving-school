<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackupRunCommand extends Command
{
    protected $signature = 'app:backup-run
        {--only-db : Back up only the database}
        {--only-files : Back up only persistent application files}
        {--no-prune : Skip retention pruning after backup}
        {--allow-unencrypted : Explicit override to allow unencrypted backup in production}';

    protected $description = 'Create a verified, timestamped database and application file backup.';

    public function handle(BackupService $backups, NotificationService $notifications): int
    {
        $includeDb = ! $this->option('only-files');
        $includeFiles = ! $this->option('only-db');
        $prune = ! $this->option('no-prune');
        $allowUnencrypted = (bool) $this->option('allow-unencrypted');

        if ($allowUnencrypted && app()->environment('production')) {
            Log::warning('Unencrypted backup override (--allow-unencrypted) explicitly invoked in production.');
        }

        try {
            $manifest = $backups->run($includeDb, $includeFiles, $prune, $allowUnencrypted);

            $this->info("Backup verified: {$manifest['archive_filename']} ({$manifest['size_bytes']} bytes, sha256: {$manifest['sha256']})");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Backup failed: {$e->getMessage()}");

            try {
                $notifications->afterCommitNotifyAdmins(
                    type: 'admin.backup_failed',
                    title: 'Automated Backup Failed',
                    message: 'Scheduled backup failed integrity or execution checks. Review application logs.',
                    destination: '/admin/dashboard',
                    idempotencyPrefix: 'backup.failed:'.now('Asia/Kolkata')->format('YmdHi'),
                );
            } catch (\Throwable) {
                // Never mask original backup failure if notification dispatch fails.
            }

            return self::FAILURE;
        }
    }
}
