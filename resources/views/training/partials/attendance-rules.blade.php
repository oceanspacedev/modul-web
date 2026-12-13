{{--
    Pilihan sumber presensi pada halaman buat, edit, dan monitoring.

    $training          pelatihan yang diubah, atau null di form buat
    $meetingAvailable  presensi dari meeting bisa dipilih. Di form buat/edit ini hanya keadaan awal: pilihannya
                       mengikuti isian platform dan monitoring di form yang sama (lihat skrip di bawah)
    $hasRecords        pelatihan ini sudah punya catatan meeting (atau presensinya sudah dari meeting), jadi di form
                       edit pilihannya tetap ada walau monitoring dimatikan, selama pelatihannya online
    $preferMeeting     form buat: begitu presensi dari meeting bisa dipilih (monitoring dinyalakan), pilihan itu yang
                       terpilih, selama pelatih belum memilih sendiri. Memakai monitoring berarti kehadiran sudah
                       terekam, jadi presensi yang diisi peserta tidak diperlukan lagi

    Isian lain di halaman yang hanya berlaku untuk presensi di portal diberi atribut data-attendance-manual-only.
    Yang ingin tampil tepat di bawah pilihan "di portal" didorong halaman pemakainya ke stack
    `attendance-manual-options` sebelum partial ini disertakan.
--}}
@php
    use App\Models\Training;

    $source = old('attendance_source', $training?->attendance_source ?? Training::ATTENDANCE_MANUAL);
    $fromMeeting = $source === Training::ATTENDANCE_FROM_MEETING && $meetingAvailable;
    $platformLabel = $training?->meetingPlatformLabel() ?? 'meeting';
    $hasRecords = $hasRecords ?? false;
    $preferMeeting = $preferMeeting ?? false;
    $availableHint = 'Peserta yang tercatat bergabung akan dipilih hadir. Setelah sesi, cocokkan nama lalu simpan presensi. Peserta tidak perlu mengisi form presensi. Evaluasi dan posttest bisa dikerjakan tanpa menunggu rekap. Kamera tidak menentukan kehadiran.';
    $unavailableHint = 'Perlu pelatihan online dengan monitoring meeting yang aktif dan akun penyelenggaranya.';
@endphp

<div data-attendance-rules data-meeting-available="{{ $meetingAvailable ? '1' : '0' }}" data-has-records="{{ $hasRecords ? '1' : '0' }}"
    data-prefer-meeting="{{ $preferMeeting ? '1' : '0' }}">
    <fieldset class="mb-0">
        <legend class="text-sm font-weight-bold mb-1">Cara presensi</legend>
        <div class="custom-control custom-radio">
            <input type="radio" class="custom-control-input" id="attendance_source_manual" name="attendance_source"
                value="{{ Training::ATTENDANCE_MANUAL }}" @checked(! $fromMeeting)>
            <label class="custom-control-label font-weight-normal" for="attendance_source_manual">Peserta mengisi presensi di portal</label>
            <small class="form-text text-muted mt-0">Buka presensi saat sesi berlangsung. Peserta dapat mengerjakan pretest sebelum absen. Evaluasi dan posttest hanya untuk peserta yang sudah tercatat Hadir.</small>
        </div>
        {{-- Pilihan tambahan presensi di portal (mis. foto bukti), tepat di bawah pilihannya. --}}
        <div class="pl-4">@stack('attendance-manual-options')</div>
        <div class="custom-control custom-radio mt-2">
            <input type="radio" class="custom-control-input" id="attendance_source_meeting" name="attendance_source"
                value="{{ Training::ATTENDANCE_FROM_MEETING }}" @checked($fromMeeting) @disabled(! $meetingAvailable) data-attendance-meeting-option>
            <label class="custom-control-label font-weight-normal" for="attendance_source_meeting">Dari kehadiran di <span data-attendance-platform>{{ $platformLabel }}</span></label>
            <small class="form-text text-muted mt-0" data-attendance-meeting-hint data-available="{{ $availableHint }}" data-unavailable="{{ $unavailableHint }}">{{ $meetingAvailable ? $availableHint : $unavailableHint }}</small>
            {{-- Hanya di form buat/edit: membawa pelatih ke isian yang membuat pilihan ini bisa dipakai. --}}
            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-attendance-fix hidden></button>
        </div>
        @error('attendance_source')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </fieldset>

</div>

<script>
    (() => {
        const box = document.querySelector('[data-attendance-rules]');
        const manual = box.querySelector('#attendance_source_manual');
        const meeting = box.querySelector('[data-attendance-meeting-option]');
        const hint = box.querySelector('[data-attendance-meeting-hint]');
        const fix = box.querySelector('[data-attendance-fix]');
        // Hanya ada di form buat/edit: di sana ketersediaan mengikuti platform dan monitoring yang sedang diisi.
        const platform = document.getElementById('meeting_platform');
        const monitoring = document.getElementById('meeting_monitoring_enabled');
        const platformLabel = () => platform?.selectedOptions[0]?.dataset.label || 'meeting';

        // Yang masih kurang supaya presensi dari meeting bisa dipilih: penjelasannya, dan isian yang perlu diubah.
        function missing() {
            if (!platform || !monitoring) return box.dataset.meetingAvailable === '1' ? null : { text: hint.dataset.unavailable };
            if (platform.value === '') return { text: 'Hanya untuk pelatihan online.', field: platform, action: 'Pilih platform meeting' };
            if (box.dataset.hasRecords === '1') return null;
            if (platform.selectedOptions[0]?.dataset.monitoring !== '1') return { text: `Kehadiran di ${platformLabel()} tidak bisa direkam, jadi tidak bisa dijadikan presensi.` };
            if (!monitoring.checked) return { text: `Perlu monitoring ${platformLabel()} supaya kehadirannya terekam.`, field: monitoring, action: 'Nyalakan monitoring' };
            return null;
        }

        // Pilihan "dari meeting" yang gugur karena monitoring dimatikan kembali terpilih saat monitoring menyala lagi,
        // kecuali pelatih sudah memilih sendiri di antaranya.
        let restoreMeeting = false;
        // Form buat: selama pelatih belum memilih sendiri, monitoring yang menyala berarti presensinya dari meeting.
        let preferMeeting = box.dataset.preferMeeting === '1';
        let fixField = null;

        function refresh() {
            const lacking = missing();
            const can = lacking === null;
            meeting.disabled = !can;
            if (!can && meeting.checked) {
                manual.checked = true;
                restoreMeeting = true;
            } else if (can && (restoreMeeting || preferMeeting)) {
                meeting.checked = true;
                restoreMeeting = false;
            }
            hint.textContent = can ? hint.dataset.available : lacking.text;
            fixField = lacking?.field ?? null;
            fix.hidden = fixField === null;
            fix.textContent = lacking?.action ?? '';
            if (platform) box.querySelector('[data-attendance-platform]').textContent = platformLabel();

            document.querySelectorAll('[data-attendance-manual-only]').forEach((part) => { part.hidden = meeting.checked; });
            box.dispatchEvent(new CustomEvent('attendance-source:change', { bubbles: true, detail: { fromMeeting: meeting.checked } }));
        }

        box.addEventListener('change', (event) => {
            if (event.target.name !== 'attendance_source') return;
            restoreMeeting = false;
            preferMeeting = false;
            refresh();
        });
        // Isiannya bisa berada di langkah form yang sedang tersembunyi: halaman pemakainya menampilkannya lebih dulu
        // (event attendance-source:reveal), baru isiannya disorot.
        fix.addEventListener('click', () => {
            if (!fixField) return;
            const field = fixField;
            box.dispatchEvent(new CustomEvent('attendance-source:reveal', { bubbles: true, detail: { field } }));
            setTimeout(() => {
                field.closest('.form-group, .custom-control')?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                // Pilihan yang dibungkus select2 dibuka langsung; fokus ke <select> aslinya tidak terlihat.
                if (typeof $ !== 'undefined' && $(field).hasClass('select2-hidden-accessible')) {
                    $(field).select2('open');
                } else {
                    field.focus({ preventScroll: true });
                }
            }, 50);
        });
        platform?.addEventListener('change', refresh);
        monitoring?.addEventListener('change', refresh);
        refresh();
    })();
</script>
