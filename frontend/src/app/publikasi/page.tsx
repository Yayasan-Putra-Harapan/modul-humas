"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Plus, Search, Eye, Megaphone, Clock, CheckCircle2 } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type PublikasiItem = {
  id: number;
  judul_publikasi: string;
  jenis_publikasi: string;
  unit_pengaju_id: number | null;
  cakupan_unit_id: number | null;
  status_publikasi: string;
  kanal_tayang?: string[] | null;
  pengaju?: { name: string } | null;
  created_at: string;
};

const statusLabel: Record<string, string> = {
  draft: "Draft",
  menunggu_persetujuan: "Menunggu Persetujuan",
  disetujui: "Disetujui",
  ditolak: "Ditolak",
  dipublikasikan: "Dipublikasikan",
};

const statusBadge: Record<string, string> = {
  draft: "bg-slate-100 text-slate-700",
  menunggu_persetujuan: "bg-amber-100 text-amber-700",
  disetujui: "bg-blue-100 text-blue-700",
  ditolak: "bg-red-100 text-red-700",
  dipublikasikan: "bg-green-100 text-green-700",
};

export default function PublikasiPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<PublikasiItem[]>([]);
  const [kataKunci, setKataKunci] = useState("");
  const [filterStatus, setFilterStatus] = useState("semua");
  const [permissions, setPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/publikasi`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
    ])
      .then(([userJson, dataJson]) => {
        if (userJson?.permissions) setPermissions(userJson.permissions);
        if (dataJson?.data?.data) setItems(dataJson.data.data);
      })
      .finally(() => setLoading(false));
  }, []);

  const publikasiTampil = items.filter((item) => {
    const q = kataKunci.toLowerCase();
    const cocokKataKunci =
      item.judul_publikasi.toLowerCase().includes(q) ||
      item.jenis_publikasi.toLowerCase().includes(q);
    const cocokStatus =
      filterStatus === "semua" || item.status_publikasi === filterStatus;
    return cocokKataKunci && cocokStatus;
  });

  return (
    <div className="min-h-screen bg-slate-50 text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-slate-900">Publikasi & Dokumentasi</h1>
            <p className="mt-1 text-sm text-slate-500">
              Kelola pengajuan konten publikasi, persetujuan pimpinan, dan kanal tayang.
            </p>
          </div>

          {permissions.includes("publikasi.create") && (
            <Link
              href="/publikasi/tambah"
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" strokeWidth={2} />
              <span>Tambah Publikasi</span>
            </Link>
          )}
        </div>

        <div className="mb-6 grid gap-4 sm:grid-cols-3">
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Total Publikasi</p>
              <Megaphone className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold">{items.length}</p>
          </div>
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Menunggu Persetujuan</p>
              <Clock className="h-4 w-4 text-amber-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-amber-600">
              {items.filter((i) => i.status_publikasi === "menunggu_persetujuan").length}
            </p>
          </div>
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Dipublikasikan</p>
              <CheckCircle2 className="h-4 w-4 text-green-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-green-600">
              {items.filter((i) => i.status_publikasi === "dipublikasikan").length}
            </p>
          </div>
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-5 flex flex-col gap-3 sm:flex-row">
            <div className="relative w-full">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
              <input
                type="text"
                value={kataKunci}
                onChange={(e) => setKataKunci(e.target.value)}
                placeholder="Cari judul atau jenis publikasi..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <select
              value={filterStatus}
              onChange={(e) => setFilterStatus(e.target.value)}
              className="rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none sm:w-56"
            >
              <option value="semua">Semua Status</option>
              <option value="draft">Draft</option>
              <option value="menunggu_persetujuan">Menunggu Persetujuan</option>
              <option value="disetujui">Disetujui</option>
              <option value="ditolak">Ditolak</option>
              <option value="dipublikasikan">Dipublikasikan</option>
            </select>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500">
                <tr>
                  <th className="px-4 py-3 font-medium">Judul Publikasi</th>
                  <th className="px-4 py-3 font-medium">Jenis & Cakupan</th>
                  <th className="px-4 py-3 font-medium">Pengaju</th>
                  <th className="px-4 py-3 font-medium">Kanal Tayang</th>
                  <th className="px-4 py-3 font-medium">Status</th>
                  <th className="px-4 py-3 font-medium">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-slate-400">Memuat data...</td></tr>
                ) : publikasiTampil.length > 0 ? (
                  publikasiTampil.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-4 py-4 font-medium text-slate-900">{item.judul_publikasi}</td>
                      <td className="px-4 py-4">
                        <div>{item.jenis_publikasi}</div>
                        <div className="text-xs text-slate-400">
                          {getUnitName(item.cakupan_unit_id)}
                        </div>
                      </td>
                      <td className="px-4 py-4">{item.pengaju?.name ?? "-"}</td>
                      <td className="px-4 py-4">
                        {item.kanal_tayang && item.kanal_tayang.length > 0
                          ? item.kanal_tayang.join(", ")
                          : "-"}
                      </td>
                      <td className="px-4 py-4">
                        <span className={`rounded-full px-3 py-1 text-xs font-medium ${statusBadge[item.status_publikasi] ?? "bg-slate-100 text-slate-700"}`}>
                          {statusLabel[item.status_publikasi] ?? item.status_publikasi}
                        </span>
                      </td>
                      <td className="px-4 py-4">
                        <Link
                          href={`/publikasi/${item.id}`}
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
                    <td colSpan={6} className="px-4 py-10 text-center text-slate-400">
                      Belum ada data publikasi pada cakupan ini.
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
