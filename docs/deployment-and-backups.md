# Deployment, Hosting Validation & Backup Strategy

Target production environment: **Hostinger hPanel Web Hosting** (shared hosting + Hostinger MySQL/MariaDB database service).

---

## 1. Pre-Deployment Hostinger hPanel Verification Checklist

Before deploying to production, verify these items in the Hostinger hPanel dashboard:

1. **PHP Version & Extensions:** Set PHP to **8.3** (or 8.2 minimum) under *Advanced → PHP Configuration*. Confirm `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip` are enabled.
2. **Database:** Create MySQL/MariaDB database and user in *Databases → Management*; note the exact DB engine/version and `utf8mb4` collation support.
3. **Directory Layout (Private Files Protection):**
   - Place the Laravel repository outside `public_html` (e.g., `/home/<user>/domains/<domain>/app/`).
   - Point/symlink `public_html` to `app/public` (or configure document root if supported by plan), ensuring `.env`, `storage/`, `database/`, and `vendor/` are **never** web-accessible.
4. **SSH & Git / Artifact Deployment:** Confirm whether SSH access is enabled on the plan (under *Advanced → SSH Access*). If SSH is available, deploy via Git + `composer install --no-dev --optimize-autoloader` + pre-built `public/build` assets; if not, upload release archive (with `vendor/` and `public/build/` pre-built) via SFTP/File Manager.
5. **Cron Jobs (Scheduler & Queues):** Under *Advanced → Cron Jobs*, configure:
   - Scheduler: `* * * * * /usr/bin/php /home/<user>/domains/<domain>/app/artisan schedule:run >> /dev/null 2>&1`
   - Queue worker (bounded, no Supervisor): `* * * * * /usr/bin/php /home/<user>/domains/<domain>/app/artisan queue:work database --stop-when-empty --max-time=50 >> /dev/null 2>&1`
   - *(Note: Verify whether the Hostinger plan allows 1-minute cron intervals or enforces a 5-minute minimum.)*
6. **SMTP & WhatsApp Outbound:** Confirm outbound SMTP (port 587/465) and outbound HTTPS (port 443) for WhatsApp Business API requests.

---

## 2. Environment & Secrets Management

- Never commit `.env` files, API keys, SMTP passwords, or database credentials to Git.
- Maintain `application/.env.example` with safe defaults (`APP_TIMEZONE=Asia/Kolkata`, `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=local`).
- In production, set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and a unique `APP_KEY`.

---

## 3. Backup & Disaster Recovery Strategy

> [!CAUTION]
> Backups stored solely on the same Hostinger account are **not** a complete backup strategy. An off-host copy is required.

### Scope
1. **Database:** Full logical dump (`mysqldump --single-transaction --routines --triggers`) of the application database.
2. **Files:** Private uploads (`storage/app/private/`) and issued/generated documents (PDFs, student KYC/admission uploads, learning media).

### Frequency & Retention (Recommended Baseline)
- **Daily automated backup:** Database dump + incremental sync of `storage/app/private/` (retain 14 daily snapshots).
- **Weekly backup:** Full archive retained for 8 weeks.
- **Monthly backup:** End-of-month archive retained for 12 months.

### Separate Backup Destination Options (No VPS Required)
- **Primary off-host target:** Encrypted `mysqldump` + `storage/app/private` synced via scheduled script/Laravel backup package (`spatie/laravel-backup` or cron script) to **Google Drive** / **Backblaze B2** / **AWS S3** / **Cloudflare R2**.
- **Secondary copy:** Scheduled local/office pull over SFTP/rclone on an admin workstation.
- **Hostinger built-in backups:** Treat hPanel weekly/daily backups as a convenience layer only, never the sole copy.

### Restore & Verification Procedure
1. **Monthly Restore Drill (Staging/Local):**
   - Download the latest off-host DB dump and `storage/app/private` archive.
   - Restore DB into a clean local/staging MySQL database: `mysql -u <user> -p <db_name> < backup.sql`.
   - Restore private files into `storage/app/private/`.
   - Boot the application, run `php artisan migrate:status`, verify sample enrollment/finance/document records and file downloads.
   - Record drill date, duration, and outcome in an operational log.
