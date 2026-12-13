{{--
    Isi kartu "Presensi dari meeting" di halaman meeting (training/meeting.blade.php): usulan pasangan peserta dan orang
    di rapat, diperiksa pelatih lalu disimpan (lihat MeetingAttendanceReport). Halaman memuatnya ulang lewat rute
    training.meeting.attendance.index selama monitoring berjalan dan begitu monitoring selesai, jadi tidak ada skrip di
    sini: perilakunya dipasang halaman induk pada pembungkus #meeting-attendance-content.

    $attendance  hasil MeetingAttendanceReport::forMeeting() + `participants` + `hasRecords` (rapat ini punya catatan)
--}}
@php

    $live = $attendance['live'];
    $participants = $attendance['participants'];
    $platformLabel = $training->meetingPlatformLabel() ?? 'meeting';

    // Jam masuk cukup jam dan menit; tanggalnya hanya disebut bila bukan hari pelatihan.
    $firstAt = fn (?array $person) => $person === null ? '' : $person['first_at']->format(
        $training->training_date !== null && $person['first_at']->isSameDay($training->training_date) ? 'H:i' : 'd/m H:i'
    );
    $punctuality = fn (?array $person) => match (true) {
        $person === null => '',
        $person['on_time'] === true => 'Tepat waktu',
        $person['on_time'] === false => 'Terlambat '.$person['late_minutes'].' menit',
        default => 'Tidak diketahui',
    };
    $stay = fn (?array $person) => $person === null ? '' : intdiv($person['seconds'], 60).' menit';
    $camera = fn (?array $person) => $person['camera']['label'] ?? '';
    $savedLabels = ['hadir' => ['Hadir', 'badge-success'], 'tidak_hadir' => ['Tidak hadir', 'badge-danger'], 'pending' => ['Belum disimpan', 'badge-secondary']];
    $counts = $participants->countBy('attendance_status');
    $unsaved = $counts['pending'] ?? 0;
    $unpaired = $attendance['unpaired'];
@endphp

<div data-attendance-state data-live="{{ $live ? '1' : '0' }}">
    @if(! $attendance['hasRecords'])
        {{-- Tanpa catatan, tabelnya hanya akan menyebut semua peserta tidak hadir: yang ditampilkan langkah berikutnya. --}}
        <div class="card-body">
            <x-empty-state icon="fa-user-clock" title="Belum ada catatan kehadiran dari {{ $platformLabel }}">
                <p class="text-muted mb-2">
                    @if($meetingCode !== $currentMeeting)
                        Rapat {{ $meetingCode }} tidak punya catatan kehadiran. Pilih rapat lain di kanan atas halaman.
                    @elseif($training->hasLiveMeetingMonitoring())
                        Klik <strong>Mulai Monitoring</strong> di atas sebelum peserta masuk, lalu biarkan halaman ini terbuka selama sesi.
                        Daftar presensi muncul di sini begitu ada peserta yang terekam.
                    @elseif($training->hasMeetingMonitoring())
                        Setelah rapat selesai, klik <strong>Tarik Kehadiran dari {{ $provider?->label() ?? $platformLabel }}</strong> di atas.
                        Daftar presensi muncul di sini setelah datanya masuk.
                    @else
                        Monitoring pelatihan ini nonaktif, jadi kehadiran peserta tidak terekam.
                        <a href="{{ route('training.edit', $training) }}">Aktifkan monitoring</a> sebelum sesi dimulai.
                    @endif
                </p>
                @if($attendance['otherMeetings'] !== [])
                    {{-- Tautan rapat diganti setelah sesi: catatannya ada di rapat yang lama. --}}
                    <p class="mb-2">
                        Catatan kehadiran pelatihan ini ada di rapat
                        @foreach($attendance['otherMeetings'] as $otherMeeting)
                            <a href="{{ route('training.meeting.show', [$training, 'meeting' => $otherMeeting]) }}#meeting-attendance">{{ $otherMeeting }}</a>{{ $loop->last ? '.' : ',' }}
                        @endforeach
                        Buka rapat itu untuk memeriksa dan menyimpan presensinya.
                    </p>
                @endif
                <p class="text-muted small mb-0">
                    Sesi sudah lewat tanpa terekam? Ubah <a href="#meeting-rules">Cara presensi</a> menjadi "Peserta mengisi presensi di portal",
                    atau tandai tiap peserta lewat <strong>Aksi › Atur Presensi Manual</strong> di <a href="{{ route('training.show', $training) }}">daftar peserta</a>.
                </p>
            </x-empty-state>
        </div>
    @else
        <form action="{{ route('training.meeting.attendance', [$training, 'meeting' => $meetingCode]) }}#meeting-attendance" method="POST" data-meeting-attendance>
            @csrf
            <div class="card-body pb-0">
                @error('rows')
                    <div class="alert alert-danger" role="alert">{{ $message }}</div>
                @enderror
                @if(session()->has('attendance_saved'))
                    <div class="alert alert-success" role="status">
                        <strong>Presensi tersimpan:</strong> {{ $counts['hadir'] ?? 0 }} hadir, {{ $counts['tidak_hadir'] ?? 0 }} tidak hadir{{ $unsaved > 0 ? ", {$unsaved} belum disimpan" : '' }}.
                        Hasilnya tampil di <a href="{{ route('training.show', $training) }}" class="alert-link">daftar peserta</a> dan ikut di rekap Excel. Presensi bisa disimpan ulang kapan saja.
                    </div>
                @endif
                @if($live)
                    <div class="alert alert-info" role="status" data-attendance-live>
                        <strong>Monitoring masih berjalan.</strong> Daftar peserta diperbarui otomatis. Anda bisa mencocokkan nama sekarang dan menyimpan presensi setelah monitoring selesai.
                    </div>
                @endif
                <p class="text-muted">
                    Peserta yang tercatat bergabung akan dipilih hadir. Jam masuk, durasi, dan kamera hanya untuk informasi.
                    Periksa nama yang cocok, perbaiki bila perlu, lalu simpan presensi.
                </p>
                {{-- Nama di rapat yang belum dipasangkan: perangkat kedua, tamu, atau peserta yang namanya tidak dikenali. Skrip
                     halaman induk memperbaruinya saat pasangan diubah. --}}
                <p class="training-notice training-notice-warning" role="status" data-attendance-unpaired @if($unpaired === []) hidden @endif>
                    <span>
                        <strong data-attendance-unpaired-count>{{ count($unpaired) }}</strong> nama di meeting belum dipasangkan dengan peserta:
                        <span data-attendance-unpaired-names>{{ implode(', ', array_slice($unpaired, 0, 8)) }}{{ count($unpaired) > 8 ? ', dan '.(count($unpaired) - 8).' lainnya' : '' }}</span>.
                        Bila salah satunya peserta, pilih namanya di kolom Nama di meeting.
                    </span>
                </p>
            </div>
            <div @class(['table-responsive', 'table-empty-wrap' => $participants->isEmpty()])>
                <table class="table table-hover mb-0 data-table-grid" aria-labelledby="meeting-attendance-title">
                    <thead>
                        <tr>
                            <th scope="col">Peserta</th>
                            <th scope="col">Nama di meeting</th>
                            <th scope="col">Presensi</th>
                            <th scope="col">Masuk pertama (WIB)</th>
                            <th scope="col">Ketepatan waktu</th>
                            <th scope="col">Lama di meeting</th>
                            <th scope="col">Kamera</th>
                            <th scope="col">Tersimpan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($participants as $participant)
                            @php
                                $personKey = old("rows.{$participant->id}.person", $attendance['suggested'][$participant->id] ?? null);
                                $person = $personKey === null ? null : ($attendance['people'][$personKey] ?? null);
                                $status = old("rows.{$participant->id}.status", match (true) {
                                    // Sudah disimpan dari rapat ini: tampil apa adanya, termasuk yang ditandai tidak hadir oleh pelatih.
                                    in_array($participant->id, $attendance['saved'], true) => $participant->attendance_status,
                                    // Belum disimpan dari rapat ini: yang tercatat bergabung dipilih hadir, apa pun status lamanya.
                                    $person !== null => 'hadir',
                                    // Tidak tercatat: presensi yang sudah ada (diisi di portal, dari rapat lain, diatur pelatih) tetap.
                                    in_array($participant->attendance_status, ['hadir', 'tidak_hadir'], true) => $participant->attendance_status,
                                    default => 'tidak_hadir',
                                });
                                // Calon pasangan untuk presensi yang sudah disimpan tanpa pasangan: petunjuk saja, tidak dipilihkan.
                                $hint = $attendance['people'][$attendance['hints'][$participant->id] ?? ''] ?? null;
                                $name = $participant->user->nama_lengkap ?? 'Peserta';
                                [$savedLabel, $savedBadge] = $savedLabels[$participant->attendance_status] ?? $savedLabels['pending'];
                            @endphp
                            <tr data-attendance-row data-participant="{{ $participant->id }}">
                                <td class="dt-col-primary">
                                    <span class="dt-primary-text">{{ $name }}</span>
                                    <span class="text-muted small d-block">{{ $participant->user->employee_id ?? '-' }}</span>
                                </td>
                                <td>
                                    <select name="rows[{{ $participant->id }}][person]" data-native-select data-attendance-person class="form-control form-control-sm" style="min-width: 11rem" aria-label="Nama di meeting untuk {{ $name }}">
                                        <option value="" data-first="" data-punctuality="" data-stay="" data-camera="">{{ $live ? 'Belum tercatat di meeting' : 'Tidak tercatat di meeting' }}</option>
                                        @foreach($attendance['people'] as $key => $option)
                                            <option value="{{ $key }}" data-first="{{ $firstAt($option) }}" data-punctuality="{{ $punctuality($option) }}"
                                                data-stay="{{ $stay($option) }}" data-camera="{{ $camera($option) }}" @selected((string) $key === (string) $personKey)>{{ implode(' / ', $option['names']) }}</option>
                                        @endforeach
                                    </select>
                                    @if($hint !== null)
                                        <small class="text-muted d-block mt-1" data-attendance-hint @if($person !== null) hidden @endif>Usulan: {{ implode(' / ', $hint['names']) }}. Pilih bila benar.</small>
                                    @endif
                                </td>
                                <td>
                                    <select name="rows[{{ $participant->id }}][status]" data-native-select data-attendance-status class="form-control form-control-sm" style="min-width: 7.5rem" aria-label="Presensi {{ $name }}">
                                        <option value="hadir" @selected($status === 'hadir')>Hadir</option>
                                        <option value="tidak_hadir" @selected($status === 'tidak_hadir')>Tidak hadir</option>
                                    </select>
                                </td>
                                <td class="dt-num text-nowrap" data-attendance-first>{{ $firstAt($person) ?: '–' }}</td>
                                <td class="text-nowrap" data-attendance-punctuality>{{ $punctuality($person) ?: '–' }}</td>
                                <td class="dt-num text-nowrap" data-attendance-stay>{{ $stay($person) ?: '–' }}</td>
                                <td class="text-nowrap" data-attendance-camera>{{ $camera($person) ?: '–' }}</td>
                                <td>
                                    <span class="badge {{ $savedBadge }}">{{ $savedLabel }}</span>
                                    @if($participant->attendance_status === 'hadir' && ! in_array($participant->attendance_meeting_code, [null, $meetingCode], true))
                                        <span class="text-muted small d-block">dari rapat {{ $participant->attendance_meeting_code }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        <x-empty-state icon="fa-users" title="Belum ada peserta" text="Tambahkan peserta di halaman detail pelatihan." />
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($participants->isNotEmpty())
                <div class="card-footer dt-footer">
                    <span class="text-muted small">Total {{ $participants->count() }} peserta · {{ count($attendance['people']) }} nama di meeting · {{ $unsaved }} belum disimpan</span>
                    <span class="d-inline-flex flex-wrap align-items-center gap-2">
                        @if($live)
                            <span class="text-muted small">Bisa disimpan setelah monitoring selesai</span>
                        @endif
                        <button type="submit" class="btn btn-primary" @disabled($live)>Simpan Presensi</button>
                    </span>
                </div>
            @endif
        </form>
    @endif
</div>
