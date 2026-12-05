"use client";

import Image from "next/image";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Bell, LogOut } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import {
  clearCurrentUserCache,
  fetchCurrentUser,
  getCachedCurrentUser,
} from "@/lib/current-user";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

const roleLabels: Record<string, string> = {
  admin_modul: "Admin Modul Humas",
  humas_yayasan: "Humas Yayasan",
  humas_unit: "Humas Unit",
  kepala_sekolah: "Kepala Sekolah",
  ketua_yayasan: "Ketua Yayasan",
  staf_internal: "Guru / Staf / PIC",
};

type UserInfo = {
  id: number;
  name: string;
  email: string;
  role: string;
  roles: string[];
  unit_id: number | null;
  is_yayasan_scope: boolean;
  permissions: string[];
};

export default function GlobalTopBar() {
  const pathname = usePathname();
  const router = useRouter();
  const { getUnitName } = useMdmUnits();

  const [user, setUser] = useState<UserInfo | null>(() => getCachedCurrentUser());
  const [loggingOut, setLoggingOut] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);
  const [notifs, setNotifs] = useState<
    Array<{ id: number; judul: string; pesan: string; url: string | null; is_read: boolean }>
  >([]);
  const [unreadCount, setUnreadCount] = useState(0);

  const isAuthPage = pathname === "/login" || pathname.startsWith("/publik");

  const loadNotif = async () => {
    try {
      const r = await fetch(`${API}/api/notifikasi`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (r.ok) {
        const d = await r.json();
        setNotifs(d.data ?? []);
        setUnreadCount(d.unread_count ?? 0);
      }
    } catch {}
  };

  useEffect(() => {
    if (isAuthPage) return;

    let active = true;

    fetchCurrentUser().then((data) => {
      if (!active) return;
      if (data) {
        setUser(data);
        if ((data.permissions ?? []).includes("notifikasi.view")) {
          loadNotif();
        }
      } else {
        setUser(null);
      }
    });

    const intervalId = setInterval(() => {
      const current = getCachedCurrentUser();
      if (current?.permissions?.includes("notifikasi.view")) {
        loadNotif();
      }
    }, 60000);

    return () => {
      active = false;
      clearInterval(intervalId);
    };
  }, [isAuthPage]);

  if (isAuthPage || !user) return null;

  async function handleLogout() {
    setLoggingOut(true);
    try {
      const xsrfCookie = document.cookie
        .split("; ")
        .find((row) => row.startsWith("XSRF-TOKEN="));

      const xsrfToken = xsrfCookie
        ? decodeURIComponent(xsrfCookie.substring("XSRF-TOKEN=".length))
        : "";

      await fetch(`${API}/logout`, {
        method: "POST",
        credentials: "include",
        headers: {
          Accept: "application/json",
          "X-XSRF-TOKEN": xsrfToken,
        },
      });

      clearCurrentUserCache();
      setUser(null);
      setNotifs([]);
      setUnreadCount(0);
      router.replace("/login");
      router.refresh();
    } catch {
      setLoggingOut(false);
    }
  }

  const roleKey = user?.roles?.[0] || user?.role || "";
  const roleName = roleLabels[roleKey] || roleKey || "Pengguna";
  const initial = user?.name?.charAt(0).toUpperCase() || "?";
  const isAdminModul = roleKey === "admin_modul";
  const canViewNotif = user?.permissions?.includes("notifikasi.view");

  return (
    <header className="sticky top-0 z-40 w-full border-b border-slate-200 bg-white/95 backdrop-blur px-4 py-3 sm:px-6 lg:px-8">
      <div className="flex items-center justify-between gap-4">
        <Link href="/" className="flex items-center gap-2.5 text-slate-900">
          <Image
            src="/images/logo-putra-harapan.png"
            alt="Logo Yayasan Putra Harapan"
            width={36}
            height={36}
            className="h-9 w-9 shrink-0 object-contain"
            priority
          />
          <div className="leading-tight">
            <span className="block text-sm font-bold text-slate-900">Modul Humas</span>
            <span className="block text-[11px] text-slate-500">Yayasan Putra Harapan</span>
          </div>
        </Link>

        <div className="flex items-center gap-3 sm:gap-4">
          {/* Notifikasi In-App */}
          {canViewNotif && (
            <div className="relative">
              <button
                type="button"
                onClick={() => setNotifOpen((o) => !o)}
                className="relative rounded-lg border border-slate-200 p-2 text-slate-600 hover:bg-slate-100"
                title="Notifikasi"
              >
                <Bell className="h-4 w-4" strokeWidth={1.75} />
                {unreadCount > 0 && (
                  <span className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">
                    {unreadCount}
                  </span>
                )}
              </button>

              {notifOpen && (
                <div className="absolute right-0 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-3 shadow-lg z-50">
                  <div className="mb-2 flex items-center justify-between border-b border-slate-100 pb-2 text-xs">
                    <span className="font-semibold text-slate-800">Notifikasi</span>
                    {unreadCount > 0 && (
                      <button
                        type="button"
                        onClick={async () => {
                          const xsrf = document.cookie
                            .split("; ")
                            .find((r) => r.startsWith("XSRF-TOKEN="));
                          const xsrfToken = xsrf
                            ? decodeURIComponent(xsrf.substring("XSRF-TOKEN=".length))
                            : "";
                          await fetch(`${API}/api/notifikasi/baca-semua`, {
                            method: "PUT",
                            credentials: "include",
                            headers: {
                              Accept: "application/json",
                              "X-XSRF-TOKEN": xsrfToken,
                            },
                          });
                          loadNotif();
                        }}
                        className="text-blue-600 hover:underline font-medium"
                      >
                        Tandai semua dibaca
                      </button>
                    )}
                  </div>
                  <div className="max-h-60 space-y-1.5 overflow-y-auto">
                    {notifs.length === 0 ? (
                      <p className="py-4 text-center text-xs text-slate-400">Belum ada notifikasi.</p>
                    ) : (
                      notifs.slice(0, 8).map((n) => (
                        <Link
                          key={n.id}
                          href={n.url || "/"}
                          onClick={() => setNotifOpen(false)}
                          className={`block rounded-lg p-2 text-xs hover:bg-slate-50 ${
                            n.is_read ? "text-slate-500" : "bg-blue-50/70 font-medium text-slate-800"
                          }`}
                        >
                          <p className="truncate font-semibold">{n.judul}</p>
                          <p className="truncate text-[11px] text-slate-500">{n.pesan}</p>
                        </Link>
                      ))
                    )}
                  </div>
                </div>
              )}
            </div>
          )}

          {/* Profil Akun Tetap di Atas */}
          <div className="flex items-center gap-3">
            <div className="hidden text-right sm:block">
              <p className="text-sm font-semibold text-slate-800 leading-tight">
                {user?.name || "Memuat..."}
              </p>
              <div className="mt-0.5 flex items-center justify-end gap-1.5">
                <span className="text-[11px] text-slate-500">{roleName}</span>
                {user && (
                  <span
                    className={`rounded px-1.5 py-0.5 text-[10px] font-semibold ${
                      isAdminModul
                        ? "bg-slate-800 text-white"
                        : user.is_yayasan_scope
                          ? "bg-indigo-100 text-indigo-700"
                          : "bg-emerald-100 text-emerald-700"
                    }`}
                  >
                    {isAdminModul
                      ? "Admin Sistem"
                      : user.is_yayasan_scope
                        ? "Yayasan"
                        : getUnitName(user.unit_id, "Unit")}
                  </span>
                )}
              </div>
            </div>

            <div
              className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-bold text-white"
              title={user?.name || "Pengguna"}
            >
              {initial}
            </div>

            <button
              type="button"
              onClick={handleLogout}
              disabled={loggingOut}
              className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 disabled:opacity-50"
            >
              <LogOut className="h-3.5 w-3.5" strokeWidth={1.75} />
              <span className="hidden sm:inline">{loggingOut ? "Keluar..." : "Logout"}</span>
            </button>
          </div>
        </div>
      </div>
    </header>
  );
}
