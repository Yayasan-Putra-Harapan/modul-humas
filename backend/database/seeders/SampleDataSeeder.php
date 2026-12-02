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
use App\Models\Publikasi;
use App\Models\ProspekPpdb;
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
        $humas1  = User::role('humas_unit')->first();
        $humas2  = User::role('humas_unit')->where('id', '!=', $humas1?->id)->first() ?? $humas1;
        $humasY  = User::role('humas_yayasan')->first();
        $kepseks = User::role('kepala_sekolah')->get();
        $ketua   = User::role('ketua_yayasan')->first();

        if (!$humas1 && !$humasY) {
            $this->command->warn('Belum ada user operasional (humas_unit / humas_yayasan) yang terdaftar.');
            return;
        }

        // Bersihkan sisa data lama/prototipe non-MDM atau pengaju Admin Modul
        $adminIds = User::role('admin_modul')->pluck('id')->all();
        if (!empty($adminIds)) {
            PerencanaanKegiatan::whereIn('pengaju_user_id', $adminIds)->delete();
            PersetujuanPerencanaan::whereIn('pejabat_user_id', $adminIds)->delete();
            Publikasi::whereIn('pengaju_user_id', $adminIds)->delete();
            Masukan::whereIn('pemberi_arahan_user_id', $adminIds)->update([
                'arahan_pimpinan' => null,
                'pemberi_arahan_user_id' => null,
            ]);
        }

        $legacyTopics = [
            'Konsultasi PPDB',
            'Tanya Jadwal Pembagian Rapor',
            'Keluhan AC Lab Komputer SMP',
            'Tanya Jadwal Pembagian Rapor SMP',
            'Koordinasi Liputan Pentas Seni SMA',
            'Informasi Seragam Olahraga SMP',
            'Prospek PPDB: Nadia Putri (Via Live Chat)',
        ];
        Interaksi::whereIn('topik_interaksi', $legacyTopics)->delete();
        PerencanaanKegiatan::whereIn('nama_kegiatan', [
            'Family Gathering SMP Putra Harapan',
            'Pentas Seni & Kreativitas SMA',
            'Lomba Kebersihan Kelas SMP',
        ])->delete();
        Publikasi::whereIn('judul_publikasi', [
            'Informasi Daftar Ulang Siswa SMP',
            'Siswa SMA Raih Juara Olimpiade Sains',
            'Pembukaan PPDB Yayasan Putra Harapan 2027',
        ])->delete();

        $unitSampleId = $humas1?->unit_id ?? 4;
        $kepsekUnit   = $kepseks->firstWhere('unit_id', $unitSampleId);

        // Ambil data asli Karyawan/Guru, Orang Tua, dan Siswa dari Master Data Management (MDM)
        $guruPic  = ['id' => 17, 'nama' => 'Brenda Schinner'];
        $guruPic2 = ['id' => 14, 'nama' => 'Mr. Braxton Brakus Jr.'];
        $ot1 = ['id' => 20, 'nama' => 'Mr. Sheldon Kling DDS & Alta Schuppe', 'telepon' => '085127043998'];
        $ot2 = ['id' => 18, 'nama' => 'Abel Upton & Joanie Ebert', 'telepon' => '080084284345'];
        $ot3 = ['id' => 23, 'nama' => "Mr. Robb Fay & Dulce O'Keefe", 'telepon' => '081454412941'];
        $siswa1 = ['id' => 60, 'nama' => 'Dr. Daija Wiegand', 'unit_id' => $unitSampleId];

        try {
            $mdm = app(MasterDataService::class);
            if ($mdm->isAvailable()) {
                $karyawan = collect($mdm->getKaryawanAktif());
                $guruUnit = $karyawan->where('unit_id', $unitSampleId)->firstWhere('role', 'guru')
                    ?? $karyawan->firstWhere('role', 'guru')
                    ?? $karyawan->first();
                $guruUnit2 = $karyawan->where('role', 'guru')->where('id', '!=', $guruUnit['id'] ?? 0)->first()
                    ?? $guruUnit;

                if ($guruUnit) {
                    $guruPic = ['id' => $guruUnit['id'], 'nama' => $guruUnit['nama']];
                }
                if ($guruUnit2) {
                    $guruPic2 = ['id' => $guruUnit2['id'], 'nama' => $guruUnit2['nama']];
                }

                $stakeholders = collect($mdm->getStakeholders());
                $orangTuaList = $stakeholders->where('tipe', 'orang_tua')->values();
                $siswaList    = $stakeholders->where('tipe', 'siswa')->values();

                if ($orangTuaList->count() >= 1) {
                    $s = $orangTuaList->first(fn ($i) => in_array($unitSampleId, $i['unit_ids'] ?? [])) ?? $orangTuaList->get(0);
                    $ot1 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? '081200000001'];
                }
                if ($orangTuaList->count() >= 2) {
                    $s = $orangTuaList->where('id', '!=', $ot1['id'])->first() ?? $orangTuaList->get(1);
                    $ot2 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? '081200000002'];
                }
                if ($orangTuaList->count() >= 3) {
                    $s = $orangTuaList->whereNotIn('id', [$ot1['id'], $ot2['id']])->first() ?? $orangTuaList->get(2);
                    $ot3 = ['id' => $s['id'], 'nama' => $s['nama'], 'telepon' => $s['telepon'] ?? '081200000003'];
                }
                if ($siswaList->isNotEmpty()) {
                    $sw = $siswaList->firstWhere('unit_id', $unitSampleId) ?? $siswaList->first();
                    $siswa1 = ['id' => $sw['id'], 'nama' => $sw['nama'], 'unit_id' => $sw['unit_id'] ?? $unitSampleId];
                }
            }
        } catch (\Throwable) {
            // Fallback tetap menggunakan nama asli MDM
        }

        $pic1UserId = $guruPic['id'] ? User::where('mdm_karyawan_id', $guruPic['id'])->value('id') : null;
        $pic2UserId = $guruPic2['id'] ? User::where('mdm_karyawan_id', $guruPic2['id'])->value('id') : null;
        $creatorId  = ($humas1 ?? $humasY)->id;
        $yayasanId  = ($humasY ?? $humas1)->id;

        // 1. Interaksi, Masukan & Tindak Lanjut Kontekstual (100% MDM)
        $int1 = Interaksi::updateOrCreate(
            ['topik_interaksi' => 'Keluhan AC Lab Komputer Tidak Dingin'],
            [
                'master_stakeholder_id' => $ot1['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => $unitSampleId,
                'tanggal_interaksi'     => now()->subDays(2),
                'jenis_interaksi'       => 'Tatap Muka',
                'deskripsi'             => "Wali murid ({$ot1['nama']}) menyampaikan ruangan lab komputer terasa panas saat praktik siang hari.",
                'sumber_interaksi'      => 'Tatap Muka',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $mas1 = Masukan::updateOrCreate(
            ['interaksi_id' => $int1->id],
            [
                'jenis_masukan'   => 'Keluhan',
                'judul_masukan'   => 'AC Lab Komputer Ruang 2 Kurang Dingin',
                'isi_masukan'     => 'Mohon dilakukan pengecekan, pembersihan filter, dan pengisian freon AC di Lab Komputer agar siswa nyaman belajar.',
                'sumber_masukan'  => 'Tatap Muka',
                'nama_pengirim'   => $ot1['nama'],
                'kontak_pengirim' => $ot1['telepon'],
                'prioritas'       => 'mendesak',
                'status_masukan'  => 'baru',
            ]
        );
        $mas1->created_at = now()->subHours(30);
        $mas1->save();

        // Kasus 2: Pertanyaan PPDB -> Dijadwalkan Observasi & Selesai (unit sesuai kepsek yg ada atau unitSample)
        $unitUntukKepsek = $kepseks->first()?->unit_id ?? $unitSampleId;
        $kepsekSesuai    = $kepseks->firstWhere('unit_id', $unitUntukKepsek);

        $intPpdbDone = Interaksi::updateOrCreate(
            ['topik_interaksi' => 'Pertanyaan Syarat & Jadwal Observasi PPDB'],
            [
                'master_stakeholder_id' => $siswa1['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => $unitUntukKepsek,
                'tanggal_interaksi'     => now()->subDays(3),
                'jenis_interaksi'       => 'Konsultasi PPDB',
                'deskripsi'             => "Konsultasi jadwal observasi calon siswa dan verifikasi berkas untuk {$ot2['nama']}.",
                'sumber_interaksi'      => 'WhatsApp',
                'status'                => 'selesai',
            ]
        );

        $masPpdbDone = Masukan::updateOrCreate(
            ['interaksi_id' => $intPpdbDone->id],
            [
                'jenis_masukan'          => 'Pertanyaan',
                'judul_masukan'          => 'Permintaan Jadwal Observasi Calon Siswa Baru',
                'isi_masukan'            => 'Apakah observasi calon siswa dapat dijadwalkan hari Sabtu pukul 09.00 WIB beserta tur fasilitas sekolah?',
                'sumber_masukan'         => 'WhatsApp',
                'nama_pengirim'          => $ot2['nama'],
                'kontak_pengirim'        => $ot2['telepon'],
                'prioritas'              => 'normal',
                'status_masukan'         => 'selesai',
                'arahan_pimpinan'        => $kepsekSesuai ? 'Silakan jadwalkan sesi observasi gelombang 1 dan siapkan pemandu tur fasilitas sekolah.' : null,
                'pemberi_arahan_user_id' => $kepsekSesuai?->id,
            ]
        );

        if ($masPpdbDone->tindakLanjut()->count() === 0) {
            TindakLanjut::create([
                'masukan_id'              => $masPpdbDone->id,
                'master_user_id'          => $creatorId,
                'tanggal_tindak_lanjut'   => now()->subDays(2),
                'deskripsi_tindak_lanjut' => "Menghubungi {$ot2['nama']} untuk konfirmasi jadwal observasi hari Sabtu pukul 09.00 WIB dan mengirimkan daftar berkas.",
                'hasil_tindak_lanjut'     => 'Wali murid mengonfirmasi kehadiran dan telah menerima kartu peserta observasi.',
                'status'                  => 'selesai',
            ]);
        }

        // Kasus 3: Tiket Wali Murid -> Diproses
        $int2 = Interaksi::updateOrCreate(
            ['topik_interaksi' => 'Tanya Jadwal Pembagian Rapor Semester Ganjil'],
            [
                'master_stakeholder_id' => $ot3['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => $unitUntukKepsek,
                'tanggal_interaksi'     => now()->subDay(),
                'jenis_interaksi'       => 'Tiket Wali Murid',
                'deskripsi'             => "Tiket pertanyaan dari {$ot3['nama']} diteruskan otomatis dari Modul Wali Murid.",
                'sumber_interaksi'      => 'Modul Wali Murid',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $mas2 = Masukan::updateOrCreate(
            ['tiket_wali_murid_id' => 'TKT-WM-DEMO-01'],
            [
                'interaksi_id'           => $int2->id,
                'jenis_masukan'          => 'Pertanyaan',
                'judul_masukan'          => 'Jadwal Pembagian Rapor Semester Ganjil',
                'isi_masukan'            => 'Apakah pembagian rapor dilaksanakan hari Sabtu minggu depan dan apakah orang tua wajib hadir langsung?',
                'sumber_masukan'         => 'Modul Wali Murid',
                'nama_pengirim'          => $ot3['nama'],
                'kontak_pengirim'        => $ot3['telepon'],
                'prioritas'              => 'normal',
                'status_masukan'         => 'diproses',
                'arahan_pimpinan'        => $kepsekSesuai ? 'Segera kirimkan edaran resmi jadwal rapor beserta pembagian sesi kehadiran orang tua melalui Modul Wali Murid.' : null,
                'pemberi_arahan_user_id' => $kepsekSesuai?->id,
            ]
        );

        if ($mas2->tindakLanjut()->count() === 0) {
            TindakLanjut::create([
                'masukan_id'              => $mas2->id,
                'master_user_id'          => $creatorId,
                'tanggal_tindak_lanjut'   => now(),
                'deskripsi_tindak_lanjut' => 'Menyiapkan surat edaran jadwal pembagian rapor dan mengunggah pengumuman ke portal wali murid.',
                'hasil_tindak_lanjut'     => 'Draf surat edaran sedang ditinjau oleh Tata Usaha.',
                'status'                  => 'proses',
            ]);
        }

        // Kasus 4: Interaksi tercatat biasa
        Interaksi::updateOrCreate(
            ['topik_interaksi' => 'Koordinasi Liputan Pentas Seni & Prestasi Siswa'],
            [
                'master_stakeholder_id' => $siswa1['id'],
                'master_user_id'        => ($humas2 ?? $humas1)->id,
                'unit_id'               => $humas2?->unit_id ?? $unitSampleId,
                'tanggal_interaksi'     => now(),
                'jenis_interaksi'       => 'Koordinasi',
                'deskripsi'             => "Koordinasi peliputan prestasi siswa ({$siswa1['nama']}) bersama media partner MDM.",
                'sumber_interaksi'      => 'WhatsApp',
                'status'                => 'tercatat',
            ]
        );

        // 2. Perencanaan Kegiatan Tahun Lalu (2025) & Tahun Berjalan (2026) — PIC Guru dari MDM & Pejabat Asli
        $kegTahunLalu1 = PerencanaanKegiatan::updateOrCreate(
            ['nama_kegiatan' => 'Open House & Tryout Akbar 2025'],
            [
                'tujuan'                       => 'Menarik minat calon siswa baru melalui lomba akademik dan tur fasilitas sekolah.',
                'lingkup'                      => 'unit',
                'tahun_perencanaan'            => 2025,
                'unit_pengaju_id'              => $unitSampleId,
                'unit_terlibat_ids'            => [$unitSampleId],
                'tanggal_mulai'                => '2025-11-15',
                'tanggal_selesai'              => '2025-11-15',
                'pic_name'                     => $guruPic['nama'],
                'pic_user_id'                  => $pic1UserId,
                'anggaran'                     => 8500000,
                'deskripsi'                    => 'Kegiatan tahun ajaran sebelumnya yang diikuti 180 calon peserta didik.',
                'pengaju_user_id'              => $creatorId,
                'status'                       => 'selesai',
                'catatan_evaluasi'             => 'Antusiasme peserta sangat tinggi (180 siswa hadir), 45% langsung mengambil formulir PPDB.',
                'keputusan_evaluasi'           => 'dilanjutkan_dengan_perbaikan',
                'rekomendasi_tahun_berikutnya' => 'Perlu penambahan meja registrasi ulang dan sistem antrean digital agar tidak terjadi penumpukan di lobi.',
            ]
        );

        PerencanaanKegiatan::updateOrCreate(
            ['nama_kegiatan' => 'Pameran Pendidikan Yayasan Putra Harapan 2025'],
            [
                'tujuan'                       => 'Menampilkan hasil karya siswa lintas jenjang PG-SMA kepada masyarakat luas.',
                'lingkup'                      => 'yayasan',
                'tahun_perencanaan'            => 2025,
                'unit_pengaju_id'              => null,
                'unit_terlibat_ids'            => [1, 3, $unitSampleId],
                'tanggal_mulai'                => '2025-10-20',
                'tanggal_selesai'              => '2025-10-21',
                'pic_name'                     => ($humasY ?? $humas1)->name,
                'pic_user_id'                  => $yayasanId,
                'anggaran'                     => 22000000,
                'deskripsi'                    => 'Pameran tahunan yayasan di aula utama.',
                'pengaju_user_id'              => $yayasanId,
                'status'                       => 'selesai',
                'catatan_evaluasi'             => 'Berjalan lancar dan diliput oleh 2 media lokal.',
                'keputusan_evaluasi'           => 'dilanjutkan_tahun_berikutnya',
                'rekomendasi_tahun_berikutnya' => 'Pertahankan format pameran 2 hari dan tambahkan sesi talkshow parenting.',
            ]
        );

        // Kegiatan Lintas Unit 2026 melibatkan unit kepsek riil (misal Playgroup ID 1 & SD ID 3) agar persetujuan tepat kepada Na Jaemin & Lee Jeno
        $unitTerlibat2026 = $kepseks->pluck('unit_id')->filter()->unique()->values()->all();
        if (empty($unitTerlibat2026)) {
            $unitTerlibat2026 = [$unitSampleId];
        }

        $keg1 = PerencanaanKegiatan::updateOrCreate(
            ['nama_kegiatan' => 'Open House & Tryout Akbar 2026'],
            [
                'tujuan'                => 'Meningkatkan konversi PPDB 2026/2027 dengan mengadopsi rekomendasi perbaikan Open House 2025.',
                'lingkup'               => count($unitTerlibat2026) > 1 ? 'lintas_unit' : 'unit',
                'tahun_perencanaan'     => 2026,
                'referensi_kegiatan_id' => $kegTahunLalu1->id,
                'unit_pengaju_id'       => count($unitTerlibat2026) > 1 ? null : $unitSampleId,
                'unit_terlibat_ids'     => $unitTerlibat2026,
                'tanggal_mulai'         => now()->addDays(5)->toDateString(),
                'tanggal_selesai'       => now()->addDays(5)->toDateString(),
                'pic_name'              => $guruPic['nama'],
                'pic_user_id'           => $pic1UserId,
                'anggaran'              => 9500000,
                'deskripsi'             => 'Menggunakan registrasi QR Code sesuai rekomendasi evaluasi tahun 2025.',
                'pengaju_user_id'       => count($unitTerlibat2026) > 1 ? $yayasanId : $creatorId,
                'status'                => 'menunggu_persetujuan',
            ]
        );

        // Bersihkan persetujuan lama & isi ulang HANYA dengan Kepala Sekolah unit terkait yang sebenarnya
        $keg1->persetujuan()->delete();
        foreach ($kepseks->whereIn('unit_id', $unitTerlibat2026) as $ks) {
            PersetujuanPerencanaan::create([
                'perencanaan_id'     => $keg1->id,
                'pejabat_user_id'    => $ks->id,
                'peran_pejabat'      => 'kepala_sekolah',
                'unit_id'            => $ks->unit_id,
                'status_persetujuan' => 'menunggu',
            ]);
        }

        $keg2 = PerencanaanKegiatan::updateOrCreate(
            ['nama_kegiatan' => 'Pameran Pendidikan Yayasan 2026'],
            [
                'tujuan'            => 'Memperkenalkan program unggulan seluruh unit yayasan kepada masyarakat.',
                'lingkup'           => 'yayasan',
                'tahun_perencanaan' => 2026,
                'unit_pengaju_id'   => null,
                'unit_terlibat_ids' => [1, 3, $unitSampleId],
                'tanggal_mulai'     => now()->addDays(10)->toDateString(),
                'tanggal_selesai'   => now()->addDays(11)->toDateString(),
                'pic_name'          => $guruPic2['nama'],
                'pic_user_id'       => $pic2UserId,
                'anggaran'          => 25000000,
                'pengaju_user_id'   => $yayasanId,
                'status'            => 'disetujui',
            ]
        );

        // Checklist Aktivitas Kegiatan (Persiapan, Pelaksanaan, Pasca Kegiatan)
        $checklistData = [
            [$kegTahunLalu1, [
                ['judul_tugas' => 'Pembuatan poster & undangan digital PPDB', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Penataan booth konsultasi & registrasi ulang', 'tahap' => 'pelaksanaan', 'is_selesai' => true],
                ['judul_tugas' => 'Rekap daftar hadir calon siswa & dokumentasi', 'tahap' => 'pasca_kegiatan', 'is_selesai' => true],
            ]],
            [$keg1, [
                ['judul_tugas' => 'Siapkan sistem registrasi QR Code sesuai rekomendasi 2025', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Koordinasi konsumsi, aula, dan meja pendaftaran', 'tahap' => 'persiapan', 'is_selesai' => false],
                ['judul_tugas' => 'Pelaksanaan tur fasilitas & sesi tanya jawab wali murid', 'tahap' => 'pelaksanaan', 'is_selesai' => false],
            ]],
            [$keg2, [
                ['judul_tugas' => 'Finalisasi denah stan tiap unit sekolah (PG–SMA)', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Publikasi jadwal pameran ke portal publik & media partner', 'tahap' => 'persiapan', 'is_selesai' => true],
                ['judul_tugas' => 'Pelaksanaan pameran & sesi talkshow parenting', 'tahap' => 'pelaksanaan', 'is_selesai' => false],
                ['judul_tugas' => 'Rekap feedback pengunjung & unggah laporan evaluasi', 'tahap' => 'pasca_kegiatan', 'is_selesai' => false],
            ]],
        ];

        foreach ($checklistData as [$kegModel, $items]) {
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

        // 3. Publikasi
        $pubWaiting = Publikasi::updateOrCreate(
            ['judul_publikasi' => 'Informasi Daftar Ulang & Pembagian Rapor'],
            [
                'slug'             => 'informasi-daftar-ulang-pembagian-rapor',
                'isi_publikasi'    => 'Jadwal lengkap pembagian rapor semester ganjil dan daftar ulang siswa.',
                'jenis_publikasi'  => 'Pengumuman',
                'unit_pengaju_id'  => $unitUntukKepsek,
                'cakupan_unit_id'  => $unitUntukKepsek,
                'pengaju_user_id'  => $creatorId,
                'status_publikasi' => 'menunggu_persetujuan',
                'auto_publish'     => true,
                'kanal_tayang'     => ['Website Yayasan', 'Modul Wali Murid'],
            ]
        );
        $pubWaiting->persetujuan()->delete();
        $approverUnitIdsPub = app(MasterDataService::class)->getApproverUnitIdsFor($unitUntukKepsek);
        foreach ($kepseks->whereIn('unit_id', $approverUnitIdsPub) as $ksPub) {
            PersetujuanPublikasi::create([
                'publikasi_id'                => $pubWaiting->id,
                'pemberi_persetujuan_user_id' => $ksPub->id,
                'status_persetujuan'          => 'menunggu',
            ]);
        }

        Publikasi::updateOrCreate(
            ['judul_publikasi' => 'Siswa Raih Juara Olimpiade Sains Provinsi'],
            [
                'slug'               => 'siswa-raih-juara-olimpiade-sains-provinsi',
                'isi_publikasi'      => "Selamat kepada {$siswa1['nama']} atas prestasi meraih medali emas tingkat provinsi.",
                'jenis_publikasi'    => 'Prestasi',
                'unit_pengaju_id'    => $humas2?->unit_id ?? $unitSampleId,
                'cakupan_unit_id'    => $humas2?->unit_id ?? $unitSampleId,
                'pengaju_user_id'    => ($humas2 ?? $humas1)->id,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subDays(1),
                'kanal_tayang'       => ['Website Yayasan', 'Instagram'],
                'tautan_dokumentasi' => 'https://putraharapan.my.id/berita/olimpiade-sains',
            ]
        );

        Publikasi::updateOrCreate(
            ['judul_publikasi' => 'Penerimaan Peserta Didik Baru Yayasan Putra Harapan 2026/2027'],
            [
                'slug'               => 'ppdb-yayasan-putra-harapan-2026-2027',
                'isi_publikasi'      => 'Pendaftaran gelombang pertama jenjang Playgroup, TK, SD, SMP, SMA, dan Boarding School resmi dibuka. Hubungi layanan Humas atau ajukan pertanyaan melalui portal publik.',
                'jenis_publikasi'    => 'Informasi',
                'unit_pengaju_id'    => null,
                'cakupan_unit_id'    => null,
                'pengaju_user_id'    => $yayasanId,
                'status_publikasi'   => 'dipublikasikan',
                'auto_publish'       => true,
                'published_at'       => now()->subHours(6),
                'kanal_tayang'       => ['Website Yayasan', 'Instagram', 'YouTube'],
            ]
        );

        // 4. Survei & Respon (Responden dari Orang Tua MDM)
        $survei1 = Survei::updateOrCreate(
            ['judul' => 'Survei Kepuasan Layanan Informasi & PPDB'],
            [
                'unit_id'         => $unitSampleId,
                'pembuat_user_id' => $creatorId,
                'deskripsi'       => 'Mengukur kecepatan dan kejelasan informasi sekolah kepada orang tua & calon wali murid.',
                'pertanyaan'      => [
                    ['id' => 'q1', 'teks' => 'Kecepatan respon Humas unit', 'tipe' => 'rating'],
                    ['id' => 'q2', 'teks' => 'Kejelasan informasi kegiatan & PPDB', 'tipe' => 'rating'],
                    ['id' => 'q3', 'teks' => 'Saran perbaikan layanan', 'tipe' => 'teks'],
                ],
                'status'          => 'aktif',
                'tanggal_mulai'   => now()->startOfMonth()->toDateString(),
                'tanggal_selesai' => now()->endOfMonth()->toDateString(),
            ]
        );
        SurveiRespon::where('survei_id', $survei1->id)->delete();
        SurveiRespon::create([
            'survei_id'             => $survei1->id,
            'master_stakeholder_id' => $ot1['id'],
            'nama_responden'        => $ot1['nama'],
            'jawaban'               => ['q1' => 5, 'q2' => 4, 'q3' => 'Respon Live Chat sudah sangat cepat.'],
            'rata_rata_skor'        => 4.5,
        ]);
        SurveiRespon::create([
            'survei_id'             => $survei1->id,
            'master_stakeholder_id' => $ot2['id'],
            'nama_responden'        => $ot2['nama'],
            'jawaban'               => ['q1' => 4, 'q2' => 5, 'q3' => 'Informasi jadwal observasi jelas.'],
            'rata_rata_skor'        => 4.5,
        ]);

        // 5. Live Chat Tertaut ke Stakeholder MDM & Prospek PPDB
        $chat1 = ChatSession::updateOrCreate(
            ['kode_sesi' => 'CHAT-DEMO-001'],
            [
                'unit_id'               => $unitSampleId,
                'master_stakeholder_id' => $ot1['id'],
                'nama_pengirim'         => $ot1['nama'],
                'tipe_pengirim'         => 'orang_tua',
                'kontak_pengirim'       => $ot1['telepon'],
                'topik'                 => 'Informasi Seragam Olahraga & Jadwal Rapor',
                'status'                => 'terbuka',
                'last_message_at'       => now(),
            ]
        );
        if ($chat1->messages()->count() === 0) {
            ChatMessage::create([
                'chat_session_id' => $chat1->id,
                'sender_type'     => 'stakeholder',
                'sender_name'     => $ot1['nama'],
                'pesan'           => 'Selamat pagi, apakah seragam olahraga ukuran L sudah tersedia di koperasi sekolah?',
                'is_read'         => false,
            ]);
            $chat1->syncToInteraksi();
        }

        // Chat PPDB tertaut langsung ke Prospek PPDB (dari Orang Tua MDM)
        $intProspekChat = Interaksi::updateOrCreate(
            ['topik_interaksi' => "Prospek PPDB: {$ot3['nama']} (Via Live Chat)"],
            [
                'master_stakeholder_id' => $ot3['id'],
                'master_user_id'        => $creatorId,
                'unit_id'               => $unitSampleId,
                'tanggal_interaksi'     => now()->subHours(4),
                'jenis_interaksi'       => 'Informasi PPDB',
                'deskripsi'             => "{$ot3['nama']} menanyakan biaya masuk dan jadwal Open House melalui Live Chat.",
                'sumber_interaksi'      => 'Live Chat',
                'status'                => 'perlu_tindak_lanjut',
            ]
        );

        $chatPpdb = ChatSession::updateOrCreate(
            ['kode_sesi' => 'CHAT-PPDB-MDM01'],
            [
                'interaksi_id'          => $intProspekChat->id,
                'unit_id'               => $unitSampleId,
                'master_stakeholder_id' => $ot3['id'],
                'nama_pengirim'         => $ot3['nama'],
                'tipe_pengirim'         => 'orang_tua',
                'kontak_pengirim'       => $ot3['telepon'],
                'topik'                 => 'Tanya Biaya Masuk & Jadwal Observasi PPDB',
                'assigned_user_id'      => $creatorId,
                'status'                => 'berlangsung',
                'last_message_at'       => now()->subHours(2),
            ]
        );
        if ($chatPpdb->messages()->count() === 0) {
            ChatMessage::create([
                'chat_session_id' => $chatPpdb->id,
                'sender_type'     => 'wali_murid',
                'sender_name'     => $ot3['nama'],
                'pesan'           => 'Halo admin Humas, saya ingin menanyakan biaya pendaftaran gelombang baru dan jadwal Open House.',
                'is_read'         => true,
            ]);
            ChatMessage::create([
                'chat_session_id' => $chatPpdb->id,
                'sender_type'     => 'humas',
                'sender_user_id'  => $creatorId,
                'sender_name'     => ($humas1 ?? $humasY)->name,
                'pesan'           => "Selamat siang {$ot3['nama']}, terima kasih sudah menghubungi kami. Rincian biaya dan jadwal Open House sudah kami kirimkan.",
                'is_read'         => true,
            ]);
        }

        ProspekPpdb::whereIn('nama_calon', ['Nadia Putri', 'Alya Zahra', 'Bagas Pratama', 'Rizky Ramadhan'])->delete();

        ProspekPpdb::updateOrCreate(
            ['nama_calon' => $ot3['nama'], 'unit_id' => $unitSampleId],
            [
                'pic_user_id'      => $creatorId,
                'chat_session_id'  => $chatPpdb->id,
                'interaksi_id'     => $intProspekChat->id,
                'asal_sekolah'     => 'SD Negeri Purwokerto',
                'kontak'           => $ot3['telepon'],
                'sumber'           => 'Live Chat',
                'tahap'            => 'konsultasi',
                'catatan'          => 'Tertarik ikut Open House & Tryout Akbar minggu depan.',
                'jadwal_follow_up' => now()->addDays(2)->setTime(10, 0),
                'status_follow_up' => 'terjadwal',
            ]
        );
        ProspekPpdb::updateOrCreate(
            ['nama_calon' => $siswa1['nama'], 'unit_id' => $unitUntukKepsek],
            [
                'pic_user_id'         => $creatorId,
                'interaksi_id'        => $intPpdbDone->id,
                'asal_sekolah'        => 'SMP Negeri Purwokerto',
                'kontak'              => $ot2['telepon'],
                'sumber'              => 'WhatsApp',
                'tahap'               => 'mendaftar',
                'catatan'             => 'Sudah menjadwalkan observasi dan melengkapi berkas.',
                'jadwal_follow_up'    => now()->subDays(1)->setTime(9, 0),
                'status_follow_up'    => 'terealisasi',
                'realisasi_follow_up' => 'Observasi akademik dan tur fasilitas selesai dilakukan bersama orang tua.',
                'tanggal_realisasi'   => now()->subDays(1)->setTime(11, 0),
            ]
        );

        // 5b. Penjadwalan & Realisasi Relasi Stakeholder (Donatur, Mitra/Media, Alumni)
        AgendaRelasi::updateOrCreate(
            ['judul_agenda' => 'Kunjungan Proposal Beasiswa Siswa Berprestasi'],
            [
                'unit_id'           => null,
                'pic_user_id'       => $yayasanId,
                'tipe_stakeholder'  => 'donatur',
                'nama_stakeholder'  => 'Yayasan Amal Sejahtera Nusantara',
                'kontak'            => '08112900455',
                'tujuan'            => 'Mempresentasikan program beasiswa semester genap untuk siswa berprestasi kurang mampu.',
                'tanggal_jadwal'    => now()->addDays(3)->setTime(13, 30),
                'lokasi_atau_kanal' => 'Kantor Yayasan Amal Sejahtera',
                'status'            => 'terjadwal',
            ]
        );

        $intRelasiMitra = Interaksi::updateOrCreate(
            ['topik_interaksi' => 'Penandatanganan Dukungan Beasiswa & Liputan Mitra Media'],
            [
                'master_user_id'    => $creatorId,
                'unit_id'           => $unitSampleId,
                'tanggal_interaksi' => now()->subDays(1),
                'jenis_interaksi'   => 'Relasi Donatur & Mitra',
                'deskripsi'         => 'Pertemuan realisasi sponsorship perlengkapan lab dan publikasi kegiatan sekolah.',
                'sumber_interaksi'  => 'Tatap Muka',
                'status'            => 'selesai',
            ]
        );

        AgendaRelasi::updateOrCreate(
            ['judul_agenda' => 'Realisasi Sponsorship & Beasiswa Pendidikan Unit'],
            [
                'unit_id'               => $unitSampleId,
                'pic_user_id'           => $creatorId,
                'interaksi_id'          => $intRelasiMitra->id,
                'tipe_stakeholder'      => 'donatur',
                'nama_stakeholder'      => 'Bapak Hendra Wijaya (Donatur Pendidikan)',
                'kontak'                => '081327881200',
                'tujuan'                => 'Serah terima komitmen bantuan beasiswa dan pengadaan buku perpustakaan.',
                'tanggal_jadwal'        => now()->subDays(1)->setTime(10, 0),
                'lokasi_atau_kanal'     => 'Ruang Kepala Sekolah',
                'status'                => 'terealisasi',
                'tanggal_realisasi'     => now()->subDays(1)->setTime(11, 15),
                'hasil_realisasi'       => 'Donatur menyepakati bantuan dana beasiswa semester berjalan dan 50 paket buku.',
                'nilai_dukungan'        => 15000000,
                'rencana_tindak_lanjut' => 'Kirimkan laporan penyaluran beasiswa dan dokumentasi kegiatan akhir semester.',
            ]
        );

        AgendaRelasi::updateOrCreate(
            ['judul_agenda' => 'Koordinasi Temu Alumni & Karier Siswa'],
            [
                'unit_id'           => $unitSampleId,
                'pic_user_id'       => $creatorId,
                'tipe_stakeholder'  => 'alumni',
                'nama_stakeholder'  => 'Ikatan Alumni Putra Harapan',
                'kontak'            => '085742118899',
                'tujuan'            => 'Menyusun jadwal sharing session alumni untuk siswa kelas akhir.',
                'tanggal_jadwal'    => now()->addDays(6)->setTime(15, 0),
                'lokasi_atau_kanal' => 'Zoom Meeting',
                'status'            => 'terjadwal',
            ]
        );

        // 6. FAQ Live Chat
        FaqHumas::updateOrCreate(
            ['pertanyaan' => 'Jam Layanan Humas Yayasan'],
            ['unit_id' => null, 'pembuat_user_id' => $yayasanId, 'kategori' => 'Umum', 'jawaban' => 'Layanan Humas buka Senin–Jumat pukul 07.30–15.30 WIB dan Sabtu pukul 08.00–12.00 WIB.']
        );
        FaqHumas::updateOrCreate(
            ['pertanyaan' => 'Syarat Pendaftaran PPDB'],
            ['unit_id' => $unitSampleId, 'pembuat_user_id' => $creatorId, 'kategori' => 'PPDB', 'jawaban' => 'Syarat PPDB: fotokopi KK, akta kelahiran, rapor terakhir, dan pas foto 3x4 (2 lembar).']
        );

        // 7. Notifikasi In-App
        foreach ($kepseks as $ks) {
            Notifikasi::where('user_id', $ks->id)->delete();
            Notifikasi::kirim($ks->id, 'Persetujuan Perencanaan Kegiatan', "Kegiatan '{$keg1->nama_kegiatan}' (PIC: {$guruPic['nama']}) menunggu persetujuan Anda.", 'persetujuan', "/perencanaan-kegiatan/{$keg1->id}");
        }
        if ($kepsekSesuai) {
            Notifikasi::kirim($kepsekSesuai->id, 'Persetujuan Publikasi Unit', "Publikasi 'Informasi Daftar Ulang & Pembagian Rapor' menunggu persetujuan Anda.", 'persetujuan', '/publikasi');
        }
        $humasUntukKepsekId = User::role('humas_unit')->where('unit_id', $unitUntukKepsek)->value('id') ?? $creatorId;
        Notifikasi::where('user_id', $humasUntukKepsekId)->delete();
        Notifikasi::kirim($humasUntukKepsekId, 'Tiket Wali Murid Baru', "Tiket dari {$ot3['nama']}: Jadwal Pembagian Rapor Semester Ganjil", 'masukan', "/masukan/{$mas2->id}");
        if ($kepsekSesuai) {
            Notifikasi::kirim($humasUntukKepsekId, 'Arahan Pimpinan Baru', "{$kepsekSesuai->name} memberi arahan pada tiket {$ot3['nama']}.", 'arahan', "/masukan/{$mas2->id}");
        }
        if ($humasUntukKepsekId !== $creatorId) {
            Notifikasi::where('user_id', $creatorId)->where('url', "/masukan/{$mas2->id}")->delete();
            Notifikasi::kirim($creatorId, 'Masukan Prioritas Mendesak', "Keluhan baru dari {$ot1['nama']}: {$mas1->judul_masukan}", 'masukan', "/masukan/{$mas1->id}");
        }

        $this->command->info("SampleDataSeeder selesai: PIC ({$guruPic['nama']}), Stakeholder MDM, dan Pejabat Persetujuan asli disinkronkan.");
    }
}
