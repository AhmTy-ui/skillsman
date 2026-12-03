import { useState, type FormEvent } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Alert, AsyncContent, Button, Card, DefinitionList, ErrorAlert, PageHeader, Select, TextArea, TextInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useCatalog } from '../../lib/catalog';
import { formatDateTime, localInputToIso } from '../../lib/format';
import type { ProviderDetail, ServiceRequest } from '../../lib/types';
import { useApi } from '../../lib/useApi';

const STEPS = ['The job', 'Location', 'Timing', 'Review'] as const;

// Which step owns each server-side field, so a 422 sends the user back to the right step.
const FIELD_STEP: Record<string, number> = {
  category_id: 0,
  title: 0,
  description: 0,
  lga: 1,
  area_text: 1,
  exact_address: 1,
  access_notes: 1,
  preferred_start_at: 2,
  preferred_end_at: 2,
};

export function RequestNew() {
  const [params] = useSearchParams();
  const providerId = params.get('provider');
  const navigate = useNavigate();
  const catalog = useCatalog();
  const invited = useApi((signal) => (providerId ? api.get<ProviderDetail>(`/providers/${providerId}`, { signal }) : Promise.resolve(null)), [providerId]);

  const [step, setStep] = useState(0);
  const [form, setForm] = useState({
    category_id: params.get('category_id') ?? '',
    title: '',
    description: '',
    lga: '',
    area_text: '',
    exact_address: '',
    access_notes: '',
    preferred_start_at: '',
    preferred_end_at: '',
  });
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [k]: e.target.value });

  function next(e: FormEvent) {
    e.preventDefault();
    setStep((s) => Math.min(s + 1, STEPS.length - 1));
  }

  async function submit() {
    setPending(true);
    setError(null);
    try {
      const created = await api.post<ServiceRequest>('/service-requests', {
        category_id: form.category_id,
        title: form.title,
        description: form.description,
        lga: form.lga,
        area_text: form.area_text || null,
        exact_address: form.exact_address || null,
        access_notes: form.access_notes || null,
        preferred_start_at: localInputToIso(form.preferred_start_at),
        preferred_end_at: localInputToIso(form.preferred_end_at),
        provider_ids: providerId ? [providerId] : [],
      });
      navigate(`/requests/${created.id}?created=1`);
    } catch (err) {
      const apiErr = err as ApiError;
      setError(apiErr);
      const steps = Object.keys(apiErr.fieldErrors).map((f) => FIELD_STEP[f]).filter((s) => s !== undefined);
      if (steps.length) setStep(Math.min(...steps));
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="mx-auto max-w-2xl">
      <PageHeader title="Request a service" subtitle="Describe the job so providers can send an accurate quote." />

      <ol className="mb-6 grid grid-cols-4 gap-2 text-xs sm:text-sm" aria-label="Progress">
        {STEPS.map((s, i) => (
          <li key={s} aria-current={i === step ? 'step' : undefined} className={`rounded-lg border px-2 py-2 text-center font-medium ${i === step ? 'border-brand-700 bg-brand-50 text-brand-800' : i < step ? 'border-line bg-surface text-ink' : 'border-line bg-canvas text-muted'}`}>
            <span className="sr-only">Step {i + 1}: </span>
            {s}
          </li>
        ))}
      </ol>

      {invited.data && (
        <div className="mb-4">
          <Alert tone="info">This request will be sent to {invited.data.provider.public_name}.</Alert>
        </div>
      )}
      {error && Object.keys(error.fieldErrors).length === 0 && (
        <div className="mb-4">
          <ErrorAlert error={error} />
        </div>
      )}

      <AsyncContent resource={catalog}>
        {({ categories, lgas }) => (
          <Card>
            {step === 0 && (
              <form onSubmit={next} className="space-y-4">
                <Select label="Service" required value={form.category_id} onChange={set('category_id')} placeholder="Choose a service" options={categories.map((c) => ({ value: c.id, label: c.name }))} error={error?.field('category_id')} />
                <TextInput label="Short title" required minLength={5} maxLength={150} value={form.title} onChange={set('title')} placeholder="e.g. Fix leaking kitchen sink" error={error?.field('title')} />
                <TextArea label="Describe the job" required minLength={10} maxLength={3000} value={form.description} onChange={set('description')} hint="Include what is wrong, the size of the job and anything the provider should bring. Do not include your exact address here." error={error?.field('description')} />
                <StepButtons step={step} onBack={() => setStep(step - 1)} />
              </form>
            )}
            {step === 1 && (
              <form onSubmit={next} className="space-y-4">
                <Select label="Local government area" required value={form.lga} onChange={set('lga')} placeholder="Choose an area" options={lgas.map((l) => ({ value: l, label: l }))} error={error?.field('lga')} hint="Used to match providers who serve your area." />
                <TextInput label="Town or neighbourhood (optional)" maxLength={150} value={form.area_text} onChange={set('area_text')} error={error?.field('area_text')} hint="Visible to invited providers so they can judge travel." />
                <TextArea label="Exact address (optional)" maxLength={500} rows={2} value={form.exact_address} onChange={set('exact_address')} error={error?.field('exact_address')} hint="Your exact address is shared with the confirmed provider when needed for the job. It is never shown publicly." />
                <TextArea label="Access notes (optional)" maxLength={1000} rows={2} value={form.access_notes} onChange={set('access_notes')} error={error?.field('access_notes')} hint="e.g. gate code, landmark. Shared only with the confirmed provider." />
                <StepButtons step={step} onBack={() => setStep(step - 1)} />
              </form>
            )}
            {step === 2 && (
              <form onSubmit={next} className="space-y-4">
                <TextInput label="Earliest start (optional)" type="datetime-local" value={form.preferred_start_at} onChange={set('preferred_start_at')} error={error?.field('preferred_start_at')} />
                <TextInput label="Latest start (optional)" type="datetime-local" value={form.preferred_end_at} onChange={set('preferred_end_at')} error={error?.field('preferred_end_at')} hint="Leave blank if you are flexible." />
                <StepButtons step={step} onBack={() => setStep(step - 1)} />
              </form>
            )}
            {step === 3 && (
              <div className="space-y-6">
                <DefinitionList
                  items={[
                    ['Service', categories.find((c) => c.id === form.category_id)?.name ?? '—'],
                    ['Title', form.title],
                    ['Description', <span className="whitespace-pre-line">{form.description}</span>],
                    ['Area', [form.lga, form.area_text].filter(Boolean).join(' — ')],
                    ['Exact address', form.exact_address ? 'Provided (private until booking)' : 'Not provided'],
                    ['Timing', form.preferred_start_at ? `${formatDateTime(localInputToIso(form.preferred_start_at))}${form.preferred_end_at ? ` to ${formatDateTime(localInputToIso(form.preferred_end_at))}` : ''}` : 'Flexible'],
                  ]}
                />
                <div className="flex justify-between gap-3">
                  <Button variant="secondary" onClick={() => setStep(step - 1)}>
                    Back
                  </Button>
                  <Button onClick={submit} pending={pending}>
                    Submit request
                  </Button>
                </div>
              </div>
            )}
          </Card>
        )}
      </AsyncContent>
    </div>
  );
}

function StepButtons({ step, onBack }: { step: number; onBack: () => void }) {
  return (
    <div className="flex justify-between gap-3 pt-2">
      <Button type="button" variant="secondary" onClick={onBack} disabled={step === 0}>
        Back
      </Button>
      <Button type="submit">Continue</Button>
    </div>
  );
}
