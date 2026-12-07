"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Eye, Inbox, Clock, CheckCircle2, Search } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type MasukanItem = {
  id: number;
  tiket_wali_murid_id: string | null;
  jenis_masukan: string;
  judul_masukan: string;
  isi_masukan: string;
  sumber_masukan: string;
  nama_pengirim: string | null;
  prioritas: string;
  status_masukan: string;
  arahan_pimpinan: string | null;
  is_sla_overdue?: boolean;
  chat_sessions_count?: number;
  created_at: string;
  interaksi?: {
    unit_id: number | null;
  } | null;
  tindak_lanjut?: Array<{ id: number }>;
};

const statusBadge: Record<string, string> = {
  baru: "bg-blue-50 text-blue-700 border-blue-200",
  diproses: "bg-amber-50 text-amber-700 border-amber-200",
  selesai: "bg-emerald-50 text-emerald-700 border-emerald-200",
};

const prioritasBadge: Record<string, string> = {
  rendah: "bg-slate-100 text-slate-600",
  normal: "bg-slate-100 text-slate-700",
  tinggi: "bg-orange-100 text-orange-700",
  mendesak: "bg-red-100 text-red-700",
};

export default function MasukanPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<MasukanItem[]>([]);
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("semua");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    fetch(`${API}/api/masukan`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        if (json?.data?.data) setItems(json.data.data);
      })
      .finally(() => setLoading(false));
  }, []);

  const filteredItems = items.filter((item) => {
    const q = search.toLowerCase();
    const matchSearch =
      !q ||
      item.judul_masukan.toLowerCase().includes(q) ||
      (item.nama_pengirim ?? item.sumber_masukan).toLowerCase().includes(q) ||
      (item.tiket_wali_murid_id ?? "").toLowerCase().includes(q);

    const matchStatus =
      statusFilter === "semua" || item.status_masukan === statusFilter;

    return matchSearch && matchStatus;
  });

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8">
          <h1 className="text-2xl font-bold text-[#0b1f4b]">Data Masukan</h1>
          <p className="mt-1 text-sm text-slate-500">
            Pantau status masukan, arahan pimpinan, dan tindak lanjut langsung dari tabel.
          </p>
        </div>

        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Total Masukan</p>
              <Inbox className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <h2 className="mt-2 text-2xl font-bold">{items.length}</h2>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Masukan Baru</p>
              <Clock className="h-4 w-4 text-blue-500" strokeWidth={1.75} />
            </div>
            <h2 className="mt-2 text-2xl font-bold text-blue-600">
              {items.filter((i) => i.status_masukan === "baru").length}
            </h2>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Masukan Selesai</p>
              <CheckCircle2 className="h-4 w-4 text-green-500" strokeWidth={1.75} />
            </div>
            <h2 className="mt-2 text-2xl font-bold text-green-600">
              {items.filter((i) => i.status_masukan === "selesai").length}
            </h2>
          </div>
        </div>

        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-5 py-4">
            <h2 className="font-semibold">Daftar Masukan</h2>
            <p className="mt-1 text-sm text-slate-500">
              Status penanganan, arahan pimpinan, dan jumlah tindak lanjut tampil langsung.
            </p>
            <div className="mt-4 flex flex-col gap-3 sm:flex-row">
              <div className="relative w-full">
                <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari judul, pengirim, atau kode tiket..."
                  className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500 sm:w-52"
              >
                <option value="semua">Semua Status</option>
                <option value="baru">Baru</option>
                <option value="diproses">Diproses</option>
                <option value="selesai">Selesai</option>
              </select>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">No.</th>
                  <th className="px-5 py-3 font-medium">Sumber & Unit</th>
                  <th className="px-5 py-3 font-medium">Judul & Jenis</th>
                  <th className="px-5 py-3 font-medium">Prioritas</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                  <th className="px-5 py-3 font-medium">Arahan & Tindak Lanjut</th>
                  <th className="px-5 py-3 font-medium">Aksi</th>
                </tr>
              </thead>

              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={7} className="px-5 py-10 text-center text-slate-400">
                      Memuat data masukan...
                    </td>
                  </tr>
                ) : filteredItems.length > 0 ? (
                  filteredItems.map((item, index) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-5 py-4">{index + 1}</td>
                      <td className="px-5 py-4">
                        <div className="font-medium">{item.nama_pengirim ?? item.sumber_masukan}</div>
                        <div className="text-xs text-slate-400">
                          {getUnitName(item.interaksi?.unit_id)}
                          {item.tiket_wali_murid_id ? ` · ${item.tiket_wali_murid_id}` : ""}
                        </div>
                      </td>
                      <td className="max-w-xs px-5 py-4">
                        <div className="font-medium text-slate-800">{item.judul_masukan}</div>
                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-400">
                          <span>{item.jenis_masukan}</span>
                          {(item.chat_sessions_count ?? 0) > 1 && (
                            <span className="rounded-full bg-[#eaf1ff] px-2 py-0.5 text-[10px] font-semibold text-[#1d5fd6]">
                              {item.chat_sessions_count} percakapan
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="px-5 py-4">
                        <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${
                          prioritasBadge[item.prioritas] ?? "bg-slate-100 text-slate-600"
                        }`}>
                          {item.prioritas}
                        </span>
                      </td>
                      <td className="px-5 py-4">
                        <span className={`rounded-full border px-2.5 py-0.5 text-xs font-medium capitalize ${
                          statusBadge[item.status_masukan] ?? "bg-slate-100 text-slate-700"
                        }`}>
                          {item.status_masukan}
                        </span>
                        {item.is_sla_overdue && (
                          <div className="mt-1">
                            <span className="rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold text-red-700">
                              Lewat SLA (&gt;24j)
                            </span>
                          </div>
                        )}
                      </td>
                      <td className="max-w-xs px-5 py-4">
                        {item.arahan_pimpinan ? (
                          <p className="truncate text-xs font-medium text-slate-700">
                            Arahan: {item.arahan_pimpinan}
                          </p>
                        ) : (
                          <p className="text-xs text-slate-400">Belum ada arahan</p>
                        )}
                        <p className="mt-0.5 text-[11px] text-slate-500">
                          {(item.tindak_lanjut?.length ?? 0) > 0
                            ? `${item.tindak_lanjut?.length} tindak lanjut`
                            : "Belum ditindaklanjuti"}
                        </p>
                      </td>
                      <td className="px-5 py-4">
                        <Link
                          href={`/masukan/${item.id}`}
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
                    <td colSpan={7} className="px-5 py-10 text-center text-slate-400">
                      Belum ada data masukan pada cakupan ini.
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
