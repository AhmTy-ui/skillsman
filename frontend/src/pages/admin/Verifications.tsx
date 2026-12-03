import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Alert, Badge, Button, Card, Checkbox, DefinitionList, EmptyState, ErrorAlert, LinkButton, PageHeader, Select, TextArea, TextInput } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDate, formatDateTime, humanize } from '../../lib/format';
import type { Paginated, VerificationSubmission } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';
import { LEVELS } from '../provider/Verification';
import { StaffAsync } from './Admin';

const CHECKS = [
  { value: 'identity_document', label: 'Identity document is genuine and readable' },
  { value: 'face_match', label: 'Photo matches the applicant' },
  { value: 'trade_certificate', label: 'Trade certificate reviewed' },
  { value: 'licence', label: 'Licence reviewed and current' },
  { value: 'work_samples', label: 'Work samples reviewed' },
  { value: 'reference_contacted', label: 'Reference contacted' },
  { value: 'address', label: 'Address confirmed' },
];

const REASON_CODES = [
  { value: 'checks_passed', label: 'Checks passed' },
  { value: 'document_unreadable', label: 'Document unreadable' },
  { value: 'document_mismatch', label: 'Document does not match applicant' },
  { value: 'document_expired', label: 'Document expired' },
  { value: 'insufficient_evidence', label: 'Insufficient evidence' },
  { value: 'suspected_fraud', label: 'Suspected fraud' },
  { value: 'other', label: 'Other' },
];

const DECISIONS = [
  { value: 'approve', label: 'Approve' },
  { value: 'request_corrections', label: 'Ask for corrections' },
  { value: 'reject', label: 'Reject' },
];

const levelLabel = (v: string | null) => LEVELS.find((l) => l.value === v)?.label ?? humanize(v);

export function VerificationQueue() {
  const queue = useApi((signal) => api.get<Paginated<VerificationSubmission>>('/admin/verifications', { signal }), []);

  return (
    <div>
      <PageHeader title="Verification queue" subtitle="Oldest first. You see unassigned cases and the ones you have taken." actions={<LinkButton to="/admin" variant="secondary">Staff tools</LinkButton>} />
      <StaffAsync resource={queue}>
        {(p) =>
          p.data.length === 0 ? (
            <EmptyState title="Queue is empty">No submissions are waiting for review.</EmptyState>
          ) : (
            <ul className="space-y-3">
              {p.data.map((s) => (
                <li key={s.id}>
                  <Card as="article">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                      <div>
                        <h2 className="font-semibold">
                          <Link to={`/admin/verifications/${s.id}`} className="hover:underline">
                            {s.provider?.public_name}
                          </Link>
                        </h2>
                        <p className="text-sm text-muted">
                          Requested: {levelLabel(s.requested_level)} · submitted {formatDate(s.submitted_at)}
                        </p>
                      </div>
                      {s.assigned_to_me ? <Badge tone="info">Assigned to you</Badge> : s.is_assigned ? <Badge>Assigned</Badge> : <Badge tone="warning">Unassigned</Badge>}
                    </div>
                  </Card>
                </li>
              ))}
            </ul>
          )
        }
      </StaffAsync>
    </div>
  );
}

export function VerificationReview() {
  const { id } = useParams();
  const sub = useApi((signal) => api.get<VerificationSubmission>(`/admin/verifications/${id}`, { signal }), [id]);
  const assign = useAction(async () => sub.setData(await api.post<VerificationSubmission>(`/admin/verifications/${id}/assign`)));

  return (
    <StaffAsync resource={sub}>
      {(s) => {
        const open = s.status === 'submitted' || s.status === 'in_review';
        return (
          <div className="space-y-6">
            <PageHeader
              title={s.provider?.public_name ?? 'Submission'}
              subtitle={`Requested: ${levelLabel(s.requested_level)}`}
              actions={
                <>
                  {s.provider && (
                    <LinkButton to={`/providers/${s.provider.id}`} variant="ghost">
                      Public profile
                    </LinkButton>
                  )}
                  <LinkButton to="/admin/verifications" variant="secondary">
                    Back to queue
                  </LinkButton>
                </>
              }
            />
            <Card>
              <DefinitionList
                items={[
                  ['Status', <Badge>{humanize(s.status)}</Badge>],
                  ['Provider type', humanize(s.provider?.provider_type)],
                  ['Current provider status', humanize(s.provider?.current_status)],
                  ['Submitted', formatDateTime(s.submitted_at)],
                  ['Assignment', s.assigned_to_me ? 'You' : s.is_assigned ? 'Another verifier' : 'Unassigned'],
                ]}
              />
            </Card>

            {open && !s.assigned_to_me && (
              <Card>
                <p className="text-sm">{s.is_assigned ? 'This case is assigned to another verifier.' : 'Take this case to open the evidence and record a decision.'}</p>
                <ErrorAlert error={assign.error} />
                {!s.is_assigned && (
                  <Button className="mt-3" pending={assign.pending} onClick={() => assign.run()}>
                    Take this case
                  </Button>
                )}
              </Card>
            )}

            <Card>
              <h2 className="text-lg font-semibold">Evidence</h2>
              <p className="mt-1 text-sm text-muted">Opening a document is logged. Do not download evidence to personal devices.</p>
              {(s.documents ?? []).length === 0 ? (
                <p className="mt-3 text-sm text-muted">No documents.</p>
              ) : (
                <ul className="mt-3 divide-y divide-line">
                  {s.documents!.map((d) => (
                    <li key={d.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                      <div>
                        <p className="text-sm font-medium">{humanize(d.document_type)}</p>
                        <p className="text-sm text-muted">
                          {d.mime_type} · {Math.ceil(d.size_bytes / 1024)} KB · uploaded {formatDateTime(d.uploaded_at)}
                        </p>
                      </div>
                      {s.assigned_to_me && (
                        <a
                          href={`/api/v1/admin/verifications/${s.id}/documents/${d.id}`}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="inline-flex min-h-11 items-center justify-center rounded-lg border border-line px-4 text-sm font-semibold hover:bg-canvas"
                        >
                          Open document
                        </a>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </Card>

            {s.status === 'in_review' && s.assigned_to_me && <DecisionForm submission={s} onDecided={sub.setData} />}
            {!open && (
              <Alert tone="info" title={`Decision: ${humanize(s.status)}`}>
                {s.granted_level && <p>Granted level: {levelLabel(s.granted_level)}</p>}
                {s.reason_code && <p>Reason: {humanize(s.reason_code)}</p>}
                {s.checks_performed && <p>Checks: {s.checks_performed.map(humanize).join(', ')}</p>}
                {s.reviewer_notes && <p>Internal notes: {s.reviewer_notes}</p>}
                {s.expires_at && <p>Valid until {formatDate(s.expires_at)}</p>}
              </Alert>
            )}
          </div>
        );
      }}
    </StaffAsync>
  );
}

function DecisionForm({ submission, onDecided }: { submission: VerificationSubmission; onDecided: (s: VerificationSubmission) => void }) {
  const [form, setForm] = useState({
    decision: 'approve',
    granted_level: submission.requested_level,
    checks_performed: [] as string[],
    reason_code: 'checks_passed',
    reviewer_notes: '',
    provider_message: '',
    expires_at: '',
  });
  const decide = useAction(async () => {
    onDecided(
      await api.post<VerificationSubmission>(`/admin/verifications/${submission.id}/decision`, {
        ...form,
        granted_level: form.decision === 'approve' ? form.granted_level : null,
        reviewer_notes: form.reviewer_notes || null,
        provider_message: form.provider_message || null,
        expires_at: form.decision === 'approve' && form.expires_at ? form.expires_at : null,
      }),
    );
  });

  function toggleCheck(value: string, on: boolean) {
    setForm({ ...form, checks_performed: on ? [...form.checks_performed, value] : form.checks_performed.filter((c) => c !== value) });
  }

  function submit(e: FormEvent) {
    e.preventDefault();
    const verb = DECISIONS.find((d) => d.value === form.decision)?.label.toLowerCase();
    if (window.confirm(`Record decision: ${verb}? The provider will be notified.`)) decide.run();
  }

  return (
    <Card>
      <h2 className="text-lg font-semibold">Record decision</h2>
      <form onSubmit={submit} className="mt-4 space-y-4" noValidate>
        {decide.error && !Object.keys(decide.error.fieldErrors).length && <ErrorAlert error={decide.error} />}
        <Select
          label="Decision"
          options={DECISIONS}
          value={form.decision}
          onChange={(e) => setForm({ ...form, decision: e.target.value, reason_code: e.target.value === 'approve' ? 'checks_passed' : 'insufficient_evidence' })}
        />
        {form.decision === 'approve' && (
          <div className="grid gap-4 sm:grid-cols-2">
            <Select
              label="Level granted"
              hint="Grant only the level your checks support, even if a higher one was requested."
              options={LEVELS.map(({ value, label }) => ({ value, label }))}
              value={form.granted_level}
              onChange={(e) => setForm({ ...form, granted_level: e.target.value })}
              error={decide.error?.field('granted_level')}
            />
            <TextInput label="Valid until (optional)" type="date" hint="Defaults to two years." value={form.expires_at} onChange={(e) => setForm({ ...form, expires_at: e.target.value })} error={decide.error?.field('expires_at')} />
          </div>
        )}
        <fieldset>
          <legend className="text-sm font-medium">Checks you performed</legend>
          <div className="mt-1">
            {CHECKS.map((c) => (
              <Checkbox key={c.value} label={c.label} checked={form.checks_performed.includes(c.value)} onChange={(e) => toggleCheck(c.value, e.target.checked)} />
            ))}
          </div>
          {decide.error?.field('checks_performed') && <p className="text-sm font-medium text-danger-700">Record at least one check.</p>}
        </fieldset>
        <Select label="Reason" options={REASON_CODES} value={form.reason_code} onChange={(e) => setForm({ ...form, reason_code: e.target.value })} error={decide.error?.field('reason_code')} />
        <TextArea label="Message to provider (optional)" hint="Shown to the provider. Say what to fix if you ask for corrections." rows={3} maxLength={1000} value={form.provider_message} onChange={(e) => setForm({ ...form, provider_message: e.target.value })} />
        <TextArea label="Internal notes (optional)" hint="Staff only. Do not copy ID numbers here." rows={3} maxLength={3000} value={form.reviewer_notes} onChange={(e) => setForm({ ...form, reviewer_notes: e.target.value })} />
        <Button type="submit" pending={decide.pending} disabled={form.checks_performed.length === 0}>
          Record decision
        </Button>
      </form>
    </Card>
  );
}
