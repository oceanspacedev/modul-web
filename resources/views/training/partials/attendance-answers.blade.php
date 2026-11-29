{{--
    Isian form presensi kustom seorang peserta: teks/pilihan sebagai teks, foto sebagai gambar (portal) atau tautan
    (detail peserta). Tidak tampil bila peserta belum mengisi form presensi (mis. presensi lama dengan foto bukti saja).
    Variabel: $participant, $fields (kolom presensi pelatihan), $portal (true di portal peserta).
--}}
@php
    $answeredFields = $participant->attendance_answers
        ? $fields->filter(fn ($field) => $participant->attendanceAnswerTo($field) !== null)
        : collect();
@endphp
@if($answeredFields->isNotEmpty())
    @if($portal ?? false)
        <div class="mt-3 p-3 bg-white rounded border">
            @foreach($answeredFields as $field)
                @php $answer = $participant->attendanceAnswerTo($field); @endphp
                <div class="{{ $loop->last ? '' : 'mb-3' }}">
                    <span class="small font-weight-bold text-dark d-block mb-1 text-break">{{ $field->question }}</span>
                    @if($field->isPhoto())
                        @php $url = \App\Support\StorageUrl::for($answer); @endphp
                        <div class="text-center">
                            <a href="{{ $url }}" target="_blank" rel="noopener" title="Klik untuk perbesar">
                                <img src="{{ $url }}" alt="{{ $field->question }}" class="img-fluid rounded border shadow-sm" style="max-height: 220px; object-fit: contain;">
                            </a>
                        </div>
                    @else
                        <span class="small text-dark d-block text-break" style="white-space: pre-line;">{{ $answer }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <dl class="participant-detail-meta mb-0">
            @foreach($answeredFields as $field)
                @php $answer = $participant->attendanceAnswerTo($field); @endphp
                <dt class="font-weight-normal text-muted text-break">{{ $field->question }}</dt>
                <dd class="mb-1 text-break" style="white-space: pre-line;">
                    @if($field->isPhoto())
                        @php $url = \App\Support\StorageUrl::for($answer); @endphp
                        <span class="participant-detail-links">
                            <a href="{{ $url }}" target="_blank" rel="noopener"><i class="fas fa-image"></i> Lihat foto</a>
                            <a href="{{ $url }}" target="_blank" rel="noopener" download><i class="fas fa-download"></i> Unduh</a>
                        </span>
                    @else
                        {{ $answer }}
                    @endif
                </dd>
            @endforeach
        </dl>
    @endif
@endif
