"use client";

import { useEffect, useState, useCallback } from "react";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import {
  Database,
  AlertTriangle,
  Search,
  Users,
  UserCheck,
  GraduationCap,
  Eye,
  ChevronLeft,
  ChevronRight,
} from "lucide-react";
import { API } from "@/lib/api";

type Stakeholder = {
  id: number;
  tipe: "orang_tua" | "siswa";
  label: string;
  nama: string;
  email: string | null;
  telepon: string | null;
  unit_id: number | null;
  unit_ids: number[];
};

type Meta = {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
};

export default function StakeholderPage() {
  const [data, setData] = useState<Stakeholder[]>([]);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [search, setSearch] = useState("");
  const [tipe, setTipe] = useState("");
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [mdmStatus, setMdmStatus] = useState<"online" | "offline" | "checking">("checking");
  const [error, setError] = useState<string | null>(null);

  // Cek status MDM
  useEffect(() => {
    fetch(`${API}/api/mdm/status`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => r.json())
      .then((d) => setMdmStatus(d.available ? "online" : "offline"))
      .catch(() => setMdmStatus("offline"));
  }, []);

  const fetchData = useCallback(async () => {
    const params = new URLSearchParams({
      page: String(page),
      per_page: "20",
    });
    if (search) params.set("q", search);
    if (tipe) params.set("tipe", tipe);

    try {
      const r = await fetch(`${API}/api/stakeholder?${params}`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (r.status === 503) {
        setMdmStatus("offline");
        setError(null);
        setData([]);
        setMeta(null);
        return;
      }
      if (!r.ok) {
        setError("Gagal memuat data stakeholder.");
        return;
      }
      const json = await r.json();
      setError(null);
      setData(json.data ?? []);
      setMeta(json.meta ?? null);
    } catch {
      setError("Tidak dapat menghubungi server.");
    } finally {
      setLoading(false);
    }
  }, [page, search, tipe]);

  useEffect(() => {
    if (mdmStatus !== "checking") {
      void Promise.resolve().then(() => fetchData());
    }
  }, [fetchData, mdmStatus]);

  const totalOrangTua = data.filter((d) => d.tipe === "orang_tua").length;
  const totalSiswa = data.filter((d) => d.tipe === "siswa").length;

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        {/* Header */}
        <div className="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold">Stakeholder</h1>
            <p className="mt-1 text-sm text-slate-500">
              Daftar stakeholder yang terhubung dengan yayasan. Data bersumber dari Modul Master Data.
            </p>
          </div>
          <span className="flex w-fit items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-600 shadow-sm">
            <Database className="h-3.5 w-3.5 text-slate-500" strokeWidth={1.75} />
            <span>Sumber: Modul Master Data (Read-Only)</span>
          </span>
        </div>

        {/* Banner MDM offline */}
        {mdmStatus === "offline" && (
          <div className="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" strokeWidth={1.75} />
            <div>
              <p className="font-semibold text-amber-800">Layanan Master Data Tidak Tersedia</p>
              <p className="mt-0.5 text-sm text-amber-700">
                Koneksi ke Modul Master Data sedang terputus. Data stakeholder tidak dapat ditampilkan sementara ini.
                Silakan coba lagi beberapa saat kemudian.
              </p>
            </div>
          </div>
        )}

        {/* Statistik ringkas */}
        {mdmStatus === "online" && meta && (
          <div className="mb-6 grid gap-4 sm:grid-cols-3">
            <div className="rounded-xl border bg-white p-5 shadow-sm">
              <div className="flex items-center justify-between">
                <p className="text-sm text-slate-500">Total Stakeholder</p>
                <Users className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
              </div>
              <h2 className="mt-2 text-2xl font-bold">{meta.total}</h2>
            </div>
            <div className="rounded-xl border bg-white p-5 shadow-sm">
              <div className="flex items-center justify-between">
                <p className="text-sm text-slate-500">Orang Tua / Wali</p>
                <UserCheck className="h-4 w-4 text-blue-500" strokeWidth={1.75} />
              </div>
              <h2 className="mt-2 text-2xl font-bold">{totalOrangTua}</h2>
            </div>
            <div className="rounded-xl border bg-white p-5 shadow-sm">
              <div className="flex items-center justify-between">
                <p className="text-sm text-slate-500">Siswa</p>
                <GraduationCap className="h-4 w-4 text-emerald-500" strokeWidth={1.75} />
              </div>
              <h2 className="mt-2 text-2xl font-bold">{totalSiswa}</h2>
            </div>
          </div>
        )}

        {/* Tabel */}
        <div className="rounded-xl border bg-white p-5 shadow-sm">
          <div className="mb-5">
            <h2 className="text-lg font-semibold">Daftar Stakeholder</h2>
            <p className="mt-1 text-sm text-slate-500">Cari dan lihat informasi stakeholder.</p>
          </div>

          {/* Filter */}
          <div className="mb-5 flex flex-col gap-3 sm:flex-row">
            <div className="relative w-full">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
              <input
                type="text"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                  setLoading(true);
                }}
                placeholder="Cari nama stakeholder..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
                disabled={mdmStatus !== "online"}
              />
            </div>
            <select
              value={tipe}
              onChange={(e) => {
                setTipe(e.target.value);
                setPage(1);
                setLoading(true);
              }}
              className="w-full rounded-lg border border-slate-300 px-4 py-2 text-sm outline-none focus:border-blue-500 sm:w-56"
              disabled={mdmStatus !== "online"}
            >
              <option value="">Semua Tipe</option>
              <option value="orang_tua">Orang Tua / Wali</option>
              <option value="siswa">Siswa</option>
            </select>
          </div>

          {/* Error */}
          {error && (
            <p className="mb-4 text-sm text-red-600">{error}</p>
          )}

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-600">
                <tr>
                  <th className="px-4 py-3">No.</th>
                  <th className="px-4 py-3">Nama</th>
                  <th className="px-4 py-3">Tipe</th>
                  <th className="px-4 py-3">Telepon</th>
                  <th className="px-4 py-3">Email</th>
                  <th className="px-4 py-3">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-slate-400">
                      Memuat data...
                    </td>
                  </tr>
                ) : data.length > 0 ? (
                  data.map((item, index) => (
                    <tr key={`${item.tipe}-${item.id}`} className="hover:bg-slate-50">
                      <td className="px-4 py-3">{((page - 1) * 20) + index + 1}</td>
                      <td className="px-4 py-3 font-medium">{item.nama}</td>
                      <td className="px-4 py-3">
                        <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                          item.tipe === "orang_tua"
                            ? "bg-blue-100 text-blue-700"
                            : "bg-green-100 text-green-700"
                        }`}>
                          {item.label}
                        </span>
                      </td>
                      <td className="px-4 py-3">{item.telepon ?? "-"}</td>
                      <td className="px-4 py-3">{item.email ?? "-"}</td>
                      <td className="px-4 py-3">
                        <Link
                          href={`/stakeholder/${item.tipe}/${item.id}`}
                          className="inline-flex items-center gap-1 font-medium text-blue-600 hover:text-blue-800"
                        >
                          <Eye className="h-3.5 w-3.5" strokeWidth={1.75} />
                          <span>Detail</span>
                        </Link>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-slate-500">
                      {mdmStatus === "offline"
                        ? "Data tidak tersedia karena Modul Master Data sedang offline."
                        : "Stakeholder tidak ditemukan."}
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {/* Paginasi */}
          {meta && meta.last_page > 1 && (
            <div className="mt-4 flex items-center justify-between text-sm">
              <p className="text-slate-500">
                Halaman {meta.current_page} dari {meta.last_page} · Total {meta.total} stakeholder
              </p>
              <div className="flex gap-2">
                <button
                  onClick={() => {
                    setLoading(true);
                    setPage((p) => Math.max(1, p - 1));
                  }}
                  disabled={page <= 1}
                  className="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-sm disabled:opacity-40 hover:bg-slate-50"
                >
                  <ChevronLeft className="h-4 w-4" strokeWidth={1.75} />
                  <span>Sebelumnya</span>
                </button>
                <button
                  onClick={() => {
                    setLoading(true);
                    setPage((p) => Math.min(meta.last_page, p + 1));
                  }}
                  disabled={page >= meta.last_page}
                  className="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-sm disabled:opacity-40 hover:bg-slate-50"
                >
                  <span>Berikutnya</span>
                  <ChevronRight className="h-4 w-4" strokeWidth={1.75} />
                </button>
              </div>
            </div>
          )}
        </div>
      </main>
    </div>
  );
}
