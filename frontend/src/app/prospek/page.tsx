"use client";

import AppSidebar from "@/components/app-sidebar";
import { useEffect, useState, useCallback } from "react";
import Link from "next/link";
import { Plus, Search, UserPlus, Trash2, MessageCircle, MessagesSquare, CalendarClock } from "lucide-react";
import { useMdmUnits } from "@/lib/use-mdm-units";
import { formatTanggalWaktu } from "@/lib/format-date";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type Prospek = {
  id: number;
  unit_id: number | null;
  chat_session_id: number | null;
  interaksi_id: number | null;
  nama_calon: string;
  asal_sekolah: string | null;
  kontak: string | null;
  sumber: string;
  tahap: "tanya_info" | "konsultasi" | "formulir" | "mendaftar" | "batal";
  catatan: string | null;
  jadwal_follow_up: string | null;
  status_follow_up: string | null;
  realisasi_follow_up: string | null;
  tanggal_realisasi: string | null;
  pic?: { name: string } | null;
  chat_session?: { id: number; kode_sesi: string; topik: string; status: string } | null;
  interaksi?: { id: number; topik_interaksi: string; status: string } | null;
};

const tahapLabels: Record<string, string> = {
  tanya_info: "Tanya Info",
  konsultasi: "Konsultasi",
  formulir: "Isi Formulir",
  mendaftar: "Mendaftar",
  batal: "Batal",
};

export default function ProspekPage() {
  const { getUnitName } = useMdmUnits();
  const [items, setItems] = useState<Prospek[]>([]);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [search, setSearch] = useState("");
  const [tahapFilter, setTahapFilter] = useState("");
  const [loading, setLoading] = useState(true);
  const [showModal, setShowModal] = useState(false);

  const [nama, setNama] = useState("");
  const [asal, setAsal] = useState("");
  const [kontak, setKontak] = useState("");
  const [sumber, setSumber] = useState("Live Chat");
  const [catatan, setCatatan] = useState("");
  const [jadwalFollowUp, setJadwalFollowUp] = useState("");

  // Modal Jadwal / Realisasi Follow-Up
  const [followTarget, setFollowTarget] = useState<Prospek | null>(null);
  const [followDate, setFollowDate] = useState("");
  const [followStatus, setFollowStatus] = useState("terjadwal");
  const [followRealisasi, setFollowRealisasi] = useState("");

  const loadData = useCallback(async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (search) params.set("q", search);
    if (tahapFilter) params.set("tahap", tahapFilter);
    const r = await fetch(`${API}/api/prospek?${params}`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    if (r.ok) {
      const json = await r.json();
      setItems(json.data?.data ?? []);
    }
    setLoading(false);
  }, [search, tahapFilter]);

  useEffect(() => {
    fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } })
      .then((r) => (r.ok ? r.json() : null))
      .then((u) => setPermissions(u?.permissions ?? []));
  }, []);

  useEffect(() => { loadData(); }, [loadData]);

  const canCreate = permissions.includes("interaksi.create");
  const canUpdate = permissions.includes("interaksi.update");
  const canDelete = permissions.includes("interaksi.delete");

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    const r = await fetch(`${API}/api/prospek`, {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        nama_calon: nama,
        asal_sekolah: asal || undefined,
        kontak: kontak || undefined,
        sumber,
        catatan: catatan || undefined,
        jadwal_follow_up: jadwalFollowUp || undefined,
      }),
    });
    if (r.ok) {
      setShowModal(false);
      setNama(""); setAsal(""); setKontak(""); setCatatan(""); setJadwalFollowUp("");
      loadData();
    }
  };

  const handleSaveFollowUp = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!followTarget) return;
    const r = await fetch(`${API}/api/prospek/${followTarget.id}/follow-up`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({
        jadwal_follow_up: followDate || null,
        status_follow_up: followStatus,
        realisasi_follow_up: followRealisasi || null,
      }),
    });
    if (r.ok) {
      setFollowTarget(null);
      loadData();
    }
  };

  const handleChangeTahap = async (id: number, tahap: string) => {
    await fetch(`${API}/api/prospek/${id}/tahap`, {
      method: "PUT",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": getXsrfToken(),
      },
      body: JSON.stringify({ tahap }),
    });
    loadData();
  };

  const handleDelete = async (id: number) => {
    await fetch(`${API}/api/prospek/${id}`, {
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
            <h1 className="text-2xl font-bold text-slate-900">Pipeline Prospek PPDB</h1>
            <p className="mt-1 text-sm text-slate-500">
              Lacak calon siswa dari tanya info hingga resmi mendaftar.
            </p>
          </div>
          {canCreate && (
            <button
              onClick={() => setShowModal(true)}
              className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Prospek</span>
            </button>
          )}
        </div>

        {/* Pipeline Stage Cards */}
        <div className="mb-6 grid gap-3 sm:grid-cols-4">
          {(["tanya_info", "konsultasi", "formulir", "mendaftar"] as const).map((t) => (
            <div key={t} className="rounded-xl border bg-white p-4 shadow-sm">
              <div className="flex items-center justify-between text-xs text-slate-500">
                <span>{tahapLabels[t]}</span>
                <UserPlus className="h-3.5 w-3.5 text-slate-400" />
              </div>
              <p className="mt-2 text-2xl font-bold">{items.filter((i) => i.tahap === t).length}</p>
            </div>
          ))}
        </div>

        <div className="rounded-xl border bg-white p-5 shadow-sm">
          <div className="mb-4 flex flex-col gap-3 sm:flex-row">
            <div className="relative w-full">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" />
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari nama calon, asal sekolah, atau kontak..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500"
              />
            </div>
            <select
              value={tahapFilter}
              onChange={(e) => setTahapFilter(e.target.value)}
              className="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-52"
            >
              <option value="">Semua Tahap</option>
              {Object.entries(tahapLabels).map(([k, v]) => (
                <option key={k} value={k}>{v}</option>
              ))}
            </select>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500">
                <tr>
                  <th className="px-4 py-3 font-medium">Calon Siswa</th>
                  <th className="px-4 py-3 font-medium">Asal Sekolah</th>
                  <th className="px-4 py-3 font-medium">Kontak & Sumber</th>
                  <th className="px-4 py-3 font-medium">Jadwal & Realisasi Follow-Up</th>
                  <th className="px-4 py-3 font-medium">Tahap Pipeline</th>
                  {(canUpdate || canDelete) && <th className="px-4 py-3 font-medium">Aksi</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-slate-400">Memuat data...</td></tr>
                ) : items.length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-slate-400">Belum ada data prospek PPDB.</td></tr>
                ) : items.map((p) => (
                  <tr key={p.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-900">{p.nama_calon}</div>
                      <div className="text-xs text-slate-400">{getUnitName(p.unit_id)}</div>
                    </td>
                    <td className="px-4 py-3">{p.asal_sekolah ?? "-"}</td>
                    <td className="px-4 py-3">
                      <div>{p.kontak ?? "-"}</div>
                      <div className="text-xs text-slate-400">{p.sumber}</div>
                      <div className="mt-1 flex flex-wrap gap-1.5">
                        {p.chat_session && (
                          <Link
                            href="/live-chat"
                            className="inline-flex items-center gap-1 rounded bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 border border-emerald-200 hover:bg-emerald-100"
                          >
                            <MessageCircle className="h-3 w-3" />
                            <span>{p.chat_session.kode_sesi}</span>
                          </Link>
                        )}
                        {p.interaksi && (
                          <Link
                            href={`/interaksi/${p.interaksi.id}`}
                            className="inline-flex items-center gap-1 rounded bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700 border border-blue-200 hover:bg-blue-100"
                          >
                            <MessagesSquare className="h-3 w-3" />
                            <span>Interaksi #{p.interaksi.id}</span>
                          </Link>
                        )}
                      </div>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      <span
                        className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize ${
                          p.status_follow_up === "terealisasi"
                            ? "bg-emerald-50 text-emerald-700"
                            : p.status_follow_up === "terjadwal"
                              ? "bg-amber-50 text-amber-700"
                              : "bg-slate-100 text-slate-600"
                        }`}
                      >
                        {(p.status_follow_up ?? "belum_dijadwalkan").replace("_", " ")}
                      </span>
                      {p.jadwal_follow_up && (
                        <div className="mt-1 text-slate-600">{formatTanggalWaktu(p.jadwal_follow_up)}</div>
                      )}
                      {p.realisasi_follow_up && (
                        <div className="mt-1 line-clamp-2 max-w-xs text-[11px] text-emerald-700">
                          Hasil: {p.realisasi_follow_up}
                        </div>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      {canUpdate ? (
                        <select
                          value={p.tahap}
                          onChange={(e) => handleChangeTahap(p.id, e.target.value)}
                          className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium"
                        >
                          {Object.entries(tahapLabels).map(([k, v]) => (
                            <option key={k} value={k}>{v}</option>
                          ))}
                        </select>
                      ) : (
                        <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">
                          {tahapLabels[p.tahap]}
                        </span>
                      )}
                    </td>
                    {(canUpdate || canDelete) && (
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-2">
                          {canUpdate && (
                            <button
                              type="button"
                              onClick={() => {
                                setFollowTarget(p);
                                setFollowDate(p.jadwal_follow_up ? p.jadwal_follow_up.slice(0, 16) : "");
                                setFollowStatus(p.status_follow_up || "terjadwal");
                                setFollowRealisasi(p.realisasi_follow_up || "");
                              }}
                              className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                              title="Atur Jadwal / Realisasi Follow-Up"
                            >
                              <CalendarClock className="h-3.5 w-3.5 text-blue-600" />
                              <span>Follow-Up</span>
                            </button>
                          )}
                          {canDelete && (
                            <button onClick={() => handleDelete(p.id)} className="text-red-500 hover:text-red-700" title="Hapus">
                              <Trash2 className="h-4 w-4" />
                            </button>
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        {showModal && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
              <h2 className="mb-4 text-lg font-bold">Tambah Prospek PPDB</h2>
              <form onSubmit={handleCreate} className="space-y-3 text-sm">
                <input required value={nama} onChange={(e) => setNama(e.target.value)} placeholder="Nama Calon Siswa" className="w-full rounded-lg border px-3 py-2" />
                <input value={asal} onChange={(e) => setAsal(e.target.value)} placeholder="Asal Sekolah" className="w-full rounded-lg border px-3 py-2" />
                <input value={kontak} onChange={(e) => setKontak(e.target.value)} placeholder="Nomor HP / WhatsApp" className="w-full rounded-lg border px-3 py-2" />
                <select value={sumber} onChange={(e) => setSumber(e.target.value)} className="w-full rounded-lg border px-3 py-2">
                  <option value="Live Chat">Live Chat</option>
                  <option value="WhatsApp">WhatsApp</option>
                  <option value="Tatap Muka">Tatap Muka</option>
                  <option value="Media Sosial">Media Sosial</option>
                </select>
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">Jadwal Follow-Up / Kunjungan (Opsional)</label>
                  <input
                    type="datetime-local"
                    value={jadwalFollowUp}
                    onChange={(e) => setJadwalFollowUp(e.target.value)}
                    className="w-full rounded-lg border px-3 py-2"
                  />
                </div>
                <textarea value={catatan} onChange={(e) => setCatatan(e.target.value)} placeholder="Catatan..." rows={2} className="w-full rounded-lg border px-3 py-2" />
                <div className="flex justify-end gap-2 pt-2">
                  <button type="button" onClick={() => setShowModal(false)} className="rounded-lg border px-4 py-2">Batal</button>
                  <button type="submit" className="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white">Simpan</button>
                </div>
              </form>
            </div>
          </div>
        )}

        {followTarget && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
              <h2 className="mb-1 text-lg font-bold text-slate-900">Jadwal & Realisasi Follow-Up</h2>
              <p className="mb-4 text-xs text-slate-500">Calon siswa: {followTarget.nama_calon}</p>
              <form onSubmit={handleSaveFollowUp} className="space-y-3 text-sm">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Status Follow-Up</label>
                  <select
                    value={followStatus}
                    onChange={(e) => setFollowStatus(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  >
                    <option value="terjadwal">Terjadwal</option>
                    <option value="terealisasi">Sudah Terealisasi</option>
                    <option value="belum_dijadwalkan">Belum Dijadwalkan</option>
                    <option value="batal">Batal</option>
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Tanggal & Jam Pertemuan / Follow-Up</label>
                  <input
                    type="datetime-local"
                    value={followDate}
                    onChange={(e) => setFollowDate(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Catatan Hasil Realisasi</label>
                  <textarea
                    rows={3}
                    value={followRealisasi}
                    onChange={(e) => setFollowRealisasi(e.target.value)}
                    placeholder="Contoh: Wali murid hadir observasi, siap melengkapi formulir gelombang 1..."
                    className="w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
                <div className="flex justify-end gap-2 pt-2">
                  <button type="button" onClick={() => setFollowTarget(null)} className="rounded-lg border px-4 py-2">
                    Batal
                  </button>
                  <button type="submit" className="rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white hover:bg-emerald-700">
                    Simpan Follow-Up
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
