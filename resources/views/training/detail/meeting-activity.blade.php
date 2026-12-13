{{--
    Isi kartu Riwayat aktivitas, di dalam x-data-table halaman meeting: daftar kejadian (MeetingActivityTable) atau,
    bila $perParticipant, ringkasan per peserta (MeetingParticipantTable). Selama
    monitoring berjalan isinya diambil lagi dari rute training.meeting.activity, dan hanya bagian bertanda
    data-meeting-live yang diganti, supaya kotak cari dan panel Filter / Urutkan / Kolom yang sedang dipakai tidak
    tertutup.
--}}
@php
    $columns = $table->columns();
    $onTimeUntil = $training->meetingOnTimeUntil();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
    $activities = [
        'join' => ['label' => 'Masuk', 'badge' => 'badge-success', 'icon' => 'fa-sign-in-alt'],
        'present' => ['label' => 'Sudah di rapat', 'badge' => 'badge-info', 'icon' => 'fa-user-check'],
        'leave' => ['label' => 'Keluar', 'badge' => 'badge-danger', 'icon' => 'fa-sign-out-alt'],
        'camera' => ['label' => 'Kamera', 'badge' => 'badge-secondary', 'icon' => 'fa-video'],
    ];
@endphp

<x-data-table.tabs label="Tampilan riwayat aktivitas" :tabs="$tabs" data-meeting-live="tabs" />

<div class="card-header filter-toolbar data-table-toolbar">
    <form action="{{ route('training.meeting.show', $training) }}#{{ $table::FRAGMENT }}" method="GET" class="data-table-search m-0" role="search">
        <input type="hidden" name="meeting" value="{{ $meetingCode }}">
        @foreach ($table->searchParams() as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <x-search-field :name="$table::SEARCH_NAME" placeholder="Cari nama di meeting" :clear-url="$table->clearSearchUrl()" />
    </form>
    <div class="data-table-actions">
        <x-data-table.filter-menu :filters="$table->filters()" />
        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
        <x-data-table.column-menu :columns="$columns" />
    </div>
</div>
<x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

<div data-meeting-live="body">
    <div @class(['table-responsive', 'table-empty-wrap' => $rows->isEmpty()])>
        <table class="table table-hover mb-0 data-table-grid" aria-labelledby="meeting-log-title">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <x-data-table.th :column="$column" />
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @if ($rows->isEmpty())
                    <tr>
                        <td colspan="{{ count($columns) }}" class="text-wrap table-empty-cell">
                            <div class="table-empty-sticky">
                                @if ($table->isNarrowed())
                                    <x-empty-state icon="fa-search" :title="$perParticipant ? 'Tidak ada peserta yang cocok' : 'Tidak ada aktivitas yang cocok'" text="Ubah nama yang dicari atau lepas filternya.">
                                        <a href="{{ $table->viewUrl($perParticipant ? $table::VIEW_PARTICIPANTS : null, [$table::SEARCH_NAME => null]) }}" class="btn btn-default btn-sm">{{ $perParticipant ? 'Tampilkan semua peserta' : 'Tampilkan semua aktivitas' }}</a>
                                    </x-empty-state>
                                @else
                                    <x-empty-state icon="fa-video" title="Belum ada aktivitas meeting" text="Jam masuk, jam keluar, dan status kamera peserta muncul di sini setelah tercatat." />
                                @endif
                            </div>
                        </td>
                    </tr>
                @elseif ($perParticipant)
                    @foreach ($rows as $person)
                        <tr>
                            @foreach ($columns as $column)
                                @switch($column['key'])
                                    @case('nama')
                                        <td data-col="nama" class="dt-col-primary">
                                            <a href="{{ $table->nameUrl($person['name']) }}" class="dt-primary-link dt-truncate dt-truncate-wide" title="Lihat semua aktivitas {{ $person['name'] }}">{{ $person['name'] }}</a>
                                        </td>
                                        @break
                                    @case('masuk')
                                        <td data-col="masuk" class="dt-num text-nowrap">{{ $person['first_at']->format('d/m H:i:s') }}</td>
                                        @break
                                    @case('ketepatan')
                                        <td data-col="ketepatan">
                                            @if ($person['on_time'])
                                                <span class="badge badge-success" title="Masuk sampai batas tepat waktu ({{ $onTimeUntil->format('H:i') }} WIB)">Tepat waktu</span>
                                            @elseif ($person['on_time'] === false)
                                                <span class="badge badge-danger" title="Masuk setelah batas tepat waktu ({{ $onTimeUntil->format('H:i') }} WIB)">Terlambat {{ $person['late_minutes'] }} menit</span>
                                            @else
                                                <span class="text-muted" title="Sudah di rapat saat pencatatan dimulai setelah batas tepat waktu, jadi jam masuknya tidak tercatat">Tidak diketahui</span>
                                            @endif
                                        </td>
                                        @break
                                    @case('keluar')
                                        <td data-col="keluar" class="dt-num text-nowrap">{!! $person['last_leave_at'] ? e($person['last_leave_at']->format('d/m H:i:s')) : $emptyCell !!}</td>
                                        @break
                                    @case('lama')
                                        <td data-col="lama" class="dt-num text-nowrap" title="Dihitung selama monitoring merekam">{{ intdiv($person['seconds'], 60) }} menit</td>
                                        @break
                                    @case('status')
                                        <td data-col="status">
                                            @if ($person['in_meeting'])
                                                <span class="badge badge-success" title="Belum ada catatan keluar setelah terakhir masuk">Belum keluar</span>
                                            @else
                                                <span class="badge badge-secondary">Sudah keluar</span>
                                            @endif
                                        </td>
                                        @break
                                    @case('kamera')
                                        <td data-col="kamera">
                                            @if ($person['camera_on'] !== null)
                                                <span class="badge {{ $person['camera_on'] ? 'badge-success' : 'badge-warning' }}">
                                                    <i class="fas {{ $person['camera_on'] ? 'fa-video' : 'fa-video-slash' }}" aria-hidden="true"></i> {{ $person['camera_on'] ? 'On Cam' : 'Off Cam' }}
                                                </span>
                                            @else
                                                {!! $emptyCell !!}
                                            @endif
                                        </td>
                                        @break
                                    @case('jumlah_keluar')
                                        <td data-col="jumlah_keluar" class="dt-num">{{ $person['leaves'] }}</td>
                                        @break
                                    @case('off_cam')
                                        <td data-col="off_cam" class="dt-num">{{ $person['off_count'] }}</td>
                                        @break
                                    @case('aktivitas')
                                        <td data-col="aktivitas" class="dt-num">{{ $person['events'] }}</td>
                                        @break
                                @endswitch
                            @endforeach
                        </tr>
                    @endforeach
                @else
                    @foreach ($rows as $event)
                        @php($activity = $activities[$event->type])
                        <tr>
                            @foreach ($columns as $column)
                                @switch($column['key'])
                                    @case('waktu')
                                        <td data-col="waktu" class="dt-col-primary dt-num text-nowrap">{{ $event->observed_at->format('d/m H:i:s') }}</td>
                                        @break
                                    @case('nama')
                                        <td data-col="nama">
                                            @if ($table->search() === $event->name)
                                                <span class="dt-truncate dt-truncate-wide" title="{{ $event->name }}">{{ $event->name }}</span>
                                            @else
                                                <a href="{{ $table->nameUrl($event->name) }}" class="dt-truncate dt-truncate-wide" title="Tampilkan aktivitas {{ $event->name }} saja">{{ $event->name }}</a>
                                            @endif
                                        </td>
                                        @break
                                    @case('aktivitas')
                                        <td data-col="aktivitas">
                                            <span class="badge {{ $activity['badge'] }}" @if ($event->type === 'present') title="Terdeteksi sudah di rapat saat pencatatan dimulai" @endif>
                                                <i class="fas {{ $activity['icon'] }}" aria-hidden="true"></i> {{ $activity['label'] }}
                                            </span>
                                        </td>
                                        @break
                                    @case('kamera')
                                        <td data-col="kamera">
                                            @if ($event->camera_on !== null)
                                                <span class="badge {{ $event->camera_on ? 'badge-success' : 'badge-warning' }}">
                                                    <i class="fas {{ $event->camera_on ? 'fa-video' : 'fa-video-slash' }}" aria-hidden="true"></i> {{ $event->camera_on ? 'On Cam' : 'Off Cam' }}
                                                </span>
                                            @elseif ($event->type === 'camera')
                                                <span class="text-muted">Belum diketahui</span>
                                            @else
                                                {!! $emptyCell !!}
                                            @endif
                                        </td>
                                        @break
                                @endswitch
                            @endforeach
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>
    <x-data-table.footer :items="$rows" :noun="$perParticipant ? 'peserta' : 'aktivitas'" :table="$table" />
</div>

@if ($monitors->isNotEmpty())
    <details class="card-footer small text-muted" data-meeting-live="monitors">
        <summary>Waktu monitoring ({{ $monitors->count() }} sesi)</summary>
        <ul class="mt-2 mb-0 pl-3">
            @foreach ($monitors as $monitor)
                <li>
                    @if ($monitor->source === \App\Models\TrainingMeetingMonitor::SOURCE_IMPORT)
                        Data platform {{ $monitor->started_at->format('d/m H:i:s') }} – {{ $monitor->ended_at->format('d/m H:i:s') }} WIB
                        · Terakhir ditarik {{ $monitor->last_seen_at->format('d/m H:i:s') }} WIB
                    @else
                        {{ $monitor->started_at->format('d/m H:i:s') }} WIB
                        @if ($monitor->ended_at)
                            · Selesai {{ $monitor->ended_at->format('d/m H:i:s') }} WIB
                        @elseif ($monitorRevision === null || $monitor->account_revision !== $monitorRevision || ! $monitor->isActiveAt(now()))
                            · Terakhir terhubung {{ $monitor->last_seen_at->format('d/m H:i:s') }} WIB. Data berikutnya belum terekam.
                        @else
                            · Terhubung
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
