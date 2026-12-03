# Backend Schema — Skillsman (PostgreSQL + Laravel Eloquent)

## 1. Purpose and implementation rules

This is a logical relational schema proposal, not a ready-to-run migration set. The application backend is **Laravel 13/PHP 8.3+**. Implement the schema using Laravel migrations and Eloquent models/relationships. PostgreSQL is the source of truth. Use UUID primary keys, foreign keys, indexes, explicit constraints and UTC timestamps. Store money as integer minor units (kobo) plus ISO currency code; never use floating-point money.

Laravel implementation conventions:
- One migration per coherent schema change; never edit a migration already deployed to shared environments.
- Use Eloquent models, casts, relationships, scopes and guarded/fillable allow-lists.
- Use database transactions for quote acceptance, booking creation, payment transitions and review eligibility.
- Use policies for record access; database constraints do not replace authorization.
- Prefer enums or constrained strings with validated application enums; keep migrations portable where practical.
- UUIDs should be generated server-side. Do not accept owner IDs from the browser as authoritative.

## 2. Core identity and provider tables

### `users`
- `id UUID PK`
- `name VARCHAR`, `email CITEXT UNIQUE NULL`, `phone_e164 VARCHAR UNIQUE NULL`
- `password VARCHAR(255) NULL` (Laravel password hash; never return through API)
- `status VARCHAR` (`active`, `pending_contact_verification`, `suspended`, `closed`)
- `email_verified_at TIMESTAMPTZ NULL`, `phone_verified_at TIMESTAMPTZ NULL`
- `remember_token VARCHAR(100) NULL` (Laravel-compatible where session remember-me is enabled)
- `created_at`, `updated_at`, `last_login_at NULL`

### `user_roles`
- `id UUID PK`, `user_id UUID FK users`, `role VARCHAR` (`customer`, `provider`, `support`, `verifier`, `admin`)
- `granted_by UUID FK users NULL`, `granted_at`, `revoked_at NULL`
- Unique active role per user/role. Staff roles require controlled administrative grant.

### `profiles`
- `id UUID PK`, `user_id UUID UNIQUE FK users`
- `display_name`, `avatar_object_key NULL`, `preferred_language NULL`, timestamps.

### `provider_profiles`
- `id UUID PK`, `user_id UUID UNIQUE FK users`
- `provider_type VARCHAR` (`individual`, `business`), `public_name`, `description`, `years_experience NULL`
- `verification_status`, `is_published BOOLEAN`, `average_rating NUMERIC` (derived/cache), `review_count INT`
- timestamps.

### `service_categories`
- `id UUID PK`, `parent_id UUID FK service_categories NULL`
- `name`, `slug UNIQUE`, `description NULL`, `is_active BOOLEAN`, `sort_order INT`.

### `provider_services`
- `id UUID PK`, `provider_id FK provider_profiles`, `category_id FK service_categories`
- `service_name`, `description NULL`, `pricing_mode VARCHAR` (`fixed`, `hourly`, `quote`, `inspection_required`), `is_active BOOLEAN`.

### `provider_service_areas`
- `id UUID PK`, `provider_id FK provider_profiles`, `lga VARCHAR`, `town_or_area VARCHAR NULL`, `travel_radius_km NUMERIC NULL`.
- Index `(lga, town_or_area)` and provider ID. Never expose provider home address.

### `provider_availability`
- `id UUID PK`, `provider_id FK provider_profiles`, `weekday SMALLINT`, `start_time TIME`, `end_time TIME`, `is_available BOOLEAN`.
- Optional date exceptions in `provider_availability_exceptions`.

### `verification_submissions` and `verification_documents`
- Submission: provider, submitter, status, verification level, reviewer, reviewed time, reason code, expiry, timestamps.
- Document: submission FK, document type, private `object_key`, safe original filename metadata, MIME, size, uploaded time, retention/deletion fields.
- Store only private object keys; never public document URLs.

## 3. Marketplace transaction tables

### `service_requests`
- `id UUID PK`, `customer_id FK users`, `category_id FK service_categories`
- `title`, `description`, `lga`, `area_text NULL`, `exact_address_encrypted NULL`
- `preferred_start_at NULL`, `preferred_end_at NULL`, `status VARCHAR` (`draft`, `open`, `quoted`, `accepted`, `cancelled`, `expired`, `disputed`, `closed`)
- timestamps.

### `service_request_providers`
- `request_id FK service_requests`, `provider_id FK provider_profiles`
- `delivery_status VARCHAR` (`sent`, `viewed`, `interested`, `declined`, `expired`), `sent_at`, `responded_at NULL`
- Composite PK `(request_id, provider_id)`.

### `quotes`
- `id UUID PK`, `request_id FK service_requests`, `provider_id FK provider_profiles`
- `version INT`, `status VARCHAR` (`draft`, `sent`, `revised`, `accepted`, `rejected`, `expired`, `withdrawn`)
- `labour_amount_kobo BIGINT`, `materials_amount_kobo BIGINT NULL`, `transport_amount_kobo BIGINT NULL`, `inspection_amount_kobo BIGINT NULL`
- `currency CHAR(3) DEFAULT 'NGN'`, `scope TEXT`, `exclusions TEXT NULL`, `valid_until TIMESTAMPTZ`
- timestamps; unique `(request_id, provider_id, version)`; amounts must be non-negative.

### `bookings`
- `id UUID PK`, `request_id FK service_requests UNIQUE`, `customer_id FK users`, `provider_id FK provider_profiles`
- `accepted_quote_id FK quotes`, `status VARCHAR` (`accepted`, `scheduled`, `in_progress`, `completion_pending`, `completed`, `cancelled`, `disputed`, `closed`)
- `scheduled_for TIMESTAMPTZ NULL`, `accepted_total_kobo BIGINT`, `currency CHAR(3)`
- `accepted_scope_snapshot JSONB`, timestamps, `completed_at NULL`.

### `booking_events`
- `id UUID PK`, `booking_id FK bookings`, `actor_user_id FK users NULL`
- `event_type`, `from_status NULL`, `to_status NULL`, `details JSONB`, `created_at`.
- Append-only to ordinary application roles; restrict update/delete permissions.

### `booking_change_requests`
- `id UUID PK`, `booking_id FK bookings`, `requested_by FK users`, `description`
- `additional_amount_kobo BIGINT DEFAULT 0`, `status VARCHAR` (`pending`, `approved`, `rejected`, `withdrawn`)
- `responded_by FK users NULL`, `responded_at NULL`, `created_at`.

### `booking_attachments`
- `id UUID PK`, `booking_id FK bookings`, `uploaded_by FK users`, `object_key`, `purpose`, `mime_type`, `size_bytes`, `created_at`.

## 4. Communication, trust and support

- `conversations(id, booking_id NULL, request_id NULL, created_at)`
- `conversation_participants(conversation_id FK, user_id FK, joined_at, last_read_at, PK(conversation_id,user_id))`
- `messages(id UUID PK, conversation_id FK, sender_id FK users, body TEXT, attachment_object_key NULL, created_at, deleted_at NULL)`; add abuse reporting and retention controls; do not log message content.
- `reviews(id UUID PK, booking_id FK bookings, reviewer_id FK users, reviewee_user_id FK users, rating SMALLINT CHECK 1..5, comment TEXT NULL, status VARCHAR, created_at)`; unique `(booking_id, reviewer_id)`.
- `reports(id UUID PK, reporter_id FK users, reported_user_id FK users NULL, booking_id FK bookings NULL, reason_code, description, status, assigned_to FK users NULL, created_at, resolved_at NULL)`.
- `disputes(id UUID PK, booking_id FK bookings UNIQUE, opened_by FK users, reason_code, description, status, resolution_code NULL, assigned_to FK users NULL, created_at, resolved_at NULL)`.

## 5. Payments, notifications and Laravel infrastructure tables

### `payment_records`
- `id UUID PK`, `booking_id FK bookings`, `payer_id FK users`, `provider_name`, `provider_reference UNIQUE`
- `amount_kobo BIGINT`, `currency CHAR(3)`, `status VARCHAR` (`initialized`, `pending`, `successful`, `failed`, `reversed`, `refunded`, `disputed`)
- `verified_at NULL`, timestamps. No PAN, CVV, PIN or raw bank credentials.

### `payment_webhook_events`
- `id UUID PK`, `provider_event_id UNIQUE`, `event_type`, `signature_valid BOOLEAN`, `payload_hash`, `processed_at NULL`, `processing_status`, `created_at`.
- Store minimal redacted payload metadata; never trust callback body until signature verification succeeds.

### `notifications`
- `id UUID PK`, `user_id FK users`, `channel`, `template_key`, `payload JSONB`, `status`, `sent_at NULL`, `created_at`.
- Laravel database notifications may be used if they satisfy the UI and retention requirements; external delivery status may require a separate delivery table.

### Laravel-managed tables

- `sessions`: use Laravel's database session driver if sessions are stored in PostgreSQL; otherwise use a supported shared session store.
- `password_reset_tokens`: Laravel-compatible password reset table.
- `personal_access_tokens`: created by Sanctum only if personal access tokens are needed; first-party SPA should use cookie/session auth.
- `jobs`, `job_batches`, `failed_jobs`: create when using Laravel database queue driver. If Redis is selected, configure Redis and still monitor failed jobs.
- `cache`, `cache_locks`: create only when using database cache/lock drivers.
- `notifications`: Laravel's standard database notification table if used.

### `audit_logs` and `idempotency_keys`

`audit_logs`: actor, action, resource type/id, request ID, truncated/hashed IP, minimal metadata, created time. Exclude secrets and document contents. Restrict write/read access.

`idempotency_keys`: user ID, key, operation, response status/reference, expiry; unique `(user_id, key, operation)`.

## 6. Relationships and constraints

- User 1—1 profile; User 1—0/1 provider profile.
- Provider 1—many services, service areas, availability entries and verification submissions.
- Customer 1—many service requests.
- Service request 1—many provider invitations and quotes; accepted request 1—0/1 booking.
- Booking 1—many events, changes, attachments, payment records, messages and reports.
- Booking 1—many eligible reviews (one per reviewer).
- Index providers by published status/category/service area; requests by customer/status/category/created time; bookings by customer/provider/status/scheduled time.
- Unique provider quote version, provider payment reference, webhook event ID and review per booking/reviewer.
- Enforce positive amounts, valid rating, valid weekday and non-negative file size.

## 7. Transaction and Eloquent implementation notes

Use `DB::transaction()` for quote acceptance and booking creation. Lock the request/quote row with `lockForUpdate()` while checking eligibility and accepting to prevent two quotes being accepted concurrently. Use a unique constraint to guarantee at most one booking per request. Dispatch queued notifications after commit. Webhook handlers must be idempotent and update payment records only after signature verification and provider-side confirmation. Use Eloquent policies for access; do not rely on model route binding alone.

## 8. Schema decisions still required

Confirm whether in-app chat is in MVP; whether payments are online or manual; provider verification evidence and retention; exact address encryption approach; LGA/service-area taxonomy; and whether staff roles need a formal permissions package. This schema is a starting point and should be refined with the product owner and engineering lead before migrations are frozen.
