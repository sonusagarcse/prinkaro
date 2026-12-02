# PrintKaro – REST API Documentation (`/api/v1`)

**Base URL:** `/api/v1`
**Auth:** Laravel Sanctum Bearer Token (`Authorization: Bearer <token>`) or Device Token (`X-Device-Token` + `X-Device-UID`)

---

## 1. Authentication
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/auth/login` | Public | Login with email/password, returns Sanctum token + user role |
| POST | `/api/v1/auth/register` | Public | Register a new Customer or Shop Owner |
| POST | `/api/v1/auth/logout` | Sanctum | Revoke current access token |
| GET | `/api/v1/auth/me` | Sanctum | Return authenticated user profile & role permissions |

## 2. Shop Public Endpoints (Customer Portal)
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/api/v1/shops/{slug}` | Public | Get shop public profile & status |
| GET | `/api/v1/shops/{slug}/pricing` | Public | Get shop pricing rules & services |
| GET | `/api/v1/shops/{slug}/printers` | Public | Get available printers & capabilities |

## 3. Documents
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/documents/upload` | Public/Customer | Upload PDF/image securely to private storage |
| GET | `/api/v1/documents/{id}` | Scoped | Get document metadata & page count |
| GET | `/api/v1/documents/{id}/preview` | Scoped | Get signed preview image/thumbnail URLs |

## 4. Orders & Pricing
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/orders/calculate` | Public | Server-side price calculation preview |
| POST | `/api/v1/orders` | Public/Customer | Create order with validated backend pricing |
| GET | `/api/v1/orders/{id}` | Scoped | Get order details |
| GET | `/api/v1/orders/{id}/status` | Scoped | Poll order & print job status |

## 5. Payments (Razorpay)
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/payments/create` | Scoped | Create Razorpay order for a pending order |
| POST | `/api/v1/payments/verify` | Scoped | Verify Razorpay payment signature & status |
| POST | `/api/v1/payments/webhook` | Razorpay Sig | Idempotent Razorpay webhook handler |

## 6. License & Device Management
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/license/activate` | Public/Key | Activate shop license on a device |
| POST | `/api/v1/license/transfer-activate` | Public/Token | Activate replacement device using single-use approved Transfer Token (`PKT-...`) |
| POST | `/api/v1/license/verify` | Device | Verify license validity & offline grace |
| POST | `/api/v1/license/deactivate` | Device | Deactivate license from device |
| POST | `/api/v1/device/register` | License/User | Register a Windows Print Agent device |
| POST | `/api/v1/device/heartbeat` | Device | Send device/agent heartbeat |
| POST | `/api/v1/device/revoke` | Admin/Owner | Revoke a device token |
| POST | `/api/v1/device/refresh-token` | Device | Rotate device authentication token |

## 7. Print Agent
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/v1/agent/connect` | Device | Authenticate agent & sync printers |
| POST | `/api/v1/agent/heartbeat` | Device | Report CPU/RAM, online printers, active jobs |
| GET | `/api/v1/agent/jobs` | Device | Fetch authorized pending print jobs |
| POST | `/api/v1/agent/jobs/{id}/accept` | Device | Claim/lock a print job & get signed download URL |
| POST | `/api/v1/agent/jobs/{id}/status` | Device | Update print job status (`DOWNLOADING`, `PRINTING`, `SUBMITTED_TO_SPOOLER`, `COMPLETED`, `FAILED`) |
| GET | `/api/v1/agent/duplex-jobs` | Device | Fetch pending/active Manual Duplex jobs with odd/even page lists & printer reinsertion profile |
| POST | `/api/v1/agent/duplex-jobs/{duplexJob}/status` | Device | Update Manual Duplex pass 1 or pass 2 status (enforces operator confirmation before Pass 2) |
| POST | `/api/v1/agent/duplex-jobs/{duplexJob}/confirm-reinsertion` | Device | Record operator paper-reinsertion confirmation to unlock Pass 2 |
