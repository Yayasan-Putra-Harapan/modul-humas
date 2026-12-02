
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Data Interaksi
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            <div class="flex justify-between items-center mb-4">
                <div>
                    <h3 class="text-lg font-semibold">Daftar Interaksi</h3>
                    <p class="text-sm text-gray-500">
                        Kelola dan pantau riwayat interaksi stakeholder.
                    </p>
                </div>

                <a href="{{ route('interaksi.create') }}"
                   class="px-4 py-2 bg-blue-600 text-white rounded-md">
                    + Tambah Interaksi
                </a>
            </div>

            @if (session('success'))
                <div class="mb-4 p-3 bg-green-100 text-green-700 rounded">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg overflow-hidden">
                <div class="p-4 overflow-x-auto">
                    <table class="min-w-full border">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="p-3 border">No.</th>
                                <th class="p-3 border">Tanggal</th>
                                <th class="p-3 border">Jenis Interaksi</th>
                                <th class="p-3 border">Topik</th>
                                <th class="p-3 border">Sumber</th>
                                <th class="p-3 border">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($interaksi as $item)
                                <tr>
                                    <td class="p-3 border">
                                        {{ $loop->iteration + ($interaksi->currentPage() - 1) * $interaksi->perPage() }}
                                    </td>
                                    <td class="p-3 border">
                                        {{ $item->tanggal_interaksi }}
                                    </td>
                                    <td class="p-3 border">
                                        {{ $item->jenis_interaksi }}
                                    </td>
                                    <td class="p-3 border">
                                        {{ $item->topik_interaksi }}
                                    </td>
                                    <td class="p-3 border">
                                        {{ $item->sumber_interaksi }}
                                    </td>
                                    <td class="p-3 border whitespace-nowrap">
                                        <a href="{{ route('interaksi.show', $item->id) }}"
                                           class="text-blue-600">Detail</a>

                                        <a href="{{ route('interaksi.edit', $item->id) }}"
                                           class="text-yellow-600 ml-2">Edit</a>

                                        <form action="{{ route('interaksi.destroy', $item->id) }}"
                                              method="POST"
                                              class="inline"
                                              onsubmit="return confirm('Yakin ingin menghapus data ini?')">
                                            @csrf
                                            @method('DELETE')

                                            <button type="submit"
                                                    class="text-red-600 ml-2">
                                                Hapus
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="p-4 text-center text-gray-500">
                                        Belum ada data interaksi.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="mt-4">
                        {{ $interaksi->links() }}
                    </div>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
