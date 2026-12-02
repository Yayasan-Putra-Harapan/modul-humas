<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Data Stakeholder — Orang Tua/Wali
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                @if(empty($data))
                    <p>Belum ada data, atau gagal mengambil data dari API.</p>
                @else
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b">
                                <th class="p-2">Nama Ayah</th>
                                <th class="p-2">Nama Ibu</th>
                                <th class="p-2">Nama Wali</th>
                                <th class="p-2">Telepon</th>
                                <th class="p-2">Alamat</th>
                                <th class="p-2">Jumlah Siswa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($data as $item)
                                <tr class="border-b">
                                    <td class="p-2">{{ $item['nama_ayah'] ?? '-' }}</td>
                                    <td class="p-2">{{ $item['nama_ibu'] ?? '-' }}</td>
                                    <td class="p-2">{{ $item['nama_wali'] ?? '-' }}</td>
                                    <td class="p-2">{{ $item['telepon'] ?? '-' }}</td>
                                    <td class="p-2">{{ $item['alamat'] ?? '-' }}</td>
                                    <td class="p-2">{{ $item['total_siswa'] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>