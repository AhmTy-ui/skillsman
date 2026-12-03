const naira = new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 2 });

/** Amounts are integer kobo on the wire; never do money maths in floats. */
export function formatKobo(kobo: number | null | undefined): string {
  if (kobo === null || kobo === undefined) return '—';
  return naira.format(kobo / 100);
}

/** Parses a naira amount typed by a user ("12,500.50") into integer kobo. */
export function nairaToKobo(input: string): number | null {
  const cleaned = input.replace(/[,\s₦]/g, '');
  if (cleaned === '') return null;
  if (!/^\d+(\.\d{0,2})?$/.test(cleaned)) return NaN;
  const [whole, frac = ''] = cleaned.split('.');
  return Number(whole) * 100 + Number(frac.padEnd(2, '0'));
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—';
  return new Date(iso).toLocaleString('en-NG', { dateStyle: 'medium', timeStyle: 'short' });
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  return new Date(iso).toLocaleDateString('en-NG', { dateStyle: 'medium' });
}

/** "in_progress" → "In progress" */
export function humanize(value: string | null | undefined): string {
  if (!value) return '';
  const s = value.replace(/_/g, ' ');
  return s.charAt(0).toUpperCase() + s.slice(1);
}

export const PRICING_LABELS: Record<string, string> = {
  fixed: 'Fixed price',
  hourly: 'Hourly rate',
  quote: 'Quote on request',
  inspection_required: 'Inspection before quote',
};

export const BOOKING_STATUS_LABELS: Record<string, string> = {
  accepted: 'Quote accepted',
  scheduled: 'Scheduled',
  in_progress: 'In progress',
  completion_pending: 'Waiting for customer to confirm completion',
  completed: 'Completed',
  cancelled: 'Cancelled',
  disputed: 'Under review by Skillsman support',
  closed: 'Closed',
};

export const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** For <input type="datetime-local"> values → ISO string with timezone. */
export function localInputToIso(value: string): string | null {
  return value ? new Date(value).toISOString() : null;
}
