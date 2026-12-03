# Product Requirements Document (PRD) — Skillsman

**Product:** Skillsman  
**Version:** 1.0 draft  
**Market hypothesis:** Ebonyi State, Nigeria  
**Status:** Proposed MVP; product-market fit not yet established

## 1. Product summary
Skillsman is a local services marketplace that helps customers find and engage skilled professionals and small service businesses. It aims to reduce the uncertainty of relying entirely on informal referrals by making provider information, service coverage, quotations, booking details and transaction feedback easier to inspect.

**Positioning hypothesis:** “Skillsman — Find skilled professionals. Book with confidence.” This is a hypothesis to validate, not a proven market position.

## 2. Problem statement
Customers may struggle to identify available, competent and reliable providers, compare prices and agree job scope. Skilled workers may depend heavily on personal referrals and have limited reach beyond their existing networks. Both sides can experience unclear expectations, cancellations, non-payment or disagreements about materials, travel and completion. These problems are hypotheses requiring field validation in the launch area.

## 3. Goals
- Help a customer discover relevant providers in a defined service area.
- Help a customer compare profiles and request a clear quotation.
- Help providers receive relevant job requests and communicate scope/pricing.
- Create a reliable record of quote, booking, changes and completion.
- Give users a way to review a completed transaction or report an issue.
- Learn whether local users will repeatedly transact through Skillsman.

## 4. Non-goals for MVP
- Statewide launch across all 13 LGAs at once.
- Every conceivable service category.
- Guaranteed provider quality or guaranteed personal safety.
- In-house escrow, wallet or custody of customer funds.
- Complex automated matching, AI recommendations or dynamic pricing.
- Continuous background location tracking.
- Native iOS/Android apps if a responsive PWA can validate the workflow.

## 5. Target users
### Primary demand-side hypothesis
Households and individuals in the selected pilot area who need home/technical or other practical services and have access to a smartphone or assisted digital access. They value trust, skill evidence, response time, clear pricing and accountability.

### Primary supply-side hypothesis
Active independent professionals and small service businesses with demonstrable experience, service coverage and willingness to respond to digital job requests. They want more qualified customers, clearer job details and a credible public profile.

### Secondary segments to test
Landlords/property managers, SMEs, schools, offices, hotels and event organisers with recurring service requirements. Do not assume they will adopt without interviews and paid pilot evidence.

## 6. Launch scope
Choose one concentrated launch area and two or three related categories after customer/provider interviews. Home/technical services and automotive services are candidate categories, not final decisions. Recruit real active providers before driving customer demand.

## 7. Core user stories and requirements
### Customer
- As a customer, I can browse/search services by category and area so I can find relevant providers.
- I can view provider details, service coverage, verification level, portfolio and reviews.
- I can submit a service request with description, preferred time and approximate area.
- I can receive and compare quotations with itemized charges, scope, exclusions and expiry.
- I can accept a quote and see the confirmed booking details.
- I can see updates, approve scope changes, confirm completion or raise a dispute.
- I can review a completed transaction.

### Provider
- As a provider, I can create and manage a service profile and service areas.
- I can submit evidence for a clearly defined verification tier.
- I can receive requests relevant to my services and coverage.
- I can decline, ask questions or submit a structured quote.
- I can manage accepted jobs and request approval for scope/price changes.
- I can mark work complete and respond to eligible feedback or support cases.

### Admin/staff
- As a verifier, I can review assigned evidence and record exactly what was checked.
- As support, I can investigate a report/dispute with access limited to relevant records.
- As an admin, I can manage users/categories and suspend accounts with an auditable reason.

## 8. MVP feature requirements
| Feature | Priority | Acceptance criteria |
|---|---|---|
| Registration/login | Must | Verified contact; secure session; reset and logout work |
| Provider profiles | Must | Public fields controlled; provider can edit own profile only |
| Categories and areas | Must | Searchable categories and launch-area service coverage |
| Provider search | Must | Filter by category and service area; private fields never exposed |
| Service request | Must | Customer can submit valid request; request is visible only to owner and invited/authorized providers |
| Quotes | Must | Provider quote includes scope, cost components, exclusions and validity |
| Booking | Must | Customer acceptance snapshots agreed quote; valid state transitions enforced |
| Job updates | Must | Parties can view status and approved changes |
| Completion/review | Must | Review only after eligible completed booking |
| Reports/disputes | Must | User can submit issue; staff can assign and record outcome |
| Verification | Must | Admin-assisted review with precise badge meaning and audit trail |
| Online payment | Conditional | Only after provider/legal model confirmed and webhook reconciliation implemented |
| In-app chat | Should/conditional | Include if pilot research shows messaging is needed; otherwise structured updates/contact handoff |
| Advanced matching | Later | Not needed to validate first transactions |

## 9. User experience requirements
- Mobile-first and usable on common Android devices.
- Clear, low-friction forms with plain language and examples.
- Do not imply “verified” means guaranteed safe or high quality.
- Display quote breakdown and scope before acceptance.
- Show status, next action and responsible party on each booking.
- Use low-bandwidth-friendly images and avoid unnecessary animation.
- Provide accessible labels, contrast, keyboard support and clear validation errors.

## 10. Business model hypotheses
Potential models include a fee/commission on completed jobs, provider lead fees or subscriptions, and institutional plans. None should be finalized without willingness-to-pay tests and unit economics. Begin with a transparent pilot arrangement and record all operational costs. Do not charge providers merely for registration before proving value.

## 11. Success metrics
- Time to first suitable provider.
- Search-to-request conversion.
- Provider response/acceptance rate.
- Quote acceptance rate.
- Paid completed bookings (where payment tracking is available).
- Completion and cancellation rates.
- Disputes and support effort per booking.
- Repeat customer rate and provider retention.
- Contribution margin per completed job.

Registrations and profile counts are not sufficient evidence of product-market fit. Completed transactions, repeat behaviour and healthy provider participation are stronger signals.

## 12. Validation plan
- Interview approximately 30 potential customers about their most recent service purchase, discovery method, pain points, trust, price and willingness to transact.
- Interview approximately 30–40 active providers about customer acquisition, request volume, availability, travel, pricing, cancellation/non-payment and fee willingness.
- Recruit approximately 15–20 providers across the selected categories.
- Run a concierge pilot and aim for an initial 20–30 paid completed bookings as an experiment target, not a guaranteed forecast.
- Track every funnel stage and interview participants after transactions.

## 13. Risks and dependencies
Marketplace liquidity, quality variation, safety, verification cost, payment/legal responsibilities, customer acquisition, low repeat frequency and operational workload. Dependencies include hosting, messaging, object storage, payment provider (if enabled), legal/privacy review and local provider recruitment.

## 14. Open decisions
Pilot location; first categories; whether customer can broadcast a request or select a provider; verification tiers; whether exact address is shared and when; cancellation rules; support hours; fee model; online payment scope; dispute/refund responsibility; messaging channel; retention periods; legal terms and privacy notice.


## Technical implementation alignment

The selected backend baseline is Laravel 13 (PHP 8.3+) with PostgreSQL. The frontend is React + TypeScript. Laravel owns all business rules, authentication, authorization, validation, booking/quote state transitions and payment verification. The first-party browser application uses Laravel Sanctum stateful cookie/session authentication. This technical choice does not change the product scope or user journeys above.
