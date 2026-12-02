"use client";

import AppSidebar from "@/components/app-sidebar";
import Link from "next/link";
import { useEffect, useState, useCallback } from "react";
import {
  Plus,
  Search,
  CalendarClock,
  CheckCircle2,
  HandCoins,
  Trash2,
  MessagesSquare,
  MapPin,
} from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type AgendaRelasi = {
  id: number;
  unit_id: number | null;
  interaksi_id: number | null;
  tipe_stakeholder: string;
  nama_stakeholder: string;
  kontak: string | null;
  judul_agenda: string;
  tujuan: string | null;
  tanggal_jadwal: string;
  lokasi_atau_kanal: string | null;
  status: string;
  tanggal_realisasi: string | null;
  hasil_realisasi: string | null;
  nilai_dukungan: string | null;
  rencana_tindak_lanjut: string | null;
  pic?: { id: number; name: string } | null;
  interaksi?: { id: number; topik_interaksi: string; status: string } | null;
};

type MitraOption = {
  id: number;
  nama_mitra: string;
  kontak_person: string | null;
  telepon: string | null;
};

type Summary = {
  total: number;
  terjadwal: number;
  terealisasi: number;
  total_dukungan: number;
};

const tipeLabels: Record<string, string> = {
  donatur: "Donatur / Sponsor",
  calon_siswa: "Calon Siswa",
  mitra_media: "Mitra & Media",
  alumni: "Alumni",
  orang_tua: "Orang Tua / Wali",
  komunitas: "Tokoh / Komunitas",
};

const statusLabels: Record<string, string> = {
  terjadwal: "Terjadwal",
  terealisasi: "Terealisasi",
  dijadwalkan_ulang: "Dijadwalkan Ulang",
  dibatalkan: "Dibatalkan",
};

export default function RelasiStakeholderPage() {
  const { getUnitName, units } = useMdmUnits();
  const [items, setItems] = useState<AgendaRelasi[]>([]);
  const [summary, setSummary] = useState<Summary>({
    total: 0,
    terjadwal: 0,
    terealisasi: 0,
    total_dukungan: 0,
  });
  const [permissions, setPermissions] = useState<string[]>([]);
  const [isYayasanScope, setIsYayasanScope] = useState(false);
  const [mitraList, setMitraList] = useState<MitraOption[]>([]);
  const [loading, setLoading] = useState(true);

  const [search, setSearch] = useState("");
  const [tipeFilter, setTipeFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");

  // Modal Tambah Jadwal Relasi
  const [showAdd, setShowAdd] = useState(false);
  const [tipe, setTipe] = useState("donatur");
  const [vendorId, setVendorId] = useState("");
  const [namaStakeholder, setNamaStakeholder] = useState("");
  const [kontak, setKontak] = useState("");
  const [unitId, setUnitId] = useState("");
  const [judulAgenda, setJudulAgenda] = useState("");
  const [tanggalJadwal, setTanggalJadwal] = useState("");
  const [lokasi, setLokasi] = useState("");
  const [tujuan, setTujuan] = useState("");

  // Modal Realisasi Relasi
  const [realisasiTarget, setRealisasiTarget] = useState<AgendaRelasi | null>(null);
  const [hasilRealisasi, setHasilRealisasi] = useState("");
  const [nilaiDukungan, setNilaiDukungan] = useState("");
  const [rencanaTindakLanjut, setRencanaTindakLanjut] = useState("");
  const [saving, setSaving] = useState(false);

  const loadData = useCallback(async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (search) params.set("q", search);
    if (tipeFilter) params.set("tipe", tipeFilter);
    if (statusFilter) params.set("status", statusFilter);

    const r = await fetch(`${API}/api/relasi-agenda?${params}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    if (r.ok) {
      const json = await r.json();
      setItems(json.data?.data ?? []);
      if (json.summary) setSummary(json.summary);
    }
    setLoading(false);
  }, [search, tipeFilter, statusFilter]);

  useEffect(() => {
    Promise.all([
      fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) =>
        r.ok ? r.json() : null
      ),
      fetch(`${API}/api/mitra`, { credentials: "include", headers: { Accept: "application/json" } }).then((r) =>
        r.ok ? r.json() : null
      ),
    ]).then(([u, m]) => {
      if (u) {
        setPermissions(u.permissions ?? []);
        setIsYayasanScope(Boolean(u.is_yayasan_scope));
      }
      if (m?.data?.data) setMitraList(m.data.data);
    });
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const canCreate = permissions.includes("interaksi.create");
  const canUpdate = permissions.includes("interaksi.update");
  const canDelete = permissions.includes("interaksi.delete");

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const r = await fetch(`${API}/api/relasi-agenda`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          tipe_stakeholder: tipe,
          master_vendor_id: vendorId ? Number(vendorId) : null,
          nama_stakeholder: namaStakeholder,
          kontak: kontak || null,
          unit_id: isYayasanScope && unitId ? Number(unitId) : null,
          judul_agenda: judulAgenda,
          tanggal_jadwal: tanggalJadwal,
          lokasi_atau_kanal: lokasi || null,
          tujuan: tujuan || null,
        }),
      });
      if (r.ok) {
        setShowAdd(false);
        setVendorId("");
        setNamaStakeholder("");
        setKontak("");
        setJudulAgenda("");
        setTanggalJadwal("");
        setLokasi("");
        setTujuan("");
        loadData();
      }
    } finally {
      setSaving(false);
    }
  };

  const handleRealisasi = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!realisasiTarget) return;
    setSaving(true);
    try {
      const r = await fetch(`${API}/api/relasi-agenda/${realisasiTarget.id}/realisasi`, {
        method: "PUT",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          hasil_realisasi: hasilRealisasi,
          nilai_dukungan: nilaiDukungan ? Number(nilaiDukungan) : null,
          rencana_tindak_lanjut: rencanaTindakLanjut || null,
        }),
      });
      if (r.ok) {
        setRealisasiTarget(null);
        setHasilRealisasi("");
        setNilaiDukungan("");
        setRencanaTindakLanjut("");
        loadData();
      }
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (id: number) => {
    if (!confirm("Hapus agenda relasi ini?")) return;
    await fetch(`${API}/api/relasi-agenda/${id}`, {
      method: "DELETE",
      credentials: "include",
      headers: { Accept: "application/json", "X-XSRF-TOKEN": getXsrfToken() },
    });
    loadData();
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-800 md:flex">
      <AppSidebar />
      <main className="min-w-0 flex-1 p-6 md:p-8">
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="text-2xl font-bold text-slate-900">
              Penjadwalan & Realisasi Relasi Stakeholder
            </h1>
            <p className="mt-1 text-sm text-slate-500">
              Kelola jadwal pertemuan, kunjungan, serta realisasi komitmen dengan Donatur, Calon Siswa, Mitra/Media, dan Alumni.
            </p>
          </div>
          {canCreate && (
            <button
              onClick={() => setShowAdd(true)}
              className="inline-flex w-fit items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" />
              <span>Jadwalkan Relasi</span>
            </button>
          )}
        </div>

        {/* Kartu Ringkasan */}
        <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div className="rounded-xl border bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between text-xs text-slate-500">
              <span>Total Agenda Relasi</span>
              <CalendarClock className="h-4 w-4 text-slate-400" />
            </div>
            <p className="mt-2 text-2xl font-bold text-slate-900">{summary.total}</p>
          </div>
          <div className="rounded-xl border bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between text-xs text-slate-500">
              <span>Menunggu Realisasi</span>
              <CalendarClock className="h-4 w-4 text-amber-500" />
            </div>
            <p className="mt-2 text-2xl font-bold text-amber-600">{summary.terjadwal}</p>
          </div>
          <div className="rounded-xl border bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between text-xs text-slate-500">
              <span>Sudah Terealisasi</span>
              <CheckCircle2 className="h-4 w-4 text-emerald-500" />
            </div>
            <p className="mt-2 text-2xl font-bold text-emerald-600">{summary.terealisasi}</p>
          </div>
          <div className="rounded-xl border bg-white p-5 shadow-sm">
            <div className="flex items-center justify-between text-xs text-slate-500">
              <span>Total Dukungan / Donasi</span>
              <HandCoins className="h-4 w-4 text-blue-600" />
            </div>
            <p className="mt-2 text-xl font-bold text-blue-700">
              Rp {Number(summary.total_dukungan || 0).toLocaleString("id-ID")}
            </p>
          </div>
        </div>

        {/* Filter & Daftar Agenda */}
        <div className="rounded-xl border bg-white p-5 shadow-sm">
          <div className="mb-5 flex flex-col gap-3 sm:flex-row">
            <div className="relative flex-1">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" />
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari nama donatur, mitra, stakeholder, atau agenda..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
              />
            </div>
            <select
              value={tipeFilter}
              onChange={(e) => setTipeFilter(e.target.value)}
              className="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-48"
            >
              <option value="">Semua Stakeholder</option>
              {Object.entries(tipeLabels).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-44"
            >
              <option value="">Semua Status</option>
              {Object.entries(statusLabels).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </div>

          {loading ? (
            <p className="py-8 text-center text-sm text-slate-400">Memuat agenda relasi...</p>
          ) : items.length === 0 ? (
            <p className="py-8 text-center text-sm text-slate-400">
              Belum ada jadwal hubungan stakeholder tercatat.
            </p>
          ) : (
            <div className="space-y-4">
              {items.map((item) => (
                <div key={item.id} className="rounded-xl border border-slate-200 p-4 space-y-3">
                  <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                    <div>
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                          {tipeLabels[item.tipe_stakeholder] ?? item.tipe_stakeholder}
                        </span>
                        <h3 className="font-semibold text-slate-900">{item.judul_agenda}</h3>
                        <span
                          className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${
                            item.status === "terealisasi"
                              ? "bg-emerald-50 text-emerald-700"
                              : item.status === "dibatalkan"
                                ? "bg-red-50 text-red-700"
                                : "bg-amber-50 text-amber-700"
                          }`}
                        >
                          {statusLabels[item.status] ?? item.status}
                        </span>
                      </div>
                      <p className="mt-1 text-sm text-slate-700">
                        Stakeholder: <strong>{item.nama_stakeholder}</strong>
                        {item.kontak ? ` (${item.kontak})` : ""}
                      </p>
                      <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                        <span className="inline-flex items-center gap-1">
                          <CalendarClock className="h-3.5 w-3.5" />
                          Jadwal: {formatTanggalWaktu(item.tanggal_jadwal)}
                        </span>
                        {item.lokasi_atau_kanal && (
                          <span className="inline-flex items-center gap-1">
                            <MapPin className="h-3.5 w-3.5" />
                            {item.lokasi_atau_kanal}
                          </span>
                        )}
                        <span>{item.unit_id ? getUnitName(item.unit_id) : "Lingkup Yayasan"}</span>
                        {item.pic?.name && <span>PIC: {item.pic.name}</span>}
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                      {canUpdate && item.status !== "terealisasi" && (
                        <button
                          onClick={() => {
                            setRealisasiTarget(item);
                            setHasilRealisasi("");
                            setNilaiDukungan("");
                            setRencanaTindakLanjut("");
                          }}
                          className="rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-medium text-white hover:bg-emerald-700"
                        >
                          Catat Realisasi
                        </button>
                      )}
                      {item.interaksi && (
                        <Link
                          href={`/interaksi/${item.interaksi.id}`}
                          className="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-medium text-blue-700 hover:bg-blue-100"
                        >
                          <MessagesSquare className="h-3.5 w-3.5" />
                          <span>Interaksi #{item.interaksi.id}</span>
                        </Link>
                      )}
                      {canDelete && (
                        <button
                          onClick={() => handleDelete(item.id)}
                          className="rounded-lg p-1.5 text-red-500 hover:bg-red-50"
                          title="Hapus agenda"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      )}
                    </div>
                  </div>

                  {item.tujuan && (
                    <p className="rounded-lg bg-slate-50 px-3.5 py-2 text-xs text-slate-600">
                      <span className="font-semibold text-slate-700">Tujuan: </span>
                      {item.tujuan}
                    </p>
                  )}

                  {item.status === "terealisasi" && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-900 space-y-1">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="font-semibold">
                          Realisasi ({formatTanggalWaktu(item.tanggal_realisasi)})
                        </span>
                        {item.nilai_dukungan && Number(item.nilai_dukungan) > 0 && (
                          <span className="rounded-full bg-white px-2.5 py-0.5 font-semibold text-emerald-700 border border-emerald-200">
                            Dukungan: Rp {Number(item.nilai_dukungan).toLocaleString("id-ID")}
                          </span>
                        )}
                      </div>
                      <p>{item.hasil_realisasi}</p>
                      {item.rencana_tindak_lanjut && (
                        <p className="text-emerald-700">
                          <span className="font-semibold">Tindak Lanjut: </span>
                          {item.rencana_tindak_lanjut}
                        </p>
                      )}
                    </div>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Modal Tambah Jadwal Relasi */}
        {showAdd && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
              <h2 className="mb-1 text-lg font-bold text-slate-900">Jadwalkan Hubungan Stakeholder</h2>
              <p className="mb-4 text-xs text-slate-500">
                Catat jadwal pertemuan dengan Donatur, Calon Siswa, Mitra/Media, atau Alumni.
              </p>
              <form onSubmit={handleCreate} className="space-y-3 text-sm">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">Kategori Stakeholder</label>
                    <select
                      value={tipe}
                      onChange={(e) => setTipe(e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    >
                      {Object.entries(tipeLabels).map(([k, v]) => (
                        <option key={k} value={k}>
                          {v}
                        </option>
                      ))}
                    </select>
                  </div>
                  {isYayasanScope && (
                    <div>
                      <label className="mb-1 block text-xs font-semibold text-slate-700">Unit Terkait</label>
                      <select
                        value={unitId}
                        onChange={(e) => setUnitId(e.target.value)}
                        className="w-full rounded-lg border border-slate-300 px-3 py-2"
                      >
                        <option value="">Seluruh Yayasan</option>
                        {units.map((u) => (
                          <option key={u.id} value={u.id}>
                            {u.nama_unit}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                </div>

                {mitraList.length > 0 && (
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                      Ambil dari Mitra MDM (Opsional)
                    </label>
                    <select
                      value={vendorId}
                      onChange={(e) => {
                        const v = e.target.value;
                        setVendorId(v);
                        const found = mitraList.find((m) => String(m.id) === v);
                        if (found) {
                          setNamaStakeholder(found.nama_mitra);
                          if (found.telepon) setKontak(found.telepon);
                        }
                      }}
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    >
                      <option value="">-- Ketik manual atau pilih Mitra MDM --</option>
                      {mitraList.map((m) => (
                        <option key={m.id} value={m.id}>
                          {m.nama_mitra} {m.kontak_person ? `(${m.kontak_person})` : ""}
                        </option>
                      ))}
                    </select>
                  </div>
                )}

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">Nama Donatur / Stakeholder</label>
                    <input
                      required
                      value={namaStakeholder}
                      onChange={(e) => setNamaStakeholder(e.target.value)}
                      placeholder="Contoh: Bapak Hendra / PT Peduli"
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">Kontak / No. WA</label>
                    <input
                      value={kontak}
                      onChange={(e) => setKontak(e.target.value)}
                      placeholder="0812xxxx"
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    />
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Judul Agenda / Pertemuan</label>
                  <input
                    required
                    value={judulAgenda}
                    onChange={(e) => setJudulAgenda(e.target.value)}
                    placeholder="Contoh: Kunjungan Proposal Beasiswa Siswa"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">Tanggal & Jam</label>
                    <input
                      type="datetime-local"
                      required
                      value={tanggalJadwal}
                      onChange={(e) => setTanggalJadwal(e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-slate-700">Lokasi / Kanal</label>
                    <input
                      value={lokasi}
                      onChange={(e) => setLokasi(e.target.value)}
                      placeholder="Ruang Yayasan / Zoom / Kunjungan"
                      className="w-full rounded-lg border border-slate-300 px-3 py-2"
                    />
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Tujuan Pertemuan</label>
                  <textarea
                    rows={2}
                    value={tujuan}
                    onChange={(e) => setTujuan(e.target.value)}
                    placeholder="Target kerja sama, beasiswa, atau silaturahmi..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>

                <div className="flex justify-end gap-2 pt-2">
                  <button
                    type="button"
                    onClick={() => setShowAdd(false)}
                    className="rounded-lg border px-4 py-2"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={saving}
                    className="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                  >
                    {saving ? "Menyimpan..." : "Simpan Jadwal"}
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Modal Catat Realisasi Relasi */}
        {realisasiTarget && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
              <h2 className="mb-1 text-lg font-bold text-slate-900">Catat Realisasi Relasi</h2>
              <p className="mb-4 text-xs text-slate-500">
                {realisasiTarget.judul_agenda} — {realisasiTarget.nama_stakeholder}
              </p>
              <form onSubmit={handleRealisasi} className="space-y-3 text-sm">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Hasil Realisasi Pertemuan
                  </label>
                  <textarea
                    required
                    rows={3}
                    value={hasilRealisasi}
                    onChange={(e) => setHasilRealisasi(e.target.value)}
                    placeholder="Catat hasil diskusi, kesepakatan donasi/sponsorship, atau respon stakeholder..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Nominal Dukungan / Donasi (Rp, Opsional)
                  </label>
                  <input
                    type="number"
                    min={0}
                    value={nilaiDukungan}
                    onChange={(e) => setNilaiDukungan(e.target.value)}
                    placeholder="Contoh: 15000000"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Rencana Tindak Lanjut (Opsional)
                  </label>
                  <textarea
                    rows={2}
                    value={rencanaTindakLanjut}
                    onChange={(e) => setRencanaTindakLanjut(e.target.value)}
                    placeholder="Contoh: Kirim MoU atau laporan penyaluran akhir semester..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div className="flex justify-end gap-2 pt-2">
                  <button
                    type="button"
                    onClick={() => setRealisasiTarget(null)}
                    className="rounded-lg border px-4 py-2"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={saving}
                    className="rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                  >
                    {saving ? "Menyimpan..." : "Simpan Realisasi"}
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
