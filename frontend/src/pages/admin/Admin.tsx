import { useState, type FormEvent, type ReactNode } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { safeNext } from '../../auth/guards';
import { Alert, Badge, Button, Card, DefinitionList, ErrorAlert, LinkButton, Loading, PageHeader, TextInput } from '../../components/ui';
import { api, type ApiError } from '../../lib/api';
import { BOOKING_STATUS_LABELS, formatDateTime, formatKobo, humanize } from '../../lib/format';
import type { Booking, Paginated, SupportCase, VerificationSubmission } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

const MFA_CODES = ['mfa_required', 'mfa_setup_required'];

/** Like AsyncContent, but turns the API's MFA refusals into a prompt to verify this session. */
export function StaffAsync<T>({ resource, children }: { resource: { data: T | null; error: ApiError | null; loading: boolean; reload: () => void }; children: (data: T) => ReactNode }) {
  if (resource.error && MFA_CODES.includes(resource.error.code)) return <MfaPrompt error={resource.error} />;
  if (resource.error) return <ErrorAlert error={resource.error} onRetry={resource.reload} />;
  if (resource.loading && resource.data === null) return <Loading />;
  if (resource.data === null) return null;
  return <>{children(resource.data)}</>;
}

function MfaPrompt({ error }: { error: ApiError }) {
  const next = window.location.pathname + window.location.search;
  return (
    <Alert tone="warning" title={error.code === 'mfa_setup_required' ? 'Set up two-step verification' : 'Verify it’s you'}>
      <p>{error.message}</p>
      <LinkButton to={`/admin/mfa?next=${encodeURIComponent(next)}`} className="mt-3">
        {error.code === 'mfa_setup_required' ? 'Set up now' : 'Enter code'}
      </LinkButton>
    </Alert>
  );
}

export function AdminOverview() {
  const { hasRole } = useAuth();
  const canVerify = hasRole('verifier', 'admin');
  const canSupport = hasRole('support', 'admin');

  const counts = useApi(
    async (signal) => {
      const [verifications, disputes, reports] = await Promise.all([
        canVerify ? api.get<Paginated<VerificationSubmission>>('/admin/verifications', { signal }) : null,
        canSupport ? api.get<Paginated<SupportCase>>('/admin/disputes', { query: { status: 'open' }, signal }) : null,
        canSupport ? api.get<Paginated<SupportCase>>('/admin/reports', { query: { status: 'open' }, signal }) : null,
      ]);
      const n = (p: Paginated<unknown> | null) => (p ? (p.meta?.total ?? p.data.length) : null);
      return { verifications: n(verifications), disputes: n(disputes), reports: n(reports) };
    },
    [canVerify, canSupport],
  );

  return (
    <div>
      <PageHeader title="Staff tools" subtitle="Every action and every view of private evidence is recorded in the audit log." />
      <StaffAsync resource={counts}>
        {(c) => (
          <div className="grid gap-4 md:grid-cols-3">
            {c.verifications !== null && <QueueCard title="Verification queue" count={c.verifications} label="submissions waiting" to="/admin/verifications" />}
            {c.disputes !== null && <QueueCard title="Booking disputes" count={c.disputes} label="open disputes" to="/admin/cases?type=disputes" />}
            {c.reports !== null && <QueueCard title="Reports" count={c.reports} label="open reports" to="/admin/cases?type=reports" />}
            {hasRole('admin') && (
              <Card>
                <h2 className="text-lg font-semibold">Accounts</h2>
                <p className="mt-2 text-sm text-muted">Suspend, reinstate and manage staff roles.</p>
                <LinkButton to="/admin/accounts" variant="secondary" className="mt-4">
                  Manage accounts
                </LinkButton>
              </Card>
            )}
          </div>
        )}
      </StaffAsync>
    </div>
  );
}

function QueueCard({ title, count, label, to }: { title: string; count: number; label: string; to: string }) {
  return (
    <Card>
      <h2 className="text-lg font-semibold">{title}</h2>
      <p className="mt-2 text-3xl font-bold">{count}</p>
      <p className="text-sm text-muted">{label}</p>
      <LinkButton to={to} className="mt-4">
        Open
      </LinkButton>
    </Card>
  );
}

export function MfaPage() {
  const { user, refresh } = useAuth();
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const next = safeNext(params.get('next'), '/admin');
  if (!user) return null;

  return (
    <div className="mx-auto max-w-lg">
      <PageHeader title="Two-step verification" />
      {user.mfa_enabled ? <Challenge onDone={() => navigate(next, { replace: true })} /> : <Enrol onDone={async () => { await refresh(); navigate(next, { replace: true }); }} />}
    </div>
  );
}

function Challenge({ onDone }: { onDone: () => void }) {
  const [useRecovery, setUseRecovery] = useState(false);
  const [code, setCode] = useState('');
  const verify = useAction(async () => {
    await api.post('/mfa/challenge', useRecovery ? { recovery_code: code } : { code });
    onDone();
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    verify.run();
  }

  return (
    <Card>
      <form onSubmit={submit} className="space-y-4" noValidate>
        <p className="text-sm text-muted">{useRecovery ? 'Enter one of your recovery codes. Each code works once.' : 'Enter the 6-digit code from your authenticator app.'}</p>
        <TextInput
          label={useRecovery ? 'Recovery code' : 'Authentication code'}
          inputMode={useRecovery ? 'text' : 'numeric'}
          autoComplete="one-time-code"
          autoFocus
          value={code}
          onChange={(e) => setCode(useRecovery ? e.target.value : e.target.value.replace(/\D/g, '').slice(0, 6))}
          error={verify.error?.field('code') ?? verify.error?.field('recovery_code') ?? verify.error?.message}
        />
        <Button type="submit" className="w-full" pending={verify.pending} disabled={useRecovery ? code.length < 5 : code.length !== 6}>
          Verify
        </Button>
        <button
          type="button"
          className="text-sm font-medium text-brand-700 underline"
          onClick={() => {
            setUseRecovery(!useRecovery);
            setCode('');
          }}
        >
          {useRecovery ? 'Use authenticator app instead' : 'Lost your device? Use a recovery code'}
        </button>
      </form>
    </Card>
  );
}

function Enrol({ onDone }: { onDone: () => void }) {
  const [setup, setSetup] = useState<{ secret: string; otpauth_uri: string } | null>(null);
  const [code, setCode] = useState('');
  const [recovery, setRecovery] = useState<string[] | null>(null);
  const start = useAction(async () => setSetup(await api.post('/mfa/setup')));
  const confirm = useAction(async () => {
    const res = await api.post<{ recovery_codes: string[] }>('/mfa/confirm', { code });
    setRecovery(res.recovery_codes);
  });

  if (recovery) {
    return (
      <Card className="space-y-4">
        <Alert tone="warning" title="Save your recovery codes now">
          They will not be shown again. Store them somewhere safe and offline; each code can be used once if you lose your device.
        </Alert>
        <ul className="grid grid-cols-2 gap-2 font-mono text-sm">
          {recovery.map((c) => (
            <li key={c} className="rounded border border-line bg-canvas px-2 py-1">
              {c}
            </li>
          ))}
        </ul>
        <Button onClick={onDone} className="w-full">
          I have saved my codes
        </Button>
      </Card>
    );
  }

  if (!setup) {
    return (
      <Card className="space-y-4">
        <p className="text-sm">Staff accounts must use an authenticator app (such as Google Authenticator, Microsoft Authenticator or 1Password) to sign in to staff tools.</p>
        <ErrorAlert error={start.error} />
        <Button pending={start.pending} onClick={() => start.run()}>
          Start setup
        </Button>
      </Card>
    );
  }

  return (
    <Card>
      <form
        className="space-y-4"
        onSubmit={(e) => {
          e.preventDefault();
          confirm.run();
        }}
      >
        <ol className="list-decimal space-y-2 pl-5 text-sm">
          <li>
            In your authenticator app, choose <strong>add account</strong> and <strong>enter a setup key</strong>.
          </li>
          <li>
            Enter this key: <code className="break-all rounded bg-canvas px-1.5 py-0.5 font-mono">{setup.secret}</code>
          </li>
          <li>Type the 6-digit code the app shows.</li>
        </ol>
        <p className="text-sm">
          On this phone?{' '}
          <a href={setup.otpauth_uri} className="font-medium text-brand-700 underline">
            Open in authenticator app
          </a>
        </p>
        <TextInput
          label="Authentication code"
          inputMode="numeric"
          autoComplete="one-time-code"
          value={code}
          onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
          error={confirm.error?.field('code') ?? confirm.error?.message}
        />
        <Button type="submit" pending={confirm.pending} disabled={code.length !== 6}>
          Turn on two-step verification
        </Button>
      </form>
    </Card>
  );
}

/** Read-only staff view of a booking for case handling. Opening it is audited server-side. */
export function StaffBooking() {
  const { id } = useParams();
  const booking = useApi((signal) => api.get<Booking>(`/admin/bookings/${id}`, { signal }), [id]);

  return (
    <StaffAsync resource={booking}>
      {(b) => (
        <div className="space-y-6">
          <PageHeader
            title={b.job?.title ?? 'Booking'}
            subtitle={<span>Staff view · this access has been recorded</span>}
            actions={<LinkButton to="/admin/cases" variant="secondary">Back to cases</LinkButton>}
          />
          <Card>
            <DefinitionList
              items={[
                ['Status', <Badge>{BOOKING_STATUS_LABELS[b.status] ?? humanize(b.status)}</Badge>],
                ['Provider', b.provider ? <Link to={`/providers/${b.provider.id}`} className="underline">{b.provider.public_name}</Link> : '—'],
                ['Customer', b.customer?.display_name ?? '—'],
                ['Agreed total', formatKobo(b.accepted_total_kobo)],
                ['Current total', formatKobo(b.current_total_kobo ?? b.accepted_total_kobo)],
                ['Scheduled for', formatDateTime(b.scheduled_for)],
                ['Job', <span className="whitespace-pre-line">{b.job?.description}</span>],
                ['Location', `${b.job?.lga ?? ''}${b.job?.area_text ? ` — ${b.job.area_text}` : ''}`],
              ]}
            />
          </Card>

          {(b.change_requests ?? []).length > 0 && (
            <Card>
              <h2 className="text-lg font-semibold">Change requests</h2>
              <ul className="mt-3 divide-y divide-line text-sm">
                {b.change_requests!.map((c) => (
                  <li key={c.id} className="py-2">
                    <p>
                      {c.description} · +{formatKobo(c.additional_amount_kobo)} · <strong>{humanize(c.status)}</strong>
                    </p>
                    <p className="text-muted">{formatDateTime(c.created_at)}</p>
                  </li>
                ))}
              </ul>
            </Card>
          )}

          <Card>
            <h2 className="text-lg font-semibold">History</h2>
            <ol className="mt-3 space-y-2 text-sm">
              {(b.events ?? []).map((e, i) => (
                <li key={i} className="border-l-2 border-line pl-3">
                  <p className="font-medium">
                    {humanize(e.type)}
                    {e.to_status && ` → ${humanize(e.to_status)}`}
                  </p>
                  {Object.keys(e.details ?? {}).length > 0 && (
                    <p className="text-muted">
                      {Object.entries(e.details)
                        .map(([k, v]) => `${humanize(k)}: ${v}`)
                        .join(' · ')}
                    </p>
                  )}
                  <p className="text-xs text-muted">{formatDateTime(e.created_at)}</p>
                </li>
              ))}
            </ol>
          </Card>
        </div>
      )}
    </StaffAsync>
  );
}
