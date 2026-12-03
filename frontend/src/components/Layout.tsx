import { useState } from 'react';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';

function navClass({ isActive }: { isActive: boolean }) {
  return `block rounded-lg px-3 py-2 text-sm font-medium ${isActive ? 'bg-brand-50 text-brand-800' : 'text-ink hover:bg-canvas'}`;
}

export function Layout() {
  const { user, hasRole, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);

  const links: { to: string; label: string }[] = [{ to: '/providers', label: 'Find a provider' }];
  if (user) {
    links.push({ to: '/requests', label: 'My requests' }, { to: '/bookings', label: 'My bookings' });
    if (hasRole('provider')) links.push({ to: '/provider', label: 'Provider dashboard' });
    if (user.is_staff) links.push({ to: '/admin', label: 'Staff tools' });
  }

  async function signOut() {
    await logout();
    navigate('/');
  }

  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-surface focus:px-4 focus:py-2">
        Skip to content
      </a>
      <header className="border-b border-line bg-surface">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
          <Link to="/" className="text-xl font-bold text-brand-700">
            Skillsman
          </Link>
          <button
            type="button"
            className="min-h-11 rounded-lg border border-line px-3 text-sm font-medium md:hidden"
            aria-expanded={open}
            aria-controls="main-nav"
            onClick={() => setOpen((o) => !o)}
          >
            Menu
          </button>
          <nav id="main-nav" aria-label="Main" className={`${open ? 'block' : 'hidden'} absolute left-0 right-0 top-14 z-40 border-b border-line bg-surface p-4 md:static md:block md:border-0 md:p-0`}>
            <ul className="flex flex-col gap-1 md:flex-row md:items-center">
              {links.map((l) => (
                <li key={l.to}>
                  <NavLink to={l.to} className={navClass} onClick={() => setOpen(false)}>
                    {l.label}
                  </NavLink>
                </li>
              ))}
              {user ? (
                <>
                  <li>
                    <NavLink to="/notifications" className={navClass} onClick={() => setOpen(false)}>
                      Updates
                    </NavLink>
                  </li>
                  <li>
                    <NavLink to="/account" className={navClass} onClick={() => setOpen(false)}>
                      {user.display_name}
                    </NavLink>
                  </li>
                  <li>
                    <button type="button" onClick={signOut} className="block w-full rounded-lg px-3 py-2 text-left text-sm font-medium text-ink hover:bg-canvas">
                      Sign out
                    </button>
                  </li>
                </>
              ) : (
                <>
                  <li>
                    <NavLink to="/login" className={navClass} onClick={() => setOpen(false)}>
                      Sign in
                    </NavLink>
                  </li>
                  <li>
                    <Link to="/register" className="block rounded-lg bg-brand-700 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-800" onClick={() => setOpen(false)}>
                      Create account
                    </Link>
                  </li>
                </>
              )}
            </ul>
          </nav>
        </div>
      </header>

      <main id="main" className="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:py-10">
        <Outlet />
      </main>

      <footer className="border-t border-line bg-surface">
        <div className="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-muted sm:flex-row sm:justify-between">
          <p>Skillsman — local services in Ebonyi State.</p>
          <p>
            Verification badges show what Skillsman checked. They are not a guarantee of quality or safety.{' '}
            <Link to="/help" className="font-medium text-brand-700 underline">
              Help and reporting
            </Link>
          </p>
        </div>
      </footer>
    </div>
  );
}
