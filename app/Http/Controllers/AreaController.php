<?php

namespace App\Http\Controllers;

use App\Http\Requests\AreaRequest;
use App\Models\Area;
use App\Support\AreaTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\View\View;

#[Authorize('ViewAny:Area', only: ['index'])]
#[Authorize('Create:Area', only: ['store'])]
#[Authorize('Update:Area', only: ['update'])]
#[Authorize('Delete:Area', only: ['destroy'])]
class AreaController extends Controller
{
    /** Baris per halaman di daftar master data. */
    public function index(Request $request): View
    {
        $table = new AreaTable($request, Area::query());

        return view('setting.area.index', [
            'title' => 'Area',
            'active' => 'setting',
            'table' => $table,
            'records' => $table->rows(),
        ]);
    }

    public function store(AreaRequest $request): RedirectResponse
    {
        Area::create($request->validated());

        return to_route('area.index')->with('success', 'Berhasil menambahkan area');
    }

    public function update(AreaRequest $request, Area $area): RedirectResponse
    {
        $area->update($request->validated());

        return to_route('area.index')->with('success', 'Berhasil mengubah area');
    }

    public function destroy(Area $area): RedirectResponse
    {
        // Area tidak memakai soft delete; karyawan tidak boleh ditinggalkan tanpa badan usaha.
        if ($area->users()->withTrashed()->exists()) {
            return to_route('area.index')->with('error', 'Area masih dipakai karyawan, pindahkan karyawannya terlebih dahulu');
        }

        $area->delete();

        return to_route('area.index')->with('success', 'Berhasil menghapus area');
    }
}
