# Security Policy and Engineering Standards — Skillsman

## 1. Security objectives

Protect customer and provider accounts, identity evidence, job locations, messages, quotations, booking records, payment references and staff operations. Security is a product requirement because users may arrange visits to private homes and rely on provider identity and service claims.

## 2. Architecture baseline

- React + TypeScript frontend; Laravel 13/PHP 8.3+ REST API; PostgreSQL.
- Laravel Sanctum stateful cookie/session authentication for the first-party SPA.
- Laravel Policies/Gates plus ownership checks for authorization.
- Private S3-compatible storage for identity/verification evidence.
- Laravel queues for notifications, webhook processing and other slow tasks.
- HTTPS everywhere; secrets outside source control; least-privilege database/storage credentials.
- Modular monolith; no microservices required for the pilot.

## 3. Secure development requirements

1. Keep Laravel, PHP, Composer packages, frontend dependencies and server images on supported patched versions.
2. Commit `composer.lock` and frontend lockfile; deploy reproducible dependencies.
3. Run dependency vulnerability checks in CI and review new packages before adoption.
4. Use Laravel Form Requests for input validation and API Resources for response shaping.
5. Use Eloquent parameter binding/query builder; never concatenate untrusted input into SQL.
6. Escape user-generated text on output; sanitize/validate rich text if ever introduced.
7. Use Policies for every private resource and test object-level authorization (IDOR).
8. Protect state-changing SPA requests with CSRF; configure CORS narrowly.
9. Apply rate limits to login, OTP, password reset, search, report creation, quote submission and payment initiation.
10. Keep production `APP_DEBUG=false`; do not expose stack traces or secrets.

## 4. Authentication and access control

- Follow `auth.md`.
- Require MFA for staff accounts with access to identity evidence, user suspension or financial actions.
- No shared staff accounts; no public staff registration.
- Review staff permissions periodically and remove access promptly when roles change.
- Restrict support access to assigned cases; log access to verification evidence and sensitive records.

## 5. Data and file security

- Classify and minimize data; see `Data security.md`.
- Store verification evidence in a private disk/bucket with encryption at rest and access logging where supported.
- Validate uploads by extension, detected MIME type, size and content; generate random object keys; quarantine/scan files where feasible.
- Never serve identity documents from a public URL. Use short-lived authorized downloads after policy checks.
- Do not log passwords, OTPs, reset tokens, session cookies, access tokens, full payment payloads, identity document contents or exact home addresses.
- Encrypt highly sensitive fields (such as exact service address) at application level where appropriate; manage keys outside the database.

## 6. Marketplace transaction integrity

- The server calculates quote totals and validates accepted quote ownership/status.
- Quote acceptance and booking creation occur in a database transaction with appropriate row locking and uniqueness/idempotency constraints.
- Only valid actors may transition booking states; record every transition in an append-only event/audit record.
- Scope/price changes require a recorded change request and explicit customer approval.
- Payment status is based on verified server-to-server provider confirmation/webhooks, not screenshots or browser redirects.
- Webhooks must have signature verification, replay/idempotency protection and safe retry handling.

## 7. Application and infrastructure controls

- HTTPS/TLS; secure cookies; strict host and proxy configuration.
- PostgreSQL not publicly exposed; separate DB roles and least privilege.
- Private object storage; block public access by default.
- Backups encrypted and access restricted; restore tests scheduled.
- Queue workers run under restricted OS identity and monitored process supervision.
- Admin console protected by MFA and role-specific policies.
- Health checks must not reveal secrets or internal topology.

## 8. Monitoring and incident response

Log authentication failures, permission denials, staff actions, evidence access, provider verification decisions, booking/payment state changes and webhook failures. Logs must be structured and redacted. Alert on unusual login failures, privilege changes, repeated authorization denials, suspicious uploads, payment/webhook anomalies and queue failures.

Maintain an incident runbook covering triage, containment, credential/key rotation, evidence preservation, user communication, recovery and post-incident review. Define notification obligations with qualified privacy/legal advice.

## 9. Security testing

Before pilot: dependency scan, secret scan, static analysis, authorization tests, upload tests, CSRF/session tests, rate-limit tests, webhook signature/replay tests, backup restore test and a focused penetration test of critical flows. Retest after material changes.

## 10. Ownership and review

The engineering lead owns technical controls; product/operations own provider-verification policy, user-facing claims and support workflows; the business owner approves data retention, payment and incident communications. Review this policy before public launch and at least annually or after a major incident/architecture change.
