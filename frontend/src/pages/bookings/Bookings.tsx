import { useState, type FormEvent } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { Alert, AsyncContent, Badge, Button, Card, DefinitionList, EmptyState, ErrorAlert, PageHeader, Select, TextArea, TextInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { BOOKING_STATUS_LABELS, formatDateTime, formatKobo, humanize, localInputToIso, nairaToKobo } from '../../lib/format';
import type { Booking, BookingStatus, Paginated } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

export function BookingsList({ as = 'customer' }: { as?: 'customer' | 'provider' }) {
  const [params, setParams] = useSearchParams();
  const state = params.get('state') ?? 'active';
  const list = useApi((signal) => api.get<Paginated<Booking>>('/bookings', { query: { as, state }, signal }), [as, state]);

  return (
    <div>
      <PageHeader title={as === 'provider' ? 'My jobs' : 'My bookings'} />
      <div className="mb-4 flex gap-2" role="tablist">
        {(['active', 'past'] as const).map((s) => (
          <button
            key={s}
            role="tab"
            aria-selected={state === s}
            onClick={() => setParams({ state: s })}
            className={`min-h-11 rounded-lg px-4 text-sm font-semibold ${state === s ? 'bg-brand-700 text-white' : 'border border-line bg-surface'}`}
          >
            {s === 'active' ? 'Active' : 'Past'}
          </button>
        ))}
      </div>
      <AsyncContent resource={list}>
        {(page) =>
          page.data.length === 0 ? (
            <EmptyState title={state === 'active' ? 'No active bookings' : 'No past bookings'}>{as === 'customer' ? 'Bookings appear here once you accept a quote.' : 'Jobs appear here once a customer accepts your quote.'}</EmptyState>
          ) : (
            <ul className="space-y-3">
              {page.data.map((b) => (
                <li key={b.id}>
                  <BookingRow booking={b} />
                </li>
              ))}
            </ul>
          )
        }
      </AsyncContent>
    </div>
  );
}

function BookingRow({ booking: b }: { booking: Booking }) {
  const needsMe = b.next_actor !== null && b.next_actor === b.my_side;
  return (
    <Card as="article">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="font-semibold">
            <Link to={`/bookings/${b.id}`} className="hover:underline">
              {b.job?.title ?? 'Booking'}
            </Link>
          </h2>
          <p className="text-sm text-muted">
            {b.my_side === 'provider' ? b.customer?.display_name : b.provider?.public_name} · {formatKobo(b.accepted_total_kobo)}
            {b.scheduled_for && ` · ${formatDateTime(b.scheduled_for)}`}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {needsMe && <Badge tone="warning">Needs your action</Badge>}
          <Badge tone={b.status === 'completed' ? 'success' : b.status === 'disputed' ? 'danger' : 'info'}>{humanize(b.status)}</Badge>
        </div>
      </div>
    </Card>
  );
}

/** Copy explaining each transition's consequence before the user confirms it. */
const TRANSITION_COPY: Partial<Record<BookingStatus, { label: string; explain: string; variant?: 'primary' | 'secondary' | 'danger' }>> = {
  scheduled: { label: 'Set the job date', explain: 'The customer will be notified of the date and time.' },
  in_progress: { label: 'Start the job', explain: 'Mark that work has started. The customer will be notified.' },
  completion_pending: { label: 'Mark work as finished', explain: 'The customer will be asked to confirm the job is complete.' },
  completed: { label: 'Confirm the job is complete', explain: 'Confirm only if the agreed work is done. You will then be able to leave a review.' },
  cancelled: { label: 'Cancel booking', explain: 'The booking will be cancelled for both of you. Give a reason so the other side understands.', variant: 'danger' },
  disputed: { label: 'Report a problem', explain: 'Skillsman support will review the booking. Status changes pause until support resolves it.', variant: 'danger' },
};

const DISPUTE_REASONS = ['no_show', 'poor_quality', 'scope_disagreement', 'price_disagreement', 'damage', 'safety', 'other'];

export function BookingDetail() {
  const { id } = useParams();
  const [params] = useSearchParams();
  const booking = useApi((signal) => api.get<Booking>(`/bookings/${id}`, { signal }), [id]);

  return (
    <AsyncContent resource={booking}>
      {(b) => <BookingView booking={b} onChange={booking.setData} justAccepted={params.get('accepted') === '1'} />}
    </AsyncContent>
  );
}

function BookingView({ booking: b, onChange, justAccepted }: { booking: Booking; onChange: (b: Booking) => void; justAccepted: boolean }) {
  const { user } = useAuth();
  const [target, setTarget] = useState<BookingStatus | null>(null);
  const otherParty = b.my_side === 'provider' ? b.customer?.display_name : b.provider?.public_name;
  const nextText =
    b.next_actor === null
      ? 'No further action is needed.'
      : b.next_actor === b.my_side
        ? 'You are expected to act next.'
        : b.next_actor === 'staff'
          ? 'Skillsman support is reviewing this booking.'
          : `Waiting for ${otherParty ?? 'the other party'}.`;

  const respond = useAction(async (changeId: string, decision: 'approved' | 'rejected' | 'withdrawn') => {
    onChange(await api.post<Booking>(`/change-requests/${changeId}/respond`, { decision }));
  });

  return (
    <div className="space-y-6">
      <PageHeader title={b.job?.title ?? 'Booking'} subtitle={`${b.my_side === 'provider' ? 'Customer' : 'Provider'}: ${otherParty ?? '—'}`} />
      {justAccepted && <Alert tone="success" title="Booking confirmed">The provider has been notified and will set a date with you.</Alert>}

      <Card>
        <p className="text-sm font-medium text-muted">Current status</p>
        <p className="mt-1 text-xl font-bold">{BOOKING_STATUS_LABELS[b.status]}</p>
        <p className="mt-1">{nextText}</p>
        {b.allowed_transitions.length > 0 && (
          <div className="mt-4 flex flex-wrap gap-2">
            {b.allowed_transitions.map((t) => (
              <Button key={t} variant={TRANSITION_COPY[t]?.variant ?? (t === 'cancelled' || t === 'disputed' ? 'danger' : 'primary')} onClick={() => setTarget(t)}>
                {TRANSITION_COPY[t]?.label ?? humanize(t)}
              </Button>
            ))}
          </div>
        )}
        {target && <TransitionForm booking={b} to={target} onDone={(nb) => { onChange(nb); setTarget(null); }} onCancel={() => setTarget(null)} />}
      </Card>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <h2 className="text-lg font-semibold">Agreed job</h2>
          <div className="mt-3">
            <DefinitionList
              items={[
                ['Agreed price', formatKobo(b.accepted_total_kobo)],
                ...(b.current_total_kobo !== undefined && b.current_total_kobo !== b.accepted_total_kobo ? ([['Price with approved changes', formatKobo(b.current_total_kobo)]] as [string, React.ReactNode][]) : []),
                ['Date', b.scheduled_for ? formatDateTime(b.scheduled_for) : 'Not set yet'],
                ['Area', [b.job?.lga, b.job?.area_text].filter(Boolean).join(' — ')],
                ['Address', b.job?.exact_address ?? 'Not provided'],
                ['Access notes', b.job?.access_notes ?? '—'],
                ...(b.my_side === 'provider' && b.customer?.phone ? ([['Customer phone', <a href={`tel:${b.customer.phone}`} className="underline">{b.customer.phone}</a>]] as [string, React.ReactNode][]) : []),
                ['Description', <span className="whitespace-pre-line">{b.job?.description}</span>],
              ]}
            />
          </div>
        </Card>

        <Card>
          <h2 className="text-lg font-semibold">Timeline</h2>
          {b.events?.length ? (
            <ol className="mt-3 space-y-3 border-l-2 border-line pl-4">
              {b.events.map((e, i) => (
                <li key={i}>
                  <p className="text-sm font-medium">
                    {e.to_status ? BOOKING_STATUS_LABELS[e.to_status] ?? humanize(e.to_status) : humanize(e.type)}
                    <span className="font-normal text-muted"> · {e.by_me ? 'you' : 'other party'}</span>
                  </p>
                  <p className="text-xs text-muted">{formatDateTime(e.created_at)}</p>
                  {(e.details.reason || e.details.note) && <p className="mt-1 text-sm">{e.details.reason ?? e.details.note}</p>}
                </li>
              ))}
            </ol>
          ) : (
            <p className="mt-2 text-muted">No updates yet.</p>
          )}
        </Card>
      </div>

      <Card>
        <h2 className="text-lg font-semibold">Changes to scope or price</h2>
        <p className="mt-1 text-sm text-muted">Any extra work or cost must be proposed here and approved by the customer before it applies.</p>
        <ErrorAlert error={respond.error} />
        {b.change_requests?.length ? (
          <ul className="mt-3 divide-y divide-line">
            {b.change_requests.map((c) => (
              <li key={c.id} className="py-3">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                  <div>
                    <p className="whitespace-pre-line">{c.description}</p>
                    <p className="text-sm text-muted">
                      +{formatKobo(c.additional_amount_kobo)} · {formatDateTime(c.created_at)}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <Badge tone={c.status === 'approved' ? 'success' : c.status === 'pending' ? 'warning' : 'neutral'}>{humanize(c.status)}</Badge>
                    {c.status === 'pending' && !c.requested_by_me && (
                      <>
                        <Button pending={respond.pending} onClick={() => window.confirm(`Approve this change? The price increases by ${formatKobo(c.additional_amount_kobo)}.`) && respond.run(c.id, 'approved')}>
                          Approve
                        </Button>
                        <Button variant="secondary" pending={respond.pending} onClick={() => respond.run(c.id, 'rejected')}>
                          Decline
                        </Button>
                      </>
                    )}
                    {c.status === 'pending' && c.requested_by_me && (
                      <Button variant="secondary" pending={respond.pending} onClick={() => respond.run(c.id, 'withdrawn')}>
                        Withdraw
                      </Button>
                    )}
                  </div>
                </div>
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-3 text-muted">No changes proposed.</p>
        )}
        {b.my_side === 'provider' && ['accepted', 'scheduled', 'in_progress'].includes(b.status) && <ProposeChange booking={b} onDone={onChange} />}
      </Card>

      {b.status === 'completed' && b.my_review_submitted === false && <ReviewForm booking={b} onDone={() => onChange({ ...b, my_review_submitted: true })} />}
      {b.my_review_submitted && <Alert tone="success">Thank you — your review has been submitted.</Alert>}

      {b.dispute && (
        <Alert tone="warning" title="Support case open">
          Reason: {humanize(b.dispute.reason_code)} · Status: {humanize(b.dispute.status)}
        </Alert>
      )}

      <p className="text-sm text-muted">
        Concerned about safety or conduct?{' '}
        <Link to={`/help?booking=${b.id}`} className="font-medium text-brand-700 underline">
          Report it to Skillsman
        </Link>
        {user && ' — reports are confidential.'}
      </p>
    </div>
  );
}

function TransitionForm({ booking, to, onDone, onCancel }: { booking: Booking; to: BookingStatus; onDone: (b: Booking) => void; onCancel: () => void }) {
  const [form, setForm] = useState({ scheduled_for: '', reason: '', reason_code: '', description: '', note: '' });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);
  const copy = TRANSITION_COPY[to];

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setError(null);
    try {
      const body: Record<string, unknown> = { to };
      if (to === 'scheduled') body.scheduled_for = localInputToIso(form.scheduled_for);
      if (to === 'cancelled') body.reason = form.reason;
      if (to === 'disputed') Object.assign(body, { reason_code: form.reason_code, description: form.description });
      if (form.note) body.note = form.note;
      onDone(await api.post<Booking>(`/bookings/${booking.id}/transitions`, body));
    } catch (err) {
      setError(err as ApiError);
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={submit} className="mt-4 space-y-4 rounded-lg border border-line bg-canvas p-4">
      <p className="font-semibold">{copy?.label ?? humanize(to)}</p>
      {copy && <p className="text-sm">{copy.explain}</p>}
      {error && Object.keys(error.fieldErrors).length === 0 && <ErrorAlert error={error} />}
      {to === 'scheduled' && <TextInput label="Date and time" type="datetime-local" required value={form.scheduled_for} onChange={(e) => setForm({ ...form, scheduled_for: e.target.value })} error={error?.field('scheduled_for')} />}
      {to === 'cancelled' && <TextArea label="Reason" required maxLength={500} rows={2} value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} error={error?.field('reason')} />}
      {to === 'disputed' && (
        <>
          <Select label="What went wrong?" required value={form.reason_code} onChange={(e) => setForm({ ...form, reason_code: e.target.value })} placeholder="Choose a reason" options={DISPUTE_REASONS.map((r) => ({ value: r, label: humanize(r) }))} error={error?.field('reason_code')} />
          <TextArea label="Describe the problem" required maxLength={3000} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} error={error?.field('description')} hint="If anyone is in immediate danger, contact emergency services first." />
        </>
      )}
      {(to === 'in_progress' || to === 'completion_pending' || to === 'completed') && <TextInput label="Note (optional)" maxLength={500} value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} />}
      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onCancel}>
          Go back
        </Button>
        <Button type="submit" variant={copy?.variant === 'danger' ? 'danger' : 'primary'} pending={pending}>
          Confirm
        </Button>
      </div>
    </form>
  );
}

function ProposeChange({ booking, onDone }: { booking: Booking; onDone: (b: Booking) => void }) {
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ description: '', amount: '' });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    const kobo = nairaToKobo(form.amount || '0');
    if (kobo === null || Number.isNaN(kobo)) {
      setError(new ApiError(422, 'validation_failed', '', { additional_amount_kobo: ['Enter an amount in naira, e.g. 2500 or 2500.50.'] }));
      return;
    }
    setPending(true);
    setError(null);
    try {
      onDone(await api.post<Booking>(`/bookings/${booking.id}/change-requests`, { description: form.description, additional_amount_kobo: kobo }));
      setOpen(false);
      setForm({ description: '', amount: '' });
    } catch (err) {
      setError(err as ApiError);
    } finally {
      setPending(false);
    }
  }

  if (!open)
    return (
      <Button variant="secondary" className="mt-4" onClick={() => setOpen(true)}>
        Propose a change
      </Button>
    );

  return (
    <form onSubmit={submit} className="mt-4 space-y-4 rounded-lg border border-line bg-canvas p-4">
      {error && Object.keys(error.fieldErrors).length === 0 && <ErrorAlert error={error} />}
      <TextArea label="What changed and why?" required minLength={10} maxLength={2000} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} error={error?.field('description')} />
      <TextInput label="Additional cost (₦)" inputMode="decimal" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} error={error?.field('additional_amount_kobo')} hint="Enter 0 if the change does not affect the price." />
      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={() => setOpen(false)}>
          Cancel
        </Button>
        <Button type="submit" pending={pending}>
          Send to customer
        </Button>
      </div>
    </form>
  );
}

function ReviewForm({ booking, onDone }: { booking: Booking; onDone: () => void }) {
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const submit = useAction(async () => {
    await api.post(`/bookings/${booking.id}/reviews`, { rating, comment: comment || null });
    onDone();
  });

  return (
    <Card>
      <h2 className="text-lg font-semibold">Leave a review</h2>
      <p className="mt-1 text-sm text-muted">Reviews are linked to this completed booking and shown on the provider's profile.</p>
      <ErrorAlert error={submit.error} />
      <fieldset className="mt-4">
        <legend className="text-sm font-medium">Rating</legend>
        <div className="mt-2 flex gap-2">
          {[1, 2, 3, 4, 5].map((n) => (
            <label key={n} className={`flex size-11 cursor-pointer items-center justify-center rounded-lg border text-sm font-semibold ${rating === n ? 'border-brand-700 bg-brand-700 text-white' : 'border-line bg-surface'}`}>
              <input type="radio" name="rating" value={n} checked={rating === n} onChange={() => setRating(n)} className="sr-only" />
              {n}
              <span className="sr-only"> out of 5</span>
            </label>
          ))}
        </div>
      </fieldset>
      <div className="mt-4">
        <TextArea label="Comment (optional)" maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)} />
      </div>
      <Button className="mt-4" disabled={rating === 0} pending={submit.pending} onClick={() => submit.run()}>
        Submit review
      </Button>
    </Card>
  );
}
