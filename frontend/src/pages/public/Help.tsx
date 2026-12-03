import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { Alert, Button, Card, ErrorAlert, LinkButton, PageHeader, Select, TextArea } from '../../components/ui';
import { api } from '../../lib/api';
import { useAction } from '../../lib/useApi';

const REPORT_REASONS = [
  { value: 'safety', label: 'I felt unsafe or someone was hurt' },
  { value: 'harassment', label: 'Harassment or abusive messages' },
  { value: 'fraud', label: 'Scam or fraud' },
  { value: 'no_show', label: 'Did not show up' },
  { value: 'off_platform_payment', label: 'Asked to pay outside the agreed terms' },
  { value: 'fake_profile', label: 'Fake or misleading profile' },
  { value: 'inappropriate_content', label: 'Inappropriate photos or content' },
  { value: 'other', label: 'Something else' },
];

const FAQ: [string, string][] = [
  ['What does a verification badge mean?', 'Each badge says exactly what Skillsman staff checked, for example an identity document or evidence of past work. It is not a guarantee of quality or safety. Always agree the scope and price in the app before work starts.'],
  ['Who can see my address?', 'Search results and invited providers only see your LGA and general area. Your exact address and phone number are shared only with the provider whose quote you accept.'],
  ['What if the job changes?', 'The provider must propose the change in the app with any extra cost. Nothing is added to the agreed price unless you approve it.'],
  ['How do payments work during the pilot?', 'Skillsman does not process payments yet. Pay the provider the amount agreed in the booking, and never pay more than the agreed total without an approved change.'],
  ['What if something goes wrong?', 'Open the booking and choose “Raise an issue”, or use the report form on this page. Support will review the booking history and contact both sides.'],
];

export function Help() {
  const [params] = useSearchParams();
  const { user } = useAuth();
  const bookingId = params.get('booking');
  const providerId = params.get('provider');

  return (
    <div className="space-y-8">
      <PageHeader title="Help and safety" subtitle="How Skillsman works, and how to reach support." />

      {(bookingId || providerId || params.get('report')) && (
        <section aria-labelledby="report-h">
          <h2 id="report-h" className="mb-3 text-xl font-bold">
            Report a concern
          </h2>
          {user ? (
            <ReportForm bookingId={bookingId} providerId={providerId} />
          ) : (
            <Card>
              <p className="text-sm">Sign in so support can follow up with you about this report.</p>
              <LinkButton to={`/login?next=${encodeURIComponent(`/help?${params}`)}`} className="mt-3">
                Sign in to report
              </LinkButton>
            </Card>
          )}
        </section>
      )}

      <Alert tone="warning" title="In an emergency">
        If anyone is in immediate danger, call the Nigeria emergency number <strong>112</strong> first, then report it here.
      </Alert>

      <section aria-labelledby="faq-h">
        <h2 id="faq-h" className="mb-3 text-xl font-bold">
          Common questions
        </h2>
        <div className="space-y-2">
          {FAQ.map(([q, a]) => (
            <details key={q} className="rounded-xl border border-line bg-surface p-4">
              <summary className="cursor-pointer font-semibold">{q}</summary>
              <p className="mt-2 text-sm text-muted">{a}</p>
            </details>
          ))}
        </div>
        {!bookingId && !providerId && !params.get('report') && (
          <p className="mt-4 text-sm">
            Need to report a person or a job?{' '}
            <Link to="/help?report=1" className="font-medium text-brand-700 underline">
              Open the report form
            </Link>
          </p>
        )}
      </section>

      <section id="terms" aria-labelledby="terms-h">
        <h2 id="terms-h" className="mb-3 text-xl font-bold">
          Terms and privacy (pilot summary)
        </h2>
        <Card className="space-y-2 text-sm text-muted">
          <p>Skillsman connects customers with independent service providers. Providers are not Skillsman employees, and Skillsman is not a party to the work agreed between you.</p>
          <p>We collect the information needed to run your account, match requests and handle support: your name, contact details, job details and, for providers, verification evidence. Verification evidence is stored privately and seen only by assigned verifiers.</p>
          <p>We keep records of quotes, bookings and changes so that disputes can be resolved fairly. You can ask support for a copy of your data or for your account to be closed.</p>
          <p>The full terms and privacy notice will be published before public launch.</p>
        </Card>
      </section>
    </div>
  );
}

function ReportForm({ bookingId, providerId }: { bookingId: string | null; providerId: string | null }) {
  const [form, setForm] = useState({ reason_code: '', description: '' });
  const [done, setDone] = useState<string | null>(null);
  const submit = useAction(async () => {
    const res = await api.post<{ message: string }>('/reports', { ...form, booking_id: bookingId, provider_id: providerId });
    setDone(res.message);
  });

  if (done) return <Alert tone="success" title="Report sent">{done}</Alert>;

  function onSubmit(e: FormEvent) {
    e.preventDefault();
    submit.run();
  }

  return (
    <Card>
      <form onSubmit={onSubmit} className="space-y-4" noValidate>
        {bookingId && (
          <p className="text-sm text-muted">
            This report is about{' '}
            <Link to={`/bookings/${bookingId}`} className="underline">
              one of your bookings
            </Link>
            . The other person will not see who reported it.
          </p>
        )}
        {submit.error && !Object.keys(submit.error.fieldErrors).length && <ErrorAlert error={submit.error} />}
        <Select
          label="What happened?"
          placeholder="Choose a reason"
          options={REPORT_REASONS}
          value={form.reason_code}
          onChange={(e) => setForm({ ...form, reason_code: e.target.value })}
          error={submit.error?.field('reason_code')}
          required
        />
        <TextArea
          label="Details"
          hint="Say what happened and when. Do not include passwords or bank details."
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          error={submit.error?.field('description')}
          maxLength={3000}
          required
        />
        <Button type="submit" pending={submit.pending}>
          Send report
        </Button>
      </form>
    </Card>
  );
}

export function NotFound() {
  return (
    <div className="py-10 text-center">
      <h1 className="text-2xl font-bold">Page not found</h1>
      <p className="mt-2 text-muted">The page you opened does not exist or has moved.</p>
      <LinkButton to="/" className="mt-6">
        Go to the home page
      </LinkButton>
    </div>
  );
}
