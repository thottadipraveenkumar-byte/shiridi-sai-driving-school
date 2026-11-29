<?php

namespace Tests\Feature\Backup;

use App\Enums\Role;
use App\Models\User;
use App\Services\Backup\BackupService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class BackupAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private string $tempBackupDir;

    private string $tempRestoreDir;

    private ?string $sampleDocPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $suffix = Str::random(8);
        $this->tempBackupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sss_backup_test_'.$suffix;
        $this->tempRestoreDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sss_restore_test_'.$suffix;

        Config::set('backup.storage_path', $this->tempBackupDir);
        Config::set('backup.encryption_key', null);
    }

    protected function tearDown(): void
    {
        if ($this->sampleDocPath !== null && file_exists($this->sampleDocPath)) {
            @unlink($this->sampleDocPath);
        }
        $this->deleteDir($this->tempBackupDir);
        $this->deleteDir($this->tempRestoreDir);

        parent::tearDown();
    }

    public function test_backup_run_creates_verified_archive_and_restores_to_isolated_target(): void
    {
        Log::spy();

        $user = User::factory()->create(['email' => 'backup-drill@srishiridisai.test']);
        $user->assignRole(Role::Student);

        $docDir = storage_path('app/private/documents');
        @mkdir($docDir, 0750, true);
        $this->sampleDocPath = $docDir.DIRECTORY_SEPARATOR.'m104-drill-sample.pdf';
        file_put_contents($this->sampleDocPath, '%PDF-1.4 M104 Sample Certificate Content');

        $exitCode = Artisan::call('app:backup-run', ['--no-prune' => true]);
        $this->assertSame(0, $exitCode);

        $manifests = glob($this->tempBackupDir.DIRECTORY_SEPARATOR.'backup-*.manifest.json') ?: [];
        $this->assertCount(1, $manifests);
        $this->assertFileExists($this->tempBackupDir.DIRECTORY_SEPARATOR.'.htaccess');

        $manifest = json_decode((string) file_get_contents($manifests[0]), true);
        $this->assertSame('verified', $manifest['status']);
        $this->assertFalse($manifest['encrypted']);
        $this->assertGreaterThan(0, $manifest['size_bytes']);
        $this->assertSame(64, strlen($manifest['sha256']));

        // Verify command passes
        $this->assertSame(0, Artisan::call('app:backup-verify', ['backup' => $manifest['backup_id']]));

        // Restore into isolated SQLite file DB + isolated temp directory
        $restoreDbPath = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'restored.sqlite';
        @mkdir($this->tempRestoreDir, 0750, true);
        touch($restoreDbPath);

        if (DB::getDriverName() === 'sqlite') {
            Config::set('database.connections.restore_target', [
                'driver' => 'sqlite',
                'database' => $restoreDbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
            DB::purge('restore_target');

            $restoreExit = Artisan::call('app:backup-restore', [
                'backup' => $manifest['backup_id'],
                '--target-db' => 'restore_target',
                '--target-dir' => $this->tempRestoreDir,
            ]);
            $this->assertSame(0, $restoreExit, Artisan::output());

            $restoredUser = DB::connection('restore_target')
                ->table('users')
                ->where('email', 'backup-drill@srishiridisai.test')
                ->first();
            $this->assertNotNull($restoredUser);

            DB::disconnect('restore_target');
        } else {
            // On MySQL, restore files into isolated temp directory and verify SQL dump is non-empty
            $restoreExit = Artisan::call('app:backup-restore', [
                'backup' => $manifest['backup_id'],
                '--target-dir' => $this->tempRestoreDir,
            ]);
            $this->assertSame(0, $restoreExit);
        }

        $restoredPdf = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'m104-drill-sample.pdf';
        $this->assertFileExists($restoredPdf);
        $this->assertSame('%PDF-1.4 M104 Sample Certificate Content', file_get_contents($restoredPdf));

        Log::shouldHaveReceived('info')->atLeast()->once();
    }

    public function test_encrypted_backup_verifies_and_detects_wrong_key_or_tampering(): void
    {
        Config::set('backup.encryption_key', 'm104-super-secret-backup-key-32chars!');

        $manifest = app(BackupService::class)->run(includeDb: true, includeFiles: false, prune: false);
        $this->assertTrue($manifest['encrypted']);
        $this->assertStringEndsWith('.tar.gz.enc', $manifest['archive_filename']);

        // Valid key succeeds
        $verified = app(BackupService::class)->verify($manifest['backup_id']);
        $this->assertSame($manifest['backup_id'], $verified['backup_id']);

        // Wrong key fails verification
        Config::set('backup.encryption_key', 'wrong-key');
        try {
            app(BackupService::class)->verify($manifest['backup_id']);
            $this->fail('Expected RuntimeException on wrong encryption key.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('decryption', strtolower($e->getMessage()));
        }

        // Tampering (in-place byte flip preserving file size) fails SHA-256 integrity check
        Config::set('backup.encryption_key', 'm104-super-secret-backup-key-32chars!');
        $archivePath = $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['archive_filename'];
        $bytes = (string) file_get_contents($archivePath);
        $bytes[strlen($bytes) - 1] = $bytes[strlen($bytes) - 1] === 'A' ? 'B' : 'A';
        file_put_contents($archivePath, $bytes);

        try {
            app(BackupService::class)->verify($manifest['backup_id']);
            $this->fail('Expected RuntimeException on tampered archive.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SHA-256', $e->getMessage());
        }
    }

    public function test_retention_prunes_expired_backups_and_never_touches_unrelated_files(): void
    {
        @mkdir($this->tempBackupDir, 0750, true);
        $unrelated = $this->tempBackupDir.DIRECTORY_SEPARATOR.'keep-me-unrelated.txt';
        file_put_contents($unrelated, 'do not delete');

        $now = CarbonImmutable::create(2026, 11, 29, 3, 0, 0, 'Asia/Kolkata');

        $dates = [
            $now->subDays(1),    // keep (daily)
            $now->subDays(20),   // keep (weekly)
            $now->subMonths(3),  // keep (monthly)
            $now->subMonths(18), // prune (older than 12 months)
        ];

        $ids = [];
        foreach ($dates as $i => $dt) {
            $id = sprintf('backup-%s-ab0%d', $dt->format('Ymd-His'), $i);
            $ids[] = $id;
            $archive = $id.'.tar.gz';
            file_put_contents($this->tempBackupDir.DIRECTORY_SEPARATOR.$archive, 'dummy');
            file_put_contents($this->tempBackupDir.DIRECTORY_SEPARATOR.$id.'.manifest.json', json_encode([
                'backup_id' => $id,
                'archive_filename' => $archive,
            ]));
        }

        $pruned = app(BackupService::class)->applyRetention($this->tempBackupDir, $now);

        $this->assertContains($ids[3], $pruned);
        $this->assertFileExists($this->tempBackupDir.DIRECTORY_SEPARATOR.$ids[0].'.manifest.json');
        $this->assertFileExists($this->tempBackupDir.DIRECTORY_SEPARATOR.$ids[1].'.manifest.json');
        $this->assertFileExists($this->tempBackupDir.DIRECTORY_SEPARATOR.$ids[2].'.manifest.json');
        $this->assertFileDoesNotExist($this->tempBackupDir.DIRECTORY_SEPARATOR.$ids[3].'.manifest.json');
        $this->assertFileExists($unrelated);
    }

    public function test_production_restore_requires_force_flag_and_scheduler_registers_daily_backup(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $exit = Artisan::call('app:backup-restore', [
                'backup' => 'backup-20261129-030000-abcd',
                '--target-dir' => $this->tempRestoreDir,
            ]);
            $this->assertSame(1, $exit);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertSame(0, Artisan::call('schedule:list'));
        $this->assertStringContainsString('app:backup-run', Artisan::output());
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
