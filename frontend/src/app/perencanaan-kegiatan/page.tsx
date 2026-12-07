"use client";

import { useEffect, useState } from "react";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { Plus, Search, Eye, ClipboardList, CheckCircle2, Clock } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal } from "@/lib/format-date";
import { fetchCurrentUser } from "@/lib/current-user";
import { BIDANG_HUMAS_OPTIONS, getBidangHumasLabel } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type PerencanaanItem = {
  id: number;
  nama_kegiatan: string;
  lingkup: string;
  bidang_humas?: string | null;
  tahun_perencanaan?: number;
  unit_pengaju_id: number | null;
  tanggal_mulai: string;
  pic_name: string | null;
  status: string;
  keputusan_evaluasi?: string | null;
  checklist_total?: number;
  checklist_selesai?: number;
  progres_persen?: number;
};

const keputusanShortLabel: Record<string, string> = {
  dilanjutkan_tahun_berikutnya: "Lanjut Tahun Depan",
  dilanjutkan_dengan_perbaikan: "Lanjut dg Perbaikan",
  tidak_dilanjutkan: "Tidak Dilanjutkan",
};

const statusLabel: Record<string, string> = {
  draft: "Draft",
  menunggu_persetujuan: "Menunggu Persetujuan",
  disetujui: "Disetujui",
  berjalan: "Berjalan",
  ditolak: "Ditolak",
  selesai: "Selesai",
};

const statusBadge: Record<string, string> = {
  draft: "bg-slate-100 text-slate-700",
  menunggu_persetujuan: "bg-amber-100 text-amber-700",
  disetujui: "bg-green-100 text-green-700",
  berjalan: "bg-indigo-100 text-indigo-700",
  ditolak: "bg-red-100 text-red-700",
  selesai: "bg-blue-100 text-blue-700",
};

export default function PerencanaanKegiatanPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<PerencanaanItem[]>([]);
  const [search, setSearch] = useState("");
  const [filterStatus, setFilterStatus] = useState("semua");
  const [filterBidang, setFilterBidang] = useState("semua");
  const [permissions, setPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      fetchCurrentUser(),
      fetch(`${API}/api/perencanaan`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
    ])
      .then(([userJson, dataJson]) => {
        if (userJson?.permissions) setPermissions(userJson.permissions);
        if (dataJson?.data?.data) setItems(dataJson.data.data);
      })
      .finally(() => setLoading(false));
  }, []);

  const filteredData = items.filter((item) => {
    const cocokSearch = item.nama_kegiatan.toLowerCase().includes(search.toLowerCase());
    const cocokStatus = filterStatus === "semua" || item.status === filterStatus;
    const cocokBidang = filterBidang === "semua" || item.bidang_humas === filterBidang;
    return cocokSearch && cocokStatus && cocokBidang;
  });

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-slate-800">Perencanaan Kegiatan</h1>
            <p className="mt-1 text-sm text-slate-500">
              Kelola rencana kegiatan Humas dan pantau status persetujuan pimpinan.
            </p>
          </div>

          {permissions.includes("perencanaan.create") && (
            <Link
              href="/perencanaan-kegiatan/tambah"
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" strokeWidth={2} />
              <span>Tambah Perencanaan</span>
            </Link>
          )}
        </div>

        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Total Perencanaan</p>
              <ClipboardList className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold">{items.length}</p>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Disetujui</p>
              <CheckCircle2 className="h-4 w-4 text-green-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-green-600">
              {items.filter((i) => i.status === "disetujui").length}
            </p>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Menunggu Persetujuan</p>
              <Clock className="h-4 w-4 text-amber-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-amber-600">
              {items.filter((i) => i.status === "menunggu_persetujuan").length}
            </p>
          </div>
        </div>

        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 p-5">
            <div className="flex flex-col gap-3 sm:flex-row">
              <div className="relative w-full">
                <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari nama kegiatan..."
                  className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <select
                value={filterBidang}
                onChange={(e) => setFilterBidang(e.target.value)}
                className="rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none sm:w-64"
              >
                <option value="semua">Semua Bidang Humas</option>
                {BIDANG_HUMAS_OPTIONS.map((b) => (
                  <option key={b.value} value={b.value}>
                    {b.label}
                  </option>
                ))}
              </select>
              <select
                value={filterStatus}
                onChange={(e) => setFilterStatus(e.target.value)}
                className="rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none sm:w-52"
              >
                <option value="semua">Semua Status</option>
                <option value="draft">Draft</option>
                <option value="menunggu_persetujuan">Menunggu Persetujuan</option>
                <option value="disetujui">Disetujui</option>
                <option value="berjalan">Berjalan</option>
                <option value="ditolak">Ditolak</option>
                <option value="selesai">Selesai</option>
              </select>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">Nama Kegiatan</th>
                  <th className="px-5 py-3 font-medium">Lingkup & Unit</th>
                  <th className="px-5 py-3 font-medium">Tanggal Mulai</th>
                  <th className="px-5 py-3 font-medium">PIC</th>
                  <th className="px-5 py-3 font-medium">Progres Checklist</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                  <th className="px-5 py-3 font-medium">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={7} className="px-5 py-8 text-center text-slate-400">Memuat data...</td></tr>
                ) : filteredData.length > 0 ? (
                  filteredData.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-5 py-4">
                        <div className="font-medium text-slate-900">{item.nama_kegiatan}</div>
                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-400">
                          <span>Tahun {item.tahun_perencanaan ?? 2026}</span>
                          {item.bidang_humas && (
                            <span className="rounded bg-[#eaf1ff] px-1.5 py-0.5 text-[10px] font-semibold text-[#1d5fd6]">
                              {getBidangHumasLabel(item.bidang_humas)}
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="px-5 py-4 capitalize">
                        <div>{item.lingkup.replace("_", " ")}</div>
                        <div className="text-xs text-slate-400">{getUnitName(item.unit_pengaju_id)}</div>
                      </td>
                      <td className="px-5 py-4">{formatTanggal(item.tanggal_mulai)}</td>
                      <td className="px-5 py-4">{item.pic_name ?? "-"}</td>
                      <td className="px-5 py-4">
                        {item.checklist_total && item.checklist_total > 0 ? (
                          <div className="w-28 space-y-1">
                            <div className="flex justify-between text-[11px] font-medium text-slate-600">
                              <span>{item.checklist_selesai ?? 0}/{item.checklist_total}</span>
                              <span>{item.progres_persen ?? 0}%</span>
                            </div>
                            <div className="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                              <div
                                className="h-full rounded-full bg-emerald-500"
                                style={{ width: `${item.progres_persen ?? 0}%` }}
                              />
                            </div>
                          </div>
                        ) : (
                          <span className="text-xs text-slate-400">-</span>
                        )}
                      </td>
                      <td className="px-5 py-4 space-y-1">
                        <div>
                          <span className={`rounded-full px-3 py-1 text-xs font-medium ${statusBadge[item.status] ?? "bg-slate-100 text-slate-700"}`}>
                            {statusLabel[item.status] ?? item.status}
                          </span>
                        </div>
                        {item.keputusan_evaluasi && (
                          <div className="text-[11px] font-medium text-emerald-700">
                            ✓ {keputusanShortLabel[item.keputusan_evaluasi] ?? item.keputusan_evaluasi}
                          </div>
                        )}
                      </td>
                      <td className="px-5 py-4">
                        <div className="flex items-center gap-3">
                          <Link
                            href={`/perencanaan-kegiatan/${item.id}`}
                            className="inline-flex items-center gap-1 font-medium text-blue-600 hover:text-blue-800"
                          >
                            <Eye className="h-3.5 w-3.5" strokeWidth={1.75} />
                            <span>Detail</span>
                          </Link>
                          <Link
                            href={`/perencanaan-kegiatan/${item.id}/laporan`}
                            className="text-xs font-medium text-[#0b1f4b] hover:underline"
                          >
                            Laporan
                          </Link>
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={7} className="px-5 py-10 text-center text-slate-400">
                      Belum ada perencanaan kegiatan pada cakupan ini.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      </main>
    </div>
  );
}
