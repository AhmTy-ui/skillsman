# Authentication and Authorization — Skillsman (Laravel)

## 1. Purpose

Defines how customers, providers and staff authenticate and what each may access. Authentication establishes identity; authorization decides whether that identity may perform an action on a specific resource. Both are enforced by Laravel on the server.

## 2. Laravel authentication baseline

- Use **Laravel Sanctum stateful SPA authentication** for the first-party React browser application.
- Use Laravel's session guard and secure, HttpOnly cookies; enable CSRF protection.
- The React app and API must share the same top-level domain (they may use separate subdomains) for Sanctum's stateful SPA mode.
- Do not store browser access tokens in `localStorage` or `sessionStorage`.
- Do not introduce JWT as the default first-party browser authentication mechanism.
- Sanctum personal access tokens may be used later for a separate mobile app or explicitly authorized external integration, with abilities, expiry policy and revocation.
- Laravel Fortify may be used as a headless authentication backend for registration, login, password reset and email verification. It is optional; do not install overlapping auth scaffolding without a clear reason.

## 3. Account model and roles

A single user may act as a customer and a provider. Staff roles are separately granted and never self-selected during public registration. Recommended roles: `customer`, `provider`, `support`, `verifier`, `admin`. A user can have multiple marketplace capabilities, but privileged staff permissions must be narrowly scoped.

Recommended implementation: `users` plus `user_roles` (or a well-reviewed permissions package if complexity justifies it). Use Laravel middleware for broad route access and Laravel Policies for per-record access. Do not assume a role alone authorizes access to every record.

## 4. Registration and contact verification

1. Accept display name, phone and/or email, and password.
2. Normalize phone/email and enforce uniqueness at database level.
3. Validate with a Laravel Form Request.
4. Hash passwords using Laravel's configured secure password hasher (Argon2id where supported/configured, otherwise current secure bcrypt settings).
5. Verify the selected contact channel using Laravel email verification or a custom one-time OTP flow backed by a selected SMS/email provider.
6. OTPs must be cryptographically random, single-use, short-lived (e.g. five minutes), attempt-limited and resend-throttled. Store only a hash or keyed digest; invalidate prior codes after successful verification or replacement.
7. Record Terms and Privacy Notice version and acceptance timestamp.
8. Contact verification is not identity verification and must not be presented as provider vetting.

Public errors must not reveal whether a phone number or email is registered.

## 5. Login, sessions and logout

- Use Laravel's authentication services and Sanctum stateful SPA middleware.
- Initialize CSRF protection via `/sanctum/csrf-cookie` before login when using Sanctum SPA mode.
- Configure exact stateful domains, credentialed CORS and cookie domain; do not use wildcard origins with credentials.
- Set cookies `Secure`, `HttpOnly` where applicable, and appropriate `SameSite` policy. Enforce HTTPS in production.
- Regenerate the session ID after successful authentication and privilege changes.
- Apply Laravel rate limiting to login and recovery routes; use generic failure messages.
- Logout must invalidate the server session and regenerate the CSRF token.
- Provide revoke-all-sessions/security reset behaviour for suspected compromise, password reset and staff role changes.
- Configure session lifetime and inactivity policy explicitly; avoid indefinite sessions on shared devices.

## 6. Password reset and account recovery

Use Laravel's password broker or Fortify reset flow. Reset links/tokens must be random, single-use, short-lived and rate-limited. After a successful reset, invalidate other sessions and send a security notification. Staff recovery must require an independently verified process and an audit record. Support staff must never ask users to disclose passwords or OTPs.

## 7. Multi-factor authentication

MFA is mandatory for `admin`, `verifier` and privileged `support` accounts. Prefer passkeys/WebAuthn or TOTP. SMS should be a fallback only where its risks are accepted. Recovery codes must be single-use and stored securely. MFA reset requires an audited approval process. Customer/provider MFA may be optional initially, with step-up verification for sensitive actions if justified.

## 8. Authorization model

Use a combination of:

- `auth:sanctum` middleware for authenticated API routes.
- Role/permission middleware for broad staff or provider areas.
- Laravel Policies for each sensitive model (e.g. `ServiceRequestPolicy`, `QuotePolicy`, `BookingPolicy`, `VerificationSubmissionPolicy`).
- Gates for cross-cutting privileged operations.
- Form Requests for input validation; authorization may also be declared in the request, but policy logic should remain reusable.

Every resource lookup must be followed by a policy check. Use scoped queries where possible so users cannot enumerate records belonging to others. Consider returning `404` where revealing resource existence would itself leak information.

| Action | Guest | Customer | Provider | Support | Verifier | Admin |
|---|---:|---:|---:|---:|---:|---:|
| View public provider profile | Yes | Yes | Yes | Yes | Yes | Yes |
| Create own service request | No | Yes | Optional | No | No | Audited override only |
| View booking | No | Customer side only | Assigned provider side only | Assigned case only | No by default | Audited need |
| Submit provider evidence | No | No | Own application | No | No | No |
| Review verification evidence | No | No | No | No by default | Assigned cases | Emergency audited access |
| Grant/revoke staff role | No | No | No | No | No | Yes, audited |
| Suspend account | No | No | No | Limited escalation | No | Yes, audited |

Never trust client-supplied `role`, `user_id`, `provider_id`, `booking_status`, `price`, `is_admin` or `verification_status`. Derive actor identity from the authenticated Laravel request and validate resource relationships server-side.

## 9. Provider verification states

Suggested states: `draft`, `submitted`, `in_review`, `identity_checked`, `skills_evidence_checked`, `licensed_where_required`, `rejected`, `suspended`, `expired`. Store what was checked, by whom, when, evidence type, reason code and expiry. The public badge must describe the actual check; it must not imply a safety or quality guarantee.

## 10. Laravel implementation guidance

- Use `auth:sanctum` on protected API routes.
- Configure Sanctum stateful domains and `statefulApi()` middleware as required by the installed Laravel version.
- Use Laravel's built-in session/auth services; Fortify is an optional headless feature layer.
- Define policies in `app/Policies` and register/discover them according to Laravel conventions.
- Use Form Requests for login, registration, profile and transaction inputs.
- Use Laravel's `RateLimiter` for login, OTP, password reset, search abuse and sensitive mutations.
- Use notifications for security alerts, queued only after the underlying state is committed.
- Add feature tests for anonymous access, wrong role, correct role/wrong owner, suspended account, expired session, revoked session and role changes.

## 11. Account closure

Allow users to request account closure. Explain records that must be retained for accounting, dispute, fraud-prevention or legal reasons. Revoke sessions promptly, disable login, remove public profile visibility and delete/anonymize other data according to an approved retention schedule and legal hold rules.
