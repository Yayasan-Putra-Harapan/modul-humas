"use client";

import AppSidebar from "@/components/app-sidebar";
import { useEffect, useMemo, useState } from "react";
import { useRouter } from "next/navigation";

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

type Karyawan = {
  id: number;
  nip: string | null;
  nama: string;
  email: string | null;
  unit_id: number | null;
  unit: string | null;
  jabatan: string | null;
  roles?: string[];
  kategori_kepegawaian?: string;
  sumber_mdm?: string;
  is_aktif: boolean;
  sudah_memiliki_akun: boolean;
  user_id: number | null;
  role_humas: RoleAkun | null;
  akses_aktif: boolean;
};

type Role = "humas_yayasan" | "humas_unit" | "staf_internal";

type RoleAkun =
  | Role
  | "kepala_sekolah"
  | "ketua_yayasan";

function getXsrfToken(): string {
  if (typeof document === "undefined") return "";
  return decodeURIComponent(
    document.cookie
      .split("; ")
      .find((row) => row.startsWith("XSRF-TOKEN="))
      ?.split("=")[1] || ""
  );
}

function tentukanRoleOtomatis(
  jabatan: string | null
): "kepala_sekolah" | "ketua_yayasan" | null {
  if (jabatan === "kepala_sekolah") return "kepala_sekolah";
  if (jabatan === "ketua_yayasan") return "ketua_yayasan";
  return null;
}

function labelRole(role: RoleAkun | string | null): string {
  if (!role) return "-";
  const labels: Record<string, string> = {
    humas_yayasan: "Humas Yayasan",
    humas_unit: "Humas Unit",
    staf_internal: "Staf Internal (Guru / PIC)",
    kepala_sekolah: "Kepala Sekolah",
    ketua_yayasan: "Ketua Yayasan",
  };
  return labels[role] || role;
}

export default function PenggunaPage() {
  const router = useRouter();

  const [karyawan, setKaryawan] = useState<Karyawan[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [search, setSearch] = useState("");
  const [kategoriFilter, setKategoriFilter] = useState<"semua" | "guru" | "karyawan">("semua");

  const [showModal, setShowModal] = useState(false);
  const [mode, setMode] = useState<"create" | "edit">("create");
  const [selectedKaryawan, setSelectedKaryawan] = useState<Karyawan | null>(null);

  const [role, setRole] = useState<Role>("humas_unit");
  const [saving, setSaving] = useState(false);

  async function getKaryawan() {
    try {
      setLoading(true);
      setError("");

      const response = await fetch(
        `${API}/api/pengguna/karyawan-aktif`,
        {
          method: "GET",
          credentials: "include",
          headers: { Accept: "application/json" },
        }
      );

      if (response.status === 401) {
        router.replace("/login");
        return;
      }

      if (response.status === 403) {
        setError("Kamu tidak memiliki izin untuk melihat data pengguna.");
        return;
      }

      const result = await response.json();

      if (!response.ok || !result.success) {
        throw new Error(result.message || "Gagal mengambil data karyawan.");
      }

      setKaryawan(result.data || []);
    } catch (err) {
      setError(
        err instanceof Error
          ? err.message
          : "Terjadi kesalahan saat mengambil data."
      );
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    getKaryawan();
  }, []);

  const filteredKaryawan = useMemo(() => {
    const keyword = search.toLowerCase().trim();

    return karyawan.filter((item) => {
      const kat = (item.kategori_kepegawaian || "").toLowerCase();
      const sumber = item.sumber_mdm || "";
      const matchKategori =
        kategoriFilter === "semua" ||
        (kategoriFilter === "guru" && (sumber === "guru" || sumber === "guru_dan_karyawan" || kat.includes("guru"))) ||
        (kategoriFilter === "karyawan" && (sumber === "karyawan" || sumber === "guru_dan_karyawan" || kat.includes("karyawan") || kat.includes("staf")));

      if (!matchKategori) return false;
      if (!keyword) return true;

      return (
        item.nama.toLowerCase().includes(keyword) ||
        (item.email || "").toLowerCase().includes(keyword) ||
        (item.nip || "").toLowerCase().includes(keyword) ||
        (item.unit || "").toLowerCase().includes(keyword) ||
        (item.jabatan || "").toLowerCase().includes(keyword) ||
        (item.kategori_kepegawaian || "").toLowerCase().includes(keyword) ||
        (item.role_humas || "").toLowerCase().includes(keyword)
      );
    });
  }, [karyawan, search, kategoriFilter]);

  const totalSudahMemilikiAkun = karyawan.filter((item) => item.sudah_memiliki_akun).length;
  const totalBelumMemilikiAkun = karyawan.length - totalSudahMemilikiAkun;

  function bukaFormulirBuat(item: Karyawan) {
    setMode("create");
    setSelectedKaryawan(item);
    setRole("humas_unit");
    setError("");
    setSuccess("");
    setShowModal(true);
  }

  function bukaFormulirEdit(item: Karyawan) {
    setMode("edit");
    setSelectedKaryawan(item);
    const current = item.role_humas;
    if (current === "humas_unit" || current === "humas_yayasan" || current === "staf_internal") {
      setRole(current);
    } else {
      setRole("humas_unit");
    }
    setError("");
    setSuccess("");
    setShowModal(true);
  }

  const roleOtomatis = selectedKaryawan
    ? tentukanRoleOtomatis(selectedKaryawan.jabatan)
    : null;

  const roleAkun: RoleAkun = roleOtomatis || role;

  async function simpanAkun(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!selectedKaryawan) return;

    const roleStruktural = tentukanRoleOtomatis(selectedKaryawan.jabatan);
    const roleUntukDisimpan: RoleAkun = roleStruktural || role;

    if (
      !selectedKaryawan.unit_id &&
      !["humas_yayasan", "ketua_yayasan"].includes(roleUntukDisimpan)
    ) {
      setError("Karyawan belum memiliki unit di MDM.");
      return;
    }

    try {
      setSaving(true);
      setError("");
      setSuccess("");

      const url =
        mode === "create"
          ? `${API}/api/pengguna/buat-akun`
          : `${API}/api/pengguna/${selectedKaryawan.user_id}/role`;

      const method = mode === "create" ? "POST" : "PUT";
      const body =
        mode === "create"
          ? { mdm_karyawan_id: selectedKaryawan.id, role: roleUntukDisimpan }
          : { role: roleUntukDisimpan };

      const response = await fetch(url, {
        method,
        credentials: "include",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-XSRF-TOKEN": getXsrfToken(),
        },
        body: JSON.stringify(body),
      });

      const result = await response.json();

      if (response.status === 401) {
        router.replace("/login");
        return;
      }

      if (response.status === 403) {
        throw new Error("Hanya Admin Modul Humas yang dapat mengelola akun.");
      }

      if (!response.ok || !result.success) {
        if (result.errors) {
          const firstError = Object.values(result.errors)[0];
          throw new Error(Array.isArray(firstError) ? String(firstError[0]) : String(firstError));
        }
        throw new Error(result.message || "Gagal menyimpan data akun.");
      }

      setSuccess(
        mode === "create"
          ? `Akun ${selectedKaryawan.nama} (${labelRole(roleUntukDisimpan)}) berhasil dibuat.`
          : `Role ${selectedKaryawan.nama} berhasil diubah menjadi ${labelRole(roleUntukDisimpan)}.`
      );

      setShowModal(false);
      setSelectedKaryawan(null);
      await getKaryawan();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Terjadi kesalahan.");
    } finally {
      setSaving(false);
    }
  }

  async function toggleAkses(item: Karyawan) {
    if (!item.user_id) return;
    setError("");
    setSuccess("");
    try {
      const response = await fetch(
        `${API}/api/pengguna/${item.user_id}/toggle-akses`,
        {
          method: "PUT",
          credentials: "include",
          headers: {
            Accept: "application/json",
            "X-XSRF-TOKEN": getXsrfToken(),
          },
        }
      );
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.message || "Gagal mengubah status akses.");
      }
      setSuccess(result.message);
      await getKaryawan();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Gagal mengubah status akses.");
    }
  }

  return (
    <div className="min-h-screen bg-[#f6f8fc] text-slate-800 md:flex">
      <AppSidebar />

      <main className="min-w-0 flex-1">
        <header className="border-b border-slate-200 bg-white px-6 py-5 lg:px-8">
          <p className="text-sm text-slate-500">Manajemen Modul Humas</p>
          <h1 className="mt-1 text-xl font-semibold text-[#0b1f4b]">Pengelolaan Pengguna</h1>
          <p className="mt-1 text-sm text-slate-500">
            Kelola akun pengguna, tunjuk guru/staf menjadi Humas Unit atau Humas Yayasan, dan atur status akses.
          </p>
        </header>

        <div className="space-y-6 px-6 py-8 lg:px-8">
          <section className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 className="font-semibold text-slate-900">Integrasi Guru, Karyawan & SSO Master Data (MDM)</h2>
                <p className="mt-1 text-sm text-slate-500">
                  Data Guru (<code>/guru</code>) dan Karyawan/Staf (<code>/karyawan</code>) disinkronkan dari MDM. Baik
                  Guru maupun Staf dapat ditunjuk merangkap sebagai Humas Unit/Yayasan atau Guru PIC.
                </p>
              </div>
              <span className="w-fit rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-700">
                Sumber: MDM Live
              </span>
            </div>
          </section>

          <section className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div className="rounded-xl border border-slate-200 bg-white p-5">
              <p className="text-sm text-slate-500">Total Karyawan Aktif MDM</p>
              <p className="mt-1 text-2xl font-bold text-slate-900">{karyawan.length}</p>
            </div>
            <div className="rounded-xl border border-slate-200 bg-white p-5">
              <p className="text-sm text-slate-500">Sudah Memiliki Akses Humas</p>
              <p className="mt-1 text-2xl font-bold text-green-600">{totalSudahMemilikiAkun}</p>
            </div>
            <div className="rounded-xl border border-slate-200 bg-white p-5">
              <p className="text-sm text-slate-500">Belum Memiliki Akses</p>
              <p className="mt-1 text-2xl font-bold text-amber-600">{totalBelumMemilikiAkun}</p>
            </div>
          </section>

          {success && (
            <div className="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
              {success}
            </div>
          )}

          {error && (
            <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
              {error}
            </div>
          )}

          <section className="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div className="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 className="font-semibold text-slate-900">Daftar Guru & Karyawan MDM</h2>
                <p className="mt-1 text-sm text-slate-500">
                  Pilih guru atau staf untuk memberikan akses Modul Humas atau mengubah rolenya.
                </p>
              </div>
              <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
                <select
                  value={kategoriFilter}
                  onChange={(e) => setKategoriFilter(e.target.value as "semua" | "guru" | "karyawan")}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-slate-500"
                >
                  <option value="semua">Semua (Guru & Karyawan)</option>
                  <option value="guru">Guru MDM</option>
                  <option value="karyawan">Karyawan / Staf MDM</option>
                </select>
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari nama, NIP, email, unit, atau role..."
                  className="w-full rounded-lg border border-slate-300 px-4 py-2 text-sm outline-none transition focus:border-slate-500 sm:w-64"
                />
              </div>
            </div>

            {loading ? (
              <div className="px-5 py-12 text-center text-sm text-slate-500">Memuat data karyawan dari MDM...</div>
            ) : !error && filteredKaryawan.length === 0 ? (
              <div className="px-5 py-12 text-center text-sm text-slate-500">
                {search ? "Karyawan yang dicari tidak ditemukan." : "Belum ada data karyawan."}
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                      <th className="px-5 py-3 font-semibold">No.</th>
                      <th className="px-5 py-3 font-semibold">Karyawan</th>
                      <th className="px-5 py-3 font-semibold">Email / Username</th>
                      <th className="px-5 py-3 font-semibold">Unit & Jabatan MDM</th>
                      <th className="px-5 py-3 font-semibold">Role Modul Humas</th>
                      <th className="px-5 py-3 font-semibold">Status Akses</th>
                      <th className="px-5 py-3 font-semibold">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {filteredKaryawan.map((item, index) => (
                      <tr key={item.id} className="transition hover:bg-slate-50">
                        <td className="whitespace-nowrap px-5 py-4 text-slate-500">{index + 1}</td>
                        <td className="whitespace-nowrap px-5 py-4">
                          <div className="font-medium text-slate-800">{item.nama}</div>
                          {item.nip && <div className="text-xs text-slate-400 font-mono">NIP: {item.nip}</div>}
                        </td>
                        <td className="whitespace-nowrap px-5 py-4 text-slate-600">
                          <div>{item.email || "-"}</div>
                        </td>
                        <td className="whitespace-nowrap px-5 py-4 text-slate-600">
                          <div>{item.unit || "-"}</div>
                          <div className="mt-1 flex flex-wrap items-center gap-1.5">
                            <span className={`rounded px-1.5 py-0.5 text-[10px] font-semibold ${
                              item.sumber_mdm === "guru"
                                ? "bg-emerald-50 text-emerald-700"
                                : item.sumber_mdm === "guru_dan_karyawan"
                                  ? "bg-indigo-50 text-indigo-700"
                                  : "bg-slate-100 text-slate-600"
                            }`}>
                              {item.kategori_kepegawaian || "Karyawan / Staf"}
                            </span>
                            <span className="text-xs text-slate-400 capitalize">
                              {item.jabatan?.replace("_", " ") || "-"}
                            </span>
                          </div>
                        </td>
                        <td className="whitespace-nowrap px-5 py-4">
                          {item.sudah_memiliki_akun ? (
                            <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-700 border border-blue-200">
                              {labelRole(item.role_humas)}
                            </span>
                          ) : (
                            <span className="text-xs text-slate-400">Belum terdaftar</span>
                          )}
                        </td>
                        <td className="whitespace-nowrap px-5 py-4">
                          {!item.sudah_memiliki_akun ? (
                            <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-700">
                              Belum Punya Akun
                            </span>
                          ) : item.akses_aktif ? (
                            <span className="rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700">
                              Aktif
                            </span>
                          ) : (
                            <span className="rounded-full bg-red-50 px-3 py-1 text-xs font-medium text-red-700">
                              Dinonaktifkan
                            </span>
                          )}
                        </td>
                        <td className="whitespace-nowrap px-5 py-4">
                          {item.sudah_memiliki_akun ? (
                            <div className="flex items-center gap-2">
                              {!tentukanRoleOtomatis(item.jabatan) && (
                                <button
                                  onClick={() => bukaFormulirEdit(item)}
                                  className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                >
                                  Ubah Role
                                </button>
                              )}
                              <button
                                onClick={() => toggleAkses(item)}
                                className={`rounded-lg px-2.5 py-1.5 text-xs font-medium ${
                                  item.akses_aktif
                                    ? "border border-red-200 text-red-600 hover:bg-red-50"
                                    : "bg-green-600 text-white hover:bg-green-700"
                                }`}
                              >
                                {item.akses_aktif ? "Nonaktifkan" : "Aktifkan"}
                              </button>
                            </div>
                          ) : (
                            <button
                              onClick={() => bukaFormulirBuat(item)}
                              className="rounded-lg bg-[#0b1f4b] px-3 py-2 text-xs font-medium text-white transition hover:bg-[#1d5fd6]"
                            >
                              Buat Akun
                            </button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {!loading && (
              <div className="border-t border-slate-200 px-5 py-3 text-xs text-slate-500">
                Menampilkan {filteredKaryawan.length} dari {karyawan.length} karyawan aktif MDM.
              </div>
            )}
          </section>
        </div>
      </main>

      {showModal && selectedKaryawan && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <div className="w-full max-w-lg rounded-2xl bg-white shadow-xl">
            <div className="border-b border-slate-200 px-6 py-5">
              <h2 className="text-lg font-semibold text-slate-900">
                {mode === "create" ? "Buat Akun Pengguna" : "Ubah Role Pengguna"}
              </h2>
              <p className="mt-1 text-sm text-slate-500">
                {mode === "create"
                  ? "Berikan akses Modul Humas berdasarkan data karyawan MDM."
                  : "Perbarui role akses Modul Humas (misal menunjuk Guru menjadi Humas Unit)."}
              </p>
            </div>

            <form onSubmit={simpanAkun} className="space-y-4 p-6">
              {error && (
                <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                  {error}
                </div>
              )}

              <div>
                <label className="mb-1 block text-sm font-medium text-slate-700">Nama Karyawan</label>
                <input
                  type="text"
                  value={selectedKaryawan.nama}
                  disabled
                  className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                />
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block text-sm font-medium text-slate-700">Email Login MDM</label>
                  <input
                    type="email"
                    value={selectedKaryawan.email || ""}
                    disabled
                    className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-slate-700">Unit Kerja MDM</label>
                  <input
                    type="text"
                    value={selectedKaryawan.unit || "-"}
                    disabled
                    className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                  />
                </div>
              </div>

              <div>
                <label className="mb-1 block text-sm font-medium text-slate-700">Role Modul Humas</label>
                {roleOtomatis ? (
                  <div className="w-full rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-medium text-blue-800">
                    {labelRole(roleOtomatis)}
                    <p className="mt-1 text-xs font-normal text-blue-700">
                      Role struktural ditentukan otomatis berdasarkan data MDM.
                    </p>
                  </div>
                ) : (
                  <select
                    value={role}
                    onChange={(e) => setRole(e.target.value as Role)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-slate-500"
                  >
                    <option value="humas_unit">Humas Unit (Mengelola Humas di Unit Terkait)</option>
                    <option value="humas_yayasan">Humas Yayasan (Lintas Unit & Tingkat Yayasan)</option>
                    <option value="staf_internal">Staf Internal (Guru / Wali Kelas / PIC Kegiatan)</option>
                  </select>
                )}
              </div>

              <div>
                <label className="mb-1 block text-sm font-medium text-slate-700">Cakupan Unit Akses</label>
                <input
                  type="text"
                  value={
                    ["humas_yayasan", "ketua_yayasan"].includes(roleAkun)
                      ? "Seluruh Unit Yayasan"
                      : selectedKaryawan.unit || "-"
                  }
                  disabled
                  className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                />
              </div>

              <div className="rounded-lg border border-blue-100 bg-blue-50 px-4 py-3">
                <p className="text-xs leading-relaxed text-blue-700">
                  <strong>Catatan Login:</strong> Karyawan masuk ke Modul Humas menggunakan{" "}
                  <strong>Email / NIP</strong> dan <strong>Password</strong> yang terdaftar di{" "}
                  <strong>Master Data Management (MDM)</strong> pusat.
                </p>
              </div>

              <div className="flex justify-end gap-3 border-t border-slate-100 pt-4">
                <button
                  type="button"
                  onClick={() => {
                    setShowModal(false);
                    setError("");
                  }}
                  disabled={saving}
                  className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="rounded-lg bg-[#0b1f4b] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#1d5fd6] disabled:opacity-50"
                >
                  {saving ? "Menyimpan..." : mode === "create" ? "Simpan Akun" : "Simpan Perubahan"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
