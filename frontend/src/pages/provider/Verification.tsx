import { useRef, useState, type FormEvent } from 'react';
import { Alert, AsyncContent, Badge, Button, Card, EmptyState, ErrorAlert, LinkButton, PageHeader, Select } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDate, formatDateTime, humanize } from '../../lib/format';
import type { VerificationSubmission } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

export const LEVELS = [
  { value: 'identity_checked', label: 'Identity checked', needs: 'A clear photo or scan of a government ID (NIN slip, voter’s card, driver’s licence or passport).' },
  { value: 'skills_evidence_checked', label: 'Skills evidence reviewed', needs: 'Government ID, plus photos of past work, a trade certificate or a reference letter.' },
  { value: 'licensed_where_required', label: 'Licence checked', needs: 'Government ID, skills evidence and the licence or certificate your trade requires (for example, gas or electrical).' },
];

const DOCUMENT_TYPES = [
  { value: 'government_id', label: 'Government ID' },
  { value: 'trade_certificate', label: 'Trade certificate' },
  { value: 'licence', label: 'Licence' },
  { value: 'work_photo', label: 'Photo of past work' },
  { value: 'reference_letter', label: 'Reference letter' },
  { value: 'other', label: 'Other' },
];

const MAX_BYTES = 5 * 1024 * 1024;
const OPEN = ['draft', 'corrections_requested', 'submitted', 'in_review'];

function statusTone(status: string) {
  if (status === 'approved') return 'success' as const;
  if (status === 'rejected') return 'danger' as const;
  if (status === 'corrections_requested') return 'warning' as const;
  return 'info' as const;
}

export function ProviderVerification() {
  const list = useApi((signal) => api.get<{ data: VerificationSubmission[] }>('/providers/me/verification-submissions', { signal }), []);

  return (
    <div className="space-y-6">
      <PageHeader
        title="Verification"
        subtitle="Skillsman staff check the evidence you upload. Your badge will say exactly what was checked — it is not a guarantee, and you should never describe it as one."
        actions={<LinkButton to="/provider" variant="secondary">Back to dashboard</LinkButton>}
      />
      <Alert tone="info">Your documents are stored privately. Only the Skillsman verifier assigned to your case can open them, and every view is logged.</Alert>
      <AsyncContent resource={list}>
        {({ data }) => {
          const current = data.find((s) => OPEN.includes(s.status));
          const past = data.filter((s) => s !== current);
          return (
            <>
              {current ? <CurrentSubmission submission={current} onChange={list.reload} /> : <StartSubmission onCreated={list.reload} hasHistory={past.length > 0} />}
              {past.length > 0 && (
                <section aria-labelledby="history-h">
                  <h2 id="history-h" className="mb-3 text-xl font-bold">
                    Past submissions
                  </h2>
                  <ul className="space-y-3">
                    {past.map((s) => (
                      <li key={s.id}>
                        <Card as="article">
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-medium">{LEVELS.find((l) => l.value === s.requested_level)?.label ?? humanize(s.requested_level)}</p>
                            <Badge tone={statusTone(s.status)}>{humanize(s.status)}</Badge>
                          </div>
                          <p className="mt-1 text-sm text-muted">
                            Submitted {formatDate(s.submitted_at)} · reviewed {formatDate(s.reviewed_at)}
                            {s.expires_at && ` · valid until ${formatDate(s.expires_at)}`}
                          </p>
                          {s.provider_message && <p className="mt-2 text-sm">Message from Skillsman: {s.provider_message}</p>}
                        </Card>
                      </li>
                    ))}
                  </ul>
                </section>
              )}
            </>
          );
        }}
      </AsyncContent>
    </div>
  );
}

function StartSubmission({ onCreated, hasHistory }: { onCreated: () => void; hasHistory: boolean }) {
  const [level, setLevel] = useState('identity_checked');
  const create = useAction(async () => {
    await api.post('/providers/me/verification-submissions', { requested_level: level });
    onCreated();
  });
  const chosen = LEVELS.find((l) => l.value === level)!;

  return (
    <Card>
      <h2 className="text-lg font-semibold">{hasHistory ? 'Start a new verification' : 'Get verified'}</h2>
      <p className="mt-1 text-sm text-muted">Verified providers are easier for customers to choose. Start with the level that matches the evidence you have.</p>
      <form
        className="mt-4 space-y-4"
        onSubmit={(e) => {
          e.preventDefault();
          create.run();
        }}
      >
        <Select label="Level to request" options={LEVELS.map(({ value, label }) => ({ value, label }))} value={level} onChange={(e) => setLevel(e.target.value)} hint={`You will need: ${chosen.needs}`} />
        <ErrorAlert error={create.error} />
        <Button type="submit" pending={create.pending}>
          Start
        </Button>
      </form>
    </Card>
  );
}

function CurrentSubmission({ submission: s, onChange }: { submission: VerificationSubmission; onChange: () => void }) {
  const editable = s.status === 'draft' || s.status === 'corrections_requested';
  const level = LEVELS.find((l) => l.value === s.requested_level);
  const submit = useAction(async () => {
    await api.post(`/verification-submissions/${s.id}/submit`);
    onChange();
  });
  const remove = useAction(async (docId: string) => {
    await api.delete(`/verification-submissions/${s.id}/documents/${docId}`);
    onChange();
  });
  const docs = s.documents ?? [];

  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">{level?.label ?? humanize(s.requested_level)}</h2>
        <Badge tone={statusTone(s.status)}>{humanize(s.status)}</Badge>
      </div>
      {level && <p className="mt-1 text-sm text-muted">Needed: {level.needs}</p>}

      {s.status === 'corrections_requested' && (
        <div className="mt-4">
          <Alert tone="warning" title="Skillsman asked for changes">
            {s.provider_message ?? 'Check your documents and upload any missing or clearer copies, then submit again.'}
          </Alert>
        </div>
      )}
      {(s.status === 'submitted' || s.status === 'in_review') && (
        <div className="mt-4">
          <Alert tone="info" title="Waiting for review">
            Sent on {formatDateTime(s.submitted_at)}. We will notify you when a verifier has made a decision.
          </Alert>
        </div>
      )}

      <h3 className="mt-6 font-semibold">Documents ({docs.length}/10)</h3>
      <ErrorAlert error={remove.error} />
      {docs.length === 0 ? (
        <EmptyState title="No documents uploaded">Upload at least one document to submit.</EmptyState>
      ) : (
        <ul className="mt-2 divide-y divide-line">
          {docs.map((d) => (
            <li key={d.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p className="text-sm font-medium">{DOCUMENT_TYPES.find((t) => t.value === d.document_type)?.label ?? humanize(d.document_type)}</p>
                <p className="text-sm text-muted">
                  {d.original_filename} · {Math.ceil(d.size_bytes / 1024)} KB
                </p>
              </div>
              {editable && (
                <Button variant="danger" pending={remove.pending} onClick={() => remove.run(d.id)}>
                  Remove
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}

      {editable && (
        <>
          {docs.length < 10 && <UploadForm submissionId={s.id} onUploaded={onChange} />}
          <div className="mt-6 border-t border-line pt-4">
            <ErrorAlert error={submit.error} />
            <Button className="mt-2" pending={submit.pending} disabled={docs.length === 0} onClick={() => submit.run()}>
              Send for review
            </Button>
            <p className="mt-2 text-sm text-muted">After sending, you cannot change the documents unless the verifier asks for corrections.</p>
          </div>
        </>
      )}
    </Card>
  );
}

function UploadForm({ submissionId, onUploaded }: { submissionId: string; onUploaded: () => void }) {
  const [type, setType] = useState('government_id');
  const [file, setFile] = useState<File | null>(null);
  const [localError, setLocalError] = useState<string | null>(null);
  const input = useRef<HTMLInputElement>(null);
  const upload = useAction(async () => {
    const body = new FormData();
    body.set('document_type', type);
    body.set('file', file!);
    await api.post(`/verification-submissions/${submissionId}/documents`, body);
    setFile(null);
    if (input.current) input.current.value = '';
    onUploaded();
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    if (!file) return setLocalError('Choose a file to upload.');
    // Mirrors the server limits for faster feedback; the server re-checks the file content.
    if (file.size > MAX_BYTES) return setLocalError('Files must be 5 MB or smaller.');
    if (!/\.(pdf|jpe?g|png)$/i.test(file.name)) return setLocalError('Upload a PDF, JPG or PNG file.');
    setLocalError(null);
    upload.run();
  }

  return (
    <form onSubmit={submit} className="mt-4 grid gap-4 rounded-lg border border-line p-4 sm:grid-cols-2 sm:items-end" noValidate>
      <Select label="Document type" options={DOCUMENT_TYPES} value={type} onChange={(e) => setType(e.target.value)} error={upload.error?.field('document_type')} />
      <div className="space-y-1.5">
        <label htmlFor="evidence-file" className="block text-sm font-medium">
          File (PDF, JPG or PNG, up to 5 MB)
        </label>
        <input
          id="evidence-file"
          ref={input}
          type="file"
          accept="application/pdf,image/jpeg,image/png"
          onChange={(e) => setFile(e.target.files?.[0] ?? null)}
          className="block w-full text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-surface file:px-4 file:font-semibold"
        />
      </div>
      {(localError || upload.error) && (
        <p role="alert" className="text-sm font-medium text-danger-700 sm:col-span-2">
          {localError ?? upload.error?.field('file') ?? upload.error?.message}
        </p>
      )}
      <div className="sm:col-span-2">
        <Button type="submit" variant="secondary" pending={upload.pending}>
          Upload document
        </Button>
      </div>
    </form>
  );
}
