import { useParams } from 'react-router-dom';
import { Alert, AsyncContent, Card, LinkButton, PageHeader, Stars, VerificationBadge } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDate, PRICING_LABELS } from '../../lib/format';
import type { ProviderDetail } from '../../lib/types';
import { useApi } from '../../lib/useApi';

export function ProviderPublic() {
  const { id } = useParams();
  const detail = useApi((signal) => api.get<ProviderDetail>(`/providers/${id}`, { signal }), [id]);

  return (
    <AsyncContent resource={detail}>
      {({ provider: p, recent_reviews }) => (
        <div className="space-y-6">
          <PageHeader
            title={p.public_name}
            subtitle={
              <>
                {p.provider_type === 'business' ? 'Service business' : 'Independent professional'}
                {p.years_experience !== null && ` · ${p.years_experience} ${p.years_experience === 1 ? 'year' : 'years'} experience`}
              </>
            }
            actions={<LinkButton to={`/requests/new?provider=${p.id}`}>Request a quote</LinkButton>}
          />

          <Card>
            <h2 className="text-lg font-semibold">Verification</h2>
            <div className="mt-2 flex flex-wrap items-center gap-3">
              <VerificationBadge label={p.verification.label} verified={p.verification.is_verified} />
              <Stars rating={p.average_rating} count={p.review_count} />
            </div>
            <p className="mt-2 text-sm text-muted">{p.verification.explanation}</p>
          </Card>

          {p.description && (
            <Card>
              <h2 className="text-lg font-semibold">About</h2>
              <p className="mt-2 whitespace-pre-line">{p.description}</p>
            </Card>
          )}

          <div className="grid gap-6 md:grid-cols-2">
            <Card>
              <h2 className="text-lg font-semibold">Services</h2>
              {p.services?.length ? (
                <ul className="mt-3 divide-y divide-line">
                  {p.services.map((s) => (
                    <li key={s.id} className="py-3">
                      <p className="font-medium">{s.service_name}</p>
                      <p className="text-sm text-muted">
                        {s.category_name} · {PRICING_LABELS[s.pricing_mode]}
                      </p>
                      {s.description && <p className="mt-1 text-sm">{s.description}</p>}
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="mt-2 text-muted">No active services listed.</p>
              )}
            </Card>
            <Card>
              <h2 className="text-lg font-semibold">Areas served</h2>
              {p.service_areas?.length ? (
                <ul className="mt-3 space-y-1">
                  {p.service_areas.map((a, i) => (
                    <li key={i}>
                      {a.lga}
                      {a.town_or_area && <span className="text-muted"> — {a.town_or_area}</span>}
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="mt-2 text-muted">No service areas listed.</p>
              )}
            </Card>
          </div>

          <Card>
            <h2 className="text-lg font-semibold">Reviews from completed bookings</h2>
            {recent_reviews.length === 0 ? (
              <p className="mt-2 text-muted">No reviews yet. Reviews can only be left after a completed booking.</p>
            ) : (
              <ul className="mt-3 divide-y divide-line">
                {recent_reviews.map((r, i) => (
                  <li key={i} className="py-3">
                    <p className="text-sm">
                      <span className="font-semibold">{r.rating} / 5</span> <span className="text-muted">· {formatDate(r.created_at)}</span>
                    </p>
                    {r.comment && <p className="mt-1">{r.comment}</p>}
                  </li>
                ))}
              </ul>
            )}
          </Card>

          <Alert tone="info">If anything about this provider concerns you, you can report it from the help page or any booking you have with them.</Alert>
        </div>
      )}
    </AsyncContent>
  );
}
