import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { safeNext } from '../../auth/guards';
import { Alert, Button, Card, Checkbox, ErrorAlert, TextInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';

function AuthShell({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="mx-auto max-w-md">
      <h1 className="mb-6 text-2xl font-bold">{title}</h1>
      <Card>{children}</Card>
    </div>
  );
}

/** Field errors render inline; anything else becomes a banner. */
function bannerError(error: ApiError | null): ApiError | null {
  return error && Object.keys(error.fieldErrors).length === 0 ? error : null;
}

export function Login() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [form, setForm] = useState({ login: '', password: '', remember: false });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setError(null);
    try {
      const { mfaRequired } = await login(form.login, form.password, form.remember);
      navigate(mfaRequired ? `/admin/mfa?next=${encodeURIComponent(safeNext(params.get('next'), '/admin'))}` : safeNext(params.get('next')), { replace: true });
    } catch (err) {
      setError(err as ApiError);
      setForm((f) => ({ ...f, password: '' }));
    } finally {
      setPending(false);
    }
  }

  return (
    <AuthShell title="Sign in">
      <form onSubmit={submit} className="space-y-4" noValidate>
        <ErrorAlert error={bannerError(error)} />
        <TextInput label="Email or phone number" autoComplete="username" required value={form.login} onChange={(e) => setForm({ ...form, login: e.target.value })} error={error?.field('login')} hint="Phone numbers in international format, e.g. +2348012345678" />
        <TextInput label="Password" type="password" autoComplete="current-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} error={error?.field('password')} />
        <Checkbox label="Keep me signed in on this device" checked={form.remember} onChange={(e) => setForm({ ...form, remember: e.target.checked })} />
        <Button type="submit" pending={pending} className="w-full">
          Sign in
        </Button>
        <div className="flex justify-between text-sm">
          <Link to="/password/forgot" className="font-medium text-brand-700 underline">
            Forgot password?
          </Link>
          <Link to="/register" className="font-medium text-brand-700 underline">
            Create an account
          </Link>
        </div>
      </form>
    </AuthShell>
  );
}

export function Register() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', accept_terms: false });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setError(null);
    try {
      await api.post('/register', {
        name: form.name,
        email: form.email.trim() || null,
        phone: form.phone.trim() || null,
        password: form.password,
        accept_terms: form.accept_terms,
      });
      // Registration never reveals whether the contact already exists; sign in to continue.
      try {
        await login(form.email.trim() || form.phone.trim(), form.password, false);
        navigate('/account?welcome=1', { replace: true });
      } catch {
        navigate('/login', { replace: true });
      }
    } catch (err) {
      setError(err as ApiError);
    } finally {
      setPending(false);
    }
  }

  return (
    <AuthShell title="Create your account">
      <form onSubmit={submit} className="space-y-4" noValidate>
        <ErrorAlert error={bannerError(error)} />
        <TextInput label="Full name" autoComplete="name" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} error={error?.field('name')} />
        <TextInput label="Email" type="email" autoComplete="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} error={error?.field('email')} hint="Give an email, a phone number, or both." />
        <TextInput label="Phone number" type="tel" autoComplete="tel" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} error={error?.field('phone')} placeholder="+2348012345678" hint="We use this to send booking updates and verification codes." />
        <TextInput label="Password" type="password" autoComplete="new-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} error={error?.field('password')} hint="At least 10 characters, with letters and numbers." />
        <Checkbox
          label={
            <>
              I agree to the Skillsman{' '}
              <Link to="/help#terms" className="underline">
                terms and privacy notice
              </Link>
              .
            </>
          }
          checked={form.accept_terms}
          onChange={(e) => setForm({ ...form, accept_terms: e.target.checked })}
        />
        {error?.field('accept_terms') && <p className="text-sm font-medium text-danger-700">You need to accept the terms to create an account.</p>}
        <Button type="submit" pending={pending} className="w-full">
          Create account
        </Button>
        <p className="text-sm">
          Already have an account?{' '}
          <Link to="/login" className="font-medium text-brand-700 underline">
            Sign in
          </Link>
        </p>
      </form>
    </AuthShell>
  );
}

export function ForgotPassword() {
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setError(null);
    try {
      const res = await api.post<{ message: string }>('/password/forgot', { email });
      setMessage(res.message);
    } catch (err) {
      setError(err as ApiError);
    } finally {
      setPending(false);
    }
  }

  return (
    <AuthShell title="Reset your password">
      {message ? (
        <Alert tone="success">{message}</Alert>
      ) : (
        <form onSubmit={submit} className="space-y-4" noValidate>
          <ErrorAlert error={bannerError(error)} />
          <TextInput label="Account email" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} error={error?.field('email')} hint="Accounts with only a phone number: contact Skillsman support to recover access." />
          <Button type="submit" pending={pending} className="w-full">
            Send reset link
          </Button>
        </form>
      )}
    </AuthShell>
  );
}

export function ResetPassword() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const [form, setForm] = useState({ email: params.get('email') ?? '', password: '', password_confirmation: '' });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setError(null);
    try {
      await api.post('/password/reset', { ...form, token: params.get('token') ?? '' });
      navigate('/login?reset=1', { replace: true });
    } catch (err) {
      setError(err as ApiError);
    } finally {
      setPending(false);
    }
  }

  return (
    <AuthShell title="Choose a new password">
      <form onSubmit={submit} className="space-y-4" noValidate>
        <ErrorAlert error={bannerError(error)} />
        <TextInput label="Email" type="email" autoComplete="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} error={error?.field('email')} />
        <TextInput label="New password" type="password" autoComplete="new-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} error={error?.field('password')} hint="At least 10 characters, with letters and numbers. You will be signed out on all devices." />
        <TextInput label="Confirm new password" type="password" autoComplete="new-password" required value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} />
        <Button type="submit" pending={pending} className="w-full">
          Reset password
        </Button>
      </form>
    </AuthShell>
  );
}
