<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Aplikasi yang memakai video dari sini (SAM App, DnD, ...). Kodenya adalah penghubungnya: aplikasi HP membaca
 * /api/videos?app=<kode> dan aplikasi web membuka /video?app=<kode>, jadi kode tidak berubah setelah dibuat. Nama dan
 * domainnya boleh berubah kapan saja.
 */
class Application extends Model
{
    protected $fillable = ['code', 'name', 'url', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<Video, $this> */
    public function videos(): BelongsToMany
    {
        return $this->belongsToMany(Video::class);
    }

    /**
     * Videonya menurut urutan yang disimpan admin. Yang belum diurutkan (video baru) di belakang, menurut urutan unggah.
     *
     * @return BelongsToMany<Video, $this>
     */
    public function orderedVideos(): BelongsToMany
    {
        return $this->videos()->orderByRaw('application_video.position is null')
            ->orderBy('application_video.position')->orderBy('videos.id');
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Alamat halaman videonya, yang dipasang sebagai link di aplikasi itu. */
    public function guideUrl(): string
    {
        return route('video.index', ['app' => $this->code]);
    }
}
