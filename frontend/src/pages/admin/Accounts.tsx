import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Alert, Badge, Button, Card, ErrorAlert, LinkButton, PageHeader, Select, TextArea, TextInput } from '../../components/ui';
import { api } from '../../lib/api';
import { humanize } from '../../lib/format';
import type { RoleName } from '../../lib/types';
import { useAction } from '../../lib/useApi';

type Action = 'suspend' | 'reinstate' | 'grant' | 'revoke';

const ACTIONS: { value: Action; label: string }[] = [
  { value: 'suspend', label: 'Suspend account' },
  { value: 'reinstate', label: 'Reinstate account' },
  { value: 'grant', label: 'Grant a role' },
  { value: 'revoke', label: 'Revoke a role' },
];

const ROLES: { value: Exclude<RoleName, 'customer'>; label: string }[] = [
  { value: 'provider', label: 'Provider' },
  { value: 'support', label: 'Support' },
  { value: 'verifier', label: 'Verifier' },
  { value: 'admin', label: 'Admin' },
];

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/**
 * Admin account controls. There is deliberately no user directory: admins act on an account
 * reached from a case or support ticket, and every action needs a written reason.
 */
export function AccountsAdmin() {
  const [params] = useSearchParams();
  const [form, setForm] = useState({ user_id: params.get('user') ?? '', action: 'suspend' as Action, role: 'support', reason: '' });
  const [result, setResult] = useState<{ id: string; status: string; roles: RoleName[] } | null>(null);
  const [idError, setIdError] = useState<string | null>(null);

  const run = useAction(async () => {
    const base = `/admin/users/${form.user_id.trim()}`;
    const body = { reason: form.reason };
    const res =
      form.action === 'suspend'
        ? await api.post<typeof result>(`${base}/suspend`, body)
        : form.action === 'reinstate'
          ? await api.post<typeof result>(`${base}/reinstate`, body)
          : form.action === 'grant'
            ? await api.post<typeof result>(`${base}/roles`, { ...body, role: form.role })
            : await api.delete<typeof result>(`${base}/roles/${form.role}`, { body });
    setResult(res);
    setForm((f) => ({ ...f, reason: '' }));
  });

  function submit(e: FormEvent) {
    e.preventDefault();
    if (!UUID.test(form.user_id.trim())) return setIdError('Enter the account ID shown on the case.');
    setIdError(null);
    const label = ACTIONS.find((a) => a.value === form.action)!.label.toLowerCase();
    const role = form.action === 'grant' || form.action === 'revoke' ? ` (${form.role})` : '';
    if (window.confirm(`Confirm: ${label}${role}? This is recorded in the audit log.`)) run.run();
  }

  const needsRole = form.action === 'grant' || form.action === 'revoke';

  return (
    <div className="mx-auto max-w-2xl space-y-6">
      <PageHeader title="Account controls" subtitle="Suspending an account signs the person out everywhere and hides any provider profile." actions={<LinkButton to="/admin" variant="secondary">Staff tools</LinkButton>} />
      {form.action === 'grant' && (form.role === 'admin' || form.role === 'verifier' || form.role === 'support') && (
        <Alert tone="warning">Staff roles give access to private data. The person must set up two-step verification before they can use staff tools.</Alert>
      )}
      <Card>
        <form onSubmit={submit} className="space-y-4" noValidate>
          {run.error && !Object.keys(run.error.fieldErrors).length && <ErrorAlert error={run.error} />}
          <TextInput label="Account ID" value={form.user_id} onChange={(e) => setForm({ ...form, user_id: e.target.value })} error={idError ?? undefined} autoComplete="off" spellCheck={false} />
          <Select label="Action" options={ACTIONS} value={form.action} onChange={(e) => setForm({ ...form, action: e.target.value as Action })} />
          {needsRole && <Select label="Role" options={ROLES} value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })} error={run.error?.field('role')} />}
          <TextArea
            label="Reason"
            hint="At least 10 characters. Reference the case or ticket."
            rows={3}
            maxLength={500}
            value={form.reason}
            onChange={(e) => setForm({ ...form, reason: e.target.value })}
            error={run.error?.field('reason')}
            required
          />
          <Button type="submit" variant={form.action === 'suspend' || form.action === 'revoke' ? 'danger' : 'primary'} pending={run.pending}>
            {ACTIONS.find((a) => a.value === form.action)!.label}
          </Button>
        </form>
      </Card>
      {result && (
        <Alert tone="success" title="Done">
          <p>
            Account status: <Badge>{humanize(result.status)}</Badge>
          </p>
          <p className="mt-1">Roles: {result.roles.map(humanize).join(', ') || 'none'}</p>
        </Alert>
      )}
    </div>
  );
}
