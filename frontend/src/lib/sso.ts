"use client";

import { getApiBase } from "@/lib/api";

export type SsoStatus = {
  enabled: boolean;
  redirect_url: string;
};

export const getBackendUrl = getApiBase;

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
