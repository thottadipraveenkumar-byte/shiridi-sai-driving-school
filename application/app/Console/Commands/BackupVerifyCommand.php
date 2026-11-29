<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupVerifyCommand extends Command
{
    protected $signature = 'app:backup-verify {backup? : Optional backup ID, manifest, or archive filename (defaults to latest)}';

    protected $description = 'Verify SHA-256 checksum, decryption (if encrypted), and archive integrity of a backup.';

    public function handle(BackupService $backups): int
    {
        try {
            $manifest = $backups->verify($this->argument('backup'));
            $this->info("Verified {$manifest['backup_id']} ({$manifest['archive_filename']}, {$manifest['size_bytes']} bytes).");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Verification failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
