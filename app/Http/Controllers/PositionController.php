<?php

namespace App\Http\Controllers;

use App\Http\Requests\PositionRequest;
use App\Models\Position;
use App\Support\PositionTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\View\View;

#[Authorize('ViewAny:Position', only: ['index'])]
#[Authorize('Create:Position', only: ['store'])]
#[Authorize('Update:Position', only: ['update'])]
#[Authorize('Delete:Position', only: ['destroy'])]
class PositionController extends Controller
{
    /** Baris per halaman di daftar master data. */
    public function index(Request $request): View
    {
        $table = new PositionTable($request, Position::query());

        return view('setting.position.index', [
            'title' => 'Posisi',
            'active' => 'setting',
            'table' => $table,
            'records' => $table->rows(),
        ]);
    }

    public function store(PositionRequest $request): RedirectResponse
    {
        Position::create($request->validated());

        return to_route('position.index')->with('success', 'Berhasil menambahkan posisi');
    }

    public function update(PositionRequest $request, Position $position): RedirectResponse
    {
        $position->update($request->validated());

        return to_route('position.index')->with('success', 'Berhasil mengubah posisi');
    }

    public function destroy(Position $position): RedirectResponse
    {
        $position->delete();

        return to_route('position.index')->with('success', 'Berhasil menghapus posisi');
    }
}
