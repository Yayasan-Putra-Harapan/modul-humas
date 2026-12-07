"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useState } from "react";
import { CheckSquare } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

export default function EvaluasiKegiatanPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [catatanEvaluasi, setCatatanEvaluasi] = useState("");
  const [keputusan, setKeputusan] = useState("dilanjutkan_tahun_berikutnya");
  const [rekomendasi, setRekomendasi] = useState("");
  const [jumlahPeserta, setJumlahPeserta] = useState("");
  const [tautanDokumentasi, setTautanDokumentasi] = useState("");
  const [pjDokumentasi, setPjDokumentasi] = useState("");
  const [catatanDokumentasi, setCatatanDokumentasi] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setSaving(true);
    setError(null);

    try {
      const r = await fetch(`${API}/api/perencanaan/${id}/evaluasi`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          catatan_evaluasi: catatanEvaluasi,
          keputusan_evaluasi: keputusan,
          rekomendasi_tahun_berikutnya: rekomendasi || undefined,
          jumlah_peserta: jumlahPeserta ? Number(jumlahPeserta) : null,
          tautan_dokumentasi: tautanDokumentasi || undefined,
          penanggung_jawab_dokumentasi: pjDokumentasi || undefined,
          catatan_dokumentasi: catatanDokumentasi || undefined,
        }),
      });
      const json = await r.json();
      if (!r.ok) {
        throw new Error(json.message || "Gagal menyimpan evaluasi kegiatan.");
      }
      router.push(`/perencanaan-kegiatan/${id}`);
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
          <Link href={`/perencanaan-kegiatan/${id}`} className="text-sm text-slate-500 hover:text-slate-800">
            ← Kembali ke Detail Perencanaan
          </Link>
          <h1 className="mt-3 text-2xl font-bold text-[#0b1f4b]">Evaluasi & Checklist Tahunan Kegiatan</h1>
          <p className="mt-1 text-sm text-slate-500">
            Catat hasil pelaksanaan serta tentukan checklist rekomendasi untuk periode tahun ajaran berikutnya.
          </p>
        </div>

        <form onSubmit={handleSubmit} className="max-w-3xl space-y-6">
          {error && (
            <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
              {error}
            </div>
          )}

          <section className="rounded-xl border border-slate-200 bg-white p-6 space-y-5 shadow-sm">
            <div>
              <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                Hasil & Catatan Evaluasi Pelaksanaan
              </label>
              <textarea
                required
                rows={4}
                value={catatanEvaluasi}
                onChange={(e) => setCatatanEvaluasi(e.target.value)}
                placeholder="Jelaskan capaian, jumlah peserta, kendala di lapangan, dan realisasi kegiatan..."
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-2 flex items-center gap-1.5 text-sm font-semibold text-slate-800">
                <CheckSquare className="h-4 w-4 text-blue-600" />
                <span>Checklist Keputusan Evaluasi Tahunan</span>
              </label>
              <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3 text-sm">
                {[
                  {
                    value: "dilanjutkan_tahun_berikutnya",
                    title: "Dilanjutkan Tahun Berikutnya",
                    desc: "Program efektif & direkomendasikan rutin.",
                  },
                  {
                    value: "dilanjutkan_dengan_perbaikan",
                    title: "Dilanjutkan dengan Perbaikan",
                    desc: "Dilanjutkan dengan catatan penyesuaian.",
                  },
                  {
                    value: "tidak_dilanjutkan",
                    title: "Tidak Dilanjutkan",
                    desc: "Dihentikan pada periode berikutnya.",
                  },
                ].map((opt) => (
                  <label
                    key={opt.value}
                    className={`cursor-pointer rounded-xl border p-3.5 transition ${
                      keputusan === opt.value
                        ? "border-blue-600 bg-blue-50"
                        : "border-slate-200 hover:bg-slate-50"
                    }`}
                  >
                    <input
                      type="radio"
                      name="keputusan_evaluasi"
                      value={opt.value}
                      checked={keputusan === opt.value}
                      onChange={(e) => setKeputusan(e.target.value)}
                      className="sr-only"
                    />
                    <div className="font-semibold text-slate-900 text-xs">{opt.title}</div>
                    <p className="mt-1 text-[11px] text-slate-500">{opt.desc}</p>
                  </label>
                ))}
              </div>
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                Rekomendasi Tindak Lanjut untuk Tahun Berikutnya
              </label>
              <textarea
                rows={3}
                value={rekomendasi}
                onChange={(e) => setRekomendasi(e.target.value)}
                placeholder="Tuliskan rekomendasi konkret sebagai referensi penyusunan program tahun depan..."
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div className="grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                  Jumlah Peserta / Hadirin (Opsional)
                </label>
                <input
                  type="number"
                  min={0}
                  value={jumlahPeserta}
                  onChange={(e) => setJumlahPeserta(e.target.value)}
                  placeholder="Contoh: 120"
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                  Bagian / PJ Dokumentasi (Opsional)
                </label>
                <input
                  value={pjDokumentasi}
                  onChange={(e) => setPjDokumentasi(e.target.value)}
                  placeholder="Nama petugas dokumentasi"
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <div className="sm:col-span-2">
                <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                  Tautan Folder Dokumentasi Foto / Video / Berkas (Opsional)
                </label>
                <input
                  value={tautanDokumentasi}
                  onChange={(e) => setTautanDokumentasi(e.target.value)}
                  placeholder="https://drive.google.com/..."
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <div className="sm:col-span-2">
                <label className="mb-1.5 block text-sm font-semibold text-slate-800">
                  Catatan Dokumentasi (Opsional)
                </label>
                <textarea
                  rows={2}
                  value={catatanDokumentasi}
                  onChange={(e) => setCatatanDokumentasi(e.target.value)}
                  placeholder="Ringkasan foto, notulensi, atau arsip berkas yang disimpan..."
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
                />
              </div>
            </div>
          </section>

          <div className="flex justify-end gap-3">
            <Link
              href={`/perencanaan-kegiatan/${id}`}
              className="rounded-lg border border-slate-300 px-5 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100"
            >
              Batal
            </Link>
            <button
              type="submit"
              disabled={saving}
              className="rounded-lg bg-[#0b1f4b] px-5 py-2 text-sm font-medium text-white transition hover:bg-[#1d5fd6] disabled:opacity-50"
            >
              {saving ? "Menyimpan..." : "Simpan Evaluasi & Checklist"}
            </button>
          </div>
        </form>
      </main>
    </div>
  );
}
