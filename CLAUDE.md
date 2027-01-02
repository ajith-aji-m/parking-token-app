# Parking token app

Laravel 13 backend + admin web app (Inertia 2, React 19, TypeScript, Tailwind 4, shadcn/ui). PostgreSQL 16, Redis for cache/sessions/queues, Reverb for WebSockets.

- Plan and progress: `docs/PLAN.md`. Run `/next-task` to do the next task in order.
- Architecture, data model, realtime flow: `docs/ARCHITECTURE.md`.
- Setup: `README.md`.

## Rules

- Work on the `staging` branch. `main` is stable; never push or merge to it unless asked.
- Business rules live in `app/Services` (`VisitService`, `FeeCalculator`, `AuditLogger`). Controllers stay thin.
- Every admin query is scoped to `$request->user()->organisation_id`. Another organisation's record returns 404.
- Admin changes to branches, attendants, rates and visits go through `AuditLogger`.
- Visits and payments use UUIDs made on the phone; writes must stay idempotent.
- Money is `decimal(10,2)` rupees. Times are stored in UTC and shown in the branch time zone.
- Keep it fast: eager load, paginate lists, select needed columns, index hot columns, queue slow work and broadcasts.
- Colours come from CSS variables in `resources/css/app.css` (iris `--brand-iris`, orange `--primary` with white text, mango `--brand-mango` for small highlights). Don't hard-code new colours.
- Motion: use the `pt-*` classes in `app.css` (transform and opacity only, 150-250 ms). Every animation has a reduced-motion fallback there.

## Checks before a commit

```bash
php artisan test && ./vendor/bin/pint --test && npx tsc --noEmit && npm run build
```
