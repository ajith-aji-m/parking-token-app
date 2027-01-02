# Build plan and progress

This file drives the work. The `/next-task` Claude Code command reads it, takes the next task in order, marks it in progress, builds it, and marks it done. Update it by hand too whenever you finish something yourself.

## How to read it

- Status markers: `[ ]` not started · `[~]` in progress · `[x]` done · `[-]` dropped or moved
- Modules run in order (M1, M2, ...). Inside a module, tasks run top to bottom.
- A module can start only when every module in its **Depends on** line is done, or its remaining tasks are marked `[-]`.
- Each task names what "done" means. A task is done only when its checks pass: `php artisan test`, `./vendor/bin/pint --test`, `npx tsc --noEmit`, `npm run build`.
- When a task is done, add the date and a one-line note after it, like `(2026-12-30: added X, 4 tests)`.
- Work on the `staging` branch. One commit per task, message starting with the task id, e.g. `M5.2: Vehicles inside page`.

Current focus: **M11** Android app, a separate project. M12.1 waits for a GitHub permission.

---

## M1 Foundation and auth
Starts at: `bootstrap/app.php`, `app/Http/Middleware/EnsureUserIsAdmin.php`, `app/Http/Controllers/Auth/*`
Depends on: none

- [x] M1.1 Laravel 13 with Inertia + React + TypeScript starter, Postgres, Redis sessions/cache/queues (2026-12-30)
- [x] M1.2 Roles (`admin`, `attendant`) and `active` flag on users; web login accepts active admins only (2026-12-30)
- [x] M1.3 Sign-up creates the organisation and its admin (2026-12-30)
- [x] M1.4 Teal + yellow + white theme, Parking Token logo and sidebar (2026-12-30)
- [x] M1.5 Seeders with a demo business, two branches, attendants, rates and a day of visits (2026-12-30)

## M2 Organisations and branches
Starts at: `app/Http/Controllers/Admin/BranchController.php`, `resources/js/pages/branches/*`
Depends on: M1

- [x] M2.1 Branch list (search, paginated, inside-now and attendant counts), add and edit forms with validation (2026-12-30)
- [x] M2.2 New branch gets Bike, Car, Auto and Heavy vehicle types; changes go to the audit log (2026-12-30)
- [x] M2.3 Organisation settings page: business name and phone. Done when the admin can edit them and a test covers it. (2026-12-30: Settings > Business page, phone cleanup and check, audit log, 6 tests)
- [x] M2.4 Branch detail page: today's numbers, its attendants, its rates in one place. Done when it loads with at most 6 queries (assert in a test). (2026-12-30: /branches/{id} with today's figures from the branch's own midnight, attendants with today's collection and signed-in dot, rates; 6 queries; visit times now saved as UTC; 5 tests)

## M3 Attendants
Starts at: `app/Http/Controllers/Admin/AttendantController.php`, `resources/js/pages/attendants/*`
Depends on: M2

- [x] M3.1 Add, edit, move between branches, reset PIN, switch off with a confirm dialog and switch on (2026-12-30)
- [x] M3.2 Branch filter and search by name or phone (2026-12-30)
- [x] M3.3 Attendant activity report: pick attendant, branch and date range; show vehicles entered and exited, cash and UPI collected, and login hours from `attendant_sessions`. Paginated, one aggregate query per figure. (2026-12-30: /attendants/activity with branch, attendant and date filters in the branch's time zone, last 7 days by default; `AttendantActivityReport` service, one grouped query per figure, sign-in time clipped to the range; 7 tests)
- [x] M3.4 Block switching off an attendant who has an open shift unless the admin also ends the shift. Done when the dialog explains it and a test covers both paths. (2027-01-01: switching off is refused while a shift is open at any branch; the dialog shows the shift's start and cash and offers "End shift and switch off"; `AttendantService` and `ShiftService::end` with cash and UPI totals, audited; 4 tests)

## M4 Vehicle types and rates
Starts at: `app/Http/Controllers/Admin/RateController.php`, `app/Services/FeeCalculator.php`, `resources/js/pages/rates/index.tsx`
Depends on: M2

- [x] M4.1 Hourly and per-day rules with first period, per extra hour, daily cap and free minutes; old rules kept (2026-12-30)
- [x] M4.2 Fee preview for sample stays on each rate (2026-12-30)
- [x] M4.3 Add a vehicle type to a branch (2026-12-30)
- [x] M4.4 Rename, reorder and switch off a vehicle type (switched-off types vanish from the gate app, history stays). (2027-01-01: move up and down, rename, switch off with a confirm step and on, all on the Rates page; `VehicleTypeService`, audited; `VehicleType::active()` is what the gate offers; 6 tests)
- [x] M4.5 "Try a stay" box on the Rates page: type hours and minutes, see the fee from the server's `FeeCalculator`. (2027-01-01: one box shows the fee for every switched-on type; partial reload of `stay` from `?hours=&minutes=`, up to 720 h; 2 tests)
- [x] M4.6 Copy all rates from one branch to another. (2027-01-01: "Copy rates" on the Rates page, into the branch on screen; types matched by name, missing ones added, same rates skipped, old rules kept; `RateService`, audited; 2 tests)

## M5 Visits (entries and exits)
Starts at: `app/Services/VisitService.php`, `app/Models/Visit.php`
Depends on: M3, M4

- [x] M5.1 `VisitService`: entry, exit with fee and payment, forgotten-ticket close on re-entry, idempotent on UUID, tests (2026-12-30)
- [x] M5.2 Vehicles inside page: live list per branch with plate, type, time in, attendant and fee so far; long stays past `open_ticket_hours` highlighted. Paginated, uses the partial index. (2027-01-01: /visits/inside for one or all branches, longest stay first, refreshes every minute; `VehiclesInside` service, `VisitService::feesSoFar` prices a page in one query; fixed query count; on 200k rows Postgres picks `visits_lot_status_idx` over the partial index, under 0.1 ms; 4 tests)
- [x] M5.3 History page: search by plate (prefix match) or date range, filters for branch and status, paginated. (2027-01-01: /visits/history, last 7 days by default, a plate alone searches all dates; `VisitHistory` service; plate index now serves prefix search; wide tables no longer make pages scroll sideways on phones; 5 tests)
- [x] M5.4 Visit detail page: entry and exit times and attendants, fee, payments and the audit trail for that visit. (2027-01-01: /visits/{id}, linked from every plate on Today, Vehicles inside and History; 3 tests)
- [x] M5.5 Admin actions on a visit: correct the plate, close with no charge, cancel. Each writes to the audit log and needs a reason. (2027-01-01: buttons on the visit page; close and cancel only while inside, a plate can't be corrected to one already inside the branch; `audit_logs.reason` added; 7 tests)
- [x] M5.6 "Calculate extra hours" helper: what an open ticket would cost up to now, shown only, no payment. (2027-01-01: "If it left now" on an open visit's page, with first period, extra hours and daily cap as lines; `FeeCalculator::breakdown`; 3 tests)

## M6 Payments and shifts
Starts at: `app/Models/Payment.php`, `app/Models/Shift.php`, new `app/Services/ShiftService.php`
Depends on: M5

- [x] M6.1 `ShiftService`: start shift, end shift (`end` exists since M3.4: computes cash expected and UPI total from payments), record cash handed over and the difference. Tests. (2027-01-01: `start` is safe to repeat, one open shift per attendant enforced by a unique index; `recordCash` can be corrected until the shift is checked; all audited; 5 tests)
- [x] M6.2 Shift cash check page: list shifts by branch and date with expected, handed over and difference; admin marks a shift checked. (2027-01-01: /shifts by branch and the day a shift started; the admin enters the cash counted and it is final once checked; open shifts show their totals so far; 5 tests)
- [x] M6.3 Payments list with Cash / UPI filter and daily totals per branch. (2027-01-01: /payments with branch, method and date filters, up to 31 days; totals per branch's own day; `PaymentReport` service; 3 tests)

## M7 Realtime
Starts at: `app/Events/LotActivity.php`, `routes/channels.php`, `resources/js/lib/echo.ts`
Depends on: M5

- [x] M7.1 Reverb + Echo, private `organisation.{id}` channel with auth, live Today dashboard, `parking:simulate` command (2026-12-30)
- [x] M7.2 Live updates on the Vehicles inside page (after M5.2). (2027-01-01: shared `useLiveUpdates` hook and `LiveDot`, also used by Today; checked in two browser tabs, 1 to 3 s)
- [x] M7.3 Show which attendants are online now (presence channel per branch, joined by the mobile app). (2027-01-01: `branch.{id}` presence channel and a panel on Today, checked with a simulated phone; real phones join once M8.1 and M11 exist, 1 test)
- [x] M7.4 Alert on the dashboard when a branch is near capacity or a ticket passes its long-stay limit. (2027-01-01: `BranchAlerts` and a "Needs attention" panel, from 90% full, live and rechecked every 5 minutes, 3 tests)

## M8 Mobile API and sync
Starts at: new `routes/api.php`, `app/Http/Controllers/Api/*`
Depends on: M5, M6

- [x] M8.1 Install Sanctum (`php artisan install:api`). Attendant login with phone + PIN + device id returns a token and opens an `attendant_sessions` row; logout closes it; the token must also authorise the `branch.{id}` presence channel (`/broadcasting/auth` uses web sessions today); switched-off attendants refused; rate limited. (2027-01-01: `AttendantAccess`, `/api/login`, `/api/logout`, `/api/broadcasting/auth`; switching off, moving or a new PIN signs the phone out; checked against the running app, 6 tests)
- [x] M8.2 `GET /api/config`: branch, vehicle types (switched-on only, `VehicleType::active()`), current rate rules, token prefix, UPI ID, auto-print. (2027-01-01: `GateConfig`; also sends older rates that open tickets still need, 3 tests)
- [x] M8.3 `POST /api/sync`: batch of entries, exits and payments with UUIDs, applied in order through `VisitService`; returns per-row results; server recalculates fees and flags mismatches. A payment that syncs after its shift has ended must still join that shift and update its totals (today `recordExit` only looks for an open shift). An attendant moved to another branch may still hold unsynced rows from the old one; decide how those are accepted. Idempotency tests. (2027-01-01: `GateSync`; an exit row carries its payment; late payments re-total the shift, late entries and exits no longer close or lose the wrong ticket, token clashes get a suffix, rows from before a move are accepted; checked with 5 parallel senders, 9 tests)
- [x] M8.4 Lookup: open visit by plate or by visit UUID from the QR, scoped to the attendant's branch. (2027-01-01: `GET /api/visits/lookup`, with the cost so far; a QR also finds a used ticket so the phone can say why, 3 tests)
- [x] M8.5 Shift endpoints: start, end with cash count. (2027-01-01: `/api/shift`, `/api/shifts`, `/api/shifts/{id}/end`, safe to send twice, 3 tests)
- [x] M8.6 Owner endpoints for the app's owner screens: today, vehicles inside, history, staff on/off. (2027-01-01: `/api/owner/*` with the admin's email and password, sharing services with the web pages, 5 tests)
- [x] M8.7 API documentation in `docs/API.md` with request and response examples. (2027-01-01: examples taken from real replies; a test fails if an endpoint is missing from it)

## M9 Reports and audit
Starts at: new `app/Http/Controllers/Admin/ReportController.php`
Depends on: M5, M6

- [x] M9.1 Daily and monthly totals per branch, by Cash and UPI. (2027-01-01: Reports page with a chart, totals by branch and by day or month, 2 tests)
- [x] M9.2 Busiest hours chart and long-stay vehicles. (2027-01-01: `StayReport`, two more sections on Reports, 2 tests)
- [x] M9.3 Export to Excel and PDF as a queued job, with a download link when ready. (2027-01-01: `ReportFile` on the queue, files kept 7 days; 60,000 payments took 5 s; `composer dev` no longer stops its worker after 60 s, 4 tests)
- [x] M9.4 Audit log page: filter by user, action and date. (2027-01-01: `AuditTrail` shows every change in plain words; a test fails if a new action has no name, 4 tests)

## M10 Ticket QR and pay from slip
Starts at: new public route `/t/{visit}` (signed URL)
Depends on: M6, M8

- [x] M10.1 Public ticket page: time in, time so far, amount due now. Signed URL, no login. (2027-01-01: `/t/{visit}?s=…` signed with a key per branch that phones get in their config, so QR codes work offline; refreshes every minute; linked from the visit page, 4 tests)
- [x] M10.2 Pay by UPI through a payment gateway (pick provider first; check fees), webhook marks the visit paid. (2027-01-01: Razorpay Checkout on the ticket page, UPI only: the server sets the amount, checks the signature, and a signed webhook covers a closed page; an exit takes only what is left. Keys in `.env`, for one business. Tried in test mode with the mock bank; the webhook still needs a public address, 9 tests)
- [x] M10.3 Exit scan shows Paid, or only the extra amount if the driver stayed longer. (2027-01-01: ticket lookup returns `paid` and `due`; a synced exit saves only what was left, or what an offline phone really took, and reports any overpayment, 4 tests)

## M11 Android gate app
Starts at: separate React Native project (Expo dev build)
Depends on: M8

- [x] M11.0 The gate in a phone browser, before the Android app, in the prototype's design. (2027-01-01: `/gate`: sign in, shift, entry with a plate scan read on the phone, token with QR and SMS, exit by QR or search with cash or UPI, unsent rows kept offline; `GET /api/home` and `/api/visits/inside`, 3 tests. The scanner was tried only on drawn plates; finding a vehicle to let out needs a connection)
- [x] M11.0a Faster plate scan in the browser: find the plate anywhere in the picture, also from a distance. (2027-01-01: a plate finder and PP-OCR replace Tesseract. On 17 readable plates in public photos of Indian vehicles: 14 read correctly, Tesseract 5. A new entry opens the camera, and the plate's photo is shown beside the number. Not yet timed on a real phone)
- [ ] M11.1 Plate-read spike: camera + ML Kit, test 50 real plates, record accuracy.
- [ ] M11.2 Sign in, entry scan with edit, token with QR, exit with fee and Cash / GPay.
- [ ] M11.3 SQLite queue and background sync, print queue, per-phone token prefix.
- [ ] M11.4 Owner screens for admins.

## M12 Performance, CI and deploy
Starts at: `.github/workflows/`, `docs/DEPLOY.md`
Depends on: none (can run alongside)

- [~] M12.1 GitHub Actions: Postgres + Redis services, `composer install`, `npm ci`, tests, Pint, tsc, build on every push to `staging` and pull request to `main`. (Blocked: the workflow is written, on the local branch `ci-workflow`, but GitHub refuses the push until the sign-in has the `workflow` permission: `gh auth refresh -h github.com -s workflow`. It has not run on GitHub yet.)
- [x] M12.2 Query-count tests for the dashboard and every list page (fail on N+1). (2027-01-01: `QueryCountTest` loads every admin page and owner screen with a little and with four times the data, and fails if the queries grow or pass 20; a new page must be added to it, 23 tests)
- [x] M12.3 Cache branch options and rate rules per organisation in Redis, cleared on change. (2027-01-01: `OrganisationCache` keeps each organisation's branches and rate rules in Redis, cleared once a change is committed; exits are still priced from the database, 5 tests)
- [x] M12.4 Deploy guide: Nginx, PHP-FPM, Supervisor for queue and Reverb, TLS for WebSockets, `php artisan optimize`. (2027-01-01: `docs/DEPLOY.md` for one Ubuntu server, with updates, backups and fault finding; the production install, caches and private Reverb were tried in a copy, the Nginx and Supervisor files have not been run yet)

---

## Progress log

Newest first. `/next-task` adds one line per finished task.

- 2027-01-02: New look (Iris and Mango): iris and deep-orange palette with day and night, Sora and JetBrains Mono, P logo and favicon, gate splash and loaders, Entry/Exit switch, light motion on the gate page and admin pages (pt-* classes, reduced-motion safe). 219 tests pass.
- 2027-01-01: M11.0a Plate scan from a distance. 219 tests pass.
- 2027-01-01: M11.0 Attendant page in the browser with a plate scanner. 219 tests pass.
- 2027-01-01: M10.3 Exit after an online payment. M10 done. 216 tests pass.
- 2027-01-01: M10.2 Pay from the ticket page with Razorpay. 212 tests pass.
- 2027-01-01: M12.4 Deploy guide. 203 tests pass.
- 2027-01-01: M12.3 Branches and rate rules cached. 203 tests pass.
- 2027-01-01: M12.2 Query-count tests for every page. 198 tests pass.
- 2027-01-01: M10.1 Public ticket page. 175 tests pass.
- 2027-01-01: M9.4 Audit log page. M9 done. 171 tests pass.
- 2027-01-01: M9.3 Excel and PDF report export. 167 tests pass.
- 2027-01-01: M9.2 Busiest hours and long stays. 163 tests pass.
- 2027-01-01: M9.1 Reports page with daily and monthly totals. 161 tests pass.
- 2027-01-01: M8.7 API documentation. M8 done. 159 tests pass.
- 2027-01-01: M8.6 Owner endpoints for the app. 158 tests pass.
- 2027-01-01: Fix: Today started at midnight UTC (5:30 am in India), now at midnight in the branch's time zone. 153 tests pass.
- 2027-01-01: M8.5 Shift endpoints for the gate app. 152 tests pass.
- 2027-01-01: M8.4 Gate lookup by plate or QR. 149 tests pass.
- 2027-01-01: M8.3 Offline sync for the gate app. 146 tests pass.
- 2027-01-01: M8.2 Gate app config endpoint. 137 tests pass.
- 2027-01-01: M8.1 Attendant login for the gate app. 134 tests pass.
- 2027-01-01: M7.4 Nearly-full and long-stay alerts on Today. M7 done. 128 tests pass.
- 2027-01-01: M7.3 Attendants online now on Today. 125 tests pass.
- 2027-01-01: M7.2 Vehicles inside updates live. 124 tests pass.
- 2027-01-01: M6.3 Payments list with daily totals per branch. M6 done. 124 tests pass.
- 2027-01-01: M6.2 Shift cash check page. 121 tests pass.
- 2027-01-01: M6.1 ShiftService: start, end, cash handed over and difference. 116 tests pass.
- 2027-01-01: M5.6 Cost so far on an open visit, line by line. M5 done. 111 tests pass.
- 2027-01-01: M5.5 Correct a plate, close with no charge or cancel a visit, each with a reason. 108 tests pass.
- 2027-01-01: M5.4 Visit detail page with payments and audit trail. 101 tests pass.
- 2027-01-01: M5.3 History page with plate, date, branch and status search. 98 tests pass.
- 2027-01-01: M5.2 Vehicles inside page with fee so far and long stays. 93 tests pass.
- 2027-01-01: M4.6 Copy rates between branches. M4 done. 89 tests pass.
- 2027-01-01: M4.5 "Try a stay" box on the Rates page. 87 tests pass.
- 2027-01-01: M4.4 Rename, reorder and switch off vehicle types on the Rates page. 85 tests pass.
- 2027-01-01: M3.4 Switching off an attendant with an open shift also ends the shift. 79 tests pass.
- 2026-12-30: M3.3 Attendant activity report (entries, exits, cash, UPI, signed-in time). 75 tests pass.
- 2026-12-30: M2.4 Branch detail page (6 queries), plus a fix so phone times with an offset are saved as UTC. 68 tests pass.
- 2026-12-30: M2.3 Business settings page (name and phone, audited). 63 tests pass.
- 2026-12-30: Milestone 1 done: M1, M2.1–2.2, M3.1–3.2, M4.1–4.3, M5.1, M7.1. 57 tests pass.
