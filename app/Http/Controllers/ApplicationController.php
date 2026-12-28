<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplicationRequest;
use App\Models\Application;
use App\Support\ApplicationTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\View\View;

/**
 * Master Aplikasi: aplikasi yang memakai video dari sini. Lihat Application untuk cara aplikasi tersambung.
 */
#[Authorize('ViewAny:Application', only: ['index'])]
#[Authorize('Create:Application', only: ['store'])]
#[Authorize('Update:Application', only: ['update'])]
#[Authorize('Delete:Application', only: ['destroy'])]
class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $table = new ApplicationTable($request);

        return view('setting.application.index', [
            'title' => 'Aplikasi',
            'active' => 'setting',
            'table' => $table,
            'applications' => $table->rows(),
        ]);
    }

    public function store(ApplicationRequest $request): RedirectResponse
    {
        Application::create($request->validated());

        return to_route('application.index')->with('success', 'Berhasil menambahkan aplikasi');
    }

    public function update(ApplicationRequest $request, Application $application): RedirectResponse
    {
        $application->update($request->validated());

        return to_route('application.index')->with('success', 'Berhasil mengubah aplikasi');
    }

    public function destroy(Application $application): RedirectResponse
    {
        $videos = $application->videos()->count();
        if ($videos > 0) {
            return to_route('application.index')->with('error', "Aplikasi {$application->name} masih punya {$videos} video. Nonaktifkan saja, atau lepas dulu dari videonya.");
        }

        $application->delete();

        return to_route('application.index')->with('success', 'Berhasil menghapus aplikasi');
    }
}
