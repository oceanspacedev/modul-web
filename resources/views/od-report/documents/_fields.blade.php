@php
    $defaultStatus = $statuses->firstWhere('type', App\Models\OdDocumentStatus::TYPE_OPEN);
@endphp

<div class="form-group">
    <label for="title">Judul dokumen</label>
    <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title" maxlength="250" required
        value="{{ old('title', $document?->title) }}">
    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="form-row">
    <div class="form-group col-sm-6">
        <label for="jenis">Jenis</label>
        <select class="custom-select @error('jenis') is-invalid @enderror" id="jenis" name="jenis" required>
            @foreach ($categories as $category)
                <option value="{{ $category->code }}" data-memo="{{ App\Exports\OdAchievementYearExport::isMemo($category->code) ? 1 : 0 }}" @selected(old('jenis', $document?->jenis) === $category->code)>{{ $category->code }}</option>
            @endforeach
        </select>
        @error('jenis')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="form-group col-sm-6">
        <label for="badan_usaha">Badan usaha</label>
        <input type="text" class="form-control @error('badan_usaha') is-invalid @enderror" id="badan_usaha" name="badan_usaha" maxlength="120"
            list="badanUsahaList" value="{{ old('badan_usaha', $document && $document->badan_usaha !== '-' ? $document->badan_usaha : '') }}">
        <datalist id="badanUsahaList">
            @foreach (App\Models\OdDocument::BADAN_USAHA as $bu)
                <option value="{{ $bu }}">
            @endforeach
        </datalist>
        @error('badan_usaha')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<div class="form-row">
    <div class="form-group col-12">
        <label for="od_document_status_id">Status</label>
        <select class="custom-select @error('od_document_status_id') is-invalid @enderror" id="od_document_status_id" name="od_document_status_id" required>
            @foreach ($statuses as $status)
                <option value="{{ $status->id }}" data-done="{{ $status->isDone() ? 1 : 0 }}" @selected((int) old('od_document_status_id', $document?->od_document_status_id ?? $defaultStatus?->id) === $status->id)>{{ $status->name }}</option>
            @endforeach
        </select>
        @error('od_document_status_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

{{-- Muncul untuk SE, MEMO, dan jenis lain di tab SE & MEMO pada Ekspor Achievement Tahunan. --}}
<div class="form-group" id="processedByField" hidden>
    <label for="diproses_oleh">Diproses oleh <span class="text-muted font-weight-normal">(opsional)</span></label>
    <input type="text" class="form-control @error('diproses_oleh') is-invalid @enderror" id="diproses_oleh" name="diproses_oleh" maxlength="100"
        value="{{ old('diproses_oleh', $document?->diproses_oleh) }}">
    @error('diproses_oleh')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

@if ($document?->hasFile())
    <div class="form-group small">
        File: <a href="{{ route('od-report.documents.file', $document) }}" target="_blank"><i class="fas fa-paperclip"></i> {{ $document->file_name }}</a>
    </div>
@endif

{{-- Muncul saat status selesai dipilih (rilis). --}}
<div class="form-group" id="releaseFileField" hidden>
    <label for="file">File dokumen <span class="text-muted font-weight-normal">({{ $document?->hasFile() ? 'ganti, opsional' : 'opsional' }})</span></label>
    <x-file-dropzone name="file" id="file" compact :max-mb="50"
        :extensions="['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx']" types="PDF, Word, Excel, atau PowerPoint" />
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const field = document.getElementById('releaseFileField');
        const form = field.closest('form');
        const status = form.querySelector('[name="od_document_status_id"]');
        const jenis = form.querySelector('[name="jenis"]');
        function sync() {
            field.hidden = status.options[status.selectedIndex]?.dataset.done !== '1';
            document.getElementById('processedByField').hidden = jenis.options[jenis.selectedIndex]?.dataset.memo !== '1';
        }
        status.addEventListener('change', sync);
        jenis.addEventListener('change', sync);
        sync();
    });
</script>

<div class="form-group mb-0">
    <label for="catatan">Catatan</label>
    <textarea class="form-control @error('catatan') is-invalid @enderror" id="catatan" name="catatan" rows="2" maxlength="300">{{ old('catatan', $document?->catatan) }}</textarea>
    @error('catatan')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
