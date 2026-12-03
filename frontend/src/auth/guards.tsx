import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { Alert, Loading } from '../components/ui';
import type { RoleName } from '../lib/types';
import { useAuth } from './AuthContext';

/**
 * Route guards only decide what to render; the API enforces access with policies and
 * middleware regardless of what the UI shows.
 */
export function RequireAuth({ children, roles }: { children: ReactNode; roles?: RoleName[] }) {
  const { user, checking, hasRole } = useAuth();
  const location = useLocation();

  if (checking) return <Loading label="Checking your session…" />;
  if (!user) return <Navigate to={`/login?next=${encodeURIComponent(location.pathname + location.search)}`} replace />;
  if (roles && !hasRole(...roles)) {
    return (
      <Alert tone="warning" title="You do not have access to this page">
        This area is for {roles.join(' or ')} accounts.
      </Alert>
    );
  }
  return <>{children}</>;
}

/** Only accept same-app relative paths as post-login redirects (no open redirects). */
export function safeNext(next: string | null, fallback = '/'): string {
  if (!next || !next.startsWith('/') || next.startsWith('//')) return fallback;
  return next;
}
