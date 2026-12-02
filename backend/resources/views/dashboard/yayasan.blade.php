<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard Humas Yayasan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Kartu Sambutan -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6 p-6 border-l-4 border-indigo-600">
                <h3 class="text-lg font-medium text-gray-900">Selamat datang, {{ auth()->user()->name }}!</h3>
                <p class="text-sm text-gray-600 mt-1">Anda login sebagai <strong>Humas Yayasan</strong>. Anda dapat memantau data lintas unit sekolah secara terpusat.</p>
            </div>

            <!-- Kartu Statistik -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500 uppercase">Total Orang Tua/Wali (API)</div>
                    <div class="mt-2 text-3xl font-bold text-indigo-600">{{ $totalOrangTua }}</div>
                    <div class="mt-2 text-xs text-gray-500">Tersinkronisasi dari sistem master</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500 uppercase">Cakupan Unit</div>
                    <div class="mt-2 text-3xl font-bold text-green-600">Lintas Unit</div>
                    <div class="mt-2 text-xs text-gray-500">SD, SMP, dan SMA Yayasan</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500 uppercase">Status Koneksi API</div>
                    <div class="mt-2 text-3xl font-bold text-blue-600">Connected</div>
                    <div class="mt-2 text-xs text-gray-500">gevano.my.id aktif</div>
                </div>
            </div>

            <!-- Tombol Navigasi Cepat -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h4 class="font-semibold text-gray-800 mb-4">Akses Cepat</h4>
                <a href="{{ route('stakeholder.index') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700">
                    Kelola Data Stakeholder
                </a>
            </div>
        </div>
    </div>
</x-app-layout>