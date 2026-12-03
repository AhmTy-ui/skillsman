import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { Badge, Button, Card, EmptyState, ErrorAlert, LinkButton, PageHeader, Select, TextArea } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDateTime, humanize } from '../../lib/format';
import type { Paginated, SupportCase } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';
import { Pager } from '../account/Account';
import { StaffAsync } from './Admin';

const RESOLUTION_CODES = ['resolved_with_parties', 'refund_arranged', 'warning_issued', 'account_suspended', 'no_action_needed', 'insufficient_evidence', 'duplicate', 'other'].map((value) => ({
  value,
  label: humanize(value),
}));

const DISPUTE_OUTCOMES = [
  { value: 'resume', label: 'Resume the job (back to in progress)' },
  { value: 'complete', label: 'Mark the booking completed' },
  { value: 'cancel', label: 'Cancel the booking' },
  { value: 'close', label: 'Close the booking' },
];

type CaseType = 'disputes' | 'reports';
type StatusFilter = 'open' | 'mine' | 'closed';

export function CasesQueue() {
  const [params, setParams] = useSearchParams();
  const type: CaseType = params.get('type') === 'reports' ? 'reports' : 'disputes';
  const status = (['open', 'mine', 'closed'].includes(params.get('status') ?? '') ? params.get('status') : 'open') as StatusFilter;
  const page = Number(params.get('page') ?? 1);
  const list = useApi((signal) => api.get<Paginated<SupportCase>>(`/admin/${type}`, { query: { status, page }, signal }), [type, status, page]);
  const set = (patch: Record<string, string>) => setParams({ type, status, ...patch });

  return (
    <div>
      <PageHeader title="Support cases" actions={<LinkButton to="/admin" variant="secondary">Staff tools</LinkButton>} />
      <div className="mb-3 flex flex-wrap gap-2" role="tablist" aria-label="Case type">
        {(['disputes', 'reports'] as const).map((t) => (
          <button key={t} role="tab" aria-selected={type === t} onClick={() => setParams({ type: t, status })} className={`min-h-11 rounded-lg px-4 text-sm font-semibold ${type === t ? 'bg-brand-700 text-white' : 'border border-line bg-surface'}`}>
            {t === 'disputes' ? 'Booking disputes' : 'Reports'}
          </button>
        ))}
      </div>
      <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Case status">
        {(['open', 'mine', 'closed'] as const).map((s) => (
          <button key={s} role="tab" aria-selected={status === s} onClick={() => set({ status: s })} className={`min-h-9 rounded-full px-3 text-sm font-medium ${status === s ? 'bg-ink text-white' : 'border border-line bg-surface'}`}>
            {s === 'open' ? 'Open' : s === 'mine' ? 'Assigned to me' : 'Closed'}
          </button>
        ))}
      </div>
      <StaffAsync resource={list}>
        {(p) =>
          p.data.length === 0 ? (
            <EmptyState title="No cases here" />
          ) : (
            <>
              <ul className="space-y-3">
                {p.data.map((c) => (
                  <li key={c.id}>
                    <CaseCard supportCase={c} onChange={list.reload} />
                  </li>
                ))}
              </ul>
              <Pager page={p.meta?.current_page ?? page} last={p.meta?.last_page ?? 1} onPage={(n) => set({ page: String(n) })} />
            </>
          )
        }
      </StaffAsync>
    </div>
  );
}

function CaseCard({ supportCase: c, onChange }: { supportCase: SupportCase; onChange: () => void }) {
  const { hasRole } = useAuth();
  const [resolving, setResolving] = useState(false);
  const base = `/admin/${c.type === 'dispute' ? 'disputes' : 'reports'}/${c.id}`;
  const take = useAction(async () => {
    await api.post(`${base}/assign`);
    onChange();
  });
  const closed = c.status === 'resolved' || c.status === 'dismissed';

  return (
    <Card as="article">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h2 className="font-semibold">{humanize(c.reason_code)}</h2>
          <p className="text-sm text-muted">
            {c.type === 'dispute' ? 'Dispute' : 'Report'} opened {formatDateTime(c.created_at)}
            {c.booking_status_before && ` · booking was ${humanize(c.booking_status_before)}`}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Badge tone={closed ? 'neutral' : c.assigned_to_me ? 'info' : c.is_assigned ? 'neutral' : 'warning'}>
            {closed ? humanize(c.status) : c.assigned_to_me ? 'Assigned to you' : c.is_assigned ? 'Assigned' : 'Unassigned'}
          </Badge>
        </div>
      </div>
      <p className="mt-3 whitespace-pre-line text-sm">{c.description}</p>

      <div className="mt-4 flex flex-wrap items-center gap-3">
        {c.booking_id && (
          <Link to={`/admin/bookings/${c.booking_id}`} className="text-sm font-medium text-brand-700 underline">
            View booking (audited)
          </Link>
        )}
        {c.reported_user_id && hasRole('admin') && (
          <Link to={`/admin/accounts?user=${c.reported_user_id}`} className="text-sm font-medium text-brand-700 underline">
            Account actions for reported user
          </Link>
        )}
      </div>

      {!closed && (
        <div className="mt-4 border-t border-line pt-4">
          <ErrorAlert error={take.error} />
          {!c.is_assigned && (
            <Button pending={take.pending} onClick={() => take.run()}>
              Take this case
            </Button>
          )}
          {c.assigned_to_me && !resolving && (
            <Button variant="secondary" onClick={() => setResolving(true)}>
              Resolve
            </Button>
          )}
          {resolving && (
            <ResolveForm
              supportCase={c}
              base={base}
              onCancel={() => setResolving(false)}
              onDone={() => {
                setResolving(false);
                onChange();
              }}
            />
          )}
        </div>
      )}

      {closed && (c.resolution_code || c.resolution_notes) && (
        <p className="mt-4 border-t border-line pt-3 text-sm text-muted">
          Resolution: {humanize(c.resolution_code)} {c.resolution_notes && `— ${c.resolution_notes}`} · {formatDateTime(c.resolved_at)}
        </p>
      )}
    </Card>
  );
}

function ResolveForm({ supportCase: c, base, onCancel, onDone }: { supportCase: SupportCase; base: string; onCancel: () => void; onDone: () => void }) {
  const isDispute = c.type === 'dispute';
  const [form, setForm] = useState({ outcome: 'resume', status: 'resolved', resolution_code: 'resolved_with_parties', notes: '' });
  const resolve = useAction(async () => {
    const body = isDispute
      ? { outcome: form.outcome, resolution_code: form.resolution_code, notes: form.notes || null }
      : { status: form.status, resolution_code: form.resolution_code, notes: form.notes || null };
    await api.post(`${base}/resolve`, body);
    onDone();
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    if (window.confirm(isDispute ? 'Resolve this dispute? The booking status will change and both parties will be notified.' : 'Close this report?')) resolve.run();
  }

  return (
    <form onSubmit={submit} className="mt-2 space-y-4" noValidate>
      <ErrorAlert error={resolve.error} />
      {isDispute ? (
        <Select label="What happens to the booking?" options={DISPUTE_OUTCOMES} value={form.outcome} onChange={(e) => setForm({ ...form, outcome: e.target.value })} />
      ) : (
        <Select
          label="Outcome"
          options={[
            { value: 'resolved', label: 'Resolved — action taken' },
            { value: 'dismissed', label: 'Dismissed — no action' },
          ]}
          value={form.status}
          onChange={(e) => setForm({ ...form, status: e.target.value })}
        />
      )}
      <Select label="Resolution code" options={RESOLUTION_CODES} value={form.resolution_code} onChange={(e) => setForm({ ...form, resolution_code: e.target.value })} />
      <TextArea label="Notes (staff only)" rows={3} maxLength={3000} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
      <div className="flex gap-3">
        <Button type="submit" pending={resolve.pending}>
          Record resolution
        </Button>
        <Button type="button" variant="secondary" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
