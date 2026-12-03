# Security Checklist — Skillsman

Use this as a release gate. Mark an item complete only when evidence exists (test, configuration review, runbook or approved decision).

## A. Framework and dependencies
- [ ] Laravel 13 and PHP 8.3+ are deployed on supported versions.
- [ ] `composer.lock` and frontend lockfile are committed and used in deployment.
- [ ] Composer and frontend dependencies are scanned for known vulnerabilities.
- [ ] No Laravel backend, Laravel service is part of the approved architecture.
- [ ] Secrets scan passes; no `.env`, API keys or private credentials are committed.

## B. Authentication and sessions
- [ ] React SPA uses Laravel Sanctum stateful cookie/session authentication.
- [ ] Sanctum stateful domains and credentialed CORS are exact; no wildcard origins with credentials.
- [ ] CSRF initialization and validation are tested.
- [ ] Cookies are Secure and HttpOnly where applicable; HTTPS is enforced.
- [ ] Login, OTP, verification resend and password reset are rate-limited.
- [ ] Password hashing uses current secure Laravel configuration.
- [ ] Session ID rotates after login/privilege change; logout invalidates the session.
- [ ] Password reset revokes other sessions and sends a security notification.
- [ ] MFA is enabled for admin, verifier and privileged support accounts.

## C. Authorization
- [ ] Every private endpoint has a Laravel Policy/Gate or equivalent explicit authorization rule.
- [ ] Ownership/participant checks are tested; changing UUIDs cannot expose another user's record.
- [ ] Staff roles cannot be selected during public registration.
- [ ] Role changes, suspensions and evidence access are audited.
- [ ] Sensitive admin routes require MFA and least privilege.
- [ ] Suspended/closed accounts cannot perform prohibited actions.

## D. Validation and application security
- [ ] Form Requests validate every input; unknown fields are not mass-assigned.
- [ ] Eloquent/query builder parameter binding is used; no unsafe SQL concatenation.
- [ ] User-generated content is safely escaped on output.
- [ ] API Resources expose only required fields.
- [ ] Rate limits cover search, reports, quotes, booking mutations and payment initiation.
- [ ] Error responses do not expose stack traces, secrets or internal IDs unnecessarily.
- [ ] Production `APP_DEBUG=false` and production configuration is cached safely.

## E. Data and file handling
- [ ] Exact customer address is hidden from public search and encrypted where justified.
- [ ] Verification evidence is stored on a private disk/bucket.
- [ ] Uploads validate extension, detected MIME type, content and size.
- [ ] Random object keys are used; original filenames are not storage paths.
- [ ] File download/preview requires policy authorization and short-lived access.
- [ ] Logs redact OTPs, credentials, tokens, addresses, document contents and payment secrets.
- [ ] Retention/deletion policy is approved and implemented.
- [ ] Database and storage backups are encrypted and restore-tested.

## F. Booking and payment integrity
- [ ] Quote totals are calculated server-side and use integer minor units (kobo).
- [ ] Quote acceptance and booking creation are transactional and race-tested.
- [ ] Accepted quote/scope is snapshotted and cannot be silently edited.
- [ ] Scope/price changes require explicit customer approval.
- [ ] Booking state transitions are actor- and state-validated.
- [ ] Idempotency keys prevent duplicate booking/payment actions.
- [ ] Payment status relies on verified provider confirmation, not screenshots/redirects.
- [ ] Webhook signatures, event uniqueness, replay handling and retries are tested.
- [ ] No card PAN, CVV, PIN or bank login credentials are stored.

## G. Infrastructure and operations
- [ ] PostgreSQL is not publicly exposed; DB roles follow least privilege.
- [ ] TLS is used for external and supported internal connections.
- [ ] Queue workers and scheduler are deployed, supervised and monitored.
- [ ] Failed jobs and webhook failures alert an operator.
- [ ] Backups, restore procedure, incident runbook and credential rotation are documented.
- [ ] Staging and production credentials/data are separated.
- [ ] Staff access is reviewed periodically and removed when no longer needed.

## H. Launch approval
- [ ] Critical feature and authorization tests pass.
- [ ] Security review/penetration test covers authentication, IDOR, uploads and payment callbacks.
- [ ] Privacy notice, terms, retention schedule and incident process are reviewed.
- [ ] Provider verification claims match checks actually performed.
- [ ] Support escalation and personal-safety reporting paths are staffed and tested.
- [ ] Product owner signs off on unresolved risks and pilot limitations.
