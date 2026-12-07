"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { fetchCurrentUser } from "@/lib/current-user";
import { BIDANG_HUMAS_OPTIONS } from "@/lib/bidang-humas";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type StakeholderOption = {
  id: number;
  tipe: string;
  label: string;
  nama: string;
  unit_id: number | null;
};

type UnitOption = {
  id: number;
  nama_unit: string;
};

export default function TambahInteraksiPage() {
  const router = useRouter();
  const [stakeholders, setStakeholders] = useState<StakeholderOption[]>([]);
  const [units, setUnits] = useState<UnitOption[]>([]);
  const [userRole, setUserRole] = useState("");

  const [stakeholderId, setStakeholderId] = useState("");
  const [unitId, setUnitId] = useState("");
  const [tanggal, setTanggal] = useState(() => new Date().toISOString().slice(0, 16));
  const [jenis, setJenis] = useState("Konsultasi");
  const [bidangHumas, setBidangHumas] = useState("");
  const [topik, setTopik] = useState("");
  const [sumber, setSumber] = useState("Tatap Muka");
  const [deskripsi, setDeskripsi] = useState("");
  const [buatMasukan, setBuatMasukan] = useState(false);
  const [prioritas, setPrioritas] = useState("normal");

  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      fetchCurrentUser(),
      fetch(`${API}/api/stakeholder?per_page=100`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
      fetch(`${API}/api/mdm/units`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) => (r.ok ? r.json() : null)),
    ]).then(([u, s, un]) => {
      if (u?.role) setUserRole(u.role);
      if (s?.data) setStakeholders(s.data);
      if (un?.data) setUnits(un.data);
    });
  }, []);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(null);

    try {
      const r = await fetch(`${API}/api/interaksi`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          master_stakeholder_id: stakeholderId ? Number(stakeholderId) : null,
          unit_id: userRole === "humas_unit" ? undefined : (unitId ? Number(unitId) : null),
          tanggal_interaksi: tanggal,
          jenis_interaksi: jenis,
          bidang_humas: bidangHumas || null,
          topik_interaksi: topik,
          sumber_interaksi: sumber,
          deskripsi: deskripsi || undefined,
          status: buatMasukan ? "perlu_tindak_lanjut" : "tercatat",
        }),
      });
      const json = await r.json();
      if (!r.ok) {
        throw new Error(json.message || "Gagal menyimpan interaksi.");
      }

      const interaksiId = json.data.id;
      if (buatMasukan) {
        await fetch(`${API}/api/interaksi/${interaksiId}/eskalasi`, {
          method: "POST",
          credentials: "include",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-XSRF-TOKEN": getXsrfToken(),
          },
          body: JSON.stringify({
            jenis_masukan: jenis,
            prioritas,
          }),
        });
      }

      router.push(`/interaksi/${interaksiId}`);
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
          <Link href="/interaksi" className="mb-3 inline-block text-sm text-slate-500 hover:text-blue-600">
            ← Kembali ke Data Interaksi
          </Link>
          <h1 className="text-2xl font-bold text-slate-800">Tambah Interaksi</h1>
          <p className="mt-1 text-sm text-slate-500">
            Catat aktivitas interaksi dengan stakeholder resmi dari Master Data (MDM).
          </p>
        </div>

        <div className="max-w-4xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          {error && <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
          <form onSubmit={handleSubmit} className="space-y-5">
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700">Stakeholder MDM (Orang Tua / Siswa)</label>
              <select
                value={stakeholderId}
                onChange={(e) => setStakeholderId(e.target.value)}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"
              >
                <option value="">-- Pilih Stakeholder dari MDM (atau Non-MDM / Umum) --</option>
                {stakeholders.map((s) => (
                  <option key={`${s.tipe}-${s.id}`} value={s.id}>
                    [{s.label}] {s.nama} (ID: #{s.id})
                  </option>
                ))}
              </select>
            </div>

            {userRole !== "humas_unit" && units.length > 0 && (
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Unit Pendidikan</label>
                <select
                  value={unitId}
                  onChange={(e) => setUnitId(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                >
                  <option value="">Yayasan / Lintas Unit</option>
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>{u.nama_unit}</option>
                  ))}
                </select>
              </div>
            )}

            <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Tanggal dan Waktu</label>
                <input
                  type="datetime-local"
                  required
                  value={tanggal}
                  onChange={(e) => setTanggal(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Jenis Interaksi</label>
                <select
                  value={jenis}
                  onChange={(e) => setJenis(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                >
                  <option value="Konsultasi">Konsultasi</option>
                  <option value="Konsultasi PPDB">Konsultasi PPDB</option>
                  <option value="Pertemuan">Pertemuan</option>
                  <option value="Koordinasi">Koordinasi</option>
                  <option value="Keluhan">Keluhan</option>
                  <option value="Lainnya">Lainnya</option>
                </select>
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Bidang Humas</label>
                <select
                  value={bidangHumas}
                  onChange={(e) => setBidangHumas(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                >
                  <option value="">-- Umum / Opsional --</option>
                  {BIDANG_HUMAS_OPTIONS.map((b) => (
                    <option key={b.value} value={b.value}>
                      {b.label}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Topik Interaksi</label>
                <input
                  type="text"
                  required
                  value={topik}
                  onChange={(e) => setTopik(e.target.value)}
                  placeholder="Contoh: Konsultasi Program Unggulan"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-sm font-medium text-slate-700">Sumber Interaksi</label>
                <select
                  value={sumber}
                  onChange={(e) => setSumber(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500"
                >
                  <option value="Tatap Muka">Tatap Muka</option>
                  <option value="WhatsApp">WhatsApp</option>
                  <option value="Telepon">Telepon</option>
                  <option value="Email">Email</option>
                  <option value="Live Chat">Live Chat</option>
                  <option value="Modul Wali Murid">Modul Wali Murid</option>
                </select>
              </div>
            </div>

            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700">Deskripsi Interaksi</label>
              <textarea
                rows={4}
                value={deskripsi}
                onChange={(e) => setDeskripsi(e.target.value)}
                placeholder="Ringkasan poin pembicaraan dengan stakeholder..."
                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-blue-500"
              />
            </div>

            <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-4 space-y-3">
              <label className="flex items-center gap-2 text-sm font-semibold text-amber-900 cursor-pointer">
                <input
                  type="checkbox"
                  checked={buatMasukan}
                  onChange={(e) => setBuatMasukan(e.target.checked)}
                />
                <span>Sekaligus Eskalasi ke Antrean Masukan & Tindak Lanjut</span>
              </label>
              {buatMasukan && (
                <div className="pl-6">
                  <label className="block text-xs font-medium text-amber-800 mb-1">Prioritas Masukan</label>
                  <select value={prioritas} onChange={(e) => setPrioritas(e.target.value)} className="rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs">
                    <option value="rendah">Rendah</option>
                    <option value="normal">Normal</option>
                    <option value="tinggi">Tinggi (SLA 24 Jam)</option>
                    <option value="mendesak">Mendesak (SLA 24 Jam)</option>
                  </select>
                </div>
              )}
            </div>

            <div className="flex justify-end gap-3 pt-2">
              <Link href="/interaksi" className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50">
                Batal
              </Link>
              <button type="submit" disabled={saving} className="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                {saving ? "Menyimpan..." : "Simpan Interaksi"}
              </button>
            </div>
          </form>
        </div>
      </main>
    </div>
  );
}
