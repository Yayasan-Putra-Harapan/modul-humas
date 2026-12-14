"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";
import { RefreshCw, Star } from "lucide-react";
import { API } from "@/lib/api";

type ResponItem = {
  id: number;
  nama_responden: string;
  peran_responden?: string | null;
  kontak_responden?: string | null;
  rata_rata_skor: string | null;
  jawaban: Record<string, string | number>;
  created_at: string;
};

type RekapPertanyaan = {
  id: string;
  teks: string;
  tipe: string;
  jumlah_jawaban: number;
  rata_rata: number | null;
};

type HasilData = {
  survei: {
    id: number;
    judul: string;
    unit_id: number | null;
    pertanyaan: Array<{ id: string; teks: string; tipe: string }>;
  };
  total_respon: number;
  rata_rata_skor: number | null;
  rekap_pertanyaan?: RekapPertanyaan[];
  respon: ResponItem[];
};

export default function HasilSurveiPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [data, setData] = useState<HasilData | null>(null);
  const [loading, setLoading] = useState(true);

  const loadHasil = useCallback(async () => {
    try {
      const r = await fetch(`${API}/api/survei/${id}/hasil`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      const json = r.ok ? await r.json() : null;
      setData(json?.data ?? null);
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadHasil();
  }, [loadHasil]);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <Link href={`/survei/${id}`} className="text-sm text-slate-500 hover:text-slate-800">
              ← Kembali ke Detail Survei
            </Link>
            <h1 className="mt-3 text-2xl font-bold text-[#0b1f4b]">Rekap Hasil Survei</h1>
          </div>
          <button
            type="button"
            onClick={() => {
              setLoading(true);
              loadHasil();
            }}
            className="inline-flex w-fit items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <RefreshCw className="h-3.5 w-3.5" />
            <span>Muat Ulang Data</span>
          </button>
        </div>

        {loading ? (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat hasil survei...</div>
        ) : !data ? (
          <div className="rounded-xl border bg-white p-8 text-red-600">Hasil survei tidak ditemukan atau akses ditolak.</div>
        ) : (
          <div className="max-w-4xl space-y-6">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div className="rounded-xl border bg-white p-5 shadow-sm">
                <p className="text-xs text-slate-500">Survei</p>
                <p className="mt-1 font-semibold text-slate-900">{data.survei.judul}</p>
                <p className="mt-0.5 text-xs text-slate-400">{getUnitName(data.survei.unit_id)}</p>
              </div>
              <div className="rounded-xl border bg-white p-5 shadow-sm">
                <p className="text-xs text-slate-500">Total Responden</p>
                <p className="mt-1 text-2xl font-bold text-blue-600">{data.total_respon} orang</p>
              </div>
              <div className="rounded-xl border bg-white p-5 shadow-sm">
                <p className="text-xs text-slate-500">Rata-rata Skor</p>
                <p className="mt-1 text-2xl font-bold text-emerald-600">{data.rata_rata_skor ?? "-"} / 5.0</p>
              </div>
            </div>

            {data.rekap_pertanyaan && data.rekap_pertanyaan.length > 0 && (
              <div className="rounded-xl border bg-white p-6 shadow-sm space-y-4">
                <h2 className="text-base font-semibold text-slate-900">Analisis Rata-Rata per Indikator</h2>
                <div className="space-y-3">
                  {data.rekap_pertanyaan.map((q) => (
                    <div key={q.id} className="rounded-lg border border-slate-100 bg-slate-50 p-3.5 text-sm">
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-medium text-slate-800">{q.teks}</span>
                        {q.tipe === "rating" ? (
                          <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                            <Star className="h-3 w-3" />
                            <span>{q.rata_rata ?? "-"} / 5 ({q.jumlah_jawaban} jawaban)</span>
                          </span>
                        ) : (
                          <span className="text-xs text-slate-500">{q.jumlah_jawaban} komentar teks</span>
                        )}
                      </div>
                      {q.tipe === "rating" && q.rata_rata !== null && (
                        <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-200">
                          <div
                            className="h-full rounded-full bg-emerald-500 transition-all"
                            style={{ width: `${Math.min(100, (q.rata_rata / 5) * 100)}%` }}
                          />
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            )}

            <div className="rounded-xl border bg-white p-6 shadow-sm space-y-4">
              <h2 className="text-base font-semibold">Daftar Jawaban Responden</h2>
              {data.respon.length === 0 ? (
                <p className="text-sm text-slate-400">Belum ada responden yang mengisi survei ini.</p>
              ) : (
                <div className="space-y-3">
                  {data.respon.map((r) => (
                    <div key={r.id} className="rounded-lg border border-slate-100 bg-slate-50 p-4 text-sm space-y-2">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="font-semibold text-[#0b1f4b]">{r.nama_responden}</span>
                          {r.peran_responden && (
                            <span className="rounded-full bg-[#eaf1ff] px-2 py-0.5 text-[11px] font-medium text-[#1d5fd6]">
                              {r.peran_responden}
                            </span>
                          )}
                          {r.kontak_responden && (
                            <span className="text-xs text-slate-500">· {r.kontak_responden}</span>
                          )}
                        </div>
                        <span
                          className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                            r.rata_rata_skor !== null && Number(r.rata_rata_skor) <= 2.5
                              ? "bg-red-50 text-red-700"
                              : "bg-emerald-50 text-emerald-700"
                          }`}
                        >
                          Skor: {r.rata_rata_skor ?? "-"}
                        </span>
                      </div>
                      <div className="space-y-1 text-xs text-slate-600">
                        {data.survei.pertanyaan.map((p) => (
                          <div key={p.id}>
                            <span className="font-medium">{p.teks}:</span> {String(r.jawaban?.[p.id] ?? "-")}
                          </div>
                        ))}
                      </div>
                      <p className="text-[11px] text-slate-400">{formatTanggalWaktu(r.created_at)}</p>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
