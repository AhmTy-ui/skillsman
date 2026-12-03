# Application Flows — Skillsman

## 1. Roles
- Guest/customer: discovers services and requests work.
- Provider: creates a service profile, receives requests, quotes and delivers work.
- Staff: verifies providers, supports users and handles reports.

## 2. Customer flow
1. Open Skillsman.
2. Browse categories or search by service and area.
3. View provider cards and provider profile: services, service area, verification level, experience/portfolio, reviews and availability indicator.
4. Select provider or create a request for matching providers.
5. Describe the job; add optional photos, approximate location, preferred date/time and access constraints.
6. Review request summary and submit.
7. Receive provider response/quotation.
8. Compare quote details: labour, materials, transport, inspection, timing, exclusions and validity.
9. Ask a question or request revision.
10. Accept one quote; confirm booking.
11. See booking summary and updates.
12. Provider marks work started; customer can view status.
13. Provider requests completion; customer confirms or raises an issue.
14. Submit review linked to the completed booking.

**Exception paths:** provider declines/does not respond → offer another provider; quote expires → request new quote; customer cancels → apply published cancellation policy; scope changes → provider submits change request and customer approves; dispute → freeze ordinary completion flow and create support case.

## 3. Provider onboarding flow
1. Register and verify contact channel.
2. Choose “Offer services”.
3. Enter individual/business name, primary category, skills, experience description, service areas, working hours and contact preferences.
4. Add portfolio/reference evidence where useful.
5. Submit identity/skill evidence required for the relevant verification tier.
6. See application status and any requested corrections.
7. Verifier reviews evidence and records outcome.
8. Provider sees exact verification level and may publish profile once minimum requirements are met.
9. Set availability and receive requests.

Provider verification must not be represented as a guarantee. A provider may be listed with a clearly labelled unverified/limited state only if product policy permits it.

## 4. Provider job flow
1. Receive relevant request notification.
2. Open request and review job details.
3. Accept interest/decline; if interested, ask clarification or submit quote.
4. Quote includes scope, labour, materials, transport, inspection fee, schedule, validity and exclusions.
5. Customer accepts quote; booking is created with immutable accepted quote snapshot.
6. Provider confirms schedule and marks arrival/start where appropriate.
7. Record approved changes before extra work.
8. Mark completion and provide completion notes/photos if required.
9. Customer confirms or disputes.
10. Provider responds to support case if opened; receives eligible review.

## 5. Admin/verifier flow
1. Staff signs in with MFA.
2. Dashboard shows pending verification, reports, disputes and operational exceptions.
3. Verifier opens assigned application; accesses evidence only for that case.
4. Records checks performed, outcome, reason code, expiry and notes.
5. System writes audit event and notifies provider.
6. Support opens reported booking, reviews relevant transaction history and messages, records actions and escalates safety/legal concerns.
7. Admin may suspend account or booking only with reason and audit trail.

## 6. Navigation structure
**Customer:** Home / Categories / Search / Requests / Bookings / Messages or Updates / Profile / Help.  
**Provider:** Dashboard / Requests / Quotes / Jobs / Availability / Profile / Verification / Earnings or Payment Records / Help.  
**Admin:** Overview / Users / Provider Applications / Bookings / Reports & Disputes / Categories / Audit Log / Settings.

## 7. Critical flow rules
- Do not expose exact customer address to all search results.
- A quote must be accepted by the customer before it becomes the booking's agreed price/scope.
- Changes to scope or price require explicit approval and a record.
- Only booking parties and authorized staff can access private job details.
- Reviews require an eligible completed transaction.
- Payment status is confirmed by server-side provider verification, not user screenshots or redirects.
