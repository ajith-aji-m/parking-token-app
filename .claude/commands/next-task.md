---
description: Pick the next task from docs/PLAN.md in order, build it, and record progress
argument-hint: "[task id, e.g. M5.2] (optional)"
---

You are working on the parking token app (Laravel 13 + Inertia + React + Postgres + Redis + Reverb). Run exactly one task from the build plan and keep the plan's progress accurate.

## 1. Read the current state

1. Read `CLAUDE.md`, `docs/PLAN.md` and `docs/ARCHITECTURE.md`.
2. Run `git status` and `git branch --show-current`. Work only on `staging`. If you are on another branch, or the working tree has changes you did not make, stop and ask before going further.
3. Run `git pull --ff-only origin staging` if a remote exists.

## 2. Pick the task

- If `$ARGUMENTS` names a task id (like `M5.2`), take that task.
- Otherwise, if any task is marked `[~]`, resume the first one. It was left unfinished.
- Otherwise, take the first `[ ]` task, going through modules in order (M1, M2, ...) and tasks top to bottom, skipping any module whose **Depends on** modules still have open `[ ]` or `[~]` tasks.
- If nothing is left, say so and stop.

Say in one line which task you picked and why.

## 3. Mark it in progress

Change its marker from `[ ]` to `[~]` in `docs/PLAN.md` and update the "Current focus" line. Save the file before writing any code.

## 4. Build it

- Follow the module's "Starts at" files and the layers in `docs/ARCHITECTURE.md`: business rules in `app/Services`, thin controllers, scoped to the admin's organisation, Inertia pages in `resources/js/pages`.
- Keep it fast: eager load, paginate, select only needed columns, index any new hot column, queue slow work.
- Write or update tests for the task's "done" condition. Tests run on the `parking_test` Postgres database.
- If the task turns out bigger than one sitting, split it: finish a part, add the rest as new `[ ]` tasks right below it with ids like `M5.2a`, and say so.

## 5. Check

Run all of these and fix anything that fails:

```bash
php artisan test
./vendor/bin/pint --test
npx tsc --noEmit
npm run build
```

If a check still fails and you can't fix it, leave the task `[~]`, add a short note after it saying what blocks it, and stop.

## 6. Mark it done

1. Change `[~]` to `[x]` and add `(YYYY-MM-DD: what was built, N tests)` after the task.
2. Add one line at the top of the "Progress log" section.
3. Move "Current focus" to the next open task.
4. Update `README.md` ("What works today") and `docs/ARCHITECTURE.md` if the task changed setup, layout, the data model or a flow.

## 7. Commit

Commit everything on `staging` with a message that starts with the task id, for example `M5.2: Vehicles inside page`. Push to `origin staging` if the remote exists. Never push to `main` or merge into it unless asked.

## 8. Report

Finish with three short lines: what was built, the test count, and the next task in the plan.
