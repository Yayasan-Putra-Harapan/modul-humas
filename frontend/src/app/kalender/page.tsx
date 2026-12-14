"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState } from "react";
import { Calendar as CalendarIcon, ChevronLeft, ChevronRight, AlertTriangle, Handshake } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal, formatTanggalWaktu } from "@/lib/format-date";
import { API } from "@/lib/api";

type AgendaItem = {
  id: number;
  nama_kegiatan: string;
  lingkup: string;
  unit_pengaju_id: number | null;
  tanggal_mulai: string;
  tanggal_selesai: string | null;
  pic_name: string | null;
  status: string;
};

type RelasiJadwalItem = {
  id: string;
  sumber: "relasi" | "ppdb";
  ref_id: number;
  judul: string;
  nama_stakeholder: string;
  tipe_stakeholder: string;
  unit_id: number | null;
  tanggal: string | null;
  lokasi_atau_kanal: string | null;
  pic_name: string | null;
  status: string;
  url: string;
};

const namaBulan = [
  "Januari", "Februari", "Maret", "April", "Mei", "Juni",
  "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

const tipeLabels: Record<string, string> = {
  donatur: "Donatur",
  calon_siswa: "Calon Siswa",
  mitra_media: "Mitra / Media",
  alumni: "Alumni",
  orang_tua: "Orang Tua",
  komunitas: "Komunitas",
};

export default function KalenderPage() {
  const { getUnitName } = useMdmUnits();
  const now = new Date();
  const [bulan, setBulan] = useState(now.getMonth() + 1);
  const [tahun, setTahun] = useState(now.getFullYear());
  const [items, setItems] = useState<AgendaItem[]>([]);
  const [relasiJadwal, setRelasiJadwal] = useState<RelasiJadwalItem[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    fetch(`${API}/api/kalender?bulan=${bulan}&tahun=${tahun}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        if (!active) return;
        setItems(json?.data ?? []);
        setRelasiJadwal(json?.relasi_jadwal ?? []);
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [bulan, tahun]);

  const prevMonth = () => {
    setLoading(true);
    if (bulan === 1) { setBulan(12); setTahun((y) => y - 1); }
    else setBulan((b) => b - 1);
  };
  const nextMonth = () => {
    setLoading(true);
    if (bulan === 12) { setBulan(1); setTahun((y) => y + 1); }
    else setBulan((b) => b + 1);
  };

  // Deteksi tanggal yang memiliki > 1 kegiatan (potensi bentrok lintas unit)
  const countByDate: Record<string, number> = {};
  items.forEach((i) => {
    const d = i.tanggal_mulai.slice(0, 10);
    countByDate[d] = (countByDate[d] ?? 0) + 1;
  });
  const bentrokDates = Object.entries(countByDate).filter(([, c]) => c > 1);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-[#0b1f4b]">Kalender Agenda Humas</h1>
            <p className="mt-1 text-sm text-slate-500">
              Jadwal kegiatan Humas lintas unit serta jadwal relasi stakeholder & follow-up PPDB agar tidak bentrok.
            </p>
          </div>
          <div className="flex items-center gap-2 rounded-lg border bg-white px-3 py-1.5 shadow-sm">
            <button onClick={prevMonth} className="rounded p-1 hover:bg-slate-100">
              <ChevronLeft className="h-4 w-4" />
            </button>
            <span className="min-w-[130px] text-center text-sm font-semibold">
              {namaBulan[bulan - 1]} {tahun}
            </span>
            <button onClick={nextMonth} className="rounded p-1 hover:bg-slate-100">
              <ChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>

        {bentrokDates.length > 0 && (
          <div className="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
            <div>
              <p className="font-semibold">Deteksi Jadwal Bersamaan</p>
              <p className="mt-0.5 text-xs">
                Terdapat {bentrokDates.length} tanggal yang memiliki lebih dari 1 agenda kegiatan. Harap koordinasikan antar unit.
              </p>
            </div>
          </div>
        )}

        <div className="space-y-6">
          <div className="rounded-xl border bg-white p-6 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
              <CalendarIcon className="h-4 w-4 text-blue-600" />
              <h2 className="font-semibold">Agenda Kegiatan & Acara Bulan {namaBulan[bulan - 1]} {tahun}</h2>
            </div>

            {loading ? (
              <p className="py-8 text-center text-sm text-slate-400">Memuat jadwal...</p>
            ) : items.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-400">
                Belum ada kegiatan resmi terjadwal pada bulan ini.
              </p>
            ) : (
              <div className="space-y-3">
                {items.map((item) => {
                  const isConflict = (countByDate[item.tanggal_mulai.slice(0, 10)] ?? 0) > 1;
                  return (
                    <Link
                      key={item.id}
                      href={`/perencanaan-kegiatan/${item.id}`}
                      className={`flex flex-col justify-between gap-2 rounded-lg border p-4 transition hover:bg-slate-50 sm:flex-row sm:items-center ${
                        isConflict ? "border-amber-300 bg-amber-50/40" : "border-slate-200"
                      }`}
                    >
                      <div>
                        <div className="flex items-center gap-2">
                          <span className="font-semibold text-slate-900">{item.nama_kegiatan}</span>
                          {isConflict && (
                            <span className="rounded bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                              Tanggal Bersamaan
                            </span>
                          )}
                        </div>
                        <p className="mt-1 text-xs text-slate-500">
                          Lingkup: <span className="capitalize">{item.lingkup.replace("_", " ")}</span>
                          {" · "}
                          {item.unit_pengaju_id ? getUnitName(item.unit_pengaju_id) : "Seluruh Unit Yayasan"}
                          {item.pic_name ? ` · PIC: ${item.pic_name}` : ""}
                        </p>
                      </div>
                      <div className="flex items-center gap-3">
                        <span className="text-xs font-medium text-slate-600">
                          {formatTanggal(item.tanggal_mulai)}
                          {item.tanggal_selesai && item.tanggal_selesai.slice(0, 10) !== item.tanggal_mulai.slice(0, 10)
                            ? ` s.d. ${formatTanggal(item.tanggal_selesai)}`
                            : ""}
                        </span>
                        <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 capitalize">
                          {item.status.replace("_", " ")}
                        </span>
                      </div>
                    </Link>
                  );
                })}
              </div>
            )}
          </div>

          <div className="rounded-xl border bg-white p-6 shadow-sm">
            <div className="mb-4 flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
              <div className="flex items-center gap-2">
                <Handshake className="h-4 w-4 text-emerald-600" />
                <h2 className="font-semibold">
                  Jadwal Relasi Stakeholder & Follow-Up PPDB ({namaBulan[bulan - 1]} {tahun})
                </h2>
              </div>
              <Link href="/relasi-stakeholder" className="text-xs font-medium text-blue-600 hover:underline">
                Kelola Jadwal & Realisasi Relasi →
              </Link>
            </div>

            {loading ? (
              <p className="py-6 text-center text-sm text-slate-400">Memuat jadwal relasi...</p>
            ) : relasiJadwal.length === 0 ? (
              <p className="py-6 text-center text-sm text-slate-400">
                Belum ada jadwal kunjungan donatur, mitra, atau follow-up PPDB pada bulan ini.
              </p>
            ) : (
              <div className="space-y-3">
                {relasiJadwal.map((r) => (
                  <Link
                    key={r.id}
                    href={r.url}
                    className="flex flex-col justify-between gap-2 rounded-lg border border-slate-200 p-4 transition hover:bg-slate-50 sm:flex-row sm:items-center"
                  >
                    <div>
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold text-slate-900">{r.judul}</span>
                        <span className="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                          {tipeLabels[r.tipe_stakeholder] ?? r.tipe_stakeholder}
                        </span>
                      </div>
                      <p className="mt-1 text-xs text-slate-500">
                        Stakeholder: <strong>{r.nama_stakeholder}</strong>
                        {" · "}
                        {r.unit_id ? getUnitName(r.unit_id) : "Yayasan"}
                        {r.lokasi_atau_kanal ? ` · ${r.lokasi_atau_kanal}` : ""}
                        {r.pic_name ? ` · PIC: ${r.pic_name}` : ""}
                      </p>
                    </div>
                    <div className="flex items-center gap-3">
                      <span className="text-xs font-medium text-slate-600">
                        {formatTanggalWaktu(r.tanggal)}
                      </span>
                      <span
                        className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                          r.status === "terealisasi"
                            ? "bg-emerald-50 text-emerald-700"
                            : r.status === "dibatalkan" || r.status === "batal"
                              ? "bg-red-50 text-red-700"
                              : "bg-amber-50 text-amber-700"
                        }`}
                      >
                        {r.status.replace("_", " ")}
                      </span>
                    </div>
                  </Link>
                ))}
              </div>
            )}
          </div>
        </div>
      </main>
    </div>
  );
}
