<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class TrainingQuizActivity
{
    /** Bentuk dan zona waktu jam yang disimpan di catatan aktivitas (accepted, started, submitted, periods). */
    public const TIME_FORMAT = 'd/m/Y H:i:s';

    public const TIMEZONE = 'Asia/Jakarta';

    // Jam berasal dari perangkat peserta. Simpan sebagai catatan, terpisah dari penilaian.
    public static function fromSubmission(mixed $input, string $reason, int $answered, int $total): array
    {
        $data = is_string($input) ? json_decode($input, true) : null;
        $accepted = $data['acceptedAt'] ?? null;
        $started = $data['startedAt'] ?? null;
        $valid = self::timestamp($accepted) && self::timestamp($started) && $started >= $accepted;
        $periods = [];
        $last = $started;
        $seconds = 0;

        if ($valid && is_array($data['periods'] ?? null)) {
            foreach ($data['periods'] as $period) {
                $from = $period['from'] ?? null;
                $until = $period['until'] ?? null;
                if (! self::timestamp($from) || ! self::timestamp($until) || $from < $last || $until - $from < 5000) {
                    continue;
                }
                $duration = intdiv($until - $from, 1000);
                $seconds += $duration;
                $periods[] = [
                    'from' => self::time($from),
                    'until' => self::time($until),
                    'returned' => ($period['returned'] ?? false) === true,
                    'seconds' => $duration,
                ];
                $last = $until;
            }
        }

        return [
            'accepted' => $valid ? self::time($accepted) : null,
            'started' => $valid ? self::time($started) : null,
            'submitted' => now()->timezone(self::TIMEZONE)->format(self::TIME_FORMAT),
            'reason' => $reason,
            'answered' => $answered,
            'total' => $total,
            'seconds' => $seconds,
            'periods' => $periods,
        ];
    }

    private static function timestamp(mixed $value): bool
    {
        return is_int($value) && $value >= 1000000000000 && $value < 10000000000000;
    }

    private static function time(int $ms): string
    {
        return Carbon::createFromTimestampMs($ms, self::TIMEZONE)->format(self::TIME_FORMAT);
    }

    public static function description(array $activity): string
    {
        $seconds = $activity['seconds'];
        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;
        $duration = trim(($minutes ? "{$minutes} menit" : '').($rest ? " {$rest} detik" : ''));
        $notes = [];
        if ($seconds > 0) {
            $notes[] = "Halaman tidak terlihat {$duration} (".count($activity['periods']).' kali)';
        }
        if ($activity['total'] > $activity['answered']) {
            $notes[] = ($activity['total'] - $activity['answered']).' soal belum dijawab';
        }

        return implode(' - ', $notes) ?: '-';
    }
}
