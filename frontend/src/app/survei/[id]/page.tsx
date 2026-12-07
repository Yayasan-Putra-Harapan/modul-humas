"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type Pertanyaan = { id: string; teks: string; tipe: "rating" | "teks" };
type SurveiDetail = {
  id: number;
  unit_id: number | null;
  judul: string;
  deskripsi: string | null;
  status: string;
  tanggal_mulai: string | null;
  tanggal_selesai: string | null;
  respon_count: number;
  pertanyaan: Pertanyaan[];
};

export default function DetailSurveiPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<SurveiDetail | null>(null);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [namaResponden, setNamaResponden] = useState("");
  const [peranResponden, setPeranResponden] = useState("Wali Murid");
  const [kontakResponden, setKontakResponden] = useState("");
  const [jawaban, setJawaban] = useState<Record<string, string | number>>({});
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const [uRes, sRes] = await Promise.all([
        fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }),
        fetch(`${API}/api/survei/${id}`, { credentials: "include", headers: { Accept: "application/json" } }),
      ]);
      if (uRes.ok) {
        const u = await uRes.json();
        setPermissions(u.permissions ?? []);
      }
      if (sRes.ok) {
        const s = await sRes.json();
        setItem(s.data);
      }
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  async function submitRespon(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setNotice(null);
    setErrorMsg(null);
    try {
      const r = await fetch(`${API}/api/survei/${id}/respon`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          nama_responden: namaResponden,
          peran_responden: peranResponden,
          kontak_responden: kontakResponden,
          jawaban,
        }),
      });
      const json = await r.json();
      if (!r.ok) {
        setErrorMsg(json.message ?? "Gagal menyimpan respon survei.");
        return;
      }
      setNotice(json.message ?? "Respon disimpan.");
      setNamaResponden("");
      setKontakResponden("");
      setJawaban({});
      loadData();
    } finally {
      setSaving(false);
    }
  }

  async function toggleStatus(statusBaru: string) {
    await fetch(`${API}/api/survei/${id}`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({ status: statusBaru }),
    });
    loadData();
  }

  if (loading) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8 text-center text-slate-400">Memuat detail survei...</main>
      </div>
    );
  }

  if (!item) {
    return (
      <div className="min-h-screen bg-[#f6f8fc] md:flex">
        <AppSidebar />
        <main className="flex-1 p-8">
          <p className="font-semibold text-red-600">Survei tidak ditemukan atau akses ditolak.</p>
          <Link href="/survei" className="mt-3 inline-block text-sm text-blue-600 hover:underline">← Kembali</Link>
        </main>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/survei" className="text-sm text-slate-500 hover:text-slate-800">← Kembali ke Daftar Survei</Link>
          <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="text-2xl font-bold text-[#0b1f4b]">{item.judul}</h1>
              <p className="mt-1 text-sm text-slate-500">
                {getUnitName(item.unit_id)} · Periode: {formatTanggal(item.tanggal_mulai)} s.d. {formatTanggal(item.tanggal_selesai)} · {item.respon_count} Responden
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              {permissions.includes("survei.view_results") && (
                <Link href={`/survei/${item.id}/hasil`} className="rounded-lg bg-[#0b1f4b] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#1d5fd6]">
                  Lihat Rekap Hasil
                </Link>
              )}
              {permissions.includes("survei.update") && item.status === "aktif" && (
                <button onClick={() => toggleStatus("ditutup")} className="rounded-lg border border-red-200 px-3 py-2 text-xs font-medium text-red-600 hover:bg-red-50">
                  Tutup Survei
                </button>
              )}
            </div>
          </div>
        </div>

        {notice && <div className="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{notice}</div>}
        {errorMsg && <div className="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{errorMsg}</div>}

        <div className="max-w-3xl space-y-6">
          {item.deskripsi && (
            <div className="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600 shadow-sm">{item.deskripsi}</div>
          )}

          {item.status === "aktif" && (
            <form onSubmit={submitRespon} className="rounded-xl border border-slate-200 bg-white p-6 space-y-4 shadow-sm">
              <div>
                <h2 className="text-base font-semibold text-[#0b1f4b]">Input Respon Survei</h2>
                <p className="mt-0.5 text-xs text-slate-500">
                  Wajib mencantumkan identitas lengkap responden (tidak menerima pengisian anonim).
                </p>
              </div>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                  <label className="mb-1 block text-sm font-medium">Nama Lengkap Responden</label>
                  <input required minLength={3} value={namaResponden} onChange={(e) => setNamaResponden(e.target.value)} placeholder="Nama lengkap (bukan anonim)" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium">Status / Peran</label>
                  <select required value={peranResponden} onChange={(e) => setPeranResponden(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="Wali Murid">Wali Murid</option>
                    <option value="Calon Wali Murid">Calon Wali Murid</option>
                    <option value="Guru / Staf">Guru / Staf</option>
                    <option value="Masyarakat Umum">Masyarakat Umum</option>
                    <option value="Mitra Lembaga">Mitra Lembaga</option>
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium">No. WhatsApp / Email</label>
                  <input required value={kontakResponden} onChange={(e) => setKontakResponden(e.target.value)} placeholder="Contoh: 0812xxxx / email" className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
              </div>
              {item.pertanyaan.map((p, idx) => (
                <div key={p.id} className="space-y-1.5 border-t border-slate-100 pt-3">
                  <label className="block text-sm font-medium">{idx + 1}. {p.teks}</label>
                  {p.tipe === "rating" ? (
                    <select
                      required
                      value={jawaban[p.id] ?? ""}
                      onChange={(e) => setJawaban({ ...jawaban, [p.id]: Number(e.target.value) })}
                      className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                      <option value="">Pilih skor 1–5</option>
                      <option value={5}>5 — Sangat Baik</option>
                      <option value={4}>4 — Baik</option>
                      <option value={3}>3 — Cukup</option>
                      <option value={2}>2 — Kurang</option>
                      <option value={1}>1 — Sangat Kurang</option>
                    </select>
                  ) : (
                    <textarea
                      rows={2}
                      value={jawaban[p.id] ?? ""}
                      onChange={(e) => setJawaban({ ...jawaban, [p.id]: e.target.value })}
                      className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                  )}
                </div>
              ))}
              <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                {saving ? "Mengirim..." : "Kirim Respon Survei"}
              </button>
            </form>
          )}
        </div>
      </main>
    </div>
  );
}
