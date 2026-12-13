<?php

namespace App\Support\Meetings;

use App\Models\Training;
use App\Models\TrainingMeetingEvent;
use App\Models\TrainingMeetingMonitor;
use Illuminate\Support\Carbon;

/**
 * Ringkasan satu rapat per orang, dari kejadian yang tercatat: kapan pertama masuk, kapan terakhir keluar, berapa lama
 * tercatat di rapat, berapa kali keluar dan mematikan kamera, status kamera terakhirnya, dan apakah ia masuk tepat
 * waktu (sampai batas yang diatur pelatih, Training::meetingOnTimeUntil()).
 *
 * Lama di rapat hanya dihitung selama ada monitoring yang merekam: jeda antarsesi monitoring tidak ikut, dan orang
 * yang masih di rapat saat monitoring selesai dihitung sampai akhir sesi monitoring itu.
 *
 * Orang dikenali dengan aturan yang sama seperti MeetingCameraReport: dari ID peserta di rapat (participant_key),
 * jadi ganti nama tidak memecah catatannya dan dua orang bernama sama tetap terpisah. ID baru untuk nama yang tadi
 * keluar dianggap orang yang sama masuk ulang.
 */
final class MeetingParticipantSummary
{
    /**
     * @return list<array{key: string, name: string, names: list<string>, first_at: Carbon, on_time: ?bool, late_minutes: int, last_leave_at: ?Carbon, in_meeting: bool, seconds: int, leaves: int, camera_on: ?bool, off_count: int, events: int}>
     */
    public static function forMeeting(Training $training, string $meetingCode): array
    {
        $monitors = TrainingMeetingMonitor::query()
            ->where('training_id', $training->id)
            ->where('meeting_code', $meetingCode)
            ->get(['id', 'last_seen_at', 'ended_at'])
            ->keyBy('id');
        $events = TrainingMeetingEvent::query()
            ->toBase()
            ->whereIn('monitor_id', $monitors->keys())
            ->orderBy('observed_at')
            ->orderBy('id')
            ->cursor();

        $onTimeUntil = $training->meetingOnTimeUntil();
        $people = [];
        $aliases = [];
        $leftByName = [];
        foreach ($events as $event) {
            $name = trim((string) $event->name);
            if ($name === '') {
                continue;
            }

            $nameKey = mb_strtolower($name);
            $id = (string) $event->participant_key;
            if (! isset($people[$id]) && ! isset($aliases[$id]) && isset($leftByName[$nameKey]) && ! in_array($name, MeetingCameraReport::GENERIC_NAMES, true)) {
                $aliases[$id] = $leftByName[$nameKey];
            }
            $id = $aliases[$id] ?? $id;
            unset($leftByName[$nameKey]);

            $at = Carbon::parse($event->observed_at);
            $person = $people[$id] ?? [
                'key' => $id,
                'name' => $name,
                'names' => [],
                'first_at' => $at,
                // Yang sudah di rapat saat pencatatan baru dimulai setelah batas itu tidak diketahui kapan masuknya.
                'on_time' => match (true) {
                    $onTimeUntil === null => null,
                    $at->lessThanOrEqualTo($onTimeUntil) => true,
                    $event->type === 'present' => null,
                    default => false,
                },
                'late_minutes' => $onTimeUntil !== null && $at->greaterThan($onTimeUntil) ? (int) ceil($onTimeUntil->diffInSeconds($at, true) / 60) : 0,
                'last_leave_at' => null,
                'in_meeting' => false,
                'seconds' => 0,
                'since' => null,
                'since_monitor' => null,
                'until' => null,
                'leaves' => 0,
                'camera_on' => null,
                'off_count' => 0,
                'events' => 0,
            ];
            $person['name'] = $name;
            if (! in_array($name, $person['names'], true)) {
                $person['names'][] = $name;
            }
            $person['events']++;

            // Rekaman berpindah ke sesi monitoring lain: jeda tanpa monitoring tidak ikut dihitung.
            if ($person['since'] !== null && $person['since_monitor'] !== $event->monitor_id) {
                $person = self::closeStay($person, $person['until']);
            }

            if ($event->type === 'leave') {
                $person = self::closeStay($person, $at);
                $person['in_meeting'] = false;
                $person['last_leave_at'] = $at;
                $person['leaves']++;
                $leftByName[$nameKey] = $id;
            } else {
                $person['in_meeting'] = true;
                if ($person['since'] === null) {
                    $monitor = $monitors[$event->monitor_id];
                    $person['since'] = $at;
                    $person['since_monitor'] = $event->monitor_id;
                    $person['until'] = $monitor->ended_at ?? $monitor->last_seen_at;
                }
                if ($event->camera_on !== null) {
                    $cameraOn = (bool) $event->camera_on;
                    if (! $cameraOn && $person['camera_on'] !== false) {
                        $person['off_count']++;
                    }
                    $person['camera_on'] = $cameraOn;
                }
            }

            $people[$id] = $person;
        }

        // Masih di rapat saat monitoring selesai: dihitung sampai akhir sesi monitoring yang merekamnya.
        return array_values(array_map(function (array $person): array {
            $person = self::closeStay($person, $person['until']);
            unset($person['since'], $person['since_monitor'], $person['until']);

            return $person;
        }, $people));
    }

    /** Tutup rentang waktu di rapat yang sedang berjalan dan tambahkan lamanya. */
    private static function closeStay(array $person, ?Carbon $until): array
    {
        if ($person['since'] !== null && $until !== null && $until->greaterThan($person['since'])) {
            $person['seconds'] += (int) $person['since']->diffInSeconds($until, true);
        }
        $person['since'] = null;

        return $person;
    }
}
