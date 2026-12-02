<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgendaRelasi;
use App\Models\PerencanaanKegiatan;
use App\Models\ProspekPpdb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgendaController extends Controller
{
    /**
     * Kalender Agenda Humas Lintas Unit sesuai Data Scope pengguna.
     * Mengembalikan jadwal kegiatan resmi (`data`) serta jadwal relasi stakeholder & follow-up PPDB (`relasi_jadwal`).
     */
    public function kalender(Request $request): JsonResponse
    {
        $user  = $request->user();
        $bulan = (int) $request->query('bulan', now()->month);
        $tahun = (int) $request->query('tahun', now()->year);

        $kegiatan = PerencanaanKegiatan::forUser($user)
            ->whereIn('status', ['disetujui', 'berjalan', 'menunggu_persetujuan', 'selesai'])
            ->whereYear('tanggal_mulai', $tahun)
            ->whereMonth('tanggal_mulai', $bulan)
            ->orderBy('tanggal_mulai')
            ->get([
                'id',
                'nama_kegiatan',
                'lingkup',
                'unit_pengaju_id',
                'unit_terlibat_ids',
                'tanggal_mulai',
                'tanggal_selesai',
                'pic_name',
                'status',
            ]);

        $agendaRelasi = AgendaRelasi::forUser($user)
            ->whereYear('tanggal_jadwal', $tahun)
            ->whereMonth('tanggal_jadwal', $bulan)
            ->with('pic:id,name')
            ->orderBy('tanggal_jadwal')
            ->get()
            ->map(function ($r) {
                return [
                    'id'               => "relasi-{$r->id}",
                    'sumber'           => 'relasi',
                    'ref_id'           => $r->id,
                    'judul'            => $r->judul_agenda,
                    'nama_stakeholder' => $r->nama_stakeholder,
                    'tipe_stakeholder' => $r->tipe_stakeholder,
                    'unit_id'          => $r->unit_id,
                    'tanggal'          => $r->tanggal_jadwal?->toIso8601String(),
                    'lokasi_atau_kanal'=> $r->lokasi_atau_kanal,
                    'pic_name'         => $r->pic?->name,
                    'status'           => $r->status,
                    'url'              => '/relasi-stakeholder',
                ];
            });

        $followUpPpdb = ProspekPpdb::forUser($user)
            ->whereNotNull('jadwal_follow_up')
            ->whereYear('jadwal_follow_up', $tahun)
            ->whereMonth('jadwal_follow_up', $bulan)
            ->with('pic:id,name')
            ->orderBy('jadwal_follow_up')
            ->get()
            ->map(function ($p) {
                return [
                    'id'               => "ppdb-{$p->id}",
                    'sumber'           => 'ppdb',
                    'ref_id'           => $p->id,
                    'judul'            => "Follow-Up PPDB: {$p->nama_calon}",
                    'nama_stakeholder' => $p->nama_calon,
                    'tipe_stakeholder' => 'calon_siswa',
                    'unit_id'          => $p->unit_id,
                    'tanggal'          => $p->jadwal_follow_up?->toIso8601String(),
                    'lokasi_atau_kanal'=> $p->sumber,
                    'pic_name'         => $p->pic?->name,
                    'status'           => $p->status_follow_up,
                    'url'              => '/prospek',
                ];
            });

        $relasiJadwal = $agendaRelasi
            ->concat($followUpPpdb)
            ->sortBy('tanggal')
            ->values();

        return response()->json([
            'status'        => 'success',
            'bulan'         => $bulan,
            'tahun'         => $tahun,
            'data'          => $kegiatan,
            'relasi_jadwal' => $relasiJadwal,
        ]);
    }
}
