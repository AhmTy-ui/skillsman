# Data Security and Privacy — Skillsman

## 1. Purpose

Define how Skillsman collects, accesses, stores, transmits, retains and deletes personal and operational data. The platform should collect only what is needed to connect customers and providers, manage service transactions and support safety/accountability.

## 2. Data classification

| Class | Examples | Required handling |
|---|---|---|
| Public | Published provider name, service categories, public portfolio, approved reviews | Publish only with user consent and moderation; no private metadata |
| Internal | Category configuration, operational metrics, non-sensitive support notes | Authenticated staff access; do not expose in public API |
| Personal | Name, phone, email, profile, service request details | Purpose limitation, access controls, TLS, retention schedule |
| Sensitive/high-risk | Identity documents, verification evidence, exact home address, private job photos, safety reports | Strict least privilege, private storage, encryption, access audit, short retention where possible |
| Financial references | Provider transaction reference, amount, status, refund reference | Restrict access; never store card number, CVV, PIN or online banking credentials |
| Security secrets | Password hashes, session identifiers, OTP/reset tokens, API keys | Never log; hash/tokenize/encrypt appropriately; secrets manager/environment injection |

## 3. Collection and minimization

- Collect only fields needed for account operation, service matching, booking, verification and support.
- Do not request identity documents from customers unless a clearly justified workflow requires them.
- Do not collect precise GPS location by default. Use LGA/area first; request exact address only when a confirmed job requires it.
- Avoid exposing a provider's private home address; service coverage should be represented as areas/radius.
- Explain why each optional field or file is requested.
- Separate public profile information from private verification and operational records.

## 4. Access control

- Enforce access in Laravel Policies and scoped queries, not only frontend visibility.
- Customers can access their own requests/bookings and records necessary to participate in them.
- Providers can access requests explicitly assigned/invited to them and bookings where they are the assigned provider.
- Verifiers access evidence only for assigned verification cases.
- Support accesses records necessary for assigned reports/disputes; access is logged.
- Admin access is not unlimited by default; require reason, least privilege and audit logging for sensitive actions.
- Database and storage access are limited to service identities; developers should not use production data locally.

## 5. Storage and encryption

- Use PostgreSQL for structured records and private S3-compatible storage for documents/attachments.
- Require TLS for all network traffic, including database connections where supported.
- Encrypt storage volumes/backups and private object storage at rest.
- Consider application-level encryption for exact service addresses and other high-risk fields. Keep encryption keys separate from the database and rotate them under a documented process.
- Store object keys and metadata, not public file URLs, in PostgreSQL.
- Use random, non-guessable object keys; do not use original filenames as storage paths.
- Keep secrets out of Git, logs, frontend bundles and error messages.

## 6. File handling

Laravel upload handling must validate file size, extension and detected MIME type; reject executable/script formats; generate random object keys; store in a private disk; and authorize every preview/download. Where feasible, scan uploads for malware before making them available to staff. Strip EXIF metadata from public portfolio images where practical. Verification evidence must never be served from a public bucket.

## 7. Transmission and API responses

- HTTPS only in production.
- Use Sanctum secure cookies and CSRF protections for the first-party SPA.
- Configure exact allowed origins and credentialed CORS; no wildcard credentialed CORS.
- Return only fields required by the screen/API consumer through Laravel API Resources.
- Do not return password hashes, internal reviewer notes, private document keys, full exact address to public search, or payment secrets.
- Use short-lived authorized download URLs only after server-side authorization.

## 8. Retention and deletion

Create a data retention schedule before launch. Define separate periods for identity evidence, rejected verification applications, support/dispute records, messages, payment references, audit logs and inactive accounts. Retain records only as long as required for the stated purpose, legitimate dispute handling or legal/accounting obligations. Support account closure by revoking sessions, hiding public profiles and deleting or anonymizing eligible data. Apply legal holds where required and document exceptions.

## 9. Logging and analytics

- Redact passwords, OTPs, cookies, bearer tokens, payment credentials, identity data and exact addresses.
- Prefer event counts and aggregated funnel metrics over collecting extra personal details.
- Restrict raw logs and define retention/access controls.
- Do not put message bodies or verification-document contents in routine logs.
- Use pseudonymous identifiers in analytics where feasible.

## 10. Backups and recovery

Encrypt backups, restrict backup access, separate backup credentials from production application credentials and test restoration periodically. Define recovery point and recovery time objectives based on the pilot's actual risk. Deletion workflows must account for backup lifecycle and legal retention requirements.

## 11. Privacy and compliance decisions

Before public launch, obtain qualified advice on applicable Nigerian privacy/data-protection obligations, cross-border hosting/processing, data-subject requests, breach response, vendor contracts and retention. Publish an accurate privacy notice and terms. Do not claim compliance or certification merely because technical controls exist.
