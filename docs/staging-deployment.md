# Hostinger Business Shared Hosting — Staging Deployment Runbook (M10.5)

## 1. Prerequisites & Isolation Rules
- **Subdomain:** Provision an isolated staging subdomain (e.g. `staging.<domain>`) in Hostinger hPanel.
- **Database:** Create a dedicated staging MySQL/MariaDB database (`utf8mb4_unicode_ci`) and user; **never** reuse production DB credentials.
- **Keys:** Generate a staging-only `APP_KEY` (`php artisan key:generate`) and a staging-only `BACKUP_ENCRYPTION_KEY` (32+ random chars).
- **External Channels:** Keep `MAIL_MAILER=log` (or sandboxed test SMTP) and `WHATSAPP_ENABLED=false` on staging so no real student emails or WhatsApp messages are dispatched.
- **Search Indexing:** Set `APP_ENV=staging` and `SECURITY_NOINDEX=true` so `X-Robots-Tag: noindex, nofollow` is emitted on all responses.

## 2. Directory Layout (Private Files Protection)
- Place the `application/` directory outside `public_html` (e.g. `/home/<user>/domains/staging.<domain>/app/`).
- Point the staging subdomain document root to `.../app/public` (or symlink `public_html` -> `app/public`).
- Verify `.env`, `storage/`, `database/`, and `vendor/` are **not** web-accessible.

## 3. Staging `.env` Baseline
```dotenv
APP_NAME="Sri Shiridi Sai Driving School (Staging)"
APP_ENV=staging
APP_KEY=<generate-unique-staging-key>
APP_DEBUG=false
APP_URL=https://staging.<domain>
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<staging_db>
DB_USERNAME=<staging_user>
DB_PASSWORD=<staging_password>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local

MAIL_MAILER=log
WHATSAPP_ENABLED=false

SECURITY_FORCE_HTTPS=true
SECURITY_HSTS_ENABLED=true
SECURITY_CSP_ENABLED=true
SECURITY_CSP_REPORT_ONLY=false
SECURITY_NOINDEX=true

BACKUP_REQUIRE_ENCRYPTION_IN_PRODUCTION=true
BACKUP_ENCRYPTION_KEY=<unique-staging-backup-key>
```

## 4. Deployment Commands (SSH / Release Archive)
1. `composer install --no-dev --optimize-autoloader`
2. Ensure `public/build/` is built (`npm ci && npm run build` locally or on CI if Node is unavailable on host).
3. `php artisan migrate --force`
4. `php artisan db:seed --class=RolePermissionSeeder --force` (and `CourseSeeder`, `DocumentTemplateSeeder`, `VehicleSeeder`, `LearningSeeder` — **never** import production student data).
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
6. Verify writable permissions (`0750`/`0775`) on `storage/` and `bootstrap/cache/`.
7. Configure staging cron (confirm PHP CLI binary via `which php`):
   `* * * * * /usr/bin/php /home/<user>/domains/staging.<domain>/app/artisan schedule:run >> /dev/null 2>&1`

## 5. Post-Deployment Staging Smoke Checks
- Confirm `https://staging.<domain>/` returns HTTP 200 with `X-Robots-Tag: noindex, nofollow`, `Strict-Transport-Security`, and `Content-Security-Policy`.
- Confirm `https://staging.<domain>/.env` and `https://staging.<domain>/storage/` return 403/404.
- Test `php artisan app:backup-run`, `php artisan app:backup-verify`, and `php artisan schedule:list`.
- Complete Admin, Instructor, and Student portal smoke tests using staging test accounts only.
