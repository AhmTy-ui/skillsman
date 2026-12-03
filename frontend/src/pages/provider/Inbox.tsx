import { useState, type FormEvent } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { Alert, AsyncContent, Badge, Button, Card, Checkbox, DefinitionList, EmptyState, ErrorAlert, LinkButton, PageHeader, Select, TextArea, TextInput } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDate, formatDateTime, formatKobo, humanize, localInputToIso, nairaToKobo } from '../../lib/format';
import type { Paginated, Quote, ServiceRequest } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';
import { Pager } from '../account/Account';

const DECLINE_REASONS = [
  { value: 'not_available', label: 'Not available at that time' },
  { value: 'outside_area', label: 'Outside the area I cover' },
  { value: 'not_my_trade', label: 'Not a job I do' },
  { value: 'job_too_small', label: 'Job too small' },
  { value: 'job_too_large', label: 'Job too large for me' },
  { value: 'other', label: 'Other reason' },
];

const MAX_VALIDITY_DAYS = 30;

export function ProviderInbox() {
  const [params, setParams] = useSearchParams();
  const filter = params.get('filter') === 'all' ? 'all' : 'open';
  const page = Number(params.get('page') ?? 1);
  const list = useApi((signal) => api.get<Paginated<ServiceRequest>>('/provider/requests', { query: { filter, page }, signal }), [filter, page]);

  return (
    <div>
      <PageHeader title="Request inbox" subtitle="Requests customers sent you. Respond quickly — customers often choose the first clear quote." />
      <div className="mb-4 flex gap-2" role="tablist">
        {(['open', 'all'] as const).map((f) => (
          <button
            key={f}
            role="tab"
            aria-selected={filter === f}
            onClick={() => setParams({ filter: f })}
            className={`min-h-11 rounded-lg px-4 text-sm font-semibold ${filter === f ? 'bg-brand-700 text-white' : 'border border-line bg-surface'}`}
          >
            {f === 'open' ? 'Needs response' : 'All requests'}
          </button>
        ))}
      </div>
      <AsyncContent resource={list}>
        {(p) =>
          p.data.length === 0 ? (
            <EmptyState title={filter === 'open' ? 'No open requests' : 'No requests yet'}>
              Make sure your profile is published and lists the areas you cover so customers can find you.
            </EmptyState>
          ) : (
            <>
              <ul className="space-y-3">
                {p.data.map((r) => (
                  <li key={r.id}>
                    <Card as="article">
                      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                          <h2 className="font-semibold">
                            <Link to={`/provider/requests/${r.id}`} className="hover:underline">
                              {r.title}
                            </Link>
                          </h2>
                          <p className="text-sm text-muted">
                            {r.category?.name} · {r.lga}
                            {r.area_text ? ` — ${r.area_text}` : ''} · received {formatDate(r.invitation?.sent_at ?? r.created_at)}
                          </p>
                        </div>
                        <Badge tone={r.invitation?.status === 'sent' ? 'info' : 'neutral'}>{r.invitation?.status === 'sent' ? 'New' : humanize(r.invitation?.status ?? r.status)}</Badge>
                      </div>
                    </Card>
                  </li>
                ))}
              </ul>
              <Pager page={p.meta?.current_page ?? page} last={p.meta?.last_page ?? 1} onPage={(n) => setParams({ filter, page: String(n) })} />
            </>
          )
        }
      </AsyncContent>
    </div>
  );
}

export function InboxDetail() {
  const { id } = useParams();
  const detail = useApi((signal) => api.get<ServiceRequest>(`/service-requests/${id}`, { signal }), [id]);
  const [quoting, setQuoting] = useState(false);
  const [declining, setDeclining] = useState(false);

  const withdraw = useAction(async (quote: Quote) => {
    await api.post(`/quotes/${quote.id}/withdraw`);
    detail.reload();
  });

  return (
    <AsyncContent resource={detail}>
      {(r) => {
        const quotes = r.quotes ?? [];
        const current = quotes.find((q) => q.status === 'sent' && !q.is_expired) ?? null;
        const accepted = quotes.find((q) => q.status === 'accepted');
        const open = (r.status === 'open' || r.status === 'quoted') && r.invitation?.status !== 'declined';

        return (
          <div className="space-y-6">
            <PageHeader
              title={r.title}
              subtitle={`${r.category?.name ?? ''} · ${r.lga}${r.area_text ? ` — ${r.area_text}` : ''}`}
              actions={
                r.booking_id && accepted ? (
                  <LinkButton to={`/bookings/${r.booking_id}`}>Open job</LinkButton>
                ) : (
                  <LinkButton to="/provider/requests" variant="secondary">
                    Back to inbox
                  </LinkButton>
                )
              }
            />
            {r.booking_id && !accepted && <Alert tone="neutral">The customer booked another provider for this job.</Alert>}
            {r.status === 'cancelled' && <Alert tone="neutral">The customer cancelled this request.</Alert>}
            {r.invitation?.status === 'declined' && <Alert tone="neutral">You declined this request.</Alert>}

            <Card>
              <DefinitionList
                items={[
                  ['Description', <span className="whitespace-pre-line">{r.description}</span>],
                  ['Preferred timing', r.preferred_start_at ? `${formatDateTime(r.preferred_start_at)}${r.preferred_end_at ? ` – ${formatDateTime(r.preferred_end_at)}` : ''}` : 'Flexible'],
                  ['Location', `${r.lga}${r.area_text ? ` — ${r.area_text}` : ''}. The exact address is shared if the customer accepts your quote.`],
                  ['Received', formatDateTime(r.invitation?.sent_at ?? r.created_at)],
                ]}
              />
            </Card>

            <section aria-labelledby="myquote-h" className="space-y-3">
              <h2 id="myquote-h" className="text-xl font-bold">
                Your quote
              </h2>
              <ErrorAlert error={withdraw.error} />
              {current ? (
                <QuoteSummary quote={current} />
              ) : accepted ? (
                <QuoteSummary quote={accepted} />
              ) : (
                !quoting && <EmptyState title="You have not quoted yet">{open ? 'Send a clear quote with a breakdown so the customer can compare.' : null}</EmptyState>
              )}

              {open && !quoting && !declining && (
                <div className="flex flex-wrap gap-3">
                  <Button onClick={() => setQuoting(true)}>{current ? 'Revise quote' : 'Send a quote'}</Button>
                  {current ? (
                    <Button
                      variant="danger"
                      pending={withdraw.pending}
                      onClick={() => {
                        if (window.confirm('Withdraw your quote? The customer will no longer be able to accept it.')) withdraw.run(current);
                      }}
                    >
                      Withdraw quote
                    </Button>
                  ) : (
                    <Button variant="secondary" onClick={() => setDeclining(true)}>
                      Decline request
                    </Button>
                  )}
                </div>
              )}

              {quoting && (
                <QuoteForm
                  requestId={r.id}
                  previous={current}
                  onCancel={() => setQuoting(false)}
                  onSent={() => {
                    setQuoting(false);
                    detail.reload();
                  }}
                />
              )}
              {declining && (
                <DeclineForm
                  requestId={r.id}
                  onCancel={() => setDeclining(false)}
                  onDone={() => {
                    setDeclining(false);
                    detail.reload();
                  }}
                />
              )}
            </section>

            {quotes.filter((q) => q !== current && q !== accepted).length > 0 && (
              <details className="rounded-xl border border-line bg-surface p-4">
                <summary className="cursor-pointer font-semibold">Earlier versions</summary>
                <ul className="mt-3 divide-y divide-line text-sm">
                  {quotes
                    .filter((q) => q !== current && q !== accepted)
                    .map((q) => (
                      <li key={q.id} className="flex justify-between py-2">
                        <span>Version {q.version}</span>
                        <span>
                          {formatKobo(q.total_amount_kobo)} · {q.is_expired && q.status === 'sent' ? 'Expired' : humanize(q.status)}
                        </span>
                      </li>
                    ))}
                </ul>
              </details>
            )}
          </div>
        );
      }}
    </AsyncContent>
  );
}

function QuoteSummary({ quote: q }: { quote: Quote }) {
  return (
    <Card>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p className="text-2xl font-bold">{formatKobo(q.total_amount_kobo)}</p>
        <Badge tone={q.status === 'accepted' ? 'success' : 'info'}>{q.status === 'accepted' ? 'Accepted' : `Sent · version ${q.version}`}</Badge>
      </div>
      <DefinitionList
        items={[
          ['Labour', formatKobo(q.labour_amount_kobo)],
          ['Materials', q.materials_amount_kobo === null ? 'Not included' : `${formatKobo(q.materials_amount_kobo)}${q.materials_estimated ? ' (estimate)' : ''}`],
          ['Transport', formatKobo(q.transport_amount_kobo ?? 0)],
          ['Inspection fee', formatKobo(q.inspection_amount_kobo ?? 0)],
          ['Scope', <span className="whitespace-pre-line">{q.scope}</span>],
          ['Not included', q.exclusions || '—'],
          ['Proposed schedule', q.proposed_schedule || '—'],
          ['Valid until', formatDateTime(q.valid_until)],
        ]}
      />
    </Card>
  );
}

function toInputValue(date: Date): string {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
  return local.toISOString().slice(0, 16);
}

const nairaString = (kobo: number | null | undefined) => (kobo === null || kobo === undefined ? '' : (kobo / 100).toString());

function QuoteForm({ requestId, previous, onCancel, onSent }: { requestId: string; previous: Quote | null; onCancel: () => void; onSent: () => void }) {
  const [form, setForm] = useState({
    labour: nairaString(previous?.labour_amount_kobo),
    materials: nairaString(previous?.materials_amount_kobo),
    transport: nairaString(previous?.transport_amount_kobo),
    inspection: nairaString(previous?.inspection_amount_kobo),
    materials_estimated: previous?.materials_estimated ?? false,
    scope: previous?.scope ?? '',
    exclusions: previous?.exclusions ?? '',
    proposed_schedule: previous?.proposed_schedule ?? '',
    valid_until: toInputValue(new Date(Date.now() + 7 * 86_400_000)),
  });
  const [amountErrors, setAmountErrors] = useState<Record<string, string>>({});

  const amounts = {
    labour: nairaToKobo(form.labour),
    materials: nairaToKobo(form.materials),
    transport: nairaToKobo(form.transport),
    inspection: nairaToKobo(form.inspection),
  };
  const valid = Object.values(amounts).every((v) => v === null || Number.isFinite(v));
  // Preview only: the server computes the authoritative total.
  const total = valid ? Object.values(amounts).reduce<number>((sum, v) => sum + (v ?? 0), 0) : null;

  const send = useAction(async () => {
    await api.post(`/service-requests/${requestId}/quotes`, {
      labour_amount_kobo: amounts.labour,
      materials_amount_kobo: amounts.materials,
      transport_amount_kobo: amounts.transport,
      inspection_amount_kobo: amounts.inspection,
      materials_estimated: form.materials_estimated,
      scope: form.scope,
      exclusions: form.exclusions || null,
      proposed_schedule: form.proposed_schedule || null,
      valid_until: localInputToIso(form.valid_until),
    });
    onSent();
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    const errs: Record<string, string> = {};
    for (const [k, v] of Object.entries(amounts)) if (Number.isNaN(v)) errs[k] = 'Enter an amount in naira, for example 15000 or 15,000.50.';
    if (amounts.labour === null) errs.labour = 'Enter the labour cost (0 if none).';
    setAmountErrors(errs);
    if (Object.keys(errs).length === 0) send.run();
  }

  const fieldError = (local: string, server: string) => amountErrors[local] ?? send.error?.field(server);
  const maxValid = toInputValue(new Date(Date.now() + MAX_VALIDITY_DAYS * 86_400_000));

  return (
    <Card>
      <h3 className="text-lg font-semibold">{previous ? `Revise quote (will replace version ${previous.version})` : 'New quote'}</h3>
      <form onSubmit={submit} className="mt-4 grid gap-4 sm:grid-cols-2" noValidate>
        {send.error && !Object.keys(send.error.fieldErrors).length && (
          <div className="sm:col-span-2">
            <ErrorAlert error={send.error} />
          </div>
        )}
        <TextInput label="Labour (₦)" inputMode="decimal" value={form.labour} onChange={(e) => setForm({ ...form, labour: e.target.value })} error={fieldError('labour', 'labour_amount_kobo')} required />
        <TextInput
          label="Materials (₦, optional)"
          inputMode="decimal"
          hint="Leave empty if the customer provides materials."
          value={form.materials}
          onChange={(e) => setForm({ ...form, materials: e.target.value })}
          error={fieldError('materials', 'materials_amount_kobo')}
        />
        <TextInput label="Transport (₦, optional)" inputMode="decimal" value={form.transport} onChange={(e) => setForm({ ...form, transport: e.target.value })} error={fieldError('transport', 'transport_amount_kobo')} />
        <TextInput label="Inspection fee (₦, optional)" inputMode="decimal" value={form.inspection} onChange={(e) => setForm({ ...form, inspection: e.target.value })} error={fieldError('inspection', 'inspection_amount_kobo')} />
        <div className="sm:col-span-2">
          <Checkbox label="The materials cost is an estimate and may change (any increase still needs customer approval)" checked={form.materials_estimated} onChange={(e) => setForm({ ...form, materials_estimated: e.target.checked })} />
        </div>
        <p className="text-lg sm:col-span-2" aria-live="polite">
          Total: <strong>{total === null ? '—' : formatKobo(total)}</strong>
        </p>
        <div className="sm:col-span-2">
          <TextArea label="What the job includes" hint="Be specific: what you will do, and what you will bring." value={form.scope} maxLength={3000} onChange={(e) => setForm({ ...form, scope: e.target.value })} error={send.error?.field('scope')} required />
        </div>
        <div className="sm:col-span-2">
          <TextArea label="Not included (optional)" rows={2} value={form.exclusions} maxLength={2000} onChange={(e) => setForm({ ...form, exclusions: e.target.value })} error={send.error?.field('exclusions')} />
        </div>
        <TextInput label="When you can do it (optional)" placeholder="e.g. Saturday morning, about 3 hours" value={form.proposed_schedule} maxLength={200} onChange={(e) => setForm({ ...form, proposed_schedule: e.target.value })} error={send.error?.field('proposed_schedule')} />
        <TextInput
          label="Quote valid until"
          type="datetime-local"
          max={maxValid}
          value={form.valid_until}
          onChange={(e) => setForm({ ...form, valid_until: e.target.value })}
          error={send.error?.field('valid_until')}
          hint={`Up to ${MAX_VALIDITY_DAYS} days from now.`}
        />
        <div className="flex gap-3 sm:col-span-2">
          <Button type="submit" pending={send.pending} disabled={!valid}>
            {previous ? 'Send revised quote' : 'Send quote'}
          </Button>
          <Button type="button" variant="secondary" onClick={onCancel} disabled={send.pending}>
            Cancel
          </Button>
        </div>
      </form>
    </Card>
  );
}

function DeclineForm({ requestId, onCancel, onDone }: { requestId: string; onCancel: () => void; onDone: () => void }) {
  const [reason, setReason] = useState('not_available');
  const decline = useAction(async () => {
    await api.post(`/service-requests/${requestId}/decline`, { reason });
    onDone();
  });

  return (
    <Card>
      <form
        className="space-y-4"
        onSubmit={(e) => {
          e.preventDefault();
          decline.run();
        }}
      >
        <Select label="Why are you declining?" hint="Your reason helps Skillsman send you better-matched requests." options={DECLINE_REASONS} value={reason} onChange={(e) => setReason(e.target.value)} />
        <ErrorAlert error={decline.error} />
        <div className="flex gap-3">
          <Button type="submit" variant="danger" pending={decline.pending}>
            Decline request
          </Button>
          <Button type="button" variant="secondary" onClick={onCancel}>
            Go back
          </Button>
        </div>
      </form>
    </Card>
  );
}
