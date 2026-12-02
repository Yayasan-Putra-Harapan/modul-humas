# Panduan Integrasi API Publik untuk Modul Landing Page

Dokumen ini diberikan kepada pengembang **Modul Landing Page** agar dapat menampilkan berita/pengumuman resmi yang disetujui Humas, menampung kritik/saran masyarakat umum, dan menampilkan formulir survei publik langsung dari `modul_humas_db`.

- **Base URL (Lokal):** `http://localhost:8000`
- **Header standar:** `Accept: application/json`, `Content-Type: application/json` (untuk `POST`)
- **Autentikasi:** Tidak perlu login user (*public endpoints*, dilindungi *rate-limit* 60 req/menit).
- **CORS:** Jika Landing Page memanggil API dari browser (*client-side*) di port/domain selain `http://localhost:3000` atau `http://localhost:3001`, tambahkan URL asal Landing Page ke `config/cors.php` pada `allowed_origins`.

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
- `q`: kata kunci judul/isi
- `per_page`: jumlah per halaman (maks. 50)

**Detail Berita:**
`GET /api/public/publikasi/{slug_atau_id}`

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
```json
{
  "nama_responden": "Ibu Sari Wulandari",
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
