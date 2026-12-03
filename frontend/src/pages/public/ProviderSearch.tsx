import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { AsyncContent, Button, Card, Checkbox, EmptyState, LinkButton, PageHeader, Select, Stars, TextInput, VerificationBadge } from '../../components/ui';
import { api } from '../../lib/api';
import { useCatalog } from '../../lib/catalog';
import type { Paginated, PublicProvider } from '../../lib/types';
import { useApi } from '../../lib/useApi';

export function ProviderSearch() {
  const [params, setParams] = useSearchParams();
  const catalog = useCatalog();
  const [q, setQ] = useState(params.get('q') ?? '');

  const filters = {
    q: params.get('q') ?? undefined,
    lga: params.get('lga') ?? undefined,
    category_id: params.get('category_id') ?? undefined,
    verified_only: params.get('verified_only') === '1' ? 1 : undefined,
    page: params.get('page') ?? undefined,
  };

  const results = useApi((signal) => api.get<Paginated<PublicProvider>>('/providers', { query: filters, signal }), [params.toString()]);

  function update(key: string, value: string) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    next.delete('page');
    setParams(next);
  }

  function submit(e: FormEvent) {
    e.preventDefault();
    update('q', q.trim());
  }

  const categoryName = catalog.data?.categories.find((c) => c.id === filters.category_id)?.name;
  const meta = results.data?.meta;

  return (
    <div>
      <PageHeader title={categoryName ? `${categoryName} providers` : 'Find a provider'} subtitle="Verified providers are listed first, then by completed, reviewed work." />

      <div className="grid gap-6 lg:grid-cols-[18rem_1fr]">
        <Card as="div" className="h-fit">
          <form onSubmit={submit} className="space-y-4" role="search" aria-label="Filter providers">
            <TextInput label="Search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="e.g. plumber, wiring" />
            <Select
              label="Service"
              value={filters.category_id ?? ''}
              onChange={(e) => update('category_id', e.target.value)}
              placeholder="All services"
              options={(catalog.data?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
            />
            <Select
              label="Area (LGA)"
              value={filters.lga ?? ''}
              onChange={(e) => update('lga', e.target.value)}
              placeholder="All pilot areas"
              options={(catalog.data?.lgas ?? []).map((l) => ({ value: l, label: l }))}
            />
            <Checkbox label="Only show verified providers" checked={filters.verified_only === 1} onChange={(e) => update('verified_only', e.target.checked ? '1' : '')} />
            <Button type="submit" variant="secondary" className="w-full">
              Apply search
            </Button>
          </form>
        </Card>

        <div>
          <AsyncContent resource={results}>
            {(page) =>
              page.data.length === 0 ? (
                <EmptyState title="No providers found in this area" action={<LinkButton to="/requests/new">Post a request instead</LinkButton>}>
                  Try a nearby area or a broader service, or post a request and invite providers later.
                </EmptyState>
              ) : (
                <>
                  <ul className="space-y-3" aria-live="polite">
                    {page.data.map((p) => (
                      <li key={p.id}>
                        <ProviderCard provider={p} />
                      </li>
                    ))}
                  </ul>
                  {meta && meta.last_page > 1 && (
                    <nav className="mt-6 flex items-center justify-between" aria-label="Pagination">
                      <Button variant="secondary" disabled={meta.current_page <= 1} onClick={() => update('page', String(meta.current_page - 1))}>
                        Previous
                      </Button>
                      <span className="text-sm text-muted">
                        Page {meta.current_page} of {meta.last_page}
                      </span>
                      <Button variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => update('page', String(meta.current_page + 1))}>
                        Next
                      </Button>
                    </nav>
                  )}
                </>
              )
            }
          </AsyncContent>
        </div>
      </div>
    </div>
  );
}

function ProviderCard({ provider: p }: { provider: PublicProvider }) {
  const mainService = p.services?.[0];
  const areas = p.service_areas?.map((a) => a.lga).filter((v, i, arr) => arr.indexOf(v) === i) ?? [];
  return (
    <Card as="article">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="min-w-0">
          <h2 className="text-lg font-semibold">
            <Link to={`/providers/${p.id}`} className="hover:underline">
              {p.public_name}
            </Link>
          </h2>
          {mainService && (
            <p className="text-sm text-ink">
              {mainService.service_name}
              {p.services && p.services.length > 1 && <span className="text-muted"> + {p.services.length - 1} more</span>}
            </p>
          )}
          {areas.length > 0 && <p className="mt-1 text-sm text-muted">Serves {areas.join(', ')}</p>}
          <div className="mt-2 flex flex-wrap items-center gap-3">
            <VerificationBadge label={p.verification.label} verified={p.verification.is_verified} />
            <Stars rating={p.average_rating} count={p.review_count} />
          </div>
        </div>
        <LinkButton to={`/providers/${p.id}`} variant="secondary" className="shrink-0">
          View profile
        </LinkButton>
      </div>
    </Card>
  );
}
