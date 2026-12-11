"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { fetchCurrentUser } from "@/lib/current-user";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type UnitOption = {
  id: number;
  kode_unit?: string | null;
  nama_unit: string;
  jenjang?: string | null;
};

const kanalOptions = ["Website Yayasan", "Instagram", "YouTube", "Modul Wali Murid", "Media Lokal"];

function checkIsBoarding(unit?: UnitOption | null): boolean {
  if (!unit) return false;
  const kode = (unit.kode_unit ?? unit.jenjang ?? "").toUpperCase();
  return kode === "BOARDING" || unit.nama_unit.toLowerCase().includes("boarding");
}

export default function TambahPublikasiPage() {
  const router = useRouter();
  const [userRole, setUserRole] = useState("");
  const [userUnitId, setUserUnitId] = useState<number | null>(null);
  const [units, setUnits] = useState<UnitOption[]>([]);

  const [judul, setJudul] = useState("");
  const [jenis, setJenis] = useState("Pengumuman");
  const [modeCakupan, setModeCakupan] = useState<"yayasan" | "unit" | "lintas_unit">("yayasan");
  const [cakupanUnitId, setCakupanUnitId] = useState("");
  const [cakupanBoarding, setCakupanBoarding] = useState<"smp" | "sma" | "smp_sma">("smp_sma");
  const [unitTerlibatIds, setUnitTerlibatIds] = useState<number[]>([]);
  const [isi, setIsi] = useState("");
  const [kanalTayang, setKanalTayang] = useState<string[]>(["Website Yayasan"]);
  const [tautan, setTautan] = useState("");
  const [gambarFile, setGambarFile] = useState<File | null>(null);
  const [gambarPreview, setGambarPreview] = useState<string | null>(null);
  const [autoPublish, setAutoPublish] = useState(true);
  const [langsungAjukan, setLangsungAjukan] = useState(false);

  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      fetchCurrentUser(),
      fetch(`${API}/api/mdm/units`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ]).then(([u, un]) => {
      if (u?.role) setUserRole(u.role);
      if (u?.unit_id) setUserUnitId(u.unit_id);
      if (un?.data) setUnits(un.data);
    });
  }, []);

  const currentUserUnit = units.find((u) => u.id === userUnitId);
  const selectedYayasanUnit = units.find((u) => String(u.id) === cakupanUnitId);
  const showBoardingScope =
    (userRole === "humas_unit" && checkIsBoarding(currentUserUnit)) ||
    (userRole !== "humas_unit" && modeCakupan === "unit" && checkIsBoarding(selectedYayasanUnit));

  function toggleKanal(k: string) {
    setKanalTayang((prev) => (prev.includes(k) ? prev.filter((item) => item !== k) : [...prev, k]));
  }

  function toggleUnitTerlibat(id: number) {
    setUnitTerlibatIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const formData = new FormData();
      formData.append("judul_publikasi", judul);
      formData.append("jenis_publikasi", jenis);
      formData.append("isi_publikasi", isi);
      formData.append("auto_publish", autoPublish ? "1" : "0");
      kanalTayang.forEach((k) => formData.append("kanal_tayang[]", k));
      if (tautan) formData.append("tautan_dokumentasi", tautan);
      if (gambarFile) formData.append("gambar", gambarFile);

      if (userRole === "humas_unit") {
        if (checkIsBoarding(currentUserUnit)) {
          formData.append("cakupan_boarding", cakupanBoarding);
        }
      } else if (modeCakupan === "unit") {
        if (cakupanUnitId) formData.append("cakupan_unit_id", cakupanUnitId);
        if (checkIsBoarding(selectedYayasanUnit)) {
          formData.append("cakupan_boarding", cakupanBoarding);
        }
      } else if (modeCakupan === "lintas_unit") {
        unitTerlibatIds.forEach((uid) => formData.append("cakupan_unit_ids[]", String(uid)));
        if (unitTerlibatIds.some((uid) => checkIsBoarding(units.find((u) => u.id === uid)))) {
          formData.append("cakupan_boarding", cakupanBoarding);
        }
      }

      const r = await fetch(`${API}/api/publikasi`, {
        method: "POST",
        credentials: "include",
        headers: {
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: formData,
      });
      const json = await r.json();
      if (!r.ok) throw new Error(json.message || "Gagal menyimpan publikasi.");

      const pubId = json.data.id;
      if (langsungAjukan) {
        await fetch(`${API}/api/publikasi/${pubId}/submit`, {
          method: "POST",
          credentials: "include",
          headers: { Accept: "application/json", "X-XSRF-TOKEN": getXsrfToken() },
        });
      }

      router.push(`/publikasi/${pubId}`);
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
          <Link href="/publikasi" className="text-sm text-slate-500 hover:text-slate-800">
            ← Kembali ke Daftar Publikasi
          </Link>
          <h1 className="mt-3 text-2xl font-bold text-[#0b1f4b]">Tambah Publikasi</h1>
          <p className="mt-1 text-sm text-slate-500">Buat draf berita, pengumuman, atau liputan prestasi yayasan/unit.</p>
        </div>

        <form onSubmit={handleSubmit} className="max-w-3xl space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          {error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
          <div>
            <label className="mb-1.5 block text-sm font-medium">Judul Publikasi</label>
            <input required value={judul} onChange={(e) => setJudul(e.target.value)} placeholder="Contoh: Informasi Daftar Ulang & Pembagian Rapor" className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1.5 block text-sm font-medium">Jenis Publikasi</label>
              <select value={jenis} onChange={(e) => setJenis(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                <option value="Pengumuman">Pengumuman</option>
                <option value="Kegiatan">Kegiatan</option>
                <option value="Prestasi">Prestasi</option>
                <option value="Informasi">Informasi</option>
              </select>
            </div>
            {userRole !== "humas_unit" && (
              <div>
                <label className="mb-1.5 block text-sm font-medium">Cakupan Publikasi</label>
                <select
                  value={modeCakupan}
                  onChange={(e) => setModeCakupan(e.target.value as "yayasan" | "unit" | "lintas_unit")}
                  className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
                >
                  <option value="yayasan">Seluruh Yayasan (ACC Ketua Yayasan)</option>
                  <option value="unit">Unit Tertentu (PG/TK/SD/SMP/SMA/Boarding)</option>
                  <option value="lintas_unit">Lintas Beberapa Unit (ACC Semua Kepsek Terkait)</option>
                </select>
              </div>
            )}
          </div>

          {userRole !== "humas_unit" && modeCakupan === "unit" && units.length > 0 && (
            <div>
              <label className="mb-1.5 block text-sm font-medium">Pilih Unit Tujuan (MDM)</label>
              <select
                required
                value={cakupanUnitId}
                onChange={(e) => setCakupanUnitId(e.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
              >
                <option value="">-- Pilih Unit Pendidikan --</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.nama_unit}
                  </option>
                ))}
              </select>
            </div>
          )}

          {userRole !== "humas_unit" && modeCakupan === "lintas_unit" && units.length > 0 && (
            <div>
              <label className="mb-1.5 block text-sm font-medium">Pilih Unit yang Terlibat (Seluruh Kepsek Terkait Harus Menyetujui)</label>
              <div className="flex flex-wrap gap-2">
                {units.map((u) => (
                  <label key={u.id} className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs hover:bg-slate-50">
                    <input
                      type="checkbox"
                      checked={unitTerlibatIds.includes(u.id)}
                      onChange={() => toggleUnitTerlibat(u.id)}
                    />
                    <span>{u.nama_unit}</span>
                  </label>
                ))}
              </div>
            </div>
          )}

          {showBoardingScope && (
            <div className="rounded-lg border border-blue-200 bg-blue-50/70 p-4">
              <label className="mb-1.5 block text-sm font-semibold text-blue-900">
                Cakupan Boarding School (Penentu Kepala Sekolah Penyetuju)
              </label>
              <select
                value={cakupanBoarding}
                onChange={(e) => setCakupanBoarding(e.target.value as "smp" | "sma" | "smp_sma")}
                className="w-full rounded-lg border border-blue-300 bg-white px-3.5 py-2 text-sm"
              >
                <option value="smp">Boarding SMP — Disetujui Kepala Sekolah SMP</option>
                <option value="sma">Boarding SMA — Disetujui Kepala Sekolah SMA</option>
                <option value="smp_sma">Boarding SMP &amp; SMA — Wajib Disetujui Kedua Kepsek (SMP &amp; SMA)</option>
              </select>
            </div>
          )}

          <div>
            <label className="mb-1.5 block text-sm font-medium">Isi / Naskah Publikasi</label>
            <textarea required rows={5} value={isi} onChange={(e) => setIsi(e.target.value)} placeholder="Tuliskan konten lengkap yang akan diterbitkan..." className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div>
            <label className="mb-1.5 block text-sm font-medium">Rencana Kanal Tayang</label>
            <div className="flex flex-wrap gap-2">
              {kanalOptions.map((k) => (
                <label key={k} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs cursor-pointer hover:bg-slate-50">
                  <input type="checkbox" checked={kanalTayang.includes(k)} onChange={() => toggleKanal(k)} />
                  <span>{k}</span>
                </label>
              ))}
            </div>
          </div>
          <div>
            <label className="mb-1.5 block text-sm font-medium">Foto Sampul / Gambar Berita (Opsional)</label>
            <input
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={(e) => {
                const f = e.target.files?.[0] ?? null;
                setGambarFile(f);
                setGambarPreview(f ? URL.createObjectURL(f) : null);
              }}
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
            />
            <p className="mt-1 text-xs text-slate-500">Format JPG, PNG, atau WEBP maksimal 5 MB. Akan tampil otomatis di Berita &amp; Galeri Landing Page.</p>
            {gambarPreview && (
              <div className="mt-3 relative inline-block">
                <img src={gambarPreview} alt="Pratinjau foto sampul" className="max-h-48 rounded-lg border border-slate-200 object-cover" />
                <button
                  type="button"
                  onClick={() => {
                    setGambarFile(null);
                    setGambarPreview(null);
                  }}
                  className="mt-1.5 block text-xs font-medium text-red-600 hover:underline"
                >
                  Hapus pilihan gambar
                </button>
              </div>
            )}
          </div>
          <div>
            <label className="mb-1.5 block text-sm font-medium">Tautan Dokumentasi / Poster (Opsional)</label>
            <input value={tautan} onChange={(e) => setTautan(e.target.value)} placeholder="https://..." className="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div className="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3.5">
            <label className="flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
              <input type="checkbox" checked={autoPublish} onChange={(e) => setAutoPublish(e.target.checked)} />
              <span>Otomatis terbitkan ke Website / Landing Page setelah disetujui pimpinan</span>
            </label>
            <label className="flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
              <input type="checkbox" checked={langsungAjukan} onChange={(e) => setLangsungAjukan(e.target.checked)} />
              <span>Langsung ajukan persetujuan pimpinan setelah disimpan</span>
            </label>
          </div>
          <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <Link href="/publikasi" className="rounded-lg border px-4 py-2 text-sm">Batal</Link>
            <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
              {saving ? "Menyimpan..." : "Simpan Publikasi"}
            </button>
          </div>
        </form>
      </main>
    </div>
  );
}
