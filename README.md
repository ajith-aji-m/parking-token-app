# Parking Token App: backend and admin web app

Replaces the parking notebook with a phone. Attendants scan a plate and issue a token at entry, the app works out the fee at exit, and the admin sees every branch, attendant and rupee from one dashboard.

This repo holds the **Laravel backend and the admin web app**. The Android gate app (React Native) comes later and will talk to the same backend through an API.

| Part | Choice |
|---|---|
| Backend | Laravel 13, PHP 8.3+ |
| Admin web app | Inertia.js 2 + React 19 + TypeScript, Tailwind CSS 4, shadcn/ui |
| Database | PostgreSQL 16 |
| Cache, sessions, queues | Redis (phpredis) |
| Realtime | Laravel Reverb (WebSockets) + Laravel Echo |
| Tests | PHPUnit against a real Postgres test database |

More detail: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) (how it is built) and [docs/PLAN.md](docs/PLAN.md) (the module-by-module build plan with progress).

## Branches

- `main`: stable. Only merged into on purpose.
- `staging`: all day-to-day work happens here.

## What works today

- Admin sign-up creates the business (organisation) and its admin. Only active admins can sign in to the web app; attendants are blocked from it.
- **Business settings**: Settings > Business lets the admin edit the business name and phone.
- **Branches**: add, edit, open/close each parking spot with capacity, token prefix, long-stay alert hours, auto-print and UPI ID. New branches get Bike, Car, Auto and Heavy vehicle types. Each branch has a detail page with today's numbers (from midnight in the branch's time zone), its attendants with what each collected today, and its rates.
- **Attendants**: add with name, 10-digit mobile and 4-digit PIN, assign or move to a branch, reset PIN, switch off (with a confirm step) and on. An attendant with an open shift can only be switched off by ending the shift too, which totals its cash and UPI. An activity report shows, per attendant and date range, vehicles entered and exited, cash and GPay/UPI collected and time signed in, for one branch or all.
- **Rates**: per branch and vehicle type, hourly (first period, per extra hour, daily cap, free minutes) or a fixed fee per day. Saving keeps the old rule, so cars already inside keep their rate. Each rate shows a fee preview, and a "Try a stay" box shows what every type pays for any hours and minutes. All rates can be copied from one branch to another. Vehicle types can be added, renamed, reordered and switched off; a switched-off type isn't offered at the gate, and its past visits stay.
- **Today dashboard**: vehicles inside, entries today, cash and GPay/UPI today, collection by attendant and latest entries, filterable by branch, updating live over Reverb. A panel lists attendants connected from the gate app (empty until the app exists). "Needs attention" appears when a branch is 90% full or has stays past its limit.
- **Vehicles inside**: every open ticket at one or all branches, longest stay first, with time in, attendant and the fee so far. Stays past the branch's limit are highlighted. Updates live as vehicles come and go.
- **History**: find visits by the start of a plate, dates, branch and status. Shows the last 7 days until you search. Each plate opens its visit: times, attendants, fee, payments and every change made to it. The admin can correct a plate, close a forgotten ticket with no charge or cancel a mistaken entry, always with a reason. An open visit shows what it would cost now and how that adds up.
- **Shifts**: what each attendant should hand over, by branch and day. The admin enters the cash counted, sees if it is short or over, and marks the shift checked.
- **Payments**: every payment by branch, method and date, with cash and UPI totals per branch per day.
- **Reports**: cash and UPI collected per day or month, as a chart and per branch, the busiest hours of the day, and vehicles that stayed past the limit. Any report can be downloaded as Excel (with every payment) or PDF; the file is made on the queue and kept for a week.
- **Gate app API** ([docs/API.md](docs/API.md)): attendants sign in with phone, PIN and device id and get a token. Wrong PINs are limited, and switching someone off, moving them or changing their PIN signs their phone out. `GET /api/config` gives the phone its branch, vehicle types and rates. `POST /api/sync` takes entries and exits recorded offline, as often as needed, and answers row by row. `GET /api/visits/lookup` finds a ticket by plate or QR with its cost so far. Attendants start a shift and end it with a cash count from the phone. Admins sign in with their email and password for the owner screens: today, vehicles inside, history and staff on/off.
- **Attendant page** (`/gate`): the gate on any phone browser, until the Android app exists. Attendants sign in with phone and PIN, start a shift, point the camera at the vehicle to scan the plate (read on the phone, then checked by the attendant against its photo) or type it, hand over a token with a QR, and let vehicles out by QR or search with cash or UPI. Entries and exits made without a connection are kept and sent later. The camera needs `https://` or `localhost`. The first `npm run build` downloads the scanner's two models (16 MB, checked by hash) to `public/ocr`; each phone loads about 19 MB once.
- **Ticket page**: the QR on a slip opens a page, without signing in, with the time in, time so far and amount due now. The link is signed, so tickets can't be guessed. The driver can pay there by UPI through Razorpay, and the gate then takes only what is left.
- Full data model for the next modules: visits (entries and exits), payments, shifts, attendant sessions and the audit log.
- Gate logic in `App\Services\VisitService`: entry, exit with fee and payment, forgotten-ticket close on re-entry, idempotent on the phone's UUID.
- Every admin change (business details, branch, attendant, rate) is written to the audit log. The Audit log page shows who changed what in plain words, by person, kind of change and date.

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `redis` (phpredis), `pcntl`, `intl` and `zip` extensions
- Composer 2
- Node 20+ and npm
- PostgreSQL 14+ (16 recommended)
- Redis 6+

## Setup

```bash
git clone git@github.com:ajith-aji-m/parking-token-app.git
cd parking-token-app
git checkout staging

composer install
npm install

cp .env.example .env
php artisan key:generate
```

### 1. PostgreSQL

Create a user and two databases, one for the app and one for tests:

```bash
sudo -u postgres psql -c "CREATE USER parking WITH PASSWORD 'secret' CREATEDB;"
sudo -u postgres psql -c "CREATE DATABASE parking OWNER parking;"
sudo -u postgres psql -c "CREATE DATABASE parking_test OWNER parking;"
```

The matching `.env` lines (already in `.env.example`):

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=parking
DB_USERNAME=parking
DB_PASSWORD=secret
```

### 2. Redis

Start Redis (`redis-server`, `brew services start redis` or your system service). Sessions, cache and queues all use it:

```dotenv
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

No phpredis extension? Run `composer require predis/predis` and set `REDIS_CLIENT=predis`.

### 3. Reverb (WebSockets)

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=parking
REVERB_APP_KEY=parking-key
REVERB_APP_SECRET=parking-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Use your own random key and secret outside local development. The `VITE_` values are baked into the frontend build, so rebuild after changing them.

### 4. Database tables and demo data

```bash
php artisan migrate --seed
```

The seeder creates a demo business with two branches, three attendants, rates for every vehicle type and a day of entries, exits and payments.

- Admin login: `admin@example.com` / `password`
- Attendant PIN (for the mobile app later): `1234`

Use `php artisan migrate:fresh --seed` to start over.

## Running it

Four processes. In development, run each in its own terminal:

```bash
php artisan serve                 # web app on http://localhost:8000
npm run dev                       # Vite dev server with hot reload
php artisan reverb:start          # WebSocket server on :8080
php artisan queue:work redis      # sends broadcasts and other queued jobs
```

Or all at once with `composer dev` (see `composer.json`).

Broadcast events are queued, so **the dashboard only updates live while the queue worker and Reverb are running**.

### See the live dashboard move

With all four processes running and the dashboard open in a browser:

```bash
php artisan parking:simulate --count=10 --delay=2
```

It plays entries and exits through the real `VisitService`. The "Live" dot turns green when the dashboard is connected, and the numbers change as events arrive.

### Test on a phone

The phone needs `https://` for the camera, so use a tunnel such as VS Code's to port 8000:

1. In `.env` set `APP_DEBUG=false`, `TRUSTED_PROXIES=127.0.0.1`, `VITE_REVERB_HOST` to the tunnel's host name, `VITE_REVERB_PORT=443` and `VITE_REVERB_SCHEME=https`.
2. Run `npm run build` (again after each frontend change), then `composer tunnel` instead of `composer dev`.
3. Open the tunnel's address on the phone, with `/gate` for attendants. Anyone with a public tunnel's address can reach the app, so change the demo passwords and stop it when you are done.

## Tests and checks

```bash
php artisan test          # PHPUnit, uses the parking_test Postgres database (see phpunit.xml)
./vendor/bin/pint         # PHP code style
npx tsc --noEmit          # TypeScript
npm run lint              # ESLint
npm run build             # production frontend build
```

## Production

See [docs/DEPLOY.md](docs/DEPLOY.md): Nginx, PHP-FPM, Supervisor for the queue and Reverb, TLS, updates and backups.

## Project layout

```
app/
  Enums/                  Role, VisitStatus, PaymentMethod, RuleType
  Events/LotActivity.php  realtime gate event (Reverb)
  Http/Controllers/Admin/ Dashboard, Branch, Attendant, Rate, VehicleType, Visit, Shift, Payment, Report, AuditLog
  Http/Controllers/Api/   endpoints for the gate app
  Http/Middleware/        EnsureUserIsAdmin, EnsureUserIsAttendant, EnsureUserIsOwner
  Jobs/                   MakeReportExport
  Models/                 Organisation, Lot (branch), User, VehicleType, RateRule,
                          Visit, Payment, Shift, AttendantSession, AuditLog
  Services/               FeeCalculator, VisitService, ShiftService, AttendantService, AttendantAccess,
                          OwnerAccess, TodaySummary, BranchAlerts,
                          VehicleTypeService, RateService, GateConfig, GateSync, VehiclesInside, VisitHistory,
                          PaymentReport, StayReport, ReportRange, ReportFile,
                          AttendantActivityReport, AuditLogger, AuditTrail
database/migrations/      full data model
resources/js/pages/       dashboard, branches/*, attendants/*, rates/*, visits/*, shifts/*, payments/*, reports/*, audit/*
routes/api.php            gate app routes
routes/web.php            admin routes, routes/channels.php for Reverb
docs/                     ARCHITECTURE.md, API.md, DEPLOY.md, PLAN.md
.claude/commands/         Claude Code slash commands (/next-task)
```

## Working with Claude Code

The build plan in `docs/PLAN.md` is split into modules with ordered tasks. In Claude Code, run:

```
/next-task          # pick up the next task in the plan, build it, mark it done
/next-task M8.2     # run one specific task
```

The command marks the task in progress, builds it, runs the checks, marks it done with a note, and commits to `staging`. See `.claude/commands/next-task.md`.
