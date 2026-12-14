"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState, useSyncExternalStore } from "react";
import { useRouter } from "next/navigation";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal, formatTanggalWaktu } from "@/lib/format-date";
import {
  clearCurrentUserCache,
  fetchCurrentUserWithStatus,
  getCachedCurrentUser,
} from "@/lib/current-user";
import {
  MessagesSquare,
  Inbox,
  CalendarCheck,
  Megaphone,
  CheckCircle2,
  ArrowRight,
  Clock,
  Users,
  UserCheck,
  UserPlus,
  Database,
  ShieldCheck,
  KeyRound,
  ClipboardCheck,
} from "lucide-react";
import { API } from "@/lib/api";

type User = {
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

type AdminRecentUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  unit_id: number | null;
  akses_aktif: boolean;
  created_at: string;
};

type DashboardData = {
  summary?: {
    total_interaksi: number;
    masukan_baru: number;
    total_masukan: number;
    kegiatan_aktif: number;
    total_publikasi: number;
    publikasi_menunggu: number;
    total_respon_survei?: number;
    rata_rata_survei?: number | null;
  };
  recent?: {
    interaksi?: Array<{
      id: number;
      topik_interaksi: string;
      jenis_interaksi: string;
      tanggal_interaksi: string;
    }>;
  };
  admin_summary?: {
    mdm_online: boolean;
    total_karyawan_mdm: number;
    total_unit_mdm: number;
    total_akun_terdaftar: number;
    akun_aktif: number;
    akun_nonaktif: number;
    belum_punya_akun: number;
    distribusi_role: Record<string, number>;
    recent_users: AdminRecentUser[];
  };
  pic_summary?: {
    total_tugas_pic: number;
    menunggu_persetujuan: number;
    siap_dilaksanakan: number;
    selesai: number;
    total_laporan_saya: number;
    tugas_terbaru: Array<{
      id: number;
      nama_kegiatan: string;
      lingkup: string;
      unit_pengaju_id: number | null;
      tanggal_mulai: string;
      tanggal_selesai: string | null;
      status: string;
      keputusan_evaluasi: string | null;
    }>;
  };
};

const roleLabels: Record<string, string> = {
  admin_modul: "Admin Modul Humas",
  humas_yayasan: "Humas Yayasan",
  humas_unit: "Humas Unit",
  kepala_sekolah: "Kepala Sekolah",
  ketua_yayasan: "Ketua Yayasan",
  staf_internal: "Guru / Staf / PIC",
};

function subscribeNoop() {
  return () => {};
}

function getSapaanSnapshot() {
  const jam = new Date().getHours();
  return jam < 11 ? "Selamat pagi" : jam < 15 ? "Selamat siang" : jam < 18 ? "Selamat sore" : "Selamat malam";
}

function getTanggalHariIniSnapshot() {
  return new Date().toLocaleDateString("id-ID", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });
}

export default function Home() {
  const router = useRouter();
  const { getUnitName } = useMdmUnits();

  const [user, setUser] = useState<User | null>(() => getCachedCurrentUser());
  const [dashboardData, setDashboardData] = useState<DashboardData | null>(null);
  const sapaan = useSyncExternalStore(subscribeNoop, getSapaanSnapshot, () => "Selamat datang");
  const tanggalHariIni = useSyncExternalStore(subscribeNoop, getTanggalHariIniSnapshot, () => "");

  useEffect(() => {
    let active = true;

    async function loadDashboard() {
      try {
        const [userResult, dashRes] = await Promise.all([
          fetchCurrentUserWithStatus(),
          fetch(`${API}/api/dashboard`, {
            method: "GET",
            credentials: "include",
            headers: { Accept: "application/json" },
          }),
        ]);

        if (!active) return;

        if (userResult.status === 401 || dashRes.status === 401) {
          clearCurrentUserCache();
          router.replace("/login");
          return;
        }

        if (!userResult.user) {
          throw new Error("Gagal mengambil data user.");
        }

        setUser(userResult.user);

        if (dashRes.ok) {
          const dashData = await dashRes.json();
          if (active) setDashboardData(dashData);
        }
      } catch (error) {
        console.error("Gagal memuat dashboard:", error);
      }
    }

    loadDashboard();

    return () => {
      active = false;
    };
  }, [router]);

  const roleKey = user?.roles?.[0] || user?.role || "";
  const isAdminModul = roleKey === "admin_modul";
  const isStafInternal = roleKey === "staf_internal";
  const isLeader =
    user?.roles?.includes("kepala_sekolah") ||
    user?.roles?.includes("ketua_yayasan");

  const adminSummary = dashboardData?.admin_summary;
  const picSummary = dashboardData?.pic_summary;

  const picCards = [
    {
      title: "Total Tugas PIC",
      value: picSummary?.total_tugas_pic ?? 0,
      note: "Kegiatan yang diamanahkan ke Anda",
      color: "text-slate-900",
      icon: ClipboardCheck,
      iconBg: "bg-slate-100 text-slate-700",
    },
    {
      title: "Siap Dilaksanakan",
      value: picSummary?.siap_dilaksanakan ?? 0,
      note: "Sudah disetujui pimpinan",
      color: "text-emerald-600",
      icon: CheckCircle2,
      iconBg: "bg-emerald-50 text-emerald-600",
    },
    {
      title: "Menunggu Persetujuan",
      value: picSummary?.menunggu_persetujuan ?? 0,
      note: "Sedang ditinjau pimpinan",
      color: "text-amber-600",
      icon: Clock,
      iconBg: "bg-amber-50 text-amber-600",
    },
    {
      title: "Laporan Internal Saya",
      value: picSummary?.total_laporan_saya ?? 0,
      note: "Dikirim ke Humas unit",
      color: "text-blue-600",
      icon: Inbox,
      iconBg: "bg-blue-50 text-blue-600",
    },
  ];

  const adminCards = [
    {
      title: "Karyawan Aktif MDM",
      value: adminSummary?.total_karyawan_mdm ?? 0,
      note: `${adminSummary?.total_unit_mdm ?? 0} unit pendidikan tersinkron`,
      color: "text-slate-900",
      icon: Users,
      iconBg: "bg-slate-100 text-slate-700",
    },
    {
      title: "Akun Terdaftar",
      value: adminSummary?.total_akun_terdaftar ?? 0,
      note: `${adminSummary?.akun_aktif ?? 0} aktif · ${adminSummary?.akun_nonaktif ?? 0} nonaktif`,
      color: "text-emerald-600",
      icon: UserCheck,
      iconBg: "bg-emerald-50 text-emerald-600",
    },
    {
      title: "Belum Punya Akses",
      value: adminSummary?.belum_punya_akun ?? 0,
      note: "Karyawan MDM belum didaftarkan",
      color: "text-amber-600",
      icon: UserPlus,
      iconBg: "bg-amber-50 text-amber-600",
    },
    {
      title: "Koneksi Master Data",
      value: adminSummary?.mdm_online ? "Online" : "Offline",
      note: adminSummary?.mdm_online ? "SSO & API MDM terhubung normal" : "Periksa koneksi ke server MDM",
      color: adminSummary?.mdm_online ? "text-blue-600" : "text-red-600",
      icon: Database,
      iconBg: adminSummary?.mdm_online ? "bg-blue-50 text-blue-600" : "bg-red-50 text-red-600",
    },
  ];

  const summaryCards = [
    {
      title: "Total Interaksi",
      value: dashboardData?.summary?.total_interaksi ?? "0",
      note: user?.is_yayasan_scope ? "Seluruh unit tercatat" : `${getUnitName(user?.unit_id, "Unit")} tercatat`,
      color: "text-slate-900",
      icon: MessagesSquare,
      iconBg: "bg-slate-100 text-slate-600",
    },
    {
      title: "Masukan Baru",
      value: dashboardData?.summary?.masukan_baru ?? "0",
      note: "Perlu ditindaklanjuti",
      color: "text-amber-600",
      icon: Inbox,
      iconBg: "bg-amber-50 text-amber-600",
    },
    {
      title: "Kegiatan Aktif",
      value: dashboardData?.summary?.kegiatan_aktif ?? "0",
      note: "Dalam perencanaan / proses",
      color: "text-blue-600",
      icon: CalendarCheck,
      iconBg: "bg-blue-50 text-blue-600",
    },
    {
      title: "Publikasi Menunggu",
      value: dashboardData?.summary?.publikasi_menunggu ?? "0",
      note: "Perlu persetujuan pimpinan",
      color: "text-purple-600",
      icon: Megaphone,
      iconBg: "bg-purple-50 text-purple-600",
    },
    {
      title: "Kepuasan Survei",
      value:
        dashboardData?.summary?.rata_rata_survei !== null &&
        dashboardData?.summary?.rata_rata_survei !== undefined
          ? `${dashboardData.summary.rata_rata_survei} / 5`
          : "-",
      note: `${dashboardData?.summary?.total_respon_survei ?? 0} respon survei terkumpul`,
      color: "text-emerald-600",
      icon: CheckCircle2,
      iconBg: "bg-emerald-50 text-emerald-600",
    },
  ];

  if (!user) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 px-4">
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3.5 text-sm font-medium text-slate-600 shadow-sm">
          <div className="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-slate-900" />
          <span>Memeriksa sesi...</span>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1">
        <div className="space-y-8 px-6 py-8 lg:px-8">
          <section className="hero-yayasan masuk-naik px-6 py-7 sm:px-8">
            <div className="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
              <div>
                <p className="text-xs font-medium uppercase tracking-[0.14em] text-[#e7d29a]">
                  {tanggalHariIni || "Halaman utama"}
                </p>
                <h2 className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                  {sapaan}, {user?.name || "Pengguna"}
                </h2>
                <p className="mt-1.5 max-w-xl text-sm text-blue-100/80">
                  {isAdminModul
                    ? "Dashboard Administrasi Sistem"
                    : isStafInternal
                      ? "Dashboard Guru & PIC Kegiatan"
                      : "Dashboard Humas"}{" "}
                  ·{" "}
                  {isAdminModul
                    ? "Seluruh sistem"
                    : user?.is_yayasan_scope
                      ? "Seluruh yayasan"
                      : getUnitName(user?.unit_id, "Unit Anda")}
                </p>
              </div>
              <span className="inline-flex w-fit items-center rounded-full border border-[#c9a24b]/50 bg-[#c9a24b]/15 px-3 py-1 text-xs font-semibold text-[#f1dfa8]">
                {roleLabels[roleKey] ?? "Pengguna"}
              </span>
            </div>
          </section>
          {isAdminModul ? (
            <>
              {/* Banner Khusus Admin Modul */}
              <section className="panel-aksen masuk-naik rounded-xl border border-slate-200 bg-white p-6 shadow-sm" style={{ "--i": 1 } as React.CSSProperties}>
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <div className="flex items-center gap-2">
                      <ShieldCheck className="h-5 w-5 text-blue-600" />
                      <h3 className="text-lg font-semibold text-slate-900">
                        Pengelolaan Akses Pengguna
                      </h3>
                    </div>
                    <p className="mt-1 text-sm text-slate-500">
                      Anda mengelola hak akses pengguna Modul Humas berdasarkan data karyawan aktif dari{" "}
                      <strong>Master Data Management (MDM)</strong> Yayasan (Humas Unit, Humas Yayasan, Kepala Sekolah, Ketua Yayasan, dan Staf Internal).
                    </p>
                  </div>

                  <div className="flex flex-wrap gap-2 shrink-0">
                    <Link
                      href="/pengguna"
                      className="flex items-center gap-1.5 rounded-lg bg-[#0b1f4b] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#1d5fd6]"
                    >
                      <Users className="h-3.5 w-3.5" />
                      <span>Kelola Pengguna & Role</span>
                    </Link>
                    <Link
                      href="/ganti-password"
                      className="flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      <KeyRound className="h-3.5 w-3.5" />
                      <span>Ganti Password Admin</span>
                    </Link>
                  </div>
                </div>
              </section>

              {/* Kartu Ringkasan Admin Modul */}
              <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {adminCards.map((item, idx) => (
                  <div key={item.title} style={{ "--i": idx + 2 } as React.CSSProperties} className="kartu-statistik masuk-naik">
                    <div className="flex items-center justify-between">
                      <p className="text-sm font-medium text-slate-500">{item.title}</p>
                      <div className={`flex h-8 w-8 items-center justify-center rounded-lg ${item.iconBg}`}>
                        <item.icon className="h-4 w-4" strokeWidth={1.75} />
                      </div>
                    </div>
                    <p className={`mt-3 text-3xl font-bold tracking-tight ${item.color}`}>{item.value}</p>
                    <p className="mt-2 text-xs text-slate-400">{item.note}</p>
                  </div>
                ))}
              </section>

              {/* Distribusi Role & Daftar Pengguna Terbaru */}
              <div className="grid gap-6 lg:grid-cols-3">
                <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                  <h3 className="font-semibold text-slate-900">Distribusi Hak Akses Role</h3>
                  <p className="mt-0.5 text-xs text-slate-500 mb-4">Jumlah pengguna terdaftar berdasarkan perannya.</p>
                  <div className="space-y-2.5 text-sm">
                    {[
                      { key: "humas_unit", label: "Humas Unit" },
                      { key: "humas_yayasan", label: "Humas Yayasan" },
                      { key: "kepala_sekolah", label: "Kepala Sekolah" },
                      { key: "ketua_yayasan", label: "Ketua Yayasan" },
                      { key: "staf_internal", label: "Staf Internal (Guru / PIC)" },
                    ].map((r) => (
                      <div key={r.key} className="flex items-center justify-between rounded-lg bg-slate-50 px-3.5 py-2.5 border border-slate-100">
                        <span className="font-medium text-slate-700">{r.label}</span>
                        <span className="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-slate-900 border border-slate-200">
                          {adminSummary?.distribusi_role?.[r.key] ?? 0} akun
                        </span>
                      </div>
                    ))}
                  </div>
                </section>

                <section className="lg:col-span-2 rounded-xl border border-slate-200 bg-white shadow-sm">
                  <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div>
                      <h3 className="font-semibold text-slate-900">Pengguna Terdaftar Terbaru</h3>
                      <p className="mt-0.5 text-xs text-slate-500">Akun karyawan MDM yang telah diberikan akses Modul Humas.</p>
                    </div>
                    <Link href="/pengguna" className="flex items-center gap-1 text-xs font-medium text-blue-600 hover:underline">
                      <span>Kelola Semua</span>
                      <ArrowRight className="h-3.5 w-3.5" />
                    </Link>
                  </div>
                  <div className="p-5">
                    {adminSummary?.recent_users && adminSummary.recent_users.length > 0 ? (
                      <div className="divide-y divide-slate-100">
                        {adminSummary.recent_users.map((u) => (
                          <div key={u.id} className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 py-3 text-sm">
                            <div>
                              <p className="font-semibold text-slate-800">{u.name}</p>
                              <p className="text-xs text-slate-500">
                                {u.email} · {u.unit_id ? getUnitName(u.unit_id) : "Seluruh Unit Yayasan"}
                              </p>
                            </div>
                            <div className="flex items-center gap-2">
                              <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 border border-blue-200">
                                {roleLabels[u.role] ?? u.role}
                              </span>
                              <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                                u.akses_aktif ? "bg-emerald-50 text-emerald-700" : "bg-red-50 text-red-700"
                              }`}>
                                {u.akses_aktif ? "Aktif" : "Nonaktif"}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="py-6 text-center text-sm text-slate-400">Belum ada akun terdaftar.</p>
                    )}
                  </div>
                </section>
              </div>
            </>
          ) : isStafInternal ? (
            <>
              {/* Banner Khusus Guru / PIC */}
              <section className="panel-aksen masuk-naik rounded-xl border border-slate-200 bg-white p-6 shadow-sm" style={{ "--i": 1 } as React.CSSProperties}>
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h3 className="text-lg font-semibold text-slate-900">
                      Portal Guru & PIC Kegiatan
                    </h3>
                    <p className="mt-1 text-sm text-slate-500">
                      Anda masuk sebagai <strong>Guru / Staf Internal (PIC Kegiatan)</strong> pada{" "}
                      {getUnitName(user?.unit_id, "unit Anda")}. Pantau jadwal kegiatan yang diamanahkan kepada Anda, isi laporan realisasi PIC, atau kirim masukan dari kelas ke Humas.
                    </p>
                  </div>
                  <Link
                    href="/portal-internal"
                    className="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                  >
                    <ClipboardCheck className="h-4 w-4" />
                    <span>Buka Portal Guru & PIC</span>
                  </Link>
                </div>
              </section>

              <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {picCards.map((item, idx) => (
                  <div key={item.title} style={{ "--i": idx + 2 } as React.CSSProperties} className="kartu-statistik masuk-naik">
                    <div className="flex items-center justify-between">
                      <p className="text-sm font-medium text-slate-500">{item.title}</p>
                      <div className={`flex h-8 w-8 items-center justify-center rounded-lg ${item.iconBg}`}>
                        <item.icon className="h-4 w-4" strokeWidth={1.75} />
                      </div>
                    </div>
                    <p className={`mt-3 text-3xl font-bold tracking-tight ${item.color}`}>{item.value}</p>
                    <p className="mt-2 text-xs text-slate-400">{item.note}</p>
                  </div>
                ))}
              </section>

              <section className="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                  <div>
                    <h3 className="font-semibold text-slate-900">Daftar Penugasan PIC Kegiatan Anda</h3>
                    <p className="mt-0.5 text-xs text-slate-500">
                      Kegiatan yang menunjuk Anda sebagai Penanggung Jawab (PIC) pelaksana.
                    </p>
                  </div>
                  <Link href="/portal-internal" className="flex items-center gap-1 text-xs font-medium text-blue-600 hover:underline">
                    <span>Kelola di Portal PIC</span>
                    <ArrowRight className="h-3.5 w-3.5" />
                  </Link>
                </div>

                <div className="p-5">
                  {picSummary?.tugas_terbaru && picSummary.tugas_terbaru.length > 0 ? (
                    <div className="divide-y divide-slate-100">
                      {picSummary.tugas_terbaru.map((t) => (
                        <Link
                          key={t.id}
                          href="/portal-internal"
                          className="flex flex-col justify-between gap-2 rounded-lg px-2 py-3 transition hover:bg-slate-50 sm:flex-row sm:items-center"
                        >
                          <div>
                            <p className="text-sm font-semibold text-slate-800">{t.nama_kegiatan}</p>
                            <p className="mt-0.5 text-xs text-slate-500">
                              {getUnitName(t.unit_pengaju_id)} · {formatTanggal(t.tanggal_mulai)}
                              {t.tanggal_selesai && t.tanggal_selesai !== t.tanggal_mulai
                                ? ` s.d. ${formatTanggal(t.tanggal_selesai)}`
                                : ""}
                            </p>
                          </div>
                          <span
                            className={`w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                              t.status === "selesai"
                                ? "bg-emerald-50 text-emerald-700"
                                : t.status === "disetujui" || t.status === "berjalan"
                                  ? "bg-blue-50 text-blue-700"
                                  : "bg-amber-50 text-amber-700"
                            }`}
                          >
                            {t.status === "disetujui" ? "Siap Dilaksanakan" : t.status.replace("_", " ")}
                          </span>
                        </Link>
                      ))}
                    </div>
                  ) : (
                    <div className="py-8 text-center text-sm text-slate-400">
                      Anda belum ditunjuk sebagai PIC pada kegiatan mana pun.
                    </div>
                  )}
                </div>
              </section>
            </>
          ) : (
            <>
              {/* Banner Role Operasional & Pimpinan */}
              <section className="panel-aksen masuk-naik rounded-xl border border-slate-200 bg-white p-6 shadow-sm" style={{ "--i": 1 } as React.CSSProperties}>
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h3 className="text-lg font-semibold text-slate-900">
                      Ringkasan Peran Anda
                    </h3>
                    <p className="mt-1 text-sm text-slate-500">
                      {user?.is_yayasan_scope
                        ? "Anda memiliki akses tingkat Yayasan untuk memantau dan mengoordinasikan seluruh unit pendidikan."
                        : `Anda mengelola aktivitas hubungan masyarakat untuk ${getUnitName(user?.unit_id, "unit Anda")}.`}
                    </p>
                  </div>

                  {isLeader && (
                    <div className="flex flex-wrap gap-2">
                      <Link
                        href="/perencanaan-kegiatan"
                        className="flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                      >
                        <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={2} />
                        <span>Periksa Persetujuan Kegiatan</span>
                      </Link>
                      <Link
                        href="/publikasi"
                        className="flex items-center gap-1.5 rounded-lg bg-purple-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-purple-700"
                      >
                        <Megaphone className="h-3.5 w-3.5" strokeWidth={2} />
                        <span>Periksa Publikasi</span>
                      </Link>
                    </div>
                  )}
                </div>
              </section>

              <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                {summaryCards.map((item, idx) => (
                  <div key={item.title} style={{ "--i": idx + 2 } as React.CSSProperties} className="kartu-statistik masuk-naik">
                    <div className="flex items-center justify-between">
                      <p className="text-sm font-medium text-slate-500">{item.title}</p>
                      <div className={`flex h-8 w-8 items-center justify-center rounded-lg ${item.iconBg}`}>
                        <item.icon className="h-4 w-4" strokeWidth={1.75} />
                      </div>
                    </div>
                    <p className={`mt-3 text-3xl font-bold tracking-tight ${item.color}`}>{item.value}</p>
                    <p className="mt-2 text-xs text-slate-400">{item.note}</p>
                  </div>
                ))}
              </section>

              <section className="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div className="border-b border-slate-200 px-5 py-4 flex items-center justify-between">
                  <div>
                    <h3 className="font-semibold text-slate-900">Aktivitas Terkini</h3>
                    <p className="mt-0.5 text-xs text-slate-500">
                      {user?.is_yayasan_scope
                        ? "Catatan interaksi dan masukan terbaru seluruh yayasan."
                        : "Catatan interaksi dan masukan terbaru di unit Anda."}
                    </p>
                  </div>

                  <Link href="/interaksi" className="flex items-center gap-1 text-xs font-medium text-blue-600 hover:underline">
                    <span>Lihat Semua Interaksi</span>
                    <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.75} />
                  </Link>
                </div>

                <div className="p-5">
                  {dashboardData?.recent?.interaksi && dashboardData.recent.interaksi.length > 0 ? (
                    <div className="divide-y divide-slate-100">
                      {dashboardData.recent.interaksi.map((item) => (
                        <Link
                          key={item.id}
                          href={`/interaksi/${item.id}`}
                          className="flex items-center justify-between py-3 hover:bg-slate-50 rounded-lg px-2 transition"
                        >
                          <div>
                            <p className="text-sm font-medium text-slate-800">{item.topik_interaksi}</p>
                            <p className="text-xs text-slate-500">Jenis: {item.jenis_interaksi}</p>
                          </div>
                          <span className="flex items-center gap-1 text-xs text-slate-400">
                            <Clock className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>{formatTanggalWaktu(item.tanggal_interaksi)}</span>
                          </span>
                        </Link>
                      ))}
                    </div>
                  ) : (
                    <div className="py-8 text-center text-sm text-slate-400">
                      Belum ada catatan interaksi pada lingkup ini.
                    </div>
                  )}
                </div>
              </section>
            </>
          )}
        </div>
      </main>
    </div>
  );
}
