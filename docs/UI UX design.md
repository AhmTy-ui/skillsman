# UI/UX Design Specification — Skillsman

## 1. Design direction
Create a practical, trustworthy local-services marketplace. The interface should feel clear, professional and approachable—not like a generic fintech dashboard or an overly decorative startup template. Prioritize mobile usability, clarity of service information and confidence in the booking process.

## 2. Design principles
- **Trust through evidence:** show what was checked, when, and what remains unknown.
- **Clarity before conversion:** explain scope, charges, timing and next steps before asking users to commit.
- **Local and accessible:** use familiar language, recognizable service categories and location terminology.
- **Mobile first:** assume many users arrive on Android phones with variable network quality.
- **Low cognitive load:** one primary action per screen; avoid long forms where progressive steps work.
- **Honest states:** never use fake availability, inflated ratings or vague verification badges.

## 3. Visual system
### Colour
Use a restrained neutral foundation (warm off-white or light grey surfaces, charcoal text) with one confident primary brand colour and one restrained accent. Reserve semantic colours for success, warning, error and pending states. Confirm final palette with brand identity work and contrast testing.

### Typography
Use a highly legible sans-serif family. Establish a clear scale for page title, section heading, card title, body, labels and helper text. Body text should remain comfortable on small screens; avoid tiny grey metadata.

### Layout and components
- 8-point spacing rhythm.
- Rounded cards and form fields used consistently, not excessively.
- Clear button hierarchy: primary, secondary, text/destructive.
- Provider cards show name, main service, service area, verification level, rating count and response/availability information only when reliable.
- Use skeletons sparingly; provide useful empty states and retry actions.
- Use icons with text labels for unfamiliar actions.

## 4. Information architecture
### Customer app
Home, Categories, Search results, Provider profile, Create request, Quote comparison, Booking details, Updates/messages, Reviews, Help, Account.

### Provider app
Provider dashboard, Requests inbox, Request details, Quote builder, Jobs, Job details, Availability, Public profile, Verification, Help, Account.

### Admin console
Overview, Provider applications, Verification detail, Users, Bookings, Reports/disputes, Categories, Audit events, Settings.

## 5. Key screen requirements
### Home/discovery
- Search prompt: “What service do you need?”
- Category shortcuts for only active pilot categories.
- Location selector with clear selected area.
- Recently viewed or useful guidance only if it adds value.
- Do not show a large list of unsupported categories that have no active providers.

### Search results
- Filter by category, area and optional availability.
- Cards show relevant facts and clear “View profile” action.
- Explain when no providers match and offer a broader area or request-posting path.
- Avoid sorting by paid placement in a way that disguises quality or relevance.

### Provider profile
- Name/business name, service description, active services, service areas, experience, portfolio, reviews and verification explanation.
- Clear CTA: “Request a quote” or “Contact/request service”.
- Never show identity document images or private home address.

### Request form
Use progressive steps: service and job description; location/area; preferred timing; optional images; review and submit. Explain why each field is needed. Exact address should be requested only when operationally necessary and not displayed publicly.

### Quote comparison
Present itemized labour, materials, transport, inspection fee, scope, exclusions, schedule, quote expiry and provider details. Highlight differences without declaring a “best” provider automatically. Make quote revisions and questions easy.

### Booking detail
Show agreed scope, accepted quote, time, parties, status timeline, approved changes, next action and help/report option. Customer should understand who is expected to act next.

### Provider dashboard
Prioritize new relevant requests, upcoming jobs and actions needing attention. Do not use vanity charts before there is meaningful data. Make decline, ask question and submit quote actions clear.

### Verification screens
Explain required evidence, purpose, accepted formats, who can review it, expected review process and status. Show precise outcome and any correction request. Avoid implying approval is a guarantee.

### Admin console
Desktop-friendly but responsive. Use clear queues, filters, case assignment, evidence access warnings, reason codes and audit history. Sensitive evidence should require explicit authorized access.

## 6. Content and microcopy
Use plain English. Be direct and respectful. Examples:
- “Identity checked” rather than “100% trusted”.
- “Skills evidence reviewed” rather than “Guaranteed expert”.
- “Quote includes labour and transport; materials are estimated separately.”
- “Your exact address is shared with the confirmed provider when needed for the job.”
- “No providers found in this area. Try a nearby area or post a request.”

## 7. Interaction states
Every data-driven screen must define loading, empty, error, offline/slow-network, success and permission-denied states. Forms need inline validation and preserve safe input after recoverable errors. Destructive actions require confirmation. Booking state changes should explain the consequence before confirmation.

## 8. Accessibility and responsive behaviour
- Semantic headings, labels and landmarks.
- Keyboard-accessible controls and visible focus.
- WCAG-aligned colour contrast; do not communicate status by colour alone.
- Touch targets sized for mobile use.
- Images have meaningful alt text; decorative images are ignored by assistive technology.
- Support zoom and small screens without horizontal scrolling.
- Avoid motion that cannot be reduced.

## 9. Research and usability testing
Test prototypes with actual customers and active providers in the pilot area. Observe whether users understand verification, can compare quotes, know when a booking is confirmed, and can identify how to report a problem. Test on lower-cost Android devices and variable network conditions. Revise based on observed task completion, not aesthetic preference alone.

## 10. Design deliverables
- User journey maps and task flows.
- Low-fidelity wireframes for core customer/provider/admin journeys.
- High-fidelity responsive screens and component library.
- Clickable prototype for discovery → request → quote → booking.
- Design tokens and interaction/state specifications.
- Usability test notes and prioritized design fixes.


## Frontend/backend integration note

The UI is implemented in React + TypeScript and consumes the Laravel 13 REST API under `/api/v1`. Authentication uses Sanctum's stateful cookie/session flow for the first-party SPA, including CSRF handling. UI visibility is not authorization: Laravel Policies enforce access to requests, quotes, bookings, verification records and admin actions. All loading, error, empty and permission-denied states must reflect server responses rather than frontend assumptions.
