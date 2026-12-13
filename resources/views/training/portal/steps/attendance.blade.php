{{--
    Kartu langkah Presensi Kehadiran di portal peserta. Urutan dan nomor langkahnya diatur pemateri (Training::portalSteps()); variabel
    lain berasal dari training/portal/index.blade.php.
--}}
<!-- KONFIRMASI KEHADIRAN (tidak tampil bila pelatihan tanpa presensi) -->
@if($training->has_attendance)
@php $attendanceLabel = $participant->attendanceLabel($training); @endphp
<div class="content-card" id="attendanceCard">
    <div class="content-card-header flex-wrap">
        <span><span class="badge badge-primary mr-1">Langkah {{ $stepNumber['attendance'] }}</span> Presensi Kehadiran</span>
        <div class="d-flex align-items-center gap-2">
            @if($participant->attendance_status === 'hadir')
                <span class="badge badge-success" id="attendanceBadge">Hadir</span>
            @elseif($attendanceLabel === 'Tidak Hadir')
                <span class="badge badge-danger" id="attendanceBadge">Tidak Hadir</span>
            @else
                <span class="badge badge-warning" id="attendanceBadge">{{ $attendanceLabel }}</span>
            @endif
            <span id="liveIndicator" class="d-flex align-items-center gap-1" title="Halaman ini memperbarui status secara otomatis">
                <span class="live-dot"></span>
                <span class="text-muted text-xs">Live</span>
            </span>
        </div>
    </div>

    @if($participant->attendance_status === 'hadir')
        <div class="alert alert-success mb-0" id="attendanceBody">
            <div class="d-flex align-items-center mb-1">
                <i class="fas fa-check-circle fa-lg mr-2"></i>
                <strong>Kehadiran Anda Telah Terverifikasi</strong>
            </div>
            <p class="small mb-0">
                Dicatat pada {{ \Carbon\Carbon::parse($participant->attended_at)->translatedFormat('j F Y, H:i') }} WIB.
            </p>

            @if($participant->attendance_proof)
                <div class="mt-3 p-3 bg-white rounded border">
                    <span class="small font-weight-bold text-dark d-block mb-2">
                        <i class="fas fa-camera mr-1 text-primary"></i> {{ $proofText['shown'] }}:
                    </span>
                    <div class="text-center">
                        <a href="{{ $participant->attendance_proof_url }}" target="_blank" title="Klik untuk perbesar">
                            <img src="{{ $participant->attendance_proof_url }}" alt="Bukti Kehadiran" class="img-fluid rounded border shadow-sm" style="max-height: 220px; object-fit: contain;">
                        </a>
                        <small class="text-muted d-block mt-1 font-italic">
                            <i class="fas fa-external-link-alt mr-1"></i> Klik gambar untuk melihat ukuran penuh
                        </small>
                    </div>
                </div>
            @endif

            @include('training.partials.attendance-answers', ['participant' => $participant, 'fields' => $training->attendanceFields, 'portal' => true])
        </div>
    @elseif($closedMessage && $attendanceLabel === 'Belum Absen')
        <p class="text-muted small mb-0">Presensi ditutup.</p>
    @elseif($attendanceLabel === 'Perlu dicek')
        <div class="alert alert-warning mb-0" id="attendanceBody">Presensi perlu diperiksa oleh pemateri. Hubungi pemateri untuk memastikan kehadiran Anda.</div>
    @elseif($attendanceLabel === 'Tidak Hadir' && $participant->attendance_status === 'pending')
        <div class="alert alert-secondary mb-0" id="attendanceBody">Presensi sudah ditutup. Tidak ada konfirmasi kehadiran.</div>
    @elseif($participant->attendance_status === 'tidak_hadir')
        <div class="alert alert-danger mb-0" id="attendanceBody">
            <div class="d-flex align-items-center mb-1">
                <i class="fas fa-times-circle fa-lg mr-2"></i>
                <strong>Konfirmasi Tidak Hadir Telah Dicatat</strong>
            </div>
            @if($participant->attendance_notes)
                <div class="small mt-1 text-break">Keterangan: {{ $participant->attendance_notes }}</div>
            @endif
        </div>
    @else
        {{-- BELUM ABSEN (STATUS: PENDING) --}}
        {{-- Batas waktu presensi: selalu ada (tersembunyi bila tertutup atau tanpa batas waktu), seperti pretest/posttest. --}}
        @include('training.partials.portal-deadline', ['phase' => 'attendance'])

        @if(! $training->isAttendanceOpen())
            <div class="text-center py-4" id="attendanceBody" data-state="locked">
                <span class="empty-state-icon"><i class="fas fa-user-clock"></i></span>
                <h6 class="mb-1" data-attendance-locked-title>{{ $training->phaseTimedOut('attendance') ? $attendanceLockedText['closedTitle'] : $attendanceLockedText['title'] }}</h6>
                <p class="text-muted small mb-0" style="max-width: 480px; margin: 0 auto;" data-locked-text="attendance"
                    data-default="{{ $attendanceLockedText['default'] }}" data-scheduled="{{ $attendanceLockedText['scheduled'] }}" data-timed-out="{{ $attendanceLockedText['timedOut'] }}">
                    @if($attendanceOpensAt)
                        {{ $attendanceLockedText['scheduled'] }}{{ \App\Models\Training::timeLabel($attendanceOpensAt) }} WIB.
                    @elseif($training->phaseTimedOut('attendance'))
                        {{ $attendanceLockedText['timedOut'] }}
                    @else
                        {{ $attendanceLockedText['default'] }}
                    @endif
                </p>
            </div>
        @else
            <div id="attendanceBody" data-state="open">
            <p class="text-muted small mb-3">
                Sesi presensi telah dibuka! Silakan lakukan konfirmasi kehadiran Anda untuk pelatihan ini:
            </p>

            @if($training->hasAttendanceForm())
                {{-- Form presensi yang disusun pemateri: kolomnya diisi saat menekan "Saya Hadir". --}}
                <form action="/training/portal/{{ $participant->token }}/attendance" method="POST" enctype="multipart/form-data" id="attendanceForm" data-custom-form>
                    @csrf
                    <input type="hidden" name="status" value="hadir">

                    @foreach($training->attendanceFields as $attendanceField)
                        @php
                            $old = old('answers.'.$attendanceField->id);
                            $old = is_scalar($old) ? (string) $old : '';
                        @endphp
                        <fieldset class="form-group mb-3">
                            <legend class="small font-weight-bold text-dark mb-1 text-break">
                                @if(filled($attendanceField->section))
                                    <span class="d-block text-muted font-weight-normal">{{ $attendanceField->section }}</span>
                                @endif
                                {{ $attendanceField->question }}
                                @if($attendanceField->is_required)
                                    <span class="text-danger">*</span>
                                @else
                                    <span class="text-muted font-weight-normal">(opsional)</span>
                                @endif
                            </legend>
                            @include('training.portal.partials.form-answer', ['question' => $attendanceField, 'field' => 'answers['.$attendanceField->id.']', 'old' => $old])
                            @unless($attendanceField->isPhoto())
                                @error('answers.'.$attendanceField->id)<small class="text-danger d-block mt-1">{{ $message }}</small>@enderror
                            @endunless
                        </fieldset>
                    @endforeach

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="fas fa-check-circle mr-1"></i> Saya Hadir
                        </button>

                        <button type="button" class="btn btn-default px-4" data-toggle="collapse" data-target="#notAttendBox">
                            Tidak Hadir
                        </button>
                    </div>
                </form>
            @else
            @if($training->require_attendance_proof)
                <div class="alert alert-info py-2 px-3 small mb-3" id="proofInfoBox">
                    <i class="fas fa-info-circle mr-1"></i> <strong>{{ $proofText['requiredTitle'] }}:</strong> {{ $proofText['required'] }}
                </div>
            @else
                <div class="d-none" id="proofInfoBox"></div>
            @endif

            <form action="/training/portal/{{ $participant->token }}/attendance" method="POST" enctype="multipart/form-data" id="attendanceForm">
                @csrf
                <input type="hidden" name="status" value="hadir">

                <div id="proofFieldWrapper" class="{{ $training->require_attendance_proof ? '' : 'd-none' }}">
                    <div class="form-group mb-3">
                        <label class="small font-weight-bold text-dark mb-1" for="attendanceProofInput">
                            {{ $proofText['upload'] }} <span class="text-danger">*</span>
                        </label>
                        {{-- Tanpa batas ukuran di browser: foto besar diperkecil dulu di perangkat (shrinkAttendanceProof). --}}
                        <x-file-dropzone name="attendance_proof" id="attendanceProofInput" :extensions="['jpg', 'jpeg', 'png', 'webp']"
                            accept="image/png, image/jpeg, image/jpg, image/webp" :max-mb="false" compact types="JPG, PNG, atau WEBP"
                            :title="rtrim($proofText['pick'], '.')" :required="(bool) $training->require_attendance_proof" />
                        <small class="form-text text-muted">{{ $proofText['hint'] }}</small>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="fas fa-check-circle mr-1"></i> Saya Hadir
                    </button>

                    <button type="button" class="btn btn-default px-4" data-toggle="collapse" data-target="#notAttendBox">
                        Tidak Hadir
                    </button>
                </div>
            </form>
            @endif

            {{-- Saat "Tidak Hadir" dibuka, isian kehadiran (foto, kolom form) disembunyikan: cukup menulis alasan. --}}
            <div class="collapse mt-3" id="notAttendBox">
                <form action="/training/portal/{{ $participant->token }}/attendance" method="POST" class="p-3 border rounded bg-light">
                    @csrf
                    <input type="hidden" name="status" value="tidak_hadir">
                    <div class="form-group mb-3">
                        <label class="small font-weight-bold mb-1">Alasan Tidak Hadir:</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Tuliskan keterangan..." required></textarea>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-danger btn-sm px-3">
                            Simpan Keterangan
                        </button>
                        <button type="button" class="btn btn-default btn-sm px-3" data-toggle="collapse" data-target="#notAttendBox">
                            Kembali
                        </button>
                    </div>
                </form>
            </div>
            </div>
        @endif
    @endif
</div>
@endif
