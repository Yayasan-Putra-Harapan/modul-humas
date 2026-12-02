<?php

namespace App\Http\Controllers;

use App\Services\MasterDataService;

class StakeholderController extends Controller
{
    protected MasterDataService $masterData;

    public function __construct(MasterDataService $masterData)
    {
        $this->masterData = $masterData;
    }

    public function orangTua()
{
    $data = $this->masterData->getOrangTua();
    $siswa = $this->masterData->getSiswa();

    return view('stakeholder.orang-tua', compact('data', 'siswa'));
}
}