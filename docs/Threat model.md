# Threat Model — Skillsman

## 1. Scope and assumptions

Skillsman is a local services marketplace. The MVP includes a React web/PWA, Laravel 13 API, PostgreSQL, private object storage, queued jobs, staff console and external SMS/email/payment providers. The initial launch is geographically concentrated. Online payment may be deferred until commercial and compliance decisions are complete.

## 2. Assets to protect

- User accounts, credentials, sessions and contact details.
- Provider identity/skill evidence and verification decisions.
- Customer service requests, exact addresses and job photos.
- Quotes, accepted prices, booking status and scope-change records.
- Payment references, webhook events and refund status.
- Private conversations, reports, disputes and safety complaints.
- Staff accounts, audit logs, secrets, database and backups.

## 3. Actors

Guest, customer, provider, support agent, verifier, administrator, malicious account holder, external integration provider and infrastructure operator.

## 4. Trust boundaries and data flows

1. Browser/mobile web ↔ Laravel API over HTTPS.
2. Laravel application ↔ PostgreSQL using restricted DB credentials.
3. Laravel application ↔ private object storage using scoped credentials.
4. Laravel queue workers ↔ SMS/email/payment services.
5. Payment provider ↔ Laravel webhook endpoint.
6. Staff browser ↔ protected admin routes and sensitive records.

The browser is untrusted. External webhook payloads are untrusted until signature-verified. Uploaded files are untrusted. Staff access is privileged but must still be scoped and audited.

## 5. Threats and mitigations

| Threat | Example impact | Required controls |
|---|---|---|
| Account takeover | Attacker controls customer/provider account | Sanctum secure sessions, CSRF, password hashing, rate limits, MFA for staff, session revocation, security alerts |
| Broken object-level authorization (IDOR) | User reads another customer's address or booking | Laravel Policies, scoped queries, ownership tests for every private endpoint |
| Privilege escalation | Customer self-assigns verifier/admin | Server-controlled role grants, guarded models, policy tests, audited staff role changes |
| Fake provider identity/skills | Customer trusts an unqualified or impersonating provider | Tiered evidence review, clear badge language, evidence expiry, reporting and suspension workflow |
| Malicious file upload | Malware, script execution or data exfiltration | MIME/content validation, size limits, private storage, random keys, malware scanning where feasible, authorized downloads |
| Address exposure | Stalking, theft or personal safety risk | Area-level public location, exact address shared only with relevant confirmed booking parties, encryption and audit |
| Quote/booking manipulation | Customer charged a different price or provider changes scope | Server-calculated totals, accepted quote snapshot, DB transaction/locking, explicit change approval, immutable events |
| Duplicate/racing actions | Duplicate booking or payment | Idempotency keys, unique constraints, DB transactions, safe retries |
| Forged/replayed payment webhook | False payment confirmation or duplicate processing | Signature verification, event ID uniqueness, replay protection, server-to-server verification, idempotent handler |
| Fake reviews | Reputation manipulation | Review eligibility tied to completed booking, one review per eligible party, moderation/reporting |
| Staff misuse | Unnecessary access to identity documents or disputes | MFA, least privilege, case assignment, reason capture, immutable audit events, access review |
| Denial of service/abuse | OTP floods, search scraping, request spam | Laravel rate limits, throttling, pagination caps, monitoring, provider-level protections |
| Data breach | Exposure of personal/financial references | Minimize data, encryption, private storage, least privilege, patching, backups, incident response |
| Secret leakage | API keys or DB credentials exposed | Environment/secret manager, secret scanning, rotation, no secrets in logs or frontend |
| Queue/job compromise | Repeated notifications or unsafe job execution | Restricted worker identity, signed/validated job data, retry limits, failed-job monitoring, idempotent jobs |

## 6. Laravel-specific control mapping

- Authentication: Laravel Sanctum stateful SPA sessions; Fortify may provide headless auth flows.
- Authorization: Laravel Policies/Gates and middleware; test owner and participant relationships.
- Validation: Form Requests and explicit allow-lists; never mass-assign untrusted request payloads.
- Data access: Eloquent parameter binding; use transactions and `lockForUpdate()` where concurrency requires it.
- Background work: queued Jobs with idempotency, bounded retries and failed-job monitoring.
- Storage: Laravel private filesystem disk; temporary authorized URLs only after policy checks.
- Rate limits: Laravel RateLimiter/throttle middleware; shared cache in multi-instance production.
- Webhooks: dedicated routes, signature verification and unique provider event IDs.

## 7. Abuse and safety scenarios

- Provider and customer move conversations off-platform to evade safety records: set clear expectations, provide report flow and preserve key booking/quote events.
- Provider asks for advance payment outside the agreed process: educate users, provide report capability and avoid claiming payment protection where none exists.
- Customer submits a false complaint: record evidence and allow provider response; do not auto-ban solely on an unreviewed allegation.
- Staff member views evidence without case need: restrict by assignment and audit evidence access.

## 8. Residual risks and launch gates

Human verification can be inconsistent; a badge is not a guarantee. Offline payments may be difficult to reconcile. Providers may be unavailable or misrepresent service coverage. Safety incidents cannot be fully prevented by software. Before launch, test critical authorization/payment/upload flows, define operational escalation and incident response, and obtain privacy/payment/legal review where required.
