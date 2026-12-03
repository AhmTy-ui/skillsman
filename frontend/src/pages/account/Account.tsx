import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { Alert, AsyncContent, Badge, Button, Card, EmptyState, ErrorAlert, LinkButton, PageHeader, Select, TextInput } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDateTime } from '../../lib/format';
import type { AppNotification, Paginated, User } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

const LANGUAGES = [
  { value: 'en', label: 'English' },
  { value: 'ig', label: 'Igbo' },
  { value: 'pcm', label: 'Nigerian Pidgin' },
];

export function Account() {
  const { user, setUser, hasRole } = useAuth();
  const [params] = useSearchParams();
  if (!user) return null;

  return (
    <div className="space-y-6">
      <PageHeader title="Your account" subtitle={user.email ?? user.phone ?? undefined} />
      {params.get('welcome') && (
        <Alert tone="success" title="Welcome to Skillsman">
          Verify your email or phone below so providers and customers can trust your messages.
        </Alert>
      )}

      <ProfileForm user={user} onSaved={setUser} />
      <ContactVerification user={user} onVerified={setUser} />

      <Card>
        <h2 className="text-lg font-semibold">Offer your services</h2>
        {hasRole('provider') ? (
          <p className="mt-2 text-sm text-muted">
            You have a provider profile.{' '}
            <Link to="/provider" className="font-medium text-brand-700 underline">
              Open the provider dashboard
            </Link>
          </p>
        ) : (
          <div className="mt-2 space-y-3">
            <p className="text-sm text-muted">Are you an artisan or a service business? Create a provider profile to receive job requests in your area.</p>
            <LinkButton to="/provider/apply" variant="secondary">
              Become a provider
            </LinkButton>
          </div>
        )}
      </Card>

      {user.is_staff && (
        <Card>
          <h2 className="text-lg font-semibold">Two-step verification</h2>
          <p className="mt-2 text-sm text-muted">
            Staff tools need two-step verification.{' '}
            {user.mfa_enabled ? <Badge tone="success">Enabled</Badge> : <Badge tone="warning">Not set up</Badge>}
          </p>
          <LinkButton to="/admin/mfa" variant="secondary" className="mt-3">
            {user.mfa_enabled ? 'Verify this session' : 'Set up two-step verification'}
          </LinkButton>
        </Card>
      )}

      <SessionSecurity />
    </div>
  );
}

function ProfileForm({ user, onSaved }: { user: User; onSaved: (u: User) => void }) {
  const [form, setForm] = useState({ name: user.name, display_name: user.display_name, preferred_language: user.preferred_language ?? 'en' });
  const [saved, setSaved] = useState(false);
  const save = useAction(async () => {
    onSaved(await api.patch<User>('/me', form));
    setSaved(true);
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    setSaved(false);
    save.run();
  }

  return (
    <Card>
      <h2 className="text-lg font-semibold">Profile</h2>
      <form onSubmit={submit} className="mt-4 grid gap-4 sm:grid-cols-2" noValidate>
        <TextInput label="Full name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} error={save.error?.field('name')} autoComplete="name" />
        <TextInput
          label="Display name"
          hint="Shown to providers and customers you work with."
          value={form.display_name}
          onChange={(e) => setForm({ ...form, display_name: e.target.value })}
          error={save.error?.field('display_name')}
        />
        <Select
          label="Preferred language"
          options={LANGUAGES}
          value={form.preferred_language}
          onChange={(e) => setForm({ ...form, preferred_language: e.target.value as User['preferred_language'] & string })}
        />
        <div className="flex items-end gap-3 sm:col-span-2">
          <Button type="submit" pending={save.pending}>
            Save changes
          </Button>
          {saved && <span role="status" className="text-sm text-success-800">Saved.</span>}
        </div>
        {save.error && !Object.keys(save.error.fieldErrors).length && (
          <div className="sm:col-span-2">
            <ErrorAlert error={save.error} />
          </div>
        )}
      </form>
    </Card>
  );
}

function ContactVerification({ user, onVerified }: { user: User; onVerified: (u: User) => void }) {
  const channels = [
    { channel: 'email' as const, value: user.email, verified: user.email_verified, label: 'Email' },
    { channel: 'phone' as const, value: user.phone, verified: user.phone_verified, label: 'Phone' },
  ].filter((c) => c.value);

  return (
    <Card>
      <h2 className="text-lg font-semibold">Contact verification</h2>
      <p className="mt-1 text-sm text-muted">Confirming your contact details is not identity verification; it shows that you can receive messages there.</p>
      <ul className="mt-4 divide-y divide-line">
        {channels.map((c) => (
          <li key={c.channel} className="py-3">
            <VerifyChannel {...c} onVerified={onVerified} />
          </li>
        ))}
      </ul>
    </Card>
  );
}

function VerifyChannel({ channel, value, verified, label, onVerified }: { channel: 'email' | 'phone'; value: string | null; verified: boolean; label: string; onVerified: (u: User) => void }) {
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const send = useAction(async () => {
    await api.post('/contact-verification/send', { channel });
    setSent(true);
  });
  const confirm = useAction(async () => {
    onVerified(await api.post<User>('/contact-verification/confirm', { channel, code }));
    setSent(false);
    setCode('');
  });

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm">
          <span className="font-medium">{label}:</span> {value}
        </p>
        {verified ? (
          <Badge tone="success">Verified</Badge>
        ) : (
          <Button variant="secondary" pending={send.pending} onClick={() => send.run()}>
            {sent ? 'Send a new code' : 'Send code'}
          </Button>
        )}
      </div>
      <ErrorAlert error={send.error} />
      {sent && !verified && (
        <form
          className="flex flex-col gap-3 sm:flex-row sm:items-end"
          onSubmit={(e) => {
            e.preventDefault();
            confirm.run();
          }}
        >
          <div className="sm:w-48">
            <TextInput
              label="6-digit code"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
              error={confirm.error?.field('code') ?? (confirm.error && !Object.keys(confirm.error.fieldErrors).length ? confirm.error.message : undefined)}
            />
          </div>
          <Button type="submit" pending={confirm.pending} disabled={code.length !== 6}>
            Confirm
          </Button>
        </form>
      )}
    </div>
  );
}

function SessionSecurity() {
  const [revoked, setRevoked] = useState<number | null>(null);
  const revoke = useAction(async () => {
    const res = await api.post<{ revoked: number }>('/me/sessions/revoke-others');
    setRevoked(res.revoked);
  });

  return (
    <Card>
      <h2 className="text-lg font-semibold">Security</h2>
      <p className="mt-1 text-sm text-muted">If you signed in on a shared phone or think someone else has your password, sign out everywhere else and change your password.</p>
      <div className="mt-3 flex flex-wrap gap-3">
        <Button
          variant="secondary"
          pending={revoke.pending}
          onClick={() => {
            if (window.confirm('Sign out of Skillsman on every other device?')) revoke.run();
          }}
        >
          Sign out other devices
        </Button>
        <LinkButton to="/password/forgot" variant="ghost">
          Change password
        </LinkButton>
      </div>
      {revoked !== null && (
        <p role="status" className="mt-3 text-sm text-success-800">
          Signed out of {revoked} other {revoked === 1 ? 'session' : 'sessions'}.
        </p>
      )}
      <div className="mt-3">
        <ErrorAlert error={revoke.error} />
      </div>
    </Card>
  );
}

export function Notifications() {
  const navigate = useNavigate();
  const [page, setPage] = useState(1);
  const list = useApi((signal) => api.get<Paginated<AppNotification>>('/notifications', { query: { page }, signal }), [page]);
  const markAll = useAction(async () => {
    await api.post('/notifications/read-all');
    list.reload();
  });

  return (
    <div>
      <PageHeader
        title="Updates"
        actions={
          (list.data?.meta?.unread ?? 0) > 0 && (
            <Button variant="secondary" pending={markAll.pending} onClick={() => markAll.run()}>
              Mark all as read
            </Button>
          )
        }
      />
      <AsyncContent resource={list}>
        {(p) =>
          p.data.length === 0 ? (
            <EmptyState title="No updates yet">We will let you know here when providers respond, quotes arrive or a booking changes.</EmptyState>
          ) : (
            <>
              <ul className="divide-y divide-line rounded-xl border border-line bg-surface">
                {p.data.map((n) => (
                  <li key={n.id}>
                    <button
                      type="button"
                      disabled={!safePath(n.path)}
                      onClick={() => {
                        const path = safePath(n.path);
                        if (path) navigate(path);
                      }}
                      className="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-canvas disabled:cursor-default disabled:hover:bg-transparent"
                    >
                      <span aria-hidden className={`mt-1.5 size-2 shrink-0 rounded-full ${n.read ? 'bg-transparent' : 'bg-brand-700'}`} />
                      <span className="flex-1">
                        <span className={`block text-sm ${n.read ? 'text-ink' : 'font-semibold text-ink'}`}>
                          {!n.read && <span className="sr-only">Unread: </span>}
                          {n.message ?? 'Update'}
                        </span>
                        <span className="block text-xs text-muted">{formatDateTime(n.created_at)}</span>
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
              <Pager page={p.meta?.current_page ?? page} last={p.meta?.last_page ?? 1} onPage={setPage} />
            </>
          )
        }
      </AsyncContent>
    </div>
  );
}

/** Notification links come from the server, but only ever follow in-app relative paths. */
function safePath(path: string | null): string | null {
  return path && path.startsWith('/') && !path.startsWith('//') ? path : null;
}

export function Pager({ page, last, onPage }: { page: number; last: number; onPage: (p: number) => void }) {
  if (last <= 1) return null;
  return (
    <nav aria-label="Pagination" className="mt-4 flex items-center justify-between gap-3">
      <Button variant="secondary" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        Previous
      </Button>
      <span className="text-sm text-muted">
        Page {page} of {last}
      </span>
      <Button variant="secondary" disabled={page >= last} onClick={() => onPage(page + 1)}>
        Next
      </Button>
    </nav>
  );
}
