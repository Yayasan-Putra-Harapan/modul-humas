<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MitraEksternal;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MitraController extends Controller
{
    protected MasterDataService $masterData;

    public function __construct(MasterDataService $masterData)
    {
        $this->masterData = $masterData;
    }

    /**
     * Mengambil daftar mitra dan media partner langsung dari Master Data Management (MDM).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $kategori = $request->query('kategori');
            $q = $request->query('q');

            $vendors = $this->masterData->getVendors();

            $collection = collect($vendors)->map(function ($v) {
                return [
                    'id'            => $v['id'],
                    'kode_vendor'   => $v['kode_vendor'] ?? null,
                    'nama_mitra'    => $v['nama_vendor'] ?? '',
                    'nama_vendor'   => $v['nama_vendor'] ?? '',
                    'kategori'      => $v['kategori'] ?? 'lainnya',
                    'kontak_person' => $v['nama_kontak'] ?? null,
                    'telepon'       => $v['telepon'] ?? null,
                    'email'         => $v['email'] ?? null,
                    'alamat'        => $v['alamat'] ?? null,
                    'catatan'       => $v['alamat'] ?? ($v['kode_vendor'] ?? null),
                    'status'        => $v['status'] ?? 'aktif',
                    'sumber'        => 'Master Data (MDM)',
                ];
            });

            if ($kategori) {
                $collection = $collection->filter(function ($item) use ($kategori) {
                    return stripos($item['kategori'], $kategori) !== false;
                });
            }

            if ($q) {
                $collection = $collection->filter(function ($item) use ($q) {
                    return stripos($item['nama_mitra'], $q) !== false
                        || stripos($item['kontak_person'] ?? '', $q) !== false
                        || stripos($item['email'] ?? '', $q) !== false
                        || stripos($item['kategori'] ?? '', $q) !== false;
                });
            }

            $data = $collection->values()->all();

            return response()->json([
                'status' => 'success',
                'data'   => [
                    'data'  => $data,
                    'total' => count($data),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal mengambil data mitra & media dari Master Data: ' . $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Menyimpan mitra/media baru ke Master Data Management (MDM).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_mitra'    => 'required|string|max:255',
            'kategori'      => 'required|string|max:80',
            'kontak_person' => 'nullable|string|max:255',
            'telepon'       => 'nullable|string|max:100',
            'email'         => 'nullable|email|max:255',
            'alamat'        => 'nullable|string|max:500',
            'catatan'       => 'nullable|string',
            'unit_id'       => 'nullable|integer',
        ]);

        try {
            $katRaw = strtolower(str_replace([' ', '/', '-'], '_', $validated['kategori']));

            // Pemetaan kategori yang valid di MDM:
            // sarana_prasarana, buku_pelajaran, seragam, katering, teknologi, lainnya
            if (str_contains($katRaw, 'buku') || str_contains($katRaw, 'pustaka')) {
                $kategoriMdm = 'buku_pelajaran';
            } elseif (str_contains($katRaw, 'seragam') || str_contains($katRaw, 'busana') || str_contains($katRaw, 'pakaian')) {
                $kategoriMdm = 'seragam';
            } elseif (str_contains($katRaw, 'katering') || str_contains($katRaw, 'konsumsi') || str_contains($katRaw, 'makan')) {
                $kategoriMdm = 'katering';
            } elseif (str_contains($katRaw, 'tekno') || str_contains($katRaw, 'edutech') || str_contains($katRaw, 'it') || str_contains($katRaw, 'software')) {
                $kategoriMdm = 'teknologi';
            } elseif (str_contains($katRaw, 'sarana') || str_contains($katRaw, 'prasarana') || str_contains($katRaw, 'gedung')) {
                $kategoriMdm = 'sarana_prasarana';
            } else {
                $kategoriMdm = 'lainnya'; // Media Massa, Pers, Instansi, dsb.
            }

            $kodeVendor = 'VND-' . strtoupper(Str::random(5));
            $telepon = !empty($validated['telepon']) ? preg_replace('/[^0-9]/', '', $validated['telepon']) : '';
            if (empty($telepon) || strlen($telepon) < 10) {
                $telepon = '081200000000';
            } elseif (!str_starts_with($telepon, '0')) {
                $telepon = '0' . $telepon;
            }

            $alamat = $validated['alamat'] ?? $validated['catatan'] ?? "Kategori: {$validated['kategori']}";

            $payload = [
                'kode_vendor' => $kodeVendor,
                'nama_vendor' => $validated['nama_mitra'],
                'kategori'    => $kategoriMdm,
                'nama_kontak' => $validated['kontak_person'] ?? null,
                'telepon'     => $telepon,
                'email'       => $validated['email'] ?? null,
                'alamat'      => $alamat,
                'status'      => 'aktif',
            ];

            $created = $this->masterData->createVendor($payload);

            return response()->json([
                'status'  => 'success',
                'message' => 'Data mitra / media berhasil disimpan ke Master Data (MDM).',
                'data'    => $created,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal menyimpan ke Master Data: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Menghapus mitra/media dari Master Data Management (MDM).
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        try {
            $deleted = $this->masterData->deleteVendor((int) $id);

            if (!$deleted) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Gagal menghapus mitra dari Master Data.',
                ], 422);
            }

            return response()->json([
                'status'  => 'success',
                'message' => 'Data mitra berhasil dihapus dari Master Data (MDM).',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal menghapus mitra dari Master Data: ' . $e->getMessage(),
            ], 500);
        }
    }
}
