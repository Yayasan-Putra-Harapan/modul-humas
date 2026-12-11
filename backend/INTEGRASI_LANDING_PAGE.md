# Panduan Integrasi API Publik untuk Modul Landing Page

Dokumen ini diberikan kepada pengembang **Modul Landing Page** agar dapat menampilkan berita/pengumuman resmi yang disetujui Humas, menampung kritik/saran masyarakat umum, dan menampilkan formulir survei publik langsung dari `modul_humas_db`.

- **Base URL (Produksi):** `https://api-humas.putraharapan.my.id` *(Lokal: `http://localhost:8000`)*
- **Header standar:** `Accept: application/json`, `Content-Type: application/json` (untuk `POST`)
- **Autentikasi:** Tidak perlu login user (*public endpoints*, dilindungi *rate-limit* 60 req/menit).
- **CORS:** Jika Landing Page memanggil API langsung dari browser (*client-side*) di `https://putraharapan.my.id` (atau domain lain selain `localhost:3000`), pastikan URL asal Landing Page terdaftar di `CORS_ALLOWED_ORIGINS` pada `.env` backend Humas.

---

## 1. Daftar Unit Sekolah Aktif
`GET /api/public/units`

Digunakan untuk filter berita per unit atau dropdown tujuan kritik/saran masyarakat.

**Contoh Response (`200 OK`):**
```json
{
  "status": "success",
  "data": [
    { "id": 1, "kode_unit": "PG", "nama_unit": "Playgroup Putra Harapan", "jenjang": "PG" },
    { "id": 4, "kode_unit": "SMP", "nama_unit": "SMP Putra Harapan", "jenjang": "SMP" }
  ]
}
```

---

## 2. Daftar Berita & Pengumuman Resmi (`dipublikasikan`)
`GET /api/public/publikasi`

Hanya mengembalikan publikasi yang sudah disetujui pimpinan dan berstatus **`dipublikasikan`** (termasuk yang terbit otomatis via `auto_publish` setelah disetujui Kepala Sekolah / Ketua Yayasan).

**Query Parameter Opsional:**
- `unit_id`: filter berdasarkan unit (berita yayasan tetap ikut tampil)
- `jenis`: `Pengumuman`, `Kegiatan`, `Prestasi`, atau `Informasi`
- `has_gambar`: `1` untuk hanya mengambil publikasi yang memiliki foto sampul (`gambar_url`)
- `q`: kata kunci judul/isi
- `per_page`: jumlah per halaman (maks. 50)

**Field penting pada setiap item:** `id`, `slug`, `judul_publikasi`, `isi_publikasi`, `jenis_publikasi`, `cakupan_unit_id`, `kanal_tayang`, `gambar_url` *(URL gambar sampul atau `null`)*, `tautan_dokumentasi`, `published_at`, `penulis`.

**Detail Berita:**
`GET /api/public/publikasi/{slug_atau_id}`

---

## 2b. Galeri Publikasi Bergambar / Dokumentasi
`GET /api/public/galeri` *(opsional `?unit_id=4&per_page=12`)*

Mengembalikan publikasi resmi berstatus `dipublikasikan` yang memiliki foto sampul (`gambar_url`) atau `tautan_dokumentasi`, siap dipakai untuk halaman `/galeri` di Landing Page.

---

## 2c. Agenda Kegiatan Yayasan & Unit
`GET /api/public/agenda`

Hanya mengembalikan kegiatan resmi dari Humas yang **sudah disetujui pimpinan** (`disetujui` / `berjalan` / `selesai`) dan **ditandai tampil untuk publik** (`tampil_di_publik = true`). Agenda internal/rapat maupun jadwal follow-up PPDB tidak pernah terekspos ke sini.

**Query Parameter Opsional:**
- `unit_id`: filter berdasarkan unit terkait (kegiatan yayasan / lintas unit besar tetap ikut tampil)
- `tahun` & `bulan`: filter per tahun & bulan (`?tahun=2026&bulan=11`)
- `mendatang`: `1` untuk menampilkan agenda yang belum selesai saja
- `bidang`: filter bidang humas (mis. `marketing_ppdb`, `parenting`, `zis`, `masjid`, `humas`, `kerja_sama`, `antar_jenjang`)
- `per_page`: jumlah per halaman (maks. 50)

**Contoh Response Item (`200 OK`):**
```json
{
  "id": 12,
  "nama_kegiatan": "Open House PAUD dan SD",
  "tujuan": "Kunjungan kelas, perkenalan guru, dan tanya jawab bersama orang tua.",
  "deskripsi": "...",
  "lingkup": "lintas_unit",
  "bidang_humas": "marketing_ppdb",
  "tanggal_mulai": "2026-11-17",
  "tanggal_selesai": "2026-11-17",
  "waktu_kegiatan": "08.00",
  "lokasi_kegiatan": "Kompleks Yayasan Putra Harapan",
  "tautan_dokumentasi": null,
  "status": "disetujui",
  "unit_pengaju_id": 1,
  "unit_terlibat_ids": [1, 3],
  "label_unit": "PAUD & SD"
}
```

---

## 3. Kirim Kritik, Saran, Keluhan, atau Pertanyaan Masyarakat
`POST /api/public/masukan`

Otomatis membuat record di tabel `interaksi` dan `masukan` Humas, serta mengirim notifikasi ke `humas_unit` (jika `unit_id` diisi) atau `humas_yayasan` (jika `unit_id` `null`).

**Request Body JSON:**
```json
{
  "nama_pengirim": "Bapak Ahmad Fauzi",
  "kontak_pengirim": "081234567890",
  "unit_id": 4,
  "jenis_masukan": "Saran",
  "judul_masukan": "Jadwal Kunjungan Open House",
  "isi_masukan": "Apakah bisa dibuka sesi kunjungan hari Sabtu pagi?"
}
```
Nilai valid `jenis_masukan`: `Kritik`, `Saran`, `Keluhan`, `Pertanyaan`, `Apresiasi`.

**Contoh Response (`201 Created`):**
```json
{
  "status": "success",
  "message": "Terima kasih, kritik/masukan Anda telah kami terima dan diteruskan ke tim Humas.",
  "kode_referensi": "MAS-00012"
}
```

---

## 4. Daftar Survei Aktif & Pengiriman Jawaban Survei
### a. Ambil Survei Aktif
`GET /api/public/survei` *(opsional `?unit_id=4`)*

Mengembalikan survei berstatus `aktif` beserta daftar `pertanyaan` (`tipe`: `rating` 1–5 atau `teks`).

### b. Kirim Jawaban Survei
`POST /api/public/survei/{id}/respon`

**Request Body JSON:**
*(Catatan: `nama_responden` wajib diisi nama lengkap asli — min. 3 karakter, nama anonim seperti "Anonim" / "-" otomatis ditolak. `peran_responden` dan `kontak_responden` opsional namun disarankan untuk form publik.)*
```json
{
  "nama_responden": "Ibu Sari Wulandari",
  "peran_responden": "Wali Murid",
  "kontak_responden": "081234567890",
  "jawaban": {
    "q1": 5,
    "q2": 4,
    "q3": "Pelayanan informasi sudah ramah dan cepat."
  }
}
```

**Sinkronisasi Otomatis saat Pengisian Survei:**
- Tersimpan ke rekap hasil survei (`rata_rata_skor` dan rekap skor per pertanyaan langsung ter-update di dashboard & `/survei/{id}/hasil`).
- Otomatis tercatat sebagai catatan **Interaksi** (`jenis_interaksi: Pengisian Survei`, `sumber_interaksi: Website Publik`).
- Mengirim **notifikasi in-app** ke Humas unit/yayasan terkait.
- Jika rata-rata skor responden **≤ 2.5**, otomatis dieskalasi menjadi **Masukan prioritas tinggi** agar segera ditindaklanjuti.
