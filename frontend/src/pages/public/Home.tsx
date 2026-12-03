import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, Card, ErrorAlert, Loading } from '../../components/ui';
import { useCatalog } from '../../lib/catalog';

export function Home() {
  const catalog = useCatalog();
  const navigate = useNavigate();
  const [q, setQ] = useState('');
  const [lga, setLga] = useState('');

  function search(e: FormEvent) {
    e.preventDefault();
    const params = new URLSearchParams();
    if (q.trim()) params.set('q', q.trim());
    if (lga) params.set('lga', lga);
    navigate(`/providers?${params}`);
  }

  return (
    <div className="space-y-10">
      <section className="rounded-2xl bg-brand-700 px-5 py-10 text-white sm:px-10 sm:py-14">
        <h1 className="max-w-2xl text-3xl font-bold sm:text-4xl">Find skilled professionals near you</h1>
        <p className="mt-3 max-w-xl text-brand-50">Compare clear, itemised quotes from local providers. See exactly what Skillsman has checked before you book.</p>

        <form onSubmit={search} className="mt-8 grid gap-3 rounded-xl bg-surface p-3 sm:grid-cols-[1fr_14rem_auto]" role="search">
          <label className="sr-only" htmlFor="home-q">
            What service do you need?
          </label>
          <input
            id="home-q"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="What service do you need?"
            className="min-h-11 rounded-lg border border-line px-3 text-base text-ink"
          />
          <label className="sr-only" htmlFor="home-lga">
            Area
          </label>
          <select id="home-lga" value={lga} onChange={(e) => setLga(e.target.value)} className="min-h-11 rounded-lg border border-line px-3 text-base text-ink">
            <option value="">All pilot areas</option>
            {catalog.data?.lgas.map((l) => (
              <option key={l} value={l}>
                {l}
              </option>
            ))}
          </select>
          <Button type="submit">Search</Button>
        </form>
      </section>

      <section aria-labelledby="cats">
        <h2 id="cats" className="text-xl font-bold">
          Services available now
        </h2>
        <p className="mt-1 text-muted">We are starting with a small number of services so every listing is properly checked.</p>
        <div className="mt-4">
          {catalog.error ? (
            <ErrorAlert error={catalog.error} onRetry={catalog.reload} />
          ) : catalog.loading ? (
            <Loading />
          ) : (
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
              {catalog.data!.categories
                .filter((c) => !c.parent_id)
                .map((c) => (
                  <li key={c.id}>
                    <Link to={`/providers?category_id=${c.id}`} className="flex min-h-20 flex-col justify-center rounded-xl border border-line bg-surface p-4 hover:border-brand-700">
                      <span className="font-semibold text-ink">{c.name}</span>
                      {c.description && <span className="mt-1 line-clamp-2 text-sm text-muted">{c.description}</span>}
                    </Link>
                  </li>
                ))}
            </ul>
          )}
        </div>
      </section>

      <section className="grid gap-4 md:grid-cols-3" aria-label="How it works">
        {[
          ['1. Describe the job', 'Tell providers what you need, where, and when. Your exact address stays private.'],
          ['2. Compare quotes', 'See labour, materials, transport and inspection costs side by side, with expiry dates.'],
          ['3. Book and track', 'Accept the quote that suits you. Both sides can see who needs to act next.'],
        ].map(([t, d]) => (
          <Card key={t}>
            <h3 className="font-semibold">{t}</h3>
            <p className="mt-1 text-sm text-muted">{d}</p>
          </Card>
        ))}
      </section>
    </div>
  );
}
