# Skillsman — Project Documentation Pack

## Stack decision

**Backend: Laravel 13 (PHP 8.3+)**. This is the approved backend baseline. Any future framework change requires a formal architecture decision.

| Layer | Selected baseline | Notes |
|---|---|---|
| Frontend | React + TypeScript + Tailwind CSS | Responsive web app/PWA; mobile-first |
| Backend | Laravel 13 + PHP 8.3+ | Modular monolith; REST API under `/api/v1` |
| Database | PostgreSQL | Relational source of truth; UUID identifiers |
| ORM/schema | Eloquent ORM + Laravel migrations | Schema changes are version-controlled migrations |
| First-party SPA auth | Laravel Sanctum cookie/session authentication | Same top-level domain; CSRF protection; no bearer JWT for the first-party browser SPA |
| Authorization | Laravel Policies, Gates and middleware | Role checks plus per-resource ownership checks |
| API resources/validation | Form Requests + API Resources | Validate input and control response shape |
| Background work | Laravel Queues; Redis when needed | Notifications, cleanup, webhook processing and slow tasks |
| Files | Private S3-compatible object storage | Verification documents and private job attachments |
| Payments | Licensed provider integration (e.g. Paystack/Flutterwave, subject to approval) | Provider-hosted/tokenized checkout; never store card credentials |
| Hosting | PHP-supported managed host/VPS + managed PostgreSQL | Separate local, test, staging and production environments |

## Documents

1. `Security.md` — security architecture and engineering standards.
2. `auth.md` — Laravel authentication, sessions, roles and authorization.
3. `Data security.md` — data classification, handling, retention and privacy controls.
4. `Threat model.md` — assets, trust boundaries, threats and mitigations.
5. `Security checklist.md` — build/release verification checklist.
6. `TRD.md` — technical requirements and architecture.
7. `App flow.md` — customer, provider and staff workflows.
8. `Backend schema.md` — PostgreSQL logical schema and Laravel implementation notes.
9. `PRD.md` — product requirements and scope.
10. `Implementation plan.md` — delivery phases and acceptance gates.
11. `UI UX design.md` — interaction, visual and accessibility requirements.

## Product scope assumptions

Skillsman is a two-sided local services marketplace connecting customers with skilled professionals and service businesses. The initial launch should focus on one geographically concentrated pilot area in Ebonyi State and a small number of service categories. Expansion across all 13 LGAs is a later milestone, not an MVP launch requirement.

The product supports provider discovery, provider profiles and verification states, service requests, quotations, booking, job status, completion, reviews and support/dispute reporting. Payment collection inside the platform is conditional on a confirmed commercial model, legal review and payment-provider integration.

## Important implementation rules

- Laravel is the sole application backend in this baseline. React communicates with Laravel over HTTPS JSON APIs.
- Use Sanctum's stateful SPA authentication for the first-party browser app. Use Sanctum personal access tokens only for a separately authorized mobile/third-party client if that need arises; do not use long-lived bearer tokens in browser storage.
- Keep the initial architecture a modular monolith. Do not split into microservices prematurely.
- Use Laravel migrations, Eloquent relationships, Form Requests, API Resources, Policies, queued Jobs, Notifications, Events and scheduled commands where appropriate.
- Never trust client-supplied role, owner ID, booking status, quote total, payment status or verification result. Enforce these rules server-side.
- Treat the schema and timelines as proposals to validate. Confirm payment, verification, support and retention policies before production.

## Official technical references

- Laravel 13 release notes: https://laravel.com/framework/docs/13.x/releases
- Laravel 13 authentication: https://laravel.com/framework/docs/13.x/authentication
- Laravel Sanctum: https://laravel.com/framework/docs/13.x/sanctum
- Laravel deployment: https://laravel.com/framework/docs/13.x/deployment
