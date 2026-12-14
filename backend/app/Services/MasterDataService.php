<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MasterDataService
{
    public const DEFAULT_UNITS = [
        1 => ['id' => 1, 'kode_unit' => 'PG', 'nama_unit' => 'Playgroup Putra Harapan', 'jenjang' => 'PG', 'is_aktif' => true],
        2 => ['id' => 2, 'kode_unit' => 'TK', 'nama_unit' => 'TK Putra Harapan', 'jenjang' => 'TK', 'is_aktif' => true],
        3 => ['id' => 3, 'kode_unit' => 'SD', 'nama_unit' => 'SD Putra Harapan', 'jenjang' => 'SD', 'is_aktif' => true],
        4 => ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'is_aktif' => true],
        5 => ['id' => 5, 'kode_unit' => 'SMA', 'nama_unit' => 'SMA Putra Harapan', 'jenjang' => 'SMA', 'is_aktif' => true],
        6 => ['id' => 6, 'kode_unit' => 'BOARDING', 'nama_unit' => 'Boarding School Putra Harapan', 'jenjang' => 'BOARDING', 'is_aktif' => true],
        7 => ['id' => 7, 'kode_unit' => 'TPA', 'nama_unit' => 'Taman Penitipan Anak', 'jenjang' => 'TPA', 'is_aktif' => true],
    ];

    protected string $baseUrl;
    protected string $token;

    // TTL cache (menit)
    protected int $cacheTtl = 10;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.mdm.base_url'), '/');
        $this->token   = config('services.mdm.token');
    }

    // ─── Core fetch dengan cache & graceful fallback ──────────

    /**
     * Fetch satu halaman dari MDM. Mengembalikan array data atau [] bila gagal.
     */
    private function fetchPage(string $endpoint, array $params = []): array
    {
        try {
            $response = Http::acceptJson()
                ->withToken($this->token)
                ->timeout(10)
                ->retry(2, 500)
                ->get("{$this->baseUrl}/{$endpoint}", $params);

            if (!$response->successful()) {
                Log::warning("MDM {$endpoint}: HTTP {$response->status()}");
                return [];
            }

            return $response->json() ?? [];
        } catch (\Throwable $e) {
            Log::warning("MDM {$endpoint} error: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Ambil semua halaman (autopaginate). Data dikembalikan dari cache jika tersedia.
     */
    private function getAllPages(string $endpoint, array $extraParams = []): array
    {
        $cacheKey = "mdm:{$endpoint}:" . md5(json_encode($extraParams));

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $allData  = [];
        $page     = 1;
        $lastPage = 1;

        do {
            $result = $this->fetchPage($endpoint, array_merge($extraParams, ['page' => $page]));

            if (empty($result)) {
                break;
            }

            // Support format { data: [...], meta: { last_page: N } }
            // maupun format { data: [...], last_page: N }
            $records  = $result['data'] ?? [];
            $lastPage = $result['meta']['last_page'] ?? $result['last_page'] ?? 1;

            $allData = array_merge($allData, $records);
            $page++;

        } while ($page <= $lastPage);

        // Hanya cache jika data berhasil diambil (jangan cache hasil kosong akibat error/timeout MDM)
        if (!empty($allData)) {
            Cache::put($cacheKey, $allData, now()->addMinutes($this->cacheTtl));
        }

        return $allData;
    }

    /**
     * Invalidasi cache untuk endpoint tertentu.
     */
    public function forgetCache(string $endpoint, array $extraParams = []): void
    {
        Cache::forget("mdm:{$endpoint}:" . md5(json_encode($extraParams)));
    }

    // ─── Public API ───────────────────────────────────────────

    /**
     * Semua orang tua (dari MDM).
     */
    public function getOrangTua(): array
    {
        return $this->getAllPages('orang-tua');
    }

    /**
     * Orang tua berdasarkan unit_id (filter sisi klien karena MDM mungkin tak support query).
     */
    public function getOrangTuaByUnit(int $unitId): array
    {
        $parentIds = collect($this->getSiswa())
            ->where('unit_id', $unitId)
            ->pluck('orang_tua_id')
            ->filter()
            ->unique();

        return collect($this->getOrangTua())
            ->filter(fn ($item) => $parentIds->contains($item['id'] ?? null)
                || ($item['unit_id'] ?? null) == $unitId
                || collect($item['unit_ids'] ?? [])->contains($unitId)
                || collect($item['siswa'] ?? [])->pluck('unit_id')->contains($unitId)
            )
            ->values()
            ->all();
    }

    /**
     * Semua siswa.
     */
    public function getSiswa(): array
    {
        return $this->getAllPages('siswa');
    }

    /**
     * Siswa berdasarkan unit_id.
     */
    public function getSiswaByUnit(int $unitId): array
    {
        return collect($this->getSiswa())
            ->where('unit_id', $unitId)
            ->values()
            ->all();
    }

    /**
     * Daftar karyawan/staf non-guru langsung dari endpoint /karyawan MDM.
     */
    public function getKaryawanStaf(): array
    {
        return $this->getAllPages('karyawan');
    }

    /**
     * Daftar guru langsung dari endpoint /guru MDM.
     */
    public function getGuru(): array
    {
        return $this->getAllPages('guru');
    }

    /**
     * Guru aktif saja.
     */
    public function getGuruAktif(): array
    {
        return collect($this->getGuru())
            ->where('is_aktif', true)
            ->values()
            ->all();
    }

    /**
     * Gabungan semua Guru dan Karyawan/Staf dari MDM (deduplikasi berdasarkan ID).
     * Karena MDM memisahkan endpoint /guru dan /karyawan, namun beberapa pegawai
     * dapat merangkap peran guru sekaligus staf dengan ID yang sama.
     */
    public function getKaryawan(): array
    {
        $karyawan = $this->getKaryawanStaf();
        $guru = $this->getGuru();

        $merged = [];

        foreach ($karyawan as $item) {
            if (!isset($item['id'])) {
                continue;
            }
            $id = $item['id'];
            $item['sumber_mdm'] = 'karyawan';
            $item['kategori_kepegawaian'] = 'Karyawan / Staf';
            $merged[$id] = $item;
        }

        foreach ($guru as $item) {
            if (!isset($item['id'])) {
                continue;
            }
            $id = $item['id'];
            if (isset($merged[$id])) {
                $existingRoles = $merged[$id]['roles'] ?? array_filter([$merged[$id]['role'] ?? null]);
                $guruRoles = $item['roles'] ?? array_filter([$item['role'] ?? null]);
                $merged[$id]['roles'] = array_values(array_unique(array_merge($existingRoles, $guruRoles)));
                $merged[$id]['sumber_mdm'] = 'guru_dan_karyawan';
                $merged[$id]['kategori_kepegawaian'] = 'Guru & Staf';
            } else {
                $item['sumber_mdm'] = 'guru';
                $item['kategori_kepegawaian'] = 'Guru';
                $merged[$id] = $item;
            }
        }

        return array_values($merged);
    }

    /**
     * Karyawan aktif saja.
     */
    public function getKaryawanAktif(): array
    {
        return collect($this->getKaryawan())
            ->where('is_aktif', true)
            ->values()
            ->all();
    }

    /**
     * Karyawan aktif per unit.
     */
    public function getKaryawanAktifByUnit(int $unitId): array
    {
        return collect($this->getKaryawanAktif())
            ->where('unit_id', $unitId)
            ->values()
            ->all();
    }

    /**
     * Satu karyawan berdasarkan ID.
     */
    public function findKaryawan(int $id): ?array
    {
        return collect($this->getKaryawan())
            ->firstWhere('id', $id);
    }

    /**
     * Semua unit (fallback ke daftar unit standar Yayasan bila MDM sementara kosong/offline).
     */
    public function getUnits(): array
    {
        $units = $this->getAllPages('units');

        return count($units) > 0 ? $units : array_values(self::DEFAULT_UNITS);
    }

    /**
     * Label kode atau nama unit standar berdasarkan unit_id.
     */
    public static function defaultUnitLabel(int $unitId, bool $codeOnly = false): ?string
    {
        $unit = self::DEFAULT_UNITS[$unitId] ?? null;
        if (!$unit) {
            return null;
        }

        return $codeOnly ? $unit['kode_unit'] : $unit['nama_unit'];
    }

    /**
     * Satu unit berdasarkan ID.
     */
    public function findUnit(int $id): ?array
    {
        return collect($this->getUnits())->firstWhere('id', $id);
    }

    /**
     * Ambil daftar unit dari cache saat environment testing atau langsung via MDM.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function getRoutingUnits(): \Illuminate\Support\Collection
    {
        return app()->environment('testing')
            ? collect(Cache::get('mdm:units:' . md5('[]'), []))
            : collect($this->getUnits());
    }

    /**
     * Petakan kode/nama jenjang unit (mis. kiriman Portal Wali Murid: PG, TK, SD, SMP, SMA,
     * BOARDING_SMP, BOARDING_SMA, UMUM) ke unit_id MDM yang sesuai.
     */
    public function resolveUnitIdByKode(?string $kodeUnit): ?int
    {
        $normalized = strtoupper((string) preg_replace('/[\s-]+/', '_', trim((string) $kodeUnit)));
        if ($normalized === '' || in_array($normalized, ['UMUM', 'YAYASAN', 'UMUM_/_YAYASAN'], true)) {
            return null;
        }

        $units = $this->getRoutingUnits();

        if ($units->isNotEmpty()) {
            $matchedId = $this->matchUnitIdFromCollection($units, $normalized);
            if ($matchedId !== null) {
                return $matchedId;
            }
        }

        return match ($normalized) {
            'PG', 'PLAYGROUP', 'PAUD' => 1,
            'TK'                      => 2,
            'SD'                      => 3,
            'SMP'                     => 4,
            'SMA'                     => 5,
            'BOARDING_SMP', 'BOARDING_SMA', 'BOARDING' => 6,
            'TPA'                     => 7,
            default                   => null,
        };
    }

    /**
     * Cari unit_id dari koleksi unit MDM berdasarkan kode/jenjang atau kata kunci nama unit.
     */
    private function matchUnitIdFromCollection(\Illuminate\Support\Collection $units, string $normalizedKode): ?int
    {
        $directCodes = match ($normalizedKode) {
            'PG', 'PLAYGROUP' => ['PG', 'PLAYGROUP'],
            'PAUD'            => ['PAUD', 'PG', 'PLAYGROUP', 'TK'],
            'BOARDING_SMP'    => ['BOARDING_SMP'],
            'BOARDING_SMA'    => ['BOARDING_SMA'],
            default           => [$normalizedKode],
        };

        $directMatch = $units->first(function ($u) use ($directCodes) {
            $kode = strtoupper((string) ($u['kode_unit'] ?? ''));
            $jenjang = strtoupper((string) ($u['jenjang'] ?? ''));

            return in_array($kode, $directCodes, true) || in_array($jenjang, $directCodes, true);
        });

        if ($directMatch && isset($directMatch['id'])) {
            return (int) $directMatch['id'];
        }

        if (in_array($normalizedKode, ['BOARDING_SMP', 'BOARDING_SMA', 'BOARDING'], true)) {
            $subPattern = $normalizedKode === 'BOARDING_SMP'
                ? 'smp'
                : ($normalizedKode === 'BOARDING_SMA' ? 'sma' : null);

            $specificBoarding = $subPattern
                ? $units->first(function ($u) use ($subPattern) {
                    $nama = mb_strtolower((string) ($u['nama_unit'] ?? ''));
                    return str_contains($nama, 'boarding') && str_contains($nama, $subPattern);
                })
                : null;

            $sharedBoarding = $specificBoarding ?: $units->first(function ($u) {
                $kode = strtoupper((string) ($u['kode_unit'] ?? $u['jenjang'] ?? ''));
                $nama = mb_strtolower((string) ($u['nama_unit'] ?? ''));
                return $kode === 'BOARDING' || str_contains($nama, 'boarding');
            });

            if ($sharedBoarding && isset($sharedBoarding['id'])) {
                return (int) $sharedBoarding['id'];
            }
        }

        $namePatterns = match ($normalizedKode) {
            'PG', 'PLAYGROUP' => ['/\bplaygroup\b/i', '/\bpg\b/i'],
            'PAUD'            => ['/\bpaud\b/i', '/\bplaygroup\b/i'],
            'TK'              => ['/\btk\b/i', '/taman\s+kanak/i'],
            'SD'              => ['/\bsd\b/i', '/sekolah\s+dasar/i'],
            'SMP'             => ['/\bsmp\b/i'],
            'SMA'             => ['/\bsma\b/i'],
            default           => [],
        };

        if ($namePatterns !== []) {
            $byName = $units->first(function ($u) use ($namePatterns, $normalizedKode) {
                $nama = (string) ($u['nama_unit'] ?? '');
                if (in_array($normalizedKode, ['SMP', 'SMA'], true) && str_contains(mb_strtolower($nama), 'boarding')) {
                    return false;
                }
                foreach ($namePatterns as $pattern) {
                    if (preg_match($pattern, $nama) === 1) {
                        return true;
                    }
                }
                return false;
            });

            if ($byName && isset($byName['id'])) {
                return (int) $byName['id'];
            }
        }

        return null;
    }

    /**
     * Memeriksa apakah unit_id merupakan unit Boarding School di MDM.
     */
    public function isBoardingUnit(?int $unitId): bool
    {
        if (!$unitId) {
            return false;
        }

        $units = $this->getRoutingUnits();

        if ($units->isNotEmpty()) {
            $target = $units->firstWhere('id', $unitId);
            if ($target) {
                return strtoupper((string) ($target['kode_unit'] ?? '')) === 'BOARDING'
                    || strtoupper((string) ($target['jenjang'] ?? '')) === 'BOARDING'
                    || str_contains(mb_strtolower((string) ($target['nama_unit'] ?? '')), 'boarding');
            }
        }

        return $unitId === 6;
    }

    /**
     * Mengembalikan daftar unit_id Kepala Sekolah yang berwenang menyetujui pengajuan unit tertentu.
     * - Playgroup, TK, SD, SMP, SMA: hanya Kepala Sekolah unit bersangkutan.
     * - Boarding School: disesuaikan cakupan Boarding ('smp' -> SMP, 'sma' -> SMA, 'smp_sma'/null -> SMP & SMA).
     *
     * @return int[]
     */
    public function getApproverUnitIdsFor(?int $unitId, ?string $cakupanBoarding = null): array
    {
        if (!$unitId) {
            return [];
        }

        $units = $this->getRoutingUnits();

        if ($this->isBoardingUnit($unitId)) {
            $wantedKodes = match ($cakupanBoarding) {
                'smp'   => ['SMP'],
                'sma'   => ['SMA'],
                default => ['SMP', 'SMA'],
            };

            if ($units->isNotEmpty()) {
                $ids = $units->filter(function ($u) use ($wantedKodes) {
                    $kode = strtoupper((string) ($u['kode_unit'] ?? $u['jenjang'] ?? ''));
                    return in_array($kode, $wantedKodes, true);
                })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

                if (!empty($ids)) {
                    return $ids;
                }
            }

            return match ($cakupanBoarding) {
                'smp'   => [4],
                'sma'   => [5],
                default => [4, 5],
            };
        }

        return [$unitId];
    }

    /**
     * Daftar unit_id yang berada di bawah pengawasan seorang Kepala Sekolah (termasuk Boarding untuk Kepsek SMP & SMA).
     *
     * @return int[]
     */
    public function getSupervisedUnitIdsFor(?int $unitId): array
    {
        if (!$unitId) {
            return [];
        }

        $units = $this->getRoutingUnits();

        if ($units->isNotEmpty()) {
            $own = $units->firstWhere('id', $unitId);
            $kodeOwn = strtoupper((string) ($own['kode_unit'] ?? $own['jenjang'] ?? ''));

            if (in_array($kodeOwn, ['SMP', 'SMA'], true)) {
                $boardingIds = $units->filter(function ($u) {
                    $kode = strtoupper((string) ($u['kode_unit'] ?? $u['jenjang'] ?? ''));
                    return $kode === 'BOARDING' || str_contains(mb_strtolower((string) ($u['nama_unit'] ?? '')), 'boarding');
                })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

                return array_values(array_unique(array_merge([$unitId], $boardingIds)));
            }

            return [$unitId];
        }

        // Fallback saat MDM offline / testing terisolasi (Unit 4 SMP & Unit 5 SMA turut mengawasi Unit 6 Boarding)
        return in_array($unitId, [4, 5], true) ? [$unitId, 6] : [$unitId];
    }

    // ─── Vendor / Mitra & Media (dari MDM) ─────────────────────

    /**
     * Semua vendor/mitra dari MDM.
     */
    public function getVendors(?string $kategori = null): array
    {
        $all = $this->getAllPages('vendor');
        if ($kategori) {
            $all = collect($all)->filter(function ($item) use ($kategori) {
                return strcasecmp($item['kategori'] ?? '', $kategori) === 0;
            })->values()->all();
        }
        return $all;
    }

    /**
     * Cari satu vendor berdasarkan ID.
     */
    public function findVendor(int $id): ?array
    {
        return collect($this->getVendors())->firstWhere('id', $id);
    }

    /**
     * Tambah data vendor / mitra baru ke MDM.
     */
    public function createVendor(array $data): array
    {
        $response = Http::acceptJson()
            ->withToken($this->token)
            ->timeout(10)
            ->post("{$this->baseUrl}/vendor", $data);

        $this->forgetCache('vendor');

        if (!$response->successful()) {
            throw new \RuntimeException($response->json('message') ?? 'Gagal menyimpan vendor ke MDM.');
        }

        return $response->json('data') ?? $response->json();
    }

    /**
     * Hapus vendor dari MDM.
     */
    public function deleteVendor(int $id): bool
    {
        $response = Http::acceptJson()
            ->withToken($this->token)
            ->timeout(10)
            ->delete("{$this->baseUrl}/vendor/{$id}");

        $this->forgetCache('vendor');

        return $response->successful();
    }

    // ─── Stakeholder (gabungan OrangTua + Siswa + pihak lain) ─

    /**
     * Semua stakeholder yang dapat digunakan oleh Modul Humas.
     * Mengembalikan koleksi dengan field standar:
     *   id, tipe (orang_tua|siswa), nama, unit_ids, unit_id, email, telepon
     */
    public function getStakeholders(?int $unitId = null): array
    {
        $siswaRaw = $this->getSiswa();
        $siswaByParent = collect($siswaRaw)->groupBy('orang_tua_id');

        $orangTua = collect($this->getOrangTua())->map(
            fn ($item) => $this->normalizeOrangTua($item, $siswaByParent->get($item['id'] ?? null, collect())->all())
        );
        $siswa = collect($siswaRaw)->map(fn ($item) => $this->normalizeSiswa($item));

        $all = $orangTua->merge($siswa);

        if ($unitId !== null) {
            $all = $all->filter(fn($item) =>
                in_array($unitId, $item['unit_ids'] ?? []) ||
                ($item['unit_id'] ?? null) == $unitId
            );
        }

        return $all->values()->all();
    }

    /**
     * Cari satu stakeholder (orang_tua atau siswa) berdasarkan tipe + ID.
     */
    public function findStakeholder(string $tipe, int $id): ?array
    {
        if ($tipe === 'orang_tua') {
            $item = collect($this->getOrangTua())->firstWhere('id', $id);
            if (!$item) {
                return null;
            }

            $anak = collect($this->getSiswa())
                ->where('orang_tua_id', $id)
                ->values()
                ->all();

            return $this->normalizeOrangTua($item, $anak);
        }

        if ($tipe === 'siswa') {
            $item = collect($this->getSiswa())->firstWhere('id', $id);
            return $item ? $this->normalizeSiswa($item) : null;
        }

        return null;
    }

    // ─── Normalizers ─────────────────────────────────────────

    private function normalizeOrangTua(array $item, array $anak = []): array
    {
        // MDM tidak mengirim daftar siswa di payload orang tua.
        // Unit diambil dari siswa yang orang_tua_id-nya sama, atau dari relasi siswa bila ada.
        $sumberAnak = $anak !== [] ? $anak : ($item['siswa'] ?? []);
        $unitIds = collect($sumberAnak)
            ->pluck('unit_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'id'       => $item['id'],
            'tipe'     => 'orang_tua',
            'label'    => 'Orang Tua / Wali',
            'nama'     => $this->namaOrangTua($item),
            'email'    => $item['email'] ?? null,
            'telepon'  => $item['telepon'] ?? $item['no_hp'] ?? null,
            'unit_id'  => $unitIds[0] ?? null,
            'unit_ids' => $unitIds,
            'detail'   => $item,
        ];
    }

    private function namaOrangTua(array $item): string
    {
        if (!empty($item['nama_wali'])) {
            return $item['nama_wali'];
        }

        if (!empty($item['nama'])) {
            return $item['nama'];
        }

        if (!empty($item['name'])) {
            return $item['name'];
        }

        $parts = array_values(array_filter([
            $item['nama_ayah'] ?? null,
            $item['nama_ibu'] ?? null,
        ]));

        return $parts !== [] ? implode(' & ', $parts) : '(Tanpa Nama)';
    }

    private function normalizeSiswa(array $item): array
    {
        $orangTua = $item['orang_tua'] ?? [];

        return [
            'id'       => $item['id'],
            'tipe'     => 'siswa',
            'label'    => 'Siswa',
            'nama'     => $item['nama_lengkap']
                ?? $item['nama_panggilan']
                ?? $item['nama']
                ?? $item['name']
                ?? '(Tanpa Nama)',
            'email'    => $item['email'] ?? ($orangTua['email'] ?? null),
            'telepon'  => $item['no_hp'] ?? $item['telepon'] ?? ($orangTua['telepon'] ?? null),
            'unit_id'  => $item['unit_id'] ?? null,
            'unit_ids' => array_filter([$item['unit_id'] ?? null]),
            'detail'   => $item,
        ];
    }

    // ─── Health check ─────────────────────────────────────────

    /**
     * Cek apakah MDM sedang dapat dihubungi.
     */
    public function isAvailable(): bool
    {
        try {
            $r = Http::acceptJson()
                ->withToken($this->token)
                ->timeout(5)
                ->get("{$this->baseUrl}/units", ['page' => 1]);
            return $r->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
