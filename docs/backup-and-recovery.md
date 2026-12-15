# Backup & Recovery Runbook (M10.4 / M10.4-R1)

## 1. Scope: What Is Backed Up vs Excluded
### Included
- **MySQL/MariaDB Database:** Full logical SQL dump (`SET NAMES utf8mb4`, `DROP TABLE`, `CREATE TABLE`, `INSERT` rows) via `mysqldump --single-transaction --routines --triggers --events` (exports tables, views, triggers, stored routines, and events; uses `--defaults-extra-file` `0600` so credentials never appear on the CLI). When `mysqldump`/`proc_open` is unavailable on shared hosting, `BackupService` falls back to a pure-PHP PDO dumper which requires `REPEATABLE READ` + `START TRANSACTION WITH CONSISTENT SNAPSHOT` (failing closed if a consistent snapshot cannot be established) and exports **base tables and views only** (PDO fallback does not export triggers, stored routines, or events). Missing or non-executable `BACKUP_MYSQLDUMP_PATH` logs a warning before falling back to PDO.
- **Persistent Application Files:** `storage/app/private/` (issued PDFs, certificates, invoices, receipts, student documents) and `storage/app/public/`. Symlinks inside included directories are rejected rather than silently followed.

### Excluded (Reproducible or Sensitive)
- `vendor/`, `node_modules/`, `public/build/` (reproducible via Composer/NPM)
- `storage/logs/`, `storage/framework/`, `storage/app/backups/`
- `.env` (secrets must be stored separately in an encrypted password manager / vault, never inside general backup archives).

## 2. Storage Security & Mandatory Production Encryption
- Local backup archives must be stored outside `public_html` and `public/` (configure `BACKUP_STORAGE_PATH` outside `public_html` on shared hosting, e.g. `/home/<account>/backups/srishiridisai`). `BackupService` enforces canonical path and symlink checks to reject any storage path inside `public/` or `public_html`. Any `.htaccess` (`Require all denied` / `Deny from all`) inside the backup directory is defense-in-depth only, not primary protection.
- **Mandatory in Production:** `BACKUP_REQUIRE_ENCRYPTION_IN_PRODUCTION=true` (default). In `APP_ENV=production`, `app:backup-run` **refuses to run** if `BACKUP_ENCRYPTION_KEY` is unset (only bypassable via an explicit CLI `--allow-unencrypted` flag, which logs a warning).
- **Key Strength & Independence:** `BACKUP_ENCRYPTION_KEY` must provide **at least 32 cryptographically random bytes** (prefer `base64:...`, generated via `php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"`) and **must never reuse `APP_KEY`**. Weak keys, malformed Base64 values, and `APP_KEY` reuse are rejected. Note that automated length validation cannot prove randomness or entropy; keys must always be generated with a cryptographically secure random generator (`random_bytes` or `openssl rand`).
- **Configuration Readiness Check:** Run `php artisan app:backup-run --check` to verify key strength, key independence, outside-web-root storage, and directory/parent writability without creating a backup or exposing secrets.
- **Encryption Format (`SSSBK2`):** Streamed **XChaCha20-Poly1305** (`ext-sodium` `sodium_crypto_secretstream_xchacha20poly1305_*`) in 64 KB chunks (`*.tar.gz.enc`), authenticating every chunk and the final stream marker (`TAG_FINAL`) with constant O(1) memory (~64 KB) for large archives on Hostinger shared hosting.
- **Backward Compatibility (`SSSBK1`):** Legacy M10.4 AES-256-GCM archives (`SSSBK1`) remain readable by `app:backup-verify` and `app:backup-restore`.
- **Key Independence, Preservation & Rotation:**
  - `BACKUP_ENCRYPTION_KEY` (32+ random characters or `base64:...`) **must be kept independent of `APP_KEY`** and preserved in an **offline encrypted password manager / vault outside the Hostinger account**. Losing `BACKUP_ENCRYPTION_KEY` renders encrypted archives permanently unrecoverable.
  - **Key Rotation:** Before rotating `BACKUP_ENCRYPTION_KEY`, archive the old key labeled with its active date range in your offline vault so older backups can still be verified/restored by temporarily supplying the matching key.
- **Off-Host Requirement:** Sync `storage/app/backups/` (`.tar.gz.enc` + `.manifest.json`) to an external encrypted target (e.g. Google Drive / Backblaze B2 / S3 / R2 / office SFTP pull).

## 3. Retention Policy (GFS)
Configurable in `config/backup.php` / `.env`:
- **Daily:** Keep all backups for `14` days (`BACKUP_RETENTION_DAILY=14`).
- **Weekly:** Keep 1 backup per ISO week for `8` weeks (`BACKUP_RETENTION_WEEKLY=8`).
- **Monthly:** Keep 1 backup per calendar month for `12` months (`BACKUP_RETENTION_MONTHLY=12`).
- Pruning is strictly scoped to `backup-YYYYMMDD-HHMMSS-xxxx.{tar.gz,tar.gz.enc,manifest.json}` inside `BACKUP_STORAGE_PATH`.

## 4. Commands & Restore Safeguards
- **Create & verify backup:** `php artisan app:backup-run`
- **Verify latest or specific backup:** `php artisan app:backup-verify [backup-id]`
- **Restore to isolated target:** `php artisan app:backup-restore <backup-id> --target-db=<conn> --target-dir=<path>`
- **Restore Safeguards (`app:backup-restore`):**
  1. Validates manifest paths, strict archive basenames (no traversal/symlinks), SHA-256 checksum, decryption tag, and tar archive headers/entries (rejecting path traversal, absolute paths, symlinks, and hardlinks) **before** any database/file mutation.
  2. Checks every file write, directory creation, and copy operation; rolls back SQLite SQL imports transactionally on statement failure and cleans up newly copied restore files on mid-restore copy failure.
  3. Aborts if `--target-db` already contains tables unless `--overwrite-existing` is explicitly passed.
  4. Requires `--force` (or interactive confirmation) whenever `APP_ENV=production`, `--target-db` matches the configured default connection, or `--target-dir` overlaps the live application directory.
- **Scheduled:** `app:backup-run` is registered daily at `03:00` `Asia/Kolkata` via `php artisan schedule:run`.

## 5. Recovery Procedures (DB, Files, Deployment, Corruption, Off-Site)
### Prerequisites
- PHP 8.3 (`pdo_mysql`, `mbstring`, `sodium`, `openssl`, `Phar`, `zlib`), MySQL 8.x/MariaDB, valid `APP_KEY` and `BACKUP_ENCRYPTION_KEY` from your offline secret vault.

### Recovery Order
1. **Restore Code & Config:** Deploy clean application release from Git, run `composer install --no-dev --optimize-autoloader`, restore `.env` from your secure vault (preserving `APP_KEY` and `BACKUP_ENCRYPTION_KEY`), and ensure `storage/` and `bootstrap/cache/` are writable (`0750`/`0775`).
2. **Fetch Off-Host Backup:** Download `backup-*.tar.gz.enc` and `backup-*.manifest.json` into `storage/app/backups/`.
3. **Verify Integrity First:** Run `php artisan app:backup-verify <backup-id>`.
4. **Restore into Clean / Isolated Database First:**
   `php artisan app:backup-restore <backup-id> --target-db=mysql_staging --target-dir=/tmp/restore_check`
   *(If restoring directly over an existing database after explicit confirmation, pass `--overwrite-existing --force`.)*
5. **Post-Recovery Verification:** Run `php artisan migrate:status`, `php artisan config:cache`, verify sample enrollments, invoices, receipts, and private PDF downloads, and review `storage/logs/laravel.log`.

## 6. Shared-Hosting Constraints
- Pure-PHP PDO MySQL dump and `PharData` + `sodium_crypto_secretstream` streaming work without `ext-zip`, `gpg`, Redis, Supervisor, or root access.
- If `mysqldump` is unavailable and the database grows large, monitor PHP CLI `max_execution_time` and set `BACKUP_MYSQLDUMP_PATH` if the host provides `mysqldump`.
