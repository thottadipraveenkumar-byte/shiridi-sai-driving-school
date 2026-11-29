# Backup & Recovery Runbook (M10.4)

## 1. Scope: What Is Backed Up vs Excluded
### Included
- **MySQL/MariaDB Database:** Full logical SQL dump (`SET NAMES utf8mb4`, `DROP TABLE`, `CREATE TABLE`, `INSERT` rows) via `mysqldump --single-transaction --routines --triggers` (with `--defaults-extra-file` `0600` so credentials never appear on the CLI) or automatic pure-PHP PDO fallback when `mysqldump`/`proc_open` is unavailable on shared hosting.
- **Persistent Application Files:** `storage/app/private/` (issued PDFs, certificates, invoices, receipts, student documents) and `storage/app/public/`.

### Excluded (Reproducible or Sensitive)
- `vendor/`, `node_modules/`, `public/build/` (reproducible via Composer/NPM)
- `storage/logs/`, `storage/framework/`, `storage/app/backups/`
- `.env` (secrets must be stored separately in an encrypted password manager / vault, never inside general backup archives).

## 2. Storage Security & Encryption
- Local backup archives are stored in `storage/app/backups/` (outside `public_html` / `public/`), protected by `.htaccess` (`Require all denied` / `Deny from all`) and `.gitignore`.
- Set `BACKUP_ENCRYPTION_KEY` in `.env` (32+ random characters or `base64:...`) to enable **AES-256-GCM** authenticated encryption (`*.tar.gz.enc`).
- **Off-Host Requirement:** Sync `storage/app/backups/` (`.tar.gz.enc` + `.manifest.json`) to an external encrypted target (e.g. Google Drive / Backblaze B2 / S3 / R2 / office SFTP pull). Hostinger-local backups alone do not protect against account-level or hardware loss.

## 3. Retention Policy (GFS)
Configurable in `config/backup.php` / `.env`:
- **Daily:** Keep all backups for `14` days (`BACKUP_RETENTION_DAILY=14`).
- **Weekly:** Keep 1 backup per ISO week for `8` weeks (`BACKUP_RETENTION_WEEKLY=8`).
- **Monthly:** Keep 1 backup per calendar month for `12` months (`BACKUP_RETENTION_MONTHLY=12`).
- Pruning is strictly scoped to `backup-YYYYMMDD-HHMMSS-xxxx.{tar.gz,tar.gz.enc,manifest.json}` inside `BACKUP_STORAGE_PATH`.

## 4. Commands
- **Create & verify backup:** `php artisan app:backup-run`
- **Verify latest or specific backup:** `php artisan app:backup-verify [backup-id]`
- **Restore to isolated target:** `php artisan app:backup-restore <backup-id> --target-db=<conn> --target-dir=<path>`
- **Scheduled:** `app:backup-run` is registered daily at `03:00` `Asia/Kolkata` via `php artisan schedule:run`.

## 5. Recovery Procedures
### Prerequisites
- PHP 8.3 (`pdo_mysql`, `mbstring`, `openssl`, `Phar`, `zlib`), MySQL 8.x/MariaDB, valid `APP_KEY` and `BACKUP_ENCRYPTION_KEY` (if encrypted) from your offline secret vault.

### Recovery Order (Full Disaster / Failed Deployment / Corruption)
1. **Restore Code & Config:** Deploy clean application release from Git, run `composer install --no-dev --optimize-autoloader`, restore `.env` from your secure vault (preserving `APP_KEY`), and ensure `storage/` and `bootstrap/cache/` are writable (`0750`/`0775`).
2. **Fetch Off-Host Backup:** Download the target `backup-*.tar.gz[.enc]` and `backup-*.manifest.json` into `storage/app/backups/`.
3. **Verify Integrity First:** Run `php artisan app:backup-verify <backup-id>` to confirm SHA-256 checksum, decryption tag, and `database.sql` integrity.
4. **Restore into Staging / Clean Database & Files:**
   `php artisan app:backup-restore <backup-id> --target-db=mysql --target-dir=/path/to/app --force`
   *(Always test against a temporary database first when recovering from corruption or accidental deletion.)*
5. **Post-Recovery Verification:** Run `php artisan migrate:status`, `php artisan config:cache`, verify sample enrollments, invoices, receipts, and private PDF downloads, and review `storage/logs/laravel.log`.
