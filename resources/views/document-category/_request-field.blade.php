{{--
    Satu kolom di pengaturan Form Pengajuan: ringkasan yang mudah dibaca, dan panel ubah yang terbuka saat tombol pensil
    diklik. $index = kunci array (atau __INDEX__ di template), $field = isian (DocumentRequestField::toRow() atau old()).
--}}
@php
    use App\Models\DocumentRequestField as Field;
    $key = (string) ($field['key'] ?? '');
    $builtinType = Field::BUILTIN[$key] ?? null;
    $type = $builtinType ?? ($field['type'] ?? Field::TYPE_TEXT);
    // Dari toRow() berupa daftar ekstensi; dari old() berupa nilai centang per kelompok ("doc,docx").
    // Kolom File dari old() tanpa 'extensions' berarti semua centang dilepas; selain itu (kolom baru, tipe lain) bawaan.
    $extensionsValue = array_key_exists('extensions', $field) ? $field['extensions'] : (($field['type'] ?? null) === Field::TYPE_FILE && array_key_exists('label', $field) ? [] : Field::DEFAULT_EXTENSIONS);
    $extensions = collect((array) $extensionsValue)->flatMap(fn ($value) => explode(',', strtolower((string) $value)))->all();
    $hasError = $errors->has("fields.$index.*");
    $name = fn (string $attr) => "fields[{$index}][{$attr}]";
    $id = fn (string $attr) => "f_{$attr}_{$index}";
@endphp
<div class="step-item {{ $hasError ? 'is-editing' : '' }}" data-row>
    <div class="step-summary">
        <span class="step-drag" data-drag-handle title="Seret untuk memindah" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>
        <span class="step-num" data-row-num>1</span>
        <div class="step-text">
            <div class="step-label">
                <span data-view="label">{{ $field['label'] ?? '' }}</span>
                <span class="badge badge-danger-soft" data-view="required" @unless (! empty($field['required'])) hidden @endunless>Wajib</span>
                <span class="badge badge-light border" data-view="type">{{ Field::TYPES[$type] ?? $type }}</span>
                @if ($builtinType)<span class="badge badge-info-soft" title="Kolom inti dipakai OD Report dan Dokumen Builder, jadi tipenya tetap. Label, keterangan, dan batasnya boleh diubah; kolomnya boleh dihapus.">Kolom inti</span>@endif
            </div>
            <div class="step-hint" data-view="help" @unless (filled($field['help'] ?? null)) hidden @endunless>{{ $field['help'] ?? '' }}</div>
            <div class="step-example" data-view="detail"></div>
        </div>
        <div class="step-actions">
            <button type="button" class="btn btn-default btn-sm" data-move="up" title="Pindah ke atas" aria-label="Pindah ke atas"><i class="fas fa-arrow-up"></i></button>
            <button type="button" class="btn btn-default btn-sm" data-move="down" title="Pindah ke bawah" aria-label="Pindah ke bawah"><i class="fas fa-arrow-down"></i></button>
            <button type="button" class="btn btn-default btn-sm" data-edit title="Ubah" aria-label="Ubah"><i class="fas fa-pen"></i></button>
            <button type="button" class="btn btn-default btn-sm text-danger" data-remove title="Hapus" aria-label="Hapus"><i class="fas fa-trash"></i></button>
        </div>
    </div>

    <div class="step-editor">
        <input type="hidden" name="{{ $name('key') }}" value="{{ $key }}">

        <div class="form-row">
            <div class="form-group col-md-7">
                <label class="step-field-label" for="{{ $id('label') }}">Label kolom</label>
                <input type="text" class="form-control @error("fields.$index.label") is-invalid @enderror" id="{{ $id('label') }}" name="{{ $name('label') }}"
                    value="{{ $field['label'] ?? '' }}" maxlength="100" required placeholder="Mis. PIC yang diobservasi" data-field="label">
                @error("fields.$index.label")<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="form-group col-md-5">
                <label class="step-field-label" for="{{ $id('type') }}">Tipe jawaban</label>
                @if ($builtinType)
                    <input type="hidden" name="{{ $name('type') }}" value="{{ $builtinType }}" data-field="type">
                    <input type="text" class="form-control" id="{{ $id('type') }}" value="{{ Field::TYPES[$builtinType] }}" readonly title="Tipe kolom inti tidak bisa diganti">
                    <small class="form-text text-muted">Kolom inti: tipenya tetap.</small>
                @else
                    <select class="custom-select" id="{{ $id('type') }}" name="{{ $name('type') }}" data-field="type">
                        @foreach (Field::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="form-row">
            <div class="form-group col-md-7">
                <label class="step-field-label" for="{{ $id('help') }}">Keterangan <span class="text-muted">(opsional)</span></label>
                <input type="text" class="form-control" id="{{ $id('help') }}" name="{{ $name('help') }}" value="{{ $field['help'] ?? '' }}" maxlength="300"
                    placeholder="Tampil kecil di atas kotak isian" data-field="help">
            </div>
            <div class="form-group col-md-5" data-for-type="text textarea">
                <label class="step-field-label" for="{{ $id('placeholder') }}">Contoh isian <span class="text-muted">(opsional)</span></label>
                <input type="text" class="form-control" id="{{ $id('placeholder') }}" name="{{ $name('placeholder') }}" value="{{ $field['placeholder'] ?? '' }}" maxlength="200"
                    placeholder="Tampil samar di kotak isian">
            </div>
        </div>

        <div class="form-row" data-for-type="text textarea">
            <div class="form-group col-6 col-md-3">
                <label class="step-field-label" for="{{ $id('min_length') }}">Min. karakter</label>
                <input type="number" class="form-control" id="{{ $id('min_length') }}" name="{{ $name('min_length') }}" value="{{ $field['min_length'] ?? '' }}"
                    min="1" max="{{ Field::TEXTAREA_LIMIT }}" placeholder="Bebas" data-field="min_length">
            </div>
            <div class="form-group col-6 col-md-3">
                <label class="step-field-label" for="{{ $id('max_length') }}">Maks. karakter</label>
                <input type="number" class="form-control" id="{{ $id('max_length') }}" name="{{ $name('max_length') }}" value="{{ $field['max_length'] ?? '' }}"
                    min="1" max="{{ Field::TEXTAREA_LIMIT }}" placeholder="{{ Field::TEXT_LIMIT }} / {{ Field::TEXTAREA_LIMIT }}" data-field="max_length">
            </div>
            <div class="col-md-6 small text-muted align-self-center mb-3">Jawaban singkat maks. {{ Field::TEXT_LIMIT }}, jawaban panjang maks. {{ number_format(Field::TEXTAREA_LIMIT, 0, ',', '.') }} karakter.</div>
        </div>

        <div class="form-group" data-for-type="choice">
            <label class="step-field-label" for="{{ $id('options') }}">Pilihan jawaban <span class="text-muted">(satu per baris)</span></label>
            <textarea class="form-control" id="{{ $id('options') }}" name="{{ $name('options') }}" rows="4" placeholder="Baru&#10;Revisi" data-field="options">{{ $field['options'] ?? '' }}</textarea>
            <small class="form-text text-muted">2–{{ Field::MAX_OPTIONS }} pilihan. Lebih dari 6 pilihan tampil sebagai dropdown.</small>
        </div>

        <div data-for-type="file">
            <div class="form-group">
                <span class="step-field-label d-block">Jenis file yang diizinkan</span>
                <div class="d-flex flex-wrap gap-3">
                    @foreach (Field::FILE_GROUPS as $group => $groupExtensions)
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="{{ $id('ext_'.$loop->index) }}" name="{{ $name('extensions') }}[]"
                                value="{{ implode(',', $groupExtensions) }}" @checked(array_intersect($groupExtensions, $extensions) !== []) data-field="extensions" data-group="{{ $group }}">
                            <label class="custom-control-label" for="{{ $id('ext_'.$loop->index) }}">{{ $group }}</label>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-6 col-md-3">
                    <label class="step-field-label" for="{{ $id('max_mb') }}">Maks. MB per file</label>
                    <input type="number" class="form-control" id="{{ $id('max_mb') }}" name="{{ $name('max_mb') }}" value="{{ $field['max_mb'] ?? 10 }}"
                        min="1" max="{{ Field::MAX_MB }}" data-field="max_mb">
                </div>
                <div class="form-group col-6 col-md-3">
                    <label class="step-field-label" for="{{ $id('max_files') }}">Maks. jumlah file</label>
                    <input type="number" class="form-control" id="{{ $id('max_files') }}" name="{{ $name('max_files') }}" value="{{ $field['max_files'] ?? 1 }}"
                        min="1" max="{{ Field::MAX_FILES }}" data-field="max_files">
                </div>
                <div class="form-group col-md-6 align-self-end">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="{{ $id('show_template') }}" name="{{ $name('show_template') }}" value="1"
                            @checked(! empty($field['show_template'])) data-field="show_template">
                        <label class="custom-control-label" for="{{ $id('show_template') }}">Tampilkan tombol unduh template di atas kolom ini</label>
                        <small class="form-text text-muted mt-0">File templatenya diunggah di panel <b>File template</b>.</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="custom-control custom-switch">
                <input type="checkbox" class="custom-control-input" id="{{ $id('required') }}" name="{{ $name('required') }}" value="1"
                    @checked(! empty($field['required'])) data-field="required">
                <label class="custom-control-label" for="{{ $id('required') }}">Wajib diisi</label>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-done>Selesai</button>
        </div>
    </div>
</div>
