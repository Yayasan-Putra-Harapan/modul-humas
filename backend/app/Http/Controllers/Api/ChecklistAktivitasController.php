<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChecklistAktivitas;
use App\Models\PerencanaanKegiatan;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChecklistAktivitasController extends Controller
{
    private function canView(User $user, PerencanaanKegiatan $perencanaan): bool
    {
        if ($perencanaan->pic_user_id === $user->id) {
            return true;
        }

        if ($user->hasAnyRole(['humas_yayasan', 'ketua_yayasan', 'admin_modul'])) {
            return true;
        }

        if ($user->isUnitScope()) {
            $supervisedIds = $user->hasRole('kepala_sekolah') && $user->unit_id
                ? app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id)
                : [$user->unit_id];

            return in_array($perencanaan->unit_pengaju_id, $supervisedIds, true)
                || (is_array($perencanaan->unit_terlibat_ids) && in_array($user->unit_id, $perencanaan->unit_terlibat_ids));
        }

        return false;
    }

    private function canManage(User $user, PerencanaanKegiatan $perencanaan): bool
    {
        if ($perencanaan->pic_user_id === $user->id) {
            return true;
        }

        if ($user->hasRole('humas_yayasan')) {
            return true;
        }

        if ($user->hasRole('humas_unit')) {
            return $perencanaan->unit_pengaju_id === $user->unit_id
                || (is_array($perencanaan->unit_terlibat_ids) && in_array($user->unit_id, $perencanaan->unit_terlibat_ids));
        }

        return false;
    }

    private function syncKegiatanStatus(PerencanaanKegiatan $perencanaan): void
    {
        $selesaiCount = $perencanaan->checklist()->where('is_selesai', true)->count();

        if ($perencanaan->status === 'disetujui' && $selesaiCount > 0) {
            $perencanaan->update(['status' => 'berjalan']);
        } elseif ($perencanaan->status === 'berjalan' && $selesaiCount === 0) {
            $perencanaan->update(['status' => 'disetujui']);
        }
    }

    private function buildSummaryResponse(PerencanaanKegiatan $perencanaan, string $message = ''): array
    {
        $perencanaan->load([
            'checklist.diselesaikanOleh:id,name',
        ])->loadCount([
            'checklist as checklist_total',
            'checklist as checklist_selesai' => fn ($q) => $q->where('is_selesai', true),
        ]);

        return array_filter([
            'status'          => 'success',
            'message'         => $message ?: null,
            'checklist_total' => $perencanaan->checklist_total,
            'checklist_selesai' => $perencanaan->checklist_selesai,
            'progres_persen'  => $perencanaan->progres_persen,
            'kegiatan_status' => $perencanaan->status,
            'data'            => $perencanaan->checklist,
        ], fn ($v) => $v !== null);
    }

    public function index(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if (!$this->canView($user, $perencanaan)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk melihat checklist kegiatan ini.'], 403);
        }

        return response()->json($this->buildSummaryResponse($perencanaan));
    }

    public function store(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if (!$this->canManage($user, $perencanaan)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk mengelola checklist kegiatan ini.'], 403);
        }

        if ($perencanaan->status === 'selesai') {
            return response()->json(['message' => 'Kegiatan yang sudah selesai dievaluasi tidak dapat diubah checklist-nya.'], 422);
        }

        $validated = $request->validate([
            'judul_tugas'      => 'required|string|max:255',
            'tahap'            => 'nullable|string|in:persiapan,pelaksanaan,pasca_kegiatan',
            'penanggung_jawab' => 'nullable|string|max:255',
            'batas_waktu'      => 'nullable|date',
            'catatan'          => 'nullable|string',
        ]);

        $maxUrutan = (int) $perencanaan->checklist()->max('urutan');

        $item = ChecklistAktivitas::create([
            'perencanaan_id'   => $perencanaan->id,
            'judul_tugas'      => $validated['judul_tugas'],
            'tahap'            => $validated['tahap'] ?? 'persiapan',
            'penanggung_jawab' => $validated['penanggung_jawab'] ?? $perencanaan->pic_name,
            'batas_waktu'      => $validated['batas_waktu'] ?? null,
            'catatan'          => $validated['catatan'] ?? null,
            'is_selesai'       => false,
            'urutan'           => $maxUrutan + 1,
        ]);

        $res = $this->buildSummaryResponse($perencanaan, 'Item checklist aktivitas berhasil ditambahkan.');
        $res['item'] = $item;

        return response()->json($res, 201);
    }

    public function update(Request $request, PerencanaanKegiatan $perencanaan, ChecklistAktivitas $checklist): JsonResponse
    {
        if ($checklist->perencanaan_id !== $perencanaan->id) {
            return response()->json(['message' => 'Item checklist tidak ditemukan pada kegiatan ini.'], 404);
        }

        $user = $request->user();

        if (!$this->canManage($user, $perencanaan)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk memperbarui checklist kegiatan ini.'], 403);
        }

        if ($perencanaan->status === 'selesai') {
            return response()->json(['message' => 'Kegiatan yang sudah selesai dievaluasi tidak dapat diubah checklist-nya.'], 422);
        }

        $validated = $request->validate([
            'judul_tugas'      => 'sometimes|string|max:255',
            'tahap'            => 'sometimes|string|in:persiapan,pelaksanaan,pasca_kegiatan',
            'penanggung_jawab' => 'nullable|string|max:255',
            'batas_waktu'      => 'nullable|date',
            'catatan'          => 'nullable|string',
        ]);

        $checklist->update($validated);

        return response()->json($this->buildSummaryResponse($perencanaan, 'Item checklist berhasil diperbarui.'));
    }

    public function toggle(Request $request, PerencanaanKegiatan $perencanaan, ChecklistAktivitas $checklist): JsonResponse
    {
        if ($checklist->perencanaan_id !== $perencanaan->id) {
            return response()->json(['message' => 'Item checklist tidak ditemukan pada kegiatan ini.'], 404);
        }

        $user = $request->user();

        if (!$this->canManage($user, $perencanaan)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk mengubah status checklist ini.'], 403);
        }

        if ($perencanaan->status === 'selesai') {
            return response()->json(['message' => 'Kegiatan yang sudah selesai dievaluasi tidak dapat diubah checklist-nya.'], 422);
        }

        $newState = $request->has('is_selesai')
            ? (bool) $request->boolean('is_selesai')
            : !$checklist->is_selesai;

        $checklist->update([
            'is_selesai'           => $newState,
            'selesai_pada'         => $newState ? now() : null,
            'selesai_oleh_user_id' => $newState ? $user->id : null,
            'catatan'              => $request->has('catatan') ? $request->input('catatan') : $checklist->catatan,
        ]);

        $this->syncKegiatanStatus($perencanaan);

        return response()->json($this->buildSummaryResponse(
            $perencanaan->fresh(),
            $newState ? 'Item checklist ditandai selesai.' : 'Item checklist dikembalikan ke belum selesai.'
        ));
    }

    public function destroy(Request $request, PerencanaanKegiatan $perencanaan, ChecklistAktivitas $checklist): JsonResponse
    {
        if ($checklist->perencanaan_id !== $perencanaan->id) {
            return response()->json(['message' => 'Item checklist tidak ditemukan pada kegiatan ini.'], 404);
        }

        $user = $request->user();

        if (!$this->canManage($user, $perencanaan)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk menghapus checklist kegiatan ini.'], 403);
        }

        if ($perencanaan->status === 'selesai') {
            return response()->json(['message' => 'Kegiatan yang sudah selesai dievaluasi tidak dapat diubah checklist-nya.'], 422);
        }

        $checklist->delete();
        $this->syncKegiatanStatus($perencanaan);

        return response()->json($this->buildSummaryResponse($perencanaan->fresh(), 'Item checklist berhasil dihapus.'));
    }
}
