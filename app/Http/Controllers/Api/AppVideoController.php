<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Video panduan untuk aplikasi yang memutarnya sendiri, mis. menu Bantuan di SAM App. Publik seperti Galeri Video, jadi
 * panduan tetap bisa dibuka saat server aplikasinya sendiri sedang gangguan. Kode yang tidak dikenal atau dinonaktifkan
 * dijawab daftar kosong, supaya perubahan di sini tidak menjadi galat di aplikasi yang sudah terpasang.
 */
class AppVideoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['app' => ['required', 'string', 'max:40']]);

        $videos = Application::active()->where('code', $data['app'])->first()?->orderedVideos()->playableInApp()->get();

        return response()->json([
            'data' => collect($videos)->map(fn (Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'cover_url' => $video->thumbnail_url,
                'video_url' => $video->video_url,
            ]),
        ]);
    }
}
