"use client";

export type SsoStatus = {
  enabled: boolean;
  redirect_url: string;
};

export function getBackendUrl(): string {
  if (process.env.NEXT_PUBLIC_API_URL) {
    return process.env.NEXT_PUBLIC_API_URL;
  }
  if (typeof window !== "undefined" && window.location.hostname === "127.0.0.1") {
    return "http://127.0.0.1:8000";
  }
  return "http://localhost:8000";
}

export async function fetchSsoStatus(): Promise<SsoStatus> {
  const backendUrl = getBackendUrl();
  try {
    const res = await fetch(`${backendUrl}/api/auth/sso/status`, {
      method: "GET",
      credentials: "include",
      headers: { Accept: "application/json" },
    });

    if (!res.ok) {
      return { enabled: false, redirect_url: `${backendUrl}/auth/redirect` };
    }

    const json = (await res.json()) as Partial<SsoStatus>;
    return {
      enabled: Boolean(json.enabled),
      redirect_url: json.redirect_url || `${backendUrl}/auth/redirect`,
    };
  } catch {
    return { enabled: false, redirect_url: `${backendUrl}/auth/redirect` };
  }
}
