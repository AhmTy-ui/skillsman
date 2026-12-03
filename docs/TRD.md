# Technical Requirements Document (TRD) — Skillsman

## 1. Purpose and status

This TRD defines the proposed technical architecture for the Skillsman MVP. **The backend framework decision is Laravel 13, not Laravel.** The system should be implemented as a modular monolith with a React client and a versioned Laravel REST API. This is a build baseline; hosting, payment provider, messaging provider and exact verification policy remain decisions to confirm.

## 2. Selected technology stack

| Layer | Technology | Implementation notes |
|---|---|---|
| Web client | React + TypeScript + Tailwind CSS | Responsive mobile-first web app/PWA |
| Backend | Laravel 13 + PHP 8.3+ | REST API, modular monolith |
| API | Laravel routes/controllers, Form Requests, API Resources | `/api/v1`; JSON; consistent error envelope |
| Database | PostgreSQL | UUID primary keys, constraints, indexes, transactions |
| Data access | Eloquent ORM + Query Builder | Relationships and query scopes; avoid N+1 queries |
| Schema management | Laravel migrations + seeders | Every schema change reviewed and version controlled |
| SPA authentication | Laravel Sanctum stateful cookie/session auth | CSRF-protected; frontend and API share a top-level domain |
| Authorization | Laravel Policies, Gates and middleware | RBAC plus ownership/relationship checks |
| Password reset/verification | Laravel auth services; Fortify may provide headless auth endpoints | OTP delivery requires a selected provider and custom throttling/lifecycle |
| Background jobs | Laravel Queues; Redis recommended when queue volume requires it | Notifications, webhooks, file processing, cleanup |
| Cache/rate limiting | Laravel Cache and RateLimiter; Redis in production if needed | Use shared cache for multi-instance deployments |
| File storage | Laravel Filesystem with private S3-compatible disk | No public URLs for identity/verification evidence |
| Notifications | Laravel Notifications + selected SMS/email provider | WhatsApp only after provider and consent review |
| Payments | Payment-provider API + signed webhooks | No internal wallet or self-operated escrow in MVP |
| Testing | Pest or PHPUnit; Laravel HTTP tests; frontend tests | Unit, feature, integration and end-to-end tests |
| Deployment | PHP 8.3+ runtime, Composer, Nginx or supported managed platform | Queue workers and scheduler must be deployed separately |

## 3. System context

React sends HTTPS requests to Laravel. Laravel owns validation, authentication, authorization, business rules, pricing calculations, state transitions and integration orchestration. PostgreSQL is the system of record. Private object storage holds verification documents and protected attachments. Queued Laravel jobs handle slow or retryable work. External services may include SMS/email delivery, payment processing, object storage and error monitoring.

The browser must never connect directly to PostgreSQL or receive private storage credentials. The frontend must not be treated as a security boundary.

## 4. Laravel application structure

Organize by business domain rather than building one oversized controller layer. Suggested structure:

```text
app/
  Domain/
    Identity/
    Providers/
    Catalog/
    Requests/
    Quotes/
    Bookings/
    Payments/
    Reviews/
    Support/
  Http/
    Controllers/Api/V1/
    Requests/Api/V1/
    Resources/Api/V1/
    Middleware/
  Models/
  Policies/
  Jobs/
  Events/
  Listeners/
  Notifications/
  Services/
  Actions/
  Enums/
  Rules/
  Console/Commands/
 database/
  migrations/
  seeders/
 routes/api.php
 tests/Feature/
 tests/Unit/
```

This is a logical organization; do not introduce abstractions without a clear use. Controllers should remain thin. Put transaction workflows in focused Actions/Services, authorization in Policies, request validation in Form Requests, and response shaping in API Resources.

## 5. Functional modules

1. Identity, registration, contact verification and account management.
2. Provider application, evidence submission and verification review.
3. Service categories, provider services, service areas and availability.
4. Public search and provider discovery.
5. Service requests and provider invitations.
6. Quotations, revisions and customer acceptance.
7. Booking and job lifecycle, including approved scope changes.
8. Payment reference/status tracking when enabled.
9. Notifications and limited communication/updates.
10. Reviews, reports, disputes and staff operations.
11. Audit events and operational reporting.

## 6. API conventions

- Prefix all client endpoints with `/api/v1`.
- JSON request/response; UTF-8; timestamps in ISO-8601 UTC.
- Use UUIDs for externally visible identifiers.
- Use Laravel Form Requests for validation and API Resources for response serialization.
- Return a consistent error shape: `code`, `message`, optional `field_errors`, `request_id`.
- Paginate collections; enforce a maximum page size.
- Use Laravel Policies for resource authorization; do not rely only on role middleware.
- Use database transactions and row locks where concurrent quote acceptance, booking creation or payment transitions could race.
- Use idempotency keys for quote acceptance, booking creation and payment initiation.
- Use explicit status transition methods; reject invalid transitions with `409 Conflict`.
- Keep webhook endpoints separate from user-authenticated endpoints; verify provider signatures and process idempotently.

## 7. Initial endpoint inventory

| Method | Endpoint | Purpose | Access |
|---|---|---|---|
| POST | `/api/v1/register` | Register account | Public, throttled |
| POST | `/api/v1/login` | Start session | Public, throttled |
| POST | `/api/v1/logout` | End session | Authenticated |
| POST | `/api/v1/email/verification-notification` | Resend verification | Authenticated, throttled |
| POST | `/api/v1/password/forgot` | Start password recovery | Public, throttled |
| POST | `/api/v1/password/reset` | Complete recovery | Valid reset token |
| GET/PATCH | `/api/v1/me` | Read/update own profile | Authenticated |
| POST | `/api/v1/provider-applications` | Submit provider application | Authenticated |
| GET/PATCH | `/api/v1/providers/me` | Manage own provider profile | Provider owner |
| GET | `/api/v1/categories` | Browse categories | Public |
| GET | `/api/v1/providers` | Search public providers | Public |
| GET | `/api/v1/providers/{provider}` | View public provider profile | Public |
| POST | `/api/v1/service-requests` | Create service request | Customer |
| GET | `/api/v1/service-requests/{request}` | View request | Owner, invited provider or authorized staff |
| POST | `/api/v1/service-requests/{request}/quotes` | Submit quote | Eligible provider |
| POST | `/api/v1/quotes/{quote}/accept` | Accept quote/create booking | Request owner |
| GET | `/api/v1/bookings/{booking}` | View booking | Booking parties/authorized staff |
| POST | `/api/v1/bookings/{booking}/transitions` | Validated status transition | Authorized party |
| POST | `/api/v1/bookings/{booking}/reviews` | Submit eligible review | Eligible booking party |
| POST | `/api/v1/reports` | Report user/job | Authenticated |
| POST | `/api/v1/webhooks/payments/{provider}` | Payment callback | Provider signature verification |
| GET/PATCH | `/api/v1/admin/verifications/{submission}` | Review provider evidence | Verifier/admin policy |

Routes are illustrative; names should be finalized with the API contract. Laravel's default route/controller conventions may be used, but all API routes must retain the `/api/v1` prefix.

## 8. Booking state machine

Suggested states: `draft`, `open`, `quoted`, `accepted`, `scheduled`, `in_progress`, `completion_pending`, `completed`, `cancelled`, `disputed`, `closed`. Define allowed transitions and the permitted actor for each. A quote acceptance must atomically create the booking and snapshot the accepted scope and price. Changes require a separate change request and explicit customer approval. A dispute pauses ordinary completion/closure until staff resolution rules permit continuation.

## 9. Non-functional requirements

- **Security:** implement Security.md, auth.md, Data security.md and Threat model.md controls.
- **Availability:** set a realistic pilot objective and measure it; do not claim enterprise-grade uptime before evidence.
- **Performance:** prioritize low-to-mid-range Android devices and variable mobile networks. Measure p95 API latency and key page performance during pilot.
- **Accessibility:** semantic HTML, keyboard access, sufficient contrast, focus states and accessible validation errors.
- **Scalability:** support new LGAs/categories through data, not code forks; retain modular monolith until measured constraints justify change.
- **Maintainability:** Laravel migrations, automated tests, clear domain boundaries and documented state transitions.
- **Observability:** structured logs, error monitoring, health checks, queue failure alerts and correlation/request IDs.
- **Recovery:** automated PostgreSQL backups, protected object storage backups/versioning where available, and tested restore procedures. Define RPO/RTO before launch.

## 10. Environments and deployment

Maintain local, test, staging and production environments. Production requirements: supported PHP runtime (Laravel 13 requires PHP 8.3+), Composer dependencies installed from lock file, `APP_DEBUG=false`, HTTPS, correct trusted proxy/host configuration, least-privilege filesystem permissions, private environment secrets, managed PostgreSQL, queue worker process, scheduler process and monitored backups. Deploy migrations using a reviewed backward-compatible plan. Run `php artisan config:cache`, `route:cache` and other production optimizations appropriate to the deployment. Never expose `.env` or writable application source directories.

## 11. Testing requirements

- Unit: pricing, quote totals, state transitions, validation rules and domain actions.
- Feature: Laravel HTTP tests for every endpoint and policy.
- Integration: PostgreSQL, private storage, notification delivery and payment webhook verification.
- Concurrency: simultaneous quote acceptance, duplicate webhook delivery and repeated idempotency key tests.
- End-to-end: register → discover → request → quote → accept → job → completion → review.
- Security: IDOR/ownership, role escalation, CSRF, session handling, upload validation, rate limits, webhook replay and injection tests.
- Usability: test with actual customers/providers on common Android devices and slower connections.

## 12. Decisions required before production

Confirm pilot LGA and categories; exact provider verification levels; staff roles; support operating hours; payment provider and whether the pilot uses online payment; refund/cancellation responsibilities; messaging channels; storage region/provider; data retention periods; privacy notice and Nigerian data-protection review. These are not settled by selecting Laravel.
