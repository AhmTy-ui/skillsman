# Implementation Plan — Skillsman (Laravel)

## 1. Delivery approach

Build a Laravel 13 modular monolith with a React + TypeScript client and PostgreSQL. Validate one local marketplace transaction loop before expanding. Avoid microservices, statewide rollout and advanced automation until real transaction volume justifies them. Use short iterations, weekly demos and tests with actual customers/providers.

## 2. Phase plan

### Phase 0 — Decisions and validation (1–2 weeks)
**Work:** confirm pilot LGA/categories; interview customers and providers; map service taxonomy; decide directory vs request/quote flow; define verification levels; define cancellation/support rules; assess privacy/payment/legal requirements. Confirm Laravel hosting/runtime and payment strategy.  
**Deliverables:** validated assumptions log, pilot scope, user journeys, service categories, decision register.  
**Exit:** team can explain the first users, problem being tested and completed transaction flow.

### Phase 1 — Laravel and frontend foundation (1 week)
**Work:** create Laravel 13 project using PHP 8.3+ and Composer; create React + TypeScript frontend; configure PostgreSQL; establish migrations/seeders; API versioning; Sanctum SPA auth baseline; CI; coding standards; logging/error monitoring; design tokens; local/test/staging environments. Commit `composer.lock` and frontend lockfile.  
**Deliverables:** running Laravel API and React app, repeatable deployment, database baseline, CI checks.  
**Exit:** clean environment can be provisioned and deployed; migrations and automated checks run consistently.

### Phase 2 — Identity and provider onboarding (1–2 weeks)
**Work:** registration/contact verification, Sanctum sessions, password reset, customer/provider profiles, provider application, service categories/areas, private evidence upload, verifier queue, Laravel Policies and audit events.  
**Deliverables:** customer/provider accounts and working verification workflow.  
**Exit:** users cannot access each other's private records; staff MFA/policies work; evidence uploads are private and auditable.

### Phase 3 — Discovery and service requests (1–2 weeks)
**Work:** category browsing, provider search/filter, provider profile, service request creation, provider invitation, queued notifications and request inbox.  
**Deliverables:** customer can find a provider and submit a real request.  
**Exit:** search results fit pilot geography; request visibility and authorization tests pass.

### Phase 4 — Quotes, booking and job lifecycle (2 weeks)
**Work:** structured quote creation/revision, quote comparison, acceptance, transactional booking snapshot, schedule/status updates, scope-change approval, completion and review eligibility. Use Laravel Actions/Services for critical workflows and DB transactions/locking for concurrency.  
**Deliverables:** end-to-end booking loop.  
**Exit:** quote acceptance and booking transitions are race-safe, idempotent and covered by automated tests.

### Phase 5 — Support, safety and pilot operations (1 week)
**Work:** reports/disputes, staff assignment, suspension/appeal controls, notification templates, support dashboard, operational runbooks, funnel analytics and audit review.  
**Deliverables:** staff can support pilot without manual database edits.  
**Exit:** cancellation, no-response, scope dispute and safety reports have documented handling paths.

### Phase 6 — Payment integration (conditional, 1–2 weeks)
**Work:** only after business/legal/provider selection; integrate provider-hosted/tokenized checkout; verify signed webhooks; store transaction references; implement refunds/reconciliation workflow; test duplicate/replayed events.  
**Deliverables:** controlled payment status and reconciliation.  
**Exit:** payment state is server-verified, idempotent and auditable. If this gate is not met, keep payments outside the app with clearly documented pilot rules.

### Phase 7 — Hardening and controlled launch (1–2 weeks)
**Work:** performance/accessibility checks, security review, dependency scan, backup restore test, monitoring, queue worker/scheduler setup, privacy/terms review, pilot onboarding and incident rehearsal.  
**Deliverables:** launch candidate and operating playbook.  
**Exit:** critical tests pass; support coverage and unresolved risks are approved.

## 3. Laravel-specific build standards

- Laravel 13 + PHP 8.3+; use Composer and commit `composer.lock`.
- React calls Laravel REST endpoints under `/api/v1`.
- Sanctum stateful cookie auth for the first-party SPA; do not store bearer tokens in browser storage.
- Use Eloquent models/relationships, Laravel migrations and seeders.
- Use Form Requests for validation, API Resources for serialization and Policies/Gates for authorization.
- Keep controllers thin; use domain Actions/Services for quote acceptance, booking transitions and payment state changes.
- Use Laravel Queues for notifications and integrations; queue workers and scheduler must be configured in deployment.
- Dispatch jobs after database commit when they depend on committed records.
- Use Laravel HTTP tests/Pest or PHPUnit for endpoint, policy and transaction tests.
- Never perform production data changes manually without a reviewed migration or audited operational procedure.

## 4. MVP priorities

**Build first:** accounts, profiles, service coverage, verification tiers, categories, search, request, quote/revision, booking, scope approval, completion, transaction-linked reviews, basic support/dispute records and audit trail.

**Defer:** statewide recruitment, all categories at once, advanced automated matching, default live tracking, complex escrow-like payments, subscriptions before willingness-to-pay evidence, promotions/ranking and sophisticated fraud automation before transaction data exists.

## 5. Release metrics

Track qualified providers by pilot area/category, time to first suitable provider, request-to-provider response, provider acceptance, quote acceptance, booking completion, cancellations, disputes, repeat customer rate, provider retention, support effort and contribution margin per completed job. Registrations alone are not traction.

## 6. Dependencies and risks

Key dependencies: pilot-area research, provider recruitment, verification operations, payment provider approval, SMS/email provider, storage/hosting choice, privacy/terms review and support staffing. Timeline estimates are directional; the team should re-estimate after Phase 0 and technical spike.
