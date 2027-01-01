# Mobile API

JSON API for the gate app (attendants) and its owner screens (admins). The base URL is `{APP_URL}/api`.

- [Conventions](#conventions)
- [Gate: sign in and out](#gate-sign-in-and-out)
- [Gate: config](#gate-config)
- [Gate: sync](#gate-sync)
- [Gate: find a ticket](#gate-find-a-ticket)
- [Gate: shifts](#gate-shifts)
- [Live channels](#live-channels)
- [Owner screens](#owner-screens)

## Conventions

- Send `Accept: application/json`, and `Content-Type: application/json` with a body.
- Every call except the two logins needs `Authorization: Bearer {token}`. Gate tokens don't open owner endpoints, and owner tokens don't open gate endpoints.
- Times in replies are UTC, ISO 8601. Show them in the branch's `timezone`. Times you send must include a zone: `2027-01-10T08:30:00+05:30`, or `2027-01-10T03:00:00.000Z` from JavaScript's `toISOString()`.
- Saved amounts are strings with two decimals (`"40.00"`), in rupees. Amounts worked out on the spot (`cost`, `stats`, `fee` in the owner's vehicles inside) are numbers.
- Visit and payment ids are UUIDs made on the phone. Never make a new id for a retry.
- Each signed-in user may make 120 requests a minute.

| Status | Meaning | What the app should do |
|---|---|---|
| 401 | The token is missing, or was signed out | Keep unsent rows and ask for sign-in |
| 403 | Switched off, or the wrong kind of token | Keep unsent rows and show `message` |
| 404 | Not found at this branch or business | Show `message` |
| 422 | Something sent was wrong | Show `message`; `errors` has it per field |
| 429 | Too many requests or wrong tries | Wait the seconds in the `Retry-After` header |

```json
{
    "message": "The phone number or PIN is wrong.",
    "errors": { "phone": ["The phone number or PIN is wrong."] }
}
```

## Gate: sign in and out

### `POST /api/login`

`device_id` is an id the app makes once per install, up to 64 characters. Signing in again with the same one replaces the earlier sign-in.

```json
{ "phone": "9000000001", "pin": "1234", "device_id": "3f0c9a52-gate-1" }
```

`201`

```json
{
    "token": "1|7QXUAcCk...",
    "attendant": { "id": 2, "name": "Ravi", "phone": "9000000001", "lot_id": 1 }
}
```

`422` if the number or PIN is wrong, and `403` if the attendant is switched off. `429` after 5 wrong PINs for a number from one network in 15 minutes, or 30 in a day from anywhere. A PIN reset by the admin clears the daily count.

The token lasts until sign-out. The attendant is also signed out when an admin switches them off, moves them to another branch or sets a new PIN.

### `POST /api/logout`

No body. `204`. Works for gate and owner tokens. Sync first: rows still on the phone need a token.

## Gate: config

### `GET /api/config`

Everything needed to issue tickets and price exits offline. Fetch it after sign-in and whenever the phone comes online.

```json
{
    "branch": {
        "id": 1, "name": "Central Station Lot", "address": "Platform 1 side", "timezone": "Asia/Kolkata",
        "token_prefix": "A", "open_ticket_hours": 12, "auto_print": false, "upi_id": null,
        "ticket_key": "00112233445566778899aabbccddeeff", "ticket_url": "https://parking.example.com/t"
    },
    "vehicle_types": [{ "id": 1, "name": "Car", "sort_order": 0 }],
    "rate_rules": [
        {
            "id": 1, "vehicle_type_id": 1, "rule_type": "hourly",
            "first_minutes": 120, "first_fee": "30.00", "per_hour_fee": "10.00", "daily_cap": "150.00",
            "day_fee": null, "grace_minutes": 0, "valid_from": "2026-01-01T04:42:35.000000Z"
        }
    ],
    "server_time": "2027-01-10T06:00:00Z"
}
```

- `vehicle_types` are the ones to offer for a new entry.
- `rate_rules` are newest first. To price an exit, take the first rule for the vehicle type whose `valid_from` is not after the **entry** time. Older rules are included while a vehicle that came in under them is still inside. A type with no rule is free.
- `open_ticket_hours` is the long-stay limit.
- Compare `server_time` with the phone's clock and warn if they differ by more than a few minutes.

**The ticket's QR.** It holds a link the driver can open to see the time and the amount due: `{ticket_url}/{visit id}?s={signature}`. The signature is the first 16 hex characters of the HMAC-SHA256 of the lower-case visit id, with `ticket_key` as the key (used as text, not decoded). With the key above, visit `0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01` gives `346d03e4dbfb6575`. When scanning at an exit, take the visit id from the link's path. Keep `ticket_key` in the phone's secure storage.

**Working out a fee.** Minutes are whole minutes, rounded down. Up to `grace_minutes` is free.

- `per_day`: `day_fee` for every started 24 hours.
- `hourly`: `first_fee` covers the first `first_minutes`, then `per_hour_fee` for every started hour. With a `daily_cap`, each full 24 hours costs the cap, and the rest is charged as a fresh stay, up to the cap.

`app/Services/FeeCalculator.php` is the reference, and `tests/Unit` has worked examples.

## Gate: sync

### `POST /api/sync`

Sends entries and exits in the order they happened, 1 to 200 rows at a time. Use it online too, with a single row. It is safe to send the same rows again after a lost reply.

```json
{
    "rows": [
        {
            "type": "entry",
            "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01",
            "at": "2027-01-10T08:30:00+05:30",
            "lot_id": 1,
            "plate": "TN 01 AB 1234",
            "plate_raw": "TN0IAB1234",
            "vehicle_type_id": 1,
            "token_no": "A1-0001"
        },
        {
            "type": "exit",
            "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01",
            "at": "2027-01-10T11:30:00+05:30",
            "payment_id": "7c2d9b40-1f0e-4f0b-8a51-3f3f0e6f1b01",
            "method": "cash",
            "fee": 40,
            "collected": 40
        }
    ]
}
```

| Field | Rows | Notes |
|---|---|---|
| `type` | both | `entry` or `exit` |
| `id` | both | The visit's UUID, also in the ticket's QR |
| `at` | both | When it happened |
| `lot_id` | entry | The branch it happened at. Save it with the row, in case the attendant is moved before it syncs |
| `plate` | entry | As confirmed by the attendant. Spaces and dashes are dropped; 16 letters and numbers at most |
| `plate_raw` | entry | Optional. What the camera read |
| `vehicle_type_id` | entry | |
| `token_no` | entry | Up to 16 characters. Give each phone its own prefix so offline phones don't clash |
| `payment_id` | exit | A UUID for the payment, also when the stay is free |
| `method` | exit | `cash` or `upi` |
| `fee` | exit | The whole fee for the stay, as the phone worked it out, before taking off an online payment |
| `collected` | exit | What the attendant took: the fee, or `cost.due` if the driver had paid online. Always send it |

`200`, with one result per row in the same order:

```json
{
    "results": [
        {
            "type": "entry", "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01", "status": "applied",
            "visit": { "status": "inside", "token_no": "A1-0001", "plate": "TN01AB1234", "fee": null }
        },
        {
            "type": "exit", "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01", "status": "applied",
            "visit": { "status": "exited", "token_no": "A1-0001", "plate": "TN01AB1234", "fee": "40.00" },
            "fee_mismatch": false, "overpaid": 0
        }
    ]
}
```

| `status` | Meaning | What the app should do |
|---|---|---|
| `applied` | Saved now | Remove the row, and copy `visit` into the phone's own record |
| `duplicate` | Saved by an earlier sync | The same |
| `retry` | Can't be saved yet | Keep the row and send it again later |
| `rejected` | Will never be accepted | Stop sending it and show `message` to the attendant |

`retry` and `rejected` come with a `code` and a `message`:

| `code` | Status | Why |
|---|---|---|
| `clock_ahead` | retry | `at` is more than 5 minutes in the future |
| `unknown_visit` | retry | The entry hasn't arrived yet; it may be on another phone |
| `busy` | retry | Another request was saving the same thing |
| `invalid` | rejected | A field is wrong, or the exit is before the entry |
| `wrong_branch` | rejected | The attendant wasn't working at that branch then |
| `conflict` | rejected | The id belongs to another ticket |
| `already_exited` | rejected | Someone else already let this vehicle out |
| `cancelled` | rejected | An admin cancelled the ticket |

Good to know:

- The server works the fee out again and saves its own. If the phone's was different, `fee_mismatch` is `true` and the admin can see it.
- **Online payments.** At an exit, call `GET /api/visits/lookup` when there is a connection, as the driver may have paid from the ticket page: with `cost.due` at 0 show "Paid", otherwise take only `cost.due`. Without a connection, take the full fee unless the driver's page shows it paid.
- `overpaid` is how much more than the fee was received, for example when an offline phone took cash for a ticket already paid online. Tell the attendant, and the admin sees it on the visit.
- If two phones used the same token number, the second gets a suffix. Show `visit.token_no` from the reply. The QR still works, as it holds the id.
- A new entry for a plate that is still inside closes the older ticket with no charge (`closed_no_exit`). An exit that arrives later for that ticket still counts.

## Gate: find a ticket

### `GET /api/visits/lookup?plate=TN02CD5678` or `?id={uuid}`

For a vehicle this phone didn't let in. Only the attendant's own branch is searched. A plate finds the open ticket. An id from a QR finds its ticket in any state, so the app can say "already exited"; `cost` is then `null`.

```json
{
    "visit": {
        "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a02", "lot_id": 1, "plate": "TN02CD5678", "token_no": "A1-0002",
        "vehicle_type_id": 1, "vehicle_type": "Car", "status": "inside", "entry_at": "2027-01-10T03:00:00.000000Z",
        "exit_at": null, "fee": null, "entry_by": "Ravi"
    },
    "cost": {
        "minutes": 180,
        "fee": 40,
        "paid": 30,
        "due": 10,
        "lines": [{ "label": "First 2 h", "amount": 30 }, { "label": "1 extra hour at ₹10", "amount": 10 }]
    }
}
```

`status` is `inside`, `exited`, `closed_no_exit` or `cancelled`. `cost.paid` is what the driver already paid from the ticket page, and `cost.due` is what is left to take. `cost.fee` and `cost.due` are `null` when the vehicle type has no rate. `404` if nothing is found.

## Gate: first screen

Both only read the attendant's own branch.

### `GET /api/home`

How full the branch is, and the last four vehicles in or out, newest first.

```json
{
    "capacity": 60,
    "open_ticket_hours": 24,
    "inside": 42,
    "long_stays": 2,
    "recent": [
        { "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a02", "plate": "TN02CD5678", "token_no": "A1-0002", "kind": "out", "vehicle_type": "Car", "fee": "40.00", "at": "2027-01-10T06:00:00.000000Z" }
    ]
}
```

`capacity` is `null` when the admin has not set one. `kind` is `in` or `out`. `long_stays` counts vehicles inside for more than `open_ticket_hours`.

### `GET /api/visits/inside?search=5678`

The 20 vehicles that have been inside the longest. `search` is optional: part of a plate or token, where spaces and dashes don't matter.

```json
{
    "visits": [
        {
            "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a02", "plate": "TN02CD5678", "token_no": "A1-0002", "entry_at": "2027-01-10T03:00:00.000000Z",
            "branch": "Central", "timezone": "Asia/Kolkata", "vehicle_type": "Car", "attendant": "Ravi",
            "minutes": 180, "fee": 40, "long_stay": false
        }
    ]
}
```

`fee` is the whole fee so far. Look the ticket up before taking money, because part of it may be paid online.

## Gate: shifts

Payments join the shift that was open when they were taken, even if they sync after it ended.

### `GET /api/shift`

The open shift with its totals so far, or `{ "shift": null }`.

### `POST /api/shifts`

Starts a shift. No body. `201`, or `200` with the shift that is already open.

### `POST /api/shifts/{id}/end`

Ends the shift with the cash counted. **Sync first**, so the expected cash is right. Sending it again with the same cash is safe, and the cash can be corrected until an admin has checked the shift.

```json
{ "cash_handed_over": 35 }
```

`200`; all three calls return a shift in this form:

```json
{
    "shift": {
        "id": 1, "lot_id": 1, "started_at": "2027-01-10T02:00:00.000000Z", "ended_at": "2027-01-10T06:00:00.000000Z",
        "cash_handed_over": "35.00", "difference": "-5.00", "checked_at": null,
        "cash_expected": "40.00", "upi_total": "0.00"
    }
}
```

`difference` is the cash handed over minus the cash expected, so a shortage is negative.

## Live channels

The WebSocket server speaks the Pusher protocol (Laravel Reverb). Use `pusher-js` or Laravel Echo with the key in `REVERB_APP_KEY` and the public host and port (the `VITE_REVERB_*` values), and the token for channel sign-in.

### `POST /api/broadcasting/auth`

Called by the library, with `socket_id` and `channel_name`.

| Channel | Who | For |
|---|---|---|
| `presence-branch.{lot_id}` | The branch's attendants, and admins | Join it while the gate app is open, so the admin sees who is online |
| `private-organisation.{organisation_id}` | Admins | `lot.activity` events on every entry, exit and correction; reload the screen when one arrives |

## Owner screens

### `POST /api/owner/login`

The email and password used on the admin website. Five tries a minute. Changing the password signs the app out.

```json
{ "email": "admin@example.com", "password": "...", "device_id": "3f0c9a52-owner-1" }
```

`201`

```json
{
    "token": "2|V6YmSTwz...",
    "owner": { "id": 1, "name": "Demo Admin", "email": "admin@example.com", "organisation_id": 1 },
    "organisation": "Demo Parking Services",
    "branches": [{ "id": 1, "name": "Central Station Lot", "timezone": "Asia/Kolkata", "active": true }]
}
```

All the calls below take an optional `?branch={id}`. Lists come 20 to a page with `?page=`, and carry `data`, `current_page`, `last_page` and `total`.

### `GET /api/owner/today`

```json
{
    "stats": { "inside": 1, "todayEntries": 2, "cash": 40, "upi": 0 },
    "byAttendant": [{ "id": 2, "name": "Ravi", "total": "40.00", "exits": 1 }],
    "recent": [
        {
            "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a02", "plate": "TN02CD5678", "token_no": "A1-0002",
            "entry_at": "2027-01-10T03:00:00.000000Z", "status": "inside", "fee": null,
            "lot": { "id": 1, "name": "Central Station Lot" }, "vehicle_type": { "id": 1, "name": "Car" }, "entry_user": { "id": 2, "name": "Ravi" }
        }
    ],
    "alerts": [
        {
            "id": 1, "name": "Central Station Lot", "capacity": 200, "open_ticket_hours": 12,
            "inside": 185, "nearly_full": true, "full": false, "long_stays": 3
        }
    ]
}
```

### `GET /api/owner/inside`

Open tickets, longest stay first, with the fee so far.

```json
{
    "visits": {
        "current_page": 1, "last_page": 1, "total": 1,
        "data": [
            {
                "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a02", "plate": "TN02CD5678", "token_no": "A1-0002",
                "entry_at": "2027-01-10T03:00:00.000000Z", "branch": "Central Station Lot", "timezone": "Asia/Kolkata",
                "vehicle_type": "Car", "attendant": "Ravi", "minutes": 180, "fee": 40, "long_stay": false
            }
        ]
    },
    "inside": 1,
    "longStays": 0
}
```

### `GET /api/owner/history`

Filters, all optional: `plate` (how it starts), `status`, `from` and `to` (`YYYY-MM-DD`, both included). With no plate or dates it covers the last 7 days, and `recentOnly` is `true`.

```json
{
    "visits": {
        "current_page": 1, "last_page": 1, "total": 1,
        "data": [
            {
                "id": "0b8f3c1e-5d0a-4c55-9a53-1f6f5f0c7a01", "plate": "TN01AB1234", "token_no": "A1-0001",
                "entry_at": "2027-01-10T03:00:00.000000Z", "left_at": "2027-01-10T06:00:00.000000Z", "minutes": 180,
                "fee": "40.00", "status": "exited", "branch": "Central Station Lot", "timezone": "Asia/Kolkata", "vehicle_type": "Car"
            }
        ]
    },
    "plate": null,
    "from": null,
    "recentOnly": true
}
```

### `GET /api/owner/attendants`

```json
{
    "attendants": {
        "current_page": 1, "last_page": 1, "total": 1,
        "data": [
            {
                "id": 2, "name": "Ravi", "phone": "9000000001", "active": true, "lot_id": 1,
                "lot": { "id": 1, "name": "Central Station Lot" },
                "open_shift": { "id": 1, "user_id": 2, "started_at": "2027-01-10T02:00:00.000000Z", "cash_so_far": "40.00" }
            }
        ]
    }
}
```

### `PATCH /api/owner/attendants/{attendant}`

Switches someone on or off. Switching off signs their phones out.

```json
{ "active": false, "end_shift": true }
```

```json
{ "attendant": { "id": 2, "name": "Ravi", "active": false }, "cash_to_hand_over": "40.00" }
```

`422` with an error on `shift` if they have an open shift and `end_shift` isn't `true`: ask the owner, then send it again with `end_shift`. `cash_to_hand_over` is `null` when no shift was ended.
