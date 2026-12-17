# Time API

## Overview

Time endpoints clock workers in and out and manage the punch-clock module (included in every WinProx plan). Clock Point QR binds **one phone per worker**. API clock-in uses source `api` and **does not** bind a phone.

## Endpoints

### List work shifts

`GET /time/work-shifts`

**Required Ability:** `time:read`

### Clock in

`POST /time/clock-in`

**Required Ability:** `time:write`

Does **not** bind `workers.clock_device_id`. Use this for integrations, not as a substitute for Clock Point QR identity.

**Body:**

```json
{
  "worker_id": 1,
  "clock_point_id": 2
}
```

### Clock out

`POST /time/clock-out`

**Required Ability:** `time:write`

Same body as clock-in.

### Release bound clock device

`POST /time/workers/{worker}/release-clock-device`

**Required Ability:** `time:write`

Clears the phone bound to a worker so they can clock in on a new device via Clock Point QR. Same Action as Personen → Teams and the team-leader portal control.

**Example:**

```bash
curl -X POST "https://your-domain.com/api/v1/time/workers/1/release-clock-device" \
  -H "Authorization: Bearer your-token"
```

### Roster (planned shifts)

Planned time is separate from punched `WorkShift`. Publishing does not send CIAO/RSZ events.

`GET /time/schedule?week_start=2026-09-14&team_id=`

**Required Ability:** `time:read`

`PUT /time/schedule`

**Required Ability:** `time:write`

Body: `week_start`, optional `period` (`week` default, or `month`), `worker_ids`, `cells` (`worker_id`, `date`, `raw` code or `07:00-15:00`, max 192 characters; multi-block days as `07:00-10:00 · 18:00-20:00`). Full visible week or month snapshot.

The server first locks a match when a block matches exactly one shift and that shift matches only that block, even if the text order crosses. The remaining blocks use the largest non-crossing match, ordered by start time then id. A kept shift is not rewritten: it retains its id, note, break, status and, for the same code, its custom times. Only unmatched blocks are replaced as draft. When two remaining matches are equally large, the earliest shift is kept. Identical codes are not unique, so they fall through to that rule: the text does not show a swap, and the server does not perform one. If a cell contains fewer blocks with the same text than there are matching shifts, and those shifts differ (times, note, break or status), the save is refused with `422` and cell error `time.schedule.errors.ambiguous_blocks`; choose the block to remove in the day editor. A free-time block matches only the same start and end, so `13:00-15:00` replaces `12:00-14:00` with a new draft. Sending the `display` value from `GET /time/schedule` back unchanged therefore changes nothing. Retyping the same shift-type code keeps the custom times of the matched shift; clear the cell to reset. `keep` is ignored by the API.

`POST /time/schedule/copy` — all-or-nothing copy to another week; refused if the target week already has shifts.

`POST /time/schedule/publish` — marks the visible week (or month if `period=month`) as published.

Shift types: `GET/POST /time/shift-types`, `PATCH /time/shift-types/{id}`, `POST /time/shift-types/{id}/active`. The body may include `is_replacement_pool`. Omitting it on update keeps the stored value. A sick type is never in the pool. A work type may also send six glide times (`glide_in_start`, `glide_in_end`, `glide_break_start`, `glide_break_end`, `glide_out_start`, `glide_out_end`), all set or all empty. Omitting them on update keeps the stored windows. The windows do not change planned minutes or clock punches. Webhook `time.shift_type.saved` includes the same fields. `PATCH` may also send `apply_to_planned_from` (Y-m-d, today or later): planned shifts of that type from that date get the new hours, break and glide windows, become draft, and a restore point is recorded first. Shifts that would overlap another block of the same worker are skipped and listed in `planned.skipped`. Webhook `time.shift_type.hours_applied`.

Overtime checkpoints (start of time registration with an opening balance, payout, correction):
`GET /time/workers/{id}/balance-checkpoints` returns `balance_minutes` (balance with time off in lieu after today already deducted, as the Total column), `balance_today_minutes` (balance up to and including today, without time off in lieu still to come; `null` when the active checkpoint is after today) and `checkpoints` (newest first).
`POST /time/workers/{id}/balance-checkpoints` with `date` (Y-m-d), `reason` (`start`, `payout`, `correction`), `balance_minutes` (may be negative) and optional `description`. The balance applies from the start of that day and counting continues from there; earlier days no longer count. One checkpoint per day (posting again updates it), one `start` per worker, and no other checkpoint on or before the start (422). A payout or correction returns `calculated_minutes`, the balance just before it.
`DELETE /time/balance-checkpoints/{id}`. Admin or employee who can see the worker; roster module required.
`GET /time/workers/{id}/overtime-days?month=1..12` (`time:read`) returns the build-up of one month of this year: `start_minutes` (balance before the month, or the checkpoint if it falls in that month, see `checkpoint`), `days` with `date`, `worked_minutes`, `planned_minutes` (negative), `recup_minutes` (negative), `net_minutes`, `balance_minutes` (running) and `future` (time off still to come, already counted), and `end_minutes` (= the balance today).
`GET /time/workers/{id}/overtime-today` (`time:read`) explains the balance up to and including today: `start_minutes` (balance at the start of this year, or the checkpoint of this year, see `checkpoint`), `months` (each past month of this year with `month`, `worked_minutes`, `planned_minutes`, `recup_minutes`, `net_minutes` and running `balance_minutes`), `days` (this month up to today, same fields with `date`), `today_minutes` (= `balance_today_minutes`; `null` and no lines when the active checkpoint is after today), `future_recup_minutes` (time off in lieu after today, negative) and `total_minutes` (= `balance_minutes`).
`POST /time/balance-checkpoints/batch` with `date`, `reason`, optional `description` and `rows` (max 500) of `{worker_id, balance_minutes}`: one checkpoint per row with a shared `batch_id`. Workers who already have a checkpoint on that day are skipped, not overwritten. One invalid row saves nothing (422, error under `rows.{worker_id}`). Returns `batch_id`, `saved` and `skipped` (worker ids).
`DELETE /time/balance-checkpoints/batch/{batch_id}` deletes every checkpoint of the batch and returns `deleted`. The caller must be allowed to manage every worker in the batch.

Payroll codes (the customer's own code per absence day; WinProx does no payroll calculation):
`GET /time/payroll-codes` (`time:read`, optional `kind` and `active_only`) returns `required_from` and `codes` (`id`, `code`, `label`, `kind`, `is_active`, `sort_order`, `description`).
`POST /time/payroll-codes` and `PATCH /time/payroll-codes/{id}` with `code` (max 16, letters, digits and `. _ / -`, unique per organisation), `label` (max 80), `kind` (`work`, `leave`, `recup`, `sick`, `other`) and optional `description` and `sort_order`. Once a code is used, its code and kind are fixed (422).
`POST /time/payroll-codes/{id}/active` with `is_active`. A used code cannot be deleted, only deactivated.
`PUT /time/payroll-codes/required-from` with `required_from` (Y-m-d or null). From that day every absence day needs a code.
Shift types accept `default_payroll_code_id` (an active code of the same kind); omitting it on update keeps the stored value.
`POST /time/schedule/payroll-codes` (`time:write`) with `assignments` (1–500) of `{planned_shift_id, payroll_code_id}` sets the code on roster days, also in the past. Only the code changes, not the status. The code must be active and of the same kind as the day. Returns `count` (days changed).
`GET /time/schedule` includes `payroll_code_id` and `missing_code` per block.

Webhooks: `time.schedule.saved`, `time.schedule.copied`, `time.schedule.published`, `time.shift_type.saved`, `time.shift_type.hours_applied`, `time.balance_checkpoint.saved`, `time.balance_checkpoint.deleted`, `time.payroll_code.saved`, `time.schedule.payroll_codes_set`.
