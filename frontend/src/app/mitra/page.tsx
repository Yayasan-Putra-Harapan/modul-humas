"use client";

import AppSidebar from "@/components/app-sidebar";
import { useEffect, useState, useCallback } from "react";
import { Plus, Search, Handshake, Trash2, Database, Building2 } from "lucide-react";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  const match = document.cookie.split("; ").find((r) => r.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.substring("XSRF-TOKEN=".length)) : "";
}

type Mitra = {
  id: number;
  kode_vendor?: string;
  nama_mitra: string;
  nama_vendor?: string;
  kategori: string;
  kontak_person: string | null;
  telepon: string | null;
  email: string | null;
  alamat?: string | null;
  catatan?: string | null;
  status?: string;
  sumber?: string;
};

export default function MitraPage() {
  const [items, setItems] = useState<Mitra[]>([]);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [search, setSearch] = useState("");
  const [kategori, setKategori] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [showModal, setShowModal] = useState(false);

  const [nama, setNama] = useState("");
  const [katInput, setKatInput] = useState("media");
  const [pic, setPic] = useState("");
  const [telepon, setTelepon] = useState("");
  const [email, setEmail] = useState("");
  const [alamat, setAlamat] = useState("");

  const loadData = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const params = new URLSearchParams();
      if (search) params.set("q", search);
      if (kategori) params.set("kategori", kategori);
      const r = await fetch(`${API}/api/mitra?${params}`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });
      if (r.ok) {
        const json = await r.json();
        setItems(json.data?.data ?? []);
      } else {
        setItems([]);
        setError("Gagal memuat mitra dari API Modul Humas. Data Master Data tidak dapat ditampilkan.");
      }
    } catch (err) {
      console.error("Gagal mengambil data mitra & media:", err);
      setItems([]);
      setError("API Modul Humas di localhost:8000 tidak dapat dihubungi. Jalankan server Laravel, lalu muat ulang halaman ini.");
    } finally {
      setLoading(false);
    }
  }, [search, kategori]);

  useEffect(() => {
    fetch(`${API}/api/user`, { credentials: "include", headers: { Accept: "application/json" } })
      .then((r) => (r.ok ? r.json() : null))
      .then((u) => setPermissions(u?.permissions ?? []));
  }, []);

  useEffect(() => { loadData(); }, [loadData]);

  const canCreate = permissions.includes("interaksi.create") || permissions.includes("stakeholder.view");
  const canDelete = permissions.includes("interaksi.delete") || permissions.includes("stakeholder.view");

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      const r = await fetch(`${API}/api/mitra`, {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify({
          nama_mitra: nama,
          kategori: katInput,
          kontak_person: pic || undefined,
          telepon: telepon || undefined,
          email: email || undefined,
          alamat: alamat || undefined,
        }),
      });
      if (r.ok) {
        setShowModal(false);
        setNama(""); setPic(""); setTelepon(""); setEmail(""); setAlamat("");
        loadData();
      } else {
        const err = await r.json();
        alert(err.message || "Gagal menyimpan mitra ke Master Data.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async (id: number) => {
    if (!confirm("Hapus data mitra ini dari Master Data (MDM)?")) return;
    await fetch(`${API}/api/mitra/${id}`, {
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
            <div className="flex items-center gap-2">
              <h1 className="text-2xl font-bold text-slate-900">Mitra & Media Partner</h1>
              <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 border border-emerald-200">
                <Database className="h-3 w-3" /> Live MDM Sync
              </span>
            </div>
            <p className="mt-1 text-sm text-slate-500">
              Direktori mitra eksternal, media partner, pers, dan vendor rekanan terintegrasi Master Data Yayasan.
            </p>
          </div>
          {canCreate && (
            <button
              onClick={() => setShowModal(true)}
              className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 shadow-sm"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Mitra / Media</span>
            </button>
          )}
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-4 flex flex-col gap-3 sm:flex-row">
            <div className="relative w-full">
              <Search className="pointer-events-none absolute left-3.5 top-2.5 h-4 w-4 text-slate-400" />
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari nama mitra, media, kontak person, atau email..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-10 pr-4 text-sm outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
              />
            </div>
            <select
              value={kategori}
              onChange={(e) => setKategori(e.target.value)}
              className="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-64"
            >
              <option value="">Semua Kategori MDM</option>
              <option value="media">Media & Pers</option>
              <option value="sarana_prasarana">Sarana & Prasarana</option>
              <option value="teknologi">Teknologi & EduTech</option>
              <option value="katering">Katering & Konsumsi</option>
              <option value="seragam">Seragam & Pakaian</option>
              <option value="buku_pelajaran">Buku Pelajaran & Modul</option>
            </select>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-slate-500 border-b border-slate-100">
                <tr>
                  <th className="px-4 py-3 font-medium">Mitra / Media Partner</th>
                  <th className="px-4 py-3 font-medium">Kategori MDM</th>
                  <th className="px-4 py-3 font-medium">Narahubung / PIC</th>
                  <th className="px-4 py-3 font-medium">Kontak & Alamat</th>
                  <th className="px-4 py-3 font-medium">Status</th>
                  {canDelete && <th className="px-4 py-3 font-medium text-center">Aksi</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={6} className="px-4 py-10 text-center text-slate-400">Memuat data dari Master Data (MDM)...</td></tr>
                ) : error ? (
                  <tr><td colSpan={6} className="px-4 py-10 text-center text-red-600">{error}</td></tr>
                ) : items.length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-10 text-center text-slate-400">Belum ada data mitra atau media partner di Master Data.</td></tr>
                ) : items.map((m) => (
                  <tr key={m.id} className="hover:bg-slate-50/70 transition-colors">
                    <td className="px-4 py-3">
                      <div className="flex items-start gap-2.5">
                        <div className="p-2 rounded-lg bg-blue-50 text-blue-600 mt-0.5 shrink-0">
                          <Building2 className="h-4 w-4" />
                        </div>
                        <div>
                          <div className="font-semibold text-slate-900">{m.nama_mitra || m.nama_vendor}</div>
                          {m.kode_vendor && (
                            <div className="text-xs text-slate-400 font-mono mt-0.5">{m.kode_vendor}</div>
                          )}
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <span className="inline-block rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium capitalize text-slate-700">
                        {m.kategori.replace(/_/g, " ")}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-slate-700 font-medium">
                      {m.kontak_person || "-"}
                    </td>
                    <td className="px-4 py-3">
                      <div className="text-slate-800">{m.telepon || "-"}</div>
                      {m.email && <div className="text-xs text-slate-500 mt-0.5">{m.email}</div>}
                      {m.alamat && <div className="text-xs text-slate-400 line-clamp-1 mt-0.5">{m.alamat}</div>}
                    </td>
                    <td className="px-4 py-3">
                      <span className="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 border border-green-200">
                        {m.status || "Aktif"}
                      </span>
                    </td>
                    {canDelete && (
                      <td className="px-4 py-3 text-center">
                        <button
                          onClick={() => handleDelete(m.id)}
                          className="rounded p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 transition-colors"
                          title="Hapus dari MDM"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        {showModal && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm">
            <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
              <h2 className="mb-1 text-lg font-bold text-slate-900">Tambah Mitra / Media ke MDM</h2>
              <p className="mb-4 text-xs text-slate-500">Data akan tersimpan terpusat di server Master Data Yayasan.</p>
              <form onSubmit={handleCreate} className="space-y-3 text-sm">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Nama Instansi / Media / Mitra</label>
                  <input
                    required
                    value={nama}
                    onChange={(e) => setNama(e.target.value)}
                    placeholder="Contoh: Radar Banyumas / CV Harapan"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Kategori Rekanan</label>
                  <select
                    value={katInput}
                    onChange={(e) => setKatInput(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  >
                    <option value="media">Media Massa / Pers</option>
                    <option value="sarana_prasarana">Sarana & Prasarana</option>
                    <option value="teknologi">Teknologi & EduTech</option>
                    <option value="katering">Katering & Konsumsi</option>
                    <option value="seragam">Seragam & Busana</option>
                    <option value="buku_pelajaran">Buku Pelajaran & Perpustakaan</option>
                    <option value="lainnya">Lainnya</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Narahubung (PIC)</label>
                  <input
                    value={pic}
                    onChange={(e) => setPic(e.target.value)}
                    placeholder="Nama kontak person"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Nomor Telepon / WA</label>
                  <input
                    required
                    value={telepon}
                    onChange={(e) => setTelepon(e.target.value)}
                    placeholder="08123456789 atau 0281-635111"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                  <input
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="redaksi@media.com / info@mitra.com"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Alamat Kantor / Domisili</label>
                  <input
                    value={alamat}
                    onChange={(e) => setAlamat(e.target.value)}
                    placeholder="Purwokerto, Banyumas"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                  />
                </div>
                <div className="flex justify-end gap-2 pt-3">
                  <button
                    type="button"
                    onClick={() => setShowModal(false)}
                    className="rounded-lg border border-slate-300 px-4 py-2 font-medium text-slate-600 hover:bg-slate-50"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={submitting}
                    className="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                  >
                    {submitting ? "Menyimpan ke MDM..." : "Simpan ke MDM"}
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
