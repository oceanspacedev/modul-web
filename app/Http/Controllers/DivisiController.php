<?php

namespace App\Http\Controllers;

use App\Http\Requests\DivisiRequest;
use App\Models\Area;
use App\Models\Divisi;
use App\Models\User;
use App\Support\DivisiTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisiController extends Controller
{
    public function index(Request $request): View
    {
        $areas = Area::orderBy('name')->get();
        $table = new DivisiTable($request, Divisi::with(['area', 'manager'])->withCount('users'), $areas);

        return view('setting.divisi.index', [
            'title' => 'Divisi',
            'active' => 'setting',
            'table' => $table,
            'divisis' => $table->rows(),
            'areas' => $areas,
            'managers' => User::orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
        ]);
    }

    public function store(DivisiRequest $request): RedirectResponse
    {
        Divisi::create($request->validated());

        return to_route('divisi.index')->with('success', 'Berhasil menambahkan divisi');
    }

    public function edit(Divisi $divisi): View
    {
        return view('setting.divisi.edit', [
            'title' => 'Divisi',
            'active' => 'setting',
            'divisi' => $divisi,
            'areas' => Area::orderBy('name')->get(),
            'managers' => User::orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
        ]);
    }

    public function update(DivisiRequest $request, Divisi $divisi): RedirectResponse
    {
        $divisi->update($request->validated());

        return to_route('divisi.index')->with('success', 'Berhasil mengubah divisi');
    }

    public function destroy(Divisi $divisi): RedirectResponse
    {
        $divisi->delete();

        return to_route('divisi.index')->with('success', 'Berhasil menghapus divisi');
    }
}
