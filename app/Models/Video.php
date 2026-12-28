<?php

namespace App\Models;

use App\Support\StorageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Video extends Model
{
    use HasFactory;

    protected $fillable = [
        'training_id',
        'title',
        'description',
        'video_type',
        'video_file',
        'video_link',
        'thumbnail',
        'duration',
        'file_size',
        'views_count',
    ];

    /**
     * Aplikasi yang menampilkan video ini sebagai panduan.
     *
     * @return BelongsToMany<Application, $this>
     */
    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class)->orderBy('name');
    }

    /**
     * Video panduan milik aplikasi berkode itu; kosong bila aplikasinya tidak dikenal atau dinonaktifkan.
     */
    public function scopeForApp(Builder $query, string $code): void
    {
        $query->whereHas('applications', fn (Builder $application) => $application->active()->where('code', $code));
    }

    /**
     * Video yang bisa diputar di dalam aplikasi HP: file yang diunggah (link tidak bisa diputar di sana) dan tanpa
     * kuis aktif (video ber-kuis butuh login, lihat VideoController::show).
     */
    public function scopePlayableInApp(Builder $query): void
    {
        $query->where('video_type', 'file')
            ->whereNotNull('video_file')
            ->whereDoesntHave('quizModule', fn (Builder $quiz) => $quiz->where('is_published', true));
    }

    /**
     * Associated training session (optional).
     */
    public function training()
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    /**
     * Top-level comments on this video.
     */
    public function comments()
    {
        return $this->hasMany(VideoComment::class, 'video_id')->whereNull('parent_id')->latest();
    }

    /**
     * All comments including replies.
     */
    public function allComments()
    {
        return $this->hasMany(VideoComment::class, 'video_id');
    }

    /**
     * Check if video is from external link.
     */
    public function isLink()
    {
        return $this->video_type === 'link';
    }

    /**
     * Check if video is uploaded file.
     */
    public function isFile()
    {
        return $this->video_type === 'file';
    }

    /**
     * Get playback URL (storage asset or raw link).
     */
    public function getVideoUrlAttribute()
    {
        if ($this->video_type === 'file') {
            return $this->video_file ? StorageUrl::for($this->video_file) : '';
        }

        return $this->video_link ?: '';
    }

    /**
     * YouTube video ID of a link video (standard, short, embed, shorts URLs), or null.
     */
    public function youtubeId(): ?string
    {
        if ($this->video_type !== 'link' || empty($this->video_link)) {
            return null;
        }

        if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/|youtube\.com\/shorts\/)([^"&?\/ ]{11})/i', trim($this->video_link), $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Get Embed URL for iframes (YouTube, Google Drive, Vimeo).
     */
    public function getEmbedUrlAttribute()
    {
        if ($this->video_type !== 'link' || empty($this->video_link)) {
            return null;
        }

        $url = trim($this->video_link);

        // 1. YouTube (Standard, Short, Embed, Shorts)
        if ($youtubeId = $this->youtubeId()) {
            return "https://www.youtube.com/embed/{$youtubeId}?autoplay=1&rel=0";
        }

        // 2. Google Drive
        if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/i', $url, $matches)) {
            $driveId = $matches[1];

            return "https://drive.google.com/file/d/{$driveId}/preview";
        }

        // 3. Vimeo
        if (preg_match('/vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|video\/|)(\d+)/i', $url, $matches)) {
            $vimeoId = end($matches);

            return "https://player.vimeo.com/video/{$vimeoId}?autoplay=1";
        }

        return $url;
    }

    /**
     * Check if link can be embedded via iframe.
     */
    public function isEmbeddable()
    {
        if ($this->video_type !== 'link' || empty($this->video_link)) {
            return false;
        }

        $url = strtolower($this->video_link);

        return str_contains($url, 'youtube.com') ||
               str_contains($url, 'youtu.be') ||
               str_contains($url, 'drive.google.com') ||
               str_contains($url, 'vimeo.com');
    }

    /**
     * Get thumbnail URL (custom image or auto YouTube thumbnail).
     */
    public function getThumbnailUrlAttribute()
    {
        // Custom uploaded thumbnail
        if (! empty($this->thumbnail)) {
            return StorageUrl::for($this->thumbnail);
        }

        // Auto YouTube thumbnail
        if ($youtubeId = $this->youtubeId()) {
            return "https://img.youtube.com/vi/{$youtubeId}/hqdefault.jpg";
        }

        return null;
    }

    /**
     * Kuis pretest/posttest milik video ini (LearningModule tersembunyi).
     */
    public function quizModule(): MorphOne
    {
        return $this->morphOne(LearningModule::class, 'source');
    }

    /**
     * Kuis yang sedang aktif (pretest atau posttest nyala dan sudah ada soal); butuh relasi quizModule.
     */
    public function activeQuiz(): ?LearningModule
    {
        return $this->quizModule?->is_published ? $this->quizModule : null;
    }
}
