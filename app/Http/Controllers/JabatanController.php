<?php

namespace App\Http\Controllers;

use App\Http\Requests\JabatanRequest;
use App\Models\Document;
use App\Models\Jabatan;
use App\Models\User;
use App\Support\JabatanTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\View\View;

/**
 * Master Jabatan: jabatan karyawan di perusahaan (STAFF, TEAM LEADER, ...), disinkronkan dari DnD. Dipakai untuk
 * sasaran dokumen dan modul, approval line, dan rekap. Jabatan tidak membawa hak akses; itu urusan Peran & Hak Akses.
 */
#[Authorize('ViewAny:Jabatan', only: ['index'])]
#[Authorize('Create:Jabatan', only: ['store'])]
#[Authorize('Update:Jabatan', only: ['update'])]
#[Authorize('Delete:Jabatan', only: ['destroy'])]
class JabatanController extends Controller
{
    public function index(Request $request): View
    {
        $table = new JabatanTable($request);

        return view('setting.jabatan.index', [
            'title' => 'Jabatan',
            'active' => 'setting',
            'table' => $table,
            'records' => $table->rows(),
        ]);
    }

    public function store(JabatanRequest $request): RedirectResponse
    {
        Jabatan::create($request->validated());

        return to_route('jabatan.index')->with('success', 'Berhasil menambahkan jabatan');
    }

    public function update(JabatanRequest $request, Jabatan $jabatan): RedirectResponse
    {
        // Nama jabatan bawaan dipakai sinkronisasi DnD dan aturan approval line, jadi tidak boleh diganti.
        if ($jabatan->isBuiltIn() && $request->validated('name') !== $jabatan->name) {
            return to_route('jabatan.index')->with('error', "Nama jabatan bawaan {$jabatan->name} tidak dapat diubah.");
        }

        $jabatan->update($request->validated());

        return to_route('jabatan.index')->with('success', 'Berhasil mengubah jabatan');
    }

    public function destroy(Jabatan $jabatan): RedirectResponse
    {
        if ($jabatan->isBuiltIn()) {
            return back()->with('error', "Jabatan bawaan {$jabatan->name} tidak dapat dihapus.");
        }

        // Termasuk karyawan yang diarsipkan dan dokumen yang dihapus: keduanya bisa dipulihkan.
        $users = User::withTrashed()->where('jabatan_id', $jabatan->id)->count();
        if ($users > 0) {
            return back()->with('error', "Jabatan {$jabatan->name} masih dipakai {$users} karyawan. Pindahkan mereka ke jabatan lain terlebih dahulu.");
        }

        if (Document::withTrashed()->where('jabatan_id', $jabatan->id)->exists()) {
            return back()->with('error', "Jabatan {$jabatan->name} masih menjadi sasaran dokumen modul.");
        }

        $jabatan->delete();

        return to_route('jabatan.index')->with('success', 'Berhasil menghapus jabatan');
    }
}
