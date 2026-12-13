<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * Satu kali peserta membuka halaman portal pelatihannya lewat link bertoken. Pratinjau link otomatis (WhatsApp dan
 * sejenisnya) dan pemateri yang membuka link peserta tidak dicatat, supaya riwayat ini hanya berisi kunjungan peserta.
 */
class TrainingPortalOpen extends Model
{
    public const PAGE_PORTAL = 'portal';

    public const PAGE_PRETEST = 'pretest';

    public const PAGE_POSTTEST = 'posttest';

    public const PAGE_RESULT = 'hasil';

    public const PAGE_EVALUATION = 'evaluasi';

    public const PAGES = [
        self::PAGE_PORTAL => 'Portal',
        self::PAGE_PRETEST => 'Pretest',
        self::PAGE_POSTTEST => 'Kuis',
        self::PAGE_RESULT => 'Hasil kuis',
        self::PAGE_EVALUATION => 'Evaluasi',
    ];

    /** Muat ulang halaman yang sama dari perangkat yang sama dalam rentang ini dihitung satu kali buka. */
    public const REPEAT_SECONDS = 60;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TrainingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(TrainingParticipant::class, 'training_participant_id');
    }

    /**
     * Permintaan yang bukan orang membuka halaman: pratinjau link (WhatsApp mengambil halaman saat pesan dikirim),
     * crawler, prefetch browser, dan klien HTTP tanpa browser.
     */
    public static function isAutomated(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        if (! $request->isMethod('GET') || trim($agent) === '') {
            return true;
        }

        foreach (['Purpose', 'Sec-Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            if (preg_match('/prefetch|preview|prerender/i', (string) $request->header($header))) {
                return true;
            }
        }

        return (bool) preg_match(
            '/WhatsApp|facebookexternalhit|Facebot|bot\b|bot\/|crawler|spider|preview|scrape|monitor|HeadlessChrome|curl|wget|python|Go-http-client|okhttp|axios|node-fetch|Guzzle|Java\/|libwww/i',
            $agent,
        );
    }

    public function pageLabel(): string
    {
        return self::PAGES[$this->page] ?? $this->page;
    }

    /**
     * Perangkat dan browser secara ringkas dari user agent, mis. "Android · Chrome"; null bila tidak dikenali.
     */
    public function deviceLabel(): ?string
    {
        $agent = (string) $this->user_agent;

        $device = match (true) {
            (bool) preg_match('/iPhone|iPod/i', $agent) => 'iPhone',
            (bool) preg_match('/iPad/i', $agent) => 'iPad',
            (bool) preg_match('/Android/i', $agent) => 'Android',
            (bool) preg_match('/Windows/i', $agent) => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/i', $agent) => 'Mac',
            (bool) preg_match('/CrOS/i', $agent) => 'Chromebook',
            (bool) preg_match('/Linux/i', $agent) => 'Linux',
            default => null,
        };

        // Urutan penting: Edge, Opera, dan Samsung Internet juga menyebut "Chrome", dan Chrome menyebut "Safari".
        $browser = match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//i', $agent) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $agent) => 'Opera',
            (bool) preg_match('/SamsungBrowser/i', $agent) => 'Samsung Internet',
            (bool) preg_match('/Firefox|FxiOS/i', $agent) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $agent) => 'Chrome',
            (bool) preg_match('/Safari/i', $agent) => 'Safari',
            default => null,
        };

        return implode(' · ', array_filter([$device, $browser])) ?: null;
    }
}
