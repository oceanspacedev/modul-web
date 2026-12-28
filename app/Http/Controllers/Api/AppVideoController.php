<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Video panduan untuk menu Bantuan di aplikasi HP (SAM dan WMS). Publik seperti Galeri Video, jadi panduan tetap bisa
 * dibuka saat server aplikasinya sendiri sedang gangguan.
 */
class AppVideoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'app' => ['required', 'string', Rule::in(array_keys(Video::APPS))],
        ]);

        return response()->json([
            'data' => Video::forApp($data['app'])->latest()->latest('id')->get()->map(fn (Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'cover_url' => $video->thumbnail_url,
                'video_url' => $video->video_url,
            ]),
        ]);
    }
}
