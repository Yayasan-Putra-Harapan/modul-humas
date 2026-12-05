"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useState } from "react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

export default function EditPublikasiPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [judul, setJudul] = useState("");
  const [jenis, setJenis] = useState("Pengumuman");
  const [cakupanBoarding, setCakupanBoarding] = useState("");
  const [isi, setIsi] = useState("");
  const [tautan, setTautan] = useState("");
  const [autoPublish, setAutoPublish] = useState(false);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch(`${API}/api/publikasi/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((json) => {
        const d = json?.data;
        if (d) {
          setJudul(d.judul_publikasi ?? "");
          setJenis(d.jenis_publikasi ?? "Pengumuman");
          setCakupanBoarding(d.cakupan_boarding ?? "");
          setIsi(d.isi_publikasi ?? "");
          setTautan(d.tautan_dokumentasi ?? "");
          setAutoPublish(Boolean(d.auto_publish));
        }
      })
      .finally(() => setLoading(false));
  }, [id]);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const r = await fetch(`${API}/api/publikasi/${id}`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          judul_publikasi: judul,
          jenis_publikasi: jenis,
          ...(cakupanBoarding ? { cakupan_boarding: cakupanBoarding } : {}),
          isi_publikasi: isi,
          auto_publish: autoPublish,
          tautan_dokumentasi: tautan || null,
        }),
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal memperbarui publikasi.");
      router.push(`/publikasi/${id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href={`/publikasi/${id}`} className="text-sm text-slate-500 hover:text-slate-800">
            ← Kembali ke Detail Publikasi
          </Link>
          <h1 className="mt-3 text-2xl font-bold text-[#0b1f4b]">Edit Publikasi</h1>
        </div>
        {loading ? (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat data...</div>
        ) : (
          <form onSubmit={handleSubmit} className="max-w-3xl space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            {error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
            <div>
              <label className="mb-1.5 block text-sm font-medium">Judul Publikasi</label>
              <input required value={judul} onChange={(e) => setJudul(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Jenis Publikasi</label>
              <select value={jenis} onChange={(e) => setJenis(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                <option value="Pengumuman">Pengumuman</option>
                <option value="Kegiatan">Kegiatan</option>
                <option value="Prestasi">Prestasi</option>
                <option value="Informasi">Informasi</option>
              </select>
            </div>
            {cakupanBoarding && (
              <div>
                <label className="mb-1.5 block text-sm font-medium">Cakupan Boarding School</label>
                <select
                  value={cakupanBoarding}
                  onChange={(e) => setCakupanBoarding(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
                >
                  <option value="smp">Boarding SMP (ACC Kepsek SMP)</option>
                  <option value="sma">Boarding SMA (ACC Kepsek SMA)</option>
                  <option value="smp_sma">Boarding SMP &amp; SMA (ACC Kedua Kepsek)</option>
                </select>
              </div>
            )}
            <div>
              <label className="mb-1.5 block text-sm font-medium">Isi Publikasi</label>
              <textarea required rows={5} value={isi} onChange={(e) => setIsi(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium">Tautan Dokumentasi</label>
              <input value={tautan} onChange={(e) => setTautan(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <label className="flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
              <input type="checkbox" checked={autoPublish} onChange={(e) => setAutoPublish(e.target.checked)} />
              <span>Otomatis terbitkan ke Website / Landing Page setelah disetujui pimpinan</span>
            </label>
            <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
              <Link href={`/publikasi/${id}`} className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
              <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                {saving ? "Menyimpan..." : "Simpan Perubahan"}
              </button>
            </div>
          </form>
        )}
      </main>
    </div>
  );
}
