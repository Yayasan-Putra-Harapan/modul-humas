"use client";

import { useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { BIDANG_HUMAS_OPTIONS } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type KaryawanOption = {
  id: number;
  user_id?: number | null;
  nama: string;
  unit: string | null;
  jabatan: string | null;
};

export default function EditPerencanaanPage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;

  const [karyawanList, setKaryawanList] = useState<KaryawanOption[]>([]);
  const [nama, setNama] = useState("");
  const [bidangHumas, setBidangHumas] = useState("");
  const [lokasiKegiatan, setLokasiKegiatan] = useState("");
  const [pjDokumentasi, setPjDokumentasi] = useState("");
  const [tahun, setTahun] = useState("2026");
  const [tanggalMulai, setTanggalMulai] = useState("");
  const [tanggalSelesai, setTanggalSelesai] = useState("");
  const [waktuKegiatan, setWaktuKegiatan] = useState("");
  const [tampilDiPublik, setTampilDiPublik] = useState(false);
  const [tujuan, setTujuan] = useState("");
  const [picName, setPicName] = useState("");
  const [picMdmId, setPicMdmId] = useState("");
  const [picUserId, setPicUserId] = useState("");
  const [anggaran, setAnggaran] = useState("");
  const [deskripsi, setDeskripsi] = useState("");

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      fetch(`${API}/api/perencanaan/${id}`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/karyawan-aktif`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ])
      .then(([pRes, kRes]) => {
        if (kRes?.data) setKaryawanList(kRes.data);
        const item = pRes?.data;
        if (item) {
          setNama(item.nama_kegiatan ?? "");
          setBidangHumas(item.bidang_humas ?? "");
          setLokasiKegiatan(item.lokasi_kegiatan ?? "");
          setPjDokumentasi(item.penanggung_jawab_dokumentasi ?? "");
          setTahun(String(item.tahun_perencanaan ?? 2026));
          setTanggalMulai(item.tanggal_mulai?.slice(0, 10) ?? "");
          setTanggalSelesai(item.tanggal_selesai?.slice(0, 10) ?? "");
          setWaktuKegiatan(item.waktu_kegiatan ?? "");
          setTampilDiPublik(Boolean(item.tampil_di_publik));
          setTujuan(item.tujuan ?? "");
          setPicName(item.pic_name ?? "");
          setPicUserId(item.pic_user_id ? String(item.pic_user_id) : "");
          setAnggaran(item.anggaran ? String(item.anggaran) : "");
          setDeskripsi(item.deskripsi ?? "");
        }
      })
      .finally(() => setLoading(false));
  }, [id]);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const r = await fetch(`${API}/api/perencanaan/${id}`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          nama_kegiatan: nama,
          bidang_humas: bidangHumas || null,
          lokasi_kegiatan: lokasiKegiatan || undefined,
          penanggung_jawab_dokumentasi: pjDokumentasi || undefined,
          tahun_perencanaan: Number(tahun),
          tanggal_mulai: tanggalMulai,
          tanggal_selesai: tanggalSelesai || tanggalMulai,
          waktu_kegiatan: waktuKegiatan || null,
          tampil_di_publik: tampilDiPublik,
          tujuan: tujuan || undefined,
          pic_name: picName || undefined,
          pic_user_id: picUserId ? Number(picUserId) : null,
          pic_mdm_karyawan_id: picMdmId ? Number(picMdmId) : null,
          anggaran: anggaran ? Number(anggaran) : null,
          deskripsi: deskripsi || undefined,
        }),
      });
      const json = await r.json();
      if (!r.ok) {
        throw new Error(json.message || "Gagal memperbarui perencanaan.");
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
          <Link href={`/perencanaan-kegiatan/${id}`} className="text-sm text-blue-600 hover:underline">
            ← Kembali ke Detail Perencanaan
          </Link>
          <h1 className="mt-3 text-2xl font-bold">Edit Perencanaan Kegiatan</h1>
          <p className="mt-1 text-sm text-slate-500">Perbarui rincian kegiatan dan penugasan PIC dari Master Data (MDM).</p>
        </div>

        {loading ? (
          <div className="rounded-xl border bg-white p-8 text-center text-slate-400">Memuat data...</div>
        ) : (
          <form onSubmit={handleSubmit} className="max-w-4xl space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            {error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-sm font-medium">Nama Kegiatan</label>
                <input required value={nama} onChange={(e) => setNama(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Tahun Perencanaan</label>
                <input type="number" value={tahun} onChange={(e) => setTahun(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Tanggal Mulai</label>
                <input type="date" required value={tanggalMulai} onChange={(e) => setTanggalMulai(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Tanggal Selesai</label>
                <input type="date" value={tanggalSelesai} onChange={(e) => setTanggalSelesai(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">
                  Jam / Waktu Kegiatan <span className="text-xs font-normal text-slate-400">(Opsional)</span>
                </label>
                <input value={waktuKegiatan} onChange={(e) => setWaktuKegiatan(e.target.value)} placeholder="Contoh: 08.00" className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div className="flex items-center rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                <label className="flex cursor-pointer items-start gap-2.5 text-sm">
                  <input type="checkbox" checked={tampilDiPublik} onChange={(e) => setTampilDiPublik(e.target.checked)} className="mt-0.5" />
                  <span>
                    <span className="font-medium text-slate-800">Tampilkan di Agenda Landing Page</span>
                    <span className="block text-xs text-slate-500">Hanya tayang setelah disetujui pimpinan.</span>
                  </span>
                </label>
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
                    }
                  }}
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
                >
                  <option value="">-- Pilih Guru / Karyawan MDM --</option>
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
                      ? "PIC terhubung ke akun Modul Humas — tugas akan tampil di Portal Guru & PIC."
                      : "Karyawan MDM ini belum memiliki akun login Modul Humas (hanya tercatat nama PIC-nya)."}
                  </p>
                )}
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Nama PIC</label>
                <input value={picName} onChange={(e) => setPicName(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">
                  Anggaran (Rp) <span className="text-xs font-normal text-slate-400">(Opsional)</span>
                </label>
                <input type="number" min={0} value={anggaran} onChange={(e) => setAnggaran(e.target.value)} placeholder="Kosongkan jika tanpa anggaran khusus" className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Bidang Humas</label>
                <select value={bidangHumas} onChange={(e) => setBidangHumas(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                  <option value="">-- Pilih Bidang Humas (Opsional) --</option>
                  {BIDANG_HUMAS_OPTIONS.map((b) => (
                    <option key={b.value} value={b.value}>{b.label}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Lokasi Kegiatan</label>
                <input value={lokasiKegiatan} onChange={(e) => setLokasiKegiatan(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium">Bagian / PJ Dokumentasi</label>
                <input value={pjDokumentasi} onChange={(e) => setPjDokumentasi(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div className="md:col-span-2">
                <label className="mb-1.5 block text-sm font-medium">Tujuan Kegiatan</label>
                <textarea rows={3} value={tujuan} onChange={(e) => setTujuan(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
              <div className="md:col-span-2">
                <label className="mb-1.5 block text-sm font-medium">Deskripsi / Kebutuhan</label>
                <textarea rows={3} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
              </div>
            </div>
            <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
              <Link href={`/perencanaan-kegiatan/${id}`} className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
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
