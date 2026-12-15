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

    public function test_verify_and_restore_reject_invalid_manifest_filenames_and_traversal_attempts(): void
    {
        $service = app(BackupService::class);
        $manifest = $service->run(includeDb: true, includeFiles: false, prune: false);
        $manifestPath = $this->tempBackupDir.DIRECTORY_SEPARATOR.$manifest['backup_id'].'.manifest.json';

        // Tamper archive_filename with path traversal
        $tampered = $manifest;
        $tampered['archive_filename'] = '../outside.tar.gz';
        file_put_contents($manifestPath, json_encode($tampered));

        try {
            $service->verify($manifest['backup_id']);
            $this->fail('Expected archive_filename traversal to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Invalid archive filename', $e->getMessage());
        }

        // Passing a manifest path outside backupDir must be rejected
        $outsideManifest = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'outside.manifest.json';
        @mkdir($this->tempRestoreDir, 0750, true);
        file_put_contents($outsideManifest, json_encode($manifest));
        try {
            $service->verify($outsideManifest);
            $this->fail('Expected outside manifest path to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outside the backup directory', $e->getMessage());
        }

        // Passing '..' in backup identifier must be rejected
        try {
            $service->verify('../backup-20261215-000000-abcd');
            $this->fail('Expected traversal in backup identifier to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Invalid backup manifest identifier', $e->getMessage());
        }
    }

    public function test_verify_and_restore_reject_empty_database_dump_and_corrupted_archives(): void
    {
        $service = app(BackupService::class);

        // Build a tar.gz containing a 0-byte database.sql
        @mkdir($this->tempBackupDir, 0750, true);
        $staging = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'empty_sql_stage';
        @mkdir($staging, 0750, true);
        file_put_contents($staging.DIRECTORY_SEPARATOR.'database.sql', '');

        $tarPath = $this->tempBackupDir.DIRECTORY_SEPARATOR.'backup-20261215-010000-empt.tar';
        $gzPath = $tarPath.'.gz';
        $phar = new \PharData($tarPath);
        $phar->buildFromDirectory($staging);
        $phar->compress(\Phar::GZ);
        unset($phar);
        @unlink($tarPath);

        $manifest = [
            'backup_id' => 'backup-20261215-010000-empt',
            'db_included' => true,
            'files_included' => false,
            'file_count' => 0,
            'encrypted' => false,
            'archive_filename' => basename($gzPath),
            'size_bytes' => filesize($gzPath),
            'sha256' => hash_file('sha256', $gzPath),
            'status' => 'verified',
        ];
        file_put_contents(
            $this->tempBackupDir.DIRECTORY_SEPARATOR.'backup-20261215-010000-empt.manifest.json',
            json_encode($manifest)
        );

        try {
            $service->verify('backup-20261215-010000-empt');
            $this->fail('Expected empty database.sql to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('empty database.sql dump', $e->getMessage());
        }

        // Corrupted archive bytes fail SHA-256 check
        file_put_contents($gzPath, 'corrupted-archive-bytes');
        try {
            $service->verify('backup-20261215-010000-empt');
            $this->fail('Expected corrupted archive checksum/size mismatch to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertTrue(
                str_contains($e->getMessage(), 'size mismatch') || str_contains($e->getMessage(), 'SHA-256'),
                'Unexpected error: '.$e->getMessage()
            );
        }
    }

    public function test_extract_rejects_malicious_tar_paths_symlinks_and_hardlinks(): void
    {
        $service = app(BackupService::class);
        $extractMethod = new \ReflectionMethod($service, 'extractPharArchive');
        $extractMethod->setAccessible(true);

        @mkdir($this->tempBackupDir, 0750, true);
        @mkdir($this->tempRestoreDir, 0750, true);

        $entries = [
            '../evil.txt' => '0',
            '..\\evil_win.txt' => '0',
            'files/../../escape.txt' => '0',
            '/etc/passwd' => '0',
            '\\\\server\\share\\evil.txt' => '0',
            'C:\\Windows\\win.ini' => '0',
            'files/symlink-entry' => '2',
            'files/hardlink-entry' => '1',
            'PaxHeader/meta' => 'x',
            'LongLink/meta' => 'L',
        ];

        foreach ($entries as $entryName => $typeFlag) {
            $tarPath = $this->tempBackupDir.DIRECTORY_SEPARATOR.'malicious_'.md5($entryName.$typeFlag).'.tar';
            $gzPath = $tarPath.'.gz';

            // Craft minimal valid 512-byte ustar tar header + 1024-byte EOF blocks
            $header = $this->buildTestTarHeader($entryName, $typeFlag, ($typeFlag === '1' || $typeFlag === '2') ? '/etc/passwd' : '');

            file_put_contents($tarPath, $header.str_repeat("\0", 1024));
            $gzHandle = gzopen($gzPath, 'wb9');
            gzwrite($gzHandle, (string) file_get_contents($tarPath));
            gzclose($gzHandle);
            @unlink($tarPath);

            $dest = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'extract_'.md5($entryName.$typeFlag);
            @mkdir($dest, 0750, true);

            try {
                $extractMethod->invoke($service, $gzPath, $dest);
                $this->fail("Expected malicious tar entry [{$entryName}] (type {$typeFlag}) to be rejected.");
            } catch (RuntimeException $e) {
                $this->assertTrue(
                    str_contains($e->getMessage(), 'traversal')
                    || str_contains($e->getMessage(), 'Unsafe')
                    || str_contains($e->getMessage(), 'Unsupported'),
                    'Unexpected error: '.$e->getMessage()
                );
            } finally {
                @unlink($gzPath);
            }
        }

        // Invalid tar header checksum must be rejected
        $badChecksumHeader = $this->buildTestTarHeader('files/badsum.txt', '0');
        $badChecksumHeader = substr_replace($badChecksumHeader, '000000 ', 148, 7);
        $badChecksumGz = $this->tempBackupDir.DIRECTORY_SEPARATOR.'bad_checksum.tar.gz';
        $gzHandle = gzopen($badChecksumGz, 'wb9');
        gzwrite($gzHandle, $badChecksumHeader.str_repeat("\0", 1024));
        gzclose($gzHandle);

        $badDest = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'extract_badsum';
        @mkdir($badDest, 0750, true);
        try {
            $extractMethod->invoke($service, $badChecksumGz, $badDest);
            $this->fail('Expected invalid tar header checksum to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('checksum', $e->getMessage());
        } finally {
            @unlink($badChecksumGz);
        }

        // Truncated tar entry payload (claims 1024 bytes, has 0) must be rejected
        $truncHeader = $this->buildTestTarHeader('files/truncated.txt', '0', '', 1024);
        $truncGz = $this->tempBackupDir.DIRECTORY_SEPARATOR.'truncated_payload.tar.gz';
        $gzHandle = gzopen($truncGz, 'wb9');
        gzwrite($gzHandle, $truncHeader);
        gzclose($gzHandle);

        $truncDest = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'extract_trunc';
        @mkdir($truncDest, 0750, true);
        try {
            $extractMethod->invoke($service, $truncGz, $truncDest);
            $this->fail('Expected truncated tar payload to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('truncated', $e->getMessage());
        } finally {
            @unlink($truncGz);
        }
    }

    private function buildTestTarHeader(string $entryName, string $typeFlag, string $linkTarget = '', int $size = 0): string
    {
        $header = str_repeat("\0", 512);
        $header = substr_replace($header, str_pad($entryName, 100, "\0"), 0, 100);
        $header = substr_replace($header, str_pad('0000644', 7, '0', STR_PAD_LEFT)."\0", 100, 8);
        $header = substr_replace($header, str_pad('0000000', 7, '0', STR_PAD_LEFT)."\0", 108, 8);
        $header = substr_replace($header, str_pad('0000000', 7, '0', STR_PAD_LEFT)."\0", 116, 8);
        $header = substr_replace($header, str_pad(decoct($size), 11, '0', STR_PAD_LEFT)."\0", 124, 12);
        $header = substr_replace($header, str_pad(decoct(time()), 11, '0', STR_PAD_LEFT)."\0", 136, 12);
        $header = substr_replace($header, '        ', 148, 8);
        $header = substr_replace($header, $typeFlag, 156, 1);
        if ($linkTarget !== '') {
            $header = substr_replace($header, str_pad($linkTarget, 100, "\0"), 157, 100);
        }
        $header = substr_replace($header, "ustar\0", 257, 6);
        $header = substr_replace($header, '00', 263, 2);

        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($header[$i]);
        }

        return substr_replace($header, str_pad(decoct($sum), 6, '0', STR_PAD_LEFT)."\0 ", 148, 8);
    }

    public function test_sqlite_backup_exports_views_and_restore_rolls_back_on_partial_sql_failure(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite transactional rollback test applies to SQLite driver.');
        }

        DB::statement('CREATE VIEW active_users_view AS SELECT id, email FROM users');
        $user = User::factory()->create(['email' => 'view-backup@srishiridisai.test']);

        $service = app(BackupService::class);
        $manifest = $service->run(includeDb: true, includeFiles: false, prune: false);

        // Restore into isolated SQLite DB and confirm view + data are restored
        @mkdir($this->tempRestoreDir, 0750, true);
        $restoreDb = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'view_restore.sqlite';
        touch($restoreDb);

        Config::set('database.connections.restore_view_target', [
            'driver' => 'sqlite',
            'database' => $restoreDb,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('restore_view_target');

        $result = $service->restore($manifest['backup_id'], 'restore_view_target', null);
        $this->assertGreaterThan(0, $result['restored_statements']);
        $viewRows = DB::connection('restore_view_target')->select('SELECT email FROM active_users_view WHERE id = ?', [$user->id]);
        $this->assertCount(1, $viewRows);
        $this->assertSame('view-backup@srishiridisai.test', $viewRows[0]->email);
        DB::disconnect('restore_view_target');

        // Partial SQL failure test: importSqlFile rolls back completely on statement error
        $rollbackDb = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'rollback_target.sqlite';
        touch($rollbackDb);
        Config::set('database.connections.restore_rollback_target', [
            'driver' => 'sqlite',
            'database' => $rollbackDb,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('restore_rollback_target');

        $badSqlPath = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'bad_midway.sql';
        file_put_contents($badSqlPath, "CREATE TABLE partial_check (id INTEGER PRIMARY KEY);\nINSERT INTO partial_check (id) VALUES (1);\nINSERT INTO nonexistent_table (id) VALUES (99);\n");

        $importMethod = new \ReflectionMethod($service, 'importSqlFile');
        $importMethod->setAccessible(true);

        try {
            $importMethod->invoke($service, $badSqlPath, 'restore_rollback_target');
            $this->fail('Expected SQL import failure on invalid statement.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SQL restore failed at statement #3', $e->getMessage());
        }

        $tables = DB::connection('restore_rollback_target')->select("SELECT name FROM sqlite_master WHERE type='table' AND name='partial_check'");
        $this->assertCount(0, $tables, 'Expected transactional rollback to leave zero partial tables.');
        DB::disconnect('restore_rollback_target');
    }

    public function test_failed_copy_during_restore_preserves_overwritten_preexisting_files_and_cleans_new_files(): void
    {
        $srcDir = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'src';
        $destDir = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'dest';
        @mkdir($srcDir.DIRECTORY_SEPARATOR.'02_deep'.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'sub', 0750, true);
        @mkdir($destDir, 0750, true);

        file_put_contents($srcDir.DIRECTORY_SEPARATOR.'01_existing.txt', 'overwritten-content');
        file_put_contents($srcDir.DIRECTORY_SEPARATOR.'02_deep'.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'sub'.DIRECTORY_SEPARATOR.'new_file.txt', 'brand-new');
        file_put_contents($srcDir.DIRECTORY_SEPARATOR.'03_fail_trigger.txt', 'trigger-failure');

        $destExisting = $destDir.DIRECTORY_SEPARATOR.'01_existing.txt';
        $destNew = $destDir.DIRECTORY_SEPARATOR.'02_deep'.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'sub'.DIRECTORY_SEPARATOR.'new_file.txt';
        file_put_contents($destExisting, 'original-content');
        $origMtime = time() - 3600;
        @chmod($destExisting, 0640);
        @touch($destExisting, $origMtime);
        clearstatcache(true, $destExisting);
        $expectedPerms = fileperms($destExisting) & 0777;

        // copyDirectory() sorts entries lexicographically, guaranteeing exact sequence:
        // 1. 01_existing.txt overwritten, 2. 02_deep/.../new_file.txt created, 3. 03_fail_trigger.txt fails.
        $service = new class($destExisting, $destNew) extends BackupService
        {
            public bool $failRollbackCopy = false;

            public bool $existingOverwrittenBeforeFail = false;

            public bool $newFileCreatedBeforeFail = false;

            public function __construct(
                private readonly string $destExistingPath,
                private readonly string $destNewPath,
            ) {}

            protected function performFileCopy(string $source, string $destination): bool
            {
                if ($this->failRollbackCopy && str_ends_with($source, '.bak')) {
                    return false;
                }

                if (basename($source) === '03_fail_trigger.txt') {
                    $this->existingOverwrittenBeforeFail = is_file($this->destExistingPath)
                        && file_get_contents($this->destExistingPath) === 'overwritten-content';
                    $this->newFileCreatedBeforeFail = is_file($this->destNewPath);

                    return false;
                }

                return parent::performFileCopy($source, $destination);
            }
        };

        $copyMethod = new \ReflectionMethod(BackupService::class, 'copyDirectory');
        $copyMethod->setAccessible(true);

        try {
            $copyMethod->invoke($service, $srcDir, $destDir);
            $this->fail('Expected copyDirectory failure on 03_fail_trigger.txt.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Failed copying restored file', $e->getMessage());
        }

        // Confirm the overwrite and new file creation actually happened before failure
        $this->assertTrue($service->existingOverwrittenBeforeFail, 'Expected 01_existing.txt to be overwritten before failure.');
        $this->assertTrue($service->newFileCreatedBeforeFail, 'Expected new_file.txt to be created before failure.');

        // Pre-existing file MUST NOT be deleted and MUST retain its original content and metadata
        $this->assertFileExists($destExisting);
        $this->assertSame('original-content', file_get_contents($destExisting));
        clearstatcache(true, $destExisting);
        $this->assertSame($origMtime, filemtime($destExisting));
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame($expectedPerms, fileperms($destExisting) & 0777);
        }

        // Newly created file and ALL recursively created parent directories MUST be rolled back
        $this->assertFileDoesNotExist($destNew);
        $this->assertDirectoryDoesNotExist($destDir.DIRECTORY_SEPARATOR.'02_deep'.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'sub');
        $this->assertDirectoryDoesNotExist($destDir.DIRECTORY_SEPARATOR.'02_deep'.DIRECTORY_SEPARATOR.'nested');
        $this->assertDirectoryDoesNotExist($destDir.DIRECTORY_SEPARATOR.'02_deep');

        // Rollback failure must be surfaced explicitly rather than silently swallowed
        $service->failRollbackCopy = true;
        try {
            $copyMethod->invoke($service, $srcDir, $destDir);
            $this->fail('Expected copyDirectory failure with rollback error.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Rollback incomplete', $e->getMessage());
        }
    }

    public function test_restore_rejects_symlinked_destination_directory_and_destination_file(): void
    {
        $service = app(BackupService::class);
        $copyMethod = new \ReflectionMethod($service, 'copyDirectory');
        $copyMethod->setAccessible(true);

        $srcDir = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'sym_src';
        $realOutside = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'outside_target';
        $symDestDir = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'sym_dest_dir';
        $normalDestDir = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'normal_dest';
        @mkdir($srcDir, 0750, true);
        @mkdir($realOutside, 0750, true);
        @mkdir($normalDestDir, 0750, true);
        file_put_contents($srcDir.DIRECTORY_SEPARATOR.'payload.txt', 'data');
        file_put_contents($realOutside.DIRECTORY_SEPARATOR.'secret.txt', 'keep');

        if (! @symlink($realOutside, $symDestDir)) {
            $this->markTestSkipped('Filesystem/OS permissions do not allow creating symlinks in this environment.');
        }

        try {
            $copyMethod->invoke($service, $srcDir, $symDestDir);
            $this->fail('Expected symlinked destination directory to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('symlinked', $e->getMessage());
        }

        $symDestFile = $normalDestDir.DIRECTORY_SEPARATOR.'payload.txt';
        if (! @symlink($realOutside.DIRECTORY_SEPARATOR.'secret.txt', $symDestFile)) {
            $this->markTestSkipped('Filesystem/OS permissions do not allow creating file symlinks in this environment.');
        }

        try {
            $copyMethod->invoke($service, $srcDir, $normalDestDir);
            $this->fail('Expected symlinked destination file to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('symlinked', $e->getMessage());
        }
        $this->assertSame('keep', file_get_contents($realOutside.DIRECTORY_SEPARATOR.'secret.txt'));
    }

    public function test_mysql_pdo_backup_lifecycle_handles_snapshot_query_rollback_and_commit_failures(): void
    {
        $service = app(BackupService::class);
        $dumpMethod = new \ReflectionMethod($service, 'dumpMysqlViaPdo');
        $dumpMethod->setAccessible(true);

        @mkdir($this->tempRestoreDir, 0750, true);

        // 1. Failure to start consistent snapshot
        $snapshotFailPdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if (str_contains($statement, 'CONSISTENT SNAPSHOT')) {
                    throw new \PDOException('Consistent snapshot not supported');
                }

                return 0;
            }
        };

        try {
            $dumpMethod->invoke($service, $snapshotFailPdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'snap_fail.sql');
            $this->fail('Expected dumpMysqlViaPdo to abort when consistent snapshot fails.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('consistent MySQL snapshot', $e->getMessage());
        }

        // 2. Query failure after snapshot start executes ROLLBACK and surfaces original exception
        $queryFailPdo = new class extends \PDO
        {
            public bool $rolledBack = false;

            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if ($statement === 'ROLLBACK') {
                    $this->rolledBack = true;
                }

                return 0;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                throw new \PDOException('Simulated SHOW FULL TABLES failure');
            }
        };

        try {
            $dumpMethod->invoke($service, $queryFailPdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'query_fail.sql');
            $this->fail('Expected dumpMysqlViaPdo to throw on query failure.');
        } catch (\PDOException $e) {
            $this->assertTrue($queryFailPdo->rolledBack);
            $this->assertStringContainsString('Simulated SHOW FULL TABLES failure', $e->getMessage());
        }

        // 3. Rollback failure after query failure surfaces both original and rollback errors
        $rollbackFailPdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if ($statement === 'ROLLBACK') {
                    throw new \PDOException('Connection lost during ROLLBACK');
                }

                return 0;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                throw new \PDOException('Original query failure');
            }
        };

        try {
            $dumpMethod->invoke($service, $rollbackFailPdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'rb_fail.sql');
            $this->fail('Expected rollback failure to be surfaced.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Original query failure', $e->getMessage());
            $this->assertStringContainsString('MySQL ROLLBACK failed', $e->getMessage());
        }

        // 4. COMMIT failure after dump completes fails the backup explicitly
        $commitFailPdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if ($statement === 'COMMIT') {
                    throw new \PDOException('COMMIT failed on server');
                }

                return 0;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                return new class extends \PDOStatement
                {
                    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [];
                    }
                };
            }
        };

        try {
            $dumpMethod->invoke($service, $commitFailPdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'commit_fail.sql');
            $this->fail('Expected COMMIT failure to fail the backup.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('COMMIT failed on server', $e->getMessage());
        }

        // 5. Silent PDO mode: exec() returning false on START TRANSACTION must fail
        $snapshotFalsePdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if (str_contains($statement, 'CONSISTENT SNAPSHOT')) {
                    return false;
                }

                return 0;
            }
        };

        try {
            $dumpMethod->invoke($service, $snapshotFalsePdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'snap_false.sql');
            $this->fail('Expected exec() returning false on consistent snapshot to fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('consistent MySQL snapshot', $e->getMessage());
        }

        // 6. Silent PDO mode: exec('ROLLBACK') returning false must be surfaced
        $rollbackFalsePdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if ($statement === 'ROLLBACK') {
                    return false;
                }

                return 0;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                throw new \PDOException('Query error before false rollback');
            }
        };

        try {
            $dumpMethod->invoke($service, $rollbackFalsePdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'rb_false.sql');
            $this->fail('Expected exec(ROLLBACK) returning false to be surfaced.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Query error before false rollback', $e->getMessage());
            $this->assertStringContainsString('ROLLBACK returned false', $e->getMessage());
        }

        // 7. Silent PDO mode: exec('COMMIT') returning false must fail the backup
        $commitFalsePdo = new class extends \PDO
        {
            public function __construct() {}

            public function exec(string $statement): int|false
            {
                if ($statement === 'COMMIT') {
                    return false;
                }

                return 0;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                return new class extends \PDOStatement
                {
                    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [];
                    }
                };
            }
        };

        try {
            $dumpMethod->invoke($service, $commitFalsePdo, $this->tempRestoreDir.DIRECTORY_SEPARATOR.'commit_false.sql');
            $this->fail('Expected exec(COMMIT) returning false to fail the backup.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('COMMIT returned false', $e->getMessage());
        }
    }

    public function test_sql_parser_handles_mysqldump_delimiters_triggers_routines_and_comments(): void
    {
        $service = app(BackupService::class);
        $splitMethod = new \ReflectionMethod($service, 'splitSqlStatements');
        $splitMethod->setAccessible(true);

        $mysqldumpSql = <<<'SQL'
-- MySQL dump header with DELIMITER ; and END IF inside comment
# Hash comment with ; semicolon and BEGIN END
/* Standard block comment; END; IF; DELIMITER ;; ignored */
/*!40101 SET NAMES utf8mb4 */;
INSERT INTO `logs` VALUES (1, 'contains; semicolon and ;; double');
DELIMITER ;;
CREATE TRIGGER `audit_trg` AFTER INSERT ON `logs` FOR EACH ROW
BEGIN
    IF NEW.id > 0 THEN
        INSERT INTO `audit` VALUES (NEW.id, 'semi;colon');
    ELSEIF NEW.id = 0 THEN
        INSERT INTO `audit` VALUES (0, 'zero');
    ELSE
        INSERT INTO `audit` VALUES (-1, 'neg');
    END IF;
END ;;
CREATE PROCEDURE `sp_complex`(IN max_iter INT)
BEGIN
    DECLARE v_i INT DEFAULT 0;
    BEGIN
        DECLARE v_inner INT DEFAULT 1;
        IF v_inner = 1 THEN
            WHILE v_i < max_iter DO
                SET v_i = v_i + 1;
                CASE v_i
                    WHEN 1 THEN INSERT INTO `audit` VALUES (1, 'one;');
                    ELSE INSERT INTO `audit` VALUES (v_i, 'other');
                END CASE;
            END WHILE;
        END IF;
    END;
    my_loop: LOOP
        IF v_i <= 0 THEN
            LEAVE my_loop;
        END IF;
        SET v_i = v_i - 1;
    END LOOP;
    SELECT 'done;;';
END ;;
DELIMITER ;
CREATE TABLE `after_delim` (`id` INT);
SQL;

        $statements = $splitMethod->invoke($service, $mysqldumpSql);
        $this->assertCount(5, $statements);
        $this->assertStringContainsString('/*!40101 SET NAMES utf8mb4 */', $statements[0]);
        $this->assertStringContainsString("'contains; semicolon and ;; double'", $statements[1]);
        $this->assertStringContainsString('CREATE TRIGGER `audit_trg`', $statements[2]);
        $this->assertStringContainsString('END IF;', $statements[2]);
        $this->assertStringContainsString('CREATE PROCEDURE `sp_complex`(IN max_iter INT)', $statements[3]);
        $this->assertStringContainsString('END WHILE;', $statements[3]);
        $this->assertStringContainsString('END LOOP;', $statements[3]);
        $this->assertSame('CREATE TABLE `after_delim` (`id` INT)', $statements[4]);

        // Also verify SQLite trigger round-trip with BEGIN ...; END;
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE TABLE trigger_audit_log (msg TEXT)');
            DB::statement('CREATE TRIGGER users_insert_audit AFTER INSERT ON users BEGIN INSERT INTO trigger_audit_log (msg) VALUES (NEW.email); END');
            $u = User::factory()->create(['email' => 'trg-test@srishiridisai.test']);

            $manifest = $service->run(includeDb: true, includeFiles: false, prune: false);
            $restoreDb = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'trg_restore.sqlite';
            @mkdir($this->tempRestoreDir, 0750, true);
            touch($restoreDb);

            Config::set('database.connections.restore_trg_target', [
                'driver' => 'sqlite',
                'database' => $restoreDb,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
            DB::purge('restore_trg_target');

            $service->restore($manifest['backup_id'], 'restore_trg_target', null);
            $auditRows = DB::connection('restore_trg_target')->select('SELECT msg FROM trigger_audit_log WHERE msg = ?', [$u->email]);
            $this->assertCount(1, $auditRows);
            DB::disconnect('restore_trg_target');
        }
    }

    public function test_gzip_decompression_rejects_truncated_and_crc_corrupted_streams(): void
    {
        $service = app(BackupService::class);
        $decompressMethod = new \ReflectionMethod($service, 'decompressGzipFile');
        $decompressMethod->setAccessible(true);

        @mkdir($this->tempRestoreDir, 0750, true);
        $validGz = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'valid.tar.gz';
        $payload = str_repeat('SriShiridiSaiBackupPayload-1234567890', 50);
        $gzHandle = gzopen($validGz, 'wb9');
        gzwrite($gzHandle, $payload);
        gzclose($gzHandle);

        $rawGz = (string) file_get_contents($validGz);

        // 1. Truncated gzip stream (missing trailer/CRC)
        $truncGz = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'trunc.tar.gz';
        file_put_contents($truncGz, substr($rawGz, 0, strlen($rawGz) - 10));
        $outTrunc = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'out_trunc.tar';

        try {
            $decompressMethod->invoke($service, $truncGz, $outTrunc);
            $this->fail('Expected truncated gzip stream to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Truncated or incomplete gzip', $e->getMessage());
            $this->assertFileDoesNotExist($outTrunc);
        }

        // 2. CRC-corrupted gzip stream (flip bit in CRC32 trailer)
        $crcGz = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'crc_bad.tar.gz';
        $corrupted = $rawGz;
        $corrupted[strlen($corrupted) - 6] = chr(ord($corrupted[strlen($corrupted) - 6]) ^ 0xFF);
        file_put_contents($crcGz, $corrupted);
        $outCrc = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'out_crc.tar';

        try {
            $decompressMethod->invoke($service, $crcGz, $outCrc);
            $this->fail('Expected CRC-corrupted gzip stream to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Corrupted gzip archive', $e->getMessage());
            $this->assertFileDoesNotExist($outCrc);
        }

        // 3. Trailing bytes appended in the same input chunk after ZLIB_STREAM_END
        $trailingGz = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'trailing_same_chunk.tar.gz';
        file_put_contents($trailingGz, $rawGz.'TRAILING_BYTES_IN_SAME_CHUNK');
        $outTrailing = $this->tempRestoreDir.DIRECTORY_SEPARATOR.'out_trailing.tar';

        try {
            $decompressMethod->invoke($service, $trailingGz, $outTrailing);
            $this->fail('Expected trailing bytes after gzip stream end to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('unexpected trailing data', $e->getMessage());
            $this->assertFileDoesNotExist($outTrailing);
        }
    }

    public function test_write_checked_handles_partial_writes_and_throws_on_zero_or_failed_write(): void
    {
        $service = app(BackupService::class);
        $writeMethod = new \ReflectionMethod($service, 'writeChecked');
        $writeMethod->setAccessible(true);

        if (in_array('sssbkshort', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('sssbkshort');
        }

        stream_wrapper_register('sssbkshort', ShortWriteTestStream::class);
        try {
            ShortWriteTestStream::$buffer = '';
            ShortWriteTestStream::$failNext = false;
            $handle = fopen('sssbkshort://test', 'wb');
            $payload = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ-0123456789';
            $writeMethod->invoke($service, $handle, $payload);
            fclose($handle);
            $this->assertSame($payload, ShortWriteTestStream::$buffer);

            ShortWriteTestStream::$failNext = true;
            $failHandle = fopen('sssbkshort://fail', 'wb');
            try {
                $writeMethod->invoke($service, $failHandle, 'should-fail');
                $this->fail('Expected writeChecked to throw when fwrite returns 0.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Failed writing backup data', $e->getMessage());
            } finally {
                fclose($failHandle);
            }
        } finally {
            stream_wrapper_unregister('sssbkshort');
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

class ShortWriteTestStream
{
    public static string $buffer = '';

    public static bool $failNext = false;

    public mixed $context = null;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        if (self::$failNext) {
            return 0;
        }

        $chunk = substr($data, 0, 3);
        self::$buffer .= $chunk;

        return strlen($chunk);
    }

    public function stream_close(): void {}
}
