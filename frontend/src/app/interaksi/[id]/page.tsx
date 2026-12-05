"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";
import { CheckCircle2, Clock, ArrowRightCircle, AlertTriangle, Inbox } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type TindakLanjutItem = {
  id: number;
  tanggal_tindak_lanjut: string;
  deskripsi_tindak_lanjut: string;
  hasil_tindak_lanjut: string | null;
  status: string;
  petugas?: { name: string } | null;
};

type InteraksiDetail = {
  id: number;
  unit_id: number | null;
  master_stakeholder_id: number | null;
  tanggal_interaksi: string;
  jenis_interaksi: string;
  topik_interaksi: string;
  deskripsi: string | null;
  sumber_interaksi: string;
  status: "tercatat" | "perlu_tindak_lanjut" | "selesai";
  masukan?: {
    id: number;
    jenis_masukan: string;
    judul_masukan: string;
    isi_masukan: string;
    prioritas: string;
    status_masukan: string;
    arahan_pimpinan: string | null;
    pemberi_arahan?: { name: string } | null;
    tindak_lanjut?: TindakLanjutItem[];
  } | null;
};

const steps = [
  { key: "tercatat", label: "1. Tercatat" },
  { key: "perlu_tindak_lanjut", label: "2. Perlu Tindak Lanjut" },
  { key: "selesai", label: "3. Selesai" },
];

export default function DetailInteraksiPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<InteraksiDetail | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  const [showEskalasi, setShowEskalasi] = useState(false);
  const [prioritas, setPrioritas] = useState("normal");
  const [jenisMasukan, setJenisMasukan] = useState("Keluhan");

  const loadDetail = useCallback(async () => {
    setLoading(true);
    try {
      const [userRes, dataRes] = await Promise.all([
        fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }),
        fetch(`${API}/api/interaksi/${id}`, { credentials: "include", headers: { Accept: "application/json" } }),
      ]);
      if (userRes.ok) {
        const u = await userRes.json();
        setPermissions(u.permissions ?? []);
      }
      if (dataRes.ok) {
        const d = await dataRes.json();
        setItem(d.data);
      }
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  const canUpdate = permissions.includes("interaksi.update");
  const canCreate = permissions.includes("interaksi.create");

  async function updateStatus(statusBaru: "tercatat" | "perlu_tindak_lanjut" | "selesai") {
    setBusy(true);
    setMessage(null);
    try {
      const r = await fetch(`${API}/api/interaksi/${id}`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({ status: statusBaru }),
      });
      if (r.ok) {
        setMessage("Status interaksi berhasil diperbarui.");
        await loadDetail();
      }
    } finally {
      setBusy(false);
    }
  }

  async function eskalasiKeMasukan(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setMessage(null);
    try {
      const r = await fetch(`${API}/api/interaksi/${id}/eskalasi`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          jenis_masukan: jenisMasukan,
          prioritas,
        }),
      });
      if (r.ok) {
        setShowEskalasi(false);
        setMessage("Interaksi berhasil dieskalasi dan ditautkan ke data Masukan.");
        await loadDetail();
      }
    } finally {
      setBusy(false);
    }
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8 text-center text-slate-400">Memuat detail interaksi...</main>
      </div>
    );
  }

  if (!item) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8">
          <p className="text-red-600 font-medium">Data interaksi tidak ditemukan atau akses ditolak.</p>
          <Link href="/interaksi" className="mt-3 inline-block text-sm text-blue-600 hover:underline">← Kembali</Link>
        </main>
      </div>
    );
  }

  const currentStatus = item.status || (item.masukan ? (item.masukan.status_masukan === "selesai" ? "selesai" : "perlu_tindak_lanjut") : "tercatat");
  const currentIdx = steps.findIndex((s) => s.key === currentStatus);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/interaksi" className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Data Interaksi
          </Link>

          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold text-[#0b1f4b]">{item.topik_interaksi}</h1>
              <p className="mt-1 text-sm text-slate-500">
                {getUnitName(item.unit_id)} · {formatTanggalWaktu(item.tanggal_interaksi)}
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {canUpdate && (
                <>
                  {currentStatus !== "perlu_tindak_lanjut" && (
                    <button
                      disabled={busy}
                      onClick={() => updateStatus("perlu_tindak_lanjut")}
                      className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100"
                    >
                      Tandai Perlu Tindak Lanjut
                    </button>
                  )}
                  {currentStatus !== "selesai" && (
                    <button
                      disabled={busy}
                      onClick={() => updateStatus("selesai")}
                      className="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                      Tandai Selesai
                    </button>
                  )}
                </>
              )}
              {canCreate && !item.masukan && (
                <button
                  onClick={() => setShowEskalasi(true)}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                >
                  <ArrowRightCircle className="h-4 w-4" />
                  <span>Eskalasi ke Masukan</span>
                </button>
              )}
            </div>
          </div>
        </div>

        {message && (
          <div className="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {message}
          </div>
        )}

        {/* Alur Progres Status Interaksi */}
        <div className="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-400">
            Alur Status Interaksi
          </p>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            {steps.map((step, idx) => {
              const active = idx <= currentIdx;
              const isCurrent = step.key === currentStatus;
              return (
                <div
                  key={step.key}
                  className={`flex items-center gap-2.5 rounded-lg border px-4 py-3 text-sm font-medium ${
                    isCurrent
                      ? "border-blue-500 bg-blue-50 text-blue-800"
                      : active
                        ? "border-emerald-200 bg-emerald-50 text-emerald-700"
                        : "border-slate-200 bg-slate-50 text-slate-400"
                  }`}
                >
                  {active ? <CheckCircle2 className="h-4 w-4 shrink-0" /> : <Clock className="h-4 w-4 shrink-0" />}
                  <span>{step.label}</span>
                </div>
              );
            })}
          </div>
        </div>

        {/* Informasi Interaksi */}
        <div className="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 className="mb-4 text-base font-semibold text-slate-900">Informasi Interaksi</h2>
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 text-sm">
            <div>
              <p className="text-slate-500">Jenis Interaksi</p>
              <p className="mt-1 font-medium">{item.jenis_interaksi}</p>
            </div>
            <div>
              <p className="text-slate-500">Sumber Komunikasi</p>
              <p className="mt-1 font-medium">{item.sumber_interaksi}</p>
            </div>
            <div>
              <p className="text-slate-500">Unit</p>
              <p className="mt-1 font-medium">{getUnitName(item.unit_id)}</p>
            </div>
            <div>
              <p className="text-slate-500">ID Stakeholder MDM</p>
              <p className="mt-1 font-medium">
                {item.master_stakeholder_id ? `#${item.master_stakeholder_id}` : "Non-MDM / Umum"}
              </p>
            </div>
          </div>
          <div className="mt-5 border-t border-slate-100 pt-4 text-sm">
            <p className="text-slate-500">Deskripsi</p>
            <p className="mt-1 leading-6 text-slate-700">{item.deskripsi || "-"}</p>
          </div>
        </div>

        {/* Informasi Masukan & Tindak Lanjut */}
        {item.masukan ? (
          <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div className="mb-4 flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Inbox className="h-5 w-5 text-amber-600" />
                <h2 className="text-base font-semibold">Masukan & Tindak Lanjut Tertaut</h2>
              </div>
              <Link
                href={`/masukan/${item.masukan.id}`}
                className="rounded-lg bg-[#0b1f4b] px-3 py-1.5 text-xs font-medium text-white transition hover:bg-[#1d5fd6]"
              >
                Buka Detail Masukan →
              </Link>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 text-sm mb-4">
              <div>
                <p className="text-slate-500">Judul Masukan</p>
                <p className="mt-1 font-semibold">{item.masukan.judul_masukan}</p>
              </div>
              <div>
                <p className="text-slate-500">Prioritas</p>
                <p className="mt-1 font-medium capitalize">{item.masukan.prioritas}</p>
              </div>
              <div>
                <p className="text-slate-500">Status Masukan</p>
                <p className="mt-1 font-semibold capitalize text-blue-700">{item.masukan.status_masukan}</p>
              </div>
            </div>

            {item.masukan.arahan_pimpinan && (
              <div className="mb-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm">
                <p className="font-semibold text-blue-900">
                  Arahan Pimpinan ({item.masukan.pemberi_arahan?.name ?? "Pimpinan"}):
                </p>
                <p className="mt-1 text-blue-800">{item.masukan.arahan_pimpinan}</p>
              </div>
            )}

            {item.masukan.tindak_lanjut && item.masukan.tindak_lanjut.length > 0 && (
              <div className="space-y-2 border-t border-slate-100 pt-4">
                <p className="text-xs font-semibold uppercase text-slate-400">Riwayat Tindak Lanjut</p>
                {item.masukan.tindak_lanjut.map((tl) => (
                  <div key={tl.id} className="rounded-lg bg-slate-50 p-3 text-sm border border-slate-100">
                    <div className="flex items-center justify-between">
                      <span className="font-medium text-slate-800">{tl.deskripsi_tindak_lanjut}</span>
                      <span className="text-xs font-semibold capitalize text-emerald-700">{tl.status}</span>
                    </div>
                    {tl.hasil_tindak_lanjut && <p className="mt-1 text-xs text-slate-600">Hasil: {tl.hasil_tindak_lanjut}</p>}
                  </div>
                ))}
              </div>
            )}
          </div>
        ) : (
          <div className="rounded-xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">
            Interaksi ini belum dieskalasi menjadi tiket Masukan / Tindak Lanjut.
          </div>
        )}

        {showEskalasi && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
              <div className="mb-3 flex items-center gap-2 text-amber-700">
                <AlertTriangle className="h-5 w-5" />
                <h3 className="text-lg font-bold text-slate-900">Eskalasi ke Masukan</h3>
              </div>
              <p className="mb-4 text-xs text-slate-500">
                Interaksi akan ditautkan ke antrean Masukan & status interaksi otomatis berubah menjadi Perlu Tindak Lanjut.
              </p>
              <form onSubmit={eskalasiKeMasukan} className="space-y-3 text-sm">
                <div>
                  <label className="block font-medium mb-1">Jenis Masukan</label>
                  <select value={jenisMasukan} onChange={(e) => setJenisMasukan(e.target.value)} className="w-full rounded-lg border px-3 py-2">
                    <option value="Keluhan">Keluhan</option>
                    <option value="Pertanyaan">Pertanyaan</option>
                    <option value="Saran">Saran</option>
                    <option value="Laporan Internal">Laporan Internal</option>
                  </select>
                </div>
                <div>
                  <label className="block font-medium mb-1">Prioritas</label>
                  <select value={prioritas} onChange={(e) => setPrioritas(e.target.value)} className="w-full rounded-lg border px-3 py-2">
                    <option value="rendah">Rendah</option>
                    <option value="normal">Normal</option>
                    <option value="tinggi">Tinggi</option>
                    <option value="mendesak">Mendesak</option>
                  </select>
                </div>
                <div className="flex justify-end gap-2 pt-2">
                  <button type="button" onClick={() => setShowEskalasi(false)} className="rounded-lg border px-4 py-2">Batal</button>
                  <button type="submit" disabled={busy} className="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white">
                    {busy ? "Memproses..." : "Eskalasi Sekarang"}
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
