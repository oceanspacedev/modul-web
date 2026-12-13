<?php

namespace App\Support\Meetings;

use App\Models\Training;
use App\Models\TrainingMeetingMonitor;
use App\Models\TrainingParticipant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Presensi dari catatan meeting, untuk pelatihan yang presensinya diambil dari meeting
 * (Training::attendanceFromMeeting()). Tiap peserta terdaftar dipasangkan dengan orang di rapat: nama yang sudah
 * dipastikan pelatih di Rekap Kamera lebih dulu, lalu nama yang paling mirip. Pelatih memeriksa pasangan itu di halaman
 * meeting, membetulkannya bila perlu, lalu menyimpannya sebagai presensi resmi. Sebelum disimpan, presensi peserta
 * tidak berubah.
 *
 * Peserta yang dipasangkan dengan catatan rapat otomatis dipilih hadir, apa pun status lamanya; presensi yang sudah
 * disimpan dari rapat itu tampil apa adanya. Jam masuk, durasi dan kamera hanya informasi. Pelatih dapat memperbaiki
 * presensi setelah monitoring selesai.
 */
final class MeetingAttendanceReport
{
    /**
     * Awalan catatan presensi yang ditulis dari sini; catatan lain (izin, sakit) milik peserta atau pelatih tidak
     * ditimpa (lihat TrainingParticipant::attendanceNoteIsReplaceable()).
     */
    public const NOTE_PREFIX = 'Catatan meeting: ';

    /**
     * Orang di rapat (kunci → ringkasannya, lihat MeetingParticipantSummary) dan pasangan tiap peserta (id peserta →
     * kunci orang, atau null bila tidak ada). Pasangan ditentukan berurutan, dan satu orang hanya untuk satu peserta:
     *
     * 1. Presensi yang sudah disimpan dari rapat ini tampil dengan pasangan yang disimpan pelatih, apa adanya.
     * 2. Peserta lain dipasangkan dengan nama yang sudah dipastikan pelatih di Rekap Kamera (meeting_display_name),
     *    supaya pasangan yang sudah dibetulkan di sana tidak perlu dibetulkan lagi di sini.
     * 3. Sisanya dipasangkan dengan nama di rapat yang paling mirip.
     *
     * `saved`: id peserta yang presensinya sudah disimpan dari rapat ini. `hints`: id peserta → kunci orang, untuk
     * peserta yang disimpan tanpa pasangan tetapi kini punya calon (mis. baru terekam setelah presensi disimpan); hanya
     * petunjuk, karena form mengirim ulang semua baris dan keputusan yang sudah disimpan tidak boleh berubah sendiri.
     * `live`: monitoring rapat ini masih berjalan. `unpaired`: nama di rapat yang tidak dipasangkan dengan peserta mana
     * pun (perangkat kedua, tamu, atau peserta yang namanya di rapat tidak dikenali).
     *
     * @return array{people: array<string, array<string, mixed>>, suggested: array<int, ?string>, saved: list<int>, hints: array<int, string>, live: bool, unpaired: list<string>}
     */
    public static function forMeeting(Training $training, string $meetingCode): array
    {
        $live = self::isLive($training, $meetingCode);
        $people = self::people($training, $meetingCode);
        $participants = $training->participants()
            ->with('user:id,nama_lengkap,employee_id')
            ->orderBy('id')
            ->get(['id', 'training_id', 'user_id', 'attendance_status', 'attendance_notes', 'attendance_meeting_name', 'attendance_meeting_code', 'meeting_display_name'])
            ->map(fn (TrainingParticipant $participant) => [
                'id' => $participant->id,
                // Presensi yang diisi peserta sendiri di portal, atau disimpan dari rapat lain, belum punya pasangan di
                // rapat ini: tetap diberi usulan.
                'saved' => $participant->attendance_status !== 'pending' && $participant->attendance_meeting_code === $meetingCode,
                'meeting_name' => $participant->attendance_meeting_name,
                'camera_name' => $participant->meeting_display_name,
                'name' => $participant->user->nama_lengkap ?? 'Peserta',
                'id_karyawan' => $participant->user->employee_id ?? '-',
            ])
            ->all();

        $byName = [];
        foreach ($people as $key => $person) {
            foreach ($person['names'] as $name) {
                $byName[$name] ??= (string) $key;
            }
        }

        // 1. Pasangan yang disimpan pelatih. Orangnya tidak diusulkan lagi untuk peserta lain.
        $paired = [];
        $taken = [];
        foreach ($participants as $participant) {
            $key = $participant['saved'] && $participant['meeting_name'] !== null ? ($byName[$participant['meeting_name']] ?? null) : null;
            if ($key !== null) {
                $paired[$participant['id']] = $key;
                $taken[$key] = true;
            }
        }

        // 2. Nama yang sudah dipastikan pelatih di Rekap Kamera.
        $candidates = [];
        foreach ($participants as $participant) {
            $key = isset($paired[$participant['id']]) ? null : self::personNamed($people, $participant['camera_name'], $taken);
            if ($key !== null) {
                $candidates[$participant['id']] = $key;
                $taken[$key] = true;
            }
        }

        // 3. Kemiripan nama. Satu peserta bisa masuk dari dua perangkat: yang paling mirip dipakai, lalu yang masuk
        //    paling awal. Orang yang paling mirip dengan peserta yang sudah punya pasangan tidak dialihkan ke peserta lain.
        $best = [];
        foreach ($people as $key => $person) {
            if (isset($taken[$key])) {
                continue;
            }

            foreach ($person['names'] as $name) {
                $match = MeetingNameMatcher::match($name, $participants);
                if ($match === null || isset($paired[$match['id']]) || isset($candidates[$match['id']])) {
                    continue;
                }

                $current = $best[$match['id']] ?? null;
                if ($current === null || $match['score'] > $current['score']
                    || ($match['score'] === $current['score'] && $person['first_at']->lessThan($people[$current['key']]['first_at']))) {
                    $best[$match['id']] = ['key' => (string) $key, 'score' => $match['score']];
                }
            }
        }

        $suggested = [];
        $hints = [];
        foreach ($participants as $participant) {
            $id = $participant['id'];
            $candidate = $candidates[$id] ?? $best[$id]['key'] ?? null;

            if (! $participant['saved']) {
                $suggested[$id] = $candidate;
            } else {
                $suggested[$id] = $paired[$id] ?? null;
                if ($suggested[$id] === null && $candidate !== null) {
                    $hints[$id] = $candidate;
                }
            }
        }
        $shown = array_map('strval', array_filter($suggested, fn (?string $key) => $key !== null));

        return [
            'people' => $people,
            'suggested' => $suggested,
            'saved' => array_values(array_column(array_filter($participants, fn (array $participant) => $participant['saved']), 'id')),
            'hints' => $hints,
            'live' => $live,
            'unpaired' => array_values(array_map(
                fn (array $person) => implode(' / ', $person['names']),
                array_filter($people, fn (array $person) => ! in_array((string) $person['key'], $shown, true)),
            )),
        ];
    }

    /**
     * Orang di rapat yang memakai nama itu (huruf besar-kecil diabaikan) dan belum dipasangkan. Nama pengganti platform
     * seperti "Peserta Zoom" bisa dipakai banyak orang, jadi tidak dipakai untuk memasangkan.
     *
     * @param  array<string, array<string, mixed>>  $people
     * @param  array<string, bool>  $taken
     */
    private static function personNamed(array $people, ?string $name, array $taken): ?string
    {
        $wanted = mb_strtolower(trim((string) $name));
        if ($wanted === '' || in_array($wanted, array_map(mb_strtolower(...), MeetingCameraReport::GENERIC_NAMES), true)) {
            return null;
        }

        foreach ($people as $key => $person) {
            if (isset($taken[$key])) {
                continue;
            }

            foreach ($person['names'] as $personName) {
                if (mb_strtolower(trim($personName)) === $wanted) {
                    return (string) $key;
                }
            }
        }

        return null;
    }

    /**
     * Monitoring rapat ini masih berjalan: petugas masih memantau dari browser dan catatannya masih bertambah. Data
     * yang ditarik dari API platform setelah rapat tidak pernah "berjalan".
     */
    public static function isLive(Training $training, string $meetingCode): bool
    {
        $now = Carbon::now();

        return TrainingMeetingMonitor::query()
            ->where('training_id', $training->id)
            ->where('meeting_code', $meetingCode)
            ->whereNull('ended_at')
            ->get()
            ->contains(fn (TrainingMeetingMonitor $monitor) => $monitor->isActiveAt($now));
    }

    /**
     * Data keikutsertaan dan kamera yang terekam untuk setiap orang di rapat.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function people(Training $training, string $meetingCode): array
    {
        $camera = MeetingCameraReport::byPerson($training, $meetingCode);

        return collect(MeetingParticipantSummary::forMeeting($training, $meetingCode))
            ->map(function (array $person) use ($camera): array {
                $person['camera'] = $camera[$person['key']] ?? null;
                if ($person['camera'] !== null) {
                    $person['camera']['label'] = MeetingCameraReport::offCamLabel(
                        $person['camera']['off_seconds'], $person['camera']['off_count'], $person['seconds']
                    );
                }

                return $person;
            })
            ->keyBy('key')
            ->all();
    }

    /**
     * Simpan presensi yang sudah diperiksa pelatih. `$rows`: id peserta → ['person' => kunci orang di rapat atau null,
     * 'present' => bool], `$people` dari people(). Peserta yang tidak disebut tidak diubah, begitu juga peserta yang
     * sudah hadir menurut rapat lain dari pelatihan ini dan tidak dipasangkan di rapat ini.
     *
     * @param  array<string, array<string, mixed>>  $people
     * @param  array<int, array{person: ?string, present: bool}>  $rows
     * @return int jumlah peserta yang presensinya disimpan
     */
    public static function save(Training $training, string $meetingCode, array $people, array $rows): int
    {
        $label = $training->meetingPlatformLabel() ?? 'meeting';
        $saved = 0;

        foreach ($training->participants()->whereKey(array_keys($rows))->get() as $participant) {
            $row = $rows[$participant->id];
            $person = $row['person'] === null ? null : ($people[$row['person']] ?? null);
            if ($person === null && $row['present'] && $participant->attendance_status === 'hadir'
                && ! in_array($participant->attendance_meeting_code, [null, $meetingCode], true)) {
                continue;
            }

            $joined = $person === null ? '' : 'masuk '.$person['first_at']->format('H:i').' sebagai "'.Str::limit($person['name'], 60).'"'.match ($person['on_time']) {
                true => ', tepat waktu',
                false => ", terlambat {$person['late_minutes']} menit",
                null => '',
            };
            $note = match (true) {
                $person === null => $row['present'] ? "ditandai hadir, tidak tercatat di {$label}" : "tidak tercatat di {$label}",
                $row['present'] => $joined,
                default => "{$joined}; ditandai tidak hadir oleh pelatih",
            };
            $participant->forceFill([
                'attendance_status' => $row['present'] ? 'hadir' : 'tidak_hadir',
                'attendance_meeting_name' => $person['name'] ?? null,
                'attendance_meeting_code' => $meetingCode,
                'attended_at' => $row['present'] ? ($person['first_at'] ?? $participant->attended_at ?? Carbon::now()) : null,
                'attendance_details' => $person === null ? null : [
                    'first_at' => $person['first_at']->toDateTimeString(),
                    'on_time' => $person['on_time'],
                    'late_minutes' => $person['late_minutes'],
                    'seconds' => $person['seconds'],
                    'camera_status' => ($person['camera'] ?? null) === null ? null : $person['camera']['status']->value,
                    'camera_percent' => $person['camera']['percent'] ?? null,
                    'camera_off_seconds' => $person['camera']['off_seconds'] ?? null,
                    'camera_off_count' => $person['camera']['off_count'] ?? null,
                ],
                // Alasan yang ditulis peserta atau pelatih sendiri (izin, sakit) tidak ditimpa.
                ...($participant->attendanceNoteIsReplaceable() ? ['attendance_notes' => Str::limit(self::NOTE_PREFIX.$note, 250)] : []),
            ])->save();
            $saved++;
        }

        return $saved;
    }
}
