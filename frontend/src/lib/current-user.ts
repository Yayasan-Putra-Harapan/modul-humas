"use client";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

export type CurrentUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  roles: string[];
  unit_id: number | null;
  is_yayasan_scope: boolean;
  is_unit_scope: boolean;
  permissions: string[];
};

const CACHE_TTL_MS = 5 * 60 * 1000;

let cachedUser: CurrentUser | null = null;
let cachedAt = 0;
let inFlightRequest: Promise<{ status: number; user: CurrentUser | null }> | null = null;

export function getCachedCurrentUser(): CurrentUser | null {
  if (!cachedUser) return null;
  if (Date.now() - cachedAt > CACHE_TTL_MS) {
    cachedUser = null;
    cachedAt = 0;
    return null;
  }
  return cachedUser;
}

export function setCurrentUserCache(user: CurrentUser | null) {
  cachedUser = user;
  cachedAt = user ? Date.now() : 0;
}

export function clearCurrentUserCache() {
  cachedUser = null;
  cachedAt = 0;
  inFlightRequest = null;
}

/**
 * Mengambil profil user aktif dengan deduplikasi request paralel dan cache sesi singkat,
 * sehingga topbar, sidebar, dan halaman tidak memanggil /api/user berulang kali.
 */
export async function fetchCurrentUserWithStatus(
  forceRefresh = false
): Promise<{ status: number; user: CurrentUser | null }> {
  if (!forceRefresh) {
    const existing = getCachedCurrentUser();
    if (existing) {
      return { status: 200, user: existing };
    }
    if (inFlightRequest) {
      return inFlightRequest;
    }
  }

  const request = (async () => {
    try {
      const response = await fetch(`${API}/api/user`, {
        method: "GET",
        credentials: "include",
        headers: { Accept: "application/json" },
      });

      if (!response.ok) {
        if (response.status === 401) {
          clearCurrentUserCache();
        }
        return { status: response.status, user: null };
      }

      const data = (await response.json()) as CurrentUser;
      setCurrentUserCache(data);
      return { status: 200, user: data };
    } catch {
      return { status: 0, user: null };
    } finally {
      inFlightRequest = null;
    }
  })();

  inFlightRequest = request;
  return request;
}

export async function fetchCurrentUser(forceRefresh = false): Promise<CurrentUser | null> {
  const { user } = await fetchCurrentUserWithStatus(forceRefresh);
  return user;
}
