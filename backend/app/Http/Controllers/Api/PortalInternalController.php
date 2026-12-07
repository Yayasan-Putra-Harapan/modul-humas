<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalInternalController extends Controller
{
    /**
     * Mengambil daftar laporan internal yang dibuat oleh guru/staf ini sendiri
     * serta daftar kegiatan di mana pengguna ditunjuk sebagai PIC.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $user = $request->user();

        $laporanSaya = Masukan::whereHas('interaksi', function ($q) use ($user) {
                $q->where('master_user_id', $user->id);
            })
            ->with([
                'interaksi:id,unit_id,tanggal_interaksi,sumber_interaksi',
                'pemberiArahan:id,name',
                'tindakLanjut',
            ])
            ->latest()
            ->get();

        $tugasPic = PerencanaanKegiatan::where('pic_user_id', $user->id)
            ->whereIn('status', ['menunggu_persetujuan', 'disetujui', 'berjalan', 'selesai'])
            ->with([
                'pengaju:id,name',
                'checklist.diselesaikanOleh:id,name',
            ])
            ->withCount([
                'checklist as checklist_total',
                'checklist as checklist_selesai' => fn ($q) => $q->where('is_selesai', true),
            ])
            ->orderBy('tanggal_mulai')
            ->get([
                'id',
                'nama_kegiatan',
                'tujuan',
                'deskripsi',
                'lingkup',
                'bidang_humas',
                'tahun_perencanaan',
                'unit_pengaju_id',
                'pengaju_user_id',
                'tanggal_mulai',
                'tanggal_selesai',
                'anggaran',
                'lokasi_kegiatan',
                'jumlah_peserta',
                'tautan_dokumentasi',
                'catatan_dokumentasi',
                'penanggung_jawab_dokumentasi',
                'status',
                'catatan_evaluasi',
                'keputusan_evaluasi',
                'rekomendasi_tahun_berikutnya',
            ]);

        return response()->json([
            'status' => 'success',
            'data'   => [
                'laporan_saya' => $laporanSaya,
                'tugas_pic'    => $tugasPic,
            ],
        ]);
    }

    /**
     * Guru / Wali Kelas / Staf mengirimkan laporan/masukan internal langsung ke Humas.
     * Otomatis tercatat sebagai Interaksi + Masukan pada unit pengguna dan memberi notifikasi ke Humas.
     */
    public function lapor(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'jenis_masukan' => 'required|string|max:50',
            'judul_masukan' => 'required|string|max:255',
            'isi_masukan'   => 'required|string',
            'prioritas'     => 'nullable|in:rendah,normal,tinggi,mendesak',
        ]);

        $masukan = DB::transaction(function () use ($user, $validated) {
            $interaksi = Interaksi::create([
                'master_user_id'    => $user->id,
                'unit_id'           => $user->unit_id,
                'tanggal_interaksi' => now(),
                'jenis_interaksi'   => 'Laporan Internal',
                'topik_interaksi'   => $validated['judul_masukan'],
                'deskripsi'         => $validated['isi_masukan'],
                'sumber_interaksi'  => 'Internal Sekolah / Guru',
                'status'            => 'perlu_tindak_lanjut',
            ]);

            return Masukan::create([
                'interaksi_id'   => $interaksi->id,
                'jenis_masukan'  => $validated['jenis_masukan'],
                'judul_masukan'  => $validated['judul_masukan'],
                'isi_masukan'    => $validated['isi_masukan'],
                'sumber_masukan' => 'Internal Sekolah / Guru',
                'nama_pengirim'  => $user->name,
                'prioritas'      => $validated['prioritas'] ?? 'normal',
                'status_masukan' => 'baru',
            ]);
        });

        if ($user->unit_id) {
            Notifikasi::kirimUntukRole(
                'humas_unit',
                $user->unit_id,
                'Laporan Internal Baru',
                "{$user->name} melaporkan: {$validated['judul_masukan']}",
                'masukan',
                "/masukan/{$masukan->id}"
            );
        } else {
            Notifikasi::kirimUntukRole(
                'humas_yayasan',
                null,
                'Laporan Internal Baru',
                "{$user->name} melaporkan: {$validated['judul_masukan']}",
                'masukan',
                "/masukan/{$masukan->id}"
            );
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Laporan internal berhasil dikirim dan tercatat ke Humas.',
            'data'    => $masukan->load('interaksi'),
        ], 201);
    }

    /**
     * PIC Kegiatan mengisi laporan realisasi/evaluasi untuk kegiatan yang dipimpinnya.
     */
    public function evaluasiPic(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if ($perencanaan->pic_user_id !== $user->id) {
            return response()->json([
                'message' => 'Anda bukan PIC yang ditunjuk untuk kegiatan ini.',
            ], 403);
        }

        if (!in_array($perencanaan->status, ['disetujui', 'berjalan'], true)) {
            return response()->json([
                'message' => 'Evaluasi hanya dapat diisi untuk kegiatan yang sudah disetujui.',
            ], 422);
        }

        $validated = $request->validate([
            'catatan_evaluasi'             => 'required|string',
            'keputusan_evaluasi'           => 'nullable|string|in:dilanjutkan_tahun_berikutnya,dilanjutkan_dengan_perbaikan,tidak_dilanjutkan',
            'rekomendasi_tahun_berikutnya' => 'nullable|string',
            'jumlah_peserta'               => 'nullable|integer|min:0',
            'tautan_dokumentasi'           => 'nullable|string|max:500',
            'catatan_dokumentasi'          => 'nullable|string',
            'penanggung_jawab_dokumentasi' => 'nullable|string|max:255',
        ]);

        $perencanaan->update([
            'catatan_evaluasi'             => $validated['catatan_evaluasi'],
            'keputusan_evaluasi'           => $validated['keputusan_evaluasi'] ?? 'dilanjutkan_tahun_berikutnya',
            'rekomendasi_tahun_berikutnya' => $validated['rekomendasi_tahun_berikutnya'] ?? null,
            'jumlah_peserta'               => array_key_exists('jumlah_peserta', $validated) ? $validated['jumlah_peserta'] : $perencanaan->jumlah_peserta,
            'tautan_dokumentasi'           => array_key_exists('tautan_dokumentasi', $validated) ? $validated['tautan_dokumentasi'] : $perencanaan->tautan_dokumentasi,
            'catatan_dokumentasi'          => array_key_exists('catatan_dokumentasi', $validated) ? $validated['catatan_dokumentasi'] : $perencanaan->catatan_dokumentasi,
            'penanggung_jawab_dokumentasi' => array_key_exists('penanggung_jawab_dokumentasi', $validated) ? $validated['penanggung_jawab_dokumentasi'] : $perencanaan->penanggung_jawab_dokumentasi,
            'status'                       => 'selesai',
        ]);

        if ($perencanaan->pengaju_user_id) {
            Notifikasi::kirim(
                $perencanaan->pengaju_user_id,
                'Laporan Realisasi PIC',
                "{$user->name} telah menyelesaikan evaluasi kegiatan '{$perencanaan->nama_kegiatan}'.",
                'info',
                "/perencanaan-kegiatan/{$perencanaan->id}"
            );
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Laporan realisasi PIC berhasil disimpan.',
            'data'    => $perencanaan,
        ]);
    }
}
