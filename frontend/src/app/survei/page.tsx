"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Plus, Search, BarChart3, CheckCircle2, Clock } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type SurveiItem = {
  id: number;
  unit_id: number | null;
  judul: string;
  deskripsi: string | null;
  status: string;
  tanggal_mulai: string | null;
  tanggal_selesai: string | null;
  respon_count: number;
};

export default function SurveiPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<SurveiItem[]>([]);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [kataKunci, setKataKunci] = useState("");
  const [filterStatus, setFilterStatus] = useState("Semua");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/survei`, { credentials: "include", headers: { Accept: "application/json" } })
        .then((r) => (r.ok ? r.json() : null)),
    ])
      .then(([userJson, dataJson]) => {
        if (userJson?.permissions) setPermissions(userJson.permissions);
        if (dataJson?.data?.data) setItems(dataJson.data.data);
      })
      .finally(() => setLoading(false));
  }, []);

  const canCreate = permissions.includes("survei.create");
  const canViewResults = permissions.includes("survei.view_results");

  const surveiTersaring = items.filter((survei) => {
    const cocokKataKunci = survei.judul.toLowerCase().includes(kataKunci.toLowerCase());
    const cocokStatus =
      filterStatus === "Semua" || survei.status === filterStatus.toLowerCase();
    return cocokKataKunci && cocokStatus;
  });

  return (
    <div className="min-h-screen bg-slate-50 text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
          <div>
            <h1 className="text-2xl font-bold text-slate-900">Survei Stakeholder</h1>
            <p className="mt-1 text-sm text-slate-500">
              Kelola survei untuk mengukur kepuasan dan citra yayasan.
            </p>
          </div>

          {canCreate && (
            <Link
              href="/survei/tambah"
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-700"
            >
              <Plus className="h-4 w-4" strokeWidth={2} />
              <span>Buat Survei</span>
            </Link>
          )}
        </div>

        <div className="mb-6 grid gap-4 sm:grid-cols-3">
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Total Survei</p>
              <BarChart3 className="h-4 w-4 text-slate-400" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-slate-900">{items.length}</p>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Survei Aktif</p>
              <Clock className="h-4 w-4 text-blue-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-blue-600">
              {items.filter((i) => i.status === "aktif").length}
            </p>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <p className="text-sm text-slate-500">Survei Ditutup</p>
              <CheckCircle2 className="h-4 w-4 text-green-500" strokeWidth={1.75} />
            </div>
            <p className="mt-2 text-2xl font-bold text-green-600">
              {items.filter((i) => i.status === "ditutup").length}
            </p>
          </div>
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-5">
          <div className="mb-5 flex flex-col gap-3 sm:flex-row">
            <div className="relative w-full">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" strokeWidth={1.75} />
              <input
                type="text"
                value={kataKunci}
                onChange={(e) => setKataKunci(e.target.value)}
                placeholder="Cari judul survei..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-slate-500"
              />
            </div>

            <select
              value={filterStatus}
              onChange={(e) => setFilterStatus(e.target.value)}
              className="rounded-lg border border-slate-300 px-4 py-2 text-sm outline-none focus:border-slate-500"
            >
              <option value="Semua">Semua Status</option>
              <option value="aktif">Aktif</option>
              <option value="draft">Draft</option>
              <option value="ditutup">Ditutup</option>
            </select>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full min-w-[750px] text-left text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-slate-500">
                  <th className="px-4 py-3 font-medium">Judul Survei</th>
                  <th className="px-4 py-3 font-medium">Cakupan</th>
                  <th className="px-4 py-3 font-medium">Periode</th>
                  <th className="px-4 py-3 font-medium">Responden</th>
                  <th className="px-4 py-3 font-medium">Status</th>
                  <th className="px-4 py-3 font-medium">Aksi</th>
                </tr>
              </thead>

              <tbody>
                {loading ? (
                  <tr>
                    <td colSpan={6} className="px-4 py-10 text-center text-slate-400">
                      Memuat data survei...
                    </td>
                  </tr>
                ) : surveiTersaring.length > 0 ? (
                  surveiTersaring.map((survei) => (
                    <tr key={survei.id} className="border-b border-slate-100 hover:bg-slate-50">
                      <td className="px-4 py-4 font-medium text-slate-800">{survei.judul}</td>
                      <td className="px-4 py-4">
                        {getUnitName(survei.unit_id)}
                      </td>
                      <td className="px-4 py-4">
                        <div>{formatTanggal(survei.tanggal_mulai)}</div>
                        <div className="text-xs text-slate-400">
                          s.d. {formatTanggal(survei.tanggal_selesai)}
                        </div>
                      </td>
                      <td className="px-4 py-4">{survei.respon_count} orang</td>
                      <td className="px-4 py-4">
                        <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-700 capitalize">
                          {survei.status}
                        </span>
                      </td>
                      <td className="px-4 py-4 space-x-3">
                        <Link href={`/survei/${survei.id}`} className="font-medium text-blue-600 hover:underline">
                          Detail
                        </Link>
                        {canViewResults && (
                          <Link href={`/survei/${survei.id}/hasil`} className="font-medium text-emerald-600 hover:underline">
                            Hasil
                          </Link>
                        )}
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={6} className="px-4 py-10 text-center text-slate-400">
                      Belum ada survei pada cakupan ini.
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
