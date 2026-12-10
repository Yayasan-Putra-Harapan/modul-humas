"use client";

import { Suspense, useEffect, useRef, useState } from "react";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import {
  AlertCircle,
  ArrowRight,
  CheckCircle2,
  Eye,
  EyeOff,
  Handshake,
  Loader2,
  Lock,
  Megaphone,
  MessageCircle,
  Newspaper,
  ShieldCheck,
  User,
} from "lucide-react";
import { setCurrentUserCache } from "@/lib/current-user";
import { fetchSsoStatus, getBackendUrl } from "@/lib/sso";

// Kalimat yang berganti otomatis di panel kiri
const TAGLINES = [
  "Menghubungkan sekolah dengan orang tua.",
  "Mendengar setiap masukan, menindaklanjuti dengan cepat.",
  "Merajut relasi dengan mitra dan stakeholder.",
  "Satu pintu untuk semua komunikasi yayasan.",
];

// Ikon yang mengorbit di sekitar logo (durasi detik, offset awal detik)
const ORBIT_ITEMS = [
  { Icon: MessageCircle, duration: 28, offset: 0, ring: "h-[250px] w-[250px]" },
  { Icon: Megaphone, duration: 28, offset: 14, ring: "h-[250px] w-[250px]" },
  { Icon: Handshake, duration: 20, offset: 0, ring: "h-[190px] w-[190px]" },
  { Icon: Newspaper, duration: 20, offset: 10, ring: "h-[190px] w-[190px]" },
];

function LoginPageContent() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const cardRef = useRef<HTMLDivElement | null>(null);

  const [login, setLogin] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [focusedField, setFocusedField] = useState<"login" | "password" | null>(
    null
  );
  const [capsLock, setCapsLock] = useState(false);
  const [loading, setLoading] = useState(false);
  const [success, setSuccess] = useState(false);
  const [error, setError] = useState("");
  const [errorKey, setErrorKey] = useState(0);
  const [ssoEnabled, setSsoEnabled] = useState(false);
  const [ssoRedirectUrl, setSsoRedirectUrl] = useState("");
  const [ssoChecking, setSsoChecking] = useState(false);

  const [greeting, setGreeting] = useState("Selamat datang");
  const [taglineIndex, setTaglineIndex] = useState(0);

  const ssoErrorParam = searchParams.get("sso_error");
  const autoSsoParam = searchParams.get("auto_sso");
  const localParam = searchParams.get("local");

  useEffect(() => {
    if (ssoErrorParam) {
      setError(ssoErrorParam);
      setErrorKey((prev) => prev + 1);
    }
  }, [ssoErrorParam]);

  useEffect(() => {
    let active = true;
    const shouldAutoRedirect = autoSsoParam === "1" && localParam !== "1" && !ssoErrorParam;
    if (shouldAutoRedirect) {
      setSsoChecking(true);
    }

    fetchSsoStatus().then((status) => {
      if (!active) return;
      setSsoEnabled(status.enabled);
      setSsoRedirectUrl(status.redirect_url);

      if (shouldAutoRedirect && status.enabled) {
        window.location.replace(status.redirect_url);
        return;
      }
      setSsoChecking(false);
    });

    return () => {
      active = false;
    };
  }, [autoSsoParam, localParam, ssoErrorParam]);

  // Efek tilt 3D halus + posisi sorotan cahaya pada kartu
  const [tilt, setTilt] = useState({ rx: 0, ry: 0, gx: 50, gy: 50 });

  // Sapaan sesuai jam (dihitung di client agar tidak bentrok saat hydration)
  useEffect(() => {
    const hour = new Date().getHours();
    if (hour < 11) setGreeting("Selamat pagi");
    else if (hour < 15) setGreeting("Selamat siang");
    else if (hour < 18) setGreeting("Selamat sore");
    else setGreeting("Selamat malam");
  }, []);

  // Ganti kalimat tagline tiap 3,5 detik
  useEffect(() => {
    const timer = setInterval(() => {
      setTaglineIndex((prev) => (prev + 1) % TAGLINES.length);
    }, 3500);
    return () => clearInterval(timer);
  }, []);

  const handleMouseMove = (e: React.MouseEvent<HTMLDivElement>) => {
    const el = cardRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const px = (e.clientX - rect.left) / rect.width;
    const py = (e.clientY - rect.top) / rect.height;
    setTilt({
      rx: (0.5 - py) * 3.2,
      ry: (px - 0.5) * 3.2,
      gx: px * 100,
      gy: py * 100,
    });
  };

  const handleMouseLeave = () => {
    setTilt({ rx: 0, ry: 0, gx: 50, gy: 50 });
  };

  const handlePasswordKey = (e: React.KeyboardEvent<HTMLInputElement>) => {
    setCapsLock(e.getModifierState("CapsLock"));
  };

  function showError(message: string) {
    setError(message);
    setErrorKey((prev) => prev + 1); // memicu animasi getar tiap error baru
  }

  async function handleLogin(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();

    setLoading(true);
    setError("");

    const backendUrl = getBackendUrl();

    try {
      // 1. Meminta CSRF cookie.
      const csrfResponse = await fetch(`${backendUrl}/sanctum/csrf-cookie`, {
        method: "GET",
        credentials: "include",
        headers: {
          Accept: "application/json",
        },
      });

      if (!csrfResponse.ok) {
        throw new Error("Gagal mendapatkan CSRF cookie.");
      }

      // 2. Mengambil XSRF token.
      const xsrfCookie = document.cookie
        .split("; ")
        .find((cookie) => cookie.startsWith("XSRF-TOKEN="));

      if (!xsrfCookie) {
        throw new Error("Cookie keamanan tidak ditemukan.");
      }

      const xsrfToken = decodeURIComponent(
        xsrfCookie.substring("XSRF-TOKEN=".length)
      );

      // 3. Mengirim data login ke Laravel.
      const response = await fetch(`${backendUrl}/login`, {
        method: "POST",
        credentials: "include",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-XSRF-TOKEN": xsrfToken,
        },
        body: JSON.stringify({
          login,
          password,
        }),
      });

      if (!response.ok) {
        const data = await response.json();

        throw new Error(
          data.errors?.login?.[0] ||
            data.message ||
            "Username atau password tidak sesuai."
        );
      }

      // 4. Mengambil informasi pengguna setelah login.
      const userResponse = await fetch(`${backendUrl}/api/user`, {
        method: "GET",
        credentials: "include",
        headers: {
          Accept: "application/json",
        },
      });

      if (!userResponse.ok) {
        throw new Error("Gagal mengambil informasi pengguna.");
      }

      const userData = await userResponse.json();
      setCurrentUserCache(userData);

      // 5. Tampilkan status berhasil sebentar sebelum pindah halaman.
      setSuccess(true);
      setTimeout(() => {
        router.replace("/");
        router.refresh();
      }, 700);
    } catch (err) {
      if (
        err instanceof TypeError &&
        err.message.toLowerCase().includes("fetch")
      ) {
        showError(
          `Tidak dapat terhubung ke server backend (${backendUrl}). Pastikan server Laravel (port 8000) dan MySQL sedang berjalan.`
        );
      } else {
        showError(
          err instanceof Error ? err.message : "Terjadi kesalahan saat login."
        );
      }
    } finally {
      setLoading(false);
    }
  }

  return (
    <main className="relative flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-b from-[#f7fbff] to-[#e4eef9] px-4 py-10 text-slate-900">
      {/* Background halus: dua cahaya blur + titik-titik tipis */}
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -top-40 -left-32 h-[460px] w-[460px] rounded-full bg-[#76c6f0]/25 blur-3xl"
      />
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -right-32 -bottom-40 h-[480px] w-[480px] rounded-full bg-[#1d4f8a]/15 blur-3xl"
      />
      <div
        aria-hidden="true"
        className="pointer-events-none absolute inset-0 opacity-[0.18]"
        style={{
          backgroundImage:
            "radial-gradient(rgba(15,43,76,0.35) 1px, transparent 1px)",
          backgroundSize: "28px 28px",
          maskImage:
            "radial-gradient(ellipse at center, transparent 35%, black 90%)",
          WebkitMaskImage:
            "radial-gradient(ellipse at center, transparent 35%, black 90%)",
        }}
      />

      {/* Keyframes khusus halaman login */}
      <style>{`
        @keyframes lg-orbit { to { transform: rotate(360deg); } }
        @keyframes lg-orbit-rev { to { transform: rotate(-360deg); } }
        @keyframes lg-shake {
          0%, 100% { transform: translateX(0); }
          20% { transform: translateX(-6px); }
          40% { transform: translateX(6px); }
          60% { transform: translateX(-4px); }
          80% { transform: translateX(4px); }
        }
        @keyframes lg-fade-up {
          from { opacity: 0; transform: translateY(8px); }
          to { opacity: 1; transform: translateY(0); }
        }
        @keyframes lg-float {
          0%, 100% { transform: translateY(0); }
          50% { transform: translateY(-6px); }
        }
      `}</style>

      {/* Panggung perspektif */}
      <div
        className="relative z-10 w-full max-w-[920px]"
        style={{ perspective: "1400px" }}
      >
        <div
          ref={cardRef}
          onMouseMove={handleMouseMove}
          onMouseLeave={handleMouseLeave}
          style={{
            transform: `rotateX(${tilt.rx}deg) rotateY(${tilt.ry}deg)`,
          }}
          className="relative grid overflow-hidden rounded-[28px] border border-white/80 bg-white shadow-[0_30px_80px_-20px_rgba(15,43,76,0.35)] transition-transform duration-200 ease-out md:grid-cols-12"
        >
          {/* Sorotan cahaya mengikuti kursor */}
          <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 z-20"
            style={{
              background: `radial-gradient(460px circle at ${tilt.gx}% ${tilt.gy}%, rgba(118,198,240,0.12), transparent 65%)`,
            }}
          />

          {/* Sayap kiri: logo + ikon mengorbit */}
          <div className="relative flex flex-col items-center justify-center overflow-hidden bg-gradient-to-br from-[#0c2440] via-[#133863] to-[#1f5c99] px-8 py-10 text-center text-white md:col-span-5 md:py-12">
            <div className="relative flex h-[290px] w-[290px] items-center justify-center">
              {/* Lingkaran orbit */}
              <div
                aria-hidden="true"
                className="absolute h-[250px] w-[250px] rounded-full border border-dashed border-white/20"
              />
              <div
                aria-hidden="true"
                className="absolute h-[190px] w-[190px] rounded-full border border-white/15"
              />

              {/* Ikon yang mengorbit; berhenti sejenak saat user mengetik password */}
              {ORBIT_ITEMS.map(({ Icon, duration, offset, ring }, idx) => (
                <div
                  key={idx}
                  aria-hidden="true"
                  className={`absolute ${ring}`}
                  style={{
                    animation: `lg-orbit ${duration}s linear infinite`,
                    animationDelay: `-${offset}s`,
                    animationPlayState:
                      focusedField === "password" ? "paused" : "running",
                  }}
                >
                  <div
                    className="absolute -top-[18px] left-1/2 -ml-[18px] flex h-9 w-9 items-center justify-center rounded-full bg-white/15 text-[#bfe7fb] ring-1 ring-white/25 backdrop-blur-sm"
                    style={{
                      animation: `lg-orbit-rev ${duration}s linear infinite`,
                      animationDelay: `-${offset}s`,
                      animationPlayState:
                        focusedField === "password" ? "paused" : "running",
                    }}
                  >
                    <Icon className="h-4 w-4" strokeWidth={1.9} />
                  </div>
                </div>
              ))}

              {/* Logo di tengah dengan halo reaktif */}
              <div
                className="relative flex items-center justify-center"
                style={{ animation: "lg-float 5s ease-in-out infinite" }}
              >
                <div
                  aria-hidden="true"
                  className={`absolute h-36 w-36 rounded-2xl border transition-all duration-500 ${
                    focusedField === "password"
                      ? "rotate-45 scale-105 border-[#76c6f0]/80 shadow-[0_0_28px_rgba(118,198,240,0.4)]"
                      : focusedField === "login"
                      ? "rotate-[22.5deg] scale-105 border-white/60"
                      : "rotate-12 border-white/25"
                  }`}
                />
                <div className="relative z-10 flex h-28 w-28 items-center justify-center rounded-full bg-white p-2 shadow-[0_18px_40px_rgba(0,0,0,0.38)] ring-4 ring-white/25">
                  <Image
                    src="/images/logo-putra-harapan.png"
                    alt="Logo Yayasan Putra Harapan"
                    width={104}
                    height={104}
                    priority
                    className="h-full w-full object-contain drop-shadow-sm"
                  />
                </div>
              </div>
            </div>

            {/* Identitas */}
            <div className="relative z-10 mt-4">
              <p className="text-[11px] font-semibold tracking-[0.22em] text-[#8fd6fb] uppercase">
                Lembaga Pengembangan Anak
              </p>
              <h1 className="mt-2 text-2xl font-bold tracking-tight text-white">
                Yayasan Putra Harapan
              </h1>
              <div className="mx-auto mt-3 flex w-fit items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3.5 py-1 text-xs font-medium text-sky-100">
                <span className="h-1.5 w-1.5 rounded-full bg-[#76c6f0]" />
                <span>Modul Humas</span>
              </div>

              {/* Tagline berganti otomatis */}
              <p
                key={taglineIndex}
                className="mx-auto mt-5 min-h-[40px] max-w-[240px] text-sm leading-relaxed text-sky-100/90"
                style={{ animation: "lg-fade-up 0.6s ease-out" }}
              >
                {TAGLINES[taglineIndex]}
              </p>
            </div>
          </div>

          {/* Sayap kanan: form login */}
          <div className="relative z-10 flex flex-col justify-center bg-white px-7 py-10 sm:px-11 md:col-span-7 md:py-12">
            <div className="mb-8">
              <div className="flex items-center gap-2 text-xs font-semibold tracking-wider text-[#1d4f8a] uppercase">
                <span className="inline-block h-1.5 w-5 rounded-full bg-[#4eaee6]" />
                <span>Portal Masuk</span>
              </div>
              <h2 className="mt-2.5 text-2xl font-bold tracking-tight text-slate-900">
                {greeting} 👋
              </h2>
              <p className="mt-1 text-sm text-slate-500">
                Masuk ke Modul Humas Yayasan Putra Harapan
              </p>
            </div>

            {ssoChecking ? (
              <div className="mb-5 flex items-center justify-center gap-2.5 rounded-2xl border border-[#76c6f0]/50 bg-[#f0f7ff] px-4 py-4 text-sm font-medium text-[#0f2b4c]">
                <Loader2 className="h-4 w-4 animate-spin text-[#1d4f8a]" />
                <span>Menghubungkan ke SSO Yayasan Putra Harapan...</span>
              </div>
            ) : ssoEnabled && (
              <div className="mb-6">
                <a
                  href={ssoRedirectUrl}
                  className="group relative flex w-full items-center justify-center gap-2.5 overflow-hidden rounded-xl bg-[#0f2b4c] px-5 py-3.5 text-sm font-semibold text-white shadow-[0_12px_24px_-8px_rgba(15,43,76,0.55)] transition-all hover:bg-[#1d4f8a]"
                >
                  <ShieldCheck className="h-4 w-4 text-[#76c6f0]" />
                  <span>Masuk dengan SSO Yayasan</span>
                  <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
                </a>
                <p className="mt-2 text-center text-xs text-slate-500">
                  Guru, staf, PIC kegiatan, dan Humas cukup login 1 akun dari portal SSO Yayasan.
                </p>
                <div className="mt-5 flex items-center gap-3">
                  <div className="h-px flex-1 bg-slate-200" />
                  <span className="text-[11px] font-medium tracking-wider text-slate-400 uppercase">
                    Atau Admin Modul / Kredensial MDM
                  </span>
                  <div className="h-px flex-1 bg-slate-200" />
                </div>
              </div>
            )}

            <form onSubmit={handleLogin} className="space-y-5">
              <div>
                <label
                  htmlFor="login"
                  className="mb-1.5 block text-xs font-semibold tracking-wide text-slate-600 uppercase"
                >
                  Username atau Email
                </label>
                <div className="group relative">
                  <User
                    className={`pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 transition-colors ${
                      focusedField === "login"
                        ? "text-[#1d4f8a]"
                        : "text-slate-400"
                    }`}
                    strokeWidth={1.9}
                  />
                  <input
                    id="login"
                    type="text"
                    value={login}
                    onChange={(e) => setLogin(e.target.value)}
                    onFocus={() => setFocusedField("login")}
                    onBlur={() => setFocusedField(null)}
                    placeholder="Masukkan username atau email"
                    autoComplete="username"
                    required
                    className="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3.5 pr-4 pl-10 text-sm text-slate-900 transition-all outline-none placeholder:text-slate-400 focus:border-[#3999d6] focus:bg-white focus:ring-4 focus:ring-[#76c6f0]/25"
                  />
                </div>
              </div>

              <div>
                <label
                  htmlFor="password"
                  className="mb-1.5 block text-xs font-semibold tracking-wide text-slate-600 uppercase"
                >
                  Password
                </label>
                <div className="group relative">
                  <Lock
                    className={`pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 transition-colors ${
                      focusedField === "password"
                        ? "text-[#1d4f8a]"
                        : "text-slate-400"
                    }`}
                    strokeWidth={1.9}
                  />
                  <input
                    id="password"
                    type={showPassword ? "text" : "password"}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    onFocus={() => setFocusedField("password")}
                    onBlur={() => {
                      setFocusedField(null);
                      setCapsLock(false);
                    }}
                    onKeyDown={handlePasswordKey}
                    onKeyUp={handlePasswordKey}
                    placeholder="Masukkan password"
                    autoComplete="current-password"
                    required
                    className="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3.5 pr-11 pl-10 text-sm text-slate-900 transition-all outline-none placeholder:text-slate-400 focus:border-[#3999d6] focus:bg-white focus:ring-4 focus:ring-[#76c6f0]/25"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((prev) => !prev)}
                    aria-label={
                      showPassword
                        ? "Sembunyikan password"
                        : "Tampilkan password"
                    }
                    className="absolute top-1/2 right-3 -translate-y-1/2 rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                  >
                    {showPassword ? (
                      <EyeOff className="h-4 w-4" />
                    ) : (
                      <Eye className="h-4 w-4" />
                    )}
                  </button>
                </div>

                {/* Peringatan Caps Lock */}
                {capsLock && (
                  <p
                    className="mt-2 flex items-center gap-1.5 text-xs font-medium text-amber-600"
                    style={{ animation: "lg-fade-up 0.25s ease-out" }}
                  >
                    <AlertCircle className="h-3.5 w-3.5" />
                    Caps Lock sedang aktif
                  </p>
                )}
              </div>

              {error && (
                <div
                  key={errorKey}
                  role="alert"
                  style={{ animation: "lg-shake 0.4s ease-in-out" }}
                  className="flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs leading-relaxed text-red-700"
                >
                  <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  <span>{error}</span>
                </div>
              )}

              <button
                type="submit"
                disabled={loading || success}
                className={`group relative flex w-full items-center justify-center gap-2 overflow-hidden rounded-xl px-5 py-3.5 text-sm font-semibold text-white shadow-[0_12px_24px_-8px_rgba(15,43,76,0.55)] transition-all disabled:cursor-not-allowed ${
                  success
                    ? "bg-emerald-600"
                    : "bg-[#0f2b4c] hover:bg-[#1d4f8a] disabled:opacity-60"
                }`}
              >
                <span
                  aria-hidden="true"
                  className="pointer-events-none absolute inset-0 -translate-x-full bg-gradient-to-r from-transparent via-white/15 to-transparent transition-transform duration-700 group-hover:translate-x-full"
                />
                {success ? (
                  <>
                    <CheckCircle2 className="h-4 w-4" />
                    <span>Berhasil, mengalihkan...</span>
                  </>
                ) : loading ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    <span>Memproses...</span>
                  </>
                ) : (
                  <>
                    <span>Masuk</span>
                    <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
                  </>
                )}
              </button>
            </form>

            <p className="mt-8 border-t border-slate-100 pt-5 text-center text-xs text-slate-400">
              Modul Humas · Yayasan Putra Harapan
            </p>
          </div>
        </div>
      </div>
    </main>
  );
}

export default function LoginPage() {
  return (
    <Suspense
      fallback={
        <main className="flex min-h-screen items-center justify-center bg-[#f7fbff] text-sm text-slate-600">
          Memuat halaman login...
        </main>
      }
    >
      <LoginPageContent />
    </Suspense>
  );
}
