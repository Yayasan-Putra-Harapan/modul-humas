"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Plus, Eye, MessagesSquare, Calendar, Search } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";
import { fetchCurrentUser } from "@/lib/current-user";
import { BIDANG_HUMAS_OPTIONS, getBidangHumasLabel } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type InteraksiItem = {
  id: number;
  unit_id: number | null;
  master_stakeholder_id: number | null;
  tanggal_interaksi: string;
  jenis_interaksi: string;
  bidang_humas?: string | null;
  topik_interaksi: string;
  deskripsi: string | null;
  sumber_interaksi: string;
  status?: string;
  masukan?: {
    id: number;
    status_masukan: string;
    prioritas: string;
    arahan_pimpinan: string | null;
  } | null;
};

const statusInteraksiBadge: Record<string, string> = {
  tercatat: "bg-slate-100 text-slate-700 border-slate-200",
  perlu_tindak_lanjut: "bg-amber-50 text-amber-700 border-amber-200",
  selesai: "bg-emerald-50 text-emerald-700 border-emerald-200",
};

const statusInteraksiLabel: Record<string, string> = {
  tercatat: "Tercatat",
  perlu_tindak_lanjut: "Perlu Tindak Lanjut",
  selesai: "Selesai",
};

const statusMasukanBadge: Record<string, string> = {
  baru: "bg-blue-50 text-blue-700 border-blue-200",
  diproses: "bg-amber-50 text-amber-700 border-amber-200",
  selesai: "bg-emerald-50 text-emerald-700 border-emerald-200",
};

export default function InteraksiPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<InteraksiItem[]>([]);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("semua");
  const [bidangFilter, setBidangFilter] = useState("semua");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      fetchCurrentUser(),
      fetch(`${API}/api/interaksi`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
    ])
      .then(([userJson, dataJson]) => {
        if (userJson?.permissions) setPermissions(userJson.permissions);
        if (dataJson?.data?.data) setItems(dataJson.data.data);
      })
      .finally(() => setLoading(false));
  }, []);

  const canCreate = permissions.includes("interaksi.create");

  const filteredItems = items.filter((item) => {
    const q = search.toLowerCase();
    const matchSearch =
      !q ||
      item.topik_interaksi.toLowerCase().includes(q) ||
      item.jenis_interaksi.toLowerCase().includes(q) ||
      item.sumber_interaksi.toLowerCase().includes(q);

    const st = item.status || (item.masukan ? (item.masukan.status_masukan === "selesai" ? "selesai" : "perlu_tindak_lanjut") : "tercatat");
    const matchStatus =
      statusFilter === "semua" ||
      st === statusFilter ||
      item.masukan?.status_masukan === statusFilter;

    const matchBidang = bidangFilter === "semua" || item.bidang_humas === bidangFilter;

    return matchSearch && matchStatus && matchBidang;
  });

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-slate-800">Data Interaksi</h1>
            <p className="mt-1 text-sm text-slate-500">
              Kelola dan pantau seluruh aktivitas interaksi stakeholder sesuai cakupan unit.
            </p>
          </div>

          {canCreate && (
            <Link
              href="/interaksi/tambah"
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" strokeWidth={2} />
              <span>Tambah Interaksi</span>
            </Link>
          )}
        </div>

        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Total Interaksi</p>
              <MessagesSquare className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <h2 className="mt-2 text-2xl font-bold text-slate-800">{items.length}</h2>
            <p className="mt-1 text-xs text-slate-400">Sesuai cakupan unit / yayasan</p>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Interaksi Terbaru</p>
              <Calendar className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <h2 className="mt-2 text-lg font-bold text-slate-800">
              {items[0]?.tanggal_interaksi ?? "-"}
            </h2>
            <p className="mt-1 text-xs text-slate-400">Tanggal interaksi terakhir</p>
          </div>
        </div>

        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-5 py-4">
            <h2 className="font-semibold text-slate-800">Daftar Interaksi</h2>
            <p className="mt-1 text-sm text-slate-500">
              Riwayat interaksi beserta status masukan terkait tanpa perlu membuka detail.
            </p>
            <div className="mt-4 flex flex-col gap-3 sm:flex-row">
              <div className="relative w-full">
                <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari topik, jenis, atau sumber interaksi..."
                  className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <select
                value={bidangFilter}
                onChange={(e) => setBidangFilter(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500 sm:w-64"
              >
                <option value="semua">Semua Bidang Humas</option>
                {BIDANG_HUMAS_OPTIONS.map((b) => (
                  <option key={b.value} value={b.value}>
                    {b.label}
                  </option>
                ))}
              </select>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500 sm:w-52"
              >
                <option value="semua">Semua Status</option>
                <option value="tercatat">Tercatat</option>
                <option value="perlu_tindak_lanjut">Perlu Tindak Lanjut</option>
                <option value="selesai">Selesai</option>
              </select>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">No.</th>
                  <th className="px-5 py-3 font-medium">Tanggal & Unit</th>
                  <th className="px-5 py-3 font-medium">Jenis & Sumber</th>
                  <th className="px-5 py-3 font-medium">Topik & Ringkasan</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                  <th className="px-5 py-3 font-medium">Aksi</th>
                </tr>
              </thead>

              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={6} className="px-5 py-10 text-center text-slate-400">
                      Memuat data interaksi...
                    </td>
                  </tr>
                ) : filteredItems.length > 0 ? (
                  filteredItems.map((item, index) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-5 py-4">{index + 1}</td>
                      <td className="whitespace-nowrap px-5 py-4">
                        <div className="font-medium text-slate-800">{formatTanggalWaktu(item.tanggal_interaksi)}</div>
                        <div className="text-xs text-slate-400">
                          {getUnitName(item.unit_id)}
                        </div>
                      </td>
                      <td className="px-5 py-4">
                        <div className="font-medium">{item.jenis_interaksi}</div>
                        <div className="text-xs text-slate-400">{item.sumber_interaksi}</div>
                        {item.bidang_humas && (
                          <span className="mt-1 inline-block rounded bg-[#eaf1ff] px-1.5 py-0.5 text-[10px] font-semibold text-[#1d5fd6]">
                            {getBidangHumasLabel(item.bidang_humas)}
                          </span>
                        )}
                      </td>
                      <td className="max-w-xs px-5 py-4">
                        <div className="font-medium text-slate-800">{item.topik_interaksi}</div>
                        {item.deskripsi && (
                          <p className="mt-0.5 truncate text-xs text-slate-500">
                            {item.deskripsi}
                          </p>
                        )}
                      </td>
                      <td className="px-5 py-4 space-y-1">
                        {(() => {
                          const st = item.status || (item.masukan ? (item.masukan.status_masukan === "selesai" ? "selesai" : "perlu_tindak_lanjut") : "tercatat");
                          return (
                            <span className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium ${statusInteraksiBadge[st] ?? "bg-slate-100 text-slate-700"}`}>
                              {statusInteraksiLabel[st] ?? st}
                            </span>
                          );
                        })()}
                        {item.masukan && (
                          <div>
                            <Link
                              href={`/masukan/${item.masukan.id}`}
                              className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium capitalize ${
                                statusMasukanBadge[item.masukan.status_masukan] ?? "bg-slate-100 text-slate-700"
                              }`}
                            >
                              <span>Masukan: {item.masukan.status_masukan}</span>
                            </Link>
                          </div>
                        )}
                      </td>
                      <td className="px-5 py-4">
                        <Link
                          href={`/interaksi/${item.id}`}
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
                    <td colSpan={6} className="px-5 py-10 text-center text-slate-400">
                      Belum ada data interaksi pada cakupan ini.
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
