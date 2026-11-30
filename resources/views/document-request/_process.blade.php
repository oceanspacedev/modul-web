{{-- Satu kartu dokumen di form Permintaan Dokumen. $i = indeks (atau __INDEX__ di template), $process = nilai lama,
     $categories = kategori yang dibuka, $chosen = id kategori terpilih. Judul dan prioritas selalu ada; kolom lainnya
     mengikuti Form Pengajuan tiap kategori (DocumentRequestForm). Kolom kategori yang tidak dipilih disembunyikan dan
     dinonaktifkan supaya tidak ikut terkirim; JavaScript form menyesuaikannya saat kategori diganti. --}}
@php
    // Titik prioritas: isian status yang sama di tema terang dan gelap (kontras >= 3:1 di kedua permukaan).
    $priorityColors = ['Urgent' => 'var(--danger-solid)', 'High' => '#ea580c', 'Medium' => '#ca8a04', 'Low' => 'var(--success-solid)'];
    $chosenCategory = $categories->firstWhere('id', $chosen);
    $optional = '<span class="text-muted font-weight-normal">(opsional)</span>';
@endphp
<div class="request-doc" data-process>
    <div class="request-doc-head gap-2">
        <span><span class="request-doc-number" data-process-number>1</span> Dokumen</span>
        <button type="button" class="btn btn-link btn-sm text-danger ml-auto p-0 flex-shrink-0" data-remove-process><i class="fas fa-trash-alt"></i> Hapus</button>
    </div>
    <div class="request-doc-body">
        <div class="form-group">
            <label for="proses-{{ $i }}-judul">Judul dokumen <span class="text-danger">*</span></label>
            <input type="text" class="form-control @error("proses.$i.judul") is-invalid @enderror" id="proses-{{ $i }}-judul" name="proses[{{ $i }}][judul]" maxlength="200" required
                value="{{ $process['judul'] ?? '' }}" placeholder="{{ $chosenCategory?->hasTemplate() ? 'Contoh: Admin Gudang' : 'Contoh: Penerimaan barang di gudang' }}" data-title-input>
            <div class="invalid-feedback{{ $errors->has("proses.$i.judul") ? ' d-block' : '' }}" data-feedback="proses[{{ $i }}][judul]">{{ $errors->first("proses.$i.judul") }}</div>
        </div>

        @foreach ($categories as $category)
            @php $active = $chosen === $category->id; @endphp
            <fieldset data-category-fields="{{ $category->id }}" @if (! $active) hidden disabled @endif>
                @foreach (App\Support\DocumentRequestForm::fields($category) as $field)
                    @php
                        $id = "proses-{$i}-{$category->id}-{$field->key}";
                        $name = "proses[{$i}][{$field->key}]";
                        $error = $active ? ($errors->first("proses.$i.{$field->key}") ?: $errors->first("proses.$i.{$field->key}.*")) : null;
                        $value = $active && is_string($process[$field->key] ?? null) ? $process[$field->key] : '';
                        $label = e($field->label).' '.($field->required ? '<span class="text-danger">*</span>' : $optional);
                    @endphp
                    <div class="form-group">
                        @if ($field->type === App\Models\DocumentRequestField::TYPE_CHOICE && count((array) $field->options) <= 6)
                            <label id="{{ $id }}">{!! $label !!}</label>
                        @else
                            <label for="{{ $id }}">{!! $label !!}</label>
                        @endif

                        @if ($field->isFile() && $field->show_template && $category->hasTemplate())
                            {{-- Template diunduh dulu, diisi, lalu diunggah di kolom ini. --}}
                            <div class="request-template mb-2">
                                @if (filled($field->help))<p class="small text-muted mb-2 text-break">{{ $field->help }}</p>@endif
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="{{ route('document-request.template', $category) }}" class="btn btn-default btn-sm"><i class="fas fa-download"></i> Unduh template</a>
                                    @if ($category->hasExample())
                                        <a href="{{ route('document-request.example', $category) }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-eye"></i> Contoh pengisian</a>
                                    @endif
                                </div>
                            </div>
                        @elseif (filled($field->help))
                            <small class="form-text text-muted mt-0 mb-2 text-break">{{ $field->help }}</small>
                        @endif

                        @switch($field->type)
                            @case(App\Models\DocumentRequestField::TYPE_TEXTAREA)
                                <textarea class="form-control {{ $error ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $name }}" rows="4" @required($field->required)
                                    @if ($field->min_length) minlength="{{ $field->min_length }}" @endif maxlength="{{ $field->maxLength() }}"
                                    placeholder="{{ $field->placeholder }}">{{ $value }}</textarea>
                                <small class="form-text text-muted">{{ $field->min_length ? $field->min_length.'–' : 'Maks. ' }}{{ number_format($field->maxLength(), 0, ',', '.') }} karakter.</small>
                                @break
                            @case(App\Models\DocumentRequestField::TYPE_CHOICE)
                                @if (count((array) $field->options) <= 6)
                                    <div class="request-seg" role="radiogroup" aria-labelledby="{{ $id }}">
                                        @foreach ((array) $field->options as $option)
                                            <label>
                                                <input type="radio" class="{{ $error ? 'is-invalid' : '' }}" name="{{ $name }}" value="{{ $option }}" @required($field->required) @checked($value === (string) $option)>
                                                {{ $option }}
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <select class="form-control {{ $error ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $name }}" @required($field->required)>
                                        <option value="">Pilih...</option>
                                        @foreach ((array) $field->options as $option)
                                            <option value="{{ $option }}" @selected($value === (string) $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                @break
                            @case(App\Models\DocumentRequestField::TYPE_DATE)
                                <input type="date" class="form-control {{ $error ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @required($field->required)>
                                @break
                            @case(App\Models\DocumentRequestField::TYPE_FILE)
                                {{-- Pesan error memakai kotak [data-feedback] di bawah (diisi juga oleh JavaScript form), jadi :error-key="false". --}}
                                <x-file-dropzone :name="$field->multipleFiles() ? $name.'[]' : $name" :id="$id" compact :multiple="$field->multipleFiles()"
                                    :extensions="$field->fileExtensions()" :max-files="$field->multipleFiles() ? $field->maxFiles() : null" :max-mb="$field->maxMb()"
                                    :types="$field->fileTypesLabel()" :error-key="false" :class="$error ? 'is-invalid' : ''" :required="$field->required"
                                    data-request-file data-max-files="{{ $field->maxFiles() }}" data-max-bytes="{{ $field->maxMb() * 1048576 }}"
                                    data-extensions="{{ implode(',', $field->fileExtensions()) }}" data-label="{{ $field->label }}" data-types="{{ $field->fileTypesLabel() }}" />
                                @break
                            @default
                                <input type="text" class="form-control {{ $error ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @required($field->required)
                                    @if ($field->min_length) minlength="{{ $field->min_length }}" @endif maxlength="{{ $field->maxLength() }}" placeholder="{{ $field->placeholder }}">
                        @endswitch
                        <div class="invalid-feedback{{ $error ? ' d-block' : '' }}" data-feedback="{{ $field->multipleFiles() ? $name.'[]' : $name }}">{{ $error }}</div>
                    </div>
                @endforeach
            </fieldset>
        @endforeach

        <div class="form-group mb-0">
            <label id="proses-{{ $i }}-prioritas">Prioritas <span class="text-danger">*</span></label>
            <div class="request-seg" role="radiogroup" aria-labelledby="proses-{{ $i }}-prioritas">
                @foreach (App\Models\OdDocument::PRIORITAS as $priority)
                    <label>
                        <input type="radio" class="@error("proses.$i.prioritas") is-invalid @enderror" name="proses[{{ $i }}][prioritas]" value="{{ $priority }}" required @checked(($process['prioritas'] ?? '') === $priority)>
                        <span class="request-seg-dot" style="background: {{ $priorityColors[$priority] ?? 'var(--gray-400)' }}"></span>{{ $priority }}
                    </label>
                @endforeach
            </div>
            <div class="invalid-feedback{{ $errors->has("proses.$i.prioritas") ? ' d-block' : '' }}" data-feedback="proses[{{ $i }}][prioritas]">{{ $errors->first("proses.$i.prioritas") }}</div>
        </div>
    </div>
</div>
