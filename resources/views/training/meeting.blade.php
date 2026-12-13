@extends('layout.main_template')

@section('content')
<section class="content-header training-detail-header">
    <div class="container-fluid">
        <a class="training-back-link" href="{{ route('training.show', $training) }}">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Detail pelatihan
        </a>
        <div class="training-heading">
            <div>
                <h1 class="training-title text-break">Aktivitas {{ $training->meetingPlatformLabel() ?? 'Meeting' }}</h1>
                <p class="training-session-meta text-break"><span class="min-w-0 text-break">{{ $training->title }} · {{ $training->training_date->translatedFormat('j F Y') }}</span></p>
            </div>
            {{-- Rapat yang dipilih berlaku untuk seluruh halaman: monitoring, riwayat aktivitas, dan chat. --}}
            @if(count($meetingOptions) > 1)
                <div class="dropdown">
                    <button type="button" id="meeting-history" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fas fa-video" aria-hidden="true"></i> Rapat {{ $meetingCode }}{{ $meetingCode === $currentMeeting ? ' (tautan aktif)' : '' }}
                    </button>
                    <div class="dropdown-menu dropdown-menu-right" aria-labelledby="meeting-history">
                        <h6 class="dropdown-header">Rapat pelatihan ini</h6>
                        @foreach($meetingOptions as $option)
                            <a href="{{ route('training.meeting.show', [$training, 'meeting' => $option]) }}" @class(['dropdown-item', 'active' => $option === $meetingCode])
                                @if($option === $meetingCode) aria-current="page" @endif>{{ $option }}{{ $option === $currentMeeting ? ' (tautan aktif)' : '' }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</section>

<section class="content training-detail">
    <div class="container-fluid">
        <div data-meeting-refresh="flash"><x-flash /></div>

        <section class="card" aria-labelledby="meeting-monitor-title">
            <div class="card-header">
                <h2 class="card-title" id="meeting-monitor-title">Monitoring {{ $provider?->label() ?? 'meeting' }}</h2>
            </div>
            <div class="card-body" data-meeting-monitor
                data-meeting-url="{{ route('training.meeting.show', $training) }}"
                data-join-url="{{ route('training.meeting.join', $training) }}"
                data-start-url="{{ route('training.meeting.monitors.start', $training) }}"
                data-sync-url="{{ route('training.meeting.monitors.sync', [$training, '__MONITOR__']) }}"
                data-end-url="{{ route('training.meeting.monitors.end', [$training, '__MONITOR__']) }}"
                data-csrf-token="{{ csrf_token() }}"
                data-display-name="{{ auth()->user()->nama_lengkap ?: 'Petugas OD' }}">
                @if($meetingAccount && ! $provider->supportsMonitoring())
                    <p class="mb-2">Akun penyelenggara <strong>{{ $meetingAccount->name }}</strong></p>
                    <p class="text-muted">Jam masuk dan keluar peserta ditarik dari catatan {{ $provider->label() }}. Tarik data setelah rapat berakhir; penarikan ulang tidak menggandakan data. Informasikan kepada peserta bahwa kehadirannya dicatat.</p>
                    <form action="{{ route('training.meeting.attendance-sync', $training) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary">Tarik Kehadiran dari {{ $provider->label() }}</button>
                    </form>
                @elseif($meetingAccount)
                    <p class="mb-2">Akun penyelenggara <strong>{{ $meetingAccount->name }}</strong></p>
                    <p class="text-muted">Masuk sebelum peserta dan biarkan halaman ini terbuka selama pelatihan. Informasikan kepada peserta bahwa jam masuk, jam keluar, status kamera, dan chat ke semua peserta dicatat.</p>
                    <form data-meeting-join method="POST" class="form-inline align-items-end flex-wrap gap-2 mb-2">
                        <div class="form-group d-block mb-0">
                            <label for="meeting-passcode" class="d-block font-weight-normal mb-1">Passcode rapat</label>
                            <input id="meeting-passcode" class="form-control" data-meeting-passcode type="password" autocomplete="off" maxlength="255" placeholder="Jika diperlukan">
                        </div>
                        <button type="submit" class="btn btn-primary mb-0">Mulai Monitoring</button>
                    </form>
                    <button type="button" class="btn btn-outline-danger btn-sm mb-2" data-meeting-leave hidden>Selesai Monitoring</button>
                    <p data-meeting-status role="status" class="mb-2">Siap bergabung.</p>
                    {{-- Selama monitoring, pindah halaman membuka halaman tujuan di atas halaman ini dan klien meeting
                         tetap berjalan di pemutar mini (public/meeting-player.js). --}}
                    <div class="meeting-player" data-meeting-player aria-label="Pemutar meeting">
                        <div class="meeting-player-bar" data-player-handle>
                            <span class="meeting-player-title text-truncate">
                                <i class="fas fa-video" aria-hidden="true"></i>
                                <span class="text-truncate">{{ $training->title }}</span>
                            </span>
                            <span class="meeting-player-actions">
                                <button type="button" class="meeting-player-btn" data-player-size aria-label="Perbesar pemutar" title="Perbesar pemutar"><i class="fas fa-expand-alt" aria-hidden="true"></i></button>
                                <button type="button" class="meeting-player-btn" data-player-expand aria-label="Kembali ke halaman monitoring" title="Kembali ke halaman monitoring"><i class="fas fa-external-link-alt" aria-hidden="true"></i></button>
                                <button type="button" class="meeting-player-btn is-danger" data-player-leave aria-label="Selesai monitoring" title="Selesai monitoring"><i class="fas fa-phone-slash" aria-hidden="true"></i></button>
                                <button type="button" class="meeting-player-btn" data-player-close aria-label="Tutup pemutar" title="Tutup pemutar"><i class="fas fa-times" aria-hidden="true"></i></button>
                            </span>
                        </div>
                        <div class="meeting-player-body">
                            <div data-meeting-client></div>
                        </div>
                        <p class="meeting-player-status text-truncate" data-player-status role="status" aria-live="off"></p>
                    </div>
                @elseif($meetingCode !== $currentMeeting)
                    <p class="mb-0 text-muted">Riwayat rapat {{ $meetingCode }}.</p>
                @else
                    <p class="mb-0 text-muted">Monitoring meeting nonaktif. <a href="{{ route('training.edit', $training) }}">Atur meeting pelatihan</a> untuk mengaktifkannya.</p>
                @endif
            </div>
        </section>

        @if($attendance)
            {{-- Presensi dari catatan meeting: usulan pasangan peserta dan orang di rapat, diperiksa pelatih lalu disimpan. --}}
            <section class="card" id="meeting-attendance" aria-labelledby="meeting-attendance-title">
                <div class="card-header">
                    <h2 class="card-title" id="meeting-attendance-title">Presensi dari meeting</h2>
                </div>
                {{-- Isinya dimuat ulang selama monitoring berjalan dan begitu monitoring selesai (skrip di bawah); pemutar
                     mini ikut menggantinya saat halaman ini dibuka lagi (data-meeting-refresh, public/meeting-player.js). --}}
                <div id="meeting-attendance-content" data-meeting-refresh="attendance"
                    data-url="{{ route('training.meeting.attendance.index', [$training, 'meeting' => $meetingCode]) }}">
                    @include('training.detail.meeting-attendance')
                </div>
            </section>
            <script>
                (() => {
                    const content = document.getElementById('meeting-attendance-content');
                    const monitor = document.querySelector('[data-meeting-monitor]');
                    const REFRESH_MS = 15000;
                    // Pasangan dan presensi yang diubah pelatih tetapi belum disimpan, per id peserta. Dipasang lagi
                    // setiap tabel dimuat ulang, supaya pembetulan selama sesi tidak hilang.
                    const changes = new Map();
                    let timer = null;
                    let loading = false;

                    const isLive = () => content.querySelector('[data-attendance-state]')?.dataset.live === '1';
                    const rows = () => content.querySelectorAll('[data-attendance-row]');

                    function showPerson(row) {
                        const option = row.querySelector('[data-attendance-person]').selectedOptions[0];
                        const status = row.querySelector('[data-attendance-status]');
                        for (const part of ['first', 'punctuality', 'stay', 'camera']) {
                            row.querySelector(`[data-attendance-${part}]`).textContent = option.dataset[part] || '–';
                        }
                        status.value = option.value === '' ? 'tidak_hadir' : 'hadir';
                        // Usulan pasangan hanya tampil selama barisnya belum punya pasangan.
                        const hint = row.querySelector('[data-attendance-hint]');
                        if (hint) hint.hidden = option.value !== '';
                    }

                    // Nama di rapat yang tidak dipilih di baris mana pun.
                    function showUnpaired() {
                        const box = content.querySelector('[data-attendance-unpaired]');
                        const people = content.querySelector('[data-attendance-person]');
                        if (!box || !people) return;
                        const taken = new Set([...content.querySelectorAll('[data-attendance-person]')].map((select) => select.value));
                        const names = [...people.options].filter((option) => option.value && !taken.has(option.value)).map((option) => option.textContent.trim());
                        box.hidden = names.length === 0;
                        box.querySelector('[data-attendance-unpaired-count]').textContent = names.length;
                        box.querySelector('[data-attendance-unpaired-names]').textContent = names.slice(0, 8).join(', ')
                            + (names.length > 8 ? `, dan ${names.length - 8} lainnya` : '');
                    }

                    function restore() {
                        rows().forEach((row) => {
                            const change = changes.get(row.dataset.participant);
                            if (!change) return;
                            const person = row.querySelector('[data-attendance-person]');
                            if (change.person !== undefined) {
                                if ([...person.options].some((option) => option.value === change.person)) {
                                    person.value = change.person;
                                    showPerson(row);
                                } else {
                                    delete change.person;
                                }
                            }
                            if (change.status !== undefined) row.querySelector('[data-attendance-status]').value = change.status;
                        });
                        showUnpaired();
                    }

                    // Selama monitoring berjalan tabel dimuat ulang berkala, juga bila monitoringnya dari perangkat lain.
                    function schedule(delay = REFRESH_MS) {
                        clearTimeout(timer);
                        if (isLive()) timer = setTimeout(reload, delay);
                    }

                    async function reload() {
                        clearTimeout(timer);
                        if (loading) return;
                        // Daftar pilihan yang sedang dibuka tidak diganti di bawah kursor.
                        if (content.contains(document.activeElement) && document.activeElement.tagName === 'SELECT') {
                            timer = setTimeout(reload, 3000);
                            return;
                        }
                        loading = true;
                        try {
                            const response = await fetch(content.dataset.url, { headers: { Accept: 'text/html' } });
                            if (response.ok && !response.redirected) content.innerHTML = await response.text();
                        } catch {
                            // Dicoba lagi di putaran berikutnya.
                        } finally {
                            loading = false;
                            schedule();
                        }
                    }

                    content.addEventListener('change', (event) => {
                        const row = event.target.closest('[data-attendance-row]');
                        if (!row) return;
                        const change = changes.get(row.dataset.participant) ?? {};
                        if (event.target.matches('[data-attendance-person]')) {
                            change.person = event.target.value;
                            delete change.status;
                            showPerson(row);
                        } else if (event.target.matches('[data-attendance-status]')) {
                            change.status = event.target.value;
                        }
                        changes.set(row.dataset.participant, change);
                        showUnpaired();
                    });
                    // Isi kartu juga diganti pemutar mini; di mana pun asalnya, perubahan pelatih dipasang lagi.
                    new MutationObserver(() => {
                        restore();
                        schedule();
                    }).observe(content, { childList: true });

                    // Monitoring di halaman ini: tabel mengikuti begitu ada catatan, dan dimuat ulang saat selesai supaya
                    // yang disimpan adalah catatan akhirnya, bukan keadaan saat halaman dibuka.
                    const soon = (delay) => {
                        clearTimeout(timer);
                        timer = setTimeout(reload, delay);
                    };
                    monitor?.addEventListener('meeting-monitor:started', () => soon(1500));
                    monitor?.addEventListener('meeting-monitor:synced', () => { if (!isLive()) soon(1500); });
                    monitor?.addEventListener('meeting-monitor:stopped', () => soon(800));
                    schedule();
                })();
            </script>
        @endif

        @php
            $startLabel = substr((string) $training->start_time, 0, 5);
            $ruleFields = [
                'meeting_on_time_until' => ['label' => 'Tepat waktu sampai', 'hint' => "Kosong: jam mulai pelatihan ({$startLabel})"],
                'meeting_camera_from' => ['label' => 'Kamera dihitung mulai', 'hint' => "Kosong: jam mulai pelatihan ({$startLabel})"],
                'meeting_camera_until' => ['label' => 'Kamera dihitung sampai', 'hint' => 'Kosong: sampai monitoring selesai'],
            ];
        @endphp
        <section class="card" id="meeting-rules" aria-labelledby="meeting-rules-title">
            <div class="card-header">
                <h2 class="card-title" id="meeting-rules-title">Presensi dan waktu pencatatan</h2>
            </div>
            <div class="card-body">
                <form action="{{ route('training.meeting.rules', $training) }}#meeting-rules" method="POST">
                    @csrf
                    @method('PATCH')
                    @if($training->has_attendance || $training->isOnline())
                        @include('training.partials.attendance-rules', [
                            'training' => $training,
                            'meetingAvailable' => $training->attendanceFromMeeting() || $training->meetingAttendanceAvailable(),
                        ])
                        @unless($training->has_attendance)
                            <p class="text-muted small mt-2 mb-0">Presensi sedang tidak dipakai di pelatihan ini. Memilih "Dari kehadiran di {{ $training->meetingPlatformLabel() ?? 'meeting' }}" menyalakannya lagi.</p>
                        @endunless
                        <hr>
                    @endif
                    <p class="text-sm font-weight-bold mb-1">Waktu pencatatan</p>
                    <p class="text-muted small mb-2">
                        Peserta yang masuk meeting sampai <strong>{{ $training->meetingOnTimeUntil()?->format('H:i') }}</strong> tercatat tepat waktu, setelahnya terlambat.
                        On/off cam dihitung mulai <strong>{{ $training->meetingCameraFrom()?->format('H:i') }}</strong>
                        sampai <strong>{{ $training->meetingCameraUntil()?->format('H:i') ?? 'monitoring selesai' }}</strong>. Waktu ini tidak mengubah kehadiran.
                    </p>
                    <div class="form-row align-items-start">
                        @foreach($ruleFields as $name => $field)
                            <div class="form-group col-sm-6 col-lg-4">
                                <label for="{{ $name }}" class="font-weight-normal mb-1">{{ $field['label'] }}</label>
                                <input type="time" id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror"
                                    value="{{ old($name, substr((string) $training->{$name}, 0, 5)) }}" aria-describedby="{{ $name }}-hint">
                                <small id="{{ $name }}-hint" class="form-text text-muted">{{ $field['hint'] }}</small>
                                @error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-default">Simpan Pengaturan</button>
                </form>
            </div>
        </section>

        <x-data-table :name="$table::KEY" :columns="$table->columns()" class="card" id="meeting-log" role="region" aria-labelledby="meeting-log-title">
            <div class="card-header">
                <h2 class="card-title" id="meeting-log-title">Riwayat aktivitas</h2>
            </div>
            <div id="meeting-activity-content" data-meeting-refresh="activity" data-url="{{ $table->refreshUrl() }}">
                @include('training.detail.meeting-activity')
            </div>
        </x-data-table>

        <section class="card" id="meeting-chat" aria-labelledby="meeting-chat-title">
            <div class="card-header">
                <h2 class="card-title" id="meeting-chat-title">Chat publik</h2>
            </div>
            <div class="card-body">
                @if($meetingAccount && $provider->supportsMonitoring())
                    <p class="text-muted">Chat ke semua peserta tercatat otomatis selama monitoring berjalan. Impor file TXT hanya untuk sesi yang tidak dimonitor, karena chat yang sudah tercatat akan muncul dua kali.</p>
                @endif
                @if($meetingAccount && $provider->supportsChatImport())
                    <form action="{{ route('training.meeting.chat', $training) }}" method="POST" enctype="multipart/form-data" class="mb-3">
                        @csrf
                        <input type="hidden" name="account_revision" value="{{ $monitorRevision }}">
                        <label for="meeting-chat-file" class="d-block">File TXT chat dari sesi ini</label>
                        <x-file-dropzone name="chat_file" id="meeting-chat-file" :extensions="['txt']" accept=".txt,text/plain"
                            :max-mb="1" compact required />
                        <button type="submit" class="btn btn-default btn-sm mt-2">Impor Chat</button>
                    </form>
                @endif
                <div id="meeting-chat-content" data-meeting-refresh="chat" data-url="{{ route('training.meeting.chat.index', [$training, 'meeting' => $meetingCode, ...request()->only(['chat'])]) }}">
                    @include('training.detail.meeting-chat')
                </div>
            </div>
        </section>
    </div>
</section>

@if($meetingAccount && $provider->supportsMonitoring())
    {{-- Klien pemantauan milik platformnya: memuat SDK dan mengirim aktivitas ke rute monitors. --}}
    <script src="{{ asset('meeting-player.js') }}?v={{ filemtime(public_path('meeting-player.js')) }}"></script>
    @includeIf('training.meeting-clients.'.$provider->key())
    <script>
        (() => {
            const content = document.querySelector('#meeting-activity-content');
            const chat = document.querySelector('#meeting-chat-content');
            let update;
            let chatUpdate;
            document.querySelector('[data-meeting-monitor]').addEventListener('meeting-monitor:synced', (event) => {
                if (event.detail?.chats) {
                    clearTimeout(chatUpdate);
                    chatUpdate = setTimeout(async () => {
                        try {
                            const response = await fetch(chat.dataset.url);
                            if (response.ok && !response.redirected) chat.innerHTML = await response.text();
                        } catch {
                            // Chat akan muncul saat halaman dimuat ulang.
                        }
                    }, 300);
                }
                clearTimeout(update);
                update = setTimeout(async () => {
                    try {
                        const response = await fetch(content.dataset.url);
                        if (response.ok && !response.redirected) {
                            // Hanya bagian bertanda data-meeting-live yang diganti; kotak cari dan panel tabel tetap.
                            const fresh = document.createElement('template');
                            fresh.innerHTML = await response.text();
                            const timing = content.querySelector('details')?.open;
                            content.querySelectorAll('[data-meeting-live]').forEach((part) => {
                                const next = fresh.content.querySelector(`[data-meeting-live="${part.dataset.meetingLive}"]`);
                                next ? part.replaceWith(next) : part.remove();
                            });
                            content.append(...fresh.content.querySelectorAll('[data-meeting-live]'));
                            if (timing) content.querySelector('details')?.setAttribute('open', '');
                            window.ModulDataTable?.arrange(content.closest('[data-table]'));
                        }
                    } catch {
                        // Data akan muncul saat riwayat dimuat lagi.
                    }
                }, 300);
            });
        })();
    </script>
@endif
@endsection
