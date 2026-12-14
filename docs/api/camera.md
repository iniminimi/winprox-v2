# Camera photos

A camera belongs to one room. It is separate from the screen. Photos stay on the card in the device. WinProx stores a copy only when an administrator turns forwarding on.

The admin screen never shows the device key.

## Pairing

`POST /api/v1/cameras/claim`

```json
{ "code": "ABCD-EFGH", "device_hint": "XIAO-hal" }
```

`code` is the one-time code from the camera page. The camera has no screen. The desktop sends that code over USB to the camera on this computer, and the camera posts it here. `device_hint` is a short name of the device, at most 64 characters.

The response is `{ "data": { "claim_token", "status": "pending" } }`.

Poll `GET /api/v1/cameras/claim-status/{claim_token}`.

After the administrator confirms, and while that claim is still within its window, the poll returns:

```json
{
  "data": {
    "status": "confirmed",
    "camera_key": "wpcam_…",
    "forwarding": false
  }
}
```

`forwarding` is false until the administrator turns it on. Store the key on the device. It is not shown in WinProx.

## Box enrollment

The camera in the same housing as a clock screen does not get its own pairing code. Each box camera has its own P-256 key pair, made on the device. Its public key is the 65-byte uncompressed point (`04…`), base64. The camera ID shown to people is the first 8 hex characters of `sha256(public key)`, as `ABCD-1234`.

1. The paired screen reads the camera's public key over Bluetooth and asks for a ticket with its device key. A screen on a Clock Point enrolls the camera on that Clock Point; a screen on a Unit enrolls it on that Unit.

`POST /api/v1/time/clock-displays/camera-ticket`

```json
{ "public_key": "BHx…" }
```

```json
{ "ticket": "wptkt_…", "expires_at": "2026-11-29T21:40:00+00:00", "camera_id": "ABCD-1234" }
```

The ticket works once, for 10 minutes, for this clock point and this camera key only. Asking again cancels the previous open ticket. `409 camera_present` when another camera with its own key is already paired on this clock point. A camera paired only by MAC may be taken over. `422 camera_key_invalid` for a key that is not a P-256 point.

2. The screen hands the ticket to the camera over Bluetooth. The camera signs `winprox-enroll:<ticket>` (ECDSA, SHA-256, DER) and enrolls.

`POST /api/v1/cameras/enroll`

```json
{ "ticket": "wptkt_…", "public_key": "BHx…", "signature": "MEUC…", "mac": "E072A1FB4AE4" }
```

```json
{ "data": { "camera_key": "wpcam_…", "camera_id": "ABCD-1234" } }
```

The `camera_key` is returned only here; WinProx keeps its hash. Errors are `422` with `error`: `ticket_invalid` (unknown, used or expired), `signature_invalid` (other key or wrong signature), `camera_elsewhere` (this key belongs to a camera on another clock point). `mac` is only a label. The Wi-Fi password never reaches WinProx.

A paired clock answers `camera_share: true` on its ping while its clock point has no camera with its own key (none yet, unlinked, or one paired by MAC with old firmware). The screen then offers Wi-Fi and a ticket again. A camera that is only silent does not reopen this. The camera checks in every minute with `GET /api/v1/cameras/status`; a `401` there means it was unlinked, and it forgets its pairing so the screen can enroll it again.

To replace a broken camera, a WinProx technician (the platform superuser, in the tenant's support view; `CameraPolicy::replace`) uses **Replace camera** on the clock point's display settings. A tenant admin cannot (403) and only sees the camera's status. That unlinks only the camera (`UnlinkCameraAction`, audit `camera.unlinked`); the display stays paired, its next ping answers `camera_share: true`, and the new camera in the box gets Wi-Fi and a ticket from the screen.

## Box photos

A box camera sends every photo to WinProx straight away, sealed; there is no SD card in this flow. The enroll response and `GET /api/v1/cameras/status` carry `photo_key`: the server's P-256 public key (65-byte point, base64). Each photo is sealed for that key:

`"WPX1"` | ephemeral public key (65) | IV (12) | GCM tag (16) | AES-256-GCM ciphertext, with key `sha256(ECDH(ephemeral, server) || "wpx-photo-v1")` and AAD `"WPX1"`.

Only the server can open a photo. The camera derives the ephemeral key ahead of time and may reuse it for a few photos, each with its own random IV.

`POST /api/v1/cameras/box-photos` (multipart, `X-WinProx-Camera-Key`): `photo` (the sealed file), `name` (8 hex digits of the Unix capture time + `.WPX`).

`201` stored, `200` with `stored: false` for a name already received, `409 not_encrypted` for anything that is not sealed, `409 not_box` for a camera without its own key. `status` also carries `on_from` and `on_until` (HH:MM, local time): the screen hours of the clock point or unit. Outside them the camera does not watch or take photos; `null` means always. WinProx keeps the sealed file and opens it only in memory when a tenant administrator views it. Every search and every view is in the audit log. Photos are deleted after 7 days, and per camera at most `camera.box_max_photos` are kept (oldest first out).

## Card

The photos stay on the SD card. A superuser asks for them on Platform → Devices → Card. The camera, once it has Wi-Fi, polls and then posts the files. The MAC in the URL is 12 hex characters and must match the MAC stored on that camera device. Every call counts as contact: Platform → Devices shows a camera that polls here without a `camera_key` as *on Wi-Fi, waiting to be linked*. WinProx accepts the files only while that request is open. It does not delete the card.

`GET /api/v1/cameras/card/{mac}`

```json
{ "data": { "pull": "files" } }
```

`pull` is `idle` when nobody asked. `snap` asks the camera to save one JPEG on the card. It then posts `POST /api/v1/cameras/card/{mac}/saved` with `{ "name": "p0001.jpg" }`, and WinProx answers by setting `pull` to `files` so the card is fetched. `look` and `arm` still post `l0001.jpg` or `b0001.jpg` through `b0003.jpg` on the file route. `POST /api/v1/cameras/card/{mac}/fail` marks the test as failed when the camera cannot take the photo.

`POST /api/v1/cameras/card/{mac}/list`

```json
{ "files": [{ "name": "p0001.jpg", "bytes": 120000 }] }
```

Names are `p` plus four digits plus `.jpg`, at most 50. The response is `{ "data": { "next": "p0001.jpg" } }` or `"next": null` when every file is stored. An empty list does not drop a name that `saved` just registered; the response keeps that name as `next`.

`POST /api/v1/cameras/card/{mac}/file`

The body is the JPEG. Header `X-WinProx-File: p0001.jpg`. The response again has `next`.

## Auth

```http
X-WinProx-Camera-Key: wpcam_…
```

Or `Authorization: Bearer wpcam_…`.

The organisation must be active. Checkmate organisations are refused.

## `GET /api/v1/cameras/status`

Returns `{ "data": { "forwarding": true } }` or `false`. Call this before sending a photo. A successful call marks the camera as seen.

A box camera with remote updates (OTA) sends `X-WinProx-Firmware`, `X-WinProx-Variant: camera`, `X-WinProx-Ota-Slot` and, when there is something to report, `X-WinProx-Ota-Result` (same values as the clock ping). The answer then also carries `ota_window` and, during an approved rollout, `update` (`version`, `variant`, `size`, `sha256`, `sig`, `url`) or `ota_command`. It never carries `ota_texts`: the camera has no screen. Errors in this part never break the status call.

## `GET /api/v1/cameras/firmware/{release}/{device}`

The `update.url` from the status call: temporary and signed for one device. Needs the camera key and `X-WinProx-Mac` of that camera; the device must be this camera and be in an active rollout of that release. `403 not_available` otherwise.

## `POST /api/v1/cameras/photos`

Multipart field name: `photo`. JPEG, PNG or WebP. When forwarding is off, the photo is refused and nothing is stored.

A stored copy is kept for a limited time and then deleted. The card in the device is not changed.
