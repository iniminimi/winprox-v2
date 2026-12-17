# Sense readings

Device key for one room. The admin screen does not show it. Does not create issues or tasks.

Pairing: on the room, Scherm issues a code. A D1S posts that code to `POST /api/v1/time/clock-displays/claim` (the same call as a clock) and polls `GET /api/v1/time/clock-displays/claim-status/{claim_token}`. A room code is accepted there. `POST /api/v1/screens/claim` remains for the same code. After the admin confirms, the clock poll returns `device_token`, `display_id`, `display_secret` and `rotation_seconds` (3600). The screen poll returns `sense_key` only when Sense was already on, for example when a screen is paired again. Sense can only be turned on once a screen is paired, so a new D1S pairs first and the admin then turns Sense on. The key is not shown in the admin UI. The room QR opens `/melden/{token}` and changes once an hour. The linked D1S then pings and posts Sense on the clock-display endpoints with `X-WinProx-Clock-Key`.

## Auth

```http
X-WinProx-Sense-Key: wpsense_…
```

Or `Authorization: Bearer wpsense_…`.

The tenant must be active. Checkmate tenants are refused.

## `POST /api/v1/sense/readings`

```json
{
  "temperature": 21.5,
  "humidity": 52,
  "co2": 980,
  "voc": 120,
  "recorded_at": "2026-11-24T11:42:00+01:00"
}
```

All four values are required. The same `recorded_at` for the same room is stored once.

`data.attention` is true when temperature or humidity is outside the lower or upper mark, or when CO₂ is above its upper mark. The target mark is not an alarm. The VOC index (1–500) turns attention on only after it stays above the room limit (default 150) for 30 minutes. One high sample is not attention. 100 is the sensor’s own 24-hour average, not a health limit.

Send about every five minutes. A value outside its band is attention in WinProx while that reading is younger than 12 hours, also when it is older than 15 minutes. After 12 hours, and when the last reading is inside the band and older than 15 minutes, the room is shown as no measurement.

Stored readings are listed in the admin, on the screen’s Sense card (Metingen). This endpoint does not return them.

## `GET /api/v1/sense/points/{id}/overview`

Sanctum token with ability `sense:read` (or `*`). The same overview as the Metingen page. The user needs access to Sense and to the screen’s location; another organisation’s screen is 404.

Query: `from` and `until` (`Y-m-d`, at most 31 days, `until` ≥ `from`, same rule as the list; more than 31 days is 422), optional `metric` (`temperature`, `humidity`, `co2` default, `voc`) for `course`.

`data`:

- `readings`: number of readings in the period.
- `metrics[]` (temperature, humidity, co2, voc): `latest`, `min`, `max`, `within_percent` (share of readings inside the limits), `status` of the latest value (`below`, `low_warning`, `within`, `warning`, `outside`), `low` (null for CO₂ and VOC), `high`, `series` (hourly averages over the 24 hours up to the latest reading, null = no reading).
- `course`: the day of the latest reading in the period (`day`), `bucket_minutes` 15, `points[]` (96) with `at` and `value`, `low`, `high`, `peak` (`value`, `at`; highest reading of that day).
- `heatmap`: always temperature (`metric` = `temperature`), `hours` (6–20), `rows[]` per weekday (1 = Monday) with `cells[]` `hour`, `value` (average), `status`.
- `deviations[]`: up to 5 latest, newest first: `metric`, `direction` (`above`, `below`), `started_at`, `ended_at`, `duration_minutes`, `extreme`, `limit`, `readings`. Consecutive readings outside the limit form one deviation; a reading inside the limit or more than 15 minutes without a reading ends it. VOC counts only after 30 minutes above its limit.

Status: `warning` is from 90 % of the upper limit for CO₂ and VOC, and within 10 % of the band near the upper limit for temperature and humidity; `low_warning` is within 10 % near the lower limit, `below` under it. A VOC value above the limit for less than 30 minutes is `warning`. The overview uses the room’s current limits, also for days before a season change.
