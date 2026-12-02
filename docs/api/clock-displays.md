# Clock displays (device API)

Endpoints for a paired clock screen (D1 / D1S) on a Clock Point. Not part of the Sanctum API.

## Auth

```http
X-WinProx-Clock-Key: wpclk_…
```

Or `Authorization: Bearer wpclk_…`. A missing, unknown or revoked key returns `401` and the screen falls back to pairing. A key of a screen linked to a room (not a Clock Point) also gets `401` on the worker routes below.

## `GET /api/v1/time/clock-displays/workers`

Throttle: 30 per minute. Active workers the Clock Point may show: same tenant, and on that location (linked to it, linked to no location, or in a team that clocks everywhere). Tenant-wide for a Clock Point without location and for Checkmate tenants.

```json
{
  "workers": [
    {
      "id": 42,
      "first_name": "Inge",
      "last_name": "Peeters",
      "has_pin": true,
      "photo_url": "/storage/worker-photos/….jpg",
      "photo_rev": "3fa1c09b",
      "presence": "out",
      "can_break": false
    }
  ]
}
```

- `photo_rev`: 8 lowercase hex characters, or `null` without a photo. It changes when the photo changes. Cache the photo per worker id and fetch it again only when `photo_rev` differs.
- `photo_url`: **deprecated**. Public path without key, kept for older firmware only. New firmware uses the photo endpoint below.

## `GET /api/v1/time/clock-displays/workers/{worker_id}/photo`

Throttle: 30 per minute, in its own bucket (does not count against PIN clocking).

`200` with the stored file, no redirect:

```http
Content-Type: image/jpeg
Content-Length: 15873
Cache-Control: private, no-store
X-Content-Type-Options: nosniff
```

The photo is a baseline JPEG, normally 400×400 and 13–18 KB. The server does not resize it.

`404` (`{"error":"not_found"}`) when the worker is not in this Clock Point's worker list (other tenant, other location, inactive, unknown), has no photo, or the stored file is not a JPEG.

## PIN results: `worker_id`

`POST /api/v1/time/clock-displays/pin-clock` and `POST /api/v1/time/clock-displays/pin-setup` return `worker_id` (integer) next to `result`, `worker` and `at` on success:

```json
{ "result": "in", "worker": "Inge Peeters", "worker_id": 42, "at": "2026-12-02T08:01:00+01:00" }
```

The screen can check it against the worker it sent. Error responses are unchanged.
