<?php

namespace Database\Seeders;

use App\Models\AgendaRelasi;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\ChecklistAktivitas;
use App\Models\FaqHumas;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use App\Models\PersetujuanPerencanaan;
use App\Models\PersetujuanPublikasi;
use App\Models\ProspekPpdb;
use App\Models\Publikasi;
use App\Models\Survei;
use App\Models\SurveiRespon;
use App\Models\TindakLanjut;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Database\Seeder;

class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (User::count() === 0) {
            $this->call(AdminModulSeeder::class);
        }

        $humas1  = User::role('humas_unit')->where('akses_aktif', true)->first();
        $humas2  = User::role('humas_unit')->where('akses_aktif', true)->where('id', '!=', $humas1?->id)->first() ?? $humas1;
        $humasY  = User::role('humas_yayasan')->where('akses_aktif', true)->first();
        $kepseks = User::role('kepala_sekolah')->where('akses_aktif', true)->get();
        $ketua   = User::role('ketua_yayasan')->where('akses_aktif', true)->first();
        $fallbackUser = User::where('akses_aktif', true)->first() ?? User::first();

        if (!$fallbackUser) {
            $this->command?->warn('Belum ada user di database.');
            return;
        }

        $unitSampleId    = $humas1?->unit_id ?? 4; // SMP Putra Harapan
        $unitUntukKepsek = $kepseks->first()?->unit_id ?? 3; // SD Putra Harapan
        $kepsekSesuai    = $kepseks->firstWhere('unit_id', $unitUntukKepsek);

        // Referensi karyawan & stakeholder dari MDM (fallback nama Indonesia realistis bila MDM offline)
        $guruPic1 = ['id' => null, 'nama' => 'Ustadzah Siti Rahmawati, S.Pd.'];
        $guruPic2 = ['id' => null, 'nama' => 'Ahmad Fauzan, M.Pd.'];
        $ot1 = ['id' => null, 'nama' => 'Budi Santoso & Ratna Dewi', 'telepon' => '081227451101'];
        $ot2 = ['id' => null, 'nama' => 'Hendra Kusuma & Maya Sari', 'telepon' => '081328904412'];
        $ot3 = ['id' => null, 'nama' => 'Agus Setiawan & Nurul Hidayah', 'telepon' => '085647119820'];
        $siswa1 = ['id' => null, 'nama' => 'Muhammad Rizky Pratama', 'unit_id' => 5];

        try {
            $mdm = app(MasterDataService::class);
            if ($mdm->isAvailable()) {
                $karyawan = collect($mdm->getKaryawanAktif());
                $guruUnit = $karyawan->where('unit_id', $unitSampleId)->firstWhere('role', 'guru')
                    ?? $karyawan->firstWhere('role', 'guru')
                    ?? $karyawan->first();
                $guruUnit2 = $karyawan->where('role', 'guru')->where('id', '!=', $guruUnit['id'] ?? 0)->first()
                    ?? $guruUnit;

                if (!empty($guruUnit['nama'])) {
                    $guruPic1 = ['id' => $guruUnit['id'], 'nama' => $guruUnit['nama']];
                }
                if (!empty($guruUnit2['nama'])) {
                    $guruPic2 = ['id' => $guruUnit2['id'], 'nama' => $guruUnit2['nama']];
                }

                $stakeholders = collect($mdm->getStakeholders());
                $orangTuaList = $stakeholders->where('tipe', 'orang_tua')->values();
                $siswaList    = $stakeholders->where('tipe', 'siswa')->values();

                if ($orangTuaList->count() >= 1) {
                    $s = $orangTuaList->first(fn ($i) => in_array($unitSampleId, $i['unit_ids'] ?? [])) ?? $orangTuaList->get(0);
                    $ot1 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? $ot1['telepon']];
                }
                if ($orangTuaList->count() >= 2) {
                    $s = $orangTuaList->where('id', '!=', $ot1['id'])->first() ?? $orangTuaList->get(1);
                    $ot2 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? $ot2['telepon']];
                }
                if ($orangTuaList->count() >= 3) {
                    $s = $orangTuaList->whereNotIn('id', [$ot1['id'], $ot2['id']])->first() ?? $orangTuaList->get(2);
                    $ot3 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? $ot3['telepon']];
                }
                if ($siswaList->isNotEmpty()) {
                    $sw = $siswaList->firstWhere('unit_id', 5) ?? $siswaList->first();
                    $siswa1 = ['id' => $sw['id'], 'nama' => $sw['nama'], 'unit_id' => $sw['unit_id'] ?? 5];
                }
            }
        } catch (\Throwable) {
            // Gunakan fallback realistis jika MDM sementara offline
        }

        $pic1UserId = $guruPic1['id'] ? User::where('mdm_karyawan_id', $guruPic1['id'])->value('id') : null;
        $pic2UserId = $guruPic2['id'] ? User::where('mdm_karyawan_id', $guruPic2['id'])->value('id') : null;
        $creatorId  = ($humas1 ?? $humasY ?? $fallbackUser)->id;
        $creator2Id = ($humas2 ?? $humas1 ?? $humasY ?? $fallbackUser)->id;
        $yayasanId  = ($humasY ?? $humas1 ?? $fallbackUser)->id;

        // ─── 1. Interaksi, Masukan & Tindak Lanjut ────────────────────────────
        $intAc = Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Keluhan AC Lab Komputer Ruang 2 Tidak Dingin'],
            [
                'master_stakeholder_id' => $ot1['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => 4, // SMP
                'tanggal_interaksi'     => now()->subDays(2),
                'jenis_interaksi'       => 'Tatap Muka',
                'bidang_humas'          => 'hubungan_masyarakat',
                'deskripsi'             => "Wali murid ({$ot1['nama']}) menyampaikan ruangan Lab Komputer SMP terasa panas saat jam praktik siang.",
                'sumber_interaksi'      => 'Tatap Muka',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $masAc = Masukan::firstOrCreate(
            ['interaksi_id' => $intAc->id],
            [
                'jenis_masukan'   => 'Keluhan',
                'judul_masukan'   => 'AC Lab Komputer Ruang 2 SMP Kurang Dingin',
                'isi_masukan'     => 'Mohon pengecekan filter dan pengisian freon AC di Lab Komputer Ruang 2 agar pembelajaran TIK tetap nyaman.',
                'sumber_masukan'  => 'Tatap Muka',
                'nama_pengirim'   => $ot1['nama'],
                'kontak_pengirim' => $ot1['telepon'],
                'prioritas'       => 'mendesak',
                'status_masukan'  => 'baru',
            ]
        );
        if ($masAc->wasRecentlyCreated) {
            $masAc->created_at = now()->subHours(28);
            $masAc->save();
        }

        // Kasus 2: Usulan Parkir Antar-Jemput SD (Diproses + Arahan Pimpinan + Tindak Lanjut)
        $intParkir = Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Penataan Jalur Antar-Jemput Gerbang Selatan SD'],
            [
                'master_stakeholder_id' => $ot2['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => 3, // SD
                'tanggal_interaksi'     => now()->subDays(3),
                'jenis_interaksi'       => 'Saran & Masukan',
                'bidang_humas'          => 'hubungan_masyarakat',
                'deskripsi'             => "Usulan dari {$ot2['nama']} agar dibuat zona drop-off khusus kelas 1-3 saat jam pulang.",
                'sumber_interaksi'      => 'Website Publik',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $kepsekSd = $kepseks->firstWhere('unit_id', 3) ?? $kepsekSesuai ?? $ketua;
        $masParkir = Masukan::firstOrCreate(
            ['interaksi_id' => $intParkir->id],
            [
                'jenis_masukan'          => 'Saran',
                'judul_masukan'          => 'Penataan Zona Drop-Off Antar Jemput SD',
                'isi_masukan'            => 'Sebaiknya jalur antar-jemput kelas rendah dipisah di gerbang selatan dan dibantu petugas keamanan pukul 12.30-13.15 WIB.',
                'sumber_masukan'         => 'Website Publik',
                'nama_pengirim'          => $ot2['nama'],
                'kontak_pengirim'        => $ot2['telepon'],
                'prioritas'              => 'tinggi',
                'status_masukan'         => 'diproses',
                'arahan_pimpinan'        => $kepsekSd ? 'Koordinasikan dengan koordinator satpam dan wali kelas untuk uji coba sistem kartu jemput mulai Senin.' : null,
                'pemberi_arahan_user_id' => $kepsekSd?->id,
            ]
        );
        if ($masParkir->tindakLanjut()->count() === 0) {
            TindakLanjut::create([
                'masukan_id'              => $masParkir->id,
                'master_user_id'          => $creatorId,
                'tanggal_tindak_lanjut'   => now()->subDay(),
                'deskripsi_tindak_lanjut' => 'Menyusun denah jalur drop-off bersama koordinator keamanan dan memasang banner petunjuk di gerbang selatan.',
                'hasil_tindak_lanjut'     => 'Titik tunggu kelas 1-3 sudah ditetapkan dan siap disosialisasikan ke wali murid.',
                'status'                  => 'proses',
            ]);
        }

        // Kasus 3: Tiket Portal Wali Murid (Jadwal Rapor) -> Diproses
        $intRapor = Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Tanya Jadwal Pembagian Rapor Semester Ganjil'],
            [
                'master_stakeholder_id' => $ot3['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => $unitUntukKepsek,
                'tanggal_interaksi'     => now()->subDay(),
                'jenis_interaksi'       => 'Tiket Wali Murid',
                'bidang_humas'          => 'antar_jenjang',
                'deskripsi'             => "Tiket pertanyaan dari {$ot3['nama']} melalui Portal Wali Murid mengenai teknis pengambilan rapor.",
                'sumber_interaksi'      => 'Modul Wali Murid',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $masRapor = Masukan::firstOrCreate(
            ['tiket_wali_murid_id' => 'TKT-WM-2026-001'],
            [
                'interaksi_id'           => $intRapor->id,
                'jenis_masukan'          => 'Pertanyaan',
                'judul_masukan'          => 'Teknis & Sesi Pembagian Rapor Semester Ganjil',
                'isi_masukan'            => 'Apakah pembagian rapor dilaksanakan luring per sesi waktu dan bolehkah diwakilkan bila orang tua bertugas luar kota?',
                'sumber_masukan'         => 'Modul Wali Murid',
                'nama_pengirim'          => $ot3['nama'],
                'kontak_pengirim'        => $ot3['telepon'],
                'prioritas'              => 'normal',
                'status_masukan'         => 'diproses',
                'arahan_pimpinan'        => $kepsekSesuai ? 'Kirimkan edaran jadwal sesi konsultasi wali kelas dan format surat kuasa pengambilan rapor.' : null,
                'pemberi_arahan_user_id' => $kepsekSesuai?->id,
            ]
        );
        if ($masRapor->tindakLanjut()->count() === 0) {
            TindakLanjut::create([
                'masukan_id'              => $masRapor->id,
                'master_user_id'          => $creatorId,
                'tanggal_tindak_lanjut'   => now()->subHours(6),
                'deskripsi_tindak_lanjut' => 'Mengirimkan balasan jadwal pembagian rapor per kelas dan tautan surat edaran resmi.',
                'hasil_tindak_lanjut'     => 'Wali murid telah menerima rincian jadwal sesi pukul 09.00-10.00 WIB.',
                'status'                  => 'proses',
            ]);
        }

        // Kasus 4: Boarding School -> Selesai
        $intBoarding = Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Konsultasi Jadwal Kunjungan Asrama & Pengiriman Paket Santri'],
            [
                'master_stakeholder_id' => $ot1['id'],
                'master_user_id'        => $creator2Id,
                'unit_id'               => 6, // Boarding School
                'tanggal_interaksi'     => now()->subDays(4),
                'jenis_interaksi'       => 'Konsultasi Boarding',
                'bidang_humas'          => 'parenting',
                'deskripsi'             => 'Orang tua santri menanyakan jadwal sambang akhir pekan dan prosedur penitipan obat/vitamin.',
                'sumber_interaksi'      => 'WhatsApp',
                'status'                => 'selesai',
            ]
        );

        $masBoarding = Masukan::firstOrCreate(
            ['interaksi_id' => $intBoarding->id],
            [
                'jenis_masukan'   => 'Pertanyaan',
                'judul_masukan'   => 'Jadwal Kunjungan Asrama & Penitipan Perlengkapan Santri',
                'isi_masukan'     => 'Mohon info jam besuk asrama hari Ahad serta ketentuan makanan yang diperbolehkan.',
                'sumber_masukan'  => 'WhatsApp',
                'nama_pengirim'   => 'Ibu Dewi Anggraini',
                'kontak_pengirim' => '081391002244',
                'prioritas'       => 'normal',
                'status_masukan'  => 'selesai',
            ]
        );
        if ($masBoarding->tindakLanjut()->count() === 0) {
            TindakLanjut::create([
                'masukan_id'              => $masBoarding->id,
                'master_user_id'          => $creator2Id,
                'tanggal_tindak_lanjut'   => now()->subDays(3),
                'deskripsi_tindak_lanjut' => 'Mengirimkan panduan tata tertib kunjungan asrama dan nomor kontak musyrif/musyrifah piket.',
                'hasil_tindak_lanjut'     => 'Wali santri sudah memahami jadwal kunjungan (Ahad 08.00-16.00 WIB).',
                'status'                  => 'selesai',
            ]);
        }

        // Kasus 5: ZIS & Masjid Yayasan (Tercatat)
        Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Konfirmasi Donasi Program Beasiswa Yatim Dhuafa ZIS'],
            [
                'master_user_id'    => $yayasanId,
                'unit_id'           => null,
                'tanggal_interaksi' => now()->subDays(1),
                'jenis_interaksi'   => 'Relasi Donatur',
                'bidang_humas'      => 'lembaga_zis',
                'deskripsi'         => 'Komunikasi penerimaan donasi rutin bulanan dan laporan penyaluran ZIS kepada donatur tetap.',
                'sumber_interaksi'  => 'Tatap Muka',
                'status'            => 'selesai',
            ]
        );

        // Kasus 6: Kerja Sama Media SMA (Tercatat)
        Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Koordinasi Liputan Prestasi Olimpiade Sains SMA'],
            [
                'master_stakeholder_id' => $siswa1['id'],
                'master_user_id'        => $creator2Id,
                'unit_id'               => 5, // SMA
                'tanggal_interaksi'     => now()->subHours(5),
                'jenis_interaksi'       => 'Koordinasi Media',
                'bidang_humas'          => 'kerja_sama_lembaga',
                'deskripsi'             => "Koordinasi rilis pers prestasi {$siswa1['nama']} dengan mitra media lokal Purwokerto.",
                'sumber_interaksi'      => 'WhatsApp',
                'status'                => 'tercatat',
            ]
        );

        // ─── 2. Perencanaan Kegiatan, Checklist, Dokumentasi & Agenda Publik ─
        $kegLalu1 = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Open House & Tryout Akbar SD–SMP 2025'],
            [
                'tujuan'                       => 'Menarik minat calon peserta didik melalui tryout akademik dan tur fasilitas sekolah.',
                'lingkup'                      => 'lintas_unit',
                'bidang_humas'                 => 'marketing_ppdb',
                'tahun_perencanaan'            => 2025,
                'unit_pengaju_id'              => 3,
                'unit_terlibat_ids'            => [3, 4],
                'tanggal_mulai'                => '2025-11-15',
                'tanggal_selesai'              => '2025-11-15',
                'waktu_kegiatan'               => '08.00 - 12.00 WIB',
                'pic_name'                     => $guruPic1['nama'],
                'pic_user_id'                  => $pic1UserId,
                'anggaran'                     => 8500000,
                'lokasi_kegiatan'              => 'Kompleks SD & SMP Putra Harapan Purwokerto',
                'jumlah_peserta'               => 185,
                'deskripsi'                    => 'Kegiatan pengenalan sekolah dan tryout yang diikuti 185 calon peserta didik.',
                'tautan_dokumentasi'           => 'https://drive.google.com/drive/folders/dokumentasi-open-house-2025',
                'catatan_dokumentasi'          => 'Foto kegiatan, video aftermovie, dan daftar hadir digital telah diarsipkan oleh tim dokumentasi.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi & Publikasi Humas',
                'pengaju_user_id'              => $creatorId,
                'status'                       => 'selesai',
                'tampil_di_publik'             => false,
                'catatan_evaluasi'             => 'Antusiasme orang tua sangat baik (185 siswa hadir, 78 keluarga langsung mengambil formulir PPDB).',
                'keputusan_evaluasi'           => 'dilanjutkan_dengan_perbaikan',
                'rekomendasi_tahun_berikutnya' => 'Gunakan registrasi QR Code dan tambah 2 meja konsultasi keuangan agar tidak terjadi antrean.',
            ]
        );

        PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Pameran Pendidikan & Bazar ZIS Yayasan 2025'],
            [
                'tujuan'                       => 'Menampilkan karya siswa lintas jenjang sekaligus penggalangan dana sosial ZIS.',
                'lingkup'                      => 'yayasan',
                'bidang_humas'                 => 'antar_jenjang',
                'tahun_perencanaan'            => 2025,
                'unit_pengaju_id'              => null,
                'unit_terlibat_ids'            => [1, 2, 3, 4, 5, 6],
                'tanggal_mulai'                => '2025-10-18',
                'tanggal_selesai'              => '2025-10-19',
                'waktu_kegiatan'               => '08.00 - 15.00 WIB',
                'pic_name'                     => ($humasY ?? $fallbackUser)->name,
                'pic_user_id'                  => $yayasanId,
                'anggaran'                     => 18500000,
                'lokasi_kegiatan'              => 'Aula Utama Yayasan Putra Harapan',
                'jumlah_peserta'               => 420,
                'deskripsi'                    => 'Pameran karya proyek P5/Kurikulum, pentas tahfidz, dan bazar amal Lembaga ZIS.',
                'tautan_dokumentasi'           => 'https://drive.google.com/drive/folders/pameran-pendidikan-2025',
                'catatan_dokumentasi'          => 'Liputan berita telah diterbitkan di website yayasan dan media mitra.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi Yayasan',
                'pengaju_user_id'              => $yayasanId,
                'status'                       => 'selesai',
                'tampil_di_publik'             => false,
                'catatan_evaluasi'             => 'Seluruh unit berpartisipasi aktif dan menghimpun infak pendidikan Rp 14.200.000.',
                'keputusan_evaluasi'           => 'dilanjutkan_tahun_berikutnya',
                'rekomendasi_tahun_berikutnya' => 'Pertahankan kolaborasi stan antar-jenjang dan tambahkan sesi talkshow parenting.',
            ]
        );

        // Agenda Publik 1: Open House PAUD & SD (Disetujui + Tampil di Publik)
        $kegOpenHouse = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Open House PAUD dan SD Putra Harapan'],
            [
                'tujuan'                       => 'Mengenalkan lingkungan belajar PAUD, TK, dan SD kepada calon wali murid baru.',
                'lingkup'                      => 'lintas_unit',
                'bidang_humas'                 => 'marketing_ppdb',
                'tahun_perencanaan'            => 2026,
                'referensi_kegiatan_id'        => $kegLalu1->id,
                'unit_pengaju_id'              => 3,
                'unit_terlibat_ids'            => [1, 2, 3],
                'tanggal_mulai'                => now()->addDays(7)->toDateString(),
                'tanggal_selesai'              => now()->addDays(7)->toDateString(),
                'waktu_kegiatan'               => '08.00 - 11.30 WIB',
                'pic_name'                     => $guruPic1['nama'],
                'pic_user_id'                  => $pic1UserId,
                'anggaran'                     => 9500000,
                'lokasi_kegiatan'              => 'Kompleks Yayasan Putra Harapan, Jl. Ks. Tubun No. 77',
                'jumlah_peserta'               => 200,
                'deskripsi'                    => 'Kunjungan kelas, perkenalan guru, mini lomba mewarnai, dan tanya jawab PPDB bersama orang tua.',
                'penanggung_jawab_dokumentasi' => 'Bagian Dokumentasi SD & PAUD',
                'pengaju_user_id'              => $creatorId,
                'status'                       => 'disetujui',
                'tampil_di_publik'             => true,
            ]
        );

        // Agenda Publik 2: Trial Class SMP Boarding School (Berjalan + Tampil di Publik)
        $kegTrial = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Trial Class SMP Boarding School Putra Harapan'],
            [
                'tujuan'                       => 'Memberikan pengalaman belajar dan pengenalan kehidupan asrama bagi siswa kelas VI.',
                'lingkup'                      => 'lintas_unit',
                'bidang_humas'                 => 'marketing_ppdb',
                'tahun_perencanaan'            => 2026,
                'unit_pengaju_id'              => 4,
                'unit_terlibat_ids'            => [4, 6],
                'tanggal_mulai'                => now()->addDays(12)->toDateString(),
                'tanggal_selesai'              => now()->addDays(12)->toDateString(),
                'waktu_kegiatan'               => '08.30 - 12.00 WIB',
                'pic_name'                     => $guruPic2['nama'],
                'pic_user_id'                  => $pic2UserId,
                'anggaran'                     => 6500000,
                'lokasi_kegiatan'              => 'Kampus SMP Boarding School Putra Harapan',
                'jumlah_peserta'               => 90,
                'deskripsi'                    => 'Siswa kelas VI mengikuti simulasi pembelajaran interaktif, observasi tahfidz, dan tur fasilitas asrama.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi SMP & Boarding',
                'pengaju_user_id'              => $creator2Id,
                'status'                       => 'berjalan',
                'tampil_di_publik'             => true,
            ]
        );

        // Agenda Publik 3: Mabit & Muhasabah Masjid/Asrama (Tanpa anggaran khusus + Disetujui + Tampil di Publik)
        $kegMabit = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Mabit dan Muhasabah Akhir Semester'],
            [
                'tujuan'                       => 'Pembinaan iman, takwa, dan kebersamaan santri SMP & SMA menjelang akhir semester.',
                'lingkup'                      => 'lintas_unit',
                'bidang_humas'                 => 'masjid_sekolah',
                'tahun_perencanaan'            => 2026,
                'unit_pengaju_id'              => 6,
                'unit_terlibat_ids'            => [4, 5, 6],
                'tanggal_mulai'                => now()->addDays(18)->toDateString(),
                'tanggal_selesai'              => now()->addDays(19)->toDateString(),
                'waktu_kegiatan'               => '19.00 - 06.00 WIB',
                'pic_name'                     => 'Ustadz Ridwan Maulana',
                'pic_user_id'                  => $pic2UserId,
                'anggaran'                     => null, // Tanpa anggaran khusus (divisi baru / swadaya masjid)
                'lokasi_kegiatan'              => 'Masjid & Asrama Putra Harapan',
                'jumlah_peserta'               => 260,
                'deskripsi'                    => 'Malam bina iman dan takwa, qiyamul lail berjamaah, dan refleksi target hafalan akhir semester.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi Masjid & Boarding',
                'pengaju_user_id'              => $yayasanId,
                'status'                       => 'disetujui',
                'tampil_di_publik'             => true,
            ]
        );

        // Agenda 4: Seminar Parenting Menunggu Persetujuan Kepsek/Ketua Yayasan
        $unitTerlibatWait = $kepseks->pluck('unit_id')->filter()->unique()->values()->all();
        if (empty($unitTerlibatWait)) {
            $unitTerlibatWait = [3, 4];
        }
        $kegParenting = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Seminar Parenting Islami: Mendampingi Anak di Era Digital'],
            [
                'tujuan'                       => 'Menyelaraskan pola asuh orang tua di rumah dengan pembiasaan karakter di sekolah.',
                'lingkup'                      => count($unitTerlibatWait) > 1 ? 'lintas_unit' : 'unit',
                'bidang_humas'                 => 'parenting',
                'tahun_perencanaan'            => 2026,
                'unit_pengaju_id'              => count($unitTerlibatWait) > 1 ? null : $unitSampleId,
                'unit_terlibat_ids'            => $unitTerlibatWait,
                'tanggal_mulai'                => now()->addDays(24)->toDateString(),
                'tanggal_selesai'              => now()->addDays(24)->toDateString(),
                'waktu_kegiatan'               => '08.30 - 11.30 WIB',
                'pic_name'                     => $guruPic1['nama'],
                'pic_user_id'                  => $pic1UserId,
                'anggaran'                     => 5500000,
                'lokasi_kegiatan'              => 'Aula Serbaguna Yayasan Putra Harapan',
                'jumlah_peserta'               => 150,
                'deskripsi'                    => 'Kajian parenting bersama konselor keluarga dan forum diskusi wali murid lintas jenjang.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi Humas Yayasan',
                'pengaju_user_id'              => $yayasanId,
                'status'                       => 'menunggu_persetujuan',
                'tampil_di_publik'             => true,
            ]
        );

        if ($kegParenting->persetujuan()->count() === 0) {
            foreach ($kepseks->whereIn('unit_id', $unitTerlibatWait) as $ks) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id'     => $kegParenting->id,
                    'pejabat_user_id'    => $ks->id,
                    'peran_pejabat'      => 'kepala_sekolah',
                    'unit_id'            => $ks->unit_id,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
        }

        // Agenda 5: Program ZIS Yayasan
        $kegZis = PerencanaanKegiatan::firstOrCreate(
            ['nama_kegiatan' => 'Penyaluran Beasiswa ZIS & Santunan Yatim Dhuafa'],
            [
                'tujuan'                       => 'Menyalurkan amanah zakat, infak, dan sedekah untuk siswa yatim dan keluarga prasejahtera sekitar sekolah.',
                'lingkup'                      => 'yayasan',
                'bidang_humas'                 => 'lembaga_zis',
                'tahun_perencanaan'            => 2026,
                'unit_pengaju_id'              => null,
                'unit_terlibat_ids'            => [1, 2, 3, 4, 5, 6, 7],
                'tanggal_mulai'                => now()->addDays(14)->toDateString(),
                'tanggal_selesai'              => now()->addDays(14)->toDateString(),
                'waktu_kegiatan'               => '09.00 - 11.30 WIB',
                'pic_name'                     => ($humasY ?? $fallbackUser)->name,
                'pic_user_id'                  => $yayasanId,
                'anggaran'                     => 15000000,
                'lokasi_kegiatan'              => 'Masjid Utama Yayasan Putra Harapan',
                'jumlah_peserta'               => 120,
                'deskripsi'                    => 'Penyerahan simbolis paket perlengkapan sekolah, beasiswa semester, dan santunan warga sekitar.',
                'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi Lembaga ZIS',
                'pengaju_user_id'              => $yayasanId,
                'status'                       => 'disetujui',
                'tampil_di_publik'             => false,
            ]
        );

        // Checklist Aktivitas untuk kegiatan
        $checklistSeed = [
            [$kegLalu1, [
                ['judul_tugas' => 'Pembuatan poster digital & undangan ke TK/SD mitra', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Penataan meja registrasi & ruang tryout', 'tahap' => 'pelaksanaan', 'is_selesai' => true],
                ['judul_tugas' => 'Unggah tautan dokumentasi & rekap laporan evaluasi', 'tahap' => 'pasca_kegiatan', 'is_selesai' => true],
            ]],
            [$kegOpenHouse, [
                ['judul_tugas' => 'Siapkan sistem registrasi QR Code (rekomendasi 2025)', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Publikasi poster Open House ke Website & Instagram', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Siapkan ruang kelas peraga PAUD & SD serta tim pemandu', 'tahap' => 'pelaksanaan', 'is_selesai' => false],
                ['judul_tugas' => 'Dokumentasi foto/video & unggah laporan kegiatan', 'tahap' => 'pasca_kegiatan', 'is_selesai' => false],
            ]],
            [$kegTrial, [
                ['judul_tugas' => 'Konfirmasi kehadiran pendaftar Trial Class via WhatsApp', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Pelaksanaan simulasi kelas & tur asrama Boarding', 'tahap' => 'pelaksanaan', 'is_selesai' => true],
                ['judul_tugas' => 'Rekap daftar prospek PPDB & dokumentasi liputan', 'tahap' => 'pasca_kegiatan', 'is_selesai' => false],
            ]],
            [$kegMabit, [
                ['judul_tugas' => 'Koordinasi imam, pemateri muhasabah, dan konsumsi sahur', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Dokumentasi kegiatan malam bina iman & unggah ke Drive', 'tahap' => 'pasca_kegiatan', 'is_selesai' => false],
            ]],
            [$kegZis, [
                ['judul_tugas' => 'Verifikasi data penerima beasiswa & santunan ZIS per unit', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Penyerahan bantuan & laporan pertanggungjawaban donatur', 'tahap' => 'pasca_kegiatan', 'is_selesai' => false],
            ]],
        ];

        foreach ($checklistSeed as [$kegModel, $items]) {
            if ($kegModel->checklist()->count() === 0) {
                foreach ($items as $idx => $ci) {
                    ChecklistAktivitas::create([
                        'perencanaan_id'       => $kegModel->id,
                        'judul_tugas'          => $ci['judul_tugas'],
                        'tahap'                => $ci['tahap'],
                        'penanggung_jawab'     => $kegModel->pic_name,
                        'batas_waktu'          => $kegModel->tanggal_mulai,
                        'is_selesai'           => $ci['is_selesai'],
                        'selesai_pada'         => $ci['is_selesai'] ? now()->subDay() : null,
                        'selesai_oleh_user_id' => $ci['is_selesai'] ? ($kegModel->pic_user_id ?? $kegModel->pengaju_user_id) : null,
                        'urutan'               => $idx + 1,
                    ]);
                }
            }
        }

        // ─── 3. Publikasi (Berita, Pengumuman, Prestasi, Informasi) ─────────
        Publikasi::firstOrCreate(
            ['slug' => 'ppdb-yayasan-putra-harapan-2027-2028'],
            [
                'judul_publikasi'    => 'Penerimaan Murid Baru Yayasan Putra Harapan 2027/2028 Resmi Dibuka',
                'isi_publikasi'      => "Yayasan Pendidikan Islam Putra Harapan Purwokerto membuka pendaftaran murid baru tahun ajaran 2027/2028 untuk jenjang Playgroup, TK, SD, SMP, SMA, serta program Boarding School.\n\nOrang tua dan calon siswa dapat menghadiri agenda Open House atau menghubungi layanan Humas untuk konsultasi program pendidikan dan beasiswa.",
                'jenis_publikasi'    => 'Informasi',
                'unit_pengaju_id'    => null,
                'cakupan_unit_id'    => null,
                'pengaju_user_id'    => $yayasanId,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subDays(2),
                'kanal_tayang'       => ['Website Yayasan', 'Instagram', 'Portal Wali Murid'],
                'tautan_dokumentasi' => 'https://ppdb.putraharapan.my.id/',
            ]
        );

        Publikasi::firstOrCreate(
            ['slug' => 'siswa-sma-putra-harapan-juara-olimpiade-sains'],
            [
                'judul_publikasi'    => 'Siswa SMA Putra Harapan Raih Medali Emas Olimpiade Sains Provinsi',
                'isi_publikasi'      => "Alhamdulillah, {$siswa1['nama']} berhasil meraih Medali Emas pada ajang Olimpiade Sains Tingkat Provinsi Jawa Tengah.\n\nPrestasi ini merupakan hasil pembinaan intensif tim olimpiade sekolah dan dukungan penuh keluarga besar SMA Putra Harapan.",
                'jenis_publikasi'    => 'Prestasi',
                'unit_pengaju_id'    => 5,
                'cakupan_unit_id'    => 5,
                'cakupan_unit_ids'   => [5],
                'pengaju_user_id'    => $creator2Id,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subDay(),
                'kanal_tayang'       => ['Website Yayasan', 'Instagram'],
                'tautan_dokumentasi' => 'https://drive.google.com/drive/folders/liputan-olimpiade-sma',
            ]
        );

        Publikasi::firstOrCreate(
            ['slug' => 'liputan-open-house-sd-smp-putra-harapan'],
            [
                'judul_publikasi'    => 'Ratusan Calon Siswa Meriahkan Tryout Akbar & Tur Sekolah Putra Harapan',
                'isi_publikasi'      => "Suasana meriah menyelimuti kompleks SD dan SMP Putra Harapan dalam rangkaian acara Tryout Akbar dan pengenalan program unggulan sekolah.\n\nSelain mengikuti tryout akademik, para orang tua berkesempatan berdialog langsung dengan guru serta meninjau fasilitas laboratorium dan masjid sekolah.",
                'jenis_publikasi'    => 'Liputan Kegiatan',
                'unit_pengaju_id'    => 3,
                'cakupan_unit_id'    => 3,
                'cakupan_unit_ids'   => [3, 4],
                'pengaju_user_id'    => $creatorId,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subHours(8),
                'kanal_tayang'       => ['Website Yayasan', 'YouTube'],
                'tautan_dokumentasi' => 'https://drive.google.com/drive/folders/dokumentasi-open-house-2025',
            ]
        );

        Publikasi::firstOrCreate(
            ['slug' => 'penyaluran-beasiswa-zis-putra-harapan'],
            [
                'judul_publikasi'    => 'Lembaga ZIS Putra Harapan Salurkan Beasiswa Pendidikan Semester Berjalan',
                'isi_publikasi'      => 'Melalui sinergi donatur dan wali murid, Lembaga ZIS Yayasan Putra Harapan menyalurkan beasiswa pendidikan serta paket perlengkapan belajar bagi siswa berprestasi dan warga sekitar sekolah.',
                'jenis_publikasi'    => 'Berita',
                'unit_pengaju_id'    => null,
                'cakupan_unit_id'    => null,
                'pengaju_user_id'    => $yayasanId,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subHours(4),
                'kanal_tayang'       => ['Website Yayasan', 'Instagram'],
            ]
        );

        $pubWaiting = Publikasi::firstOrCreate(
            ['slug' => 'edaran-jadwal-pembagian-rapor-semester-ganjil'],
            [
                'judul_publikasi'  => 'Pengumuman Jadwal Pembagian Rapor Semester Ganjil & Libur Sekolah',
                'isi_publikasi'    => 'Pembagian rapor semester ganjil akan dilaksanakan secara bertahap sesuai sesi masing-masing kelas. Dimohon kehadiran Bapak/Ibu wali murid sesuai jadwal yang telah ditetapkan wali kelas.',
                'jenis_publikasi'  => 'Pengumuman',
                'unit_pengaju_id'  => $unitUntukKepsek,
                'cakupan_unit_id'  => $unitUntukKepsek,
                'cakupan_unit_ids' => [$unitUntukKepsek],
                'pengaju_user_id'  => $creatorId,
                'status_publikasi' => 'menunggu_persetujuan',
                'auto_publish'     => true,
                'kanal_tayang'     => ['Website Yayasan', 'Portal Wali Murid'],
            ]
        );
        if ($pubWaiting->persetujuan()->count() === 0) {
            $approverUnitIdsPub = app(MasterDataService::class)->getApproverUnitIdsFor($unitUntukKepsek);
            foreach ($kepseks->whereIn('unit_id', $approverUnitIdsPub) as $ksPub) {
                PersetujuanPublikasi::create([
                    'publikasi_id'                => $pubWaiting->id,
                    'pemberi_persetujuan_user_id' => $ksPub->id,
                    'status_persetujuan'          => 'menunggu',
                ]);
            }
        }

        // ─── 4. Survei Kepuasan & Responden ───────────────────────────────────
        $surveiYayasan = Survei::firstOrCreate(
            ['judul' => 'Survei Kepuasan Layanan Komunikasi & Informasi Yayasan'],
            [
                'unit_id'         => null,
                'pembuat_user_id' => $yayasanId,
                'deskripsi'       => 'Mengukur kualitas layanan informasi, ketanggapan Humas, serta keterbukaan informasi kegiatan yayasan.',
                'pertanyaan'      => [
                    ['id' => 'q1', 'teks' => 'Kecepatan respon tim Humas dalam melayani pertanyaan orang tua', 'tipe' => 'rating'],
                    ['id' => 'q2', 'teks' => 'Kejelasan informasi agenda & pengumuman sekolah', 'tipe' => 'rating'],
                    ['id' => 'q3', 'teks' => 'Kualitas komunikasi kegiatan parenting & program ZIS', 'tipe' => 'rating'],
                    ['id' => 'q4', 'teks' => 'Saran dan harapan untuk layanan Humas ke depan', 'tipe' => 'teks'],
                ],
                'status'          => 'aktif',
                'tanggal_mulai'   => now()->startOfMonth()->toDateString(),
                'tanggal_selesai' => now()->endOfMonth()->toDateString(),
            ]
        );

        if ($surveiYayasan->respon()->count() === 0) {
            SurveiRespon::create([
                'survei_id'             => $surveiYayasan->id,
                'nama_responden'        => $ot1['nama'],
                'peran_responden'       => 'Wali Murid',
                'kontak_responden'      => $ot1['telepon'],
                'master_stakeholder_id' => $ot1['id'],
                'jawaban'               => ['q1' => 5, 'q2' => 5, 'q3' => 4, 'q4' => 'Informasi agenda di website dan portal wali murid sangat membantu.'],
                'rata_rata_skor'        => 4.67,
            ]);
            SurveiRespon::create([
                'survei_id'             => $surveiYayasan->id,
                'nama_responden'        => $ot2['nama'],
                'peran_responden'       => 'Wali Murid',
                'kontak_responden'      => $ot2['telepon'],
                'master_stakeholder_id' => $ot2['id'],
                'jawaban'               => ['q1' => 4, 'q2' => 5, 'q3' => 5, 'q4' => 'Mohon pengingat kajian parenting dikirimkan H-3 acara.'],
                'rata_rata_skor'        => 4.67,
            ]);
        }

        $surveiUnit = Survei::firstOrCreate(
            ['judul' => 'Evaluasi Pelaksanaan Layanan Informasi PPDB & Unit Sekolah'],
            [
                'unit_id'         => 3, // SD Putra Harapan
                'pembuat_user_id' => $creatorId,
                'deskripsi'       => 'Penilaian orang tua terhadap keramahan pelayanan tamu, konsultasi PPDB, dan penyampaian informasi sekolah.',
                'pertanyaan'      => [
                    ['id' => 'q1', 'teks' => 'Keramahan dan kejelasan penjelasan petugas PPDB', 'tipe' => 'rating'],
                    ['id' => 'q2', 'teks' => 'Kemudahan akses informasi jadwal dan biaya pendaftaran', 'tipe' => 'rating'],
                    ['id' => 'q3', 'teks' => 'Catatan atau masukan tambahan', 'tipe' => 'teks'],
                ],
                'status'          => 'aktif',
                'tanggal_mulai'   => now()->startOfMonth()->toDateString(),
                'tanggal_selesai' => now()->endOfMonth()->toDateString(),
            ]
        );

        if ($surveiUnit->respon()->count() === 0) {
            SurveiRespon::create([
                'survei_id'             => $surveiUnit->id,
                'nama_responden'        => $ot3['nama'],
                'peran_responden'       => 'Calon Wali Murid',
                'kontak_responden'      => $ot3['telepon'],
                'master_stakeholder_id' => $ot3['id'],
                'jawaban'               => ['q1' => 5, 'q2' => 4, 'q3' => 'Tur ruang kelas SD dan penjelasan program tahfidz sangat jelas.'],
                'rata_rata_skor'        => 4.5,
            ]);
        }

        // ─── 5. Live Chat & Prospek PPDB ──────────────────────────────────────
        $chat1 = ChatSession::firstOrCreate(
            ['kode_sesi' => 'CHAT-PG-001'],
            [
                'unit_id'               => 2, // TK Putra Harapan
                'master_stakeholder_id' => $ot1['id'],
                'nama_pengirim'         => 'Ibu Anisa Wulandari',
                'tipe_pengirim'         => 'calon_siswa',
                'kontak_pengirim'       => '081326778890',
                'topik'                 => 'Pendaftaran Trial Class TK & Ketentuan Usia Masuk',
                'kategori'              => 'PPDB',
                'status'                => 'terbuka',
                'last_message_at'       => now()->subMinutes(25),
            ]
        );
        if ($chat1->messages()->count() === 0) {
            ChatMessage::create([
                'chat_session_id' => $chat1->id,
                'sender_type'     => 'stakeholder',
                'sender_name'     => 'Ibu Anisa Wulandari',
                'pesan'           => 'Assalamualaikum admin, untuk anak usia 4,5 tahun apakah bisa ikut Trial Class di TK Putra Harapan bulan ini?',
                'is_read'         => false,
            ]);
            $chat1->syncToInteraksi($creatorId);
        }

        $intProspekSmp = Interaksi::firstOrCreate(
            ['topik_interaksi' => 'Konsultasi Biaya Masuk & Asrama SMP Boarding (Live Chat)'],
            [
                'master_stakeholder_id' => $ot3['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => 4, // SMP
                'tanggal_interaksi'     => now()->subHours(4),
                'jenis_interaksi'       => 'Informasi PPDB',
                'bidang_humas'          => 'marketing_ppdb',
                'deskripsi'             => "{$ot3['nama']} menanyakan rincian biaya asrama SMP Boarding dan jadwal Trial Class.",
                'sumber_interaksi'      => 'Live Chat',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $chat2 = ChatSession::firstOrCreate(
            ['kode_sesi' => 'CHAT-SMP-002'],
            [
                'interaksi_id'          => $intProspekSmp->id,
                'unit_id'               => 4,
                'master_stakeholder_id' => $ot3['id'],
                'nama_pengirim'         => $ot3['nama'],
                'tipe_pengirim'         => 'wali_murid',
                'kontak_pengirim'       => $ot3['telepon'],
                'topik'                 => 'Rincian Biaya & Jadwal Trial Class SMP Boarding',
                'kategori'              => 'PPDB',
                'assigned_user_id'      => $creatorId,
                'status'                => 'berlangsung',
                'last_message_at'       => now()->subHours(1),
            ]
        );
        if ($chat2->messages()->count() === 0) {
            ChatMessage::create([
                'chat_session_id' => $chat2->id,
                'sender_type'     => 'stakeholder',
                'sender_name'     => $ot3['nama'],
                'pesan'           => 'Selamat siang, kami tertarik mendaftarkan putra kami ke SMP Boarding School. Mohon info jadwal Trial Class terdekat.',
                'is_read'         => true,
            ]);
            ChatMessage::create([
                'chat_session_id' => $chat2->id,
                'sender_type'     => 'humas',
                'sender_user_id'  => $creatorId,
                'sender_name'     => ($humas1 ?? $humasY ?? $fallbackUser)->name,
                'pesan'           => "Waalaikumsalam {$ot3['nama']}. Trial Class terdekat dijadwalkan dua minggu lagi pukul 08.30 WIB. Kami catat untuk konfirmasi tempat ya.",
                'is_read'         => true,
            ]);
        }

        ProspekPpdb::firstOrCreate(
            ['nama_calon' => 'Nadia Putri Azzahra', 'unit_id' => 4],
            [
                'pic_user_id'      => $creatorId,
                'chat_session_id'  => $chat2->id,
                'interaksi_id'     => $intProspekSmp->id,
                'asal_sekolah'     => 'SD Negeri 1 Purwokerto',
                'kontak'           => $ot3['telepon'],
                'sumber'           => 'Live Chat',
                'tahap'            => 'konsultasi',
                'catatan'          => 'Berminat ikut Trial Class SMP Boarding School bulan ini.',
                'jadwal_follow_up' => now()->addDays(2)->setTime(10, 0),
                'status_follow_up' => 'terjadwal',
            ]
        );
        ProspekPpdb::firstOrCreate(
            ['nama_calon' => 'Muhammad Rafa Al-Fatih', 'unit_id' => 3],
            [
                'pic_user_id'         => $creatorId,
                'asal_sekolah'        => 'TK Pertiwi Purwokerto',
                'kontak'              => '081215889901',
                'sumber'              => 'Open House',
                'tahap'               => 'formulir',
                'catatan'             => 'Sudah mengambil formulir saat acara Open House dan sedang melengkapi berkas.',
                'jadwal_follow_up'    => now()->addDays(1)->setTime(9, 30),
                'status_follow_up'    => 'terjadwal',
            ]
        );
        ProspekPpdb::firstOrCreate(
            ['nama_calon' => 'Alya Khairunnisa', 'unit_id' => 2],
            [
                'pic_user_id'      => $creatorId,
                'chat_session_id'  => $chat1->id,
                'asal_sekolah'     => 'Playgroup Ceria',
                'kontak'           => '081326778890',
                'sumber'           => 'Live Chat',
                'tahap'            => 'tanya_info',
                'catatan'          => 'Menanyakan usia minimal TK A dan jadwal kunjungan kelas.',
                'jadwal_follow_up' => now()->addDays(3)->setTime(10, 0),
                'status_follow_up' => 'belum_dijadwalkan',
            ]
        );
        ProspekPpdb::firstOrCreate(
            ['nama_calon' => 'Bagas Pratama Wijaya', 'unit_id' => 5],
            [
                'pic_user_id'         => $creator2Id,
                'asal_sekolah'        => 'SMP Negeri 2 Banyumas',
                'kontak'              => '085726004411',
                'sumber'              => 'WhatsApp',
                'tahap'               => 'mendaftar',
                'catatan'             => 'Sudah menyelesaikan pendaftaran gelombang 1 program tahfidz SMA.',
                'jadwal_follow_up'    => now()->subDays(1)->setTime(9, 0),
                'status_follow_up'    => 'terealisasi',
                'realisasi_follow_up' => 'Calon siswa dan orang tua sudah menyelesaikan wawancara dan verifikasi berkas.',
                'tanggal_realisasi'   => now()->subDays(1)->setTime(11, 0),
            ]
        );

        // ─── 6. Agenda Relasi Stakeholder (Donatur, Mitra Media, Alumni) ─────
        AgendaRelasi::firstOrCreate(
            ['judul_agenda' => 'Audiensi Program Beasiswa Yatim & Dhuafa ZIS'],
            [
                'unit_id'           => null,
                'pic_user_id'       => $yayasanId,
                'tipe_stakeholder'  => 'donatur',
                'nama_stakeholder'  => 'Komunitas Pengusaha Muslim Banyumas',
                'kontak'            => '08112900455',
                'tujuan'            => 'Mempresentasikan laporan penyaluran ZIS semester lalu dan peluang kerja sama beasiswa baru.',
                'tanggal_jadwal'    => now()->addDays(3)->setTime(13, 30),
                'lokasi_atau_kanal' => 'Kantor Yayasan Putra Harapan',
                'status'            => 'terjadwal',
            ]
        );

        AgendaRelasi::firstOrCreate(
            ['judul_agenda' => 'Realisasi Sponsorship & Dukungan Perpustakaan Unit'],
            [
                'unit_id'               => 3,
                'pic_user_id'           => $creatorId,
                'interaksi_id'          => $intParkir->id,
                'tipe_stakeholder'      => 'donatur',
                'nama_stakeholder'      => 'H. Hendra Wijaya (Donatur Pendidikan)',
                'kontak'                => '081327881200',
                'tujuan'                => 'Serah terima komitmen bantuan buku bacaan islami dan pojok literasi SD.',
                'tanggal_jadwal'        => now()->subDays(1)->setTime(10, 0),
                'lokasi_atau_kanal'     => 'Ruang Kepala Sekolah SD',
                'status'                => 'terealisasi',
                'tanggal_realisasi'     => now()->subDays(1)->setTime(11, 15),
                'hasil_realisasi'       => 'Donatur menyerahkan bantuan dana pengadaan 60 paket buku literasi dan rak baca.',
                'nilai_dukungan'        => 12500000,
                'rencana_tindak_lanjut' => 'Kirimkan ucapan terima kasih resmi serta dokumentasi pojok baca setelah terpasang.',
            ]
        );

        AgendaRelasi::firstOrCreate(
            ['judul_agenda' => 'Koordinasi Publikasi Prestasi Siswa dengan Media Lokal'],
            [
                'unit_id'           => 5,
                'pic_user_id'       => $creator2Id,
                'tipe_stakeholder'  => 'mitra_media',
                'nama_stakeholder'  => 'Redaksi Radar Banyumas',
                'kontak'            => '085291003344',
                'tujuan'            => 'Penjadwalan liputan khusus prestasi Olimpiade Sains dan agenda PPDB Yayasan.',
                'tanggal_jadwal'    => now()->addDays(4)->setTime(10, 0),
                'lokasi_atau_kanal' => 'Kantor Humas SMA Putra Harapan',
                'status'            => 'terjadwal',
            ]
        );

        AgendaRelasi::firstOrCreate(
            ['judul_agenda' => 'Temu Alumni & Sharing Session Karier Siswa Kelas XII'],
            [
                'unit_id'           => 5,
                'pic_user_id'       => $creator2Id,
                'tipe_stakeholder'  => 'alumni',
                'nama_stakeholder'  => 'Ikatan Alumni Putra Harapan (IKAPH)',
                'kontak'            => '085742118899',
                'tujuan'            => 'Persiapan sesi berbagi pengalaman studi perguruan tinggi bagi siswa kelas XII.',
                'tanggal_jadwal'    => now()->addDays(9)->setTime(14, 0),
                'lokasi_atau_kanal' => 'Zoom Meeting',
                'status'            => 'terjadwal',
            ]
        );

        // ─── 7. FAQ Live Chat ─────────────────────────────────────────────────
        FaqHumas::firstOrCreate(
            ['pertanyaan' => 'Jam Operasional Layanan Humas Yayasan'],
            ['unit_id' => null, 'pembuat_user_id' => $yayasanId, 'kategori' => 'Umum', 'jawaban' => 'Layanan Humas Yayasan buka Senin–Jumat pukul 07.30–15.30 WIB dan Sabtu pukul 08.00–12.00 WIB.']
        );
        FaqHumas::firstOrCreate(
            ['pertanyaan' => 'Syarat Pendaftaran PPDB Tahun Ajaran Baru'],
            ['unit_id' => null, 'pembuat_user_id' => $yayasanId, 'kategori' => 'PPDB', 'jawaban' => 'Dokumen pendaftaran: fotokopi Kartu Keluarga, akta kelahiran, pas foto 3x4 (2 lembar), dan rapor terakhir (khusus SD/SMP/SMA).']
        );
        FaqHumas::firstOrCreate(
            ['pertanyaan' => 'Jadwal Kunjungan Asrama Boarding School'],
            ['unit_id' => 6, 'pembuat_user_id' => $creator2Id, 'kategori' => 'Boarding', 'jawaban' => 'Kunjungan wali santri dijadwalkan setiap hari Ahad pukul 08.00–16.00 WIB dengan melapor terlebih dahulu ke musyrif/musyrifah piket.']
        );
        FaqHumas::firstOrCreate(
            ['pertanyaan' => 'Cara Menyalurkan Zakat, Infak & Wakaf melalui Lembaga ZIS'],
            ['unit_id' => null, 'pembuat_user_id' => $yayasanId, 'kategori' => 'ZIS', 'jawaban' => 'Penyaluran ZIS dapat dilakukan langsung melalui kantor Lembaga ZIS Yayasan atau transfer resmi rekening yayasan dengan konfirmasi ke tim Humas.']
        );

        // ─── 8. Notifikasi In-App (hanya dibuat jika user belum punya notif) ───
        foreach ($kepseks as $ks) {
            if (Notifikasi::where('user_id', $ks->id)->count() === 0) {
                Notifikasi::kirim(
                    $ks->id,
                    'Persetujuan Perencanaan Kegiatan',
                    "Kegiatan '{$kegParenting->nama_kegiatan}' menunggu persetujuan Anda.",
                    'persetujuan',
                    "/perencanaan-kegiatan/{$kegParenting->id}"
                );
            }
        }
        if (Notifikasi::where('user_id', $creatorId)->count() === 0) {
            Notifikasi::kirim(
                $creatorId,
                'Masukan Prioritas Mendesak',
                "Keluhan dari {$ot1['nama']}: {$masAc->judul_masukan}",
                'masukan',
                "/masukan/{$masAc->id}"
            );
        }

        $this->command?->info('SampleDataSeeder selesai: data transaksi realistis lintas jenjang & bidang berhasil diisi.');
    }
}
