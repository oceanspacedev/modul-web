<?php

namespace App\Http\Controllers;

use App\Support\UserGuide;
use Illuminate\View\View;

/**
 * Panduan Penggunaan: video cara pakai tiap menu dalam satu halaman, bisa dicari per nama menu (isi dari
 * App\Support\UserGuide).
 */
class GuideController extends Controller
{
    public function index(): View
    {
        return view('panduan.index', [
            'active' => 'panduan',
            'title' => 'Panduan Penggunaan',
            'groups' => UserGuide::GROUPS,
            'menus' => UserGuide::menus(),
            'faq' => UserGuide::faq(),
        ]);
    }
}
