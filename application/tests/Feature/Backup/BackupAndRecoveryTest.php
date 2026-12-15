<?php

namespace Tests\Feature\Backup;

use App\Enums\Role;
use App\Mail\NotificationAlertMail;
use App\Models\InAppNotification;
use App\Models\User;
use App\Services\Backup\BackupService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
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

    public function test_encrypted_backup_uses_sssbk2_streaming_and_detects_wrong_key_truncation_or_tampering(): void
    {
        Config::set('backup.encryption_key', 'm104-super-secret-backup-key-32chars!');

        // Create >256KB file so SSSBK2 spans multiple 64KB stream chunks
        $docDir = storage_path('app/private/documents');
        @mkdir($docDir, 0750, true);
        $this->sampleDocPath = $docDir.DIRECTORY_SEPARATOR.'m104-large-stream.bin';
        $largePayload = random_bytes(270000);
        file_put_contents($this->sampleDocPath, $largePayload);

        $manifest = app(BackupService::class)->run(includeDb: true, includeFiles: true, prune: false);
        $this->assertTrue($manifest['encrypted']);
        $this->assertSame('SSSBK2', $manifest['encryption_format']);
        $this->assertStringEndsWith('.tar.gz.enc', $manifest['archive_filename']);

        $archivePath = $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['archive_filename'];
        $fh = fopen($archivePath, 'rb');
        $this->assertSame('SSSBK2', fread($fh, 6));
        fclose($fh);

        // Valid key succeeds
        $verified = app(BackupService::class)->verify($manifest['backup_id']);
        $this->assertSame($manifest['backup_id'], $verified['backup_id']);

        // Restore multi-chunk encrypted archive and verify payload matches
        @mkdir($this->tempRestoreDir, 0750, true);
        $this->assertSame(0, Artisan::call('app:backup-restore', [
            'backup' => $manifest['backup_id'],
            '--target-dir' => $this->tempRestoreDir,
        ]));
        $restoredLarge = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'m104-large-stream.bin';
        $this->assertSame($largePayload, file_get_contents($restoredLarge));

        // Wrong key fails verification
        Config::set('backup.encryption_key', 'wrong-key');
        try {
            app(BackupService::class)->verify($manifest['backup_id']);
            $this->fail('Expected RuntimeException on wrong encryption key.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('decryption', strtolower($e->getMessage()));
        }

        // Truncated stream fails verification (even if manifest updated to match truncated bytes)
        Config::set('backup.encryption_key', 'm104-super-secret-backup-key-32chars!');
        $origBytes = (string) file_get_contents($archivePath);
        $truncated = substr($origBytes, 0, strlen($origBytes) - 20);
        file_put_contents($archivePath, $truncated);
        $manifestPath = $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['backup_id'].'.manifest.json';
        $manifest['size_bytes'] = strlen($truncated);
        $manifest['sha256'] = hash('sha256', $truncated);
        file_put_contents($manifestPath, json_encode($manifest));

        try {
            app(BackupService::class)->verify($manifest['backup_id']);
            $this->fail('Expected RuntimeException on truncated SSSBK2 stream.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('decryption', strtolower($e->getMessage()));
        }

        // In-place 1-byte tamper fails SHA-256 integrity check
        $tampered = $origBytes;
        $tampered[strlen($tampered) - 1] = $tampered[strlen($tampered) - 1] === 'A' ? 'B' : 'A';
        file_put_contents($archivePath, $tampered);
        $manifest['size_bytes'] = strlen($origBytes);
        $manifest['sha256'] = hash('sha256', $origBytes);
        file_put_contents($manifestPath, json_encode($manifest));

        try {
            app(BackupService::class)->verify($manifest['backup_id']);
            $this->fail('Expected RuntimeException on tampered archive.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SHA-256', $e->getMessage());
        }
    }

    public function test_legacy_sssbk1_encrypted_backup_remains_recoverable(): void
    {
        $keyRaw = 'm104-legacy-v1-key-must-be-32char';
        Config::set('backup.encryption_key', $keyRaw);

        // Build a valid SSSBK2 backup first, then re-wrap its inner tar.gz in legacy SSSBK1 format
        $manifest = app(BackupService::class)->run(includeDb: true, includeFiles: false, prune: false);
        $v2Path = $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['archive_filename'];
        $tempGz = $this->tempBackupDir.DIRECTORY_SEPARATOR.'legacy_plain.tar.gz';

        $service = app(BackupService::class);
        $decryptMethod = new \ReflectionMethod($service, 'decryptFile');
        $decryptMethod->setAccessible(true);
        $decryptMethod->invoke($service, $v2Path, $tempGz, $keyRaw);

        $plainBytes = (string) file_get_contents($tempGz);
        @unlink($tempGz);

        $derivedKey = hash('sha256', $keyRaw, true);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plainBytes, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag);
        file_put_contents($v2Path, 'SSSBK1'.$iv.$tag.$ciphertext);

        $manifest['size_bytes'] = (int) filesize($v2Path);
        $manifest['sha256'] = hash_file('sha256', $v2Path);
        $manifest['encryption_format'] = 'SSSBK1';
        file_put_contents(
            $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['backup_id'].'.manifest.json',
            json_encode($manifest)
        );

        $verified = $service->verify($manifest['backup_id']);
        $this->assertSame($manifest['backup_id'], $verified['backup_id']);
    }

    public function test_production_requires_encryption_key_unless_explicitly_overridden(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        Config::set('backup.encryption_key', null);
        Config::set('backup.require_encryption_in_production', true);

        try {
            $exit = Artisan::call('app:backup-run', ['--only-db' => true, '--no-prune' => true]);
            $this->assertSame(1, $exit);
            $this->assertEmpty(glob($this->tempBackupDir.DIRECTORY_SEPARATOR.'backup-*.manifest.json') ?: []);

            // Explicit override allows unencrypted backup when authorized
            $overrideExit = Artisan::call('app:backup-run', [
                '--only-db' => true,
                '--no-prune' => true,
                '--allow-unencrypted' => true,
            ]);
            $this->assertSame(0, $overrideExit);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_restore_safeguards_block_default_db_live_dir_and_non_empty_target_db(): void
    {
        $manifest = app(BackupService::class)->run(includeDb: true, includeFiles: false, prune: false);

        // 1. Targeting configured default DB without --force must fail even outside production
        $defaultConn = (string) config('database.default');
        $exitDefaultDb = Artisan::call('app:backup-restore', [
            'backup' => $manifest['backup_id'],
            '--target-db' => $defaultConn,
        ]);
        $this->assertSame(1, $exitDefaultDb);

        // 2. Targeting live application base_path() without --force must fail
        $exitLiveDir = Artisan::call('app:backup-restore', [
            'backup' => $manifest['backup_id'],
            '--target-dir' => base_path(),
        ]);
        $this->assertSame(1, $exitLiveDir);

        // 3. Targeting a non-empty DB without --overwrite-existing must fail
        if (DB::getDriverName() === 'sqlite') {
            $restoreDbPath = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'nonempty.sqlite';
            @mkdir($this->tempRestoreDir, 0750, true);
            touch($restoreDbPath);

            Config::set('database.connections.restore_nonempty', [
                'driver' => 'sqlite',
                'database' => $restoreDbPath,
                'prefix' => '',
            ]);
            DB::purge('restore_nonempty');
            DB::connection('restore_nonempty')->statement('CREATE TABLE existing_table (id INTEGER PRIMARY KEY)');

            $exitNonEmpty = Artisan::call('app:backup-restore', [
                'backup' => $manifest['backup_id'],
                '--target-db' => 'restore_nonempty',
            ]);
            $this->assertSame(1, $exitNonEmpty);

            // Succeeds when --overwrite-existing is explicitly provided
            $exitOverwrite = Artisan::call('app:backup-restore', [
                'backup' => $manifest['backup_id'],
                '--target-db' => 'restore_nonempty',
                '--overwrite-existing' => true,
            ]);
            $this->assertSame(0, $exitOverwrite);
            DB::disconnect('restore_nonempty');
        }
    }

    public function test_mysql_to_mysql_isolated_restore_verifies_tables_and_records(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-to-MySQL isolated restoration test.');
        }

        $sourceDb = (string) DB::getDatabaseName();
        $restoreDb = 'sri_shiridi_sai_restore_test';
        $this->assertNotSame($sourceDb, $restoreDb);

        Config::set('backup.encryption_key', 'base64:'.base64_encode(random_bytes(32)));
        $student = User::factory()->create(['email' => 'mysql-restore@srishiridisai.test']);
        $student->assignRole(Role::Student);

        $manifest = app(BackupService::class)->run(includeDb: true, includeFiles: false, prune: false);

        DB::statement("DROP DATABASE IF EXISTS `{$restoreDb}`");
        DB::statement("CREATE DATABASE `{$restoreDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $targetConnConfig = Config::get('database.connections.mysql');
        $targetConnConfig['database'] = $restoreDb;
        Config::set('database.connections.mysql_restore_target', $targetConnConfig);
        DB::purge('mysql_restore_target');

        try {
            $exit = Artisan::call('app:backup-restore', [
                'backup' => $manifest['backup_id'],
                '--target-db' => 'mysql_restore_target',
            ]);
            $this->assertSame(0, $exit, Artisan::output());

            $tables = collect(DB::connection('mysql_restore_target')->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
                ->map(fn ($row) => array_values((array) $row)[0])
                ->all();

            $this->assertContains('users', $tables);
            $this->assertContains('roles', $tables);
            $this->assertContains('courses', $tables);
            $this->assertContains('course_enrollments', $tables);

            $restoredUser = DB::connection('mysql_restore_target')
                ->table('users')
                ->where('email', 'mysql-restore@srishiridisai.test')
                ->first();
            $this->assertNotNull($restoredUser);
            $this->assertSame($student->name, $restoredUser->name);
        } finally {
            DB::disconnect('mysql_restore_target');
            DB::statement("DROP DATABASE IF EXISTS `{$restoreDb}`");
        }
    }

    public function test_backup_failure_cleans_up_partial_artifacts_logs_error_and_notifies_admins(): void
    {
        Mail::fake();
        Http::fake();
        Log::spy();

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::Admin);

        // Mock BackupService failure mid-execution via a subclass that fails during file staging
        $failingService = new class extends BackupService
        {
            protected function stageApplicationFiles(string $filesRoot): int
            {
                throw new RuntimeException('Simulated disk error mid-backup');
            }
        };
        $this->app->instance(BackupService::class, $failingService);

        $exit = Artisan::call('app:backup-run', ['--no-prune' => true]);
        $this->assertSame(1, $exit);

        // No partial archives, manifests, or staging directories may remain
        $leftovers = array_filter(
            scandir($this->tempBackupDir) ?: [],
            fn (string $f) => ! in_array($f, ['.', '..', '.htaccess'], true)
        );
        $this->assertEmpty($leftovers);

        Log::shouldHaveReceived('error')->atLeast()->once();
        $this->assertSame(1, InAppNotification::where('type', 'admin.backup_failed')->count());
        Mail::assertSent(NotificationAlertMail::class, 1);
        Http::assertNothingSent();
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

    public function test_backup_rejects_weak_encryption_key_and_app_key_reuse(): void
    {
        $service = app(BackupService::class);

        // Short raw key (< 32 bytes)
        Config::set('backup.encryption_key', 'short-key');
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected weak raw encryption key to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('at least 32 bytes', $e->getMessage());
        }

        // Short base64 key (< 32 decoded bytes)
        Config::set('backup.encryption_key', 'base64:'.base64_encode('too-short'));
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected short base64 encryption key to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('at least 32 cryptographically random bytes', $e->getMessage());
        }

        // Malformed base64 key
        Config::set('backup.encryption_key', 'base64:not!valid!base64===');
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected malformed base64 encryption key to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('at least 32 cryptographically random bytes', $e->getMessage());
        }

        // APP_KEY reuse (identical string)
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        Config::set('app.key', $appKey);
        Config::set('backup.encryption_key', $appKey);
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected APP_KEY reuse to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('must not reuse APP_KEY', $e->getMessage());
        }

        // Equivalent APP_KEY and BACKUP_ENCRYPTION_KEY material (different strings, identical derived 32-byte key)
        $rawAppKey = 'app-key-raw-secret-material-32bytes!';
        $equivalentBackupKey = 'base64:'.base64_encode(hash('sha256', $rawAppKey, true));
        Config::set('app.key', $rawAppKey);
        Config::set('backup.encryption_key', $equivalentBackupKey);
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected equivalent APP_KEY material to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('must not reuse APP_KEY', $e->getMessage());
        }

        // Valid independent 32-byte base64 key succeeds with SSSBK2
        $validKey = 'base64:'.base64_encode(random_bytes(32));
        Config::set('backup.encryption_key', $validKey);
        $manifest = $service->run(includeDb: true, includeFiles: false, prune: false);

        $this->assertTrue($manifest['encrypted']);
        $this->assertSame('SSSBK2', $manifest['encryption_format']);
        $this->assertSame(0, Artisan::call('app:backup-verify', ['backup' => $manifest['backup_id']]));
    }

    public function test_backup_refuses_storage_path_inside_public_path_or_public_html(): void
    {
        $service = app(BackupService::class);

        $publicSubdir = public_path('backups-test-blocked');
        Config::set('backup.storage_path', $publicSubdir);
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected public_path() backup storage to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outside public_html and public/', $e->getMessage());
        }

        $publicHtmlPath = $this->tempBackupDir.DIRECTORY_SEPARATOR.'public_html'.DIRECTORY_SEPARATOR.'backups';
        Config::set('backup.storage_path', $publicHtmlPath);
        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected public_html backup storage to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outside public_html and public/', $e->getMessage());
        }

        // Canonical traversal check: even with '..' segments after non-existent dirs, resolves inside public_path()
        Config::set('backup.storage_path', public_path('nonexistent1/nonexistent2/../../backups-traversal'));
        $check = $service->checkConfiguration();
        $this->assertFalse($check['storage_outside_web_root']);
        $this->assertFalse($check['ready']);

        // Left-to-right '..' traversal into public_html from nested non-existent directory
        Config::set('backup.storage_path', $this->tempBackupDir.DIRECTORY_SEPARATOR.'public_html'.DIRECTORY_SEPARATOR.'a'.DIRECTORY_SEPARATOR.'b'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'backups');
        $publicHtmlCheck = $service->checkConfiguration();
        $this->assertFalse($publicHtmlCheck['storage_outside_web_root']);
        $this->assertFalse($publicHtmlCheck['ready']);
    }

    public function test_backup_rejects_symlinks_pointing_into_public_html_and_public_directory(): void
    {
        $service = app(BackupService::class);

        @mkdir($this->tempBackupDir, 0750, true);
        $publicHtmlTarget = $this->tempBackupDir.DIRECTORY_SEPARATOR.'public_html';
        @mkdir($publicHtmlTarget, 0750, true);

        $symlinkToPublicHtml = $this->tempBackupDir.DIRECTORY_SEPARATOR.'link_to_public_html';
        $symlinkToPublicDir = $this->tempBackupDir.DIRECTORY_SEPARATOR.'link_to_laravel_public';

        if (! @symlink($publicHtmlTarget, $symlinkToPublicHtml) || ! @symlink(public_path(), $symlinkToPublicDir)) {
            $this->markTestSkipped('Filesystem/OS permissions do not allow creating symlinks in this environment.');
        }

        // Symlink pointing into public_html (with nested non-existent directory)
        Config::set('backup.storage_path', $symlinkToPublicHtml.DIRECTORY_SEPARATOR.'nested-backups');
        $checkHtml = $service->checkConfiguration();
        $this->assertFalse($checkHtml['storage_outside_web_root']);
        $this->assertFalse($checkHtml['ready']);

        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected symlink into public_html to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outside public_html and public/', $e->getMessage());
        }

        // Symlink pointing into Laravel's public/ directory
        Config::set('backup.storage_path', $symlinkToPublicDir.DIRECTORY_SEPARATOR.'nested-backups');
        $checkPublic = $service->checkConfiguration();
        $this->assertFalse($checkPublic['storage_outside_web_root']);
        $this->assertFalse($checkPublic['ready']);

        try {
            $service->run(includeDb: true, includeFiles: false, prune: false);
            $this->fail('Expected symlink into Laravel public/ to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outside public_html and public/', $e->getMessage());
        }
    }

    public function test_backup_check_command_validates_nearest_parent_and_never_exposes_secrets(): void
    {
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $backupKey = 'base64:'.base64_encode(random_bytes(32));

        @mkdir($this->tempBackupDir, 0750, true);
        $nonExistentNested = $this->tempBackupDir.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'backups';

        Config::set('app.key', $appKey);
        Config::set('backup.encryption_key', $backupKey);
        Config::set('backup.storage_path', $nonExistentNested);

        $exit = Artisan::call('app:backup-run', ['--check' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertDirectoryDoesNotExist($nonExistentNested);
        $this->assertStringContainsString('Encryption valid: yes', $output);
        $this->assertStringContainsString('Storage outside web root: yes', $output);
        $this->assertStringContainsString('Storage writable: yes', $output);
        $this->assertStringNotContainsString($backupKey, $output);
        $this->assertStringNotContainsString($appKey, $output);

        // Production environment without key fails check
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            Config::set('backup.encryption_key', null);
            Config::set('backup.require_encryption_in_production', true);

            $failExit = Artisan::call('app:backup-run', ['--check' => true]);
            $this->assertSame(1, $failExit);
            $this->assertStringContainsString('BACKUP_ENCRYPTION_KEY is required in production', Artisan::output());
        } finally {
            $this->app['env'] = $originalEnv;
        }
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
            if (is_link($path)) {
                if (! @unlink($path)) {
                    @rmdir($path);
                }
            } elseif (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
