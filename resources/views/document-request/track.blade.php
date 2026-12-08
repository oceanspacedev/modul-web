@extends('layout.main_template')

@php
    $category = $documentRequest?->category;
    $stageNames = App\Models\OdDocument::REQUEST_STAGES;
@endphp

@section('content')
<section class="content-header">
    <div class="@auth container-fluid @else container @endauth">
        <x-page-header title="Lacak Permintaan Dokumen" subtitle="Masukkan kode tiket, mis. IK-20261118-AB12 atau HD-2026-00012" eyebrow="Permintaan Dokumen">
            <x-slot:actions>
                <a href="{{ route('document-request.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Ajukan baru</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="@auth container-fluid @else container @endauth">
        <x-flash />

        @if (session('submitted') && $documentRequest)
            <div class="alert alert-success">
                <strong>Pengajuan terkirim.</strong> Simpan kode <strong class="text-break">{{ $documentRequest->code }}</strong> untuk melacak.
                <div class="mt-2 d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-copy="{{ route('document-request.track', ['kode' => $documentRequest->code]) }}"><i class="far fa-copy"></i> Salin link lacak</button>
                    @if ($adminWhatsapp)
                        <a class="btn btn-light btn-sm" target="_blank" rel="noopener"
                            href="https://wa.me/{{ $adminWhatsapp }}?text={{ rawurlencode("Halo tim OD, saya {$documentRequest->nama} mengajukan permintaan dokumen {$documentRequest->code}.") }}">
                            <i class="fab fa-whatsapp"></i> Kabari tim OD
                        </a>
                    @endif
                </div>
            </div>
        @endif

        <form action="{{ route('document-request.track') }}" method="GET" class="card">
            <div class="card-body d-flex flex-wrap flex-sm-nowrap gap-2">
                <input type="text" name="kode" class="form-control flex-fill min-w-0" value="{{ $code }}" placeholder="KODE-YYYYMMDD-XXXX / HD-YYYY-NNNNN" aria-label="Kode tiket" required style="text-transform: uppercase;">
                <button type="submit" class="btn btn-primary flex-shrink-0">Lacak</button>
            </div>
            <div class="card-footer small" id="myTickets" hidden>Pengajuan di perangkat ini: <span></span></div>
        </form>

        @if ($code !== '' && ! $documentRequest)
            <div class="alert alert-warning">Kode <strong class="text-break">{{ $code }}</strong> tidak ditemukan. Periksa kembali penulisannya.</div>
        @endif

        @if ($documentRequest)
            @php
                $progress = $documentRequest->progress();
                $priority = $documentRequest->topPriority();
                $released = $documentRequest->releasedCount();
            @endphp
            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            <div class="text-muted small text-break">
                                {{ $documentRequest->code }} · {{ $category?->label() }}@if ($documentRequest->helpdesk_ticket_number) · Helpdesk {{ $documentRequest->helpdesk_ticket_number }}@endif
                            </div>
                            <h3 class="h5 mb-1">{{ $documentRequest->stage() }}</h3>
                            <div class="small text-muted text-break">
                                {{ $documentRequest->nama }} · {{ $documentRequest->departemen }} · WA {{ $documentRequest->maskedWhatsapp() }} · {{ $documentRequest->maskedEmail() }}
                            </div>
                        </div>
                        <div class="text-sm-right">
                            <div class="h4 mb-0">{{ $progress }}%</div>
                            <div class="small text-muted">{{ $released }} dari {{ $documentRequest->processes->count() }} dokumen selesai</div>
                        </div>
                    </div>
                    <div class="progress mt-3" style="height: 8px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $progress }}%" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small text-muted mt-2">
                        @if ($priority)<span>Prioritas <span class="badge {{ App\Models\DocumentRequest::priorityBadgeClass($priority) }}">{{ $priority }}</span></span>@endif
                        <span>Diajukan {{ $documentRequest->created_at->format('d/m/Y H:i') }}</span>
                        <span>Diperbarui {{ $documentRequest->updated_at->format('d/m/Y H:i') }}</span>
                        @if ($documentRequest->jadwal_observasi)
                            <span class="text-dark"><i class="far fa-calendar-check"></i> Observasi {{ $documentRequest->jadwal_observasi->locale('id')->translatedFormat('l, d F Y') }}</span>
                        @endif
                    </div>
                </div>
            </div>

            @if ($released && filled($cloud['url']))
                <div class="alert alert-success">
                    <strong>Dokumen sudah rilis.</strong> Unduh di <a href="{{ $cloud['url'] }}" target="_blank" rel="noopener" class="alert-link text-break">{{ $cloud['url'] }}</a>
                    @if ($cloud['user']) · user <code class="text-break">{{ $cloud['user'] }}</code>@endif
                    @if ($cloud['password']) · password <code class="text-break">{{ $cloud['password'] }}</code>@endif
                </div>
            @endif

            @foreach ($documentRequest->processes as $process)
                @php($stage = $process->publicStage())
                @php($stopped = in_array($stage, [App\Models\OdDocument::STAGE_CANCELLED, App\Models\OdDocument::STAGE_REJECTED], true))
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <strong class="min-w-0 text-break">{{ $loop->iteration }}. {{ $process->title }}</strong>
                            <span class="badge flex-shrink-0 {{ $process->isReleased() ? 'badge-success' : ($stopped ? App\Models\DocumentRequest::stageBadgeClass($stage) : 'badge-info') }}">{{ $stage }}</span>
                        </div>
                        <div class="d-flex gap-1 mt-2" aria-hidden="true">
                            @foreach ($stageNames as $index => $name)
                                <div class="flex-fill rounded {{ ! $stopped && $index <= $process->stageIndex() ? 'bg-success' : 'bg-gray-100' }}" style="height: 6px;" title="{{ $name }}"></div>
                            @endforeach
                        </div>
                        @if ($process->isRejected())
                            <div class="small text-danger mt-2 text-break" style="white-space: pre-line;"><strong>Alasan penolakan:</strong> {{ $process->reject_reason }}</div>
                        @endif
                        @if ($process->jenis_pengajuan)
                            <div class="small text-muted mt-2 text-break">{{ $category?->name }} {{ strtolower($process->jenis_pengajuan) }}</div>
                        @endif
                        @if ($process->isReleased() && $process->hasFile())
                            <a href="{{ $process->fileLink() }}" target="_blank" rel="noopener" class="btn btn-success btn-sm mt-2"><i class="fas fa-file-download"></i> Buka file</a>
                        @endif
                    </div>
                </div>
            @endforeach

            <div class="card">
                <div class="card-header"><h3 class="card-title">Riwayat</h3></div>
                <div class="card-body p-0">
                    @foreach ($documentRequest->timeline() as $step)
                        <div class="px-3 py-2 border-bottom small d-flex flex-wrap justify-content-between gap-2 {{ $step['done'] ? '' : 'text-muted' }}">
                            <span><i class="{{ $step['done'] ? 'fas fa-check-circle text-success' : 'far fa-circle' }} mr-1"></i> <strong>{{ $step['name'] }}</strong></span>
                            <span class="text-muted">{{ $step['at']?->format('d/m/Y H:i') ?? '-' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header"><h3 class="card-title">Komentar</h3></div>
                <div class="card-body p-0">
                    @forelse ($documentRequest->comments as $comment)
                        <div class="px-3 py-2 border-bottom small">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <strong class="min-w-0 text-break">{{ $comment->user?->nama_lengkap ?? 'Tim OD' }}</strong>
                                <span class="text-muted">{{ $comment->created_at->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="text-break" style="white-space: pre-line;">{{ $comment->body }}</div>
                        </div>
                    @empty
                        <p class="px-3 py-2 small text-muted mb-0">Belum ada komentar dari tim OD.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</section>
@endsection

@section('footer')
<script>
    (function () {
        const KEY = 'ik_my_tickets';
        let tickets = [];
        try { tickets = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { tickets = []; }

        @if ($documentRequest)
            tickets = [@json($documentRequest->code), ...tickets.filter(t => t !== @json($documentRequest->code))].slice(0, 20);
            try { localStorage.setItem(KEY, JSON.stringify(tickets)); } catch (e) { /* penyimpanan diblokir */ }
        @endif

        const box = document.getElementById('myTickets');
        if (tickets.length) {
            const base = @json(route('document-request.track'));
            box.querySelector('span').innerHTML = tickets.map(t => `<a href="${base}?kode=${encodeURIComponent(t)}" class="mr-2">${t.replace(/[^A-Z0-9-]/g, '')}</a>`).join('');
            box.hidden = false;
        }

        document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', () => {
            navigator.clipboard.writeText(button.dataset.copy).then(() => { button.innerHTML = '<i class="fas fa-check"></i> Disalin'; });
        }));
    })();
</script>
@endsection
