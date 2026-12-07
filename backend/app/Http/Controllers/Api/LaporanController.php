<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\PerencanaanKegiatan;
use App\Models\Publikasi;
use App\Models\Survei;
use App\Models\SurveiRespon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    /**
     * Ringkasan angka real untuk halaman /laporan sesuai Data Scope pengguna.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $user = $request->user();
        $surveiIds = Survei::forUser($user)->pluck('id');
        $avgSurvei = SurveiRespon::whereIn('survei_id', $surveiIds)
            ->whereNotNull('rata_rata_skor')
            ->avg('rata_rata_skor');

        return response()->json([
            'status' => 'success',
            'data'   => [
                'interaksi'        => Interaksi::forUser($user)->count(),
                'masukan'          => Masukan::forUser($user)->count(),
                'kegiatan'         => PerencanaanKegiatan::forUser($user)->count(),
                'publikasi'        => Publikasi::forUser($user)->count(),
                'survei'           => $surveiIds->count(),
                'survei_respon'    => SurveiRespon::whereIn('survei_id', $surveiIds)->count(),
                'rata_rata_survei' => $avgSurvei !== null ? round((float) $avgSurvei, 2) : null,
            ],
        ]);
    }

    /**
     * Ekspor laporan CSV (kompatibel Excel) sesuai Data Scope & kategori.
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $user     = $request->user();
        $kategori = $request->query('kategori', 'interaksi');

        $allowed = ['interaksi', 'masukan', 'kegiatan', 'publikasi', 'survei'];
        if (!in_array($kategori, $allowed, true)) {
            return response()->json(['message' => 'Kategori laporan tidak valid.'], 422);
        }

        $filename = "laporan-{$kategori}-" . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($user, $kategori) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel membaca karakter Indonesia dengan benar
            fwrite($out, "\xEF\xBB\xBF");

            if ($kategori === 'interaksi') {
                fputcsv($out, ['ID', 'Unit ID', 'Tanggal', 'Jenis', 'Bidang Humas', 'Topik', 'Sumber', 'Deskripsi']);
                Interaksi::forUser($user)->latest('tanggal_interaksi')->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->id, $r->unit_id ?? 'Yayasan', $r->tanggal_interaksi,
                            $r->jenis_interaksi, $r->bidang_humas ?? '-', $r->topik_interaksi, $r->sumber_interaksi, $r->deskripsi,
                        ]);
                    }
                });
            } elseif ($kategori === 'masukan') {
                fputcsv($out, ['ID', 'Tiket Wali Murid', 'Jenis', 'Judul', 'Sumber', 'Prioritas', 'Status', 'Arahan Pimpinan']);
                Masukan::forUser($user)->latest()->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->id, $r->tiket_wali_murid_id ?? '-', $r->jenis_masukan,
                            $r->judul_masukan, $r->sumber_masukan, $r->prioritas, $r->status_masukan, $r->arahan_pimpinan,
                        ]);
                    }
                });
            } elseif ($kategori === 'kegiatan') {
                fputcsv($out, ['ID', 'Nama Kegiatan', 'Bidang Humas', 'Lingkup', 'Tanggal Mulai', 'Tanggal Selesai', 'Lokasi', 'PIC', 'PJ Dokumentasi', 'Jumlah Peserta', 'Anggaran', 'Tautan Dokumentasi', 'Checklist Selesai', 'Total Checklist', 'Progres (%)', 'Status']);
                PerencanaanKegiatan::forUser($user)
                    ->withCount([
                        'checklist as checklist_total',
                        'checklist as checklist_selesai' => fn ($q) => $q->where('is_selesai', true),
                    ])
                    ->latest()
                    ->chunk(200, function ($rows) use ($out) {
                        foreach ($rows as $r) {
                            fputcsv($out, [
                                $r->id, $r->nama_kegiatan, $r->bidang_humas ?? '-', $r->lingkup, $r->tanggal_mulai,
                                $r->tanggal_selesai, $r->lokasi_kegiatan ?? '-', $r->pic_name, $r->penanggung_jawab_dokumentasi ?? '-',
                                $r->jumlah_peserta ?? '-', $r->anggaran, $r->tautan_dokumentasi ?? '-',
                                $r->checklist_selesai, $r->checklist_total, $r->progres_persen, $r->status,
                            ]);
                        }
                    });
            } elseif ($kategori === 'publikasi') {
                fputcsv($out, ['ID', 'Judul', 'Jenis', 'Unit Pengaju', 'Cakupan Unit', 'Status']);
                Publikasi::forUser($user)->latest()->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->id, $r->judul_publikasi, $r->jenis_publikasi,
                            $r->unit_pengaju_id ?? 'Yayasan', $r->cakupan_unit_id ?? 'Yayasan', $r->status_publikasi,
                        ]);
                    }
                });
            } elseif ($kategori === 'survei') {
                fputcsv($out, ['ID', 'Judul Survei', 'Unit ID', 'Status', 'Jumlah Respon', 'Rata-Rata Skor', 'Tanggal Mulai', 'Tanggal Selesai']);
                Survei::forUser($user)->withCount('respon')->withAvg('respon', 'rata_rata_skor')->latest()->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, [
                            $r->id, $r->judul, $r->unit_id ?? 'Yayasan', $r->status,
                            $r->respon_count, $r->respon_avg_rata_rata_skor !== null ? round((float) $r->respon_avg_rata_rata_skor, 2) : '-',
                            $r->tanggal_mulai, $r->tanggal_selesai,
                        ]);
                    }
                });
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
