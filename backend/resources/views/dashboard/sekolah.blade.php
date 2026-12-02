<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard Humas Sekolah') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Kartu Sambutan -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6 p-6 border-l-4 border-green-600">
                <h3 class="text-lg font-medium text-gray-900">Selamat datang, {{ auth()->user()->name }}!</h3>
                <p class="text-sm text-gray-600 mt-1">Anda login sebagai <strong>Humas Sekolah</strong>. Fokus pada pengelolaan informasi stakeholder unit Anda.</p>
            </div>

            <!-- Kartu Statistik -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500 uppercase">Total Stakeholder Terdaftar</div>
                    <div class="mt-2 text-3xl font-bold text-green-600">{{ $totalOrangTua }}</div>
                    <div class="mt-2 text-xs text-gray-500">Data orang tua/wali aktif</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500 uppercase">Status Unit</div>
                    <div class="mt-2 text-3xl font-bold text-indigo-600">Normal</div>
                    <div class="mt-2 text-xs text-gray-500">Sistem siap digunakan</div>
                </div>
            </div>

            <!-- Tombol Navigasi Cepat -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h4 class="font-semibold text-gray-800 mb-4">Akses Cepat</h4>
                <a href="{{ route('stakeholder.index') }}" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700">
                    Lihat Data Stakeholder
                </a>
            </div>
        </div>
    </div>
</x-app-layout>