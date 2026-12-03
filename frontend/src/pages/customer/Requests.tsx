import { useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Alert, AsyncContent, Badge, Button, Card, DefinitionList, EmptyState, ErrorAlert, LinkButton, PageHeader, Stars } from '../../components/ui';
import { api, newIdempotencyKey } from '../../lib/api';
import { formatDate, formatDateTime, formatKobo, humanize } from '../../lib/format';
import type { Booking, Paginated, Quote, ServiceRequest } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

export function RequestsList() {
  const list = useApi((signal) => api.get<Paginated<ServiceRequest>>('/service-requests', { signal }), []);

  return (
    <div>
      <PageHeader title="My requests" actions={<LinkButton to="/requests/new">New request</LinkButton>} />
      <AsyncContent resource={list}>
        {(page) =>
          page.data.length === 0 ? (
            <EmptyState title="You have not posted any requests" action={<LinkButton to="/providers">Find a provider</LinkButton>}>
              Find a provider and request a quote, or post a request describing the job.
            </EmptyState>
          ) : (
            <ul className="space-y-3">
              {page.data.map((r) => (
                <li key={r.id}>
                  <Card as="article">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                      <div>
                        <h2 className="font-semibold">
                          <Link to={`/requests/${r.id}`} className="hover:underline">
                            {r.title}
                          </Link>
                        </h2>
                        <p className="text-sm text-muted">
                          {r.category?.name} · {r.lga} · posted {formatDate(r.created_at)}
                        </p>
                      </div>
                      <Badge tone={r.status === 'quoted' ? 'info' : r.status === 'accepted' ? 'success' : 'neutral'}>{humanize(r.status)}</Badge>
                    </div>
                  </Card>
                </li>
              ))}
            </ul>
          )
        }
      </AsyncContent>
    </div>
  );
}

const CURRENT: Quote['status'][] = ['sent'];

export function RequestDetail() {
  const { id } = useParams();
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const detail = useApi((signal) => api.get<ServiceRequest>(`/service-requests/${id}`, { signal }), [id]);
  const [confirming, setConfirming] = useState<Quote | null>(null);
  // Same key for retries of one acceptance, so a dropped connection never double-books.
  const acceptKey = useRef<string>(newIdempotencyKey());

  const accept = useAction(async (quote: Quote) => {
    const booking = await api.post<Booking>(`/quotes/${quote.id}/accept`, undefined, { headers: { 'Idempotency-Key': acceptKey.current } });
    navigate(`/bookings/${booking.id}?accepted=1`);
  });

  const cancel = useAction(async () => {
    detail.setData(await api.post<ServiceRequest>(`/service-requests/${id}/cancel`));
  });

  return (
    <AsyncContent resource={detail}>
      {(r) => {
        const current = (r.quotes ?? []).filter((q) => CURRENT.includes(q.status) && !q.is_expired);
        const history = (r.quotes ?? []).filter((q) => !current.includes(q));
        const open = r.status === 'open' || r.status === 'quoted';
        return (
          <div className="space-y-6">
            <PageHeader
              title={r.title}
              subtitle={`${r.category?.name ?? ''} · ${r.lga}${r.area_text ? ` — ${r.area_text}` : ''}`}
              actions={
                r.booking_id ? (
                  <LinkButton to={`/bookings/${r.booking_id}`}>View booking</LinkButton>
                ) : open ? (
                  <Button
                    variant="danger"
                    pending={cancel.pending}
                    onClick={() => {
                      if (window.confirm('Cancel this request? Providers will no longer be able to quote, and any current quotes will be declined.')) cancel.run();
                    }}
                  >
                    Cancel request
                  </Button>
                ) : undefined
              }
            />
            {params.get('created') && <Alert tone="success" title="Request sent">Invited providers have been notified. Quotes will appear here.</Alert>}
            <ErrorAlert error={cancel.error ?? accept.error} />

            <Card>
              <DefinitionList
                items={[
                  ['Status', <Badge>{humanize(r.status)}</Badge>],
                  ['Description', <span className="whitespace-pre-line">{r.description}</span>],
                  ['Preferred timing', r.preferred_start_at ? `${formatDateTime(r.preferred_start_at)}${r.preferred_end_at ? ` – ${formatDateTime(r.preferred_end_at)}` : ''}` : 'Flexible'],
                  ['Exact address', r.exact_address ? `${r.exact_address} (shared only with the confirmed provider)` : 'Not provided'],
                  ['Invited providers', r.invited_providers?.length ? r.invited_providers.map((p) => `${p.public_name} (${humanize(p.status)})`).join(', ') : 'None yet'],
                ]}
              />
            </Card>

            <section aria-labelledby="quotes-h">
              <h2 id="quotes-h" className="mb-3 text-xl font-bold">
                Quotes {current.length > 0 && <span className="text-muted">({current.length})</span>}
              </h2>
              {current.length === 0 ? (
                <EmptyState title={open ? 'No quotes yet' : 'No current quotes'}>{open ? 'Providers usually respond within a day. We will notify you when a quote arrives.' : null}</EmptyState>
              ) : (
                <QuoteComparison quotes={current} canAccept={open && !r.booking_id} onAccept={setConfirming} />
              )}
            </section>

            {history.length > 0 && (
              <details className="rounded-xl border border-line bg-surface p-4">
                <summary className="cursor-pointer font-semibold">Earlier and closed quotes ({history.length})</summary>
                <ul className="mt-3 divide-y divide-line text-sm">
                  {history.map((q) => (
                    <li key={q.id} className="flex justify-between py-2">
                      <span>
                        {q.provider?.public_name} · version {q.version}
                      </span>
                      <span>
                        {formatKobo(q.total_amount_kobo)} · {q.is_expired && q.status === 'sent' ? 'Expired' : humanize(q.status)}
                      </span>
                    </li>
                  ))}
                </ul>
              </details>
            )}

            {confirming && (
              <ConfirmAccept
                quote={confirming}
                pending={accept.pending}
                onCancel={() => setConfirming(null)}
                onConfirm={() => accept.run(confirming)}
              />
            )}
          </div>
        );
      }}
    </AsyncContent>
  );
}

function QuoteComparison({ quotes, canAccept, onAccept }: { quotes: Quote[]; canAccept: boolean; onAccept: (q: Quote) => void }) {
  const rows: [string, (q: Quote) => React.ReactNode][] = [
    ['Labour', (q) => formatKobo(q.labour_amount_kobo)],
    ['Materials', (q) => (q.materials_amount_kobo === null ? 'Not included' : `${formatKobo(q.materials_amount_kobo)}${q.materials_estimated ? ' (estimate)' : ''}`)],
    ['Transport', (q) => formatKobo(q.transport_amount_kobo ?? 0)],
    ['Inspection fee', (q) => formatKobo(q.inspection_amount_kobo ?? 0)],
    ['Total', (q) => <strong>{formatKobo(q.total_amount_kobo)}</strong>],
    ['Scope', (q) => <span className="whitespace-pre-line">{q.scope}</span>],
    ['Not included', (q) => q.exclusions || '—'],
    ['Proposed schedule', (q) => q.proposed_schedule || '—'],
    ['Valid until', (q) => formatDateTime(q.valid_until)],
  ];

  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      {quotes.map((q) => (
        <Card as="article" key={q.id} className="flex flex-col">
          <h3 className="text-lg font-semibold">
            <Link to={`/providers/${q.provider?.id}`} className="hover:underline">
              {q.provider?.public_name}
            </Link>
          </h3>
          <div className="mt-1 flex flex-wrap items-center gap-2">
            <Badge tone="neutral">{q.provider?.verification_label}</Badge>
            <Stars rating={q.provider?.average_rating ?? null} count={q.provider?.review_count ?? 0} />
          </div>
          {q.version > 1 && <p className="mt-2 text-sm text-muted">Revised quote (version {q.version})</p>}
          <dl className="mt-4 flex-1 space-y-2 text-sm">
            {rows.map(([label, render]) => (
              <div key={label} className="flex flex-col border-b border-line pb-2 last:border-0">
                <dt className="font-medium text-muted">{label}</dt>
                <dd>{render(q)}</dd>
              </div>
            ))}
          </dl>
          {canAccept && (
            <Button className="mt-4 w-full" onClick={() => onAccept(q)}>
              Accept this quote
            </Button>
          )}
        </Card>
      ))}
    </div>
  );
}

function ConfirmAccept({ quote, pending, onCancel, onConfirm }: { quote: Quote; pending: boolean; onCancel: () => void; onConfirm: () => void }) {
  return (
    <div role="dialog" aria-modal="true" aria-labelledby="confirm-h" className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-4 sm:items-center">
      <Card className="w-full max-w-lg">
        <h2 id="confirm-h" className="text-lg font-bold">
          Accept quote from {quote.provider?.public_name}?
        </h2>
        <ul className="mt-3 list-disc space-y-1 pl-5 text-sm">
          <li>
            The agreed price will be <strong>{formatKobo(quote.total_amount_kobo)}</strong>
            {quote.materials_estimated && ' (materials are an estimate)'}.
          </li>
          <li>All other quotes on this request will be declined.</li>
          <li>Your exact address and phone number will be shared with this provider.</li>
          <li>Any change to the scope or price later needs your approval.</li>
        </ul>
        <div className="mt-6 flex justify-end gap-3">
          <Button variant="secondary" onClick={onCancel} disabled={pending}>
            Go back
          </Button>
          <Button onClick={onConfirm} pending={pending} autoFocus>
            Accept and book
          </Button>
        </div>
      </Card>
    </div>
  );
}
