export const API_ORIGIN = process.env.NEXT_PUBLIC_API_ORIGIN ?? "http://localhost:8000";

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public fields?: Record<string, string[]>) {
    super(message);
  }
}

export function apiErrorMessage(cause: unknown, fallback: string): string {
  if (cause instanceof ApiError) {
    const details = Object.entries(cause.fields ?? {}).flatMap(([name, messages]) => messages.map((message) => `${name.replaceAll("_", " ")}: ${message}`));
    if (details.length) return details.join(" ");
    if (cause.status >= 500 && cause.message === "The request failed.") return `Server error (HTTP ${cause.status}). Check the Laravel error log and pending migrations.`;
  }
  return cause instanceof Error ? cause.message : fallback;
}

function xsrfToken() {
  if (typeof document === "undefined") return "";
  const raw = document.cookie.split("; ").find((item) => item.startsWith("XSRF-TOKEN="))?.slice("XSRF-TOKEN=".length);
  return raw ? decodeURIComponent(raw) : "";
}

export async function csrfCookie() {
  const response = await fetch(`${API_ORIGIN}/sanctum/csrf-cookie`, { credentials: "include" });
  if (!response.ok) throw new ApiError(response.status, "CSRF_UNAVAILABLE", "Could not start a secure session.");
}

export async function apiRequest<T>(path: string, options: RequestInit = {}): Promise<T> {
  const method = options.method?.toUpperCase() ?? "GET";
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.body) headers.set("Content-Type", "application/json");
  if (method !== "GET" && method !== "HEAD") {
    if (!xsrfToken()) await csrfCookie();
    headers.set("X-XSRF-TOKEN", xsrfToken());
  }
  let response: Response;
  try {
    response = await fetch(`${API_ORIGIN}/api/v1${path}`, { ...options, headers, credentials: "include", cache: "no-store" });
  } catch (error) {
    if (error instanceof DOMException && error.name === "AbortError") throw error;
    throw new ApiError(0, "NETWORK_ERROR", "The server could not be reached. Please try again.");
  }
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    if (response.status === 401 && typeof window !== "undefined") window.dispatchEvent(new Event("leadova:unauthenticated"));
    const error = payload.error ?? {};
    throw new ApiError(response.status, error.code ?? "REQUEST_FAILED", error.message ?? "The request failed.", error.fields);
  }
  return payload as T;
}
