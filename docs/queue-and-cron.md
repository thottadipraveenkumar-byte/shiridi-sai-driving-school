# Queue & Cron Operations (Hostinger Shared Hosting)

## Architecture
- **Queue Connection:** `database` (`jobs`, `job_batches`, `failed_jobs` tables; `retry_after = 90` seconds).
- **Cache/Mutex Store:** `database` (`cache`, `cache_locks` tables) for `withoutOverlapping()` and `ShouldBeUnique` locks.
- **Timezone:** `Asia/Kolkata`.
- **No Supervisor / No Redis / No continuously running daemon required.**

## Hostinger hPanel Cron Configuration
Verify the PHP CLI binary path in Hostinger hPanel (commonly `/usr/bin/php` or `/opt/alt/php83/usr/bin/php` — confirm via `which php` or hPanel PHP version selector).

### Option A — Single Scheduler Cron (Recommended)
Runs every minute (or every 5 minutes if restricted by plan) and executes both bounded queue processing and daily failed-job pruning:

```cron
* * * * * /usr/bin/php /home/<cpanel-user>/domains/<domain>/app/artisan schedule:run >> /dev/null 2>&1
```

### Option B — Direct Bounded Queue Worker (If Running Queue Separately)
```cron
* * * * * /usr/bin/php /home/<cpanel-user>/domains/<domain>/app/artisan queue:work database --stop-when-empty --max-time=45 --sleep=1 --tries=1 --timeout=30 >> /dev/null 2>&1
```
