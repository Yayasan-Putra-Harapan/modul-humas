"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { History, Sparkles, ListChecks, Plus, Trash2 } from "lucide-react";
import { fetchCurrentUser } from "@/lib/current-user";
import { BIDANG_HUMAS_OPTIONS } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type ReferensiKegiatan = {
  id: number;
  nama_kegiatan: string;
  tahun_perencanaan: number;
  tujuan: string | null;
  lingkup: string;
  bidang_humas?: string | null;
  pic_name: string | null;
  anggaran: string | null;
  lokasi_kegiatan?: string | null;
  deskripsi: string | null;
  keputusan_evaluasi: string | null;
  catatan_evaluasi: string | null;
  rekomendasi_tahun_berikutnya: string | null;
};

type KaryawanOption = {
  id: number;
  mdm_karyawan_id?: number;
  user_id?: number | null;
  nama: string;
  unit: string | null;
  jabatan: string | null;
};

type UnitOption = {
  id: number;
  nama_unit: string;
};

const keputusanLabel: Record<string, string> = {
  dilanjutkan_tahun_berikutnya: "Dilanjutkan Tahun Berikutnya",
  dilanjutkan_dengan_perbaikan: "Dilanjutkan dengan Perbaikan",
  tidak_dilanjutkan: "Tidak Dilanjutkan",
};

export default function TambahPerencanaanPage() {
  const router = useRouter();

  const [userRole, setUserRole] = useState<string>("");
  const [referensiList, setReferensiList] = useState<ReferensiKegiatan[]>([]);
  const [karyawanList, setKaryawanList] = useState<KaryawanOption[]>([]);
  const [units, setUnits] = useState<UnitOption[]>([]);

  const [nama, setNama] = useState("");
  const [tahun, setTahun] = useState(String(new Date().getFullYear()));
  const [referensiId, setReferensiId] = useState("");
  const [lingkup, setLingkup] = useState("unit");
  const [bidangHumas, setBidangHumas] = useState("");
  const [lokasiKegiatan, setLokasiKegiatan] = useState("");
  const [pjDokumentasi, setPjDokumentasi] = useState("");
  const [unitTerlibat, setUnitTerlibat] = useState<number[]>([]);
  const [tanggalMulai, setTanggalMulai] = useState("");
  const [tanggalSelesai, setTanggalSelesai] = useState("");
  const [waktuKegiatan, setWaktuKegiatan] = useState("");
  const [tampilDiPublik, setTampilDiPublik] = useState(false);
  const [tujuan, setTujuan] = useState("");
  const [picName, setPicName] = useState("");
  const [picUserId, setPicUserId] = useState("");
  const [picMdmId, setPicMdmId] = useState("");
  const [anggaran, setAnggaran] = useState("");
  const [deskripsi, setDeskripsi] = useState("");
  const [checklistDraft, setChecklistDraft] = useState<Array<{ judul_tugas: string; tahap: string }>>([]);
  const [draftTugas, setDraftTugas] = useState("");
  const [draftTahap, setDraftTahap] = useState("persiapan");

  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      fetchCurrentUser(),
      fetch(`${API}/api/perencanaan/referensi-tahun-lalu?tahun_sekarang=${tahun}`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/karyawan-aktif`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/mdm/units`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ]).then(([u, refRes, karRes, unitRes]) => {
      if (u?.role) setUserRole(u.role);
      if (refRes?.data) setReferensiList(refRes.data);
      if (karRes?.data) setKaryawanList(karRes.data);
      if (unitRes?.data) setUnits(unitRes.data);
    });
  }, [tahun]);

  const selectedRef = referensiList.find((r) => String(r.id) === referensiId);

  function terapkanReferensi() {
    if (!selectedRef) return;
    if (!nama) setNama(`${selectedRef.nama_kegiatan} (${tahun})`);
    if (selectedRef.tujuan) setTujuan(selectedRef.tujuan);
    if (selectedRef.rekomendasi_tahun_berikutnya) {
      setDeskripsi(
        `Acuan evaluasi ${selectedRef.tahun_perencanaan}: ${selectedRef.rekomendasi_tahun_berikutnya}`
      );
    } else if (selectedRef.deskripsi) {
      setDeskripsi(selectedRef.deskripsi);
    }
    if (selectedRef.pic_name && !picName) setPicName(selectedRef.pic_name);
    if (selectedRef.anggaran && !anggaran) setAnggaran(String(selectedRef.anggaran));
    if (selectedRef.bidang_humas && !bidangHumas) setBidangHumas(selectedRef.bidang_humas);
    if (selectedRef.lokasi_kegiatan && !lokasiKegiatan) setLokasiKegiatan(selectedRef.lokasi_kegiatan);
  }

  function toggleUnit(uid: number) {
    setUnitTerlibat((prev) => (prev.includes(uid) ? prev.filter((id) => id !== uid) : [...prev, uid]));
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    setError(null);

    try {
      const r = await fetch(`${API}/api/perencanaan`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          nama_kegiatan: nama,
          tahun_perencanaan: Number(tahun),
          referensi_kegiatan_id: referensiId ? Number(referensiId) : null,
          lingkup: userRole === "humas_unit" ? "unit" : lingkup,
          bidang_humas: bidangHumas || null,
          lokasi_kegiatan: lokasiKegiatan || undefined,
          penanggung_jawab_dokumentasi: pjDokumentasi || undefined,
          unit_terlibat_ids: lingkup === "lintas_unit" ? unitTerlibat : undefined,
          tanggal_mulai: tanggalMulai,
          tanggal_selesai: tanggalSelesai || tanggalMulai,
          waktu_kegiatan: waktuKegiatan || undefined,
          tampil_di_publik: tampilDiPublik,
          tujuan: tujuan || undefined,
          pic_name: picName || undefined,
          pic_user_id: picUserId ? Number(picUserId) : null,
          pic_mdm_karyawan_id: picMdmId ? Number(picMdmId) : null,
          anggaran: anggaran ? Number(anggaran) : null,
          deskripsi: deskripsi || undefined,
          checklist: checklistDraft.length > 0 ? checklistDraft : undefined,
        }),
      });

      const json = await r.json();
      if (!r.ok) {
        throw new Error(json.message || "Gagal menyimpan perencanaan kegiatan.");
      }

      router.push(`/perencanaan-kegiatan/${json.data.id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6">
          <Link href="/perencanaan-kegiatan" className="text-sm text-blue-600 hover:underline">
            ← Kembali ke Perencanaan Kegiatan
          </Link>
          <h1 className="mt-3 text-2xl font-bold text-[#0b1f4b]">Tambah Perencanaan Kegiatan</h1>
          <p className="mt-1 text-sm text-slate-500">
            Susun rencana kegiatan baru dengan mengacu pada evaluasi kegiatan tahun sebelumnya.
          </p>
        </div>

        <form onSubmit={handleSubmit} className="max-w-4xl space-y-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          {error && (
            <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
              {error}
            </div>
          )}

          {/* Referensi Kegiatan Tahun Lalu */}
          <div className="rounded-xl border border-blue-200 bg-blue-50/60 p-4">
            <div className="flex items-center gap-2 text-blue-900 font-semibold text-sm mb-2">
              <History className="h-4 w-4" />
              <span>Referensi Kegiatan Tahun Sebelumnya (Opsional)</span>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
              <select
                value={referensiId}
                onChange={(e) => setReferensiId(e.target.value)}
                className="w-full rounded-lg border border-blue-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500"
              >
                <option value="">-- Tidak memakai referensi kegiatan sebelumnya --</option>
                {referensiList.map((ref) => (
                  <option key={ref.id} value={ref.id}>
                    [{ref.tahun_perencanaan}] {ref.nama_kegiatan}
                    {ref.keputusan_evaluasi ? ` — (${keputusanLabel[ref.keputusan_evaluasi] ?? ref.keputusan_evaluasi})` : ""}
                  </option>
                ))}
              </select>
              {selectedRef && (
                <button
                  type="button"
                  onClick={terapkanReferensi}
                  className="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                >
                  <Sparkles className="h-3.5 w-3.5" />
                  <span>Terapkan Acuan</span>
                </button>
              )}
            </div>

            {selectedRef && (
              <div className="mt-3 rounded-lg bg-white p-3 text-xs border border-blue-100 space-y-1">
                <div>
                  <span className="font-semibold text-slate-700">Keputusan Evaluasi: </span>
                  <span className="font-semibold text-blue-700">
                    {keputusanLabel[selectedRef.keputusan_evaluasi ?? ""] ?? "Selesai"}
                  </span>
                </div>
                {selectedRef.catatan_evaluasi && (
                  <p className="text-slate-600"><strong>Hasil Evaluasi:</strong> {selectedRef.catatan_evaluasi}</p>
                )}
                {selectedRef.rekomendasi_tahun_berikutnya && (
                  <p className="text-emerald-700"><strong>Rekomendasi Perbaikan:</strong> {selectedRef.rekomendasi_tahun_berikutnya}</p>
                )}
              </div>
            )}
          </div>

          <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
            <div>
              <label className="mb-1.5 block text-sm font-medium">Nama Kegiatan</label>
              <input
                required
                value={nama}
                onChange={(e) => setNama(e.target.value)}
                placeholder="Contoh: Open House & Tryout Akbar 2026"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Tahun Perencanaan</label>
              <select
                value={tahun}
                onChange={(e) => setTahun(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              >
                <option value="2025">2025</option>
                <option value="2026">2026</option>
                <option value="2027">2027</option>
              </select>
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Bidang Humas</label>
              <select
                value={bidangHumas}
                onChange={(e) => setBidangHumas(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              >
                <option value="">-- Pilih Bidang Humas (Opsional) --</option>
                {BIDANG_HUMAS_OPTIONS.map((b) => (
                  <option key={b.value} value={b.value}>
                    {b.label}
                  </option>
                ))}
              </select>
            </div>

            {userRole !== "humas_unit" && (
              <div>
                <label className="mb-1.5 block text-sm font-medium">Lingkup Kegiatan</label>
                <select
                  value={lingkup}
                  onChange={(e) => setLingkup(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
                >
                  <option value="yayasan">Tingkat Yayasan</option>
                  <option value="lintas_unit">Lintas Unit Sekolah</option>
                </select>
              </div>
            )}

            <div>
              <label className="mb-1.5 block text-sm font-medium">Lokasi / Tempat Kegiatan</label>
              <input
                value={lokasiKegiatan}
                onChange={(e) => setLokasiKegiatan(e.target.value)}
                placeholder="Contoh: Aula Sekolah / Masjid Al-Ikhlas"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">
                Estimasi Anggaran (Rp) <span className="text-xs font-normal text-slate-400">(Opsional)</span>
              </label>
              <input
                type="number"
                min={0}
                value={anggaran}
                onChange={(e) => setAnggaran(e.target.value)}
                placeholder="Kosongkan jika belum ada anggaran khusus"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Bagian / PJ Dokumentasi (Opsional)</label>
              <input
                value={pjDokumentasi}
                onChange={(e) => setPjDokumentasi(e.target.value)}
                placeholder="Nama petugas dokumentasi foto/video"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Tanggal Mulai</label>
              <input
                type="date"
                required
                value={tanggalMulai}
                onChange={(e) => setTanggalMulai(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Tanggal Selesai</label>
              <input
                type="date"
                value={tanggalSelesai}
                onChange={(e) => setTanggalSelesai(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">
                Jam / Waktu Kegiatan <span className="text-xs font-normal text-slate-400">(Opsional)</span>
              </label>
              <input
                value={waktuKegiatan}
                onChange={(e) => setWaktuKegiatan(e.target.value)}
                placeholder="Contoh: 08.00 atau 08.00 - 11.30"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div className="flex items-center rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5">
              <label className="flex cursor-pointer items-start gap-2.5 text-sm">
                <input
                  type="checkbox"
                  checked={tampilDiPublik}
                  onChange={(e) => setTampilDiPublik(e.target.checked)}
                  className="mt-0.5"
                />
                <span>
                  <span className="font-medium text-slate-800">Tampilkan di Agenda Landing Page</span>
                  <span className="block text-xs text-slate-500">
                    Centang bila acara terbuka untuk orang tua/masyarakat (tampil setelah disetujui pimpinan).
                  </span>
                </span>
              </label>
            </div>

            {userRole !== "humas_unit" && lingkup === "lintas_unit" && units.length > 0 && (
              <div className="md:col-span-2">
                <label className="mb-1.5 block text-sm font-medium">Pilih Unit Terlibat</label>
                <div className="flex flex-wrap gap-2">
                  {units.map((u) => (
                    <label key={u.id} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs cursor-pointer hover:bg-slate-50">
                      <input
                        type="checkbox"
                        checked={unitTerlibat.includes(u.id)}
                        onChange={() => toggleUnit(u.id)}
                      />
                      <span>{u.nama_unit}</span>
                    </label>
                  ))}
                </div>
              </div>
            )}

            <div className="md:col-span-2">
              <label className="mb-1.5 block text-sm font-medium">Tujuan Kegiatan</label>
              <textarea
                rows={3}
                value={tujuan}
                onChange={(e) => setTujuan(e.target.value)}
                placeholder="Jelaskan tujuan pelaksanaan kegiatan..."
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Pilih PIC (Seluruh Guru & Karyawan MDM)</label>
              <select
                value={picMdmId}
                onChange={(e) => {
                  const val = e.target.value;
                  setPicMdmId(val);
                  const found = karyawanList.find((k) => String(k.id) === val);
                  if (found) {
                    setPicName(found.nama);
                    setPicUserId(found.user_id ? String(found.user_id) : "");
                  } else {
                    setPicUserId("");
                  }
                }}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              >
                <option value="">-- Pilih Guru / Karyawan dari MDM --</option>
                <optgroup label="Guru / Tenaga Pengajar MDM">
                  {karyawanList
                    .filter((k) => (k.jabatan ?? "").toLowerCase() === "guru")
                    .map((k) => (
                      <option key={k.id} value={k.id}>
                        {k.nama} — Guru {k.unit ? `(${k.unit})` : ""}
                        {k.user_id ? " ✓ Punya Akun Portal" : ""}
                      </option>
                    ))}
                </optgroup>
                <optgroup label="Staf, Administrasi & Pimpinan MDM">
                  {karyawanList
                    .filter((k) => (k.jabatan ?? "").toLowerCase() !== "guru")
                    .map((k) => (
                      <option key={k.id} value={k.id}>
                        {k.nama} — {k.jabatan ?? "Karyawan"} {k.unit ? `(${k.unit})` : ""}
                        {k.user_id ? " ✓ Punya Akun Portal" : ""}
                      </option>
                    ))}
                </optgroup>
              </select>
              {picMdmId && (
                <p className="mt-1 text-xs text-slate-500">
                  {picUserId
                    ? "PIC terhubung ke akun Modul Humas — tugas akan tampil otomatis di Portal Guru & PIC."
                    : "Karyawan MDM ini belum memiliki akun login Modul Humas (hanya tercatat nama PIC-nya)."}
                </p>
              )}
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium">Nama PIC Terpilih</label>
              <input
                value={picName}
                onChange={(e) => setPicName(e.target.value)}
                placeholder="Terisi otomatis dari pilihan MDM (atau isi manual)"
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div className="md:col-span-2">
              <label className="mb-1.5 block text-sm font-medium">Deskripsi / Kebutuhan Pelaksanaan</label>
              <textarea
                rows={3}
                value={deskripsi}
                onChange={(e) => setDeskripsi(e.target.value)}
                placeholder="Rincian kebutuhan teknis, tempat, publikasi, dan penyesuaian evaluasi..."
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div className="md:col-span-2 rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
              <div className="flex items-center gap-2 text-sm font-semibold text-slate-800">
                <ListChecks className="h-4 w-4 text-blue-600" />
                <span>Checklist Aktivitas Awal (Opsional)</span>
              </div>

              {checklistDraft.length > 0 && (
                <div className="space-y-2">
                  {checklistDraft.map((c, idx) => (
                    <div key={idx} className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                      <div className="flex items-center gap-2">
                        <span className="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium capitalize text-slate-600">
                          {c.tahap.replace("_", " ")}
                        </span>
                        <span className="text-slate-800">{c.judul_tugas}</span>
                      </div>
                      <button
                        type="button"
                        onClick={() => setChecklistDraft((prev) => prev.filter((_, i) => i !== idx))}
                        className="text-slate-400 hover:text-red-600"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  ))}
                </div>
              )}

              <div className="flex flex-col gap-2 sm:flex-row">
                <input
                  type="text"
                  value={draftTugas}
                  onChange={(e) => setDraftTugas(e.target.value)}
                  placeholder="Contoh: Siapkan spanduk & daftar hadir peserta"
                  className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500"
                />
                <select
                  value={draftTahap}
                  onChange={(e) => setDraftTahap(e.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none"
                >
                  <option value="persiapan">Persiapan</option>
                  <option value="pelaksanaan">Pelaksanaan</option>
                  <option value="pasca_kegiatan">Pasca Kegiatan</option>
                </select>
                <button
                  type="button"
                  onClick={() => {
                    if (!draftTugas.trim()) return;
                    setChecklistDraft((prev) => [...prev, { judul_tugas: draftTugas.trim(), tahap: draftTahap }]);
                    setDraftTugas("");
                  }}
                  className="inline-flex items-center justify-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                >
                  <Plus className="h-4 w-4" />
                  <span>Tambah Item</span>
                </button>
              </div>
            </div>
          </div>

          <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
            <Link href="/perencanaan-kegiatan" className="rounded-lg border border-slate-300 px-5 py-2 text-sm font-medium hover:bg-slate-50">
              Batal
            </Link>
            <button
              type="submit"
              disabled={submitting}
              className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {submitting ? "Menyimpan..." : "Simpan sebagai Draft"}
            </button>
          </div>
        </form>
      </main>
    </div>
  );
}
