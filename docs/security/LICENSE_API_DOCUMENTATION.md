# PrintKaro — License & Device Security API Documentation

**Base Prefix:** `/api/v1`

---

## 1. Public & Discovery Endpoints

### `GET /api/v1/license/public-keys`
Returns server ECDSA P-256 public verification keys (never private keys).
```json
{
  "success": true,
  "data": {
    "active_signing_key_id": "pk-ecdsa-v1",
    "public_keys": {
      "pk-ecdsa-v1": "-----BEGIN PUBLIC KEY-----\n..."
    }
  }
}
```

### `POST /api/v1/license/activate` (`throttle:15,1`)
Activates a PC against an activation key (`PKR-...`) under `License::lockForUpdate()`.
- **Request:** `license_key`, `device_uid`, `device_name`, optional `os_info`, `device_public_key` (SPKI PEM), `key_protection_mode` (`tpm_cng|dpapi|software|legacy`), `hardware_fingerprint`.
- **Response `data`:** `device_token`, signed `certificate` (v2), signed `offline_lease`, `offline_grace_until`, `public_keys`, `license`, `shop`, `device`.

### `POST /api/v1/license/transfer-activate` (`throttle:15,1`)
Activates a replacement PC using a single-use `PKT-...` transfer authorization token. Returns the same signed `certificate`, `offline_lease`, `public_keys`, and `transfer` metadata.

### `GET /api/v1/agent/version`
Returns `latest_version`, `min_supported_version`, `download_url`, `sha256`, **ECDSA-signed `manifest`**, and `public_keys`.

---

## 2. Authenticated Device Endpoints (`middleware: device.auth`)
**Required Headers:** `X-Device-UID`, `X-Device-Token` (or Bearer token).  
**Optional Proof-of-Possession Headers:** `X-Device-Challenge`, `X-Device-Signature` (required for `/device/refresh-token` and `/license/deactivate` when device has an asymmetric ECDSA PEM `public_key`).  
**Rate Limiting:** >20 failed credential checks per `(IP, device_uid)` within 5 minutes returns HTTP `429`.

### `POST /api/v1/device/challenge` (`throttle:30,1`)
Issues a single-use 32-byte random challenge valid for `120s`.
- **Request:** `{ "action": "refresh_token" }`
- **Response:** `{ "challenge_id": "CHL-...", "challenge": "...", "expires_at": "..." }`

### `POST /api/v1/device/verify-challenge` (`throttle:30,1`)
Verifies ECDSA SHA-256 signature over `"{challenge_id}|{sha256(challenge)}|{device_uid}|{action}"` and consumes the challenge atomically.

### `POST /api/v1/device/refresh-token`
Rotates the 256-bit device bearer token (`token_expires_at = +90 days`). Requires `X-Device-Challenge` + `X-Device-Signature` on asymmetric devices. Immediately invalidates previous tokens (`401`).

### `POST /api/v1/license/verify`
Validates active device, license, subscription, and shop status. Returns fresh signed `offline_lease`, `certificate`, `server_time`, `public_keys`, and `limits`.

### `POST /api/v1/device/heartbeat` / `POST /api/v1/agent/heartbeat`
Updates `last_seen_at` / printer queue metrics and returns authoritative `server_time`.

### `POST /api/v1/license/deactivate`
Deactivates the current device (`status = deactivated`). Requires challenge proof on asymmetric devices.

---

## 3. Authenticated User Device Revocation (`auth:sanctum`)
- **`POST /api/v1/device/revoke`:** Restricted to `super_admin` or the owning `shop_owner`. Cross-shop revocation returns `403`.
