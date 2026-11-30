# Performance check

Target (spec section 15): the Master Dashboard renders in under 1 s with 100 workspaces and 2 years of data on a laptop.

## Dataset

Generated with `php scripts/demo_data.php --large` (all rows flagged `is_demo = 1`, removed afterwards with `--remove`):

| Item | Count |
|---|---|
| Workspaces | 100 (+3 non-demo dev workspaces present) |
| Campaigns | 1,258 (≈12 sequential 8-week campaigns per workspace over 2 years) |
| Daily metric rows | 45,430 |
| Approved forecasts | 1,258 (3 scenarios each) |
| Reporting periods | 2,867 (one commitment row each) |
| Generation time | 3.2 s |

Environment: Windows 11 laptop, PHP 8.4 CLI built-in server (`php -S`, single process), MariaDB 10.4 (XAMPP), all on localhost.

## Results

Measured with a Python client that signs in once and requests each URL 4 times (`scratchpad/timeit.py`, wall-clock including HTML transfer).

| Request | Before index migration | After `0009_performance_indexes` |
|---|---|---|
| `GET /` (dashboard, warm caches) | 0.59–1.22 s | **0.15–0.23 s** |
| `GET /` first load with all health caches stale + alerts due | — | 0.39 s |
| `GET /?range=billing_cycle` | 0.58–0.89 s | 0.15–0.19 s |
| Chart endpoints (`/api/charts/*`) | 30–150 ms | 45–150 ms |
| `/workspaces`, `/campaigns`, `/alerts` | 15–50 ms | — |

CLI jobs on the same dataset:

| Job | Time |
|---|---|
| `php scripts/evaluate_alerts.php` (all 103 workspaces; recalculates every campaign's health cache, then alerts) | 8.2 s |
| `CampaignHealthService::refreshStale()` for 41 stale workspaces | 2.4 s |

## Findings and changes

1. **`ReportingService::kpis()` aggregate was a full table scan** (654 ms): the join of `daily_campaign_metrics` to the current `workspace_reporting_periods` row was driven from the 45k-row metrics table. Migration `0009_performance_indexes` adds `workspace_reporting_periods (period_end, period_start, workspace_id)` and `daily_campaign_metrics (workspace_id, reporting_date, campaign_id)`; the optimiser now drives from the ~100 current periods and the query takes 24 ms. Two smaller indexes (`campaigns (workspace_id, status, planned_launch_date)`, `alerts (workspace_id, status)`) cover the campaign list and the sidebar alert badge. The migration is idempotent (checks `information_schema` first) and never drops anything.

2. **Windows: `host = 'localhost'` adds ~2 s to every request.** PDO/mysqlnd first tries IPv6 `::1` and falls back, which measured 2,057 ms per connection versus 16 ms for `127.0.0.1`. With `localhost` every page took ≥ 2.05 s regardless of the work done. The numbers above were measured with the host set to `127.0.0.1`. Recommendation: use `127.0.0.1` in `config/database.php` on Windows/XAMPP (README troubleshooting), or have the app map `localhost` → `127.0.0.1` on Windows.

3. Alert evaluation of every workspace is a background job (~80 ms per workspace including health recalculation). The dashboard only evaluates when the last run is older than 10 minutes and caps it at 25 workspaces per request; with 100+ workspaces run `scripts/evaluate_alerts.php` from cron every 15 minutes so page loads never pay for it.

## Not measured

- Apache/PHP-FPM (only the PHP built-in server was used).
- Calendar regeneration and backup-campaign data in the large dataset (the large mode generates campaigns, forecasts, allocations, daily rows and targets only; milestones, sequences and calendar events are skipped to keep generation fast).
