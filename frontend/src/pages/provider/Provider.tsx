import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../auth/AuthContext';
import { Alert, AsyncContent, Badge, Button, Card, Checkbox, ErrorAlert, LinkButton, PageHeader, Select, TextArea, TextInput, VerificationBadge } from '../../components/ui';
import { api } from '../../lib/api';
import { useCatalog } from '../../lib/catalog';
import { PRICING_LABELS, WEEKDAYS } from '../../lib/format';
import type { OwnProviderProfile, Paginated, PricingMode, ServiceRequest } from '../../lib/types';
import { useAction, useApi } from '../../lib/useApi';

const PROVIDER_TYPES = [
  { value: 'individual', label: 'Individual artisan' },
  { value: 'business', label: 'Registered business or team' },
];

const PRICING_OPTIONS = Object.entries(PRICING_LABELS).map(([value, label]) => ({ value, label }));

function useOwnProfile() {
  return useApi((signal) => api.get<OwnProviderProfile>('/providers/me', { signal }), []);
}

// --- Application --------------------------------------------------------------------------

export function ProviderApply() {
  const { user, refresh, hasRole } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState({ provider_type: 'individual', public_name: user?.name ?? '', description: '', years_experience: '' });
  const apply = useAction(async () => {
    await api.post('/provider-applications', {
      ...form,
      description: form.description || null,
      years_experience: form.years_experience === '' ? null : Number(form.years_experience),
    });
    await refresh(); // picks up the newly granted provider role
    navigate('/provider/profile?new=1', { replace: true });
  });

  if (hasRole('provider')) {
    return (
      <Alert tone="info" title="You already have a provider profile">
        <Link to="/provider" className="font-semibold underline">
          Go to the provider dashboard
        </Link>
      </Alert>
    );
  }

  const contactVerified = !!user && (user.email_verified || user.phone_verified);

  function submit(e: FormEvent) {
    e.preventDefault();
    apply.run();
  }

  return (
    <div className="mx-auto max-w-2xl">
      <PageHeader title="Offer your services" subtitle="Create a provider profile. It stays hidden until you add services and areas and choose to publish it." />
      {!contactVerified && (
        <div className="mb-4">
          <Alert tone="warning" title="Verify your contact first">
            You need a verified email or phone number before applying.{' '}
            <Link to="/account" className="font-semibold underline">
              Verify it on your account page
            </Link>
          </Alert>
        </div>
      )}
      <Card>
        <form onSubmit={submit} className="space-y-4" noValidate>
          {apply.error && !Object.keys(apply.error.fieldErrors).length && <ErrorAlert error={apply.error} />}
          <Select label="I am a" options={PROVIDER_TYPES} value={form.provider_type} onChange={(e) => setForm({ ...form, provider_type: e.target.value })} error={apply.error?.field('provider_type')} />
          <TextInput
            label="Public name"
            hint="The name customers will see, for example “Chika Electricals”."
            value={form.public_name}
            onChange={(e) => setForm({ ...form, public_name: e.target.value })}
            error={apply.error?.field('public_name')}
            required
          />
          <TextArea
            label="About your work"
            hint="Your trade, the kind of jobs you do and anything customers should know. Do not include phone numbers; customers contact you through Skillsman."
            value={form.description}
            onChange={(e) => setForm({ ...form, description: e.target.value })}
            error={apply.error?.field('description')}
            maxLength={2000}
          />
          <TextInput
            label="Years of experience"
            type="number"
            inputMode="numeric"
            min={0}
            max={70}
            value={form.years_experience}
            onChange={(e) => setForm({ ...form, years_experience: e.target.value })}
            error={apply.error?.field('years_experience')}
          />
          <Button type="submit" pending={apply.pending} disabled={!contactVerified}>
            Create provider profile
          </Button>
        </form>
      </Card>
    </div>
  );
}

// --- Dashboard ----------------------------------------------------------------------------

export function ProviderDashboard() {
  const { user } = useAuth();
  const profile = useOwnProfile();
  const inbox = useApi((signal) => api.get<Paginated<ServiceRequest>>('/provider/requests', { query: { filter: 'open' }, signal }), []);
  const publish = useAction(async (value: boolean) => {
    profile.setData(await api.patch<OwnProviderProfile>('/providers/me', { is_published: value }));
  });

  return (
    <AsyncContent resource={profile}>
      {(p) => {
        const activeServices = (p.services ?? []).filter((s) => s.is_active !== false);
        const checklist: [string, boolean, string][] = [
          ['Verify your email or phone', !!user && (user.email_verified || user.phone_verified), '/account'],
          ['Add at least one service', activeServices.length > 0, '/provider/profile#services'],
          ['Add the areas you cover', (p.service_areas ?? []).length > 0, '/provider/profile#areas'],
          ['Submit verification evidence (recommended)', p.verification.is_verified || ['submitted', 'in_review'].includes(p.verification.status), '/provider/verification'],
        ];
        const canPublish = checklist.slice(0, 3).every(([, ok]) => ok);
        const openCount = inbox.data?.data.length ?? 0;

        return (
          <div className="space-y-6">
            <PageHeader
              title={p.public_name}
              subtitle={
                <span className="flex flex-wrap items-center gap-2">
                  <VerificationBadge label={p.verification.label} verified={p.verification.is_verified} />
                  {p.is_published ? <Badge tone="success">Visible in search</Badge> : <Badge tone="warning">Hidden from search</Badge>}
                </span>
              }
              actions={
                <>
                  <LinkButton to="/provider/profile" variant="secondary">
                    Edit profile
                  </LinkButton>
                  <LinkButton to={`/providers/${p.id}`} variant="ghost">
                    View public profile
                  </LinkButton>
                </>
              }
            />
            <ErrorAlert error={publish.error} />

            <div className="grid gap-4 md:grid-cols-2">
              <Card>
                <h2 className="text-lg font-semibold">New requests</h2>
                {inbox.loading && !inbox.data ? (
                  <p className="mt-2 text-sm text-muted">Loading…</p>
                ) : (
                  <p className="mt-2 text-3xl font-bold">{openCount}</p>
                )}
                <p className="text-sm text-muted">open {openCount === 1 ? 'request' : 'requests'} waiting for your response</p>
                <LinkButton to="/provider/requests" className="mt-4">
                  Open request inbox
                </LinkButton>
              </Card>
              <Card>
                <h2 className="text-lg font-semibold">Jobs</h2>
                <p className="mt-2 text-sm text-muted">Bookings where a customer accepted your quote.</p>
                <LinkButton to="/provider/jobs" variant="secondary" className="mt-4">
                  View my jobs
                </LinkButton>
              </Card>
            </div>

            <Card>
              <h2 className="text-lg font-semibold">Profile checklist</h2>
              <ul className="mt-3 space-y-2">
                {checklist.map(([label, ok, to]) => (
                  <li key={label} className="flex items-center justify-between gap-3 text-sm">
                    <span>
                      <span aria-hidden className={ok ? 'text-success-800' : 'text-muted'}>
                        {ok ? '✓' : '○'}
                      </span>{' '}
                      {label}
                      <span className="sr-only">{ok ? ' (done)' : ' (not done)'}</span>
                    </span>
                    {!ok && (
                      <Link to={to} className="font-medium text-brand-700 underline">
                        Do this
                      </Link>
                    )}
                  </li>
                ))}
              </ul>
              <div className="mt-4 border-t border-line pt-4">
                {p.is_published ? (
                  <Button variant="secondary" pending={publish.pending} onClick={() => publish.run(false)}>
                    Hide my profile from search
                  </Button>
                ) : (
                  <>
                    <Button pending={publish.pending} disabled={!canPublish} onClick={() => publish.run(true)}>
                      Publish my profile
                    </Button>
                    {!canPublish && <p className="mt-2 text-sm text-muted">Complete the first three steps to publish.</p>}
                  </>
                )}
              </div>
            </Card>
          </div>
        );
      }}
    </AsyncContent>
  );
}

// --- Profile editor -----------------------------------------------------------------------

export function ProviderProfileEditor() {
  const profile = useOwnProfile();
  const [params] = useSearchParams();
  const isNew = params.has('new');

  return (
    <AsyncContent resource={profile}>
      {(p) => (
        <div className="space-y-6">
          <PageHeader title="Edit provider profile" actions={<LinkButton to="/provider" variant="secondary">Back to dashboard</LinkButton>} />
          {isNew && (
            <Alert tone="success" title="Provider profile created">
              Add your services and the areas you cover, then publish your profile from the dashboard.
            </Alert>
          )}
          <DetailsForm profile={p} onSaved={profile.setData} />
          <ServicesEditor profile={p} onChanged={profile.setData} reload={profile.reload} />
          <AreasEditor profile={p} onSaved={profile.setData} />
          <AvailabilityEditor profile={p} onSaved={profile.setData} />
        </div>
      )}
    </AsyncContent>
  );
}

function DetailsForm({ profile, onSaved }: { profile: OwnProviderProfile; onSaved: (p: OwnProviderProfile) => void }) {
  const [form, setForm] = useState({
    provider_type: profile.provider_type,
    public_name: profile.public_name,
    description: profile.description ?? '',
    years_experience: profile.years_experience?.toString() ?? '',
  });
  const [saved, setSaved] = useState(false);
  const save = useAction(async () => {
    onSaved(
      await api.patch<OwnProviderProfile>('/providers/me', {
        ...form,
        description: form.description || null,
        years_experience: form.years_experience === '' ? null : Number(form.years_experience),
      }),
    );
    setSaved(true);
  });

  return (
    <Card>
      <h2 className="text-lg font-semibold">Details</h2>
      <form
        className="mt-4 grid gap-4 sm:grid-cols-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          setSaved(false);
          save.run();
        }}
      >
        <TextInput label="Public name" value={form.public_name} onChange={(e) => setForm({ ...form, public_name: e.target.value })} error={save.error?.field('public_name')} />
        <Select label="Provider type" options={PROVIDER_TYPES} value={form.provider_type} onChange={(e) => setForm({ ...form, provider_type: e.target.value as OwnProviderProfile['provider_type'] })} />
        <div className="sm:col-span-2">
          <TextArea label="About your work" value={form.description} maxLength={2000} onChange={(e) => setForm({ ...form, description: e.target.value })} error={save.error?.field('description')} />
        </div>
        <TextInput
          label="Years of experience"
          type="number"
          min={0}
          max={70}
          value={form.years_experience}
          onChange={(e) => setForm({ ...form, years_experience: e.target.value })}
          error={save.error?.field('years_experience')}
        />
        <div className="flex items-end gap-3 sm:col-span-2">
          <Button type="submit" pending={save.pending}>
            Save details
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

function ServicesEditor({ profile, onChanged, reload }: { profile: OwnProviderProfile; onChanged: (p: OwnProviderProfile) => void; reload: () => void }) {
  const catalog = useCatalog();
  const blank = { category_id: '', service_name: '', description: '', pricing_mode: 'quote' as PricingMode };
  const [form, setForm] = useState(blank);
  const add = useAction(async () => {
    await api.post('/providers/me/services', { ...form, description: form.description || null });
    setForm(blank);
    reload();
  });
  const toggle = useAction(async (id: string, active: boolean) => {
    if (active) onChanged(await api.patch<OwnProviderProfile>(`/providers/me/services/${id}`, { is_active: true }));
    else {
      await api.delete(`/providers/me/services/${id}`);
      reload();
    }
  });

  const categories = catalog.data?.categories ?? [];
  const categoryName = (id: string) => categories.find((c) => c.id === id)?.name ?? '';
  const services = profile.services ?? [];

  return (
    <Card>
      <h2 id="services" className="text-lg font-semibold">
        Services
      </h2>
      <ErrorAlert error={toggle.error} />
      {services.length === 0 ? (
        <p className="mt-2 text-sm text-muted">No services yet. Add the jobs you want customers to request.</p>
      ) : (
        <ul className="mt-3 divide-y divide-line">
          {services.map((s) => (
            <li key={s.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p className="font-medium">
                  {s.service_name} {s.is_active === false && <Badge>Inactive</Badge>}
                </p>
                <p className="text-sm text-muted">
                  {categoryName(s.category_id)} · {PRICING_LABELS[s.pricing_mode]}
                </p>
              </div>
              <Button variant={s.is_active === false ? 'secondary' : 'danger'} pending={toggle.pending} onClick={() => toggle.run(s.id, s.is_active === false)}>
                {s.is_active === false ? 'Reactivate' : 'Remove'}
              </Button>
            </li>
          ))}
        </ul>
      )}

      <form
        className="mt-4 grid gap-4 border-t border-line pt-4 sm:grid-cols-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          add.run();
        }}
      >
        <h3 className="font-semibold sm:col-span-2">Add a service</h3>
        {add.error && !Object.keys(add.error.fieldErrors).length && (
          <div className="sm:col-span-2">
            <ErrorAlert error={add.error} />
          </div>
        )}
        <Select
          label="Category"
          placeholder="Choose a category"
          options={categories.map((c) => ({ value: c.id, label: c.name }))}
          value={form.category_id}
          onChange={(e) => setForm({ ...form, category_id: e.target.value })}
          error={add.error?.field('category_id')}
        />
        <TextInput label="Service name" placeholder="e.g. House wiring" value={form.service_name} onChange={(e) => setForm({ ...form, service_name: e.target.value })} error={add.error?.field('service_name')} />
        <Select label="Pricing" options={PRICING_OPTIONS} value={form.pricing_mode} onChange={(e) => setForm({ ...form, pricing_mode: e.target.value as PricingMode })} />
        <TextInput label="Short description (optional)" value={form.description} maxLength={1000} onChange={(e) => setForm({ ...form, description: e.target.value })} error={add.error?.field('description')} />
        <div className="sm:col-span-2">
          <Button type="submit" variant="secondary" pending={add.pending}>
            Add service
          </Button>
        </div>
      </form>
    </Card>
  );
}

type AreaRow = { lga: string; town_or_area: string; travel_radius_km: string };

function AreasEditor({ profile, onSaved }: { profile: OwnProviderProfile; onSaved: (p: OwnProviderProfile) => void }) {
  const catalog = useCatalog();
  const [rows, setRows] = useState<AreaRow[]>(
    (profile.service_areas ?? []).map((a) => ({ lga: a.lga, town_or_area: a.town_or_area ?? '', travel_radius_km: a.travel_radius_km?.toString() ?? '' })),
  );
  const [saved, setSaved] = useState(false);
  const save = useAction(async () => {
    onSaved(
      await api.put<OwnProviderProfile>('/providers/me/service-areas', {
        areas: rows.map((r) => ({ lga: r.lga, town_or_area: r.town_or_area || null, travel_radius_km: r.travel_radius_km === '' ? null : Number(r.travel_radius_km) })),
      }),
    );
    setSaved(true);
  });
  const lgas = (catalog.data?.lgas ?? []).map((l) => ({ value: l, label: l }));
  const update = (i: number, patch: Partial<AreaRow>) => setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

  return (
    <Card>
      <h2 id="areas" className="text-lg font-semibold">
        Areas you cover
      </h2>
      <p className="mt-1 text-sm text-muted">Customers in these LGAs will find you in search. Removing every area hides your profile.</p>
      <form
        className="mt-4 space-y-4"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          setSaved(false);
          save.run();
        }}
      >
        {rows.map((r, i) => (
          <fieldset key={i} className="grid gap-3 rounded-lg border border-line p-3 sm:grid-cols-[1fr_1fr_10rem_auto] sm:items-end">
            <legend className="sr-only">Area {i + 1}</legend>
            <Select label="LGA" placeholder="Choose LGA" options={lgas} value={r.lga} onChange={(e) => update(i, { lga: e.target.value })} error={save.error?.field(`areas.${i}.lga`)} />
            <TextInput label="Town or area (optional)" value={r.town_or_area} onChange={(e) => update(i, { town_or_area: e.target.value })} />
            <TextInput label="Travel distance (km)" type="number" min={0} max={200} value={r.travel_radius_km} onChange={(e) => update(i, { travel_radius_km: e.target.value })} />
            <Button type="button" variant="ghost" onClick={() => setRows(rows.filter((_, j) => j !== i))}>
              Remove
            </Button>
          </fieldset>
        ))}
        {save.error && !Object.keys(save.error.fieldErrors).length && <ErrorAlert error={save.error} />}
        <div className="flex flex-wrap items-center gap-3">
          <Button type="button" variant="secondary" disabled={rows.length >= 15} onClick={() => setRows([...rows, { lga: '', town_or_area: '', travel_radius_km: '' }])}>
            Add an area
          </Button>
          <Button type="submit" pending={save.pending}>
            Save areas
          </Button>
          {saved && <span role="status" className="text-sm text-success-800">Saved.</span>}
        </div>
      </form>
    </Card>
  );
}

type Slot = { start_time: string; end_time: string; is_available: boolean };

function AvailabilityEditor({ profile, onSaved }: { profile: OwnProviderProfile; onSaved: (p: OwnProviderProfile) => void }) {
  // One slot per weekday keeps the editor simple; the API accepts several per day.
  const [days, setDays] = useState<Slot[]>(() =>
    WEEKDAYS.map((_, weekday) => {
      const existing = profile.availability?.find((a) => a.weekday === weekday);
      return existing
        ? { start_time: existing.start_time, end_time: existing.end_time, is_available: existing.is_available }
        : { start_time: '08:00', end_time: '17:00', is_available: false };
    }),
  );
  const [saved, setSaved] = useState(false);
  const save = useAction(async () => {
    const slots = days.map((d, weekday) => ({ weekday, ...d })).filter((d) => d.is_available);
    onSaved(await api.put<OwnProviderProfile>('/providers/me/availability', { slots }));
    setSaved(true);
  });
  const update = (i: number, patch: Partial<Slot>) => setDays(days.map((d, j) => (j === i ? { ...d, ...patch } : d)));

  return (
    <Card>
      <h2 className="text-lg font-semibold">Usual working hours</h2>
      <p className="mt-1 text-sm text-muted">A guide for customers. You still confirm the exact time for each job.</p>
      <form
        className="mt-4 space-y-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          setSaved(false);
          save.run();
        }}
      >
        {days.map((d, i) => (
          <div key={WEEKDAYS[i]} className="grid grid-cols-[8rem_1fr] items-center gap-3 sm:grid-cols-[10rem_8rem_8rem]">
            <Checkbox label={WEEKDAYS[i]} checked={d.is_available} onChange={(e) => update(i, { is_available: e.target.checked })} />
            <div className="col-start-2 flex gap-2 sm:contents">
              <input type="time" aria-label={`${WEEKDAYS[i]} start`} disabled={!d.is_available} value={d.start_time} onChange={(e) => update(i, { start_time: e.target.value })} className="min-h-11 rounded-lg border border-line bg-surface px-2 disabled:opacity-50" />
              <input type="time" aria-label={`${WEEKDAYS[i]} end`} disabled={!d.is_available} value={d.end_time} onChange={(e) => update(i, { end_time: e.target.value })} className="min-h-11 rounded-lg border border-line bg-surface px-2 disabled:opacity-50" />
            </div>
          </div>
        ))}
        {save.error &&
          (Object.keys(save.error.fieldErrors).length ? (
            <Alert tone="danger">Check that each end time is after its start time.</Alert>
          ) : (
            <ErrorAlert error={save.error} />
          ))}
        <div className="flex items-center gap-3 pt-2">
          <Button type="submit" pending={save.pending}>
            Save hours
          </Button>
          {saved && <span role="status" className="text-sm text-success-800">Saved.</span>}
        </div>
      </form>
    </Card>
  );
}
