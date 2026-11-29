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

## Box

The camera in the same housing as a clock screen does not get its own pairing code. After it has taken Wi-Fi from that screen over Bluetooth, it posts the two MAC addresses. WinProx answers `waiting` until the screen pairing is confirmed, then `paired` with a `camera_key`. A later camera MAC for the same screen replaces the previous camera. The Wi-Fi password is not part of this call.

`POST /api/v1/cameras/box`

```json
{ "screen": "AABBCCDDEEFF", "camera": "E072A1FB4AE4" }
```

```json
{ "data": { "status": "paired", "camera_key": "wpcam_…" } }
```

A paired clock answers `camera_share: true` on its ping when its camera has been silent for a few minutes, so the screen may offer Wi-Fi to a replacement.

`/cameras/box` trusts only MAC addresses and is being replaced by the enrollment below. It keeps working until the new firmware is on all cameras.

## Box enrollment

Each box camera has its own P-256 key pair, made on the device. Its public key is the 65-byte uncompressed point (`04…`), base64. The camera ID shown to people is the first 8 hex characters of `sha256(public key)`, as `ABCD-1234`.

1. The paired screen reads the camera's public key over Bluetooth and asks for a ticket with its `wpclk_` key.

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

## Card

The photos stay on the SD card. A superuser asks for them on Platform → Devices → Card. The camera, once it has Wi-Fi, polls and then posts the files. The MAC in the URL is 12 hex characters and must match the MAC stored on that camera device. WinProx accepts the files only while that request is open. It does not delete the card.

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

## `POST /api/v1/cameras/photos`

Multipart field name: `photo`. JPEG, PNG or WebP. When forwarding is off, the photo is refused and nothing is stored.

A stored copy is kept for a limited time and then deleted. The card in the device is not changed.
