# Environment and services

Environment variables and the services behind them. Everything is defined in `.env`, created from `.env.example` by `composer run setup`; tests use `.env.testing` (from `.env.testing.example`).

> ⚠️ **Keeping this document current**: when you add, rename or change the default of an environment variable, or change how a service is configured, update this document and `.env.example` in the same PR/commit.

## Database, session, queue and cache

- Development uses MySQL (`DB_CONNECTION=mysql`) for the data and Redis (`REDIS_CLIENT=phpredis`) for `SESSION_DRIVER`, `QUEUE_CONNECTION` and `CACHE_STORE`. MySQL and Redis must be running locally to use the app, and PHP needs the `redis` extension.
- `composer run setup` creates the application database configured by `.env` and the testing database configured by `.env.testing`; each connection uses `DB_URL` when set, otherwise its individual `DB_*` values (`DB_DATABASE` defaults to `laravel` for the application). The MySQL account needs permission to create databases.
- Tests use MySQL (see `.env.testing`: `root` without password on `127.0.0.1:3306`, database `social-hub-testing`). `composer test` runs in parallel and creates one database per worker (`social-hub-testing_test_N`), so the MySQL user must be able to create databases.
- Sample data: `php artisan migrate:fresh --seed`. The local test account is `angel@gmail.com` with the password `password` (no 2FA, so the login asks for no OTP).

## Broadcasting (Laravel Reverb)

`.env.example` sets `BROADCAST_CONNECTION=reverb` and `QUEUE_CONNECTION=redis`, and `composer run dev` starts Reverb, Horizon, which processes the queue, and the scheduler (`schedule:work`, registered in `AppServiceProvider`).

- **Server:** `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` are the Reverb application's credentials; `REVERB_HOST`, `REVERB_PORT` (`8080`) and `REVERB_SCHEME` tell Laravel where to publish. The example values are for local development: change them if the server is reachable from outside your machine, and never expose `REVERB_APP_SECRET` to the frontend.
- **Client:** `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT` and `VITE_REVERB_SCHEME` are derived from the `REVERB_*` values; Vite bakes them into the bundle, so restart Vite or rebuild after changing them.
- If `php artisan config:show broadcasting.default` prints `log`, events only go to the log and never reach Echo. Debugging steps are in [backend-commands.md](backend-commands.md#local-broadcasting-with-laravel-reverb).

## Images (MediaLibrary) and S3

Profile pictures, cover images and announcement images go to the disk named by `MEDIA_DISK` (`public` by default, in `storage/app/public`): anyone with the address can open them. Post images go to the disk named by `MEDIA_PRIVATE_DISK` (`local` by default, in `storage/app/private`), because only the author and their friends may see them; the application serves them after checking who asks.

- With `MEDIA_DISK=media` they go to their own S3 bucket: `MEDIA_S3_BUCKET` is the bucket and `MEDIA_S3_URL` the base of the URLs the browser opens.
- The credentials and connection (`MEDIA_S3_ACCESS_KEY_ID`, `MEDIA_S3_SECRET_ACCESS_KEY`, `MEDIA_S3_DEFAULT_REGION`, `MEDIA_S3_ENDPOINT`, `MEDIA_S3_USE_PATH_STYLE_ENDPOINT`) reuse the `AWS_*` ones: `.env.example` sets them to `"${AWS_...}"`, so change them only when images live with another provider or account.
- For a local S3 emulator (LocalStack, MiniStack) use `AWS_ENDPOINT=http://localhost:4566`, `AWS_USE_PATH_STYLE_ENDPOINT=true` and `MEDIA_S3_URL=http://localhost:4566/<bucket>`, create the bucket before seeding, and run `php artisan migrate:fresh --seed` again so the images are uploaded.
- With `MEDIA_PRIVATE_DISK=private-media` the post images go to the S3 bucket `MEDIA_PRIVATE_S3_BUCKET`, with the same `MEDIA_S3_*` credentials and connection. It must be a private bucket, never the one of `MEDIA_S3_BUCKET`, and it has no URL. Never point `MEDIA_PRIVATE_DISK` at `public` or `media`.
- Post images saved before SOC-111 stay on the public disk, still open to anyone. In a local environment run `php artisan app:clean-media-library-folders`, which deletes every local image, and then `php artisan migrate:fresh --seed`, which creates them again.
- `AWS_BUCKET` and `AWS_URL` only affect the general `s3` disk, which the application does not use. Tests are not affected: `.env.testing` defines neither `MEDIA_DISK` nor `MEDIA_PRIVATE_DISK`.

How the disks are wired is described in [infrastructure.md](../architecture/infrastructure.md#media-uploads-and-storage-disks).

## Trusted devices

- `SOCIALHUB_AUTH_TRUSTED_DEVICE_COOKIE_LIFETIME_MINUTES` — how long a trusted device's cookie lasts (default `43200`, 30 days).
- `SOCIALHUB_AUTH_TRUSTED_DEVICE_PURGE_AFTER_DAYS` — how many days revoked devices are kept before `trusted-devices:purge` deletes them for good (default `90`).

## Activity log retention

`SOCIALHUB_ACTIVITY_LOG_<LOG>_RETENTION_DAYS` sets the days each log is kept before `activity-log:purge` deletes it (defaults: auth 180, content 365, likes 30, friendships 365, trusted_devices 180, account 365, admin 730). See [activity-log.md](../architecture/modules/activity-log.md).

## Friendships

- `SOCIALHUB_FRIENDSHIP_DECLINE_COOLDOWN_DAYS` — days a requester waits before asking again someone who declined them (default `7`).
- `SOCIALHUB_FRIENDSHIP_MAX_PENDING_SENT` — sent friend requests a user may have waiting for an answer (default `50`).

See [friendship.md](../architecture/modules/friendship.md).

## Database backups

The application creates encrypted backups of the MySQL database on the private `backups` disk, with its own bucket (`BACKUP_S3_BUCKET`). The panel side is described in [admin.md](../architecture/modules/admin.md#database-backups-soc-55) and the restore procedure in [database-backup-restore.md](database-backup-restore.md).

### Variables

- The credentials and connection (`BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY`, `BACKUP_S3_DEFAULT_REGION`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_USE_PATH_STYLE_ENDPOINT`) reuse the `AWS_*` ones: `.env.example` sets them to `"${AWS_...}"`, which phpdotenv resolves because the `AWS` block comes first, so locally you only need `BACKUP_S3_BUCKET`.
- In production, replace `BACKUP_S3_ACCESS_KEY_ID` and `BACKUP_S3_SECRET_ACCESS_KEY` with a dedicated IAM identity limited to that bucket, so the application's credential cannot read or delete the backups.
- When the variables come from the platform (Laravel Cloud, Forge, CI secrets) instead of a `.env` file there is no interpolation: undefined `BACKUP_S3_*` variables still fall back to `AWS_*` through `config/filesystems.php`. Never define them empty (`BACKUP_S3_ACCESS_KEY_ID=`): an empty value defeats that fallback.
- `BACKUP_ARCHIVE_PASSWORD` is required to run the job and must be stored as a deployment secret. Set `BACKUP_NOTIFICATION_EMAIL` to a valid address to receive alerts. Never keep credentials or passphrases in the repository or expose them through `VITE_*` variables.

### Runtime requirements

- The host that processes the jobs needs a `mysqldump` client compatible with the configured MySQL version.
- Backups are queued and need Horizon (`php artisan horizon`) running on the Redis queue; never use `QUEUE_CONNECTION=sync` in production.
- The Laravel scheduler must run every minute through cron (`php artisan schedule:run`) or a persistent process (`php artisan schedule:work`). The backup runs daily at 01:00 and the monitor at 04:30, in the configured timezone; the cleanup is queued after each successful backup.
- The built-in monitor checks the age and storage of the backups at the destination. It runs inside the same application, so it cannot detect a full outage of the deployment by itself: that needs external monitoring.

### Bucket and IAM policy

- The bucket must be private and versioned. Limit the IAM policy to a dedicated bucket and the backups prefix: `s3:ListBucket` on the bucket ARN with an `s3:prefix` condition; `s3:PutObject`, `s3:GetObject` and `s3:DeleteObject` on the objects under that prefix. `GetObject` allows downloads; `DeleteObject` lets the cleanup remove expired backups.
- In a versioned bucket `DeleteObject` adds a delete marker and does not remove the previous version right away. Configure S3 Lifecycle to delete noncurrent versions after 30 days and to remove expired delete markers once they have no versions left. Lifecycle owns version deletion, so the application's identity does not need `s3:DeleteObjectVersion`. See [the Lifecycle guide for versioned buckets](https://docs.aws.amazon.com/AmazonS3/latest/userguide/lifecycle-configuration-examples.html) and [the example IAM policy limited by prefix](https://docs.aws.amazon.com/AmazonS3/latest/userguide/walkthrough1.html).

## Monitoring

The panel side (Health and Scheduled tasks pages, roles and permissions) is described in [admin.md](../architecture/modules/admin.md).

### Horizon

- Horizon processes the Redis queue. `composer run dev` starts it in development; in production run `php artisan horizon` as a persistent process and `php artisan horizon:terminate` on every deploy so it reloads the new code.
- Outside the `local` environment only users signed in to the application whose email is in `HORIZON_ALLOWED_EMAILS` (comma-separated, case-insensitive) can open `/horizon`. This list does not use the panel's roles. In `local` anyone can open it.
- Set `HORIZON_NOTIFICATION_EMAIL` to receive Horizon's alerts when a queue waits too long. Empty, no alert is sent.

### Health checks

- `health:check` runs every minute from the scheduler (in development, the `scheduler` process of `composer run dev`; in production, cron or `schedule:work`), with the schedule and queue heartbeats, and stores its results in `health_check_result_history_items` (7 days). `/up` answers 500 when a check of the last run failed or crashed.
- A health check or scheduled task with a problem opens an incident in the panel (see [Monitoring incidents](#monitoring-incidents)). The notices are sent per incident, not per failing run; the package's own notices are off:
  - `HEALTH_NOTIFICATIONS_ENABLED` — `true` turns the notices on; off by default. The incidents are recorded either way.
  - `HEALTH_TO_ADDRESS` — with a value, the notices are mailed to it.
  - `HEALTH_SLACK_WEBHOOK_URL` — with a value, the notices are posted to that Slack incoming webhook.
  - Only the channels with a value are used; with neither, nothing is sent even when the notices are on.
  - The severity decides the channels: critical incidents go by mail and to Slack, warnings only by mail. With Slack as the only channel, warnings are recorded and shown in the panel but nobody is notified.
- The checks' limits can be overridden per environment (defaults in `app/Modules/Admin/config/monitoring.php`):
  - `SOCIALHUB_HEALTH_DISK_WARNING_PERCENTAGE` / `SOCIALHUB_HEALTH_DISK_FAILURE_PERCENTAGE` — used disk space that warns and fails (default `70` and `90`).
  - `SOCIALHUB_HEALTH_REDIS_MEMORY_WARNING_MB` / `SOCIALHUB_HEALTH_REDIS_MEMORY_FAILURE_MB` — Redis memory that warns and fails (default `256` and `512`).
  - `SOCIALHUB_HEALTH_DATABASE_SIZE_FAILURE_GB` — database size that fails (default `5`).
  - `SOCIALHUB_HEALTH_ACTIVITY_LOG_MAX_MB`, `SOCIALHUB_HEALTH_HEALTH_HISTORY_MAX_MB`, `SOCIALHUB_HEALTH_SCHEDULED_TASK_LOG_MAX_MB` — size of `activity_log`, `health_check_result_history_items` and `monitored_scheduled_task_log_items` that fails (default `500`, `100` and `50`).
  - `SOCIALHUB_HEALTH_BACKUP_MAX_AGE_HOURS` — hours the newest database backup stays fresh (default `26`).
  - `SOCIALHUB_HEALTH_BACKUP_CHECK_CACHE_MINUTES` — minutes the backups check keeps its result before it lists the backup disk again (default `60`), so the every-minute health run does not read S3 every minute.
- The backups check reads the `backups` disk of [Database backups](#database-backups): without its `BACKUP_S3_*` variables (as usual in local development) it fails, because it finds no backups.

### Monitoring incidents

- `monitoring:sync-incidents` runs every minute after `health:check`: it opens and closes the incidents and sends their notices, without the queue. `monitoring:detect-anomalies` runs every hour and opens incidents for unusually slow tasks and tables that grow too fast. Both need the scheduler running.
- An incident sends one notice when it opens and one when it is resolved, plus one if it gets worse and one when an administrator starts reviewing it. A notice that no channel could send is tried again the next minute, except the one of the review. A check or task silenced in the panel sends none until its silence ends.
- The notices use the language of `APP_LOCALE`, and their links need a correct `APP_URL`.
- While the database does not respond no incident can be recorded; a fixed notice goes to the channels of the critical incidents instead, at most one per hour.
- Which checks and tasks are critical by default, the number of runs that open or close an incident and the anomaly limits are in `app/Modules/Admin/config/monitoring.php`, not in environment variables. An administrator can change the severity of each check or task in the panel.

### Weekly digest

- `monitoring:send-weekly-digest` runs on Mondays at 08:00 UTC and sends the summary of the previous week, Monday to Sunday, to every channel with a value (`HEALTH_TO_ADDRESS`, `HEALTH_SLACK_WEBHOOK_URL`), in the language of `APP_LOCALE`.
- It has no variables of its own. With `HEALTH_NOTIFICATIONS_ENABLED=false` or without channels it sends nothing, which is not a failure. When every channel fails the command fails, so the panel opens an incident for its task.

### Monitoring reports

The reports an administrator exports from the panel are PDF files that the queue prints with Chrome.

- **Chrome or Chromium must be installed on the servers that process the queue** (Horizon); the web servers do not need it, and neither needs Node.js at run time. Without it, or when it cannot start, the report stays as failed, the administrator gets a notice in the panel and can ask for it again once it is fixed; nothing else in the application depends on it.
- The styles and the charts of the reports come from the Vite build: run `npm run build` on every deploy, also on the servers that process the queue.
- `SOCIALHUB_REPORTS_DISK` — the disk of the files (default `local`, `storage/app/private`). It must be private, because the files are only downloaded through the panel. When the web and the queue run on different servers, or the server's disk does not survive a deploy, use a disk they share, such as a private S3 bucket. A report remembers its disk, so after a change keep the old one configured until its reports are pruned (30 days).
- `LARAVEL_PDF_CHROME_BINARY` — the path of Chrome. Without the variable, the usual place of each system is used. Leave it out instead of empty: an empty value is taken as the path and every report fails.
- `LARAVEL_PDF_CHROME_NO_SANDBOX` — `true` only where Chrome cannot use its sandbox, as in a container that runs as root (default `false`).
- `LARAVEL_PDF_CHROME_STARTUP_TIMEOUT` (seconds, default `10`), `LARAVEL_PDF_CHROME_TIMEOUT` and `LARAVEL_PDF_CHROME_OPERATION_TIMEOUT` (milliseconds, default `15000` each) — how long to wait for Chrome to start, to load the report and to print it. With the 5 seconds for the charts they must add up to less than the 50 seconds of the job, which is below Horizon's `timeout` (60) and `REDIS_QUEUE_RETRY_AFTER` (90).
- `composer test` never starts Chrome; `composer test:browser` prints a real report and skips that test when Chrome is missing.

### Scheduled tasks

- `spatie/laravel-schedule-monitor` records every run of the scheduled tasks. Run `php artisan schedule-monitor:sync` on every deploy, after the migrations, so new or changed tasks are registered; the panel's Scheduled tasks page explains it when the list is empty.

### Laravel Nightwatch

- The package is installed but off: `NIGHTWATCH_ENABLED=false` in `.env.example`, and `phpunit.xml` and `.env.testing.example` keep it off in the tests.
- To turn it on, create an application in Nightwatch, set `NIGHTWATCH_TOKEN` and `NIGHTWATCH_ENABLED=true`, and run its agent (`php artisan nightwatch:agent`), which Laravel Cloud runs for you. The `NIGHTWATCH_*_SAMPLE_RATE` variables (`0.0` to `1.0`) reduce how much of each event type is sent.
