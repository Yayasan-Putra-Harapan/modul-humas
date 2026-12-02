<?php

namespace App\Http\Controllers;

use App\Services\MasterDataService;

class DashboardController extends Controller
{
    protected MasterDataService $masterData;

    public function __construct(MasterDataService $masterData)
    {
        $this->masterData = $masterData;
    }

    public function index()
    {
        $user = auth()->user();

        // Ambil data ringkasan dari API untuk statistik dashboard.
        $orangTua = $this->masterData->getOrangTua();
        $totalOrangTua = count($orangTua);

        // Cabang tampilan berdasarkan role Spatie.
        if ($user->hasRole('humas_yayasan')) {
            return view('dashboard.yayasan', compact('totalOrangTua'));
        }

        return view('dashboard.sekolah', compact('totalOrangTua'));
    }
}
