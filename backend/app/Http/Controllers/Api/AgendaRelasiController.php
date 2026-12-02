<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgendaRelasi;
use App\Models\Interaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgendaRelasiController extends Controller
{
    private const TIPE_VALID = 'donatur,calon_siswa,mitra_media,alumni,orang_tua,komunitas';
    private const STATUS_VALID = 'terjadwal,terealisasi,dijadwalkan_ulang,dibatalkan';

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $baseQuery = AgendaRelasi::forUser($user);

        $summary = [
            'total'             => (clone $baseQuery)->count(),
            'terjadwal'         => (clone $baseQuery)->whereIn('status', ['terjadwal', 'dijadwalkan_ulang'])->count(),
            'terealisasi'       => (clone $baseQuery)->where('status', 'terealisasi')->count(),
            'total_dukungan'    => (float) (clone $baseQuery)->where('status', 'terealisasi')->sum('nilai_dukungan'),
        ];

        $query = (clone $baseQuery)
            ->with([
                'pic:id,name',
                'interaksi:id,topik_interaksi,status',
            ])
            ->orderByRaw("CASE WHEN status IN ('terjadwal','dijadwalkan_ulang') THEN 0 ELSE 1 END")
            ->orderBy('tanggal_jadwal');

        if ($request->filled('tipe')) {
            $query->where('tipe_stakeholder', $request->query('tipe'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('nama_stakeholder', 'like', "%{$q}%")
                    ->orWhere('judul_agenda', 'like', "%{$q}%")
                    ->orWhere('kontak', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'status'  => 'success',
            'summary' => $summary,
            'data'    => $query->paginate(30),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'unit_id'               => 'nullable|integer',
            'tipe_stakeholder'      => 'required|string|in:' . self::TIPE_VALID,
            'nama_stakeholder'      => 'required|string|max:255',
            'master_stakeholder_id' => 'nullable|integer',
            'master_vendor_id'      => 'nullable|integer',
            'kontak'                => 'nullable|string|max:100',
            'judul_agenda'          => 'required|string|max:255',
            'tujuan'                => 'nullable|string',
            'tanggal_jadwal'        => 'required|date',
            'lokasi_atau_kanal'     => 'nullable|string|max:150',
        ]);

        $unitId = $user->hasRole('humas_unit')
            ? $user->unit_id
            : ($validated['unit_id'] ?? null);

        $agenda = AgendaRelasi::create([
            'unit_id'               => $unitId,
            'pic_user_id'           => $user->id,
            'master_stakeholder_id' => $validated['master_stakeholder_id'] ?? null,
            'master_vendor_id'      => $validated['master_vendor_id'] ?? null,
            'tipe_stakeholder'      => $validated['tipe_stakeholder'],
            'nama_stakeholder'      => $validated['nama_stakeholder'],
            'kontak'                => $validated['kontak'] ?? null,
            'judul_agenda'          => $validated['judul_agenda'],
            'tujuan'                => $validated['tujuan'] ?? null,
            'tanggal_jadwal'        => $validated['tanggal_jadwal'],
            'lokasi_atau_kanal'     => $validated['lokasi_atau_kanal'] ?? null,
            'status'                => 'terjadwal',
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Jadwal hubungan stakeholder berhasil ditambahkan.',
            'data'    => $agenda->load(['pic:id,name', 'interaksi:id,topik_interaksi,status']),
        ], 201);
    }

    public function update(Request $request, AgendaRelasi $agendaRelasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $agendaRelasi->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $validated = $request->validate([
            'tanggal_jadwal'    => 'sometimes|date',
            'lokasi_atau_kanal' => 'nullable|string|max:150',
            'tujuan'            => 'nullable|string',
            'status'            => 'sometimes|in:' . self::STATUS_VALID,
        ]);

        $agendaRelasi->update($validated);

        return response()->json([
            'status'  => 'success',
            'message' => 'Jadwal relasi berhasil diperbarui.',
            'data'    => $agendaRelasi->fresh(['pic:id,name', 'interaksi:id,topik_interaksi,status']),
        ]);
    }

    /**
     * Mencatat realisasi pertemuan/hubungan stakeholder dan menyinkronkannya ke Interaksi.
     */
    public function realisasi(Request $request, AgendaRelasi $agendaRelasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $agendaRelasi->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $validated = $request->validate([
            'hasil_realisasi'       => 'required|string',
            'nilai_dukungan'        => 'nullable|numeric|min:0',
            'rencana_tindak_lanjut' => 'nullable|string',
            'tanggal_realisasi'     => 'nullable|date',
        ]);

        DB::transaction(function () use ($user, $agendaRelasi, $validated) {
            $statusInteraksi = !empty($validated['rencana_tindak_lanjut']) ? 'perlu_tindak_lanjut' : 'selesai';

            if ($agendaRelasi->interaksi_id) {
                $agendaRelasi->interaksi->update([
                    'deskripsi' => $validated['hasil_realisasi'],
                    'status'    => $statusInteraksi,
                ]);
                $interaksiId = $agendaRelasi->interaksi_id;
            } else {
                $interaksi = Interaksi::create([
                    'master_stakeholder_id' => $agendaRelasi->master_stakeholder_id,
                    'master_user_id'        => $user->id,
                    'unit_id'               => $agendaRelasi->unit_id,
                    'tanggal_interaksi'     => $validated['tanggal_realisasi'] ?? now(),
                    'jenis_interaksi'       => 'Relasi ' . ucwords(str_replace('_', ' ', $agendaRelasi->tipe_stakeholder)),
                    'topik_interaksi'       => "{$agendaRelasi->judul_agenda} ({$agendaRelasi->nama_stakeholder})",
                    'deskripsi'             => $validated['hasil_realisasi'],
                    'sumber_interaksi'      => $agendaRelasi->lokasi_atau_kanal ?: 'Tatap Muka',
                    'status'                => $statusInteraksi,
                ]);
                $interaksiId = $interaksi->id;
            }

            $agendaRelasi->update([
                'status'                => 'terealisasi',
                'tanggal_realisasi'     => $validated['tanggal_realisasi'] ?? now(),
                'hasil_realisasi'       => $validated['hasil_realisasi'],
                'nilai_dukungan'        => $validated['nilai_dukungan'] ?? null,
                'rencana_tindak_lanjut' => $validated['rencana_tindak_lanjut'] ?? null,
                'interaksi_id'          => $interaksiId,
            ]);
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Realisasi hubungan stakeholder berhasil dicatat dan tersinkron ke Interaksi.',
            'data'    => $agendaRelasi->fresh(['pic:id,name', 'interaksi:id,topik_interaksi,status']),
        ]);
    }

    public function destroy(Request $request, AgendaRelasi $agendaRelasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $agendaRelasi->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $agendaRelasi->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Agenda relasi berhasil dihapus.',
        ]);
    }
}
