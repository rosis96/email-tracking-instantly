# Test report

Environment:
- Windows 11, PHP 8.4.27 CLI and built-in server (`php -S … router.php`)
- MariaDB 10.4.32 (XAMPP)
- Chrome, for the visual and JavaScript checks

Date: 30 Nov 2026.

## Automated

| Check | Result |
|---|---|
| `php -l` on all 180 PHP files | **0 errors** |
| `php scripts/migrate.php`, run twice | 1st run: 9 migrations applied. 2nd run: "No pending migrations, seeded 0". |
| `php tests/run.php` | **71 passed, 0 failed, 0 skipped** (14 test files, unit + integration on a temporary `_test` database) |

The tests cover:
- **Forecasts:** the worked example (9,800 / 196 / 39.2 / 13.72 → ≈14), capacity-limited plans, allocations, every scenario, milestones
- **Reverse forecast:** ≈7,143 reachable, attended and qualified targets, invalid rates
- **Capacity:** overlap conflicts, reservations not double-counted, disconnection mid-campaign
- **Leads:** clamps, runway N/A, stage order, bottleneck, allocation guard
- **Metrics:** blank vs zero, weighted ≠ averaged, duplicate submit upserts, the team member's 3-day window
- **Reporting periods:** anchor 15 across a year boundary, pauses, crossing months
- **Snapshots:** delta, duplicate (+0), negative needs a reason, refuse earlier dates
- **Expectations and projections:** pauses, lag mode, milestones, Methods A and B, insufficient data, zero positives, late-period cut-off
- **Health:** boundaries at 100 / 85 / 65, sub-check reasons
- **Meetings:** reschedules, post-campaign attribution, aggregate vs individual source
- **Alerts:** dedupe (plus the database unique index), auto-resolve, dismissal rules, deadlines
- **Permissions:** the full matrix on assigned and unassigned workspaces
- **Migrations:** run twice with existing data, row counts unchanged; login throttling; audit diffs
- **Backups:** an inactive backup doesn't count, the recommendation's 7 criteria
- **Calendar:** links and idempotent regeneration
- **Reports:** archived workspaces included, weighted totals

## HTTP and browser workflows

No list of "workflows 1–31" was provided with the prompt, so the 31 below are reconstructed from the operating loop (section 1) and the phase acceptance checks (section 17). Each was run against the local server with the scratch scripts `smoke.py`, `flow.py` and `perm.py`, or in Chrome.

| # | Workflow | Result |
|---|---|---|
| 1 | Fresh install creates the database, migrations, defaults and the first admin, then writes the lock | Passed |
| 2 | Second installer/migration run changes nothing; `/install` returns 404 after install | Passed |
| 3 | Login / logout; the 6th bad login is locked; deactivated users are refused | Passed (integration test + HTTP) |
| 4 | Team Member gets 403 on Settings, Users, Planner, an unassigned workspace and workspace creation (AJAX returns `{error}`) | Passed |
| 5 | Dark mode persists across sessions; preferences save | Passed |
| 6 | Temporary password forces a change at first login | Passed |
| 7 | Create a workspace (custom billing cycle) and its periods; set a commitment; a change without a reason is rejected; the old row is kept | Passed |
| 8 | Create a campaign; an end date before the start is rejected | Passed |
| 9 | Add a sending batch past warm-up end → "Readiness Confirmation Required"; it isn't counted until confirmed | Passed |
| 10 | Confirm readiness; capacity counts from the warm-up end | Passed |
| 11 | Allocation before warm-up end rejected; overlapping allocation rejected with the conflicting date | Passed |
| 12 | Lead batch: uploaded > approved rejected; accepted as a correction with a reason; over-allocation of leads blocked | Passed |
| 13 | Forecast: save → submit → approve (v1 = Original); editing after approval creates draft v2 | Passed (planner fork, HTTP) |
| 14 | Live preview reproduces the worked example; the server recalculates on save | Passed |
| 15 | Target planner ≈7,143; "Create campaign plan from this" makes a campaign plus a draft forecast | Passed |
| 16 | Daily grid bulk save: per-row results, per-cell errors; a correction needs a reason | Passed (HTTP); the grid renders in Chrome with no console errors |
| 17 | Snapshot mode: preview shows previous / new / delta; a negative needs a reason; re-submitting adds 0 | Passed (HTTP) |
| 18 | Blank stays "Not reported" in the grid, history and totals | Passed |
| 19 | Meetings: record, attend/qualify, reschedule (single record, count +1) | Passed |
| 20 | Expected vs Actual and projection cards with sample size, pp variances, "x of y days reported" | Passed (Chrome) |
| 21 | Health and sub-check reasons on campaign and workspace; demo workspaces On Track / At Risk / Critical | Passed |
| 22 | Backup: create, checklist to 80%, evaluate criteria (pass/fail list), approve, confirm launch → active, reservation becomes an allocation | Passed |
| 23 | A backup can't be activated through a plain status change | Passed |
| 24 | Alerts: evaluation, no duplicates, auto-resolve, bulk acknowledge, assign, resolve with notes, dismiss, task from alert | Passed (integration test + HTTP) |
| 25 | Critical alert notifies its owner (bell) | Passed (integration test) |
| 26 | Calendar month / week / timeline / list, manual event, events link to records | Passed (Chrome + HTTP) |
| 27 | Dashboard KPIs, workspace table and 8 charts with real queries and empty states | Passed (Chrome, no console errors) |
| 28 | Historical reports by dimension, weighted, archived included; CSV with a UTF-8 BOM; print layout | Passed (HTTP; BOM written in `Response::csv`) |
| 29 | Activity Log with JSON diff; non-admins scoped to their workspaces | Passed |
| 30 | Demo data enable / remove; large dataset dashboard in 0.15–0.23 s (see PERFORMANCE.md) | Passed |
| 31 | Every page passes a keyboard-only walkthrough | **Not run in full.** Focus rings, skip link, Esc to close the panel/modal, tab order in forms and Tab/Enter in the daily grid exist, but no complete keyboard-only pass of every page was performed. |

## Not run and why

- **Apache / XAMPP subdirectory install:** XAMPP's Apache on this machine runs PHP 8.0, which is below the required 8.1. Subdirectory support (runtime base URL, `RewriteRule` relative to the folder) was not exercised on Apache.
- **Opening the CSV in Excel:** not tested. Excel isn't available here; the BOM and quoting were verified in code and in the response.
- **Full keyboard-only walkthrough:** see #31.
- **Real-browser interaction depth:** the Daily grid, Planner, Calendar, Dashboard and Backups were opened in Chrome with no console errors, but not every interaction was clicked through (e.g. grid Tab/Enter movement, collapsing column groups, the snapshot review panel).
