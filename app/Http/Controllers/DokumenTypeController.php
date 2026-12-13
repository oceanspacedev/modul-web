<?php

namespace App\Http\Controllers;

use App\Http\Requests\DokumenTypeRequest;
use App\Models\DokumenType;
use App\Support\DokumenTypeTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\View\View;

#[Authorize('ViewAny:DokumenType', only: ['index'])]
#[Authorize('Create:DokumenType', only: ['store'])]
#[Authorize('Update:DokumenType', only: ['update'])]
#[Authorize('Delete:DokumenType', only: ['destroy'])]
class DokumenTypeController extends Controller
{
    /** Baris per halaman di daftar master data. */
    public function index(Request $request): View
    {
        $table = new DokumenTypeTable($request, DokumenType::query());

        return view('setting.dokumentype.index', [
            'title' => 'Tipe Dokumen',
            'active' => 'setting',
            'table' => $table,
            'records' => $table->rows(),
        ]);
    }

    public function store(DokumenTypeRequest $request): RedirectResponse
    {
        DokumenType::create($request->validated());

        return to_route('dokumentype.index')->with('success', 'Berhasil menambahkan tipe dokumen');
    }

    public function update(DokumenTypeRequest $request, DokumenType $dokumentype): RedirectResponse
    {
        $dokumentype->update($request->validated());

        return to_route('dokumentype.index')->with('success', 'Berhasil mengubah tipe dokumen');
    }

    public function destroy(DokumenType $dokumentype): RedirectResponse
    {
        $dokumentype->delete();

        return to_route('dokumentype.index')->with('success', 'Berhasil menghapus tipe dokumen');
    }
}
