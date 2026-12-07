"use client";

import Image from "next/image";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Printer, ArrowLeft, ExternalLink } from "lucide-react";
import AppSidebar from "@/components/app-sidebar";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggal } from "@/lib/format-date";
import { getBidangHumasLabel } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type ChecklistItem = {
  id: number;
  judul_tugas: string;
  tahap: string;
  penanggung_jawab: string | null;
  batas_waktu: string | null;
  is_selesai: boolean;
  diselesaikan_oleh?: { id: number; name: string } | null;
};

type KegiatanDetail = {
  id: number;
  nama_kegiatan: string;
  tujuan: string | null;
  lingkup: string;
  bidang_humas?: string | null;
  tahun_perencanaan: number;
  unit_pengaju_id: number | null;
  tanggal_mulai: string;
  tanggal_selesai: string | null;
  pic_name: string | null;
  anggaran: string | null;
  lokasi_kegiatan?: string | null;
  jumlah_peserta?: number | null;
  deskripsi: string | null;
  tautan_dokumentasi?: string | null;
  catatan_dokumentasi?: string | null;
  penanggung_jawab_dokumentasi?: string | null;
  status: string;
  catatan_evaluasi: string | null;
  keputusan_evaluasi: string | null;
  rekomendasi_tahun_berikutnya: string | null;
  checklist_total?: number;
  checklist_selesai?: number;
  progres_persen?: number;
  checklist?: ChecklistItem[];
  pengaju?: { name: string } | null;
};

const keputusanText: Record<string, string> = {
  dilanjutkan_tahun_berikutnya: "Dilanjutkan Tahun Berikutnya",
  dilanjutkan_dengan_perbaikan: "Dilanjutkan dengan Perbaikan",
  tidak_dilanjutkan: "Tidak Dilanjutkan",
};

export default function LaporanPerKegiatanPage() {
  const params = useParams();
  const id = params.id as string;
  const { getUnitName } = useMdmUnits();

  const [item, setItem] = useState<KegiatanDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch(`${API}/api/perencanaan/${id}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then(async (r) => {
        if (!r.ok) {
          const j = await r.json().catch(() => null);
          throw new Error(j?.message || "Gagal memuat laporan kegiatan.");
        }
        return r.json();
      })
      .then((json) => setItem(json.data ?? null))
      .catch((err) => setError(err instanceof Error ? err.message : "Terjadi kesalahan."))
      .finally(() => setLoading(false));
  }, [id]);

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex print:block print:bg-white">
      <div className="print:hidden">
        <AppSidebar />
      </div>

      <main className="min-w-0 flex-1 p-6 md:p-8 print:p-0">
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
          <Link
            href={`/perencanaan-kegiatan/${id}`}
            className="inline-flex items-center gap-1.5 text-sm font-medium text-[#1d5fd6] hover:underline"
          >
            <ArrowLeft className="h-4 w-4" />
            <span>Kembali ke Detail Kegiatan</span>
          </Link>

          {item && (
            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-2 rounded-lg bg-[#0b1f4b] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#1d5fd6]"
            >
              <Printer className="h-4 w-4" />
              <span>Cetak / Simpan PDF Laporan Kegiatan</span>
            </button>
          )}
        </div>

        {loading ? (
          <div className="rounded-xl border bg-white p-10 text-center text-sm text-slate-400">
            Menyiapkan laporan kegiatan...
          </div>
        ) : error || !item ? (
          <div className="rounded-xl border border-red-200 bg-white p-8 text-center text-sm text-red-600">
            {error ?? "Data kegiatan tidak ditemukan."}
          </div>
        ) : (
          <article className="mx-auto max-w-4xl rounded-xl border border-slate-200 bg-white p-8 shadow-sm print:border-0 print:shadow-none print:p-4">
            {/* Kop Laporan Yayasan */}
            <header className="flex items-center justify-between border-b-2 border-[#0b1f4b] pb-4">
              <div className="flex items-center gap-3">
                <Image
                  src="/images/logo-putra-harapan.png"
                  alt="Logo Yayasan Putra Harapan"
                  width={48}
                  height={48}
                  className="h-12 w-12 object-contain"
                />
                <div>
                  <p className="text-xs font-semibold uppercase tracking-wider text-[#1d5fd6]">
                    Laporan Pelaksanaan Kegiatan Humas
                  </p>
                  <h1 className="text-xl font-bold text-[#0b1f4b]">Yayasan Putra Harapan</h1>
                </div>
              </div>
              <div className="text-right text-xs text-slate-500">
                <p>No. Dokumen: HUM-{item.tahun_perencanaan}-{String(item.id).padStart(4, "0")}</p>
                <p>Status: <span className="font-semibold uppercase text-[#0b1f4b]">{item.status.replace("_", " ")}</span></p>
              </div>
            </header>

            {/* Judul & Identitas Kegiatan */}
            <section className="mt-6">
              <h2 className="text-lg font-bold text-[#0b1f4b]">{item.nama_kegiatan}</h2>
              <div className="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-[#f6f8fc] p-4 text-sm sm:grid-cols-2">
                <div>
                  <span className="text-xs text-slate-500">Bidang Humas</span>
                  <p className="font-semibold text-slate-800">{getBidangHumasLabel(item.bidang_humas)}</p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Lingkup &amp; Unit</span>
                  <p className="font-semibold capitalize text-slate-800">
                    {item.lingkup.replace("_", " ")} · {getUnitName(item.unit_pengaju_id)}
                  </p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Tanggal Pelaksanaan</span>
                  <p className="font-medium text-slate-800">
                    {item.tanggal_selesai && item.tanggal_selesai !== item.tanggal_mulai
                      ? `${formatTanggal(item.tanggal_mulai)} s.d. ${formatTanggal(item.tanggal_selesai)}`
                      : formatTanggal(item.tanggal_mulai)}
                  </p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Lokasi / Tempat</span>
                  <p className="font-medium text-slate-800">{item.lokasi_kegiatan || "-"}</p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">PIC Kegiatan</span>
                  <p className="font-medium text-slate-800">{item.pic_name || "-"}</p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Bagian / PJ Dokumentasi</span>
                  <p className="font-medium text-slate-800">{item.penanggung_jawab_dokumentasi || "-"}</p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Jumlah Peserta / Sasaran</span>
                  <p className="font-medium text-slate-800">
                    {item.jumlah_peserta !== null && item.jumlah_peserta !== undefined
                      ? `${item.jumlah_peserta.toLocaleString("id-ID")} orang`
                      : "-"}
                  </p>
                </div>
                <div>
                  <span className="text-xs text-slate-500">Anggaran</span>
                  <p className="font-medium text-slate-800">
                    {item.anggaran && Number(item.anggaran) > 0
                      ? `Rp ${Number(item.anggaran).toLocaleString("id-ID")}`
                      : "Tanpa anggaran khusus"}
                  </p>
                </div>
              </div>
            </section>

            {/* Tujuan & Deskripsi */}
            <section className="mt-5 space-y-3 text-sm">
              <div>
                <h3 className="font-semibold text-[#0b1f4b]">A. Tujuan &amp; Uraian Kegiatan</h3>
                <p className="mt-1 whitespace-pre-line text-slate-700">{item.tujuan || "-"}</p>
                {item.deskripsi && (
                  <p className="mt-2 whitespace-pre-line text-slate-600">{item.deskripsi}</p>
                )}
              </div>
            </section>

            {/* Dokumentasi */}
            <section className="mt-5 text-sm">
              <h3 className="font-semibold text-[#0b1f4b]">B. Arsip &amp; Tautan Dokumentasi</h3>
              <div className="mt-2 rounded-lg border border-slate-200 p-4 space-y-2">
                <div>
                  <span className="text-xs text-slate-500">Tautan Foto / Berkas Dokumentasi:</span>
                  {item.tautan_dokumentasi ? (
                    <p className="mt-0.5 break-all">
                      <a
                        href={item.tautan_dokumentasi}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 font-medium text-[#1d5fd6] hover:underline"
                      >
                        <span>{item.tautan_dokumentasi}</span>
                        <ExternalLink className="h-3.5 w-3.5 print:hidden" />
                      </a>
                    </p>
                  ) : (
                    <p className="text-slate-400">Belum ada tautan dokumentasi yang dilampirkan.</p>
                  )}
                </div>
                {item.catatan_dokumentasi && (
                  <div>
                    <span className="text-xs text-slate-500">Catatan Bagian Dokumentasi:</span>
                    <p className="mt-0.5 whitespace-pre-line text-slate-700">{item.catatan_dokumentasi}</p>
                  </div>
                )}
              </div>
            </section>

            {/* Realisasi Checklist */}
            <section className="mt-5 text-sm">
              <div className="flex items-center justify-between">
                <h3 className="font-semibold text-[#0b1f4b]">C. Ringkasan Checklist Aktivitas</h3>
                <span className="text-xs font-semibold text-slate-600">
                  Selesai: {item.checklist_selesai ?? 0}/{item.checklist_total ?? 0} ({item.progres_persen ?? 0}%)
                </span>
              </div>
              {item.checklist && item.checklist.length > 0 ? (
                <table className="mt-2 w-full border-collapse border border-slate-200 text-xs">
                  <thead className="bg-slate-50 text-slate-600">
                    <tr>
                      <th className="border border-slate-200 px-2.5 py-2 text-left">No</th>
                      <th className="border border-slate-200 px-2.5 py-2 text-left">Tahap</th>
                      <th className="border border-slate-200 px-2.5 py-2 text-left">Tugas</th>
                      <th className="border border-slate-200 px-2.5 py-2 text-left">PJ</th>
                      <th className="border border-slate-200 px-2.5 py-2 text-left">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    {item.checklist.map((c, idx) => (
                      <tr key={c.id}>
                        <td className="border border-slate-200 px-2.5 py-1.5">{idx + 1}</td>
                        <td className="border border-slate-200 px-2.5 py-1.5 capitalize">{c.tahap.replace("_", " ")}</td>
                        <td className="border border-slate-200 px-2.5 py-1.5">{c.judul_tugas}</td>
                        <td className="border border-slate-200 px-2.5 py-1.5">{c.penanggung_jawab || "-"}</td>
                        <td className="border border-slate-200 px-2.5 py-1.5 font-medium">
                          {c.is_selesai ? "Selesai" : "Belum"}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              ) : (
                <p className="mt-1 text-slate-400">Tidak ada item checklist aktivitas.</p>
              )}
            </section>

            {/* Hasil Evaluasi */}
            <section className="mt-5 text-sm">
              <h3 className="font-semibold text-[#0b1f4b]">D. Evaluasi &amp; Rekomendasi</h3>
              {item.catatan_evaluasi ? (
                <div className="mt-2 rounded-lg border border-slate-200 p-4 space-y-2">
                  {item.keputusan_evaluasi && (
                    <p className="text-xs font-semibold text-emerald-700">
                      Keputusan: {keputusanText[item.keputusan_evaluasi] ?? item.keputusan_evaluasi}
                    </p>
                  )}
                  <p className="whitespace-pre-line text-slate-700">{item.catatan_evaluasi}</p>
                  {item.rekomendasi_tahun_berikutnya && (
                    <p className="border-t border-slate-100 pt-2 text-xs text-slate-600">
                      <strong>Rekomendasi Tahun Berikutnya:</strong> {item.rekomendasi_tahun_berikutnya}
                    </p>
                  )}
                </div>
              ) : (
                <p className="mt-1 text-slate-400">Evaluasi belum diisi.</p>
              )}
            </section>

            {/* Tanda Tangan */}
            <footer className="mt-10 grid grid-cols-2 gap-8 border-t border-slate-200 pt-6 text-center text-xs text-slate-600">
              <div>
                <p>Dilaporkan oleh,</p>
                <p className="mt-14 font-semibold text-slate-900 underline">
                  {item.pic_name || item.pengaju?.name || "Penanggung Jawab Kegiatan"}
                </p>
              </div>
              <div>
                <p>Mengetahui,</p>
                <p className="mt-14 font-semibold text-slate-900 underline">
                  Pimpinan / Ketua Yayasan Putra Harapan
                </p>
              </div>
            </footer>
          </article>
        )}
      </main>
    </div>
  );
}
