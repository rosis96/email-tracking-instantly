# RevCadence Campaign OS

An internal control tower for RevCadence's managed outbound campaigns (run in Instantly.ai). For every client workspace it answers one question: **will we hit this cycle's meeting commitment, and if not, what do we do now?**

The team enters numbers by hand. The app calculates capacity, lead runway, forecasts, expected-by-today values, variances, projections, health, shortfalls, backup recommendations and alerts. It has no external APIs: it sends no email and never launches anything in Instantly.

- PHP 8.1+ (strict types), MySQL 8.0 / MariaDB 10.4+, PDO, vanilla JS (ES modules)
- No Composer, no Node.js at runtime, no CDN; Chart.js, Lucide icons and the Inter font are bundled in `public/vendor/`
- Session authentication with three roles: Administrator, Campaign Manager, Team Member

---

## 1. Requirements

- PHP **8.1 or newer** with `pdo_mysql`, `mbstring` and `json`
- MySQL 8.0 or MariaDB 10.4+ (InnoDB, utf8mb4)
- Apache with `mod_rewrite` (XAMPP / MAMP / WAMP / LAMP), **or** PHP's built-in server
- `storage/` (and `config/` on the very first run) writable by the web server

## 2. Install

### Quick start: PHP built-in server

```bash
cd revcadence-campaign-os
php -S localhost:8000 router.php
# open http://localhost:8000 — the installer starts automatically
```

`router.php` serves `public/` and blocks `app/`, `config/`, `database/`, `storage/`, `scripts/`, `tests/`, `routes/` and `docs/`.

### XAMPP / WAMP (Windows)

1. Make sure XAMPP's PHP is 8.1+ (`php -v`). Older XAMPP builds ship PHP 8.0; upgrade XAMPP, or use the built-in server with a newer PHP.
2. Copy the folder to `C:\xampp\htdocs\revcadence-campaign-os`.
3. Start Apache and MySQL in the XAMPP control panel.
4. Open `http://localhost/revcadence-campaign-os/`.

### MAMP (macOS)

1. Copy the folder to `/Applications/MAMP/htdocs/revcadence-campaign-os`.
2. Choose PHP 8.1+ in MAMP, then start the servers.
3. Open `http://localhost:8888/revcadence-campaign-os/`.

### LAMP (Linux)

```bash
sudo cp -r revcadence-campaign-os /var/www/html/
sudo chown -R www-data:www-data /var/www/html/revcadence-campaign-os/storage
sudo a2enmod rewrite   # and set AllowOverride All for the directory
sudo systemctl reload apache2
```

The app works from a subdirectory: the base URL is derived at runtime. To force one, set `base_url` in `config/app.php`.

## 3. Database configuration

On the first request the installer copies `config/database.example.php` to `config/database.php` with these defaults:

```php
'host' => 'localhost', 'port' => 3306, 'database' => 'revcadence_campaign_os', 'username' => 'root', 'password' => '',
```

Edit `config/database.php` if your credentials differ. The file is git-ignored and never shown in HTML, logs or CLI output. On Windows, `localhost` is connected as `127.0.0.1` to avoid a ~2 s IPv6 delay per request.

## 4. First run and the first administrator

The installer runs on every request until `storage/installation/installed.lock` exists:

1. **Environment check**: PHP version, extensions and writable folders, each with a fix hint.
2. **Install database**:
   - creates the database (`CREATE DATABASE IF NOT EXISTS … utf8mb4_unicode_ci`)
   - runs every pending migration
   - inserts the default settings, roles and lookup options that are missing
3. **Create administrator**: name, email and a password of at least 10 characters. There are no default credentials.

Once the lock file exists, `/install` returns 404. Running the installer against an existing database applies only new migrations. From the command line:

```bash
php scripts/migrate.php            # apply pending migrations + missing defaults
php scripts/migrate.php --status   # list applied / pending
php scripts/migrate.php --dump     # also regenerate database/schema.sql
```

## 5. Using the app

### Add a workspace and its target

1. **Workspaces → New workspace**. Set the client details, timezone, reporting cycle (calendar month, or custom with billing start day 1–28) and meeting source of truth:
   - **aggregate daily counts**, or
   - **individual meeting records**.

   The other source is ignored for that workspace.
2. On the workspace, choose **Set commitment**: the meeting commitment for the period, and its type (booked / attended / qualified). Each change is a new row; changing an existing commitment requires a reason.

### Create a campaign, batch, allocation and forecast

1. **All Campaigns → New campaign**: dates, sending weekdays, targeting.
2. **Sending Infrastructure → Add batch** for the inboxes you bought, with their warm-up dates.
   - When warm-up ends, someone must **Confirm readiness**. Until then the batch shows *Readiness Confirmation Required* and its capacity doesn't count.
3. **Allocate capacity**: give daily slots from a batch to the campaign.
   - Every eligible date is checked, and an over-allocation is rejected with the first conflicting date.
   - Tick *backup reservation* to hold capacity for a contingency campaign.
4. **Campaign Planner → open the campaign** and enter the inputs for the three scenarios (conservative / realistic / optimistic):
   - The page shows a live preview; the server recalculates on save.
   - Submit the forecast for approval; an admin approves it.
   - An approved version is frozen. Editing it creates version N+1, and version 1 stays the *Original*.
   - The **Target Planner** tab works backwards from a meeting target. "Create campaign plan from this" creates the campaign and a draft forecast.
5. **Lead Inventory → New lead batch**: track stage counts, see bottlenecks and runway, and allocate leads to campaigns.
6. Launch the campaign in Instantly, then on the campaign choose **Change status → Active** with the actual launch date.

### Record daily performance

**Daily Updates** shows one row per active campaign for the chosen date (default: yesterday).

- **New activity per day** (default): type yesterday's numbers. Tab and Enter move between cells.
  - A blank cell means *not reported*; `0` is a real zero.
  - Saving a day that already has a record is a correction and needs a reason.
  - **Save all** sends one request. Failures are highlighted per cell.
- **Snapshot (cumulative)**: paste the running totals from Instantly.
  - The review step shows *previous / new / delta* for each field.
  - A negative delta needs a correction reason.
  - Re-submitting the same totals adds 0.
- Lead-prep counts and notes open in a side panel for each row.

## 6. Formulas (plain English)

**Sending days**
- Eligible sending days are the campaign's weekdays between two dates, minus its exclusions (holidays and pauses).
- Completed days run from the actual launch to yesterday (or the end date).
- Remaining = total − completed, never negative.
- A future campaign has 0 completed days and shows *Not started*.

**Capacity**
- A batch counts on a date only if:
  - its status is *ready to send* or *active*,
  - a person confirmed readiness,
  - the date is on or after the warm-up end,
  - and it isn't archived or disconnected.
- Usable capacity = active accounts × current daily limit.
- Available = max(0, usable − allocated − reserved for backups).
- When a backup is activated, its reservation becomes a normal allocation, so capacity is never counted twice.

**Forward forecast**
- Capacity = Σ allocated slots over the sending days. Without allocations it falls back to accounts × emails per account × days.
- Effective capacity = capacity × utilisation.
- Email demand = leads × touches.
- Emails sent = the smaller of effective capacity and demand.
- Leads contacted = min(leads, emails ÷ touches).
- The funnel then runs:
  - reachable = contacted × (1 − lead bounce)
  - replies = reachable × reply rate
  - positive replies = replies × positive ratio
  - booked = positive × booking rate
  - attended = booked × attendance
  - qualified = attended × qualification
- Eligible meetings are whichever of booked / attended / qualified matches the commitment type.
- *Example:* 10,000 leads, 3 touches, 2% bounce, 2% reply, 20% positive and 35% booking give 9,800 reachable → 196 replies → 39.2 positive → 13.72 booked (shown as ≈14).

**Reverse forecast**
- Start from the meetings required:
  - booked needed = required (÷ attendance for an attended target, ÷ attendance × qualification for a qualified one)
  - ÷ booking rate → positive replies needed
  - ÷ positive ratio → replies needed
  - ÷ reply rate → reachable leads needed
  - ÷ (1 − bounce) → unique leads needed
  - × touches → emails needed
- Emails ÷ (sending days × utilisation) gives the daily capacity needed, which ÷ emails per account gives the accounts needed.
- Leads, accounts and emails are rounded up. A zero or invalid rate gives a field error, never a number.
- *Example:* 10 booked meetings at 2% / 20% / 35% need ≈7,143 reachable leads.

**Actuals (weighted)**
- Reachable = contacted − bounced.
- Reply rate = replied ÷ reachable.
- Positive ratio = positive ÷ replied.
- Booking conversion = booked ÷ positive.
- Attendance = attended ÷ meetings due.
- Qualification = qualified ÷ attended.
- Across campaigns or workspaces, always Σ numerators ÷ Σ denominators, never an average of rates.

**Expected by today**
- **Linear**: plan × completed days ÷ total days.
- **Lag mode**: replies start after the reply delay, and meetings after the reply + booking delay.
- **Weekly milestones**: override both, interpolated inside the current week.
- Pause days don't count as elapsed.
- Variance = actual − expected (N/A when expected is 0); rates are shown in percentage points.

**Projection**
- A projection needs at least 500 reachable leads and 5 sending days. Otherwise it shows *Insufficient data for a reliable projection*.
- **Method A** (simple pace) = booked ÷ completed days × total days.
- **Method B** (remaining funnel, preferred):
  - remaining reachable = the smallest of the plan, the remaining capacity and the approved-unstarted leads
  - leads that couldn't reply and book before the period ends are cut off
  - + positive replies already waiting for follow-up
  - × observed rates (planned rates when there is no observation yet, and this is flagged)
- Every projection shows its method, sample size and "as of" date. It is an estimate, not a guarantee.

## 7. Health and backup logic

**Health**
- Health = projected eligible meetings ÷ target. The target is the manual target, else the baseline forecast's eligible meetings.
- Labels:
  - **On Track** ≥ 100%
  - **Needs Attention** 85–99.99%
  - **At Risk** 65–84.99%
  - **Critical** < 65%
  - **Insufficient Data** below the minimum sample
  - All thresholds are in Settings.
- Sub-checks, each with a one-sentence reason containing real numbers: lead preparation, sending capacity, launch, reply / positive / conversion performance (below 85% of plan), backup readiness and data freshness.
- Workspace health uses the period's delivered meetings + projections from active campaigns ÷ the period commitment. The worst reason bubbles up.

**Shortfall and backups**
- Shortfall = commitment − projected meetings (never negative).
- Backup readiness = completed checklist items ÷ 10.
- A backup is **recommended** when all of these hold:
  - a primary campaign has sufficient data
  - the workspace is projected below its commitment
  - the shortfall ≥ 15% of the commitment
  - at least reply + booking delay + 5 sending days remain
  - readiness ≥ 80% and *leads ready for upload* is ticked
  - capacity covers the backup's daily volume
  - its expected meetings in the remaining time > 0
- Activation flow: **Recommend → Admin approves → someone launches it in Instantly and confirms the date here.** On confirmation the campaign becomes active, its reservation turns into an allocation, and its forecast starts counting.

## 8. Alerts and the optional cron

Alerts are re-evaluated:
- after related saves,
- on the dashboard or Alerts page when the last run is older than 10 minutes (capped per request),
- or from cron.

Each alert has:
- a dedupe key, so it is never duplicated,
- real numbers in its description,
- a suggested action and an owner,
- a deadline: critical = 1 business day, warning = 3, info = 7.

Alerts auto-resolve when their condition clears. A dismissed alert stays dismissed for 7 days unless its severity increases. A new critical alert notifies its owner through the header bell.

```cron
*/15 * * * * php /var/www/html/revcadence-campaign-os/scripts/evaluate_alerts.php >/dev/null 2>&1
```

## 9. Backup and restore

- **Settings → Backup & data → Create backup now** (admin), or `php scripts/backup_database.php`.
  - Uses `mysqldump` when available; credentials go through a temporary 0600 option file that is deleted afterwards.
  - Otherwise falls back to a PDO SQL export.
  - Files are saved as `storage/backups/revcadence_YYYYmmdd_HHMMSS.sql` and can be downloaded from Settings.
- Nightly cron: `0 2 * * * php /path/to/scripts/backup_database.php`
- **Restore (manual only — the app never restores):**
  1. Stop using the app (or put it behind maintenance).
  2. `mysql -u USER -p -e "CREATE DATABASE IF NOT EXISTS revcadence_campaign_os CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`
  3. `mysql -u USER -p revcadence_campaign_os < storage/backups/revcadence_YYYYmmdd_HHMMSS.sql`
  4. `php scripts/migrate.php` to apply any migrations newer than the backup.

## 10. Demo data

Demo data is off by default; a fresh install has an empty operational database.

- **Settings → Demo data → Enable demo data**, or `php scripts/demo_data.php`, creates three fictional workspaces prefixed "DEMO —":
  - one on track
  - one at risk
  - one critical
  - each with 30 days of data, flagged `is_demo = 1`.
- **Remove demo data** (`php scripts/demo_data.php --remove`) deletes only demo rows, in foreign-key order.
- `php scripts/demo_data.php --large` generates 100 workspaces, about 1,250 campaigns and 2 years of data for performance checks (see `docs/PERFORMANCE.md`).

## 11. Running the tests

```bash
php tests/run.php            # all tests (unit + integration)
php tests/run.php --unit     # no database needed
php tests/run.php Forecast   # filter by file name
```

Integration tests create and drop a temporary database `<your database>_test`. They never touch your data.

## 12. Troubleshooting

| Problem | Fix |
|---|---|
| "Database unavailable" page | Start MySQL/MariaDB; check `host`, `port`, `username`, `password` in `config/database.php`. Details are in `storage/logs/app-YYYY-MM-DD.log`. |
| 404 on every page in a subfolder | `mod_rewrite` is off or `AllowOverride` is `None`. Enable both, or use `php -S localhost:8000 router.php`. |
| `.htaccess` ignored | Set `AllowOverride All` for the app directory in your Apache vhost. |
| Cannot write config / logs / sessions | Make `storage/` (and `config/` for the first run) writable by the web-server user. |
| Logged out unexpectedly | Sessions expire after 8 hours idle. Make sure `storage/sessions` is writable and the clock is right. |
| "Your form expired" (419) | The page was open across a sign-in or session reset; reload and try again. |
| Login locked | 5 failed attempts from the same address and email lock sign-in for 15 minutes. |
| Every page takes ~2 s on Windows | Use `127.0.0.1` as `host` (done automatically for `localhost`). |
| Blank charts | Each chart shows its own empty state until there is data. Check the browser console for blocked scripts. |

## 13. Security on shared hosting

- Serve the app over **HTTPS**; the session cookie is then marked `Secure`.
- Keep `config/app.php` `'debug' => false`.
- Point the document root at the app folder and confirm `app/`, `config/`, `storage/` and the other private folders return 403. Each has `.htaccess` deny rules and an `index.php` guard.
- Use a dedicated MySQL user with rights on this database only, never `root`.
- Schedule `scripts/backup_database.php` and copy the backups off the server.
- Keep PHP and MySQL patched; restrict `storage/backups` downloads to administrators (the default).
- Password hashing uses PHP's default algorithm.
- CSRF tokens are checked on every write, and all output is escaped.
- The audit log is insert-only.

## 14. Project layout

```
app/        Core (router, DB, session, CSRF, validator), Controllers, Services (all business maths), Middleware, Helpers, Views
config/     app.php, database.example.php (database.php is created by the installer)
database/   migrations/ (idempotent), schema.sql (reference), demo_seed.php
public/     css, js (ES modules), images, vendor (chartjs, lucide, inter)
routes/     web.php, ajax.php
scripts/    migrate.php, evaluate_alerts.php, backup_database.php, demo_data.php
storage/    logs, installation, backups, exports, sessions
tests/      run.php + *Test.php
docs/       DECISIONS.md, TEST_REPORT.md, PERFORMANCE.md
```
