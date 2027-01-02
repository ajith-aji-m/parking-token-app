# Architecture

How the parking token backend and admin web app are built, and how the mobile gate app will fit in. For setup, see the [README](../README.md). For what to build next, see [PLAN.md](PLAN.md).

## The system at a glance

```
 Android gate app (React Native, later)          Admin web app (this repo)
 ┌──────────────────────────────┐                ┌──────────────────────────────┐
 │ scan plate (ML Kit, offline) │                │ Inertia + React pages        │
 │ SQLite queue, print queue    │                │ Today · Branches · Staff ·   │
 │ token prefix per phone       │                │ Rates · (History, Reports)   │
 └──────────────┬───────────────┘                └──────────────┬───────────────┘
                │ HTTPS JSON, Sanctum token                     │ Inertia requests (session)
                │ bulk sync of UUID rows                        │ + Echo WebSocket (Reverb)
                ▼                                               ▼
 ┌────────────────────────────────────────────────────────────────────────────────┐
 │ Laravel 13                                                                     │
 │  routes/api.php (M8)        routes/web.php            routes/channels.php      │
 │  Api controllers            Admin controllers         private organisation.{id}│
 │            └──────────────┬──────────┘                                         │
 │                    Services: VisitService · FeeCalculator · AuditLogger · …    │
 │                    Models (Eloquent) · Enums                                   │
 │                    Events: LotActivity (ShouldBroadcast, after commit)         │
 └───────┬───────────────────────────────┬─────────────────────────┬──────────────┘
         ▼                               ▼                         ▼
   PostgreSQL 16                  Redis (cache, sessions,     Reverb WebSocket server
   (source of truth)              queues)  ── queue:work ──▶  (pushes to dashboards)
```

## Layers

| Layer | Where | Rule |
|---|---|---|
| Routes | `routes/web.php`, `routes/channels.php`, `routes/api.php` | Thin. Web routes sit behind `auth` + `admin` middleware, gate routes behind `auth:sanctum` + `attendant`, owner routes behind `auth:sanctum` + `owner`. |
| Controllers | `app/Http/Controllers/Admin/*`, `Api/*` | Validate, scope to the admin's organisation, call a service, return an Inertia page or JSON. No fee maths here. |
| Services | `app/Services` | All business rules. Shared by the web app, the API and console commands. |
| Models | `app/Models` | Relations, casts, small query scopes. No business rules. |
| Enums | `app/Enums` | `Role`, `VisitStatus`, `PaymentMethod`, `RuleType`. Stored as strings. |
| Events | `app/Events` | `LotActivity` is queued and broadcast after the database commit. |
| Frontend | `resources/js` | One React page per Inertia component in `pages/`; shared UI in `components/`. |

### Services

- **FeeCalculator**: pure maths, no database. Hourly rules (first period fee, per started extra hour, optional daily cap per 24 h block, free minutes) and per-day rules. `breakdown` explains a fee as lines that add up to it. The mobile app will mirror this logic so it can price an exit offline; the server re-checks on sync.
- **VisitService**: the gate rules. `recordEntry` (normalises the plate, closes a forgotten open ticket for the same plate with no charge, issues a token if the phone didn't send one), `recordExit` (locks the row, prices it with the rule valid at time in, records the payment against the open shift), and the admin's `closeNoExit`, `cancel` (both only while inside) and `correctPlate`, which each need a reason. Every write is idempotent on the phone-made UUID, so a retried sync never makes duplicates.
- **ShiftService**: `start` opens a shift at the attendant's branch, or returns the one already open. `recordCash` saves the cash handed over and the difference (handed over minus expected, so a shortage is negative) until the shift is checked. `check` records the admin's count and signs the shift off. `end` locks the shift, totals its cash and UPI from its payments and audits it. Ending an ended shift changes nothing.
- **AttendantService**: `switchOn` and `switchOff`. Switching off is refused while the attendant has an open shift at any branch, unless the admin ends it in the same step. It also signs their phones out.
- **AttendantAccess**: gate app sign-in and sign-out. One token and one open `attendant_sessions` row per phone; signing in again on a phone replaces its earlier sign-in. Wrong PINs are limited to 5 per number and network in 15 minutes and 30 per number a day from anywhere; a PIN reset clears the daily count.
- **RateService**: `change` adds a new rule from now on and audits it; `copy` does that for every switched-on type of another branch, matching types by name (ignoring case), adding missing ones and skipping rates that are already the same.
- **VehicleTypeService**: add, rename, reorder and switch a branch's vehicle types on or off. Types are never deleted. The gate offers only `VehicleType::active()` types, but the server still accepts an entry with a switched-off one, so a late sync from an offline phone isn't lost.
- **TodaySummary**: the figures on Today. The day starts at midnight in each branch's own time zone.
- **BranchAlerts**: branches that are 90% full or more, or hold vehicles past their long-stay limit.
- **VehiclesInside**: a page of open tickets, longest stay first, with each branch's own long-stay limit. Fees come from `VisitService::feesSoFar`, which takes the rules from `OrganisationCache` and picks them the same way an exit does.
- **OwnerAccess**: owner sign-in for the app, limited to 5 tries a minute per email and network.
- **VisitHistory**: visits by plate prefix, time-in range, branch and status, newest first.
- **PaymentReport**: payments in a date range, and totals per day or month and branch, where a day is the branch's own day.
- **StayReport**: entries by hour of the branch's day, and stays past each branch's limit. Cancelled entries don't count.
- **ReportRange**: the days or months a report covers, shared by the page and its export.
- **ReportFile**: writes a report to Excel (openspout, read in chunks) or PDF (dompdf). `MakeReportExport` runs it on the queue for a `report_exports` row, and the page checks every 2 seconds until it is ready. Files sit on the private disk, and `model:prune` removes them after 7 days.
- **OrganisationCache**: each organisation's branches and rate rules, kept in Redis for lists and filters. Saving a `Lot` or `RateRule` model clears it once the change is committed, so change them through the models, not with bulk updates. Exits are always priced from the database.
- **AuditTrail**: reads the audit log back in plain words. A new action needs a name in `AuditTrail::ACTIONS`.
- **AuditLogger**: one row per change, with who, what field, old and new value.
- **AttendantActivityReport**: per attendant and time range, vehicles entered and exited, cash and UPI collected, and minutes signed in (each session clipped to the range). One grouped query per figure for all matching attendants; only the attendant list is paginated. Days are midnight to midnight in the branch's time zone.
- Visit and payment times are converted to UTC before saving, because Eloquent drops a Carbon's offset when it writes a timestamp.

## Modules

Each module is a vertical slice: migration, model, service, controller, page and tests. The order and status live in [PLAN.md](PLAN.md).

| # | Module | Entry point | Depends on |
|---|---|---|---|
| M1 | Foundation and auth | `bootstrap/app.php`, `EnsureUserIsAdmin`, `RegisteredUserController` | none |
| M2 | Organisations and branches | `BranchController` (index, show, create, edit), `Settings/OrganisationController`, `pages/branches/*`, `pages/settings/business.tsx` | M1 |
| M3 | Attendants | `AttendantController`, `pages/attendants/*` | M2 |
| M4 | Vehicle types and rates | `RateController`, `VehicleTypeController`, `FeeCalculator`, `pages/rates/index.tsx` | M2 |
| M5 | Visits (entries and exits) | `VisitService`, `VisitController`, `pages/visits/*`, `Visit` | M3, M4 |
| M6 | Payments and shifts | `Payment`, `Shift`, shift service | M5 |
| M7 | Realtime | `LotActivity`, `routes/channels.php`, `resources/js/lib/echo.ts` | M5 |
| M8 | Mobile API and sync | `routes/api.php`, Sanctum | M5, M6 |
| M9 | Reports and audit | report queries, queued exports | M5, M6 |
| M10 | Ticket QR and pay from slip | public ticket page, payment gateway | M6, M8 |
| M11 | Gate app | `pages/gate.tsx` in the browser; Android: separate React Native project | M8 |
| M12 | Performance, CI and deploy | GitHub Actions, Supervisor, caching | all |

## Data model

Eleven tables. Money is `decimal(10,2)` in rupees. Times are stored in UTC (`timestamptz` for gate times) and shown in the branch's time zone (default `Asia/Kolkata`).

```
organisations 1─* lots (branches) 1─* vehicle_types 1─* rate_rules
      │                │
      └─* users ───────┘ (attendant.lot_id = their branch; admin has lot_id null)
                       │
                lots 1─* visits (uuid) 1─* payments (uuid)
                lots 1─* shifts 1─* payments
                users 1─* attendant_sessions
organisations 1─* audit_logs
```

| Table | Purpose and key points |
|---|---|
| `organisations` | The admin's business. Every query in the admin app is scoped to the signed-in admin's `organisation_id`. |
| `lots` | One branch / parking spot: capacity, time zone, `token_prefix`, `open_ticket_hours`, `auto_print`, `upi_id`, `ticket_key` (signs ticket links, never shown in the admin app), `active`. |
| `users` | Admins (email + password, web) and attendants (phone + 4-digit PIN hash, mobile). `role`, `active`, `lot_id`. |
| `attendant_sessions` | One row per mobile login and logout, for duty hours. |
| `vehicle_types` | Per branch, ordered: Bike, Car, Auto, Heavy plus any the admin adds. |
| `rate_rules` | Never edited in place. A new rule gets `valid_from = now()`; a visit is priced by the newest rule with `valid_from <= entry_at`. |
| `visits` | UUID made on the phone. `plate` (confirmed) and `plate_raw` (what the reader saw), token, who and when for entry and exit, `minutes`, `fee`, `status` (`inside`, `exited`, `closed_no_exit`, `cancelled`), close fields, `synced_at`. |
| `payments` | UUID. Separate from visits so part payments and refunds work later. `method`: `cash`, `upi`, `online`. Linked to the attendant's open shift. |
| `online_orders` | One Razorpay order per try to pay from a ticket page: visit, amount, order id, `paid_at`. |
| `shifts` | Shift cash check: `cash_expected` (sum of cash payments), `cash_handed_over`, `upi_total`, `difference`, who checked it. |
| `audit_logs` | Every plate edit, close, cancel, fee change and admin change, with a `reason` for changes to a visit. |

### Indexes on hot paths

- `visits (lot_id, plate) WHERE status = 'inside'`: a Postgres partial index for the open-ticket check and the live "vehicles inside" list. It stays small because only cars inside are in it.
- `visits (lot_id, status)`, `(lot_id, plate varchar_pattern_ops)` (exact and prefix plate search), `(lot_id, entry_at)`, `(entry_user_id, entry_at)`, `(exit_user_id, exit_at)`, unique `(lot_id, token_no)`.
- `payments (lot_id, paid_at)`, `(user_id, paid_at)`, `(shift_id)`, `(visit_id)`.
- `shifts (user_id) WHERE ended_at IS NULL`: a unique partial index, so an attendant can only have one open shift.
- `shifts (lot_id, started_at)`, `(lot_id, user_id, started_at)`, `attendant_sessions (lot_id, user_id, login_at)`, `rate_rules (lot_id, vehicle_type_id, valid_from)`.

## Speed rules

The goal is that nothing is slow anywhere, at the gate or on the dashboard.

1. **No N+1 queries.** Lists use `with()` and `withCount()`; the dashboard is a handful of aggregate queries on indexed columns.
2. **Paginate every list** (15 to 20 rows) and select only the columns the page needs.
3. **Partial reloads.** When a live event arrives, the dashboard asks Inertia for only `stats`, `byAttendant` and `recent`, debounced to 400 ms so a rush at the gate becomes one request.
4. **Queue anything slow.** Broadcasts are queued (`ShouldBroadcast`) and sent after the commit (`ShouldDispatchAfterCommit`). Exports and SMS will be queued too.
5. **Redis** for sessions, cache and queues. Branches and rate rules are cached per organisation. Cache config, routes and events in production with `php artisan optimize`.
6. **Code-split frontend.** Each page is its own chunk; the WebSocket client loads only on pages that use it.
7. **Idempotent writes.** UUIDs from the phone mean the API can retry without locking or duplicate checks across tables.

`QueryCountTest` checks that no page runs more queries when there is more data. Add each new page to its list.

## Realtime flow

```
VisitService::recordEntry / recordExit / closeNoExit
   └─ event(LotActivity)         (after DB commit, pushed to the Redis queue)
        └─ queue:work            (broadcasts to Reverb)
             └─ Reverb           (private channel organisation.{id}, event "lot.activity")
                  └─ Echo in hooks/use-live-updates.ts (Today, Vehicles inside)
                       └─ router.reload({ only: [...] })   (one debounced partial reload)
```

Channel auth is in `routes/channels.php`: only an active admin of that organisation can join. Attendants and other businesses get a 403.

Each branch also has a presence channel, `branch.{id}`. Its active attendants join from the gate app and the organisation's admins join to watch, which fills "Attendants online now" on Today (`components/online-attendants.tsx`).

## Security and access

- The admin web app is behind `auth` + `admin` middleware. Attendants and switched-off admins are signed out and sent to the login page.
- Login only accepts `role = admin` and `active = true`.
- Every controller scopes reads and writes to the admin's organisation; a branch or attendant from another organisation returns 404.
- PINs and passwords are hashed. Attendant PINs never leave the server.
- Admin changes to branches, attendants and rates are written to `audit_logs`.

**Attendant page**: `/gate` (`pages/gate.tsx`, `components/gate/*`) is a client of the same gate API as the Android app, with a token in the browser's storage and no admin session. `lib/gate.ts` keeps each entry and exit with its UUID until `/api/sync` has accepted it, so sending again is safe. The plate scanner runs on the phone and no picture leaves it: `lib/plate-worker.ts` finds the plate in the camera picture with one small model and reads it with another (ONNX Runtime, in a worker), `lib/plate-math.ts` straightens it, splits two-line plates and allows only Indian plate formats, and `lib/plate.ts` accepts a plate when two pictures agree. `scripts/get-plate-reader.mjs` puts the files in `public/ocr` before each build; raise `CACHE` in the worker when one of them changes. `/gate` sends cross-origin isolation headers so the models can use several processor cores.

**Ticket page**: `/t/{visit}?s={signature}` is the only public page that shows a visit. `TicketLink` signs the visit id with the branch's `ticket_key`, which attendants' phones also hold so they can print links offline. A wrong signature and an unsynced ticket both return the same 404. It is rate limited, not cached and not indexed.

**Paying from the ticket page**: `POST /t/{visit}/order` makes a Razorpay order for what is due now (the browser never sends an amount), Razorpay Checkout takes the payment, and `POST /t/{visit}/verify` checks Razorpay's signature against our own order. `POST /webhooks/payments` does the same from Razorpay's side if the page was closed. Both end in `OnlinePayments::record`, which locks the visit as an exit does and saves each payment once (`payments.gateway_ref` is unique). Online payments belong to no shift. Only `RazorpayGateway` talks to Razorpay. Its keys are in `.env` and belong to one business, `RAZORPAY_ORGANISATION_ID`; other businesses' tickets don't offer online payment.

## Mobile API and offline sync

Requests and replies are in [API.md](API.md).

- **Auth**: `POST /api/login` with phone + PIN + device id returns a Sanctum token and opens an `attendant_sessions` row; switched-off attendants are refused. `POST /api/logout` closes it. `POST /api/broadcasting/auth` lets the token join its own branch's presence channel.
- **Config**: `GET /api/config` returns the attendant's branch, vehicle types, current rate rules and token prefix, so the phone can work and price exits offline. Older rules are included while a vehicle that came in under them is still inside. Built by `GateConfig`.
- **Sync**: `POST /api/sync` takes up to 200 entries and exits with phone-made UUIDs in the order they happened; an exit carries its payment. `GateSync` applies each row in its own transaction through `VisitService` and answers `applied`, `duplicate`, `retry` or `rejected` for each.
  - The server's fee is the one saved. If the phone showed another, the visit's audit log gets `visit.fee_mismatch`.
  - A payment joins the shift it was taken in, even one that has ended or been checked, and that shift is totalled again (`shift.late_payment`).
  - An entry older than the open ticket for the same plate is itself the forgotten one and is closed. An exit for a ticket closed with no charge still counts; an admin's cancel does not give way.
  - Rows are accepted for the attendant's branch, or the one they were signed in to at the time.
  - Someone switched off can't sync. To get what is left on their phone, switch them on, let it sync and switch them off again.
- **Lookup**: `GET /api/visits/lookup` finds an open visit by plate, or any visit by the QR's UUID, for exits at another gate of the same branch.
- **Shifts**: `GET /api/shift` is the open shift with its totals so far, `POST /api/shifts` starts one, and `POST /api/shifts/{id}/end` ends it with the cash handed over and returns the difference. The phone should sync before ending a shift.
- **Owner screens**: `/api/owner/*` for admins: `login` (email and password), `today`, `inside`, `history`, `attendants`, and `PATCH attendants/{id}` to switch someone on or off. They use the same services as the web pages. Changing or resetting the password signs the app out.
- Rate limits per device, and every API route checks that the attendant's branch matches the visit's branch.

## Frontend

- Inertia 2 + React 19 + TypeScript, Tailwind 4 and shadcn/ui components in `resources/js/components/ui`.
- Palette (Iris and Mango): iris violet-blue sidebar, header and Exit (`--brand-iris`), deep orange primary buttons with white text (`--primary` / `--brand-orange`), mango for small highlights (`--brand-mango`), lilac-white surfaces, and a deep iris dark mode. Colours are CSS variables in `resources/css/app.css`.
- Type: Sora for text and amounts, JetBrains Mono for number plates (Bunny Fonts, loaded in `app.blade.php`).
- Logo: `components/parking-mark.tsx` (app tile) and `app-logo-icon.tsx` (the P alone); `public/favicon.svg` matches.
- Motion: `pt-*` classes in `app.css`. Only transform and opacity move, 150-250 ms, with a strong ease-out; screens fade up, the token slip slides in, the camera shows a scan line, and the gate page opens with a short splash once per browser session. `prefers-reduced-motion` turns it all into plain fades and stops loops.
- Charts use `components/column-chart.tsx` with `--chart-1` and `--chart-2`, which were checked for contrast and colour blindness in light and dark mode.
- Shared pieces: `AdminPage` (layout, title, flash message), `PageHeader`, `BranchPicker`, `Pagination`, `FormField`.
- Routes are called by name with Ziggy's `route()` helper.
