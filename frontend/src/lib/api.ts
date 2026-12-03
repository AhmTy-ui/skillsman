/**
 * Thin client for the Laravel API under /api/v1.
 *
 * Auth is Sanctum's stateful SPA flow: the session lives in an HttpOnly cookie and every
 * state-changing request echoes the XSRF-TOKEN cookie back as X-XSRF-TOKEN. No bearer tokens
 * are ever stored in the browser.
 */

export type FieldErrors = Record<string, string[]>;

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly fieldErrors: FieldErrors;
  readonly requestId?: string;

  constructor(status: number, code: string, message: string, fieldErrors: FieldErrors = {}, requestId?: string) {
    super(message);
    this.status = status;
    this.code = code;
    this.fieldErrors = fieldErrors;
    this.requestId = requestId;
  }

  field(name: string): string | undefined {
    return this.fieldErrors[name]?.[0];
  }
}

const BASE = '/api/v1';
const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);

let csrfReady: Promise<void> | null = null;

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

/** Fetches the CSRF cookie once per page load (and again after a 419). */
function ensureCsrf(force = false): Promise<void> {
  if (force || !csrfReady || !readCookie('XSRF-TOKEN')) {
    csrfReady = fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }).then(() => undefined);
  }
  return csrfReady;
}

type Query = Record<string, string | number | boolean | null | undefined>;

export interface RequestOptions {
  query?: Query;
  body?: unknown;
  headers?: Record<string, string>;
  signal?: AbortSignal;
}

function buildUrl(path: string, query?: Query): string {
  const url = `${BASE}${path}`;
  if (!query) return url;
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query)) {
    if (v !== undefined && v !== null && v !== '') params.set(k, String(v));
  }
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

async function send<T>(method: string, path: string, opts: RequestOptions = {}, retried = false): Promise<T> {
  const unsafe = !SAFE_METHODS.has(method);
  if (unsafe) await ensureCsrf();

  const headers: Record<string, string> = { Accept: 'application/json', ...opts.headers };
  const isForm = opts.body instanceof FormData;
  if (opts.body !== undefined && !isForm) headers['Content-Type'] = 'application/json';
  const xsrf = readCookie('XSRF-TOKEN');
  if (unsafe && xsrf) headers['X-XSRF-TOKEN'] = xsrf;

  let res: Response;
  try {
    res = await fetch(buildUrl(path, opts.query), {
      method,
      credentials: 'same-origin',
      headers,
      signal: opts.signal,
      body: opts.body === undefined ? undefined : isForm ? (opts.body as FormData) : JSON.stringify(opts.body),
    });
  } catch (e) {
    if ((e as Error).name === 'AbortError') throw e;
    throw new ApiError(0, 'network_error', 'You appear to be offline or the connection is slow. Check your connection and try again.');
  }

  // Session/CSRF token rotated (e.g. after login elsewhere): refresh once and retry.
  if (res.status === 419 && unsafe && !retried) {
    await ensureCsrf(true);
    return send<T>(method, path, opts, true);
  }

  if (res.status === 204) return undefined as T;

  const data = await res.json().catch(() => null);
  if (!res.ok) {
    throw new ApiError(
      res.status,
      data?.code ?? 'http_error',
      data?.message ?? 'The request could not be completed.',
      data?.field_errors ?? {},
      data?.request_id,
    );
  }
  return data as T;
}

export const api = {
  get: <T>(path: string, opts?: RequestOptions) => send<T>('GET', path, opts),
  post: <T>(path: string, body?: unknown, opts?: RequestOptions) => send<T>('POST', path, { ...opts, body }),
  patch: <T>(path: string, body?: unknown, opts?: RequestOptions) => send<T>('PATCH', path, { ...opts, body }),
  put: <T>(path: string, body?: unknown, opts?: RequestOptions) => send<T>('PUT', path, { ...opts, body }),
  delete: <T>(path: string, opts?: RequestOptions) => send<T>('DELETE', path, opts),
};

/** A fresh key per user action; retries of the same action must reuse it. */
export function newIdempotencyKey(): string {
  return crypto.randomUUID();
}
