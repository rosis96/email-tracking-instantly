# Decisions and deviations

Where the build prompt was silent or the environment forced a choice, this is what was decided and why.

## Environment

| # | Decision | Why |
|---|---|---|
| E1 | Built and tested on **MariaDB 10.4.32** (XAMPP), not 10.6+. The schema uses only features available in both MySQL 8.0 and MariaDB 10.4: InnoDB, utf8mb4, `LONGTEXT` for JSON and a `STORED` generated column. | 10.4 is the database installed on the build machine. |
| E2 | Tested with **PHP 8.4** under `php -S … router.php`. XAMPP's bundled Apache runs PHP 8.0, which the app refuses with a clear message, so the Apache subdirectory path was **not exercised**. Base URLs are always derived at runtime. | The prompt requires PHP 8.1+. |
| E3 | On Windows, a configured host of `localhost` is connected as `127.0.0.1` (`app/Core/Database.php`). | On Windows, `localhost` resolves to IPv6 first and cost ~2 s per connection. On Linux and macOS, `localhost` still uses the socket. |
| E4 | Sessions are stored in `storage/sessions` (created automatically). | Gives the 8-hour idle timeout predictable garbage collection and avoids permission problems with shared temporary directories. |

## Calculations

| # | Decision |
|---|---|
| C1 | Forms take rates as **percentages** (2 = 2%). Rates are stored as fractions in `DECIMAL(7,4)`, and the server converts and validates them. |
| C2 | **Lag mode** formula: `plan × max(0, completed − delay) ÷ max(1, total − delay)`, capped at 100%, so the full plan is still expected by the end of the period. |
| C3 | **Snapshot baseline** = the sum of daily rows up to and including the snapshot date. This equals the previous snapshot when nothing else changed, and stays correct when daily-mode rows were added in between; the previous snapshot is linked via `previous_snapshot_id`. Each delta is **added** to that day's canonical row, so re-submitting the same totals adds 0. Because counts are unsigned, a negative delta (reason required) is taken from that day first and then from earlier days, latest first. A snapshot dated before an existing later snapshot is refused; use daily mode for that correction. |
| C4 | **Lead stage order**: four checks always apply — uploaded ≤ approved, started ≤ uploaded, assigned ≤ uploaded, and active/completed ≤ started. Earlier funnel pairs (e.g. verified ≤ emails found) are checked only when the earlier stage is tracked (> 0), so imported lists that skip stages still save. "Correction + reason" overrides any violation. |
| C5 | **Bottleneck**: each funnel step has an expected pass-through ratio (emails found 75%, verified 95%, valid 80%, enriched 90%, approved 90%, uploaded 100%). The step whose actual ÷ expected is lowest, and below 0.9, is the bottleneck. |
| C6 | **Workspace projection** = eligible meetings already delivered in the period (from the workspace's meeting source, all campaigns) + the Method B additional meetings from **active** campaigns, limited to sending days before the period end. Backups count only once their launch is confirmed (status active). |
| C7 | A campaign that hasn't launched and isn't sending shows **Not started** instead of a health score. |
| C8 | **Allocation capacity**: past and current dates need real usable capacity. Future dates may use planned capacity: warm-up end + (accounts − disconnected) × planned limit. Planning ahead on a batch that is still warming is therefore allowed, but every date before warm-up end is rejected. |
| C9 | **Sending-batch history** is effective-dated (`sending_batch_history.effective_date`). Capacity on date D uses the snapshot in force on D, so disconnecting accounts reduces capacity from that date only. |
| C10 | **Meetings due** (attendance denominator, individual mode) = records with a scheduled date before today and status booked, scheduled, attended or no-show. Rescheduled-pending and cancelled records are excluded. A reschedule sets status to `rescheduled` and increments `reschedule_count`. |
| C11 | **Lead runway** = available unstarted ÷ planned daily new starts, using the batch's value or, for campaigns, the plan's `planned_daily_new_starts` (else leads contacted ÷ sending days). N/A when 0. |
| C12 | **Performance sub-checks** fail below 85% of plan. This is the configurable setting `health.performance_ratio`. |

## Behaviour

| # | Decision |
|---|---|
| B1 | **Alert uniqueness** uses a stored generated column `is_open` (1 for open, acknowledged or in progress, otherwise NULL) with `UNIQUE (dedupe_key, is_open)`. A concurrent duplicate insert is ignored. |
| B2 | **Alert evaluation on page load** (dashboard or Alerts, at most every 10 min) handles at most **8 workspaces per request**, stalest first. The **health refresh** (caches older than 15 min) handles at most **10 per request**. Saving data re-evaluates that workspace immediately. For many workspaces, schedule `php scripts/evaluate_alerts.php`, which takes about 8 s for 100 workspaces. |
| B3 | A **backup recommendation** is evaluated automatically during alert evaluation and on demand ("Evaluate criteria"). When every criterion passes, the status becomes `activation_recommended` and an alert opens. The details form cannot silently move a backup out of recommended, approved or activated. |
| B4 | **Team members** may acknowledge any alert in their workspaces, move their own alerts to in progress, and resolve their own alerts. Assigning and dismissing need Campaign Manager or Admin. |
| B5 | A **past sending exclusion** cannot be removed because it is history; future exclusions can. |
| B6 | **Lookup options** are hidden or restored, never deleted, so historical values stay readable. |
| B7 | **Commitments** are always inserted as new rows. Changing an existing one requires a reason, and the latest row for a period is the one used. |
| B8 | Pages load **per-page CSS and JS** (`$styles` / `$scripts`) on top of the shared `app.css` and `app.js`. Chart.js, Lucide (SVG sprite) and Inter are served from `public/vendor`; no CDN is used. |
| B9 | **CSV exports** neutralise formula injection: cells starting with `=`, `+`, `-` or `@` that are not numbers get a `'` prefix. A UTF-8 BOM is added for Excel. |

## Inputs not provided

- The prompt refers to the "original specification section 25" (workspace report fields) and "workflows 1–31", but neither was included. The workspace report covers every field the app tracks. `docs/TEST_REPORT.md` lists the 31 workflows as reconstructed from the operating loop and acceptance checks.
- The **cohort toggle** on Expected vs. Actual is omitted: daily data carries no per-cohort breakdown, so any split would be invented. The page says so.
- Historical comparison reports use aggregate daily meeting counts for every workspace, because individual records can't be grouped by every dimension. The page says so; the workspace report honours each workspace's own source.
