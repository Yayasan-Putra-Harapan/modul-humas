
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Tambah Interaksi
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">

            <div class="bg-white shadow-sm rounded-lg p-6">

                <form action="{{ route('interaksi.store') }}" method="POST">
                    @csrf

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            ID Stakeholder
                        </label>
                        <input type="number"
                               name="master_stakeholder_id"
                               value="{{ old('master_stakeholder_id') }}"
                               class="w-full border-gray-300 rounded-md"
                               placeholder="Masukkan ID stakeholder (opsional)">

                        @error('master_stakeholder_id')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            ID Petugas Humas
                        </label>
                        <input type="number"
                               name="master_user_id"
                               value="{{ old('master_user_id', 1) }}"
                               required
                               class="w-full border-gray-300 rounded-md">

                        @error('master_user_id')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            Tanggal Interaksi
                        </label>
                        <input type="datetime-local"
                               name="tanggal_interaksi"
                               value="{{ old('tanggal_interaksi') }}"
                               required
                               class="w-full border-gray-300 rounded-md">

                        @error('tanggal_interaksi')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            Jenis Interaksi
                        </label>
                        <select name="jenis_interaksi"
                                required
                                class="w-full border-gray-300 rounded-md">
                            <option value="">Pilih jenis interaksi</option>
                            @foreach (['Konsultasi', 'Pertemuan', 'Koordinasi', 'Kunjungan', 'Komunikasi'] as $jenis)
                                <option value="{{ $jenis }}"
                                    {{ old('jenis_interaksi') == $jenis ? 'selected' : '' }}>
                                    {{ $jenis }}
                                </option>
                            @endforeach
                        </select>

                        @error('jenis_interaksi')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            Topik Interaksi
                        </label>
                        <input type="text"
                               name="topik_interaksi"
                               value="{{ old('topik_interaksi') }}"
                               required
                               class="w-full border-gray-300 rounded-md"
                               placeholder="Contoh: Konsultasi PPDB">

                        @error('topik_interaksi')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="block font-medium mb-2">
                            Deskripsi
                        </label>
                        <textarea name="deskripsi"
                                  rows="4"
                                  class="w-full border-gray-300 rounded-md"
                                  placeholder="Jelaskan aktivitas interaksi">{{ old('deskripsi') }}</textarea>

                        @error('deskripsi')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mb-6">
                        <label class="block font-medium mb-2">
                            Sumber Interaksi
                        </label>
                        <select name="sumber_interaksi"
                                required
                                class="w-full border-gray-300 rounded-md">
                            <option value="">Pilih sumber interaksi</option>
                            @foreach (['Tatap Muka', 'WhatsApp', 'Telepon', 'Media Sosial', 'Email', 'Modul Wali Murid', 'Lainnya'] as $sumber)
                                <option value="{{ $sumber }}"
                                    {{ old('sumber_interaksi') == $sumber ? 'selected' : '' }}>
                                    {{ $sumber }}
                                </option>
                            @endforeach
                        </select>

                        @error('sumber_interaksi')
                            <p class="text-red-600 text-sm">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3">
                        <a href="{{ route('interaksi.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-md">
                            Batal
                        </a>

                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white rounded-md">
                            Simpan Interaksi
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</x-app-layout>

