// Shapes mirror the Laravel API Resources in backend/app/Http/Resources/Api/V1.

export type RoleName = 'customer' | 'provider' | 'support' | 'verifier' | 'admin';

export interface User {
  id: string;
  name: string;
  display_name: string;
  preferred_language: 'en' | 'ig' | 'pcm' | null;
  email: string | null;
  phone: string | null;
  status: string;
  email_verified: boolean;
  phone_verified: boolean;
  roles: RoleName[];
  is_staff: boolean;
  mfa_enabled: boolean;
  provider_profile_id: string | null;
  terms_version: string | null;
  created_at: string;
}

export interface Paginated<T> {
  data: T[];
  meta?: { current_page: number; last_page: number; total?: number; unread?: number };
}

export interface Category {
  id: string;
  parent_id: string | null;
  name: string;
  slug: string;
  description: string | null;
}

export type PricingMode = 'fixed' | 'hourly' | 'quote' | 'inspection_required';

export interface Verification {
  status: string;
  label: string;
  explanation: string;
  is_verified: boolean;
}

export interface PublicService {
  id: string;
  category_id: string;
  category_name?: string | null;
  service_name: string;
  description: string | null;
  pricing_mode: PricingMode;
  is_active?: boolean;
}

export interface PublicProvider {
  id: string;
  public_name: string;
  provider_type: 'individual' | 'business';
  description: string | null;
  years_experience: number | null;
  verification: Verification;
  average_rating: number | null;
  review_count: number;
  services?: PublicService[];
  service_areas?: { id?: string; lga: string; town_or_area: string | null; travel_radius_km?: number | null }[];
}

export interface OwnProviderProfile extends PublicProvider {
  is_published: boolean;
  verification_expires_at: string | null;
  availability?: { weekday: number; start_time: string; end_time: string; is_available: boolean }[];
}

export interface ProviderDetail {
  provider: PublicProvider;
  recent_reviews: { rating: number; comment: string | null; created_at: string }[];
}

export type QuoteStatus = 'draft' | 'sent' | 'revised' | 'accepted' | 'rejected' | 'expired' | 'withdrawn';

export interface Quote {
  id: string;
  request_id: string;
  provider?: {
    id: string;
    public_name: string;
    verification_label: string;
    average_rating: number | null;
    review_count: number;
  };
  version: number;
  status: QuoteStatus;
  currency: string;
  labour_amount_kobo: number;
  materials_amount_kobo: number | null;
  transport_amount_kobo: number | null;
  inspection_amount_kobo: number | null;
  total_amount_kobo: number;
  materials_estimated: boolean;
  scope: string;
  exclusions: string | null;
  proposed_schedule: string | null;
  valid_until: string;
  is_expired: boolean;
  created_at: string;
}

export interface ServiceRequest {
  id: string;
  title: string;
  description: string;
  category?: Category;
  lga: string;
  area_text: string | null;
  exact_address?: string | null;
  access_notes?: string | null;
  preferred_start_at: string | null;
  preferred_end_at: string | null;
  status: string;
  is_owner: boolean;
  booking_id: string | null;
  invitation?: { status: string; sent_at: string | null; responded_at: string | null };
  invited_providers?: { id: string; public_name: string; status: string }[];
  quotes?: Quote[];
  created_at: string;
}

export type BookingStatus =
  | 'accepted'
  | 'scheduled'
  | 'in_progress'
  | 'completion_pending'
  | 'completed'
  | 'cancelled'
  | 'disputed'
  | 'closed';

export interface Booking {
  id: string;
  request_id: string;
  status: BookingStatus;
  my_side: 'customer' | 'provider' | null;
  next_actor: 'customer' | 'provider' | 'staff' | null;
  allowed_transitions: BookingStatus[];
  scheduled_for: string | null;
  currency: string;
  accepted_total_kobo: number;
  current_total_kobo?: number;
  accepted_scope?: Record<string, unknown> | null;
  provider?: { id: string; public_name: string; verification_label: string };
  customer?: { display_name: string; phone: string | null };
  job?: {
    title: string;
    description: string;
    lga: string;
    area_text: string | null;
    exact_address: string | null;
    access_notes: string | null;
  };
  change_requests?: {
    id: string;
    description: string;
    additional_amount_kobo: number;
    status: 'pending' | 'approved' | 'rejected' | 'withdrawn';
    requested_by_me: boolean;
    responded_at: string | null;
    created_at: string;
  }[];
  events?: {
    type: string;
    from_status: string | null;
    to_status: string | null;
    by_me: boolean;
    details: Record<string, string | number>;
    created_at: string;
  }[];
  dispute?: { id: string; status: string; reason_code: string } | null;
  my_review_submitted?: boolean;
  completed_at: string | null;
  cancelled_at: string | null;
  created_at: string;
}

export interface VerificationSubmission {
  id: string;
  status: string;
  requested_level: string;
  granted_level: string | null;
  reason_code: string | null;
  provider_message: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
  expires_at: string | null;
  documents?: {
    id: string;
    document_type: string;
    original_filename: string;
    mime_type: string;
    size_bytes: number;
    uploaded_at: string;
  }[];
  // Staff view only
  provider?: { id: string; public_name: string; provider_type: string; current_status: string };
  assigned_to_me?: boolean;
  is_assigned?: boolean;
  checks_performed?: string[] | null;
  reviewer_notes?: string | null;
}

export interface SupportCase {
  id: string;
  type: 'dispute' | 'report';
  booking_id: string | null;
  reported_user_id?: string | null;
  booking_status_before?: string | null;
  reason_code: string;
  description: string;
  status: string;
  assigned_to_me: boolean;
  is_assigned: boolean;
  resolution_code: string | null;
  resolution_notes: string | null;
  resolved_at: string | null;
  created_at: string;
}

export interface AppNotification {
  id: string;
  kind: string | null;
  message: string | null;
  path: string | null;
  read: boolean;
  created_at: string;
}
