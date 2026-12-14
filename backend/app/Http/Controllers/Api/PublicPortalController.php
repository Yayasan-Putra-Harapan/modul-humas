<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use App\Models\Publikasi;
use App\Models\Survei;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicPortalController extends Controller
{
    /**
     * Daftar unit pendidikan aktif dari MDM untuk kebutuhan Landing Page & form publik.
     */
    public function units(MasterDataService $mdm): JsonResponse
    {
        try {
            $units = collect($mdm->getUnits())
                ->filter(fn ($u) => $u['is_aktif'] ?? true)
                ->map(fn ($u) => [
                    'id'        => $u['id'],
                    'kode_unit' => $u['kode_unit'] ?? null,
                    'nama_unit' => $u['nama_unit'] ?? '-',
                    'jenjang'   => $u['jenjang'] ?? null,
                ])
                ->values();

            return response()->json([
                'status' => 'success',
                'data'   => $units,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'success',
                'data'   => [],
            ]);
        }
    }

    /**
     * Daftar berita/pengumuman yang sudah resmi diterbitkan (status = 'dipublikasikan').
     * Mendukung filter unit_id, jenis, dan pencarian q.
     */
    public function publikasiIndex(Request $request): JsonResponse
    {
        $query = Publikasi::where('status_publikasi', 'dipublikasikan')
            ->with('pengaju:id,name')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($request->filled('unit_id')) {
            $unitId = (int) $request->query('unit_id');
            $query->where(function ($q) use ($unitId) {
                $q->where('cakupan_unit_id', $unitId)
                    ->orWhereNull('cakupan_unit_id');
            });
        }

        if ($request->filled('jenis')) {
            $query->where('jenis_publikasi', $request->query('jenis'));
        }

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('judul_publikasi', 'like', "%{$q}%")
                    ->orWhere('isi_publikasi', 'like', "%{$q}%");
            });
        }

        if ($request->boolean('has_gambar')) {
            $query->whereNotNull('gambar_path');
        }

        $items = $query->paginate((int) min(50, max(1, (int) $request->query('per_page', 12))));

        $items->getCollection()->transform(fn (Publikasi $p) => $this->formatPublicPublikasi($p));

        return response()->json([
            'status' => 'success',
            'data'   => $items,
        ]);
    }

    /**
     * Detail satu publikasi yang sudah diterbitkan berdasarkan ID atau slug.
     */
    public function publikasiShow(string $slugOrId): JsonResponse
    {
        $publikasi = Publikasi::where('status_publikasi', 'dipublikasikan')
            ->with('pengaju:id,name')
            ->where(function ($q) use ($slugOrId) {
                if (ctype_digit($slugOrId)) {
                    $q->where('id', (int) $slugOrId)->orWhere('slug', $slugOrId);
                } else {
                    $q->where('slug', $slugOrId);
                }
            })
            ->first();

        if (!$publikasi) {
            return response()->json(['message' => 'Publikasi tidak ditemukan atau belum diterbitkan.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $this->formatPublicPublikasi($publikasi),
        ]);
    }

    /**
     * Daftar publikasi bergambar / bertautan dokumentasi untuk halaman Galeri Landing Page.
     */
    public function galeriIndex(Request $request): JsonResponse
    {
        $query = Publikasi::where('status_publikasi', 'dipublikasikan')
            ->where(function ($q) {
                $q->whereNotNull('gambar_path')
                    ->orWhereNotNull('tautan_dokumentasi');
            })
            ->with('pengaju:id,name')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($request->filled('unit_id')) {
            $unitId = (int) $request->query('unit_id');
            $query->where(function ($q) use ($unitId) {
                $q->where('cakupan_unit_id', $unitId)
                    ->orWhereNull('cakupan_unit_id');
            });
        }

        $items = $query->paginate((int) min(50, max(1, (int) $request->query('per_page', 12))));
        $items->getCollection()->transform(fn (Publikasi $p) => $this->formatPublicPublikasi($p));

        return response()->json([
            'status' => 'success',
            'data'   => $items,
        ]);
    }

    /**
     * Daftar agenda kegiatan terbuka untuk masyarakat di Landing Page (/agenda).
     * Hanya mengembalikan kegiatan yang sudah disetujui pimpinan dan ditandai tampil_di_publik.
     */
    public function agendaIndex(Request $request, MasterDataService $mdm): JsonResponse
    {
        $query = PerencanaanKegiatan::where('tampil_di_publik', true)
            ->whereIn('status', ['disetujui', 'berjalan', 'selesai'])
            ->orderBy('tanggal_mulai')
            ->orderBy('id');

        if ($request->filled('unit_id')) {
            $unitId = (int) $request->query('unit_id');
            $query->where(function ($q) use ($unitId) {
                $q->where('unit_pengaju_id', $unitId)
                    ->orWhereJsonContains('unit_terlibat_ids', $unitId)
                    ->orWhereJsonContains('unit_terlibat_ids', (string) $unitId)
                    ->orWhereIn('lingkup', ['yayasan', 'lintas_unit_besar']);
            });
        }

        if ($request->filled('tahun')) {
            $query->whereYear('tanggal_mulai', (int) $request->query('tahun'));
        }

        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal_mulai', (int) $request->query('bulan'));
        }

        if ($request->filled('bidang')) {
            $query->where('bidang_humas', $request->query('bidang'));
        }

        if ($request->boolean('mendatang')) {
            $today = now()->toDateString();
            $query->whereRaw('COALESCE(tanggal_selesai, tanggal_mulai) >= ?', [$today]);
        }

        $unitsMap = collect();
        try {
            $unitsMap = $mdm->getRoutingUnits()->keyBy('id');
        } catch (\Throwable) {
            // Fallback label tanpa memutus endpoint publik bila MDM sedang offline
        }

        $items = $query->paginate((int) min(50, max(1, (int) $request->query('per_page', 20))));

        $items->getCollection()->transform(function (PerencanaanKegiatan $k) use ($unitsMap) {
            $unitIds = collect($k->unit_terlibat_ids ?? [])
                ->when($k->unit_pengaju_id, fn ($c) => $c->prepend($k->unit_pengaju_id))
                ->filter()
                ->unique()
                ->values();

            $unitLabels = $unitIds
                ->map(fn ($uid) => $unitsMap->get((int) $uid)['kode_unit']
                    ?? $unitsMap->get((int) $uid)['nama_unit']
                    ?? MasterDataService::defaultUnitLabel((int) $uid, true)
                    ?? "Unit #{$uid}")
                ->all();

            $labelUnit = count($unitLabels) > 0
                ? implode(' & ', $unitLabels)
                : 'Seluruh Yayasan';

            return [
                'id'                 => $k->id,
                'nama_kegiatan'      => $k->nama_kegiatan,
                'tujuan'             => $k->tujuan,
                'deskripsi'          => $k->deskripsi,
                'lingkup'            => $k->lingkup,
                'bidang_humas'       => $k->bidang_humas,
                'tanggal_mulai'      => $k->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai'    => $k->tanggal_selesai?->format('Y-m-d'),
                'waktu_kegiatan'     => $k->waktu_kegiatan,
                'lokasi_kegiatan'    => $k->lokasi_kegiatan,
                'tautan_dokumentasi' => $k->tautan_dokumentasi,
                'status'             => $k->status,
                'unit_pengaju_id'    => $k->unit_pengaju_id,
                'unit_terlibat_ids'  => $k->unit_terlibat_ids ?? [],
                'label_unit'         => $labelUnit,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data'   => $items,
        ]);
    }

    /**
     * Format item publikasi publik agar konsisten antara daftar, detail, dan galeri.
     *
     * @return array<string, mixed>
     */
    private function formatPublicPublikasi(Publikasi $p): array
    {
        return [
            'id'                 => $p->id,
            'slug'               => $p->slug,
            'judul_publikasi'    => $p->judul_publikasi,
            'isi_publikasi'      => $p->isi_publikasi,
            'jenis_publikasi'    => $p->jenis_publikasi,
            'cakupan_unit_id'    => $p->cakupan_unit_id,
            'kanal_tayang'       => $p->kanal_tayang ?? [],
            'tautan_dokumentasi' => $p->tautan_dokumentasi,
            'gambar_url'         => $p->gambar_url,
            'published_at'       => ($p->published_at ?? $p->updated_at)?->toIso8601String(),
            'penulis'            => $p->pengaju?->name ?? 'Humas Yayasan',
        ];
    }

    /**
     * Formulir kritik, saran, keluhan, atau pertanyaan dari masyarakat umum (tanpa login).
     * Otomatis masuk ke tabel Interaksi & Masukan serta memicu notifikasi ke Humas terkait.
     */
    public function masukanStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_pengirim'   => 'required|string|max:255',
            'kontak_pengirim' => 'nullable|string|max:100',
            'unit_id'         => 'nullable|integer',
            'jenis_masukan'   => 'required|string|in:Kritik,Saran,Keluhan,Pertanyaan,Apresiasi',
            'judul_masukan'   => 'required|string|max:255',
            'isi_masukan'     => 'required|string|max:5000',
        ]);

        $unitId = $validated['unit_id'] ?? null;

        $masukan = DB::transaction(function () use ($validated, $unitId) {
            $interaksi = Interaksi::create([
                'master_stakeholder_id' => null,
                'master_user_id'        => 0,
                'unit_id'               => $unitId,
                'tanggal_interaksi'     => now(),
                'jenis_interaksi'       => $validated['jenis_masukan'],
                'topik_interaksi'       => $validated['judul_masukan'],
                'deskripsi'             => "Dikirim dari Website Publik oleh {$validated['nama_pengirim']}: {$validated['isi_masukan']}",
                'sumber_interaksi'      => 'Website Publik',
                'status'                => 'perlu_tindak_lanjut',
            ]);

            return Masukan::create([
                'interaksi_id'    => $interaksi->id,
                'jenis_masukan'   => $validated['jenis_masukan'],
                'judul_masukan'   => $validated['judul_masukan'],
                'isi_masukan'     => $validated['isi_masukan'],
                'sumber_masukan'  => 'Website Publik',
                'nama_pengirim'   => $validated['nama_pengirim'],
                'kontak_pengirim' => $validated['kontak_pengirim'] ?? null,
                'prioritas'       => 'normal',
                'status_masukan'  => 'baru',
            ]);
        });

        if ($unitId) {
            Notifikasi::kirimUntukRole(
                'humas_unit',
                (int) $unitId,
                'Masukan Publik Baru',
                "{$validated['nama_pengirim']} mengirim {$validated['jenis_masukan']}: {$validated['judul_masukan']}",
                'masukan',
                "/masukan/{$masukan->id}"
            );
        } else {
            Notifikasi::kirimUntukRole(
                'humas_yayasan',
                null,
                'Masukan Publik Baru',
                "{$validated['nama_pengirim']} mengirim {$validated['jenis_masukan']}: {$validated['judul_masukan']}",
                'masukan',
                "/masukan/{$masukan->id}"
            );
        }

        return response()->json([
            'status'         => 'success',
            'message'        => 'Terima kasih, kritik/masukan Anda telah kami terima dan diteruskan ke tim Humas.',
            'kode_referensi' => 'MAS-' . str_pad((string) $masukan->id, 5, '0', STR_PAD_LEFT),
            'data'           => [
                'id'            => $masukan->id,
                'judul_masukan' => $masukan->judul_masukan,
                'jenis_masukan' => $masukan->jenis_masukan,
                'status'        => $masukan->status_masukan,
            ],
        ], 201);
    }

    /**
     * Daftar survei publik yang berstatus 'aktif' dan masih dalam rentang tanggal berlaku.
     */
    public function surveiIndex(Request $request): JsonResponse
    {
        $today = now()->toDateString();

        $query = Survei::where('status', 'aktif')
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_mulai')->orWhereDate('tanggal_mulai', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_selesai')->orWhereDate('tanggal_selesai', '>=', $today);
            })
            ->withCount('respon')
            ->latest();

        if ($request->filled('unit_id')) {
            $unitId = (int) $request->query('unit_id');
            $query->where(function ($q) use ($unitId) {
                $q->where('unit_id', $unitId)->orWhereNull('unit_id');
            });
        }

        $items = $query->get([
            'id',
            'unit_id',
            'judul',
            'deskripsi',
            'pertanyaan',
            'tanggal_mulai',
            'tanggal_selesai',
        ]);

        return response()->json([
            'status' => 'success',
            'data'   => $items,
        ]);
    }

    /**
     * Mengirimkan jawaban survei oleh masyarakat umum (tanpa login).
     */
    public function surveiRespon(Request $request, Survei $survei): JsonResponse
    {
        if ($survei->status !== 'aktif') {
            return response()->json(['message' => 'Survei ini sudah tidak aktif.'], 422);
        }

        $today = now()->toDateString();
        if (
            ($survei->tanggal_mulai && $survei->tanggal_mulai->toDateString() > $today) ||
            ($survei->tanggal_selesai && $survei->tanggal_selesai->toDateString() < $today)
        ) {
            return response()->json(['message' => 'Survei ini berada di luar periode pengisian.'], 422);
        }

        $validated = $request->validate(Survei::responValidationRules());

        $respon = $survei->catatRespon(
            $validated['nama_responden'],
            $validated['jawaban'],
            $validated['master_stakeholder_id'] ?? null,
            'Website Publik',
            null,
            $validated['peran_responden'] ?? null,
            $validated['kontak_responden'] ?? null
        );

        return response()->json([
            'status'  => 'success',
            'message' => 'Terima kasih, jawaban survei Anda berhasil disimpan dan diteruskan ke tim Humas.',
            'data'    => [
                'id'             => $respon->id,
                'survei_id'      => $respon->survei_id,
                'rata_rata_skor' => $respon->rata_rata_skor,
            ],
        ], 201);
    }
}
