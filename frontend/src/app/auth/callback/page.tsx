"use client";

import { Suspense, useEffect } from "react";
import { useSearchParams } from "next/navigation";
import { Loader2, ShieldCheck } from "lucide-react";
import { getBackendUrl } from "@/lib/sso";

function CallbackRedirector() {
  const searchParams = useSearchParams();

  useEffect(() => {
    const backendUrl = getBackendUrl();
    const qs = searchParams.toString();
    const target = `${backendUrl}/auth/callback${qs ? `?${qs}` : ""}`;
    window.location.replace(target);
  }, [searchParams]);

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-gradient-to-b from-[#f7fbff] to-[#e4eef9] px-4 text-center">
      <div className="w-full max-w-sm rounded-3xl border border-slate-200/80 bg-white p-8 shadow-lg">
        <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-[#0f2b4c]/10 text-[#0f2b4c]">
          <ShieldCheck className="h-6 w-6" />
        </div>
        <h1 className="text-lg font-bold text-[#0f2b4c]">Menghubungkan Sesi SSO</h1>
        <p className="mt-2 text-sm text-slate-600">
          Sedang memverifikasi akun Yayasan Putra Harapan dan menyiapkan akses Modul Humas...
        </p>
        <div className="mt-6 flex items-center justify-center gap-2 text-xs font-medium text-[#1d4f8a]">
          <Loader2 className="h-4 w-4 animate-spin" />
          <span>Mohon tunggu sebentar</span>
        </div>
      </div>
    </div>
  );
}

export default function SsoCallbackPage() {
  return (
    <Suspense
      fallback={
        <div className="flex min-h-screen items-center justify-center bg-[#f7fbff] text-sm text-slate-600">
          Memproses autentikasi SSO...
        </div>
      }
    >
      <CallbackRedirector />
    </Suspense>
  );
}
