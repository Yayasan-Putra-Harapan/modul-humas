<?php

namespace App\Http\Controllers;

use App\Models\Interaksi;
use Illuminate\Http\Request;

class InteraksiController extends Controller
{
    public function index()
    {
        $interaksi = Interaksi::latest()->paginate(10);

        return view('interaksi.index', compact('interaksi'));
    }

    public function create()
    {
        return view('interaksi.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'master_stakeholder_id' => 'nullable|integer',
            'master_user_id' => 'required|integer',
            'tanggal_interaksi' => 'required|date',
            'jenis_interaksi' => 'required|string|max:100',
            'topik_interaksi' => 'required|string',
            'deskripsi' => 'nullable|string',
            'sumber_interaksi' => 'required|string|max:100',
        ]);

        Interaksi::create($validated);

        return redirect()
            ->route('interaksi.index')
            ->with('success', 'Data interaksi berhasil ditambahkan.');
    }

    public function show(Interaksi $interaksi)
    {
        $interaksi->load('masukan');

        return view('interaksi.show', compact('interaksi'));
    }

    public function edit(Interaksi $interaksi)
    {
        return view('interaksi.edit', compact('interaksi'));
    }

    public function update(Request $request, Interaksi $interaksi)
    {
        $validated = $request->validate([
            'master_stakeholder_id' => 'nullable|integer',
            'master_user_id' => 'required|integer',
            'tanggal_interaksi' => 'required|date',
            'jenis_interaksi' => 'required|string|max:100',
            'topik_interaksi' => 'required|string',
            'deskripsi' => 'nullable|string',
            'sumber_interaksi' => 'required|string|max:100',
        ]);

        $interaksi->update($validated);

        return redirect()
            ->route('interaksi.index')
            ->with('success', 'Data interaksi berhasil diperbarui.');
    }

    public function destroy(Interaksi $interaksi)
    {
        $interaksi->delete();

        return redirect()
            ->route('interaksi.index')
            ->with('success', 'Data interaksi berhasil dihapus.');
    }
}
